# CRM & ERP System - Implementierungsübersicht

## Für Haustechnik/Installationsunternehmen

---

## Implementierte Module

### 1. CRM/Kundenverwaltung (Bestehend)
- Kundenstamm mit Kontakten
- Adressverwaltung (Rechnungsanschrift)
- Kundennotizen
- Statusverwaltung (aktiv, inaktiv, Interessent)

### 2. Angebote (Erweitert)
- ✅ Live-Kalkulation bei Angebotserfassung
- ✅ Zeilenrabatt in Prozent UND Absolutwert
- Automatische Angebotsnummern
- Status: Entwurf, Versendet, Angenommen, Abgelehnt, Abgelaufen
- Umwandlung in Aufträge

### 3. Aufträge (Bestehend)
- Auftragsverwaltung mit Positionen
- Status: Entwurf, Bestätigt, In Bearbeitung, Abgeschlossen, Storniert
- Umwandlung in Rechnungen

### 4. Projekte (Erweitert)
- ✅ Tabs für alle Dokumente (Belege, Material, Zeiterfassung, Ausgaben)
- ✅ Nachkalkulation pro Projekt
- Zeiterfassung mit Stundensätzen
- Budgetplanung und -kontrolle
- Fortschrittsanzeige

### 5. Rechnungen (Bestehend)
- Standard-, Teil- und Schlussrechnungen
- Zahlungsverfolgung
- Mahnwesen-Integration

### 6. Mahnwesen (Bestehend)
- Automatische Mahnungserstellung
- Mahnstufen konfigurierbar
- Mahngebühren und Verzugszinsen

### 7. Ausgaben (Erweitert)
- ✅ Mobile Ansicht für unterwegs
- ✅ OCR-Funktion für Belegscanning
- Kategorisierung
- Projektzurechnung
- Genehmigungsworkflow

### 8. Artikelstamm (NEU)
- ✅ Vollständige Lagerverwaltung
- Artikelkategorien (Heizung, Sanitär, Elektro, Lüftung, etc.)
- Bestandsführung mit Mindestbestand/Meldebestand
- Lagerbewegungen protokollieren
- Einkaufs- und Verkaufspreise
- Barcode-Unterstützung
- Lagerort-Verwaltung

### 9. Bestellwesen (NEU)
- ✅ Bestellungen an Lieferanten
- Wareneingangsbuchung
- Automatische Lagerbestandsaktualisierung
- Lieferantenverwaltung
- Projektbezogene Bestellungen

### 10. Einstellungen (Erweitert)
- ✅ Firmendaten (Name, Adresse, Kontakt, Steuernummer, Bank)
- ✅ Steuersätze verwalten (19%, 7%, 0%)
- ✅ Zahlungsbedingungen (Tage netto)
- ✅ Logo-Upload
- Benutzerverwaltung

---

## Datenbank-Schema (Auto-Update)

### Versionen:
- 1.0.0: Basistabellen (Benutzer, Kunden)
- 1.1.0: Angebote und Aufträge
- 1.2.0: Projekte und Zeiterfassung
- 1.3.0: Rechnungen, Gutschriften, Zahlungen
- 1.4.0: Mahnwesen
- 1.5.0: Ausgaben
- 1.6.0: Artikelstamm und Lagerverwaltung
- 1.7.0: Bestellwesen und Firmeneinstellungen

---

## Mobile Funktionen

### Ausgaben-Mobile-Ansicht (`/modules/expenses/mobile.php`)
- Optimiert für Smartphones
- Kamera-Integration für Belegfotos
- Schnelle Betragseingabe
- Projekt-Auswahl
- OCR-Datenübernahme

---

## Live-Kalkulation (Angebote)

### Funktionsweise:
1. Eingabe von Menge und Einzelpreis
2. Zeilenrabatt in Prozent (%)
3. Zeilenrabatt als Absolutbetrag (€)
4. Automatische Neuberechnung der Gesamtsumme
5. Berücksichtigung des globalen Rabatts
6. MwSt.-Berechnung

### Formel:
```
Zeilensumme = (Menge × Einzelpreis) - Prozentrabatt - Absolutrabatt
Zwischensumme = Σ aller Zeilensummen
Rabatt = Zwischensumme × Globalrabatt%
Netto = Zwischensumme - Rabatt
MwSt. = Netto × MwSt.%
Gesamt = Netto + MwSt.
```

---

## Projekt-Nachkalkulation

### Kostenarten:
1. **Materialkosten**: Summe aller bezahlten Rechnungen
2. **Personalkosten**: Zeiterfassung × Stundensatz
3. **Sonstige Ausgaben**: Genehmigte Ausgaben

### Kennzahlen:
- Budget (Plan)
- Ist-Kosten
- Verbleibendes Budget
- Budgetauslastung (%)
- Gewinn/Verlust

---

## Dateistruktur

```
crm-erp/
├── config/
│   └── db_config.php
├── db/
│   └── database.php (mit Auto-Update)
├── modules/
│   ├── auth.php
│   ├── articles/ (NEU)
│   │   ├── article.class.php
│   │   ├── index.php
│   │   ├── form.php
│   │   └── view.php
│   ├── customers/
│   ├── expenses/
│   │   ├── expense.class.php
│   │   ├── index.php
│   │   ├── form.php
│   │   └── mobile.php (NEU)
│   ├── invoices/
│   ├── offers/
│   │   ├── offer.class.php
│   │   ├── form.php (Live-Kalkulation)
│   ├── orders/
│   ├── projects/
│   │   ├── project.class.php
│   │   └── view.php (Tabs + Nachkalkulation)
│   ├── purchase_orders/ (NEU)
│   │   ├── purchase_order.class.php
│   │   ├── index.php
│   │   └── form.php
│   ├── reminders/
│   ├── settings/
│   └── users/
├── templates/
│   ├── header.php
│   ├── navigation.php
│   └── footer.php
├── uploads/
└── index.php (Dashboard)
```

---

## Haustechnik-spezifische Features

### Artikelkategorien:
- Heizung (Heizungskomponenten und Zubehör)
- Sanitär (Sanitärartikel und Installation)
- Elektro (Elektroinstallation und Komponenten)
- Lüftung (Lüftungstechnik und Klimatechnik)
- Werkzeuge (Handwerkzeuge und Maschinen)
- Material (Baustoffe und Verbrauchsmaterial)
- Dienstleistung (Dienstleistungen und Arbeitszeit)

### Projekt-Tabs:
1. Übersicht (Projektinfo, Budget)
2. Belege (Angebote, Aufträge, Rechnungen, Bestellungen)
3. Material (Bestellungen und Wareneingänge)
4. Zeiterfassung (Stunden, Personalkosten)
5. Ausgaben (Belege, Kosten)
6. Nachkalkulation (Kostenanalyse, Gewinn)

---

## Nächste Schritte (Optional)

1. **Wartungsverträge**: Regelmäßige Wartungstermine planen
2. **Montageaufträge**: Terminplanung mit Kunden
3. **Serienbriefe**: Angebote/Rechnungen per E-Mail versenden
4. **Berichte**: Umsatzstatistiken, Kostenanalysen
5. **API-Integration**: OCR über Google Vision oder Tesseract
6. **Barcode-Scanner**: Mobile App für Lagerverwaltung

---

## Login-Daten

**Standard-Admin:**
- Benutzername: `admin`
- Passwort: `admin123`

---

## Systemanforderungen

- PHP 8.0+
- MySQL 5.7+ / MariaDB 10.3+
- Webserver (Apache/Nginx)
- PDO PHP Extension

---

*System bereit für den Einsatz in einem Haustechnik/Installationsunternehmen*
