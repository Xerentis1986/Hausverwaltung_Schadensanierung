(function () {
    var cfg = window.CRM_SYSTEM || {};
    if (!cfg.heartbeat) {
        return;
    }

    var overlay = document.getElementById('sysctrl-overlay');
    var titleEl = document.getElementById('sysctrl-title');
    var msgEl = document.getElementById('sysctrl-message');
    var extraEl = document.getElementById('sysctrl-extra');
    var countEl = document.getElementById('sysctrl-countdown');
    var statusEl = document.getElementById('sysctrl-status');

    var intervalMs = Math.max(3000, parseInt(cfg.interval, 10) || 4000);
    var handledLogoutId = 0;
    var logoutTimer = null;
    var saving = false;
    var locked = false;
    var clientErrCount = 0;
    var lastClientMsg = '';
    var lastClientAt = 0;

    function setOpen(open) {
        if (!overlay) {
            return;
        }
        overlay.classList.toggle('is-open', !!open);
        overlay.setAttribute('aria-hidden', open ? 'false' : 'true');
        document.body.classList.toggle('sysctrl-locked', !!open);
    }

    function show(title, message, extra, countdownText) {
        if (titleEl) titleEl.textContent = title || '';
        if (msgEl) msgEl.textContent = message || '';
        if (extraEl) extraEl.textContent = extra || '';
        if (countEl) countEl.textContent = countdownText || '';
        setOpen(true);
    }

    function collectForms() {
        var forms = Array.prototype.slice.call(document.querySelectorAll('form'));
        return forms.filter(function (form) {
            if (form.getAttribute('data-no-autosave') === '1') {
                return false;
            }
            var method = (form.getAttribute('method') || 'get').toLowerCase();
            if (method !== 'post') {
                return false;
            }
            var action = (form.getAttribute('action') || '').toLowerCase();
            if (/login\.php|logout\.php|heartbeat\.php|forced_logout\.php|export\.php/.test(action)) {
                return false;
            }
            if (form.querySelector('[name="password"], [name="old_password"], [name="smtp_pass"]')) {
                return false;
            }
            return !!(
                form.querySelector('[name="save_action"]') ||
                form.querySelector('[data-save-action]') ||
                form.querySelector('.form-actions')
            );
        });
    }

    function saveForm(form) {
        Array.prototype.forEach.call(form.querySelectorAll('[name="save_action"]'), function (el) {
            el.value = 'save';
        });
        if (!form.querySelector('[name="save_action"]')) {
            var hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'save_action';
            hidden.value = 'save';
            form.appendChild(hidden);
        }
        var fd = new FormData(form);
        fd.set('save_action', 'save');
        var url = form.getAttribute('action') || window.location.href;
        var ctrl = typeof AbortController === 'function' ? new AbortController() : null;
        var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, 8000) : null;
        return fetch(url, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            redirect: 'follow',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CRM-Autosave': '1'
            },
            signal: ctrl ? ctrl.signal : undefined
        }).then(function () {
            if (timer) clearTimeout(timer);
        }).catch(function () {
            if (timer) clearTimeout(timer);
        });
    }

    function autoSaveAll() {
        if (saving) {
            return Promise.resolve();
        }
        saving = true;
        if (statusEl) {
            statusEl.textContent = 'Offene Formulare werden gespeichert …';
        }
        var jobs = collectForms().map(saveForm);
        if (!jobs.length) {
            if (statusEl) {
                statusEl.textContent = 'Keine offenen Formulare zum Speichern.';
            }
            return Promise.resolve();
        }
        return Promise.all(jobs).then(function () {
            if (statusEl) {
                statusEl.textContent = 'Speichern abgeschlossen.';
            }
        });
    }

    function redirectLogout() {
        window.location.href = cfg.logout || '../../login.php?forced=1';
    }

    function startForceLogout(event) {
        var id = parseInt(event.id, 10) || 0;
        if (id && id === handledLogoutId) {
            return;
        }
        handledLogoutId = id;
        if (logoutTimer) {
            clearInterval(logoutTimer);
        }

        var left = typeof event.seconds_left === 'number' ? event.seconds_left : 10;
        if (event.due || left <= 0) {
            show(
                'Abmeldung',
                'Sie werden jetzt abgemeldet.',
                '',
                ''
            );
            redirectLogout();
            return;
        }

        show(
            'Abmeldung in Kürze',
            'Sie werden in ' + left + ' Sekunden abgemeldet. Ihre Daten werden gespeichert.',
            '',
            String(left)
        );
        autoSaveAll();

        logoutTimer = setInterval(function () {
            left -= 1;
            if (countEl) {
                countEl.textContent = left > 0 ? String(left) : '0';
            }
            if (titleEl && left > 0) {
                titleEl.textContent = 'Abmeldung in Kürze';
            }
            if (msgEl && left > 0) {
                msgEl.textContent = 'Sie werden in ' + left + ' Sekunden abgemeldet. Ihre Daten werden gespeichert.';
            }
            if (left <= 0) {
                clearInterval(logoutTimer);
                redirectLogout();
            }
        }, 1000);
    }

    function applyMaintenance(m) {
        if (!m || !m.active) {
            if (locked && !handledLogoutId) {
                locked = false;
                setOpen(false);
            }
            return;
        }
        locked = true;
        var extra = '';
        if (m.starts_at || m.ends_at) {
            extra = 'Zeitraum: ' + (m.starts_at || '') + ' – ' + (m.ends_at || '');
        }
        show(
            'Wartungsfenster',
            m.message || 'Das System ist vorübergehend gesperrt. Zugang haben Administratoren und der Masteruser.',
            extra,
            ''
        );
        if (statusEl) {
            statusEl.textContent = 'Sie können das CRM derzeit nicht weiter bedienen.';
        }
    }

    function poll() {
        fetch(cfg.heartbeat, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            cache: 'no-store'
        }).then(function (res) {
            return res.json().then(function (data) {
                return { res: res, data: data || {} };
            }).catch(function () {
                return { res: res, data: {} };
            });
        }).then(function (pack) {
            var data = pack.data;
            if (data.csrf) {
                cfg.csrf = data.csrf;
            }
            if (pack.res.status === 401 || data.logout) {
                redirectLogout();
                return;
            }
            if (!data.ok) {
                return;
            }
            if (data.update_notice) {
                showUpdateNotice(data.update_notice);
            } else {
                hideUpdateNotice();
            }
            if (cfg.isMaster) {
                return;
            }
            if (data.force_save_logout) {
                startForceLogout(data.force_save_logout);
                return;
            }
            if (handledLogoutId) {
                handledLogoutId = 0;
                if (logoutTimer) {
                    clearInterval(logoutTimer);
                    logoutTimer = null;
                }
                if (!data.maintenance || !data.maintenance.active) {
                    setOpen(false);
                }
            }
            applyMaintenance(data.maintenance);
        }).catch(function () {
            // nächster Tick
        });
    }

    function escapeHtml(s) {
        return String(s || '').replace(/[&<>"']/g, function (ch) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
        });
    }

    function showUpdateNotice(notice) {
        var el = document.getElementById('md-update-notice');
        if (!el || !notice) {
            return;
        }
        var header = document.querySelector('.main-header');
        if (header && header.parentNode && el.parentNode) {
            if (el.previousElementSibling !== header) {
                header.parentNode.insertBefore(el, header.nextSibling);
            }
        }
        var phpBanner = document.querySelector('.updateinfo-banner:not(#md-update-notice)');
        if (phpBanner) {
            el.hidden = true;
            return;
        }
        var text = el.querySelector('.md-update-notice__text');
        var href = cfg.updateUrl || '';
        if (text) {
            var changelog = notice.changelog ? ' ' + escapeHtml(notice.changelog) : '';
            text.innerHTML = '<strong>Benachrichtigung:</strong> Ein Systemupdate ist verfügbar. Installiert: <code>'
                + escapeHtml(notice.current) + '</code> · Ziel: <code>' + escapeHtml(notice.target)
                + '</code>.' + changelog
                + ' <a href="' + escapeHtml(href) + '">Zu den Updates</a>';
        }
        el.hidden = false;
        el.setAttribute('aria-hidden', 'false');
    }

    function hideUpdateNotice() {
        var el = document.getElementById('md-update-notice');
        if (!el) {
            return;
        }
        el.hidden = true;
        el.setAttribute('aria-hidden', 'true');
    }

    function looksSecret(text) {
        return /password|passwd|passwort|smtp_pass|token|secret|cookie|authorization|bearer|api[_-]?key/i.test(text || '');
    }

    function clientScreen() {
        try {
            var w = window.screen && screen.width ? screen.width : 0;
            var h = window.screen && screen.height ? screen.height : 0;
            var dpr = window.devicePixelRatio || 1;
            if (!w || !h) {
                return '';
            }
            return w + '×' + h + '@' + (Math.round(dpr * 100) / 100);
        } catch (e) {
            return '';
        }
    }

    function reportClientError(message, source, line, stack) {
        if (!cfg.clientError) {
            return;
        }
        message = String(message || 'Client-Fehler');
        if (looksSecret(message) || looksSecret(stack || '')) {
            return;
        }
        var now = Date.now();
        if (clientErrCount >= 5) {
            return;
        }
        if (message === lastClientMsg && (now - lastClientAt) < 10000) {
            return;
        }
        lastClientMsg = message;
        lastClientAt = now;
        clientErrCount += 1;
        var body = {
            csrf: cfg.csrf || '',
            message: message.slice(0, 500),
            file: source ? String(source).slice(0, 255) : '',
            line: line || 0,
            stack: stack ? String(stack).slice(0, 1500) : '',
            screen: clientScreen()
        };
        try {
            fetch(cfg.clientError, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CRM-CSRF': body.csrf
                },
                body: JSON.stringify(body)
            }).catch(function () {});
        } catch (e) {}
    }

    if (cfg.initial && !cfg.isMaster) {
        if (cfg.initial.force_save_logout) {
            startForceLogout(cfg.initial.force_save_logout);
        } else if (cfg.initial.maintenance && cfg.initial.maintenance.active) {
            applyMaintenance(cfg.initial.maintenance);
        }
    }

    window.onerror = function (message, source, lineno, colno, error) {
        var stack = error && error.stack ? error.stack : '';
        reportClientError(message, source, lineno, stack);
        return false;
    };
    if (window.addEventListener) {
        window.addEventListener('unhandledrejection', function (ev) {
            var reason = ev && ev.reason;
            var msg = reason && reason.message ? reason.message : String(reason || 'unhandledrejection');
            var stack = reason && reason.stack ? reason.stack : '';
            reportClientError(msg, '', 0, stack);
        });
    }

    setInterval(poll, intervalMs);
    setTimeout(poll, 800);

    var dismissBtn = document.getElementById('md-update-notice-dismiss');
    if (dismissBtn) {
        dismissBtn.addEventListener('click', function () {
            var loc = window.location;
            var sep = loc.search.indexOf('?') >= 0 ? '&' : '?';
            window.location.href = loc.pathname + loc.search + sep + 'dismiss_updateinfo=1';
        });
    }
})();
