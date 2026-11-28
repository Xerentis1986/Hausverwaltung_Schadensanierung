<?php
/**
 * Auftrag in Rechnung umwandeln
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/order.class.php';
require_once __DIR__ . '/../../modules/invoices/invoice.class.php';
require_once __DIR__ . '/../../modules/settings/settings.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$orderId = $_GET['id'] ?? null;

if (!$orderId) {
    header('Location: index.php?error=Keine Auftrags-ID');
    exit;
}

$order = Order::getById($orderId);
if (!$order) {
    header('Location: index.php?error=Auftrag nicht gefunden');
    exit;
}

// Bereits erstellte Rechnungen laden
try {
    $invoicing = Invoice::getOrderInvoicingSummary($orderId);
    $invoices = $invoicing['invoices'];
    $totalInvoiced = $invoicing['total_invoiced'];
    $prepaymentTotal = $invoicing['prepayment_total'];
    $remainingAmount = $invoicing['remaining_amount'];
    $remainingForFinal = $invoicing['remaining_for_final'];
    $hasPrepayments = !empty($invoicing['has_prepayments']);
    $hasFinal = !empty($invoicing['has_final']);
    $canCreateFinal = !empty($invoicing['can_create_final']);
    $canCreateAny = !empty($invoicing['can_create_any']);
    $billingMode = Settings::getInvoiceBillingMode();
    $openOrderItems = $invoicing['open_order_items'];
    $invoicedLines = $invoicing['invoiced_lines'];
    $remainingByOpenPositions = 0;
    foreach ($openOrderItems as $openItem) {
        $itemType = (string)($openItem['item_type'] ?? 'normal');
        if ($itemType === 'normal') {
            $remainingByOpenPositions += floatval($openItem['remaining_total_price'] ?? $openItem['total_price'] ?? 0);
        }
    }
} catch (Exception $e) {
    die('<h2>Fehler beim Laden der Rechnungen</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

$invoiceTypeLabels = ['standard' => 'Standard', 'partial' => 'Teilrechnung', 'down_payment' => 'Anzahlung', 'final' => 'Schlussrechnung'];
$defaultInvoiceType = 'standard';
if ($canCreateFinal) {
    $defaultInvoiceType = 'final';
} elseif ($hasPrepayments) {
    $defaultInvoiceType = 'partial';
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $invoiceType = $_POST['invoice_type'] ?? 'standard';
    $partialAmount = !empty($_POST['partial_amount']) ? floatval($_POST['partial_amount']) : null;
    $downPaymentPercent = !empty($_POST['down_payment_percent']) ? floatval($_POST['down_payment_percent']) : null;
    $downPaymentMethod = $_POST['down_payment_method'] ?? 'amount';
    if (!in_array($downPaymentMethod, ['amount', 'percent'], true)) {
        $downPaymentMethod = 'amount';
    }
    $selectedOrderItems = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['order_item_ids'] ?? [])))));
    $selectedOrderItemQtys = [];
    foreach ((array)($_POST['order_item_qty'] ?? []) as $itemId => $qty) {
        $id = (int)$itemId;
        if ($id > 0 && $qty !== '' && $qty !== null) {
            $selectedOrderItemQtys[$id] = (float)str_replace(',', '.', (string)$qty);
        }
    }
    $partialMethod = $_POST['partial_method'] ?? 'items';
    if (!in_array($partialMethod, ['items', 'amount'], true)) {
        $partialMethod = 'items';
    }
    
    try {
        $result = Invoice::createFromOrder(
            $orderId,
            $invoiceType,
            $partialAmount,
            $selectedOrderItems,
            $partialMethod,
            $downPaymentPercent,
            $downPaymentMethod,
            $selectedOrderItemQtys
        );
        
        if ($result['success']) {
            $successMsg = 'Rechnung erstellt';
            if (!empty($_POST['mark_as_sent'])) {
                $sentResult = Invoice::markAsSent((int)$result['invoice_id']);
                if (!empty($sentResult['success'])) {
                    $successMsg = 'Rechnung erstellt und als versendet markiert';
                }
            }
            header('Location: ../invoices/view.php?id=' . $result['invoice_id'] . '&success=' . urlencode($successMsg));
            exit;
        } else {
            $error = $result['message'];
        }
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Auftrag in Rechnung umwandeln - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Auftrag in Rechnung umwandeln</h1>
            <a href="view.php?id=<?php echo $orderId; ?>" class="btn btn-secondary">← Zurück zum Auftrag</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <!-- Auftragsinfo -->
        <div class="detail-card" style="margin-bottom: 20px;">
            <h3>Auftragsinformationen</h3>
            <table class="detail-table">
                <tr><th>Abrechnungsmodus:</th><td><?php echo $billingMode === 'legacy' ? 'Bisherig (Betrag/Prozent)' : 'Neu (positionsbasiert)'; ?></td></tr>
                <tr><th>Auftragsnummer:</th><td><?php echo htmlspecialchars($order['order_number'] ?? '-'); ?></td></tr>
                <tr><th>Kunde:</th><td><?php echo htmlspecialchars($order['company_name'] ?? trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? ''))); ?></td></tr>
                <tr><th>Auftragsbetrag:</th><td><?php echo number_format(floatval($order['total_amount'] ?? 0), 2, ',', '.'); ?> €</td></tr>
                <tr><th>Bereits berechnet:</th><td><?php echo number_format(floatval($totalInvoiced ?? 0), 2, ',', '.'); ?> €</td></tr>
                <?php if ($hasPrepayments): ?>
                <tr><th>Teil-/Anzahlungsrechnungen:</th><td><?php echo number_format(floatval($prepaymentTotal ?? 0), 2, ',', '.'); ?> €</td></tr>
                <tr><th>Rest für Schlussrechnung:</th><td style="font-weight:bold;"><?php echo number_format(floatval($remainingForFinal ?? 0), 2, ',', '.'); ?> €</td></tr>
                <?php endif; ?>
                <tr><th>Restbetrag (gesamt):</th><td style="font-weight: bold; color: <?php echo $remainingAmount > 0 ? 'var(--danger-color)' : 'var(--success-color)'; ?>"><?php echo number_format(floatval($remainingAmount ?? 0), 2, ',', '.'); ?> €</td></tr>
            </table>
        </div>
        
        <!-- Bereits erstellte Rechnungen -->
        <?php if (!empty($invoices)): ?>
        <div class="detail-card" style="margin-bottom: 20px;">
            <h3>Bereits erstellte Rechnungen</h3>
            <table class="data-table">
                <thead>
                    <tr><th>Rechnungs-Nr.</th><th>Typ</th><th>Datum</th><th>Betrag</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($invoices as $inv): ?>
                        <tr>
                            <td><a href="../invoices/view.php?id=<?php echo $inv['id']; ?>"><?php echo htmlspecialchars($inv['invoice_number']); ?></a></td>
                            <td>
                                <?php 
                                echo $invoiceTypeLabels[$inv['invoice_type'] ?? 'standard'] ?? ($inv['invoice_type'] ?? '-'); 
                                ?>
                            </td>
                            <td><?php echo !empty($inv['invoice_date']) ? date('d.m.Y', strtotime($inv['invoice_date'])) : '-'; ?></td>
                            <td><?php echo number_format(floatval($inv['total_amount'] ?? 0), 2, ',', '.'); ?> €</td>
                            <td><span class="status-badge status-<?php echo $inv['status'] ?? 'draft'; ?>"><?php echo $inv['status'] ?? 'Entwurf'; ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if ($billingMode === 'position_based'): ?>
        <div class="detail-card" style="margin-bottom: 20px;">
            <h3>Positionen-Status</h3>
            <div class="form-row">
                <div class="form-group">
                    <h4>Offene Positionen (verrechenbar)</h4>
                    <?php if (!empty($openOrderItems)): ?>
                        <table class="data-table">
                            <thead><tr><th>Pos.</th><th>Beschreibung</th><th>Offen</th><th>Restbetrag</th></tr></thead>
                            <tbody>
                            <?php foreach ($openOrderItems as $item): ?>
                                <tr>
                                    <td><?php echo (int)($item['position'] ?? 0); ?></td>
                                    <td><?php echo htmlspecialchars($item['description'] ?? ''); ?></td>
                                    <td><?php echo number_format(floatval($item['remaining_quantity'] ?? $item['quantity'] ?? 0), 2, ',', '.'); ?> <?php echo htmlspecialchars($item['unit'] ?? ''); ?></td>
                                    <td><?php echo number_format(floatval($item['remaining_total_price'] ?? $item['total_price'] ?? 0), 2, ',', '.'); ?> €</td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <small>Keine offenen Positionen vorhanden.</small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <h4>Bereits fakturierte Positionen / Beträge</h4>
                    <?php if (!empty($invoicedLines)): ?>
                        <table class="data-table">
                            <thead><tr><th>Pos.</th><th>Beschreibung</th><th>Menge</th><th>Betrag</th><th>Rechnung</th><th>Typ</th></tr></thead>
                            <tbody>
                            <?php foreach ($invoicedLines as $line): ?>
                                <tr>
                                    <td><?php echo (int)($line['position'] ?? 0); ?></td>
                                    <td><?php echo htmlspecialchars($line['description'] ?? ''); ?></td>
                                    <td><?php echo number_format(floatval($line['quantity'] ?? 0), 2, ',', '.'); ?> <?php echo htmlspecialchars($line['unit'] ?? ''); ?></td>
                                    <td><?php echo number_format(floatval($line['total_price'] ?? 0), 2, ',', '.'); ?> €</td>
                                    <td><a href="../invoices/view.php?id=<?php echo (int)($line['invoice_id'] ?? 0); ?>"><?php echo htmlspecialchars($line['invoice_number'] ?? '-'); ?></a></td>
                                    <td><?php echo htmlspecialchars($invoiceTypeLabels[$line['invoice_type'] ?? ''] ?? ($line['invoice_type'] ?? '-')); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <small>Noch keine fakturierten Positionen oder Teilbeträge vorhanden.</small>
                    <?php endif; ?>
                </div>
            </div>
            <p class="hint"><strong>Verbleibend für weitere Teil-/Schlussrechnungen:</strong> <?php echo number_format(floatval($remainingAmount ?? 0), 2, ',', '.'); ?> €</p>
            <p class="hint"><strong>Summe offener Positionen:</strong> <?php echo number_format(floatval($remainingByOpenPositions ?? 0), 2, ',', '.'); ?> €</p>
        </div>
        <?php endif; ?>
        
        <!-- Neue Rechnung erstellen -->
        <?php if ($canCreateAny): ?>
        <div class="detail-card">
            <h3>Neue Rechnung erstellen</h3>
            
            <form method="POST">
                <div class="form-group">
                    <label>Rechnungstyp</label>
                    <div>
                        <label style="display: block; margin-bottom: 10px;">
                            <input type="radio" name="invoice_type" value="standard" <?php echo $defaultInvoiceType === 'standard' ? 'checked' : ''; ?> <?php echo $hasPrepayments ? 'disabled' : ''; ?> onchange="togglePartialAmount(false)">
                            <strong>Vollständige Rechnung</strong> - Alle Auftragspositionen berechnen
                            <?php if ($hasPrepayments): ?><small>(nach Teilrechnung nicht mehr möglich)</small><?php endif; ?>
                        </label>
                        
                        <label style="display: block; margin-bottom: 10px;">
                            <input type="radio" name="invoice_type" value="partial" <?php echo $defaultInvoiceType === 'partial' ? 'checked' : ''; ?> onchange="togglePartialAmount(true)">
                            <strong>Teilrechnung</strong> - <?php echo $billingMode === 'legacy' ? 'Teilbetrag berechnen' : 'gewählte offene Positionen berechnen'; ?>
                        </label>

                        <label style="display: block; margin-bottom: 10px;">
                            <input type="radio" name="invoice_type" value="down_payment" onchange="togglePartialAmount(true)">
                            <strong>Anzahlungsrechnung</strong> - freier Teilbetrag mit Bezeichnung "Anzahlungsrechnung"
                        </label>
                        
                        <label style="display: block; margin-bottom: 10px;">
                            <input type="radio" name="invoice_type" value="final" <?php echo $defaultInvoiceType === 'final' ? 'checked' : ''; ?> onchange="togglePartialAmount(false)" <?php echo $canCreateFinal ? '' : 'disabled'; ?>>
                            <strong>Schlussrechnung</strong> - Restbetrag berechnen (<?php echo number_format(floatval($remainingForFinal ?? 0), 2, ',', '.'); ?> €)
                            <?php if (!$canCreateFinal): ?>
                                <small>(erst nach einer Teil- oder Anzahlungsrechnung möglich)</small>
                            <?php endif; ?>
                        </label>
                    </div>
                </div>
                
                <div class="form-group" id="partial-amount-group" style="display: none;">
                    <label for="partial_amount">Teilbetrag (€)</label>
                    <input type="number" id="partial_amount" name="partial_amount" step="0.01" max="<?php echo floatval($remainingAmount ?? 0); ?>" placeholder="z.B. 1000.00">
                    <small>Maximal: <?php echo number_format(floatval($remainingAmount ?? 0), 2, ',', '.'); ?> €</small>
                </div>

                <div class="form-group" id="down-payment-mode-group" style="display: none;">
                    <label style="display:block; margin-bottom:8px;">Anzahlungsart</label>
                    <label style="display:block; margin-bottom:6px;">
                        <input type="radio" name="down_payment_method" value="amount" checked onchange="togglePartialAmount(true)">
                        Freier Betrag
                    </label>
                    <label style="display:block; margin-bottom:10px;">
                        <input type="radio" name="down_payment_method" value="percent" onchange="togglePartialAmount(true)">
                        Prozentsatz vom Auftragsbetrag
                    </label>
                </div>

                <div class="form-group" id="down-payment-percent-group" style="display: none;">
                    <label for="down_payment_percent">Anzahlung in %</label>
                    <input type="number" id="down_payment_percent" name="down_payment_percent" min="0.01" max="100" step="0.01" placeholder="z.B. 30">
                    <small>Basis: Auftragsbetrag <?php echo number_format(floatval($order['total_amount'] ?? 0), 2, ',', '.'); ?> €</small>
                </div>

                <div class="form-group" id="partial-items-group" style="display: none;">
                    <label style="display:block; margin-bottom:8px;">Teilrechnungsart</label>
                    <label style="display:block; margin-bottom:6px;">
                        <input type="radio" name="partial_method" value="items" checked onchange="togglePartialAmount(true)">
                        Positionen auswählen
                    </label>
                    <label style="display:block; margin-bottom:12px;">
                        <input type="radio" name="partial_method" value="amount" onchange="togglePartialAmount(true)">
                        Freier Teilbetrag
                    </label>

                    <label>Offene Positionen für Teilrechnung</label>
                    <?php if (!empty($openOrderItems)): ?>
                        <table class="data-table">
                            <thead>
                                <tr><th></th><th>Pos.</th><th>Beschreibung</th><th>Auftrag</th><th>Rechnungsmenge</th><th>Einzelpreis</th><th>Rest-Gesamt</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($openOrderItems as $item):
                                    $itemId = (int)($item['id'] ?? 0);
                                    $remainingQty = (float)($item['remaining_quantity'] ?? $item['quantity'] ?? 0);
                                    $remainingTotal = (float)($item['remaining_total_price'] ?? $item['total_price'] ?? 0);
                                ?>
                                    <tr>
                                        <td>
                                            <input type="checkbox"
                                                   class="partial-item-checkbox"
                                                   name="order_item_ids[]"
                                                   value="<?php echo $itemId; ?>"
                                                   onchange="togglePartialItemQty(this)">
                                        </td>
                                        <td><?php echo (int)($item['position'] ?? 0); ?></td>
                                        <td><?php echo htmlspecialchars($item['description'] ?? ''); ?></td>
                                        <td><?php echo number_format(floatval($item['quantity'] ?? 0), 2, ',', '.'); ?> <?php echo htmlspecialchars($item['unit'] ?? ''); ?></td>
                                        <td>
                                            <input type="number"
                                                   class="partial-item-qty"
                                                   name="order_item_qty[<?php echo $itemId; ?>]"
                                                   min="0.01"
                                                   max="<?php echo htmlspecialchars((string)$remainingQty, ENT_QUOTES, 'UTF-8'); ?>"
                                                   step="0.01"
                                                   value="<?php echo htmlspecialchars(number_format($remainingQty, 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                   disabled>
                                            <?php echo htmlspecialchars($item['unit'] ?? ''); ?>
                                        </td>
                                        <td><?php echo number_format(floatval($item['unit_price'] ?? 0), 2, ',', '.'); ?> €</td>
                                        <td><?php echo number_format($remainingTotal, 2, ',', '.'); ?> €</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <small>Keine offenen Positionen vorhanden.</small>
                    <?php endif; ?>
                </div>
                
                <div class="form-actions">
                    <input type="hidden" name="mark_as_sent" id="mark_as_sent" value="0">
                    <button type="submit" class="btn btn-primary">Rechnung erstellen</button>
                    <a href="view.php?id=<?php echo $orderId; ?>" class="btn btn-secondary">Abbrechen</a>
                </div>
            </form>
        </div>
        <?php elseif ($hasFinal): ?>
        <div class="alert alert-success">
            Für diesen Auftrag existiert bereits eine Schlussrechnung. Es können keine weiteren Rechnungen erstellt werden.
        </div>
        <?php else: ?>
        <div class="alert alert-success">
            Der gesamte Auftragsbetrag wurde bereits berechnet. Es können keine weiteren Rechnungen erstellt werden.
        </div>
        <?php endif; ?>
    </main>

    <div id="invoice-status-dialog" class="invoice-status-dialog" hidden role="dialog" aria-modal="true" aria-labelledby="invoice-status-dialog-title">
        <div class="invoice-status-dialog-backdrop" data-invoice-status-cancel></div>
        <div class="invoice-status-dialog-panel" tabindex="-1">
            <h3 id="invoice-status-dialog-title">Rechnung anlegen</h3>
            <p>Soll die Rechnung als Entwurf oder als versendet gespeichert werden?</p>
            <ul>
                <li><strong>Entwurf</strong> — Entwurf mit ENTW-Nummer</li>
                <li><strong>Versendet</strong> — Status „Versendet“ und finale Rechnungsnummer</li>
            </ul>
            <div class="invoice-status-dialog-actions">
                <button type="button" class="btn btn-secondary" data-invoice-status="draft">Entwurf</button>
                <button type="button" class="btn btn-primary" data-invoice-status="sent">Versendet</button>
                <button type="button" class="btn invoice-status-cancel" data-invoice-status-cancel>Abbrechen</button>
            </div>
        </div>
    </div>
    <style>
        .invoice-status-dialog[hidden] { display: none !important; }
        .invoice-status-dialog {
            position: fixed;
            inset: 0;
            z-index: 20000;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .invoice-status-dialog-backdrop {
            position: absolute;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
        }
        .invoice-status-dialog-panel {
            position: relative;
            z-index: 1;
            width: min(480px, 100%);
            background: #fff;
            color: #1e293b;
            border-radius: 12px;
            box-shadow: 0 20px 40px rgba(15, 23, 42, 0.25);
            padding: 22px 22px 18px;
        }
        .invoice-status-dialog-panel h3 { margin: 0 0 8px; font-size: 1.15rem; }
        .invoice-status-dialog-panel p { margin: 0 0 10px; }
        .invoice-status-dialog-panel ul { margin: 0 0 4px 1.1rem; }
        .invoice-status-dialog-panel li { margin: 4px 0; }
        .invoice-status-dialog-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 18px;
        }
        .invoice-status-dialog-actions .invoice-status-cancel {
            margin-left: auto;
            background: transparent;
            color: #475569;
            border: 1px solid #cbd5e1;
        }
        .invoice-status-dialog-actions .invoice-status-cancel:hover {
            background: #f8fafc;
            color: #1e293b;
        }
    </style>
    
    <script>
        const invoiceBillingMode = <?php echo json_encode($billingMode); ?>;
        function togglePartialItemQty(checkbox) {
            const row = checkbox.closest('tr');
            if (!row) return;
            const qtyInput = row.querySelector('.partial-item-qty');
            if (!qtyInput) return;
            qtyInput.disabled = !checkbox.checked;
            if (!checkbox.checked) {
                qtyInput.value = qtyInput.max;
            }
        }
        function togglePartialAmount(show) {
            const amountGroup = document.getElementById('partial-amount-group');
            const partialItemsGroup = document.getElementById('partial-items-group');
            const partialItemsTable = partialItemsGroup ? partialItemsGroup.querySelector('table') : null;
            const downPaymentModeGroup = document.getElementById('down-payment-mode-group');
            const downPaymentPercentGroup = document.getElementById('down-payment-percent-group');
            const partialCheckboxes = document.querySelectorAll('.partial-item-checkbox');
            const selectedMethodEl = document.querySelector('input[name="partial_method"]:checked');
            const selectedMethod = selectedMethodEl ? selectedMethodEl.value : 'items';
            const selectedInvoiceTypeEl = document.querySelector('input[name="invoice_type"]:checked');
            const selectedInvoiceType = selectedInvoiceTypeEl ? selectedInvoiceTypeEl.value : 'standard';
            const isDownPayment = selectedInvoiceType === 'down_payment';
            const downPaymentMethodEl = document.querySelector('input[name="down_payment_method"]:checked');
            const downPaymentMethod = downPaymentMethodEl ? downPaymentMethodEl.value : 'amount';

            const usePositionMode = invoiceBillingMode === 'position_based';
            if (amountGroup) {
                if (!show) {
                    amountGroup.style.display = 'none';
                } else if (isDownPayment) {
                    amountGroup.style.display = 'block';
                } else if (!usePositionMode) {
                    amountGroup.style.display = 'block';
                } else {
                    amountGroup.style.display = selectedMethod === 'amount' ? 'block' : 'none';
                }
            }
            if (partialItemsGroup) {
                partialItemsGroup.style.display = show && usePositionMode && !isDownPayment ? 'block' : 'none';
            }
            if (partialItemsTable) {
                partialItemsTable.style.display = (show && usePositionMode && !isDownPayment && selectedMethod === 'items') ? '' : 'none';
            }
            if (downPaymentModeGroup) {
                downPaymentModeGroup.style.display = show && isDownPayment ? 'block' : 'none';
            }
            if (downPaymentPercentGroup) {
                downPaymentPercentGroup.style.display = show && isDownPayment && downPaymentMethod === 'percent' ? 'block' : 'none';
            }

            const partialAmountInput = document.getElementById('partial_amount');
            const downPaymentPercentInput = document.getElementById('down_payment_percent');
            if (!partialAmountInput) return;

            if (show) {
                if (usePositionMode) {
                    if (isDownPayment ? downPaymentMethod === 'amount' : selectedMethod === 'amount') {
                        partialAmountInput.setAttribute('required', 'required');
                    } else {
                        partialAmountInput.removeAttribute('required');
                    }
                } else {
                    partialAmountInput.setAttribute('required', 'required');
                }
            } else {
                partialAmountInput.removeAttribute('required');
                partialCheckboxes.forEach(function(cb) {
                    cb.checked = false;
                    togglePartialItemQty(cb);
                });
            }
            if (downPaymentPercentInput) {
                if (show && isDownPayment && downPaymentMethod === 'percent') {
                    downPaymentPercentInput.setAttribute('required', 'required');
                } else {
                    downPaymentPercentInput.removeAttribute('required');
                }
            }
        }
        document.addEventListener('DOMContentLoaded', function() {
            const checked = document.querySelector('input[name="invoice_type"]:checked');
            if (checked) {
                togglePartialAmount(checked.value === 'partial' || checked.value === 'down_payment');
            }

            const convertForm = document.querySelector('form[method="POST"]');
            const markField = document.getElementById('mark_as_sent');
            const statusDialog = document.getElementById('invoice-status-dialog');
            if (convertForm && markField && statusDialog) {
                const closeStatusDialog = function() {
                    statusDialog.hidden = true;
                };
                const submitWithStatus = function(sent) {
                    markField.value = sent ? '1' : '0';
                    convertForm.dataset.sentAsked = '1';
                    closeStatusDialog();
                    if (typeof convertForm.requestSubmit === 'function') {
                        convertForm.requestSubmit();
                    } else {
                        convertForm.submit();
                    }
                };
                convertForm.addEventListener('submit', function(e) {
                    if (convertForm.dataset.sentAsked === '1') {
                        return;
                    }
                    e.preventDefault();
                    statusDialog.hidden = false;
                    const panel = statusDialog.querySelector('.invoice-status-dialog-panel');
                    if (panel) {
                        panel.focus();
                    }
                });
                statusDialog.addEventListener('click', function(e) {
                    const choice = e.target.closest('[data-invoice-status]');
                    if (choice) {
                        submitWithStatus(choice.getAttribute('data-invoice-status') === 'sent');
                        return;
                    }
                    if (e.target.closest('[data-invoice-status-cancel]')) {
                        closeStatusDialog();
                    }
                });
                document.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape' && !statusDialog.hidden) {
                        e.preventDefault();
                        closeStatusDialog();
                    }
                });
            }
        });
    </script>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>