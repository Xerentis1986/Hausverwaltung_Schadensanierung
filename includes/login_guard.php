<?php
/**
 * Anmeldeschutz: Rate-Limit nach fehlgeschlagenen Versuchen, Hinweismail.
 */
declare(strict_types=1);

class LoginGuard
{
    public const MAX_FAILS = 8;
    public const WINDOW_MINUTES = 15;

    public static function tablesReady(): bool
    {
        try {
            return function_exists('db') && db()->tableExists('login_attempts');
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function clientKey(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return substr(hash('sha256', $ip . '|' . date('Y-m-d')), 0, 64);
    }

    public static function failThreshold(): int
    {
        $n = 5;
        try {
            if (class_exists('Settings')) {
                $n = max(3, min(20, (int) Settings::get('security_login_alert_threshold', '5')));
            }
        } catch (Throwable $e) {
            $n = 5;
        }
        return $n;
    }

    public static function isBlocked(string $username = ''): ?string
    {
        if (!self::tablesReady()) {
            return null;
        }
        try {
            $cut = date('Y-m-d H:i:s', time() - (self::WINDOW_MINUTES * 60));
            $row = db()->fetchOne(
                'SELECT COUNT(*) AS c FROM login_attempts
                 WHERE created_at >= ? AND client_key = ? AND success = 0',
                [$cut, self::clientKey()]
            );
            $count = (int) ($row['c'] ?? 0);
            if ($count >= self::MAX_FAILS) {
                return 'Zu viele fehlgeschlagene Anmeldeversuche. Bitte in ' . self::WINDOW_MINUTES . ' Minuten erneut versuchen.';
            }
        } catch (Throwable $e) {
            return null;
        }
        unset($username);
        return null;
    }

    public static function record(bool $success, string $username = ''): void
    {
        if (!self::tablesReady()) {
            return;
        }
        try {
            db()->insert('login_attempts', [
                'client_key' => self::clientKey(),
                'username' => substr(trim($username), 0, 100),
                'success' => $success ? 1 : 0,
            ]);
            if (!$success) {
                self::maybeAlert($username);
            }
            if ($success || mt_rand(1, 20) === 1) {
                $cut = date('Y-m-d H:i:s', time() - (86400 * 7));
                db()->query('DELETE FROM login_attempts WHERE created_at < ?', [$cut]);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    private static function maybeAlert(string $username): void
    {
        if (!function_exists('db') || !class_exists('Settings')) {
            return;
        }
        $cut = date('Y-m-d H:i:s', time() - (self::WINDOW_MINUTES * 60));
        $row = db()->fetchOne(
            'SELECT COUNT(*) AS c FROM login_attempts
             WHERE created_at >= ? AND client_key = ? AND success = 0',
            [$cut, self::clientKey()]
        );
        $count = (int) ($row['c'] ?? 0);
        $threshold = self::failThreshold();
        if ($count !== $threshold && $count !== self::MAX_FAILS) {
            return;
        }
        $to = trim((string) Settings::get('security_login_alert_email', ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $company = [];
            try {
                $company = Settings::getCompanyData();
            } catch (Throwable $e) {
                $company = [];
            }
            $to = trim((string) ($company['email'] ?? ''));
        }
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $mailer = dirname(__DIR__) . '/modules/crm_suite/crm_mailer.class.php';
        if (!is_file($mailer)) {
            return;
        }
        require_once $mailer;
        $subject = 'MasterDesk: wiederholte fehlgeschlagene Anmeldungen';
        $body = "Es gab {$count} fehlgeschlagene Anmeldeversuche in den letzten " . self::WINDOW_MINUTES . " Minuten.\n"
            . 'Benutzername (Angabe): ' . substr(trim($username), 0, 80) . "\n"
            . 'Zeit: ' . date('d.m.Y H:i') . "\n\n"
            . "Die IP-Adresse wird nicht in Klartext mitgeschickt. Zugangsdaten sind nicht enthalten.\n"
            . 'Eine Perimeter-Firewall bzw. WAF liegt im Verantwortungsbereich des Hosters.';
        try {
            if (class_exists('CrmMailer')) {
                CrmMailer::send($to, $subject, $body);
            }
        } catch (Throwable $e) {
            error_log('Login-Hinweismail konnte nicht gesendet werden.');
        }
    }
}
