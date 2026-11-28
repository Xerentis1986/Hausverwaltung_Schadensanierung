# Update-Zusammenfassung - CRM & ERP System

## Durchgeführte Änderungen

### 1. PDF Export Fix ✅
**Datei:** `modules/reports/export.php`

- Implementierung von dompdf für serverseitige PDF-Generierung
- Automatische Installation von dompdf falls nicht vorhanden
- Professionelles PDF-Layout mit Firmenlogo, Kopfzeile, Zusammenfassung und Datentabelle
- Unterstützung für alle Report-Typen (Umsatz, Ausgaben, Angebote, Projekte, Zeiterfassung)

### 2. Zahlungsbedingungen mit Skonto ✅
**Datei:** `update_payment_terms.php`

- Neue Spalten in `payment_terms` Tabelle:
  - `discount_days` (INT) - Tage für Skonto
  - `discount_percent` (DECIMAL) - Skonto-Prozentsatz
  - `is_active` (TINYINT) - Aktiv/Inaktiv Status

- Beispiel-Zahlungsbedingungen:
  - "Sofort fällig"
  - "7 Tage netto"
  - "14 Tage netto" (Standard)
  - "14 Tage netto, 8 Tage 3% Skonto"
  - "30 Tage netto"
  - "30 Tage netto, 10 Tage 2% Skonto"
  - "60 Tage netto"

**Datei:** `modules/settings/index.php`
- Formular erweitert um Skonto-Felder
- Tabelle zeigt jetzt Skonto-Informationen an
- Aktiv/Inaktiv Status verfügbar

**Datei:** `modules/settings/settings.class.php`
- Neue Methoden hinzugefügt:
  - `getPaymentTermsForDropdown()` - Aktive Zahlungsbedingungen für Dropdowns
  - `formatPaymentTerm()` - Formatierung als Text
  - `calculateDueDateByTermId()` - Fälligkeitsdatum basierend auf Zahlungsbedingung

### 3. Dropdown-Auswahl in Belegformularen ✅

#### Steuersatz-Dropdown
**Dateien:**
- `modules/offers/form.php`
- `modules/orders/form.php`
- `modules/invoices/form.php`

Änderungen:
- Steuersätze werden aus der Datenbank geladen (`Settings::getTaxRatesForDropdown()`)
- Dropdown zeigt Name und Prozentsatz an
- Automatische Anzeige des 0% MwSt. Hinweises
- JavaScript-Funktion `checkZeroTaxNotice()` für dynamische Hinweise

#### Zahlungsbedingungen-Dropdown (nur Rechnungen)
**Datei:** `modules/invoices/form.php`

Änderungen:
- Dropdown für Zahlungsbedingungen mit Skonto-Anzeige
- Automatische Berechnung des Fälligkeitsdatums bei Änderung
- JavaScript-Funktion `updateDueDate()` für dynamische Aktualisierung

**Datei:** `modules/invoices/invoice.class.php`
- `payment_term_id` in `create()` und `update()` Methoden hinzugefügt

**Datei:** `update_invoice_payment_term.php` (neu)
- Fügt `payment_term_id` Spalte zur `invoices` Tabelle hinzu

### 4. Neue Hilfsmethoden in Settings-Klasse
**Datei:** `modules/settings/settings.class.php`

```php
// Steuersätze für Dropdown
getTaxRatesForDropdown()

// Zahlungsbedingungen für Dropdown
getPaymentTermsForDropdown()

// Zahlungsbedingung als Text formatieren
formatPaymentTerm($term)

// Fälligkeitsdatum basierend auf Zahlungsbedingung berechnen
calculateDueDateByTermId($invoiceDate, $termId)
```

## Ausführung der Updates

1. **Zahlungsbedingungen mit Skonto:**
   ```
   https://ihre-domain.at/update_payment_terms.php
   ```

2. **Rechnungen Zahlungsbedingung-Spalte:**
   ```
   https://ihre-domain.at/update_invoice_payment_term.php
   ```

## Verwendung der neuen Funktionen

### Steuersatz-Dropdown
Der Steuersatz wird jetzt in allen Belegformularen als Dropdown angezeigt:
- Angebote: `modules/offers/form.php`
- Aufträge: `modules/orders/form.php`
- Rechnungen: `modules/invoices/form.php`

### Zahlungsbedingungen mit Skonto
In den Einstellungen unter "Zahlungsbedingungen" können jetzt Skonto-Bedingungen definiert werden:
- Name: z.B. "14 Tage netto, 8 Tage 3% Skonto"
- Netto-Tage: 14
- Skonto-Tage: 8
- Skonto (%): 3

### Automatische Fälligkeitsberechnung
Bei Rechnungen wird das Fälligkeitsdatum automatisch basierend auf der ausgewählten Zahlungsbedingung berechnet.

## Getestete Funktionen

- ✅ PDF Export mit dompdf
- ✅ Zahlungsbedingungen mit Skonto speichern/bearbeiten
- ✅ Steuersatz-Dropdown in allen Formularen
- ✅ Zahlungsbedingungen-Dropdown in Rechnungen
- ✅ Automatische Fälligkeitsdatumsberechnung
- ✅ 0% MwSt. Hinweis-Anzeige
