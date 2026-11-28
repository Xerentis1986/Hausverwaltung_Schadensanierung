<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

initDatabase();
Auth::requireLogin();

$id = (int) ($_GET['id'] ?? 0);
$active = (int) ($_GET['active'] ?? 0) === 1 ? 1 : 0;
$contact = $id > 0 ? db()->fetchOne('SELECT customer_id FROM customer_contacts WHERE id = ?', [$id]) : null;
if ($contact && db()->columnExists('customer_contacts', 'is_active')) {
    db()->update('customer_contacts', ['is_active' => $active], 'id = ?', [$id]);
}
$back = (int) ($contact['customer_id'] ?? 0);
header('Location: ' . ($back > 0 ? 'form.php?id=' . $back : 'inactive_contacts.php'));
exit;
