# MasterDesk Pro – Installation beim Kunden

Das Hauptsystem wird auf den Webspace / Server des Kunden kopiert und im Browser eingerichtet.

## 1. Dateien hochladen

Den gesamten Projektordner (ohne `shop-codekreativ/`, ohne lokale `node_modules`) auf den Server laden, z. B. nach `/crm/` oder in die Domain-Wurzel.

PHP 8.1+, MySQL/MariaDB, Schreibrechte für `config/`, `uploads/`, `install/`.

## 2. Web-Installer

Im Browser öffnen:

`https://KUNDEN-DOMAIN/install/`

Schritte:

1. Voraussetzungen
2. Composer (auf Shared Hosting oft überspringen)
3. Datenbankverbindung
4. Schema und Patches
5. Administrator
6. **Branche / Fachbetrieb** (Installateur, Maler, Poolbauer, Handel, …)
7. **Demodaten** (optional, passend zur Branche)
8. Firmendaten und Logo
9. Abschluss – `install/` wird gesperrt

## 3. Enthaltene Grundmodule

Dashboard, Pipeline, Termine, Kundenstamm, Angebote, Aufträge, Rechnungen, Ausgaben & ER, Zahlungen, Kassabuch, Auswertungen, Projektliste, Nachkalkulation, Artikel & Lagerbestand, Lieferanten, Artikel-Kategorien.

## 4. Premium-Module (14 Tage Test)

Alle weiteren Module werden mitinstalliert und starten als **14-Tage-Testversion**. Danach ist eine Kauflizenz nötig:

Shop: `shop-codekreativ/` auf codekreativ.at  
Lizenzserver: `license_server/api/shop_issue.php`

Fertige Modul-ZIPs: `dist/modules/` (erzeugen mit `tools/pack_modules.ps1`).

## 5. Updates

Nur **Administrator** und **Masteruser**: Menü Verwaltung → Updates. ZIP mit `update.json` (System) oder `module.json` (Modul) hochladen. Konfiguration und Lizenzen bleiben erhalten.
