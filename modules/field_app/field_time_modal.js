/**
 * Zeiterfassungs-Modal für Field App
 */
(function (global) {
    'use strict';

    function pad(n) {
        return String(n).padStart(2, '0');
    }

    function nowLocalInputValue() {
        const d = new Date();
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) +
            'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    function initFieldTimeModal(config) {
        const apiBase = config.apiBase || 'field_api.php';
        const modal = document.getElementById('field-time-modal');
        const form = document.getElementById('field-time-form');
        const projectSelect = document.getElementById('field-time-project');
        const titleEl = document.getElementById('field-time-modal-title');
        const subtitleEl = document.getElementById('field-time-modal-subtitle');
        const feedbackEl = document.getElementById('field-time-feedback');
        const btnSave = document.getElementById('btn-save-field-time');
        const btnClose = document.getElementById('btn-close-field-time');
        const billable = document.getElementById('field-time-billable');
        let projectsLoaded = false;

        function showFeedback(message, isError) {
            if (!feedbackEl) return;
            feedbackEl.style.display = '';
            feedbackEl.className = isError ? 'alert alert-error' : 'alert alert-success';
            feedbackEl.textContent = message;
        }

        function loadProjects() {
            if (!projectSelect) return Promise.resolve();
            return fetch(apiBase + '?api=time_projects', { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success) throw new Error(data.message || 'Projekte nicht geladen');
                    const current = projectSelect.value;
                    projectSelect.innerHTML = '<option value="">— Allgemein / ohne Projekt —</option>';
                    (data.projects || []).forEach(function (p) {
                        const opt = document.createElement('option');
                        opt.value = String(p.id);
                        opt.textContent = p.label || ('Projekt ' + p.id);
                        opt.setAttribute('data-hourly', String(p.hourly_rate || 0));
                        projectSelect.appendChild(opt);
                    });
                    if (current) projectSelect.value = current;
                    projectsLoaded = true;
                });
        }

        function openTimeModal(options) {
            options = options || {};
            if (!modal || !form) return;
            if (!projectsLoaded) {
                loadProjects().then(function () { openTimeModal(options); });
                return;
            }
            if (titleEl) titleEl.textContent = 'Zeiterfassung';
            if (subtitleEl) subtitleEl.textContent = options.subtitle || '';
            if (feedbackEl) {
                feedbackEl.style.display = 'none';
                feedbackEl.textContent = '';
            }
            form.reset();
            const startInput = document.getElementById('field-time-start');
            if (startInput) startInput.value = nowLocalInputValue();
            if (projectSelect && options.project_id) {
                projectSelect.value = String(options.project_id);
            }
            const desc = document.getElementById('field-time-description');
            if (desc && options.description) desc.value = options.description;
            if (billable) billable.checked = !!options.project_id;
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
        }

        function closeTimeModal() {
            if (!modal) return;
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
        }

        if (btnClose) btnClose.addEventListener('click', closeTimeModal);
        if (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeTimeModal();
            });
        }
        if (projectSelect) {
            projectSelect.addEventListener('change', function () {
                if (billable) billable.checked = projectSelect.value !== '';
            });
        }
        if (btnSave && form) {
            btnSave.addEventListener('click', function () {
                const fd = new FormData(form);
                fd.append('api', 'time_save');
                btnSave.disabled = true;
                fetch(apiBase, { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data.success) throw new Error(data.message || 'Speichern fehlgeschlagen');
                        showFeedback(data.message || 'Gespeichert.', false);
                        document.dispatchEvent(new CustomEvent('field-time-saved'));
                        setTimeout(closeTimeModal, 700);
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
        global.FieldTimeModal = { open: openTimeModal, close: closeTimeModal, reloadProjects: loadProjects };
    }

    global.initFieldTimeModal = initFieldTimeModal;
})(window);
