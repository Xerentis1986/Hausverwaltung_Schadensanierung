/**
 * Handschriftliche Projektnotizen: Canvas, Formen, optional OCR, PDF, Vollbild
 */
(function () {
    var root = document.getElementById('project-handwriting-root');
    if (!root) return;

    var projectId = root.getAttribute('data-project-id');
    var apiUrl = root.getAttribute('data-api') || 'handwriting_api.php';

    var canvas = document.getElementById('hw-canvas');
    if (!canvas) return;
    var ctx = canvas.getContext('2d');

    var LOGICAL_W = 1200;
    var LOGICAL_H = 800;

    var strokes = [];
    var currentId = null;
    var currentTitle = 'Notiz';
    var drawing = false;
    var tool = 'pen';
    var color = '#1a1a2e';
    var lineWidth = 3;
    var currentPath = null;
    var shapeStart = null;
    var previewStroke = null;

    var shapesEnabled = false;
    var ocrEnabled = false;

    var titleInput = document.getElementById('hw-title');
    var noteSelect = document.getElementById('hw-note-select');
    var shapesPanel = document.getElementById('hw-shapes-panel');
    var ocrPanel = document.getElementById('hw-ocr-panel');
    var toggleShapes = document.getElementById('hw-toggle-shapes');
    var toggleOcr = document.getElementById('hw-toggle-ocr');
    var ocrOut = document.getElementById('hw-ocr-output');
    var ocrStatus = document.getElementById('hw-ocr-status');
    var btnOcrRun = document.getElementById('hw-btn-ocr');
    var fsArea = document.getElementById('hw-fullscreen-area');
    var btnFs = document.getElementById('hw-btn-fullscreen');
    var btnFsExit = document.getElementById('hw-btn-exit-fullscreen');

    function setShapesUi() {
        if (shapesPanel) shapesPanel.style.display = shapesEnabled ? 'flex' : 'none';
        if (!shapesEnabled && (tool === 'rect' || tool === 'ellipse' || tool === 'line')) {
            tool = 'pen';
            syncToolButtons();
        }
    }

    function setOcrUi() {
        if (ocrPanel) ocrPanel.style.display = ocrEnabled ? 'block' : 'none';
    }

    if (toggleShapes) {
        toggleShapes.addEventListener('change', function () {
            shapesEnabled = toggleShapes.checked;
            setShapesUi();
        });
    }
    if (toggleOcr) {
        toggleOcr.addEventListener('change', function () {
            ocrEnabled = toggleOcr.checked;
            setOcrUi();
        });
    }

    function syncToolButtons() {
        document.querySelectorAll('[data-hw-tool]').forEach(function (b) {
            b.classList.toggle('active', b.getAttribute('data-hw-tool') === tool);
        });
    }

    document.querySelectorAll('[data-hw-tool]').forEach(function (b) {
        b.addEventListener('click', function () {
            var t = b.getAttribute('data-hw-tool');
            if (!shapesEnabled && (t === 'rect' || t === 'ellipse' || t === 'line')) return;
            tool = t;
            syncToolButtons();
        });
    });

    var colorInput = document.getElementById('hw-color');
    if (colorInput) {
        colorInput.addEventListener('input', function () {
            color = colorInput.value;
        });
    }
    var widthInput = document.getElementById('hw-width');
    if (widthInput) {
        widthInput.addEventListener('input', function () {
            lineWidth = Math.max(1, Math.min(40, parseInt(widthInput.value, 10) || 3));
        });
    }

    function setupCanvasSize() {
        var dpr = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = LOGICAL_W * dpr;
        canvas.height = LOGICAL_H * dpr;
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.scale(dpr, dpr);
        redraw();
    }

    function drawStroke(s) {
        if (!s) return;
        if (s.type === 'path') {
            if (!s.points || s.points.length < 2) return;
            ctx.save();
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.lineWidth = s.width || 3;
            if (s.tool === 'eraser') {
                ctx.globalCompositeOperation = 'destination-out';
                ctx.strokeStyle = 'rgba(0,0,0,1)';
            } else {
                ctx.globalCompositeOperation = 'source-over';
                ctx.strokeStyle = s.color || '#000';
            }
            ctx.beginPath();
            ctx.moveTo(s.points[0].x, s.points[0].y);
            for (var i = 1; i < s.points.length; i++) {
                ctx.lineTo(s.points[i].x, s.points[i].y);
            }
            ctx.stroke();
            ctx.restore();
        } else if (s.type === 'rect') {
            ctx.save();
            ctx.strokeStyle = s.color || '#000';
            ctx.lineWidth = s.width || 3;
            ctx.strokeRect(s.x, s.y, s.w, s.h);
            ctx.restore();
        } else if (s.type === 'ellipse') {
            ctx.save();
            ctx.strokeStyle = s.color || '#000';
            ctx.lineWidth = s.width || 3;
            ctx.beginPath();
            ctx.ellipse(s.cx, s.cy, s.rx, s.ry, 0, 0, Math.PI * 2);
            ctx.stroke();
            ctx.restore();
        } else if (s.type === 'line') {
            ctx.save();
            ctx.strokeStyle = s.color || '#000';
            ctx.lineWidth = s.width || 3;
            ctx.lineCap = 'round';
            ctx.beginPath();
            ctx.moveTo(s.x1, s.y1);
            ctx.lineTo(s.x2, s.y2);
            ctx.stroke();
            ctx.restore();
        }
    }

    function redraw() {
        var dpr = Math.min(window.devicePixelRatio || 1, 2);
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, LOGICAL_W, LOGICAL_H);

        for (var i = 0; i < strokes.length; i++) {
            drawStroke(strokes[i]);
        }
        if (previewStroke) {
            drawStroke(previewStroke);
        }
    }

    function getPos(e) {
        var rect = canvas.getBoundingClientRect();
        var clientX = e.clientX;
        var clientY = e.clientY;
        if (e.touches && e.touches[0]) {
            clientX = e.touches[0].clientX;
            clientY = e.touches[0].clientY;
        }
        var x = ((clientX - rect.left) / rect.width) * LOGICAL_W;
        var y = ((clientY - rect.top) / rect.height) * LOGICAL_H;
        return { x: x, y: y };
    }

    function onDown(e) {
        e.preventDefault();
        var p = getPos(e);
        drawing = true;
        if (tool === 'pen' || tool === 'eraser') {
            currentPath = {
                type: 'path',
                tool: tool,
                color: color,
                width: lineWidth,
                points: [{ x: p.x, y: p.y }]
            };
        } else {
            shapeStart = p;
            previewStroke = null;
        }
    }

    function onMove(e) {
        if (!drawing) return;
        e.preventDefault();
        var p = getPos(e);
        if (tool === 'pen' || tool === 'eraser') {
            if (currentPath && currentPath.points) {
                currentPath.points.push({ x: p.x, y: p.y });
                redraw();
                drawStroke(currentPath);
            }
        } else if (shapeStart) {
            if (tool === 'rect') {
                previewStroke = {
                    type: 'rect',
                    x: Math.min(shapeStart.x, p.x),
                    y: Math.min(shapeStart.y, p.y),
                    w: Math.abs(p.x - shapeStart.x),
                    h: Math.abs(p.y - shapeStart.y),
                    color: color,
                    width: lineWidth
                };
            } else if (tool === 'ellipse') {
                var rx = Math.abs(p.x - shapeStart.x) / 2;
                var ry = Math.abs(p.y - shapeStart.y) / 2;
                previewStroke = {
                    type: 'ellipse',
                    cx: (shapeStart.x + p.x) / 2,
                    cy: (shapeStart.y + p.y) / 2,
                    rx: Math.max(rx, 1),
                    ry: Math.max(ry, 1),
                    color: color,
                    width: lineWidth
                };
            } else if (tool === 'line') {
                previewStroke = {
                    type: 'line',
                    x1: shapeStart.x,
                    y1: shapeStart.y,
                    x2: p.x,
                    y2: p.y,
                    color: color,
                    width: lineWidth
                };
            }
            redraw();
        }
    }

    function onUp(e) {
        if (!drawing) return;
        e.preventDefault();
        drawing = false;
        if (tool === 'pen' || tool === 'eraser') {
            if (currentPath && currentPath.points && currentPath.points.length > 1) {
                strokes.push(currentPath);
            }
            currentPath = null;
        } else if (previewStroke) {
            strokes.push(previewStroke);
        }
        previewStroke = null;
        shapeStart = null;
        redraw();
    }

    canvas.addEventListener('mousedown', onDown);
    canvas.addEventListener('mousemove', onMove);
    canvas.addEventListener('mouseup', onUp);
    canvas.addEventListener('mouseleave', onUp);
    canvas.addEventListener('touchstart', onDown, { passive: false });
    canvas.addEventListener('touchmove', onMove, { passive: false });
    canvas.addEventListener('touchend', onUp);

    document.getElementById('hw-btn-clear') &&
        document.getElementById('hw-btn-clear').addEventListener('click', function () {
            if (!window.confirm('Zeichenfläche leeren?')) return;
            strokes = [];
            redraw();
        });

    function loadScript(src) {
        return new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = src;
            s.onload = resolve;
            s.onerror = reject;
            document.head.appendChild(s);
        });
    }

    document.getElementById('hw-btn-pdf') &&
        document.getElementById('hw-btn-pdf').addEventListener('click', function () {
            var title = (titleInput && titleInput.value) || 'Notiz';
            if (!window.jspdf || !window.jspdf.jsPDF) {
                loadScript('https://cdn.jsdelivr.net/npm/jspdf@2.5.2/dist/jspdf.umd.min.js').then(function () {
                    doPdf(title);
                });
            } else {
                doPdf(title);
            }
        });

    function doPdf(title) {
        redraw();
        var JsPDF = (window.jspdf && window.jspdf.jsPDF) || window.jsPDF;
        if (!JsPDF) {
            alert('PDF-Bibliothek konnte nicht geladen werden.');
            return;
        }
        var img = canvas.toDataURL('image/png');
        var pdf = new JsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
        var pageW = pdf.internal.pageSize.getWidth();
        var pageH = pdf.internal.pageSize.getHeight();
        pdf.addImage(img, 'PNG', 0, 0, pageW, pageH);
        var ocr = ocrOut ? ocrOut.value.trim() : '';
        if (ocr) {
            pdf.addPage();
            pdf.setFontSize(10);
            var lines = pdf.splitTextToSize(ocr, pageW - 20);
            pdf.text(lines, 10, 15);
        }
        var safe = String(title).replace(/[^\w\u00C0-\u024f\-]+/g, '_').slice(0, 80) || 'Notiz';
        pdf.save(safe + '.pdf');
    }

    if (btnOcrRun) {
        btnOcrRun.addEventListener('click', function () {
            if (!ocrEnabled) return;
            if (ocrStatus) ocrStatus.textContent = 'Texterkennung läuft …';
            redraw();
            var dataUrl = canvas.toDataURL('image/png');
            var run = function () {
                if (!window.Tesseract) {
                    return loadScript('https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js').then(
                        run
                    );
                }
                return window.Tesseract.recognize(dataUrl, 'deu+eng', {
                    logger: function () {}
                }).then(function (r) {
                    var text = (r && r.data && r.data.text) ? r.data.text : '';
                    if (ocrOut) ocrOut.value = text;
                    if (ocrStatus) ocrStatus.textContent = 'Fertig.';
                });
            };
            run().catch(function (err) {
                if (ocrStatus) ocrStatus.textContent = 'Fehler: ' + (err && err.message ? err.message : '');
            });
        });
    }

    function refreshNoteList(selectedId) {
        return fetch(apiUrl + '?action=list&project_id=' + encodeURIComponent(projectId))
            .then(function (r) {
                return r.json();
            })
            .then(function (data) {
                if (!data.success || !noteSelect) return;
                noteSelect.innerHTML = '';
                var opt0 = document.createElement('option');
                opt0.value = '';
                opt0.textContent = '— Notiz wählen —';
                noteSelect.appendChild(opt0);
                (data.notes || []).forEach(function (n) {
                    var o = document.createElement('option');
                    o.value = n.id;
                    o.textContent = '#' + n.id + ' ' + (n.title || 'Ohne Titel');
                    noteSelect.appendChild(o);
                });
                if (selectedId) noteSelect.value = String(selectedId);
            });
    }

    function loadNote(id) {
        return fetch(apiUrl + '?action=get&id=' + encodeURIComponent(id))
            .then(function (r) {
                return r.json();
            })
            .then(function (data) {
                if (!data.success || !data.note) return;
                var n = data.note;
                currentId = parseInt(n.id, 10);
                currentTitle = n.title || 'Notiz';
                if (titleInput) titleInput.value = currentTitle;
                try {
                    strokes = JSON.parse(n.stroke_data || '[]');
                    if (!Array.isArray(strokes)) strokes = [];
                } catch (e) {
                    strokes = [];
                }
                redraw();
            });
    }

    if (noteSelect) {
        noteSelect.addEventListener('change', function () {
            var v = noteSelect.value;
            if (!v) return;
            loadNote(v);
        });
    }

    document.getElementById('hw-btn-new') &&
        document.getElementById('hw-btn-new').addEventListener('click', function () {
            currentId = null;
            strokes = [];
            if (titleInput) titleInput.value = 'Neue Notiz';
            if (noteSelect) noteSelect.value = '';
            if (ocrOut) ocrOut.value = '';
            redraw();
        });

    document.getElementById('hw-btn-save') &&
        document.getElementById('hw-btn-save').addEventListener('click', function () {
            var title = (titleInput && titleInput.value.trim()) || 'Notiz';
            var payload = {
                action: 'save',
                project_id: parseInt(projectId, 10),
                title: title,
                stroke_data: JSON.stringify(strokes)
            };
            if (currentId) payload.id = currentId;
            fetch(apiUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
                .then(function (r) {
                    return r.json();
                })
                .then(function (data) {
                    if (data.success) {
                        currentId = data.id;
                        refreshNoteList(currentId);
                        alert('Gespeichert.');
                    } else {
                        alert(data.error || 'Speichern fehlgeschlagen');
                    }
                })
                .catch(function () {
                    alert('Netzwerkfehler');
                });
        });

    document.getElementById('hw-btn-delete') &&
        document.getElementById('hw-btn-delete').addEventListener('click', function () {
            if (!currentId) {
                alert('Keine gespeicherte Notiz ausgewählt.');
                return;
            }
            if (!window.confirm('Diese Notiz wirklich löschen?')) return;
            fetch(apiUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', id: currentId })
            })
                .then(function (r) {
                    return r.json();
                })
                .then(function (data) {
                    if (data.success) {
                        currentId = null;
                        strokes = [];
                        if (titleInput) titleInput.value = 'Notiz';
                        if (noteSelect) noteSelect.value = '';
                        redraw();
                        refreshNoteList(null);
                    } else {
                        alert(data.error || 'Löschen fehlgeschlagen');
                    }
                });
        });

    function updateFullscreenUi() {
        var el = document.fullscreenElement;
        var on = el === fsArea;
        if (btnFs) btnFs.style.display = on ? 'none' : 'inline-block';
        if (btnFsExit) btnFsExit.style.display = on ? 'inline-block' : 'none';
        if (fsArea) fsArea.classList.toggle('hw-is-fullscreen', on);
        setupCanvasSize();
    }

    if (btnFs && fsArea) {
        btnFs.addEventListener('click', function () {
            fsArea.requestFullscreen().catch(function () {});
        });
    }
    if (btnFsExit) {
        btnFsExit.addEventListener('click', function () {
            if (document.fullscreenElement) document.exitFullscreen();
        });
    }
    document.addEventListener('fullscreenchange', updateFullscreenUi);

    setupCanvasSize();
    window.addEventListener('resize', function () {
        setupCanvasSize();
    });

    setShapesUi();
    setOcrUi();
    syncToolButtons();
    refreshNoteList(null);

    if (titleInput) titleInput.value = 'Neue Notiz';
})();
