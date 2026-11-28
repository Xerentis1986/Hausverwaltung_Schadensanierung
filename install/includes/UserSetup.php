<?php
/**
 * Administrator anlegen / aktualisieren
 */

class UserSetup
{
    public static function createOrUpdateAdmin(array $data): array
    {
        require_once CRM_ROOT . '/db/database.php';
        Database::resetInstance();
        require_once CRM_ROOT . '/modules/auth.php';

        $username = trim($data['username'] ?? '');
        $email = trim($data['email'] ?? '');
        $password = (string) ($data['password'] ?? '');
        $firstName = trim($data['first_name'] ?? 'Administrator');
        $lastName = trim($data['last_name'] ?? '');

        if ($username === '' || $email === '' || $password === '') {
            return ['success' => false, 'message' => 'Benutzername, E-Mail und Passwort sind erforderlich.'];
        }

        if (strlen($password) < 8) {
            return ['success' => false, 'message' => 'Passwort muss mindestens 8 Zeichen haben.'];
        }

        $existing = db()->fetchOne(
            'SELECT id FROM users WHERE username = ? OR email = ?',
            [$username, $email]
        );

        if ($existing) {
            db()->update('users', [
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'first_name' => $firstName,
                'last_name' => $lastName,
                'role' => 'admin',
                'is_active' => 1,
            ], 'id = ?', [$existing['id']]);

            return [
                'success' => true,
                'message' => 'Administrator aktualisiert.',
                'user_id' => (int) $existing['id'],
            ];
        }

        $result = Auth::createUser([
            'username' => $username,
            'email' => $email,
            'password' => $password,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'role' => 'admin',
            'is_active' => 1,
        ]);

        if (!$result['success']) {
            return $result;
        }

        db()->update('users', ['role' => 'admin'], 'id = ?', [$result['user_id']]);

        return $result;
    }
}
