(function () {
    'use strict';

    const cfg = window.UnitFieldConfig || window.DocumentItemsConfig || {};
    const unitCreateEndpoint = cfg.unitCreateEndpoint || '../settings/create_unit.php';
    const defaultUnits = Array.isArray(cfg.defaultUnits) ? cfg.defaultUnits : [];
    const defaultUnitCode = cfg.defaultUnit || (defaultUnits[0] && defaultUnits[0].code) || 'Stk';

    let pendingUnitTarget = null;
    let pendingUnitCode = '';

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/"/g, '&quot;');
    }

    function resolveUnitContainer(el) {
        if (!el) return null;
        if (el.classList && el.classList.contains('unit-field-container')) {
            return el;
        }
        return el.querySelector ? el.querySelector('.unit-field-container') : null;
    }

    function buildMarkup(fieldName, selectedCode, inputId) {
        const selected = selectedCode || defaultUnitCode;
        const known = new Set(defaultUnits.map((u) => String(u.code || '')));
        let options = defaultUnits.map((u) => {
            const code = String(u.code || '');
            const sel = code === selected ? ' selected' : '';
            return '<option value="' + escapeHtml(code) + '"' + sel + '>' + escapeHtml(code) + '</option>';
        }).join('');
        if (selected && selected !== '–' && !known.has(selected)) {
            options += '<option value="' + escapeHtml(selected) + '" selected>' + escapeHtml(selected) + '</option>';
        }
        const idAttr = inputId ? ' id="' + escapeHtml(inputId) + '"' : '';
        return '<div class="unit-field-container">' +
            '<select name="' + escapeHtml(fieldName) + '"' + idAttr + ' class="item-unit" data-default-unit="' + escapeHtml(defaultUnitCode) + '">' +
            options + '</select>' +
            '<button type="button" class="btn-unit-add" title="Neue Einheit anlegen">+</button>' +
            '</div>';
    }

    function setValue(target, code, name) {
        const container = resolveUnitContainer(target) || target;
        const unitEl = container && container.querySelector
            ? container.querySelector('.item-unit')
            : (container && container.classList && container.classList.contains('item-unit') ? container : null);
        if (!unitEl || !code) return;
        if (unitEl.tagName !== 'SELECT') {
            unitEl.value = code;
            return;
        }
        const hasOption = Array.from(unitEl.options).some((opt) => opt.value === code);
        if (!hasOption) {
            const opt = document.createElement('option');
            opt.value = code;
            opt.textContent = name ? code + ' – ' + name : code;
            unitEl.appendChild(opt);
        }
        unitEl.value = code;
    }

    function initContainer(container) {
        if (!container) return;
        const unitInput = container.querySelector('.item-unit');
        const addBtn = container.querySelector('.btn-unit-add');
        if (!unitInput || unitInput.readOnly || unitInput.disabled) return;
        if (addBtn && addBtn.dataset.unitBound === '1') return;
        if (addBtn) {
            addBtn.dataset.unitBound = '1';
            addBtn.addEventListener('click', function () {
                pendingUnitTarget = container;
                openUnitModal('', null);
            });
        }
    }

    function initAll(root) {
        const scope = root && root.querySelectorAll ? root : document;
        scope.querySelectorAll('.unit-field-container').forEach(initContainer);
    }

    function openUnitModal(code, element) {
        pendingUnitCode = (code || '').trim();
        if (element) {
            pendingUnitTarget = resolveUnitContainer(element) || element.closest('.item-row') || element;
        }
        const codeEl = document.getElementById('new-unit-code');
        const nameEl = document.getElementById('new-unit-name');
        if (codeEl) codeEl.value = pendingUnitCode;
        if (nameEl) nameEl.value = '';
        document.getElementById('new-unit-modal')?.classList.add('active');
    }

    function closeUnitModal() {
        document.getElementById('new-unit-modal')?.classList.remove('active');
        pendingUnitTarget = null;
        pendingUnitCode = '';
    }

    async function createNewUnit() {
        const code = (document.getElementById('new-unit-code')?.value || '').trim();
        const name = (document.getElementById('new-unit-name')?.value || '').trim();
        if (!code) {
            alert('Bitte ein Kürzel eingeben.');
            return;
        }
        const btn = document.querySelector('#new-unit-modal .btn.btn-primary');
        const oldText = btn ? btn.textContent : '';
        if (btn) { btn.disabled = true; btn.textContent = 'Speichern…'; }
        try {
            const formData = new FormData();
            formData.append('code', code);
            formData.append('name', name);
            const res = await fetch(unitCreateEndpoint, { method: 'POST', body: formData, credentials: 'same-origin' });
            const data = await res.json();
            if (!data.success) {
                alert(data.message || 'Einheit konnte nicht erstellt werden.');
                return;
            }
            if (pendingUnitTarget) {
                setValue(pendingUnitTarget, data.unit.code, data.unit.name);
            }
            if (!defaultUnits.some((u) => String(u.code) === String(data.unit.code))) {
                defaultUnits.push({ code: data.unit.code, name: data.unit.name || data.unit.code });
            }
            document.querySelectorAll('.item-unit').forEach((select) => {
                if (select.tagName !== 'SELECT') return;
                if (!Array.from(select.options).some((o) => o.value === data.unit.code)) {
                    const opt = document.createElement('option');
                    opt.value = data.unit.code;
                    opt.textContent = data.unit.code + (data.unit.name ? ' – ' + data.unit.name : '');
                    select.appendChild(opt);
                }
            });
            const articleUnitSelect = document.getElementById('new-article-unit');
            if (articleUnitSelect && !Array.from(articleUnitSelect.options).some((o) => o.value === data.unit.code)) {
                const opt = document.createElement('option');
                opt.value = data.unit.code;
                opt.textContent = data.unit.code + ' – ' + data.unit.name;
                articleUnitSelect.appendChild(opt);
            }
            closeUnitModal();
        } catch (e) {
            alert('Einheit konnte nicht erstellt werden.');
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = oldText; }
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        initAll(document);
    });

    window.UnitFields = {
        initAll: initAll,
        initContainer: initContainer,
        buildMarkup: buildMarkup,
        setValue: setValue,
        openModal: openUnitModal,
        closeModal: closeUnitModal,
        createNew: createNewUnit,
        getDefaultCode: function () { return defaultUnitCode; },
    };
    window.openUnitModal = openUnitModal;
    window.closeUnitModal = closeUnitModal;
    window.createNewUnit = createNewUnit;
})();
