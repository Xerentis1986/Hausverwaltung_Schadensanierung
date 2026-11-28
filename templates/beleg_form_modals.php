<?php /** Gemeinsame Modals für Belegerfassungen */ ?>
<div class="modal-overlay" id="new-article-modal">
    <div class="modal">
        <h3>➕ Neuen Artikel anlegen</h3>
        <p>Der Artikel wurde nicht im Artikelstamm gefunden. Möchten Sie einen neuen Artikel anlegen?</p>
        <div class="form-group">
            <label>Artikelname</label>
            <input type="text" id="new-article-name" readonly>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Artikelnummer</label>
                <input type="text" id="new-article-number" placeholder="z.B. ART-001">
            </div>
            <div class="form-group">
                <label>Verkaufspreis (€)</label>
                <input type="number" id="new-article-price" step="0.01" placeholder="0.00">
            </div>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" onclick="closeNewArticleModal()">Abbrechen</button>
            <button type="button" class="btn btn-primary" onclick="applyNewArticleToRow()">Übernehmen</button>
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
                    <tr><td colspan="5" class="hint">Bitte Suchbegriff eingeben oder Suchen klicken.</td></tr>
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
