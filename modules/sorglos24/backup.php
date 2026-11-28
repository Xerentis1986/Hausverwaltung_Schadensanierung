<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/onedrive_backup.php';

initDatabase();
Auth::requireLogin();
if (!Auth::isAdmin()) {
    http_response_code(403);
    echo 'Nur für Administratoren.';
    exit;
}

if (($_GET['dump'] ?? '') === '1') {
    if (!defined('DB_NAME') || !defined('DB_USER')) {
        echo 'Datenbankzugang fehlt.';
        exit;
    }
    $file = tempnam(sys_get_temp_dir(), 'mdbak');
    $host = defined('DB_HOST') ? DB_HOST : 'localhost';
    $cmd = 'mysqldump --single-transaction --host=' . escapeshellarg($host)
        . ' --user=' . escapeshellarg(DB_USER)
        . ' ' . escapeshellarg(DB_NAME);
    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $file, 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $descriptors, $pipes, null, ['MYSQL_PWD' => defined('DB_PASS') ? DB_PASS : '']);
    if (!is_resource($proc)) {
        echo 'Sicherung konnte nicht gestartet werden.';
        exit;
    }
    fclose($pipes[0]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    if ($code !== 0 || !is_file($file) || filesize($file) < 20) {
        @unlink($file);
        echo 'Sicherung fehlgeschlagen.';
        exit;
    }
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="masterdesk-' . date('Ymd-His') . '.sql"');
    readfile($file);
    unlink($file);
    exit;
}

$flash = '';
$flashError = '';
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!OneDriveBackup::csrfCheck((string) ($_POST['csrf'] ?? ''))) {
            $flashError = 'Das Formular ist abgelaufen. Bitte die Seite neu laden.';
        } else {
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'save' || $action === 'connect') {
                OneDriveBackup::saveFromRequest($_POST);
                if ($action === 'connect') {
                    header('Location: ' . OneDriveBackup::beginAuthorization());
                    exit;
                }
                $flash = 'Die Einstellungen wurden gespeichert. Das Geheimnis wird nicht wieder angezeigt.';
            } elseif ($action === 'disconnect') {
                OneDriveBackup::disconnect();
                $flash = 'Die OneDrive-Verbindung wurde getrennt.';
            } elseif ($action === 'upload') {
                $result = OneDriveBackup::run();
                if (!empty($result['ok'])) {
                    $flash = (string) $result['message'];
                } else {
                    $flashError = (string) $result['message'];
                }
            }
        }
    }
} catch (Throwable $e) {
    $flashError = OneDriveBackup::safeMessage($e);
}

try {
    $view = OneDriveBackup::publicView();
} catch (Throwable $e) {
    $view = [
        'phase' => 'offen',
        'client_id' => '',
        'tenant_id' => '',
        'redirect_uri' => 'https://masterdesk.codekreativ.at/modules/sorglos24/onedrive_callback.php',
        'folder' => 'Sorglos24/Sicherung',
        'secret_set' => false,
        'connected' => false,
        'connected_at' => '',
        'last_run_at' => '',
        'last_status' => '',
        'last_message' => '',
        'last_file' => '',
        'last_bytes' => 0,
        'suggested_redirect' => 'https://masterdesk.codekreativ.at/modules/sorglos24/onedrive_callback.php',
        'cron_line' => '',
        'load_error' => OneDriveBackup::safeMessage($e),
    ];
}

if ($view['load_error'] !== '' && $flashError === '') {
    $flashError = (string) $view['load_error'];
}
if ((string) ($_GET['connected'] ?? '') === '1' && $flash === '' && $flashError === '') {
    $flash = 'OneDrive ist verbunden.';
}
if ((string) ($_GET['connected'] ?? '') === '0' && $flashError === '') {
    $flashError = $view['last_message'] !== ''
        ? (string) $view['last_message']
        : 'Die Verbindung mit OneDrive ist fehlgeschlagen.';
}

$phaseLabel = [
    'offen' => 'Nicht eingerichtet',
    'zugangsdaten' => 'Zugangsdaten gespeichert, noch nicht verbunden',
    'verbunden' => 'Verbunden',
][$view['phase']] ?? 'Nicht eingerichtet';

if (!function_exists('onedrive_h')) {
    function onedrive_h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$csrf = OneDriveBackup::csrfToken();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sicherung</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header"><h1>Sicherung</h1></div>
    <?php if ($flash): ?><div class="alert alert-success"><?php echo onedrive_h($flash); ?></div><?php endif; ?>
    <?php if ($flashError): ?><div class="alert alert-error"><?php echo onedrive_h($flashError); ?></div><?php endif; ?>

    <div class="form-section">
        <h3>Lokal auf NAS oder PC</h3>
        <ol>
            <li>Den SQL-Abzug herunterladen und die Dateien unter <code>uploads/</code> kopieren.</li>
            <li>Beides auf dem Windows-PC in einen Ordner legen, den die Sicherung auf das NAS schreibt.</li>
            <li>In der Windows-Sicherung diesen Ordner als Quelle wählen. Das Ziel ist das NAS oder eine zweite Festplatte, nicht dieselbe SSD des Servers.</li>
        </ol>
        <p><a class="btn btn-primary" href="backup.php?dump=1">Datenbankabzug herunterladen</a></p>
        <p class="hint">Dieser Abzug bleibt der manuelle Weg für die Windows-Sicherung. Die nächtliche Kopie nach OneDrive steht unten, sobald das Microsoft-Konto der Auftraggeberin verbunden ist.</p>
    </div>

    <div class="form-section">
        <h3>OneDrive</h3>
        <p>Zustand: <strong><?php echo onedrive_h($phaseLabel); ?></strong></p>
        <?php if ($view['phase'] === 'offen'): ?>
            <p class="hint">Es ist noch keine Anwendungs-ID hinterlegt. Die Seite bleibt in diesem Einrichtungszustand, bis die Werte aus dem Microsoft-Portal der Auftraggeberin eingetragen sind. Es wird kein CodeKreativ-Konto verwendet.</p>
        <?php endif; ?>
        <?php if ($view['connected']): ?>
            <p class="hint">Verbunden seit <?php echo onedrive_h($view['connected_at']); ?>.</p>
        <?php endif; ?>
        <?php if ($view['last_message'] !== ''): ?>
            <p class="hint">
                Letzte Meldung<?php echo $view['last_run_at'] !== '' ? ' (' . onedrive_h($view['last_run_at']) . ')' : ''; ?>:
                <?php echo onedrive_h($view['last_message']); ?>
                <?php if ($view['last_file'] !== ''): ?>
                    Datei <?php echo onedrive_h($view['last_file']); ?>, <?php echo onedrive_h(OneDriveBackup::formatBytes((int) $view['last_bytes'])); ?>.
                <?php endif; ?>
            </p>
        <?php else: ?>
            <p class="hint">Es gibt noch keine Sicherungsmeldung.</p>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf" value="<?php echo onedrive_h($csrf); ?>">
            <div class="form-group">
                <label for="client_id">Anwendungs-ID (Client ID)</label>
                <input type="text" id="client_id" name="client_id" value="<?php echo onedrive_h($view['client_id']); ?>" maxlength="36" autocomplete="off" spellcheck="false">
            </div>
            <div class="form-group">
                <label for="tenant_id">Verzeichnis-ID (Tenant)</label>
                <input type="text" id="tenant_id" name="tenant_id" value="<?php echo onedrive_h($view['tenant_id']); ?>" maxlength="64" autocomplete="off" spellcheck="false">
            </div>
            <div class="form-group">
                <label for="client_secret">Client Secret</label>
                <input type="password" id="client_secret" name="client_secret" value="" maxlength="200" autocomplete="new-password" placeholder="<?php echo $view['secret_set'] ? 'bleibt gespeichert, nur bei Wechsel ausfüllen' : ''; ?>">
                <p class="hint"><?php echo $view['secret_set'] ? 'Ein Geheimnis ist hinterlegt und wird nicht angezeigt.' : 'Noch kein Geheimnis hinterlegt.'; ?> Nur ein neu eingegebenes Geheimnis wird geschrieben.</p>
            </div>
            <div class="form-group">
                <label for="redirect_uri">Redirect-URI</label>
                <input type="url" id="redirect_uri" name="redirect_uri" value="<?php echo onedrive_h($view['redirect_uri']); ?>" maxlength="500">
                <p class="hint">Dieselbe Adresse im Microsoft-Portal unter der Plattform „Web“ eintragen: <?php echo onedrive_h($view['suggested_redirect']); ?></p>
            </div>
            <div class="form-group">
                <label for="folder">Zielordner in OneDrive</label>
                <input type="text" id="folder" name="folder" value="<?php echo onedrive_h($view['folder']); ?>" maxlength="200">
            </div>
            <button class="btn btn-secondary" type="submit" name="action" value="save">Einstellungen speichern</button>
            <button class="btn btn-primary" type="submit" name="action" value="connect">Mit OneDrive verbinden</button>
        </form>

        <p class="hint">Anmeldung über das Microsoft-365-Konto der Auftraggeberin, Authorization Code mit Refresh Token. Berechtigung: Files.ReadWrite und offline_access, delegiert. Kein Kennwort der Auftraggeberin in dieser Software.</p>
        <ol>
            <li>App-Registrierung im Microsoft-Portal der Auftraggeberin, Plattform Web.</li>
            <li>Redirect-URI exakt wie oben eintragen.</li>
            <li>Geheimen Clientschlüssel anlegen und hier einmal eintragen.</li>
            <li>Delegierte Berechtigung Files.ReadWrite hinzufügen. offline_access ist für den Refresh Token nötig. Falls der Mandant es verlangt, Administratoreinwilligung erteilen.</li>
            <li>Anwendungs-ID und Verzeichnis-ID hier speichern und „Mit OneDrive verbinden“ starten.</li>
        </ol>

        <?php if ($view['connected']): ?>
        <form method="post" style="margin-top:16px;">
            <input type="hidden" name="csrf" value="<?php echo onedrive_h($csrf); ?>">
            <button class="btn btn-primary" type="submit" name="action" value="upload">Jetzt nach OneDrive sichern</button>
            <button class="btn btn-secondary" type="submit" name="action" value="disconnect">Verbindung trennen</button>
            <p class="hint">Der Lauf kopiert den Datenbankabzug und den Dokumentenordner (Projektdokumente und Fotos der Arbeitsberichte). Das übrige Webverzeichnis, node_modules und vendor bleiben draußen. Das Fenster bis zur Meldung geöffnet lassen.</p>
        </form>
        <?php else: ?>
        <form method="post" style="margin-top:16px;">
            <input type="hidden" name="csrf" value="<?php echo onedrive_h($csrf); ?>">
            <button class="btn btn-secondary" type="submit" name="action" value="upload">Jetzt nach OneDrive sichern</button>
            <p class="hint">Ohne Verbindung bleibt der Lauf stehen und schreibt die Meldung hierher. Es wird nichts stillschweigend übersprungen.</p>
        </form>
        <?php endif; ?>
    </div>

    <div class="form-section">
        <h3>Nächtlicher Lauf</h3>
        <p class="hint">Root setzt diesen Crontab-Eintrag. Er startet nur das Sicherungsskript und fasst keine anderen Dienste an.</p>
        <pre style="background:#f4f4f4;padding:12px;border-radius:6px;overflow:auto;"><?php echo onedrive_h($view['cron_line']); ?></pre>
        <p class="hint">Aufruf von Hand: <code>php cron/onedrive_backup.php</code> im Projektverzeichnis. Erfolg und Fehler erscheinen oben als letzte Meldung. Der Dateiname enthält Datum und Uhrzeit.</p>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
