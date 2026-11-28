<?php
/**
 * Betrieb, SLA, Fragebogen-PDF – Admin und Master.
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../modules/settings/settings.class.php';
require_once __DIR__ . '/ops.class.php';
require_once __DIR__ . '/../privacy/privacy.class.php';
require_once __DIR__ . '/../privacy/gdpr_ops.class.php';

initDatabase();
Auth::requireLogin();
if (!Auth::isAdmin() && !Auth::isMasterUser()) {
    header('Location: ../../index.php?error=' . rawurlencode('Keine Berechtigung.'));
    exit;
}

$success = (string) ($_GET['success'] ?? '');
$error = (string) ($_GET['error'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_ops_sla'])) {
    OpsService::saveSla($_POST);
    $success = 'Betriebsangaben gespeichert.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_ops_incident'])) {
    $res = OpsService::addIncident($_POST, (int) ($_SESSION['user_id'] ?? 0));
    if (!empty($res['ok'])) {
        $success = (string) $res['message'];
    } else {
        $error = (string) ($res['message'] ?? 'Speichern fehlgeschlagen.');
    }
}

$sla = OpsService::getSla();
$snap = OpsService::questionnaireSnapshot();
$incidents = OpsService::listIncidents(40);
$csrf = class_exists('SystemControl') ? SystemControl::csrfToken() : '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Betrieb und Wiederherstellung - MasterDesk Pro</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Betrieb und Wiederherstellung</h1>
    </div>
    <div class="settings-section" style="max-width:960px;">
        <?php if ($success !== ''): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <p class="hint">
            Angaben der <strong>Anwendung</strong> (MasterDesk). Infrastruktur, Serverstandort, Rechenzentrum
            und Firewall/WAF am Perimeter liegen im Verantwortungsbereich des Hosters.
            Keine ISO-27001-Behauptung, keine Perimeter-WAF als Leistung dieser Software.
        </p>

        <div class="settings-section">
            <h3>Fragebogen aus Systemdaten</h3>
            <p class="hint">
                PDF mit Mandantentrennung, MFA-Status, Backup-Rhythmus, Wartungsfenster und dem gepflegten
                Datenstandort. Werte kommen aus den Einstellungen, nicht aus Werbeaussagen.
            </p>
            <ul>
                <li><strong>Mandantentrennung:</strong> <?php echo htmlspecialchars((string) $snap['tenant']); ?></li>
                <li><strong>MFA:</strong> <?php echo !empty($snap['mfa_global']) ? 'global verpflichtend' : 'nicht global verpflichtend'; ?>,
                    <?php echo (int) $snap['mfa_users_enabled']; ?> von <?php echo (int) $snap['users_active']; ?> aktiven Konten eingerichtet.</li>
                <li><strong>Backup:</strong> <?php echo !empty($snap['backup_enabled']) ? 'aktiv' : 'Automatik aus'; ?>,
                    täglich <?php echo htmlspecialchars((string) $snap['backup_time']); ?>,
                    <?php echo (int) $snap['backup_retention']; ?> Generationen.</li>
            </ul>
            <p><a class="btn btn-primary" href="questionnaire_pdf.php">Fragebogen als PDF herunterladen</a></p>
        </div>

        <form method="POST">
            <input type="hidden" name="save_ops_sla" value="1">
            <?php if ($csrf !== ''): ?><input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>"><?php endif; ?>

            <div class="settings-section">
                <h3>Datenstandort / Hoster (Angabe der Installation)</h3>
                <p class="hint">Pflegefeld – die Software behauptet keinen Standort von sich aus.</p>
                <div class="form-row">
                    <div class="form-group">
                        <label for="ops_data_location">Datenstandort / Region</label>
                        <input type="text" id="ops_data_location" name="ops_data_location" value="<?php echo htmlspecialchars($sla['data_location']); ?>" placeholder="z. B. Österreich, Wien">
                    </div>
                    <div class="form-group">
                        <label for="ops_hoster_name">Hoster / Anbieter</label>
                        <input type="text" id="ops_hoster_name" name="ops_hoster_name" value="<?php echo htmlspecialchars($sla['hoster_name']); ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label for="ops_hoster_region">Hoster-Region (optional)</label>
                    <input type="text" id="ops_hoster_region" name="ops_hoster_region" value="<?php echo htmlspecialchars($sla['hoster_region']); ?>">
                </div>
            </div>

            <div class="settings-section">
                <h3>SLAs der Anwendung</h3>
                <p class="hint">
                    Gilt für Support und Wiederherstellung der <strong>Software</strong>.
                    Verfügbarkeit von Strom, Kühlung, Netz und Rechenzentrum liegt im Verantwortungsbereich des Hosters.
                </p>
                <div class="form-group">
                    <label for="ops_support_hours">Supportzeiten</label>
                    <input type="text" id="ops_support_hours" name="ops_support_hours" value="<?php echo htmlspecialchars($sla['support_hours']); ?>">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="ops_reaction_hours">Reaktionszeit (Stunden, Anwendung)</label>
                        <input type="number" id="ops_reaction_hours" name="ops_reaction_hours" min="1" max="168" value="<?php echo htmlspecialchars($sla['reaction_hours']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="ops_rto_hours">RTO Anwendung (Stunden, Ziel)</label>
                        <input type="number" id="ops_rto_hours" name="ops_rto_hours" min="1" max="168" value="<?php echo htmlspecialchars($sla['rto_hours']); ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label for="ops_maintenance_windows">Geplante Wartungsfenster der Anwendung</label>
                    <textarea id="ops_maintenance_windows" name="ops_maintenance_windows" rows="3"><?php echo htmlspecialchars($sla['maintenance_windows']); ?></textarea>
                </div>
                <p class="hint"><?php echo htmlspecialchars(OpsService::rpoText()); ?></p>
                <p class="hint"><?php echo htmlspecialchars(OpsService::rtoText()); ?></p>
                <p class="hint">
                    Wartungsfenster konkret planen:
                    <a href="../system/index.php">Verwaltung → Systemwartung</a>
                    (Administratoren und Masteruser).
                </p>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Betrieb speichern</button>
            </div>
        </form>

        <div class="settings-section">
            <h3>Störungs- und Wiederherstellungsprotokoll</h3>
            <p class="hint">Kurze interne Dokumentation von Anwendungsstörungen. Infrastruktur-Incidents des Hosters gehören in dessen Verfahren.</p>
            <form method="POST">
                <input type="hidden" name="save_ops_incident" value="1">
                <div class="form-group">
                    <label for="incident_title">Kurzbezeichnung *</label>
                    <input type="text" id="incident_title" name="incident_title" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="incident_started_at">Beginn</label>
                        <input type="datetime-local" id="incident_started_at" name="incident_started_at">
                    </div>
                    <div class="form-group">
                        <label for="incident_resolved_at">Wiederherstellung</label>
                        <input type="datetime-local" id="incident_resolved_at" name="incident_resolved_at">
                    </div>
                </div>
                <div class="form-group">
                    <label for="incident_impact">Auswirkung</label>
                    <textarea id="incident_impact" name="incident_impact" rows="2"></textarea>
                </div>
                <div class="form-group">
                    <label for="incident_actions">Maßnahmen / Restore</label>
                    <textarea id="incident_actions" name="incident_actions" rows="2" placeholder="z. B. Backup eingespielt, Benutzer informiert"></textarea>
                </div>
                <button type="submit" class="btn btn-secondary">Protokoll speichern</button>
            </form>
            <?php if ($incidents !== []): ?>
                <table class="data-table" style="margin-top:16px;">
                    <thead>
                        <tr>
                            <th>Erfasst</th>
                            <th>Titel</th>
                            <th>Beginn</th>
                            <th>Ende</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($incidents as $inc): ?>
                        <tr>
                            <td><?php echo htmlspecialchars((string) ($inc['created_at'] ?? '')); ?></td>
                            <td>
                                <?php echo htmlspecialchars((string) ($inc['title'] ?? '')); ?>
                                <?php if (!empty($inc['impact'])): ?>
                                    <div class="hint"><?php echo htmlspecialchars((string) $inc['impact']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars((string) ($inc['started_at'] ?? '–')); ?></td>
                            <td><?php echo htmlspecialchars((string) ($inc['resolved_at'] ?? '–')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <p class="hint">
            Weitere Texte (AVV, TOM, VVT, Datenschutz) unter
            <a href="../settings/index.php?tab=privacy">Verwaltung → Einstellungen → Datenschutz</a>.
            Backups unter
            <a href="../settings/index.php?tab=backup">System-Backup</a>.
            Sicherheit unter
            <a href="../settings/index.php?tab=security">Sicherheit</a>.
            Hilfe:
            <a href="../help/index.php#betrieb">Benutzerhandbuch, Betrieb</a>.
        </p>
        <?php include __DIR__ . '/../help/betrieb_section.php'; ?>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
