/**
 * Quellwerk Webshop – Katalog, Warenkorb, Checkout, Konto
 */
(function () {
  "use strict";

  var SESSION_KEY = "pl_shop_session";
  var ACCOUNT_KEY = "pl_shop_account";
  var CART_KEY = "pl_shop_cart";
  var EMPTY_IMG = "images/quellwerk-empty.jpg";
  var HERO_IMG = "images/quellwerk-hero.jpg";
  var SKIN_THEME = {
    forge: "#07080c",
    showroom: "#f3efe6",
    classic: "#1a56db",
    playful: "#fff7f0",
    trade: "#102227",
    flare: "#05060a",
  };

  var siteName = "Quellwerk";
  var configurator = { enabled: false, url: "" };
  var CMS = null;
  var siteMeta = {};

  function cfg() {
    var c = window.WEBSHOP || {};
    return { apiUrl: c.apiUrl || "../api/shop/v1.php", apiKey: c.apiKey || "" };
  }

  function defaultConfiguratorUrl() {
    var path = window.location.pathname || "/";
    if (path.indexOf("/webshop") !== -1) {
      var prefix = "";
      if (path.indexOf("/masterdesk/") === 0 || path === "/masterdesk") prefix = "/masterdesk";
      return prefix + "/poolshop/";
    }
    return "../poolshop/";
  }

  function escapeHtml(s) {
    return String(s == null ? "" : s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function formatEuro(n) {
    var v = Number(n) || 0;
    return v.toLocaleString("de-AT", { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + " €";
  }

  function roundMoney(n) {
    return Math.round((Number(n) || 0) * 100) / 100;
  }

  function href(path, query) {
    var p = path || "/";
    if (p.charAt(0) !== "/") p = "/" + p;
    var q = "";
    if (query) {
      q = "?" + (typeof query === "string" ? query : new URLSearchParams(query).toString());
    }
    return "#" + p + q;
  }

  function navigate(path, query) {
    location.hash = href(path, query).replace(/^#/, "");
  }

  function parseRoute() {
    var raw = (location.hash || "").replace(/^#/, "");
    if (!raw) {
      var path = location.pathname.replace(/\\/g, "/");
      var idx = path.indexOf("/webshop");
      if (idx >= 0) {
        raw = path.slice(idx + "/webshop".length);
        if (raw.indexOf("/index.html") === 0) raw = raw.slice("/index.html".length);
      }
    }
    raw = (raw || "/").replace(/^\/*/, "/");
    var q = "";
    var qi = raw.indexOf("?");
    if (qi >= 0) {
      q = raw.slice(qi + 1);
      raw = raw.slice(0, qi);
    }
    if (location.search && !q && !(location.hash || "").replace(/^#/, "")) {
      q = location.search.replace(/^\?/, "");
    }
    var parts = raw.replace(/^\/+|\/+$/g, "").split("/").filter(Boolean);
    var params = new URLSearchParams(q);
    if (!parts.length) {
      return {
        type: "home",
        categoryId: parseInt(params.get("category") || "0", 10) || 0,
        search: params.get("q") || "",
      };
    }
    if (parts[0] === "produkt" && parts[1]) return { type: "product", id: parseInt(parts[1], 10) || 0 };
    if (parts[0] === "warenkorb") return { type: "cart" };
    if (parts[0] === "kasse") return { type: "checkout" };
    if (parts[0] === "anmelden") return { type: "login" };
    if (parts[0] === "registrieren") return { type: "register" };
    if (parts[0] === "konto") return { type: "account" };
    if (parts[0] === "bestellung" && parts[1]) return { type: "order", id: parseInt(parts[1], 10) || 0 };
    if (parts[0] === "seite" && parts[1]) return { type: "cms", slug: decodeURIComponent(parts.slice(1).join("/")) };
    if (parts[0] === "page" && parts[1]) return { type: "cms", slug: decodeURIComponent(parts.slice(1).join("/")) };
    if (parts[0] === "news") return { type: "news" };
    if (parts[0] === "referenzen") return { type: "references" };
    if (parts[0] === "konfigurator") {
      return { type: "configurator", slug: parts[1] ? decodeURIComponent(parts.slice(1).join("/")) : "" };
    }
    return { type: "home", categoryId: 0, search: "" };
  }

  function extractPageSlug(url) {
    var s = String(url || "");
    var m = s.match(/\/page\/([^/?#]+)/i) || s.match(/\/seite\/([^/?#]+)/i);
    return m ? decodeURIComponent(m[1]) : "";
  }

  function lastPathSegment(url) {
    var s = String(url || "").split("?")[0].split("#")[0].replace(/\/+$/, "");
    var parts = s.split("/").filter(Boolean);
    return parts.length ? parts[parts.length - 1] : "";
  }

  function rewriteCmsHref(item) {
    var type = (item && item.link_type) || "";
    var raw = String((item && item.href) || "");
    if (type === "shop" || type === "home") return href("/");
    if (type === "references") return href("/referenzen");
    if (type === "contact") return href("/seite/kontakt");
    if (type === "page") {
      var slug = extractPageSlug(raw) || lastPathSegment(raw);
      return slug && slug !== "page" ? href("/seite/" + slug) : href("/");
    }
    if (type === "configurator") {
      if (!configurator.enabled) return href("/");
      var seg = lastPathSegment(raw);
      if (!seg || seg === "poolshop" || seg === "index.html" || seg === "webshop" || seg === "konfigurator") {
        return href("/konfigurator");
      }
      return href("/konfigurator/" + seg);
    }
    if (type === "anchor") {
      var a = raw.charAt(0) === "#" ? raw : "#" + raw.replace(/^#/, "");
      return href("/") + a;
    }
    if (/^https?:\/\//i.test(raw)) {
      var pageSlug = extractPageSlug(raw);
      if (pageSlug) return href("/seite/" + pageSlug);
      if (/\/referenzen(?:\/|$)/i.test(raw)) return href("/referenzen");
      if (/\/news(?:\/|$)/i.test(raw)) return href("/news");
      if (/\/shop(?:\/|$)/i.test(raw)) return href("/");
      return raw;
    }
    if (extractPageSlug(raw)) return href("/seite/" + extractPageSlug(raw));
    if (/\/referenzen(?:\/|$)/i.test(raw)) return href("/referenzen");
    if (/\/news(?:\/|$)/i.test(raw)) return href("/news");
    if (/\/shop(?:\/|$)/i.test(raw) || raw === "/" || raw === "") return href("/");
    if (raw.charAt(0) === "#") return href("/") + raw;
    if (configurator.enabled && /\/poolshop\/?$/i.test(raw)) return href("/konfigurator");
    var poolMatch = raw.match(/\/poolshop\/([^/?#]+)/i);
    if (configurator.enabled && poolMatch) {
      var ps = poolMatch[1];
      if (ps !== "index.html" && ps !== "shop" && ps !== "page" && ps !== "news" && ps !== "referenzen") {
        return href("/konfigurator/" + ps);
      }
    }
    return raw;
  }

  function cmsMenuHtml(items, cls) {
    return (items || [])
      .map(function (it) {
        var kids = it.children || [];
        var link = rewriteCmsHref(it);
        if (!link) return "";
        var extra = it.open_new_tab ? ' target="_blank" rel="noopener"' : "";
        if (kids.length) {
          return (
            '<details class="ws-drop"><summary>' +
            escapeHtml(it.label || "") +
            "</summary><div class=\"ws-drop__list\">" +
            cmsMenuHtml(kids, cls) +
            "</div></details>"
          );
        }
        return (
          '<a href="' +
          escapeHtml(link) +
          '" class="' +
          (cls || "") +
          '"' +
          extra +
          ">" +
          escapeHtml(it.label || "") +
          "</a>"
        );
      })
      .join("");
  }

  function renderCmsNav() {
    var host = document.getElementById("ws-nav-cms");
    if (!host) return;
    var menus = (CMS && CMS.menus) || {};
    host.innerHTML = cmsMenuHtml(menus.header || [], "");
  }

  function renderCmsFooter() {
    var inner = document.getElementById("ws-footer-inner");
    if (!inner) return;
    var site = (CMS && CMS.site) || siteMeta || {};
    var menus = (CMS && CMS.menus) || {};
    var phone = site.contact_phone || "+43 2272 641 80";
    var email = site.contact_email || "office@quellwerk.at";
    var street = site.contact_street || "";
    var tagline = site.tagline || "Heizung. Sanitär. Pool.";
    var legal = site.footer_legal || "© 2026 Quellwerk Installationen GmbH · Unverbindliche Demo";
    function col(title, items) {
      if (!items || !items.length) return "";
      return (
        "<div><h3>" +
        escapeHtml(title) +
        "</h3><ul>" +
        items
          .map(function (it) {
            return (
              "<li><a href=\"" +
              escapeHtml(rewriteCmsHref(it)) +
              '"' +
              (it.open_new_tab ? ' target="_blank" rel="noopener"' : "") +
              ">" +
              escapeHtml(it.label || "") +
              "</a></li>"
            );
          })
          .join("") +
        "</ul></div>"
      );
    }
    inner.innerHTML =
      '<div class="ws-footer__grid">' +
      "<div><p><strong id=\"ws-footer-name\">" +
      escapeHtml(site.site_name || siteName) +
      "</strong></p><p class=\"ws-muted\">" +
      escapeHtml(tagline) +
      "</p>" +
      (street ? "<p>" + escapeHtml(street) + "</p>" : "") +
      '<p class="ws-footer__links"><a href="mailto:' +
      escapeHtml(email) +
      '">' +
      escapeHtml(email) +
      '</a><br><a href="tel:' +
      escapeHtml(phone.replace(/\s/g, "")) +
      '">' +
      escapeHtml(phone) +
      "</a></p></div>" +
      col("Unternehmen", menus.footer_unternehmen) +
      col("Rechtliches", menus.footer_recht) +
      col("Mehr", menus.footer_konfig) +
      "</div>" +
      '<p class="ws-footer__copy">' +
      escapeHtml(legal) +
      "</p>";
  }

  function getSessionToken() {
    return localStorage.getItem(SESSION_KEY) || "";
  }

  function setSession(token, account) {
    if (token) localStorage.setItem(SESSION_KEY, token);
    else localStorage.removeItem(SESSION_KEY);
    if (account) localStorage.setItem(ACCOUNT_KEY, JSON.stringify(account));
    else localStorage.removeItem(ACCOUNT_KEY);
    updateChrome();
  }

  function getStoredAccount() {
    try {
      var raw = localStorage.getItem(ACCOUNT_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (_e) {
      return null;
    }
  }

  function getCart() {
    try {
      var raw = localStorage.getItem(CART_KEY);
      var arr = raw ? JSON.parse(raw) : [];
      return Array.isArray(arr) ? arr : [];
    } catch (_e) {
      return [];
    }
  }

  function saveCart(cart) {
    localStorage.setItem(CART_KEY, JSON.stringify(cart));
    updateCartBadge();
  }

  function cartCount() {
    return getCart().reduce(function (sum, row) {
      return sum + (Number(row.quantity) || 0);
    }, 0);
  }

  function cartProductRow(product, quantity) {
    var tax = Number(product.tax_rate) || 20;
    var baseNet = Number(product.base_price);
    var unitNet = Number(product.unit_price) || 0;
    var basePrice = Number.isFinite(baseNet) && baseNet > 0 ? baseNet : unitNet;
    var baseGross = roundMoney(basePrice * (1 + tax / 100));
    return {
      article_id: product.id,
      name: product.name,
      article_number: product.article_number,
      unit: product.unit || "Stk",
      tax_rate: tax,
      base_price: basePrice,
      base_price_gross: baseGross,
      unit_price: unitNet,
      unit_price_gross: Number(product.unit_price_gross) || roundMoney(unitNet * (1 + tax / 100)),
      discount_percent: product.discount_percent != null ? Number(product.discount_percent) : null,
      photo_url: product.photo_url || null,
      quantity: quantity,
    };
  }

  function addToCart(product, quantity) {
    var qty = Math.max(1, Number(quantity) || 1);
    var cart = getCart();
    var idx = cart.findIndex(function (r) {
      return Number(r.article_id) === Number(product.id);
    });
    var row = cartProductRow(product, qty);
    if (idx >= 0) {
      cart[idx].quantity = (Number(cart[idx].quantity) || 0) + qty;
      Object.assign(cart[idx], row, { quantity: cart[idx].quantity });
    } else {
      cart.push(row);
    }
    saveCart(cart);
  }

  function updateCartQty(articleId, quantity) {
    var cart = getCart();
    var idx = cart.findIndex(function (r) {
      return Number(r.article_id) === Number(articleId);
    });
    if (idx < 0) return;
    var qty = Number(quantity) || 0;
    if (qty <= 0) cart.splice(idx, 1);
    else cart[idx].quantity = qty;
    saveCart(cart);
  }

  function clearCart() {
    saveCart([]);
  }

  function cartTotals(cart) {
    var net = 0;
    var gross = 0;
    var listNet = 0;
    var listGross = 0;
    cart.forEach(function (r) {
      var q = Number(r.quantity) || 0;
      var unitNet = Number(r.unit_price) || 0;
      var unitGross = Number(r.unit_price_gross) || 0;
      net += unitNet * q;
      gross += unitGross * q;
      var tax = Number(r.tax_rate) || 20;
      var baseNet = Number(r.base_price);
      if (!Number.isFinite(baseNet) || baseNet <= 0) baseNet = unitNet;
      var baseGross = Number(r.base_price_gross);
      if (!Number.isFinite(baseGross) || baseGross <= 0) {
        baseGross = roundMoney(baseNet * (1 + tax / 100));
      }
      listNet += baseNet * q;
      listGross += baseGross * q;
    });
    return {
      net: net,
      gross: gross,
      list_net: listNet,
      list_gross: listGross,
      discount_net: Math.max(0, roundMoney(listNet - net)),
      discount_gross: Math.max(0, roundMoney(listGross - gross)),
    };
  }

  function shopApi(action, payload) {
    var base = cfg();
    var token = getSessionToken();
    var headers = { "Content-Type": "application/json", "X-Shop-Api-Key": base.apiKey };
    if (token) headers["X-Shop-Session"] = token;
    var body = Object.assign({ action: action, session_token: token }, payload || {});
    return fetch(base.apiUrl, {
      method: "POST",
      headers: headers,
      body: JSON.stringify(body),
    }).then(function (res) {
      return res.text().then(function (raw) {
        var data = {};
        try {
          data = raw ? JSON.parse(raw) : {};
        } catch (_e) {
          throw new Error("Ungültige Server-Antwort");
        }
        if (!res.ok || data.ok !== true) {
          throw new Error(data.message || data.error || "API-Fehler");
        }
        return data;
      });
    });
  }

  function refreshCartFromApi() {
    var cart = getCart();
    if (!cart.length) return Promise.resolve([]);
    return shopApi("shop_cart", {
      items: cart.map(function (r) {
        return { article_id: r.article_id, quantity: r.quantity };
      }),
    }).then(function (data) {
      if (data.account) setSession(getSessionToken(), data.account);
      var items = Array.isArray(data.items) ? data.items : [];
      if (items.length) saveCart(items);
      return items.length ? items : cart;
    });
  }

  function toast(message) {
    var el = document.getElementById("ws-toast");
    if (!el) return;
    el.hidden = false;
    el.textContent = message;
    el.classList.add("is-on");
    setTimeout(function () {
      el.classList.remove("is-on");
    }, 2200);
  }

  function updateCartBadge() {
    var badge = document.getElementById("ws-cart-badge");
    if (!badge) return;
    var n = cartCount();
    badge.textContent = String(n);
    badge.hidden = n <= 0;
  }

  function updateChrome() {
    updateCartBadge();
    var acc = getStoredAccount();
    var login = document.getElementById("ws-nav-login");
    var account = document.getElementById("ws-nav-account");
    if (login) login.hidden = !!acc;
    if (account) account.hidden = !acc;
    var nameEl = document.getElementById("ws-footer-name");
    if (nameEl) nameEl.textContent = siteName;
    var nav = document.getElementById("ws-nav");
    if (nav) {
      var shopLinks = nav.querySelector(".ws-nav__shop") || nav;
      var existing = document.getElementById("ws-nav-configurator");
      if (configurator.enabled) {
        if (!existing) {
          existing = document.createElement("a");
          existing.id = "ws-nav-configurator";
          existing.textContent = "Konfigurator";
          existing.setAttribute("data-nav", "/konfigurator");
          var cartLink = document.getElementById("ws-nav-cart");
          shopLinks.insertBefore(existing, cartLink);
        }
        existing.href = href("/konfigurator");
        existing.hidden = false;
      } else if (existing) {
        existing.hidden = true;
      }
    }
    var route = parseRoute();
    document.querySelectorAll(".ws-nav a[data-nav]").forEach(function (a) {
      var navPath = a.getAttribute("data-nav") || "";
      var active =
        (route.type === "home" && navPath === "/") ||
        (route.type === "configurator" && navPath === "/konfigurator") ||
        (route.type === "cart" && navPath === "/warenkorb") ||
        (route.type === "checkout" && navPath === "/warenkorb") ||
        ((route.type === "account" || route.type === "order") && navPath === "/konto") ||
        ((route.type === "login" || route.type === "register") && navPath === "/anmelden");
      a.classList.toggle("is-active", !!active);
    });
  }

  function applyCms(cms) {
    CMS = cms || null;
    var site = (cms && cms.site) || {};
    siteMeta = site;
    if (site.site_name) {
      siteName = site.site_name;
      document.title = site.site_name;
    }
    var logo = document.getElementById("ws-logo-img");
    var logoSrc = mediaUrl(site.logo_url) || "images/quellwerk-logo.svg";
    if (logo) {
      logo.src = logoSrc;
      logo.alt = site.site_name || "Quellwerk Installationen";
      var wrap = logo.closest(".ws-logo");
      if (wrap && site.logo_url) wrap.classList.add("ws-logo--cms");
    }
    var mark = document.getElementById("ws-logo-mark");
    if (mark) mark.textContent = siteName;
    renderCmsNav();
    renderCmsFooter();
    renderCookieBanner(site);
    applyStorefrontSkin(site);
  }

  function mediaUrl(url) {
    if (!url) return "";
    if (/^https?:\/\//i.test(url) || url.charAt(0) === "/") return url;
    var base = ((siteMeta && siteMeta.media_base_url) || "").replace(/\/$/, "");
    if (base) return base + "/" + url.replace(/^\//, "");
    return url;
  }

  function fallbackImg(url, alt) {
    var src = mediaUrl(url) || EMPTY_IMG;
    return '<img src="' + escapeHtml(src) + '" alt="' + escapeHtml(alt || "") + '" loading="lazy">';
  }

  function applyStorefrontSkin(site) {
    var theme = (site && site.theme) || {};
    var sf = (site && site.storefront) || {};
    var skin = String(sf.id || theme.storefront || "trade") || "trade";
    document.documentElement.setAttribute("data-ws-skin", skin);
    var meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute("content", sf.theme_color || SKIN_THEME[skin] || "#102227");
    var link = document.getElementById("ws-skin-custom");
    if (sf.custom && sf.css_url) {
      if (!link) {
        link = document.createElement("link");
        link.rel = "stylesheet";
        link.id = "ws-skin-custom";
        document.head.appendChild(link);
      }
      link.href = sf.css_url;
    } else if (link) {
      link.remove();
    }
  }

  function storefrontSkin() {
    return document.documentElement.getAttribute("data-ws-skin") || "trade";
  }

  function heroHeadline(skin) {
    if (skin === "classic") {
      return '<h1 class="ws-display"><span class="ws-display__ghost">Fachhandel</span><span class="ws-display__line">Heizung, Sanitär</span><span class="ws-display__line">und <em>Pool.</em></span></h1>';
    }
    if (skin === "playful") {
      return '<h1 class="ws-display"><span class="ws-display__ghost">Wasser</span><span class="ws-display__line">Werkstatt</span><span class="ws-display__line">&amp; <em>Wohnen.</em></span></h1>';
    }
    if (skin === "trade") {
      return '<h1 class="ws-display"><span class="ws-display__ghost">Werk</span><span class="ws-display__line">Wärme, Wasser</span><span class="ws-display__line">&amp; <em>Pool.</em></span></h1>';
    }
    if (skin === "flare") {
      return '<h1 class="ws-display"><span class="ws-display__ghost">FLARE</span><span class="ws-display__line">Wärme wird</span><span class="ws-display__line"><em>sichtbar.</em></span></h1>';
    }
    if (skin === "showroom") {
      return '<h1 class="ws-display"><span class="ws-display__ghost">Fachbetrieb</span><span class="ws-display__line">für Baustelle</span><span class="ws-display__line">und <em>Garten.</em></span></h1>';
    }
    return '<h1 class="ws-display"><span class="ws-display__ghost">QUELL</span><span class="ws-display__line">Wärme, die man <em>sieht</em></span><span class="ws-display__line">Wasser, das bleibt.</span></h1>';
  }

  function renderCookieBanner(site) {
    if (!site || !site.cookie_enabled) return;
    if (localStorage.getItem("ws_cookie_ok") === "1") return;
    if (document.getElementById("ws-cookie")) return;
    var bar = document.createElement("div");
    bar.id = "ws-cookie";
    bar.className = "ws-cookie";
    bar.innerHTML =
      "<p>" +
      escapeHtml(site.cookie_text || "Wir verwenden Cookies, um den Shop nutzbar zu machen.") +
      '</p><button type="button" class="ws-btn ws-btn--primary" id="ws-cookie-ok">Verstanden</button>';
    document.body.appendChild(bar);
    document.getElementById("ws-cookie-ok").onclick = function () {
      localStorage.setItem("ws_cookie_ok", "1");
      bar.remove();
    };
  }

  function flattenCats(nodes, acc, depth) {
    acc = acc || [];
    depth = depth || 0;
    (nodes || []).forEach(function (n) {
      acc.push({ id: n.id, name: n.name, product_count: n.product_count, depth: depth });
      if (n.children && n.children.length) flattenCats(n.children, acc, depth + 1);
    });
    return acc;
  }

  function productCard(p, index) {
    var prodHref = href("/produkt/" + p.id);
    var img =
      '<a href="' +
      prodHref +
      '">' +
      fallbackImg(p.photo_url, p.name || "") +
      "</a>";
    var sale =
      p.discount_percent ? '<span class="ws-sale">-' + escapeHtml(String(p.discount_percent)) + " %</span>" : "";
    return (
      '<article class="ws-card">' +
      '<div class="ws-card__img">' +
      img +
      "</div>" +
      '<div class="ws-card__body">' +
      '<p class="ws-card__cat">' +
      escapeHtml(p.category_name || "") +
      "</p>" +
      "<h3><a href=\"" +
      prodHref +
      '">' +
      escapeHtml(p.name) +
      "</a></h3>" +
      '<p class="ws-card__nr">' +
      escapeHtml(p.article_number || "") +
      "</p>" +
      '<p class="ws-card__price">' +
      formatEuro(p.unit_price_gross) +
      " <small>inkl. MwSt.</small>" +
      sale +
      "</p>" +
      '<div class="ws-card__actions">' +
      '<a class="ws-btn ws-btn--ghost" href="' +
      prodHref +
      '">Details</a>' +
      '<button type="button" class="ws-btn ws-btn--primary ws-add" data-id="' +
      p.id +
      '">In den Warenkorb</button>' +
      "</div></div></article>"
    );
  }

  function bindAddButtons(root, products) {
    root.querySelectorAll(".ws-add").forEach(function (btn) {
      btn.onclick = function () {
        var id = parseInt(btn.getAttribute("data-id"), 10);
        var p = products.find(function (x) {
          return Number(x.id) === id;
        });
        if (!p) return;
        addToCart(p, 1);
        toast("Artikel wurde in den Warenkorb gelegt.");
      };
    });
  }

  async function loadCatalogPages(filters) {
    var page = 1;
    var all = [];
    var total = 0;
    var account = null;
    var limit = 200;
    do {
      var data = await shopApi(
        "shop_catalog",
        Object.assign({}, filters, { page: page, limit: limit })
      );
      if (data.account) account = data.account;
      var batch = Array.isArray(data.products) ? data.products : [];
      total = Number(data.total) || 0;
      all = all.concat(batch);
      page += 1;
    } while (all.length < total && batch.length > 0 && page <= 20);
    return { products: all, total: total, account: account };
  }

  async function renderHome(app, route) {
    app.innerHTML = '<p class="ws-loading">Katalog wird geladen…</p>';
    try {
      var catData = await shopApi("shop_categories", {});
      var prodData = await loadCatalogPages({
        category_id: route.categoryId || 0,
        search: route.search || "",
      });
      if (prodData.account) setSession(getSessionToken(), prodData.account);
      var products = prodData.products || [];
      var cats = flattenCats(catData.categories || []);
      var chips =
        '<button type="button" class="ws-chip' +
        (!route.categoryId ? " is-active" : "") +
        '" data-cat="0">Alle</button>' +
        cats
          .map(function (c) {
            return (
              '<button type="button" class="ws-chip' +
              (route.categoryId === c.id ? " is-active" : "") +
              '" data-cat="' +
              c.id +
              '">' +
              escapeHtml(c.name) +
              (c.product_count ? " (" + c.product_count + ")" : "") +
              "</button>"
            );
          })
          .join("");
      var grid = products.length
        ? '<div class="ws-bento">' +
          products
            .map(function (p, i) {
              return productCard(p, i);
            })
            .join("") +
          "</div>"
        : '<p class="ws-empty">Keine Artikel gefunden.</p>';
      var featured = products.find(function (p) {
        return p.photo_url;
      }) || products[0];
      var stageSrc = (featured && featured.photo_url) || HERO_IMG;
      var stageLabel =
        featured && featured.photo_url
          ? featured.name || "Aktueller Artikel"
          : "Pool & Installation";
      var stageImg =
        '<aside class="ws-stage__aside"><img src="' +
        escapeHtml(stageSrc) +
        '" alt=""><span class="ws-stage__stamp">' +
        escapeHtml(stageLabel) +
        "</span></aside>";
      var cfgTeaser = "";
      if (configurator.enabled) {
        cfgTeaser =
          '<a class="ws-btn ws-btn--ghost" href="' +
          href("/konfigurator") +
          '">Produkt konfigurieren</a>';
      }
      var tagline =
        (siteMeta && siteMeta.tagline) ||
        "Heizung, Sanitär und Poolbau aus einem Betrieb – Material und Montage aus Tulln.";
      var hero = heroHeadline(storefrontSkin());
      app.innerHTML =
        '<section class="ws-stage">' +
        "<div><p class=\"ws-kicker\">" +
        escapeHtml(siteName) +
        " · Tulln</p>" +
        hero +
        '<p class="ws-lede">' +
        escapeHtml(tagline) +
        "</p>" +
        '<div class="ws-stage__cta"><a class="ws-btn ws-btn--primary" href="#ws-catalog">Ins Sortiment</a>' +
        cfgTeaser +
        "</div></div>" +
        stageImg +
        "</section>" +
        '<div class="ws-toolbar" id="ws-catalog">' +
        '<form class="ws-search" id="ws-search-form">' +
        '<input type="search" id="ws-q" placeholder="Artikel, Nummer oder Kategorie…" value="' +
        escapeHtml(route.search || "") +
        '">' +
        '<button type="submit" class="ws-btn ws-btn--primary">Suchen</button>' +
        "</form></div>" +
        '<div class="ws-cats">' +
        chips +
        "</div>" +
        grid;
      document.getElementById("ws-search-form").onsubmit = function (ev) {
        ev.preventDefault();
        var q = (document.getElementById("ws-q").value || "").trim();
        navigate("/", q ? { q: q } : undefined);
      };
      app.querySelectorAll(".ws-chip").forEach(function (btn) {
        btn.onclick = function () {
          var id = parseInt(btn.getAttribute("data-cat"), 10) || 0;
          var q = (document.getElementById("ws-q").value || "").trim();
          var query = {};
          if (id) query.category = id;
          if (q) query.q = q;
          navigate("/", Object.keys(query).length ? query : undefined);
        };
      });
      bindAddButtons(app, products);
    } catch (e) {
      app.innerHTML = '<div class="ws-alert ws-alert--err">' + escapeHtml(e.message) + "</div>";
    }
  }

  async function renderProduct(app, id) {
    app.innerHTML = '<p class="ws-loading">Artikel wird geladen…</p>';
    try {
      var data = await shopApi("shop_product", { article_id: id });
      var p = data.product;
      var minQ = p.min_order_qty || p.min_sales_qty || 1;
      app.innerHTML =
        '<a class="ws-back" href="' +
        href("/") +
        '">← Zurück zum Shop</a>' +
        '<div class="ws-detail">' +
        '<div class="ws-detail__img">' +
        fallbackImg(p.photo_url, p.name || "") +
        "</div><div>" +
        (p.category_name ? '<p class="ws-card__cat">' + escapeHtml(p.category_name) + "</p>" : "") +
        "<h1>" +
        escapeHtml(p.name) +
        "</h1>" +
        "<p class=\"ws-muted\">Art.-Nr. " +
        escapeHtml(p.article_number || "") +
        "</p>" +
        '<p class="ws-card__price" style="font-size:24px">' +
        formatEuro(p.unit_price_gross) +
        " <small>inkl. " +
        escapeHtml(String(p.tax_rate || 20)) +
        "% MwSt. · netto " +
        formatEuro(p.unit_price) +
        "</small></p>" +
        (p.discount_percent
          ? '<p class="ws-sale">Ihr Rabatt: ' + escapeHtml(String(p.discount_percent)) + " %</p>"
          : "") +
        (p.description
          ? "<p>" + escapeHtml(p.description).replace(/\n/g, "<br>") + "</p>"
          : "") +
        "<p>" +
        (p.in_stock ? "✓ Verfügbar" : "Nicht am Lager") +
        (p.unit ? " · Einheit: " + escapeHtml(p.unit) : "") +
        "</p>" +
        '<p><label>Menge <input class="ws-qty" type="number" id="ws-qty" min="' +
        minQ +
        '" step="any" value="' +
        minQ +
        '"></label></p>' +
        '<p><button type="button" class="ws-btn ws-btn--primary" id="ws-add-detail">In den Warenkorb</button> ' +
        '<a class="ws-btn ws-btn--ghost" href="' +
        href("/warenkorb") +
        '">Zum Warenkorb</a></p>' +
        "</div></div>";
      document.getElementById("ws-add-detail").onclick = function () {
        var q = Number(document.getElementById("ws-qty").value) || minQ;
        addToCart(p, q);
        toast("Artikel wurde in den Warenkorb gelegt.");
      };
    } catch (e) {
      app.innerHTML = '<div class="ws-alert ws-alert--err">' + escapeHtml(e.message) + "</div>";
    }
  }

  function totalsHtml(totals) {
    var html =
      "<dl class=\"ws-totals\">" +
      "<div><dt>Zwischensumme</dt><dd>" +
      formatEuro(totals.list_gross || totals.gross) +
      "</dd></div>";
    if ((totals.discount_gross || 0) > 0.009) {
      html +=
        "<div><dt>Rabatt</dt><dd>−" + formatEuro(totals.discount_gross) + "</dd></div>";
    }
    html +=
      "<div class=\"grand\"><dt>Gesamt inkl. MwSt.</dt><dd>" +
      formatEuro(totals.gross) +
      "</dd></div></dl>";
    return html;
  }

  function cartRowsHtml(cart) {
    return cart
      .map(function (r) {
        var img = fallbackImg(r.photo_url, r.name || "");
        return (
          '<div class="ws-row">' +
          img +
          "<div><strong>" +
          escapeHtml(r.name) +
          "</strong><div class=\"ws-muted\">" +
          escapeHtml(r.article_number || "") +
          "</div></div>" +
          '<input type="number" min="0" step="any" value="' +
          escapeHtml(String(r.quantity)) +
          '" data-id="' +
          r.article_id +
          '" class="ws-cart-qty">' +
          "<div>" +
          formatEuro((Number(r.unit_price_gross) || 0) * (Number(r.quantity) || 0)) +
          ' <button type="button" class="ws-remove" data-id="' +
          r.article_id +
          '">Entfernen</button></div></div>'
        );
      })
      .join("");
  }

  async function renderCart(app) {
    app.innerHTML = '<p class="ws-loading">Warenkorb wird geladen…</p>';
    var cart = getCart();
    try {
      if (cart.length) cart = await refreshCartFromApi();
    } catch (_e) {
      cart = getCart();
    }
    if (!cart.length) {
      app.innerHTML =
        '<div class="ws-empty"><h1>Warenkorb</h1><p>Ihr Warenkorb ist leer.</p>' +
        '<p><a class="ws-btn ws-btn--primary" href="' +
        href("/") +
        '">Zum Shop</a></p></div>';
      return;
    }
    var totals = cartTotals(cart);
    app.innerHTML =
      "<h1>Warenkorb</h1>" +
      '<div class="ws-layout">' +
      '<div class="ws-panel">' +
      cartRowsHtml(cart) +
      "</div>" +
      '<aside class="ws-panel">' +
      "<h2>Summe</h2>" +
      totalsHtml(totals) +
      '<p><a class="ws-btn ws-btn--primary ws-btn--block" href="' +
      href("/kasse") +
      '">Zur Kasse</a></p>' +
      '<p><a href="' +
      href("/") +
      '">← Weiter einkaufen</a></p>' +
      "</aside></div>";
    app.querySelectorAll(".ws-cart-qty").forEach(function (inp) {
      inp.onchange = function () {
        updateCartQty(inp.getAttribute("data-id"), inp.value);
        renderCart(app);
      };
    });
    app.querySelectorAll(".ws-remove").forEach(function (btn) {
      btn.onclick = function () {
        updateCartQty(btn.getAttribute("data-id"), 0);
        renderCart(app);
      };
    });
  }

  function field(label, id, attrs) {
    return (
      "<label>" +
      escapeHtml(label) +
      '<input id="' +
      id +
      '" ' +
      (attrs || "") +
      "></label>"
    );
  }

  async function renderCheckout(app) {
    if (!getCart().length) {
      navigate("/warenkorb");
      return;
    }
    app.innerHTML = '<p class="ws-loading">Kasse wird geladen…</p>';
    var cart = getCart();
    var mollie = null;
    try {
      cart = await refreshCartFromApi();
      var conf = await shopApi("shop_config", {});
      mollie = conf.mollie || null;
      if (conf.configurator_enabled != null) {
        configurator.enabled = !!conf.configurator_enabled;
        configurator.url = conf.configurator_url || defaultConfiguratorUrl();
        updateChrome();
      }
    } catch (_e) {
      cart = getCart();
    }
    if (!cart.length) {
      navigate("/warenkorb");
      return;
    }
    var totals = cartTotals(cart);
    var acc = getStoredAccount();
    var loggedIn = !!getSessionToken();
    var mollieEnabled = !!(mollie && mollie.enabled);
    var mollieHint = "";
    if (mollieEnabled) {
      if ((mollie.mode || "full") === "full") mollieHint = "Sie zahlen den gesamten Bestellbetrag sicher online.";
      else if (mollie.mode === "percent") mollieHint = "Online-Zahlung: " + (mollie.percent || 100) + " % des Bestellwerts.";
      else mollieHint = "Online-Zahlung: fester Betrag " + formatEuro(mollie.fixed || 0) + ".";
    }

    var guestOrDelivery = loggedIn
      ? "<h3>Lieferadresse</h3>" +
        '<div class="ws-form-row">' +
        field("Straße", "ws-del-street", 'value="' + escapeHtml(acc.street || "") + '"') +
        field("PLZ", "ws-del-zip", 'value="' + escapeHtml(acc.zip_code || "") + '"') +
        "</div>" +
        '<div class="ws-form-row">' +
        field("Ort", "ws-del-city", 'value="' + escapeHtml(acc.city || "") + '"') +
        field("Land", "ws-del-country", 'value="' + escapeHtml(acc.country || "Österreich") + '"') +
        "</div>"
      : "<h3>Ihre Daten (Gastbestellung)</h3>" +
        '<p class="ws-muted">Oder <a href="' +
        href("/anmelden") +
        '">anmelden</a> / <a href="' +
        href("/registrieren") +
        '">Konto anlegen</a>.</p>' +
        '<div class="ws-form-row">' +
        field("Vorname", "ws-guest-first", "required") +
        field("Nachname", "ws-guest-last", "required") +
        "</div>" +
        field("E-Mail", "ws-guest-email", 'type="email" required') +
        field("Telefon", "ws-guest-phone", "") +
        field("Straße", "ws-guest-street", "required") +
        '<div class="ws-form-row">' +
        field("PLZ", "ws-guest-zip", "required") +
        field("Ort", "ws-guest-city", "required") +
        "</div>" +
        field("Land", "ws-guest-country", 'value="Österreich"');

    app.innerHTML =
      "<h1>Kasse</h1>" +
      '<div class="ws-layout">' +
      '<div class="ws-panel"><form class="ws-form" id="ws-checkout-form">' +
      guestOrDelivery +
      '<label class="ws-check"><input type="checkbox" id="ws-billing-same" checked> Rechnungsadresse entspricht Lieferadresse</label>' +
      '<div id="ws-billing-fields" hidden><h3>Rechnungsadresse</h3>' +
      field("Straße", "ws-bill-street", "") +
      '<div class="ws-form-row">' +
      field("PLZ", "ws-bill-zip", "") +
      field("Ort", "ws-bill-city", "") +
      "</div>" +
      field("Land", "ws-bill-country", 'value="Österreich"') +
      "</div>" +
      '<label>Hinweis zur Bestellung<textarea id="ws-note" rows="3"></textarea></label>' +
      (mollieEnabled
        ? '<label class="ws-check"><input type="checkbox" id="ws-pay-online" checked> Online bezahlen (Mollie)<br><span class="ws-muted">' +
          escapeHtml(mollieHint) +
          "</span></label>"
        : "") +
      '<div id="ws-checkout-err" class="ws-alert ws-alert--err" hidden></div>' +
      '<button type="submit" class="ws-btn ws-btn--primary ws-btn--block" id="ws-checkout-btn">Zahlungspflichtig bestellen</button>' +
      "</form></div>" +
      '<aside class="ws-panel"><h2>Ihre Bestellung</h2>' +
      cart
        .map(function (r) {
          return (
            "<p>" +
            escapeHtml(r.name) +
            " × " +
            escapeHtml(String(r.quantity)) +
            " <strong style=\"float:right\">" +
            formatEuro((Number(r.unit_price_gross) || 0) * (Number(r.quantity) || 0)) +
            "</strong></p>"
          );
        })
        .join("") +
      totalsHtml(totals) +
      '<p><a href="' +
      href("/warenkorb") +
      '">← Warenkorb</a></p></aside></div>';

    var same = document.getElementById("ws-billing-same");
    var bill = document.getElementById("ws-billing-fields");
    same.addEventListener("change", function () {
      bill.hidden = same.checked;
    });

    document.getElementById("ws-checkout-form").onsubmit = async function (ev) {
      ev.preventDefault();
      var errEl = document.getElementById("ws-checkout-err");
      var btn = document.getElementById("ws-checkout-btn");
      errEl.hidden = true;
      btn.disabled = true;
      var val = function (id) {
        var el = document.getElementById(id);
        return el ? el.value : "";
      };
      try {
        var payload = {
          items: getCart().map(function (r) {
            return { article_id: r.article_id, quantity: r.quantity };
          }),
          note: val("ws-note"),
          pay_online: !!(document.getElementById("ws-pay-online") && document.getElementById("ws-pay-online").checked),
        };
        if (!loggedIn) {
          payload.guest = {
            first_name: val("ws-guest-first"),
            last_name: val("ws-guest-last"),
            email: val("ws-guest-email"),
            phone: val("ws-guest-phone"),
            street: val("ws-guest-street"),
            zip_code: val("ws-guest-zip"),
            city: val("ws-guest-city"),
            country: val("ws-guest-country") || "Österreich",
          };
        } else {
          payload.delivery = {
            street: val("ws-del-street"),
            zip_code: val("ws-del-zip"),
            city: val("ws-del-city"),
            country: val("ws-del-country"),
          };
        }
        payload.billing_same = same.checked;
        if (!same.checked) {
          payload.billing = {
            street: val("ws-bill-street"),
            zip_code: val("ws-bill-zip"),
            city: val("ws-bill-city"),
            country: val("ws-bill-country") || "Österreich",
          };
        }
        var data = await shopApi("shop_checkout", payload);
        if (data.checkout_url) {
          clearCart();
          window.location.href = data.checkout_url;
          return;
        }
        clearCart();
        app.innerHTML =
          '<div class="ws-success"><h1>Bestellung eingegangen</h1><p>' +
          escapeHtml(data.message || "Vielen Dank.") +
          "</p><p><strong>" +
          escapeHtml(data.order_number || "") +
          "</strong> · " +
          formatEuro(data.total_amount) +
          "</p>" +
          (data.email_sent
            ? "<p>Bestätigung per E-Mail" + (data.pdf_attached ? " mit PDF-Auftrag" : "") + " unterwegs.</p>"
            : '<p class="ws-muted">Hinweis: E-Mail-Bestätigung konnte nicht gesendet werden.</p>') +
          '<p><a class="ws-btn ws-btn--primary" href="' +
          href("/") +
          '">Zurück zum Shop</a></p></div>';
      } catch (e) {
        errEl.textContent = e.message;
        errEl.hidden = false;
        btn.disabled = false;
      }
    };
  }

  function renderAuth(app, type) {
    var isLogin = type === "login";
    app.innerHTML =
      "<h1>" +
      (isLogin ? "Anmelden" : "Registrieren") +
      "</h1>" +
      '<div class="ws-panel" style="max-width:480px;margin:0 auto;">' +
      '<form class="ws-form" id="ws-auth-form">' +
      (isLogin
        ? ""
        : "<label>Konto-Typ<select name=\"account_type\" id=\"ws-reg-type\"><option value=\"b2c\">Privat (B2C)</option><option value=\"b2b\">Firma (B2B)</option></select></label>" +
          '<label id="ws-reg-company-wrap" hidden>Firma<input name="company_name" id="ws-reg-company"></label>' +
          '<div class="ws-form-row"><label>Vorname<input name="first_name" required></label><label>Nachname<input name="last_name" required></label></div>') +
      '<label>E-Mail<input type="email" name="email" required></label>' +
      (isLogin ? "" : "<label>Telefon<input name=\"phone\"></label>" + fieldLike()) +
      '<label>Passwort<input type="password" name="password" required minlength="8"></label>' +
      '<div id="ws-auth-err" class="ws-alert ws-alert--err" hidden></div>' +
      '<button type="submit" class="ws-btn ws-btn--primary ws-btn--block">' +
      (isLogin ? "Anmelden" : "Registrieren") +
      "</button></form>" +
      "<p>" +
      (isLogin
        ? 'Noch kein Konto? <a href="' + href("/registrieren") + '">Registrieren</a>'
        : 'Bereits Kunde? <a href="' + href("/anmelden") + '">Anmelden</a>') +
      "</p></div>";

    function fieldLike() {
      return (
        "<label>Straße<input name=\"street\"></label>" +
        '<div class="ws-form-row"><label>PLZ<input name="zip_code"></label><label>Ort<input name="city"></label></div>'
      );
    }

    if (!isLogin) {
      var typeSel = document.getElementById("ws-reg-type");
      var wrap = document.getElementById("ws-reg-company-wrap");
      var company = document.getElementById("ws-reg-company");
      var sync = function () {
        var b2b = typeSel.value === "b2b";
        wrap.hidden = !b2b;
        company.required = b2b;
        if (!b2b) company.value = "";
      };
      typeSel.onchange = sync;
      sync();
    }

    document.getElementById("ws-auth-form").onsubmit = async function (ev) {
      ev.preventDefault();
      var fd = new FormData(ev.target);
      var errEl = document.getElementById("ws-auth-err");
      errEl.hidden = true;
      try {
        if (isLogin) {
          var data = await shopApi("shop_login", { email: fd.get("email"), password: fd.get("password") });
          setSession(data.token, data.account);
          navigate(getCart().length ? "/kasse" : "/konto");
        } else {
          var dataR = await shopApi("shop_register", Object.fromEntries(fd.entries()));
          if (dataR.pending) {
            app.innerHTML =
              '<div class="ws-alert ws-alert--ok">' +
              escapeHtml(dataR.message) +
              '</div><p>B2B-Konten werden nach Prüfung freigeschaltet.</p><p><a href="' +
              href("/") +
              '">Zum Shop</a></p>';
            return;
          }
          if (dataR.token) setSession(dataR.token, dataR.account);
          navigate(getCart().length ? "/kasse" : "/konto");
        }
      } catch (e) {
        errEl.textContent = e.message;
        errEl.hidden = false;
      }
    };
  }

  function orderStatusLabel(status) {
    return (
      { draft: "In Prüfung", confirmed: "Bestätigt", in_progress: "In Bearbeitung", completed: "Abgeschlossen", cancelled: "Storniert" }[
        status
      ] ||
      status ||
      "—"
    );
  }

  function paymentStatusLabel(status) {
    return { unpaid: "Offen", partial: "Teilweise bezahlt", paid: "Bezahlt" }[status] || status || "—";
  }

  function trackingCell(order) {
    var url = String(order.tracking_url || "").trim();
    var number = String(order.tracking_number || "").trim();
    if (url) {
      return (
        '<a href="' +
        escapeHtml(url) +
        '" target="_blank" rel="noopener noreferrer">Verfolgen</a>'
      );
    }
    return number ? escapeHtml(number) : "—";
  }

  async function renderAccount(app) {
    if (!getSessionToken()) {
      navigate("/anmelden");
      return;
    }
    app.innerHTML = '<p class="ws-loading">Konto wird geladen…</p>';
    try {
      var accData = await shopApi("shop_account", {});
      var ordData = await shopApi("shop_orders", {});
      if (accData.account) setSession(getSessionToken(), accData.account);
      var acc = accData.account || {};
      var orders = ordData.orders || [];
      var rows = orders.length
        ? orders
            .map(function (o) {
              return (
                "<tr><td><a href=\"" +
                href("/bestellung/" + o.id) +
                '">' +
                escapeHtml(o.order_number || o.id) +
                "</a></td><td>" +
                escapeHtml(String(o.order_date || "").slice(0, 10)) +
                "</td><td>" +
                escapeHtml(orderStatusLabel(o.status)) +
                "</td><td>" +
                trackingCell(o) +
                "</td><td>" +
                formatEuro(o.total_amount) +
                "</td></tr>"
              );
            })
            .join("")
        : '<tr><td colspan="5">Noch keine Webshop-Bestellungen.</td></tr>';
      app.innerHTML =
        "<h1>Mein Konto</h1>" +
        '<div class="ws-layout">' +
        '<div class="ws-panel"><h2>Profil</h2><form class="ws-form" id="ws-profile">' +
        (acc.account_type === "b2b"
          ? "<label>Firma<input name=\"company_name\" value=\"" + escapeHtml(acc.company_name || "") + '"></label>'
          : "") +
        '<div class="ws-form-row"><label>Vorname<input name="first_name" required value="' +
        escapeHtml(acc.first_name || "") +
        '"></label><label>Nachname<input name="last_name" required value="' +
        escapeHtml(acc.last_name || "") +
        '"></label></div>' +
        "<label>E-Mail<input type=\"email\" value=\"" +
        escapeHtml(acc.email || "") +
        '" disabled></label>' +
        "<label>Telefon<input name=\"phone\" value=\"" +
        escapeHtml(acc.phone || "") +
        '"></label>' +
        "<label>Straße<input name=\"street\" value=\"" +
        escapeHtml(acc.street || "") +
        '"></label>' +
        '<div class="ws-form-row"><label>PLZ<input name="zip_code" value="' +
        escapeHtml(acc.zip_code || "") +
        '"></label><label>Ort<input name="city" value="' +
        escapeHtml(acc.city || "") +
        '"></label></div>' +
        "<label>Land<input name=\"country\" value=\"" +
        escapeHtml(acc.country || "Österreich") +
        '"></label>' +
        '<div id="ws-profile-err" class="ws-alert ws-alert--err" hidden></div>' +
        '<div id="ws-profile-ok" class="ws-alert ws-alert--ok" hidden></div>' +
        '<button type="submit" class="ws-btn ws-btn--primary">Speichern</button>' +
        ' <button type="button" class="ws-btn ws-btn--ghost" id="ws-logout">Abmelden</button>' +
        "</form></div>" +
        '<div class="ws-panel"><h2>Bestellungen</h2>' +
        '<table class="ws-table"><thead><tr><th>Auftrag</th><th>Datum</th><th>Status</th><th>Sendung</th><th>Summe</th></tr></thead><tbody>' +
        rows +
        "</tbody></table></div></div>";
      document.getElementById("ws-logout").onclick = function () {
        shopApi("shop_logout", {}).finally(function () {
          setSession("", null);
          navigate("/");
        });
      };
      document.getElementById("ws-profile").onsubmit = async function (ev) {
        ev.preventDefault();
        var fd = new FormData(ev.target);
        var errEl = document.getElementById("ws-profile-err");
        var okEl = document.getElementById("ws-profile-ok");
        errEl.hidden = true;
        okEl.hidden = true;
        try {
          var data = await shopApi("shop_update_profile", Object.fromEntries(fd.entries()));
          if (data.account) setSession(getSessionToken(), data.account);
          okEl.textContent = data.message || "Gespeichert.";
          okEl.hidden = false;
        } catch (e) {
          errEl.textContent = e.message;
          errEl.hidden = false;
        }
      };
    } catch (e) {
      app.innerHTML =
        '<div class="ws-alert ws-alert--err">' +
        escapeHtml(e.message) +
        '</div><p><a href="' +
        href("/anmelden") +
        '">Anmelden</a></p>';
    }
  }

  async function renderOrder(app, orderId) {
    if (!getSessionToken()) {
      navigate("/anmelden");
      return;
    }
    if (!orderId) {
      navigate("/konto");
      return;
    }
    app.innerHTML = '<p class="ws-loading">Bestellung wird geladen…</p>';
    try {
      var data = await shopApi("shop_order", { order_id: orderId });
      var order = data.order || {};
      var items = Array.isArray(order.items) ? order.items : [];
      var rows = items.length
        ? items
            .map(function (item) {
              return (
                "<tr><td>" +
                escapeHtml(item.description || "—") +
                "</td><td>" +
                escapeHtml(String(item.quantity || 0).replace(".", ",")) +
                " " +
                escapeHtml(item.unit || "Stk") +
                "</td><td>" +
                formatEuro(item.unit_price) +
                "</td><td>" +
                formatEuro(item.total_price) +
                "</td></tr>"
              );
            })
            .join("")
        : '<tr><td colspan="4">Keine Positionen.</td></tr>';
      app.innerHTML =
        '<a class="ws-back" href="' +
        href("/konto") +
        '">← Mein Konto</a>' +
        "<h1>Bestellung " +
        escapeHtml(order.order_number || order.id) +
        "</h1>" +
        '<div class="ws-panel"><p>Datum: ' +
        escapeHtml(String(order.order_date || "").slice(0, 10)) +
        " · Status: " +
        escapeHtml(orderStatusLabel(order.status)) +
        (order.payment_status ? " · Zahlung: " + escapeHtml(paymentStatusLabel(order.payment_status)) : "") +
        "</p>" +
        (order.tracking_url || order.tracking_number
          ? "<p>Sendung: " + trackingCell(order) + "</p>"
          : "") +
        '<table class="ws-table"><thead><tr><th>Artikel</th><th>Menge</th><th>Einzelpreis</th><th>Summe</th></tr></thead><tbody>' +
        rows +
        "</tbody></table>" +
        "<p><strong>Gesamt: " +
        formatEuro(order.total_amount) +
        "</strong></p></div>";
    } catch (e) {
      app.innerHTML = '<div class="ws-alert ws-alert--err">' + escapeHtml(e.message) + "</div>";
    }
  }

  function configuratorEmbedSrc(slug) {
    var base = (configurator.url || defaultConfiguratorUrl()).replace(/\/+$/, "");
    var path = slug ? "/" + String(slug).replace(/^\/+|\/+$/g, "") : "/";
    return base + path + (path.indexOf("?") >= 0 ? "&" : "?") + "embed=1";
  }

  function renderConfigurator(app, slug) {
    if (!configurator.enabled) {
      app.innerHTML =
        '<div class="ws-empty"><h1>Konfigurator</h1><p>Der Produktkonfigurator ist derzeit nicht aktiv.</p>' +
        '<p><a class="ws-btn ws-btn--primary" href="' +
        href("/") +
        '">Zum Shop</a></p></div>';
      return;
    }
    app.classList.add("ws-main--embed");
    app.innerHTML =
      '<div class="ws-embed"><iframe id="ws-cfg-frame" title="Produktkonfigurator" src="' +
      escapeHtml(configuratorEmbedSrc(slug)) +
      '"></iframe></div>';
  }

  function contactFormHtml() {
    return (
      '<form class="ws-form ws-contact" id="ws-contact-form">' +
      '<div class="ws-form-row">' +
      field("Name", "ws-c-name", "required autocomplete=\"name\"") +
      field("E-Mail", "ws-c-email", 'type="email" required autocomplete="email"') +
      "</div>" +
      field("Betreff", "ws-c-subject", "") +
      "<label>Nachricht<textarea id=\"ws-c-message\" rows=\"5\" required></textarea></label>" +
      '<div id="ws-contact-msg" class="ws-alert" hidden></div>' +
      '<button type="submit" class="ws-btn ws-btn--primary">Nachricht senden</button></form>'
    );
  }

  function wireContactForm(root, formSlug) {
    var form = root.querySelector("#ws-contact-form");
    if (!form) return;
    form.onsubmit = async function (ev) {
      ev.preventDefault();
      var msg = document.getElementById("ws-contact-msg");
      msg.hidden = true;
      try {
        var data = await shopApi("submit_contact", {
          form_slug: formSlug || "kontakt",
          name: (document.getElementById("ws-c-name") || {}).value || "",
          email: (document.getElementById("ws-c-email") || {}).value || "",
          subject: (document.getElementById("ws-c-subject") || {}).value || "",
          message: (document.getElementById("ws-c-message") || {}).value || "",
        });
        msg.className = "ws-alert ws-alert--ok";
        msg.textContent = data.message || "Vielen Dank, Ihre Nachricht ist eingegangen.";
        msg.hidden = false;
        form.reset();
      } catch (e) {
        msg.className = "ws-alert ws-alert--err";
        msg.textContent = e.message;
        msg.hidden = false;
      }
    };
  }

  async function renderCmsPage(app, slug) {
    app.innerHTML = '<p class="ws-loading">Seite wird geladen…</p>';
    try {
      var data = await shopApi("page", { slug: slug, locale: "de" });
      var page = data.page || {};
      if (data.cms) applyCms(data.cms);
      document.title = (page.meta_title || page.title || siteName) + " · " + siteName;
      var feat =
        '<div class="ws-page-hero"><img src="' +
        escapeHtml(mediaUrl(page.featured_image) || HERO_IMG) +
        '" alt=""></div>';
      var showForm = page.show_contact_form || page.page_type === "contact";
      app.innerHTML =
        '<article class="ws-page">' +
        feat +
        "<h1>" +
        escapeHtml(page.title || "") +
        "</h1>" +
        (page.excerpt ? '<p class="ws-lede">' + escapeHtml(page.excerpt) + "</p>" : "") +
        '<div class="ws-rich">' +
        (page.content_html || "") +
        "</div>" +
        (showForm ? "<h2>Kontakt</h2>" + contactFormHtml() : "") +
        "</article>";
      if (showForm) wireContactForm(app, "kontakt");
      try {
        shopApi("track", { event_type: "page_view", page_slug: slug, locale: "de" });
      } catch (_e) {}
    } catch (e) {
      app.innerHTML =
        '<div class="ws-alert ws-alert--err">' +
        escapeHtml(e.message) +
        '</div><p><a class="ws-btn ws-btn--ghost" href="' +
        href("/") +
        '">Zum Shop</a></p>';
    }
  }

  async function renderNews(app) {
    var news = (CMS && CMS.news) || [];
    if (!news.length) {
      try {
        var data = await shopApi("config", {});
        if (data.cms) {
          applyCms(data.cms);
          news = data.cms.news || [];
        }
      } catch (_e) {}
    }
    var cards = news.length
      ? '<div class="ws-news-grid">' +
        news
          .map(function (n) {
            return (
              '<a class="ws-news-card" href="' +
              href("/seite/" + n.slug) +
              '">' +
              '<img src="' +
              escapeHtml(mediaUrl(n.featured_image) || EMPTY_IMG) +
              '" alt="">' +
              "<div><h3>" +
              escapeHtml(n.title || "") +
              "</h3><p class=\"ws-muted\">" +
              escapeHtml(n.excerpt || "") +
              "</p></div></a>"
            );
          })
          .join("") +
        "</div>"
      : '<p class="ws-empty">Aktuell keine Beiträge.</p>';
    app.innerHTML = '<div class="ws-page"><h1>News</h1>' + cards + "</div>";
  }

  async function renderReferences(app) {
    var refs = (CMS && CMS.references) || [];
    if (!refs.length) {
      try {
        var data = await shopApi("references", { locale: "de", limit: 24 });
        refs = data.references || [];
      } catch (_e) {}
    }
    var cards = refs.length
      ? '<div class="ws-ref-grid">' +
        refs
          .map(function (r) {
            var img = mediaUrl((r.images && r.images[0]) || r.image || r.featured_image || "") || EMPTY_IMG;
            var slug = r.slug || "";
            return (
              '<a class="ws-ref-card" href="' +
              (slug ? href("/seite/" + slug) : href("/referenzen")) +
              '">' +
              (img ? '<img src="' + escapeHtml(img) + '" alt="">' : "") +
              "<div><h3>" +
              escapeHtml(r.title || "Referenz") +
              "</h3><p class=\"ws-muted\">" +
              escapeHtml(r.excerpt || r.project_address || "") +
              "</p></div></a>"
            );
          })
          .join("") +
        "</div>"
      : '<p class="ws-empty">Noch keine Referenzen veröffentlicht.</p>';
    app.innerHTML = '<div class="ws-page"><h1>Referenzen</h1>' + cards + "</div>";
  }

  async function bootSite() {
    try {
      var conf = await shopApi("shop_config", {});
      configurator.enabled = !!conf.configurator_enabled;
      configurator.url = conf.configurator_url || defaultConfiguratorUrl();
    } catch (_e) {
      configurator.enabled = false;
    }
    try {
      var data = await shopApi("config", {});
      if (data.cms) applyCms(data.cms);
    } catch (_e) {}
    updateChrome();
  }

  function render() {
    var app = document.getElementById("app");
    if (!app) return;
    app.classList.remove("ws-main--embed");
    document.getElementById("ws-header").classList.remove("is-open");
    var toggle = document.getElementById("ws-nav-toggle");
    if (toggle) toggle.setAttribute("aria-expanded", "false");
    updateChrome();
    var route = parseRoute();
    if (route.type === "product") return renderProduct(app, route.id);
    if (route.type === "cart") return renderCart(app);
    if (route.type === "checkout") return renderCheckout(app);
    if (route.type === "login") return renderAuth(app, "login");
    if (route.type === "register") return renderAuth(app, "register");
    if (route.type === "account") return renderAccount(app);
    if (route.type === "order") return renderOrder(app, route.id);
    if (route.type === "cms") return renderCmsPage(app, route.slug);
    if (route.type === "news") return renderNews(app);
    if (route.type === "references") return renderReferences(app);
    if (route.type === "configurator") return renderConfigurator(app, route.slug);
    return renderHome(app, route);
  }

  document.getElementById("ws-nav-toggle").addEventListener("click", function () {
    var header = document.getElementById("ws-header");
    var open = header.classList.toggle("is-open");
    this.setAttribute("aria-expanded", open ? "true" : "false");
  });

  window.addEventListener("pointermove", function (e) {
    document.documentElement.style.setProperty("--spot-x", e.clientX + "px");
    document.documentElement.style.setProperty("--spot-y", e.clientY + "px");
  });

  window.addEventListener("message", function (ev) {
    var data = ev.data || {};
    if (data.type === "md-embed-height") {
      var frame = document.getElementById("ws-cfg-frame");
      if (frame && data.height) {
        frame.style.height = Math.max(640, Number(data.height) || 640) + "px";
      }
    }
    if (data.type === "md-webshop-nav" && data.path) {
      navigate(data.path, data.query || undefined);
    }
  });

  window.addEventListener("hashchange", render);
  bootSite().then(render);
})();
