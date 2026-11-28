<?php
/**
 * Datei-Anhänge an Rechnungen (beliebige Formate)
 */
declare(strict_types=1);

class InvoiceAttachments
{
    private const MAX_FILE_BYTES = 104857600; // 100 MB

    public static function tableExists(): bool
    {
        return db()->tableExists('invoice_attachments');
    }

    public static function sanitizeFilenameForStorage(string $name): string
    {
        $base = basename(str_replace(["\0", '../'], '', $name));
        return $base !== '' ? $base : 'datei';
    }

    public static function formatBytes($bytes): string
    {
        $b = (float) ($bytes ?? 0);
        if ($b < 1024) {
            return (int) $b . ' B';
        }
        if ($b < 1048576) {
            return number_format($b / 1024, 1, ',', '.') . ' KB';
        }
        if ($b < 1073741824) {
            return number_format($b / 1048576, 1, ',', '.') . ' MB';
        }
        return number_format($b / 1073741824, 2, ',', '.') . ' GB';
    }

    /** @return list<array<string,mixed>> */
    public static function getByInvoiceIdForPdf(int $invoiceId): array
    {
        if (!self::tableExists() || $invoiceId <= 0) {
            return [];
        }
        return db()->fetchAll(
            'SELECT a.*, u.first_name AS u_first, u.last_name AS u_last
             FROM invoice_attachments a
             LEFT JOIN users u ON a.uploaded_by = u.id
             WHERE a.invoice_id = ?
             ORDER BY a.uploaded_at ASC, a.id ASC',
            [$invoiceId]
        );
    }

    /** @return list<array<string,mixed>> */
    public static function getByInvoiceId(int $invoiceId): array
    {
        if (!self::tableExists() || $invoiceId <= 0) {
            return [];
        }
        return db()->fetchAll(
            'SELECT a.*, u.first_name AS u_first, u.last_name AS u_last
             FROM invoice_attachments a
             LEFT JOIN users u ON a.uploaded_by = u.id
             WHERE a.invoice_id = ?
             ORDER BY a.uploaded_at DESC, a.id DESC',
            [$invoiceId]
        );
    }

    public static function getFileRecord(int $id): ?array
    {
        if (!self::tableExists() || $id <= 0) {
            return null;
        }
        $row = db()->fetchOne('SELECT * FROM invoice_attachments WHERE id = ?', [$id]);
        return $row ?: null;
    }

    public static function absolutePathFromRecord(array $row): string
    {
        return __DIR__ . '/../../' . str_replace(['\\'], ['/'], (string) ($row['storage_relative'] ?? ''));
    }

    /**
     * @param array<string,mixed> $file
     * @return array{success:bool,message?:string,id?:int}
     */
    public static function uploadFile(int $invoiceId, array $file, ?int $userId = null, string $description = ''): array
    {
        if (!self::tableExists()) {
            return ['success' => false, 'message' => 'Anhänge sind in der Datenbank noch nicht aktiviert.'];
        }
        if ($invoiceId <= 0) {
            return ['success' => false, 'message' => 'Ungültige Rechnungs-ID.'];
        }
        $invoice = db()->fetchOne('SELECT id FROM invoices WHERE id = ?', [$invoiceId]);
        if (!$invoice) {
            return ['success' => false, 'message' => 'Rechnung nicht gefunden.'];
        }
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['success' => false, 'message' => 'Keine gültige Upload-Datei.'];
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0) {
            return ['success' => false, 'message' => 'Die Datei ist leer.'];
        }
        if ($size > self::MAX_FILE_BYTES) {
            return ['success' => false, 'message' => 'Datei ist zu groß (max. ' . self::formatBytes(self::MAX_FILE_BYTES) . ').'];
        }

        $orig = self::sanitizeFilenameForStorage((string) ($file['name'] ?? 'datei'));
        $ext = pathinfo($orig, PATHINFO_EXTENSION);
        $safeBase = preg_replace('/[^a-zA-Z0-9._-äöüÄÖÜß]/u', '_', pathinfo($orig, PATHINFO_FILENAME));
        if ($safeBase === '') {
            $safeBase = 'datei';
        }
        $storedName = bin2hex(random_bytes(16)) . '_' . $safeBase . ($ext !== '' ? '.' . $ext : '');

        $relDir = 'uploads/invoice_attachments/' . $invoiceId . '/';
        $absDir = __DIR__ . '/../../' . $relDir;
        if (!is_dir($absDir) && !mkdir($absDir, 0755, true)) {
            return ['success' => false, 'message' => 'Upload-Verzeichnis konnte nicht erstellt werden.'];
        }

        $relPath = $relDir . $storedName;
        $absPath = $absDir . $storedName;
        if (!move_uploaded_file($file['tmp_name'], $absPath)) {
            return ['success' => false, 'message' => 'Speichern der Datei fehlgeschlagen.'];
        }

        $storedSize = @filesize($absPath) ?: $size;
        $mime = !empty($file['type'])
            ? (string) $file['type']
            : (function_exists('mime_content_type') ? (@mime_content_type($absPath) ?: 'application/octet-stream') : 'application/octet-stream');

        $id = db()->insert('invoice_attachments', [
            'invoice_id' => $invoiceId,
            'original_filename' => $orig,
            'storage_relative' => $relPath,
            'file_size' => $storedSize,
            'mime_type' => substr($mime, 0, 250),
            'description' => trim($description) !== '' ? trim($description) : null,
            'uploaded_by' => $userId ?: null,
        ]);

        return ['success' => true, 'id' => (int) $id];
    }

    /** @return array{success:bool,message?:string} */
    public static function deleteFile(int $id, int $invoiceId): array
    {
        $row = self::getFileRecord($id);
        if (!$row || (int) ($row['invoice_id'] ?? 0) !== $invoiceId) {
            return ['success' => false, 'message' => 'Anhang nicht gefunden.'];
        }
        $abs = self::absolutePathFromRecord($row);
        if (is_file($abs)) {
            @unlink($abs);
        }
        db()->delete('invoice_attachments', 'id = ?', [$id]);
        return ['success' => true];
    }

    /** @return list<array{name:string,mime:string}> */
    public static function getSummaryForMail(int $invoiceId): array
    {
        $out = [];
        foreach (self::getByInvoiceId($invoiceId) as $row) {
            $out[] = [
                'name' => (string) ($row['original_filename'] ?? 'anhang'),
                'mime' => (string) ($row['mime_type'] ?? 'application/octet-stream'),
            ];
        }
        return $out;
    }

    /** @return list<array{name:string,content_base64:string,mime:string}> */
    public static function buildMailAttachmentsPayload(int $invoiceId): array
    {
        $out = [];
        foreach (self::getByInvoiceId($invoiceId) as $row) {
            $path = self::absolutePathFromRecord($row);
            if (!is_file($path)) {
                continue;
            }
            $content = @file_get_contents($path);
            if ($content === false) {
                continue;
            }
            $out[] = [
                'name' => (string) ($row['original_filename'] ?? 'anhang'),
                'content_base64' => base64_encode($content),
                'mime' => (string) ($row['mime_type'] ?? 'application/octet-stream'),
            ];
        }
        return $out;
    }
}
