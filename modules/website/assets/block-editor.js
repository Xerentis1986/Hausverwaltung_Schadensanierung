/**
 * Visueller Block-Editor für CMS-Seiten (sync mit #cms-blocks-json)
 */
(function (global) {
  const TYPE_LABELS = {
    text: "Text",
    image_text: "Bild + Text",
    gallery: "Galerie",
    faq: "FAQ",
    cta: "Call-to-Action",
    snippet: "Snippet",
    form: "Formular",
    references: "Referenzen",
  };

  const PRESETS = {
    text: { type: "text", html: "<p>Neuer Textblock</p>" },
    image_text: { type: "image_text", image: "", title: "Überschrift", text: "<p>Text</p>", image_position: "left" },
    gallery: { type: "gallery", images: [] },
    faq: { type: "faq", items: [{ q: "Frage?", a: "<p>Antwort</p>" }] },
    cta: { type: "cta", title: "Titel", text: "Kurzer Text", button_label: "Mehr erfahren", button_href: "#" },
    snippet: { type: "snippet", snippet_slug: "" },
    form: { type: "form", form_slug: "kontakt" },
    references: { type: "references", limit: 6 },
  };

  function esc(s) {
    const d = document.createElement("div");
    d.textContent = s == null ? "" : String(s);
    return d.innerHTML;
  }

  function BlockEditor(rootEl, hiddenEl, options) {
    this.root = rootEl;
    this.hidden = hiddenEl;
    this.options = options || {};
    this.blocks = [];
    this.dragIdx = null;
    this.load();
    this.render();
  }

  BlockEditor.prototype.load = function () {
    try {
      const data = JSON.parse(this.hidden.value || "[]");
      this.blocks = Array.isArray(data) ? data : [];
    } catch (e) {
      this.blocks = [];
    }
  };

  BlockEditor.prototype.sync = function () {
    this.hidden.value = JSON.stringify(this.blocks);
    this.hidden.dispatchEvent(new Event("change", { bubbles: true }));
  };

  BlockEditor.prototype.add = function (type) {
    if (!PRESETS[type]) return;
    this.blocks.push(JSON.parse(JSON.stringify(PRESETS[type])));
    this.sync();
    this.render();
  };

  BlockEditor.prototype.remove = function (idx) {
    this.blocks.splice(idx, 1);
    this.sync();
    this.render();
  };

  BlockEditor.prototype.move = function (idx, dir) {
    const j = idx + dir;
    if (j < 0 || j >= this.blocks.length) return;
    const t = this.blocks[idx];
    this.blocks[idx] = this.blocks[j];
    this.blocks[j] = t;
    this.sync();
    this.render();
  };

  BlockEditor.prototype.update = function (idx, key, val) {
    if (!this.blocks[idx]) return;
    this.blocks[idx][key] = val;
    this.sync();
  };

  BlockEditor.prototype.pickImage = function (idx, multi) {
    if (typeof WebsiteMediaPicker === "undefined") {
      alert("Medien-Picker nicht geladen.");
      return;
    }
    const self = this;
    WebsiteMediaPicker.open({
      title: multi ? "Bilder wählen" : "Bild wählen",
      mode: multi ? "multi" : "single",
      onSelect(item) {
        self.update(idx, "image", item.public_url);
        self.render();
      },
      onSelectMany(items) {
        const urls = items.map((it) => it.public_url).filter(Boolean);
        const block = self.blocks[idx];
        if (block && block.type === "gallery") {
          block.images = (block.images || []).concat(urls);
          self.sync();
          self.render();
        }
      },
    });
  };

  BlockEditor.prototype.renderField = function (idx, block) {
    const t = block.type;
    let html = "";

    if (t === "text") {
      html += `<label>HTML-Inhalt</label><textarea class="cms-block-rich" data-idx="${idx}" data-key="html">${esc(block.html || "")}</textarea>`;
    } else if (t === "image_text") {
      html += `<label>Bild</label><div style="display:flex;gap:6px;"><input data-idx="${idx}" data-key="image" value="${esc(block.image || "")}" /><button type="button" class="btn btn-sm btn-secondary" data-pick="${idx}">Medien</button></div>`;
      html += `<label>Überschrift</label><input data-idx="${idx}" data-key="title" value="${esc(block.title || "")}" />`;
      html += `<label>Text (HTML)</label><textarea class="cms-block-rich" data-idx="${idx}" data-key="text">${esc(block.text || "")}</textarea>`;
      html += `<label>Bildposition</label><select data-idx="${idx}" data-key="image_position"><option value="left"${block.image_position !== "right" ? " selected" : ""}>Links</option><option value="right"${block.image_position === "right" ? " selected" : ""}>Rechts</option></select>`;
    } else if (t === "gallery") {
      html += `<label>Bilder</label><button type="button" class="btn btn-sm btn-secondary" data-pick-gallery="${idx}">+ Aus Medienbibliothek</button>`;
      html += `<div class="cms-block-gallery-thumbs">${(block.images || []).map((u, i) => `<span><img src="${esc(u)}" alt=""><button type="button" class="btn btn-sm" data-rm-img="${idx}" data-img-i="${i}">✕</button></span>`).join("")}</div>`;
    } else if (t === "faq") {
      html += `<div class="cms-block-faq-list">${(block.items || []).map((it, fi) => `
        <div class="cms-block-faq-item">
          <label>Frage</label><input data-idx="${idx}" data-faq-i="${fi}" data-faq-key="q" value="${esc(it.q || "")}" />
          <label>Antwort (HTML)</label><textarea class="cms-block-rich" data-idx="${idx}" data-faq-i="${fi}" data-faq-key="a">${esc(it.a || "")}</textarea>
          <button type="button" class="btn btn-sm btn-secondary" data-rm-faq="${idx}" data-faq-i="${fi}">Entfernen</button>
        </div>`).join("")}</div>`;
      html += `<button type="button" class="btn btn-sm btn-secondary" data-add-faq="${idx}">+ Frage</button>`;
    } else if (t === "cta") {
      ["title", "text", "button_label", "button_href"].forEach((k) => {
        const lab = { title: "Titel", text: "Text", button_label: "Button-Text", button_href: "Button-Link" }[k];
        html += `<label>${lab}</label><input data-idx="${idx}" data-key="${k}" value="${esc(block[k] || "")}" />`;
      });
    } else if (t === "snippet") {
      const opts = (this.options.snippets || []).map((s) => `<option value="${esc(s.slug)}"${block.snippet_slug === s.slug ? " selected" : ""}>${esc(s.title)} (${esc(s.slug)})</option>`).join("");
      html += `<label>Snippet</label><select data-idx="${idx}" data-key="snippet_slug"><option value="">— wählen —</option>${opts}</select>`;
    } else if (t === "form") {
      const opts = (this.options.forms || []).map((f) => `<option value="${esc(f.slug)}"${block.form_slug === f.slug ? " selected" : ""}>${esc(f.title)}</option>`).join("");
      html += `<label>Formular</label><select data-idx="${idx}" data-key="form_slug">${opts}</select>`;
    } else if (t === "references") {
      html += `<label>Anzahl (max. 24)</label><input type="number" min="1" max="24" data-idx="${idx}" data-key="limit" value="${parseInt(block.limit, 10) || 6}" />`;
    }
    return html;
  };

  BlockEditor.prototype.render = function () {
    const self = this;
    if (typeof tinymce !== "undefined") {
      tinymce.remove(".cms-block-editor textarea.cms-block-rich");
    }
    let toolbar = '<div class="cms-block-editor__toolbar">';
    Object.keys(PRESETS).forEach((type) => {
      toolbar += `<button type="button" class="btn btn-sm btn-secondary" data-add-type="${type}">+ ${TYPE_LABELS[type] || type}</button>`;
    });
    toolbar += "</div>";

    const list =
      this.blocks.length === 0
        ? '<p class="cms-block-editor__empty">Noch keine Blöcke — oben einen Block hinzufügen.</p>'
        : this.blocks
            .map((block, idx) => {
              return `<div class="cms-block-card" draggable="true" data-card-idx="${idx}">
                <div class="cms-block-card__head">
                  <span class="cms-block-card__type">${esc(TYPE_LABELS[block.type] || block.type)}</span>
                  <div class="cms-block-card__actions">
                    <button type="button" class="btn btn-sm btn-secondary" data-move="${idx}" data-dir="-1" title="Nach oben">↑</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-move="${idx}" data-dir="1" title="Nach unten">↓</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-remove="${idx}" title="Löschen">✕</button>
                  </div>
                </div>
                <div class="cms-block-card__body">${this.renderField(idx, block)}</div>
              </div>`;
            })
            .join("");

    this.root.innerHTML =
      toolbar +
      `<div class="cms-block-editor__list" id="cms-block-list">${list}</div>` +
      `<details class="cms-block-editor__advanced"><summary>JSON (Experten)</summary><textarea class="cms-block-editor__json" id="cms-blocks-json-advanced" rows="4"></textarea></details>`;

    const adv = document.getElementById("cms-blocks-json-advanced");
    if (adv) {
      adv.value = this.hidden.value;
      adv.onchange = () => {
        self.hidden.value = adv.value;
        self.load();
        self.render();
      };
    }

    this.root.querySelectorAll("[data-add-type]").forEach((btn) => {
      btn.onclick = () => self.add(btn.getAttribute("data-add-type"));
    });
    this.root.querySelectorAll("[data-remove]").forEach((btn) => {
      btn.onclick = () => self.remove(parseInt(btn.getAttribute("data-remove"), 10));
    });
    this.root.querySelectorAll("[data-move]").forEach((btn) => {
      btn.onclick = () => self.move(parseInt(btn.getAttribute("data-move"), 10), parseInt(btn.getAttribute("data-dir"), 10));
    });
    this.root.querySelectorAll("[data-idx][data-key]").forEach((el) => {
      if (el.classList.contains("cms-block-rich")) return;
      el.oninput = () => self.update(parseInt(el.getAttribute("data-idx"), 10), el.getAttribute("data-key"), el.value);
    });
    this.root.querySelectorAll("[data-idx][data-faq-key]").forEach((el) => {
      if (el.classList.contains("cms-block-rich")) return;
      el.oninput = () => {
        const idx = parseInt(el.getAttribute("data-idx"), 10);
        const fi = parseInt(el.getAttribute("data-faq-i"), 10);
        const key = el.getAttribute("data-faq-key");
        if (self.blocks[idx] && self.blocks[idx].items && self.blocks[idx].items[fi]) {
          self.blocks[idx].items[fi][key] = el.value;
          self.sync();
        }
      };
    });
    this.root.querySelectorAll("[data-pick]").forEach((btn) => {
      btn.onclick = () => self.pickImage(parseInt(btn.getAttribute("data-pick"), 10), false);
    });
    this.root.querySelectorAll("[data-pick-gallery]").forEach((btn) => {
      btn.onclick = () => self.pickImage(parseInt(btn.getAttribute("data-pick-gallery"), 10), true);
    });
    this.root.querySelectorAll("[data-rm-img]").forEach((btn) => {
      btn.onclick = () => {
        const idx = parseInt(btn.getAttribute("data-rm-img"), 10);
        const ii = parseInt(btn.getAttribute("data-img-i"), 10);
        if (self.blocks[idx] && self.blocks[idx].images) {
          self.blocks[idx].images.splice(ii, 1);
          self.sync();
          self.render();
        }
      };
    });
    this.root.querySelectorAll("[data-add-faq]").forEach((btn) => {
      btn.onclick = () => {
        const idx = parseInt(btn.getAttribute("data-add-faq"), 10);
        if (!self.blocks[idx].items) self.blocks[idx].items = [];
        self.blocks[idx].items.push({ q: "Neue Frage?", a: "<p>Antwort</p>" });
        self.sync();
        self.render();
      };
    });
    this.root.querySelectorAll("[data-rm-faq]").forEach((btn) => {
      btn.onclick = () => {
        const idx = parseInt(btn.getAttribute("data-rm-faq"), 10);
        const fi = parseInt(btn.getAttribute("data-faq-i"), 10);
        self.blocks[idx].items.splice(fi, 1);
        self.sync();
        self.render();
      };
    });

    const listEl = document.getElementById("cms-block-list");
    if (listEl) {
      listEl.querySelectorAll(".cms-block-card").forEach((card) => {
        card.addEventListener("dragstart", (e) => {
          self.dragIdx = parseInt(card.getAttribute("data-card-idx"), 10);
          card.classList.add("is-dragging");
          e.dataTransfer.effectAllowed = "move";
        });
        card.addEventListener("dragend", () => {
          card.classList.remove("is-dragging");
          self.dragIdx = null;
        });
        card.addEventListener("dragover", (e) => {
          e.preventDefault();
          const targetIdx = parseInt(card.getAttribute("data-card-idx"), 10);
          if (self.dragIdx === null || self.dragIdx === targetIdx) return;
          const dragged = self.blocks[self.dragIdx];
          self.blocks.splice(self.dragIdx, 1);
          self.blocks.splice(targetIdx, 0, dragged);
          self.dragIdx = targetIdx;
          self.sync();
          self.render();
        });
      });
    }

    this.initRichEditors();
  };

  BlockEditor.prototype.initRichEditors = function () {
    const self = this;
    if (typeof tinymce === "undefined") return;
    this.root.querySelectorAll("textarea.cms-block-rich").forEach((ta) => {
      const id = "cms-be-" + Math.random().toString(36).slice(2);
      ta.id = id;
      if (tinymce.get(id)) return;
      tinymce.init({
        target: ta,
        height: 220,
        menubar: false,
        plugins: "link lists code",
        toolbar: "undo redo | bold italic | bullist numlist | link | code",
        setup(editor) {
          editor.on("change input undo redo", () => {
            const el = editor.targetElm;
            const idx = parseInt(el.getAttribute("data-idx"), 10);
            const key = el.getAttribute("data-key");
            const faqKey = el.getAttribute("data-faq-key");
            const faqI = el.getAttribute("data-faq-i");
            const val = editor.getContent();
            if (faqKey && faqI != null) {
              const fi = parseInt(faqI, 10);
              if (self.blocks[idx] && self.blocks[idx].items && self.blocks[idx].items[fi]) {
                self.blocks[idx].items[fi][faqKey] = val;
                self.sync();
              }
            } else if (key) {
              self.update(idx, key, val);
            }
          });
        },
      });
    });
  };

  BlockEditor.init = function (options) {
    const hidden = document.getElementById("cms-blocks-json");
    const root = document.getElementById("cms-block-editor");
    if (!hidden || !root) return null;
    return new BlockEditor(root, hidden, options);
  };

  global.CmsBlockEditor = BlockEditor;
})(typeof window !== "undefined" ? window : globalThis);
