<?php
declare(strict_types=1);

/**
 * MasterDesk Pro – Mobile REST API v1
 *
 * Endpoints (action-Parameter):
 *   POST login, logout
 *   GET  me, modules, sync, sync_delta
 *   *    field (Field-App-API-Proxy, api=...)
 *   *    erp (ERP-Module: entity=...&verb=list|get|save)
 */

if (!ob_get_level()) {
    ob_start();
}

ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../modules/settings/settings.class.php';
require_once __DIR__ . '/../../modules/mobile/mobile_auth.class.php';
require_once __DIR__ . '/../../modules/mobile/mobile_sync.class.php';
require_once __DIR__ . '/../../modules/mobile/mobile_modules.class.php';
require_once __DIR__ . '/../../modules/mobile/mobile_erp_api.class.php';

initDatabase();

MobileAuth::sendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$action = strtolower(trim((string) ($_GET['action'] ?? $_POST['action'] ?? '')));

function mobileJsonResponse(array $payload, int $code = 200): void {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function mobileUserPayload(array $user): array {
    return [
        'id' => (int) ($user['id'] ?? 0),
        'username' => (string) ($user['username'] ?? ''),
        'first_name' => (string) ($user['first_name'] ?? ''),
        'last_name' => (string) ($user['last_name'] ?? ''),
        'role' => (string) ($user['role'] ?? ''),
        'email' => (string) ($user['email'] ?? ''),
        'field_app_access' => (string) ($user['field_app_access'] ?? 'default'),
    ];
}

function mobileIsFieldAppOnly(array $user): bool {
    $access = (string) ($user['field_app_access'] ?? 'default');
    if ($access === 'field_app_only') {
        return true;
    }
    if ($access === 'full') {
        return false;
    }
    $role = (string) ($user['role'] ?? '');
    return Settings::isRoleFieldAppOnly($role);
}

try {
    if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body)) {
            $body = $_POST;
        }
        $username = trim((string) ($body['username'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        if ($username === '' || $password === '') {
            mobileJsonResponse(['success' => false, 'message' => 'Benutzername und Passwort erforderlich.'], 400);
        }

        $result = Auth::login($username, $password);
        if (empty($result['success'])) {
            mobileJsonResponse(['success' => false, 'message' => $result['message'] ?? 'Login fehlgeschlagen.'], 401);
        }

        $user = $result['user'];
        $tokenData = MobileAuth::createToken((int) $user['id'], [
            'device_id' => (string) ($body['device_id'] ?? $_SERVER['HTTP_X_DEVICE_ID'] ?? ''),
            'device_name' => (string) ($body['device_name'] ?? ''),
            'app_version' => (string) ($body['app_version'] ?? $_SERVER['HTTP_X_APP_VERSION'] ?? ''),
        ]);

        $fieldOnly = mobileIsFieldAppOnly($user);
        $modules = MobileModules::getAvailableModules((string) $user['role'], $fieldOnly, $user);
        $company = Settings::getCompanyData();

        mobileJsonResponse([
            'success' => true,
            'token' => $tokenData['token'],
            'expires_at' => $tokenData['expires_at'],
            'user' => mobileUserPayload($user),
            'field_app_only' => $fieldOnly,
            'modules' => $modules,
            'company' => [
                'name' => (string) ($company['name'] ?? ''),
                'logo' => (string) ($company['logo'] ?? ''),
            ],
            'sync' => MobileSync::bootstrap((int) $user['id'], (string) $user['role']),
        ]);
    }

    if ($action === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = MobileAuth::extractBearerToken();
        if ($token) {
            MobileAuth::revokeToken($token);
        }
        mobileJsonResponse(['success' => true]);
    }

    $user = MobileAuth::authenticateBearer();
    if (!$user) {
        mobileJsonResponse(['success' => false, 'message' => 'Nicht autorisiert. Bitte erneut anmelden.'], 401);
    }

    // Session für Modulrechte / Rollout / Master-Checks (wie field-Action)
    MobileAuth::bindSessionFromUser($user);

    $userId = (int) ($user['id'] ?? 0);
    $role = (string) ($user['role'] ?? 'user');
    $fieldOnly = mobileIsFieldAppOnly($user);

    if ($action === 'me') {
        mobileJsonResponse([
            'success' => true,
            'user' => mobileUserPayload($user),
            'field_app_only' => $fieldOnly,
            'server_time' => MobileSync::serverTime(),
        ]);
    }

    if ($action === 'modules') {
        mobileJsonResponse([
            'success' => true,
            'modules' => MobileModules::getAvailableModules($role, $fieldOnly, $user),
        ]);
    }

    if ($action === 'sync') {
        mobileJsonResponse([
            'success' => true,
            'data' => MobileSync::bootstrap($userId, $role),
        ]);
    }

    if ($action === 'sync_delta') {
        $since = (string) ($_GET['since'] ?? '');
        mobileJsonResponse([
            'success' => true,
            'data' => MobileSync::delta($userId, $role, $since !== '' ? $since : null),
        ]);
    }

    if ($action === 'field') {
        MobileAuth::bindSessionFromUser($user);
        $_GET['api'] = (string) ($_GET['api'] ?? $_POST['api'] ?? '');
        ob_start();
        include __DIR__ . '/../../modules/field_app/field_api.php';
        exit;
    }

    if ($action === 'erp') {
        $entity = (string) ($_GET['entity'] ?? $_POST['entity'] ?? '');
        $verb = (string) ($_GET['verb'] ?? $_POST['verb'] ?? 'list');
        $params = array_merge($_GET, $_POST);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = json_decode((string) file_get_contents('php://input'), true);
            if (is_array($body)) {
                $params = array_merge($params, $body);
            }
        }
        $data = MobileErpApi::handle($entity, $verb, $userId, $role, $params);
        mobileJsonResponse(['success' => true, 'data' => $data]);
    }

    mobileJsonResponse(['success' => false, 'message' => 'Unbekannte Aktion: ' . $action], 404);
} catch (Throwable $e) {
    mobileJsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
}
