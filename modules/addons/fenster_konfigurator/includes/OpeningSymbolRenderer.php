<?php
/**
 * DIN-ähnliche Öffnungssymbole (Inoutic-Prinzip: +, V-Formen, Pfeile, Raute)
 * @see Referenz Fensterarten / Öffnungsarten
 */
class OpeningSymbolRenderer
{
    /**
     * @param array<string, mixed> $def Öffnungsdefinition aus OpeningDefinitions
     */
    public static function render(float $x, float $y, float $w, float $h, array $def): string
    {
        $symbol = (string) ($def['symbol'] ?? 'fest');
        $hinge = (string) ($def['hinge'] ?? 'right');
        $dir = (string) ($def['dir'] ?? 'right');

        switch ($symbol) {
            case 'fest':
                return self::symbolFest($x, $y, $w, $h);
            case 'kipp':
                return self::symbolKipp($x, $y, $w, $h);
            case 'dreh':
                return $hinge === 'left' ? self::symbolDrehLeft($x, $y, $w, $h) : self::symbolDrehRight($x, $y, $w, $h);
            case 'dreh_kipp':
                return $hinge === 'left'
                    ? self::symbolDrehKippLeft($x, $y, $w, $h)
                    : self::symbolDrehKippRight($x, $y, $w, $h);
            case 'klapp':
                return self::symbolKlapp($x, $y, $w, $h);
            case 'schwing':
                return self::symbolSchwing($x, $y, $w, $h);
            case 'stulp_passive':
                return self::symbolStulpPassive($x, $y, $w, $h);
            case 'stulp_active':
                return self::symbolStulpActive($x, $y, $w, $h, $hinge);
            case 'schiebe':
                return self::symbolSchiebe($x, $y, $w, $h, $dir);
            case 'hebe_schiebe':
                return self::symbolHebeSchiebe($x, $y, $w, $h, $dir);
            case 'psk':
                return self::symbolPsk($x, $y, $w, $h, $dir);
            case 'falz':
                return self::symbolFalz($x, $y, $w, $h, $dir);
            case 'pendel':
                return self::symbolPendel($x, $y, $w, $h);
            default:
                return self::symbolFest($x, $y, $w, $h);
        }
    }

    private static function stroke(): string
    {
        return 'stroke="#2563eb" stroke-width="1.4" fill="none" stroke-linecap="round"';
    }

    /** Festverglasung: + */
    private static function symbolFest(float $x, float $y, float $w, float $h): string
    {
        $cx = $x + $w / 2;
        $cy = $y + $h / 2;
        $s = self::stroke();
        return sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/><line x1="%d" y1="%d" x2="%d" y2="%d" %s/>',
            (int) $cx, (int) ($y + 4), (int) $cx, (int) ($y + $h - 4), $s,
            (int) ($x + 4), (int) $cy, (int) ($x + $w - 4), (int) $cy, $s
        );
    }

    /** Kipp: ^ (Dreieck von unten zur Mitte oben) */
    private static function symbolKipp(float $x, float $y, float $w, float $h): string
    {
        $cx = $x + $w / 2;
        $s = self::stroke();
        return sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/><line x1="%d" y1="%d" x2="%d" y2="%d" %s/>',
            (int) ($x + 4), (int) ($y + $h - 4), (int) $cx, (int) ($y + 4), $s,
            (int) ($x + $w - 4), (int) ($y + $h - 4), (int) $cx, (int) ($y + 4), $s
        );
    }

    /** Dreh links: > (Scharnier links, Griff rechts) */
    private static function symbolDrehLeft(float $x, float $y, float $w, float $h): string
    {
        $cy = $y + $h / 2;
        $s = self::stroke();
        return sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/><line x1="%d" y1="%d" x2="%d" y2="%d" %s/>',
            (int) ($x + 4), (int) ($y + 4), (int) ($x + $w - 6), (int) $cy, $s,
            (int) ($x + 4), (int) ($y + $h - 4), (int) ($x + $w - 6), (int) $cy, $s
        );
    }

    /** Dreh rechts: < */
    private static function symbolDrehRight(float $x, float $y, float $w, float $h): string
    {
        $cy = $y + $h / 2;
        $s = self::stroke();
        return sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/><line x1="%d" y1="%d" x2="%d" y2="%d" %s/>',
            (int) ($x + $w - 4), (int) ($y + 4), (int) ($x + 6), (int) $cy, $s,
            (int) ($x + $w - 4), (int) ($y + $h - 4), (int) ($x + 6), (int) $cy, $s
        );
    }

    /** Dreh-Kipp links: ^ + > */
    private static function symbolDrehKippLeft(float $x, float $y, float $w, float $h): string
    {
        return self::symbolKipp($x, $y, $w, $h) . self::symbolDrehLeft($x, $y, $w, $h);
    }

    /** Dreh-Kipp rechts: ^ + < */
    private static function symbolDrehKippRight(float $x, float $y, float $w, float $h): string
    {
        return self::symbolKipp($x, $y, $w, $h) . self::symbolDrehRight($x, $y, $w, $h);
    }

    /** Klapp / Oberlicht-Kipp nach unten: v */
    private static function symbolKlapp(float $x, float $y, float $w, float $h): string
    {
        $cx = $x + $w / 2;
        $s = self::stroke();
        return sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/><line x1="%d" y1="%d" x2="%d" y2="%d" %s/>',
            (int) ($x + 4), (int) ($y + 4), (int) $cx, (int) ($y + $h - 4), $s,
            (int) ($x + $w - 4), (int) ($y + 4), (int) $cx, (int) ($y + $h - 4), $s
        );
    }

    /** Schwing/Pivot: Raute */
    private static function symbolSchwing(float $x, float $y, float $w, float $h): string
    {
        $cx = $x + $w / 2;
        $cy = $y + $h / 2;
        $s = self::stroke();
        return sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/>'
            . '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/>',
            (int) $cx, (int) ($y + 4), (int) $cx, (int) ($y + $h - 4), $s,
            (int) ($x + 4), (int) $cy, (int) ($x + $w - 4), (int) $cy, $s
        );
    }

    /** Stulp passiver Flügel: X */
    private static function symbolStulpPassive(float $x, float $y, float $w, float $h): string
    {
        $s = self::stroke();
        return sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/><line x1="%d" y1="%d" x2="%d" y2="%d" %s/>',
            (int) ($x + 4), (int) ($y + 4), (int) ($x + $w - 4), (int) ($y + $h - 4), $s,
            (int) ($x + $w - 4), (int) ($y + 4), (int) ($x + 4), (int) ($y + $h - 4), $s
        );
    }

    /** Stulp aktiver Flügel: Dreh-Kipp zum Stulp hin */
    private static function symbolStulpActive(float $x, float $y, float $w, float $h, string $hinge): string
    {
        return $hinge === 'left'
            ? self::symbolDrehKippRight($x, $y, $w, $h)
            : self::symbolDrehKippLeft($x, $y, $w, $h);
    }

    /** Schiebe: horizontaler Pfeil */
    private static function symbolSchiebe(float $x, float $y, float $w, float $h, string $dir): string
    {
        $cy = (int) ($y + $h / 2);
        $s = self::stroke();
        if ($dir === 'left') {
            return sprintf(
                '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/>'
                . '<polygon points="%d,%d %d,%d %d,%d" fill="#2563eb"/>',
                (int) ($x + $w - 8), $cy, (int) ($x + 8), $cy, $s,
                (int) ($x + 12), $cy - 4, (int) ($x + 5), $cy, (int) ($x + 12), $cy + 4
            );
        }
        return sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/>'
            . '<polygon points="%d,%d %d,%d %d,%d" fill="#2563eb"/>',
            (int) ($x + 8), $cy, (int) ($x + $w - 8), $cy, $s,
            (int) ($x + $w - 12), $cy - 4, (int) ($x + $w - 5), $cy, (int) ($x + $w - 12), $cy + 4
        );
    }

    /** Hebe-Schiebe: L-Pfeil (hoch, dann seitlich) */
    private static function symbolHebeSchiebe(float $x, float $y, float $w, float $h, string $dir): string
    {
        $s = self::stroke();
        $hx = (int) ($x + $w * 0.65);
        $hy = (int) ($y + $h - 8);
        if ($dir === 'left') {
            return sprintf(
                '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/>'
                . '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/>'
                . '<polygon points="%d,%d %d,%d %d,%d" fill="#2563eb"/>',
                $hx, $hy, $hx, (int) ($y + 8), $s,
                $hx, (int) ($y + 8), (int) ($x + 8), (int) ($y + 8), $s,
                (int) ($x + 12), (int) ($y + 8), (int) ($x + 5), (int) ($y + 5), (int) ($x + 5), (int) ($y + 11)
            );
        }
        return sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/>'
            . '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/>'
            . '<polygon points="%d,%d %d,%d %d,%d" fill="#2563eb"/>',
            $hx, $hy, $hx, (int) ($y + 8), $s,
            $hx, (int) ($y + 8), (int) ($x + $w - 8), (int) ($y + 8), $s,
            (int) ($x + $w - 12), (int) ($y + 8), (int) ($x + $w - 5), (int) ($y + 5), (int) ($x + $w - 5), (int) ($y + 11)
        );
    }

    /** PSK: Kipp ^ + Schiebepfeil */
    private static function symbolPsk(float $x, float $y, float $w, float $h, string $dir): string
    {
        return self::symbolKipp($x, $y, $w, $h) . self::symbolSchiebe($x, $y, $w, $h, $dir);
    }

    /** Falz: Faltlinien */
    private static function symbolFalz(float $x, float $y, float $w, float $h, string $dir): string
    {
        $s = self::stroke();
        $lines = [];
        $segments = 3;
        for ($i = 1; $i < $segments; $i++) {
            $px = (int) ($x + ($w / $segments) * $i);
            $lines[] = sprintf(
                '<line x1="%d" y1="%d" x2="%d" y2="%d" %s/>',
                $px, (int) ($y + 4), $px + ($dir === 'left' ? -6 : 6), (int) ($y + $h - 4), $s
            );
        }
        return implode('', $lines) . self::symbolDrehRight($x, $y, $w, $h);
    }

    private static function symbolPendel(float $x, float $y, float $w, float $h): string
    {
        return self::symbolSchwing($x, $y, $w, $h);
    }

    /**
     * Außenkontur je Elementform (clip-path ID)
     * @return array{path: string, clip_id: string, label: string}
     */
    public static function shapeOutline(float $x, float $y, float $w, float $h, string $shape): array
    {
        $shape = $shape ?: 'rechteck';
        $clipId = 'fkclip_' . substr(md5($shape . $x . $y), 0, 8);

        switch ($shape) {
            case 'rundbogen':
                $r = $w / 2;
                $path = sprintf(
                    'M %d %d L %d %d A %d %d 0 0 1 %d %d Z',
                    (int) $x, (int) ($y + $h),
                    (int) $x, (int) ($y + $h * 0.25),
                    (int) $r, (int) $r,
                    (int) ($x + $w), (int) ($y + $h * 0.25)
                );
                return ['path' => $path, 'clip_id' => $clipId, 'label' => 'Rundbogen'];
            case 'stichbogen':
                $r = $w * 0.35;
                $path = sprintf(
                    'M %d %d L %d %d A %d %d 0 0 1 %d %d Z',
                    (int) $x, (int) ($y + $h),
                    (int) $x, (int) ($y + $h * 0.12),
                    (int) $r, (int) $r,
                    (int) ($x + $w), (int) ($y + $h * 0.12)
                );
                return ['path' => $path, 'clip_id' => $clipId, 'label' => 'Stichbogen'];
            case 'dreieck':
            $path = sprintf(
                    'M %d %d L %d %d L %d %d Z',
                    (int) ($x + $w / 2), (int) $y,
                    (int) $x, (int) ($y + $h),
                    (int) ($x + $w), (int) ($y + $h)
                );
                return ['path' => $path, 'clip_id' => $clipId, 'label' => 'Giebel / Dreieck'];
            case 'trapez_unten_schmal':
                $inset = $w * 0.18;
                $path = sprintf(
                    'M %d %d L %d %d L %d %d L %d %d Z',
                    (int) ($x + $inset), (int) $y,
                    (int) ($x + $w - $inset), (int) $y,
                    (int) ($x + $w), (int) ($y + $h),
                    (int) $x, (int) ($y + $h)
                );
                return ['path' => $path, 'clip_id' => $clipId, 'label' => 'Trapez oben breit'];
            case 'trapez_oben_schmal':
                $inset = $w * 0.18;
                $path = sprintf(
                    'M %d %d L %d %d L %d %d L %d %d Z',
                    (int) $x, (int) $y,
                    (int) ($x + $w), (int) $y,
                    (int) ($x + $w - $inset), (int) ($y + $h),
                    (int) ($x + $inset), (int) ($y + $h)
                );
                return ['path' => $path, 'clip_id' => $clipId, 'label' => 'Trapez unten breit'];
            case 'sechseck':
                $path = sprintf(
                    'M %d %d L %d %d L %d %d L %d %d L %d %d L %d %d Z',
                    (int) ($x + $w * 0.25), (int) $y,
                    (int) ($x + $w * 0.75), (int) $y,
                    (int) ($x + $w), (int) ($y + $h / 2),
                    (int) ($x + $w * 0.75), (int) ($y + $h),
                    (int) ($x + $w * 0.25), (int) ($y + $h),
                    (int) $x, (int) ($y + $h / 2)
                );
                return ['path' => $path, 'clip_id' => $clipId, 'label' => 'Sechseck / Erker'];
            case 'rechteck':
            default:
                $path = sprintf('M %d %d H %d V %d H %d Z', (int) $x, (int) $y, (int) ($x + $w), (int) ($y + $h), (int) $x);
                return ['path' => $path, 'clip_id' => $clipId, 'label' => 'Rechteck'];
        }
    }
}
