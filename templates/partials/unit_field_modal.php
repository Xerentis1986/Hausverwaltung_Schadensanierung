<div class="modal-overlay" id="new-unit-modal">
    <div class="modal" style="max-width: 420px;">
        <h3>➕ Neue Einheit anlegen</h3>
        <div class="form-group">
            <label for="new-unit-code">Kürzel *</label>
            <input type="text" id="new-unit-code" maxlength="20" required>
        </div>
        <div class="form-group">
            <label for="new-unit-name">Bezeichnung</label>
            <input type="text" id="new-unit-name" placeholder="Optional, sonst = Kürzel">
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" onclick="closeUnitModal()">Abbrechen</button>
            <button type="button" class="btn btn-primary" onclick="createNewUnit()">Einheit anlegen</button>
        </div>
    </div>
</div>
