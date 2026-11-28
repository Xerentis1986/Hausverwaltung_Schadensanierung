<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/disposition_bootstrap.php';
disposition_bootstrap();
require_once __DIR__ . '/../../includes/upgrade_module_hooks.php';
upgrade_module_redirect_to_core_if_embedded('disposition');

$action = (string) ($_GET['action'] ?? '');
$tab = 'disposition';
if ($action === 'rules' || $action === 'settings') {
    $tab = 'settings';
} elseif ($action === 'suggestions') {
    header('Location: ../purchase_orders/index.php?suggestion=1&suggestion_kind=min_stock');
    exit;
}

header('Location: ../purchase_orders/index.php?tab=' . rawurlencode($tab));
exit;
