<div class="modal-overlay" id="new-customer-modal">
    <div class="modal" style="max-width: 720px;">
        <h3>➕ Neuen Kunden anlegen</h3>
        <p>Kunde direkt aus der Belegerfassung erstellen.</p>

        <div class="form-row">
            <div class="form-group" style="flex:0 0 180px;">
                <label for="new-customer-type">Kundentyp</label>
                <select id="new-customer-type">
                    <option value="private">Privat (B2C)</option>
                    <option value="b2b">Gewerbe / Firma (B2B)</option>
                </select>
            </div>
            <div class="form-group" style="flex:1;">
                <label for="new-customer-company">Firmenname</label>
                <input type="text" id="new-customer-company" placeholder="Optional bei Privatkunden">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group" style="flex:0 0 120px;">
                <label for="new-customer-salutation">Anrede</label>
                <select id="new-customer-salutation">
                    <option value="">-</option>
                    <option value="Herr">Herr</option>
                    <option value="Frau">Frau</option>
                    <option value="Divers">Divers</option>
                </select>
            </div>
            <div class="form-group">
                <label for="new-customer-first-name">Vorname</label>
                <input type="text" id="new-customer-first-name">
            </div>
            <div class="form-group">
                <label for="new-customer-last-name">Nachname</label>
                <input type="text" id="new-customer-last-name">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="new-customer-street">Straße</label>
                <input type="text" id="new-customer-street">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group" style="flex:0 0 140px;">
                <label for="new-customer-zip">PLZ</label>
                <input type="text" id="new-customer-zip">
            </div>
            <div class="form-group">
                <label for="new-customer-city">Ort</label>
                <input type="text" id="new-customer-city">
            </div>
            <div class="form-group" style="flex:0 0 160px;">
                <label for="new-customer-country">Land</label>
                <input type="text" id="new-customer-country" value="Österreich">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="new-customer-email">E-Mail</label>
                <input type="email" id="new-customer-email">
            </div>
            <div class="form-group">
                <label for="new-customer-phone">Telefon</label>
                <input type="tel" id="new-customer-phone">
            </div>
        </div>

        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" onclick="closeCustomerModal()">Abbrechen</button>
            <button type="button" class="btn btn-primary" onclick="createNewCustomer()">Kunde anlegen</button>
        </div>
    </div>
</div>

<?php include __DIR__ . '/unit_field_modal.php'; ?>
