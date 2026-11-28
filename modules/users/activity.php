<?php
/**
 * Aktivitätsprotokoll – nur Master
 */
declare(strict_types=1);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/user_activity.class.php';

initDatabase();
Auth::requireLogin();
if (!Auth::isMasterUser()) {
    header('Location: ../../index.php?error=' . rawurlencode('Keine Berechtigung.'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'prune') {
    $deleted = UserActivity::prune(90);
    header('Location: activity.php?success=' . rawurlencode($deleted . ' Einträge älter als 90 Tage gelöscht.'));
    exit;
}

$filters = [
    'user_id' => (int) ($_GET['user_id'] ?? 0) ?: null,
    'ip' => trim((string) ($_GET['ip'] ?? '')),
    'event_type' => trim((string) ($_GET['event_type'] ?? '')),
    'q' => trim((string) ($_GET['q'] ?? '')),
    'from' => trim((string) ($_GET['from'] ?? '')),
    'to' => trim((string) ($_GET['to'] ?? '')),
    'hide_master' => !empty($_GET['hide_master']),
];

$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = 80;
$offset = ($page - 1) * $limit;
$result = UserActivity::search($filters, $limit, $offset);
$total = $result['total'];
$totalPages = max(1, (int) ceil($total / $limit));
$stats = UserActivity::stats(24);
$online = UserActivity::online(8);
$topIps = UserActivity::topIps(7);
$users = Auth::getAllUsers('username ASC');
$success = trim((string) ($_GET['success'] ?? ''));

$eventOptions = [
    '' => 'Alle Ereignisse',
    'login' => 'Login',
    'login_demo' => 'Demo-Login',
    'login_api' => 'API-Login',
    'login_failed' => 'Login fehlgeschlagen',
    'logout' => 'Logout',
    'page_view' => 'Seite',
    'form_post' => 'Formular',
];

$queryBase = $_GET;
unset($queryBase['page'], $queryBase['success']);

function activity_qs(array $base, array $extra = []): string
{
    $q = array_merge($base, $extra);
    foreach ($q as $k => $v) {
        if ($v === null || $v === '' || $v === false) {
            unset($q[$k]);
        }
    }
    return $q === [] ? '' : '?' . http_build_query($q);
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aktivitätsprotokoll - MasterDesk Pro</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .act-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; margin-bottom: 18px; }
        .act-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; }
        .act-card strong { display: block; font-size: 22px; line-height: 1.2; }
        .act-card span { color: #64748b; font-size: 13px; }
        .act-split { display: grid; grid-template-columns: 1.4fr .8fr; gap: 16px; margin-bottom: 18px; }
        .act-panel { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; }
        .act-panel h3 { margin: 0 0 10px; font-size: 16px; }
        .act-ip { font-family: ui-monospace, Consolas, monospace; }
        .act-type { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 650; background: #eef2ff; color: #3730a3; }
        .act-type.is-fail { background: #fef2f2; color: #991b1b; }
        .act-type.is-login { background: #ecfdf5; color: #065f46; }
        .act-details { max-width: 420px; white-space: pre-wrap; word-break: break-word; font-size: 12px; color: #334155; }
        .act-filter { display: flex; flex-wrap: wrap; gap: 8px; align-items: end; margin-bottom: 14px; }
        .act-filter .form-group { margin: 0; }
        .act-filter input, .act-filter select { min-width: 140px; }
        @media (max-width: 1100px) {
            .act-grid, .act-split { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 720px) {
            .act-grid, .act-split { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1>Aktivitätsprotokoll</h1>
        <form method="post" onsubmit="return confirm('Einträge älter als 90 Tage wirklich löschen?');">
            <input type="hidden" name="action" value="prune">
            <button type="submit" class="btn btn-secondary">Älter als 90 Tage löschen</button>
        </form>
    </div>
    <p class="hint">Nur für Master sichtbar. Passwörter und Schlüssel werden nicht gespeichert. Jede Seite und jedes Formular der angemeldeten Benutzer wird mit IP, Gerät und Browser erfasst.</p>

    <?php if ($success !== ''): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>

    <div class="act-grid">
        <div class="act-card"><strong><?php echo (int) $stats['events']; ?></strong><span>Ereignisse (24 Std.)</span></div>
        <div class="act-card"><strong><?php echo (int) $stats['users']; ?></strong><span>Aktive Benutzer</span></div>
        <div class="act-card"><strong><?php echo (int) $stats['ips']; ?></strong><span>Unterschiedliche IPs</span></div>
        <div class="act-card"><strong><?php echo (int) $stats['logins']; ?></strong><span>Logins</span></div>
        <div class="act-card"><strong><?php echo (int) $stats['failed']; ?></strong><span>Fehlgeschlagene Logins</span></div>
    </div>

    <div class="act-split">
        <div class="act-panel">
            <h3>Gerade aktiv (letzte 8 Minuten)</h3>
            <?php if ($online === []): ?>
                <p class="hint">Niemand ist gerade aktiv.</p>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr><th>Benutzer</th><th>IP</th><th>Gerät</th><th>Zuletzt</th><th>Seite</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($online as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars(trim((string) ($row['display_name'] ?? '')) ?: (string) ($row['username'] ?? '—')); ?></td>
                            <td class="act-ip"><a href="activity.php<?php echo htmlspecialchars(activity_qs(['ip' => $row['ip'] ?? ''])); ?>"><?php echo htmlspecialchars((string) ($row['ip'] ?? '')); ?></a></td>
                            <td><?php echo htmlspecialchars((string) ($row['device'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(date('d.m.Y H:i:s', strtotime((string) $row['last_seen']))); ?></td>
                            <td><?php echo htmlspecialchars((string) ($row['last_uri'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <div class="act-panel">
            <h3>Häufigste IPs (7 Tage)</h3>
            <?php if ($topIps === []): ?>
                <p class="hint">Noch keine IP-Daten.</p>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr><th>IP</th><th>Zugriffe</th><th>User</th><th>Fail</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($topIps as $ipRow): ?>
                        <tr>
                            <td class="act-ip"><a href="activity.php<?php echo htmlspecialchars(activity_qs(['ip' => $ipRow['ip'] ?? ''])); ?>"><?php echo htmlspecialchars((string) ($ipRow['ip'] ?? '')); ?></a></td>
                            <td><?php echo (int) ($ipRow['hits'] ?? 0); ?></td>
                            <td><?php echo (int) ($ipRow['users'] ?? 0); ?></td>
                            <td><?php echo (int) ($ipRow['failed'] ?? 0); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <form method="get" class="act-filter filter-form">
        <div class="form-group">
            <label>Benutzer</label>
            <select name="user_id">
                <option value="">Alle</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?php echo (int) $u['id']; ?>" <?php echo (int) ($filters['user_id'] ?? 0) === (int) $u['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars(trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: (string) $u['username']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Ereignis</label>
            <select name="event_type">
                <?php foreach ($eventOptions as $val => $label): ?>
                    <option value="<?php echo htmlspecialchars($val); ?>" <?php echo $filters['event_type'] === $val ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>IP</label>
            <input type="text" name="ip" value="<?php echo htmlspecialchars((string) $filters['ip']); ?>" placeholder="z. B. 193.81…">
        </div>
        <div class="form-group">
            <label>Suche</label>
            <input type="text" name="q" value="<?php echo htmlspecialchars((string) $filters['q']); ?>" placeholder="Seite, Browser, Name">
        </div>
        <div class="form-group">
            <label>Von</label>
            <input type="date" name="from" value="<?php echo htmlspecialchars((string) $filters['from']); ?>">
        </div>
        <div class="form-group">
            <label>Bis</label>
            <input type="date" name="to" value="<?php echo htmlspecialchars((string) $filters['to']); ?>">
        </div>
        <div class="form-group">
            <label><input type="checkbox" name="hide_master" value="1" <?php echo $filters['hide_master'] ? 'checked' : ''; ?>> Master ausblenden</label>
        </div>
        <button type="submit" class="btn btn-primary">Filtern</button>
        <a class="btn btn-link" href="activity.php">Zurücksetzen</a>
    </form>

    <p class="hint"><?php echo (int) $total; ?> Einträge · Seite <?php echo (int) $page; ?> von <?php echo (int) $totalPages; ?></p>

    <div class="data-table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Zeit</th>
                    <th>Ereignis</th>
                    <th>Benutzer</th>
                    <th>IP</th>
                    <th>Gerät</th>
                    <th>Modul / Seite</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($result['items'] === []): ?>
                <tr><td colspan="7">Noch keine Aktivitäten. Nach dem nächsten Login oder Seitenaufruf erscheinen Einträge.</td></tr>
            <?php endif; ?>
            <?php foreach ($result['items'] as $item): ?>
                <?php
                $type = (string) ($item['event_type'] ?? '');
                $typeClass = 'act-type';
                if ($type === 'login_failed') {
                    $typeClass .= ' is-fail';
                } elseif (str_starts_with($type, 'login')) {
                    $typeClass .= ' is-login';
                }
                $details = [];
                if (!empty($item['details_json'])) {
                    $decoded = json_decode((string) $item['details_json'], true);
                    if (is_array($decoded)) {
                        $details = $decoded;
                    }
                }
                $name = trim((string) ($item['display_name'] ?? ''));
                if ($name === '') {
                    $name = (string) ($item['username'] ?? '—');
                }
                ?>
                <tr>
                    <td><?php echo htmlspecialchars(date('d.m.Y H:i:s', strtotime((string) $item['created_at']))); ?></td>
                    <td><span class="<?php echo $typeClass; ?>"><?php echo htmlspecialchars(UserActivity::eventLabel($type)); ?></span></td>
                    <td>
                        <?php echo htmlspecialchars($name); ?>
                        <div class="hint"><?php echo htmlspecialchars((string) ($item['role'] ?? '')); ?><?php echo !empty($item['is_master']) ? ' · Master' : ''; ?></div>
                    </td>
                    <td class="act-ip">
                        <a href="activity.php<?php echo htmlspecialchars(activity_qs($queryBase, ['ip' => $item['ip'] ?? '', 'page' => null])); ?>">
                            <?php echo htmlspecialchars((string) ($item['ip'] ?? '')); ?>
                        </a>
                        <?php if (!empty($item['forwarded_for'])): ?>
                            <div class="hint"><?php echo htmlspecialchars((string) $item['forwarded_for']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php echo htmlspecialchars((string) ($item['device'] ?? '')); ?>
                        <div class="hint"><?php echo !empty($item['https']) ? 'HTTPS' : 'HTTP'; ?><?php echo !empty($item['is_ajax']) ? ' · AJAX' : ''; ?></div>
                    </td>
                    <td>
                        <strong><?php echo htmlspecialchars((string) ($item['module_key'] ?? '')); ?></strong>
                        <div class="hint"><?php echo htmlspecialchars((string) ($item['method'] ?? '')); ?> <?php echo htmlspecialchars((string) ($item['request_uri'] ?? $item['script_name'] ?? '')); ?></div>
                    </td>
                    <td>
                        <details>
                            <summary>Anzeigen</summary>
                            <div class="act-details"><?php
                                $info = [
                                    'Browser' => $item['user_agent'] ?? '',
                                    'Sprache' => $item['accept_language'] ?? '',
                                    'Referer' => $item['referer'] ?? '',
                                    'Session' => $item['session_hash'] ? substr((string) $item['session_hash'], 0, 16) . '…' : '',
                                    'Modus' => $item['data_mode'] ?? '',
                                    'Status' => $item['status'] ?? '',
                                    'Daten' => $details,
                                ];
                                echo htmlspecialchars((string) json_encode($info, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                            ?></div>
                        </details>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
                <a class="btn btn-sm btn-secondary" href="activity.php<?php echo htmlspecialchars(activity_qs($queryBase, ['page' => $page - 1])); ?>">← Zurück</a>
            <?php endif; ?>
            <span class="page-info">Seite <?php echo (int) $page; ?> / <?php echo (int) $totalPages; ?></span>
            <?php if ($page < $totalPages): ?>
                <a class="btn btn-sm btn-secondary" href="activity.php<?php echo htmlspecialchars(activity_qs($queryBase, ['page' => $page + 1])); ?>">Weiter →</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
