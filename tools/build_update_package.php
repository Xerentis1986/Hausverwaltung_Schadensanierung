<?php
/**
 * Baut ein MasterDesk-Systemupdate: ZIP + SHA-256 + manifest.json
 *
 *   php tools/build_update_package.php
 *   php tools/build_update_package.php --version=2.90.1 --changelog="Kurztext"
 *   php tools/build_update_package.php --gen-keys
 *
 * Ausgabe: dist/updates/{version}.zip und dist/updates/manifest.json
 * Wenn ../license_server/storage/packages existiert, wird dorthin kopiert (nicht ins Git).
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([^=]+)=(.*)$/', $arg, $m)) {
        $opts[$m[1]] = $m[2];
    } elseif ($arg === '--gen-keys') {
        $opts['gen-keys'] = '1';
    }
}

if (!empty($opts['gen-keys'])) {
    if (!function_exists('sodium_crypto_sign_keypair')) {
        fwrite(STDERR, "ext-sodium fehlt – Ed25519-Schlüssel können nicht erzeugt werden.\n");
        exit(1);
    }
    $kp = sodium_crypto_sign_keypair();
    $sk = sodium_crypto_sign_secretkey($kp);
    $pk = sodium_crypto_sign_publickey($kp);
    $local = $root . '/config/update_sign_key.local.php';
    $body = "<?php\n// Nicht committen, nicht ins Update-Paket.\nif (!defined('UPDATE_SIGN_SECRET_B64')) {\n    define('UPDATE_SIGN_SECRET_B64', "
        . var_export(base64_encode($sk), true)
        . ");\n}\n";
    if (@file_put_contents($local, $body) === false) {
        fwrite(STDERR, "Kann $local nicht schreiben.\n");
        exit(1);
    }
    echo "Geheimer Schlüssel: config/update_sign_key.local.php\n";
    echo "Öffentlicher Schlüssel (in der Kundeninstanz unter update_pubkey):\n" . base64_encode($pk) . "\n";
    exit(0);
}

require_once $root . '/includes/version.php';
$version = trim((string) ($opts['version'] ?? (defined('CRM_RELEASE_VERSION') ? CRM_RELEASE_VERSION : '0.0.0')));
$changelog = trim((string) ($opts['changelog'] ?? 'MasterDesk Pro Systemupdate ' . $version));
$only = [];
if (!empty($opts['only'])) {
    foreach (explode(',', (string) $opts['only']) as $rel) {
        $rel = str_replace('\\', '/', trim($rel));
        $rel = ltrim($rel, '/');
        if ($rel !== '') {
            $only[] = $rel;
        }
    }
}

if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "ZipArchive fehlt.\n");
    exit(1);
}

$allowedPrefixes = ['modules/', 'includes/', 'db/', 'assets/', 'templates/', 'core/', 'api/', 'cron/', 'tools/'];
$allowedRootExt = ['php', 'js', 'css', 'json', 'md', 'txt', 'htaccess'];
$skipDir = [
    '.git/', 'vendor/', 'uploads/', 'config/', 'dist/', 'mobile-app/', 'node_modules/',
    'shop-codekreativ/', 'license_server/',
];

$outDir = $root . '/dist/updates';
if (!is_dir($outDir) && !mkdir($outDir, 0755, true) && !is_dir($outDir)) {
    fwrite(STDERR, "Kann dist/updates nicht anlegen.\n");
    exit(1);
}

$zipPath = $outDir . '/' . $version . '.zip';
if (is_file($zipPath)) {
    unlink($zipPath);
}

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
    fwrite(STDERR, "ZIP konnte nicht erstellt werden.\n");
    exit(1);
}

$updateMeta = json_encode([
    'type' => 'system',
    'product' => 'MasterDeskPro',
    'version' => $version,
    'changelog' => $changelog,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
$zip->addFromString('update.json', (string) $updateMeta);

$added = 0;
if ($only !== []) {
    foreach ($only as $rel) {
        $full = $root . '/' . $rel;
        if (!is_file($full)) {
            fwrite(STDERR, "Datei fehlt: {$rel}\n");
            exit(1);
        }
        $low = strtolower($rel);
        $skip = false;
        foreach ($skipDir as $d) {
            if (str_starts_with($low, $d)) {
                $skip = true;
                break;
            }
        }
        $base = basename($low);
        if ($base === '.env' || str_ends_with($base, '.local.php') || str_ends_with($base, '.local.json') || $base === '.deploy.local.json') {
            $skip = true;
        }
        $ok = false;
        foreach ($allowedPrefixes as $p) {
            if (str_starts_with($low, $p)) {
                $ok = true;
                break;
            }
        }
        if (!$ok && !str_contains($low, '/')) {
            $ext = pathinfo($low, PATHINFO_EXTENSION);
            $ok = in_array($ext, $allowedRootExt, true);
        }
        if ($skip || !$ok) {
            fwrite(STDERR, "Pfad nicht erlaubt: {$rel}\n");
            exit(1);
        }
        $contents = (string) file_get_contents($full);
        if ($rel === 'includes/version.php') {
            $contents = (string) preg_replace(
                "/define\\('CRM_RELEASE_VERSION',\\s*'[^']*'\\)/",
                "define('CRM_RELEASE_VERSION', '" . $version . "')",
                $contents
            );
        }
        $zip->addFromString($rel, $contents);
        $added++;
    }
} else {
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $file) {
    if (!$file instanceof SplFileInfo || !$file->isFile()) {
        continue;
    }
    $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
    $low = strtolower($rel);
    $skip = false;
    foreach ($skipDir as $d) {
        if (str_starts_with($low, $d)) {
            $skip = true;
            break;
        }
    }
    if ($skip) {
        continue;
    }
    $base = basename($low);
    if ($base === '.env' || str_starts_with($base, '.env.') || str_ends_with($base, '.local.php') || str_ends_with($base, '.local.json') || $base === '.deploy.local.json') {
        continue;
    }
    $ok = false;
    foreach ($allowedPrefixes as $p) {
        if (str_starts_with($low, $p)) {
            $ok = true;
            break;
        }
    }
    if (!$ok && !str_contains($low, '/')) {
        $ext = pathinfo($low, PATHINFO_EXTENSION);
        $ok = in_array($ext, $allowedRootExt, true);
    }
    if (!$ok) {
        continue;
    }
    $zip->addFile($file->getPathname(), $rel);
    $added++;
}
}
$zip->close();

$sha = hash_file('sha256', $zipPath);
$size = (int) filesize($zipPath);
$signature = '';
$keyFile = $root . '/config/update_sign_key.local.php';
if (is_readable($keyFile)) {
    require $keyFile;
    if (defined('UPDATE_SIGN_SECRET_B64') && function_exists('sodium_crypto_sign_detached')) {
        $sk = base64_decode((string) UPDATE_SIGN_SECRET_B64, true);
        $msg = hex2bin((string) $sha);
        if (is_string($sk) && is_string($msg)) {
            $signature = base64_encode(sodium_crypto_sign_detached($msg, $sk));
        }
    }
}

$manifest = [
    'product' => 'MasterDeskPro',
    'version' => $version,
    'changelog' => $changelog,
    'sha256' => $sha,
    'signature' => $signature !== '' ? $signature : null,
    'signature_alg' => $signature !== '' ? 'ed25519' : null,
    'filename' => $version . '.zip',
    'filesize' => $size,
    'files_count' => $added,
    'released_at' => date('c'),
];
file_put_contents(
    $outDir . '/manifest.json',
    json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
);

$lsPkg = dirname($root) . '/license_server/storage/packages';
if (is_dir(dirname($lsPkg))) {
    if (!is_dir($lsPkg)) {
        @mkdir($lsPkg, 0750, true);
    }
    if (is_dir($lsPkg)) {
        copy($zipPath, $lsPkg . '/' . $version . '.zip');
        echo "Kopie: license_server/storage/packages/{$version}.zip\n";
    }
}

echo "ZIP: {$zipPath}\n";
echo "Dateien: {$added}\n";
echo "SHA-256: {$sha}\n";
echo "Größe: {$size} Bytes\n";
echo $signature !== '' ? "Signatur: ja\n" : "Signatur: nein (optional --gen-keys)\n";
echo "Manifest: {$outDir}/manifest.json\n";
echo "Als Nächstes: im Update-Hub unter Releases hochladen und Instanzen die Version {$version} zuweisen.\n";
