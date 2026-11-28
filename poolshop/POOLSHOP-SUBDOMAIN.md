# Poolshop Subdomain – www.codekreativ.at/masterdesk/poolshop

## DNS & Hosting

1. **DNS:** `A`- oder `CNAME`-Record `www.codekreativ.at/masterdesk/poolshop` → Webserver (World4You/KAS).
2. **DocumentRoot:** Verzeichnis `CRM/poolshop/` (nicht das gesamte CRM).
3. **SSL:** Let's Encrypt für `www.codekreativ.at/masterdesk/poolshop` aktivieren (HTTPS empfohlen).

## CRM-Konfiguration (`config/shop_api.php`)

```php
define('SHOP_BASE_URL', 'http://www.codekreativ.at');
define('SHOP_CORS_ORIGIN', 'http://www.codekreativ.at,http://www.codekreativ.at,http://www.codekreativ.at/masterdesk/poolshop,http://www.codekreativ.at/masterdesk');
/** Öffentliche CRM-URL für Mollie-Webhooks (API liegt auf dem CRM-Host) */
define('CRM_PUBLIC_URL', 'http://www.codekreativ.at/masterdesk');
```

**Wichtig:** Wenn der Shop unter `codekreativ.at` läuft, die API aber auf `www.codekreativ.at/masterdesk` liegt, muss `codekreativ.at` in `SHOP_CORS_ORIGIN` stehen — sonst blockiert der Browser die API-Aufrufe.

## Frontend (`poolshop/config.js`)

`config.js` wählt die API-URL automatisch:
- `www.codekreativ.at/masterdesk` → `/api/shop/v1.php` (gleicher Host, kein CORS)
- `codekreativ.at` / `www.codekreativ.at/masterdesk/poolshop` → `http://www.codekreativ.at/masterdesk/api/shop/v1.php` (CORS nötig)

```javascript
window.POOLSHOP = {
  apiUrl: 'http://www.codekreativ.at/masterdesk/api/shop/v1.php', // auf codekreativ.at
  apiKey: '…',
  basePath: '',
};
```

## CMS (CRM → Website → Theme)

**Öffentliche Basis-URL:** `http://www.codekreativ.at` (oder `http://www.codekreativ.at/masterdesk/poolshop`)

## Shop-URLs (ohne Hash)

| Seite | URL |
|-------|-----|
| Start | `http://www.codekreativ.at/` |
| Shop | `http://www.codekreativ.at/shop` |
| Warenkorb | `http://www.codekreativ.at/masterdesk/poolshop/shop/cart` |
| Anmelden | `http://www.codekreativ.at/masterdesk/poolshop/shop/login` |
| Registrieren | `http://www.codekreativ.at/masterdesk/poolshop/shop/register` |
| Mein Konto | `http://www.codekreativ.at/masterdesk/poolshop/shop/account` |

Alte Hash-Links (`#shop/…`) werden beim Aufruf automatisch auf Pfad-URLs umgeleitet.

## Mollie

- **Redirect:** `http://www.codekreativ.at/masterdesk/poolshop/payment-return.html?order_id=…`
- **Webhook:** `http://www.codekreativ.at/masterdesk/api/shop/mollie_webhook.php` (CRM-Host)
