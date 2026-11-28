<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/pos.service.class.php';

pos_bootstrap();

$hcEmployees = PosSettings::isConfigured() ? PosService::listHelloCashEmployees() : [];
$crmUsers = db()->fetchAll(
    "SELECT id, username, first_name, last_name, role, is_active, COALESCE(is_master,0) AS is_master
     FROM users
     WHERE is_active = 1
     ORDER BY last_name, first_name"
);

pos_layout_start('employees', 'Mitarbeiter');

pos_page_header('Mitarbeiter', [
    '<a href="../users/index.php" class="btn btn-secondary" target="_blank">Benutzerverwaltung (CRM)</a>',
    '<a href="settings.php" class="btn btn-secondary">HelloCash-Einstellungen</a>',
]);
?>

<div class="form-section">
    <h3>HelloCash Mitarbeiter / Kassiere</h3>
    <?php if (!PosSettings::isConfigured()): ?>
        <div class="alert alert-error">HelloCash nicht konfiguriert. <a href="settings.php">Einstellungen</a></div>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>ID</th><th>Name</th><th>Aktueller Kassier</th></tr></thead>
            <tbody>
                <?php foreach ($hcEmployees as $emp): ?>
                    <?php
                    $eid = (int) ($emp['id'] ?? $emp['employee_id'] ?? 0);
                    $ename = trim((string) ($emp['name'] ?? '') . ' ' . (string) ($emp['first_name'] ?? '') . ' ' . (string) ($emp['last_name'] ?? ''));
                    ?>
                    <tr>
                        <td><?php echo $eid; ?></td>
                        <td><?php echo htmlspecialchars($ename !== '' ? $ename : ('Mitarbeiter #' . $eid)); ?></td>
                        <td><?php echo PosSettings::getCashierId() === $eid ? '<span class="badge badge-success">Standard-Kassier</span>' : ''; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($hcEmployees === []): ?>
                    <tr><td colspan="3" class="hint">Keine HelloCash-Mitarbeiter geladen (API prüfen).</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<div class="form-section">
    <h3>MasterDesk Benutzer</h3>
    <table class="data-table">
        <thead><tr><th>Name</th><th>Benutzername</th><th>Rolle</th></tr></thead>
        <tbody>
            <?php foreach ($crmUsers as $u): ?>
                <?php if (Auth::isHiddenFromViewer((int) $u['id'])) continue; ?>
                <tr>
                    <td><?php echo htmlspecialchars(trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''))); ?></td>
                    <td><?php echo htmlspecialchars($u['username'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($u['role'] ?? ''); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php pos_layout_end(); ?>
