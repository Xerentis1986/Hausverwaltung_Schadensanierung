<?php
/**
 * Artikeletiketten-Vorlagen
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/label_presets.php';

class LabelTemplate
{
    public static function getAll(?string $orderSql = null): array
    {
        $order = ($orderSql !== null && $orderSql !== '')
            ? $orderSql
            : 'is_system DESC, is_default DESC, name ASC';
        return db()->fetchAll(
            'SELECT * FROM article_label_templates ORDER BY ' . $order
        );
    }

    public static function getById(int $id): ?array
    {
        $row = db()->fetchOne('SELECT * FROM article_label_templates WHERE id = ?', [$id]);
        return $row ?: null;
    }

    public static function getDefault(): ?array
    {
        $row = db()->fetchOne('SELECT * FROM article_label_templates WHERE is_default = 1 LIMIT 1');
        if ($row) {
            return $row;
        }
        return db()->fetchOne('SELECT * FROM article_label_templates ORDER BY id ASC LIMIT 1') ?: null;
    }

    public static function decodeLayout(array $template): array
    {
        $json = $template['layout_json'] ?? '{}';
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : ['elements' => []];
    }

    public static function decodeOutputModes(array $template): array
    {
        $raw = $template['output_modes'] ?? '["pdf","zpl"]';
        if (is_array($raw)) {
            return $raw;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ['pdf', 'zpl'];
    }

    public static function decodeSheetConfig(array $template): ?array
    {
        $raw = $template['sheet_config'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_array($raw)) {
            return $raw;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    public static function save(array $data, ?int $id = null): array
    {
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            return ['success' => false, 'message' => 'Bitte einen Namen eingeben.'];
        }
        $width = max(10, (float)($data['width_mm'] ?? 50));
        $height = max(10, (float)($data['height_mm'] ?? 30));
        $layout = $data['layout'] ?? $data['layout_json'] ?? null;
        if (is_string($layout)) {
            $decoded = json_decode($layout, true);
        } else {
            $decoded = $layout;
        }
        if (!is_array($decoded)) {
            return ['success' => false, 'message' => 'Ungültiges Layout.'];
        }

        $payload = [
            'name' => $name,
            'width_mm' => $width,
            'height_mm' => $height,
            'layout_json' => json_encode($decoded, JSON_UNESCAPED_UNICODE),
            'output_modes' => json_encode($data['output_modes'] ?? ['pdf', 'zpl']),
            'sheet_preset' => $data['sheet_preset'] ?? null,
            'sheet_config' => isset($data['sheet_config']) ? json_encode($data['sheet_config']) : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($id) {
            $existing = self::getById($id);
            if (!$existing) {
                return ['success' => false, 'message' => 'Vorlage nicht gefunden.'];
            }
            if (!empty($existing['is_system']) && empty($data['allow_system_edit'])) {
                unset($payload['name']);
            }
            db()->update('article_label_templates', $payload, 'id = ?', [$id]);
            return ['success' => true, 'id' => $id];
        }

        $payload['is_system'] = 0;
        $payload['is_default'] = 0;
        $payload['created_at'] = date('Y-m-d H:i:s');
        $newId = db()->insert('article_label_templates', $payload);
        return ['success' => true, 'id' => (int)$newId];
    }

    public static function delete(int $id): array
    {
        $tpl = self::getById($id);
        if (!$tpl) {
            return ['success' => false, 'message' => 'Vorlage nicht gefunden.'];
        }
        if (!empty($tpl['is_system'])) {
            return ['success' => false, 'message' => 'System-Vorlagen können nicht gelöscht werden.'];
        }
        db()->delete('article_label_templates', 'id = ?', [$id]);
        if (!empty($tpl['is_default'])) {
            $next = db()->fetchOne('SELECT id FROM article_label_templates ORDER BY id ASC LIMIT 1');
            if ($next) {
                self::setDefault((int)$next['id']);
            }
        }
        return ['success' => true];
    }

    public static function setDefault(int $id): void
    {
        db()->query('UPDATE article_label_templates SET is_default = 0');
        db()->update('article_label_templates', ['is_default' => 1], 'id = ?', [$id]);
    }

    public static function ensureSystemTemplates(): void
    {
        if (!db()->tableExists('article_label_templates')) {
            return;
        }
        $row = db()->fetchOne('SELECT COUNT(*) AS c FROM article_label_templates');
        if ((int)($row['c'] ?? 0) === 0) {
            LabelPresets::seedIfEmpty(db());
            return;
        }
        LabelPresets::syncMissingSystemPresets(db());
    }

    public static function logPrintJob(int $userId, int $templateId, array $articleIds, int $copies, string $format): void
    {
        if (!db()->tableExists('article_label_print_jobs')) {
            return;
        }
        db()->insert('article_label_print_jobs', [
            'user_id' => $userId ?: null,
            'template_id' => $templateId,
            'article_ids' => json_encode(array_values($articleIds)),
            'copies' => max(1, $copies),
            'output_format' => $format,
        ]);
    }
}
