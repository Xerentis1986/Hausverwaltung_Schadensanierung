# Papierkorb-System - Dokumentation

## Übersicht

Das Papierkorb-System wurde implementiert, um sicheres Löschen von Daten im CRM & ERP System zu ermöglichen. Alle Löschungen werden zuerst in den Papierkorb verschoben und können wiederhergestellt oder endgültig gelöscht werden.

## Funktionen

### 1. Soft-Delete (Papierkorb)
- Alle Löschungen werden zuerst in den Papierkorb verschoben
- Original-Daten werden als JSON gespeichert
- Verknüpfte Daten (Positionen, Zahlungen, Gutschriften) werden mitgespeichert

### 2. Admin-Bestätigung für kritische Löschungen
- Bezahlte Rechnungen: Zahlungen werden automatisch mitgelöscht
- Stornierte Rechnungen: Gutschriften werden automatisch mitgelöscht
- Admin-Passwort wird zur Bestätigung verlangt
- Warnhinweise werden angezeigt

### 3. Wiederherstellen
- Gelöschte Elemente können aus dem Papierkorb wiederhergestellt werden
- Bei ID-Konflikten wird eine neue ID vergeben
- Verknüpfte Daten werden ebenfalls wiederhergestellt

### 4. Endgültiges Löschen
- Elemente können aus dem Papierkorb endgültig gelöscht werden
- Admin-Bestätigung erforderlich beim Leeren des Papierkorbs

## Dateien

### Kern-Dateien
- `db/trash_system.php` - TrashSystem Klasse
- `db/database.php` - Auto-Update mit Papierkorb-Tabelle (v1.8.0)

### Papierkorb-Module
- `modules/trash/index.php` - Übersicht aller gelöschten Elemente
- `modules/trash/view.php` - Detailansicht eines gelöschten Elements
- `modules/trash/restore.php` - Wiederherstellung
- `modules/trash/delete.php` - Endgültiges Löschen
- `modules/trash/empty.php` - Papierkorb leeren

### Rechnungs-Löschung
- `modules/invoices/delete.php` - Weiterleitung zur Bestätigung
- `modules/invoices/delete_confirm.php` - Admin-Bestätigungsseite
- `modules/invoices/delete_process.php` - Löschung inkl. verknüpfter Daten

### Navigation
- `templates/navigation.php` - Papierkorb-Menü mit Badge (nur Admins)

## Datenbank-Tabelle

```sql
CREATE TABLE trash (
    id INT AUTO_INCREMENT PRIMARY KEY,
    original_table VARCHAR(50) NOT NULL,
    original_id INT NOT NULL,
    data_json LONGTEXT NOT NULL,
    related_data_json LONGTEXT,
    deleted_by INT,
    deleted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (deleted_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_table (original_table),
    INDEX idx_deleted_at (deleted_at)
);
```

## Verwendung

### Rechnung löschen
1. In der Rechnungsübersicht auf 🗑 klicken
2. Admin-Passwort eingeben (bei bezahlten/stornierten Rechnungen)
3. Warnhinweise bestätigen
4. Rechnung wird in den Papierkorb verschoben

### Wiederherstellen
1. Zum Papierkorb navigieren (nur Admins)
2. Auf ↩ beim gewünschten Element klicken
3. Element wird mit allen verknüpften Daten wiederhergestellt

### Endgültig löschen
1. Zum Papierkorb navigieren
2. Auf 🗑 beim gewünschten Element klicken
3. Bestätigung durchführen

### Papierkorb leeren
1. "Papierkorb leeren" Button klicken
2. Admin-Passwort eingeben
3. Alle Elemente werden endgültig gelöscht

## Sicherheit

- Nur Admins können den Papierkorb sehen und verwalten
- Admin-Passwort wird für kritische Operationen verlangt
- Alle Löschungen werden protokolliert (deleted_by, deleted_at)

## Installation/Update

1. `update_database.php` ausführen oder
2. Datenbank wird automatisch beim nächsten Seitenaufruf aktualisiert

## Unterstützte Module

Aktuell implementiert für:
- ✅ Rechnungen (inkl. Positionen, Zahlungen, Gutschriften)

Geplant für:
- 🔄 Aufträge
- 🔄 Angebote
- 🔄 Kunden
- 🔄 Projekte
- 🔄 Artikel
- 🔄 Lieferanten
- 🔄 Bestellungen
- 🔄 Ausgaben
