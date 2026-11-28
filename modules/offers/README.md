# CRM & ERP System für Haustechnik/Installationsunternehmen

## Übersicht

Vollständiges CRM & ERP-System speziell entwickelt für Haustechnik- und Installationsunternehmen.

## Module

### Kernmodule
- **Kundenverwaltung (CRM)** - Kundenstamm, Kontakte, Notizen
- **Angebote** - Mit Live-Kalkulation und Zeilenrabatten
- **Aufträge** - Auftragsverwaltung mit Status-Tracking
- **Projekte** - Mit Tabs für alle Dokumente und Nachkalkulation
- **Rechnungen** - Standard-, Teil- und Schlussrechnungen
- **Mahnwesen** - Automatische Mahnungen mit Stufen

### Lagerverwaltung
- **Artikelstamm** - Vollständige Artikelverwaltung
- **Bestellwesen** - Lieferantenbestellungen mit Wareneingang

### Zusatzfunktionen
- **Ausgaben** - Mit mobiler OCR-Erfassung
- **Einstellungen** - Firmendaten, Steuersätze, Zahlungsbedingungen
- **Benutzerverwaltung** - Mit Rollen (Admin, Manager, User)

## Haustechnik-spezifische Features

### Artikelkategorien
- Heizung
- Sanitär
- Elektro
- Lüftung/Klima
- Werkzeuge
- Material
- Dienstleistungen

### Projekt-Tabs
1. Übersicht mit Budget-Fortschritt
2. Alle Belege (Angebote, Aufträge, Rechnungen, Bestellungen)
3. Material-Bestellungen
4. Zeiterfassung mit Kalkulation
5. Projektausgaben
6. Nachkalkulation (Gewinn/Verlust)

## Mobile Funktionen

### Ausgaben-Mobile-Ansicht
- Optimiert für Smartphones
- Kamera-Integration für Belege
- OCR-Datenübernahme
- Schnelle Projekt-Zuordnung

**URL:** `/modules/expenses/mobile.php`

## Live-Kalkulation in Angeboten

### Zeilenrabatte
- Rabatt in Prozent (%)
- Rabatt als Absolutbetrag (€)
- Beide Rabatte können kombiniert werden

### Automatische Berechnung
- Echtzeit-Berechnung beim Eingeben
- Zwischensumme aller Positionen
- Globaler Rabatt auf Gesamtsumme
- MwSt.-Berechnung
- Endbetrag

## Installation

### Voraussetzungen
- PHP 8.0 oder höher
- MySQL 5.7+ oder MariaDB 10.3+
- Webserver (Apache/Nginx)

### Schritte

1. **Dateien hochladen**
   ```
   Alle Dateien auf den Webserver in /crm-erp/ kopieren
   ```

2. **Datenbank konfigurieren**
   ```
   config/db_config.php anpassen:
   - DB_HOST
   - DB_NAME
   - DB_USER
   - DB_PASS
   ```

3. **Erster Aufruf**
   ```
   Das System erstellt automatisch alle Tabellen beim ersten Aufruf
   ```

4. **Login**
   ```
   Benutzername: admin
   Passwort: admin123
   ```

5. **Upload-Verzeichnis erstellen**
   ```bash
   mkdir -p uploads/expenses
   chmod 755 uploads
   ```

## Datenbank-Auto-Update

Das System aktualisiert die Datenbankstruktur automatisch:
- Beim Login wird die aktuelle Version geprüft
- Fehlende Tabellen/Spalten werden automatisch ergänzt
- Keine manuellen SQL-Updates nötig

## Dateistruktur

```
crm-erp/
├── config/
│   └── db_config.php          # Datenbank-Konfiguration
├── db/
│   └── database.php           # Datenbank-Klasse mit Auto-Update
├── modules/
│   ├── articles/              # Artikelstamm + Lager
│   ├── customers/             # Kundenverwaltung
│   ├── expenses/              # Ausgaben + Mobile
│   ├── invoices/              # Rechnungen
│   ├── offers/                # Angebote + Live-Kalkulation
│   ├── orders/                # Aufträge
│   ├── projects/              # Projekte + Tabs
│   ├── purchase_orders/       # Bestellwesen
│   ├── reminders/             # Mahnwesen
│   ├── settings/              # Einstellungen
│   └── users/                 # Benutzerverwaltung
├── templates/                 # Header, Navigation, Footer
├── uploads/                   # Logo, Belege
├── index.php                  # Dashboard
└── login.php                  # Login-Seite
```

## Wichtige URLs

| Funktion | URL |
|----------|-----|
| Dashboard | `/crm-erp/index.php` |
| Login | `/crm-erp/login.php` |
| Mobile Ausgaben | `/crm-erp/modules/expenses/mobile.php` |
| Artikelstamm | `/crm-erp/modules/articles/index.php` |
| Bestellungen | `/crm-erp/modules/purchase_orders/index.php` |

## Tipps für das Haustechnik-Geschäft

### Artikel anlegen
1. Artikelnummer wird automatisch vergeben (ART202500001)
2. Kategorie wählen (Heizung, Sanitär, etc.)
3. Einkaufs- und Verkaufspreis eingeben
4. Meldebestand für automatische Nachbestellung

### Projekt anlegen
1. Kunde auswählen
2. Budget planen
3. Projektnummer wird automatisch vergeben
4. Alle Dokumente werden im Projekt gesammelt

### Ausgabe erfassen (unterwegs)
1. `/modules/expenses/mobile.php` öffnen
2. Beleg fotografieren
3. Betrag eingeben (oder OCR übernehmen)
4. Projekt zuordnen
5. Speichern

### Bestellung erstellen
1. Lieferant auswählen
2. Projekt zuordnen (optional)
3. Artikel aus Artikelstamm wählen
4. Preise werden automatisch übernommen
5. Bestellung speichern und versenden

### Wareneingang buchen
1. Bestellung öffnen
2. "Jetzt geliefert" eingeben
3. Wareneingang buchen
4. Lagerbestand wird automatisch aktualisiert

## Support

Bei Fragen oder Problemen:
1. Browser-Konsole auf Fehler prüfen
2. PHP-Error-Log kontrollieren
3. Datenbank-Verbindung testen

## Lizenz

Internes System - Nur für autorisierte Benutzer.

---

*Entwickelt für Haustechnik- und Installationsunternehmen*
