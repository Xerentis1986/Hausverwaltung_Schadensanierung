(function () {
  'use strict';

  function apiUrl() {
    const p = location.pathname.replace(/\\/g, '/');
    if (p.indexOf('/modules/') >= 0) {
      return '../../modules/mail/mail_api.php';
    }
    return 'modules/mail/mail_api.php';
  }

  function init() {
    const modal = document.getElementById('document-send-modal');
    const form = document.getElementById('document-send-form');
    if (!modal || !form) {
      return;
    }

    const warningEl = document.getElementById('doc-send-warning');
    let editorReady = null;

    function ensureEditor() {
      if (editorReady) return editorReady;
      if (typeof CrmMailEditor === 'undefined' || typeof CrmMailEditor.init !== 'function') {
        editorReady = Promise.resolve(null);
        return editorReady;
      }
      editorReady = CrmMailEditor.init('#doc-send-body', { height: 260 }).catch(function (err) {
        console.error('document_send editor:', err);
        editorReady = null;
        return null;
      });
      return editorReady;
    }

    async function setBody(html) {
      const ta = document.getElementById('doc-send-body');
      let value = html || '';
      // Plain-Text-Fallback in einfache Absätze umwandeln
      if (value && value.indexOf('<') === -1) {
        value = '<p>' + String(value)
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/\n\n+/g, '</p><p>')
          .replace(/\n/g, '<br>') + '</p>';
      }
      if (ta) ta.value = value;
      const ed = await ensureEditor();
      if (ed) ed.setContent(value);
    }

    async function getBody() {
      if (typeof tinymce !== 'undefined') {
        const ed = tinymce.get('doc-send-body');
        if (ed) {
          ed.save();
          return ed.getContent();
        }
      }
      const ta = document.getElementById('doc-send-body');
      return ta ? ta.value : '';
    }

    async function openModal(ctx) {
      document.getElementById('doc-send-type').value = ctx.type || '';
      document.getElementById('doc-send-id').value = ctx.id || '';
      document.getElementById('doc-send-customer-id').value = ctx.customer_id || '';
      document.getElementById('doc-send-number').value = ctx.number || '';
      document.getElementById('doc-send-label').textContent = ctx.label || '';
      document.getElementById('doc-send-to').value = ctx.email || '';
      document.getElementById('doc-send-subject').value = ctx.subject || '';
      document.getElementById('doc-send-attach').checked = true;

      const storedWrap = document.getElementById('doc-send-stored-wrap');
      const storedLabel = document.getElementById('doc-send-stored-label');
      const storedCheckbox = document.getElementById('doc-send-attach-stored');
      if (storedWrap && storedCheckbox) {
        const storedCount = parseInt(ctx.stored_attachment_count, 10) || 0;
        if (ctx.type === 'invoice' && storedCount > 0) {
          storedWrap.hidden = false;
          if (storedLabel) {
            storedLabel.textContent = 'Gespeicherte Anhänge mitsenden (' + storedCount + ')';
          }
          storedCheckbox.checked = true;
        } else {
          storedWrap.hidden = true;
          storedCheckbox.checked = false;
        }
      }

      if (warningEl) {
        if (ctx.warning) {
          warningEl.textContent = ctx.warning;
          warningEl.hidden = false;
        } else {
          warningEl.textContent = '';
          warningEl.hidden = true;
        }
      }

      modal.hidden = false;
      modal.setAttribute('aria-hidden', 'false');
      await setBody(ctx.body || '');
      document.getElementById('doc-send-to')?.focus();
    }

    function closeModal() {
      modal.hidden = true;
      modal.setAttribute('aria-hidden', 'true');
    }

    async function loadContext(type, id) {
      const res = await fetch(apiUrl(), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify({ action: 'document_context', document_type: type, document_id: id }),
      });
      const text = await res.text();
      let data;
      try {
        data = JSON.parse(text);
      } catch (e) {
        throw new Error('Server antwortete ungültig. Bitte Mail-Modul und SMTP prüfen.');
      }
      if (!data.ok) {
        throw new Error(data.message || 'Beleg konnte nicht geladen werden.');
      }
      return data.context;
    }

    function confirmResend(ctx) {
      if (!ctx.already_sent) {
        return true;
      }
      let msg = 'Dieser Beleg wurde bereits versendet';
      if (ctx.status_label) {
        msg += ' (Status: ' + ctx.status_label + ')';
      }
      if (ctx.send_count > 0) {
        msg += ' und ' + ctx.send_count + '× per E-Mail verschickt';
      }
      msg += '.\n\nMöchten Sie ihn trotzdem erneut versenden?';
      return window.confirm(msg);
    }

    document.addEventListener('click', async function (ev) {
      const btn = ev.target.closest('.js-document-send');
      if (!btn) {
        return;
      }
      ev.preventDefault();
      ev.stopPropagation();

      const type = btn.getAttribute('data-doc-type') || btn.dataset.docType;
      const id = parseInt(btn.getAttribute('data-doc-id') || btn.dataset.docId, 10);
      if (!type || !id) {
        alert('Beleg-Daten fehlen.');
        return;
      }

      btn.disabled = true;
      try {
        const ctx = await loadContext(type, id);
        if (!confirmResend(ctx)) {
          return;
        }
        await openModal(ctx);
      } catch (e) {
        alert(e.message || 'Beleg konnte nicht geladen werden.');
      } finally {
        btn.disabled = false;
      }
    });

    modal.querySelectorAll('[data-doc-send-close]').forEach(function (el) {
      el.addEventListener('click', closeModal);
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !modal.hidden) {
        closeModal();
      }
    });

    form.addEventListener('submit', async function (ev) {
      ev.preventDefault();
      const submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.disabled = true;
      }
      const fd = new FormData(form);
      const payload = Object.fromEntries(fd.entries());
      payload.action = 'send_document';
      payload.document_id = parseInt(payload.document_id, 10);
      payload.body = await getBody();
      if (!document.getElementById('doc-send-attach').checked) {
        payload.attach_document = '0';
      }
      const storedCheckbox = document.getElementById('doc-send-attach-stored');
      if (!storedCheckbox || !storedCheckbox.checked || storedCheckbox.closest('[hidden]')) {
        payload.attach_stored_files = '0';
      }
      try {
        const res = await fetch(apiUrl(), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify(payload),
        });
        const text = await res.text();
        let data;
        try {
          data = JSON.parse(text);
        } catch (e) {
          const raw = String(text || '');
          if (!raw.trim()) {
            throw new Error('Versand fehlgeschlagen: leere Server-Antwort (HTTP ' + res.status + ').');
          }
          if (/^%PDF/.test(raw)) {
            throw new Error('Versand fehlgeschlagen: Server hat PDF statt JSON geliefert.');
          }
          const snippet = raw.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 180);
          throw new Error(snippet
            ? ('Versand fehlgeschlagen: ' + snippet)
            : ('Versand fehlgeschlagen (HTTP ' + res.status + ').'));
        }
        if (!data.ok) {
          throw new Error(data.message || 'Versand fehlgeschlagen');
        }
        alert(data.message || 'E-Mail wurde gesendet.');
        closeModal();
        window.location.reload();
      } catch (e) {
        alert(e.message);
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
        }
      }
    });

    // TinyMCE erst beim Öffnen (async CDN) – kein Eager-Init im hidden Modal
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
