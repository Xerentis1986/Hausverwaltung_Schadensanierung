/**
 * Montageauftrag-Tab in der Einsatzplanung
 */
(function (global) {
    'use strict';

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/"/g, '&quot;');
    }

    function initMontageOrderTab(config) {
        const locked = document.getElementById('montage-locked');
        const panel = document.getElementById('montage-panel');
        const tbody = document.getElementById('montage-items-body');
        const importPanel = document.getElementById('montage-import-panel');
        const importOrderSelect = document.getElementById('montage-import-order');
        const importList = document.getElementById('montage-import-list');
        const titleInput = document.getElementById('montage-title');
        const notesInput = document.getElementById('montage-notes');
        const statusSelect = document.getElementById('montage-status');
        const sourceOrderInput = document.getElementById('montage-source-order-id');
        const pdfLink = document.getElementById('montage-pdf-link');
        const saveBtn = document.getElementById('btn-save-montage');
        const addBtn = document.getElementById('btn-montage-add-row');
        const importToggleBtn = document.getElementById('btn-montage-import-toggle');
        const importApplyBtn = document.getElementById('btn-montage-import-apply');
        const montageFilesInput = document.getElementById('montage-files');
        const montageUploadBtn = document.getElementById('btn-montage-upload');
        const montageFilesList = document.getElementById('montage-files-list');

        if (!panel || !tbody) {
            return;
        }

        let montageItems = [];
        let projectOrders = [];
        let searchTimers = {};

        function getDeploymentId() {
            const el = document.getElementById('deployment-id');
            return el && el.value ? parseInt(el.value, 10) : 0;
        }

        function updateVisibility() {
            const id = getDeploymentId();
            const show = id > 0 && config.enabled;
            if (locked) locked.style.display = show ? 'none' : 'block';
            if (panel) panel.style.display = show ? 'block' : 'none';
            if (show) {
                loadMontage(id);
            }
        }

        function loadMontage(deploymentId) {
            fetch('calendar.php?api=montage_get&deployment_id=' + encodeURIComponent(deploymentId), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success) throw new Error(data.message || 'Laden fehlgeschlagen');
                    const m = data.montage || {};
                    montageItems = Array.isArray(data.items) ? data.items.map(normalizeItem) : [];
                    projectOrders = Array.isArray(data.project_orders) ? data.project_orders : [];
                    if (titleInput) titleInput.value = m.title || '';
                    if (notesInput) notesInput.value = m.monteur_notes || '';
                    if (statusSelect) statusSelect.value = m.status || 'draft';
                    if (sourceOrderInput) sourceOrderInput.value = m.source_order_id || '';
                    if (pdfLink) {
                        if (data.pdf_url) {
                            pdfLink.href = data.pdf_url;
                            pdfLink.style.display = '';
                        } else {
                            pdfLink.style.display = 'none';
                        }
                    }
                    renderItems();
                    renderImportOrders();
                    loadMontageFiles(deploymentId);
                })
                .catch(function (err) {
                    console.error(err);
                });
        }

        function normalizeItem(item) {
            return {
                source_order_item_id: item.source_order_item_id || '',
                article_id: item.article_id || '',
                description: item.description || '',
                quantity: item.quantity != null ? item.quantity : 1,
                unit: item.unit || 'Stk',
                notes: item.notes || '',
            };
        }

        function renderItems() {
            tbody.innerHTML = '';
            if (!montageItems.length) {
                tbody.innerHTML = '<tr><td colspan="6" class="hint">Noch keine Positionen. Aus Auftrag laden oder manuell erfassen.</td></tr>';
                return;
            }
            montageItems.forEach(function (item, idx) {
                const tr = document.createElement('tr');
                tr.innerHTML =
                    '<td><input type="number" min="1" class="mo-pos" value="' + (idx + 1) + '" style="width:48px;"></td>' +
                    '<td><div class="article-search-container"><textarea class="article-search mo-desc" rows="2" required>' + escapeHtml(item.description) + '</textarea><div class="article-suggestions"></div></div>' +
                    '<input type="hidden" class="mo-article-id" value="' + escapeHtml(item.article_id) + '">' +
                    '<input type="hidden" class="mo-source-item" value="' + escapeHtml(item.source_order_item_id) + '"></td>' +
                    '<td><input type="number" step="0.001" min="0" class="mo-qty" value="' + escapeHtml(item.quantity) + '" style="width:80px;"></td>' +
                    '<td><input type="text" class="mo-unit" value="' + escapeHtml(item.unit) + '" style="width:70px;"></td>' +
                    '<td><input type="text" class="mo-notes" value="' + escapeHtml(item.notes) + '" placeholder="Anmerkung"></td>' +
                    '<td><button type="button" class="btn btn-sm btn-danger mo-remove">×</button></td>';
                tbody.appendChild(tr);
                setupArticleSearch(tr);
                tr.querySelector('.mo-remove').addEventListener('click', function () {
                    montageItems.splice(idx, 1);
                    collectItemsFromDom();
                    renderItems();
                });
            });
        }

        function collectItemsFromDom() {
            const rows = tbody.querySelectorAll('tr');
            montageItems = [];
            rows.forEach(function (tr, idx) {
                const desc = tr.querySelector('.mo-desc');
                if (!desc) return;
                const text = (desc.value || '').trim();
                if (!text) return;
                montageItems.push({
                    source_order_item_id: (tr.querySelector('.mo-source-item') || {}).value || '',
                    article_id: (tr.querySelector('.mo-article-id') || {}).value || '',
                    description: text,
                    quantity: parseFloat((tr.querySelector('.mo-qty') || {}).value || '1') || 0,
                    unit: (tr.querySelector('.mo-unit') || {}).value || 'Stk',
                    notes: (tr.querySelector('.mo-notes') || {}).value || '',
                    position: idx + 1,
                });
            });
        }

        function setupArticleSearch(row) {
            const input = row.querySelector('.article-search');
            const suggestions = row.querySelector('.article-suggestions');
            const articleIdInput = row.querySelector('.mo-article-id');
            if (!input || !suggestions) return;

            input.addEventListener('input', function () {
                const q = (input.value || '').trim();
                if (articleIdInput && q !== input.dataset.selectedLabel) {
                    articleIdInput.value = '';
                }
                if (q.length < 2) {
                    suggestions.style.display = 'none';
                    return;
                }
                clearTimeout(searchTimers[input]);
                searchTimers[input] = setTimeout(function () {
                    fetch(config.articleSearchEndpoint + '?q=' + encodeURIComponent(q) + '&limit=12', { credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            const rows = data.articles || data.items || [];
                            if (!rows.length) {
                                suggestions.innerHTML = '<div class="no-results">Kein Artikel</div>';
                            } else {
                                suggestions.innerHTML = rows.map(function (a) {
                                    const label = (a.article_number ? a.article_number + ' – ' : '') + (a.name || '');
                                    return '<div class="customer-suggestion article-suggestion" data-id="' + a.id + '" data-label="' + escapeHtml(label) + '" data-unit="' + escapeHtml(a.unit || 'Stk') + '">' + escapeHtml(label) + '</div>';
                                }).join('');
                            }
                            suggestions.style.display = 'block';
                        })
                        .catch(function () {
                            suggestions.style.display = 'none';
                        });
                }, 220);
            });

            suggestions.addEventListener('click', function (e) {
                const rowEl = e.target.closest('.article-suggestion');
                if (!rowEl) return;
                input.value = rowEl.dataset.label || '';
                input.dataset.selectedLabel = rowEl.dataset.label || '';
                if (articleIdInput) articleIdInput.value = rowEl.dataset.id || '';
                const unitEl = row.querySelector('.mo-unit');
                if (unitEl && rowEl.dataset.unit) unitEl.value = rowEl.dataset.unit;
                suggestions.style.display = 'none';
            });
        }

        function renderImportOrders() {
            if (!importOrderSelect) return;
            importOrderSelect.innerHTML = '<option value="">— Auftrag wählen —</option>';
            projectOrders.forEach(function (o) {
                const opt = document.createElement('option');
                opt.value = o.id;
                opt.textContent = (o.order_number || '') + (o.title ? ' – ' + o.title : '');
                importOrderSelect.appendChild(opt);
            });
        }

        function renderImportItems() {
            if (!importList || !importOrderSelect) return;
            const orderId = parseInt(importOrderSelect.value, 10) || 0;
            const order = projectOrders.find(function (o) { return parseInt(o.id, 10) === orderId; });
            if (!order || !order.items || !order.items.length) {
                importList.innerHTML = '<p class="hint">Keine Positionen in diesem Auftrag.</p>';
                return;
            }
            importList.innerHTML = order.items.map(function (it) {
                const label = escapeHtml(it.description || '');
                return '<label style="display:block;margin:.35rem 0;"><input type="checkbox" class="mo-import-cb" value="' + it.id + '" checked> ' +
                    (it.position ? it.position + '. ' : '') + label + ' (' + it.quantity + ' ' + escapeHtml(it.unit || 'Stk') + ')</label>';
            }).join('');
        }

        function loadMontageFiles(deploymentId) {
            if (!montageFilesList || !config.mediaEnabled) {
                return;
            }
            fetch('calendar.php?api=media_list&deployment_id=' + deploymentId, { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success || !data.media) return;
                    const files = data.media.files || [];
                    if (!files.length) {
                        montageFilesList.innerHTML = '<p class="hint">Noch keine Anhänge. Fotos und Montageanleitungen können hier oder im Tab „Medien“ hochgeladen werden.</p>';
                        return;
                    }
                    montageFilesList.innerHTML = '<ul style="margin:0;padding-left:1.2rem;">' + files.map(function (f) {
                        return '<li><a href="deployment_document_download.php?id=' + f.id + '" target="_blank" rel="noopener">' + escapeHtml(f.original_filename || 'Datei') + '</a></li>';
                    }).join('') + '</ul>';
                })
                .catch(function () {});
        }

        if (importOrderSelect) {
            importOrderSelect.addEventListener('change', renderImportItems);
        }
        if (importToggleBtn && importPanel) {
            importToggleBtn.addEventListener('click', function () {
                importPanel.style.display = importPanel.style.display === 'none' ? 'block' : 'none';
                renderImportItems();
            });
        }
        if (importApplyBtn) {
            importApplyBtn.addEventListener('click', function () {
                collectItemsFromDom();
                const orderId = parseInt((importOrderSelect || {}).value, 10) || 0;
                const order = projectOrders.find(function (o) { return parseInt(o.id, 10) === orderId; });
                if (!order) {
                    alert('Bitte Auftrag wählen.');
                    return;
                }
                const checked = Array.from(importList.querySelectorAll('.mo-import-cb:checked')).map(function (cb) {
                    return parseInt(cb.value, 10);
                });
                order.items.forEach(function (it) {
                    if (checked.indexOf(parseInt(it.id, 10)) === -1) return;
                    montageItems.push({
                        source_order_item_id: it.id,
                        article_id: it.article_id || '',
                        description: it.description || '',
                        quantity: it.quantity || 1,
                        unit: it.unit || 'Stk',
                        notes: '',
                    });
                });
                if (sourceOrderInput) sourceOrderInput.value = orderId;
                renderItems();
                if (importPanel) importPanel.style.display = 'none';
            });
        }
        if (addBtn) {
            addBtn.addEventListener('click', function () {
                collectItemsFromDom();
                montageItems.push({ description: '', quantity: 1, unit: 'Stk', notes: '', article_id: '', source_order_item_id: '' });
                renderItems();
            });
        }
        if (saveBtn) {
            saveBtn.addEventListener('click', function () {
                const deploymentId = getDeploymentId();
                if (!deploymentId) {
                    alert('Bitte Einsatz zuerst speichern.');
                    return;
                }
                collectItemsFromDom();
                const fd = new FormData();
                fd.append('deployment_id', deploymentId);
                fd.append('title', titleInput ? titleInput.value : '');
                fd.append('monteur_notes', notesInput ? notesInput.value : '');
                fd.append('status', statusSelect ? statusSelect.value : 'draft');
                fd.append('source_order_id', sourceOrderInput ? sourceOrderInput.value : '');
                fd.append('items_json', JSON.stringify(montageItems));
                fetch('calendar.php?api=montage_save', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data.success) throw new Error(data.message || 'Speichern fehlgeschlagen');
                        if (pdfLink && data.pdf_url) {
                            pdfLink.href = data.pdf_url;
                            pdfLink.style.display = '';
                        }
                        loadMontage(deploymentId);
                        let msg = 'Montageauftrag gespeichert.';
                        if (data.project_doc && data.project_doc.success) {
                            msg += '\n\nPDF wurde in den Projektdokumenten abgelegt';
                            if (data.project_doc.filename) {
                                msg += ' (' + data.project_doc.filename + ')';
                            }
                            msg += '.';
                        } else if (data.project_doc && data.project_doc.message) {
                            msg += '\n\nHinweis Projektdokument: ' + data.project_doc.message;
                        }
                        alert(msg);
                    })
                    .catch(function (err) { alert(err.message); });
            });
        }
        if (montageUploadBtn && config.mediaEnabled) {
            montageUploadBtn.addEventListener('click', function () {
                const deploymentId = getDeploymentId();
                if (!deploymentId) {
                    alert('Bitte Einsatz zuerst speichern.');
                    return;
                }
                if (!montageFilesInput.files || !montageFilesInput.files.length) {
                    alert('Bitte Dateien auswählen.');
                    return;
                }
                const fd = new FormData();
                fd.append('deployment_id', deploymentId);
                fd.append('description', 'Montageauftrag');
                Array.from(montageFilesInput.files).forEach(function (file) {
                    fd.append('files[]', file);
                });
                fetch('calendar.php?api=media_upload', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data.success) throw new Error(data.message || 'Upload fehlgeschlagen');
                        montageFilesInput.value = '';
                        loadMontageFiles(deploymentId);
                        alert('Dateien hochgeladen.');
                    })
                    .catch(function (err) { alert(err.message); });
            });
        }

        global.MontageOrderTab = {
            updateVisibility: updateVisibility,
            loadMontage: loadMontage,
        };
    }

    global.initMontageOrderTab = initMontageOrderTab;
})(window);
