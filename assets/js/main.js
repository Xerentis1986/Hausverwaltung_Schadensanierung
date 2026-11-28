/**
 * CRM & ERP System - Main JavaScript
 */

document.addEventListener('DOMContentLoaded', function() {
    
    // Bestätigungsdialoge für Löschaktionen
    const deleteButtons = document.querySelectorAll('[data-confirm]');
    deleteButtons.forEach(function(button) {
        button.addEventListener('click', function(e) {
            const message = this.getAttribute('data-confirm') || 'Möchten Sie diesen Eintrag wirklich löschen?';
            if (!confirm(message)) {
                e.preventDefault();
            }
        });
    });
    
    // Dynamische Formularfelder für Positionen
    initItemRows();
    
    // Berechnungen für Angebote/Rechnungen
    initCalculations();
    
    // Tabs
    initTabs();
    
    // Dropdown-Menüs
    initDropdowns();

    initNavAccordion();
    initDataTableEnhancements();
    initGenericTableSorting();
    initBulkPdfExportForms();
    initDocumentActionShortcuts();
    initItemDescriptionAutoGrow();
    initMobileNav();
    initUserMenuTap();
});

/**
 * Seitenleiste: Untermenüs aufklappbar; Zustand wird nicht über Seitenwechsel gespeichert.
 */
function initNavAccordion() {
    clearNavExpandedStorage();

    document.querySelectorAll('.nav-item-group[data-nav-group]').forEach(function (group) {
        var btn = group.querySelector('.nav-group-chevron');
        var head = group.querySelector('.nav-group-head');
        if (!btn) {
            return;
        }

        var open = group.classList.contains('is-expanded');
        group.classList.toggle('is-expanded', open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');

        function toggleNavGroup(e) {
            if (e) {
                e.preventDefault();
                e.stopPropagation();
            }
            var next = !group.classList.contains('is-expanded');
            group.classList.toggle('is-expanded', next);
            btn.setAttribute('aria-expanded', next ? 'true' : 'false');
        }

        btn.addEventListener('click', toggleNavGroup);
        if (head) {
            head.addEventListener('click', function (e) {
                if (e.target === btn || btn.contains(e.target)) {
                    return;
                }
                toggleNavGroup(e);
            });
        }
    });
}

function clearNavExpandedStorage() {
    try {
        Object.keys(localStorage).forEach(function (key) {
            if (key.indexOf('nav-expanded-') === 0) {
                localStorage.removeItem(key);
            }
        });
    } catch (e) {}
}

/**
 * Mobile Sidebar: Hamburger + Drawer
 */
function initMobileNav() {
    var toggle = document.getElementById('nav-toggle');
    var backdrop = document.getElementById('nav-backdrop');
    var nav = document.getElementById('main-navigation');
    if (!toggle || !nav) {
        return;
    }

    function setOpen(open) {
        document.body.classList.toggle('nav-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.setAttribute('aria-label', open ? 'Navigation schließen' : 'Navigation öffnen');
        if (backdrop) {
            backdrop.hidden = !open;
            backdrop.setAttribute('aria-hidden', open ? 'false' : 'true');
        }
    }

    toggle.addEventListener('click', function () {
        setOpen(!document.body.classList.contains('nav-open'));
    });

    if (backdrop) {
        backdrop.addEventListener('click', function () {
            setOpen(false);
        });
    }

    nav.querySelectorAll('a.nav-link, a.nav-sublink').forEach(function (link) {
        link.addEventListener('click', function () {
            setOpen(false);
        });
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 768) {
            setOpen(false);
        }
    });
}

/**
 * Benutzermenü per Tap statt nur Hover
 */
function initUserMenuTap() {
    document.querySelectorAll('.user-menu').forEach(function (menu) {
        var trigger = menu.querySelector('.user-name');
        if (!trigger) {
            return;
        }
        trigger.addEventListener('click', function (e) {
            e.stopPropagation();
            var willOpen = !menu.classList.contains('is-open');
            document.querySelectorAll('.user-menu.is-open').forEach(function (openMenu) {
                openMenu.classList.remove('is-open');
            });
            if (willOpen) {
                menu.classList.add('is-open');
            }
        });
        menu.querySelectorAll('.user-dropdown a').forEach(function (link) {
            link.addEventListener('click', function () {
                menu.classList.remove('is-open');
            });
        });
    });

    document.addEventListener('click', function () {
        document.querySelectorAll('.user-menu.is-open').forEach(function (menu) {
            menu.classList.remove('is-open');
        });
    });
}

/**
 * Initialisiert dynamische Positionen-Zeilen
 */
function initItemRows() {
    const addItemBtn = document.getElementById('add-item-row');
    if (!addItemBtn) return;
    
    const itemsContainer = document.getElementById('items-container');
    if (itemsContainer && itemsContainer.dataset && itemsContainer.dataset.customItems === '1') {
        // Seite nutzt eigene Positionslogik (z. B. Angebotsformular mit Drag&Drop/Typen)
        return;
    }
    
    addItemBtn.addEventListener('click', function() {
        const rowCount = itemsContainer.querySelectorAll('.item-row').length;
        const newRow = createItemRow(rowCount + 1);
        itemsContainer.appendChild(newRow);
        if (window.UnitFields) {
            const unitContainer = newRow.querySelector('.unit-field-container');
            if (unitContainer) window.UnitFields.initContainer(unitContainer);
        }
        initCalculations();
    });
    
    // Event Delegation für Löschen-Buttons
    itemsContainer.addEventListener('click', function(e) {
        if (e.target.classList.contains('remove-item')) {
            const row = e.target.closest('.item-row');
            if (itemsContainer.querySelectorAll('.item-row').length > 1) {
                row.remove();
                recalculateAll();
                renumberRows();
            } else {
                alert('Mindestens eine Position erforderlich.');
            }
        }
    });
}

/**
 * Erstellt eine neue Positionszeile
 */
function createItemRow(position) {
    const div = document.createElement('div');
    div.className = 'item-row';
    div.innerHTML = `
        <div class="form-row">
            <div class="form-group" style="flex: 0 0 60px;">
                <input type="number" name="items[${position}][position]" value="${position}" class="item-position" readonly>
            </div>
            <div class="form-group" style="flex: 1;">
                <textarea name="items[${position}][description]" rows="2" placeholder="Beschreibung" required></textarea>
            </div>
            <div class="form-group" style="flex: 0 0 100px;">
                <input type="number" name="items[${position}][quantity]" value="1" step="0.01" class="item-quantity" required>
            </div>
            <div class="form-group" style="flex: 0 0 80px;">
                ${window.UnitFields ? window.UnitFields.buildMarkup('items[' + position + '][unit]', window.UnitFields.getDefaultCode()) : '<input type="text" name="items[' + position + '][unit]" value="Stk" class="item-unit">'}
            </div>
            <div class="form-group" style="flex: 0 0 120px;">
                <input type="number" name="items[${position}][unit_price]" value="0" step="0.01" class="item-unit-price" required>
            </div>
            <div class="form-group" style="flex: 0 0 80px;">
                <input type="number" name="items[${position}][discount_percent]" value="0" step="0.01" class="item-discount">
            </div>
            <div class="form-group" style="flex: 0 0 120px;">
                <input type="number" name="items[${position}][total_price]" value="0" step="0.01" class="item-total" readonly>
            </div>
            <div class="form-group" style="flex: 0 0 40px;">
                <button type="button" class="btn btn-sm btn-danger remove-item">×</button>
            </div>
        </div>
    `;
    return div;
}

function autoGrowTextarea(el) {
    if (!el) return;
    el.style.overflowY = 'hidden';
    el.style.resize = 'none';
    el.style.height = 'auto';
    el.style.height = Math.max(el.scrollHeight, 40) + 'px';
}

function initItemDescriptionAutoGrow() {
    const selector = '.item-row textarea[name*="[description]"]';

    document.querySelectorAll(selector).forEach(function(el) {
        autoGrowTextarea(el);
    });

    document.addEventListener('input', function(e) {
        const target = e.target;
        if (!(target instanceof HTMLTextAreaElement)) return;
        if (!target.matches(selector)) return;
        autoGrowTextarea(target);
    });

    const observer = new MutationObserver(function(mutations) {
        mutations.forEach(function(m) {
            m.addedNodes.forEach(function(node) {
                if (!(node instanceof Element)) return;
                if (node.matches && node.matches(selector)) {
                    autoGrowTextarea(node);
                    return;
                }
                node.querySelectorAll && node.querySelectorAll(selector).forEach(function(el) {
                    autoGrowTextarea(el);
                });
            });
        });
    });
    observer.observe(document.body, { childList: true, subtree: true });
}

/**
 * Nummeriert die Zeilen neu
 */
function renumberRows() {
    const rows = document.querySelectorAll('.item-row');
    rows.forEach((row, index) => {
        const positionInput = row.querySelector('.item-position');
        if (positionInput) {
            positionInput.value = index + 1;
        }
    });
}

/**
 * Initialisiert Berechnungen
 */
function initCalculations() {
    const container = document.getElementById('items-container');
    if (!container) return;
    
    container.addEventListener('input', function(e) {
        if (e.target.classList.contains('item-quantity') ||
            e.target.classList.contains('item-unit-price') ||
            e.target.classList.contains('item-discount')) {
            calculateRow(e.target.closest('.item-row'));
            recalculateAll();
        }
    });
    
    // Rabatt und Steuer
    const discountPercent = document.getElementById('discount_percent');
    const taxRate = document.getElementById('tax_rate');
    
    if (discountPercent) {
        discountPercent.addEventListener('input', recalculateAll);
    }
    if (taxRate) {
        taxRate.addEventListener('input', recalculateAll);
    }
}

/**
 * Berechnet eine einzelne Zeile
 */
function calculateRow(row) {
    const quantity = parseFloat(row.querySelector('.item-quantity').value) || 0;
    const unitPrice = parseFloat(row.querySelector('.item-unit-price').value) || 0;
    const discount = parseFloat(row.querySelector('.item-discount').value) || 0;
    
    let total = quantity * unitPrice;
    if (discount > 0) {
        total = total * (1 - discount / 100);
    }
    
    row.querySelector('.item-total').value = total.toFixed(2);
}

/**
 * Berechnet alle Summen neu
 */
function recalculateAll() {
    const rows = document.querySelectorAll('.item-row');
    let subtotal = 0;
    
    rows.forEach(row => {
        calculateRow(row);
        subtotal += parseFloat(row.querySelector('.item-total').value) || 0;
    });
    
    const discountPercent = parseFloat(document.getElementById('discount_percent')?.value) || 0;
    const taxRate = parseFloat(document.getElementById('tax_rate')?.value) || 19;
    
    const discountAmount = subtotal * (discountPercent / 100);
    const netAmount = subtotal - discountAmount;
    const taxAmount = netAmount * (taxRate / 100);
    const totalAmount = netAmount + taxAmount;
    
    // Felder aktualisieren
    const subtotalEl = document.getElementById('subtotal');
    const discountAmountEl = document.getElementById('discount_amount');
    const taxAmountEl = document.getElementById('tax_amount');
    const totalAmountEl = document.getElementById('total_amount');
    
    if (subtotalEl) subtotalEl.value = subtotal.toFixed(2);
    if (discountAmountEl) discountAmountEl.value = discountAmount.toFixed(2);
    if (taxAmountEl) taxAmountEl.value = taxAmount.toFixed(2);
    if (totalAmountEl) totalAmountEl.value = totalAmount.toFixed(2);
    
    // Anzeige aktualisieren
    updateDisplay('subtotal-display', subtotal);
    updateDisplay('discount-display', discountAmount);
    updateDisplay('tax-display', taxAmount);
    updateDisplay('total-display', totalAmount);
}

/**
 * Aktualisiert die Anzeige eines Betrags
 */
function updateDisplay(elementId, value) {
    const el = document.getElementById(elementId);
    if (el) {
        el.textContent = formatCurrency(value);
    }
}

/**
 * Formatiert einen Betrag als Währung
 */
function formatCurrency(amount) {
    return new Intl.NumberFormat('de-DE', {
        style: 'currency',
        currency: 'EUR'
    }).format(amount);
}

/**
 * Initialisiert Tabs
 */
function initTabs() {
    const tabContainers = document.querySelectorAll('.tabs');
    
    tabContainers.forEach(container => {
        const tabLinks = container.querySelectorAll('.tab-link');
        const tabContents = container.querySelectorAll('.tab-content');
        
        tabLinks.forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                
                const targetId = this.getAttribute('href').substring(1);
                
                // Alle Tabs deaktivieren
                tabLinks.forEach(l => l.classList.remove('active'));
                tabContents.forEach(c => c.classList.remove('active'));
                
                // Aktiven Tab setzen
                this.classList.add('active');
                document.getElementById(targetId)?.classList.add('active');
            });
        });
    });
}

/**
 * Initialisiert Dropdown-Menüs
 */
function initDropdowns() {
    const dropdowns = document.querySelectorAll('.dropdown');
    
    dropdowns.forEach(dropdown => {
        const toggle = dropdown.querySelector('.dropdown-toggle');
        const menu = dropdown.querySelector('.dropdown-menu');
        
        if (toggle && menu) {
            toggle.addEventListener('click', function(e) {
                e.stopPropagation();
                menu.classList.toggle('show');
            });
            
            document.addEventListener('click', function() {
                menu.classList.remove('show');
            });
        }
    });
}

/**
 * AJAX-Helper-Funktion
 */
function ajaxRequest(url, method, data, callback) {
    const xhr = new XMLHttpRequest();
    xhr.open(method, url, true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4) {
            if (xhr.status === 200) {
                try {
                    const response = JSON.parse(xhr.responseText);
                    callback(null, response);
                } catch (e) {
                    callback(null, xhr.responseText);
                }
            } else {
                callback(new Error('Request failed'), null);
            }
        }
    };
    
    xhr.send(data);
}

/**
 * Zeigt eine Benachrichtigung an
 */
function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = `alert alert-${type}`;
    notification.textContent = message;
    notification.style.position = 'fixed';
    notification.style.top = '20px';
    notification.style.right = '20px';
    notification.style.zIndex = '9999';
    notification.style.minWidth = '300px';
    
    document.body.appendChild(notification);
    
    setTimeout(() => {
        notification.remove();
    }, 5000);
}

/**
 * Druckt ein Dokument
 */
function printDocument(url) {
    const printWindow = window.open(url, '_blank');
    printWindow.onload = function() {
        printWindow.print();
    };
}

/**
 * Lösch-Request für eine Tabellenzeile ermitteln (Einzel- und Mehrfachlöschung).
 * @returns {{url:string,method:string,body:string|null}|null}
 */
function findRowDeleteRequest(row) {
    if (!row) return null;

    const explicitUrl = row.getAttribute('data-delete-url');
    if (explicitUrl) {
        const method = String(row.getAttribute('data-delete-method') || 'GET').toUpperCase();
        return {
            url: new URL(explicitUrl, window.location.href).toString(),
            method: method === 'GET' ? 'GET' : 'POST',
            body: null
        };
    }

    const linkSelectors = [
        'a[data-delete-url]',
        'a[href*="delete.php"]',
        'a[href*="delete"]',
        'a[href*="loeschen"]',
        'a[href*="remove"]',
        'a.btn-danger[href]',
        'a.text-danger[href]'
    ];
    for (let i = 0; i < linkSelectors.length; i++) {
        const link = row.querySelector(linkSelectors[i]);
        if (!link) continue;
        const explicitDeleteUrl = link.getAttribute('data-delete-url');
        const href = link.getAttribute('href');
        const targetUrl = explicitDeleteUrl || href;
        if (!targetUrl || targetUrl === '#' || targetUrl.startsWith('javascript:')) continue;
        return {
            url: new URL(targetUrl, window.location.href).toString(),
            method: 'GET',
            body: null
        };
    }

    const titledDeleteLink = Array.from(row.querySelectorAll('a[href]')).find(function(a) {
        const label = ((a.getAttribute('title') || '') + ' ' + (a.textContent || '')).toLowerCase();
        return label.includes('löschen') || label.includes('loeschen') || label.includes('entfernen')
            || label.includes('endgültig löschen') || label.includes('in papierkorb');
    });
    if (titledDeleteLink) {
        const href = titledDeleteLink.getAttribute('href');
        if (href && href !== '#') {
            return {
                url: new URL(href, window.location.href).toString(),
                method: 'GET',
                body: null
            };
        }
    }

    const forms = row.querySelectorAll('form');
    for (let f = 0; f < forms.length; f++) {
        const form = forms[f];
        const actionAttr = form.getAttribute('action');
        const actionUrl = actionAttr && actionAttr !== ''
            ? new URL(actionAttr, window.location.href).toString()
            : window.location.href;
        const deleteControl = form.querySelector(
            '[name*="delete"], [name*="loeschen"], [name*="Delete"], button.btn-danger, input.btn-danger'
        );
        if (deleteControl || (actionAttr && actionAttr.toLowerCase().includes('delete'))) {
            const method = String(form.getAttribute('method') || 'POST').toUpperCase() === 'GET' ? 'GET' : 'POST';
            return {
                url: actionUrl,
                method: method,
                body: method === 'POST' ? new URLSearchParams(new FormData(form)).toString() : null
            };
        }
    }

    return null;
}

/**
 * Tabellen: sortieren, markieren, Mehrfachaktionen.
 * Gilt für .data-table (progressive enhancement, ohne Backend-Änderung).
 */
function initDataTableEnhancements() {
    const tables = document.querySelectorAll('table.data-table');
    tables.forEach(function(table, tableIndex) {
        if (table.dataset.noEnhance === '1') return;
        if (table.dataset.enhanced === '1') return;
        const tbody = table.tBodies && table.tBodies[0];
        if (!tbody || tbody.rows.length === 0) return;

        table.dataset.enhanced = '1';
        const serverSort = table.dataset.serverSort === '1' || table.dataset.noSort === '1';

        const theadRow = table.querySelector('thead tr');
        if (!theadRow) return;

        // Auswahl-Spalte hinzufügen
        const thSelect = document.createElement('th');
        thSelect.className = 'table-select-col';
        const chkAll = document.createElement('input');
        chkAll.type = 'checkbox';
        chkAll.className = 'table-select-all';
        chkAll.title = 'Alle markieren';
        thSelect.appendChild(chkAll);
        theadRow.insertBefore(thSelect, theadRow.firstElementChild);

        Array.from(tbody.rows).forEach(function(row) {
            const td = document.createElement('td');
            td.className = 'table-select-col';
            const chk = document.createElement('input');
            chk.type = 'checkbox';
            chk.className = 'table-row-select';
            td.appendChild(chk);
            row.insertBefore(td, row.firstElementChild);
        });

        // Toolbar über Tabelle
        const toolbar = document.createElement('div');
        toolbar.className = 'table-bulk-toolbar';
        toolbar.innerHTML = '' +
            '<div class="table-bulk-left">' +
            '  <strong>Auswahl:</strong> <span class="bulk-selected-count">0</span>' +
            '</div>' +
            '<div class="table-bulk-actions">' +
            '  <button type="button" class="btn btn-sm btn-secondary bulk-mark-all">Alle</button>' +
            '  <button type="button" class="btn btn-sm btn-secondary bulk-unmark-all">Keine</button>' +
            '  <button type="button" class="btn btn-sm btn-primary bulk-copy-selected">Ausgewählte kopieren</button>' +
            '  <button type="button" class="btn btn-sm btn-danger bulk-delete-selected">Ausgewählte löschen</button>' +
            '</div>';
        table.parentNode.insertBefore(toolbar, table);
        const sortBadge = document.createElement('div');
        sortBadge.className = 'table-sort-badge';
        toolbar.parentNode.insertBefore(sortBadge, toolbar);

        const bulkDeleteBtn = toolbar.querySelector('.bulk-delete-selected');
        const tableRows = Array.from(tbody.rows);
        const hasDeletableRows = table.dataset.bulkNoDelete !== '1'
            && tableRows.some(function(row) { return findRowDeleteRequest(row) !== null; });
        if (!hasDeletableRows) {
            bulkDeleteBtn.style.display = 'none';
        }

        const countEl = toolbar.querySelector('.bulk-selected-count');
        const rowChecks = Array.from(table.querySelectorAll('.table-row-select'));

        function selectedRows() {
            return rowChecks.filter(c => c.checked).map(c => c.closest('tr'));
        }

        function updateSelectionState() {
            const selected = selectedRows();
            countEl.textContent = String(selected.length);
            rowChecks.forEach(function(c) {
                c.closest('tr').classList.toggle('row-selected', c.checked);
            });
            const allChecked = rowChecks.length > 0 && rowChecks.every(c => c.checked);
            chkAll.checked = allChecked;
            chkAll.indeterminate = !allChecked && selected.length > 0;
        }

        chkAll.addEventListener('change', function() {
            rowChecks.forEach(c => { c.checked = chkAll.checked; });
            updateSelectionState();
        });
        rowChecks.forEach(c => c.addEventListener('change', updateSelectionState));

        toolbar.querySelector('.bulk-mark-all').addEventListener('click', function() {
            rowChecks.forEach(c => { c.checked = true; });
            updateSelectionState();
        });
        toolbar.querySelector('.bulk-unmark-all').addEventListener('click', function() {
            rowChecks.forEach(c => { c.checked = false; });
            updateSelectionState();
        });

        toolbar.querySelector('.bulk-copy-selected').addEventListener('click', async function() {
            const rows = selectedRows();
            if (!rows.length) {
                alert('Bitte zuerst Einträge markieren.');
                return;
            }
            const lines = rows.map(function(row) {
                const cells = Array.from(row.cells).slice(1);
                return cells.map(td => td.innerText.trim().replace(/\s+/g, ' ')).join('\t');
            });
            const text = lines.join('\n');
            try {
                await writeTextToClipboard(text);
                showNotification(rows.length + ' Eintrag/Einträge in die Zwischenablage kopiert.', 'success');
            } catch (e) {
                alert('Kopieren nicht möglich. Browserberechtigung fehlt.');
            }
        });

        bulkDeleteBtn.addEventListener('click', async function() {
            const rows = selectedRows();
            if (!rows.length) {
                alert('Bitte zuerst Einträge markieren.');
                return;
            }
            const requests = rows.map(function(row) {
                return findRowDeleteRequest(row);
            }).filter(Boolean);
            if (!requests.length) {
                alert('Für die markierten Zeilen wurde keine Lösch-URL gefunden. In diesem Modul fehlt ggf. ein Löschen-Link in der Zeile.');
                return;
            }
            if (requests.length < rows.length) {
                if (!confirm(requests.length + ' von ' + rows.length + ' markierten Einträgen können gelöscht werden. Fortfahren?')) {
                    return;
                }
            } else if (!confirm(requests.length + ' markierte Einträge löschen?')) {
                return;
            }

            let successCount = 0;
            let failedCount = 0;
            for (const req of requests) {
                try {
                    const resp = await fetch(req.url, {
                        method: req.method,
                        credentials: 'same-origin',
                        headers: req.method === 'POST'
                            ? { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }
                            : undefined,
                        body: req.body
                    });
                    const finalUrl = (resp.url || '').toLowerCase();
                    const looksLikeConfirmStep = finalUrl.includes('delete_confirm') || finalUrl.includes('confirm');
                    if (resp.ok && !looksLikeConfirmStep) {
                        successCount++;
                    } else {
                        failedCount++;
                    }
                } catch (e) {
                    failedCount++;
                }
            }
            if (successCount > 0) {
                showNotification(successCount + ' Eintrag/Einträge gelöscht.', 'success');
                window.location.reload();
                return;
            }
            alert('Es konnte kein markierter Eintrag direkt gelöscht werden. Bei manchen Bereichen ist eine Einzel-Bestätigung erforderlich.');
        });

        // Sortieren (bei server-seitiger Sortierung überspringen)
        if (!serverSort) {
            const headers = Array.from(theadRow.cells);
            const sortState = {};
            function setSortBadge(dir, idx) {
                const th = typeof idx === 'number' ? theadRow.cells[idx] : null;
                const label = ((th && th.textContent) ? th.textContent : '').trim();
                const isNumberOrDate = /(beleg|kundennummer|nr\.?|nummer|datum|erstellt|fällig|faellig|date|created|updated|id)/i.test(label);
                const text = isNumberOrDate
                    ? (dir === 'desc' ? 'Neueste zuerst' : 'Älteste zuerst')
                    : (dir === 'desc' ? 'Z-A' : 'A-Z');
                sortBadge.innerHTML = '<span class="table-sort-badge-icon" aria-hidden="true">' + (dir === 'desc' ? '↓' : '↑') + '</span>' +
                    '<span>' + text + '</span>';
            }
            setSortBadge('asc');

            function sortByColumn(idx, dir) {
                sortState[idx] = dir;
                Array.from(theadRow.cells).forEach(cell => cell.classList.remove('sort-asc', 'sort-desc'));
                const th = theadRow.cells[idx];
                if (th) {
                    th.classList.add(dir === 'asc' ? 'sort-asc' : 'sort-desc');
                    th.setAttribute('data-sort-dir', dir);
                    setSortBadge(dir, idx);
                }
                const rows = Array.from(tbody.rows);
                rows.sort(function(a, b) {
                    const av = getSortableValue(a.cells[idx]?.innerText || '');
                    const bv = getSortableValue(b.cells[idx]?.innerText || '');
                    if (av < bv) return dir === 'asc' ? -1 : 1;
                    if (av > bv) return dir === 'asc' ? 1 : -1;
                    return 0;
                });
                rows.forEach(r => tbody.appendChild(r));
            }

            function detectDefaultSortConfig() {
                // Sonderregel: Kunden-/Belegnummer => neueste oben (DESC).
                const numberPattern = /(beleg|kundennummer|nr\.?|nummer)/i;
                for (let idx = 1; idx < headers.length; idx++) {
                    const th = headers[idx];
                    const label = (th.textContent || '').trim();
                    if (!label || /aktion/i.test(label)) continue;
                    if (numberPattern.test(label)) return { idx: idx, dir: 'desc' };
                }
                // Sonst standardmäßig alphabetisch (ASC) nach erster sinnvoller Spalte.
                for (let idx = 1; idx < headers.length; idx++) {
                    const th = headers[idx];
                    const label = (th.textContent || '').trim();
                    if (!label || /aktion/i.test(label)) continue;
                    return { idx: idx, dir: 'asc' };
                }
                return { idx: -1, dir: 'asc' };
            }

            headers.forEach(function(th, idx) {
                if (idx === 0) return; // Auswahlspalte
                if (th.querySelector('a.sortable-th-link')) return;
                const label = (th.textContent || '').trim().toLowerCase();
                if (!label || label.includes('aktion')) return;
                th.classList.add('sortable-th');
                th.title = 'Sortieren';
                th.addEventListener('click', function(e) {
                    if (e.target.closest && e.target.closest('.col-rename-btn, .col-rename-input, .col-drag-handle')) return;
                    if (th.querySelector('.col-rename-input')) return;
                    const currentIdx = typeof th.cellIndex === 'number' ? th.cellIndex : idx;
                    const dir = th.getAttribute('data-sort-dir') === 'asc' ? 'desc' : 'asc';
                    sortByColumn(currentIdx, dir);
                });
            });

            // Standard-Sortierung: Nr.-Spalten DESC, sonst alphabetisch ASC.
            const defaultSort = detectDefaultSortConfig();
            if (defaultSort.idx > 0) {
                sortByColumn(defaultSort.idx, defaultSort.dir);
            }
        } else {
            // Server-Sort: Badge anhand aktiver Spalte anzeigen
            const activeTh = theadRow.querySelector('th.sort-asc, th.sort-desc');
            if (activeTh) {
                const label = (activeTh.textContent || '').trim();
                const dir = activeTh.classList.contains('sort-desc') ? 'desc' : 'asc';
                const isNumberOrDate = /(beleg|kundennummer|nr\.?|nummer|datum|erstellt|fällig|faellig|date|created|updated|id)/i.test(label);
                const text = isNumberOrDate
                    ? (dir === 'desc' ? 'Neueste zuerst' : 'Älteste zuerst')
                    : (dir === 'desc' ? 'Z-A' : 'A-Z');
                sortBadge.innerHTML = '<span class="table-sort-badge-icon" aria-hidden="true">' + (dir === 'desc' ? '↓' : '↑') + '</span>' +
                    '<span>' + text + '</span>';
            }
        }

        updateSelectionState();
    });
}

function getSortableValue(raw) {
    const v = (raw || '').trim();
    const upper = v.toUpperCase();

    // Entwurfs-/vorläufige Nummern priorisieren (bei DESC immer ganz oben).
    if (upper.startsWith('ENTW-') || upper.startsWith('ENTWURF-')) {
        return Number.MAX_SAFE_INTEGER;
    }

    // Belegnummern: PREFIX-YYYY-XXXX (z. B. RE-2026-0042)
    const docMatch = upper.match(/^[A-Z]+-(\d{4})-(\d+)$/);
    if (docMatch) {
        const year = parseInt(docMatch[1], 10);
        const seq = parseInt(docMatch[2], 10);
        return (year * 1000000) + seq;
    }

    // Kundennummern: K-YYYY-NNNN (z. B. K-2026-0001)
    const customerMatch = upper.match(/^K-(\d{4})-(\d+)$/);
    if (customerMatch) {
        const year = parseInt(customerMatch[1], 10);
        const seq = parseInt(customerMatch[2], 10);
        return (year * 1000000) + seq;
    }

    // deutsches Zahlen-/Währungsformat
    const cleaned = v.replace(/[€%\s]/g, '').replace(/\./g, '').replace(',', '.');
    const num = parseFloat(cleaned);
    if (!Number.isNaN(num) && /[\d]/.test(cleaned)) return num;
    const d = Date.parse(v);
    if (!Number.isNaN(d)) return d;
    return v.toLowerCase();
}

/**
 * Standard-Sortierung für Tabellen ohne .data-table:
 * neueste Einträge oben, klickbare Header zum Umsortieren.
 */
function initGenericTableSorting() {
    const tables = document.querySelectorAll('main table:not(.data-table):not([data-no-sort]):not([data-server-sort="1"])');
    tables.forEach(function(table) {
        if (table.dataset.genericSortEnhanced === '1') return;
        if (table.dataset.serverSort === '1' || table.dataset.noSort === '1') return;
        const theadRow = table.querySelector('thead tr');
        const tbody = table.tBodies && table.tBodies[0];
        if (!theadRow || !tbody || tbody.rows.length === 0) return;
        table.dataset.genericSortEnhanced = '1';

        const headers = Array.from(theadRow.cells);
        const sortState = {};
        const sortBadge = document.createElement('div');
        sortBadge.className = 'table-sort-badge';
        table.parentNode.insertBefore(sortBadge, table);

        function setSortBadge(dir, idx) {
            const th = typeof idx === 'number' ? headers[idx] : null;
            const label = ((th && th.textContent) ? th.textContent : '').trim();
            const isNumberOrDate = /(beleg|kundennummer|nr\.?|nummer|datum|erstellt|fällig|faellig|date|created|updated|id)/i.test(label);
            const text = isNumberOrDate
                ? (dir === 'desc' ? 'Neueste zuerst' : 'Älteste zuerst')
                : (dir === 'desc' ? 'Z-A' : 'A-Z');
            sortBadge.innerHTML = '<span class="table-sort-badge-icon" aria-hidden="true">' + (dir === 'desc' ? '↓' : '↑') + '</span>' +
                '<span>' + text + '</span>';
        }
        setSortBadge('asc');

        function sortByColumn(idx, dir) {
            sortState[idx] = dir;
            headers.forEach(cell => cell.classList.remove('sort-asc', 'sort-desc'));
            const th = headers[idx];
            if (th) {
                th.classList.add(dir === 'asc' ? 'sort-asc' : 'sort-desc');
                setSortBadge(dir, idx);
            }

            const rows = Array.from(tbody.rows);
            rows.sort(function(a, b) {
                const av = getSortableValue(a.cells[idx]?.innerText || '');
                const bv = getSortableValue(b.cells[idx]?.innerText || '');
                if (av < bv) return dir === 'asc' ? -1 : 1;
                if (av > bv) return dir === 'asc' ? 1 : -1;
                return 0;
            });
            rows.forEach(r => tbody.appendChild(r));
        }

        function detectDefaultSortConfig() {
            const numberPattern = /(beleg|kundennummer|nr\.?|nummer)/i;
            for (let idx = 0; idx < headers.length; idx++) {
                const label = (headers[idx].textContent || '').trim();
                if (!label || /aktion/i.test(label)) continue;
                if (numberPattern.test(label)) return { idx: idx, dir: 'desc' };
            }
            for (let idx = 0; idx < headers.length; idx++) {
                const label = (headers[idx].textContent || '').trim();
                if (!label || /aktion/i.test(label)) continue;
                return { idx: idx, dir: 'asc' };
            }
            return { idx: -1, dir: 'asc' };
        }

        headers.forEach(function(th, idx) {
            const label = (th.textContent || '').trim().toLowerCase();
            if (!label || label.includes('aktion')) return;
            th.classList.add('sortable-th');
            th.title = 'Sortieren';
            th.addEventListener('click', function() {
                const dir = sortState[idx] === 'asc' ? 'desc' : 'asc';
                sortByColumn(idx, dir);
            });
        });

        const defaultSort = detectDefaultSortConfig();
        if (defaultSort.idx >= 0) {
            sortByColumn(defaultSort.idx, defaultSort.dir);
        }
    });
}

function initBulkPdfExportForms() {
    const forms = document.querySelectorAll('form.bulk-pdf-form');
    forms.forEach(function(form) {
        const selectedBtn = form.querySelector('.bulk-pdf-selected');
        if (!selectedBtn) return;

        selectedBtn.addEventListener('click', function() {
            const selectedIds = Array.from(document.querySelectorAll('table.data-table tbody tr'))
                .filter(function(tr) {
                    const cb = tr.querySelector('.table-row-select');
                    return cb && cb.checked;
                })
                .map(function(tr) { return tr.getAttribute('data-doc-id') || ''; })
                .filter(Boolean);

            if (!selectedIds.length) {
                alert('Bitte zuerst Datensätze markieren.');
                return;
            }
            const hidden = form.querySelector('input[name="selected_ids"]');
            hidden.value = selectedIds.join(',');
            form.submit();
        });

        form.addEventListener('submit', function() {
            // Gefilterter Export ohne explizite Auswahl
            const hidden = form.querySelector('input[name="selected_ids"]');
            if (hidden && !hidden.value) {
                hidden.value = '';
            }
        });
    });
}

async function writeTextToClipboard(text) {
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function' && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        return;
    }

    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    ta.style.top = '0';
    document.body.appendChild(ta);
    ta.focus();
    ta.select();

    let ok = false;
    try {
        ok = document.execCommand('copy');
    } finally {
        document.body.removeChild(ta);
    }

    if (!ok) {
        throw new Error('Clipboard copy failed');
    }
}

/**
 * Beleg-Aktions-Shortcuts + Tooltip-Hinweise
 * Gilt für Aktionsbuttons in Listen (Angebote/Aufträge/Rechnungen).
 */
function initDocumentActionShortcuts() {
    const actionRows = Array.from(document.querySelectorAll('table.data-table tbody tr[data-doc-id]'));
    if (!actionRows.length) return;

    const shortcuts = {
        view: 'Alt+Shift+V',
        edit: 'Alt+Shift+E',
        copy: 'Alt+Shift+C',
        preview: 'Alt+Shift+P',
        pdf: 'Alt+Shift+D',
        delete: 'Alt+Shift+L',
        payment: 'Alt+Shift+Z'
    };
    const keyToAction = {
        v: 'view',
        e: 'edit',
        c: 'copy',
        p: 'preview',
        d: 'pdf',
        l: 'delete',
        z: 'payment'
    };

    let activeRow = null;
    actionRows.forEach(function(row) {
        row.addEventListener('mouseenter', function() {
            activeRow = row;
        });

        const actionLinks = Array.from(row.querySelectorAll('td.actions a.btn, td.actions a'));
        actionLinks.forEach(function(link) {
            const actionType = detectActionType(link);
            if (!actionType || !shortcuts[actionType]) return;
            link.dataset.shortcutAction = actionType;

            const baseTitle = (link.getAttribute('title') || '').trim();
            const shortcutLabel = shortcuts[actionType];
            if (baseTitle) {
                if (!baseTitle.includes(shortcutLabel)) {
                    link.setAttribute('title', baseTitle + ' (' + shortcutLabel + ')');
                }
            } else {
                link.setAttribute('title', shortcutLabel);
            }
        });
    });

    document.addEventListener('keydown', function(e) {
        if (!e.altKey || !e.shiftKey || e.ctrlKey || e.metaKey) return;

        const tag = (document.activeElement && document.activeElement.tagName ? document.activeElement.tagName : '').toLowerCase();
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || (document.activeElement && document.activeElement.isContentEditable)) {
            return;
        }

        const actionType = keyToAction[(e.key || '').toLowerCase()];
        if (!actionType) return;

        const row = resolveShortcutRow(actionRows, activeRow);
        if (!row) return;
        const link = row.querySelector('td.actions a[data-shortcut-action="' + actionType + '"]');
        if (!link) return;

        e.preventDefault();
        link.click();
    });
}

function resolveShortcutRow(rows, activeRow) {
    const selectedRow = rows.find(function(row) {
        const cb = row.querySelector('.table-row-select');
        return cb && cb.checked;
    });
    if (selectedRow) return selectedRow;
    if (activeRow && rows.includes(activeRow)) return activeRow;
    return rows[0] || null;
}

function detectActionType(link) {
    const href = String(link.getAttribute('href') || '').toLowerCase();
    const title = String(link.getAttribute('title') || '').toLowerCase();

    if (href.includes('/view.php') || title.includes('anzeigen')) return 'view';
    if (href.includes('/form.php') || title.includes('bearbeiten')) return 'edit';
    if (href.includes('/copy.php') || title.includes('kopieren')) return 'copy';
    if (title.includes('vorschau')) return 'preview';
    if (title.includes('pdf')) return 'pdf';
    if (href.includes('/payment.php') || title.includes('zahlung')) return 'payment';
    if (href.includes('/delete') || title.includes('löschen') || title.includes('loeschen')) return 'delete';

    return null;
}