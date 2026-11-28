<?php
/**
 * Gemeinsames PDF-Branding (Logo-Kopf, Fußzeile, Adressblock) für Belege und Wartungsberichte.
 */

if (!class_exists('TCPDF')) {
    throw new RuntimeException('TCPDF muss vor pdf_branding.php geladen werden.');
}

require_once __DIR__ . '/../../includes/person_name.php';

function pdfBuildCompanyAddressBlock(array $company): string
{
    $lines = [];
    if (!empty($company['name'])) {
        $lines[] = (string) $company['name'];
    }
    if (!empty($company['street'])) {
        $lines[] = (string) $company['street'];
    }
    $zipCity = trim((string) ($company['zip'] ?? '') . ' ' . (string) ($company['city'] ?? ''));
    if ($zipCity !== '') {
        $lines[] = $zipCity;
    }
    if (!empty($company['vat_id'])) {
        $lines[] = 'UID: ' . (string) $company['vat_id'];
    }
    if (!empty($company['email'])) {
        $lines[] = 'E-Mail: ' . (string) $company['email'];
    }
    if (!empty($company['website'])) {
        $lines[] = 'Web: ' . (string) $company['website'];
    }
    return implode("\n", $lines);
}

function pdfWriteCompanyBlockLikeHeader($pdf, $x, $w, array $company): void
{
    $fullBlock = pdfBuildCompanyAddressBlock($company);
    $nameLine = (string) ($company['name'] ?? '');
    $restBlock = $fullBlock;
    if ($nameLine !== '' && strncmp($fullBlock, $nameLine, strlen($nameLine)) === 0) {
        $restBlock = ltrim((string) substr($fullBlock, strlen($nameLine)), "\n");
    }
    $pdf->SetX($x);
    if ($nameLine !== '') {
        $pdf->SetTextColor(30, 30, 30);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell($w, 5, $nameLine, 0, 1, 'R');
    }
    if ($restBlock !== '') {
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(80, 80, 80);
        $pdf->SetX($x);
        $pdf->MultiCell($w, 3.8, $restBlock, 0, 'R');
    }
}

/**
 * @return array{0:string,1:string}
 */
function pdfBuildCompanyFooterLines(array $company): array
{
    $parts1 = array_filter([
        trim((string) ($company['name'] ?? '')),
        trim((string) ($company['street'] ?? '')),
        trim(trim((string) ($company['zip'] ?? '') . ' ' . (string) ($company['city'] ?? ''))),
    ]);

    $vat = trim((string) ($company['vat_id'] ?? ''));
    if ($vat !== '') {
        $parts1[] = (stripos($vat, 'UID:') === 0) ? $vat : 'UID: ' . $vat;
    }

    $cr = trim((string) ($company['commercial_register'] ?? ''));
    if ($cr !== '') {
        $parts1[] = 'Firmenbuchnr.: ' . $cr;
    }

    $line1 = implode(' | ', $parts1);

    $bank = trim((string) ($company['bank'] ?? ''));
    $iban = trim((string) ($company['iban'] ?? ''));
    $bic = trim((string) ($company['bic'] ?? ''));
    $line2 = 'Bank: ' . ($bank !== '' ? $bank : '-')
        . ' | IBAN: ' . ($iban !== '' ? $iban : '-')
        . ' | BIC: ' . ($bic !== '' ? $bic : '-');

    return [$line1, $line2];
}

/**
 * @return array{0:int,1:int,2:int}
 */
function pdfResolveBrandDarkBlueFromLogo(array $company): array
{
    $fallback = [16, 32, 56];
    $candidates = [];
    $logoRel = trim(str_replace('\\', '/', (string) ($company['logo'] ?? '')));
    if ($logoRel !== '') {
        $candidates[] = __DIR__ . '/../../' . ltrim($logoRel, '/');
    }
    $candidates[] = __DIR__ . '/../../assets/images/masterdesk-pro-logo.png';

    foreach ($candidates as $logoPath) {
        if (!is_file($logoPath)) {
            continue;
        }
        $img = pdfLoadRasterImage($logoPath);
        if (!$img) {
            continue;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w <= 0 || $h <= 0) {
            continue;
        }

        $bins = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgba = imagecolorat($img, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;
                if ($alpha > 64) {
                    continue;
                }
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                if ($b < 40 || $b < max($r, $g) * 0.9) {
                    continue;
                }
                $lum = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                if ($lum < 18 || $lum > 58) {
                    continue;
                }
                $key = ((int) (floor($r / 8) * 8)) . ','
                    . ((int) (floor($g / 8) * 8)) . ','
                    . ((int) (floor($b / 8) * 8));
                $bins[$key] = ($bins[$key] ?? 0) + 1;
            }
        }

        if ($bins === []) {
            continue;
        }
        arsort($bins);
        $topKey = (string) array_key_first($bins);
        [$r, $g, $b] = array_map('intval', explode(',', $topKey));
        return [$r, $g, $b];
    }

    return $fallback;
}

/** @return resource|false */
function pdfLoadRasterImage(string $logoPath)
{
    $ext = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
    return match ($ext) {
        'png' => @imagecreatefrompng($logoPath),
        'jpg', 'jpeg' => @imagecreatefromjpeg($logoPath),
        'gif' => @imagecreatefromgif($logoPath),
        'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($logoPath) : false,
        default => false,
    };
}

/**
 * Kunde links, Firma + Metadaten rechts – wie Angebots-/Rechnungs-PDF.
 *
 * @param array<string,string> $metaRows Label => Wert
 */
function pdfRenderDocumentAddressHeader(
    TCPDF $pdf,
    array $company,
    array $customer,
    array $metaRows,
    string $customerLabel = 'KUNDE',
    float $y0 = 52.0,
    ?array $secondaryAddress = null
): float {
    $leftX = 15.0;
    $leftW = 85.0;
    $rightX = 120.0;
    $rightW = 75.0;
    $customerFont = 'helvetica';
    $customerFontSize = 9.0;

    $pdf->SetXY($leftX, $y0);
    $pdf->SetTextColor(150, 150, 150);
    $pdf->SetFont($customerFont, 'B', 8);
    $pdf->Cell(30, 5, $customerLabel, 0, 1);

    $pdf->SetTextColor(30, 30, 30);
    $pdf->SetFont($customerFont, 'B', $customerFontSize);
    $customerBlock = '';
    if (!empty($customer['company_name'])) {
        $customerBlock .= mb_strtoupper((string) $customer['company_name'], 'UTF-8') . "\n";
    }
    $pdf->SetX($leftX);
    $pdf->MultiCell($leftW, 5, trim($customerBlock), 0, 'L');

    $pdf->SetFont($customerFont, '', $customerFontSize);
    $customerAddress = '';
    $customerName = person_format_display_name($customer);
    if ($customerName !== '') {
        $customerAddress .= $customerName . "\n";
    }
    if (!empty($customer['street'])) {
        $customerAddress .= $customer['street'] . "\n";
    }
    $customerAddress .= trim((string) ($customer['zip_code'] ?? $customer['zip'] ?? '') . ' ' . (string) ($customer['city'] ?? ''));
    $pdf->SetX($leftX);
    $pdf->MultiCell($leftW, 4.5, trim($customerAddress), 0, 'L');
    $yAfterCustomer = $pdf->GetY();

    if (!empty($secondaryAddress['text'])) {
        $siteLabel = trim((string) ($secondaryAddress['label'] ?? 'MONTAGEORT'));
        $siteText = trim((string) $secondaryAddress['text']);
        if ($siteText !== '') {
            $ySite = $yAfterCustomer + 5;
            $pdf->SetXY($leftX, $ySite);
            $pdf->SetTextColor(150, 150, 150);
            $pdf->SetFont($customerFont, 'B', 8);
            $pdf->Cell(40, 5, mb_strtoupper($siteLabel, 'UTF-8'), 0, 1, 'L');
            $pdf->SetTextColor(30, 30, 30);
            $pdf->SetFont($customerFont, '', $customerFontSize);
            $pdf->SetX($leftX);
            $pdf->MultiCell($leftW, 4.5, $siteText, 0, 'L');
            $yAfterCustomer = $pdf->GetY();
        }
    }

    $pdf->SetXY($rightX, $y0);
    $companyYStart = $y0;
    pdfWriteCompanyBlockLikeHeader($pdf, $rightX, $rightW, $company);
    $companyYEnd = $pdf->GetY();
    if ($companyYEnd > $companyYStart) {
        $pdf->SetFillColor(210, 210, 210);
        $pdf->Rect($rightX + $rightW + 1.5, $companyYStart, 1.4, $companyYEnd - $companyYStart, 'F');
    }
    $pdf->Ln(5);
    $yMetaStart = $pdf->GetY();

    $pdf->SetXY($rightX, $yMetaStart);
    foreach ($metaRows as $labelText => $valueText) {
        $pdf->SetX($rightX);
        $pdf->SetTextColor(120, 120, 120);
        $pdf->SetFont('helvetica', '', 8);
        $pdf->Cell(35, 5, (string) $labelText, 0, 0, 'L');
        $pdf->SetTextColor(30, 30, 30);
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->Cell(40, 5, (string) $valueText, 0, 1, 'R');
    }

    return max($yAfterCustomer, $pdf->GetY()) + 5;
}

function pdfRenderDocumentTitleBlock(TCPDF $pdf, string $title, string $subline = '', float $y = 95.0): float
{
    $pdf->SetY($y);
    $pdf->SetX(15);
    $pdf->SetFont('helvetica', 'B', 20);
    $pdf->SetTextColor(30, 30, 30);
    $pdf->Cell(0, 10, mb_strtoupper($title, 'UTF-8'), 0, 1, 'L');
    if ($subline !== '') {
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetTextColor(60, 60, 60);
        $pdf->Cell(0, 6, $subline, 0, 1, 'L');
    }
    $pdf->Ln(2);
    return $pdf->GetY();
}

function pdfRenderSectionHeading(TCPDF $pdf, string $title): void
{
    $pdf->SetFillColor(240, 240, 240);
    $pdf->SetTextColor(35, 35, 35);
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetDrawColor(255, 255, 255);
    $pdf->Cell(0, 8, ' ' . $title, 0, 1, 'L', true);
    $pdf->SetDrawColor(210, 210, 210);
    $pdf->SetLineWidth(0.2);
}

/**
 * @param list<array{0:string,1:string}> $rows
 */
function pdfRenderLabelValueRows(TCPDF $pdf, array $rows): void
{
    $pdf->SetFont('helvetica', '', 8);
    foreach ($rows as $row) {
        $label = (string) ($row[0] ?? '');
        $value = (string) ($row[1] ?? '');
        if ($value === '') {
            $value = '—';
        }
        $pdf->SetTextColor(120, 120, 120);
        $pdf->SetX(15);
        $pdf->Cell(42, 6, $label, 'B', 0, 'L');
        $pdf->SetTextColor(30, 30, 30);
        $pdf->MultiCell(138, 6, $value, 'B', 'L');
    }
}

class MYPDF extends TCPDF
{
    public $company = [];
    public $bannerImage = '';
    public $pdfDocType = '';
    public $pdfHeaderTitle = '';
    /** @var 'center'|'right' */
    public $logoAlign = 'center';
    /** @var array{0:int,1:int,2:int} */
    public $brandRibbonRgb = [16, 32, 56];
    public $useCustomLayoutTemplate = false;

    private const LOGO_WIDTH_MM = 28;
    private const LOGO_Y_MM = 10;
    private const HEADER_LINE_Y_MM = 48;

    public function Header()
    {
        if ($this->getPage() > 1) {
            $this->SetDrawColor(230, 230, 230);
            $this->Line(15, 10, 195, 10);
            return;
        }

        if ($this->useCustomLayoutTemplate) {
            $this->SetDrawColor(230, 230, 230);
            $this->Line(15, self::HEADER_LINE_Y_MM, 195, self::HEADER_LINE_Y_MM);
            return;
        }

        $logoWidth = self::LOGO_WIDTH_MM;
        $rightEdge = 195.0;
        $logoX = match ($this->logoAlign) {
            'right' => $rightEdge - $logoWidth,
            'left' => 15.0,
            default => (210 - $logoWidth) / 2,
        };
        $logoY = self::LOGO_Y_MM;

        $logoPath = !empty($this->company['logo']) ? __DIR__ . '/../../' . $this->company['logo'] : '';
        if (!empty($logoPath) && file_exists($logoPath)) {
            $this->Image($logoPath, $logoX, $logoY, $logoWidth, 0, '', '', 'T', false, 300, '', false, false, 0, false, false, false);
        } else {
            $boxSize = 18;
            $boxX = match ($this->logoAlign) {
                'right' => $rightEdge - $boxSize,
                'left' => 15.0,
                default => (210 - $boxSize) / 2,
            };
            $this->SetFillColor(35, 35, 35);
            $this->RoundedRect($boxX, $logoY + 1, $boxSize, $boxSize, 2, '1111', 'F');
            $this->SetTextColor(255, 255, 255);
            $this->SetXY($boxX, $logoY + 1);
            $this->SetFont('helvetica', 'B', 14);
            $this->Cell($boxSize, $boxSize, substr((string) ($this->company['name'] ?? 'S'), 0, 1), 0, 0, 'C');
        }

        $hdr = strtoupper(trim((string) ($this->pdfHeaderTitle ?? '')));
        if ($hdr !== '') {
            $this->SetTextColor(30, 30, 30);
            $this->SetFont('helvetica', 'B', 20);
            $this->SetXY(15, 37);
            $this->Cell(180, 10, $hdr, 0, 0, 'L');
        }

        $this->SetDrawColor(230, 230, 230);
        $this->Line(15, self::HEADER_LINE_Y_MM, 195, self::HEADER_LINE_Y_MM);
    }

    public function Footer()
    {
        if ($this->getPage() > 1) {
            $rgb = $this->brandRibbonRgb;
            $this->SetFillColor($rgb[0], $rgb[1], $rgb[2]);
            $bannerTopY = 283.0;
            $points = [
                210, 297,
                120, 297,
                145, $bannerTopY,
                210, $bannerTopY,
            ];
            $this->Polygon($points, 'F');

            $meisterLogo = 'C:/Users/Asmir/.gemini/antigravity/brain/f4bc7551-3792-492c-b3ec-ca7c659c6630/media__1777059834665.png';
            if (file_exists($meisterLogo)) {
                $this->Image($meisterLogo, 179, 286, 16, 0, '', '', 'T', false, 300, '', false, false, 0, false, false, false);
            }
        }

        $this->SetY(-32);
        $this->SetX(15);
        $this->SetFont('helvetica', '', 7);
        $this->SetTextColor(100, 100, 100);

        [$line1, $line2] = pdfBuildCompanyFooterLines($this->company);

        $this->Cell(0, 4, $line1, 0, 1, 'L');
        $this->SetX(15);
        $this->Cell(0, 4, $line2, 0, 1, 'L');

        $this->SetY(-10);
        $this->SetX(15);
        $this->SetFont('helvetica', '', 8);
        $this->SetTextColor(100, 100, 100);
        $this->Cell(0, 5, 'Seite ' . $this->getAliasNumPage() . ' von ' . $this->getAliasNbPages(), 0, 0, 'L');
    }
}
