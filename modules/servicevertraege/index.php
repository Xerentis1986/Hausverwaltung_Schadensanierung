<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/servicevertraege_bootstrap.php';
servicevertraege_bootstrap();
require_once __DIR__ . '/../../includes/upgrade_module_hooks.php';
upgrade_module_redirect_to_core_if_embedded('servicevertraege');
header('Location: ../maintenance/index.php?tab=contracts');
exit;
