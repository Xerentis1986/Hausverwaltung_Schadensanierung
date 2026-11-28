<?php
/**
 * Debug-Version der Login-Seite
 */

// Alle Fehler anzeigen
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>CRM-ERP Debug</h1>";

// PHP Version prüfen
echo "<h2>PHP Version</h2>";
echo "PHP Version: " . phpversion() . "<br>";
echo "PHP 7.4+ erforderlich: " . (version_compare(phpversion(), '7.4.0') >= 0 ? "✓ OK" : "✗ Zu alt") . "<br>";

// Prüfe ob Dateien existieren
echo "<h2>Datei-Check</h2>";
$files = [
    'config/db_config.php',
    'db/database.php',
    'modules/auth.php'
];

foreach ($files as $file) {
    echo "$file: " . (file_exists($file) ? "✓ Existiert" : "✗ Fehlt") . "<br>";
}

// Versuche Dateien zu laden
echo "<h2>Include-Test</h2>";

try {
    echo "Lade config/db_config.php...<br>";
    require_once 'config/db_config.php';
    echo "✓ db_config.php geladen<br>";
    echo "DB_HOST: " . (defined('DB_HOST') ? DB_HOST : 'NICHT DEFINIERT') . "<br>";
} catch (Exception $e) {
    echo "✗ Fehler: " . $e->getMessage() . "<br>";
} catch (Error $e) {
    echo "✗ Fehler: " . $e->getMessage() . "<br>";
}

try {
    echo "<br>Lade db/database.php...<br>";
    require_once 'db/database.php';
    echo "✓ database.php geladen<br>";
} catch (Exception $e) {
    echo "✗ Fehler: " . $e->getMessage() . "<br>";
} catch (Error $e) {
    echo "✗ Fehler: " . $e->getMessage() . "<br>";
}

try {
    echo "<br>Lade modules/auth.php...<br>";
    require_once 'modules/auth.php';
    echo "✓ auth.php geladen<br>";
} catch (Exception $e) {
    echo "✗ Fehler: " . $e->getMessage() . "<br>";
} catch (Error $e) {
    echo "✗ Fehler: " . $e->getMessage() . "<br>";
}

// Datenbankverbindung testen
echo "<h2>Datenbank-Test</h2>";
try {
    if (function_exists('initDatabase')) {
        echo "initDatabase() existiert<br>";
        $result = initDatabase();
        echo "Datenbank-Init: " . ($result ? "✓ OK" : "✗ Fehlgeschlagen") . "<br>";
    } else {
        echo "✗ initDatabase() nicht gefunden<br>";
    }
} catch (Exception $e) {
    echo "✗ Datenbankfehler: " . $e->getMessage() . "<br>";
} catch (Error $e) {
    echo "✗ Datenbankfehler: " . $e->getMessage() . "<br>";
}

echo "<h2>Session-Test</h2>";
echo "Session status: " . session_status() . " (0=disabled, 1=none, 2=active)<br>";

echo "<hr><a href='login.php'>Zurück zur Login-Seite</a>";
?>