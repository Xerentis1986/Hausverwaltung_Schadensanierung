<?php
/**
 * Produktkonfigurator (Webshop) – CRM-Verwaltung
 */

require_once __DIR__ . '/../website/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/pool_shop.class.php';
require_once __DIR__ . '/pool_shop_article_sync.php';
require_once __DIR__ . '/mollie.class.php';

initDatabase();
cms_require_access();

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_mollie'])) {
    try {
        PoolShopMollie::saveSettings($_POST);
        require_once __DIR__ . '/../website/website_api_cache.class.php';
        WebsiteApiCache::flushAll();
        $success = 'Mollie-Einstellungen gespeichert.';
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_hero'])) {
    try {
        PoolShop::saveHeroSettings($_POST);
        $success = 'Starttexte gespeichert.';
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

if (isset($_GET['delete_cat'])) {
    $did = (int)$_GET['delete_cat'];
    if ($did > 0) {
        PoolShop::deleteCategory($did);
        header('Location: index.php?success=Kategorie+gelöscht');
        exit;
    }
}

if (isset($_GET['sync_all_articles'])) {
    $result = PoolShopArticleSync::syncAllUnlinked();
    $msg = $result['synced'] . ' Konfigurator-Positionen in den Artikelstamm übernommen';
    if ($result['skipped'] > 0) {
        $msg .= ' (' . $result['skipped'] . ' übersprungen)';
    }
    header('Location: index.php?success=' . urlencode($msg));
    exit;
}

$success = $success ?: ($_GET['success'] ?? '');
$hero = PoolShop::getHeroSettings();
$mollie = PoolShopMollie::getSettings();
$mollieStatus = PoolShopMollie::getActivationStatus();
$checklistText = is_array($hero['checklist']) ? implode("\n", $hero['checklist']) : '';
$sliderImages = is_array($hero['slider_images'] ?? null) ? $hero['slider_images'] : [];
$categories = PoolShop::getCategoriesAdmin();

function poolShopAdminImagePreview(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $url)) {
        return $url;
    }
    if (strpos($url, '../uploads/') === 0) {
        return '../../uploads/' . substr($url, strlen('../uploads/'));
    }
    if (strpos($url, 'uploads/') === 0) {
        return '../../' . $url;
    }
    return $url;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Produktkonfigurator - CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../website/assets/media-picker.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <div>
            <h1>Produktkonfigurator (Website)</h1>
            <p class="hint" style="margin:0;">Kacheln, Poolarten, Pakete, Extras und Preise steuern den öffentlichen Konfigurator. Anfragen landen als Kunde + Angebot im CRM.</p>
        </div>
        <div class="page-actions">
            <a href="auto_translate.php" class="btn btn-primary">Automatisch übersetzen</a>
            <a href="i18n.php" class="btn btn-secondary">UI-Texte (i18n)</a>
            <a href="../website/index.php" class="btn btn-secondary">Website / CMS</a>
            <a href="../../poolshop/index.html" class="btn btn-secondary" target="_blank" rel="noopener">Konfigurator öffnen ↗</a>
        </div>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div style="margin-bottom:1.5rem;padding:1.25rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <h2 style="margin-top:0;">Startseite (Hero &amp; Checkliste)</h2>
        <form method="post">
            <input type="hidden" name="save_hero" value="1">
            <div class="form-group">
                <label>Überschrift</label>
                <input type="text" name="pool_shop_hero_title" class="form-control" value="<?php echo htmlspecialchars($hero['title']); ?>">
            </div>
            <div class="form-group">
                <label>Untertitel</label>
                <textarea name="pool_shop_hero_subtitle" class="form-control" rows="2"><?php echo htmlspecialchars($hero['subtitle']); ?></textarea>
            </div>
            <div class="form-group">
                <label>Überzeile (klein, z. B. „Premium Poolbau“)</label>
                <input type="text" name="pool_shop_hero_kicker" class="form-control" value="<?php echo htmlspecialchars($hero['kicker'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label>Hero-Bild (URL, optional – leer = Standard aus Shop-Design)</label>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <input type="text" name="pool_shop_hero_image" id="pool-shop-hero-image" class="form-control" style="flex:1;min-width:200px;" value="<?php echo htmlspecialchars($hero['image'] ?? ''); ?>" placeholder="https://… oder Medienbibliothek">
                    <button type="button" class="btn btn-secondary" id="pool-shop-hero-image-pick">Aus Medien</button>
                </div>
            </div>
            <div class="form-group">
                <label>Hero-Slider (Startseite)</label>
                <p class="hint" style="margin:0 0 8px;">Mehrere Bilder für den Hintergrund-Slider. Ohne Einträge werden die Standard-Bilder aus dem Shop-Design verwendet.</p>
                <input type="hidden" name="pool_shop_hero_slider" id="pool-shop-hero-slider-json" value="<?php echo htmlspecialchars(json_encode($sliderImages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
                <div class="hero-slider-list" id="pool-shop-hero-slider-list">
                    <?php foreach ($sliderImages as $idx => $slideUrl): ?>
                        <?php $preview = poolShopAdminImagePreview((string) $slideUrl); ?>
                        <div class="hero-slider-item" data-index="<?php echo (int) $idx; ?>">
                            <?php if ($preview !== ''): ?>
                                <img src="<?php echo htmlspecialchars($preview); ?>" alt="" class="hero-slider-item__thumb">
                            <?php else: ?>
                                <div class="hero-slider-item__thumb"></div>
                            <?php endif; ?>
                            <span class="hero-slider-item__url"><?php echo htmlspecialchars((string) $slideUrl); ?></span>
                            <div class="hero-slider-item__actions">
                                <button type="button" class="btn btn-sm btn-secondary hero-slider-up" title="Nach oben">↑</button>
                                <button type="button" class="btn btn-sm btn-secondary hero-slider-down" title="Nach unten">↓</button>
                                <button type="button" class="btn btn-sm btn-secondary hero-slider-remove" title="Entfernen">✕</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="btn btn-secondary" id="pool-shop-hero-slider-add">+ Bilder aus Medienbibliothek</button>
            </div>
            <div class="form-group">
                <label>Checkliste (eine Zeile pro Punkt)</label>
                <textarea name="pool_shop_checklist" class="form-control" rows="4"><?php echo htmlspecialchars($checklistText); ?></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Speichern</button>
        </form>
    </div>

    <div style="margin-bottom:1.5rem;padding:1.25rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <h2 style="margin-top:0;">Online-Zahlung (Mollie)</h2>
        <?php if ($mollieStatus['active']): ?>
            <div class="alert alert-success" style="margin-bottom:1rem;">Status: <strong>aktiv</strong> — Im Konfigurator erscheinen Checkbox und Button „Anfrage senden &amp; Anzahlung zahlen“.</div>
        <?php else: ?>
            <div class="alert alert-error" style="margin-bottom:1rem;">
                Status: <strong>inaktiv</strong> — Zahlung im Poolshop derzeit nicht sichtbar.
                <?php if ($mollieStatus['reasons']): ?>
                    <ul style="margin:0.5rem 0 0 1.2rem;">
                        <?php foreach ($mollieStatus['reasons'] as $reason): ?>
                            <li><?php echo htmlspecialchars($reason); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <p class="hint">Kunden können im Konfigurator optional eine Anzahlung per Mollie bezahlen (Karte, EPS, Überweisung u. a.). API-Key aus dem <a href="https://my.mollie.com/dashboard" target="_blank" rel="noopener">Mollie-Dashboard</a> (test_… oder live_…).</p>
        <details style="margin-bottom:1rem;padding:0.75rem 1rem;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0;">
            <summary style="cursor:pointer;font-weight:600;">Testzahlung durchführen (Anleitung)</summary>
            <ol style="margin:0.75rem 0 0 1.2rem;line-height:1.6;">
                <li>Bei Mollie einen <strong>Test-API-Key</strong> (<code>test_…</code>) erzeugen und unten speichern.</li>
                <li>Checkbox „Mollie aktivieren“ setzen und <strong>Mollie speichern</strong>.</li>
                <li>Modus <strong>„Fester Betrag“</strong> wählen (z. B. 500 EUR) — vermeidet Mollie-Limitfehler bei hohen Pool-Summen.</li>
                <li>Poolshop öffnen → Konfigurator-Bereich wählen → Pool konfigurieren.</li>
                <li>Unten bei „Ihre Kontaktdaten“ erscheint die Anzahlungs-Option.</li>
                <li><strong>„Anfrage senden &amp; Anzahlung zahlen“</strong> klicken → Weiterleitung zu Mollie.</li>
                <li>Bei Mollie <strong>Kreditkarte</strong> wählen und eine Testkarte aus der Tabelle unten verwenden.</li>
                <li>Nach der Zahlung: Rückleitung zu <code>payment-return.html</code> mit Status „Zahlung erfolgreich“.</li>
                <li>Automatisch: Angebot (angenommen), Auftrag (Gesamtsumme) und Anzahlungsrechnung werden erstellt und per E-Mail versendet.</li>
            </ol>
        </details>
        <details style="margin-bottom:1rem;padding:0.75rem 1rem;background:#fffbeb;border-radius:8px;border:1px solid #fde68a;">
            <summary style="cursor:pointer;font-weight:600;">Mollie-Testkarten (nur mit Test-API-Key <code>test_…</code>)</summary>
            <p style="margin:0.75rem 0 0;line-height:1.6;">Im Mollie-Checkout im <strong>Testmodus</strong> können Sie mit folgenden Kartendaten zahlen. Es wird kein echtes Geld abgebucht.</p>
            <table class="data-table" style="margin:0.75rem 0;font-size:0.9rem;">
                <thead>
                <tr>
                    <th>Kartenmarke</th>
                    <th>Kartennummer</th>
                    <th>Ablaufdatum</th>
                    <th>CVC / CVV</th>
                    <th>Ergebnis</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td>Visa</td>
                    <td><code>4543 4740 0224 9996</code></td>
                    <td rowspan="3">Beliebig in der Zukunft<br><span class="hint">z. B. 12/30</span></td>
                    <td rowspan="3">Beliebig<br><span class="hint">z. B. 123</span></td>
                    <td>Zahlung erfolgreich</td>
                </tr>
                <tr>
                    <td>Mastercard</td>
                    <td><code>2223 0000 1047 9399</code></td>
                    <td>Zahlung erfolgreich</td>
                </tr>
                <tr>
                    <td>American Express</td>
                    <td><code>3782 822463 10005</code></td>
                    <td>Zahlung erfolgreich</td>
                </tr>
                </tbody>
            </table>
            <p class="hint" style="margin:0.5rem 0 0;">Karteninhaber: beliebiger Name. 3-D-Secure im Testmodus mit beliebigem Code bestätigen (falls abgefragt).</p>
            <p style="margin:0.75rem 0 0.35rem;font-weight:600;">Fehlerszenarien testen (Magic Amounts)</p>
            <p class="hint" style="margin:0 0 0.5rem;">Wenn Sie gezielt eine fehlgeschlagene Zahlung simulieren möchten, den Anzahlungsbetrag exakt auf einen der folgenden Werte setzen (Modus „Fester Betrag“):</p>
            <table class="data-table" style="margin:0;font-size:0.85rem;">
                <thead>
                <tr>
                    <th>Betrag (EUR)</th>
                    <th>Simulierter Fehler</th>
                </tr>
                </thead>
                <tbody>
                <tr><td><code>1001.00</code></td><td>Ungültige Kartennummer</td></tr>
                <tr><td><code>1002.00</code></td><td>Ungültiger CVC</td></tr>
                <tr><td><code>1006.00</code></td><td>Vom Kartenherausgeber abgelehnt</td></tr>
                <tr><td><code>1007.00</code></td><td>Nicht genügend Guthaben</td></tr>
                <tr><td><code>1011.00</code></td><td>Karte abgelehnt</td></tr>
                </tbody>
            </table>
            <p class="hint" style="margin:0.5rem 0 0;">Quelle: <a href="https://docs.mollie.com/reference/testing" target="_blank" rel="noopener">Mollie Testing-Dokumentation</a>. Live-Zahlungen (<code>live_…</code>) erfordern echte Karten — Testkarten funktionieren dort nicht.</p>
        </details>
        <form method="post">
            <input type="hidden" name="save_mollie" value="1">
            <div class="form-group">
                <label><input type="checkbox" name="pool_shop_mollie_enabled" value="1" <?php echo !empty($mollie['enabled']) ? 'checked' : ''; ?>> Mollie-Zahlung im Konfigurator aktivieren</label>
            </div>
            <div class="form-group">
                <label>Mollie API-Key</label>
                <input type="password" name="pool_shop_mollie_api_key" class="form-control" value="" autocomplete="new-password" placeholder="<?php echo $mollieStatus['has_api_key'] ? 'Key ist hinterlegt — nur ausfüllen zum Ändern' : 'test_… oder live_…'; ?>">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Anzahlungsmodus</label>
                    <select name="pool_shop_mollie_deposit_mode" class="form-control">
                        <option value="fixed" <?php echo ($mollie['deposit_mode'] ?? 'fixed') === 'fixed' ? 'selected' : ''; ?>>Fester Betrag (empfohlen)</option>
                        <option value="percent" <?php echo ($mollie['deposit_mode'] ?? '') === 'percent' ? 'selected' : ''; ?>>Prozent vom Gesamtpreis</option>
                        <option value="full" <?php echo ($mollie['deposit_mode'] ?? '') === 'full' ? 'selected' : ''; ?>>Voller Gesamtpreis</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Fester Betrag (EUR)</label>
                    <input type="number" name="pool_shop_mollie_deposit_fixed" class="form-control" min="1" max="100000" step="0.01" value="<?php echo htmlspecialchars((string) ($mollie['deposit_fixed'] ?? 500)); ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Anzahlung (%)</label>
                    <input type="number" name="pool_shop_mollie_deposit_percent" class="form-control" min="1" max="100" step="1" value="<?php echo htmlspecialchars((string) ($mollie['deposit_percent'] ?? 30)); ?>">
                </div>
                <div class="form-group">
                    <label>Maximalbetrag online (EUR)</label>
                    <input type="number" name="pool_shop_mollie_deposit_max" class="form-control" min="1" max="100000" step="0.01" value="<?php echo htmlspecialchars((string) ($mollie['deposit_max'] ?? 2500)); ?>">
                </div>
            </div>
            <p class="hint">Mollie erlaubt pro Kartenzahlung oft nur bis ca. 2.500–10.000 EUR (kontospezifisch). Bei hohen Pool-Summen daher „Fester Betrag“ wählen oder den Maximalbetrag begrenzen — die Anfrage wird trotzdem gespeichert.</p>
            <div class="form-group">
                <label>Beschreibung (Anzeige im Konfigurator)</label>
                <input type="text" name="pool_shop_mollie_description" class="form-control" value="<?php echo htmlspecialchars($mollie['description']); ?>">
            </div>
            <p class="hint">Webhook-URL für Mollie: <code><?php echo htmlspecialchars(PoolShopMollie::shopBaseUrl()); ?>/api/shop/mollie_webhook.php</code><br>
            Optional in <code>config/shop_api.php</code>: <code>SHOP_BASE_URL</code> setzen, wenn die automatische Erkennung nicht stimmt.</p>
            <button type="submit" class="btn btn-primary">Mollie speichern</button>
        </form>
    </div>

    <div class="page-header" style="margin-top:2rem;">
        <h2 style="margin:0;">Konfigurator-Bereiche</h2>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="category_form.php" class="btn btn-primary">+ Bereich</a>
            <a href="index.php?sync_all_articles=1" class="btn btn-info" onclick="return confirm('Alle Konfigurator-Positionen ohne Artikel-Verknüpfung in den Artikelstamm übernehmen?');">↔ Artikelstamm synchronisieren</a>
        </div>
    </div>

    <table class="data-table">
        <thead>
        <tr>
            <th>Sort</th>
            <th>Titel</th>
            <th>Slug</th>
            <th>Aktiv</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($categories as $c): ?>
            <tr>
                <td><?php echo (int)$c['sort_order']; ?></td>
                <td><?php echo htmlspecialchars($c['title']); ?></td>
                <td><code><?php echo htmlspecialchars($c['slug']); ?></code></td>
                <td><?php echo (int)$c['is_active'] ? 'Ja' : 'Nein'; ?></td>
                <td>
                    <a href="items.php?category_id=<?php echo (int)$c['id']; ?>">Positionen</a>
                    ·
                    <a href="category_form.php?id=<?php echo (int)$c['id']; ?>">Bearbeiten</a>
                    ·
                    <a href="index.php?delete_cat=<?php echo (int)$c['id']; ?>" onclick="return confirm('Bereich inkl. aller Positionen löschen?');" class="text-danger">Löschen</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (count($categories) === 0): ?>
        <p class="text-muted">Noch keine Bereiche. Nach dem Datenbank-Update 2.20.0 werden Startdaten angelegt – sonst „+ Bereich“ anlegen.</p>
    <?php endif; ?>
</main>
<script src="../website/assets/media-picker.js"></script>
<script>
(function () {
  const MEDIA_API = '../website/media_api.php';
  const hidden = document.getElementById('pool-shop-hero-slider-json');
  const list = document.getElementById('pool-shop-hero-slider-list');
  const heroImage = document.getElementById('pool-shop-hero-image');

  function adminPreviewUrl(url) {
    url = String(url || '').trim();
    if (!url) return '';
    if (/^https?:\/\//i.test(url)) return url;
    if (url.indexOf('../uploads/') === 0) return '../../uploads/' + url.slice('../uploads/'.length);
    if (url.indexOf('uploads/') === 0) return '../../' + url;
    return url;
  }

  function readSlides() {
    try {
      const arr = JSON.parse(hidden.value || '[]');
      return Array.isArray(arr) ? arr.map(String) : [];
    } catch (e) {
      return [];
    }
  }

  function writeSlides(urls) {
    hidden.value = JSON.stringify(urls);
    renderSlides(urls);
  }

  function renderSlides(urls) {
    list.innerHTML = '';
    urls.forEach((url, idx) => {
      const row = document.createElement('div');
      row.className = 'hero-slider-item';
      row.dataset.index = String(idx);
      const preview = adminPreviewUrl(url);
      row.innerHTML =
        (preview
          ? '<img src="' + preview.replace(/"/g, '&quot;') + '" alt="" class="hero-slider-item__thumb">'
          : '<div class="hero-slider-item__thumb"></div>') +
        '<span class="hero-slider-item__url"></span>' +
        '<div class="hero-slider-item__actions">' +
        '<button type="button" class="btn btn-sm btn-secondary hero-slider-up" title="Nach oben">↑</button>' +
        '<button type="button" class="btn btn-sm btn-secondary hero-slider-down" title="Nach unten">↓</button>' +
        '<button type="button" class="btn btn-sm btn-secondary hero-slider-remove" title="Entfernen">✕</button>' +
        '</div>';
      row.querySelector('.hero-slider-item__url').textContent = url;
      list.appendChild(row);
    });
  }

  list.addEventListener('click', (e) => {
    const btn = e.target.closest('button');
    if (!btn) return;
    const row = btn.closest('.hero-slider-item');
    if (!row) return;
    const idx = parseInt(row.dataset.index, 10);
    const urls = readSlides();
    if (btn.classList.contains('hero-slider-remove')) {
      urls.splice(idx, 1);
      writeSlides(urls);
    } else if (btn.classList.contains('hero-slider-up') && idx > 0) {
      [urls[idx - 1], urls[idx]] = [urls[idx], urls[idx - 1]];
      writeSlides(urls);
    } else if (btn.classList.contains('hero-slider-down') && idx < urls.length - 1) {
      [urls[idx + 1], urls[idx]] = [urls[idx], urls[idx + 1]];
      writeSlides(urls);
    }
  });

  function openPicker(mode, onDone) {
    if (typeof WebsiteMediaPicker === 'undefined') {
      alert('Medien-Picker nicht geladen.');
      return;
    }
    WebsiteMediaPicker.open({
      apiBase: MEDIA_API,
      title: mode === 'multi' ? 'Slider-Bilder wählen' : 'Hero-Bild wählen',
      mode: mode,
      onSelect(item) {
        onDone([item]);
      },
      onSelectMany(items) {
        onDone(items);
      },
    });
  }

  document.getElementById('pool-shop-hero-slider-add')?.addEventListener('click', () => {
    openPicker('multi', (items) => {
      const urls = readSlides();
      items.forEach((it) => {
        const u = (it.public_url || '').trim();
        if (u && urls.indexOf(u) === -1) urls.push(u);
      });
      writeSlides(urls);
    });
  });

  document.getElementById('pool-shop-hero-image-pick')?.addEventListener('click', () => {
    openPicker('single', (items) => {
      if (items[0] && items[0].public_url) {
        heroImage.value = items[0].public_url;
      }
    });
  });
})();
</script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
