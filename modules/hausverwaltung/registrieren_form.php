<?php
require_once __DIR__ . '/public_boot.php';

$preset = $hvRegDefault ?? 'mieter';
if (!in_array($preset, ['mieter', 'eigentuemer', 'professionist'], true)) {
    $preset = 'mieter';
}
$error = '';
$info = '';
$similars = [];
$showFull = false;
$posted = [
    'role' => (string) ($_POST['role'] ?? $preset),
    'first_name' => (string) ($_POST['first_name'] ?? ''),
    'last_name' => (string) ($_POST['last_name'] ?? ''),
    'email' => (string) ($_POST['email'] ?? ''),
    'phone' => (string) ($_POST['phone'] ?? ''),
    'company_name' => (string) ($_POST['company_name'] ?? ''),
    'trade' => (string) ($_POST['trade'] ?? ''),
    'unit_id' => (string) ($_POST['unit_id'] ?? ''),
    'weg_id' => (string) ($_POST['weg_id'] ?? ''),
    'reason' => (string) ($_POST['reason'] ?? ''),
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_pub_check();
        if (($_POST['step'] ?? '') === 'full') {
            HvRegister::submitManual($_POST);
            $info = 'Die Angaben liegen der Verwaltung zur Prüfung vor. Vor der Freigabe ist keine Anmeldung möglich.';
            $showFull = false;
        } else {
            $result = HvRegister::check($posted['role'], $posted['first_name'], $posted['last_name'], $posted['email']);
            $info = (string) ($result['message'] ?? '');
            $similars = $result['similars'] ?? [];
            $showFull = ($result['outcome'] ?? '') === 'full';
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
        $showFull = (($_POST['step'] ?? '') === 'full');
    }
}

$tops = Hv::customersOf('top');
$wegs = Hv::customersOf('weg');
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
$body = '<div class="card">';
if ($error !== '') {
    $body .= '<p class="err">' . hv_pub_h($error) . '</p>';
}
if ($info !== '') {
    $body .= '<p class="ok">' . hv_pub_h($info) . '</p>';
}
if ($similars) {
    $body .= '<p>Ähnliche Personen derselben Rolle. Das ist nur ein Hinweis, kein Zugriff und keine Übernahme.</p><ul class="plain">';
    foreach ($similars as $similar) {
        $body .= '<li>' . hv_pub_h($similar['display']);
        if (($similar['place'] ?? '') !== '') {
            $body .= ' · ' . hv_pub_h($similar['place']);
        }
        $body .= '</li>';
    }
    $body .= '</ul>';
}
$body .= '<form method="post"><input type="hidden" name="csrf" value="' . hv_pub_h(hv_pub_csrf()) . '">';
$body .= '<input type="hidden" name="step" value="' . ($showFull ? 'full' : 'check') . '">';
$body .= '<label>Rolle</label><select name="role">';
foreach (['mieter' => 'Mieter', 'eigentuemer' => 'Eigentümer', 'professionist' => 'Professionist'] as $key => $label) {
    $body .= '<option value="' . $key . '"' . ($posted['role'] === $key ? ' selected' : '') . '>' . hv_pub_h($label) . '</option>';
}
$body .= '</select><label>Vorname</label><input name="first_name" required value="' . hv_pub_h($posted['first_name']) . '">';
$body .= '<label>Nachname</label><input name="last_name" required value="' . hv_pub_h($posted['last_name']) . '">';
$body .= '<label>E-Mail</label><input type="email" name="email" required value="' . hv_pub_h($posted['email']) . '">';
if ($showFull) {
    $body .= '<label>Telefon</label><input name="phone" required value="' . hv_pub_h($posted['phone']) . '">';
    $body .= '<label>Gewünschtes Top</label><select name="unit_id"><option value="">—</option>';
    foreach ($tops as $top) {
        $body .= '<option value="' . (int) $top['id'] . '"' . ((string) $top['id'] === $posted['unit_id'] ? ' selected' : '') . '>' . hv_pub_h(Sorglos24::customerLabel($top)) . '</option>';
    }
    $body .= '</select><label>oder gewünschte WEG</label><select name="weg_id"><option value="">—</option>';
    foreach ($wegs as $weg) {
        $body .= '<option value="' . (int) $weg['id'] . '"' . ((string) $weg['id'] === $posted['weg_id'] ? ' selected' : '') . '>' . hv_pub_h(Sorglos24::customerLabel($weg)) . '</option>';
    }
    $body .= '</select><label>Firma, für Professionisten</label><input name="company_name" value="' . hv_pub_h($posted['company_name']) . '">';
    $body .= '<label>Gewerk</label><select name="trade"><option value="">—</option>';
    foreach (Hv::TRADES as $trade) {
        $body .= '<option' . ($posted['trade'] === $trade ? ' selected' : '') . '>' . hv_pub_h($trade) . '</option>';
    }
    $body .= '</select><label>Kurze Begründung</label><textarea name="reason" rows="3" required>' . hv_pub_h($posted['reason']) . '</textarea>';
    $body .= '<label>Passwort</label><input type="password" name="password" autocomplete="new-password" required>';
    $body .= '<label>Passwort wiederholen</label><input type="password" name="password2" autocomplete="new-password" required>';
    $body .= '<p>Das Passwort wird gespeichert, die Anmeldung bleibt bis zur Freigabe gesperrt.</p>';
    $body .= '<button type="submit">Zur Prüfung senden</button>';
} else {
    $body .= '<button type="submit">Weiter</button>';
}
$body .= '</form>';
$body .= '<p><a href="/hausportal/login.php">Kundenportal</a> · <a href="/professionist/login.php">Professionistenportal</a></p></div>';
hv_pub_page('Registrierung', 'Eigenes Konto, kein Sammelzugang', $body);
