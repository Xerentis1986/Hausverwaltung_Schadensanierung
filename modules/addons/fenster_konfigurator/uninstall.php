<?php
require_once __DIR__ . '/includes/FensterKonfigurator.php';

if (!function_exists('db')) {
    return;
}

try {
    FensterKonfigurator::dropSchema();
} catch (Throwable $e) {
    error_log('fenster_konfigurator uninstall: ' . $e->getMessage());
}
