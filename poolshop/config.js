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
    apiKey: "7f2c9ae4b8d1e03f6a5c4b2918e0d7f6a5b4c39281706e5d4c3b2a1908f7e6d",
    basePath: "",
  };
})();
