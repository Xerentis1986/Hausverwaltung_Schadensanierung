<?php
/**
 * Servicevertrag – Druckansicht (HTML, druckbar / PDF über Browser)
 */
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/License.php';
require_once __DIR__ . '/servicevertraege.service.class.php';

initDatabase();
Auth::requireLogin();
License::enforceModule('servicevertraege');

$id = (int) ($_GET['id'] ?? 0);
$contract = $id > 0 ? ServicevertraegeService::getContract($id) : null;
if (!$contract) {
    die('Servicevertrag nicht gefunden.');
}

$company = [];
if (is_file(__DIR__ . '/../settings/settings.class.php')) {
    require_once __DIR__ . '/../settings/settings.class.php';
    if (class_exists('Settings') && method_exists('Settings', 'getCompanyData')) {
        $company = Settings::getCompanyData() ?: [];
    }
}

$kunde = ServicevertraegeService::customerLabel($contract);
$objekt = trim((string) ($contract['equipment_name'] ?? '')) ?: '—';
$status = ServicevertraegeService::statusLabel((string) ($contract['status'] ?? ''));
$body = ServicevertraegeService::sanitizeBodyHtml((string) ($contract['body_html'] ?? ''));
$items = $contract['items'] ?? [];
$fee = isset($contract['annual_fee']) && $contract['annual_fee'] !== null
    ? ServicevertraegeService::formatMoney((float) $contract['annual_fee'])
    : '—';
$validFrom = !empty($contract['valid_from']) ? date('d.m.Y', strtotime((string) $contract['valid_from'])) : '—';
$validTo = !empty($contract['valid_to']) ? date('d.m.Y', strtotime((string) $contract['valid_to'])) : 'unbefristet';
$nextDue = !empty($contract['next_due']) ? date('d.m.Y', strtotime((string) $contract['next_due'])) : '—';

header('Cache-Control: no-store, no-cache, must-revalidate');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Servicevertrag <?php echo htmlspecialchars((string) $contract['number']); ?></title>
    <style>
        :root { --ink:#1a1a1a; --muted:#555; --line:#ccc; --accent:#0f766e; }
        * { box-sizing: border-box; }
        body { font-family: Georgia, "Times New Roman", serif; color: var(--ink); margin: 0; padding: 2rem; background: #f5f5f5; line-height: 1.45; }
        .sheet { max-width: 820px; margin: 0 auto; background: #fff; padding: 2.5rem 2.75rem; box-shadow: 0 1px 8px rgba(0,0,0,.08); }
        .toolbar { max-width: 820px; margin: 0 auto 1rem; display: flex; gap: .75rem; flex-wrap: wrap; }
        .toolbar button, .toolbar a { font-family: system-ui, sans-serif; font-size: .9rem; padding: .5rem 1rem; border: 1px solid #ccc; background: #fff; border-radius: 4px; cursor: pointer; text-decoration: none; color: inherit; }
        .toolbar button { background: var(--accent); color: #fff; border-color: var(--accent); }
        .head { display: flex; justify-content: space-between; gap: 1.5rem; border-bottom: 2px solid var(--accent); padding-bottom: 1rem; margin-bottom: 1.5rem; }
        .head h1 { font-size: 1.45rem; margin: 0 0 .35rem; color: var(--accent); font-family: system-ui, sans-serif; }
        .meta { font-family: system-ui, sans-serif; font-size: .88rem; color: var(--muted); }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem 2rem; margin-bottom: 1.5rem; font-family: system-ui, sans-serif; font-size: .92rem; }
        .grid strong { display: block; font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); margin-bottom: .15rem; }
        .body { margin: 1.5rem 0; }
        .body h2 { font-size: 1.15rem; margin: 1.25rem 0 .5rem; }
        .body h3 { font-size: 1.02rem; margin: 1rem 0 .4rem; }
        table { width: 100%; border-collapse: collapse; margin: 1rem 0 1.5rem; font-family: system-ui, sans-serif; font-size: .9rem; }
        th, td { border-bottom: 1px solid var(--line); padding: .55rem .4rem; text-align: left; }
        th { font-size: .75rem; text-transform: uppercase; color: var(--muted); }
        .notes { font-family: system-ui, sans-serif; font-size: .9rem; color: var(--muted); margin-top: 1.5rem; white-space: pre-wrap; }
        .sign { margin-top: 3rem; display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; font-family: system-ui, sans-serif; font-size: .9rem; }
        .sign .line { border-top: 1px solid #333; margin-top: 3rem; padding-top: .4rem; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { box-shadow: none; max-width: none; padding: 0; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <button type="button" onclick="window.print()">Drucken / PDF</button>
    <a href="../maintenance/index.php?tab=contracts&amp;edit=<?php echo (int) $contract['id']; ?>">Zurück zum Bearbeiten</a>
</div>
<div class="sheet">
    <div class="head">
        <div>
            <h1>Servicevertrag</h1>
            <div class="meta">
                <?php echo htmlspecialchars((string) $contract['number']); ?>
                <?php if (!empty($contract['contract_type'])): ?>
                    · <?php echo htmlspecialchars((string) $contract['contract_type']); ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="meta" style="text-align:right;">
            <?php if (!empty($company['company_name'])): ?>
                <strong><?php echo htmlspecialchars((string) $company['company_name']); ?></strong><br>
            <?php endif; ?>
            <?php if (!empty($company['street'])): echo htmlspecialchars((string) $company['street']) . '<br>'; endif; ?>
            <?php
            $zc = trim(($company['zip_code'] ?? '') . ' ' . ($company['city'] ?? ''));
            if ($zc !== '') {
                echo htmlspecialchars($zc) . '<br>';
            }
            ?>
            Status: <?php echo htmlspecialchars($status); ?>
        </div>
    </div>

    <h2 style="font-family:system-ui,sans-serif;font-size:1.2rem;margin:0 0 1rem;">
        <?php echo htmlspecialchars((string) $contract['title']); ?>
    </h2>

    <div class="grid">
        <div>
            <strong>Kunde</strong>
            <?php echo htmlspecialchars($kunde); ?><br>
            <?php if (!empty($contract['street'])): echo htmlspecialchars((string) $contract['street']) . '<br>'; endif; ?>
            <?php
            $cz = trim(($contract['zip_code'] ?? '') . ' ' . ($contract['city'] ?? ''));
            if ($cz !== '') {
                echo htmlspecialchars($cz);
            }
            ?>
        </div>
        <div>
            <strong>Objekt</strong>
            <?php echo htmlspecialchars($objekt); ?>
            <?php if (!empty($contract['equipment_location'])): ?>
                <br><span class="meta"><?php echo htmlspecialchars((string) $contract['equipment_location']); ?></span>
            <?php endif; ?>
        </div>
        <div>
            <strong>Laufzeit</strong>
            <?php echo htmlspecialchars($validFrom); ?> – <?php echo htmlspecialchars($validTo); ?>
        </div>
        <div>
            <strong>Intervall / nächste Fälligkeit</strong>
            alle <?php echo (int) ($contract['interval_months'] ?? 12); ?> Monate<br>
            Nächste Fälligkeit: <?php echo htmlspecialchars($nextDue); ?>
        </div>
        <div>
            <strong>Vergütung / Konditionen</strong>
            <?php echo htmlspecialchars($fee); ?>
            <?php if (!empty($contract['conditions_text'])): ?>
                <br><?php echo nl2br(htmlspecialchars((string) $contract['conditions_text'])); ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($items !== []): ?>
    <table>
        <thead>
            <tr>
                <th>Leistung</th>
                <th>Menge</th>
                <th>Einheit</th>
                <th>Preis</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($items as $it): ?>
            <tr>
                <td><?php echo htmlspecialchars((string) $it['description']); ?></td>
                <td><?php echo htmlspecialchars(rtrim(rtrim(number_format((float) $it['qty'], 2, ',', '.'), '0'), ',')); ?></td>
                <td><?php echo htmlspecialchars((string) ($it['unit'] ?? '')); ?></td>
                <td><?php echo $it['unit_price'] !== null && $it['unit_price'] !== ''
                    ? htmlspecialchars(ServicevertraegeService::formatMoney((float) $it['unit_price']))
                    : '—'; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <?php if ($body !== ''): ?>
        <div class="body"><?php echo $body; ?></div>
    <?php endif; ?>

    <?php if (!empty($contract['notes'])): ?>
        <div class="notes"><strong>Interne Notizen (nicht zwingend Teil des Vertragsdokuments):</strong><br>
            <?php echo nl2br(htmlspecialchars((string) $contract['notes'])); ?>
        </div>
    <?php endif; ?>

    <div class="sign">
        <div>
            <div class="line">Auftragnehmer / Datum, Unterschrift</div>
        </div>
        <div>
            <div class="line">Kunde / Datum, Unterschrift</div>
        </div>
    </div>
</div>
</body>
</html>
