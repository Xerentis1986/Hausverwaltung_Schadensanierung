<?php
/**
 * Kontakt Formular
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/customer.class.php';

initDatabase();
Auth::requireLogin();

$customerId = $_GET['customer_id'] ?? null;
$contactId = $_GET['id'] ?? null;

if (!$customerId) {
    header('Location: index.php?error=Keine Kunden-ID angegeben');
    exit;
}

$customer = Customer::getById($customerId);
if (!$customer) {
    header('Location: index.php?error=Kunde nicht gefunden');
    exit;
}

$contact = null;
$isEdit = false;

if ($contactId) {
    $contact = Customer::getContact($contactId);
    $isEdit = true;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    
    try {
        if ($isEdit) {
            $result = Customer::updateContact($contactId, $data);
        } else {
            $result = Customer::addContact($customerId, $data);
        }
        
        if ($result['success']) {
            header('Location: form.php?id=' . $customerId . '&success=Kontakt gespeichert');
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
    <title><?php echo $isEdit ? 'Kontakt bearbeiten' : 'Neuer Kontakt'; ?> - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo $isEdit ? 'Kontakt bearbeiten' : 'Neuer Kontakt'; ?></h1>
            <a href="form.php?id=<?php echo $customerId; ?>" class="btn btn-secondary">← Zurück</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" class="form-container">
            <div class="form-section">
                <h3>Kontaktdaten</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="salutation">Anrede</label>
                        <select id="salutation" name="salutation">
                            <option value="">-</option>
                            <option value="Herr" <?php echo ($contact['salutation'] ?? '') === 'Herr' ? 'selected' : ''; ?>>Herr</option>
                            <option value="Frau" <?php echo ($contact['salutation'] ?? '') === 'Frau' ? 'selected' : ''; ?>>Frau</option>
                            <option value="Divers" <?php echo ($contact['salutation'] ?? '') === 'Divers' ? 'selected' : ''; ?>>Divers</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="first_name">Vorname</label>
                        <input type="text" id="first_name" name="first_name" value="<?php echo htmlspecialchars($contact['first_name'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="last_name">Nachname</label>
                        <input type="text" id="last_name" name="last_name" value="<?php echo htmlspecialchars($contact['last_name'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="email">E-Mail</label>
                        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($contact['email'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Telefon</label>
                        <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($contact['phone'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="mobile">Mobil</label>
                        <input type="tel" id="mobile" name="mobile" value="<?php echo htmlspecialchars($contact['mobile'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="department">Abteilung</label>
                        <input type="text" id="department" name="department" value="<?php echo htmlspecialchars($contact['department'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="position">Position</label>
                        <input type="text" id="position" name="position" value="<?php echo htmlspecialchars($contact['position'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_main_contact" value="1" <?php echo ($contact['is_main_contact'] ?? 0) ? 'checked' : ''; ?>>
                        Hauptkontakt
                    </label>
                </div>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <a href="form.php?id=<?php echo $customerId; ?>" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>