<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../auth.php';

/**
 * Token-Authentifizierung für die MasterDesk Mobile App.
 */
class MobileAuth {

    private const TOKEN_BYTES = 32;
    private const DEFAULT_TTL_DAYS = 30;

    public static function tablesEnabled(): bool {
        return db()->tableExists('mobile_api_tokens');
    }

    public static function hashToken(string $plainToken): string {
        return hash('sha256', $plainToken);
    }

    /**
     * @return array{token:string,expires_at:string}
     */
    public static function createToken(int $userId, array $device = []): array {
        if (!self::tablesEnabled()) {
            throw new RuntimeException('Mobile-API nicht initialisiert. Bitte Datenbank aktualisieren (2.59.0).');
        }
        if ($userId <= 0) {
            throw new InvalidArgumentException('Ungültige Benutzer-ID.');
        }

        $plain = bin2hex(random_bytes(self::TOKEN_BYTES));
        $hash = self::hashToken($plain);
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . self::DEFAULT_TTL_DAYS . ' days'));

        db()->insert('mobile_api_tokens', [
            'user_id' => $userId,
            'token_hash' => $hash,
            'device_id' => trim((string) ($device['device_id'] ?? '')) ?: null,
            'device_name' => trim((string) ($device['device_name'] ?? '')) ?: null,
            'app_version' => trim((string) ($device['app_version'] ?? '')) ?: null,
            'expires_at' => $expiresAt,
            'last_used_at' => date('Y-m-d H:i:s'),
        ]);

        return ['token' => $plain, 'expires_at' => $expiresAt];
    }

    public static function revokeToken(string $plainToken): void {
        if (!self::tablesEnabled() || $plainToken === '') {
            return;
        }
        db()->update(
            'mobile_api_tokens',
            ['revoked_at' => date('Y-m-d H:i:s')],
            'token_hash = ? AND revoked_at IS NULL',
            [self::hashToken($plainToken)]
        );
    }

    public static function revokeAllForUser(int $userId): void {
        if (!self::tablesEnabled() || $userId <= 0) {
            return;
        }
        db()->update(
            'mobile_api_tokens',
            ['revoked_at' => date('Y-m-d H:i:s')],
            'user_id = ? AND revoked_at IS NULL',
            [$userId]
        );
    }

    public static function extractBearerToken(): ?string {
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($header === '' && function_exists('getallheaders')) {
            $headers = getallheaders();
            foreach ($headers as $key => $value) {
                if (strcasecmp((string) $key, 'Authorization') === 0) {
                    $header = (string) $value;
                    break;
                }
            }
        }
        if (preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $header, $m)) {
            return (string) $m[1];
        }
        $queryToken = trim((string) ($_GET['token'] ?? ''));
        return $queryToken !== '' ? $queryToken : null;
    }

    /**
     * @return array<string,mixed>|null Vollständiger User-Datensatz
     */
    public static function authenticateBearer(?string $plainToken = null): ?array {
        if (!self::tablesEnabled()) {
            return null;
        }
        $plainToken = $plainToken ?? self::extractBearerToken();
        if ($plainToken === null || $plainToken === '') {
            return null;
        }

        $row = db()->fetchOne(
            "SELECT t.*, u.*
             FROM mobile_api_tokens t
             INNER JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ?
               AND t.revoked_at IS NULL
               AND t.expires_at > NOW()
               AND u.is_active = 1
             LIMIT 1",
            [self::hashToken($plainToken)]
        );
        if (!$row) {
            return null;
        }

        db()->update(
            'mobile_api_tokens',
            ['last_used_at' => date('Y-m-d H:i:s')],
            'id = ?',
            [(int) $row['id']]
        );

        return $row;
    }

    /**
     * Session für WebView-Brücke und Field-API-Proxy setzen.
     */
    public static function bindSessionFromUser(array $user): void {
        Auth::establishSessionFromUser($user);
    }

    public static function sendCorsHeaders(): void {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Device-Id, X-App-Version');
        header('Access-Control-Max-Age: 86400');
    }
}
