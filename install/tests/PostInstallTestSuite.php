<?php
/**
 * Automatische Funktions- und Integritätstests nach Installation
 */

class PostInstallTestSuite
{
    /** @var array<int, array<string, mixed>> */
    private $results = [];

    public function runAll(): array
    {
        $this->results = [];

        $this->testPhpEnvironment();
        $this->testConfigAndDatabase();
        $this->testSchemaVersion();
        $this->testCoreTables();
        $this->testAdminUser();
        $this->testCompanySettings();
        $this->testWritableDirectories();
        $this->testModuleEndpoints();
        $this->testModuleRegistry();
        $this->testBackupAndCron();
        $this->testAuthLogin();
        $this->testPrintLayoutPatch();
        $this->testComposerDependencies();
        $this->testInstallLock();

        $passed = 0;
        $failed = 0;
        $warnings = 0;

        foreach ($this->results as $r) {
            if ($r['status'] === 'pass') {
                $passed++;
            } elseif ($r['status'] === 'warn') {
                $warnings++;
            } else {
                $failed++;
            }
        }

        return [
            'summary' => [
                'total' => count($this->results),
                'passed' => $passed,
                'failed' => $failed,
                'warnings' => $warnings,
                'success' => $failed === 0,
            ],
            'tests' => $this->results,
        ];
    }

    private function add(string $group, string $name, string $status, string $message): void
    {
        $this->results[] = [
            'group' => $group,
            'name' => $name,
            'status' => $status,
            'message' => $message,
        ];
    }

    private function testPhpEnvironment(): void
    {
        $group = 'PHP';
        $this->add($group, 'PHP-Version', version_compare(PHP_VERSION, '7.4.0', '>=') ? 'pass' : 'fail', 'PHP ' . PHP_VERSION);

        foreach (['pdo', 'pdo_mysql', 'mbstring', 'json', 'session', 'zip'] as $ext) {
            $this->add(
                $group,
                'Extension ' . $ext,
                extension_loaded($ext) ? 'pass' : 'fail',
                extension_loaded($ext) ? 'geladen' : 'fehlt'
            );
        }

        $this->add(
            $group,
            'Extension ftp (optional)',
            extension_loaded('ftp') ? 'pass' : 'warn',
            extension_loaded('ftp') ? 'geladen' : 'fehlt – KAS-FTP-Backup eingeschränkt'
        );
    }

    private function testConfigAndDatabase(): void
    {
        $group = 'Datenbank';
        $configFile = CRM_ROOT . '/config/db_config.php';

        if (!is_file($configFile)) {
            $this->add($group, 'db_config.php', 'fail', 'Datei fehlt');
            return;
        }
        $this->add($group, 'db_config.php', 'pass', 'vorhanden');

        try {
            require_once CRM_ROOT . '/db/database.php';
            Database::resetInstance();
            $db = Database::getInstance();
            $row = $db->fetchOne('SELECT 1 AS ok');
            $this->add($group, 'PDO-Verbindung', ($row['ok'] ?? null) == 1 ? 'pass' : 'fail', 'Verbindung OK');
        } catch (Throwable $e) {
            $this->add($group, 'PDO-Verbindung', 'fail', $e->getMessage());
        }
    }

    private function testSchemaVersion(): void
    {
        $group = 'Schema';
        try {
            $db = Database::getInstance();
            $version = $db->getDbVersion();
            $target = InstallEnvironmentSetup::TARGET_DB_VERSION;
            $ok = version_compare($version, $target, '>=');
            $this->add(
                $group,
                'DB-Version',
                $ok ? 'pass' : 'warn',
                "Aktuell: {$version}, Ziel: >= {$target}"
            );
        } catch (Throwable $e) {
            $this->add($group, 'DB-Version', 'fail', $e->getMessage());
            return;
        }

        try {
            $repairOk = initDatabase();
            $this->add(
                $group,
                'Schema-Reparatur',
                $repairOk ? 'pass' : 'warn',
                $repairOk ? 'initDatabase() / Auto-Update ausgeführt' : 'initDatabase() ohne Erfolg (Log prüfen)'
            );
        } catch (Throwable $e) {
            $this->add($group, 'Schema-Reparatur', 'warn', $e->getMessage());
        }
    }

    private function testCoreTables(): void
    {
        $group = 'Tabellen';
        $required = [
            'users', 'customers', 'offers', 'orders', 'invoices',
            'company_settings', 'system_settings', 'articles', 'projects',
            'expenses', 'cashbook', 'trash', 'installed_modules',
        ];

        try {
            $db = Database::getInstance();
            foreach ($required as $table) {
                $exists = method_exists($db, 'tableExists') && $db->tableExists($table);
                $this->add($group, 'Tabelle ' . $table, $exists ? 'pass' : 'fail', $exists ? 'vorhanden' : 'fehlt');
            }
        } catch (Throwable $e) {
            $this->add($group, 'Tabellenprüfung', 'fail', $e->getMessage());
        }
    }

    private function testAdminUser(): void
    {
        $group = 'Benutzer';
        try {
            $db = Database::getInstance();
            $admin = $db->fetchOne("SELECT id, username, role, is_active FROM users WHERE role = 'admin' LIMIT 1");
            if (!$admin) {
                $this->add($group, 'Administrator', 'fail', 'Kein Admin-Benutzer gefunden');
                return;
            }
            $this->add(
                $group,
                'Administrator',
                ((int) $admin['is_active'] === 1) ? 'pass' : 'fail',
                'User: ' . $admin['username'] . ' (Rolle: ' . $admin['role'] . ')'
            );
        } catch (Throwable $e) {
            $this->add($group, 'Administrator', 'fail', $e->getMessage());
        }
    }

    private function testCompanySettings(): void
    {
        $group = 'Firma';
        try {
            require_once CRM_ROOT . '/modules/settings/settings.class.php';
            $company = Settings::getCompanyData();
            $nameOk = trim((string) ($company['name'] ?? '')) !== '' && $company['name'] !== 'Ihr Unternehmen';
            $this->add(
                $group,
                'Firmenname',
                $nameOk ? 'pass' : 'warn',
                (string) ($company['name'] ?? '(leer)')
            );

            $logo = (string) ($company['logo'] ?? '');
            if ($logo === '') {
                $this->add($group, 'Logo', 'warn', 'Kein Logo hinterlegt');
            } else {
                $path = CRM_ROOT . '/' . ltrim($logo, '/');
                $this->add($group, 'Logo-Datei', is_file($path) ? 'pass' : 'fail', $logo);
            }
        } catch (Throwable $e) {
            $this->add($group, 'Firmendaten', 'fail', $e->getMessage());
        }
    }

    private function testWritableDirectories(): void
    {
        $group = 'Dateisystem';
        foreach (['uploads', 'uploads/logos', 'uploads/backups', 'uploads/tmp', 'config'] as $dir) {
            $path = CRM_ROOT . '/' . $dir;
            if (!is_dir($path)) {
                @mkdir($path, 0755, true);
            }
            $this->add(
                $group,
                'Schreibbar ' . $dir,
                is_writable($path) ? 'pass' : 'fail',
                $path
            );
        }
    }

    private function testModuleEndpoints(): void
    {
        $group = 'Module';
        $modules = [
            'customers', 'offers', 'orders', 'invoices', 'projects',
            'articles', 'expenses', 'settings', 'users', 'reports',
            'maintenance', 'delivery_notes', 'payments', 'cashbook',
        ];

        foreach ($modules as $module) {
            $index = CRM_ROOT . '/modules/' . $module . '/index.php';
            if (!is_file($index)) {
                $this->add($group, $module, 'warn', 'index.php fehlt');
                continue;
            }

            $syntaxOk = true;
            $output = [];
            exec('php -l ' . escapeshellarg($index) . ' 2>&1', $output, $code);
            $syntaxOk = ($code === 0);

            $this->add(
                $group,
                $module,
                $syntaxOk ? 'pass' : 'fail',
                $syntaxOk ? 'Syntax OK' : implode(' ', $output)
            );
        }
    }

    private function testModuleRegistry(): void
    {
        $group = 'Module';
        try {
            require_once CRM_ROOT . '/core/Module/ModuleManager.php';
            ModuleManager::boot();
            $rows = ModuleManager::getInstalledRows();
            $count = count($rows);
            $this->add(
                $group,
                'Modul-Registry',
                $count > 0 ? 'pass' : 'fail',
                $count . ' Module registriert'
            );
        } catch (Throwable $e) {
            $this->add($group, 'Modul-Registry', 'fail', $e->getMessage());
        }
    }

    private function testBackupAndCron(): void
    {
        $group = 'Backup';

        foreach (['cron/backup.php', 'cron/crm_jobs.php'] as $relative) {
            $path = CRM_ROOT . '/' . $relative;
            $this->add(
                $group,
                basename($relative),
                is_file($path) ? 'pass' : 'fail',
                is_file($path) ? 'vorhanden' : 'fehlt'
            );
        }

        $backupDir = CRM_ROOT . '/uploads/backups';
        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0755, true);
        }
        $this->add(
            $group,
            'uploads/backups',
            is_dir($backupDir) && is_writable($backupDir) ? 'pass' : 'fail',
            is_dir($backupDir) ? $backupDir : 'Verzeichnis fehlt'
        );

        try {
            require_once CRM_ROOT . '/modules/settings/backup_settings.class.php';
            require_once CRM_ROOT . '/modules/settings/system_backup_service.class.php';
            $this->add($group, 'BackupSettings', class_exists('BackupSettings') ? 'pass' : 'fail', 'Klasse geladen');
            $this->add(
                $group,
                'SystemBackupService',
                class_exists('SystemBackupService') ? 'pass' : 'fail',
                'Klasse geladen'
            );
        } catch (Throwable $e) {
            $this->add($group, 'Backup-Klassen', 'fail', $e->getMessage());
        }
    }

    private function testAuthLogin(): void
    {
        $group = 'Auth';
        try {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                session_start();
            }
            $_SESSION = [];
            require_once CRM_ROOT . '/modules/auth.php';

            $db = Database::getInstance();
            $user = $db->fetchOne("SELECT * FROM users WHERE role = 'admin' AND is_active = 1 ORDER BY id ASC LIMIT 1");
            if (!$user) {
                $this->add($group, 'Login-Test', 'fail', 'Kein aktiver Admin für Login-Test');
                return;
            }

            $this->add($group, 'Passwort-Hash', password_get_info($user['password_hash'])['algo'] ? 'pass' : 'fail', 'bcrypt/argon erkannt');

            $this->add($group, 'Auth-Klasse', class_exists('Auth') ? 'pass' : 'fail', 'Auth geladen');
        } catch (Throwable $e) {
            $this->add($group, 'Auth', 'fail', $e->getMessage());
        }
    }

    private function testPrintLayoutPatch(): void
    {
        $group = 'Patches';
        $files = [
            'modules/documents/print_master_layout.php' => 'printMasterLayoutStyles',
            'modules/offers/print.php' => 'print_master_layout.php',
            'modules/invoices/print.php' => 'print_master_layout.php',
        ];

        foreach ($files as $file => $needle) {
            $path = CRM_ROOT . '/' . $file;
            if (!is_file($path)) {
                $this->add($group, basename($file), 'fail', 'Datei fehlt');
                continue;
            }
            $content = file_get_contents($path);
            $this->add(
                $group,
                basename($file),
                strpos($content, $needle) !== false ? 'pass' : 'fail',
                'Enthält ' . $needle
            );
        }
    }

    private function testComposerDependencies(): void
    {
        $group = 'Abhängigkeiten';
        $autoload = CRM_ROOT . '/vendor/autoload.php';
        $tcpdf = CRM_ROOT . '/vendor/tcpdf/tcpdf.php';
        $tcpdfOk = is_file($tcpdf);

        if (is_file($autoload)) {
            $this->add($group, 'Composer vendor (Dompdf)', 'pass', 'vendor/autoload.php vorhanden');
        } elseif ($tcpdfOk) {
            $this->add(
                $group,
                'Composer vendor (Dompdf)',
                'pass',
                'optional – fehlt, PDF läuft über eingebettetes TCPDF'
            );
        } else {
            $this->add(
                $group,
                'Composer vendor (Dompdf)',
                'warn',
                'vendor/autoload.php fehlt – lokal composer install + FTP, oder TCPDF prüfen'
            );
        }

        $this->add(
            $group,
            'TCPDF (embedded)',
            $tcpdfOk ? 'pass' : 'warn',
            $tcpdfOk ? 'TCPDF eingebettet' : 'TCPDF nicht gefunden'
        );
    }

    private function testInstallLock(): void
    {
        $group = 'Installation';
        require_once CRM_INSTALL_DIR . '/includes/InstallLock.php';
        $this->add(
            $group,
            'Install-Lock',
            InstallLock::isInstalled() ? 'pass' : 'warn',
            InstallLock::isInstalled() ? 'Installation markiert' : 'Kein Lock – Installation evtl. manuell'
        );
    }
}
