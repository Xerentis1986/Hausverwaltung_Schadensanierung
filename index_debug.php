<?php
/**
 * Dashboard Debug
 * CRM & ERP System
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>Dashboard Debug</h1>";

try {
    echo "Lade auth.php...<br>";
    require_once __DIR__ . '/modules/auth.php';
    echo "✓ auth.php geladen<br>";
    
    echo "Lade database.php...<br>";
    require_once __DIR__ . '/db/database.php';
    echo "✓ database.php geladen<br>";
    
    echo "Prüfe Login-Status...<br>";
    echo "isLoggedIn: " . (Auth::isLoggedIn() ? "Ja" : "Nein") . "<br>";
    
    if (!Auth::isLoggedIn()) {
        echo "Nicht eingeloggt - Weiterleitung zu login.php<br>";
        header('Location: login.php');
        exit;
    }
    
    echo "Initialisiere Datenbank...<br>";
    initDatabase();
    echo "✓ Datenbank initialisiert<br>";
    
    echo "Lade Benutzer...<br>";
    $user = Auth::getCurrentUser();
    echo "Benutzer: " . ($user ? $user['username'] : 'NULL') . "<br>";
    
    echo "Lade Statistiken...<br>";
    $db = db();
    
    echo "Teste einfache Abfrage...<br>";
    $test = $db->fetchOne("SELECT COUNT(*) as count FROM users");
    echo "Anzahl Benutzer: " . $test['count'] . "<br>";
    
    echo "<hr><h2>Alles OK!</h2>";
    echo "<a href='index.php'>Zum Dashboard</a>";
    
} catch (Exception $e) {
    echo "<h2>Fehler</h2>";
    echo "Exception: " . $e->getMessage() . "<br>";
    echo "In Datei: " . $e->getFile() . "<br>";
    echo "Zeile: " . $e->getLine() . "<br>";
} catch (Error $e) {
    echo "<h2>Fehler</h2>";
    echo "Error: " . $e->getMessage() . "<br>";
    echo "In Datei: " . $e->getFile() . "<br>";
    echo "Zeile: " . $e->getLine() . "<br>";
}
?>