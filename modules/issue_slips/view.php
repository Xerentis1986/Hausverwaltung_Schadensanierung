<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/issue_slip.class.php';

initDatabase();
Auth::requireLogin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: ../delivery_notes/index.php?error=Ungültiger Ausfolgeschein');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['release'])) {
        IssueSlip::setReleased($id);
    }
    if (isset($_POST['save_signature'])) {
        IssueSlip::saveSignature($id, $_POST['signature_name'] ?? '', $_POST['signature_data'] ?? '');
    }
    header('Location: view.php?id=' . $id . '&success=Gespeichert');
    exit;
}

$slip = IssueSlip::getById($id);
if (!$slip) {
    header('Location: ../delivery_notes/index.php?error=Ausfolgeschein nicht gefunden');
    exit;
}
$items = IssueSlip::getItems($id);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Ausfolgeschein <?php echo htmlspecialchars($slip['issue_slip_number']); ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        #sig-pad{border:1px solid #cbd5e1;border-radius:8px;width:100%;max-width:680px;height:180px;touch-action:none;}
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <?php if (!empty($_GET['error'])): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars((string)$_GET['error']); ?></div>
    <?php endif; ?>
    <?php if (!empty($_GET['success'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars((string)$_GET['success']); ?></div>
    <?php endif; ?>

    <div class="page-header">
        <h1>Ausfolgeschein <?php echo htmlspecialchars($slip['issue_slip_number']); ?></h1>
        <div class="page-actions">
            <a href="../documents/pdf.php?type=issue_slip&id=<?php echo (int)$id; ?>" class="<?php echo ui_action_btn_class('preview', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('preview'); ?></a>
            <a href="form.php?id=<?php echo (int)$id; ?>" class="<?php echo ui_action_btn_class('edit', false); ?>"><?php echo ui_action_btn('edit'); ?></a>
            <a href="delete.php?id=<?php echo (int)$id; ?>" class="<?php echo ui_action_btn_class('delete', false); ?>" onclick="return confirm('Ausfolgeschein wirklich löschen?');"><?php echo ui_action_btn('delete'); ?></a>
            <a href="../delivery_notes/view.php?id=<?php echo (int)($slip['delivery_note_id'] ?? 0); ?>" class="btn btn-secondary">← Zum Lieferschein</a>
        </div>
    </div>

    <div class="detail-grid">
        <div class="detail-card">
            <h3>Stammdaten</h3>
            <table class="detail-table">
                <tr><th>Status:</th><td><?php echo htmlspecialchars($slip['status']); ?></td></tr>
                <tr><th>Projekt:</th><td><?php echo htmlspecialchars($slip['project_name'] ?? '-'); ?></td></tr>
                <tr><th>Kunde:</th><td><?php echo htmlspecialchars($slip['company_name'] ?? '-'); ?></td></tr>
            </table>
        </div>
        <div class="detail-card">
            <h3>Unterschrift</h3>
            <form method="post" id="sig-form">
                <div class="form-group">
                    <label>Name</label>
                    <input type="text" name="signature_name" value="<?php echo htmlspecialchars($slip['signature_name'] ?? ''); ?>">
                </div>
                <canvas id="sig-pad" width="680" height="180"></canvas>
                <input type="hidden" name="signature_data" id="signature_data" value="<?php echo htmlspecialchars($slip['signature_data'] ?? ''); ?>">
                <div style="margin-top:8px;display:flex;gap:8px;">
                    <button type="button" class="btn btn-secondary" id="sig-clear">Leeren</button>
                    <button type="submit" class="btn btn-primary" name="save_signature" value="1">Signatur speichern</button>
                </div>
            </form>
        </div>
    </div>

    <div class="detail-card full-width" style="margin-top:20px;">
        <h3>Lagerpositionen (Barcodepflicht)</h3>
        <table class="data-table">
            <thead><tr><th>Artikel</th><th>Lagerort</th><th>Artikel-Barcode</th><th>Scan-Code (Ausfolgeschein)</th><th>Menge Soll</th><th>Menge Ist</th></tr></thead>
            <tbody>
            <?php foreach ($items as $it): ?>
                <tr>
                    <td><?php echo htmlspecialchars(($it['article_number'] ?? '') . ' ' . ($it['article_name'] ?? $it['description'])); ?></td>
                    <td><?php echo htmlspecialchars($it['storage_location'] ?? '-'); ?></td>
                    <td><?php echo htmlspecialchars($it['article_barcode'] ?? '-'); ?></td>
                    <td><code><?php echo htmlspecialchars($it['scan_code']); ?></code></td>
                    <td><?php echo number_format((float)$it['required_qty'], 2, ',', '.'); ?></td>
                    <td><?php echo number_format((float)$it['issued_qty'], 2, ',', '.'); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
<script>
(()=>{
 const c=document.getElementById('sig-pad'); if(!c) return;
 const ctx=c.getContext('2d'); ctx.lineWidth=2; ctx.lineCap='round';
 let draw=false;
 function pos(e){ const r=c.getBoundingClientRect(); const t=e.touches?e.touches[0]:e; return {x:(t.clientX-r.left)*(c.width/r.width), y:(t.clientY-r.top)*(c.height/r.height)}; }
 function start(e){ draw=true; const p=pos(e); ctx.beginPath(); ctx.moveTo(p.x,p.y); e.preventDefault(); }
 function move(e){ if(!draw) return; const p=pos(e); ctx.lineTo(p.x,p.y); ctx.stroke(); e.preventDefault(); }
 function end(){ draw=false; document.getElementById('signature_data').value=c.toDataURL('image/png'); }
 c.addEventListener('mousedown',start); c.addEventListener('mousemove',move); window.addEventListener('mouseup',end);
 c.addEventListener('touchstart',start,{passive:false}); c.addEventListener('touchmove',move,{passive:false}); c.addEventListener('touchend',end);
 document.getElementById('sig-clear').addEventListener('click',()=>{ ctx.clearRect(0,0,c.width,c.height); document.getElementById('signature_data').value='';});
})();
</script>
</body>
</html>

