<?php
require_once __DIR__ . '/opening_definitions.php';
require_once __DIR__ . '/OpeningSymbolRenderer.php';

/**
 * Technische SVG-Skizze (Fenster/Tür) für Vorschau & PDF
 */
class FensterSketch
{
    public static function renderSvg(array $config): string
    {
        $product = (string) ($config['product_type'] ?? 'fenster');
        if ($product === 'beschattung') {
            return self::renderShadingSvg($config);
        }

        $wMm = max(100, (int) ($config['width_mm'] ?? 1200));
        $hMm = max(100, (int) ($config['height_mm'] ?? 1400));
        $division = (string) ($config['division_type'] ?? 'teilig_1');
        $sashes = OpeningDefinitions::normalizeOpeningSashes(
            $config['opening_sashes'] ?? [],
            $division,
            $product
        );
        $divDef = OpeningDefinitions::divisions()[$division] ?? OpeningDefinitions::divisions()['teilig_1'];
        $layout = $divDef['layout'] ?? ['cols' => 1, 'rows' => 1];
        $isStulp = !empty($layout['stulp']);
        $hasMullion = !empty($layout['mullion']) && !$isStulp;
        $elementShape = (string) ($config['element_shape'] ?? 'rechteck');

        $vbW = 420;
        $vbH = 500;
        $frameX = 50;
        $frameY = 52;
        $frameW = 280;
        $frameH = 300;

        $shapeInfo = OpeningSymbolRenderer::shapeOutline($frameX, $frameY, $frameW, $frameH, $elementShape);
        $clipId = $shapeInfo['clip_id'];

        $parts = [];
        $parts[] = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="100%%" height="100%%">',
            $vbW,
            $vbH
        );
        $parts[] = '<defs>';
        $parts[] = sprintf('<clipPath id="%s"><path d="%s"/></clipPath>', $clipId, $shapeInfo['path']);
        $parts[] = '</defs>';
        $parts[] = '<rect width="100%" height="100%" fill="#f8fafc"/>';
        $parts[] = self::dimensionTop($frameX, $frameY - 18, $frameW, $wMm);
        $parts[] = self::dimensionRight($frameX + $frameW + 14, $frameY, $frameH, $hMm);

        // Elementform (Blendrahmen)
        $parts[] = sprintf(
            '<path d="%s" fill="#ffffff" stroke="#1e293b" stroke-width="2.2"/>',
            $shapeInfo['path']
        );
        $parts[] = sprintf(
            '<text x="%d" y="%d" font-family="Arial,sans-serif" font-size="9" fill="#64748b">%s</text>',
            (int) $frameX,
            (int) ($frameY - 6),
            htmlspecialchars($shapeInfo['label'], ENT_XML1)
        );

        $innerX = $frameX + 10;
        $innerY = $frameY + 10;
        $innerW = $frameW - 20;
        $innerH = $frameH - 20;

        $parts[] = sprintf('<g clip-path="url(#%s)">', $clipId);

        $rects = self::buildSashRects($layout, $innerX, $innerY, $innerW, $innerH, count($sashes));
        foreach ($rects as $idx => $rect) {
            $sashIdx = (int) ($rect['sash'] ?? $idx);
            $openingCode = $sashes[$sashIdx] ?? 'fest';
            $parts[] = self::drawSash(
                $rect['x'],
                $rect['y'],
                $rect['w'],
                $rect['h'],
                $openingCode,
                $product,
                $sashIdx + 1,
                $wMm,
                $hMm,
                $isStulp && $sashIdx === 0
            );
        }

        if ($hasMullion && count($rects) > 1) {
            $parts[] = self::drawMullions($rects);
        }

        $parts[] = '</g>';

        if ($isStulp) {
            $parts[] = sprintf(
                '<text x="%d" y="%d" font-family="Arial,sans-serif" font-size="11" font-weight="bold" fill="#dc2626">STULP</text>',
                (int) ($innerX + 6),
                (int) ($innerY + 14)
            );
        }

        $profile = trim((string) ($config['profile_system'] ?? ''));
        if ($profile !== '') {
            $parts[] = sprintf(
                '<text x="%d" y="%d" font-family="Arial,sans-serif" font-size="10" font-weight="bold" fill="#dc2626">%s</text>',
                $frameX + 4,
                $frameY + $frameH - 6,
                htmlspecialchars(strtoupper($profile), ENT_XML1)
            );
        }

        $parts[] = '</svg>';
        return implode("\n", $parts);
    }

    private static function renderShadingSvg(array $config): string
    {
        $wMm = (int) ($config['width_mm'] ?? 1200);
        $hMm = (int) ($config['height_mm'] ?? 1400);
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 200">'
            . '<rect fill="#e2e8f0" width="320" height="200"/>'
            . '<text x="160" y="90" text-anchor="middle" font-size="14">Beschattung</text>'
            . '<text x="160" y="120" text-anchor="middle" font-size="11">' . $wMm . ' × ' . $hMm . ' mm</text>'
            . '</svg>';
    }

    /**
     * @param array<string, mixed> $layout
     * @return array<int, array{x: float, y: float, w: float, h: float, sash: int}>
     */
    private static function buildSashRects(array $layout, float $x, float $y, float $w, float $h, int $sashCount): array
    {
        $cols = max(1, (int) ($layout['cols'] ?? 1));
        $rows = max(1, (int) ($layout['rows'] ?? 1));
        $rowHeights = $layout['row_heights'] ?? null;
        $spanTop = (int) ($layout['span_top'] ?? 0);
        $rects = [];
        $sash = 0;

        if ($rowHeights && is_array($rowHeights) && count($rowHeights) === $rows) {
            $rowPx = [];
            $sum = array_sum($rowHeights);
            $acc = $y;
            foreach ($rowHeights as $ratio) {
                $rh = $h * ($ratio / $sum);
                $rowPx[] = ['y' => $acc, 'h' => $rh];
                $acc += $rh;
            }
            if ($spanTop > 0 && $rows >= 2) {
                $rects[] = ['x' => $x, 'y' => $rowPx[0]['y'], 'w' => $w, 'h' => $rowPx[0]['h'], 'sash' => $sash++];
                $cellW = $w / max(1, $cols);
                for ($c = 0; $c < $cols; $c++) {
                    $rects[] = [
                        'x' => $x + $c * $cellW,
                        'y' => $rowPx[1]['y'],
                        'w' => $cellW,
                        'h' => $rowPx[1]['h'],
                        'sash' => $sash++,
                    ];
                }
                return $rects;
            }
            $cellW = $w / $cols;
            for ($r = 0; $r < $rows; $r++) {
                for ($c = 0; $c < $cols; $c++) {
                    if ($sash >= $sashCount) {
                        break 2;
                    }
                    $rects[] = [
                        'x' => $x + $c * $cellW,
                        'y' => $rowPx[$r]['y'],
                        'w' => $cellW,
                        'h' => $rowPx[$r]['h'],
                        'sash' => $sash++,
                    ];
                }
            }
            return $rects;
        }

        $cellW = $w / $cols;
        $cellH = $h / $rows;
        for ($r = 0; $r < $rows; $r++) {
            for ($c = 0; $c < $cols; $c++) {
                if ($sash >= $sashCount) {
                    break 2;
                }
                $rects[] = [
                    'x' => $x + $c * $cellW,
                    'y' => $y + $r * $cellH,
                    'w' => $cellW,
                    'h' => $cellH,
                    'sash' => $sash++,
                ];
            }
        }
        return $rects;
    }

    /**
     * @param array<int, array{x: float, y: float, w: float, h: float}> $rects
     */
    private static function drawMullions(array $rects): string
    {
        $lines = [];
        for ($i = 0; $i < count($rects) - 1; $i++) {
            $a = $rects[$i];
            $b = $rects[$i + 1];
            if (abs($a['y'] - $b['y']) > 2) {
                continue;
            }
            $mx = (int) (($a['x'] + $a['w'] + $b['x']) / 2);
            $lines[] = sprintf(
                '<rect x="%d" y="%d" width="3" height="%d" fill="#334155"/>',
                $mx - 1,
                (int) $a['y'],
                (int) min($a['h'], $b['h'])
            );
        }
        return implode("\n", $lines);
    }

    private static function drawSash(
        float $x,
        float $y,
        float $w,
        float $h,
        string $openingCode,
        string $product,
        int $labelNo,
        int $totalW,
        int $totalH,
        bool $stulpLabel
    ): string {
        $def = OpeningDefinitions::getOpeningDef($openingCode);
        $hasHandle = !empty($def['handle']);
        $hinge = (string) ($def['hinge'] ?? 'left');

        $glassW = max(8, $w - 10);
        $glassH = max(8, $h - 10);
        $gx = $x + ($w - $glassW) / 2;
        $gy = $y + ($h - $glassH) / 2;

        $glassMmW = (int) round($totalW * ($glassW / 280));
        $glassMmH = (int) round($totalH * ($glassH / 300));

        $out = [];
        $out[] = sprintf(
            '<rect x="%d" y="%d" width="%d" height="%d" fill="#ffffff" stroke="#334155" stroke-width="1.5"/>',
            (int) round($x),
            (int) round($y),
            (int) round($w),
            (int) round($h)
        );
        $out[] = sprintf(
            '<rect x="%d" y="%d" width="%d" height="%d" fill="#bfdbfe" stroke="#64748b" stroke-width="0.8"/>',
            (int) round($gx),
            (int) round($gy),
            (int) round($glassW),
            (int) round($glassH)
        );
        $out[] = OpeningSymbolRenderer::render($gx, $gy, $glassW, $glassH, $def);

        if ($hasHandle) {
            $hx = $hinge === 'left' ? $gx + $glassW * 0.78 : $gx + $glassW * 0.22;
            $hy = $gy + $glassH * 0.52;
            $out[] = sprintf(
                '<circle cx="%d" cy="%d" r="4" fill="#0f172a" stroke="#fff" stroke-width="0.8"/>',
                (int) round($hx),
                (int) round($hy)
            );
            $out[] = sprintf(
                '<text x="%d" y="%d" font-family="Arial,sans-serif" font-size="8" fill="#64748b" text-anchor="middle">%d</text>',
                (int) round($hx),
                (int) round($hy + 18),
                (int) round($glassH * 0.45)
            );
        }

        $posLabel = sprintf('1.%02d', $labelNo);
        $out[] = sprintf(
            '<text x="%d" y="%d" font-family="Arial,sans-serif" font-size="10" font-weight="bold" fill="#0f172a">%s</text>',
            (int) round($gx + 4),
            (int) round($gy + 12),
            $posLabel
        );
        if ($stulpLabel) {
            $out[] = sprintf(
                '<text x="%d" y="%d" font-family="Arial,sans-serif" font-size="9" font-weight="bold" fill="#dc2626">STULP</text>',
                (int) round($gx + 4),
                (int) round($gy + 24)
            );
        }
        $out[] = sprintf(
            '<text x="%d" y="%d" font-family="Arial,sans-serif" font-size="9" fill="#334155" text-anchor="middle">%d x %d</text>',
            (int) round($gx + $glassW / 2),
            (int) round($gy + $glassH - 6),
            $glassMmW,
            $glassMmH
        );

        if ($product === 'tuer') {
            $out[] = sprintf(
                '<rect x="%d" y="%d" width="%d" height="4" fill="#475569"/>',
                (int) round($x),
                (int) round($y + $h - 2),
                (int) round($w)
            );
        }

        return implode("\n", $out);
    }

    private static function dimensionTop(float $x, float $y, float $w, int $mm): string
    {
        $xm = (int) round($x + $w / 2);
        return sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="1"/>'
            . '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="1"/>'
            . '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="1"/>'
            . '<text x="%d" y="%d" font-family="Arial,sans-serif" font-size="11" fill="#0f172a" text-anchor="middle">%d</text>',
            (int) $x,
            (int) $y,
            (int) ($x + $w),
            (int) $y,
            (int) $x,
            (int) $y,
            (int) $x,
            (int) ($y + 6),
            (int) ($x + $w),
            (int) $y,
            (int) ($x + $w),
            (int) ($y + 6),
            (int) $x,
            (int) ($y + 3),
            (int) ($x + $w),
            (int) ($y + 3),
            $xm,
            (int) ($y - 4),
            $mm
        );
    }

    private static function dimensionRight(float $x, float $y, float $h, int $mm): string
    {
        $ym = (int) round($y + $h / 2);
        return sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="1"/>'
            . '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="1"/>'
            . '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="1"/>'
            . '<text x="%d" y="%d" font-family="Arial,sans-serif" font-size="11" fill="#0f172a" text-anchor="middle" transform="rotate(90 %d %d)">%d</text>',
            (int) $x,
            (int) $y,
            (int) $x,
            (int) ($y + $h),
            (int) $x,
            (int) $y,
            (int) ($x - 6),
            (int) $y,
            (int) $x,
            (int) $y,
            (int) ($x - 6),
            (int) ($y + $h),
            (int) ($x - 3),
            (int) $y,
            (int) ($x - 3),
            (int) ($y + $h),
            (int) ($x + 10),
            $ym,
            (int) ($x + 10),
            $ym,
            $mm
        );
    }
}
