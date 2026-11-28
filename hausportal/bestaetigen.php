<?php
require __DIR__ . '/../modules/hausverwaltung/public_boot.php';

$error = '';
$token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$done = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_pub_check();
        if ((string) ($_POST['password'] ?? '') !== (string) ($_POST['password2'] ?? '')) {
            throw new Exception('Die Passwörter stimmen nicht überein.');
        }
        $done = HvRegister::completeWithPassword($token, (string) ($_POST['password'] ?? ''));
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
$body = '<div class="card">';
if ($done) {
    $login = $done['role'] === 'professionist' ? '/professionist/login.php' : '/hausportal/login.php';
    $body .= '<p class="ok">Das Konto ist mit genau diesem Stammdatensatz verknüpft. Sie können sich jetzt anmelden.</p>';
    $body .= '<p><a class="btn" href="' . $login . '">Zur Anmeldung</a></p>';
} else {
    $reg = HvRegister::findByToken($token);
    if (!$reg) {
        $body .= '<p class="err">Der Link ist ungültig oder abgelaufen.</p>';
    } else {
        if ($error !== '') {
            $body .= '<p class="err">' . hv_pub_h($error) . '</p>';
        }
        $body .= '<p>Bitte ein eigenes Passwort setzen. Danach gilt der Zugang nur für Ihren Stammdatensatz.</p>';
        $body .= '<form method="post"><input type="hidden" name="csrf" value="' . hv_pub_h(hv_pub_csrf()) . '">';
        $body .= '<input type="hidden" name="token" value="' . hv_pub_h($token) . '">';
        $body .= '<label>Passwort</label><input type="password" name="password" required autocomplete="new-password">';
        $body .= '<label>Passwort wiederholen</label><input type="password" name="password2" required autocomplete="new-password">';
        $body .= '<button type="submit">Registrierung abschließen</button></form>';
    }
}
$body .= '</div>';
hv_pub_page('Registrierung bestätigen', 'Einmaliger Link', $body);
