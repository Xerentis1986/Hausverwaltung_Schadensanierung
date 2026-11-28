<?php

/**

 * Auswertungs-PDF – professionelles Layout (TCPDF/dompdf, rein tabellarisch)

 */



const REPORT_PDF_ACCENT = '#1f4e5f';

const REPORT_PDF_PRIMARY = '#1e3a8a';

const REPORT_PDF_TEXT = '#334155';

const REPORT_PDF_MUTED = '#64748b';

const REPORT_PDF_BORDER = '#e2e8f0';



function reportPdfStyles(bool $landscape = false): string {

    $page = $landscape ? 'A4 landscape' : 'A4';



    return '<style>

        @page { margin: 8mm 10mm; size: ' . $page . '; }

        body {

            font-family: helvetica, arial, sans-serif;

            font-size: 9pt;

            color: ' . REPORT_PDF_TEXT . ';

            line-height: 1.4;

            margin: 0;

            padding: 0;

        }

        table { border-collapse: collapse; }

        .t-right { text-align: right; }

        .t-center { text-align: center; }

        .t-muted { color: ' . REPORT_PDF_MUTED . '; }

        .t-bold { font-weight: bold; }

    </style>';

}



function reportPdfLogoHtml(array $company): string {

    if (empty($company['logo'])) {

        return '';

    }

    $path = __DIR__ . '/../../' . ltrim((string) $company['logo'], '/');

    if (!is_file($path)) {

        return '';

    }

    $data = base64_encode((string) file_get_contents($path));

    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

    $mime = in_array($ext, ['jpg', 'jpeg'], true) ? 'jpeg' : ($ext === 'webp' ? 'webp' : 'png');



    return '<img src="data:image/' . $mime . ';base64,' . $data . '" height="42" style="height:42px;" alt="">';

}



function reportPdfStatusBadge(string $status, string $label): string {

    $map = [

        'paid' => ['#dcfce7', '#166534'],

        'accepted' => ['#dcfce7', '#166534'],

        'approved' => ['#dcfce7', '#166534'],

        'booked' => ['#dcfce7', '#166534'],

        'completed' => ['#dcfce7', '#166534'],

        'active' => ['#dcfce7', '#166534'],

        'confirmed' => ['#dcfce7', '#166534'],

        'draft' => ['#fef9c3', '#854d0e'],

        'planning' => ['#fef9c3', '#854d0e'],

        'sent' => ['#e0f2fe', '#075985'],

        'in_progress' => ['#e0f2fe', '#075985'],

        'overdue' => ['#fef9c3', '#854d0e'],

        'on_hold' => ['#fef9c3', '#854d0e'],

        'rejected' => ['#fee2e2', '#991b1b'],

        'cancelled' => ['#fee2e2', '#991b1b'],

    ];

    [$bg, $fg] = $map[$status] ?? ['#f1f5f9', '#475569'];

    $safe = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');



    return '<table cellpadding="2" cellspacing="0"><tr>'

        . '<td bgcolor="' . $bg . '" style="color:' . $fg . ';font-size:7pt;font-weight:bold;">' . $safe . '</td>'

        . '</tr></table>';

}



function reportPdfFormatMetric(string $key, $value): string {

    if (!is_numeric($value)) {

        return htmlspecialchars((string) $value);

    }

    if ($key === 'count') {

        return number_format((float) $value, 0, ',', '.');

    }

    if ($key === 'total_hours') {

        return number_format((float) $value, 2, ',', '.') . ' h';

    }

    if ($key === 'avg_skonto_percent') {

        return number_format((float) $value, 2, ',', '.') . ' %';

    }



    return number_format((float) $value, 2, ',', '.') . ' €';

}



function reportPdfRenderDocument(

    array $company,

    array $config,

    string $reportNumber,

    array $contextMeta,

    array $kpiItems,

    string $contentHtml,

    array $summaryItems,

    ?string $highlightLabel = null

): string {

    $landscape = !empty($config['landscape']);

    $title = (string) ($config['title'] ?? 'AUSWERTUNG');

    $subtitle = (string) ($config['subtitle'] ?? '');

    $companyName = htmlspecialchars((string) ($company['name'] ?? ''), ENT_QUOTES, 'UTF-8');

    $logoHtml = reportPdfLogoHtml($company);



    ob_start();

    ?>

<!DOCTYPE html>

<html lang="de">

<head>

    <meta charset="UTF-8">

    <title><?php echo htmlspecialchars($title); ?></title>

    <?php echo reportPdfStyles($landscape); ?>

</head>

<body>



<table width="100%" cellpadding="0" cellspacing="0">

    <tr><td bgcolor="<?php echo REPORT_PDF_ACCENT; ?>" height="5"></td></tr>

</table>



<table width="100%" cellpadding="0" cellspacing="0" style="margin-top:14px;margin-bottom:16px;">

    <tr>

        <td width="45%" valign="middle">

            <?php if ($logoHtml !== ''): ?>

                <?php echo $logoHtml; ?>

            <?php else: ?>

                <span style="font-size:14pt;font-weight:bold;color:<?php echo REPORT_PDF_PRIMARY; ?>;"><?php echo $companyName; ?></span>

            <?php endif; ?>

        </td>

        <td width="55%" align="right" valign="middle">

            <?php if ($logoHtml !== ''): ?>

                <span style="font-size:10pt;font-weight:bold;color:<?php echo REPORT_PDF_PRIMARY; ?>;"><?php echo $companyName; ?></span><br>

            <?php endif; ?>

            <span style="font-size:8pt;color:<?php echo REPORT_PDF_MUTED; ?>;line-height:1.55;">

                <?php echo htmlspecialchars((string) ($company['street'] ?? '')); ?><br>

                <?php echo htmlspecialchars(trim((string) ($company['zip'] ?? '') . ' ' . (string) ($company['city'] ?? ''))); ?>

                <?php if (!empty($company['phone'])): ?><br>Tel. <?php echo htmlspecialchars((string) $company['phone']); ?><?php endif; ?>

                <?php if (!empty($company['email'])): ?><?php echo !empty($company['phone']) ? ' · ' : '<br>'; ?><?php echo htmlspecialchars((string) $company['email']); ?><?php endif; ?>

            </span>

        </td>

    </tr>

</table>



<table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:12px;">

    <tr bgcolor="<?php echo REPORT_PDF_PRIMARY; ?>">

        <td style="padding:11px 14px;color:#ffffff;font-size:13pt;font-weight:bold;letter-spacing:0.5px;">

            <?php echo htmlspecialchars($title); ?>

        </td>

        <td align="right" style="padding:11px 14px;color:#dbeafe;font-size:8pt;line-height:1.5;">

            <span style="color:#93c5fd;">Bericht-Nr.</span><br>

            <span style="color:#ffffff;font-weight:bold;"><?php echo htmlspecialchars($reportNumber); ?></span><br>

            <span style="color:#93c5fd;">Erstellt am</span><br>

            <span style="color:#ffffff;font-weight:bold;"><?php echo date('d.m.Y'); ?></span>

        </td>

    </tr>

    <?php if ($subtitle !== ''): ?>

    <tr bgcolor="#f8fafc">

        <td colspan="2" style="padding:7px 14px;font-size:8.5pt;color:<?php echo REPORT_PDF_MUTED; ?>;border-bottom:1px solid <?php echo REPORT_PDF_BORDER; ?>;">

            <?php echo htmlspecialchars($subtitle); ?>

        </td>

    </tr>

    <?php endif; ?>

</table>



<?php echo reportPdfRenderContextBar($contextMeta); ?>



<?php if (!empty($kpiItems)): ?>

    <?php echo reportPdfRenderKpiRow($kpiItems, $highlightLabel); ?>

<?php endif; ?>



<?php echo $contentHtml; ?>



<?php if (!empty($summaryItems)): ?>

    <?php echo reportPdfRenderSummaryBlock($summaryItems, $highlightLabel); ?>

<?php endif; ?>



<table width="100%" cellpadding="0" cellspacing="0" style="margin-top:22px;">

    <tr><td bgcolor="<?php echo REPORT_PDF_ACCENT; ?>" height="2"></td></tr>

    <tr>

        <td style="padding-top:8px;font-size:7pt;color:#94a3b8;">

            Erstellt am <?php echo date('d.m.Y H:i'); ?> Uhr · <?php echo $companyName; ?> · CRM Auswertung

        </td>

    </tr>

</table>



</body>

</html>

    <?php

    return ob_get_clean();

}



function reportPdfRenderContextBar(array $meta): string {

    $parts = [];

    $priority = ['Berichtszeitraum', 'Mitarbeiter', 'Projekt', 'Kunde', 'Kategorie', 'Status-Filter', 'Erstellt von'];

    $ordered = [];



    foreach ($priority as $key) {

        if (!empty($meta[$key])) {

            $ordered[$key] = $meta[$key];

        }

    }

    foreach ($meta as $key => $value) {

        if ($value === '' || $value === null || isset($ordered[$key]) || $key === 'Erstellt am' || $key === 'Berichtstyp') {

            continue;

        }

        $ordered[$key] = $value;

    }



    foreach ($ordered as $label => $value) {

        $parts[] = '<b>' . htmlspecialchars($label) . ':</b> ' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

    }

    if (empty($parts)) {

        return '';

    }



    return '<table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:14px;border:1px solid ' . REPORT_PDF_BORDER . ';">'

        . '<tr bgcolor="#ffffff"><td style="padding:8px 12px;font-size:8pt;color:' . REPORT_PDF_TEXT . ';line-height:1.6;">'

        . implode(' &nbsp;|&nbsp; ', $parts)

        . '</td></tr></table>';

}



function reportPdfRenderKpiRow(array $items, ?string $highlightLabel = null): string {

    if (empty($items)) {

        return '';

    }



    $display = array_slice($items, 0, 4);

    $colWidth = (int) floor(100 / count($display));



    $html = '<table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:16px;">';

    $html .= '<tr><td colspan="' . count($display) . '" style="font-size:8pt;font-weight:bold;color:' . REPORT_PDF_PRIMARY . ';padding-bottom:6px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';">Kennzahlen</td></tr>';

    $html .= '<tr>';



    foreach ($display as $item) {

        $isHi = $highlightLabel && ($item['label'] ?? '') === $highlightLabel;

        $bg = $isHi ? '#eef2ff' : '#f8fafc';

        $border = $isHi ? REPORT_PDF_PRIMARY : REPORT_PDF_BORDER;

        $valueColor = $isHi ? REPORT_PDF_PRIMARY : REPORT_PDF_TEXT;



        $html .= '<td width="' . $colWidth . '%" valign="top" style="padding:0 5px 0 0;">';

        $html .= '<table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid ' . $border . ';">';

        $html .= '<tr bgcolor="' . $bg . '"><td style="padding:9px 10px;">';

        $html .= '<span style="font-size:6.5pt;color:' . REPORT_PDF_MUTED . ';text-transform:uppercase;letter-spacing:0.3px;">' . htmlspecialchars($item['label'] ?? '') . '</span><br>';

        $html .= '<span style="font-size:12pt;font-weight:bold;color:' . $valueColor . ';">' . ($item['value'] ?? '') . '</span>';

        $html .= '</td></tr></table></td>';

    }



    $html .= '</tr></table>';



    return $html;

}



function reportPdfRenderSectionTitle(string $title, int $rowCount = 0): string {

    $countHtml = $rowCount > 0

        ? ' <span style="font-size:8pt;font-weight:normal;color:' . REPORT_PDF_MUTED . ';">(' . $rowCount . ' Einträge)</span>'

        : '';



    return '<table width="100%" cellpadding="0" cellspacing="0" style="margin:2px 0 8px 0;">'

        . '<tr><td style="font-size:9.5pt;font-weight:bold;color:' . REPORT_PDF_PRIMARY . ';padding-bottom:5px;border-bottom:2px solid ' . REPORT_PDF_ACCENT . ';">'

        . htmlspecialchars($title) . $countHtml

        . '</td></tr></table>';

}



function reportPdfRenderDataTable(array $headers, array $rows, string $sectionTitle = 'Detailübersicht'): string {

    $html = reportPdfRenderSectionTitle($sectionTitle, count($rows));



    if (empty($rows)) {

        return $html . '<table width="100%" cellpadding="12" cellspacing="0" style="margin-bottom:16px;border:1px solid ' . REPORT_PDF_BORDER . ';">'

            . '<tr bgcolor="#f8fafc"><td class="t-muted">Keine Daten im gewählten Zeitraum.</td></tr></table>';

    }



    $html .= '<table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:16px;border:1px solid ' . REPORT_PDF_BORDER . ';">';

    $html .= '<thead><tr>';

    foreach ($headers as $h) {

        $html .= '<th bgcolor="' . REPORT_PDF_PRIMARY . '" style="color:#ffffff;font-size:8pt;font-weight:bold;padding:8px 6px;border:1px solid ' . REPORT_PDF_PRIMARY . ';">'

            . htmlspecialchars($h) . '</th>';

    }

    $html .= '</tr></thead><tbody>';



    foreach ($rows as $idx => $rowCells) {

        $bg = ($idx % 2 === 1) ? '#f8fafc' : '#ffffff';

        $html .= '<tr>';

        foreach ($rowCells as $cell) {

            $isNum = is_string($cell) && (strpos($cell, '€') !== false || preg_match('/\d[\d.,]*\s*h/u', $cell) || strpos($cell, '%') !== false);

            $allowHtml = is_string($cell) && (strpos($cell, '<table') !== false || strpos($cell, 'badge') !== false);

            $align = $isNum ? 'right' : 'left';

            $html .= '<td bgcolor="' . $bg . '" align="' . $align . '" style="font-size:8pt;padding:7px 6px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';vertical-align:middle;">';

            $html .= $allowHtml ? $cell : htmlspecialchars((string) $cell, ENT_QUOTES, 'UTF-8');

            $html .= '</td>';

        }

        $html .= '</tr>';

    }

    $html .= '</tbody></table>';



    return $html;

}



function reportPdfRenderSummaryBlock(array $items, ?string $highlightLabel = null): string {

    if (empty($items)) {

        return '';

    }



    ob_start();

    ?>

<table width="100%" cellpadding="0" cellspacing="0" style="margin-top:4px;margin-bottom:8px;">

    <tr>

        <td width="52%"></td>

        <td width="48%" valign="top">

            <table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid <?php echo REPORT_PDF_BORDER; ?>;">

                <tr bgcolor="<?php echo REPORT_PDF_PRIMARY; ?>">

                    <td colspan="2" style="font-size:8pt;font-weight:bold;color:#ffffff;padding:7px 10px;">Zusammenfassung</td>

                </tr>

                <?php foreach ($items as $item): ?>

                    <?php $isHi = $highlightLabel && ($item['label'] ?? '') === $highlightLabel; ?>

                <tr bgcolor="<?php echo $isHi ? '#eef2ff' : '#ffffff'; ?>">

                    <td style="font-size:8.5pt;padding:6px 10px;<?php echo $isHi ? 'font-weight:bold;color:' . REPORT_PDF_PRIMARY . ';' : ''; ?>">

                        <?php echo htmlspecialchars($item['label'] ?? ''); ?>

                    </td>

                    <td align="right" style="font-size:8.5pt;padding:6px 10px;<?php echo $isHi ? 'font-weight:bold;color:' . REPORT_PDF_PRIMARY . ';' : ''; ?>">

                        <?php echo $item['value'] ?? ''; ?>

                    </td>

                </tr>

                <?php endforeach; ?>

            </table>

        </td>

    </tr>

</table>

    <?php

    return ob_get_clean();

}



function reportPdfRenderTimesheetDetail(array $groups): string {

    $totalRows = 0;

    foreach ($groups as $group) {

        $totalRows += count($group['rows']);

    }

    $html = reportPdfRenderSectionTitle('Leistungsübersicht nach Mitarbeiter', $totalRows);



    if (empty($groups)) {

        return $html . '<table width="100%" cellpadding="12" cellspacing="0" style="border:1px solid ' . REPORT_PDF_BORDER . ';"><tr bgcolor="#f8fafc"><td class="t-muted">Keine Zeiteinträge.</td></tr></table>';

    }



    $html .= '<table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:16px;border:1px solid ' . REPORT_PDF_BORDER . ';">';

    $html .= '<thead><tr>'

        . '<th bgcolor="' . REPORT_PDF_PRIMARY . '" style="color:#fff;font-size:8pt;padding:8px 5px;border:1px solid ' . REPORT_PDF_PRIMARY . ';" width="22">#</th>'

        . '<th bgcolor="' . REPORT_PDF_PRIMARY . '" style="color:#fff;font-size:8pt;padding:8px 5px;border:1px solid ' . REPORT_PDF_PRIMARY . ';" width="68">Datum</th>'

        . '<th bgcolor="' . REPORT_PDF_PRIMARY . '" style="color:#fff;font-size:8pt;padding:8px 5px;border:1px solid ' . REPORT_PDF_PRIMARY . ';" width="95">Projekt</th>'

        . '<th bgcolor="' . REPORT_PDF_PRIMARY . '" style="color:#fff;font-size:8pt;padding:8px 5px;border:1px solid ' . REPORT_PDF_PRIMARY . ';" width="75">Kunde</th>'

        . '<th bgcolor="' . REPORT_PDF_PRIMARY . '" style="color:#fff;font-size:8pt;padding:8px 5px;border:1px solid ' . REPORT_PDF_PRIMARY . ';">Leistung</th>'

        . '<th bgcolor="' . REPORT_PDF_PRIMARY . '" style="color:#fff;font-size:8pt;padding:8px 5px;border:1px solid ' . REPORT_PDF_PRIMARY . ';" width="40" align="right">Std.</th>'

        . '<th bgcolor="' . REPORT_PDF_PRIMARY . '" style="color:#fff;font-size:8pt;padding:8px 5px;border:1px solid ' . REPORT_PDF_PRIMARY . ';" width="44" align="right">€/h</th>'

        . '<th bgcolor="' . REPORT_PDF_PRIMARY . '" style="color:#fff;font-size:8pt;padding:8px 5px;border:1px solid ' . REPORT_PDF_PRIMARY . ';" width="50" align="right">Betrag</th>'

        . '</tr></thead><tbody>';



    foreach ($groups as $group) {

        $html .= '<tr>'

            . '<td colspan="6" bgcolor="#e8eef6" style="font-size:8.5pt;font-weight:bold;color:' . REPORT_PDF_PRIMARY . ';padding:8px 6px;border-top:2px solid ' . REPORT_PDF_ACCENT . ';border-bottom:1px solid #b8c5d9;">'

            . htmlspecialchars($group['name'] ?: 'Unbekannt') . '</td>'

            . '<td colspan="2" bgcolor="#e8eef6" align="right" style="font-size:8.5pt;font-weight:bold;color:' . REPORT_PDF_PRIMARY . ';padding:8px 6px;border-top:2px solid ' . REPORT_PDF_ACCENT . ';border-bottom:1px solid #b8c5d9;">'

            . number_format($group['hours'], 2, ',', '.') . ' h · '

            . number_format($group['value'], 2, ',', '.') . ' €'

            . '</td></tr>';



        $pos = 1;

        foreach ($group['rows'] as $row) {

            $hours = ($row['duration_minutes'] ?? 0) / 60;

            $value = $hours * ($row['hourly_rate'] ?? 0);

            $project = trim(($row['project_number'] ?? '') . (!empty($row['project_number']) && !empty($row['project_name']) ? ' - ' : '') . ($row['project_name'] ?? ''));

            if ($project === '') {

                $project = '–';

            }

            $timeEnd = !empty($row['end_time']) ? ' – ' . date('H:i', strtotime($row['end_time'])) : '';

            $dateCell = date('d.m.Y', strtotime($row['start_time']))

                . '<br><span style="color:' . REPORT_PDF_MUTED . ';font-size:7pt;">' . date('H:i', strtotime($row['start_time'])) . $timeEnd . '</span>';

            $rowBg = ($pos % 2 === 0) ? '#f8fafc' : '#ffffff';



            $html .= '<tr>';

            $html .= '<td bgcolor="' . $rowBg . '" style="font-size:8pt;padding:6px 5px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';">' . $pos++ . '</td>';

            $html .= '<td bgcolor="' . $rowBg . '" style="font-size:8pt;padding:6px 5px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';">' . $dateCell . '</td>';

            $html .= '<td bgcolor="' . $rowBg . '" style="font-size:8pt;padding:6px 5px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';">' . htmlspecialchars($project) . '</td>';

            $html .= '<td bgcolor="' . $rowBg . '" style="font-size:8pt;padding:6px 5px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';">' . htmlspecialchars($row['company_name'] ?? '–') . '</td>';

            $html .= '<td bgcolor="' . $rowBg . '" style="font-size:8pt;padding:6px 5px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';">' . htmlspecialchars($row['description'] ?? '–') . '</td>';

            $html .= '<td bgcolor="' . $rowBg . '" align="right" style="font-size:8pt;padding:6px 5px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';">' . number_format($hours, 2, ',', '.') . '</td>';

            $html .= '<td bgcolor="' . $rowBg . '" align="right" style="font-size:8pt;padding:6px 5px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';">' . number_format($row['hourly_rate'] ?? 0, 2, ',', '.') . '</td>';

            $html .= '<td bgcolor="' . $rowBg . '" align="right" style="font-size:8pt;padding:6px 5px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';">' . number_format($value, 2, ',', '.') . ' €</td>';

            $html .= '</tr>';

        }



        $html .= '<tr>'

            . '<td colspan="5" bgcolor="#f1f5f9" align="right" style="font-size:8pt;font-weight:bold;color:#475569;padding:6px;border-bottom:2px solid #cbd5e1;">Zwischensumme ' . htmlspecialchars($group['name'] ?: 'Unbekannt') . '</td>'

            . '<td bgcolor="#f1f5f9" align="right" style="font-size:8pt;font-weight:bold;padding:6px;border-bottom:2px solid #cbd5e1;">' . number_format($group['hours'], 2, ',', '.') . '</td>'

            . '<td bgcolor="#f1f5f9" style="padding:6px;border-bottom:2px solid #cbd5e1;"></td>'

            . '<td bgcolor="#f1f5f9" align="right" style="font-size:8pt;font-weight:bold;padding:6px;border-bottom:2px solid #cbd5e1;">' . number_format($group['value'], 2, ',', '.') . ' €</td>'

            . '</tr>';

    }

    $html .= '</tbody></table>';



    return $html;

}



function reportPdfRenderTimesheetOverview(array $groups): string {

    $totalRows = 0;

    foreach ($groups as $group) {

        $totalRows += count($group['rows']);

    }

    $html = reportPdfRenderSectionTitle('Wochenübersicht', $totalRows);



    if (empty($groups)) {

        return $html . '<table width="100%" cellpadding="12" cellspacing="0" style="border:1px solid ' . REPORT_PDF_BORDER . ';"><tr bgcolor="#f8fafc"><td class="t-muted">Keine Daten.</td></tr></table>';

    }



    $html .= '<table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:16px;border:1px solid ' . REPORT_PDF_BORDER . ';">';

    $html .= '<thead><tr>'

        . '<th bgcolor="' . REPORT_PDF_PRIMARY . '" style="color:#fff;font-size:8pt;padding:8px 6px;">Mitarbeiter</th>'

        . '<th bgcolor="' . REPORT_PDF_PRIMARY . '" style="color:#fff;font-size:8pt;padding:8px 6px;" width="80" align="right">Stunden</th>'

        . '<th bgcolor="' . REPORT_PDF_PRIMARY . '" style="color:#fff;font-size:8pt;padding:8px 6px;" width="90" align="right">Wert</th>'

        . '</tr></thead><tbody>';



    foreach ($groups as $group) {

        $html .= '<tr>'

            . '<td colspan="3" bgcolor="#e8eef6" style="font-size:8.5pt;font-weight:bold;color:' . REPORT_PDF_PRIMARY . ';padding:8px 6px;border-top:2px solid ' . REPORT_PDF_ACCENT . ';border-bottom:1px solid #b8c5d9;">'

            . htmlspecialchars($group['label']) . '</td>'

            . '</tr>';



        $idx = 0;

        foreach ($group['rows'] as $row) {

            $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));

            $bg = ($idx++ % 2 === 1) ? '#f8fafc' : '#ffffff';

            $html .= '<tr>'

                . '<td bgcolor="' . $bg . '" style="font-size:8pt;padding:6px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';">' . htmlspecialchars($name) . '</td>'

                . '<td bgcolor="' . $bg . '" align="right" style="font-size:8pt;padding:6px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';">' . number_format($row['hours'] ?? 0, 2, ',', '.') . '</td>'

                . '<td bgcolor="' . $bg . '" align="right" style="font-size:8pt;padding:6px;border-bottom:1px solid ' . REPORT_PDF_BORDER . ';">' . number_format($row['total_value'] ?? 0, 2, ',', '.') . ' €</td>'

                . '</tr>';

        }



        $html .= '<tr>'

            . '<td bgcolor="#f1f5f9" align="right" style="font-size:8pt;font-weight:bold;padding:6px;border-bottom:2px solid #cbd5e1;">Summe ' . htmlspecialchars($group['label']) . '</td>'

            . '<td bgcolor="#f1f5f9" align="right" style="font-size:8pt;font-weight:bold;padding:6px;border-bottom:2px solid #cbd5e1;">' . number_format($group['hours'], 2, ',', '.') . '</td>'

            . '<td bgcolor="#f1f5f9" align="right" style="font-size:8pt;font-weight:bold;padding:6px;border-bottom:2px solid #cbd5e1;">' . number_format($group['value'], 2, ',', '.') . ' €</td>'

            . '</tr>';

    }

    $html .= '</tbody></table>';



    return $html;

}


