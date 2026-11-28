/**
 * Ausgaben-Modal für Field App
 */
(function (global) {
    'use strict';

    function initFieldExpenseModal(config) {
        const apiBase = config.apiBase || 'field_api.php';
        const modal = document.getElementById('field-expense-modal');
        const form = document.getElementById('field-expense-form');
        const projectSelect = document.getElementById('field-expense-project');
        const dateInput = document.getElementById('field-expense-date');
        const feedbackEl = document.getElementById('field-expense-feedback');
        const btnSave = document.getElementById('btn-save-field-expense');
        const btnClose = document.getElementById('btn-close-field-expense');
        let projectsLoaded = false;

        function showFeedback(message, isError) {
            if (!feedbackEl) return;
            feedbackEl.style.display = '';
            feedbackEl.className = isError ? 'alert alert-error' : 'alert alert-success';
            feedbackEl.textContent = message;
        }

        function loadProjects() {
            if (!projectSelect) return Promise.resolve();
            return fetch(apiBase + '?api=expense_projects', { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success) throw new Error(data.message || 'Projekte nicht geladen');
                    const current = projectSelect.value;
                    projectSelect.innerHTML = '<option value="">— Projekt wählen —</option>';
                    (data.projects || []).forEach(function (p) {
                        const opt = document.createElement('option');
                        opt.value = String(p.id);
                        opt.textContent = p.label || ('Projekt ' + p.id);
                        projectSelect.appendChild(opt);
                    });
                    if (current) projectSelect.value = current;
                    projectsLoaded = true;
                });
        }

        function openExpenseModal(options) {
            options = options || {};
            if (!modal || !form) return;
            if (!projectsLoaded) {
                loadProjects().then(function () { openExpenseModal(options); });
                return;
            }
            if (feedbackEl) {
                feedbackEl.style.display = 'none';
                feedbackEl.textContent = '';
            }
            form.reset();
            if (dateInput) dateInput.value = new Date().toISOString().slice(0, 10);
            if (projectSelect && options.project_id) {
                projectSelect.value = String(options.project_id);
            }
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
        }

        function closeExpenseModal() {
            if (!modal) return;
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
        }

        if (btnClose) btnClose.addEventListener('click', closeExpenseModal);
        if (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeExpenseModal();
            });
        }
        if (btnSave && form) {
            btnSave.addEventListener('click', function () {
                const fd = new FormData(form);
                fd.append('api', 'expense_save');
                btnSave.disabled = true;
                fetch(apiBase, { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data.success) throw new Error(data.message || 'Speichern fehlgeschlagen');
                        showFeedback(data.message || 'Gespeichert.', false);
                        document.dispatchEvent(new CustomEvent('field-expense-saved'));
                        setTimeout(closeExpenseModal, 700);
                    })
                    .catch(function (err) {
                        showFeedback(err.message, true);
                    })
                    .finally(function () {
                        btnSave.disabled = false;
                    });
            });
        }

        loadProjects();
        global.FieldExpenseModal = { open: openExpenseModal, close: closeExpenseModal };
    }

    global.initFieldExpenseModal = initFieldExpenseModal;
})(window);
