/**
 * Teilung / Öffnungsarten + technische Skizze (gemeinsam Modal & configure.php)
 */
(function () {
    'use strict';

    window.FensterSashUi = {
        defs: null,
        debounceTimer: null,

        init(options) {
            this.opts = Object.assign({
                apiBase: '../addons/fenster_konfigurator/api.php',
                prefix: 'fk-doc-',
                formRoot: null,
                sketchHostId: null,
                metaListId: null,
                onUpdate: null,
            }, options || {});
            this.formRoot = this.opts.formRoot || document;
            this._lastDivision = null;
            this.loadDefs().then(() => {
                this.bindDivision();
                this.bindElementShape();
                this.rebuildSashFields(true);
                this.scheduleSketch();
            });
        },

        loadDefs() {
            if (this.defs) {
                return Promise.resolve(this.defs);
            }
            return fetch(this.opts.apiBase + '?action=opening_defs')
                .then((r) => r.json())
                .then((data) => {
                    if (data.success) {
                        this.defs = data;
                    }
                    return this.defs;
                })
                .catch(() => null);
        },

        $(id) {
            return document.getElementById(this.opts.prefix + id);
        },

        val(id) {
            const el = this.$(id);
            return el ? el.value : '';
        },

        getProductType() {
            const pt = this.$('product_type');
            if (pt && pt.value) {
                return pt.value;
            }
            const active = this.formRoot.querySelector('.fk-product-tab.active');
            return active ? active.dataset.product : 'fenster';
        },

        bindDivision() {
            const sel = this.$('division_type');
            if (!sel || sel.dataset.bound === '1') {
                return;
            }
            sel.dataset.bound = '1';
            sel.addEventListener('change', () => {
                this.rebuildSashFields(true);
                this.scheduleSketch();
            });
            const hint = this.$('division-hint');
            if (hint && this.defs && this.defs.divisions[sel.value]) {
                hint.textContent = this.defs.divisions[sel.value].hint || '';
            }
        },

        bindElementShape() {
            const sel = this.$('element_shape');
            if (!sel || sel.dataset.bound === '1') {
                return;
            }
            sel.dataset.bound = '1';
            sel.addEventListener('change', () => this.scheduleSketch());
        },

        openingGroupsForProduct(product) {
            if (this.defs && this.defs.opening_groups && this.defs.opening_groups[product]) {
                return this.defs.opening_groups[product];
            }
            const openings = this.defs?.openings || {};
            const flat = {};
            Object.keys(openings).forEach((code) => {
                const o = openings[code];
                if ((o.products || []).indexOf(product) < 0) {
                    return;
                }
                const group = o.group || 'Sonstige';
                if (!flat[group]) {
                    flat[group] = [];
                }
                flat[group].push({ code, label: o.label });
            });
            return flat;
        },

        fillOpeningSelect(selectEl, product, selectedCode) {
            selectEl.innerHTML = '';
            const groups = this.openingGroupsForProduct(product);
            Object.keys(groups).forEach((groupName) => {
                const og = document.createElement('optgroup');
                og.label = groupName;
                (groups[groupName] || []).forEach((opt) => {
                    const o = document.createElement('option');
                    o.value = opt.code;
                    o.textContent = opt.label;
                    if (opt.code === selectedCode) {
                        o.selected = true;
                    }
                    og.appendChild(o);
                });
                selectEl.appendChild(og);
            });
        },

        defaultSashesForDivision(division, product) {
            const divDef = this.defs?.divisions?.[division];
            if (divDef && Array.isArray(divDef.defaults) && divDef.defaults.length) {
                return divDef.defaults.slice();
            }
            const count = parseInt(divDef?.sashes, 10) || 1;
            const fb = product === 'tuer' ? 'tuer_dreh_re_in' : 'dreh_kipp_re';
            const out = [];
            for (let i = 0; i < count; i++) {
                out.push(fb);
            }
            return out;
        },

        rebuildSashFields(useDivisionDefaults) {
            const host = this.$('sash-openings');
            const division = this.val('division_type') || 'teilig_1';
            const product = this.getProductType();
            if (!host || !this.defs) {
                return;
            }

            const divDef = this.defs.divisions[division] || { sashes: 1 };
            const count = parseInt(divDef.sashes, 10) || 1;
            const defaults = window.FK_SASH_DEFAULTS || {};
            let current = [];

            const divisionChanged = this._lastDivision !== null && this._lastDivision !== division;
            if (useDivisionDefaults || divisionChanged) {
                current = this.defaultSashesForDivision(division, product);
            } else {
                host.querySelectorAll('.fk-sash-opening').forEach((sel) => {
                    current.push(sel.value);
                });
                if (!current.length && defaults.sashes) {
                    current = defaults.sashes.slice();
                }
            }
            while (current.length < count) {
                const fb = product === 'tuer' ? 'tuer_dreh_re_in' : 'dreh_kipp_re';
                current.push(fb);
            }
            current = current.slice(0, count);
            this._lastDivision = division;

            host.innerHTML = '';
            for (let i = 0; i < count; i++) {
                const wrap = document.createElement('div');
                wrap.className = 'fk-field';
                const label = document.createElement('label');
                label.textContent = 'Flügel / Feld ' + (i + 1);
                label.setAttribute('for', this.opts.prefix + 'opening_sash_' + i);
                const sel = document.createElement('select');
                sel.id = this.opts.prefix + 'opening_sash_' + i;
                sel.name = 'opening_sashes[]';
                sel.className = 'fk-sash-opening';
                sel.dataset.sashIndex = String(i);
                this.fillOpeningSelect(sel, product, current[i]);
                sel.addEventListener('change', () => this.scheduleSketch());
                wrap.appendChild(label);
                wrap.appendChild(sel);
                host.appendChild(wrap);
            }

            const hint = this.$('division-hint');
            if (hint && divDef.hint) {
                hint.textContent = divDef.hint;
            }
        },

        collectOpeningSashes() {
            const host = this.$('sash-openings');
            const list = [];
            if (!host) {
                return list;
            }
            host.querySelectorAll('.fk-sash-opening').forEach((sel) => {
                list.push(sel.value);
            });
            return list;
        },

        collectConfigPayload(extra) {
            const product = this.getProductType();
            const payload = Object.assign({
                product_type: product,
                manufacturer: this.val('manufacturer'),
                profile_system: this.val('profile_system'),
                glazing: this.val('glazing'),
                color_inner: this.val('color_inner'),
                color_outer: this.val('color_outer'),
                decor: this.val('decor'),
                material: this.val('material'),
                hardware: this.val('hardware'),
                handle: this.val('handle'),
                windowsill: this.val('windowsill'),
                purenit: this.val('purenit'),
                threshold: this.val('threshold'),
                shading_type: this.val('shading_type'),
                element_shape: this.val('element_shape') || 'rechteck',
                division_type: this.val('division_type') || 'teilig_1',
                opening_sashes: this.collectOpeningSashes(),
                width_mm: parseInt(this.val('width_mm'), 10) || 0,
                height_mm: parseInt(this.val('height_mm'), 10) || 0,
                quantity: parseFloat(this.val('quantity')) || 1,
                unit_price: parseFloat(this.val('unit_price')) || 0,
                notes: this.val('notes'),
            }, extra || {});
            return payload;
        },

        scheduleSketch() {
            clearTimeout(this.debounceTimer);
            this.debounceTimer = setTimeout(() => this.fetchSketch(), 180);
        },

        fetchSketch() {
            const host = document.getElementById(this.opts.sketchHostId);
            if (!host) {
                return;
            }
            const product = this.getProductType();
            if (product === 'beschattung') {
                host.innerHTML = '<p class="hint">Beschattung – keine Fensterskizze</p>';
                return;
            }
            const payload = this.collectConfigPayload();
            fetch(this.opts.apiBase + '?action=sketch', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            })
                .then((r) => r.json())
                .then((data) => {
                    if (data.success && data.svg) {
                        host.innerHTML = data.svg;
                    }
                    if (typeof this.opts.onUpdate === 'function') {
                        this.opts.onUpdate(payload, data);
                    }
                })
                .catch(() => {});
        },
    };
})();
