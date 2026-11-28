<?php
/**
 * Steuerberater-Export (ZIP)
 * - Ausgangsbelege: Rechnungen inkl. verknüpfter Gutschriften/Stornohinweise
 * - Eingangsbelege: Ausgaben inkl. Belegdateien
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);
@set_time_limit(0);
@ini_set('max_execution_time', '0');

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/pdf_export.php';
require_once __DIR__ . '/pdf_snapshot_store.php';
require_once __DIR__ . '/../invoices/invoice.class.php';
require_once __DIR__ . '/../invoices/credit_note.class.php';
require_once __DIR__ . '/../expenses/expense.class.php';

initDatabase();
Auth::requireLogin();

function txSanitize($value) {
    $v = trim((string)$value);
    if ($v === '') return 'Unbekannt';
    $v = preg_replace('/[^\p{L}\p{N}\-_\. ]/u', '_', $v);
    $v = preg_replace('/\s+/', '_', $v);
    return substr($v, 0, 90);
}

function txRenderPdfBinaryFromHtml($html) {
    $composerAutoload = __DIR__ . '/../../vendor/autoload.php';
    if (is_file($composerAutoload)) {
        require_once $composerAutoload;
    }
    if (class_exists(\Dompdf\Dompdf::class)) {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', true);
        $options->set('defaultFont', 'Helvetica');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        return $dompdf->output();
    }

    $tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
    if (!is_file($tcpdfPath)) {
        throw new Exception('Keine PDF-Bibliothek verfügbar (dompdf/tcpdf).');
    }
    require_once $tcpdfPath;
    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(10, 10, 12);
    $pdf->AddPage();
    $pdf->writeHTML($html, true, false, true, false, '');
    return $pdf->Output('', 'S');
}

function txRenderDocumentPdfBinary($type, $id) {
    $html = exportDocumentPDF($type, $id);
    return txRenderPdfBinaryFromHtml($html);
}

function txRenderExactDocumentPdfBinary($type, $id) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host === '') {
        throw new Exception('Host für PDF-Endpunkt nicht verfügbar.');
    }

    $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    // tax_export.php liegt in /modules/documents -> Ziel ist /modules/documents/pdf.php
    $pdfUrl = $scheme . '://' . $host . $basePath . '/pdf.php?type=' . rawurlencode($type) . '&id=' . intval($id);

    if (!function_exists('curl_init')) {
        throw new Exception('cURL ist nicht verfügbar.');
    }

    static $ch = null;
    $reuseHandle = true;
    $hasValidHandle = is_resource($ch) || (is_object($ch) && get_class($ch) === 'CurlHandle');
    if ($ch === null || !$hasValidHandle) {
        $ch = curl_init();
    }
    if (!$ch) {
        throw new Exception('cURL konnte nicht initialisiert werden.');
    }
    if (!function_exists('curl_reset')) {
        // Auf älteren PHP-Versionen kein Handle-Reuse erzwingen
        $reuseHandle = false;
        $ch = curl_init();
        if (!$ch) {
            throw new Exception('cURL konnte nicht initialisiert werden.');
        }
    } else {
        curl_reset($ch);
    }

    curl_setopt_array($ch, [
        CURLOPT_URL => $pdfUrl,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_FORBID_REUSE => false,
        CURLOPT_FRESH_CONNECT => false,
        CURLOPT_COOKIE => session_name() . '=' . session_id(),
        CURLOPT_HTTPHEADER => ['Accept: application/pdf']
    ]);
    $body = curl_exec($ch);
    $httpCode = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
    $curlErr = curl_error($ch);
    if (!$reuseHandle) {
        curl_close($ch);
    }

    if (!is_string($body) || $body === '' || $httpCode >= 400 || strpos($body, '%PDF') !== 0) {
        $msg = 'PDF-Endpunkt fehlgeschlagen';
        if ($httpCode > 0) $msg .= ' (HTTP ' . $httpCode . ')';
        if ($curlErr !== '') $msg .= ': ' . $curlErr;
        throw new Exception($msg);
    }

    return $body;
}

function txZipAddBinaryFast($zip, $path, $binary) {
    $zip->addFromString($path, $binary);
    if (defined('ZipArchive::CM_STORE') && method_exists($zip, 'setCompressionName')) {
        // PDFs/Binärdateien sind meist bereits komprimiert -> "store" ist deutlich schneller.
        $zip->setCompressionName($path, ZipArchive::CM_STORE);
    }
}

function txZipAddFileFast($zip, $localPath, $zipPath) {
    $zip->addFile($localPath, $zipPath);
    if (defined('ZipArchive::CM_STORE') && method_exists($zip, 'setCompressionName')) {
        $zip->setCompressionName($zipPath, ZipArchive::CM_STORE);
    }
}

function txRenderCreditNotePdfBinary($creditNoteId, $company) {
    $doc = CreditNote::getById($creditNoteId);
    if (!$doc) {
        throw new Exception('Gutschrift nicht gefunden.');
    }
    $items = CreditNote::getItems($creditNoteId);
    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
        body{font-family:Arial,sans-serif;font-size:11px;color:#222;}
        h1{font-size:20px;margin:0 0 8px 0;}
        .meta{margin:0 0 14px 0;}
        table{width:100%;border-collapse:collapse;}
        th,td{border:1px solid #ddd;padding:6px;}
        th{background:#f4f4f4;}
        .number{text-align:right;}
    </style></head><body>';
    $html .= '<h1>Gutschrift ' . htmlspecialchars($doc['credit_note_number'] ?? '') . '</h1>';
    $html .= '<div class="meta"><strong>' . htmlspecialchars($company['name'] ?? 'Firma') . '</strong><br>'
        . 'Kunde: ' . htmlspecialchars($doc['company_name'] ?? '') . '<br>'
        . 'Bezug Rechnung: ' . htmlspecialchars($doc['ref_invoice_number'] ?? '') . '<br>'
        . 'Datum: ' . (!empty($doc['credit_date']) ? date('d.m.Y', strtotime($doc['credit_date'])) : '-') . '</div>';
    $html .= '<table><thead><tr><th>Pos.</th><th>Beschreibung</th><th class="number">Menge</th><th class="number">Preis</th><th class="number">Gesamt</th></tr></thead><tbody>';
    foreach ($items as $it) {
        $html .= '<tr><td>' . (int)($it['position'] ?? 0) . '</td><td>' . htmlspecialchars($it['description'] ?? '') . '</td>'
            . '<td class="number">' . number_format((float)($it['quantity'] ?? 0), 2, ',', '.') . '</td>'
            . '<td class="number">' . number_format((float)($it['unit_price'] ?? 0), 2, ',', '.') . ' €</td>'
            . '<td class="number">' . number_format((float)($it['total_price'] ?? 0), 2, ',', '.') . ' €</td></tr>';
    }
    $html .= '</tbody></table>';
    $html .= '<p style="margin-top:12px;"><strong>Summe:</strong> '
        . number_format((float)($doc['total_amount'] ?? 0), 2, ',', '.') . ' €</p>';
    $html .= '</body></html>';
    return txRenderPdfBinaryFromHtml($html);
}

function txRenderExpenseSheetPdfBinary($expense, $company) {
    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
        body{font-family:Arial,sans-serif;font-size:12px;color:#222;}
        h1{font-size:20px;margin-bottom:10px;}
        table{width:100%;border-collapse:collapse;margin-top:10px;}
        th,td{padding:8px;border:1px solid #ddd;text-align:left;}
        th{background:#f5f5f5;width:30%;}
    </style></head><body>';
    $html .= '<h1>Eingangsbeleg / Ausgabe ' . htmlspecialchars($expense['expense_number']) . '</h1>';
    $html .= '<p><strong>' . htmlspecialchars($company['name'] ?? 'Firma') . '</strong></p>';
    $html .= '<table>';
    $rows = [
        'Belegnummer' => $expense['expense_number'] ?? '-',
        'Datum' => !empty($expense['expense_date']) ? date('d.m.Y', strtotime($expense['expense_date'])) : '-',
        'Lieferant' => $expense['supplier_name'] ?? '-',
        'Kategorie' => $expense['category'] ?? '-',
        'Beschreibung' => $expense['description'] ?? '-',
        'Netto' => number_format((float)($expense['amount'] ?? 0), 2, ',', '.') . ' €',
        'MwSt.' => number_format((float)($expense['tax_amount'] ?? 0), 2, ',', '.') . ' €',
        'Brutto' => number_format((float)($expense['total_amount'] ?? 0), 2, ',', '.') . ' €',
        'Status' => (string)($expense['status'] ?? '-'),
        'Notizen' => (string)($expense['notes'] ?? '-')
    ];
    foreach ($rows as $k => $v) {
        $html .= '<tr><th>' . htmlspecialchars($k) . '</th><td>' . nl2br(htmlspecialchars((string)$v)) . '</td></tr>';
    }
    $html .= '</table></body></html>';
    return txRenderPdfBinaryFromHtml($html);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $dateFrom = trim((string)($_POST['date_from'] ?? date('Y-m-01')));
        $dateTo = trim((string)($_POST['date_to'] ?? date('Y-m-d')));
        $customerId = trim((string)($_POST['customer_id'] ?? ''));
        $includeDrafts = isset($_POST['include_drafts']) ? 1 : 0;
        $includeOutgoing = isset($_POST['include_outgoing']) ? 1 : 0;
        $includeIncoming = isset($_POST['include_incoming']) ? 1 : 0;

        if (!$includeOutgoing && !$includeIncoming) {
            throw new Exception('Bitte mindestens Ausgangs- oder Eingangsbelege auswählen.');
        }

        $company = Settings::getCompanyData();
        $db = db();

        $zip = new ZipArchive();
        $tmpZip = tempnam(sys_get_temp_dir(), 'tax_export_');
        if ($tmpZip === false || $zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception('ZIP-Datei konnte nicht erstellt werden.');
        }

        $manifest = [];

        if ($includeOutgoing) {
            $sql = "SELECT i.*, c.company_name, c.first_name, c.last_name
                    FROM invoices i
                    LEFT JOIN customers c ON i.customer_id = c.id
                    WHERE DATE(i.invoice_date) BETWEEN ? AND ?";
            $params = [$dateFrom, $dateTo];
            if (!$includeDrafts) {
                $sql .= " AND i.status <> 'draft'";
            }
            if ($customerId !== '') {
                $sql .= " AND i.customer_id = ?";
                $params[] = (int)$customerId;
            }
            $sql .= " ORDER BY i.invoice_date ASC, i.id ASC";
            $invoices = $db->fetchAll($sql, $params);

            foreach ($invoices as $inv) {
                $customer = trim(($inv['company_name'] ?? '') ?: trim(($inv['first_name'] ?? '') . ' ' . ($inv['last_name'] ?? '')));
                $period = !empty($inv['invoice_date']) ? date('Y-m', strtotime($inv['invoice_date'])) : 'ohne_datum';
                $folder = 'Ausgangsbelege/' . $period . '/Kunde_' . txSanitize($customer) . '/' . txSanitize($inv['invoice_number']);

                $snapshot = getDocumentPdfSnapshot('invoice', (int)$inv['id']);
                if (!empty($snapshot['pdf_blob'])) {
                    $invoicePdf = $snapshot['pdf_blob'];
                } else {
                    try {
                        // Exakt derselbe Renderweg wie der normale "PDF"-Button im System
                        $invoicePdf = txRenderExactDocumentPdfBinary('invoice', (int)$inv['id']);
                    } catch (Exception $e) {
                        // Robuster Fallback, falls lokaler HTTP-Endpunkt nicht verfügbar ist
                        $invoicePdf = txRenderDocumentPdfBinary('invoice', (int)$inv['id']);
                    }
                    saveDocumentPdfSnapshot('invoice', (int)$inv['id'], (string)($inv['invoice_number'] ?? ''), $invoicePdf, 'tax_export');
                }
                $invoicePath = $folder . '/Rechnung_' . txSanitize($inv['invoice_number']) . '.pdf';
                txZipAddBinaryFast($zip, $invoicePath, $invoicePdf);

                $manifest[] = [
                    'gruppe' => $inv['invoice_number'],
                    'typ' => 'Rechnung',
                    'nummer' => $inv['invoice_number'],
                    'datum' => $inv['invoice_date'],
                    'partner' => $customer,
                    'status' => Invoice::getStatusLabel($inv),
                    'betrag' => number_format((float)$inv['total_amount'], 2, '.', ''),
                    'bezug' => '',
                    'pfad' => $invoicePath
                ];

                $creditNotes = CreditNote::getByInvoiceId((int)$inv['id']);
                foreach ($creditNotes as $cn) {
                    $cnSnapshot = getDocumentPdfSnapshot('credit_note', (int)$cn['id']);
                    if (!empty($cnSnapshot['pdf_blob'])) {
                        $cnPdf = $cnSnapshot['pdf_blob'];
                    } else {
                        try {
                            $cnPdf = txRenderExactDocumentPdfBinary('credit_note', (int)$cn['id']);
                        } catch (Exception $e) {
                            $cnPdf = txRenderCreditNotePdfBinary((int)$cn['id'], $company);
                        }
                        saveDocumentPdfSnapshot('credit_note', (int)$cn['id'], (string)($cn['credit_note_number'] ?? ''), $cnPdf, 'tax_export');
                    }
                    $cnPath = $folder . '/Gutschrift_' . txSanitize($cn['credit_note_number']) . '.pdf';
                    txZipAddBinaryFast($zip, $cnPath, $cnPdf);
                    $manifest[] = [
                        'gruppe' => $inv['invoice_number'],
                        'typ' => 'Gutschrift',
                        'nummer' => $cn['credit_note_number'] ?? '',
                        'datum' => $cn['credit_date'] ?? '',
                        'partner' => $customer,
                        'status' => (string)($cn['status'] ?? ''),
                        'betrag' => number_format((float)($cn['total_amount'] ?? 0), 2, '.', ''),
                        'bezug' => $inv['invoice_number'],
                        'pfad' => $cnPath
                    ];
                }

                if (($inv['status'] ?? '') === 'cancelled') {
                    $stornoText = "Stornohinweis\nRechnung: " . ($inv['invoice_number'] ?? '') . "\nStatus: Storniert\n";
                    if (!empty($inv['internal_notes'])) {
                        $stornoText .= "\nInterne Notizen:\n" . $inv['internal_notes'] . "\n";
                    }
                    $stornoPath = $folder . '/STORNO_VERMERK.txt';
                    $zip->addFromString($stornoPath, $stornoText);
                    $manifest[] = [
                        'gruppe' => $inv['invoice_number'],
                        'typ' => 'Stornovermerk',
                        'nummer' => $inv['invoice_number'],
                        'datum' => $inv['updated_at'] ?? '',
                        'partner' => $customer,
                        'status' => 'Storniert',
                        'betrag' => number_format((float)$inv['total_amount'], 2, '.', ''),
                        'bezug' => $inv['invoice_number'],
                        'pfad' => $stornoPath
                    ];
                }
            }
        }

        if ($includeIncoming) {
            $sql = "SELECT e.* FROM expenses e WHERE DATE(e.expense_date) BETWEEN ? AND ?";
            $params = [$dateFrom, $dateTo];
            $sql .= " ORDER BY e.expense_date ASC, e.id ASC";
            $expenses = $db->fetchAll($sql, $params);

            foreach ($expenses as $exp) {
                $supplier = (string)($exp['supplier_name'] ?? 'Ohne_Lieferant');
                $period = !empty($exp['expense_date']) ? date('Y-m', strtotime($exp['expense_date'])) : 'ohne_datum';
                $groupNo = (string)($exp['expense_number'] ?? ('AUS-' . $exp['id']));
                $folder = 'Eingangsbelege/' . $period . '/Lieferant_' . txSanitize($supplier) . '/' . txSanitize($groupNo);

                $expenseSnapshot = getDocumentPdfSnapshot('expense', (int)$exp['id']);
                if (!empty($expenseSnapshot['pdf_blob'])) {
                    $sheetPdf = $expenseSnapshot['pdf_blob'];
                } else {
                    $sheetPdf = txRenderExpenseSheetPdfBinary($exp, $company);
                    saveDocumentPdfSnapshot('expense', (int)$exp['id'], (string)$groupNo, $sheetPdf, 'tax_export');
                }
                $sheetPath = $folder . '/Ausgabe_' . txSanitize($groupNo) . '.pdf';
                txZipAddBinaryFast($zip, $sheetPath, $sheetPdf);
                $manifest[] = [
                    'gruppe' => $groupNo,
                    'typ' => 'Ausgabe',
                    'nummer' => $groupNo,
                    'datum' => $exp['expense_date'] ?? '',
                    'partner' => $supplier,
                    'status' => (string)($exp['status'] ?? ''),
                    'betrag' => number_format((float)($exp['total_amount'] ?? 0), 2, '.', ''),
                    'bezug' => '',
                    'pfad' => $sheetPath
                ];

                $receiptPath = trim((string)($exp['receipt_path'] ?? ''));
                if ($receiptPath !== '') {
                    $fullReceiptPath = realpath(__DIR__ . '/../../' . $receiptPath);
                    if ($fullReceiptPath && is_file($fullReceiptPath)) {
                        $ext = pathinfo($fullReceiptPath, PATHINFO_EXTENSION);
                        $receiptZipPath = $folder . '/Originalbeleg.' . strtolower($ext ?: 'bin');
                        txZipAddFileFast($zip, $fullReceiptPath, $receiptZipPath);
                        $manifest[] = [
                            'gruppe' => $groupNo,
                            'typ' => 'Originalbeleg',
                            'nummer' => $groupNo,
                            'datum' => $exp['expense_date'] ?? '',
                            'partner' => $supplier,
                            'status' => (string)($exp['status'] ?? ''),
                            'betrag' => number_format((float)($exp['total_amount'] ?? 0), 2, '.', ''),
                            'bezug' => '',
                            'pfad' => $receiptZipPath
                        ];
                    } else {
                        $zip->addFromString($folder . '/HINWEIS_FEHLENDER_ORIGINALBELEG.txt', "Der referenzierte Originalbeleg wurde nicht gefunden.\nPfad: " . $receiptPath);
                    }
                } else {
                    $zip->addFromString($folder . '/HINWEIS_KEIN_ORIGINALBELEG.txt', "Zu dieser Ausgabe ist kein Originalbeleg hinterlegt.");
                }
            }
        }

        $manifestFile = fopen('php://temp', 'r+');
        fputcsv($manifestFile, ['Gruppe', 'Typ', 'Nummer', 'Datum', 'Partner', 'Status', 'Betrag', 'Bezug', 'Pfad'], ';');
        foreach ($manifest as $row) {
            fputcsv($manifestFile, [
                $row['gruppe'], $row['typ'], $row['nummer'], $row['datum'], $row['partner'],
                $row['status'], $row['betrag'], $row['bezug'], $row['pfad']
            ], ';');
        }
        rewind($manifestFile);
        $manifestCsv = stream_get_contents($manifestFile);
        fclose($manifestFile);
        $zip->addFromString('00_MANIFEST_Belegliste.csv', $manifestCsv);

        $readme = "Steuerberater-Export\n\n"
            . "Best-Practice-Struktur:\n"
            . "- Ausgangsbelege je Rechnung in eigener Gruppe (inkl. Gutschrift/Stornovermerk)\n"
            . "- Eingangsbelege je Ausgabe in eigener Gruppe (inkl. Originalbeleg)\n"
            . "- 00_MANIFEST_Belegliste.csv enthält alle Dateien inkl. Bezug\n";
        $zip->addFromString('00_README.txt', $readme);

        $zip->close();
        $filename = 'steuerberater_export_' . date('Ymd_His') . '.zip';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($tmpZip));
        readfile($tmpZip);
        @unlink($tmpZip);
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$customers = db()->fetchAll("SELECT id, company_name, first_name, last_name FROM customers ORDER BY company_name, last_name");
$error = $error ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Steuerberater-Export - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .export-progress-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.45);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            padding: 20px;
        }
        .export-progress-overlay.is-active { display: flex; }
        .export-progress-card {
            width: 100%;
            max-width: 560px;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,.2);
            padding: 20px;
        }
        .export-progress-title {
            margin: 0 0 8px 0;
            font-size: 1.1rem;
            color: #0f172a;
        }
        .export-progress-text {
            margin: 0 0 12px 0;
            color: #475569;
            font-size: .95rem;
        }
        .export-progress-bar {
            height: 12px;
            border-radius: 999px;
            background: #e2e8f0;
            overflow: hidden;
            position: relative;
        }
        .export-progress-bar > span {
            display: block;
            width: 35%;
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, #2563eb 0%, #60a5fa 100%);
            animation: taxExportIndeterminate 1.2s ease-in-out infinite;
        }
        @keyframes taxExportIndeterminate {
            0% { transform: translateX(-120%); }
            100% { transform: translateX(320%); }
        }
        .export-progress-note {
            margin-top: 10px;
            color: #64748b;
            font-size: .85rem;
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Steuerberater-Export</h1>
    </div>
    <?php if ($error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <div class="form-container">
        <p class="hint">Exportiert alle relevanten Belege als ZIP mit steuerberaterfreundlicher Struktur inkl. verknüpfter Dokumente.</p>
        <form method="POST">
            <div class="form-row">
                <div class="form-group">
                    <label for="date_from">Von</label>
                    <input type="date" id="date_from" name="date_from" value="<?php echo htmlspecialchars($_POST['date_from'] ?? date('Y-m-01')); ?>">
                </div>
                <div class="form-group">
                    <label for="date_to">Bis</label>
                    <input type="date" id="date_to" name="date_to" value="<?php echo htmlspecialchars($_POST['date_to'] ?? date('Y-m-d')); ?>">
                </div>
                <div class="form-group">
                    <label for="customer_id">Kunde (optional)</label>
                    <select id="customer_id" name="customer_id">
                        <option value="">Alle Kunden</option>
                        <?php foreach ($customers as $c): $cn = trim(($c['company_name'] ?? '') ?: trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''))); ?>
                            <option value="<?php echo (int)$c['id']; ?>" <?php echo ((string)($_POST['customer_id'] ?? '') === (string)$c['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cn); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><input type="checkbox" name="include_outgoing" value="1" <?php echo isset($_POST['include_outgoing']) || $_SERVER['REQUEST_METHOD'] !== 'POST' ? 'checked' : ''; ?>> Ausgangsbelege (Rechnungen, Gutschriften, Storno)</label>
                </div>
                <div class="form-group">
                    <label><input type="checkbox" name="include_incoming" value="1" <?php echo isset($_POST['include_incoming']) || $_SERVER['REQUEST_METHOD'] !== 'POST' ? 'checked' : ''; ?>> Eingangsbelege / Ausgaben</label>
                </div>
                <div class="form-group">
                    <label><input type="checkbox" name="include_drafts" value="1" <?php echo isset($_POST['include_drafts']) ? 'checked' : ''; ?>> Entwürfe mit exportieren</label>
                </div>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit" id="tax-export-submit">ZIP für Steuerberater erstellen</button>
            </div>
        </form>
    </div>
</main>

<div class="export-progress-overlay" id="tax-export-progress" aria-hidden="true">
    <div class="export-progress-card">
        <h3 class="export-progress-title">Export wird erstellt ...</h3>
        <p class="export-progress-text">Bitte warten. Die Belege werden gesammelt und als ZIP vorbereitet.</p>
        <div class="export-progress-bar" aria-hidden="true"><span></span></div>
        <p class="export-progress-note">Das kann je nach Anzahl und Größe der Belege etwas dauern.</p>
    </div>
</div>

<?php include __DIR__ . '/../../templates/footer.php'; ?>
<script>
(function () {
    const form = document.querySelector('form[method="POST"]');
    const overlay = document.getElementById('tax-export-progress');
    const submitBtn = document.getElementById('tax-export-submit');
    if (!form || !overlay || !submitBtn) return;

    let isSubmitting = false;
    form.addEventListener('submit', function () {
        if (isSubmitting) return;
        isSubmitting = true;
        submitBtn.disabled = true;
        submitBtn.textContent = 'Export läuft...';
        overlay.classList.add('is-active');
        overlay.setAttribute('aria-hidden', 'false');
    });
})();
</script>
</body>
</html>

