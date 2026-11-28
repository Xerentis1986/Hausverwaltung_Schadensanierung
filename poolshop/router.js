/**
 * Poolshop – Pfad-Routing (History API) mit Hash-Migration für alte Links.
 */
(function () {
  const cfg = window.POOLSHOP || {};

  function detectBasePath() {
    if (cfg.basePath !== undefined && cfg.basePath !== null) {
      return String(cfg.basePath).replace(/\/$/, "");
    }
    const p = location.pathname;
    if (p.endsWith("/index.html")) {
      return p.slice(0, -"/index.html".length);
    }
    const routeMarkers = ["/shop", "/page/", "/news", "/referenzen"];
    for (let i = 0; i < routeMarkers.length; i++) {
      const idx = p.indexOf(routeMarkers[i]);
      if (idx > 0) {
        return p.slice(0, idx);
      }
    }
    const parts = p.split("/").filter(Boolean);
    if (parts.length >= 2 && parts[0] === "poolshop") {
      return "/poolshop";
    }
    return "";
  }

  const BASE = detectBasePath();
  let hashMigrated = false;

  function normalizePath(path) {
    let p = path || "/";
    if (p.charAt(0) !== "/") {
      p = "/" + p;
    }
    return p.replace(/\/+/g, "/");
  }

  function stripBase(pathname) {
    let p = normalizePath(pathname || "/");
    if (BASE && (p === BASE || p.indexOf(BASE + "/") === 0)) {
      p = p.slice(BASE.length) || "/";
    }
    return p;
  }

  function toFullPath(routePath) {
    const r = normalizePath(routePath);
    if (!BASE) {
      return r;
    }
    if (r === "/") {
      return BASE + "/";
    }
    return (BASE + r).replace(/\/+/g, "/");
  }

  function href(path, query) {
    let url = toFullPath(path);
    if (query) {
      const qs = typeof query === "string" ? query : new URLSearchParams(query).toString();
      if (qs) {
        url += (url.indexOf("?") >= 0 ? "&" : "?") + qs;
      }
    }
    return url;
  }

  function getRoutePath() {
    return stripBase(location.pathname);
  }

  function getRouteSearch() {
    return location.search || "";
  }

  function isEmbed() {
    try {
      return new URLSearchParams(location.search).get("embed") === "1";
    } catch (_e) {
      return false;
    }
  }

  function withEmbedQuery(query) {
    if (!isEmbed()) {
      return query;
    }
    if (query == null || query === "") {
      return { embed: "1" };
    }
    if (typeof query === "string") {
      const sp = new URLSearchParams(query);
      sp.set("embed", "1");
      return sp.toString();
    }
    const obj = {};
    Object.keys(query).forEach(function (k) {
      obj[k] = query[k];
    });
    obj.embed = "1";
    return obj;
  }

  function webshopHandoffPath(routePath) {
    let p = normalizePath(routePath).split("?")[0];
    if (p === "/news") return "/news";
    if (p === "/referenzen" || p.indexOf("/referenzen/") === 0) return "/referenzen";
    if (p.indexOf("/page/") === 0) return "/seite/" + p.slice("/page/".length);
    if (p === "/shop" || p.indexOf("/shop/") === 0) {
      const rest = p === "/shop" ? "/" : p.slice("/shop".length);
      if (rest === "/" || rest === "") return "/";
      if (rest.indexOf("/product/") === 0) return "/produkt/" + rest.slice("/product/".length);
      if (rest.indexOf("/cart") === 0) return "/warenkorb";
      if (rest.indexOf("/checkout") === 0) return "/kasse";
      if (rest.indexOf("/login") === 0) return "/anmelden";
      if (rest.indexOf("/register") === 0) return "/registrieren";
      if (rest.indexOf("/account") === 0) return "/konto";
      if (rest.indexOf("/order/") === 0) return "/bestellung/" + rest.slice("/order/".length);
      return "/";
    }
    return null;
  }

  function navigate(path, query) {
    if (isEmbed() && window.parent && window.parent !== window) {
      const mapped = webshopHandoffPath(path);
      if (mapped) {
        window.parent.postMessage({ type: "md-webshop-nav", path: mapped, query: query || "" }, "*");
        return;
      }
    }
    const target = href(path, withEmbedQuery(query));
    history.pushState({ plRoute: true }, "", target);
    window.dispatchEvent(new Event("pl-navigate"));
  }

  function migrateHashOnLoad() {
    if (hashMigrated) {
      return false;
    }
    hashMigrated = true;
    const raw = (location.hash || "").replace(/^#\/?/, "").trim();
    if (!raw) {
      return false;
    }
    const qIdx = raw.indexOf("?");
    const pathPart = (qIdx >= 0 ? raw.slice(0, qIdx) : raw).trim();
    const search = qIdx >= 0 ? raw.slice(qIdx) : "";
    if (
      pathPart.indexOf("shop") === 0 ||
      pathPart.indexOf("page/") === 0 ||
      pathPart === "news"
    ) {
      history.replaceState(null, "", href("/" + pathPart, search.replace(/^\?/, "")));
      location.hash = "";
      return true;
    }
    return false;
  }

  function navigateFromHref(hrefStr, findCategory) {
    if (!hrefStr || hrefStr === "#") {
      navigate("/");
      window.scrollTo({ top: 0, behavior: "smooth" });
      return;
    }

    if (hrefStr.charAt(0) === "/") {
      const qIdx = hrefStr.indexOf("?");
      const pathOnly = qIdx >= 0 ? hrefStr.slice(0, qIdx) : hrefStr;
      const qs = qIdx >= 0 ? hrefStr.slice(qIdx + 1) : "";
      navigate(pathOnly, qs);
      window.scrollTo({ top: 0, behavior: "smooth" });
      return;
    }

    if (hrefStr.charAt(0) === "#") {
      const target = hrefStr.slice(1);
      if (target.indexOf("page/") === 0 || target.indexOf("shop") === 0 || target === "news") {
        navigate("/" + target);
        return;
      }
      if (typeof findCategory === "function" && findCategory(target)) {
        navigate("/" + target);
        return;
      }
      navigate("/");
      setTimeout(function () {
        const el = document.getElementById(target);
        if (el) {
          el.scrollIntoView({ behavior: "smooth" });
        }
      }, 80);
      return;
    }

    try {
      const u = new URL(hrefStr, location.origin);
      if (u.origin === location.origin) {
        const path = stripBase(u.pathname);
        navigate(path, u.search.replace(/^\?/, ""));
        window.scrollTo({ top: 0, behavior: "smooth" });
        return;
      }
    } catch (_e) {
      /* externe URL */
    }

    if (!/^[a-z][a-z0-9+.-]*:/i.test(hrefStr)) {
      navigate("/" + hrefStr.replace(/^\/+/, ""));
      window.scrollTo({ top: 0, behavior: "smooth" });
      return;
    }

    window.location.href = hrefStr;
  }

  function reportEmbedHeight() {
    if (!isEmbed() || window.parent === window) {
      return;
    }
    const h = Math.max(document.documentElement.scrollHeight, document.body.scrollHeight, 640);
    window.parent.postMessage({ type: "md-embed-height", height: h }, "*");
  }

  if (isEmbed()) {
    document.documentElement.classList.add("pl-embed");
    window.addEventListener("pl-navigate", reportEmbedHeight);
    window.addEventListener("load", reportEmbedHeight);
    setInterval(reportEmbedHeight, 700);
  }

  window.PLRouter = {
    BASE: BASE,
    href: href,
    navigate: navigate,
    navigateFromHref: navigateFromHref,
    getRoutePath: getRoutePath,
    getRouteSearch: getRouteSearch,
    stripBase: stripBase,
    migrateHashOnLoad: migrateHashOnLoad,
    isEmbed: isEmbed,
  };
})();
