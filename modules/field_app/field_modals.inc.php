<?php
/** Gemeinsame Modals für Field App (Projekt, Dokumente, Vorschau) */
?>
<div class="field-modal-backdrop" id="field-project-modal" aria-hidden="true">
    <div class="field-modal-card">
        <div class="field-modal-head">
            <strong id="field-project-modal-title">Projekt</strong>
            <p class="field-modal-hint" id="field-project-modal-subtitle"></p>
        </div>
        <div class="field-modal-body" id="field-project-modal-body">
            <div id="field-project-modal-deployment"></div>
            <div id="field-project-modal-context"></div>
        </div>
        <div class="field-modal-foot">
            <button type="button" class="btn btn-primary js-field-open-time-from-project" id="field-project-modal-time" style="display:none;">Zeit erfassen</button>
            <button type="button" class="btn btn-secondary" id="field-project-modal-montage" style="display:none;">Montageauftrag</button>
            <button type="button" class="btn btn-secondary" id="btn-close-field-project-modal">Schließen</button>
        </div>
    </div>
</div>

<div class="field-modal-backdrop" id="field-customer-modal" aria-hidden="true">
    <div class="field-modal-card">
        <div class="field-modal-head">
            <strong id="field-customer-modal-title">Kunde</strong>
            <p class="field-modal-hint" id="field-customer-modal-subtitle"></p>
        </div>
        <div class="field-modal-body" id="field-customer-modal-context"></div>
        <div class="field-modal-foot">
            <button type="button" class="btn btn-secondary" id="btn-close-field-customer-modal">Schließen</button>
        </div>
    </div>
</div>

<div class="field-modal-backdrop" id="field-project-docs-modal" aria-hidden="true">
    <div class="field-modal-card">
        <div class="field-modal-head" style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
            <strong>Projektdokumente</strong>
            <button type="button" class="btn btn-secondary btn-sm" id="btn-close-field-project-docs">Schließen</button>
        </div>
        <div class="field-modal-body">
            <div class="field-docs-modal-layout" id="field-project-docs-modal-layout">
                <div>
                    <div class="media-breadcrumb" id="field-project-docs-breadcrumb"></div>
                    <div class="media-list" id="field-project-docs-list"></div>
                </div>
                <div class="media-preview-box" id="field-project-docs-preview" style="display:none;"></div>
            </div>
        </div>
    </div>
</div>

<div class="field-modal-backdrop" id="field-montage-modal" aria-hidden="true">
    <div class="field-modal-card" style="max-width:960px;">
        <div class="field-modal-head">
            <strong id="field-montage-modal-title">Montageauftrag</strong>
            <p class="field-modal-hint" id="field-montage-modal-subtitle"></p>
        </div>
        <div class="field-modal-body">
            <iframe id="field-montage-pdf-frame" title="Montageauftrag PDF" style="width:100%;height:320px;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:12px;"></iframe>
            <div id="field-montage-items" style="margin-bottom:12px;"></div>
            <div class="form-group">
                <label for="field-montage-notes">Eigene Notizen / Rückmeldung</label>
                <textarea id="field-montage-notes" rows="3" placeholder="Bemerkungen vor Ort, offene Punkte …"></textarea>
            </div>
            <div class="form-group">
                <label for="field-montage-status">Status</label>
                <select id="field-montage-status">
                    <option value="released">Freigegeben</option>
                    <option value="completed">Erledigt</option>
                </select>
            </div>
            <div id="field-montage-attachments"></div>
            <div id="field-montage-feedback" class="hint" style="display:none;"></div>
        </div>
        <div class="field-modal-foot">
            <button type="button" class="btn btn-primary" id="btn-save-field-montage">Speichern</button>
            <button type="button" class="btn btn-secondary" id="btn-close-field-montage">Schließen</button>
        </div>
    </div>
</div>

<div class="field-preview-modal" id="field-file-preview-modal" aria-hidden="true">
    <div class="field-preview-modal-card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:10px;">
            <strong id="field-file-preview-title">Vorschau</strong>
            <button type="button" class="btn btn-secondary btn-sm" id="btn-close-field-preview">Schließen</button>
        </div>
        <div id="field-file-preview-body"></div>
    </div>
</div>

<div class="field-modal-backdrop" id="field-time-modal" aria-hidden="true">
    <div class="field-modal-card">
        <div class="field-modal-head">
            <strong id="field-time-modal-title">Zeiterfassung</strong>
            <p class="field-modal-hint" id="field-time-modal-subtitle"></p>
        </div>
        <div class="field-modal-body">
            <form id="field-time-form" class="field-inline-form">
                <div class="form-group">
                    <label for="field-time-project">Projekt</label>
                    <select id="field-time-project" name="project_id">
                        <option value="">— Allgemein / ohne Projekt —</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="field-time-start">Start *</label>
                    <input type="datetime-local" id="field-time-start" name="start_time" required>
                </div>
                <div class="form-group">
                    <label for="field-time-end">Ende</label>
                    <input type="datetime-local" id="field-time-end" name="end_time">
                </div>
                <div class="form-group">
                    <label for="field-time-duration">Dauer (Min.)</label>
                    <input type="number" id="field-time-duration" name="duration_minutes" min="1" step="1" placeholder="falls kein Ende">
                </div>
                <div class="form-group">
                    <label for="field-time-description">Tätigkeit</label>
                    <textarea id="field-time-description" name="description" rows="2"></textarea>
                </div>
                <div class="form-group">
                    <label><input type="checkbox" id="field-time-billable" name="billable" value="1"> Abrechenbar</label>
                </div>
                <div id="field-time-feedback" class="hint" style="display:none;"></div>
            </form>
        </div>
        <div class="field-modal-foot">
            <button type="button" class="btn btn-primary" id="btn-save-field-time">Speichern</button>
            <button type="button" class="btn btn-secondary" id="btn-close-field-time">Schließen</button>
        </div>
    </div>
</div>

<div class="field-modal-backdrop" id="field-expense-modal" aria-hidden="true">
    <div class="field-modal-card">
        <div class="field-modal-head">
            <strong id="field-expense-modal-title">Ausgabe erfassen</strong>
            <p class="field-modal-hint">Nur für Ihre zugewiesenen Projekte</p>
        </div>
        <div class="field-modal-body">
            <form id="field-expense-form" class="field-inline-form" enctype="multipart/form-data">
                <div class="form-group">
                    <label for="field-expense-project">Projekt *</label>
                    <select id="field-expense-project" name="project_id" required></select>
                </div>
                <div class="form-group">
                    <label for="field-expense-date">Datum *</label>
                    <input type="date" id="field-expense-date" name="expense_date" required>
                </div>
                <div class="form-group">
                    <label for="field-expense-amount">Betrag (€) *</label>
                    <input type="number" id="field-expense-amount" name="amount" step="0.01" min="0" required>
                </div>
                <div class="form-group">
                    <label for="field-expense-description">Beschreibung</label>
                    <textarea id="field-expense-description" name="description" rows="2"></textarea>
                </div>
                <div class="form-group">
                    <label for="field-expense-receipt">Beleg (Foto)</label>
                    <input type="file" id="field-expense-receipt" name="receipt_image" accept="image/*,application/pdf">
                </div>
                <div id="field-expense-feedback" class="hint" style="display:none;"></div>
            </form>
        </div>
        <div class="field-modal-foot">
            <button type="button" class="btn btn-primary" id="btn-save-field-expense">Speichern</button>
            <button type="button" class="btn btn-secondary" id="btn-close-field-expense">Schließen</button>
        </div>
    </div>
</div>

<div class="field-modal-backdrop" id="field-maintenance-modal" aria-hidden="true">
    <div class="field-modal-card">
        <div class="field-modal-head">
            <strong id="field-maintenance-modal-title">Wartung erfassen</strong>
            <p class="field-modal-hint" id="field-maintenance-modal-subtitle"></p>
        </div>
        <div class="field-modal-body">
            <form id="field-maintenance-form" class="field-inline-form">
                <input type="hidden" id="field-maintenance-equipment-id" name="equipment_id" value="">
                <div class="form-group">
                    <label for="field-maintenance-date">Datum *</label>
                    <input type="date" id="field-maintenance-date" name="performed_at" required>
                </div>
                <div class="form-group">
                    <label for="field-maintenance-notes">Notizen / Protokoll</label>
                    <textarea id="field-maintenance-notes" name="notes" rows="4"></textarea>
                </div>
                <div id="field-maintenance-feedback" class="hint" style="display:none;"></div>
            </form>
        </div>
        <div class="field-modal-foot">
            <button type="button" class="btn btn-primary" id="btn-save-field-maintenance">Speichern</button>
            <button type="button" class="btn btn-secondary" id="btn-close-field-maintenance">Schließen</button>
        </div>
    </div>
</div>
