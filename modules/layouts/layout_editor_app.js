(() => {
  const CFG = window.LAYOUT_EDITOR_CONFIG || {};
  const previewHost = document.getElementById('previewHost');
  const docTypeSelect = document.getElementById('docTypeSelect');
  const templateSelect = document.getElementById('templateSelect');
  const templateName = document.getElementById('templateName');
  const scenarioSelect = document.getElementById('scenarioSelect');
  const snapToggle = document.getElementById('snapToggle');
  const snapSizeInput = document.getElementById('snapSize');
  const showZonesToggle = document.getElementById('showZonesToggle');
  const modePreview = document.getElementById('modePreview');
  const modeEdit = document.getElementById('modeEdit');
  const propFieldSelect = document.getElementById('propFieldSelect');
  const uploadedCompanyLogo = CFG.uploadedCompanyLogo || '';
  const defaultDocType = CFG.defaultDocType || 'offer';
  const activeLayoutSelection = CFG.activeLayoutSelection || 'base';
  const docTypeLabels = CFG.docTypeLabels || {};
  const defaultBaseZones = CFG.defaultBaseZones || [];

  let currentTemplateId = null;
  let selectedId = null;
  let isProductionBase = true;
  let layout = { page: { width: 820, height: 1160 }, elements: [], meta: { kind: 'production_base' } };
  let previewTimer = null;
  let activeDrag = null;

  window.addEventListener('mousemove', e => {
    if (!activeDrag) return;
    const { el, mode, startX, startY, left, top, width, height, canvas } = activeDrag;
    const rect = canvas.getBoundingClientRect();
    const pageW = layout.page?.width || 820;
    const pageH = layout.page?.height || 1160;
    const dx = ((e.clientX - startX) / rect.width) * 100;
    const dy = ((e.clientY - startY) / rect.height) * 100;
    if (mode === 'drag') {
      const wPct = ((el.w || 120) / pageW) * 100;
      const hPct = ((el.h || 40) / pageH) * 100;
      const nLeft = clamp(left + dx, 0, 100 - wPct);
      const nTop = clamp(top + dy, 0, 100 - hPct);
      el.x = Math.round((nLeft / 100) * pageW);
      el.y = Math.round((nTop / 100) * pageH);
    } else if (mode === 'resize') {
      const nW = Math.max(3, width + dx);
      const nH = Math.max(2, height + dy);
      el.w = Math.max(24, Math.round((nW / 100) * pageW));
      el.h = Math.max(14, Math.round((nH / 100) * pageH));
    }
    schedulePreview();
    renderOverlays();
  });
  window.addEventListener('mouseup', () => {
    if (activeDrag) syncProps();
    activeDrag = null;
  });

  const FIELD_LABELS = {
    doc_number: 'Belegnummer',
    doc_title: 'Belegtitel',
    doc_subline: 'Untertitel',
    customer_block: 'Kundenadresse',
    company_name: 'Firmenname',
    date: 'Belegdatum',
    subtotal: 'Nettobetrag',
    tax: 'Steuer',
    total: 'Gesamtbetrag',
    items_table: 'Positionstabelle',
    totals: 'Summenbereich',
    items_header: 'Tabellenkopf',
    payment_terms: 'Zahlungsbedingungen'
  };

  function uid() { return 'el-' + Math.random().toString(36).slice(2, 10); }
  function clamp(v, min, max) { return Math.max(min, Math.min(max, v)); }
  function snap(v) {
    if (!snapToggle || !snapToggle.checked) return v;
    const size = Math.max(1, parseInt((snapSizeInput?.value || '8'), 10) || 8);
    return Math.round(v / size) * size;
  }
  function getSelected() { return (layout.elements || []).find(e => e.id === selectedId) || null; }
  function isEditMode() { return modeEdit && modeEdit.checked; }
  function canModifyLayout() {
    return !isProductionBase || (layout.meta && layout.meta.kind === 'custom');
  }
  function currentDocType() {
    const v = (docTypeSelect && docTypeSelect.value) ? docTypeSelect.value : '';
    return v || defaultDocType || 'offer';
  }

  async function post(action, data = {}) {
    const body = new URLSearchParams();
    body.set('action', action);
    body.set('doc_type', currentDocType());
    Object.keys(data).forEach(k => body.set(k, data[k]));
    const apiUrl = CFG.apiUrl || 'layout_editor_api.php';
    const res = await fetch(apiUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
      body: body.toString()
    });
    const text = await res.text();
    try {
      return JSON.parse(text);
    } catch (e) {
      const hint = text ? text.slice(0, 300) : '(leere Antwort, HTTP ' + res.status + ')';
      return { success: false, message: 'Ungültige Server-Antwort: ' + hint };
    }
  }

  function getOverlayRoot() {
    return document.getElementById('layoutEditorOverlay');
  }

  function getCanvasEl() {
    return document.querySelector('#layoutEditorSheet .layout-print-canvas')
      || document.getElementById('layoutEditorSheet')
      || previewHost;
  }

  function pxToOverlay(x, y, w, h) {
    const pageW = layout.page?.width || 820;
    const pageH = layout.page?.height || 1160;
    return {
      left: ((x || 0) / pageW) * 100,
      top: ((y || 0) / pageH) * 100,
      width: ((w || 120) / pageW) * 100,
      height: ((h || 40) / pageH) * 100
    };
  }

  function overlayToPx(leftPct, topPct, widthPct, heightPct) {
    const pageW = layout.page?.width || 820;
    const pageH = layout.page?.height || 1160;
    const canvas = getCanvasEl();
    if (!canvas) {
      return {
        x: Math.round((leftPct / 100) * pageW),
        y: Math.round((topPct / 100) * pageH),
        w: Math.round((widthPct / 100) * pageW),
        h: Math.round((heightPct / 100) * pageH)
      };
    }
    const rect = canvas.getBoundingClientRect();
    return {
      x: snap(Math.round((leftPct / 100) * rect.width / rect.width * pageW)),
      y: snap(Math.round((topPct / 100) * rect.height / rect.height * pageH)),
      w: snap(Math.max(24, Math.round((widthPct / 100) * pageW))),
      h: snap(Math.max(14, Math.round((heightPct / 100) * pageH)))
    };
  }

  function hexToRgba(hex, alpha) {
    const h = String(hex || '#64748b').replace('#', '');
    if (h.length !== 6) return 'rgba(100,116,139,' + alpha + ')';
    const r = parseInt(h.slice(0, 2), 16);
    const g = parseInt(h.slice(2, 4), 16);
    const b = parseInt(h.slice(4, 6), 16);
    return 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
  }

  function renderZoneGuides() {
    const root = getOverlayRoot();
    if (!root || !showZonesToggle || !showZonesToggle.checked) return;
    const zones = layout.zones && layout.zones.length ? layout.zones : defaultBaseZones;
    zones.forEach(zone => {
      const pos = pxToOverlay(zone.x, zone.y, zone.w, zone.h);
      const node = document.createElement('div');
      node.className = 'layout-zone-guide';
      node.style.cssText = 'position:absolute;left:' + pos.left + '%;top:' + pos.top + '%;width:' + pos.width + '%;height:' + pos.height + '%;'
        + 'border:2px dashed ' + (zone.color || '#94a3b8') + ';background:' + hexToRgba(zone.color || '#94a3b8', 0.08)
        + ';border-radius:4px;pointer-events:none;box-sizing:border-box;';
      const lbl = document.createElement('div');
      lbl.style.cssText = 'position:absolute;left:4px;top:2px;font-size:9px;font-weight:700;background:#fff;padding:1px 4px;border-radius:3px;color:#334155;';
      lbl.textContent = zone.label || zone.id || '';
      node.appendChild(lbl);
      root.appendChild(node);
    });
  }

  function renderOverlays() {
    const root = getOverlayRoot();
    const sheet = document.getElementById('layoutEditorSheet');
    if (!root) return;
    root.innerHTML = '';
    if (!isEditMode()) {
      if (sheet) sheet.classList.remove('layout-editor-mode-edit');
      return;
    }
    if (sheet) sheet.classList.add('layout-editor-mode-edit');
    renderZoneGuides();

    (layout.elements || []).forEach(el => {
      if (el.hidden) return;
      const scenario = (scenarioSelect && scenarioSelect.value) ? scenarioSelect.value : 'standard';
      const showPage2 = scenario === 'many_items' || scenario === 'page2';
      if ((el.pageMin || 1) > 1 && !showPage2) return;
      const pos = pxToOverlay(el.x, el.y, el.w, el.h);
      const node = document.createElement('div');
      const readOnly = el.locked || !canModifyLayout();
      node.className = 'layout-editor-overlay-el' + (el.id === selectedId ? ' active' : '') + (readOnly ? ' locked' : '');
      node.dataset.id = el.id;
      node.style.left = pos.left + '%';
      node.style.top = pos.top + '%';
      node.style.width = pos.width + '%';
      node.style.height = pos.height + '%';
      const lbl = document.createElement('div');
      lbl.className = 'ovl-label';
      lbl.textContent = el.label || FIELD_LABELS[el.field || ''] || el.type || 'Baustein';
      node.appendChild(lbl);
      if (!readOnly) {
        const rh = document.createElement('div');
        rh.className = 'ovl-resize';
        node.appendChild(rh);
      }
      root.appendChild(node);
      if (!readOnly) {
        attachOverlayDrag(node, el);
      } else {
        node.addEventListener('mousedown', e => {
          if (e.button !== 0) return;
          selectedId = el.id;
          syncProps();
          renderOverlays();
          e.preventDefault();
        });
      }
    });
  }

  function attachOverlayDrag(node, el) {
    const canvas = getCanvasEl();
    if (!canvas || el.locked) return;

    node.addEventListener('mousedown', e => {
      if (e.button !== 0) return;
      selectedId = el.id;
      syncProps();
      renderOverlays();
      const pos = pxToOverlay(el.x, el.y, el.w, el.h);
      if (e.target && e.target.classList.contains('ovl-resize')) {
        activeDrag = { el, mode: 'resize', startX: e.clientX, startY: e.clientY, left: pos.left, top: pos.top, width: pos.width, height: pos.height, canvas };
      } else {
        activeDrag = { el, mode: 'drag', startX: e.clientX, startY: e.clientY, left: pos.left, top: pos.top, width: pos.width, height: pos.height, canvas };
      }
      e.preventDefault();
      e.stopPropagation();
    });
  }

  function schedulePreview() {
    clearTimeout(previewTimer);
    previewTimer = setTimeout(() => refreshPreview(), 180);
  }

  async function refreshPreview() {
    if (!previewHost) return;
    const r = await post('preview', {
      layout_json: JSON.stringify(layout),
      scenario: (scenarioSelect && scenarioSelect.value) ? scenarioSelect.value : 'standard'
    });
    if (!r.success) {
      previewHost.innerHTML = '<div class="alert alert-error" style="margin:20px;">'
        + (r.message || 'Vorschau konnte nicht geladen werden.') + '</div>';
      return;
    }
    previewHost.innerHTML = r.html;
    isProductionBase = !!r.is_base && !(layout.meta && layout.meta.kind === 'custom');
    renderOverlays();
  }

  async function render() {
    await refreshPreview();
  }

  function isTextLikeType(type) {
    return ['text', 'field', 'formula'].includes(type);
  }

  function togglePropPanels(el) {
    const textPanel = document.getElementById('propTextPanel');
    const textFormatPanel = document.getElementById('propTextFormatPanel');
    const linePanel = document.getElementById('propLinePanel');
    const isLine = el && el.type === 'line';
    const isTextLike = el && isTextLikeType(el.type);
    if (textPanel) textPanel.style.display = (el && !isLine) ? 'block' : 'none';
    if (textFormatPanel) textFormatPanel.style.display = isTextLike ? 'block' : 'none';
    if (linePanel) linePanel.style.display = isLine ? 'block' : 'none';
    if (propFieldSelect) {
      propFieldSelect.style.display = (el && el.type === 'field') ? 'block' : 'none';
    }
  }

  function setToggleBtn(id, active) {
    const btn = document.getElementById(id);
    if (!btn) return;
    btn.classList.toggle('active', !!active);
  }

  function applyTextFormatToElement(el) {
    if (!el) return;
    const propFontSize = document.getElementById('propFontSize');
    const propFontFamily = document.getElementById('propFontFamily');
    const propTextAlign = document.getElementById('propTextAlign');
    const propListStyle = document.getElementById('propListStyle');
    const propColor = document.getElementById('propColor');
    const propBgColor = document.getElementById('propBgColor');
    const propBold = document.getElementById('propBold');
    const propItalic = document.getElementById('propItalic');
    const propUnderline = document.getElementById('propUnderline');
    el.fontSize = parseInt((propFontSize && propFontSize.value) || '10', 10) || 10;
    el.fontFamily = (propFontFamily && propFontFamily.value) || 'Arial';
    el.textAlign = (propTextAlign && propTextAlign.value) || 'left';
    el.listStyle = (propListStyle && propListStyle.value) || 'none';
    el.color = (propColor && propColor.value) || '#2f2f2f';
    el.fontWeight = (propBold && propBold.classList.contains('active')) ? 'bold' : 'normal';
    el.fontStyle = (propItalic && propItalic.classList.contains('active')) ? 'italic' : 'normal';
    el.textDecoration = (propUnderline && propUnderline.classList.contains('active')) ? 'underline' : 'none';
    const bg = (propBgColor && propBgColor.value) || '';
    if (el._bgCleared || !bg || bg.toLowerCase() === '#ffffff') {
      delete el.backgroundColor;
    } else {
      el.backgroundColor = bg;
      delete el._bgCleared;
    }
  }

  function applyLineFormatToElement(el) {
    if (!el || el.type !== 'line') return;
    const propLineWeight = document.getElementById('propLineWeight');
    const propLineColor = document.getElementById('propLineColor');
    el.lineWeight = Math.max(1, Math.min(12, parseInt((propLineWeight && propLineWeight.value) || '1', 10) || 1));
    el.lineColor = (propLineColor && propLineColor.value) || '#e6e6e6';
  }

  function syncProps() {
    const el = getSelected();
    const propText = document.getElementById('propText');
    const propFontSize = document.getElementById('propFontSize');
    const propFontFamily = document.getElementById('propFontFamily');
    const propTextAlign = document.getElementById('propTextAlign');
    const propListStyle = document.getElementById('propListStyle');
    const propColor = document.getElementById('propColor');
    const propBgColor = document.getElementById('propBgColor');
    const propLineWeight = document.getElementById('propLineWeight');
    const propLineColor = document.getElementById('propLineColor');
    if (propText) {
      propText.value = el ? (el.text || el.field || el.formula || el.src || '') : '';
      propText.disabled = !!(el && el.type === 'line');
    }
    if (propFontSize) propFontSize.value = el ? (el.fontSize || 10) : 10;
    if (propFontFamily) propFontFamily.value = el ? (el.fontFamily || 'Arial') : 'Arial';
    if (propTextAlign) propTextAlign.value = el ? (el.textAlign || 'left') : 'left';
    if (propListStyle) propListStyle.value = el ? (el.listStyle || 'none') : 'none';
    if (propColor) propColor.value = el && el.color ? el.color : '#2f2f2f';
    if (propBgColor) propBgColor.value = el && el.backgroundColor ? el.backgroundColor : '#ffffff';
    setToggleBtn('propBold', el && el.fontWeight === 'bold');
    setToggleBtn('propItalic', el && el.fontStyle === 'italic');
    setToggleBtn('propUnderline', el && el.textDecoration === 'underline');
    if (propLineWeight) propLineWeight.value = el ? (el.lineWeight || 1) : 1;
    if (propLineColor) propLineColor.value = el && el.lineColor ? el.lineColor : '#e6e6e6';
    if (propFieldSelect && el && el.type === 'field') propFieldSelect.value = el.field || 'doc_number';
    document.getElementById('propX').value = el ? (el.x || 0) : '';
    document.getElementById('propY').value = el ? (el.y || 0) : '';
    document.getElementById('propW').value = el ? (el.w || 120) : '';
    document.getElementById('propH').value = el ? (el.h || 40) : '';
    togglePropPanels(el);
  }

  function ensureLayoutZones() {
    if (!Array.isArray(layout.zones) || !layout.zones.length) {
      layout.zones = JSON.parse(JSON.stringify(defaultBaseZones || []));
    }
  }

  async function loadBase() {
    const r = await post('base_layout');
    if (!r.success) return alert(r.message || 'Standard-Design konnte nicht geladen werden.');
    layout = r.layout || { page: { width: 820, height: 1160 }, elements: [] };
    if (!layout.page) layout.page = { width: 820, height: 1160 };
    if (!Array.isArray(layout.elements)) layout.elements = [];
    ensureLayoutZones();
    isProductionBase = true;
    currentTemplateId = null;
    selectedId = null;
    templateSelect.value = 'base';
    templateName.value = '';
    await render();
    syncProps();
  }

  async function reloadTemplates() {
    const r = await post('list');
    if (!r.success) return;
    const old = templateSelect.value;
    templateSelect.innerHTML = '<option value="base">Standard (aktuelles Firmendesign)</option>';
    (r.templates || []).forEach(t => {
      const o = document.createElement('option');
      o.value = 'tpl:' + t.id;
      o.dataset.json = t.layout_json || '';
      o.dataset.name = t.name || '';
      o.textContent = t.name || ('Layout #' + t.id);
      templateSelect.appendChild(o);
    });
    if ([...templateSelect.options].some(o => o.value === old)) templateSelect.value = old;
  }

  templateSelect.addEventListener('change', async () => {
    const v = templateSelect.value;
    if (v === 'base') return loadBase();
    const opt = templateSelect.selectedOptions[0];
    currentTemplateId = v.replace('tpl:', '');
    templateName.value = opt.dataset.name || '';
    try {
      let rawJson = opt.dataset.json || '';
      if (!rawJson) {
        const r = await post('load_template', { id: currentTemplateId });
        if (!r.success) {
          alert(r.message || 'Vorlage konnte nicht geladen werden.');
          return loadBase();
        }
        rawJson = r.template?.layout_json || '';
        if (rawJson) opt.dataset.json = rawJson;
      }
      layout = JSON.parse(rawJson || '{}');
      if (!layout.elements) layout.elements = [];
      if (!layout.page) layout.page = { width: 820, height: 1160 };
      ensureLayoutZones();
      isProductionBase = (layout.meta?.kind === 'production_base');
    } catch (e) {
      layout = { page: { width: 820, height: 1160 }, elements: [] };
    }
    selectedId = null;
    await render();
    syncProps();
  });

  docTypeSelect.addEventListener('change', () => {
    const pageUrl = CFG.pageUrl || 'layout_editor.php';
    window.location.href = pageUrl + '?doc_type=' + encodeURIComponent(docTypeSelect.value);
  });

  document.querySelectorAll('[data-add]').forEach(btn => btn.addEventListener('click', () => {
    if (isProductionBase) {
      alert('Bitte zuerst „Kopie erstellen“, um das Standard-Design anzupassen.');
      return;
    }
    const type = btn.dataset.add;
    const el = {
      id: uid(), type, x: 40, y: 120, w: 220, h: 50,
      fontSize: 10, fontFamily: 'Arial', textAlign: 'left', listStyle: 'none',
      color: '#2f2f2f', fontWeight: 'normal', fontStyle: 'normal', textDecoration: 'none', text: ''
    };
    if (type === 'line') {
      el.w = 560;
      el.h = 8;
      el.lineWeight = 1;
      el.lineColor = '#e6e6e6';
      el.label = 'Trennlinie';
      delete el.fontSize;
    }
    if (type === 'field') { el.field = 'doc_number'; el.text = ''; el.label = 'Datenfeld'; }
    if (type === 'formula') { el.formula = 'subtotal,tax,total'; el.text = ''; el.field = 'totals'; el.label = 'Summen'; }
    if (type === 'image') { el.src = ''; el.text = ''; el.label = 'Bild'; }
    if (type === 'logo') { el.src = uploadedCompanyLogo || ''; el.text = ''; el.label = 'Logo'; }
    if (type === 'qr') { el.text = '{payment_qr}'; el.label = 'QR-Code'; }
    if (type === 'text') { el.text = 'Freitext'; el.label = 'Freitext'; }
    layout.meta = layout.meta || {};
    layout.meta.kind = 'custom';
    isProductionBase = false;
    if (!layout.elements) layout.elements = [];
    layout.elements.push(el);
    selectedId = el.id;
    if (modeEdit) modeEdit.checked = true;
    schedulePreview();
    syncProps();
  }));

  document.getElementById('btnApplyProps').addEventListener('click', () => {
    const el = getSelected();
    if (!el) return alert('Bitte zuerst einen Baustein auf dem Beleg auswählen (Modus Bearbeiten).');
    const txt = document.getElementById('propText').value || '';
    if (el.type === 'field') {
      el.field = (propFieldSelect && propFieldSelect.value) ? propFieldSelect.value : txt.replace(/[{}]/g, '');
      el.label = FIELD_LABELS[el.field] || 'Datenfeld';
    }
    if (el.type === 'formula') el.formula = txt.replace(/[{}]/g, '') || 'subtotal,tax,total';
    if (el.type === 'image' || el.type === 'logo') el.src = txt;
    if (el.type === 'text') el.text = txt;
    if (isTextLikeType(el.type)) applyTextFormatToElement(el);
    if (el.type === 'line') applyLineFormatToElement(el);
    schedulePreview();
    syncProps();
  });

  ['propBold', 'propItalic', 'propUnderline'].forEach(id => {
    const btn = document.getElementById(id);
    if (!btn) return;
    btn.addEventListener('click', () => {
      btn.classList.toggle('active');
      const el = getSelected();
      if (!el || !isTextLikeType(el.type)) return;
      applyTextFormatToElement(el);
      schedulePreview();
    });
  });

  const propBgClear = document.getElementById('propBgClear');
  if (propBgClear) {
    propBgClear.addEventListener('click', () => {
      const el = getSelected();
      if (!el || !isTextLikeType(el.type)) return;
      el._bgCleared = true;
      delete el.backgroundColor;
      const propBgColor = document.getElementById('propBgColor');
      if (propBgColor) propBgColor.value = '#ffffff';
      schedulePreview();
    });
  }

  ['propFontSize', 'propFontFamily', 'propTextAlign', 'propListStyle', 'propColor', 'propBgColor', 'propLineWeight', 'propLineColor'].forEach(id => {
    const node = document.getElementById(id);
    if (!node) return;
    node.addEventListener('change', () => {
      const el = getSelected();
      if (!el) return;
      if (isTextLikeType(el.type)) applyTextFormatToElement(el);
      if (el.type === 'line') applyLineFormatToElement(el);
      schedulePreview();
    });
  });

  document.getElementById('btnRemoveEl').addEventListener('click', () => {
    if (!selectedId) return;
    if (isProductionBase) return alert('Im Standard-Design können keine System-Bausteine entfernt werden. Erstellen Sie eine Kopie.');
    layout.elements = (layout.elements || []).filter(e => e.id !== selectedId);
    selectedId = null;
    schedulePreview();
    syncProps();
  });

  document.getElementById('btnLoadBase').addEventListener('click', loadBase);

  document.getElementById('btnNewFromCurrent').addEventListener('click', () => {
    layout = JSON.parse(JSON.stringify(layout));
    layout.meta = { kind: 'custom', doc_type: currentDocType() };
    isProductionBase = false;
    currentTemplateId = null;
    templateSelect.value = 'base';
    templateName.value = '';
    if (modeEdit) modeEdit.checked = true;
    alert('Kopie erstellt. Sie können das Layout jetzt anpassen und unter einem Namen speichern.');
    schedulePreview();
  });

  document.getElementById('btnSave').addEventListener('click', async () => {
    const name = (templateName.value || '').trim();
    if (!name) return alert('Bitte einen Namen für das Layout eingeben.');
    layout.meta = layout.meta || {};
    layout.meta.kind = 'custom';
    const r = await post('save', { id: currentTemplateId || '', name, layout_json: JSON.stringify(layout) });
    if (!r.success) return alert(r.message || 'Speichern fehlgeschlagen');
    currentTemplateId = String(r.id || '');
    await reloadTemplates();
    templateSelect.value = 'tpl:' + currentTemplateId;
    alert('Layout gespeichert.');
  });

  const btnActivate = document.getElementById('btnActivate');
  if (btnActivate) {
    btnActivate.addEventListener('click', async () => {
      if (templateSelect.value === 'base') {
        const r = await post('activate', { mode: 'base' });
        return alert(r.message || (r.success ? 'Standard-Design ist aktiv.' : 'Fehler'));
      }
      if (!currentTemplateId) return alert('Bitte zuerst speichern und ein Layout auswählen.');
      const r = await post('activate', { id: currentTemplateId });
      alert(r.message || (r.success ? 'Layout aktiviert.' : 'Aktivierung fehlgeschlagen'));
    });
  }

  document.getElementById('btnDelete').addEventListener('click', async () => {
    if (!currentTemplateId) return alert('Nur gespeicherte Layouts können gelöscht werden.');
    if (!confirm('Layout wirklich löschen?')) return;
    const r = await post('delete', { id: currentTemplateId });
    if (!r.success) return alert(r.message || 'Löschen fehlgeschlagen');
    alert(r.message || 'Vorlage gelöscht.');
    currentTemplateId = null;
    await reloadTemplates();
    await loadBase();
  });

  const btnInstall = document.getElementById('btnInstallOfferTemplate');
  if (btnInstall) {
    btnInstall.addEventListener('click', async () => {
      const r = await post('install_offer_reference_templates');
      if (!r.success) return alert(r.message || 'Musterlayout konnte nicht installiert werden.');
      await reloadTemplates();
      alert(r.message || 'Musterlayout installiert.');
    });
  }

  document.getElementById('btnValidate').addEventListener('click', () => {
    const errors = [];
    if (!layout.elements?.length) errors.push('Keine Bausteine im Layout.');
    const hasItems = (layout.elements || []).some(e => (e.field || '') === 'items_table');
    if (!hasItems && !isProductionBase) errors.push('Positionstabelle fehlt.');
    alert(errors.length ? ('Hinweise:\n- ' + errors.join('\n- ')) : 'Layout sieht gut aus.');
  });

  document.getElementById('btnExport').addEventListener('click', async () => {
    if (!currentTemplateId) return alert('Bitte ein gespeichertes Layout wählen.');
    const r = await post('export', { id: currentTemplateId });
    if (!r.success) return alert(r.message || 'Export fehlgeschlagen');
    document.getElementById('importExportJson').value = JSON.stringify(r.data, null, 2);
  });

  document.getElementById('btnImport').addEventListener('click', async () => {
    const raw = (document.getElementById('importExportJson').value || '').trim();
    if (!raw) return alert('Bitte JSON einfügen.');
    let parsed;
    try { parsed = JSON.parse(raw); } catch (e) { return alert('Ungültiges JSON.'); }
    const importName = (parsed?.meta?.name || templateName.value || 'Importiertes Layout').trim();
    const r = await post('import', { name: importName, layout_json: JSON.stringify(parsed) });
    if (!r.success) return alert(r.message || 'Import fehlgeschlagen');
    await reloadTemplates();
    templateSelect.value = 'tpl:' + String(r.id);
    templateSelect.dispatchEvent(new Event('change'));
  });

  document.getElementById('btnHistory').addEventListener('click', async () => {
    if (!currentTemplateId) return alert('Bitte ein gespeichertes Layout wählen.');
    const r = await post('history', { id: currentTemplateId });
    if (!r.success) return alert('Versionen konnten nicht geladen werden.');
    const list = (r.history || []).slice(0, 10).map(v => 'v' + v.version_no + ' - ' + v.action_type + ' - ' + v.created_at).join('\n');
    const target = prompt('Versionen:\n' + (list || 'Keine') + '\n\nRollback-Nummer (leer = abbrechen):');
    if (!target) return;
    const rb = await post('rollback', { id: currentTemplateId, version_no: String(parseInt(target, 10)) });
    if (!rb.success) return alert(rb.message || 'Rollback fehlgeschlagen');
    await reloadTemplates();
    templateSelect.dispatchEvent(new Event('change'));
  });

  if (propFieldSelect) {
    propFieldSelect.addEventListener('change', () => {
      const el = getSelected();
      if (!el || el.type !== 'field') return;
      el.field = propFieldSelect.value;
      el.label = FIELD_LABELS[el.field] || 'Datenfeld';
      schedulePreview();
      syncProps();
    });
  }

  if (showZonesToggle) showZonesToggle.addEventListener('change', () => renderOverlays());
  if (modePreview) modePreview.addEventListener('change', () => renderOverlays());
  if (modeEdit) modeEdit.addEventListener('change', () => {
    if (modeEdit.checked && isProductionBase) {
      alert('Hinweis: Zum Verschieben von Bausteinen bitte zuerst „Kopie erstellen“. Gesperrte Bausteine sind nur zur Orientierung sichtbar.');
    }
    renderOverlays();
  });

  if (scenarioSelect) {
    scenarioSelect.addEventListener('change', () => schedulePreview());
  }

  previewHost?.addEventListener('click', e => {
    if (!isEditMode()) return;
    const ovl = e.target.closest('.layout-editor-overlay-el');
    if (ovl && ovl.dataset.id) {
      selectedId = ovl.dataset.id;
      syncProps();
      renderOverlays();
    }
  });

  async function initEditor() {
    await reloadTemplates();
    if (activeLayoutSelection && String(activeLayoutSelection).startsWith('tpl:')) {
      const exists = [...templateSelect.options].some(o => o.value === activeLayoutSelection);
      templateSelect.value = exists ? activeLayoutSelection : 'base';
    } else {
      templateSelect.value = 'base';
    }
    if (templateSelect.value === 'base') {
      const r = await post('base_layout');
      if (r.success) {
        layout = r.layout;
        isProductionBase = true;
      }
    } else {
      templateSelect.dispatchEvent(new Event('change'));
      return;
    }
    await render();
    syncProps();
  }

  initEditor().catch(err => {
    console.error('Layout-Editor init:', err);
    if (previewHost) {
      previewHost.innerHTML = '<div class="alert alert-error" style="margin:20px;">Editor konnte nicht starten: '
        + (err && err.message ? err.message : 'Unbekannter Fehler') + '</div>';
    }
  });
})();
