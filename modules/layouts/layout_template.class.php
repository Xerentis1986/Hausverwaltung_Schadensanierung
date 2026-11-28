<?php
/**
 * Beleglayout-Templates (Admin-Editor)
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

class LayoutTemplate {
    public static function getAllowedDocTypes() {
        return array_keys(Settings::getDocumentTextTypes());
    }

    public static function isValidDocType($docType) {
        return in_array((string)$docType, self::getAllowedDocTypes(), true);
    }

    public static function getAllByDocType($docType) {
        if (!self::isValidDocType($docType)) {
            return [];
        }
        return db()->fetchAll(
            "SELECT id, doc_type, name, layout_json, is_active, created_by, created_at, updated_at
             FROM document_layout_templates
             WHERE doc_type = ?
             ORDER BY updated_at DESC, id DESC",
            [$docType]
        );
    }

    public static function getById($id) {
        return db()->fetchOne(
            "SELECT id, doc_type, name, layout_json, is_active, created_by, created_at, updated_at
             FROM document_layout_templates
             WHERE id = ?",
            [(int)$id]
        );
    }

    public static function save($data, $id = null) {
        $docType = (string)($data['doc_type'] ?? '');
        if (!self::isValidDocType($docType)) {
            return ['success' => false, 'message' => 'Ungültiger Belegtyp.'];
        }

        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            return ['success' => false, 'message' => 'Bitte einen Template-Namen eingeben.'];
        }

        $layoutJson = (string)($data['layout_json'] ?? '');
        if ($layoutJson === '') {
            return ['success' => false, 'message' => 'Leeres Layout kann nicht gespeichert werden.'];
        }

        $decoded = json_decode($layoutJson, true);
        if (!is_array($decoded)) {
            return ['success' => false, 'message' => 'Layout-JSON ist ungültig.'];
        }

        $payload = [
            'doc_type' => $docType,
            'name' => $name,
            'layout_json' => json_encode($decoded, JSON_UNESCAPED_UNICODE),
            'is_active' => !empty($data['is_active']) ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($id) {
            db()->update('document_layout_templates', $payload, 'id = ?', [(int)$id]);
            self::appendVersion((int)$id, 'save', $name, $payload['layout_json']);
            return ['success' => true, 'id' => (int)$id];
        }

        $payload['created_by'] = (int)($_SESSION['user_id'] ?? 0) ?: null;
        $payload['created_at'] = date('Y-m-d H:i:s');
        $newId = db()->insert('document_layout_templates', $payload);
        self::appendVersion((int)$newId, 'create', $name, $payload['layout_json']);
        return ['success' => true, 'id' => (int)$newId];
    }

    private static function appendVersion($templateId, $actionType, $name, $layoutJson) {
        $max = db()->fetchOne(
            "SELECT MAX(version_no) AS max_v FROM document_layout_template_versions WHERE template_id = ?",
            [(int)$templateId]
        );
        $nextVersion = ((int)($max['max_v'] ?? 0)) + 1;
        db()->insert('document_layout_template_versions', [
            'template_id' => (int)$templateId,
            'version_no' => $nextVersion,
            'action_type' => (string)$actionType,
            'name' => (string)$name,
            'layout_json' => (string)$layoutJson,
            'changed_by' => (int)($_SESSION['user_id'] ?? 0) ?: null,
        ]);
    }

    public static function getVersionHistory($templateId) {
        return db()->fetchAll(
            "SELECT id, template_id, version_no, action_type, name, created_at
             FROM document_layout_template_versions
             WHERE template_id = ?
             ORDER BY version_no DESC",
            [(int)$templateId]
        );
    }

    public static function rollbackToVersion($templateId, $versionNo) {
        $templateId = (int)$templateId;
        $versionNo = (int)$versionNo;
        if ($templateId <= 0 || $versionNo <= 0) {
            return ['success' => false, 'message' => 'Ungültige Version.'];
        }
        $version = db()->fetchOne(
            "SELECT name, layout_json FROM document_layout_template_versions WHERE template_id = ? AND version_no = ?",
            [$templateId, $versionNo]
        );
        if (!$version) {
            return ['success' => false, 'message' => 'Version nicht gefunden.'];
        }
        db()->update('document_layout_templates', [
            'name' => $version['name'],
            'layout_json' => $version['layout_json'],
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$templateId]);
        self::appendVersion($templateId, 'rollback', (string)$version['name'], (string)$version['layout_json']);
        return ['success' => true];
    }

    public static function exportTemplate($templateId) {
        $tpl = self::getById((int)$templateId);
        if (!$tpl) {
            return null;
        }
        return [
            'meta' => [
                'exported_at' => date('c'),
                'doc_type' => $tpl['doc_type'],
                'name' => $tpl['name'],
            ],
            'layout' => json_decode((string)$tpl['layout_json'], true),
        ];
    }

    public static function importTemplate($docType, $name, $layout) {
        if (!self::isValidDocType($docType)) {
            return ['success' => false, 'message' => 'Ungültiger Belegtyp.'];
        }
        if (!is_array($layout)) {
            return ['success' => false, 'message' => 'Ungültige Layout-Daten.'];
        }
        return self::save([
            'doc_type' => $docType,
            'name' => $name !== '' ? $name : 'Importiertes Template',
            'layout_json' => json_encode($layout, JSON_UNESCAPED_UNICODE),
            'is_active' => 1
        ], null);
    }

    public static function delete($id) {
        $id = (int)$id;
        if ($id <= 0) {
            return ['success' => false, 'message' => 'Ungültige Template-ID.'];
        }

        $tpl = self::getById($id);
        if (!$tpl) {
            return ['success' => false, 'message' => 'Vorlage nicht gefunden.'];
        }

        $docType = (string)($tpl['doc_type'] ?? '');
        $name = (string)($tpl['name'] ?? '');
        $wasActive = Settings::getDocumentLayoutSelection($docType) === 'tpl:' . $id;

        db()->delete('document_layout_templates', 'id = ?', [$id]);

        if ($wasActive) {
            Settings::setDocumentLayoutSelection($docType, 'base');
        }

        $message = 'Vorlage „' . $name . '“ wurde gelöscht.';
        if ($wasActive) {
            $message .= ' Das Basislayout ist für diesen Belegtyp jetzt aktiv.';
        }

        return ['success' => true, 'message' => $message];
    }
}

