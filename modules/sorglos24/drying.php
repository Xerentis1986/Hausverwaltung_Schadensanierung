<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/sorglos24.class.php';

initDatabase();
Auth::requireLogin();
$user = Auth::getCurrentUser();
$userId = (int) ($user['id'] ?? 0);
$field = isset($_GET['field']);
$error = '';
$info = '';
$projectId = (int) ($_GET['project_id'] ?? $_POST['project_id'] ?? 0);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'demand') {
            Sorglos24::addDemand((int) $_POST['project_id'], (string) $_POST['category'], (int) $_POST['quantity']);
            $info = 'Bedarf gespeichert. Das konkrete Gerät wird erst beim Scan gebucht.';
        } elseif ($action === 'scan') {
            $booked = Sorglos24::bookByScan((int) $_POST['project_id'], (string) $_POST['code'], $userId);
            $info = 'Gebucht: ' . $booked['inventory_number'] . ' ' . $booked['name'];
        } elseif ($action === 'return') {
            Sorglos24::returnDevice((int) $_POST['booking_id'], $userId);
            $info = 'Gerät ist wieder frei.';
        }
        $projectId = (int) ($_POST['project_id'] ?? $projectId);
    }
} catch (Exception $e) {
    $error = $e->getMessage();
}

$projects = db()->fetchAll("SELECT id, project_number, name FROM projects WHERE status <> 'cancelled' ORDER BY id DESC LIMIT 300");
$cats = Sorglos24::categories();
$demands = $projectId > 0 ? db()->fetchAll('SELECT * FROM drying_demands WHERE project_id = ? ORDER BY id', [$projectId]) : [];
$bookings = $projectId > 0 ? Sorglos24::projectDevices($projectId) : [];
$devices = db()->tableExists('drying_devices')
    ? db()->fetchAll('SELECT id, inventory_number, name, category, status FROM drying_devices ORDER BY inventory_number LIMIT 300')
    : [];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Trockenlegung</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <?php if ($field): ?><link rel="stylesheet" href="../field_app/field_app.css"><?php endif; ?>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php if (!$field) { include __DIR__ . '/../../templates/navigation.php'; } ?>
<main class="main-content<?php echo $field ? ' field-app' : ''; ?>">
    <div class="page-header">
        <h1>Trockenlegung</h1>
        <?php if ($field): ?><a class="btn btn-secondary" href="../field_app/index.php">← Field App</a><?php endif; ?>
    </div>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <?php if ($info): ?><div class="alert alert-success"><?php echo htmlspecialchars($info); ?></div><?php endif; ?>

    <form method="get" class="filter-bar">
        <?php if ($field): ?><input type="hidden" name="field" value="1"><?php endif; ?>
        <label>Projekt
            <select name="project_id" onchange="this.form.submit()">
                <option value="">wählen</option>
                <?php foreach ($projects as $p): ?>
                    <option value="<?php echo (int) $p['id']; ?>" <?php echo $projectId === (int) $p['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($p['project_number'] . ' ' . $p['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    </form>

    <?php if ($projectId > 0 && !$field): ?>
    <form method="post" class="form-section">
        <h3>Bedarf planen</h3>
        <input type="hidden" name="action" value="demand">
        <input type="hidden" name="project_id" value="<?php echo $projectId; ?>">
        <div class="form-row">
            <select name="category" required>
                <?php foreach ($cats as $key => $label): ?>
                    <option value="<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($label); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="number" name="quantity" min="1" value="1" required>
            <button class="btn btn-primary" type="submit">Bedarf anlegen</button>
        </div>
        <p class="hint">Hier nur Kategorie und Stückzahl. Die Gerätenummer entsteht beim Scan.</p>
    </form>
    <?php endif; ?>

    <?php if ($projectId > 0): ?>
    <form method="post" class="form-section">
        <h3>QR scannen und buchen</h3>
        <input type="hidden" name="action" value="scan">
        <input type="hidden" name="project_id" value="<?php echo $projectId; ?>">
        <input type="text" name="code" id="dry-code" placeholder="MDDRY:Nummer oder Gerätenummer" required autofocus>
        <button class="btn btn-primary" type="submit">Buchen</button>
        <p class="hint">Scanner können den Code direkt in das Feld schreiben. Am Telefon liest die Kamera den QR-Code, wenn der Browser das unterstützt.</p>
        <video id="dry-video" style="width:100%;max-width:360px;display:none" playsinline></video>
    </form>
    <h3>Bedarf</h3>
    <ul>
        <?php foreach ($demands as $d): ?>
            <li><?php echo (int) $d['quantity']; ?>× <?php echo htmlspecialchars($cats[$d['category']] ?? $d['category']); ?></li>
        <?php endforeach; ?>
    </ul>
    <h3>Buchungen</h3>
    <table class="data-table">
        <thead><tr><th>Nummer</th><th>Gerät</th><th>Kategorie</th><th>Tage</th><th>kWh/Tag</th><th>Energie</th><th>Seit</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($bookings as $b): ?>
            <tr>
                <td><?php echo htmlspecialchars((string) $b['inventory_number']); ?></td>
                <td><?php echo htmlspecialchars((string) $b['name']); ?></td>
                <td><?php echo htmlspecialchars($cats[$b['category']] ?? (string) $b['category']); ?></td>
                <td><?php echo (int) ($b['days'] ?? 0); ?></td>
                <td><?php echo htmlspecialchars(number_format((float) ($b['kwh_per_day'] ?? 0), 2, ',', '.')); ?></td>
                <td><?php echo htmlspecialchars(number_format((float) ($b['energy'] ?? 0), 2, ',', '.')); ?> kWh</td>
                <td><?php echo htmlspecialchars((string) $b['booked_at']); ?><?php echo $b['returned_at'] ? ' · zurück' : ''; ?></td>
                <td>
                    <?php if (!$b['returned_at']): ?>
                    <form method="post">
                        <input type="hidden" name="action" value="return">
                        <input type="hidden" name="project_id" value="<?php echo $projectId; ?>">
                        <input type="hidden" name="booking_id" value="<?php echo (int) $b['id']; ?>">
                        <button class="btn btn-secondary" type="submit">Rückgabe</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <?php if (!$field): ?>
    <h3>Etiketten</h3>
    <ul>
        <?php foreach ($devices as $d): ?>
            <li><?php echo htmlspecialchars($d['inventory_number'] . ' ' . $d['name']); ?>
                <a href="label.php?id=<?php echo (int) $d['id']; ?>" target="_blank">Etikett</a>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</main>
<script>
(function () {
    const input = document.getElementById('dry-code');
    const video = document.getElementById('dry-video');
    if (!input || !video || !('BarcodeDetector' in window) || !navigator.mediaDevices) return;
    const detector = new BarcodeDetector({ formats: ['qr_code'] });
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (stream) {
        video.srcObject = stream;
        video.style.display = 'block';
        video.play();
        const tick = function () {
            if (video.readyState >= 2) {
                detector.detect(video).then(function (codes) {
                    if (codes && codes[0] && codes[0].rawValue) {
                        input.value = codes[0].rawValue;
                    }
                }).catch(function () {});
            }
            requestAnimationFrame(tick);
        };
        tick();
    }).catch(function () {});
})();
</script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
