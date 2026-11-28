(function () {
    'use strict';

    const modal = document.getElementById('label-print-modal');
    if (!modal) return;

    const apiUrl = window.LABEL_PRINT_API || '../labels/api.php';
    const form = document.getElementById('label-print-form');
    const idsWrap = document.getElementById('label-print-ids');
    const countEl = document.getElementById('label-print-count');
    const listEl = document.getElementById('label-print-articles');
    const searchEl = document.getElementById('label-print-search');
    const toolbarEl = modal.querySelector('.label-print-articles-toolbar');

    let articles = [];
    let selectedIds = new Set();
    /** @type {string[]|null} Wenn gesetzt, Liste auf diese Artikel beschränken */
    let filterIds = null;
    let searchTimer = null;

    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    function updateCount() {
        const n = selectedIds.size;
        if (countEl) {
            countEl.textContent = n + ' Artikel ausgewählt';
            countEl.className = n > 0 ? 'hint' : 'hint label-print-count-warn';
        }
    }

    function syncHiddenInputs() {
        if (!idsWrap) return;
        idsWrap.innerHTML = '';
        selectedIds.forEach(function (id) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'article_ids[]';
            input.value = id;
            idsWrap.appendChild(input);
        });
        updateCount();
    }

    function formatGrossPrice(article) {
        const net = Number(article.selling_price || 0);
        const tax = Number(article.tax_rate || 20);
        const gross = Math.round(net * (1 + tax / 100) * 100) / 100;
        return gross.toFixed(2).replace('.', ',') + ' €';
    }

    function updateFilterUi() {
        const locked = Array.isArray(filterIds) && filterIds.length > 0;
        if (toolbarEl) {
            toolbarEl.classList.toggle('is-filtered', locked);
        }
        if (searchEl) {
            searchEl.placeholder = locked
                ? (filterIds.length === 1
                    ? 'Nur dieser Artikel (aus Artikelstamm)'
                    : 'Nur ausgewählte Artikel (' + filterIds.length + ')')
                : 'Artikel suchen (Nr., Name, EAN)…';
            searchEl.disabled = locked && filterIds.length === 1;
        }
        const selectAll = document.getElementById('label-print-select-all');
        const selectNone = document.getElementById('label-print-select-none');
        if (selectAll) selectAll.hidden = locked && filterIds.length === 1;
        if (selectNone) selectNone.hidden = locked && filterIds.length === 1;
    }

    function renderArticleList() {
        if (!listEl) return;
        if (articles.length === 0) {
            listEl.innerHTML = '<p class="hint" style="padding:12px;">Keine Artikel gefunden.</p>';
            return;
        }
        listEl.innerHTML = '';
        articles.forEach(function (a) {
            const id = String(a.id);
            const row = document.createElement('label');
            row.className = 'label-print-article-row';
            row.innerHTML =
                '<input type="checkbox" class="label-print-article-check" value="' + escapeHtml(id) + '"' +
                (selectedIds.has(id) ? ' checked' : '') + '>' +
                '<div class="label-print-article-meta">' +
                '<strong>' + escapeHtml(a.name || '') + '</strong>' +
                '<span>' + escapeHtml(a.article_number || '') +
                (a.barcode ? ' · EAN ' + escapeHtml(a.barcode) : '') +
                ' · ' + escapeHtml(formatGrossPrice(a)) + '</span>' +
                '</div>';
            const cb = row.querySelector('input');
            cb.addEventListener('change', function () {
                if (cb.checked) selectedIds.add(id);
                else selectedIds.delete(id);
                syncHiddenInputs();
            });
            row.addEventListener('click', function (e) {
                if (e.target === cb) return;
                cb.checked = !cb.checked;
                cb.dispatchEvent(new Event('change'));
            });
            listEl.appendChild(row);
        });
    }

    async function loadArticles(q) {
        if (listEl) listEl.innerHTML = '<p class="hint" style="padding:12px;">Lade Artikel …</p>';
        try {
            let url = apiUrl + '?action=articles&q=' + encodeURIComponent(q || '');
            if (filterIds && filterIds.length) {
                url += '&ids=' + encodeURIComponent(filterIds.join(','));
            }
            const res = await fetch(url, { credentials: 'same-origin' });
            const data = await res.json();
            articles = data.articles || [];
            renderArticleList();
        } catch (e) {
            if (listEl) listEl.innerHTML = '<p class="hint" style="padding:12px;color:#b91c1c;">Artikel konnten nicht geladen werden.</p>';
        }
    }

    function openLabelPrint(preselectedIds) {
        const ids = (preselectedIds || []).map(String).filter(Boolean);
        selectedIds = new Set(ids);
        // Aus Artikelstamm / Auswahl: Liste auf genau diese Artikel beschränken
        filterIds = ids.length > 0 ? ids.slice() : null;
        syncHiddenInputs();
        updateFilterUi();
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        if (searchEl) searchEl.value = '';
        loadArticles('');
        setTimeout(function () {
            if (searchEl && !searchEl.disabled) searchEl.focus();
        }, 100);
    }

    function closeLabelPrint() {
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        filterIds = null;
        updateFilterUi();
    }

    modal.querySelectorAll('[data-label-print-close]').forEach(function (el) {
        el.addEventListener('click', closeLabelPrint);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) closeLabelPrint();
    });

    document.getElementById('label-print-select-all')?.addEventListener('click', function () {
        articles.forEach(function (a) { selectedIds.add(String(a.id)); });
        renderArticleList();
        syncHiddenInputs();
    });

    document.getElementById('label-print-select-none')?.addEventListener('click', function () {
        selectedIds.clear();
        renderArticleList();
        syncHiddenInputs();
    });

    searchEl?.addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
            loadArticles(searchEl.value.trim());
        }, 280);
    });

    form?.addEventListener('submit', function (e) {
        if (selectedIds.size === 0) {
            e.preventDefault();
            alert('Bitte mindestens einen Artikel im Dialog auswählen.');
        }
    });

    document.querySelectorAll('[data-label-print-open]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            let ids = [];
            const single = btn.getAttribute('data-article-id');
            if (single) {
                ids = [single];
            } else {
                const selector = btn.getAttribute('data-label-checkbox') || '.article-row-check, .webshop-row-check';
                ids = Array.from(document.querySelectorAll(selector + ':checked')).map(function (c) {
                    return c.value;
                });
            }
            openLabelPrint(ids);
        });
    });

    window.openLabelPrintDialog = openLabelPrint;
})();
