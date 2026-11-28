<?php
/**
 * Auftrag Detailansicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/order.class.php';
require_once __DIR__ . '/../../modules/invoices/invoice.class.php';
require_once __DIR__ . '/../../modules/purchase_orders/purchase_order.class.php';

initDatabase();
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

$items = Order::getItems($orderId);
$liveReservationSync = Order::syncReservationsForOrder((int)$orderId);
$statusLabels = ['draft' => 'Entwurf', 'confirmed' => 'Beauftragt', 'in_progress' => 'In Ausführung', 'completed' => 'Abgeschlossen', 'cancelled' => 'Storniert'];
$stockShortages = $_SESSION['order_shortages_' . (int)$orderId] ?? ($liveReservationSync['shortages'] ?? []);
if (isset($_SESSION['order_shortages_' . (int)$orderId])) {
    unset($_SESSION['order_shortages_' . (int)$orderId]);
}
$hasUnorderedShortages = false;
if (!empty($stockShortages)) {
    foreach ($stockShortages as $s) {
        $oid = (int)($s['order_item_id'] ?? 0);
        if ($oid <= 0) {
            $hasUnorderedShortages = true;
            break;
        }
        foreach ($items as $it) {
            if ((int)($it['id'] ?? 0) === $oid) {
                if (($it['procurement_status'] ?? '') !== 'ordered') {
                    $hasUnorderedShortages = true;
                }
                break;
            }
        }
        if ($hasUnorderedShortages) {
            break;
        }
    }
}

// Bereits erstellte Rechnungen laden
$invoiceInfo = Invoice::getInvoicesByOrder($orderId);
$invoices = $invoiceInfo['invoices'];
$totalInvoiced = $invoiceInfo['total_invoiced'];
$remainingAmount = $order['total_amount'] - $totalInvoiced;
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Auftrag <?php echo htmlspecialchars($order['order_number']); ?> - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Auftrag <?php echo htmlspecialchars($order['order_number']); ?></h1>
            <div class="page-actions">
                <button type="button" class="btn btn-info" onclick="openCalcModal()">🧮 Kalkulation</button>
                <a href="../documents/pdf.php?type=order&id=<?php echo $orderId; ?>" class="<?php echo ui_action_btn_class('preview', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('preview'); ?></a>
                <a href="../documents/pdf.php?type=order&id=<?php echo $orderId; ?>" class="<?php echo ui_action_btn_class('pdf', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
                <a href="form.php?id=<?php echo $orderId; ?>" class="<?php echo ui_action_btn_class('edit', false); ?>"><?php echo ui_action_btn('edit'); ?></a>
                <a href="../delivery_notes/create_from_order.php?order_id=<?php echo $orderId; ?>" class="btn btn-success">🚛 In Lieferschein umwandeln</a>
                <a href="convert.php?id=<?php echo $orderId; ?>" class="btn btn-success">💶 In Rechnung umwandeln</a>
                <a href="index.php" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>

        <?php if (!empty($stockShortages)): ?>
            <div class="alert alert-warning">
                <strong>Lagerhinweis:</strong> Für diesen beauftragten Auftrag sind nicht alle Artikel verfügbar.
                <ul style="margin:8px 0 0 18px;">
                    <?php foreach ($stockShortages as $s): ?>
                        <li>
                            <?php echo htmlspecialchars(($s['article_number'] ?? '') . ' ' . ($s['name'] ?? '')); ?>:
                            benötigt <?php echo number_format((float)($s['required_qty'] ?? 0), 2, ',', '.'); ?>,
                            verfügbar <?php echo number_format((float)($s['available_qty'] ?? 0), 2, ',', '.'); ?>,
                            fehlt <?php echo number_format((float)($s['missing_qty'] ?? 0), 2, ',', '.'); ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div style="margin-top:10px;">
                    <div style="margin-bottom:8px;">Sollen die fehlenden Artikel jetzt bestellt und als Bestellvorschlag angelegt werden?</div>
                    <a class="btn btn-sm btn-warning" href="create_reorder_suggestion.php?id=<?php echo (int)$orderId; ?>" onclick="return confirm('Fehlmengen jetzt als Bestellvorschlag anlegen?');">Bestellvorschlag aus Fehlmengen erstellen</a>
                    <a class="btn btn-sm btn-secondary" href="../delivery_notes/create_from_order.php?order_id=<?php echo (int)$orderId; ?>&ignore_shortage=1" onclick="return confirm('Ohne Bestellvorschlag fortfahren und nur lagernde Positionen liefern?');">Fehlmengen ignorieren (vorerst)</a>
                </div>
            </div>
        <?php endif; ?>
        
        <div class="detail-grid">
            <div class="detail-card">
                <h3>Basisdaten</h3>
                <table class="detail-table">
                    <tr><th>Auftragsnummer:</th><td><?php echo htmlspecialchars($order['order_number']); ?></td></tr>
                    <tr><th>Status:</th><td><span class="status-badge status-<?php echo $order['status']; ?>"><?php echo $statusLabels[$order['status']] ?? $order['status']; ?></span></td></tr>
                    <tr><th>Auftragsdatum:</th><td><?php echo $order['order_date'] ? date('d.m.Y', strtotime($order['order_date'])) : '-'; ?></td></tr>
                    <tr><th>Lieferdatum:</th><td><?php echo $order['delivery_date'] ? date('d.m.Y', strtotime($order['delivery_date'])) : '-'; ?></td></tr>
                </table>
            </div>
            
            <div class="detail-card">
                <h3>Kunde</h3>
                <p>
                    <?php if ($order['company_name']): ?>
                        <strong><?php echo htmlspecialchars($order['company_name']); ?></strong><br>
                    <?php endif; ?>
                    <?php echo htmlspecialchars($order['first_name'] . ' ' . $order['last_name']); ?><br>
                    <?php echo htmlspecialchars($order['street']); ?><br>
                    <?php echo htmlspecialchars($order['zip_code'] . ' ' . $order['city']); ?>
                </p>
            </div>
            
            <div class="detail-card">
                <h3>Summen</h3>
                <table class="detail-table">
                    <tr><th>Zwischensumme:</th><td><?php echo number_format($order['subtotal'], 2, ',', '.'); ?> €</td></tr>
                    <tr><th>MwSt. (<?php echo $order['tax_rate']; ?>%):</th><td><?php echo number_format($order['tax_amount'], 2, ',', '.'); ?> €</td></tr>
                    <tr><th>Gesamtsumme:</th><td style="font-weight: bold;"><?php echo number_format($order['total_amount'], 2, ',', '.'); ?> €</td></tr>
                </table>
            </div>
            
            <div class="detail-card">
                <h3>Rechnungsstatus</h3>
                <table class="detail-table">
                    <tr><th>Bereits berechnet:</th><td><?php echo number_format($totalInvoiced, 2, ',', '.'); ?> €</td></tr>
                    <tr><th>Restbetrag:</th><td style="font-weight: bold; color: <?php echo $remainingAmount > 0 ? 'var(--danger-color)' : 'var(--success-color)'; ?>"><?php echo number_format($remainingAmount, 2, ',', '.'); ?> €</td></tr>
                    <tr><th>Anzahl Rechnungen:</th><td><?php echo count($invoices); ?></td></tr>
                </table>
            </div>
        </div>
        
        <!-- Bereits erstellte Rechnungen -->
        <?php if (!empty($invoices)): ?>
        <div class="detail-card full-width" style="margin-top: 20px;">
            <h3>Erstellte Rechnungen</h3>
            <table class="data-table">
                <thead>
                    <tr><th>Rechnungs-Nr.</th><th>Typ</th><th>Datum</th><th>Betrag</th><th>Status</th><th>Aktionen</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($invoices as $inv): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($inv['invoice_number']); ?></td>
                            <td>
                                <?php 
                                $typeLabels = ['standard' => 'Standard', 'partial' => 'Teilrechnung', 'final' => 'Schlussrechnung'];
                                echo $typeLabels[$inv['invoice_type']] ?? $inv['invoice_type']; 
                                ?>
                            </td>
                            <td><?php echo date('d.m.Y', strtotime($inv['invoice_date'])); ?></td>
                            <td><?php echo number_format($inv['total_amount'], 2, ',', '.'); ?> €</td>
                            <td><span class="status-badge status-<?php echo $inv['status']; ?>"><?php echo $inv['status']; ?></span></td>
                            <td class="actions">
                                <a href="../invoices/view.php?id=<?php echo $inv['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                                <a href="../documents/pdf.php?type=invoice&id=<?php echo $inv['id']; ?>" class="<?php echo ui_action_btn_class('preview'); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('preview'); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        
        <div class="detail-card full-width" style="margin-top: 20px;">
            <h3>Positionen</h3>
            <table class="data-table">
                <thead>
                    <tr><th>Pos.</th><th>Beschreibung</th><th>Menge</th><th>Einheit</th><th>Beschaffung</th><th>Einzelpreis</th><th>Gesamt</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?php echo $item['position']; ?></td>
                            <td><?php echo nl2br(htmlspecialchars($item['description'])); ?></td>
                            <td><?php echo number_format($item['quantity'], 2, ',', '.'); ?></td>
                            <td><?php echo htmlspecialchars($item['unit']); ?></td>
                            <td>
                                <?php
                                $proc = (string)($item['procurement_status'] ?? 'stock_available');
                                $procLabel = [
                                    'stock_available' => 'Auf Lager',
                                    'to_order' => 'Zu bestellen',
                                    'ordered' => 'Bestellt'
                                ][$proc] ?? $proc;
                                echo htmlspecialchars($procLabel);
                                ?>
                            </td>
                            <td><?php echo number_format($item['unit_price'], 2, ',', '.'); ?> €</td>
                            <td><?php echo number_format($item['total_price'], 2, ',', '.'); ?> €</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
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


