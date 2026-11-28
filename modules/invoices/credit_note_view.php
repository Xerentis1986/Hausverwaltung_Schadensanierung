<?php
/**
 * Gutschrift anzeigen
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/credit_note.class.php';
require_once __DIR__ . '/../../includes/nav_return.php';
require_once __DIR__ . '/../../includes/document_mail.php';

initDatabase();
Auth::requireLogin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: credit_notes.php');
    exit;
}

$cn = CreditNote::getById($id);
if (!$cn) {
    header('Location: credit_notes.php?error=' . urlencode('Gutschrift nicht gefunden'));
    exit;
}

$items = CreditNote::getItems($id);
$outlineSums = document_line_items_outline_child_sums($items, 'total_price');
$statusLabels = ['draft' => 'Entwurf', 'sent' => 'Versendet', 'refunded' => 'Ausgeglichen'];
$success = $_GET['success'] ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Gutschrift <?php echo htmlspecialchars($cn['credit_note_number']); ?> - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Gutschrift <?php echo htmlspecialchars($cn['credit_note_number']); ?></h1>
            <div class="page-actions">
                <button type="button" class="btn btn-info" onclick="openCalcModal()">🧮 Kalkulation</button>
                <a href="../documents/pdf.php?type=credit_note&id=<?php echo $id; ?>" class="<?php echo ui_action_btn_class('pdf', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
                <?php document_mail_render_send_button('credit_note', $id); ?>
                <a href="<?php echo htmlspecialchars(nav_return_append('view.php?id=' . (int)$cn['invoice_id']), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary">Zur Rechnung</a>
                <a href="<?php echo nav_return_href('credit_notes.php'); ?>" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <div class="detail-grid">
            <div class="detail-card">
                <h3>Daten</h3>
                <table class="detail-table">
                    <tr><th>Nummer:</th><td><?php echo htmlspecialchars($cn['credit_note_number']); ?></td></tr>
                    <tr><th>Status:</th><td><?php echo htmlspecialchars($statusLabels[$cn['status']] ?? $cn['status']); ?></td></tr>
                    <tr><th>Datum:</th><td><?php echo date('d.m.Y', strtotime($cn['credit_date'])); ?></td></tr>
                    <tr><th>Bezug:</th><td>Rechnung <?php echo htmlspecialchars($cn['ref_invoice_number'] ?? ''); ?></td></tr>
                    <tr><th>Projekt:</th><td><?php echo !empty($cn['project_name']) ? htmlspecialchars(trim(($cn['project_number'] ?? '') . ' - ' . $cn['project_name'], ' -')) : '-'; ?></td></tr>
                    <tr><th>Grund:</th><td><?php echo nl2br(htmlspecialchars($cn['reason'] ?? '')); ?></td></tr>
                </table>
            </div>
            <div class="detail-card">
                <h3>Kunde</h3>
                <p>
                    <?php if (!empty($cn['company_name'])): ?>
                        <strong><?php echo htmlspecialchars($cn['company_name']); ?></strong><br>
                    <?php endif; ?>
                    <?php echo htmlspecialchars(trim(($cn['first_name'] ?? '') . ' ' . ($cn['last_name'] ?? ''))); ?><br>
                    <?php echo htmlspecialchars($cn['street'] ?? ''); ?><br>
                    <?php echo htmlspecialchars(trim(($cn['zip_code'] ?? '') . ' ' . ($cn['city'] ?? ''))); ?>
                </p>
            </div>
            <div class="detail-card">
                <h3>Beträge</h3>
                <table class="detail-table">
                    <tr><th>Netto (Pos.):</th><td><?php echo number_format($cn['subtotal'], 2, ',', '.'); ?> €</td></tr>
                    <tr><th>MwSt.:</th><td><?php echo number_format($cn['tax_amount'], 2, ',', '.'); ?> €</td></tr>
                    <tr><th><strong>Gutschrift gesamt</strong>:</th><td><strong><?php echo number_format($cn['total_amount'], 2, ',', '.'); ?> €</strong></td></tr>
                </table>
            </div>
        </div>

        <div class="detail-card full-width" style="margin-top: 20px;">
            <h3>Positionen</h3>
            <table class="data-table">
                <thead>
                    <tr><th>Pos.</th><th>Beschreibung</th><th>Menge</th><th>Einheit</th><th>Einzel</th><th>Gesamt</th></tr>
                </thead>
                <tbody>
                    <?php $commercialPos = 0; ?>
                    <?php foreach ($items as $it): ?>
                        <?php
                        $type = $it['item_type'] ?? 'normal';
                        $isHeading = in_array($type, ['title', 'subtitle', 'header'], true);
                        $isNonPriced = $isHeading || $type === 'info' || $type === 'group';
                        $belongsToOutline = !empty($it['outline_position']) && (int)$it['outline_position'] > 0;
                        if (!$isHeading) {
                            $commercialPos++;
                        }
                        $positionLabel = $isHeading ? '' : (string)$commercialPos;
                        $groupSum = ($type === 'group')
                            ? document_line_items_group_sum_lookup($outlineSums, (int)($it['position'] ?? 0), $isHeading ? 0 : $commercialPos)
                            : 0.0;
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($positionLabel); ?></td>
                            <td>
                                <?php if ($type === 'group'): ?>
                                    <strong><?php echo nl2br(htmlspecialchars($it['description'])); ?></strong>
                                <?php elseif ($isHeading): ?>
                                    <strong><?php echo nl2br(htmlspecialchars($it['description'])); ?></strong>
                                <?php else: ?>
                                    <?php echo nl2br(htmlspecialchars($it['description'])); ?>
                                <?php endif; ?>
                            </td>
                            <?php if ($isNonPriced): ?>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td class="number"><?php echo ($type === 'group') ? number_format($groupSum, 2, ',', '.') . ' €' : '-'; ?></td>
                            <?php else: ?>
                                <td><?php echo number_format((float)$it['quantity'], 2, ',', '.'); ?></td>
                                <td><?php echo htmlspecialchars($it['unit']); ?></td>
                                <td><?php echo number_format((float)$it['unit_price'], 2, ',', '.'); ?> €</td>
                                <td><?php echo $belongsToOutline ? '-' : (number_format((float)$it['total_price'], 2, ',', '.') . ' €'); ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (!empty($cn['notes'])): ?>
            <div class="detail-card full-width" style="margin-top: 20px;">
                <h3>Hinweis</h3>
                <p><?php echo nl2br(htmlspecialchars($cn['notes'])); ?></p>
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
    <?php document_mail_render_assets(); ?>
</body>
</html>
