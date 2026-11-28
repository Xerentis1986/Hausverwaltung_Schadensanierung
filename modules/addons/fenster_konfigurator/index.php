<?php
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../../db/database.php';
require_once __DIR__ . '/includes/FensterKonfigurator.php';

initDatabase();
Auth::requireLogin();
FensterKonfigurator::ensureSchema();

$configs = FensterKonfigurator::listConfigurations(30);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Fenster & Beschattung</title>
    <link rel="stylesheet" href="../../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../../templates/header.php'; ?>
<?php include __DIR__ . '/../../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1>🪟 Fenster & Beschattung</h1>
        <div>
            <a href="configure.php" class="btn btn-primary">+ Neue Konfiguration</a>
            <?php if (Auth::isAdmin()): ?>
            <a href="catalog.php" class="btn btn-secondary">Katalog verwalten</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="card" style="padding:20px;margin-bottom:24px;">
        <h2 style="margin-top:0;">Belegerfassung erweitern</h2>
        <p>Konfigurieren Sie Fenster, Türen und Beschattungen mit Hersteller-, Profil- und Ausstattungsoptionen. Die Live-Vorschau zeigt Maße und Farben. Positionen lassen sich direkt in <strong>Angebote</strong>, <strong>Aufträge</strong> und <strong>Rechnungen</strong> übernehmen (Button im Positionsbereich).</p>
        <p>
            <a href="configure.php?return_type=offer" class="btn btn-info">Für Angebot konfigurieren</a>
            <a href="configure.php?return_type=order" class="btn btn-info">Für Auftrag konfigurieren</a>
            <a href="configure.php?return_type=invoice" class="btn btn-info">Für Rechnung konfigurieren</a>
        </p>
    </div>

    <h3>Gespeicherte Konfigurationen</h3>
    <table class="data-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>Titel</th>
                <th>Typ</th>
                <th>Maße (mm)</th>
                <th>Menge</th>
                <th>Preis</th>
                <th>Datum</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$configs): ?>
            <tr><td colspan="8" class="hint">Noch keine Konfigurationen gespeichert.</td></tr>
        <?php else: ?>
            <?php foreach ($configs as $row): ?>
            <tr>
                <td><?php echo (int) $row['id']; ?></td>
                <td><?php echo htmlspecialchars($row['title'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($row['product_type']); ?></td>
                <td><?php echo (int) $row['width_mm']; ?> × <?php echo (int) $row['height_mm']; ?></td>
                <td><?php echo htmlspecialchars((string) $row['quantity']); ?></td>
                <td><?php echo number_format((float) $row['line_total'], 2, ',', '.'); ?> €</td>
                <td><?php echo htmlspecialchars($row['created_at'] ?? ''); ?></td>
                <td><a href="configure.php?copy=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-secondary">Kopieren</a></td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>

    <p class="hint" style="margin-top:24px;">Modul unter <strong>Einstellungen → Modul-Installer</strong> installieren und aktivieren, falls der Menüpunkt fehlt.</p>
</main>
<?php include __DIR__ . '/../../../templates/footer.php'; ?>
</body>
</html>
