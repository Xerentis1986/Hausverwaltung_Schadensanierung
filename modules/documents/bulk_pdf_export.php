<?php
/**
 * Massen-PDF-Export (ZIP) für Angebote, Aufträge, Lieferscheine, Rechnungen
 */
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/pdf_export.php';
require_once __DIR__ . '/pdf_snapshot_store.php';
require_once __DIR__ . '/../../includes/document_pdf_filename.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('Datenbank-Fehler: ' . htmlspecialchars($e->getMessage()));
}
Auth::requireLogin();

function sanitizePathPart($value) {
    $v = trim((string)$value);
    if ($v === '') return 'Unbekannt';
    $v = preg_replace('/[^\p{L}\p{N}\-_\. ]/u', '_', $v);
    $v = preg_replace('/\s+/', '_', $v);
    return substr($v, 0, 80);
}

function parseIds($raw) {
    $ids = [];
    foreach (explode(',', (string)$raw) as $part) {
        $id = (int)trim($part);
        if ($id > 0) $ids[$id] = true;
    }
    return array_keys($ids);
}

function buildDocumentsList($type, $ids, $filters) {
    $db = db();
    $tableMap = [
        'offer' => 'offers',
        'order' => 'orders',
        'invoice' => 'invoices',
        'delivery_note' => 'delivery_notes',
    ];
    $numberMap = [
        'offer' => 'offer_number',
        'order' => 'order_number',
        'invoice' => 'invoice_number',
        'delivery_note' => 'delivery_note_number',
    ];
    $dateMap = [
        'offer' => 'created_at',
        'order' => 'order_date',
        'invoice' => 'invoice_date',
        'delivery_note' => 'delivery_date',
    ];
    if (!isset($tableMap[$type])) {
        throw new Exception('Ungültiger Dokumenttyp.');
    }

    $table = $tableMap[$type];
    $numberCol = $numberMap[$type];
    $dateCol = $dateMap[$type];

    $sql = "SELECT d.*, c.company_name, c.first_name, c.last_name
            FROM {$table} d
            LEFT JOIN customers c ON d.customer_id = c.id
            WHERE 1=1";
    $params = [];

    if (!empty($ids)) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $sql .= " AND d.id IN ($ph)";
        $params = array_merge($params, $ids);
    } else {
        if (!empty($filters['status'])) {
            $sql .= " AND d.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['customer_id'])) {
            $sql .= " AND d.customer_id = ?";
            $params[] = (int)$filters['customer_id'];
        }
        if (!empty($filters['project_id'])) {
            $sql .= " AND d.project_id = ?";
            $params[] = (int)$filters['project_id'];
        }
        if (!empty($filters['date_from'])) {
            $sql .= " AND DATE(d.{$dateCol}) >= ?";
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $sql .= " AND DATE(d.{$dateCol}) <= ?";
            $params[] = $filters['date_to'];
        }
    }

    $sql .= " ORDER BY d.{$dateCol} DESC, d.id DESC";
    $rows = $db->fetchAll($sql, $params);

    foreach ($rows as &$row) {
        $row['_number'] = $row[$numberCol] ?? ('ID-' . $row['id']);
        $row['_customer'] = trim(($row['company_name'] ?? '') ?: trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')));
    }
    return $rows;
}

function renderPdfBinary($type, $id) {
    $html = exportDocumentPDF($type, $id);
    return crm_pdf_render_html_binary($html, 'A4', 'portrait');
}

try {
    $type = $_GET['doc_type'] ?? $_POST['doc_type'] ?? '';
    $selectedIds = parseIds($_POST['selected_ids'] ?? '');
    $filters = [
        'status' => trim((string)($_POST['status'] ?? '')),
        'customer_id' => trim((string)($_POST['customer_id'] ?? '')),
        'project_id' => trim((string)($_POST['project_id'] ?? '')),
        'date_from' => trim((string)($_POST['date_from'] ?? '')),
        'date_to' => trim((string)($_POST['date_to'] ?? '')),
    ];

    $docs = buildDocumentsList($type, $selectedIds, $filters);
    if (empty($docs)) {
        throw new Exception('Keine passenden Dokumente für den Export gefunden.');
    }

    $zip = new ZipArchive();
    $tmpZip = tempnam(sys_get_temp_dir(), 'bulk_pdf_zip_');
    if ($tmpZip === false) {
        throw new Exception('Temporäre ZIP-Datei konnte nicht erstellt werden.');
    }
    if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new Exception('ZIP konnte nicht geöffnet werden.');
    }

    $rootByType = [
        'offer' => 'Angebote',
        'order' => 'Auftraege',
        'invoice' => 'Rechnungen',
        'delivery_note' => 'Lieferscheine'
    ];
    $rootFolder = $rootByType[$type] ?? 'Dokumente';

    foreach ($docs as $doc) {
        $pdfBinary = renderPdfBinary($type, (int)$doc['id']);
        saveDocumentPdfSnapshot($type, (int)$doc['id'], (string)($doc['_number'] ?? ''), $pdfBinary, 'bulk_export');
        $statusFolder = 'Status_' . sanitizePathPart($doc['status'] ?? 'ohne_status');
        $customerFolder = 'Kunde_' . sanitizePathPart($doc['_customer'] ?? 'Unbekannt');
        $pdfName = document_pdf_build_filename((string) ($doc['_number'] ?? ''), $doc);
        $zipPath = $rootFolder . '/' . $statusFolder . '/' . $customerFolder . '/' . $pdfName;
        $zip->addFromString($zipPath, $pdfBinary);
    }
    $zip->close();

    $filename = 'massenexport_' . $rootFolder . '_' . date('Ymd_His') . '.zip';
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tmpZip));
    readfile($tmpZip);
    @unlink($tmpZip);
    exit;
} catch (Exception $e) {
    http_response_code(400);
    echo '<h2>Exportfehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>';
    exit;
}

