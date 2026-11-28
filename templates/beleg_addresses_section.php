<?php
/** @var array $doc Belegdaten (invoice, offer, order, …) */
$doc = $doc ?? [];
?>
<div class="form-section beleg-addresses-section" style="margin-top: 20px;">
    <h3>Adressen auf dem Beleg</h3>
    <p class="hint">Optional abweichende Adressen. Leer lassen = Standard vom Kunden/Projekt. Mit den Buttons können Sie Adressen übernehmen.</p>

    <div class="address-block" style="margin-bottom: 20px; padding: 16px; border: 1px solid var(--border-color, #ddd); border-radius: 8px;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:12px;">
            <h4 style="margin:0;">Rechnungsadresse</h4>
            <button type="button" class="btn btn-sm btn-secondary btn-load-customer-billing">Vom Kunden (Rechnungsadresse)</button>
        </div>
        <div class="form-row">
            <div class="form-group"><label>Firma</label><input type="text" name="doc_billing_company" value="<?php echo htmlspecialchars($doc['doc_billing_company'] ?? ''); ?>"></div>
            <div class="form-group"><label>Ansprechpartner</label><input type="text" name="doc_billing_contact" value="<?php echo htmlspecialchars($doc['doc_billing_contact'] ?? ''); ?>"></div>
        </div>
        <div class="form-group"><label>Straße</label><input type="text" name="doc_billing_street" value="<?php echo htmlspecialchars($doc['doc_billing_street'] ?? ''); ?>"></div>
        <div class="form-row">
            <div class="form-group"><label>PLZ</label><input type="text" name="doc_billing_zip_code" value="<?php echo htmlspecialchars($doc['doc_billing_zip_code'] ?? ''); ?>"></div>
            <div class="form-group"><label>Ort</label><input type="text" name="doc_billing_city" value="<?php echo htmlspecialchars($doc['doc_billing_city'] ?? ''); ?>"></div>
        </div>
    </div>

    <div class="address-block" style="margin-bottom: 20px; padding: 16px; border: 1px solid var(--border-color, #ddd); border-radius: 8px;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:12px;">
            <h4 style="margin:0;">Lieferadresse</h4>
            <div style="display:flex; flex-wrap:wrap; gap:8px;">
                <button type="button" class="btn btn-sm btn-secondary btn-load-customer-delivery">Kundenadresse</button>
                <button type="button" class="btn btn-sm btn-secondary btn-load-project-delivery">Projektadresse</button>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group"><label>Firma</label><input type="text" name="doc_delivery_company" value="<?php echo htmlspecialchars($doc['doc_delivery_company'] ?? ''); ?>"></div>
            <div class="form-group"><label>Ansprechpartner</label><input type="text" name="doc_delivery_contact" value="<?php echo htmlspecialchars($doc['doc_delivery_contact'] ?? ''); ?>"></div>
        </div>
        <div class="form-group"><label>Straße</label><input type="text" name="doc_delivery_street" value="<?php echo htmlspecialchars($doc['doc_delivery_street'] ?? ''); ?>"></div>
        <div class="form-row">
            <div class="form-group"><label>PLZ</label><input type="text" name="doc_delivery_zip_code" value="<?php echo htmlspecialchars($doc['doc_delivery_zip_code'] ?? ''); ?>"></div>
            <div class="form-group"><label>Ort</label><input type="text" name="doc_delivery_city" value="<?php echo htmlspecialchars($doc['doc_delivery_city'] ?? ''); ?>"></div>
        </div>
    </div>

    <div class="address-block" style="padding: 16px; border: 1px solid var(--border-color, #ddd); border-radius: 8px;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:12px;">
            <h4 style="margin:0;">Projektadresse (Einsatzort)</h4>
            <button type="button" class="btn btn-sm btn-secondary btn-load-project-site">Vom Projekt übernehmen</button>
        </div>
        <div class="form-group"><label>Straße</label><input type="text" name="doc_site_street" value="<?php echo htmlspecialchars($doc['doc_site_street'] ?? ''); ?>"></div>
        <div class="form-row">
            <div class="form-group"><label>PLZ</label><input type="text" name="doc_site_zip_code" value="<?php echo htmlspecialchars($doc['doc_site_zip_code'] ?? ''); ?>"></div>
            <div class="form-group"><label>Ort</label><input type="text" name="doc_site_city" value="<?php echo htmlspecialchars($doc['doc_site_city'] ?? ''); ?>"></div>
        </div>
    </div>
</div>
