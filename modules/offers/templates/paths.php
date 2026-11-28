<?php
/**
 * Relative Pfade zum Anwendungsroot (Ordner mit index.php), unabhängig vom URL-Prefix.
 */
if (!function_exists('crm_path_to_root')) {
    function crm_path_to_root() {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $root = realpath(__DIR__ . '/..');
        if (!$root) {
            $cached = '';
            return $cached;
        }
        $sf = $_SERVER['SCRIPT_FILENAME'] ?? '';
        if ($sf === '') {
            $cached = '';
            return $cached;
        }
        $scriptPath = realpath($sf);
        if (!$scriptPath) {
            $cached = '';
            return $cached;
        }
        $currentDir = dirname($scriptPath);
        if (strpos($currentDir, $root) !== 0) {
            $cached = '';
            return $cached;
        }
        $rel = substr($currentDir, strlen($root));
        $rel = str_replace('\\', '/', $rel);
        $segments = array_values(array_filter(explode('/', trim($rel, '/')), function ($s) {
            return $s !== '';
        }));
        $cached = str_repeat('../', count($segments));
        return $cached;
    }
}
