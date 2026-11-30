# MasterDesk pro – Entwicklungsstatus 0.2

Fortsetzung der ausgelieferten 0.1, nicht Neuentwicklung. Alle drei Spezifikationen bleiben im docs-Verzeichnis unverändert. Keine vollständige fachliche Abnahme und keine Produktivfreigabe.

- 82 Modulansichten; 71 teilweise implementiert, 10 offen, 1 Integrationszentrale ohne Live-Adapter. Die Einstufung ist eine grobe Modulmatrix, keine Prozentangabe.
- 51 interne Fachdatentypen, zusätzlich getrennte Portalidentitäten und -sitzungen.
- Neu: Dashboard nach visueller Referenz, 3-Spalten-Kommunikationsjournal, Vorgangs- und Aufgabenboard, Statuswechsel, Listenfilter, seitliche Detailakten, atomare Vorgangserstellung aus Nachrichten.
- Neue echte Teilauswertungen: dokumentierte Gebäuderisiken, Anlagenalter und Prüftermine, offene Pflichten, Kosten pro Fläche und Periode, direkte Personalkosten versus Honorare, Tätigkeitsliste für Sonderhonorarprüfung, Auftragsstatistik, anstehende Vertragskündigungsfristen, Managementübersicht, Rücklagenszenario und Leerstand.
- Getrennte lokale Mieter-/Eigentümerportale: eigene aktive Einheiten und eigene Schadensmeldungen. Keine internen Notizen oder fremden Datensätze. Keine öffentliche Bereitstellung oder vollständige Kundenportal-Funktionen. Interne Benutzer bleiben unbeschränkt leseberechtigt; Objekt- und Mandantenberechtigungen sind offen.
- Neue Datenbankübernahme in separaten Installationsordner, kein Überschreiben der alten Datenbank, bestehende Benutzer und Dateianhänge bleiben erhalten.
- 14 Backend-Integrationstests erfolgreich; Browser-Smoke-Test aller 82 Modulrouten, Anmeldung, persistente Anlage, Nachricht→Vorgang und Kanban-Statuswechsel über lokalen API-Testtransport. Portal-Isolation backendseitig getestet, keine gesonderte vollständige Portal-Browserprüfung. Migration mit einer aus Originalcode 0.1 erzeugten Testdatenbank einschließlich Überschreibschutz erfolgreich.

## Weiterhin offen

Die vorhandenen Funktionen sind nur Teilimplementierungen der Spezifikationen. Vollständige Fachlogik, Abrechnungen, Rechtsregeln, Wertsicherung, Steuerbuchhaltung, Storno und Periodenabschluss; Mandanten-/Objektrechte und Sicherheitsprüfung; vollständige Portale, Workflow-Engine, KI-Agenten, Live-Adapter, komplexe Prognosen, weitere Unteransichten und Abnahmetests. Keine Simulation als produktive Geschäftslogik. Externe Dienste bleiben unverbunden; keine Geheimnisse in Konfigurationsnotizen hinterlegen.

Die CSV listet jedes Modul einzeln. Eine atomare Anforderungsmatrix mit Nachweisen für alle Einzelanforderungen steht noch aus. Vor produktivem Betrieb Rechts- und Finanzlogik fachlich prüfen, Datenschutz, Wiederherstellung und Sicherheits-/Lasttests abnehmen.
