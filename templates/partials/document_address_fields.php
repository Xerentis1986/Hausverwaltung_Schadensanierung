<?php
/**
 * Rechnungs- und Lieferadresse für Belegerfassung (Angebot / Auftrag / Rechnung).
 *
 * @var array $entity Zeile mit doc_* Feldern
 * @var string $documentAddressesUrl z. B. ../customers/document_addresses.php
 */
if (!isset($entity) || !is_array($entity)) {
    $entity = [];
}
if (!isset($documentAddressesUrl)) {
    $documentAddressesUrl = '../customers/document_addresses.php';
}
$df = static function ($k) use ($entity) {
    return htmlspecialchars((string)($entity[$k] ?? ''));
};
?>
<div class="form-section document-address-block" style="margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid #e5e7eb;">
    <h3>Rechnungsadresse (auf dem Beleg)</h3>
    <p class="hint" style="margin-bottom: 10px;">Optional. Wenn leer, gilt die Rechnungsadresse aus dem Kundenstamm (Feld „Rechnungsadresse“ oder Hauptadresse). Übernehmen oder frei eingeben.</p>
    <p style="margin-bottom: 12px;">
        <button type="button" class="btn btn-sm btn-secondary doc-addr-fill-billing">Aus Kundenstamm übernehmen (Rechnung)</button>
    </p>
    <div class="form-row">
        <div class="form-group" style="flex: 1; min-width: 220px;">
            <label for="doc_billing_street">Straße</label>
            <input type="text" name="doc_billing_street" id="doc_billing_street" value="<?php echo $df('doc_billing_street'); ?>">
        </div>
    </div>
    <div class="form-row">
        <div class="form-group" style="flex: 0 0 120px;">
            <label for="doc_billing_zip_code">PLZ</label>
            <input type="text" name="doc_billing_zip_code" id="doc_billing_zip_code" value="<?php echo $df('doc_billing_zip_code'); ?>">
        </div>
        <div class="form-group" style="flex: 1; min-width: 160px;">
            <label for="doc_billing_city">Ort</label>
            <input type="text" name="doc_billing_city" id="doc_billing_city" value="<?php echo $df('doc_billing_city'); ?>">
        </div>
        <div class="form-group" style="flex: 1; min-width: 140px;">
            <label for="doc_billing_country">Land</label>
            <input type="text" name="doc_billing_country" id="doc_billing_country" value="<?php echo $df('doc_billing_country'); ?>">
        </div>
    </div>
</div>

<div class="form-section document-address-block" style="margin-top: 1rem;">
    <h3>Lieferadresse (auf dem Beleg)</h3>
    <p class="hint" style="margin-bottom: 10px;">Optional. Wenn leer, gilt die Lieferadresse aus dem Kundenstamm bzw. die Hauptadresse.</p>
    <p style="margin-bottom: 12px;">
        <button type="button" class="btn btn-sm btn-secondary doc-addr-fill-delivery">Aus Kundenstamm übernehmen (Lieferung)</button>
    </p>
    <div class="form-row">
        <div class="form-group" style="flex: 1; min-width: 220px;">
            <label for="doc_delivery_street">Straße</label>
            <input type="text" name="doc_delivery_street" id="doc_delivery_street" value="<?php echo $df('doc_delivery_street'); ?>">
        </div>
    </div>
    <div class="form-row">
        <div class="form-group" style="flex: 0 0 120px;">
            <label for="doc_delivery_zip_code">PLZ</label>
            <input type="text" name="doc_delivery_zip_code" id="doc_delivery_zip_code" value="<?php echo $df('doc_delivery_zip_code'); ?>">
        </div>
        <div class="form-group" style="flex: 1; min-width: 160px;">
            <label for="doc_delivery_city">Ort</label>
            <input type="text" name="doc_delivery_city" id="doc_delivery_city" value="<?php echo $df('doc_delivery_city'); ?>">
        </div>
        <div class="form-group" style="flex: 1; min-width: 140px;">
            <label for="doc_delivery_country">Land</label>
            <input type="text" name="doc_delivery_country" id="doc_delivery_country" value="<?php echo $df('doc_delivery_country'); ?>">
        </div>
    </div>
</div>

<script>
(function () {
    var url = <?php echo json_encode($documentAddressesUrl, JSON_UNESCAPED_SLASHES); ?>;
    function getCustomerId() {
        var el = document.getElementById('customer_id');
        return el ? el.value : '';
    }
    function applySnapshot(part) {
        var cid = getCustomerId();
        if (!cid) {
            alert('Bitte zuerst einen Kunden auswählen.');
            return;
        }
        fetch(url + '?id=' + encodeURIComponent(cid), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.error) {
                    alert(data.error);
                    return;
                }
                var block = part === 'billing' ? data.billing : data.delivery;
                if (!block) return;
                Object.keys(block).forEach(function (k) {
                    var inp = document.querySelector('[name="' + k + '"]');
                    if (inp) inp.value = block[k] || '';
                });
            })
            .catch(function () { alert('Adressen konnten nicht geladen werden.'); });
    }
    document.querySelectorAll('.doc-addr-fill-billing').forEach(function (btn) {
        btn.addEventListener('click', function () { applySnapshot('billing'); });
    });
    document.querySelectorAll('.doc-addr-fill-delivery').forEach(function (btn) {
        btn.addEventListener('click', function () { applySnapshot('delivery'); });
    });
})();
</script>
