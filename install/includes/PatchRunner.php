<?php
/**
 * Führt vorhandene Update-, Fix- und Patch-Skripte des Projekts aus
 */

class PatchRunner
{
    /** @var string[] */
    private static $scripts = [
        'UPDATE_ALL.php',
        'full_update.php',
        'update_extended.php',
        'update_settings.php',
        'update_reports.php',
        'update_trash.php',
        'update_payment_terms.php',
        'update_tax_rate.php',
        'update_invoice_payment_term.php',
        'update_fix.php',
        'update_database.php',
        'update_db.php',
        'fix_db.php',
        'fix_invoice_columns.php',
        'fix_partial_invoices.php',
    ];

    public static function run(): array
    {
        $log = [];
        $patchErrorCount = 0;

        foreach (self::$scripts as $script) {
            $path = CRM_ROOT . '/' . $script;
            if (!is_file($path)) {
                $log[] = [
                    'label' => $script,
                    'ok' => true,
                    'detail' => 'Übersprungen (Datei nicht vorhanden)',
                    'skipped' => true,
                ];
                continue;
            }

            $result = self::executePatchScript($path);
            if (!$result['ok']) {
                $patchErrorCount++;
            }
            $log[] = [
                'label' => $script,
                'ok' => $result['ok'],
                'detail' => $result['detail'],
            ];
        }

        $log[] = self::runPrintLayoutPatchCheck();

        return [
            'success' => $patchErrorCount === 0,
            'message' => $patchErrorCount === 0
                ? 'Alle Patches/Updates ausgeführt.'
                : "{$patchErrorCount} Patch(es) mit Fehlern.",
            'log' => $log,
        ];
    }

    private static function executePatchScript(string $path): array
    {
        ob_start();
        $ok = true;
        $detail = 'OK';
        try {
            if (!defined('CRM_INSTALL_PATCH')) {
                define('CRM_INSTALL_PATCH', true);
            }
            (static function () use ($path): void {
                include $path;
            })();
            $output = trim(strip_tags(ob_get_clean()));
            if (strlen($output) > 400) {
                $output = substr($output, 0, 400) . '…';
            }
            $detail = $output !== '' ? $output : 'Ausgeführt ohne Ausgabe';
        } catch (Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            $ok = false;
            $detail = $e->getMessage();
        }

        return ['ok' => $ok, 'detail' => $detail];
    }

    private static function runPrintLayoutPatchCheck(): array
    {
        $checkFile = CRM_ROOT . '/modules/documents/print_layout_patch_check.php';
        if (!is_file($checkFile)) {
            return [
                'label' => 'print_layout_patch_check.php',
                'ok' => true,
                'detail' => 'Übersprungen',
                'skipped' => true,
            ];
        }

        $checks = [
            ['file' => CRM_ROOT . '/modules/offers/print.php', 'needle' => 'print_master_layout.php'],
            ['file' => CRM_ROOT . '/modules/invoices/print.php', 'needle' => 'print_master_layout.php'],
            ['file' => CRM_ROOT . '/modules/documents/print_master_layout.php', 'needle' => 'function printMasterLayoutStyles'],
        ];

        $failed = [];
        foreach ($checks as $c) {
            if (!is_file($c['file'])) {
                $failed[] = basename($c['file']) . ' fehlt';
                continue;
            }
            $content = file_get_contents($c['file']);
            if (strpos($content, $c['needle']) === false) {
                $failed[] = basename($c['file']) . ' ohne Master-Layout';
            }
        }

        return [
            'label' => 'Drucklayout-Patch (Smoke)',
            'ok' => count($failed) === 0,
            'detail' => count($failed) === 0 ? 'Master-Layout in Beleg-Prints integriert' : implode('; ', $failed),
        ];
    }
}
