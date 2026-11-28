(function () {
    if (window.CRM_PRESENCE_STARTED) {
        return;
    }
    var cfg = window.CRM_PRESENCE || {};
    if (!cfg.url) {
        return;
    }
    window.CRM_PRESENCE_STARTED = true;

    var intervalMs = Math.max(8000, parseInt(cfg.interval, 10) || 15000);

    function roleLabel(role) {
        var map = { admin: 'Administrator', manager: 'Manager', user: 'Benutzer', master: 'Masteruser' };
        var key = String(role == null ? '' : role).toLowerCase();
        return map[key] || (key || 'Benutzer');
    }

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function render(data) {
        var users = (data && data.users) ? data.users : [];
        var onlineCount = data && typeof data.online_count === 'number' ? data.online_count : 0;
        var lists = document.querySelectorAll('[data-presence-list]');
        var counts = document.querySelectorAll('[data-presence-count]');
        var html;
        if (!users.length) {
            html = '<tr><td colspan="5" class="presence-empty">Keine Benutzer.</td></tr>';
        } else {
            html = users.map(function (u) {
                var online = !!u.online;
                var roleText = (u.role_label && String(u.role_label).trim()) || roleLabel(u.role);
                var seenText = (u.last_seen_label && String(u.last_seen_label).trim()) || 'noch nie';
                return '<tr class="presence-row' + (online ? ' is-online' : '') + '">' +
                    '<td class="presence-dot-cell"><span class="presence-dot' + (online ? ' is-online' : '') + '" title="' +
                    (online ? 'Online' : 'Offline') + '" aria-label="' + (online ? 'Online' : 'Offline') + '"></span></td>' +
                    '<td class="presence-col-name">' + esc(u.name) + '</td>' +
                    '<td class="presence-col-user">' + esc(u.username) + '</td>' +
                    '<td class="presence-col-role">' + esc(roleText) + '</td>' +
                    '<td class="presence-col-seen' + (online ? '' : ' presence-offline') + '">' + esc(seenText) + '</td>' +
                    '</tr>';
            }).join('');
        }
        Array.prototype.forEach.call(lists, function (el) {
            el.innerHTML = html;
        });
        var countText = onlineCount === 1 ? '1 online' : (onlineCount + ' online');
        Array.prototype.forEach.call(counts, function (el) {
            el.textContent = countText;
        });
    }

    function poll() {
        fetch(cfg.url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            cache: 'no-store'
        }).then(function (res) {
            if (res.status === 403 || res.status === 401) {
                return null;
            }
            return res.json();
        }).then(function (data) {
            if (data && data.ok) {
                render(data);
            }
        }).catch(function () {
            // nächster Tick
        });
    }

    setInterval(poll, intervalMs);
    setTimeout(poll, 200);
})();
