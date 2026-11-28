/**
 * Montageauftrag-Modal für Field App (PDF + Notizen bearbeiten)
 */
(function (global) {
    'use strict';

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/"/g, '&quot;');
    }

    function initFieldMontageModal(config) {
        const apiBase = config.apiBase || 'field_api.php';
        const docBase = config.docBase || '../projects/';

        const modal = document.getElementById('field-montage-modal');
        const titleEl = document.getElementById('field-montage-modal-title');
        const subtitleEl = document.getElementById('field-montage-modal-subtitle');
        const pdfFrame = document.getElementById('field-montage-pdf-frame');
        const itemsEl = document.getElementById('field-montage-items');
        const notesInput = document.getElementById('field-montage-notes');
        const statusSelect = document.getElementById('field-montage-status');
        const attachmentsEl = document.getElementById('field-montage-attachments');
        const feedbackEl = document.getElementById('field-montage-feedback');
        const saveBtn = document.getElementById('btn-save-field-montage');
        const closeBtn = document.getElementById('btn-close-field-montage');

        let currentDeploymentId = 0;
        let currentMontageOrderId = 0;

        function showFeedback(msg, isError) {
            if (!feedbackEl) return;
            feedbackEl.style.display = msg ? '' : 'none';
            feedbackEl.textContent = msg || '';
            feedbackEl.style.color = isError ? '#dc3545' : '#28a745';
        }

        function closeModal() {
            if (!modal) return;
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            showFeedback('');
        }

        function renderItems(items) {
            if (!itemsEl) return;
            if (!items || !items.length) {
                itemsEl.innerHTML = '<p class="hint">Keine Positionen erfasst.</p>';
                return;
            }
            itemsEl.innerHTML = '<table class="data-table" style="width:100%;font-size:0.9em;"><thead><tr><th>Pos</th><th>Bezeichnung</th><th>Menge</th><th>Einheit</th></tr></thead><tbody>'
                + items.map(function (it, idx) {
                    return '<tr><td>' + (it.position || (idx + 1)) + '</td><td>' + escapeHtml(it.description || '') + '</td><td>' + escapeHtml(it.quantity != null ? it.quantity : '') + '</td><td>' + escapeHtml(it.unit || 'Stk') + '</td></tr>';
                }).join('')
                + '</tbody></table>';
        }

        function open(options) {
            if (!modal || !options) return;
            currentDeploymentId = parseInt(options.deployment_id || '0', 10);
            currentMontageOrderId = parseInt(options.montage_order_id || '0', 10);
            if (!currentDeploymentId || !currentMontageOrderId) return;

            if (titleEl) titleEl.textContent = 'Montageauftrag';
            if (subtitleEl) subtitleEl.textContent = (options.label || '') + (options.deployment_date ? ' · ' + options.deployment_date : '');
            if (pdfFrame) {
                pdfFrame.src = docBase + 'montage_order_pdf.php?id=' + encodeURIComponent(currentMontageOrderId) + '&inline=1';
            }
            if (notesInput) notesInput.value = '';
            if (statusSelect) statusSelect.value = 'released';
            renderItems([]);
            if (attachmentsEl) attachmentsEl.innerHTML = '<p class="hint">Lade Anhänge …</p>';
            showFeedback('');

            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');

            fetch(apiBase + '?api=montage_get&deployment_id=' + encodeURIComponent(currentDeploymentId), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success) throw new Error(data.message || 'Laden fehlgeschlagen');
                    const m = data.montage || {};
                    if (notesInput) notesInput.value = m.monteur_notes || '';
                    if (statusSelect) statusSelect.value = m.status || 'released';
                    renderItems(data.items || []);
                    if (attachmentsEl) {
                        attachmentsEl.innerHTML = '<p class="hint">Anhänge sind im PDF unter „Anhangvermerk“ aufgeführt und am Einsatz hinterlegt.</p>';
                    }
                })
                .catch(function (err) {
                    showFeedback(err.message, true);
                });
        }

        if (saveBtn) {
            saveBtn.addEventListener('click', function () {
                if (!currentDeploymentId) return;
                const fd = new FormData();
                fd.append('deployment_id', currentDeploymentId);
                fd.append('monteur_notes', notesInput ? notesInput.value : '');
                fd.append('status', statusSelect ? statusSelect.value : 'released');
                fetch(apiBase + '?api=montage_save', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data.success) throw new Error(data.message || 'Speichern fehlgeschlagen');
                        if (pdfFrame && data.pdf_url) {
                            pdfFrame.src = docBase + data.pdf_url + '&inline=1&_=' + Date.now();
                        }
                        showFeedback('Gespeichert. PDF wurde in den Projektdokumenten aktualisiert.', false);
                    })
                    .catch(function (err) {
                        showFeedback(err.message, true);
                    });
            });
        }

        if (closeBtn) closeBtn.addEventListener('click', closeModal);
        if (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeModal();
            });
        }

        document.querySelectorAll('.js-field-open-montage').forEach(function (btn) {
            btn.addEventListener('click', function () {
                try {
                    const payload = JSON.parse(btn.getAttribute('data-deployment') || '{}');
                    open(payload);
                } catch (e) { /* ignore */ }
            });
        });

        global.FieldMontageModal = { open: open, close: closeModal };
    }

    global.initFieldMontageModal = initFieldMontageModal;
})(window);
