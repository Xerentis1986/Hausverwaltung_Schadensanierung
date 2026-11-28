/**
 * Gemeinsame TinyMCE-Konfiguration für E-Mail-Modul
 * (Compose, Signatur, Belegversand)
 */
(function (global) {
  'use strict';

  var DEFAULTS = {
    language: 'de',
    language_url: 'https://cdn.jsdelivr.net/npm/tinymce-i18n@24.12.9/langs7/de.js',
    menubar: false,
    plugins: [
      'advlist', 'autolink', 'lists', 'link', 'image', 'charmap',
      'searchreplace', 'visualblocks', 'code', 'table'
    ],
    toolbar:
      'undo redo | fontfamily fontsize | bold italic underline strikethrough | forecolor backcolor | alignleft aligncenter alignright | bullist numlist | link image | removeformat | code',
    block_formats: 'Absatz=p; Überschrift 3=h3; Überschrift 4=h4',
    font_family_formats:
      'Arial=arial,helvetica,sans-serif;' +
      ' Courier New=courier new,courier,monospace;' +
      ' Georgia=georgia,palatino,serif;' +
      ' Tahoma=tahoma,arial,helvetica,sans-serif;' +
      ' Times New Roman=times new roman,times,serif;' +
      ' Trebuchet MS=trebuchet ms,geneva,sans-serif;' +
      ' Verdana=verdana,geneva,sans-serif',
    font_size_formats: '10px 11px 12px 13px 14px 15px 16px 18px 20px 22px 24px 28px 32px 36px',
    color_map: [
      '000000', 'Schwarz',
      '1A1C1C', 'Anthrazit',
      '42484A', 'Grau',
      'FFFFFF', 'Weiß',
      'DC2626', 'Rot',
      'EA580C', 'Orange',
      'CA8A04', 'Gelb',
      '16A34A', 'Grün',
      '2563EB', 'Blau',
      '1994AA', 'Türkis',
      '7C3AED', 'Violett'
    ],
    branding: false,
    promotion: false,
    license_key: 'gpl',
    relative_urls: false,
    remove_script_host: false,
    convert_urls: false,
    content_style:
      'body { font-family: Arial, Helvetica, sans-serif; font-size: 15px; line-height: 1.55; color: #1a1c1c; }',
    valid_styles: {
      '*': 'font-family,font-size,color,background-color,text-align,text-decoration,font-weight,font-style,line-height,margin,padding,border,width,height,max-width'
    }
  };

  function mergeConfig(overrides) {
    var server = global.CRM_MAIL_TINYMCE || {};
    var cfg = {};
    var key;
    for (key in DEFAULTS) {
      if (Object.prototype.hasOwnProperty.call(DEFAULTS, key)) {
        cfg[key] = DEFAULTS[key];
      }
    }
    for (key in server) {
      if (Object.prototype.hasOwnProperty.call(server, key)) {
        cfg[key] = server[key];
      }
    }
    overrides = overrides || {};
    for (key in overrides) {
      if (Object.prototype.hasOwnProperty.call(overrides, key)) {
        cfg[key] = overrides[key];
      }
    }
    return cfg;
  }

  function applyDefaultTypography(editor, cfg) {
    var family = cfg.crm_default_font_family || '';
    var size = cfg.crm_default_font_size || '';
    if (!family && !size) {
      return;
    }
    editor.on('init', function () {
      var body = editor.getBody();
      if (!body) {
        return;
      }
      if (family) {
        body.style.fontFamily = family;
      }
      if (size) {
        body.style.fontSize = size;
      }
    });
  }

  /**
   * Wartet auf async geladenes TinyMCE (CDN), ohne die UI zu blockieren.
   * @param {number} [timeoutMs]
   * @returns {Promise<object|null>}
   */
  function whenTinyMceReady(timeoutMs) {
    timeoutMs = typeof timeoutMs === 'number' ? timeoutMs : 12000;
    if (typeof tinymce !== 'undefined') {
      return Promise.resolve(tinymce);
    }
    return new Promise(function (resolve) {
      var start = Date.now();
      var timer = setInterval(function () {
        if (typeof tinymce !== 'undefined') {
          clearInterval(timer);
          resolve(tinymce);
          return;
        }
        if (Date.now() - start >= timeoutMs) {
          clearInterval(timer);
          resolve(null);
        }
      }, 40);
    });
  }

  /**
   * @param {string} selector
   * @param {object} [overrides]
   * @returns {Promise}
   */
  function init(selector, overrides) {
    return whenTinyMceReady().then(function (tm) {
      if (!tm) {
        return null;
      }
      var id = String(selector || '').replace(/^#/, '');
      var existing = tm.get(id);
      if (existing) {
        return existing;
      }
      var cfg = mergeConfig(overrides || {});
      cfg.selector = selector;
      var userSetup = cfg.setup;
      cfg.setup = function (editor) {
        applyDefaultTypography(editor, cfg);
        if (typeof userSetup === 'function') {
          userSetup(editor);
        }
      };
      return tm.init(cfg).then(function (editors) {
        return editors && editors[0] ? editors[0] : tm.get(id);
      });
    });
  }

  global.CrmMailEditor = {
    defaults: DEFAULTS,
    mergeConfig: mergeConfig,
    whenTinyMceReady: whenTinyMceReady,
    init: init
  };
})(window);
