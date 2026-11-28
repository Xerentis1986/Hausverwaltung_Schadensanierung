(function () {
    'use strict';

    function fmtQty(n) {
        var v = Number(n);
        if (!isFinite(v)) return '–';
        if (Math.abs(v - Math.round(v)) < 0.00001) return String(Math.round(v));
        return v.toLocaleString('de-AT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    /* Teilinventur-Filter ein-/ausblenden */
    function initTypeToggle() {
        var radios = document.querySelectorAll('[data-inventur-type]');
        var box = document.getElementById('inventur-partial-filters');
        if (!radios.length || !box) return;
        function sync() {
            var partial = false;
            radios.forEach(function (r) {
                if (r.checked && r.value === 'partial') partial = true;
            });
            box.setAttribute('data-disabled', partial ? '0' : '1');
        }
        radios.forEach(function (r) { r.addEventListener('change', sync); });
        sync();
    }

    /* Manuelle Zählung in der Liste */
    function initCountForms() {
        document.querySelectorAll('.inventur-count-form').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var lineId = form.getAttribute('data-line-id');
                var input = form.querySelector('input[name="qty"]');
                var qty = input ? parseFloat(String(input.value).replace(',', '.')) : NaN;
                if (!isFinite(qty) || qty < 0) {
                    alert('Bitte eine gültige Menge eingeben.');
                    return;
                }
                var body = new FormData();
                body.append('action', 'count');
                body.append('line_id', lineId);
                body.append('qty', String(qty));
                body.append('mode', 'set');
                fetch('inventur_api.php', { method: 'POST', body: body, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data || !data.success) {
                            alert((data && data.message) || 'Speichern fehlgeschlagen.');
                            return;
                        }
                        var row = form.closest('tr');
                        if (!row || !data.line) return;
                        var expected = parseFloat(data.line.expected_qty || 0);
                        var counted = parseFloat(data.line.counted_qty || 0);
                        var diff = counted - expected;
                        var ist = row.querySelector('.inventur-ist');
                        var diffEl = row.querySelector('.inventur-diff');
                        if (ist) ist.textContent = fmtQty(counted);
                        if (diffEl) diffEl.textContent = (diff > 0 ? '+' : '') + fmtQty(diff);
                        row.classList.remove('inventur-row--diff', 'inventur-row--ok');
                        row.classList.add(Math.abs(diff) > 0.0001 ? 'inventur-row--diff' : 'inventur-row--ok');
                    })
                    .catch(function () { alert('Netzwerkfehler beim Speichern.'); });
            });
        });
    }

    /* Scan-Seite */
    function initScanPage() {
        var form = document.getElementById('inventur-scan-form');
        if (!form) return;

        var codeInput = document.getElementById('scan-code');
        var feedback = document.getElementById('scan-feedback');
        var log = document.getElementById('scan-log');
        var progressFill = document.getElementById('scan-progress-fill');
        var progressText = document.getElementById('scan-progress-text');

        function setFeedback(ok, msg) {
            if (!feedback) return;
            feedback.className = 'inventur-scan-feedback ' + (ok ? 'is-ok' : 'is-error');
            feedback.textContent = msg;
        }

        function refreshProgress() {
            var sid = window.INVENTUR_SESSION_ID;
            if (!sid) return;
            fetch('inventur_api.php?action=progress&session_id=' + encodeURIComponent(sid), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data || !data.progress) return;
                    var p = data.progress;
                    if (progressFill) progressFill.style.width = (p.progress || 0) + '%';
                    if (progressText) {
                        progressText.textContent = p.counted + ' / ' + p.total + ' gezählt · '
                            + p.open + ' offen · ' + p.with_diff + ' Differenzen';
                    }
                })
                .catch(function () {});
        }

        function submitScan() {
            var body = new FormData(form);
            body.append('action', 'scan');
            fetch('inventur_api.php', { method: 'POST', body: body, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data || !data.success) {
                        setFeedback(false, (data && data.message) || 'Scan fehlgeschlagen.');
                        if (codeInput) {
                            codeInput.select();
                        }
                        return;
                    }
                    var line = data.line || {};
                    var msg = (line.article_number || '') + ' · ' + (line.article_name || '')
                        + ' → Ist ' + fmtQty(line.counted_qty)
                        + ' (Soll ' + fmtQty(line.expected_qty) + ')';
                    setFeedback(true, msg);
                    if (log) {
                        var li = document.createElement('li');
                        li.textContent = new Date().toLocaleTimeString('de-AT') + ' – ' + msg;
                        log.insertBefore(li, log.firstChild);
                    }
                    if (codeInput) {
                        codeInput.value = '';
                        codeInput.focus();
                    }
                    refreshProgress();
                })
                .catch(function () { setFeedback(false, 'Netzwerkfehler.'); });
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            submitScan();
        });

        /* Kamera-Scanner (wie Lager-Scan) */
        var startBtn = document.getElementById('start-camera-scan');
        var wrap = document.getElementById('scanner-wrap');
        var video = document.getElementById('scanner-video');
        var hint = document.getElementById('scanner-hint');
        var imageInput = document.getElementById('barcode-image-input');
        var imagePreview = document.getElementById('image-scan-preview');
        if (!startBtn || !wrap || !video || !codeInput) return;

        var stream = null;
        var timer = null;
        var detector = null;
        var zxingReader = null;

        function stopScanner() {
            if (timer) { clearInterval(timer); timer = null; }
            if (zxingReader) {
                try { zxingReader.reset(); } catch (e) {}
                zxingReader = null;
            }
            if (stream) {
                stream.getTracks().forEach(function (t) { t.stop(); });
                stream = null;
            }
            wrap.style.display = 'none';
            startBtn.textContent = '📷 Kamerascanner starten';
        }

        async function startScanner() {
            try {
                if (stream) {
                    await stopScanner();
                    return;
                }
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                    throw new Error('Kamera nicht verfügbar (HTTPS erforderlich).');
                }
                stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' } },
                    audio: false
                });
                video.srcObject = stream;
                wrap.style.display = 'block';
                startBtn.textContent = '⏹ Scanner stoppen';

                if ('BarcodeDetector' in window) {
                    detector = new BarcodeDetector({
                        formats: ['code_128', 'ean_13', 'ean_8', 'code_39', 'codabar', 'upc_a', 'upc_e']
                    });
                    timer = setInterval(async function () {
                        if (!video.videoWidth) return;
                        try {
                            var barcodes = await detector.detect(video);
                            if (barcodes && barcodes.length && barcodes[0].rawValue) {
                                codeInput.value = String(barcodes[0].rawValue).trim();
                                if (hint) hint.textContent = 'Barcode erkannt.';
                                await stopScanner();
                                submitScan();
                            }
                        } catch (e) {}
                    }, 350);
                } else if (window.ZXing && window.ZXing.BrowserMultiFormatReader) {
                    if (hint) hint.textContent = 'Suche Barcode (ZXing)…';
                    zxingReader = new window.ZXing.BrowserMultiFormatReader();
                    zxingReader.decodeFromVideoDevice(null, video, function (result) {
                        if (result && result.text) {
                            codeInput.value = String(result.text).trim();
                            if (hint) hint.textContent = 'Barcode erkannt.';
                            stopScanner();
                            submitScan();
                        }
                    });
                } else if (hint) {
                    hint.textContent = 'Scanner-Bibliothek nicht geladen – Hardware-Scanner nutzen.';
                }
            } catch (e) {
                if (hint) hint.textContent = 'Kamera konnte nicht gestartet werden.';
                await stopScanner();
            }
        }

        startBtn.addEventListener('click', startScanner);
        window.addEventListener('beforeunload', stopScanner);

        if (imageInput && imagePreview) {
            imageInput.addEventListener('change', async function (e) {
                var file = e.target.files && e.target.files[0] ? e.target.files[0] : null;
                if (!file) return;
                try {
                    var objectUrl = URL.createObjectURL(file);
                    imagePreview.src = objectUrl;
                    imagePreview.style.display = 'block';
                    var img = new Image();
                    img.src = objectUrl;
                    await new Promise(function (resolve, reject) {
                        img.onload = resolve;
                        img.onerror = reject;
                    });
                    if (!window.ZXing || !window.ZXing.BrowserMultiFormatReader) {
                        throw new Error('ZXing nicht verfügbar.');
                    }
                    var reader = new window.ZXing.BrowserMultiFormatReader();
                    var result = await reader.decodeFromImageElement(img);
                    if (!result || !result.text) throw new Error('Kein Barcode gefunden.');
                    codeInput.value = String(result.text).trim();
                    URL.revokeObjectURL(objectUrl);
                    submitScan();
                } catch (err) {
                    setFeedback(false, 'Foto-Scan fehlgeschlagen.');
                }
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        initTypeToggle();
        initCountForms();
        initScanPage();
    });
})();
