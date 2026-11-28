<?php
/**
 * Benutzer Formular
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
$appSec = __DIR__ . '/../../includes/app_security.php';
if (is_file($appSec)) {
    require_once $appSec;
}

initDatabase();
Auth::requireAdmin();

$userId = $_GET['id'] ?? null;
$user = null;
$isEdit = false;

if ($userId) {
    $user = Auth::getUser($userId);
    if ($user && Auth::isSystemUser($user)) {
        header('Location: index.php?error=' . urlencode('System-Benutzer können nicht bearbeitet werden.'));
        exit;
    }
    $isEdit = true;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    
    try {
        if ($isEdit) {
            $result = Auth::updateUser($userId, $data);
        } else {
            $result = Auth::createUser($data);
        }
        
        if ($result['success']) {
            header('Location: index.php?success=' . urlencode($result['message']));
            exit;
        } else {
            $error = $result['message'];
        }
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title><?php echo $isEdit ? 'Benutzer bearbeiten' : 'Neuer Benutzer'; ?> - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo $isEdit ? 'Benutzer bearbeiten' : 'Neuer Benutzer'; ?></h1>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" class="form-container">
            <div class="form-section">
                <h3>Basisdaten</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="username">Benutzername *</label>
                        <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">E-Mail *</label>
                        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="first_name">Vorname</label>
                        <input type="text" id="first_name" name="first_name" value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="last_name">Nachname</label>
                        <input type="text" id="last_name" name="last_name" value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>">
                    </div>
                </div>

                <?php if (db()->columnExists('users', 'job_position')): ?>
                <div class="form-group">
                    <label for="job_position">Position / Funktion</label>
                    <input type="text" id="job_position" name="job_position" value="<?php echo htmlspecialchars($user['job_position'] ?? ''); ?>" placeholder="z. B. Projektleiter">
                </div>
                <?php endif; ?>

                <?php if (db()->columnExists('users', 'phone') || db()->columnExists('users', 'mobile')): ?>
                <div class="form-row">
                    <?php if (db()->columnExists('users', 'phone')): ?>
                    <div class="form-group">
                        <label for="phone">Telefon (Festnetz)</label>
                        <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                    </div>
                    <?php endif; ?>
                    <?php if (db()->columnExists('users', 'mobile')): ?>
                    <div class="form-group">
                        <label for="mobile">Mobil</label>
                        <input type="text" id="mobile" name="mobile" value="<?php echo htmlspecialchars($user['mobile'] ?? ''); ?>">
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Passwort <?php echo $isEdit ? '(leer lassen für keine Änderung)' : '*'; ?></label>
                        <input type="password" id="password" name="password" <?php echo $isEdit ? '' : 'required'; ?> minlength="<?php echo class_exists('AppSecurity') ? (int) AppSecurity::passwordMinLength() : 6; ?>">
                        <?php if (class_exists('AppSecurity')): ?>
                            <p class="hint"><?php echo htmlspecialchars(AppSecurity::passwordHint()); ?></p>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label for="role">Rolle</label>
                        <select id="role" name="role">
                            <?php foreach (Settings::getUserRoles() as $roleKey => $roleLabel): ?>
                            <option value="<?php echo htmlspecialchars($roleKey); ?>" <?php echo ($user['role'] ?? '') === $roleKey ? 'selected' : ''; ?>><?php echo htmlspecialchars($roleLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_active" value="1" <?php echo ($user['is_active'] ?? 1) ? 'checked' : ''; ?>>
                        Aktiv
                    </label>
                </div>
                <?php if (db()->columnExists('users', 'mfa_required')): ?>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="mfa_required" value="1" <?php echo !empty($user['mfa_required']) ? 'checked' : ''; ?>>
                        Zwei-Faktor-Authentifizierung verpflichtend
                    </label>
                    <?php if (!empty($isEdit)): ?>
                        <p class="hint">Status: <?php echo !empty($user['mfa_enabled']) ? 'Authenticator eingerichtet' : 'noch nicht eingerichtet'; ?></p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <?php if (db()->columnExists('users', 'field_app_access')): ?>
                <div class="form-group">
                    <label for="field_app_access">Field App Zugang</label>
                    <select id="field_app_access" name="field_app_access">
                        <?php
                        $currentAccess = Auth::normalizeFieldAppAccess($user['field_app_access'] ?? 'default');
                        foreach (Auth::fieldAppAccessLabels() as $accessKey => $accessLabel):
                        ?>
                        <option value="<?php echo htmlspecialchars($accessKey); ?>" <?php echo $currentAccess === $accessKey ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($accessLabel); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="hint" style="margin-top:6px;">
                        Überschreibt optional die Rollen-Einstellung unter Einstellungen → Module („Monteur: nur Field App“).
                        „Voller CRM-Zugang“ erlaubt einem Monteur die Ausnahme vom Field-App-only-Modus.
                    </p>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <a href="index.php" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
        <?php if (!empty($isEdit) && Auth::isAdmin()): ?>
            <div class="form-container" style="margin-top:16px;">
                <div class="form-section">
                    <h3>Datenschutz</h3>
                    <p class="hint"><a href="../privacy/export.php?type=user&amp;id=<?php echo (int) $userId; ?>">DSGVO-Auskunft (ZIP)</a></p>
                    <form method="POST" action="../privacy/anonymize.php" onsubmit="return confirm('Benutzer unwiderruflich anonymisieren?');">
                        <input type="hidden" name="type" value="user">
                        <input type="hidden" name="id" value="<?php echo (int) $userId; ?>">
                        <div class="form-group">
                            <label>Grund</label>
                            <input type="text" name="reason" required>
                        </div>
                        <div class="form-group">
                            <label>Zur Bestätigung ANONYMISIEREN eingeben</label>
                            <input type="text" name="confirm_text" required placeholder="ANONYMISIEREN">
                        </div>
                        <button type="submit" class="btn btn-danger">Benutzer anonymisieren</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>