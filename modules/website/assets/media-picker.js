/**
 * Medienbibliothek-Modal (WordPress-Style Picker)
 * WebsiteMediaPicker.open({ mode, onSelect, onSelectMany, title, apiBase })
 */
(function (global) {
  const DEFAULT_API = "media_api.php";

  function esc(s) {
    const d = document.createElement("div");
    d.textContent = s == null ? "" : String(s);
    return d.innerHTML;
  }

  function ensureModal() {
    if (document.getElementById("website-media-picker-root")) return;

    const root = document.createElement("div");
    root.id = "website-media-picker-root";
    root.className = "website-media-picker";
    root.hidden = true;
    root.innerHTML = `
      <div class="website-media-picker__backdrop" data-dismiss></div>
      <div class="website-media-picker__dialog" role="dialog" aria-modal="true" aria-labelledby="wmp-title">
        <div class="website-media-picker__head">
          <h2 id="wmp-title">Medien auswählen</h2>
          <button type="button" class="website-media-picker__close" data-dismiss aria-label="Schließen">×</button>
        </div>
        <div class="website-media-picker__toolbar">
          <input type="search" class="website-media-picker__search" placeholder="Suchen…" id="wmp-search">
          <label class="website-media-picker__upload-label">
            + Hochladen
            <input type="file" id="wmp-upload" accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml">
          </label>
          <p class="website-media-picker__hint" id="wmp-mode-hint"></p>
        </div>
        <div class="website-media-picker__body" id="wmp-body">
          <p class="website-media-picker__loading">Lade Medien…</p>
        </div>
        <div class="website-media-picker__foot">
          <button type="button" class="website-media-picker__btn" data-dismiss>Abbrechen</button>
          <button type="button" class="website-media-picker__btn website-media-picker__btn--primary" id="wmp-confirm" disabled>Übernehmen</button>
        </div>
      </div>`;
    document.body.appendChild(root);

    root.querySelectorAll("[data-dismiss]").forEach((el) => {
      el.addEventListener("click", () => WebsiteMediaPicker.close());
    });

    document.getElementById("wmp-search").addEventListener("input", (e) => {
      WebsiteMediaPicker._filter(e.target.value);
    });

    document.getElementById("wmp-upload").addEventListener("change", (e) => {
      WebsiteMediaPicker._upload(e.target.files[0]);
      e.target.value = "";
    });

    document.getElementById("wmp-confirm").addEventListener("click", () => {
      WebsiteMediaPicker._confirm();
    });

    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && !root.hidden) WebsiteMediaPicker.close();
    });
  }

  const WebsiteMediaPicker = {
    _items: [],
    _filtered: [],
    _selected: new Map(),
    _opts: null,
    _apiBase: DEFAULT_API,

    open(opts) {
      ensureModal();
      this._opts = opts || {};
      this._apiBase = (opts && opts.apiBase) || DEFAULT_API;
      this._selected.clear();
      const mode = opts.mode === "multi" ? "multi" : "single";
      this._opts.mode = mode;

      const root = document.getElementById("website-media-picker-root");
      document.getElementById("wmp-title").textContent = opts.title || "Medien auswählen";
      document.getElementById("wmp-mode-hint").textContent =
        mode === "multi" ? "Mehrere Bilder anklicken, dann „Übernehmen“." : "Ein Bild anklicken oder doppelklicken.";
      document.getElementById("wmp-confirm").textContent = mode === "multi" ? "Auswahl übernehmen" : "Übernehmen";
      document.getElementById("wmp-confirm").disabled = true;
      document.getElementById("wmp-search").value = "";
      root.hidden = false;
      document.body.style.overflow = "hidden";
      this._load();
    },

    close() {
      const root = document.getElementById("website-media-picker-root");
      if (root) root.hidden = true;
      document.body.style.overflow = "";
      this._opts = null;
    },

    _apiUrl(action) {
      const base = this._apiBase.replace(/\?.*$/, "");
      return base + (base.indexOf("?") >= 0 ? "&" : "?") + "action=" + encodeURIComponent(action);
    },

    async _load() {
      const body = document.getElementById("wmp-body");
      body.innerHTML = '<p class="website-media-picker__loading">Lade Medien…</p>';
      try {
        const res = await fetch(this._apiUrl("list"), { credentials: "same-origin" });
        const data = await res.json();
        if (!data.ok) throw new Error(data.message || "Fehler");
        this._items = data.items || [];
        this._filter("");
      } catch (err) {
        body.innerHTML = `<p class="website-media-picker__error">${esc(err.message || "Medien konnten nicht geladen werden.")}</p>`;
      }
    },

    _filter(q) {
      const query = String(q || "")
        .toLowerCase()
        .trim();
      this._filtered = query
        ? this._items.filter(
            (it) =>
              (it.title || "").toLowerCase().includes(query) ||
              (it.original_name || "").toLowerCase().includes(query) ||
              (it.filename || "").toLowerCase().includes(query)
          )
        : this._items.slice();
      this._render();
    },

    _render() {
      const body = document.getElementById("wmp-body");
      if (!this._filtered.length) {
        body.innerHTML =
          '<p class="website-media-picker__empty">Keine Bilder gefunden. Laden Sie oben ein neues Bild hoch.</p>';
        return;
      }
      const grid = document.createElement("div");
      grid.className = "website-media-picker__grid";
      this._filtered.forEach((it) => {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "website-media-picker__item" + (this._selected.has(it.id) ? " is-selected" : "");
        btn.innerHTML = `
          <div class="website-media-picker__thumb">
            <img src="${esc(it.admin_url || it.public_url)}" alt="" loading="lazy">
          </div>
          <div class="website-media-picker__meta">
            <strong>${esc(it.title || it.original_name)}</strong>
            <span>${Math.round((it.file_size || 0) / 1024)} KB</span>
          </div>`;
        btn.addEventListener("click", () => this._toggle(it, btn));
        btn.addEventListener("dblclick", () => {
          if (this._opts.mode === "single") {
            this._selected.clear();
            this._selected.set(it.id, it);
            this._confirm();
          }
        });
        grid.appendChild(btn);
      });
      body.innerHTML = "";
      body.appendChild(grid);
    },

    _toggle(item, btn) {
      if (this._opts.mode === "single") {
        this._selected.clear();
        document.querySelectorAll(".website-media-picker__item.is-selected").forEach((n) => n.classList.remove("is-selected"));
        this._selected.set(item.id, item);
        btn.classList.add("is-selected");
      } else {
        if (this._selected.has(item.id)) {
          this._selected.delete(item.id);
          btn.classList.remove("is-selected");
        } else {
          this._selected.set(item.id, item);
          btn.classList.add("is-selected");
        }
      }
      document.getElementById("wmp-confirm").disabled = this._selected.size === 0;
    },

    _confirm() {
      const items = Array.from(this._selected.values());
      if (!items.length) return;
      const opts = this._opts;
      this.close();
      if (opts.mode === "multi" && typeof opts.onSelectMany === "function") {
        opts.onSelectMany(items);
      } else if (typeof opts.onSelect === "function") {
        opts.onSelect(items[0]);
      }
    },

    async _upload(file) {
      if (!file) return;
      const body = document.getElementById("wmp-body");
      const prev = body.innerHTML;
      body.innerHTML = '<p class="website-media-picker__loading">Wird hochgeladen…</p>';
      try {
        const fd = new FormData();
        fd.append("file", file);
        fd.append("action", "upload");
        const res = await fetch(this._apiUrl("upload"), { method: "POST", body: fd, credentials: "same-origin" });
        const data = await res.json();
        if (!data.ok) throw new Error(data.message || "Upload fehlgeschlagen");
        await this._load();
        if (data.media) {
          if (this._opts.mode === "single") {
            this._selected.clear();
            this._selected.set(data.media.id, data.media);
            document.getElementById("wmp-confirm").disabled = false;
          }
        }
      } catch (err) {
        body.innerHTML = prev;
        alert(err.message || "Upload fehlgeschlagen");
      }
    },
  };

  global.WebsiteMediaPicker = WebsiteMediaPicker;
})(typeof window !== "undefined" ? window : globalThis);
