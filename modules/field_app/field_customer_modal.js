/**
 * Kunden-Modal für Field App
 */
(function (global) {
    'use strict';

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/"/g, '&quot;');
    }

    function initFieldCustomerModal(config) {
        const apiBase = config.apiBase || 'field_api.php';
        const customerModal = document.getElementById('field-customer-modal');
        const customerModalTitle = document.getElementById('field-customer-modal-title');
        const customerModalSubtitle = document.getElementById('field-customer-modal-subtitle');
        const customerModalContext = document.getElementById('field-customer-modal-context');
        const btnClose = document.getElementById('btn-close-field-customer-modal');

        function renderCustomerContext(data) {
            if (!customerModalContext) return;
            customerModalContext.innerHTML = '';
            const ov = data.overview || {};
            let html = '<div class="field-project-card"><h5>' + escapeHtml(ov.name || 'Kunde') + '</h5>';
            html += '<table class="field-project-table">';
            if (ov.customer_number) html += '<tr><th>Kundennr.</th><td>' + escapeHtml(ov.customer_number) + '</td></tr>';
            if (ov.contact_person) html += '<tr><th>Ansprechpartner</th><td>' + escapeHtml(ov.contact_person) + '</td></tr>';
            if (ov.email) html += '<tr><th>E-Mail</th><td><a href="mailto:' + escapeHtml(ov.email) + '">' + escapeHtml(ov.email) + '</a></td></tr>';
            if (ov.phone) html += '<tr><th>Telefon</th><td><a href="tel:' + escapeHtml(ov.phone) + '">' + escapeHtml(ov.phone) + '</a></td></tr>';
            if (ov.mobile) html += '<tr><th>Mobil</th><td><a href="tel:' + escapeHtml(ov.mobile) + '">' + escapeHtml(ov.mobile) + '</a></td></tr>';
            if (ov.address) html += '<tr><th>Adresse</th><td>' + escapeHtml(ov.address) + '</td></tr>';
            if (ov.assigned_to) html += '<tr><th>Zuständig</th><td>' + escapeHtml(ov.assigned_to) + '</td></tr>';
            html += '</table></div>';
            customerModalContext.insertAdjacentHTML('beforeend', html);

            const contacts = data.contacts || [];
            if (contacts.length) {
                let chtml = '<div class="field-project-card"><h5>Weitere Kontakte</h5><table class="field-project-table"><thead><tr><th>Name</th><th>Rolle</th><th>Kontakt</th></tr></thead><tbody>';
                contacts.forEach(function (c) {
                    chtml += '<tr><td>' + escapeHtml(c.name || '—') + '</td><td>' + escapeHtml(c.role || '—') + '</td><td>';
                    if (c.phone) chtml += escapeHtml(c.phone) + ' ';
                    if (c.email) chtml += escapeHtml(c.email);
                    chtml += '</td></tr>';
                });
                chtml += '</tbody></table></div>';
                customerModalContext.insertAdjacentHTML('beforeend', chtml);
            }

            const projects = data.projects || [];
            if (projects.length) {
                let phtml = '<div class="field-project-card"><h5>Projekte</h5><div class="field-docs-quick-list">';
                projects.forEach(function (p) {
                    phtml += '<button type="button" class="field-entity-card js-field-open-project-from-customer" style="margin-bottom:6px;padding:.65rem .75rem;" ';
                    phtml += 'data-project-id="' + escapeHtml(p.id) + '" data-project-label="' + escapeHtml(p.label || '') + '">';
                    phtml += '<strong style="color:#0d6efd;">' + escapeHtml(p.label || 'Projekt') + '</strong>';
                    if (p.status) phtml += '<div class="meta">Status: ' + escapeHtml(p.status) + '</div>';
                    if (p.project_address) phtml += '<div class="meta">' + escapeHtml(p.project_address) + '</div>';
                    phtml += '</button>';
                });
                phtml += '</div></div>';
                customerModalContext.insertAdjacentHTML('beforeend', phtml);
                customerModalContext.querySelectorAll('.js-field-open-project-from-customer').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        if (global.FieldProjectModal) {
                            global.FieldProjectModal.open({
                                project_id: parseInt(btn.getAttribute('data-project-id') || '0', 10),
                                label: btn.getAttribute('data-project-label') || 'Projekt',
                                subtitle: ov.name || ''
                            });
                        }
                    });
                });
            }

            const notes = data.notes || [];
            if (notes.length) {
                let nhtml = '<div class="field-project-card"><h5>Notizen</h5>';
                notes.forEach(function (n) {
                    nhtml += '<div class="field-note-item"><div class="meta">' + escapeHtml((n.date || '') + (n.user ? ' · ' + n.user : '')) + '</div>';
                    nhtml += '<div>' + escapeHtml(n.text || '') + '</div></div>';
                });
                nhtml += '</div>';
                customerModalContext.insertAdjacentHTML('beforeend', nhtml);
            }
        }

        function openCustomerModal(options) {
            if (!customerModal || !options || !options.customer_id) return;
            if (customerModalTitle) customerModalTitle.textContent = options.label || 'Kunde';
            if (customerModalSubtitle) customerModalSubtitle.textContent = options.subtitle || '';
            if (customerModalContext) customerModalContext.innerHTML = '<div class="media-locked">Kundendaten werden geladen …</div>';
            customerModal.classList.add('is-open');
            customerModal.setAttribute('aria-hidden', 'false');
            fetch(apiBase + '?api=customer_context&customer_id=' + encodeURIComponent(options.customer_id), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success) throw new Error(data.message || 'Kundendaten nicht verfügbar');
                    renderCustomerContext(data);
                })
                .catch(function (err) {
                    if (customerModalContext) {
                        customerModalContext.innerHTML = '<div class="media-locked">' + escapeHtml(err.message) + '</div>';
                    }
                });
        }

        function closeCustomerModal() {
            if (!customerModal) return;
            customerModal.classList.remove('is-open');
            customerModal.setAttribute('aria-hidden', 'true');
        }

        document.querySelectorAll('.js-field-open-customer').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const customerId = parseInt(btn.getAttribute('data-customer-id') || '0', 10);
                if (!customerId) return;
                openCustomerModal({
                    customer_id: customerId,
                    label: btn.getAttribute('data-customer-label') || 'Kunde',
                    subtitle: btn.getAttribute('data-customer-subtitle') || ''
                });
            });
        });

        if (btnClose) btnClose.addEventListener('click', closeCustomerModal);
        if (customerModal) {
            customerModal.addEventListener('click', function (e) {
                if (e.target === customerModal) closeCustomerModal();
            });
        }

        global.FieldCustomerModal = { open: openCustomerModal, close: closeCustomerModal };
    }

    global.initFieldCustomerModal = initFieldCustomerModal;
})(window);
