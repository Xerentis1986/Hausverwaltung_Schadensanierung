<?php
/**
 * Browser-Installation von PHPMailer (ohne SSH/Composer) – z. B. World4You.
 *
 * Aufruf: https://ihre-domain.at/config/install_phpmailer_web.php?token=IHR_TOKEN
 *
 * Vorbereitung:
 * 1. config/web_install_token.example.php → config/web_install_token.php kopieren
 * 2. In web_install_token.php einen langen geheimen String eintragen (return '...';)
 * 3. Diese URL im Browser mit ?token=... aufrufen
 * 4. Nach Erfolg: install_phpmailer_web.php und config/web_install_token.php LÖSCHEN
 */

declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

$root = dirname(__DIR__);
$tokenFile = $root . '/config/web_install_token.php';
$vendorDir = $root . '/vendor';
$pmTarget = $vendorDir . '/phpmailer/phpmailer/src';
$miniAutoload = $vendorDir . '/phpmailer_autoload.php';

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function http_fetch(string $url): string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $code < 200 || $code >= 300) {
            throw new RuntimeException('Download fehlgeschlagen (HTTP ' . $code . ').');
        }

        return (string) $body;
    }
    $ctx = stream_context_create([
        'http' => ['timeout' => 120, 'follow_location' => 1],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        throw new RuntimeException('Download fehlgeschlagen (allow_url_fopen / file_get_contents).');
    }

    return (string) $body;
}

echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>PHPMailer Installation</title>';
echo '<style>body{font-family:system-ui,sans-serif;max-width:720px;margin:2rem auto;line-height:1.5}';
echo '.ok{color:#0a7} .err{color:#a20} code{background:#f0f0f0;padding:2px 6px} pre{background:#f5f5f5;padding:12px;overflow:auto}</style></head><body>';
echo '<h1>PHPMailer – Web-Installation</h1>';

if (!is_readable($tokenFile)) {
    echo '<p class="err"><strong>Abbruch:</strong> Datei <code>config/web_install_token.php</code> fehlt.</p>';
    echo '<p>Bitte <code>config/web_install_token.example.php</code> nach <code>config/web_install_token.php</code> kopieren und einen geheimen Token eintragen (<code>return \'…\';</code>).</p>';
    echo '</body></html>';
    exit;
}

$expected = require $tokenFile;
if (!is_string($expected) || $expected === '' || strpos($expected, 'HIER_LANGEN') !== false) {
    echo '<p class="err">Bitte in <code>config/web_install_token.php</code> einen echten, geheimen Token eintragen (nicht den Platzhalter).</p></body></html>';
    exit;
}

$got = isset($_GET['token']) ? (string) $_GET['token'] : '';
if ($got === '' || !hash_equals($expected, $got)) {
    http_response_code(403);
    echo '<p class="err"><strong>403</strong> – Ungültiger oder fehlender Parameter <code>token</code>.</p>';
    echo '<p>Beispiel: <code>install_phpmailer_web.php?token=' . h(substr($expected, 0, 8)) . '…</code></p></body></html>';
    exit;
}

if (!class_exists(ZipArchive::class)) {
    echo '<p class="err">PHP-Erweiterung <strong>ZipArchive</strong> fehlt. Bitte beim Hoster aktivieren oder PHPMailer manuell per FTP hochladen.</p></body></html>';
    exit;
}

$errors = [];
$steps = [];

try {
    if (!is_dir($vendorDir)) {
        if (!@mkdir($vendorDir, 0755, true) && !is_dir($vendorDir)) {
            throw new RuntimeException('Verzeichnis vendor/ konnte nicht angelegt werden (Schreibrechte?).');
        }
        $steps[] = 'Verzeichnis <code>vendor/</code> angelegt.';
    }

    $zipUrl = 'https://github.com/PHPMailer/PHPMailer/archive/refs/tags/v6.9.3.zip';
    $steps[] = 'Lade PHPMailer v6.9.3 …';
    $zipBin = http_fetch($zipUrl);

    $tmpZip = $vendorDir . '/phpmailer-install-' . bin2hex(random_bytes(6)) . '.zip';
    if (file_put_contents($tmpZip, $zipBin) === false) {
        throw new RuntimeException('ZIP konnte nicht nach ' . $tmpZip . ' geschrieben werden.');
    }

    $zip = new ZipArchive();
    if ($zip->open($tmpZip) !== true) {
        throw new RuntimeException('ZIP-Archiv konnte nicht geöffnet werden.');
    }

    $srcPrefix = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if ($name !== false && preg_match('#^([^/]+)/src/PHPMailer\\.php$#', $name, $m)) {
            $srcPrefix = $m[1];
            break;
        }
    }
    if ($srcPrefix === '') {
        $zip->close();
        @unlink($tmpZip);
        throw new RuntimeException('Unerwartete ZIP-Struktur (PHPMailer.php unter …/src/ nicht gefunden).');
    }

    $base = $srcPrefix . '/src/';
    if (!is_dir($pmTarget)) {
        if (!@mkdir($pmTarget, 0755, true) && !is_dir($pmTarget)) {
            $zip->close();
            @unlink($tmpZip);
            throw new RuntimeException('Zielverzeichnis für PHPMailer konnte nicht angelegt werden.');
        }
    }

    $extracted = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if ($name === false || strpos($name, $base) !== 0) {
            continue;
        }
        $rel = substr($name, strlen($base));
        if ($rel === '' || substr($rel, -1) === '/') {
            continue;
        }
        $targetPath = $pmTarget . '/' . $rel;
        $parent = dirname($targetPath);
        if (!is_dir($parent)) {
            @mkdir($parent, 0755, true);
        }
        $content = $zip->getFromIndex($i);
        if ($content === false) {
            continue;
        }
        if (file_put_contents($targetPath, $content) !== false) {
            $extracted++;
        }
    }
    $zip->close();
    @unlink($tmpZip);

    if ($extracted < 3) {
        throw new RuntimeException('Zu wenige Dateien extrahiert (' . $extracted . ').');
    }
    $steps[] = $extracted . ' Dateien nach <code>vendor/phpmailer/phpmailer/src/</code> geschrieben.';

    $miniPhp = <<<'PHP'
<?php
/**
 * Minimal-Autoload nur für PHPMailer (ohne Composer).
 * Erzeugt von install_phpmailer_web.php
 */
spl_autoload_register(function (string $class): void {
    $prefix = 'PHPMailer\\PHPMailer\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $rel = substr($class, strlen($prefix));
    $file = __DIR__ . '/phpmailer/phpmailer/src/' . str_replace('\\', '/', $rel) . '.php';
    if (is_readable($file)) {
        require_once $file;
    }
});
PHP;
    if (file_put_contents($miniAutoload, $miniPhp) === false) {
        throw new RuntimeException('Konnte vendor/phpmailer_autoload.php nicht schreiben.');
    }
    $steps[] = '<code>vendor/phpmailer_autoload.php</code> angelegt.';

    require_once $miniAutoload;
    if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
        throw new RuntimeException('PHPMailer-Klasse nach Installation nicht ladbar.');
    }
    $steps[] = '<span class="ok">PHPMailer wurde geladen – Installation OK.</span>';
} catch (Throwable $e) {
    $errors[] = $e->getMessage();
}

foreach ($steps as $s) {
    echo '<p>' . $s . '</p>';
}
foreach ($errors as $e) {
    echo '<p class="err"><strong>Fehler:</strong> ' . h($e) . '</p>';
}

if ($errors === []) {
    echo '<hr><p class="ok"><strong>Nächste Schritte (Sicherheit):</strong></p><ul>';
    echo '<li><code>install_phpmailer_web.php</code> vom Server <strong>löschen</strong></li>';
    echo '<li><code>config/web_install_token.php</code> vom Server <strong>löschen</strong></li>';
    echo '</ul>';
    echo '<p>SMTP weiter in <code>config/shop_api.php</code> (<code>SHOP_SMTP_*</code>) und Firmen-E-Mail im CRM prüfen.</p>';
} else {
    echo '<p>Bei World4You ggf. PHP-Version ≥ 7.4 und Erweiterungen <code>curl</code> oder <code>allow_url_fopen</code> prüfen.</p>';
}

echo '</body></html>';
