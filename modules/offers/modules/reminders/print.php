<?php
/**
 * Mahnung Druckansicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/reminder.class.php';
require_once __DIR__ . '/../documents/print_layout_helper.php';
require_once __DIR__ . '/../documents/print_master_layout.php';

Auth::requireLogin();

$reminderId = $_GET['id'] ?? null;

if (!$reminderId) {
    die('Keine Mahnungs-ID angegeben');
}

$reminder = Reminder::getById($reminderId);
if (!$reminder) {
    die('Mahnung nicht gefunden');
}

$levelNames = [1 => 'Erste Mahnung', 2 => 'Zweite Mahnung', 3 => 'Dritte Mahnung', 4 => 'Inkasso'];

$companyName = 'Ihr Unternehmen GmbH';
$companyAddress = "Musterstraße 123\n12345 Musterstadt";
$layoutTemplate = getActivePrintLayoutTemplate('reminder');
$layoutContext = [
    'doc_number' => (string)($reminder['reminder_number'] ?? ''),
    'doc_title' => strtoupper((string)($levelNames[$reminder['reminder_level']] ?? 'Mahnung')),
    'customer_block' => trim(
        (!empty($reminder['company_name']) ? $reminder['company_name'] . "\n" : '')
        . trim(($reminder['first_name'] ?? '') . ' ' . ($reminder['last_name'] ?? '')) . "\n"
        . ($reminder['street'] ?? '') . "\n"
        . trim(($reminder['zip_code'] ?? '') . ' ' . ($reminder['city'] ?? ''))
    ),
    'total' => number_format((float)($reminder['total_amount'] ?? 0), 2, ',', '.') . ' €',
    'subtotal_raw' => (float)(($reminder['total_amount'] ?? 0) - ($reminder['reminder_fee'] ?? 0) - ($reminder['interest_amount'] ?? 0)),
    'tax_raw' => 0.0,
    'discount_raw' => 0.0,
    'total_raw' => (float)($reminder['total_amount'] ?? 0),
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title><?php echo $levelNames[$reminder['reminder_level']] ?? 'Mahnung'; ?></title>
    <style>
        <?php echo printMasterLayoutStyles(); ?>
        body { font-size: 10pt; line-height: 1.5; color: #333; }
        .content { margin-bottom: 30px; }
        .layout-print-canvas { position: relative; min-height: 1100px; }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 20px;">
        <button onclick="window.open('../documents/pdf.php?type=reminder&id=<?php echo $reminderId; ?>','_blank')" style="padding: 10px 20px; cursor: pointer;">Vorschau</button>
        <button onclick="window.close()" style="padding: 10px 20px; cursor: pointer;">Schließen</button>
    </div>
    
    <div class="pdf24_02">
    <div class="print-page-inner">
    <div class="layout-print-canvas ref-doc-shell">
    <div class="print-header">
        <div></div>
        <div class="print-company-info">
            <h2><?php echo htmlspecialchars($companyName); ?></h2>
            <p><?php echo nl2br(htmlspecialchars($companyAddress)); ?></p>
        </div>
    </div>
    
    <div class="print-customer-block" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'customer_block'), ENT_QUOTES, 'UTF-8'); ?>">
        <p>
            <?php if ($reminder['company_name']): ?>
                <span class="print-customer-company"><?php echo htmlspecialchars($reminder['company_name']); ?></span><br>
            <?php endif; ?>
            <?php echo htmlspecialchars($reminder['first_name'] . ' ' . $reminder['last_name']); ?><br>
            <?php echo htmlspecialchars($reminder['street']); ?><br>
            <?php echo htmlspecialchars($reminder['zip_code'] . ' ' . $reminder['city']); ?>
        </p>
    </div>
    
    <div class="print-doc-info ref-right-meta" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'doc_number'), ENT_QUOTES, 'UTF-8'); ?>">
        <h1 class="print-doc-title"><?php echo strtoupper($levelNames[$reminder['reminder_level']] ?? 'Mahnung'); ?></h1>
        <div class="print-meta-grid" style="margin-left:0;max-width:100%;">
            <div class="print-meta-row">
                <div class="print-meta-label">Mahnungsnummer:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($reminder['reminder_number']); ?></div>
            </div>
            <div class="print-meta-row">
                <div class="print-meta-label">Datum:</div>
                <div class="print-meta-value"><?php echo date('d.m.Y', strtotime($reminder['reminder_date'])); ?></div>
            </div>
            <div class="print-meta-row">
                <div class="print-meta-label">Rechnung:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($reminder['invoice_number']); ?></div>
            </div>
        </div>
    </div>
    
    <div class="content">
        <p>Sehr geehrte Damen und Herren,</p>
        <br>
        <p>wir mussten feststellen, dass die nachfolgend genannte Rechnung trotz Fälligkeit noch nicht ausgeglichen wurde.</p>
        <br>
        <p><strong>Rechnungsnummer:</strong> <?php echo htmlspecialchars($reminder['invoice_number']); ?></p>
        <p><strong>Ursprünglicher Rechnungsbetrag:</strong> <?php echo number_format($reminder['total_amount'] - $reminder['reminder_fee'] - $reminder['interest_amount'], 2, ',', '.'); ?> €</p>
        <br>
        <p>Wir bitten Sie, den offenen Betrag zuzüglich der nachfolgend aufgeführten Mahngebühren innerhalb von 14 Tagen zu überweisen.</p>
    </div>
    
    <div class="print-totals" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'totals'), ENT_QUOTES, 'UTF-8'); ?>">
        <table>
            <tr><td>Offener Betrag:</td><td class="print-number"><?php echo number_format($reminder['total_amount'] - $reminder['reminder_fee'] - $reminder['interest_amount'], 2, ',', '.'); ?> €</td></tr>
            <tr><td>Mahngebühr:</td><td class="print-number"><?php echo number_format($reminder['reminder_fee'], 2, ',', '.'); ?> €</td></tr>
            <tr><td>Verzugszinsen:</td><td class="print-number"><?php echo number_format($reminder['interest_amount'], 2, ',', '.'); ?> €</td></tr>
            <tr><td><strong>Zahlungsbetrag:</strong></td><td class="print-number"><strong><?php echo number_format($reminder['total_amount'], 2, ',', '.'); ?> €</strong></td></tr>
        </table>
    </div>
    
    <div class="content">
        <p>Bei Zahlungseingang bis zum <?php echo date('d.m.Y', strtotime($reminder['due_date'])); ?> beträgt der Zahlungsbetrag <?php echo number_format($reminder['total_amount'], 2, ',', '.'); ?> €.</p>
        <br>
        <p>Mit freundlichen Grüßen</p>
        <p><?php echo htmlspecialchars($companyName); ?></p>
    </div>
    
    <div class="print-footer-meta" style="text-align:center;">
        <p><?php echo htmlspecialchars($companyName); ?> | <?php echo str_replace("\n", " | ", htmlspecialchars($companyAddress)); ?></p>
    </div>
    <?php echo renderPrintLayoutFreeElements($layoutTemplate, $layoutContext); ?>
    </div>
    </div>
    </div>
</body>
</html>

