<?php
/**
 * Zentrale Feature-Changelog-Registry
 *
 * Eine Quelle für:
 * - Neuerungen-Dialog nach Login (release_notes.php)
 * - Automatische Hilfe-Abschnitte (help_auto.php)
 *
 * Neues Feature: Eintrag unter der passenden Version ergänzen.
 * Mit 'help' => [...] erscheint ein eigener Hilfe-Abschnitt automatisch.
 */
declare(strict_types=1);

/**
 * Changelog-Katalog, Versionen immer neueste zuerst (unabhängig von der Schreibreihenfolge).
 *
 * @return array<string, array{title:string,date:string,features:list<array<string,mixed>>}>
 */
function feature_changelog_catalog(): array
{
    static $sorted = null;
    if (is_array($sorted)) {
        return $sorted;
    }

    $catalog = feature_changelog_catalog_raw();
    uksort($catalog, static function ($a, $b) {
        return version_compare((string) $b, (string) $a);
    });
    $sorted = $catalog;
    return $sorted;
}

/** @return array<string, array{title:string,date:string,features:list<array<string,mixed>>}> */
function feature_changelog_catalog_raw(): array
{
    return [
        '2.90.4' => [
            'title' => 'Update-Hub-Status und Hintergrundprüfung',
            'date' => '2026-10-05',
            'features' => [
                [
                    'key' => 'remote_update_status_notify_2904',
                    'title' => 'Test-Release zum manuellen Upload',
                    'summary' => 'Prüft Updateinfo, Hub-Status nach dem Einspielen und die automatische Hintergrundprüfung für Administrator und Master.',
                    'bullets' => [
                        'Nach erfolgreichem Einspielen gilt die Installation am Hub als aktuell, nicht mehr als ausstehend',
                        'Hintergrundprüfung etwa alle 20 Minuten sowie nach der Anmeldung',
                        'Benachrichtigung nur für Administrator und Master, mit Link zu Verwaltung → Updates',
                    ],
                    'help' => [
                        'hint' => 'Verwaltung → Updates. Ausgeblendete Hinweise erscheinen bei der nächsten Anmeldung erneut, solange ein Update aussteht.',
                    ],
                    'updates_section' => 'administration',
                ],
            ],
        ],
        '2.90.2' => [
            'title' => 'Testupdate',
            'date' => '2026-10-05',
            'features' => [
                [
                    'key' => 'remote_testupdate_2902',
                    'title' => 'Testupdate',
                    'summary' => 'Harmloses Testpaket vom Update-Hub: sichtbarer Changelog-Eintrag, Version 2.90.2. Keine Änderungen an config, Uploads oder lokalen Zugangsdaten.',
                    'bullets' => [
                        'Nur Versionsstand und dieser Hinweis',
                        'Zum Prüfen von „Prüfen / Einspielen“ auf der Updates-Seite',
                    ],
                    'help' => [
                        'hint' => 'Verwaltung → Updates. Nach dem Einspielen verschwindet die Updateinfo.',
                    ],
                    'updates_section' => 'administration',
                ],
            ],
        ],
        '2.90.1' => [
            'title' => 'Fern-Updates über den License-Server',
            'date' => '2026-10-05',
            'features' => [
                [
                    'key' => 'remote_pull_updates',
                    'title' => 'Updates ohne FTP an der Kundeninstanz',
                    'summary' => 'Verwaltung → Updates prüft gegen den Update-Hub, lädt ein signierbares ZIP, prüft SHA-256 und spielt nur erlaubte Pfade ein. Der Betreiber weist Zielversionen zentral zu (auch per Bulk).',
                    'bullets' => [
                        'Instanz-ID und Token werden über die öffentliche Instanz-URL automatisch gesetzt',
                        'Die laufende Version wird per Heartbeat an den Hub gemeldet',
                        'Administrator und Master sehen eine Updateinfo, wenn eine Zielversion zugewiesen ist',
                        'Kein Überschreiben von config, Uploads oder .local-Dateien',
                    ],
                    'help' => [
                        'hint' => 'Verwaltung → Updates. Pakete baut der Betreiber mit tools/build_update_package.php.',
                    ],
                    'updates_section' => 'administration',
                ],
            ],
        ],
        '2.90.0' => [
            'title' => 'Betrieb, SLA, DSGVO-Fristen und Anwendungssicherheit',
            'date' => '2026-10-05',
            'features' => [
                [
                    'key' => 'ops_questionnaire_pdf',
                    'title' => 'Fragebogen-PDF aus den Einstellungen',
                    'summary' => 'Administratoren und der Masteruser erzeugen ein PDF mit Mandantentrennung, MFA-Status, Backup-Rhythmus, Wartungsfenster und gepflegtem Datenstandort. Keine Standort-Behauptung der Software.',
                    'bullets' => [
                        'Verwaltung → Betrieb & Wiederherstellung → PDF herunterladen',
                        'Datenstandort und Hoster-Region als Pflegefelder',
                    ],
                    'help' => [
                        'hint' => 'Verwaltung → Betrieb & Wiederherstellung.',
                    ],
                ],
                [
                    'key' => 'ops_app_sla',
                    'title' => 'SLAs der Anwendung',
                    'summary' => 'Supportzeiten, Reaktionszeit, Wartungsfenster, RPO/RTO aus Backup-Intervall. Störungsprotokoll intern. Infrastruktur-Verfügbarkeit liegt im Verantwortungsbereich des Hosters.',
                    'bullets' => [
                        'Konfigurierbar unter Verwaltung → Betrieb & Wiederherstellung',
                        'Keine Perimeter-WAF als Leistung der Anwendung',
                    ],
                ],
                [
                    'key' => 'gdpr_retention_vvt',
                    'title' => 'Datenschutz: Fristen, VVT, Berichtigung',
                    'summary' => 'Aufbewahrung, optionale Anonymisierung nach Jahren, Verarbeitungsverzeichnis als PDF, Löschfristen für Protokolle, Berichtigung am Kundenstamm mit Audit.',
                    'bullets' => [
                        'Verwaltung → Einstellungen → Datenschutz',
                        'Kundenansicht: Berichtigung protokollieren',
                    ],
                ],
                [
                    'key' => 'backup_hardening',
                    'title' => 'Backup: Hinweismail, Integrität, Test, Verschlüsselung',
                    'summary' => 'E-Mail bei Erfolg oder Fehler, ZIP-Prüfung, Wiederherstellungstest ohne Produktiv-Überschreiben, optionale ZIP-Verschlüsselung.',
                    'bullets' => [
                        'Verwaltung → Einstellungen → System-Backup',
                    ],
                ],
                [
                    'key' => 'sharepoint_graph',
                    'title' => 'Microsoft-365-Konnektor (SharePoint)',
                    'summary' => 'App-Registrierung mit Client Credentials, Listen lesen, gespeicherte Zuordnung, Wiederholungsimport. CSV/Excel bleibt der Fallback.',
                    'bullets' => [
                        'Verwaltung → Einstellungen → Import',
                    ],
                ],
                [
                    'key' => 'ios_pwa',
                    'title' => 'iOS: Zum Home-Bildschirm',
                    'summary' => 'Safari-Hinweise, apple-touch-icon, Offline-Hinweis. Keine native iOS-App, keine Field-App-MFA.',
                    'bullets' => [
                        'Login: diskreter Hinweis, Hilfe: Anleitung',
                    ],
                    'help' => [
                        'hint' => 'Safari → Teilen → Zum Home-Bildschirm. Siehe Hilfe → Betrieb.',
                    ],
                ],
                [
                    'key' => 'app_security_290',
                    'title' => 'Anwendungssicherheit',
                    'summary' => 'Sitzungs-Timeout, Passwortregeln, optionale IP-Freigabe für die Administration (Masteruser ausgenommen), Hinweismail bei wiederholten Fehlanmeldungen.',
                    'bullets' => [
                        'Verwaltung → Einstellungen → Sicherheit',
                    ],
                ],
            ],
        ],
        '2.89.0' => [
            'title' => 'Wartung, MFA, Datenschutz und Betrieb',
            'date' => '2026-10-05',
            'features' => [
                [
                    'key' => 'system_control_maintenance',
                    'title' => 'Wartungsfenster und Systemwartung',
                    'summary' => 'Administratoren und der Masteruser planen Wartungsfenster, sperren den Zugang für andere Benutzer und können offene Arbeiten speichern sowie alle abmelden.',
                    'bullets' => [
                        'Nachricht und Zeitraum Von–Bis, E-Mail an aktive Benutzer',
                        'Sperr-Overlay für andere Rollen, Login für Administratoren und Masteruser',
                        'Diagnose-Protokoll ohne Passwörter und Secrets',
                        'Menü: Verwaltung → Systemwartung',
                    ],
                    'help' => [
                        'hint' => 'Als Administrator oder Master unter Verwaltung → Systemwartung.',
                    ],
                ],
                [
                    'key' => 'mfa_totp',
                    'title' => 'Zwei-Faktor-Authentifizierung',
                    'summary' => 'TOTP mit Authenticator-App und einmalig angezeigten Backup-Codes. Optional verpflichtend für alle oder je Benutzer.',
                    'bullets' => [
                        'Einrichtung im Profil, Code beim Login',
                        'Verpflichtung global unter Verwaltung → Sicherheit oder je Benutzer',
                        'Secrets verschlüsselt, nicht im Klartext im Protokoll',
                    ],
                ],
                [
                    'key' => 'dsgvo_product',
                    'title' => 'Datenschutz im Produkt',
                    'summary' => 'Auskunft als ZIP, Anonymisieren mit Bestätigung, AVV- und TOM-Vorlagen. Keine Zertifizierungsbehauptung.',
                    'bullets' => [
                        'Kunde: DSGVO-Export und Anonymisieren in der Kundenansicht',
                        'Belege bleiben mit anonymisiertem Namen (Aufbewahrung)',
                        'Verwaltung → Datenschutz',
                    ],
                ],
                [
                    'key' => 'betrieb_hoster',
                    'title' => 'Betrieb und Wiederherstellung',
                    'summary' => 'Dokumentation zu Verfügbarkeit, Backups und Mobile. Infrastruktur und Rechenzentrumsbetrieb liegen im Verantwortungsbereich des Hosters.',
                    'bullets' => [
                        'Seite Verwaltung → Betrieb & Wiederherstellung',
                        'Backup-Generationen und Offline-Download unter System-Backup',
                        'iOS über Home-Bildschirm (PWA), native Android-App bleibt bestehen',
                    ],
                ],
                [
                    'key' => 'sharepoint_import',
                    'title' => 'SharePoint-/CSV-Import',
                    'summary' => 'Kunden und Projekte aus SharePoint-Export (CSV/Excel) mit Spaltenzuordnung importieren.',
                    'bullets' => [
                        'Verwaltung → Einstellungen → Import',
                        'Duplikate überspringen, aktualisieren oder neu anlegen',
                    ],
                ],
            ],
        ],
        '2.88.0' => [
            'title' => 'Master-Aktivitätsprotokoll',
            'date' => '2026-09-18',
            'features' => [
                [
                    'key' => 'master_user_activity',
                    'title' => 'Aktivitätsprotokoll für Master',
                    'summary' => 'Nur der Master-Benutzer sieht Logins, Seiten, Formulare, IPs und Geräte aller CRM-Benutzer.',
                    'bullets' => [
                        'Erfasst Login, fehlgeschlagenen Login, Logout, Seitenaufrufe und Formulare',
                        'Speichert IP, Weiterleitungs-IP, Browser, Gerät, Sprache und aufgerufene Seite',
                        'Passwörter und Schlüssel werden nicht gespeichert',
                        'Menü: Verwaltung → Aktivitätsprotokoll',
                    ],
                    'help' => [
                        'hint' => 'Nur als Master sichtbar unter Verwaltung → Aktivitätsprotokoll.',
                    ],
                ],
            ],
        ],
        '2.87.0' => [
            'title' => 'Trockenlegungsgeräte & Versicherungsbericht',
            'date' => '2026-08-31',
            'features' => [
                [
                    'key' => 'trockenlegung_module',
                    'title' => 'Modul Trockenlegung',
                    'summary' => 'Eigenes Inventar für Trockenlegungsgeräte, Einsatzverfolgung bei Kunden/Projekten (geplant, aktuell, gewesen) und automatischer Versicherungsbericht (Trocknungsprotokoll mit Stromnachweis und Messwerten).',
                    'bullets' => [
                        'Geräte mit Marke, Type, Zählerstand, Verbrauch kW/h, Entfeuchtungsleistung und weiteren Spezifikationen',
                        'Einsätze verknüpft mit Kunde, Projekt, Angebot, Auftrag und Rechnung',
                        'Versicherungsdaten, Messstellen, Feuchtigkeitsprotokoll und kWh-Nachweis',
                        'PDF-Trocknungsprotokoll für die Schadenregulierung',
                    ],
                    'help' => [
                        'updates_section' => 'projects',
                        'hint' => 'Navigation: Projekte & Service → Trockenlegung. Datenbank-Update 2.87.0 erforderlich.',
                    ],
                ],
            ],
        ],
        '2.86.6' => [
            'title' => 'BMD-Transfer aus MasterDesk',
            'date' => '2026-09-01',
            'features' => [
                [
                    'key' => 'datev_bmd_export',
                    'title' => 'Buchhaltungsexport nach BMD NTCS',
                    'summary' => 'Der Buchhaltungsexport überträgt Rechnungen, Ausgaben und Personenkonten von MasterDesk nach BMD NTCS (ASCII/CSV-Fremddatenimport). DATEV EXTF bleibt als Alternative.',
                    'bullets' => [
                        'Zielsystem BMD NTCS mit EKR-Konten, AT-Steuersätzen 20/10/13/0 % und konfigurierbaren Steuercodes',
                        'Uploadliste: offene/übertragene Belege filtern, auswählen, CSV/Druck, Export nach BMD',
                        'Buchungs-CSV, Uploadliste, optionale Debitoren/Kreditoren und Import-Anleitung im ZIP',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'DATEV-/BMD-Export: Einstellungen auf BMD NTCS stellen, Firmennummer und Konten prüfen, Export erzeugen, ZIP in BMD einlesen. DB-Update 2.86.6.',
                    ],
                ],
            ],
        ],
        '2.86.1' => [
            'title' => 'Helix Preset ERP-Platzhalter & Modul-Status-Badges',
            'date' => '2026-08-05',
            'features' => [
                [
                    'key' => 'helix_preset_placeholders',
                    'title' => 'Helix: ERP-Platzhalter in Vordefinierungen',
                    'summary' => 'In Preset-Anweisungen und Parametern können Stammdaten/Belege als Platzhalter referenziert werden (Kunde, Artikel, Menge, Angebotstitel, …). Zur Laufzeit löst Helix gegen das ERP auf; fehlende dynamische Werte werden nachgefragt. Settings-UI mit Platzhalter-Hilfe und Artikel-/Kunden-Picker.',
                    'bullets' => [
                        'Syntax: {{kunde.name}}, {{artikel.id:123}}, {{artikel.suche:…}}, {{menge:1}}, {{input:…}}, {{angebot.titel:…}}',
                        'Runtime: Parse → ERP-Resolve → Clarify bei fehlenden Werten → Prompt/Params vor Agent ersetzen',
                        'Settings: Panel „Verfügbare Platzhalter“, Token-Chips, Picker-Suche, Beispiel Pool-Standardangebot',
                        'API: preset_entity_search, preset_placeholders_catalog',
                        'Seed Pool-Standardangebot auf Platzhalter-Syntax aktualisiert (DB 2.86.1)',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Nach Deploy: DB-Update 2.86.1. Einstellungen → Helix → Vordefinierungen → Platzhalter-Panel. Chip „Pool-Standardangebot“ testen (fragt nach Kunde/Maßen).',
                    ],
                ],
                [
                    'key' => 'module_rollout_nav_badges',
                    'title' => 'Modul-Status in Navigation und Header',
                    'summary' => 'Module mit Status „In Entwicklung“ oder „Testphase“ zeigen ein dezentes Badge in der Navigation (inkl. Helix) und im Modul-Header. Bei „Veröffentlicht“ kein Hinweis.',
                    'bullets' => [
                        'Badge neben dem Modulnamen in der Sidebar',
                        'Badge im Page-Header der Modulseite',
                        'Steuerung unverändert: Einstellungen → Modul-Status (Master)',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'administration',
                        'hint' => 'Als Master: Einstellungen → Modul-Status. Badge erscheint nur bei In Entwicklung / Testphase.',
                    ],
                ],
            ],
        ],
        '2.86.0' => [
            'title' => 'Helix Vordefinierungen / Presets',
            'date' => '2026-08-04',
            'features' => [
                [
                    'key' => 'helix_presets',
                    'title' => 'Helix: Vordefinierungen (Templates / Playbooks)',
                    'summary' => 'Admins/Manager können Vordefinierungen für typische ERP-Aufgaben anlegen (Angebote, Rechnungen, Auswertungen, Kunden …). Aktive Presets erscheinen als Chips im Chat; Keywords oder Auswahl legen Prompt + Parameter in den Agent-Kontext.',
                    'bullets' => [
                        'Tabelle assistant_presets: Name, Kategorie, Prompt, Parameter-JSON, Keywords, Aktiv, Sortierung',
                        'Einstellungen → Helix → Vordefinierungen: Anlegen/Bearbeiten/Löschen',
                        'Chat-Widget: Schnellauswahl-Chips (Klick = Prompt füllen, Doppelklick = starten)',
                        'Seed-Beispiele: Pool-Standardangebot, Offene Posten, Rechnung aus Auftrag, Kundenstammdaten',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Nach Deploy: DB-Update 2.86.0. Einstellungen → Helix → Vordefinierungen prüfen. Im Chat Chip „Pool-Standardangebot“ oder Keyword „Offene Posten“ testen.',
                    ],
                ],
            ],
        ],
        '2.85.0' => [
            'title' => 'Helix Artikel-Recherche für Angebote',
            'date' => '2026-08-04',
            'features' => [
                [
                    'key' => 'helix_article_research',
                    'title' => 'Helix: Artikelstamm-Recherche & freie Angebotsbeschreibung',
                    'summary' => 'Helix kann aus einer freien Beschreibung (z. B. Pool 8×5×1,5 m mit Sandfolie und Salzfilter) passende Artikel aus dem echten Artikelstamm wählen. Pro Artikel speichert eine Recherche Kurzinfo (wofür, Einsatz, Mengenhinweise, Keywords) – per Settings-Batch, live beim Angebot und optional per Cron.',
                    'bullets' => [
                        'Tabelle assistant_article_research: Summary, Use-Cases, Mengen-/Dimensionshinweise, Keywords',
                        'Settings: „Artikel-Recherche jetzt starten/fortsetzen“ (Batch, braucht API-Key)',
                        'Angebots-Flow: Requirements → Kandidaten (Stamm + Research) → LLM nur mit echten Artikel-IDs → Bestätigung',
                        'Cron: kleine Auto-Anreicherung für neue/geänderte Artikel ohne Research',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Nach Deploy: DB-Update 2.85.0, API-Key setzen, Einstellungen → Helix → Artikel-Recherche starten. Test: „Angebot für Kunde … Pool 8x5x1,5 mit Sandfolie und Salzfilter“.',
                    ],
                ],
            ],
        ],
        '2.84.0' => [
            'title' => 'Helix als fähiger ERP-Agent',
            'date' => '2026-08-04',
            'features' => [
                [
                    'key' => 'helix_erp_agent',
                    'title' => 'Helix 2: Sessions, ERP-Wissen, Agent-Loop',
                    'summary' => 'Helix wird zum ERP-Agenten mit Gesprächsgedächtnis, automatisch generierter Systemkenntnis (Module/Flows/Tools) und einem mehrstufigen Tool-Loop (Plan → Tools → Beobachten → nächster Schritt). Schreibaktionen bleiben human-in-the-loop. Inspiration: Salesforce Einstein (RAG), Dynamics Copilot (Tools), SAP Joule (Skills/Agents), HubSpot AI (Memory).',
                    'bullets' => [
                        'Chat-Sessions speichern/fortsetzen; letzte Nachrichten als Kontext',
                        'ERP-Handbuch aus Modulen, Entities, Flows und Tools (Cron + „Wissen jetzt aktualisieren“)',
                        'Agent-Loop bis 8 Runden; Confirm vor jedem Anlegen',
                        'Lernkontext aus Belegen („Basierend auf X ähnlichen Angeboten…“) im Prompt',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Nach Deploy: DB-Update 2.84.0, Cron crm_jobs, Einstellungen → Helix → Wissen aktualisieren. Test: komplexe Angebotsaufgabe in einer Session.',
                    ],
                ],
            ],
        ],
        '2.83.0' => [
            'title' => 'Modul-Status (Rollout) für Master',
            'date' => '2026-08-04',
            'features' => [
                [
                    'key' => 'module_rollout_status',
                    'title' => 'Modul-Status: In Entwicklung / Testphase / Veröffentlicht',
                    'summary' => 'Der Master-Benutzer steuert pro Modul den Rollout-Status. Sichtbarkeit und Nutzung greifen zusätzlich zu Modulrechten und Lizenzen.',
                    'bullets' => [
                        'In Entwicklung: nur Master sieht und nutzt das Modul',
                        'Testphase: Master + ausgewählte Benutzer (Whitelist)',
                        'Veröffentlicht: alle mit normaler Modulberechtigung (Default, keine Regression)',
                        'Einstellungen → Modul-Status (nur für Master sichtbar)',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'administration',
                        'hint' => 'Als Master: Einstellungen → Modul-Status. Bei Testphase Tester per Mehrfachauswahl wählen und speichern.',
                    ],
                ],
            ],
        ],
        '2.82.1' => [
            'title' => 'Helix Floating-Button Fix',
            'date' => '2026-08-04',
            'features' => [
                [
                    'key' => 'helix_fab_visibility',
                    'title' => 'Helix-Button unten rechts wieder sichtbar',
                    'summary' => 'Der violette Helix-Button bleibt mit Modulrecht immer sichtbar – ohne Lizenz, mit Trial und mit Kauf. Bei deaktiviertem Setting öffnet er einen Hinweis statt zu verschwinden.',
                    'bullets' => [
                        'Ohne Lizenz: Lock-Button → Test starten / Lizenz',
                        'Mit Lizenz/Trial + „Helix aktiv“: normaler Chat',
                        'Mit Lizenz/Trial + Setting aus: Button bleibt, Hinweis „in Einstellungen aktivieren“',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Hard-Refresh (Strg+F5). Bei Bedarf Einstellungen → Helix: „Helix aktiv“ setzen bzw. Module: Helix für die Rolle aktivieren.',
                    ],
                ],
            ],
        ],
        '2.82.0' => [
            'title' => 'Helix – selbstlernende ERP-KI',
            'date' => '2026-08-04',
            'features' => [
                [
                    'key' => 'helix_assistant',
                    'title' => 'Helix: selbstlernende ERP-KI (Chat, Sprache, Belege)',
                    'summary' => 'Helix ist die selbstlernende ERP-KI für MasterDesk Pro: Text/Sprache, Tool-Calling für Angebote/Rechnungen/Kunden/Termine u. a., Knowledge-Index aus historischen Belegen, Memory aus Bestätigungen/Korrekturen, Lernmetriken (Accept/Reject) und Playbooks. Technisch ehrlich: kein AGI – Lernen aus Ihren Daten + optional LLM. Lizenz 499 € einmalig / 14 Tage Trial (Produkt MasterDeskPro-Helix).',
                    'bullets' => [
                        'Floating-Chat „Helix“ (Violett) mit Mikrofon (Browser Speech-to-Text)',
                        'Lernen aus Chat-Bestätigungen und aus Angeboten/Aufträgen/Rechnungen (Indexer + Cron)',
                        'Priorität: User-Korrekturen → historische Sets → Artikelsuche/LLM',
                        'Auswertungen, Suche, General-Chat (mit API-Key); Bestätigung vor Anlegen',
                        'Einstellungen: API-Key optional, Memory einsehen/löschen, Wissen aktualisieren',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Helix: Button unten rechts bzw. Einstellungen → Helix / Lizenzen. DB-Update 2.82.0. Modul-Key assistant, Produkt MasterDeskPro-Helix.',
                    ],
                ],
            ],
        ],
        '2.81.4' => [
            'title' => 'Disposition & Bestellungen Pro',
            'date' => '2026-07-30',
            'features' => [
                [
                    'key' => 'disposition_purchase_orders_pro',
                    'title' => 'Disposition als Upgrade des Bestellwesens',
                    'summary' => 'Professionelle Disposition erweitert das bestehende Bestellwesen (kein Insell-Tool): Min/Max/Meldebestand, Lieferanten, Bestellvorschläge → echte Bestellungen, Engpass-Priorität, überfällige Lieferungen und optionale Reichweite. 549 € einmalig / 14 Tage Trial unverändert. Ohne Lizenz bleibt das Bestellwesen unverändert nutzbar.',
                    'bullets' => [
                        'Menü bei Lizenz: „Disposition & Bestellungen“ mit Tabs Bestellungen · Disposition · Vorschläge · Einstellungen',
                        'Dispositionsregeln: Min/Max, Sicherheitsbestand, Wiederbeschaffungszeit, bevorzugter Lieferant',
                        'Dashboard: unter Mindestbestand, nach Lieferant gruppiert, Priorität/Engpass, Bestellung aus Vorschlag erzeugen',
                        'Überfällige offene Bestellungen; Reichweite aus Ø-Verbrauch (Lagerbewegungen) falls vorhanden',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Disposition Pro: unter Bestellungen (bei Lizenz umbenannt) bzw. Einstellungen → Lizenzen. DB-Update 2.81.4 erforderlich. Test: max. 100 Regeln.',
                    ],
                ],
            ],
        ],
        '2.81.3' => [
            'title' => 'Serviceverträge: echte Verträge & Poolbauer-Vorlagen',
            'date' => '2026-07-30',
            'features' => [
                [
                    'key' => 'servicevertraege_contract_pro',
                    'title' => 'Serviceverträge speichern, bearbeiten & drucken',
                    'summary' => 'Speichern-Bug behoben. Serviceverträge als echte Datensätze: Kunde, Objekt, Typ, Laufzeit, Intervall, Betrag, Status (Entwurf/Aktiv/Gekündigt), editierbarer Vertragstext (TinyMCE), Leistungspositionen und Druckansicht. Poolbauer-Vorlagen zum Vorausfüllen. Lizenz unverändert 599 € / 14 Tage Trial.',
                    'bullets' => [
                        'Anlegen/Bearbeiten mit Vertragstext, Laufzeit und Positionen',
                        'Druckansicht (HTML / Browser-PDF)',
                        'Vorlagen: Pool-Wartung, Saison, Vollwartung, Servicepauschale, Überwinterung',
                        'Weiter eingebettet unter Wartung & Serviceverträge',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Serviceverträge Pro: unter Wartung → Serviceverträge. DB-Update 2.81.3 erforderlich für Vertragstext und Positionen.',
                    ],
                ],
            ],
        ],
        '2.81.2' => [
            'title' => 'Pro-Upgrades & Außendienst Pro Field-Service',
            'date' => '2026-07-30',
            'features' => [
                [
                    'key' => 'aussendienst_pro_field_service',
                    'title' => 'Außendienst Pro: Einsatzzentrale & Techniker-Workflow',
                    'summary' => 'Aus dem bisherigen Pro-Aufsatz wird ein nutzbares Außendienst-Tool für Handwerk und Dienstleistung (z. B. Poolbau): Disposition im Büro, Durchführung vor Ort, Protokoll. Lizenz unverändert 699 € / 14 Tage Trial. Field App bleibt ohne Lizenz nutzbar.',
                    'bullets' => [
                        'Einsatzzentrale: anlegen, zuweisen, Priorität, Typ (Wartung/Montage/Störung/Aufmaß), Status-Board',
                        'Techniker: heutige Einsätze, Navigation, Status (unterwegs → erledigt), Checklisten, Zeiterfassung',
                        'Fotos vor/nach, Kundensignatur, Material inkl. optionaler Lagerbuchung, Abschlussprotokoll',
                        'Historie am Kunden/Objekt; Einsatz aus Servicevertrag erzeugen',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Außendienst Pro: unter Field App (bei Lizenz umbenannt) bzw. Einstellungen → Lizenzen. DB-Update 2.81.2 erforderlich.',
                    ],
                ],
                [
                    'key' => 'upgrade_embed_pattern',
                    'title' => 'Pro-Upgrades erweitern Kernmodule',
                    'summary' => 'Kaufmodule benennen das bestehende Menü um und erscheinen als Tabs/Bereiche im Kernmodul – nicht mehr als paralleles Zweit-Tool. Mehrlager wirkt als Teil von Einkauf & Lager.',
                    'bullets' => [
                        'Field App → „Außendienst Pro“, Wartung → „Wartung & Serviceverträge“, Bestellungen → „Disposition & Bestellungen“ bei aktiver Lizenz',
                        'Mehrlager: ERP-Layout, Bestand je Lager am Artikel, Lagerwahl im Lager-Scan',
                        'Keine doppelten Menüpunkte für eingebettete Upgrades',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Pro-Upgrades erweitern bestehende Module (Rename + Embed). Ohne Lizenz bleiben Kernfunktionen und alte Menünamen unverändert.',
                    ],
                ],
            ],
        ],
        '2.81.1' => [
            'title' => 'DATEV-Export erweitert',
            'date' => '2026-07-30',
            'features' => [
                [
                    'key' => 'datev_export_pro',
                    'title' => 'DATEV-Export deutlich erweitert',
                    'summary' => 'Professioneller DATEV-kompatibler EXTF-Export mit Einstellungen, Validierung, Export-Protokoll und optionalem Beleg-ZIP. Lizenz und Trial unverändert (499 € / 14 Tage, max. 2 Test-Exporte).',
                    'bullets' => [
                        'Einstellungen: Berater-/Mandantennummer, SKR03/04, Sachkontenlänge, Erlöskonten & BU-Schlüssel',
                        'Buchungsstapel Ausgangs- und Eingangsrechnungen sowie Debitoren-/Kreditoren-Stammdaten',
                        'Filter, Vorschau mit Validierung, Doppel-Export-Schutz und ZIP mit Beleg-PDFs',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'DATEV Pro: Einstellungen und Export unter DATEV-Export. DB-Update 2.81.1 erforderlich. Keine DATEV-Zertifizierung – DATEV-kompatibles EXTF-Format.',
                    ],
                ],
            ],
        ],
        '2.81.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-30',
            'features' => [
                [
                    'key' => 'stuecklisten_module',
                    'title' => 'Stücklisten & Set-Artikel',
                    'summary' => 'Lizenzpflichtiges Upgrade mit 14-Tage-Test: Stücklisten (BOM) mit Komponenten und Mengen sowie Set-Preis-Hinweis. Kernfunktionen (Artikel, Lager, Wartung, Field App, Bestellvorschläge) bleiben ohne die Pro-Lizenzen voll nutzbar. 599 € einmalig.',
                    'bullets' => [
                        'Stücklisten je Artikel mit Komponenten und Mengen',
                        'Set-Preis-Hinweis (Komponenten-EK vs. Artikel-VK)',
                        'Menü unter Einkauf & Lager; Lizenz unter Einstellungen → Lizenzen',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Stücklisten Pro: unter Einstellungen → Lizenzen Test starten oder Lizenz aktivieren. Ohne Lizenz bleiben normale Artikel unverändert nutzbar.',
                    ],
                ],
                [
                    'key' => 'mehrlager_module',
                    'title' => 'Mehrlager & Umlagerung',
                    'summary' => 'Mehrere Lagerorte mit Bestand je Lager und Umlagerungsbelegen. 599 € einmalig oder 14-Tage-Test.',
                    'bullets' => [
                        'Lagerorte-Stammdaten und Bestand je Lager',
                        'Umlagerungen mit Buchung zwischen Lagern',
                        'Menü unter Einkauf & Lager; Lizenz unter Einstellungen → Lizenzen',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Mehrlager Pro: unter Einstellungen → Lizenzen. Ohne Lizenz bleibt das bestehende Einzel-Lager nutzbar.',
                    ],
                ],
                [
                    'key' => 'kundenpreise_module',
                    'title' => 'Kundenpreislisten / Konditionen',
                    'summary' => 'Kundenbezogene Preislisten mit Staffelpreisen und Gültigkeit von–bis. 499 € einmalig oder 14-Tage-Test.',
                    'bullets' => [
                        'Preislisten pro Kunde mit Mengenstaffel und Zeitraum',
                        'Automatische Preisauflösung in Belegpositionen',
                        'Menü unter Artikel/Kunden; Lizenz unter Einstellungen → Lizenzen',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Kundenpreislisten Pro: unter Einstellungen → Lizenzen. Ohne Lizenz bleiben VK und einfache Kundenpreise nutzbar.',
                    ],
                ],
                [
                    'key' => 'datev_module',
                    'title' => 'DATEV- & Buchhaltungsexport',
                    'summary' => 'Export-Wizard für Rechnungen und Eingangsrechnungen im DATEV-ähnlichen CSV/EXTF-Format. 499 € einmalig oder 14-Tage-Test.',
                    'bullets' => [
                        'Geführter Export für Ausgangs- und Eingangsrechnungen',
                        'DATEV-ähnliches CSV/EXTF für die Buchhaltung',
                        'Lizenz unter Einstellungen → Lizenzen',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'DATEV Pro: Export über Rechnungen/Ausgaben. Lizenz unter Einstellungen → Lizenzen. Bestehende Exports bleiben ohne Lizenz nutzbar.',
                    ],
                ],
                [
                    'key' => 'chargen_module',
                    'title' => 'Chargen- & Seriennummern',
                    'summary' => 'Chargen- und Seriennummern an Artikeln und Bewegungen inkl. Pflichtregeln. 599 € einmalig oder 14-Tage-Test.',
                    'bullets' => [
                        'Chargen und Seriennummern mit Bewegungszuordnung',
                        'Artikelregeln für Chargen-/Serienpflicht',
                        'Menü unter Einkauf & Lager; Lizenz unter Einstellungen → Lizenzen',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Chargen Pro: unter Einstellungen → Lizenzen. Ohne Lizenz bleibt das Lager ohne Chargenpflicht nutzbar.',
                    ],
                ],
                [
                    'key' => 'servicevertraege_module',
                    'title' => 'Wartungs- & Serviceverträge',
                    'summary' => 'Serviceverträge mit Intervall, nächster Fälligkeit und Rechnungsvorschlag. 599 € einmalig oder 14-Tage-Test.',
                    'bullets' => [
                        'Verträge mit Intervall und Fälligkeitsübersicht',
                        'Erledigt markieren und Rechnung vorschlagen',
                        'Lizenz unter Einstellungen → Lizenzen',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Serviceverträge Pro: unter Einstellungen → Lizenzen. Ohne Lizenz bleibt das Wartungsmodul voll nutzbar.',
                    ],
                ],
                [
                    'key' => 'aussendienst_pro_module',
                    'title' => 'Außendienst Pro',
                    'summary' => 'Pro-Erweiterung der Field App für Außendienst-Einsätze. 699 € einmalig oder 14-Tage-Test. Ab 2.81.2 vollständige Einsatzzentrale.',
                    'bullets' => [
                        'Einsatzplanung, Checklisten, Zeit, Foto, Signatur, Material',
                        'Field App bleibt ohne Lizenz nutzbar',
                        'Lizenz unter Einstellungen → Lizenzen',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Außendienst Pro: unter Einstellungen → Lizenzen. Die Field App bleibt ohne Lizenz nutzbar – nur Pro-Features sind freigeschaltet.',
                    ],
                ],
                [
                    'key' => 'disposition_module',
                    'title' => 'Disposition & Bestellungen',
                    'summary' => 'Pro-Upgrade des Bestellwesens: Meldebestand / Min-Max und Bestellvorschläge. Ab 2.81.4 vollständig im Bestellwesen eingebettet. 549 € einmalig oder 14-Tage-Test.',
                    'bullets' => [
                        'Min-/Max-Bestand und Meldebestand je Artikel',
                        'Auto-Vorschläge → echte Bestellvorschlags-Entwürfe',
                        'Bei Lizenz: Menü „Disposition & Bestellungen“',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'licenses',
                        'hint' => 'Disposition Pro: unter Einstellungen → Lizenzen. Ohne Lizenz bleibt das Bestellwesen unverändert nutzbar. Vollausbau ab DB 2.81.4.',
                    ],
                ],
            ],
        ],
        '2.80.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-30',
            'features' => [
                [
                    'key' => 'preispflege_promotions',
                    'title' => 'Preispflege: Allgemeine Pflege & Preisaktionen',
                    'summary' => 'Preispflege trennt dauerhafte Massenanpassungen von zeitlich begrenzten Preisaktionen. Aktionen schreiben Aktions-VK auf den Stamm und stellen den Basispreis nach Ablauf automatisch wieder her (Snapshot/Restore).',
                    'bullets' => [
                        'Zwei Modi: Allgemeine Preispflege (dauerhaft EK/VK) und Preisaktionen (gültig von–bis)',
                        'Preisaktionen für Artikel, Kategorie, Rabattgruppe, Hauptwarengruppe, Lieferant',
                        'Bei Aktivierung: Snapshot der Basis-VK, Schreiben der Aktions-VK; bei Ende/Ablauf Restore',
                        'Status geplant/aktiv/beendet, vorzeitiges Beenden, Überlappungsprüfung',
                        'Ablauf/Start per Modulzugriff und Hintergrundjob (crm_jobs)',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'preispflege',
                        'hint' => 'Unter Einkauf & Lager → Preispflege. Tab „Allgemeine Preispflege“ für dauerhafte Änderungen, Tab „Preisaktionen“ für zeitlich begrenzte VK-Aktionen. Nach Ablauf werden Basispreise wiederhergestellt.',
                    ],
                ],
            ],
        ],
        '2.79.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-30',
            'features' => [
                [
                    'key' => 'preispflege_module',
                    'title' => 'Preispflege-Modul',
                    'summary' => 'Neues Zusatzmodul für massenhafte EK-/VK-Anpassungen mit Filtern, Vorschau, Übernahme, Änderungsprotokoll, Rückgängig und CSV-Export. 499 € einmalig oder 14-Tage-Test (max. 200 Artikel).',
                    'bullets' => [
                        'Preisaktionen mit %-Auf-/Abschlägen auf EK oder VK, optional absolut oder VK aus EK (Marge %)',
                        'Filter nach Kategorie, Rabattgruppe, Hauptwarengruppe, Lieferant, Einzelartikel und Suche',
                        'Dry-Run-Vorschau Alt→Neu, Übernahme nur mit Bestätigung (Manager)',
                        'Änderungsprotokoll je Artikel, letzte Aktion rückgängig, CSV-Export',
                        'Menü unter Einkauf & Lager → Preispflege; Lizenz unter Einstellungen → Lizenzen',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'preispflege',
                        'hint' => 'Unter Einkauf & Lager → Preispflege. Zuerst Vorschau prüfen, dann Übernehmen. Testversion: nur die ersten 200 Artikel (niedrigste IDs). Lizenz: 499 € oder 14-Tage-Test unter Einstellungen → Lizenzen.',
                    ],
                ],
            ],
        ],
        '2.78.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-30',
            'features' => [
                [
                    'key' => 'datanorm_import_control',
                    'title' => 'DATANORM: Gesteuerter Import',
                    'summary' => 'Artikelimport mit Vorschau, Bestätigung, Abbruch und Rückgängig – Änderungen landen erst nach Freigabe im Stamm. Plus Importbericht als HTML, CSV und PDF.',
                    'bullets' => [
                        'Einlesen als Vorschau ohne sofortige Übernahme in den Artikelstamm',
                        'Statistik prüfen, dann Übernehmen oder Verwerfen',
                        'Abbruch während des Einlesens möglich',
                        'Abgeschlossenen Import bei Bedarf rückgängig machen',
                        'Importbericht (HTML/CSV/PDF) zur Dokumentation',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'artikel',
                        'hint' => 'Unter Einstellungen → Daten → DATANORM Import. Standard: zuerst Vorschau, dann Bestätigung. DATANORM 4 und 5 werden automatisch erkannt.',
                    ],
                ],
            ],
        ],
        '2.77.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-30',
            'features' => [
                [
                    'key' => 'inventur_module',
                    'title' => 'Inventurmodul',
                    'summary' => 'Neues Zusatzmodul für Voll- und Teilinventur – manuell oder digital per Lagerscan, mit Differenzen, Bestandsübernahme, CSV/PDF und Audit. 599 € einmalig oder 14-Tage-Test.',
                    'bullets' => [
                        'Inventuren anlegen (Stichtag, Voll-/Teilinventur, Lagerort & Warengruppe)',
                        'Manuelle Soll/Ist-Erfassung und digitale Zählung',
                        'Anbindung an den Lagerscan im Inventur-Modus – zwischenspeichern und jederzeit fortsetzen',
                        'Differenzenübersicht, optionale Bestandsübernahme, CSV-/PDF-Export und Audit-Protokoll',
                        'Menü unter Einkauf & Lager → Inventur; Lizenz unter Einstellungen → Lizenzen',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'inventur',
                        'hint' => 'Unter Einkauf & Lager → Inventur. Zählung im Lagerscan (Inventur-Modus) jederzeit unterbrechbar. Bestandsübernahme erst nach Abschluss. Lizenz: 599 € oder 14-Tage-Test unter Einstellungen → Lizenzen.',
                    ],
                ],
            ],
        ],
        '2.76.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-30',
            'features' => [
                [
                    'key' => 'server_list_sort',
                    'title' => 'Listen: Sortierung nach Spalten',
                    'summary' => 'In den Übersichten lässt sich per Klick auf die Spaltenüberschrift serverseitig sortieren – über alle Seiten hinweg.',
                    'bullets' => [
                        'Auf- und absteigend per Header-Klick',
                        'Sortierung bleibt bei Filter und Pagination erhalten',
                    ],
                ],
            ],
        ],
        '2.75.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-30',
            'features' => [
                [
                    'key' => 'mail_wysiwyg_signatures',
                    'title' => 'E-Mail: Editor, Signaturen, Vorlagen & Anhänge',
                    'summary' => 'WYSIWYG beim Verfassen, Antworten und Belegversand; globale und persönliche Signaturen mit Platzhaltern, Sendevorlagen je Belegtyp, Schriftformatierung sowie Anhänge per Upload oder als PDF aus dem ERP.',
                    'bullets' => [
                        'WYSIWYG-Editor beim Verfassen, Antworten und Belegversand',
                        'Globale Standard-Signaturvorlage (Admin) mit Platzhaltern',
                        'Persönliche Signatur übernehmbar und anpassbar',
                        'Dokument-Sendevorlagen je Belegtyp (automatische Erkennung)',
                        'Profilfelder Telefon, Mobil und Position für Signatur-Platzhalter',
                        'Standard-Schriftart und -größe in den Mail-Einstellungen (Admin)',
                        'Schriftart, Farbe und Größe im Editor wählbar',
                        'Anhänge: Datei hochladen oder Beleg aus dem ERP als PDF auswählen',
                        'Stabilität und Bedienung des Mail-Moduls verbessert',
                    ],
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => ['email'],
                        'hint' => 'E-Mail → Einstellungen: Signatur, Standardschrift und Belegvorlagen. Beim Verfassen: Anhänge per Upload oder „Aus ERP auswählen“. Profil: Telefon, Mobil, Position für Platzhalter.',
                    ],
                ],
            ],
        ],
        '2.68.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-28',
            'features' => [
                [
                    'key' => 'poolshop_brand_redesign',
                    'title' => 'Poolshop: Marken-Seiten überarbeitet',
                    'summary' => 'Strukturiertes Layout, Hero aus Beitragsbild, zuverlässige Bild-URLs.',
                    'bullets' => [
                        'Hero-Bereich nutzt das CMS-Beitragsbild',
                        'Einheitliche Sektionen und Karten wie auf der Startseite',
                        'Bilder werden serverseitig als absolute URLs ausgeliefert',
                    ],
                ],
            ],
        ],
        '2.67.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-28',
            'features' => [
                [
                    'key' => 'poolshop_featured_images',
                    'title' => 'Poolshop: Beitragsbilder für Marken-Seiten',
                    'summary' => 'CMS-Seiten Warum wir, Über uns, Mehr als nur Pools und Kontakt haben passende Featured Images.',
                    'bullets' => [
                        'Beitragsbilder aus den Marken-Grafiken zugeordnet',
                        'OG-Bilder für Social Sharing und SEO gesetzt',
                    ],
                ],
            ],
        ],
        '2.66.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-28',
            'features' => [
                [
                    'key' => 'poolshop_layout_redesign',
                    'title' => 'Poolshop: Volle Breite & Navigation',
                    'summary' => 'Marken-Seiten nutzen volle Bildschirmbreite, Kontakt und Standort sind zusammengeführt, mit interaktiver Karte.',
                    'bullets' => [
                        'Kontakt & Standort als eine Seite mit Google Maps',
                        'Über uns und Unsere Geschichte zusammengeführt',
                        '„Mehr als nur Pools“ als eigener Menüpunkt',
                        'Responsive Layout ohne schmale Kasten-Darstellung',
                    ],
                ],
            ],
        ],
        '2.65.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-28',
            'features' => [
                [
                    'key' => 'poolshop_brand_content',
                    'title' => 'Poolshop: Marken-Inhalte',
                    'summary' => 'Neue CMS-Seiten Warum wir, Über uns, Geschichte, Leistungsspektrum und Standort mit Navigation im Poolshop.',
                    'bullets' => [
                        'Inhalte aus Marken-Grafiken als CMS-Seiten eingepflegt',
                        'Header- und Footer-Navigation erweitert',
                        'Kontaktadresse in den Shop-Einstellungen hinterlegt',
                    ],
                ],
            ],
        ],
        '2.64.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-28',
            'features' => [
                [
                    'key' => 'invoice_attachments',
                    'title' => 'Anhänge an Rechnungen',
                    'summary' => 'Beliebige Dateiformate können an Rechnungen angehängt werden; PDF- und Bild-Anhänge werden beim PDF-Export automatisch mit eingebunden.',
                    'bullets' => [
                        'Upload in der Rechnungs-Detailansicht (PDF, Office, Bilder, ZIP, …)',
                        'PDF- und Bild-Anhänge werden beim Rechnungs-PDF automatisch angehängt',
                        'Gespeicherte Anhänge optional beim Versenden per E-Mail mitsenden',
                    ],
                ],
            ],
        ],
        '2.63.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-28',
            'features' => [
                [
                    'key' => 'person_titles',
                    'title' => 'Personentitel am Kundennamen',
                    'summary' => 'Vorgestellte und nachgestellte Titel (z. B. Dr., MBA) können am Kunden und an Kontakten hinterlegt werden – sie erscheinen auf allen Belegen und PDFs.',
                    'bullets' => [
                        'Felder „Vorgestellter Titel“ und „Nachgestellter Titel“ im Kunden- und Kontaktformular',
                        'Anzeige z. B. als „Dr. Max Mustermann, MBA“ in PDF, Druckansicht und Adressblock',
                    ],
                ],
            ],
        ],
        '2.62.0' => [
            'title' => 'Neuerungen Juli 2026',
            'date' => '2026-07-03',
            'features' => [
                [
                    'key' => 'mail',
                    'title' => 'E-Mail-Modul',
                    'summary' => 'Outlook-ähnlicher Mail-Client mit Belegversand per E-Mail, PDF-Anhang und optional IMAP-Posteingang.',
                    'help' => [
                        'section_number' => 17,
                        'anchor' => 'email',
                        'nav_label' => 'E-Mail & Belegversand',
                        'blocks' => [
                            [
                                'type' => 'hint',
                                'text' => 'Zusatzmodul MasterDeskPro-Mail (399 € einmalig oder 14-Tage-Test). Erreichbar über CRM & Vertrieb → E-Mail.',
                            ],
                            ['type' => 'h4', 'text' => '17.1 Lizenz & Testzeitraum'],
                            [
                                'type' => 'ol',
                                'items' => [
                                    'Hauptlizenz von MasterDesk Pro muss aktiv sein.',
                                    'Unter E-Mail → Lizenzseite oder Verwaltung → Lizenzen → E-Mail den 14-Tage-Test starten.',
                                    'Nach Ablauf: Kauflizenz bei CodeKreativ erforderlich.',
                                    'SMTP-/IMAP-Zugangsdaten unter Verwaltung → E-Mail konfigurieren.',
                                ],
                            ],
                            ['type' => 'h4', 'text' => '17.2 Postfach & IMAP'],
                            [
                                'type' => 'ol',
                                'items' => [
                                    'Ordner Posteingang, Gesendet, Entwürfe in der linken Leiste.',
                                    'Optional IMAP-Posteingang abrufen (Einstellungen → E-Mail).',
                                    'Neue Nachricht über „Verfassen“; Antworten und Weiterleiten in der Detailansicht.',
                                ],
                            ],
                            ['type' => 'h4', 'text' => '17.3 Belege per E-Mail versenden'],
                            [
                                'type' => 'ol',
                                'items' => [
                                    'In Detail- und Listenansicht: Aktionen → Versenden (Angebote, Aufträge, Rechnungen, Lieferscheine, Mahnungen, Gutschriften).',
                                    'Modal: Empfänger, Betreff, Text; Beleg optional als PDF anhängen.',
                                    'Bei Entwürfen wird vor dem Versand die finale Belegnummer vergeben.',
                                    'Nach dem Versand kann der Status automatisch auf „versendet“ gesetzt werden.',
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'key' => 'navigation_menu',
                    'title' => 'Menü konfigurierbar',
                    'summary' => 'Unter Einstellungen → Menü lassen sich Navigationseinträge Gruppen zuordnen und sortieren.',
                    'help' => [
                        'section_number' => 18,
                        'anchor' => 'navigation-menu',
                        'nav_label' => 'Menü & Navigation',
                        'blocks' => [
                            [
                                'type' => 'hint',
                                'text' => 'Die Sidebar-Navigation kann pro Mandant angepasst werden — ohne Code-Änderung.',
                            ],
                            ['type' => 'h4', 'text' => '18.1 Menü anpassen'],
                            [
                                'type' => 'ol',
                                'items' => [
                                    'Verwaltung → Einstellungen → Tab Menü öffnen.',
                                    'Gruppen umbenennen, sortieren und Icons wählen.',
                                    'Menüeinträge einer Gruppe zuordnen und Reihenfolge per Sortierfeld festlegen.',
                                    'Speichern — alle Benutzer sehen die neue Struktur nach dem nächsten Seitenaufruf.',
                                ],
                            ],
                            [
                                'type' => 'p',
                                'text' => 'Standard: E-Mail erscheint unter CRM & Vertrieb. Einträge wie Dashboard und Hilfe lassen sich separat oben bzw. unten platzieren.',
                            ],
                        ],
                    ],
                ],
                [
                    'key' => 'document_send',
                    'title' => 'Versenden-Button an Belegen',
                    'summary' => 'Angebote, Aufträge, Rechnungen, Lieferscheine, Mahnungen und Gutschriften können direkt per E-Mail versendet werden.',
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => ['angebote', 'auftraege', 'rechnungen'],
                        'hint' => 'Aktionen → Versenden in Detail- und Listenansicht. Siehe Abschnitt 17 (E-Mail & Belegversand).',
                    ],
                ],
                [
                    'key' => 'pdf_sent_prompt',
                    'title' => 'PDF-Export mit Versand-Abfrage',
                    'summary' => 'Beim PDF-Export von Angebot, Auftrag oder Rechnung können Sie den Beleg optional als versendet markieren und eine finale Nummer vergeben.',
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => ['angebote', 'auftraege', 'rechnungen'],
                        'hint' => 'Beim PDF-Button erscheint bei Entwürfen die Abfrage „Als versendet markieren?“ — Ja vergibt finale Nummer und setzt Status, Nein erzeugt nur das PDF.',
                    ],
                ],
                [
                    'key' => 'labels_from_article',
                    'title' => 'Etikettendruck aus Artikelansicht',
                    'summary' => 'Artikeletiketten lassen sich direkt aus der Artikelansicht und -bearbeitung drucken.',
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'artikel',
                        'hint' => 'In Artikelansicht und -bearbeitung: Aktion Etikett drucken — öffnet den Etikettendruck mit vorausgewähltem Artikel.',
                    ],
                ],
                [
                    'key' => 'table_actions_dropdown',
                    'title' => 'Aktionen-Dropdown verbessert',
                    'summary' => 'Tabellen-Aktionsmenüs werden nicht mehr abgeschnitten und überlappen korrekt.',
                    'help' => [
                        'changelog_only' => true,
                        'hint' => 'Aktionsmenüs in Listen öffnen sich als Overlay und bleiben auch in der letzten Tabellenzeile vollständig sichtbar.',
                    ],
                ],
                [
                    'key' => 'pos_module',
                    'title' => 'Kassamodul (Registrierkasse)',
                    'summary' => 'RKSV-konforme Registrierkasse mit HelloCash-Anbindung. Siehe Abschnitt 15.',
                    'help' => [
                        'changelog_only' => true,
                        'updates_section' => 'pos',
                        'hint' => 'Ausführliche Anleitung unter Abschnitt 15 — Registrierkasse (HelloCash).',
                    ],
                ],
            ],
        ],
    ];
}

/** @return list<array{version:string,date:string,title:string,summary:string,key:string,hint?:string}> */
function feature_changelog_flat_items(): array
{
    $items = [];
    foreach (feature_changelog_catalog() as $version => $release) {
        foreach ($release['features'] as $feature) {
            $items[] = [
                'version' => $version,
                'date' => (string) ($release['date'] ?? ''),
                'title' => (string) ($feature['title'] ?? ''),
                'summary' => (string) ($feature['summary'] ?? ''),
                'key' => (string) ($feature['key'] ?? ''),
                'hint' => (string) ($feature['help']['hint'] ?? ''),
            ];
        }
    }
    return $items;
}

/** @return list<array<string,mixed>> */
function feature_changelog_help_sections(): array
{
    $sections = [];
    foreach (feature_changelog_catalog() as $version => $release) {
        foreach ($release['features'] as $feature) {
            $help = $feature['help'] ?? null;
            if (!is_array($help) || !empty($help['changelog_only'])) {
                continue;
            }
            if (empty($help['anchor']) || empty($help['section_number'])) {
                continue;
            }
            $sections[] = [
                'version' => $version,
                'release_title' => (string) ($release['title'] ?? ''),
                'feature' => $feature,
                'help' => $help,
                'sort' => (int) $help['section_number'],
            ];
        }
    }
    usort($sections, static function ($a, $b) {
        return ($a['sort'] ?? 0) <=> ($b['sort'] ?? 0);
    });
    return $sections;
}

/** @return array<string, string> */
function feature_changelog_section_hints(): array
{
    $hints = [];
    foreach (feature_changelog_catalog() as $release) {
        foreach ($release['features'] as $feature) {
            $help = $feature['help'] ?? null;
            if (!is_array($help) || empty($help['hint'])) {
                continue;
            }
            $sections = $help['updates_section'] ?? null;
            if ($sections === null) {
                continue;
            }
            if (!is_array($sections)) {
                $sections = [$sections];
            }
            foreach ($sections as $anchor) {
                $anchor = (string) $anchor;
                if ($anchor === '') {
                    continue;
                }
                $hints[$anchor] = ($hints[$anchor] ?? '') . (($hints[$anchor] ?? '') !== '' ? ' ' : '') . (string) $help['hint'];
            }
        }
    }
    return $hints;
}

/** @return array<string, array{title:string,date:string,items:list<array{title:string,description:string}>}> */
function feature_changelog_release_notes_format(): array
{
    $out = [];
    foreach (feature_changelog_catalog() as $version => $release) {
        $items = [];
        foreach ($release['features'] as $feature) {
            if (trim((string) ($feature['title'] ?? '')) === '') {
                continue;
            }
            $items[] = [
                'title' => (string) ($feature['title'] ?? ''),
                'description' => (string) ($feature['summary'] ?? ''),
            ];
        }
        $out[$version] = [
            'title' => (string) ($release['title'] ?? ''),
            'date' => (string) ($release['date'] ?? ''),
            'items' => $items,
        ];
    }
    return $out;
}
