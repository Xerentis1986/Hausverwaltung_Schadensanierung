# Poolshop Subdomain – poolshop.lutrax.at

## DNS & Hosting

1. **DNS:** `A`- oder `CNAME`-Record `poolshop.lutrax.at` → Webserver (World4You/KAS).
2. **DocumentRoot:** Verzeichnis `CRM/poolshop/` (nicht das gesamte CRM).
3. **SSL:** Let's Encrypt für `poolshop.lutrax.at` aktivieren (HTTPS empfohlen).

## CRM-Konfiguration (`config/shop_api.php`)

```php
define('SHOP_BASE_URL', 'https://poolshop.lutrax.at');
define('SHOP_CORS_ORIGIN', 'https://poolshop.lutrax.at');
/** Öffentliche CRM-URL für Mollie-Webhooks (API liegt auf dem CRM-Host) */
define('CRM_PUBLIC_URL', 'https://erp.lutrax.at');
```

## Frontend (`poolshop/config.js`)

```javascript
window.POOLSHOP = {
  apiUrl: 'https://erp.lutrax.at/api/shop/v1.php',
  apiKey: '…',
  basePath: '',
};
```

## CMS (CRM → Website → Theme)

**Öffentliche Basis-URL:** `https://poolshop.lutrax.at`

## Shop-URLs (ohne Hash)

| Seite | URL |
|-------|-----|
| Start | `https://poolshop.lutrax.at/` |
| Shop | `https://poolshop.lutrax.at/shop` |
| Warenkorb | `https://poolshop.lutrax.at/shop/cart` |
| Anmelden | `https://poolshop.lutrax.at/shop/login` |
| Registrieren | `https://poolshop.lutrax.at/shop/register` |
| Mein Konto | `https://poolshop.lutrax.at/shop/account` |

Alte Hash-Links (`#shop/…`) werden beim Aufruf automatisch auf Pfad-URLs umgeleitet.

## Mollie

- **Redirect:** `https://poolshop.lutrax.at/payment-return.html?order_id=…`
- **Webhook:** `https://erp.lutrax.at/api/shop/mollie_webhook.php` (CRM-Host)
