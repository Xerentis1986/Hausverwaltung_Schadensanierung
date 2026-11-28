<?php
require __DIR__ . '/../modules/hausverwaltung/public_boot.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_pub_check();
        $login = Hv::portalLogin((string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''), 'professionist');
        if (!$login) {
            $error = 'Anmeldung fehlgeschlagen.';
        } else {
            Hv::rememberPortal($login);
            header('Location: /professionist/index.php');
            exit;
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
$body = '<div class="card"><p>Nur Ihre eigenen Anfragen. Getrennt vom Mieter- und Eigentümerportal.</p>';
if ($error !== '') {
    $body .= '<p class="err">' . hv_pub_h($error) . '</p>';
}
$body .= '<form method="post"><input type="hidden" name="csrf" value="' . hv_pub_h(hv_pub_csrf()) . '">';
$body .= '<label>Benutzername</label><input name="username" autocomplete="username" required>';
$body .= '<label>Passwort</label><input type="password" name="password" autocomplete="current-password" required>';
$body .= '<button type="submit">Anmelden</button></form>';
$body .= '<p><a href="/professionist/registrieren.php">Registrieren</a> · <a href="/hausportal/login.php">Kundenportal</a></p></div>';
hv_pub_page('Professionistenportal', 'Eigene Anfragen', $body);
