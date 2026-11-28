<?php
require_once __DIR__ . '/../../includes/document_items_helpers.php';
document_items_load_modal_data();
?>
<div class="modal-overlay" id="new-article-modal">
    <div class="modal" style="max-width: 900px;">
        <h3>➕ Neuen Artikel anlegen</h3>
        <p>Artikel direkt mit den wichtigsten Stammdaten erfassen.</p>

        <div class="form-row">
            <div class="form-group" style="flex: 1;">
                <label for="new-article-name">Bezeichnung *</label>
                <input type="text" id="new-article-name" required>
            </div>
            <div class="form-group" style="flex: 0 0 220px;">
                <label for="new-article-number">Artikelnummer</label>
                <input type="text" id="new-article-number" placeholder="z. B. 0001, ART-12/A" maxlength="50" title="Freitext, leer = automatische Vergabe">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="new-article-description">Beschreibung</label>
                <textarea id="new-article-description" rows="2"></textarea>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group" style="flex: 0 0 180px;">
                <label for="new-article-unit">Einheit</label>
                <select id="new-article-unit">
                    <?php
                    $modalDefaultUnit = $defaultArticleUnit ?? 'Stk';
                    foreach (($articleUnits ?? []) as $unitRow):
                    ?>
                        <option value="<?php echo htmlspecialchars((string)$unitRow['code']); ?>" <?php echo ($unitRow['code'] ?? '') === $modalDefaultUnit ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars((string)$unitRow['code'] . ' – ' . (string)$unitRow['name']); ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if (empty($articleUnits)): ?>
                        <option value="Stk" selected>Stk – Stück</option>
                    <?php endif; ?>
                </select>
            </div>
            <div class="form-group" style="flex: 0 0 180px;">
                <label for="new-article-tax-rate">MwSt. (%)</label>
                <input type="number" id="new-article-tax-rate" step="0.01" value="<?php echo htmlspecialchars((string)$defaultTaxRate); ?>">
            </div>
            <div class="form-group">
                <label for="new-article-category">Kategorie</label>
                <select id="new-article-category">
                    <option value="">— keine —</option>
                    <?php foreach ($articleCategories as $cat): ?>
                        <option value="<?php echo (int)$cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="new-article-supplier">Lieferant</label>
                <select id="new-article-supplier">
                    <option value="">— keiner —</option>
                    <?php foreach ($articleSuppliers as $sup): ?>
                        <option value="<?php echo (int)$sup['id']; ?>"><?php echo htmlspecialchars($sup['company_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group" style="flex: 0 0 220px;">
                <label for="new-article-barcode">EAN / GTIN</label>
                <input type="text" id="new-article-barcode" placeholder="z. B. 4006381333931">
            </div>
            <div class="form-group" style="flex: 0 0 240px;">
                <label for="new-article-supplier-number">Lieferanten-Artikelnr.</label>
                <input type="text" id="new-article-supplier-number">
            </div>
            <div class="form-group">
                <label for="new-article-storage-location">Lagerort</label>
                <input type="text" id="new-article-storage-location" placeholder="z. B. Regal A3">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group" style="flex: 0 0 180px;">
                <label for="new-article-purchase-price">Einkaufspreis (€)</label>
                <input type="number" id="new-article-purchase-price" step="0.01" value="0">
            </div>
            <div class="form-group" style="flex: 0 0 180px;">
                <label for="new-article-price">Verkaufspreis (€) *</label>
                <input type="number" id="new-article-price" step="0.01" value="0">
            </div>
            <div class="form-group" style="flex: 0 0 180px;">
                <label for="new-article-cost-price">Kostenpreis (€)</label>
                <input type="number" id="new-article-cost-price" step="0.01" value="0">
            </div>
            <div class="form-group" style="flex: 0 0 180px;">
                <label for="new-article-stock">Startbestand</label>
                <input type="number" id="new-article-stock" step="0.01" value="0">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group" style="flex: 0 0 180px;">
                <label for="new-article-min-stock">Mindestbestand</label>
                <input type="number" id="new-article-min-stock" step="0.01" value="0">
            </div>
            <div class="form-group" style="flex: 0 0 180px;">
                <label for="new-article-reorder-point">Meldebestand</label>
                <input type="number" id="new-article-reorder-point" step="0.01" value="0">
            </div>
            <div class="form-group" style="flex: 0 0 180px;">
                <label for="new-article-max-stock">Höchstbestand</label>
                <input type="number" id="new-article-max-stock" step="0.01" value="0">
            </div>
            <div class="form-group" style="display:flex;align-items:end;">
                <label><input type="checkbox" id="new-article-is-service"> Dienstleistung (kein Lagerartikel)</label>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="new-article-notes">Notiz</label>
                <textarea id="new-article-notes" rows="2"></textarea>
            </div>
        </div>

        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" onclick="closeModal()">Abbrechen</button>
            <button type="button" class="btn btn-primary" onclick="createNewArticle()">Artikel anlegen</button>
        </div>
    </div>
</div>
<div class="modal-overlay" id="article-list-modal">
    <div class="modal" style="max-width: 900px;">
        <h3>Artikelliste übernehmen</h3>
        <div class="form-row" style="display:flex;gap:10px;align-items:flex-end;">
            <div class="form-group" style="flex:1;">
                <label for="article-list-search">Suche</label>
                <input type="text" id="article-list-search" placeholder="Artikelnummer oder Name eingeben...">
            </div>
            <div class="form-group" style="flex:0 0 260px;">
                <label for="article-list-category">Kategorie</label>
                <select id="article-list-category">
                    <option value="0">Alle Kategorien</option>
                </select>
            </div>
            <button type="button" class="btn btn-secondary" onclick="loadArticleList()">Suchen</button>
        </div>
        <div style="max-height:55vh;overflow:auto;">
            <table class="article-list-modal-table">
                <thead><tr><th>Nr.</th><th>Artikel</th><th>Einheit</th><th>Preis</th><th></th></tr></thead>
                <tbody id="article-list-results">
                    <tr><td colspan="5" class="hint">Bitte Suchbegriff eingeben.</td></tr>
                </tbody>
            </table>
        </div>
        <div id="article-list-more-wrap" style="margin-top:10px;display:none;">
            <button type="button" class="btn btn-secondary" onclick="loadMoreArticleList()">Weitere laden</button>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" onclick="closeArticleListModal()">Schließen</button>
        </div>
    </div>
</div>
<?php
if (class_exists('Hook')) {
    Hook::doAction('document_items_modals');
}
?>
