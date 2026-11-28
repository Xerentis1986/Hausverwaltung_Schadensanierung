(function () {
  'use strict';

  const API = 'mail_api.php';
  const MAX_ATTACHMENTS = 10;
  let currentFolder = 'inbox';
  let selectedId = null;
  let composeEditorReady = null;
  let listSort = 'date_desc';
  /** @type {Array<{token:string,name:string,size:number,mime?:string,document_type?:string,document_id?:number,label?:string}>} */
  let pendingAttachments = [];
  let erpSearchTimer = null;

  const listEl = document.getElementById('mail-list');
  const detailEl = document.getElementById('mail-detail');
  const searchEl = document.getElementById('mail-search');
  const sortEl = document.getElementById('mail-sort');
  const composeModal = document.getElementById('mail-compose-modal');
  const composeForm = document.getElementById('mail-compose-form');
  const erpPickerModal = document.getElementById('mail-erp-picker-modal');

  async function api(action, payload) {
    let res;
    try {
      res = await fetch(API, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify({ action, ...(payload || {}) }),
      });
    } catch (netErr) {
      throw new Error('Netzwerkfehler beim API-Aufruf. Sitzung/Lizenz prüfen oder Seite neu laden.');
    }
    const text = await res.text();
    let data;
    try {
      data = JSON.parse(text);
    } catch (parseErr) {
      if (res.redirected || /login|license/i.test(text.slice(0, 200))) {
        throw new Error('Sitzung abgelaufen oder Modul-Lizenz erforderlich. Bitte neu anmelden.');
      }
      throw new Error('Ungültige Server-Antwort (HTTP ' + res.status + ').');
    }
    if (!data.ok) throw new Error(data.message || 'Fehler');
    return data;
  }

  async function apiUpload(file) {
    const fd = new FormData();
    fd.append('action', 'upload_attachment');
    fd.append('file', file);
    const res = await fetch(API, {
      method: 'POST',
      credentials: 'same-origin',
      body: fd,
    });
    const data = await res.json();
    if (!data.ok) throw new Error(data.message || 'Upload fehlgeschlagen');
    return data;
  }

  function esc(s) {
    return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
  }

  function fmtDate(s) {
    if (!s) return '';
    const d = new Date(String(s).replace(' ', 'T'));
    return isNaN(d.getTime()) ? s : d.toLocaleString('de-AT');
  }

  function fmtBytes(n) {
    const b = Number(n) || 0;
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b / 1024).toFixed(1).replace('.', ',') + ' KB';
    return (b / 1048576).toFixed(1).replace('.', ',') + ' MB';
  }

  function ensureComposeEditor() {
    if (composeEditorReady) return composeEditorReady;
    if (typeof CrmMailEditor === 'undefined' || typeof CrmMailEditor.init !== 'function') {
      composeEditorReady = Promise.resolve(null);
      return composeEditorReady;
    }
    // TinyMCE kommt async vom CDN – Init wartet intern, UI bleibt nutzbar.
    composeEditorReady = CrmMailEditor.init('#mail-body', { height: 280 }).catch(function (err) {
      console.error('CrmMailEditor.init:', err);
      composeEditorReady = null;
      return null;
    });
    return composeEditorReady;
  }

  async function setComposeBody(html) {
    const ta = document.getElementById('mail-body');
    const value = html || '';
    if (ta) ta.value = value;
    const ed = await ensureComposeEditor();
    if (ed) {
      ed.setContent(value);
    }
  }

  async function getComposeBody() {
    if (typeof tinymce !== 'undefined') {
      const ed = tinymce.get('mail-body');
      if (ed) {
        ed.save();
        return ed.getContent();
      }
    }
    const ta = document.getElementById('mail-body');
    return ta ? ta.value : '';
  }

  function renderAttachList() {
    const ul = document.getElementById('mail-attach-list');
    if (!ul) return;
    if (!pendingAttachments.length) {
      ul.innerHTML = '';
      return;
    }
    ul.innerHTML = '';
    pendingAttachments.forEach(function (att, idx) {
      const li = document.createElement('li');
      li.className = 'erp-mail-attach-item';
      const label = att.label || att.name;
      const meta = att.document_type
        ? 'ERP-Beleg · ' + fmtBytes(att.size)
        : fmtBytes(att.size);
      li.innerHTML =
        '<span class="erp-mail-attach-name" title="' + esc(att.name) + '">' + esc(label) + '</span>' +
        '<span class="erp-mail-attach-meta">' + esc(meta) + '</span>' +
        '<button type="button" class="btn btn-sm btn-secondary" data-att-idx="' + idx + '">Entfernen</button>';
      li.querySelector('button')?.addEventListener('click', function () {
        removeAttachment(idx);
      });
      ul.appendChild(li);
    });
  }

  async function removeAttachment(idx) {
    const att = pendingAttachments[idx];
    if (!att) return;
    pendingAttachments.splice(idx, 1);
    renderAttachList();
    try {
      await api('remove_attachment', { token: att.token });
    } catch (e) {
      /* Staging kann bereits entfernt sein */
    }
  }

  function clearPendingAttachments(removeRemote) {
    const tokens = pendingAttachments.map(function (a) { return a.token; });
    pendingAttachments = [];
    renderAttachList();
    if (removeRemote) {
      tokens.forEach(function (token) {
        api('remove_attachment', { token: token }).catch(function () {});
      });
    }
  }

  function addPendingAttachment(data) {
    if (pendingAttachments.length >= MAX_ATTACHMENTS) {
      throw new Error('Maximal ' + MAX_ATTACHMENTS + ' Anhänge erlaubt.');
    }
    if (pendingAttachments.some(function (a) { return a.token === data.token; })) {
      return;
    }
    if (data.document_type && data.document_id) {
      const dup = pendingAttachments.some(function (a) {
        return a.document_type === data.document_type && Number(a.document_id) === Number(data.document_id);
      });
      if (dup) {
        throw new Error('Dieser Beleg ist bereits angehängt.');
      }
    }
    pendingAttachments.push({
      token: data.token,
      name: data.name || 'Anhang',
      size: data.size || 0,
      mime: data.mime || '',
      document_type: data.document_type || '',
      document_id: data.document_id || 0,
      label: data.label || data.name || 'Anhang',
    });
    renderAttachList();
  }

  async function uploadFiles(fileList) {
    const files = Array.prototype.slice.call(fileList || []);
    for (let i = 0; i < files.length; i++) {
      if (pendingAttachments.length >= MAX_ATTACHMENTS) {
        alert('Maximal ' + MAX_ATTACHMENTS + ' Anhänge erlaubt.');
        break;
      }
      try {
        const data = await apiUpload(files[i]);
        addPendingAttachment(data);
      } catch (e) {
        alert((files[i].name || 'Datei') + ': ' + e.message);
      }
    }
  }

  function sortMessages(msgs) {
    const list = msgs.slice();
    const mode = listSort || 'date_desc';
    list.sort(function (a, b) {
      if (mode.indexOf('subject') === 0) {
        const cmp = String(a.subject || '').localeCompare(String(b.subject || ''), 'de', { sensitivity: 'base' });
        return mode === 'subject_desc' ? -cmp : cmp;
      }
      const da = new Date(String(a.sent_at || a.created_at || '').replace(' ', 'T')).getTime() || 0;
      const db = new Date(String(b.sent_at || b.created_at || '').replace(' ', 'T')).getTime() || 0;
      return mode === 'date_asc' ? (da - db) : (db - da);
    });
    return list;
  }

  async function loadList() {
    if (!listEl) return;
    listEl.innerHTML = '<p class="hint" style="padding:16px;">Lade…</p>';
    try {
      const data = await api('list', { folder: currentFolder, q: searchEl ? searchEl.value : '' });
      const msgs = sortMessages(data.messages || []);
      if (!msgs.length) {
        listEl.innerHTML = '<p class="hint" style="padding:16px;">Keine Nachrichten.</p>';
        return;
      }
      listEl.innerHTML = '';
      msgs.forEach(function (m) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'erp-mail-item' + (m.is_read == 0 ? ' is-unread' : '') + (selectedId == m.id ? ' is-active' : '');
        btn.dataset.id = m.id;
        btn.innerHTML =
          '<span class="erp-mail-item-subject">' + esc(m.subject || '(Ohne Betreff)') + '</span>' +
          '<span class="erp-mail-item-meta">' + esc(m.to_emails || m.from_email) + ' · ' + esc(fmtDate(m.sent_at || m.created_at)) + '</span>';
        btn.addEventListener('click', function () { openMessage(m.id); });
        listEl.appendChild(btn);
      });
    } catch (e) {
      listEl.innerHTML = '<p class="hint" style="padding:16px;color:#b91c1c;">' + esc(e.message) + '</p>';
    }
  }

  async function openMessage(id) {
    selectedId = id;
    loadList();
    if (!detailEl) return;
    detailEl.innerHTML = '<p class="hint">Lade Nachricht…</p>';
    try {
      const data = await api('get', { id: id });
      const m = data.message;
      let attHtml = '';
      (m.attachments || []).forEach(function (a) {
        const size = fmtBytes(a.file_size);
        const hint = a.is_remote ? ' · aus Outlook' : '';
        attHtml += '<li><a href="attachment_download.php?id=' + encodeURIComponent(a.id) + '" target="_blank" rel="noopener">' +
          esc(a.filename) + '</a> (' + size + hint + ')</li>';
      });
      detailEl.innerHTML =
        '<div class="erp-mail-read-header">' +
        '<h2>' + esc(m.subject) + '</h2>' +
        '<div class="erp-mail-read-meta">' +
        'Von: ' + esc(m.from_name ? m.from_name + ' <' + m.from_email + '>' : m.from_email) + '<br>' +
        'An: ' + esc(m.to_emails) + '<br>' +
        (m.document_number ? 'Beleg: ' + esc(m.document_number) + '<br>' : '') +
        esc(fmtDate(m.sent_at || m.created_at)) +
        '</div></div>' +
        '<div class="erp-mail-read-body">' + (m.body_html || esc(m.body_text || '')) + '</div>' +
        (attHtml ? '<h4>Anhänge</h4><ul>' + attHtml + '</ul>' : '') +
        '<p style="margin-top:16px;">' +
        '<button type="button" class="btn btn-sm btn-secondary" id="mail-reply-btn">Antworten</button> ' +
        '<button type="button" class="btn btn-sm btn-danger" id="mail-delete-btn">Löschen</button></p>';
      document.getElementById('mail-reply-btn')?.addEventListener('click', function () {
        const from = m.from_email || '';
        const subj = (m.subject || '').match(/^re:/i) ? (m.subject || '') : ('Re: ' + (m.subject || ''));
        const quote = m.body_html || (m.body_text ? '<p>' + esc(m.body_text).replace(/\n/g, '<br>') + '</p>' : '');
        openCompose({
          email: from,
          subject: subj,
          body: '<p></p><p><br></p><blockquote style="border-left:3px solid #ccc;margin:0;padding-left:12px;color:#555;">' + quote + '</blockquote>',
        });
      });
      document.getElementById('mail-delete-btn')?.addEventListener('click', async function () {
        if (!confirm('Nachricht löschen?')) return;
        await api('delete', { id: id });
        selectedId = null;
        detailEl.innerHTML = '<div class="erp-mail-empty"><p>Gelöscht.</p></div>';
        loadList();
      });
    } catch (e) {
      detailEl.innerHTML = '<p class="hint" style="color:#b91c1c;">' + esc(e.message) + '</p>';
    }
  }

  let cachedSignatureHtml = null;

  async function loadSignaturePreview() {
    const preview = document.getElementById('mail-sig-preview');
    if (!preview) return;
    try {
      if (cachedSignatureHtml === null) {
        const data = await api('get_signature', {});
        cachedSignatureHtml = data.signature_html || '';
      }
      if (cachedSignatureHtml) {
        preview.innerHTML = cachedSignatureHtml;
        preview.hidden = false;
      } else {
        preview.innerHTML = '';
        preview.hidden = true;
      }
    } catch (e) {
      preview.hidden = true;
    }
  }

  function setFieldValue(id, value) {
    const el = document.getElementById(id);
    if (el) el.value = value == null ? '' : String(value);
  }

  async function openCompose(prefill) {
    if (!composeModal || !composeForm) return;
    try {
      clearPendingAttachments(true);
      // Kein form.reset(): TinyMCE hängt am Formular und wirft bei reset
      // (besonders nach Init im noch versteckten Modal) – Modal öffnet sonst nie.
      composeModal.hidden = false;
      composeModal.removeAttribute('hidden');
      composeModal.setAttribute('aria-hidden', 'false');
      setFieldValue('mail-draft-id', '');
      setFieldValue('mail-doc-type', prefill && prefill.document_type ? prefill.document_type : '');
      setFieldValue('mail-doc-id', prefill && prefill.document_id ? prefill.document_id : '');
      setFieldValue('mail-customer-id', prefill && prefill.customer_id ? prefill.customer_id : '');
      setFieldValue('mail-doc-number', (prefill && (prefill.document_number || prefill.number)) || '');
      setFieldValue('mail-to', prefill && prefill.email ? prefill.email : '');
      setFieldValue('mail-cc', '');
      setFieldValue('mail-bcc', '');
      setFieldValue('mail-subject', prefill && prefill.subject ? prefill.subject : '');
      const fileInput = document.getElementById('mail-file-input');
      if (fileInput) fileInput.value = '';
      await setComposeBody((prefill && prefill.body) || '');
      if (typeof tinymce !== 'undefined') {
        const ed = tinymce.get('mail-body');
        if (ed) {
          try { ed.dispatch('ResizeEditor'); } catch (e) { /* ignore */ }
        }
      }
      loadSignaturePreview();
    } catch (e) {
      composeModal.hidden = false;
      console.error('openCompose:', e);
      alert(e && e.message ? e.message : 'E-Mail-Fenster konnte nicht geöffnet werden.');
    }
  }

  function closeCompose() {
    forceHideModal(composeModal);
    clearPendingAttachments(false);
  }

  async function collectComposePayload() {
    const fd = new FormData(composeForm);
    const payload = Object.fromEntries(fd.entries());
    payload.body = await getComposeBody();
    payload.attachment_tokens = pendingAttachments.map(function (a) { return a.token; });
    return payload;
  }

  /* ——— ERP-Picker ——— */
  function openErpPicker() {
    if (!erpPickerModal) return;
    erpPickerModal.hidden = false;
    const search = document.getElementById('mail-erp-search');
    if (search) search.value = '';
    runErpSearch();
  }

  function closeErpPicker() {
    forceHideModal(erpPickerModal);
  }

  async function runErpSearch() {
    const results = document.getElementById('mail-erp-results');
    const typeEl = document.getElementById('mail-erp-type');
    const searchElErp = document.getElementById('mail-erp-search');
    if (!results || !typeEl) return;
    results.innerHTML = '<p class="hint">Suche…</p>';
    try {
      const data = await api('search_documents', {
        document_type: typeEl.value,
        q: searchElErp ? searchElErp.value : '',
      });
      const docs = data.documents || [];
      if (!docs.length) {
        results.innerHTML = '<p class="hint">Keine Belege gefunden.</p>';
        return;
      }
      results.innerHTML = '';
      docs.forEach(function (doc) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'erp-mail-erp-result';
        btn.innerHTML =
          '<span class="erp-mail-erp-result-title">' + esc(doc.label) + '</span>' +
          '<span class="erp-mail-erp-result-meta">' +
          esc(doc.customer || '—') +
          (doc.date ? ' · ' + esc(fmtDate(doc.date)) : '') +
          (doc.status ? ' · ' + esc(doc.status) : '') +
          '</span>';
        btn.addEventListener('click', function () { pickErpDocument(doc); });
        results.appendChild(btn);
      });
    } catch (e) {
      results.innerHTML = '<p class="hint" style="color:#b91c1c;">' + esc(e.message) + '</p>';
    }
  }

  async function pickErpDocument(doc) {
    const results = document.getElementById('mail-erp-results');
    if (results) results.innerHTML = '<p class="hint">PDF wird erzeugt…</p>';
    try {
      const data = await api('stage_document', {
        document_type: doc.type,
        document_id: doc.id,
      });
      addPendingAttachment(data);

      const toEl = document.getElementById('mail-to');
      const subjEl = document.getElementById('mail-subject');
      const ctx = data.context || {};
      if (toEl && !toEl.value.trim() && ctx.email) {
        toEl.value = ctx.email;
      }
      if (subjEl && !subjEl.value.trim() && ctx.subject) {
        subjEl.value = ctx.subject;
      }
      if (ctx.customer_id) {
        document.getElementById('mail-customer-id').value = ctx.customer_id;
      }
      if (ctx.document_number) {
        document.getElementById('mail-doc-number').value = ctx.document_number;
      }
      // Primären Beleg für Status-Markierung merken, wenn noch keiner gesetzt
      const docTypeEl = document.getElementById('mail-doc-type');
      const docIdEl = document.getElementById('mail-doc-id');
      if (docTypeEl && docIdEl && !docTypeEl.value) {
        docTypeEl.value = data.document_type || doc.type || '';
        docIdEl.value = String(data.document_id || doc.id || '');
      }

      closeErpPicker();
    } catch (e) {
      alert(e.message);
      runErpSearch();
    }
  }

  function forceHideModal(modal) {
    if (!modal) return;
    modal.hidden = true;
    modal.setAttribute('hidden', '');
    modal.setAttribute('aria-hidden', 'true');
  }

  function bindMailUi() {
    // Modals hart schließen – verhindert unsichtbare Overlays die alle Klicks schlucken
    forceHideModal(composeModal);
    forceHideModal(erpPickerModal);

    document.querySelectorAll('.erp-mail-folder').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.querySelectorAll('.erp-mail-folder').forEach(function (b) { b.classList.remove('is-active'); });
        btn.classList.add('is-active');
        currentFolder = btn.dataset.folder || 'inbox';
        selectedId = null;
        if (detailEl) detailEl.innerHTML = '<div class="erp-mail-empty"><p>Wählen Sie eine Nachricht.</p></div>';
        loadList();
      });
    });

    var composeBtn = document.getElementById('mail-compose-btn');
    if (composeBtn) {
      composeBtn.addEventListener('click', function (ev) {
        ev.preventDefault();
        openCompose(null);
      });
    }

    var syncBtn = document.getElementById('mail-sync-btn');
    if (syncBtn) {
      syncBtn.addEventListener('click', async function () {
        syncBtn.disabled = true;
        try {
          const r = await api('sync_inbox', {});
          alert(r.message || 'Sync abgeschlossen.');
          loadList();
        } catch (e) { alert(e.message); }
        finally { syncBtn.disabled = false; }
      });
    }

    if (searchEl) {
      searchEl.addEventListener('input', function () { loadList(); });
    }
    if (sortEl) {
      listSort = sortEl.value || 'date_desc';
      sortEl.addEventListener('change', function () {
        listSort = sortEl.value || 'date_desc';
        loadList();
      });
    }

    if (composeModal) {
      composeModal.querySelectorAll('[data-mail-close]').forEach(function (el) {
        el.addEventListener('click', closeCompose);
      });
    }

    var fileInput = document.getElementById('mail-file-input');
    if (fileInput) {
      fileInput.addEventListener('change', function (ev) {
        const input = ev.target;
        uploadFiles(input.files).finally(function () {
          input.value = '';
        });
      });
    }

    var erpPickBtn = document.getElementById('mail-erp-pick-btn');
    if (erpPickBtn) {
      erpPickBtn.addEventListener('click', openErpPicker);
    }
    if (erpPickerModal) {
      erpPickerModal.querySelectorAll('[data-erp-picker-close]').forEach(function (el) {
        el.addEventListener('click', closeErpPicker);
      });
    }
    var erpType = document.getElementById('mail-erp-type');
    if (erpType) {
      erpType.addEventListener('change', function () { runErpSearch(); });
    }
    var erpSearch = document.getElementById('mail-erp-search');
    if (erpSearch) {
      erpSearch.addEventListener('input', function () {
        clearTimeout(erpSearchTimer);
        erpSearchTimer = setTimeout(runErpSearch, 280);
      });
    }

    var draftBtn = document.getElementById('mail-save-draft-btn');
    if (draftBtn) {
      draftBtn.addEventListener('click', async function () {
        try {
          const payload = await collectComposePayload();
          const r = await api('save_draft', payload);
          alert(r.message || 'Gespeichert.');
          pendingAttachments = [];
          renderAttachList();
          forceHideModal(composeModal);
          currentFolder = 'drafts';
          loadList();
        } catch (e) { alert(e.message); }
      });
    }

    if (composeForm) {
      composeForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        const submitBtn = composeForm.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;
        try {
          const payload = await collectComposePayload();
          const r = await api('send', payload);
          alert(r.message || 'Gesendet.');
          pendingAttachments = [];
          renderAttachList();
          forceHideModal(composeModal);
          currentFolder = 'sent';
          loadList();
        } catch (e) {
          alert(e.message);
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });
    }
  }

  function boot() {
    try {
      bindMailUi();
    } catch (e) {
      console.error('mail bindMailUi:', e);
    }

    try {
      const params = new URLSearchParams(location.search);
      if (params.get('compose') === '1') {
        openCompose({
          document_type: params.get('document_type') || '',
          document_id: params.get('document_id') || '',
          email: params.get('to') || '',
          subject: params.get('subject') || '',
          body: params.get('body') || '',
          label: params.get('label') || '',
        });
      }
    } catch (e) {
      console.error('mail compose deep-link:', e);
    }

    // TinyMCE ist optional (async CDN) – Liste/Ordner funktionieren ohne Editor.
    loadList();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
