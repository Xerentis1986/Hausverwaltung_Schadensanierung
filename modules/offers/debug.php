<?php
/**
 * Debug-Seite für Fehlerdiagnose
 */

// Alle Fehler anzeigen
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<h1>CRM/ERP System - Debug</h1>";

// PHP Version
echo "<h2>PHP-Version</h2>";
echo "PHP: " . phpversion() . "<br>";

// Datenbank-Test
echo "<h2>Datenbank-Verbindung</h2>";
try {
    require_once __DIR__ . '/config/db_config.php';
    echo "DB_HOST: " . DB_HOST . "<br>";
    echo "DB_NAME: " . DB_NAME . "<br>";
    echo "DB_USER: " . DB_USER . "<br>";
    
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "<span style='color:green'>✓ Datenbankverbindung OK</span><br>";
    
    // Tabellen prüfen
    echo "<h2>Tabellen-Status</h2>";
    $tables = ['articles', 'article_categories', 'stock_movements', 'suppliers', 'purchase_orders', 'purchase_order_items'];
    foreach ($tables as $table) {
        $stmt = $pdo->query("SHOW TABLES LIKE '$table'");
        if ($stmt->rowCount() > 0) {
            echo "<span style='color:green'>✓ Tabelle '$table' existiert</span><br>";
        } else {
            echo "<span style='color:red'>✗ Tabelle '$table' fehlt!</span><br>";
        }
    }
    
    // Datenbank-Version prüfen
    echo "<h2>Datenbank-Version</h2>";
    $version = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'db_version'")->fetchColumn();
    echo "Aktuelle Version: " . ($version ?: "nicht gesetzt") . "<br>";
    
} catch (Exception $e) {
    echo "<span style='color:red'>✗ Fehler: " . $e->getMessage() . "</span><br>";
}

// Dateien prüfen
echo "<h2>Dateien prüfen</h2>";
$files = [
    'modules/articles/index.php',
    'modules/articles/article.class.php',
    'modules/purchase_orders/index.php',
    'modules/purchase_orders/purchase_order.class.php',
    'modules/expenses/mobile.php',
    'modules/expenses/expense.class.php'
];

foreach ($files as $file) {
    if (file_exists(__DIR__ . '/' . $file)) {
        echo "<span style='color:green'>✓ $file existiert</span><br>";
    } else {
        echo "<span style='color:red'>✗ $file fehlt!</span><br>";
    }
}

// Syntax-Check
echo "<h2>Syntax-Check</h2>";
function checkSyntax($file) {
    $output = [];
    $return = 0;
    exec('php -l ' . escapeshellarg($file) . ' 2>&1', $output, $return);
    return $return === 0;
}

foreach ($files as $file) {
    $fullPath = __DIR__ . '/' . $file;
    if (file_exists($fullPath)) {
        // Einfacher Syntax-Check durch Einbinden versuchen
        ob_start();
        $content = file_get_contents($fullPath);
        // Nach PHP-Syntaxfehlern suchen
        if (strpos($content, '<?php') === false && strpos($content, '<?') === false) {
            echo "<span style='color:orange'>⚠ $file - Kein PHP-Code gefunden</span><br>";
        } else {
            echo "<span style='color:green'>✓ $file - PHP-Code vorhanden</span><br>";
        }
        ob_end_clean();
    }
}

echo "<h2>Navigation prüfen</h2>";
if (file_exists(__DIR__ . '/templates/navigation.php')) {
    $navContent = file_get_contents(__DIR__ . '/templates/navigation.php');
    if (strpos($navContent, 'articles') !== false) {
        echo "<span style='color:green'>✓ Artikel-Menüpunkt in Navigation</span><br>";
    } else {
        echo "<span style='color:red'>✗ Artikel-Menüpunkt fehlt in Navigation</span><br>";
    }
    if (strpos($navContent, 'purchase_orders') !== false) {
        echo "<span style='color:green'>✓ Bestellungen-Menüpunkt in Navigation</span><br>";
    } else {
        echo "<span style='color:red'>✗ Bestellungen-Menüpunkt fehlt in Navigation</span><br>";
    }
}

echo "<hr><p><a href='login.php'>Zur Login-Seite</a> | <a href='setup.php'>Setup ausführen</a></p>";
