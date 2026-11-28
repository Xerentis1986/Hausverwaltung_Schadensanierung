(function () {
    function hoursBetween(from, to) {
        if (!from || !to) {
            return null;
        }
        var a = from.split(':');
        var b = to.split(':');
        if (a.length < 2 || b.length < 2) {
            return null;
        }
        var mins = (Number(b[0]) * 60 + Number(b[1])) - (Number(a[0]) * 60 + Number(a[1]));
        if (Number.isNaN(mins)) {
            return null;
        }
        if (mins < 0) {
            mins += 1440;
        }
        return Math.round((mins / 60) * 100) / 100;
    }

    function rowHours(row) {
        var from = row.querySelector('.wr-from');
        var to = row.querySelector('.wr-to');
        var hours = row.querySelector('.wr-hours');
        if (!from || !to || !hours) {
            return;
        }
        var value = hoursBetween(from.value, to.value);
        if (value !== null) {
            hours.value = value.toFixed(2);
        }
    }

    function sum(selector) {
        var total = 0;
        document.querySelectorAll(selector).forEach(function (input) {
            var n = parseFloat(String(input.value).replace(',', '.'));
            if (!Number.isNaN(n)) {
                total += n;
            }
        });
        return Math.round(total * 100) / 100;
    }

    function formatHours(n) {
        return n.toLocaleString('de-AT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function refreshTotals() {
        var gross = sum('#wr-times .wr-hours');
        var pauses = sum('#wr-breaks .wr-hours');
        var net = Math.max(0, Math.round((gross - pauses) * 100) / 100);
        var grossEl = document.getElementById('wr-gross');
        var breakEl = document.getElementById('wr-break');
        var netEl = document.getElementById('wr-net');
        var input = document.getElementById('wr-net-input');
        if (grossEl) {
            grossEl.textContent = formatHours(gross);
        }
        if (breakEl) {
            breakEl.textContent = formatHours(pauses);
        }
        if (netEl) {
            netEl.textContent = formatHours(net);
        }
        if (input) {
            input.value = net.toFixed(2);
        }
    }

    function bindRow(row) {
        row.querySelectorAll('.wr-from, .wr-to').forEach(function (input) {
            input.addEventListener('change', function () {
                rowHours(row);
                refreshTotals();
            });
        });
        var hours = row.querySelector('.wr-hours');
        if (hours) {
            hours.addEventListener('input', refreshTotals);
        }
        var remove = row.querySelector('.wr-remove');
        if (remove) {
            remove.addEventListener('click', function () {
                var body = row.parentNode;
                if (body && body.querySelectorAll('tr').length > 1) {
                    row.remove();
                } else {
                    row.querySelectorAll('input').forEach(function (input) {
                        if (input.type !== 'hidden') {
                            input.value = '';
                        }
                    });
                }
                refreshTotals();
            });
        }
    }

    function bindTable(id) {
        var table = document.getElementById(id);
        if (!table) {
            return;
        }
        table.querySelectorAll('tbody tr').forEach(bindRow);
    }

    function addRow(tableId) {
        var table = document.getElementById(tableId);
        if (!table) {
            return;
        }
        var body = table.querySelector('tbody');
        var last = body.querySelector('tr:last-child');
        if (!last) {
            return;
        }
        var copy = last.cloneNode(true);
        copy.querySelectorAll('input, select, textarea').forEach(function (input) {
            if (input.type === 'file') {
                input.value = '';
                return;
            }
            if (input.name && input.name.indexOf('line_id') !== -1) {
                input.value = '0';
                return;
            }
            if (input.name && input.name.indexOf('line_item') !== -1) {
                input.value = '0';
                return;
            }
            if (input.tagName === 'SELECT') {
                input.selectedIndex = 0;
                return;
            }
            input.value = '';
        });
        body.appendChild(copy);
        bindRow(copy);
        refreshTotals();
    }

    function prepareCanvas(canvas) {
        var width = canvas.clientWidth || 320;
        canvas.width = width;
        canvas.height = 140;
        var ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.strokeStyle = '#1e293b';
        ctx.lineWidth = 2;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        return ctx;
    }

    function pointerPos(canvas, event) {
        var rect = canvas.getBoundingClientRect();
        return {
            x: (event.clientX - rect.left) * (canvas.width / rect.width),
            y: (event.clientY - rect.top) * (canvas.height / rect.height)
        };
    }

    function bindSignature(canvasId, inputId, clearId) {
        var canvas = document.getElementById(canvasId);
        var input = document.getElementById(inputId);
        var clear = document.getElementById(clearId);
        if (!canvas || !input) {
            return;
        }
        var ctx = prepareCanvas(canvas);
        var drawing = false;
        if (input.value) {
            var img = new Image();
            img.onload = function () {
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
            };
            img.src = input.value;
        }
        function start(event) {
            drawing = true;
            var p = pointerPos(canvas, event);
            ctx.beginPath();
            ctx.moveTo(p.x, p.y);
            if (canvas.setPointerCapture) {
                canvas.setPointerCapture(event.pointerId);
            }
        }
        function move(event) {
            if (!drawing) {
                return;
            }
            var p = pointerPos(canvas, event);
            ctx.lineTo(p.x, p.y);
            ctx.stroke();
        }
        function end() {
            if (!drawing) {
                return;
            }
            drawing = false;
            input.value = canvas.toDataURL('image/png');
        }
        canvas.addEventListener('pointerdown', start);
        canvas.addEventListener('pointermove', move);
        canvas.addEventListener('pointerup', end);
        canvas.addEventListener('pointerleave', end);
        if (clear) {
            clear.addEventListener('click', function () {
                ctx = prepareCanvas(canvas);
                input.value = '';
            });
        }
    }

    document.querySelectorAll('#wr-times tbody tr, #wr-breaks tbody tr').forEach(function (row) {
        rowHours(row);
    });
    bindTable('wr-times');
    bindTable('wr-breaks');
    bindTable('wr-materials');
    bindTable('wr-lines');
    refreshTotals();

    var addTime = document.getElementById('wr-add-time');
    var addBreak = document.getElementById('wr-add-break');
    var addMaterial = document.getElementById('wr-add-material');
    var addLine = document.getElementById('wr-add-line');
    var addPhoto = document.getElementById('wr-add-photo');
    if (addTime) {
        addTime.addEventListener('click', function () { addRow('wr-times'); });
    }
    if (addBreak) {
        addBreak.addEventListener('click', function () { addRow('wr-breaks'); });
    }
    if (addMaterial) {
        addMaterial.addEventListener('click', function () { addRow('wr-materials'); });
    }
    if (addLine) {
        addLine.addEventListener('click', function () { addRow('wr-lines'); });
    }
    if (addPhoto) {
        addPhoto.addEventListener('click', function () {
            var box = document.getElementById('wr-new-photos');
            var row = box ? box.querySelector('.wr-photo-row') : null;
            if (!box || !row) {
                return;
            }
            var copy = row.cloneNode(true);
            copy.querySelectorAll('input').forEach(function (input) { input.value = ''; });
            box.appendChild(copy);
        });
    }

    bindSignature('sig-contractor', 'signature_contractor', 'clear-contractor');
    bindSignature('sig-customer', 'signature_customer', 'clear-customer');
})();
