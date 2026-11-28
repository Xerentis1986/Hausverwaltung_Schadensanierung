<?php
/**
 * PDF Export für alle Belege - Serverseitig mit TCPDF
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/pdf_snapshot_store.php';

Auth::requireLogin();

$type = $_GET['type'] ?? '';
$id = intval($_GET['id'] ?? 0);

if (!$type || !$id) {
    die('Fehlende Parameter');
}

// TCPDF laden
$tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';

if (!file_exists($tcpdfPath)) {
    header('Location: install_tcpdf.php');
    exit;
}

require_once $tcpdfPath;
require_once __DIR__ . '/../../includes/person_name.php';

// Daten laden
$company = Settings::getCompanyData();
$titleSubline = '';

switch ($type) {
    case 'offer':
        require_once __DIR__ . '/../offers/offer.class.php';
        $document = Offer::getById($id);
        $items = Offer::getItems($id);
        $title = 'ANGEBOT';
        $docNumber = $document['offer_number'];
        break;

    case 'order':
        require_once __DIR__ . '/../orders/order.class.php';
        $document = Order::getById($id);
        $items = Order::getItems($id);
        $title = 'AUFTRAG';
        $docNumber = $document['order_number'];
        break;

    case 'delivery_note':
        require_once __DIR__ . '/../delivery_notes/delivery_note.class.php';
        $document = DeliveryNote::getById($id);
        $items = DeliveryNote::getItems($id);
        $title = 'LIEFERSCHEIN';
        $docNumber = $document['delivery_note_number'];
        $document['invoice_date'] = $document['delivery_date'] ?? $document['created_at'];
        break;

    case 'issue_slip':
        require_once __DIR__ . '/../issue_slips/issue_slip.class.php';
        $document = db()->fetchOne(
            "SELECT i.*, c.company_name, c.title_prefix, c.title_suffix, c.first_name, c.last_name, c.street, c.zip_code, c.city
             FROM issue_slips i
             LEFT JOIN customers c ON c.id = i.customer_id
             WHERE i.id = ?",
            [$id]
        );
        $items = db()->fetchAll(
            "SELECT isi.position, isi.description, isi.required_qty AS quantity, 'Stk' AS unit, 0 AS unit_price, 0 AS total_price,
                    isi.scan_code, isi.storage_location, a.article_number, a.name
             FROM (
                SELECT @rownum:=@rownum+1 AS position, x.*
                FROM issue_slip_items x, (SELECT @rownum:=0) r
                WHERE x.issue_slip_id = ?
             ) isi
             LEFT JOIN articles a ON a.id = isi.article_id",
            [$id]
        );
        foreach ($items as &$it) {
            $descBase = trim(($it['article_number'] ?? '') . ' ' . ($it['name'] ?? '') . ' ' . ($it['description'] ?? ''));
            $it['description'] = trim($descBase . "\nLagerort: " . ($it['storage_location'] ?? '-') . "\nScan-Code: " . ($it['scan_code'] ?? ''));
            $it['item_type'] = 'normal';
        }
        unset($it);
        $title = 'AUSFOLGESCHEIN';
        $docNumber = $document['issue_slip_number'];
        $document['invoice_date'] = $document['created_at'] ?? date('Y-m-d');
        $document['subtotal'] = 0;
        $document['tax_rate'] = 0;
        $document['tax_amount'] = 0;
        $document['total_amount'] = 0;
        $document['notes'] = "Waren dürfen nur anhand der Scan-Codes dieses Ausfolgescheins ausgegeben werden.";
        break;

    case 'invoice':
        require_once __DIR__ . '/../invoices/invoice.class.php';
        $document = Invoice::getById($id);
        $items = Invoice::getItems($id);

        if ($document['invoice_type'] === 'partial') {
            $title = 'TEILRECHNUNG';
        } elseif ($document['invoice_type'] === 'down_payment') {
            $title = 'ANZAHLUNGSRECHNUNG';
            $orderNumberForSubline = '';
            if (!empty($document['order_number'])) {
                $orderNumberForSubline = (string)$document['order_number'];
            } elseif (!empty($document['order_id'])) {
                $or = db()->fetchOne('SELECT order_number FROM orders WHERE id = ?', [(int)$document['order_id']]);
                $orderNumberForSubline = (string)($or['order_number'] ?? '');
            }
            if ($orderNumberForSubline !== '') {
                $titleSubline = 'zu Auftrag ' . $orderNumberForSubline;
            }
        } elseif ($document['invoice_type'] === 'final') {
            $title = 'SCHLUSSRECHNUNG';
        } else {
            $title = 'RECHNUNG';
        }
        $docNumber = $document['invoice_number'];
        break;

    case 'reminder':
        require_once __DIR__ . '/../reminders/reminder.class.php';
        $document = Reminder::getById($id);
        
        $levelNames = [1 => 'Erste Mahnung', 2 => 'Zweite Mahnung', 3 => 'Dritte Mahnung', 4 => 'Inkasso'];
        $title = mb_strtoupper($levelNames[$document['reminder_level']] ?? 'MAHNUNG', 'UTF-8');
        $docNumber = $document['reminder_number'];
        
        // Mappe Mahnungspositionen auf das einheitliche Items-Array
        $items = [];
        $openAmount = $document['total_amount'] - $document['reminder_fee'] - $document['interest_amount'];
        $items[] = [
            'position' => 1,
            'description' => "Ursprünglicher Rechnungsbetrag für Rechnung " . $document['invoice_number'],
            'quantity' => 1,
            'unit_price' => $openAmount,
            'total_price' => $openAmount
        ];
        if ($document['reminder_fee'] > 0) {
            $items[] = [
                'position' => 2,
                'description' => "Mahngebühr",
                'quantity' => 1,
                'unit_price' => $document['reminder_fee'],
                'total_price' => $document['reminder_fee']
            ];
        }
        if ($document['interest_amount'] > 0) {
            $items[] = [
                'position' => 3,
                'description' => "Verzugszinsen",
                'quantity' => 1,
                'unit_price' => $document['interest_amount'],
                'total_price' => $document['interest_amount']
            ];
        }
        
        // Bereitstellen von summierten Werten, damit die PDF Total-Logik greift
        $document['subtotal'] = $document['total_amount'];
        $document['discount_amount'] = 0;
        $document['tax_rate'] = 0;
        $document['tax_amount'] = 0;
        
        $payUntil = date('d.m.Y', strtotime($document['due_date'] ?? 'now'));
        $document['notes'] = Reminder::getStandardLetterBody($payUntil);
        break;

    case 'credit_note':
        require_once __DIR__ . '/../invoices/credit_note.class.php';
        $cn = CreditNote::getById($id);
        if (!$cn) {
            die('Gutschrift nicht gefunden');
        }
        $items = CreditNote::getItems($id);
        foreach ($items as &$ci) {
            $ci['item_type'] = 'normal';
            $ci['discount_percent'] = 0;
            $ci['discount_amount'] = 0;
        }
        unset($ci);
        $title = 'GUTSCHRIFT';
        $docNumber = $cn['credit_note_number'];
        $document = $cn;
        $document['invoice_date'] = $cn['credit_date'];
        $document['due_date'] = null;
        $document['service_period_from'] = null;
        $document['service_period_to'] = null;
        $document['title'] = 'Gutschrift zu Rechnung ' . ($cn['ref_invoice_number'] ?? '');
        $refTxt = 'Bezug: Rechnung ' . ($cn['ref_invoice_number'] ?? '') . "\n\n";
        $document['notes'] = $refTxt . ($cn['reason'] ?? '') . (!empty($cn['notes']) ? "\n\n" . $cn['notes'] : '');
        $document['subtotal'] = floatval($cn['subtotal'] ?? 0);
        $document['tax_rate'] = floatval($cn['tax_rate'] ?? 0);
        $document['tax_amount'] = floatval($cn['tax_amount'] ?? 0);
        $document['total_amount'] = floatval($cn['total_amount'] ?? 0);
        $document['discount_amount'] = 0;
        break;

    case 'purchase_order':
        require_once __DIR__ . '/../purchase_orders/purchase_order.class.php';
        $document = PurchaseOrder::getById($id);
        if (!$document) {
            die('Bestellung nicht gefunden');
        }
        $items = PurchaseOrder::getItems($id);
        foreach ($items as &$pi) {
            $pi['item_type'] = 'normal';
            $pi['discount_percent'] = 0;
            $pi['discount_amount'] = 0;
        }
        unset($pi);
        $title = 'BESTELLUNG';
        $docNumber = $document['order_number'];
        $document['invoice_date'] = $document['order_date'] ?? $document['created_at'];
        $document['due_date'] = $document['expected_delivery'] ?? null;
        $document['subtotal'] = floatval($document['subtotal'] ?? 0);
        $document['tax_rate'] = floatval($document['tax_rate'] ?? 20);
        $document['tax_amount'] = floatval($document['tax_amount'] ?? 0);
        $document['total_amount'] = floatval($document['total_amount'] ?? 0);
        $document['discount_amount'] = 0;
        $document['company_name'] = $document['supplier_name'] ?? '';
        $document['first_name'] = '';
        $document['last_name'] = '';
        $document['street'] = $document['supplier_street'] ?? '';
        $document['zip_code'] = $document['supplier_zip'] ?? '';
        $document['city'] = $document['supplier_city'] ?? '';
        break;

    default:
        die('Unbekannter Typ');
}

if (!$document) {
    die('Dokument nicht gefunden');
}

$paymentTermsText = Settings::getPaymentTermsDisplayTextForDocument($document['payment_term_id'] ?? null);
$hidePrices = in_array($type, ['delivery_note', 'issue_slip'], true);
$showIssueSlipBarcodeColumn = ($type === 'issue_slip');

// Aktives Layout-Template laden (optional, sonst Basislayout/Fallback)
$activeLayoutTemplate = null;
$activeLayoutElements = [];
$layoutPageWidth = 820.0;
$layoutPageHeight = 1160.0;
$layoutPrintableWidthMm = 180.0; // von X=15 bis X=195
$layoutPrintableHeightMm = 252.0; // reserviert Fußbereich
$activeLayoutSelection = Settings::getDocumentLayoutSelection($type);
if (strpos($activeLayoutSelection, 'tpl:') === 0) {
    $tplId = (int)substr($activeLayoutSelection, 4);
    if ($tplId > 0) {
        $tpl = db()->fetchOne(
            "SELECT id, doc_type, layout_json FROM document_layout_templates WHERE id = ? AND doc_type = ?",
            [$tplId, $type]
        );
        if ($tpl && !empty($tpl['layout_json'])) {
            $decodedLayout = json_decode((string)$tpl['layout_json'], true);
            if (is_array($decodedLayout)) {
                $activeLayoutTemplate = $decodedLayout;
                $activeLayoutElements = (array)($decodedLayout['elements'] ?? []);
                $layoutPageWidth = max(1.0, (float)($decodedLayout['page']['width'] ?? 820.0));
                $layoutPageHeight = max(1.0, (float)($decodedLayout['page']['height'] ?? 1160.0));
            }
        }
    }
}

function layoutMmX($x, $pageWidth, $printableWidthMm) {
    return 15.0 + (((float)$x / $pageWidth) * $printableWidthMm);
}
function layoutMmY($y, $pageHeight, $printableHeightMm) {
    return 15.0 + (((float)$y / $pageHeight) * $printableHeightMm);
}
function layoutMmW($w, $pageWidth, $printableWidthMm) {
    return max(8.0, (((float)$w / $pageWidth) * $printableWidthMm));
}
function layoutFieldElement($elements, $fieldName) {
    foreach ((array)$elements as $el) {
        if ((string)($el['field'] ?? '') === (string)$fieldName) {
            return $el;
        }
    }
    return null;
}
function layoutNormalizeFontFamily($font) {
    $f = strtolower(trim((string)$font));
    if ($f === '' || $f === 'arial' || $f === 'arial black' || $f === 'sans-serif') {
        return 'helvetica';
    }
    if ($f === 'times new roman') {
        return 'times';
    }
    if ($f === 'courier new') {
        return 'courier';
    }
    return $f;
}

$projectAddress = '';
$dynProjectName = '';
if (!empty($document['project_id'])) {
    $pRow = db()->fetchOne("SELECT name, project_address FROM projects WHERE id = ?", [$document['project_id']]);
    if ($pRow) {
        $dynProjectName = trim((string)($pRow['name'] ?? ''));
        $projectAddress = trim((string)($pRow['project_address'] ?? ''));
    }
}

// Teilrechnungen für Schlussrechnung
$partialInvoices = [];
$totalPaid = 0;
if ($type === 'invoice' && $document['invoice_type'] === 'final' && !empty($document['order_id'])) {
    $partialInvoices = Invoice::getPartialInvoicesByOrder($document['order_id'], $document['id']);
    foreach ($partialInvoices as $pi) {
        $totalPaid += $pi['total_amount'];
    }
}
$skontoAccountingNote = '';
if ($type === 'invoice' && ($document['status'] ?? '') === 'paid' && floatval($document['skonto_amount'] ?? 0) > 0) {
    $skontoAccountingNote = 'Buchhaltungsvermerk: Zahlung mit Skontoabzug. '
        . 'Skonto ' . number_format(floatval($document['skonto_percent'] ?? 0), 2, ',', '.') . '% ('
        . number_format(floatval($document['skonto_amount'] ?? 0), 2, ',', '.') . ' €), '
        . 'tatsächlicher Zahlungseingang '
        . number_format(floatval($document['skonto_paid_amount'] ?? 0), 2, ',', '.') . ' €'
        . (!empty($document['skonto_payment_date']) ? ' am ' . date('d.m.Y', strtotime($document['skonto_payment_date'])) : '')
        . '.';
}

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

// PDF erstellen
class MYPDF extends TCPDF {
    public $company = [];
    public $bannerImage = '';

    public function Header() {
        if ($this->getPage() > 1) {
            // Optional: Kleine Trennungslinie oder Belegnummer auf Folgeseiten
            $this->SetDrawColor(230, 230, 230);
            $this->Line(15, 10, 195, 10);
            return;
        }

        // Logo zentriert
        $logoPath = !empty($this->company['logo']) ? __DIR__ . '/../../' . $this->company['logo'] : '';
        if (!empty($logoPath) && file_exists($logoPath)) {
            $this->Image($logoPath, (210 - 50) / 2, 8, 50, 0, '', '', 'T', false, 300, '', false, false, 0, false, false, false);
        } else {
            // Fallback: Initialen in Box zentriert
            $this->SetFillColor(35, 35, 35);
            $this->RoundedRect((210 - 24) / 2, 10, 24, 24, 3, '1111', 'F');
            $this->SetTextColor(255, 255, 255);
            $this->SetXY((210 - 24) / 2, 10);
            $this->SetFont('helvetica', 'B', 20);
            $this->Cell(24, 24, substr((string)($this->company['name'] ?? 'S'), 0, 1), 0, 0, 'C');
        }

        // Firmendaten (oben rechts) aus Einstellungen
        $c = $this->company;
        $fullBlock = pdfBuildCompanyAddressBlock($c);
        $nameLine = trim((string) ($c['name'] ?? ''));
        $restBlock = $fullBlock;
        if ($nameLine !== '' && strncmp($fullBlock, $nameLine, strlen($nameLine)) === 0) {
            $restBlock = ltrim(substr($fullBlock, strlen($nameLine)), "\n");
        }
        $this->SetXY(120, 15);
        if ($nameLine !== '') {
            $this->SetTextColor(30, 30, 30);
            $this->SetFont('helvetica', 'B', 10);
            $this->Cell(75, 5, $nameLine, 0, 1, 'R');
        }
        if ($restBlock !== '') {
            $this->SetFont('helvetica', '', 8);
            $this->SetTextColor(80, 80, 80);
            $this->SetX(120);
            $this->MultiCell(75, 3.8, $restBlock, 0, 'R');
        }

        // Trennungslinie
        $this->SetDrawColor(230, 230, 230);
        $this->Line(15, 48, 195, 48);
    }

    public function Footer() {
        // Schwarzer Balken unten nur ab Seite 2
        if ($this->getPage() > 1) {
            $this->SetFillColor(35, 35, 35);
            $points = [
                210, 297,
                120, 297,
                145, 265,
                210, 265
            ];
            $this->Polygon($points, 'F');

            // Hochgeladenes Logo (Meisterbetrieb) im Banner rechts - muss nach dem Polygon gezeichnet werden
            $meisterLogo = 'C:/Users/Asmir/.gemini/antigravity/brain/f4bc7551-3792-492c-b3ec-ca7c659c6630/media__1777059834665.png';
            if (file_exists($meisterLogo)) {
                $this->Image($meisterLogo, 178, 271, 20, 0, '', '', 'T', false, 300, '', false, false, 0, false, false, false);
            }
        }

        // Footer Content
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

$pdf = new MYPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->company = $company;
$pdf->bannerImage = __DIR__ . '/../../assets/images/side-banner.png';

$pdf->SetCreator($company['name'] ?? 'ERP');
$pdf->SetAuthor($company['name'] ?? 'ERP');
$pdf->SetTitle($title . ' ' . $docNumber);
$pdf->setPrintHeader(true);
$pdf->setPrintFooter(true);
$pdf->SetMargins(15, 15, 15);
$pdf->SetAutoPageBreak(true, 30);

$pdf->AddPage();

// Colors setup
function hex2rgb($hex) {
    $hex = str_replace("#", "", $hex);
    return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
}
if (!function_exists('sanitizeRichText')) {
    function sanitizeRichText($html) {
        $allowed = '<p><br><strong><b><em><i><u><ul><ol><li><h1><h2><h3><h4><h5><h6><span><div>';
        return strip_tags((string)$html, $allowed);
    }
}

/** Klartext für Vortext/Nachtext/AGB (kein HTML im PDF) */
function sanitizeDocPlainText($text) {
    $t = trim((string) $text);
    if ($t === '') {
        return '';
    }
    return html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');
}

function layoutResolveFieldValue($field, $type, $document, $company, $docNumber, $title, $titleSubline) {
    $field = (string)$field;
    switch ($field) {
        case 'doc_number': return (string)$docNumber;
        case 'doc_title': return mb_strtoupper((string) $title, 'UTF-8');
        case 'doc_subline': return (string)$titleSubline;
        case 'customer_block':
            $lines = [];
            if (!empty($document['company_name'])) { $lines[] = (string)$document['company_name']; }
            $name = person_format_display_name($document);
            if ($name !== '') { $lines[] = $name; }
            $street = trim((string)($document['street'] ?? ''));
            if ($street !== '') { $lines[] = $street; }
            $zipCity = trim((string)($document['zip_code'] ?? $document['zip'] ?? '') . ' ' . (string)($document['city'] ?? ''));
            if ($zipCity !== '') { $lines[] = $zipCity; }
            return implode("\n", $lines);
        case 'company_name': return (string)($company['name'] ?? '');
        case 'company_iban': return (string)($company['iban'] ?? '');
        case 'company_bic': return (string)($company['bic'] ?? '');
        case 'date':
            $dt = $document['invoice_date'] ?? $document['order_date'] ?? $document['created_at'] ?? date('Y-m-d');
            return date('d.m.Y', strtotime((string)$dt));
        case 'subtotal': return number_format((float)($document['subtotal'] ?? 0), 2, ',', '.') . ' €';
        case 'tax': return number_format((float)($document['tax_amount'] ?? 0), 2, ',', '.') . ' €';
        case 'total': return number_format((float)($document['total_amount'] ?? 0), 2, ',', '.') . ' €';
        case 'payment_qr':
            return trim((string)($company['iban'] ?? '')) . '|' . trim((string)$docNumber) . '|' . number_format((float)($document['total_amount'] ?? 0), 2, '.', '');
        default:
            if (isset($document[$field])) {
                return (string)$document[$field];
            }
            return '{' . $field . '}';
    }
}

function layoutResolveFormulaValue($formula, $document) {
    $parts = array_filter(array_map('trim', explode(',', (string)$formula)));
    if (empty($parts)) {
        $parts = ['subtotal', 'tax', 'total'];
    }
    $lines = [];
    foreach ($parts as $part) {
        if ($part === 'subtotal') {
            $lines[] = 'Netto: ' . number_format((float)($document['subtotal'] ?? 0), 2, ',', '.') . ' €';
        } elseif ($part === 'tax') {
            $lines[] = 'USt: ' . number_format((float)($document['tax_amount'] ?? 0), 2, ',', '.') . ' €';
        } elseif ($part === 'total') {
            $lines[] = 'Brutto: ' . number_format((float)($document['total_amount'] ?? 0), 2, ',', '.') . ' €';
        } elseif ($part === 'discount') {
            $lines[] = 'Rabatt: ' . number_format((float)($document['discount_amount'] ?? 0), 2, ',', '.') . ' €';
        }
    }
    return implode("\n", $lines);
}

function renderLayoutFreeElements($pdf, $elements, $type, $document, $company, $docNumber, $title, $titleSubline, $pageWidth, $pageHeight, $printableWidthMm, $printableHeightMm) {
    $reserved = ['customer_block', 'doc_number', 'items_table', 'totals', 'items_header'];
    foreach ((array)$elements as $el) {
        $elType = (string)($el['type'] ?? '');
        $fieldName = (string)($el['field'] ?? '');
        if ($fieldName !== '' && in_array($fieldName, $reserved, true)) {
            continue;
        }

        $x = layoutMmX((float)($el['x'] ?? 0), $pageWidth, $printableWidthMm);
        $y = layoutMmY((float)($el['y'] ?? 0), $pageHeight, $printableHeightMm);
        $w = layoutMmW((float)($el['w'] ?? 120), $pageWidth, $printableWidthMm);
        $h = max(4.0, ((float)($el['h'] ?? 30) / $pageHeight) * $printableHeightMm);
        $fontSize = max(6.0, (float)($el['fontSize'] ?? 10));
        $fontFamily = layoutNormalizeFontFamily((string)($el['fontFamily'] ?? 'helvetica'));

        $pdf->SetXY($x, $y);
        $pdf->SetFont($fontFamily, '', $fontSize);
        $pdf->SetTextColor(45, 45, 45);

        if ($elType === 'field') {
            $fieldValue = layoutResolveFieldValue($fieldName, $type, $document, $company, $docNumber, $title, $titleSubline);
            $pdf->MultiCell($w, max(3.5, $fontSize * 0.42), $fieldValue, 0, 'L');
            continue;
        }

        if ($elType === 'formula') {
            $formulaText = layoutResolveFormulaValue((string)($el['formula'] ?? ''), $document);
            $pdf->MultiCell($w, max(3.5, $fontSize * 0.42), $formulaText, 0, 'L');
            continue;
        }

        if ($elType === 'qr') {
            $qrPayload = trim((string)($el['text'] ?? ''));
            if ($qrPayload === '' || preg_match('/^\{.*\}$/', $qrPayload)) {
                $qrPayload = layoutResolveFieldValue('payment_qr', $type, $document, $company, $docNumber, $title, $titleSubline);
            }
            if ($qrPayload !== '') {
                $style = ['border' => false, 'padding' => 0, 'fgcolor' => [44, 47, 48], 'bgcolor' => false];
                $qrSize = min($w, $h);
                $pdf->write2DBarcode($qrPayload, 'QRCODE,M', $x, $y, $qrSize, $qrSize, $style, 'N');
            }
            continue;
        }

        if ($elType === 'image' || $elType === 'logo') {
            $src = trim((string)($el['src'] ?? ''));
            if ($elType === 'logo' && $src === '') {
                $src = (string)($company['logo'] ?? '');
            }
            $abs = '';
            if ($src !== '') {
                $abs = (strpos($src, 'C:/') === 0 || strpos($src, 'D:/') === 0 || strpos($src, '/') === 0)
                    ? $src
                    : (__DIR__ . '/../../' . ltrim($src, '/'));
            }
            if ($abs !== '' && file_exists($abs)) {
                $pdf->Image($abs, $x, $y, $w, $h, '', '', 'T', false, 300, '', false, false, 0, false, false, false);
            }
            continue;
        }

        // text oder fallback
        $txt = (string)($el['text'] ?? '');
        if (preg_match('/^\{([a-zA-Z0-9_]+)\}$/', trim($txt), $m)) {
            $txt = layoutResolveFieldValue($m[1], $type, $document, $company, $docNumber, $title, $titleSubline);
        }
        if ($txt !== '') {
            $pdf->MultiCell($w, max(3.5, $fontSize * 0.42), $txt, 0, 'L');
        }
    }
}

$cPrim = hex2rgb('#1f1f1f');
$cText = hex2rgb('#2c2f30');
$cTextVar = hex2rgb('#646464');
$cSurfLow = hex2rgb('#f5f5f5');
$cSurfHigh = hex2rgb('#f0f0f0');
$cSurfDim = hex2rgb('#d8d8d8');

// Kundenblock links
$customerFieldEl = layoutFieldElement($activeLayoutElements, 'customer_block');
$customerBaseX = $customerFieldEl
    ? layoutMmX((float)($customerFieldEl['x'] ?? 0), $layoutPageWidth, $layoutPrintableWidthMm)
    : 15.0;
$customerBaseY = $customerFieldEl
    ? layoutMmY((float)($customerFieldEl['y'] ?? 0), $layoutPageHeight, $layoutPrintableHeightMm)
    : 52.0;
$customerBoxW = $customerFieldEl
    ? layoutMmW((float)($customerFieldEl['w'] ?? 380), $layoutPageWidth, $layoutPrintableWidthMm)
    : 85.0;
$customerFont = $customerFieldEl ? layoutNormalizeFontFamily((string)($customerFieldEl['fontFamily'] ?? 'helvetica')) : 'helvetica';
$customerFontSize = $customerFieldEl ? max(7.0, (float)($customerFieldEl['fontSize'] ?? 9)) : 9.0;

$pdf->SetY($customerBaseY - 13);
$pdf->SetX($customerBaseX);
$pdf->SetFont('helvetica', '', 8);
$pdf->SetTextColor(150, 150, 150);
$pdf->Cell(0, 4, ($company['name'] ?? '') . ' | ' . ($company['street'] ?? '') . ' | ' . trim(($company['zip'] ?? '') . ' ' . ($company['city'] ?? '')), 0, 1);

$pdf->SetXY($customerBaseX, $customerBaseY);
$pdf->SetTextColor(150, 150, 150);
$pdf->SetFont($customerFont, 'B', 8);
$pdf->Cell(30, 5, ($type === 'purchase_order') ? 'LIEFERANT' : 'KUNDE', 0, 1);

$pdf->SetTextColor(30, 30, 30);
$pdf->SetFont($customerFont, 'B', $customerFontSize);
$customerBlock = '';
if (!empty($document['company_name'])) {
    $customerBlock .= mb_strtoupper((string)$document['company_name'], 'UTF-8') . "\n";
}
$pdf->SetX($customerBaseX);
$pdf->MultiCell($customerBoxW, 5, $customerBlock, 0, 'L');

$pdf->SetFont($customerFont, '', $customerFontSize);
$customerAddress = '';
$customerName = person_format_display_name($document);
if ($customerName !== '') {
    $customerAddress .= $customerName . "\n";
}
$customerAddress .= ($document['street'] ?? '') . "\n";
$customerAddress .= trim(($document['zip_code'] ?? $document['zip'] ?? '') . ' ' . ($document['city'] ?? ''));
$pdf->SetX($customerBaseX);
$pdf->MultiCell($customerBoxW, 4.5, trim($customerAddress), 0, 'L');

// Metadaten rechts (wie Referenz-PDF)
$pdf->SetXY(120, 58);
$pdf->SetFont('helvetica', '', 8);
$pdf->SetTextColor(100, 100, 100);

$metaData = [
    'Belegnummer:' => $docNumber,
    'Belegdatum:' => date('d.m.Y', strtotime($document['invoice_date'] ?? $document['order_date'] ?? $document['created_at'])),
];

if ($type === 'invoice') {
    $perfDate = !empty($document['service_period_from']) ? date('d.m.Y', strtotime($document['service_period_from'])) : date('d.m.Y', strtotime($document['invoice_date'] ?? 'now'));
    if (!empty($document['service_period_to'])) $perfDate .= ' - ' . date('d.m.Y', strtotime($document['service_period_to']));
    $metaData['Leistungszeitraum:'] = $perfDate;
}

$customerNumber = $document['customer_number'] ?? '';
if ($customerNumber === '' && !empty($document['customer_id'])) {
    $customerNumber = 'K-' . str_pad((string)$document['customer_id'], 5, '0', STR_PAD_LEFT);
}
$metaData['Kundennummer:'] = $customerNumber !== '' ? $customerNumber : '-';

$isDownPaymentInvoice = ($type === 'invoice' && (($document['invoice_type'] ?? '') === 'down_payment'));
$metaProject = $dynProjectName !== '' ? $dynProjectName : (($isDownPaymentInvoice || empty($document['title'])) ? '-' : $document['title']);
$metaData['Projekt:'] = mb_substr((string)$metaProject, 0, 35, 'UTF-8');
$metaData['Bearbeiter:'] = '-';

foreach ($metaData as $labelText => $valueText) {
    $pdf->SetX(120);
    $pdf->SetTextColor(120, 120, 120);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->Cell(35, 5, $labelText, 0, 0, 'L');
    $pdf->SetTextColor(30, 30, 30);
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->Cell(40, 5, $valueText, 0, 1, 'R');
}

if ($projectAddress !== '') {
    $pdf->SetX(120);
    $pdf->SetFont('helvetica', '', 7);
    $pdf->SetTextColor(120, 120, 120);
    $pdf->Cell(75, 4, 'Projektadresse:', 0, 1, 'L');
    $pdf->SetX(120);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(40, 40, 40);
    $pdf->MultiCell(75, 4, $projectAddress, 0, 'L');
}

// Zahlbar-bis Box
$dueSrc = !empty($document['due_date']) ? $document['due_date'] : (!empty($document['valid_until']) ? $document['valid_until'] : date('Y-m-d', strtotime(($document['invoice_date'] ?? $document['order_date'] ?? $document['created_at']) . ' +14 days')));
$pdf->Ln(2);
$pdf->SetX(120);
$pdf->SetFillColor(245, 245, 245);
$pdf->SetTextColor(30, 30, 30);
$pdf->SetFont('helvetica', 'B', 8);
$pdf->Cell(35, 6, 'Zahlbar bis:', 0, 0, 'L', true);
$pdf->Cell(40, 6, date('d.m.Y', strtotime($dueSrc)), 0, 1, 'R', true);

// Titelblock
$docNoFieldEl = layoutFieldElement($activeLayoutElements, 'doc_number');
$titleStartX = $docNoFieldEl
    ? layoutMmX((float)($docNoFieldEl['x'] ?? 0), $layoutPageWidth, $layoutPrintableWidthMm)
    : 15.0;
$titleStartY = $docNoFieldEl
    ? max(40.0, layoutMmY((float)($docNoFieldEl['y'] ?? 0), $layoutPageHeight, $layoutPrintableHeightMm) + 10.0)
    : 95.0;
$titleFontName = $docNoFieldEl ? layoutNormalizeFontFamily((string)($docNoFieldEl['fontFamily'] ?? 'helvetica')) : 'helvetica';
$titleFontSize = $docNoFieldEl ? max(14.0, ((float)($docNoFieldEl['fontSize'] ?? 12) + 8.0)) : 20.0;

$pdf->SetY($titleStartY);
$pdf->SetX($titleStartX);
$pdf->SetFont($titleFontName, 'B', $titleFontSize);
$pdf->SetTextColor(30, 30, 30);
$pdf->Cell(0, 10, mb_strtoupper((string) $title, 'UTF-8'), 0, 1, 'L');
if ($titleSubline !== '') {
    $pdf->SetX($titleStartX);
    $pdf->SetFont($titleFontName, '', max(9.0, $titleFontSize - 8.0));
    $pdf->SetTextColor(100, 100, 100);
    $pdf->Cell(0, 6, $titleSubline, 0, 1, 'L');
}
if (!empty($document['title']) && !$isDownPaymentInvoice) {
    $pdf->SetX($titleStartX);
    $pdf->SetFont($titleFontName, 'B', max(9.0, $titleFontSize - 8.0));
    $pdf->SetTextColor(100, 100, 100);
    $pdf->Cell(0, 6, $document['title'], 0, 1, 'L');
}
$pdf->Ln(2);

// Freie Layout-Elemente aus Template (Text/Feld/Formel/Bild/Logo/QR)
if (!empty($activeLayoutElements)) {
    renderLayoutFreeElements(
        $pdf,
        $activeLayoutElements,
        $type,
        $document,
        $company,
        $docNumber,
        $title,
        $titleSubline,
        $layoutPageWidth,
        $layoutPageHeight,
        $layoutPrintableWidthMm,
        $layoutPrintableHeightMm
    );
}

// Vortext aus Einstellungen (Tab „Belegtexte“)
$docPrefixPlain = sanitizeDocPlainText(Settings::getDocumentTextPrefix($type));
if ($docPrefixPlain !== '') {
    $pdf->SetX(15);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(60, 60, 60);
    $pdf->MultiCell(180, 4, $docPrefixPlain, 0, 'L');
    $pdf->Ln(4);
}

// Positionen starten direkt im Anschluss
$itemsFieldEl = layoutFieldElement($activeLayoutElements, 'items_table');
if ($itemsFieldEl) {
    $pdf->SetY(layoutMmY((float)($itemsFieldEl['y'] ?? 0), $layoutPageHeight, $layoutPrintableHeightMm));
} else {
    $pdf->Ln(5);
}

$pdf->SetFillColor(240, 240, 240);
$pdf->SetTextColor(35, 35, 35);
$pdf->SetFont('helvetica', 'B', 8);
$pdf->SetDrawColor(255, 255, 255); 

$pdf->Cell(10, 8, 'POS', 0, 0, 'C', true);
$pdf->Cell($hidePrices ? ($showIssueSlipBarcodeColumn ? 90 : 115) : 85, 8, ' BEZEICHNUNG', 0, 0, 'L', true);
if ($showIssueSlipBarcodeColumn) {
    $pdf->Cell(25, 8, 'BARCODE', 0, 0, 'C', true);
}
$pdf->Cell(20, 8, 'MENGE', 0, 0, 'R', true);
$pdf->Cell(15, 8, 'EINH.', 0, $hidePrices ? 1 : 0, 'C', true);
if (!$hidePrices) {
    $pdf->Cell(25, 8, 'E-PREIS', 0, 0, 'R', true);
    $pdf->Cell(25, 8, 'GESAMT', 0, 1, 'R', true);
}

$pdf->SetDrawColor(210, 210, 210);
$pdf->SetLineWidth(0.2);

// Gliederungssummen für Belege mit outline_position (z. B. Angebote)
$outlineSums = [];
foreach ($items as $it) {
    $itType = (string)($it['item_type'] ?? 'normal');
    if ($itType !== 'normal') {
        continue;
    }
    $parentOutline = (int)($it['outline_position'] ?? 0);
    if ($parentOutline <= 0) {
        continue;
    }
    $outlineSums[$parentOutline] = ($outlineSums[$parentOutline] ?? 0.0) + (float)($it['total_price'] ?? 0);
}

foreach ($items as $index => $item) {
    if ($pdf->GetY() > 250) {
        $pdf->AddPage();
        $pdf->SetFillColor(240, 240, 240);
        $pdf->SetTextColor(35, 35, 35);
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->Cell(10, 8, 'POS', 0, 0, 'C', true);
        $pdf->Cell($hidePrices ? ($showIssueSlipBarcodeColumn ? 90 : 115) : 85, 8, ' BEZEICHNUNG', 0, 0, 'L', true);
        if ($showIssueSlipBarcodeColumn) {
            $pdf->Cell(25, 8, 'BARCODE', 0, 0, 'C', true);
        }
        $pdf->Cell(20, 8, 'MENGE', 0, 0, 'R', true);
        $pdf->Cell(15, 8, 'EINH.', 0, $hidePrices ? 1 : 0, 'C', true);
        if (!$hidePrices) {
            $pdf->Cell(25, 8, 'E-PREIS', 0, 0, 'R', true);
            $pdf->Cell(25, 8, 'GESAMT', 0, 1, 'R', true);
        }
    }

    $itemType = $item['item_type'] ?? 'normal';
    $yStart = $pdf->GetY();

    if ($itemType === 'title' || $itemType === 'subtitle' || $itemType === 'header') {
        $pdf->SetFillColor(245, 248, 250);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetTextColor(30,30,30);
        $pdf->Cell(180, 8, '  ' . ($item['title'] ?? $item['description'] ?? ''), 0, 1, 'L', true);
        continue;
    }

    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(30, 30, 30);
    
    // POS
    $rawPosition = (int)($item['position'] ?? ($index + 1));
    if (($type === 'invoice') && (($document['invoice_type'] ?? '') === 'down_payment') && $rawPosition <= 0) {
        $rawPosition = 1;
    }
    $positionLabel = in_array($itemType, ['title', 'subtitle'], true)
        ? ''
        : (string)$rawPosition;
    $pdf->SetXY(15, $yStart);
    $pdf->Cell(10, 7, $positionLabel, 0, 0, 'C');
    
    // BEZEICHNUNG (Bold title + sub description)
    $pdf->SetXY(25, $yStart + 1.5);
    $pdf->SetFont('helvetica', 'B', 8);
    $title = $item['title'] ?? $item['description'] ?? '';
    
    if ($itemType !== 'normal') {
        $typeLabels = [
            'alternative' => '[ALTV] ',
            'optional' => '[OPT] ',
            'info' => '[INFO] '
        ];
        $pdf->SetTextColor(100, 100, 100);
        $title = ($typeLabels[$itemType] ?? '') . $title;
    }
    
    $pdf->MultiCell($hidePrices ? ($showIssueSlipBarcodeColumn ? 90 : 115) : 85, 4, $title, 0, 'L');
    $hTitle = $pdf->GetY() - $yStart;
    
    $desc = '';
    if (!empty($item['description']) && ($item['description'] !== $title)) {
        $desc = strip_tags($item['description']);
    }
    
    if ($desc !== '') {
        $pdf->SetX(26);
        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->MultiCell($hidePrices ? ($showIssueSlipBarcodeColumn ? 89 : 114) : 84, 3.5, $desc, 0, 'L');
    }
    
    $yEnd = $pdf->GetY();
    $rowHeight = max(7, $yEnd - $yStart + 2);

    // RESTLICHE SPALTEN
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(30, 30, 30);
    
    $qty = floatval($item['quantity'] ?? 0);
    $uPrice = floatval($item['unit_price'] ?? 0);
    $tPrice = floatval($item['total_price'] ?? 0);
    $positionNo = $rawPosition;
    $groupSum = ($itemType === 'group') ? (float)($outlineSums[$positionNo] ?? 0.0) : 0.0;
    $isChildOfGroup = ($itemType === 'normal') && ((int)($item['outline_position'] ?? 0) > 0);

    if ($showIssueSlipBarcodeColumn) {
        $barcodeVal = trim((string)($item['scan_code'] ?? ''));
        if ($barcodeVal !== '') {
            $barcodeStyle = [
                'position' => '',
                'align' => 'C',
                'stretch' => false,
                'fitwidth' => true,
                'border' => false,
                'padding' => 0,
                'fgcolor' => [30, 30, 30],
                'bgcolor' => false,
                'text' => false
            ];
            $pdf->write1DBarcode($barcodeVal, 'C128', 115, $yStart + 1, 25, 6, 0.24, $barcodeStyle, 'N');
            $pdf->SetXY(115, $yStart + 6.9);
            $pdf->SetFont('helvetica', '', 5.5);
            $pdf->SetTextColor(80, 80, 80);
            $pdf->Cell(25, 2.8, $barcodeVal, 0, 0, 'C');
            $pdf->SetFont('helvetica', '', 8);
            $pdf->SetTextColor(30, 30, 30);
        }
    }

    $pdf->SetXY($hidePrices ? ($showIssueSlipBarcodeColumn ? 140 : 140) : 110, $yStart);
    $pdf->Cell(20, 7, number_format($qty, 1, ',', '.'), 0, 0, 'R');
    $pdf->Cell(15, 7, ($item['unit'] ?? 'Stk'), 0, $hidePrices ? 1 : 0, 'C');
    if (!$hidePrices) {
        $pdf->Cell(25, 7, number_format($uPrice, 2, ',', '.') . ' €', 0, 0, 'R');
        
        if ($itemType === 'group') {
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->Cell(25, 7, number_format($groupSum, 2, ',', '.') . ' €', 0, 1, 'R');
        } elseif ($itemType === 'normal' && $isChildOfGroup) {
            $pdf->SetFont('helvetica', '', 8);
            $pdf->Cell(25, 7, '', 0, 1, 'R');
        } elseif ($itemType === 'normal') {
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->Cell(25, 7, number_format($tPrice, 2, ',', '.') . ' €', 0, 1, 'R');
        } else {
            $pdf->SetFont('helvetica', 'I', 8);
            $pdf->SetTextColor(110, 110, 110);
            $pdf->Cell(25, 7, '(' . number_format($tPrice, 2, ',', '.') . ' €)', 0, 1, 'R');
        }
    }

    $pdf->SetY($yStart + $rowHeight);
    $pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
}

$pdf->Ln(5);

if ($type === 'invoice' && $document['invoice_type'] === 'final' && !empty($partialInvoices)) {
    if ($pdf->GetY() > 210) $pdf->AddPage();
    
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetTextColor($cText[0], $cText[1], $cText[2]);
    $pdf->Cell(0, 8, 'Abschlagszahlungen', 0, 1);
    
    $pdf->SetFillColor($cSurfHigh[0], $cSurfHigh[1], $cSurfHigh[2]);
    $pdf->SetTextColor($cTextVar[0], $cTextVar[1], $cTextVar[2]);
    $pdf->SetFont('helvetica', 'B', 7);
    $pdf->Cell(30, 6, '  DATUM', 0, 0, 'L', true);
    $pdf->Cell(60, 6, 'RECHNUNG', 0, 0, 'L', true);
    $pdf->Cell(90, 6, 'BETRAG  ', 0, 1, 'R', true);
    
    $pdf->SetFont('helvetica', '', 9);
    $pdf->SetTextColor($cText[0], $cText[1], $cText[2]);
    foreach ($partialInvoices as $pi) {
        $pdf->Cell(30, 6, '  ' . date('d.m.Y', strtotime($pi['invoice_date'])), 0, 0);
        $pdf->Cell(60, 6, $pi['invoice_number'], 0, 0);
        $pdf->Cell(90, 6, number_format($pi['total_amount'], 2, ',', '.') . ' €  ', 0, 1, 'R');
        $pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
    }
    $pdf->Ln(5);
}

// Payment & Totals Section
$pdf->Ln(5);
$yCalc = $pdf->GetY();

if ($yCalc > 210) {
    $pdf->AddPage();
    $yCalc = $pdf->GetY();
}

// Left side: Payment Info (nur sinnvoll bei Rechnungen / Angeboten)
$hidePaymentInfo = ($type === 'credit_note' || $type === 'purchase_order' || $type === 'delivery_note' || $type === 'issue_slip');
$showPaymentQr = (
    $type === 'invoice'
    && !empty($company['iban'])
    && !empty($company['name'])
    && !empty($document['total_amount'])
    && floatval($document['total_amount']) > 0
);
$paymentBoxHeight = ($type === 'purchase_order') ? 32 : ($hidePaymentInfo ? 22 : ($showPaymentQr ? 40 : 30));
$paymentLabelWidth = $showPaymentQr ? 20 : 25;
$paymentValueWidth = $showPaymentQr ? 32 : 55;

if (!$hidePaymentInfo) {
    $pdf->SetFillColor($cSurfLow[0], $cSurfLow[1], $cSurfLow[2]);
    $pdf->RoundedRect(15, $yCalc, 90, $paymentBoxHeight, 3, '1111', 'F');

    $pdf->SetXY(20, $yCalc + 4);
    $pdf->SetTextColor($cText[0], $cText[1], $cText[2]);
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->Cell($showPaymentQr ? 52 : 80, 5, 'Zahlungsinformationen', 0, 1);

    $pdf->SetX(20);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor($cTextVar[0], $cTextVar[1], $cTextVar[2]);
    $pdf->Cell($paymentLabelWidth, 4, 'Bank:', 0, 0);
    $pdf->SetTextColor($cText[0], $cText[1], $cText[2]);
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->Cell($paymentValueWidth, 4, $company['bank'] ?? '-', 0, 1);

    $pdf->SetX(20);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor($cTextVar[0], $cTextVar[1], $cTextVar[2]);
    $pdf->Cell($paymentLabelWidth, 4, 'IBAN:', 0, 0);
    $pdf->SetTextColor($cText[0], $cText[1], $cText[2]);
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->Cell($paymentValueWidth, 4, $company['iban'] ?? '-', 0, 1);

    $pdf->SetX(20);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor($cTextVar[0], $cTextVar[1], $cTextVar[2]);
    $pdf->Cell($paymentLabelWidth, 4, 'BIC:', 0, 0);
    $pdf->SetTextColor($cText[0], $cText[1], $cText[2]);
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->Cell($paymentValueWidth, 4, $company['bic'] ?? '-', 0, 1);

    $pdf->SetX(20);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor($cTextVar[0], $cTextVar[1], $cTextVar[2]);
    $pdf->Cell($paymentLabelWidth, 4, 'Zweck:', 0, 0);
    $pdf->SetTextColor($cPrim[0], $cPrim[1], $cPrim[2]);
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->Cell($paymentValueWidth, 4, $docNumber, 0, 1);

    if ($showPaymentQr) {
        $beneficiary = trim($company['name']);
        $beneficiary = preg_replace('/[\r\n]+/', ' ', $beneficiary);
        $beneficiary = mb_substr($beneficiary, 0, 70, 'UTF-8');
        $iban = strtoupper(str_replace(' ', '', trim($company['iban'])));
        $bic = strtoupper(str_replace(' ', '', trim($company['bic'] ?? '')));
        $remittance = trim($docNumber);
        $remittance = preg_replace('/[\r\n]+/', ' ', $remittance);
        $remittance = mb_substr($remittance, 0, 140, 'UTF-8');
        $amount = number_format(floatval($document['total_amount']), 2, '.', '');

        // EPC QR (Girocode) payload for Scan & Pay
        $epcPayload = implode("\n", [
            'BCD',
            '002',
            '1',
            'SCT',
            $bic,
            $beneficiary,
            $iban,
            'EUR' . $amount,
            '',
            $remittance,
            ''
        ]);

        $qrStyle = [
            'border' => false,
            'padding' => 0,
            'fgcolor' => [44, 47, 48],
            'bgcolor' => false
        ];
        $pdf->write2DBarcode($epcPayload, 'QRCODE,M', 79, $yCalc + 7, 22, 22, $qrStyle, 'N');
        $pdf->SetXY(74, $yCalc + 30);
        $pdf->SetFont('helvetica', '', 6);
        $pdf->SetTextColor($cTextVar[0], $cTextVar[1], $cTextVar[2]);
        $pdf->Cell(30, 3, 'Scan & Pay', 0, 0, 'C');
    }
}

// Summen nur wenn Preise sichtbar
$yEndPaymentLeft = max($pdf->GetY(), $yCalc + $paymentBoxHeight);
$ySectionEnd = $yEndPaymentLeft;
if (!$hidePrices) {
    $totalsFieldEl = layoutFieldElement($activeLayoutElements, 'totals');
    $yTotalsTop = $totalsFieldEl
        ? layoutMmY((float)($totalsFieldEl['y'] ?? 0), $layoutPageHeight, $layoutPrintableHeightMm)
        : ($yCalc + 4);
    $totalsX = $totalsFieldEl
        ? layoutMmX((float)($totalsFieldEl['x'] ?? 0), $layoutPageWidth, $layoutPrintableWidthMm)
        : 115;
    $totalsW = $totalsFieldEl
        ? layoutMmW((float)($totalsFieldEl['w'] ?? 260), $layoutPageWidth, $layoutPrintableWidthMm)
        : 80;
    $totalsLabelW = max(26, $totalsW - 35);
    $totalsValueW = 35;

    $pdf->SetXY(115, $yTotalsTop);
    $pdf->SetXY($totalsX, $yTotalsTop);

    $pdf->SetFont('helvetica', '', 9);
    $pdf->SetTextColor(100, 100, 100);
    $pdf->Cell($totalsLabelW, 7, 'Gesamt Netto:', 0, 0, 'L');
    $pdf->SetTextColor(30, 30, 30);
    $pdf->Cell($totalsValueW, 7, number_format($document['subtotal'] ?? 0, 2, ',', '.') . ' €', 0, 1, 'R');

    $pdf->SetX($totalsX);
    $pdf->SetTextColor(100, 100, 100);
    $taxLbl = 'Umsatzsteuer ' . number_format($document['tax_rate'] ?? 0, 0) . '%:';
    $pdf->Cell($totalsLabelW, 7, $taxLbl, 0, 0, 'L');
    $pdf->SetTextColor(30, 30, 30);
    $pdf->Cell($totalsValueW, 7, number_format($document['tax_amount'] ?? 0, 2, ',', '.') . ' €', 0, 1, 'R');

    $pdf->SetDrawColor(30, 30, 30);
    $pdf->SetLineWidth(0.4);
    $pdf->Line($totalsX, $pdf->GetY(), $totalsX + $totalsW, $pdf->GetY());

    $pdf->SetX($totalsX);
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->Cell($totalsLabelW, 10, 'BRUTTOBETRAG:', 0, 0, 'L');
    $pdf->Cell($totalsValueW, 10, number_format($document['total_amount'] ?? 0, 2, ',', '.') . ' €', 0, 1, 'R');
    $pdf->SetLineWidth(0.2);

    $yEndTotalsRight = $pdf->GetY();
    $ySectionEnd = max($yEndPaymentLeft, $yEndTotalsRight);
}

// Notes & Payment Terms
$pdf->SetY($ySectionEnd + 5);
$pdf->SetX(15);
$pdf->SetFont('helvetica', 'I', 8);
$pdf->SetTextColor($cTextVar[0], $cTextVar[1], $cTextVar[2]);
if (!empty($document['notes'])) {
    $pdf->MultiCell(90, 4, "Bemerkungen:\n" . $document['notes'], 0, 'L');
    $pdf->Ln(2);
}
$pdf->SetX(15);
if (!empty($skontoAccountingNote)) {
    $pdf->MultiCell(90, 4, $skontoAccountingNote, 0, 'L');
    $pdf->Ln(2);
}
$pdf->SetX(15);
if (in_array($type, ['offer', 'order', 'invoice'], true) && $paymentTermsText !== '') {
    $pdf->MultiCell(90, 4, $paymentTermsText, 0, 'L');
}
if ($type === 'invoice' && ($document['status'] ?? '') === 'paid' && floatval($document['skonto_amount'] ?? 0) > 0) {
    $pdf->Ln(2);
    $pdf->SetX(15);
    $pdf->MultiCell(
        90,
        4,
        'Skontoabzug: '
        . number_format(floatval($document['skonto_percent'] ?? 0), 2, ',', '.') . '% ('
        . number_format(floatval($document['skonto_amount'] ?? 0), 2, ',', '.') . ' €), '
        . 'Überweisungssumme '
        . number_format(floatval($document['skonto_paid_amount'] ?? 0), 2, ',', '.') . ' €.',
        0,
        'L'
    );
}

// Zero Tax Notice
if (isset($document['tax_rate']) && $document['tax_rate'] == 0) {
    $pdf->Ln(2);
    $pdf->SetX(15);
    $zeroTaxNotice = Settings::getZeroTaxNotice();
    $pdf->MultiCell(90, 4, $zeroTaxNotice, 0, 'L');
}

// Nachtext aus Einstellungen (Tab „Belegtexte“)
$docSuffixPlain = sanitizeDocPlainText(Settings::getDocumentTextSuffix($type));
if ($docSuffixPlain !== '') {
    $pdf->Ln(4);
    $pdf->SetX(15);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(60, 60, 60);
    $pdf->MultiCell(180, 4, $docSuffixPlain, 0, 'L');
}

// Signatur-Bereich (VOP Style) — bei Bestellungen entfällt
if ($type !== 'purchase_order') {
    $pdf->Ln(15);
    if ($pdf->GetY() > 230) $pdf->AddPage();

    $ySig = $pdf->GetY() + 15;
    $pdf->SetDrawColor(200, 200, 200);
    $pdf->Line(15, $ySig, 80, $ySig);
    $pdf->SetXY(15, $ySig + 1);
    $pdf->SetFont('helvetica', '', 7);
    $pdf->SetTextColor(120, 120, 120);
    $pdf->Cell(65, 4, 'Annahme durch Kunden (Datum / Unterschrift)', 0, 0, 'C');

    $pdf->Line(130, $ySig, 195, $ySig);
    $pdf->SetXY(130, $ySig + 1);
    $pdf->Cell(65, 4, trim((string) ($company['name'] ?? '')), 0, 1, 'C');
}

// AGB-Anhang (für alle Belegtypen, aus Einstellungen)
$agbPlain = sanitizeDocPlainText(Settings::getDocumentAgbText());
if ($agbPlain !== '') {
    $pdf->AddPage();
    $pdf->SetXY(15, 15);
    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->SetTextColor(30, 30, 30);
    $pdf->Cell(0, 10, 'ALLGEMEINE GESCHÄFTSBEDINGUNGEN', 0, 1, 'L');
    $pdf->Ln(2);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(40, 40, 40);
    $pdf->MultiCell(180, 4, $agbPlain, 0, 'L');
}

// Ausgabe + Snapshot speichern (Upsert: neuere Version ersetzt ältere)
ob_end_clean();
require_once __DIR__ . '/../../../../includes/document_pdf_filename.php';
$filename = document_pdf_build_filename((string) $docNumber, $document);
$pdfBinary = $pdf->Output($filename, 'S');
saveDocumentPdfSnapshot($type, $id, $docNumber, $pdfBinary, 'pdf.php');

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdfBinary));
echo $pdfBinary;
exit;
