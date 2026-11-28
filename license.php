<?php
/**
 * Lizenz-Aktivierung – MasterDesk Pro
 */

require_once __DIR__ . '/includes/License.php';

$incomingKey = trim((string) ($_GET['key'] ?? $_GET['license_key'] ?? ''));
$incomingToken = trim((string) ($_GET['token'] ?? ''));
$incomingModule = trim((string) ($_GET['module'] ?? 'core'));
$autoError = '';

if ($incomingKey !== '' && $incomingToken !== '') {
    $pushed = License::activateFromShop([
        'license_key' => $incomingKey,
        'token' => $incomingToken,
        'module' => $incomingModule !== '' ? $incomingModule : 'core',
    ]);
    if (($pushed['status'] ?? '') === 'success') {
        header('Location: login.php?licensed=1');
        exit;
    }
    $autoError = (string) ($pushed['message'] ?? 'Automatische Freischaltung fehlgeschlagen.');
}

if (License::isLicensed() && ($incomingModule === '' || in_array($incomingModule, ['core', 'masterdesk_pro', 'masterdesk'], true))) {
    header('Location: login.php');
    exit;
}

$logoCandidates = [
    'assets/images/masterdesk-pro-logo.png',
    'assets/images/logo.png',
    'assets/images/company-logo.png',
];
$companyLogo = '';
foreach ($logoCandidates as $candidate) {
    if (is_file(__DIR__ . '/' . $candidate)) {
        $companyLogo = $candidate;
        break;
    }
}

$domain = License::getCurrentDomain();
$product = License::getProduct();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lizenz aktivieren – MasterDesk Pro</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .license-page .login-box { max-width: 520px; }
        .license-page .login-form-panel { width: 100%; }
        .license-key-input {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            letter-spacing: 0.06em;
            text-align: center;
            text-transform: uppercase;
        }
        .license-hint {
            color: #64748b;
            font-size: 0.95rem;
            line-height: 1.5;
            margin-bottom: 1.25rem;
        }
        #lic-error, #lic-success { display: none; margin-bottom: 1rem; }
        .license-meta { font-size: 0.85rem; color: #94a3b8; margin-top: 1rem; }
    </style>
</head>
<body class="login-page license-page">
    <div class="login-container">
        <div class="login-box">
            <div class="login-form-panel">
                <?php if ($companyLogo !== ''): ?>
                    <img src="<?php echo htmlspecialchars($companyLogo); ?>" alt="MasterDesk Pro" style="max-width:180px;margin-bottom:1rem;">
                <?php endif; ?>
                <h2>Software aktivieren</h2>
                <p class="license-hint">
                    Geben Sie Ihren gültigen <strong>MasterDeskPro</strong>-Lizenzschlüssel ein.
                    Die Lizenz wird beim erfolgreichen Check an
                    <strong><?php echo htmlspecialchars($domain); ?></strong> gebunden.
                </p>

                <div class="alert alert-error" id="lic-error"<?php echo $autoError !== '' ? ' style="display:block"' : ''; ?>><?php echo htmlspecialchars($autoError); ?></div>
                <div class="alert alert-success" id="lic-success"></div>

                <form id="license-form" class="login-form">
                    <div class="form-group">
                        <label for="license-key">Lizenzschlüssel</label>
                        <input type="text" id="license-key" class="license-key-input" required
                               placeholder="MASTERDESKPR-XXXX-XXXX-XXXX" autocomplete="off" autofocus
                               value="<?php echo htmlspecialchars($incomingKey); ?>">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block" id="btn-activate">Lizenz prüfen</button>
                </form>
                <p class="license-meta">Produkt: <?php echo htmlspecialchars($product); ?> · Domain: <?php echo htmlspecialchars($domain); ?></p>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('license-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const key = document.getElementById('license-key').value.trim();
            const errDiv = document.getElementById('lic-error');
            const sucDiv = document.getElementById('lic-success');
            const btn = document.getElementById('btn-activate');

            errDiv.style.display = 'none';
            sucDiv.style.display = 'none';
            btn.disabled = true;
            btn.textContent = 'Prüfe Lizenz …';

            try {
                const res = await fetch('api/license_activate.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        license_key: key,
                        module: <?php echo json_encode($incomingModule !== '' ? $incomingModule : 'core'); ?>,
                        token: <?php echo json_encode($incomingToken); ?>
                    })
                });
                let data = {};
                try {
                    data = await res.json();
                } catch (parseErr) {
                    throw new Error('Ungültige Server-Antwort (HTTP ' + res.status + ').');
                }

                if (data.status === 'success') {
                    sucDiv.textContent = data.message || 'Lizenz aktiviert.';
                    sucDiv.style.display = 'block';
                    setTimeout(() => { window.location.href = 'login.php'; }, 1500);
                } else {
                    errDiv.textContent = data.message || 'Lizenzschlüssel ungültig.';
                    errDiv.style.display = 'block';
                    btn.disabled = false;
                    btn.textContent = 'Lizenz prüfen';
                }
            } catch (err) {
                errDiv.textContent = err.message || 'Netzwerkfehler beim Kontakt mit dem Lizenz-Server.';
                errDiv.style.display = 'block';
                btn.disabled = false;
                btn.textContent = 'Lizenz prüfen';
            }
        });
    </script>
</body>
</html>
