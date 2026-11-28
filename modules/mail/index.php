<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/mail_bootstrap.php';
mail_bootstrap();

// Optional: Server-TinyMCE-Defaults (Schrift). Parse-Errors hier wären fatal –
// mail.service.class.php muss syntaktisch gültig sein (siehe Ternary-Fix).
try {
    require_once __DIR__ . '/mail.service.class.php';
} catch (Throwable $e) {
    error_log('mail/index.php: MailService load failed: ' . $e->getMessage());
}

$pageTitle = 'E-Mail';
$activeNav = 'inbox';
include __DIR__ . '/includes/mail_layout_top.php';
?>

<div class="erp-mail-app" id="erp-mail-app">
    <aside class="erp-mail-folders">
        <button type="button" class="btn btn-primary erp-mail-compose-btn" id="mail-compose-btn">+ Verfassen</button>
        <nav class="erp-mail-folder-nav">
            <button type="button" class="erp-mail-folder is-active" data-folder="inbox">Posteingang</button>
            <button type="button" class="erp-mail-folder" data-folder="sent">Gesendet</button>
            <button type="button" class="erp-mail-folder" data-folder="drafts">Entwürfe</button>
            <button type="button" class="erp-mail-folder" data-folder="trash">Papierkorb</button>
        </nav>
        <div class="erp-mail-sidebar-actions">
            <button type="button" class="btn btn-sm btn-secondary" id="mail-sync-btn">↻ Mit Outlook synchronisieren</button>
            <a href="settings.php" class="btn btn-sm btn-secondary">⚙ Einstellungen / Signatur</a>
        </div>
    </aside>

    <section class="erp-mail-list-wrap">
        <div class="erp-mail-list-toolbar">
            <input type="search" id="mail-search" placeholder="Suchen…" autocomplete="off">
            <select id="mail-sort" title="Sortierung" style="max-width:11rem;">
                <option value="date_desc">Neueste zuerst</option>
                <option value="date_asc">Älteste zuerst</option>
                <option value="subject_asc">Betreff A–Z</option>
                <option value="subject_desc">Betreff Z–A</option>
            </select>
        </div>
        <div class="erp-mail-list" id="mail-list">
            <p class="hint" style="padding:16px;">Lade Nachrichten…</p>
        </div>
    </section>

    <section class="erp-mail-detail" id="mail-detail">
        <div class="erp-mail-empty">
            <p>Wählen Sie eine Nachricht oder verfassen Sie eine neue E-Mail.</p>
        </div>
    </section>
</div>

<div id="mail-compose-modal" class="erp-mail-modal" hidden>
    <div class="erp-mail-modal-backdrop" data-mail-close></div>
    <div class="erp-mail-modal-dialog" role="dialog">
        <header class="erp-mail-modal-header">
            <h2>Neue E-Mail</h2>
            <button type="button" class="btn btn-sm btn-secondary" data-mail-close>✕</button>
        </header>
        <form id="mail-compose-form" class="erp-mail-compose-form">
            <input type="hidden" name="id" id="mail-draft-id" value="">
            <input type="hidden" name="document_type" id="mail-doc-type" value="">
            <input type="hidden" name="document_id" id="mail-doc-id" value="">
            <input type="hidden" name="customer_id" id="mail-customer-id" value="">
            <input type="hidden" name="document_number" id="mail-doc-number" value="">
            <label>An <input type="text" name="to" id="mail-to" required placeholder="empfaenger@example.com"></label>
            <label>CC <input type="text" name="cc" id="mail-cc" placeholder="optional"></label>
            <label>BCC <input type="text" name="bcc" id="mail-bcc" placeholder="optional"></label>
            <label>Betreff <input type="text" name="subject" id="mail-subject" required></label>
            <label>Nachricht
                <textarea name="body" id="mail-body" rows="12"></textarea>
            </label>
            <div class="erp-mail-sig-note" id="mail-sig-note">
                <p class="hint" style="margin:0 0 6px;">Ihre Signatur wird beim Senden automatisch angehängt.
                    <a href="settings.php">Signatur bearbeiten</a></p>
                <div id="mail-sig-preview" class="erp-mail-sig-preview" hidden></div>
            </div>

            <div class="erp-mail-attach-section">
                <div class="erp-mail-attach-header">
                    <strong>Anhänge</strong>
                    <span class="hint" id="mail-attach-limits">max. 15&nbsp;MB pro Datei</span>
                </div>
                <div class="erp-mail-attach-actions">
                    <label class="btn btn-sm btn-secondary erp-mail-file-label">
                        Datei hochladen
                        <input type="file" id="mail-file-input" multiple hidden
                               accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.png,.jpg,.jpeg,.gif,.webp,.zip">
                    </label>
                    <button type="button" class="btn btn-sm btn-secondary" id="mail-erp-pick-btn">Aus ERP auswählen</button>
                </div>
                <ul class="erp-mail-attach-list" id="mail-attach-list"></ul>
            </div>

            <footer class="erp-mail-modal-footer">
                <button type="button" class="btn btn-secondary" id="mail-save-draft-btn">Entwurf speichern</button>
                <button type="submit" class="btn btn-primary">Senden</button>
            </footer>
        </form>
    </div>
</div>

<div id="mail-erp-picker-modal" class="erp-mail-modal" hidden>
    <div class="erp-mail-modal-backdrop" data-erp-picker-close></div>
    <div class="erp-mail-modal-dialog erp-mail-erp-picker-dialog" role="dialog" aria-labelledby="mail-erp-picker-title">
        <header class="erp-mail-modal-header">
            <h2 id="mail-erp-picker-title">Beleg aus ERP auswählen</h2>
            <button type="button" class="btn btn-sm btn-secondary" data-erp-picker-close>✕</button>
        </header>
        <div class="erp-mail-erp-picker-body">
            <div class="erp-mail-erp-picker-toolbar">
                <label>Belegtyp
                    <select id="mail-erp-type">
                        <option value="invoice">Rechnung</option>
                        <option value="offer">Angebot</option>
                        <option value="order">Auftrag</option>
                        <option value="delivery_note">Lieferschein</option>
                        <option value="credit_note">Gutschrift</option>
                        <option value="reminder">Mahnung</option>
                    </select>
                </label>
                <label class="erp-mail-erp-search-label">Suche
                    <input type="search" id="mail-erp-search" placeholder="Nummer, Kunde…" autocomplete="off">
                </label>
            </div>
            <p class="hint" id="mail-erp-picker-hint">Beleg wählen – er wird als PDF angehängt. Listen/Auswertungen können Sie als PDF exportieren und per „Datei hochladen“ anhängen.</p>
            <div class="erp-mail-erp-results" id="mail-erp-results">
                <p class="hint">Suche starten oder Belegtyp wählen…</p>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/mail_layout_bottom.php'; ?>
