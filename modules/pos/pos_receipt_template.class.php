<?php
/**
 * Kassenbon-Layout Vorlagen (80 mm Thermal)
 */

require_once __DIR__ . '/../../db/database.php';

class PosReceiptTemplate
{
    public static function getDefault(): ?array
    {
        if (!db()->tableExists('pos_receipt_templates')) {
            return null;
        }
        $row = db()->fetchOne('SELECT * FROM pos_receipt_templates WHERE is_default = 1 LIMIT 1');
        if ($row) {
            return $row;
        }
        return db()->fetchOne('SELECT * FROM pos_receipt_templates ORDER BY id ASC LIMIT 1') ?: null;
    }

    public static function decodeLayout(?array $tpl): array
    {
        if (!$tpl) {
            return self::defaultLayout();
        }
        $decoded = json_decode($tpl['layout_json'] ?? '{}', true);
        return is_array($decoded) ? $decoded : self::defaultLayout();
    }

    public static function defaultLayout(): array
    {
        return [
            'elements' => [
                ['id' => 'h1', 'type' => 'text', 'x' => 2, 'y' => 2, 'w' => 76, 'h' => 6, 'fontSize' => 10, 'align' => 'center', 'bold' => true, 'content' => '{company_name}'],
                ['id' => 'h2', 'type' => 'text', 'x' => 2, 'y' => 8, 'w' => 76, 'h' => 4, 'fontSize' => 7, 'align' => 'center', 'content' => '{company_address}'],
                ['id' => 'line1', 'type' => 'line', 'x' => 2, 'y' => 14, 'w' => 76, 'h' => 1],
                ['id' => 'nr', 'type' => 'text', 'x' => 2, 'y' => 16, 'w' => 76, 'h' => 4, 'fontSize' => 8, 'content' => 'Beleg-Nr. {receipt_number}'],
                ['id' => 'dt', 'type' => 'text', 'x' => 2, 'y' => 20, 'w' => 76, 'h' => 4, 'fontSize' => 7, 'content' => '{receipt_date}'],
                ['id' => 'items', 'type' => 'text', 'x' => 2, 'y' => 26, 'w' => 76, 'h' => 30, 'fontSize' => 8, 'content' => '{items_block}'],
                ['id' => 'total', 'type' => 'text', 'x' => 2, 'y' => 58, 'w' => 76, 'h' => 6, 'fontSize' => 10, 'align' => 'right', 'bold' => true, 'content' => 'Summe: {total_gross} €'],
                ['id' => 'qr', 'type' => 'qr', 'x' => 28, 'y' => 66, 'w' => 24, 'h' => 24, 'source' => 'rksv_qr'],
                ['id' => 'foot', 'type' => 'text', 'x' => 2, 'y' => 92, 'w' => 76, 'h' => 8, 'fontSize' => 7, 'align' => 'center', 'content' => '{footer_text}'],
            ],
        ];
    }

    public static function ensureDefault(): void
    {
        if (!db()->tableExists('pos_receipt_templates')) {
            return;
        }
        $count = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM pos_receipt_templates')['c'] ?? 0);
        if ($count > 0) {
            return;
        }
        db()->insert('pos_receipt_templates', [
            'name' => 'Standard 80 mm',
            'width_mm' => 80,
            'layout_json' => json_encode(self::defaultLayout(), JSON_UNESCAPED_UNICODE),
            'is_default' => 1,
        ]);
    }

    public static function save(array $data, ?int $id = null): array
    {
        $name = trim((string) ($data['name'] ?? 'Kassenbon'));
        $layout = $data['layout'] ?? self::defaultLayout();
        $payload = [
            'name' => $name,
            'width_mm' => (float) ($data['width_mm'] ?? 80),
            'layout_json' => json_encode($layout, JSON_UNESCAPED_UNICODE),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($id) {
            db()->update('pos_receipt_templates', $payload, 'id = ?', [$id]);
            return ['success' => true, 'id' => $id];
        }
        $payload['is_default'] = 1;
        $payload['created_at'] = date('Y-m-d H:i:s');
        db()->query('UPDATE pos_receipt_templates SET is_default = 0');
        $newId = db()->insert('pos_receipt_templates', $payload);
        return ['success' => true, 'id' => (int) $newId];
    }
}
