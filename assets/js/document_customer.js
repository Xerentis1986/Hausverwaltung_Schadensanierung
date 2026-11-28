(function () {
    'use strict';

    const cfg = window.DocumentFormConfig || {};
    const searchEndpoint = cfg.customerSearchEndpoint || '../customers/customer_search.php';
    const createEndpoint = cfg.customerCreateEndpoint || '../customers/create_customer_ajax.php';
    let debounceTimer = null;
    let abortController = null;
    let pendingCustomerQuery = '';

    function getEls() {
        return {
            input: document.getElementById('customer_search'),
            hidden: document.getElementById('customer_id'),
            suggestions: document.querySelector('.customer-suggestions'),
        };
    }

    function hideSuggestions() {
        const { suggestions } = getEls();
        if (suggestions) suggestions.style.display = 'none';
    }

    function selectCustomer(id, label) {
        const { input, hidden, suggestions } = getEls();
        if (hidden) hidden.value = String(id || '');
        if (input) {
            input.value = label || '';
            input.dataset.selectedLabel = label || '';
        }
        if (suggestions) suggestions.style.display = 'none';
        hidden?.dispatchEvent(new Event('change', { bubbles: true }));
    }

    async function fetchCustomers(query) {
        if (abortController) abortController.abort();
        abortController = new AbortController();
        const url = searchEndpoint + '?q=' + encodeURIComponent(query) + '&limit=15';
        const res = await fetch(url, { signal: abortController.signal, credentials: 'same-origin' });
        if (!res.ok) throw new Error('Suche fehlgeschlagen');
        return res.json();
    }

    function openCustomerModal(query) {
        pendingCustomerQuery = (query || '').trim();
        const company = document.getElementById('new-customer-company');
        const first = document.getElementById('new-customer-first-name');
        const last = document.getElementById('new-customer-last-name');
        if (company) company.value = pendingCustomerQuery;
        if (first) first.value = '';
        if (last) last.value = '';
        document.getElementById('new-customer-modal')?.classList.add('active');
    }

    function closeCustomerModal() {
        document.getElementById('new-customer-modal')?.classList.remove('active');
    }

    async function createNewCustomer() {
        const company = (document.getElementById('new-customer-company')?.value || '').trim();
        const first = (document.getElementById('new-customer-first-name')?.value || '').trim();
        const last = (document.getElementById('new-customer-last-name')?.value || '').trim();
        if (company === '' && first === '' && last === '') {
            alert('Bitte Firmenname oder Vor-/Nachname eingeben.');
            return;
        }

        const formData = new FormData();
        formData.append('company_name', company);
        formData.append('customer_type', document.getElementById('new-customer-type')?.value || 'private');
        formData.append('salutation', document.getElementById('new-customer-salutation')?.value || '');
        formData.append('first_name', first);
        formData.append('last_name', last);
        formData.append('street', document.getElementById('new-customer-street')?.value || '');
        formData.append('zip_code', document.getElementById('new-customer-zip')?.value || '');
        formData.append('city', document.getElementById('new-customer-city')?.value || '');
        formData.append('country', document.getElementById('new-customer-country')?.value || 'Österreich');
        formData.append('email', document.getElementById('new-customer-email')?.value || '');
        formData.append('phone', document.getElementById('new-customer-phone')?.value || '');

        const btn = document.querySelector('#new-customer-modal .btn.btn-primary');
        const oldText = btn ? btn.textContent : '';
        if (btn) { btn.disabled = true; btn.textContent = 'Speichern…'; }

        try {
            const res = await fetch(createEndpoint, { method: 'POST', body: formData, credentials: 'same-origin' });
            const data = await res.json();
            if (!data.success) {
                alert(data.message || 'Kunde konnte nicht erstellt werden.');
                return;
            }
            selectCustomer(data.customer.id, data.customer.label);
            closeCustomerModal();
        } catch (e) {
            alert('Kunde konnte nicht erstellt werden.');
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = oldText; }
        }
    }

    function initCustomerSearch() {
        const { input, hidden, suggestions } = getEls();
        if (!input || !hidden || !suggestions) return;

        input.addEventListener('input', function () {
            const query = (input.value || '').trim();
            if (hidden.value && query !== input.dataset.selectedLabel) {
                hidden.value = '';
            }
            if (query.length < 2) {
                hideSuggestions();
                return;
            }
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(async () => {
                try {
                    const data = await fetchCustomers(query);
                    const rows = data.customers || [];
                    if (rows.length > 0) {
                        suggestions.innerHTML = rows.map(c => (
                            '<div class="customer-suggestion" data-id="' + c.id + '" data-label="' +
                            String(c.label).replace(/"/g, '&quot;') + '">' +
                            String(c.label).replace(/</g, '&lt;') + '</div>'
                        )).join('');
                    } else {
                        const safe = query.replace(/\\/g, '\\\\').replace(/'/g, "\\'");
                        suggestions.innerHTML =
                            '<div class="no-results">Kein Kunde gefunden</div>' +
                            '<div class="new-customer-btn" onclick="openCustomerModal(\'' + safe + '\')">+ "' +
                            query.replace(/</g, '&lt;') + '" als neuen Kunden anlegen</div>';
                    }
                    suggestions.style.display = 'block';
                } catch (err) {
                    if (err.name !== 'AbortError') {
                        suggestions.innerHTML = '<div class="no-results">Suche derzeit nicht verfügbar</div>';
                        suggestions.style.display = 'block';
                    }
                }
            }, 220);
        });

        suggestions.addEventListener('click', function (e) {
            const row = e.target.closest('.customer-suggestion');
            if (!row) return;
            input.dataset.selectedLabel = row.dataset.label || '';
            selectCustomer(row.dataset.id, row.dataset.label);
        });

        document.addEventListener('click', function (e) {
            if (!input.contains(e.target) && !suggestions.contains(e.target)) {
                hideSuggestions();
            }
        });
    }

    document.addEventListener('DOMContentLoaded', initCustomerSearch);

    window.openCustomerModal = openCustomerModal;
    window.closeCustomerModal = closeCustomerModal;
    window.createNewCustomer = createNewCustomer;
})();
