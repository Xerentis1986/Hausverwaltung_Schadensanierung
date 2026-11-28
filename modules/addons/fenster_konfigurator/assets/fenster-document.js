/**
 * Fenster-Konfigurator im Beleg-Formular (Modal + sofortige Positionsübernahme)
 */
(function () {
    'use strict';

    const cfg = window.FK_DOC_CONFIG || {};
    const apiBase = cfg.apiBase || '../addons/fenster_konfigurator/api.php';
    const modal = document.getElementById('fenster-konfigurator-modal');
    const formRoot = document.getElementById('fk-doc-form');
    if (!modal || !formRoot || !window.FensterSashUi) {
        return;
    }

    const metaList = document.getElementById('fk-doc-preview-dl');
    const totalEl = document.getElementById('fk-doc-line-total');
    const applyBtn = document.getElementById('fk-doc-apply-btn');

    function $(id) {
        return document.getElementById('fk-doc-' + id);
    }

    function val(id) {
        const el = $(id);
        return el ? el.value : '';
    }

    function num(id) {
        return parseFloat(val(id)) || 0;
    }

    function fetchJson(url, options) {
        return fetch(url, options).then((r) => r.json());
    }

    function loadProfiles() {
        const manufacturer = val('manufacturer');
        const sel = $('profile_system');
        if (!sel) {
            return Promise.resolve();
        }
        const current = sel.value;
        sel.innerHTML = '<option value="">— Profil wählen —</option>';
        if (!manufacturer) {
            return Promise.resolve();
        }
        return fetchJson(apiBase + '?action=catalog&category=profile_system&manufacturer=' + encodeURIComponent(manufacturer))
            .then((data) => {
                if (!data.success) {
                    return;
                }
                (data.items || []).forEach((item) => {
                    const opt = document.createElement('option');
                    opt.value = item.code;
                    opt.textContent = item.label;
                    if (item.code === current) {
                        opt.selected = true;
                    }
                    sel.appendChild(opt);
                });
            });
    }

    function getProductType() {
        const active = formRoot.querySelector('.fk-product-tab.active');
        return active ? active.dataset.product : 'fenster';
    }

    function setProductType(type) {
        formRoot.querySelectorAll('.fk-product-tab').forEach((t) => {
            t.classList.toggle('active', t.dataset.product === type);
        });
        const sectionKey = type === 'beschattung' ? 'beschattung' : 'fenster_tuer';
        formRoot.querySelectorAll('.fk-section').forEach((s) => {
            s.classList.toggle('active', s.dataset.section === sectionKey);
        });
        const pt = $('product_type');
        if (pt) {
            pt.value = type;
        }
        const isShade = type === 'beschattung';
        formRoot.querySelectorAll('.fk-window-only').forEach((el) => {
            el.classList.toggle('fk-hidden', isShade);
        });
        formRoot.querySelectorAll('.fk-shade-only').forEach((el) => {
            el.classList.toggle('fk-hidden', !isShade);
        });
        formRoot.querySelectorAll('.fk-door-only').forEach((el) => {
            el.classList.toggle('fk-hidden', type !== 'tuer');
        });
        const manufacturer = $('manufacturer');
        if (manufacturer) {
            manufacturer.required = type !== 'beschattung';
        }
        if (window.FensterSashUi) {
            FensterSashUi._lastDivision = null;
            FensterSashUi.rebuildSashFields(true);
            FensterSashUi.scheduleSketch();
        }
        updateMeta();
    }

    function labelFromSelect(id) {
        const el = $(id);
        if (!el || el.selectedIndex < 0) {
            return '—';
        }
        return el.options[el.selectedIndex].text;
    }

    function updateMeta(payload) {
        if (!metaList) {
            return;
        }
        const p = payload || (window.FensterSashUi ? FensterSashUi.collectConfigPayload() : {});
        const rows = [];
        if (p.product_type === 'beschattung') {
            rows.push(['Typ', labelFromSelect('shading_type')]);
        } else {
            rows.push(['Produkt', p.product_type === 'tuer' ? 'Tür' : 'Fenster']);
            rows.push(['Form', labelFromSelect('element_shape')]);
            rows.push(['Teilung', labelFromSelect('division_type')]);
            rows.push(['Hersteller', labelFromSelect('manufacturer')]);
            rows.push(['Profil', labelFromSelect('profile_system')]);
            (p.opening_sashes || []).forEach((code, i) => {
                const sel = $('opening_sash_' + (i));
                const lbl = sel && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex].text : code;
                rows.push(['F' + (i + 1), lbl]);
            });
        }
        rows.push(['Maße', (p.width_mm || 0) + ' × ' + (p.height_mm || 0) + ' mm']);
        rows.push(['Menge', String(p.quantity || 1)]);
        metaList.innerHTML = rows.map(([k, v]) => '<dt>' + k + '</dt><dd>' + v + '</dd>').join('');
        updateTotal();
    }

    function updateTotal() {
        const q = Math.max(0.01, num('quantity'));
        const p = num('unit_price');
        const t = Math.round(q * p * 100) / 100;
        if (totalEl) {
            totalEl.textContent = t.toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
        }
    }

    function openFensterKonfiguratorModal() {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
        loadProfiles().then(() => {
            if (window.FensterSashUi) {
                FensterSashUi.scheduleSketch();
            }
        });
        setProductType($('product_type')?.value || 'fenster');
    }

    function closeFensterKonfiguratorModal() {
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }

    async function applyToDocument() {
        const payload = FensterSashUi.collectConfigPayload({
            persist: document.getElementById('fk-doc-persist')?.checked ? 1 : 0,
            customer_id: document.getElementById('customer_id')?.value || null,
        });
        if (applyBtn) {
            applyBtn.disabled = true;
            applyBtn.textContent = 'Wird übernommen…';
        }
        try {
            const data = await fetchJson(apiBase + '?action=build_line', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            if (!data.success || !data.line) {
                alert(data.message || 'Position konnte nicht erstellt werden.');
                return;
            }
            if (typeof window.applyDocumentLineFromFenster === 'function') {
                window.applyDocumentLineFromFenster(data.line);
            } else {
                alert('Positionsübernahme ist nicht verfügbar.');
                return;
            }
            closeFensterKonfiguratorModal();
        } catch (e) {
            alert('Verbindungsfehler beim Erstellen der Position.');
        } finally {
            if (applyBtn) {
                applyBtn.disabled = false;
                applyBtn.textContent = 'In Position übernehmen';
            }
        }
    }

    FensterSashUi.init({
        apiBase: apiBase,
        prefix: 'fk-doc-',
        formRoot: formRoot,
        sketchHostId: 'fk-doc-sketch-host',
        onUpdate: updateMeta,
    });

    formRoot.querySelectorAll('.fk-product-tab').forEach((tab) => {
        tab.addEventListener('click', () => setProductType(tab.dataset.product));
    });

    $('manufacturer')?.addEventListener('change', () => {
        loadProfiles().then(() => FensterSashUi.scheduleSketch());
    });

    formRoot.querySelectorAll('select, input, textarea').forEach((inp) => {
        if (inp.classList.contains('fk-sash-opening') || inp.id === 'fk-doc-division_type') {
            return;
        }
        inp.addEventListener('input', () => {
            updateTotal();
            FensterSashUi.scheduleSketch();
        });
        inp.addEventListener('change', () => {
            updateTotal();
            FensterSashUi.scheduleSketch();
        });
    });

    applyBtn?.addEventListener('click', applyToDocument);
    modal.addEventListener('click', (e) => {
        if (e.target === modal) {
            closeFensterKonfiguratorModal();
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modal.classList.contains('active')) {
            closeFensterKonfiguratorModal();
        }
    });

    window.openFensterKonfiguratorModal = openFensterKonfiguratorModal;
    window.closeFensterKonfiguratorModal = closeFensterKonfiguratorModal;
})();
