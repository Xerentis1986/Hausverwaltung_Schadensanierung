<?php
/**
 * Rechnungs-Anhänge in das Rechnungs-PDF einbetten (Bilder + PDF-Dateien).
 */
declare(strict_types=1);

require_once __DIR__ . '/../modules/invoices/invoice_attachments.class.php';

function invoice_pdf_merge_load_fpdi(): bool
{
    static $loaded = false;
    static $available = false;
    if ($loaded) {
        return $available;
    }
    $loaded = true;

    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (is_file($autoload)) {
        require_once $autoload;
    }

    $available = class_exists('setasign\\Fpdi\\Tcpdf\\Fpdi');
    return $available;
}

function invoice_pdf_merge_tcpdf_loaded(): bool
{
    static $loaded = false;
    if ($loaded) {
        return class_exists('TCPDF');
    }

    $tcpdfPath = __DIR__ . '/../vendor/tcpdf/tcpdf.php';
    if (is_file($tcpdfPath)) {
        require_once $tcpdfPath;
    }

    $loaded = true;
    return class_exists('TCPDF');
}

/** @param array<string,mixed> $row */
function invoice_pdf_merge_attachment_kind(array $row, string $absPath): string
{
    $mime = strtolower(trim((string) ($row['mime_type'] ?? '')));
    $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));

    if ($mime === 'application/pdf' || $ext === 'pdf') {
        return 'pdf';
    }

    $imageMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp'];
    $imageExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
    if (in_array($mime, $imageMimes, true) || in_array($ext, $imageExts, true)) {
        return 'image';
    }

    return 'other';
}

function invoice_pdf_image_to_pdf_binary(string $path, string $title): ?string
{
    if (!invoice_pdf_merge_tcpdf_loaded()) {
        return null;
    }

    try {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetTextColor(30, 30, 30);
        $pdf->Cell(0, 6, 'Anhang: ' . $title, 0, 1, 'L');
        $pdf->Ln(2);
        $pdf->Image($path, 15, $pdf->GetY(), 180, 0, '', '', '', true, 300, '', false, false, 0, false, false, true);

        return $pdf->Output('', 'S');
    } catch (Throwable $e) {
        error_log('invoice_pdf_image_to_pdf_binary: ' . $e->getMessage());
        return null;
    }
}

/**
 * @param list<string> $pdfBinaries
 */
function invoice_pdf_merge_binaries(array $pdfBinaries): ?string
{
    $pdfBinaries = array_values(array_filter($pdfBinaries, static fn($b) => is_string($b) && $b !== ''));
    if ($pdfBinaries === []) {
        return null;
    }
    if (count($pdfBinaries) === 1) {
        return $pdfBinaries[0];
    }

    if (invoice_pdf_merge_load_fpdi()) {
        try {
            /** @var \setasign\Fpdi\Tcpdf\Fpdi $merged */
            $merged = new \setasign\Fpdi\Tcpdf\Fpdi();
            $merged->setPrintHeader(false);
            $merged->setPrintFooter(false);

            foreach ($pdfBinaries as $binary) {
                $reader = \setasign\Fpdi\PdfParser\StreamReader::createByString($binary);
                $pageCount = $merged->setSourceFile($reader);
                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $merged->importPage($pageNo);
                    $size = $merged->getTemplateSize($templateId);
                    $orientation = ($size['width'] > $size['height']) ? 'L' : 'P';
                    $merged->AddPage($orientation, [$size['width'], $size['height']]);
                    $merged->useTemplate($templateId);
                }
            }

            return $merged->Output('', 'S');
        } catch (Throwable $e) {
            error_log('invoice_pdf_merge FPDI: ' . $e->getMessage());
        }
    }

    $tempFiles = [];
    $outFile = '';
    $dir = '';
    try {
        $dir = sys_get_temp_dir() . '/crm_invoice_pdf_' . bin2hex(random_bytes(8));
        if (!mkdir($dir, 0700, true)) {
            return null;
        }

        foreach ($pdfBinaries as $idx => $binary) {
            $path = $dir . '/part_' . $idx . '.pdf';
            if (file_put_contents($path, $binary) === false) {
                return null;
            }
            $tempFiles[] = $path;
        }

        $outFile = $dir . '/merged.pdf';
        if (!invoice_pdf_merge_with_ghostscript($tempFiles, $outFile)) {
            return null;
        }

        $merged = @file_get_contents($outFile);
        return is_string($merged) && $merged !== '' ? $merged : null;
    } catch (Throwable $e) {
        error_log('invoice_pdf_merge Ghostscript: ' . $e->getMessage());
        return null;
    } finally {
        foreach ($tempFiles as $file) {
            @unlink($file);
        }
        if ($outFile !== '') {
            @unlink($outFile);
        }
        if ($dir !== '' && is_dir($dir)) {
            @rmdir($dir);
        }
    }
}

/** @param list<string> $inputFiles */
function invoice_pdf_merge_with_ghostscript(array $inputFiles, string $outputFile): bool
{
    if ($inputFiles === []) {
        return false;
    }

    $gs = invoice_pdf_merge_find_ghostscript_binary();
    if ($gs === null) {
        return false;
    }

    $args = array_merge(
        [
            escapeshellarg($gs),
            '-dBATCH',
            '-dNOPAUSE',
            '-q',
            '-sDEVICE=pdfwrite',
            '-dPDFSETTINGS=/prepress',
            '-sOutputFile=' . escapeshellarg($outputFile),
        ],
        array_map('escapeshellarg', $inputFiles)
    );

    $cmd = implode(' ', $args) . ' 2>&1';
    $output = [];
    $exitCode = 1;
    @exec($cmd, $output, $exitCode);

    return $exitCode === 0 && is_file($outputFile) && filesize($outputFile) > 0;
}

function invoice_pdf_merge_find_ghostscript_binary(): ?string
{
    $candidates = ['gs', 'gswin64c', 'gswin32c'];
    if (PHP_OS_FAMILY === 'Windows') {
        $candidates = ['gswin64c', 'gswin32c', 'gs'];
    }

    foreach ($candidates as $binary) {
        $cmd = escapeshellarg($binary) . ' -version 2>&1';
        $output = [];
        $exitCode = 1;
        @exec($cmd, $output, $exitCode);
        if ($exitCode === 0) {
            return $binary;
        }
    }

    return null;
}

function invoice_pdf_append_attachments(string $invoicePdfBinary, int $invoiceId): string
{
    if ($invoicePdfBinary === '' || !InvoiceAttachments::tableExists() || $invoiceId <= 0) {
        return $invoicePdfBinary;
    }

    $parts = [$invoicePdfBinary];
    foreach (InvoiceAttachments::getByInvoiceIdForPdf($invoiceId) as $row) {
        $path = InvoiceAttachments::absolutePathFromRecord($row);
        if (!is_file($path)) {
            continue;
        }

        $kind = invoice_pdf_merge_attachment_kind($row, $path);
        $name = trim((string) ($row['original_filename'] ?? 'Anhang'));
        if ($name === '') {
            $name = 'Anhang';
        }

        if ($kind === 'pdf') {
            $content = @file_get_contents($path);
            if (is_string($content) && $content !== '' && strncmp($content, '%PDF', 4) === 0) {
                $parts[] = $content;
            }
            continue;
        }

        if ($kind === 'image') {
            $imagePdf = invoice_pdf_image_to_pdf_binary($path, $name);
            if (is_string($imagePdf) && $imagePdf !== '') {
                $parts[] = $imagePdf;
            }
        }
    }

    if (count($parts) === 1) {
        return $invoicePdfBinary;
    }

    $merged = invoice_pdf_merge_binaries($parts);
    return $merged ?? $invoicePdfBinary;
}
