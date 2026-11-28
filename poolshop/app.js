(function () {
  const DEFAULT_SHOP_API_KEY = "7f2c9ae4b8d1e03f6a5c4b2918e0d7f6a5b4c39281706e5d4c3b2a1908f7e6d";
  /** Hero-Slider (Stitch / Tailwind-Referenz). */
  const HERO_SLIDE_IMAGES = [
    "https://lh3.googleusercontent.com/aida-public/AB6AXuAQJ8fhL5Qg_e3rk4oWvtQfxQiO53gkG1Q3AZPIJ4fN5F8-ItoAj-1LtDdrjmgBPePwHySNh9Y2kYF0q-zLgVTkeLeSg3l22l6bqNYLn5qL3qXojZPyZ-2_sRd_zUCDr5HDUXsy3RuGMJpAwT16sdevTAEEVVVWH3HB75AUBhX03qUoM07LUj453T8wmL-46HvzCmVfgKwFiWM6toK_RikFpSUf_XeecxdputSrE4i4mxUARncdoRssqqkLwFeKATCgwlpHX5r_CXVb",
    "https://lh3.googleusercontent.com/aida-public/AB6AXuD1IYbK_RT4VfVkP4pAAZr6DWFp0B6W3ufx1m9d5iszlmhu3AGoyJYpRXodgbK7yPLm4NOEHORY5Qa_20sHJnpfUNfwsSsv6Z1AwnNKfZgGuBkxqJljgubopy9EzkfxfXdzRudZG3iQ0HtQRxUWXNTWDmNGwCi20tV6i-7MK3RaVOeUnOCHKs5nYm-IE-i3VJUfpMO5HXbtgizB2NuC_vz4lZ6Cm8BMROe5pkwMdpGqQnuFZgKeOvIRXnhgK0_4ti0JkKLTsEGAcsom",
    "https://lh3.googleusercontent.com/aida-public/AB6AXuAS8LW9mlCA3iIbUVSdWXT7tremjVuyRa1GIePZ8qcJSwaImGv8hrKyNkvM-DcJRFgYFWG9Lpe6HMolfe_2vnbJKcDf8VkTOTBL3pMUnpx4GXMgIX_Jc8nbyX-mo4rspxOOgEDUNhjbQXZcwkwQk1ZHAnbHZdAybGcN22zomHFYqbq_lTGN3g6QQQ1ZsXEw4KGwPRpwedFpcKb6fUmzbmsNsxGZz4BsJY_CNGpCWgQ0kP2PD_kqgj-_ZepY439hlxxKGytu6ZgOuP-H",
  ];
  /** Kachel-Bilder wie im Referenz-Grid, wenn die API kein tile_image liefert. */
  const TILE_FALLBACK_IMAGES = [
    "https://lh3.googleusercontent.com/aida-public/AB6AXuAS8LW9mlCA3iIbUVSdWXT7tremjVuyRa1GIePZ8qcJSwaImGv8hrKyNkvM-DcJRFgYFWG9Lpe6HMolfe_2vnbJKcDf8VkTOTBL3pMUnpx4GXMgIX_Jc8nbyX-mo4rspxOOgEDUNhjbQXZcwkwQk1ZHAnbHZdAybGcN22zomHFYqbq_lTGN3g6QQQ1ZsXEw4KGwPRpwedFpcKb6fUmzbmsNsxGZz4BsJY_CNGpCWgQ0kP2PD_kqgj-_ZepY439hlxxKGytu6ZgOuP-H",
    "https://lh3.googleusercontent.com/aida-public/AB6AXuD1IYbK_RT4VfVkP4pAAZr6DWFp0B6W3ufx1m9d5iszlmhu3AGoyJYpRXodgbK7yPLm4NOEHORY5Qa_20sHJnpfUNfwsSsv6Z1AwnNKfZgGuBkxqJljgubopy9EzkfxfXdzRudZG3iQ0HtQRxUWXNTWDmNGwCi20tV6i-7MK3RaVOeUnOCHKs5nYm-IE-i3VJUfpMO5HXbtgizB2NuC_vz4lZ6Cm8BMROe5pkwMdpGqQnuFZgKeOvIRXnhgK0_4ti0JkKLTsEGAcsom",
    "https://lh3.googleusercontent.com/aida-public/AB6AXuCm0F6sP5Y6aWceL7fAdacKZcPQVT6aTiEKitYnmmZsak8NRh0N4CQarGbTp6m-QUBlGuZBR5R3q_WPvBVv3WnvepmpROCr4oln_Qn_AxsC-bhhWBC-HSZViz8FqP7AthFix6-95Xhc5NR8xcmgqpcSaILouKZb4seG1mck85LDF8U5lJr2UJVDR5lDjclSEA3ngn-6uH0yyVqenD0pEMG4Vg-G_jnY0kPXTGKRcYdIdi6Qq-SAYWSHRa_dbTylAVKhxiGnCZGarG41",
    "https://lh3.googleusercontent.com/aida-public/AB6AXuAgmlUeOXtrx-eRRf5MvcQsBpqQGO02oX4QBseNy-4DnIDlCp6Gn-5K7fuJtkF3VRGDnAkginBzm4m5i20CIaKgrMudtJBPillRvcdXcUaaq7L_vpFA-dV7CP6e5U_vKwSsvxbIuyJrkm-JyRG-LnIuUQNzMTOuB5JfNiV15FpkoStDVH-iqg3IxsiJiLbpyVOMaQ742yv6gCRoFiNvLq3RCUOKlpnPR6xrxzbv093ICUveoqty8NyCIvmKGrFlYH1a-jCUUe_LeHMY",
    "https://lh3.googleusercontent.com/aida-public/AB6AXuAG3RbpMNMSKMQTH9Ih8QtVHZn6gJEySmIJNs891GVZ-OHxNBDOS-EMMI0pSn36QIWCkAeEHCyVoWQG_x-u86F8T9Ep9fLSK5oHngF5pkCNkqI0fw1b1lSlCJMLaSQnFsvxsyM8_8X5LWu_8Sp4Tj_E0oR6LjC_cAR4JEeYpezS_8p58OltUrw6BERZFeMlmCCqgqeRDfYXebwAOg-OobxfDRi3UzaCA4y6EiHmbEfjCUHy4YzyGnB0mTne-1_I7dRwEVpumgE5ZL_d",
    "https://lh3.googleusercontent.com/aida-public/AB6AXuBXIqO4r9YA7pfJ6COOkGrdiWrUDVW0mraOnqYkevfHAVi3NT2m-Ll3l6TJmeHxgTJR8x6_2O8cB4KxKlyrlCiR5LKq6gRlC3-2aX4XLdMgwHUfk5Y8k2-ZwyY7FAQMKa9fafwXR2tEElqisCziLbGgwRfEN-8ciBQqjVPHd-as4uxbTjWQhCt3GHdv6IsIO5u8zaFRHxD5cH7nAuyqYV20R7y30k2I58y1-brTk4aasIslYCKB4rXqq8hKtzpngg82HDRrt_sXXSeg",
  ];
  /** Interaktive Karte (Kontakt / Standort). */
  const CONTACT_MAP_QUERY = encodeURIComponent("Schubertgasse 6c, 3435 Erpersdorf, Austria");
  const CONTACT_MAP_EMBED = `https://www.google.com/maps?q=${CONTACT_MAP_QUERY}&output=embed`;
  const CONTACT_MAP_LINK = `https://www.google.com/maps/search/?api=1&query=${CONTACT_MAP_QUERY}`;
  /** Kontakt-E-Mail für mailto-Fallback (mit Footer abgleichen). */
  const CONTACT_MAILTO = "office@codekreativ.at";
  /** Standard-Key-Visual (erstes Slider-Bild). */
  const DEFAULT_HERO_IMAGE = HERO_SLIDE_IMAGES[0];

  let plHeroSliderTimer = null;
  function clearPlHeroSlider() {
    if (plHeroSliderTimer) {
      clearInterval(plHeroSliderTimer);
      plHeroSliderTimer = null;
    }
  }

  function initPlHeroSlider(root) {
    if (!root) return;
    const slides = root.querySelectorAll(".pl-hero-slider__slide");
    const dots = root.querySelectorAll(".pl-hero-slider__dot");
    if (!slides.length) return;
    let idx = 0;
    function show(i) {
      idx = (i + slides.length) % slides.length;
      slides.forEach((s, j) => s.classList.toggle("pl-hero-slider__slide--active", j === idx));
      dots.forEach((d, j) => {
        const on = j === idx;
        d.classList.toggle("pl-hero-slider__dot--active", on);
        d.setAttribute("aria-selected", on ? "true" : "false");
      });
    }
    function arm() {
      clearPlHeroSlider();
      plHeroSliderTimer = setInterval(() => show(idx + 1), 5000);
    }
    dots.forEach((d, j) => {
      d.addEventListener("click", () => {
        show(j);
        arm();
      });
    });
    show(0);
    arm();
  }
  const cfg = window.POOLSHOP || {};
  const apiUrl = cfg.apiUrl || "../api/shop/v1.php";
  const apiKey = cfg.apiKey || DEFAULT_SHOP_API_KEY;

  function nav(path, query) {
    if (window.PLRouter) {
      PLRouter.navigate(path || "/", query);
      return;
    }
    location.hash = (path || "").replace(/^\//, "");
  }

  function pageHref(slug) {
    return window.PLRouter ? PLRouter.href("/page/" + slug) : "#page/" + slug;
  }

  function configHref(slug) {
    return window.PLRouter ? PLRouter.href("/" + slug) : "#" + slug;
  }

  function homeHref() {
    return window.PLRouter ? PLRouter.href("/") : "#";
  }

  function referencesHref() {
    return window.PLRouter ? PLRouter.href("/referenzen") : "#referenzen";
  }

  function resolveMediaUrl(url) {
    const raw = String(url || "").trim();
    if (!raw) return "";
    if (/^https?:\/\//i.test(raw)) return raw;
    const base = (CMS && CMS.site && CMS.site.media_base_url) || "";
    if (!base) return raw;
    let path = raw.replace(/\\/g, "/");
    while (path.indexOf("../") === 0) path = path.slice(3);
    path = path.replace(/^\/+/, "");
    return base.replace(/\/+$/, "") + "/" + path;
  }

  let CONFIG = null;
  let CMS = null;
  /** @type {{enabled:boolean,deposit_mode:string,deposit_percent:number,deposit_fixed:number,deposit_max:number,label:string}|null} */
  let MOLLIE = null;
  let CURRENT_LOCALE = localStorage.getItem("pl_locale") || "de";
  let HOME_VARIANT = localStorage.getItem("pl_home_variant") || "";
  /** @type {Record<string,string>|null} */
  let LAST_PAGE_TRANSLATIONS = null;
  /** @type {{ slug: string, category: object, poolId: number, packageId: number, extras: number[], L: number, W: number, D: number } | null} */
  let CFG_STATE = null;

  async function api(action, payload) {
    let res;
    try {
      res = await fetch(apiUrl, {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-Shop-Api-Key": apiKey },
        body: JSON.stringify({ action, ...payload }),
      });
    } catch (_e) {
      throw new Error(
        "Verbindung zur Shop-API fehlgeschlagen: " +
          apiUrl +
          ". Prüfen Sie config.js (apiUrl), ob die Seite über HTTPS läuft, und ob api/shop/v1.php auf dem CRM erreichbar ist (CORS)."
      );
    }
    const raw = await res.text();
    let data = {};
    try {
      data = raw ? JSON.parse(raw) : {};
    } catch (_e) {
      const preview = raw ? String(raw).replace(/\s+/g, " ").trim().slice(0, 280) : "(leer)";
      throw new Error(
        "Ungültige Server-Antwort (kein JSON). Antwort von " +
          apiUrl +
          ": " +
          preview
      );
    }
    if (!res.ok || data.ok !== true) {
      throw new Error(data.message || data.error || "API-Fehler");
    }
    return data;
  }

  function parseRoute() {
    const pathRaw = window.PLRouter ? PLRouter.getRoutePath() : (location.hash || "").replace(/^#\/?/, "");
    const pathPart = String(pathRaw || "/")
      .replace(/^\//, "")
      .replace(/\/$/, "");
    const searchStr = window.PLRouter ? PLRouter.getRouteSearch() : "";
    const qSource = searchStr || (pathPart.indexOf("?") >= 0 ? "?" + pathPart.split("?").slice(1).join("?") : "");
    const cleanPath = pathPart.indexOf("?") >= 0 ? pathPart.split("?")[0] : pathPart;
    const params = new URLSearchParams(qSource.replace(/^\?/, ""));
    if (!cleanPath) return { type: "home" };
    if (cleanPath === "news") return { type: "news" };
    if (cleanPath === "referenzen") return { type: "references" };
    if (window.PLWebShop) {
      const shopRoute = window.PLWebShop.parseShopRoute(cleanPath, params);
      if (shopRoute) return shopRoute;
    }
    if (cleanPath.indexOf("page/") === 0) {
      return {
        type: "page",
        slug: cleanPath.slice(5),
        preview: params.get("preview"),
        staging: params.get("staging"),
        livePreview: params.get("live_preview") === "1",
      };
    }
    if (findCategory(cleanPath)) {
      return { type: "configurator", slug: cleanPath };
    }
    return { type: "unknown", slug: cleanPath };
  }

  function parseSlug() {
    const r = parseRoute();
    return r.type === "configurator" ? r.slug : "";
  }

  function findCategory(slug) {
    if (!CONFIG || !slug) return null;
    return CONFIG.categories.find((c) => c.slug === slug) || null;
  }

  function buildReferenceCardHtml(ref) {
    const imgs =
      ref.images && ref.images.length
        ? ref.images.map(resolveMediaUrl)
        : ref.image || ref.featured_image
          ? [resolveMediaUrl(ref.image || ref.featured_image)]
          : [];
    const img = imgs[0] || "";
    const href = ref.slug ? pageHref(ref.slug) : ref.href ? (ref.href.indexOf("/") === 0 && window.PLRouter ? PLRouter.href(ref.href) : ref.href) : homeHref();
    const title = ref.title || "Referenzprojekt";
    const excerpt = ref.excerpt || ref.project_address || "";
    const meta =
      ref.project_number || ref.end_date
        ? `<p class="pl-ref-card__meta">${[
            ref.project_number ? escapeHtml(ref.project_number) : "",
            ref.end_date ? escapeHtml(String(ref.end_date).slice(0, 10)) : "",
          ]
            .filter(Boolean)
            .join(" · ")}</p>`
        : "";
    const media = img
      ? `<img src="${escapeHtml(img)}" alt="" class="pl-ref-card__img" loading="lazy">`
      : `<div class="pl-ref-card__placeholder" aria-hidden="true"><span class="material-symbols-outlined">photo_camera</span></div>`;
    return `<article class="pl-ref-card pl-ref-card--modern">
      <a href="${escapeHtml(href)}" data-href="${escapeHtml(href)}" class="pl-ref-card__link">
        <div class="pl-ref-card__media">${media}<span class="pl-ref-card__badge">Referenz</span></div>
        <div class="pl-ref-card__body">
          <h3>${escapeHtml(title)}</h3>
          ${meta}
          ${excerpt ? `<p class="pl-ref-card__excerpt">${escapeHtml(excerpt)}</p>` : ""}
          <span class="pl-ref-card__more">${escapeHtml(uiString("ref_details", "Details ansehen"))} <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></span>
        </div>
      </a>
    </article>`;
  }

  function buildReferencesGridHtml(refs) {
    return (refs || []).map(buildReferenceCardHtml).join("");
  }

  function wireDataHrefLinks(container) {
    container.querySelectorAll("a[data-href]").forEach((a) => {
      a.addEventListener("click", (e) => {
        e.preventDefault();
        navigateFromHref(a.getAttribute("data-href") || "#");
      });
    });
  }

  function debounce(fn, ms) {
    let t;
    return function () {
      clearTimeout(t);
      t = setTimeout(() => fn.apply(this, arguments), ms);
    };
  }

  async function loadConfig() {
    const data = await api("config", {
      locale: CURRENT_LOCALE,
      homepage_variant: HOME_VARIANT || undefined,
    });
    CONFIG = data.config;
    CMS = data.cms || null;
    MOLLIE = data.mollie || (CONFIG && CONFIG.mollie) || null;
    if (CMS && CMS.site && CMS.site.locale_switcher_enabled === false) {
      const def = CMS.site.default_locale || "de";
      if (CURRENT_LOCALE !== def) {
        CURRENT_LOCALE = def;
        return loadConfig();
      }
    } else if (CMS && CMS.site && CMS.site.default_locale && !localStorage.getItem("pl_locale")) {
      CURRENT_LOCALE = CMS.site.default_locale;
    }
    window.__PL_SOURCE_LOCALE = (CMS && CMS.site && CMS.site.default_locale) || "de";
    const variants = (CMS && CMS.site && CMS.site.homepage_variants) || {};
    const variantKeys = Object.keys(variants);
    if (!HOME_VARIANT && variantKeys.length > 0) {
      HOME_VARIANT = variantKeys[Math.floor(Math.random() * variantKeys.length)];
      localStorage.setItem("pl_home_variant", HOME_VARIANT);
      return loadConfig();
    }
    document.documentElement.lang = CURRENT_LOCALE;
    renderSiteChrome();
    applyTheme();
    applySeoDefaults();
    applyHreflangLinks();
    injectSchemaLocalBusiness();
    showCookieBanner();
    if (parseRoute().livePreview) {
      window.addEventListener("message", onEditorPreviewMessage);
    }
  }

  function onEditorPreviewMessage(ev) {
    if (!ev.data || ev.data.type !== "cms-live-preview") return;
    const app = document.getElementById("app");
    if (!app) return;
    const page = ev.data.page;
    if (!page) return;
    renderLivePreviewPage(app, page);
  }

  function renderLivePreviewPage(container, page) {
    container.innerHTML = `
      <div class="pl-wrap pl-config-layout">
        <div class="pl-main">
          <div class="pl-alert pl-alert--warn">Live-Vorschau (ungespeichert)</div>
          <article class="pl-panel pl-rich pl-legal-doc">
            <h1 class="pl-section-title">${escapeHtml(page.title || "")}</h1>
            ${page.excerpt ? `<p class="pl-muted">${escapeHtml(page.excerpt)}</p>` : ""}
            <div class="pl-cms-body">${page.content_html || ""}</div>
          </article>
        </div>
      </div>`;
  }

  function uiString(key, fallback) {
    const ui = (CMS && CMS.ui_strings) || (CONFIG && CONFIG.ui_strings) || {};
    return ui[key] != null && String(ui[key]).trim() !== "" ? String(ui[key]) : fallback;
  }

  function analyticsAllowed() {
    return localStorage.getItem("pl_cookie_analytics") === "1";
  }

  async function trackPageView(slug) {
    if (!analyticsAllowed()) return;
    const s = slug == null ? "" : String(slug).trim();
    if (!s) return;
    try {
      await api("track", { event_type: "page_view", page_slug: s, locale: CURRENT_LOCALE });
    } catch (_) {}
  }

  function injectSchema(id, data) {
    if (!data) return;
    let el = document.getElementById("pl-schema-" + id);
    if (!el) {
      el = document.createElement("script");
      el.type = "application/ld+json";
      el.id = "pl-schema-" + id;
      document.head.appendChild(el);
    }
    el.textContent = JSON.stringify(data);
  }

  function injectSchemaLocalBusiness() {
    const site = siteData();
    injectSchema("localbusiness", {
      "@context": "https://schema.org",
      "@type": "LocalBusiness",
      name: site.site_name || "MasterDesk",
      description: site.tagline || "",
      email: site.contact_email || CONTACT_MAILTO,
      telephone: site.contact_phone || undefined,
      address: site.contact_street
        ? { "@type": "PostalAddress", streetAddress: site.contact_street, addressCountry: "AT" }
        : undefined,
    });
  }

  function injectSchemaFaq(items) {
    if (!items || !items.length) {
      const old = document.getElementById("pl-schema-faq");
      if (old) old.remove();
      return;
    }
    injectSchema("faq", {
      "@context": "https://schema.org",
      "@type": "FAQPage",
      mainEntity: items.map((it) => ({
        "@type": "Question",
        name: it.q,
        acceptedAnswer: { "@type": "Answer", text: it.a },
      })),
    });
  }

  async function switchLocale(code) {
    if (!code || code === CURRENT_LOCALE) return;
    const route = parseRoute();
    if (route.type === "page" && route.slug && LAST_PAGE_TRANSLATIONS && LAST_PAGE_TRANSLATIONS[code]) {
      CURRENT_LOCALE = code;
      localStorage.setItem("pl_locale", code);
      nav("/page/" + LAST_PAGE_TRANSLATIONS[code]);
      return;
    }
    CURRENT_LOCALE = code;
    localStorage.setItem("pl_locale", code);
    document.documentElement.lang = code;
    const app = document.getElementById("app");
    if (app) app.innerHTML = '<p class="pl-wrap pl-loading">Sprache wird geladen…</p>';
    try {
      const data = await api("config", { locale: code });
      CONFIG = data.config;
      CMS = data.cms || null;
      MOLLIE = data.mollie || (CONFIG && CONFIG.mollie) || null;
      MOLLIE = data.mollie || (CONFIG && CONFIG.mollie) || null;
      window.__PL_SOURCE_LOCALE = (CMS && CMS.site && CMS.site.default_locale) || "de";
      renderSiteChrome();
      applyTheme();
      injectSchemaLocalBusiness();
      renderApp();
      if (window.PLShopI18n) window.PLShopI18n.retranslate();
    } catch (e) {
      if (app) {
        app.innerHTML = `<div class="pl-wrap"><div class="pl-alert pl-alert--err">${escapeHtml(e.message)}</div></div>`;
      }
    }
  }

  function renderLocaleSwitcher() {
    const host = document.getElementById("pl-locale-switcher");
    if (!host) return;
    const site = siteData();
    if (site.locale_switcher_enabled === false) {
      host.innerHTML = "";
      host.hidden = true;
      return;
    }
    const locales = site.locales && typeof site.locales === "object" ? site.locales : { de: "Deutsch" };
    const keys = Object.keys(locales);
    if (keys.length <= 1) {
      host.innerHTML = "";
      host.hidden = true;
      return;
    }
    host.hidden = false;
    const opts = keys
      .map(
        (k) =>
          `<option value="${escapeHtml(k)}"${k === CURRENT_LOCALE ? " selected" : ""}>${escapeHtml(locales[k] || k)}</option>`
      )
      .join("");
    host.innerHTML = `<select class="pl-locale-switcher__select" id="pl-locale-select" aria-label="Sprache wählen">${opts}</select>`;
    document.getElementById("pl-locale-select")?.addEventListener("change", (e) => switchLocale(e.target.value));
  }

  function applyTheme() {
    const theme = (CMS && CMS.site && CMS.site.theme) || {};
    const root = document.documentElement;
    if (theme.primary_color) root.style.setProperty("--pl-primary", theme.primary_color);
    if (theme.accent_color) root.style.setProperty("--pl-accent", theme.accent_color);
    if (theme.font_family) document.body.style.fontFamily = theme.font_family;
  }

  function applySeoDefaults() {
    const site = siteData();
    let meta = document.querySelector('meta[name="robots"]');
    if (!meta) {
      meta = document.createElement("meta");
      meta.name = "robots";
      document.head.appendChild(meta);
    }
    meta.content = site.seo_robots || "index, follow";
  }

  function setPageSeo(page) {
    if (!page) return;
    document.title = (page.meta_title || page.title) + " – MasterDesk";
    const desc = page.meta_description || page.excerpt || "";
    let m = document.querySelector('meta[name="description"]');
    if (!m) {
      m = document.createElement("meta");
      m.name = "description";
      document.head.appendChild(m);
    }
    m.content = desc;
    const og = page.og_image || page.featured_image || "";
    if (og) {
      let ogm = document.querySelector('meta[property="og:image"]');
      if (!ogm) {
        ogm = document.createElement("meta");
        ogm.setAttribute("property", "og:image");
        document.head.appendChild(ogm);
      }
      ogm.content = og;
    }
  }

  function showCookieBanner() {
    const site = siteData();
    if (!site.cookie_enabled || localStorage.getItem("pl_cookie_essential") === "1") return;
    if (document.getElementById("pl-cookie-banner")) return;
    const analyticsOn = site.cookie_analytics_enabled === true;
    const bar = document.createElement("div");
    bar.id = "pl-cookie-banner";
    bar.className = "pl-cookie-banner";
    bar.innerHTML =
      '<div class="pl-wrap pl-cookie-banner__inner"><div class="pl-cookie-banner__text"><p>' +
      escapeHtml(site.cookie_text || "Cookies") +
      (analyticsOn
        ? "</p><p class=\"pl-cookie-banner__sub\">" + escapeHtml(site.cookie_analytics_text || "Statistik-Cookies helfen uns, die Website zu verbessern.") + "</p>"
        : "") +
      '</div><div class="pl-cookie-banner__actions">' +
      (analyticsOn
        ? '<label class="pl-cookie-opt"><input type="checkbox" id="pl-cookie-analytics-opt"> Statistik</label>'
        : "") +
      '<button type="button" class="pl-btn pl-btn--secondary" id="pl-cookie-essential">Nur notwendige</button>' +
      '<button type="button" class="pl-btn pl-btn--primary" id="pl-cookie-accept">Alle akzeptieren</button></div></div>';
    document.body.appendChild(bar);
    const save = (all) => {
      localStorage.setItem("pl_cookie_essential", "1");
      localStorage.setItem("pl_cookie_ok", "1");
      if (all || (analyticsOn && document.getElementById("pl-cookie-analytics-opt")?.checked)) {
        localStorage.setItem("pl_cookie_analytics", "1");
      } else {
        localStorage.removeItem("pl_cookie_analytics");
      }
      bar.remove();
    };
    document.getElementById("pl-cookie-essential").onclick = () => save(false);
    document.getElementById("pl-cookie-accept").onclick = () => save(true);
  }

  function checkRedirect(route) {
    const map = (CMS && CMS.redirects) || {};
    if (route.type === "page") {
      const key = "page/" + route.slug;
      if (map[key]) {
        const target = map[key].replace(/^#/, "");
        if (target.indexOf("page/") === 0) nav("/" + target);
        else nav("/" + target);
        return true;
      }
    }
    return false;
  }

  function homepageSections() {
    return (CMS && CMS.homepage && CMS.homepage.sections) || {};
  }

  function applyHreflangLinks() {
    document.querySelectorAll('link[rel="alternate"][data-pl-hreflang]').forEach((el) => el.remove());
    const map = (CMS && CMS.hreflang) || {};
    Object.keys(map).forEach((loc) => {
      const link = document.createElement("link");
      link.rel = "alternate";
      link.hreflang = loc;
      link.href = map[loc];
      link.setAttribute("data-pl-hreflang", "1");
      document.head.appendChild(link);
    });
  }

  function normalizeMenuHref(href) {
    const raw = String(href || "").trim();
    if (!raw || raw === "#") return homeHref();
    if (raw.charAt(0) === "#") return raw;
    if (raw.charAt(0) === "/") return window.PLRouter ? PLRouter.href(raw.split("?")[0]) + (raw.indexOf("?") >= 0 ? "?" + raw.split("?").slice(1).join("?") : "") : raw;
    try {
      const u = new URL(raw, location.origin);
      if (u.origin === location.origin) {
        const path = u.pathname + u.search;
        return window.PLRouter ? PLRouter.href(u.pathname) + u.search : path;
      }
    } catch (_e) {
      /* ignore */
    }
    return raw;
  }

  function renderNavMenuHtml(items, linkClass) {
    return (items || [])
      .map((it) => {
        const children = it.children || [];
        const label = escapeHtml(it.label);
        const hrefRaw = normalizeMenuHref(it.href);
        const href = escapeHtml(hrefRaw);
        const target = it.open_new_tab ? ' target="_blank" rel="noopener"' : "";
        if (children.length) {
          return `<div class="pl-nav-dropdown"><a href="${href}" class="${linkClass}" data-href="${href}"${target}>${label}<span class="pl-nav-dropdown__caret" aria-hidden="true">▾</span></a><div class="pl-nav-dropdown__panel">${children
            .map((ch) => {
              const chHref = escapeHtml(normalizeMenuHref(ch.href));
              return `<a href="${chHref}" class="pl-nav-dropdown__link" data-href="${chHref}"${ch.open_new_tab ? ' target="_blank" rel="noopener"' : ""}>${escapeHtml(ch.label)}</a>`;
            })
            .join("")}</div></div>`;
        }
        return `<a href="${href}" class="${linkClass}" data-href="${href}"${target}>${label}</a>`;
      })
      .join("");
  }

  function wireNavLinks(root) {
    root.querySelectorAll("a[data-href]").forEach((a) => {
      a.addEventListener("click", (e) => {
        if (a.getAttribute("target") === "_blank") return;
        e.preventDefault();
        navigateFromHref(a.getAttribute("data-href") || homeHref());
      });
    });
  }

  function updateFavicon(url) {
    if (!url) return;
    const href = String(url);
    ["pl-favicon", "pl-apple-icon"].forEach(function (id) {
      const el = document.getElementById(id);
      if (el) el.href = href;
    });
    let link = document.querySelector('link[rel="icon"]');
    if (!link) {
      link = document.createElement("link");
      link.rel = "icon";
      link.type = "image/png";
      document.head.appendChild(link);
    }
    link.href = href;
    let apple = document.querySelector('link[rel="apple-touch-icon"]');
    if (!apple) {
      apple = document.createElement("link");
      apple.rel = "apple-touch-icon";
      document.head.appendChild(apple);
    }
    apple.href = href;
  }

  function renderSiteChrome() {
    const site = siteData();
    const logo = document.getElementById("pl-site-logo");
    if (logo && site.logo_url) logo.src = site.logo_url;
    if (site.logo_url) updateFavicon(site.logo_url);
    const beratung = document.getElementById("nav-beratung");
    if (beratung && site.beratung_label) beratung.textContent = site.beratung_label;

    const headerNav = document.getElementById("pl-header-nav");
    if (headerNav) {
      const items = (CMS && CMS.menus && CMS.menus.header) || [];
      headerNav.innerHTML = renderNavMenuHtml(items, "pl-topnav__link");
      wireNavLinks(headerNav);
    }

    const footerGrid = document.getElementById("pl-footer-grid");
    const footerLegal = document.getElementById("pl-footer-legal");
    if (footerGrid) {
      const konf = (CMS && CMS.menus && CMS.menus.footer_konfig) || [];
      const recht = (CMS && CMS.menus && CMS.menus.footer_recht) || [];
      const unternehmen = (CMS && CMS.menus && CMS.menus.footer_unternehmen) || [];
      const email = site.contact_email || CONTACT_MAILTO;
      const phone = site.contact_phone || "";
      const street = site.contact_street || "";
      const name = site.site_name || "MasterDesk";
      const tagline = site.tagline || "";
      footerGrid.innerHTML = `
        <div class="pl-footer__col">
          <div class="pl-footer__logo-wrap">
            <img src="${escapeHtml(site.logo_url || "images/masterdesk-logo.svg")}" alt="${escapeHtml(name)}" class="pl-footer__logo-img" width="200" height="66" decoding="async" />
          </div>
          <p class="pl-footer__text">${escapeHtml(tagline)}</p>
        </div>
        <div class="pl-footer__col">
          <h4 class="pl-footer__heading">Kontakt</h4>
          <ul class="pl-footer__list">
            <li><span class="material-symbols-outlined pl-footer__icon">location_on</span><span>${escapeHtml(street)}</span></li>
            <li><span class="material-symbols-outlined pl-footer__icon">call</span><span>${phone ? `<a href="tel:${escapeHtml(phone.replace(/\s/g, ""))}">${escapeHtml(phone)}</a>` : ""}</span></li>
            <li><span class="material-symbols-outlined pl-footer__icon">mail</span><span><a href="mailto:${escapeHtml(email)}" class="pl-footer__inline-link">${escapeHtml(email)}</a></span></li>
          </ul>
        </div>
        <div class="pl-footer__col">
          <h4 class="pl-footer__heading">Unternehmen</h4>
          <ul class="pl-footer__list pl-footer__links">${unternehmen.map((it) => `<li><a href="${escapeHtml(it.href)}" data-href="${escapeHtml(it.href)}">${escapeHtml(it.label)}</a></li>`).join("")}</ul>
        </div>
        <div class="pl-footer__col">
          <h4 class="pl-footer__heading">Konfiguratoren</h4>
          <ul class="pl-footer__list pl-footer__links">${konf.map((it) => `<li><a href="${escapeHtml(it.href)}" data-href="${escapeHtml(it.href)}">${escapeHtml(it.label)}</a></li>`).join("")}</ul>
        </div>
        <div class="pl-footer__col">
          <h4 class="pl-footer__heading">Rechtliches</h4>
          <ul class="pl-footer__list pl-footer__links">${recht.map((it) => `<li><a href="${escapeHtml(it.href)}" data-href="${escapeHtml(it.href)}">${escapeHtml(it.label)}</a></li>`).join("")}</ul>
        </div>`;
      footerGrid.querySelectorAll("a[data-href]").forEach((a) => {
        a.addEventListener("click", (e) => {
          e.preventDefault();
          navigateFromHref(a.getAttribute("data-href") || "#");
        });
      });
    }
    if (footerLegal) {
      footerLegal.innerHTML = `<p>${escapeHtml(site.footer_legal || "")}</p>`;
    }
    renderLocaleSwitcher();
    if (window.PLWebShop && typeof window.PLWebShop.renderGlobalTopbarShop === "function") {
      window.PLWebShop.renderGlobalTopbarShop({ apiUrl, apiKey });
    }
  }

  function siteData() {
    return (CMS && CMS.site) || {};
  }

  function isBrandCmsPage(page) {
    return (page.content_html || "").includes("pl-brand-page");
  }

  function rewriteContentMediaUrls(html) {
    if (!html) return "";
    const tpl = document.createElement("template");
    tpl.innerHTML = html;
    tpl.content.querySelectorAll("img[src]").forEach((img) => {
      const src = img.getAttribute("src") || "";
      if (!src.includes("uploads/")) return;
      const resolved = resolveMediaUrl(src);
      if (resolved) img.setAttribute("src", resolved);
    });
    return tpl.innerHTML;
  }

  function extractBrandPageContent(html) {
    const tpl = document.createElement("template");
    tpl.innerHTML = (html || "").trim();
    const root = tpl.content.querySelector(".pl-brand-page");
    if (!root) {
      return { meta: {}, body: html || "" };
    }
    const meta = {
      kicker: root.dataset.heroKicker || "",
      title: root.dataset.heroTitle || "",
      lead: root.dataset.heroLead || "",
      skipHero: root.dataset.skipHero === "1",
    };
    const body = document.createElement("div");
    while (root.firstChild) {
      body.appendChild(root.firstChild);
    }
    return { meta, body: body.innerHTML };
  }

  function decodeHtmlEntities(text) {
    if (!text) return "";
    const el = document.createElement("textarea");
    el.innerHTML = text;
    return el.value;
  }

  function buildBrandHeroHtml(page, meta) {
    if (meta && meta.skipHero) return "";
    const img = resolveMediaUrl(page.featured_image);
    const title = decodeHtmlEntities(meta.title || page.title || "");
    const lead = decodeHtmlEntities(meta.lead || page.excerpt || "");
    const kicker = decodeHtmlEntities(meta.kicker || "");
    if (!img && !title) return "";
    return `
      <header class="pl-brand-hero">
        ${img ? `<div class="pl-brand-hero__media"><img src="${escapeHtml(img)}" alt="${escapeHtml(title)}" loading="eager" decoding="async"></div>` : ""}
        <div class="pl-brand-hero__overlay" aria-hidden="true"></div>
        <div class="pl-wrap pl-brand-hero__inner">
          ${kicker ? `<span class="pl-brand-kicker">${escapeHtml(kicker)}</span>` : ""}
          <h1 class="pl-brand-hero__title">${escapeHtml(title)}</h1>
          ${lead ? `<p class="pl-brand-hero__lead">${escapeHtml(lead)}</p>` : ""}
        </div>
      </header>`;
  }

  function buildInteractiveMapHtml(contactHours, pinTitle) {
    const hours = contactHours || "Geöffnet: Mo–Fr, 09:00 – 18:00";
    const title = pinTitle || "MasterDesk Showroom";
    return `
      <div class="pl-contact-map pl-contact-map--interactive">
        <iframe
          class="pl-contact-map__iframe"
          title="Standort MasterDesk auf der Karte"
          src="${escapeHtml(CONTACT_MAP_EMBED)}"
          loading="lazy"
          referrerpolicy="no-referrer-when-downgrade"
          allowfullscreen
        ></iframe>
        <div class="pl-contact-map__pin-wrap">
          <a class="pl-contact-map__pin" href="${escapeHtml(CONTACT_MAP_LINK)}" target="_blank" rel="noopener noreferrer">
            <span class="pl-contact-map__pin-icon" aria-hidden="true">
              <span class="material-symbols-outlined">push_pin</span>
            </span>
            <div>
              <h3 class="pl-contact-map__pin-title">${escapeHtml(title)}</h3>
              <p class="pl-contact-map__pin-meta">${escapeHtml(hours)} · Route planen ↗</p>
            </div>
          </a>
        </div>
      </div>`;
  }

  function buildContactFormBlockHtml() {
    return `
      <div class="pl-contact-form-card">
        <form id="pl-contact-form" class="pl-contact-form" novalidate>
          <div class="pl-contact-form__row2">
            <div class="pl-contact-field">
              <label class="pl-contact-field__label" for="pl-contact-name">Name</label>
              <input id="pl-contact-name" name="name" class="pl-contact-field__input" type="text" autocomplete="name" placeholder="Ihr vollständiger Name" required />
            </div>
            <div class="pl-contact-field">
              <label class="pl-contact-field__label" for="pl-contact-email">E-Mail</label>
              <input id="pl-contact-email" name="email" class="pl-contact-field__input" type="email" autocomplete="email" placeholder="email@beispiel.at" required />
            </div>
          </div>
          <div class="pl-contact-field">
            <label class="pl-contact-field__label" for="pl-contact-subject">Betreff</label>
            <input id="pl-contact-subject" name="subject" class="pl-contact-field__input" type="text" placeholder="Wie können wir helfen?" />
          </div>
          <div class="pl-contact-field">
            <label class="pl-contact-field__label" for="pl-contact-message">Nachricht</label>
            <textarea id="pl-contact-message" name="message" class="pl-contact-field__input pl-contact-field__textarea" rows="5" placeholder="Beschreiben Sie Ihr Projekt…" required></textarea>
          </div>
          <div id="pl-contact-form-msg" class="pl-contact-form__msg" hidden></div>
          <div class="pl-contact-form__actions">
            <button type="submit" class="pl-btn pl-contact-form__submit">Nachricht senden</button>
          </div>
        </form>
      </div>`;
  }

  function buildContactAsideHtml(site, opts) {
    const o = opts || {};
    const contactEmail = site.contact_email || CONTACT_MAILTO;
    const contactPhone = site.contact_phone || "+43 660 490 19 08";
    const contactStreet = site.contact_street || "Schubertgasse 6c, 3435 Erpersdorf";
    return `
      <div class="pl-contact-aside">
        <span class="pl-contact-kicker">${escapeHtml(o.kicker || "Information")}</span>
        <h2 class="pl-contact-aside__title">${escapeHtml(o.title || "Kontakt")}</h2>
        <p class="pl-contact-aside__intro">${escapeHtml(o.intro || "Beratung zu MasterDesk Pro, Website und Software – CodeKreativ e.U.")}</p>
        <ul class="pl-contact-details">
          <li class="pl-contact-details__row">
            <span class="pl-contact-details__icon" aria-hidden="true"><span class="material-symbols-outlined">location_on</span></span>
            <div>
              <h3 class="pl-contact-details__label">Adresse</h3>
              <p class="pl-contact-details__text">${escapeHtml(contactStreet)}</p>
            </div>
          </li>
          <li class="pl-contact-details__row">
            <span class="pl-contact-details__icon" aria-hidden="true"><span class="material-symbols-outlined">call</span></span>
            <div>
              <h3 class="pl-contact-details__label">Telefon</h3>
              <p class="pl-contact-details__text"><a href="tel:${escapeHtml(contactPhone.replace(/\s/g, ""))}">${escapeHtml(contactPhone)}</a></p>
            </div>
          </li>
          <li class="pl-contact-details__row">
            <span class="pl-contact-details__icon" aria-hidden="true"><span class="material-symbols-outlined">mail</span></span>
            <div>
              <h3 class="pl-contact-details__label">E-Mail</h3>
              <p class="pl-contact-details__text"><a href="mailto:${escapeHtml(contactEmail)}">${escapeHtml(contactEmail)}</a></p>
            </div>
          </li>
        </ul>
      </div>`;
  }

  function applyHreflangLinks() {
    document.querySelectorAll('link[rel="alternate"][data-pl-hreflang]').forEach((el) => el.remove());
    const map = (CMS && CMS.hreflang) || {};
    Object.keys(map).forEach((loc) => {
      const link = document.createElement("link");
      link.rel = "alternate";
      link.hreflang = loc;
      link.href = map[loc];
      link.setAttribute("data-pl-hreflang", "1");
      document.head.appendChild(link);
    });
  }

  function renderNavMenuHtml(items, linkClass) {
    return (items || [])
      .map((it) => {
        const children = it.children || [];
        const label = escapeHtml(it.label);
        const href = escapeHtml(it.href);
        const target = it.open_new_tab ? ' target="_blank" rel="noopener"' : "";
        if (children.length) {
          return `<div class="pl-nav-dropdown"><a href="${href}" class="${linkClass}" data-href="${href}"${target}>${label}<span class="pl-nav-dropdown__caret" aria-hidden="true">▾</span></a><div class="pl-nav-dropdown__panel">${children
            .map(
              (ch) =>
                `<a href="${escapeHtml(ch.href)}" class="pl-nav-dropdown__link" data-href="${escapeHtml(ch.href)}"${ch.open_new_tab ? ' target="_blank" rel="noopener"' : ""}>${escapeHtml(ch.label)}</a>`
            )
            .join("")}</div></div>`;
        }
        return `<a href="${href}" class="${linkClass}" data-href="${href}"${target}>${label}</a>`;
      })
      .join("");
  }

  function wireNavLinks(root) {
    root.querySelectorAll("a[data-href]").forEach((a) => {
      a.addEventListener("click", (e) => {
        if (a.target === "_blank") return;
        e.preventDefault();
        navigateFromHref(a.getAttribute("data-href") || "#");
      });
    });
    wireNavDropdowns(root);
  }

  function wireNavDropdowns(root) {
    (root || document).querySelectorAll(".pl-nav-dropdown").forEach((dropdown) => {
      if (dropdown.dataset.plDropdownWired === "1") return;
      dropdown.dataset.plDropdownWired = "1";
      const toggle = dropdown.querySelector(":scope > a");
      if (!toggle) return;
      toggle.addEventListener("click", (e) => {
        if (window.matchMedia("(hover: hover) and (pointer: fine)").matches) return;
        e.preventDefault();
        const open = dropdown.classList.contains("is-open");
        document.querySelectorAll(".pl-nav-dropdown.is-open").forEach((d) => d.classList.remove("is-open"));
        if (!open) dropdown.classList.add("is-open");
      });
    });
    if (!document.body.dataset.plDropdownGlobal) {
      document.body.dataset.plDropdownGlobal = "1";
      document.addEventListener("click", (e) => {
        if (e.target.closest(".pl-nav-dropdown")) return;
        document.querySelectorAll(".pl-nav-dropdown.is-open").forEach((d) => d.classList.remove("is-open"));
      });
    }
  }

  function navigateFromHref(href) {
    if (window.PLRouter) {
      PLRouter.navigateFromHref(href, findCategory);
      return;
    }
    if (!href || href === "#") {
      nav("/");
      return;
    }
    if (href.charAt(0) === "/") {
      nav(href.split("?")[0]);
      return;
    }
    if (href.charAt(0) === "#") {
      const target = href.slice(1);
      if (target.indexOf("page/") === 0 || target.indexOf("shop") === 0 || findCategory(target)) {
        nav("/" + target);
        return;
      }
      nav("/");
      return;
    }
    window.location.href = href;
  }

  function fmtEUR(n) {
    return new Intl.NumberFormat("de-AT", { style: "currency", currency: "EUR" }).format(n);
  }

  function mollieDepositAmount(total) {
    if (!MOLLIE || !MOLLIE.enabled) return 0;
    let dep;
    if (MOLLIE.deposit_mode === "fixed") {
      dep = parseFloat(MOLLIE.deposit_fixed) || 500;
    } else if (MOLLIE.deposit_mode === "full") {
      dep = total;
    } else {
      dep = total * ((parseFloat(MOLLIE.deposit_percent) || 30) / 100);
    }
    const max = parseFloat(MOLLIE.deposit_max) || 2500;
    return Math.min(Math.max(0.01, dep), max);
  }

  function mollieDepositLabel() {
    if (!MOLLIE) return "";
    if (MOLLIE.deposit_mode === "fixed") {
      return ` (fester Betrag ${fmtEUR(parseFloat(MOLLIE.deposit_fixed) || 500)})`;
    }
    if (MOLLIE.deposit_mode === "percent") {
      return ` (${MOLLIE.deposit_percent}% des Gesamtpreises, max. ${fmtEUR(parseFloat(MOLLIE.deposit_max) || 2500)})`;
    }
    return ` (voller Betrag, max. ${fmtEUR(parseFloat(MOLLIE.deposit_max) || 2500)})`;
  }

  function mollieDepositAmount(total) {
    if (!MOLLIE || !MOLLIE.enabled) return 0;
    let dep;
    if (MOLLIE.deposit_mode === "fixed") {
      dep = parseFloat(MOLLIE.deposit_fixed) || 500;
    } else if (MOLLIE.deposit_mode === "full") {
      dep = total;
    } else {
      dep = total * ((parseFloat(MOLLIE.deposit_percent) || 30) / 100);
    }
    const max = parseFloat(MOLLIE.deposit_max) || 2500;
    return Math.min(Math.max(0.01, dep), max);
  }

  function mollieDepositLabel() {
    if (!MOLLIE) return "";
    if (MOLLIE.deposit_mode === "fixed") {
      return ` (fester Betrag ${fmtEUR(parseFloat(MOLLIE.deposit_fixed) || 500)})`;
    }
    if (MOLLIE.deposit_mode === "percent") {
      return ` (${MOLLIE.deposit_percent}% des Gesamtpreises, max. ${fmtEUR(parseFloat(MOLLIE.deposit_max) || 2500)})`;
    }
    return ` (voller Betrag, max. ${fmtEUR(parseFloat(MOLLIE.deposit_max) || 2500)})`;
  }

  function extraGroupLabel(g) {
    const labels = {
      folie_farbe: "Folienfarbe",
      einbau_farbe_set: "Sichtteile der Einbauteile (Set)",
      einbau_sichtfarbe: "Farbe der Einbauteile",
      hl_skimmer: "High-Level-Skimmer",
      hl_skimmer_f: "High-Level-Skimmer (Sichtteil in Farbe)",
      scheinwerfer_weiss: "Scheinwerfer (Sichtteil weiß)",
      scheinwerfer_farbe: "Scheinwerfer (Sichtteile in Farbe)",
      treppe_modus: "Treppe – Bauart",
      treppe_detail_ohne: "Treppenart ohne Unterbaumaterial",
      treppe_detail_mit: "Treppenart mit Styropor-Unterbau",
      folie_staerke: "Folienstärke",
      styropor_wand: "Styroporsteine Poolwände",
      styropor_treppe_lagernd: "Styroporsteine Treppenanlage",
      filter_upgrade: "Upgrade Filteranlage",
      treppe_einh: "Treppe",
      skimmer_extra: "Zusätzliche Skimmer",
      skimmer_extra_f: "Zusätzliche Skimmer (Farbe)",
      folienmontage: "Folienmontage",
      montage_verrohr: "Montage Verrohrung",
      stangen_treppe: "Treppe (Abdeckung)",
      abdeckung_farbe: "Farbe Abdeckung",
      styro_treppe: "Einstiegstufe / Treppe",
      styro_treppe9: "Stufe Treppe 9 – Tiefe D",
      styro_treppe6: "Stufe Treppe 6 – Breite",
      styro_einbau_n: "Einbauteile (normaler Wasserstand)",
      styro_einbau_hl: "Einbauteile (hoher Wasserstand)",
      styro_scheinwerfer: "Scheinwerfer-Sets",
      styro_zubehoer: "Zubehör Rohbau",
      zubehoer: "Zubehör",
      leiter: "Leiter",
      uvc: "UV-C-Entkeimung",
      dosierung_salz: "Dosier- oder Salzanlage",
      gegenstrom: "Gegenstromanlage",
      technikschacht: "Technikschacht (Styropor)",
      waermepumpe: "Wärmepumpe",
      reisekosten: "Anfahrt Folienmontage (Referenz Stockerau)",
    };
    return labels[g] || String(g).replace(/_/g, " ");
  }

  function defaultExtraIds(exList) {
    const grouped = {};
    for (const it of exList) {
      const g = it.extra_group && String(it.extra_group).trim();
      if (!g) continue;
      if (!grouped[g]) grouped[g] = [];
      grouped[g].push(it);
    }
    const ids = [];
    for (const g of Object.keys(grouped)) {
      grouped[g].sort((a, b) => (a.sort_order - b.sort_order) || a.id - b.id);
      ids.push(grouped[g][0].id);
    }
    return ids;
  }

  function choicePriceSuffix(it) {
    const p = parseFloat(it.price_fixed);
    if (!p || p === 0) return "";
    return ` (+${fmtEUR(p)})`;
  }

  function poolVariantPriceLabel(it) {
    const p = parseFloat(it.price_fixed);
    if (!p || p === 0) return "";
    return ` — ${fmtEUR(p)}`;
  }

  function applyVariantDimsToState(st, poolItem, dimInputs) {
    if (!poolItem || !poolItem.variant_length_m || poolItem.variant_length_m <= 0) return;
    st.L = poolItem.variant_length_m;
    st.W = poolItem.variant_width_m > 0 ? poolItem.variant_width_m : st.W;
    st.D = poolItem.variant_depth_m > 0 ? poolItem.variant_depth_m : st.D;
    if (dimInputs) {
      const le = document.getElementById("pl-len");
      const wi = document.getElementById("pl-wid");
      const de = document.getElementById("pl-dep");
      if (le) le.value = String(st.L);
      if (wi) wi.value = String(st.W);
      if (de) de.value = String(st.D);
    }
  }

  function scrollToKonfiguratoren() {
    document.getElementById("konfiguratoren")?.scrollIntoView({ behavior: "smooth" });
  }

  function scrollToKontakt() {
    nav("/page/kontakt");
  }

  function wireBeratungButton() {
    document.getElementById("nav-beratung")?.addEventListener("click", (e) => {
      e.preventDefault();
      scrollToKontakt();
    });
  }

  function renderLanding(container) {
    clearPlHeroSlider();
    const h = CONFIG.hero || {};
    const sec = homepageSections();
    const checklist = Array.isArray(h.checklist) ? h.checklist : [];
    const listHtml = checklist.map((t) => `<li>${escapeHtml(t)}</li>`).join("");
    const slideUrls = (() => {
      const custom = Array.isArray(h.slider_images)
        ? h.slider_images.map((u) => String(u).trim()).filter(Boolean)
        : [];
      if (custom.length) return custom.map((u) => escapeHtml(u));
      return HERO_SLIDE_IMAGES.map((u) => escapeHtml(u));
    })();
    const slidesHtml = slideUrls
      .map(
        (url, i) =>
          `<div class="pl-hero-slider__slide${i === 0 ? " pl-hero-slider__slide--active" : ""}" style="background-image:url('${url}')" role="img" aria-hidden="true"></div>`
      )
      .join("");
    const dotsHtml = slideUrls
      .map(
        (_, i) =>
          `<button type="button" class="pl-hero-slider__dot${i === 0 ? " pl-hero-slider__dot--active" : ""}" aria-label="Folie ${i + 1}" aria-selected="${i === 0 ? "true" : "false"}"></button>`
      )
      .join("");

    const kicker = escapeHtml(
      h.kicker != null && String(h.kicker).trim() !== "" ? h.kicker : "Premium Poolbau & Design"
    );
    const site = siteData();
    const contactEmail = site.contact_email || CONTACT_MAILTO;
    const contactPhone = site.contact_phone || "+43 1 234 567 89";
    const contactStreet = site.contact_street || "Poolstraße 42, 1010 Wien, Österreich";
    const contactHours = site.contact_hours || "Geöffnet: Mo–Fr, 09:00 – 18:00";
    const lead =
      h.subtitle ||
      site.tagline ||
      "Von der ersten Skizze bis zum ersten Sprung ins kühle Nass – wir begleiten Sie auf dem Weg zu Ihrer privaten Wellness-Oase mit architektonischer Präzision.";

    const ctaPrimary = sec.hero_cta_primary || uiString("btn_configure", "Jetzt starten");
    const ctaSecondary = sec.hero_cta_secondary || "Mehr erfahren";
    const konfTitle = sec.konfiguratoren_title || uiString("konfiguratoren_title", "Planen Sie Ihren Wunsch-Pool – mit MasterDesk");
    const konfLead = sec.konfiguratoren_lead || "Wählen Sie einen Konfigurator. Maße, Ausführung und Technik kommen direkt aus unserem System.";
    const btnConfigure = uiString("btn_configure", "Jetzt konfigurieren");
    const cb = sec.contact_block || {};
    const showContact = cb.enabled !== false;
    const contactHeroImg = cb.image && String(cb.image).trim() ? escapeHtml(cb.image) : escapeHtml(HERO_SLIDE_IMAGES[0]);
    const tiles = (CONFIG.categories || [])
      .map((c, i) => {
        const raw = c.tile_image && String(c.tile_image).trim();
        const img = raw
          ? escapeHtml(String(c.tile_image))
          : escapeHtml(TILE_FALLBACK_IMAGES[i % TILE_FALLBACK_IMAGES.length]);
        const alt = escapeHtml(c.title || "Konfigurator");
        return `
      <article class="pl-tile">
        <div class="pl-tile__media">
          <img src="${img}" alt="${alt}" width="400" height="256" loading="lazy" decoding="async" />
        </div>
        <h2>${escapeHtml(c.title)}</h2>
        <p>${escapeHtml(c.teaser || "")}</p>
        <button type="button" class="pl-btn pl-btn--secondary pl-open-cat" data-slug="${escapeHtml(c.slug)}">${escapeHtml(btnConfigure)}</button>
      </article>`;
      })
      .join("");

    const refs = (CMS && CMS.references) || [];
    const refsTitle = uiString("references_title", "Referenzen");
    const refsHtml =
      refs.length > 0
        ? `<section class="pl-section-surface" id="referenzen">
        <div class="pl-wrap">
          <div class="pl-section-head"><h2 class="pl-section-title">${escapeHtml(refsTitle)}</h2><div class="pl-section-head__rule"></div></div>
          <div class="pl-ref-grid pl-ref-grid--modern">${buildReferencesGridHtml(refs)}</div>
          <p class="pl-ref-section__more"><a href="${escapeHtml(referencesHref())}" data-href="${escapeHtml(referencesHref())}" class="pl-btn pl-btn--ghost">${escapeHtml(uiString("references_all", "Alle Referenzen"))}</a></p>
        </div>
      </section>`
        : "";

    const newsItems = (CMS && CMS.news) || [];
    const newsTitle = uiString("news_title", "News & Aktuelles");
    const newsHtml =
      newsItems.length > 0
        ? `<section class="pl-section-surface" id="news-teaser">
        <div class="pl-wrap">
          <div class="pl-section-head"><h2 class="pl-section-title">${escapeHtml(newsTitle)}</h2><div class="pl-section-head__rule"></div></div>
          <div class="pl-news-grid">${newsItems
            .slice(0, 3)
            .map((n) => {
              const img = n.featured_image ? `<img src="${escapeHtml(n.featured_image)}" alt="" loading="lazy">` : "";
              return `<article class="pl-news-card"><a href="${escapeHtml(pageHref(n.slug))}" data-href="${escapeHtml(pageHref(n.slug))}">${img}<h3>${escapeHtml(n.title || "")}</h3><p>${escapeHtml(n.excerpt || "")}</p></a></article>`;
            })
            .join("")}</div>
          <p style="margin-top:1rem;"><a href="#news" class="pl-btn pl-btn--ghost" data-href="#news">${escapeHtml(uiString("news_all", "Alle News"))}</a></p>
        </div>
      </section>`
        : "";

    container.innerHTML = `
      <section class="pl-hero-slider" aria-label="Hero" data-pl-hero-slider>
        <div class="pl-hero-slider__slides">${slidesHtml}</div>
        <div class="pl-hero-slider__overlay" aria-hidden="true"></div>
        <div class="pl-wrap pl-hero-slider__content">
          <div class="pl-hero-slider__copy">
            <span class="pl-hero-slider__kicker">${kicker}</span>
            <h1>${escapeHtml(h.title || "Planen Sie Ihren Wunsch-Pool mit unserem Pool-Konfigurator")}</h1>
            <p class="pl-hero-slider__lead">${escapeHtml(lead)}</p>
            ${listHtml ? `<ul class="pl-checkrow pl-checkrow--on-dark">${listHtml}</ul>` : ""}
            <div class="pl-hero-slider__actions">
              <button type="button" class="pl-btn pl-btn--secondary pl-hero-slider__btn-main" id="pl-hero-start">
                ${escapeHtml(ctaPrimary)} <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
              </button>
              <button type="button" class="pl-btn pl-hero-slider__btn-ghost" id="pl-hero-more">${escapeHtml(ctaSecondary)}</button>
            </div>
          </div>
        </div>
        <div class="pl-hero-slider__dots" role="tablist" aria-label="Slider">${dotsHtml}</div>
      </section>
      <section class="pl-section-surface" id="konfiguratoren">
        <div class="pl-wrap">
          <div class="pl-section-head">
            <h2 class="pl-section-title">${escapeHtml(konfTitle)}</h2>
            <div class="pl-section-head__rule" aria-hidden="true"></div>
          </div>
          <p class="pl-muted pl-section-lead">${escapeHtml(konfLead)}</p>
          <div class="pl-grid">${tiles || "<p>Keine Bereiche aktiv. Bitte im CRM unter <strong>Pool-Konfigurator</strong> anlegen.</p>"}</div>
        </div>
      </section>
      ${refsHtml}
      ${newsHtml}
      ${showContact ? `<section class="pl-contact" id="kontakt-block" aria-label="Kontakt">
        <div class="pl-contact-hero">
          <img
            class="pl-contact-hero__img"
            src="${contactHeroImg}"
            alt=""
            width="1920"
            height="1080"
            loading="lazy"
            decoding="async"
          />
          <div class="pl-contact-hero__shade" aria-hidden="true"></div>
          <div class="pl-wrap pl-contact-hero__inner">
            <h1 class="pl-contact-hero__title">${escapeHtml(cb.title || "Kontakt")}</h1>
            <p class="pl-contact-hero__lead">${escapeHtml(cb.lead || "Beginnen Sie Ihre Reise zu einem außergewöhnlichen Lebensraum.")}</p>
          </div>
        </div>
        <div class="pl-contact-main">
          <div class="pl-wrap pl-contact-grid">
            <div class="pl-contact-aside">
              <span class="pl-contact-kicker">Information</span>
              <h2 class="pl-contact-aside__title">${escapeHtml(cb.aside_title || "Besuchen Sie unser Atelier")}</h2>
              <p class="pl-contact-aside__intro">${escapeHtml(cb.aside_intro || "Wir freuen uns darauf, Ihr nächstes Vorhaben in einem persönlichen Gespräch zu konkretisieren.")}</p>
              <ul class="pl-contact-details">
                <li class="pl-contact-details__row">
                  <span class="pl-contact-details__icon" aria-hidden="true">
                    <span class="material-symbols-outlined">location_on</span>
                  </span>
                  <div>
                    <h3 class="pl-contact-details__label">Adresse</h3>
                    <p class="pl-contact-details__text">${escapeHtml(contactStreet)}</p>
                  </div>
                </li>
                <li class="pl-contact-details__row">
                  <span class="pl-contact-details__icon" aria-hidden="true">
                    <span class="material-symbols-outlined">call</span>
                  </span>
                  <div>
                    <h3 class="pl-contact-details__label">Telefon</h3>
                    <p class="pl-contact-details__text"><a href="tel:${escapeHtml(contactPhone.replace(/\s/g, ""))}">${escapeHtml(contactPhone)}</a></p>
                  </div>
                </li>
                <li class="pl-contact-details__row">
                  <span class="pl-contact-details__icon" aria-hidden="true">
                    <span class="material-symbols-outlined">mail</span>
                  </span>
                  <div>
                    <h3 class="pl-contact-details__label">E-Mail</h3>
                    <p class="pl-contact-details__text">
                      <a href="mailto:${escapeHtml(contactEmail)}">${escapeHtml(contactEmail)}</a>
                    </p>
                  </div>
                </li>
              </ul>
            </div>
            <div class="pl-contact-form-card">
              <form id="pl-contact-form" class="pl-contact-form" novalidate>
                <div class="pl-contact-form__row2">
                  <div class="pl-contact-field">
                    <label class="pl-contact-field__label" for="pl-contact-name">Name</label>
                    <input
                      id="pl-contact-name"
                      name="name"
                      class="pl-contact-field__input"
                      type="text"
                      autocomplete="name"
                      placeholder="Ihr vollständiger Name"
                      required
                    />
                  </div>
                  <div class="pl-contact-field">
                    <label class="pl-contact-field__label" for="pl-contact-email">E-Mail</label>
                    <input
                      id="pl-contact-email"
                      name="email"
                      class="pl-contact-field__input"
                      type="email"
                      autocomplete="email"
                      placeholder="email@beispiel.at"
                      required
                    />
                  </div>
                </div>
                <div class="pl-contact-field">
                  <label class="pl-contact-field__label" for="pl-contact-subject">Betreff</label>
                  <input
                    id="pl-contact-subject"
                    name="subject"
                    class="pl-contact-field__input"
                    type="text"
                    placeholder="Wie können wir helfen?"
                  />
                </div>
                <div class="pl-contact-field">
                  <label class="pl-contact-field__label" for="pl-contact-message">Nachricht</label>
                  <textarea
                    id="pl-contact-message"
                    name="message"
                    class="pl-contact-field__input pl-contact-field__textarea"
                    rows="5"
                    placeholder="Beschreiben Sie Ihr Projekt…"
                    required
                  ></textarea>
                </div>
                <div id="pl-contact-form-msg" class="pl-contact-form__msg" hidden></div>
                <div class="pl-contact-form__actions">
                  <button type="submit" class="pl-btn pl-contact-form__submit">Nachricht senden</button>
                </div>
              </form>
            </div>
          </div>
        </div>
        ${buildInteractiveMapHtml(contactHours, "Hauptsitz")}
      </section>` : ""}`;

    initPlHeroSlider(container.querySelector("[data-pl-hero-slider]"));

    container.querySelectorAll(".pl-open-cat").forEach((btn) => {
      btn.addEventListener("click", () => {
        nav("/" + btn.getAttribute("data-slug"));
      });
    });
    wireDataHrefLinks(container);
    document.getElementById("pl-hero-start")?.addEventListener("click", scrollToKonfiguratoren);
    document.getElementById("pl-hero-more")?.addEventListener("click", scrollToKonfiguratoren);
    wireContactForm();
  }

  function wireContactForm(formSlug) {
    const form = document.getElementById("pl-contact-form");
    const msgEl = document.getElementById("pl-contact-form-msg");
    if (!form || !msgEl) return;
    if (form.dataset.wired === "1") return;
    form.dataset.wired = "1";
    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      msgEl.hidden = true;
      const fields = {};
      form.querySelectorAll("[name]").forEach((el) => {
        if (el.name) fields[el.name] = (el.value || "").trim();
      });
      const required = ["name", "email", "message"];
      for (const k of required) {
        if (!fields[k]) {
          msgEl.textContent = "Bitte alle Pflichtfelder ausfüllen.";
          msgEl.className = "pl-contact-form__msg pl-contact-form__msg--err";
          msgEl.hidden = false;
          return;
        }
      }
      try {
        const res = await api("submit_form", { form_slug: formSlug || "kontakt", fields });
        msgEl.textContent = res.message || "Vielen Dank! Wir melden uns bei Ihnen.";
        msgEl.className = "pl-contact-form__msg pl-contact-form__msg--ok";
        msgEl.hidden = false;
        form.reset();
      } catch (err) {
        msgEl.textContent = err.message || "Senden fehlgeschlagen.";
        msgEl.className = "pl-contact-form__msg pl-contact-form__msg--err";
        msgEl.hidden = false;
      }
    });
  }

  function mountDynamicForms(root) {
    if (!root) return;
    root.querySelectorAll("[data-cms-form]").forEach((slot) => {
      const slug = slot.getAttribute("data-cms-form") || "kontakt";
      const def = ((CMS && CMS.forms) || []).find((f) => f.slug === slug);
      if (!def) return;
      let html = `<form class="pl-contact-form pl-dynamic-form" data-form-slug="${escapeHtml(slug)}" novalidate>`;
      (def.fields || []).forEach((f) => {
        const name = escapeHtml(f.name);
        const label = escapeHtml(f.label || f.name);
        const req = f.required ? " required" : "";
        if (f.type === "textarea") {
          html += `<div class="pl-contact-field"><label class="pl-contact-field__label">${label}</label><textarea name="${name}" class="pl-contact-field__input pl-contact-field__textarea" rows="4"${req}></textarea></div>`;
        } else {
          html += `<div class="pl-contact-field"><label class="pl-contact-field__label">${label}</label><input name="${name}" type="${escapeHtml(f.type || "text")}" class="pl-contact-field__input"${req} /></div>`;
        }
      });
      html += `<div class="pl-contact-form__msg pl-dynamic-form-msg" hidden></div><div class="pl-contact-form__actions"><button type="submit" class="pl-btn pl-contact-form__submit">Senden</button></div></form>`;
      slot.innerHTML = html;
      const f = slot.querySelector("form");
      f.addEventListener("submit", async (e) => {
        e.preventDefault();
        const msg = slot.querySelector(".pl-dynamic-form-msg");
        const fields = {};
        f.querySelectorAll("[name]").forEach((el) => {
          fields[el.name] = (el.value || "").trim();
        });
        try {
          const res = await api("submit_form", { form_slug: slug, fields });
          msg.textContent = res.message || "Danke!";
          msg.className = "pl-contact-form__msg pl-contact-form__msg--ok";
          msg.hidden = false;
          f.reset();
        } catch (err) {
          msg.textContent = err.message;
          msg.className = "pl-contact-form__msg pl-contact-form__msg--err";
          msg.hidden = false;
        }
      });
    });
  }

  function escapeHtml(s) {
    const d = document.createElement("div");
    d.textContent = s == null ? "" : String(s);
    return d.innerHTML;
  }

  async function refreshSummary(sidebarEl) {
    if (!CFG_STATE) return;
    const { category, poolId, packageId, extras, L, W, D } = CFG_STATE;
    sidebarEl.innerHTML = "<p class=\"pl-muted\">Berechne…</p>";
    try {
      const data = await api("preview", {
        category_id: category.id,
        pool_item_id: poolId,
        package_item_id: packageId,
        extra_item_ids: extras,
        length_m: L,
        width_m: W,
        depth_m: D,
      });
      const items = data.items || [];
      const li = items.map((it) => `<li>${escapeHtml(it.description)} — <strong>${fmtEUR(parseFloat(it.total_price))}</strong></li>`).join("");
      const net = parseFloat(data.subtotal);
      const tax = parseFloat(data.tax_amount);
      const tot = parseFloat(data.total);
      let mollieHint = "";
      if (MOLLIE && MOLLIE.enabled) {
        const dep = mollieDepositAmount(tot);
        mollieHint = `<p class="pl-muted" style="margin:0.5rem 0 0;font-size:0.85rem;">Online-Anzahlung möglich: ca. <strong>${fmtEUR(dep)}</strong>${mollieDepositLabel()}</p>`;
      }
      sidebarEl.innerHTML = `
        <h3>Ihr Preisüberblick</h3>
        <ul>${li}</ul>
        <div class="pl-total">
          Zwischensumme netto: ${fmtEUR(net)}<br>
          MwSt. ${data.tax_rate ?? 20}%: ${fmtEUR(tax)}<br>
          <strong>Gesamt brutto: ${fmtEUR(tot)}</strong>
        </div>
        ${mollieHint}
        <p class="pl-muted" style="margin:0.75rem 0 0;font-size:0.8rem;">Unverbindliche Planungspreise.</p>`;
    } catch (e) {
      sidebarEl.innerHTML = `<div class="pl-alert pl-alert--err">${escapeHtml(e.message)}</div>`;
    }
  }

  function renderConfigurator(container, slug) {
    clearPlHeroSlider();
    const category = findCategory(slug);
    if (!category) {
      container.innerHTML = `<div class="pl-wrap"><div class="pl-alert pl-alert--err">Konfigurator nicht gefunden.</div>
        <p><button type="button" class="pl-btn pl-btn--ghost" id="pl-back">Zur Übersicht</button></p></div>`;
      document.getElementById("pl-back").onclick = () => nav("/");
      return;
    }

    const pv = category.items.pool_variant || [];
    const pk = category.items.package || [];
    const ex = category.items.extra || [];

    const defPool = pv[0] ? pv[0].id : 0;
    const defPkg = pk[0] ? pk[0].id : 0;
    const dim = category.dimensions || {};

    const useVarDim = !!category.use_variant_dimensions;
    if (!CFG_STATE || CFG_STATE.slug !== slug) {
      CFG_STATE = {
        slug,
        category,
        poolId: defPool,
        packageId: defPkg,
        extras: defaultExtraIds(ex),
        L: dim.length?.default ?? 8,
        W: dim.width?.default ?? 4,
        D: dim.depth?.default ?? 1.35,
      };
    }

    const st = CFG_STATE;
    const lm = dim.length || { min: 2, max: 25 };
    const wm = dim.width || { min: 2, max: 15 };
    const dm = dim.depth || { min: 1, max: 2.5 };

    const poolChoices = pv
      .map(
        (it) => `
      <label class="pl-choice ${st.poolId === it.id ? "pl-choice--selected" : ""}" data-kind="pool" data-id="${it.id}">
        <input type="radio" name="pool_var" value="${it.id}" ${st.poolId === it.id ? "checked" : ""} />
        <span><strong>${escapeHtml(it.title)}${escapeHtml(poolVariantPriceLabel(it))}</strong><small>${escapeHtml(it.description || "")}</small></span>
      </label>`
      )
      .join("");

    const pkgChoices = pk
      .map(
        (it) => `
      <label class="pl-choice ${st.packageId === it.id ? "pl-choice--selected" : ""}" data-kind="pkg" data-id="${it.id}">
        <input type="radio" name="pkg" value="${it.id}" ${st.packageId === it.id ? "checked" : ""} />
        <span><strong>${escapeHtml(it.title)}${escapeHtml(choicePriceSuffix(it))}</strong><small>${escapeHtml(it.description || "")}</small></span>
      </label>`
      )
      .join("");

    const grouped = {};
    const exUngrouped = [];
    for (const it of ex) {
      const g = it.extra_group && String(it.extra_group).trim();
      if (!g) exUngrouped.push(it);
      else {
        if (!grouped[g]) grouped[g] = [];
        grouped[g].push(it);
      }
    }
    const groupKeys = Object.keys(grouped).sort();
    let exChoices = "";
    for (const g of groupKeys) {
      const list = grouped[g].sort((a, b) => (a.sort_order - b.sort_order) || a.id - b.id);
      exChoices += `<h4 class="pl-extra-group-title">${escapeHtml(extraGroupLabel(g))}</h4>`;
      exChoices += list
        .map((it) => {
          const on = st.extras.indexOf(it.id) >= 0;
          return `
      <label class="pl-choice ${on ? "pl-choice--selected" : ""}" data-kind="ex-radio" data-group="${escapeHtml(g)}" data-id="${it.id}">
        <input type="radio" name="exgrp_${escapeHtml(g)}" value="${it.id}" ${on ? "checked" : ""} />
        <span><strong>${escapeHtml(it.title)}${escapeHtml(choicePriceSuffix(it))}</strong><small>${escapeHtml(it.description || "")}</small></span>
      </label>`;
        })
        .join("");
    }
    exChoices += exUngrouped
      .sort((a, b) => (a.sort_order - b.sort_order) || a.id - b.id)
      .map((it) => {
        const on = st.extras.indexOf(it.id) >= 0;
        return `
      <label class="pl-choice ${on ? "pl-choice--selected" : ""}" data-kind="ex" data-id="${it.id}">
        <input type="checkbox" name="ex" value="${it.id}" ${on ? "checked" : ""} />
        <span><strong>${escapeHtml(it.title)}${escapeHtml(choicePriceSuffix(it))}</strong><small>${escapeHtml(it.description || "")}</small></span>
      </label>`;
      })
      .join("");

    const catImg = category.tile_image ? escapeHtml(String(category.tile_image)) : "images/tiles/default.svg";
    container.innerHTML = `
      <div class="pl-wrap pl-config-layout">
        <div class="pl-main">
          <div class="pl-breadcrumb"><a href="#" id="pl-back-crumb">← Alle Konfiguratoren</a></div>
          <div class="pl-cat-hero">
            <img class="pl-cat-hero__img" src="${catImg}" alt="" width="400" height="240" loading="lazy" decoding="async" />
            <div class="pl-cat-hero__text">
              <h1 class="pl-section-title" style="margin-top:0;">${escapeHtml(category.title)}</h1>
            </div>
          </div>
          <div class="pl-desc pl-rich" id="pl-cat-desc"></div>

          ${
            useVarDim
              ? ""
              : `<div class="pl-panel">
            <h3>Maße (Meter)</h3>
            <div class="pl-dim-row">
              <div class="pl-field pl-field--inline">
                <label>Länge</label>
                <input type="number" id="pl-len" step="0.1" min="${lm.min}" max="${lm.max}" value="${st.L}" />
              </div>
              <div class="pl-field pl-field--inline">
                <label>Breite</label>
                <input type="number" id="pl-wid" step="0.1" min="${wm.min}" max="${wm.max}" value="${st.W}" />
              </div>
              <div class="pl-field pl-field--inline">
                <label>Wassertiefe</label>
                <input type="number" id="pl-dep" step="0.05" min="${dm.min}" max="${dm.max}" value="${st.D}" />
              </div>
            </div>
          </div>`
          }

          <div class="pl-panel">
            <h3>Ausführung</h3>
            ${poolChoices || "<p class=\"pl-muted\">Keine Varianten im CRM hinterlegt.</p>"}
          </div>
          <div class="pl-panel">
            <h3>Technik-Paket</h3>
            ${pkgChoices || "<p class=\"pl-muted\">Keine Pakete hinterlegt.</p>"}
          </div>
          <div class="pl-panel">
            <h3>Ausstattung &amp; Zubehör</h3>
            ${exChoices || "<p class=\"pl-muted\">Keine Extras hinterlegt.</p>"}
          </div>

          <div class="pl-panel" id="kontakt-block">
            <h3>Ihre Kontaktdaten</h3>
            <p class="pl-muted">Wir legen Sie als Kunden an und übertragen diese Konfiguration als <strong>Angebot</strong> ins CRM.</p>
            <div id="pl-form-msg"></div>
            <div class="pl-dim-row">
              <div class="pl-field"><label>Anrede</label>
                <select id="pl-sal"><option value="">—</option><option value="Herr">Herr</option><option value="Frau">Frau</option><option value="Firma">Firma</option></select>
              </div>
            </div>
            <div class="pl-dim-row">
              <div class="pl-field"><label>Vorname *</label><input id="pl-fn" type="text" autocomplete="given-name" /></div>
              <div class="pl-field"><label>Nachname *</label><input id="pl-ln" type="text" autocomplete="family-name" /></div>
            </div>
            <div class="pl-dim-row">
              <div class="pl-field"><label>E-Mail *</label><input id="pl-em" type="email" autocomplete="email" /></div>
              <div class="pl-field"><label>Telefon</label><input id="pl-ph" type="tel" autocomplete="tel" /></div>
            </div>
            <div class="pl-field"><label>Straße</label><input id="pl-st" type="text" /></div>
            <div class="pl-dim-row">
              <div class="pl-field pl-field--inline"><label>PLZ</label><input id="pl-zp" type="text" /></div>
              <div class="pl-field"><label>Ort</label><input id="pl-ct" type="text" /></div>
            </div>
            <div class="pl-field"><label>Land</label><input id="pl-land" type="text" value="Österreich" /></div>
            ${
              MOLLIE && MOLLIE.enabled
                ? `<div class="pl-field pl-mollie-option">
              <label class="pl-mollie-label">
                <input type="checkbox" id="pl-pay-deposit" value="1" />
                <span>${escapeHtml(MOLLIE.label || "Anzahlung online per Mollie bezahlen")}${mollieDepositLabel()}</span>
              </label>
              <p class="pl-muted" style="margin:0.35rem 0 0;font-size:0.85rem;">Nach dem Absenden werden Sie zu Mollie weitergeleitet (Karte, EPS, Überweisung u. a.).</p>
            </div>`
                : ""
            }
            <button type="button" class="pl-btn pl-btn--primary" id="pl-submit">Anfrage senden</button>
            ${
              MOLLIE && MOLLIE.enabled
                ? `<button type="button" class="pl-btn pl-btn--secondary" id="pl-submit-pay" style="margin-left:0.5rem;">Anfrage senden &amp; Anzahlung zahlen</button>`
                : ""
            }
          </div>
        </div>
        <aside class="pl-summary" id="pl-sidebar"></aside>
      </div>`;

    const descEl = document.getElementById("pl-cat-desc");
    if (descEl) descEl.innerHTML = category.description || "";

    document.getElementById("pl-back-crumb").onclick = (e) => {
      e.preventDefault();
      nav("/");
    };
    const sidebar = document.getElementById("pl-sidebar");
    const doRefresh = debounce(() => refreshSummary(sidebar), 350);

    function syncStateFromDom() {
      if (useVarDim) return;
      st.L = parseFloat(document.getElementById("pl-len").value) || st.L;
      st.W = parseFloat(document.getElementById("pl-wid").value) || st.W;
      st.D = parseFloat(document.getElementById("pl-dep").value) || st.D;
    }

    ["pl-len", "pl-wid", "pl-dep"].forEach((id) => {
      const el = document.getElementById(id);
      if (!el || el.disabled) return;
      el.addEventListener("input", () => {
        syncStateFromDom();
        doRefresh();
      });
    });

    if (useVarDim) {
      const curPool = pv.find((p) => p.id === st.poolId);
      applyVariantDimsToState(st, curPool, true);
    }

    container.querySelectorAll('.pl-choice[data-kind="pool"]').forEach((lab) => {
      lab.addEventListener("click", () => {
        st.poolId = parseInt(lab.getAttribute("data-id"), 10);
        container.querySelectorAll('.pl-choice[data-kind="pool"]').forEach((x) => x.classList.remove("pl-choice--selected"));
        lab.classList.add("pl-choice--selected");
        lab.querySelector('input[type="radio"]').checked = true;
        if (useVarDim) {
          const sel = pv.find((p) => p.id === st.poolId);
          applyVariantDimsToState(st, sel, true);
        }
        doRefresh();
      });
    });
    container.querySelectorAll('.pl-choice[data-kind="pkg"]').forEach((lab) => {
      lab.addEventListener("click", () => {
        st.packageId = parseInt(lab.getAttribute("data-id"), 10);
        container.querySelectorAll('.pl-choice[data-kind="pkg"]').forEach((x) => x.classList.remove("pl-choice--selected"));
        lab.classList.add("pl-choice--selected");
        lab.querySelector('input[type="radio"]').checked = true;
        doRefresh();
      });
    });
    container.querySelectorAll('.pl-choice[data-kind="ex-radio"]').forEach((lab) => {
      lab.addEventListener("click", () => {
        const id = parseInt(lab.getAttribute("data-id"), 10);
        const grp = lab.getAttribute("data-group");
        st.extras = st.extras.filter((eid) => {
          const o = ex.find((x) => x.id === eid);
          return !o || String(o.extra_group || "").trim() !== grp;
        });
        if (st.extras.indexOf(id) < 0) st.extras.push(id);
        container.querySelectorAll('.pl-choice[data-kind="ex-radio"]').forEach((x) => {
          if (x.getAttribute("data-group") !== grp) return;
          x.classList.remove("pl-choice--selected");
          const ir = x.querySelector('input[type="radio"]');
          if (ir) ir.checked = false;
        });
        lab.classList.add("pl-choice--selected");
        lab.querySelector('input[type="radio"]').checked = true;
        doRefresh();
      });
    });

    container.querySelectorAll('.pl-choice[data-kind="ex"]').forEach((lab) => {
      lab.addEventListener("click", (e) => {
        e.preventDefault();
        const id = parseInt(lab.getAttribute("data-id"), 10);
        const cb = lab.querySelector('input[type="checkbox"]');
        cb.checked = !cb.checked;
        if (cb.checked) {
          if (st.extras.indexOf(id) < 0) st.extras.push(id);
          lab.classList.add("pl-choice--selected");
        } else {
          st.extras = st.extras.filter((x) => x !== id);
          lab.classList.remove("pl-choice--selected");
        }
        doRefresh();
      });
    });

    refreshSummary(sidebar);

    async function submitQuote(payDeposit) {
      syncStateFromDom();
      const msg = document.getElementById("pl-form-msg");
      msg.innerHTML = "";
      const customer = {
        salutation: document.getElementById("pl-sal").value,
        first_name: document.getElementById("pl-fn").value.trim(),
        last_name: document.getElementById("pl-ln").value.trim(),
        email: document.getElementById("pl-em").value.trim(),
        phone: document.getElementById("pl-ph").value.trim(),
        street: document.getElementById("pl-st").value.trim(),
        zip_code: document.getElementById("pl-zp").value.trim(),
        city: document.getElementById("pl-ct").value.trim(),
        country: document.getElementById("pl-land").value.trim() || "Österreich",
      };
      if (!customer.first_name || !customer.last_name || !customer.email) {
        msg.innerHTML = '<div class="pl-alert pl-alert--err">Bitte Vorname, Nachname und E-Mail ausfüllen.</div>';
        return;
      }
      const submitBtn = document.getElementById("pl-submit");
      const payBtn = document.getElementById("pl-submit-pay");
      if (submitBtn) submitBtn.disabled = true;
      if (payBtn) payBtn.disabled = true;
      try {
        const res = await api("submit_quote", {
          category_id: st.category.id,
          pool_item_id: st.poolId,
          package_item_id: st.packageId,
          extra_item_ids: st.extras,
          length_m: st.L,
          width_m: st.W,
          depth_m: st.D,
          customer,
          pay_deposit: payDeposit,
        });
        if (!res.offer_id || !res.customer_id) {
          throw new Error(
            "Die Anfrage wurde vom Server nicht vollständig gespeichert (Kunde/Angebot fehlt). Bitte Netzwerk-Tab prüfen."
          );
        }
        if (payDeposit && res.mollie_checkout_url) {
          window.location.href = res.mollie_checkout_url;
          return;
        }
        if (payDeposit && res.mollie_error) {
          msg.innerHTML = `<div class="pl-alert pl-alert--err">Anfrage gespeichert, aber Zahlung konnte nicht gestartet werden: ${escapeHtml(
            String(res.mollie_error)
          )}</div>`;
          return;
        }
        const savedRef =
          res.offer_id != null
            ? ` Ihre Referenz: Angebot #${res.offer_id} (Kunde #${res.customer_id}).`
            : "";
        const dbMode = res.crm_database_mode != null ? String(res.crm_database_mode) : "";
        const demoHint =
          dbMode === "demo"
            ? " <strong>Hinweis:</strong> Die Anfrage wurde in die <strong>Demo-Datenbank</strong> geschrieben (nur nach Demo-Login sichtbar). In <code>config/shop_api.php</code> sollte <code>CRM_FORCED_DATABASE_MODE</code> auf <code>live</code> stehen."
            : "";
        const pdfEnabled = res.send_pdf_enabled !== false;
        const mailHint = res.email_sent === true ? " Das unverbindliche Angebot erhalten Sie zusätzlich per E-Mail als PDF." : "";
        let diag = "";
        if (pdfEnabled && res.email_sent !== true) {
          if (res.email_error) {
            diag = escapeHtml(String(res.email_error));
            if (res.pdf_error) diag += ` (PDF: ${escapeHtml(String(res.pdf_error))})`;
          } else if (res.pdf_error) {
            diag = `PDF: ${escapeHtml(String(res.pdf_error))}`;
          } else if (res.pdf_size == null && res.mail_attempted == null) {
            diag =
              "Server-Antwort unvollständig — bitte aktualisierte Dateien api/shop/v1.php und poolshop/app.js auf den Server laden.";
          } else if (res.mail_attempted !== true) {
            const ps = res.pdf_size != null ? res.pdf_size : 0;
            diag = ps === 0 ? "PDF konnte nicht erzeugt werden." : `Versand nicht gestartet (PDF ${ps} Bytes).`;
          } else {
            diag = "E-Mail-Versand fehlgeschlagen (Details in CRM-Server-Log).";
          }
        }
        const taskWarn =
          res.task_error && res.task_id == null
            ? ` <strong>Hinweis:</strong> Lead konnte nicht automatisch angelegt werden (${escapeHtml(String(res.task_error))}). Kunde und Angebot sind gespeichert.`
            : "";
        const mailWarn =
          pdfEnabled && res.email_sent !== true && diag
            ? ` <strong>Hinweis:</strong> Die E-Mail mit dem PDF konnte nicht automatisch versendet werden (${diag}). Ihre Anfrage ist trotzdem eingegangen.`
            : "";
        msg.innerHTML =
          '<div class="pl-alert pl-alert--ok">Vielen Dank! Ihre Anfrage wird bearbeitet und der zuständige Mitarbeiter wird Sie sobald wie möglich kontaktieren.' +
          savedRef +
          mailHint +
          mailWarn +
          taskWarn +
          demoHint +
          "</div>";
      } catch (e) {
        msg.innerHTML = `<div class="pl-alert pl-alert--err">${escapeHtml(e.message)}</div>`;
        if (submitBtn) submitBtn.disabled = false;
        if (payBtn) payBtn.disabled = false;
      }
    }

    document.getElementById("pl-submit").addEventListener("click", () => {
      const payCb = document.getElementById("pl-pay-deposit");
      submitQuote(!!(payCb && payCb.checked));
    });
    const paySubmitBtn = document.getElementById("pl-submit-pay");
    if (paySubmitBtn) {
      paySubmitBtn.addEventListener("click", () => submitQuote(true));
    }
  }

  async function renderNewsPage(container) {
    clearPlHeroSlider();
    LAST_PAGE_TRANSLATIONS = null;
    const items = (CMS && CMS.news) || [];
    const title = uiString("news_title", "News & Aktuelles");
    container.innerHTML = `
      <div class="pl-wrap pl-config-layout">
        <div class="pl-main">
          <div class="pl-breadcrumb"><a href="#" id="pl-back-crumb">← Startseite</a></div>
          <h1 class="pl-section-title">${escapeHtml(title)}</h1>
          <div class="pl-news-grid pl-news-grid--list">${items
            .map((n) => {
              const img = n.featured_image ? `<img src="${escapeHtml(n.featured_image)}" alt="" loading="lazy">` : "";
              const date = n.published_at || n.created_at || "";
              return `<article class="pl-news-card pl-news-card--row"><a href="${escapeHtml(pageHref(n.slug))}" data-href="${escapeHtml(pageHref(n.slug))}">${img}<div><h3>${escapeHtml(n.title || "")}</h3>${date ? `<time class="pl-muted">${escapeHtml(String(date).slice(0, 10))}</time>` : ""}<p>${escapeHtml(n.excerpt || "")}</p></div></a></article>`;
            })
            .join("") || `<p class="pl-muted">Keine News-Einträge.</p>`}
          </div>
        </div>
      </div>`;
    document.getElementById("pl-back-crumb").onclick = (e) => {
      e.preventDefault();
      nav("/");
    };
    container.querySelectorAll("a[data-href]").forEach((a) => {
      a.addEventListener("click", (e) => {
        e.preventDefault();
        navigateFromHref(a.getAttribute("data-href") || "#");
      });
    });
    trackPageView("news");
  }

  async function renderReferencesPage(container) {
    clearPlHeroSlider();
    container.innerHTML = '<p class="pl-wrap pl-loading">Referenzen werden geladen…</p>';
    try {
      const data = await api("references", { locale: CURRENT_LOCALE, limit: 48 });
      const refs = data.references || [];
      const title = uiString("references_title", "Referenzen");
      container.innerHTML = `
        <div class="pl-wrap pl-ref-page">
          <div class="pl-breadcrumb"><a href="#" id="pl-ref-back-home">← Startseite</a></div>
          <div class="pl-section-head"><h1 class="pl-section-title">${escapeHtml(title)}</h1><div class="pl-section-head__rule"></div></div>
          <p class="pl-muted pl-ref-page__lead">${escapeHtml(uiString("references_lead", "Ausgewählte Poolprojekte von MasterDesk – realisierte Anlagen mit Bildern und Details."))}</p>
          ${
            refs.length
              ? `<div class="pl-ref-grid pl-ref-grid--modern">${buildReferencesGridHtml(refs)}</div>`
              : `<div class="pl-alert pl-alert--warn">${escapeHtml(uiString("references_empty", "Derzeit sind keine Referenzprojekte veröffentlicht."))}</div>`
          }
        </div>`;
      document.getElementById("pl-ref-back-home")?.addEventListener("click", (e) => {
        e.preventDefault();
        nav("/");
      });
      wireDataHrefLinks(container);
      trackPageView("referenzen");
    } catch (e) {
      container.innerHTML = `<div class="pl-wrap"><div class="pl-alert pl-alert--err">${escapeHtml(e.message)}</div></div>`;
    }
  }

  let plLightboxState = null;

  function closePlLightbox() {
    const el = document.getElementById("pl-lightbox");
    if (el) el.remove();
    document.body.classList.remove("pl-lightbox-open");
    document.removeEventListener("keydown", plLightboxKeyHandler);
    plLightboxState = null;
  }

  function plLightboxKeyHandler(e) {
    if (!plLightboxState) return;
    if (e.key === "Escape") closePlLightbox();
    else if (e.key === "ArrowLeft") plLightboxGo(-1);
    else if (e.key === "ArrowRight") plLightboxGo(1);
  }

  function plLightboxGo(delta) {
    if (!plLightboxState || !plLightboxState.images.length) return;
    const len = plLightboxState.images.length;
    let next = plLightboxState.index + delta;
    if (next < 0) next = len - 1;
    if (next >= len) next = 0;
    plLightboxState.index = next;
    updatePlLightboxImage();
  }

  function updatePlLightboxImage() {
    const box = document.getElementById("pl-lightbox");
    if (!box || !plLightboxState) return;
    const img = box.querySelector(".pl-lightbox__img");
    const counter = box.querySelector(".pl-lightbox__counter");
    const prev = box.querySelector(".pl-lightbox__nav--prev");
    const next = box.querySelector(".pl-lightbox__nav--next");
    const idx = plLightboxState.index;
    const total = plLightboxState.images.length;
    if (img) {
      img.src = plLightboxState.images[idx];
      img.alt = plLightboxState.title ? plLightboxState.title + " – Bild " + (idx + 1) : "";
    }
    if (counter) counter.textContent = idx + 1 + " / " + total;
    const multi = total > 1;
    if (prev) prev.hidden = !multi;
    if (next) next.hidden = !multi;
  }

  function openPlLightbox(images, startIndex, title) {
    closePlLightbox();
    if (!images || !images.length) return;
    plLightboxState = {
      images,
      index: Math.max(0, Math.min(startIndex || 0, images.length - 1)),
      title: title || "",
    };
    const multi = images.length > 1;
    const box = document.createElement("div");
    box.id = "pl-lightbox";
    box.className = "pl-lightbox";
    box.setAttribute("role", "dialog");
    box.setAttribute("aria-modal", "true");
    box.setAttribute("aria-label", uiString("gallery_title", "Bildergalerie"));
    box.innerHTML =
      '<div class="pl-lightbox__backdrop" data-lightbox-close></div>' +
      '<button type="button" class="pl-lightbox__close" data-lightbox-close aria-label="' +
      escapeHtml(uiString("gallery_close", "Schließen")) +
      '"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>' +
      '<button type="button" class="pl-lightbox__nav pl-lightbox__nav--prev"' +
      (multi ? "" : " hidden") +
      ' aria-label="' +
      escapeHtml(uiString("gallery_prev", "Vorheriges Bild")) +
      '"><span class="material-symbols-outlined" aria-hidden="true">chevron_left</span></button>' +
      '<div class="pl-lightbox__stage"><img class="pl-lightbox__img" src="" alt=""><p class="pl-lightbox__counter"></p></div>' +
      '<button type="button" class="pl-lightbox__nav pl-lightbox__nav--next"' +
      (multi ? "" : " hidden") +
      ' aria-label="' +
      escapeHtml(uiString("gallery_next", "Nächstes Bild")) +
      '"><span class="material-symbols-outlined" aria-hidden="true">chevron_right</span></button>';
    document.body.appendChild(box);
    document.body.classList.add("pl-lightbox-open");
    box.querySelector(".pl-lightbox__nav--prev")?.addEventListener("click", (e) => {
      e.stopPropagation();
      plLightboxGo(-1);
    });
    box.querySelector(".pl-lightbox__nav--next")?.addEventListener("click", (e) => {
      e.stopPropagation();
      plLightboxGo(1);
    });
    box.querySelectorAll("[data-lightbox-close]").forEach((el) => {
      el.addEventListener("click", closePlLightbox);
    });
    document.addEventListener("keydown", plLightboxKeyHandler);
    updatePlLightboxImage();
  }

  function wireReferenceGallery(root, images, title) {
    if (!root || !images.length) return;
    root.querySelectorAll("[data-gallery-index]").forEach((btn) => {
      btn.addEventListener("click", () => {
        const idx = parseInt(btn.getAttribute("data-gallery-index") || "0", 10);
        openPlLightbox(images, idx, title);
      });
    });
  }

  function referenceMetaIcon(label) {
    const key = String(label || "").toLowerCase();
    if (key.indexOf("standort") >= 0 || key.indexOf("ort") >= 0 || key.indexOf("adresse") >= 0) return "location_on";
    if (key.indexOf("zeitraum") >= 0 || key.indexOf("start") >= 0 || key.indexOf("fertig") >= 0) return "calendar_month";
    if (key.indexOf("dauer") >= 0 || key.indexOf("stunden") >= 0 || key.indexOf("umfang") >= 0) return "schedule";
    if (key.indexOf("budget") >= 0) return "payments";
    if (key.indexOf("status") >= 0) return "task_alt";
    if (key.indexOf("projekt") >= 0 || key.indexOf("nr") >= 0) return "tag";
    return "info";
  }

  function splitReferenceDescriptionParagraphs(text) {
    const normalized = String(text || "")
      .replace(/\r\n/g, "\n")
      .trim();
    if (!normalized) return [];

    let blocks = normalized.split(/\n\s*\n/).map((b) => b.trim()).filter(Boolean);
    if (!blocks.length) blocks = [normalized];

    const paragraphs = [];
    blocks.forEach((block) => {
      block = block.replace(/\n/g, " ").replace(/\s+/g, " ").trim();
      if (!block) return;

      if (block.length <= 240 && !/[.!?…]/.test(block)) {
        paragraphs.push(block);
        return;
      }

      const sentences = block.match(/[^.!?…]+[.!?…]+(?:\s|$)|[^.!?…]+$/g) || [block];
      const cleaned = sentences.map((s) => s.trim()).filter(Boolean);
      if (cleaned.length <= 1) {
        paragraphs.push(block);
        return;
      }

      let chunk = "";
      cleaned.forEach((sentence, i) => {
        chunk = chunk ? chunk + " " + sentence : sentence;
        if (chunk.length >= 220 || (i + 1) % 2 === 0) {
          paragraphs.push(chunk);
          chunk = "";
        }
      });
      if (chunk) paragraphs.push(chunk);
    });

    return paragraphs;
  }

  function stripAddressFromDescription(text, address) {
    let result = String(text || "").replace(/\r\n/g, "\n").trim();
    const addr = String(address || "").replace(/\r\n/g, "\n").trim();
    if (!result || !addr) return result;
    if (result.toLowerCase() === addr.toLowerCase()) return "";
    result = result.split(addr).join("").trim();
    result = result
      .split("\n")
      .filter((line) => {
        const t = line.trim();
        if (!t) return true;
        if (t.toLowerCase() === addr.toLowerCase()) return false;
        if (t.length <= 120 && addr.toLowerCase().indexOf(t.toLowerCase()) >= 0) return false;
        if (t.length <= 120 && t.toLowerCase().indexOf(addr.toLowerCase()) >= 0) return false;
        return true;
      })
      .join("\n")
      .replace(/\n{3,}/g, "\n\n")
      .trim();
    return result;
  }

  function resolveReferenceAddress(page) {
    if (page.project && page.project.address) return String(page.project.address);
    const row = (page.reference_meta || []).find((r) => /standort|ort|adresse/i.test(String(r.label || "")));
    return row ? String(row.value || "") : "";
  }

  function prepareReferenceDescriptionHtml(html, fallbackText, address) {
    const tmp = document.createElement("div");
    tmp.innerHTML = String(html || "").trim();
    tmp.querySelectorAll(".pl-ref-gallery, .pl-cms-gallery, figure, img, .pl-cms-block, .pl-cms-block--cta").forEach((el) => {
      el.remove();
    });
    let plain = (tmp.textContent || "").replace(/\r\n/g, "\n").trim();
    const fallback = String(fallbackText || "").replace(/\r\n/g, "\n").trim();
    if (fallback && (!plain || fallback.length > plain.length + 20)) {
      plain = fallback;
    }
    if (!plain) return "";
    plain = stripAddressFromDescription(plain, address);
    if (!plain) return "";
    return formatReferenceDescriptionText(plain);
  }

  function formatReferenceDescriptionText(text) {
    const raw = String(text || "")
      .replace(/\r\n/g, "\n")
      .trim();
    if (!raw) return "";

    if (/^(\s*[-*•#]|\s*\d+[.)])/m.test(raw)) {
      const lines = raw.split("\n");
      let html = "";
      let buffer = [];
      let listItems = [];
      let listType = null;

      function flushParagraph() {
        splitReferenceDescriptionParagraphs(buffer.join("\n")).forEach((para) => {
          html += "<p>" + escapeHtml(para) + "</p>";
        });
        buffer = [];
      }
      function flushList() {
        if (!listItems.length) return;
        const tag = listType === "ol" ? "ol" : "ul";
        html += "<" + tag + ' class="pl-ref-detail__list">';
        listItems.forEach((item) => {
          html += "<li>" + escapeHtml(item) + "</li>";
        });
        html += "</" + tag + ">";
        listItems = [];
        listType = null;
      }

      lines.forEach((line) => {
        line = line.trim();
        if (!line) {
          flushList();
          flushParagraph();
          return;
        }
        let m;
        if ((m = line.match(/^#{1,3}\s+(.+)$/))) {
          flushList();
          flushParagraph();
          html += '<h3 class="pl-ref-detail__subhead">' + escapeHtml(m[1]) + "</h3>";
          return;
        }
        if ((m = line.match(/^[-*•–—]\s+(.+)$/))) {
          flushParagraph();
          if (listType === "ol") flushList();
          listType = "ul";
          listItems.push(m[1]);
          return;
        }
        if ((m = line.match(/^\d+[.)]\s+(.+)$/))) {
          flushParagraph();
          if (listType === "ul") flushList();
          listType = "ol";
          listItems.push(m[1]);
          return;
        }
        flushList();
        buffer.push(line);
      });
      flushList();
      flushParagraph();
      return html;
    }

    return splitReferenceDescriptionParagraphs(raw)
      .map((para) => "<p>" + escapeHtml(para) + "</p>")
      .join("");
  }

  function renderReferenceSpecsHtml(metaRows) {
    if (!metaRows || !metaRows.length) return "";
    return `<section class="pl-ref-detail__section pl-ref-detail__section--specs">
      <h2 class="pl-ref-detail__section-title">${escapeHtml(uiString("ref_specs", "Projektdaten"))}</h2>
      <dl class="pl-ref-detail__specs">${metaRows
        .map((row) => {
          const icon = referenceMetaIcon(row.label);
          return `<div class="pl-ref-detail__spec">
            <dt><span class="material-symbols-outlined" aria-hidden="true">${icon}</span>${escapeHtml(row.label || "")}</dt>
            <dd>${escapeHtml(row.value || "")}</dd>
          </div>`;
        })
        .join("")}</dl>
    </section>`;
  }

  function renderReferenceGalleryHtml(images, title) {
    if (!images.length) return "";
    const alt = escapeHtml(title || "");
    const main = images[0];
    const thumbs = images.slice(1);
    const openLabel = escapeHtml(uiString("gallery_open", "Bild vergrößern"));
    const thumbsHtml =
      thumbs.length > 0
        ? `<div class="pl-ref-detail__thumbs">${thumbs
            .map(
              (u, i) =>
                `<button type="button" class="pl-ref-detail__thumb" data-gallery-index="${i + 1}" aria-label="${openLabel} ${i + 2}"><img src="${escapeHtml(u)}" alt="" loading="lazy"></button>`
            )
            .join("")}</div>`
        : "";
    const countBadge =
      images.length > 1
        ? `<span class="pl-ref-detail__gallery-count">${images.length} ${escapeHtml(uiString("gallery_photos", "Fotos"))}</span>`
        : "";
    return `<div class="pl-ref-detail__gallery">
      <button type="button" class="pl-ref-detail__gallery-main" data-gallery-index="0" aria-label="${openLabel}">
        <img src="${escapeHtml(main)}" alt="${alt}" loading="eager">
        <span class="pl-ref-detail__gallery-overlay">
          <span class="material-symbols-outlined" aria-hidden="true">zoom_in</span>
          ${countBadge}
        </span>
      </button>
      ${thumbsHtml}
    </div>`;
  }

  function renderReferenceDetailHtml(page) {
    const galleryImages = (page.gallery_images || []).map(resolveMediaUrl).filter(Boolean);
    const title = page.title || "";
    const galleryHtml = renderReferenceGalleryHtml(galleryImages, title);
    const metaRows = page.reference_meta || [];
    const address = resolveReferenceAddress(page);
    let fallbackDesc = (page.project && page.project.description) || page.excerpt || "";
    fallbackDesc = stripAddressFromDescription(fallbackDesc, address);
    const proseHtml = prepareReferenceDescriptionHtml(page.content_html, fallbackDesc, address);
    const hasProse = Boolean(proseHtml);
    const descriptionSection = hasProse
      ? `<section class="pl-ref-detail__section pl-ref-detail__section--story">
          <h2 class="pl-ref-detail__section-title">${escapeHtml(uiString("ref_about", "Projektbeschreibung"))}</h2>
          <div class="pl-ref-detail__prose">${proseHtml}</div>
        </section>`
      : "";
    const specsSection = renderReferenceSpecsHtml(metaRows);

    return `<article class="pl-ref-detail">
      <header class="pl-ref-detail__header">
        <span class="pl-ref-detail__badge">${escapeHtml(uiString("ref_badge", "Referenzprojekt"))}</span>
        <h1 class="pl-ref-detail__title">${escapeHtml(title)}</h1>
      </header>
      ${galleryHtml}
      <div class="pl-ref-detail__body-wrap">
        ${descriptionSection}
        ${specsSection}
      </div>
    </article>`;
  }

  async function renderCmsPage(container, pageSlug, previewToken, stagingKey) {
    clearPlHeroSlider();
    container.innerHTML = '<p class="pl-wrap pl-loading">Lade Seite…</p>';
    try {
      let data;
      if (previewToken) {
        data = await api("page_preview", { slug: pageSlug, preview_token: previewToken });
      } else if (stagingKey) {
        data = await api("page", { slug: pageSlug, locale: CURRENT_LOCALE, staging_key: stagingKey });
      } else {
        data = await api("page", { slug: pageSlug, locale: CURRENT_LOCALE });
      }
      const page = data.page;
      LAST_PAGE_TRANSLATIONS = page.translations || null;
      if (data.cms) {
        CMS = Object.assign({}, CMS || {}, data.cms);
        renderSiteChrome();
      }
      setPageSeo(page);
      injectSchemaFaq(page.faq_schema || []);
      const showForm = page.show_contact_form || page.page_type === "contact";
      const isReference = page.page_type === "reference";

      if (isReference) {
        const previewBanner = page.is_preview
          ? '<div class="pl-alert pl-alert--warn">' +
            (data.staging ? "Staging-Vorschau — unveröffentlichte Inhalte sichtbar." : "Vorschau — Seite ist noch nicht veröffentlicht.") +
            "</div>"
          : "";
        container.innerHTML = `
          <div class="pl-wrap pl-ref-page pl-ref-page--detail">
            <div class="pl-breadcrumb">
              <a href="#" id="pl-back-crumb">← Startseite</a>
              ·
              <a href="${escapeHtml(referencesHref())}" data-href="${escapeHtml(referencesHref())}" id="pl-back-refs">Referenzen</a>
            </div>
            ${previewBanner}
            ${renderReferenceDetailHtml(page)}
          </div>`;
        document.getElementById("pl-back-crumb")?.addEventListener("click", (e) => {
          e.preventDefault();
          nav("/");
        });
        wireDataHrefLinks(container);
        const galleryImages = (page.gallery_images || []).map(resolveMediaUrl).filter(Boolean);
        wireReferenceGallery(container, galleryImages, page.title || "");
        if (!page.is_preview) trackPageView(pageSlug);
        return;
      }

      const galleryImages =
        page.gallery_images && page.gallery_images.length
          ? page.gallery_images.map(resolveMediaUrl)
          : page.featured_image
            ? [resolveMediaUrl(page.featured_image)]
            : [];
      const feat =
        galleryImages.length > 1
          ? `<div class="pl-ref-gallery pl-ref-gallery--page">${galleryImages
              .map((u) => `<figure><img src="${escapeHtml(u)}" alt="" loading="lazy"></figure>`)
              .join("")}</div>`
          : galleryImages[0]
            ? `<div class="pl-cms-featured"><img src="${escapeHtml(galleryImages[0])}" alt="" loading="lazy"></div>`
            : "";
      let formBlock = "";
      if (showForm && !isBrandCmsPage(page)) {
        formBlock = buildContactFormBlockHtml();
      }
      const previewBanner = page.is_preview
        ? '<div class="pl-alert pl-alert--warn">' +
          (data.staging ? "Staging-Vorschau — unveröffentlichte Inhalte sichtbar." : "Vorschau — Seite ist noch nicht veröffentlicht.") +
          "</div>"
        : "";
      const isBrand = isBrandCmsPage(page);

      if (isBrand) {
        const site = siteData();
        const contactHours = site.contact_hours || "Geöffnet: Mo–Fr, 09:00 – 18:00";
        const brandParts = extractBrandPageContent(page.content_html || "");
        const heroHtml = buildBrandHeroHtml(page, brandParts.meta);
        const bodyHtml = rewriteContentMediaUrls(brandParts.body);
        const contactSection = showForm
          ? `
          <div class="pl-contact-main pl-contact-main--page">
            <div class="pl-wrap pl-contact-grid">
              ${buildContactAsideHtml(site, {
                kicker: "Kontakt",
                title: "Schreiben Sie uns",
                intro: "Fragen zu Pool, Outdoor oder Fenster? Wir melden uns zeitnah bei Ihnen.",
              })}
              ${buildContactFormBlockHtml()}
            </div>
          </div>
          ${buildInteractiveMapHtml(contactHours, "MasterDesk Showroom")}`
          : "";
        container.innerHTML = `
          <div class="pl-brand-layout">
            <div class="pl-wrap pl-brand-layout__crumb">
              <div class="pl-breadcrumb"><a href="#" id="pl-back-crumb">← Startseite</a></div>
              ${previewBanner}
            </div>
            ${heroHtml}
            <div class="pl-brand-body">${bodyHtml}</div>
            ${contactSection}
          </div>`;
      } else {
        container.innerHTML = `
          <div class="pl-wrap pl-config-layout pl-config-layout--single">
            <div class="pl-main">
              <div class="pl-breadcrumb"><a href="#" id="pl-back-crumb">← Startseite</a></div>
              ${previewBanner}
              <article class="pl-panel pl-rich pl-legal-doc">
                <h1 class="pl-section-title">${escapeHtml(page.title)}</h1>
                ${page.excerpt ? `<p class="pl-muted">${escapeHtml(page.excerpt)}</p>` : ""}
                ${feat}
                <div class="pl-cms-body">${page.content_html || ""}</div>
                ${formBlock}
              </article>
            </div>
          </div>`;
      }
      document.getElementById("pl-back-crumb").onclick = (e) => {
        e.preventDefault();
        nav("/");
      };
      container.querySelectorAll('a[href^="/page/"]').forEach((a) => {
        if (!a.hasAttribute("data-href")) {
          a.setAttribute("data-href", a.getAttribute("href") || "");
        }
      });
      wireDataHrefLinks(container);
      mountDynamicForms(container);
      if (showForm) wireContactForm("kontakt");
      if (!page.is_preview) trackPageView(pageSlug);
    } catch (e) {
      container.innerHTML = `<div class="pl-wrap"><div class="pl-alert pl-alert--err">${escapeHtml(e.message)}</div>
        <p><button type="button" class="pl-btn pl-btn--ghost" id="pl-cms-home">Zur Startseite</button></p></div>`;
      document.getElementById("pl-cms-home")?.addEventListener("click", () => nav("/"));
    }
  }

  function renderApp() {
    const app = document.getElementById("app");
    if (!CONFIG) {
      app.innerHTML = '<p class="pl-wrap pl-loading">Lade Konfiguration…</p>';
      return;
    }
    const route = parseRoute();
    if (checkRedirect(route)) return;
    if (route.type === "home") {
      CFG_STATE = null;
      const hp = CMS && CMS.homepage;
      if (hp && hp.mode === "page" && hp.page_slug) {
        renderCmsPage(app, hp.page_slug, null, null);
        return;
      }
      renderLanding(app);
    } else if (route.type === "news") {
      CFG_STATE = null;
      renderNewsPage(app);
    } else if (route.type === "references") {
      CFG_STATE = null;
      renderReferencesPage(app);
    } else if (route.type === "page") {
      CFG_STATE = null;
      if (route.livePreview) {
        const app = document.getElementById("app");
        if (app) app.innerHTML = '<p class="pl-wrap pl-loading">Live-Vorschau bereit…</p>';
        return;
      }
      renderCmsPage(app, route.slug, route.preview || null, route.staging || null);
    } else if (route.type === "configurator") {
      renderConfigurator(app, route.slug);
    } else if (route.type === "shop" && window.PLWebShop) {
      CFG_STATE = null;
      window.PLWebShop.renderCatalog(app, route, { apiUrl, apiKey });
    } else if (route.type === "shop_product" && window.PLWebShop) {
      CFG_STATE = null;
      window.PLWebShop.renderProduct(app, route.id, { apiUrl, apiKey });
    } else if (route.type === "shop_login" && window.PLWebShop) {
      CFG_STATE = null;
      window.PLWebShop.renderLogin(app, { apiUrl, apiKey });
    } else if (route.type === "shop_register" && window.PLWebShop) {
      CFG_STATE = null;
      window.PLWebShop.renderRegister(app, { apiUrl, apiKey });
    } else if (route.type === "shop_cart" && window.PLWebShop) {
      CFG_STATE = null;
      window.PLWebShop.renderCart(app, { apiUrl, apiKey });
    } else if (route.type === "shop_account" && window.PLWebShop) {
      CFG_STATE = null;
      window.PLWebShop.renderAccount(app, { apiUrl, apiKey });
    } else if (route.type === "shop_order" && window.PLWebShop) {
      CFG_STATE = null;
      window.PLWebShop.renderOrderDetail(app, route.id, { apiUrl, apiKey });
    } else {
      app.innerHTML = `<div class="pl-wrap"><div class="pl-alert pl-alert--err">Seite oder Konfigurator „${escapeHtml(route.slug)}“ nicht gefunden.</div>
        <p><button type="button" class="pl-btn pl-btn--ghost" id="pl-go-home">Zur Startseite</button></p></div>`;
      document.getElementById("pl-go-home")?.addEventListener("click", () => nav("/"));
    }
  }

  document.getElementById("nav-home").addEventListener("click", (e) => {
    e.preventDefault();
    nav("/");
  });
  wireBeratungButton();

  const topbarMenu = document.getElementById("pl-topbar-menu");
  const headerNavEl = document.getElementById("pl-header-nav");
  if (topbarMenu && headerNavEl) {
    topbarMenu.addEventListener("click", () => {
      const open = document.body.classList.toggle("pl-nav-open");
      topbarMenu.setAttribute("aria-expanded", open ? "true" : "false");
      topbarMenu.setAttribute("aria-label", open ? "Menü schließen" : "Menü öffnen");
    });
    headerNavEl.querySelectorAll("a").forEach((a) => {
      a.addEventListener("click", () => {
        document.body.classList.remove("pl-nav-open");
        topbarMenu.setAttribute("aria-expanded", "false");
        topbarMenu.setAttribute("aria-label", "Menü öffnen");
      });
    });
  }

  if (window.PLRouter) {
    PLRouter.migrateHashOnLoad();
  }
  window.addEventListener("popstate", renderApp);
  window.addEventListener("pl-navigate", renderApp);
  window.addEventListener("hashchange", renderApp);

  loadConfig()
    .then(renderApp)
    .catch((e) => {
      document.getElementById("app").innerHTML = `<div class="pl-wrap"><div class="pl-alert pl-alert--err">${escapeHtml(e.message)}</div></div>`;
    });
})();
