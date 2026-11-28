/**
 * Wartungs-Modal für Field App
 */
(function (global) {
    'use strict';

    function initFieldMaintenanceModal(config) {
        const apiBase = config.apiBase || 'field_api.php';
        const modal = document.getElementById('field-maintenance-modal');
        const form = document.getElementById('field-maintenance-form');
        const equipmentInput = document.getElementById('field-maintenance-equipment-id');
        const titleEl = document.getElementById('field-maintenance-modal-title');
        const subtitleEl = document.getElementById('field-maintenance-modal-subtitle');
        const dateInput = document.getElementById('field-maintenance-date');
        const feedbackEl = document.getElementById('field-maintenance-feedback');
        const btnSave = document.getElementById('btn-save-field-maintenance');
        const btnClose = document.getElementById('btn-close-field-maintenance');

        function showFeedback(message, isError) {
            if (!feedbackEl) return;
            feedbackEl.style.display = '';
            feedbackEl.className = isError ? 'alert alert-error' : 'alert alert-success';
            feedbackEl.textContent = message;
        }

        function openMaintenanceModal(options) {
            options = options || {};
            if (!modal || !form || !equipmentInput) return;
            if (feedbackEl) {
                feedbackEl.style.display = 'none';
                feedbackEl.textContent = '';
            }
            form.reset();
            equipmentInput.value = String(options.equipment_id || '');
            if (titleEl) titleEl.textContent = options.label || 'Wartung erfassen';
            if (subtitleEl) subtitleEl.textContent = options.subtitle || '';
            if (dateInput) dateInput.value = new Date().toISOString().slice(0, 10);
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
        }

        function closeMaintenanceModal() {
            if (!modal) return;
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
        }

        if (btnClose) btnClose.addEventListener('click', closeMaintenanceModal);
        if (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeMaintenanceModal();
            });
        }
        if (btnSave && form) {
            btnSave.addEventListener('click', function () {
                const fd = new FormData(form);
                fd.append('api', 'maintenance_save');
                btnSave.disabled = true;
                fetch(apiBase, { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data.success) throw new Error(data.message || 'Speichern fehlgeschlagen');
                        showFeedback(data.message || 'Gespeichert.', false);
                        document.dispatchEvent(new CustomEvent('field-maintenance-saved'));
                        setTimeout(closeMaintenanceModal, 700);
                    })
                    .catch(function (err) {
                        showFeedback(err.message, true);
                    })
                    .finally(function () {
                        btnSave.disabled = false;
                    });
            });
        }

        global.FieldMaintenanceModal = { open: openMaintenanceModal, close: closeMaintenanceModal };
    }

    global.initFieldMaintenanceModal = initFieldMaintenanceModal;
})(window);
