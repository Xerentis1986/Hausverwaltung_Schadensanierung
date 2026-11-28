(function () {
    'use strict';
    // Artikel kommen serverseitig per Live-Suche (skalierbar auf große Artikelmengen)
    const cfg = window.DocumentItemsConfig || {};
    const articleSearchEndpoint = cfg.articleSearchEndpoint || '../offers/article_search.php';
    const articleCreateEndpoint = cfg.articleCreateEndpoint || '../offers/create_article.php';
    const articlePurchasePricesEndpoint = cfg.articlePurchasePricesEndpoint || '../offers/article_purchase_prices.php';
    const unitSearchEndpoint = cfg.unitSearchEndpoint || '../settings/unit_search.php';
    const unitCreateEndpoint = cfg.unitCreateEndpoint || '../settings/create_unit.php';
    const defaultUnits = Array.isArray(cfg.defaultUnits) ? cfg.defaultUnits : [];
    const defaultUnitCode = cfg.defaultUnit || (defaultUnits[0] && defaultUnits[0].code) || 'Stk';
    const articleSearchCache = new Map();
    function getDocumentCustomerId() {
        const sel = document.getElementById('customer_id');
        return sel && sel.value ? (parseInt(sel.value, 10) || 0) : 0;
    }
    let articleSearchDebounceTimer = null;
    let articleSearchAbortController = null;
    let articleListOffset = 0;
    let articleListHasMore = false;
    let currentRow = null;
    let pendingArticleName = '';
    let pendingUnitRow = null;
    let pendingUnitCode = '';

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/"/g, '&quot;');
    }

    function buildUnitFieldMarkup(fieldName, selectedCode) {
        if (window.UnitFields && typeof window.UnitFields.buildMarkup === 'function') {
            return window.UnitFields.buildMarkup(fieldName, selectedCode);
        }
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
        return '<div class="unit-field-container">' +
            '<select name="' + escapeHtml(fieldName) + '" class="item-unit" data-default-unit="' + escapeHtml(defaultUnitCode) + '">' +
            options + '</select>' +
            '<button type="button" class="btn-unit-add" title="Neue Einheit anlegen">+</button>' +
            '</div>';
    }

    function setUnitSelectValue(rowOrSelect, code, name) {
        if (window.UnitFields && typeof window.UnitFields.setValue === 'function') {
            window.UnitFields.setValue(rowOrSelect, code, name);
            return;
        }
        const unitEl = rowOrSelect && rowOrSelect.classList && rowOrSelect.classList.contains('item-unit')
            ? rowOrSelect
            : rowOrSelect && rowOrSelect.querySelector
                ? rowOrSelect.querySelector('.item-unit')
                : null;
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
    
    // Formatierung
    function parseDecimal(value) {
        if (value === null || value === undefined) return 0;
        let s = String(value).trim().replace(/\s/g, '');
        if (s === '') return 0;
        if (s.includes(',')) {
            s = s.replace(/\./g, '').replace(',', '.');
        }
        const n = parseFloat(s);
        return isNaN(n) ? 0 : n;
    }

    function formatNumber(num, decimals = 2) {
        return parseDecimal(num).toLocaleString('de-AT', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals,
        });
    }
    
    function setFieldRequired(el, required) {
        if (!el) return;
        if (required) {
            el.setAttribute('required', 'required');
        } else {
            el.removeAttribute('required');
        }
    }

    function isFieldBeingEdited(el) {
        return el && document.activeElement === el;
    }

    function quantityNeedsDefault(qtyEl) {
        const raw = String(qtyEl?.value ?? '').trim();
        return raw === '' || parseDecimal(qtyEl.value) <= 0;
    }

    function defaultQuantityDisplay(nonPriced) {
        return formatNumber(nonPriced ? 0 : 1);
    }

    function ensureQuantityDefault(qtyEl, nonPriced) {
        if (!qtyEl || isFieldBeingEdited(qtyEl)) {
            return;
        }
        if (quantityNeedsDefault(qtyEl)) {
            qtyEl.value = defaultQuantityDisplay(nonPriced);
        }
    }

    function applyRowTypeUi(row, typeSelect) {
        const nonPriced = (typeSelect === 'info' || typeSelect === 'title' || typeSelect === 'subtitle' || typeSelect === 'group' || typeSelect === 'subtotal');
        const isGroup = typeSelect === 'group';

        const unitPriceEl = row.querySelector('.item-unit-price');
        const qtyEl = row.querySelector('.item-quantity');
        const unitEl = row.querySelector('.item-unit');
        const discPctEl = row.querySelector('.item-discount-percent');
        const discAmtEl = row.querySelector('.item-discount-amount');
        const outlineEl = row.querySelector('.item-outline');
        const descEl = row.querySelector('.article-search');
        const artNoEl = row.querySelector('.item-article-number');

        if (artNoEl) {
            if (nonPriced) {
                artNoEl.value = '';
                artNoEl.disabled = true;
            } else {
                artNoEl.disabled = false;
            }
        }

        if (unitPriceEl) unitPriceEl.readOnly = nonPriced;
        if (discPctEl) discPctEl.readOnly = nonPriced;
        if (discAmtEl) discAmtEl.readOnly = nonPriced;
        setFieldRequired(unitPriceEl, !nonPriced);
        setFieldRequired(qtyEl, !nonPriced);

        if (isGroup) {
            if (qtyEl) {
                ensureQuantityDefault(qtyEl, false);
                qtyEl.readOnly = true;
            }
            if (unitEl) {
                if (unitEl.tagName === 'SELECT') {
                    unitEl.disabled = true;
                    if (!Array.from(unitEl.options).some((opt) => opt.value === '–')) {
                        const opt = document.createElement('option');
                        opt.value = '–';
                        opt.textContent = '–';
                        unitEl.appendChild(opt);
                    }
                } else {
                    unitEl.readOnly = true;
                }
                unitEl.value = '–';
            }
            if (outlineEl) {
                outlineEl.value = '';
                outlineEl.disabled = true;
                outlineEl.placeholder = '—';
                outlineEl.title = 'Bei Gliederungspositionen leer lassen. Unterpositionen erhalten hier die Pos.-Nr. der Gliederung.';
            }
            if (descEl) {
                descEl.placeholder = 'Bezeichnung der Gliederung (z. B. Fenster Erdgeschoss)';
            }
        } else {
            if (qtyEl) {
                qtyEl.readOnly = false;
                ensureQuantityDefault(qtyEl, nonPriced);
            }
            if (unitEl) {
                if (unitEl.tagName === 'SELECT') {
                    unitEl.disabled = false;
                } else {
                    unitEl.readOnly = false;
                }
                if (unitEl.value === '–' || unitEl.value === '') {
                    unitEl.value = unitEl.dataset.defaultUnit || defaultUnitCode;
                }
            }
            if (outlineEl) {
                outlineEl.disabled = false;
                outlineEl.readOnly = false;
                outlineEl.placeholder = '—';
                outlineEl.title = 'Pos.-Nr. der übergeordneten Gliederungsposition';
            }
            if (descEl) {
                descEl.placeholder = 'Artikel suchen oder Beschreibung eingeben...';
            }
        }
    }

    // Zeilenberechnung
    function calculateRow(row) {
        if (!row) return;
        const typeSelectEl = row.querySelector('.item-type-select');
        if (!typeSelectEl) return;
        const qtyEl = row.querySelector('.item-quantity');
        const priceEl = row.querySelector('.item-unit-price');
        const totalEl = row.querySelector('.item-total');
        if (!qtyEl || !priceEl || !totalEl) return;

        const typeSelect = typeSelectEl.value;
        const nonPriced = (typeSelect === 'info' || typeSelect === 'title' || typeSelect === 'subtitle' || typeSelect === 'group' || typeSelect === 'subtotal');
        applyRowTypeUi(row, typeSelect);

        let quantity = parseDecimal(qtyEl.value);
        let unitPrice = parseDecimal(priceEl.value);
        const discPctEl = row.querySelector('.item-discount-percent');
        const discAmtEl = row.querySelector('.item-discount-amount');
        let discountPercent = parseDecimal(discPctEl?.value);
        let discountAmount = parseDecimal(discAmtEl?.value);
        
        // Non-priced items force 0 visually
        if (nonPriced) {
            priceEl.value = formatNumber(0);
            if (discPctEl) discPctEl.value = formatNumber(0);
            if (discAmtEl) discAmtEl.value = formatNumber(0);
            unitPrice = 0;
            discountPercent = 0;
            discountAmount = 0;
        }

        const subtotal = quantity * unitPrice;
        const percentDiscount = subtotal * (discountPercent / 100);
        const total = subtotal - percentDiscount - discountAmount;
        
        totalEl.value = formatNumber(Math.max(0, total));
        
        // Style feedback
        row.className = 'item-row is-' + typeSelect;
        
        calculateTotals();
    }
    
    // Gesamtberechnung
    function applyBlockSubtotals() {
        let block = 0;
        document.querySelectorAll('#items-container .item-row').forEach(row => {
            const type = row.querySelector('.item-type-select')?.value || 'normal';
            if (type === 'subtotal') {
                const totalEl = row.querySelector('.item-total');
                if (totalEl) totalEl.value = formatNumber(block);
                const desc = row.querySelector('.article-search');
                if (desc && !String(desc.value || '').trim()) desc.value = 'Zwischensumme';
                block = 0;
                return;
            }
            if (type === 'title' || type === 'subtitle') {
                block = 0;
                return;
            }
            if (type === 'normal') {
                block += parseDecimal(row.querySelector('.item-total')?.value);
            }
        });
    }

    function calculateTotals() {
        applyBlockSubtotals();
        let subtotal = 0;
        document.querySelectorAll('.item-row').forEach(row => {
            const typeSelectEl = row.querySelector('.item-type-select');
            const totalEl = row.querySelector('.item-total');
            if (!typeSelectEl || !totalEl) return;
            // Only normal types boost the total price!
            if (typeSelectEl.value === 'normal') {
                subtotal += parseDecimal(totalEl.value);
            }
        });
        
        const discountPercent = parseDecimal(document.getElementById('discount_percent')?.value);
        const taxRate = parseDecimal(document.getElementById('tax_rate')?.value);
        
        const discountAmount = subtotal * (discountPercent / 100);
        const subtotalAfterDiscount = subtotal - discountAmount;
        const taxAmount = subtotalAfterDiscount * (taxRate / 100);
        const totalAmount = subtotalAfterDiscount + taxAmount;
        
        const subtotalEl = document.getElementById('subtotal');
        if (!subtotalEl) {
            recalcOutlineSums();
            return;
        }
        subtotalEl.value = formatNumber(subtotal);
        const discountAmountEl = document.getElementById('discount_amount');
        if (discountAmountEl) discountAmountEl.value = formatNumber(discountAmount);
        const taxAmountEl = document.getElementById('tax_amount');
        if (taxAmountEl) taxAmountEl.value = formatNumber(taxAmount);
        const totalAmountEl = document.getElementById('total_amount');
        if (totalAmountEl) totalAmountEl.value = formatNumber(totalAmount);

        recalcOutlineSums();
        if (typeof window.recalcCalcTotals === 'function') {
            window.recalcCalcTotals();
        }
    }

    function bindRowCalculationEvents(row) {
        if (!row || row.dataset.calcBound === '1') {
            return;
        }
        row.dataset.calcBound = '1';

        const typeSelect = row.querySelector('.item-type-select');
        if (typeSelect) {
            typeSelect.addEventListener('change', () => {
                calculateRow(row);
                updatePositions();
            });
        }

        ['.item-quantity', '.item-unit-price', '.item-discount-percent', '.item-discount-amount'].forEach((selector) => {
            const el = row.querySelector(selector);
            if (!el) return;
            const handler = () => calculateRow(row);
            el.addEventListener('input', handler);
            el.addEventListener('change', handler);
        });

        const outline = row.querySelector('.item-outline');
        if (outline) {
            outline.addEventListener('input', () => recalcOutlineSums());
            outline.addEventListener('change', () => recalcOutlineSums());
        }
    }

    function setupItemsContainerDelegation() {
        const container = document.getElementById('items-container');
        if (!container || container.dataset.calcDelegated === '1') {
            return;
        }
        container.dataset.calcDelegated = '1';
        container.addEventListener('input', (e) => {
            const el = e.target;
            if (!el || !el.closest('.item-row')) return;
            if (!el.matches('.item-quantity, .item-unit-price, .item-discount-percent, .item-discount-amount')) {
                return;
            }
            calculateRow(el.closest('.item-row'));
        });
        container.addEventListener('change', (e) => {
            const el = e.target;
            if (!el || !el.closest('.item-row')) return;
            if (el.matches('.item-type-select, .item-quantity, .item-unit-price, .item-discount-percent, .item-discount-amount')) {
                calculateRow(el.closest('.item-row'));
            }
        });
    }

    function recalcOutlineSums() {
        const sums = {};
        document.querySelectorAll('.item-row').forEach(row => {
            const type = row.querySelector('.item-type-select').value;
            if (type !== 'normal') return;
            const outline = (row.querySelector('.item-outline')?.value || '').trim();
            if (!outline) return;
            const v = parseDecimal(row.querySelector('.item-total')?.value);
            sums[outline] = (sums[outline] || 0) + v;
        });

        document.querySelectorAll('.item-row').forEach(row => {
            const type = row.querySelector('.item-type-select').value;
            if (type !== 'group') return;
            const key = (row.querySelector('.item-position')?.value || '').trim();
            const val = sums[key] || 0;
            const totalEl = row.querySelector('.item-total');
            if (totalEl) totalEl.value = formatNumber(val);
        });
    }
    
    async function fetchArticleMatches(query, categoryId, includeCategories, offset) {
        const normalizedQuery = (query || '').trim().toLowerCase();
        const safeOffset = offset || 0;
        const customerId = getDocumentCustomerId();
        const key = `${normalizedQuery}|${categoryId || 0}|${includeCategories ? 1 : 0}|${safeOffset}|${customerId}`;
        if (articleSearchCache.has(key)) {
            return articleSearchCache.get(key);
        }

        if (articleSearchAbortController) {
            articleSearchAbortController.abort();
        }
        articleSearchAbortController = new AbortController();

        const response = await fetch(
            `${articleSearchEndpoint}?q=${encodeURIComponent(normalizedQuery)}&category_id=${encodeURIComponent(categoryId || 0)}&customer_id=${customerId}&limit=200&offset=${safeOffset}&include_categories=${includeCategories ? 1 : 0}`,
            { signal: articleSearchAbortController.signal }
        );
        if (!response.ok) {
            throw new Error('Suche fehlgeschlagen');
        }
        const payload = await response.json();
        const result = {
            articles: Array.isArray(payload.articles) ? payload.articles : [],
            categories: Array.isArray(payload.categories) ? payload.categories : [],
            has_more: !!payload.has_more
        };
        articleSearchCache.set(key, result);
        return result;
    }

    function setupUnitField(row) {
        if (window.UnitFields && typeof window.UnitFields.initContainer === 'function') {
            const container = row.classList && row.classList.contains('unit-field-container')
                ? row
                : row.querySelector('.unit-field-container');
            if (container) {
                window.UnitFields.initContainer(container);
            }
            return;
        }
        const unitInput = row.querySelector('.item-unit');
        const addBtn = row.querySelector('.btn-unit-add');
        if (!unitInput || unitInput.readOnly || unitInput.disabled) return;
        if (addBtn) {
            addBtn.addEventListener('click', function () {
                pendingUnitRow = row;
                openUnitModal('', null);
            });
        }
    }

    function openUnitModal(code, element) {
        if (window.UnitFields && typeof window.UnitFields.openModal === 'function') {
            window.UnitFields.openModal(code, element);
            return;
        }
        pendingUnitCode = (code || '').trim();
        pendingUnitRow = element ? element.closest('.item-row') : currentRow;
        const codeEl = document.getElementById('new-unit-code');
        const nameEl = document.getElementById('new-unit-name');
        if (codeEl) codeEl.value = pendingUnitCode;
        if (nameEl) nameEl.value = '';
        document.getElementById('new-unit-modal')?.classList.add('active');
    }

    function closeUnitModal() {
        if (window.UnitFields && typeof window.UnitFields.closeModal === 'function') {
            window.UnitFields.closeModal();
            return;
        }
        document.getElementById('new-unit-modal')?.classList.remove('active');
        pendingUnitRow = null;
        pendingUnitCode = '';
    }

    async function createNewUnit() {
        if (window.UnitFields && typeof window.UnitFields.createNew === 'function') {
            return window.UnitFields.createNew();
        }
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
            if (pendingUnitRow) {
                setUnitSelectValue(pendingUnitRow, data.unit.code, data.unit.name);
            }
            if (!defaultUnits.some((u) => String(u.code) === String(data.unit.code))) {
                defaultUnits.push({ code: data.unit.code, name: data.unit.name || data.unit.code });
            }
            const articleUnitSelect = document.getElementById('new-article-unit');
            if (articleUnitSelect && !Array.from(articleUnitSelect.options).some(o => o.value === data.unit.code)) {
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

    function articleUnitPurchasePrice(article) {
        const ek = parseFloat(article?.purchase_price);
        if (!isNaN(ek) && ek > 0) return ek;
        const cost = parseFloat(article?.cost_price);
        if (!isNaN(cost) && cost > 0) return cost;
        return 0;
    }

    function setRowPurchasePrice(row, unitPrice) {
        if (!row) return;
        const el = row.querySelector('.item-purchase-price');
        if (el) el.value = String(unitPrice || 0);
    }

    function isOfferPricedRowType(type) {
        return (type || 'normal') === 'normal';
    }

    function getRowPurchaseCostTotal(row) {
        if (!row) return 0;
        const itemType = row.querySelector('.item-type-select')?.value || 'normal';
        if (!isOfferPricedRowType(itemType)) return 0;
        const qty = parseFloat(row.querySelector('.item-quantity')?.value) || 0;
        const unitEk = parseFloat(row.querySelector('.item-purchase-price')?.value) || 0;
        return Math.round(unitEk * qty * 100) / 100;
    }

    function setRowArticleNumber(row, number) {
        const el = row?.querySelector('.item-article-number');
        if (!el || el.disabled) return;
        el.value = (number || '').trim();
    }

    // Artikelsuche (serverseitig + debounce)
    function setupArticleSearch(row) {
        const searchInput = row.querySelector('.article-search');
        const suggestions = row.querySelector('.article-suggestions');
        
        searchInput.addEventListener('input', function() {
            const rawQuery = this.value;
            const query = rawQuery.trim();
            if (query.length < 2) {
                suggestions.style.display = 'none';
                return;
            }

            clearTimeout(articleSearchDebounceTimer);
            articleSearchDebounceTimer = setTimeout(async () => {
                try {
                    const payload = await fetchArticleMatches(query, 0, false, 0);
                    const matches = payload.articles;
                    if (matches.length > 0) {
                        suggestions.innerHTML = matches.map(a => `
                            <div class="article-suggestion" data-id="${a.id}" data-name="${a.name}" data-article-number="${a.article_number || ''}" data-price="${a.effective_price}" data-unit="${a.unit}" data-purchase-price="${articleUnitPurchasePrice(a)}">
                                <div>
                                    <div class="article-name">${a.name}</div>
                                    <div class="article-number">${a.article_number}</div>
                                </div>
                                <div class="article-price">${formatNumber(a.effective_price)} €${a.is_customer_price ? ' <span class="badge-customer-price">Kundenpreis</span>' : ''} ${parseFloat(a.datanorm_surcharge || 0) > 0 && !a.is_customer_price ? `<small>(inkl. Z: +${formatNumber(a.datanorm_surcharge)})</small>` : ''}</div>
                            </div>
                        `).join('');
                        suggestions.style.display = 'block';
                    } else {
                        const safeQuery = query.replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '&quot;');
                        suggestions.innerHTML = `
                            <div class="no-results">Kein Artikel gefunden</div>
                            <div class="new-article-btn" onclick="openNewArticleModal('${safeQuery}', this)">+ "${query}" als neuen Artikel anlegen</div>
                        `;
                        suggestions.style.display = 'block';
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        suggestions.innerHTML = '<div class="no-results">Suche derzeit nicht verfügbar</div>';
                        suggestions.style.display = 'block';
                    }
                }
            }, 220);
        });
        
        // Klick auf Vorschlag
        suggestions.addEventListener('click', function(e) {
            const suggestion = e.target.closest('.article-suggestion');
            if (suggestion) {
                searchInput.value = suggestion.dataset.name;
                row.querySelector('.item-unit-price').value = formatNumber(suggestion.dataset.price);
                setUnitSelectValue(row, suggestion.dataset.unit || defaultUnitCode);
                const articleIdEl = row.querySelector('.item-article-id');
                if (articleIdEl && suggestion.dataset.id) {
                    articleIdEl.value = suggestion.dataset.id;
                }
                setRowArticleNumber(row, suggestion.dataset.articleNumber || '');
                setRowPurchasePrice(row, parseFloat(suggestion.dataset.purchasePrice) || 0);
                suggestions.style.display = 'none';
                calculateRow(row);
            }
        });
        
        // Schließen bei Klick außerhalb
        document.addEventListener('click', function(e) {
            if (!searchInput.contains(e.target) && !suggestions.contains(e.target)) {
                suggestions.style.display = 'none';
            }
        });
    }
    
    // Neuer Artikel Modal
    function openNewArticleModal(name, element) {
        pendingArticleName = (name || '').trim();
        currentRow = element.closest('.item-row');
        document.getElementById('new-article-name').value = pendingArticleName;
        document.getElementById('new-article-description').value = '';
        document.getElementById('new-article-number').value = '';
        document.getElementById('new-article-unit').value = defaultUnitCode;
        document.getElementById('new-article-barcode').value = '';
        document.getElementById('new-article-supplier-number').value = '';
        document.getElementById('new-article-storage-location').value = '';
        document.getElementById('new-article-purchase-price').value = '0';
        document.getElementById('new-article-price').value = '0';
        document.getElementById('new-article-cost-price').value = '0';
        document.getElementById('new-article-stock').value = '0';
        document.getElementById('new-article-min-stock').value = '0';
        document.getElementById('new-article-reorder-point').value = '0';
        document.getElementById('new-article-max-stock').value = '0';
        document.getElementById('new-article-is-service').checked = false;
        document.getElementById('new-article-notes').value = '';
        document.getElementById('new-article-category').value = '';
        document.getElementById('new-article-supplier').value = '';
        document.getElementById('new-article-tax-rate').value = String(cfg.defaultTaxRate || '20');
        document.getElementById('new-article-modal').classList.add('active');
    }
    
    function closeModal() {
        document.getElementById('new-article-modal').classList.remove('active');
    }
    
    async function createNewArticle() {
        const name = (document.getElementById('new-article-name').value || '').trim();
        const number = (document.getElementById('new-article-number').value || '').trim();
        const description = (document.getElementById('new-article-description').value || '').trim();
        const unit = (document.getElementById('new-article-unit').value || 'Stk').trim();
        const taxRate = parseFloat(document.getElementById('new-article-tax-rate').value || '0') || 0;
        const purchasePrice = parseFloat(document.getElementById('new-article-purchase-price').value || '0') || 0;
        const sellingPrice = parseFloat(document.getElementById('new-article-price').value || '0') || 0;
        const costPrice = parseFloat(document.getElementById('new-article-cost-price').value || '0') || 0;
        const stockQuantity = parseFloat(document.getElementById('new-article-stock').value || '0') || 0;
        const minStock = parseFloat(document.getElementById('new-article-min-stock').value || '0') || 0;
        const reorderPoint = parseFloat(document.getElementById('new-article-reorder-point').value || '0') || 0;
        const maxStock = parseFloat(document.getElementById('new-article-max-stock').value || '0') || 0;
        const categoryId = document.getElementById('new-article-category').value || '';
        const supplierId = document.getElementById('new-article-supplier').value || '';
        const barcode = (document.getElementById('new-article-barcode').value || '').trim();
        const supplierArticleNumber = (document.getElementById('new-article-supplier-number').value || '').trim();
        const storageLocation = (document.getElementById('new-article-storage-location').value || '').trim();
        const notes = (document.getElementById('new-article-notes').value || '').trim();
        const isService = document.getElementById('new-article-is-service').checked ? '1' : '0';

        if (!name) {
            alert('Bitte eine Bezeichnung eingeben.');
            return;
        }
        if (number.length > 50) {
            alert('Artikelnummer darf maximal 50 Zeichen lang sein.');
            return;
        }
        if (sellingPrice < 0) {
            alert('Der Verkaufspreis darf nicht negativ sein.');
            return;
        }

        const submitBtn = document.querySelector('#new-article-modal .btn.btn-primary');
        const oldBtnText = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Speichern...';
        }

        try {
            const payload = new URLSearchParams();
            payload.set('name', name);
            payload.set('article_number', number);
            payload.set('description', description);
            payload.set('unit', unit || 'Stk');
            payload.set('tax_rate', String(taxRate));
            payload.set('purchase_price', String(purchasePrice));
            payload.set('selling_price', String(sellingPrice));
            payload.set('cost_price', String(costPrice));
            payload.set('stock_quantity', String(stockQuantity));
            payload.set('min_stock', String(minStock));
            payload.set('reorder_point', String(reorderPoint));
            payload.set('max_stock', String(maxStock));
            payload.set('category_id', categoryId);
            payload.set('supplier_id', supplierId);
            payload.set('barcode', barcode);
            payload.set('supplier_article_number', supplierArticleNumber);
            payload.set('storage_location', storageLocation);
            payload.set('notes', notes);
            payload.set('is_service', isService);

            const response = await fetch(articleCreateEndpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: payload.toString()
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Artikel konnte nicht gespeichert werden.');
            }

            // Aktuelle Zeile füllen
            if (currentRow) {
                currentRow.querySelector('.article-search').value = result.article.name;
                currentRow.querySelector('.item-unit-price').value = result.article.effective_price;
                setUnitSelectValue(currentRow, result.article.unit || defaultUnitCode);
                const articleIdEl = currentRow.querySelector('.item-article-id');
                if (articleIdEl && result.article.id) {
                    articleIdEl.value = result.article.id;
                }
                setRowArticleNumber(currentRow, result.article.article_number || '');
                setRowPurchasePrice(currentRow, articleUnitPurchasePrice(result.article));
                currentRow.querySelector('.article-suggestions').style.display = 'none';
                calculateRow(currentRow);
            }

            closeModal();
            alert('Artikel wurde erfolgreich angelegt.');
        } catch (err) {
            alert(err.message || 'Artikel konnte nicht angelegt werden.');
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = oldBtnText || 'Artikel anlegen';
            }
        }
    }

    async function openArticleListModal() {
        document.getElementById('article-list-modal').classList.add('active');
        document.getElementById('article-list-search').focus();
        await ensureArticleCategoriesLoaded();
        loadArticleList();
    }
    function closeArticleListModal() {
        document.getElementById('article-list-modal').classList.remove('active');
    }
    function getTargetRowForArticleInsert() {
        if (currentRow && document.body.contains(currentRow)) {
            return currentRow;
        }
        const active = document.activeElement ? document.activeElement.closest('.item-row') : null;
        if (active) return active;
        const rows = document.querySelectorAll('.item-row');
        return rows.length ? rows[rows.length - 1] : null;
    }
    function fillRowWithArticle(row, article) {
        if (!row || !article) return;
        const desc = row.querySelector('.article-search');
        const price = row.querySelector('.item-unit-price');
        const unit = row.querySelector('.item-unit');
        if (desc) desc.value = article.name || '';
        if (price) price.value = formatNumber(article.effective_price || 0);
        if (unit) setUnitSelectValue(unit, article.unit || defaultUnitCode);
        const articleIdEl = row.querySelector('.item-article-id');
        if (articleIdEl && article.id) {
            articleIdEl.value = article.id;
        }
        setRowArticleNumber(row, article.article_number || '');
        setRowPurchasePrice(row, articleUnitPurchasePrice(article));
        calculateRow(row);
    }

    function isItemRowEmpty(row) {
        if (!row) return true;
        const desc = (row.querySelector('.article-search')?.value || '').trim();
        const price = parseDecimal(row.querySelector('.item-unit-price')?.value);
        return desc === '' && price === 0;
    }

    function stripFkMarkerFromDescription(text) {
        const raw = String(text || '');
        const m = raw.match(/\n?\{\{FK:([A-Za-z0-9_\-]+)\}\}\s*$/);
        if (!m) {
            return { text: raw, marker: '' };
        }
        return { text: raw.replace(m[0], '').trim(), marker: m[1] };
    }

    function fillRowWithDocumentLine(row, line) {
        if (!row || !line) return;
        const desc = row.querySelector('.article-search');
        const qty = row.querySelector('.item-quantity');
        const unit = row.querySelector('.item-unit');
        const price = row.querySelector('.item-unit-price');
        const typeSelect = row.querySelector('.item-type-select');
        if (typeSelect) typeSelect.value = line.item_type || 'normal';
        if (desc) {
            const parsed = stripFkMarkerFromDescription(line.description || '');
            desc.value = parsed.text;
            if (parsed.marker) {
                desc.dataset.fkMarker = parsed.marker;
            } else {
                delete desc.dataset.fkMarker;
            }
        }
        if (qty) qty.value = formatNumber(line.quantity ?? 1);
        if (unit) setUnitSelectValue(unit, line.unit || defaultUnitCode);
        if (price) price.value = formatNumber(line.unit_price ?? 0);
        const discPct = row.querySelector('.item-discount-percent');
        const discAmt = row.querySelector('.item-discount-amount');
        if (discPct) discPct.value = formatNumber(line.discount_percent ?? 0);
        if (discAmt) discAmt.value = formatNumber(line.discount_amount ?? 0);
        const outline = row.querySelector('.item-outline');
        if (outline && line.outline_position != null && line.outline_position !== '') {
            outline.value = line.outline_position;
        }
        const articleIdEl = row.querySelector('.item-article-id');
        if (articleIdEl && line.article_id) {
            articleIdEl.value = line.article_id;
        } else if (articleIdEl) {
            articleIdEl.value = '';
        }
        setRowArticleNumber(row, line.article_number || '');
        setRowPurchasePrice(row, parseFloat(line.purchase_price) || 0);
        calculateRow(row);
    }

    function applyDocumentLineFromFenster(line) {
        if (!line) return;
        let row = getTargetRowForArticleInsert();
        if (!row || !isItemRowEmpty(row)) {
            addItemRow();
            const rows = document.querySelectorAll('.item-row');
            row = rows.length ? rows[rows.length - 1] : null;
        }
        fillRowWithDocumentLine(row, line);
        updatePositions();
        calculateTotals();
        if (row) {
            row.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }
    async function loadArticleList() {
        const tbody = document.getElementById('article-list-results');
        const query = (document.getElementById('article-list-search').value || '').trim();
        const categoryId = parseInt(document.getElementById('article-list-category').value || '0', 10) || 0;
        tbody.innerHTML = '<tr><td colspan="5" class="hint">Suche läuft...</td></tr>';
        try {
            const payload = await fetchArticleMatches(query, categoryId, false, 0);
            const matches = payload.articles;
            articleListOffset = matches.length;
            articleListHasMore = !!payload.has_more;
            document.getElementById('article-list-more-wrap').style.display = articleListHasMore ? 'block' : 'none';
            if (!matches.length) {
                tbody.innerHTML = '<tr><td colspan="5" class="hint">Keine Artikel gefunden.</td></tr>';
                return;
            }
            tbody.innerHTML = matches.map((a, idx) => `
                <tr>
                    <td>${a.article_number || '-'}</td>
                    <td>${a.name || '-'}</td>
                    <td>${a.unit || 'Stk'}</td>
                    <td>${formatNumber(a.effective_price || 0)} €</td>
                    <td><button type="button" class="btn btn-sm btn-primary" data-idx="${idx}">Übernehmen</button></td>
                </tr>
            `).join('');
            tbody.querySelectorAll('button[data-idx]').forEach(btn => {
                btn.addEventListener('click', function() {
                    const a = matches[parseInt(this.dataset.idx, 10)];
                    const target = getTargetRowForArticleInsert();
                    if (!target) return;
                    fillRowWithArticle(target, a);
                    closeArticleListModal();
                });
            });
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="5" class="hint">Suche fehlgeschlagen.</td></tr>';
            document.getElementById('article-list-more-wrap').style.display = 'none';
        }
    }
    async function loadMoreArticleList() {
        if (!articleListHasMore) return;
        const tbody = document.getElementById('article-list-results');
        const query = (document.getElementById('article-list-search').value || '').trim();
        const categoryId = parseInt(document.getElementById('article-list-category').value || '0', 10) || 0;
        try {
            const payload = await fetchArticleMatches(query, categoryId, false, articleListOffset);
            const matches = payload.articles || [];
            if (!matches.length) {
                articleListHasMore = false;
                document.getElementById('article-list-more-wrap').style.display = 'none';
                return;
            }
            articleListOffset += matches.length;
            articleListHasMore = !!payload.has_more;
            document.getElementById('article-list-more-wrap').style.display = articleListHasMore ? 'block' : 'none';
            const rowsHtml = matches.map((a, idx) => `
                <tr>
                    <td>${a.article_number || '-'}</td>
                    <td>${a.name || '-'}</td>
                    <td>${a.unit || 'Stk'}</td>
                    <td>${formatNumber(a.effective_price || 0)} €</td>
                    <td><button type="button" class="btn btn-sm btn-primary" data-idx="${idx}">Übernehmen</button></td>
                </tr>
            `).join('');
            const temp = document.createElement('tbody');
            temp.innerHTML = rowsHtml;
            const start = tbody.querySelectorAll('tr').length;
            Array.from(temp.children).forEach((tr, i) => {
                const btn = tr.querySelector('button[data-idx]');
                if (btn) {
                    const item = matches[i];
                    btn.removeAttribute('data-idx');
                    btn.addEventListener('click', function() {
                        const target = getTargetRowForArticleInsert();
                        if (!target) return;
                        fillRowWithArticle(target, item);
                        closeArticleListModal();
                    });
                }
                tbody.appendChild(tr);
            });
        } catch (e) {
            // ignore pagination errors silently
        }
    }
    async function ensureArticleCategoriesLoaded() {
        const select = document.getElementById('article-list-category');
        if (!select || select.dataset.loaded === '1') {
            return;
        }
        try {
            const payload = await fetchArticleMatches('', 0, true, 0);
            const categories = payload.categories || [];
            const current = select.value || '0';
            select.innerHTML = '<option value="0">Alle Kategorien</option>' +
                categories.map(c => `<option value="${c.id}">${c.name}</option>`).join('');
            select.value = current;
            select.dataset.loaded = '1';
        } catch (e) {
            // ignore
        }
    }
    
    function previousGroupPosition(row) {
        let prev = row ? row.previousElementSibling : null;
        while (prev && prev.classList && prev.classList.contains('item-row')) {
            const type = prev.querySelector('.item-type-select')?.value || 'normal';
            if (type === 'group') {
                return (prev.querySelector('.item-position')?.value || '').trim();
            }
            prev = prev.previousElementSibling;
        }
        return '';
    }

    // Neue Position hinzufügen
    function addItemRow(options) {
        const opts = options || {};
        const presetType = opts.itemType || 'normal';
        const container = document.getElementById('items-container');
        const newIndex = Date.now();
        const includeArticleId = container && container.dataset.includeArticleId === '1';
        
        const newRow = document.createElement('div');
        newRow.className = 'item-row is-normal';
        newRow.dataset.index = newIndex;
        newRow.innerHTML = `
            <div class="row-move-controls">
                <button type="button" class="move-btn move-up" title="Nach oben">▲</button>
                <div class="drag-handle" draggable="true" title="Ziehen zum Verschieben">⋮⋮</div>
                <button type="button" class="move-btn move-down" title="Nach unten">▼</button>
            </div>
            <input type="number" name="items[${newIndex}][position]" value="" class="item-position" readonly>

            <input type="number" name="items[${newIndex}][outline_position]" value="" class="item-outline" min="1" step="1" placeholder="—">
            
            <select name="items[${newIndex}][item_type]" class="item-type-select">
                <option value="normal">Normal</option>
                <option value="group">Gliederungsposition</option>
                <option value="title">Titel</option>
                <option value="subtitle">Zwischenüberschrift</option>
                <option value="alternative">Alternativ</option>
                <option value="optional">Optional</option>
                <option value="info">Info</option>
                <option value="subtotal">Zwischensumme</option>
            </select>

            <input type="text" class="item-article-number" value="" readonly tabindex="-1" placeholder="—" title="Artikelnummer aus dem Stamm">

            <div class="article-search-container">
                <textarea name="items[${newIndex}][description]" rows="2" 
                          class="article-search" placeholder="Artikel suchen oder Beschreibung eingeben..." required></textarea>
                ${includeArticleId ? `<input type="hidden" name="items[${newIndex}][article_id]" class="item-article-id" value="">` : ''}
                <input type="hidden" class="item-purchase-price" value="0">
                <div class="article-suggestions"></div>
            </div>
            
            <input type="text" inputmode="decimal" autocomplete="off" name="items[${newIndex}][quantity]" value="1,00" class="item-decimal-input item-quantity" required>
            ${buildUnitFieldMarkup('items[' + newIndex + '][unit]', defaultUnitCode)}
            <input type="text" inputmode="decimal" autocomplete="off" name="items[${newIndex}][unit_price]" value="0,00" class="item-decimal-input item-unit-price" required>
            <input type="text" inputmode="decimal" autocomplete="off" name="items[${newIndex}][discount_percent]" value="0,00" class="item-decimal-input item-discount-percent" placeholder="%">
            <input type="text" inputmode="decimal" autocomplete="off" name="items[${newIndex}][discount_amount]" value="0,00" class="item-decimal-input item-discount-amount" placeholder="€">
            <input type="text" inputmode="decimal" autocomplete="off" name="items[${newIndex}][total_price]" value="0,00" class="item-decimal-input item-total" readonly>
            <button type="button" class="btn btn-sm btn-danger remove-item">×</button>
        `;
        
        container.appendChild(newRow);

        const typeSelect = newRow.querySelector('.item-type-select');
        if (typeSelect && presetType !== 'normal') {
            typeSelect.value = presetType;
        }

        const parentGroupPos = previousGroupPosition(newRow);
        const outline = newRow.querySelector('.item-outline');
        if (outline && presetType === 'normal' && parentGroupPos) {
            outline.value = parentGroupPos;
        }

        setupRow(newRow);
        updatePositions();
        calculateTotals();

        const focusTarget = presetType === 'group'
            ? newRow.querySelector('.article-search')
            : newRow.querySelector('.article-search');
        if (focusTarget) {
            focusTarget.focus();
        }
    }

    function addGroupItemRow() {
        addItemRow({ itemType: 'group' });
    }
    
    // Zeile einrichten
    function setupRow(row) {
        setupArticleSearch(row);
        setupUnitField(row);
        bindRowCalculationEvents(row);
        
        // Löschen
        row.querySelector('.remove-item').addEventListener('click', function() {
            if (document.querySelectorAll('.item-row').length > 1) {
                row.remove();
                updatePositions();
                calculateTotals();
            } else {
                alert('Mindestens eine Position erforderlich');
            }
        });

        // Manuelles Verschieben (robuster Fallback zu Drag&Drop)
        const upBtn = row.querySelector('.move-up');
        const downBtn = row.querySelector('.move-down');
        if (upBtn) {
            upBtn.addEventListener('click', function () {
                const prev = row.previousElementSibling;
                if (!prev) return;
                row.parentNode.insertBefore(row, prev);
                updatePositions();
                calculateTotals();
            });
        }
        if (downBtn) {
            downBtn.addEventListener('click', function () {
                const next = row.nextElementSibling;
                if (!next) return;
                row.parentNode.insertBefore(next, row);
                updatePositions();
                calculateTotals();
            });
        }

        // Drag & Drop
        const handle = row.querySelector('.drag-handle');
        if (handle) {
            handle.addEventListener('dragstart', (e) => {
                row.classList.add('dragging');
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', row.dataset.index || '');
            });
            handle.addEventListener('dragend', () => {
                row.classList.remove('dragging');
                updatePositions();
                calculateTotals();
            });
        }
    }
    
    // Positionen neu nummerieren (alle Zeilentypen 1…n wie im Auftragsformular – für Übernahme/Kopie)
    function updatePositions() {
        document.querySelectorAll('.item-row').forEach((row, index) => {
            const positionEl = row.querySelector('.item-position');
            if (positionEl) positionEl.value = index + 1;
        });
        recalcOutlineSums();
    }

    function setupDragContainer() {
        const container = document.getElementById('items-container');
        if (!container) return;
        container.addEventListener('dragover', (e) => {
            e.preventDefault();
            const dragging = container.querySelector('.item-row.dragging');
            if (!dragging) return;
            const after = getDragAfterElement(container, e.clientY);
            if (after == null) {
                container.appendChild(dragging);
            } else {
                container.insertBefore(dragging, after);
            }
        });
    }

    function getDragAfterElement(container, y) {
        const draggableElements = [...container.querySelectorAll('.item-row:not(.dragging)')];
        return draggableElements.reduce((closest, child) => {
            const box = child.getBoundingClientRect();
            const offset = y - box.top - box.height / 2;
            if (offset < 0 && offset > closest.offset) {
                return { offset: offset, element: child };
            } else {
                return closest;
            }
        }, { offset: Number.NEGATIVE_INFINITY, element: null }).element;
    }
    
    // Initialisierung
    document.addEventListener('DOMContentLoaded', function() {
        const customerSelect = document.getElementById('customer_id');
        if (customerSelect) {
            customerSelect.addEventListener('change', function() {
                articleSearchCache.clear();
            });
        }
        const rawDescription = document.getElementById('description');
        const descriptionEditor = document.getElementById('description_editor');
        if (descriptionEditor && rawDescription) {
            descriptionEditor.innerHTML = rawDescription.value || '';
        }

        // Vorhandene Zeilen einrichten
        setupItemsContainerDelegation();
        document.querySelectorAll('.item-row').forEach(row => setupRow(row));
        setupDragContainer();
        
        // Neuer Artikel Button
        const addBtn = document.getElementById('add-item-row');
        if (addBtn && addBtn.dataset.bound !== '1') {
            addBtn.dataset.bound = '1';
            addBtn.onclick = function (ev) {
                if (ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                }
                addItemRow();
            };
        }

        const addGroupBtn = document.getElementById('add-group-item-row');
        if (addGroupBtn && addGroupBtn.dataset.bound !== '1') {
            addGroupBtn.dataset.bound = '1';
            addGroupBtn.onclick = function (ev) {
                if (ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                }
                addGroupItemRow();
            };
        }
        
        // Globale Felder
        const discountPercentEl = document.getElementById('discount_percent');
        if (discountPercentEl) {
            discountPercentEl.addEventListener('input', calculateTotals);
            discountPercentEl.addEventListener('change', calculateTotals);
        }
        const taxRateEl = document.getElementById('tax_rate');
        if (taxRateEl) {
            taxRateEl.addEventListener('input', calculateTotals);
            taxRateEl.addEventListener('change', calculateTotals);
        }

        document.addEventListener('blur', function (e) {
            const el = e.target;
            if (!el || !el.classList || !el.classList.contains('item-decimal-input') || el.readOnly) {
                return;
            }
            const row = el.closest('.item-row');
            if (el.classList.contains('item-quantity')) {
                const typeSelect = row?.querySelector('.item-type-select')?.value || 'normal';
                const nonPriced = (typeSelect === 'info' || typeSelect === 'title' || typeSelect === 'subtitle' || typeSelect === 'group' || typeSelect === 'subtotal');
                if (quantityNeedsDefault(el)) {
                    el.value = defaultQuantityDisplay(nonPriced);
                } else {
                    el.value = formatNumber(parseDecimal(el.value));
                }
            } else {
                el.value = formatNumber(parseDecimal(el.value));
            }
            if (row) {
                calculateRow(row);
            }
        }, true);
        
        // Initiale Berechnung
        updatePositions();
        calculateTotals();

        const form = document.getElementById('offer-form')
            || document.getElementById('order-form')
            || document.getElementById('invoice-form');
        if (form) {
            form.addEventListener('submit', function () {
                document.querySelectorAll('.item-row .article-search').forEach((ta) => {
                    const marker = ta.dataset.fkMarker;
                    if (!marker) {
                        return;
                    }
                    if (!/\{\{FK:/.test(ta.value)) {
                        ta.value = ta.value.trim() + '\n{{FK:' + marker + '}}';
                    }
                });
            });
        }
        if (form && descriptionEditor && rawDescription) {
            form.addEventListener('submit', function () {
                rawDescription.value = descriptionEditor.innerHTML;
            });
        }
        const articleSearchInput = document.getElementById('article-list-search');
        if (articleSearchInput) {
            articleSearchInput.addEventListener('keydown', function(ev) {
                if (ev.key === 'Enter') {
                    ev.preventDefault();
                    loadArticleList();
                }
            });
        }
        const articleCategorySelect = document.getElementById('article-list-category');
        if (articleCategorySelect) {
            articleCategorySelect.addEventListener('change', function() {
                loadArticleList();
            });
        }
    });
    function calcFmtEUR(v) {
        return Number(v || 0).toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
    }
    function calcFmtPct(v) {
        return Number(v || 0).toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' %';
    }
    let calcModalDragReady = false;
    async function hydratePurchasePricesForCalc() {
        const rows = Array.from(document.querySelectorAll('.item-row'));
        const needIds = [];
        const needNames = [];
        rows.forEach((row) => {
            const aid = parseInt(row.querySelector('.item-article-id')?.value || '0', 10);
            const ek = parseFloat(row.querySelector('.item-purchase-price')?.value) || 0;
            const desc = (row.querySelector('.article-search')?.value || '').trim();
            if (ek > 0) return;
            if (aid > 0) needIds.push(aid);
            else if (desc) needNames.push(desc);
        });
        const uniqueIds = [...new Set(needIds)];
        const uniqueNames = [...new Set(needNames)];
        if ((!uniqueIds.length && !uniqueNames.length) || !articlePurchasePricesEndpoint) return;
        try {
            const res = await fetch(articlePurchasePricesEndpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json; charset=UTF-8' },
                body: JSON.stringify({ ids: uniqueIds, names: uniqueNames }),
            });
            const data = await res.json();
            if (!res.ok || !data.success) return;
            const prices = data.prices || {};
            const byName = data.by_name || {};
            rows.forEach((row) => {
                const current = parseFloat(row.querySelector('.item-purchase-price')?.value) || 0;
                if (current > 0) return;
                const aid = parseInt(row.querySelector('.item-article-id')?.value || '0', 10);
                const desc = (row.querySelector('.article-search')?.value || '').trim();
                let unitEk = 0;
                if (aid > 0 && prices[aid] != null) unitEk = parseFloat(prices[aid]) || 0;
                else if (desc && byName[desc] != null) unitEk = parseFloat(byName[desc]) || 0;
                if (unitEk > 0) setRowPurchasePrice(row, unitEk);
            });
        } catch (e) { /* ignore */ }
    }
    function makeCalcModalInteractive() {
        if (calcModalDragReady) return;
        const panel = document.getElementById('calc-modal-panel');
        const handle = document.getElementById('calc-modal-handle');
        if (!panel || !handle) return;
        let startX = 0; let startY = 0; let startLeft = 0; let startTop = 0; let dragging = false;
        handle.addEventListener('mousedown', (e) => {
            dragging = true;
            startX = e.clientX;
            startY = e.clientY;
            startLeft = panel.offsetLeft;
            startTop = panel.offsetTop;
            document.body.style.userSelect = 'none';
        });
        document.addEventListener('mousemove', (e) => {
            if (!dragging) return;
            panel.style.left = `${Math.max(24, startLeft + (e.clientX - startX))}px`;
            panel.style.top = `${Math.max(24, startTop + (e.clientY - startY))}px`;
        });
        document.addEventListener('mouseup', () => {
            dragging = false;
            document.body.style.userSelect = '';
        });
        calcModalDragReady = true;
    }
    function renderCalcRows() {
        const tb = document.querySelector('#calc-table tbody');
        if (!tb) return;
        tb.innerHTML = '';
        const rows = Array.from(document.querySelectorAll('.item-row'));
        let rowIndex = 0;
        rows.forEach((row) => {
            const structType = row.querySelector('.item-type-select')?.value || 'normal';
            if (!isOfferPricedRowType(structType)) return;
            const pos = row.querySelector('.item-position')?.value || (rowIndex + 1);
            const desc = row.querySelector('textarea[name*="[description]"]')?.value || '';
            const sales = parseDecimal(row.querySelector('.item-total')?.value);
            const costTotal = getRowPurchaseCostTotal(row);
            const tr = document.createElement('tr');
            tr.style.background = rowIndex % 2 ? '#fafafa' : '#ffffff';
            tr.innerHTML = `<td style="padding:8px;">${pos}</td><td style="padding:8px;">${desc.replace(/</g, '&lt;')}</td><td style="padding:8px;">${calcFmtEUR(sales)}</td>
                <td style="padding:8px;"><input type="text" inputmode="decimal" autocomplete="off" value="${formatNumber(costTotal)}" data-sales="${sales}" class="calc-cost-input item-decimal-input" style="width:120px;padding:6px 8px;border:1px solid #d1d5db;border-radius:8px;"></td>
                <td class="calc-row-margin">${calcFmtEUR(sales - costTotal)}</td><td class="calc-row-pct">${calcFmtPct(sales > 0 ? ((sales - costTotal) / sales) * 100 : 0)}</td>`;
            tb.appendChild(tr);
            rowIndex += 1;
        });
        tb.querySelectorAll('.calc-cost-input').forEach((inp) => inp.addEventListener('input', recalcCalcTotals));
    }
    function recalcCalcTotals() {
        let salesTotal = 0;
        let costTotal = 0;
        document.querySelectorAll('#calc-table tbody tr').forEach((tr) => {
            const inp = tr.querySelector('.calc-cost-input');
            const sales = parseDecimal(inp?.dataset.sales || 0);
            const cost = parseDecimal(inp?.value || 0);
            const margin = sales - cost;
            const pct = sales > 0 ? (margin / sales) * 100 : 0;
            const marginEl = tr.querySelector('.calc-row-margin');
            const pctEl = tr.querySelector('.calc-row-pct');
            if (marginEl) marginEl.textContent = calcFmtEUR(margin);
            if (pctEl) pctEl.textContent = calcFmtPct(pct);
            salesTotal += sales;
            costTotal += cost;
        });
        const marginTotal = salesTotal - costTotal;
        const pctTotal = salesTotal > 0 ? (marginTotal / salesTotal) * 100 : 0;
        const salesEl = document.getElementById('calc-sales');
        const costEl = document.getElementById('calc-cost');
        const marginEl = document.getElementById('calc-margin');
        const pctEl = document.getElementById('calc-margin-pct');
        if (salesEl) salesEl.textContent = calcFmtEUR(salesTotal);
        if (costEl) costEl.textContent = calcFmtEUR(costTotal);
        if (marginEl) marginEl.textContent = calcFmtEUR(marginTotal);
        if (pctEl) pctEl.textContent = calcFmtPct(pctTotal);

        const cfg = window.CalcModalConfig || {};
        const offerSubtotal = parseDecimal(document.getElementById('subtotal')?.value)
            || parseDecimal(cfg.offerSubtotal)
            || 0;
        const hint = document.getElementById('calc-offer-subtotal-hint');
        if (hint) {
            if (offerSubtotal > 0) {
                const diff = Math.abs(salesTotal - offerSubtotal);
                if (diff <= 0.02) {
                    hint.textContent = 'Entspricht Nettosumme (Normalpositionen): ' + calcFmtEUR(offerSubtotal);
                    hint.className = 'hint calc-hint ok';
                } else {
                    hint.textContent = 'Nettosumme (Normalpositionen): ' + calcFmtEUR(offerSubtotal)
                        + ' – Kalkulation weicht ab (nur Normalpositionen gezählt)';
                    hint.className = 'hint calc-hint warn';
                }
            } else {
                hint.textContent = 'Nur Normalpositionen in der Summe (Alternativ/Optional ausgeschlossen).';
                hint.className = 'hint calc-hint';
            }
        }
    }
    async function openCalcModal() {
        const modal = document.getElementById('calc-modal');
        if (!modal) return;
        modal.style.display = 'flex';
        makeCalcModalInteractive();
        await hydratePurchasePricesForCalc();
        renderCalcRows();
        recalcCalcTotals();
        if (window.bindCalcLoadButton) window.bindCalcLoadButton();
    }
    function closeCalcModal() {
        const modal = document.getElementById('calc-modal');
        if (modal) modal.style.display = 'none';
    }

    window.formatNumber = formatNumber;
    window.calculateRow = calculateRow;
    window.calculateTotals = calculateTotals;
    window.recalcOutlineSums = recalcOutlineSums;
    window.addItemRow = addItemRow;
    window.addGroupItemRow = addGroupItemRow;
    window.setupRow = setupRow;
    window.updatePositions = updatePositions;
    window.openNewArticleModal = openNewArticleModal;
    window.closeModal = closeModal;
    window.createNewArticle = createNewArticle;
    window.openArticleListModal = openArticleListModal;
    window.closeArticleListModal = closeArticleListModal;
    window.loadArticleList = loadArticleList;
    window.loadMoreArticleList = loadMoreArticleList;
    window.applyDocumentLineFromFenster = applyDocumentLineFromFenster;
    window.openUnitModal = openUnitModal;
    window.closeUnitModal = closeUnitModal;
    window.createNewUnit = createNewUnit;
    window.openCalcModal = openCalcModal;
    window.closeCalcModal = closeCalcModal;
    window.renderCalcRows = renderCalcRows;
    window.recalcCalcTotals = recalcCalcTotals;
    window.checkZeroTaxNotice = function () {
        const taxRate = parseFloat(document.getElementById('tax_rate')?.value) || 0;
        const notice = document.getElementById('zero-tax-notice');
        if (notice) notice.style.display = taxRate === 0 ? 'block' : 'none';
    };
})();
