<?php
/**
 * Login Seite
 * MasterDesk Pro
 */

// Fehleranzeige aktivieren (nur für Debugging)
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/modules/auth.php';
require_once __DIR__ . '/modules/settings/settings.class.php';
require_once __DIR__ . '/includes/IndustryCatalog.php';
$mfaLib = __DIR__ . '/includes/mfa.php';
if (is_file($mfaLib)) {
    require_once $mfaLib;
}
$pwaLib = __DIR__ . '/includes/pwa.php';
if (is_file($pwaLib)) {
    require_once $pwaLib;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST['mfa_code_step'])) {
    $postedUsername = $_POST['username'] ?? '';
    $postedPassword = $_POST['password'] ?? '';
    $isDemoLogin = (strcasecmp(trim($postedUsername), 'demo') === 0 && strcasecmp($postedPassword, 'demo') === 0);
    setDatabaseMode($isDemoLogin ? 'demo' : 'live');
} else {
    setDatabaseMode('live');
}

// Datenbank zuerst initialisieren
initDatabase();
if (class_exists('SystemControl')) {
    SystemControl::boot();
}

if (isset($_GET['reset'])) {
    unset($_SESSION['mfa_pending_user_id'], $_SESSION['mfa_pending_at']);
}
$mfaPending = !empty($_SESSION['mfa_pending_user_id']);

// Wenn bereits eingeloggt, weiterleiten
if (Auth::isLoggedIn() && !$mfaPending) {
    header('Location: ' . Auth::getPostLoginRedirectPath());
    exit;
}

$prefillUser = '';
$prefillPass = '';
if (isset($_GET['demo']) && (string) $_GET['demo'] !== '0' && (string) $_GET['demo'] !== '') {
    $prefillUser = 'demo';
    $prefillPass = 'demo';
}

$error = '';
if (!empty($_GET['forced'])) {
    $error = 'Sie wurden vom Masteruser abgemeldet. Ihre Daten wurden soweit möglich gespeichert.';
}
if (!empty($_GET['maintenance'])) {
    $error = 'Das System befindet sich in einem Wartungsfenster. Zugang haben Administratoren und der Masteruser.';
}
if ($error === '' && !empty($_GET['timeout'])) {
    $error = 'Die Sitzung ist abgelaufen. Bitte erneut anmelden.';
}
if ($error === '' && !empty($_GET['error'])) {
    $error = (string) $_GET['error'];
}
if ($error === '' && empty($mfaPending) && class_exists('SystemControl') && SystemControl::isMaintenanceActive()) {
    $maint = SystemControl::activeMaintenance();
    $until = !empty($maint['ends_at']) ? date('d.m.Y H:i', strtotime($maint['ends_at'])) : '';
    $error = 'Wartungsfenster aktiv. Zugang haben Administratoren und der Masteruser.'
        . ($until !== '' ? ' Ende: ' . $until . '.' : '')
        . (!empty($maint['message']) ? ' ' . $maint['message'] : '');
}
$companyData = Settings::getCompanyData();
$companyLogo = trim((string)($companyData['logo'] ?? ''));
$logoPath = __DIR__ . '/' . ltrim(str_replace('\\', '/', $companyLogo), '/');
$loginLogoUrl = 'assets/images/masterdesk-pro-logo-lockup.png';
if (!is_file(__DIR__ . '/assets/images/masterdesk-pro-logo-lockup.png')) {
    $loginLogoUrl = 'assets/images/masterdesk-pro-logo.png';
}
$showLoginSlogan = true;
if ($companyLogo !== '' && is_file($logoPath)) {
    $loginLogoUrl = ltrim(str_replace('\\', '/', $companyLogo), '/');
    $showLoginSlogan = false;
}

$loginSlideKeys = [
    'installer', 'electrician', 'painter', 'carpenter', 'windows',
    'roofer', 'pool', 'landscaper', 'trade', 'auto', 'solar', 'facility',
];
$loginSlides = [];
$photoDir = __DIR__ . '/install/assets/photos';
foreach ($loginSlideKeys as $key) {
    $industry = IndustryCatalog::get($key);
    if (!$industry) {
        continue;
    }
    $file = '';
    foreach (['industry-' . $key . '.png', 'industry-' . str_replace('_', '-', $key) . '.png'] as $name) {
        if (is_file($photoDir . '/' . $name)) {
            $file = 'install/assets/photos/' . $name;
            break;
        }
    }
    if ($file === '') {
        continue;
    }
    $scene = IndustryCatalog::scene($key);
    $loginSlides[] = [
        'src' => $file,
        'label' => (string) $industry['label'],
        'line' => (string) ($scene['line'] ?? ''),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['mfa_code_step'])) {
    $code = (string) ($_POST['mfa_code'] ?? '');
    if ($code === '') {
        $error = 'Bitte den Bestätigungscode eingeben.';
        $mfaPending = true;
    } else {
        $result = Auth::completeMfaLogin($code);
        if (!empty($result['success'])) {
            $target = !empty($_SESSION['mfa_setup_required'])
                ? 'modules/users/profile.php?mfa=1'
                : Auth::getPostLoginRedirectPath();
            header('Location: ' . $target);
            exit;
        }
        $error = $result['message'] ?? 'Anmeldung fehlgeschlagen.';
        $mfaPending = !empty($result['mfa_required']) || !empty($_SESSION['mfa_pending_user_id']);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error = 'Bitte geben Sie Benutzername und Passwort ein.';
    } else {
        $result = Auth::login($username, $password);
        if (!empty($result['success'])) {
            $target = !empty($_SESSION['mfa_setup_required'])
                ? 'modules/users/profile.php?mfa=1'
                : Auth::getPostLoginRedirectPath();
            header('Location: ' . $target);
            exit;
        }
        if (!empty($result['mfa_required'])) {
            $mfaPending = true;
            $error = (string) ($result['message'] ?? '');
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de"<?php echo function_exists('crm_web_base') ? ' data-crm-base="' . htmlspecialchars(crm_web_base()) . '"' : ''; ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Login - MasterDesk Pro</title>
    <?php require_once __DIR__ . '/templates/favicon.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
    <?php if (function_exists('crm_pwa_head_html')) { echo crm_pwa_head_html(); } ?>
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-box">
            <div class="login-brand-panel">
                <?php if ($loginSlides !== []): ?>
                    <?php $firstSlide = $loginSlides[0]; ?>
                    <div class="login-slides" aria-hidden="true">
                        <img id="login-slide-img" class="login-slide-img" src="<?php echo htmlspecialchars($firstSlide['src']); ?>" alt="">
                        <div class="login-slide-overlay"></div>
                    </div>
                <?php endif; ?>
                <div class="login-brand-content">
                    <?php if ($loginSlides !== []): ?>
                        <div class="login-slide-caption">
                            <strong id="login-slide-label"><?php echo htmlspecialchars($firstSlide['label']); ?></strong>
                            <span id="login-slide-line"><?php echo htmlspecialchars($firstSlide['line']); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="login-form-panel">
                <img src="<?php echo htmlspecialchars($loginLogoUrl); ?>" alt="MasterDesk Pro" class="login-form-logo">
                <?php if ($showLoginSlogan): ?>
                    <p class="login-slogan">Die intelligente Software<br><span>für Haustechnik &amp; Installationen</span></p>
                <?php endif; ?>
                <h2><?php echo !empty($mfaPending) ? 'Zwei-Faktor-Code' : 'Anmelden'; ?></h2>
                <p class="login-subtitle"><?php echo !empty($mfaPending)
                    ? 'Code aus der Authenticator-App oder Backup-Code eingeben.'
                    : 'Bitte mit deinen Zugangsdaten einloggen.'; ?></p>

                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($mfaPending)): ?>
                <form method="POST" action="" class="login-form">
                    <input type="hidden" name="mfa_code_step" value="1">
                    <div class="form-group">
                        <label for="mfa_code">Bestätigungscode</label>
                        <input type="text" id="mfa_code" name="mfa_code" inputmode="numeric" autocomplete="one-time-code" required autofocus maxlength="16" placeholder="123456">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Bestätigen</button>
                    <p class="login-info"><a href="login.php?reset=1">Zurück zur Anmeldung</a></p>
                </form>
                <?php else: ?>
                <form method="POST" action="" class="login-form">
                    <div class="form-group">
                        <label for="username">Benutzername oder E-Mail</label>
                        <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($prefillUser); ?>" required autofocus>
                    </div>

                    <div class="form-group">
                        <label for="password">Passwort</label>
                        <input type="password" id="password" name="password" value="<?php echo htmlspecialchars($prefillPass); ?>" required>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Anmelden</button>
                </form>
                <p id="ios-a2hs-hint" class="login-info" style="display:none;margin-top:14px;font-size:0.85rem;color:#4b5563;">
                    Auf dem iPhone: in Safari unten <strong>Teilen</strong> und <strong>Zum Home-Bildschirm</strong> wählen.
                    Anleitung auch in der Hilfe nach dem Login.
                </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php if (count($loginSlides) > 1): ?>
<script>
(function () {
    var slides = <?php echo json_encode($loginSlides, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    var img = document.getElementById('login-slide-img');
    var label = document.getElementById('login-slide-label');
    var line = document.getElementById('login-slide-line');
    if (!img || !slides || slides.length < 2) return;
    var i = 0;
    var preload = new Image();
    function next() {
        i = (i + 1) % slides.length;
        var slide = slides[i];
        img.style.opacity = '0';
        preload.onload = function () {
            img.src = slide.src;
            if (label) label.textContent = slide.label;
            if (line) line.textContent = slide.line;
            img.style.opacity = '1';
            preload.onload = null;
            preload.src = slides[(i + 1) % slides.length].src;
        };
        preload.src = slide.src;
    }
    preload.src = slides[1].src;
    setInterval(next, 5500);
})();
</script>
<?php endif; ?>
<script src="assets/js/pwa.js"></script>
</body>
</html>