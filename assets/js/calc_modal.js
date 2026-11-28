(function () {
    'use strict';

    function getEndpoint() {
        const cfg = window.DocumentItemsConfig || window.CalcModalConfig || {};
        return cfg.articlePurchasePricesEndpoint || '../offers/article_purchase_prices.php';
    }

    function calcFmtEUR(v) {
        return Number(v || 0).toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
    }

    function calcFmtPct(v) {
        return Number(v || 0).toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' %';
    }

    function isCalcCostEmpty(value) {
        const n = parseFloat(value);
        return !value || isNaN(n) || n <= 0;
    }

    async function fetchArticlePurchasePrices(ids, names) {
        const endpoint = getEndpoint();
        if (!endpoint) return { prices: {}, by_name: {} };
        const uniqueIds = [...new Set((ids || []).map((id) => parseInt(id, 10)).filter((id) => id > 0))];
        const uniqueNames = [...new Set((names || []).map((n) => String(n).trim()).filter(Boolean))];
        if (!uniqueIds.length && !uniqueNames.length) {
            return { prices: {}, by_name: {} };
        }
        const res = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json; charset=UTF-8' },
            body: JSON.stringify({ ids: uniqueIds, names: uniqueNames }),
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'EK-Preise konnten nicht geladen werden.');
        }
        return {
            prices: data.prices || {},
            by_name: data.by_name || {},
        };
    }

    function recalcFromCalcTable() {
        if (typeof window.recalcCalcTotals === 'function') {
            window.recalcCalcTotals();
            return;
        }
        if (typeof window.recalcTotals === 'function') {
            window.recalcTotals();
        }
    }

    async function loadFormCalcCostsFromStock() {
        const rows = Array.from(document.querySelectorAll('.item-row')).filter((row) => {
            const type = row.querySelector('.item-type-select')?.value || 'normal';
            return type === 'normal';
        });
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

        const data = await fetchArticlePurchasePrices(needIds, needNames);
        let updated = 0;
        rows.forEach((row) => {
            const current = parseFloat(row.querySelector('.item-purchase-price')?.value) || 0;
            if (current > 0) return;
            const aid = parseInt(row.querySelector('.item-article-id')?.value || '0', 10);
            const desc = (row.querySelector('.article-search')?.value || '').trim();
            let unitEk = 0;
            if (aid > 0 && data.prices[aid] != null) unitEk = parseFloat(data.prices[aid]) || 0;
            else if (desc && data.by_name[desc] != null) unitEk = parseFloat(data.by_name[desc]) || 0;
            if (unitEk <= 0) return;
            const el = row.querySelector('.item-purchase-price');
            if (el) el.value = String(unitEk);
            updated += 1;
        });

        if (typeof window.renderCalcRows === 'function') {
            window.renderCalcRows();
        }
        recalcFromCalcTable();
        return updated;
    }

    async function loadViewCalcCostsFromStock() {
        const items = window.calcItems || [];
        const needIds = [];
        const needNames = [];
        items.forEach((it, idx) => {
            const inp = document.querySelector(`#calc-table .calc-cost-input[data-idx="${idx}"]`);
            if (!inp || !isCalcCostEmpty(inp.value)) return;
            if (it.article_id) needIds.push(it.article_id);
            else if (it.description) needNames.push(it.description);
        });

        const data = await fetchArticlePurchasePrices(needIds, needNames);
        let updated = 0;
        items.forEach((it, idx) => {
            const inp = document.querySelector(`#calc-table .calc-cost-input[data-idx="${idx}"]`);
            if (!inp || !isCalcCostEmpty(inp.value)) return;
            let unitEk = 0;
            if (it.article_id && data.prices[it.article_id] != null) {
                unitEk = parseFloat(data.prices[it.article_id]) || 0;
            } else if (it.description && data.by_name[it.description] != null) {
                unitEk = parseFloat(data.by_name[it.description]) || 0;
            }
            if (unitEk <= 0) return;
            const qty = parseFloat(it.quantity) || 1;
            inp.value = Math.round(unitEk * qty * 100) / 100;
            it.cost = parseFloat(inp.value);
            updated += 1;
        });
        recalcFromCalcTable();
        return updated;
    }

    async function loadCalcCostsFromStock() {
        const btn = document.getElementById('btn-calc-load-ek');
        const oldText = btn ? btn.textContent : '';
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Lade EK…';
        }
        try {
            const isForm = document.querySelector('.item-row') != null;
            const updated = isForm
                ? await loadFormCalcCostsFromStock()
                : await loadViewCalcCostsFromStock();
            if (updated === 0) {
                alert('Keine leeren EK-Preise gefunden oder kein passender Artikel im Stamm.');
            }
        } catch (e) {
            alert(e.message || 'EK-Preise konnten nicht geladen werden.');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.textContent = oldText || 'EK aus Artikelstamm laden';
            }
        }
    }

    function bindCalcLoadButton() {
        const btn = document.getElementById('btn-calc-load-ek');
        if (!btn || btn.dataset.bound === '1') return;
        btn.dataset.bound = '1';
        btn.addEventListener('click', loadCalcCostsFromStock);
    }

    document.addEventListener('DOMContentLoaded', bindCalcLoadButton);
    window.loadCalcCostsFromStock = loadCalcCostsFromStock;
    window.bindCalcLoadButton = bindCalcLoadButton;
})();
