<div id="document-send-modal" class="erp-mail-modal" hidden aria-hidden="true">
    <div class="erp-mail-modal-backdrop" data-doc-send-close></div>
    <div class="erp-mail-modal-dialog" role="dialog" aria-labelledby="document-send-title">
        <header class="erp-mail-modal-header">
            <h2 id="document-send-title">Beleg versenden</h2>
            <button type="button" class="btn btn-sm btn-secondary" data-doc-send-close>✕</button>
        </header>
        <form id="document-send-form" class="erp-mail-compose-form">
            <input type="hidden" name="document_type" id="doc-send-type">
            <input type="hidden" name="document_id" id="doc-send-id">
            <input type="hidden" name="customer_id" id="doc-send-customer-id">
            <input type="hidden" name="document_number" id="doc-send-number">
            <p class="hint" id="doc-send-label"></p>
            <div id="doc-send-warning" class="erp-mail-send-warning" hidden></div>
            <label>An <input type="email" name="to" id="doc-send-to" required></label>
            <label>CC <input type="text" name="cc" id="doc-send-cc" placeholder="optional"></label>
            <label>Betreff <input type="text" name="subject" id="doc-send-subject" required></label>
            <label>Nachricht <textarea name="body" id="doc-send-body" rows="10"></textarea></label>
            <p class="hint">Ihre Signatur aus dem <a href="../mail/settings.php">E-Mail-Modul</a> wird beim Senden automatisch angehängt.</p>
            <label class="erp-mail-check">
                <input type="checkbox" name="attach_document" id="doc-send-attach" value="1" checked>
                Beleg als PDF anhängen
            </label>
            <label class="erp-mail-check" id="doc-send-stored-wrap" hidden>
                <input type="checkbox" name="attach_stored_files" id="doc-send-attach-stored" value="1" checked>
                <span id="doc-send-stored-label">Gespeicherte Anhänge mitsenden</span>
            </label>
            <footer class="erp-mail-modal-footer">
                <button type="button" class="btn btn-secondary" data-doc-send-close>Abbrechen</button>
                <button type="submit" class="btn btn-primary">Senden</button>
            </footer>
        </form>
    </div>
</div>
