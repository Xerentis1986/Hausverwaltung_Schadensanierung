<?php
/**
 * DSGVO-Anonymisierung Kunde oder Benutzer (Admin/Master).
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/privacy.class.php';

initDatabase();
Auth::requireLogin();
Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../index.php');
    exit;
}

$type = (string) ($_POST['type'] ?? 'customer');
$id = (int) ($_POST['id'] ?? 0);
$reason = trim((string) ($_POST['reason'] ?? ''));
$confirm = trim((string) ($_POST['confirm_text'] ?? ''));

if ($id <= 0) {
    header('Location: ../../index.php?error=' . rawurlencode('Datensatz fehlt.'));
    exit;
}
if ($reason === '') {
    $back = $type === 'user' ? '../users/index.php' : '../customers/view.php?id=' . $id;
    header('Location: ' . $back . (strpos($back, '?') !== false ? '&' : '?') . 'error=' . rawurlencode('Bitte einen Grund angeben.'));
    exit;
}
if (strcasecmp($confirm, 'ANONYMISIEREN') !== 0) {
    $back = $type === 'user' ? '../users/form.php?id=' . $id : '../customers/view.php?id=' . $id;
    header('Location: ' . $back . (strpos($back, '?') !== false ? '&' : '?') . 'error=' . rawurlencode('Bitte ANONYMISIEREN zur Bestätigung eingeben.'));
    exit;
}

if ($type === 'user') {
    $result = PrivacyService::anonymizeUser($id, $reason);
    $param = !empty($result['ok']) ? 'success' : 'error';
    header('Location: ../users/index.php?' . $param . '=' . rawurlencode((string) $result['message']));
    exit;
}

$result = PrivacyService::anonymizeCustomer($id, $reason, (int) ($_SESSION['user_id'] ?? 0));
$param = !empty($result['ok']) ? 'success' : 'error';
header('Location: ../customers/view.php?id=' . $id . '&' . $param . '=' . rawurlencode((string) $result['message']));
exit;
