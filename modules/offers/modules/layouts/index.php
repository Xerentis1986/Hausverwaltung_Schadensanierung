<?php
/**
 * Admin Beleglayout-Editor (MVP)
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/layout_template.class.php';

initDatabase();
Auth::requireAdmin();

function defaultBaseLayout($docType) {
    $titleMap = Settings::getDocumentLayoutTypes();
    $docLabel = mb_strtoupper((string)($titleMap[$docType] ?? strtoupper($docType)), 'UTF-8');
    return [
        'page' => ['width' => 820, 'height' => 1160, 'bg' => '#ffffff'],
        'elements' => [
            // 1:1-Referenzlayout laut offer_AN-2026-0009_3.pdf (verschobene Felder)
            ['id' => 'el-1', 'type' => 'logo', 'x' => 305, 'y' => 20, 'w' => 170, 'h' => 62, 'text' => '', 'fontSize' => 12, 'fontFamily' => 'Arial'],
            ['id' => 'el-2', 'type' => 'text', 'x' => 560, 'y' => 22, 'w' => 235, 'h' => 90, 'text' => 'VAM DESIGN GMBH' . "\n" . 'Donaugasse 3' . "\n" . '3435 Erpersdorf', 'fontSize' => 10, 'fontFamily' => 'Arial'],
            ['id' => 'el-3', 'type' => 'field', 'x' => 24, 'y' => 150, 'w' => 330, 'h' => 96, 'field' => 'customer_block', 'text' => '{customer_block}', 'fontSize' => 12, 'fontFamily' => 'Arial'],
            ['id' => 'el-4', 'type' => 'text', 'x' => 575, 'y' => 130, 'w' => 220, 'h' => 30, 'text' => $docLabel, 'fontSize' => 28, 'fontFamily' => 'Arial Black'],
            ['id' => 'el-5', 'type' => 'field', 'x' => 575, 'y' => 168, 'w' => 220, 'h' => 20, 'field' => 'doc_number', 'text' => '{doc_number}', 'fontSize' => 12, 'fontFamily' => 'Arial'],
            ['id' => 'el-6', 'type' => 'field', 'x' => 24, 'y' => 258, 'w' => 766, 'h' => 22, 'field' => 'items_header', 'text' => 'POS | BEZEICHNUNG | MENGE | EINH. | E-PREIS | GESAMT', 'fontSize' => 10, 'fontFamily' => 'Arial'],
            ['id' => 'el-7', 'type' => 'field', 'x' => 24, 'y' => 288, 'w' => 766, 'h' => 360, 'field' => 'items_table', 'text' => '{items_table}', 'fontSize' => 10, 'fontFamily' => 'Arial'],
            ['id' => 'el-8', 'type' => 'formula', 'x' => 540, 'y' => 705, 'w' => 250, 'h' => 120, 'formula' => 'subtotal,tax,total', 'text' => '{totals}', 'fontSize' => 12, 'fontFamily' => 'Arial'],
            ['id' => 'el-9', 'type' => 'qr', 'x' => 26, 'y' => 1004, 'w' => 88, 'h' => 88, 'text' => '{payment_qr}', 'fontSize' => 9, 'fontFamily' => 'Arial'],
        ],
    ];
}

function ensureAnReferenceTemplatesExist() {
    $types = Settings::getDocumentLayoutTypes();
    foreach ($types as $typeKey => $typeLabel) {
        $existing = LayoutTemplate::getAllByDocType($typeKey);
        $exists = false;
        foreach ($existing as $tpl) {
            if (mb_strtolower(trim((string)($tpl['name'] ?? '')), 'UTF-8') === mb_strtolower('AN Referenzlayout', 'UTF-8')) {
                $exists = true;
                break;
            }
        }
        if ($exists) {
            continue;
        }
        $layout = defaultBaseLayout($typeKey);
        foreach ($layout['elements'] as &$el) {
            if (($el['type'] ?? '') === 'text' && (int)($el['x'] ?? 0) >= 500) {
                $el['text'] = mb_strtoupper((string)$typeLabel, 'UTF-8');
            }
        }
        unset($el);
        LayoutTemplate::save([
            'doc_type' => $typeKey,
            'name' => 'AN Referenzlayout',
            'layout_json' => json_encode($layout, JSON_UNESCAPED_UNICODE),
            'is_active' => 1
        ], null);
    }
}

function ensureBasisAltTemplatesExist() {
    $types = Settings::getDocumentLayoutTypes();
    foreach ($types as $typeKey => $_typeLabel) {
        $existing = LayoutTemplate::getAllByDocType($typeKey);
        $found = false;
        foreach ($existing as $tpl) {
            if (mb_strtolower(trim((string)($tpl['name'] ?? '')), 'UTF-8') === mb_strtolower('Basis Alt', 'UTF-8')) {
                $found = true;
                break;
            }
        }
        if ($found) {
            continue;
        }
        $baseLayout = defaultBaseLayout($typeKey);
        LayoutTemplate::save([
            'doc_type' => $typeKey,
            'name' => 'Basis Alt',
            'layout_json' => json_encode($baseLayout, JSON_UNESCAPED_UNICODE),
            'is_active' => 1
        ], null);
    }
}

function offerReferenceLayoutByDocType($docType) {
    $titleMap = Settings::getDocumentLayoutTypes();
    $docLabel = mb_strtoupper((string)($titleMap[$docType] ?? 'BELEG'), 'UTF-8');
    return [
        'page' => ['width' => 820, 'height' => 1160, 'bg' => '#ffffff'],
        'elements' => [
            ['id' => 'el-1', 'type' => 'logo', 'x' => 305, 'y' => 20, 'w' => 170, 'h' => 62, 'text' => '', 'fontSize' => 12, 'fontFamily' => 'Arial'],
            ['id' => 'el-2', 'type' => 'text', 'x' => 560, 'y' => 22, 'w' => 235, 'h' => 90, 'text' => 'VAM DESIGN GMBH' . "\n" . 'Donaugasse 3' . "\n" . '3435 Erpersdorf', 'fontSize' => 10, 'fontFamily' => 'Arial'],
            ['id' => 'el-3', 'type' => 'field', 'x' => 24, 'y' => 150, 'w' => 330, 'h' => 96, 'field' => 'customer_block', 'text' => '{customer_block}', 'fontSize' => 12, 'fontFamily' => 'Arial'],
            ['id' => 'el-4', 'type' => 'text', 'x' => 575, 'y' => 130, 'w' => 220, 'h' => 30, 'text' => $docLabel, 'fontSize' => 28, 'fontFamily' => 'Arial Black'],
            ['id' => 'el-5', 'type' => 'field', 'x' => 575, 'y' => 168, 'w' => 220, 'h' => 20, 'field' => 'doc_number', 'text' => '{doc_number}', 'fontSize' => 12, 'fontFamily' => 'Arial'],
            ['id' => 'el-6', 'type' => 'field', 'x' => 24, 'y' => 258, 'w' => 766, 'h' => 22, 'field' => 'items_header', 'text' => 'POS | BEZEICHNUNG | MENGE | EINH. | E-PREIS | GESAMT', 'fontSize' => 10, 'fontFamily' => 'Arial'],
            ['id' => 'el-7', 'type' => 'field', 'x' => 24, 'y' => 288, 'w' => 766, 'h' => 360, 'field' => 'items_table', 'text' => '{items_table}', 'fontSize' => 10, 'fontFamily' => 'Arial'],
            ['id' => 'el-8', 'type' => 'formula', 'x' => 540, 'y' => 705, 'w' => 250, 'h' => 120, 'formula' => 'subtotal,tax,total', 'text' => '{totals}', 'fontSize' => 12, 'fontFamily' => 'Arial'],
            ['id' => 'el-9', 'type' => 'qr', 'x' => 26, 'y' => 1004, 'w' => 88, 'h' => 88, 'text' => '{payment_qr}', 'fontSize' => 9, 'fontFamily' => 'Arial'],
        ],
    ];
}

function ensureOfferPdfBasedTemplatesForAllDocTypes() {
    $templateName = 'Musterlayout offer_AN-2026-0009_3';
    $types = Settings::getDocumentLayoutTypes();
    foreach ($types as $typeKey => $_typeLabel) {
        $existing = LayoutTemplate::getAllByDocType($typeKey);
        $targetId = null;
        foreach ($existing as $tpl) {
            if (trim((string)($tpl['name'] ?? '')) === $templateName) {
                $targetId = (int)$tpl['id'];
                break;
            }
        }
        $layout = offerReferenceLayoutByDocType($typeKey);
        $result = LayoutTemplate::save([
            'doc_type' => $typeKey,
            'name' => $templateName,
            'layout_json' => json_encode($layout, JSON_UNESCAPED_UNICODE),
            'is_active' => 1
        ], $targetId);
        if (!empty($result['success']) && !empty($result['id'])) {
            $key = Settings::documentLayoutSettingKey($typeKey);
            if ($key) {
                Settings::set($key, 'tpl:' . (int)$result['id']);
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $action = (string)($_POST['action'] ?? '');
    $docType = (string)($_POST['doc_type'] ?? '');

    if (!LayoutTemplate::isValidDocType($docType)) {
        echo json_encode(['success' => false, 'message' => 'Ungültiger Belegtyp.']);
        exit;
    }

    if ($action === 'list') {
        echo json_encode(['success' => true, 'templates' => LayoutTemplate::getAllByDocType($docType)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'save') {
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $result = LayoutTemplate::save([
            'doc_type' => $docType,
            'name' => (string)($_POST['name'] ?? ''),
            'layout_json' => (string)($_POST['layout_json'] ?? ''),
            'is_active' => 1
        ], $id);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'history') {
        $id = (int)($_POST['id'] ?? 0);
        echo json_encode(['success' => true, 'history' => LayoutTemplate::getVersionHistory($id)], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'rollback') {
        $id = (int)($_POST['id'] ?? 0);
        $version = (int)($_POST['version_no'] ?? 0);
        echo json_encode(LayoutTemplate::rollbackToVersion($id, $version), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'export') {
        $id = (int)($_POST['id'] ?? 0);
        $data = LayoutTemplate::exportTemplate($id);
        if ($data === null) {
            echo json_encode(['success' => false, 'message' => 'Template nicht gefunden.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'import') {
        $name = trim((string)($_POST['name'] ?? ''));
        $json = (string)($_POST['layout_json'] ?? '');
        $decoded = json_decode($json, true);
        $layout = (isset($decoded['layout']) && is_array($decoded['layout'])) ? $decoded['layout'] : $decoded;
        echo json_encode(LayoutTemplate::importTemplate($docType, $name, $layout), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        echo json_encode(LayoutTemplate::delete($id), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'base_layout') {
        echo json_encode(['success' => true, 'layout' => defaultBaseLayout($docType)], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'install_offer_reference_templates') {
        ensureOfferPdfBasedTemplatesForAllDocTypes();
        echo json_encode(['success' => true, 'message' => 'Musterlayout wurde für alle Belegtypen installiert.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unbekannte Aktion.']);
    exit;
}

$docTypes = Settings::getDocumentLayoutTypes();
ensureAnReferenceTemplatesExist();
ensureBasisAltTemplatesExist();
ensureOfferPdfBasedTemplatesForAllDocTypes();
$docType = (string)($_GET['doc_type'] ?? 'offer');
if (!isset($docTypes[$docType])) {
    $docType = 'offer';
}
$templates = LayoutTemplate::getAllByDocType($docType);
$companyData = Settings::getCompanyData();
$companyLogoWebPath = '';
if (!empty($companyData['logo'])) {
    $companyLogoWebPath = '../../' . ltrim((string)$companyData['logo'], '/');
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Beleglayout-Editor - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .layout-wrap{display:grid;grid-template-columns:360px 1fr;gap:14px}
        .layout-panel{background:#fff;border:1px solid #ddd;border-radius:8px;padding:12px}
        .layout-canvas-wrap{overflow:auto;background:#f4f4f4;padding:12px;border-radius:8px}
        .layout-canvas{position:relative;margin:0 auto;background:#fff;border:1px solid #bbb;width:820px;height:1160px}
        .layout-el{position:absolute;border:1px dashed #999;padding:4px;cursor:move;user-select:none;background:rgba(255,255,255,.85);overflow:hidden}
        .layout-el.active{border:2px solid #007bff}
        .layout-el .badge{font-size:10px;display:inline-block;margin-bottom:2px}
        .layout-resize-handle{position:absolute;right:1px;bottom:1px;width:12px;height:12px;background:#007bff;border-radius:2px;cursor:nwse-resize;z-index:6}
        .row{display:flex;gap:8px;margin-bottom:8px}
        .row > *{flex:1}
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Beleglayout-Editor (Admin)</h1>
        <a href="../settings/index.php?tab=company" class="btn btn-secondary">← Zurück zu Einstellungen</a>
    </div>

    <div class="layout-wrap">
        <div class="layout-panel">
            <div class="form-group">
                <label>Belegtyp</label>
                <select id="docTypeSelect">
                    <?php foreach ($docTypes as $k => $lbl): ?>
                        <option value="<?php echo htmlspecialchars($k); ?>" <?php echo $k === $docType ? 'selected' : ''; ?>><?php echo htmlspecialchars($lbl); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Template</label>
                <select id="templateSelect">
                    <option value="base">Basislayout (derzeitiges Design)</option>
                    <?php foreach ($templates as $tpl): ?>
                        <option value="tpl:<?php echo (int)$tpl['id']; ?>" data-json="<?php echo htmlspecialchars($tpl['layout_json']); ?>" data-name="<?php echo htmlspecialchars($tpl['name']); ?>">
                            <?php echo htmlspecialchars($tpl['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="row">
                <button class="btn btn-secondary" id="btnLoadBase" type="button">Basislayout laden</button>
                <button class="btn btn-secondary" id="btnNewFromCurrent" type="button">Neu aus aktuellem</button>
            </div>
            <div class="row">
                <button class="btn btn-secondary" id="btnInstallOfferTemplate" type="button">Musterlayout offer_AN-2026-0009_3 installieren</button>
            </div>
            <div class="form-group">
                <label>Template-Name</label>
                <input id="templateName" type="text" placeholder="z. B. Rechnung modern">
            </div>
            <div class="row">
                <button class="btn btn-primary" id="btnSave" type="button">Template speichern</button>
                <button class="btn btn-danger" id="btnDelete" type="button">Template löschen</button>
            </div>
            <div class="row">
                <button class="btn btn-secondary" id="btnExport" type="button">Export JSON</button>
                <button class="btn btn-secondary" id="btnImport" type="button">Import JSON</button>
            </div>
            <div class="row">
                <button class="btn btn-secondary" id="btnHistory" type="button">Versionen</button>
                <button class="btn btn-secondary" id="btnValidate" type="button">Layout prüfen</button>
            </div>
            <div class="form-group">
                <label>Import / Export JSON</label>
                <textarea id="importExportJson" rows="4" placeholder='{"meta":{"name":"..."},"layout":{"page":...,"elements":[...]}}'></textarea>
            </div>
            <hr>
            <h3>Elemente</h3>
            <div class="form-group">
                <label>Test-Szenario Vorschau</label>
                <select id="scenarioSelect">
                    <option value="invoice">Rechnung Standard</option>
                    <option value="down_payment">Anzahlungsrechnung</option>
                    <option value="many_items">Viele Positionen</option>
                    <option value="zero_tax">0% USt</option>
                </select>
            </div>
            <div class="row">
                <button class="btn btn-secondary" type="button" data-add="text">Text</button>
                <button class="btn btn-secondary" type="button" data-add="field">Feld</button>
                <button class="btn btn-secondary" type="button" data-add="formula">Formel</button>
            </div>
            <div class="row">
                <button class="btn btn-secondary" type="button" data-add="image">Bild</button>
                <button class="btn btn-secondary" type="button" data-add="logo">Logo</button>
                <button class="btn btn-secondary" type="button" data-add="qr">QR</button>
            </div>
            <div class="form-group">
                <label>Eigenschaften (selektiertes Element)</label>
                <input id="propText" type="text" placeholder="Text/Feld/Formel/SRC">
            </div>
            <div class="row">
                <input id="propFontSize" type="number" min="8" max="72" value="12" placeholder="Schriftgröße">
                <input id="propFontFamily" type="text" value="Arial" placeholder="Schriftart">
            </div>
            <div class="row">
                <input id="propX" type="number" placeholder="X">
                <input id="propY" type="number" placeholder="Y">
                <input id="propW" type="number" placeholder="Breite">
                <input id="propH" type="number" placeholder="Höhe">
            </div>
            <div class="row">
                <button class="btn btn-secondary" id="btnApplyProps" type="button">Eigenschaften anwenden</button>
                <button class="btn btn-danger" id="btnRemoveEl" type="button">Element entfernen</button>
            </div>
            <div class="row">
                <button class="btn btn-secondary" id="btnAlignLeft" type="button">Links ausrichten</button>
                <button class="btn btn-secondary" id="btnAlignTop" type="button">Oben ausrichten</button>
                <button class="btn btn-secondary" id="btnSameWidth" type="button">Gleiche Breite</button>
            </div>
            <div class="row">
                <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" id="snapToggle" checked> Snap</label>
                <input id="snapSize" type="number" min="1" max="100" value="8" placeholder="Grid">
            </div>
            <small class="hint">Drag & Drop: Elemente direkt auf der Fläche verschieben. Für Felder Platzhalter wie {doc_number}, {customer_block}, {items_table}, {total} verwenden.</small>
            <hr>
            <h3>Platzhaltercodes</h3>
            <div class="hint" style="line-height:1.5;">
                <strong>Feld-Platzhalter (Text/Feld):</strong><br>
                <code>{doc_number}</code> - Belegnummer<br>
                <code>{doc_title}</code> - Belegtitel (z. B. RECHNUNG)<br>
                <code>{doc_subline}</code> - Untertitel (z. B. "zu Auftrag ...")<br>
                <code>{customer_block}</code> - Kundenblock komplett<br>
                <code>{company_name}</code> - Firmenname<br>
                <code>{company_iban}</code> - IBAN<br>
                <code>{company_bic}</code> - BIC<br>
                <code>{date}</code> - Belegdatum<br>
                <code>{subtotal}</code> - Nettobetrag<br>
                <code>{tax}</code> - Steuerbetrag<br>
                <code>{total}</code> - Gesamtbetrag<br>
                <code>{payment_qr}</code> - QR-Zahlungsdaten (IBAN|Belegnummer|Betrag)<br>
                <br>
                <strong>Layout-Anker (strukturgebend):</strong><br>
                <code>{items_header}</code> - Tabellenkopf Positionen<br>
                <code>{items_table}</code> - Positionsbereich<br>
                <code>{totals}</code> - Summenbereich<br>
                <br>
                <strong>Formel-Element:</strong><br>
                Formelfelder als CSV eintragen, z. B. <code>subtotal,tax,total</code> oder <code>subtotal,discount,tax,total</code>.<br>
                Verfügbare Formel-Keys: <code>subtotal</code>, <code>discount</code>, <code>tax</code>, <code>total</code>.<br>
                <br>
                <strong>Bild/Logo/QR:</strong><br>
                - <em>Logo</em> ohne Quelle nutzt automatisch das hochgeladene Firmenlogo.<br>
                - <em>Bild</em> erwartet eine Bildquelle (Pfad/URL).<br>
                - <em>QR</em> mit <code>{payment_qr}</code> erzeugt Zahlungs-QR-Daten.
            </div>
        </div>
        <div class="layout-panel">
            <div class="layout-canvas-wrap">
                <div class="layout-canvas" id="layoutCanvas"></div>
            </div>
        </div>
    </div>
</main>
<script>
(() => {
  const canvas = document.getElementById('layoutCanvas');
  const docTypeSelect = document.getElementById('docTypeSelect');
  const templateSelect = document.getElementById('templateSelect');
  const templateName = document.getElementById('templateName');
  const btnInstallOfferTemplate = document.getElementById('btnInstallOfferTemplate');
  const importExportJson = document.getElementById('importExportJson');
  const scenarioSelect = document.getElementById('scenarioSelect');
  const snapToggle = document.getElementById('snapToggle');
  const snapSizeInput = document.getElementById('snapSize');
  const uploadedCompanyLogo = <?php echo json_encode($companyLogoWebPath, JSON_UNESCAPED_UNICODE); ?>;
  let currentTemplateId = null;
  let selectedId = null;
  let layout = { page: { width: 820, height: 1160 }, elements: [] };
  const sampleFields = {
    doc_number: 'RE-2026-0042',
    customer_block: 'MUSTER GMBH\nMax Mustermann\nMusterstraße 1\n1010 Wien',
    items_header: 'POS | BEZEICHNUNG | MENGE | EINH. | E-PREIS | GESAMT',
    items_table: '1 | Marmorfliese Carrara | 18,00 | m² | 69,90 € | 1.258,20 €\n2 | Verlegung inkl. Kleber | 18,00 | m² | 45,00 € | 810,00 €\n3 | Silikonfugen | 12,00 | lfm | 9,50 € | 114,00 €',
    total: '2.182,20 €',
    subtotal: '1.818,50 €',
    tax: '363,70 €',
    payment_qr: 'AT611904300234573201|RE-2026-0042|2182.20'
  };

  function uid() { return 'el-' + Math.random().toString(36).slice(2, 10); }
  function clamp(v, min, max) { return Math.max(min, Math.min(max, v)); }
  function snap(v) {
    if (!snapToggle || !snapToggle.checked) return v;
    const size = Math.max(1, parseInt((snapSizeInput?.value || '8'), 10) || 8);
    return Math.round(v / size) * size;
  }
  function getSelected() { return layout.elements.find(e => e.id === selectedId) || null; }
  function sampleFormulaText(formula) {
    const keys = String(formula || 'subtotal,tax,total').split(',').map(s => s.trim()).filter(Boolean);
    const lines = [];
    keys.forEach(k => {
      if (k === 'subtotal') lines.push('Netto: 1.818,50 €');
      else if (k === 'discount') lines.push('Rabatt: 0,00 €');
      else if (k === 'tax') lines.push('USt: 363,70 €');
      else if (k === 'total') lines.push('Brutto: 2.182,20 €');
    });
    return lines.length ? lines.join('\n') : 'Brutto: 2.182,20 €';
  }
  function resolvePreviewText(el) {
    if (el.type === 'formula') return sampleFormulaText(el.formula || el.text);
    if (el.type === 'field') return sampleFields[el.field || ''] || (el.text || '{field}');
    const txt = String(el.text || '');
    const m = txt.match(/^\{([a-zA-Z0-9_]+)\}$/);
    if (m) return sampleFields[m[1]] || txt;
    return txt || el.field || el.formula || el.src || '';
  }
  function applyScenario(name) {
    if (name === 'down_payment') {
      sampleFields.doc_number = 'RE-2026-0042';
      sampleFields.doc_title = 'ANZAHLUNGSRECHNUNG';
      sampleFields.doc_subline = 'zu Auftrag AU-2026-0013';
      sampleFields.tax = '303,37 €';
      sampleFields.total = '2.123,57 €';
    } else if (name === 'many_items') {
      sampleFields.items_table = '1 | Position A | 2,00 | Stk | 99,00 € | 198,00 €\n2 | Position B | 4,00 | Stk | 55,00 € | 220,00 €\n3 | Position C | 6,00 | Stk | 42,00 € | 252,00 €\n4 | Position D | 8,00 | Stk | 30,00 € | 240,00 €\n5 | Position E | 1,00 | Pauschal | 1.299,00 € | 1.299,00 €';
    } else if (name === 'zero_tax') {
      sampleFields.tax = '0,00 €';
      sampleFields.total = '1.818,50 €';
    } else {
      sampleFields.doc_title = 'RECHNUNG';
      sampleFields.doc_subline = '';
      sampleFields.tax = '363,70 €';
      sampleFields.total = '2.182,20 €';
    }
  }
  function validateLayout() {
    const errors = [];
    if (!layout || !Array.isArray(layout.elements)) errors.push('Layout-Struktur fehlt.');
    const hasItems = (layout.elements || []).some(e => (e.field || '') === 'items_table');
    const hasTotals = (layout.elements || []).some(e => (e.field || '') === 'totals' || (e.text || '') === '{totals}');
    if (!hasItems) errors.push('Anker {items_table} fehlt.');
    if (!hasTotals) errors.push('Anker {totals} fehlt.');
    (layout.elements || []).forEach((el, i) => {
      if ((el.w || 0) < 24 || (el.h || 0) < 18) errors.push('Element #' + (i + 1) + ' ist zu klein.');
      if ((el.x || 0) < 0 || (el.y || 0) < 0) errors.push('Element #' + (i + 1) + ' liegt außerhalb.');
    });
    return errors;
  }

  function render() {
    canvas.style.width = (layout.page?.width || 820) + 'px';
    canvas.style.height = (layout.page?.height || 1160) + 'px';
    canvas.innerHTML = '';
    (layout.elements || []).forEach(el => {
      const node = document.createElement('div');
      node.className = 'layout-el' + (el.id === selectedId ? ' active' : '');
      node.dataset.id = el.id;
      node.style.left = (el.x || 0) + 'px';
      node.style.top = (el.y || 0) + 'px';
      node.style.width = (el.w || 120) + 'px';
      node.style.height = (el.h || 40) + 'px';
      node.style.fontSize = (el.fontSize || 12) + 'px';
      node.style.fontFamily = el.fontFamily || 'Arial';
      const b = document.createElement('div');
      b.className = 'badge';
      b.textContent = el.type || 'text';
      const c = document.createElement('div');
      c.style.whiteSpace = 'pre-wrap';
      c.style.lineHeight = '1.2';
      if (el.type === 'logo' || el.type === 'image') {
        const src = (el.src || '').trim() || (el.type === 'logo' ? uploadedCompanyLogo : '');
        if (src) {
          const img = document.createElement('img');
          img.src = src;
          img.alt = el.type;
          img.style.maxWidth = '100%';
          img.style.maxHeight = '100%';
          img.style.objectFit = 'contain';
          c.appendChild(img);
        } else {
          c.textContent = el.type === 'logo' ? 'Kein Firmenlogo hochgeladen' : 'Bildquelle fehlt';
        }
      } else if (el.type === 'qr') {
        const qr = document.createElement('div');
        qr.style.width = Math.max(24, Math.min((el.w || 90) - 14, 90)) + 'px';
        qr.style.height = qr.style.width;
        qr.style.background = 'repeating-linear-gradient(45deg,#222 0,#222 2px,#fff 2px,#fff 4px)';
        qr.style.border = '1px solid #555';
        c.appendChild(qr);
        const label = document.createElement('div');
        label.style.fontSize = '10px';
        label.style.marginTop = '4px';
        label.textContent = 'QR: ' + (resolvePreviewText(el) || sampleFields.payment_qr);
        c.appendChild(label);
      } else {
        c.textContent = resolvePreviewText(el);
      }
      node.appendChild(b); node.appendChild(c);
      const resizeHandle = document.createElement('div');
      resizeHandle.className = 'layout-resize-handle';
      resizeHandle.title = 'Skalieren';
      node.appendChild(resizeHandle);
      canvas.appendChild(node);
      attachDrag(node);
      node.addEventListener('click', () => { selectedId = el.id; syncProps(); render(); });
    });
  }

  function syncProps() {
    const el = getSelected();
    document.getElementById('propText').value = el ? (el.text || el.field || el.formula || el.src || '') : '';
    document.getElementById('propFontSize').value = el ? (el.fontSize || 12) : 12;
    document.getElementById('propFontFamily').value = el ? (el.fontFamily || 'Arial') : 'Arial';
    document.getElementById('propX').value = el ? (el.x || 0) : '';
    document.getElementById('propY').value = el ? (el.y || 0) : '';
    document.getElementById('propW').value = el ? (el.w || 120) : '';
    document.getElementById('propH').value = el ? (el.h || 40) : '';
  }

  function attachDrag(node) {
    let drag = null;
    let resize = null;
    node.addEventListener('mousedown', e => {
      if (e.button !== 0) return;
      if (e.target && e.target.classList && e.target.classList.contains('layout-resize-handle')) return;
      const id = node.dataset.id;
      const el = layout.elements.find(x => x.id === id);
      if (!el) return;
      selectedId = id;
      syncProps();
      render();
      drag = { startX: e.clientX, startY: e.clientY, x: el.x || 0, y: el.y || 0 };
      e.preventDefault();
    });
    const resizeHandle = node.querySelector('.layout-resize-handle');
    if (resizeHandle) {
      resizeHandle.addEventListener('mousedown', e => {
        if (e.button !== 0) return;
        const id = node.dataset.id;
        const el = layout.elements.find(x => x.id === id);
        if (!el) return;
        selectedId = id;
        syncProps();
        render();
        resize = {
          startX: e.clientX,
          startY: e.clientY,
          w: el.w || 120,
          h: el.h || 40,
          x: el.x || 0,
          y: el.y || 0
        };
        e.preventDefault();
        e.stopPropagation();
      });
    }
    window.addEventListener('mousemove', e => {
      if (!drag) return;
      const el = getSelected();
      if (!el) return;
      const dx = e.clientX - drag.startX;
      const dy = e.clientY - drag.startY;
      el.x = clamp(snap(Math.round(drag.x + dx)), 0, (layout.page.width || 820) - (el.w || 120));
      el.y = clamp(snap(Math.round(drag.y + dy)), 0, (layout.page.height || 1160) - (el.h || 40));
      syncProps();
      render();
    });
    window.addEventListener('mousemove', e => {
      if (!resize) return;
      const el = getSelected();
      if (!el) return;
      const dx = e.clientX - resize.startX;
      const dy = e.clientY - resize.startY;
      const maxW = (layout.page.width || 820) - (resize.x || 0);
      const maxH = (layout.page.height || 1160) - (resize.y || 0);
      el.w = clamp(snap(Math.round((resize.w || 120) + dx)), 24, maxW);
      el.h = clamp(snap(Math.round((resize.h || 40) + dy)), 18, maxH);
      syncProps();
      render();
    });
    window.addEventListener('mouseup', () => { drag = null; resize = null; });
  }

  async function post(action, data = {}) {
    const body = new URLSearchParams();
    body.set('action', action);
    body.set('doc_type', docTypeSelect.value);
    Object.keys(data).forEach(k => body.set(k, data[k]));
    const res = await fetch('index.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }, body: body.toString() });
    return await res.json();
  }

  async function loadBase() {
    const r = await post('base_layout');
    if (!r.success) return alert(r.message || 'Fehler beim Laden des Basislayouts');
    layout = r.layout || { page: { width: 820, height: 1160 }, elements: [] };
    currentTemplateId = null;
    selectedId = null;
    templateSelect.value = 'base';
    templateName.value = '';
    render(); syncProps();
  }

  async function reloadTemplates() {
    const r = await post('list');
    if (!r.success) return;
    const old = templateSelect.value;
    templateSelect.innerHTML = '<option value="base">Basislayout (derzeitiges Design)</option>';
    (r.templates || []).forEach(t => {
      const o = document.createElement('option');
      o.value = 'tpl:' + t.id;
      o.dataset.json = t.layout_json || '';
      o.dataset.name = t.name || '';
      o.textContent = t.name || ('Template #' + t.id);
      templateSelect.appendChild(o);
    });
    if ([...templateSelect.options].some(o => o.value === old)) templateSelect.value = old;
  }

  templateSelect.addEventListener('change', () => {
    const v = templateSelect.value;
    if (v === 'base') return loadBase();
    const opt = templateSelect.selectedOptions[0];
    currentTemplateId = v.replace('tpl:', '');
    templateName.value = opt.dataset.name || '';
    try {
      layout = JSON.parse(opt.dataset.json || '{}');
      if (!layout.elements) layout.elements = [];
      if (!layout.page) layout.page = { width: 820, height: 1160 };
    } catch (e) {
      layout = { page: { width: 820, height: 1160 }, elements: [] };
    }
    selectedId = null;
    render(); syncProps();
  });

  docTypeSelect.addEventListener('change', () => {
    window.location.href = 'index.php?doc_type=' + encodeURIComponent(docTypeSelect.value);
  });

  document.querySelectorAll('[data-add]').forEach(btn => btn.addEventListener('click', () => {
    const type = btn.dataset.add;
    const el = { id: uid(), type, x: 40, y: 40, w: 220, h: 50, fontSize: 12, fontFamily: 'Arial', text: type.toUpperCase() };
    if (type === 'field') { el.field = 'doc_number'; el.text = '{doc_number}'; }
    if (type === 'formula') { el.formula = 'total'; el.text = '{total}'; }
    if (type === 'image') { el.src = ''; el.text = 'Bildquelle'; }
    if (type === 'logo') { el.src = uploadedCompanyLogo || ''; el.text = 'Firmenlogo'; }
    if (type === 'qr') { el.text = '{payment_qr}'; }
    layout.elements.push(el);
    selectedId = el.id;
    render(); syncProps();
  }));

  document.getElementById('btnApplyProps').addEventListener('click', () => {
    const el = getSelected();
    if (!el) return;
    const txt = document.getElementById('propText').value || '';
    if (el.type === 'field') el.field = txt.replace(/[{}]/g, '');
    if (el.type === 'formula') el.formula = txt;
    if (el.type === 'image' || el.type === 'logo') el.src = txt;
    el.text = txt;
    el.fontSize = parseInt(document.getElementById('propFontSize').value || '12', 10) || 12;
    el.fontFamily = document.getElementById('propFontFamily').value || 'Arial';
    el.x = parseInt(document.getElementById('propX').value || '0', 10) || 0;
    el.y = parseInt(document.getElementById('propY').value || '0', 10) || 0;
    el.w = parseInt(document.getElementById('propW').value || '120', 10) || 120;
    el.h = parseInt(document.getElementById('propH').value || '40', 10) || 40;
    render();
  });

  document.getElementById('btnRemoveEl').addEventListener('click', () => {
    if (!selectedId) return;
    layout.elements = layout.elements.filter(e => e.id !== selectedId);
    selectedId = null;
    render(); syncProps();
  });

  document.getElementById('btnLoadBase').addEventListener('click', loadBase);
  document.getElementById('btnNewFromCurrent').addEventListener('click', () => {
    currentTemplateId = null;
    templateSelect.value = 'base';
    templateName.value = '';
    alert('Neues Template: gib einen Namen ein und speichere.');
  });
  document.getElementById('btnSave').addEventListener('click', async () => {
    const name = (templateName.value || '').trim();
    if (!name) return alert('Bitte Template-Namen eingeben.');
    const r = await post('save', { id: currentTemplateId || '', name, layout_json: JSON.stringify(layout) });
    if (!r.success) return alert(r.message || 'Speichern fehlgeschlagen');
    currentTemplateId = String(r.id || '');
    await reloadTemplates();
    templateSelect.value = 'tpl:' + currentTemplateId;
    alert('Template gespeichert.');
  });
  document.getElementById('btnDelete').addEventListener('click', async () => {
    if (!currentTemplateId) return alert('Nur gespeicherte Templates können gelöscht werden.');
    if (!confirm('Template wirklich löschen?')) return;
    const r = await post('delete', { id: currentTemplateId });
    if (!r.success) return alert(r.message || 'Löschen fehlgeschlagen');
    currentTemplateId = null;
    await reloadTemplates();
    await loadBase();
  });
  if (btnInstallOfferTemplate) {
    btnInstallOfferTemplate.addEventListener('click', async () => {
      const r = await post('install_offer_reference_templates');
      if (!r.success) return alert(r.message || 'Musterlayout konnte nicht installiert werden.');
      await reloadTemplates();
      const wanted = [...templateSelect.options].find(o => (o.textContent || '').trim() === 'Musterlayout offer_AN-2026-0009_3');
      if (wanted) {
        templateSelect.value = wanted.value;
        templateSelect.dispatchEvent(new Event('change'));
      }
      alert(r.message || 'Musterlayout installiert.');
    });
  }
  document.getElementById('btnValidate').addEventListener('click', () => {
    const errors = validateLayout();
    if (!errors.length) return alert('Layout-Prüfung erfolgreich: keine kritischen Probleme gefunden.');
    alert('Layout-Prüfung:\n- ' + errors.join('\n- '));
  });
  document.getElementById('btnExport').addEventListener('click', async () => {
    if (!currentTemplateId) return alert('Bitte zuerst ein gespeichertes Template wählen.');
    const r = await post('export', { id: currentTemplateId });
    if (!r.success) return alert(r.message || 'Export fehlgeschlagen');
    importExportJson.value = JSON.stringify(r.data, null, 2);
  });
  document.getElementById('btnImport').addEventListener('click', async () => {
    const raw = (importExportJson.value || '').trim();
    if (!raw) return alert('Bitte JSON für den Import einfügen.');
    let parsed;
    try { parsed = JSON.parse(raw); } catch (e) { return alert('Ungültiges JSON.'); }
    const importName = (parsed?.meta?.name || templateName.value || 'Importiertes Template').trim();
    const r = await post('import', { name: importName, layout_json: JSON.stringify(parsed) });
    if (!r.success) return alert(r.message || 'Import fehlgeschlagen');
    await reloadTemplates();
    templateSelect.value = 'tpl:' + String(r.id);
    templateSelect.dispatchEvent(new Event('change'));
    alert('Template importiert.');
  });
  document.getElementById('btnHistory').addEventListener('click', async () => {
    if (!currentTemplateId) return alert('Bitte zuerst ein gespeichertes Template wählen.');
    const r = await post('history', { id: currentTemplateId });
    if (!r.success) return alert('Versionen konnten nicht geladen werden.');
    const list = (r.history || []).slice(0, 10).map(v => `v${v.version_no} - ${v.action_type} - ${v.created_at}`).join('\n');
    const target = prompt('Versionen:\n' + (list || 'Keine Versionen') + '\n\nRollback auf Versionsnummer (leer = abbrechen):');
    if (!target) return;
    const num = parseInt(target, 10);
    if (!num) return alert('Ungültige Versionsnummer.');
    const rb = await post('rollback', { id: currentTemplateId, version_no: String(num) });
    if (!rb.success) return alert(rb.message || 'Rollback fehlgeschlagen');
    await reloadTemplates();
    templateSelect.value = 'tpl:' + currentTemplateId;
    templateSelect.dispatchEvent(new Event('change'));
    alert('Rollback durchgeführt.');
  });
  document.getElementById('btnAlignLeft').addEventListener('click', () => {
    const sel = getSelected();
    if (!sel) return alert('Bitte ein Element markieren.');
    const targetX = sel.x || 0;
    (layout.elements || []).forEach(e => { if (e.id !== sel.id) e.x = targetX; });
    render(); syncProps();
  });
  document.getElementById('btnAlignTop').addEventListener('click', () => {
    const sel = getSelected();
    if (!sel) return alert('Bitte ein Element markieren.');
    const targetY = sel.y || 0;
    (layout.elements || []).forEach(e => { if (e.id !== sel.id) e.y = targetY; });
    render(); syncProps();
  });
  document.getElementById('btnSameWidth').addEventListener('click', () => {
    const sel = getSelected();
    if (!sel) return alert('Bitte ein Element markieren.');
    const targetW = sel.w || 120;
    (layout.elements || []).forEach(e => { if (e.id !== sel.id) e.w = targetW; });
    render(); syncProps();
  });
  if (scenarioSelect) {
    scenarioSelect.addEventListener('change', () => {
      applyScenario(scenarioSelect.value || 'invoice');
      render();
    });
  }

  applyScenario((scenarioSelect && scenarioSelect.value) ? scenarioSelect.value : 'invoice');
  if (templateSelect.value === 'base') loadBase();
  else templateSelect.dispatchEvent(new Event('change'));
})();
</script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>

