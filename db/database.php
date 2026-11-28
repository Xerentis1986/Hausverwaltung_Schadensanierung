<?php
/**
 * Datenbank Klasse mit Auto-Update System
 * CRM & ERP System
 */

require_once __DIR__ . '/../config/db_config.php';
if (
    is_file(__DIR__ . '/../includes/license_check.php')
    && !defined('CRM_INSTALL_SILENT')
    && !defined('CRM_INSTALL_PATCH')
) {
    $installScript = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (strpos($installScript, '/install/') === false) {
        require_once __DIR__ . '/../includes/license_check.php';
    }
}
if (file_exists(__DIR__ . '/../config/db_demo_override.php')) {
    require_once __DIR__ . '/../config/db_demo_override.php';
}
require_once __DIR__ . '/PoolShopDatabaseUpdates.php';
require_once __DIR__ . '/WebsiteCmsDatabaseUpdates.php';
require_once __DIR__ . '/MaintenanceDatabaseUpdates.php';
require_once __DIR__ . '/CrmSuiteDatabaseUpdates.php';
require_once __DIR__ . '/WebShopDatabaseUpdates.php';
require_once __DIR__ . '/TrockenlegungDatabaseUpdates.php';
require_once __DIR__ . '/Sorglos24DatabaseUpdates.php';
require_once __DIR__ . '/HausverwaltungDatabaseUpdates.php';

class Database {
    use PoolShopDatabaseUpdates;
    use WebsiteCmsDatabaseUpdates;
    use MaintenanceDatabaseUpdates;
    use CrmSuiteDatabaseUpdates;
    use WebShopDatabaseUpdates;
    use TrockenlegungDatabaseUpdates;
    use Sorglos24DatabaseUpdates;
    use HausverwaltungDatabaseUpdates;
    private static $instance = null;
    private $pdo;
    private $error;
    
    private function __construct() {
        try {
            $config = self::resolveConnectionConfig();
            $dsn = "mysql:host=" . $config['host'] . ";dbname=" . $config['name'] . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            $this->pdo = new PDO($dsn, $config['user'], $config['pass'], $options);
        } catch (PDOException $e) {
            $this->error = $e->getMessage();
            error_log("Datenbankverbindungsfehler: " . $this->error);
            // Zeige Fehler für Debugging
            die("<h2>Datenbankfehler</h2><p>Verbindung zur Datenbank fehlgeschlagen.</p><p>Bitte prüfen Sie die Einstellungen in config/db_config.php</p><p>Fehler: " . htmlspecialchars($e->getMessage()) . "</p>");
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function resetInstance() {
        self::$instance = null;
    }

    public static function resolveConnectionConfig() {
        $mode = getDatabaseMode();
        if ($mode === 'demo') {
            return [
                'host' => (defined('DB_HOST_DEMO') && DB_HOST_DEMO) ? DB_HOST_DEMO : DB_HOST,
                'name' => (defined('DB_NAME_DEMO') && DB_NAME_DEMO) ? DB_NAME_DEMO : (DB_NAME . '_demo'),
                'user' => (defined('DB_USER_DEMO') && DB_USER_DEMO) ? DB_USER_DEMO : DB_USER,
                'pass' => (defined('DB_PASS_DEMO') && DB_PASS_DEMO) ? DB_PASS_DEMO : DB_PASS,
            ];
        }

        return [
            'host' => DB_HOST,
            'name' => (defined('DB_NAME_LIVE') && DB_NAME_LIVE) ? DB_NAME_LIVE : DB_NAME,
            'user' => DB_USER,
            'pass' => DB_PASS,
        ];
    }
    
    public function getConnection() {
        return $this->pdo;
    }

    /**
     * Separate PDO-Verbindung zur Live-DB (öffentlicher Webshop liest immer live).
     */
    public static function openLivePdo(): ?\PDO
    {
        if (function_exists('getDatabaseMode') && getDatabaseMode() === 'live') {
            try {
                return self::getInstance()->getConnection();
            } catch (Throwable $e) {
                return null;
            }
        }

        $host = defined('DB_HOST') ? (string) DB_HOST : '';
        $name = (defined('DB_NAME_LIVE') && DB_NAME_LIVE) ? (string) DB_NAME_LIVE : (defined('DB_NAME') ? (string) DB_NAME : '');
        $user = defined('DB_USER') ? (string) DB_USER : '';
        $pass = defined('DB_PASS') ? (string) DB_PASS : '';
        $charset = (defined('DB_CHARSET') && DB_CHARSET) ? (string) DB_CHARSET : 'utf8mb4';
        if ($host === '' || $name === '') {
            return null;
        }

        try {
            return new PDO(
                'mysql:host=' . $host . ';dbname=' . $name . ';charset=' . $charset,
                $user,
                $pass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (Throwable $e) {
            error_log('Live-DB Verbindung: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Führt eine SQL-Abfrage mit Prepared Statements aus
     */
    public function query($sql, $params = []) {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            error_log("SQL Fehler: " . $e->getMessage() . " | SQL: " . $sql);
            throw new Exception("SQL Fehler: " . $e->getMessage() . " | SQL: " . $sql);
        }
    }
    
    /**
     * Holt einen einzelnen Datensatz
     */
    public function fetchOne($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        return $stmt->fetch();
    }
    
    /**
     * Holt alle Datensätze
     */
    public function fetchAll($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        return $stmt->fetchAll();
    }
    
    /**
     * Fügt einen Datensatz ein
     */
    public function insert($table, $data) {
        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $sql = "INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})";
        $this->query($sql, array_values($data));
        return $this->pdo->lastInsertId();
    }
    
    /**
     * Aktualisiert einen Datensatz
     */
    public function update($table, $data, $where, $whereParams = []) {
        $set = [];
        $params = [];
        foreach ($data as $key => $value) {
            $set[] = "{$key} = ?";
            $params[] = $value;
        }
        $setStr = implode(', ', $set);
        $sql = "UPDATE {$table} SET {$setStr} WHERE {$where}";
        $params = array_merge($params, $whereParams);
        $stmt = $this->query($sql, $params);
        return $stmt->rowCount();
    }
    
    /**
     * Löscht einen Datensatz
     */
    public function delete($table, $where, $params = []) {
        $sql = "DELETE FROM {$table} WHERE {$where}";
        $stmt = $this->query($sql, $params);
        return $stmt->rowCount();
    }
    
    /**
     * Beginnt eine Transaktion
     */
    public function beginTransaction() {
        return $this->pdo->beginTransaction();
    }

    public function inTransaction() {
        return $this->pdo->inTransaction();
    }
    
    /**
     * Commit einer Transaktion
     */
    public function commit() {
        if (!$this->pdo->inTransaction()) {
            return false;
        }
        return $this->pdo->commit();
    }
    
    /**
     * Rollback einer Transaktion
     */
    public function rollback() {
        if (!$this->pdo->inTransaction()) {
            return false;
        }
        return $this->pdo->rollBack();
    }
    
    /**
     * Prüft ob eine Tabelle existiert
     */
    public function tableExists($table) {
        $sql = "SELECT COUNT(*) AS cnt 
                FROM information_schema.tables 
                WHERE table_schema = DATABASE() AND table_name = ?";
        $result = $this->fetchOne($sql, [$table]);
        return intval($result['cnt'] ?? 0) > 0;
    }
    
    /**
     * Prüft ob eine Spalte in einer Tabelle existiert
     */
    public function columnExists($table, $column) {
        try {
            $sql = "SELECT COUNT(*) AS cnt
                    FROM information_schema.columns
                    WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?";
            $result = $this->fetchOne($sql, [$table, $column]);
            return intval($result['cnt'] ?? 0) > 0;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Prüft ob ein Index auf einer Tabelle existiert
     */
    public function indexExists($table, $indexName) {
        try {
            $sql = "SELECT COUNT(*) AS cnt
                    FROM information_schema.statistics
                    WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?";
            $result = $this->fetchOne($sql, [$table, $indexName]);
            return intval($result['cnt'] ?? 0) > 0;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Prüft ob ein benannter Foreign Key auf einer Tabelle existiert
     */
    public function foreignKeyExists($table, $constraintName) {
        try {
            $sql = "SELECT COUNT(*) AS cnt
                    FROM information_schema.table_constraints
                    WHERE table_schema = DATABASE()
                      AND table_name = ?
                      AND constraint_name = ?
                      AND constraint_type = 'FOREIGN KEY'";
            $result = $this->fetchOne($sql, [$table, $constraintName]);
            return intval($result['cnt'] ?? 0) > 0;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Holt den aktuellen Datenbank-Version
     */
    public function getDbVersion() {
        if (!$this->tableExists('system_settings')) {
            return '0.0.0';
        }
        $result = $this->fetchOne("SELECT setting_value FROM system_settings WHERE setting_key = 'db_version'");
        return $result ? $result['setting_value'] : '0.0.0';
    }
    
    /**
     * Setzt die Datenbank-Version
     */
    public function setDbVersion($version) {
        if ($this->fetchOne("SELECT id FROM system_settings WHERE setting_key = 'db_version'")) {
            $this->update('system_settings', ['setting_value' => $version], "setting_key = 'db_version'");
        } else {
            $this->insert('system_settings', [
                'setting_key' => 'db_version',
                'setting_value' => $version,
                'created_at' => date('Y-m-d H:i:s')
            ]);
        }
    }
    
    /**
     * AUTO-UPDATE SYSTEM
     * Prüft und aktualisiert die Datenbankstruktur automatisch
     */
    public function updateDatabase() {
        $currentVersion = $this->getDbVersion();
        
        // Alle Updates durchführen
        $updates = [
            '1.0.0' => [$this, 'updateTo100'],
            '1.1.0' => [$this, 'updateTo110'],
            '1.2.0' => [$this, 'updateTo120'],
            '1.3.0' => [$this, 'updateTo130'],
            '1.4.0' => [$this, 'updateTo140'],
            '1.5.0' => [$this, 'updateTo150'],
            '1.6.0' => [$this, 'updateTo160'],
            '1.7.0' => [$this, 'updateTo170'],
            '1.8.0' => [$this, 'updateTo180'],
            '1.9.0' => [$this, 'updateTo190'],
            '2.0.0' => [$this, 'updateTo200'],
            '2.1.0' => [$this, 'updateTo210'],
            '2.2.0' => [$this, 'updateTo220'],
            '2.3.0' => [$this, 'updateTo230'],
            '2.3.1' => [$this, 'updateTo231'],
            '2.4.0' => [$this, 'updateTo240'],
            '2.5.0' => [$this, 'updateTo250'],
            '2.6.0' => [$this, 'updateTo260'],
            '2.7.0' => [$this, 'updateTo270'],
            '2.8.0' => [$this, 'updateTo280'],
            '2.9.0' => [$this, 'updateTo290'],
            '2.10.0' => [$this, 'updateTo2100'],
            '2.11.0' => [$this, 'updateTo2110'],
            '2.12.0' => [$this, 'updateTo2120'],
            '2.13.0' => [$this, 'updateTo2130'],
            '2.14.0' => [$this, 'updateTo2140'],
            '2.15.0' => [$this, 'updateTo2150'],
            '2.16.0' => [$this, 'updateTo2160'],
            '2.17.0' => [$this, 'updateTo2170'],
            '2.18.0' => [$this, 'updateTo2180'],
            '2.19.0' => [$this, 'updateTo2190'],
            '2.20.0' => [$this, 'updateTo2200'],
            '2.21.0' => [$this, 'updateTo2210'],
            '2.23.0' => [$this, 'updateTo2230'],
            '2.24.0' => [$this, 'updateTo2240'],
            '2.25.0' => [$this, 'updateTo2250'],
            '2.26.0' => [$this, 'updateTo2260'],
            '2.27.0' => [$this, 'updateTo2270'],
            '2.28.0' => [$this, 'updateTo2280'],
            '2.29.0' => [$this, 'updateTo2290'],
            '2.30.0' => [$this, 'updateTo2300'],
            '2.31.0' => [$this, 'updateTo2310'],
            '2.32.0' => [$this, 'updateTo2320'],
            '2.33.0' => [$this, 'updateTo2330'],
            '2.34.0' => [$this, 'updateTo2340'],
            '2.35.0' => [$this, 'updateTo2350'],
            '2.35.1' => [$this, 'updateTo2351'],
            '2.35.2' => [$this, 'updateTo2352'],
            '2.36.0' => [$this, 'updateTo2360'],
            '2.37.0' => [$this, 'updateTo2370'],
            '2.38.0' => [$this, 'updateTo2380'],
            '2.39.0' => [$this, 'updateTo2390'],
            '2.40.0' => [$this, 'updateTo2400'],
            '2.41.0' => [$this, 'updateTo2410'],
            '2.42.0' => [$this, 'updateTo2420'],
            '2.43.0' => [$this, 'updateTo2430'],
            '2.44.0' => [$this, 'updateTo2440'],
            '2.45.0' => [$this, 'updateTo2450'],
            '2.46.0' => [$this, 'updateTo2460'],
            '2.47.0' => [$this, 'updateTo2470'],
            '2.48.0' => [$this, 'updateTo2480'],
            '2.49.0' => [$this, 'updateTo2490'],
            '2.50.0' => [$this, 'updateTo2500'],
            '2.51.0' => [$this, 'updateTo2510'],
            '2.52.0' => [$this, 'updateTo2520'],
            '2.53.0' => [$this, 'updateTo2530'],
            '2.54.0' => [$this, 'updateTo2540'],
            '2.55.0' => [$this, 'updateTo2550'],
            '2.56.0' => [$this, 'updateTo2560'],
            '2.57.0' => [$this, 'updateTo2570'],
            '2.58.0' => [$this, 'updateTo2580'],
            '2.59.0' => [$this, 'updateTo2590'],
            '2.60.0' => [$this, 'updateTo2600'],
            '2.61.0' => [$this, 'updateTo2610'],
            '2.62.0' => [$this, 'updateTo2620'],
            '2.63.0' => [$this, 'updateTo2630'],
            '2.64.0' => [$this, 'updateTo2640'],
            '2.65.0' => [$this, 'updateTo2650'],
            '2.66.0' => [$this, 'updateTo2660'],
            '2.67.0' => [$this, 'updateTo2670'],
            '2.68.0' => [$this, 'updateTo2680'],
            '2.69.0' => [$this, 'updateTo2690'],
            '2.70.0' => [$this, 'updateTo2700'],
            '2.71.0' => [$this, 'updateTo2710'],
            '2.72.0' => [$this, 'updateTo2720'],
            '2.73.0' => [$this, 'updateTo2730'],
            '2.74.0' => [$this, 'updateTo2740'],
            '2.75.0' => [$this, 'updateTo2750'],
            '2.76.0' => [$this, 'updateTo2760'],
            '2.77.0' => [$this, 'updateTo2770'],
            '2.79.0' => [$this, 'updateTo2790'],
            '2.80.0' => [$this, 'updateTo2800'],
            '2.81.0' => [$this, 'updateTo2810'],
            '2.81.1' => [$this, 'updateTo2811'],
            '2.81.2' => [$this, 'updateTo2812'],
            '2.81.3' => [$this, 'updateTo2813'],
            '2.81.4' => [$this, 'updateTo2814'],
            '2.82.0' => [$this, 'updateTo2820'],
            '2.82.1' => [$this, 'updateTo2821'],
            '2.83.0' => [$this, 'updateTo2830'],
            '2.84.0' => [$this, 'updateTo2840'],
            '2.85.0' => [$this, 'updateTo2850'],
            '2.86.0' => [$this, 'updateTo2860'],
            '2.86.1' => [$this, 'updateTo2861'],
            '2.86.2' => [$this, 'updateTo2862'],
            '2.86.3' => [$this, 'updateTo2863'],
            '2.86.4' => [$this, 'updateTo2864'],
            '2.86.5' => [$this, 'updateTo2865'],
            '2.86.6' => [$this, 'updateTo2866'],
            '2.87.0' => [$this, 'updateTo2870'],
            '2.88.0' => [$this, 'updateTo2880'],
            '2.89.0' => [$this, 'updateTo2890'],
            '2.90.0' => [$this, 'updateTo2900'],
            '2.90.1' => [$this, 'updateTo2901'],
            '2.91.0' => [$this, 'updateTo2910'],
            '2.93.0' => [$this, 'updateTo2930'],
            '2.94.0' => [$this, 'updateTo2940'],
            '2.95.0' => [$this, 'updateTo2950'],
            '2.96.0' => [$this, 'updateTo2960'],
            '2.97.0' => [$this, 'updateTo2970'],
            '2.98.0' => [$this, 'updateTo2980'],
        ];
        
        foreach ($updates as $version => $callback) {
            if (version_compare($currentVersion, $version, '<')) {
                try {
                    $this->beginTransaction();
                    call_user_func($callback);
                    $this->setDbVersion($version);
                    $this->commit();
                    error_log("Datenbank erfolgreich auf Version {$version} aktualisiert.");
                } catch (Exception $e) {
                    if ($this->inTransaction()) {
                        $this->rollback();
                    }
                    error_log("Fehler beim Update auf {$version}: " . $e->getMessage());
                    throw $e;
                }
            }
        }
        
        // Prüfe und ergänze fehlende Spalten/Indizes
        $this->checkAndRepairSchema();
    }
    
    /**
     * Update 1.0.0 - Basistabellen
     */
    private function updateTo100() {
        // System Einstellungen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS system_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) NOT NULL UNIQUE,
            setting_value TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Benutzer
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            email VARCHAR(100) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            first_name VARCHAR(50),
            last_name VARCHAR(50),
            job_position VARCHAR(100) NULL,
            phone VARCHAR(40) NULL,
            mobile VARCHAR(40) NULL,
            role ENUM('admin', 'manager', 'monteur', 'user', 'website_editor') DEFAULT 'user',
            is_active TINYINT(1) DEFAULT 1,
            last_login DATETIME,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_role (role),
            INDEX idx_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Kunden
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS customers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_number VARCHAR(20) UNIQUE,
            company_name VARCHAR(100),
            salutation VARCHAR(20),
            first_name VARCHAR(50),
            last_name VARCHAR(50),
            email VARCHAR(100),
            phone VARCHAR(30),
            mobile VARCHAR(30),
            fax VARCHAR(30),
            website VARCHAR(100),
            tax_number VARCHAR(30),
            vat_id VARCHAR(30),
            street VARCHAR(100),
            zip_code VARCHAR(10),
            city VARCHAR(50),
            country VARCHAR(50) DEFAULT 'Deutschland',
            billing_street VARCHAR(100),
            billing_zip_code VARCHAR(10),
            billing_city VARCHAR(50),
            billing_country VARCHAR(50),
            delivery_street VARCHAR(100),
            delivery_zip_code VARCHAR(10),
            delivery_city VARCHAR(50),
            delivery_country VARCHAR(50),
            notes TEXT,
            status ENUM('active', 'inactive', 'prospect') DEFAULT 'active',
            assigned_to INT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_status (status),
            INDEX idx_customer_number (customer_number),
            INDEX idx_company (company_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Kundenkontakte
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS customer_contacts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NOT NULL,
            salutation VARCHAR(20),
            first_name VARCHAR(50),
            last_name VARCHAR(50),
            email VARCHAR(100),
            phone VARCHAR(30),
            mobile VARCHAR(30),
            department VARCHAR(50),
            position VARCHAR(50),
            is_main_contact TINYINT(1) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            INDEX idx_customer (customer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Kundennotizen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS customer_notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NOT NULL,
            user_id INT,
            note TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_customer (customer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Standard Admin Benutzer erstellen (Passwort: admin123)
        $adminHash = password_hash('admin123', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT IGNORE INTO users (username, email, password_hash, first_name, last_name, role) 
            VALUES ('admin', 'admin@crm.local', '{$adminHash}', 'Admin', 'User', 'admin')");
    }
    
    /**
     * Update 1.1.0 - Angebote und Aufträge
     */
    private function updateTo110() {
        // Angebote
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS offers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            offer_number VARCHAR(20) NOT NULL UNIQUE,
            customer_id INT NOT NULL,
            contact_id INT,
            project_id INT,
            user_id INT,
            title VARCHAR(200),
            description TEXT,
            status ENUM('draft', 'sent', 'accepted', 'rejected', 'expired') DEFAULT 'draft',
            valid_until DATE,
            subtotal DECIMAL(12,2) DEFAULT 0,
            discount_percent DECIMAL(5,2) DEFAULT 0,
            discount_amount DECIMAL(12,2) DEFAULT 0,
            tax_rate DECIMAL(5,2) DEFAULT 20,
            tax_amount DECIMAL(12,2) DEFAULT 0,
            total_amount DECIMAL(12,2) DEFAULT 0,
            notes TEXT,
            internal_notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY (contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_customer (customer_id),
            INDEX idx_status (status),
            INDEX idx_offer_number (offer_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Angebotspositionen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS offer_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            offer_id INT NOT NULL,
            position INT DEFAULT 1,
            item_type VARCHAR(50) DEFAULT 'normal',
            outline_position INT NULL,
            description TEXT NOT NULL,
            quantity DECIMAL(10,2) DEFAULT 1,
            unit VARCHAR(20) DEFAULT 'Stk',
            unit_price DECIMAL(12,2) DEFAULT 0,
            discount_percent DECIMAL(5,2) DEFAULT 0,
            discount_amount DECIMAL(12,2) DEFAULT 0,
            total_price DECIMAL(12,2) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE,
            INDEX idx_offer (offer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Aufträge
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_number VARCHAR(20) NOT NULL UNIQUE,
            offer_id INT,
            customer_id INT NOT NULL,
            contact_id INT,
            project_id INT,
            user_id INT,
            title VARCHAR(200),
            description TEXT,
            status ENUM('draft', 'confirmed', 'in_progress', 'completed', 'cancelled') DEFAULT 'draft',
            order_date DATE,
            delivery_date DATE,
            completion_date DATE,
            subtotal DECIMAL(12,2) DEFAULT 0,
            discount_percent DECIMAL(5,2) DEFAULT 0,
            discount_amount DECIMAL(12,2) DEFAULT 0,
            tax_rate DECIMAL(5,2) DEFAULT 20,
            tax_amount DECIMAL(12,2) DEFAULT 0,
            total_amount DECIMAL(12,2) DEFAULT 0,
            notes TEXT,
            internal_notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE SET NULL,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY (contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_customer (customer_id),
            INDEX idx_status (status),
            INDEX idx_order_number (order_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Auftragspositionen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS order_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            position INT DEFAULT 1,
            description TEXT NOT NULL,
            quantity DECIMAL(10,2) DEFAULT 1,
            unit VARCHAR(20) DEFAULT 'Stk',
            unit_price DECIMAL(12,2) DEFAULT 0,
            discount_percent DECIMAL(5,2) DEFAULT 0,
            total_price DECIMAL(12,2) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            INDEX idx_order (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    
    /**
     * Update 1.2.0 - Projekte und Zeiterfassung
     */
    private function updateTo120() {
        // Projekte
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS projects (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_number VARCHAR(20) NOT NULL UNIQUE,
            customer_id INT NOT NULL,
            order_id INT,
            name VARCHAR(200) NOT NULL,
            description TEXT,
            project_address TEXT NULL,
            status ENUM('planning', 'active', 'on_hold', 'completed', 'cancelled') DEFAULT 'planning',
            start_date DATE,
            end_date DATE,
            planned_hours DECIMAL(8,2) DEFAULT 0,
            actual_hours DECIMAL(8,2) DEFAULT 0,
            budget DECIMAL(12,2) DEFAULT 0,
            actual_cost DECIMAL(12,2) DEFAULT 0,
            hourly_rate DECIMAL(8,2) DEFAULT 0,
            manager_id INT,
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
            FOREIGN KEY (manager_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_customer (customer_id),
            INDEX idx_status (status),
            INDEX idx_project_number (project_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Projektaufgaben
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_tasks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            parent_id INT,
            name VARCHAR(200) NOT NULL,
            description TEXT,
            status ENUM('todo', 'in_progress', 'review', 'done') DEFAULT 'todo',
            priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
            assigned_to INT,
            estimated_hours DECIMAL(8,2) DEFAULT 0,
            actual_hours DECIMAL(8,2) DEFAULT 0,
            due_date DATE,
            completed_at DATETIME,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
            FOREIGN KEY (parent_id) REFERENCES project_tasks(id) ON DELETE SET NULL,
            FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_project (project_id),
            INDEX idx_status (status),
            INDEX idx_assigned (assigned_to)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Zeiterfassung
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS time_tracking (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            task_id INT,
            user_id INT NOT NULL,
            description TEXT,
            start_time DATETIME NOT NULL,
            end_time DATETIME,
            duration_minutes INT,
            hourly_rate DECIMAL(8,2) DEFAULT 0,
            billable TINYINT(1) DEFAULT 1,
            invoiced TINYINT(1) DEFAULT 0,
            invoice_id INT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
            FOREIGN KEY (task_id) REFERENCES project_tasks(id) ON DELETE SET NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_project (project_id),
            INDEX idx_user (user_id),
            INDEX idx_start_time (start_time)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    
    /**
     * Update 1.3.0 - Rechnungen und Gutschriften
     */
    private function updateTo130() {
        // Steuersätze
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS tax_rates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL,
            rate DECIMAL(5,2) NOT NULL,
            is_default TINYINT(1) DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Standard Steuersätze (Österreich: 20% Standard)
        $this->pdo->exec("INSERT IGNORE INTO tax_rates (name, rate, is_default) VALUES
            ('20% MwSt.', 20.00, 1),
            ('10% MwSt.', 10.00, 0),
            ('13% MwSt.', 13.00, 0),
            ('0% MwSt.', 0.00, 0)");
        
        // Zahlungsbedingungen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS payment_terms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL,
            days INT NOT NULL,
            discount_days INT DEFAULT 0,
            discount_percent DECIMAL(5,2) DEFAULT 0,
            is_default TINYINT(1) DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Standard Zahlungsbedingungen
        $this->pdo->exec("INSERT IGNORE INTO payment_terms (name, days, is_default) VALUES
            ('Sofort fällig', 0, 0),
            ('7 Tage netto', 7, 0),
            ('14 Tage netto', 14, 1),
            ('30 Tage netto', 30, 0),
            ('60 Tage netto', 60, 0)");
        
        // Rechnungen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS invoices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_number VARCHAR(40) NOT NULL UNIQUE,
            customer_id INT NOT NULL,
            contact_id INT,
            order_id INT,
            project_id INT,
            offer_id INT,
            user_id INT,
            invoice_type ENUM('standard', 'partial', 'down_payment', 'final') DEFAULT 'standard',
            reference_invoice_id INT,
            title VARCHAR(200),
            description TEXT,
            status ENUM('draft', 'sent', 'paid', 'partially_paid', 'overdue', 'cancelled') DEFAULT 'draft',
            invoice_date DATE,
            due_date DATE,
            paid_date DATE,
            subtotal DECIMAL(12,2) DEFAULT 0,
            discount_percent DECIMAL(5,2) DEFAULT 0,
            discount_amount DECIMAL(12,2) DEFAULT 0,
            tax_rate DECIMAL(5,2) DEFAULT 20,
            tax_amount DECIMAL(12,2) DEFAULT 0,
            total_amount DECIMAL(12,2) DEFAULT 0,
            paid_amount DECIMAL(12,2) DEFAULT 0,
            skonto_percent DECIMAL(5,2) DEFAULT 0,
            skonto_amount DECIMAL(12,2) DEFAULT 0,
            skonto_paid_amount DECIMAL(12,2) DEFAULT 0,
            skonto_payment_date DATE NULL,
            reminder_level INT DEFAULT 0,
            last_reminder_date DATE,
            notes TEXT,
            internal_notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY (contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
            FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE SET NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (reference_invoice_id) REFERENCES invoices(id) ON DELETE SET NULL,
            INDEX idx_customer (customer_id),
            INDEX idx_status (status),
            INDEX idx_invoice_number (invoice_number),
            INDEX idx_due_date (due_date),
            INDEX idx_reminder (reminder_level)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Rechnungspositionen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS invoice_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_id INT NOT NULL,
            position INT DEFAULT 1,
            description TEXT NOT NULL,
            quantity DECIMAL(10,2) DEFAULT 1,
            unit VARCHAR(20) DEFAULT 'Stk',
            unit_price DECIMAL(12,2) DEFAULT 0,
            discount_percent DECIMAL(5,2) DEFAULT 0,
            total_price DECIMAL(12,2) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
            INDEX idx_invoice (invoice_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Zahlungen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_id INT NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            payment_date DATE,
            payment_method ENUM('bank_transfer', 'cash', 'credit_card', 'paypal', 'other') DEFAULT 'bank_transfer',
            reference VARCHAR(100),
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
            INDEX idx_invoice (invoice_id),
            INDEX idx_payment_date (payment_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Gutschriften
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS credit_notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            credit_note_number VARCHAR(20) NOT NULL UNIQUE,
            invoice_id INT NOT NULL,
            customer_id INT NOT NULL,
            user_id INT,
            reason TEXT,
            status ENUM('draft', 'sent', 'refunded') DEFAULT 'draft',
            credit_date DATE,
            subtotal DECIMAL(12,2) DEFAULT 0,
            tax_rate DECIMAL(5,2) DEFAULT 20,
            tax_amount DECIMAL(12,2) DEFAULT 0,
            total_amount DECIMAL(12,2) DEFAULT 0,
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_invoice (invoice_id),
            INDEX idx_customer (customer_id),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Gutschriftspositionen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS credit_note_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            credit_note_id INT NOT NULL,
            position INT DEFAULT 1,
            description TEXT NOT NULL,
            quantity DECIMAL(10,2) DEFAULT 1,
            unit VARCHAR(20) DEFAULT 'Stk',
            unit_price DECIMAL(12,2) DEFAULT 0,
            total_price DECIMAL(12,2) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (credit_note_id) REFERENCES credit_notes(id) ON DELETE CASCADE,
            INDEX idx_credit_note (credit_note_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    
    /**
     * Update 1.4.0 - Mahnwesen
     */
    private function updateTo140() {
        // Mahnungen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS reminders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_id INT NOT NULL,
            reminder_number VARCHAR(20) NOT NULL,
            reminder_level INT NOT NULL DEFAULT 1,
            reminder_date DATE NOT NULL,
            due_date DATE,
            reminder_fee DECIMAL(10,2) DEFAULT 0,
            interest_amount DECIMAL(10,2) DEFAULT 0,
            total_amount DECIMAL(12,2) NOT NULL,
            status ENUM('sent', 'paid', 'escalated') DEFAULT 'sent',
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
            UNIQUE KEY unique_invoice_level (invoice_id, reminder_level),
            INDEX idx_invoice (invoice_id),
            INDEX idx_level (reminder_level),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Mahnstufen Konfiguration
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS reminder_levels (
            id INT AUTO_INCREMENT PRIMARY KEY,
            level INT NOT NULL UNIQUE,
            name VARCHAR(50) NOT NULL,
            days_after_due INT NOT NULL,
            fee DECIMAL(10,2) DEFAULT 0,
            interest_rate DECIMAL(5,2) DEFAULT 0,
            email_template TEXT,
            letter_template TEXT,
            is_active TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Standard Mahnstufen einfügen
        $this->pdo->exec("INSERT IGNORE INTO reminder_levels (level, name, days_after_due, fee, interest_rate) VALUES
            (1, 'Erste Mahnung', 14, 5.00, 0.00),
            (2, 'Zweite Mahnung', 30, 10.00, 5.00),
            (3, 'Dritte Mahnung', 45, 15.00, 8.00),
            (4, 'Inkasso', 60, 0.00, 9.00)");
    }
    
    /**
     * Update 1.5.0 - Ausgaben
     */
    private function updateTo150() {
        // Ausgaben
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS expenses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            expense_number VARCHAR(20) UNIQUE,
            project_id INT,
            category VARCHAR(50),
            description TEXT NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            tax_rate DECIMAL(5,2) DEFAULT 20,
            tax_amount DECIMAL(12,2) DEFAULT 0,
            total_amount DECIMAL(12,2) DEFAULT 0,
            expense_date DATE,
            receipt_path VARCHAR(255),
            supplier_name VARCHAR(100),
            supplier_vat_id VARCHAR(30),
            receipt_number VARCHAR(100),
            payment_method ENUM('bank_transfer', 'cash') DEFAULT 'bank_transfer',
            status ENUM('draft', 'approved', 'rejected', 'booked') DEFAULT 'draft',
            user_id INT,
            approved_by INT,
            approved_at DATETIME,
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_project (project_id),
            INDEX idx_status (status),
            INDEX idx_expense_date (expense_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Ausgabenkategorien
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS expense_categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL UNIQUE,
            description TEXT,
            is_active TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Standard Kategorien
        $this->pdo->exec("INSERT IGNORE INTO expense_categories (name) VALUES
            ('Büromaterial'),
            ('Reisekosten'),
            ('Software'),
            ('Hardware'),
            ('Marketing'),
            ('Telekommunikation'),
            ('Miete'),
            ('Versicherung'),
            ('Fortbildung'),
            ('Sonstiges')");
    }
    
    /**
     * Update 1.6.0 - Artikelstamm und Lagerverwaltung
     */
    private function updateTo160() {
        // Artikelkategorien
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS article_categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL UNIQUE,
            description TEXT,
            parent_id INT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (parent_id) REFERENCES article_categories(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Artikelstamm
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS articles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            article_number VARCHAR(50) NOT NULL UNIQUE,
            name VARCHAR(200) NOT NULL,
            description TEXT,
            category_id INT,
            supplier_id INT,
            supplier_article_number VARCHAR(50),
            purchase_price DECIMAL(12,2) DEFAULT 0,
            selling_price DECIMAL(12,2) DEFAULT 0,
            cost_price DECIMAL(12,2) DEFAULT 0,
            unit VARCHAR(20) DEFAULT 'Stk',
            tax_rate DECIMAL(5,2) DEFAULT 20,
            stock_quantity DECIMAL(10,2) DEFAULT 0,
            min_stock DECIMAL(10,2) DEFAULT 0,
            max_stock DECIMAL(10,2) DEFAULT 0,
            reorder_point DECIMAL(10,2) DEFAULT 0,
            storage_location VARCHAR(100),
            barcode VARCHAR(50),
            weight_kg DECIMAL(8,3) DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            is_service TINYINT(1) DEFAULT 0,
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (category_id) REFERENCES article_categories(id) ON DELETE SET NULL,
            INDEX idx_category (category_id),
            INDEX idx_article_number (article_number),
            INDEX idx_barcode (barcode),
            INDEX idx_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Lagerbewegungen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS stock_movements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            article_id INT NOT NULL,
            movement_type ENUM('in', 'out', 'adjustment', 'transfer') NOT NULL,
            quantity DECIMAL(10,2) NOT NULL,
            old_stock DECIMAL(10,2) NOT NULL,
            new_stock DECIMAL(10,2) NOT NULL,
            reference_type VARCHAR(50) NOT NULL,
            reference_id INT,
            notes TEXT,
            user_id INT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_article (article_id),
            INDEX idx_movement_type (movement_type),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Standardkategorien
        $this->pdo->exec("INSERT IGNORE INTO article_categories (name, description) VALUES
            ('Heizung', 'Heizungskomponenten und Zubehör'),
            ('Sanitär', 'Sanitärartikel und Installation'),
            ('Elektro', 'Elektroinstallation und Komponenten'),
            ('Lüftung', 'Lüftungstechnik und Klimatechnik'),
            ('Werkzeuge', 'Handwerkzeuge und Maschinen'),
            ('Material', 'Baustoffe und Verbrauchsmaterial'),
            ('Dienstleistung', 'Dienstleistungen und Arbeitszeit')");
    }
    
    /**
     * Update 1.7.0 - Bestellwesen und Firmeneinstellungen
     */
    private function updateTo170() {
        // Lieferanten
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS suppliers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            supplier_number VARCHAR(20) UNIQUE,
            company_name VARCHAR(100) NOT NULL,
            contact_person VARCHAR(100),
            email VARCHAR(100),
            phone VARCHAR(30),
            street VARCHAR(100),
            zip_code VARCHAR(10),
            city VARCHAR(50),
            country VARCHAR(50) DEFAULT 'Deutschland',
            vat_id VARCHAR(30),
            payment_terms VARCHAR(100),
            delivery_time_days INT DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_supplier_number (supplier_number),
            INDEX idx_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Bestellungen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS purchase_orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_number VARCHAR(20) NOT NULL UNIQUE,
            supplier_id INT NOT NULL,
            project_id INT,
            status ENUM('draft', 'sent', 'confirmed', 'partial', 'received', 'cancelled') DEFAULT 'draft',
            order_date DATE,
            expected_delivery DATE,
            actual_delivery DATE,
            subtotal DECIMAL(12,2) DEFAULT 0,
            tax_rate DECIMAL(5,2) DEFAULT 20,
            tax_amount DECIMAL(12,2) DEFAULT 0,
            total_amount DECIMAL(12,2) DEFAULT 0,
            notes TEXT,
            internal_notes TEXT,
            user_id INT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_supplier (supplier_id),
            INDEX idx_status (status),
            INDEX idx_order_number (order_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Bestellpositionen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS purchase_order_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            article_id INT,
            position INT DEFAULT 1,
            description TEXT NOT NULL,
            quantity DECIMAL(10,2) DEFAULT 1,
            received_quantity DECIMAL(10,2) DEFAULT 0,
            unit VARCHAR(20) DEFAULT 'Stk',
            unit_price DECIMAL(12,2) DEFAULT 0,
            total_price DECIMAL(12,2) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE SET NULL,
            INDEX idx_order (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Firmeneinstellungen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS company_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) NOT NULL UNIQUE,
            setting_value TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Frei gestaltbare Beleglayout-Templates
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS document_layout_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            doc_type VARCHAR(40) NOT NULL,
            name VARCHAR(120) NOT NULL,
            layout_json LONGTEXT NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_doc_type (doc_type),
            INDEX idx_active (is_active),
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS document_layout_template_versions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            template_id INT NOT NULL,
            version_no INT NOT NULL,
            action_type VARCHAR(20) NOT NULL DEFAULT 'save',
            name VARCHAR(120) NOT NULL,
            layout_json LONGTEXT NOT NULL,
            changed_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_template_version (template_id, version_no),
            FOREIGN KEY (template_id) REFERENCES document_layout_templates(id) ON DELETE CASCADE,
            FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        // Standard-Firmeneinstellungen
        $defaultSettings = [
            ['company_name', 'Ihr Unternehmen'],
            ['company_street', ''],
            ['company_zip', ''],
            ['company_city', ''],
            ['company_phone', ''],
            ['company_email', ''],
            ['company_website', ''],
            ['company_vat_id', ''],
            ['company_tax_number', ''],
            ['company_bank', ''],
            ['company_iban', ''],
            ['company_bic', ''],
            ['company_logo', ''],
            ['invoice_prefix', 'RE'],
            ['offer_prefix', 'AN'],
            ['order_prefix', 'AU'],
            ['default_tax_rate', '20'],
            ['default_payment_terms', '14']
        ];
        
        foreach ($defaultSettings as $setting) {
            $this->pdo->exec("INSERT IGNORE INTO company_settings (setting_key, setting_value) 
                VALUES ('{$setting[0]}', '{$setting[1]}')");
        }
        
        // Ausgaben-Erweiterung für OCR
        $this->pdo->exec("ALTER TABLE expenses ADD COLUMN IF NOT EXISTS ocr_data TEXT AFTER receipt_path");
        $this->pdo->exec("ALTER TABLE expenses ADD COLUMN IF NOT EXISTS ocr_confidence DECIMAL(5,2) DEFAULT 0 AFTER ocr_data");
        $this->pdo->exec("ALTER TABLE expenses ADD COLUMN IF NOT EXISTS receipt_number VARCHAR(100) NULL AFTER supplier_vat_id");
        $this->pdo->exec("ALTER TABLE expenses ADD COLUMN IF NOT EXISTS payment_method ENUM('bank_transfer', 'cash') DEFAULT 'bank_transfer' AFTER supplier_vat_id");
    }
    
    /**
     * Update 1.8.0 - Papierkorb-System
     */
    private function updateTo180() {
        // Papierkorb-Tabelle erstellen
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS trash (
            id INT AUTO_INCREMENT PRIMARY KEY,
            original_table VARCHAR(50) NOT NULL,
            original_id INT NOT NULL,
            data_json LONGTEXT NOT NULL,
            related_data_json LONGTEXT,
            deleted_by INT,
            deleted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (deleted_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_table (original_table),
            INDEX idx_deleted_at (deleted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        error_log("Papierkorb-Tabelle erstellt.");
    }

    /**
     * Update 1.9.0 - Artikelsuche: Indizes + optionales Such-Log
     */
    private function updateTo190() {
        if ($this->tableExists('articles')) {
            if (!$this->indexExists('articles', 'idx_art_active_number')) {
                $this->pdo->exec("ALTER TABLE articles ADD INDEX idx_art_active_number (is_active, article_number)");
                error_log("Index idx_art_active_number auf articles angelegt.");
            }
            if (!$this->indexExists('articles', 'idx_art_active_name')) {
                $this->pdo->exec("ALTER TABLE articles ADD INDEX idx_art_active_name (is_active, name(191))");
                error_log("Index idx_art_active_name auf articles angelegt.");
            }
        }

        if ($this->tableExists('users')) {
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS article_search_log (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                user_id INT DEFAULT NULL,
                query VARCHAR(255) NOT NULL,
                result_count INT DEFAULT 0,
                duration_ms INT DEFAULT 0,
                used_contains TINYINT(1) DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_asl_created (created_at),
                INDEX idx_asl_user_created (user_id, created_at),
                CONSTRAINT fk_asl_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } else {
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS article_search_log (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                user_id INT DEFAULT NULL,
                query VARCHAR(255) NOT NULL,
                result_count INT DEFAULT 0,
                duration_ms INT DEFAULT 0,
                used_contains TINYINT(1) DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_asl_created (created_at),
                INDEX idx_asl_user_created (user_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }

        error_log("Update 1.9.0: Artikelsuche-Indizes und article_search_log bereit.");
    }

    /**
     * Update 2.0.0 - Bestellvorschläge, Kunden-Typ, Projektfarbe Kalender
     */
    private function updateTo200() {
        if ($this->tableExists('purchase_orders') && !$this->columnExists('purchase_orders', 'is_reorder_suggestion')) {
            $this->pdo->exec("ALTER TABLE purchase_orders ADD COLUMN is_reorder_suggestion TINYINT(1) NOT NULL DEFAULT 0 AFTER internal_notes");
        }
        if ($this->tableExists('customers') && !$this->columnExists('customers', 'customer_type')) {
            $this->pdo->exec("ALTER TABLE customers ADD COLUMN customer_type ENUM('private','b2b') NOT NULL DEFAULT 'private' AFTER customer_number");
        }
        if ($this->tableExists('customers') && !$this->columnExists('customers', 'contact_person')) {
            $this->pdo->exec("ALTER TABLE customers ADD COLUMN contact_person VARCHAR(120) NULL AFTER company_name");
        }
        if ($this->tableExists('projects') && !$this->columnExists('projects', 'site_color')) {
            $this->pdo->exec("ALTER TABLE projects ADD COLUMN site_color VARCHAR(7) NULL DEFAULT NULL COMMENT 'Kalenderfarbe' AFTER end_date");
        }
        $this->pdo->exec("INSERT IGNORE INTO company_settings (setting_key, setting_value) VALUES
            ('dashboard_weather_lat', '48.2082'),
            ('dashboard_weather_lon', '16.3738'),
            ('controlling_default_hour_rate', '55')");
        error_log('Update 2.0.0: is_reorder_suggestion, customer_type, contact_person, site_color.');
    }

    /**
     * Update 2.1.0 - Projektdokumente (Ordner + Dateien)
     */
    private function updateTo210() {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_doc_folders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            parent_id INT NULL,
            name VARCHAR(255) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by INT NULL,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
            FOREIGN KEY (parent_id) REFERENCES project_doc_folders(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_proj_parent (project_id, parent_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_doc_files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            folder_id INT NULL,
            original_filename VARCHAR(500) NOT NULL,
            storage_relative VARCHAR(500) NOT NULL,
            file_size BIGINT DEFAULT 0,
            mime_type VARCHAR(255) DEFAULT '',
            description TEXT NULL,
            uploaded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            uploaded_by INT NULL,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
            FOREIGN KEY (folder_id) REFERENCES project_doc_folders(id) ON DELETE CASCADE,
            FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_proj_folder (project_id, folder_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.1.0: project_doc_folders, project_doc_files.');
    }

    /**
     * Update 2.2.0 - Handschriftliche Projektnotizen (Strichdaten JSON)
     */
    private function updateTo220() {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_handwriting_notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            title VARCHAR(255) NOT NULL DEFAULT 'Notiz',
            stroke_data MEDIUMTEXT NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by INT NULL,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_hw_project (project_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.2.0: project_handwriting_notes.');
    }

    /**
     * Update 2.3.0 - Artikelstamm: Rabattgruppe, Preiskennzeichen, Mindest-Verkaufsmenge
     */
    private function updateTo230() {
        if ($this->tableExists('articles')) {
            $articleCols = [
                'datanorm_status' => "ALTER TABLE articles ADD COLUMN datanorm_status VARCHAR(5) DEFAULT NULL",
                'datanorm_matchcode' => "ALTER TABLE articles ADD COLUMN datanorm_matchcode VARCHAR(20) DEFAULT NULL",
                'datanorm_price_unit' => "ALTER TABLE articles ADD COLUMN datanorm_price_unit DECIMAL(10,2) DEFAULT 0",
                'datanorm_pack_qty' => "ALTER TABLE articles ADD COLUMN datanorm_pack_qty DECIMAL(10,2) DEFAULT 0",
                'datanorm_group_1' => "ALTER TABLE articles ADD COLUMN datanorm_group_1 VARCHAR(50) DEFAULT NULL",
                'datanorm_group_2' => "ALTER TABLE articles ADD COLUMN datanorm_group_2 VARCHAR(50) DEFAULT NULL",
                'replacement_article_number' => "ALTER TABLE articles ADD COLUMN replacement_article_number VARCHAR(100) DEFAULT NULL",
                'discount_group' => "ALTER TABLE articles ADD COLUMN discount_group VARCHAR(50) DEFAULT NULL COMMENT 'Rabattgruppe (DATANORM A-Satz Feldindex 12)'",
                'price_indicator' => "ALTER TABLE articles ADD COLUMN price_indicator VARCHAR(30) DEFAULT NULL COMMENT 'Preiskennzeichen (DATANORM A-Satz Feldindex 13)'",
                'min_sales_qty' => "ALTER TABLE articles ADD COLUMN min_sales_qty DECIMAL(12,3) DEFAULT NULL COMMENT 'Mindest-Verkaufsmenge (DATANORM A-Satz Feldindex 14)'",
            ];
            foreach ($articleCols as $col => $sql) {
                if (!$this->columnExists('articles', $col)) {
                    try {
                        $this->pdo->exec($sql);
                    } catch (PDOException $e) {
                        error_log('Update 2.3.0 articles.' . $col . ': ' . $e->getMessage());
                    }
                }
            }
        }
        error_log('Update 2.3.0: articles Stammdaten/DATANORM-Felder.');
    }

    /**
     * Update 2.3.1 - Kategorie → Hauptwarengruppe: alte Kategorienamen nach datanorm_group_1 übernehmen
     */
    private function updateTo231() {
        if ($this->tableExists('articles') && $this->tableExists('article_categories')) {
            if ($this->columnExists('articles', 'datanorm_group_1')) {
                try {
                    $this->pdo->exec("UPDATE articles a
                        INNER JOIN article_categories ac ON a.category_id = ac.id
                        SET a.datanorm_group_1 = ac.name
                        WHERE (a.datanorm_group_1 IS NULL OR TRIM(a.datanorm_group_1) = '')
                        AND a.category_id IS NOT NULL");
                } catch (PDOException $e) {
                    error_log('Update 2.3.1 migration: ' . $e->getMessage());
                }
            }
        }
        error_log('Update 2.3.1: Hauptwarengruppe aus Kategorie übernommen (wo leer).');
    }

    /**
     * Update 2.4.0 - DATANORM Warengruppen (.WRG) + Set-Stücklisten (J-Sätze DATASETS.*)
     */
    private function updateTo240() {
        if ($this->tableExists('articles') && !$this->columnExists('articles', 'is_set_article')) {
            $this->pdo->exec("ALTER TABLE articles ADD COLUMN is_set_article TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Hat Stückliste aus DATASETS/J-Sätzen'");
        }
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS datanorm_warengruppen (
            code VARCHAR(32) NOT NULL,
            name VARCHAR(500) NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (code),
            INDEX idx_wg_name (name(191))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS datanorm_set_components (
            id INT AUTO_INCREMENT PRIMARY KEY,
            set_article_number VARCHAR(100) NOT NULL,
            line_no INT NOT NULL,
            quantity DECIMAL(16,6) NOT NULL DEFAULT 1,
            component_article_number VARCHAR(100) NOT NULL,
            line_label VARCHAR(500) DEFAULT NULL,
            source_file VARCHAR(255) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_set_line (set_article_number, line_no),
            INDEX idx_set (set_article_number),
            INDEX idx_comp (component_article_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        error_log('Update 2.4.0: datanorm_warengruppen, datanorm_set_components, is_set_article.');
    }

    /**
     * Update 2.5.0 - Zahlungsbedingungen (FK) auf Angebot & Auftrag
     */
    private function updateTo250() {
        if ($this->tableExists('offers') && !$this->columnExists('offers', 'payment_term_id')) {
            try {
                $this->pdo->exec("ALTER TABLE offers ADD COLUMN payment_term_id INT NULL AFTER project_id");
            } catch (PDOException $e) {
                error_log('Update 2.5.0 offers.payment_term_id: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('orders') && !$this->columnExists('orders', 'payment_term_id')) {
            try {
                $this->pdo->exec("ALTER TABLE orders ADD COLUMN payment_term_id INT NULL AFTER project_id");
            } catch (PDOException $e) {
                error_log('Update 2.5.0 orders.payment_term_id: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('payment_terms')) {
            if ($this->tableExists('offers') && $this->columnExists('offers', 'payment_term_id')) {
                try {
                    $this->pdo->exec("ALTER TABLE offers ADD CONSTRAINT fk_offers_payment_term FOREIGN KEY (payment_term_id) REFERENCES payment_terms(id) ON DELETE SET NULL");
                } catch (PDOException $e) {
                    error_log('Update 2.5.0 fk_offers_payment_term: ' . $e->getMessage());
                }
            }
            if ($this->tableExists('orders') && $this->columnExists('orders', 'payment_term_id')) {
                try {
                    $this->pdo->exec("ALTER TABLE orders ADD CONSTRAINT fk_orders_payment_term FOREIGN KEY (payment_term_id) REFERENCES payment_terms(id) ON DELETE SET NULL");
                } catch (PDOException $e) {
                    error_log('Update 2.5.0 fk_orders_payment_term: ' . $e->getMessage());
                }
            }
        }
        error_log('Update 2.5.0: offers/orders payment_term_id.');
    }

    /**
     * Update 2.6.0 - Projekt-Einsatzplanung (Tagesdisposition)
     */
    private function updateTo260() {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_deployments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            deployment_date DATE NOT NULL,
            project_id INT NULL,
            customer_id INT NULL,
            assigned_user_id INT NULL,
            tool_notes TEXT NULL,
            material_notes TEXT NULL,
            general_notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
            FOREIGN KEY (assigned_user_id) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_pd_date (deployment_date),
            INDEX idx_pd_project (project_id),
            INDEX idx_pd_customer (customer_id),
            INDEX idx_pd_user (assigned_user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        error_log('Update 2.6.0: project_deployments erstellt.');
    }

    /**
     * Update 2.7.0 - Kassabuch revisionssicher erweitern
     */
    private function updateTo270() {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS cashbook (
            id INT AUTO_INCREMENT PRIMARY KEY,
            booking_number VARCHAR(40) NULL,
            date DATE NOT NULL,
            receipt_number VARCHAR(50),
            description TEXT NOT NULL,
            type ENUM('income', 'expense') NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            tax_rate DECIMAL(5,2) DEFAULT 0,
            tax_amount DECIMAL(12,2) DEFAULT 0,
            opening_balance DECIMAL(12,2) DEFAULT 0,
            closing_balance DECIMAL(12,2) DEFAULT 0,
            category VARCHAR(50),
            reference_type VARCHAR(50) NULL,
            reference_id INT NULL,
            is_system_generated TINYINT(1) DEFAULT 0,
            is_storno TINYINT(1) DEFAULT 0,
            storno_of_id INT NULL,
            storno_reason VARCHAR(255) NULL,
            user_id INT,
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_date (date),
            INDEX idx_type (type),
            INDEX idx_booking_number (booking_number),
            INDEX idx_reference (reference_type, reference_id),
            INDEX idx_storno_of (storno_of_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        if ($this->tableExists('cashbook')) {
            try {
                $this->pdo->exec("ALTER TABLE cashbook ADD COLUMN IF NOT EXISTS booking_number VARCHAR(40) NULL AFTER id");
                $this->pdo->exec("ALTER TABLE cashbook ADD COLUMN IF NOT EXISTS tax_rate DECIMAL(5,2) DEFAULT 0 AFTER amount");
                $this->pdo->exec("ALTER TABLE cashbook ADD COLUMN IF NOT EXISTS tax_amount DECIMAL(12,2) DEFAULT 0 AFTER tax_rate");
                $this->pdo->exec("ALTER TABLE cashbook ADD COLUMN IF NOT EXISTS reference_type VARCHAR(50) NULL AFTER category");
                $this->pdo->exec("ALTER TABLE cashbook ADD COLUMN IF NOT EXISTS reference_id INT NULL AFTER reference_type");
                $this->pdo->exec("ALTER TABLE cashbook ADD COLUMN IF NOT EXISTS is_system_generated TINYINT(1) DEFAULT 0 AFTER reference_id");
                $this->pdo->exec("ALTER TABLE cashbook ADD COLUMN IF NOT EXISTS is_storno TINYINT(1) DEFAULT 0 AFTER is_system_generated");
                $this->pdo->exec("ALTER TABLE cashbook ADD COLUMN IF NOT EXISTS storno_of_id INT NULL AFTER is_storno");
                $this->pdo->exec("ALTER TABLE cashbook ADD COLUMN IF NOT EXISTS storno_reason VARCHAR(255) NULL AFTER storno_of_id");
            } catch (PDOException $e) {
                error_log('cashbook schema update: ' . $e->getMessage());
            }
        }
        error_log('Update 2.7.0: cashbook erweitert.');
    }

    /**
     * Update 2.8.0 - Wartungsmanagement (installierte Anlagen, Erinnerungen, E-Mail-Templates)
     */
    private function updateTo280() {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS equipment (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NOT NULL,
            article_id INT NULL,
            name VARCHAR(200) NOT NULL,
            device_type VARCHAR(100) NOT NULL,
            manufacturer VARCHAR(100),
            model VARCHAR(100),
            serial_number VARCHAR(100),
            installation_date DATE NOT NULL,
            location VARCHAR(255),
            warranty_until DATE,
            maintenance_interval_months INT NOT NULL DEFAULT 12,
            last_maintenance_date DATE,
            next_maintenance_date DATE,
            reminder_lead_days INT NOT NULL DEFAULT 14 COMMENT 'Tage vor naechster Wartung: Erinnerung an Mitarbeiter',
            default_contact_method ENUM('email','phone') NOT NULL DEFAULT 'email' COMMENT 'Geplanter Kundenkontakt',
            notes TEXT,
            status ENUM('active','inactive','disposed') DEFAULT 'active',
            created_by INT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_customer (customer_id),
            INDEX idx_next_maintenance (next_maintenance_date),
            INDEX idx_status (status),
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE SET NULL,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS maintenance_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            device_type VARCHAR(100),
            subject VARCHAR(255) NOT NULL,
            body TEXT NOT NULL,
            is_default TINYINT DEFAULT 0,
            is_active TINYINT DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_device_type (device_type),
            INDEX idx_default (is_default)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS maintenance_reminders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            equipment_id INT NOT NULL,
            customer_id INT NOT NULL,
            scheduled_date DATE NOT NULL,
            contact_method ENUM('email','phone','both') NOT NULL DEFAULT 'email',
            template_id INT,
            status ENUM('pending','sent','completed','skipped','cancelled') DEFAULT 'pending',
            email_subject VARCHAR(255),
            email_body TEXT,
            email_sent_at DATETIME,
            email_sent_by INT,
            phone_called_at DATETIME,
            phone_called_by INT,
            phone_notes TEXT,
            customer_response ENUM('no_response','confirmed','postponed','declined') DEFAULT 'no_response',
            completed_at DATETIME,
            completed_by INT,
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_equipment (equipment_id),
            INDEX idx_customer (customer_id),
            INDEX idx_scheduled (scheduled_date),
            INDEX idx_status (status),
            FOREIGN KEY (equipment_id) REFERENCES equipment(id) ON DELETE CASCADE,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY (template_id) REFERENCES maintenance_templates(id) ON DELETE SET NULL,
            FOREIGN KEY (email_sent_by) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (phone_called_by) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (completed_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS reminder_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            reminder_id INT NOT NULL,
            action VARCHAR(50) NOT NULL,
            action_by INT,
            details TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_reminder (reminder_id),
            FOREIGN KEY (reminder_id) REFERENCES maintenance_reminders(id) ON DELETE CASCADE,
            FOREIGN KEY (action_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $tplCount = $this->fetchOne("SELECT COUNT(*) AS c FROM maintenance_templates");
        if ($tplCount && intval($tplCount['c']) === 0) {
            $this->pdo->exec("INSERT INTO maintenance_templates (name, device_type, subject, body, is_default) VALUES
            ('Wartungserinnerung Luftwärmepumpe', 'Luftwärmepumpe', 'Wartung Ihrer Luftwärmepumpe steht an', 'Sehr geehrte Damen und Herren,

Ihre Luftwärmepumpe (Seriennummer: {serial_number}, installiert am {installation_date}) benötigt bald eine regelmäßige Wartung.

Bitte vereinbaren Sie einen Termin:
Telefon: {company_phone}
E-Mail: {company_email}

Mit freundlichen Grüßen
{company_name}', 1),
            ('Wartungserinnerung Gasheizung', 'Gasheizung', 'Wartung Ihrer Gasheizung', 'Sehr geehrte Damen und Herren,

die jährliche Wartung Ihrer Gasheizung (Seriennummer: {serial_number}) steht an.

Telefon: {company_phone}

Mit freundlichen Grüßen
{company_name}', 0),
            ('Wartungserinnerung Solaranlage', 'Solaranlage', 'Wartung Ihrer Solaranlage empfohlen', 'Sehr geehrte Damen und Herren,

Ihre Solaranlage sollte geprüft werden.

Kontakt: {company_phone} / {company_email}

Mit freundlichen Grüßen
{company_name}', 0)");
        }
        error_log('Update 2.8.0: Wartungsmanagement-Tabellen (equipment, maintenance_templates, maintenance_reminders, reminder_logs).');
    }

    /**
     * Update 2.9.0 - Anlagen optional einem Projekt zuordnen (Projekt-Tab Wartung)
     */
    private function updateTo290() {
        if ($this->tableExists('equipment') && $this->tableExists('projects') && !$this->columnExists('equipment', 'project_id')) {
            try {
                $this->pdo->exec('ALTER TABLE equipment ADD COLUMN project_id INT NULL AFTER customer_id');
            } catch (PDOException $e) {
                error_log('Update 2.9.0 equipment.project_id: ' . $e->getMessage());
            }
            if (!$this->indexExists('equipment', 'idx_equipment_project')) {
                try {
                    $this->pdo->exec('ALTER TABLE equipment ADD INDEX idx_equipment_project (project_id)');
                } catch (PDOException $e) {
                    error_log('Update 2.9.0 idx_equipment_project: ' . $e->getMessage());
                }
            }
            try {
                $this->pdo->exec('ALTER TABLE equipment ADD CONSTRAINT fk_equipment_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL');
            } catch (PDOException $e) {
                error_log('Update 2.9.0 fk_equipment_project: ' . $e->getMessage());
            }
        }
        error_log('Update 2.9.0: equipment.project_id.');
    }

    /**
     * Update 2.10.0 - Warengruppen (DATANORM) = Artikelkategorien: Code-Spalte, Import-Zuordnung
     */
    private function updateTo2100() {
        if ($this->tableExists('article_categories') && !$this->columnExists('article_categories', 'datanorm_code')) {
            try {
                $this->pdo->exec('ALTER TABLE article_categories ADD COLUMN datanorm_code VARCHAR(50) NULL AFTER name');
            } catch (PDOException $e) {
                error_log('Update 2.10.0 article_categories.datanorm_code: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('article_categories') && $this->columnExists('article_categories', 'datanorm_code')) {
            if (!$this->indexExists('article_categories', 'uq_article_categories_datanorm_code')) {
                try {
                    $this->pdo->exec('CREATE UNIQUE INDEX uq_article_categories_datanorm_code ON article_categories (datanorm_code)');
                } catch (PDOException $e) {
                    error_log('Update 2.10.0 uq_article_categories_datanorm_code: ' . $e->getMessage());
                }
            }
        }
        if ($this->tableExists('datanorm_warengruppen') && $this->tableExists('article_categories')
            && $this->columnExists('article_categories', 'datanorm_code')) {
            try {
                $this->pdo->exec(
                    "INSERT INTO article_categories (name, description, datanorm_code, parent_id)
                     SELECT dw.name, CONCAT('DATANORM Warengruppe, Code ', dw.code), dw.code, NULL
                     FROM datanorm_warengruppen dw
                     WHERE NOT EXISTS (SELECT 1 FROM article_categories ac WHERE ac.datanorm_code = dw.code)"
                );
            } catch (PDOException $e) {
                error_log('Update 2.10.0 migrate datanorm_warengruppen: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('articles') && $this->tableExists('article_categories')
            && $this->columnExists('article_categories', 'datanorm_code')) {
            try {
                $this->pdo->exec(
                    "UPDATE articles a
                     INNER JOIN article_categories ac ON ac.datanorm_code = a.datanorm_group_1 AND TRIM(a.datanorm_group_1) <> ''
                     SET a.category_id = ac.id
                     WHERE (a.category_id IS NULL OR a.category_id = 0)"
                );
            } catch (PDOException $e) {
                error_log('Update 2.10.0 articles.category_id backfill: ' . $e->getMessage());
            }
        }
        error_log('Update 2.10.0: article_categories.datanorm_code, Warengruppen-Kategorien.');
    }

    /**
     * Update 2.11.0 - Projektzuordnung für Gutschriften
     */
    private function updateTo2110() {
        if ($this->tableExists('credit_notes') && !$this->columnExists('credit_notes', 'project_id')) {
            try {
                $this->pdo->exec("ALTER TABLE credit_notes ADD COLUMN project_id INT NULL AFTER customer_id");
            } catch (PDOException $e) {
                error_log('Update 2.11.0 credit_notes.project_id: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('credit_notes') && $this->columnExists('credit_notes', 'project_id')) {
            if (!$this->indexExists('credit_notes', 'idx_credit_notes_project')) {
                try {
                    $this->pdo->exec("CREATE INDEX idx_credit_notes_project ON credit_notes (project_id)");
                } catch (PDOException $e) {
                    error_log('Update 2.11.0 idx_credit_notes_project: ' . $e->getMessage());
                }
            }
            try {
                $this->pdo->exec(
                    "UPDATE credit_notes cn
                     INNER JOIN invoices i ON i.id = cn.invoice_id
                     SET cn.project_id = i.project_id
                     WHERE cn.project_id IS NULL AND i.project_id IS NOT NULL"
                );
            } catch (PDOException $e) {
                error_log('Update 2.11.0 credit_notes.project_id backfill: ' . $e->getMessage());
            }
            if ($this->tableExists('projects') && !$this->foreignKeyExists('credit_notes', 'fk_credit_notes_project')) {
                try {
                    $this->pdo->exec("ALTER TABLE credit_notes ADD CONSTRAINT fk_credit_notes_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL");
                } catch (PDOException $e) {
                    error_log('Update 2.11.0 fk_credit_notes_project: ' . $e->getMessage());
                }
            }
        }
        error_log('Update 2.11.0: credit_notes.project_id.');
    }

    /**
     * Update 2.12.0 - Lieferscheine
     */
    private function updateTo2120() {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS delivery_notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            delivery_note_number VARCHAR(40) NOT NULL UNIQUE,
            order_id INT NULL,
            customer_id INT NOT NULL,
            contact_id INT NULL,
            project_id INT NULL,
            user_id INT NULL,
            title VARCHAR(200),
            description TEXT,
            status ENUM('draft', 'sent', 'delivered', 'cancelled') DEFAULT 'draft',
            delivery_date DATE,
            subtotal DECIMAL(12,2) DEFAULT 0,
            discount_percent DECIMAL(5,2) DEFAULT 0,
            discount_amount DECIMAL(12,2) DEFAULT 0,
            tax_rate DECIMAL(5,2) DEFAULT 20,
            tax_amount DECIMAL(12,2) DEFAULT 0,
            total_amount DECIMAL(12,2) DEFAULT 0,
            notes TEXT,
            internal_notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY (contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_delivery_notes_customer (customer_id),
            INDEX idx_delivery_notes_status (status),
            INDEX idx_delivery_notes_number (delivery_note_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS delivery_note_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            delivery_note_id INT NOT NULL,
            position INT DEFAULT 1,
            item_type VARCHAR(50) DEFAULT 'normal',
            description TEXT NOT NULL,
            quantity DECIMAL(10,2) DEFAULT 1,
            unit VARCHAR(20) DEFAULT 'Stk',
            unit_price DECIMAL(12,2) DEFAULT 0,
            discount_percent DECIMAL(5,2) DEFAULT 0,
            discount_amount DECIMAL(12,2) DEFAULT 0,
            total_price DECIMAL(12,2) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (delivery_note_id) REFERENCES delivery_notes(id) ON DELETE CASCADE,
            INDEX idx_delivery_note_items_note (delivery_note_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        error_log('Update 2.12.0: delivery_notes, delivery_note_items.');
    }

    /**
     * Update 2.13.0 - Lagerreservierung, Ausfolgeschein, mobile Scan-Ausgabe
     */
    private function updateTo2130() {
        if ($this->tableExists('order_items') && !$this->columnExists('order_items', 'article_id')) {
            $this->pdo->exec("ALTER TABLE order_items ADD COLUMN article_id INT NULL AFTER order_id");
            $this->pdo->exec("ALTER TABLE order_items ADD INDEX idx_order_items_article (article_id)");
            $this->pdo->exec("ALTER TABLE order_items ADD CONSTRAINT fk_order_items_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE SET NULL");
        }
        if ($this->tableExists('delivery_note_items') && !$this->columnExists('delivery_note_items', 'article_id')) {
            $this->pdo->exec("ALTER TABLE delivery_note_items ADD COLUMN article_id INT NULL AFTER delivery_note_id");
            $this->pdo->exec("ALTER TABLE delivery_note_items ADD INDEX idx_delivery_note_items_article (article_id)");
            $this->pdo->exec("ALTER TABLE delivery_note_items ADD CONSTRAINT fk_delivery_note_items_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE SET NULL");
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS stock_reservations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NULL,
            order_id INT NOT NULL,
            order_item_id INT NULL,
            article_id INT NOT NULL,
            reserved_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
            issued_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
            status ENUM('reserved','issued','released') DEFAULT 'reserved',
            reserved_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            released_at DATETIME NULL,
            notes TEXT NULL,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE SET NULL,
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE,
            INDEX idx_stock_res_project (project_id),
            INDEX idx_stock_res_order (order_id),
            INDEX idx_stock_res_article_status (article_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS issue_slips (
            id INT AUTO_INCREMENT PRIMARY KEY,
            issue_slip_number VARCHAR(40) NOT NULL UNIQUE,
            delivery_note_id INT NULL,
            order_id INT NULL,
            project_id INT NULL,
            customer_id INT NULL,
            status ENUM('draft','released','in_progress','completed','cancelled') DEFAULT 'draft',
            signature_name VARCHAR(120) NULL,
            signature_data LONGTEXT NULL,
            signed_at DATETIME NULL,
            notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (delivery_note_id) REFERENCES delivery_notes(id) ON DELETE SET NULL,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_issue_slips_status (status),
            INDEX idx_issue_slips_project (project_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS issue_slip_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            issue_slip_id INT NOT NULL,
            delivery_note_item_id INT NULL,
            article_id INT NOT NULL,
            description TEXT,
            storage_location VARCHAR(120) NULL,
            article_barcode VARCHAR(80) NULL,
            scan_code VARCHAR(80) NOT NULL UNIQUE,
            required_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
            issued_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (issue_slip_id) REFERENCES issue_slips(id) ON DELETE CASCADE,
            FOREIGN KEY (delivery_note_item_id) REFERENCES delivery_note_items(id) ON DELETE SET NULL,
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE,
            INDEX idx_issue_items_slip (issue_slip_id),
            INDEX idx_issue_items_article (article_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.13.0: order_items.article_id, reservations, issue_slips.');
    }

    /**
     * Update 2.14.0 - Projektadresse für Belegdruck
     */
    private function updateTo2140() {
        if ($this->tableExists('projects') && !$this->columnExists('projects', 'project_address')) {
            $this->pdo->exec("ALTER TABLE projects ADD COLUMN project_address TEXT NULL AFTER description");
        }
        error_log('Update 2.14.0: projects.project_address.');
    }

    /**
     * Update 2.15.0 - Teil-Auslieferung und Bestellstatus pro Auftragsposition
     */
    private function updateTo2150() {
        if ($this->tableExists('order_items') && !$this->columnExists('order_items', 'procurement_status')) {
            $this->pdo->exec("ALTER TABLE order_items ADD COLUMN procurement_status VARCHAR(30) NOT NULL DEFAULT 'stock_available' AFTER article_id");
        }
        if ($this->tableExists('delivery_note_items') && !$this->columnExists('delivery_note_items', 'order_item_id')) {
            $this->pdo->exec("ALTER TABLE delivery_note_items ADD COLUMN order_item_id INT NULL AFTER delivery_note_id");
            $this->pdo->exec("ALTER TABLE delivery_note_items ADD INDEX idx_delivery_note_items_order_item (order_item_id)");
            if ($this->tableExists('order_items')) {
                $this->pdo->exec("ALTER TABLE delivery_note_items ADD CONSTRAINT fk_delivery_note_items_order_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE SET NULL");
            }
        }
        error_log('Update 2.15.0: order item procurement status + delivery mapping.');
    }

    /**
     * Update 2.16.0 - Lieferscheinstatus "in Auslieferung"
     */
    private function updateTo2160() {
        if ($this->tableExists('delivery_notes') && $this->columnExists('delivery_notes', 'status')) {
            $this->pdo->exec("ALTER TABLE delivery_notes MODIFY COLUMN status ENUM('draft', 'sent', 'in_delivery', 'delivered', 'cancelled') DEFAULT 'draft'");
        }
        error_log('Update 2.16.0: delivery_notes.status includes in_delivery.');
    }

    /**
     * Update 2.17.0 - stock_movements reference_type flexibilisieren
     */
    private function updateTo2170() {
        if ($this->tableExists('stock_movements') && $this->columnExists('stock_movements', 'reference_type')) {
            $this->pdo->exec("ALTER TABLE stock_movements MODIFY COLUMN reference_type VARCHAR(50) NOT NULL");
        }

        if ($this->tableExists('customers')) {
            if (!$this->columnExists('customers', 'delivery_street')) {
                try { $this->pdo->exec("ALTER TABLE customers ADD COLUMN delivery_street VARCHAR(100) NULL AFTER billing_country"); } catch (PDOException $e) {}
            }
            if (!$this->columnExists('customers', 'delivery_zip_code')) {
                try { $this->pdo->exec("ALTER TABLE customers ADD COLUMN delivery_zip_code VARCHAR(10) NULL AFTER delivery_street"); } catch (PDOException $e) {}
            }
            if (!$this->columnExists('customers', 'delivery_city')) {
                try { $this->pdo->exec("ALTER TABLE customers ADD COLUMN delivery_city VARCHAR(50) NULL AFTER delivery_zip_code"); } catch (PDOException $e) {}
            }
            if (!$this->columnExists('customers', 'delivery_country')) {
                try { $this->pdo->exec("ALTER TABLE customers ADD COLUMN delivery_country VARCHAR(50) NULL AFTER delivery_city"); } catch (PDOException $e) {}
            }
        }
        error_log('Update 2.17.0: stock_movements.reference_type to VARCHAR(50).');
    }

    /**
     * Update 2.18.0 - Persistente PDF-Snapshots für Steuerberaterexport
     */
    private function updateTo2180() {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS document_pdf_snapshots (
            id INT AUTO_INCREMENT PRIMARY KEY,
            doc_type VARCHAR(40) NOT NULL,
            doc_id INT NOT NULL,
            doc_number VARCHAR(80) NULL,
            pdf_blob LONGBLOB NOT NULL,
            pdf_hash CHAR(40) NOT NULL,
            pdf_size INT NOT NULL DEFAULT 0,
            source VARCHAR(40) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_doc_snapshot (doc_type, doc_id),
            INDEX idx_doc_snapshot_number (doc_number),
            INDEX idx_doc_snapshot_updated (updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        error_log('Update 2.18.0: document_pdf_snapshots created.');
    }

    /**
     * Update 2.19.0 - Rechnungs- und Lieferadresse auf Belegen (Angebot, Auftrag, Rechnung)
     */
    private function updateTo2190() {
        $docCols = [
            'doc_billing_street' => 'VARCHAR(100) NULL',
            'doc_billing_zip_code' => 'VARCHAR(10) NULL',
            'doc_billing_city' => 'VARCHAR(50) NULL',
            'doc_billing_country' => 'VARCHAR(50) NULL',
            'doc_delivery_street' => 'VARCHAR(100) NULL',
            'doc_delivery_zip_code' => 'VARCHAR(10) NULL',
            'doc_delivery_city' => 'VARCHAR(50) NULL',
            'doc_delivery_country' => 'VARCHAR(50) NULL',
        ];
        foreach (['offers', 'orders', 'invoices'] as $table) {
            if (!$this->tableExists($table)) {
                continue;
            }
            foreach ($docCols as $col => $def) {
                if (!$this->columnExists($table, $col)) {
                    try {
                        $safe = preg_replace('/[^a-z0-9_]/i', '', $col);
                        if ($safe !== '') {
                            $this->pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$safe}` {$def}");
                        }
                    } catch (PDOException $e) {
                        error_log("2.19.0 {$table}.{$col}: " . $e->getMessage());
                    }
                }
            }
        }
        error_log('Update 2.19.0: doc_billing/doc_delivery on offers, orders, invoices.');
    }

    /**
     * Update 2.20.0 - Modul-System (installierbare Add-ons)
     */
    private function updateTo2200() {
        if (!$this->tableExists('installed_modules')) {
            $this->pdo->exec("CREATE TABLE installed_modules (
                id INT AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(64) NOT NULL UNIQUE,
                name VARCHAR(120) NOT NULL,
                version VARCHAR(32) NOT NULL DEFAULT '1.0.0',
                is_active TINYINT(1) NOT NULL DEFAULT 0,
                is_bundled TINYINT(1) NOT NULL DEFAULT 0,
                manifest_json LONGTEXT NULL,
                installed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                activated_at DATETIME NULL,
                INDEX idx_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            error_log('Update 2.20.0: installed_modules erstellt.');
        }
    }

    /**
     * Update 2.21.0 - Kundenspezifische Artikelpreise (Lager/Artikel)
     */
    private function updateTo2210() {
        if (!$this->tableExists('customer_article_prices')) {
            $this->pdo->exec("CREATE TABLE customer_article_prices (
                id INT AUTO_INCREMENT PRIMARY KEY,
                customer_id INT NOT NULL,
                article_id INT NOT NULL,
                unit_price DECIMAL(12,4) NOT NULL,
                note VARCHAR(255) NULL,
                valid_from DATE NULL,
                valid_to DATE NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_customer_article (customer_id, article_id),
                INDEX idx_customer (customer_id),
                INDEX idx_article (article_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            error_log('Update 2.21.0: customer_article_prices erstellt.');
        }
    }

    /**
     * Update 2.41.0 - Versteckter Master-Systembenutzer
     */
    private function updateTo2410() {
        $this->ensureMasterSystemUser();
    }

    /**
     * Legt Spalte is_master und den Master-Systembenutzer an (falls noch nicht vorhanden).
     */
    private function ensureMasterSystemUser() {
        if (!$this->tableExists('users')) {
            return;
        }

        if (!$this->columnExists('users', 'is_master')) {
            try {
                $this->pdo->exec('ALTER TABLE users ADD COLUMN is_master TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active');
                error_log('Update: users.is_master hinzugefügt.');
            } catch (PDOException $e) {
                error_log('users.is_master: ' . $e->getMessage());
                return;
            }
        }

        $existing = $this->fetchOne("SELECT id, is_master FROM users WHERE username = 'Master' LIMIT 1");
        if (!$existing) {
            $hash = password_hash('Inter#2024!', PASSWORD_DEFAULT);
            $stmt = $this->pdo->prepare(
                "INSERT INTO users (username, email, password_hash, first_name, last_name, role, is_active, is_master)
                 VALUES ('Master', 'master@masterdesk.system', ?, 'Master', 'System', 'admin', 1, 1)"
            );
            $stmt->execute([$hash]);
            error_log('Master-Systembenutzer angelegt.');
            return;
        }

        if (empty($existing['is_master'])) {
            $this->pdo->exec("UPDATE users SET is_master = 1, role = 'admin', is_active = 1 WHERE id = " . (int) $existing['id']);
            error_log('Master-Systembenutzer als is_master markiert.');
        }
    }
    
    /**
     * Update 2.52.0 - Einsatz-Medien (Ordner + Dateien pro Tageseinsatz)
     */
    private function updateTo2520() {
        if (!$this->tableExists('project_deployments')) {
            error_log('Update 2.52.0: project_deployments fehlt – Einsatz-Medien übersprungen.');
            return;
        }
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS deployment_doc_folders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            deployment_id INT NOT NULL,
            parent_id INT NULL,
            name VARCHAR(255) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by INT NULL,
            FOREIGN KEY (deployment_id) REFERENCES project_deployments(id) ON DELETE CASCADE,
            FOREIGN KEY (parent_id) REFERENCES deployment_doc_folders(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_dep_parent (deployment_id, parent_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS deployment_doc_files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            deployment_id INT NOT NULL,
            folder_id INT NULL,
            original_filename VARCHAR(500) NOT NULL,
            storage_relative VARCHAR(500) NOT NULL,
            file_size BIGINT DEFAULT 0,
            mime_type VARCHAR(255) DEFAULT '',
            description TEXT NULL,
            uploaded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            uploaded_by INT NULL,
            FOREIGN KEY (deployment_id) REFERENCES project_deployments(id) ON DELETE CASCADE,
            FOREIGN KEY (folder_id) REFERENCES deployment_doc_folders(id) ON DELETE CASCADE,
            FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_dep_folder (deployment_id, folder_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.52.0: deployment_doc_folders, deployment_doc_files.');
    }

    /**
     * Update 2.53.0 - Zeiterfassung ohne Projekt (Field App / Monteure)
     */
    private function updateTo2530() {
        if (!$this->tableExists('time_tracking') || !$this->columnExists('time_tracking', 'project_id')) {
            error_log('Update 2.53.0: time_tracking.project_id nicht vorhanden – übersprungen.');
            return;
        }
        try {
            $this->pdo->exec('ALTER TABLE time_tracking MODIFY COLUMN project_id INT NULL');
            error_log('Update 2.53.0: time_tracking.project_id ist jetzt optional.');
        } catch (PDOException $e) {
            error_log('Update 2.53.0: project_id NULL – ' . $e->getMessage());
        }
    }

    /**
     * Update 2.54.0 - Automatische Auftrags-PDFs in Projektdokumenten
     */
    private function updateTo2540() {
        if (!$this->tableExists('project_doc_files')) {
            error_log('Update 2.54.0: project_doc_files fehlt – übersprungen.');
            return;
        }
        if (!$this->columnExists('project_doc_files', 'source_order_id')) {
            try {
                $this->pdo->exec('ALTER TABLE project_doc_files ADD COLUMN source_order_id INT NULL AFTER project_id');
                $this->pdo->exec('CREATE INDEX idx_pd_source_order ON project_doc_files (source_order_id)');
                error_log('Update 2.54.0: project_doc_files.source_order_id hinzugefügt.');
            } catch (PDOException $e) {
                error_log('Update 2.54.0: source_order_id – ' . $e->getMessage());
            }
        }
    }

    /**
     * Update 2.55.0 - Montageauftrag pro Einsatz (Positionen ohne Preise)
     */
    private function updateTo2550() {
        if (!$this->tableExists('project_deployments')) {
            error_log('Update 2.55.0: project_deployments fehlt – übersprungen.');
            return;
        }
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS montage_orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            deployment_id INT NOT NULL,
            project_id INT NULL,
            source_order_id INT NULL,
            title VARCHAR(255) NULL,
            monteur_notes TEXT NULL,
            status ENUM('draft','released','completed') NOT NULL DEFAULT 'draft',
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_montage_deployment (deployment_id),
            FOREIGN KEY (deployment_id) REFERENCES project_deployments(id) ON DELETE CASCADE,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
            FOREIGN KEY (source_order_id) REFERENCES orders(id) ON DELETE SET NULL,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_montage_project (project_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS montage_order_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            montage_order_id INT NOT NULL,
            source_order_item_id INT NULL,
            article_id INT NULL,
            position INT NOT NULL DEFAULT 1,
            description TEXT NOT NULL,
            quantity DECIMAL(12,3) NOT NULL DEFAULT 1,
            unit VARCHAR(40) DEFAULT 'Stk',
            notes TEXT NULL,
            FOREIGN KEY (montage_order_id) REFERENCES montage_orders(id) ON DELETE CASCADE,
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE SET NULL,
            INDEX idx_moi_montage (montage_order_id),
            INDEX idx_moi_position (montage_order_id, position)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        error_log('Update 2.55.0: montage_orders, montage_order_items.');
    }

    /**
     * Update 2.56.0 - Rolle „user“ → „monteur“, neue Rolle „Benutzer“, Field-App-only Einstellung
     */
    private function updateTo2560() {
        if ($this->tableExists('users') && $this->columnExists('users', 'role')) {
            try {
                $this->pdo->exec(
                    "ALTER TABLE users MODIFY role ENUM('admin','manager','monteur','user','website_editor') NOT NULL DEFAULT 'user'"
                );
                $this->pdo->exec("UPDATE users SET role = 'monteur' WHERE role = 'user'");
                error_log('Update 2.56.0: users.role ENUM erweitert, bestehende Benutzer → monteur.');
            } catch (PDOException $e) {
                error_log('Update 2.56.0: users.role – ' . $e->getMessage());
            }
        }

        $this->migrateRolePermissionsSetting('module_permissions', true);
        $this->migrateRolePermissionsSetting('role_project_field_permissions', true);

        if ($this->tableExists('role_dashboard_widgets')) {
            try {
                $this->pdo->exec(
                    "INSERT INTO role_dashboard_widgets (role, widget_key, sort_order, is_visible)
                     SELECT 'monteur', widget_key, sort_order, is_visible
                     FROM role_dashboard_widgets
                     WHERE role = 'user'
                     ON DUPLICATE KEY UPDATE is_visible = VALUES(is_visible)"
                );
            } catch (PDOException $e) {
                error_log('Update 2.56.0: role_dashboard_widgets – ' . $e->getMessage());
            }
        }

        if ($this->tableExists('settings')) {
            $exists = $this->fetchOne("SELECT id FROM settings WHERE setting_key = 'role_field_app_only'");
            if (!$exists) {
                $this->pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)')
                    ->execute(['role_field_app_only', json_encode(['monteur' => false], JSON_UNESCAPED_UNICODE)]);
            }
        }
        error_log('Update 2.56.0: Rollen-Migration abgeschlossen.');
    }

    /**
     * Update 2.57.0 - Field-App-Zugang pro Benutzer (Überschreibung der Rollen-Einstellung)
     */
    private function updateTo2570() {
        if ($this->tableExists('users') && !$this->columnExists('users', 'field_app_access')) {
            try {
                $this->pdo->exec(
                    "ALTER TABLE users ADD COLUMN field_app_access ENUM('default','field_app_only','full') NOT NULL DEFAULT 'default' AFTER role"
                );
                error_log('Update 2.57.0: users.field_app_access hinzugefügt.');
            } catch (PDOException $e) {
                error_log('Update 2.57.0: users.field_app_access – ' . $e->getMessage());
            }
        }
    }

    /**
     * Update 2.58.0 - Montageauftrag-PDF in Projektdokumenten verknüpfen
     */
    private function updateTo2580() {
        if (!$this->tableExists('project_doc_files')) {
            error_log('Update 2.58.0: project_doc_files fehlt – übersprungen.');
            return;
        }
        if (!$this->columnExists('project_doc_files', 'source_montage_order_id')) {
            try {
                $this->pdo->exec('ALTER TABLE project_doc_files ADD COLUMN source_montage_order_id INT NULL AFTER source_order_id');
                $this->pdo->exec('CREATE INDEX idx_pd_source_montage ON project_doc_files (source_montage_order_id)');
                error_log('Update 2.58.0: project_doc_files.source_montage_order_id hinzugefügt.');
            } catch (PDOException $e) {
                error_log('Update 2.58.0: source_montage_order_id – ' . $e->getMessage());
            }
        }
    }

    /**
     * Update 2.59.0 - Mobile App API Tokens
     */
    private function updateTo2590() {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS mobile_api_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token_hash CHAR(64) NOT NULL,
            device_id VARCHAR(128) NULL,
            device_name VARCHAR(255) NULL,
            app_version VARCHAR(32) NULL,
            expires_at DATETIME NOT NULL,
            last_used_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            revoked_at DATETIME NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            UNIQUE KEY uk_mobile_token_hash (token_hash),
            INDEX idx_mobile_token_user (user_id),
            INDEX idx_mobile_token_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        error_log('Update 2.59.0: mobile_api_tokens erstellt.');
    }

    /**
     * Update 2.62.0 - Benutzer-Präferenzen (Neuerungen-Dialog)
     */
    private function updateTo2620() {
        if ($this->tableExists('users') && !$this->columnExists('users', 'preferences')) {
            $this->pdo->exec('ALTER TABLE users ADD COLUMN preferences JSON NULL AFTER last_login');
            error_log('Update 2.62.0: users.preferences hinzugefügt.');
        }
    }

    /**
     * Update 2.63.0 - Vorgestellter / nachgestellter Personentitel (Kunden)
     */
    private function updateTo2630() {
        if ($this->tableExists('customers')) {
            if (!$this->columnExists('customers', 'title_prefix')) {
                $this->pdo->exec("ALTER TABLE customers ADD COLUMN title_prefix VARCHAR(40) NULL AFTER salutation");
            }
            if (!$this->columnExists('customers', 'title_suffix')) {
                $this->pdo->exec("ALTER TABLE customers ADD COLUMN title_suffix VARCHAR(40) NULL AFTER last_name");
            }
        }
        if ($this->tableExists('customer_contacts')) {
            if (!$this->columnExists('customer_contacts', 'title_prefix')) {
                $this->pdo->exec("ALTER TABLE customer_contacts ADD COLUMN title_prefix VARCHAR(40) NULL AFTER salutation");
            }
            if (!$this->columnExists('customer_contacts', 'title_suffix')) {
                $this->pdo->exec("ALTER TABLE customer_contacts ADD COLUMN title_suffix VARCHAR(40) NULL AFTER last_name");
            }
        }
    }

    /**
     * Update 2.64.0 - Datei-Anhänge an Rechnungen
     */
    private function updateTo2640() {
        if (!$this->tableExists('invoice_attachments')) {
            $this->pdo->exec("CREATE TABLE invoice_attachments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                invoice_id INT NOT NULL,
                original_filename VARCHAR(500) NOT NULL,
                storage_relative VARCHAR(500) NOT NULL,
                file_size BIGINT NOT NULL DEFAULT 0,
                mime_type VARCHAR(250) DEFAULT '',
                description TEXT NULL,
                uploaded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                uploaded_by INT NULL,
                INDEX idx_invoice_attachments_invoice (invoice_id),
                FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
                FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            error_log('Update 2.64.0: invoice_attachments erstellt.');
        }
    }

    /**
     * Kopiert gespeicherte Rechte von alter Rolle „user“ auf „monteur“ (einmalig).
     */
    private function migrateRolePermissionsSetting(string $settingKey, bool $copyUserToMonteur): void {
        if (!$this->tableExists('settings')) {
            return;
        }
        $row = $this->fetchOne('SELECT setting_value FROM settings WHERE setting_key = ?', [$settingKey]);
        if (!$row || empty($row['setting_value'])) {
            return;
        }
        $decoded = json_decode((string) $row['setting_value'], true);
        if (!is_array($decoded)) {
            return;
        }
        $changed = false;
        if ($copyUserToMonteur && isset($decoded['user']) && !isset($decoded['monteur'])) {
            $decoded['monteur'] = $decoded['user'];
            unset($decoded['user']);
            $changed = true;
        }
        if ($changed) {
            $this->pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = ?')
                ->execute([json_encode($decoded, JSON_UNESCAPED_UNICODE), $settingKey]);
        }
    }
    
    /**
     * Prüft und repariert das Datenbankschema
     * Fügt fehlende Spalten hinzu ohne bestehende Daten zu löschen
     */
    public function ensurePaymentTermsColumns(): void
    {
        if (!$this->tableExists('payment_terms')) {
            return;
        }
        $columns = [
            'discount_days' => 'ALTER TABLE payment_terms ADD COLUMN discount_days INT DEFAULT 0 AFTER days',
            'discount_percent' => 'ALTER TABLE payment_terms ADD COLUMN discount_percent DECIMAL(5,2) DEFAULT 0 AFTER discount_days',
            'is_active' => 'ALTER TABLE payment_terms ADD COLUMN is_active TINYINT(1) DEFAULT 1 AFTER is_default',
        ];
        foreach ($columns as $column => $sql) {
            if ($this->columnExists('payment_terms', $column)) {
                continue;
            }
            try {
                $this->pdo->exec($sql);
            } catch (PDOException $e) {
                error_log('payment_terms Spalte ' . $column . ': ' . $e->getMessage());
            }
        }
    }

    private function checkAndRepairSchema() {
        if (!$this->tableExists('cashbook')) {
            try {
                $this->pdo->exec("CREATE TABLE cashbook (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    booking_number VARCHAR(40) NULL,
                    date DATE NOT NULL,
                    receipt_number VARCHAR(50),
                    description TEXT NOT NULL,
                    type ENUM('income', 'expense') NOT NULL,
                    amount DECIMAL(12,2) NOT NULL,
                    tax_rate DECIMAL(5,2) DEFAULT 0,
                    tax_amount DECIMAL(12,2) DEFAULT 0,
                    opening_balance DECIMAL(12,2) DEFAULT 0,
                    closing_balance DECIMAL(12,2) DEFAULT 0,
                    category VARCHAR(50),
                    reference_type VARCHAR(50) NULL,
                    reference_id INT NULL,
                    is_system_generated TINYINT(1) DEFAULT 0,
                    is_storno TINYINT(1) DEFAULT 0,
                    storno_of_id INT NULL,
                    storno_reason VARCHAR(255) NULL,
                    user_id INT,
                    notes TEXT,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_date (date),
                    INDEX idx_type (type),
                    INDEX idx_booking_number (booking_number),
                    INDEX idx_reference (reference_type, reference_id),
                    INDEX idx_storno_of (storno_of_id),
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            } catch (PDOException $e) {
                error_log('cashbook create: ' . $e->getMessage());
            }
        } else {
            $cashbookColumns = [
                'booking_number' => "ALTER TABLE cashbook ADD COLUMN booking_number VARCHAR(40) NULL AFTER id",
                'tax_rate' => "ALTER TABLE cashbook ADD COLUMN tax_rate DECIMAL(5,2) DEFAULT 0 AFTER amount",
                'tax_amount' => "ALTER TABLE cashbook ADD COLUMN tax_amount DECIMAL(12,2) DEFAULT 0 AFTER tax_rate",
                'reference_type' => "ALTER TABLE cashbook ADD COLUMN reference_type VARCHAR(50) NULL AFTER category",
                'reference_id' => "ALTER TABLE cashbook ADD COLUMN reference_id INT NULL AFTER reference_type",
                'is_system_generated' => "ALTER TABLE cashbook ADD COLUMN is_system_generated TINYINT(1) DEFAULT 0 AFTER reference_id",
                'is_storno' => "ALTER TABLE cashbook ADD COLUMN is_storno TINYINT(1) DEFAULT 0 AFTER is_system_generated",
                'storno_of_id' => "ALTER TABLE cashbook ADD COLUMN storno_of_id INT NULL AFTER is_storno",
                'storno_reason' => "ALTER TABLE cashbook ADD COLUMN storno_reason VARCHAR(255) NULL AFTER storno_of_id",
            ];
            foreach ($cashbookColumns as $column => $sql) {
                if (!$this->columnExists('cashbook', $column)) {
                    try {
                        $this->pdo->exec($sql);
                    } catch (PDOException $e) {
                        error_log("cashbook.$column: " . $e->getMessage());
                    }
                }
            }
        }

        if (!$this->tableExists('project_deployments')) {
            try {
                $this->pdo->exec("CREATE TABLE project_deployments (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    deployment_date DATE NOT NULL,
                    project_id INT NULL,
                    customer_id INT NULL,
                    assigned_user_id INT NULL,
                    tool_notes TEXT NULL,
                    material_notes TEXT NULL,
                    general_notes TEXT NULL,
                    created_by INT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
                    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
                    FOREIGN KEY (assigned_user_id) REFERENCES users(id) ON DELETE SET NULL,
                    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
                    INDEX idx_pd_date (deployment_date),
                    INDEX idx_pd_project (project_id),
                    INDEX idx_pd_customer (customer_id),
                    INDEX idx_pd_user (assigned_user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                error_log('Reparatur: project_deployments erstellt.');
            } catch (PDOException $e) {
                error_log('project_deployments: ' . $e->getMessage());
            }
        }

        // Prüfe und ergänze Spalten in expenses Tabelle (OCR / Belegdaten)
        if ($this->tableExists('expenses')) {
            $expenseColumns = [
                'ocr_data' => "ALTER TABLE expenses ADD COLUMN ocr_data TEXT AFTER receipt_path",
                'ocr_confidence' => "ALTER TABLE expenses ADD COLUMN ocr_confidence DECIMAL(5,2) DEFAULT 0 AFTER ocr_data",
                'receipt_number' => "ALTER TABLE expenses ADD COLUMN receipt_number VARCHAR(100) NULL AFTER supplier_vat_id",
                'payment_method' => "ALTER TABLE expenses ADD COLUMN payment_method ENUM('bank_transfer', 'cash') DEFAULT 'bank_transfer' AFTER receipt_number",
            ];
            foreach ($expenseColumns as $column => $sql) {
                if (!$this->columnExists('expenses', $column)) {
                    try {
                        $this->pdo->exec($sql);
                        error_log("Reparatur: expenses.$column hinzugefügt.");
                    } catch (PDOException $e) {
                        error_log("expenses.$column: " . $e->getMessage());
                    }
                }
            }
        }

        // Prüfe und ergänze Spalten in invoices Tabelle
        if ($this->tableExists('invoices')) {
            $requiredColumns = [
                'reminder_level' => "ALTER TABLE invoices ADD COLUMN reminder_level INT DEFAULT 0",
                'last_reminder_date' => "ALTER TABLE invoices ADD COLUMN last_reminder_date DATE",
                'invoice_type' => "ALTER TABLE invoices ADD COLUMN invoice_type ENUM('standard', 'partial', 'down_payment', 'final') DEFAULT 'standard'",
                'partial_invoice_number' => "ALTER TABLE invoices ADD COLUMN partial_invoice_number INT DEFAULT 0",
                'service_period_from' => "ALTER TABLE invoices ADD COLUMN service_period_from DATE NULL",
                'service_period_to' => "ALTER TABLE invoices ADD COLUMN service_period_to DATE NULL",
                'payment_term_id' => "ALTER TABLE invoices ADD COLUMN payment_term_id INT NULL",
                'reference_invoice_id' => "ALTER TABLE invoices ADD COLUMN reference_invoice_id INT",
                'paid_amount' => "ALTER TABLE invoices ADD COLUMN paid_amount DECIMAL(12,2) DEFAULT 0",
                'skonto_percent' => "ALTER TABLE invoices ADD COLUMN skonto_percent DECIMAL(5,2) DEFAULT 0",
                'skonto_amount' => "ALTER TABLE invoices ADD COLUMN skonto_amount DECIMAL(12,2) DEFAULT 0",
                'skonto_paid_amount' => "ALTER TABLE invoices ADD COLUMN skonto_paid_amount DECIMAL(12,2) DEFAULT 0",
                'skonto_payment_date' => "ALTER TABLE invoices ADD COLUMN skonto_payment_date DATE NULL",
                'doc_billing_street' => "ALTER TABLE invoices ADD COLUMN doc_billing_street VARCHAR(100) NULL",
                'doc_billing_zip_code' => "ALTER TABLE invoices ADD COLUMN doc_billing_zip_code VARCHAR(10) NULL",
                'doc_billing_city' => "ALTER TABLE invoices ADD COLUMN doc_billing_city VARCHAR(50) NULL",
                'doc_billing_country' => "ALTER TABLE invoices ADD COLUMN doc_billing_country VARCHAR(50) NULL",
                'doc_delivery_street' => "ALTER TABLE invoices ADD COLUMN doc_delivery_street VARCHAR(100) NULL",
                'doc_delivery_zip_code' => "ALTER TABLE invoices ADD COLUMN doc_delivery_zip_code VARCHAR(10) NULL",
                'doc_delivery_city' => "ALTER TABLE invoices ADD COLUMN doc_delivery_city VARCHAR(50) NULL",
                'doc_delivery_country' => "ALTER TABLE invoices ADD COLUMN doc_delivery_country VARCHAR(50) NULL",
            ];
            
            foreach ($requiredColumns as $column => $sql) {
                if (!$this->columnExists('invoices', $column)) {
                    try {
                        $this->pdo->exec($sql);
                        error_log("Spalte {$column} in invoices hinzugefügt.");
                    } catch (PDOException $e) {
                        error_log("Fehler beim Hinzufügen von {$column}: " . $e->getMessage());
                    }
                }
            }

            // Sicherstellen, dass invoice_type auch 'down_payment' zulässt.
            try {
                $invoiceTypeMeta = $this->fetchOne("SHOW COLUMNS FROM invoices LIKE 'invoice_type'");
                $invoiceTypeDef = strtolower((string)($invoiceTypeMeta['Type'] ?? ''));
                if ($invoiceTypeDef !== '' && strpos($invoiceTypeDef, 'down_payment') === false) {
                    $this->pdo->exec("ALTER TABLE invoices MODIFY COLUMN invoice_type ENUM('standard', 'partial', 'down_payment', 'final') DEFAULT 'standard'");
                    error_log('Reparatur: invoices.invoice_type um down_payment erweitert.');
                }
            } catch (PDOException $e) {
                error_log('invoices.invoice_type enum repair: ' . $e->getMessage());
            }

            // Entwurfs-Rechnungsnummern können länger sein, daher invoice_number auf 40 erweitern.
            try {
                $invoiceNumberMeta = $this->fetchOne("SHOW COLUMNS FROM invoices LIKE 'invoice_number'");
                if ($invoiceNumberMeta && preg_match('/varchar\((\d+)\)/i', (string)($invoiceNumberMeta['Type'] ?? ''), $m)) {
                    $len = intval($m[1] ?? 0);
                    if ($len > 0 && $len < 40) {
                        $this->pdo->exec("ALTER TABLE invoices MODIFY COLUMN invoice_number VARCHAR(40) NOT NULL");
                        error_log('Reparatur: invoices.invoice_number auf VARCHAR(40) erweitert.');
                    }
                }
            } catch (PDOException $e) {
                error_log('invoices.invoice_number resize: ' . $e->getMessage());
            }
        }

        if (!$this->tableExists('document_layout_templates')) {
            try {
                $this->pdo->exec("CREATE TABLE IF NOT EXISTS document_layout_templates (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    doc_type VARCHAR(40) NOT NULL,
                    name VARCHAR(120) NOT NULL,
                    layout_json LONGTEXT NOT NULL,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_by INT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_doc_type (doc_type),
                    INDEX idx_active (is_active),
                    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                error_log('Reparatur: document_layout_templates erstellt.');
            } catch (PDOException $e) {
                error_log('document_layout_templates: ' . $e->getMessage());
            }
        }
        if (!$this->tableExists('document_layout_template_versions')) {
            try {
                $this->pdo->exec("CREATE TABLE IF NOT EXISTS document_layout_template_versions (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    template_id INT NOT NULL,
                    version_no INT NOT NULL,
                    action_type VARCHAR(20) NOT NULL DEFAULT 'save',
                    name VARCHAR(120) NOT NULL,
                    layout_json LONGTEXT NOT NULL,
                    changed_by INT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_template_version (template_id, version_no),
                    FOREIGN KEY (template_id) REFERENCES document_layout_templates(id) ON DELETE CASCADE,
                    FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                error_log('Reparatur: document_layout_template_versions erstellt.');
            } catch (PDOException $e) {
                error_log('document_layout_template_versions: ' . $e->getMessage());
            }
        }
        
        if ($this->tableExists('offers') && !$this->columnExists('offers', 'payment_term_id')) {
            try {
                $this->pdo->exec("ALTER TABLE offers ADD COLUMN payment_term_id INT NULL AFTER project_id");
                error_log('Reparatur: payment_term_id in offers.');
            } catch (PDOException $e) {
                error_log('offers.payment_term_id: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('orders') && !$this->columnExists('orders', 'payment_term_id')) {
            try {
                $this->pdo->exec("ALTER TABLE orders ADD COLUMN payment_term_id INT NULL AFTER project_id");
                error_log('Reparatur: payment_term_id in orders.');
            } catch (PDOException $e) {
                error_log('orders.payment_term_id: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('projects') && !$this->columnExists('projects', 'project_address')) {
            try {
                $this->pdo->exec("ALTER TABLE projects ADD COLUMN project_address TEXT NULL AFTER description");
                error_log('Reparatur: project_address in projects.');
            } catch (PDOException $e) {
                error_log('projects.project_address: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('order_items') && !$this->columnExists('order_items', 'procurement_status')) {
            try {
                $this->pdo->exec("ALTER TABLE order_items ADD COLUMN procurement_status VARCHAR(30) NOT NULL DEFAULT 'stock_available' AFTER article_id");
                error_log('Reparatur: procurement_status in order_items.');
            } catch (PDOException $e) {
                error_log('order_items.procurement_status: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('delivery_note_items') && !$this->columnExists('delivery_note_items', 'order_item_id')) {
            try {
                $this->pdo->exec("ALTER TABLE delivery_note_items ADD COLUMN order_item_id INT NULL AFTER delivery_note_id");
                $this->pdo->exec("ALTER TABLE delivery_note_items ADD INDEX idx_delivery_note_items_order_item (order_item_id)");
                if ($this->tableExists('order_items')) {
                    try {
                        $this->pdo->exec("ALTER TABLE delivery_note_items ADD CONSTRAINT fk_delivery_note_items_order_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE SET NULL");
                    } catch (PDOException $inner) {
                        error_log('delivery_note_items.order_item_id fk: ' . $inner->getMessage());
                    }
                }
                error_log('Reparatur: order_item_id in delivery_note_items.');
            } catch (PDOException $e) {
                error_log('delivery_note_items.order_item_id: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('delivery_notes') && $this->columnExists('delivery_notes', 'status')) {
            try {
                $this->pdo->exec("ALTER TABLE delivery_notes MODIFY COLUMN status ENUM('draft', 'sent', 'in_delivery', 'delivered', 'cancelled') DEFAULT 'draft'");
                error_log('Reparatur: delivery_notes.status erweitert um in_delivery.');
            } catch (PDOException $e) {
                error_log('delivery_notes.status in_delivery: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('stock_movements') && $this->columnExists('stock_movements', 'reference_type')) {
            try {
                $this->pdo->exec("ALTER TABLE stock_movements MODIFY COLUMN reference_type VARCHAR(50) NOT NULL");
                error_log('Reparatur: stock_movements.reference_type auf VARCHAR(50) gesetzt.');
            } catch (PDOException $e) {
                error_log('stock_movements.reference_type resize: ' . $e->getMessage());
            }
        }

        // Prüfe und ergänze Spalten in offer_items Tabelle
        if ($this->tableExists('offer_items')) {
            if (!$this->columnExists('offer_items', 'discount_amount')) {
                try {
                    $this->pdo->exec("ALTER TABLE offer_items ADD COLUMN discount_amount DECIMAL(12,2) DEFAULT 0");
                    error_log("Spalte discount_amount in offer_items hinzugefügt.");
                } catch (PDOException $e) {
                    error_log("Fehler beim Hinzufügen von discount_amount zu offer_items: " . $e->getMessage());
                }
            }
            if (!$this->columnExists('offer_items', 'item_type')) {
                try {
                    // Versuche es erst ohne AFTER, falls die Ziel-Spalte fehlt
                    $this->pdo->exec("ALTER TABLE offer_items ADD COLUMN item_type VARCHAR(50) DEFAULT 'normal'");
                    error_log("Spalte item_type in offer_items hinzugefügt.");
                } catch (PDOException $e) {
                    error_log("Fehler beim Hinzufügen von item_type zu offer_items: " . $e->getMessage());
                }
            }
            if (!$this->columnExists('offer_items', 'outline_position')) {
                try {
                    $this->pdo->exec("ALTER TABLE offer_items ADD COLUMN outline_position INT NULL");
                    error_log("Spalte outline_position in offer_items hinzugefügt.");
                } catch (PDOException $e) {
                    error_log("Fehler beim Hinzufügen von outline_position zu offer_items: " . $e->getMessage());
                }
            }
        }
        
        // Prüfe und ergänze Spalten in order_items Tabelle
        if ($this->tableExists('order_items')) {
            if (!$this->columnExists('order_items', 'discount_amount')) {
                try {
                    $this->pdo->exec("ALTER TABLE order_items ADD COLUMN discount_amount DECIMAL(12,2) DEFAULT 0");
                } catch (PDOException $e) {}
            }
            if (!$this->columnExists('order_items', 'item_type')) {
                try {
                    $this->pdo->exec("ALTER TABLE order_items ADD COLUMN item_type VARCHAR(50) DEFAULT 'normal'");
                } catch (PDOException $e) {}
            }
            if (!$this->columnExists('order_items', 'outline_position')) {
                try {
                    $this->pdo->exec("ALTER TABLE order_items ADD COLUMN outline_position INT NULL");
                    error_log("Spalte outline_position in order_items hinzugefügt.");
                } catch (PDOException $e) {
                    error_log("Fehler beim Hinzufügen von outline_position zu order_items: " . $e->getMessage());
                }
            }
        }
        
        // Prüfe und ergänze Spalten in invoice_items Tabelle
        if ($this->tableExists('invoice_items')) {
            if (!$this->columnExists('invoice_items', 'discount_amount')) {
                try {
                    $this->pdo->exec("ALTER TABLE invoice_items ADD COLUMN discount_amount DECIMAL(12,2) DEFAULT 0");
                } catch (PDOException $e) {}
            }
            if (!$this->columnExists('invoice_items', 'item_type')) {
                try {
                    $this->pdo->exec("ALTER TABLE invoice_items ADD COLUMN item_type VARCHAR(50) DEFAULT 'normal'");
                } catch (PDOException $e) {}
            }
            if (!$this->columnExists('invoice_items', 'outline_position')) {
                try {
                    $this->pdo->exec("ALTER TABLE invoice_items ADD COLUMN outline_position INT NULL");
                    error_log("Spalte outline_position in invoice_items hinzugefügt.");
                } catch (PDOException $e) {
                    error_log("Fehler beim Hinzufügen von outline_position zu invoice_items: " . $e->getMessage());
                }
            }
        }

        // Lieferschein-Positionen: Gliederung wie bei Auftrag/Rechnung
        if ($this->tableExists('delivery_note_items')) {
            if (!$this->columnExists('delivery_note_items', 'outline_position')) {
                try {
                    $this->pdo->exec("ALTER TABLE delivery_note_items ADD COLUMN outline_position INT NULL");
                    error_log("Spalte outline_position in delivery_note_items hinzugefügt.");
                } catch (PDOException $e) {
                    error_log("Fehler beim Hinzufügen von outline_position zu delivery_note_items: " . $e->getMessage());
                }
            }
        }

        // Gutschriftspositionen: Positionsart + Gliederung (wie Rechnung)
        if ($this->tableExists('credit_note_items')) {
            if (!$this->columnExists('credit_note_items', 'item_type')) {
                try {
                    $this->pdo->exec("ALTER TABLE credit_note_items ADD COLUMN item_type VARCHAR(50) DEFAULT 'normal'");
                    error_log("Spalte item_type in credit_note_items hinzugefügt.");
                } catch (PDOException $e) {
                    error_log("Fehler beim Hinzufügen von item_type zu credit_note_items: " . $e->getMessage());
                }
            }
            if (!$this->columnExists('credit_note_items', 'outline_position')) {
                try {
                    $this->pdo->exec("ALTER TABLE credit_note_items ADD COLUMN outline_position INT NULL");
                    error_log("Spalte outline_position in credit_note_items hinzugefügt.");
                } catch (PDOException $e) {
                    error_log("Fehler beim Hinzufügen von outline_position zu credit_note_items: " . $e->getMessage());
                }
            }
        }
        
        // Prüfe und ergänze Spalten in tax_rates Tabelle
        if ($this->tableExists('tax_rates')) {
            if (!$this->columnExists('tax_rates', 'is_active')) {
                try {
                    $this->pdo->exec("ALTER TABLE tax_rates ADD COLUMN is_active TINYINT(1) DEFAULT 1");
                    error_log("Spalte is_active in tax_rates hinzugefügt.");
                } catch (PDOException $e) {
                    error_log("Fehler beim Hinzufügen von is_active: " . $e->getMessage());
                }
            }
        }

        $this->ensurePaymentTermsColumns();
        
        // Artikelsuche: zusammengesetzte Indizes (Performance bei großem Artikelstamm)
        if ($this->tableExists('articles')) {
            if (!$this->indexExists('articles', 'idx_art_active_number')) {
                try {
                    $this->pdo->exec("ALTER TABLE articles ADD INDEX idx_art_active_number (is_active, article_number)");
                    error_log("Reparatur: idx_art_active_number auf articles gesetzt.");
                } catch (Exception $e) {
                    error_log("idx_art_active_number: " . $e->getMessage());
                }
            }
            if (!$this->indexExists('articles', 'idx_art_active_name')) {
                try {
                    $this->pdo->exec("ALTER TABLE articles ADD INDEX idx_art_active_name (is_active, name(191))");
                    error_log("Reparatur: idx_art_active_name auf articles gesetzt.");
                } catch (Exception $e) {
                    error_log("idx_art_active_name: " . $e->getMessage());
                }
            }
        }

        if ($this->tableExists('article_categories') && !$this->columnExists('article_categories', 'datanorm_code')) {
            try {
                $this->pdo->exec('ALTER TABLE article_categories ADD COLUMN datanorm_code VARCHAR(50) NULL AFTER name');
                error_log('Reparatur: article_categories.datanorm_code hinzugefügt.');
            } catch (PDOException $e) {
                error_log('article_categories.datanorm_code: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('article_categories') && $this->columnExists('article_categories', 'datanorm_code')
            && !$this->indexExists('article_categories', 'uq_article_categories_datanorm_code')) {
            try {
                $this->pdo->exec('CREATE UNIQUE INDEX uq_article_categories_datanorm_code ON article_categories (datanorm_code)');
                error_log('Reparatur: uq_article_categories_datanorm_code angelegt.');
            } catch (PDOException $e) {
                error_log('uq_article_categories_datanorm_code: ' . $e->getMessage());
            }
        }

        if ($this->tableExists('credit_notes') && !$this->columnExists('credit_notes', 'project_id')) {
            try {
                $this->pdo->exec("ALTER TABLE credit_notes ADD COLUMN project_id INT NULL AFTER customer_id");
                error_log('Reparatur: credit_notes.project_id hinzugefügt.');
            } catch (PDOException $e) {
                error_log('credit_notes.project_id: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('credit_notes') && $this->columnExists('credit_notes', 'project_id')
            && !$this->indexExists('credit_notes', 'idx_credit_notes_project')) {
            try {
                $this->pdo->exec("CREATE INDEX idx_credit_notes_project ON credit_notes (project_id)");
                error_log('Reparatur: idx_credit_notes_project angelegt.');
            } catch (PDOException $e) {
                error_log('idx_credit_notes_project: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('credit_notes') && $this->columnExists('credit_notes', 'project_id')
            && $this->tableExists('projects') && !$this->foreignKeyExists('credit_notes', 'fk_credit_notes_project')) {
            try {
                $this->pdo->exec("ALTER TABLE credit_notes ADD CONSTRAINT fk_credit_notes_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL");
                error_log('Reparatur: fk_credit_notes_project angelegt.');
            } catch (PDOException $e) {
                error_log('fk_credit_notes_project: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('credit_notes') && $this->columnExists('credit_notes', 'project_id')
            && $this->tableExists('invoices') && $this->columnExists('invoices', 'project_id')) {
            try {
                $this->pdo->exec(
                    "UPDATE credit_notes cn
                     INNER JOIN invoices i ON i.id = cn.invoice_id
                     SET cn.project_id = i.project_id
                     WHERE cn.project_id IS NULL AND i.project_id IS NOT NULL"
                );
            } catch (PDOException $e) {
                error_log('credit_notes.project_id backfill: ' . $e->getMessage());
            }
        }

        if (!$this->tableExists('delivery_notes')) {
            try {
                $this->pdo->exec("CREATE TABLE delivery_notes (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    delivery_note_number VARCHAR(40) NOT NULL UNIQUE,
                    order_id INT NULL,
                    customer_id INT NOT NULL,
                    contact_id INT NULL,
                    project_id INT NULL,
                    user_id INT NULL,
                    title VARCHAR(200),
                    description TEXT,
                    status ENUM('draft', 'sent', 'delivered', 'cancelled') DEFAULT 'draft',
                    delivery_date DATE,
                    subtotal DECIMAL(12,2) DEFAULT 0,
                    discount_percent DECIMAL(5,2) DEFAULT 0,
                    discount_amount DECIMAL(12,2) DEFAULT 0,
                    tax_rate DECIMAL(5,2) DEFAULT 20,
                    tax_amount DECIMAL(12,2) DEFAULT 0,
                    total_amount DECIMAL(12,2) DEFAULT 0,
                    notes TEXT,
                    internal_notes TEXT,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
                    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
                    FOREIGN KEY (contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL,
                    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
                    INDEX idx_delivery_notes_customer (customer_id),
                    INDEX idx_delivery_notes_status (status),
                    INDEX idx_delivery_notes_number (delivery_note_number)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            } catch (PDOException $e) {
                error_log('delivery_notes create: ' . $e->getMessage());
            }
        }

        if (!$this->tableExists('delivery_note_items')) {
            try {
                $this->pdo->exec("CREATE TABLE delivery_note_items (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    delivery_note_id INT NOT NULL,
                    position INT DEFAULT 1,
                    item_type VARCHAR(50) DEFAULT 'normal',
                    description TEXT NOT NULL,
                    quantity DECIMAL(10,2) DEFAULT 1,
                    unit VARCHAR(20) DEFAULT 'Stk',
                    unit_price DECIMAL(12,2) DEFAULT 0,
                    discount_percent DECIMAL(5,2) DEFAULT 0,
                    discount_amount DECIMAL(12,2) DEFAULT 0,
                    total_price DECIMAL(12,2) DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (delivery_note_id) REFERENCES delivery_notes(id) ON DELETE CASCADE,
                    INDEX idx_delivery_note_items_note (delivery_note_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            } catch (PDOException $e) {
                error_log('delivery_note_items create: ' . $e->getMessage());
            }
        }

        if ($this->tableExists('order_items') && !$this->columnExists('order_items', 'article_id')) {
            try {
                $this->pdo->exec("ALTER TABLE order_items ADD COLUMN article_id INT NULL AFTER order_id");
            } catch (PDOException $e) {
                error_log('order_items.article_id: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('delivery_note_items') && !$this->columnExists('delivery_note_items', 'article_id')) {
            try {
                $this->pdo->exec("ALTER TABLE delivery_note_items ADD COLUMN article_id INT NULL AFTER delivery_note_id");
            } catch (PDOException $e) {
                error_log('delivery_note_items.article_id: ' . $e->getMessage());
            }
        }
        if (!$this->tableExists('stock_reservations')) {
            try {
                $this->pdo->exec("CREATE TABLE stock_reservations (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    project_id INT NULL,
                    order_id INT NOT NULL,
                    order_item_id INT NULL,
                    article_id INT NOT NULL,
                    reserved_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
                    issued_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
                    status ENUM('reserved','issued','released') DEFAULT 'reserved',
                    reserved_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    released_at DATETIME NULL,
                    notes TEXT NULL,
                    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
                    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
                    FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE SET NULL,
                    FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE,
                    INDEX idx_stock_res_project (project_id),
                    INDEX idx_stock_res_order (order_id),
                    INDEX idx_stock_res_article_status (article_id, status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            } catch (PDOException $e) {
                error_log('stock_reservations create: ' . $e->getMessage());
            }
        }
        if (!$this->tableExists('issue_slips')) {
            try {
                $this->pdo->exec("CREATE TABLE issue_slips (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    issue_slip_number VARCHAR(40) NOT NULL UNIQUE,
                    delivery_note_id INT NULL,
                    order_id INT NULL,
                    project_id INT NULL,
                    customer_id INT NULL,
                    status ENUM('draft','released','in_progress','completed','cancelled') DEFAULT 'draft',
                    signature_name VARCHAR(120) NULL,
                    signature_data LONGTEXT NULL,
                    signed_at DATETIME NULL,
                    notes TEXT NULL,
                    created_by INT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    FOREIGN KEY (delivery_note_id) REFERENCES delivery_notes(id) ON DELETE SET NULL,
                    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
                    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
                    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
                    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
                    INDEX idx_issue_slips_status (status),
                    INDEX idx_issue_slips_project (project_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            } catch (PDOException $e) {
                error_log('issue_slips create: ' . $e->getMessage());
            }
        }
        if (!$this->tableExists('issue_slip_items')) {
            try {
                $this->pdo->exec("CREATE TABLE issue_slip_items (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    issue_slip_id INT NOT NULL,
                    delivery_note_item_id INT NULL,
                    article_id INT NOT NULL,
                    description TEXT,
                    storage_location VARCHAR(120) NULL,
                    article_barcode VARCHAR(80) NULL,
                    scan_code VARCHAR(80) NOT NULL UNIQUE,
                    required_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
                    issued_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (issue_slip_id) REFERENCES issue_slips(id) ON DELETE CASCADE,
                    FOREIGN KEY (delivery_note_item_id) REFERENCES delivery_note_items(id) ON DELETE SET NULL,
                    FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE,
                    INDEX idx_issue_items_slip (issue_slip_id),
                    INDEX idx_issue_items_article (article_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            } catch (PDOException $e) {
                error_log('issue_slip_items create: ' . $e->getMessage());
            }
        }

        if (!$this->tableExists('document_pdf_snapshots')) {
            try {
                $this->pdo->exec("CREATE TABLE document_pdf_snapshots (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    doc_type VARCHAR(40) NOT NULL,
                    doc_id INT NOT NULL,
                    doc_number VARCHAR(80) NULL,
                    pdf_blob LONGBLOB NOT NULL,
                    pdf_hash CHAR(40) NOT NULL,
                    pdf_size INT NOT NULL DEFAULT 0,
                    source VARCHAR(40) NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_doc_snapshot (doc_type, doc_id),
                    INDEX idx_doc_snapshot_number (doc_number),
                    INDEX idx_doc_snapshot_updated (updated_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                error_log('Reparatur: document_pdf_snapshots erstellt.');
            } catch (PDOException $e) {
                error_log('document_pdf_snapshots create: ' . $e->getMessage());
            }
        }

        // Kunden: Lieferadress-Spalten (SHOW COLUMNS – zuverlässiger als information_schema auf manchen Hostern)
        if ($this->tableExists('customers')) {
            $customerDeliveryCols = [
                'delivery_street' => 'VARCHAR(100) NULL',
                'delivery_zip_code' => 'VARCHAR(10) NULL',
                'delivery_city' => 'VARCHAR(50) NULL',
                'delivery_country' => 'VARCHAR(50) NULL',
            ];
            foreach ($customerDeliveryCols as $column => $colDef) {
                try {
                    $row = $this->fetchOne('SHOW COLUMNS FROM `customers` LIKE ' . $this->pdo->quote($column));
                    if (!$row) {
                        $safeCol = preg_replace('/[^a-z0-9_]/i', '', $column);
                        if ($safeCol !== '') {
                            $this->pdo->exec("ALTER TABLE `customers` ADD COLUMN `{$safeCol}` {$colDef}");
                            error_log("Reparatur: customers.{$safeCol} hinzugefügt.");
                        }
                    }
                } catch (PDOException $e) {
                    error_log('customers.' . $column . ': ' . $e->getMessage());
                }
            }
        }

        if ($this->tableExists('customers')) {
            $customerTitleCols = [
                'title_prefix' => 'VARCHAR(40) NULL',
                'title_suffix' => 'VARCHAR(40) NULL',
            ];
            foreach ($customerTitleCols as $column => $colDef) {
                try {
                    if (!$this->columnExists('customers', $column)) {
                        $safeCol = preg_replace('/[^a-z0-9_]/i', '', $column);
                        if ($safeCol !== '') {
                            $this->pdo->exec("ALTER TABLE `customers` ADD COLUMN `{$safeCol}` {$colDef}");
                            error_log("Reparatur: customers.{$safeCol} hinzugefügt.");
                        }
                    }
                } catch (PDOException $e) {
                    error_log('customers.' . $column . ': ' . $e->getMessage());
                }
            }
        }
        if ($this->tableExists('customer_contacts')) {
            $contactTitleCols = [
                'title_prefix' => 'VARCHAR(40) NULL',
                'title_suffix' => 'VARCHAR(40) NULL',
            ];
            foreach ($contactTitleCols as $column => $colDef) {
                try {
                    if (!$this->columnExists('customer_contacts', $column)) {
                        $safeCol = preg_replace('/[^a-z0-9_]/i', '', $column);
                        if ($safeCol !== '') {
                            $this->pdo->exec("ALTER TABLE `customer_contacts` ADD COLUMN `{$safeCol}` {$colDef}");
                            error_log("Reparatur: customer_contacts.{$safeCol} hinzugefügt.");
                        }
                    }
                } catch (PDOException $e) {
                    error_log('customer_contacts.' . $column . ': ' . $e->getMessage());
                }
            }
        }

        if (!$this->tableExists('invoice_attachments')) {
            try {
                $this->pdo->exec("CREATE TABLE invoice_attachments (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    invoice_id INT NOT NULL,
                    original_filename VARCHAR(500) NOT NULL,
                    storage_relative VARCHAR(500) NOT NULL,
                    file_size BIGINT NOT NULL DEFAULT 0,
                    mime_type VARCHAR(250) DEFAULT '',
                    description TEXT NULL,
                    uploaded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    uploaded_by INT NULL,
                    INDEX idx_invoice_attachments_invoice (invoice_id),
                    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
                    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                error_log('Reparatur: invoice_attachments erstellt.');
            } catch (PDOException $e) {
                error_log('invoice_attachments create: ' . $e->getMessage());
            }
        }

        if ($this->tableExists('articles')) {
            $articlePhotoCols = [
                'photo_path' => "ALTER TABLE articles ADD COLUMN photo_path VARCHAR(255) DEFAULT NULL COMMENT 'Relativer Pfad zum Artikelbild' AFTER notes",
                'photo_print_mode' => "ALTER TABLE articles ADD COLUMN photo_print_mode ENUM('none','all','custom') NOT NULL DEFAULT 'none' COMMENT 'Foto auf Belegen andrucken' AFTER photo_path",
                'photo_print_docs' => "ALTER TABLE articles ADD COLUMN photo_print_docs TEXT DEFAULT NULL COMMENT 'JSON-Liste der Belegtypen bei custom' AFTER photo_print_mode",
            ];
            foreach ($articlePhotoCols as $column => $sql) {
                if (!$this->columnExists('articles', $column)) {
                    try {
                        $this->pdo->exec($sql);
                        error_log("Reparatur: articles.{$column} hinzugefügt.");
                    } catch (PDOException $e) {
                        error_log("articles.{$column}: " . $e->getMessage());
                    }
                }
            }
        }

        $markupColSql = "DECIMAL(7,2) DEFAULT NULL COMMENT 'VK-Aufschlag in % auf EK (NULL = vererbt)'";
        if ($this->tableExists('articles') && !$this->columnExists('articles', 'vk_markup_percent')) {
            try {
                $this->pdo->exec("ALTER TABLE articles ADD COLUMN vk_markup_percent {$markupColSql} AFTER selling_price");
                error_log('Reparatur: articles.vk_markup_percent hinzugefügt.');
            } catch (PDOException $e) {
                error_log('articles.vk_markup_percent: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('article_categories') && !$this->columnExists('article_categories', 'vk_markup_percent')) {
            try {
                $this->pdo->exec("ALTER TABLE article_categories ADD COLUMN vk_markup_percent {$markupColSql} AFTER description");
                error_log('Reparatur: article_categories.vk_markup_percent hinzugefügt.');
            } catch (PDOException $e) {
                error_log('article_categories.vk_markup_percent: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('suppliers') && !$this->columnExists('suppliers', 'vk_markup_percent')) {
            try {
                $this->pdo->exec("ALTER TABLE suppliers ADD COLUMN vk_markup_percent {$markupColSql} AFTER notes");
                error_log('Reparatur: suppliers.vk_markup_percent hinzugefügt.');
            } catch (PDOException $e) {
                error_log('suppliers.vk_markup_percent: ' . $e->getMessage());
            }
        }

        if ($this->tableExists('suppliers') && !$this->columnExists('suppliers', 'customer_number')) {
            try {
                $this->pdo->exec("ALTER TABLE suppliers ADD COLUMN customer_number VARCHAR(50) DEFAULT NULL COMMENT 'Kundennummer beim Lieferanten' AFTER supplier_number");
                error_log('Reparatur: suppliers.customer_number hinzugefügt.');
            } catch (PDOException $e) {
                error_log('suppliers.customer_number: ' . $e->getMessage());
            }
        }

        if ($this->tableExists('suppliers') && !$this->columnExists('suppliers', 'bank_name')) {
            try {
                $this->pdo->exec("ALTER TABLE suppliers ADD COLUMN bank_name VARCHAR(100) DEFAULT NULL COMMENT 'Bankname' AFTER payment_terms");
                error_log('Reparatur: suppliers.bank_name hinzugefügt.');
            } catch (PDOException $e) {
                error_log('suppliers.bank_name: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('suppliers') && !$this->columnExists('suppliers', 'iban')) {
            try {
                $this->pdo->exec("ALTER TABLE suppliers ADD COLUMN iban VARCHAR(34) DEFAULT NULL COMMENT 'IBAN' AFTER bank_name");
                error_log('Reparatur: suppliers.iban hinzugefügt.');
            } catch (PDOException $e) {
                error_log('suppliers.iban: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('suppliers') && !$this->columnExists('suppliers', 'bic')) {
            try {
                $this->pdo->exec("ALTER TABLE suppliers ADD COLUMN bic VARCHAR(11) DEFAULT NULL COMMENT 'BIC/SWIFT' AFTER iban");
                error_log('Reparatur: suppliers.bic hinzugefügt.');
            } catch (PDOException $e) {
                error_log('suppliers.bic: ' . $e->getMessage());
            }
        }

        if ($this->tableExists('expenses') && !$this->columnExists('expenses', 'supplier_id')) {
            try {
                $this->pdo->exec('ALTER TABLE expenses ADD COLUMN supplier_id INT NULL COMMENT \'Lieferant (FK)\' AFTER project_id');
                $this->pdo->exec('ALTER TABLE expenses ADD INDEX idx_expense_supplier (supplier_id)');
                error_log('Reparatur: expenses.supplier_id hinzugefügt.');
            } catch (PDOException $e) {
                error_log('expenses.supplier_id: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('expenses') && $this->tableExists('suppliers') && $this->columnExists('expenses', 'supplier_id')) {
            try {
                $this->pdo->exec(
                    'UPDATE expenses e
                     INNER JOIN suppliers s ON LOWER(TRIM(s.company_name)) = LOWER(TRIM(e.supplier_name))
                     SET e.supplier_id = s.id
                     WHERE e.supplier_id IS NULL AND TRIM(COALESCE(e.supplier_name, \'\')) <> \'\''
                );
            } catch (PDOException $e) {
                error_log('expenses.supplier_id Backfill: ' . $e->getMessage());
            }
        }

        if ($this->tableExists('articles')) {
            $articleImportCols = [
                'sales_unit' => "ALTER TABLE articles ADD COLUMN sales_unit VARCHAR(20) DEFAULT NULL COMMENT 'Verkaufsmaßeinheit' AFTER unit",
                'purchase_allowed' => "ALTER TABLE articles ADD COLUMN purchase_allowed TINYINT(1) NOT NULL DEFAULT 1 AFTER sales_unit",
                'sales_allowed' => "ALTER TABLE articles ADD COLUMN sales_allowed TINYINT(1) NOT NULL DEFAULT 1 AFTER purchase_allowed",
                'has_variants' => "ALTER TABLE articles ADD COLUMN has_variants TINYINT(1) NOT NULL DEFAULT 0 AFTER sales_allowed",
                'manufacturer_part_number' => "ALTER TABLE articles ADD COLUMN manufacturer_part_number VARCHAR(100) DEFAULT NULL AFTER supplier_article_number",
                'price_rubric' => "ALTER TABLE articles ADD COLUMN price_rubric VARCHAR(50) DEFAULT NULL AFTER datanorm_group_2",
                'min_order_qty' => "ALTER TABLE articles ADD COLUMN min_order_qty DECIMAL(12,3) DEFAULT NULL AFTER min_sales_qty",
                'price_valid_from' => "ALTER TABLE articles ADD COLUMN price_valid_from DATE DEFAULT NULL AFTER min_order_qty",
                'price_valid_to' => "ALTER TABLE articles ADD COLUMN price_valid_to DATE DEFAULT NULL AFTER price_valid_from",
                'tier1_min_qty' => "ALTER TABLE articles ADD COLUMN tier1_min_qty DECIMAL(12,3) DEFAULT NULL AFTER price_valid_to",
                'tier1_price' => "ALTER TABLE articles ADD COLUMN tier1_price DECIMAL(12,4) DEFAULT NULL AFTER tier1_min_qty",
                'tier2_min_qty' => "ALTER TABLE articles ADD COLUMN tier2_min_qty DECIMAL(12,3) DEFAULT NULL AFTER tier1_price",
                'tier2_price' => "ALTER TABLE articles ADD COLUMN tier2_price DECIMAL(12,4) DEFAULT NULL AFTER tier2_min_qty",
                'tier3_min_qty' => "ALTER TABLE articles ADD COLUMN tier3_min_qty DECIMAL(12,3) DEFAULT NULL AFTER tier2_price",
                'tier3_price' => "ALTER TABLE articles ADD COLUMN tier3_price DECIMAL(12,4) DEFAULT NULL AFTER tier3_min_qty",
                'import_source' => "ALTER TABLE articles ADD COLUMN import_source VARCHAR(50) DEFAULT NULL AFTER tier3_price",
            ];
            foreach ($articleImportCols as $column => $sql) {
                if (!$this->columnExists('articles', $column)) {
                    try {
                        $this->pdo->exec($sql);
                        error_log("Reparatur: articles.{$column} hinzugefügt.");
                    } catch (PDOException $e) {
                        error_log("articles.{$column}: " . $e->getMessage());
                    }
                }
            }
        }

        if ($this->tableExists('users') && !$this->columnExists('users', 'preferences')) {
            try {
                $this->pdo->exec('ALTER TABLE users ADD COLUMN preferences JSON NULL AFTER last_login');
                error_log('Reparatur: users.preferences hinzugefügt.');
            } catch (PDOException $e) {
                error_log('users.preferences: ' . $e->getMessage());
            }
        }

        $this->ensureUserContactColumns();

        $this->ensureMasterSystemUser();

        // Weitere Tabellen können hier ergänzt werden
    }

    /**
     * Update 2.75.0 – Benutzer: Festnetz, Mobil, Position (E-Mail-Signatur-Platzhalter)
     */
    private function updateTo2750(): void
    {
        $this->ensureUserContactColumns();
        error_log('Update 2.75.0: users.phone / mobile / job_position.');
    }

    /** Spalten für Kontaktdaten am Benutzer (Signatur-Platzhalter). */
    private function ensureUserContactColumns(): void
    {
        if (!$this->tableExists('users')) {
            return;
        }
        $cols = [
            'job_position' => "ALTER TABLE users ADD COLUMN job_position VARCHAR(100) NULL COMMENT 'Stellenbezeichnung' AFTER last_name",
            'phone' => "ALTER TABLE users ADD COLUMN phone VARCHAR(40) NULL COMMENT 'Festnetz' AFTER job_position",
            'mobile' => "ALTER TABLE users ADD COLUMN mobile VARCHAR(40) NULL COMMENT 'Mobil' AFTER phone",
        ];
        foreach ($cols as $column => $sql) {
            if ($this->columnExists('users', $column)) {
                continue;
            }
            try {
                $this->pdo->exec($sql);
                error_log("Schema: users.{$column} hinzugefügt.");
            } catch (PDOException $e) {
                error_log("users.{$column}: " . $e->getMessage());
            }
        }
    }
}

/**
 * Hilfsfunktion für Datenbankzugriff
 */
function db() {
    return Database::getInstance();
}

function getDatabaseMode() {
    if (defined('CRM_FORCED_DATABASE_MODE')) {
        $forced = (string) CRM_FORCED_DATABASE_MODE;
        if ($forced === 'demo' || $forced === 'live') {
            return $forced;
        }
    }
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return 'live';
    }
    return ($_SESSION['data_mode'] ?? 'live') === 'demo' ? 'demo' : 'live';
}

function setDatabaseMode($mode) {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION['data_mode'] = ($mode === 'demo') ? 'demo' : 'live';
    Database::resetInstance();
}

/**
 * Initialisiert die Datenbank beim ersten Aufruf
 */
function initDatabase() {
    try {
        $db = Database::getInstance();
        $db->updateDatabase();
        $pricingClass = __DIR__ . '/../modules/articles/article_pricing.class.php';
        if (is_file($pricingClass)) {
            require_once $pricingClass;
            ArticlePricing::ensureSchema();
        }
        $bootstrap = __DIR__ . '/../core/Module/bootstrap.php';
        if (is_file($bootstrap)) {
            require_once $bootstrap;
        }
        $crmJobs = __DIR__ . '/../cron/crm_jobs.php';
        if (is_file($crmJobs)) {
            require_once $crmJobs;
            if (function_exists('crm_jobs_maybe_run')) {
                crm_jobs_maybe_run();
            }
        }
        $articleUnitClass = __DIR__ . '/../modules/settings/article_unit.class.php';
        if (is_file($articleUnitClass)) {
            require_once $articleUnitClass;
            if (class_exists('ArticleUnit', false)) {
                ArticleUnit::ensureTable();
            }
        }
        return true;
    } catch (Throwable $e) {
        error_log("Datenbankinitialisierung fehlgeschlagen: " . $e->getMessage());
        return false;
    }
}
