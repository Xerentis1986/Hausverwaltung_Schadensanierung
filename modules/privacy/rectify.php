<?php
/**
 * Berichtigung am Kundenstamm protokollieren.
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/gdpr_ops.class.php';

initDatabase();
Auth::requireLogin();
if (!Auth::isAdmin() && !Auth::isMasterUser()) {
    header('Location: ../../index.php?error=' . rawurlencode('Keine Berechtigung.'));
    exit;
}

$id = (int) ($_POST['customer_id'] ?? 0);
$res = GdprOps::recordRectification($id, $_POST, (int) ($_SESSION['user_id'] ?? 0));
$param = !empty($res['ok']) ? 'success' : 'error';
header('Location: ../customers/view.php?id=' . $id . '&' . $param . '=' . rawurlencode((string) ($res['message'] ?? '')));
exit;
