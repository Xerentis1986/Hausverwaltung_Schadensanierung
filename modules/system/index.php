<?php
/**
 * Systemwartung – Administratoren und Masteruser.
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/system_control.php';

initDatabase();
Auth::requireLogin();
SystemControl::boot();

if (!Auth::canOperateSystemControl()) {
    header('Location: ../../index.php?error=no_permission');
    exit;
}

$success = (string) ($_GET['success'] ?? '');
$error = (string) ($_GET['error'] ?? '');
$csrf = SystemControl::csrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!SystemControl::csrfCheck($_POST['csrf'] ?? '')) {
        header('Location: index.php?error=' . rawurlencode('CSRF-Token ungültig.'));
        exit;
    }
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    if (!empty($_POST['start_maintenance'])) {
        $result = SystemControl::startMaintenance(
            (string) ($_POST['message'] ?? ''),
            (string) ($_POST['starts_at'] ?? ''),
            (string) ($_POST['ends_at'] ?? ''),
            $uid
        );
        $param = !empty($result['ok']) ? 'success' : 'error';
        header('Location: index.php?' . $param . '=' . rawurlencode((string) $result['message']));
        exit;
    }
    if (!empty($_POST['end_maintenance'])) {
        $result = SystemControl::endMaintenance($uid);
        $param = !empty($result['ok']) ? 'success' : 'error';
        header('Location: index.php?' . $param . '=' . rawurlencode((string) $result['message']));
        exit;
    }
    if (!empty($_POST['force_save_logout'])) {
        $result = SystemControl::triggerForceSaveLogout($uid);
        $param = !empty($result['ok']) ? 'success' : 'error';
        header('Location: index.php?' . $param . '=' . rawurlencode((string) $result['message']));
        exit;
    }
    header('Location: index.php');
    exit;
}

$maintenance = SystemControl::activeMaintenance();
$nowLocal = date('Y-m-d\TH:i');
$defaultFrom = $nowLocal;
$defaultTo = date('Y-m-d\TH:i', time() + 3600);
if ($maintenance) {
    $defaultFrom = $maintenance['starts_at'] !== '' ? date('Y-m-d\TH:i', strtotime($maintenance['starts_at'])) : $defaultFrom;
    $defaultTo = $maintenance['ends_at'] !== '' ? date('Y-m-d\TH:i', strtotime($maintenance['ends_at'])) : $defaultTo;
}

$recentEvents = [];
$diagPreview = ['errors' => [], 'warnings' => [], 'client_errors' => [], 'actions' => []];
if (SystemControl::tablesReady()) {
    try {
        $recentEvents = db()->fetchAll(
            'SELECT event_type, message, starts_at, ends_at, execute_at, is_active, created_at
             FROM system_events ORDER BY id DESC LIMIT 8'
        ) ?: [];
    } catch (Throwable $e) {
        $recentEvents = [];
    }
    $diagPreview = SystemControl::previewDiagnostics();
}

$eventLabels = [
    'maintenance' => 'Wartungsfenster',
    'maintenance_end' => 'Wartung beendet',
    'force_save_logout' => 'Alle abmelden',
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Systemwartung - MasterDesk Pro</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../../assets/css/system_control.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Systemwartung</h1>
    </div>
    <p class="hint">Administratoren und der Masteruser sehen diese Seite. Andere Rollen haben keinen Zugriff.</p>

    <?php if ($success): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <div class="settings-section sysctrl-card">
        <?php
        $presenceTitle = 'Benutzer online';
        $presenceHint = 'Alle Benutzer inkl. Administratoren. Online = letzte Aktivität vor weniger als 2 Minuten.';
        include __DIR__ . '/../../templates/partials/presence_panel.php';
        ?>
    </div>

    <div class="settings-section sysctrl-card">
        <h3>Broadcast und Wartungsfenster</h3>
        <p class="hint">
            Nachricht geht per E-Mail an alle aktiven Benutzer.
            Im Zeitraum Von–Bis haben Administratoren und der Masteruser Zugang. Andere werden am Login geblockt;
            bereits Eingeloggte sehen ein Sperr-Modal und können das CRM nicht weiter bedienen.
        </p>
        <?php if ($maintenance): ?>
            <div class="alert <?php echo !empty($maintenance['active']) ? 'alert-error' : 'alert-success'; ?>">
                <?php if (!empty($maintenance['active'])): ?>
                    Wartung <strong>aktiv</strong>
                <?php elseif (!empty($maintenance['scheduled'])): ?>
                    Wartung <strong>geplant</strong>
                <?php else: ?>
                    Letztes Fenster (nicht mehr im Zeitraum)
                <?php endif; ?>
                · <?php echo htmlspecialchars(date('d.m.Y H:i', strtotime($maintenance['starts_at']))); ?>
                – <?php echo htmlspecialchars(date('d.m.Y H:i', strtotime($maintenance['ends_at']))); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="index.php">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
            <div class="form-group">
                <label for="sys_message">Nachricht an alle Benutzer</label>
                <textarea id="sys_message" name="message" rows="5" required><?php echo htmlspecialchars((string) ($maintenance['message'] ?? '')); ?></textarea>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="sys_from">Von</label>
                    <input type="datetime-local" id="sys_from" name="starts_at" value="<?php echo htmlspecialchars($defaultFrom); ?>" required>
                </div>
                <div class="form-group">
                    <label for="sys_to">Bis</label>
                    <input type="datetime-local" id="sys_to" name="ends_at" value="<?php echo htmlspecialchars($defaultTo); ?>" required>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" name="start_maintenance" value="1" class="btn btn-primary">Wartung aktivieren</button>
                <button type="submit" name="end_maintenance" value="1" class="btn btn-secondary" formnovalidate>Wartung beenden</button>
            </div>
        </form>
    </div>

    <div class="settings-section sysctrl-card">
        <h3>Arbeiten speichern und alle abmelden</h3>
        <p class="hint">
            Sendet das Ereignis <code>force_save_logout</code> an alle Clients.
            Offene Formulare werden bestmöglich automatisch gespeichert (10 Sekunden),
            danach werden andere Benutzer serverseitig abgemeldet. Administratoren und der Masteruser bleiben eingeloggt.
        </p>
        <form method="POST" action="index.php" onsubmit="return confirm('Alle anderen Benutzer in 10 Sekunden abmelden? Offene Formulare werden zuvor gespeichert.');">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
            <button type="submit" name="force_save_logout" value="1" class="btn btn-danger">Arbeiten speichern und alle abmelden</button>
        </form>
    </div>

    <div class="settings-section sysctrl-card">
        <h3>Diagnose-Protokoll</h3>
        <p class="hint">
            Enthält PHP-Fehler (mit Datei/Zeile/Stack), Client-Fehler, Aktionen
            (Methode, Status, Dauer, Referrer, Doppel-POST) sowie Wartungs-/Logout-Ereignisse
            inkl. <code>is_active</code>. Zusätzlich: Application/Error, Audit und Integration
            (getrennt; Audit nicht mit Aktions-Logs vermischen).
            Pro Eintrag: User-Agent, OS, Browser, Gerät
            und bei JS-Fehlern Bildschirm (Breite×Höhe, DPR).
            Keine Passwörter, Tokens, SMTP-Geheimnisse, Cookies, IPs oder Belegtexte.
            Technische Logs <?php echo (int) CRM_SYSTEM_CONTROL_RETENTION_DAYS; ?> Tage;
            Audit länger (betrieblich konfigurierbar über
            <code>system_settings.audit_log_retention_days</code>, keine rechtliche Frist).
        </p>
        <p class="hint"><strong>So nutzen:</strong> Datei herunterladen und hier in den Chat ziehen, damit ein Agent den Fehler nachvollziehen kann.</p>
        <form method="GET" action="export.php" class="sysctrl-export">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
            <label class="sysctrl-export-filter">
                <input type="checkbox" name="errors_only" value="1">
                Nur Fehler
            </label>
            <label class="sysctrl-export-filter">
                Kanal
                <select name="channel">
                    <option value="all">Alle</option>
                    <option value="application">Application/Error</option>
                    <option value="audit">Audit</option>
                    <option value="integration">Integration</option>
                    <option value="diagnostics">Diagnose (alt)</option>
                </select>
            </label>
            <label class="sysctrl-export-filter">
                Level
                <select name="level">
                    <option value="">alle</option>
                    <option value="DEBUG">DEBUG</option>
                    <option value="INFO">INFO</option>
                    <option value="WARNING">WARNING</option>
                    <option value="ERROR">ERROR</option>
                    <option value="CRITICAL">CRITICAL</option>
                </select>
            </label>
            <label class="sysctrl-export-filter">
                Modul
                <input type="text" name="module" maxlength="80" placeholder="z. B. invoices">
            </label>
            <button type="submit" class="btn btn-primary">Protokoll exportieren</button>
        </form>

        <?php
        $previewBlocks = [
            'errors' => 'Fehler',
            'warnings' => 'Warnungen',
            'client_errors' => 'Client-Fehler',
            'actions' => 'Aktionen',
            'application' => 'Application/Error',
            'audit' => 'Audit',
            'integration' => 'Integration',
        ];
        $hasPreview = false;
        foreach ($previewBlocks as $key => $label) {
            if (!empty($diagPreview[$key])) {
                $hasPreview = true;
                break;
            }
        }
        ?>
        <?php if ($hasPreview): ?>
            <div class="sysctrl-preview">
                <h4>Vorschau (letzte Einträge)</h4>
                <?php foreach ($previewBlocks as $key => $label): ?>
                    <?php if (empty($diagPreview[$key])) { continue; } ?>
                    <p class="sysctrl-preview-label"><?php echo htmlspecialchars($label); ?></p>
                    <div class="sysctrl-preview-table-wrap">
                    <table class="data-table sysctrl-preview-table">
                        <thead>
                            <tr>
                                <th>Zeit</th>
                                <th>User</th>
                                <th><?php echo $key === 'actions' ? 'Aktion' : 'Meldung'; ?></th>
                                <th>Umgebung</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($diagPreview[$key] as $row): ?>
                            <tr>
                                <td><?php echo htmlspecialchars(!empty($row['created_at']) ? date('d.m. H:i', strtotime((string) $row['created_at'])) : '–'); ?></td>
                                <td><?php echo htmlspecialchars((string) ($row['username'] ?? '–')); ?></td>
                                <td>
                                    <?php
                                    if ($key === 'actions' || $key === 'audit' || $key === 'integration') {
                                        if ($key === 'audit') {
                                            echo htmlspecialchars(trim(($row['action'] ?? '') . ' ' . ($row['entity_type'] ?? '') . ' ' . ($row['entity_id'] ?? '')));
                                        } elseif ($key === 'integration') {
                                            echo htmlspecialchars(trim(($row['channel'] ?? '') . ' ' . ($row['direction'] ?? '') . ' / ' . ($row['action'] ?? '') . ' · ' . ($row['result'] ?? ''), ' /·'));
                                        } else {
                                            echo htmlspecialchars(trim(($row['module'] ?? '') . ' / ' . ($row['action'] ?? ''), ' /'));
                                        }
                                        $metaBits = [];
                                        if (!empty($row['http_method'])) {
                                            $metaBits[] = (string) $row['http_method'];
                                        }
                                        if (isset($row['http_status']) && $row['http_status'] !== '' && $row['http_status'] !== null) {
                                            $metaBits[] = (string) $row['http_status'];
                                        }
                                        if (isset($row['duration_ms']) && $row['duration_ms'] !== '' && $row['duration_ms'] !== null) {
                                            $metaBits[] = ((int) $row['duration_ms']) . ' ms';
                                        }
                                        if (!empty($row['external_status'])) {
                                            $metaBits[] = (string) $row['external_status'];
                                        }
                                        if ($metaBits) {
                                            echo '<span class="sysctrl-preview-meta">' . htmlspecialchars(implode(' · ', $metaBits)) . '</span>';
                                        }
                                    } else {
                                        echo htmlspecialchars((string) ($row['message'] ?? ''));
                                        if (!empty($row['file'])) {
                                            echo '<span class="sysctrl-preview-meta">' . htmlspecialchars((string) $row['file'] . (!empty($row['line']) ? ':' . $row['line'] : '')) . '</span>';
                                        }
                                    }
                                    ?>
                                </td>
                                <td><?php echo htmlspecialchars(SystemControl::formatClientEnv($row)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="hint">Noch keine Diagnose-Einträge. Neue Fehler und Aktionen erscheinen hier mit OS/Browser.</p>
        <?php endif; ?>
    </div>

    <?php if ($recentEvents): ?>
    <div class="settings-section sysctrl-card">
        <h3>Letzte Systemereignisse</h3>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Zeit</th>
                    <th>Typ</th>
                    <th>Zeitraum / Ausführung</th>
                    <th>Aktiv</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recentEvents as $ev): ?>
                <tr>
                    <td><?php echo htmlspecialchars(date('d.m.Y H:i', strtotime((string) $ev['created_at']))); ?></td>
                    <td><?php echo htmlspecialchars($eventLabels[$ev['event_type']] ?? (string) $ev['event_type']); ?></td>
                    <td>
                        <?php
                        if (!empty($ev['starts_at']) || !empty($ev['ends_at'])) {
                            echo htmlspecialchars(trim(($ev['starts_at'] ?? '') . ' – ' . ($ev['ends_at'] ?? '')));
                        } elseif (!empty($ev['execute_at'])) {
                            echo htmlspecialchars((string) $ev['execute_at']);
                        } else {
                            echo '–';
                        }
                        ?>
                    </td>
                    <td><?php echo !empty($ev['is_active']) ? 'ja' : 'nein'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
