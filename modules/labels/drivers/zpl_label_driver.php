<?php
/**
 * ZPL/EPL Etiketten für Thermodrucker (Zebra, Brother QL via ZPL-Modus)
 */

require_once __DIR__ . '/../label_template.class.php';

class ZplLabelDriver
{
    public static function render(array $template, array $articles, int $copies): string
    {
        $layout = LabelTemplate::decodeLayout($template);
        $elements = $layout['elements'] ?? [];
        $labelW = (float)$template['width_mm'];
        $labelH = (float)$template['height_mm'];
        $widthDots = self::mmToDots($labelW);
        $heightDots = self::mmToDots($labelH);

        $out = '';
        foreach ($articles as $article) {
            for ($c = 0; $c < max(1, $copies); $c++) {
                $out .= self::renderOneLabel($elements, $article, $copies, $widthDots, $heightDots);
            }
        }
        return $out;
    }

    private static function renderOneLabel(array $elements, array $article, int $quantity, int $widthDots, int $heightDots): string
    {
        $zpl = "^XA\n";
        $zpl .= "^PW{$widthDots}\n";
        $zpl .= "^LL{$heightDots}\n";
        $zpl .= "^LH0,0\n";

        foreach ($elements as $el) {
            $type = $el['type'] ?? 'text';
            $x = self::mmToDots((float)($el['x'] ?? 0));
            $y = self::mmToDots((float)($el['y'] ?? 0));
            $w = self::mmToDots((float)($el['w'] ?? 20));
            $h = self::mmToDots((float)($el['h'] ?? 5));

            if ($type === 'line') {
                $x2 = $x + $w;
                $zpl .= "^FO{$x},{$y}^GB{$w},1,1^FS\n";
                continue;
            }

            if ($type === 'text') {
                if (LabelRenderer::isRetailPriceElement($el)) {
                    $zpl .= self::renderRetailPriceZpl($el, $article, $x, $y, $w, $h);
                    continue;
                }
                $text = self::escapeZpl(LabelRenderer::replacePlaceholders((string)($el['content'] ?? ''), $article, $quantity));
                $fontH = max(10, (int)round(((float)($el['fontSize'] ?? 8)) * 2.5));
                $lineHeightDots = max(12, (int)round($fontH * 1.15));
                $maxLines = max(1, (int)floor($h / max($lineHeightDots, 1)));
                $align = strtolower((string)($el['align'] ?? 'left'));
                $alignZpl = $align === 'center' ? 'C' : ($align === 'right' ? 'R' : 'L');
                $zpl .= "^FO{$x},{$y}^FB{$w},{$maxLines},{$lineHeightDots},{$alignZpl},0^A0N,{$fontH},{$fontH}^FD{$text}^FS\n";
                continue;
            }

            if ($type === 'barcode') {
                $value = LabelRenderer::resolveBarcodeValue($article, (string)($el['source'] ?? 'auto'));
                if ($value === '') {
                    continue;
                }
                $bcType = LabelRenderer::barcodeType($value);
                $barHeight = max(20, $h);
                if ($bcType === 'EAN13') {
                    $zpl .= "^FO{$x},{$y}^BEN,{$barHeight},Y,N^FD{$value}^FS\n";
                } elseif ($bcType === 'EAN8') {
                    $zpl .= "^FO{$x},{$y}^B8N,{$barHeight},Y,N^FD{$value}^FS\n";
                } else {
                    $zpl .= "^FO{$x},{$y}^BCN,{$barHeight},Y,N,N^FD{$value}^FS\n";
                }
                continue;
            }

            if ($type === 'qr') {
                $value = self::escapeZpl(LabelRenderer::resolveQrValue($article, (string)($el['source'] ?? 'article_number'), $quantity));
                if ($value === '') {
                    continue;
                }
                $mag = max(2, (int)round(min($w, $h) / 40));
                $zpl .= "^FO{$x},{$y}^BQN,2,{$mag}^FDMA,{$value}^FS\n";
            }
        }

        $zpl .= "^XZ\n";
        return $zpl;
    }

    private static function renderRetailPriceZpl(array $el, array $article, int $x, int $y, int $w, int $h): string
    {
        $prices = LabelRenderer::retailPriceTexts($article);
        $fontH = max(10, (int)round(((float)($el['fontSize'] ?? 8)) * 2.5));
        $smallFontH = max(8, (int)round($fontH * 0.62));
        $lineHeightDots = max(12, (int)round($fontH * 1.15));
        $smallLineHeightDots = max(10, (int)round($smallFontH * 1.1));
        $align = strtolower((string)($el['align'] ?? 'left'));
        $alignZpl = $align === 'center' ? 'C' : ($align === 'right' ? 'R' : 'L');
        $gross = self::escapeZpl($prices['gross']);
        $net = self::escapeZpl($prices['net']);
        $netY = $y + $lineHeightDots;

        $zpl = '';
        $zpl .= "^FO{$x},{$y}^FB{$w},1,{$lineHeightDots},{$alignZpl},0^A0N,{$fontH},{$fontH}^FD{$gross}^FS\n";
        $zpl .= "^FO{$x},{$netY}^FB{$w},1,{$smallLineHeightDots},{$alignZpl},0^A0N,{$smallFontH},{$smallFontH}^FD{$net}^FS\n";
        return $zpl;
    }

    private static function mmToDots(float $mm): int
    {
        return (int)round($mm * 8);
    }

    private static function escapeZpl(string $s): string
    {
        return str_replace(['^', '~'], ['', ''], $s);
    }
}
