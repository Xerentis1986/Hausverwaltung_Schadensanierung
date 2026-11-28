(function () {
    'use strict';

    function getCustomerId() {
        var el = document.getElementById('customer_id');
        if (!el || !el.value) {
            return 0;
        }
        return parseInt(el.value, 10) || 0;
    }

    function setAllProjectOptionsVisible(select, visible) {
        Array.from(select.options).forEach(function (opt, idx) {
            if (idx === 0 || opt.value === '') {
                opt.hidden = false;
                opt.disabled = false;
                return;
            }
            opt.hidden = !visible;
            opt.disabled = !visible;
        });
    }

    function filterProjectOptions() {
        var select = document.querySelector('[data-document-project-select]');
        if (!select) {
            return;
        }

        var customerId = getCustomerId();
        var selected = select.value;
        var visibleCount = 0;
        var hint = document.querySelector('.document-project-hint');

        if (customerId <= 0) {
            setAllProjectOptionsVisible(select, true);
            if (hint) {
                hint.style.display = 'none';
            }
            return;
        }

        Array.from(select.options).forEach(function (opt, idx) {
            if (idx === 0 || opt.value === '') {
                opt.hidden = false;
                opt.disabled = false;
                return;
            }

            var optCustomer = parseInt(opt.getAttribute('data-customer-id') || '0', 10) || 0;
            var show = optCustomer <= 0 || optCustomer === customerId || opt.value === selected;
            opt.hidden = !show;
            opt.disabled = !show;
            if (show) {
                visibleCount++;
            }
        });

        if (visibleCount === 0) {
            setAllProjectOptionsVisible(select, true);
            if (hint) {
                hint.textContent = 'Kein Projekt für diesen Kunden hinterlegt – alle Projekte werden angezeigt.';
                hint.style.display = 'block';
            }
            return;
        }

        if (hint) {
            hint.style.display = 'none';
        }

        if (selected) {
            var selectedOpt = select.querySelector('option[value="' + selected.replace(/"/g, '\\"') + '"]');
            if (selectedOpt && selectedOpt.disabled) {
                select.value = '';
            }
        }
    }

    function initDocumentProjectFilter() {
        var select = document.querySelector('[data-document-project-select]');
        if (!select) {
            return;
        }

        filterProjectOptions();

        var customerEl = document.getElementById('customer_id');
        if (customerEl) {
            customerEl.addEventListener('change', filterProjectOptions);
        }
    }

    document.addEventListener('DOMContentLoaded', initDocumentProjectFilter);
})();
