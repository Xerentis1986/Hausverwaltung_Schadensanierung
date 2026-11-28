<?php
/**
 * Rechnung Druckansicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/invoice.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../documents/print_layout_helper.php';
require_once __DIR__ . '/../documents/print_master_layout.php';

initDatabase();
Auth::requireLogin();

$invoiceId = $_GET['id'] ?? null;

if (!$invoiceId) {
    die('Keine Rechnungs-ID angegeben');
}

$invoice = Invoice::getById($invoiceId);
$items = Invoice::getItems($invoiceId);

if (!$invoice) {
    die('Rechnung nicht gefunden');
}

// Firmendaten aus Einstellungen laden
$company = Settings::getCompanyData();
$paymentTerms = Settings::getPaymentTermsDisplayTextForDocument($invoice['payment_term_id'] ?? null);
function sanitizeRichTextLocal($html) {
    return strip_tags((string)$html, '<p><br><strong><b><em><i><u><ul><ol><li><h1><h2><h3><h4><h5><h6><span><div>');
}

// Status-Label
$statusLabels = [
    'draft' => 'Entwurf',
    'sent' => 'Versendet',
    'paid' => 'Bezahlt',
    'partially_paid' => 'Teilweise bezahlt',
    'overdue' => 'Überfällig',
    'cancelled' => 'Storniert'
];

// 0% MwSt. Hinweis
$zeroTaxNotice = Settings::getZeroTaxNotice();

// Teilrechnungen laden bei Schlussrechnung
$partialInvoices = [];
$totalPaid = 0;
if ($invoice['invoice_type'] === 'final' && !empty($invoice['order_id'])) {
    $partialInvoices = Invoice::getPartialInvoicesByOrder($invoice['order_id'], $invoice['id']);
    foreach ($partialInvoices as $pi) {
        $totalPaid += $pi['total_amount'];
    }
}

$skontoAccountingNote = '';
if (($invoice['status'] ?? '') === 'paid' && floatval($invoice['skonto_amount'] ?? 0) > 0) {
    $skontoAccountingNote = 'Buchhaltungsvermerk: Zahlung mit Skontoabzug. '
        . 'Skonto ' . number_format(floatval($invoice['skonto_percent'] ?? 0), 2, ',', '.') . '% ('
        . number_format(floatval($invoice['skonto_amount'] ?? 0), 2, ',', '.') . ' €), '
        . 'tatsächlicher Zahlungseingang '
        . number_format(floatval($invoice['skonto_paid_amount'] ?? 0), 2, ',', '.') . ' €'
        . (!empty($invoice['skonto_payment_date']) ? ' am ' . date('d.m.Y', strtotime($invoice['skonto_payment_date'])) : '')
        . '.';
}

// Rechnungstyp
$docTitle = 'Rechnung';
$docSubline = '';
if ($invoice['invoice_type'] === 'partial') {
    $docTitle = 'Teilrechnung';
} elseif ($invoice['invoice_type'] === 'down_payment') {
    $docTitle = 'Anzahlungsrechnung';
    $orderNumberForSubline = '';
    if (!empty($invoice['order_number'])) {
        $orderNumberForSubline = (string)$invoice['order_number'];
    } elseif (!empty($invoice['order_id'])) {
        $or = db()->fetchOne('SELECT order_number FROM orders WHERE id = ?', [(int)$invoice['order_id']]);
        $orderNumberForSubline = (string)($or['order_number'] ?? '');
    }
    if ($orderNumberForSubline !== '') {
        $docSubline = 'zu Auftrag ' . $orderNumberForSubline;
    }
} elseif ($invoice['invoice_type'] === 'final') {
    $docTitle = 'Schlussrechnung';
}
$layoutTemplate = getActivePrintLayoutTemplate('invoice');
$layoutContext = [
    'doc_number' => (string)($invoice['invoice_number'] ?? ''),
    'doc_title' => strtoupper((string)$docTitle),
    'doc_subline' => (string)$docSubline,
    'customer_block' => trim(
        (!empty($invoice['company_name']) ? $invoice['company_name'] . "\n" : '')
        . trim(($invoice['first_name'] ?? '') . ' ' . ($invoice['last_name'] ?? '')) . "\n"
        . ($invoice['street'] ?? '') . "\n"
        . trim(($invoice['zip_code'] ?? '') . ' ' . ($invoice['city'] ?? ''))
    ),
    'total' => number_format((float)($invoice['total_amount'] ?? 0), 2, ',', '.') . ' €',
    'subtotal_raw' => (float)($invoice['subtotal'] ?? 0),
    'tax_raw' => (float)($invoice['tax_amount'] ?? 0),
    'discount_raw' => (float)($invoice['discount_amount'] ?? 0),
    'total_raw' => (float)($invoice['total_amount'] ?? 0),
    'company_iban' => (string)($company['iban'] ?? ''),
    'company_logo' => (string)($company['logo'] ?? ''),
];
?>
<!DOCTYPE html>
<html class="scroll-smooth" lang="de">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title><?php echo $docTitle; ?> <?php echo htmlspecialchars($invoice['invoice_number']); ?></title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&amp;display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    "colors": {
                        "tertiary": "#00675f",
                        "on-tertiary-container": "#005e56",
                        "secondary-container": "#ffc4b1",
                        "surface-container": "#e6e8ea",
                        "error": "#b41340",
                        "inverse-primary": "#6a89ff",
                        "tertiary-fixed": "#5bfdec",
                        "on-tertiary-fixed-variant": "#006961",
                        "on-error-container": "#510017",
                        "on-secondary-fixed": "#621c00",
                        "secondary-fixed-dim": "#ffb196",
                        "on-error": "#ffefef",
                        "surface-dim": "#d1d5d7",
                        "inverse-on-surface": "#9b9d9e",
                        "on-primary-container": "#001a63",
                        "tertiary-fixed-dim": "#48eede",
                        "on-surface": "#2c2f30",
                        "outline": "#757778",
                        "on-secondary-container": "#832800",
                        "surface-tint": "#0049e6",
                        "surface-variant": "#dadddf",
                        "on-tertiary-fixed": "#004a43",
                        "tertiary-container": "#5bfdec",
                        "primary-dim": "#0040cb",
                        "primary-container": "#829bff",
                        "on-primary": "#f2f1ff",
                        "on-surface-variant": "#595c5d",
                        "outline-variant": "#abadae",
                        "on-background": "#2c2f30",
                        "on-primary-fixed": "#000000",
                        "on-secondary": "#ffefeb",
                        "secondary-dim": "#902e02",
                        "surface-container-high": "#e0e3e4",
                        "on-primary-fixed-variant": "#002278",
                        "tertiary-dim": "#005a52",
                        "surface-container-highest": "#dadddf",
                        "on-tertiary": "#bffff5",
                        "surface-bright": "#f5f6f7",
                        "on-secondary-fixed-variant": "#922f03",
                        "error-dim": "#a70138",
                        "surface-container-lowest": "#ffffff",
                        "primary-fixed": "#829bff",
                        "primary-fixed-dim": "#6e8cff",
                        "surface": "#f5f6f7",
                        "inverse-surface": "#0c0f10",
                        "secondary-fixed": "#ffc4b1",
                        "surface-container-low": "#eff1f2",
                        "primary": "#0049e6",
                        "error-container": "#f74b6d",
                        "secondary": "#a03a0f",
                        "background": "#f5f6f7"
                    },
                    "borderRadius": {
                        "DEFAULT": "0.25rem",
                        "lg": "0.5rem",
                        "xl": "0.75rem",
                        "full": "9999px"
                    },
                    "fontFamily": {
                        "headline": ["Plus Jakarta Sans"],
                        "body": ["Plus Jakarta Sans"],
                        "label": ["Plus Jakarta Sans"]
                    }
                },
            },
        }
    </script>
    <style>
        <?php echo printMasterLayoutStyles(); ?>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: #fff; }
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }
        @media print {
            body { background: white; }
            .invoice-container { box-shadow: none; border: none; margin: 0; width: 100%; max-width: none; padding: 0;}
            main { padding: 0; }
        }
    </style>
</head>
<body class="bg-surface-container-low text-on-surface antialiased min-h-screen">
<div class="pdf24_02">
<div class="print-page-inner">

<!-- Top Navigation (Shell Implementation) -->
<nav class="fixed top-0 w-full z-50 bg-white/80 dark:bg-slate-900/80 backdrop-blur-xl flex items-center justify-between px-8 py-3 w-full max-w-full shadow-[0_10px_40px_-10px_rgba(12,15,16,0.08)] no-print">
    <div class="flex items-center gap-8">
        <span class="text-xl font-bold tracking-tight text-slate-900 dark:text-white"><?php echo htmlspecialchars($company['name']); ?></span>
        <div class="hidden md:flex gap-6">
            <!-- Navigation links hidden for print dialog context realistically -->
        </div>
    </div>
    <div class="flex items-center gap-4">
        <button class="bg-gradient-to-br from-primary to-primary-container text-white px-5 py-2 rounded-xl font-semibold shadow-lg hover:translate-y-[-1px] active:scale-95 transition-all" onclick="window.open('../documents/pdf.php?type=invoice&id=<?php echo $invoiceId; ?>','_blank')">
            Export PDF / Vorschau
        </button>
        <button class="bg-surface-variant text-on-surface px-5 py-2 rounded-xl font-semibold hover:bg-surface-container-highest transition-all" onclick="window.close()">
            Schließen
        </button>
    </div>
</nav>

<!-- Side Navigation (Shell Implementation) -->
<aside class="hidden lg:flex h-screen w-64 fixed left-0 top-0 bg-slate-50 dark:bg-slate-950 flex flex-col p-4 gap-2 pt-20 no-print">
    <div class="px-4 py-2 mb-4">
        <h2 class="font-black text-blue-600 uppercase tracking-wider text-xs">Document Hub</h2>
        <p class="text-[10px] text-slate-400 uppercase tracking-widest">Enterprise Management</p>
    </div>
    <nav class="space-y-1">
        <a class="flex items-center gap-3 px-4 py-3 bg-white dark:bg-slate-800 text-blue-600 dark:text-blue-400 shadow-sm rounded-lg font-bold cursor-pointer">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' 1;">receipt</span> Invoices
        </a>
    </nav>
</aside>

<!-- Main Content Canvas -->
<main class="lg:ml-64 pt-24 pb-12 px-4 md:px-8 lg:px-12 flex justify-center">
    <!-- Invoice Document (The Focus) -->
    <div class="invoice-container ref-doc-shell w-full max-w-4xl bg-surface-container-lowest rounded-[2rem] shadow-[0_20px_50px_-20px_rgba(0,0,0,0.1)] p-12 md:p-16 relative overflow-hidden">
        <!-- Branding Accent -->
        <div class="absolute top-0 right-0 w-64 h-64 bg-primary/5 rounded-full -translate-y-1/2 translate-x-1/2 z-0"></div>
        
        <!-- Content Wrapper -->
        <div class="relative z-10 w-full pr-2">
            <!-- Header Section -->
            <div class="print-header relative flex flex-col md:flex-row justify-between gap-8 mb-16">
                <!-- Logo Block (Weiter nach oben platziert via -mt-6) -->
                <div class="-mt-4 md:-mt-8">
                    <div class="flex items-center gap-3 mb-6">
                        <?php if (!empty($company['logo']) && file_exists(__DIR__ . '/../../' . $company['logo'])): ?>
                            <img src="<?php echo '../../' . htmlspecialchars($company['logo']); ?>" style="max-height: 120px;" alt="Logo">
                        <?php else: ?>
                            <div class="w-24 h-24 bg-primary rounded-xl flex items-center justify-center">
                                <span class="material-symbols-outlined text-white text-[3rem]" style="font-variation-settings: 'FILL' 1;">solar_power</span>
                            </div>
                            <span class="text-4xl font-extrabold tracking-tighter text-on-surface"><?php echo htmlspecialchars($company['name']); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="space-y-1 text-on-surface-variant body-md">
                        <p class="font-bold text-on-surface"><?php echo htmlspecialchars($company['name']); ?></p>
                        <p><?php echo htmlspecialchars($company['street']); ?></p>
                        <p><?php echo htmlspecialchars($company['zip'] . ' ' . $company['city']); ?></p>
                        <?php if ($company['vat_id']): ?><p>UST-ID: <?php echo htmlspecialchars($company['vat_id']); ?></p><?php endif; ?>
                    </div>
                </div>
                <!-- Document Info -->
                <div class="text-left md:text-right flex flex-col justify-end print-doc-info ref-right-meta">
                    <h1 class="print-doc-title text-5xl font-black tracking-tighter mb-4" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'doc_number'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo strtoupper($docTitle); ?></h1>
                    <?php if ($docSubline !== ''): ?>
                        <div class="print-doc-subline text-on-surface-variant font-semibold mb-3"><?php echo htmlspecialchars($docSubline); ?></div>
                    <?php endif; ?>
                    <div class="grid grid-cols-2 gap-x-8 gap-y-2 text-sm md:text-base">
                        <span class="text-on-surface-variant uppercase tracking-widest text-[10px] font-bold">Rechnungsnummer</span>
                        <span class="font-bold text-on-surface"><?php echo htmlspecialchars($invoice['invoice_number']); ?></span>
                        <span class="text-on-surface-variant uppercase tracking-widest text-[10px] font-bold">Datum</span>
                        <span class="font-semibold"><?php echo date('d.m.Y', strtotime($invoice['invoice_date'])); ?></span>
                        <span class="text-on-surface-variant uppercase tracking-widest text-[10px] font-bold">Fälligkeitsdatum</span>
                        <span class="font-semibold text-secondary"><?php echo date('d.m.Y', strtotime($invoice['due_date'])); ?></span>
                    </div>
                </div>
            </div>
        
        <!-- Address Section -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-12 mb-16">
            <div class="print-customer-block p-8 bg-surface-container-low rounded-2xl" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'customer_block'), ENT_QUOTES, 'UTF-8'); ?>">
                <p class="text-[10px] font-black text-primary uppercase tracking-[0.2em] mb-4">Empfänger</p>
                <div class="space-y-1 text-on-surface">
                    <?php if ($invoice['company_name']): ?>
                        <p class="print-customer-company font-bold text-lg"><?php echo htmlspecialchars($invoice['company_name']); ?></p>
                    <?php endif; ?>
                    <p><?php echo htmlspecialchars(trim($invoice['first_name'] . ' ' . $invoice['last_name'])); ?></p>
                    <p><?php echo htmlspecialchars($invoice['street']); ?></p>
                    <p><?php echo htmlspecialchars($invoice['zip_code'] . ' ' . $invoice['city']); ?></p>
                    <p class="pt-2 text-on-surface-variant text-sm italic">Kundennummer: <?php echo htmlspecialchars($invoice['customer_id'] ?? ''); ?></p>
                </div>
            </div>
            <div class="flex flex-col justify-center">
                <?php if (!empty($invoice['service_period_from']) || !empty($invoice['service_period_to'])): ?>
                <div class="flex items-start gap-4 mb-4">
                    <span class="material-symbols-outlined text-primary mt-1">info</span>
                    <div>
                        <p class="font-bold text-on-surface">Leistungszeitraum</p>
                        <p class="text-sm text-on-surface-variant">
                            <?php 
                            if (!empty($invoice['service_period_from']) && !empty($invoice['service_period_to'])) {
                                echo date('d.m.Y', strtotime($invoice['service_period_from'])) . ' - ' . date('d.m.Y', strtotime($invoice['service_period_to']));
                            } elseif (!empty($invoice['service_period_from'])) {
                                echo 'ab ' . date('d.m.Y', strtotime($invoice['service_period_from']));
                            } elseif (!empty($invoice['service_period_to'])) {
                                echo 'bis ' . date('d.m.Y', strtotime($invoice['service_period_to']));
                            }
                            ?>
                        </p>
                    </div>
                </div>
                <?php endif; ?>
                <div class="flex items-start gap-4">
                    <span class="material-symbols-outlined text-primary mt-1">contact_support</span>
                    <div>
                        <p class="font-bold text-on-surface">Fragen zur Rechnung?</p>
                        <p class="text-sm text-on-surface-variant">
                            <?php if ($company['email']) echo htmlspecialchars($company['email']); ?> 
                            <?php if ($company['phone']) echo ' | ' . htmlspecialchars($company['phone']); ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <?php if (!empty($invoice['description'])): ?>
        <div class="mb-8 p-6 bg-surface-container-low rounded-xl text-on-surface text-sm">
            <strong>Leistungsbeschreibung:</strong><br>
            <?php echo sanitizeRichTextLocal($invoice['description']); ?>
        </div>
        <?php endif; ?>

        <?php if ($invoice['notes'] || $invoice['tax_rate'] == 0 || $skontoAccountingNote !== ''): ?>
        <div class="mb-12 p-6 bg-surface-container-high rounded-xl text-on-surface-variant text-sm">
            <?php if ($invoice['notes']): ?>
                <strong>Bemerkungen:</strong><br>
                <?php echo nl2br(htmlspecialchars($invoice['notes'])); ?>
                <div class="my-3"></div>
            <?php endif; ?>

            <?php if ($skontoAccountingNote !== ''): ?>
                <strong>Buchhaltung:</strong><br>
                <?php echo htmlspecialchars($skontoAccountingNote); ?>
                <div class="my-3"></div>
            <?php endif; ?>

                <?php if (($invoice['status'] ?? '') === 'paid' && floatval($invoice['skonto_amount'] ?? 0) > 0): ?>
                    <strong>Skontoabzug:</strong><br>
                    <?php echo 'Skonto ' . number_format(floatval($invoice['skonto_percent'] ?? 0), 2, ',', '.') . '% (' . number_format(floatval($invoice['skonto_amount'] ?? 0), 2, ',', '.') . ' €), Überweisungssumme ' . number_format(floatval($invoice['skonto_paid_amount'] ?? 0), 2, ',', '.') . ' €.'; ?>
                    <div class="my-3"></div>
                <?php endif; ?>
            
            <?php if ($invoice['tax_rate'] == 0): ?>
                <div style="font-style: italic;">
                    <?php echo htmlspecialchars($zeroTaxNotice); ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
        <!-- Items Table -->
        <div class="mb-12 overflow-hidden rounded-2xl" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'items_table'), ENT_QUOTES, 'UTF-8'); ?>">
            <table class="w-full text-left border-collapse">
                <thead class="bg-surface-container-high">
                    <tr>
                        <th class="py-4 px-6 text-[10px] font-black text-on-surface-variant uppercase tracking-widest" style="width: 50px;">#</th>
                        <th class="py-4 px-6 text-[10px] font-black text-on-surface-variant uppercase tracking-widest">Beschreibung</th>
                        <th class="py-4 px-6 text-[10px] font-black text-on-surface-variant uppercase tracking-widest text-center">Menge</th>
                        <th class="py-4 px-6 text-[10px] font-black text-on-surface-variant uppercase tracking-widest text-right">Einzelpreis</th>
                        <th class="py-4 px-6 text-[10px] font-black text-on-surface-variant uppercase tracking-widest text-right">Gesamt</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-surface-variant/30">
                    <?php foreach ($items as $item): ?>
                    <?php
                        $posLabel = (int)($item['position'] ?? 0);
                        if (($invoice['invoice_type'] ?? '') === 'down_payment' && $posLabel <= 0) {
                            $posLabel = 1;
                        }
                    ?>
                    <tr class="hover:bg-surface-container-low transition-colors group">
                        <td class="py-6 px-6 font-medium"><?php echo $posLabel; ?></td>
                        <td class="py-6 px-6">
                            <?php if (($item['item_type'] ?? 'normal') === 'title'): ?>
                                <p class="font-bold text-on-surface text-lg"><?php echo nl2br(htmlspecialchars($item['description'])); ?></p>
                            <?php else: ?>
                                <p class="font-bold text-on-surface"><?php echo nl2br(htmlspecialchars($item['description'])); ?></p>
                            <?php endif; ?>
                            <?php if (isset($item['sku']) && $item['sku']): ?>
                                <p class="text-sm text-on-surface-variant">Art.-Nr.: <?php echo htmlspecialchars($item['sku']); ?></p>
                            <?php endif; ?>
                        </td>
                        <?php if (in_array(($item['item_type'] ?? 'normal'), ['title', 'info'], true)): ?>
                            <td class="py-6 px-6 text-center font-medium">-</td>
                            <td class="py-6 px-6 text-right font-medium">-</td>
                            <td class="py-6 px-6 text-right font-bold text-primary">-</td>
                        <?php else: ?>
                            <td class="py-6 px-6 text-center font-medium"><?php echo number_format($item['quantity'], 2, ',', '.'); ?></td>
                            <td class="py-6 px-6 text-right font-medium"><?php echo number_format($item['unit_price'], 2, ',', '.'); ?> €</td>
                            <td class="py-6 px-6 text-right font-bold text-primary"><?php echo number_format($item['total_price'], 2, ',', '.'); ?> €</td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($invoice['invoice_type'] === 'final' && !empty($partialInvoices)): ?>
        <div class="mb-12">
            <h3 class="font-bold mb-4">Abschlagszahlungen</h3>
            <div class="overflow-hidden rounded-xl border border-surface-variant/30">
                <table class="w-full text-left border-collapse text-sm">
                    <thead class="bg-surface-container-high">
                        <tr>
                            <th class="py-3 px-4 font-semibold">Datum</th>
                            <th class="py-3 px-4 font-semibold">Rechnung</th>
                            <th class="py-3 px-4 font-semibold text-right">Betrag</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-variant/30">
                        <?php foreach ($partialInvoices as $pi): ?>
                            <tr>
                                <td class="py-3 px-4"><?php echo date('d.m.Y', strtotime($pi['invoice_date'])); ?></td>
                                <td class="py-3 px-4"><?php echo htmlspecialchars($pi['invoice_number']); ?></td>
                                <td class="py-3 px-4 text-right font-medium"><?php echo number_format($pi['total_amount'], 2, ',', '.'); ?> €</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Calculation Section -->
        <div class="flex flex-col md:flex-row justify-between gap-12">
            <!-- Payment Info -->
            <div class="flex-1 space-y-6">
                <div class="bg-surface-container-low p-6 rounded-2xl">
                    <div class="flex items-center gap-3 mb-4">
                        <span class="material-symbols-outlined text-primary">payments</span>
                        <p class="font-bold text-on-surface">Zahlungsinformationen</p>
                    </div>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <?php if ($company['bank']): ?>
                        <span class="text-on-surface-variant">Bank:</span>
                        <span class="font-semibold"><?php echo htmlspecialchars($company['bank']); ?></span>
                        <?php endif; ?>
                        
                        <?php if ($company['iban']): ?>
                        <span class="text-on-surface-variant">IBAN:</span>
                        <span class="font-semibold tracking-tight"><?php echo htmlspecialchars($company['iban']); ?></span>
                        <?php endif; ?>
                        
                        <?php if ($company['bic']): ?>
                        <span class="text-on-surface-variant">BIC:</span>
                        <span class="font-semibold"><?php echo htmlspecialchars($company['bic']); ?></span>
                        <?php endif; ?>
                        
                        <span class="text-on-surface-variant">Verwendungszweck:</span>
                        <span class="font-bold text-primary"><?php echo htmlspecialchars($invoice['invoice_number']); ?></span>
                    </div>
                </div>
                <div class="flex items-center gap-3 px-2">
                    <span class="material-symbols-outlined text-secondary-dim">schedule</span>
                    <p class="text-xs text-on-surface-variant leading-relaxed"><?php echo nl2br(htmlspecialchars($paymentTerms)); ?></p>
                </div>
            </div>
            
            <!-- Totals -->
            <div class="print-totals w-full md:w-80 space-y-3" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'totals'), ENT_QUOTES, 'UTF-8'); ?>">
                <div class="flex justify-between items-center text-on-surface-variant">
                    <span class="text-sm">Zwischensumme (Netto)</span>
                    <span class="font-semibold"><?php echo number_format($invoice['subtotal'], 2, ',', '.'); ?> €</span>
                </div>
                
                <?php if ($invoice['discount_amount'] > 0): ?>
                <div class="flex justify-between items-center text-on-surface-variant">
                    <span class="text-sm">Rabatt</span>
                    <span class="font-semibold">-<?php echo number_format($invoice['discount_amount'], 2, ',', '.'); ?> €</span>
                </div>
                <?php endif; ?>
                
                <div class="flex justify-between items-center text-on-surface-variant">
                    <span class="text-sm">USt. <?php echo $invoice['tax_rate']; ?>% (MwSt)</span>
                    <span class="font-semibold"><?php echo number_format($invoice['tax_amount'], 2, ',', '.'); ?> €</span>
                </div>
                <div class="h-px bg-surface-variant my-2"></div>
                
                <?php if ($invoice['invoice_type'] === 'final' && !empty($partialInvoices)): ?>
                    <div class="flex justify-between items-center">
                        <span class="text-sm">Gesamtrechnungsbetrag</span>
                        <span class="font-semibold"><?php echo number_format($invoice['total_amount'] + $totalPaid, 2, ',', '.'); ?> €</span>
                    </div>
                    <div class="flex justify-between items-center text-on-surface-variant mb-2">
                        <span class="text-sm">davon bereits bezahlt</span>
                        <span class="font-semibold">- <?php echo number_format($totalPaid, 2, ',', '.'); ?> €</span>
                    </div>
                    <div class="flex justify-between items-center p-4 bg-primary text-white rounded-xl shadow-lg">
                        <span class="font-bold text-lg">Restzahlung</span>
                        <span class="font-black text-2xl tracking-tight"><?php echo number_format($invoice['total_amount'], 2, ',', '.'); ?> €</span>
                    </div>
                <?php else: ?>
                    <div class="flex justify-between items-center p-4 bg-primary text-white rounded-xl shadow-lg">
                        <span class="font-bold text-lg">Gesamtbetrag</span>
                        <span class="font-black text-2xl tracking-tight"><?php echo number_format($invoice['total_amount'], 2, ',', '.'); ?> €</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
            <!-- Footer Message -->
            <div class="print-footer-meta mt-24 pt-12 border-t border-surface-variant/30 flex flex-col md:flex-row justify-between items-center gap-6">
                <div class="text-center md:text-left">
                    <p class="font-bold text-on-surface">Vielen Dank für Ihre geschätzte Zusammenarbeit!</p>
                    <p class="text-xs text-on-surface-variant mt-1"><?php echo htmlspecialchars($company['name'] ?? ''); ?></p>
                </div>
                <div class="flex gap-2">
                    <!-- Decorative icons -->
                </div>
            </div>
            <?php echo renderPrintLayoutFreeElements($layoutTemplate, $layoutContext); ?>
        </div> <!-- End of relative z-10 Content Wrapper -->
    </div>
</main>

<!-- Page Footer (Shell Implementation) -->
<footer class="w-full py-8 mt-auto border-t border-slate-100 dark:border-slate-800/50 flex flex-col md:flex-row justify-between items-center px-12 gap-4 no-print">
    <p class="text-slate-400 dark:text-slate-500 font-['Plus_Jakarta_Sans'] text-xs uppercase tracking-widest">© <?php echo date('Y'); ?> <?php echo htmlspecialchars($company['name'] ?? ''); ?>. All Rights Reserved.</p>
</footer>

</div>
</div>
</body>
</html>


