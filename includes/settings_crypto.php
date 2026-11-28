<?php
/**
 * Verschlüsselung für Secrets in Settings (Graph, ähnliche Schlüssel).
 * Werte nie loggen. Schlüssel nur in company_settings.
 */
declare(strict_types=1);

require_once __DIR__ . '/../modules/settings/settings.class.php';

class SettingsCrypto
{
    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $key = self::key();
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Verschlüsselung fehlgeschlagen.');
        }
        return 'v1:' . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $stored): string
    {
        $stored = trim($stored);
        if ($stored === '') {
            return '';
        }
        if (strpos($stored, 'v1:') !== 0) {
            return $stored;
        }
        $raw = base64_decode(substr($stored, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? '' : $plain;
    }

    public static function isEncrypted(string $stored): bool
    {
        return strpos(trim($stored), 'v1:') === 0;
    }

    private static function key(): string
    {
        $hex = (string) Settings::get('settings_crypto_key', '');
        if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
            $hex = bin2hex(random_bytes(32));
            Settings::set('settings_crypto_key', $hex);
        }
        $bin = hex2bin($hex);
        return $bin !== false ? $bin : hash('sha256', 'settings-crypto', true);
    }
}
