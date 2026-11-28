<?php
/**
 * Web-Installer – MasterDesk Pro / Fenestria CRM
 *
 * Schritte: Voraussetzungen → Composer → Datenbank → Schema → Admin → Branche → Demo → Firma → Abschluss
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);

define('CRM_ROOT', dirname(__DIR__));
require_once __DIR__ . '/includes/bootstrap.php';

install_session_start();

if (InstallLock::isInstalled()) {
    $lock = InstallLock::read();
    $installedAt = is_array($lock) ? ($lock['installed_at'] ?? 'unbekannt') : 'unbekannt';
    $locked = InstallDirectoryGuard::isLocked();
    ?>
    <!DOCTYPE html>
    <html lang="de">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Bereits installiert – MasterDesk Pro</title>
        <link rel="stylesheet" href="assets/install.css">
    </head>
    <body>
    <div class="install-shell">
        <div class="brand-bar">
            <img class="logo" src="../assets/images/masterdesk-pro-logo.png" alt="MasterDesk Pro">
        </div>
        <div class="card">
            <img class="step-photo" src="assets/photos/welcome-software.png" alt="">
            <h2>Ihr MasterDesk ist bereit</h2>
            <p>Das System wurde bereits eingerichtet (<?= install_h((string) $installedAt) ?>).</p>
            <?php if ($locked): ?>
                <p class="alert alert-success">Der Ordner <code>install/</code> wurde automatisch gesperrt.</p>
            <?php endif; ?>
            <div class="actions">
                <a class="btn" href="../login.php">Zum Login</a>
                <a class="btn btn-secondary" href="../system_check.php">System-Check</a>
            </div>
            <p class="lead" style="margin-top:20px;">Neuinstallation nur mit dem gespeicherten Link <code>/reinstall.php?token=…</code>.</p>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit;
}

$step = $_GET['step'] ?? 'welcome';
$allowedSteps = ['welcome', 'requirements', 'composer', 'database', 'schema', 'admin', 'demo', 'company', 'finish'];
$stepLabels = [
    'welcome' => 'Willkommen',
    'requirements' => 'Voraussetzungen',
    'composer' => 'Composer',
    'database' => 'Datenbank',
    'schema' => 'Schema',
    'admin' => 'Admin',
    'demo' => 'Demodaten',
    'company' => 'Firma',
    'finish' => 'Fertig',
];
if ($step === 'industry') {
    $step = 'welcome';
}
if (!in_array($step, $allowedSteps, true)) {
    $step = 'welcome';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'run_composer') {
        $skip = isset($_POST['skip_composer']) || isset($_POST['continue_without_composer']);
        if (!$skip && ComposerInstaller::hostingBlocked()) {
            $skip = true;
        }
        $result = ComposerInstaller::run($skip);
        $_SESSION['install_composer_log'] = $result['log'] ?? [];
        $_SESSION['install_composer_skipped'] = !empty($result['skipped']) || !empty($result['warning']);
        if (!$result['success']) {
            install_flash_set('error', $result['message']);
            install_redirect('composer');
        }
        $type = !empty($result['warning']) ? 'warning' : 'success';
        install_flash_set($type, $result['message']);
        install_redirect('database');
    }

    if ($action === 'skip_composer_step') {
        $_SESSION['install_composer_skipped'] = true;
        $_SESSION['install_composer_log'] = ComposerInstaller::manualInstructions();
        install_flash_set(
            'warning',
            'Composer übersprungen. Dompdf kann später nachinstalliert werden (TCPDF ist bereits enthalten).'
        );
        install_redirect('database');
    }

    if ($action === 'save_database') {
        $cfg = [
            'db_host' => $_POST['db_host'] ?? 'localhost',
            'db_name' => $_POST['db_name'] ?? '',
            'db_user' => $_POST['db_user'] ?? '',
            'db_pass' => $_POST['db_pass'] ?? '',
            'db_name_demo' => $_POST['db_name_demo'] ?? '',
        ];
        $_SESSION['install_db'] = $cfg;

        $test = ConfigWriter::testConnection($cfg);
        if (!$test['success']) {
            install_flash_set('error', $test['message']);
            install_redirect('database');
        }

        $write = ConfigWriter::write($cfg);
        if (!$write['success']) {
            install_flash_set('error', $write['message']);
            install_redirect('database');
        }

        install_flash_set('success', $write['message']);
        install_redirect('schema');
    }

    if ($action === 'run_schema') {
        $schema = SchemaInstaller::run();
        $_SESSION['install_schema_log'] = $schema['log'] ?? [];
        if (!$schema['success']) {
            install_flash_set('error', $schema['message']);
            install_redirect('schema');
        }

        $patches = PatchRunner::run();
        $_SESSION['install_patch_log'] = $patches['log'] ?? [];
        $patchWarning = !$patches['success'] ? (' – Patches: ' . $patches['message']) : '';

        $environment = InstallEnvironmentSetup::run();
        $_SESSION['install_env_log'] = $environment['log'] ?? [];

        if (!$environment['success']) {
            install_flash_set(
                'warning',
                $schema['message'] . $patchWarning . ' – Umgebung: ' . $environment['message']
            );
        } elseif ($patchWarning !== '') {
            install_flash_set('warning', $schema['message'] . $patchWarning);
        } else {
            install_flash_set(
                'success',
                $schema['message'] . ' ' . $patches['message'] . ' ' . $environment['message']
            );
        }
        install_redirect('admin');
    }

    if ($action === 'save_admin') {
        $result = UserSetup::createOrUpdateAdmin($_POST);
        if (!$result['success']) {
            install_flash_set('error', $result['message']);
            install_redirect('admin');
        }
        $_SESSION['install_admin'] = [
            'username' => $_POST['username'] ?? '',
            'password' => $_POST['password'] ?? '',
        ];
        install_flash_set('success', $result['message']);
        install_redirect('demo');
    }

    if ($action === 'save_welcome') {
        $industryKey = trim((string) ($_POST['industry_key'] ?? ''));
        if (!IndustryCatalog::get($industryKey)) {
            install_flash_set('error', 'Bitte zuerst Ihre Branche auswählen.');
            install_redirect('welcome');
        }
        $_SESSION['install_industry'] = $industryKey;
        install_redirect('requirements');
    }

    if ($action === 'save_demo') {
        $_SESSION['install_seed_demo'] = !empty($_POST['seed_demo']);
        install_flash_set(
            'success',
            !empty($_POST['seed_demo'])
                ? 'Branchenspezifische Demodaten werden am Ende installiert.'
                : 'Installation ohne Demodaten.'
        );
        install_redirect('company');
    }

    if ($action === 'save_company') {
        $result = CompanySetup::save($_POST, $_FILES['company_logo'] ?? null);
        if (!$result['success']) {
            install_flash_set('error', $result['message']);
            install_redirect('company');
        }

        $industryKey = (string) ($_SESSION['install_industry'] ?? 'general');
        $seedDemo = !empty($_SESSION['install_seed_demo']);
        $industryResult = IndustrySetup::apply($industryKey, $seedDemo);
        $_SESSION['install_industry_log'] = $industryResult['log'] ?? [];

        InstallLock::write([
            'admin_username' => $_SESSION['install_admin']['username'] ?? null,
            'company_name' => $_POST['company_name'] ?? null,
            'industry' => $industryKey,
        ]);
        $lockData = InstallLock::read();
        $_SESSION['install_reinstall_token'] = is_array($lockData) ? ($lockData['reinstall_token'] ?? '') : '';

        $extra = $industryResult['success'] ? (' ' . $industryResult['message']) : '';
        install_flash_set('success', $result['message'] . $extra . ' Der Installationsordner wurde gesperrt.');
        install_redirect('finish');
    }
}

$requirements = RequirementsChecker::check();
$flash = install_flash_get();
$dbDefaults = $_SESSION['install_db'] ?? [
    'db_host' => 'localhost',
    'db_name' => '',
    'db_user' => '',
    'db_pass' => '',
    'db_name_demo' => '',
];

$stepOrder = array_flip($allowedSteps);
function stepClass(string $current, string $name, array $order): string
{
    if ($order[$name] < $order[$current]) {
        return 'done';
    }
    if ($name === $current) {
        return 'active';
    }
    return '';
}

$selectedIndustryKey = (string) ($_SESSION['install_industry'] ?? 'general');
$selectedIndustry = IndustryCatalog::get($selectedIndustryKey) ?? IndustryCatalog::get('general');
$selectedPhoto = IndustryCatalog::photoUrl($selectedIndustryKey);
$selectedScene = IndustryCatalog::scene($selectedIndustryKey);

?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Willkommen – MasterDesk Pro</title>
    <link rel="icon" href="<?= install_h(IndustryCatalog::logoUrl()) ?>" type="image/png">
    <link rel="stylesheet" href="assets/install.css">
</head>
<body>
<div class="install-shell">
    <?php if ($step !== 'welcome'): ?>
    <div class="brand-bar">
        <img class="logo" src="<?= install_h(IndustryCatalog::logoUrl()) ?>" alt="MasterDesk Pro">
        <div class="brand-kicker">Wir richten Ihr Betriebssystem<br>ruhig und Schritt für Schritt ein.</div>
    </div>
    <div class="steps">
        <?php foreach ($allowedSteps as $s): ?>
            <?php if ($s === 'welcome') { continue; } ?>
            <span class="step-pill <?= stepClass($step, $s, $stepOrder) ?>"><?= install_h($stepLabels[$s] ?? ucfirst($s)) ?></span>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($flash): ?>
        <div class="alert alert-<?= install_h($flash['type']) ?>"><?= install_h($flash['message']) ?></div>
    <?php endif; ?>

    <?php if ($step === 'welcome'): ?>
        <?php
        $industries = IndustryCatalog::all();
        $groups = IndustryCatalog::groups();
        $previewKey = (string) ($_SESSION['install_industry'] ?? '');
        $heroSrc = $previewKey !== '' ? IndustryCatalog::photoUrl($previewKey) : IndustryCatalog::welcomePhotoUrl();
        $heroTitle = $previewKey !== '' ? (string) (IndustryCatalog::get($previewKey)['label'] ?? 'MasterDesk Pro') : 'Willkommen bei MasterDesk Pro';
        $heroLine = $previewKey !== '' ? IndustryCatalog::scene($previewKey)['line'] : 'Wählen Sie Ihre Branche – danach richten wir Ihr System Schritt für Schritt ein.';
        ?>
        <div class="card welcome">
            <header class="welcome-top">
                <img class="logo-lg" src="<?= install_h(IndustryCatalog::logoUrl()) ?>" alt="MasterDesk Pro">
                <div>
                    <p class="welcome-kicker">Betriebssoftware für Fachbetriebe</p>
                    <h1>Willkommen bei MasterDesk Pro</h1>
                    <p>Schön, dass Sie da sind. Wählen Sie zuerst Ihre Branche – das Motiv wechselt mit. Mit Weiter starten wir die Installation.</p>
                </div>
            </header>
            <figure class="industry-hero" id="industry-hero">
                <img id="industry-hero-img" src="<?= install_h($heroSrc) ?>" alt="">
                <figcaption>
                    <h3 id="industry-hero-title"><?= install_h($heroTitle) ?></h3>
                    <p id="industry-hero-text"><?= install_h($heroLine) ?></p>
                </figcaption>
            </figure>
            <form class="welcome-body" method="post">
                <input type="hidden" name="action" value="save_welcome">
                <p class="lead">Welche Branche bzw. welcher Fachbetrieb sind Sie?</p>
                <?php foreach ($groups as $groupKey => $groupLabel): ?>
                    <?php
                    $inGroup = array_filter($industries, static fn($row) => ($row['group'] ?? '') === $groupKey);
                    if ($inGroup === []) {
                        continue;
                    }
                    ?>
                    <h3 class="industry-group"><?= install_h($groupLabel) ?></h3>
                    <div class="industry-grid">
                        <?php foreach ($inGroup as $row): ?>
                            <?php $scene = IndustryCatalog::scene($row['key']); ?>
                            <label class="industry-card">
                                <input type="radio" name="industry_key" value="<?= install_h($row['key']) ?>"
                                    data-photo="<?= install_h(IndustryCatalog::photoUrl($row['key'])) ?>"
                                    data-label="<?= install_h($row['label']) ?>"
                                    data-line="<?= install_h($scene['line']) ?>"
                                    <?= $previewKey === $row['key'] ? 'checked' : '' ?> required>
                                <span class="industry-card-photo" style="background-image:url('<?= install_h(IndustryCatalog::photoUrl($row['key'])) ?>')"></span>
                                <span class="industry-card-body">
                                    <strong><?= install_h($row['label']) ?></strong>
                                    <span><?= install_h(implode(', ', (array) ($row['categories'] ?? []))) ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
                <div class="actions">
                    <button type="submit" class="btn">Weiter zur Installation</button>
                </div>
            </form>
            <script>
            (function () {
                var img = document.getElementById('industry-hero-img');
                var title = document.getElementById('industry-hero-title');
                var text = document.getElementById('industry-hero-text');
                document.querySelectorAll('input[name="industry_key"]').forEach(function (input) {
                    input.addEventListener('change', function () {
                        if (!input.checked) return;
                        img.src = input.getAttribute('data-photo');
                        title.textContent = input.getAttribute('data-label');
                        text.textContent = input.getAttribute('data-line');
                    });
                });
            })();
            </script>
        </div>

    <?php else: ?>
    <div class="card">
        <?php if ($step === 'requirements'): ?>
            <h2>1. Kurzer Blick auf Ihren Server</h2>
            <p class="lead">Wenn hier alles grün ist, kann es losgehen. Das dauert nur einen Moment.</p>
            <ul class="check-list">
                <?php foreach ($requirements as $r): ?>
                    <li>
                        <span><?= install_h($r['label']) ?></span>
                        <span class="<?= $r['ok'] ? 'badge-ok' : (!empty($r['optional']) ? '' : 'badge-fail') ?>">
                            <?= $r['ok'] ? 'OK' : (!empty($r['optional']) ? 'Optional' : 'Fehler') ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p style="color:var(--muted);font-size:0.9rem;"><?= install_h($requirements[0]['detail'] ?? '') ?></p>
            <div class="actions">
                <a class="btn btn-secondary" href="?step=welcome">Zurück</a>
                <?php if (RequirementsChecker::allPassed($requirements)): ?>
                    <a class="btn" href="?step=composer">Weiter zu Composer</a>
                <?php else: ?>
                    <span class="alert alert-error">Bitte Server-Konfiguration anpassen und Seite neu laden.</span>
                <?php endif; ?>
            </div>

        <?php elseif ($step === 'composer'): ?>
            <?php
            $composerStatus = ComposerInstaller::getStatus();
            $hostingBlocked = $composerStatus['hosting_blocked'];
            $shellFns = implode(', ', $composerStatus['shell_functions'] ?? []);
            ?>
            <h2>2. Composer-Abhängigkeiten (optional)</h2>
            <p>Installiert PHP-Pakete (z.&nbsp;B. <strong>dompdf</strong>) für PDF-Exporte. <strong>TCPDF ist bereits im Projekt enthalten</strong> – auf Shared Hosting können Sie diesen Schritt überspringen.</p>
            <?php if ($hostingBlocked): ?>
                <div class="alert alert-warning"><?= install_h(ComposerInstaller::getHostingHint()) ?></div>
            <?php endif; ?>
            <ul class="check-list">
                <li><span>composer.json</span><span class="<?= $composerStatus['composer_json'] ? 'badge-ok' : 'badge-fail' ?>"><?= $composerStatus['composer_json'] ? 'OK' : 'Fehlt' ?></span></li>
                <li><span>vendor/autoload.php</span><span class="<?= $composerStatus['vendor_ready'] ? 'badge-ok' : '' ?>"><?= $composerStatus['vendor_ready'] ? 'Vorhanden' : 'Noch nicht installiert' ?></span></li>
                <li><span>PHP-CLI (für Composer)</span><span><?= install_h($composerStatus['php_cli'] ?? 'php') ?></span></li>
                <li><span>Shell-Funktionen</span><span><?= $composerStatus['shell_available'] ? install_h($shellFns ?: 'ja') : 'Deaktiviert' ?></span></li>
                <li><span>Erweiterung dom</span><span class="<?= !empty($composerStatus['extensions']['dom']) ? 'badge-ok' : 'badge-fail' ?>"><?= !empty($composerStatus['extensions']['dom']) ? 'OK' : 'Fehlt' ?></span></li>
                <li><span>Erweiterung mbstring</span><span class="<?= !empty($composerStatus['extensions']['mbstring']) ? 'badge-ok' : 'badge-fail' ?>"><?= !empty($composerStatus['extensions']['mbstring']) ? 'OK' : 'Fehlt' ?></span></li>
                <li><span>Download composer.phar</span><span><?= $composerStatus['can_download'] ? 'Möglich' : 'Nicht möglich' ?></span></li>
                <li><span>Composer-Befehl</span><span><?= $composerStatus['composer_command'] ? install_h($composerStatus['composer_command']) : 'Nicht verfügbar' ?></span></li>
            </ul>
            <?php if ($composerStatus['vendor_ready']): ?>
                <p class="alert alert-success">Abhängigkeiten sind bereits installiert.</p>
                <p><a class="btn" href="?step=database">Weiter zur Datenbank</a></p>
            <?php else: ?>
            <?php if (!empty($_SESSION['install_composer_log'])): ?>
                <p><strong>Composer-Ausgabe (letzter Lauf):</strong></p>
                <div class="log-box" style="max-height:240px;"><?= install_h(implode("\n", $_SESSION['install_composer_log'])) ?></div>
            <?php endif; ?>
                <div class="actions">
                    <a class="btn btn-secondary" href="?step=requirements">Zurück</a>
                    <?php if (!$hostingBlocked): ?>
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="action" value="run_composer">
                            <button type="submit" class="btn">Composer install ausführen</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="action" value="skip_composer_step">
                        <button type="submit" class="btn <?= $hostingBlocked ? 'btn-success' : 'btn-secondary' ?>">
                            <?= $hostingBlocked ? 'Weiter ohne Composer' : 'Überspringen' ?>
                        </button>
                    </form>
                </div>
                <div class="log-box" style="margin-top:16px;"><?= install_h(implode("\n", ComposerInstaller::manualInstructions())) ?></div>
            <?php endif; ?>

        <?php elseif ($step === 'database'): ?>
            <h2>3. Datenbankverbindung</h2>
            <form method="post">
                <input type="hidden" name="action" value="save_database">
                <div class="form-grid">
                    <div>
                        <label for="db_host">MySQL-Host</label>
                        <input type="text" id="db_host" name="db_host" value="<?= install_h($dbDefaults['db_host']) ?>" required>
                    </div>
                    <div>
                        <label for="db_name">Datenbankname</label>
                        <input type="text" id="db_name" name="db_name" value="<?= install_h($dbDefaults['db_name']) ?>" required>
                    </div>
                    <div>
                        <label for="db_user">Benutzer</label>
                        <input type="text" id="db_user" name="db_user" value="<?= install_h($dbDefaults['db_user']) ?>" required>
                    </div>
                    <div>
                        <label for="db_pass">Passwort</label>
                        <input type="password" id="db_pass" name="db_pass" value="<?= install_h($dbDefaults['db_pass']) ?>">
                    </div>
                    <div class="full">
                        <label for="db_name_demo">Demo-Datenbank (optional)</label>
                        <input type="text" id="db_name_demo" name="db_name_demo" placeholder="Leer = Name + _demo" value="<?= install_h($dbDefaults['db_name_demo'] ?? '') ?>">
                    </div>
                </div>
                <div class="actions">
                    <a class="btn btn-secondary" href="?step=composer">Zurück</a>
                    <button type="submit" class="btn">Verbindung testen &amp; speichern</button>
                </div>
            </form>

        <?php elseif ($step === 'schema'): ?>
            <h2>4. Datenbankschema &amp; Patches</h2>
            <p>Installiert Basis-Tabellen (<code>setup.php</code>), führt Auto-Migrationen bis Version <?= install_h(InstallEnvironmentSetup::TARGET_DB_VERSION) ?> aus, wendet Update-/Fix-Skripte an und initialisiert Verzeichnisse sowie die Modul-Registry.</p>
            <?php if (!empty($_SESSION['install_schema_log']) || !empty($_SESSION['install_patch_log']) || !empty($_SESSION['install_env_log'])): ?>
                <div class="log-box"><?php
                    foreach (array_merge(
                        $_SESSION['install_schema_log'] ?? [],
                        $_SESSION['install_patch_log'] ?? [],
                        $_SESSION['install_env_log'] ?? []
                    ) as $entry) {
                        $detail = $entry['detail'] ?? '';
                        if (is_array($detail)) {
                            $detail = json_encode($detail, JSON_UNESCAPED_UNICODE);
                        }
                        echo install_h(($entry['ok'] ? '[OK] ' : '[!!] ') . ($entry['label'] ?? '') . ': ' . (string) $detail) . "\n";
                    }
                ?></div>
            <?php endif; ?>
            <form method="post">
                <input type="hidden" name="action" value="run_schema">
                <div class="actions">
                    <a class="btn btn-secondary" href="?step=database">Zurück</a>
                    <button type="submit" class="btn">Schema installieren &amp; Patches ausführen</button>
                </div>
            </form>

        <?php elseif ($step === 'admin'): ?>
            <h2>5. Administrator anlegen</h2>
            <form method="post">
                <input type="hidden" name="action" value="save_admin">
                <div class="form-grid">
                    <div>
                        <label for="username">Benutzername</label>
                        <input type="text" id="username" name="username" value="admin" required>
                    </div>
                    <div>
                        <label for="email">E-Mail</label>
                        <input type="email" id="email" name="email" value="admin@example.com" required>
                    </div>
                    <div>
                        <label for="first_name">Vorname</label>
                        <input type="text" id="first_name" name="first_name" value="Administrator">
                    </div>
                    <div>
                        <label for="last_name">Nachname</label>
                        <input type="text" id="last_name" name="last_name" value="">
                    </div>
                    <div class="full">
                        <label for="password">Passwort (min. 8 Zeichen)</label>
                        <input type="password" id="password" name="password" required minlength="8">
                    </div>
                </div>
                <div class="actions">
                    <a class="btn btn-secondary" href="?step=schema">Zurück</a>
                    <button type="submit" class="btn">Administrator speichern</button>
                </div>
            </form>

        <?php elseif ($step === 'demo'): ?>
            <?php
            $demoIndustry = IndustryCatalog::get((string) ($_SESSION['install_industry'] ?? '')) ?? IndustryCatalog::get('general');
            $demoKey = (string) ($demoIndustry['key'] ?? 'general');
            ?>
            <img class="step-photo" src="<?= install_h(IndustryCatalog::photoUrl($demoKey)) ?>" alt="">
            <h2>6. Demodaten für <?= install_h((string) ($demoIndustry['label'] ?? 'Ihren Betrieb')) ?></h2>
            <p class="lead"><?= install_h(IndustryCatalog::scene($demoKey)['line']) ?></p>
            <p>
                Optional legen wir passend zu
                <strong><?= install_h((string) ($demoIndustry['label'] ?? 'Allgemein')) ?></strong>
                Kunden, Lieferanten, Kategorien und Artikel an.
            </p>
            <ul class="check-list">
                <?php foreach ((array) ($demoIndustry['sample_articles'] ?? []) as $sample): ?>
                    <li><span><?= install_h((string) $sample) ?></span><span>Demo-Artikel</span></li>
                <?php endforeach; ?>
            </ul>
            <form method="post">
                <input type="hidden" name="action" value="save_demo">
                <p>
                    <label>
                        <input type="checkbox" name="seed_demo" value="1" <?= (!isset($_SESSION['install_seed_demo']) || !empty($_SESSION['install_seed_demo'])) ? 'checked' : '' ?>>
                        Branchenspezifische Demodaten installieren
                    </label>
                </p>
                <div class="actions">
                    <a class="btn btn-secondary" href="?step=admin">Zurück</a>
                    <button type="submit" class="btn">Weiter zu Firmendaten</button>
                </div>
            </form>

        <?php elseif ($step === 'company'): ?>
            <img class="step-photo" src="<?= install_h($selectedPhoto) ?>" alt="">
            <h2>7. Ihre Firmendaten</h2>
            <p class="lead"><?= install_h((string) ($selectedIndustry['label'] ?? '')) ?> – <?= install_h((string) ($selectedScene['line'] ?? '')) ?></p>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="action" value="save_company">
                <div class="form-grid">
                    <div class="full">
                        <label for="company_name">Firmenname *</label>
                        <input type="text" id="company_name" name="company_name" required value="<?= install_h((string) (IndustryCatalog::get((string) ($_SESSION['install_industry'] ?? ''))['demo_company'] ?? '')) ?>">
                    </div>
                    <div class="full">
                        <label for="company_street">Straße</label>
                        <input type="text" id="company_street" name="company_street">
                    </div>
                    <div>
                        <label for="company_zip">PLZ</label>
                        <input type="text" id="company_zip" name="company_zip">
                    </div>
                    <div>
                        <label for="company_city">Ort</label>
                        <input type="text" id="company_city" name="company_city">
                    </div>
                    <div>
                        <label for="company_phone">Telefon</label>
                        <input type="text" id="company_phone" name="company_phone">
                    </div>
                    <div>
                        <label for="company_email">E-Mail</label>
                        <input type="email" id="company_email" name="company_email">
                    </div>
                    <div class="full">
                        <label for="company_website">Website</label>
                        <input type="text" id="company_website" name="company_website">
                    </div>
                    <div>
                        <label for="company_vat_id">UID-Nummer</label>
                        <input type="text" id="company_vat_id" name="company_vat_id">
                    </div>
                    <div>
                        <label for="company_tax_number">Steuernummer</label>
                        <input type="text" id="company_tax_number" name="company_tax_number">
                    </div>
                    <div>
                        <label for="default_tax_rate">Standard-MwSt. %</label>
                        <input type="number" id="default_tax_rate" name="default_tax_rate" value="20" step="0.01">
                    </div>
                    <div>
                        <label for="default_payment_terms">Zahlungsziel (Tage)</label>
                        <input type="number" id="default_payment_terms" name="default_payment_terms" value="14">
                    </div>
                    <div class="full">
                        <label for="company_logo">Firmenlogo (JPG, PNG, GIF, WebP)</label>
                        <input type="file" id="company_logo" name="company_logo" accept="image/jpeg,image/png,image/gif,image/webp">
                    </div>
                </div>
                <div class="actions">
                    <a class="btn btn-secondary" href="?step=demo">Zurück</a>
                    <button type="submit" class="btn btn-success">Installation abschließen</button>
                </div>
            </form>

        <?php elseif ($step === 'finish'): ?>
            <img class="step-photo" src="<?= install_h($selectedPhoto) ?>" alt="">
            <h2>8. Alles bereit – viel Erfolg</h2>
            <p class="lead"><?= install_h((string) ($selectedScene['line'] ?? 'MasterDesk Pro ist einsatzbereit.')) ?></p>
            <p>Der Ordner <code>install/</code> wurde automatisch gesperrt.</p>
            <ul>
                <li>Login: <strong><?= install_h($_SESSION['install_admin']['username'] ?? 'admin') ?></strong></li>
                <li>Branche: <strong><?= install_h((string) (IndustryCatalog::get((string) ($_SESSION['install_industry'] ?? ''))['label'] ?? '–')) ?></strong></li>
                <li>Premium-Module: 14 Tage Testversion, danach Kauflizenz über <a href="https://www.codekreativ.at">codekreativ.at</a></li>
                <li>Datenbank-Version: wird beim ersten Seitenaufruf auf dem neuesten Stand gehalten</li>
                <li>Installationsordner: <?= InstallDirectoryGuard::isLocked() ? 'gesperrt' : 'offen (bitte prüfen)' ?></li>
            </ul>
            <?php if (!empty($_SESSION['install_industry_log'])): ?>
                <div class="log-box"><?= install_h(implode("\n", $_SESSION['install_industry_log'])) ?></div>
            <?php endif; ?>
            <?php $reinstallToken = (string) ($_SESSION['install_reinstall_token'] ?? ''); ?>
            <div class="actions">
                <a class="btn btn-success" href="../login.php">Zum Login</a>
                <a class="btn" href="../system_check.php">System-Check</a>
            </div>
            <?php if ($reinstallToken !== ''): ?>
                <p style="margin-top:24px;font-size:0.85rem;color:var(--muted);">
                    <strong>Neuinstallations-Link (sicher aufbewahren):</strong><br>
                    <code><?= install_h('../reinstall.php?token=' . $reinstallToken) ?></code>
                </p>
                <p style="font-size:0.85rem;color:var(--muted);">
                    <a href="../reinstall.php?token=<?= install_h($reinstallToken) ?>">Erneut installieren</a>
                    (entsperrt den Installer und entfernt den Installations-Lock)
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
</body>
</html>
