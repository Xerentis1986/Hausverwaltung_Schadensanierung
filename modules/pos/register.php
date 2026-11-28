<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/pos.service.class.php';

pos_bootstrap();

if (!PosSettings::isConfigured()) {
    header('Location: ../settings/index.php?tab=hellocash&error=' . urlencode('Bitte HelloCash zuerst konfigurieren.'));
    exit;
}
if (!PosSettings::isFullMode()) {
    header('Location: sync.php');
    exit;
}

pos_layout_start('register', 'Kasse', ['mode' => 'register', 'css_version' => 5]);

?>

        <section class="hc-pos-checkout">
            <header class="hc-pos-checkout-head">
                <h1>Zahlung erstellen</h1>
                <button type="button" class="hc-pos-icon-btn" id="pos-clear" title="Warenkorb leeren">↺</button>
            </header>

            <div class="hc-pos-checkout-toolbar">
                <div class="hc-pos-search-wrap">
                    <span class="hc-pos-search-icon">⌕</span>
                    <input type="search" id="pos-customer" class="hc-pos-input" placeholder="Kunde wählen…" autocomplete="off" list="pos-customer-list">
                    <datalist id="pos-customer-list"></datalist>
                    <input type="hidden" id="pos-customer-id" value="">
                </div>
            </div>

            <div id="pos-cart" class="hc-pos-cart-lines"></div>

            <footer class="hc-pos-checkout-foot">
                <div class="hc-pos-sum-row">
                    <span class="hc-pos-sum-label">Summe:</span>
                    <span class="hc-pos-sum-value" id="pos-total">€ 0,00</span>
                </div>
                <div class="hc-pos-subtotal" id="pos-subtotal"></div>

                <div class="hc-pos-extra-actions">
                    <button type="button" class="hc-pos-action-btn" id="pos-toggle-discount">Rabatt</button>
                    <button type="button" class="hc-pos-action-btn" id="pos-toggle-voucher">Gutschein</button>
                    <button type="button" class="hc-pos-action-btn" id="pos-focus-customer">Kunde wählen</button>
                </div>

                <div class="hc-pos-discount-panel" id="pos-discount-panel" hidden>
                    <label for="pos-discount">Rabatt in %</label>
                    <input type="number" id="pos-discount" class="hc-pos-input hc-pos-input-sm" min="0" max="100" step="0.5" placeholder="0">
                </div>

                <div class="hc-pos-voucher-panel" id="pos-voucher-panel" hidden>
                    <label for="pos-voucher-code">Gutscheincode</label>
                    <div class="hc-pos-voucher-row">
                        <input type="text" id="pos-voucher-code" class="hc-pos-input hc-pos-input-sm" placeholder="GS-XXXXXXXX">
                        <button type="button" class="hc-pos-action-btn" id="pos-apply-voucher">Einlösen</button>
                    </div>
                    <div class="hc-pos-voucher-msg" id="pos-voucher-msg"></div>
                </div>

                <div class="hc-pos-payments">
                    <div id="pos-payment-buttons" class="hc-pos-payment-grid"></div>
                    <select id="pos-payment" hidden></select>
                </div>

                <button type="button" class="hc-pos-checkout-btn" id="pos-checkout">BEZAHLEN</button>
            </footer>
        </section>

        <section class="hc-pos-catalog">
            <div class="hc-pos-catalog-toolbar">
                <div class="hc-pos-search-wrap hc-pos-search-grow">
                    <span class="hc-pos-search-icon">⌕</span>
                    <input type="search" id="pos-search" class="hc-pos-input" placeholder="Nach Artikeln suchen…" autocomplete="off">
                </div>
                <div class="hc-pos-search-wrap hc-pos-scan-wrap">
                    <span class="hc-pos-search-icon">▮▮</span>
                    <input type="text" id="pos-scan" class="hc-pos-input" placeholder="Barcode…" autocomplete="off">
                </div>
            </div>
            <div id="pos-articles" class="hc-pos-grid"></div>
        </section>

<div id="pos-message" class="hc-pos-message hc-pos-message-float" hidden></div>

<?php
pos_layout_end(['mode' => 'register', 'scripts' => ['assets/pos.js?v=6']]);
