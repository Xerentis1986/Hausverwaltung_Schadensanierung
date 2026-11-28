<?php
/**
 * Sichere JSON-Ausgabe für den Layout-Editor
 */

if (!function_exists('layoutEditorJsonOut')) {
    function layoutEditorJsonOut(array $data, int $statusCode = 200): void {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }
        $flags = JSON_UNESCAPED_UNICODE;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        $json = json_encode($data, $flags);
        if ($json === false) {
            $json = json_encode([
                'success' => false,
                'message' => 'JSON-Kodierung fehlgeschlagen: ' . json_last_error_msg(),
            ], JSON_UNESCAPED_UNICODE);
        }
        echo $json;
    }
}

if (!function_exists('layoutEditorSlimTemplates')) {
    function layoutEditorSlimTemplates(array $templates): array {
        $out = [];
        foreach ($templates as $tpl) {
            $out[] = [
                'id' => (int)($tpl['id'] ?? 0),
                'doc_type' => (string)($tpl['doc_type'] ?? ''),
                'name' => (string)($tpl['name'] ?? ''),
                'is_active' => (int)($tpl['is_active'] ?? 0),
                'updated_at' => (string)($tpl['updated_at'] ?? ''),
            ];
        }
        return $out;
    }
}
