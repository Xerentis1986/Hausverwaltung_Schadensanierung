<?php
/**
 * PDF-Export: optional „Als versendet markieren“ vor der Erzeugung
 */
declare(strict_types=1);

function document_pdf_sent_types(): array
{
    return ['offer', 'order', 'invoice'];
}

function document_pdf_is_draft_number(string $type, array $row): bool
{
    $number = '';
    if ($type === 'invoice') {
        $number = (string) ($row['invoice_number'] ?? '');
    } elseif ($type === 'offer') {
        $number = (string) ($row['offer_number'] ?? '');
    } elseif ($type === 'order') {
        $number = (string) ($row['order_number'] ?? '');
    }
    $number = strtoupper(trim($number));
    if ($number === '') {
        return true;
    }
    return str_starts_with($number, 'ENTW-') || str_starts_with($number, 'ENTWURF-');
}

/** @return array<string,mixed>|null */
function document_pdf_load_row(string $type, int $id): ?array
{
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
        default:
            return null;
    }
}

function document_pdf_document_number(string $type, array $row): string
{
    if ($type === 'offer') {
        return (string) ($row['offer_number'] ?? '');
    }
    if ($type === 'order') {
        return (string) ($row['order_number'] ?? '');
    }
    return (string) ($row['invoice_number'] ?? '');
}

function document_pdf_status_label(string $type, string $status): string
{
    $maps = [
        'offer' => ['draft' => 'Entwurf', 'sent' => 'Versendet', 'accepted' => 'Angenommen', 'rejected' => 'Abgelehnt'],
        'order' => ['draft' => 'Entwurf', 'confirmed' => 'Bestätigt', 'in_progress' => 'In Bearbeitung', 'completed' => 'Abgeschlossen'],
        'invoice' => ['draft' => 'Entwurf', 'sent' => 'Versendet', 'paid' => 'Bezahlt', 'partially_paid' => 'Teilweise bezahlt'],
    ];
    return $maps[$type][$status] ?? ($status !== '' ? $status : '—');
}

function document_pdf_type_label(string $type): string
{
    return [
        'offer' => 'Angebot',
        'order' => 'Auftrag',
        'invoice' => 'Rechnung',
    ][$type] ?? ucfirst($type);
}

function document_pdf_should_prompt(string $type, int $id): bool
{
    if (!in_array($type, document_pdf_sent_types(), true) || $id <= 0) {
        return false;
    }
    $row = document_pdf_load_row($type, $id);
    if (!$row) {
        return false;
    }
    $status = (string) ($row['status'] ?? '');
    if (document_pdf_is_draft_number($type, $row)) {
        return true;
    }
    if ($type === 'offer' && $status === 'draft') {
        return true;
    }
    if ($type === 'order' && $status === 'draft') {
        return true;
    }
    if ($type === 'invoice' && $status === 'draft') {
        return true;
    }
    return false;
}

function document_pdf_mark_sent(string $type, int $id): void
{
    if ($id <= 0) {
        return;
    }
    if ($type === 'offer') {
        require_once __DIR__ . '/../modules/offers/offer.class.php';
        Offer::markAsSent($id);
    } elseif ($type === 'invoice') {
        require_once __DIR__ . '/../modules/invoices/invoice.class.php';
        Invoice::markAsSent($id);
    } elseif ($type === 'order') {
        require_once __DIR__ . '/../modules/orders/order.class.php';
        Order::markAsSent($id);
    }
}

function document_pdf_build_query(array $extra = []): string
{
    $params = $_GET;
    unset($params['mark_sent']);
    $params = array_merge($params, $extra);
    $params = array_filter($params, static function ($v) {
        return $v !== null && $v !== '';
    });
    return http_build_query($params);
}

function document_pdf_render_sent_confirm(string $type, int $id): void
{
    $row = document_pdf_load_row($type, $id);
    if (!$row) {
        http_response_code(404);
        echo 'Beleg nicht gefunden.';
        exit;
    }

    $typeLabel = document_pdf_type_label($type);
    $number = document_pdf_document_number($type, $row);
    $status = document_pdf_status_label($type, (string) ($row['status'] ?? ''));
    $isDraftNumber = document_pdf_is_draft_number($type, $row);

    $yesQuery = document_pdf_build_query(['type' => $type, 'id' => (string) $id, 'mark_sent' => '1']);
    $noQuery = document_pdf_build_query(['type' => $type, 'id' => (string) $id, 'mark_sent' => '0']);

    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($typeLabel); ?> als PDF</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        body { background: #f3f4f6; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .pdf-sent-card { max-width: 520px; width: 100%; background: #fff; border-radius: 12px; box-shadow: 0 8px 30px rgba(0,0,0,.08); padding: 28px; }
        .pdf-sent-card h1 { margin: 0 0 8px; font-size: 1.35rem; }
        .pdf-sent-meta { color: #4b5563; margin-bottom: 18px; line-height: 1.5; }
        .pdf-sent-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 20px; }
    </style>
</head>
<body>
    <div class="pdf-sent-card">
        <h1><?php echo htmlspecialchars($typeLabel); ?> als PDF</h1>
        <div class="pdf-sent-meta">
            <div><strong>Nummer:</strong> <?php echo htmlspecialchars($number); ?></div>
            <div><strong>Status:</strong> <?php echo htmlspecialchars($status); ?></div>
        </div>
        <p>Möchten Sie den Beleg als <strong>versendet</strong> markieren<?php
            echo $isDraftNumber ? ' und eine <strong>endgültige Belegnummer</strong> vergeben' : '';
        ?>?</p>
        <p class="hint">Bei <em>Ja</em> wird der Status aktualisiert und das PDF mit der finalen Nummer erstellt. Bei <em>Nein</em> bleibt alles unverändert.</p>
        <div class="pdf-sent-actions">
            <a class="btn btn-primary" href="?<?php echo htmlspecialchars($yesQuery); ?>" target="_self">Ja, versenden &amp; PDF</a>
            <a class="btn btn-secondary" href="?<?php echo htmlspecialchars($noQuery); ?>" target="_self">Nein, nur PDF</a>
        </div>
    </div>
</body>
</html>
    <?php
    exit;
}
