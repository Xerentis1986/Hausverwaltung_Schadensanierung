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

    public static function deleteFile($id, $projectId) {
        $row = self::getFileRecord($id);
        if (!$row || (int) $row['project_id'] !== (int) $projectId) {
            return ['success' => false, 'message' => 'Datei nicht gefunden.'];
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
}
