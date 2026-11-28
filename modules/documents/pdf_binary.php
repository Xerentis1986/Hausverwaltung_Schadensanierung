<?php
/**
 * TCPDF-Beleg als Binärstring – identische Engine wie modules/documents/pdf.php
 */
declare(strict_types=1);

function generateTcpdfDocumentBinary(string $type, int $id, array $options = []): string
{
    if ($type === '' || $id <= 0) {
        throw new InvalidArgumentException('PDF: Typ oder ID fehlt.');
    }

    if (!defined('CRM_PDF_EXPORT_NO_SESSION')) {
        define('CRM_PDF_EXPORT_NO_SESSION', true);
    }
    if (!defined('CRM_PDF_BINARY_MODE')) {
        define('CRM_PDF_BINARY_MODE', true);
    }

    $obLevel = ob_get_level();
    ob_start();

    $prevGet = [
        'type' => $_GET['type'] ?? null,
        'id' => $_GET['id'] ?? null,
        'hide_prices' => $_GET['hide_prices'] ?? null,
    ];
    $_GET['type'] = $type;
    $_GET['id'] = (string) $id;
    if (!empty($options['hide_prices'])) {
        $_GET['hide_prices'] = '1';
    }

    $binary = false;
    $leaked = '';
    try {
        /** @var mixed $binary */
        $binary = include __DIR__ . '/pdf.php';
    } finally {
        foreach ($prevGet as $key => $value) {
            if ($value === null) {
                unset($_GET[$key]);
            } else {
                $_GET[$key] = $value;
            }
        }
        while (ob_get_level() > $obLevel) {
            $leaked .= (string) ob_get_clean();
        }
    }

    if (!is_string($binary) || strncmp($binary, '%PDF', 4) !== 0) {
        $leakTrim = ltrim($leaked);
        if (strncmp($leakTrim, '%PDF', 4) === 0) {
            $binary = $leakTrim;
        }
    }

    if (!is_string($binary) || strncmp($binary, '%PDF', 4) !== 0) {
        throw new Exception('PDF-Erzeugung fehlgeschlagen (keine gültige Beleg-PDF).');
    }

    return $binary;
}
