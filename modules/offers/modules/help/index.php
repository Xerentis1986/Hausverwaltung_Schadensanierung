<?php
/**
 * Hilfe / Benutzerhandbuch
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

initDatabase();
Auth::requireLogin();

$helpAsset = static function (string $name): string {
    return '../../assets/help/' . $name;
};
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hilfe / Benutzerhandbuch - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .manual-grid {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 16px;
        }
        .manual-shell {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        .manual-topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 14px;
        }
        .manual-topbar h1 {
            margin: 0;
            font-size: 1.45rem;
        }
        .manual-topbar a {
            text-decoration: none;
            border: 1px solid #d1d5db;
            padding: 8px 12px;
            border-radius: 8px;
            color: #1f2937;
            background: #fff;
        }
        .manual-nav {
            position: sticky;
            top: 86px;
            align-self: start;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 12px;
            max-height: calc(100vh - 100px);
            overflow-y: auto;
        }
        .manual-nav h3 {
            margin: 0 0 8px;
            font-size: 1rem;
        }
        .manual-nav a {
            display: block;
            padding: 6px 8px;
            border-radius: 8px;
            text-decoration: none;
            color: #1f2937;
            font-size: 0.92rem;
        }
        .manual-nav a:hover {
            background: #f3f4f6;
        }
        .manual-content section {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            margin-bottom: 14px;
        }
        .manual-content h2 {
            margin-top: 0;
            margin-bottom: 6px;
            font-size: 1.18rem;
        }
        .manual-content h4 {
            margin: 10px 0 6px;
            font-size: 0.98rem;
        }
        .manual-content ol, .manual-content ul {
            margin: 0 0 10px 18px;
        }
        .manual-content li {
            margin: 4px 0;
        }
        .shot {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #f8fafc;
            padding: 14px;
            margin-top: 10px;
        }
        .shot strong {
            display: block;
            margin-bottom: 5px;
        }
        .shot p {
            margin: 0 0 8px;
            font-size: 0.9rem;
            color: #4b5563;
        }
        .shot img {
            width: 100%;
            height: auto;
            border-radius: 8px;
            border: 1px solid #d1d5db;
            background: #fff;
            margin-top: 8px;
        }
        .manual-callout {
            background: #eef6ff;
            border: 1px solid #bfdbfe;
            color: #1e3a8a;
            border-radius: 10px;
            padding: 10px 12px;
            margin-bottom: 14px;
        }
        @media (max-width: 1024px) {
            .manual-grid {
                grid-template-columns: 1fr;
            }
            .manual-nav {
                position: static;
                max-height: none;
            }
        }
    </style>
</head>
<body>
    <main class="manual-shell">
        <div class="manual-topbar">
            <div>
                <h1>Hilfe / Benutzerhandbuch</h1>
                <p class="hint" style="margin:4px 0 0;">Schritt-für-Schritt-Anleitungen mit Screenshots für alle Kernprozesse — Stand inkl. Pool-Konfigurator &amp; Mollie.</p>
            </div>
            <a href="../../index.php">Zurück zum System</a>
        </div>

        <div class="manual-callout">
            Die Abbildungen sind UI-Schemata des aktuellen Systemstands. Sie können jederzeit mit <code>node scripts/build_help_screenshots.mjs</code> neu erzeugt werden.
            Für echte Live-Screenshots ersetzen Sie die Dateien unter <code>assets/help/</code> durch PNG-Exporte aus Ihrem CRM.
        </div>

        <div class="manual-grid">
            <aside class="manual-nav">
                <h3>Inhaltsverzeichnis</h3>
                <a href="#kunden">1. Kunden anlegen</a>
                <a href="#projekte">2. Projekte anlegen</a>
                <a href="#angebote">3. Angebote erstellen</a>
                <a href="#auftraege">4. Aufträge erstellen</a>
                <a href="#rechnungen">5. Rechnungen</a>
                <a href="#teil-schluss">6. Teil- &amp; Schlussrechnungen</a>
                <a href="#gutschriften">7. Gutschriften</a>
                <a href="#loeschen">8. Löschen / Papierkorb</a>
                <a href="#artikel">9. Artikelanlage</a>
                <a href="#lieferanten">10. Lieferantenanlage</a>
                <a href="#bestellungen">11. Artikelbestellung</a>
                <a href="#wartung">12. Wartungsmanagement</a>
                <a href="#dashboard-hilfe">13. Dashboard &amp; Verknüpfungen</a>
                <a href="#poolshop">14. Pool-Konfigurator &amp; Mollie</a>
                <a href="#tipps">15. Tipps &amp; Best Practices</a>
            </aside>

            <div class="manual-content">
                <section id="kunden">
                    <h2>1) Kunden anlegen</h2>
                    <ol>
                        <li>Links in der Hauptnavigation auf <strong>Kundenstamm</strong> klicken.</li>
                        <li>Rechts oben auf den blauen Button <strong>+ Neuer Kunde</strong> klicken.</li>
                        <li>Im Bereich <strong>Basisdaten</strong> Kundentyp und Status setzen.</li>
                        <li>Bei Firmenkunden <strong>Firmenname</strong> ausfüllen, sonst Vor-/Nachname.</li>
                        <li>E-Mail, Telefon und Mobilnummer eintragen.</li>
                        <li>Im Block <strong>Adresse</strong> Straße, PLZ, Ort und Land erfassen.</li>
                        <li>Optional abweichende Rechnungsadresse und Steuerdaten eingeben.</li>
                        <li>Ganz unten auf <strong>Speichern</strong> klicken.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Kundenstamm &amp; Formular</strong>
                        <p>Kundenliste und Kundenformular.</p>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-kunden-liste.svg')); ?>" alt="Kundenstamm Übersicht">
                        <img src="<?php echo htmlspecialchars($helpAsset('help-kunden-formular.svg')); ?>" alt="Neuer Kunde Formular">
                    </div>
                </section>

                <section id="projekte">
                    <h2>2) Projekte anlegen</h2>
                    <ol>
                        <li>In der Navigation auf <strong>Projekte</strong> klicken.</li>
                        <li>Rechts oben auf <strong>+ Neues Projekt</strong> klicken.</li>
                        <li>Projektnummer/-name und den zugehörigen Kunden auswählen.</li>
                        <li>Projektleiter, Start- und Enddatum setzen.</li>
                        <li>Projektadresse vollständig ausfüllen (Karte und Route).</li>
                        <li>Tab <strong>Wartung</strong>: zeigt Anlagen des Projektkunden aus dem Wartungsmodul.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Projektliste &amp; Projektübersicht</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-projekte-liste.svg')); ?>" alt="Projektliste">
                        <img src="<?php echo htmlspecialchars($helpAsset('help-projekt-uebersicht.svg')); ?>" alt="Projektübersicht">
                    </div>
                </section>

                <section id="angebote">
                    <h2>3) Angebote erstellen</h2>
                    <ol>
                        <li>Navigation: <strong>Angebote</strong> klicken.</li>
                        <li>Auf <strong>+ Neues Angebot</strong> klicken oder Anfrage aus dem <strong>Pool-Konfigurator</strong> prüfen.</li>
                        <li>Kunde, Projekt, Gültigkeit, Titel und Positionen erfassen.</li>
                        <li>Rabatt, MwSt. und Zahlungsbedingung setzen.</li>
                        <li>Status: <strong>Entwurf</strong>, <strong>Versendet</strong> oder nach Online-Anzahlung <strong>Angenommen</strong>.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Angebotsformular mit Positionen</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-angebote-liste.svg')); ?>" alt="Angebotsliste">
                        <img src="<?php echo htmlspecialchars($helpAsset('help-angebot-formular.svg')); ?>" alt="Angebot Formular">
                    </div>
                </section>

                <section id="auftraege">
                    <h2>4) Aufträge erstellen</h2>
                    <ol>
                        <li>Navigation: <strong>Aufträge</strong> klicken.</li>
                        <li>Manuell anlegen oder aus angenommenem Angebot übernehmen.</li>
                        <li>Bei <strong>Online-Anzahlung (Mollie)</strong> wird der Auftrag automatisch mit Gesamtsumme erstellt.</li>
                        <li>Im Feld <strong>Bemerkungen</strong> erscheint bei Online-Bestellungen der rechtliche Auftragshinweis (siehe Abschnitt 14).</li>
                        <li>Status: bestätigt → in Bearbeitung → abgeschlossen.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Auftragsübersicht &amp; Bemerkungen</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-auftraege-liste.svg')); ?>" alt="Auftragsliste">
                        <img src="<?php echo htmlspecialchars($helpAsset('help-auftrag-formular.svg')); ?>" alt="Auftrag Formular">
                    </div>
                </section>

                <section id="rechnungen">
                    <h2>5) Rechnungen erstellen</h2>
                    <ol>
                        <li>Navigation: <strong>Rechnungen</strong> öffnen.</li>
                        <li><strong>+ Neue Rechnung</strong> oder aus Auftrag erzeugen.</li>
                        <li>Bei Mollie-Anzahlung: <strong>Anzahlungsrechnung</strong> wird automatisch erstellt und als bezahlt gebucht.</li>
                        <li>Entwurf speichern → beim Versand echte Rechnungsnummer.</li>
                        <li>Zahlungen über das Geldsymbol erfassen.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Rechnung &amp; Anzahlungsrechnung</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-rechnungen-liste.svg')); ?>" alt="Rechnungsliste">
                        <img src="<?php echo htmlspecialchars($helpAsset('help-rechnung-formular.svg')); ?>" alt="Rechnung Formular">
                    </div>
                </section>

                <section id="teil-schluss">
                    <h2>6) Teilrechnungen &amp; Schlussrechnungen</h2>
                    <h4>Teilrechnung</h4>
                    <ol>
                        <li>Auftrag öffnen → Rechnung erstellen → Typ <strong>Teilrechnung</strong>.</li>
                        <li>Teilbetrag oder Prozent festlegen, als Entwurf speichern, dann versenden.</li>
                    </ol>
                    <h4>Schlussrechnung</h4>
                    <ol>
                        <li>Typ <strong>Schlussrechnung</strong> — bestehende Teil-/Anzahlungsrechnungen werden abgezogen.</li>
                        <li>Restbetrag prüfen, versenden, Zahlung verbuchen.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Teil- &amp; Schlussrechnung aus Auftrag</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-auftrag-formular.svg')); ?>" alt="Auftrag als Basis">
                        <img src="<?php echo htmlspecialchars($helpAsset('help-rechnung-formular.svg')); ?>" alt="Rechnungsformular">
                    </div>
                </section>

                <section id="gutschriften">
                    <h2>7) Gutschriften erstellen</h2>
                    <ol>
                        <li>Bei der Rechnung Gutschrift anlegen, Grund und Betrag eingeben.</li>
                        <li>Speichern, PDF exportieren, in der Gutschriftenliste prüfen.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Gutschrift zu Rechnung</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-gutschriften.svg')); ?>" alt="Gutschriften Übersicht">
                    </div>
                </section>

                <section id="loeschen">
                    <h2>8) Löschen / Papierkorb</h2>
                    <ol>
                        <li>Datensatz löschen → landet im Papierkorb.</li>
                        <li><strong>Verwaltung → Papierkorb</strong>: wiederherstellen oder endgültig löschen.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Papierkorb</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-papierkorb.svg')); ?>" alt="Papierkorb Übersicht">
                    </div>
                </section>

                <section id="artikel">
                    <h2>9) Artikelanlage / Lager</h2>
                    <ol>
                        <li><strong>Lager / Artikel</strong> → <strong>+ Neuer Artikel</strong>.</li>
                        <li>Preise, Bestand, Mindestbestand und Lieferant pflegen.</li>
                        <li>Schnellbuchung <strong>-1 / +1 / +10</strong> in der Liste.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Lagerbestand</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-artikel-liste.svg')); ?>" alt="Artikelübersicht">
                        <img src="<?php echo htmlspecialchars($helpAsset('help-artikel-formular.svg')); ?>" alt="Artikel Formular">
                    </div>
                </section>

                <section id="lieferanten">
                    <h2>10) Lieferantenanlage</h2>
                    <ol>
                        <li><strong>Lieferanten</strong> → <strong>+ Neuer Lieferant</strong> → Stammdaten speichern.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Lieferantenformular</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-lieferanten-liste.svg')); ?>" alt="Lieferanten Übersicht">
                        <img src="<?php echo htmlspecialchars($helpAsset('help-lieferant-formular.svg')); ?>" alt="Lieferanten Formular">
                    </div>
                </section>

                <section id="bestellungen">
                    <h2>11) Artikelbestellung / Einkauf</h2>
                    <ol>
                        <li><strong>Bestellungen</strong> → Vorschläge oder manuelle Bestellung.</li>
                        <li>Lieferant, Positionen, Status und Wareneingang buchen.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Bestellung</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-bestellungen-liste.svg')); ?>" alt="Bestellübersicht">
                        <img src="<?php echo htmlspecialchars($helpAsset('help-bestellung-formular.svg')); ?>" alt="Bestellung Formular">
                    </div>
                </section>

                <section id="wartung">
                    <h2>12) Wartungsmanagement</h2>
                    <ol>
                        <li>Menü <strong>Wartung</strong> — roter Zähler bei fälligen Erinnerungen.</li>
                        <li>Anlagen erfassen, Erinnerungen per E-Mail oder Anruf abarbeiten.</li>
                        <li>E-Mail-Vorlagen pro Gerätetyp pflegen.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Wartungsmanagement</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-wartung.svg')); ?>" alt="Wartungsmanagement Übersicht">
                    </div>
                </section>

                <section id="dashboard-hilfe">
                    <h2>13) Dashboard &amp; Verknüpfungen</h2>
                    <ol>
                        <li>Mini-Karten und Status-Balken verlinken auf gefilterte Listen.</li>
                        <li>Wartungs-Widget: Kacheln und fällige Erinnerungen.</li>
                        <li>Widgets per <strong>☰</strong> verschieben — Reihenfolge wird gespeichert.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Dashboard</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-dashboard.svg')); ?>" alt="Dashboard Übersicht">
                    </div>
                </section>

                <section id="poolshop">
                    <h2>14) Pool-Konfigurator &amp; Online-Anzahlung (Mollie)</h2>
                    <p class="hint" style="margin-top:0;">Website → <strong>Pool-Konfigurator</strong> im CRM. Kunden konfigurieren online; optional Anzahlung per Mollie.</p>

                    <h4>Einrichtung im CRM</h4>
                    <ol>
                        <li>Navigation: <strong>Website → Pool-Konfigurator</strong>.</li>
                        <li>Bereiche, Artikel und Preise pflegen.</li>
                        <li>Block <strong>Online-Zahlung (Mollie)</strong>: API-Key (<code>test_…</code> oder <code>live_…</code>), aktivieren, speichern.</li>
                        <li>Empfohlen: Modus <strong>Fester Betrag</strong> (z. B. 500 €) und <strong>Maximalbetrag online</strong> (z. B. 2.500 €).</li>
                        <li>Webhook-URL in Mollie hinterlegen: <code>…/api/shop/mollie_webhook.php</code></li>
                        <li>SMTP unter <strong>Verwaltung → E-Mail</strong> konfigurieren (für automatischen PDF-Versand).</li>
                    </ol>

                    <h4>Ablauf für den Kunden</h4>
                    <ol>
                        <li>Poolshop öffnen → Bereich wählen → Pool konfigurieren.</li>
                        <li>Kontaktdaten eingeben → optional <strong>Anzahlung online per Mollie</strong>.</li>
                        <li><strong>Anfrage senden &amp; Anzahlung zahlen</strong> → Weiterleitung zu Mollie.</li>
                        <li>Nach erfolgreicher Zahlung: Rückleitung zu <code>payment-return.html</code>.</li>
                    </ol>

                    <h4>Automatik nach Zahlung (CRM)</h4>
                    <ol>
                        <li><strong>Angebot</strong> → Status „Angenommen“.</li>
                        <li><strong>Auftrag</strong> → Gesamtsumme, mit Auftragshinweis in den Bemerkungen (§ 864 ff. ABGB, Anzahlung § 1070 ABGB, Verbraucherhinweis FAGG).</li>
                        <li><strong>Anzahlungsrechnung</strong> → Anzahlungsbetrag, als bezahlt (Mollie) gebucht.</li>
                        <li><strong>E-Mail</strong> an den Kunden mit drei PDF-Anhängen (Angebot, Auftrag, Anzahlungsrechnung).</li>
                    </ol>

                    <h4>Testzahlung</h4>
                    <ul>
                        <li>Test-API-Key und Modus „Fester Betrag“ verwenden.</li>
                        <li>Visa-Testkarte: <code>4543 4740 0224 9996</code>, Ablauf/CVC beliebig.</li>
                        <li>Weitere Testkarten und Magic Amounts: siehe aufklappbare Anleitung in den Mollie-Einstellungen.</li>
                    </ul>

                    <div class="shot">
                        <strong>Screenshot: Mollie-Einstellungen im CRM</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-poolshop-admin.svg')); ?>" alt="Mollie Einstellungen Pool-Konfigurator">
                    </div>
                    <div class="shot">
                        <strong>Screenshot: Poolshop — Anzahlung wählen</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-poolshop-konfigurator.svg')); ?>" alt="Pool-Konfigurator Frontend">
                    </div>
                    <div class="shot">
                        <strong>Screenshot: Mollie Checkout (Testmodus)</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-poolshop-zahlung.svg')); ?>" alt="Mollie Checkout">
                    </div>
                    <div class="shot">
                        <strong>Screenshot: Automatische Belege nach Zahlung</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-poolshop-fulfillment.svg')); ?>" alt="Automatik Angebot Auftrag Rechnung">
                    </div>
                </section>

                <section id="tipps">
                    <h2>15) Tipps &amp; Best Practices</h2>
                    <ol>
                        <li>Statusprozesse sauber nutzen: Entwurf → Versendet → Bezahlt/Abgeschlossen.</li>
                        <li>Stammdaten zuerst: Kunden, Projekte, Artikel, Lieferanten.</li>
                        <li>Poolshop: Festbetrag-Anzahlung statt Prozent bei hohen Pool-Summen (Mollie-Limits).</li>
                        <li>SMTP testen (Verwaltung → E-Mail) bevor Online-Zahlungen live gehen.</li>
                        <li>Wartungserinnerungen im Dashboard und am Menü-Badge im Blick behalten.</li>
                        <li>Bei fehlendem E-Mail-Versand nach Mollie: Tabelle <code>pool_shop_mollie_payments</code>, Spalte <code>fulfillment_error</code> prüfen.</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Dashboard / Statusüberblick</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-dashboard.svg')); ?>" alt="Dashboard Übersicht">
                    </div>
                </section>
            </div>
        </div>
    </main>
</body>
</html>
