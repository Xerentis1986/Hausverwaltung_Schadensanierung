<?php
/**
 * Übernahme konfigurierter Positionen in Beleg-Formulare
 */
require_once __DIR__ . '/FensterKonfigurator.php';

class FensterKonfiguratorDocumentImport
{
    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    public static function applyPending(array $items, string $documentType, $documentId = null): array
    {
        if (empty($_SESSION['fk_document_import'])) {
            return $items;
        }

        $payload = $_SESSION['fk_document_import'];
        unset($_SESSION['fk_document_import']);

        if ((string) ($payload['document_type'] ?? '') !== $documentType) {
            return $items;
        }

        $payloadDocId = $payload['document_id'] ?? null;
        $currentDocId = $documentId !== null && $documentId !== '' ? (int) $documentId : null;
        if ($payloadDocId !== null && $currentDocId !== null && (int) $payloadDocId !== $currentDocId) {
            return $items;
        }

        $importLines = $payload['lines'] ?? [];
        if (!is_array($importLines) || !$importLines) {
            return $items;
        }

        $isPlaceholder = count($items) === 1
            && trim((string) ($items[0]['description'] ?? '')) === ''
            && (float) ($items[0]['unit_price'] ?? 0) == 0.0;

        if ($isPlaceholder) {
            $items = [];
        }

        $pos = count($items);
        foreach ($importLines as $line) {
            if (empty($line['description'])) {
                continue;
            }
            $pos++;
            $items[] = [
                'position' => $pos,
                'item_type' => $line['item_type'] ?? 'normal',
                'outline_position' => $line['outline_position'] ?? null,
                'description' => (string) $line['description'],
                'quantity' => (float) ($line['quantity'] ?? 1),
                'unit' => $line['unit'] ?? 'Stk',
                'unit_price' => (float) ($line['unit_price'] ?? 0),
                'discount_percent' => (float) ($line['discount_percent'] ?? 0),
                'discount_amount' => (float) ($line['discount_amount'] ?? 0),
                'total_price' => (float) ($line['total_price'] ?? 0),
            ];
        }

        if (!$items) {
            $items[] = [
                'position' => 1,
                'item_type' => 'normal',
                'outline_position' => null,
                'description' => '',
                'quantity' => 1,
                'unit' => 'Stk',
                'unit_price' => 0,
                'discount_percent' => 0,
                'discount_amount' => 0,
                'total_price' => 0,
            ];
        }

        return $items;
    }

    public static function hasFlashMessage(): bool
    {
        return !empty($_SESSION['fk_import_flash']);
    }

    public static function getFlashMessage(): string
    {
        $msg = (string) ($_SESSION['fk_import_flash'] ?? '');
        unset($_SESSION['fk_import_flash']);
        return $msg;
    }

    public static function setFlashMessage(string $message): void
    {
        $_SESSION['fk_import_flash'] = $message;
    }
}
