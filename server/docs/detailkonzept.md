# MasterDesk pro – Sparte: Hausverwaltung

## Detailliertes Ideen-, Bedien- und Funktionskonzept

Entwickelt von Codekreativ · www.codekreativ.at

**Konzeptfassung 1.0 | Fachlicher Sollumfang | Österreich**

# 01 / Produktvision, Arbeitsweise und Bedienprinzipien

## Ziel und Abgrenzung

MasterDesk pro – Sparte: Hausverwaltung ist als integrierte Erweiterung eines bestehenden CRM-/ERP-Systems konzipiert. Ziel ist eine zentrale Arbeitsumgebung für die österreichische Miet-, Wohnungseigentums- und technische Liegenschaftsverwaltung. Die Software verbindet operative Tätigkeiten, kaufmännische Prozesse, technische Anlagen, Dokumentation, Kundenkommunikation und Unternehmenssteuerung. Dieses Dokument beschreibt den angestrebten Funktions- und Bedienumfang, nicht den bereits nachgewiesenen Implementierungsstand.

**Fachliche Basis:** der ursprüngliche Funktionskatalog „CRM-/ERP-System für Hausverwaltungen – umfassender Funktionskatalog und Marktanalyse“ aus dem Projektgespräch und die Datei `Masterprompt_Cursor_Hausverwaltung_ERP_CRM.md` (28.11.2026). Die Modulnummern und fachlichen Anforderungen werden aus diesem Masterprompt übernommen. Neu sind die konkretisierten Bedienkonzepte, Ansichten, Praxisfälle, Fehlerpfade und Produktideen. Der Masterprompt bleibt das technische Implementierungslastenheft. Dieses Dokument ergänzt ihn als fachliches UX-Konzept und Bedienentwurf; es ist noch kein Benutzerhandbuch einer nachweislich implementierten Anwendung.

Die Begriffe und Menüpfade sind Vorschläge. Bestehende Navigation, Datenmodelle und Funktionen von MasterDesk pro haben Vorrang, sofern sie den Anforderungen entsprechen. Andernfalls werden sie angepasst, erweitert oder kontrolliert zusammengeführt. Es soll keine zweite Kontaktverwaltung, Buchhaltung, Projekt- oder Ticketanwendung entstehen. Ungeeignete Bestandsteile werden nur mit begründetem Ersatz- und Migrationskonzept abgelöst.

Rechtsrahmen: WEG, MRG, ABGB, HeizKG, MieWeG, DSGVO/DSG und weitere einschlägige Bundes- und Landesvorschriften, technische Normen sowie Steuerregeln. Die fachlichen Regeln müssen nach Anwendungsbereich und Zeitpunkt geprüft und versioniert werden. Dieses Konzept ist keine Rechtsberatung oder aktuelle Rechtsverifikation; bisherige Marktinformationen werden nicht als neue Wettbewerbsrecherche dargestellt. Beispiele sind fiktiv und nicht als Standardwerte zu übernehmen.

## Aufgaben und Benutzerrollen

| Arbeitsbereich | Primäre Arbeitsrolle | Typische tägliche Arbeit |
|---|---|---|
| Geschäftsführung | Geschäftsführung / Teamleitung | Risiken, Rentabilität, Freigaben, Auslastung, Strategie |
| Objektverwaltung | Hausverwalter / Assistenz | Anfragen, Mandate, Beschlüsse, Verträge, Termine, Aufgaben |
| Kaufmännische Verwaltung | Buchhaltung / Finanzfreigabe | Vorschreibungen, Zahlungsabgleich, Rechnungen, Abrechnung, Rücklagen |
| Technik | Technische Verwaltung / Außendienst | Schäden, Wartungen, Begehungen, Anlagen, Projekte |
| Einkauf | Verwalter / Einkauf | Angebote, Beauftragungen, Leistungsnachweise, Dienstleister |
| Recht | Verwalter / Rechtsfachperson | Eigentümeranteile, Fristen, Verfahren, Regelprüfung |
| Vermietung | Vermietung / Assistenz | Leerstand, Interessenten, Verträge, Übergaben |
| Externe Beteiligte | Eigentümer, Mieter, Handwerker, Hausbetreuer | Eigene Informationen und freigegebene Aufgaben, Nachweise und Anfragen |
| IT und Datenschutz | Administration / Datenschutzfachrolle | Konfiguration, Integrationen, Rechte, Sicherheit, Betrieb |

Eine Person kann mehrere Rollen einnehmen. Fachliche Zuständigkeit, Zugriff und Freigabeberechtigung sind dennoch getrennte Konzepte. Die Oberfläche zeigt nur erlaubte Aktionen; der Server entscheidet unabhängig davon, ob diese zulässig sind.

## Aufbau der Arbeitsoberfläche

**Linke Hauptnavigation:** Arbeitszentrale, Immobilien, CRM, Kommunikation, Vorgänge, Dokumente, Verträge, Finanzen, Technik, Einkauf, Versicherungen, Recht, Vermietung, Projekte, Portale, Unternehmen, Intelligence und Einstellungen. Häufige Unterpunkte sind als Favoriten speicherbar. Die tatsächliche Gliederung wird an den Bestand angepasst.

**Kopfzeile:** aktive Firma/Mandant, optional Objekt- und Buchungskreiskontext, globale Suche, Schnellaktion, Benachrichtigungen, Hilfe, Profil. Ein Wechsel des Kontexts aktualisiert die Liste, ohne freigegebene Entwürfe still zu verwerfen. Eine deutliche Kennzeichnung verhindert Buchungen im falschen Objekt.

**Listenansicht:** Filterleiste, gespeicherte Ansichten, Anzahl der sichtbaren Treffer, Sortierung, Spaltenkonfiguration, Auswahl mehrerer Zeilen und erlaubte Sammelaktionen. Für Exporte und Massenänderungen zeigt eine Vorschau Umfang und Auswirkungen. Zeilen öffnen eine Detailakte; Rechtsklick und Tastaturbefehle sind optional, aber keine zwingende Bedienvoraussetzung.

**Detailakte:** Titel, eindeutige Nummer, Status, Objektbezug und verantwortliche Person in der Kopfzeile; primäre Aktion, weitere Aktionen, Register und Kontextpanel. Verknüpfte Datensätze öffnen sich aus der Akte heraus. Historie zeigt fachliche Ereignisse; technischer Audit ist gesondert zugriffsgeschützt. Pflichtfelder sind gekennzeichnet, das System erklärt Validierungsfehler direkt am Feld.

**Allgemeine Aktionsregeln:** Anlegen erzeugt Entwurf oder fachlich zulässigen Datensatz; Speichern validiert und schreibt persistent; Veröffentlichen/Versenden/Buchen ist jeweils eine eigene, berechtigungsgeprüfte Aktion. Freigaben binden konkrete Versionen. Storno, Archivierung oder begründete Korrektur ersetzen das Löschen rechtlich relevanter Vorgänge. Ungespeicherte Änderungen werden vor Navigation gesichert oder zur Entscheidung angezeigt.

**Zustände:** Laden mit Fortschrittsanzeige, leerer Bestand mit sinnvoller Anlegeaktion, keine Treffer mit Filterreset, keine Rechte mit verständlichem Hinweis, fehlgeschlagene Verarbeitung mit Referenz und Wiederholungsmöglichkeit, Konflikt mit Versionsvergleich. Farben unterstützen Status, sind aber nicht deren einzige Kennzeichnung. Mobil: große Bedienelemente, reduzierte Formulare und Offline-Entwürfe für Außendienst, sofern vorgesehen.

## Zentrales Fachmodell: einmal erfassen, überall nutzen

Eine Liegenschaft besteht aus Gebäuden, Stiegen, Geschossen, Einheiten und allgemeinen Flächen. Kontakte haben zeitlich gültige Rollen. Verträge verbinden Parteien mit Mandat, Einheit oder Leistung. Ein Vorgang kann einen Schaden, mehrere Aufgaben, Aufträge, Angebote, Belege, Fristen und Nachweise bündeln. Eine technische Anlage besitzt einen Standort, eine Historie und gegebenenfalls Versorgungsbeziehungen. Buchungskreise trennen rechtlich zugeordnete Gelder; Zuordnungen zu Objekt und Einheit erlauben Berichte und Abrechnungen. Dokumente werden einmal gespeichert und mehrfach fachlich referenziert.

Beispiel: Die E-Mail zu einem Wasserschaden wird einem bestehenden Kontakt und einer Einheit zugeordnet. Das Ticket erhält eine Ursachenakte, der Handwerkerauftrag einen Leistungsnachweis und die Rechnung einen Bezug zu Auftrag und Buchungskreis. Eine Versicherungszahlung wird im selben Fall mit dem Anspruch abgeglichen. Die Kundenportale lesen einen freigegebenen Status aus diesem Vorgang, statt einen unabhängigen Datensatz zu erzeugen.

## Leselogik der Modulbeschreibungen

Jede Modulakte enthält eine Leitidee, den empfohlenen Einstieg in die Software, konkrete Handlungsschritte, einen Bildschirmaufbau, ein Praxisbeispiel und wichtige Grenzen. Danach folgt der fachliche Sollumfang aus dem Masterprompt mit den Datenfeldern, Regeln, Verknüpfungen und Abnahmen. Die Referenz-IDs sind bewusst identisch mit dem Masterprompt. Die Akte PORT-03/04 beschreibt zwei getrennte externe Rollen in einem Kapitel. Die 81 Modulakten decken damit 82 Fach- und Technikmodule ab. Die Detailanforderungen gelten kumulativ, auch wenn einzelne Funktionen in mehreren fachlichen Zusammenhängen vorkommen.

# 02 / Systemgrundlagen und Architektur


## BASE-01 | Systemlandkarte und Datenbeziehungen

**Bezug zum ursprünglichen Katalog:** Abschnitt 1 / 11 / 16.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Geschäftsführung → Einstellungen → Mandanten & Rechtsträger

**Bedienablauf:**

1. Mandant auswählen.
2. Verwaltungsunternehmen, Eigentümergemeinschaft oder Eigentümer als rechtlich getrennte Einheit anlegen.
3. Buchungskreis und Objekt zuordnen.
4. Vorschau der Zugriffs- und Geldflussgrenzen prüfen.

**Aufbau des Arbeitsbereichs:** Objektakte zeigt Rechtsträger, Mandatslaufzeit und Buchungskreis als schreibgeschützte Kopfzeile; Warnung bei widersprüchlicher Zuordnung; Beziehungsdiagramm mit Stichtagsfilter.

**Praxisbeispiel:** Ein Verwalter betreut Haus A und B für unterschiedliche Gemeinschaften. Eine Reparatur in A darf nie aus B bezahlt werden; der Benutzer sieht den richtigen Buchungskreis bereits vor der Beauftragung.

**Wichtige Prüfungen und Grenzen:** Objekt- und Finanzdaten nicht nach bloßem Namen verknüpfen; eine Zuordnung mit bestehenden Buchungen nur kontrolliert ändern.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

Unterscheide strikt: **Software-Mandant** (Hausverwaltungsunternehmen), **Rechtsträger/Auftraggeber** (z. B. Eigentümergemeinschaft, Einzelvermieter, Unternehmen), **Liegenschaft**, **Buchungskreis**, **Einheit** und **Person**. Eine Liegenschaft ist nicht automatisch ein Buchungskreis, eine Wohnung nicht automatisch ein Mietverhältnis, eine Kontaktperson nicht automatisch ein Portalbenutzer. Ein Rechtsträger kann mehrere Liegenschaften verwalten lassen. Eine Person kann gleichzeitig Eigentümer, Mieter und Dienstleisterkontakt sein. Eigentums-, Miet-, Stimm- und Vertretungsverhältnisse werden zeitlich gültig modelliert, nicht direkt durch ein überschreibbares `owner_id`-Feld ersetzt.

Logisches Entitätsregister (auf vorhandene Datenmodelle abbilden):

| Fachentität | Wichtige Daten/Relationen |
|---|---|
| Tenant/Organization | Mandant, Einstellungen, Sprache, Rechtsraum, Abrechnung, Feature Flags |
| LegalEntity/Client/Mandate | Auftraggeber, Vertretungsberechtigung, Verwaltungsvertrag, Beginn/Ende, Leistungsumfang, Freigabegrenzen |
| Property/Building/Section/Floor/Space | Liegenschaft, Haus, Stiege, Stockwerk, Raum/Gemeinfläche, Adressen, Grundstück, Eigentümergemeinschaft |
| Unit/UnitLink | Top, Art, Fläche, Nutzwert, Zubehör, Stellplatz, Keller, historisierte Merkmale |
| Party/Contact/PartyRole | Person/Firma, Kontakte, Zustellkanäle, Rolle, Gültigkeit, Identitätsnachweis soweit nötig |
| Ownership/Lease/Occupancy/Authority | Miteigentum mit exakten Anteilen, Mietverhältnis, Nutzung, Vollmacht, Gültigkeitsintervalle |
| LegalClassification/RuleVersion | Rechtsregime, Gültigkeit, Begründung, Freigabe, Quelle, Testfälle |
| AllocationGroup/AllocationKey/Share | Abrechnungseinheit, Schlüsselart, Nenner, Anteile, Gültigkeit, Ausnahmen |
| Contract/ContractVersion/Clause | Vertragspartner, Konditionen, Fristen, Leistung, Preis, Klauseln, Dokumentversion |
| Task/Case/Message/Activity | Aufgabe, Ticket/Vorgang, Kommunikation, Verantwortliche, SLA, Historie |
| Asset/Component/Meter/Reading | technisches Objekt, Bauteil, Zähler, Messwert, Einbau, Standort, Lebenszyklus |
| Inspection/MaintenancePlan/Defect | Prüfung, Wartung, Mangel, Nachweise, Fristen, Ergebnis |
| Vendor/Quote/Tender/Order/Delivery | Dienstleister, Angebot, Ausschreibung, Auftrag, Leistungsnachweis |
| Damage/Policy/Claim/Settlement | Schaden, Versicherung, Meldung, Erstattungsforderung/Zahlung |
| AccountingEntity/Account/Period/JournalEntry/Line | Buchungskreis, Konto, Periode, Buchungssatz und -zeilen, Regelversion, Beleg |
| Receivable/Payable/Invoice/Charge | Forderung, Verbindlichkeit, Rechnung, Vorschreibung, Fälligkeit, Steuer, offene Beträge |
| BankAccount/BankTransaction/Payment/Allocation | Bankkonto, Bewegung, Zahlungsauftrag, Zuordnung, Bestätigung |
| Reserve/Deposit/Loan/Budget/Forecast | Rücklage, Kaution, Darlehen, Budgetversion, Prognose |
| SettlementRun/SettlementLine | Abrechnungslauf, eingefrorene Eingaben, Schlüssel, Ergebnis, Freigabe, Zustellung |
| Meeting/Resolution/Ballot/Proxy | Versammlung, Beschluss, Stimme, Vollmacht, Bekanntmachung, Anfechtung |
| Obligation/LegalCase/Evidence | Pflicht, Frist, Rechtsfall, Beweismittel, Rechtsgrundlage |
| Project/Milestone/ChangeOrder/Funding | Sanierung, Terminplan, Nachtrag, Förderung |
| File/Document/Version/Link | Datei, Dokument, Version, Zuordnung, Sichtbarkeit, Prüfsumme |
| User/Role/Grant/Delegation | Benutzer, Rolle, kontextbezogene Rechte, Stellvertretung |
| WorkflowDefinition/Run/Step/Approval | versionierter Prozess, Ausführung, Schritt, Freigabe |
| AuditEvent/OutboxEvent/Job/Notification | unverwechselbare Ereignis-ID, Kontext, Status, Korrelations-ID |
| Insight/Recommendation/AIAction | analytischer Hinweis, Datenbasis, Unsicherheit, Entscheidung, Freigabe |

Alle mandantenbezogenen Datensätze tragen eine eindeutige Mandantenzuordnung, auch Junction-Tabellen und Indizes. Beziehungen dürfen keine Mandantengrenzen überschreiten. Technische IDs stabil, menschlich lesbare Nummern separat eindeutig je vorgesehenem Nummernkreis. Datumsintervalle vorzugsweise halb offen `[validFrom, validTo)` mit dokumentierter Semantik; lokale fachliche Daten von UTC-Zeitstempeln trennen. Zeitzone Europe/Vienna, DST berücksichtigen. Dokumentiere bei Geld Netto, Steuer, Brutto, Währung, Rundung und Vorzeichen eindeutig. Stimmanteile als exakte Brüche oder ausreichend exakte Dezimalwerte, nicht UI-gerundete Prozente.


**Integrität:** keine überlappenden exklusiven Miet-/Eigentumszeiträume ohne fachlich zulässige Mehrfachkonstellation; Eigentümeranteile zum Stichtag auf Vollständigkeit prüfen; fehlende Daten sind als unbekannt sichtbar. Keine Löschung referenzierter Belege. Jede finanzielle Aktion an genau einen Buchungskreis binden; objektübergreifende Rechnungen in genehmigte Teilbelege aufteilen, nicht einen untrennbaren Buchungssatz über fremde Rechtsträger bilden.


**Abnahme BASE-01:** Ein Kontakt mit zwei Eigentumsanteilen und einem Mietverhältnis, zwei Liegenschaften eines Auftraggebers sowie separatem Eigenbetrieb wird korrekt dargestellt. Fremdmandanten-IDs, ungültige FK und nicht ausgeglichene Anteile werden serverseitig blockiert oder als begründete Datenlücke markiert; historische Stichtagsabfragen ändern sich durch neue Eigentumsdaten nicht.


## BASE-02 | Rollen, Freigaben und Stellvertretung

**Bezug zum ursprünglichen Katalog:** Abschnitt 1 / 11 / 16.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Einstellungen → Benutzer & Rechte → Rollenmatrix

**Bedienablauf:**

1. Vorhandene Benutzerrolle auswählen, Funktionen und Objektbereiche zuweisen, zeitliche Gültigkeit definieren, Vorschau als Benutzer ausführen und Freigabe speichern.

**Aufbau des Arbeitsbereichs:** Matrix mit Lesen, Erstellen, Ändern, Freigeben, Exportieren; eigene Register für Objektzugriff, sensible Felder, Delegationen und Zahlungsgrenzen. Erklärung bei gesperrter Aktion.

**Praxisbeispiel:** Eine Vertretung darf Schäden im Haus A bearbeiten, aber nicht die Bankdaten ändern. Der Zahlungsfreigeber sieht den konkreten Betrag und Empfänger, nicht bloß einen Freigabebutton.

**Wichtige Prüfungen und Grenzen:** Verstecken eines Menüs ersetzt keine serverseitige Autorisierung; abgelaufene Rollen auch aus Suche und Downloads ausschließen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

Erweitere die bestehende Authentifizierung statt sie zu duplizieren. Rollen als konfigurierbare Berechtigungsvorlagen: Mandantenadmin, Geschäftsführung, Hausverwalter, Assistenz, Buchhalter, Techniker, Rechts-/Compliance-Rolle, Auditor/Steuerberater, Eigentümer, Mieter, Dienstleister, Hausbetreuer, optional Beirat/Vertreter. Autorisierung serverseitig je Aktion, Mandant, Objekt, Buchungskreis, Dokument, Feld und Zeitintervall; standardmäßig deny. Ein Administrator ist nicht automatisch Zahlungsfreigeber. Externe Personen erhalten nur die zu ihrer Rolle und zum Zeitraum passenden Daten; bei Rollenwechsel oder Mandatsende Zugriffe zeitnah entziehen.

Erforderlich: MFA (insbesondere interne privilegierte Rollen und Zahlungsfreigaben), sichere Sessionverwaltung, Logout/Token-Revocation, optionale SSO-Anbindung, Rate Limiting, Einladung mit begrenzter Gültigkeit, Identitätsprüfung für Portalverknüpfung, Delegation mit Ablaufdatum, Rechteprüfung bei Suche/Exports/Downloads/Benachrichtigungen/Background Jobs/KI-Retrieval. Audit für sensible Lesezugriffe nach Datenschutzkonzept und alle relevanten Änderungen. Break-glass nur begründet, zeitlich beschränkt, protokolliert und nachkontrolliert; Support hat standardmäßig keinen pauschalen Kundendatenzugriff.


**Freigabematrix:** Auftrag/Angebot, Budget, Rechnung, Zahlung, Bankdatenwechsel, Abrechnung, Beschlussbekanntgabe, Rechtsmitteilung, Kautionsrückzahlung, Stammdaten mit finanzieller Wirkung, AI-Aktion. Schwellenwert und Gültigkeit pro Rechtsträger, Objekt, Währung, Handlung und Rolle. Ersteller darf bei erforderlichem Vier-Augen-Prinzip nicht selbst final genehmigen. Jede Genehmigung bindet Betrag, Version und Empfänger; wesentliche Änderung invalidiert die alte Genehmigung.


**Abnahme BASE-02:** Direktaufruf, erratene IDs, Batch-Export, Suche, Datei-URL, Webhook und Hintergrundjob dürfen Mandanten- oder Objektgrenzen nicht umgehen. Abgelaufene Vollmacht, ehemaliger Mieter, Dienstleister eines anderen Auftrags und Selbstfreigabe werden zuverlässig abgewiesen.


## BASE-03 | Ereignisse, Status und Audit

**Bezug zum ursprünglichen Katalog:** Abschnitt 1 / 11 / 16.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Einstellungen → System → Ereignis- und Vorgangsprotokoll

**Bedienablauf:**

1. Nach Vorgangsnummer suchen, zeitlich sortierte Ereignisse mit Quelle und Folgeaktionen öffnen, Fehlerdetails prüfen, zulässigen Retry oder manuelle Klärung auslösen.

**Aufbau des Arbeitsbereichs:** Zeitachse mit Ereignis-ID, Auslöser, Folgeaktion, Ergebnis und Korrelations-ID; Status Wartet, Erfolgreich, Fehler, Manuell geklärt; Retry nur bei sicherer Idempotenz.

**Praxisbeispiel:** Der Bankimport wird nach einer Unterbrechung erneut ausgeführt. Die Ereignisübersicht zeigt, dass der Zahlungseingang schon zugeordnet wurde; es entsteht keine zweite Zahlung.

**Wichtige Prüfungen und Grenzen:** Keine Löschung von Auditdaten durch normale Benutzer; keine Geheimnisse im Protokoll.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

Definiere ein zentrales Ereignismodell mit `eventId`, Typ, Schema-Version, Tenant, Objekt/Entität, Actor, Correlation-ID, Causation-ID, Zeitpunkt, idempotencyKey und minimalem Payload. Bestehenden Eventbus/Queue nutzen; andernfalls transaktionale Outbox und zuverlässige Worker. Ereignisse (logische Namen): `PropertyOnboarded`, `OwnershipChanged`, `LeaseActivated`, `LeaseEnded`, `ChargePosted`, `BankTransactionImported`, `PaymentAllocated`, `InvoiceReceived`, `InvoiceApproved`, `PaymentConfirmed`, `CaseCreated`, `OrderAccepted`, `WorkCompleted`, `InspectionDue`, `DefectDetected`, `ClaimSettled`, `ResolutionPublished`, `RuleVersionApproved`, `ContractExpiring`, `BudgetExceeded`, `DocumentVerified`. Producer und Consumer dokumentieren. Jede Nachricht darf erneut geliefert werden, ohne zweite Buchung oder Aufgabe zu erzeugen. Optimistische Versionsprüfung für gleichzeitige Bearbeitung, Transaktionen bei gekoppelten finanziellen Änderungen.

Audit-Einträge: Mandant, Akteur (Benutzer/System/Agent), delegierende Identität, Aktion, Objekt/ID, Zeitpunkt, Feldänderungen soweit datenschutzrechtlich zulässig, Grund, Quelle, Freigabe, Korrelations-ID; manipulationsgeschützter Append-only-Mechanismus und kontrollierte Retention. Keine Passwörter, Tokens oder ungekürzten Bankdaten in Logs. Fachliche Korrektur als neuer Eintrag mit Bezug zum Original.


**Abnahme BASE-03:** Zwei gleichzeitige Freigaben oder doppelte Eventzustellung erzeugen exakt eine fachliche Wirkung. Bei Worker-Absturz wird der Prozess nachvollziehbar wiederaufgenommen; fehlgeschlagene Aktionen sind sichtbar, erneut ausführbar und erzeugen keine Endlosschleifen.


## BASE-04 | Navigation und gemeinsame Bedienung

**Bezug zum ursprünglichen Katalog:** Abschnitt 1 / 11 / 16.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Hauptmenü → Arbeitsbereich → Objektkontext

**Bedienablauf:**

1. Objekt aus Schnellwahl öffnen.
2. Tab wechseln, Filter setzen, Ansicht speichern, Datensatz in Seitenpanel ansehen und zurück zur gefilterten Liste navigieren.

**Aufbau des Arbeitsbereichs:** Einheitliche Kopfleiste mit Objekt, Rolle und Suche; feste Aktionsleiste, verständliche Statuschips, Tabellen mit Spaltenwahl, Massenaktionen mit Vorschau, mobile Karten.

**Praxisbeispiel:** Ein Mitarbeiter öffnet aus einer Rechnung den Auftrag, von dort den Schaden, ohne die aktuelle Liste oder Filter zu verlieren.

**Wichtige Prüfungen und Grenzen:** Gefährliche Aktionen nicht als unscheinbare Schnellaktion; mobile Bedienung mit Tastaturzugänglichkeit und klaren Fehlermeldungen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

Erweitere das vorhandene Designsystem und Layout. Keine zweite UI-Sprache. Hauptnavigation je Rolle: Arbeitszentrale, Liegenschaften, Einheiten, Kontakte, Kommunikation, Vorgänge, Dokumente, Verträge, Finanzen (Vorschreibung, Buchhaltung, Bank, Rechnungen, Abrechnungen, Rücklagen, Mahnwesen), Technik, Einkauf/Dienstleister, Versicherung, WEG/Recht, Vermietung, Projekte, Portale, Unternehmen, Intelligence, Einstellungen. Mandant-/Objekt-/Buchungskreiskontext klar anzeigen; globale Suche mit Ergebnisarten und Rechtefilter, Breadcrumbs, Rücknavigation, Favoriten, gespeicherte Filter, Spaltenkonfiguration, Massenauswahl, Export nach Recht, Tastatur, ARIA und responsive Tabellen/Formulare. Detailseiten mit konsistenter Kopfzeile, Status, Verantwortlichem, Aktionen, Tabs (Übersicht, Historie, Dokumente, Kommunikation, Vorgänge, Finanzen, Technik soweit passend). Validierungsfehler am Feld, ungespeicherte Änderungen schützen, keine destruktiven Aktionen ohne Bestätigung. Datumsformat TT.MM.JJJJ, EUR de-AT, Eingabe Dezimalkomma, Zeit Europe/Vienna; intern maschinenlesbare Formate. Portal mobile-first, keine Verpflichtung eine App zu installieren.


**Abnahme BASE-04:** Ein Mitarbeiter wechselt aus einem Ticket in die Objektakte, von dort zur Rechnung und zurück ohne Kontextverlust. Rechte, Filter und Fehlerzustände sind konsistent. Mobile Browser und Tastaturnavigation funktionieren, kein sichtbarer Dummy-Button.


## BASE-05 | Import, Export, Suche und Dateien

**Bezug zum ursprünglichen Katalog:** Abschnitt 1 / 11 / 16.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Werkzeuge → Datenimport / Suche

**Bedienablauf:**

1. Datei auswählen, Spaltenzuordnung bestätigen, Vorschau und Fehlerbericht ansehen, Testimport ausführen, Daten freigeben und Ergebnis prüfen.

**Aufbau des Arbeitsbereichs:** Import-Assistent mit fünf Schritten, Download fehlerhafter Zeilen, Dublettenliste; Suchtreffer nach Objekt, Kontakt, Vertrag, Vorgang und Dokument gruppieren.

**Praxisbeispiel:** Eine Excel-Liste mit 120 Wohnungen enthält drei unbekannte Eigentümer und eine doppelte Topnummer. Die Fehler werden vor Übernahme sichtbar; bereits valide Daten bleiben erhalten.

**Wichtige Prüfungen und Grenzen:** Kein stilles Überschreiben, kein Export fremder Objekte, Dateityp und Schadsoftware prüfen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

Gemeinsame Importpipeline: Datei → Quarantäne/Scan → Mapping → Vorschau → Validierung → Dubletten-/Konfliktliste → Freigabe → transaktionale Batches → Ergebnisbericht. CSV/XLSX/PDF nach fachlichem Bedarf, Encoding und Dezimalformat, stabile externe IDs, wiederholbarer Import, Herkunft je Feld. Keine stillen Überschreibungen; Fehler je Zeile mit Korrekturweg. Export mit Datenstand, Filter, Format, Dateigröße, Rechte und gegebenenfalls Ablauf-Link; gesamter Mandantenexport strukturiert inkl. Dateien/Checksummen/Beziehungsmanifest und Datenwörterbuch.

Dateiverarbeitung: zufällige Storage-Keys, MIME-/Magic-Byte-Prüfung, Größenbegrenzung, Malware-Scan, Quarantäne, verschlüsselte Ablage, temporäre autorisierte Downloads, keine öffentlichen Buckets; OCR asynchron und idempotent. Volltext-/semantische Suche mit Mandant- und ACL-Filter vor Retrieval und vor Ausgabe; Löschungen und Berechtigungsänderungen zeitnah synchronisieren. Keine Datenlecks über Vorschau, Trefferanzahl, Cache oder Dateinamen. PDF/Office-Viewer sicher sandboxen; CSV-Formelinjektion verhindern.


**Abnahme BASE-05:** Doppelt importierte identische Zeilen führen nicht zu Duplikaten; ungültige Zeilen sind nachvollziehbar. Schädliche Datei wird isoliert. Ein Benutzer ohne Dokumentrecht findet weder Inhalt noch Metadaten im Suchindex oder Export.


## BASE-06 | Konfiguration und Rechtsregel-Engine

**Bezug zum ursprünglichen Katalog:** Abschnitt 1 / 11 / 16.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Einstellungen → Fachregeln → Versionen

**Bedienablauf:**

1. Regeltyp auswählen, Geltungsbereich, Quelle, Gültigkeit, Parameter und Ausnahmen erfassen, Referenzfälle simulieren, Fachfreigabe einholen und zeitgesteuert aktivieren.

**Aufbau des Arbeitsbereichs:** Versionsvergleich alt/neu, Testfälle mit erwarteten Ergebnissen, betroffene Objekte, Freigabestatus und Sperre bei fehlender Rechtsklassifikation.

**Praxisbeispiel:** Eine neue Wertsicherungsregel wird zunächst gegen historische und zukünftige Vertragsbeispiele getestet. Alte Abrechnungen bleiben mit der damals gültigen Version nachvollziehbar.

**Wichtige Prüfungen und Grenzen:** Regel nicht rückwirkend überschreiben; KI darf nur Entwürfe liefern, verbindliche Logik wird fachlich bestätigt.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

Versionierte Regelpakete mit Rechtsraum, Rechtsregime, Quelle, effectiveFrom/effectiveTo, Status Entwurf/geprüft/freigegeben/außer Kraft, Eingabeschema, deterministische Funktion, Rundung, Beispieltests, Prüfer, Veröffentlichungszeitpunkt. Trenne gesetzliche, vertragliche, beschlussbasierte und organisatorische Regeln; Priorität nicht pauschal annehmen, sondern fachlich definieren. Konflikte und fehlende Klassifikation liefern `REVIEW_REQUIRED` mit Gründen. Simulation gegen Bestandsdaten vor Veröffentlichung; neue Versionen ändern historische Berechnungssnapshots nicht. Keine automatische Veröffentlichung von durch KI vorgeschlagenen Regeln. Fristen aus auslösendem Ereignis, Jurisdiktion und geprüfter Fristenlogik ableiten (Kalender-/Werktage, Zustellart, Wochenende/Feiertag je Rechtsgrundlage; keine universelle Verschiebung). Regel-IDs in Abrechnung, Beschluss, Mahnfall, Indexierung und Pflichten speichern.


**Abnahme BASE-06:** Zwei Perioden mit unterschiedlichen Regelversionen reproduzierbar berechnen; fehlende oder widersprüchliche Rechtsklassifikation blockiert verbindliche Ausgabe und erzeugt Prüfaufgabe. Rückwirkende Regelkorrektur ergibt einen expliziten Korrekturprozess, keine heimliche Änderung.

# 03 / Operative Hausverwaltung und CRM


## OPS-01 | Arbeitszentrale und Morgenbriefing

**Bezug zum ursprünglichen Katalog:** Abschnitt 3.1.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Start → Mein Tag / Team / Portfolio

**Bedienablauf:**

1. Morgens Briefing öffnen, Dringlichkeit und Fälligkeit prüfen, auf eine Kennzahl klicken, Vorgang übernehmen oder delegieren, Wiedervorlage mit Grund setzen.

**Aufbau des Arbeitsbereichs:** Oben Objektfilter und Datum; Kennzahlenkarten mit Stichtag, darunter Heute, Wartet auf Dritte, Kritische Fristen, Freigaben und Kalender. Widgets per Rolle konfigurierbar.

**Praxisbeispiel:** Ein Installateur hat einen dringenden Auftrag noch nicht angenommen. Der Verwalter öffnet aus der Warnung direkt die Auftragsakte und ruft eine Ersatzfirma an.

**Wichtige Prüfungen und Grenzen:** Quittieren darf Pflicht oder SLA nicht beseitigen; Summen müssen auf dieselbe gefilterte Grundgesamtheit führen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Zweck/Nutzen:** Ein Mitarbeiter erkennt ohne Nachfragen, was heute zu erledigen ist; Führungskräfte sehen Engpässe, Vertretungen und Risiken.

**Eingaben/Daten:** Benutzer, Rolle, Objektzuordnung, Widget-Konfiguration, gespeicherte Filter, Aufgabenfälligkeit, Priorität, SLA, Kalendertermine, offene Beträge, Prüfstatus, Verantwortliche, Abwesenheit; Zeitzone und Sichtbarkeitsregeln. Widgets: neue/unbeantwortete E-Mails, offene Schäden, Notfälle, Reparaturen, Rechnungsfreigaben, fällige/überfällige Zahlungen, Rückstände, Wartungen, Verträge, Beschluss- und Rechtsfristen, Versammlungen, Kontostände und Rücklagen, neue Dokumente und persönliche Aufgaben. Jede Zahl hat Definition, Stichtag, Filter und Drill-down.

**UI/Aktionen:** Tages-/Wochen-/Monatskalender, Listen/Kanban, konfigurierbare Widgets, persönliche und Teamübersicht, Objektfavoriten, globale Suche, Schnellaktionen für Kontakt, Ticket, Auftrag, Notiz, Termin und Beleg; Drag-and-drop nur mit servervalidierter Statusänderung; Kalenderabgleich über Adapter mit deduplizierter Synchronisation. Private Termine als belegt ohne unzulässige Details.

**Workflow:** Ereignisse aus Modulen aktualisieren Kennzahlen; gespeicherte Ansichten je Rolle. Priorität aus expliziten Regeln (Gefahr, rechtliche Frist, SLA, Abhängigkeiten, Betrag); Nutzer kann begründet übersteuern. Morgenbriefing zeigt offene kritische Fälle, Ursachen, konkrete Links und vorgeschlagene Aktionen, nicht generierte Fantasiezahlen. Meldungen können quittiert, delegiert, zeitweise zurückgestellt und bei Fristüberschreitung erneut angezeigt werden.

**Verknüpfungen:** OPS-04/05, FIN-01–12, TEC-02–05, LEG-02–05, HR, INT-12/20/21. Keine eigenen Schattenaufgaben.

**Abnahme:** Test mit zwei Mitarbeitern, Abwesenheit, drei überfälligen Vorgängen und gesperrtem Objekt. Widgetzahlen stimmen mit Detailfiltern; Vertreter sieht nur freigegebene Aufgaben; fällige Frist wird bei Statuswechsel aktualisiert; kein fremder Kontostand in Dashboard, Cache oder Export.


## OPS-02 | Digitale Liegenschafts- und Wohnungsakte

**Bezug zum ursprünglichen Katalog:** Abschnitt 3.2 / 3.3.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Immobilien → Liegenschaften → Objekt → Einheiten

**Bedienablauf:**

1. Objektstamm erfassen oder importieren.
2. Gebäude, Stiegen, Geschosse und Einheiten hinzufügen.
3. Flächen, Nutzwerte und Anteile aus Quelle erfassen.
4. Personen über zeitliche Rollen zuweisen.
5. Objektcheck abschließen.

**Aufbau des Arbeitsbereichs:** Objektübersicht mit Kennzahlen und Baum; Register Übersicht, Eigentümer, Mieter, Finanzen, Technik, Verträge, Dokumente, Vorgänge, Historie. Einheitendetail: Top, Grundriss, Ausstattung, Kaution, Zähler, Schlüssel, Zahlungen, Übergaben, Schäden. Karte und Vollständigkeitscheck optional.

**Praxisbeispiel:** Top 08 hat Wohnung, Keller und Parkplatz; ein Eigentümerwechsel am 1. Juli erzeugt eine neue zeitliche Relation statt den Altbesitzer zu überschreiben. Die Wohnungszeitachse zeigt frühere Schäden, Renovierung und Mieterwechsel.

**Wichtige Prüfungen und Grenzen:** Nicht jede Fläche ist Verteilungsfläche. Bei fehlender Nutzwertquelle als ungeprüft anzeigen; keine ungeprüften Rückwirkungen auf Forderungen und Portalrechte.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Zweck:** Eine führende Objektakte für technische, kaufmännische und rechtliche Daten.

**Datenmodell:** Liegenschaft mit interner Nummer, Name, Adresse (Straße, Hausnummer, PLZ, Ort, Land), Koordinaten optional, Grundstücke/KG/EZ/Gst-Nr., Baujahr, Sanierungsdaten, Art/Nutzung, Verwaltungsbeginn/-ende, Verwaltungsmandat, Eigentümer/Rechtsträger, Rechtsregime, zuständiger Verwalter/Buchhalter/Techniker/Vertreter, Hausbetreuer, Notfallkontakte, Konten, Versicherungen, Verteilungsschlüssel, Energieausweis, Flächenquellen, Pläne und Fotos. Struktur Liegenschaft → Gebäude → Stiege → Geschoss → Raum/Einheit bzw. Allgemeinfläche; Außenanlagen, Stellplätze, Garagen, Keller, technische Standorte. Erlaube Querverbindungen (z. B. zentrale Heizung versorgt mehrere Häuser). Einheiten: Topnummer, Art (Wohnung, Gewerbe, Garage, Lager etc.), Adresse/Stock, Fläche mit Flächenart/Quelle/Gültigkeit, Zimmer, Nutzwert, Miteigentumsanteil, Zuordnung Keller/Stellplatz, Status, Ausstattung, Inventar, Zähler, Schlüssel, Grundriss, Fotos, Energiekennzahlen. Eigentümer und Mieter nicht als überschreibbare Textfelder, sondern zeitlich gültige Beziehungsdatensätze mit Rolle, Anteil, Vertragsbezug und Zustellberechtigung.

**UI:** Baum- und Listenansicht, Kartenansicht mit geokodierten Adressen bei verfügbarer Integration, Objekt- und Einheitendetails, Kennzahlen, Filter nach Status/Rechtsregime/Zuständigkeit, Historie und Dokumente. Konfigurierbare zusätzliche Felder mit Typ/Validierung/Recht; keine finanziellen Regeln über unkontrollierte Freitextfelder. Fotos/360° optional mit sicherer Anzeige. Änderungsdialog für Eigentumswechsel, Zusammenlegung/Aufteilung und Mandatswechsel: Stichtag, betroffene Einheiten, Mapping, Auswirkungen auf Vorschreibung, Dokumentrechte, Verträge und offene Posten; Freigabe und historischer Snapshot.

**Logik:** Leerstand aus zeitlichen Nutzungsverhältnissen und explizitem Status ableiten, nicht aus fehlender E-Mail. Flächensummen und Anteilssummen prüfen, aber zulässige Teilgruppen berücksichtigen. Liegenschaftskennzahlen aus Quelle berechnen; Datensätze bei Mandatsende archivieren und Rechte entziehen. Historie aus fachlichen Ereignissen und belegten Stammdaten, getrennt von technischem Audit. Vollständigkeitscheck nach Rechtsregime und Gebäudeart. Alle Dokumente und Vorgänge referenzieren stabile IDs. Keine automatischen rückwirkenden Änderungen an Abrechnung oder Forderung.

**Verknüpfungen:** Alle Fachmodule; Objekt- und Einheit-ID als zentrale Dimension, Finanzbezug zusätzlich Buchungskreis. INT-01/02/14/15/21/24.

**Abnahme:** Zwei Gebäude mit gemeinsamer Anlage, Wohnung mit Garage, mehrere Miteigentümer und Mieterwechsel am Stichtag; alte Vorschreibungen und Portalrechte unverändert korrekt. Flächenkonflikt führt zu Prüffall; Teilung erfordert dokumentiertes Mapping und aktualisiert nur zukünftige Regeln.


## OPS-03 | CRM und Beziehungsnetz

**Bezug zum ursprünglichen Katalog:** Abschnitt 3.4.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** CRM → Kontakte → Kontaktakte

**Bedienablauf:**

1. Person oder Firma suchen, Dubletten prüfen, neue Rolle mit Objekt und Gültigkeit hinzufügen, bevorzugten Kanal und Vertretung erfassen, bei Bedarf Serienkontaktgruppe erstellen.

**Aufbau des Arbeitsbereichs:** Kontaktliste mit Rollentags; Personenkarte mit Adressen, Ansprechpartnern, Verträgen, Objekten, Vorgängen und Kommunikation; Beziehungsgraph plus barrierefreie Tabelle.

**Praxisbeispiel:** Eine Person ist Eigentümerin von zwei Tops und Mieterin in einer anderen Liegenschaft. Ein Datensatz, drei Beziehungen und jeweils getrennte Auskunftsrechte.

**Wichtige Prüfungen und Grenzen:** Keine Mehrfachanlage je Rolle, keine automatische Fusion nur nach Namen; sensible Notizen und Bankdaten separat schützen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Bestehende Person/Firma/Kontakt-Entitäten erweitern. Person/Organisation mit Name, Anrede optional, Firmenbuch-/UID-/Gewerbedaten soweit erforderlich, mehrere Kontaktkanäle/Adressen mit Zweck und Gültigkeit, Sprache, bevorzugter Kanal, Kommunikationspräferenzen, Rechnungsdaten, verifizierte Bankverbindung mit Zugriffsschutz, Vertretung/Vollmacht inkl. Geltungsbereich und Zeitraum, Dokumente, Tags, Status. Rollen über Relation zu Objekt, Einheit, Rechtsträger, Vertrag oder Auftrag: Eigentümer, Eigentümerpartner, Mieter, Mitbewohner, Interessent, Beirat, Vertreter, Anwalt, Notar, Bank, Versicherung, Makler, Handwerker, Behörden, Versorger, Steuerberater, Reinigung, Hausbetreuung, Bauträger, Sachverständiger.

**UI/Aktionen:** Kontaktliste, Suche, Firmen-/Ansprechpartnerhierarchie, Kontaktakte mit Rollen/Zeitachse/Kommunikation/Vorgängen/Verträgen/Dokumenten, Serienkommunikation mit Empfängervorschau, Dublettenvergleich, Zusammenführung nach Freigabe, reversible Alias-/Referenzhistorie, Im-/Export, DSGVO-Auskunfts-/Berichtigungs-/Löschantrag. Beziehungsansicht (Graph oder zugängliche Tabelle) mit Kantenart, Anteil, Stichtag und Quelle. Kontakte nicht wegen mehreren Rollen duplizieren. Ein Portal-Login ist nicht identisch mit Personendatensatz; sichere Verknüpfung.

**Logik:** Dubletten anhand normalisierter E-Mail/Telefon/Firmendaten als Vorschlag; keine automatische Fusion nur aufgrund gleicher Namen. Vollmacht widerrufbar, Empfängerkreis und Sichtrechte aus Rolle und Gültigkeit berechnen. Einwilligungen getrennt nach Zweck; notwendige Vertragskommunikation nicht fälschlich von Marketing-Einwilligung abhängig machen. Änderungen an Zahlungsdaten aus gesondertem Workflow FIN-04. Löschantrag prüft Aufbewahrungspflichten und Legal Hold; Einschränkung/Anonymisierung soweit zulässig.

**Nutzen/Links:** Einmalige Datenpflege; OPS-02/04/05/07, LEG-01/02, FIN-01/04/11, PORT-01–03, SUP-01, INT-07/19. Vertrauliche interne Notizen nie ungefiltert im Portal.

**Abnahme:** Eine Person besitzt zwei Einheiten, mietet eine dritte, vertritt zeitweise einen Eigentümer; Rollen getrennt, alle berechtigten Zuordnungen sichtbar, abgelaufene Vollmacht wirkungslos. Zusammenführung behält Forderungs- und Dokumentreferenzen; DSGVO-Export liefert nur berechtigte Daten.


## OPS-04 | Omnichannel-Kommunikation

**Bezug zum ursprünglichen Katalog:** Abschnitt 3.5.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Kommunikation → Team-Posteingang

**Bedienablauf:**

1. Nachricht auswählen, Zuordnungsvorschlag kontrollieren, vorhandenen Vorgang öffnen oder erstellen, internen Kommentar hinzufügen, Antwortentwurf prüfen und senden.
2. auf Lösung warten.

**Aufbau des Arbeitsbereichs:** Drei Spalten: Posteingang, Thread mit Anhängen, Kontextpanel mit Objekt, Person, offenen Tickets und Textbausteinen. Filter Neu, Mir zugewiesen, Wartet, Überfällig, Gelöst.

**Praxisbeispiel:** Mieter mailt wegen Lift und ruft später an. Der zweite Kontakt erscheint im gleichen Vorgang, der Mitarbeiter sieht die bisherige Zusage und sendet Status ohne Doppelbearbeitung.

**Wichtige Prüfungen und Grenzen:** Beantwortet ist nicht gelöst. Bei unklarer Identität keine privaten Auskünfte; fehlgeschlagener Versand bleibt offen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Kanal, providerMessageId, Thread-ID, InReplyTo, Absender/Empfänger/CC/BCC, Zeit, Betreff, Nachricht, Anhänge, Zustell-/Fehlerstatus, Objekt/Einheit/Kontakt/Vorgang, Vertraulichkeit, interne Notiz, Bearbeiter, SLA, Wiedervorlage, Einwilligungs-/Rechtsgrundlage soweit notwendig. Gemeinsame Postfächer, Microsoft 365/Outlook, Exchange, Google Workspace, Telefon/VoIP, Portal, SMS, Push, WhatsApp Business nur via zulässiger Provider-Integration, Brief/Serienbrief mit Zustellnachweis.

**UI:** Gemeinsamer Posteingang mit Teamzuweisung, Filtern, Threads, Entwürfen, Textbausteinen, Signatur, Empfängervorschau, internen Kommentaren, Status `neu/zugewiesen/in Bearbeitung/wartet intern/wartet extern/beantwortet/gelöst/archiviert`. E-Mail-Versand, interne Nachricht und rechtliche Zustellung als unterschiedliche Aktionen. Telefonnotiz, Rückruf, Kalender, Übersetzung mit Kennzeichnung. Stapelversand mit getrennten Empfängern; nie Eigentümeradressen ungewollt offenlegen.

**Ablauf:** Inbound per webhook/polling → Authentizität und Dedupe → Anhänge sicher ablegen → Kontakt-/Objektzuordnung anhand bekannter IDs/Adressen/Referenzen → bei Mehrdeutigkeit Prüfliste → existierenden Vorgang finden oder neues Ticket vorschlagen → Empfang bestätigen, sofern passend → SLA/Frist und Bearbeiter → Antwortentwurf/Freigabe → Provider-Versand via Outbox → Zustellstatus/Retry/Fehlermeldung → Lösung und Abschluss getrennt bewerten. Keine doppelte Bearbeitung durch Claim/Optimistic Lock. Provider-Token sicher speichern; Sync-Cursor, Backfill, Rate Limits, Retry und Abgleich.

**KI:** Zusammenfassung mit Originalreferenzen, Klassifikation, Dringlichkeitsvorschlag, Übersetzung, Antwortentwurf, fehlende Angaben, Aufgaben-/Anhängeextraktion; Prompt-Injection aus E-Mails ignorieren. Nicht eigenmächtig sensible Rechts- oder Zahlungsinformationen versenden. Mehrere Anfragen desselben Themas gruppieren, ohne unterschiedliche Personenberechtigungen zu vermischen.

**Verknüpfungen:** OPS-03/05/06, TEC-04/05, SUP-03, LEG-02/04, Portale, INT-06/17/19. Nutzen: keine verlorenen Anliegen, transparente Bearbeitung und Vertretung.

**Abnahme:** Doppelte Webhook-Zustellung erzeugt eine Nachricht; zwei Mitarbeiter können nicht unbemerkt parallel antworten; unklarer Absender landet in Prüfung; Versandfehler erzeugt sichtbaren Retry; interne Notiz erscheint nie im Portal; eine beantwortete aber nicht behobene Schadensmeldung bleibt offen.


## OPS-05 | Aufgaben, Tickets und Vorgänge

**Bezug zum ursprünglichen Katalog:** Abschnitt 3.6.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Vorgänge → Liste / Kanban → Neuer Vorgang

**Bedienablauf:**

1. Objekt, Einheit, Anliegen, Melder, Kategorie, Priorität und Verantwortlichen wählen.
2. Checkliste anwenden.
3. Frist und Abhängigkeiten setzen.
4. Aufträge und Nachweise verknüpfen.
5. Abschluss prüfen.

**Aufbau des Arbeitsbereichs:** Spalten Neu, In Bearbeitung, Wartet intern, Wartet extern, Nachkontrolle, Gelöst; Detail mit Aktivitäten, Aufwand, Kosten, Unteraufgaben und Kundenstatus.

**Praxisbeispiel:** Ein Wasserschaden bleibt trotz erledigtem Installateurauftrag offen, bis Trocknung, Rechnung, Versicherungsrest und Nachkontrolle abgeschlossen sind.

**Wichtige Prüfungen und Grenzen:** Status darf Pflichtschritte nicht umgehen; Wiedereröffnung protokollieren und Wiedervorlage neu berechnen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Vorgangsnummer, Kategorie/Unterkategorie, Titel, Beschreibung, Eingangskanal, Objekt/Einheit/Anlage/Kontakt/Vertrag, Verantwortlicher/Team/Vertreter, Priorität/Gefahr, Status, SLA, Fälligkeitsdatum, Wartegrund, Wiedervorlage, Checklisten, Teilaufgaben, Abhängigkeiten, Zeitbuchungen, Kosten, Anhänge, externe Sichtbarkeit, Freigaben, Abschlussgrund/Beleg. Aufgaben dürfen mehrere Referenzen besitzen, aber eindeutigen Verantwortungs- und Mandatskontext.

**UI:** Inbox, Liste, Kanban, Kalender, Vorgangsakte mit Timeline, Kommentare, Zeit, Kosten, Aufträge, Versicherungen, Rechnungen und Dokumente. Wiederkehrende Aufgaben mit Intervall, nächster Fälligkeit und Zeitzone; Ausnahmen/Feiertage gemäß Regel. Bulk-Aktionen mit Recht/Statusvalidierung pro Datensatz.

**Statusmaschine:** `NEW → TRIAGED → IN_PROGRESS → WAITING_INTERNAL/WAITING_EXTERNAL → RESOLVED → CLOSED`; `CANCELLED`, `REOPENED`; Wartezustand pausiert SLA nur, wenn vereinbarte Regel dies zulässt. Abschluss nur wenn erforderliche Teilaufgaben, Nachweise, ggf. Rechnungen/Versicherungsleistungen erledigt oder als offene Folgepflicht verknüpft und begründet freigegeben sind. Verantwortlicher Wechsel protokollieren; Eskalation an Vertreter/Vorgesetzten. Keine Endlosschleifen; Termine aus Workflow bleiben nachvollziehbar.

**Beispiel:** Wasserschaden → Gefahrprüfung → technische Zuständigkeit → Auftrag nach Freigabe → Termin → Versicherung → Leistungsnachweis → Rechnung → Buchung/Zahlung → Erstattung → Abschluss/Nachkontrolle. Automatisches Stau-Monitoring erkennt fehlende Annahme, überfälligen Termin, fehlendes Dokument oder Zahlung. Statusupdates an Kunden nur relevante, freigegebene Informationen.

**Verknüpfungen:** Alle Fachmodule, insbesondere OPS-04, TEC-04, SUP-02/03/04, FIN-05, LEG-05, HR-Zeit, INT-25.

**Abnahme:** Vorgang mit Teilaufgaben und Wartestatus kann nicht unbegründet geschlossen werden; Wiedereröffnung bewahrt Historie; zwei Ereignisse lösen keine doppelten Aufgaben aus; SLA-Eskalation bei überfälligem Handwerker; Terminänderung aktualisiert Kalender und Portal.


## OPS-06 | Dokumentenmanagement

**Bezug zum ursprünglichen Katalog:** Abschnitt 3.7.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Dokumente → Eingang / Suche → Dokumentakte

**Bedienablauf:**

1. Datei hochladen oder aus Mail übernehmen.
2. OCR-Vorschlag und Metadaten prüfen.
3. Dokumenttyp, Objekt, Einheit, Vertrag und Sichtbarkeit zuweisen.
4. Version freigeben.

**Aufbau des Arbeitsbereichs:** Geteilte Ansicht Original-PDF und erkannte Felder; Filter Typ, Zeitraum, Objekt, Vertraulichkeit, Version; Vorlageneditor, Freigabelinks und Archiv.

**Praxisbeispiel:** Ein Prüfbericht wird mit Liftanlage, Wartungsauftrag und Compliance-Nachweis verknüpft, ohne drei Kopien anzulegen. Suche nach Gewährleistung zeigt Fundstellen.

**Wichtige Prüfungen und Grenzen:** Vertrauliche Belege nicht automatisch im Portal publizieren; Löschung unterliegt Aufbewahrung und Legal Hold.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Dokument-ID, Typ, Dateiversion/Hash, Originalname, MIME, Größe, Autor/Quelle, Erstell-/Eingangsdatum, Gültigkeit, Objekt/Einheit/Person/Vertrag/Vorgang/Rechnung, OCR-Text, Freigabestatus, Vertraulichkeit, Aufbewahrungsregel, Legal Hold, Signatur-/Zustellnachweis, Versionen. Typen: Verwaltung/Miet-/Kaufverträge, Grundbuch, Nutzwertgutachten, Pläne, Energieausweis, Polizzen, Rechnungen/Angebote/Kontoauszüge, Beschlüsse, Protokolle, Wartungs-/Prüfberichte, Korrespondenz, Fotos, Übergabe, Gerichtsunterlagen.

**Funktionen:** Mehrfachzuordnung ohne Dateikopie, Upload/Massenimport, sicherer Viewer, OCR, Volltext-/semantische Suche, Versionierung, Metadatenkorrektur, Dokumentenfreigabe, Retention, Vorlagen mit erlaubten Platzhaltern, PDF-Erzeugung, Serienbriefe, Signaturadapter (Signaturart und rechtliche Eignung prüfen), Hashprüfung, kontrollierte Freigabelinks mit Ablauf und Widerruf, Export, elektronische Archivierung, eindeutige Namenskonvention und Dublettenvorschlag. Vorlagen versionieren; generiertes Dokument als unveränderlicher Snapshot mit Eingabedaten und Vorlageversion. Änderungen an Vorlage ändern keine versandten Dokumente.

**Workflow:** Upload → Scan → Klassifizierung/Extraktion → Zuordnungsvorschlag → Prüfung → Freigabe → Index → Archiv; Signatur/Versand separat mit Nachweis und Fehlerstatus. Suchantwort mit Textstelle, Dokumentversion, Zugriffsrecht und Unsicherheit, keine erfundenen Inhalte. Versionswechsel nur bewusst; rechtlich relevante Originale erhalten.

**Verknüpfungen:** sämtliche Module, BASE-05, INT-15/19/21. Nutzen: Beweissicherheit, Suche, weniger Mehrfachablagen.

**Abnahme:** Datei einer Rechnung ist im Auftrag und Objekt sichtbar, bleibt ein Original; neue Version ändert signierte alte Version nicht; abgelaufener Link verweigert Zugriff; OCR-Fehler korrigierbar; Portal-/Suchrechte gelten auch für KI und direkte Downloads.


## OPS-07 | Verträge und Verlängerungen

**Bezug zum ursprünglichen Katalog:** Abschnitt 3.8.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Verträge → Vertragsregister → Neuer Vertrag

**Bedienablauf:**

1. Vertragsart, Parteien, Laufzeit, Kündigungsregel, Preis, Leistungen, Index und Originaldokument erfassen.
2. Klauseln prüfen.
3. Wiedervorlagen und Verantwortliche festlegen.

**Aufbau des Arbeitsbereichs:** Register Übersicht, Leistungen, Preisentwicklung, Fristen, Nachträge, Historie; Ampel für Frist und Vollständigkeit; Vergleich aktuelle/alte Version.

**Praxisbeispiel:** Ein Liftwartungsvertrag läuft in vier Monaten aus. Das System zeigt den letzten Kündigungstermin, Jahreskosten, enthaltene Leistungen und erstellt eine Angebotsanfrage als Entwurf.

**Wichtige Prüfungen und Grenzen:** Unklare Kündigungsklausel zur Prüfung; keine automatische Kündigung oder Preisänderung ohne Freigabe.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Typ, Vertragsnummer, Parteien/Rollen, Objekt/Einheit/Anlage, Leistung, Vertragsbeginn/-ende, Mindestlaufzeit, Kündigungsfrist und -art, Verlängerungsmechanismus, Indexklausel, Preis/Steuer/Intervall, Leistungspositionen, SLA, Sonderklauseln, Anlagen, Garantie/Gewährleistung, Nachträge, Version/Signatur, zuständige Person, Freigabestatus. Vertragstypen: Miete, Verwaltung, Reinigung, Winterdienst, Lift/Heizung/Wartung, Versicherung, Energie, Betreuung, Darlehen, Telekom, Pacht, Gestattung.

**UI/Workflow:** Vertragsliste mit Fristenfilter, Details, Versionen, Klauseln und Kostenverlauf; Entwurf → Prüfung → Freigabe → Signatur → aktiv → Änderung/Kündigung/Ende; Kündigungstermin aus geprüfter Regel berechnen, nicht Ende minus pauschaler Anzahl Tage; Erinnerungsstufen; Kündigungsschreiben als Entwurf; alternativen Vertrag und Leistungsumfang vergleichen; Folgeaufgaben bei Verlängerung/Ende. Vertragsregeln werden erst nach Freigabe aktiviert; vertragliche Preise als zeitlich versionierte Konditionen für Rechnungsprüfung. Digitaler Vergleich markiert geänderte Klauseln mit Fundstellen. Mehrfachleistungsprüfung nach überlappenden Anlagen/Zeiträumen/Leistungsarten; kein automatisches Kündigen.

**Verknüpfungen:** FIN-01/05/09/12, TEC-01/02, SUP-01/02/04, LEG-03, INT-05/08/11/13/23. Nutzen: Fristensicherheit, Kostentransparenz, Nachweis.

**Abnahme:** Verlängerung mit Mindestlaufzeit und abweichender Kündigungsklausel; Warnung rechtzeitig, alter Preis bleibt für frühere Leistungsperioden bestehen. Wartungsvertrag deckt Reparaturposition möglicherweise ab → Prüffall, nicht automatische Ablehnung. Fehlende Klausel führt zu manuellem Prüftermin.

# 04 / Kaufmännische Verwaltung und ERP


## FIN-01 | Mietverwaltung und Wertsicherung

**Bezug zum ursprünglichen Katalog:** Abschnitt 4.1.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Finanzen → Mietverhältnisse → Vertrag / Wertsicherungslauf

**Bedienablauf:**

1. Mietvertrag mit Rechtsregime, Hauptmietzins, Akonti, Steuer, Laufzeit, Kaution und Indexbasis erfassen.
2. Anpassungsstichtag wählen.
3. vertraglichen und zulässigen Betrag prüfen.
4. Schreiben und Sollstellung freigeben.

**Aufbau des Arbeitsbereichs:** Mietzins-Zeitachse, getrennte Komponenten, Vorschau alter/neuer Betrag, Berechnungsdetails und Regelversion; unklare Fälle in Prüfliste.

**Praxisbeispiel:** Ein indexierter Mietvertrag mit Schwellenwert wird für einen Stichtag simuliert. System zeigt Basisindex, relevante Änderung und Begrenzung, anstatt pauschal alle Mieten zu erhöhen.

**Wichtige Prüfungen und Grenzen:** Altverträge, Ausnahmen und unterschiedliche Rechtsregime fachlich klassifizieren; keine Anpassung aus unbestätigtem Index.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Mietvertrag mit Einheit(en), Mieter/Mitmieter, Vermieter/Rechtsträger, Vertragsbeginn/-ende, Befristung/Kündigung, Mietzinsart, Hauptmietzins, BK-/Heizakonto, USt, weitere zulässige Positionen, mietfreie Zeit, Reduktion, Staffeln nur nach geprüfter Zulässigkeit, Kaution/Bürgschaft, Zahlungsintervall/-tag, Indexreihe/Basiswert/Basismonat, Schwelle, Wirksamkeitsregel, Rechtsregime und Begründung (MRG voll/teil/ausgenommen, gegebenenfalls WGG/Gewerbe gesondert), Klauseloriginal, Regelversion. Rechtsstatus `ungeklärt` als eigener Zustand, keine automatische Einordnung allein nach Baujahr.

**UI:** Mietvertragsakte mit Vertragsparteien, Konditionen-Zeitachse, Vorschreibungen, offenen Posten, Kaution, Dokumenten, Fristen, Verlängerung/Kündigung, Leerstand und Ein-/Auszug. Vertragsvorlage nach fachlicher Freigabe; Vertrag kann mehrere Einheiten/Parteien umfassen. Massenübersicht anstehender Befristungen und möglicher Indexierungen.

**Logik:** Vertrag Entwurf → fachliche Prüfung → Freigabe → unterzeichnet → aktiv → beendet/archiviert; Änderungen über datierte Konditionsversion, nie bestehende Forderung heimlich überschreiben. Wertsicherung: Statistik-Austria-Daten über autorisierte Quelle importieren, Reihe/Veröffentlichung/Revision speichern; Klausel und anwendbare Regeln (u. a. MieWeG, einschlägige MRG-Regeln, Übergangsrecht, Ausnahmen) versioniert anwenden. Vertragliche rechnerische Erhöhung gegen gesetzlich zulässige Höhe, Termine und weitere Einschränkungen prüfen. Ausgabe: alte/neue Basis, Werte, Formel, Rundung, Differenz, Wirksamkeitsdatum, Rechts-/Vertragsgrundlage, Warnungen. Nur nach Freigabe neue Kondition erstellen, erforderliche Mitteilung/Zustellung dokumentieren und zukünftige Sollstellung anpassen. Keine automatische Nachforderung ohne geprüfte Grundlage. Widerruf/Korrektur über neue Version und nötige Gutschrift. Indexrevision löst keine automatische rückwirkende Neuberechnung aus.

**Verknüpfungen:** OPS-02/03/06/07, FIN-02/03/06/10/11, LEG-03, RENT-01/02, INT-05/07. Nutzen: sichere Mietzinsentwicklung, Vermeidung falscher Vorschreibungen.

**Abnahme:** Tests für Alt-/Neuvertrag, verschiedene Rechtsregime, Schwelle nicht erreicht, Obergrenze, fehlende Indexreihe, ungeklärte Einstufung, Vertrag beendet, Mitteilungsfrist, Rundung, Korrektur. Erwartete Ergebnisse von österreichischem Fachprüfer freigeben lassen; Wiederholung derselben Anpassung erzeugt keine zweite Erhöhung.


## FIN-02 | Vorschreibungen und Sollstellungen

**Bezug zum ursprünglichen Katalog:** Abschnitt 4.2.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Finanzen → Vorschreibungen → Monatslauf

**Bedienablauf:**

1. Buchungskreis und Periode wählen, aktive Verträge und Beitragsregeln prüfen, Testlauf starten, Abweichungen zum Vormonat öffnen, Freigabe ausführen und Dokumentversand vorbereiten.

**Aufbau des Arbeitsbereichs:** Vorschreibungslauf mit Summen je Kostenart, Fehlerliste, Änderungsdelta, Einzelvorschau, Zahlungsreferenz und QR-Code. Historie mit Storno-/Korrekturkette.

**Praxisbeispiel:** Ein Mieter beginnt während des Monats; System nutzt geprüfte Regel für zeitanteilige Forderung und zeigt Berechnungsweg. Ein zweiter Monatslauf erkennt bereits erzeugte Forderungen.

**Wichtige Prüfungen und Grenzen:** Kein doppelter Sollstellungslauf; gesperrte Perioden nur über zulässige Korrekturbuchungen ändern.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Vorschreibungsplan mit Debitor, Vertrag/Einheit/Eigentumsbezug, Rechtsträger, Buchungskreis, Positionen (Miete, BK, Heizung, Rücklage, Sondervorschreibung etc.), Netto/Steuer/Brutto, Umlageschlüssel/Version, Periode, Fälligkeit, Zahlungsreferenz, Bankkonto, Verrechnungsintervall, Regelversion und Zustellkanal. Sollstellung getrennt von Zahlung und Dokumentversand.

**Workflow:** Plan/zeitliche Kondition → Vorschau pro Periode → Fehler- und Differenzliste (fehlende Anteile, doppelte Pläne, Eigentümerwechsel, Steuer, fehlendes Konto) → freigeben → transaktionaler idempotenter Buchungslauf → Forderung und Buchungsreferenz → Vorschreibungsdokument mit EPC-QR soweit geeignet → Versand per berechtigtem Kanal → Zustellstatus. Batch kann sichere Teilfehler ausweisen; keine unkontrollierte doppelte Buchung. Zeitanteile nur nach maßgeblicher Regel; Gutschriften, Korrektur, einmalige Forderungen, Sonderumlagen und abweichende Intervalle. Planänderungen erzeugen neue zukünftige Version, bestehende Buchung nur via Korrektur.

**UI:** Monatslauf nach Buchungskreis, Vorschau je Einheit, Soll-Ist-Vergleich, Abweichungen zum Vormonat, Massenfreigabe nach Recht, Einzeldokument, Versandhistorie. Vorschreibungs-/Rechnungsnummern nach fachlicher Art und Nummernkreis, keine willkürliche USt-Rechnungserstellung.

**Verknüpfungen:** FIN-01/03/04/06/07/08/09/10, LEG-01/02, Portal. Nutzen: reproduzierbare monatliche Forderungen.

**Abnahme:** 100 Einheiten, drei Steuercodes, Eigentümerwechsel und Teilperiode; Gesamtsumme stimmt mit genehmigten Positionen; Job-Absturz und Wiederholung ergeben exakt einen Sollposten je fachlichem Schlüssel; Fehler einzelner Einheit ist sichtbar; Korrektur bewahrt Original.


## FIN-03 | Buchhaltung und getrennte Finanzkreise

**Bezug zum ursprünglichen Katalog:** Abschnitt 4.3.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Finanzen → Buchhaltung → Journal / Konten

**Bedienablauf:**

1. Rechtsträger und Buchungsperiode wählen.
2. Beleg öffnen, Konto/Gegenkonto und Steuer prüfen, Buchungsvorschau ausgleichen, buchen.
3. Saldenliste und Belegnachweis kontrollieren.

**Aufbau des Arbeitsbereichs:** Journal mit Beleg, Buchungstag, Soll/Haben, Konto, Objekt, Steuer und Status; Drill-down auf Original; Periodensperre, Stornoassistent und Exportabstimmung.

**Praxisbeispiel:** Die Hausverwaltung bucht eigenes Honorar getrennt von einer Rechnung der Eigentümergemeinschaft. Die korrespondierenden Geschäftsvorfälle sind verknüpft, nicht vermischt.

**Wichtige Prüfungen und Grenzen:** Unbalancierte Buchung blockieren; keine Löschung endgültiger Buchungen; rechtliche Buchführungsmethode je Rechtsträger.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Buchungskreis/Rechtsträger, Kontenplan, Sach-/Personenkonto, Debitor/Kreditor, Steuerkennzeichen mit Zeitraum, Geschäftsjahr/Periode, Journal, Buchungssatz und Soll-/Haben-Zeilen, Kostenstelle/Objekt/Einheit/Projekt, Beleg und Belegdatum, Leistungsperiode, Währung/Wechselkursquelle soweit erforderlich, Status, Referenz auf Korrektur/Original, Bankabgleich. Trenne Rechnungs-/Forderungsnebenbuch von Hauptbuch; Fremdgelder vom Eigenbetrieb.

**Logik:** Doppelte Buchführung bzw. rechtlich erforderliche Einnahmen-Ausgaben-/Hausabrechnungsdarstellung; Buchungsvorlage, Kontierung, Eröffnungswerte, Umbuchung, Abgrenzung, Storno/Gegenbuchung, periodischer Abschluss und Sperre, Wiedereröffnung nur autorisiert/begründet. Jede gebuchte Transaktion ausgeglichen; Nebenbuchsummen mit Hauptbuch abstimmen; keine Bearbeitung gebuchter Zeilen; eindeutige Buchungsnummer; nur freigegebene Steuercodes. Anlagen-/Darlehens-/Rücklagenbewegungen nach fachlichem Kontierungsschema. Finanzexport BMD/RZL via dokumentiertem Format/Adapter; Mapping, Vorschau, Prüfsumme, Importbestätigung soweit möglich. UVA/steuerliche Auswertungen nur für zutreffenden Steuerpflichtigen und mit Prüf-/Exportstatus, keine ungeprüfte Behördenübermittlung.

**UI/Reports:** Journal, Kontoblatt, Saldenliste, OP-Liste, Kostenstellen, Steuerreport, E/A-Auswertung, Bilanz/GuV soweit anwendbar, Jahresabschlussvorbereitung, Drill-down vom Summenwert bis Originalbeleg; Periodenabschlusscheck (Bankabgleich, OP-Differenzen, fehlende Belege, Rundungsdifferenzen, offene Buchungsentwürfe). Exporte mit Stichtag und unveränderlichem Snapshot.

**Verknüpfungen:** sämtliche FIN-Module, SUP-04, TEC-06, ENT-02/04, LEG-04, INT-12. Nutzen: prüfbare, objektbezogene Rechnungslegung.

**Abnahme:** Gegenbuchungen, gesperrte Perioden, Steuerfälle, OP-/Hauptbuchabgleich, fehlende Kontierung, parallele Buchung, Mandantengrenze, Import und Export. Für jeden Buchungssatz Soll=Haben; kein Benutzer kann fremdes Eigentümergeld als Eigenumsatz verbuchen; Abschluss lässt sich mit Referenzdaten exakt reproduzieren.


## FIN-04 | Bank, Zahlungsabgleich und Zahlungsschutz

**Bezug zum ursprünglichen Katalog:** Abschnitt 4.4.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Finanzen → Bank → Import / Abgleich / Zahlungen

**Bedienablauf:**

1. Kontoauszug importieren, vorgeschlagene Forderungszuordnung prüfen, Sammel-/Teilzahlungen aufteilen, Differenzen klären, Zahlungsdatei aus genehmigten Belegen vorbereiten und unabhängig freigeben.

**Aufbau des Arbeitsbereichs:** Zwei Spalten Bankbewegungen und offene Posten; Matching-Konfidenz, Restbetrag, Kontostandabstimmung; Zahlungsstapel mit Empfänger und IBAN-Änderungswarnung.

**Praxisbeispiel:** Ein Handwerker sendet neue Bankdaten. System blockiert Zahlungsvorschlag bis unabhängige Bestätigung und erneute Freigabe; danach wird die Ausführung mit Bankstatus abgeglichen.

**Wichtige Prüfungen und Grenzen:** Export einer Zahlungsdatei ist keine ausgeführte Zahlung; Dedupe und Storno-/Rücklastschriftbehandlung testen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Objekt-/Rechtsträgerbankkonto (IBAN/BIC, Kontoinhaber, Kontoart, Währung, Gültigkeit), Banktransaktion (Provider-ID, Buchungs-/Valutadatum, Betrag, Referenz, Gegenkonto, Importhash), Zahlungszuordnung zu einem oder mehreren OP, Zahlungsauftrag, Batch, Bankstatus, SEPA-Mandat (Gläubiger-ID, Mandatsreferenz, Datum, Status, Nachweis), Bankdatenänderungsfall. Getrennte Rechte für Anlage, Freigabe und Ausführung.

**Ablauf:** CAMT.053/054, optional MT940/CSV oder autorisierte Bank-API → Schema/Signatur/Importprüfung → dedupe → Matching nach eindeutiger Referenz, Betrag, IBAN, Zeitraum → Vorschlag mit Konfidenz → manuelle Prüfung bei mehreren Treffern → Zuordnung (Teil-/Über-/Sammelzahlung, Guthaben, Rücklastschrift) → Buchung/OP-Aktualisierung → Abstimmung von Anfangs-/Endsaldo. Unklare Eingänge in Verrechnungskonto mit Aufgabe, nicht fiktiv zuordnen. Kontoauszugs-ID und Transaktions-ID getrennt; derselbe Zahlungseingang aus mehreren Quellen darf nicht doppelt erscheinen.

**Zahlungsverkehr:** Aus genehmigter Rechnung/Forderungsrückzahlung Zahlungsvorschlag, Fälligkeits-/Skontoliste, Kontodeckungscheck, Empfänger-/IBAN-Verifikation soweit verfügbar, Freigabematrix, SEPA pain.001/pain.008 in passendem Bankformat, sichere Übermittlung/Download, Status `vorbereitet/freigegeben/übermittelt/angenommen/ausgeführt/abgelehnt/storniert`; erst bestätigte Ausführung bzw. Bankabgleich als bezahlt darstellen. Lastschriftvorankündigung und Mandat prüfen, Widerruf/Rücklastschrift korrekt behandeln. Nach Änderung von Betrag/IBAN neue Freigabe. Neue/geänderte Lieferanten-IBAN sperrt Zahlung bis unabhängiger Rückbestätigung über bekannten Kanal; keine Bestätigung allein aus derselben E-Mail. Warnungen für ungewöhnliche Beträge, Dubletten, Kontowechsel und unzulässige Buchungskreise.

**UI:** Bankimport, unzugeordnete Zahlungen, Matching-Vorschläge mit Erklärung, Kontoabstimmung, Zahlungsläufe, Freigabe, Rücklastschriften, Mandate, Änderungsprotokoll.

**Verknüpfungen:** FIN-02/03/05/08/10/11/12, SUP-01/04, INT-12. Nutzen: weniger manuelle Zuordnung und Zahlungsbetrug.

**Abnahme:** CAMT-Datei zweimal importiert; Sammelzahlung auf drei OP, Teilzahlung und Rücklastschrift; Differenzprüfung; Änderung IBAN nach Freigabe blockiert Ausführung; Bankfehler führt nicht zu Status bezahlt; Export mit synthetischen Bankdaten gegen Schema validieren.


## FIN-05 | Eingangsrechnungen und Vier-Augen-Freigabe

**Bezug zum ursprünglichen Katalog:** Abschnitt 4.5.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Finanzen → Rechnungseingang → Prüfarbeitsplatz

**Bedienablauf:**

1. Rechnung hochladen, erkannte Felder und Positionen prüfen, Auftrag/Leistungsnachweis zuordnen, Objekt und Konto kontieren, Abweichungen klären, sachlich und rechnerisch freigeben.

**Aufbau des Arbeitsbereichs:** Original links, Felder/Positionen rechts; Angebots- und Auftragsvergleich, Steuerprüfung, Skonto, Freigabekette, Zahlungsstatus und Belegverknüpfung.

**Praxisbeispiel:** Eine Rechnung umfasst drei Häuser. Der Mitarbeiter verteilt Positionen auf richtige Buchungskreise mit nachvollziehbarem Schlüssel, statt pauschal alles einem Haus zuzuordnen.

**Wichtige Prüfungen und Grenzen:** Keine Freigabe bei fehlender Leistung oder ungeklärtem Duplikat; Wesentliche Änderung entwertet alte Freigabe.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Lieferant, Rechnungstyp (Rechnung/Gutschrift/Teil-/Schlussrechnung), Rechnungsnummer, Rechnungs-/Leistungsdatum, Fälligkeit, Skonto, Währung, Netto/Steuer/Brutto, Positionen (Menge, Einheit, Preis, Rabatt, Steuer), Objekt/Buchungskreis/Kostenart/Projekt, Auftrag/Angebot/Leistungsnachweis, Originalbeleg, Bankdatenhinweis. Kanäle E-Mail/Upload/Scan/strukturierte E-Rechnung (z. B. ebInterface/UBL/Peppol über geeignete Anbindung), kein OCR-Zwang bei strukturierten Daten.

**Workflow:** Eingang → Original speichern → Extraktion mit Feldkonfidenz → formale Validierung/arithmetischer Abgleich → Lieferanten-/Dublettenprüfung (Nummer, Betrag, Hash, Zeitraum; Gutschrift nicht falsch deduplizieren) → Kontierungs-/Aufteilungsvorschlag → Bestell-/Angebots-/Leistungsabgleich → Abweichungsfall → sachliche und rechnerische Freigabe → Buchung → Zahlungsworkflow → Abgleich → Archiv. Objektübergreifende Aufteilung mit Verteilung und Rundungsrest, pro getrenntem Rechtsträger fachlich zulässigen Beleg/Teilbeleg; keine unzulässige Vermischung. Korrektur bei fehlerhafter Rechnung durch dokumentierte Reklamation/Gutschrift. Schwellen pro Rolle, Objekt, Summe; bei zusammengehörigen Aufträgen Umgehung durch Rechnungssplitting prüfen.

**KI/Regeln:** Stundensatz, Anfahrt, Material, Zuschläge, Mengen, Leistungsumfang, Vertragspreis, Wartungsabdeckung, Garantie/Gewährleistung, doppelte Positionen prüfen; jede Beanstandung mit Originalposition und erwarteter Grundlage. Keine automatische Ablehnung allein aufgrund KI. Abweichungstoleranz und Begründung konfigurierbar. Rechnungsfreigabe und Zahlungsfreigabe getrennt.

**UI:** Eingangsqueue, Side-by-side Beleg/Extraktion, Positionen, Auftragsvergleich, Aufteilung, Freigabeverlauf, Skontofristen, Reklamation, Stapelverarbeitung, Zahlungshistorie.

**Links:** OPS-04/06/07, FIN-03/04/06/09, TEC-04/06, SUP-02/03/04, INT-08/13/21. Nutzen: Kostenkontrolle und Durchlaufzeit.

**Abnahme:** Doppelte Rechnung, Gutschrift, OCR-Fehler, fehlender Auftrag, Mehrkosten gegenüber Angebot, nicht vollständig erbrachte Leistung, IBAN-Wechsel, Teil-/Schlussrechnung und verschiedene Buchungskreise. Keine Buchung ohne erforderliche Freigabe; Summe Aufteilungen entspricht Beleg; erneuter Job löst keine zweite Zahlung aus.


## FIN-06 | Betriebskosten- und Jahresabrechnung

**Bezug zum ursprünglichen Katalog:** Abschnitt 4.6.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Finanzen → Abrechnungen → Jahreslauf

**Bedienablauf:**

1. Objekt und Zeitraum wählen, buchhalterische Vollständigkeit prüfen, Kostenarten und zulässige Schlüssel bestätigen, Testabrechnung mit Akonti und Sonderfällen durchführen, Freigabe und Veröffentlichung auslösen.

**Aufbau des Arbeitsbereichs:** Abrechnungsassistent mit Kostenpool, nicht umlagefähigen Beträgen, Schlüsselprüfung, Einzelergebnis, Vorjahr, Belegliste und Empfängervorschau.

**Praxisbeispiel:** Ein Gebäude enthält Wohn- und Gewerbeeinheiten sowie Leerstand. Das System zeigt unterschiedliche Kostenträger und gültige Schlüssel pro Kostenart; Gesamtsummen sind abstimmbar.

**Wichtige Prüfungen und Grenzen:** Keine allgemeine zeitanteilige Aufteilung ohne passende Rechtsgrundlage; keine veröffentlichte Abrechnung still überschreiben.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Abrechnungsart/Rechtsregime, Rechtsträger/Objekt/Abrechnungseinheit, Zeitraum, Buchungs-/Belegsnapshot, Kostenarten, Umlagefähigkeit mit Rechts-/Vertragsgrundlage, Verteilungsschlüssel (Nutzfläche, Nutzwert, Anteil, Verbrauch, individueller Schlüssel) samt Gültigkeit, Nutzer-/Eigentumszeiträume, Leerstand, Akonti, Gutschriften, Vorperioden, Ausschlüsse, Rundungsregel. WEG-Jahresabrechnung und MRG-BK-Abrechnung getrennte Berechnungs-/Dokumenttypen; nicht WEG-Rücklage pauschal als Mieter-BK weiterverrechnen.

**Algorithmus:** 1. Periode und Rechtsregime validieren. 2. Abrechnungsfähige Kosten aus maßgeblichem Buchungs-/Leistungsprinzip selektieren und Belegreferenzen sichern. 3. Kosten in Gruppen und zulässige Schlüssel einordnen; unbekannte Position sperren. 4. Schlüssel und Nenner zum relevanten Stichtag prüfen. 5. Je Kostenpool mit exakten Dezimalen Anteil berechnen und Restcent deterministisch verteilen (dokumentierte Regel), Leerstand und Wechsel nur nach anwendbarer Regel. 6. Vorauszahlungen nach korrekter Zuordnung abziehen; gesetzlich/vertraglich richtige Schuldner/Guthabenberechtigte und Fälligkeit prüfen. 7. Kontrollsummen: Kostenpool = Summe Einzelanteile, Abrechnungssalden = Kosten minus berücksichtigte Akonti, Hauptbuchabgleich. 8. Vorjahresvergleich, Anomalien, fehlende Rechnungen, negative Werte, außergewöhnliche Sprünge, unvollständige Schlüssel. 9. Vorschau und Freigabe. 10. Unveränderlicher Snapshot je Abrechnung mit Regelversion, Belegverzeichnis, Rechenweg und Einzelabrechnung; Soll-/Gutschriftbuchung falls vorgesehen; Versand/Belegeinsicht nach Rechtslage. 11. Korrekturversion inkl. Delta und Korrekturposten, kein Überschreiben veröffentlichter Abrechnung.

**UI:** Abrechnungsassistent, Kostenart-Mapping, Schlüsselverwaltung, Fehlermatrix, Einheitenvorschau, Belegübersicht, Vergleich, Freigabe, Export/Versand. WEG-Vorausschau separat FIN-09. Abrechnungsfrist und Belegeinsichtsworkflow LEG-03, Portal.

**Abnahme:** Referenzobjekt mit drei Einheiten, verschiedenen Schlüsseln, Leerstand, Mieter-/Eigentümerwechsel, nicht umlagefähiger Reparatur, Gutschrift, unterjährigem Schlüsselwechsel und Rundungsrest. Fachprüfer erwartet definierte Ergebnisse je Regime; Wiederholung liefert identischen Snapshot; neuer Beleg nach Abschluss führt zu Korrektur, nicht stiller Neuberechnung. Zugriff auf Belege ohne fremde vertrauliche Inhalte.


## FIN-07 | Heiz-, Warmwasser- und Verbrauchsabrechnung

**Bezug zum ursprünglichen Katalog:** Abschnitt 4.7.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Finanzen → Verbrauchsabrechnung → Abrechnungsperiode

**Bedienablauf:**

1. Messdaten importieren, Zählerwechsel und fehlende Werte bearbeiten, Kostenpool und Verteilungsregeln bestätigen, Simulation je Einheit ansehen und freigeben.

**Aufbau des Arbeitsbereichs:** Messwerttabelle mit Quelle, Einheit, Zeit, Qualität; Aufteilung nach Verbrauch/Fläche, Fehlerquote, externe Abrechnung als eigener Nachweis.

**Praxisbeispiel:** Ein Wärmezähler wird im August ersetzt. Alte und neue Seriennummer samt End-/Startstand bilden eine zusammenhängende Verbrauchsperiode.

**Wichtige Prüfungen und Grenzen:** Schätzwerte kennzeichnen; keine negative Differenz automatisch als realen Verbrauch verbuchen; gesetzliche Anwendbarkeit prüfen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Abrechnungseinheit, Versorgungsart, Haupt-/Subzähler, Zeitraum, Energiekosten und zulässige sonstige Positionen, Flächen/Verbrauchsanteile, Ablesungen mit Quelle/Qualität, Geräteaustausch, Umrechnungsfaktoren, Leerstand/Nutzerwechsel, Akonti, anwendbares HeizKG/Vertragsregime, Dienstleisterabrechnung. Verbrauchswerte und Schätzwerte unterscheiden.

**Workflow:** Import ista/Techem/andere per dokumentiertem Format oder API; Mapping Zähler/Einheit/Periode; Dedupe; Plausibilitätsprüfung negative Differenzen, Reset, Zählerwechsel, fehlende Werte; Ersatzwert nur mit freigegebener Methodik und Kennzeichnung. Berechnung nach geprüfter Rechtsregel in Kostenpools, Verbrauch/Fläche und zulässigen Anteilen; Summenabgleich Hauptzähler/Subzähler mit erklärten Differenzen, Abrechnungssnapshot, Beleg, Guthaben/Nachforderung, Freigabe und Portal. Externe Abrechnung importieren und gegen Kosten/Einheiten abstimmen, nicht unkontrolliert zusätzlich intern berechnen.

**UI:** Messwerte, Importfehler, Ableseübersicht, Verbrauchscharts, Berechnungsvorschau, Abweichungen, Jahres-/Zwischenabrechnung. Datenzugriff für Bewohner nur eigener Verbrauch und rechtlich zulässige Vergleichsinfo.

**Verknüpfungen:** TEC-08, FIN-03/06/02, PORT-01/02, INT-02/03/09. Nutzen: korrekte Verbrauchsabrechnung.

**Abnahme:** Zählerwechsel im Zeitraum, fehlende Ablesung, externe Abrechnung, zwei Kostenpools, Mieterwechsel; keine negative Nutzung durch Reset; Kosten und Anteile stimmen centgenau; unklare Ersatzwertmethode blockiert Freigabe.


## FIN-08 | Rücklagenverwaltung

**Bezug zum ursprünglichen Katalog:** Abschnitt 4.8.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Finanzen → Rücklagen → Objektübersicht

**Bedienablauf:**

1. Rücklagenkonto und Anfangsbestand abstimmen, Zuführungen und Entnahmen ansehen, Zweckbindungen erfassen, Mindestbeitrag prüfen, Zukunftsplanung öffnen.

**Aufbau des Arbeitsbereichs:** Bestand, verfügbare/gebundene Mittel, Beiträge, Entnahmen, Soll/Ist; Diagramm und Nachweis der gültigen Mindestregel.

**Praxisbeispiel:** Für eine Dachsanierung sind Mittel gebunden. Das Dashboard unterscheidet Bankguthaben, buchhalterische Rücklage und frei verfügbare Mittel.

**Wichtige Prüfungen und Grenzen:** Keine Verwendung fremder Gemeinschaftsgelder, keine doppelten Zweckbindungen; Ausnahmen begründen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Eigentümergemeinschaft, Rücklagenkonto/-bestand, Zuführungen, Entnahmen, Zinsen, Sonderzuführungen, Beschlüsse, Darlehen, geplante Maßnahmen, Schlüssel, Regelversion gesetzlicher Mindestrücklage, Ausnahmegrund und Nachweis, Zeitpunkt der Wirksamkeit. Trenne buchhalterischen Rücklagenbestand, verfügbare liquide Mittel, gebundene Mittel und offene Forderungen.

**Logik:** Anfangsbestand + gebuchte Zuführungen + Zinsen − Entnahmen ± Korrekturen = Schlussbestand (fachliches Buchungsschema). Mindestrücklage nach WEG §31 und aktueller verifizierter, datierter Regel einschließlich zulässiger Ausnahmen; gesetzliche Untergrenze nicht als automatisch ausreichend behandeln. Beispielwerte aus voriger Analyse (etwa 1,12 EUR/m²/Monat ab 2026) sind vor Aktivierung an offizieller Quelle zu prüfen, nicht blind hardcoden. Ausnahme nur dokumentiert und freigegeben. Entnahmen mit Zweck, Auftrag/Rechnung/Beschluss und Freigabe; Abstimmung Bank/Hauptbuch; Vorschreibungsänderung nur nach gültiger Grundlage. Rücklagenprognose über Projekte, laufende Zuführungen, Kostensteigerungen und Szenarien.

**UI:** Bestandsverlauf, Mindest-/Soll-/Ist-Übersicht, Entnahmen, gebundene Mittel, Abgleich, 5/10/20-Jahresplan, Warnungen bei Unterdeckung; Eigentümerportal aggregiert und berechtigt. Keine Vermischung mit Eigenbetrieb.

**Verknüpfungen:** FIN-02/03/04/09, TEC-06, LEG-02, INT-04/12. Nutzen: Finanzierungssicherheit.

**Abnahme:** Bestand mit 12 Zuführungen und mehreren Entnahmen; Bank- und Rücklagenbestand können begründet abweichen; geänderte Mindestregel gilt erst ab korrektem Datum; Ausnahme verlangt Nachweis; alte Abrechnung bleibt reproduzierbar.


## FIN-09 | Wirtschaftsplanung, Vorausschau und Finanzierung

**Bezug zum ursprünglichen Katalog:** Abschnitt 4.9.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Finanzen → Budget → Planjahr

**Bedienablauf:**

1. Vorjahr als Ausgangspunkt übernehmen.
2. Wartung, Verträge, Sanierungen, Einnahmen, Rücklagen, Darlehen und Zahlungszeitpunkte erfassen.
3. Szenario vergleichen.
4. Budget freigeben.

**Aufbau des Arbeitsbereichs:** Monats- und Jahresmatrix nach Kostenart, Ist/Plan/Forecast, Versionen, Warnungen, Darlehensplan und Vorausschau-PDF.

**Praxisbeispiel:** Nach einem ungeplanten Heizungsschaden aktualisiert sich der Forecast, die genehmigte ursprüngliche Jahresplanung bleibt als Vergleich erhalten.

**Wichtige Prüfungen und Grenzen:** Unbewilligte Förderung oder Kredit nur als Szenario; keine automatische Vorschreibungsänderung.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Budgetversion, Jahr/Mehrjahreszeitraum, Objekt/Kostenart, Vorjahreswerte, feste Verträge/Preisänderungen, Wartungen, geplante Reparaturen/Sanierungen, erwartete Vorschreibungen, Reserve, Darlehen (Gläubiger, Kapital, Zinsmodell, Laufzeit, Raten, Fälligkeiten, Gebühren), Forecast-Annahmen, Verantwortlicher/Freigabe. Plan, genehmigtes Budget, Ist und aktuelle Prognose getrennt.

**Workflow:** Vorjahr übernehmen → Verträge/Anlagen/Projekte aggregieren → Mengen/Preise/Annahmen korrigieren → Betriebskosten- und Rücklagenbedarf berechnen → Szenarien mit Finanzierungsvarianten → Vorausschau nach WEG-Regel mit Maßnahme/Kosten/Finanzierung/Beiträgen und Zustellprozess → genehmigten Snapshot sichern. Aktuelle Prognose aus gebuchten Ist-Kosten plus offenen Verpflichtungen und Restplanung ohne Doppelzählung. Darlehensplan deterministisch mit dokumentierter Zins-/Tilgungsmethode, variable Zinsen als Szenario, Abgleich tatsächlicher Raten und Gebühren. Budgetwarnungen bereits bei Beauftragung (Commitment), nicht erst bei Zahlung.

**UI:** Kostenarten/Monate, Soll-Ist-Forecast, Verpflichtungen, Differenzgründe, Szenariovergleich, Darlehensplan, Vorausschau-Dokument, Portalansicht. Versionierung, Massenerstellung pro Bestand mit Einzelprüfung.

**Links:** FIN-03/05/08/02, TEC-01/02/06, SUP-02, LEG-02/03, INT-04/09/12. Nutzen: frühzeitige Finanzierung und Ausgabenkontrolle.

**Abnahme:** Budgetänderung überschreibt genehmigte Version nicht; Auftrag reserviert Budget, Rechnung reduziert offene Verpflichtung; keine Doppelzählung; mehrere Darlehensszenarien reproduzierbar; Vorausschau fristgerecht vorbereitet, Zustellung separat nachgewiesen.


## FIN-10 | Mahnwesen und Forderungen

**Bezug zum ursprünglichen Katalog:** Abschnitt 4.10.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Finanzen → Offene Posten → Mahnlauf

**Bedienablauf:**

1. Stichtag und Mahnregel wählen, offene Beträge und Mahnsperren prüfen, strittige Posten ausschließen, Schreiben vorschauen, unmittelbar vor Versand Zahlungseingänge erneut abgleichen.

**Aufbau des Arbeitsbereichs:** Forderungsliste mit Fälligkeit, Rest, Mahnstufe, letzter Zahlung, Vereinbarung und Sperrgrund; Rechtsübergabepaket.

**Praxisbeispiel:** Eine Zahlung trifft nach Erstellung der Mahnliste ein. Vor Versand wird der Posten erneut geprüft und das Schreiben gestoppt.

**Wichtige Prüfungen und Grenzen:** Zinsen/Gebühren nur nach bestätigter Regel; bei Streit keine ungeprüfte Eskalation.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** OP, Debitor, Fälligkeit, Forderungsart, Betrag/Restbetrag, Verzugsvoraussetzungen, Mahnstufe, Gebühren/Zinsregel, Sperrgrund, strittiger Betrag, Zahlungsplan, Rechtsfall, Zustellung, Vorzugspfandrecht-Prüfstatus und Frist, Verantwortlicher. Forderungsstatus aus Haupt-/Nebenbuch, nicht aus Briefstatus.

**Workflow:** Fällige OP zum Stichtag → Zahlungen und Gutschriften synchronisieren → Sperren/Teilbeträge/vereinbarte Raten prüfen → zulässige Mahnstufe/Kosten/Zinsen anhand freigegebener Regel berechnen → Vorschau/Freigabe → Versand → Nachweis → Wiedervorlage → nächste Stufe oder Anwalt/Inkasso. Vor Versand unmittelbar erneut OP/Bankstatus prüfen. Vorzugspfandrecht oder Verjährung nur mit geprüfter Fristenlogik und fachlicher Eskalation. Keine automatische Klage, Kündigung oder diskriminierende Bonitätsklassifikation. Ratenplan mit Terminen, Teilzahlungen und Verzug; strittige Forderung separieren.

**UI:** Aging-Liste, Mahnvorschau, Sperren, Debitorhistorie, Zahlungsplan, Zinsberechnung, Briefvorlagen, Rechtsübergabe mit Beweismappe.

**Links:** FIN-02/03/04/06/07/11, LEG-03/04, OPS-04/06. Nutzen: Rückstände kontrolliert reduzieren.

**Abnahme:** Zahlung zwischen Mahnvorbereitung und Versand stoppt Mahnung; strittiger Teil gesperrt, unstrittiger korrekt behandelt; Teilzahlung und Ratenplan; ungültiger Zinssatz blockiert; Anwaltspaket enthält Belege und Fristnachweis, keine fremden Daten.


## FIN-11 | Kautionen und Sicherheiten

**Bezug zum ursprünglichen Katalog:** Abschnitt 4.11.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Finanzen → Kautionen → Sicherheitenakte

**Bedienablauf:**

1. Kautionsart, Betrag, Verwahrung, Eingang und Vertrag zuordnen.
2. bei Auszug Übergabe und mögliche Ansprüche prüfen, Abrechnung erstellen und Rückzahlung freigeben.

**Aufbau des Arbeitsbereichs:** Übersicht Soll/Ist, Verwahrort, Zins, Rückzahlungsstatus; Abzüge als einzelne begründete Positionen mit Nachweisen.

**Praxisbeispiel:** Nach Auszug sind Schäden dokumentiert. Die Kaution wird nicht automatisch einbehalten; Sachbearbeiter prüft Anspruch und gibt zulässige Teilrückzahlung frei.

**Wichtige Prüfungen und Grenzen:** Kautionen nicht als gewöhnliche Mieteinnahme behandeln; strittige Ansprüche transparent dokumentieren.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Vertrag/Mieter/Vermieter, Kautionsart (Geld, Sparbuch, Bankgarantie, Bürgschaft), Soll/Ist, Zahlungskonto, Verwahr-/Verzinsungsregel, Nachweis, Ablaufdatum, Abzüge mit Grund/Beleg/Prüfstatus, Rückzahlungsanweisung, offener Saldo. Kautionsgeld nicht automatisch Mietumsatz oder frei verfügbare Rücklage.

**Workflow:** Anforderung → Eingang/Abgleich → zweckgerechte Verwahrung → Änderungs-/Garantieablaufwarnung → Rücknahmeprotokoll → dokumentierte, fachlich zulässige Ansprüche/Abzüge prüfen → Zins-/Saldoabrechnung → Rückzahlungsfreigabe → Zahlungsbestätigung → Abschluss. Teilrückzahlungen und strittige Beträge getrennt; keine automatische Kautionsbelastung auf Basis eines KI-Fotovergleichs. Rückzahlungsempfänger verifizieren.

**UI:** Kautionsübersicht, Unterdeckung, Garantielaufzeit, Abrechnung, Rückzahlungsstatus, Belege.

**Links:** FIN-01/03/04/10, RENT-02, OPS-06, LEG-03/04. Nutzen: rechtssichere, nachvollziehbare Verwahrung und Rückgabe.

**Abnahme:** Geldkaution mit Zinsen, Bankgarantie ohne Geldbuchung, Teilrückzahlung, strittiger Abzug, doppelte Rückzahlungsanforderung. Keine Zahlung oberhalb verfügbaren Kautionssaldos; alte Mieterrechte enden, erforderliche Abrechnung sicher zustellen.


## FIN-12 | Verwaltungshonorare und Eigenbetrieb

**Bezug zum ursprünglichen Katalog:** Abschnitt 10.2.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Unternehmen → Honorare → Vertragsabrechnung

**Bedienablauf:**

1. Vertragliche Pauschale und Leistungskatalog erfassen.
2. Leistungsnachweise und Zeiten prüfen.
3. reguläre Honorarnote oder Sonderhonorarentwurf erstellen, freigeben und verbuchen.

**Aufbau des Arbeitsbereichs:** Vertragspreise, Perioden, verrechnet/offen, Sonderleistungskandidaten, Rechnungsvorschau, Rentabilitätsverknüpfung.

**Praxisbeispiel:** Ein zusätzliches Sanierungsprojekt wird als separat vergütbare Leistung erkannt. Die Vertragsklausel und Zeitaufzeichnungen sind im Honorarvorschlag sichtbar.

**Wichtige Prüfungen und Grenzen:** Keine doppelte Verrechnung bereits pauschal abgegoltener Leistungen; eigene und fremde Buchungskreise trennen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Verwaltungsmandat, Honorarvertrag, Leistungsumfang, Grundpauschale pro Objekt/Einheit/Fläche/Prozent bzw. Stunden, Bemessungsgrundlage, USt, Indexierung, Sonderleistungskatalog, Mindest-/Höchstbeträge, Kostenerstattung, Zeitbuchung, Freigabe, Rechnung an Auftraggeber. Abgrenzung: fremdverwaltete Gelder versus Eigenumsatz.

**Workflow:** Mandat → Honorarplan mit Gültigkeit → monatliche Vorschau → Prüfen/Freigeben → Rechnung/Forderung im Eigenbetrieb → Gegenbezug in jeweiligem Objektbuchungskreis soweit fachlich nötig (getrennte Belege und Buchungen). Zeit/Projekt/Vorgang mit Leistungscode gegen Vertrag vergleichen; bereits in Pauschale enthaltene Tätigkeiten nicht erneut abrechnen. Nicht verrechnete, potenziell zulässige Sonderleistungen als Vorschlag inklusive Originalklausel, Leistungsnachweis, Betrag und bereits verrechneter Position; Prüfung/Autorisation, ggf. zusätzliche Zustimmung; keine automatische Belastung. Indexierung des Honorars getrennt vom Mietzinsrecht.

**UI:** Honorarkatalog, Vertragskonditionen, periodischer Lauf, unverrechnete Leistungen, Rechnung und OP, Deckungsbeitrag je Mandat, Vergleich vertraglich/tatsächlich. Nutzen: vollständige berechtigte Honorare, Transparenz.

**Links:** OPS-05/07, ENT-01/02/04, FIN-03/04, INT-10/11. 

**Abnahme:** Zwei Mandate (Pauschale und Stunden), doppelte Zeitbuchung, bereits abgegoltene Sonderleistung, genehmigte Sonderleistung; keine doppelte Faktura bei Wiederholung; Eigenrechnung und Objektaufwand fachlich getrennt.

# 05 / Technische Hausverwaltung und Facility Management


## TEC-01 | Technische Anlagen und Bauteile

**Bezug zum ursprünglichen Katalog:** Abschnitt 5.1.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Technik → Anlagenregister → Anlage

**Bedienablauf:**

1. Anlage aus Objektbaum wählen oder erfassen.
2. Standort, Hersteller, Seriennummer, Baujahr, Dokumente, Wartungsplan und Garantie hinzufügen.
3. QR-Code erzeugen.

**Aufbau des Arbeitsbereichs:** Anlagenpass mit Stammdaten, Kosten, Wartungen, Störungen, Ersatzteilen, Prüfungen, Fotos und Lebenszyklus; Liste nach Gewerk und Zustand.

**Praxisbeispiel:** Die zentrale Wärmepumpe versorgt zwei Gebäude. Ein gemeinsamer Anlagenpass verlinkt beide Versorgungsbereiche, Wartungsvertrag und Rechnungen.

**Wichtige Prüfungen und Grenzen:** Unbekanntes Baujahr als unbekannt, nicht geschätzt; keine freigegebenen privaten Daten über öffentlichen QR-Code.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Asset-ID, Standort (Objekt/Gebäude/Stiege/Geschoss/Raum/Planposition), Anlagenart, über-/untergeordnete Anlage und versorgte Einheiten, Hersteller/Modell/Seriennummer, Inbetriebnahme, Anschaffungskosten, erwartete Nutzungsdauer mit Quelle, Zustand mit Bewertungsdatum, technische Werte/Einheiten, zuständiger Dienstleister, Wartungsvertrag, Garantie/Gewährleistung, Ersatzteile, Anleitungen, Prüfberichte, Fotos, QR-ID. Kategorien: Heizung, Fernwärme, Wärmepumpe, Sanitär/Leitungen/Pumpen, Lift, Elektrik, Notstrom, Brandschutz/Feuerlöscher/Rauchabzug, Lüftung, Sicherheit/Zutritt, Dach/Fassade/Fenster, Außenanlagen/Spielplätze/Bäume, PV/Speicher/Wallbox, Entwässerung/Kanal/Hebeanlage.

**UI:** Anlagenbaum, Filter, Detailakte (Historie, Verträge, Kosten, Prüfungen, Schäden, Zähler), Import, QR-Labeldruck, Planverortung, optional Bild/360°-Ansicht. Anlagenersatz erzeugt neue ID und Relation zum Vorgänger; alte Kosten und Messwerte bleiben erhalten. Zustandsbewertung fachlich definieren (z. B. ungeprüft/gut/beobachten/sanierungsbedürftig/akute Gefahr), mit Evidenz und Datum, nicht aus fehlenden Meldungen ableiten.

**Logik:** Aus Wartungs-/Prüfregeln Termine erzeugen; Kosten aus Aufträgen und Buchungen aggregieren, nicht doppelt erfassen; Lebensdauer als Annahme mit Bandbreite; Ersatzplanung in FIN-09. Anlage außer Betrieb setzen beendet zukünftige reguläre Termine nach Prüfung, lässt gesetzlich nötige Stilllegungsnachweise offen.

**Links:** OPS-02/06/07, TEC-02–08, FIN-05/09, SUP-01–04, INT-01/02/03/13/14/24. Nutzen: technische Transparenz und planbare Instandhaltung.

**Abnahme:** Lift mit 3 Wartungen, 2 Schäden, Ersatzanlage und gemeinsamer Gebäudeverknüpfung; Kosten und alte Prüfberichte bleiben auffindbar; QR zeigt nur rollenberechtigte Daten.


## TEC-02 | Wartung, Prüfungen und Betreiberpflichten

**Bezug zum ursprünglichen Katalog:** Abschnitt 5.2.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Technik → Wartungskalender → Fälligkeit

**Bedienablauf:**

1. Regel und Anlagenart wählen, Intervall/Quelle und letzten Nachweis erfassen, nächste Fälligkeit berechnen, Auftrag vorbereiten, Prüfbericht kontrollieren und Mängel anlegen.

**Aufbau des Arbeitsbereichs:** Kalender und Liste Fällig, Beauftragt, Erledigt ohne Nachweis, Geprüft, Mangel; Pflichtquelle, Dienstleister, verantwortliche Person und Eskalationsstatus.

**Praxisbeispiel:** Liftwartung ist durchgeführt, Bericht fehlt. Sie bleibt als Nachweis offen; bei Fristüberschreitung wird die zuständige Person informiert.

**Wichtige Prüfungen und Grenzen:** Intervall und Pflicht nicht pauschal für alle Gebäude setzen; fehlender Bericht darf nicht grün werden.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Anlagen-/Objektbezug, Pflichtart, Rechts-/Norm-/Vertragsquelle und Version, anwendbare Voraussetzungen, Frequenz und Berechnungsanker, letzte/nächste Prüfung, Prüferqualifikation, verantwortliche Rolle, Vorlauf, Eskalation, Prüfauftrag, Nachweis, Befund, Mängel und Folgefristen. Beispiele: Lift, Brand-/Rauchschutz, Elektro, Heizung, Trinkwasser soweit erforderlich, Spielplatz, Dach, Verkehrssicherheit, behördliche Auflagen; orts-/landesrechtliche Unterschiede berücksichtigen.

**Ablauf:** Regel aktivieren → Terminserie mit eindeutiger Occurrence-ID → Erinnerung/Beauftragung nach Freigabe → Termin/Erledigung → Bericht sicher erfassen → Prüfer/Qualifikation/Nachweis kontrollieren → Befund bewerten → offene Mängel als Vorgang und Frist → nächster Termin anhand anwendbarer Regel. `fällig/überfällig/beauftragt/ausgeführt/Nachweis fehlt/in Prüfung/erfüllt/nicht anwendbar` unterscheiden. Abweichungen und Ausnahmen nur begründet, befristet, freigegeben. Ein bezahlter Beleg allein ist kein Prüfungsnachweis. Zeitabhängige Änderungen der Regel erzeugen Differenzliste, keine rückwirkend gefälschte Erfüllung.

**UI:** Wartungskalender, Anlagen-/Objektpflichten, überfällige Prüfungen, Berichte, Eskalationen, Nachweis-Queue und Portfolioansicht. Eskalation bei fehlendem Nachweis auch nach ausgeführter Arbeit.

**Links:** LEG-05, TEC-01/03/04, SUP-03, OPS-05/06/07, FIN-05/09, INT-05. Nutzen: Haftungs- und Ausfallrisiko reduzieren.

**Abnahme:** Wiederkehrender Prüftermin, fehlender Bericht, kritischer Mangel, Regelwechsel und außer Betrieb genommene Anlage; kein falsches Grün bei unbekannter Pflicht; zweite Jobausführung erzeugt keine Doppeltermine.


## TEC-03 | Objektbegehungen und Sicherheit

**Bezug zum ursprünglichen Katalog:** Abschnitt 5.3.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Technik → Begehungen → Mobile Prüfung

**Bedienablauf:**

1. Checkliste je Gebäudeteil herunterladen, vor Ort Fotos/Mängel mit Position erfassen, Gefahren einstufen, Sofortmaßnahmen dokumentieren, offline speichern und synchronisieren.

**Aufbau des Arbeitsbereichs:** Mobiler Rundgang mit Fortschritt, Prüfpunkten, Ja/Nein/Nicht anwendbar und Begründung; Planmarker, Protokollvorschau, Nachkontrollliste.

**Praxisbeispiel:** Bei einer Begehung fällt ein beschädigtes Geländer auf. Mitarbeiter dokumentiert Sicherung, legt einen Folgeauftrag an und verfolgt Nachkontrolle bis zum Nachweis.

**Wichtige Prüfungen und Grenzen:** Keine automatische Sicherheitszertifizierung; Offline-Konflikte sichtbar lösen; lizenzierte Norminhalte beachten.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Checklisten-Vorlage mit Versionsnummer, Quelle (z. B. lizenzierte, fachlich geprüfte ÖNORM B 1300/B 1301 falls anwendbar), Objektbereich, Prüffrage, Antworttyp, Pflichtnachweis, Prüfer, Datum, Fotos/Audio/Notiz, Planposition, Gefahrenklasse, Mangel, Sofortmaßnahme, Frist, Folgeauftrag, Nachprüfung. Bauwerksbuch mit Bauteil, Prüfhistorie, gesetzlich erforderlichen Einträgen abhängig vom Bundesland/Objekt. Keine kostenpflichtigen Normtexte unberechtigt kopieren.

**UI:** Mobile Begehungsmaske mit Offline-Cache nur zulässiger Daten, Raum-/Anlagenwahl, Diktat, Fotos, Markierung im Plan, Unterschrift und Berichtsvorschau. Offline-Änderungen lokal verschlüsseln und später mit Versionskonflikt-Dialog synchronisieren; GPS optional und zweckgebunden. Vorlage versionsgebunden an Begehung.

**Workflow:** Planung → Checkliste vorbereiten → vor Ort erfassen → bei akuter Gefahr menschliche Sofortmaßnahmen und Eskalation ohne Warten auf KI → Mängel priorisieren → fachliche Freigabe → unveränderliches Protokoll → Folgeaufgaben/Aufträge → Nachkontrolle mit Beleg. Vergleich vorheriger Begehungen; geänderte Vorlage verändert alte Protokolle nicht.

**Links:** TEC-01/02/04/05, OPS-05/06, LEG-05, SUP-03, INT-02/14/24. Nutzen: nachweisbare Sicherheitskontrolle.

**Abnahme:** Offline-Begehung mit Foto, Konflikt bei parallel bearbeitetem Mangel, kritische Gefahrenmeldung, Nachkontrolle; Bericht enthält Zeitpunkt, Prüfer, Vorlage und offene Mängel; Synchronisation erzeugt keine Duplikate.


## TEC-04 | Schäden, Mängel und Ursachenakte

**Bezug zum ursprünglichen Katalog:** Abschnitt 5.4.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Technik → Schäden → Neue Meldung

**Bedienablauf:**

1. Melder, Ort, Art, Beschreibung und Fotos erfassen.
2. Gefahr und mögliche Dubletten prüfen.
3. Zuständigkeit, Gewährleistung und Versicherung klären.
4. Auftrag und Nachkontrolle anlegen.

**Aufbau des Arbeitsbereichs:** Schadensakte mit Chronik, betroffenen Einheiten, Maßnahmen, Aufträgen, Kosten, Versicherung, offenen Nachweisen und Kundenstatus.

**Praxisbeispiel:** Drei Wohnungen melden Feuchtigkeit; die Vorgänge bleiben einzeln sichtbar und werden mit gemeinsamer Ursachenakte verknüpft.

**Wichtige Prüfungen und Grenzen:** Akute Maßnahmen nicht von Versicherungs- oder Kostenzuordnung abhängig machen; Abschluss erst mit erforderlichen Nachweisen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Melder, Erfassungszeit, Ort/Einheit/Anlage, Kategorie (Wasser, Heizung, Strom, Lift, Schimmel etc.), Beschreibung, Fotos/Videos, Gefahr, Betroffene, vermutete/bestätigte Ursache, Zuständigkeitsstatus und Quellen, Sofortmaßnahmen, Vorgangs-/Auftrags-/Termin-/Versicherungsreferenz, Kostenschätzung/Ist, Belege, Nachkontrolle, Wiederholungs-/Ursachencluster. Mehrere Einheiten und Meldungen können einem Hauptschaden zugeordnet werden; einzelne Kommunikationsberechtigungen erhalten.

**Workflow:** Meldung (Portal, Telefon, E-Mail, QR) → Eingangsbestätigung → Triage nach Gefahr und Kriterien → bei Gefahr TEC-05 → Duplikat-/Musterprüfung → Zuständigkeit, Garantie, Vertrag, Versicherung und Kostenübernahme prüfen → Angebot/Auftrag → Termin mit Betroffenen → Leistung und Nachweise → Rechnung und Erstattung → fachliche Abnahme/Nachkontrolle → Abschluss. Verdacht nicht als bestätigte Ursache darstellen. Eingehende Zusatzmeldungen an aktiven Schaden verknüpfen; gemeinsame Ursache nur nach menschlicher Prüfung bestätigen. Wiedereröffnung bei erneuter Störung; Kostenbezug erhalten.

**UI:** Schadensliste nach Objekt/Gefahr/Status, Karte/Plan soweit vorhanden, Schadensakte, Kommunikationsverlauf, Aufträge, Kosten/Erstattungen, Fotovergleich und Status für Bewohner. Außenstehende sehen keine fremden Wohnungsschäden.

**Links:** OPS-04/05/06/07, TEC-01/03/05, SUP-02/03/04, FIN-05, INT-07/13/14/17. Nutzen: schneller Abschluss und Ursachen statt Symptombehandlung.

**Abnahme:** Drei Wasser-/Feuchtigkeitsmeldungen über zwei Geschosse; gemeinsame Untersuchung, getrennte Portalsicht; Versicherungsfall mit Teilerstattung; Wiedereröffnung bei erneutem Schaden; keine automatische Kostenverteilung ohne Freigabe.


## TEC-05 | Notfälle und Bereitschaft

**Bezug zum ursprünglichen Katalog:** Abschnitt 5.5.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Start → Notfallzentrale / Bereitschaft

**Bedienablauf:**

1. Gefahr erfassen, geeigneten Notfallhinweis und menschliche Eskalation sofort auslösen, Bereitschaft und Ersatzkontakt gemäß Plan verständigen, Reaktionszeit und Maßnahmen dokumentieren.

**Aufbau des Arbeitsbereichs:** Reduzierte mobile Notfallansicht mit Objektadresse, relevanten Kontakten, Absperr-/Notfallinformationen für berechtigte Personen, Eskalationsstatus und Zeitlinie.

**Praxisbeispiel:** Bei einem gemeldeten akuten Wasserrohrbruch wird die Bereitschaft verständigt; bei fehlender Bestätigung greift der nächste Kontakt. Fachkräfte bestimmen weitere Maßnahmen.

**Wichtige Prüfungen und Grenzen:** Bei Gefahr keine KI- oder Verwaltungsfreigabe abwarten; Ausfallplan und offline zugängliche freigegebene Notfallkontakte.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Objektbezogene Notfallpläne, verifizierte Notruf-/Bereitschaftskontakte, Bereitschaftszeiten/Vertreter, Gewerke, Absperrpositionen (nur berechtigte Rolle), Evakuierungs-/Sicherheitsinformationen, Eskalationsstufen, Zeitstempel, Quittierung, Betroffenenliste und Kommunikationsplan. Notfallkanäle müssen auch bei Ausfall der Webanwendung erreichbar sein; öffentliche Notrufinformationen unabhängig vom Login anzeigen.

**Ablauf:** Meldung → bei Gefahr sofort geeignete Notfallhinweise und Eskalation an Mensch/Einsatzstelle; KI niemals als Gatekeeper → diensthabenden Mitarbeiter und geeigneten Dienstleister benachrichtigen → Bestätigung mit Timeout → nächster Kontakt bei Nichterreichbarkeit → Sofortauftrag nur im Rahmen genehmigter Notfallvollmacht → betroffene Bewohner informieren → Ereignislog → Schadens-/Versicherungsfall und Nachbereitung. Fallback bei nicht erreichbarer SMS/Telefon-API; sichere offline verfügbare Kontaktliste. Keine sensiblen Schließ-/Absperrdetails unbefugt veröffentlichen.

**UI:** Notfallaufnahme, Bereitschaftsplan, Echtzeitstatus mit letztem Kontaktversuch, Verantwortlicher und Fallback, Ereignisbericht.

**Links:** OPS-01/04/05, TEC-04, SUP-01/03/04, LEG-05, PORT-01/02, INT-06. Nutzen: schnelle Eskalation ohne Verantwortungsunklarheit.

**Abnahme:** Simulierte dringende Meldung außerhalb Geschäftszeiten, erster Dienstleister nicht erreichbar, Provider ausgefallen; Fallback und Quittierung funktionieren; keine tatsächlichen Notrufe in Testumgebung; kritische Meldung nie nur als normale E-Mail warten lassen.


## TEC-06 | Sanierungen und Bauprojekte

**Bezug zum ursprünglichen Katalog:** Abschnitt 5.6.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Projekte → Sanierungen → Projektcockpit

**Bedienablauf:**

1. Maßnahme und Ziel erfassen.
2. Leistungsumfang, Kosten, Zeitplan, Finanzierung und Angebote vorbereiten.
3. Beschluss verknüpfen.
4. Aufträge, Nachträge, Teilrechnungen, Abnahme und Mängel verfolgen.

**Aufbau des Arbeitsbereichs:** Projektcockpit mit Meilensteinen, Budget gebunden/verbraucht/prognostiziert, Gantt, Entscheidungsliste, Nachträge, Baufortschritt, Abnahme und Garantie.

**Praxisbeispiel:** Eine Fassadensanierung erhält drei Angebote, Beschluss und freigegebenes Budget. Ein Nachtrag erhöht die Prognose, aber erst nach Freigabe die Auftragsbindung.

**Wichtige Prüfungen und Grenzen:** Keine Vergabe ohne Mandat/Freigabe; Nachträge getrennt versionieren; keine Schlusszahlung allein wegen Fortschrittsanzeige.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Projekt mit Mandats-/Objektbezug, Projektleiter, Anlass/Zustandsbefund, Maßnahmenumfang, Leistungsverzeichnis, Kostenschätzung, Budget/Beschluss, Finanzierungsvarianten, Förderfall, Phasen/Meilensteine/Abhängigkeiten, Angebote, Verträge, Aufträge, Nachträge, Teil-/Schlussrechnungen, Baufortschritt, Protokolle, Mängel, Abnahme, Garantie/Gewährleistung. Bestehendes Projektmodul um diese fachlichen Attribute erweitern.

**Workflow:** Bedarf → Varianten → Kostenschätzung → Ausschreibung/Angebote → rechtlich erforderliche Beschluss-/Mandatsfreigabe → Finanzierung gesichert → Auftragsvergabe → Terminplan → Leistung/Nachträge mit Kosten-/Terminwirkung → Teilrechnungen gegen Leistung und bisherigen Abschlagszahlungen → Abnahme/Mängelliste → Schlussrechnung (Abzüge und genehmigte Nachträge berücksichtigen) → Gewährleistungsfristen und Nachprüfung → Projektabschluss. Keine automatische Vergabe allein aufgrund Abstimmung oder niedrigstem Preis. Genehmigtes Budget plus Änderungen getrennt; Verpflichtungen und Ist-Kosten mit FIN-09 abgleichen.

**UI:** Projektübersicht, Gantt/Meilensteine, Budget vs. Ist vs. Commitments, Angebotsvergleich, Fortschrittsberichte, Änderungsanträge, Fotodokumentation, Abnahme, Eigentümeransicht mit freigegebenen Informationen.

**Links:** FIN-05/08/09/12, LEG-02/03, SUP-02/03, TEC-01/03/04, INT-04/08/11/13/18/23. Nutzen: Kosten- und Terminsteuerung, vollständige Nachweise.

**Abnahme:** Zwei Angebote, erforderlicher Beschluss, Nachtrag über Budget, Teil-/Schlussrechnung, offene Abnahmemängel, Garantiefristen; Überschreitung verlangt Freigabe, bereits gezahlter Abschlag nicht doppelt verrechnet.


## TEC-07 | Schlüssel, Schließsysteme und Zutritt

**Bezug zum ursprünglichen Katalog:** Abschnitt 5.7.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Technik → Schlüssel → Ausgabe/Rückgabe

**Bedienablauf:**

1. Schlüsseltyp und Stückzahl erfassen, Objekt und Berechtigung prüfen, Empfänger und Rückgabefrist wählen, Übergabe bestätigen.
2. Rückgabe oder Verlust dokumentieren.

**Aufbau des Arbeitsbereichs:** Schließplan, Inventarliste, ausgegebene Schlüssel, fällige Rückgaben und Protokolle; digitale Rechte mit Ablauf und Widerrufsstatus.

**Praxisbeispiel:** Ein Installateur erhält einen Technikraumschlüssel für einen Auftrag. Nach Auftragserledigung wird die Rückgabe nachverfolgt.

**Wichtige Prüfungen und Grenzen:** Generalschlüssel und Schließdaten besonders schützen; digitaler Zutritt nur mit genehmigter Integration, keine pauschalen Bewohnerrechte.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Schließanlage, Schlüssel-ID/Typ/Seriennummer, physischer Bestand, zugehörige Tür/Objekt/Einheit, Sicherheitsstufe, berechtigte Person/Unternehmen, Ausleih-/Übergabezeit, Rückgabefrist, Signatur/Nachweis, Verlust, Ersatz und Zutrittsberechtigung mit Gültigkeit. Schlüsselnummern und Schließpläne besonders schützen, keine vollständige Generalschlüsselstruktur im Bewohnerportal.

**Workflow:** Bestellung/Inventarisierung → Übergabe an verifizierte Person → Empfangsnachweis → Erinnerung → Rückgabe/Bestandsabgleich; Verlust → Sicherheitsbewertung und Folgeauftrag; zeitlich begrenzter digitaler Zutritt via autorisiertem Provider → Widerruf bei Ablauf/Ende Mandat/Auftrag. Berechtigungen nicht aus bloßer Kontaktzuordnung ableiten; regelmäßige Inventur. Offline-Übergabe mit Sync und Konfliktprüfung.

**UI:** Schlüsselliste, Ausleihen, Historie, Inventur, Übergabeprotokoll und Verlustmeldung. Links: RENT-02, OPS-03/06, TEC-01, SUP-03, PORT-03/04. Nutzen: Sicherheit, Nachvollziehbarkeit.

**Abnahme:** Handwerkerschlüssel mit Frist und Verlustfall; digitaler Zugang nach Ablauf widerrufen; Mieter sieht keine Generalschlüsselnummern; Bestand stimmt mit Übergaben überein.


## TEC-08 | Zähler, Energie, PV und IoT

**Bezug zum ursprünglichen Katalog:** Abschnitt 5.8.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Technik → Energie & Zähler → Messpunkt

**Bedienablauf:**

1. Messpunkt und Zählertyp erfassen.
2. Einbau, Einheit, Zählerstand und Quelle dokumentieren.
3. Messwerte importieren, Plausibilität prüfen, Verbrauch vergleichen und Prüfhinweis erzeugen.

**Aufbau des Arbeitsbereichs:** Zeitreihen, Verbrauch je Zeitraum, Datenlücken, Zählerwechsel, Eich-/Prüffristen, Energieausweis, PV-Erträge und Energiegemeinschaften soweit konfiguriert.

**Praxisbeispiel:** Ein Wasserzähler zeigt ungewöhnlichen Nachtverbrauch. System erstellt Prüfhinweis mit Zeitraum und Datenqualität; keine automatische Absperrung.

**Wichtige Prüfungen und Grenzen:** Messwertfehler und fehlende Daten sichtbar; keine personenbezogene Überwachung oder sicherheitskritische Fernsteuerung.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Zähler-ID/Seriennummer, Typ (Strom/Wasser/Gas/Wärme/Warmwasser), Maßeinheit, Multiplikator, Standort/Einheit, Haupt-/Subzählerrelation, Einbau-/Ausbaudatum, Eich-/Prüffrist, Messwert, Erfassungszeit, Quelle (manuell, Foto, Provider, IoT), Qualität/Schätzung, Zählerwechsel/Überlauf, Tarif. Energieausweis mit Ausstell-/Gültigkeitsdatum, Kennzahlen und Quelle; PV, Speicher, Wallbox, Erzeugung/Eigenverbrauch/Einspeisung; Energiegemeinschaft/Teilnehmer/Zählpunkt, Gültigkeit, Abrechnungsmodell und Provider. Nicht automatisch eigenständige Stromabrechnungsrolle annehmen; rechtlich und technisch zulässige Datenflüsse prüfen.

**Workflow:** Messwert erfassen/importieren → Einheit und Zeitraum normalisieren → Foto-OCR mit Bestätigung → Dedupe → Differenz und Plausibilität → bei Zählerwechsel Schluss-/Anfangswert separat → Abweichungswarnung (z. B. Dauerverbrauch) → manuelle Klärung/Schadensprüfung → freigegebene Daten an FIN-07. Smart-Meter-/IoT-Verbindungen mit Messintervall, Offline-Lücken, API-Ausfall und begrenzter Speicherung; keine Überwachung individueller Anwesenheit. Energiekennzahlen (kWh/m², Kosten, CO₂) mit Berechnungsbasis, Zeitraum und Emissionsfaktorversion; witterungsbereinigt nur bei vorhandenen geeigneten Daten. Gültigkeit Energieausweise überwachen; Förderungsvorschlag INT-18.

**UI:** Zählerregister, Ableseauftrag, Portal-Selbstmeldung, Verbrauchsverlauf, Anomalien, Energieübersicht, PV-/Energiegemeinschaftsreport, Datenqualität. Optional standardisierte Gebäudemanagement-/IoT-Adapter; keine Live-Verbindungen vortäuschen.

**Links:** FIN-07/09, TEC-01/04, LEG-03/05, PORT-01/02, INT-02/03/09/18. Nutzen: Verbrauchskontrolle, frühzeitige Leckagehinweise, Energieplanung.

**Abnahme:** Zählerwechsel, fehlende Werte, doppelte Provider-Meldung, plausibler Dauerverbrauch und Fehlalarm; Verbrauch nicht negativ; geschätzte Daten markiert; Zugriff auf personenbezogenen Verbrauch korrekt beschränkt.

# 06 / Dienstleister, Einkauf und Versicherungen


## SUP-01 | Dienstleister- und Lieferantenakte

**Bezug zum ursprünglichen Katalog:** Abschnitt 6.1.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Einkauf → Dienstleister → Firmenakte

**Bedienablauf:**

1. Firma über CRM auswählen, Gewerke, Einsatzgebiet, Konditionen, Qualifikation, Versicherungsnachweis und Rahmenvertrag ergänzen.
2. Objektzuordnung und Notfallkontakt definieren.

**Aufbau des Arbeitsbereichs:** Liste nach Gewerk, Region, Vertrag und Verfügbarkeit; Firmenakte mit Aufträgen, Rechnungen, Reaktionszeiten, Reklamationen und ablaufenden Nachweisen.

**Praxisbeispiel:** Bei einem Heizungsschaden stehen nur passende und berechtigte Fachfirmen zur Auswahl; ein abgelaufener Versicherungsnachweis erscheint als Warnung.

**Wichtige Prüfungen und Grenzen:** Bankdatenänderungen gesondert verifizieren; Bewertungen anhand nachweisbarer Aufträge, keine versteckten Provisionen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Bestehendes Firmen-/Kontaktmodell, Gewerke, Ansprechpartner, Einsatzgebiet, Notdienst, Verfügbarkeit, Gewerbeberechtigung/Qualifikation, Haftpflichtnachweis/Gültigkeit, Rahmenvertrag, Preise (Stunde/Anfahrt/Zuschläge/Material), Steuerdaten, verifizierte Bankverbindung, zugeordnete Objekte/Anlagen, Aufträge/Rechnungen/Reklamationen, Interessenkonflikte. Bewertung ausschließlich sachliche Leistung mit Evidenz, Stichprobengröße, Zeitraum; keine personenbezogene diskriminierende Bewertung.

**UI:** Lieferantenakte, Gewerk-/Gebietsfilter, Qualifikations-/Versicherungsablauf, Preisverlauf, Auftrags-/Rechnungshistorie, Bewertung und Reklamationen. Vorschlagsliste nach Eignung, Verfügbarkeit, Vertrag, Region, Preis und dokumentierter Leistung; fehlende Nachweise sichtbar.

**Logik:** Sperren für abgelaufene zwingende Qualifikation, unbestätigte Bankdaten nur Zahlungssperre; Objektzulassung, Interessenkonflikt und Freigabe prüfen. Änderungen der Konditionen versionieren, damit alte Rechnungsprüfung reproduzierbar bleibt. Auswertung aus tatsächlichen Aufträgen (Annahme-/Reaktionszeit, Termintreue, Mängel, Reklamationen, Dokumentationsqualität) mit Mindeststichprobe; kein verstecktes Provisionsranking.

**Links:** OPS-03/07, TEC-02/04/06, SUP-02/03/04, FIN-04/05, INT-08/16/23. Nutzen: passende und nachvollziehbar ausgewählte Dienstleister.

**Abnahme:** Zwei Firmen mit unterschiedlichen Gewerken und abgelaufener Versicherung; Vorschläge erklären Eignung, unzulässiger Auftrag wird blockiert oder fachlich zur Prüfung gestellt; Bankänderung löst FIN-04 aus.


## SUP-02 | Ausschreibung, Angebotsvergleich und Vergabe

**Bezug zum ursprünglichen Katalog:** Abschnitt 6.2.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Einkauf → Ausschreibungen → Neue Anfrage

**Bedienablauf:**

1. Leistungsverzeichnis mit Mengen und Kriterien erstellen.
2. Firmen auswählen.
3. Angebote einholen und Fristen verfolgen.
4. Positionen normalisieren, Rückfragen klären, Vergabe begründen und freigeben.

**Aufbau des Arbeitsbereichs:** Matrix mit Position, Menge, Einheit, Preis, enthalten/fehlend, Lieferzeit, Garantie und Kriterien; Angebotsversionen und Entscheidungsvorlage.

**Praxisbeispiel:** Das nominell billigste Angebot enthält keine Entsorgung. Vergleich zeigt die Lücke und fordert Klärung vor Vergabe an.

**Wichtige Prüfungen und Grenzen:** Fehlende Position nie als null rechnen; anwendbare Angebotseinholungspflichten und Ausnahmen dokumentieren.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Ausschreibung, Auftraggeber/Buchungskreis/Objekt, Leistungsbeschreibung/standardisierte Positionen (Menge, Einheit, Qualität, Nebenleistungen), Angebotsfrist, Firmen, Einladung/Antwort, Angebotsversion, Netto/Steuer/Brutto, Liefer-/Ausführungszeit, Garantie, Bedingungen, Ausschlüsse, Gültigkeit, Vergleichsmatrix, Entscheidung, Begründung, Beschluss/Freigabe. WEG-Erfordernis für mehrere Angebote bei größeren Erhaltungs-/Verbesserungsarbeiten fachlich versioniert prüfen, keine pauschale Wertgrenze erfinden. Ausnahmen nur soweit tatsächlich zulässig und dokumentiert.

**Workflow:** Leistungsverzeichnis → geeignete Firmen auswählen → gleiche Informationsgrundlage versenden → Frist/Erinnerung → Angebote erfassen/OCR → Positionen normalisieren und manuell bestätigtes Mapping → fehlende/abweichende Positionen markieren → Vergleich auf gleichem Umfang inkl. Steuern, Zuschlägen, Gewährleistung und Laufzeit → Rückfragen/Nachträge → Beschluss-/Mandatsprüfung → Vergabeentscheidung begründen → Auftrag mit genehmigter Angebotsversion. Vertrauliche Konkurrenzangebote nur intern; keine automatische Weitergabe.

**UI:** Ausschreibungsakte, Einladungsstatus, Side-by-side Angebotsvergleich mit Originalreferenz, Pflichtangebote-Check, Kosten-/Terminvergleich, Freigabedialog, PDF-Entscheidungsvorlage. Fehlende Position niemals als null Euro behandeln; optional Szenariopreis klar als Schätzung kennzeichnen.

**Links:** SUP-01/03, TEC-06, FIN-05/09, LEG-02/05, INT-08/16/23. Nutzen: vergleichbare Preise, dokumentierte Vergabe.

**Abnahme:** Angebote mit unterschiedlichen Einheiten, fehlender Entsorgung und abgelaufener Bindefrist; Vergleich ist nachvollziehbar, unvollständiger Umfang warnend, gesetzlich notwendige Freigabe blockiert Vergabe bis erfüllt.


## SUP-03 | Auftragsabwicklung und Handwerkerportal

**Bezug zum ursprünglichen Katalog:** Abschnitt 6.3.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Aufträge → Arbeitsauftrag → Portalansicht

**Bedienablauf:**

1. Aus Schaden oder Wartung Auftrag erzeugen, Leistung, Budget, Termin und Kontakte prüfen, freigeben und versenden.
2. Firma nimmt an, schlägt Termin vor, lädt Leistungsnachweis und Zusatzantrag hoch.
3. Verwalter kontrolliert.

**Aufbau des Arbeitsbereichs:** Interne Auftragsakte mit Freigabe, Status, Auftragswert, Nachträgen, Termin und Rechnung; externe mobile Ansicht nur mit freigegebenem Leistungsumfang und Kontakt.

**Praxisbeispiel:** Der Installateur meldet zusätzliche Arbeit; der Verwalter prüft Mehrkosten und genehmigt einen Nachtrag, bevor die Rechnung den höheren Preis enthält.

**Wichtige Prüfungen und Grenzen:** Keine Zugriffsmöglichkeit auf andere Aufträge; Auftragsannahme, Leistungserbringung und Abnahme getrennt führen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Auftragsnummer, Objekt/Anlage/Einheit, Vorgang/Projekt, Auftraggeber, Dienstleister, Angebots-/Vertragsversion, Leistungspositionen, Höchstbetrag/Steuer, Freigabe/Vollmacht, Terminfenster, Ansprechpartner vor Ort, Zugangshinweise nur berechtigt, Annahme/Absage, Arbeitsstunden/Material, Regiebericht, Fotos, Zusatzarbeiten, Unterschrift, Leistungsnachweis, Abnahme, Rechnung, Reklamation. Auftragsstatus getrennt von Vorgang und Zahlungsstatus.

**Ablauf:** Entwurf → Budget-/Vertrags-/Zuständigkeitsprüfung → Freigabe → Versand → Annahme/Absage → Terminabstimmung → Durchführung → Zusatzarbeit beantragen (Umfang/Betrag, Freigabe vor Leistung außer genehmigtem Notfall) → Fertigmeldung → Nachweis → sachliche Abnahme → Rechnung → Zahlung → Gewährleistungsüberwachung. Bei Absage/fehlender Antwort Eskalation und Auswahl Ersatzfirma; nie zwei verbindliche Aufträge unbeabsichtigt für dieselbe Leistung. Terminänderung an betroffene Bewohner, sofern erlaubt.

**Portal:** Sicherer Zugriff via Konto oder kurzlebige auftragsgebundene Einladung; Auftragsliste, Annahme, Terminvorschlag, Kontakt vor Ort, Leistungsbeschreibung, Navigation, Upload, Stunden/Material, digitale Empfangs-/Leistungsbestätigung, Rückfrage, Zusatzarbeit, Rechnung. Kein Zugriff auf Objektfinanzen, andere Firmenangebote, fremde Schäden oder unnötige Bewohnerdaten. Ablauf/Widerruf nach Auftrag.

**Links:** OPS-04/05/06, TEC-02/04/06/07, SUP-01/02/04, FIN-05/09, PORT-03/04, INT-13/16. Nutzen: weniger Rückfragen und belastbarer Leistungsnachweis.

**Abnahme:** Auftrag an Firma A, Firma B darf nicht lesen; Zusatzbetrag überschreitet Limit und blockiert Genehmigung; fehlender Nachweis verhindert endgültigen Abschluss; doppelte Fertigmeldung erzeugt keinen zweiten Auftrag oder Beleg.


## SUP-04 | Versicherungen und Schadenerstattung

**Bezug zum ursprünglichen Katalog:** Abschnitt 6.4.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Versicherungen → Polizzen / Schäden

**Bedienablauf:**

1. Polizze, Deckungszeitraum, Selbstbehalt und Klauseln erfassen.
2. Schaden zuordnen, Meldung und Unterlagen vorbereiten, Erstattungsentscheidung und Zahlungen erfassen, Restanspruch prüfen.

**Aufbau des Arbeitsbereichs:** Schadenerstattungsakte mit Schaden, Polizze, Fotos, Rechnungen, Gutachten, gemeldetem/anerkanntem/bezahlt­em Betrag, Selbstbehalt und Wiedervorlage.

**Praxisbeispiel:** Von einer Reparaturrechnung werden zunächst nur Teile erstattet. System zeigt erwarteten offenen Rest getrennt von bestätigter Leistung.

**Wichtige Prüfungen und Grenzen:** Keine Deckungszusage aus KI; tatsächlicher Zahlungseingang über Bankabgleich.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Polizze, Versicherer/Makler, Versicherungsnehmer, Objekt/Gefahren/Deckung, Versicherungssumme, Prämie, Selbstbehalt, Ausschlüsse, Laufzeit, Kündigung/Indexierung, Vertragsversion. Schadenakte mit Schadendatum/Meldedatum, Fristen, Ursache/Verdacht, Betroffenen, Fotos/Gutachten, Deckungsanfrage, Schaden-/Polizzennummer, Aufwand/Rechnungen, Forderung/erwartete Erstattung, Entscheidung, Selbstbehalt, Teil-/Schlusszahlungen, Ablehnungsgrund, Rechtsfall. Nicht versicherte Kosten und unbekannte Deckung getrennt.

**Workflow:** Schaden erfassen → passende Polizzen/Klauseln vorschlagen → Deckung und Meldefrist fachlich prüfen → Meldungsentwurf/Freigabe → Versand/Nachweis → Versicherer-Rückfragen/Gutachter → Maßnahmen/Belege → Anspruchs-/Erstattungsabgleich → Zahlungseingang FIN-04 → offene Differenzen nachverfolgen → Abschluss erst mit nachvollziehbarer Erledigung oder bewusster Ausbuchung. Keine Zusage an Bewohner, dass ein Schaden versichert sei, bevor Deckung geklärt ist. Vertragsvergleich bei Ablauf; mögliche Unterversicherung nur Prüfhinweis anhand dokumentierter Bewertungsgrundlage.

**UI:** Polizzenakte, Ablaufübersicht, Schadenpipeline, offene Erstattungen mit Aging, Soll-/Ist-Abgleich, Schadenquote je Objekt/Polizze, Dokumentenpaket für Versicherer. INT-12 berücksichtigt Erstattung nur als Szenario nach Wahrscheinlichkeit/Verbindlichkeit, nicht als sicheren Kontostand.

**Links:** OPS-07, TEC-04/05/06, FIN-03/04/05/09, LEG-03/04, INT-02/12/13/21. Nutzen: weniger versäumte Ansprüche und offene Erstattungen.

**Abnahme:** Schaden mit zwei Rechnungen, Selbstbehalt, Teilzahlung und abgelehnter Position; offene Differenz sichtbar und nach Klärung nachvollziehbar geschlossen; kein doppelter Erstattungsimport; Portal zeigt keine fremden Schäden.

# 07 / Eigentümerverwaltung, Recht und Compliance


## LEG-01 | Eigentümer, Anteile und Mandate

**Bezug zum ursprünglichen Katalog:** Abschnitt 7.1.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Recht → Eigentümergemeinschaften → Eigentümerliste

**Bedienablauf:**

1. Eigentümerbeziehung mit Anteil, Einheit, Gültigkeit, Erwerbsnachweis und Zustelladresse erfassen.
2. Vollmacht hinzufügen.
3. bei Wechsel Auswirkungen vor Freigabe ansehen.

**Aufbau des Arbeitsbereichs:** Stichtagsbezogene Eigentümerliste mit Anteilen, Vollmachten, Stimmrecht, offenen Fällen und Historie; Rechtsträger und Mandat separat.

**Praxisbeispiel:** Ein Eigentümerwechsel wird zum bestätigten Stichtag eingetragen. Vergangene Versammlungsstimmen bleiben unverändert, zukünftige Portalrechte werden angepasst.

**Wichtige Prüfungen und Grenzen:** Unklare Anteile oder Vertretung zur Klärung markieren; keine pauschale Rückdatierung.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Rechtsträger Eigentümergemeinschaft, Verwaltungsvertrag und Vertretungsumfang, Liegenschaft, Einheit, Eigentümerbeziehung (Anteil exakt, Nutzwert, Gültigkeit, Grundbuch-/Vertragsquelle, Status), Eigentümerpartnerschaft, Zustelladresse, Vertreter/Vollmacht, Stimmrechtsausschluss-Fall, Konten/Forderungen, individuelle Schlüssel/Vereinbarungen, Beirat. Unterscheide tatsächliche Eigentums-/Rechtsstellung von bloßem ERP-Kontaktstatus; Stichtag und Beleg erforderlich.

**Workflow:** Eigentümerwechsel mit Datums-/Nachweisprüfung → Anteilsprüfung → Betroffene Verträge, Konten, Vorschreibungen, Abrechnung und Stimmrechte analysieren → Rechts-/Finanzfreigabe → gültige neue Relation → Portalzugriff zeitlich umstellen → Information und Übergabe nach Regel. Historische Forderungen nicht automatisch auf Erwerber umbuchen; rechtliche Zuordnung separat prüfen. Wechsel der Verwaltung mit Mandatsumfang, Konten und Zugriffsgrenzen.

**UI:** Eigentümerliste je Objekt/Stichtag, Anteilsübersicht, Vollmacht, offene Forderungen, Beschlüsse, Abrechnungen, Wechselassistent, Mandatsakte. Vollständigkeit und Summe der Anteile zeigen, Widersprüche zur Grundbuchquelle markieren.

**Links:** OPS-02/03/07, FIN-02/06/08/10/12, LEG-02/03, PORT-02, ENT-03. Nutzen: korrekte Zustellung, Stimmrechte und Forderungen.

**Abnahme:** Verkauf während Abrechnungsperiode, Eigentümerpartnerschaft und Vertretung; vergangene Abstimmung bleibt unverändert; neue Portalrechte gelten nur ab berechtigtem Zeitpunkt; finanzielle Zuordnung nach freigegebener Regel.


## LEG-02 | Versammlungen, Beschlüsse und Umsetzung

**Bezug zum ursprünglichen Katalog:** Abschnitt 7.2.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Recht → Versammlungen → Neue Versammlung

**Bedienablauf:**

1. Termin, Tagesordnung und Beschlussvorschläge erfassen.
2. Empfänger und Zustellweg prüfen.
3. Einladungen erstellen.
4. Vollmachten, Teilnahme und Stimmen dokumentieren.
5. Mehrheitsberechnung und Bekanntgabe prüfen.
6. Umsetzung zuweisen.

**Aufbau des Arbeitsbereichs:** Versammlungsassistent mit Fristen, Teilnehmern, Stimmanteilen, Beschlussstatus, Protokoll, Nachweisen, Anfechtungsfrist und Maßnahmenliste.

**Praxisbeispiel:** Eine Heizungssanierung wird zur Abstimmung gestellt. Die geprüfte Mehrheitslogik zeigt beide maßgeblichen Alternativen; nach Voraussetzungen wird ein Projekt angelegt.

**Wichtige Prüfungen und Grenzen:** Stimmen nach gültigem Recht und Zeitpunkt, nicht nach Kopfzahl; unklare Vollmachten blockieren Ergebnisfreigabe; digitale Abstimmung nur zulässig konfigurieren.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Versammlung/Abstimmung mit Objekt, Art (Präsenz/Hybrid/schriftlich/Umlauf soweit zulässig), Termin, Ort, Tagesordnung, Anträge, Unterlagen/Angebote, Einladungs-/Zustellliste, Eigentümerstichtag, Vertreter und Vollmachten, Anwesenheit, Stimmberechtigungsgrundlage, Stimmen je Antrag (ja/nein/enthalten/ungültig/nicht abgegeben), Ausschlüsse, Regelversion, Beschlusstext/Ergebnis, Bekanntmachung/Anschlag, Nachweis, Anfechtungsfrist, Umsetzungsstatus.

**Workflow:** Termin und Tagesordnung → gesetzliche Einladungsanforderungen/Fristen prüfen → Empfängerkreis aus Stichtag und Zustellregeln erzeugen → Einladungen/Unterlagen zustellen und Nachweise erfassen → Teilnehmer/Vollmachten kontrollieren → Anträge einzeln abstimmen → Mehrheitsberechnung aus exakten Anteilen und maßgeblichem WEG §24 inkl. alternativer Mehrheitsvariante/Mindestanteile, Ausschlüssen und rechtlich korrektem Nenner nach aktueller geprüfter Regel → Ergebnisvorschau mit vollständigem Rechenweg → fachliche Freigabe → Protokoll/Beschlusstext → gesetzlich erforderliche Bekanntgabe (Portal allein nicht generell ausreichend) → Fristenmonitor → Umsetzung nur nach Vorliegen der rechtlichen und mandatsbezogenen Voraussetzungen. Anfechtung/gerichtliches Verfahren separat erfassen; keine pauschale Annahme, dass jeder Beschluss automatisch sofort oder erst nach Fristablauf umgesetzt werden darf. Beschlussänderung als neuer Beschluss, Historie erhalten.

**UI:** Versammlungsassistent, Agenda/Einladungen, Teilnehmerliste, Vollmachten, Stimmabgabe mit Identitätsprüfung und Nachweis, Zwischen-/Endergebnis nur soweit passend, Ergebnisberechnung, Protokoll, Beschlusssammlung, Anfechtungs-/Umsetzungsübersicht. Alternative analoge Stimmabgabe und Erfassung nachweisbar; keine Doppelstimme durch Portal plus Papier. Rechtliche Klassifikation je Antrag (ordentliche/außerordentliche Verwaltung etc.) fachlich prüfen.

**Links:** LEG-01/03/04/05, OPS-04/05/06, TEC-06, FIN-08/09/02, SUP-02, PORT-02, INT-05/25. Nutzen: nachvollziehbare Beschlussfassung und Umsetzung.

**Abnahme:** Referenzfälle für beide gesetzlich zulässigen Mehrheitsvarianten, exakte Grenzwerte, Enthaltung, Ausschluss, Eigentümerpartnerschaft, Vertreter, doppelte Stimmabgabe, Eigentümerwechsel, verspätete Stimme, Zustellfehler und gerichtliche Anfechtung. Ergebnisse durch österreichischen Juristen prüfen. Jede spätere Berechnung anhand des damaligen Stimmregisters reproduzierbar.


## LEG-03 | Fristen, Zustellung und Rechtsregister

**Bezug zum ursprünglichen Katalog:** Abschnitt 7.3.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Recht → Fristenkalender → Fristakte

**Bedienablauf:**

1. Fristtyp, auslösendes Ereignis, Datum, Regelversion, zuständige Person und Zustellnachweis auswählen.
2. Termin berechnen lassen.
3. bei Änderung neu prüfen.

**Aufbau des Arbeitsbereichs:** Kalender mit Rechtsfrist, interner Vorfrist und Eskalation; Quelle, Berechnungsweg, Nachweis und Verantwortlicher; Filter ungeklärt/überfällig.

**Praxisbeispiel:** Nach Bekanntgabe eines Beschlusses erfasst der Verwalter das relevante Ereignis und dessen Nachweis. System berechnet die passende Frist nach freigegebener Regel.

**Wichtige Prüfungen und Grenzen:** Keine Frist aus bloßer E-Mail-Sendezeit ableiten, wenn anderes Ereignis maßgeblich ist; Rechtsprüfung bei Sonderfällen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Fristtyp, Rechtsquelle/Paragraph/Fassung, Rechtsregime, Trigger (Abrechnungsende, Einladung, Anschlag, Zustellung, Vertrag, Schaden etc.), maßgebliches Datum, Berechnungsregel/Feiertagslogik, Fristbeginn/-ende, Zustellart/Nachweis, Verantwortlicher/Vertreter, Vorwarnungen/Eskalationen, Status, Ausnahme, Prüfer. Fristenliste: WEG-Jahresabrechnung, Vorausschau, Versammlung/Einladung, Beschlussanfechtung, MRG-BK-Abrechnung, Mietbefristung/Wertsicherung/Kündigung, Gewährleistung/Verjährung, Vorzugspfandrecht, Versicherungs-/Gerichts-/Behörden-/Förder-/Steuer-/Datenschutzfristen, Energieausweise. Nicht jede Regel gilt für jedes Objekt.

**Fachliche Startpunkte zur Verifikation:** WEG §§20, 24, 25, 31, 34; MRG insbesondere §§15 ff., 21 und anwendbare Nebenvorschriften; HeizKG; ABGB; MieWeG und Übergangsrecht; DSGVO/DSG, BAO/UGB soweit anwendbar, EAVG sowie landesrechtliche Bau-/Aufzugs-/Sicherheitsvorschriften. Die vorangehende Funktionsanalyse nennt u. a. 6 Monate für WEG-Jahresabrechnung, 30. Juni für bestimmte MRG-Jahrespauschalabrechnungen, Vorausschau bis Ende der Abrechnungsperiode, grundsätzlich zweijährige WEG-Versammlung, zwei Wochen Einladung und einen Monat bestimmte Beschlussanfechtungen. Das sind Prüfhinweise, keine unbesehen zu übernehmenden universellen Fristen. Offizielle Rechtsquelle (RIS, EU EUR-Lex, zuständige Landesstellen), genaue Geltungsbedingungen und fachliche Freigabe hinterlegen.

**Workflow:** Fachereignis erzeugt Frist → versionierte deterministische Berechnung → Vorschau/Rechtsprüfung bei Unklarheit → Erinnerung/Eskalation → Erledigungsnachweis → Abschluss; Korrektur Triggerdatum löst Neuberechnung mit Audit aus. Zustellung: Versandart, Empfänger, Adresse zum Zeitpunkt, Versand-/Zugangs-/Anschlagdatum und Beleg getrennt; fehlender Zustellnachweis nicht als rechtlich wirksame Zustellung fingieren. Fristverletzung bleibt sichtbar und erzeugt Risikofall statt stiller Verlängerung.

**UI:** Rechtskalender und Fristenliste je Objekt/Portfolio, Rechtsquellen und Regelversionen, Zustellnachweise, Ausnahmen, Eskalationen, Prüffälle.

**Links:** alle Rechts-/Finanz-/Technikmodule, OPS-05/06/07, BASE-06, INT-05/20/21. Nutzen: Fristen nicht im Kopf behalten müssen.

**Abnahme:** Monatsende, Schaltjahr, Wochenende/Feiertag, Zustellung vs. Versand, mehrere Anfechtungsarten, abweichendes Geschäftsjahr, Fristkorrektur; jeweils freigegebene fachliche Referenzergebnisse. Fehlende Rechtsgrundlage erzeugt Prüfaufgabe statt falscher Sicherheit.


## LEG-04 | Rechtsfälle und Beweismappe

**Bezug zum ursprünglichen Katalog:** Abschnitt 7.4.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Recht → Rechtsfälle → Fallakte

**Bedienablauf:**

1. Falltyp, Parteien, Aktenzeichen, Anwalt, Streitbetrag und Fristen erfassen.
2. Originalbelege und Kommunikation verknüpfen.
3. Beweismappe mit Auswahl erstellen.
4. Ausgang dokumentieren.

**Aufbau des Arbeitsbereichs:** Chronologie, Forderungsentwicklung, Fristen, Beweismittel, Kosten, Rückstellungen, Schriftsätze und Zugriffskontrolle.

**Praxisbeispiel:** Eine strittige Forderung wird an den Rechtsanwalt übergeben. Freigegebene Unterlagen werden geordnet mit Quellen und Zeitpunkten exportiert.

**Wichtige Prüfungen und Grenzen:** Nur erforderliche Beweismittel exportieren; keine automatische Rechtsentscheidung oder unkontrollierter Versand.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Aktenzeichen, Objekt/Rechtsträger/Verfahrensparteien, Rechtsanwalt, Gericht/Behörde, Gegenstand, Forderung/strittiger Betrag, Status, Fristen/Termine, Beweismittel, Vertrags-/Beschluss-/Zustellbelege, Schriftverkehr, Kosten/Rückstellungen, Vergleich/Urteil/Beschluss, Ergebnis, Vertraulichkeit/Legal Hold. Rechtsfälle mit besonderen Zugriffsbeschränkungen.

**Workflow:** Fall erfassen → Fristen/Verantwortung → Dokumente/Beweislage sammeln → anwaltliche Prüfung/Beauftragung → Verfahrensstatus und Termine → Vergleich/Entscheidung nach Autorisierung → Buchungs-/Forderungskorrektur falls erforderlich → Abschluss und Retention. Beweismappe aus chronologischen Originalreferenzen, Hash, Versions-/Zeit-/Zustellnachweis, Index und Exportmanifest erzeugen; selektive Schwärzung und Rechteprüfung, kein pauschales Teilen ganzer Objektakte. KI-Zusammenfassung mit Quellen, Originale nicht verändern.

**UI:** Rechtsfallakte, Fristen, Parteien, Kosten, Beweise, Exportvorschau und Freigabe, Statushistorie. Links: FIN-10/11/03, LEG-02/03/05, OPS-04/05/06, SUP-04, INT-05/19. Nutzen: schnelle und belegte Rechtsübergabe.

**Abnahme:** Mahnfall mit strittigem Teil, Gerichtstermin, geschütztem Anwaltsdokument, späterer Gutschrift; Export enthält nur ausgewählte zulässige Belege; Legal Hold verhindert Löschung; Entscheidung wirkt erst über geprüften Finanzprozess.


## LEG-05 | Compliance-Matrix und Betreiberpflichten

**Bezug zum ursprünglichen Katalog:** Abschnitt 7.5.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Recht → Compliance → Objektpflichten

**Bedienablauf:**

1. Objektprofil prüfen, anwendbare Pflichtregeln auswählen, Verantwortlichen und Nachweis definieren.
2. fehlende Nachweise abarbeiten, Ausnahme begründen und Fachprüfung dokumentieren.

**Aufbau des Arbeitsbereichs:** Matrix Objekte × Pflichten mit Status erfüllt, offen, überfällig, nicht anwendbar, ungeklärt; Detail mit Regel, Quelle, Prüfbericht und Historie.

**Praxisbeispiel:** Eine überfällige Prüfung erzeugt eine Eskalation. Ein nicht anwendbarer Prüfpunkt wird mit begründeter Ausnahme und Gültigkeit gespeichert.

**Wichtige Prüfungen und Grenzen:** Keine grüne Gesamtbewertung bei unbekannter Rechtslage; sicherheitskritische Punkte separat eskalieren.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Pflichtkatalog mit Rechtsquelle/Lizenz, Rechtsraum/Bundesland, Gültigkeit, Objektart/Anlagen/Regime/Voraussetzungen, Prüferqualifikation, Frist/Intervall, Nachweistyp, Verantwortlicher, Risikostufe, Eskalation, Ausnahmekriterien; je Objekt Pflichtinstanz mit Anwendbarkeit (`anwendbar/nicht anwendbar/unklar`), Begründung, Nachweis, Erfüllung, letzter/nächster Termin. Pflichtarten rechtlich, technisch, kaufmännisch, Datenschutz, Vertrag, behördliche Auflagen.

**Workflow:** Objektprofil gegen genehmigte Regeln prüfen → Pflichtinstanzen vorschlagen → fachliche Bestätigung → Aufgaben/Fristen erzeugen → Nachweise erfassen und verifizieren → Mängel/Fristverletzungen eskalieren → regelmäßiger Review → Gesetzes-/Objektänderung erzeugt Impact-Liste. Fehlender Nachweis und unbekannte Anwendbarkeit nicht als erfüllt anzeigen; Ausnahme mit Gültigkeit und Grund. Keine automatische rechtliche Zertifizierung durch KI.

**UI:** Matrix Objekte × Pflichtarten mit Ampel/Status und Beleglink, Risikoliste, fehlende Nachweise, Regelregister, Freigaben, Bericht für Geschäftsführung/Objekt, Export für Prüfung. Sensible Details je Rolle beschränken.

**Links:** BASE-06, TEC-02/03/05, LEG-03/04, FIN-06/08/09, OPS-06/07, INT-02/05/21. Nutzen: proaktiver Haftungs- und Nachweisschutz.

**Abnahme:** Drei unterschiedlich klassifizierte Objekte, eine unklare Pflicht, eine gültige Ausnahme, fehlender Prüfbericht, neue Regelversion; Dashboard zeigt getrennt erfüllt/offen/unklar/nicht anwendbar; keine Doppelaufgaben bei erneutem Lauf.

# 08 / Vermietung, Übergaben und Kundenportale


## RENT-01 | Leerstand und Vermietung

**Bezug zum ursprünglichen Katalog:** Abschnitt 8.1.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Vermietung → Leerstand → Interessentenpipeline

**Bedienablauf:**

1. Verfügbare Einheit mit Termin und Zustand wählen, freigegebenes Exposé vorbereiten, Interessenten und Besichtigungen verwalten, menschliche Auswahl dokumentieren, Vertrag und Einzug anlegen.

**Aufbau des Arbeitsbereichs:** Pipeline Interessiert, Besichtigung, Unterlagen, Entscheidung, Vertragsentwurf, Vermietet; Leerstandstage, entgangene Miete, Renovierung und Veröffentlichung.

**Praxisbeispiel:** Wohnung wird in sechs Wochen frei. Renovierung und Besichtigungen werden geplant, Exposé nach Freigabe veröffentlicht und nach Vermietung deaktiviert.

**Wichtige Prüfungen und Grenzen:** Keine automatisierte Bewerberselektion anhand sensibler Merkmale; personenbezogene Daten minimieren und löschen, wenn zulässig.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Einheit/Verfügbarkeit, geplanter Freiwerdetermin, vermietbarer Zustand, Renovierungsbedarf, Zielmiete und rechtliche Grundlage, Leerstandszeit/-kosten als nachvollziehbare Schätzung, Exposé mit freigegebenen Fotos/Flächen, Interessent/Kontakt, Bewerbung/Unterlagen, Besichtigungstermin, Auswahlkriterien und Entscheidung, Vertragsentwurf, Kaution, Übergabe. Bewerberdaten getrennt von frei sichtbarem CRM; Aufbewahrung nach Zweck/Regel.

**Workflow:** Kündigung/Ende → Leerstand ab Stichtag → Renovierung/Übergabe vorbereiten → Inserat/Exposé mit Pflichtangaben (z. B. Energieausweiskennzahlen soweit erforderlich) → Immobilienportaladapter oder manueller Export → Interessentenformular → datensparsame Unterlagenprüfung → Besichtigungen → menschliche, diskriminierungsfreie Auswahl dokumentieren → Vertrags-/Mietzinsprüfung FIN-01 → Signatur → Kaution FIN-11 → Übergabe RENT-02 → erste Vorschreibung FIN-02. Keine vollautomatische Ablehnung von Personen, kein Profiling anhand geschützter Merkmale.

**UI:** Leerstandsliste, Pipeline, Kalender, Exposé-Builder, Bewerbungsformular, Prüfliste, Angebots-/Vertragserstellung, Vermietungskennzahlen (Tage leer, geschätzter Ausfall, Conversion). Keine ungeprüften Online-Publikationen aus Testsystem.

**Links:** OPS-02/03/04/06/07, FIN-01/02/11, TEC-04/06/08, RENT-02, ENT-04. Nutzen: verkürzte Leerstandszeiten.

**Abnahme:** Zwei Interessenten, geplante Renovierung, Mieterwechsel und doppelte Bewerbung; eine genehmigte Vertragsaktivierung pro zulässigem Mietverhältnis; Daten abgelehnter Bewerber nur nach zulässiger Frist; erste Vorschreibung stimmt mit Vertrag.


## RENT-02 | Übergabe, Rücknahme und Wohnungszustand

**Bezug zum ursprünglichen Katalog:** Abschnitt 8.2.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Vermietung → Übergaben → Mobiles Protokoll

**Bedienablauf:**

1. Vertrag, Termin und Beteiligte auswählen.
2. Raumzustand, Inventar, Zähler, Schlüssel und Fotos erfassen.
3. Mängel, Vorbehalte und Unterschriften dokumentieren.
4. PDF bereitstellen.

**Aufbau des Arbeitsbereichs:** Raumliste mit Fotovergleich, Pflichtprüfpunkten, Zähler- und Schlüsselübersicht, Signatur, offenen Maßnahmen und Kautionsprüflink.

**Praxisbeispiel:** Beim Auszug wird eine dokumentierte alte Beschädigung vom neuen Zustand getrennt. Der KI-Fotovergleich markiert Veränderungen für menschliche Prüfung.

**Wichtige Prüfungen und Grenzen:** Normale Abnutzung nicht automatisch als Schaden bewerten; Unterschrift und Version nachvollziehbar; fehlende Unterschrift markieren.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Übergabetyp, Einheit/Mietvertrag, Parteien/Vertreter, Zeitpunkt, Raumliste, Zustand je Bauteil/Inventar (mit Bewertungsskala), Mängel/Fotos/Video, Zählerstände und Zählerwechsel, Schlüssel/Anzahl, Vereinbarungen, Unterschriften/Signaturstatus, verweigerte Unterschrift, Protokollversion. Fotos mit Raum, Blickwinkel, Datum; keine unangemessene Erfassung privater Inhalte.

**Workflow:** Übergabetermin → Checkliste vorbereiten → mobil/offline aufnehmen → Beteiligte prüfen/Bestätigung oder Verweigerung dokumentieren → unveränderliches Protokoll versenden → Zähler-/Schlüsselupdates → Reparatur-/Renovierungsaufgaben. Auszug: Einzugsprotokoll gegenüberstellen, sichtbare Unterschiede vorschlagen; gewöhnliche Abnutzung versus ersatzfähiger Schaden fachlich klären; Kautionsabrechnung FIN-11; Leerstand bzw. Wiedervermietung RENT-01. Keine automatische Schuldzuweisung/Berechnung aus KI-Fotos.

**UI:** Raum-für-Raum-Assistent, Fotovergleich, Inventarliste, Zähler, Schlüssel, Signatur, Bericht und offene Maßnahmen. Beteiligte erhalten berechtigtes Protokoll unabhängig vom späteren Portalstatus.

**Links:** OPS-02/06, TEC-04/07/08, FIN-01/02/11, RENT-01, PORT-01, INT-19. Nutzen: beweisbare Zustandsdokumentation und schneller Wechsel.

**Abnahme:** Offline-Auszug mit Schlüsselverlust, Zählerwechsel, beschädigtem Inventar, verweigerter Unterschrift; Fotovergleich nur Vorschlag; Kaution erst nach Freigabe; Protokoll nachträglich nicht heimlich ändern.


## PORT-01 | Mieterportal

**Bezug zum ursprünglichen Katalog:** Abschnitt 9.1.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Portal → Meine Wohnung / Anliegen

**Bedienablauf:**

1. Sicher anmelden, Wohnung wählen, Vorschreibung oder Abrechnung öffnen, Schaden über Formular mit Ort und Foto melden, Status/Termin ansehen, Zählerstand senden.

**Aufbau des Arbeitsbereichs:** Mobile Startansicht mit Notfallkontakt, Dokumenten, offenen Anliegen, Zahlstatus, Mitteilungen, Terminen, persönlichen Daten und Sprache.

**Praxisbeispiel:** Ein Mieter meldet einen tropfenden Wasserhahn. Er sieht Bearbeitungsstatus, bestätigten Termin und Rückfragen, nicht interne Kostenverhandlungen.

**Wichtige Prüfungen und Grenzen:** Historische Zugriffe nur berechtigt; keine fremden Mieterdaten, internen Notizen oder kompletten Objektkontostände.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten/Rechte:** Nutzerkonto mit verifizierter Person-Vertrags-/Einheitrelation und Gültigkeit; eigene Vertragsdaten, Vorschreibungen, Zahlungs-/OP-Informationen, Abrechnungen, freigegebene Dokumente, Meldungen/Termine, Zähler, Kontaktanträge, Kommunikationssprache, Benachrichtigungspräferenzen. Keine Sicht auf Eigentümerfinanzen, andere Mieter, interne Notizen, fremde Rechnungen oder Dienstleisterangebote.

**UI:** Mobile-first Startseite, Mietvertrag, Dokumente, Vorschreibungs-/Zahlungshistorie (Status aus ERP), BK-/Heizabrechnung, Schadensmeldung mit Foto, Status/Termin, Zählerstand, Kontaktänderung als Antrag mit Verifizierung, Hausordnung, Objektmitteilungen, Notfallkontakte, FAQ/Formulare, Übersetzungen und Push/E-Mail. Barrierearme Bedienung, kein App-Zwang; Alternativkanäle erhalten.

**Workflow:** Einladung → Identität und Relation prüfen → Zugriff → Meldung erzeugt OPS-05/TEC-04 → Empfang und Status aus tatsächlichem Vorgang → Terminvorschlag/Bestätigung → Abschlussfeedback. Benachrichtigungen ohne sensible Details auf Sperrbildschirm; sensible Dokumente via Login. Kontakt- und Bankdatenänderung nicht unmittelbar rechtsverbindlich. Bei Mietende Zugriff nach fachlich definierter Übergangs-/Dokumentregel entziehen; verbleibende eigene Abrechnung sicher zustellen.

**Links:** OPS-03/04/05/06, FIN-01/02/06/07/11, TEC-04/05/08, RENT-02, PORT-05. Nutzen: Selbstservice, weniger Rückfragen.

**Abnahme:** Zwei Mieter desselben Hauses und ehemaliger Mieter; direkte URL, Suchtreffer, API, Push und Download bleiben korrekt isoliert; Status bei tatsächlicher Auftragsänderung aktualisiert; Mieter kann keinen ERP-Buchungsstatus ändern.


## PORT-02 | Eigentümerportal

**Bezug zum ursprünglichen Katalog:** Abschnitt 9.2.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Portal → Meine Liegenschaften → Finanzen / Beschlüsse

**Bedienablauf:**

1. Eigentümer meldet sich an, wählt Einheit und Objekt, öffnet eigene Vorschreibung, freigegebene Rücklagen-/Abrechnungsübersicht und Belege, sieht Beschlüsse und Sanierung.
2. reicht zulässige Abstimmung oder Vollmacht ein.

**Aufbau des Arbeitsbereichs:** Kacheln für eigene Beiträge, freigegebene Objektkennzahlen, Projekte, Abrechnungen, Beschlüsse, Versammlung und Dokumente; eigener Anteil klar vom Gesamtbestand getrennt.

**Praxisbeispiel:** Eigentümer prüft die geplante Dachsanierung und sieht seinen nach freigegebenem Schlüssel berechneten Kostenanteil in einem Szenario.

**Wichtige Prüfungen und Grenzen:** Keine Einsicht in unzulässige Personendaten; Szenario nicht als verbindliche Vorschreibung ausgeben.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten/Rechte:** Verifizierte Eigentums-/Vertretungsrelation, Stichtag/Einheit, eigene Vorschreibungen/Abrechnungen, rechtlich zugängliche Gemeinschaftsbelege, Rücklagen-/Budget-/Vorausschau-Snapshot, freigegebene Projekte, Versammlungen/Einladungen/Anträge/Beschlüsse, Stimmrecht und Vollmacht, Dokumente, Anfragen. Belegeinsicht mit datenschutzgerechter Schwärzung und rechtlicher Prüfung; nicht pauschal sämtliche Kontakt-/Bank-/Mieterdaten offenlegen.

**UI:** Portfolio eigener Einheiten/Objekte, Finanzübersicht, Rücklagenentwicklung (Buchbestand und liquide Mittel eindeutig), Abrechnungserklärung mit Rechenweg/Belegen, Vorschreibungen, Vorausschau, Sanierungsfortschritt, Variantenrechner (nur freigegebene Annahmen), Beschlusssammlung, Versammlung/Abstimmung, Vollmacht, Anfrage, Benachrichtigungen. Dokumente mit Stand und Freigabestatus. Alternative Papier-/Einsichtswege für gesetzlich notwendige Verfahren.

**Workflow:** Eigentümerwechsel und Vollmacht synchron LEG-01; Abstimmungen ausschließlich LEG-02 mit verifiziertem Stimmrecht, keine Doppelstimme; Anfrage zu Abrechnung mit Bezug auf konkrete Position; Veröffentlichung erst nach Freigabe, Zustell-/Anschlagsnachweis separat. Kein unberechtigter Zugang über mitgeteilte Wohnungsnummer.

**Links:** LEG-01/02/03, FIN-02/06/08/09, TEC-06, OPS-04/05/06, INT-04. Nutzen: nachvollziehbare Verwaltung und bessere Entscheidungsgrundlage.

**Abnahme:** Eigentümer mit zwei Objekten, Vertreter mit begrenzter Vollmacht, Verkauf und Umlaufbeschluss; fremde Daten/alte Rechte korrekt beschränkt; Rücklagenzahlen stimmen mit freigegebenem Snapshot; Stimme exakt einmal erfasst.


## PORT-03/04 | Handwerkerportal und Hausbetreuer-App

**Bezug zum ursprünglichen Katalog:** Abschnitt 6.3 / 9.3.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Externe App → Meine Aufträge / Mein Rundgang

**Bedienablauf:**

1. Dienstleister nimmt Auftrag an, vereinbart Termin und meldet Fertigstellung.
2. Hausbetreuer öffnet Tagesplan, hakt Reinigung/Winterdienst ab, fotografiert Mängel und synchronisiert offline.

**Aufbau des Arbeitsbereichs:** Zwei rollenspezifische Startansichten: Handwerker mit Auftrags-, Nachtrags- und Rechnungsupload; Hausbetreuer mit Rundgang, Checkliste, Zeit und Materialbedarf.

**Praxisbeispiel:** Hausbetreuer scannt QR im Stiegenhaus und meldet defekte Beleuchtung; der Verwalter erstellt Auftrag an Elektriker, der nur die notwendigen Angaben erhält.

**Wichtige Prüfungen und Grenzen:** Keine versteckte Standortüberwachung; temporäre Rechte nach Auftrag entziehen; keine Rechnung aus bloßem Häkchen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Handwerkerportal:** SUP-03 ist führendes Modul; keine parallele Auftragsdatenbank. Optimiere den mobilen Zugriff, kurze Einladungslinks, Auftragsannahme, Termin, Navigation, Leistung, Foto, Zeit/Material, Unterschrift, Zusatzleistung, Rechnung. Zugriff auf Auftrag und minimal erforderliche Daten, Ablauf und Widerruf.

**Hausbetreuer:** Daten: Mitarbeiter/Dienstleister, Objektzuordnung, Rundgänge, Reinigungs-/Winterdienstplan, Aufgabenserie, Checkliste, Zeit/Material, Foto, Mangel, QR-Scan, Erledigungsnachweis, Vertretung. UI: Tagesplan, Route/Standorte falls zulässig, Offline-Checkliste, Aufgaben bestätigen, Mangel melden, Materialbedarf, Vertreter; GPS nur erforderlichenfalls mit rechtlicher Grundlage, keine permanente Mitarbeiterüberwachung. Workflow: Plan → Durchführung → Nachweis → Mangel TEC-04 → Kontrolle → nächste Serie; fehlender Nachweis führt zu Aufgabe. Zeitdaten an ENT-01 bzw. Auftragsnachweis, keine doppelte Verrechnung.

**Links:** SUP-03, OPS-05, TEC-01/03/04/07, ENT-01, INT-24. Nutzen: Außendienst ohne Papier und nachvollziehbare Leistung.

**Abnahme:** Zwei Dienstleister und Hausbetreuer mit unterschiedlichen Objekten, Offline-Rundgang, QR-Scan, fehlender Nachweis, Vertretung. Keine fremden Aufträge und keine unzulässigen Positionsdaten.


## PORT-05 | Digitale Haustafel und Bewohnerinformationen

**Bezug zum ursprünglichen Katalog:** Abschnitt 9.4.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Kommunikation → Aushänge → Veröffentlichung

**Bedienablauf:**

1. Objekt und Zielgruppe wählen, Mitteilung mit Zeitraum und Sprache erstellen, Vorschau Display/PDF/Portal prüfen, Freigabe und Veröffentlichung terminieren.

**Aufbau des Arbeitsbereichs:** Aushangeditor, Zeitplan, Displaystatus, Vorlagen für Wasserabschaltung, Liftwartung, Mülltermine und Notfallkontakte; Druckansicht.

**Praxisbeispiel:** Wasserabschaltung am Dienstag wird vorab auf Haustafel und Portal veröffentlicht; danach verschwindet die Mitteilung automatisch.

**Wichtige Prüfungen und Grenzen:** Gesetzlich notwendige Bekanntmachungsformen separat erfüllen; öffentliche Displays ohne private Daten.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Mitteilung, Objekt/Gebäude/Stiege, Sprache, Kategorie (Wartung, Wasserabschaltung, Lift, Mülltermine, Hausordnung, Notfall, Eigentümerinformation), gültig von/bis, Freigabe, Kanal (Display/Portal/Print), Layout, Zielgruppe, QR-Link, Zustell-/Publikationsstatus. Öffentliche Displaydaten getrennt von personenbezogenen Portalmitteilungen.

**Workflow/UI:** Vorlage erstellen → Vorschau je Display/Druck → Freigabe → zeitgesteuert veröffentlichen → Aktualisierung/Abschaltung → Archiv mit Nachweis. Mehrere Displays zentral verwalten, Geräte mit eingeschränkter Tokenberechtigung; Offline-Cache nur öffentliche Mitteilungen, abgelaufene Inhalte entfernen. QR auf allgemeine Meldeseite/Portal, keine privaten Token in Aushang. Gesetzlich erforderlicher Anschlag und Beleg gesondert LEG-03, digitaler Bildschirm ersetzt ihn nicht automatisch.

**Links:** OPS-04/06, TEC-02/04/05, LEG-02/03, PORT-01/02. Nutzen: konsistente Objektinformation.

**Abnahme:** Wasserabschaltung für Stiege A, abgelaufene Meldung, Display offline; B sieht nicht irrtümlich private Mitteilung; Druck- und Publikationsnachweis vorhanden.

# 09 / Unternehmensverwaltung und Controlling


## ENT-01 | Mitarbeiter, Zeit und Wissen

**Bezug zum ursprünglichen Katalog:** Abschnitt 10.1.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Unternehmen → Team → Mitarbeiter / Zeiterfassung

**Bedienablauf:**

1. Zuständigkeiten, Rollen, Qualifikation und Vertretung pflegen.
2. Zeit auf Vorgang und Leistungsart erfassen, Korrektur begründen, Abwesenheit und Kapazität planen.

**Aufbau des Arbeitsbereichs:** Teamkalender, Arbeitslast nach Vorgängen, Zeitbuchungen, offene Übergaben, Schulungs- und Wissensartikel.

**Praxisbeispiel:** Ein Mitarbeiter wird krank. Teamleitung sieht kritische Aufgaben und kann Vertretungen mit befristetem Zugriff bestätigen.

**Wichtige Prüfungen und Grenzen:** Keine pauschale Überwachung oder automatische Leistungsbewertung einzelner Personen; Zeiterfassung nur zweckgebunden.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Mitarbeiter, Abteilung/Rolle, Qualifikationen/Schulungen, Objekt-/Aufgabenverantwortung, Vertreter, Arbeitszeitmodell, Zeitbuchung (Datum, Dauer, Vorgang/Objekt/Leistungscode, verrechenbar, Freigabe), Urlaub/Abwesenheit mit minimaler Kategorie, Kapazität, On-/Offboarding-Checkliste, Arbeitsanweisungen. Lohn-/Gehaltsverrechnung nur falls bereits vorhanden oder explizit beauftragt; ggf. Export statt eigenem Payroll-System. Gesundheitsdaten nicht für Aufgabenpriorisierung verwenden.

**Workflow:** Eintritt → Rechte/Zuständigkeiten/Schulung → Zeitbuchung und Korrektur/Freigabe → Kapazitäts-/Vertretungsplanung → Abwesenheit übergeben → Austritt: Zugänge widerrufen, Aufgaben neu zuordnen, Dokumentverantwortung erhalten. Urlaubsantrag/Vertretung nach bestehendem HR-Prozess. Zeiteinträge vor Doppelzählung schützen; Änderungen nach Freigabe auditieren; Sonderhonorarprüfung FIN-12. Auslastung aggregiert und rechtlich zulässig, kein verstecktes individuelles Überwachungsranking.

**UI:** Team-/Objektverantwortung, Zeitbuchung im Vorgang, Wochenübersicht, Abwesenheit, Kapazität, Vertretung, Schulungen, On-/Offboarding, interne Wissensbasis. Links: OPS-01/05, FIN-12, ENT-04, INT-10/11/19/20/22. Nutzen: Kapazität und Mandatswirtschaftlichkeit.

**Abnahme:** Abwesenheit eines Verwalters mit kritischer Frist, zwei Vertreter, genehmigte Zeitkorrektur, Austritt; Zugriffsrechte und Aufgaben korrekt umgestellt; keine Offenlegung privater Abwesenheitsgründe.


## ENT-02 | Neukundenakquise und Verwaltungsangebote

**Bezug zum ursprünglichen Katalog:** Abschnitt 10.3.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Vertrieb → Mandatspipeline → Neues Angebot

**Bedienablauf:**

1. Interessent und Objektumfang erfassen, Besichtigung/Unterlagen anfordern, Leistungen und Aufwand kalkulieren, Angebotsversion erstellen, nach Vertragsschluss Objektübernahme starten.

**Aufbau des Arbeitsbereichs:** Pipeline Erstkontakt, Besichtigung, Kalkulation, Angebot, Verhandlung, Gewonnen/Verloren; Honorarrechner und Wiedervorlage.

**Praxisbeispiel:** Ein Objekt mit 45 Einheiten wird besichtigt; zusätzliche Anlagen und erwartete Serviceaufgaben fließen in die Honorarplanung ein.

**Wichtige Prüfungen und Grenzen:** Kein aktives Mandat ohne bestätigten Vertrag; Marketingkontakte zweckgebunden behandeln.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Interessent/Organisation, potenzielles Objekt mit Einheiten/Fläche/Art, Akquisequelle, Pipelinephase, erwartetes Honorar und Kalkulation, Wettbewerbs-/Angebotsnotizen, Termin, Aufwand, Ansprechpartner, Angebotsversion, Vertrag/Freigabe, Abschluss-/Verlustgrund. Bestehendes CRM-Vertriebsmodul erweitern, keine neue Lead-Datenbank.

**Workflow:** Lead → Qualifikation → Objektbesichtigung/Datenerhebung → Aufwands-/Honorarangebot (Einheiten/Fläche/Leistung/Risiko, versionierte Annahmen) → Angebot versenden → Wiedervorlage/Verhandlung → gewonnen/verloren → bei Gewinn Verwaltungsmandat/Objektübernahme ENT-03 anlegen und Datensätze deduplizieren. Kein neuer aktiver Buchungskreis oder Mandatszugriff ohne wirksames Mandat. Abschlusswahrscheinlichkeit als manuelle/regelbasierte Vertriebsannahme, keine Scheingenauigkeit.

**UI:** Pipeline/Kanban, Angebotserstellung, Kalkulation, Aufgaben, Angebots- und Kontakthistorie, Conversion und erwartetes Honorar. Links: OPS-03/04/07, FIN-12, ENT-03/04, INT-10/15. Nutzen: systematische Akquise und kostendeckende Angebote.

**Abnahme:** Lead bereits als Kontakt vorhanden, zwei Angebotsversionen, gewonnenes Objekt; nur eine Kontaktakte, einmaliger Übergabevorgang, keine produktive Verwaltung vor Vertragsbeginn.


## ENT-03 | Objektübernahme und Verwaltungsende

**Bezug zum ursprünglichen Katalog:** Abschnitt 10.4.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Immobilien → Übernahme / Übergabe → Checkliste

**Bedienablauf:**

1. Quellen und Stichtag festlegen, Stammdaten, Salden, Verträge, Belege, Schlüssel, Anlagen und laufende Vorgänge übernehmen.
2. Abgleich und offene Unterlagen prüfen.
3. Freigabe.

**Aufbau des Arbeitsbereichs:** Übernahme-Cockpit mit Fortschritt je Datengruppe, Fehlern, Saldenabstimmung und Verantwortlichen; Übergabeexport mit Manifest und Rechteentzug.

**Praxisbeispiel:** Bei Verwalterwechsel fehlen zwei Prüfberichte und ein Rücklagennachweis. Checkliste dokumentiert offene Übergabepunkte statt diese als vorhanden zu markieren.

**Wichtige Prüfungen und Grenzen:** Keine produktive Migration ohne Abgleich und Freigabe; historische Daten und Rechte bei Verwaltungsende korrekt behandeln.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** On-/Offboardingprojekt, Übergabezeitpunkt, vorherige/nachfolgende Verwaltung, Mandat, Quellinventar, Daten-Mappings, Soll-/Ist-Bestände, Übernahmesalden, offene Posten/Schäden/Verträge/Fristen, Rücklagen, Konten, Schlüssel, Anlagen, Pläne, Beschlüsse, fehlende Unterlagen, Ansprechpartner, Freigaben/Protokoll. Dokumentherkunft und Originale erhalten.

**Workflow:** Mandat prüfen → Checkliste nach Objektart → Eingangsdaten inventarisieren → Quarantäne/Importvorschau → Mapping/Dubletten/Widersprüche → Eigentümer/Einheiten/Verträge/Schlüssel/Anlagen/Offene Posten → Eröffnungsbuchungen und Bank-/Rücklagen-/Nebenbuchabgleich → fehlende Unterlagen anfordern → kritische Pflichten priorisieren → fachliche und finanzielle Abnahme → Datenumschaltung mit Stichtag → Bewohner/Dienstleister informieren → Start. Offboarding: offene Vorgänge und Fristen auflisten, Abschluss/Übergabe, Salden/Belege/Beziehungen in zulässigem strukturiertem Format exportieren, Übergabeprotokoll, externe Rechte/Token entziehen, Retention nach Rechtsgrundlage; keine rechtswidrige Datenlöschung. KI-Migration INT-15 vorbereitet, Mensch bestätigt.

**UI:** Checkliste, Import-Workbench, Abstimmungsreport, offene Differenzen, Freigabeschritte, Übergabepaket, Datenqualitätsstatus. Links: alle Fachmodule, BASE-05, INT-15/21. Nutzen: schneller, sicherer Mandatswechsel.

**Abnahme:** Testübernahme aus CSV/XLSX/PDF mit Dublette, fehlendem Nutzwert und Saldenabweichung; kein Go-live vor Abstimmung der Finanzdaten; Wiederimport idempotent; Offboarding-Export anhand Manifest vollständig, Portalrechte entzogen.


## ENT-04 | Controlling und Berichtsdesigner

**Bezug zum ursprünglichen Katalog:** Abschnitt 10.5.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Unternehmen → Reports → Portfolio

**Bedienablauf:**

1. Zeitraum, Objekte, Kennzahlen und Gruppierung auswählen.
2. Definition/Nenner prüfen, Bericht speichern, Drill-down nutzen, Export oder zulässigen Versand freigeben.

**Aufbau des Arbeitsbereichs:** Kennzahlen Umsatz, Deckungsbeitrag, Kosten/m², Leerstand, Rückstände, Schäden, SLA, Rücklagen und Budget; Filter, Vergleich, Datenstand und Abdeckung.

**Praxisbeispiel:** Geschäftsführung sieht drei unrentable Mandate und öffnet Zeit-, Honorar- und Kostendetails, um mögliche Ursachen zu prüfen.

**Wichtige Prüfungen und Grenzen:** Keine Vermischung eigener und fremder Gelder; keine scheinpräzise Kennzahl aus unvollständigen Daten.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Kennzahlendefinition mit Formel, Quelle, Einheit, Zeitraum, Dimensionen, Verantwortlichem, Aktualisierung und Berechtigungen. Kennzahlen: Honorar/Umsatz pro Objekt/Einheit, Stunden/Personalkosten/Gemeinkosten, Deckungsbeitrag, unverrechnete Leistungen, Einheiten pro Mitarbeiter, offene Vorgänge, Reaktions-/Lösungszeit (Median/Perzentile, SLA, Pause-Regeln), Wiedereröffnung, Kundenzufriedenheit, BK/Instandhaltung pro m², Leerstands-/Rückstandsquote, Rücklage, Budgetabweichung, Schadensrate, Dienstleisterqualität. Finanzbeträge nach Buchungskreis und Netto/Brutto-Definition; keine Doppelzählung aus mehreren Relationen.

**UI:** GF-Dashboard, Objekt-/Zeitraumvergleich, Drill-down, Filter und Reportbuilder mit erlaubten Feldern, zeitgesteuerte Berichte, CSV/XLSX/PDF soweit vorhandener Exportdienst, sichere Verteilung. Metrikdefinition und Datenstand bei jeder Auswertung. Fehlende Daten als unvollständig anzeigen, nicht Null. Berichte auf Basis Snapshot reproduzieren, Exporte protokollieren. Aggregierte Mitarbeiterkennzahlen mit Datenschutz/Arbeitsrecht, keine verdeckte Überwachung.

**Workflow:** Finanz-/Zeit-/Vorgangsereignisse aktualisieren Aggregationen → Datenqualität prüfen → Report berechnen → Drill-down bis Quelle → Warnung bei genehmigten Schwellen → zuständiger Mitarbeiter prüft → Maßnahmen und Wirksamkeit verfolgen. Links: FIN-03/09/12, ENT-01/02, OPS-05, TEC-04, SUP-01/04, INT-02/09/10/11/12/16/22. Nutzen: Steuerung der Verwaltung und des Portfolios.

**Abnahme:** Drei Objekte mit unterschiedlichem Honorar, Zeitaufwand und Kosten; definierte Kennzahlen stimmen mit Buchungen/Zeiten, fehlende Zeiten kennzeichnen unvollständige Marge; GF sieht Gesamtportfolio, Objektmitarbeiter nur erlaubte Dimensionen.

# 10 / Intelligence: 25 innovative Funktionsideen


## INT-01 | Digitaler Gebäudezwilling

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.1.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Gebäudezwilling → Objekt / Ebene

**Bedienablauf:**

1. Gebäudestruktur aus OPS-02 übernehmen, Pläne importieren, Bauteile und Anlagen als Marker positionieren, Versorgungskanten und Zustandsdaten zuweisen.
2. Modell bei Änderungen aktualisieren.

**Aufbau des Arbeitsbereichs:** Interaktiver Gebäudeplan oder Baum mit Filter Technik, Schäden, Wartung, Kosten und Risiken; Klick auf Bauteil öffnet Anlagenpass, Kosten und verbundene Einheiten. Optional IFC/BIM mit geeignetem Adapter.

**Praxisbeispiel:** Ein Verwalter klickt im Grundriss auf die zentrale Heizung und sieht alle versorgten Wohnungen, Kostenhistorie, letzte Prüfung, Wartungsvertrag und offene Sanierungsvorschläge.

**Wichtige Prüfungen und Grenzen:** 3D nicht voraussetzen; keine erfundenen Leitungsverläufe; unvollständige Pläne und fehlende Daten sichtbar kennzeichnen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Objektstruktur OPS-02, Assetregister TEC-01, Pläne/Grundrisse, optional lizenzierte BIM-/IFC-Dateien, Bauteil-/Raum-IDs, Versorgungskanten, Dokumente, Kosten und Prüfungen. Datenmodell: Standort, Asset, Relation (liegt in, versorgt, ist Teil von, ersetzt, hängt ab von), Quelle und Gültigkeit. Bestehende IDs verwenden.

**Funktion/UI:** Navigierbarer 2D-Grundriss und Strukturbaum mit klickbaren Anlagen und Räumen; geometrische Verortung optional, auch ohne Modell vollständig bedienbar. Optional BIM-/IFC-Viewer mit Element-ID-Mapping, falls Bibliothek und Kundendaten geeignet; 3D nicht erfinden, wenn kein Modell vorliegt. Detailseite zeigt letzte/nächste Wartung, Verträge, Schäden, Fotos, Kosten, Restnutzungsdauer als Schätzung, geplante Investitionen. Filter nach Gewerken, Risiko, offenen Aufgaben, Prüfstatus. Historischer Zustand zum Stichtag soweit verfügbar.

**Ablauf/Links:** TEC-01/02/03/04/08, OPS-02/06/07, FIN-05/08/09, INT-02/03/04/14/24. Begehung aktualisiert Zustandsdaten; Anlagenersatz aktualisiert Relation; Defekt an Anlage zeigt versorgte Einheiten als Vorschlag für Information. Nutzen: technische und finanzielle Zusammenhänge sichtbar.

**Abnahme:** Lift im Plan anklicken → Wartung, Auftrag, Kosten, künftiges Budget; ein Gebäude ohne Plan bleibt als Baum nutzbar; nicht berechtigte Bewohner sehen keine kritischen Infrastrukturpläne.


## INT-02 | Gebäude-Gesundheitsindex

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.2.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Gebäudezustand → Portfolio

**Bedienablauf:**

1. Portfolio und Stichtag wählen, Scoreprofil mit Gewichten prüfen, Objekt öffnen, Teilindikatoren und Evidenz ansehen, Maßnahme erzeugen und Wirksamkeit später kontrollieren.

**Aufbau des Arbeitsbereichs:** Score je Objekt mit Datenabdeckung, Trends und Teildimensionen Technik, Finanzen, Compliance, Energie, Dokumente; kritische Risiken separat, Gewichtung mit Version.

**Praxisbeispiel:** Haus A hat gute Finanzen, aber einen ungeklärten Brandschutzbefund. Ein guter Gesamtwert verdeckt die kritische Warnung nicht.

**Wichtige Prüfungen und Grenzen:** Unbekannte Daten sind kein positiver Befund; Index nicht als behördliche Sicherheitszertifizierung ausgeben.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** FIN-08/09/12 (Rücklage/Liquidität), TEC-01/02/03/04 (Zustand, Schäden, Pflichten), LEG-05, OPS-06/07, TEC-08, Zeitstempel und Datenqualität. Dimensionen getrennt: Technik, finanzielle Stabilität, Recht/Pflichten, Dokumente, Energie, Service; Gewichtung je Objektart fachlich konfigurierbar und versioniert.

**Berechnung:** Je Indikator deterministische Normalisierung auf 0–100 aus genehmigten Schwellen, gewichtete Aggregation, separat Datenabdeckungsgrad und Aktualität. Fehlende/zu alte Werte als unbekannt; keinen neutralen oder guten Wert unterstellen. Bei geringer Abdeckung Gesamtscore unterdrücken oder ausdrücklich provisorisch kennzeichnen. Kritische Gefahr oder überfällige zwingende Prüfung als eigenständigen roten Override anzeigen, auch bei sonst hohem Score. Vergleiche nur mit gleicher Regelversion und ähnlichem Objektprofil; historische Snapshots erhalten.

**UI/Workflow:** Portfolio-Risikosortierung, Objekt-Score mit Dimensionen, Datenstand, Indikator-Rechenweg, Originalbelegen und konkreten Maßnahmen; Datenlücke erzeugt Prüfticket. Berechnung bei relevanten Events und periodisch; Trend und Scoreänderung mit Ursache. Nutzer kann Gewichtung simulieren, genehmigte Regel nur durch Berechtigte ändern. Keine Bewertung von Mietern/Einzelpersonen.

**Links:** alle Fachmodule, besonders LEG-05, FIN-08/09, TEC-01–04/08, INT-21/22. Nutzen: Aufmerksamkeit auf gefährdete Objekte lenken.

**Abnahme:** Objekt mit hoher Rücklage und kritischem Brandschutzmangel bleibt als kritisch markiert; Objekt mit fehlenden Prüfberichten ist nicht automatisch gesund; Score reproduzierbar, Wirkung der Maßnahmen sichtbar.


## INT-03 | Vorausschauende Instandhaltung

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.3.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Anlagenprognosen → Handlungsvorschläge

**Bedienablauf:**

1. Anlagenklasse filtern, Alter, erwartete Nutzungsdauer, Reparaturtrend und Messdaten prüfen.
2. Maßnahmenoptionen vergleichen, technische Prüfung oder Budgetvorschlag erstellen.

**Aufbau des Arbeitsbereichs:** Rangliste nach nachvollziehbarem Risiko und Datenqualität, Zeitlinie, Kostenkurve, erwartete Restnutzungsdauer als Bandbreite, Ursachen und Prüfaufgaben.

**Praxisbeispiel:** Ein 24 Jahre alter Lift verursacht wiederholt Störungen. Das System vergleicht dokumentierte Reparaturkosten und mögliche Modernisierung, ohne Ausfalltermin zu behaupten.

**Wichtige Prüfungen und Grenzen:** Prognose nie als sichere Vorhersage; Fachprüfung und Notfallmeldungen haben Vorrang.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Alter, Herstellerdaten, Nutzungs-/Belastungsparameter, Zustand, Wartungen, Störungsanzahl und -zeitpunkte, Ausfallzeit, Reparaturkosten, Messwerte, erwartete Lebensdauer mit Quelle, Ersatzkosten. Keine erfundenen Sensorwerte.

**Logik:** Beginne mit transparenten Regeln: wiederholte Defekte im Zeitfenster, steigende Reparaturkosten, überfällige Wartung, Alter im Verhältnis zur Bandbreite der Nutzungsdauer, Grenzwertabweichungen. Optional statistisches Modell erst bei ausreichenden historischen Daten, zeitlicher Train-/Testtrennung, dokumentierter Fehlalarmrate und Modellversion. Ausgabe: Risikoindikator, Beobachtungszeitraum, Auslöser, Unsicherheit, empfohlene Prüfung, Reparatur-vs.-Ersatz-Szenario inkl. Lebenszykluskosten (Annahmen, Ausfall-/Wartungskosten, Barwert falls passend). Kein autonomes Abschalten oder Ersatzauftrag.

**UI/Links:** Anlagenrisikoliste, Verlauf, Kostenvergleich, empfohlene Prüfung, Aufgabe TEC-02/03/04, Projekt TEC-06, Budget FIN-09, INT-01/02/04/14. Nutzen: Störungen und ungeplante Ausgaben vermeiden.

**Abnahme:** Alter Lift mit steigender Störungsrate erzeugt begründete Prüfwarnung; alter Lift ohne Daten führt zu Datenlücke; neue Anlage mit einmaligem Defekt nicht pauschal als bald ausfallend prognostizieren; angenommene Maßnahme in Budget sichtbar.


## INT-04 | Sanierungs- und Rücklagensimulator

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.4.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Sanierungssimulator → Szenario

**Bedienablauf:**

1. Anfangsreserve, monatliche Beiträge, Maßnahmen, Zahlungszeitpunkte, laufende Entnahmen, Zinsen, Inflation, Förder- und Darlehensvarianten aus vorhandenen Daten übernehmen und Annahmen variieren.

**Aufbau des Arbeitsbereichs:** Zwei bis vier Varianten nebeneinander, interaktive Zeitachse, Mindestbestand, Finanzierungslücke, Eigentümeranteil, Annahmen und PDF-Export für Beschlussvorbereitung.

**Praxisbeispiel:** 85.000 € Rücklage plus 2.000 € monatlich über 36 Monate ergibt ohne sonstige Bewegungen 157.000 €; bei 180.000 € Kosten fehlen 23.000 €. Varianten zeigen Alternativen, Aufteilung nach gültigem Schlüssel.

**Wichtige Prüfungen und Grenzen:** Simulation niemals direkt buchen; nicht bewilligte Förderung separat; Parameter und Modellstand speichern.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** aktuelle frei verfügbare Rücklagenmittel und gebundene Beträge, monatliche Beiträge, laufende Entnahmen, Kosten je Maßnahme und geplanter Zahlungszeitpunkt, Kostensteigerung, Förderannahme mit Status, Zins-/Darlehensbedingungen, Sonderumlage, Verteilungsschlüssel/Anteile, Horizont 1–30 Jahre, alternative Szenarien. Währung und Preisbasis eindeutig.

**Algorithmus:** Monatliche oder jährliche Zahlungszeitreihe mit Anfangsbestand + erwartete Einzahlungen + Zinserträge + tatsächlich angesetzte Förder-/Darlehenszuflüsse − laufende Entnahmen − Projektzahlungen − Tilgung/Zins/Gebühren. Kosten inflationieren anhand genehmigter Annahme je Zeitpunkt; Förderungen nur im passenden Szenario, nicht automatisch sicher. Berechne Minimum, Zeitpunkt/Größe Finanzierungslücke, erforderliche zusätzliche Beiträge oder Sonderumlage; Aufteilung nach gültigem Schlüssel mit Rundung, nicht pauschal durch Anzahl Einheiten. Mehrere Projekte und Zahlungspläne, Sensitivität für Zins/Kosten/Zeitraum, Barwert/Finanzierungsgesamtkosten soweit sinnvoll. Gesetzliche Mindestbeiträge und Budgetverpflichtungen separat prüfen; keine verbindliche Kredit- oder Rechtsberatung.

**UI:** Interaktiver Szenarioeditor, Vergleichstabelle, Rücklagenkurven, Einzelanteil je berechtigtem Eigentümer, PDF-Entscheidungsunterlage mit Annahmen und Varianten. Speichern als Entwurf, genehmigten Beschluss/Budget erst über LEG-02/FIN-09 aktualisieren. Beispieltest: Start 85.000, monatlich 2.000, 36 Monate, Maßnahme 180.000, ohne sonstige Bewegungen → 157.000 vor Maßnahme, 23.000 Lücke; abweichende Aufteilung je Anteilen testen.

**Links:** FIN-08/09/02, TEC-06, LEG-02, PORT-02, INT-12/18. Nutzen: verständliche Sanierungsentscheidungen.

**Abnahme:** Mehrere Sanierungen, gebundene Mittel, verspätete Förderung, variable Zinsen und nicht gleich große Einheiten; keine doppelte Anrechnung von Krediten; Simulation ändert keine reale Buchung oder Vorschreibung; exportierte Variante reproduzierbar.


## INT-05 | Gesetzes-Radar mit Bestandswirkung

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.5.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Rechtsänderungen → Impact-Analyse

**Bedienablauf:**

1. Neue Quellenänderung öffnen, alte/neue Fassung und Geltungsbereich prüfen, Regelentwurf erstellen, Testfälle und Bestandsauswirkungen simulieren.
2. Fachfreigabe und Aufgaben zur Umsetzung erteilen.

**Aufbau des Arbeitsbereichs:** Quellenfeed, Versionsdiff, Trefferliste mit betroffen/nicht betroffen/unklar, finanzielle Differenzen, Vertragsbezug, Frist und Fortschrittsstatus.

**Praxisbeispiel:** Neue Mietzinsregel betrifft zwei von fünf Testverträgen; ein Vertrag bleibt mangels Klassifizierung ungeklärt. Erst nach Fachfreigabe entstehen konkrete Aufgaben.

**Wichtige Prüfungen und Grenzen:** Keine ungeprüfte automatische Rechtsauslegung, Regelaktivierung, Rückbuchung oder Vertragsnachricht; amtliche Quelle und Stand hinterlegen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** offizielle Rechtsquellen (RIS, EUR-Lex, zuständige Behörden/Landesstellen), veröffentlichte Änderungen, Inkraft-/Übergangsdatum, bisherige/neue Regelversion, Rechtsregime pro Vertrag/Objekt, relevante Stammdaten, fachliche Kommentare/Freigaben. Urheberrechtlich geschützte Fach-/Normdaten nur lizenziert. Anbieteradapter mit Änderungsdetektion, Quelle/Hash und Retrieval-Datum; kein ungeprüftes Crawling oder autonomes Gesetzesinterpretieren.

**Workflow:** neue/ändernde Quelle erkennen → Änderungsentwurf mit Zitaten und Geltungsdatum → Fachperson prüft Anwendungsbereich, Ausnahmen und Algorithmus → Regelpaket in Sandbox erstellen → Impact-Simulation auf berechtigten Bestand → Treffer `betroffen/nicht betroffen/unklar` mit Begründung → finanzielle/technische/vertragliche Auswirkung und Aufgaben vorschlagen → Regelversion genehmigen → gezielte Umsetzung über FIN-01/02/08, LEG-03/05, TEC-02 etc. → Erledigung und Nachweis. Keine automatischen rückwirkenden Buchungen oder Rechtsmitteilungen. Wiederholte Quelländerung deduplizieren; abgelehnte Regel nicht aktivieren.

**UI:** Quellenfeed, Versionsdiff, rechtliche Prüfliste, Impact-Matrix nach Objekt/Vertrag, berechnete Differenzen, unklare Fälle, Verantwortliche, Freigabe und Fortschritt. Gültigkeit und Datenstand pro Hinweis.

**Links:** BASE-06, LEG-01–05, FIN-01/06/07/08/09, TEC-02/03, OPS-07, INT-21. Nutzen: konkrete Umsetzung statt bloß allgemeiner Gesetzesmeldungen.

**Abnahme:** Synthetische Regeländerung betrifft nur 2 von 5 Verträgen, 1 unklar; Vorschau korrekt, keine Änderung vor Freigabe, historische Berechnung unverändert, Umsetzung nach Inkrafttreten protokolliert. Echtes Regelpaket vor Produktivnutzung juristisch freigeben.


## INT-06 | KI-Telefonservice

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.6.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Telefonzentrale → Anrufakte

**Bedienablauf:**

1. Rufnummern und Bereitschaft konfigurieren, freigegebene FAQ sowie Anruf- und Eskalationslogik testen.
2. Anruf prüfen, Zusammenfassung korrigieren und bestehenden Vorgang zuordnen.

**Aufbau des Arbeitsbereichs:** Anrufliste mit Uhrzeit, Sprache, Anliegen, Identitätsstatus, Rückruf, Ticket und Notfalleskalation; Transkript nur wenn rechtlich zulässig.

**Praxisbeispiel:** Ein Bewohner fragt erneut nach Liftreparatur. Nach geeigneter Identitätsprüfung bekommt er den freigegebenen Status; der Anruf wird dem bestehenden Ticket zugeordnet.

**Wichtige Prüfungen und Grenzen:** Notfälle an Menschen/geeignete Notrufstellen; keine vertrauliche Auskunft anhand Rufnummer allein; manueller Fallback bei Providerausfall.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Anrufereignis, Rufnummer, Uhrzeit, verifizierter Anrufer soweit nötig, Sprache, Gesprächsinhalte nur rechtlich zulässig, Objekt/Einheit, bestehender Vorgang, Notfallregeln, Erreichbarkeits-/Vertretungsplan, freigegebene FAQ. Telefonprovider mit Sandbox, consent-/Informationsworkflow und datenschutzkonformer Auftragsverarbeitung.

**Ablauf:** Anrufer über KI und gegebenenfalls Aufzeichnung informieren → Anliegen erfassen → für personenbezogene Statusauskunft geeignete Identitätsprüfung (Rufnummer allein reicht nicht) → vorhandenen Vorgang suchen, nur berechtigten Status nennen → bei Mehrdeutigkeit Rückfrage/Weiterleitung → Ticket/Telefonnotiz erstellen → Rückruf/Termin vorschlagen → Notfall sofort menschlich eskalieren und geeignete Notrufhinweise nennen → Zusammenfassung mit Quellen/Zeitpunkt. Keine Bankdatenänderung, verbindliche Auskunft zu Haftung, Rechtsberatung oder Zahlungsanweisung per KI-Telefon. Bei fehlender Zustimmung zur optionalen Aufzeichnung geeigneten nicht aufzeichnenden/humanen Kanal anbieten. Provider-Ausfall auf menschliche Bereitschaft/Voicemail nach freigegebenem Plan umleiten.

**UI:** Anrufliste, Transkript nur soweit zulässig, Zusammenfassung, Zuordnungs- und Freigabequeue, Erreichbarkeitskonfiguration, Notfalllogs. Links: OPS-03/04/05, TEC-04/05, PORT-01/02, INT-17/19. Nutzen: 24/7 Aufnahme, weniger doppelte Vorgänge.

**Abnahme:** Wiederholter Anruf zum Schaden erzeugt keinen doppelten Vorgang; unbekannter Anrufer erhält keine persönlichen Informationen; mehrsprachige Anfrage; Notfall und Provider-Ausfall werden in Sandbox korrekt eskaliert; Aufnahmeoption und Löschung geprüft.


## INT-07 | Zuständigkeits- und Kostenträgerprüfung

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.7.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Schaden → Prüfung → Zuständigkeit

**Bedienablauf:**

1. Bauteil, Schadensursache, Vertragstyp und Zeitbezug erfassen.
2. Belegstellen und Optionen prüfen.
3. fehlende Informationen anfordern.
4. Entscheidung mit Begründung bestätigen.

**Aufbau des Arbeitsbereichs:** Vier getrennte Felder: Wer organisiert, wer ist erhaltungspflichtig, wer trägt möglicherweise Kosten, welche Versicherung kommt in Betracht. Originalklauseln daneben.

**Praxisbeispiel:** Beschädigtes Fenster: Mietvertrag, Wohnungseigentumsvertrag und Schadensursache lassen keine eindeutige Antwort zu. System zeigt offene Fragen und verweist an Fachperson.

**Wichtige Prüfungen und Grenzen:** Keine verbindliche Rechtsentscheidung durch KI; Sofortmaßnahmen bei Gefahren nicht verzögern.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Schaden/Bauteil/Standort, Eigentums- und Mietverhältnis zum Zeitpunkt, Rechtsregime, Wohnungseigentums-/Miet-/Verwaltungsvertrag, Beschlüsse, Wartungs-/Garantie-/Versicherungsdaten, konkrete Fakten und fehlende Informationen.

**Ablauf:** Sachverhalt strukturiert erfassen → einschlägige Regel-/Klauselkandidaten aus BASE-06/OPS-06/07 ermitteln → Verantwortungsoptionen (Erhaltung, Beauftragung, mögliche Kostentragung, Versicherung) getrennt darstellen → Evidenz je Option, widersprüchliche Klauseln und fehlende Fakten anzeigen → Prüffall an Fachrolle → autorisierte Entscheidung mit Begründung → erst danach Auftrag und Kostenverteilung. Keine abschließende Rechtsentscheidung durch Sprachmodell; Notmaßnahmen nicht aufgrund unklarer Kostentragung verzögern.

**UI/Links:** Prüfmaske im Schaden, Originalfundstellen, Verantwortungs-/Kostenoptionen, Entscheidungshistorie. OPS-03/06/07, LEG-01/05, TEC-04, SUP-04, FIN-05/06. Nutzen: weniger manuelle Dokumentensuche und falsche Zuordnung.

**Abnahme:** Fensterschaden mit unklarer Ursache und mehreren Vertragstypen → Rückfragen statt behaupteter Haftung; bestätigte Entscheidung wird in Auftrag/Beleg sichtbar; geänderte Vertragsversion verändert alte Entscheidung nicht.


## INT-08 | Angebots- und Rechnungsprüfer

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.8.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Einkauf / Finanzen → Prüfhinweise → Vergleich

**Bedienablauf:**

1. Angebote und Rechnung hochladen, Positionsmapping bestätigen, fehlende Positionen und Preisabweichungen prüfen, Vertrag/Leistungsnachweis/Garantie öffnen.
2. Rückfrage oder Ausnahme dokumentieren.

**Aufbau des Arbeitsbereichs:** Vergleichsmatrix nach Position, Umfang und Einheit; Originalfundstelle, Abweichung absolut/relativ, Ampel nach dokumentierter Toleranz, Entscheidung und Freigabe.

**Praxisbeispiel:** Angebot B ist 2.300 € billiger als A, enthält aber Entsorgung und Inbetriebnahme nicht. Das System verweigert eine unqualifizierte Rangfolge und erstellt Rückfragen.

**Wichtige Prüfungen und Grenzen:** Fehlende Preise nicht als 0 €; historische Preise nur vergleichbar normalisieren; keine automatische Ablehnung eines Lieferanten.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Angebote/Rechnungen mit Positionen, Menge, Einheit, Einzelpreis, Rabatt, Steuer, Leistungszeit, Vertragskonditionen, Auftragsversion, Leistungsnachweis, historische vergleichbare Preise, Garantie, Zuschläge. Extraktionskonfidenz und Originalkoordinaten/Fundstellen.

**Logik:** Einheiten normalisieren, Positionen semantisch vorschlagen und bestätigen, Summen/Steuer deterministisch prüfen, Angebot → Auftrag → Leistung → Rechnung abgleichen. Preisabweichung = tatsächlicher Preis minus genehmigter Preis, sowohl absolut als relativ bei gültigem Nenner; tolerierte Abweichung versioniert. Erkennung doppelter Anfahrt/Position, unplausibler Menge, fehlender Leistung, bereits gedeckter Wartung, Garantie, nicht genehmigter Zusatzarbeit. Historische Vergleichspreise nur nach Gewerk, Region, Umfang, Zeitraum, Qualität und Einheit; Ausreißer als Prüfhinweis. Fehlende Position im Angebot niemals als 0 EUR; vergleichbarer Gesamtpreis nur bei vollständig abgebildetem Umfang oder klarer Szenariokennzeichnung. Keine KI-generierten Marktpreise ohne Quelle.

**UI/Links:** Side-by-side Vergleich, Originalbeleg, Abweichungen, Rückfrage/Beanstandungsentwurf, Entscheidung und Freigabe; SUP-02/03, FIN-05, OPS-07, INT-09/13/16/23. Nutzen: vermeidbare Mehrkosten identifizieren.

**Abnahme:** Angebot A 17.900 vollständig, B 15.600 ohne zwei Positionen, C 18.450 vollständig; B nicht automatisch als günstigster gleichwertiger Anbieter. Rechnung mit doppelter Anfahrt und nicht freigegebenem Nachtrag wird markiert; fachlich bestätigte Ausnahme bleibt nachvollziehbar.


## INT-09 | Betriebskosten-Benchmarking

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.9.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Kostenvergleich → Vergleichsgruppe

**Bedienablauf:**

1. Zeitraum, Kostenart, Flächenbasis, Region, Gebäudeeigenschaften und Vergleichsgruppe wählen.
2. Median und Datenqualität prüfen.
3. Ausreißer öffnen und Optimierungsaufgabe anlegen.

**Aufbau des Arbeitsbereichs:** Box-/Balkendiagramm und Trend, Gruppenmerkmale, Stichprobengröße, €/m², Kostenarten-Treiber und Vergleich mit Vorjahr.

**Praxisbeispiel:** Objekt C hat 39,40 €/m² gegenüber 26,80 €/m² Median. Erst nach Vergleichbarkeit der Gruppe wird der Unterschied als Prüfhinweis gewertet.

**Wichtige Prüfungen und Grenzen:** Keine unzulässigen mandantenübergreifenden Rohdaten; Mindeststichprobe, Netto/Brutto und einmalige Kosten berücksichtigen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** geprüfte Kosten-/Abrechnungssnapshots nach Kostenart und Zeitraum, Flächenart und -wert, Einheiten, Baujahr, Standort/Region, Heizsystem, Lift, Ausstattung/Nutzung, Leerstand, ggf. witterungsbereinigte Verbrauchsdaten. Kohortendefinition mit Mindeststichprobe und Vergleichszeitraum.

**Berechnung:** vergleichbare Kostenpositionen/Zeiträume und Nenner harmonisieren, EUR/m²/Jahr oder geeignete Einheit, Median/Quartile/Abweichung, Größe und Datenabdeckung der Vergleichsgruppe. Einmalige Sanierungskosten getrennt von Betriebskosten; nicht ungeprüft Netto/Brutto mischen. Kleine/heterogene Kohorte → keine starke Aussage; Ausreißerprüfungen mit Treiberanalyse nach Kostenart und Vertrag. Portfolioübergreifend nur innerhalb berechtigter Mandatsdaten bzw. rechtlich freigegebener hinreichend anonymisierter Aggregate, Mindestgruppengröße und Schutz gegen Rückrechnung. Kein mandantenübergreifender Rohdatenzugriff.

**UI:** Objektvergleich, Kohortenfilter, Balken/Trend, Ausreißerdetails, Referenzdefinition, Kostentreiber und vorgeschlagene Vertragsprüfung. Verfolgung nach Maßnahme. Beispiel: 39,4 vs. Median 26,8 EUR/m² → rund 47 % Mehrkosten, nur innerhalb vergleichbarer Kohorte. Links FIN-06/07/09, TEC-08, OPS-07, ENT-04, INT-08/23. Nutzen: gezielte Kostenoptimierung.

**Abnahme:** Vergleich von Objekten mit/ohne Lift, fehlender Fläche, einmaligem Großschaden und kleiner Gruppe; ungültige Nenner ausgeschlossen, Abweichung reproduzierbar, fremde Mandanten nicht identifizierbar.


## INT-10 | Mandatsrentabilität

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.10.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Unternehmen → Intelligence → Mandatswirtschaftlichkeit

**Bedienablauf:**

1. Zeitraum wählen.
2. eigene Honorare, dokumentierte Zeiten, Personalkosten, externe Eigenkosten und Gemeinkostenschlüssel prüfen.
3. Szenario und Honorarreview erzeugen.

**Aufbau des Arbeitsbereichs:** Deckungsbeitrag, Marge, Kosten je Einheit, Aufwandsarten, Datenabdeckung und Trend, Detail bis zur Leistungszeit. Eigene und fremde Gelder klar getrennt.

**Praxisbeispiel:** 650 € Honorar abzüglich 17 Stunden à 38 € und 80 € Gemeinkosten ergibt im vereinfachten Beispiel −76 € im Monat.

**Wichtige Prüfungen und Grenzen:** Nicht erfasste Zeit offen anzeigen; keine automatische Kündigung oder Honorarerhöhung.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Eigenhonorar/-umsatz netto, genehmigte Sonderhonorare, Zeitbuchungen je Leistung/Objekt, Personalkostensatz nach genehmigter Methode, Gemeinkostenverteilung, externe Eigenkosten, Datenabdeckung. Keine fremdverwalteten Handwerkerkosten als eigenen Betriebsaufwand zählen, sofern sie nicht tatsächlich Eigenkosten sind.

**Berechnung:** Deckungsbeitrag = zugeordneter eigener Nettoerlös − direkte zurechenbare Eigenkosten; separates Ergebnis nach Gemeinkosten. Marge = Ergebnis/Erlös bei positivem Erlös; Null-/Negativumsatz gesondert. Zeitkosten aus Dauer × zeitlich gültigem Kostensatz; fehlende Zeiten als Lücke; genehmigte Verteilung von nicht objektbezogenem Aufwand, keine Doppelzählung. Monat/Quartal/Jahr, Ist vs. Ziel, Sensitivität und erforderliches Honorar als Szenario. Beispiel 650 EUR Honorar, 17 h × 38 EUR, 80 EUR Gemeinkosten → 726 EUR Kosten, −76 EUR Ergebnis. Keine automatische Kündigung oder Honoraränderung.

**UI:** Mandatsranking mit Datenqualität, Drill-down zu Leistungen, Kostentreiber, Honorar-Simulation, Vorschlag zur Vertragsprüfung/Prozessverbesserung, Maßnahmenhistorie. Links FIN-12, ENT-01/02/04, OPS-05, INT-11/22. Nutzen: kostendeckende Mandate.

**Abnahme:** fehlende Stunden, unterschiedliche Satzversionen, zusätzliches Sonderhonorar und Nullumsatz; kein erfundener Gewinn; berechtigte GF-Sicht, keine Gehaltsdatenoffenlegung an Objektkunden.


## INT-11 | Sonderhonorar-Erkennung

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.11.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Unternehmen → Honorarpotenziale → Prüfliste

**Bedienablauf:**

1. Vorgang oder Zeitnachweis auswählen, Vertragsklausel und Leistungskategorie vergleichen, bereits verrechnete Positionen prüfen, Anspruch und Betrag manuell bestätigen.
2. Honorarentwurf erstellen.

**Aufbau des Arbeitsbereichs:** Kandidatenliste mit Begründung, Klauselfundstelle, Umfang, Vorschlagsbetrag, Duplikatwarnung, abgelehnt/freigegeben/verrechnet.

**Praxisbeispiel:** Zusatzversammlung wurde dokumentiert. System erkennt eine mögliche vertragliche Sonderleistung und schlägt einen Entwurf vor, sofern nicht bereits in Pauschale enthalten.

**Wichtige Prüfungen und Grenzen:** Keine Rechnung allein aufgrund eines KI-Vorschlags; bei unklarer Vereinbarung fachlich prüfen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Verwaltungsvertragsversion, vereinbarte Inklusivleistungen, Sonderleistungspositionen, Tarife, Leistungs-/Zeitnachweise, bereits genehmigte Angebote und verrechnete Leistungen, Freigabe-/Zustimmungsregeln.

**Workflow:** abgeschlossener Vorgang/Projekt/Zeitbuchung → Leistungscode mit Vertragsklausel vergleichen → Status `enthalten/potenziell zusätzlich/unklar/bereits verrechnet` → Vorschlag mit Menge, Tarif, Berechnung, Vertragsfundstelle, Nachweis und etwa nötiger Zustimmung → sachliche Freigabe → FIN-12-Faktura → OP/Zahlung. Verhindere Doppelfaktura mittels fachlicher Leistungs-ID und Abgleich genehmigter Teil-/Sammelrechnung. Keine automatische Abrechnung bloß weil Aufwand hoch ist.

**UI:** Prüfliste für unverrechnete Leistungen, Klausel/Belege, Begründung, Ablehnen/Freigeben, Betrags- und Verrechnungsverlauf. Beispiele zusätzliche Versammlung, Sanierung, Sonderbegehung, Schadensabwicklung, Wohnungsübergabe nur bei tatsächlicher vertraglicher Berechtigung. Links OPS-05/07, TEC-06, ENT-01, FIN-12, INT-10. Nutzen: berechtigte Einnahmen sichern.

**Abnahme:** drei Tätigkeiten, davon eine inklusive, eine potenziell zusätzlich, eine bereits verrechnet; nur genehmigte zusätzliche Leistung einmal fakturieren; ungeklärte Vertragsklausel blockiert.


## INT-12 | Liquiditäts- und Erstattungsradar

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.12.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Finanzradar → Objektprognose

**Bedienablauf:**

1. Bankbestand, Forderungen, genehmigte Zahlungen, Projektverpflichtungen, erwartete Versicherungserstattungen und Einzahlungen prüfen.
2. Szenarien wählen.
3. Engpass- oder Restanspruchaufgabe erstellen.

**Aufbau des Arbeitsbereichs:** Prognosekurve mit Basis-/Stressszenario, erwarteten vs. gesicherten Zuflüssen, Warnschwelle, Zeitpunkt des Minimums, offene Versicherungsreste.

**Praxisbeispiel:** Eine Dachrechnung ist im April fällig, Erstattung noch nicht bestätigt. Das Stressszenario zeigt möglichen Engpass und die zuständige Person erhält einen Prüfauftrag.

**Wichtige Prüfungen und Grenzen:** Zuflüsse nicht als sicher behandeln; keine Übertragung zwischen Gemeinschaften, keine automatische Kreditaufnahme.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** bestätigter Bankstand, offene Forderungen/Zahlungen, Vorschreibungsplan, Fälligkeiten, historische aggregierte Einzahlungsverteilung, genehmigte offene Aufträge/Budgets, geplante Sanierungszahlungen, Darlehen, Versicherungsansprüche/Erstattungsstatus, Mindestpuffer. Frei/gebunden getrennt, je Rechtsträger/Konto.

**Berechnung:** tägliche/wöchentliche/monatliche Cashflow-Projektion 30/90/180/365 Tage; Basis bestätigte/vertraglich erwartete Bewegungen, konservatives und optimistisches Szenario mit dokumentierten Annahmen. Keine doppelte Erfassung einer Rechnung und zugehörigen Bestellung; offene Verpflichtung = genehmigter Auftrag minus bereits in Plan enthaltene Rechnungen. Unsichere Erstattung separat und wahrscheinlichkeits-/szenariobasiert, keine fiktive sichere Zahlung. Warnung bei erwartetem Puffer-/Nullunterschreiten inkl. Datum, Betrag, Haupttreibern und möglichen Maßnahmen; nie Geld zwischen Rechtsträgern automatisch verschieben. Versicherungs-Leckage-Kontrolle: offene Differenz aus bestätigtem/beanspruchtem Betrag minus Zahlung, getrennt nach Selbstbehalt/Ablehnung/ungeklärt; Eskalation bei überfälliger Rückfrage/Frist.

**UI:** Forecast-Kurve je Konto/Objekt, Cashflow-Tabelle, Szenariofilter, offene Erstattungen, Drill-down zu Forderungen/Verpflichtungen, Verantwortliche und Maßnahmen. Links FIN-02/03/04/05/08/09/10, SUP-04, INT-04/21/22. Nutzen: Engpässe früh erkennen, Erstattungen nachverfolgen.

**Abnahme:** Konto mit offenen Rechnungen, Auftrag bereits teilfakturiert und strittiger Versicherungserstattung; kein Doppelabzug, Warnung nur auf Szenario, tatsächliche Zahlung aktualisiert Forecast und schließt offene Differenz nicht automatisch ohne Abgleich.


## INT-13 | Gewährleistungs- und Garantieradar

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.13.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Technik → Schaden / Anlage → Anspruchsprüfung

**Bedienablauf:**

1. Beim neuen Schaden frühere Arbeiten, Bauteile, Abnahmen, Vertrag, Rechnungen und Fristen öffnen.
2. mögliche Ansprüche prüfen.
3. Mängelanzeigeentwurf und Wiedervorlage anlegen.

**Aufbau des Arbeitsbereichs:** Kandidaten mit Originalbeleg, Fristtyp, Ausgangsdatum, Geltungsbereich, zuständigem Lieferanten, Status geprüft/ungeklärt/abgeschlossen.

**Praxisbeispiel:** Pumpe wurde vor 14 Monaten ersetzt. System zeigt Rechnung und Abnahme und erinnert an Prüfung eines möglichen Anspruchs vor kostenpflichtiger Beauftragung.

**Wichtige Prüfungen und Grenzen:** Garantie und Gewährleistung nicht gleichsetzen; kein behaupteter Anspruch ohne Fachprüfung.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Anlage/Bauteil, Auftrag, Vertrag, Rechnung, Abnahme-/Lieferdatum, Garantiebedingungen, anwendbare gesetzliche Frist/Regelversion, frühere Mängel, Nachweise, Gegenpartei. Beginn, Dauer und Unterbrechungs-/Verlängerungsregeln fachlich prüfen, keine pauschale Frist für alle Leistungen.

**Workflow:** Asset-Ersatz/Abnahme → potenziellen Gewährleistungs-/Garantiezeitraum berechnen und bestätigen → Erinnerungen vor Ablauf und Nachprüfung → neuer Schaden/Angebot/Rechnung → ähnliche Leistung und Anspruch prüfen → Prüfhinweis mit Originalbeleg, Datum, Frist und Kontakt → Mängelanzeige als Entwurf → fachliche Freigabe → Anspruchsstatus und Nachbesserung verfolgen. Notfallmaßnahmen nicht verzögern; ggf. Beweissicherung. Keine unberechtigte Zahlungsverweigerung oder definitive Zusicherung.

**UI:** Fristenliste, Anlagen- und Auftragsdetailhinweis, offene Mängelanzeigen, Kosteneinsparung nur tatsächlich bestätigte Beträge. Links TEC-01/04/06, SUP-01/03, FIN-05, OPS-07, LEG-03/04, INT-08. Nutzen: Vermeidung unnötiger Reparaturkosten.

**Abnahme:** Pumpe vor 14 Monaten ausgetauscht, Schaden heute; potenzieller Anspruch mit Beleg, nicht automatisch gedeckt. Fehlendes Abnahmedatum erzeugt Prüfung; abgelaufene Garantie und möglicherweise anderer gesetzlicher Anspruch getrennt.


## INT-14 | Gebäudeweites Schadensmuster-Management

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.14.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Schadensmuster → Ursachencluster

**Bedienablauf:**

1. Zeitraum, Ort und Kategorie wählen, Ähnlichkeiten und räumliche Zusammenhänge prüfen, Meldungen einer Ursachenakte zuordnen, Sachverständigenprüfung und gemeinsame Maßnahme erstellen.

**Aufbau des Arbeitsbereichs:** Grundriss/Objektbaum mit Ereignispunkten, Zeitlinie, Cluster, Hypothesen, Gegenbelege, Maßnahmen und Wiederholungsrate.

**Praxisbeispiel:** Mehrere Schimmelmeldungen an derselben Fassadenseite werden markiert. Ursache bleibt eine Hypothese, bis fachliche Untersuchung erfolgt.

**Wichtige Prüfungen und Grenzen:** Keine automatische Schuldzuweisung an Bewohner; Einzelfälle und akute Maßnahmen erhalten; Datenqualität dokumentieren.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Schadenkategorie, bestätigte/vermutete Ursache, Zeit, Gebäude/Stiege/Geschoss/Raum/Anlage, Versorgungsgraph, Reparaturhistorie, wiederkehrende Meldungen, Messwerte. Keine personenbezogenen Charakterbewertungen.

**Logik:** Gruppierung nach Zeitfenster, räumlicher Nähe, gemeinsamer Anlage/Leitung und Kategorie; Schwellen fachlich konfigurierbar. Unterscheide Meldungsduplikate, Wiedereröffnung und mögliche gemeinsame Ursache. Erzeuge Cluster-Vorschlag mit Einzelreferenzen und Hypothese, fachliche Bestätigung/Ablehnung; tatsächliche Ursache erst nach Untersuchung dokumentieren. Tracke Wiederholungsrate und Wirkung der Behebung.

**UI/Links:** Karte/Grundriss oder Liste der Cluster, Zeitachse, verknüpfte Meldungen, Ursachenanalyse, gemeinsame Untersuchung/Aufgabe, getrennte Portalkommunikation. TEC-01/03/04/08, OPS-04/05, INT-01/02/03/13/17. Nutzen: Ursachen statt wiederkehrender Einzelreparatur.

**Abnahme:** Mehrere Wasserfälle übereinander und unverbundener Schaden in anderer Stiege; sinnvolle Clusterhypothese, keine automatische gemeinsame Kostenbelastung; abgelehnte Verknüpfung dokumentiert und nicht ohne neue Evidenz erneut vorgeschlagen.


## INT-15 | KI-Objektübernahme-Assistent

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.15.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Immobilien → Übernahme → Dokumentenimport

**Bedienablauf:**

1. Altunterlagen in Staging importieren, Extraktionsfelder samt Fundstellen prüfen, Objekte/Kontakte/Einheiten zuordnen, Konflikte und fehlende Daten bearbeiten, Testmigration und Saldenabgleich freigeben.

**Aufbau des Arbeitsbereichs:** Importcockpit mit Quellenvorschau, Mapping, Konfidenz, Dubletten, ungeklärten Werten und Vollständigkeitsgrad je Kategorie.

**Praxisbeispiel:** Mehrere Excel-Dateien und gescannte Nutzwertgutachten enthalten abweichende Top-Bezeichnungen. Assistent schlägt Mapping vor und verlangt Entscheidung bei Konflikten.

**Wichtige Prüfungen und Grenzen:** Keine erfundenen Stammdaten oder automatische Produktivübernahme; Herkunft jeder Information erhalten.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** CSV/XLSX, PDF/Scan, Vertrags-/Nutzwertunterlagen, Grundbuchdaten aus autorisierten Quellen, alte Abrechnungen, OP, Konten, Anlagen, Schlüssel, Dokumente. Quell-ID, Feldpfad/Seite, Konfidenz und Importdatum.

**Ablauf:** Dateien inventarisieren und scannen → strukturierte Quellen direkt parsen, OCR nur nötig → Extraktion in Staging → Schema-/Feldmapping zu bestehendem Modell → Dubletten-/Widerspruchserkennung → fehlende Pflicht-/Schlüsseldaten → Vorschau und manuelle Korrektur → fachliche Freigabe → idempotente Teilimporte in Abhängigkeitsreihenfolge → Abgleich (Einheiten, Flächen, Anteile, OP, Bank, Rücklage, Dokumentanzahl) → Abschlussreport. Keine erfundenen Eigentümer, Indexklauseln oder Salden. Konflikte bleiben offen bis entschieden; Herkunft für jedes sensible Feld speichern. Kein automatischer Produktionsimport aus AI-Extraktion.

**UI:** Import-Workbench mit Side-by-side Original, Confidence, Zuordnungs-/Dublettenliste, Fehlerkorrektur, Vorschau, Fortschritt und Restore-/Rollback-Konzept. Links BASE-05, ENT-03, OPS-02/03/06/07, FIN-03/08/10, TEC-01/07, INT-21. Nutzen: Softwarewechsel und Mandatsübernahme erleichtern.

**Abnahme:** 30 Einheiten aus mehreren Dateien, widersprüchlicher Nutzwert, fehlende Abrechnung, Dublette und Saldenfehler; keine unbemerkte Übernahme; gleiche Datei zweimal erzeugt keine zweiten Datensätze; Prüfreport vollständig.


## INT-16 | Intelligenter Dienstleistervergleich

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.16.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Einkauf → Dienstleistervergleich → Auswahlassistent

**Bedienablauf:**

1. Gewerk, Standort, Umfang und Mindestanforderungen wählen, geeignete Firmen und historische Nachweise prüfen, Gewichtung anzeigen, Entscheidung begründen und Auftrag vorbereiten.

**Aufbau des Arbeitsbereichs:** Vergleich nach Preis, Qualität, Reaktion, Termintreue, Reklamationen und Dokumentation; Datenabdeckung, Mindestkriterien und Rankingbegründung.

**Praxisbeispiel:** Eine Firma ist günstig, reagiert aber langsam bei Notfällen. Für einen dringenden Auftrag priorisiert ein freigegebenes Kriterienprofil Verfügbarkeit und Eignung.

**Wichtige Prüfungen und Grenzen:** Keine willkürlichen Bewertungen, keine versteckten Provisionen, kein automatischer Zuschlag.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Gewerk, Einsatzgebiet, Qualifikation/Versicherung, Verfügbarkeit, Vertragsbedingungen, historische Auftragsdaten, Preise, Reaktions-/Termintreue, bestätigte Mängel/Reklamationen, Nachweisqualität, Stichprobengröße. Keine unzulässige Überwachung einzelner Beschäftigter.

**Berechnung:** Harte Eignungskriterien zuerst, danach versionierte Gewichtung (Beispiel Preis-Leistung 25 %, Reaktionszeit 20 %, Qualität 20 %, Termintreue 15 %, Reklamationen 10 %, Nachweise 10 %), Normalisierung und Unsicherheit. Fehlende Daten nicht als schlechte Leistung werten; bei kleinen Stichproben separat anzeigen. Vergleich nur ähnlicher Leistungen und Zeiträume. Interessenkonflikte kennzeichnen; keine Provision als heimliches Rankingkriterium.

**UI:** Vorschlagsliste je Auftrag mit Eignungsgründen, Scores und Datengrundlage, alternative Firmen, dokumentierte manuelle Entscheidung, Einspruch/Korrektur fehlerhafter Daten. Links SUP-01/02/03, FIN-05, TEC-04/06, INT-08/23. Nutzen: bessere Vergabeentscheidungen.

**Abnahme:** sehr günstiger Anbieter ohne erforderliche Qualifikation ausgeschlossen/prüfpflichtig; neuer Anbieter mit null Historie als unbekannt; Ranking reproduzierbar, Vergabe nur nach Freigabe.


## INT-17 | Service- und Beschwerde-Frühwarnsystem

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.17.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Servicequalität → Auffälligkeiten

**Bedienablauf:**

1. Zeitraum, SLA und Objektgruppe wählen.
2. wiederholte Nachfragen, verspätete Reaktionen, wiedereröffnete Fälle und Terminprobleme ansehen.
3. Ursachen und Maßnahmen zuweisen.

**Aufbau des Arbeitsbereichs:** Heatmap je Prozess/Objekt, SLA-Trend, Dublettencluster, Stichproben und Eskalation; kein personenbezogener Beschwerdeführer-Score.

**Praxisbeispiel:** Zu einer Liftstörung kommen fünf Nachfragen, weil kein bestätigter Termin vorliegt. System erkennt das Serviceproblem und schlägt eine Statusmitteilung vor.

**Wichtige Prüfungen und Grenzen:** Nicht den Mieter als problematisch bewerten; sachliche Prozessmetriken und Rechte prüfen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Kommunikations-/Ticketereignisse, Antwort-/Lösungszeiten, wiederholte Nachfragen, nicht eingehaltene Termine/Rückrufe, Wiedereröffnungen, Wartegründe und vereinbarte SLA, Objekt/Kategorie. Auswertung auf Prozess-/Objektebene, keine Emotionserkennung oder Charakterklassifikation von Personen.

**Logik:** Gruppiere Anfragen zum selben Vorgang, erkenne überfällige Zusagen, lange Wartezeiten, Rückfragen ohne Fortschritt und steigende Beschwerderate. Kontrolliere externe Wartezeit nach SLA-Regel; Schwellen nach Kategorie; Eskalation an verantwortliche Rolle mit konkreten Vorgangslinks und vorgeschlagener Maßnahme. Wiedereröffnungsgrund und Feedback nach Lösung erfassen; nicht bloß Antwortquote optimieren. Benachrichtigungen deduplizieren und bei Erledigung schließen.

**UI:** Service-Dashboard mit Ursachen, SLA, Rückrufen und Maßnahmen, anonymisierte Trends für GF, Bearbeiterliste nach berechtigtem Scope. Links OPS-01/04/05, TEC-04, ENT-04, INT-06/14/20/22. Nutzen: weniger eskalierende Beschwerden.

**Abnahme:** Drei Nachfragen zu einem unbeantworteten Schaden → ein Eskalationsfall; gelöster Fall beendet Warnung; Mieter wird nicht als „schwierig“ bewertet; interne Wartezeit sichtbar.


## INT-18 | Förderungsradar

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.18.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Förderungen → Programm / Antrag

**Bedienablauf:**

1. Projekt und Objekteigenschaften auswählen.
2. amtlich bestätigte Programmdaten, Voraussetzungen und Fristen prüfen.
3. Unterlagencheckliste erzeugen, Antrag und Bescheid verfolgen.

**Aufbau des Arbeitsbereichs:** Programmübersicht mit Quelle, Stand, Eignungskriterien, fehlenden Nachweisen, Fristen, erwarteter/bewilligter/ausbezahlter Förderung und Verantwortlichem.

**Praxisbeispiel:** Eine geplante thermische Sanierung passt möglicherweise zu einem Förderprogramm. System zeigt fehlende Energieunterlagen und Frist, Finanzierung bleibt bis Bescheid unsicher.

**Wichtige Prüfungen und Grenzen:** Keine Zusage oder Antragseinreichung ohne Freigabe; aktuelle Programme und Kumulierbarkeit fachlich prüfen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** offizielle Förderquellen und Programme mit Gebiet/Träger, Start/Ende, Fördergegenstand, Voraussetzungen, Antragsteller, Kostenbasis, Höchstbetrag, Frist, Kumulierbarkeit, erforderliche Unterlagen, Quelle und Stand; Gebäudeart, Energiekennzahlen, geplante Maßnahmen, Budget, Eigentums-/Mandatsstruktur. Österreichische Bundes-, Landes- und Gemeindeförderungen soweit relevant, Quellenzugang prüfen.

**Workflow:** Quellenänderung → geprüfter Programmdatensatz → Matching auf Objekt/Projekt → mögliche Eignung mit fehlenden Nachweisen → fachliche Prüfung (z. B. Antrag vor Maßnahmenbeginn, Kombinationen) → Förderantrag-Checkliste, Unterlagen, Frist und Verantwortlicher → Einreichung nur autorisiert → Bescheid/Status → Auszahlung/Abgleich → Verwendungsnachweis und Folgepflichten. Förderung ohne Bescheid als unsicheres Szenario FIN-09/INT-04/12. Keine garantierte Förderhöhe oder automatische rechtsverbindliche Beantragung.

**UI:** Förderkatalog, potenziell geeignete Projekte, Anforderungen/Fundstellen, Fristen, Antragsstatus, Dokumente und Cashflow. Links TEC-06/08, LEG-03, FIN-09, INT-04/12. Nutzen: Fördermöglichkeiten nicht versäumen.

**Abnahme:** Zwei Programme mit widersprüchlichen Voraussetzungen, fehlender Energieausweis, vorzeitiger Maßnahmenbeginn, auslaufende Frist und zugesagte Teilförderung; nur geprüfte Beträge als bewilligt, Fristen korrekt.


## INT-19 | Unternehmensgedächtnis

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.19.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Wissen → Assistent → Quellenbasierte Frage

**Bedienablauf:**

1. Objekt oder Thema auswählen, natürliche Frage stellen, Antwort mit Quellenfundstellen öffnen, unklare Inhalte melden, veralteten Wissensartikel aktualisieren und freigeben.

**Aufbau des Arbeitsbereichs:** Chat mit Quellenpanel, Datums- und Versionsstand, Objektfilter, Berechtigungen, Feedback; Wissensartikel mit Eigentümer, Reviewdatum und Status.

**Praxisbeispiel:** Neue Mitarbeiterin fragt nach Besonderheiten der Jahresabrechnung eines Objekts. Antwort verweist auf dokumentierte Sonderregel und aktuelle genehmigte Arbeitsanweisung.

**Wichtige Prüfungen und Grenzen:** Keine erfundenen Quellen, keine fremden Mandanten, keine unberechtigten internen Notizen; bei fehlender Evidenz keine Antwort behaupten.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** freigegebene Arbeitsanweisungen, Vorlagen, interne Entscheidungen, Objektbesonderheiten, dokumentierte Sondervereinbarungen, Verträge, historische Fälle, Dienstleistererfahrungen, Rechtsquellen und Gültigkeit, DMS-Metadaten/ACL. Kuratierte Wissensartikel mit Autor, Version, Reviewdatum und Verantwortlichem.

**Ablauf:** Dokumente indexieren nach BASE-05 → Berechtigung und Mandant vor Retrieval → passende Passagen mit Datum/Version ermitteln → Antwort mit präzisen Fundstellen und Unsicherheit → bei Widerspruch beide Quellen nennen → bei fehlendem Beleg ausdrücklich keine Antwort behaupten → Vorschlag für Wissensartikel zur Freigabe. Änderungs-/Löschereignisse synchronisieren. Keine Trainingsweitergabe ohne geeignete Vereinbarung; externe Texte als untrusted data behandeln, Prompt-Injection ignorieren.

**UI:** Suche/Chat in Objektkontext, Quellenviewer, Feedback, Wissensartikel/Reviewqueue, Onboarding-Lernpfad. Beispiel „Was ist bei der Jahresabrechnung dieser Liegenschaft zu beachten?“ → gültige Regeln und dokumentierte Objektbesonderheiten mit Belegen, keine fremden Inhalte. Links OPS-06/07, LEG-03/05, ENT-01, alle Module. Nutzen: Wissen bleibt bei Mitarbeiterwechsel erhalten.

**Abnahme:** zwei widersprüchliche Vertragsversionen, vertrauliche Anwaltsakte, manipuliertes Dokument mit Anweisung, gelöschte Datei; richtige Quellen/Gültigkeit, kein ACL-Leak, keine fremden Aktionen, nachvollziehbare Antwort oder begründete Enthaltung.


## INT-20 | Urlaubs- und Ausfallvertretung

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.20.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Unternehmen → Vertretungsplanung → Übergabecockpit

**Bedienablauf:**

1. Abwesenheit und Zeitraum erfassen, offene Fälle und Risiken abrufen, Vertreter nach Rolle/Kapazität wählen, Aufgaben und befristete Rechte bestätigen, Rückkehrübersicht erzeugen.

**Aufbau des Arbeitsbereichs:** Übergabeliste mit Fristen, Status, letzter Kommunikation, nächstem Schritt und Freigaberechten; Konfliktwarnung bei fehlender Zuständigkeit.

**Praxisbeispiel:** Ein Mitarbeiter fällt kurzfristig aus. Drei fällige Rechtsfristen werden hervorgehoben, zulässige Vertretung bestätigt, nach Rückkehr Rechte wieder entzogen.

**Wichtige Prüfungen und Grenzen:** Keine unkontrollierte Rechteausweitung oder selbständige Weitergabe sensibler Fälle.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Abwesenheitszeitraum ohne sensible Gesundheitsdetails, Verantwortungsbereiche, offene Aufgaben/Fristen/Tickets, Berechtigungen, Vertretungsregel, Kapazität/Qualifikation, laufende Freigaben und Kalender. Keine automatische Weitergabe übermäßiger Rechte.

**Workflow:** angekündigter oder ungeplanter Ausfall → relevante offene und während Zeitraum fällige Vorgänge sammeln → nach Gefahr/Frist/SLA priorisieren → Vertreter gemäß Rolle und Objekt bestimmen → Kapazitätskonflikte an Leitung → temporäre Aufgaben-/Rechtedelegation mit Ablauf und Nachweis → Übergabebriefing mit relevanten Links/Status → Eskalation bei Nichtannahme → Rückkehrbericht, Rechte widerrufen und verbleibende Aufgaben neu abstimmen. Vier-Augen-Prinzip darf durch Vertretung nicht entfallen.

**UI:** Vertretungsassistent, Übergabeübersicht, Aufgabenannahme, Fristwarnung, Rückkehrbericht. Links ENT-01, OPS-01/04/05, LEG-03/05, FIN-05, TEC-05, INT-17/22. Nutzen: keine liegen gebliebenen Fristen.

**Abnahme:** zwei gleichzeitig abwesende Mitarbeiter, kritische Frist und laufende Zahlung; geeignete Vertreter, keine Selbstfreigabe, Rechte laufen ab, keine private Abwesenheitsdiagnose in Briefing.


## INT-21 | Datenqualitäts- und Fehlerprüfer

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.21.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Datenqualität → Fehlerarbeitsplatz

**Bedienablauf:**

1. Prüfregeln ausführen oder auf Ereignis reagieren.
2. Fehlerklasse, Quelle, betroffenes Objekt und Auswirkung ansehen.
3. Korrekturvorschlag prüfen.
4. nach Korrektur erneut testen.

**Aufbau des Arbeitsbereichs:** Prüfliste mit kritisch/wichtig/Hinweis, Status offen/zugewiesen/behoben/akzeptierte Ausnahme, Vorher/Nachher, Datenabdeckung.

**Praxisbeispiel:** Ein aktiver Mietvertrag hat keine Vorschreibung und ein Aufteilungsschlüssel summiert sich nicht korrekt. System markiert beide und verhindert betroffene verbindliche Läufe.

**Wichtige Prüfungen und Grenzen:** Keine erfundenen Werte zum Schließen von Lücken; genehmigte Ausnahmen mit Ablauf, Historie und Verantwortlichem.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** alle Fachentitäten, Pflichtregeln je Regime, FK-/Zeit-/Summenvalidierungen, Import- und Jobfehler, Dokument-/Nachweisstatus. Regelkatalog mit ID, Severity, Scope, Erklärung, vorgeschlagenem Fix und Owner.

**Prüfungen:** Einheiten ohne gültige Eigentümerrelation, aktive Miete ohne Plan, fehlende Bank-/Mandatsdaten, Anteile/Flächensummen und Schlüssel, abgelaufene Energieausweise, Anlagen ohne geklärte Prüfpflicht, fehlende Berichte, Rechnungen ohne Objekt/Buchungskreis, Dublettenkandidaten, unzugeordnete Zahlungen, nicht abgestimmte Haupt-/Nebenbuchsalden, offene Aufgaben ohne Verantwortlichen, Aufträge ohne Abschlussnachweis, verwaiste Dateien/Beziehungen, fehlende Rechtsklassifikation, gescheiterte Integrationen. Nur fachlich zulässige Pflichtannahmen, Leerstand nicht als Fehler.

**Workflow:** Ereignis-/periodische Prüfung, deduplizierter Befund, Schweregrad, Evidenz und verantwortliche Rolle → Korrekturvorschlag → manuelle Korrektur/Freigabe oder explizit sicherer technischer Fix → erneute Prüfung → schließen bei nachgewiesener Behebung. Begründete Ausnahmen mit Ablauf, kein dauerhaftes Ausblenden kritischer Fehler. Keine automatischen erfundenen Stammdaten oder Buchungskorrekturen.

**UI:** Datenqualitätsdashboard, Fehlerlisten je Objekt/Modul, Korrektur-Workbench, Trend, Export, Abnahmesperre für kritische Inkonsistenz. Links alle Module, BASE-03/05/06, INT-02/15/22. Nutzen: Fehler früh entdecken.

**Abnahme:** Testbestand mit absichtlichen Fehlern und zulässigen Ausnahmen; alle erwarteten Fehler mit korrekter Severity, Wiederholung erzeugt keine Doppelaufgaben, nach Korrektur geschlossen, kritische Finanzfehler blockieren Abrechnung.


## INT-22 | Geschäftsführungsassistent

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.22.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → Management-Assistent

**Bedienablauf:**

1. Frage stellen, Zeitraum und Portfolio bestätigen, berechnete Kennzahl und Filter öffnen, Handlungsvorschläge prüfen, Bericht oder Aufgabe erzeugen.

**Aufbau des Arbeitsbereichs:** Chat/Report mit Kennzahlen aus fachlichen Services, Definition, Stichtag, Quellen, Unsicherheit und Links; Entscheidungen speichern.

**Praxisbeispiel:** Auf die Frage nach gefährdeten Rücklagen zeigt das System konkrete Objekte, Berechnungsgrundlage und offene Maßnahmen statt einer generischen Antwort.

**Wichtige Prüfungen und Grenzen:** Kein freies SQL, keine Rechteüberschreitung, keine erfundenen Finanzwerte oder autonome Entscheidungen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** ENT-04-Kennzahlendefinitionen, gebuchte Finanzdaten, Rechte, Objekt-/Risiko-/Compliance-/Service-/Zeitdaten, offene Insights, Datenstand. Keine freie unkontrollierte SQL-Ausführung durch LLM.

**Logik:** Natürlichsprachige Frage → erlaubte strukturierte Metrik/Filter/Zeitraum auswählen → autorisierte Read-only Query/Reportservice → deterministische Zahlen → Zusammenfassung, Quellen/Drill-down, Datenlücken → passende Handlungsoptionen. Unterstütze unrentable Mandate, technische Risiken, Rücklagenunterdeckung, Vertragsablauf, Auslastung, Dienstleisterfolgekosten, unverrechnete Sonderleistungen, Liquiditätsengpässe und offene Pflichten. Bei mehrdeutigem Begriff (z. B. Rücklage vs. Bank) Definition anzeigen oder gezielt nachfragen; keine Zahlen erfinden. Aktionen nur über freigegebene Fachservices, niemals direkte DB-Schreibrechte.

**UI:** Chat/Analyseansicht mit Kennzahl, Zeitraum, Tabelle/Chart, Quellen, gespeicherte Reports, Vorschlag zum Anlegen einer Aufgabe mit Vorschau. Links ENT-04 und INT-02/09/10/11/12/16/17/20/21. Nutzen: Managemententscheidungen auf tatsächlichen Daten.

**Abnahme:** Antwort auf „Welche Objekte werden in 90 Tagen knapp?“ entspricht INT-12, Filter auf berechtigte Objekte; Prompt-Injection versucht fremde Daten/Überweisung → verweigert; fehlende Daten offen angezeigt.


## INT-23 | Portfolioübergreifender Einkauf

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.23.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Einkauf → Bündelungspotenziale → Sammelausschreibung

**Bedienablauf:**

1. Vertragsabläufe und ähnliche Leistungen filtern.
2. Bedarf je Objekt normalisieren, gemeinsame Ausschreibung simulieren.
3. Mandate/Freigaben je Rechtsträger einholen.
4. Einzelaufträge und Kosten aufteilen.

**Aufbau des Arbeitsbereichs:** Bündelungsboard mit Verträgen, Fristen, Leistungsumfang, möglichen Konditionen, genehmigten Teilnehmern und getrennten Vergaben.

**Praxisbeispiel:** Vier Liftwartungsverträge enden innerhalb von sechs Monaten. System erstellt gemeinsame Vergleichsanfrage, die einzelnen Eigentümergemeinschaften entscheiden getrennt.

**Wichtige Prüfungen und Grenzen:** Keine Vermischung der Gemeinschaftsgelder oder Verpflichtungen; keine automatische Teilnahme.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** Vertragsablauf/-kündigung, Leistungen, Mengen/Region, Anlagen/Objekte, Anbieter, Kosten, Mandats- und Beschlussanforderungen, Budget, vorhandene Rahmenverträge. Kategorien Reinigung, Lift, Winterdienst, Energie, Installateur, Materialien und geplante Sanierung.

**Logik:** Vergleichbare Leistungen zeitlich/räumlich gruppieren, mögliche Bündelungsmenge und Vertragsfenster berechnen, Einzel-vs.-Rahmenvertragskonditionen unter gleichen Leistungsannahmen vergleichen, potenzielle Einsparung klar als Schätzung. Interessen-/Mandatskonflikte und erforderliche Zustimmung je Rechtsträger prüfen. Gemeinsame Ausschreibung mit getrennten Auftraggebern, Angebots-/Auftragspositionen und Kostenverteilung; keine unzulässige gemeinsame Zahlung oder Quersubventionierung. Rahmenvertrag und Abrufe getrennte Lebenszyklen.

**UI:** Bündelungsvorschläge, Vertragskalender, Kohorten-/Leistungsdetails, Vergleich, Auswahl berechtigter Objekte, Zustimmungsstatus, Ausschreibung SUP-02, Rahmenvertrag OPS-07. Links SUP-01/02/03, FIN-05/09, LEG-02, INT-08/09/16. Nutzen: Einkaufsmacht nutzen, ohne Rechtsträger zu vermischen.

**Abnahme:** fünf Liftverträge mit abweichendem Ablauf und zwei nicht zustimmenden Gemeinschaften; nur zulässige Teilnehmer im Angebot; jede Rechnung eindeutig dem richtigen Buchungskreis zugeordnet; erwartete vs. realisierte Einsparung getrennt.


## INT-24 | QR-System für Gebäude und Anlagen

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.24.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Technik → QR-Codes → Etiketten / Meldeseite

**Bedienablauf:**

1. Objekt oder Anlage wählen, öffentlichen oder geschützten Code erzeugen, Beschriftung prüfen, drucken und vor Ort anbringen.
2. Code widerrufen/ersetzen, wenn nötig.

**Aufbau des Arbeitsbereichs:** QR-Register mit Ziel, Sichtbarkeit, Version, letzter Prüfung, Druckvorlage; öffentliche Seite nur minimaler Standort und Meldemaske, interne Ansicht nach Anmeldung.

**Praxisbeispiel:** Bewohner scannt Code beim Lift und meldet Störung; Standort wird vorausgefüllt, der Handwerker sieht technische Details erst nach Login.

**Wichtige Prüfungen und Grenzen:** Keine privaten Daten im Code oder öffentlicher Zielseite; Missbrauchsschutz, Rate Limit und widerrufbare Links.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Eingaben:** zufällige nicht erratbare QR-ID, Standort-/Asset-/Objektbezug, Typ (öffentlich melden/intern Anlage/temporärer Auftrag), Ausgabe-/Widerrufszeit, zulässige Aktionen. Keine personenbezogenen Daten, Schließinformationen oder dauerhaften Zugangstokens im QR-Inhalt.

**Ablauf:** berechtigter Nutzer erzeugt Label → Druck/Export → Scan öffnet mobil optimierten Kontext → öffentliche Meldeseite nur minimale Ortsinformation, Rate Limit/Spam-Schutz, Foto/Anliegen → Vorgang; interner/Handwerkerzugang nach Auth und Auftrags-/Objektrecht → Anlage, Wartungs-/Checkliste, Nachweis. Widerruf/Neuausgabe bei Verlust; dynamische Zuordnung bei Ersatz nur nach geprüftem Mapping. QR ist Locator, keine Authentifizierung.

**UI:** QR-Verwaltung/Labeldruck, Scan-Ansicht, öffentliches Meldungsformular, interne Anlage. Links OPS-02/05, TEC-01/03/04/07, SUP-03, PORT-04/05, INT-01. Nutzen: schnellere ortsbezogene Erfassung.

**Abnahme:** Scan öffentlich und als autorisierter Techniker liefert unterschiedliche Daten; manipulierter/veralteter QR und massenhafte Meldungen kontrolliert; falsches Objekt nicht durch URL-Änderung zugänglich.


## INT-25 | No-/Low-Code Workflow-Builder

**Bezug zum ursprünglichen Katalog:** Abschnitt 13.25.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Automatisierung → Workflows → Designer

**Bedienablauf:**

1. Vorlage oder leeren Prozess öffnen, Auslöser, Filter, Bedingungen, Aktionen, Freigaben, Wartezeiten und Fehlerpfade konfigurieren.
2. mit synthetischem Datensatz simulieren.
3. Version freigeben und aktivieren.

**Aufbau des Arbeitsbereichs:** Visueller Knoten-/Kanteneditor plus zugängliche Listenansicht, Variablenpicker, Rechteprüfung, Dry-run, Versionsvergleich, Run-Historie, Retry und Deaktivierung.

**Praxisbeispiel:** Rechnung über beispielhaften internen Schwellenwert 1.000 € erhält zusätzliche Freigabe; nach Betragänderung wird die Freigabe neu angefordert; jede Ausführung ist nachvollziehbar.

**Wichtige Prüfungen und Grenzen:** Workflow darf keine globalen Berechtigungen oder gesetzlichen Grenzen umgehen; keine Endlosschleifen, keine Doppelausführung.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Daten:** Workflowdefinition, Version, Trigger (Event, Zeitplan, manuell), Scope, Bedingungen als typisierte DSL/Regelbaum, Aktionen aus Whitelist, Freigabeschritte, Timeout/Retry, Eskalation, Dedupe, Status, Ausführungsinstanz, Schrittstatus, Correlation-ID und Audit. Keine Ausführung willkürlichen Benutzer-JavaScripts/SQL/Shellcodes. Mandantenspezifische Vorlagen mit versionierten Rollen und Schwellen.

**UI:** visueller oder strukturierter Builder, Trigger/Bedingungen/Verzweigung/Parallelität/Wartezeit/Aufgabe/Freigabe/Benachrichtigung/Fachaktion, Validierungsdialog (Zyklen, fehlende Inputs, unzulässige Rollen), Simulation mit synthetischen Ereignissen, Versionsvergleich, Veröffentlichung nach Genehmigung, Ausführungsmonitor und Retry/Abbruch. Laufende Instanzen verwenden ursprüngliche Version, Migration ausdrücklich geplant.

**Ablauf:** Beispiel `InvoiceReceived` → Extraktion → Pflichtdaten/Abweichung prüfen → wenn Betrag > mandantenspezifischem Schwellenwert zusätzliche GF-Freigabe → sachliche Freigabe → Buchung vorbereiten → Zahlung nach separater Freigabe → Bestätigung/Beleg → Abschluss. Aktionen rufen bestehende Fachservices auf und respektieren fachliche Invarianten, Berechtigungen und Vier-Augen-Prinzip; eine Workflowkonfiguration kann sie nicht abschalten. Weitere Vorlagen für Schaden, Wartung, Eigentümerwechsel, Mietende, Mahnung, Beschlussumsetzung, Vertragsablauf, Gewährleistungswarnung, Objektübernahme. Verhindere Trigger-Schleifen, Mehrfachausführung, nicht autorisierte Datenübermittlung; Dead-letter und kompensierende Aktionen statt stiller Fehler.

**Links:** BASE-03/06, OPS-01/04/05/07, FIN-01–12, TEC-02/04/05/06, SUP-02/03/04, LEG-01–05, ENT-03 und alle Insights. Nutzen: Prozesse ohne Individualprogrammierung anpassen.

**Abnahme:** Bedingung beider Zweige, abgelehnte Freigabe, Timeout, Worker-Absturz, doppelte Ereignisse, Versionswechsel, unberechtigter Workflow-Editor; keine Doppelzahlung, keine Umgehung Fachfreigaben, nachvollziehbare Ausführungshistorie.

# 11 / KI-Agenten, Schnittstellen und Produktionsbetrieb


## AI-01 | Spezialisierte KI-Agenten

**Bezug zum ursprünglichen Katalog:** Abschnitt 14.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Intelligence → KI-Zentrale → Agentenkatalog

**Bedienablauf:**

1. Agent und erlaubte Aufgaben wählen, Datenquellen, Modell, Budget, Freigaben und Testfälle konfigurieren.
2. Entwurf prüfen, korrigieren, genehmigen oder ablehnen.
3. Nutzung überwachen.

**Aufbau des Arbeitsbereichs:** Agentenkarten mit Rolle, Werkzeugen, Datenzugriff, Qualität, Kosten und Aktivierungsstatus; zentrale Vorschlags- und Freigabequeue mit Evidenz.

**Praxisbeispiel:** Dokumentenagent liest Beleg, Rechnungsprüfer erkennt Preisabweichung, Buchhaltungsagent schlägt Kontierung vor; ein gemeinsamer Vorgang und keine parallelen Datenbestände.

**Wichtige Prüfungen und Grenzen:** KI-Ausfall darf manuelle Prozesse nicht blockieren; Agenten dürfen ihre Freigabe- oder Zugriffsrechte nicht selbst ändern.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

Verwende bestehende AI-Infrastruktur, falls vorhanden, und erweitere sie um einen zentralen Provideradapter, Modell-/Promptversionen, strukturierte Ausgabeschemas, Tool-Registry, Retrieval mit ACL, Freigabe- und Auditservice, Kosten-/Quota-Limits und Feature Flags. Optionales KI-Modul darf Kernprozesse nicht unbrauchbar machen, wenn ein Modell ausfällt oder deaktiviert ist. Keine 18 voneinander unabhängigen Chatbots mit eigenem Datenbestand. Agent = begrenzte Kombination aus fachlicher Aufgabe, erlaubten Daten, Tools, Ausgabeformat, Freigaben und Tests. Alle Tools werden serverseitig authentifiziert/autorisiert; Agenten erhalten niemals direkte umfassende DB-, Shell-, Mail-, Zahlungs- oder Adminrechte.

| Agent | Eingabe und erlaubte Ausgabe/Aktion | Fachmodul und Grenze |
|---|---|---|
| Kommunikation | Nachricht/Thread → Zusammenfassung, Zuordnung, Antwortentwurf, Aufgabe | OPS-04/05; externe rechtlich sensible Antwort freigeben |
| Telefon | Anruf, verifizierter Kontext → Ticket/Status/Rückruf | INT-06; Notfall an Mensch, keine Zahlungsänderung |
| Buchhaltung | Beleg/Bankdaten → Kontierung/Matching-Vorschlag | FIN-03/04; definitive Buchung nach Fachregeln/Freigabe |
| Rechnungsprüfung | Rechnung, Auftrag, Nachweis → Abweichung/Fundstelle | FIN-05/INT-08; keine automatische Ablehnung |
| Recht | Vertrags-/Rechtsquellen → Hypothesen/Prüfliste | LEG-03/INT-05/07; keine eigenmächtige Regelaktivierung |
| Technik | Anlagenhistorie/Messwert → Risiko/Prüfvorschlag | TEC-01/02/INT-03; keine sicherheitskritische Steuerung |
| Schaden | Meldung → Kategorie, mögliche Duplikate, Maßnahmenvorschlag | TEC-04/05; Notfall unmittelbar eskalieren |
| Versicherung | Polizze/Schaden → Meldungsentwurf, offene Ansprüche | SUP-04/INT-12; keine Deckungszusage |
| Einkauf | Angebote/Verträge → Vergleich/Eignung | SUP-02/INT-08/16/23; Vergabe autorisieren |
| Finanzen | strukturierte Reports → Prognoseerklärung/Szenarien | FIN-08/09/INT-04/12; Zahlen deterministisch |
| Vermietung | Einheit, freigegebene Fakten → Exposé/Termin/Vertragsentwurf | RENT-01; keine automatische Bewerberselektion |
| Dokumente | Datei → strukturierte Felder/Fundstellen/Konfidenz | OPS-06; sensible Daten nur erlaubter Provider |
| Compliance | Objektprofil, Pflichtregeln → Prüffälle | LEG-05; keine eigenmächtige Zertifizierung |
| Sanierung | Anlagen/Projekte/Budget → Maßnahmenvarianten | TEC-06/INT-04; Budget/Beauftragung freigeben |
| Förderung | geprüfte Programme/Projektdaten → Eignung/Checkliste | INT-18; keine garantierte Zusage |
| Geschäftsführung | autorisierte Metrikabfrage → Report/Handlungsoption | INT-22; kein freies SQL oder fremde Daten |
| Datenqualität | Regelbefund → Erklärung/Fix-Vorschlag | INT-21; keine erfundenen Werte |
| Migration | Quelldokumente → Staging/Mapping-Vorschlag | INT-15; keine automatische Produktivübernahme |


**Agentenausgabe:** strukturierte Felder `taskType`, `tenantContext` (serverseitig, nicht vom Modell vertrauen), `targetRefs`, `suggestedFields`, `evidenceRefs`, `confidence` soweit sinnvoll, `missingData`, `warnings`, `proposedActions`, `requiresApproval`, `modelVersion`, `promptVersion`. Schema und Zielreferenzen serverseitig validieren. Evidenz muss tatsächlich vorhanden und für den Benutzer zugänglich sein. Modell darf Berechtigung und Freigabeanforderung nicht selbst herabsetzen. Transaktionsvorschläge mit Ablauf und aktueller Datenversion; nach Änderung erneute Prüfung. User kann korrigieren, ablehnen, Feedback geben; Feedbackdaten nach Datenschutzkonzept behandeln.

**Sicherheits-/Qualitätstests:** Prompt-Injection aus E-Mail/PDF/Toolantwort, Mandantendatenabfluss, unberechtigtes Tool, falsches Schema, Modelltimeout, Dedupe, veraltete Quellen, erfundene Zitate, fehlerhafte OCR, mehrdeutige Klassifikation, Kostenlimit und manuelle Alternative. Eval-Datensatz mit synthetischen und genehmigt anonymisierten Belegen; Mindestqualität pro Aufgabenart vor Aktivierung festlegen, Fehlerraten dokumentieren. Für EU AI Act relevante Rollen/Risikoklassifikation und Transparenzpflichten fachlich prüfen; keine pauschale Behauptung der Konformität.


## Bedienkonzept für die 18 spezialisierten Agenten

Alle Agenten nutzen dieselbe KI-Zentrale. Die Nutzer starten einen Agenten vorzugsweise direkt aus dem fachlichen Datensatz, nicht aus einem ungebundenen Chat. Jeder Vorschlag zeigt die betroffenen Daten, Originalquellen, Unsicherheiten, vorgeschlagene Aktion und eine Korrektur- oder Ablehnungsfunktion. Die folgende Tabelle konkretisiert die Oberfläche je Agent. Die Fachregeln und Berechtigungen aus AI-01 gelten zusätzlich.

| Agent | Einstieg und Bedienaktion | Ergebnis und Prüfung |
|---|---|---|
| Kommunikation | Posteingang → Thread öffnen → „Zusammenfassen“ oder „Antwort vorbereiten“ | Zusammenfassung, Zuordnung, offene Fragen und editierbarer Entwurf. Empfänger und Inhalt vor Versand bestätigen. |
| Telefon | Anrufakte → „Zuordnung prüfen“ | Erfasster Melder, Anliegen, Dringlichkeit, möglicher bestehender Vorgang. Unverifizierte Person erhält keine vertrauliche Auskunft. |
| Buchhaltung | Beleg oder Bankbewegung → „Kontierung/Zuordnung vorschlagen“ | Konto, Betrag, Steuer und Begründung; deterministischer Salden- und Steuertest, Genehmigung gemäß Rolle. |
| Rechnungsprüfung | Rechnung → „Auftragsabgleich“ | Positionsdifferenzen, mögliche Dubletten, Nachtrags- und Garantiefundstellen; Mensch klärt und entscheidet. |
| Recht | Vertragsakte oder Rechtsfall → „Sachverhalt prüfen“ | Fundstellen, offene Fragen und fachliche Hypothesen, keine automatische Rechtsentscheidung; Regelversion dokumentieren. |
| Technik | Anlagenpass → „Zustand analysieren“ | Reparaturtrend, fehlende Nachweise und Vorschlag für Inspektion oder Maßnahme; keine kritische Anlagensteuerung. |
| Schaden | Meldung → „Klassifizieren und zuordnen“ | Kategorie, mögliche Duplikate, Prioritätsvorschlag und Maßnahmenliste. Notfall wird unmittelbar an vorgesehenen menschlichen Kanal eskaliert. |
| Versicherung | Schaden → „Meldung vorbereiten“ | Relevante Polizze, Entwurf, benötigte Belege, offene Erstattung. Keine Zusage der Deckung. |
| Einkauf | Ausschreibung → „Angebote vergleichen“ | Positionsmapping, fehlende Leistungen, Kriterienvergleich. Vergabeentscheidung bleibt menschlich. |
| Finanzen | Budget oder Rücklagen → „Szenario erklären“ | Erläuterung der berechneten Zahlen, Unsicherheiten und Varianten; Beträge aus deterministischen Services. |
| Vermietung | Freie Einheit → „Exposé vorbereiten“ | Entwurf aus bestätigter Ausstattung, Fläche und Konditionen. Keine erfundenen Merkmale, keine automatische Bewerberrangliste. |
| Dokumente | DMS → „Daten extrahieren“ | Feldvorschläge mit Text-/Seitenfundstellen, unsichere Werte markiert. Korrigierte Daten erst nach fachlicher Prüfung übernehmen. |
| Compliance | Objektpflichten → „Fehlende Nachweise prüfen“ | Offene Pflichten, Quelle, Frist, Datenlücken und Folgeaufgabe. Keine automatische Bestätigung der Konformität. |
| Sanierung | Projekt → „Varianten vorbereiten“ | Maßnahmenentwürfe, Abhängigkeiten, Kostendaten und Rücklagenbezug. Freigabe von Projekt und Finanzierung separat. |
| Förderung | Projekt → „Fördermöglichkeiten prüfen“ | Potenzielle Programme mit Quelle, Stand und fehlenden Unterlagen. Antrag und Förderzusage nicht vortäuschen. |
| Geschäftsführung | Management-Cockpit → Frage eingeben | Autorisierte Kennzahlen, Berechnungsdefinition, Links und Maßnahmenoptionen. Keine frei erfundenen Zahlen. |
| Datenqualität | Fehlerarbeitsplatz → „Korrektur vorbereiten“ | Regelverletzung, mögliche Quelle und Fix-Vorschlag; unbestätigte Werte bleiben unbekannt. |
| Migration | Übernahme-Cockpit → „Mapping vorschlagen“ | Staging-Datensätze, Quellverweis, Konflikte und fehlende Werte. Erst nach Testmigration und Freigabe übernehmen. |

Die Bewertung der Agenten erfolgt mit repräsentativen, synthetischen oder rechtmäßig anonymisierten Testfällen je Aufgabe. Für reine Vorschläge und verbindliche Aktionen gelten unterschiedliche Akzeptanzkriterien. Agenten mit nicht ausreichender Qualität bleiben deaktiviert oder auf manuelle Prüfung beschränkt. Alle grundlegenden Fachfunktionen stehen ohne KI zur Verfügung.


## TECH-01 | Schnittstellen und Integrationszentrale

**Bezug zum ursprünglichen Katalog:** Abschnitt 11 / 16.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Einstellungen → Integrationen → Verbindung

**Bedienablauf:**

1. Provider auswählen, minimal notwendige Berechtigungen konfigurieren, Zugang sicher hinterlegen, Mapping und Sandbox testen, Fallback definieren, Live-Freigabe dokumentieren.

**Aufbau des Arbeitsbereichs:** Karten mit Verbindung, letztem Sync, Status verfügbar/Sandbox/Live/blockiert, Fehlerqueue, Mapping, Testlauf, Protokoll und manuellem Import.

**Praxisbeispiel:** Bankfeed ist temporär nicht verfügbar. Nutzer importiert einen autorisierten CAMT-Auszug; Dedupe erkennt beim späteren Sync dieselben Transaktionen.

**Wichtige Prüfungen und Grenzen:** Keine Live-Anbindung ohne echten Test und Berechtigung; Secrets nicht im Klartext anzeigen oder protokollieren.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

Keine Integration als fertig kennzeichnen, wenn nur ein Button oder Dummy-Datensatz existiert. Pro Provider einen Adapter mit Konfiguration (Tenant, erlaubte Scopes, Secrets via Secret Store), Auth/Tokenrotation, Mapping/Schema, Validierung, Retry mit Backoff, Timeouts, Rate Limits, Webhook-Signatur/Replay-Schutz, Sync-Cursor, idempotenter Verarbeitung, Fehlerqueue, Reconciliation, Monitoring, Test-Sandbox und manueller Fallback. Bestehende REST-/GraphQL-/Event-Konventionen übernehmen; dokumentierte API (z. B. OpenAPI bei REST), Pagination, Filter, Versionierung, Fehlercodes, Berechtigungen, Audit, Idempotency-Key für Schreibaktionen. Keine unkontrollierte API-Freigabe sämtlicher Daten.

| Schnittstelle | Fachlicher Datenfluss und notwendiger Fallback |
|---|---|
| Microsoft 365/Outlook/Exchange, Google Workspace | E-Mail/Thread/Anhänge, Kalender, Kontakte soweit nötig; OAuth minimale Scopes, Import/Versandstatus, manuelle Mail-/Kalenderfunktion |
| VoIP/Telefon, SMS/Push, WhatsApp Business | Anruf-/Nachrichtenereignisse, Empfang/Status, rechtlich erlaubte Vorlage, menschlicher Fallback |
| Brief-/Postdienst | Dokument/Empfänger → Versand/Tracking/Nachweis, PDF-Druck-/Versandliste |
| Banken/SEPA | CAMT.053/054 bzw. vereinbartes Format, pain.001/008, Status/Abgleich, genehmigter Dateiimport/-export |
| BMD/RZL/Steuerberatung | Konten-/Steuer-/Belegmapping und Buchungsdaten, dokumentierter Export mit Abstimmung |
| Statistik Austria | Indexreihe, Basis, Monat, Veröffentlichung/Revision, geprüfter manueller Werteimport |
| Grundbuch/Behörden | Nur autorisierte, vertraglich zulässige Abfrage bzw. manuell hochgeladener Nachweis; keine unerlaubte Massensammlung |
| RIS/EUR-Lex/Landesstellen | Quellen/Änderungsreferenz, fachliche Regelprüfung, manuelle Quellenpflege |
| ista/Techem/Messdienst | Zähler-/Verbrauchs- oder externe Abrechnungsdaten, CSV-/Dateiimport und Summenabgleich |
| Energieversorger/Smart Meter/IoT/BMS | genehmigte Messdaten mit Zeit/Qualität, manueller Messwert, keine kritische Fernsteuerung |
| Signaturdienst | Dokumenthash, Parteien, Signaturtyp, Ergebnis/Nachweis, manuelle unterschriebene Dokumente |
| Versicherer/Makler | Polizzen-/Schadendaten, Meldung, Status, Belege, geprüfter manueller Versand/Import |
| Immobilienportale | Exposé, Veröffentlichung/Änderung/Deaktivierung, Status, manueller Export |
| Digitale Zutrittssysteme | zeitlich begrenzte Berechtigung und Widerruf, physische Schlüsselprozesse |
| BI/Webhooks/externe Automatisierung | erlaubte Kennzahlen und Events, tenant-isolierte API, Exporte und Wiederholung |
| Förderquellen | Programmdaten/Fristen, Quellenstand, fachlich bestätigte manuelle Pflege |

Jede Integration nach `AVAILABLE`, `SANDBOX_VERIFIED`, `LIVE_VERIFIED`, `BLOCKED_EXTERNAL` unterscheiden. Live-Status nur durch genehmigten echten Test. Fehlende Zugangsdaten sind kein Grund, übrige Implementierung zu stoppen. Schnittstellenkosten und Lizenzen vor kostenpflichtiger Nutzung freigeben lassen.


## TECH-02 | Sicherheit und Datenschutz

**Bezug zum ursprünglichen Katalog:** Abschnitt 11 / 16.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Einstellungen → Sicherheit & Datenschutz

**Bedienablauf:**

1. Rollen und MFA prüfen.
2. Dateninventar, Aufbewahrung, Betroffenenanfragen, Zugriffsprotokolle und Vorfälle verwalten.
3. erforderliche Fachfreigaben dokumentieren.

**Aufbau des Arbeitsbereichs:** Sicherheitscockpit mit offenen Risiken, Sessionverwaltung, Auditfilter, Datenschutzfällen, Legal Hold und konfigurierten Speicher-/Löschregeln.

**Praxisbeispiel:** Ein ehemaliger Mieter verlangt Auskunft. Berechtigte personenbezogene Daten werden zusammengestellt; aufbewahrungspflichtige Belege werden nicht voreilig gelöscht.

**Wichtige Prüfungen und Grenzen:** Mandanten- und Objektgrenzen auch bei Suchindex, KI und Datei-URLs; Datenschutzrecht und Sicherheitsprüfungen vor Betrieb fachlich abnehmen.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

- Bedrohungsmodell (Datenflüsse, Angreifer, Trust Boundaries, Zahlungsbetrug, Mandantendurchbruch, Dateiupload, Prompt-Injection, Provider-Webhooks, Portale, Insider). Behebe kritische und hohe Risiken vor Produktivfreigabe. Sicherheitsprüfungen orientiert an OWASP ASVS/Top 10 und API Top 10 in der jeweils geprüften Fassung.
- Authentifizierung und serverseitige Autorisierung BASE-02, MFA für kritische Rollen, sichere Passwort-/Session-/Token-Handhabung, CSRF/XSS/SQLi/SSRF/IDOR-Schutz, CORS restriktiv, CSP soweit Architektur erlaubt, sichere Header, Inputvalidierung, verschlüsselte Datenübertragung und angemessene Verschlüsselung ruhender Daten, Secret-Rotation, Abhängigkeiten/Container/CI scannen, keine sensiblen Daten in Telemetrie.
- Strikte Mandantenisolation bei Datenbank, Objekt-Storage, Cache, Suche, Jobs, Exports, Benachrichtigungen, KI und Analytics. Bei RLS falls vorhanden zusätzlich Service-Autorisierung; Migrationen und Servicekonten nicht als Freifahrtschein. Automatisierte negative Tests. Mandats-/Portalrollen zeitlich entziehen.
- DSGVO/DSG: Dateninventar, Rollen Verantwortlicher/Auftragsverarbeiter und Vertrag/AVV, Unterauftragsverarbeiter, EU/EWR-Hosting bevorzugt und Drittlandtransfer rechtlich prüfen, Rechtsgrundlagen/Zwecke, Datensparsamkeit, Betroffenenrechte, Lösch-/Aufbewahrungsregeln je Dokumentart, Legal Hold, Export, Einschränkung/Anonymisierung, dokumentierte Datenschutzfolgeabschätzung soweit erforderlich, Incident-Prozess. Keine pauschale Aufbewahrungsdauer für alle Daten; Buchungsbelege und Rechtsfälle getrennt bewerten. Testdaten synthetisch; Produktionsdaten nicht in Dev/AI-Prompts kopieren.
- Datenschutzfreundliche Defaults in Portal, E-Mail, Notfall, Mitarbeiterzeit, IoT und KI-Telefonie. Keine heimliche Überwachung, kein automatisiertes Scoring natürlicher Personen für rechtlich erhebliche Entscheidungen. Rechtlich erforderliche Kommunikation und freiwillige Kanäle trennen; Widerruf/Einwilligung soweit einschlägig protokollieren.
- Manipulationsgeschützte Audit-Historie BASE-03, Geld-/Vertrags-/Rechtsaktionen mit Beleg, Regelversion, Autorisierung und Zeit. Zugriff auf Logs selbst beschränken. Für die konkrete Rechts-/Datenschutzkonformität dokumentierte Prüfung durch zuständige Fachpersonen erforderlich, keine generierte Zertifizierung.


## TECH-03 | Betrieb, Performance und Wiederherstellung

**Bezug zum ursprünglichen Katalog:** Abschnitt 11 / 16.

### Bedienkonzept und konkrete Produktidee

**Einstieg in der Software:** Administration → Systemstatus → Jobs / Backup / Monitoring

**Bedienablauf:**

1. Systemzustand, Integrationsfehler, Worker und Ressourcen prüfen.
2. Wiederanlauf oder Restore in genehmigter Umgebung testen.
3. Release-Gates dokumentieren.

**Aufbau des Arbeitsbereichs:** Health-Status, Wartungsfenster, Backup-Alter, Restore-Test, Jobqueue, Fehler mit Referenz, Leistungsmetriken, Incident- und Runbook-Link.

**Praxisbeispiel:** Nach einem fehlgeschlagenen Worker wird der Auftrag erneut verarbeitet. Status und Daten bleiben konsistent; doppelte Rechnung entsteht nicht.

**Wichtige Prüfungen und Grenzen:** Produktivrestore/Deployment nur autorisiert; keine sensiblen Inhalte in Monitoring; keine behauptete Wiederherstellbarkeit ohne Test.

### Fachlicher Sollumfang, Daten, Funktionen und Abnahme

**Umgebungen:** lokale Entwicklung, automatisierte Testumgebung, Staging, Produktion getrennt; Konfiguration über sichere Environment/Secret-Verwaltung, Feature Flags pro Modul/Tenant. Bestehendes Deployment erweitern. Build-/Migrations-/Startbefehle und benötigte Dienste in README/Runbook tatsächlich testen. Health-/readiness checks, Worker- und Queue-Monitoring, strukturierte redigierte Logs, Metriken (Latenz, Fehler, DB, Speicher, Jobs, API-Quoten, fehlgeschlagene Mails/Zahlungen/Abrechnungen), Alerts mit Verantwortlichem. Kein produktives Versand-/Bank-/Telefonfeature in Testsystem ohne sichere Sandbox.

**Performance:** nutze Indexe für Mandant/Objekt/Zeitraum/Status, Pagination, Query-Analyse, effiziente Aggregationen, N+1 vermeiden, große Exporte/Importe/Abrechnungen asynchron mit Fortschritt/Abbruch, sichere Job-Wiederaufnahme. Benchmark-Ziele zunächst als überprüfbare technische Vorschläge: repräsentativer Testmandant mit 500 Liegenschaften, 20.000 Einheiten, 100.000 Kontakten, 1 Mio. Buchungszeilen und 100 parallelen Benutzern, sofern Zielgruppe/Hardware passend; typische Listen/Detailabfragen p95 ≤ 1 s serverseitig unter definierter Last, normale UI-Aktionen p95 ≤ 2 s end-to-end ohne externe Provider, 20.000 Vorschreibungen als wiederanlaufbarer Batch. Kalibriere realistische SLOs, Testhardware und Datenverteilung mit Auftraggeber; dokumentiere gemessene Werte statt Behauptungen. Kein starres Versprechen ohne Lasttest.

**Backup/Restore:** verschlüsselte automatische Backups für DB/Dateien/Konfiguration, konsistente Snapshots, Zugriff/Retention, regelmäßiger Restore in isolierte Umgebung und fachliche Summen-/Datei-Hash-Prüfung. Zielwerte RPO/RTO mit Betreiber abstimmen (Vorschlag RPO ≤ 1 h, RTO ≤ 4 h für Kernsystem, abhängig von Infrastruktur); Notfallhandbuch, Point-in-time-Recovery soweit möglich, Wiederanlauf von Jobs ohne doppelte Zahlungen. Deployment-Rollback und Datenmigrations-Rollforward getrennt planen.

**UX:** responsive Web, vorhandene Mobile-Architektur/PWA bevorzugen statt zwingend separater Native-App; Offline-Begehung/Hausbetreuung/Übergabe mit sicherem Sync; Barrierefreiheit WCAG 2.2 AA als zu testendes Ziel, Tastatur/Fokus/Labels/Kontrast/Screenreader, deutsche Sprache de-AT und Übersetzungsarchitektur, Hilfetexte, verständliche Fehler, keine Information ausschließlich über Farbe. Datenschutzhinweise und Portalalternativen.

**Abnahme:** reale lokale/Staging-Startprobe, Backup-Restore mit synthetischen Daten, Queue-Absturz/Retry, Provider-Ausfall, Lastmessung, Accessibility-Checks, mandantenisolierter Cache, kein Datenverlust beim Rollback. Kritische offene Fehler sind Release-Blocker.

# 12 / Marktpositionierung und Produktideen

## Wettbewerbsbezug aus dem ursprünglichen Katalog

Der ursprüngliche Katalog unterscheidet klassische österreichische Immobilien-ERP-Systeme, moderne Cloud-CRM-/Portal-Anbieter und spezialisierte technische Lösungen. Als Beispiele wurden IGEL Real, REAL Data Systems, andromeda.ONE, LEIKOM, Domavi, iDWELL, casavi, dataPad, PlanRadar, Veloro und Buzzard genannt. Diese Einordnung dient hier ausschließlich als Ausgangspunkt des Produktkonzepts; es wurde keine neue Marktprüfung vorgenommen. Ob eine einzelne Funktion heute bei einem Wettbewerber verfügbar ist, muss im Rahmen einer aktuellen Produktdemo, eines Tests und einer Vertragsprüfung festgestellt werden. Nicht öffentlich beworbene Funktionen sind nicht automatisch fehlende Funktionen.

Die Idee von MasterDesk pro ist nicht bloß ein zusätzlicher KI-Chat oder ein Kundenportal. Das Produkt soll durch den durchgängigen Zusammenhang von Vorgang, Geldfluss, Anlagenzustand, Rechtsgrundlage, Nachweis und wirtschaftlicher Entscheidung einen messbaren Mehrwert bieten.

## Produktdifferenzierung und Validierung

| Nutzenhypothese | Funktionskombination | Messbarer Nachweis im Pilotbetrieb |
|---|---|---|
| Zeitersparnis | Kommunikation, Aufgaben, Dokumentenextraktion, Workflows | Bearbeitungszeit je Vorgang, Anteil nachbearbeiteter Zuordnungen, Zahl der Medienbrüche |
| Weniger unnötige Ausgaben | Gewährleistung, Auftrags-/Rechnungsabgleich, Benchmarking | Bestätigte vermiedene Kosten, Zahl geprüfter Abweichungen, Fehlalarmquote |
| Bessere Liquidität | Bankabgleich, Rücklagen, Erstattungen, Prognosen | Vorwarnzeit, Plan-Ist-Abweichung, offene Erstattungen und ihre Dauer |
| Höhere eigene Wirtschaftlichkeit | Zeiterfassung, Sonderhonorare, Mandatsrentabilität | Nachweislich berechtigte abgerechnete Sonderleistungen, Deckungsbeitrag nach konsistenter Kostenmethode |
| Geringere Haftungsrisiken | Pflichten, Prüfberichte, Gesetzes-Radar, Beschlüsse | Überfällige Pflichten, offene Nachweise, Zeit bis zur fachlichen Klärung |
| Besserer Gebäudebetrieb | Anlagenregister, Gesundheitsindex, Schadensmuster, Sanierungsplanung | Wiederholungsfälle, Reparaturhäufigkeit, dokumentierte vorbeugende Maßnahmen |
| Einfacher Systemwechsel | Import, Übernahmeassistent, Datenqualität | Dauer der Übernahme, Anteil erfolgreich gemappter Daten, ungelöste Salden-/Referenzfehler |

Für jede Hypothese vor Pilotbeginn einen Ausgangswert erfassen. Im Pilotzeitraum tatsächliche Ergebnisse mit gleicher Definition messen. Kein pauschales Einsparungsversprechen ohne reale Daten; vermiedene Kosten und zusätzliche Einnahmen nur nach fachlicher Bestätigung zählen. Bei KI-Funktionen auch falsch-positive und falsch-negative Ergebnisse erfassen.

## Priorisierung der 25 Innovationsfunktionen

Die folgende Reihenfolge ist eine Produktentscheidungshilfe aus dem ursprünglichen Konzept, keine empirische Rangliste und keine Aussage über Marktverfügbarkeit. Die Funktionen sind in den jeweiligen INT-Modulakten vollständig beschrieben.

| Priorität | Produktidee | Warum / Umsetzungsvoraussetzung |
|---|---|---|
| 1 | INT-05 Gesetzes-Radar | Bestand mit geprüften Rechtsregeln verknüpfen; juristische Fachprüfung erforderlich |
| 2 | INT-02 Gebäude-Gesundheitsindex | Risiken und Datenlücken sichtbar machen; technische und finanzielle Daten erforderlich |
| 3 | INT-04 Sanierungssimulator | Eigentümerentscheidungen vorbereiten; verlässliche Rücklagen, Budgets und Schlüssel |
| 4 | INT-11 Sonderhonorare | Nachweisbarer wirtschaftlicher Nutzen; Vertragsklauseln, Zeiten und Leistungskatalog |
| 5 | INT-13 Gewährleistungsradar | Relativ frühe Einführung möglich; Aufträge, Abnahmen und Fristen |
| 6 | INT-09 Betriebskosten-Benchmarking | Auffällige Kosten erkennen; vergleichbare Abrechnungsdaten und Kohorten |
| 7 | INT-10 Rentabilität | Mandatssteuerung; eigene Erlöse und tatsächlicher Aufwand |
| 8 | INT-15 Übernahmeassistent | Wechselhürden reduzieren; kontrollierte Staging- und Mapping-Pipeline |
| 9 | INT-03 Instandhaltungsprognose | Reparatur- und Ausfallrisiko; ausreichend historische technische Daten |
| 10 | INT-23 Einkauf | Bündelung ähnlicher Leistungen; getrennte Mandats- und Vergabefreigaben |

INT-01, INT-06–08, INT-12, INT-14, INT-16–22 sowie INT-24–25 sind keine nachrangig optionalen Platzhalter. Sie ergänzen den Gesamtprozess und können früher umgesetzt werden, sobald die Abhängigkeiten erfüllt sind. Gerade Datenqualität, Workflow-Builder und sichere KI-Integration sind Querschnittsvoraussetzungen.

## Technischer Aufbau und Umsetzung im Bestand

Ein gemeinsames fachliches Datenmodell, eine bestehende API, zentrale Autorisierung, ein Dokumentenspeicher, ein Suchindex und ein Ereignis-/Workflow-System verbinden die Fachmodule. Die Regel-Engine übernimmt deterministische Finanz-, Rechts- und Fristenberechnungen. KI dient der Extraktion, Klassifikation, Suche und Vorbereitung; sie ersetzt weder die Regeln noch menschliche Freigaben. Ein modularer Monolith ist ein sinnvoller Ausgangspunkt, sofern er zur bereits vorhandenen Architektur passt. Kein Frameworkwechsel allein aufgrund dieses Konzeptes.

Die Phasen des Masterprompts beginnen bei einer vollständigen Ist-Analyse (P0), anschließend folgen Systemgrundlagen (P1), Technik, Recht und Portale (P2), kaufmännischer Kern und Unternehmen (P3), KI und Automatisierung (P4), Intelligence (P5) und Härtung/Release (P6). Die konkrete Reihenfolge folgt tatsächlichen Abhängigkeiten. Bereits funktionierende Finance-Module können früher integriert werden. Bei jedem Teilpaket wird die bestehende Funktion einer Entscheidung zugeordnet: REUSE_AS_IS, ADAPT, EXTEND, CONSOLIDATE, ADD oder REPLACE_WITH_APPROVAL. Die Umsetzung ist erst nach Integration und Tests abgeschlossen.

## Positionierung und kommerzielle Produktarchitektur

**MasterDesk pro – Sparte: Hausverwaltung.** Entwickelt von Codekreativ (www.codekreativ.at). Positionierungsvorschlag: „Das intelligente Betriebssystem für Immobilienverwaltungen“. Das Leistungsversprechen umfasst weniger Verwaltungsaufwand, höhere Wirtschaftlichkeit, geringere Prozess- und Haftungsrisiken und einen besser planbaren Gebäudezustand. Diese Vorteile sind Ziele, keine Garantie.

| Paket | Fachlicher Umfang | Bedien- und Lizenzidee |
|---|---|---|
| Core | Objekt, CRM, Dokumente, Verträge, Vorgänge | Zentrale Arbeitsoberfläche, Objektkontext, Nutzerrollen |
| Finance | Buchhaltung, Bank, Vorschreibung, Abrechnung, Rücklagen | Finanzarbeitsplätze mit zusätzlichen Freigaberechten |
| Facility | Anlagen, Wartung, Schäden, Projekte, Begehungen | Technische Listen, mobile Arbeitsplätze und Anlagenpass |
| Connect | Mieter-, Eigentümer-, Handwerker- und Hausbetreuerzugang | Rollenbasierte externe Einladungen; keine unzulässige Datensicht |
| AI | Telefon, KI-Agenten, Extraktion und Assistenz | Konfigurierbare Nutzung, Modell-/Kostenlimits, menschliche Freigaben |
| Intelligence | Analysen, Prognosen, Benchmarking, Compliance und Optimierung | Cockpits, Datenqualität und Maßnahmenverfolgung |
| Enterprise | Individuelle Integrationen, SSO, Betrieb und Migration | Vertraglich und technisch geprüfte Zusatzfunktionen |

Mögliche Abrechnung: Grundpreis, verwaltete Einheiten, Module, KI-Verbrauch, Migration, Schulung, Integrationen und White-Label-Optionen. Nur bei tatsächlich gewünschter Vermarktung in der bestehenden Lizenzarchitektur umsetzen. Keine Lizenzlogik darf gesetzlich erforderlichen Datenzugriff oder Export unzulässig unterbinden. Preise und Tarife sind nicht festgelegt. Die Paketdarstellung ist eine Produktidee, kein bereits angebotener Tarif.

# 13 / Durchgängige Bedienfälle und Abnahme

## Praxisfall A – Wasserschaden von der Meldung bis zum finanziellen Abschluss

**Ausgangssituation:** Fiktive Liegenschaft Musterstraße 12, Stiege 1, Top 08. Ein Mieter meldet einen Wasserschaden über das Portal. Die zugehörige Eigentümergemeinschaft hat einen eigenen Buchungskreis, eine Gebäudeversicherung und einen Installateur-Rahmenvertrag. Alle Beträge und Bezeichnungen sind illustrative Testdaten.

| Schritt | Bedienung und Systemreaktion | Daten/Verknüpfungen und Kontrollpunkt |
|---|---|---|
| 1 | Mieter öffnet „Schaden melden“, wählt Ort, beschreibt Ereignis und lädt Bilder hoch. Bei akuter Gefahr erscheinen sofort geeignete Notfallhinweise. | Kontaktrolle, Einheit, Zeitpunkt, Fotos, Meldungs-ID; PORT-01 → OPS-05/TEC-04 |
| 2 | Verwalter öffnet neue Meldung; prüft mögliche Duplikate, Gefahr, Priorität und Verantwortlichen. | Ticket- und Schadensakte; OPS-01/04/05, TEC-05, INT-14 |
| 3 | Im Kontextpanel werden Vertrag, Bauteil, Gewährleistung und Versicherung angezeigt. Zuständigkeit wird fachlich geklärt; notwendige Sofortmaßnahmen nicht verzögert. | OPS-07, INT-07/13, SUP-04; dokumentierte Entscheidung |
| 4 | Auftrag mit Leistungsbeschreibung und genehmigtem Kostenrahmen erzeugen. Handwerker erhält nur relevante Kontaktdaten und Terminoptionen. | SUP-01–03; Mandat, Freigabe, Auftrag-ID |
| 5 | Firma bestätigt Termin und später Leistung; zusätzlicher Aufwand benötigt Nachtrag. Verwalter prüft Fotos und Regiebericht. | PORT-03, TEC-04; Leistungsnachweis, Nachtrag und Abnahme |
| 6 | Rechnung wird importiert; Auftrags- und Leistungspositionen werden abgeglichen; freigegebener Buchungssatz und Zahlungsvorschlag erstellt. | FIN-05/03/04, INT-08; getrennte Zahlungsfreigabe und Bestätigung |
| 7 | Versicherungsmeldung und Belege werden ergänzt; anerkannte Entschädigung, Selbstbehalt und tatsächlicher Eingang erfasst. | SUP-04, INT-12; Teilzahlung und Restanspruch getrennt |
| 8 | Nachkontrolle bestätigt Mängelbeseitigung; Mieter erhält freigegebene Abschlussinformation. | OPS-05, TEC-04, PORT-01; offene Pflichten und finanzielle Reste bleiben sichtbar |

**Abnahme:** Wiederholte Portalnachricht oder Anruf erzeugt nicht automatisch zweiten Schaden. Wiederholter Bankimport erzeugt keine Doppelbuchung. Ein anderer Mandant kann weder Fotos noch Rechnung abrufen. Bei fehlender Versicherungserstattung darf der Fall nicht als vollständig finanziell geklärt dargestellt werden.

## Praxisfall B – Jahresabrechnung und Vorschreibung

Buchhalter öffnet FIN-06, wählt Buchungskreis und Abrechnungsperiode, überprüft Vorjahressaldo und die Vollständigkeit der Belege. Kostenarten werden mit der freigegebenen Rechts- und Verteilungsregel verbunden. Abweichende Flächen, Eigentümerwechsel, Leerstände und Sonderfälle werden gesondert angezeigt. Der Testlauf liefert Kostenpool, Schlüssel, Einzelergebnisse, Akonti und Rundungsrest. Nach Freigabe entstehen versionierte Abrechnungsdokumente und die nach anwendbarer Regel erforderlichen Forderungen/Gutschriften. Dokumente werden erst nach Empfänger- und Zustellprüfung veröffentlicht. FIN-02 verwendet für zukünftige Vorschreibungen die freigegebene Beitragsplanung; FIN-04 gleicht die tatsächlichen Zahlungen ab. Eine Korrektur erfolgt als neuer nachvollziehbarer Vorgang, nicht durch Überschreiben.

**Abnahme:** Die Summe verteilter Beträge stimmt mit dem geprüften Kostenpool überein; Verteilung und Rundung sind reproduzierbar. Eigentümer- und Mieterwechsel werden nach jeweils zutreffender Regel behandelt. Ein gesperrter Zeitraum ist gegen direkte Änderung geschützt. Die Portalansicht zeigt nur die zulässigen Dokumente der jeweiligen Rolle.

## Praxisfall C – Sanierung mit Eigentümerentscheidung

Techniker erfasst einen wiederkehrenden Defekt an einer Heizungsanlage. INT-03 zeigt Reparaturtrend und Handlungsoptionen; TEC-06 übernimmt das Vorhaben als Projektentwurf. SUP-02 fordert vergleichbare Angebote an und INT-08 kennzeichnet fehlende Positionen. FIN-08/09 und INT-04 erzeugen Varianten zur Finanzierung, inklusive bestehender Rücklage, geplanten Beiträgen, Zahlungsterminen und unsicherer Förderung. LEG-02 bereitet Einladung, Tagesordnung, Beschluss und Stimmrechtsprüfung vor. Nach gültigem Beschluss und weiteren notwendigen Freigaben wird das Projekt verbindlich angelegt. Aufträge, Nachträge, Teilzahlungen und Abnahme laufen über TEC-06/SUP-03/FIN-05. INT-13 übernimmt dokumentierte Abnahme- und Garantiedaten. Eigentümer sehen freigegebene Projektstände im Portal.

**Abnahme:** Ein Simulationsentwurf verändert keine echte Rücklage und keinen Beitrag. Angebot ohne vollständigen Leistungsumfang erhält keine falsche Vergleichssumme. Ungültige Stimmrechte werden nicht gezählt. Nicht genehmigte Mehrkosten werden nicht einfach bezahlt. Nach Abnahme ist das Gewährleistungsprüfdatum aus nachvollziehbaren Quellen hinterlegt.

## Praxisfall D – Eigentümer- und Mieterwechsel ohne Datenverlust

Sachbearbeiter öffnet die Einheit in OPS-02, wählt „Eigentümerwechsel“ oder „Mietverhältnis beenden“, erfasst wirksamen Stichtag und Nachweis. Die Vorschau zeigt betroffene Rollen, Vorschreibungen, Portalrechte, Verträge, Schlüssel, Zähler, Kaution und offene Vorgänge. Ein Mieterwechsel führt über RENT-02 zur Rücknahme, FIN-11 zur Kautionsprüfung, RENT-01 zur Wiedervermietung und FIN-01/02 zur nächsten Vorschreibung. Eigentümerwechsel werden in LEG-01 als neue Beziehung gespeichert, nicht durch Überschreiben. Frühere Belege und Beschlüsse bleiben historisch zugeordnet; Zugriffe werden nach gültiger Rolle neu geprüft.

**Abnahme:** Frühere Eigentümer erhalten keine neu veröffentlichten Dokumente allein aufgrund alter Zugänge. Alte Forderungen, Abrechnungen und Beschlussstimmen bleiben nachvollziehbar. Schlüsselbestand und Zählerwechsel sind abgestimmt. Ein unklarer Stichtag erzeugt einen Prüffall.

## Praxisfall E – Übernahme einer bestehenden Liegenschaft

Team legt einen Übernahmevorgang an, erfasst Mandat und Stichtag und lädt autorisierte Excel-/PDF-Quellen in den Staging-Bereich. INT-15 erkennt Dokumente und schlägt Mappings für Einheiten, Kontakte, Verträge und technische Anlagen vor. ENT-03 führt durch die Übergabecheckliste; FIN-03/04/08/11 stimmen Buchungskreise, Bank, offene Posten, Rücklagen und Sicherheiten ab. INT-21 markiert Widersprüche und fehlende Angaben. Nach fachlicher Freigabe erfolgt kontrollierte Migration; Portale und laufende Workflows werden nur für bestätigte Rollen aktiviert. Bei Verwaltungsende erstellt das System eine entsprechend autorisierte Exportmappe und entzieht nicht mehr gültige Zugänge.

**Abnahme:** Quelldaten und Salden sind nachvollziehbar gemappt, identische Imports erzeugen keine Duplikate, unklare Werte werden nicht erfunden, Restore und Abgleich wurden vor produktiver Freigabe getestet.

## Praxisfall F – Rechtsänderung und automatisierter Maßnahmenplan

Eine neue Rechtsquelle wird durch INT-05 als Änderungsentwurf erkannt. Die Fachperson prüft Wortlaut, Inkrafttreten, Ausnahmen und Auswirkungen und erstellt eine neue BASE-06-Regelversion. Der Testlauf klassifiziert die berechtigten Bestandsverträge. LEG-03/05 übernimmt Fristen und Nachweispflichten, FIN-01/02 bereitet erforderliche Anpassungen als Entwurf vor. Nach geprüfter Freigabe erzeugt das System Aufgaben und überwacht Erledigung. Unklare Fälle verbleiben in einer Prüfwarteschlange. Frühere Buchungen und Regelversionen bleiben unverändert.

**Abnahme:** Kein Änderungslauf ohne Fachfreigabe; betroffene, nicht betroffene und ungeklärte Fälle werden unterschieden; jede Aktion referenziert die Regelversion. Doppelte Verarbeitung führt nicht zu doppelter Vorschreibung oder Benachrichtigung.

## Verbindliche Abnahmeliste

Die folgenden Referenztests und Freigabegates stammen aus dem Masterprompt. Sie sichern den Unterschied zwischen einer Funktionsidee, einem implementierten Modul, einem getesteten Release-Kandidaten und einem fachlich freigegebenen Produktionsbetrieb.


## L01 – Fachlicher Referenzbestand
Lege einen reproduzierbaren synthetischen Seed in separater Testumgebung an. Mindestens zwei voneinander isolierte ERP-Mandanten, je mehrere Eigentümergemeinschaften/Mietobjekte und ein separater Eigenbetrieb; mehrere Gebäude/Stiegen/Einheiten, verschiedene Nutzwerte/Flächen/Umlageschlüssel, Eigentümerpartnerschaft, Vertreter/Vollmacht, Eigentümer- und Mieterwechsel, Leerstand, Wohn-/Gewerbemiete, rechtlich ungeklärter Vertrag, separate Bank-/Rücklagen-/Kautionskonten, mehrere Steuercodes mit gültigen Versionen, Verträge/Wartungen, Lift/Heizung/Zähler/Schlüssel, Schadens-/Versicherungsfall, Projekte, Dienstleister, historische und aktuelle Abrechnungsperioden, interne/Portalrollen. Keine realen personenbezogenen Daten oder echten IBANs; Bank-Testkennungen aus offizieller Sandbox bzw. synthetisch. Erwartete fachliche Ergebnisse unabhängig berechnen und durch Fachperson bestätigen, nicht Testexpected aus der gerade implementierten Funktion generieren.

## L02 – Vertikale E2E-Szenarien (jedes als eigener automatisierter Test plus gegebenenfalls fachlicher manueller Abnahmetest)

| Test-ID | Start → vollständige fachliche Wirkung und Nachweis |
|---|---|
| E2E-01 | Akquise → Vertrag → Objektübernahme → Import → Saldenabgleich → Mandatsstart → korrekte Portalrechte |
| E2E-02 | Monatsvorschreibung → Forderung → Dokument → CAMT-Import → Teil-/Restzahlung → OP-Abgleich → Kontenblatt/Portal |
| E2E-03 | Wertsicherungskandidat → Regel-/Klauselprüfung → Berechnung → Freigabe/Zustellung → neue Kondition → nächste Vorschreibung; alte Periode unverändert |
| E2E-04 | Lieferantenrechnung E-Mail/strukturierter Beleg → DMS → OCR/Parsing → Angebot/Auftrag/Nachweis → Kontierung → Vier-Augen → Buchung → SEPA-Sandbox/Export → Bankabgleich |
| E2E-05 | WEG- und MRG-Abrechnung jeweils → Kostenpool/Schlüssel/Akonti → Referenzsummen → Freigabe → Einzelabrechnung/Belegeinsicht → Korrekturposten |
| E2E-06 | Zählerwechsel/Ablesung → Heizkostenabrechnung → korrekte Verbrauchs-/Flächenanteile → OP/Portal |
| E2E-07 | Wasserschaden Portal/Telefon → Triage → Gefahr-/Zuständigkeits-/Garantieprüfung → Handwerker → Nachweis → Rechnung → Versicherungsteilzahlung → Restanspruch → Abschluss |
| E2E-08 | Wartungsfälligkeit → Auftrag → fehlender Bericht → Eskalation → Nachweis → kritischer Mangel → Folgeauftrag → Nachkontrolle |
| E2E-09 | Eigentümerversammlung → Einladung → Vollmachten/Stimmen → Mehrheitsberechnung → Bekanntgabe → Frist → Beschlussumsetzung → Projekt/Budget |
| E2E-10 | Sanierungsvorhaben → Angebote → Finanzierungssimulation → Beschluss → Auftrag/Nachtrag → Teil-/Schlussrechnung → Abnahme → Gewährleistungswarnung |
| E2E-11 | Mietende → Auszug/Foto/Schlüssel/Zähler → Kautionsabrechnung → Leerstand → neuer Mietvertrag → Einzug → Vorschreibung |
| E2E-12 | Eigentümerwechsel → Stichtag/Anteil → zukünftige Rechte und Vorschreibung; historischer Beschluss und Abrechnung unverändert |
| E2E-13 | Mahnvorschlag → zwischenzeitliche Zahlung → Versandstopp; strittiger Rest → Rechtsfall → Beweismappe |
| E2E-14 | Sonderleistung → Zeitnachweis/Vertragsklausel → Honorarfreigabe → Eigenrechnung → Rentabilitätsreport |
| E2E-15 | Gesetzesänderung synthetisch → geprüfte Regel → Impact-Liste → Freigabe → gezielte Aufgabe/Berechnung → Nachweis |
| E2E-16 | Mitarbeiterabwesenheit → Vertreter → kritische Aufgabe/Frist → Rückkehr und Entzug temporärer Rechte |
| E2E-17 | Mandatsende → Salden/Offene Fälle/Belege → vollständiger Export → Übergabe → Rechte-/Tokenwiderruf |
| E2E-18 | KI-Extraktion mit Fehler/Injection → Prüfliste statt falscher Aktion → manuelle Korrektur → fachlicher Prozess funktioniert auch ohne KI |
| E2E-19 | Doppelte Webhooks/Job-Retry/Absturz nach DB-Commit → keine Doppelbuchung/Doppelzahlung, konsistente Wiederaufnahme |
| E2E-20 | Mandantenangriff: fremde ID in API, Suche, Cache, Dateilink, Export, Portal, Job, AI-Retrieval, Webhook → Zugriff abgewiesen |
| E2E-21 | Datenqualitätsfehler → Gebäudescore/Compliance mit fehlender Datenabdeckung → Korrektur → nachvollziehbare Neubewertung |
| E2E-22 | Mehrere Verträge laufen aus → Bündelungsvorschlag → Zustimmung je Gemeinschaft → getrennte Aufträge/Rechnungen |
| E2E-23 | Rechnung mit geänderter IBAN → unabhängige Bestätigung und neue Freigabe → erst dann Zahlungsvorschlag |
| E2E-24 | QR-Scan/Offline-Begehung → Mangel → Sync/Versionskonflikt → Folgeauftrag; öffentlicher QR ohne private Daten |
| E2E-25 | Förderprogramm → Eignung → Unterlagen/Frist → unbewilligte Variante → bestätigter Bescheid → tatsächlicher Zahlungseingang |
| E2E-26 | Gebäudeschadenscluster → Ursachenprüfung → gemeinsame Maßnahme → erneute Meldung/Erfolgskontrolle |
| E2E-27 | Workflow-Builder → Genehmigung → Ausführung beider Zweige → Versionswechsel/Timeout → kontrollierter Retry ohne Umgehung der Freigaben |
| E2E-28 | Backup/Restore und Migrations-Rollforward → Beleg-/Saldo-/Datei-Abgleich → wiederanlaufende Worker ohne Doppelaktionen |

Ergänze pro Modul alle oben genannten Abnahmen als Unit/Integrations-/E2E-Tests. Besonders wichtig: Property-based Tests für Geldsummen, Rundung, Zeitraumgrenzen, Stimmen, negative Beträge, Storno und Idempotenz; Referenztests für fachlich geprüfte österreichische Rechtsregeln; Security-Negativtests je Rolle und Aktion; Accessibility- und mobile Offline-Tests; Provider-Contract-/Sandbox-Tests. Bestehende Tests bleiben erhalten; Änderungen an Erwartungswerten nur begründet. Keine auskommentierten Tests, keine `skip`-Markierungen zur künstlichen Grünfärbung, keine ungeprüften globalen Typunterdrückungen.

## L03 – Entwicklungsreihenfolge und Wiederaufnahme über mehrere Cursor-Sitzungen

| Phase | Verbindliche Arbeitspakete | Exit-Gate |
|---|---|---|
| P0 Bestand | A2 Audit, Matrix, Architektur-/Datenmapping, Baseline, Sicherheits-/Migrationsrisiken | Tatsächliche Codepfade und Gap je Soll-Anforderung; REUSE/ADAPT/EXTEND/ADD-Entscheidung |
| P1 Grundlagen | BASE-01–06; OPS-01–07; ENT-03 Importgrundlage; TECH-02 von Beginn an | Mandanten-/Rechtsträgergrenzen, Objekt/Kontakt/Historie, DMS/Tickets, bestehende Prozesse ohne Regression |
| P2 Technik/Recht/Portale | TEC-01–08, SUP-01–04, LEG-01–05, RENT-01/02, PORT-01–05 | Schaden/Wartung/Versammlung/Übergabe über echte Daten und Freigaben; Finance-Adapter bis P3, keine falschen Finanzstatuses |
| P3 Finanzkern und Unternehmen | FIN-01–12 (intern: Buchungskreis/Hauptbuch → Pläne/OP → Bank/Rechnung → Abrechnungen → Reserve/Budget/Mahnung/Kaution/Honorar), ENT-01–04 | fachlich geprüfte Referenzrechnungen, vollständiger Buchungs-/Bankabgleich, Freigaben, legal versioniert, E2E-Tests |
| P4 Automatisierung und KI | AI-01, INT-06/07/08/15/19/20/21/24/25, geeignete Schnittstellen TECH-01 | nachgewiesene ACL, sichere Freigaben, Provider-Fallback, Eval-Tests, kein Datenverlust bei Retry |
| P5 Intelligence | INT-01–05/09–14/16–18/22/23, frühere Module weiter integrieren | transparente Quellen/Annahmen, valide Berechnungen, geschlossene Maßnahmen-Workflows |
| P6 Hardening/Release | TECH-01–03, L01–L04, Migration/Dokumentation/Schulung | produktionsreifer Release-Kandidat, alle Blocker und Freigaben offen ausgewiesen |

Phasen sind Abhängigkeitsvorschläge für ein unbekanntes Bestandssystem, keine Anweisung, funktionierenden Code neu zu erstellen. Wenn Finanzkern bereits vorhanden und tragfähig ist, kann P3 wesentlich früher integriert werden; bei rechtlich bedenklicher Altarchitektur müssen Daten-/Buchungskreisgrenzen vor allen Finanzwirkungen korrigiert werden. Gewährleistungsradar, Datenqualität, Migration und Sonderhonorare früh umsetzen, wenn ihre Voraussetzungen vorhanden sind. Nach jedem Arbeitspaket `00-status.md`, Requirements-Matrix, Testnachweise und nächsten Einstieg aktualisieren. Wenn Kontextgrenze naht, laufenden sicheren Stand speichern, offene Pakete klar benennen und nächste Sitzung mit dem letzten Status beginnen. Nicht den gesamten Audit wiederholen, außer Codeänderungen machen ihn veraltet. Keine Fertigmeldung allein aufgrund abgelaufener Agenten-Sitzung.

## L04 – Go-/No-Go: wann „betriebsbereit“ gesagt werden darf

Der Agent muss einen Release-Report mit folgenden nachgewiesenen Punkten erstellen:

1. **Funktionsabdeckung:** alle Modul- und atomaren Anforderungs-IDs, Nachweis in Code und Test, Status, Wiederverwendungs-/Anpassungsentscheidung. Keine nicht geprüften Funktionen als abgeschlossen zählen. Alle erforderlichen Features für den vereinbarten produktiven Scope `VERIFIED`.
2. **Daten:** validierter Migrationsplan und Wiederherstellungsstrategie, Testmigration mit Ist/Soll-Abgleich, echte Altdatenübernahme nur autorisiert; Null offene kritische Salden-/Referenz-/Buchungskreisfehler; Nutzerfreigabe der tatsächlichen Migration.
3. **Rechts- und Finanzfachlichkeit:** aktive Regeln mit offiziellen Quellen, Stand, Ausnahmen und Fachfreigaben. Österreichische WEG-/MRG-/HeizKG-/MieWeG-/Steuer-/Fristen-/Betreiberpflichtenfälle getestet. Nicht geprüfte Regime und Regeln nicht aktivieren. WGG/Gemeinnützigkeit, komplexe Gewerbe-/Sondermodelle oder weitere Länder nur als unterstützt behaupten, wenn eigener geprüfter Scope vorhanden ist.
4. **Qualität:** Build, Typecheck, Lint, Unit, Integration, E2E, Regression, Sicherheits-/ACL-/Idempotenz-/Offline-/Accessibility-/Lasttests ausgeführt; echte Befehle und Ergebnisse. Keine offenen kritischen oder hohen Sicherheitsfehler, keine ungelösten kritischen fachlichen Fehler, keine instabilen Zahlungsläufe.
5. **Integrationen:** Sandbox/Live-Status, externe Verträge/Kosten/API-Zugangsdaten, Fallback und Benutzerhinweis, Monitoring, Secret-Rotation. Nur genehmigte Live-Anschlüsse aktiv. BLOCKED_EXTERNAL bleibt offen; nutzbarer manueller Fallback ist gesondert abnehmbar, nicht mit Live-Integration gleichzusetzen.
6. **Betrieb:** getrennte Umgebungen, Start-/Deploy-/Rollback-Anleitung, Restore-Test, Queue-/Fehlerwiederanlauf, Monitoring/Alerts, Datenschutz-/Security-Freigaben, Zugangs-/Supportkonzept, Notfallfallback.
7. **UI/Benutzer:** keine Dummy-Menüs, nicht implementierten Aktionen oder Demo-Werte im Produktivpfad; reale Datenverknüpfungen, verständliche Fehler, Rechte, mobile Bedienung, Nutzerhandbuch und Schulungs-/Übergabedokumente. Test-/Demo-Seeds nicht in Produktion laden.
8. **Autorisierung:** Auftraggeber, Fachprüfer (Buchhaltung/Recht/Technik), Datenschutz-/Security-/Betriebsverantwortliche gemäß tatsächlicher Zuständigkeit bestätigen Scope und Go-live. Kein ungefragtes Deployment, Versand, externe Beauftragung oder Zahlung.

Ein Release-Kandidat mit externen Blockern, fehlenden Rechtsfreigaben oder nicht ausgeführten Tests darf als implementiert/testbereit beschrieben werden, nicht als uneingeschränkt betriebsbereit. Bei Blockern: genaue Voraussetzung, betroffene Anforderung, sicherer Fallback, Verantwortlicher und nächster Schritt. Arbeite unabhängige Punkte weiter ab. Erfinde keine Prüferfreigaben oder Zugangsdaten. Ein lokal grüner Testlauf beweist nicht automatisch, dass die fachliche Konfiguration der echten Hausverwaltung korrekt ist.