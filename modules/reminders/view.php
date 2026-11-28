<?php
/**
 * Mahnung Detailansicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/reminder.class.php';
require_once __DIR__ . '/../../includes/nav_return.php';
require_once __DIR__ . '/../../includes/document_mail.php';

initDatabase();
Auth::requireLogin();

$reminderId = $_GET['id'] ?? null;

if (!$reminderId) {
    header('Location: index.php?error=Keine Mahnungs-ID');
    exit;
}

$reminder = Reminder::getById($reminderId);
if (!$reminder) {
    header('Location: index.php?error=Mahnung nicht gefunden');
    exit;
}

$levelNames = [1 => 'Erste Mahnung', 2 => 'Zweite Mahnung', 3 => 'Dritte Mahnung', 4 => 'Inkasso'];
$statusLabels = ['sent' => 'Versendet', 'paid' => 'Bezahlt', 'escalated' => 'Inkasso'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Mahnung <?php echo htmlspecialchars($reminder['reminder_number']); ?> - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Mahnung <?php echo htmlspecialchars($reminder['reminder_number']); ?></h1>
            <div class="page-actions">
                <button type="button" class="btn btn-info" onclick="openCalcModal()">🧮 Kalkulation</button>
                <a href="print.php?id=<?php echo (int)$reminderId; ?>" class="<?php echo ui_action_btn_class('print', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('print'); ?></a>
                <a href="../documents/pdf.php?type=reminder&id=<?php echo (int)$reminderId; ?>" class="<?php echo ui_action_btn_class('pdf', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
                <?php document_mail_render_send_button('reminder', (int) $reminderId); ?>
                <?php if (($reminder['status'] ?? '') === 'sent' && (int)($reminder['reminder_level'] ?? 0) < 4): ?>
                    <a href="escalate.php?id=<?php echo $reminderId; ?>" class="btn btn-danger" onclick="return confirm('Diese Mahnung in die nächste Stufe umwandeln?');">⚠ In Inkasso umwandeln</a>
                <?php endif; ?>
                <a href="<?php echo nav_return_href('index.php'); ?>" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>
        
        <div class="detail-grid">
            <div class="detail-card">
                <h3>Mahnungsdetails</h3>
                <table class="detail-table">
                    <tr><th>Mahnungsnummer:</th><td><?php echo htmlspecialchars($reminder['reminder_number']); ?></td></tr>
                    <tr><th>Stufe:</th><td><?php echo $levelNames[$reminder['reminder_level']] ?? $reminder['reminder_level'] . '. Mahnung'; ?></td></tr>
                    <tr><th>Status:</th><td><span class="status-badge status-<?php echo $reminder['status']; ?>"><?php echo $statusLabels[$reminder['status']] ?? $reminder['status']; ?></span></td></tr>
                    <tr><th>Mahndatum:</th><td><?php echo date('d.m.Y', strtotime($reminder['reminder_date'])); ?></td></tr>
                </table>
            </div>
            
            <div class="detail-card">
                <h3>Rechnungsinformationen</h3>
                <table class="detail-table">
                    <tr><th>Rechnungsnummer:</th><td><?php echo htmlspecialchars($reminder['invoice_number']); ?></td></tr>
                    <tr><th>Kunde:</th><td><?php echo htmlspecialchars($reminder['company_name'] ?? trim($reminder['first_name'] . ' ' . $reminder['last_name'])); ?></td></tr>
                    <tr><th>Ursprünglicher Betrag:</th><td><?php echo number_format($reminder['total_amount'] - $reminder['reminder_fee'] - $reminder['interest_amount'], 2, ',', '.'); ?> €</td></tr>
                </table>
            </div>
            
            <div class="detail-card">
                <h3>Mahngebühren</h3>
                <table class="detail-table">
                    <tr><th>Mahngebühr:</th><td><?php echo number_format($reminder['reminder_fee'], 2, ',', '.'); ?> €</td></tr>
                    <tr><th>Verzugszinsen:</th><td><?php echo number_format($reminder['interest_amount'], 2, ',', '.'); ?> €</td></tr>
                    <tr><th>Gesamtsumme:</th><td style="font-weight: bold;"><?php echo number_format($reminder['total_amount'], 2, ',', '.'); ?> €</td></tr>
                </table>
            </div>
        </div>
    </main>
    <div id="calc-modal" class="modal-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.72);z-index:3000;align-items:center;justify-content:center;padding:24px;box-sizing:border-box;">
        <div id="calc-modal-panel" class="modal" style="background:#fff;opacity:1;position:fixed;left:calc(50% - 320px);top:80px;width:min(760px,92vw);height:min(60vh,520px);max-width:none;resize:both;overflow:auto;box-shadow:0 12px 32px rgba(0,0,0,.35);border-radius:12px;padding:18px 20px;font-family:Arial,sans-serif;color:#1f2937;">
            <div id="calc-modal-handle" style="cursor:move;padding:10px 12px;margin:-18px -20px 14px -20px;background:#f3f4f6;border-bottom:1px solid #e5e7eb;font-weight:700;border-radius:12px 12px 0 0;">Kalkulation / Marge</div>
            <h3>Kalkulation / Marge</h3>
            <p class="hint">Für Mahnungen wird die Gesamtsumme als Verkauf verwendet.</p>
            <table class="data-table" style="margin-top:8px;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;">
                <thead><tr><th style="background:#f8fafc;">Verkauf gesamt</th><th style="background:#f8fafc;">EK gesamt</th><th style="background:#f8fafc;">Marge</th><th style="background:#f8fafc;">Marge %</th></tr></thead>
                <tbody>
                    <tr>
                        <td id="calc-sales" style="padding:10px;font-weight:700;"><?php echo number_format((float)$reminder['total_amount'], 2, ',', '.'); ?> €</td>
                        <td style="padding:10px;"><input id="calc-cost-input" type="number" step="0.01" min="0" value="0" style="width:140px;padding:6px 8px;border:1px solid #d1d5db;border-radius:8px;"></td>
                        <td id="calc-margin" style="padding:10px;font-weight:700;color:#065f46;">0,00 €</td>
                        <td id="calc-pct" style="padding:10px;font-weight:700;color:#3730a3;">0,00 %</td>
                    </tr>
                </tbody>
            </table>
            <div class="modal-actions"><button type="button" class="btn btn-secondary" onclick="closeCalcModal()">Schließen</button></div>
        </div>
    </div>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
    <script>
        const calcSales = <?php echo (float)$reminder['total_amount']; ?>;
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
        function openCalcModal(){ const m=document.getElementById('calc-modal'); m.style.display='flex'; makeCalcModalInteractive(); recalcCalc(); }
        function closeCalcModal(){ document.getElementById('calc-modal').style.display='none'; }
        function recalcCalc(){
            const cost = Number(document.getElementById('calc-cost-input').value || 0);
            const margin = calcSales - cost;
            const pct = calcSales > 0 ? (margin / calcSales) * 100 : 0;
            document.getElementById('calc-margin').textContent = fmtEUR(margin);
            document.getElementById('calc-pct').textContent = fmtPct(pct);
        }
        document.getElementById('calc-cost-input').addEventListener('input', recalcCalc);
    </script>
    <?php document_mail_render_assets(); ?>
</body>
</html>


