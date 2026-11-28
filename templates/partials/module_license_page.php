<?php
/**
 * Gemeinsame Lizenzseite für Kaufmodule (Trial + Kauflizenz)
 *
 * Erwartete Variablen:
 * - $moduleKey, $moduleTheme (pos|mail)
 * - $startTrialField, $resetTrialField
 * - $label, $priceLabel, $priceDisplay, $priceNote
 * - $brandHtml, $brandSubtitle
 * - $trialDays, $trialStatus, $canStartTrial, $canResetTrial
 * - $trialIntro, $trialBullets (array)
 * - $purchaseIntro, $mailSubject
 * - $email, $url
 * - $flashSuccess, $flashError
 */
declare(strict_types=1);

if (!isset($moduleKey, $moduleTheme)) {
    return;
}

$settingsModuleUrl = '../settings/index.php?tab=licenses&module=' . urlencode((string) $moduleKey);
?>
<div class="module-license-wrap">
    <div class="module-license-hero">
        <div class="module-license-brand">
            <?php echo $brandHtml ?? htmlspecialchars((string) $label); ?>
            <?php if (!empty($brandSubtitle)): ?>
            <small><?php echo htmlspecialchars((string) $brandSubtitle); ?></small>
            <?php endif; ?>
        </div>
        <div class="module-license-price">
            <span class="module-license-price-value"><?php echo htmlspecialchars((string) ($priceDisplay ?? $priceLabel)); ?></span>
            <?php if (!empty($priceNote)): ?>
            <span class="module-license-price-note"><?php echo htmlspecialchars((string) $priceNote); ?></span>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($flashSuccess)): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars((string) $flashSuccess); ?></div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars((string) $flashError); ?></div>
    <?php endif; ?>

    <?php if (!License::isLicensed()): ?>
        <div class="alert alert-error">
            Bitte zuerst die <a href="../../license.php">Hauptlizenz</a> von MasterDesk Pro aktivieren.
        </div>
    <?php elseif (($trialStatus['state'] ?? '') === 'expired'): ?>
        <div class="alert alert-error">
            <strong>Testzeitraum abgelaufen</strong><br>
            Ihr <?php echo (int) $trialDays; ?>-tägiger Test ist beendet<?php
            if (!empty($trialStatus['expires_at'])) {
                echo ' (bis ' . htmlspecialchars(date('d.m.Y', strtotime((string) $trialStatus['expires_at']))) . ')';
            }
            ?>.
            Für die weitere Nutzung benötigen Sie eine Kauflizenz für <strong><?php echo htmlspecialchars((string) $priceLabel); ?></strong>.
        </div>
    <?php else: ?>
        <div class="alert alert-error">
            <strong>Kauflizenz erforderlich</strong><br>
            Das Modul <strong><?php echo htmlspecialchars((string) $label); ?></strong> ist nicht lizenziert. Preis: <strong><?php echo htmlspecialchars((string) $priceLabel); ?></strong>
        </div>
    <?php endif; ?>

    <div class="module-license-grid">
        <section class="module-license-card">
            <h3><?php echo (int) $trialDays; ?> Tage kostenlos testen</h3>
            <p><?php echo htmlspecialchars((string) ($trialIntro ?? '')); ?></p>
            <?php if (!empty($trialBullets) && is_array($trialBullets)): ?>
            <ul class="module-license-list">
                <?php foreach ($trialBullets as $bullet): ?>
                <li><?php echo htmlspecialchars((string) $bullet); ?></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <?php if (!empty($canStartTrial)): ?>
                <form method="POST">
                    <input type="hidden" name="<?php echo htmlspecialchars((string) $startTrialField); ?>" value="1">
                    <button type="submit" class="btn btn-primary module-license-btn-accent module-license-btn-lg">
                        <?php echo (int) $trialDays; ?>-Tage-Test starten
                    </button>
                </form>
            <?php elseif (($trialStatus['state'] ?? '') === 'expired'): ?>
                <button type="button" class="btn btn-secondary" disabled>Test bereits genutzt</button>
                <?php if (!empty($canResetTrial)): ?>
                    <form method="POST" style="margin-top:12px;" onsubmit="return confirm('Testzeitraum wirklich zurücksetzen?');">
                        <input type="hidden" name="<?php echo htmlspecialchars((string) $resetTrialField); ?>" value="1">
                        <button type="submit" class="btn btn-secondary btn-sm">Test zurücksetzen</button>
                    </form>
                <?php endif; ?>
            <?php else: ?>
                <button type="button" class="btn btn-secondary" disabled>Hauptlizenz erforderlich</button>
            <?php endif; ?>
        </section>

        <section class="module-license-card">
            <h3>Kauflizenz erwerben</h3>
            <p><?php echo $purchaseIntro ?? ''; ?></p>
            <p class="module-license-actions">
                <?php
                $shopBuyUrl = License::getShopProductUrl((string) $moduleKey);
                ?>
                <a href="<?php echo htmlspecialchars($shopBuyUrl); ?>" target="_blank" rel="noopener" class="btn btn-primary module-license-btn-accent">im Shop kaufen</a>
                <a href="mailto:<?php echo htmlspecialchars((string) $email); ?>?subject=<?php echo rawurlencode((string) ($mailSubject ?? ('Kauflizenz ' . $label))); ?>" class="btn btn-secondary"><?php echo htmlspecialchars((string) $email); ?></a>
            </p>
            <p class="hint">
                Lizenzschlüssel eingeben unter
                <a href="<?php echo htmlspecialchars($settingsModuleUrl); ?>">Einstellungen → Lizenzen</a>.
            </p>
        </section>
    </div>
</div>
