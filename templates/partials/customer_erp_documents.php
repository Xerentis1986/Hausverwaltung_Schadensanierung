<?php
/**
 * ERP-Belege auf der Kundenakte (Tabs Inhalt)
 *
 * Erwartet: $customerId, $activeTab, $customerDocs
 */
$customerId = (int)($customerId ?? 0);
$activeTab = (string)($activeTab ?? 'overview');
$customerDocs = $customerDocs ?? [];
$offers = $customerDocs['offers'] ?? [];
$orders = $customerDocs['orders'] ?? [];
$invoices = $customerDocs['invoices'] ?? [];
$deliveryNotes = $customerDocs['delivery_notes'] ?? [];
$creditNotes = $customerDocs['credit_notes'] ?? [];
$payments = $customerDocs['payments'] ?? [];
$reminders = $customerDocs['reminders'] ?? [];
$projects = $customerDocs['projects'] ?? [];
$issueSlips = $customerDocs['issue_slips'] ?? [];

require_once __DIR__ . '/../../includes/nav_return.php';
$navReturnUrl = nav_return_current();
$navLink = static function (string $href) use ($navReturnUrl): string {
    return htmlspecialchars(nav_return_append($href, $navReturnUrl), ENT_QUOTES, 'UTF-8');
};

$offerStatusLabels = ['draft' => 'Entwurf', 'sent' => 'Versendet', 'accepted' => 'Angenommen', 'rejected' => 'Abgelehnt', 'expired' => 'Abgelaufen'];
$orderStatusLabels = ['draft' => 'Entwurf', 'confirmed' => 'Bestätigt', 'in_progress' => 'In Arbeit', 'completed' => 'Abgeschlossen', 'cancelled' => 'Storniert'];
$invoiceStatusLabels = ['draft' => 'Entwurf', 'sent' => 'Versendet', 'paid' => 'Bezahlt', 'overdue' => 'Überfällig', 'cancelled' => 'Storniert', 'partial' => 'Teilbezahlt'];
$deliveryStatusLabels = ['draft' => 'Entwurf', 'sent' => 'Versendet', 'delivered' => 'Geliefert'];
$creditStatusLabels = ['draft' => 'Entwurf', 'sent' => 'Versendet', 'applied' => 'Verrechnet'];
$projectStatusLabels = ['planning' => 'Planung', 'active' => 'Aktiv', 'on_hold' => 'Pausiert', 'completed' => 'Abgeschlossen', 'cancelled' => 'Abgebrochen'];

$fmtAmount = static function ($value): string {
    return number_format((float)$value, 2, ',', '.') . ' €';
};
$fmtDate = static function ($value): string {
    if (empty($value)) {
        return '—';
    }
    return date('d.m.Y', strtotime((string)$value));
};
?>

<!-- Tab Angebote -->
<div class="tab-content <?php echo $activeTab === 'offers' ? 'active' : ''; ?>" id="tab-offers">
    <div class="customer-doc-header">
        <h3>Angebote</h3>
        <a href="<?php echo $navLink('../offers/form.php?customer_id=' . $customerId); ?>" class="btn btn-primary">+ Neues Angebot</a>
    </div>
    <?php if (empty($offers)): ?>
        <p>Keine Angebote für diesen Kunden.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Nummer</th><th>Datum</th><th>Betrag</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($offers as $doc): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)($doc['offer_number'] ?? '')); ?></td>
                    <td><?php echo $fmtDate($doc['created_at'] ?? null); ?></td>
                    <td><?php echo $fmtAmount($doc['total_amount'] ?? 0); ?></td>
                    <td><span class="badge badge-info"><?php echo htmlspecialchars($offerStatusLabels[$doc['status'] ?? ''] ?? ($doc['status'] ?? '—')); ?></span></td>
                    <td class="actions-cell">
                        <a href="<?php echo $navLink('../offers/view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                        <?php if (in_array($doc['status'] ?? '', ['draft', 'sent'], true)): ?>
                        <a href="<?php echo $navLink('../offers/form.php?id=' . (int)$doc['id'] . '&customer_id=' . $customerId); ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- Tab Aufträge -->
<div class="tab-content <?php echo $activeTab === 'orders' ? 'active' : ''; ?>" id="tab-orders">
    <div class="customer-doc-header">
        <h3>Aufträge</h3>
        <a href="<?php echo $navLink('../orders/form.php?customer_id=' . $customerId); ?>" class="btn btn-primary">+ Neuer Auftrag</a>
    </div>
    <?php if (empty($orders)): ?>
        <p>Keine Aufträge für diesen Kunden.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Nummer</th><th>Datum</th><th>Betrag</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($orders as $doc): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)($doc['order_number'] ?? '')); ?></td>
                    <td><?php echo $fmtDate($doc['created_at'] ?? null); ?></td>
                    <td><?php echo $fmtAmount($doc['total_amount'] ?? 0); ?></td>
                    <td><span class="badge badge-primary"><?php echo htmlspecialchars($orderStatusLabels[$doc['status'] ?? ''] ?? ($doc['status'] ?? '—')); ?></span></td>
                    <td class="actions-cell">
                        <a href="<?php echo $navLink('../orders/view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                        <?php if (in_array($doc['status'] ?? '', ['draft', 'confirmed'], true)): ?>
                        <a href="<?php echo $navLink('../orders/form.php?id=' . (int)$doc['id'] . '&customer_id=' . $customerId); ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- Tab Rechnungen -->
<div class="tab-content <?php echo $activeTab === 'invoices' ? 'active' : ''; ?>" id="tab-invoices">
    <div class="customer-doc-header">
        <h3>Rechnungen</h3>
        <a href="<?php echo $navLink('../invoices/form.php?customer_id=' . $customerId); ?>" class="btn btn-primary">+ Neue Rechnung</a>
    </div>
    <?php if (empty($invoices)): ?>
        <p>Keine Rechnungen für diesen Kunden.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Nummer</th><th>Datum</th><th>Betrag</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($invoices as $doc): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)($doc['invoice_number'] ?? '')); ?></td>
                    <td><?php echo $fmtDate($doc['invoice_date'] ?? $doc['created_at'] ?? null); ?></td>
                    <td><?php echo $fmtAmount($doc['total_amount'] ?? 0); ?></td>
                    <td><span class="badge badge-warning"><?php echo htmlspecialchars($invoiceStatusLabels[$doc['status'] ?? ''] ?? ($doc['status'] ?? '—')); ?></span></td>
                    <td class="actions-cell">
                        <a href="<?php echo $navLink('../invoices/view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                        <?php if (in_array($doc['status'] ?? '', ['draft', 'sent'], true)): ?>
                        <a href="<?php echo $navLink('../invoices/form.php?id=' . (int)$doc['id'] . '&customer_id=' . $customerId); ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                        <?php endif; ?>
                        <?php if (!in_array($doc['status'] ?? '', ['paid', 'cancelled'], true)): ?>
                        <a href="<?php echo $navLink('../invoices/payment.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('payment'); ?>"><?php echo ui_action_btn('payment'); ?></a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- Tab Lieferscheine -->
<div class="tab-content <?php echo $activeTab === 'delivery_notes' ? 'active' : ''; ?>" id="tab-delivery_notes">
    <div class="customer-doc-header">
        <h3>Lieferscheine</h3>
        <a href="<?php echo $navLink('../delivery_notes/form.php?customer_id=' . $customerId); ?>" class="btn btn-primary">+ Neuer Lieferschein</a>
    </div>
    <?php if (empty($deliveryNotes)): ?>
        <p>Keine Lieferscheine für diesen Kunden.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Nummer</th><th>Datum</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($deliveryNotes as $doc): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)($doc['delivery_note_number'] ?? '')); ?></td>
                    <td><?php echo $fmtDate($doc['delivery_date'] ?? $doc['created_at'] ?? null); ?></td>
                    <td><?php echo htmlspecialchars($deliveryStatusLabels[$doc['status'] ?? ''] ?? ($doc['status'] ?? '—')); ?></td>
                    <td class="actions-cell">
                        <a href="<?php echo $navLink('../delivery_notes/view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                        <a href="../documents/pdf.php?type=delivery_note&id=<?php echo (int)$doc['id']; ?>" class="<?php echo ui_action_btn_class('preview'); ?>" target="_blank" rel="noopener"><?php echo ui_action_btn('preview'); ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- Tab Gutschriften -->
<div class="tab-content <?php echo $activeTab === 'credit_notes' ? 'active' : ''; ?>" id="tab-credit_notes">
    <div class="customer-doc-header">
        <h3>Gutschriften</h3>
        <span class="hint">Gutschriften werden aus einer Rechnung erstellt.</span>
    </div>
    <?php if (empty($creditNotes)): ?>
        <p>Keine Gutschriften für diesen Kunden.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Nummer</th><th>Rechnung</th><th>Datum</th><th>Betrag</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($creditNotes as $doc): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)($doc['credit_note_number'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars((string)($doc['ref_invoice_number'] ?? '—')); ?></td>
                    <td><?php echo $fmtDate($doc['created_at'] ?? null); ?></td>
                    <td><?php echo $fmtAmount($doc['total_amount'] ?? 0); ?></td>
                    <td><?php echo htmlspecialchars($creditStatusLabels[$doc['status'] ?? ''] ?? ($doc['status'] ?? '—')); ?></td>
                    <td class="actions-cell">
                        <a href="<?php echo $navLink('../invoices/credit_note_view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- Tab Zahlungen -->
<div class="tab-content <?php echo $activeTab === 'payments' ? 'active' : ''; ?>" id="tab-payments">
    <div class="customer-doc-header">
        <h3>Zahlungen</h3>
        <a href="?id=<?php echo $customerId; ?>&tab=invoices" class="btn btn-secondary">Zu Rechnungen</a>
    </div>
    <?php if (empty($payments)): ?>
        <p>Keine Zahlungseingänge für diesen Kunden.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Datum</th><th>Rechnung</th><th>Betrag</th><th>Methode</th><th>Referenz</th></tr></thead>
            <tbody>
            <?php foreach ($payments as $doc): ?>
                <tr>
                    <td><?php echo $fmtDate($doc['payment_date'] ?? $doc['created_at'] ?? null); ?></td>
                    <td><a href="<?php echo $navLink('../invoices/view.php?id=' . (int)($doc['invoice_id'] ?? 0)); ?>"><?php echo htmlspecialchars((string)($doc['invoice_number'] ?? '—')); ?></a></td>
                    <td><?php echo $fmtAmount($doc['amount'] ?? 0); ?></td>
                    <td><?php echo htmlspecialchars((string)($doc['payment_method'] ?? '—')); ?></td>
                    <td><?php echo htmlspecialchars((string)($doc['reference'] ?? '—')); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- Tab Mahnungen -->
<div class="tab-content <?php echo $activeTab === 'reminders' ? 'active' : ''; ?>" id="tab-reminders">
    <div class="customer-doc-header">
        <h3>Mahnungen</h3>
    </div>
    <?php if (empty($reminders)): ?>
        <p>Keine Mahnungen für diesen Kunden.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Datum</th><th>Rechnung</th><th>Stufe</th><th>Gebühr</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($reminders as $doc): ?>
                <tr>
                    <td><?php echo $fmtDate($doc['created_at'] ?? null); ?></td>
                    <td><?php echo htmlspecialchars((string)($doc['invoice_number'] ?? '—')); ?></td>
                    <td><?php echo (int)($doc['reminder_level'] ?? 1); ?></td>
                    <td><?php echo $fmtAmount($doc['fee_amount'] ?? 0); ?></td>
                    <td class="actions-cell">
                        <a href="<?php echo $navLink('../reminders/view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- Tab Projekte -->
<div class="tab-content <?php echo $activeTab === 'projects' ? 'active' : ''; ?>" id="tab-projects">
    <div class="customer-doc-header">
        <h3>Projekte</h3>
        <a href="<?php echo $navLink('../projects/form.php?customer_id=' . $customerId); ?>" class="btn btn-primary">+ Neues Projekt</a>
    </div>
    <?php if (empty($projects)): ?>
        <p>Keine Projekte für diesen Kunden.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Nummer</th><th>Name</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($projects as $doc): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)($doc['project_number'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars((string)($doc['name'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars($projectStatusLabels[$doc['status'] ?? ''] ?? ($doc['status'] ?? '—')); ?></td>
                    <td class="actions-cell">
                        <a href="<?php echo $navLink('../projects/view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php if (!empty($issueSlips)): ?>
<div class="tab-content <?php echo $activeTab === 'issue_slips' ? 'active' : ''; ?>" id="tab-issue_slips">
    <div class="customer-doc-header">
        <h3>Ausfolgescheine</h3>
    </div>
    <table class="data-table">
        <thead><tr><th>Nummer</th><th>Datum</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($issueSlips as $doc): ?>
            <tr>
                <td><?php echo htmlspecialchars((string)($doc['issue_slip_number'] ?? '')); ?></td>
                <td><?php echo $fmtDate($doc['created_at'] ?? null); ?></td>
                <td><?php echo htmlspecialchars((string)($doc['status'] ?? '—')); ?></td>
                <td class="actions-cell">
                    <a href="../documents/pdf.php?type=issue_slip&id=<?php echo (int)$doc['id']; ?>" class="<?php echo ui_action_btn_class('preview'); ?>" target="_blank" rel="noopener"><?php echo ui_action_btn('preview'); ?></a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if (isset($customerDryingCases) && is_array($customerDryingCases)): ?>
<div class="tab-content <?php echo $activeTab === 'drying' ? 'active' : ''; ?>" id="tab-drying">
    <div class="customer-doc-header">
        <h3>Trockenlegung</h3>
        <a href="<?php echo $navLink('../trockenlegung/case_form.php?customer_id=' . $customerId); ?>" class="btn btn-primary">+ Neuer Einsatz</a>
    </div>
    <?php if ($customerDryingCases === []): ?>
        <p>Keine Trocknungseinsätze für diesen Kunden.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Nummer</th><th>Titel</th><th>Projekt</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($customerDryingCases as $doc): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)($doc['case_number'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars((string)($doc['title'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars(trim((string)(($doc['project_number'] ?? '') . ' ' . ($doc['project_name'] ?? '')))); ?></td>
                    <td><?php echo htmlspecialchars(class_exists('TrockenlegungService') ? (TrockenlegungService::CASE_STATUSES[$doc['status'] ?? ''] ?? ($doc['status'] ?? '—')) : ($doc['status'] ?? '—')); ?></td>
                    <td class="actions-cell">
                        <a href="<?php echo $navLink('../trockenlegung/case_view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php endif; ?>
