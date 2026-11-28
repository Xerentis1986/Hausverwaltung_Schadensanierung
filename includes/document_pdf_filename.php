<?php
/**
 * Dateinamen für Beleg-PDFs: Belegnummer_Kundenname.pdf
 */
declare(strict_types=1);

require_once __DIR__ . '/person_name.php';

/**
 * @param array<string,mixed> $document
 */
function document_pdf_customer_display_name(array $document): string
{
    $company = trim((string) ($document['company_name'] ?? ''));
    if ($company !== '') {
        return $company;
    }

    $person = person_format_display_name($document);
    if ($person !== '') {
        return $person;
    }

    return trim(trim((string) ($document['first_name'] ?? '')) . ' ' . trim((string) ($document['last_name'] ?? '')));
}

function document_pdf_sanitize_filename_part(string $value, int $maxLen = 80): string
{
    $value = trim($value);
    if ($value === '') {
        return 'Unbekannt';
    }

    $value = preg_replace('/[^\p{L}\p{N}\-_. ]/u', '_', $value) ?? '_';
    $value = preg_replace('/[\s_]+/u', '_', $value) ?? '_';
    $value = trim($value, '._-');
    if ($value === '') {
        return 'Unbekannt';
    }

    if (mb_strlen($value) > $maxLen) {
        $value = mb_substr($value, 0, $maxLen);
        $value = rtrim($value, '._-');
    }

    return $value !== '' ? $value : 'Unbekannt';
}

/**
 * @param array<string,mixed> $document
 */
function document_pdf_build_filename(string $docNumber, array $document): string
{
    $number = document_pdf_sanitize_filename_part($docNumber, 60);
    $customer = document_pdf_sanitize_filename_part(document_pdf_customer_display_name($document), 80);

    return $number . '_' . $customer . '.pdf';
}

/**
 * @param array<string,mixed> $document
 */
function document_pdf_resolve_number(string $type, array $document): string
{
    $map = [
        'offer' => 'offer_number',
        'order' => 'order_number',
        'invoice' => 'invoice_number',
        'delivery_note' => 'delivery_note_number',
        'reminder' => 'reminder_number',
        'credit_note' => 'credit_note_number',
        'issue_slip' => 'issue_slip_number',
        'purchase_order' => 'order_number',
    ];

    $column = $map[$type] ?? '';
    if ($column !== '' && trim((string) ($document[$column] ?? '')) !== '') {
        return (string) $document[$column];
    }

    return (string) ($document['id'] ?? '');
}

/** @return array<string,mixed>|null */
function document_pdf_load_document_row(string $type, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }

    switch ($type) {
        case 'offer':
            require_once __DIR__ . '/../modules/offers/offer.class.php';
            return Offer::getById($id) ?: null;
        case 'order':
            require_once __DIR__ . '/../modules/orders/order.class.php';
            return Order::getById($id) ?: null;
        case 'invoice':
            require_once __DIR__ . '/../modules/invoices/invoice.class.php';
            return Invoice::getById($id) ?: null;
        case 'delivery_note':
            require_once __DIR__ . '/../modules/delivery_notes/delivery_note.class.php';
            return DeliveryNote::getById($id) ?: null;
        case 'reminder':
            require_once __DIR__ . '/../modules/reminders/reminder.class.php';
            return Reminder::getById($id) ?: null;
        case 'credit_note':
            require_once __DIR__ . '/../modules/invoices/credit_note.class.php';
            return CreditNote::getById($id) ?: null;
        case 'issue_slip':
            return db()->fetchOne(
                'SELECT i.*, c.company_name, c.title_prefix, c.title_suffix, c.first_name, c.last_name
                 FROM issue_slips i
                 LEFT JOIN customers c ON c.id = i.customer_id
                 WHERE i.id = ?',
                [$id]
            ) ?: null;
        case 'purchase_order':
            require_once __DIR__ . '/../modules/purchase_orders/purchase_order.class.php';
            $row = PurchaseOrder::getById($id);
            if (!$row) {
                return null;
            }
            $row['company_name'] = $row['supplier_name'] ?? '';
            $row['first_name'] = '';
            $row['last_name'] = '';
            return $row;
        default:
            return null;
    }
}

function document_pdf_filename_for(string $type, int $id, ?array $document = null, ?string $docNumber = null): string
{
    if ($document === null) {
        $document = document_pdf_load_document_row($type, $id);
    }

    if (!is_array($document)) {
        $fallback = document_pdf_sanitize_filename_part($docNumber ?? ($type . '-' . $id), 60);

        return $fallback . '.pdf';
    }

    if ($docNumber === null || trim($docNumber) === '') {
        $docNumber = document_pdf_resolve_number($type, $document);
    }

    return document_pdf_build_filename($docNumber, $document);
}
