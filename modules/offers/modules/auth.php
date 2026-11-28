<?php
/**
 * Authentifizierungs-Modul
 * CRM & ERP System
 */

session_start();
require_once __DIR__ . '/../db/database.php';

class Auth {
    private const MASTER_USERNAME = 'Master';

    public static function isMasterUser($user = null) {
        if (!empty($_SESSION['is_master'])) {
            return true;
        }
        if ($user === null) {
            if (!self::isLoggedIn()) {
                return false;
            }
            $user = self::getCurrentUser();
        }
        if (!$user) {
            return false;
        }
        if (!empty($user['is_master'])) {
            return true;
        }
        return strcasecmp((string) ($user['username'] ?? ''), self::MASTER_USERNAME) === 0;
    }

    public static function isSystemUser($userOrId) {
        if (is_numeric($userOrId)) {
            $user = self::getUser((int) $userOrId);
        } else {
            $user = $userOrId;
        }
        if (!$user) {
            return false;
        }
        if (!empty($user['is_master'])) {
            return true;
        }
        return strcasecmp((string) ($user['username'] ?? ''), self::MASTER_USERNAME) === 0;
    }

    /**
     * Leitet aktuellen Request auf Modul-Schlüssel aus der Modulverwaltung ab.
     */
    private static function getCurrentModulePermissionKey() {
        $scriptName = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '';
        if ($scriptName === '') {
            return null;
        }

        $normalized = str_replace('\\', '/', $scriptName);
        if (preg_match('~/modules/([^/]+)/~', $normalized, $m)) {
            $moduleDir = (string) ($m[1] ?? '');
            if ($moduleDir === '') {
                return null;
            }

            $moduleMap = [
                'customers' => 'customers',
                'offers' => 'offers',
                'orders' => 'orders',
                'invoices' => 'invoices',
                'delivery_notes' => 'delivery_notes',
                'issue_slips' => 'issue_slips',
                'warehouse_worker' => 'warehouse_worker',
                'reminders' => 'reminders',
                'expenses' => 'expenses',
                'payments' => 'payments',
                'cashbook' => 'cashbook',
                'projects' => 'projects',
                'field_app' => 'field_app',
                'time' => 'field_app',
                'maintenance' => 'maintenance',
                'controlling' => 'controlling',
                'reports' => 'reports',
                'articles' => 'articles',
                'suppliers' => 'suppliers',
                'purchase_orders' => 'purchase_orders',
                'help' => 'help',
                'settings' => 'administration',
                'users' => 'administration',
                'trash' => 'administration',
            ];

            return $moduleMap[$moduleDir] ?? null;
        }

        if (preg_match('~/(index|index_debug)\.php$~', $normalized)) {
            return 'dashboard';
        }

        return null;
    }

    /**
     * Erzwingt modulweiten Zugriffsschutz basierend auf der Modulverwaltung.
     */
    private static function enforceModuleAccess() {
        if (self::isMasterUser()) {
            return;
        }

        $role = isset($_SESSION['role']) ? (string) $_SESSION['role'] : 'user';
        $moduleKey = self::getCurrentModulePermissionKey();
        if (!$moduleKey) {
            return;
        }

        require_once __DIR__ . '/settings/settings.class.php';
        if (Settings::isModuleEnabledForRole($moduleKey, $role)) {
            return;
        }

        if ($moduleKey === 'dashboard') {
            http_response_code(403);
            echo 'Zugriff auf dieses Modul ist deaktiviert.';
            exit;
        }

        $scriptName = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']) : '';
        $basePath = '';
        if (preg_match('~^(.*?)/modules/[^/]+/.*$~', $scriptName, $m)) {
            $basePath = rtrim((string) ($m[1] ?? ''), '/');
        }
        $target = ($basePath !== '' ? $basePath : '') . '/index.php?error=module_disabled';
        header('Location: ' . $target);
        exit;
    }
    
    /**
     * Prüft ob Benutzer eingeloggt ist
     */
    public static function isLoggedIn() {
        return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
    }
    
    /**
     * Holt aktuellen Benutzer
     */
    public static function getCurrentUser() {
        if (!self::isLoggedIn()) {
            return null;
        }
        return db()->fetchOne("SELECT * FROM users WHERE id = ?", [$_SESSION['user_id']]);
    }
    
    /**
     * Prüft ob Benutzer Admin ist
     */
    public static function isAdmin() {
        if (self::isMasterUser()) {
            return true;
        }
        $user = self::getCurrentUser();
        return $user && $user['role'] === 'admin';
    }
    
    /**
     * Prüft ob Benutzer Manager oder Admin ist
     */
    public static function isManager() {
        if (self::isMasterUser()) {
            return true;
        }
        $user = self::getCurrentUser();
        return $user && in_array($user['role'], ['admin', 'manager']);
    }
    
    /**
     * Login-Funktion
     */
    public static function login($username, $password) {
        $isDemoLogin = (strcasecmp(trim($username), 'demo') === 0 && strcasecmp($password, 'demo') === 0);

        if ($isDemoLogin) {
            setDatabaseMode('demo');
            if (!initDatabase()) {
                return ['success' => false, 'message' => 'Demo-Datenbank ist nicht initialisiert. Bitte zuerst setup_demo.php ausfuehren und SQL-Rechte pruefen.'];
            }

            $user = db()->fetchOne(
                "SELECT * FROM users WHERE (username = ? OR email = ?) AND is_active = 1",
                ['demo', 'demo@crm.local']
            );

            if (!$user) {
                $demoUserId = db()->insert('users', [
                    'username' => 'demo',
                    'email' => 'demo@crm.local',
                    'password_hash' => password_hash('demo', PASSWORD_DEFAULT),
                    'first_name' => 'Demo',
                    'last_name' => 'Benutzer',
                    'role' => 'admin',
                    'is_active' => 1
                ]);
                $user = db()->fetchOne("SELECT * FROM users WHERE id = ?", [$demoUserId]);
            } elseif (!password_verify($password, $user['password_hash'])) {
                db()->update('users', ['password_hash' => password_hash('demo', PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
                $user = db()->fetchOne("SELECT * FROM users WHERE id = ?", [$user['id']]);
            }

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['data_mode'] = 'demo';
            $_SESSION['is_demo'] = 1;
            $_SESSION['is_master'] = self::isMasterUser($user) ? 1 : 0;

            db()->update('users', ['last_login' => date('Y-m-d H:i:s')], 'id = ?', [$user['id']]);

            return ['success' => true, 'user' => $user];
        }

        setDatabaseMode('live');
        $user = db()->fetchOne(
            "SELECT * FROM users WHERE (username = ? OR email = ?) AND is_active = 1",
            [$username, $username]
        );
        
        if (!$user) {
            return ['success' => false, 'message' => 'Benutzer nicht gefunden oder inaktiv.'];
        }
        
        if (!password_verify($password, $user['password_hash'])) {
            return ['success' => false, 'message' => 'Falsches Passwort.'];
        }
        
        // Session setzen
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['data_mode'] = 'live';
        $_SESSION['is_demo'] = 0;
        $_SESSION['is_master'] = self::isMasterUser($user) ? 1 : 0;
        
        // Letzten Login aktualisieren
        db()->update('users', ['last_login' => date('Y-m-d H:i:s')], 'id = ?', [$user['id']]);
        
        return ['success' => true, 'user' => $user];
    }
    
    /**
     * Logout-Funktion
     */
    public static function logout() {
        setDatabaseMode('live');
        session_destroy();
        $_SESSION = [];
    }
    
    /**
     * Passwort ändern
     */
    public static function changePassword($userId, $oldPassword, $newPassword) {
        $user = db()->fetchOne("SELECT * FROM users WHERE id = ?", [$userId]);
        
        if (!$user) {
            return ['success' => false, 'message' => 'Benutzer nicht gefunden.'];
        }
        
        if (!password_verify($oldPassword, $user['password_hash'])) {
            return ['success' => false, 'message' => 'Aktuelles Passwort ist falsch.'];
        }
        
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        db()->update('users', ['password_hash' => $newHash], 'id = ?', [$userId]);
        
        return ['success' => true, 'message' => 'Passwort erfolgreich geändert.'];
    }
    
    /**
     * Benutzer erstellen
     */
    public static function createUser($data) {
        if (strcasecmp(trim((string) ($data['username'] ?? '')), self::MASTER_USERNAME) === 0) {
            return ['success' => false, 'message' => 'Dieser Benutzername ist reserviert.'];
        }

        // Prüfe ob Username oder Email bereits existiert
        $existing = db()->fetchOne(
            "SELECT id FROM users WHERE username = ? OR email = ?",
            [$data['username'], $data['email']]
        );
        
        if ($existing) {
            return ['success' => false, 'message' => 'Benutzername oder E-Mail bereits vergeben.'];
        }
        
        // Hilfsfunktion für NULL-Werte
        $nullIfEmpty = function($value) {
            return (isset($value) && $value !== '') ? $value : null;
        };
        
        $userData = [
            'username' => $data['username'],
            'email' => $data['email'],
            'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),
            'first_name' => $nullIfEmpty($data['first_name'] ?? null),
            'last_name' => $nullIfEmpty($data['last_name'] ?? null),
            'role' => $nullIfEmpty($data['role'] ?? 'user'),
            'is_active' => isset($data['is_active']) ? 1 : 0
        ];
        
        $id = db()->insert('users', $userData);
        
        return ['success' => true, 'user_id' => $id, 'message' => 'Benutzer erfolgreich erstellt.'];
    }
    
    /**
     * Benutzer aktualisieren
     */
    public static function updateUser($id, $data) {
        $existing = self::getUser($id);
        if ($existing && self::isSystemUser($existing)) {
            return ['success' => false, 'message' => 'System-Benutzer können nicht über die Benutzerverwaltung bearbeitet werden.'];
        }

        // Hilfsfunktion für NULL-Werte
        $nullIfEmpty = function($value) {
            return (isset($value) && $value !== '') ? $value : null;
        };
        
        $updateData = [
            'username' => $data['username'],
            'email' => $data['email'],
            'first_name' => $nullIfEmpty($data['first_name'] ?? null),
            'last_name' => $nullIfEmpty($data['last_name'] ?? null),
            'role' => $nullIfEmpty($data['role'] ?? 'user'),
            'is_active' => isset($data['is_active']) ? 1 : 0
        ];
        
        if (!empty($data['password'])) {
            $updateData['password_hash'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }
        
        db()->update('users', $updateData, 'id = ?', [$id]);
        
        return ['success' => true, 'message' => 'Benutzer erfolgreich aktualisiert.'];
    }
    
    /**
     * Benutzer löschen
     */
    public static function deleteUser($id) {
        // Verhindere Löschen des eigenen Accounts
        if ($id == $_SESSION['user_id']) {
            return ['success' => false, 'message' => 'Sie können sich nicht selbst löschen.'];
        }
        
        if (self::isSystemUser((int) $id)) {
            return ['success' => false, 'message' => 'System-Benutzer können nicht gelöscht werden.'];
        }
        
        db()->delete('users', 'id = ?', [$id]);
        
        return ['success' => true, 'message' => 'Benutzer erfolgreich gelöscht.'];
    }
    
    /** @var int|null Cache: Master-Benutzer-ID (0 = nicht gefunden) */
    private static $masterUserIdCache = null;

    public static function getMasterUserId(): ?int {
        if (self::$masterUserIdCache !== null) {
            return self::$masterUserIdCache > 0 ? self::$masterUserIdCache : null;
        }
        $row = db()->fetchOne(
            "SELECT id FROM users WHERE COALESCE(is_master, 0) = 1 OR username = ? LIMIT 1",
            [self::MASTER_USERNAME]
        );
        self::$masterUserIdCache = $row ? (int) $row['id'] : 0;
        return self::$masterUserIdCache > 0 ? self::$masterUserIdCache : null;
    }

    public static function isHiddenFromViewer(?int $userId): bool {
        if ($userId === null || $userId <= 0 || self::isMasterUser()) {
            return false;
        }
        $masterId = self::getMasterUserId();
        return $masterId !== null && (int) $userId === $masterId;
    }

    public static function excludeMasterUserSql(string $alias = 'u'): string {
        if (self::isMasterUser()) {
            return '';
        }
        $alias = preg_replace('/[^a-zA-Z0-9_]/', '', $alias) ?: 'u';
        return " AND COALESCE({$alias}.is_master, 0) = 0";
    }

    public static function getFilterUsers(bool $activeOnly = true): array {
        $sql = 'SELECT id, first_name, last_name, username FROM users WHERE 1=1';
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        if (!self::isMasterUser()) {
            $sql .= ' AND COALESCE(is_master, 0) = 0';
        }
        $sql .= ' ORDER BY last_name, first_name';
        return db()->fetchAll($sql);
    }

    public static function userDisplayName(?int $userId, ?string $firstName, ?string $lastName, bool $lastNameFirst = true): string {
        if (self::isHiddenFromViewer($userId)) {
            return '';
        }
        $first = trim((string) ($firstName ?? ''));
        $last = trim((string) ($lastName ?? ''));
        if ($lastNameFirst) {
            if ($last !== '' && $first !== '') {
                return $last . ', ' . $first;
            }
            return $last !== '' ? $last : $first;
        }
        return trim($first . ' ' . $last);
    }

    /**
     * Alle Benutzer holen
     */
    public static function getAllUsers() {
        return db()->fetchAll(
            "SELECT * FROM users WHERE COALESCE(is_master, 0) = 0 ORDER BY last_name, first_name"
        );
    }
    
    /**
     * Einzelnen Benutzer holen
     */
    public static function getUser($id) {
        return db()->fetchOne("SELECT * FROM users WHERE id = ?", [$id]);
    }
    
    /**
     * Zugriff prüfen
     */
    public static function requireLogin() {
        if (!self::isLoggedIn()) {
            header('Location: login.php');
            exit;
        }
        self::enforceModuleAccess();
    }
    
    /**
     * Admin-Zugriff prüfen
     */
    public static function requireAdmin() {
        self::requireLogin();
        if (!self::isAdmin()) {
            header('Location: index.php?error=no_permission');
            exit;
        }
    }
    
    /**
     * Manager-Zugriff prüfen
     */
    public static function requireManager() {
        self::requireLogin();
        if (!self::isManager()) {
            header('Location: index.php?error=no_permission');
            exit;
        }
    }
}

?>