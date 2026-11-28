/**
 * Helix – Floating Chat + Sessions + Voice + Presets
 * Version: 20260917wave3
 */
(function () {
    'use strict';

    var root = document.getElementById('helix-root');
    if (!root) return;

    var apiUrl = root.getAttribute('data-api') || '';
    var rootPath = root.getAttribute('data-root') || '';
    var licenseUrl = rootPath + (root.getAttribute('data-license') || 'modules/assistant/license.php');
    var settingsUrl = rootPath + (root.getAttribute('data-settings') || 'modules/settings/index.php?tab=assistant');
    var isLicensed = root.getAttribute('data-licensed') === '1';
    var isEnabled = root.getAttribute('data-enabled') === '1';
    var canChat = isLicensed && isEnabled;
    var llmConfigured = root.getAttribute('data-llm') === '1';

    var fab = document.getElementById('helix-fab');
    var panel = document.getElementById('helix-panel');
    var closeBtn = document.getElementById('helix-close');
    var messagesEl = document.getElementById('helix-messages');
    var inputEl = document.getElementById('helix-input');
    var sendBtn = document.getElementById('helix-send');
    var micBtn = document.getElementById('helix-mic');
    var modeEl = document.getElementById('helix-mode');
    var sessionsToggle = document.getElementById('helix-sessions-toggle');
    var newSessionBtn = document.getElementById('helix-new-session');
    var sessionsPanel = document.getElementById('helix-sessions');
    var sessionsList = document.getElementById('helix-sessions-list');
    var sessionLabel = document.getElementById('helix-session-label');
    var presetsWrap = document.getElementById('helix-presets');
    var presetsChips = document.getElementById('helix-presets-chips');
    var activePresetHint = document.getElementById('helix-active-preset-hint');

    var history = [];
    var pendingToken = null;
    var recognition = null;
    var recording = false;
    var statusLoaded = false;
    var chatMode = llmConfigured ? 'llm' : 'rules';
    var sessionId = null;
    var sessionsReady = true;
    var presets = [];
    var activePresetId = null;
    var STORAGE_KEY = 'helix_session_id';

    try {
        var stored = parseInt(localStorage.getItem(STORAGE_KEY) || '0', 10);
        if (stored > 0) sessionId = stored;
    } catch (e) { /* ignore */ }

    if (!fab) return;

    function todayVienna() {
        try {
            return new Date().toLocaleDateString('en-CA', { timeZone: 'Europe/Vienna' });
        } catch (e) {
            var d = new Date();
            var m = String(d.getMonth() + 1);
            var day = String(d.getDate());
            return d.getFullYear() + '-' + (m.length < 2 ? '0' + m : m) + '-' + (day.length < 2 ? '0' + day : day);
        }
    }

    function hideGreeting(markToday, instant) {
        var greet = document.getElementById('helix-greet');
        if (markToday) {
            try { localStorage.setItem('helix_greet_snooze', todayVienna()); } catch (e2) { /* ignore */ }
        }
        root.classList.remove('is-greeting');
        if (fab) fab.classList.remove('is-greeting');
        if (!greet || greet.hidden) return;
        greet.style.pointerEvents = 'none';
        if (instant) {
            greet.hidden = true;
            return;
        }
        greet.classList.add('is-hiding');
        window.setTimeout(function () {
            greet.hidden = true;
        }, 280);
    }

    function openPanel() {
        hideGreeting(false, true);
        if (!panel) {
            window.location.href = isLicensed ? settingsUrl : licenseUrl;
            return;
        }
        panel.classList.add('is-open');
        if (canChat && !statusLoaded) {
            statusLoaded = true;
            loadStatus();
            loadSessions();
            if (sessionId) {
                loadSession(sessionId, true);
            } else if (messagesEl && messagesEl.children.length === 0) {
                showWelcome();
            }
        } else if (canChat && messagesEl && messagesEl.children.length === 0) {
            showWelcome();
        }
        if (inputEl) inputEl.focus();
    }

    function showWelcome() {
        addBot(
            'Hallo, ich bin Helix – Ihr ERP-Agent.\n\n'
            + 'Beispiel: „Finde Kunde Müller, schlage Pool-Artikel vor und erstelle ein Angebot.“\n'
            + 'Nutzen Sie Vordefinierungen (Chips oben) für Standardaufgaben – oder tippen Sie Keywords wie „Offene Posten“.',
            { skipHistory: true }
        );
    }

    function setActivePreset(id, name) {
        activePresetId = id || null;
        if (presetsChips) {
            var chips = presetsChips.querySelectorAll('.asst-preset-chip');
            chips.forEach(function (c) {
                var cid = parseInt(c.getAttribute('data-id') || '0', 10);
                if (activePresetId && cid === Number(activePresetId)) c.classList.add('is-active');
                else c.classList.remove('is-active');
            });
        }
        if (activePresetHint) {
            if (activePresetId && name) {
                activePresetHint.textContent = 'Vordefinition aktiv: ' + String(name).slice(0, 48);
            } else {
                activePresetHint.textContent = 'Sessions · Vordefinierungen · ERP-Wissen · Bestätigung vor Anlegen';
            }
        }
    }

    function renderPresets(items) {
        presets = Array.isArray(items) ? items : [];
        if (!presetsWrap || !presetsChips) return;
        presetsChips.innerHTML = '';
        if (!presets.length) {
            presetsWrap.hidden = true;
            return;
        }
        presetsWrap.hidden = false;
        presets.forEach(function (p) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'asst-preset-chip' + (activePresetId && Number(p.id) === Number(activePresetId) ? ' is-active' : '');
            btn.setAttribute('data-id', String(p.id || ''));
            btn.title = (p.description || p.name || '') + (p.interview
                ? '\nKlick: Interview starten'
                : '\nKlick: Prompt einfügen · Doppelklick: sofort starten');
            var cat = document.createElement('span');
            cat.className = 'asst-preset-cat';
            cat.textContent = (p.category_label || p.category || '') + ' ·';
            btn.appendChild(cat);
            btn.appendChild(document.createTextNode(p.name || ('#' + p.id)));
            btn.addEventListener('click', function () {
                applyPresetToInput(p, false);
            });
            btn.addEventListener('dblclick', function (e) {
                e.preventDefault();
                applyPresetToInput(p, true);
            });
            presetsChips.appendChild(btn);
        });
    }

    function applyPresetToInput(p, startNow) {
        if (!p) return;
        setActivePreset(p.id, p.name);
        var text = (p.start_text || p.name || '').trim();
        if (p.interview) {
            sendMessage(text, p.id);
            return;
        }
        if (inputEl) {
            inputEl.value = text;
            inputEl.focus();
        }
        if (startNow && text) {
            sendMessage(text, p.id);
        }
    }

    function closePanel() {
        if (!panel) return;
        panel.classList.remove('is-open');
        stopMic();
        if (sessionsPanel) sessionsPanel.hidden = true;
    }

    function togglePanel() {
        if (!panel) {
            window.location.href = licenseUrl;
            return;
        }
        if (panel.classList.contains('is-open')) closePanel();
        else openPanel();
    }

    function goLicense() {
        window.location.href = licenseUrl;
    }

    function absUrl(rel) {
        if (!rel) return '#';
        if (/^https?:\/\//i.test(rel)) return rel;
        return rootPath + rel.replace(/^\//, '');
    }

    function setModeBadge(mode) {
        chatMode = mode === 'llm' ? 'llm' : 'rules';
        llmConfigured = chatMode === 'llm';
        if (!modeEl) return;
        modeEl.textContent = chatMode === 'llm' ? 'KI aktiv' : 'Regelmodus';
        modeEl.className = 'asst-mode' + (chatMode === 'llm' ? ' asst-mode--llm' : ' asst-mode--rules');
        modeEl.hidden = false;
    }

    // Server-seitiger Capability-Stand sofort sichtbar (nicht erst nach Status/Chat)
    if (modeEl && canChat) {
        setModeBadge(llmConfigured ? 'llm' : 'rules');
    }

    /**
     * Header-Badge = Capability (Key gespeichert), nicht der Parser-Pfad der letzten Antwort.
     * Prefer: llm_configured / chat_mode; mode nur als Fallback (seit 28401 ebenfalls Capability).
     */
    function applyCapabilityFromResponse(d) {
        if (!d || typeof d !== 'object') return;
        if (typeof d.llm_configured === 'boolean') {
            setModeBadge(d.llm_configured ? 'llm' : 'rules');
            return;
        }
        if (d.chat_mode === 'llm' || d.chat_mode === 'rules') {
            setModeBadge(d.chat_mode);
            return;
        }
        if (d.mode === 'llm' || d.mode === 'rules') {
            setModeBadge(d.mode);
        }
    }

    function modeLabel(source, mode) {
        var src = source ? String(source) : '';
        // Nachrichten-Badge: Antwort-Pfad (source), nicht Header-Capability
        if (src.indexOf('llm') === 0 || src === 'general_chat') {
            return src === 'llm_error' ? 'KI-Fehler' : 'KI';
        }
        if (mode === 'llm' && (!src || src === 'llm')) return 'KI';
        return 'Regel';
    }

    function setSessionMeta(id, title) {
        sessionId = id || null;
        try {
            if (sessionId) localStorage.setItem(STORAGE_KEY, String(sessionId));
            else localStorage.removeItem(STORAGE_KEY);
        } catch (e) { /* ignore */ }
        if (sessionLabel) {
            sessionLabel.textContent = title
                ? ('Session · ' + String(title).slice(0, 36))
                : (sessionId ? ('Session #' + sessionId) : 'ERP-Agent · neue Session');
        }
    }

    function clearMessages() {
        if (messagesEl) messagesEl.innerHTML = '';
        history = [];
        pendingToken = null;
    }

    function resetPresetUi() {
        setActivePreset(null, null);
    }

    function addBot(text, opts) {
        if (!messagesEl) return;
        opts = opts || {};
        var div = document.createElement('div');
        div.className = 'asst-msg bot';
        if (opts.source || opts.mode) {
            var badge = document.createElement('span');
            badge.className = 'asst-src';
            badge.textContent = modeLabel(opts.source, opts.mode);
            div.appendChild(badge);
        }
        var body = document.createElement('div');
        body.className = 'asst-msg-body';
        body.textContent = text || '';
        div.appendChild(body);
        if (opts.learningNote) {
            var learn = document.createElement('span');
            learn.className = 'asst-learn';
            learn.textContent = opts.learningNote;
            div.appendChild(learn);
        }
        if (opts.links && opts.links.length) {
            var links = document.createElement('div');
            links.style.marginTop = '6px';
            opts.links.forEach(function (l) {
                var a = document.createElement('a');
                a.href = absUrl(l.url);
                a.textContent = l.label || 'Öffnen';
                a.style.display = 'inline-block';
                a.style.marginRight = '10px';
                links.appendChild(a);
            });
            div.appendChild(links);
        }
        if (opts.confirmToken) {
            pendingToken = opts.confirmToken;
            var row = document.createElement('div');
            row.className = 'asst-confirm';
            var ok = document.createElement('button');
            ok.className = 'asst-btn-ok';
            ok.type = 'button';
            ok.textContent = opts.confirmLabel || 'Bestätigen';
            ok.addEventListener('click', function () { confirmAction(opts.confirmToken); });
            var cancel = document.createElement('button');
            cancel.className = 'asst-btn-cancel';
            cancel.type = 'button';
            cancel.textContent = 'Abbrechen';
            cancel.addEventListener('click', function () { cancelAction(opts.confirmToken); });
            row.appendChild(ok);
            row.appendChild(cancel);
            div.appendChild(row);
        }
        messagesEl.appendChild(div);
        messagesEl.scrollTop = messagesEl.scrollHeight;
        if (!opts.skipHistory) {
            history.push({ role: 'assistant', content: text || '' });
            if (history.length > 40) history = history.slice(-40);
        }
    }

    function addUser(text, opts) {
        if (!messagesEl) return;
        opts = opts || {};
        var div = document.createElement('div');
        div.className = 'asst-msg user';
        div.textContent = text;
        messagesEl.appendChild(div);
        messagesEl.scrollTop = messagesEl.scrollHeight;
        if (!opts.skipHistory) {
            history.push({ role: 'user', content: text });
            if (history.length > 40) history = history.slice(-40);
        }
    }

    function loadStatus() {
        if (!apiUrl) return;
        fetch(apiUrl + '?action=status', { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                var cfg = d.config || {};
                var llmOn = !!(d.llm_configured || d.chat_mode === 'llm'
                    || cfg.has_llm || cfg.api_key_set);
                setModeBadge(llmOn ? 'llm' : 'rules');
                sessionsReady = d.sessions_ready !== false;
                if (Array.isArray(d.presets)) {
                    renderPresets(d.presets);
                }
                if (!d.licensed) {
                    fab.classList.add('is-locked');
                    isLicensed = false;
                    addBot('Helix ist noch nicht freigeschaltet (14-Tage-Test oder Lizenz).', {
                        links: [{ label: 'Lizenz / Test starten', url: 'modules/assistant/license.php' }],
                        skipHistory: true
                    });
                }
            })
            .catch(function () { /* ignore */ });
    }

    function loadSessions() {
        if (!apiUrl || !sessionsList) return;
        fetch(apiUrl + '?action=sessions_list', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: '{}'
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.success) return;
                renderSessions(d.sessions || []);
            })
            .catch(function () { /* ignore */ });
    }

    function renderSessions(items) {
        if (!sessionsList) return;
        sessionsList.innerHTML = '';
        if (!items.length) {
            var empty = document.createElement('li');
            empty.className = 'asst-sessions-empty';
            empty.textContent = 'Noch keine gespeicherten Sessions.';
            sessionsList.appendChild(empty);
            return;
        }
        items.forEach(function (s) {
            var li = document.createElement('li');
            li.className = 'asst-session-item' + (sessionId && Number(s.id) === Number(sessionId) ? ' is-active' : '');
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'asst-session-open';
            btn.textContent = s.title || ('Session #' + s.id);
            btn.addEventListener('click', function () {
                loadSession(s.id, false);
                if (sessionsPanel) sessionsPanel.hidden = true;
            });
            var del = document.createElement('button');
            del.type = 'button';
            del.className = 'asst-session-del';
            del.title = 'Löschen';
            del.textContent = '×';
            del.addEventListener('click', function (e) {
                e.stopPropagation();
                deleteSession(s.id);
            });
            li.appendChild(btn);
            li.appendChild(del);
            sessionsList.appendChild(li);
        });
    }

    function loadSession(id, softFail) {
        if (!id || !apiUrl) return;
        fetch(apiUrl + '?action=session_load', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ session_id: id })
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.success) {
                    if (!softFail) addBot(d.message || 'Session nicht ladbar.', { skipHistory: true });
                    else {
                        sessionId = null;
                        setSessionMeta(null, null);
                        if (messagesEl && messagesEl.children.length === 0) showWelcome();
                    }
                    return;
                }
                clearMessages();
                setSessionMeta(d.session && d.session.id, d.session && d.session.title);
                try {
                    var meta = d.session && d.session.meta_json
                        ? JSON.parse(d.session.meta_json)
                        : null;
                    if (meta && meta.active_preset_id) {
                        setActivePreset(meta.active_preset_id, meta.active_preset_name || null);
                    } else {
                        resetPresetUi();
                    }
                } catch (e) {
                    resetPresetUi();
                }
                var msgs = d.messages || [];
                if (!msgs.length) {
                    showWelcome();
                } else {
                    msgs.forEach(function (m) {
                        var role = m.role || 'assistant';
                        var content = m.content || '';
                        if (role === 'user') addUser(content, { skipHistory: false });
                        else if (role === 'assistant') addBot(content, { skipHistory: false });
                    });
                }
                loadSessions();
            })
            .catch(function () {
                if (!softFail) addBot('Session konnte nicht geladen werden.', { skipHistory: true });
            });
    }

    function createSession(thenFocus) {
        if (!apiUrl) return;
        fetch(apiUrl + '?action=session_create', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: '{}'
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                clearMessages();
                resetPresetUi();
                if (d.success && d.session) {
                    setSessionMeta(d.session.id, d.session.title);
                } else {
                    setSessionMeta(null, null);
                }
                showWelcome();
                loadSessions();
                if (thenFocus && inputEl) inputEl.focus();
            })
            .catch(function () {
                clearMessages();
                resetPresetUi();
                setSessionMeta(null, null);
                showWelcome();
            });
    }

    function deleteSession(id) {
        if (!apiUrl || !id) return;
        fetch(apiUrl + '?action=session_delete', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ session_id: id })
        })
            .then(function (r) { return r.json(); })
            .then(function () {
                if (Number(sessionId) === Number(id)) {
                    createSession(false);
                } else {
                    loadSessions();
                }
            });
    }

    function sendMessage(text, presetIdOverride) {
        if (!isLicensed) {
            goLicense();
            return;
        }
        if (!isEnabled) {
            window.location.href = settingsUrl;
            return;
        }
        text = (text || '').trim();
        if (!text || !sendBtn || !inputEl) return;
        addUser(text);
        inputEl.value = '';
        sendBtn.disabled = true;
        var payload = { message: text, history: history.slice(0, -1) };
        if (sessionId) payload.session_id = sessionId;
        var pid = presetIdOverride != null ? presetIdOverride : activePresetId;
        if (pid) payload.preset_id = Number(pid);
        fetch(apiUrl + '?action=chat', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(payload)
        })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, status: r.status, d: d }; }); })
            .then(function (res) {
                sendBtn.disabled = false;
                var d = res.d || {};
                if (d.session_id) {
                    setSessionMeta(d.session_id, d.session_title || null);
                    loadSessions();
                }
                if (d.active_preset_id) {
                    setActivePreset(d.active_preset_id, d.active_preset_name || null);
                }
                if (res.status === 402 || d.status === 'module_license_required' || d.type === 'license') {
                    addBot(d.message || 'Lizenz erforderlich.', {
                        links: [{ label: 'Zu Helix-Lizenz', url: 'modules/assistant/license.php' }]
                    });
                    return;
                }
                if (!d.success && d.message) {
                    applyCapabilityFromResponse(d);
                    addBot(d.message, { source: d.source, mode: d.mode });
                    return;
                }
                applyCapabilityFromResponse(d);
                var note = d.learning_note || '';
                if (d.type === 'confirm') {
                    addBot(d.message || 'Bestätigen?', {
                        confirmToken: d.confirm_token,
                        confirmLabel: d.confirm_label || 'Bestätigen',
                        learningNote: note || undefined,
                        source: d.source,
                        mode: d.mode
                    });
                    return;
                }
                addBot(d.message || 'Erledigt.', {
                    links: d.links || [],
                    learningNote: note || undefined,
                    source: d.source,
                    mode: d.mode
                });
            })
            .catch(function () {
                sendBtn.disabled = false;
                addBot('Verbindungsfehler – bitte erneut versuchen.');
            });
    }

    function confirmAction(token) {
        fetch(apiUrl + '?action=confirm', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ token: token, session_id: sessionId })
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                pendingToken = null;
                applyCapabilityFromResponse(d);
                if (d.session_id) setSessionMeta(d.session_id, d.session_title || null);
                addBot(d.message || (d.success ? 'Erledigt.' : 'Fehler.'), {
                    links: d.links || [],
                    source: d.source,
                    mode: d.mode
                });
            })
            .catch(function () { addBot('Bestätigung fehlgeschlagen.'); });
    }

    function cancelAction(token) {
        fetch(apiUrl + '?action=cancel', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ token: token, session_id: sessionId })
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                pendingToken = null;
                applyCapabilityFromResponse(d);
                addBot(d.message || 'Abgebrochen.', { source: d.source, mode: d.mode });
            });
    }

    function stopMic() {
        if (recognition && recording) {
            try { recognition.stop(); } catch (e) { /* ignore */ }
        }
        recording = false;
        if (micBtn) micBtn.classList.remove('is-recording');
    }

    function toggleMic() {
        if (!isLicensed) {
            goLicense();
            return;
        }
        if (!isEnabled) {
            window.location.href = settingsUrl;
            return;
        }
        var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) {
            addBot('Spracherkennung wird in diesem Browser nicht unterstützt (Chrome/Edge empfohlen).');
            return;
        }
        if (recording) {
            stopMic();
            return;
        }
        recognition = new SR();
        recognition.lang = 'de-DE';
        recognition.interimResults = false;
        recognition.maxAlternatives = 1;
        recognition.onresult = function (ev) {
            var t = (ev.results[0] && ev.results[0][0] && ev.results[0][0].transcript) || '';
            if (t && inputEl) {
                inputEl.value = (inputEl.value ? inputEl.value + ' ' : '') + t;
                sendMessage(inputEl.value);
            }
        };
        recognition.onerror = function () { stopMic(); };
        recognition.onend = function () { stopMic(); };
        recording = true;
        if (micBtn) micBtn.classList.add('is-recording');
        recognition.start();
    }

    fab.addEventListener('click', function (e) {
        if (!canChat || fab.classList.contains('is-locked')) {
            if (panel) {
                e.preventDefault();
                togglePanel();
                return;
            }
            return;
        }
        e.preventDefault();
        togglePanel();
    });

    if (closeBtn) closeBtn.addEventListener('click', closePanel);
    if (sendBtn) sendBtn.addEventListener('click', function () { sendMessage(inputEl ? inputEl.value : ''); });
    if (inputEl) {
        inputEl.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage(inputEl.value);
            }
        });
    }
    if (micBtn) micBtn.addEventListener('click', toggleMic);
    if (sessionsToggle && sessionsPanel) {
        sessionsToggle.addEventListener('click', function () {
            sessionsPanel.hidden = !sessionsPanel.hidden;
            if (!sessionsPanel.hidden) loadSessions();
        });
    }
    if (newSessionBtn) {
        newSessionBtn.addEventListener('click', function () {
            createSession(true);
            if (sessionsPanel) sessionsPanel.hidden = true;
        });
    }

    function initGreeting() {
        var greet = document.getElementById('helix-greet');
        if (!greet) return;
        if (root.getAttribute('data-show-greet') !== '1') return;
        try {
            if (localStorage.getItem('helix_greet_snooze') === todayVienna()) return;
        } catch (e) { /* private mode */ }

        var bubble = document.getElementById('helix-greet-bubble');
        var mascot = document.getElementById('helix-greet-mascot');
        var closeGreet = document.getElementById('helix-greet-close');
        var snooze = document.getElementById('helix-greet-snooze');

        function openFromGreet(e) {
            if (e) {
                e.preventDefault();
                e.stopPropagation();
            }
            if (fab && fab.tagName === 'A' && !canChat) {
                hideGreeting(false, true);
                window.location.href = fab.getAttribute('href') || licenseUrl;
                return;
            }
            openPanel();
        }

        if (bubble) bubble.addEventListener('click', openFromGreet);
        if (mascot) mascot.addEventListener('click', openFromGreet);
        if (closeGreet) {
            closeGreet.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                hideGreeting(false);
            });
        }
        if (snooze) {
            snooze.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                hideGreeting(true);
            });
        }

        root.classList.add('is-greeting');
        if (fab) fab.classList.add('is-greeting');
        greet.hidden = false;
    }

    initGreeting();
})();
