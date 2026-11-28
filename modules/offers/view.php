<?php
/**
 * Angebot Detailansicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/offer.class.php';
require_once __DIR__ . '/../../includes/nav_return.php';
require_once __DIR__ . '/../../includes/document_mail.php';

initDatabase();
Auth::requireLogin();
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
Sorglos24::denyFieldPrices();

$offerId = $_GET['id'] ?? null;

if (!$offerId) {
    header('Location: index.php?error=Keine Angebots-ID angegeben');
    exit;
}

$offer = Offer::getById($offerId);

if (!$offer) {
    header('Location: index.php?error=Angebot nicht gefunden');
    exit;
}

require_once __DIR__ . '/../../includes/document_items_helpers.php';

$items = Offer::getItems($offerId);
$calcItems = document_items_calc_payload($items);

$outlineSums = document_line_items_outline_child_sums($items, 'total_price');

// Prüfe ob bereits ein Auftrag existiert
$existingOrder = db()->fetchOne("SELECT id, order_number FROM orders WHERE offer_id = ?", [$offerId]);

$statusLabels = [
    'draft' => 'Entwurf',
    'sent' => 'Versendet',
    'accepted' => 'Angenommen',
    'rejected' => 'Abgelehnt',
    'expired' => 'Abgelaufen'
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Angebot <?php echo htmlspecialchars($offer['offer_number']); ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Angebot <?php echo htmlspecialchars($offer['offer_number']); ?></h1>
            <div class="page-actions">
                <?php if ($existingOrder): ?>
                    <a href="<?php echo htmlspecialchars(nav_return_append('../orders/view.php?id=' . (int)$existingOrder['id']), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-info">📋 Zum Auftrag <?php echo htmlspecialchars($existingOrder['order_number']); ?></a>
                <?php elseif ($offer['status'] === 'accepted'): ?>
                    <a href="convert.php?id=<?php echo $offerId; ?>" class="<?php echo ui_action_btn_class('convert', false); ?>" onclick="return confirm('Angebot in Auftrag umwandeln?');"><?php echo ui_action_btn('convert'); ?></a>
                <?php endif; ?>
                <button type="button" class="btn btn-info" onclick="openCalcModal()">🧮 Kalkulation</button>
                <a href="print.php?id=<?php echo (int)$offerId; ?>" class="<?php echo ui_action_btn_class('print', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('print'); ?></a>
                <a href="../documents/pdf.php?type=offer&id=<?php echo (int)$offerId; ?>" class="<?php echo ui_action_btn_class('pdf', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
                <?php document_mail_render_send_button('offer', (int) $offerId); ?>
                <a href="<?php echo htmlspecialchars(nav_return_append('form.php?id=' . (int)$offerId), ENT_QUOTES, 'UTF-8'); ?>" class="<?php echo ui_action_btn_class('edit', false); ?>"><?php echo ui_action_btn('edit'); ?></a>
                <a href="<?php echo nav_return_href('index.php'); ?>" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>
        
        <div class="detail-grid">
            <!-- Basisdaten -->
            <div class="detail-card">
                <h3>Basisdaten</h3>
                <table class="detail-table">
                    <tr>
                        <th>Angebotsnummer:</th>
                        <td><?php echo htmlspecialchars($offer['offer_number']); ?></td>
                    </tr>
                    <tr>
                        <th>Status:</th>
                        <td><span class="status-badge status-<?php echo $offer['status']; ?>"><?php echo $statusLabels[$offer['status']]; ?></span></td>
                    </tr>
                    <tr>
                        <th>Erstellt am:</th>
                        <td><?php echo date('d.m.Y', strtotime($offer['created_at'])); ?></td>
                    </tr>
                    <tr>
                        <th>Gültig bis:</th>
                        <td><?php echo $offer['valid_until'] ? date('d.m.Y', strtotime($offer['valid_until'])) : '-'; ?></td>
                    </tr>
                    <tr>
                        <th>Titel:</th>
                        <td><?php echo htmlspecialchars($offer['title'] ?? '-'); ?></td>
                    </tr>
                </table>
            </div>
            
            <!-- Kunde -->
            <div class="detail-card">
                <h3>Kunde</h3>
                <p>
                    <?php if ($offer['company_name']): ?>
                        <strong><?php echo htmlspecialchars($offer['company_name']); ?></strong><br>
                    <?php endif; ?>
                    <?php echo htmlspecialchars($offer['salutation'] . ' ' . $offer['first_name'] . ' ' . $offer['last_name']); ?><br>
                    <?php echo htmlspecialchars($offer['street']); ?><br>
                    <?php echo htmlspecialchars($offer['zip_code'] . ' ' . $offer['city']); ?><br>
                    <?php echo htmlspecialchars($offer['country']); ?>
                </p>
                <p>
                    E-Mail: <?php echo htmlspecialchars($offer['email'] ?? '-'); ?><br>
                    Telefon: <?php echo htmlspecialchars($offer['phone'] ?? '-'); ?>
                </p>
            </div>
            
            <!-- Summen -->
            <div class="detail-card">
                <h3>Summen</h3>
                <table class="detail-table">
                    <tr>
                        <th>Zwischensumme:</th>
                        <td><?php echo number_format($offer['subtotal'], 2, ',', '.'); ?> €</td>
                    </tr>
                    <?php if ($offer['discount_amount'] > 0): ?>
                        <tr>
                            <th>Rabatt:</th>
                            <td>-<?php echo number_format($offer['discount_amount'], 2, ',', '.'); ?> €</td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <th>MwSt. (<?php echo $offer['tax_rate']; ?>%):</th>
                        <td><?php echo number_format($offer['tax_amount'], 2, ',', '.'); ?> €</td>
                    </tr>
                    <tr>
                        <th>Gesamtsumme:</th>
                        <td style="font-size: 16px; font-weight: bold;"><?php echo number_format($offer['total_amount'], 2, ',', '.'); ?> €</td>
                    </tr>
                </table>
            </div>
        </div>
        
        <!-- Positionen -->
        <div class="detail-card full-width" style="margin-top: 20px;">
            <h3>Positionen</h3>
            <table class="data-table" data-no-enhance="1" data-no-sort="1">
                <thead>
                    <tr>
                        <th>Pos.</th>
                        <th>Art.-Nr.</th>
                        <th>Beschreibung</th>
                        <th>Menge</th>
                        <th>Einheit</th>
                        <th>Einzelpreis</th>
                        <th>Gesamt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $commercialPos = 0; ?>
                    <?php foreach ($items as $item): ?>
                        <?php
                        $type = $item['item_type'] ?? 'normal';
                        $isHeading = in_array($type, ['title', 'subtitle', 'header'], true);
                        $isNonPriced = $isHeading || $type === 'info' || $type === 'group';
                        $belongsToOutline = !empty($item['outline_position']) && (int)$item['outline_position'] > 0;
                        if (!$isHeading) {
                            $commercialPos++;
                        }
                        $positionLabel = $isHeading ? '' : (string)$commercialPos;
                        $groupSum = ($type === 'group')
                            ? document_line_items_group_sum_lookup($outlineSums, (int)($item['position'] ?? 0), $isHeading ? 0 : $commercialPos)
                            : 0.0;
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($positionLabel); ?></td>
                            <td><?php echo ($isNonPriced && $type !== 'normal') ? '' : htmlspecialchars(trim((string)($item['article_number'] ?? ''))); ?></td>
                            <td>
                                <?php if ($type === 'group'): ?>
                                    <strong><?php echo nl2br(htmlspecialchars($item['description'])); ?></strong>
                                <?php elseif ($isHeading): ?>
                                    <strong><?php echo nl2br(htmlspecialchars($item['description'])); ?></strong>
                                <?php else: ?>
                                    <?php echo nl2br(htmlspecialchars($item['description'])); ?>
                                <?php endif; ?>
                            </td>
                            <?php if ($isNonPriced): ?>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td class="number"><?php echo ($type === 'group') ? number_format($groupSum, 2, ',', '.') . ' €' : '-'; ?></td>
                            <?php else: ?>
                                <td><?php echo number_format((float)$item['quantity'], 2, ',', '.'); ?></td>
                                <td><?php echo htmlspecialchars($item['unit']); ?></td>
                                <td><?php echo number_format((float)$item['unit_price'], 2, ',', '.'); ?> €</td>
                                <td><?php echo $belongsToOutline ? '-' : (number_format((float)$item['total_price'], 2, ',', '.') . ' €'); ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Notizen -->
        <?php if ($offer['notes'] || $offer['internal_notes']): ?>
        <div class="detail-grid" style="margin-top: 20px;">
            <?php if ($offer['notes']): ?>
            <div class="detail-card">
                <h3>Öffentliche Notizen</h3>
                <p><?php echo nl2br(htmlspecialchars($offer['notes'])); ?></p>
            </div>
            <?php endif; ?>
            
            <?php if ($offer['internal_notes']): ?>
            <div class="detail-card">
                <h3>Interne Notizen</h3>
                <p><?php echo nl2br(htmlspecialchars($offer['internal_notes'])); ?></p>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </main>
    <div id="calc-modal" class="modal-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.72);z-index:3000;align-items:center;justify-content:center;padding:24px;box-sizing:border-box;">
        <div id="calc-modal-panel" class="modal" style="background:#fff;opacity:1;position:fixed;left:calc(50% - 380px);top:80px;width:min(920px,92vw);height:min(78vh,760px);max-width:none;resize:both;overflow:auto;box-shadow:0 12px 32px rgba(0,0,0,.35);border-radius:12px;padding:18px 20px;font-family:Arial,sans-serif;color:#1f2937;">
            <div id="calc-modal-handle" style="cursor:move;padding:10px 12px;margin:-18px -20px 14px -20px;background:#f3f4f6;border-bottom:1px solid #e5e7eb;font-weight:700;border-radius:12px 12px 0 0;">Kalkulation / Marge</div>
            <h3>Kalkulation / Marge</h3>
            <p class="hint">EK aus Artikelstamm (EK × Menge), manuell anpassbar.</p>
            <div style="max-height:50vh; overflow:auto; border:1px solid #e5e7eb; border-radius:10px;">
                <table class="data-table" id="calc-table" style="margin:0; width:100%; border-collapse:separate; border-spacing:0;">
                    <thead>
                        <tr><th style="position:sticky;top:0;background:#f8fafc;">Pos.</th><th style="position:sticky;top:0;background:#f8fafc;">Beschreibung</th><th style="position:sticky;top:0;background:#f8fafc;">Verkauf</th><th style="position:sticky;top:0;background:#f8fafc;">EK</th><th style="position:sticky;top:0;background:#f8fafc;">Marge</th><th style="position:sticky;top:0;background:#f8fafc;">Marge %</th></tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <div style="display:grid;grid-template-columns:repeat(4,minmax(120px,1fr));gap:12px;margin-top:12px;">
                <div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:10px;"><strong>Verkauf gesamt</strong><div id="calc-sales" style="margin-top:4px;font-weight:700;">0,00 €</div></div>
                <div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:10px;"><strong>EK gesamt</strong><div id="calc-cost" style="margin-top:4px;font-weight:700;">0,00 €</div></div>
                <div style="background:#ecfdf5;border:1px solid #bbf7d0;border-radius:10px;padding:10px;"><strong>Marge gesamt</strong><div id="calc-margin" style="margin-top:4px;font-weight:700;color:#065f46;">0,00 €</div></div>
                <div style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px;padding:10px;"><strong>Marge %</strong><div id="calc-margin-pct" style="margin-top:4px;font-weight:700;color:#3730a3;">0,00 %</div></div>
            </div>
            <div id="calc-offer-subtotal-hint" class="hint calc-hint" style="margin-top:10px;"></div>
            <div class="modal-actions">
                <?php include __DIR__ . '/../../templates/partials/calc_modal_actions.php'; ?>
            </div>
        </div>
    </div>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
    <script>window.CalcModalConfig = { articlePurchasePricesEndpoint: 'article_purchase_prices.php', offerSubtotal: <?php echo json_encode((float)($offer['subtotal'] ?? 0)); ?> };</script>
    <script src="../../assets/js/calc_modal.js?v=20260715c"></script>
    <script>
        const calcItems = <?php echo json_encode($calcItems, JSON_UNESCAPED_UNICODE); ?>;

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
        function openCalcModal(){ const m=document.getElementById('calc-modal'); m.style.display='flex'; makeCalcModalInteractive(); renderCalcRows(); recalcTotals(); if (window.bindCalcLoadButton) window.bindCalcLoadButton(); }
        function closeCalcModal(){ document.getElementById('calc-modal').style.display='none'; }
        function renderCalcRows(){
            const tb = document.querySelector('#calc-table tbody');
            tb.innerHTML = '';
            calcItems.forEach((it, idx) => {
                const tr = document.createElement('tr');
                tr.style.background = idx % 2 ? '#fafafa' : '#ffffff';
                tr.innerHTML = `<td style="padding:8px;">${it.position ?? ''}</td><td style="padding:8px;">${(it.description||'').replace(/</g,'&lt;')}</td><td style="padding:8px;">${fmtEUR(it.sales)}</td>
                    <td style="padding:8px;"><input type="number" step="0.01" min="0" value="${Number(it.cost || 0)}" data-idx="${idx}" class="calc-cost-input" style="width:120px;padding:6px 8px;border:1px solid #d1d5db;border-radius:8px;"></td>
                    <td id="calc-m-${idx}">0,00 €</td><td id="calc-p-${idx}">0,00 %</td>`;
                tb.appendChild(tr);
            });
            tb.querySelectorAll('.calc-cost-input').forEach(i => i.addEventListener('input', recalcTotals));
        }
        function recalcTotals(){
            let s=0,c=0;
            document.querySelectorAll('.calc-cost-input').forEach(inp => {
                const idx = Number(inp.dataset.idx);
                const sales = Number(calcItems[idx]?.sales || 0);
                const cost = Number(inp.value || 0);
                const margin = sales - cost;
                const pct = sales > 0 ? (margin / sales) * 100 : 0;
                const mEl = document.getElementById(`calc-m-${idx}`);
                const pEl = document.getElementById(`calc-p-${idx}`);
                if (mEl) mEl.textContent = fmtEUR(margin);
                if (pEl) pEl.textContent = fmtPct(pct);
                s += sales; c += cost;
            });
            const m = s - c;
            const p = s > 0 ? (m / s) * 100 : 0;
            document.getElementById('calc-sales').textContent = fmtEUR(s);
            document.getElementById('calc-cost').textContent = fmtEUR(c);
            document.getElementById('calc-margin').textContent = fmtEUR(m);
            document.getElementById('calc-margin-pct').textContent = fmtPct(p);

            const cfg = window.CalcModalConfig || {};
            const offerSubtotal = parseFloat(cfg.offerSubtotal) || 0;
            const hint = document.getElementById('calc-offer-subtotal-hint');
            if (hint) {
                if (offerSubtotal > 0) {
                    const diff = Math.abs(s - offerSubtotal);
                    if (diff <= 0.02) {
                        hint.textContent = 'Entspricht Nettosumme (Normalpositionen): ' + fmtEUR(offerSubtotal);
                        hint.className = 'hint calc-hint ok';
                    } else {
                        hint.textContent = 'Nettosumme (Normalpositionen): ' + fmtEUR(offerSubtotal)
                            + ' – Kalkulation weicht ab';
                        hint.className = 'hint calc-hint warn';
                    }
                } else {
                    hint.textContent = 'Nur Normalpositionen in der Summe (Alternativ/Optional ausgeschlossen).';
                    hint.className = 'hint calc-hint';
                }
            }
        }
    </script>
    <?php document_mail_render_assets(); ?>
</body>
</html>


