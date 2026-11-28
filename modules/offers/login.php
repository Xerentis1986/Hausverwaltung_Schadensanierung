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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedUsername = $_POST['username'] ?? '';
    $postedPassword = $_POST['password'] ?? '';
    $isDemoLogin = (strcasecmp(trim($postedUsername), 'demo') === 0 && strcasecmp($postedPassword, 'demo') === 0);
    setDatabaseMode($isDemoLogin ? 'demo' : 'live');
} else {
    setDatabaseMode('live');
}

// Datenbank zuerst initialisieren
initDatabase();

// Wenn bereits eingeloggt, weiterleiten
if (Auth::isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';
$companyData = Settings::getCompanyData();
$companyLogo = trim((string)($companyData['logo'] ?? ''));
$logoPath = __DIR__ . '/' . ltrim(str_replace('\\', '/', $companyLogo), '/');
$loginLogoUrl = 'assets/images/masterdesk-pro-logo.png';
if ($companyLogo !== '' && is_file($logoPath)) {
    $loginLogoUrl = ltrim(str_replace('\\', '/', $companyLogo), '/');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error = 'Bitte geben Sie Benutzername und Passwort ein.';
    } else {
        $result = Auth::login($username, $password);
        if ($result['success']) {
            header('Location: index.php');
            exit;
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - MasterDesk Pro</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-box">
            <div class="login-brand-panel">
                <img src="<?php echo htmlspecialchars($loginLogoUrl); ?>" alt="Firmenlogo" class="login-brand-image">
                <h1>MasterDesk Pro</h1>
                <p>CRM ERP System</p>
                <small>Die intelligente Software für Handwerk und Handel.</small>
            </div>

            <div class="login-form-panel">
                <h2>Anmelden</h2>
                <p class="login-subtitle">Bitte mit deinen Zugangsdaten einloggen.</p>

                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" class="login-form">
                    <div class="form-group">
                        <label for="username">Benutzername oder E-Mail</label>
                        <input type="text" id="username" name="username" required autofocus>
                    </div>

                    <div class="form-group">
                        <label for="password">Passwort</label>
                        <input type="password" id="password" name="password" required>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Anmelden</button>
                </form>

                <div class="login-info">
                    <p><strong>Demo Login (getrennte Datenbank):</strong><br>
                        <a href="https://www.zm-gt.at/crm-demo" target="_blank" rel="noopener noreferrer">hier klicken</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>