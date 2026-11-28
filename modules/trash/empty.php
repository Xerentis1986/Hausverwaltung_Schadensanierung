<?php
/**
 * Papierkorb leeren (alle Elemente endgültig löschen)
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../db/trash_system.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();
Auth::requireAdmin();

$error = '';
$passwordRequired = TrashSystem::isDeletePasswordRequired();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $adminPassword = $_POST['admin_password'] ?? '';
    
    if (!TrashSystem::verifyAdminPassword($adminPassword)) {
        $error = 'Falsches Admin-Passwort!';
    } else {
        $result = TrashSystem::emptyTrash(0); // 0 = alle Elemente löschen
        
        if ($result['success']) {
            header('Location: index.php?success=Papierkorb wurde geleert');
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
    <title>Papierkorb leeren - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .danger-box { background: #f8d7da; border: 2px solid #dc3545; padding: 20px; margin: 20px 0; border-radius: 8px; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>🗑 Papierkorb leeren</h1>
        </div>
        
        <div class="danger-box">
            <h2>⚠️ Achtung!</h2>
            <p>Sie sind dabei, <strong>alle Elemente</strong> im Papierkorb endgültig zu löschen.</p>
            <p>Diese Aktion kann <strong>nicht rückgängig</strong> gemacht werden!</p>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="" class="form-container">
            <div class="form-section">
                <?php if ($passwordRequired): ?>
                <h3>Admin-Bestätigung erforderlich</h3>
                <p>Um den Papierkorb zu leeren, geben Sie bitte das Admin-Passwort ein:</p>
                
                <div class="form-group">
                    <label for="admin_password">Admin-Passwort</label>
                    <input type="password" id="admin_password" name="admin_password" required autofocus>
                </div>
                <?php else: ?>
                <h3>Löschen bestätigen</h3>
                <p class="hint">Sie können ohne Passwort bestätigen.</p>
                <?php endif; ?>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="<?php echo ui_action_btn_class('purge', false); ?>"><?php echo ui_action_btn('purge'); ?></button>
                <a href="index.php" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
