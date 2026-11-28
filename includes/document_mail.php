<?php
/**
 * Belegversand – Hilfsfunktionen (Modul „E-Mail / Belegversand“)
 */

declare(strict_types=1);

require_once __DIR__ . '/License.php';
require_once __DIR__ . '/../modules/settings/settings.class.php';

function document_mail_module_active(): bool
{
    return License::isModuleAccessible('mail');
}

/**
 * @return array{label:string,type:string,id:int,number:string,email:string,subject:string,body:string,customer_id:?int,status:string,status_label:string,already_sent:bool,send_count:int,warning:?string,is_draft_number:bool}|null
 */
function document_mail_context(string $type, int $id): ?array
{
    $type = strtolower(trim($type));
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }

    $company = Settings::getCompanyData();
    $companyName = trim((string) ($company['company_name'] ?? 'MasterDesk'));

    switch ($type) {
        case 'offer':
            require_once __DIR__ . '/../modules/offers/offer.class.php';
            $doc = Offer::getById($id);
            if (!$doc) {
                return null;
            }
            $number = (string) ($doc['offer_number'] ?? '');
            $label = 'Angebot ' . $number;
            $subject = 'Angebot ' . $number . ' – ' . $companyName;
            $body = "Guten Tag,\n\nanbei erhalten Sie unser Angebot " . $number . ".\n\nBei Fragen stehen wir Ihnen gerne zur Verfügung.\n\nMit freundlichen Grüßen\n" . $companyName;
            break;
        case 'order':
            require_once __DIR__ . '/../modules/orders/order.class.php';
            $doc = Order::getById($id);
            if (!$doc) {
                return null;
            }
            $number = (string) ($doc['order_number'] ?? '');
            $label = 'Auftrag ' . $number;
            $subject = 'Auftragsbestätigung ' . $number . ' – ' . $companyName;
            $body = "Guten Tag,\n\nanbei erhalten Sie unsere Auftragsbestätigung " . $number . ".\n\nMit freundlichen Grüßen\n" . $companyName;
            break;
        case 'invoice':
            require_once __DIR__ . '/../modules/invoices/invoice.class.php';
            $doc = Invoice::getById($id);
            if (!$doc) {
                return null;
            }
            $number = (string) ($doc['invoice_number'] ?? '');
            $label = 'Rechnung ' . $number;
            $subject = 'Rechnung ' . $number . ' – ' . $companyName;
            $body = "Guten Tag,\n\nanbei erhalten Sie unsere Rechnung " . $number . ".\n\nMit freundlichen Grüßen\n" . $companyName;
            break;
        case 'delivery_note':
            require_once __DIR__ . '/../modules/delivery_notes/delivery_note.class.php';
            $doc = DeliveryNote::getById($id);
            if (!$doc) {
                return null;
            }
            $number = (string) ($doc['delivery_note_number'] ?? $doc['number'] ?? '');
            $label = 'Lieferschein ' . $number;
            $subject = 'Lieferschein ' . $number . ' – ' . $companyName;
            $body = "Guten Tag,\n\nanbei erhalten Sie unseren Lieferschein " . $number . ".\n\nMit freundlichen Grüßen\n" . $companyName;
            break;
        case 'reminder':
            require_once __DIR__ . '/../modules/reminders/reminder.class.php';
            $doc = Reminder::getById($id);
            if (!$doc) {
                return null;
            }
            $number = (string) ($doc['reminder_number'] ?? '');
            $label = 'Mahnung ' . $number;
            $subject = 'Mahnung ' . $number . ' – ' . $companyName;
            $body = "Guten Tag,\n\nanbei erhalten Sie unsere Mahnung " . $number
                . " zu Rechnung " . (string) ($doc['invoice_number'] ?? '') . ".\n\n"
                . "Bitte begleichen Sie den offenen Betrag umgehend.\n\nMit freundlichen Grüßen\n" . $companyName;
            break;
        case 'credit_note':
            require_once __DIR__ . '/../modules/invoices/credit_note.class.php';
            $doc = CreditNote::getById($id);
            if (!$doc) {
                return null;
            }
            $number = (string) ($doc['credit_note_number'] ?? '');
            $label = 'Gutschrift ' . $number;
            $subject = 'Gutschrift ' . $number . ' – ' . $companyName;
            $body = "Guten Tag,\n\nanbei erhalten Sie unsere Gutschrift " . $number . ".\n\nMit freundlichen Grüßen\n" . $companyName;
            break;
        default:
            return null;
    }

    $email = document_mail_resolve_customer_email($doc);
    if ($email === '' && $type === 'reminder') {
        $invoiceCustomerId = (int) ($doc['customer_id'] ?? 0);
        if ($invoiceCustomerId > 0) {
            $row = db()->fetchOne('SELECT email FROM customers WHERE id = ?', [$invoiceCustomerId]);
            $email = trim((string) ($row['email'] ?? ''));
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $email = '';
            }
        }
    }

    $tpl = document_mail_apply_admin_template($type, $doc, $number, $label, $companyName, $subject, $body);
    $subject = $tpl['subject'];
    $body = $tpl['body'];

    return [
        'label' => $label,
        'type' => $type,
        'id' => $id,
        'number' => $number,
        'email' => $email,
        'subject' => $subject,
        'body' => $body,
        'customer_id' => !empty($doc['customer_id']) ? (int) $doc['customer_id'] : null,
        'status' => document_mail_doc_status($doc),
        'status_label' => document_mail_status_label($type, document_mail_doc_status($doc)),
        'already_sent' => document_mail_is_already_sent($type, $doc),
        'send_count' => document_mail_send_count($type, $id),
        'is_draft_number' => document_mail_is_draft_number($type, $doc),
        'warning' => document_mail_build_warning($type, $doc, $number, $id),
        'stored_attachment_count' => document_mail_stored_attachment_count($type, $id),
    ];
}

/**
 * Admin-Vorlage laden und Platzhalter auflösen. Fallback = übergebene Defaults.
 *
 * @return array{subject:string,body:string}
 */
function document_mail_apply_admin_template(
    string $type,
    array $doc,
    string $number,
    string $label,
    string $companyName,
    string $defaultSubject,
    string $defaultBody
): array {
    $serviceFile = __DIR__ . '/../modules/mail/mail.service.class.php';
    if (!is_file($serviceFile)) {
        return ['subject' => $defaultSubject, 'body' => $defaultBody];
    }
    require_once $serviceFile;

    $tplSubject = MailService::getDocumentTemplateSubject($type);
    $tplBody = MailService::getDocumentTemplateBody($type);
    if ($tplSubject === '' && $tplBody === '') {
        return ['subject' => $defaultSubject, 'body' => $defaultBody];
    }

    $map = document_mail_placeholder_map($type, $doc, $number, $label, $companyName);
    $subject = $tplSubject !== '' ? strtr($tplSubject, $map) : $defaultSubject;
    if ($tplBody !== '') {
        $mapHtml = [];
        foreach ($map as $k => $v) {
            $mapHtml[$k] = htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        }
        $body = strtr($tplBody, $mapHtml);
    } else {
        $body = $defaultBody;
    }

    return ['subject' => $subject, 'body' => $body];
}

/**
 * @return array<string,string>
 */
function document_mail_placeholder_map(
    string $type,
    array $doc,
    string $number,
    string $label,
    string $companyName
): array {
    $customerName = document_mail_resolve_customer_name($doc);
    $total = document_mail_resolve_total($doc);
    $dateRaw = (string) ($doc['document_date'] ?? $doc['invoice_date'] ?? $doc['offer_date']
        ?? $doc['order_date'] ?? $doc['delivery_date'] ?? $doc['date'] ?? $doc['created_at'] ?? '');
    $dateFmt = $dateRaw !== '' ? date('d.m.Y', strtotime($dateRaw) ?: time()) : date('d.m.Y');

    $typeLabels = class_exists('MailService')
        ? MailService::documentTemplateTypeLabels()
        : [];
    $typeLabel = $typeLabels[$type] ?? $type;

    $userFirst = '';
    $userLast = '';
    $userEmail = '';
    $userFull = '';
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId > 0 && function_exists('db')) {
        $u = db()->fetchOne('SELECT first_name, last_name, email FROM users WHERE id = ?', [$userId]);
        if ($u) {
            $userFirst = trim((string) ($u['first_name'] ?? ''));
            $userLast = trim((string) ($u['last_name'] ?? ''));
            $userEmail = trim((string) ($u['email'] ?? ''));
            $userFull = trim($userFirst . ' ' . $userLast);
        }
    }

    return [
        '{document_number}' => $number,
        '{document_type}' => $typeLabel,
        '{document_type_key}' => $type,
        '{document_label}' => $label,
        '{customer_name}' => $customerName,
        '{company_name}' => $companyName,
        '{date}' => $dateFmt,
        '{total}' => $total,
        '{invoice_number}' => (string) ($doc['invoice_number'] ?? ''),
        '{user_first_name}' => $userFirst,
        '{user_last_name}' => $userLast,
        '{user_full_name}' => $userFull,
        '{user_email}' => $userEmail,
    ];
}

function document_mail_resolve_customer_name(array $doc): string
{
    foreach (['customer_name', 'customer_company', 'company_name'] as $key) {
        $v = trim((string) ($doc[$key] ?? ''));
        if ($v !== '') {
            return $v;
        }
    }
    $first = trim((string) ($doc['customer_first_name'] ?? $doc['first_name'] ?? ''));
    $last = trim((string) ($doc['customer_last_name'] ?? $doc['last_name'] ?? ''));
    $person = trim($first . ' ' . $last);
    if ($person !== '') {
        return $person;
    }
    $customerId = (int) ($doc['customer_id'] ?? 0);
    if ($customerId > 0 && function_exists('db')) {
        $row = db()->fetchOne(
            'SELECT company_name, first_name, last_name FROM customers WHERE id = ?',
            [$customerId]
        );
        if ($row) {
            $company = trim((string) ($row['company_name'] ?? ''));
            if ($company !== '') {
                return $company;
            }
            return trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
        }
    }
    return '';
}

function document_mail_resolve_total(array $doc): string
{
    foreach (['total_gross', 'gross_total', 'total', 'amount', 'grand_total', 'total_amount'] as $key) {
        if (!isset($doc[$key]) || $doc[$key] === '' || $doc[$key] === null) {
            continue;
        }
        $n = (float) $doc[$key];
        return number_format($n, 2, ',', '.') . ' €';
    }
    return '';
}

function document_mail_stored_attachment_count(string $type, int $id): int
{
    if ($type !== 'invoice' || $id <= 0) {
        return 0;
    }
    require_once __DIR__ . '/../modules/invoices/invoice_attachments.class.php';
    if (!InvoiceAttachments::tableExists()) {
        return 0;
    }
    return count(InvoiceAttachments::getByInvoiceId($id));
}

function document_mail_doc_status(array $doc): string
{
    return trim((string) ($doc['status'] ?? ''));
}

function document_mail_status_label(string $type, string $status): string
{
    $maps = [
        'offer' => ['draft' => 'Entwurf', 'sent' => 'Versendet', 'accepted' => 'Angenommen', 'rejected' => 'Abgelehnt', 'expired' => 'Abgelaufen'],
        'order' => ['draft' => 'Entwurf', 'confirmed' => 'Bestätigt', 'in_progress' => 'In Bearbeitung', 'completed' => 'Abgeschlossen', 'cancelled' => 'Storniert'],
        'invoice' => ['draft' => 'Entwurf', 'sent' => 'Versendet', 'paid' => 'Bezahlt', 'partially_paid' => 'Teilweise bezahlt', 'overdue' => 'Überfällig', 'cancelled' => 'Storniert'],
        'delivery_note' => ['draft' => 'Entwurf', 'sent' => 'Versendet', 'in_delivery' => 'In Auslieferung', 'delivered' => 'Geliefert', 'cancelled' => 'Storniert'],
        'reminder' => ['sent' => 'Versendet', 'paid' => 'Bezahlt', 'escalated' => 'Inkasso'],
        'credit_note' => ['draft' => 'Entwurf', 'sent' => 'Versendet', 'refunded' => 'Ausgeglichen'],
    ];
    return $maps[$type][$status] ?? ($status !== '' ? $status : '—');
}

function document_mail_is_already_sent(string $type, array $doc): bool
{
    $status = document_mail_doc_status($doc);
    switch ($type) {
        case 'offer':
            return in_array($status, ['sent', 'accepted', 'rejected', 'expired'], true);
        case 'order':
            return in_array($status, ['confirmed', 'in_progress', 'completed'], true);
        case 'invoice':
            return in_array($status, ['sent', 'paid', 'partially_paid', 'overdue'], true);
        case 'delivery_note':
            return in_array($status, ['sent', 'in_delivery', 'delivered'], true);
        case 'reminder':
        case 'credit_note':
            return in_array($status, ['sent', 'paid', 'refunded', 'escalated'], true);
        default:
            return $status !== '' && $status !== 'draft';
    }
}

function document_mail_send_count(string $type, int $id): int
{
    if ($id <= 0 || !function_exists('db')) {
        return 0;
    }
    if (!db()->tableExists('erp_mail_messages')) {
        return 0;
    }
    $row = db()->fetchOne(
        "SELECT COUNT(*) AS c FROM erp_mail_messages WHERE document_type = ? AND document_id = ? AND folder = 'sent'",
        [$type, $id]
    );
    return (int) ($row['c'] ?? 0);
}

function document_mail_is_draft_number(string $type, array $doc): bool
{
    $number = '';
    if ($type === 'invoice') {
        $number = (string) ($doc['invoice_number'] ?? '');
    } elseif ($type === 'offer') {
        $number = (string) ($doc['offer_number'] ?? '');
    } elseif ($type === 'order') {
        $number = (string) ($doc['order_number'] ?? '');
    } elseif ($type === 'delivery_note') {
        $number = (string) ($doc['delivery_note_number'] ?? $doc['number'] ?? '');
    }
    if ($number === '') {
        return false;
    }
    return strpos($number, 'ENTW-') === 0 || strpos($number, 'ENTWURF-') === 0;
}

function document_mail_build_warning(string $type, array $doc, string $number, int $docId): ?string
{
    $parts = [];
    if (document_mail_is_draft_number($type, $doc)) {
        $parts[] = 'Beim Versand wird eine endgültige Belegnummer vergeben (aktuell: ' . $number . ').';
    }
    if (document_mail_is_already_sent($type, $doc)) {
        $parts[] = 'Der Beleg hat bereits den Status „' . document_mail_status_label($type, document_mail_doc_status($doc)) . '“.';
    }
    $sendCount = document_mail_send_count($type, $docId);
    if ($sendCount > 0) {
        $parts[] = 'Bereits ' . $sendCount . '× per E-Mail aus dem ERP versendet.';
    }
    if ($parts === []) {
        return null;
    }
    return implode(' ', $parts);
}

function document_mail_resolve_customer_email(array $doc): string
{
    foreach (['customer_email', 'email'] as $key) {
        $email = trim((string) ($doc[$key] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $email;
        }
    }
    $customerId = (int) ($doc['customer_id'] ?? 0);
    if ($customerId > 0) {
        $row = db()->fetchOne('SELECT email FROM customers WHERE id = ?', [$customerId]);
        $email = trim((string) ($row['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $email;
        }
    }
    return '';
}

function document_mail_render_send_button(string $type, int $id, bool $compact = false): void
{
    if (!document_mail_module_active()) {
        return;
    }
    $ctx = document_mail_context($type, $id);
    if (!$ctx) {
        return;
    }
    $btnClass = $compact ? 'btn btn-sm btn-secondary' : 'btn btn-primary';
    ?>
    <button type="button"
            class="<?php echo $btnClass; ?> js-document-send"
            data-doc-type="<?php echo htmlspecialchars($ctx['type']); ?>"
            data-doc-id="<?php echo (int) $ctx['id']; ?>"
            data-doc-label="<?php echo htmlspecialchars($ctx['label']); ?>"
            title="Per E-Mail versenden">
        ✉ Versenden
    </button>
    <?php
}

function document_mail_render_assets(): void
{
    if (!document_mail_module_active()) {
        return;
    }
    // MailService optional laden – bei Parse-Error trotzdem Assets ausliefern
    if (!class_exists('MailService', false)) {
        try {
            require_once __DIR__ . '/../modules/mail/mail.service.class.php';
        } catch (Throwable $e) {
            // Parse-Errors sind oft unfangbar; Fallback-Config greift dann
        }
    }
    require_once __DIR__ . '/../modules/mail/includes/mail_tinymce_config.php';
    ?>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(crm_asset_href('modules/mail/assets/document_send.css')); ?>">
    <?php include __DIR__ . '/../templates/partials/document_send_modal.php'; ?>
    <script>
    window.CRM_MAIL_TINYMCE = <?php echo crm_mail_tinymce_json_safe(); ?>;
    </script>
    <script src="<?php echo htmlspecialchars(crm_asset_href('modules/mail/assets/mail_editor.js')); ?>?v=4"></script>
    <script src="<?php echo htmlspecialchars(crm_asset_href('modules/mail/assets/document_send.js')); ?>?v=9"></script>
    <script src="https://cdn.jsdelivr.net/npm/tinymce@7.6.0/tinymce.min.js" crossorigin="anonymous" async></script>
    <?php
}

function crm_asset_href(string $relativeFromCrmRoot): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (preg_match('#/modules/[^/]+/#', $script)) {
        return '../../' . ltrim($relativeFromCrmRoot, '/');
    }
    return ltrim($relativeFromCrmRoot, '/');
}
