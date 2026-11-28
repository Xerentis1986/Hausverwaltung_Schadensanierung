<?php
/**
 * Webshop-Einstellungen (Mollie, E-Mail-Benachrichtigungen)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/shop_mollie.class.php';
require_once __DIR__ . '/../pool_shop/mollie.class.php';

initDatabase();
Auth::requireLogin();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_webshop'])) {
    try {
        ShopMollie::saveSettings($_POST);
        $message = 'Webshop-Einstellungen gespeichert.';
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$ws = ShopMollie::getSettings();
$poolMollie = PoolShopMollie::getActivationStatus();
$emailCustomer = (int) Settings::get('webshop_order_email_customer', 1) === 1;
$emailPdf = (int) Settings::get('webshop_order_email_pdf', 1) === 1;
$emailAdmin = (int) Settings::get('webshop_order_email_admin', 1) === 1;
$emailB2bAdmin = (int) Settings::get('webshop_b2b_register_email_admin', 1) === 1;
$adminEmail = trim((string) Settings::get('webshop_order_admin_email', ''));
$configuratorEnabled = ShopMollie::isConfiguratorEnabled();

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Webshop-Einstellungen - CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1>Webshop-Einstellungen</h1>
        <div class="page-actions">
            <a href="price_lists.php" class="btn btn-secondary">Preislisten</a>
            <a href="accounts.php" class="btn btn-secondary">Shop-Konten</a>
            <a href="seed_webshop_articles.php" class="btn btn-secondary">100 Musterartikel</a>
        </div>
    </div>

    <?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <?php if (!$poolMollie['has_api_key']): ?>
        <div class="alert alert-error">
            Mollie-API-Key fehlt. Bitte zuerst unter
            <a href="../pool_shop/index.php">Produktkonfigurator → Mollie</a> den API-Key hinterlegen.
        </div>
    <?php endif; ?>

    <form method="post" class="form-section" style="max-width:720px;">
        <input type="hidden" name="save_webshop" value="1">

        <h3>Produktkonfigurator</h3>
        <p class="card-hint">Wenn aktiv, erscheint der Produktkonfigurator <strong>im Webshop</strong> (Menü „Konfigurator“ und CMS-Menüpunkte vom Typ Konfigurator). Er läuft eingebettet in der Shop-Oberfläche, nicht als separate Website.</p>
        <div class="form-group">
            <label>
                <input type="checkbox" name="product_configurator_enabled" value="1" <?php echo $configuratorEnabled ? 'checked' : ''; ?>>
                Produktkonfigurator im Webshop einbinden
            </label>
        </div>

        <h3>Online-Zahlung (Mollie)</h3>
        <p class="card-hint">Verwendet denselben Mollie-API-Key wie der Produktkonfigurator.</p>

        <div class="form-group">
            <label>
                <input type="checkbox" name="webshop_mollie_enabled" value="1" <?php echo !empty($ws['enabled']) ? 'checked' : ''; ?>>
                Mollie im Webshop aktivieren
            </label>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="webshop_mollie_mode">Zahlungsmodus</label>
                <select name="webshop_mollie_mode" id="webshop_mollie_mode" class="form-control">
                    <option value="full" <?php echo ($ws['mode'] ?? '') === 'full' ? 'selected' : ''; ?>>Gesamtbetrag der Bestellung</option>
                    <option value="percent" <?php echo ($ws['mode'] ?? '') === 'percent' ? 'selected' : ''; ?>>Prozent vom Bestellwert</option>
                    <option value="fixed" <?php echo ($ws['mode'] ?? '') === 'fixed' ? 'selected' : ''; ?>>Fester Betrag</option>
                </select>
            </div>
            <div class="form-group">
                <label for="webshop_mollie_percent">Prozent (%)</label>
                <input type="number" name="webshop_mollie_percent" id="webshop_mollie_percent" class="form-control" min="1" max="100" step="1" value="<?php echo htmlspecialchars((string) ($ws['percent'] ?? 100)); ?>">
            </div>
            <div class="form-group">
                <label for="webshop_mollie_fixed">Fester Betrag (€)</label>
                <input type="number" name="webshop_mollie_fixed" id="webshop_mollie_fixed" class="form-control" min="1" step="0.01" value="<?php echo htmlspecialchars((string) ($ws['fixed'] ?? 500)); ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="webshop_mollie_max">Maximalbetrag online (€)</label>
                <input type="number" name="webshop_mollie_max" id="webshop_mollie_max" class="form-control" min="1" step="0.01" value="<?php echo htmlspecialchars((string) ($ws['max'] ?? 10000)); ?>">
            </div>
            <div class="form-group">
                <label for="webshop_mollie_description">Beschreibung bei Mollie</label>
                <input type="text" name="webshop_mollie_description" id="webshop_mollie_description" class="form-control" value="<?php echo htmlspecialchars($ws['description'] ?? 'Webshop-Bestellung'); ?>">
            </div>
        </div>

        <h3 style="margin-top:2rem;">E-Mail-Benachrichtigungen</h3>
        <p class="card-hint">SMTP unter Verwaltung → E-Mail konfigurieren.</p>

        <div class="form-group">
            <label>
                <input type="checkbox" name="webshop_order_email_customer" value="1" <?php echo $emailCustomer ? 'checked' : ''; ?>>
                Bestellbestätigung an Kunden senden
            </label>
        </div>
        <div class="form-group">
            <label>
                <input type="checkbox" name="webshop_order_email_pdf" value="1" <?php echo $emailPdf ? 'checked' : ''; ?>>
                Auftrag als PDF an Kunden und Admin anhängen (CRM-Auftragslayout)
            </label>
        </div>
        <div class="form-group">
            <label>
                <input type="checkbox" name="webshop_order_email_admin" value="1" <?php echo $emailAdmin ? 'checked' : ''; ?>>
                Benachrichtigung an Administrator senden
            </label>
        </div>
        <div class="form-group">
            <label for="webshop_order_admin_email">Admin-E-Mail (optional, sonst Firmen-E-Mail)</label>
            <input type="email" name="webshop_order_admin_email" id="webshop_order_admin_email" class="form-control" value="<?php echo htmlspecialchars($adminEmail); ?>" placeholder="office@example.com">
        </div>

        <h3 style="margin-top:2rem;">B2B-Registrierung</h3>
        <div class="form-group">
            <label>
                <input type="checkbox" name="webshop_b2b_register_email_admin" value="1" <?php echo $emailB2bAdmin ? 'checked' : ''; ?>>
                E-Mail an Administrator bei neuer B2B-Registrierung
            </label>
        </div>

        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
</main>
</body>
</html>
