/**
 * Frontend-Zugang zur Shop-API (muss mit config/shop_api.php übereinstimmen)
 *
 * apiUrl: gleicher Host. Liegt der Shop unter /masterdesk/, wird die API dort erwartet.
 */
(function () {
  var host = window.location.hostname;
  var proto = window.location.protocol;
  var path = window.location.pathname || "/";
  var prefix = "";
  if (path.indexOf("/masterdesk/") === 0 || path === "/masterdesk") {
    prefix = "/masterdesk";
  }
  window.POOLSHOP = {
    apiUrl: proto + "//" + host + prefix + "/api/shop/v1.php",
    apiKey: "HIER_GLEICHEN_SCHLUESSEL_WIE_IN_config_shop_api.php",
    basePath: "",
  };
})();
