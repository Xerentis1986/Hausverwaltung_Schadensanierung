<?php
/**
 * Rechnung Detailansicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/invoice.class.php';
require_once __DIR__ . '/credit_note.class.php';

initDatabase();
Auth::requireLogin();

$invoiceId = $_GET['id'] ?? null;

if (!$invoiceId) {
    header('Location: index.php?error=Keine Rechnungs-ID');
    exit;
}

$invoice = Invoice::getById($invoiceId);
if (!$invoice) {
    header('Location: index.php?error=Rechnung nicht gefunden');
    exit;
}

$items = Invoice::getItems($invoiceId);
$payments = Invoice::getPayments($invoiceId);
$openAmount = $invoice['total_amount'] - $invoice['paid_amount'];
$creditNotes = CreditNote::getByInvoiceId($invoiceId);

$paidAmount = floatval($invoice['paid_amount'] ?? 0);
$canStorno = $invoice['status'] !== 'cancelled' && $paidAmount <= 0;
$canCreditNote = $invoice['status'] !== 'cancelled'
    && empty($creditNotes)
    && ($paidAmount > 0 || in_array($invoice['status'], ['paid', 'partially_paid'], true));

$success = $_GET['success'] ?? '';

$statusLabel = Invoice::getStatusLabel($invoice);
$statusClass = (($invoice['status'] ?? '') === 'paid' && Invoice::hasSkonto($invoice)) ? 'status-paid-skonto' : ('status-' . ($invoice['status'] ?? ''));
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Rechnung <?php echo htmlspecialchars($invoice['invoice_number']); ?> - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Rechnung <?php echo htmlspecialchars($invoice['invoice_number']); ?></h1>
            <div class="page-actions">
                <button type="button" class="btn btn-info" onclick="openCalcModal()">🧮 Kalkulation</button>
                <a href="../documents/pdf.php?type=invoice&id=<?php echo $invoiceId; ?>" class="<?php echo ui_action_btn_class('preview', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('preview'); ?></a>
                <a href="../documents/pdf.php?type=invoice&id=<?php echo $invoiceId; ?>" class="<?php echo ui_action_btn_class('pdf', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
                <a href="form.php?id=<?php echo $invoiceId; ?>" class="<?php echo ui_action_btn_class('edit', false); ?>"><?php echo ui_action_btn('edit'); ?></a>
                <?php if ($openAmount > 0): ?>
                    <a href="../reminders/create.php?invoice_id=<?php echo $invoiceId; ?>" class="btn btn-danger">⚠ In Mahnung umwandeln</a>
                <?php endif; ?>
                <?php if ($canStorno): ?>
                    <a href="storno.php?id=<?php echo $invoiceId; ?>" class="btn btn-warning" title="Ohne Zahlungseingang">⊘ Stornieren</a>
                <?php endif; ?>
                <?php if ($canCreditNote): ?>
                    <a href="credit_note_create.php?id=<?php echo $invoiceId; ?>" class="btn btn-warning">📎 In Gutschrift umwandeln</a>
                <?php endif; ?>
                <a href="index.php" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <div class="detail-grid">
            <div class="detail-card">
                <h3>Basisdaten</h3>
                <table class="detail-table">
                    <tr><th>Rechnungsnummer:</th><td><?php echo htmlspecialchars($invoice['invoice_number']); ?></td></tr>
                    <tr><th>Status:</th><td><span class="status-badge <?php echo htmlspecialchars($statusClass); ?>"><?php echo htmlspecialchars($statusLabel); ?></span></td></tr>
                    <tr><th>Rechnungsdatum:</th><td><?php echo date('d.m.Y', strtotime($invoice['invoice_date'])); ?></td></tr>
                    <tr><th>Fällig am:</th><td><?php echo date('d.m.Y', strtotime($invoice['due_date'])); ?></td></tr>
                    <tr><th>Leistungszeitraum:</th><td>
                        <?php 
                        if (!empty($invoice['service_period_from']) && !empty($invoice['service_period_to'])) {
                            echo date('d.m.Y', strtotime($invoice['service_period_from'])) . ' - ' . date('d.m.Y', strtotime($invoice['service_period_to']));
                        } elseif (!empty($invoice['service_period_from'])) {
                            echo 'ab ' . date('d.m.Y', strtotime($invoice['service_period_from']));
                        } elseif (!empty($invoice['service_period_to'])) {
                            echo 'bis ' . date('d.m.Y', strtotime($invoice['service_period_to']));
                        } else {
                            echo '-';
                        }
                        ?>
                    </td></tr>
                    <tr><th>Titel:</th><td><?php echo htmlspecialchars($invoice['title'] ?? '-'); ?></td></tr>
                    <?php if ($invoice['invoice_type'] === 'partial'): ?>
                        <tr><th>Rechnungstyp:</th><td><span class="badge badge-info"><?php echo $invoice['partial_invoice_number']; ?>. Teilrechnung</span></td></tr>
                    <?php elseif ($invoice['invoice_type'] === 'down_payment'): ?>
                        <tr><th>Rechnungstyp:</th><td><span class="badge badge-info"><?php echo (int)($invoice['partial_invoice_number'] ?? 0); ?>. Anzahlungsrechnung</span></td></tr>
                    <?php elseif ($invoice['invoice_type'] === 'final'): ?>
                        <tr><th>Rechnungstyp:</th><td><span class="badge badge-primary">Schlussrechnung</span></td></tr>
                    <?php endif; ?>
                </table>
            </div>
            
            <div class="detail-card">
                <h3>Kunde</h3>
                <p>
                    <?php if ($invoice['company_name']): ?>
                        <strong><?php echo htmlspecialchars($invoice['company_name']); ?></strong><br>
                    <?php endif; ?>
                    <?php echo htmlspecialchars($invoice['first_name'] . ' ' . $invoice['last_name']); ?><br>
                    <?php echo htmlspecialchars($invoice['street']); ?><br>
                    <?php echo htmlspecialchars($invoice['zip_code'] . ' ' . $invoice['city']); ?>
                </p>
            </div>
            
            <div class="detail-card">
                <h3>Zahlungsstatus</h3>
                <table class="detail-table">
                    <tr><th>Rechnungsbetrag:</th><td><?php echo number_format($invoice['total_amount'], 2, ',', '.'); ?> €</td></tr>
                    <tr><th>Bereits bezahlt:</th><td><?php echo number_format($invoice['paid_amount'], 2, ',', '.'); ?> €</td></tr>
                    <?php if (Invoice::hasSkonto($invoice)): ?>
                        <tr><th>Skontoabzug:</th><td><?php echo number_format($invoice['skonto_percent'], 2, ',', '.'); ?>% (<?php echo number_format($invoice['skonto_amount'], 2, ',', '.'); ?> €)</td></tr>
                        <tr><th>Tatsächlicher Zahlungseingang:</th><td><?php echo number_format($invoice['skonto_paid_amount'], 2, ',', '.'); ?> €</td></tr>
                    <?php endif; ?>
                    <tr><th>Offener Betrag:</th><td style="color: <?php echo $openAmount > 0 ? 'var(--danger-color)' : 'var(--success-color)'; ?>; font-weight: bold;"><?php echo number_format($openAmount, 2, ',', '.'); ?> €</td></tr>
                </table>
            </div>
        </div>
        
        <div class="detail-card full-width" style="margin-top: 20px;">
            <h3>Positionen</h3>
            <table class="data-table">
                <thead>
                    <tr><th>Pos.</th><th>Beschreibung</th><th>Menge</th><th>Einheit</th><th>Einzelpreis</th><th>Gesamt</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <?php
                            $posLabel = (int)($item['position'] ?? 0);
                            if (($invoice['invoice_type'] ?? '') === 'down_payment' && $posLabel <= 0) {
                                $posLabel = 1;
                            }
                            ?>
                            <td><?php echo $posLabel; ?></td>
                            <td><?php echo nl2br(htmlspecialchars($item['description'])); ?></td>
                            <td><?php echo number_format($item['quantity'], 2, ',', '.'); ?></td>
                            <td><?php echo htmlspecialchars($item['unit']); ?></td>
                            <td><?php echo number_format($item['unit_price'], 2, ',', '.'); ?> €</td>
                            <td><?php echo number_format($item['total_price'], 2, ',', '.'); ?> €</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if (!empty($creditNotes)): ?>
        <div class="detail-card full-width" style="margin-top: 20px;">
            <h3>Gutschriften</h3>
            <table class="data-table">
                <thead>
                    <tr><th>Nr.</th><th>Datum</th><th>Betrag</th><th></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($creditNotes as $cn): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($cn['credit_note_number']); ?></td>
                            <td><?php echo date('d.m.Y', strtotime($cn['credit_date'])); ?></td>
                            <td><?php echo number_format($cn['total_amount'], 2, ',', '.'); ?> €</td>
                            <td><a href="credit_note_view.php?id=<?php echo (int)$cn['id']; ?>" class="btn btn-sm btn-primary">Anzeigen</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if (!empty($payments)): ?>
        <div class="detail-card full-width" style="margin-top: 20px;">
            <h3>Zahlungen</h3>
            <table class="data-table">
                <thead>
                    <tr><th>Datum</th><th>Betrag</th><th>Methode</th><th>Referenz</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td><?php echo date('d.m.Y', strtotime($payment['payment_date'])); ?></td>
                            <td><?php echo number_format($payment['amount'], 2, ',', '.'); ?> €</td>
                            <td><?php echo $payment['payment_method']; ?></td>
                            <td><?php echo htmlspecialchars($payment['reference'] ?? '-'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        
        <?php if (!empty($invoice['internal_notes'])): ?>
        <div class="detail-card full-width" style="margin-top: 20px;">
            <h3>Interne Notizen</h3>
            <pre style="background: #f8f9fa; padding: 15px; border-radius: 4px; white-space: pre-wrap;"><?php echo nl2br(htmlspecialchars($invoice['internal_notes'])); ?></pre>
        </div>
        <?php endif; ?>
    </main>
    <div id="calc-modal" class="modal-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.72);z-index:3000;align-items:center;justify-content:center;padding:24px;box-sizing:border-box;">
        <div id="calc-modal-panel" class="modal" style="background:#fff;opacity:1;position:fixed;left:calc(50% - 380px);top:80px;width:min(920px,92vw);height:min(78vh,760px);max-width:none;resize:both;overflow:auto;box-shadow:0 12px 32px rgba(0,0,0,.35);border-radius:12px;padding:18px 20px;font-family:Arial,sans-serif;color:#1f2937;">
            <div id="calc-modal-handle" style="cursor:move;padding:10px 12px;margin:-18px -20px 14px -20px;background:#f3f4f6;border-bottom:1px solid #e5e7eb;font-weight:700;border-radius:12px 12px 0 0;">Kalkulation / Marge</div>
            <h3>Kalkulation / Marge</h3>
            <p class="hint">EK je Position eingeben. Die Marge aktualisiert sich live.</p>
            <div style="max-height:50vh; overflow:auto; border:1px solid #e5e7eb; border-radius:10px;">
                <table class="data-table" id="calc-table" style="margin:0; width:100%; border-collapse:separate; border-spacing:0;">
                    <thead><tr><th style="position:sticky;top:0;background:#f8fafc;">Pos.</th><th style="position:sticky;top:0;background:#f8fafc;">Beschreibung</th><th style="position:sticky;top:0;background:#f8fafc;">Verkauf</th><th style="position:sticky;top:0;background:#f8fafc;">EK</th><th style="position:sticky;top:0;background:#f8fafc;">Marge</th><th style="position:sticky;top:0;background:#f8fafc;">Marge %</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
            <div style="display:grid;grid-template-columns:repeat(4,minmax(120px,1fr));gap:12px;margin-top:12px;">
                <div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:10px;"><strong>Verkauf gesamt</strong><div id="calc-sales" style="margin-top:4px;font-weight:700;">0,00 €</div></div>
                <div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:10px;"><strong>EK gesamt</strong><div id="calc-cost" style="margin-top:4px;font-weight:700;">0,00 €</div></div>
                <div style="background:#ecfdf5;border:1px solid #bbf7d0;border-radius:10px;padding:10px;"><strong>Marge gesamt</strong><div id="calc-margin" style="margin-top:4px;font-weight:700;color:#065f46;">0,00 €</div></div>
                <div style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px;padding:10px;"><strong>Marge %</strong><div id="calc-margin-pct" style="margin-top:4px;font-weight:700;color:#3730a3;">0,00 %</div></div>
            </div>
            <div class="modal-actions"><button type="button" class="btn btn-secondary" onclick="closeCalcModal()">Schließen</button></div>
        </div>
    </div>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
    <script>
        const calcItems = <?php echo json_encode(array_values(array_map(function($it){
            return ['position'=>$it['position'] ?? '', 'description'=>$it['description'] ?? '', 'sales'=>(float)($it['total_price'] ?? 0)];
        }, $items)), JSON_UNESCAPED_UNICODE); ?>;
        function fmtEUR(v){ return Number(v||0).toLocaleString('de-DE',{minimumFractionDigits:2,maximumFractionDigits:2}) + ' €'; }
        function fmtPct(v){ return Number(v||0).toLocaleString('de-DE',{minimumFractionDigits:2,maximumFractionDigits:2}) + ' %'; }
        let calcModalDragReady = false;
        function makeCalcModalInteractive(){
            if (calcModalDragReady) return;
            const panel = document.getElementById('calc-modal-panel');
            const handle = document.getElementById('calc-modal-handle');
            if (!panel || !handle) return;
            let startX = 0, startY = 0, startLeft = 0, startTop = 0, dragging = false;
            handle.addEventListener('mousedown', (e) => {
                dragging = true;
                startX = e.clientX; startY = e.clientY;
                startLeft = panel.offsetLeft; startTop = panel.offsetTop;
                document.body.style.userSelect = 'none';
            });
            document.addEventListener('mousemove', (e) => {
                if (!dragging) return;
                panel.style.left = `${Math.max(24, startLeft + (e.clientX - startX))}px`;
                panel.style.top = `${Math.max(24, startTop + (e.clientY - startY))}px`;
            });
            document.addEventListener('mouseup', () => { dragging = false; document.body.style.userSelect = ''; });
            calcModalDragReady = true;
        }
        function openCalcModal(){ const m=document.getElementById('calc-modal'); m.style.display='flex'; makeCalcModalInteractive(); renderCalcRows(); recalcTotals(); }
        function closeCalcModal(){ document.getElementById('calc-modal').style.display='none'; }
        function renderCalcRows(){
            const tb = document.querySelector('#calc-table tbody'); tb.innerHTML = '';
            calcItems.forEach((it, idx) => {
                const tr = document.createElement('tr');
                tr.style.background = idx % 2 ? '#fafafa' : '#ffffff';
                tr.innerHTML = `<td style="padding:8px;">${it.position ?? ''}</td><td style="padding:8px;">${(it.description||'').replace(/</g,'&lt;')}</td><td style="padding:8px;">${fmtEUR(it.sales)}</td><td style="padding:8px;"><input type="number" step="0.01" min="0" value="0" data-idx="${idx}" class="calc-cost-input" style="width:120px;padding:6px 8px;border:1px solid #d1d5db;border-radius:8px;"></td><td id="calc-m-${idx}">0,00 €</td><td id="calc-p-${idx}">0,00 %</td>`;
                tb.appendChild(tr);
            });
            tb.querySelectorAll('.calc-cost-input').forEach(i => i.addEventListener('input', recalcTotals));
        }
        function recalcTotals(){
            let s=0,c=0; document.querySelectorAll('.calc-cost-input').forEach(inp => {
                const idx = Number(inp.dataset.idx), sales = Number(calcItems[idx]?.sales || 0), cost = Number(inp.value || 0), m = sales-cost, p = sales>0?(m/sales)*100:0;
                const mEl=document.getElementById(`calc-m-${idx}`), pEl=document.getElementById(`calc-p-${idx}`);
                if(mEl) mEl.textContent=fmtEUR(m); if(pEl) pEl.textContent=fmtPct(p);
                s += sales; c += cost;
            });
            const m=s-c, p=s>0?(m/s)*100:0;
            document.getElementById('calc-sales').textContent = fmtEUR(s);
            document.getElementById('calc-cost').textContent = fmtEUR(c);
            document.getElementById('calc-margin').textContent = fmtEUR(m);
            document.getElementById('calc-margin-pct').textContent = fmtPct(p);
        }
    </script>
</body>
</html>


