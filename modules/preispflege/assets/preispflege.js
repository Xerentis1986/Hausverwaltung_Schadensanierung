(function () {
    'use strict';

    function money(n) {
        var v = Number(n || 0);
        return v.toLocaleString('de-AT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function isPromoForm() {
        var form = document.getElementById('preispflege-promo-form')
            || document.querySelector('[data-pp-mode="promotion"]');
        return !!form;
    }

    function syncActionHints() {
        var typeEl = document.querySelector('[data-pp-action-type]');
        var dirWrap = document.getElementById('pp-direction-wrap');
        var hint = document.getElementById('pp-value-hint');
        if (!typeEl) return;
        var type = typeEl.value;
        if (dirWrap) {
            dirWrap.hidden = type === 'vk_from_ek' || type === 'fixed_vk';
        }
        if (hint) {
            if (type === 'vk_from_ek') {
                hint.textContent = 'Marge in % auf EK (VK = EK × (1 + Marge/100))';
            } else if (type === 'fixed_vk') {
                hint.textContent = 'Fester Aktions-Verkaufspreis in Euro';
            } else if (type.indexOf('percent_') === 0) {
                hint.textContent = 'Prozentwert (Auf- oder Abschlag)';
            } else {
                hint.textContent = 'Betrag in Euro (Auf- oder Abschlag)';
            }
        }
    }

    function renderPermanentPreview(data) {
        var panel = document.getElementById('pp-preview-panel');
        var summaryEl = document.getElementById('pp-preview-summary');
        var tbody = document.querySelector('#pp-preview-table tbody');
        if (!panel || !summaryEl || !tbody) return;

        var s = data.summary || {};
        var html = '<strong>' + (s.affected || 0) + '</strong> anpassbar';
        html += ' · ' + (s.unchanged || 0) + ' unverändert';
        if (s.skipped_trial) {
            html += ' · <strong>' + s.skipped_trial + '</strong> Test-gesperrt';
        }
        html += '<br>Δ EK: <strong>' + money(s.sum_ek_diff) + ' €</strong>';
        html += ' · Δ VK: <strong>' + money(s.sum_vk_diff) + ' €</strong>';
        if (data.lines_truncated) {
            html += '<br><span class="hint">Anzeige begrenzt auf 200 von ' + (data.lines_total || 0) + ' Zeilen – nach Speichern vollständig sichtbar.</span>';
        }
        if (s.trial_limited) {
            html += '<br><span class="hint">Testlimit: erste ' + (s.trial_limit || 200) + ' Artikel (niedrigste IDs).</span>';
        }
        summaryEl.innerHTML = html;

        tbody.innerHTML = '';
        (data.lines || []).forEach(function (line) {
            var tr = document.createElement('tr');
            if (line.skipped_trial) tr.className = 'is-skipped';
            var note = line.skipped_trial ? 'Test gesperrt' : (line.changed ? 'Änderung' : 'unverändert');
            tr.innerHTML =
                '<td>' + escapeHtml(line.article_number || '') + '</td>' +
                '<td>' + escapeHtml(line.article_name || '') + '</td>' +
                '<td>' + money(line.old_purchase_price) + '</td>' +
                '<td>' + money(line.new_purchase_price) + '</td>' +
                '<td>' + money(line.old_selling_price) + '</td>' +
                '<td>' + money(line.new_selling_price) + '</td>' +
                '<td>' + escapeHtml(note) + '</td>';
            tbody.appendChild(tr);
        });

        panel.hidden = false;
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function renderPromoPreview(data) {
        var panel = document.getElementById('pp-preview-panel');
        var summaryEl = document.getElementById('pp-preview-summary');
        var tbody = document.querySelector('#pp-preview-table tbody');
        if (!panel || !summaryEl || !tbody) return;

        var s = data.summary || {};
        var html = '<strong>' + (s.affected || 0) + '</strong> anpassbar';
        html += ' · ' + (s.unchanged || 0) + ' unverändert';
        if (s.skipped_trial) {
            html += ' · <strong>' + s.skipped_trial + '</strong> Test-gesperrt';
        }
        if (s.skipped_overlap) {
            html += ' · <strong>' + s.skipped_overlap + '</strong> in anderer Aktion';
        }
        html += '<br>Δ VK: <strong>' + money(s.sum_vk_diff) + ' €</strong>';
        if (s.valid_from && s.valid_to) {
            html += '<br>Zeitraum: <strong>' + escapeHtml(s.valid_from) + '</strong> – <strong>' + escapeHtml(s.valid_to) + '</strong>';
        }
        if (data.lines_truncated) {
            html += '<br><span class="hint">Anzeige begrenzt auf 200 von ' + (data.lines_total || 0) + ' Zeilen.</span>';
        }
        if (s.trial_limited) {
            html += '<br><span class="hint">Testlimit: erste ' + (s.trial_limit || 200) + ' Artikel.</span>';
        }
        summaryEl.innerHTML = html;

        tbody.innerHTML = '';
        (data.lines || []).forEach(function (line) {
            var tr = document.createElement('tr');
            if (line.skipped_trial || line.skipped_overlap) tr.className = 'is-skipped';
            var note = 'unverändert';
            if (line.skipped_trial) note = 'Test gesperrt';
            else if (line.skipped_overlap) note = 'Andere Aktion aktiv';
            else if (line.changed) note = 'Aktionspreis';
            tr.innerHTML =
                '<td>' + escapeHtml(line.article_number || '') + '</td>' +
                '<td>' + escapeHtml(line.article_name || '') + '</td>' +
                '<td>' + money(line.base_selling_price) + '</td>' +
                '<td>' + money(line.promo_selling_price) + '</td>' +
                '<td>' + escapeHtml(note) + '</td>';
            tbody.appendChild(tr);
        });

        panel.hidden = false;
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function runPreview() {
        var form = document.getElementById('preispflege-promo-form')
            || document.getElementById('preispflege-form');
        var btn = document.getElementById('pp-preview-btn');
        if (!form || !btn) return;

        var promo = isPromoForm();
        var fd = new FormData(form);
        fd.set('action', promo ? 'preview_promotion' : 'preview');
        btn.disabled = true;
        btn.textContent = 'Berechne…';

        fetch('preispflege_api.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.success) {
                    alert((data && data.message) || 'Vorschau fehlgeschlagen.');
                    return;
                }
                if (promo || data.mode === 'promotion') {
                    renderPromoPreview(data);
                } else {
                    renderPermanentPreview(data);
                }
            })
            .catch(function () {
                alert('Netzwerkfehler bei der Vorschau.');
            })
            .finally(function () {
                btn.disabled = false;
                btn.textContent = 'Vorschau berechnen';
            });
    }

    document.addEventListener('DOMContentLoaded', function () {
        syncActionHints();
        var typeEl = document.querySelector('[data-pp-action-type]');
        if (typeEl) {
            typeEl.addEventListener('change', syncActionHints);
        }
        var previewBtn = document.getElementById('pp-preview-btn');
        if (previewBtn) {
            previewBtn.addEventListener('click', runPreview);
        }
    });
})();
