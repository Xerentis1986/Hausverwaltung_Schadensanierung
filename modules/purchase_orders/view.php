<?php
/**
 * Bestellung Detailansicht
 * CRM & ERP System - Bestellwesen
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/purchase_order.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}
Auth::requireLogin();

$orderId = $_GET['id'] ?? null;
if (!$orderId) {
    header('Location: index.php?error=Keine Bestell-ID angegeben');
    exit;
}

$order = PurchaseOrder::getById($orderId);
if (!$order) {
    header('Location: index.php?error=Bestellung nicht gefunden');
    exit;
}

$items = PurchaseOrder::getItems($orderId);

// Wareneingang verarbeiten
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'receive') {
    $receivedItems = [];
    foreach ($_POST['received'] as $itemId => $qty) {
        if ($qty > 0) {
            $receivedItems[$itemId] = floatval($qty);
        }
    }
    
    if (!empty($receivedItems)) {
        $result = PurchaseOrder::receiveGoods($orderId, $receivedItems, $_SESSION['user_id']);
        if ($result['success']) {
            header('Location: view.php?id=' . $orderId . '&success=' . urlencode($result['message']));
            exit;
        } else {
            $error = $result['message'];
        }
    }
}

$isSuggestion = !empty($order['is_reorder_suggestion']);
$pageTitle = $isSuggestion ? 'Bestellvorschlag' : 'Bestellung';
$success = $_GET['success'] ?? '';
$deleteConfirm = $isSuggestion
    ? 'Bestellvorschlag wirklich löschen?'
    : (($order['status'] ?? '') !== 'draft'
        ? 'Bestellung wirklich löschen? Bereits gebuchte Wareneingänge werden am Lager korrigiert.'
        : 'Bestellung wirklich löschen?');

$statusLabels = [
    'draft' => 'Entwurf',
    'sent' => 'Versendet',
    'confirmed' => 'Bestätigt',
    'partial' => 'Teilweise geliefert',
    'received' => 'Vollständig geliefert',
    'cancelled' => 'Storniert'
];

$statusClasses = [
    'draft' => 'badge-secondary',
    'sent' => 'badge-info',
    'confirmed' => 'badge-primary',
    'partial' => 'badge-warning',
    'received' => 'badge-success',
    'cancelled' => 'badge-danger'
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> <?php echo htmlspecialchars($order['order_number']); ?> - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .order-header {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .supplier-info {
            background: white;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
        }
        .receive-form {
            background: #e8f5e9;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo htmlspecialchars($pageTitle); ?> <?php echo htmlspecialchars($order['order_number']); ?></h1>
            <div class="page-actions">
                <button type="button" class="btn btn-info" onclick="openCalcModal()">🧮 Kalkulation</button>
                <?php if (!$isSuggestion): ?>
                <a href="../documents/pdf.php?type=purchase_order&amp;id=<?php echo (int)$order['id']; ?>" class="<?php echo ui_action_btn_class('pdf', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
                <?php endif; ?>
                <?php if ($order['status'] === 'draft'): ?>
                    <a href="form.php?id=<?php echo $order['id']; ?>" class="<?php echo ui_action_btn_class('edit', false); ?>"><?php echo ui_action_btn('edit'); ?></a>
                    <?php if ($isSuggestion): ?>
                        <a href="convert_suggestion.php?id=<?php echo $order['id']; ?>" class="btn btn-success" onclick="return confirm('In Bestellung umwandeln?');">✓ In Bestellung umwandeln</a>
                    <?php endif; ?>
                <?php endif; ?>
                <a href="delete.php?id=<?php echo (int)$order['id']; ?>" class="btn btn-danger" onclick="return confirm('<?php echo htmlspecialchars($deleteConfirm, ENT_QUOTES, 'UTF-8'); ?>');"><?php echo ui_action_btn('delete'); ?></a>
                <a href="<?php echo $isSuggestion ? 'index.php?suggestion=1' . (($order['suggestion_kind'] ?? '') === 'sales_order' ? '&amp;suggestion_kind=sales_order' : '') : 'index.php'; ?>" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if (!empty($error)): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <div class="order-header">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                <div class="supplier-info">
                    <h3>Lieferant</h3>
                    <p><strong><?php echo htmlspecialchars($order['supplier_name']); ?></strong></p>
                    <?php if ($order['supplier_street']): ?>
                        <p><?php echo htmlspecialchars($order['supplier_street']); ?><br>
                        <?php echo htmlspecialchars(($order['supplier_zip'] ?? '') . ' ' . ($order['supplier_city'] ?? '')); ?></p>
                    <?php endif; ?>
                    <?php if ($order['supplier_email']): ?>
                        <p>📧 <?php echo htmlspecialchars($order['supplier_email']); ?></p>
                    <?php endif; ?>
                </div>
                
                <div class="supplier-info">
                    <h3>Bestelldetails</h3>
                    <p><strong>Status:</strong> <span class="badge <?php echo $statusClasses[$order['status']] ?? 'badge-secondary'; ?>"><?php echo $statusLabels[$order['status']] ?? $order['status']; ?></span></p>
                    <p><strong>Bestelldatum:</strong> <?php echo $order['order_date'] ? date('d.m.Y', strtotime($order['order_date'])) : '-'; ?></p>
                    <p><strong>Erwartete Lieferung:</strong> <?php echo $order['expected_delivery'] ? date('d.m.Y', strtotime($order['expected_delivery'])) : '-'; ?></p>
                    <?php if ($order['actual_delivery']): ?>
                        <p><strong>Tatsächliche Lieferung:</strong> <?php echo date('d.m.Y', strtotime($order['actual_delivery'])); ?></p>
                    <?php endif; ?>
                    <?php if ($order['project_name']): ?>
                        <p><strong>Projekt:</strong> <?php echo htmlspecialchars($order['project_name']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($order['sales_order_number'])): ?>
                        <p><strong>Kundenauftrag:</strong>
                            <a href="../orders/view.php?id=<?php echo (int)($order['sales_order_id'] ?? 0); ?>"><?php echo htmlspecialchars($order['sales_order_number']); ?></a>
                        </p>
                    <?php endif; ?>
                    <?php if (!empty($order['is_reorder_suggestion'])): ?>
                        <p><span class="badge badge-warning">Bestellvorschlag<?php echo ($order['suggestion_kind'] ?? '') === 'sales_order' ? ' (aus Auftrag)' : ''; ?></span></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Positionen -->
        <div class="form-section">
            <h3>Bestellpositionen</h3>
            <div class="data-table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Pos.</th>
                            <th>Artikel</th>
                            <th>Beschreibung</th>
                            <th class="text-right">Bestellt</th>
                            <th class="text-right">Geliefert</th>
                            <th class="text-right">Offen</th>
                            <th class="text-right">Einheit</th>
                            <th class="text-right">Preis</th>
                            <th class="text-right">Gesamt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): 
                            $open = $item['quantity'] - $item['received_quantity'];
                        ?>
                            <tr>
                                <td><?php echo $item['position']; ?></td>
                                <td><?php echo htmlspecialchars($item['article_name'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($item['description']); ?></td>
                                <td class="text-right"><?php echo number_format($item['quantity'], 2, ',', '.'); ?></td>
                                <td class="text-right"><?php echo number_format($item['received_quantity'], 2, ',', '.'); ?></td>
                                <td class="text-right <?php echo $open > 0 ? 'text-warning' : 'text-success'; ?>">
                                    <?php echo number_format($open, 2, ',', '.'); ?>
                                </td>
                                <td class="text-right"><?php echo htmlspecialchars($item['unit']); ?></td>
                                <td class="text-right"><?php echo number_format($item['unit_price'], 2, ',', '.'); ?> €</td>
                                <td class="text-right"><?php echo number_format($item['total_price'], 2, ',', '.'); ?> €</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="8" class="text-right"><strong>Zwischensumme:</strong></td>
                            <td class="text-right"><strong><?php echo number_format($order['subtotal'], 2, ',', '.'); ?> €</strong></td>
                        </tr>
                        <tr>
                            <td colspan="8" class="text-right">MwSt. (<?php echo $order['tax_rate']; ?>%):</td>
                            <td class="text-right"><?php echo number_format($order['tax_amount'], 2, ',', '.'); ?> €</td>
                        </tr>
                        <tr>
                            <td colspan="8" class="text-right"><strong>Gesamtsumme:</strong></td>
                            <td class="text-right"><strong><?php echo number_format($order['total_amount'], 2, ',', '.'); ?> €</strong></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        
        <!-- Wareneingang -->
        <?php if ($order['status'] !== 'received' && $order['status'] !== 'cancelled'): ?>
            <div class="receive-form">
                <h3>📦 Wareneingang buchen</h3>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="receive">
                    
                    <div class="data-table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Artikel</th>
                                    <th>Beschreibung</th>
                                    <th class="text-right">Bestellt</th>
                                    <th class="text-right">Bereits geliefert</th>
                                    <th class="text-right">Jetzt geliefert</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $item): 
                                    $open = $item['quantity'] - $item['received_quantity'];
                                    if ($open > 0):
                                ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($item['article_name'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($item['description']); ?></td>
                                        <td class="text-right"><?php echo number_format($item['quantity'], 2, ',', '.'); ?></td>
                                        <td class="text-right"><?php echo number_format($item['received_quantity'], 2, ',', '.'); ?></td>
                                        <td class="text-right">
                                            <input type="number" name="received[<?php echo $item['id']; ?>]" 
                                                   value="<?php echo $open; ?>" 
                                                   step="0.01" min="0" max="<?php echo $open; ?>"
                                                   style="width: 100px; text-align: right;">
                                        </td>
                                    </tr>
                                <?php endif; endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="form-actions" style="margin-top: 15px;">
                        <button type="submit" class="btn btn-success">Wareneingang buchen</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
        
        <?php if ($order['notes']): ?>
            <div class="form-section">
                <h3>Notizen</h3>
                <p><?php echo nl2br(htmlspecialchars($order['notes'])); ?></p>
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
                document.getElementById(`calc-m-${idx}`).textContent=fmtEUR(m); document.getElementById(`calc-p-${idx}`).textContent=fmtPct(p);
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
