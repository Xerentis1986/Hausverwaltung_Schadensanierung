<?php
/**
 * Persistente PDF-Snapshots für schnellen Steuerberaterexport.
 */

require_once __DIR__ . '/../../db/database.php';

/**
 * Speichert/aktualisiert einen PDF-Snapshot (Upsert ohne Duplikate).
 */
function saveDocumentPdfSnapshot($docType, $docId, $docNumber, $pdfBinary, $source = 'system') {
    $docType = trim((string)$docType);
    $docId = (int)$docId;
    $docNumber = trim((string)$docNumber);
    $pdfBinary = (string)$pdfBinary;
    $source = trim((string)$source);

    if ($docType === '' || $docId <= 0 || $pdfBinary === '') {
        return false;
    }

    $hash = sha1($pdfBinary);
    $size = strlen($pdfBinary);

    db()->query(
        "INSERT INTO document_pdf_snapshots
            (doc_type, doc_id, doc_number, pdf_blob, pdf_hash, pdf_size, source, created_at, updated_at)
         VALUES
            (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
         ON DUPLICATE KEY UPDATE
            doc_number = VALUES(doc_number),
            pdf_blob = VALUES(pdf_blob),
            pdf_hash = VALUES(pdf_hash),
            pdf_size = VALUES(pdf_size),
            source = VALUES(source),
            updated_at = NOW()",
        [$docType, $docId, $docNumber, $pdfBinary, $hash, $size, ($source !== '' ? $source : 'system')]
    );

    return true;
}

/**
 * Liefert gespeicherten PDF-Snapshot eines Dokuments.
 */
function getDocumentPdfSnapshot($docType, $docId) {
    $docType = trim((string)$docType);
    $docId = (int)$docId;
    if ($docType === '' || $docId <= 0) {
        return null;
    }

    $row = db()->fetchOne(
        "SELECT id, doc_type, doc_id, doc_number, pdf_blob, pdf_hash, pdf_size, source, created_at, updated_at
         FROM document_pdf_snapshots
         WHERE doc_type = ? AND doc_id = ?
         LIMIT 1",
        [$docType, $docId]
    );

    return $row ?: null;
}

/**
 * Ermittelt die Belegnummer für Snapshot-Metadaten.
 */
function resolveDocumentSnapshotNumber($docType, $docId) {
    $docType = trim((string)$docType);
    $docId = (int)$docId;
    if ($docType === '' || $docId <= 0) {
        return '';
    }

    $map = [
        'offer' => ['offers', 'offer_number'],
        'order' => ['orders', 'order_number'],
        'invoice' => ['invoices', 'invoice_number'],
        'delivery_note' => ['delivery_notes', 'delivery_note_number'],
        'reminder' => ['reminders', 'reminder_number'],
        'credit_note' => ['credit_notes', 'credit_note_number'],
        'purchase_order' => ['purchase_orders', 'order_number'],
        'issue_slip' => ['issue_slips', 'issue_slip_number'],
        'expense' => ['expenses', 'expense_number'],
    ];

    if (!isset($map[$docType])) {
        return '';
    }

    [$table, $numberCol] = $map[$docType];
    if (!db()->tableExists($table) || !db()->columnExists($table, $numberCol)) {
        return '';
    }

    $row = db()->fetchOne(
        "SELECT {$numberCol} AS doc_number FROM {$table} WHERE id = ? LIMIT 1",
        [$docId]
    );

    return trim((string)($row['doc_number'] ?? ''));
}
