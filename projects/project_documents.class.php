<?php
/**
 * Projektdokumente: virtuelle Ordner + Dateiablage unter uploads/project_documents/
 */

require_once __DIR__ . '/../../db/database.php';

class ProjectDocuments {

    public static function baseUploadDir() {
        return __DIR__ . '/../../uploads/project_documents/';
    }

    /**
     * Erlaubte Zeichen für Ordnernamen (kein Pfad-Traversal)
     */
    public static function sanitizeFolderName($name) {
        $name = trim($name);
        $name = str_replace(['..', '/', '\\'], '', $name);
        if ($name === '' || strlen($name) > 200) {
            return null;
        }
        return $name;
    }

    public static function sanitizeFilenameForStorage($name) {
        $base = basename(str_replace(["\0", '../'], '', $name));
        return $base !== '' ? $base : 'datei';
    }

    public static function getFolder($id) {
        return db()->fetchOne('SELECT * FROM project_doc_folders WHERE id = ?', [$id]);
    }

    public static function getFolders($projectId, $parentId) {
        if ($parentId === null || $parentId === '') {
            return db()->fetchAll(
                'SELECT * FROM project_doc_folders WHERE project_id = ? AND parent_id IS NULL ORDER BY name ASC',
                [$projectId]
            );
        }
        return db()->fetchAll(
            'SELECT * FROM project_doc_folders WHERE project_id = ? AND parent_id = ? ORDER BY name ASC',
            [$projectId, $parentId]
        );
    }

    public static function getFiles($projectId, $folderId) {
        if ($folderId === null || $folderId === '') {
            return db()->fetchAll(
                'SELECT f.*, u.first_name, u.last_name FROM project_doc_files f
                 LEFT JOIN users u ON f.uploaded_by = u.id
                 WHERE f.project_id = ? AND f.folder_id IS NULL ORDER BY f.original_filename ASC',
                [$projectId]
            );
        }
        return db()->fetchAll(
            'SELECT f.*, u.first_name, u.last_name FROM project_doc_files f
             LEFT JOIN users u ON f.uploaded_by = u.id
             WHERE f.project_id = ? AND f.folder_id = ? ORDER BY f.original_filename ASC',
            [$projectId, $folderId]
        );
    }

    public static function countItems($projectId) {
        $a = db()->fetchOne('SELECT COUNT(*) AS c FROM project_doc_folders WHERE project_id = ?', [$projectId]);
        $b = db()->fetchOne('SELECT COUNT(*) AS c FROM project_doc_files WHERE project_id = ?', [$projectId]);
        return (int) ($a['c'] ?? 0) + (int) ($b['c'] ?? 0);
    }

    public static function countFiles($projectId): int {
        $b = db()->fetchOne('SELECT COUNT(*) AS c FROM project_doc_files WHERE project_id = ?', [$projectId]);
        return (int) ($b['c'] ?? 0);
    }

    public static function formatBytes($b): string {
        $b = (int) $b;
        if ($b < 1024) {
            return $b . ' B';
        }
        if ($b < 1048576) {
            return number_format($b / 1024, 1, ',', '.') . ' KB';
        }
        return number_format($b / 1048576, 2, ',', '.') . ' MB';
    }

    public static function isPreviewableMime(?string $mime): bool {
        if (class_exists('ProjectFieldPermissions')) {
            return ProjectFieldPermissions::isPreviewableMime($mime);
        }
        $mime = strtolower(trim((string) $mime));
        return str_starts_with($mime, 'image/') || $mime === 'application/pdf';
    }

    public static function fileItemPayload(array $fi): array {
        return [
            'kind' => 'file',
            'id' => (int) $fi['id'],
            'name' => $fi['original_filename'],
            'description' => $fi['description'] ?? '',
            'mime_type' => $fi['mime_type'] ?? '',
            'file_size' => (int) ($fi['file_size'] ?? 0),
            'file_size_label' => self::formatBytes($fi['file_size'] ?? 0),
            'uploaded_at' => $fi['uploaded_at'] ?? null,
            'uploaded_by' => trim(($fi['first_name'] ?? '') . ' ' . ($fi['last_name'] ?? '')),
            'previewable' => self::isPreviewableMime($fi['mime_type'] ?? ''),
            'preview_url' => 'document_download.php?id=' . (int) $fi['id'] . '&inline=1',
            'download_url' => 'document_download.php?id=' . (int) $fi['id'],
        ];
    }

    private static function sortFilesForDisplay(array $files): array {
        usort($files, static function (array $a, array $b): int {
            $aAuto = !empty($a['source_order_id']) || !empty($a['source_montage_order_id'])
                || str_contains((string) ($a['storage_relative'] ?? ''), '/auto_order_')
                || str_contains((string) ($a['storage_relative'] ?? ''), '/auto_montage_');
            $bAuto = !empty($b['source_order_id']) || !empty($b['source_montage_order_id'])
                || str_contains((string) ($b['storage_relative'] ?? ''), '/auto_order_')
                || str_contains((string) ($b['storage_relative'] ?? ''), '/auto_montage_');
            if ($aAuto !== $bAuto) {
                return $bAuto <=> $aAuto;
            }
            return strcasecmp((string) ($a['original_filename'] ?? ''), (string) ($b['original_filename'] ?? ''));
        });
        return $files;
    }

    /**
     * Die ersten Dateien für Schnellzugriff in der Einsatzplanung.
     */
    public static function getTopFiles(int $projectId, int $limit = 3): array {
        if ($projectId <= 0 || !db()->tableExists('project_doc_files')) {
            return [];
        }
        $files = db()->fetchAll(
            'SELECT f.*, u.first_name, u.last_name FROM project_doc_files f
             LEFT JOIN users u ON f.uploaded_by = u.id
             WHERE f.project_id = ?
             ORDER BY f.uploaded_at DESC, f.id DESC',
            [$projectId]
        );
        $files = self::sortFilesForDisplay($files);
        $top = array_slice($files, 0, max(0, $limit));
        return array_map([self::class, 'fileItemPayload'], $top);
    }

    /**
     * Ordner + Dateien für Modal-Navigation (wie Einsatz-Medien).
     */
    public static function browsePayload(int $projectId, $folderId = null): array {
        $folderId = ($folderId === null || $folderId === '') ? null : (int) $folderId;
        if ($folderId) {
            $fcheck = self::getFolder($folderId);
            if (!$fcheck || (int) $fcheck['project_id'] !== $projectId) {
                $folderId = null;
            }
        }
        $folders = self::getFolders($projectId, $folderId);
        $files = self::getFiles($projectId, $folderId);
        $files = self::sortFilesForDisplay($files);
        $breadcrumb = self::getBreadcrumb($projectId, $folderId);
        $items = [];
        foreach ($folders as $fd) {
            $items[] = [
                'kind' => 'folder',
                'id' => (int) $fd['id'],
                'name' => $fd['name'],
                'created_at' => $fd['created_at'] ?? null,
            ];
        }
        foreach ($files as $fi) {
            $items[] = self::fileItemPayload($fi);
        }
        return [
            'folder_id' => $folderId,
            'breadcrumb' => $breadcrumb,
            'items' => $items,
            'total_files' => self::countFiles($projectId),
            'total_items' => self::countItems($projectId),
        ];
    }

    /**
     * Breadcrumb-Kette: [['id'=>null,'name'=>'Projektroot'], ...]
     */
    public static function getBreadcrumb($projectId, $folderId) {
        $crumb = [['id' => null, 'name' => 'Projektroot']];
        if ($folderId === null || $folderId === '') {
            return $crumb;
        }
        $chain = [];
        $fid = (int) $folderId;
        while ($fid > 0) {
            $row = self::getFolder($fid);
            if (!$row || (int) $row['project_id'] !== (int) $projectId) {
                break;
            }
            $chain[] = ['id' => (int) $row['id'], 'name' => $row['name']];
            $fid = $row['parent_id'] !== null ? (int) $row['parent_id'] : 0;
        }
        $chain = array_reverse($chain);
        foreach ($chain as $c) {
            $crumb[] = $c;
        }
        return $crumb;
    }

    public static function createFolder($projectId, $parentId, $name, $userId) {
        $name = self::sanitizeFolderName($name);
        if ($name === null) {
            return ['success' => false, 'message' => 'Ungültiger Ordnername.'];
        }
        $pid = $parentId === null || $parentId === '' ? null : (int) $parentId;
        if ($pid !== null) {
            $p = self::getFolder($pid);
            if (!$p || (int) $p['project_id'] !== (int) $projectId) {
                return ['success' => false, 'message' => 'Übergeordneter Ordner ungültig.'];
            }
        }
        $dup = db()->fetchOne(
            'SELECT id FROM project_doc_folders WHERE project_id = ? AND ' .
            ($pid === null ? 'parent_id IS NULL' : 'parent_id = ?') . ' AND name = ?',
            $pid === null ? [$projectId, $name] : [$projectId, $pid, $name]
        );
        if ($dup) {
            return ['success' => false, 'message' => 'Ein Ordner mit diesem Namen existiert bereits hier.'];
        }
        $id = db()->insert('project_doc_folders', [
            'project_id' => $projectId,
            'parent_id' => $pid,
            'name' => $name,
            'created_by' => $userId ?: null
        ]);
        return ['success' => true, 'id' => $id];
    }

    public static function uploadFile($projectId, $folderId, $file, $userId, $description = '') {
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['success' => false, 'message' => 'Keine gültige Upload-Datei.'];
        }
        $fid = $folderId === null || $folderId === '' ? null : (int) $folderId;
        if ($fid !== null) {
            $f = self::getFolder($fid);
            if (!$f || (int) $f['project_id'] !== (int) $projectId) {
                return ['success' => false, 'message' => 'Zielordner ungültig.'];
            }
        }

        $orig = self::sanitizeFilenameForStorage($file['name'] ?? 'datei');
        $ext = pathinfo($orig, PATHINFO_EXTENSION);
        $safeBase = preg_replace('/[^a-zA-Z0-9._-äöüÄÖÜß]/u', '_', pathinfo($orig, PATHINFO_FILENAME));
        if ($safeBase === '') {
            $safeBase = 'datei';
        }
        $storedName = bin2hex(random_bytes(16)) . '_' . $safeBase . ($ext !== '' ? '.' . $ext : '');

        $relDir = 'uploads/project_documents/' . (int) $projectId . '/';
        $absDir = __DIR__ . '/../../' . $relDir;
        if (!is_dir($absDir)) {
            mkdir($absDir, 0755, true);
        }
        $relPath = $relDir . $storedName;
        $absPath = $absDir . $storedName;

        if (!move_uploaded_file($file['tmp_name'], $absPath)) {
            return ['success' => false, 'message' => 'Speichern der Datei fehlgeschlagen.'];
        }

        $size = @filesize($absPath) ?: 0;
        $mime = !empty($file['type']) ? $file['type'] : (function_exists('mime_content_type') ? @mime_content_type($absPath) : 'application/octet-stream');

        $id = db()->insert('project_doc_files', [
            'project_id' => $projectId,
            'folder_id' => $fid,
            'original_filename' => $orig,
            'storage_relative' => $relPath,
            'file_size' => $size,
            'mime_type' => substr($mime, 0, 250),
            'description' => $description !== '' ? $description : null,
            'uploaded_by' => $userId ?: null
        ]);

        return ['success' => true, 'id' => $id];
    }

    public static function getFileRecord($id) {
        return db()->fetchOne('SELECT * FROM project_doc_files WHERE id = ?', [$id]);
    }

    public static function deleteFile($id, $projectId, $allowSystem = false) {
        $row = self::getFileRecord($id);
        if (!$row || (int) $row['project_id'] !== (int) $projectId) {
            return ['success' => false, 'message' => 'Datei nicht gefunden.'];
        }
        if (!$allowSystem && !empty($row['source_order_id'])) {
            return ['success' => false, 'message' => 'Automatisch erzeugte Auftrags-PDFs werden beim Speichern des Auftrags aktualisiert und können nicht manuell gelöscht werden.'];
        }
        if (!$allowSystem && !empty($row['source_montage_order_id'])) {
            return ['success' => false, 'message' => 'Automatisch erzeugte Montageauftrag-PDFs werden beim Speichern aktualisiert und können nicht manuell gelöscht werden.'];
        }
        $abs = __DIR__ . '/../../' . str_replace(['/', '\\'], ['/', '/'], $row['storage_relative']);
        if (is_file($abs)) {
            @unlink($abs);
        }
        db()->delete('project_doc_files', 'id = ?', [$id]);
        return ['success' => true];
    }

    public static function deleteFolder($id, $projectId) {
        $row = self::getFolder($id);
        if (!$row || (int) $row['project_id'] !== (int) $projectId) {
            return ['success' => false, 'message' => 'Ordner nicht gefunden.'];
        }
        $children = db()->fetchAll('SELECT id FROM project_doc_folders WHERE parent_id = ?', [$id]);
        foreach ($children as $ch) {
            $r = self::deleteFolder((int) $ch['id'], $projectId);
            if (!$r['success']) {
                return $r;
            }
        }
        $files = db()->fetchAll('SELECT id FROM project_doc_files WHERE folder_id = ?', [$id]);
        foreach ($files as $f) {
            self::deleteFile((int) $f['id'], $projectId);
        }
        db()->delete('project_doc_folders', 'id = ?', [$id]);
        return ['success' => true];
    }

    public static function absolutePathFromRecord(array $row) {
        return __DIR__ . '/../../' . $row['storage_relative'];
    }

    public static function hasSourceOrderColumn(): bool {
        return db()->columnExists('project_doc_files', 'source_order_id');
    }

    public static function hasSourceMontageColumn(): bool {
        return db()->columnExists('project_doc_files', 'source_montage_order_id');
    }

    /**
     * Auftrags-PDF ohne Preise in Projektdokumenten ablegen/aktualisieren.
     */
    public static function syncOrderPdfWithoutPrices(int $orderId): array {
        if ($orderId <= 0 || !db()->tableExists('project_doc_files')) {
            return ['success' => false, 'message' => 'Ungültige Auftrags-ID.'];
        }

        require_once __DIR__ . '/../orders/order.class.php';
        require_once __DIR__ . '/../documents/pdf_binary.php';

        $order = Order::getById($orderId);
        if (!$order) {
            self::removeOrderPdf($orderId);
            return ['success' => true, 'action' => 'removed'];
        }

        $projectId = (int) ($order['project_id'] ?? 0);
        $status = (string) ($order['status'] ?? '');
        if ($projectId <= 0 || $status === 'cancelled') {
            self::removeOrderPdf($orderId);
            return ['success' => true, 'action' => 'removed'];
        }

        try {
            $binary = generateTcpdfDocumentBinary('order', $orderId, ['hide_prices' => true]);
        } catch (Throwable $e) {
            error_log('Projektdokument Auftrags-PDF: ' . $e->getMessage());
            return ['success' => false, 'message' => 'PDF konnte nicht erzeugt werden.'];
        }

        if ($binary === '') {
            return ['success' => false, 'message' => 'PDF-Ausgabe leer.'];
        }

        $orderNumber = trim((string) ($order['order_number'] ?? ('Auftrag_' . $orderId)));
        $safeNumber = preg_replace('/[^a-zA-Z0-9._-äöüÄÖÜß]/u', '_', $orderNumber);
        if ($safeNumber === '') {
            $safeNumber = 'Auftrag_' . $orderId;
        }
        $displayName = 'Auftrag_' . $safeNumber . '_Positionen.pdf';

        $existing = null;
        if (self::hasSourceOrderColumn()) {
            $existing = db()->fetchOne(
                'SELECT * FROM project_doc_files WHERE source_order_id = ?',
                [$orderId]
            );
        } else {
            $existing = db()->fetchOne(
                'SELECT * FROM project_doc_files WHERE project_id = ? AND storage_relative LIKE ?',
                [$projectId, '%auto_order_' . $orderId . '_%']
            );
        }

        $relDir = 'uploads/project_documents/' . $projectId . '/';
        $absDir = __DIR__ . '/../../' . $relDir;
        if (!is_dir($absDir)) {
            mkdir($absDir, 0755, true);
        }

        if ($existing) {
            $absPath = self::absolutePathFromRecord($existing);
            if (!file_put_contents($absPath, $binary)) {
                return ['success' => false, 'message' => 'PDF konnte nicht gespeichert werden.'];
            }
            db()->update('project_doc_files', [
                'project_id' => $projectId,
                'folder_id' => null,
                'original_filename' => $displayName,
                'file_size' => strlen($binary),
                'mime_type' => 'application/pdf',
                'description' => 'Auftragspositionen ohne Preise (automatisch)',
            ], 'id = ?', [(int) $existing['id']]);
            return ['success' => true, 'action' => 'updated', 'id' => (int) $existing['id']];
        }

        $storedName = 'auto_order_' . $orderId . '_' . bin2hex(random_bytes(8)) . '.pdf';
        $relPath = $relDir . $storedName;
        $absPath = $absDir . $storedName;
        if (!file_put_contents($absPath, $binary)) {
            return ['success' => false, 'message' => 'PDF konnte nicht gespeichert werden.'];
        }

        $row = [
            'project_id' => $projectId,
            'folder_id' => null,
            'original_filename' => $displayName,
            'storage_relative' => $relPath,
            'file_size' => strlen($binary),
            'mime_type' => 'application/pdf',
            'description' => 'Auftragspositionen ohne Preise (automatisch)',
            'uploaded_by' => null,
        ];
        if (self::hasSourceOrderColumn()) {
            $row['source_order_id'] = $orderId;
        }

        $id = (int) db()->insert('project_doc_files', $row);
        return ['success' => true, 'action' => 'created', 'id' => $id];
    }

    public static function removeOrderPdf(int $orderId): void {
        if ($orderId <= 0 || !self::hasSourceOrderColumn()) {
            return;
        }
        $row = db()->fetchOne(
            'SELECT * FROM project_doc_files WHERE source_order_id = ?',
            [$orderId]
        );
        if ($row) {
            self::deleteFile((int) $row['id'], (int) $row['project_id'], true);
        }
    }

    /**
     * Alle verknüpften Aufträge eines Projekts als PDF ohne Preise synchronisieren.
     */
    public static function syncAllOrderPdfsForProject(int $projectId): void {
        if ($projectId <= 0 || !db()->tableExists('orders')) {
            return;
        }

        $orders = db()->fetchAll(
            "SELECT id FROM orders WHERE project_id = ? AND status != 'cancelled' ORDER BY id ASC",
            [$projectId]
        );
        foreach ($orders as $orderRow) {
            self::syncOrderPdfWithoutPrices((int) ($orderRow['id'] ?? 0));
        }

        if (!self::hasSourceOrderColumn()) {
            return;
        }

        $orphans = db()->fetchAll(
            "SELECT f.id, f.project_id
             FROM project_doc_files f
             LEFT JOIN orders o ON o.id = f.source_order_id
             WHERE f.project_id = ?
               AND f.source_order_id IS NOT NULL
               AND (o.id IS NULL OR o.project_id IS NULL OR o.project_id != ? OR o.status = 'cancelled')",
            [$projectId, $projectId]
        );
        foreach ($orphans as $orphan) {
            self::deleteFile((int) $orphan['id'], (int) $orphan['project_id'], true);
        }
    }

    public static function orderPdfPreviewUrl(int $orderId): string {
        return '../documents/pdf.php?type=order&id=' . $orderId . '&hide_prices=1';
    }

    /**
     * Montageauftrag-PDF in Projektdokumenten ablegen/aktualisieren.
     */
    public static function syncMontageOrderPdf(int $montageOrderId): array {
        if ($montageOrderId <= 0 || !db()->tableExists('project_doc_files')) {
            return ['success' => false, 'message' => 'Ungültige Montageauftrag-ID.'];
        }
        if (!self::hasSourceMontageColumn()) {
            return ['success' => false, 'message' => 'Datenbank-Update 2.58.0 erforderlich.'];
        }

        require_once __DIR__ . '/montage_order.class.php';
        require_once __DIR__ . '/montage_order_pdf_generator.php';

        $montage = MontageOrder::getById($montageOrderId);
        if (!$montage) {
            self::removeMontagePdf($montageOrderId);
            return ['success' => true, 'action' => 'removed'];
        }

        $projectId = (int) ($montage['project_id'] ?? 0);
        if ($projectId <= 0) {
            return ['success' => false, 'message' => 'Montageauftrag ist keinem Projekt zugeordnet.'];
        }

        try {
            $binary = MontageOrderPdfGenerator::generateBinary($montageOrderId);
        } catch (Throwable $e) {
            error_log('Projektdokument Montageauftrag-PDF: ' . $e->getMessage());
            return ['success' => false, 'message' => 'PDF konnte nicht erzeugt werden.'];
        }

        if ($binary === '') {
            return ['success' => false, 'message' => 'PDF-Ausgabe leer.'];
        }

        $deployment = MontageOrder::getDeploymentForMontage($montage);
        $dateLabel = $deployment && !empty($deployment['deployment_date'])
            ? date('Y-m-d', strtotime((string) $deployment['deployment_date']))
            : date('Y-m-d');
        $displayName = 'Montageauftrag_' . $dateLabel . '_' . $montageOrderId . '.pdf';

        $existing = db()->fetchOne(
            'SELECT * FROM project_doc_files WHERE source_montage_order_id = ?',
            [$montageOrderId]
        );

        $relDir = 'uploads/project_documents/' . $projectId . '/';
        $absDir = __DIR__ . '/../../' . $relDir;
        if (!is_dir($absDir)) {
            mkdir($absDir, 0755, true);
        }

        $attachmentCount = count(MontageOrder::getDeploymentAttachments((int) ($montage['deployment_id'] ?? 0)));
        $description = 'Montageauftrag (automatisch)';
        if ($attachmentCount > 0) {
            $description .= ' – Anhangvermerk: ' . $attachmentCount . ' Datei(en) am Einsatz hinterlegt';
        }

        if ($existing) {
            $absPath = self::absolutePathFromRecord($existing);
            if (!file_put_contents($absPath, $binary)) {
                return ['success' => false, 'message' => 'PDF konnte nicht gespeichert werden.'];
            }
            db()->update('project_doc_files', [
                'project_id' => $projectId,
                'folder_id' => null,
                'original_filename' => $displayName,
                'file_size' => strlen($binary),
                'mime_type' => 'application/pdf',
                'description' => $description,
            ], 'id = ?', [(int) $existing['id']]);
            return [
                'success' => true,
                'action' => 'updated',
                'id' => (int) $existing['id'],
                'filename' => $displayName,
            ];
        }

        $storedName = 'auto_montage_' . $montageOrderId . '_' . bin2hex(random_bytes(8)) . '.pdf';
        $relPath = $relDir . $storedName;
        $absPath = $absDir . $storedName;
        if (!file_put_contents($absPath, $binary)) {
            return ['success' => false, 'message' => 'PDF konnte nicht gespeichert werden.'];
        }

        $id = (int) db()->insert('project_doc_files', [
            'project_id' => $projectId,
            'folder_id' => null,
            'source_montage_order_id' => $montageOrderId,
            'original_filename' => $displayName,
            'storage_relative' => $relPath,
            'file_size' => strlen($binary),
            'mime_type' => 'application/pdf',
            'description' => $description,
            'uploaded_by' => null,
        ]);

        return [
            'success' => true,
            'action' => 'created',
            'id' => $id,
            'filename' => $displayName,
        ];
    }

    public static function removeMontagePdf(int $montageOrderId): void {
        if ($montageOrderId <= 0 || !self::hasSourceMontageColumn()) {
            return;
        }
        $row = db()->fetchOne(
            'SELECT * FROM project_doc_files WHERE source_montage_order_id = ?',
            [$montageOrderId]
        );
        if ($row) {
            self::deleteFile((int) $row['id'], (int) $row['project_id'], true);
        }
    }

    public static function montagePdfPreviewUrl(int $montageOrderId): string {
        return 'montage_order_pdf.php?id=' . $montageOrderId;
    }
}
