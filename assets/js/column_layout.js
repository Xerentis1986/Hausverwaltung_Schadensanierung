/**
 * Spalten in .data-table umbenennen, verschieben, ein- und ausblenden.
 * Ziehen am Griff verschiebt, Klick auf den Sortiertext sortiert.
 * Doppelklick oder Stift: Überschrift bearbeiten, Enter speichert, Escape bricht ab.
 * Menü „Spalten“: Sichtbarkeit, weitere Felder der Haupttabelle, Ansicht „Verkürzt“.
 */
(function () {
    'use strict';

    var cfg = window.CRM_COLUMN_LAYOUT;
    if (!cfg || !cfg.api || !cfg.listKey) return;

    var layouts = cfg.layouts && !Array.isArray(cfg.layouts) ? cfg.layouts : {};
    var catalog = Array.isArray(cfg.catalog) ? cfg.catalog : [];
    var meta = new WeakMap();
    var popovers = [];

    var SHORT_LABELS = {
        'kundennummer': 'Kd-Nr.',
        'kunden-nr.': 'Kd-Nr.',
        'kunden-nr': 'Kd-Nr.',
        'projektnummer': 'Prj-Nr.',
        'projekt-nr.': 'Prj-Nr.',
        'projekt-nr': 'Prj-Nr.',
        'angebotsnummer': 'Ang-Nr.',
        'angebots-nr.': 'Ang-Nr.',
        'angebots-nr': 'Ang-Nr.',
        'auftragsnummer': 'Auf-Nr.',
        'auftrags-nr.': 'Auf-Nr.',
        'auftrags-nr': 'Auf-Nr.',
        'rechnungsnummer': 'Re-Nr.',
        'rechnungs-nr.': 'Re-Nr.',
        'rechnungs-nr': 'Re-Nr.',
        'beschreibung': 'Beschr.',
        'kurzbeschreibung': 'Kurzbeschr.',
        'erstellt am': 'Erstellt',
        'geändert am': 'Geändert',
        'gültig bis': 'Gültig'
    };

    function cleanText(el) {
        return String(el && el.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function headerCells(table) {
        var row = table.tHead && table.tHead.rows[0];
        if (!row) return [];
        return Array.prototype.filter.call(row.cells, function (cell) {
            return cell.tagName === 'TH';
        });
    }

    function rowCells(row) {
        return Array.prototype.filter.call(row.children, function (el) {
            return el.tagName === 'TD' || el.tagName === 'TH';
        });
    }

    function isActionsHeader(th) {
        if (th.hasAttribute('data-column') && th.getAttribute('data-column') !== '') return false;
        return cleanText(th).toLowerCase() === 'aktionen';
    }

    function isSelectHeader(th) {
        return th.classList.contains('table-select-col') || !!th.querySelector('input.table-select-all');
    }

    function isFixed(th) {
        var flag = th.getAttribute('data-column-fixed');
        return flag === 'start' || flag === 'end';
    }

    function slug(text, index) {
        var map = { 'ä': 'ae', 'ö': 'oe', 'ü': 'ue', 'ß': 'ss' };
        var s = String(text || '').toLowerCase();
        s = s.replace(/[äöüß]/g, function (ch) { return map[ch] || ch; });
        s = s.replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
        if (!s) s = 'col_' + (index + 1);
        if (s.length > 48) s = s.slice(0, 48).replace(/_+$/g, '');
        if (!s) s = 'col_' + (index + 1);
        return s;
    }

    function gridOk(table, thCount) {
        var rows = table.querySelectorAll('tbody tr, tfoot tr');
        for (var i = 0; i < rows.length; i++) {
            var cells = rowCells(rows[i]);
            var spanned = false;
            for (var c = 0; c < cells.length; c++) {
                if (cells[c].colSpan > 1) spanned = true;
            }
            if (spanned) continue;
            if (cells.length !== thCount) return false;
        }
        return true;
    }

    function canEnhance(table) {
        if (table.getAttribute('data-column-layout') === 'off') return false;
        if (table.getAttribute('data-col-layout-ready') === '1') return false;
        if (!table.tHead || table.tHead.rows.length !== 1) return false;
        var ths = headerCells(table);
        if (!ths.length) return false;
        for (var i = 0; i < ths.length; i++) {
            if (ths[i].colSpan > 1 || ths[i].rowSpan > 1) return false;
            if (ths[i].querySelector('table')) return false;
        }
        if (!gridOk(table, ths.length)) return false;
        var movable = 0;
        for (var j = 0; j < ths.length; j++) {
            if (!isSelectHeader(ths[j]) && !isActionsHeader(ths[j])) movable++;
        }
        return movable > 0;
    }

    function labelNode(th) {
        return th.querySelector('a.sortable-th-link, .col-label');
    }

    function setLabel(th, label) {
        var node = labelNode(th);
        var text = String(label || th.getAttribute('data-default-label') || '').trim();
        if (!text) return;
        if (node) node.textContent = text;
        else th.setAttribute('data-pending-label', text);
    }

    function headerByKey(table, key) {
        var ths = headerCells(table);
        for (var i = 0; i < ths.length; i++) {
            if (ths[i].getAttribute('data-column') === key) return ths[i];
        }
        return null;
    }

    function abbreviate(label) {
        var full = String(label || '').replace(/\s+/g, ' ').trim();
        if (!full) return '';
        var mapped = SHORT_LABELS[full.toLowerCase()];
        if (mapped) return mapped;
        var chars = Array.from(full);
        if (chars.length <= 14) return full;
        var cut = chars.slice(0, 14).join('').replace(/[\s.,;:–\-]+$/u, '');
        if (!cut) cut = chars.slice(0, 14).join('');
        return cut + '…';
    }

    function readEntry(saved) {
        if (!saved) return { columns: [], compact: false };
        if (Array.isArray(saved)) return { columns: saved, compact: false };
        return {
            columns: Array.isArray(saved.columns) ? saved.columns : [],
            compact: !!saved.compact
        };
    }

    function isVisibleFlag(value) {
        return value !== false && value !== 0 && value !== '0' && value !== 'false';
    }

    function prepare(table) {
        var ths = headerCells(table);
        var used = {};
        ths.forEach(function (th) {
            var existing = th.getAttribute('data-column') || '';
            if (existing) used[existing] = true;
        });
        ths.forEach(function (th, index) {
            if (isSelectHeader(th)) {
                th.setAttribute('data-column-fixed', 'start');
                return;
            }
            if (isActionsHeader(th)) {
                th.setAttribute('data-column-fixed', 'end');
                return;
            }
            if (!th.getAttribute('data-default-label')) {
                th.setAttribute('data-default-label', cleanText(th));
            }
            if (!th.getAttribute('data-column')) {
                var base = slug(th.getAttribute('data-default-label'), index);
                var key = base;
                var n = 2;
                while (used[key]) {
                    key = base + '_' + n;
                    n++;
                }
                used[key] = true;
                th.setAttribute('data-column', key);
            }
        });
    }

    function snapshot(table) {
        return headerCells(table).filter(function (th) {
            return !isFixed(th);
        }).map(function (th) {
            return {
                key: th.getAttribute('data-column'),
                label: th.getAttribute('data-default-label') || cleanText(th),
                visible: true,
                extra: th.getAttribute('data-column-extra') === '1'
            };
        });
    }

    function buildModel(table, savedColumns) {
        var dom = snapshot(table);
        var domBy = {};
        dom.forEach(function (col) { domBy[col.key] = col; });
        if (!savedColumns || !savedColumns.length) return dom;
        var model = [];
        var seen = {};
        savedColumns.forEach(function (col) {
            if (!col || !col.key || seen[col.key]) return;
            seen[col.key] = true;
            var domCol = domBy[col.key];
            model.push({
                key: String(col.key),
                label: String(col.label || (domCol && domCol.label) || col.key),
                visible: isVisibleFlag(col.visible),
                extra: !!(col.extra || (domCol && domCol.extra))
            });
        });
        dom.forEach(function (col) {
            if (!seen[col.key]) model.push(col);
        });
        return model;
    }

    function findCol(state, key) {
        if (!state) return null;
        for (var i = 0; i < state.model.length; i++) {
            if (state.model[i].key === key) return state.model[i];
        }
        return null;
    }

    function fullLabelOf(th) {
        var table = th.closest('table');
        var state = table && meta.get(table);
        var col = findCol(state, th.getAttribute('data-column'));
        if (col && col.label) return col.label;
        return th.getAttribute('data-default-label') || cleanText(th);
    }

    function isDataRow(row, thCount) {
        var cells = rowCells(row);
        if (!cells.length) return false;
        for (var i = 0; i < cells.length; i++) {
            if (cells[i].colSpan > 1) return false;
        }
        return cells.length === thCount;
    }

    function detachKey(table, key) {
        var state = meta.get(table);
        var th = headerByKey(table, key);
        if (!state || !th || state.pool[key]) return;
        var ths = headerCells(table);
        var index = ths.indexOf(th);
        if (index < 0) return;
        var pairs = [];
        var rows = table.querySelectorAll('tbody tr, tfoot tr');
        Array.prototype.forEach.call(rows, function (row) {
            if (!isDataRow(row, ths.length)) return;
            var cells = rowCells(row);
            if (cells[index]) pairs.push({ row: row, td: cells[index] });
        });
        pairs.forEach(function (pair) { pair.td.remove(); });
        th.remove();
        state.pool[key] = { th: th, pairs: pairs };
    }

    function attachKey(table, key) {
        var state = meta.get(table);
        var item = state && state.pool[key];
        if (!item) return;
        var headRow = table.tHead && table.tHead.rows[0];
        if (!headRow) return;
        var endTh = null;
        headerCells(table).forEach(function (th) {
            if (!endTh && th.getAttribute('data-column-fixed') === 'end') endTh = th;
        });
        if (endTh) headRow.insertBefore(item.th, endTh);
        else headRow.appendChild(item.th);
        var index = headerCells(table).indexOf(item.th);
        item.pairs.forEach(function (pair) {
            if (!pair.row || !pair.td || !pair.row.isConnected) return;
            var cells = rowCells(pair.row);
            var ref = cells[index] || null;
            if (ref) pair.row.insertBefore(pair.td, ref);
            else pair.row.appendChild(pair.td);
        });
        delete state.pool[key];
    }

    function reorderTo(table, orderedThs) {
        var oldThs = headerCells(table);
        if (!oldThs.length || orderedThs.length !== oldThs.length) return;
        var oldIndex = new Map();
        oldThs.forEach(function (th, i) { oldIndex.set(th, i); });
        var headRow = oldThs[0].parentNode;
        orderedThs.forEach(function (th) { headRow.appendChild(th); });

        var rows = table.querySelectorAll('tbody tr, tfoot tr');
        Array.prototype.forEach.call(rows, function (row) {
            var cells = rowCells(row);
            if (cells.length !== oldThs.length) return;
            for (var c = 0; c < cells.length; c++) {
                if (cells[c].colSpan > 1) return;
            }
            var next = orderedThs.map(function (th) { return cells[oldIndex.get(th)]; });
            next.forEach(function (cell) {
                if (cell) row.appendChild(cell);
            });
        });
    }

    function fixColspan(table) {
        var width = headerCells(table).length;
        var rows = table.querySelectorAll('tbody tr, tfoot tr');
        Array.prototype.forEach.call(rows, function (row) {
            var cells = rowCells(row);
            var spanCell = null;
            var others = 0;
            for (var i = 0; i < cells.length; i++) {
                if (cells[i].colSpan > 1) spanCell = cells[i];
                else others += 1;
            }
            if (!spanCell) return;
            var next = width - others;
            if (next < 1) next = 1;
            spanCell.colSpan = next;
        });
    }

    function applyLabels(table) {
        var state = meta.get(table);
        if (!state) return;
        headerCells(table).forEach(function (th) {
            if (isFixed(th)) return;
            var col = findCol(state, th.getAttribute('data-column'));
            var full = (col && col.label) || th.getAttribute('data-default-label') || '';
            if (!full) return;
            th.setAttribute('data-full-label', full);
            setLabel(th, state.compact ? abbreviate(full) : full);
            var node = labelNode(th);
            var link = th.querySelector('a.sortable-th-link');
            if (state.compact) {
                th.title = full;
                if (node) node.title = full;
            } else if (link) {
                link.title = 'Sortieren';
                th.removeAttribute('title');
            } else if (th.classList.contains('sortable-th')) {
                th.title = 'Sortieren';
                if (node && node !== link) node.removeAttribute('title');
            } else {
                th.removeAttribute('title');
                if (node) node.removeAttribute('title');
            }
        });
    }

    function project(table) {
        var state = meta.get(table);
        if (!state) return;
        state.model.forEach(function (col) {
            if (!col.visible && headerByKey(table, col.key)) detachKey(table, col.key);
        });
        state.model.forEach(function (col) {
            if (col.visible && state.pool[col.key]) attachKey(table, col.key);
        });
        var start = [];
        var end = [];
        var movable = [];
        headerCells(table).forEach(function (th) {
            var flag = th.getAttribute('data-column-fixed');
            if (flag === 'start') start.push(th);
            else if (flag === 'end') end.push(th);
            else movable.push(th);
        });
        var byKey = {};
        movable.forEach(function (th) { byKey[th.getAttribute('data-column')] = th; });
        var ordered = [];
        var placed = {};
        state.model.forEach(function (col) {
            if (!col.visible) return;
            var th = byKey[col.key];
            if (!th || placed[col.key]) return;
            ordered.push(th);
            placed[col.key] = true;
        });
        movable.forEach(function (th) {
            var key = th.getAttribute('data-column');
            if (!placed[key]) ordered.push(th);
        });
        reorderTo(table, start.concat(ordered, end));
        applyLabels(table);
        fixColspan(table);
        fillMenu(table);
    }

    function needsServerColumn(table) {
        var state = meta.get(table);
        if (!state) return false;
        return state.model.some(function (col) {
            return col.visible && col.extra && !headerByKey(table, col.key) && !state.pool[col.key];
        });
    }

    function syncOrderFromDom(table) {
        var state = meta.get(table);
        if (!state) return;
        var visibleKeys = [];
        headerCells(table).forEach(function (th) {
            if (!isFixed(th)) visibleKeys.push(th.getAttribute('data-column'));
        });
        var byKey = {};
        state.model.forEach(function (col) { byKey[col.key] = col; });
        var queue = visibleKeys.filter(function (key) {
            return byKey[key] && byKey[key].visible;
        });
        var used = {};
        var next = [];
        state.model.forEach(function (col) {
            var inDom = col.visible && visibleKeys.indexOf(col.key) !== -1;
            if (!inDom) {
                next.push(col);
                return;
            }
            var key = queue.shift();
            if (key && byKey[key]) {
                used[key] = true;
                next.push(byKey[key]);
            } else {
                next.push(col);
            }
        });
        state.model = next;
    }

    function setStatus(table, text, isError) {
        var state = meta.get(table);
        if (!state || !state.status) return;
        state.status.textContent = text || '';
        state.status.classList.toggle('is-error', !!isError);
        if (state.statusTimer) clearTimeout(state.statusTimer);
        if (text && !isError) {
            state.statusTimer = setTimeout(function () {
                if (state.status.textContent === text) state.status.textContent = '';
            }, 1600);
        }
    }

    function enqueue(table, task) {
        var state = meta.get(table);
        if (!state) return Promise.resolve();
        var prev = state.chain || Promise.resolve();
        var run = prev.then(task, task);
        state.chain = run.then(function () { return null; }, function () { return null; });
        return run;
    }

    function payloadColumns(state) {
        return state.model.map(function (col) {
            var item = {
                key: col.key,
                label: col.label || col.key,
                visible: !!col.visible
            };
            if (col.extra) item.extra = true;
            return item;
        });
    }

    function send(table, reset) {
        var state = meta.get(table);
        var listKey = table.getAttribute('data-list-key');
        if (!state || !listKey) return Promise.resolve();
        var body = { csrf: cfg.csrf || '', list_key: listKey };
        if (reset) body.reset = true;
        else {
            body.columns = payloadColumns(state);
            body.compact = !!state.compact;
        }
        var reloadAfter = !reset && needsServerColumn(table);
        setStatus(table, '', false);
        return fetch(cfg.api, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CRM-CSRF': cfg.csrf || ''
            },
            body: JSON.stringify(body)
        }).then(function (res) {
            return res.json().then(function (data) {
                return { ok: res.ok && data && data.ok, status: res.status };
            }).catch(function () {
                return { ok: false, status: res.status };
            });
        }).then(function (result) {
            if (!result.ok) {
                var msg = result.status === 401 ? 'Bitte neu anmelden.' : 'Speichern fehlgeschlagen.';
                setStatus(table, msg, true);
                return;
            }
            if (reset || reloadAfter) {
                window.location.reload();
                return;
            }
            setStatus(table, 'Gespeichert', false);
        }).catch(function () {
            setStatus(table, 'Speichern fehlgeschlagen.', true);
        });
    }

    function scheduleSave(table) {
        var state = meta.get(table);
        if (!state) return;
        clearTimeout(state.timer);
        state.timer = setTimeout(function () {
            enqueue(table, function () { return send(table, false); });
        }, 220);
    }

    function closeMenus() {
        popovers.forEach(function (pop) {
            pop.hidden = true;
            if (pop._btn) pop._btn.setAttribute('aria-expanded', 'false');
        });
    }

    function placePopover(btn, pop) {
        pop.hidden = false;
        var rect = btn.getBoundingClientRect();
        var width = pop.offsetWidth || 280;
        var left = rect.right - width;
        if (left < 8) left = 8;
        if (left + width > window.innerWidth - 8) left = window.innerWidth - width - 8;
        var top = rect.bottom + 6;
        pop.style.left = left + 'px';
        pop.style.top = top + 'px';
        var height = pop.offsetHeight;
        if (top + height > window.innerHeight - 8) {
            var above = rect.top - height - 6;
            if (above > 8) pop.style.top = above + 'px';
        }
    }

    function menuItem(text, checked, onChange) {
        var label = document.createElement('label');
        label.className = 'col-layout-menu-item';
        var input = document.createElement('input');
        input.type = 'checkbox';
        input.checked = !!checked;
        input.addEventListener('change', function () { onChange(input.checked); });
        var span = document.createElement('span');
        span.textContent = text;
        label.appendChild(input);
        label.appendChild(span);
        return label;
    }

    function sectionTitle(text) {
        var el = document.createElement('div');
        el.className = 'col-layout-menu-section';
        el.textContent = text;
        return el;
    }

    function tableCatalog(table) {
        var entity = table.getAttribute('data-list-entity') || '';
        if (!entity || entity !== (cfg.entity || '')) return [];
        return catalog;
    }

    function takenFields(table) {
        var state = meta.get(table);
        var taken = {};
        function note(th) {
            if (!th) return;
            var db = th.getAttribute('data-db-field');
            if (db) taken[db] = true;
            var key = th.getAttribute('data-column');
            if (key) taken[key] = true;
        }
        headerCells(table).forEach(note);
        if (state) {
            state.model.forEach(function (col) { taken[col.key] = true; });
            Object.keys(state.pool).forEach(function (key) {
                note(state.pool[key] && state.pool[key].th);
            });
        }
        return taken;
    }

    function fillMenu(table) {
        var state = meta.get(table);
        if (!state || !state.menuList) return;
        var list = state.menuList;
        var scroll = list.scrollTop;
        list.textContent = '';
        state.model.forEach(function (col) {
            list.appendChild(menuItem(col.label, col.visible, function (checked) {
                col.visible = checked;
                project(table);
                scheduleSave(table);
            }));
        });
        var fields = tableCatalog(table);
        if (!fields.length) {
            list.scrollTop = scroll;
            return;
        }
        var taken = takenFields(table);
        var normal = [];
        var technical = [];
        fields.forEach(function (field) {
            if (!field || !field.key || taken[field.key]) return;
            if (field.technical) technical.push(field);
            else normal.push(field);
        });
        var byLabel = function (a, b) {
            return String(a.label || a.key).localeCompare(String(b.label || b.key), 'de');
        };
        normal.sort(byLabel);
        technical.sort(byLabel);
        function addField(field) {
            list.appendChild(menuItem(field.label || field.key, false, function (checked) {
                if (!checked) return;
                if (findCol(state, field.key)) return;
                state.model.push({
                    key: field.key,
                    label: field.label || field.key,
                    visible: true,
                    extra: true
                });
                project(table);
                scheduleSave(table);
            }));
        }
        if (normal.length) {
            list.appendChild(sectionTitle('Weitere Felder'));
            normal.forEach(addField);
        }
        if (technical.length) {
            list.appendChild(sectionTitle('Technische IDs'));
            technical.forEach(addField);
        }
        list.scrollTop = scroll;
    }

    function startRename(th) {
        if (isFixed(th) || th.querySelector('.col-rename-input')) return;
        var node = labelNode(th);
        if (!node) return;
        var input = document.createElement('input');
        input.type = 'text';
        input.className = 'col-rename-input';
        input.value = fullLabelOf(th);
        input.maxLength = 80;
        input.setAttribute('aria-label', 'Spaltenüberschrift');
        input.autocomplete = 'off';
        input.spellcheck = false;
        node.classList.add('is-hidden-label');
        node.insertAdjacentElement('afterend', input);
        input.focus();
        input.select();
        var closed = false;
        function close(commit) {
            if (closed) return;
            closed = true;
            if (commit) {
                var value = input.value.trim();
                if (!value) value = th.getAttribute('data-default-label') || '';
                var table = th.closest('table');
                var state = table && meta.get(table);
                var col = findCol(state, th.getAttribute('data-column'));
                if (col && value) col.label = value;
                if (table) {
                    applyLabels(table);
                    fillMenu(table);
                    scheduleSave(table);
                }
            }
            node.classList.remove('is-hidden-label');
            input.remove();
        }
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                e.stopPropagation();
                close(true);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                close(false);
            }
        });
        input.addEventListener('blur', function () { close(true); });
        input.addEventListener('click', function (e) { e.stopPropagation(); });
        input.addEventListener('pointerdown', function (e) { e.stopPropagation(); });
    }

    function bindSort(th) {
        var link = th.querySelector('a.sortable-th-link');
        var sortTimer = null;
        if (link) {
            link.setAttribute('draggable', 'false');
            link.addEventListener('click', function (e) {
                if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
                e.preventDefault();
                if (e.detail >= 2) {
                    clearTimeout(sortTimer);
                    startRename(th);
                    return;
                }
                clearTimeout(sortTimer);
                sortTimer = setTimeout(function () {
                    window.location.href = link.href;
                }, 280);
            });
        } else if (th.classList.contains('sortable-th')) {
            th.addEventListener('click', function (e) {
                if (e.target.closest('.col-rename-btn, .col-rename-input, .col-drag-handle, .col-layout-popover')) return;
                if (th._colAllowSort) {
                    th._colAllowSort = false;
                    return;
                }
                e.stopPropagation();
                e.preventDefault();
                if (e.detail >= 2) {
                    clearTimeout(sortTimer);
                    startRename(th);
                    return;
                }
                clearTimeout(sortTimer);
                sortTimer = setTimeout(function () {
                    th._colAllowSort = true;
                    th.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
                }, 280);
            }, true);
        }
        th.addEventListener('dblclick', function (e) {
            if (e.target.closest('.col-drag-handle, .col-rename-input')) return;
            clearTimeout(sortTimer);
            e.preventDefault();
            startRename(th);
        });
    }

    function clearDropMarks(table) {
        headerCells(table).forEach(function (th) {
            th.classList.remove('col-drop-before', 'col-drop-after');
        });
    }

    function moveRelative(table, srcTh, destTh, after) {
        var start = [];
        var end = [];
        var movable = [];
        headerCells(table).forEach(function (th) {
            var flag = th.getAttribute('data-column-fixed');
            if (flag === 'start') start.push(th);
            else if (flag === 'end') end.push(th);
            else movable.push(th);
        });
        var next = movable.filter(function (th) { return th !== srcTh; });
        var destIndex = next.indexOf(destTh);
        if (destIndex === -1) return;
        next.splice(destIndex + (after ? 1 : 0), 0, srcTh);
        reorderTo(table, start.concat(next, end));
        syncOrderFromDom(table);
        scheduleSave(table);
    }

    function bindDrag(table, th, handle) {
        handle.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
        });
        handle.draggable = true;
        handle.addEventListener('dragstart', function (e) {
            closeMenus();
            table._colDragTh = th;
            table._colNativeDrag = true;
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                try { e.dataTransfer.setData('text/plain', th.getAttribute('data-column') || 'col'); } catch (err) { /* IE */ }
            }
            th.classList.add('col-dragging');
        });
        handle.addEventListener('dragend', function () {
            th.classList.remove('col-dragging');
            th.style.pointerEvents = '';
            clearDropMarks(table);
            table._colDragTh = null;
        });
        if (!table._colDropBound) {
            table._colDropBound = true;
            table.addEventListener('dragover', function (e) {
                var src = table._colDragTh;
                var over = e.target.closest ? e.target.closest('th') : null;
                if (!src || !over || over === src || isFixed(over) || over.parentNode !== src.parentNode) return;
                e.preventDefault();
                clearDropMarks(table);
                var rect = over.getBoundingClientRect();
                over._colDropAfter = e.clientX > rect.left + rect.width / 2;
                over.classList.add(over._colDropAfter ? 'col-drop-after' : 'col-drop-before');
            });
            table.addEventListener('drop', function (e) {
                var src = table._colDragTh;
                var over = e.target.closest ? e.target.closest('th') : null;
                if (!src || !over || over === src || isFixed(over)) return;
                e.preventDefault();
                var after = !!over._colDropAfter;
                table._colDragTh = null;
                src.classList.remove('col-dragging');
                clearDropMarks(table);
                moveRelative(table, src, over, after);
            });
        }
        handle.addEventListener('pointerdown', function (e) {
            if (e.button !== 0) return;
            if (th.querySelector('.col-rename-input')) return;
            e.preventDefault();
            e.stopPropagation();
            var startX = e.clientX;
            var startY = e.clientY;
            var dragging = false;
            var dropTh = null;
            var after = false;
            try { handle.setPointerCapture(e.pointerId); } catch (err) { /* ältere Browser */ }

            function onMove(ev) {
                if (!dragging) {
                    if (Math.abs(ev.clientX - startX) < 5 && Math.abs(ev.clientY - startY) < 5) return;
                    dragging = true;
                    closeMenus();
                    th.classList.add('col-dragging');
                    th.style.pointerEvents = 'none';
                }
                clearDropMarks(table);
                dropTh = null;
                var el = document.elementFromPoint(ev.clientX, ev.clientY);
                var over = el && el.closest ? el.closest('th') : null;
                if (!over || over === th || isFixed(over) || over.parentNode !== th.parentNode) return;
                dropTh = over;
                var rect = over.getBoundingClientRect();
                after = ev.clientX > rect.left + rect.width / 2;
                over.classList.add(after ? 'col-drop-after' : 'col-drop-before');
            }

            function onUp() {
                handle.removeEventListener('pointermove', onMove);
                handle.removeEventListener('pointerup', onUp);
                handle.removeEventListener('pointercancel', onUp);
                th.classList.remove('col-dragging');
                th.style.pointerEvents = '';
                clearDropMarks(table);
                if (table._colNativeDrag) {
                    table._colNativeDrag = false;
                    return;
                }
                if (dragging && dropTh) {
                    moveRelative(table, th, dropTh, after);
                }
            }

            handle.addEventListener('pointermove', onMove);
            handle.addEventListener('pointerup', onUp);
            handle.addEventListener('pointercancel', onUp);
        });
    }

    function ensureChrome(table, th) {
        if (isFixed(th) || th.querySelector('.col-drag-handle')) return;
        th.classList.add('col-layout-th');
        var handle = document.createElement('span');
        handle.className = 'col-drag-handle';
        handle.title = 'Spalte verschieben';
        handle.setAttribute('role', 'button');
        handle.setAttribute('aria-label', 'Spalte verschieben');
        handle.tabIndex = 0;
        handle.textContent = '⠿';
        th.insertBefore(handle, th.firstChild);

        if (!th.querySelector('a.sortable-th-link, .col-label')) {
            var span = document.createElement('span');
            span.className = 'col-label';
            var pending = th.getAttribute('data-pending-label');
            if (pending) {
                span.textContent = pending;
                th.removeAttribute('data-pending-label');
                Array.prototype.slice.call(th.childNodes).forEach(function (node) {
                    if (node.nodeType === 3) node.textContent = '';
                });
            } else {
                Array.prototype.slice.call(th.childNodes).forEach(function (node) {
                    if (node !== handle && node.nodeType === 3 && node.textContent.trim() !== '') {
                        span.appendChild(node);
                    }
                });
            }
            handle.insertAdjacentElement('afterend', span);
        }

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'col-rename-btn';
        btn.title = 'Überschrift umbenennen';
        btn.setAttribute('aria-label', 'Überschrift umbenennen');
        btn.textContent = '✎';
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            startRename(th);
        });
        th.appendChild(btn);
        bindSort(th);
        bindDrag(table, th, handle);
    }

    function addTools(table) {
        var state = meta.get(table);
        var tools = document.createElement('div');
        tools.className = 'col-layout-tools';
        var status = document.createElement('span');
        status.className = 'col-layout-status';
        status.setAttribute('aria-live', 'polite');

        var menuBtn = document.createElement('button');
        menuBtn.type = 'button';
        menuBtn.className = 'col-layout-menu-btn';
        menuBtn.textContent = 'Spalten';
        menuBtn.title = 'Spalten ein- und ausblenden';
        menuBtn.setAttribute('aria-expanded', 'false');
        menuBtn.setAttribute('aria-haspopup', 'true');
        menuBtn.draggable = false;

        var pop = document.createElement('div');
        pop.className = 'col-layout-popover';
        pop.hidden = true;
        pop._btn = menuBtn;
        pop.draggable = false;

        var compactLabel = document.createElement('label');
        compactLabel.className = 'col-layout-compact';
        var compactInput = document.createElement('input');
        compactInput.type = 'checkbox';
        compactInput.checked = !!state.compact;
        compactInput.addEventListener('change', function () {
            state.compact = compactInput.checked;
            applyLabels(table);
            scheduleSave(table);
        });
        var compactText = document.createElement('span');
        compactText.textContent = 'Verkürzt';
        compactLabel.title = 'Spaltenüberschriften verkürzt anzeigen. Der volle Name steht im Tooltip.';
        compactLabel.appendChild(compactInput);
        compactLabel.appendChild(compactText);

        var menuList = document.createElement('div');
        menuList.className = 'col-layout-menu-list';
        pop.appendChild(compactLabel);
        pop.appendChild(menuList);
        document.body.appendChild(pop);
        popovers.push(pop);
        state.menuList = menuList;
        state.compactInput = compactInput;

        var resetBtn = document.createElement('button');
        resetBtn.type = 'button';
        resetBtn.className = 'col-layout-reset';
        resetBtn.textContent = 'Spalten zurücksetzen';
        resetBtn.title = 'Standardspalten ohne Verkürzt wiederherstellen';

        tools.appendChild(status);
        tools.appendChild(menuBtn);
        tools.appendChild(resetBtn);
        tools.addEventListener('pointerdown', function (e) { e.stopPropagation(); });
        table.parentNode.insertBefore(tools, table);
        state.status = status;

        menuBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var open = pop.hidden;
            closeMenus();
            if (open) {
                fillMenu(table);
                placePopover(menuBtn, pop);
                menuBtn.setAttribute('aria-expanded', 'true');
            }
        });
        resetBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            closeMenus();
            clearTimeout(state.timer);
            enqueue(table, function () { return send(table, true); });
        });
    }

    function setup(table, listKey, entry) {
        prepare(table);
        var state = {
            model: [],
            compact: !!entry.compact,
            pool: {},
            timer: null,
            status: null,
            statusTimer: null,
            chain: Promise.resolve(),
            menuList: null,
            compactInput: null
        };
        meta.set(table, state);
        table.setAttribute('data-list-key', listKey);
        table.setAttribute('data-col-layout-ready', '1');
        headerCells(table).forEach(function (th) { ensureChrome(table, th); });
        state.model = buildModel(table, entry.columns);
        addTools(table);
        project(table);
    }

    function init() {
        var tables = [];
        var nodes = document.querySelectorAll('table.data-table');
        for (var i = 0; i < nodes.length; i++) {
            if (canEnhance(nodes[i])) tables.push(nodes[i]);
        }
        tables.forEach(function (table, index) {
            var listKey = tables.length > 1 ? (cfg.listKey + '#' + (index + 1)) : cfg.listKey;
            setup(table, listKey, readEntry(layouts[listKey]));
        });
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest && e.target.closest('.col-layout-popover, .col-layout-menu-btn')) return;
        closeMenus();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeMenus();
    });
    window.addEventListener('resize', closeMenus);
    window.addEventListener('scroll', function (e) {
        if (e.target && e.target.closest && e.target.closest('.col-layout-popover')) return;
        closeMenus();
    }, true);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
