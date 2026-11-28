<?php
/** @var string $addressLabel */
/** @var array|null $address */
/** @var bool $addressCompact */
/** @var bool $addressFullWidth */
/** @var bool $addressEqualHeight */
/** @var bool $addressMatchBillingWidth */
$addressLabel = $addressLabel ?? '';
$address = $address ?? null;
$addressCompact = !empty($addressCompact);
$addressFullWidth = !empty($addressFullWidth);
$addressEqualHeight = !empty($addressEqualHeight);
$addressMatchBillingWidth = !empty($addressMatchBillingWidth);
if (!$address || empty(BelegAddressHelper::formatAddressLines($address))) {
    return;
}
$heightClass = ($addressFullWidth && $addressEqualHeight) ? ' h-full' : ' h-auto';
if ($addressMatchBillingWidth) {
    $cardClass = $addressCompact
        ? 'block w-full min-w-0 p-4 bg-surface-container-low rounded-xl h-auto'
        : 'block w-full min-w-0 p-8 bg-surface-container-low rounded-2xl h-auto';
} elseif ($addressFullWidth) {
    $cardClass = $addressCompact ? 'block w-full p-4 bg-surface-container-low rounded-xl' . $heightClass : 'block w-full p-8 bg-surface-container-low rounded-2xl' . $heightClass;
} else {
    $cardClass = $addressCompact
        ? 'inline-block w-fit max-w-full p-4 bg-surface-container-low rounded-xl h-auto'
        : 'inline-block w-fit max-w-full p-8 bg-surface-container-low rounded-2xl h-auto';
}
$labelClass = $addressCompact ? 'text-[9px] font-black text-primary uppercase tracking-[0.15em] mb-2' : 'text-[10px] font-black text-primary uppercase tracking-[0.2em] mb-4';
$companyClass = $addressCompact ? 'font-bold text-sm' : 'font-bold text-lg';
$textClass = $addressCompact ? 'text-sm' : '';
$lineClass = ($addressFullWidth || $addressMatchBillingWidth) ? '' : 'whitespace-nowrap';
?>
<div class="<?php echo $cardClass; ?>">
    <p class="<?php echo $labelClass; ?> <?php echo $lineClass; ?>"><?php echo htmlspecialchars($addressLabel); ?></p>
    <div class="space-y-0.5 text-on-surface <?php echo $textClass; ?>">
        <?php if (!empty($address['company'])): ?>
            <p class="<?php echo $companyClass; ?> <?php echo $lineClass; ?>"><?php echo htmlspecialchars($address['company']); ?></p>
        <?php endif; ?>
        <?php if (!empty($address['contact'])): ?>
            <p class="<?php echo $lineClass; ?>"><?php echo htmlspecialchars($address['contact']); ?></p>
        <?php endif; ?>
        <?php if (!empty($address['street'])): ?>
            <p class="<?php echo $lineClass; ?>"><?php echo htmlspecialchars($address['street']); ?></p>
        <?php endif; ?>
        <?php
        $zipLine = trim(($address['zip_code'] ?? '') . ' ' . ($address['city'] ?? ''));
        if ($zipLine !== ''):
        ?>
            <p class="<?php echo $lineClass; ?>"><?php echo htmlspecialchars($zipLine); ?></p>
        <?php endif; ?>
    </div>
</div>
