<?php
/**
 * Debug-Helfer für Beleg-Kopierflow
 */

function copyDebugEnabled() {
    return (isset($_GET['debug']) && $_GET['debug'] === '1') || (isset($_POST['debug']) && $_POST['debug'] === '1');
}

function copyDebugLog($scope, $message, array $context = []) {
    if (!copyDebugEnabled()) {
        return;
    }

    $baseDir = dirname(__DIR__, 2) . '/logs';
    if (!is_dir($baseDir)) {
        @mkdir($baseDir, 0777, true);
    }
    $file = $baseDir . '/copy-debug.log';

    $line = [
        'ts' => date('c'),
        'scope' => (string)$scope,
        'message' => (string)$message,
        'context' => $context,
    ];
    @file_put_contents($file, json_encode($line, JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND);
}
