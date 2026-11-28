<?php
/**
 * Disposition Pro – eingebettet im Bestellwesen (Tabs: Disposition / Einstellungen).
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/upgrade_module_hooks.php';

$dispPro = upgrade_module_is_pro('disposition');
$dispTab = (string) ($_GET['tab'] ?? '');

if (!$dispPro): ?>
<div class="alert alert-info" style="margin-top:1rem;">
    <strong>Disposition &amp; Bestellungen Pro</strong> –
    Meldebestand / Min-Max, Lieferanten-Zuordnung, Auto-Vorschläge und Engpass-Übersicht erweitern das bestehende Bestellwesen.
    <?php echo upgrade_module_pro_link('disposition', 'Freischalten', ['from' => 'purchase_orders', 'class' => 'btn btn-sm btn-secondary']); ?>
</div>
<?php
    return;
endif;

require_once __DIR__ . '/../../disposition/disposition.service.class.php';

$dispFlash = '';
$dispError = '';
$uid = (int) ($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['disp_action'])) {
    $action = (string) $_POST['disp_action'];
    $redirectBase = 'index.php?tab=disposition';

    if ($action === 'run') {
        $r = DispositionService::runAutoSuggestions($uid, [
            'supplier_id' => $_POST['filter_supplier_id'] ?? '',
            'priority' => $_POST['filter_priority'] ?? '',
            'search' => $_POST['filter_search'] ?? '',
        ]);
        header('Location: ' . $redirectBase . '&success=' . urlencode($r['message']));
        exit;
    }
    if ($action === 'rule') {
        $r = DispositionService::saveRule($_POST, $uid);
        $param = !empty($r['success']) ? 'success' : 'error';
        header('Location: index.php?tab=settings&' . $param . '=' . urlencode($r['message']));
        exit;
    }
    if ($action === 'delete_rule') {
        $r = DispositionService::deleteRule((int) ($_POST['id'] ?? 0));
        header('Location: index.php?tab=settings&success=' . urlencode($r['message']));
        exit;
    }
    if ($action === 'settings') {
        $r = DispositionService::saveSettings($_POST);
        header('Location: index.php?tab=settings&success=' . urlencode($r['message']));
        exit;
    }
    if ($action === 'import_articles') {
        $r = DispositionService::importFromArticles($uid);
        header('Location: index.php?tab=settings&success=' . urlencode($r['message']));
        exit;
    }
    if ($action === 'order_article') {
        $r = DispositionService::createOrderFromArticle(
            (int) ($_POST['article_id'] ?? 0),
            (float) ($_POST['qty'] ?? 0),
            $uid
        );
        $param = !empty($r['success']) ? 'success' : 'error';
        $url = !empty($r['url']) ? $r['url'] . '&' . $param . '=' . urlencode($r['message'])
            : $redirectBase . '&' . $param . '=' . urlencode($r['message']);
        header('Location: ' . $url);
        exit;
    }
    if ($action === 'order_supplier') {
        $r = DispositionService::createOrdersForSupplier((int) ($_POST['supplier_id'] ?? 0), $uid);
        $param = !empty($r['success']) ? 'success' : 'error';
        $url = !empty($r['url']) ? $r['url'] . '&' . $param . '=' . urlencode($r['message'])
            : $redirectBase . '&' . $param . '=' . urlencode($r['message']);
        header('Location: ' . $url);
        exit;
    }
}

$dispFlash = trim((string) ($_GET['success'] ?? ''));
$dispError = trim((string) ($_GET['error'] ?? ''));

$dispView = $dispTab === 'settings' ? 'settings' : 'dashboard';
$filters = [
    'supplier_id' => $_GET['supplier_id'] ?? '',
    'priority' => $_GET['priority'] ?? '',
    'search' => $_GET['search'] ?? '',
];

$kpi = DispositionService::kpiStats();
$dispRows = $dispView === 'dashboard' ? DispositionService::dashboardRows($filters) : [];
$dispGroups = $dispView === 'dashboard' ? DispositionService::groupBySupplier($dispRows) : [];
$overdue = $dispView === 'dashboard' ? DispositionService::overdueOrders(25) : [];
$dispRules = $dispView === 'settings' ? DispositionService::listRules(isset($_GET['rule_search']) ? (string) $_GET['rule_search'] : null) : [];
$dispSettings = $dispView === 'settings' ? DispositionService::getSettings() : [];
$dispArticles = $dispView === 'settings'
    ? db()->fetchAll('SELECT id, article_number, name FROM articles WHERE is_active = 1 ORDER BY name LIMIT 1500')
    : [];
$dispSuppliers = PurchaseOrder::getSuppliers();
$editRuleId = (int) ($_GET['edit_rule'] ?? 0);
$editRule = null;
if ($editRuleId > 0 && $dispView === 'settings') {
    foreach ($dispRules as $rr) {
        if ((int) $rr['id'] === $editRuleId) {
            $editRule = $rr;
            break;
        }
    }
}

$cssHref = '../disposition/assets/disposition.css';
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($cssHref); ?>">

<div class="detail-card full-width disposition-pro-panel" id="disposition-pro" style="margin:1rem 0;">
    <div class="detail-card-head">
        <h3>Disposition &amp; Nachschub <span class="badge disp-pro-badge">Pro aktiv</span></h3>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="index.php?tab=disposition" class="btn btn-sm <?php echo $dispView === 'dashboard' ? 'btn-primary' : 'btn-secondary'; ?>">Dashboard</a>
            <a href="index.php?tab=settings" class="btn btn-sm <?php echo $dispView === 'settings' ? 'btn-primary' : 'btn-secondary'; ?>">Einstellungen</a>
            <a href="index.php?suggestion=1&amp;suggestion_kind=min_stock" class="btn btn-sm btn-secondary">Bestellvorschläge</a>
        </div>
    </div>

    <?php if ($dispFlash !== ''): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($dispFlash); ?></div>
    <?php endif; ?>
    <?php if ($dispError !== ''): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($dispError); ?></div>
    <?php endif; ?>

    <?php echo DispositionService::mehrlagerHintHtml(); ?>

    <?php if ($dispView === 'settings'): ?>
        <h4 style="margin-top:0;">Dispositions-Einstellungen</h4>
        <form method="post" action="index.php?tab=settings" class="filter-form disp-settings-form" style="margin-bottom:1.25rem;">
            <input type="hidden" name="disp_action" value="settings">
            <div class="form-row" style="flex-wrap:wrap;gap:12px;">
                <div class="form-group">
                    <label>Verbrauch-Zeitraum (Tage)</label>
                    <input type="number" name="consumption_days" min="7" max="365" value="<?php echo (int) $dispSettings['consumption_days']; ?>">
                </div>
                <div class="form-group">
                    <label>Standard-Lieferzeit (Tage)</label>
                    <input type="number" name="default_lead_time_days" min="0" max="365" value="<?php echo (int) $dispSettings['default_lead_time_days']; ?>">
                </div>
                <div class="form-group" style="align-self:end;">
                    <label><input type="checkbox" name="auto_sync_article_stock" value="1" <?php echo !empty($dispSettings['auto_sync_article_stock']) ? 'checked' : ''; ?>> Min/Max auf Artikel speichern</label>
                </div>
                <div class="form-group" style="align-self:end;">
                    <label><input type="checkbox" name="include_open_orders" value="1" <?php echo !empty($dispSettings['include_open_orders']) ? 'checked' : ''; ?>> Offene Bestellungen einrechnen</label>
                </div>
                <button type="submit" class="btn btn-primary">Einstellungen speichern</button>
            </div>
        </form>

        <form method="post" action="index.php?tab=settings" style="margin-bottom:1.25rem;">
            <input type="hidden" name="disp_action" value="import_articles">
            <button type="submit" class="btn btn-secondary" onclick="return confirm('Regeln aus Artikel-Meldebestand (min_stock / reorder_point) anlegen? Bestehende Regeln bleiben unverändert.');">
                Regeln aus Artikelstammdaten importieren
            </button>
        </form>

        <h4>Regel <?php echo $editRule ? 'bearbeiten' : 'anlegen'; ?></h4>
        <form method="post" action="index.php?tab=settings" class="filter-form" style="margin-bottom:1rem;">
            <input type="hidden" name="disp_action" value="rule">
            <div class="form-row" style="flex-wrap:wrap;gap:10px;">
                <div class="form-group">
                    <label>Artikel</label>
                    <?php if ($editRule): ?>
                        <input type="hidden" name="article_id" value="<?php echo (int) $editRule['article_id']; ?>">
                        <input type="text" readonly value="<?php echo htmlspecialchars(($editRule['article_number'] ?? '') . ' · ' . ($editRule['name'] ?? '')); ?>">
                    <?php else: ?>
                    <select name="article_id" required>
                            <option value="">— wählen —</option>
                            <?php foreach ($dispArticles as $a): ?>
                            <option value="<?php echo (int) $a['id']; ?>"><?php echo htmlspecialchars($a['article_number'] . ' · ' . $a['name']); ?></option>
                            <?php endforeach; ?>
                    </select>
                    <?php endif; ?>
                </div>
                <div class="form-group"><label>Mindestbestand</label><input type="number" step="0.01" name="min_qty" required value="<?php echo htmlspecialchars((string) ($editRule['min_qty'] ?? '')); ?>"></div>
                <div class="form-group"><label>Maximalbestand</label><input type="number" step="0.01" name="max_qty" required value="<?php echo htmlspecialchars((string) ($editRule['max_qty'] ?? '')); ?>"></div>
                <div class="form-group"><label>Sicherheitsbestand</label><input type="number" step="0.01" name="safety_stock" value="<?php echo htmlspecialchars((string) ($editRule['safety_stock'] ?? '0')); ?>"></div>
                <div class="form-group"><label>Bestellmenge (fix)</label><input type="number" step="0.01" name="reorder_qty" value="<?php echo htmlspecialchars((string) ($editRule['reorder_qty'] ?? '')); ?>" placeholder="leer = bis Max"></div>
                <div class="form-group"><label>Lieferzeit (Tage)</label><input type="number" name="lead_time_days" value="<?php echo (int) ($editRule['lead_time_days'] ?? $dispSettings['default_lead_time_days'] ?? 7); ?>"></div>
                <div class="form-group">
                    <label>Bevorzugter Lieferant</label>
                    <select name="supplier_id">
                        <option value="">— Artikel-Lieferant —</option>
                        <?php
                        $selSup = (int) ($editRule['supplier_id'] ?? 0);
                        foreach ($dispSuppliers as $s):
                        ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo $selSup === (int) $s['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) $s['company_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="align-self:end;"><label><input type="checkbox" name="is_active" value="1" <?php echo !$editRule || !empty($editRule['is_active']) ? 'checked' : ''; ?>> Aktiv</label></div>
                <div class="form-group" style="align-self:end;"><label><input type="checkbox" name="sync_to_article" value="1" <?php echo !$editRule || !empty($editRule['sync_to_article']) ? 'checked' : ''; ?>> Auf Artikel synchronisieren</label></div>
                <button type="submit" class="btn btn-primary"><?php echo $editRule ? 'Regel aktualisieren' : 'Regel speichern'; ?></button>
                <?php if ($editRule): ?>
                    <a href="index.php?tab=settings" class="btn btn-link">Abbrechen</a>
                <?php endif; ?>
            </div>
        </form>

        <form method="get" class="filter-form" style="margin-bottom:.75rem;">
            <input type="hidden" name="tab" value="settings">
            <div class="form-row">
                <div class="form-group">
                    <input type="text" name="rule_search" value="<?php echo htmlspecialchars((string) ($_GET['rule_search'] ?? '')); ?>" placeholder="Regeln suchen…">
                </div>
                <button type="submit" class="btn btn-secondary">Filtern</button>
            </div>
        </form>

        <table class="data-table">
            <thead>
                <tr>
                    <th>Artikel</th>
                    <th>Min / Max / Sicherheit</th>
                    <th>Bestand</th>
                    <th>Lieferant</th>
                    <th>Lieferzeit</th>
                    <th>Aktiv</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if ($dispRules === []): ?>
                <tr><td colspan="7" class="hint">Noch keine Regeln. Importieren Sie aus den Artikelstammdaten oder legen Sie eine Regel an.</td></tr>
            <?php else: ?>
                <?php foreach ($dispRules as $r): ?>
                <tr>
                    <td><?php echo htmlspecialchars(($r['article_number'] ?? '') . ' · ' . ($r['name'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars((string) $r['min_qty'] . ' / ' . (string) $r['max_qty'] . ' / ' . (string) ($r['safety_stock'] ?? '0')); ?></td>
                    <td><?php echo htmlspecialchars((string) ($r['stock_quantity'] ?? '') . ' ' . (string) ($r['unit'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars((string) ($r['supplier_name'] ?? '—')); ?></td>
                    <td><?php echo (int) ($r['lead_time_days'] ?? 0); ?> T</td>
                    <td><?php echo !empty($r['is_active']) ? 'Ja' : 'Nein'; ?></td>
                    <td class="actions">
                        <a href="index.php?tab=settings&amp;edit_rule=<?php echo (int) $r['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a>
                        <form method="post" action="index.php?tab=settings" style="display:inline;" onsubmit="return confirm('Regel wirklich löschen?');">
                            <input type="hidden" name="disp_action" value="delete_rule">
                            <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                            <button type="submit" class="btn btn-sm btn-danger">Löschen</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
        <?php if (DispositionService::isTrialLimited()): ?>
            <p class="hint" style="margin-top:.75rem;">Testlimit: maximal 100 Dispositionsregeln.</p>
        <?php endif; ?>

    <?php else: ?>
        <!-- KPI -->
        <div class="disp-kpi-grid">
            <div class="disp-kpi">
                <span class="disp-kpi-value"><?php echo (int) $kpi['below_min']; ?></span>
                <span class="disp-kpi-label">Unter Meldebestand</span>
            </div>
            <div class="disp-kpi disp-kpi--critical">
                <span class="disp-kpi-value"><?php echo (int) $kpi['critical']; ?></span>
                <span class="disp-kpi-label">Engpass</span>
            </div>
            <div class="disp-kpi disp-kpi--high">
                <span class="disp-kpi-value"><?php echo (int) $kpi['high']; ?></span>
                <span class="disp-kpi-label">Hohe Priorität</span>
            </div>
            <div class="disp-kpi">
                <span class="disp-kpi-value"><?php echo number_format((float) $kpi['suggested_value'], 0, ',', '.'); ?> €</span>
                <span class="disp-kpi-label">Vorschlags-EK</span>
            </div>
            <div class="disp-kpi">
                <span class="disp-kpi-value"><?php echo (int) $kpi['suppliers']; ?></span>
                <span class="disp-kpi-label">Lieferanten betroffen</span>
            </div>
            <div class="disp-kpi <?php echo $kpi['overdue'] > 0 ? 'disp-kpi--critical' : ''; ?>">
                <span class="disp-kpi-value"><?php echo (int) $kpi['overdue']; ?></span>
                <span class="disp-kpi-label">Überfällige Bestellungen</span>
            </div>
        </div>

        <form method="get" class="filter-form" style="margin:1rem 0;">
            <input type="hidden" name="tab" value="disposition">
            <div class="form-row" style="flex-wrap:wrap;gap:10px;">
                <div class="form-group">
                    <input type="text" name="search" value="<?php echo htmlspecialchars((string) $filters['search']); ?>" placeholder="Artikel / Lieferant…">
                </div>
                <div class="form-group">
                    <select name="supplier_id">
                        <option value="">Alle Lieferanten</option>
                        <?php foreach ($dispSuppliers as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo (string) $filters['supplier_id'] === (string) $s['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) $s['company_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <select name="priority">
                        <option value="">Alle Prioritäten</option>
                        <option value="critical" <?php echo $filters['priority'] === 'critical' ? 'selected' : ''; ?>>Engpass</option>
                        <option value="high" <?php echo $filters['priority'] === 'high' ? 'selected' : ''; ?>>Hoch</option>
                        <option value="normal" <?php echo $filters['priority'] === 'normal' ? 'selected' : ''; ?>>Normal</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-secondary">Filtern</button>
                <a href="index.php?tab=disposition" class="btn btn-link">Zurücksetzen</a>
            </div>
        </form>

        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:1rem;">
            <form method="post" action="index.php?tab=disposition" style="display:inline;">
                <input type="hidden" name="disp_action" value="run">
                <input type="hidden" name="filter_supplier_id" value="<?php echo htmlspecialchars((string) $filters['supplier_id']); ?>">
                <input type="hidden" name="filter_priority" value="<?php echo htmlspecialchars((string) $filters['priority']); ?>">
                <input type="hidden" name="filter_search" value="<?php echo htmlspecialchars((string) $filters['search']); ?>">
                <button type="submit" class="btn btn-primary" <?php echo $dispRows === [] ? 'disabled' : ''; ?>>
                    Vorschläge → Bestellwesen erzeugen
                </button>
            </form>
            <a href="index.php?tab=settings" class="btn btn-secondary">Regeln pflegen</a>
        </div>

        <p class="hint">Artikel unter Meldebestand. Vorschläge erzeugen echte Bestellvorschlags-Entwürfe im Bestellwesen (pro Lieferant), die Sie freigeben und bestellen können.</p>

        <?php if ($dispGroups === []): ?>
            <p class="hint">Keine Unterschreitungen. Legen Sie unter „Einstellungen“ Min/Max-Regeln an oder importieren Sie aus den Artikelstammdaten.</p>
        <?php else: ?>
            <?php foreach ($dispGroups as $group): ?>
            <div class="disp-supplier-block">
                <div class="disp-supplier-head">
                    <strong><?php echo htmlspecialchars($group['supplier_name']); ?></strong>
                    <span class="hint">
                        <?php echo count($group['lines']); ?> Pos. ·
                        Menge <?php echo number_format($group['total_qty'], 2, ',', '.'); ?> ·
                        ca. <?php echo number_format($group['total_value'], 2, ',', '.'); ?> €
                    </span>
                    <?php if ($group['supplier_id'] > 0): ?>
                    <form method="post" action="index.php?tab=disposition" style="margin-left:auto;">
                        <input type="hidden" name="disp_action" value="order_supplier">
                        <input type="hidden" name="supplier_id" value="<?php echo (int) $group['supplier_id']; ?>">
                        <button type="submit" class="btn btn-sm btn-primary">Sammelbestellung erzeugen</button>
                    </form>
                    <?php endif; ?>
                </div>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Prio</th>
                            <th>Artikel</th>
                            <th>Bestand</th>
                            <th>Min</th>
                            <th>Offen</th>
                            <th>Vorschlag</th>
                            <th>Reichweite</th>
                            <th>Lieferzeit</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($group['lines'] as $r): ?>
                        <?php
                        $prio = (string) ($r['priority'] ?? 'normal');
                        $cover = (float) ($r['cover_days'] ?? -1);
                        $coverTxt = $cover >= 0 ? number_format($cover, 1, ',', '.') . ' T' : '—';
                        ?>
                        <tr class="disp-prio-<?php echo htmlspecialchars($prio); ?>">
                            <td><span class="badge disp-badge-<?php echo htmlspecialchars($prio); ?>"><?php echo htmlspecialchars(DispositionService::priorityLabel($prio)); ?></span></td>
                            <td><?php echo htmlspecialchars(($r['article_number'] ?? '') . ' · ' . ($r['name'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(number_format((float) ($r['stock_quantity'] ?? 0), 2, ',', '.') . ' ' . (string) ($r['unit'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(number_format((float) ($r['min_qty'] ?? 0), 2, ',', '.')); ?></td>
                            <td><?php echo htmlspecialchars(number_format((float) ($r['open_order_qty'] ?? 0), 2, ',', '.')); ?></td>
                            <td><strong><?php echo htmlspecialchars(number_format((float) ($r['suggested_qty'] ?? 0), 2, ',', '.')); ?></strong></td>
                            <td title="Bestand / Ø-Tagesverbrauch"><?php echo htmlspecialchars($coverTxt); ?></td>
                            <td><?php echo (int) ($r['effective_lead_days'] ?? 0); ?> T</td>
                            <td>
                                <?php if ($group['supplier_id'] > 0): ?>
                                <form method="post" action="index.php?tab=disposition" style="display:inline;">
                                    <input type="hidden" name="disp_action" value="order_article">
                                    <input type="hidden" name="article_id" value="<?php echo (int) $r['article_id']; ?>">
                                    <input type="hidden" name="qty" value="<?php echo htmlspecialchars((string) $r['suggested_qty']); ?>">
                                    <button type="submit" class="btn btn-sm btn-secondary" title="Als Bestellvorschlag anlegen">Bestellen</button>
                                </form>
                                <?php else: ?>
                                    <span class="hint">Kein Lieferant</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <h4 style="margin-top:1.5rem;">Überfällige offene Bestellungen</h4>
        <?php if ($overdue === []): ?>
            <p class="hint">Keine überfälligen Liefertermine.</p>
        <?php else: ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Bestellnr.</th>
                    <th>Lieferant</th>
                    <th>Liefertermin</th>
                    <th>Tage überfällig</th>
                    <th>Betrag</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($overdue as $o): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars((string) ($o['order_number'] ?? '')); ?></strong></td>
                    <td><?php echo htmlspecialchars((string) ($o['supplier_name'] ?? '—')); ?></td>
                    <td><?php echo !empty($o['expected_delivery']) ? date('d.m.Y', strtotime((string) $o['expected_delivery'])) : '—'; ?></td>
                    <td><span class="badge badge-danger"><?php echo (int) ($o['days_overdue'] ?? 0); ?></span></td>
                    <td><?php echo number_format((float) ($o['total_amount'] ?? 0), 2, ',', '.'); ?> €</td>
                    <td><?php echo htmlspecialchars((string) ($o['status'] ?? '')); ?></td>
                    <td><a href="view.php?id=<?php echo (int) $o['id']; ?>" class="btn btn-sm btn-secondary">Öffnen</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    <?php endif; ?>
</div>
