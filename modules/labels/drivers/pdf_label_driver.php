<?php
/**
 * PDF-Etiketten (TCPDF) – Einzeletikett oder Avery-Bogen
 */

require_once __DIR__ . '/../label_template.class.php';

class PdfLabelDriver
{
    public static function output(array $template, array $articles, int $copies, bool $inline): void
    {
        $tcpdfPath = __DIR__ . '/../../../vendor/tcpdf/tcpdf.php';
        if (!is_file($tcpdfPath)) {
            throw new RuntimeException('TCPDF nicht installiert (vendor/tcpdf fehlt).');
        }
        require_once $tcpdfPath;

        $layout = LabelTemplate::decodeLayout($template);
        $elements = $layout['elements'] ?? [];
        $sheet = LabelTemplate::decodeSheetConfig($template);
        $labelW = (float)$template['width_mm'];
        $labelH = (float)$template['height_mm'];

        if ($sheet) {
            $pdf = new TCPDF('P', 'mm', [$sheet['page_width'] ?? 210, $sheet['page_height'] ?? 297], true, 'UTF-8', false);
        } else {
            $pdf = new TCPDF('L', 'mm', [$labelW, $labelH], true, 'UTF-8', false);
        }
        $pdf->SetCreator('Lutrax CRM');
        $pdf->SetAuthor('Lutrax');
        $pdf->SetPrintHeader(false);
        $pdf->SetPrintFooter(false);
        $pdf->SetAutoPageBreak(false);

        if ($sheet) {
            self::renderSheet($pdf, $template, $elements, $sheet, $articles, $copies, $labelW, $labelH);
        } else {
            foreach ($articles as $article) {
                for ($c = 0; $c < max(1, $copies); $c++) {
                    $pdf->AddPage();
                    self::drawLabel($pdf, $elements, $article, $copies, 0, 0, $labelW, $labelH);
                }
            }
        }

        $filename = 'etiketten_' . date('Y-m-d_His') . '.pdf';
        $dest = $inline ? 'I' : 'D';
        $pdf->Output($filename, $dest);
    }

    private static function renderSheet(TCPDF $pdf, array $template, array $elements, array $sheet, array $articles, int $copies, float $labelW, float $labelH): void
    {
        $cols = (int)($sheet['cols'] ?? 3);
        $rows = (int)($sheet['rows'] ?? 7);
        $perPage = $cols * $rows;
        $marginLeft = (float)($sheet['margin_left'] ?? 7);
        $marginTop = (float)($sheet['margin_top'] ?? 15);
        $gapX = (float)($sheet['gap_x'] ?? 2.5);
        $gapY = (float)($sheet['gap_y'] ?? 0);

        $jobs = [];
        foreach ($articles as $article) {
            for ($c = 0; $c < max(1, $copies); $c++) {
                $jobs[] = $article;
            }
        }

        $idx = 0;
        $total = count($jobs);
        while ($idx < $total) {
            $pdf->AddPage();
            for ($slot = 0; $slot < $perPage && $idx < $total; $slot++) {
                $col = $slot % $cols;
                $row = (int)floor($slot / $cols);
                $x = $marginLeft + $col * ($labelW + $gapX);
                $y = $marginTop + $row * ($labelH + $gapY);
                self::drawLabel($pdf, $elements, $jobs[$idx], 1, $x, $y, $labelW, $labelH);
                $idx++;
            }
        }
    }

    private static function drawLabel(TCPDF $pdf, array $elements, array $article, int $quantity, float $offsetX, float $offsetY, float $labelW, float $labelH): void
    {
        foreach ($elements as $el) {
            $type = $el['type'] ?? 'text';
            $x = $offsetX + (float)($el['x'] ?? 0);
            $y = $offsetY + (float)($el['y'] ?? 0);
            $w = (float)($el['w'] ?? 20);
            $h = (float)($el['h'] ?? 5);

            if ($type === 'line') {
                $pdf->SetDrawColor(0, 0, 0);
                $pdf->Line($x, $y, $x + $w, $y);
                continue;
            }

            if ($type === 'text') {
                if (LabelRenderer::isRetailPriceElement($el)) {
                    self::drawRetailPrice($pdf, $el, $article, $x, $y, $w, $h);
                    continue;
                }
                $text = LabelRenderer::replacePlaceholders((string)($el['content'] ?? ''), $article, $quantity);
                $fontSize = (float)($el['fontSize'] ?? 8);
                $align = strtolower((string)($el['align'] ?? 'left'));
                $alignLetter = $align === 'center' ? 'C' : ($align === 'right' ? 'R' : 'L');
                $pdf->SetFont('helvetica', !empty($el['bold']) ? 'B' : '', $fontSize);
                $lineHeight = max(2.5, round($fontSize * 0.38, 2));
                $pdf->SetXY($x, $y);
                $pdf->MultiCell(
                    $w,
                    $lineHeight,
                    $text,
                    0,
                    $alignLetter,
                    false,
                    1,
                    $x,
                    $y,
                    true,
                    0,
                    false,
                    true,
                    $h,
                    'T',
                    false
                );
                continue;
            }

            if ($type === 'barcode') {
                $value = LabelRenderer::resolveBarcodeValue($article, (string)($el['source'] ?? 'auto'));
                if ($value === '') {
                    continue;
                }
                $bcType = LabelRenderer::barcodeType($value);
                $style = ['border' => false, 'padding' => 0, 'fgcolor' => [0, 0, 0], 'bgcolor' => false];
                $pdf->write1DBarcode($value, $bcType, $x, $y, $w, $h, 0.3, $style, 'N');
                continue;
            }

            if ($type === 'qr') {
                $value = LabelRenderer::resolveQrValue($article, (string)($el['source'] ?? 'article_number'), $quantity);
                if ($value === '') {
                    continue;
                }
                $style = ['border' => false, 'padding' => 0, 'fgcolor' => [0, 0, 0], 'bgcolor' => false];
                $size = min($w, $h);
                $pdf->write2DBarcode($value, 'QRCODE,M', $x, $y, $size, $size, $style, 'N');
            }
        }
    }

    private static function drawRetailPrice(TCPDF $pdf, array $el, array $article, float $x, float $y, float $w, float $h): void
    {
        $prices = LabelRenderer::retailPriceTexts($article);
        $fontSize = (float)($el['fontSize'] ?? 10);
        $smallSize = max(5, round($fontSize * 0.62, 1));
        $align = strtolower((string)($el['align'] ?? 'left'));
        $alignLetter = $align === 'center' ? 'C' : ($align === 'right' ? 'R' : 'L');
        $lineHeight = max(2.5, round($fontSize * 0.38, 2));
        $smallLineHeight = max(2, round($smallSize * 0.38, 2));

        $pdf->SetFont('helvetica', !empty($el['bold']) ? 'B' : '', $fontSize);
        $pdf->SetXY($x, $y);
        $pdf->MultiCell(
            $w,
            $lineHeight,
            $prices['gross'],
            0,
            $alignLetter,
            false,
            1,
            $x,
            $y,
            true,
            0,
            false,
            true,
            max($lineHeight, $h * 0.55),
            'T',
            false
        );

        $netY = $y + $lineHeight + 0.3;
        $pdf->SetFont('helvetica', '', $smallSize);
        $pdf->SetXY($x, $netY);
        $pdf->MultiCell(
            $w,
            $smallLineHeight,
            $prices['net'],
            0,
            $alignLetter,
            false,
            1,
            $x,
            $netY,
            true,
            0,
            false,
            true,
            max($smallLineHeight, $h - $lineHeight - 0.3),
            'T',
            false
        );
    }
}
