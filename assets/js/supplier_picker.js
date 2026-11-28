/**
 * Lieferantenauswahl mit Volltextsuche (Combobox)
 */
window.SupplierPicker = (function () {
    'use strict';

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, function (m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]);
        });
    }

    function normalize(str) {
        return String(str || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '');
    }

    function supplierLabel(item) {
        const num = String(item.supplier_number || '').trim();
        const name = String(item.company_name || item.label || '').trim();
        if (num && name) {
            return num + ' – ' + name;
        }
        return String(item.label || name || num || '');
    }

    function filterSuppliers(suppliers, query) {
        const q = normalize(query.trim());
        if (q === '') {
            return suppliers.slice(0, 80);
        }
        return suppliers.filter(function (item) {
            const hay = normalize([
                item.supplier_number,
                item.company_name,
                item.label,
                item.vat_id,
            ].join(' '));
            return hay.indexOf(q) !== -1;
        }).slice(0, 80);
    }

    function init(container) {
        const suppliers = JSON.parse(container.dataset.suppliers || '[]');
        const inputId = container.dataset.inputId || 'supplier_id';
        const hidden = document.getElementById(inputId);
        if (!hidden || !Array.isArray(suppliers)) {
            return;
        }

        const selectedId = parseInt(container.dataset.selected || hidden.value || '0', 10) || 0;
        let activeIndex = -1;

        const selectedItem = suppliers.find(function (s) {
            return parseInt(s.id, 10) === selectedId;
        });

        const wrap = document.createElement('div');
        wrap.className = 'supplier-picker__control';

        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'supplier-picker__input';
        input.autocomplete = 'off';
        input.placeholder = 'Lieferant suchen oder aus Liste wählen…';
        input.value = selectedItem ? supplierLabel(selectedItem) : '';
        if (selectedId) {
            hidden.value = String(selectedId);
        }

        const toggleBtn = document.createElement('button');
        toggleBtn.type = 'button';
        toggleBtn.className = 'supplier-picker__toggle';
        toggleBtn.setAttribute('aria-label', 'Lieferantenliste öffnen');
        toggleBtn.textContent = '▾';

        const list = document.createElement('ul');
        list.className = 'supplier-picker__list';
        list.hidden = true;

        wrap.appendChild(input);
        wrap.appendChild(toggleBtn);
        container.appendChild(wrap);
        container.appendChild(list);

        function renderList(items) {
            if (items.length === 0) {
                list.innerHTML = '<li class="supplier-picker__empty">Kein Lieferant gefunden</li>';
                return;
            }
            list.innerHTML = items.map(function (item, index) {
                const id = parseInt(item.id, 10);
                const selected = id === parseInt(hidden.value || '0', 10);
                return (
                    '<li class="supplier-picker__option' + (selected ? ' is-selected' : '') + '" data-id="' + id + '" data-index="' + index + '" role="option">' +
                    escapeHtml(supplierLabel(item)) +
                    '</li>'
                );
            }).join('');
        }

        function openList() {
            renderList(filterSuppliers(suppliers, input.value));
            list.hidden = false;
            container.classList.add('is-open');
            activeIndex = -1;
        }

        function closeList() {
            list.hidden = true;
            container.classList.remove('is-open');
            activeIndex = -1;
        }

        function selectItem(item) {
            if (!item) {
                hidden.value = '';
                input.value = '';
            } else {
                hidden.value = String(item.id);
                input.value = supplierLabel(item);
            }
            closeList();
            hidden.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function highlightOption(index) {
            const options = list.querySelectorAll('.supplier-picker__option');
            options.forEach(function (el) {
                el.classList.remove('is-active');
            });
            if (index >= 0 && index < options.length) {
                options[index].classList.add('is-active');
                options[index].scrollIntoView({ block: 'nearest' });
            }
        }

        input.addEventListener('focus', openList);
        input.addEventListener('input', function () {
            hidden.value = '';
            openList();
        });
        input.addEventListener('keydown', function (e) {
            const options = list.querySelectorAll('.supplier-picker__option');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (list.hidden) {
                    openList();
                }
                activeIndex = Math.min(activeIndex + 1, options.length - 1);
                highlightOption(activeIndex);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                activeIndex = Math.max(activeIndex - 1, 0);
                highlightOption(activeIndex);
            } else if (e.key === 'Enter') {
                if (!list.hidden && activeIndex >= 0 && options[activeIndex]) {
                    e.preventDefault();
                    const id = parseInt(options[activeIndex].getAttribute('data-id'), 10);
                    const item = suppliers.find(function (s) { return parseInt(s.id, 10) === id; });
                    selectItem(item || null);
                }
            } else if (e.key === 'Escape') {
                closeList();
            }
        });

        toggleBtn.addEventListener('click', function () {
            if (list.hidden) {
                input.focus();
                openList();
            } else {
                closeList();
            }
        });

        list.addEventListener('mousedown', function (e) {
            const option = e.target.closest('.supplier-picker__option');
            if (!option) {
                return;
            }
            e.preventDefault();
            const id = parseInt(option.getAttribute('data-id'), 10);
            const item = suppliers.find(function (s) { return parseInt(s.id, 10) === id; });
            selectItem(item || null);
        });

        document.addEventListener('click', function (e) {
            if (!container.contains(e.target)) {
                closeList();
                if (!hidden.value && input.value.trim() !== '') {
                    input.value = '';
                } else if (hidden.value) {
                    const current = suppliers.find(function (s) {
                        return String(s.id) === String(hidden.value);
                    });
                    input.value = current ? supplierLabel(current) : '';
                }
            }
        });
    }

    function initAll(root) {
        (root || document).querySelectorAll('.supplier-picker').forEach(init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { initAll(); });
    } else {
        initAll();
    }

    return { init: init, initAll: initAll };
})();
