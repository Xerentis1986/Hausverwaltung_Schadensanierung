/**
 * Artikel aus dem Artikelstamm wählen (Suche + Modal-Liste)
 */
window.ArticlePicker = (function () {
    'use strict';

    const cache = new Map();
    let debounceTimer = null;
    let abortController = null;
    let activeOnSelect = null;

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, function (m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]);
        });
    }

    function formatPrice(value) {
        return Number(value || 0).toLocaleString('de-AT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function ensureModal() {
        let overlay = document.getElementById('article-picker-modal');
        if (overlay) {
            return overlay;
        }

        overlay = document.createElement('div');
        overlay.id = 'article-picker-modal';
        overlay.className = 'modal-overlay';
        overlay.style.display = 'none';
        overlay.innerHTML =
            '<div class="modal" style="max-width:920px;">' +
            '<h3>Artikel aus Artikelstamm wählen</h3>' +
            '<div class="form-row" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">' +
            '<div class="form-group" style="flex:1;min-width:220px;">' +
            '<label for="article-picker-search">Suche</label>' +
            '<input type="text" id="article-picker-search" class="form-control" placeholder="Artikelnummer oder Name…" autocomplete="off">' +
            '</div>' +
            '<div class="form-group" style="flex:0 0 240px;">' +
            '<label for="article-picker-category">Kategorie</label>' +
            '<select id="article-picker-category" class="form-control"><option value="0">Alle Kategorien</option></select>' +
            '</div>' +
            '<button type="button" class="btn btn-secondary" id="article-picker-search-btn">Suchen</button>' +
            '</div>' +
            '<div style="max-height:55vh;overflow:auto;margin-top:12px;">' +
            '<table class="data-table" style="margin:0;">' +
            '<thead><tr><th>Nr.</th><th>Bezeichnung</th><th>Einheit</th><th>VK</th><th></th></tr></thead>' +
            '<tbody id="article-picker-results">' +
            '<tr><td colspan="5" class="hint">Suchbegriff eingeben oder Suchen klicken.</td></tr>' +
            '</tbody></table></div>' +
            '<div class="modal-actions" style="margin-top:14px;">' +
            '<button type="button" class="btn btn-secondary" id="article-picker-close">Schließen</button>' +
            '</div></div>';

        document.body.appendChild(overlay);

        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) {
                closeModal();
            }
        });
        document.getElementById('article-picker-close').addEventListener('click', closeModal);
        document.getElementById('article-picker-search-btn').addEventListener('click', function () {
            loadResults(overlay.dataset.endpoint || '../offers/article_search.php', 0);
        });
        document.getElementById('article-picker-search').addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                loadResults(overlay.dataset.endpoint || '../offers/article_search.php', 0);
            }
        });
        document.getElementById('article-picker-search').addEventListener('input', function () {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(function () {
                loadResults(overlay.dataset.endpoint || '../offers/article_search.php', 0);
            }, 280);
        });

        return overlay;
    }

    async function fetchArticles(endpoint, query, categoryId, offset) {
        const key = query + '|' + categoryId + '|' + offset;
        if (cache.has(key)) {
            return cache.get(key);
        }
        if (abortController) {
            abortController.abort();
        }
        abortController = new AbortController();

        const url = endpoint +
            '?q=' + encodeURIComponent(query) +
            '&category_id=' + encodeURIComponent(categoryId || 0) +
            '&limit=80&offset=' + encodeURIComponent(offset || 0) +
            '&include_categories=1';

        const res = await fetch(url, { signal: abortController.signal, credentials: 'same-origin' });
        const data = await res.json();
        if (!data.success) {
            throw new Error(data.message || 'Suche fehlgeschlagen');
        }
        cache.set(key, data);
        return data;
    }

    async function loadResults(endpoint, offset) {
        const overlay = ensureModal();
        const tbody = document.getElementById('article-picker-results');
        const query = (document.getElementById('article-picker-search').value || '').trim();
        const categoryId = parseInt(document.getElementById('article-picker-category').value || '0', 10) || 0;

        tbody.innerHTML = '<tr><td colspan="5" class="hint">Lade…</td></tr>';

        try {
            const data = await fetchArticles(endpoint, query, categoryId, offset);
            fillCategories(data.categories || []);

            if (!Array.isArray(data.articles) || data.articles.length === 0) {
                tbody.innerHTML = '<tr><td colspan="5" class="hint">Keine Artikel gefunden.</td></tr>';
                return;
            }

            tbody.innerHTML = data.articles.map(function (a) {
                return '<tr>' +
                    '<td><strong>' + escapeHtml(a.article_number) + '</strong></td>' +
                    '<td>' + escapeHtml(a.name) + '</td>' +
                    '<td>' + escapeHtml(a.unit || 'Stk') + '</td>' +
                    '<td>' + formatPrice(a.effective_price || a.selling_price) + ' €</td>' +
                    '<td><button type="button" class="btn btn-sm btn-primary article-picker-choose" data-id="' + a.id + '">Wählen</button></td>' +
                    '</tr>';
            }).join('');

            tbody.querySelectorAll('.article-picker-choose').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const id = parseInt(btn.dataset.id, 10);
                    const article = data.articles.find(function (row) { return parseInt(row.id, 10) === id; });
                    if (article && typeof activeOnSelect === 'function') {
                        activeOnSelect(article);
                    }
                    closeModal();
                });
            });
        } catch (e) {
            if (e.name === 'AbortError') {
                return;
            }
            const msg = e && e.message ? String(e.message) : 'Suche fehlgeschlagen';
            tbody.innerHTML = '<tr><td colspan="5" class="alert alert-error">' + escapeHtml(msg) + '</td></tr>';
        }
    }

    function fillCategories(categories) {
        const select = document.getElementById('article-picker-category');
        if (!select || select.dataset.filled === '1') {
            return;
        }
        categories.forEach(function (cat) {
            const opt = document.createElement('option');
            opt.value = cat.id;
            opt.textContent = cat.name;
            select.appendChild(opt);
        });
        select.dataset.filled = '1';
        select.addEventListener('change', function () {
            loadResults(document.getElementById('article-picker-modal').dataset.endpoint || '../offers/article_search.php', 0);
        });
    }

    function closeModal() {
        const overlay = document.getElementById('article-picker-modal');
        if (overlay) {
            overlay.classList.remove('active');
            overlay.style.display = 'none';
        }
        activeOnSelect = null;
    }

    function openModal(options) {
        const overlay = ensureModal();
        overlay.dataset.endpoint = options.searchEndpoint || '../offers/article_search.php';
        activeOnSelect = options.onSelect || null;
        document.getElementById('article-picker-search').value = options.initialQuery || '';
        overlay.style.display = 'flex';
        overlay.classList.add('active');
        loadResults(overlay.dataset.endpoint, 0);
        setTimeout(function () {
            document.getElementById('article-picker-search').focus();
        }, 50);
    }

    function bindInlineSearch(options) {
        const searchInput = document.getElementById(options.searchInputId);
        const hiddenInput = document.getElementById(options.hiddenInputId);
        const suggestions = document.getElementById(options.suggestionsId);
        const info = document.getElementById(options.infoId);
        const endpoint = options.searchEndpoint || '../offers/article_search.php';

        if (!searchInput || !hiddenInput || !suggestions) {
            return;
        }

        function hideSuggestions() {
            suggestions.innerHTML = '';
            suggestions.style.display = 'none';
        }

        function applyArticle(article) {
            hiddenInput.value = article.id;
            searchInput.value = article.article_number + ' — ' + article.name;
            if (info) {
                info.style.display = 'block';
                info.innerHTML = 'Verknüpft: <a href="../articles/view.php?id=' + article.id + '" target="_blank">' +
                    escapeHtml(article.article_number) + '</a> · VK ' + formatPrice(article.effective_price || article.selling_price) + ' €';
            }
            if (typeof options.onSelect === 'function') {
                options.onSelect(article);
            }
            hideSuggestions();
        }

        searchInput.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            const q = searchInput.value.trim();
            if (q.length < 1) {
                hideSuggestions();
                return;
            }
            debounceTimer = setTimeout(async function () {
                try {
                    const data = await fetchArticles(endpoint, q, 0, 0);
                    if (!data.articles || !data.articles.length) {
                        hideSuggestions();
                        return;
                    }
                    suggestions.innerHTML = data.articles.map(function (a) {
                        return '<div class="article-suggestion" data-id="' + a.id + '">' +
                            '<strong>' + escapeHtml(a.article_number) + '</strong> ' + escapeHtml(a.name) +
                            ' <span style="color:#666;">' + formatPrice(a.effective_price || a.selling_price) + ' €</span></div>';
                    }).join('');
                    suggestions.style.display = 'block';
                    suggestions.querySelectorAll('.article-suggestion').forEach(function (el) {
                        el.addEventListener('click', function () {
                            const id = parseInt(el.dataset.id, 10);
                            const article = data.articles.find(function (row) { return parseInt(row.id, 10) === id; });
                            if (article) {
                                applyArticle(article);
                            }
                        });
                    });
                } catch (e) {
                    hideSuggestions();
                }
            }, 250);
        });

        document.addEventListener('click', function (e) {
            if (!suggestions.contains(e.target) && e.target !== searchInput) {
                hideSuggestions();
            }
        });

        return { applyArticle, clear: function () {
            hiddenInput.value = '';
            searchInput.value = '';
            if (info) {
                info.style.display = 'none';
                info.innerHTML = '';
            }
            hideSuggestions();
        }};
    }

    return {
        open: openModal,
        close: closeModal,
        bindInlineSearch: bindInlineSearch,
    };
})();
