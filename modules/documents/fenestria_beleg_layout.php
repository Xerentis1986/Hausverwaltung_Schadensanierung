<?php
/**
 * Fenestria Beleglayout (HTML-Vorschau & document_template)
 */

function fenestriaFormatMoney($amount, $withCurrency = true)
{
    $s = number_format((float) $amount, 2, ',', '.');
    return $withCurrency ? $s . ' EUR' : $s;
}

function fenestriaCompanyReturnLine(array $company)
{
    $parts = array_filter([
        trim((string) ($company['name'] ?? '')),
        trim((string) ($company['street'] ?? '')),
        trim(((string) ($company['zip'] ?? '')) . ' ' . ((string) ($company['city'] ?? ''))),
    ]);
    return implode(' - ', $parts);
}

function fenestriaBuildEpcQrPayload(array $company, $docNumber, $amount)
{
    $beneficiary = mb_substr(preg_replace('/[\r\n]+/', ' ', trim((string) ($company['name'] ?? ''))), 0, 70, 'UTF-8');
    $iban = strtoupper(str_replace(' ', '', trim((string) ($company['iban'] ?? ''))));
    $bic = strtoupper(str_replace(' ', '', trim((string) ($company['bic'] ?? ''))));
    $remittance = mb_substr(preg_replace('/[\r\n]+/', ' ', trim((string) $docNumber)), 0, 140, 'UTF-8');
    $amountStr = number_format((float) $amount, 2, '.', '');
    return implode("\n", ['BCD', '002', '1', 'SCT', $bic, $beneficiary, $iban, 'EUR' . $amountStr, '', $remittance, '']);
}

function fenestriaQrImageUrl($payload)
{
    return 'https://api.qrserver.com/v1/create-qr-code/?size=140x140&margin=0&data=' . rawurlencode($payload);
}

function fenestriaRenderPrintToolbar($pdfUrl, $closeUrl = 'javascript:window.close()')
{
    ob_start();
    ?>
    <div class="fen-no-print fen-toolbar">
        <button type="button" onclick="window.print()">Drucken</button>
        <button type="button" onclick="window.open('<?php echo htmlspecialchars($pdfUrl, ENT_QUOTES, 'UTF-8'); ?>','_blank')">PDF</button>
        <button type="button" onclick="<?php echo htmlspecialchars($closeUrl, ENT_QUOTES, 'UTF-8'); ?>">Schließen</button>
    </div>
    <?php
    return ob_get_clean();
}

function fenestriaRenderLogoHeader(array $company, $assetPrefix = '../../', $embedBase64 = false)
{
    $returnLine = fenestriaCompanyReturnLine($company);
    $logoPath = !empty($company['logo']) ? __DIR__ . '/../../' . ltrim($company['logo'], '/') : '';
    ob_start();
    ?>
    <header class="fen-header">
        <div class="fen-header-left">
            <?php if ($logoPath !== '' && file_exists($logoPath)): ?>
                <?php
                $logoSrc = $embedBase64
                    ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
                    : $assetPrefix . ltrim($company['logo'], '/');
                ?>
                <img class="fen-logo" src="<?php echo htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo">
            <?php else: ?>
                <div class="fen-logo-fallback">
                    <span class="fen-logo-mark">F</span>
                    <span class="fen-logo-text">
                        <strong>Fenestria</strong>
                        <small>FENSTER &amp; TÜREN</small>
                    </span>
                </div>
            <?php endif; ?>
            <?php if ($returnLine !== ''): ?>
                <div class="fen-return-line"><?php echo htmlspecialchars($returnLine); ?></div>
            <?php endif; ?>
        </div>
    </header>
    <?php
    return str_replace(['<div ', '</div>'], ['<div ', '</div>'], ob_get_clean());
}

/**
 * @param array<int,array{label:string,value:string}> $metaRows
 * @param array<int,string> $customerLines
 */
function fenestriaRenderAddressMeta(array $customerLines, array $metaRows, $docNumber, $docNumberLabel = 'Rechnungs-Nr.')
{
    ob_start();
    ?>
    <section class="fen-address-meta">
        <div class="fen-customer">
            <?php foreach ($customerLines as $line): ?>
                <?php if (trim((string) $line) !== ''): ?>
                    <div class="fen-customer-line"><?php echo htmlspecialchars($line); ?></div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <div class="fen-meta">
            <div class="fen-doc-number-label"><?php echo htmlspecialchars($docNumberLabel); ?></div>
            <div class="fen-doc-number"><?php echo htmlspecialchars($docNumber); ?></div>
            <table class="fen-meta-table">
                <?php foreach ($metaRows as $row): ?>
                    <?php if (trim((string) ($row['value'] ?? '')) !== ''): ?>
                    <tr>
                        <td class="fen-meta-label"><?php echo htmlspecialchars($row['label']); ?></td>
                        <td class="fen-meta-value"><?php echo htmlspecialchars($row['value']); ?></td>
                    </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            </table>
        </div>
    </section>
    <?php
    return str_replace(['<div ', '</div>'], ['<div ', '</div>'], ob_get_clean());
}

function fenestriaRenderSubject($subject, $introHtml = '')
{
    $defaultIntro = '<p>Sehr geehrte Damen und Herren,</p><p>vielen Dank für Ihren Auftrag. Wir erlauben uns, Ihnen folgende Leistungen in Rechnung zu stellen:</p>';
    ob_start();
    ?>
    <h1 class="fen-subject"><?php echo htmlspecialchars($subject); ?></h1>
    <div class="fen-intro"><?php echo $introHtml !== '' ? $introHtml : $defaultIntro; ?></div>
    <?php
    return ob_get_clean();
}

function fenestriaRenderPaymentQrHtml(array $company, $docNumber, $amount)
{
    if (empty($company['iban']) || (float) $amount <= 0) {
        return '';
    }
    $payload = fenestriaBuildEpcQrPayload($company, $docNumber, $amount);
    ob_start();
    ?>
    <div class="fen-qr-wrap">
        <img src="<?php echo htmlspecialchars(fenestriaQrImageUrl($payload), ENT_QUOTES, 'UTF-8'); ?>" alt="Zahlungs-QR" class="fen-qr-img">
        <div class="fen-qr-caption">QR-Code für Überweisung</div>
    </div>
    <?php
    return str_replace(['<div ', '</div>'], ['<div ', '</div>'], ob_get_clean());
}

function fenestriaRenderTotalsBlock($netLabel, $netAmount, $grossLabel, $grossAmount, $taxNote = '', $paymentTerms = '', $qrHtml = '')
{
    ob_start();
    ?>
    <div class="fen-totals-area">
        <div class="fen-total-bar">
            <span><?php echo htmlspecialchars($netLabel); ?></span>
            <span><?php echo htmlspecialchars(fenestriaFormatMoney($netAmount)); ?></span>
        </div>
        <?php if ($taxNote !== ''): ?>
            <div class="fen-tax-note"><?php echo nl2br(htmlspecialchars($taxNote)); ?></div>
        <?php endif; ?>
        <div class="fen-total-bar fen-total-bar-strong">
            <span><?php echo htmlspecialchars($grossLabel); ?></span>
            <span><?php echo htmlspecialchars(fenestriaFormatMoney($grossAmount)); ?></span>
        </div>
        <?php if ($paymentTerms !== ''): ?>
            <p class="fen-payment-terms"><strong>Zahlungsbedingungen:</strong> <?php echo htmlspecialchars($paymentTerms); ?></p>
        <?php endif; ?>
        <?php if ($qrHtml !== ''): ?>
            <div class="fen-qr-row"><?php echo $qrHtml; ?></div>
        <?php endif; ?>
    </div>
    <?php
    return str_replace(['<div ', '</div>'], ['<div ', '</div>'], ob_get_clean());
}

function fenestriaRenderFooter(array $company, $page = 1, $totalPages = 1)
{
    ob_start();
    ?>
    <footer class="fen-footer">
        <div class="fen-footer-col">
            <strong><?php echo htmlspecialchars($company['name'] ?? ''); ?></strong><br>
            <?php echo htmlspecialchars($company['street'] ?? ''); ?><br>
            <?php echo htmlspecialchars(trim(($company['zip'] ?? '') . ' ' . ($company['city'] ?? ''))); ?>
        </div>
        <div class="fen-footer-col">
            <?php if (!empty($company['phone'])): ?>Telefon: <?php echo htmlspecialchars($company['phone']); ?><br><?php endif; ?>
            <?php if (!empty($company['email'])): ?>E-Mail: <?php echo htmlspecialchars($company['email']); ?><br><?php endif; ?>
            <?php if (!empty($company['website'])): ?>Web: <?php echo htmlspecialchars($company['website']); ?><br><?php endif; ?>
            <?php if (!empty($company['city'])): ?><?php echo htmlspecialchars($company['city']); ?><br><?php endif; ?>
            <?php if (!empty($company['vat_id'])): ?>USt.-ID: <?php echo htmlspecialchars($company['vat_id']); ?><?php endif; ?>
        </div>
        <div class="fen-footer-col">
            <?php if (!empty($company['bank'])): ?><?php echo htmlspecialchars($company['bank']); ?><br><?php endif; ?>
            <?php if (!empty($company['iban'])): ?>IBAN: <?php echo htmlspecialchars($company['iban']); ?><br><?php endif; ?>
            <?php if (!empty($company['bic'])): ?>BIC: <?php echo htmlspecialchars($company['bic']); ?><?php endif; ?>
        </div>
        <div class="fen-page-no">Seite <?php echo (int) $page; ?> von <?php echo (int) $totalPages; ?></div>
    </footer>
    <?php
    return str_replace(['<div ', '</div>'], ['<div ', '</div>'], ob_get_clean());
}
