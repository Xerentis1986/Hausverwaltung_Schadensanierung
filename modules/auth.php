<?php
/**
 * Authentifizierungs-Modul
 * CRM & ERP System
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../includes/license_check.php';
require_once __DIR__ . '/../db/database.php';
require_once __DIR__ . '/../includes/ui_icons.php';
require_once __DIR__ . '/../includes/project_field_permissions.php';
$crmSecurityHeaders = dirname(__DIR__) . '/includes/security_headers.php';
if (is_file($crmSecurityHeaders)) {
    require_once $crmSecurityHeaders;
}
$crmAppSecurity = dirname(__DIR__) . '/includes/app_security.php';
if (is_file($crmAppSecurity)) {
    require_once $crmAppSecurity;
}

class Auth {
    private const MASTER_USERNAME = 'Master';

    /**
     * Versteckter System-Benutzer mit uneingeschränktem Zugriff.
     */
    public static function masterUsername(): string
    {
        return self::MASTER_USERNAME;
    }

    public static function isMasterAccount($user): bool
    {
        if (!$user || !is_array($user)) {
            return false;
        }
        if (!empty($user['is_master'])) {
            return true;
        }
        return strcasecmp((string) ($user['username'] ?? ''), self::MASTER_USERNAME) === 0;
    }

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

    /**
     * Systemwartung, Wartungsfenster und Zwangsabmeldung: Master und Administratoren.
     */
    public static function canOperateSystemControl($user = null): bool
    {
        if ($user === null) {
            return self::isAdmin();
        }
        if (self::isMasterAccount($user)) {
            return true;
        }
        return strcasecmp((string) ($user['role'] ?? ''), 'admin') === 0;
    }

    /**
     * System-Benutzer (Master) – nicht in Benutzerliste, nicht löschbar.
     */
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
        $moduleDir = null;
        if (preg_match('~/modules/addons/([^/]+)/~', $normalized, $m)) {
            $moduleDir = (string) ($m[1] ?? '');
        } elseif (preg_match('~/modules/([^/]+)/~', $normalized, $m)) {
            $moduleDir = (string) ($m[1] ?? '');
            if ($moduleDir === 'addons') {
                return null;
            }
        }

        if ($moduleDir !== null && $moduleDir !== '') {
            $bootstrap = __DIR__ . '/../core/Module/ModuleManager.php';
            if (is_file($bootstrap)) {
                require_once $bootstrap;
                $key = ModuleManager::resolvePermissionKeyFromDirectory($moduleDir);
                if ($key !== null) {
                    return $key;
                }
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
                'labels' => 'labels',
                'pos' => 'pos',
                'mail' => 'mail',
                'inventur' => 'inventur',
                'preispflege' => 'preispflege',
                'assistant' => 'assistant',
                'suppliers' => 'suppliers',
                'purchase_orders' => 'purchase_orders',
                'help' => 'help',
                'settings' => 'administration',
                'users' => 'administration',
                'trash' => 'administration',
                'website' => 'website',
                'pool_shop' => 'website',
            ];

            return $moduleMap[$moduleDir] ?? null;
        }

        if (preg_match('~/(index|index_debug)\.php$~', $normalized)) {
            return 'dashboard';
        }

        return null;
    }

    /**
     * Field-App-Zugang pro Benutzer: default | field_app_only | full
     */
    public static function normalizeFieldAppAccess(?string $value): string {
        $value = strtolower(trim((string) $value));
        if (in_array($value, ['field_app_only', 'only', '1', 'yes'], true)) {
            return 'field_app_only';
        }
        if (in_array($value, ['full', 'crm', '0', 'no'], true)) {
            return 'full';
        }
        return 'default';
    }

    public static function fieldAppAccessLabels(): array {
        return [
            'default' => 'Standard (Rolle folgen)',
            'field_app_only' => 'Nur Field App',
            'full' => 'Voller CRM-Zugang',
        ];
    }

    /**
     * Field-App-only: Rollen-Einstellung und/oder Benutzer-Override.
     */
    public static function isFieldAppOnlyUser(array|false|null $user = null): bool {
        if ($user === false) {
            $user = null;
        }
        if (self::isMasterUser($user)) {
            return false;
        }
        if ($user === null) {
            $user = self::getCurrentUser();
        }
        if (!is_array($user) || $user === []) {
            return false;
        }
        $access = self::normalizeFieldAppAccess($user['field_app_access'] ?? 'default');
        if ($access === 'field_app_only') {
            return true;
        }
        if ($access === 'full') {
            return false;
        }
        require_once __DIR__ . '/settings/settings.class.php';
        return Settings::isRoleFieldAppOnly((string) ($user['role'] ?? ''));
    }

    public static function fieldAppAccessSummary(array|false|null $user): string {
        if (!is_array($user) || $user === []) {
            return '—';
        }
        $labels = self::fieldAppAccessLabels();
        $access = self::normalizeFieldAppAccess($user['field_app_access'] ?? 'default');
        if ($access !== 'default') {
            return $labels[$access] ?? $access;
        }
        require_once __DIR__ . '/settings/settings.class.php';
        $role = (string) ($user['role'] ?? '');
        if (Settings::isRoleFieldAppOnly($role)) {
            return 'Standard → Nur Field App (Rolle)';
        }
        return $labels['default'];
    }

    public static function getPostLoginRedirectPath(): string {
        if (self::isFieldAppOnlyUser()) {
            return 'modules/field_app/index.php';
        }
        return 'index.php';
    }

    private static function resolveAppRootPath(): string {
        $scriptName = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']) : '';
        if (preg_match('~^(.*?)/modules/[^/]+/.*$~', $scriptName, $m)) {
            return rtrim((string) ($m[1] ?? ''), '/') . '/';
        }
        if (preg_match('~^(.*?)/index(?:_debug)?\.php$~', $scriptName, $m)) {
            return rtrim((string) ($m[1] ?? ''), '/') . '/';
        }
        return '/';
    }

    private static function isFieldAppOnlyAllowedRequest(): bool {
        $scriptName = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']) : '';
        $patterns = [
            '~/modules/field_app/~',
            '~/modules/projects/montage_order_pdf\.php$~',
            '~/modules/projects/document_download\.php$~',
            '~/modules/users/profile\.php$~',
            '~/logout\.php$~',
            '~/login\.php$~',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $scriptName)) {
                return true;
            }
        }
        return false;
    }

    private static function enforceFieldAppOnlyAccess(): void {
        if (!self::isFieldAppOnlyUser()) {
            return;
        }
        if (self::isFieldAppOnlyAllowedRequest()) {
            return;
        }
        $target = self::resolveAppRootPath() . 'modules/field_app/index.php';
        header('Location: ' . $target);
        exit;
    }

    /**
     * Erzwingt modulweiten Zugriffsschutz basierend auf der Modulverwaltung.
     */
    private static function enforceModuleAccess() {
        if (self::isMasterUser()) {
            return;
        }

        self::enforceFieldAppOnlyAccess();

        $role = isset($_SESSION['role']) ? (string) $_SESSION['role'] : 'user';
        $moduleKey = self::getCurrentModulePermissionKey();
        if (!$moduleKey) {
            return;
        }

        require_once __DIR__ . '/../includes/ModuleRollout.php';
        if (!ModuleRollout::canAccess($moduleKey)) {
            self::denyModuleAccess($moduleKey);
        }

        require_once __DIR__ . '/settings/settings.class.php';
        $manager = __DIR__ . '/../core/Module/ModuleManager.php';
        if (is_file($manager)) {
            require_once $manager;
            if (ModuleManager::canAccessPermissionKey($moduleKey, $role)) {
                return;
            }
        } elseif (Settings::isModuleEnabledForRole($moduleKey, $role)) {
            return;
        }

        self::denyModuleAccess($moduleKey);
    }

    /**
     * Zusatzmodule: ohne Lizenz/Trial auf die Kaufseite umleiten.
     */
    private static function enforceLicensedModule(): void
    {
        require_once __DIR__ . '/../includes/License.php';
        $moduleKey = License::catalogKeyFromRequest();
        if ($moduleKey === null) {
            return;
        }
        License::enforceModule($moduleKey);
    }

    /**
     * Modulzugriff verweigern (Rollout oder Modulrechte).
     */
    private static function denyModuleAccess(string $moduleKey): void
    {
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
    public static function getCurrentUser(): ?array {
        if (!self::isLoggedIn()) {
            return null;
        }
        $user = db()->fetchOne("SELECT * FROM users WHERE id = ?", [$_SESSION['user_id']]);
        return is_array($user) ? $user : null;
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
            $_SESSION['helix_greet'] = 1;
            $_SESSION['login_at'] = time();

            db()->update('users', ['last_login' => date('Y-m-d H:i:s')], 'id = ?', [$user['id']]);

            self::trackActivity('login_demo', ['status' => 'ok', 'username' => (string) ($user['username'] ?? 'demo')]);
            if (self::isAdmin() || self::isMasterUser($user)) {
                $_SESSION['md_update_check_now'] = 1;
                unset($_SESSION['updateinfo_dismissed_target']);
            }
            return ['success' => true, 'user' => $user];
        }

        setDatabaseMode('live');
        $user = db()->fetchOne(
            "SELECT * FROM users WHERE (username = ? OR email = ?) AND is_active = 1",
            [$username, $username]
        );
        
        if (!$user) {
            if (class_exists('LoginGuard')) {
                LoginGuard::record(false, substr(trim((string) $username), 0, 100));
            }
            self::trackActivity('login_failed', [
                'status' => 'fail',
                'username' => substr(trim((string) $username), 0, 100),
                'details' => ['reason' => 'not_found'],
            ]);
            return ['success' => false, 'message' => 'Benutzer nicht gefunden oder inaktiv.'];
        }
        
        $guardFile = dirname(__DIR__) . '/includes/login_guard.php';
        if (is_file($guardFile)) {
            require_once $guardFile;
        }
        if (class_exists('LoginGuard')) {
            $blocked = LoginGuard::isBlocked((string) $username);
            if ($blocked !== null) {
                return ['success' => false, 'message' => $blocked];
            }
        }

        if (!password_verify($password, $user['password_hash'])) {
            if (class_exists('LoginGuard')) {
                LoginGuard::record(false, (string) ($user['username'] ?? $username));
            }
            self::trackActivity('login_failed', [
                'status' => 'fail',
                'username' => (string) ($user['username'] ?? $username),
                'user_id' => (int) ($user['id'] ?? 0) ?: null,
                'details' => ['reason' => 'bad_password'],
            ]);
            return ['success' => false, 'message' => 'Falsches Passwort.'];
        }

        if (class_exists('SystemControl')) {
            $blockedMaint = SystemControl::blockLoginIfMaintenance($user);
            if ($blockedMaint !== null) {
                return ['success' => false, 'message' => $blockedMaint];
            }
        }

        if (class_exists('AppSecurity') && AppSecurity::shouldBlockAdminUser($user)) {
            return ['success' => false, 'message' => AppSecurity::adminIpBlockedMessage()];
        }

        $mfaFile = dirname(__DIR__) . '/includes/mfa.php';
        if (is_file($mfaFile)) {
            require_once $mfaFile;
        }
        if (class_exists('Mfa') && Mfa::tablesReady() && Mfa::isEnabledForUser($user)) {
            $_SESSION['mfa_pending_user_id'] = (int) $user['id'];
            $_SESSION['mfa_pending_at'] = time();
            unset($_SESSION['user_id'], $_SESSION['mfa_setup_required']);
            return [
                'success' => false,
                'mfa_required' => true,
                'message' => 'Bitte den Code aus der Authenticator-App oder einen Backup-Code eingeben.',
            ];
        }

        if (class_exists('LoginGuard')) {
            LoginGuard::record(true, (string) ($user['username'] ?? $username));
        }
        return self::finalizeLoginSession($user, self::isMasterAccount($user));
    }

    /**
     * TOTP/Backup-Code nach Passwortschritt.
     * @return array{success:bool,message?:string,user?:array,mfa_required?:bool}
     */
    public static function completeMfaLogin($code)
    {
        $pendingId = (int) ($_SESSION['mfa_pending_user_id'] ?? 0);
        $pendingAt = (int) ($_SESSION['mfa_pending_at'] ?? 0);
        if ($pendingId <= 0 || $pendingAt <= 0 || (time() - $pendingAt) > 300) {
            unset($_SESSION['mfa_pending_user_id'], $_SESSION['mfa_pending_at']);
            return ['success' => false, 'message' => 'Die MFA-Sitzung ist abgelaufen. Bitte erneut anmelden.'];
        }
        $mfaFile = dirname(__DIR__) . '/includes/mfa.php';
        if (is_file($mfaFile)) {
            require_once $mfaFile;
        }
        $user = db()->fetchOne('SELECT * FROM users WHERE id = ?', [$pendingId]);
        if (!$user || (empty($user['is_active']) && !self::isMasterAccount($user))) {
            return ['success' => false, 'message' => 'Benutzer nicht gefunden oder inaktiv.'];
        }
        if (!class_exists('Mfa') || !Mfa::verifyUserLogin($user, (string) $code)) {
            return ['success' => false, 'mfa_required' => true, 'message' => 'Code ungültig. Authenticator oder Backup-Code prüfen.'];
        }
        unset($_SESSION['mfa_pending_user_id'], $_SESSION['mfa_pending_at']);
        if (class_exists('SystemControl')) {
            $blocked = SystemControl::blockLoginIfMaintenance($user);
            if ($blocked !== null) {
                return ['success' => false, 'message' => $blocked];
            }
        }
        if (class_exists('AppSecurity') && AppSecurity::shouldBlockAdminUser($user)) {
            unset($_SESSION['mfa_pending_user_id'], $_SESSION['mfa_pending_at']);
            return ['success' => false, 'message' => AppSecurity::adminIpBlockedMessage()];
        }
        $guardFile = dirname(__DIR__) . '/includes/login_guard.php';
        if (is_file($guardFile)) {
            require_once $guardFile;
        }
        if (class_exists('LoginGuard')) {
            LoginGuard::record(true, (string) ($user['username'] ?? ''));
        }
        return self::finalizeLoginSession($user, self::isMasterAccount($user));
    }

    /**
     * @param array<string,mixed> $user
     * @return array{success:bool,user:array}
     */
    private static function finalizeLoginSession(array $user, $isMaster)
    {
        $isMaster = (bool) $isMaster;
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $isMaster ? 'admin' : $user['role'];
        if (!isset($_SESSION['data_mode']) || $_SESSION['data_mode'] !== 'demo') {
            $_SESSION['data_mode'] = 'live';
            $_SESSION['is_demo'] = 0;
        }
        $_SESSION['is_master'] = $isMaster ? 1 : 0;
        $_SESSION['helix_greet'] = 1;
        $_SESSION['login_at'] = time();
        $_SESSION['last_activity'] = time();
        unset($_SESSION['mfa_pending_user_id'], $_SESSION['mfa_pending_at']);

        $mfaFile = dirname(__DIR__) . '/includes/mfa.php';
        if (is_file($mfaFile)) {
            require_once $mfaFile;
        }
        if (class_exists('Mfa') && Mfa::tablesReady() && Mfa::mustEnroll($user)) {
            $_SESSION['mfa_setup_required'] = 1;
        } else {
            unset($_SESSION['mfa_setup_required']);
        }

        $loginStamp = date('Y-m-d H:i:s');
        $loginTouch = ['last_login' => $loginStamp];
        if (db()->columnExists('users', 'last_seen')) {
            $loginTouch['last_seen'] = $loginStamp;
        }
        db()->update('users', $loginTouch, 'id = ?', [$user['id']]);

        self::trackActivity('login', ['status' => 'ok']);
        if (self::isAdmin() || $isMaster) {
            $_SESSION['md_update_check_now'] = 1;
            unset($_SESSION['updateinfo_dismissed_target']);
        }
        return ['success' => true, 'user' => $user];
    }

    /**
     * Session aus User-Datensatz (Mobile App / API-Token).
     */
    public static function establishSessionFromUser(array $user): void {
        $_SESSION['user_id'] = (int) ($user['id'] ?? 0);
        $_SESSION['username'] = (string) ($user['username'] ?? '');
        $_SESSION['role'] = (string) ($user['role'] ?? 'user');
        $_SESSION['data_mode'] = 'live';
        $_SESSION['is_demo'] = 0;
        $_SESSION['is_master'] = self::isMasterUser($user) ? 1 : 0;
        $_SESSION['login_at'] = time();
        self::trackActivity('login_api', ['status' => 'ok']);
    }
    
    /**
     * Logout-Funktion
     */
    public static function logout() {
        self::trackActivity('logout', ['status' => 'ok']);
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

        if (class_exists('AppSecurity')) {
            $pwCheck = AppSecurity::validatePassword($newPassword);
            if (empty($pwCheck['ok'])) {
                return ['success' => false, 'message' => (string) ($pwCheck['message'] ?? 'Passwort entspricht nicht den Regeln.')];
            }
        } elseif (strlen($newPassword) < 6) {
            return ['success' => false, 'message' => 'Neues Passwort: mindestens 6 Zeichen.'];
        }
        
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        db()->update('users', ['password_hash' => $newHash], 'id = ?', [$userId]);
        
        return ['success' => true, 'message' => 'Passwort erfolgreich geändert.'];
    }

    /**
     * Eigenes Profil aktualisieren (Name, E-Mail, optional Passwort).
     *
     * @param array<string,mixed> $data
     * @return array{success:bool,message:string}
     */
    public static function updateOwnProfile(array $data) {
        if (!self::isLoggedIn()) {
            return ['success' => false, 'message' => 'Nicht angemeldet.'];
        }

        $userId = (int) $_SESSION['user_id'];
        $user = self::getUser($userId);
        if (!$user) {
            return ['success' => false, 'message' => 'Benutzer nicht gefunden.'];
        }

        $email = trim((string) ($data['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Bitte eine gültige E-Mail angeben.'];
        }

        $duplicate = db()->fetchOne(
            'SELECT id FROM users WHERE email = ? AND id <> ?',
            [$email, $userId]
        );
        if ($duplicate) {
            return ['success' => false, 'message' => 'Diese E-Mail ist bereits vergeben.'];
        }

        $newPassword = (string) ($data['new_password'] ?? '');
        if ($newPassword !== '') {
            if (class_exists('AppSecurity')) {
                $pwCheck = AppSecurity::validatePassword($newPassword);
                if (empty($pwCheck['ok'])) {
                    return ['success' => false, 'message' => (string) ($pwCheck['message'] ?? 'Passwort entspricht nicht den Regeln.')];
                }
            } elseif (strlen($newPassword) < 6) {
                return ['success' => false, 'message' => 'Neues Passwort: mindestens 6 Zeichen.'];
            }
            if ($newPassword !== (string) ($data['new_password_confirm'] ?? '')) {
                return ['success' => false, 'message' => 'Passwort-Bestätigung stimmt nicht überein.'];
            }
            $pwResult = self::changePassword($userId, (string) ($data['current_password'] ?? ''), $newPassword);
            if (!$pwResult['success']) {
                return $pwResult;
            }
        }

        $update = [
            'email' => $email,
            'first_name' => trim((string) ($data['first_name'] ?? '')) ?: null,
            'last_name' => trim((string) ($data['last_name'] ?? '')) ?: null,
        ];
        if (db()->columnExists('users', 'job_position')) {
            $update['job_position'] = trim((string) ($data['job_position'] ?? '')) ?: null;
        }
        if (db()->columnExists('users', 'phone')) {
            $update['phone'] = trim((string) ($data['phone'] ?? '')) ?: null;
        }
        if (db()->columnExists('users', 'mobile')) {
            $update['mobile'] = trim((string) ($data['mobile'] ?? '')) ?: null;
        }
        db()->update('users', $update, 'id = ?', [$userId]);

        $msg = 'Profil gespeichert.';
        if ($newPassword !== '') {
            $msg .= ' Passwort wurde geändert.';
        }
        return ['success' => true, 'message' => $msg];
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

        $password = (string) ($data['password'] ?? '');
        if (class_exists('AppSecurity')) {
            $pwCheck = AppSecurity::validatePassword($password);
            if (empty($pwCheck['ok'])) {
                return ['success' => false, 'message' => (string) ($pwCheck['message'] ?? 'Passwort entspricht nicht den Regeln.')];
            }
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
            'is_active' => isset($data['is_active']) ? 1 : 0,
        ];
        if (db()->columnExists('users', 'job_position')) {
            $userData['job_position'] = $nullIfEmpty(trim((string) ($data['job_position'] ?? '')));
        }
        if (db()->columnExists('users', 'phone')) {
            $userData['phone'] = $nullIfEmpty(trim((string) ($data['phone'] ?? '')));
        }
        if (db()->columnExists('users', 'mobile')) {
            $userData['mobile'] = $nullIfEmpty(trim((string) ($data['mobile'] ?? '')));
        }
        if (db()->columnExists('users', 'field_app_access')) {
            $userData['field_app_access'] = self::normalizeFieldAppAccess($data['field_app_access'] ?? 'default');
        }
        if (db()->columnExists('users', 'mfa_required')) {
            $userData['mfa_required'] = !empty($data['mfa_required']) ? 1 : 0;
        }
        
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
            'is_active' => isset($data['is_active']) ? 1 : 0,
        ];
        if (db()->columnExists('users', 'job_position')) {
            $updateData['job_position'] = $nullIfEmpty(trim((string) ($data['job_position'] ?? '')));
        }
        if (db()->columnExists('users', 'phone')) {
            $updateData['phone'] = $nullIfEmpty(trim((string) ($data['phone'] ?? '')));
        }
        if (db()->columnExists('users', 'mobile')) {
            $updateData['mobile'] = $nullIfEmpty(trim((string) ($data['mobile'] ?? '')));
        }
        if (db()->columnExists('users', 'field_app_access')) {
            $updateData['field_app_access'] = self::normalizeFieldAppAccess($data['field_app_access'] ?? 'default');
        }
        if (db()->columnExists('users', 'mfa_required')) {
            $updateData['mfa_required'] = !empty($data['mfa_required']) ? 1 : 0;
        }
        
        if (!empty($data['password'])) {
            if (class_exists('AppSecurity')) {
                $pwCheck = AppSecurity::validatePassword((string) $data['password']);
                if (empty($pwCheck['ok'])) {
                    return ['success' => false, 'message' => (string) ($pwCheck['message'] ?? 'Passwort entspricht nicht den Regeln.')];
                }
            }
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

    /**
     * ID des versteckten Master-Systembenutzers.
     */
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

    /**
     * Master-Benutzer für den aktuellen Viewer ausblenden?
     */
    public static function isHiddenFromViewer(?int $userId): bool {
        if ($userId === null || $userId <= 0 || self::isMasterUser()) {
            return false;
        }
        $masterId = self::getMasterUserId();
        return $masterId !== null && (int) $userId === $masterId;
    }

    /**
     * SQL-Fragment: Master-Benutzer in Joins/Listen für Nicht-Master ausblenden.
     */
    public static function excludeMasterUserSql(string $alias = 'u'): string {
        if (self::isMasterUser()) {
            return '';
        }
        $alias = preg_replace('/[^a-zA-Z0-9_]/', '', $alias) ?: 'u';
        return " AND COALESCE({$alias}.is_master, 0) = 0";
    }

    /**
     * Aktive Benutzer für Filter und Dropdowns (Master nur für Master sichtbar).
     */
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

    /**
     * Anzeigename eines Benutzers; leer wenn Master für Nicht-Master-Viewer.
     */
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
    public static function getAllUsers(?string $orderSql = null) {
        $order = ($orderSql !== null && $orderSql !== '') ? $orderSql : 'last_name, first_name';
        return db()->fetchAll(
            "SELECT * FROM users WHERE COALESCE(is_master, 0) = 0 ORDER BY {$order}"
        );
    }
    
    /**
     * Einzelnen Benutzer holen
     */
    public static function getUser($id) {
        return db()->fetchOne("SELECT * FROM users WHERE id = ?", [$id]);
    }
    
    /**
     * Login-URL im App-Root (nicht relativ zum aktuellen Modulordner).
     */
    private static function loginLocation(): string
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (preg_match('#^(.*?)/modules/#', $script, $m)) {
            return preg_replace('#/+#', '/', $m[1] . '/login.php') ?: '/login.php';
        }
        if (basename($script) === 'login.php') {
            return 'login.php';
        }
        $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
        if ($dir === '' || $dir === '/' || $dir === '.') {
            return '/login.php';
        }
        return preg_replace('#/+#', '/', $dir . '/login.php') ?: '/login.php';
    }

    /**
     * Zugriff prüfen
     */
    public static function requireLogin() {
        if (!self::isLoggedIn()) {
            $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            $base = basename($script);
            $wantsJson = (substr($base, -8) === '_api.php')
                || stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
                || stripos((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''), 'application/json') !== false;
            if ($wantsJson) {
                http_response_code(401);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode([
                    'ok' => false,
                    'status' => 'login_required',
                    'message' => 'Sitzung abgelaufen. Bitte neu anmelden.',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $loginQs = (isset($_GET['demo']) && (string) $_GET['demo'] !== '' && (string) $_GET['demo'] !== '0')
                ? '?demo=1'
                : '';
            header('Location: ' . self::loginLocation() . $loginQs);
            exit;
        }
        if (class_exists('AppSecurity')) {
            AppSecurity::enforceSessionTimeout();
            AppSecurity::enforceAdminIp();
        }
        self::trackActivityRequest();
        if (empty($_SESSION['login_at'])) {
            $_SESSION['login_at'] = time();
        }
        if (class_exists('SystemControl')) {
            SystemControl::boot();
            SystemControl::enforceAccess();
        }
        if (!empty($_SESSION['mfa_setup_required'])) {
            $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            $base = basename($script);
            $allowed = ['profile.php', 'logout.php', 'heartbeat.php', 'client_error.php', 'forced_logout.php'];
            if (!in_array($base, $allowed, true)) {
                $root = preg_match('#^(.*?)/modules/#', $script, $m)
                    ? $m[1]
                    : rtrim(str_replace('\\', '/', dirname($script)), '/');
                header('Location: ' . preg_replace('#/+#', '/', $root . '/modules/users/profile.php') . '?mfa=1');
                exit;
            }
        }
        self::enforceModuleAccess();
        self::enforceLicensedModule();
    }

    private static function activityClassFile(): string
    {
        return __DIR__ . '/users/user_activity.class.php';
    }

    /** @param array<string,mixed> $override */
    private static function trackActivity(string $event, array $override = []): void
    {
        try {
            $file = self::activityClassFile();
            if (!is_file($file)) {
                return;
            }
            require_once $file;
            UserActivity::logEvent($event, $override);
        } catch (Throwable $e) {
            error_log('Auth trackActivity: ' . $e->getMessage());
        }
    }

    private static function trackActivityRequest(): void
    {
        try {
            $file = self::activityClassFile();
            if (!is_file($file)) {
                return;
            }
            require_once $file;
            UserActivity::logCurrentRequest();
        } catch (Throwable $e) {
            error_log('Auth trackActivityRequest: ' . $e->getMessage());
        }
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

$systemControlFile = dirname(__DIR__) . '/includes/system_control.php';
if (is_file($systemControlFile)) {
    require_once $systemControlFile;
    if (class_exists('SystemControl')) {
        SystemControl::installHandlers();
    }
}
