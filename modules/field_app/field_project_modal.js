/**
 * Projekt-Modal für Field App (Einsätze, Projektliste – ohne CRM-Weiterleitung)
 */
(function (global) {
    'use strict';

    const docSectionLabels = {
        offers: 'Angebote',
        orders: 'Aufträge',
        invoices: 'Rechnungen',
        credit_notes: 'Gutschriften',
        purchase_orders: 'Bestellungen',
        expenses: 'Ausgaben',
        time_tracking: 'Zeiterfassung'
    };

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/"/g, '&quot;');
    }

    function prefixDocUrl(base, url) {
        if (!url || /^https?:\/\//i.test(url) || url.indexOf('../') === 0) {
            return url;
        }
        return base + url.replace(/^\//, '');
    }

    function normalizeFileItem(item, docBase) {
        if (!item) return item;
        const copy = Object.assign({}, item);
        if (copy.preview_url) copy.preview_url = prefixDocUrl(docBase, copy.preview_url);
        if (copy.download_url) copy.download_url = prefixDocUrl(docBase, copy.download_url);
        return copy;
    }

    function initFieldProjectModal(config) {
        const apiBase = config.apiBase || 'field_api.php';
        const docBase = config.docBase || '../projects/';
        const standalone = config.standalone !== false;

        const projectModal = document.getElementById('field-project-modal');
        const projectModalTitle = document.getElementById('field-project-modal-title');
        const projectModalSubtitle = document.getElementById('field-project-modal-subtitle');
        const projectModalDeployment = document.getElementById('field-project-modal-deployment');
        const projectModalContext = document.getElementById('field-project-modal-context');
        const projectModalMontage = document.getElementById('field-project-modal-montage');
        const projectModalTime = document.getElementById('field-project-modal-time');
        const btnCloseProjectModal = document.getElementById('btn-close-field-project-modal');

        const projectDocsModal = document.getElementById('field-project-docs-modal');
        const projectDocsList = document.getElementById('field-project-docs-list');
        const projectDocsBreadcrumb = document.getElementById('field-project-docs-breadcrumb');
        const projectDocsPreview = document.getElementById('field-project-docs-preview');
        const projectDocsModalLayout = document.getElementById('field-project-docs-modal-layout');
        const btnCloseProjectDocs = document.getElementById('btn-close-field-project-docs');

        const previewModal = document.getElementById('field-file-preview-modal');
        const previewBody = document.getElementById('field-file-preview-body');
        const previewTitle = document.getElementById('field-file-preview-title');
        const btnClosePreview = document.getElementById('btn-close-field-preview');

        let currentProjectId = null;
        let currentMontageOrderId = null;
        let currentDeploymentId = null;
        let currentDeploymentDescription = '';

        function showFilePreview(item) {
            if (!item || !item.preview_url || !previewModal || !previewBody) return;
            previewTitle.textContent = item.name || 'Vorschau';
            previewBody.innerHTML = '';
            const mime = (item.mime_type || '').toLowerCase();
            if (mime.indexOf('image/') === 0) {
                const img = document.createElement('img');
                img.src = item.preview_url;
                img.alt = item.name || 'Vorschau';
                previewBody.appendChild(img);
            } else if (mime === 'application/pdf') {
                const iframe = document.createElement('iframe');
                iframe.src = item.preview_url;
                iframe.title = item.name || 'Vorschau';
                previewBody.appendChild(iframe);
            }
            previewModal.classList.add('is-open');
            previewModal.setAttribute('aria-hidden', 'false');
        }

        function closeFilePreview() {
            if (!previewModal) return;
            previewModal.classList.remove('is-open');
            previewModal.setAttribute('aria-hidden', 'true');
            if (previewBody) previewBody.innerHTML = '';
        }

        function showProjectDocPreview(item) {
            if (!item || !item.preview_url || !projectDocsPreview) return;
            projectDocsPreview.style.display = '';
            if (projectDocsModalLayout) projectDocsModalLayout.classList.add('has-preview');
            projectDocsPreview.innerHTML = '<div style="margin-bottom:6px;font-weight:600;">' + escapeHtml(item.name || 'Vorschau') + '</div>';
            const mime = (item.mime_type || '').toLowerCase();
            if (mime.indexOf('image/') === 0) {
                const img = document.createElement('img');
                img.src = item.preview_url;
                img.alt = item.name || 'Vorschau';
                projectDocsPreview.appendChild(img);
            } else if (mime === 'application/pdf') {
                const iframe = document.createElement('iframe');
                iframe.src = item.preview_url;
                iframe.title = item.name || 'Vorschau';
                projectDocsPreview.appendChild(iframe);
            }
        }

        function appendFileActions(actions, item) {
            if (item.previewable) {
                const viewBtn = document.createElement('button');
                viewBtn.type = 'button';
                viewBtn.className = 'btn btn-sm btn-secondary';
                viewBtn.textContent = 'Ansehen';
                viewBtn.addEventListener('click', function () {
                    if (projectDocsModal && projectDocsModal.classList.contains('is-open')) {
                        showProjectDocPreview(item);
                    } else {
                        showFilePreview(item);
                    }
                });
                actions.appendChild(viewBtn);
            }
            const dl = document.createElement('a');
            dl.className = 'btn btn-sm btn-info';
            dl.textContent = 'Download';
            dl.href = item.download_url || (item.preview_url ? item.preview_url.replace('&inline=1', '') : '#');
            dl.target = '_blank';
            dl.rel = 'noopener';
            actions.appendChild(dl);
        }

        function renderDeploymentSection(deployment) {
            if (!projectModalDeployment) return;
            if (!deployment || (!deployment.general_notes && !deployment.tool_notes && !deployment.material_notes)) {
                projectModalDeployment.innerHTML = '';
                projectModalDeployment.style.display = 'none';
                return;
            }
            projectModalDeployment.style.display = '';
            const parts = [];
            if (deployment.general_notes) parts.push('<p><strong>Allgemein:</strong> ' + escapeHtml(deployment.general_notes) + '</p>');
            if (deployment.tool_notes) parts.push('<p><strong>Werkzeug:</strong> ' + escapeHtml(deployment.tool_notes) + '</p>');
            if (deployment.material_notes) parts.push('<p><strong>Material:</strong> ' + escapeHtml(deployment.material_notes) + '</p>');
            projectModalDeployment.innerHTML = '<div class="field-project-card"><h5>Einsatz-Informationen</h5>' + parts.join('') + '</div>';
        }

        function renderProjectContext(data) {
            if (!projectModalContext) return;
            projectModalContext.innerHTML = '';
            if (data.overview) {
                const ov = data.overview;
                let html = '<div class="field-project-card"><h5>' + escapeHtml((ov.project_number || '') + ' – ' + (ov.name || '')) + '</h5>';
                html += '<table class="field-project-table">';
                html += '<tr><th>Kunde</th><td>' + escapeHtml(ov.customer || '—') + '</td></tr>';
                html += '<tr><th>Status</th><td>' + escapeHtml(ov.status || '—') + '</td></tr>';
                html += '<tr><th>Zeitraum</th><td>' + escapeHtml((ov.start_date || '—') + ' – ' + (ov.end_date || '—')) + '</td></tr>';
                if (ov.manager) html += '<tr><th>Projektleiter</th><td>' + escapeHtml(ov.manager) + '</td></tr>';
                if (ov.project_address) html += '<tr><th>Adresse</th><td>' + escapeHtml(ov.project_address) + '</td></tr>';
                if (ov.description) html += '<tr><th>Beschreibung</th><td>' + escapeHtml(ov.description) + '</td></tr>';
                if (ov.budget) html += '<tr><th>Budget</th><td>' + escapeHtml(ov.budget) + '</td></tr>';
                if (ov.actual_cost) html += '<tr><th>Ist-Kosten</th><td>' + escapeHtml(ov.actual_cost) + '</td></tr>';
                html += '</table></div>';
                projectModalContext.insertAdjacentHTML('beforeend', html);
            }
            const docs = data.documents || {};
            Object.keys(docSectionLabels).forEach(function (key) {
                const rows = docs[key];
                if (!rows || !rows.length) return;
                let html = '<div class="field-project-card"><h5>' + docSectionLabels[key] + '</h5>';
                html += '<table class="field-project-table"><thead><tr><th>Nr./Info</th><th>Datum</th><th>Details</th></tr></thead><tbody>';
                rows.forEach(function (row) {
                    html += '<tr><td>' + escapeHtml(row.number || row.user || '—') + '</td>';
                    html += '<td>' + escapeHtml(row.date || '—') + '</td>';
                    html += '<td>' + escapeHtml(row.amount || row.status || (row.duration_minutes ? row.duration_minutes + ' min' : '—')) + '</td></tr>';
                });
                html += '</tbody></table></div>';
                projectModalContext.insertAdjacentHTML('beforeend', html);
            });
            if (data.costing) {
                let html = '<div class="field-project-card"><h5>Nachkalkulation</h5><table class="field-project-table">';
                Object.keys(data.costing).forEach(function (k) {
                    html += '<tr><th>' + escapeHtml(k) + '</th><td>' + escapeHtml(data.costing[k]) + '</td></tr>';
                });
                html += '</table></div>';
                projectModalContext.insertAdjacentHTML('beforeend', html);
            }
            if (data.project_documents && data.project_documents.enabled) {
                const pd = data.project_documents;
                const files = (pd.top_files || []).map(function (f) { return normalizeFileItem(f, docBase); });
                let html = '<div class="field-project-card"><h5>Projektdokumente</h5>';
                if (!files.length) {
                    html += '<p class="hint">Noch keine Dateien vorhanden.</p>';
                } else {
                    html += '<div class="field-docs-quick-list">';
                    files.forEach(function (item, idx) {
                        html += '<div class="field-docs-quick-item"><span class="field-docs-quick-name">📄 ' + escapeHtml(item.name || 'Datei') + '</span>';
                        html += '<span class="field-docs-quick-actions" data-file-idx="' + idx + '"></span></div>';
                    });
                    html += '</div>';
                }
                html += '<button type="button" class="btn btn-secondary btn-sm" id="field-btn-all-project-docs">Alle Projektdokumente (' + (pd.total_files || 0) + ')</button></div>';
                projectModalContext.insertAdjacentHTML('beforeend', html);
                files.forEach(function (item, idx) {
                    const host = projectModalContext.querySelector('.field-docs-quick-actions[data-file-idx="' + idx + '"]');
                    if (host) appendFileActions(host, item);
                });
                const allBtn = document.getElementById('field-btn-all-project-docs');
                if (allBtn) allBtn.addEventListener('click', function () { openProjectDocsModal(data.project_id); });
            }
        }

        function renderProjectDocs(docs) {
            if (!projectDocsList) return;
            if (projectDocsBreadcrumb) {
                projectDocsBreadcrumb.innerHTML = '';
                (docs.breadcrumb || []).forEach(function (crumb, idx) {
                    if (idx > 0) {
                        const sep = document.createElement('span');
                        sep.textContent = ' / ';
                        projectDocsBreadcrumb.appendChild(sep);
                    }
                    if (idx < (docs.breadcrumb.length - 1)) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.textContent = crumb.name;
                        btn.dataset.folderId = crumb.id === null || crumb.id === undefined ? '' : String(crumb.id);
                        btn.addEventListener('click', function () {
                            loadProjectDocs(currentProjectId, btn.dataset.folderId || null);
                        });
                        projectDocsBreadcrumb.appendChild(btn);
                    } else {
                        const strong = document.createElement('strong');
                        strong.textContent = crumb.name;
                        projectDocsBreadcrumb.appendChild(strong);
                    }
                });
            }
            projectDocsList.innerHTML = '';
            const items = (docs.items || []).map(function (item) {
                return item.kind === 'file' ? normalizeFileItem(item, docBase) : item;
            });
            if (!items.length) {
                projectDocsList.innerHTML = '<div class="media-empty">Noch keine Ordner oder Dateien.</div>';
                if (projectDocsPreview) { projectDocsPreview.style.display = 'none'; projectDocsPreview.innerHTML = ''; }
                if (projectDocsModalLayout) projectDocsModalLayout.classList.remove('has-preview');
                return;
            }
            items.forEach(function (item) {
                const row = document.createElement('div');
                row.className = 'media-item';
                const main = document.createElement('div');
                main.className = 'media-item-main';
                const name = document.createElement('div');
                name.className = 'media-item-name';
                name.textContent = (item.kind === 'folder' ? '📂 ' : '📄 ') + item.name;
                if (item.kind === 'file' && item.previewable) {
                    name.style.cursor = 'pointer';
                    name.addEventListener('click', function () { showProjectDocPreview(item); });
                }
                main.appendChild(name);
                const meta = document.createElement('div');
                meta.className = 'media-item-meta';
                meta.textContent = item.kind === 'folder' ? 'Ordner' : ((item.mime_type || '—') + ' · ' + (item.file_size_label || ''));
                main.appendChild(meta);
                row.appendChild(main);
                const actions = document.createElement('div');
                actions.className = 'media-item-actions';
                if (item.kind === 'folder') {
                    const openBtn = document.createElement('button');
                    openBtn.type = 'button';
                    openBtn.className = 'btn btn-sm btn-secondary';
                    openBtn.textContent = 'Öffnen';
                    openBtn.addEventListener('click', function () { loadProjectDocs(currentProjectId, item.id); });
                    actions.appendChild(openBtn);
                } else {
                    appendFileActions(actions, item);
                }
                row.appendChild(actions);
                projectDocsList.appendChild(row);
            });
            const firstPreviewable = items.find(function (item) { return item.kind === 'file' && item.previewable; });
            if (firstPreviewable) showProjectDocPreview(firstPreviewable);
        }

        function loadProjectDocs(projectId, folderId) {
            if (!projectId) return;
            currentProjectId = parseInt(projectId, 10);
            let url = apiBase + '?api=project_docs_list&project_id=' + encodeURIComponent(projectId);
            if (folderId !== null && folderId !== undefined && folderId !== '') {
                url += '&folder=' + encodeURIComponent(folderId);
            }
            fetch(url, { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success) throw new Error(data.message || 'Laden fehlgeschlagen');
                    renderProjectDocs(data.docs || {});
                })
                .catch(function (err) {
                    if (projectDocsList) projectDocsList.innerHTML = '<div class="media-empty">' + escapeHtml(err.message) + '</div>';
                });
        }

        function openProjectDocsModal(projectId) {
            if (!projectDocsModal || !projectId) return;
            if (projectDocsPreview) { projectDocsPreview.style.display = 'none'; projectDocsPreview.innerHTML = ''; }
            if (projectDocsModalLayout) projectDocsModalLayout.classList.remove('has-preview');
            projectDocsModal.classList.add('is-open');
            projectDocsModal.setAttribute('aria-hidden', 'false');
            loadProjectDocs(projectId, null);
        }

        function closeProjectDocsModal() {
            if (!projectDocsModal) return;
            projectDocsModal.classList.remove('is-open');
            projectDocsModal.setAttribute('aria-hidden', 'true');
        }

        function openProjectModal(options) {
            if (!projectModal || !options || !options.project_id) return;
            const projectId = parseInt(options.project_id, 10);
            currentProjectId = projectId;
            currentDeploymentId = options.deployment_id ? parseInt(options.deployment_id, 10) : null;
            if (projectModalTitle) projectModalTitle.textContent = options.label || 'Projekt';
            if (projectModalSubtitle) {
                projectModalSubtitle.textContent = options.deployment_date
                    ? 'Einsatz am ' + options.deployment_date
                    : (options.subtitle || '');
            }
            renderDeploymentSection(options);
            currentMontageOrderId = options.montage_order_id ? parseInt(options.montage_order_id, 10) : null;
            currentDeploymentDescription = options.label || '';
            if (projectModalMontage) {
                const montageVisible = currentMontageOrderId > 0
                    && ['released', 'completed'].indexOf(options.montage_status || '') !== -1;
                projectModalMontage.style.display = montageVisible ? '' : 'none';
            }
            if (projectModalTime) {
                projectModalTime.style.display = projectId > 0 ? '' : 'none';
            }
            if (projectModalContext) {
                projectModalContext.innerHTML = '<div class="media-locked">Projektdaten werden geladen …</div>';
            }
            projectModal.classList.add('is-open');
            projectModal.setAttribute('aria-hidden', 'false');
            fetch(apiBase + '?api=project_context&project_id=' + encodeURIComponent(projectId), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success) throw new Error(data.message || 'Projektdaten nicht verfügbar');
                    renderProjectContext(data);
                })
                .catch(function (err) {
                    if (projectModalContext) {
                        projectModalContext.innerHTML = '<div class="media-locked">' + escapeHtml(err.message) + '</div>';
                    }
                });
        }

        function closeProjectModal() {
            if (!projectModal) return;
            projectModal.classList.remove('is-open');
            projectModal.setAttribute('aria-hidden', 'true');
        }

        document.querySelectorAll('.js-field-open-project').forEach(function (btn) {
            btn.addEventListener('click', function () {
                try {
                    const payload = JSON.parse(btn.getAttribute('data-deployment') || '{}');
                    if (payload.project_id) openProjectModal(payload);
                } catch (e) { /* ignore */ }
            });
        });

        document.querySelectorAll('.js-field-open-project-id').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const projectId = parseInt(btn.getAttribute('data-project-id') || '0', 10);
                if (!projectId) return;
                openProjectModal({
                    project_id: projectId,
                    label: btn.getAttribute('data-project-label') || 'Projekt',
                    subtitle: btn.getAttribute('data-project-subtitle') || ''
                });
            });
        });

        if (btnCloseProjectModal) btnCloseProjectModal.addEventListener('click', closeProjectModal);
        if (projectModal) {
            projectModal.addEventListener('click', function (e) {
                if (e.target === projectModal) closeProjectModal();
            });
        }
        if (btnCloseProjectDocs) btnCloseProjectDocs.addEventListener('click', closeProjectDocsModal);
        if (projectDocsModal) {
            projectDocsModal.addEventListener('click', function (e) {
                if (e.target === projectDocsModal) closeProjectDocsModal();
            });
        }
        if (btnClosePreview) btnClosePreview.addEventListener('click', closeFilePreview);
        if (previewModal) {
            previewModal.addEventListener('click', function (e) {
                if (e.target === previewModal) closeFilePreview();
            });
        }
        if (projectModalMontage) {
            projectModalMontage.addEventListener('click', function () {
                if (!currentMontageOrderId || !global.FieldMontageModal) return;
                global.FieldMontageModal.open({
                    deployment_id: currentDeploymentId || 0,
                    montage_order_id: currentMontageOrderId,
                    label: projectModalTitle ? projectModalTitle.textContent : '',
                    deployment_date: projectModalSubtitle ? projectModalSubtitle.textContent.replace(/^Einsatz am\s*/, '') : ''
                });
            });
        }
        if (projectModalTime) {
            projectModalTime.addEventListener('click', function () {
                if (!currentProjectId || !global.FieldTimeModal) return;
                global.FieldTimeModal.open({
                    project_id: currentProjectId,
                    description: currentDeploymentDescription,
                    subtitle: 'Projektbezogene Zeiterfassung'
                });
            });
        }

        global.FieldProjectModal = {
            open: openProjectModal,
            openDocs: openProjectDocsModal,
            close: closeProjectModal
        };
    }

    global.initFieldProjectModal = initFieldProjectModal;
    global.initDeploymentProjectModal = initFieldProjectModal;
})(window);
