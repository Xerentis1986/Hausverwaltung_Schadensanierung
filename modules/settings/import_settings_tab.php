<?php
/**
 * Einstellungen – SharePoint/CSV/Excel-Import
 * Erwartet: $activeTab, $importState, $importPreview, $importResult, $importError
 */
$st = $importState ?? null;
$fields = [];
if (is_array($st) && ($st['type'] ?? '') === 'projects') {
    $fields = SharePointImport::projectFields();
} elseif (is_array($st)) {
    $fields = SharePointImport::customerFields();
}
$map = is_array($st) ? ($st['map'] ?? []) : [];
$headers = is_array($st) ? ($st['headers'] ?? []) : [];
?>
<div class="tab-content <?php echo $activeTab === 'import' ? 'active' : ''; ?>">
    <div class="settings-section">
        <h3>SharePoint / CSV / Excel importieren</h3>
        <p class="hint">
            SharePoint-Listen werden typisch als CSV oder Excel exportiert und hier eingelesen.
            Ablauf: In SharePoint die Liste öffnen → <strong>Exportieren</strong> als CSV oder Excel →
            Datei hier hochladen → Spalten zuordnen → Vorschau prüfen → importieren.
            Duplikate (gleiche Nummer oder Name+PLZ) werden gewarnt und nicht still überschrieben.
        </p>
        <p class="hint">
            Optional: Microsoft-365-Listen direkt lesen (App-Registrierung, Client Credentials).
            Ohne Graph bleibt der CSV/Excel-Weg bestehen.
        </p>
        <?php if (!empty($importError)): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars((string) $importError); ?></div>
        <?php endif; ?>
        <?php if (!empty($importResult['message'])): ?>
            <div class="alert <?php echo !empty($importResult['ok']) ? 'alert-success' : 'alert-error'; ?>">
                <?php echo htmlspecialchars((string) $importResult['message']); ?>
            </div>
            <?php if (!empty($importResult['errors'])): ?>
                <ul class="hint">
                    <?php foreach ($importResult['errors'] as $ie): ?>
                        <li><?php echo htmlspecialchars((string) $ie); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php endif; ?>

        <form method="POST" action="?tab=import" enctype="multipart/form-data">
            <input type="hidden" name="sp_import_upload" value="1">
            <div class="form-row">
                <div class="form-group">
                    <label for="sp_type">Datensatz</label>
                    <select id="sp_type" name="sp_type">
                        <option value="customers" <?php echo (($st['type'] ?? 'customers') === 'customers') ? 'selected' : ''; ?>>Kunden</option>
                        <option value="projects" <?php echo (($st['type'] ?? '') === 'projects') ? 'selected' : ''; ?>>Projekte</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="sp_file">CSV oder XLSX</label>
                    <input type="file" id="sp_file" name="sp_file" accept=".csv,.txt,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Datei einlesen</button>
        </form>
    </div>

    <?php if (is_array($st) && $headers): ?>
    <div class="settings-section">
        <h3>Spaltenzuordnung</h3>
        <p class="hint"><?php echo count($st['rows'] ?? []); ?> Datenzeilen. Leere Zuordnung = Spalte wird ignoriert.</p>
        <form method="POST" action="?tab=import">
            <input type="hidden" name="sp_import_map" value="1">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>CRM-Feld</th>
                        <th>Spalte in der Datei</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($fields as $key => $label): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($label); ?></td>
                        <td>
                            <select name="map[<?php echo htmlspecialchars($key); ?>]">
                                <option value="">– nicht importieren –</option>
                                <?php foreach ($headers as $hi => $hh): ?>
                                    <option value="<?php echo (int) $hi; ?>" <?php echo (string) ($map[$key] ?? '') === (string) $hi ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string) $hh); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <div class="form-group" style="margin-top:12px;">
                <label for="sp_dup">Bei Duplikaten</label>
                <select id="sp_dup" name="on_duplicate">
                    <option value="skip" <?php echo (($st['on_duplicate'] ?? 'skip') === 'skip') ? 'selected' : ''; ?>>Überspringen (empfohlen)</option>
                    <option value="update" <?php echo (($st['on_duplicate'] ?? '') === 'update') ? 'selected' : ''; ?>>Vorhandene aktualisieren</option>
                    <option value="create" <?php echo (($st['on_duplicate'] ?? '') === 'create') ? 'selected' : ''; ?>>Trotzdem neu anlegen</option>
                </select>
            </div>
            <div class="form-actions">
                <button type="submit" name="sp_preview" value="1" class="btn btn-secondary">Vorschau</button>
                <button type="submit" name="sp_execute" value="1" class="btn btn-primary" onclick="return confirm('Import jetzt ausführen? Duplikate gemäß Auswahl behandeln.');">Import starten</button>
                <button type="submit" name="sp_import_cancel" value="1" class="btn btn-secondary" formnovalidate>Abbrechen</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php if (!empty($importPreview['preview'])): ?>
    <div class="settings-section">
        <h3>Vorschau (erste Zeilen)</h3>
        <?php if (!empty($importPreview['duplicates'])): ?>
            <div class="alert alert-error">Duplikate erkannt: <?php echo (int) $importPreview['duplicates']; ?> in der Vorschau. Bitte Zuordnung oder Duplikat-Regel prüfen.</div>
        <?php endif; ?>
        <div class="data-table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Zeile</th>
                        <th>Inhalt</th>
                        <th>Hinweis</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($importPreview['preview'] as $pr): ?>
                    <tr>
                        <td><?php echo (int) $pr['line']; ?></td>
                        <td>
                            <?php
                            $bits = [];
                            foreach (($pr['data'] ?? []) as $dk => $dv) {
                                if (trim((string) $dv) === '') {
                                    continue;
                                }
                                $bits[] = $dk . ': ' . $dv;
                            }
                            echo htmlspecialchars(implode(' · ', array_slice($bits, 0, 8)));
                            ?>
                        </td>
                        <td>
                            <?php if (!empty($pr['duplicate'])): ?><span class="status-badge status-inactive">Duplikat</span><?php endif; ?>
                            <?php if (!empty($pr['error'])): ?><span class="hint"><?php echo htmlspecialchars((string) $pr['error']); ?></span><?php endif; ?>
                            <?php if (empty($pr['duplicate']) && empty($pr['error'])): ?><span class="status-badge status-active">OK</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php
    $g = $graphSettings ?? [];
    $gLists = $graphLists ?? [];
    ?>
    <div class="settings-section">
        <h3>Microsoft 365 / SharePoint (Graph)</h3>
        <p class="hint">
            In Microsoft Entra eine App-Registrierung anlegen, geheime Clientschlüssel erzeugen,
            Anwendungsberechtigung <strong>Sites.Read.All</strong> setzen und Admin-Zustimmung erteilen.
            Tenant-ID, Client-ID und Geheimnis hier hinterlegen. Das Geheimnis wird verschlüsselt gespeichert und nie angezeigt.
            Fallback bleibt CSV/Excel.
        </p>
        <?php if (!empty($g['last_run'])): ?>
            <p class="hint">Letzter Graph-Import: <?php echo htmlspecialchars((string) $g['last_run']); ?> — <?php echo htmlspecialchars((string) ($g['last_message'] ?? '')); ?></p>
        <?php endif; ?>
        <form method="POST" action="?tab=import">
            <input type="hidden" name="save_sp_graph" value="1">
            <div class="form-row">
                <div class="form-group">
                    <label for="sp_graph_tenant_id">Tenant-ID (Verzeichnis)</label>
                    <input type="text" id="sp_graph_tenant_id" name="sp_graph_tenant_id" value="<?php echo htmlspecialchars((string) ($g['tenant_id'] ?? '')); ?>" autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="sp_graph_client_id">Client-ID (Anwendung)</label>
                    <input type="text" id="sp_graph_client_id" name="sp_graph_client_id" value="<?php echo htmlspecialchars((string) ($g['client_id'] ?? '')); ?>" autocomplete="off">
                </div>
            </div>
            <div class="form-group">
                <label for="sp_graph_client_secret">Client-Geheimnis</label>
                <input type="password" id="sp_graph_client_secret" name="sp_graph_client_secret" placeholder="<?php echo !empty($g['has_secret']) ? '•••••••• (gespeichert)' : 'Geheimnis eingeben'; ?>" autocomplete="new-password">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="sp_graph_site_host">SharePoint-Host</label>
                    <input type="text" id="sp_graph_site_host" name="sp_graph_site_host" value="<?php echo htmlspecialchars((string) ($g['site_host'] ?? '')); ?>" placeholder="firma.sharepoint.com">
                </div>
                <div class="form-group">
                    <label for="sp_graph_site_path">Site-Pfad</label>
                    <input type="text" id="sp_graph_site_path" name="sp_graph_site_path" value="<?php echo htmlspecialchars((string) ($g['site_path'] ?? '')); ?>" placeholder="sites/CRM">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="sp_graph_list_customers">Listen-ID Kunden</label>
                    <input type="text" id="sp_graph_list_customers" name="sp_graph_list_customers" value="<?php echo htmlspecialchars((string) ($g['list_customers'] ?? '')); ?>">
                </div>
                <div class="form-group">
                    <label for="sp_graph_list_projects">Listen-ID Projekte</label>
                    <input type="text" id="sp_graph_list_projects" name="sp_graph_list_projects" value="<?php echo htmlspecialchars((string) ($g['list_projects'] ?? '')); ?>">
                </div>
            </div>
            <div class="form-group">
                <label for="sp_graph_on_duplicate">Bei Duplikaten (Wiederholungsimport)</label>
                <select id="sp_graph_on_duplicate" name="sp_graph_on_duplicate">
                    <option value="skip" <?php echo (($g['on_duplicate'] ?? 'skip') === 'skip') ? 'selected' : ''; ?>>Überspringen</option>
                    <option value="update" <?php echo (($g['on_duplicate'] ?? '') === 'update') ? 'selected' : ''; ?>>Aktualisieren</option>
                    <option value="create" <?php echo (($g['on_duplicate'] ?? '') === 'create') ? 'selected' : ''; ?>>Neu anlegen</option>
                </select>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Graph-Verbindung speichern</button>
                <button type="submit" name="test_sp_graph" value="1" class="btn btn-secondary">Verbindung testen / Listen laden</button>
            </div>
        </form>
        <?php if ($gLists !== []): ?>
            <p class="hint">Gefundene Listen (ID in die Felder oben kopieren):</p>
            <ul>
                <?php foreach ($gLists as $gl): ?>
                    <li><?php echo htmlspecialchars((string) ($gl['name'] ?? '')); ?> — <code><?php echo htmlspecialchars((string) ($gl['id'] ?? '')); ?></code></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if (!empty($graphMapHeaders)): ?>
            <form method="POST" action="?tab=import">
                <input type="hidden" name="save_sp_graph_map" value="1">
                <input type="hidden" name="sp_graph_map_type" value="<?php echo htmlspecialchars((string) ($graphMapType ?? 'customers')); ?>">
                <h4>Spaltenzuordnung Graph (<?php echo ($graphMapType ?? '') === 'projects' ? 'Projekte' : 'Kunden'; ?>)</h4>
                <table class="data-table">
                    <thead><tr><th>CRM-Feld</th><th>Graph-Spalte</th></tr></thead>
                    <tbody>
                    <?php
                    $gFields = (($graphMapType ?? '') === 'projects') ? SharePointImport::projectFields() : SharePointImport::customerFields();
                    $gMap = $graphMapValues ?? [];
                    foreach ($gFields as $gk => $glabel):
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($glabel); ?></td>
                            <td>
                                <select name="sp_map[<?php echo htmlspecialchars($gk); ?>]">
                                    <option value="">– nicht importieren –</option>
                                    <?php foreach ($graphMapHeaders as $ghi => $ghh): ?>
                                        <option value="<?php echo (int) $ghi; ?>" <?php echo (string) ($gMap[$gk] ?? '') === (string) $ghi ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars((string) $ghh); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <button type="submit" class="btn btn-primary">Zuordnung speichern</button>
            </form>
        <?php endif; ?>
        <form method="POST" action="?tab=import" style="margin-top:12px;">
            <button type="submit" name="sp_graph_fetch_map" value="customers" class="btn btn-secondary">Kundenliste lesen (Zuordnung)</button>
            <button type="submit" name="sp_graph_fetch_map" value="projects" class="btn btn-secondary">Projektliste lesen (Zuordnung)</button>
            <button type="submit" name="sp_graph_repeat" value="customers" class="btn btn-primary" onclick="return confirm('Kunden jetzt aus Microsoft 365 importieren?');">Wiederholungsimport Kunden</button>
            <button type="submit" name="sp_graph_repeat" value="projects" class="btn btn-primary" onclick="return confirm('Projekte jetzt aus Microsoft 365 importieren?');">Wiederholungsimport Projekte</button>
        </form>
    </div>
</div>
