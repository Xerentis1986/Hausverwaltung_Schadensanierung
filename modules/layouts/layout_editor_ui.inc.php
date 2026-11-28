<?php
/**
 * Editor-Oberfläche (Markup)
 * Erwartet: $docTypes, $docType, $templates, $activeLayoutSelection, $layoutBootstrapWarning
 */
$layoutBootstrapWarning = $layoutBootstrapWarning ?? ($warning ?? '');
?>
<div class="layout-wrap">
    <div class="layout-panel">
        <div class="editor-step">
            <h3>1. Beleg & Layout</h3>
            <div class="form-group">
                <label>Belegtyp</label>
                <select id="docTypeSelect">
                    <?php foreach ($docTypes as $k => $lbl): ?>
                        <option value="<?php echo htmlspecialchars($k); ?>" <?php echo $k === $docType ? 'selected' : ''; ?>><?php echo htmlspecialchars($lbl); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Layout-Vorlage</label>
                <select id="templateSelect">
                    <option value="base">Standard (aktuelles Firmendesign)</option>
                    <?php foreach ($templates as $tpl): ?>
                        <?php
                        $tplValue = 'tpl:' . (int)$tpl['id'];
                        $tplLabel = (string)$tpl['name'];
                        if ($activeLayoutSelection === $tplValue) {
                            $tplLabel .= ' ✓ aktiv';
                        }
                        ?>
                        <option value="<?php echo htmlspecialchars($tplValue); ?>" data-id="<?php echo (int)$tpl['id']; ?>" data-name="<?php echo htmlspecialchars($tpl['name']); ?>">
                            <?php echo htmlspecialchars($tplLabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="row">
                <button class="btn btn-secondary" id="btnLoadBase" type="button">Standard-Design laden</button>
                <button class="btn btn-secondary" id="btnNewFromCurrent" type="button">Kopie erstellen</button>
            </div>
            <p class="editor-hint">Die Vorschau rechts entspricht dem späteren Druck/PDF. Beim Standard-Design wird exakt das aktuelle Layout angezeigt.</p>
        </div>

        <div class="editor-step">
            <h3>2. Speichern & Aktivieren</h3>
            <div class="form-group">
                <label>Name für Ihr Layout</label>
                <input id="templateName" type="text" placeholder="z. B. Rechnung modern">
            </div>
            <div class="row">
                <button class="btn btn-primary" id="btnSave" type="button">Layout speichern</button>
                <button class="btn btn-danger" id="btnDelete" type="button">Löschen</button>
            </div>
            <button class="btn btn-success" id="btnActivate" type="button" style="width:100%;margin-top:4px;">Für Druck & PDF aktivieren</button>
        </div>

        <div class="editor-step" id="editToolsPanel">
            <h3>3. Anpassen</h3>
            <div class="mode-pill" style="width:100%;margin-bottom:10px;">
                <label><input type="radio" name="editorMode" id="modePreview" value="preview" checked><span>Vorschau</span></label>
                <label><input type="radio" name="editorMode" id="modeEdit" value="edit"><span>Bearbeiten</span></label>
            </div>
            <p class="editor-hint" id="editModeHint">Im Modus „Bearbeiten“ können Sie Blöcke auf dem Beleg verschieben.</p>
            <label style="display:flex;align-items:center;gap:6px;font-size:13px;margin-bottom:8px;">
                <input type="checkbox" id="showZonesToggle"> Bereiche einblenden (Hilfslinien)
            </label>
            <div class="form-group">
                <label>Beispiel-Daten</label>
                <select id="scenarioSelect">
                    <option value="standard">Normaler Beleg</option>
                    <option value="many_items">Viele Positionen (Seite 2 + Ribbon)</option>
                    <option value="down_payment">Anzahlungsrechnung</option>
                    <option value="zero_tax">0 % USt</option>
                </select>
            </div>
            <label style="font-size:13px;font-weight:600;">Baustein hinzufügen</label>
            <div class="block-palette" style="margin-top:6px;">
                <button class="btn btn-secondary" type="button" data-add="text">Freitext</button>
                <button class="btn btn-secondary" type="button" data-add="line">Trennlinie</button>
                <button class="btn btn-secondary" type="button" data-add="field">Datenfeld</button>
                <button class="btn btn-secondary" type="button" data-add="formula">Summen</button>
                <button class="btn btn-secondary" type="button" data-add="logo">Logo</button>
                <button class="btn btn-secondary" type="button" data-add="image">Bild</button>
                <button class="btn btn-secondary" type="button" data-add="qr">QR-Code</button>
            </div>

            <div class="form-group" style="margin-top:10px;">
                <label>Ausgewählter Baustein</label>
                <select id="propFieldSelect" style="display:none;margin-bottom:6px;">
                    <option value="doc_number">Belegnummer</option>
                    <option value="doc_title">Belegtitel</option>
                    <option value="doc_subline">Untertitel</option>
                    <option value="customer_block">Kundenadresse</option>
                    <option value="company_name">Firmenname</option>
                    <option value="date">Belegdatum</option>
                    <option value="subtotal">Nettobetrag</option>
                    <option value="tax">Steuer</option>
                    <option value="total">Gesamtbetrag</option>
                    <option value="items_table">Positionstabelle</option>
                    <option value="totals">Summenbereich</option>
                    <option value="payment_terms">Zahlungsbedingungen</option>
                </select>
                <div id="propTextPanel">
                    <textarea id="propText" rows="4" placeholder="Textinhalt (je Zeile ein Listenpunkt möglich)"></textarea>
                </div>
            </div>

            <div id="propTextFormatPanel" class="prop-panel">
                <p class="prop-panel-title">Textformatierung</p>
                <div class="prop-format-row">
                    <label>Schrift</label>
                    <input id="propFontSize" type="number" min="6" max="72" value="10" title="Schriftgröße" style="width:64px;">
                    <select id="propFontFamily" title="Schriftart" style="flex:1;">
                        <option value="Arial">Arial</option>
                        <option value="Helvetica">Helvetica</option>
                        <option value="Times New Roman">Times New Roman</option>
                        <option value="Courier New">Courier New</option>
                        <option value="Arial Black">Arial Black</option>
                    </select>
                </div>
                <div class="prop-format-row">
                    <label>Format</label>
                    <div class="prop-toggle-group">
                        <button type="button" class="btn btn-secondary" id="propBold" title="Fett">B</button>
                        <button type="button" class="btn btn-secondary" id="propItalic" title="Kursiv">I</button>
                        <button type="button" class="btn btn-secondary" id="propUnderline" title="Unterstrichen">U</button>
                    </div>
                </div>
                <div class="prop-format-row">
                    <label>Ausrichtung</label>
                    <select id="propTextAlign" style="flex:1;">
                        <option value="left">Links</option>
                        <option value="center">Zentriert</option>
                        <option value="right">Rechts</option>
                        <option value="justify">Blocksatz</option>
                    </select>
                </div>
                <div class="prop-format-row">
                    <label>Liste</label>
                    <select id="propListStyle" style="flex:1;">
                        <option value="none">Keine</option>
                        <option value="bullet">Aufzählung (•)</option>
                        <option value="number">Nummerierung (1.)</option>
                    </select>
                </div>
                <div class="prop-format-row">
                    <label>Farben</label>
                    <input id="propColor" class="prop-color" type="color" value="#2f2f2f" title="Schriftfarbe">
                    <input id="propBgColor" class="prop-color" type="color" value="#ffffff" title="Hintergrundfarbe">
                    <button type="button" class="btn btn-secondary" id="propBgClear" style="flex:0 0 auto;">Hintergrund löschen</button>
                </div>
            </div>

            <div id="propLinePanel" class="prop-panel" style="display:none;">
                <p class="prop-panel-title">Trennlinie</p>
                <div class="prop-format-row">
                    <label>Stärke</label>
                    <input id="propLineWeight" type="number" min="1" max="12" value="1" style="width:72px;"> px
                </div>
                <div class="prop-format-row">
                    <label>Farbe</label>
                    <input id="propLineColor" class="prop-color" type="color" value="#e6e6e6">
                </div>
                <p class="editor-hint">Länge = Breite des Bausteins (am Rand ziehen). Position durch Verschieben.</p>
            </div>

            <div class="row">
                <button class="btn btn-secondary" id="btnApplyProps" type="button">Übernehmen</button>
                <button class="btn btn-danger" id="btnRemoveEl" type="button">Entfernen</button>
            </div>
            <input type="hidden" id="propX"><input type="hidden" id="propY"><input type="hidden" id="propW"><input type="hidden" id="propH">
            <input type="checkbox" id="snapToggle" checked style="display:none"><input type="number" id="snapSize" value="8" style="display:none">
        </div>

        <details class="editor-advanced">
            <summary>Erweitert (Import, Versionen, Technik)</summary>
            <div class="row" style="margin-top:8px;">
                <button class="btn btn-secondary" id="btnExport" type="button">Export</button>
                <button class="btn btn-secondary" id="btnImport" type="button">Import</button>
                <button class="btn btn-secondary" id="btnHistory" type="button">Versionen</button>
                <button class="btn btn-secondary" id="btnValidate" type="button">Prüfen</button>
            </div>
            <button class="btn btn-secondary" id="btnInstallOfferTemplate" type="button" style="width:100%;margin-top:6px;">Musterlayout installieren</button>
            <textarea id="importExportJson" rows="3" placeholder="JSON Import" style="width:100%;margin-top:8px;font-size:11px;"></textarea>
        </details>
    </div>
    <div class="layout-panel" style="padding:0;border:none;background:transparent;">
        <div class="layout-preview-host" id="previewHost">
            <div class="layout-panel" style="margin:20px;">
                <p style="margin:0;color:#64748b;">Vorschau wird geladen …</p>
            </div>
        </div>
    </div>
</div>
