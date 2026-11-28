<?php
/**
 * Sichere PDF-Erzeugung (PHP 8.5: dompdf imagedestroy-Deprecations dürfen keine Header senden).
 */

declare(strict_types=1);

/**
 * Ausgabepuffer leeren und Deprecation-Warnungen während PDF-Render unterdrücken.
 */
function crm_pdf_prepare_environment(): int
{
    ob_start();
    $previous = error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');

    return $previous;
}

function crm_pdf_discard_buffered_output(): void
{
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
}

function crm_pdf_restore_environment(int $previousReporting): void
{
    crm_pdf_discard_buffered_output();
    error_reporting($previousReporting);
}

function crm_pdf_output_binary(string $binary, string $filename, bool $download = true): void
{
    crm_pdf_discard_buffered_output();
    if (headers_sent($file, $line)) {
        throw new RuntimeException('PDF-Header bereits gesendet in ' . $file . ':' . $line);
    }
    $safeName = str_replace(['"', "\r", "\n"], '', $filename);
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $safeName . '"');
    header('Content-Length: ' . (string) strlen($binary));
    header('Cache-Control: private, max-age=0, must-revalidate');
    echo $binary;
    exit;
}

function crm_pdf_tcpdf_available(): bool
{
    return is_file(__DIR__ . '/../vendor/tcpdf/tcpdf.php');
}

function crm_pdf_dompdf_available(): bool
{
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (!is_file($autoload)) {
        return false;
    }
    require_once $autoload;

    return class_exists(\Dompdf\Dompdf::class);
}

/**
 * HTML → PDF-Binärstring, bevorzugt TCPDF (ohne dompdf-Deprecation-Probleme).
 */
function crm_pdf_render_html_binary(string $html, string $paper = 'A4', string $orientation = 'portrait'): string
{
    if (crm_pdf_tcpdf_available()) {
        require_once __DIR__ . '/../vendor/tcpdf/tcpdf.php';
        $pdf = new TCPDF($orientation === 'landscape' ? 'L' : 'P', 'mm', $paper, true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10, 10, 12);
        $pdf->AddPage();
        $pdf->writeHTML($html, true, false, true, false, '');

        return $pdf->Output('', 'S');
    }

    if (!crm_pdf_dompdf_available()) {
        throw new RuntimeException('Keine PDF-Bibliothek verfügbar (TCPDF/dompdf).');
    }

    $previous = crm_pdf_prepare_environment();
    try {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', true);
        $options->set('defaultFont', 'Helvetica');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();

        return $dompdf->output();
    } finally {
        crm_pdf_restore_environment($previous);
    }
}

/**
 * dompdf stream() ohne vorherige Ausgabe.
 */
function crm_pdf_stream_dompdf(\Dompdf\Dompdf $dompdf, string $filename, bool $attachment = true): void
{
    crm_pdf_discard_buffered_output();
    $dompdf->stream($filename, ['Attachment' => $attachment]);
    exit;
}
