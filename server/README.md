# MasterDesk pro – Sparte: Hausverwaltung

Entwickelt als eigenständige technische Ausgangsbasis für Codekreativ (www.codekreativ.at). **Version 0.2 – lokale Entwicklungsfassung, keine Produktionsfreigabe.**

## Aktualisierung von Version 0.1 (empfohlen: separater Ordner)

1. Alte Anwendung beenden (Strg+C im Serverfenster). Alte Installation und Datenbank nicht löschen.
2. Neues ZIP in einen **neuen, leeren Ordner** entpacken. Noch nicht `start.bat` starten.
3. `update_from_v01.bat` doppelklicken (Linux/macOS: `sh update_from_v01.sh`). Den vollständigen Pfad zur alten `data/masterdesk.sqlite3` eingeben. Bei einer abweichenden `MASTERDESK_DATA`-Konfiguration den tatsächlichen Pfad verwenden; sicherstellen, dass der neue Datenordner leer ist. Optional direkt `python migrate_from_v01.py "PFAD"` aufrufen.
4. Die alte Datenbank bleibt erhalten; das Skript erstellt eine SQLite-Kopie mit Integritätsprüfung und verweigert vorhandene Zieldatenbanken. Aktive Sitzungen werden nicht übernommen. Bei Fehlern nicht weiterarbeiten und die alte Installation beibehalten.
5. `start.bat` im neuen Ordner starten und mit dem bisherigen internen Benutzer anmelden. Daten kontrollieren. Zum Zurückwechseln neue Anwendung beenden und alte starten (Änderungen in der neuen Version werden nicht zurücksynchronisiert).

### Neuerungen in 0.2

- Arbeitszentrale nach ursprünglicher UI-Referenz, echte Kennzahlen, Vorgangszahlen und Risiken statt Demodaten.
- Kommunikation: manuelle Nachrichten, 3-Spalten-Ansicht, „Vorgang anlegen“. Vorgänge und Aufgaben: Kanban, Liste, Filter, persistente Statusänderungen.
- Auswertungen in Intelligence: Gebäuderisiken, Anlagen und Termine, Pflichten, Kosten je Fläche/Periode, Mandatsdaten (nur direkte Personalkosten), Sonderhonorar-Prüfliste, Dienstleisterstatistik, Vertragsfristen, Managementübersicht. Zusätzlich Rücklagenszenario und Leerstände.
- Mieter-/Eigentümerportal: Administrator legt in den jeweiligen Modulen einen separaten Zugang für einen aktiven Kontakt mit gültiger aktiver Zuordnung an. Portal öffnen über `/portal` in separatem Browser/privatem Fenster. Eigene Einheiten, bei Mietern erfasste Mietbeträge, eigene Schadensmeldungen. Zugang deaktivierbar. Kein Belegportal, keine Veröffentlichung, keine Notfallannahme, kein externer Serverbetrieb. Interne Objektberechtigungen bleiben offen.
- Alle bisherigen Funktionen und die ursprünglichen Spezifikationen bleiben erhalten. **Dies ist weiterhin eine Entwicklungsfassung, nicht die vollständige Umsetzung der 82 Module.**

## Installation

Voraussetzung: Python 3.11 oder neuer, Browser, Internetverbindung für die erstmalige Installation der Python-Abhängigkeiten. Getestete Runtime: Python 3.13.5. Windows: ZIP vollständig entpacken, `start.bat` doppelklicken. macOS/Linux: im Projektordner `sh start.sh` ausführen. Alternativ:

```sh
python -m venv .venv
# Virtuelle Umgebung aktivieren, danach:
python -m pip install -r requirements.txt
python app.py
```

Im Browser **http://127.0.0.1:8765** öffnen. Die Anwendung startet ohne Demo-Daten, ohne voreingestelltes Passwort und ohne externe API-Verbindung. Bei der Ersteinrichtung eigene Admin-E-Mail und ein starkes Passwort (mindestens 12 Zeichen) festlegen. Die Daten bleiben beim Beenden und Neustart in `data/masterdesk.sqlite3` erhalten. Port optional über `PORT`, Datenordner über `MASTERDESK_DATA` ändern. Das Startskript verwendet die Loopback-Schnittstelle (nicht im Internet oder LAN erreichbar).

## Erste Schritte

1. Einstellungen → Mandanten & Rechtsträger: Rechtsträger anlegen. Die lokale Installation ist ein einzelner Software-Mandant; Rechtsträger sind keine unabhängigen Software-Mandanten.
2. Immobilien → Liegenschaften & Einheiten: Objekt und Tops anlegen; die Objektakte mit passenden Rechtsträgern verbinden.
3. CRM → Kontakte: Personen/Firmen anlegen; Eigentumsverhältnisse, Mietverträge, Aufträge und andere Datensätze referenzieren diese Kontakte.
4. Vorgänge und Schäden erfassen. In einer Schadensakte kann genau ein primärer Vorgang erstellt und atomar verknüpft werden. Weitere Verbindungen über referenzierte Felder herstellen.
5. Dokumentdatensatz anlegen und Datei hinzufügen (max. 10 MB); Nachweise in den jeweiligen Fachakten referenzieren. Dateien werden als Download ausgeliefert, nicht als aktiver HTML-Inhalt.
6. Unter Einstellungen → Rollen & Freigaben einen zweiten Benutzer einrichten, z. B. Bearbeiter und Administrator für Rechnungen. Der Ersteller und letzte Bearbeiter dürfen nicht selbst freigeben. Interne Rollen: Administrator, Bearbeitung, Lesen. **Alle internen Benutzer können derzeit sämtliche Fachdaten der Installation lesen.** Die getrennten lokalen Portalidentitäten haben eingeschränkten Zugriff, interne Objektzugriffstrennung ist noch offen.
7. Die Arbeitszentrale zeigt reale Daten, offene Vorgänge, überfällige Termine und offene Beträge aus der eigenen Datenbank. Modulregister und Sollumfang dokumentieren die noch ausstehenden Anforderungen.

## Finanzabläufe – bewusst begrenzt

- Vorschreibungsentwürfe nur für aktive Mietverhältnisse mit explizit fachlich geprüftem Rechtsstatus, die den gesamten ausgewählten Monat abdecken. Summe aus erfassten Bruttobeträgen. Keine anteilige Mietzinsberechnung, Wertsicherung oder automatische Zustellung. Doppelte Periode/Mietvertrag gesperrt. Bestätigung sperrt den Datensatz.
- Eingangsrechnungen: Beleg, Lieferant, Objekt, Fälligkeit, Betrag, optional Auftrag. Status „Zur Freigabe“ setzen; zweiter Administrator prüft und bestätigt. Originaldatei im referenzierten Dokument erforderlich. Freigegebene und gebuchte Rechnungen gesperrt. Doppelrechnungserkennung nach Lieferant, Rechtsträger und Nummer. Noch kein vollständiger Konten-/Steuer-/Stornoprozess.
- Buchungsjournal: einfache Soll-/Haben-Bruttobuchung nach manueller Wahl zweier Sachkonten desselben Rechtsträgers. Kein Finanzamtsreporting, keine Steueraufteilung, kein Abschluss und keine Korrekturbuchung; bei unterschiedlichen erfassten Netto-/Bruttobeträgen wird die Buchung blockiert. Nicht als gesetzeskonforme Buchhaltung verwenden.
- Bank: je Rechtsträger Bankkonto anlegen. CSV-Format UTF-8 mit Semikolon: `datum;betrag;referenz;text` (Datum JJJJ-MM-TT; Betrag mit Komma oder Punkt, Eingänge positiv, Ausgänge negativ; stabile Referenz je Bankkonto). Import atomar, doppelte Referenzen übersprungen. Einzelzuordnung einer Bankbewegung zu bestätigter Forderung oder freigegebener Rechnung; kein Splitting, keine Live-Zahlungen oder Lastschriften. Kontostand = erfasster Startsaldo plus Bewegungen nach dem Stichtag, nur so vollständig wie die Eingabedaten.
- Betriebskosten: manuelle Kostenpositionen plus unverbindliche Flächenverteilung ausgewählter Einheiten mit centgenauem Restbetragsausgleich. Keine Prüfung der Verrechenbarkeit, anderer Aufteilungsschlüssel oder des gesetzlichen Adressaten. Keine rechtsverbindliche Jahresabrechnung.
- Rücklagen, Budgets, Kautionen, Honorare und Versicherungsansprüche: Akten und einfache Datenauswertungen, keine vollständige Nebenbuchhaltung. Keine gesetzliche Rücklagenberechnung.
- Geldbeträge im Backend als ganzzahlige Centbeträge, Eingabe in Euro. Offene Forderungen und Erstattungen sind rechnerische Hinweise aus erfassten Datensätzen, kein Nachweis des tatsächlichen Forderungsbestands.

## Schnittstellen später konfigurieren

Einstellungen → Integrationszentrale enthält zwölf Anbieterbereiche. Dort Anbietername, API-Endpunkt, Client-ID und den Namen einer Umgebungsvariable für ein zukünftiges Geheimnis speichern. **Keine Passwörter, API-Schlüssel oder Tokens in Notiz-/Endpunktfelder eingeben.** Konfigurationen werden lokal gespeichert, aber noch nicht zur Ausführung externer API-Aufrufe verwendet. Das eigentliche Geheimnis gehört später in einen geeigneten Secret Store bzw. eine Umgebungsvariable des Serverprozesses. Der konkrete Adapter, OAuth-/API-Ablauf, Zertifikate, Lizenzen, Vertragstests und Freigaben sind noch zu implementieren. Kein Anbieter wird allein durch das Eintragen von Daten live verbunden; alle Schnittstellen bleiben `BLOCKED_EXTERNAL`. CSV-Bankimport funktioniert davon unabhängig. Keine Übermittlung an externe KI oder Drittanbieter.

## Bedienung und Umfang

Alle 82 Modul-IDs aus dem ursprünglichen Mockup sind navigierbar. Es gibt spezifizierte Fachformulare für die unterstützten Entitäten, verknüpfte Detailakten, Suchfunktion, CSV-Export, CSV-Importvorschau für ausgewählte Typen und einen Audit-Trail. Einige Intelligence-Module haben echte, datenbasierte Teilauswertungen (siehe `docs/umsetzungsstand.csv`); übrige Sollmodule sind ausdrücklich als offen ausgewiesen. Es gibt keine fiktiven Live-Funktionen und keine standardmäßig installierten KI-Agenten. `docs/ui-mockups.html` ist die visuelle Referenz, nicht die laufende Anwendung. Die vollständigen Anforderungen liegen unter `docs/masterprompt.md` und `docs/detailkonzept.md`.

## Tests

```sh
python -m pip install -r requirements-dev.txt
python -m unittest discover -s tests -v
node --check static/app.js  # optional, Node.js erforderlich
```

Backend-Tests arbeiten ausschließlich mit einer temporären Testdatenbank. Zehn Tests wurden in der Erstellungsumgebung erfolgreich ausgeführt. `tests/browser_smoke.py` ist ein optionaler Playwright-DOM-Test mit lokalem Testtransport zum echten FastAPI-Backend (benötigt Playwright und Chromium, ggf. CHROMIUM-Pfad setzen). Er deckt alle 82 Modulrouten, Ersteinrichtung, Login und Anlage von zwei verknüpften Stammdatensätzen ab. Direkte HTTP-Navigation in Chromium war durch die Umgebung blockiert. Der Testtransport prüft nicht Browser-Cookie-Verhalten, CSP, HTTPS oder Netzwerkbetrieb. Diese sind vor Produktionsfreigabe separat zu testen.

## Datensicherung

`python backup.py` erstellt eine SQLite-Onlinekopie inklusive Dokumenten in `backups/` und führt einen Integritätscheck durch. Keine automatische Verschlüsselung oder Rotation. Sicherung und Datenbank enthalten vertrauliche Daten, daher niemals in Git ablegen. Wiederherstellung zuerst in separatem Testverzeichnis prüfen; laufenden Server bei einem Datenordnerwechsel stoppen. Ein kompletter Restore-Test mit realer Betriebsumgebung ist noch offen.

## Architektur und Grenzen

Python/FastAPI, SQLite und JavaScript ohne Frontend-Build, modularer Feldkatalog `schema.py`, fachliche Services und API in `app.py`, UI in `static/`. Relationen werden als referenzierte Datensätze und in `links` gespeichert. Audit enthält fachliche Änderungen. Rollenprüfung, Passwort-Hashing, Sessions mit CSRF, Dateigrößenbegrenzung, eine restriktive CSP und optimistische Versionsprüfung bilden eine Basis; sie ersetzen kein Security-Audit. JSON-Datenfelder sind bewusst eine reversible Entwicklungsentscheidung, nicht das endgültige normalisierte ERP-Schema. Die Anwendung ist auf lokale Testdaten und einen kleinen Einzelmandanten ausgelegt; Suche und Auswertungen sind nicht auf große Bestände optimiert. Es fehlen insbesondere mandantensichere/objektbezogene ACL, externe Portalzugänge, MFA, unabhängige revisionssichere Aufbewahrung, Virenscan, vollständige Audit-/Löschprozesse, Last- und Penetrationstests, Hintergrundjobs, produktives Monitoring und echtes Deployment. Keine personenbezogenen Echt- oder Bankdaten verwenden, bevor die notwendigen Kontrollen und fachlichen Prüfungen erfolgt sind.

## Weiterentwicklung in Cursor

Projektordner öffnen und zuerst `docs/00-status.md`, `docs/umsetzungsstand.csv`, `docs/masterprompt.md`, `docs/detailkonzept.md` sowie die Tests lesen. Die vorherigen Dokumente sind auf Erweiterung eines Bestands-ERP ausgelegt; für dieses separat neu begonnene Projekt lautet die Entscheidung **ADD** bei fehlenden Bausteinen, **REUSE/ADAPT/EXTEND** bei allen hier bereits implementierten Komponenten. Kein erneuter Rewrite. Fehlende Einzelanforderungen fachlich und technisch bis zur Abnahme implementieren. Kein Status „fertig“ ohne konkrete Testnachweise. Nicht in einem produktiven System einsetzen, bevor alle erforderlichen Freigaben erteilt wurden.
