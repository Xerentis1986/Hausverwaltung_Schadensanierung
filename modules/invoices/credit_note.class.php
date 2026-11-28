<?php
/**
 * Gutschriften
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/invoice.class.php';
require_once __DIR__ . '/../documents/document_line_items.php';
require_once __DIR__ . '/../settings/settings.class.php';

class CreditNote {

    public static function generateCreditNoteNumber() {
        return Settings::generateCompactYearPrefixedNumber('credit_notes', 'credit_note_number', 'G');
    }

    public static function getById($id) {
        return db()->fetchOne(
            "SELECT cn.*, c.company_name, c.title_prefix, c.title_suffix, c.first_name, c.last_name, c.street, c.zip_code, c.city, c.customer_number,
                    i.invoice_number AS ref_invoice_number, p.project_number, p.name AS project_name
             FROM credit_notes cn
             JOIN customers c ON cn.customer_id = c.id
             JOIN invoices i ON cn.invoice_id = i.id
             LEFT JOIN projects p ON cn.project_id = p.id
             WHERE cn.id = ?",
            [$id]
        );
    }

    public static function getItems($creditNoteId) {
        require_once __DIR__ . '/../documents/document_line_items.php';
        return document_line_items_fetch_for_document('credit_note_items', 'credit_note_id', (int)$creditNoteId);
    }

    public static function getByInvoiceId($invoiceId) {
        return db()->fetchAll(
            "SELECT * FROM credit_notes WHERE invoice_id = ? ORDER BY created_at DESC",
            [$invoiceId]
        );
    }

    public static function getAll($limit = 100, $offset = 0, $orderSql = null) {
        $order = (is_string($orderSql) && $orderSql !== '') ? $orderSql : 'cn.created_at DESC';
        return db()->fetchAll(
            "SELECT cn.*, c.company_name, c.first_name, c.last_name, i.invoice_number AS ref_invoice_number,
                    p.project_number, p.name AS project_name
             FROM credit_notes cn
             JOIN customers c ON cn.customer_id = c.id
             JOIN invoices i ON cn.invoice_id = i.id
             LEFT JOIN projects p ON cn.project_id = p.id
             ORDER BY {$order}
             LIMIT ? OFFSET ?",
            [$limit, $offset]
        );
    }

    /**
     * Volle Gutschrift: Positionen und Summen entsprechen der Rechnung (Ausgleichsbetrag).
     */
    public static function createFullFromInvoice($invoiceId, $reason, $status = 'sent', $projectId = null) {
        $db = db();

        try {
            $db->beginTransaction();

            $invoice = $db->fetchOne("SELECT * FROM invoices WHERE id = ?", [$invoiceId]);
            if (!$invoice) {
                throw new Exception('Rechnung nicht gefunden.');
            }
            if ($invoice['status'] === 'cancelled') {
                throw new Exception('Stornierte Rechnungen können nicht gutgeschrieben werden.');
            }

            $existing = $db->fetchOne("SELECT id FROM credit_notes WHERE invoice_id = ?", [$invoiceId]);
            if ($existing) {
                throw new Exception('Zu dieser Rechnung existiert bereits eine Gutschrift.');
            }

            $invItems = $db->fetchAll(
                "SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY position ASC, id ASC",
                [$invoiceId]
            );
            if (empty($invItems)) {
                throw new Exception('Rechnung hat keine Positionen.');
            }

            $subtotal = 0;
            foreach ($invItems as $it) {
                $t = document_line_item_sanitize_type($it['item_type'] ?? 'normal');
                if ($t === 'normal') {
                    $subtotal += floatval($it['total_price'] ?? 0);
                }
            }

            $discountPercent = floatval($invoice['discount_percent'] ?? 0);
            $discountAmount = $subtotal * ($discountPercent / 100);
            $taxRate = floatval($invoice['tax_rate'] ?? 20);
            $netAmount = $subtotal - $discountAmount;
            $taxAmount = $netAmount * ($taxRate / 100);
            $totalAmount = $netAmount + $taxAmount;

            $number = self::generateCreditNoteNumber();
            $creditDate = date('Y-m-d');

            $cnData = [
                'credit_note_number' => $number,
                'invoice_id' => $invoiceId,
                'customer_id' => $invoice['customer_id'],
                'project_id' => ($projectId !== null && $projectId !== '') ? (int)$projectId : ($invoice['project_id'] ?? null),
                'user_id' => $_SESSION['user_id'] ?? null,
                'reason' => $reason,
                'status' => in_array($status, ['draft', 'sent', 'refunded'], true) ? $status : 'sent',
                'credit_date' => $creditDate,
                'subtotal' => $subtotal,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'notes' => 'Gutschrift zu Rechnung ' . $invoice['invoice_number'] . ' vom ' .
                    date('d.m.Y', strtotime($invoice['invoice_date'] ?? 'now')) . '.'
            ];

            $cnId = $db->insert('credit_notes', $cnData);

            foreach ($invItems as $it) {
                $db->insert('credit_note_items', [
                    'credit_note_id' => $cnId,
                    'position' => intval($it['position'] ?? 1),
                    'item_type' => document_line_item_sanitize_type($it['item_type'] ?? 'normal'),
                    'outline_position' => document_line_item_outline_nullable($it),
                    'description' => 'Gutschrift: ' . ($it['description'] ?? ''),
                    'quantity' => floatval($it['quantity'] ?? 1),
                    'unit' => $it['unit'] ?? 'Stk',
                    'unit_price' => floatval($it['unit_price'] ?? 0),
                    'total_price' => floatval($it['total_price'] ?? 0)
                ]);
            }

            $db->commit();

            return ['success' => true, 'credit_note_id' => $cnId, 'credit_note_number' => $number];
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
