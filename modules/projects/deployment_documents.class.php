<?php
/**
 * Einsatz-Medien: virtuelle Ordner + Dateiablage unter uploads/deployment_documents/
 */

require_once __DIR__ . '/../../db/database.php';

class DeploymentDocuments {

    public static function ensureTables(): bool {
        return db()->tableExists('deployment_doc_folders') && db()->tableExists('deployment_doc_files');
    }

    public static function baseUploadDir() {
        return __DIR__ . '/../../uploads/deployment_documents/';
    }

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

    public static function getDeployment($id) {
        if (!db()->tableExists('project_deployments')) {
            return null;
        }
        return db()->fetchOne('SELECT * FROM project_deployments WHERE id = ?', [$id]);
    }

    public static function getFolder($id) {
        return db()->fetchOne('SELECT * FROM deployment_doc_folders WHERE id = ?', [$id]);
    }

    public static function getFolders($deploymentId, $parentId) {
        if ($parentId === null || $parentId === '') {
            return db()->fetchAll(
                'SELECT * FROM deployment_doc_folders WHERE deployment_id = ? AND parent_id IS NULL ORDER BY name ASC',
                [$deploymentId]
            );
        }
        return db()->fetchAll(
            'SELECT * FROM deployment_doc_folders WHERE deployment_id = ? AND parent_id = ? ORDER BY name ASC',
            [$deploymentId, $parentId]
        );
    }

    public static function getFiles($deploymentId, $folderId) {
        if ($folderId === null || $folderId === '') {
            return db()->fetchAll(
                'SELECT f.*, u.first_name, u.last_name FROM deployment_doc_files f
                 LEFT JOIN users u ON f.uploaded_by = u.id
                 WHERE f.deployment_id = ? AND f.folder_id IS NULL ORDER BY f.original_filename ASC',
                [$deploymentId]
            );
        }
        return db()->fetchAll(
            'SELECT f.*, u.first_name, u.last_name FROM deployment_doc_files f
             LEFT JOIN users u ON f.uploaded_by = u.id
             WHERE f.deployment_id = ? AND f.folder_id = ? ORDER BY f.original_filename ASC',
            [$deploymentId, $folderId]
        );
    }

    public static function countItems($deploymentId) {
        $a = db()->fetchOne('SELECT COUNT(*) AS c FROM deployment_doc_folders WHERE deployment_id = ?', [$deploymentId]);
        $b = db()->fetchOne('SELECT COUNT(*) AS c FROM deployment_doc_files WHERE deployment_id = ?', [$deploymentId]);
        return (int) ($a['c'] ?? 0) + (int) ($b['c'] ?? 0);
    }

    public static function getBreadcrumb($deploymentId, $folderId) {
        $crumb = [['id' => null, 'name' => 'Einsatz-Medien']];
        if ($folderId === null || $folderId === '') {
            return $crumb;
        }
        $chain = [];
        $fid = (int) $folderId;
        while ($fid > 0) {
            $row = self::getFolder($fid);
            if (!$row || (int) $row['deployment_id'] !== (int) $deploymentId) {
                break;
            }
            $chain[] = ['id' => (int) $row['id'], 'name' => $row['name']];
            $fid = $row['parent_id'] !== null ? (int) $row['parent_id'] : 0;
        }
        return array_merge($crumb, array_reverse($chain));
    }

    public static function createFolder($deploymentId, $parentId, $name, $userId) {
        if (!self::getDeployment($deploymentId)) {
            return ['success' => false, 'message' => 'Einsatz nicht gefunden.'];
        }
        $name = self::sanitizeFolderName($name);
        if ($name === null) {
            return ['success' => false, 'message' => 'Ungültiger Ordnername.'];
        }
        $pid = $parentId === null || $parentId === '' ? null : (int) $parentId;
        if ($pid !== null) {
            $p = self::getFolder($pid);
            if (!$p || (int) $p['deployment_id'] !== (int) $deploymentId) {
                return ['success' => false, 'message' => 'Übergeordneter Ordner ungültig.'];
            }
        }
        $dup = db()->fetchOne(
            'SELECT id FROM deployment_doc_folders WHERE deployment_id = ? AND ' .
            ($pid === null ? 'parent_id IS NULL' : 'parent_id = ?') . ' AND name = ?',
            $pid === null ? [$deploymentId, $name] : [$deploymentId, $pid, $name]
        );
        if ($dup) {
            return ['success' => false, 'message' => 'Ein Ordner mit diesem Namen existiert bereits hier.'];
        }
        $id = db()->insert('deployment_doc_folders', [
            'deployment_id' => $deploymentId,
            'parent_id' => $pid,
            'name' => $name,
            'created_by' => $userId ?: null,
        ]);
        return ['success' => true, 'id' => $id];
    }

    public static function uploadFile($deploymentId, $folderId, $file, $userId, $description = '') {
        if (!self::getDeployment($deploymentId)) {
            return ['success' => false, 'message' => 'Einsatz nicht gefunden.'];
        }
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['success' => false, 'message' => 'Keine gültige Upload-Datei.'];
        }
        $fid = $folderId === null || $folderId === '' ? null : (int) $folderId;
        if ($fid !== null) {
            $f = self::getFolder($fid);
            if (!$f || (int) $f['deployment_id'] !== (int) $deploymentId) {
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

        $relDir = 'uploads/deployment_documents/' . (int) $deploymentId . '/';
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

        $id = db()->insert('deployment_doc_files', [
            'deployment_id' => $deploymentId,
            'folder_id' => $fid,
            'original_filename' => $orig,
            'storage_relative' => $relPath,
            'file_size' => $size,
            'mime_type' => substr($mime, 0, 250),
            'description' => $description !== '' ? $description : null,
            'uploaded_by' => $userId ?: null,
        ]);

        return ['success' => true, 'id' => $id, 'filename' => $orig];
    }

    /**
     * Mehrere Dateien aus $_FILES['files'] (multiple) hochladen.
     */
    public static function uploadFiles($deploymentId, $folderId, array $filesField, $userId, $description = '') {
        $normalized = self::normalizeFilesArray($filesField);
        if (empty($normalized)) {
            return ['success' => false, 'message' => 'Keine Dateien ausgewählt.'];
        }
        $uploaded = [];
        $errors = [];
        foreach ($normalized as $file) {
            $res = self::uploadFile($deploymentId, $folderId, $file, $userId, $description);
            if ($res['success']) {
                $uploaded[] = $res;
            } else {
                $errors[] = ($file['name'] ?? 'Datei') . ': ' . ($res['message'] ?? 'Fehler');
            }
        }
        if (empty($uploaded)) {
            return ['success' => false, 'message' => implode("\n", $errors) ?: 'Upload fehlgeschlagen.'];
        }
        return [
            'success' => true,
            'uploaded' => $uploaded,
            'errors' => $errors,
            'message' => count($uploaded) . ' Datei(en) hochgeladen.' . ($errors ? ' (' . count($errors) . ' Fehler)' : ''),
        ];
    }

    public static function normalizeFilesArray(array $filesField): array {
        if (empty($filesField['name'])) {
            return [];
        }
        if (!is_array($filesField['name'])) {
            return [$filesField];
        }
        $out = [];
        foreach ($filesField['name'] as $i => $name) {
            if ($name === '' || ($filesField['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = [
                'name' => $name,
                'type' => $filesField['type'][$i] ?? '',
                'tmp_name' => $filesField['tmp_name'][$i] ?? '',
                'error' => $filesField['error'][$i] ?? UPLOAD_ERR_OK,
                'size' => $filesField['size'][$i] ?? 0,
            ];
        }
        return $out;
    }

    public static function getFileRecord($id) {
        return db()->fetchOne('SELECT * FROM deployment_doc_files WHERE id = ?', [$id]);
    }

    public static function deleteFile($id, $deploymentId) {
        $row = self::getFileRecord($id);
        if (!$row || (int) $row['deployment_id'] !== (int) $deploymentId) {
            return ['success' => false, 'message' => 'Datei nicht gefunden.'];
        }
        $abs = self::absolutePathFromRecord($row);
        if (is_file($abs)) {
            @unlink($abs);
        }
        db()->delete('deployment_doc_files', 'id = ?', [$id]);
        return ['success' => true];
    }

    public static function deleteFolder($id, $deploymentId) {
        $row = self::getFolder($id);
        if (!$row || (int) $row['deployment_id'] !== (int) $deploymentId) {
            return ['success' => false, 'message' => 'Ordner nicht gefunden.'];
        }
        $children = db()->fetchAll('SELECT id FROM deployment_doc_folders WHERE parent_id = ?', [$id]);
        foreach ($children as $ch) {
            $r = self::deleteFolder((int) $ch['id'], $deploymentId);
            if (!$r['success']) {
                return $r;
            }
        }
        $files = db()->fetchAll('SELECT id FROM deployment_doc_files WHERE folder_id = ?', [$id]);
        foreach ($files as $f) {
            self::deleteFile((int) $f['id'], $deploymentId);
        }
        db()->delete('deployment_doc_folders', 'id = ?', [$id]);
        return ['success' => true];
    }

    public static function deleteAllForDeployment($deploymentId) {
        $deploymentId = (int) $deploymentId;
        if ($deploymentId <= 0) {
            return;
        }
        $roots = db()->fetchAll(
            'SELECT id FROM deployment_doc_folders WHERE deployment_id = ? AND parent_id IS NULL',
            [$deploymentId]
        );
        foreach ($roots as $r) {
            self::deleteFolder((int) $r['id'], $deploymentId);
        }
        $rootFiles = db()->fetchAll(
            'SELECT id FROM deployment_doc_files WHERE deployment_id = ? AND folder_id IS NULL',
            [$deploymentId]
        );
        foreach ($rootFiles as $f) {
            self::deleteFile((int) $f['id'], $deploymentId);
        }
        $dir = self::baseUploadDir() . $deploymentId;
        if (is_dir($dir)) {
            @rmdir($dir);
        }
    }

    public static function absolutePathFromRecord(array $row) {
        return __DIR__ . '/../../' . $row['storage_relative'];
    }

    public static function formatBytes($b) {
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

    public static function mediaPayload($deploymentId, $folderId = null) {
        $folderId = ($folderId === null || $folderId === '') ? null : (int) $folderId;
        if ($folderId) {
            $fcheck = self::getFolder($folderId);
            if (!$fcheck || (int) $fcheck['deployment_id'] !== $deploymentId) {
                $folderId = null;
            }
        }
        $folders = self::getFolders($deploymentId, $folderId);
        $files = self::getFiles($deploymentId, $folderId);
        $breadcrumb = self::getBreadcrumb($deploymentId, $folderId);
        $items = [];
        foreach ($folders as $fd) {
            $items[] = [
                'kind' => 'folder',
                'id' => (int) $fd['id'],
                'name' => $fd['name'],
                'created_at' => $fd['created_at'],
            ];
        }
        foreach ($files as $fi) {
            $items[] = [
                'kind' => 'file',
                'id' => (int) $fi['id'],
                'name' => $fi['original_filename'],
                'description' => $fi['description'] ?? '',
                'mime_type' => $fi['mime_type'] ?? '',
                'file_size' => (int) ($fi['file_size'] ?? 0),
                'file_size_label' => self::formatBytes($fi['file_size'] ?? 0),
                'uploaded_at' => $fi['uploaded_at'],
                'uploaded_by' => trim(($fi['first_name'] ?? '') . ' ' . ($fi['last_name'] ?? '')),
                'previewable' => self::isPreviewableMime($fi['mime_type'] ?? ''),
                'preview_url' => 'deployment_document_download.php?id=' . (int) $fi['id'] . '&inline=1',
            ];
        }
        return [
            'folder_id' => $folderId,
            'breadcrumb' => $breadcrumb,
            'items' => $items,
            'total' => self::countItems($deploymentId),
        ];
    }
}
