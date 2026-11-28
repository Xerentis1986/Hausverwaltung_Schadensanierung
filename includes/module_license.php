<?php
/**
 * Modul-Lizenzseiten – gemeinsame Hilfsfunktionen
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/License.php';

/** @return array<string, mixed> */
function module_license_theme(string $moduleKey): array
{
    $themes = [
        'pos' => [
            'class' => 'module-license-page--pos',
            'brand_html' => '<span class="ml-brand-light">hello</span><span class="ml-brand-bold">Cash</span>',
            'subtitle' => 'Registrierkasse für MasterDesk Pro',
            'price_note' => 'einmalig · inkl. HelloCash-Anbindung',
            'trial_intro' => 'Starten Sie einmalig einen Testzeitraum und nutzen Sie die Registrierkasse mit HelloCash-Anbindung ohne Kauflizenz.',
            'trial_bullets' => [
                'Voller Funktionsumfang während des Tests',
                'RKSV-konforme Belege über HelloCash',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für die Registrierkasse kostet <strong>{price}</strong>. Nach Erhalt des Lizenzschlüssels können Sie diesen unter Einstellungen aktivieren.',
            'mail_subject' => 'Kauflizenz Registrierkasse (699 EUR)',
            'start_field' => 'start_pos_trial',
            'reset_field' => 'reset_pos_trial',
            'redirect' => 'register.php',
        ],
        'mail' => [
            'class' => 'module-license-page--mail',
            'brand_html' => '<span class="ml-brand-light">E-Mail</span><span class="ml-brand-bold">& Belege</span>',
            'subtitle' => 'Belegversand für MasterDesk Pro',
            'price_note' => 'einmalig · inkl. IMAP & PDF-Versand',
            'trial_intro' => 'Starten Sie einmalig einen Testzeitraum und nutzen Sie das integrierte E-Mail-Postfach mit Belegversand ohne Kauflizenz.',
            'trial_bullets' => [
                'Voller Funktionsumfang während des Tests',
                'Belege per E-Mail mit PDF-Anhang versenden',
                'Optional IMAP-Posteingang',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für E-Mail & Belegversand kostet <strong>{price}</strong>. Nach Erhalt des Lizenzschlüssels können Sie diesen unter Einstellungen aktivieren.',
            'mail_subject' => 'Kauflizenz E-Mail Modul (399 EUR)',
            'start_field' => 'start_mail_trial',
            'reset_field' => 'reset_mail_trial',
            'redirect' => 'index.php',
        ],
        'inventur' => [
            'class' => 'module-license-page--inventur',
            'brand_html' => '<span class="ml-brand-light">Lager</span><span class="ml-brand-bold">Inventur</span>',
            'subtitle' => 'Digitale & manuelle Inventur für MasterDesk Pro',
            'price_note' => 'einmalig · inkl. Scan & Bestandsübernahme',
            'trial_intro' => 'Starten Sie einmalig einen Testzeitraum und nutzen Sie das Inventurmodul mit manueller und digitaler Zählung ohne Kauflizenz.',
            'trial_bullets' => [
                'Voller Funktionsumfang während des Tests',
                'Voll- und Teilinventur mit Soll/Ist und Differenzen',
                'Manuelle Erfassung und Barcode-Scan',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für das Inventurmodul kostet <strong>{price}</strong>. Nach Erhalt des Lizenzschlüssels können Sie diesen unter Einstellungen aktivieren.',
            'mail_subject' => 'Kauflizenz Inventur Modul (599 EUR)',
            'start_field' => 'start_inventur_trial',
            'reset_field' => 'reset_inventur_trial',
            'redirect' => 'index.php',
        ],
        'preispflege' => [
            'class' => 'module-license-page--preispflege',
            'brand_html' => '<span class="ml-brand-light">Artikel</span><span class="ml-brand-bold">Preispflege</span>',
            'subtitle' => 'Massenhafte EK-/VK-Anpassungen für MasterDesk Pro',
            'price_note' => 'einmalig · inkl. Vorschau, Audit & Rückgängig',
            'trial_intro' => 'Starten Sie einmalig einen Testzeitraum und nutzen Sie die Preispflege mit Vorschau, Übernahme und Protokoll. In der Testversion sind nur die ersten 200 Artikel (niedrigste IDs) anpassbar.',
            'trial_bullets' => [
                'Preisaktionen mit Filter nach Kategorie, Rabattgruppe, Hauptwarengruppe u. a.',
                'Vorschau (Dry-Run) vor Übernahme, Änderungsprotokoll und Rückgängig',
                'Testversion: nur die ersten 200 Artikel (niedrigste IDs) dürfen angepasst werden',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für die Preispflege kostet <strong>{price}</strong>. Nach Erhalt des Lizenzschlüssels können Sie diesen unter Einstellungen aktivieren.',
            'mail_subject' => 'Kauflizenz Preispflege Modul (499 EUR)',
            'start_field' => 'start_preispflege_trial',
            'reset_field' => 'reset_preispflege_trial',
            'redirect' => 'index.php',
        ],
        'stuecklisten' => [
            'class' => 'module-license-page--stuecklisten',
            'brand_html' => '<span class="ml-brand-light">Stücklisten</span><span class="ml-brand-bold">&amp; Sets</span>',
            'subtitle' => 'BOM &amp; Set-Artikel Pro für MasterDesk Pro',
            'price_note' => 'einmalig · inkl. Komponenten-Auflösung',
            'trial_intro' => 'Starten Sie einmalig einen Testzeitraum für Stücklisten Pro. Ohne Lizenz bleiben normale Artikel unverändert nutzbar. Test: max. 20 Stücklisten.',
            'trial_bullets' => [
                'BOM pro Artikel mit Komponenten und Mengen',
                'Set-Preis-Hinweis (Komponenten-EK vs. Artikel-VK)',
                'Testversion: maximal 20 Stücklisten',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für Stücklisten &amp; Sets kostet <strong>{price}</strong>. Nach Erhalt des Lizenzschlüssels können Sie diesen unter Einstellungen aktivieren.',
            'mail_subject' => 'Kauflizenz Stuecklisten Modul (599 EUR)',
            'start_field' => 'start_stuecklisten_trial',
            'reset_field' => 'reset_stuecklisten_trial',
            'redirect' => 'index.php',
        ],
        'mehrlager' => [
            'class' => 'module-license-page--mehrlager',
            'brand_html' => '<span class="ml-brand-light">Mehrlager</span><span class="ml-brand-bold">&amp; Umlagerung</span>',
            'subtitle' => 'Lagerorte, Bestände je Lager und Umlagerungen',
            'price_note' => 'einmalig · inkl. Umlagerungsbelege',
            'trial_intro' => 'Testen Sie Mehrlager Pro. Ohne Lizenz bleibt das bestehende Einzel-Lager/Scan voll nutzbar. Test: max. 3 Lagerorte.',
            'trial_bullets' => [
                'Lagerorte-Stammdaten und Bestand je Lager',
                'Umlagerungsbelege mit Buchung',
                'Testversion: maximal 3 Lagerorte',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für Mehrlager &amp; Umlagerung kostet <strong>{price}</strong>.',
            'mail_subject' => 'Kauflizenz Mehrlager Modul (599 EUR)',
            'start_field' => 'start_mehrlager_trial',
            'reset_field' => 'reset_mehrlager_trial',
            'redirect' => 'index.php',
        ],
        'kundenpreise' => [
            'class' => 'module-license-page--kundenpreise',
            'brand_html' => '<span class="ml-brand-light">Kunden</span><span class="ml-brand-bold">Preislisten</span>',
            'subtitle' => 'Preislisten, Staffeln und Gültigkeiten Pro',
            'price_note' => 'einmalig · inkl. Staffel &amp; Gültigkeit',
            'trial_intro' => 'Testen Sie Kundenpreislisten Pro. Ohne Lizenz bleiben normale VK und die einfache Kundenpreis-Erfassung nutzbar. Test: max. 5 Preislisten.',
            'trial_bullets' => [
                'Preislisten pro Kunde mit Staffel und von–bis',
                'Auflösung bei Belegposition wenn aktiv',
                'Testversion: maximal 5 Preislisten',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für Kundenpreislisten kostet <strong>{price}</strong>.',
            'mail_subject' => 'Kauflizenz Kundenpreise Modul (499 EUR)',
            'start_field' => 'start_kundenpreise_trial',
            'reset_field' => 'reset_kundenpreise_trial',
            'redirect' => 'index.php',
        ],
        'datev' => [
            'class' => 'module-license-page--datev',
            'brand_html' => '<span class="ml-brand-light">BMD</span><span class="ml-brand-bold">&amp; DATEV</span>',
            'subtitle' => 'Transfer MasterDesk → BMD NTCS (optional DATEV EXTF)',
            'price_note' => 'einmalig · Rechnungen &amp; Eingangsrechnungen',
            'trial_intro' => 'Testen Sie den BMD-/DATEV-Export. Ohne Lizenz bleiben bestehende Exports nutzbar. Test: max. 2 Exporte.',
            'trial_bullets' => [
                'BMD-Buchungen &amp; Personenkonten plus DATEV-EXTF',
                'EKR-Konten, AT-Steuercodes, Validierung &amp; Protokoll',
                'Testversion: maximal 2 Exporte',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für DATEV-Export kostet <strong>{price}</strong>.',
            'mail_subject' => 'Kauflizenz DATEV Modul (499 EUR)',
            'start_field' => 'start_datev_trial',
            'reset_field' => 'reset_datev_trial',
            'redirect' => 'index.php',
        ],
        'chargen' => [
            'class' => 'module-license-page--chargen',
            'brand_html' => '<span class="ml-brand-light">Chargen</span><span class="ml-brand-bold">&amp; Serien</span>',
            'subtitle' => 'Chargen-/Serienpflicht und Bewegungszuordnung',
            'price_note' => 'einmalig · inkl. WE-/Inventur-Hinweise',
            'trial_intro' => 'Testen Sie Chargen Pro. Ohne Lizenz bleibt das Lager ohne Chargenpflicht nutzbar. Test: max. 50 Chargen.',
            'trial_bullets' => [
                'Chargen und Seriennummern an Artikeln/Bewegungen',
                'Artikelregeln für Chargen-/Serienpflicht',
                'Testversion: maximal 50 Chargen',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für Chargen &amp; Serien kostet <strong>{price}</strong>.',
            'mail_subject' => 'Kauflizenz Chargen Modul (599 EUR)',
            'start_field' => 'start_chargen_trial',
            'reset_field' => 'reset_chargen_trial',
            'redirect' => 'index.php',
        ],
        'servicevertraege' => [
            'class' => 'module-license-page--servicevertraege',
            'brand_html' => '<span class="ml-brand-light">Service</span><span class="ml-brand-bold">Verträge</span>',
            'subtitle' => 'Wartungsverträge Pro mit Intervall und Fälligkeit',
            'price_note' => 'einmalig · inkl. Fälligkeit &amp; Rechnungsvorschlag',
            'trial_intro' => 'Testen Sie Serviceverträge Pro. Ohne Lizenz bleibt das Wartungsmodul voll nutzbar. Test: max. 15 Verträge.',
            'trial_bullets' => [
                'Verträge mit Intervall und nächster Fälligkeit',
                'Erledigt markieren und Rechnung vorschlagen',
                'Testversion: maximal 15 Verträge',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für Serviceverträge kostet <strong>{price}</strong>.',
            'mail_subject' => 'Kauflizenz Servicevertraege Modul (599 EUR)',
            'start_field' => 'start_servicevertraege_trial',
            'reset_field' => 'reset_servicevertraege_trial',
            'redirect' => 'index.php',
        ],
        'aussendienst_pro' => [
            'class' => 'module-license-page--aussendienst_pro',
            'brand_html' => '<span class="ml-brand-light">Außendienst</span><span class="ml-brand-bold">Pro</span>',
            'subtitle' => 'Einsatzzentrale &amp; Field-Tool für Handwerk &amp; Service',
            'price_note' => 'einmalig · Einsätze, Checklisten, Zeit, Material, Protokoll',
            'trial_intro' => 'Testen Sie Außendienst Pro. Die Field App bleibt ohne Lizenz voll nutzbar – nur Pro-Features sind freigeschaltet.',
            'trial_bullets' => [
                'Einsatzzentrale mit Zuweisung, Priorität und Status-Board',
                'Techniker-Workflow: Navigation, Checkliste, Zeit, Fotos, Signatur',
                'Materialverbrauch mit optionaler Lagerbuchung und Abschlussprotokoll',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für Außendienst Pro kostet <strong>{price}</strong>.',
            'mail_subject' => 'Kauflizenz Aussendienst Pro Modul (699 EUR)',
            'start_field' => 'start_aussendienst_pro_trial',
            'reset_field' => 'reset_aussendienst_pro_trial',
            'redirect' => 'index.php',
        ],
        'disposition' => [
            'class' => 'module-license-page--disposition',
            'brand_html' => '<span class="ml-brand-light">Disposition</span><span class="ml-brand-bold">&amp; Bestellungen</span>',
            'subtitle' => 'Professionelles Upgrade des Bestellwesens: Min/Max, Vorschläge, Engpässe',
            'price_note' => 'einmalig · erweitert das bestehende Bestellwesen',
            'trial_intro' => 'Testen Sie Disposition Pro als Upgrade des Bestellwesens. Ohne Lizenz bleibt das Bestellwesen unverändert nutzbar. Test: max. 100 Dispositionsregeln.',
            'trial_bullets' => [
                'Menü „Disposition & Bestellungen“ mit Tabs Bestellungen · Disposition · Vorschläge · Einstellungen',
                'Min/Max, Sicherheitsbestand, Lieferant, Lieferzeit und Sammelbestellung',
                'Engpass-Priorität, überfällige Lieferungen, optionale Reichweite',
                'Testversion: maximal 100 Regeln',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für Disposition & Bestellungen kostet <strong>{price}</strong>.',
            'mail_subject' => 'Kauflizenz Disposition Modul (549 EUR)',
            'start_field' => 'start_disposition_trial',
            'reset_field' => 'reset_disposition_trial',
            'redirect' => '../purchase_orders/index.php?tab=disposition',
        ],
        'assistant' => [
            'class' => 'module-license-page--assistant',
            'brand_html' => '<span class="ml-brand-light">Helix</span><span class="ml-brand-bold"> ERP-KI</span>',
            'subtitle' => 'Helix – selbstlernende ERP-KI für MasterDesk Pro',
            'price_note' => 'einmalig · inkl. Lernen aus Belegen, Tool-Calling &amp; Sprache',
            'trial_intro' => 'Starten Sie einmalig einen Testzeitraum und nutzen Sie Helix mit Chat, Spracheingabe, selbstlernenden Vorschlägen und Belegaktionen ohne Kauflizenz.',
            'trial_bullets' => [
                'Angebote, Rechnungen, Aufträge, Kunden, Projekte, Termine &amp; mehr per Chat',
                'Selbstlernend: Memory, Knowledge-Index aus dem ERP, Bestätigungs-Metriken',
                'Intelligente Artikelsets (z. B. Pool) aus Historie + Artikelstamm',
                'Optional OpenAI-kompatibler API-Key für volle Intelligenz; sonst Regel-Fallback',
                'Danach Kauflizenz für {price} erforderlich',
                'Test pro Installation nur einmal möglich',
            ],
            'purchase_intro' => 'Die dauerhafte Lizenz für Helix kostet <strong>{price}</strong>. Nach Erhalt des Lizenzschlüssels können Sie diesen unter Einstellungen aktivieren.',
            'mail_subject' => 'Kauflizenz Helix Modul (499 EUR)',
            'start_field' => 'start_assistant_trial',
            'reset_field' => 'reset_assistant_trial',
            'redirect' => 'index.php',
        ],
    ];

    $info = class_exists('License') ? (License::getModuleInfo($moduleKey) ?? []) : [];
    $label = (string) ($info['label'] ?? $moduleKey);
    $priceEur = (int) ($info['price_eur'] ?? 0);
    $safeLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    $defaults = [
        'class' => 'module-license-page--' . preg_replace('/[^a-z0-9_]/', '', $moduleKey),
        'brand_html' => '<span class="ml-brand-bold">' . $safeLabel . '</span>',
        'subtitle' => 'Zusatzmodul für MasterDesk Pro',
        'price_note' => 'einmalig',
        'trial_intro' => 'Starten Sie einmalig einen Testzeitraum und nutzen Sie ' . $safeLabel . ' ohne Kauflizenz.',
        'trial_bullets' => [
            'Voller Funktionsumfang während des Tests',
            'Danach Kauflizenz für {price} erforderlich',
            'Test pro Installation nur einmal möglich',
        ],
        'purchase_intro' => 'Die dauerhafte Lizenz für ' . $safeLabel . ' kostet <strong>{price}</strong>. Nach Erhalt des Lizenzschlüssels können Sie diesen unter Einstellungen aktivieren.',
        'mail_subject' => 'Kauflizenz ' . $label . ($priceEur > 0 ? ' (' . $priceEur . ' EUR)' : ''),
        'start_field' => 'start_' . $moduleKey . '_trial',
        'reset_field' => 'reset_' . $moduleKey . '_trial',
        'redirect' => module_license_entry_href($moduleKey),
    ];

    return isset($themes[$moduleKey]) ? array_merge($defaults, $themes[$moduleKey]) : $defaults;
}

function module_license_entry_href(string $moduleKey): string
{
    $map = [
        'pos' => 'register.php',
        'disposition' => '../purchase_orders/index.php?tab=disposition',
        'calendar' => '../projects/calendar.php',
        'leads' => '../crm_tasks/index.php',
        'mobile_time' => '../time/mobile.php',
        'warehouse_worker' => 'mobile.php',
    ];
    return $map[$moduleKey] ?? 'index.php';
}

/**
 * Gemeinsame Lizenzseite für jedes Katalog-Modul.
 */
function module_license_bootstrap_page(string $moduleKey): void
{
    require_once __DIR__ . '/../modules/auth.php';
    require_once __DIR__ . '/License.php';

    Auth::requireLogin();

    $theme = module_license_theme($moduleKey);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$theme['start_field']])) {
        $result = License::startModuleTrial($moduleKey);
        $param = $result['status'] === 'success' ? 'success' : 'error';
        header('Location: license.php?' . $param . '=' . urlencode((string) $result['message']));
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$theme['reset_field']])) {
        if (!Auth::isMasterUser()) {
            header('Location: license.php?error=' . urlencode('Keine Berechtigung für diese Aktion.'));
            exit;
        }
        $result = License::resetModuleTrial($moduleKey);
        $param = $result['status'] === 'success' ? 'success' : 'error';
        header('Location: license.php?' . $param . '=' . urlencode((string) $result['message']));
        exit;
    }

    if (License::isModuleAccessible($moduleKey)) {
        header('Location: ' . $theme['redirect']);
        exit;
    }

    $info = License::getModuleInfo($moduleKey) ?? [];
    $label = (string) ($info['label'] ?? $moduleKey);
    $email = (string) ($info['contact_email'] ?? 'office@codekreativ.at');
    $url = (string) ($info['contact_url'] ?? License::getShopUrl());
    $priceLabel = (string) ($info['price_label'] ?? '');
    $trialDays = License::getModuleTrialDays($moduleKey);
    $trialStatus = License::getModuleTrialStatus($moduleKey);
    $flashSuccess = trim((string) ($_GET['success'] ?? ''));
    $flashError = trim((string) ($_GET['error'] ?? ''));
    $canStartTrial = License::isLicensed() && ($trialStatus['state'] ?? '') === 'none';
    $canResetTrial = Auth::isMasterUser()
        && in_array($trialStatus['state'] ?? '', ['active', 'expired'], true)
        && !License::isModuleLicensed($moduleKey);

    $moduleTheme = $moduleKey;
    $startTrialField = $theme['start_field'];
    $resetTrialField = $theme['reset_field'];
    $brandHtml = $theme['brand_html'];
    $brandSubtitle = $theme['subtitle'];
    $priceDisplay = module_license_price_display($info, $priceLabel);
    $priceNote = $theme['price_note'];
    $trialIntro = $theme['trial_intro'];
    $trialBullets = module_license_apply_price_placeholders($theme['trial_bullets'], $priceLabel);
    $purchaseIntro = str_replace('{price}', htmlspecialchars($priceLabel, ENT_QUOTES, 'UTF-8'), (string) $theme['purchase_intro']);
    $mailSubject = $theme['mail_subject'];

    $extraCss = '';
    $localCss = __DIR__ . '/../modules/' . $moduleKey . '/assets/' . $moduleKey . '.css';
    if (is_file($localCss)) {
        $extraCss = '<link rel="stylesheet" href="assets/' . htmlspecialchars($moduleKey, ENT_QUOTES, 'UTF-8') . '.css">';
    }
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lizenz – <?php echo htmlspecialchars($label); ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../../assets/css/module_license.css">
    <?php echo $extraCss; ?>
</head>
<body class="module-license-page <?php echo htmlspecialchars($theme['class']); ?>">
<?php include __DIR__ . '/../templates/header.php'; ?>
<?php include __DIR__ . '/../templates/navigation.php'; ?>
<main class="main-content">
    <?php include __DIR__ . '/../templates/partials/module_license_page.php'; ?>
</main>
<?php include __DIR__ . '/../templates/footer.php'; ?>
</body>
</html>
    <?php
}

function module_license_apply_price_placeholders(array $items, string $priceLabel): array
{
    return array_map(static function ($item) use ($priceLabel) {
        return str_replace('{price}', $priceLabel, (string) $item);
    }, $items);
}

function module_license_price_display(array $info, string $priceLabel): string
{
    $priceEur = (int) ($info['price_eur'] ?? 0);
    if ($priceEur > 0) {
        return number_format($priceEur, 0, ',', '.') . ' €';
    }
    if (preg_match('/^([\d.,]+)\s*€/', $priceLabel, $m)) {
        return trim($m[1]) . ' €';
    }
    return $priceLabel;
}
