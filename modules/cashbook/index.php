<?php
/**
 * Kassabuch
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/cashbook.class.php';
require_once __DIR__ . '/../settings/settings.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

// Monatsnamen zentral (UI + Export)
$months = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni',
           'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['storno_id'])) {
    try {
        Cashbook::stornoEntry(intval($_POST['storno_id']), 'Manuelles Storno', $_SESSION['user_id'] ?? null);
        header('Location: index.php?success=' . urlencode('Eintrag storniert'));
        exit;
    } catch (Exception $e) {
        header('Location: index.php?success=' . urlencode('Storno fehlgeschlagen: ' . $e->getMessage()));
        exit;
    }
}

$year = intval($_GET['year'] ?? date('Y'));
$month = intval($_GET['month'] ?? date('n'));

$sort = list_sort_from_request([
    'date' => 'cb.date',
    'booking' => 'cb.booking_number',
    'receipt' => 'cb.receipt_number',
    'description' => 'cb.description',
], 'date', 'asc');
$sortParams = list_sort_query_params(['year' => $year, 'month' => $month], $sort);

// Kassabuch-Einträge laden
$sql = "SELECT cb.*, u.first_name, u.last_name
        FROM cashbook cb
        LEFT JOIN users u ON cb.user_id = u.id
        WHERE YEAR(cb.date) = ? AND MONTH(cb.date) = ?
        ORDER BY {$sort['sql']}, cb.id ASC";

$entries = db()->fetchAll($sql, [$year, $month]);

// Saldo berechnen
$openingBalance = db()->fetchOne("SELECT closing_balance FROM cashbook 
                                  WHERE YEAR(date) = ? AND MONTH(date) < ?
                                  ORDER BY date DESC, id DESC LIMIT 1", [$year, $month]);
$openingBalance = $openingBalance['closing_balance'] ?? 0;

$totalIncome = 0;
$totalExpense = 0;
foreach ($entries as $entry) {
    if ($entry['type'] === 'income') {
        $totalIncome += $entry['amount'];
    } else {
        $totalExpense += $entry['amount'];
    }
}
$closingBalance = $openingBalance + $totalIncome - $totalExpense;

// PDF Export
if (($_GET['action'] ?? '') === 'export_pdf') {
    $tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
    if (!file_exists($tcpdfPath)) {
        header('Location: ../documents/install_tcpdf.php');
        exit;
    }
    require_once $tcpdfPath;
    $company = Settings::getCompanyData();

    class CashbookPdf extends TCPDF {
        public $footerCompanyName = 'CRM ERP';
        public $footerExportedAt = '';
        public function Footer() {
            $this->SetY(-12);
            $this->SetFont('helvetica', '', 7);
            $this->SetTextColor(100, 100, 100);
            $this->Cell(0, 3.5, (string)$this->footerCompanyName, 0, 0, 'L');
            $this->Cell(0, 3.5, 'Seite ' . $this->getAliasNumPage() . ' von ' . $this->getAliasNbPages(), 0, 1, 'R');
            $this->SetX(10);
            $this->Cell(0, 3.5, (string)$this->footerExportedAt, 0, 0, 'L');
        }
    }

    $pdf = new CashbookPdf('L', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('CRM ERP');
    $pdf->SetAuthor($company['name'] ?? 'CRM ERP');
    $pdf->SetTitle('Kassabuch ' . ($months[$month - 1] ?? $month) . ' ' . $year);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(true);
    $pdf->footerCompanyName = (string)($company['name'] ?? 'CRM ERP');
    $pdf->footerExportedAt = 'Exportiert am ' . date('d.m.Y H:i');
    $pdf->SetMargins(10, 10, 10);
    $pdf->SetAutoPageBreak(true, 16);
    $pdf->AddPage();

    // Firmenkopf
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->Cell(0, 6, strtoupper((string)($company['name'] ?? '')), 0, 1, 'L');
    $pdf->SetFont('helvetica', '', 8);
    $companyLine = trim(
        (string)($company['street'] ?? '') . ', '
        . (string)($company['zip'] ?? '') . ' '
        . (string)($company['city'] ?? '')
    );
    $contactLine = trim(
        'UID: ' . (string)($company['uid'] ?? '-') . ' | '
        . 'E-Mail: ' . (string)($company['email'] ?? '-') . ' | '
        . 'Tel: ' . (string)($company['phone'] ?? '-')
    );
    $pdf->Cell(0, 5, $companyLine, 0, 1, 'L');
    $pdf->Cell(0, 5, $contactLine, 0, 1, 'L');
    $pdf->Ln(1);

    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->Cell(0, 8, 'KASSABUCH - ' . strtoupper($months[$month - 1] ?? (string)$month) . ' ' . $year, 0, 1, 'L');
    $pdf->SetFont('helvetica', '', 9);
    $pdf->Cell(0, 6, 'Anfangsbestand: ' . number_format($openingBalance, 2, ',', '.') . ' EUR'
        . ' | Einnahmen: ' . number_format($totalIncome, 2, ',', '.') . ' EUR'
        . ' | Ausgaben: ' . number_format($totalExpense, 2, ',', '.') . ' EUR'
        . ' | Endbestand: ' . number_format($closingBalance, 2, ',', '.') . ' EUR', 0, 1, 'L');
    $pdf->Ln(2);

    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetFillColor(240, 240, 240);
    $pdf->Cell(10, 7, 'Nr', 1, 0, 'C', true);
    $pdf->Cell(22, 7, 'Buchung', 1, 0, 'L', true);
    $pdf->Cell(20, 7, 'Datum', 1, 0, 'L', true);
    $pdf->Cell(24, 7, 'Beleg', 1, 0, 'L', true);
    $pdf->Cell(86, 7, 'Beschreibung', 1, 0, 'L', true);
    $pdf->Cell(18, 7, 'USt', 1, 0, 'R', true);
    $pdf->Cell(24, 7, 'Einnahmen', 1, 0, 'R', true);
    $pdf->Cell(24, 7, 'Ausgaben', 1, 0, 'R', true);
    $pdf->Cell(24, 7, 'Saldo', 1, 1, 'R', true);

    $runningBalancePdf = $openingBalance;
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetFillColor(248, 248, 248);
    $pdf->Cell(10, 6, '', 1, 0, 'C', true);
    $pdf->Cell(22, 6, '', 1, 0, 'L', true);
    $pdf->Cell(20, 6, '01.' . str_pad((string)$month, 2, '0', STR_PAD_LEFT) . '.' . $year, 1, 0, 'L', true);
    $pdf->Cell(24, 6, '', 1, 0, 'L', true);
    $pdf->Cell(86, 6, 'Anfangsbestand', 1, 0, 'L', true);
    $pdf->Cell(18, 6, '', 1, 0, 'R', true);
    $pdf->Cell(24, 6, '', 1, 0, 'R', true);
    $pdf->Cell(24, 6, '', 1, 0, 'R', true);
    $pdf->Cell(24, 6, number_format($runningBalancePdf, 2, ',', '.') . ' EUR', 1, 1, 'R', true);

    foreach ($entries as $index => $entry) {
        if ($entry['type'] === 'income') {
            $runningBalancePdf += $entry['amount'];
        } else {
            $runningBalancePdf -= $entry['amount'];
        }

        $taxAmount = floatval($entry['tax_amount'] ?? 0);
        $incomeText = $entry['type'] === 'income' ? number_format($entry['amount'], 2, ',', '.') . ' EUR' : '-';
        $expenseText = $entry['type'] === 'expense' ? number_format($entry['amount'], 2, ',', '.') . ' EUR' : '-';
        $desc = trim((string)($entry['description'] ?? ''));
        if (mb_strlen($desc) > 58) {
            $desc = mb_substr($desc, 0, 58) . '...';
        }

        $pdf->Cell(10, 6, (string)($index + 1), 1, 0, 'C');
        $pdf->Cell(22, 6, (string)($entry['booking_number'] ?? ('ALT-' . $entry['id'])), 1, 0, 'L');
        $pdf->Cell(20, 6, date('d.m.Y', strtotime($entry['date'])), 1, 0, 'L');
        $pdf->Cell(24, 6, (string)($entry['receipt_number'] ?? '-'), 1, 0, 'L');
        $pdf->Cell(86, 6, $desc, 1, 0, 'L');
        $pdf->Cell(18, 6, number_format($taxAmount, 2, ',', '.') . ' EUR', 1, 0, 'R');
        $pdf->Cell(24, 6, $incomeText, 1, 0, 'R');
        $pdf->Cell(24, 6, $expenseText, 1, 0, 'R');
        $pdf->Cell(24, 6, number_format($runningBalancePdf, 2, ',', '.') . ' EUR', 1, 1, 'R');
    }

    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetFillColor(240, 240, 240);
    $pdf->Cell(10, 7, '', 1, 0, 'C', true);
    $pdf->Cell(22, 7, '', 1, 0, 'L', true);
    $pdf->Cell(20, 7, '', 1, 0, 'L', true);
    $pdf->Cell(24, 7, 'Summen', 1, 0, 'L', true);
    $pdf->Cell(86, 7, '', 1, 0, 'L', true);
    $pdf->Cell(18, 7, '', 1, 0, 'R', true);
    $pdf->Cell(24, 7, number_format($totalIncome, 2, ',', '.') . ' EUR', 1, 0, 'R', true);
    $pdf->Cell(24, 7, number_format($totalExpense, 2, ',', '.') . ' EUR', 1, 0, 'R', true);
    $pdf->Cell(24, 7, number_format($closingBalance, 2, ',', '.') . ' EUR', 1, 1, 'R', true);

    // Unterschriftsbereich wie Kassabuchblatt
    $pdf->Ln(8);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->Cell(0, 5, 'Ort/Datum: _______________________________', 0, 1, 'L');
    $pdf->Ln(9);
    $lineY = $pdf->GetY();
    $pdf->SetDrawColor(120, 120, 120);
    $pdf->Line(20, $lineY, 95, $lineY);
    $pdf->Line(135, $lineY, 210, $lineY);
    $pdf->Line(250, $lineY, 287, $lineY);
    $pdf->SetY($lineY + 2);
    $pdf->SetFont('helvetica', '', 7);
    $pdf->SetX(20);
    $pdf->Cell(75, 4, 'Kassierer/in (Unterschrift)', 0, 0, 'C');
    $pdf->SetX(135);
    $pdf->Cell(75, 4, 'Buchhaltung (Unterschrift)', 0, 0, 'C');
    $pdf->SetX(250);
    $pdf->Cell(37, 4, 'Geschäftsführung', 0, 1, 'C');

    $filename = 'kassabuch_' . $year . '_' . str_pad((string)$month, 2, '0', STR_PAD_LEFT) . '.pdf';
    $pdf->Output($filename, 'I');
    exit;
}

// Monatsübersicht für Jahr
$monthlyOverview = db()->fetchAll("SELECT 
    MONTH(date) as month,
    SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as income,
    SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as expense
FROM cashbook 
WHERE YEAR(date) = ?
GROUP BY MONTH(date)
ORDER BY month", [$year]);

$success = $_GET['success'] ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kassabuch - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .cashbook-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .balance-box { background: #f8f9fa; padding: 20px; border-radius: 8px; text-align: center; }
        .balance-box h3 { margin: 0 0 10px 0; color: #666; }
        .balance-box .amount { font-size: 2em; font-weight: bold; }
        .balance-box.positive .amount { color: #28a745; }
        .balance-box.negative .amount { color: #dc3545; }
        
        .filters { display: flex; gap: 15px; margin-bottom: 20px; }
        
        .cashbook-table { width: 100%; border-collapse: collapse; }
        .cashbook-table th, .cashbook-table td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
        .cashbook-table th { background: #f5f5f5; }
        .cashbook-table .income { color: #28a745; }
        .cashbook-table .expense { color: #dc3545; }
        .cashbook-table .balance { font-weight: bold; }
        .tag-system { padding: 2px 8px; border-radius: 10px; font-size: 0.75em; background: #e7f3ff; color: #0f4c81; }
        .tag-storno { padding: 2px 8px; border-radius: 10px; font-size: 0.75em; background: #ffe8e8; color: #8a1f1f; }
        
        .monthly-overview { margin-top: 30px; }
        .month-row { display: flex; justify-content: space-between; padding: 10px; border-bottom: 1px solid #eee; }
        .month-row:hover { background: #f8f9fa; }
        .month-row.active { background: #e7f3ff; font-weight: bold; }
        
        .signature-area { margin-top: 30px; padding-top: 20px; border-top: 2px solid #333; }
        .signature-line { display: flex; justify-content: space-between; margin-top: 50px; }
        .signature-box { width: 200px; border-top: 1px solid #333; padding-top: 5px; text-align: center; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>📒 Kassabuch</h1>
            <div>
                <a href="entry.php" class="btn btn-primary">+ Eintrag</a>
                <a href="?action=export_pdf&year=<?php echo $year; ?>&month=<?php echo $month; ?>" class="<?php echo ui_action_btn_class('export', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('export'); ?></a>
            </div>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <!-- Saldo -->
        <div class="cashbook-header">
            <div class="balance-box <?php echo $openingBalance >= 0 ? 'positive' : 'negative'; ?>">
                <h3>Anfangsbestand</h3>
                <div class="amount"><?php echo number_format($openingBalance, 2, ',', '.'); ?> €</div>
            </div>
            <div class="balance-box positive">
                <h3>Einnahmen</h3>
                <div class="amount"><?php echo number_format($totalIncome, 2, ',', '.'); ?> €</div>
            </div>
            <div class="balance-box negative">
                <h3>Ausgaben</h3>
                <div class="amount"><?php echo number_format($totalExpense, 2, ',', '.'); ?> €</div>
            </div>
            <div class="balance-box <?php echo $closingBalance >= 0 ? 'positive' : 'negative'; ?>">
                <h3>Endbestand</h3>
                <div class="amount"><?php echo number_format($closingBalance, 2, ',', '.'); ?> €</div>
            </div>
        </div>
        
        <!-- Filter -->
        <div class="filters">
            <form method="GET" action="">
                <?php echo list_sort_hidden_inputs($sort); ?>
                <select name="year">
                    <?php for ($y = date('Y'); $y >= date('Y') - 5; $y--): ?>
                        <option value="<?php echo $y; ?>" <?php echo $year == $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                    <?php endfor; ?>
                </select>
                <select name="month">
                    <?php foreach ($months as $i => $m): ?>
                        <option value="<?php echo $i + 1; ?>" <?php echo $month == $i + 1 ? 'selected' : ''; ?>><?php echo $m; ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-secondary">Anzeigen</button>
            </form>
        </div>
        
        <!-- Kassabuch-Tabelle -->
        <table class="cashbook-table data-table" data-server-sort="1" data-no-enhance="1">
            <thead>
                <tr>
                    <th>Lfd. Nr.</th>
                    <?php echo list_sort_th('Buchungs-Nr.', 'booking', $sort, $sortParams); ?>
                    <?php echo list_sort_th('Datum', 'date', $sort, $sortParams); ?>
                    <?php echo list_sort_th('Beleg-Nr.', 'receipt', $sort, $sortParams); ?>
                    <?php echo list_sort_th('Beschreibung', 'description', $sort, $sortParams); ?>
                    <th>Merkmale</th>
                    <th style="text-align: right;">USt</th>
                    <th style="text-align: right;">Einnahmen</th>
                    <th style="text-align: right;">Ausgaben</th>
                    <th style="text-align: right;">Saldo</th>
                    <th>Aktion</th>
                </tr>
            </thead>
            <tbody>
                <tr style="background: #e9ecef; font-weight: bold;">
                    <td></td>
                    <td></td>
                    <td>01.<?php echo str_pad($month, 2, '0', STR_PAD_LEFT); ?>.<?php echo $year; ?></td>
                    <td></td>
                    <td>Anfangsbestand</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td style="text-align: right;"><?php echo number_format($openingBalance, 2, ',', '.'); ?> €</td>
                    <td></td>
                </tr>
                <?php
                // Saldo immer chronologisch berechnen, Anzeige folgt Sortierung
                $chrono = $entries;
                usort($chrono, static function ($a, $b) {
                    $da = strtotime((string)($a['date'] ?? '')) ?: 0;
                    $db = strtotime((string)($b['date'] ?? '')) ?: 0;
                    if ($da === $db) {
                        return ((int)($a['id'] ?? 0)) <=> ((int)($b['id'] ?? 0));
                    }
                    return $da <=> $db;
                });
                $balanceById = [];
                $runningBalance = $openingBalance;
                foreach ($chrono as $e) {
                    if (($e['type'] ?? '') === 'income') {
                        $runningBalance += (float)($e['amount'] ?? 0);
                    } else {
                        $runningBalance -= (float)($e['amount'] ?? 0);
                    }
                    $balanceById[(int)($e['id'] ?? 0)] = $runningBalance;
                }
                foreach ($entries as $index => $entry):
                    $rowBalance = $balanceById[(int)($entry['id'] ?? 0)] ?? $openingBalance;
                ?>
                    <tr>
                        <td><?php echo $index + 1; ?></td>
                        <td><?php echo htmlspecialchars($entry['booking_number'] ?? ('ALT-' . $entry['id'])); ?></td>
                        <td><?php echo date('d.m.Y', strtotime($entry['date'])); ?></td>
                        <td><?php echo htmlspecialchars($entry['receipt_number'] ?? '-'); ?></td>
                        <td><?php echo htmlspecialchars($entry['description']); ?></td>
                        <td>
                            <?php if (intval($entry['is_system_generated'] ?? 0) === 1): ?><span class="tag-system">Automatisch</span><?php endif; ?>
                            <?php if (intval($entry['is_storno'] ?? 0) === 1): ?><span class="tag-storno">Storno</span><?php endif; ?>
                        </td>
                        <td style="text-align: right;">
                            <?php
                            $taxAmount = floatval($entry['tax_amount'] ?? 0);
                            $taxRate = floatval($entry['tax_rate'] ?? 0);
                            echo number_format($taxAmount, 2, ',', '.') . ' €';
                            if ($taxRate > 0) {
                                echo ' (' . number_format($taxRate, 2, ',', '.') . '%)';
                            }
                            ?>
                        </td>
                        <td style="text-align: right;" class="income">
                            <?php echo $entry['type'] === 'income' ? number_format($entry['amount'], 2, ',', '.') . ' €' : '-'; ?>
                        </td>
                        <td style="text-align: right;" class="expense">
                            <?php echo $entry['type'] === 'expense' ? number_format($entry['amount'], 2, ',', '.') . ' €' : '-'; ?>
                        </td>
                        <td style="text-align: right;" class="balance">
                            <?php echo number_format($rowBalance, 2, ',', '.'); ?> €
                        </td>
                        <td>
                            <?php if (intval($entry['is_storno'] ?? 0) !== 1): ?>
                                <?php
                                $hasStorno = db()->fetchOne("SELECT id FROM cashbook WHERE storno_of_id = ? LIMIT 1", [$entry['id']]);
                                ?>
                                <?php if (!$hasStorno): ?>
                                    <form method="POST" action="" onsubmit="return confirm('Eintrag wirklich stornieren?');" style="display:inline;">
                                        <input type="hidden" name="storno_id" value="<?php echo intval($entry['id']); ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Storno</button>
                                    </form>
                                <?php else: ?>
                                    <span class="tag-storno">Bereits storniert</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr style="background: #e9ecef; font-weight: bold;">
                    <td></td>
                    <td></td>
                    <td></td>
                    <td>Summen / Endbestand</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td style="text-align: right;" class="income"><?php echo number_format($totalIncome, 2, ',', '.'); ?> €</td>
                    <td style="text-align: right;" class="expense"><?php echo number_format($totalExpense, 2, ',', '.'); ?> €</td>
                    <td style="text-align: right;"><?php echo number_format($closingBalance, 2, ',', '.'); ?> €</td>
                    <td></td>
                </tr>
            </tbody>
        </table>
        
        <!-- Unterschriften -->
        <div class="signature-area">
            <p><strong>Kassabuch für <?php echo $months[$month - 1] . ' ' . $year; ?></strong></p>
            <div class="signature-line">
                <div class="signature-box">
                    Kassierer/in<br>
                    <small>(Unterschrift)</small>
                </div>
                <div class="signature-box">
                    Geschäftsführung<br>
                    <small>(Unterschrift)</small>
                </div>
            </div>
        </div>
        
        <!-- Monatsübersicht -->
        <div class="monthly-overview">
            <h3>📊 Jahresübersicht <?php echo $year; ?></h3>
            <?php foreach ($monthlyOverview as $mo): 
                $moBalance = $mo['income'] - $mo['expense'];
            ?>
                <div class="month-row <?php echo $month == $mo['month'] ? 'active' : ''; ?>">
                    <span><?php echo $months[$mo['month'] - 1]; ?></span>
                    <span style="color: #28a745;">+<?php echo number_format($mo['income'], 2, ',', '.'); ?> €</span>
                    <span style="color: #dc3545;">-<?php echo number_format($mo['expense'], 2, ',', '.'); ?> €</span>
                    <span style="font-weight: bold; color: <?php echo $moBalance >= 0 ? '#28a745' : '#dc3545'; ?>">
                        <?php echo number_format($moBalance, 2, ',', '.'); ?> €
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
