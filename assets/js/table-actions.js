/**
 * Tabellen-Aktionen:
 * - kompaktes „Aktionen“-Dropdown in der Aktions-Spalte
 * - Rechtsklick auf eine Datenzeile → Kontextmenü mit denselben Aktionen
 */
(function () {
    'use strict';

    var OPEN_CLASS = 'is-open';
    var contextMenu = null;
    var highlightedRow = null;

    function ensureContextMenu() {
        if (contextMenu) return contextMenu;
        contextMenu = document.createElement('div');
        contextMenu.id = 'crm-row-context-menu';
        contextMenu.className = 'row-context-menu';
        contextMenu.setAttribute('role', 'menu');
        contextMenu.hidden = true;
        document.body.appendChild(contextMenu);

        contextMenu.addEventListener('click', function (e) {
            e.stopPropagation();
            if (e.target.closest('a.action-menu-link, a.btn')) {
                closeContextMenu();
            }
        });
        return contextMenu;
    }

    function resetActionMenuPanel(menu) {
        var panel = menu.querySelector('.action-menu-panel');
        if (!panel) return;
        panel.classList.remove('action-menu-panel--floating');
        panel.style.position = '';
        panel.style.top = '';
        panel.style.left = '';
        panel.style.right = '';
        panel.style.bottom = '';
        panel.style.zIndex = '';
        panel.style.display = '';
    }

    function positionActionMenuPanel(menu) {
        var toggle = menu.querySelector('.action-menu-toggle');
        var panel = menu.querySelector('.action-menu-panel');
        if (!toggle || !panel) return;

        panel.classList.add('action-menu-panel--floating');
        panel.style.position = 'fixed';
        panel.style.zIndex = '1200';
        panel.style.right = 'auto';
        panel.style.bottom = 'auto';
        panel.style.display = 'block';

        var toggleRect = toggle.getBoundingClientRect();
        var panelRect = panel.getBoundingClientRect();
        var pad = 8;
        var gap = 4;
        var left = toggleRect.right - panelRect.width;
        var top = toggleRect.bottom + gap;

        if (left < pad) {
            left = pad;
        }
        if (left + panelRect.width > window.innerWidth - pad) {
            left = Math.max(pad, window.innerWidth - panelRect.width - pad);
        }
        if (top + panelRect.height > window.innerHeight - pad) {
            top = toggleRect.top - panelRect.height - gap;
        }
        if (top < pad) {
            top = pad;
        }

        panel.style.left = left + 'px';
        panel.style.top = top + 'px';
    }

    function closeAllDropdowns(except) {
        document.querySelectorAll('.action-menu.' + OPEN_CLASS).forEach(function (menu) {
            if (except && menu === except) return;
            menu.classList.remove(OPEN_CLASS);
            resetActionMenuPanel(menu);
            var btn = menu.querySelector('.action-menu-toggle');
            if (btn) btn.setAttribute('aria-expanded', 'false');
        });
    }

    function closeContextMenu() {
        if (!contextMenu) return;
        contextMenu.hidden = true;
        contextMenu.innerHTML = '';
        contextMenu.classList.remove(OPEN_CLASS);
        if (highlightedRow) {
            highlightedRow.classList.remove('row-context-active');
            highlightedRow = null;
        }
    }

    function closeAll(exceptDropdown) {
        closeAllDropdowns(exceptDropdown);
        closeContextMenu();
    }

    function collectActionNodes(cell) {
        var nodes = [];
        Array.prototype.forEach.call(cell.childNodes, function (node) {
            if (node.nodeType !== 1) return;
            if (node.matches('a.btn, button.btn, form')) {
                nodes.push(node);
            }
        });
        return nodes;
    }

    function getActionSources(cell) {
        if (!cell) return [];
        var panel = cell.querySelector('.action-menu-panel');
        if (panel) {
            return Array.prototype.slice.call(panel.querySelectorAll('.action-menu-row'));
        }
        return collectActionNodes(cell).map(function (node) {
            var wrap = document.createElement('div');
            wrap.className = 'action-menu-row';
            wrap.appendChild(node.cloneNode(true));
            return wrap;
        });
    }

    function positionContextMenu(x, y) {
        var menu = ensureContextMenu();
        menu.hidden = false;
        menu.classList.add(OPEN_CLASS);
        menu.style.left = '0px';
        menu.style.top = '0px';

        var rect = menu.getBoundingClientRect();
        var left = x;
        var top = y;
        var pad = 8;
        if (left + rect.width > window.innerWidth - pad) {
            left = Math.max(pad, window.innerWidth - rect.width - pad);
        }
        if (top + rect.height > window.innerHeight - pad) {
            top = Math.max(pad, window.innerHeight - rect.height - pad);
        }
        menu.style.left = left + 'px';
        menu.style.top = top + 'px';
    }

    function openContextMenu(row, cell, clientX, clientY) {
        var sources = getActionSources(cell);
        if (!sources.length) return;

        closeAllDropdowns();
        var menu = ensureContextMenu();
        menu.innerHTML = '';

        sources.forEach(function (sourceRow) {
            var clone = sourceRow.cloneNode(true);
            var links = clone.querySelectorAll('a, button');
            links.forEach(function (el) {
                el.classList.add('action-menu-link');
                el.setAttribute('role', 'menuitem');
            });
            menu.appendChild(clone);
        });

        if (highlightedRow) {
            highlightedRow.classList.remove('row-context-active');
        }
        highlightedRow = row;
        row.classList.add('row-context-active');

        positionContextMenu(clientX, clientY);
    }

    function enhanceCell(cell) {
        if (!cell || cell.dataset.actionsMenu === '1') return;
        if (cell.closest('.page-actions, .page-header-actions, .form-actions')) return;

        var nodes = collectActionNodes(cell);
        if (nodes.length < 2) {
            if (nodes.length === 1) {
                cell.dataset.actionsMenu = 'ready';
            }
            return;
        }

        cell.dataset.actionsMenu = '1';
        cell.classList.add('actions-has-menu');

        var menu = document.createElement('div');
        menu.className = 'action-menu';

        var toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'btn btn-sm btn-secondary action-menu-toggle';
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-haspopup', 'true');
        toggle.textContent = 'Aktionen';

        var panel = document.createElement('div');
        panel.className = 'action-menu-panel';
        panel.setAttribute('role', 'menu');

        nodes.forEach(function (node) {
            var itemWrap = document.createElement('div');
            itemWrap.className = 'action-menu-row';
            itemWrap.setAttribute('role', 'none');

            if (node.matches('a.btn, button.btn')) {
                node.classList.add('action-menu-link');
                node.setAttribute('role', 'menuitem');
                itemWrap.appendChild(node);
            } else if (node.matches('form')) {
                itemWrap.classList.add('action-menu-form');
                var innerBtn = node.querySelector('button.btn, input[type="submit"], .btn');
                if (innerBtn) {
                    innerBtn.classList.add('action-menu-link');
                }
                itemWrap.appendChild(node);
            } else {
                itemWrap.appendChild(node);
            }
            panel.appendChild(itemWrap);
        });

        toggle.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var willOpen = !menu.classList.contains(OPEN_CLASS);
            closeAll(menu);
            menu.classList.toggle(OPEN_CLASS, willOpen);
            toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            if (willOpen) {
                requestAnimationFrame(function () {
                    positionActionMenuPanel(menu);
                });
            } else {
                resetActionMenuPanel(menu);
            }
        });

        panel.addEventListener('click', function (e) {
            if (e.target.closest('a.action-menu-link')) {
                closeAll();
            }
        });

        menu.appendChild(toggle);
        menu.appendChild(panel);

        while (cell.firstChild) {
            cell.removeChild(cell.firstChild);
        }
        cell.appendChild(menu);
    }

    function enhanceAll(root) {
        var scope = root || document;
        scope.querySelectorAll('table td.actions').forEach(enhanceCell);
    }

    function onRowContextMenu(e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey) {
            return;
        }

        var row = e.target.closest('table.data-table tbody tr, table tbody tr');
        if (!row || !row.closest('table')) return;
        if (e.target.closest('input, textarea, select, .action-menu-panel, #crm-row-context-menu')) return;

        var cell = row.querySelector('td.actions');
        if (!cell) return;

        enhanceCell(cell);

        var sources = getActionSources(cell);
        if (!sources.length) return;

        e.preventDefault();
        e.stopPropagation();
        openContextMenu(row, cell, e.clientX, e.clientY);
    }

    document.addEventListener('contextmenu', onRowContextMenu, true);

    document.addEventListener('click', function (e) {
        if (e.target.closest('#crm-row-context-menu, .action-menu')) return;
        closeAll();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeAll();
    });

    window.addEventListener('scroll', function () {
        closeAll();
    }, true);

    window.addEventListener('resize', function () {
        closeAll();
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { enhanceAll(); });
    } else {
        enhanceAll();
    }

    window.crmEnhanceTableActions = enhanceAll;
})();
