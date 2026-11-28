/**
 * Poolshop – klassischer Webshop (Artikelstamm, Warenkorb, Bestellung)
 */
(function () {
  const SESSION_KEY = "pl_shop_session";
  const ACCOUNT_KEY = "pl_shop_account";
  const CART_KEY = "pl_shop_cart";

  function shopHref(path, query) {
    if (window.PLRouter) {
      return PLRouter.href(path, query);
    }
    const p = (path || "/shop").replace(/^\//, "");
    return "#" + p + (query ? "?" + (typeof query === "string" ? query : new URLSearchParams(query).toString()) : "");
  }

  function shopNav(path, query) {
    if (window.PLRouter) {
      PLRouter.navigate(path, query);
      return;
    }
    location.hash = (path || "/shop").replace(/^\//, "");
  }

  function getSessionToken() {
    return localStorage.getItem(SESSION_KEY) || "";
  }

  function setSession(token, account) {
    if (token) localStorage.setItem(SESSION_KEY, token);
    else localStorage.removeItem(SESSION_KEY);
    if (account) localStorage.setItem(ACCOUNT_KEY, JSON.stringify(account));
    else localStorage.removeItem(ACCOUNT_KEY);
    document.dispatchEvent(new CustomEvent("pl-shop-session-updated"));
  }

  function getStoredAccount() {
    try {
      const raw = localStorage.getItem(ACCOUNT_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (_e) {
      return null;
    }
  }

  function getCart() {
    try {
      const raw = localStorage.getItem(CART_KEY);
      const arr = raw ? JSON.parse(raw) : [];
      return Array.isArray(arr) ? arr : [];
    } catch (_e) {
      return [];
    }
  }

  function saveCart(cart) {
    localStorage.setItem(CART_KEY, JSON.stringify(cart));
    document.dispatchEvent(new CustomEvent("pl-shop-cart-updated"));
  }

  function defaultShopApi() {
    const cfg = window.POOLSHOP || {};
    return { apiUrl: cfg.apiUrl || "../api/shop/v1.php", apiKey: cfg.apiKey || "" };
  }

  function cartCount() {
    return getCart().reduce(function (sum, row) {
      return sum + (Number(row.quantity) || 0);
    }, 0);
  }

  function cartLinkHtml() {
    const n = cartCount();
    const label = "Warenkorb" + (n > 0 ? " (" + n + ")" : "");
    return (
      '<a href="' +
      shopHref("/shop/cart") +
      '" class="pl-btn pl-btn--ghost pl-btn--sm pl-btn--icon pl-shop-cart-link" data-href="' +
      shopHref("/shop/cart") +
      '" aria-label="' +
      escapeHtml(label) +
      '">' +
      '<span class="material-symbols-outlined pl-shop-btn-icon" aria-hidden="true">shopping_cart</span>' +
      '<span class="pl-shop-btn-label">Warenkorb</span>' +
      (n > 0 ? ' <span class="pl-shop-cart-badge">' + n + "</span>" : "") +
      "</a>"
    );
  }

  function addToCart(product, quantity) {
    const qty = Math.max(1, Number(quantity) || 1);
    const cart = getCart();
    const idx = cart.findIndex(function (r) {
      return Number(r.article_id) === Number(product.id);
    });
    const row = cartProductRow(product, qty);
    if (idx >= 0) {
      cart[idx].quantity = (Number(cart[idx].quantity) || 0) + qty;
      Object.assign(cart[idx], row, { quantity: cart[idx].quantity });
    } else {
      cart.push(row);
    }
    saveCart(cart);
  }

  function cartProductRow(product, quantity) {
    const tax = Number(product.tax_rate) || 20;
    const baseNet = Number(product.base_price);
    const unitNet = Number(product.unit_price) || 0;
    const basePrice = Number.isFinite(baseNet) && baseNet > 0 ? baseNet : unitNet;
    const baseGross = roundMoney(basePrice * (1 + tax / 100));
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

  function roundMoney(n) {
    return Math.round((Number(n) || 0) * 100) / 100;
  }

  function rowHasDiscount(r) {
    const pct = Number(r.discount_percent) || 0;
    if (pct > 0.009) return true;
    const baseGross = Number(r.base_price_gross) || 0;
    const unitGross = Number(r.unit_price_gross) || 0;
    return baseGross > unitGross + 0.009;
  }

  function formatDiscountPercent(pct) {
    const v = Number(pct) || 0;
    if (v <= 0) return "";
    return (Math.round(v * 10) / 10).toLocaleString("de-AT", { maximumFractionDigits: 1 }) + " %";
  }

  function updateCartQty(articleId, quantity) {
    const cart = getCart();
    const idx = cart.findIndex(function (r) {
      return Number(r.article_id) === Number(articleId);
    });
    if (idx < 0) return;
    const qty = Number(quantity) || 0;
    if (qty <= 0) cart.splice(idx, 1);
    else cart[idx].quantity = qty;
    saveCart(cart);
  }

  function clearCart() {
    saveCart([]);
  }

  function cartTotals(cart) {
    let net = 0;
    let gross = 0;
    let listNet = 0;
    let listGross = 0;
    cart.forEach(function (r) {
      const q = Number(r.quantity) || 0;
      const unitNet = Number(r.unit_price) || 0;
      const unitGross = Number(r.unit_price_gross) || 0;
      net += unitNet * q;
      gross += unitGross * q;
      const tax = Number(r.tax_rate) || 20;
      let baseNet = Number(r.base_price);
      if (!Number.isFinite(baseNet) || baseNet <= 0) baseNet = unitNet;
      let baseGross = Number(r.base_price_gross);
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

  function refreshCartFromApi(baseApi) {
    const cart = getCart();
    if (!cart.length) return Promise.resolve([]);
    return shopApi(
      "shop_cart",
      {
        items: cart.map(function (r) {
          return { article_id: r.article_id, quantity: r.quantity };
        }),
      },
      baseApi
    ).then(function (data) {
      if (data.account) setSession(getSessionToken(), data.account);
      const items = Array.isArray(data.items) ? data.items : [];
      if (items.length) saveCart(items);
      return items.length ? items : cart;
    });
  }

  function parseShopRoute(pathPart, params) {
    if (pathPart === "shop") {
      return {
        type: "shop",
        categoryId: parseInt(params.get("category") || "0", 10) || 0,
        search: params.get("q") || "",
      };
    }
    if (pathPart === "shop/cart") return { type: "shop_cart" };
    if (pathPart === "shop/login") return { type: "shop_login" };
    if (pathPart === "shop/register") return { type: "shop_register" };
    if (pathPart === "shop/account") return { type: "shop_account" };
    if (pathPart.indexOf("shop/order/") === 0) {
      const id = parseInt(pathPart.slice("shop/order/".length), 10);
      return { type: "shop_order", id: id > 0 ? id : 0 };
    }
    if (pathPart.indexOf("shop/product/") === 0) {
      const id = parseInt(pathPart.slice("shop/product/".length), 10);
      return { type: "shop_product", id: id > 0 ? id : 0 };
    }
    return null;
  }

  function formatEuro(n) {
    const v = Number(n) || 0;
    return v.toLocaleString("de-AT", { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + " €";
  }

  function shopApi(action, payload, baseApi) {
    const token = getSessionToken();
    const headers = { "Content-Type": "application/json", "X-Shop-Api-Key": baseApi.apiKey };
    if (token) headers["X-Shop-Session"] = token;
    return fetch(baseApi.apiUrl, {
      method: "POST",
      headers,
      body: JSON.stringify({ action, session_token: token, ...payload }),
    }).then(async (res) => {
      const raw = await res.text();
      let data = {};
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
  }

  function renderCategoryNav(categories, activeId) {
    if (!categories || !categories.length) return "";
    const renderNode = (nodes, depth) => {
      return nodes
        .map((n) => {
          const active = activeId === n.id ? " pl-shop-cat--active" : "";
          const indent = depth > 0 ? ' style="padding-left:' + depth * 14 + 'px"' : "";
          const catHref = shopHref("/shop", { category: n.id });
          let html =
            '<a href="' +
            catHref +
            '" class="pl-shop-cat' +
            active +
            '" data-href="' +
            catHref +
            '"' +
            indent +
            ">" +
            escapeHtml(n.name) +
            " <span>(" +
            (n.product_count || 0) +
            ")</span></a>";
          if (n.children && n.children.length) {
            html += renderNode(n.children, depth + 1);
          }
          return html;
        })
        .join("");
    };
    const allHref = shopHref("/shop");
    return (
      '<nav class="pl-shop-sidebar">' +
      '<a href="' +
      allHref +
      '" class="pl-shop-cat' +
      (!activeId ? " pl-shop-cat--active" : "") +
      '" data-href="' +
      allHref +
      '">Alle Artikel</a>' +
      renderNode(categories, 0) +
      "</nav>"
    );
  }

  function accountBar(baseApi, compact) {
    const acc = getStoredAccount();
    if (acc) {
      const name = acc.company_name || (acc.first_name + " " + acc.last_name).trim() || acc.email;
      if (compact) {
        return (
          '<span class="pl-shop-account">' +
          '<a href="' +
          shopHref("/shop/account") +
          '" class="pl-btn pl-btn--ghost pl-btn--sm pl-btn--icon" data-href="' +
          shopHref("/shop/account") +
          '" aria-label="Mein Konto">' +
          '<span class="material-symbols-outlined pl-shop-btn-icon" aria-hidden="true">person</span>' +
          '<span class="pl-shop-btn-label">Mein Konto</span></a> ' +
          '<button type="button" class="pl-btn pl-btn--ghost pl-btn--sm pl-btn--icon" id="pl-shop-logout" aria-label="Abmelden">' +
          '<span class="material-symbols-outlined pl-shop-btn-icon" aria-hidden="true">logout</span>' +
          '<span class="pl-shop-btn-label">Abmelden</span></button>' +
          "</span>"
        );
      }
      return (
        '<span class="pl-shop-account">' +
        '<a href="' +
        shopHref("/shop/account") +
        '" class="pl-btn pl-btn--ghost pl-btn--sm" data-href="' +
        shopHref("/shop/account") +
        '">Mein Konto</a> ' +
        "<span>Angemeldet: <strong>" +
        escapeHtml(name) +
        "</strong></span> " +
        '<button type="button" class="pl-btn pl-btn--ghost pl-btn--sm" id="pl-shop-logout">Abmelden</button>' +
        "</span>"
      );
    }
    return (
      '<span class="pl-shop-account">' +
      '<a href="' +
      shopHref("/shop/login") +
      '" class="pl-btn pl-btn--ghost pl-btn--sm pl-btn--icon" data-href="' +
      shopHref("/shop/login") +
      '" aria-label="Anmelden">' +
      '<span class="material-symbols-outlined pl-shop-btn-icon" aria-hidden="true">login</span>' +
      '<span class="pl-shop-btn-label">Anmelden</span></a> ' +
      '<a href="' +
      shopHref("/shop/register") +
      '" class="pl-btn pl-btn--secondary pl-btn--sm pl-btn--icon" data-href="' +
      shopHref("/shop/register") +
      '" aria-label="Registrieren">' +
      '<span class="material-symbols-outlined pl-shop-btn-icon" aria-hidden="true">person_add</span>' +
      '<span class="pl-shop-btn-label">Registrieren</span></a>' +
      "</span>"
    );
  }

  function globalTopbarHtml(baseApi) {
    return (
      '<div class="pl-shop-topactions pl-shop-topactions--global">' +
      cartLinkHtml() +
      " " +
      accountBar(baseApi, true) +
      "</div>"
    );
  }

  function renderGlobalTopbarShop(baseApi) {
    const host = document.getElementById("pl-topbar-shop");
    if (!host) return;
    const api = baseApi || defaultShopApi();
    host.innerHTML = globalTopbarHtml(api);
    wireShopLinks(host);
    wireLogout(api);
  }

  function wireShopLinks(root) {
    if (!root) return;
    root.querySelectorAll("a[data-href]").forEach(function (a) {
      if (a.target === "_blank") return;
      a.addEventListener("click", function (e) {
        e.preventDefault();
        if (window.PLRouter) {
          PLRouter.navigateFromHref(a.getAttribute("data-href") || "/");
        } else {
          location.hash = (a.getAttribute("data-href") || "").replace(/^#/, "");
        }
      });
    });
  }

  function wireLogout(baseApi) {
    const btn = document.getElementById("pl-shop-logout");
    if (!btn) return;
    btn.onclick = () => {
      shopApi("shop_logout", {}, baseApi).finally(() => {
        setSession("", null);
        shopNav("/shop");
      });
    };
  }

  function showCartToast(message) {
    let el = document.getElementById("pl-shop-toast");
    if (!el) {
      el = document.createElement("div");
      el.id = "pl-shop-toast";
      el.className = "pl-shop-toast";
      document.body.appendChild(el);
    }
    el.textContent = message;
    el.classList.add("pl-shop-toast--visible");
    setTimeout(function () {
      el.classList.remove("pl-shop-toast--visible");
    }, 2200);
  }

  async function renderCatalog(app, route, baseApi) {
    app.innerHTML = '<div class="pl-wrap pl-loading">Lade Shop…</div>';
    try {
      const catData = await shopApi("shop_categories", {}, baseApi);
      let page = 1;
      let products = [];
      let total = 0;
      let batch = [];
      let prodData = { products: [], account: null };
      do {
        prodData = await shopApi(
          "shop_catalog",
          {
            category_id: route.categoryId || 0,
            search: route.search || "",
            page: page,
            limit: 200,
          },
          baseApi
        );
        batch = Array.isArray(prodData.products) ? prodData.products : [];
        total = Number(prodData.total) || 0;
        products = products.concat(batch);
        page += 1;
      } while (products.length < total && batch.length > 0 && page <= 20);
      if (prodData.account) setSession(getSessionToken(), prodData.account);

      const cards = products.length
        ? products
            .map(function (p) {
              const prodHref = shopHref("/shop/product/" + p.id);
              return (
                '<article class="pl-shop-card">' +
                (p.photo_url
                  ? '<a href="' +
                    prodHref +
                    '" data-href="' +
                    prodHref +
                    '"><img src="' +
                    escapeHtml(p.photo_url) +
                    '" alt="" class="pl-shop-card__img" loading="lazy"></a>'
                  : '<div class="pl-shop-card__img pl-shop-card__img--empty"></div>') +
                '<div class="pl-shop-card__body">' +
                '<p class="pl-shop-card__cat">' +
                escapeHtml(p.category_name || "") +
                "</p>" +
                '<h3><a href="' +
                prodHref +
                '" data-href="' +
                prodHref +
                '">' +
                escapeHtml(p.name) +
                "</a></h3>" +
                '<p class="pl-shop-card__nr">' +
                escapeHtml(p.article_number) +
                "</p>" +
                '<p class="pl-shop-card__price">' +
                formatEuro(p.unit_price_gross) +
                " <small>inkl. MwSt.</small>" +
                (p.discount_percent ? ' <span class="pl-shop-badge">-' + p.discount_percent + "%</span>" : "") +
                "</p>" +
                '<div class="pl-shop-card__actions">' +
                '<a href="' +
                prodHref +
                '" class="pl-btn pl-btn--ghost pl-btn--sm" data-href="' +
                prodHref +
                '">Details</a> ' +
                '<button type="button" class="pl-btn pl-btn--secondary pl-btn--sm pl-shop-add-btn" data-aid="' +
                p.id +
                '">In den Warenkorb</button>' +
                "</div></div></article>"
              );
            })
            .join("")
        : '<p class="pl-shop-empty">Keine Artikel in dieser Kategorie.</p>';

      app.innerHTML =
        '<div class="pl-wrap pl-shop">' +
        '<header class="pl-shop-header">' +
        "<div><h1>Shop</h1><p>Artikel aus unserem Sortiment</p></div>" +
        "</header>" +
        '<form class="pl-shop-search" onsubmit="return false;">' +
        '<input type="search" id="pl-shop-q" placeholder="Suchen…" value="' +
        escapeHtml(route.search || "") +
        '">' +
        '<button type="button" class="pl-btn pl-btn--primary" id="pl-shop-search-btn">Suchen</button>' +
        "</form>" +
        '<div class="pl-shop-layout">' +
        renderCategoryNav(catData.categories || [], route.categoryId || 0) +
        '<div class="pl-shop-main"><div class="pl-shop-grid">' +
        cards +
        "</div></div></div></div>";

      wireLogout(baseApi);
      wireShopLinks(app);
      wireOrderRowLinks(app);
      document.getElementById("pl-shop-search-btn").onclick = () => {
        const q = (document.getElementById("pl-shop-q").value || "").trim();
        shopNav("/shop", q ? { q: q } : undefined);
      };
      app.querySelectorAll(".pl-shop-add-btn").forEach(function (btn) {
        btn.onclick = function () {
          const aid = parseInt(btn.getAttribute("data-aid"), 10);
          const p = products.find(function (x) {
            return Number(x.id) === aid;
          });
          if (!p) return;
          addToCart(p, 1);
          showCartToast("Artikel wurde in den Warenkorb gelegt.");
        };
      });
    } catch (e) {
      app.innerHTML =
        '<div class="pl-wrap"><div class="pl-alert pl-alert--err">' + escapeHtml(e.message) + "</div></div>";
    }
  }

  async function renderProduct(app, id, baseApi) {
    app.innerHTML = '<div class="pl-wrap pl-loading">Lade Artikel…</div>';
    try {
      const data = await shopApi("shop_product", { article_id: id }, baseApi);
      const p = data.product;
      const minQ = p.min_order_qty || p.min_sales_qty || 1;
      const backHref = shopHref("/shop");
      app.innerHTML =
        '<div class="pl-wrap pl-shop">' +
        '<p><a href="' +
        backHref +
        '" class="pl-shop-back" data-href="' +
        backHref +
        '">← Zurück zum Shop</a></p>' +
        '<div class="pl-shop-detail">' +
        (p.photo_url
          ? '<img src="' + escapeHtml(p.photo_url) + '" alt="" class="pl-shop-detail__img">'
          : "") +
        "<div>" +
        "<h1>" +
        escapeHtml(p.name) +
        "</h1>" +
        "<p><strong>Art.-Nr.</strong> " +
        escapeHtml(p.article_number) +
        "</p>" +
        (p.category_name ? "<p><strong>Kategorie</strong> " + escapeHtml(p.category_name) + "</p>" : "") +
        '<p class="pl-shop-detail__price">' +
        formatEuro(p.unit_price_gross) +
        " inkl. " +
        p.tax_rate +
        "% MwSt. <small>(netto " +
        formatEuro(p.unit_price) +
        ")</small></p>" +
        (p.discount_percent ? '<p class="pl-shop-badge">Ihr Rabatt: ' + p.discount_percent + "%</p>" : "") +
        (p.description
          ? '<div class="pl-shop-detail__desc">' + escapeHtml(p.description).replace(/\n/g, "<br>") + "</div>"
          : "") +
        "<p>" +
        (p.in_stock ? "✓ Verfügbar" : "Nicht am Lager") +
        (p.unit ? " · Einheit: " + escapeHtml(p.unit) : "") +
        "</p>" +
        '<div class="pl-shop-add-row">' +
        '<label>Menge <input type="number" id="pl-shop-qty" min="' +
        minQ +
        '" step="any" value="' +
        minQ +
        '" class="pl-shop-qty-input"></label> ' +
        '<button type="button" class="pl-btn pl-btn--primary" id="pl-shop-add-detail">In den Warenkorb</button> ' +
        '<a href="' +
        shopHref("/shop/cart") +
        '" class="pl-btn pl-btn--secondary" data-href="' +
        shopHref("/shop/cart") +
        '">Zum Warenkorb</a>' +
        "</div>" +
        "</div></div></div>";
      wireLogout(baseApi);
      wireShopLinks(app);
      document.getElementById("pl-shop-add-detail").onclick = function () {
        const q = Number(document.getElementById("pl-shop-qty").value) || minQ;
        addToCart(p, q);
        showCartToast("Artikel wurde in den Warenkorb gelegt.");
      };
    } catch (e) {
      app.innerHTML =
        '<div class="pl-wrap"><div class="pl-alert pl-alert--err">' + escapeHtml(e.message) + "</div></div>";
    }
  }

  function cartStepsHtml(active) {
    const steps = [
      { id: "shop", label: "Shop", href: shopHref("/shop") },
      { id: "cart", label: "Warenkorb" },
      { id: "confirm", label: "Bestätigung" },
    ];
    let html = '<nav class="pl-cart-steps" aria-label="Bestellschritte"><ol class="pl-cart-steps__list">';
    steps.forEach(function (step, i) {
      const isActive = step.id === active;
      const isDone = active === "confirm" ? step.id !== "confirm" : step.id === "shop" && active === "cart";
      let cls = "pl-cart-steps__item";
      if (isActive) cls += " pl-cart-steps__item--active";
      else if (isDone || (active === "cart" && step.id === "shop")) cls += " pl-cart-steps__item--done";

      const inner =
        '<span class="pl-cart-steps__num" aria-hidden="true">' +
        (i + 1) +
        "</span><span class=\"pl-cart-steps__label\">" +
        escapeHtml(step.label) +
        "</span>";

      if (step.href && step.id === "shop") {
        html +=
          '<li class="' +
          cls +
          '"><a href="' +
          step.href +
          '" data-href="' +
          step.href +
          '" class="pl-cart-steps__link">' +
          inner +
          "</a></li>";
      } else {
        html += '<li class="' + cls + '">' + inner + "</li>";
      }
    });
    return html + "</ol></nav>";
  }

  function checkoutField(label, inputHtml, opts) {
    opts = opts || {};
    const optional = opts.optional ? ' <span class="pl-field-optional">(optional)</span>' : "";
    const req = opts.required ? ' <span class="pl-field-req" aria-hidden="true">*</span>' : "";
    const mod = opts.mod ? " pl-address-form__field--" + opts.mod : "";
    const forId = opts.forId ? ' for="' + opts.forId + '"' : "";
    return (
      '<div class="pl-address-form__field' +
      mod +
      '">' +
      '<label class="pl-field-label"' +
      forId +
      ">" +
      label +
      req +
      optional +
      inputHtml +
      "</label></div>"
    );
  }

  function addressFormHtml(ids, opts) {
    opts = opts || {};
    const ac = opts.autocomplete || "shipping";
    const req = opts.required ? " required" : "";
    const streetInput =
      '<input id="' +
      ids.street +
      '" class="pl-field-input"' +
      req +
      ' autocomplete="' +
      ac +
      ' street-address" placeholder="Musterstraße 12">';
    const zipInput =
      '<input id="' +
      ids.zip +
      '" class="pl-field-input"' +
      req +
      ' autocomplete="' +
      ac +
      ' postal-code" placeholder="1010" inputmode="numeric">';
    const cityInput =
      '<input id="' +
      ids.city +
      '" class="pl-field-input"' +
      req +
      ' autocomplete="' +
      ac +
      ' address-level2" placeholder="Wien">';
    const countryVal = opts.countryDefault || "Österreich";
    const countryInput =
      '<input id="' +
      ids.country +
      '" class="pl-field-input"' +
      req +
      ' autocomplete="' +
      ac +
      ' country-name" value="' +
      escapeHtml(countryVal) +
      '" placeholder="Österreich">';

    return (
      '<div class="pl-address-form">' +
      checkoutField("Straße &amp; Hausnummer", streetInput, { required: opts.required, forId: ids.street, mod: "full" }) +
      '<div class="pl-address-form__row">' +
      checkoutField("PLZ", zipInput, { required: opts.required, forId: ids.zip, mod: "zip" }) +
      checkoutField("Ort", cityInput, { required: opts.required, forId: ids.city, mod: "city" }) +
      "</div>" +
      checkoutField("Land", countryInput, { required: opts.required, forId: ids.country, mod: "full" }) +
      "</div>"
    );
  }

  function cartBlockHtml(id, icon, title, subtitle, bodyHtml, extraClass) {
    return (
      '<section class="pl-cart-block pl-address-block' +
      (extraClass ? " " + extraClass : "") +
      '" aria-labelledby="' +
      id +
      '">' +
      '<header class="pl-cart-block__head">' +
      '<span class="pl-cart-block__icon" aria-hidden="true">' +
      icon +
      "</span>" +
      "<div><h3 class=\"pl-cart-block__title\" id=\"" +
      id +
      '">' +
      title +
      "</h3>" +
      (subtitle ? '<p class="pl-cart-block__sub">' + subtitle + "</p>" : "") +
      "</div></header>" +
      '<div class="pl-cart-block__body pl-address-block__body">' +
      bodyHtml +
      "</div></section>"
    );
  }

  function guestCheckoutFields() {
    const contactBody =
      '<div class="pl-address-form">' +
      '<div class="pl-address-form__row pl-address-form__row--equal">' +
      checkoutField(
        "Vorname",
        '<input id="pl-guest-first" name="guest_first_name" class="pl-field-input" required autocomplete="given-name" placeholder="Max">',
        { required: true, forId: "pl-guest-first" }
      ) +
      checkoutField(
        "Nachname",
        '<input id="pl-guest-last" name="guest_last_name" class="pl-field-input" required autocomplete="family-name" placeholder="Mustermann">',
        { required: true, forId: "pl-guest-last" }
      ) +
      "</div>" +
      checkoutField(
        "E-Mail",
        '<input type="email" id="pl-guest-email" name="guest_email" class="pl-field-input" required autocomplete="email" placeholder="name@beispiel.at">',
        { required: true, forId: "pl-guest-email", mod: "full" }
      ) +
      checkoutField(
        "Telefon",
        '<input id="pl-guest-phone" name="guest_phone" class="pl-field-input" autocomplete="tel" placeholder="+43 …">',
        { optional: true, forId: "pl-guest-phone", mod: "full" }
      ) +
      "</div>";

    const deliveryBody = addressFormHtml(
      { street: "pl-guest-street", zip: "pl-guest-zip", city: "pl-guest-city", country: "pl-guest-country" },
      { required: true, autocomplete: "shipping" }
    );

    return (
      cartBlockHtml(
        "pl-cart-block-contact",
        "👤",
        "Kontaktdaten",
        'Als Gast bestellen — oder <a href="' +
          shopHref("/shop/login") +
          '" data-href="' +
          shopHref("/shop/login") +
          '">anmelden</a> für Ihre Konditionen.',
        contactBody,
        "pl-address-block--contact"
      ) +
      cartBlockHtml(
        "pl-cart-block-delivery",
        "📍",
        "Lieferadresse",
        "Wohin soll Ihre Bestellung geliefert werden?",
        deliveryBody,
        "pl-address-block--delivery"
      )
    );
  }

  function deliveryOverrideFields() {
    const body = addressFormHtml(
      { street: "pl-del-street", zip: "pl-del-zip", city: "pl-del-city", country: "pl-del-country" },
      { required: false, autocomplete: "shipping" }
    );
    return cartBlockHtml(
      "pl-cart-block-delivery",
      "📍",
      "Lieferadresse",
      "Optional — leer lassen, um die im Konto hinterlegte Adresse zu verwenden.",
      body,
      "pl-address-block--delivery"
    );
  }

  function billingBlockFields() {
    const billingFields = addressFormHtml(
      { street: "pl-bill-street", zip: "pl-bill-zip", city: "pl-bill-city", country: "pl-bill-country" },
      { required: false, autocomplete: "billing" }
    );
    const body =
      '<div class="pl-address-toggle">' +
      '<label class="pl-address-toggle__label">' +
      '<input type="checkbox" id="pl-billing-same" class="pl-address-toggle__input" checked>' +
      '<span class="pl-address-toggle__box" aria-hidden="true"></span>' +
      "<span class=\"pl-address-toggle__text\"><strong>Gleich wie Lieferadresse</strong><small>Rechnung an dieselbe Adresse senden</small></span>" +
      "</label></div>" +
      '<div class="pl-address-form-wrap" id="pl-billing-fields" hidden>' +
      '<p class="pl-address-form-wrap__hint">Separate Rechnungsadresse (z.&nbsp;B. Firmensitz)</p>' +
      billingFields +
      "</div>";

    return cartBlockHtml(
      "pl-cart-block-billing",
      "🧾",
      "Rechnungsadresse",
      "",
      body,
      "pl-address-block--billing"
    );
  }

  function checkoutAddressBlocks(loggedIn) {
    return (loggedIn ? deliveryOverrideFields() : guestCheckoutFields()) + billingBlockFields();
  }

  function cartItemHtml(r) {
    const lineGross = (Number(r.unit_price_gross) || 0) * (Number(r.quantity) || 0);
    const lineBaseGross = (Number(r.base_price_gross) || Number(r.unit_price_gross) || 0) * (Number(r.quantity) || 0);
    const hasDiscount = rowHasDiscount(r);
    const productHref = shopHref("/shop/product/" + r.article_id);
    const unit = escapeHtml(r.unit || "Stk");
    const media = r.photo_url
      ? '<img src="' + escapeHtml(r.photo_url) + '" alt="" class="pl-cart-row__img" loading="lazy">'
      : '<span class="pl-cart-row__img pl-cart-row__img--empty" aria-hidden="true"></span>';
    const discountBadge =
      hasDiscount && r.discount_percent
        ? '<span class="pl-cart-row__discount pl-shop-badge">-' + escapeHtml(formatDiscountPercent(r.discount_percent)) + "</span>"
        : hasDiscount
          ? '<span class="pl-cart-row__discount pl-shop-badge">Rabatt</span>'
          : "";
    const unitPriceValues = hasDiscount
      ? '<span class="pl-cart-row__unit-price-old">' +
        formatEuro(r.base_price_gross) +
        '</span><span class="pl-cart-row__unit-price pl-cart-row__unit-price--sale">' +
        formatEuro(r.unit_price_gross) +
        "</span>"
      : '<span class="pl-cart-row__unit-price">' + formatEuro(r.unit_price_gross) + "</span>";
    const lineValues = hasDiscount
      ? '<span class="pl-cart-row__line-old">' +
        formatEuro(lineBaseGross) +
        '</span><span class="pl-cart-row__line-amount">' +
        formatEuro(lineGross) +
        "</span>"
      : '<span class="pl-cart-row__line-amount">' + formatEuro(lineGross) + "</span>";

    return (
      '<li class="pl-cart-row' +
      (hasDiscount ? " pl-cart-row--discounted" : "") +
      '" data-article-id="' +
      r.article_id +
      '">' +
      '<div class="pl-cart-row__product">' +
      '<a href="' +
      productHref +
      '" class="pl-cart-row__media" data-href="' +
      productHref +
      '">' +
      media +
      "</a>" +
      '<div class="pl-cart-row__info">' +
      '<a href="' +
      productHref +
      '" class="pl-cart-row__title" data-href="' +
      productHref +
      '">' +
      escapeHtml(r.name) +
      "</a>" +
      '<div class="pl-cart-row__meta">' +
      '<span class="pl-cart-row__sku">Art.-Nr. <span class="pl-cart-row__sku-num">' +
      escapeHtml(r.article_number) +
      "</span></span>" +
      discountBadge +
      "</div></div></div>" +
      '<div class="pl-cart-row__unit" data-label="Einzelpreis">' +
      '<div class="pl-cart-row__price-block">' +
      '<div class="pl-cart-row__price-values">' +
      unitPriceValues +
      "</div>" +
      '<span class="pl-cart-row__unit-meta">pro ' +
      unit +
      "</span>" +
      "</div></div>" +
      '<div class="pl-cart-row__qty" data-label="Menge">' +
      '<div class="pl-cart-qty" role="group" aria-label="Menge">' +
      '<button type="button" class="pl-cart-qty__btn pl-cart-qty__btn--minus" data-id="' +
      r.article_id +
      '" data-delta="-1" aria-label="Menge verringern">−</button>' +
      '<input type="number" min="0" step="any" class="pl-cart-qty__input pl-shop-cart-qty" data-id="' +
      r.article_id +
      '" value="' +
      r.quantity +
      '" aria-label="Menge">' +
      '<button type="button" class="pl-cart-qty__btn pl-cart-qty__btn--plus" data-id="' +
      r.article_id +
      '" data-delta="1" aria-label="Menge erhöhen">+</button>' +
      "</div></div>" +
      '<div class="pl-cart-row__line" data-label="Summe">' +
      '<div class="pl-cart-row__line-block">' +
      lineValues +
      "</div></div>" +
      '<div class="pl-cart-row__action">' +
      '<button type="button" class="pl-cart-row__remove pl-shop-cart-remove" data-id="' +
      r.article_id +
      '" aria-label="Artikel entfernen">Entfernen</button>' +
      "</div></li>"
    );
  }

  function cartListHtml(cart) {
    return (
      '<div class="pl-cart-list">' +
      '<div class="pl-cart-list__head" aria-hidden="true">' +
      "<span>Artikel</span>" +
      "<span>Einzelpreis</span>" +
      "<span>Menge</span>" +
      "<span>Summe</span>" +
      "<span></span>" +
      "</div>" +
      '<ul class="pl-cart-list__body">' +
      cart.map(cartItemHtml).join("") +
      "</ul></div>"
    );
  }

  function cartSummaryHtml(totals, loggedIn, mollieEnabled, mollieHint) {
    let html =
      '<aside class="pl-shop-cart-sidebar">' +
      '<div class="pl-cart-checkout">' +
      '<section class="pl-cart-block pl-cart-block--summary" aria-labelledby="pl-cart-block-summary">' +
      '<header class="pl-cart-block__head">' +
      '<span class="pl-cart-block__icon" aria-hidden="true">🧾</span>' +
      '<h3 class="pl-cart-block__title" id="pl-cart-block-summary">Bestellübersicht</h3>' +
      "</header>" +
      '<div class="pl-cart-block__body">' +
      '<dl class="pl-cart-totals">' +
      (totals.discount_gross > 0.009
        ? "<div><dt>Listenpreis</dt><dd class=\"pl-cart-totals__list\">" +
          formatEuro(totals.list_gross) +
          "</dd></div>" +
          '<div class="pl-cart-totals__discount"><dt>Ihr Rabatt</dt><dd>− ' +
          formatEuro(totals.discount_gross) +
          "</dd></div>"
        : "") +
      "<div><dt>Zwischensumme (netto)</dt><dd>" +
      formatEuro(totals.net) +
      "</dd></div>" +
      "<div><dt>MwSt.</dt><dd>" +
      formatEuro(Math.max(0, totals.gross - totals.net)) +
      "</dd></div>" +
      '<div class="pl-cart-totals__grand"><dt>Gesamt</dt><dd>' +
      formatEuro(totals.gross) +
      ' <span class="pl-cart-totals__vat">inkl. MwSt.</span></dd></div>' +
      "</dl></div></section>";

    html += checkoutAddressBlocks(loggedIn);

    if (mollieEnabled) {
      html +=
        '<section class="pl-cart-block" aria-labelledby="pl-cart-block-payment">' +
        '<header class="pl-cart-block__head">' +
        '<span class="pl-cart-block__icon" aria-hidden="true">💳</span>' +
        '<h3 class="pl-cart-block__title" id="pl-cart-block-payment">Zahlung</h3>' +
        "</header>" +
        '<div class="pl-cart-block__body">' +
        '<label class="pl-shop-mollie-card pl-shop-mollie-opt">' +
        '<span class="pl-shop-mollie-card__head">' +
        '<input type="checkbox" id="pl-shop-pay-online" value="1">' +
        "<span><strong>Online bezahlen</strong><small>Mollie · Karte, EPS, Überweisung</small></span>" +
        "</span>" +
        '<span class="pl-shop-mollie-card__hint">' +
        escapeHtml(mollieHint) +
        "</span></label></div></section>";
    }

    html +=
      '<section class="pl-cart-block" aria-labelledby="pl-cart-block-note">' +
      '<header class="pl-cart-block__head">' +
      '<span class="pl-cart-block__icon" aria-hidden="true">✎</span>' +
      '<h3 class="pl-cart-block__title" id="pl-cart-block-note">Anmerkung <span class="pl-shop-note-optional">(optional)</span></h3>' +
      "</header>" +
      '<div class="pl-cart-block__body">' +
      '<textarea id="pl-shop-checkout-note" rows="3" placeholder="Lieferhinweis, Rückrufwunsch …" class="pl-cart-note-input"></textarea>' +
      "</div></section>" +
      '<div class="pl-cart-checkout__cta">' +
      '<button type="button" class="pl-btn pl-btn--primary pl-btn--block pl-shop-checkout-btn" id="pl-shop-checkout">Bestellung absenden</button>' +
      '<ul class="pl-cart-trust" aria-label="Service-Hinweise">' +
      "<li>Sichere Bestellung</li>" +
      "<li>Auftragsbestätigung per E-Mail</li>" +
      "<li>Rechnung nach Zahlung</li>" +
      "</ul>" +
      '<div id="pl-shop-checkout-err" class="pl-alert pl-alert--err" hidden></div>' +
      "</div></div></aside>";

    return html;
  }

  function renderCartEmpty(app) {
    app.innerHTML =
      '<div class="pl-wrap pl-shop pl-shop-cart-page">' +
      cartStepsHtml("cart") +
      '<div class="pl-cart-empty">' +
      '<div class="pl-cart-empty__visual" aria-hidden="true">' +
      '<span class="pl-cart-empty__ring"></span>' +
      '<span class="pl-cart-empty__icon">🛒</span>' +
      "</div>" +
      "<h1>Ihr Warenkorb ist leer</h1>" +
      "<p>Stöbern Sie in unserem Sortiment und legen Sie Pool-Zubehör direkt in den Warenkorb.</p>" +
      '<div class="pl-cart-empty__actions">' +
      '<a href="' +
      shopHref("/shop") +
      '" class="pl-btn pl-btn--primary" data-href="' +
      shopHref("/shop") +
      '">Zum Shop</a>' +
      "</div></div></div>";
    wireShopLinks(app);
  }

  function wireCartPage(app, baseApi) {
    wireShopLinks(app);

    app.querySelectorAll(".pl-shop-cart-qty").forEach(function (inp) {
      inp.onchange = function () {
        updateCartQty(inp.getAttribute("data-id"), inp.value);
        renderCart(app, baseApi);
      };
    });

    app.querySelectorAll(".pl-cart-qty__btn").forEach(function (btn) {
      btn.onclick = function () {
        const id = btn.getAttribute("data-id");
        const delta = Number(btn.getAttribute("data-delta")) || 0;
        const inp = app.querySelector('.pl-shop-cart-qty[data-id="' + id + '"]');
        const current = inp ? Number(inp.value) || 0 : 0;
        updateCartQty(id, Math.max(0, current + delta));
        renderCart(app, baseApi);
      };
    });

    app.querySelectorAll(".pl-shop-cart-remove").forEach(function (btn) {
      btn.onclick = function () {
        updateCartQty(btn.getAttribute("data-id"), 0);
        renderCart(app, baseApi);
      };
    });
  }

  function renderCart(app, baseApi) {
    app.innerHTML = '<div class="pl-wrap pl-loading">Lade Warenkorb…</div>';

    const cartPromise = getCart().length ? refreshCartFromApi(baseApi).catch(function () {
      return getCart();
    }) : Promise.resolve([]);

    Promise.all([
      cartPromise,
      shopApi("shop_config", {}, baseApi).catch(function () {
        return { mollie: null };
      }),
    ])
      .then(function (results) {
        renderCartInner(app, baseApi, results[1].mollie || null, results[0]);
      })
      .catch(function () {
        renderCartInner(app, baseApi, null, getCart());
      });
  }

  function renderCartInner(app, baseApi, mollieCfg, cart) {
    const totals = cartTotals(cart);
    const loggedIn = !!getSessionToken();

    if (!cart.length) {
      renderCartEmpty(app);
      return;
    }

    const mollieEnabled = mollieCfg && mollieCfg.enabled;
    let mollieHint = "";
    if (mollieEnabled) {
      const mode = mollieCfg.mode || "full";
      if (mode === "full") {
        mollieHint = "Sie zahlen den gesamten Bestellbetrag sicher online.";
      } else if (mode === "percent") {
        mollieHint = "Online-Zahlung: " + (mollieCfg.percent || 100) + " % des Bestellwerts.";
      } else {
        mollieHint = "Online-Zahlung: fester Betrag " + formatEuro(mollieCfg.fixed || 0) + ".";
      }
    }

    app.innerHTML =
      '<div class="pl-wrap pl-shop pl-shop-cart-page">' +
      cartStepsHtml("cart") +
      '<header class="pl-shop-cart-head">' +
      '<div class="pl-shop-cart-head__main">' +
      "<h1>Warenkorb</h1>" +
      '<div class="pl-shop-cart-badges">' +
      '<span class="pl-shop-cart-badge-pill">' +
      cart.length +
      " " +
      (cart.length === 1 ? "Artikel" : "Artikel") +
      "</span>" +
      '<span class="pl-shop-cart-badge-pill pl-shop-cart-badge-pill--total">' +
      formatEuro(totals.gross) +
      "</span>" +
      "</div></div>" +
      '<a href="' +
      shopHref("/shop") +
      '" class="pl-btn pl-btn--ghost pl-shop-cart-continue" data-href="' +
      shopHref("/shop") +
      '"><span aria-hidden="true">←</span> Weiter einkaufen</a>' +
      "</header>" +
      '<div class="pl-shop-cart-layout">' +
      '<section class="pl-shop-cart-main" aria-label="Warenkorb-Artikel">' +
      '<div class="pl-cart-sheet">' +
      cartListHtml(cart) +
      "</div></section>" +
      cartSummaryHtml(totals, loggedIn, mollieEnabled, mollieHint) +
      "</div></div>";

    wireCartPage(app, baseApi);

    const billingSameEl = document.getElementById("pl-billing-same");
    const billingFieldsEl = document.getElementById("pl-billing-fields");
    if (billingSameEl && billingFieldsEl) {
      const syncBilling = function () {
        billingFieldsEl.hidden = billingSameEl.checked;
      };
      billingSameEl.addEventListener("change", syncBilling);
      syncBilling();
    }

    const checkoutBtn = document.getElementById("pl-shop-checkout");
    if (checkoutBtn) {
      checkoutBtn.onclick = async function () {
        const errEl = document.getElementById("pl-shop-checkout-err");
        errEl.hidden = true;
        checkoutBtn.disabled = true;
        try {
          const items = getCart().map(function (r) {
            return { article_id: r.article_id, quantity: r.quantity };
          });
          const noteEl = document.getElementById("pl-shop-checkout-note");
          const payOnlineEl = document.getElementById("pl-shop-pay-online");
          const payload = {
            items: items,
            note: noteEl ? noteEl.value : "",
            pay_online: payOnlineEl && payOnlineEl.checked,
          };
          const val = function (id) {
            const el = document.getElementById(id);
            return el ? el.value : "";
          };
          if (!loggedIn) {
            payload.guest = {
              first_name: val("pl-guest-first"),
              last_name: val("pl-guest-last"),
              email: val("pl-guest-email"),
              phone: val("pl-guest-phone"),
              street: val("pl-guest-street"),
              zip_code: val("pl-guest-zip"),
              city: val("pl-guest-city"),
              country: val("pl-guest-country") || "Österreich",
            };
          } else {
            payload.delivery = {
              street: val("pl-del-street"),
              zip_code: val("pl-del-zip"),
              city: val("pl-del-city"),
              country: val("pl-del-country"),
            };
          }
          const billingSame = billingSameEl ? billingSameEl.checked : true;
          payload.billing_same = billingSame;
          if (!billingSame) {
            payload.billing = {
              street: val("pl-bill-street"),
              zip_code: val("pl-bill-zip"),
              city: val("pl-bill-city"),
              country: val("pl-bill-country") || "Österreich",
            };
          }
          const data = await shopApi("shop_checkout", payload, baseApi);

          if (data.checkout_url) {
            clearCart();
            window.location.href = data.checkout_url;
            return;
          }

          clearCart();
          app.innerHTML =
            '<div class="pl-wrap pl-shop pl-shop-cart-page">' +
            cartStepsHtml("confirm") +
            '<div class="pl-cart-success">' +
            '<div class="pl-cart-success__card pl-cart-sheet">' +
            '<div class="pl-cart-success__icon" aria-hidden="true">✓</div>' +
            "<h1>Bestellung eingegangen</h1>" +
            '<p class="pl-cart-success__lead">' +
            escapeHtml(data.message) +
            "</p>" +
            '<dl class="pl-cart-success__meta">' +
            "<div><dt>Auftragsnummer</dt><dd>" +
            escapeHtml(data.order_number) +
            "</dd></div>" +
            "<div><dt>Summe</dt><dd>" +
            formatEuro(data.total_amount) +
            ' <span class="pl-cart-totals__vat">inkl. MwSt.</span></dd></div>' +
            "</dl>" +
            (data.email_sent
              ? '<p class="pl-cart-success__hint">Bestätigung per E-Mail' +
                (data.pdf_attached ? " mit PDF-Auftrag" : "") +
                " unterwegs.</p>"
              : '<p class="pl-shop-hint">Hinweis: E-Mail-Bestätigung konnte nicht gesendet werden.</p>') +
            '<div class="pl-cart-success__actions">' +
            (!loggedIn
              ? '<a href="' +
                shopHref("/shop/register") +
                '" class="pl-btn pl-btn--ghost" data-href="' +
                shopHref("/shop/register") +
                '">Konto anlegen</a>'
              : "") +
            '<a href="' +
            shopHref("/shop") +
            '" class="pl-btn pl-btn--primary" data-href="' +
            shopHref("/shop") +
            '">Zurück zum Shop</a></div></div></div></div>';
          wireShopLinks(app);
        } catch (e) {
          errEl.textContent = e.message;
          errEl.hidden = false;
          checkoutBtn.disabled = false;
        }
      };
    }
  }

  function authForm(type) {
    const cartHref = shopHref("/shop/cart");
    const shopStart = shopHref("/shop");
    return (
      '<div class="pl-wrap pl-shop-auth">' +
      "<h1>" +
      (type === "login" ? "Anmelden" : "Registrieren") +
      "</h1>" +
      '<form id="pl-shop-auth-form" class="pl-shop-form">' +
      (type === "register"
        ? '<label>Konto-Typ<select name="account_type" id="pl-reg-type"><option value="b2c">Privat (B2C)</option><option value="b2b">Firma (B2B)</option></select></label>'
        : "") +
      (type === "register"
        ? '<label class="pl-reg-company-wrap" id="pl-reg-company-wrap" hidden>Firma<input name="company_name" id="pl-reg-company"></label>'
        : "") +
      (type === "register"
        ? '<label>Vorname<input name="first_name" required></label>' +
          '<label>Nachname<input name="last_name" required></label>'
        : "") +
      '<label>E-Mail<input type="email" name="email" required></label>' +
      (type !== "login" ? '<label>Telefon<input name="phone"></label>' : "") +
      (type === "register"
        ? '<label>Straße<input name="street"></label><label>PLZ<input name="zip_code"></label><label>Ort<input name="city"></label>'
        : "") +
      '<label>Passwort<input type="password" name="password" required minlength="8"></label>' +
      '<div id="pl-shop-auth-err" class="pl-alert pl-alert--err" hidden></div>' +
      '<button type="submit" class="pl-btn pl-btn--primary">' +
      (type === "login" ? "Anmelden" : "Registrieren") +
      "</button>" +
      "</form>" +
      '<p><a href="' +
      cartHref +
      '" data-href="' +
      cartHref +
      '">← Warenkorb</a> · <a href="' +
      shopStart +
      '" data-href="' +
      shopStart +
      '">Shop</a></p></div>'
    );
  }

  function renderLogin(app, baseApi) {
    app.innerHTML = authForm("login");
    wireShopLinks(app);
    document.getElementById("pl-shop-auth-form").onsubmit = async (ev) => {
      ev.preventDefault();
      const fd = new FormData(ev.target);
      const errEl = document.getElementById("pl-shop-auth-err");
      errEl.hidden = true;
      try {
        const data = await shopApi(
          "shop_login",
          { email: fd.get("email"), password: fd.get("password") },
          baseApi
        );
        setSession(data.token, data.account);
        shopNav("/shop/cart");
      } catch (e) {
        errEl.textContent = e.message;
        errEl.hidden = false;
      }
    };
  }

  function syncRegisterCompanyField() {
    const typeSel = document.getElementById("pl-reg-type");
    const wrap = document.getElementById("pl-reg-company-wrap");
    const company = document.getElementById("pl-reg-company");
    if (!typeSel || !wrap || !company) return;
    const isB2b = typeSel.value === "b2b";
    wrap.hidden = !isB2b;
    company.required = isB2b;
    if (!isB2b) company.value = "";
  }

  function renderRegister(app, baseApi) {
    app.innerHTML = authForm("register");
    wireShopLinks(app);
    const typeSel = document.getElementById("pl-reg-type");
    if (typeSel) {
      typeSel.onchange = syncRegisterCompanyField;
      syncRegisterCompanyField();
    }
    document.getElementById("pl-shop-auth-form").onsubmit = async (ev) => {
      ev.preventDefault();
      const fd = new FormData(ev.target);
      const errEl = document.getElementById("pl-shop-auth-err");
      errEl.hidden = true;
      try {
        const data = await shopApi("shop_register", Object.fromEntries(fd.entries()), baseApi);
        if (data.pending) {
          app.innerHTML =
            '<div class="pl-wrap"><div class="pl-alert pl-alert--ok">' +
            escapeHtml(data.message) +
            '</div><p><a href="' +
            shopHref("/shop") +
            '" data-href="' +
            shopHref("/shop") +
            '">Zum Shop</a></p></div>';
          wireShopLinks(app);
          return;
        }
        if (data.token) setSession(data.token, data.account);
        shopNav("/shop/cart");
      } catch (e) {
        errEl.textContent = e.message;
        errEl.hidden = false;
      }
    };
  }

  function orderStatusLabel(status) {
    const map = {
      draft: "In Prüfung",
      confirmed: "Bestätigt",
      in_progress: "In Bearbeitung",
      completed: "Abgeschlossen",
      cancelled: "Storniert",
    };
    return map[status] || status || "—";
  }

  function paymentStatusLabel(status) {
    const map = {
      unpaid: "Offen",
      partial: "Teilweise bezahlt",
      paid: "Bezahlt",
    };
    return map[status] || status || "—";
  }

  function formatOrderAddressHtml(addr, name, company) {
    if (!addr || typeof addr !== "object") return "—";
    const street = String(addr.street || "").trim();
    const zip = String(addr.zip_code || "").trim();
    const city = String(addr.city || "").trim();
    if (!street && !zip && !city) return "—";
    let html = "";
    if (company) html += "<strong>" + escapeHtml(company) + "</strong><br>";
    if (name) html += escapeHtml(name) + "<br>";
    if (street) html += escapeHtml(street) + "<br>";
    const line2 = (zip + " " + city).trim();
    if (line2) html += escapeHtml(line2) + "<br>";
    if (addr.country) html += escapeHtml(String(addr.country));
    return html.replace(/<br>$/i, "") || "—";
  }

  function trackingLabel(order) {
    const carrier = String(order.tracking_carrier || "").trim();
    const number = String(order.tracking_number || "").trim();
    if (carrier && number) return carrier + " · " + number;
    return carrier || number || "Sendung verfolgen";
  }

  function trackingCellHtml(order) {
    const url = String(order.tracking_url || "").trim();
    const number = String(order.tracking_number || "").trim();
    if (url) {
      return (
        '<a href="' +
        escapeHtml(url) +
        '" class="pl-shop-tracking-link" target="_blank" rel="noopener noreferrer" title="' +
        escapeHtml(trackingLabel(order)) +
        '">🔗 Verfolgen</a>'
      );
    }
    if (number) {
      return escapeHtml(number);
    }
    return "—";
  }

  function wireOrderRowLinks(root) {
    (root || document).querySelectorAll(".pl-shop-order-row[data-href]").forEach(function (row) {
      row.addEventListener("click", function (e) {
        if (e.target.closest("a, button, input, select, textarea, label")) return;
        const href = row.getAttribute("data-href");
        if (href) shopNav(href);
      });
      row.addEventListener("keydown", function (e) {
        if (e.key !== "Enter" && e.key !== " ") return;
        e.preventDefault();
        const href = row.getAttribute("data-href");
        if (href) shopNav(href);
      });
    });
  }

  async function renderAccount(app, baseApi) {
    if (!getSessionToken()) {
      shopNav("/shop/login");
      return;
    }
    app.innerHTML = '<div class="pl-wrap pl-loading">Lade Konto…</div>';
    try {
      const [accData, ordData] = await Promise.all([
        shopApi("shop_account", {}, baseApi),
        shopApi("shop_orders", {}, baseApi),
      ]);
      if (accData.account) setSession(getSessionToken(), accData.account);
      const acc = accData.account || {};
      const orders = ordData.orders || [];

      const orderRows = orders.length
        ? orders
            .map(function (o) {
              const orderHref = shopHref("/shop/order/" + o.id);
              return (
                '<tr class="pl-shop-order-row" data-href="' +
                orderHref +
                '" tabindex="0" role="link" aria-label="Bestellung ' +
                escapeHtml(o.order_number || o.id) +
                ' anzeigen">' +
                "<td data-label=\"Auftrag\"><a href=\"" +
                orderHref +
                '" data-href="' +
                orderHref +
                '" class="pl-shop-order-link">' +
                escapeHtml(o.order_number || o.id) +
                "</a></td>" +
                '<td data-label="Datum">' +
                escapeHtml(String(o.order_date || "").slice(0, 10)) +
                "</td>" +
                '<td data-label="Status">' +
                escapeHtml(orderStatusLabel(o.status)) +
                "</td>" +
                '<td data-label="Sendung">' +
                trackingCellHtml(o) +
                "</td>" +
                '<td data-label="Summe"><strong>' +
                formatEuro(o.total_amount) +
                "</strong></td>" +
                "</tr>"
              );
            })
            .join("")
        : '<tr><td colspan="5">Noch keine Webshop-Bestellungen.</td></tr>';

      app.innerHTML =
        '<div class="pl-wrap pl-shop">' +
        "<h1>Mein Konto</h1>" +
        '<div class="pl-shop-account-grid">' +
        '<section class="pl-shop-panel">' +
        "<h2>Profil &amp; Adresse</h2>" +
        '<form id="pl-shop-profile-form" class="pl-shop-form">' +
        (acc.account_type === "b2b"
          ? '<label>Firma<input name="company_name" value="' + escapeHtml(acc.company_name || "") + '"></label>'
          : "") +
        '<label>Vorname<input name="first_name" required value="' +
        escapeHtml(acc.first_name || "") +
        '"></label>' +
        '<label>Nachname<input name="last_name" required value="' +
        escapeHtml(acc.last_name || "") +
        '"></label>' +
        '<label>E-Mail<input type="email" value="' +
        escapeHtml(acc.email || "") +
        '" disabled></label>' +
        '<label>Telefon<input name="phone" value="' +
        escapeHtml(acc.phone || "") +
        '"></label>' +
        '<label>Straße<input name="street" value="' +
        escapeHtml(acc.street || "") +
        '"></label>' +
        '<div class="pl-shop-form-row">' +
        '<label>PLZ<input name="zip_code" value="' +
        escapeHtml(acc.zip_code || "") +
        '"></label>' +
        '<label>Ort<input name="city" value="' +
        escapeHtml(acc.city || "") +
        '"></label>' +
        "</div>" +
        '<label>Land<input name="country" value="' +
        escapeHtml(acc.country || "Österreich") +
        '"></label>' +
        '<div id="pl-shop-profile-err" class="pl-alert pl-alert--err" hidden></div>' +
        '<div id="pl-shop-profile-ok" class="pl-alert pl-alert--ok" hidden></div>' +
        '<button type="submit" class="pl-btn pl-btn--primary">Speichern</button>' +
        "</form></section>" +
        '<section class="pl-shop-panel">' +
        "<h2>Meine Bestellungen</h2>" +
        '<div class="pl-shop-cart-table-wrap"><table class="pl-shop-cart-table pl-shop-cart-table--orders">' +
        "<thead><tr><th>Auftrag</th><th>Datum</th><th>Status</th><th>Sendung</th><th>Summe</th></tr></thead>" +
        "<tbody>" +
        orderRows +
        "</tbody></table></div></section></div></div>";

      wireLogout(baseApi);
      wireShopLinks(app);
      wireOrderRowLinks(app);

      document.getElementById("pl-shop-profile-form").onsubmit = async function (ev) {
        ev.preventDefault();
        const fd = new FormData(ev.target);
        const errEl = document.getElementById("pl-shop-profile-err");
        const okEl = document.getElementById("pl-shop-profile-ok");
        errEl.hidden = true;
        okEl.hidden = true;
        try {
          const data = await shopApi("shop_update_profile", Object.fromEntries(fd.entries()), baseApi);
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
        '<div class="pl-wrap"><div class="pl-alert pl-alert--err">' +
        escapeHtml(e.message) +
        '</div><p><a href="' +
        shopHref("/shop/login") +
        '" data-href="' +
        shopHref("/shop/login") +
        '">Anmelden</a></p></div>';
      wireShopLinks(app);
    }
  }

  async function renderOrderDetail(app, orderId, baseApi) {
    if (!getSessionToken()) {
      shopNav("/shop/login");
      return;
    }
    if (!orderId) {
      shopNav("/shop/account");
      return;
    }
    app.innerHTML = '<div class="pl-wrap pl-loading">Lade Bestellung…</div>';
    try {
      const data = await shopApi("shop_order", { order_id: orderId }, baseApi);
      const order = data.order || {};
      const items = Array.isArray(order.items) ? order.items : [];
      const itemRows = items.length
        ? items
            .map(function (item) {
              return (
                "<tr>" +
                "<td>" +
                escapeHtml(item.description || "—") +
                "</td>" +
                '<td class="num">' +
                escapeHtml(String(item.quantity || 0).replace(".", ",")) +
                " " +
                escapeHtml(item.unit || "Stk") +
                "</td>" +
                '<td class="num">' +
                formatEuro(item.unit_price) +
                "</td>" +
                '<td class="num"><strong>' +
                formatEuro(item.total_price) +
                "</strong></td>" +
                "</tr>"
              );
            })
            .join("")
        : '<tr><td colspan="4">Keine Positionen.</td></tr>';

      const accountHref = shopHref("/shop/account");
      app.innerHTML =
        '<div class="pl-wrap pl-shop">' +
        '<p class="pl-shop-back"><a href="' +
        accountHref +
        '" data-href="' +
        accountHref +
        '">← Mein Konto</a></p>' +
        "<h1>Bestellung " +
        escapeHtml(order.order_number || order.id) +
        "</h1>" +
        '<div class="pl-shop-panel pl-shop-order-detail">' +
        '<dl class="pl-shop-order-meta">' +
        "<div><dt>Datum</dt><dd>" +
        escapeHtml(String(order.order_date || "").slice(0, 10)) +
        "</dd></div>" +
        "<div><dt>Status</dt><dd>" +
        escapeHtml(orderStatusLabel(order.status)) +
        "</dd></div>" +
        (order.payment_status
          ? "<div><dt>Zahlung</dt><dd>" + escapeHtml(paymentStatusLabel(order.payment_status)) + "</dd></div>"
          : "") +
        (order.tracking_url || order.tracking_number
          ? "<div><dt>Sendungsverfolgung</dt><dd>" +
            (order.tracking_carrier ? escapeHtml(String(order.tracking_carrier)) + " · " : "") +
            (order.tracking_url
              ? '<a href="' +
                escapeHtml(String(order.tracking_url)) +
                '" target="_blank" rel="noopener noreferrer">' +
                (order.tracking_number ? escapeHtml(String(order.tracking_number)) : "Sendung verfolgen") +
                " 🔗</a>"
              : escapeHtml(String(order.tracking_number))) +
            "</dd></div>"
          : "") +
        "<div><dt>Summe</dt><dd><strong>" +
        formatEuro(order.total_amount) +
        '</strong> <span class="pl-cart-totals__vat">inkl. MwSt.</span></dd></div>' +
        "</dl>" +
        '<div class="pl-shop-order-addresses">' +
        '<div class="pl-shop-order-address">' +
        "<h3>Rechnungsadresse</h3>" +
        "<p>" +
        formatOrderAddressHtml(order.billing_address, order.customer_name, order.company_name) +
        "</p></div>" +
        '<div class="pl-shop-order-address">' +
        "<h3>Lieferadresse</h3>" +
        "<p>" +
        formatOrderAddressHtml(order.delivery_address, order.customer_name, order.company_name) +
        "</p></div></div>" +
        "<h2>Positionen</h2>" +
        '<div class="pl-shop-cart-table-wrap"><table class="pl-shop-cart-table pl-shop-order-items">' +
        "<thead><tr><th>Artikel</th><th class=\"num\">Menge</th><th class=\"num\">Einzelpreis</th><th class=\"num\">Summe</th></tr></thead>" +
        "<tbody>" +
        itemRows +
        "</tbody>" +
        '<tfoot><tr><td colspan="3" class="num">Netto</td><td class="num">' +
        formatEuro(order.subtotal) +
        '</td></tr><tr><td colspan="3" class="num">MwSt. (' +
        escapeHtml(String(order.tax_rate || 0).replace(".", ",")) +
        ' %)</td><td class="num">' +
        formatEuro(order.tax_amount) +
        '</td></tr><tr><td colspan="3" class="num"><strong>Gesamt</strong></td><td class="num"><strong>' +
        formatEuro(order.total_amount) +
        "</strong></td></tr></tfoot></table></div></div></div>";

      wireShopLinks(app);
    } catch (e) {
      app.innerHTML =
        '<div class="pl-wrap"><div class="pl-alert pl-alert--err">' +
        escapeHtml(e.message) +
        '</div><p><a href="' +
        shopHref("/shop/account") +
        '" data-href="' +
        shopHref("/shop/account") +
        '">Zurück zu Mein Konto</a></p></div>';
      wireShopLinks(app);
    }
  }

  function escapeHtml(s) {
    return String(s || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  /* =====================================================================
   * Automatische Übersetzung des gesamten Poolshops (Google via Server + DB-Cache).
   * Übersetzt bei Sprachwechsel automatisch alle sichtbaren Texte, die nicht
   * bereits serverseitig lokalisiert sind. Ergebnisse werden serverseitig
   * dauerhaft zwischengespeichert ("Prefill"-Effekt).
   * ===================================================================== */
  var TR_SKIP_TAGS = { SCRIPT: 1, STYLE: 1, NOSCRIPT: 1, TEXTAREA: 1, CODE: 1, PRE: 1 };
  var trMemCache = {};
  var trTimer = null;
  var trApplying = false;
  var trObserver = null;

  function trSourceLocale() {
    return window.__PL_SOURCE_LOCALE || "de";
  }

  function trCurrentLocale() {
    return (
      document.documentElement.getAttribute("lang") ||
      localStorage.getItem("pl_locale") ||
      "de"
    );
  }

  function trActive() {
    var cur = trCurrentLocale();
    return !!cur && cur !== trSourceLocale();
  }

  function trElementSkipped(el) {
    if (!el || el.nodeType !== 1) return false;
    var cls = typeof el.className === "string" ? el.className : "";
    if (cls.indexOf("material-symbols") !== -1) return true;
    if (el.hasAttribute("data-tr-skip")) return true;
    if (el.isContentEditable) return true;
    return false;
  }

  function trTranslatable(text) {
    if (!text) return false;
    var t = text.trim();
    if (t.length < 2) return false;
    return /[A-Za-zÀ-ÿ]/.test(t);
  }

  function trCollect(root) {
    var textNodes = [];
    var attrEntries = [];
    var seen = {};
    var texts = [];

    var walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, {
      acceptNode: function (node) {
        if (node.nodeType === 1) {
          return trElementSkipped(node) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_SKIP;
        }
        var parent = node.parentNode;
        if (parent && TR_SKIP_TAGS[parent.nodeName]) return NodeFilter.FILTER_REJECT;
        return NodeFilter.FILTER_ACCEPT;
      },
    });

    var n;
    while ((n = walker.nextNode())) {
      if (n.__trDone) continue;
      var raw = n.nodeValue;
      if (!trTranslatable(raw)) {
        n.__trDone = true;
        continue;
      }
      var key = raw.trim();
      textNodes.push({ node: n, key: key });
      if (!seen[key]) {
        seen[key] = true;
        texts.push(key);
      }
    }

    var attrEls = root.querySelectorAll("[placeholder],[aria-label],[title],input[type=submit],input[type=button]");
    attrEls.forEach(function (el) {
      if (el.closest("[data-tr-skip]")) return;
      ["placeholder", "aria-label", "title"].forEach(function (attr) {
        if (!el.hasAttribute(attr)) return;
        var flag = "__trAttr_" + attr;
        if (el[flag]) return;
        var v = el.getAttribute(attr);
        if (!trTranslatable(v)) {
          el[flag] = true;
          return;
        }
        var k = v.trim();
        attrEntries.push({ el: el, attr: attr, key: k });
        if (!seen[k]) {
          seen[k] = true;
          texts.push(k);
        }
      });
      if ((el.type === "submit" || el.type === "button") && el.value && !el.__trAttr_value) {
        if (trTranslatable(el.value)) {
          var kv = el.value.trim();
          attrEntries.push({ el: el, attr: "value", key: kv });
          if (!seen[kv]) {
            seen[kv] = true;
            texts.push(kv);
          }
        } else {
          el.__trAttr_value = true;
        }
      }
    });

    return { textNodes: textNodes, attrEntries: attrEntries, texts: texts };
  }

  function trApply(textNodes, attrEntries, dict) {
    trApplying = true;
    textNodes.forEach(function (entry) {
      var translated = dict[entry.key];
      if (translated && translated !== entry.key) {
        var raw = entry.node.nodeValue;
        var lead = raw.match(/^\s*/)[0];
        var trail = raw.match(/\s*$/)[0];
        entry.node.nodeValue = lead + translated + trail;
      }
      entry.node.__trDone = true;
    });
    attrEntries.forEach(function (entry) {
      var translated = dict[entry.key];
      if (translated && translated !== entry.key) {
        entry.el.setAttribute(entry.attr, translated);
      }
      entry.el["__trAttr_" + entry.attr] = true;
    });
    trApplying = false;
  }

  function trRun() {
    if (!trActive()) return;
    var locale = trCurrentLocale();
    var collected = trCollect(document.body);
    if (!collected.texts.length) return;

    if (!trMemCache[locale]) trMemCache[locale] = {};
    var cache = trMemCache[locale];

    var missing = collected.texts.filter(function (t) {
      return !(t in cache);
    });

    var applyNow = function () {
      trApply(collected.textNodes, collected.attrEntries, cache);
    };

    if (!missing.length) {
      applyNow();
      return;
    }

    shopApi("shop_translate", { target: locale, texts: missing }, defaultShopApi())
      .then(function (data) {
        var map = data.map || {};
        missing.forEach(function (t) {
          cache[t] = map[t] != null ? map[t] : t;
        });
        applyNow();
      })
      .catch(function () {
        // Übersetzung fehlgeschlagen – Originaltext bleibt stehen
      });
  }

  function trSchedule() {
    if (!trActive()) return;
    if (trTimer) clearTimeout(trTimer);
    trTimer = setTimeout(trRun, 120);
  }

  function trInstall() {
    if (trObserver) {
      trSchedule();
      return;
    }
    trObserver = new MutationObserver(function (mutations) {
      if (trApplying) return;
      for (var i = 0; i < mutations.length; i++) {
        if (mutations[i].addedNodes && mutations[i].addedNodes.length) {
          trSchedule();
          return;
        }
      }
    });
    trObserver.observe(document.body, { childList: true, subtree: true });
    trSchedule();
  }

  window.PLShopI18n = { retranslate: trSchedule };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", trInstall);
  } else {
    trInstall();
  }

  window.PLWebShop = {
    parseShopRoute,
    renderCatalog,
    renderProduct,
    renderCart,
    renderLogin,
    renderRegister,
    renderAccount,
    renderOrderDetail,
    renderGlobalTopbarShop,
    getSessionToken,
    shopApi,
    cartCount,
    shopHref,
    shopNav,
    wireShopLinks,
  };

  document.addEventListener("pl-shop-cart-updated", function () {
    renderGlobalTopbarShop();
  });
  document.addEventListener("pl-shop-session-updated", function () {
    renderGlobalTopbarShop();
  });
})();
