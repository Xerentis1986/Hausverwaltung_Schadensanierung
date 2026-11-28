<?php
/**
 * Hilfe / Benutzerhandbuch
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/help_auto.php';
require_once __DIR__ . '/../../includes/version.php';

initDatabase();
Auth::requireLogin();

$helpAsset = static function (string $name): string {
    return '../../assets/help/' . $name;
};
$helpTippsNum = help_tipps_section_number();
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
        .manual-content h5 {
            margin: 14px 0 6px;
            font-size: 0.94rem;
            font-weight: 600;
            color: #374151;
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
        .manual-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.92rem;
            margin: 10px 0 14px;
        }
        .manual-table th,
        .manual-table td {
            border: 1px solid #e5e7eb;
            padding: 8px 10px;
            text-align: left;
            vertical-align: top;
        }
        .manual-table th {
            background: #f8fafc;
            font-weight: 600;
        }
        .manual-flow {
            background: #f8fafc;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 12px 14px;
            margin: 10px 0 14px;
            font-size: 0.92rem;
            line-height: 1.55;
        }
        .manual-nav-sub {
            padding-left: 18px !important;
            font-size: 0.86rem !important;
            color: #4b5563 !important;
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
                <p class="hint" style="margin:4px 0 0;">Schritt-für-Schritt-Anleitungen mit Screenshots — Stand Version <?php echo htmlspecialchars(CRM_RELEASE_VERSION); ?> (E-Mail, Kasse, Pool-Konfigurator, Mollie &amp; HelloCash).</p>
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
                <a href="#pos">15. Registrierkasse (HelloCash)</a>
                <a href="#pos-grundlagen" class="manual-nav-sub">15a. Funktionsweise</a>
                <a href="#pos-poolbau" class="manual-nav-sub">15b. Praxis Poolbau</a>
                <a href="#betrieb">16. Betrieb, Verfügbarkeit, Wiederherstellung</a>
                <?php foreach (help_auto_nav_items() as $navItem): ?>
                <a href="<?php echo htmlspecialchars($navItem['href']); ?>"><?php echo htmlspecialchars($navItem['label']); ?></a>
                <?php endforeach; ?>
                <a href="#tipps"><?php echo (int) $helpTippsNum; ?>. Tipps &amp; Best Practices</a>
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
                    <?php echo help_section_update_callout('angebote'); ?>
                    <ol>
                        <li>Navigation: <strong>Angebote</strong> klicken.</li>
                        <li>Auf <strong>+ Neues Angebot</strong> klicken oder Anfrage aus dem <strong>Pool-Konfigurator</strong> prüfen.</li>
                        <li>Kunde, Projekt, Gültigkeit, Titel und Positionen erfassen.</li>
                        <li>Rabatt, MwSt. und Zahlungsbedingung setzen.</li>
                        <li>Status: <strong>Entwurf</strong>, <strong>Versendet</strong> oder nach Online-Anzahlung <strong>Angenommen</strong>.</li>
                        <li>Aktionen → <strong>PDF</strong>: bei Entwürfen Abfrage, ob als versendet markiert werden soll.</li>
                        <li>Aktionen → <strong>Versenden</strong>: Beleg per E-Mail mit PDF-Anhang (E-Mail-Modul).</li>
                    </ol>
                    <div class="shot">
                        <strong>Screenshot: Angebotsformular mit Positionen</strong>
                        <img src="<?php echo htmlspecialchars($helpAsset('help-angebote-liste.svg')); ?>" alt="Angebotsliste">
                        <img src="<?php echo htmlspecialchars($helpAsset('help-angebot-formular.svg')); ?>" alt="Angebot Formular">
                    </div>
                </section>

                <section id="auftraege">
                    <h2>4) Aufträge erstellen</h2>
                    <?php echo help_section_update_callout('auftraege'); ?>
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
                    <?php echo help_section_update_callout('rechnungen'); ?>
                    <ol>
                        <li>Navigation: <strong>Rechnungen</strong> öffnen.</li>
                        <li><strong>+ Neue Rechnung</strong> oder aus Auftrag erzeugen.</li>
                        <li>Bei Mollie-Anzahlung: <strong>Anzahlungsrechnung</strong> wird automatisch erstellt und als bezahlt gebucht.</li>
                        <li>Entwurf speichern → beim Versand echte Rechnungsnummer.</li>
                        <li><strong>PDF</strong>: optional als versendet markieren und finale Nummer vergeben.</li>
                        <li><strong>Versenden</strong>: Rechnung direkt per E-Mail (siehe Abschnitt 17).</li>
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
                    <?php echo help_section_update_callout('artikel'); ?>
                    <ol>
                        <li><strong>Lager / Artikel</strong> → <strong>+ Neuer Artikel</strong>.</li>
                        <li>Preise, Bestand, Mindestbestand und Lieferant pflegen.</li>
                        <li>Schnellbuchung <strong>-1 / +1 / +10</strong> in der Liste.</li>
                        <li>In Ansicht/Bearbeitung: <strong>Etikett drucken</strong> für Artikeletiketten.</li>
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

                <section id="pos">
                    <h2>15) Registrierkasse (HelloCash)</h2>
                    <?php echo help_section_update_callout('pos'); ?>
                    <p class="hint" style="margin-top:0;">
                        Die Registrierkasse ist ein Zusatzmodul (<strong>MasterDeskPro-POS</strong>, 699&nbsp;€ einmalig oder 14-Tage-Test).
                        Erreichbar über die Hauptnavigation <strong>Kasse</strong> bzw. direkt unter
                        <code>modules/pos/register.php</code>.
                    </p>

                    <h4>15.1 Lizenz &amp; Testzeitraum</h4>
                    <ol>
                        <li>Zuerst muss die <strong>Hauptlizenz</strong> von MasterDesk Pro aktiv sein.</li>
                        <li>Das POS-Modul benötigt eine separate Lizenz oder einen einmaligen <strong>14-Tage-Test</strong> pro Installation.</li>
                        <li>Test starten: POS-Lizenzseite oder <strong>Einstellungen → Lizenzen → Registrierkasse</strong>.</li>
                        <li>Nach Ablauf des Tests ist eine Kauflizenz erforderlich — Anfrage an CodeKreativ (<a href="mailto:office@codekreativ.at">office@codekreativ.at</a>).</li>
                    </ol>

                    <h4 id="pos-grundlagen">15.2 Was ist HelloCash &amp; wie funktioniert die Anbindung?</h4>
                    <p>
                        HelloCash ist eine <strong>cloudbasierte Registrierkasse</strong> (RKSV-konform in Österreich).
                        MasterDesk Pro ist die <strong>Oberfläche und der Artikel-/Kundenstamm</strong> — beim Bezahlen
                        sendet MasterDesk den Bon an HelloCash. Dort wird er <strong>fiskalisch signiert</strong> und gespeichert.
                    </p>
                    <div class="manual-flow">
                        <strong>Ablauf technisch:</strong><br>
                        MasterDesk (Artikel, Kunde, Warenkorb) → Kasse <code>register.php</code>
                        → HelloCash API <code>POST /invoices</code> → RKSV-Beleg + PDF in HelloCash
                        → Kopie in MasterDesk (<code>pos_receipts</code>)
                    </div>
                    <table class="manual-table">
                        <thead>
                            <tr><th>Funktion</th><th>MasterDesk</th><th>HelloCash</th></tr>
                        </thead>
                        <tbody>
                            <tr><td>Artikelstamm</td><td>✅ CRM Artikel</td><td>Kopie per Sync</td></tr>
                            <tr><td>Kunden</td><td>✅ CRM Kunden</td><td>optional am Bon</td></tr>
                            <tr><td>Kassen-Oberfläche</td><td>✅</td><td>—</td></tr>
                            <tr><td>RKSV-Signatur / Rechtsgültigkeit</td><td>—</td><td>✅</td></tr>
                            <tr><td>Beleg-PDF (Original)</td><td>Nachdruck via API</td><td>✅</td></tr>
                            <tr><td>B2B-Rechnungen (offen, Zahlungsziel)</td><td>✅ CRM Rechnungen</td><td>❌ (Sofortzahlung)</td></tr>
                            <tr><td>Gutscheine</td><td>✅ eigene Verwaltung</td><td>als Minus-Position am Bon</td></tr>
                            <tr><td>Kassabuch-API</td><td>Belege lokal</td><td>❌ kein API-Endpunkt</td></tr>
                        </tbody>
                    </table>
                    <p class="hint" style="margin-top:0;">
                        <strong>Wichtig:</strong> CRM-Rechnungen (Versand, offen, überfällig) und POS-Kassenbelege sind
                        <em>zwei getrennte Welten</em>. An der Kasse wird sofort kassiert; offene Rechnungen sind klassische B2B-Forderungen.
                    </p>

                    <h4>15.3 HelloCash einrichten</h4>
                    <ol>
                        <li>HelloCash-Konto anlegen und API-Token im HelloCash-Backend erzeugen.</li>
                        <li>In der Kasse: Sidebar <strong>Einstellungen</strong> oder <strong>Verwaltung → Einstellungen → HelloCash / Kasse</strong>.</li>
                        <li><strong>API-Token (Bearer)</strong>, <strong>Kassier-ID</strong> und optional <strong>Register-ID</strong> eintragen.</li>
                        <li><strong>Testmodus</strong> aktivieren, solange Sie testen — Belege werden dann als Test markiert.</li>
                        <li>Mit <strong>Verbindung testen</strong> prüfen, ob Token und Kassier stimmen.</li>
                        <li>Artikel unter <strong>POS → Artikel</strong> pflegen und per <strong>Synchronisation</strong> nach HelloCash übertragen.</li>
                    </ol>

                    <div class="manual-callout" style="margin-top:10px;">
                        <strong>Wichtig:</strong> HelloCash stellt kein Kassabuch über die REST-API bereit.
                        Das Kassabuch in MasterDesk zeigt deshalb Ihre lokal gespeicherten Kassenbelege.
                        Belege können zusätzlich über <strong>Kassabuch → Belege importieren</strong> von HelloCash geholt werden.
                    </div>

                    <h4>15.4 Kassen-Oberfläche (Sidebar-Menü)</h4>
                    <p>Nach dem Öffnen der Kasse erscheint links das HelloCash-Menü:</p>
                    <ul>
                        <li><strong>Rechnung erstellen</strong> — Kassen-Checkout (Hauptbildschirm)</li>
                        <li><strong>Rechnungen verwalten</strong> — Tagesbelege, Storno, PDF-Nachdruck</li>
                        <li><strong>Kassabuch</strong> — Kassenbelege &amp; CRM-Kassabuch im Zeitraum</li>
                        <li><strong>Offene Rechnungen</strong> — CRM-Forderungen (B2B, nicht POS-Sofortzahlung)</li>
                        <li><strong>Artikel / Dienstleistungen</strong> — Stammdaten (Dienstleistung = Artikel mit Flag „kein Lager“)</li>
                        <li><strong>Gutscheinverwaltung</strong> — Gutscheine anlegen und verwalten</li>
                        <li><strong>Auswertungen</strong> — POS-Umsatz, Zahlungsarten, Top-Artikel</li>
                        <li><strong>Einstellungen</strong> — HelloCash-API, Kassier, Testmodus</li>
                        <li><strong>Kartenzahlung neu</strong> — Kasse mit vorausgewählter Zahlungsart Karte</li>
                        <li><strong>Eingangsrechnungen / Mitarbeiter / Kunden</strong> — Verknüpfung zu CRM-Modulen</li>
                    </ul>
                    <p>In der Fußzeile der Sidebar: <strong>Synchronisation</strong>, <strong>Beleg-Layout</strong>, Rückkehr zu MasterDesk Pro.</p>

                    <h4>15.5 Bon erstellen (Checkout)</h4>
                    <ol>
                        <li>Rechts im Artikelraster Artikel antippen oder per <strong>Barcode</strong> scannen.</li>
                        <li>Mitte: Warenkorb — Menge mit <strong>− / +</strong> anpassen, Positionen mit × entfernen.</li>
                        <li>Optional <strong>Kunde wählen</strong> (CRM-Kundenstamm).</li>
                        <li><strong>Rabatt</strong> — prozentualer Rabatt auf den gesamten Bon.</li>
                        <li>Optional <strong>Gutschein</strong> — Code eingeben und einlösen (siehe 15.6).</li>
                        <li><strong>Zahlungsart</strong> wählen (Bar, Karte — aus HelloCash geladen).</li>
                        <li><strong>BEZAHLEN</strong> — Beleg wird an HelloCash übermittelt (RKSV-konform).</li>
                        <li>Bei Erfolg: PDF-Link zum Bon; Beleg erscheint unter <strong>Rechnungen verwalten</strong>.</li>
                    </ol>

                    <h4>15.6 Gutscheine (Teil-Einlösung)</h4>
                    <ol>
                        <li>Gutscheine anlegen unter <strong>POS → Gutscheinverwaltung</strong> (Code, Betrag, optional Gültigkeit).</li>
                        <li>An der Kasse: Button <strong>Gutschein</strong> → Code eingeben → <strong>Einlösen</strong>.</li>
                        <li>Reicht das Guthaben <em>nicht</em> für den gesamten Bon, wird der verfügbare Betrag vom Gutschein abgezogen.</li>
                        <li>Der <strong>Restbetrag</strong> wird in der Summe angezeigt und normal per <strong>Bar oder Karte</strong> bezahlt.</li>
                        <li>Beispiel: Bon 150&nbsp;€, Gutschein 100&nbsp;€ → 100&nbsp;€ Gutschein + 50&nbsp;€ Bar/Karte.</li>
                    </ol>

                    <h4>15.7 Belege stornieren &amp; synchronisieren</h4>
                    <ol>
                        <li><strong>Rechnungen verwalten</strong> → Beleg wählen → <strong>Storno</strong> (HelloCash-Storno).</li>
                        <li><strong>Synchronisation</strong>: Artikel → HelloCash pushen; Belege ← HelloCash importieren.</li>
                        <li>Bei Verbindungsproblemen: Offline-Warteschlange unter Rechnungen verwalten abarbeiten.</li>
                        <li>Beleg-Layout (80&nbsp;mm) unter <strong>Beleg-Layout</strong> für Nachdruck/Vorschau anpassen.</li>
                    </ol>

                    <h4>15.8 Kassensitzung &amp; Kassabuch</h4>
                    <ol>
                        <li>Unter <strong>Rechnungen verwalten</strong>: Kassensitzung öffnen (Anfangsbestand) und Tagesabschluss.</li>
                        <li><strong>Kassabuch</strong>: Übersicht Einnahmen, Stornos, Netto — gefiltert nach Zeitraum.</li>
                        <li>Separates CRM-Kassabuch weiterhin unter <strong>Finanzen → Kassabuch</strong> in der Hauptnavigation.</li>
                    </ol>

                    <h4>15.9 Auswertungen</h4>
                    <ol>
                        <li><strong>POS → Auswertungen</strong>: Umsatz nach Zeitraum, Zahlungsarten, Tageswerte, Top-Artikel.</li>
                        <li>Erweiterte ERP-Auswertungen: <strong>Finanzen → Auswertungen</strong> in MasterDesk Pro.</li>
                    </ol>

                    <h4 id="pos-poolbau">15.10 Praxisablauf für Poolbauer</h4>
                    <p>
                        Als Poolbauer habt ihr <strong>zwei Umsatzwelten</strong>, die im System sauber getrennt sind.
                        Großprojekte und wiederkehrende Verträge laufen über das CRM; Sofortverkäufe über die HelloCash-Kasse.
                    </p>
                    <table class="manual-table">
                        <thead>
                            <tr><th>Art</th><th>Typisches Beispiel</th><th>Tool in MasterDesk</th></tr>
                        </thead>
                        <tbody>
                            <tr><td><strong>Großprojekt</strong></td><td>Pool-Komplettanlage, Umbau, Angebot mit Anzahlung</td><td>CRM: Angebot → Auftrag → Rechnung</td></tr>
                            <tr><td><strong>Sofortverkauf</strong></td><td>Chemie, Zubehör, Ersatzteile, kleine Serviceleistung vor Ort</td><td><strong>Kasse (HelloCash)</strong></td></tr>
                            <tr><td><strong>Wiederkehrend</strong></td><td>Pool-Wartung, Winterdienst, Wasseranalyse</td><td>Wartungsmodul + ggf. Rechnung oder Kasse</td></tr>
                        </tbody>
                    </table>

                    <h5>Neuer Interessent → Pool-Projekt</h5>
                    <p><strong>Weg A: Online (Pool-Konfigurator + Mollie)</strong> — typisch für Neukunden, die zu Hause planen:</p>
                    <div class="manual-flow">
                        Website Pool-Konfigurator<br>
                        → Kunde konfiguriert Pool<br>
                        → optional Anzahlung online (Mollie)<br>
                        → automatisch im CRM:<br>
                        &nbsp;&nbsp;&nbsp;&nbsp;Angebot (angenommen), Auftrag (mit rechtlichem Hinweis), Anzahlungsrechnung (bezahlt), E-Mail mit PDFs
                    </div>
                    <p><strong>Büro:</strong> Anfrage unter <strong>Website → Pool-Konfigurator</strong> prüfen; Kunde und Projekt kontrollieren (Adresse = Baustelle); Auftrag in <strong>Projekte / Aufträge</strong> weiterbearbeiten; Restzahlung später per <strong>Teil- und Schlussrechnung</strong> (CRM, nicht Kasse).</p>

                    <p><strong>Weg B: Vor-Ort-Beratung / Showroom</strong> — typisch für persönliche Beratung:</p>
                    <div class="manual-flow">
                        Kunde anlegen (CRM) → Projekt anlegen (Adresse = Poolstandort) → Angebot erstellen
                        → Angebot versenden → bei Annahme: Auftrag → Anzahlung: Rechnung oder Mollie-Link
                        → Schlussrechnung nach Fertigstellung
                    </div>
                    <p class="hint" style="margin-top:0;">
                        <strong>Tipp:</strong> Große Positionen (Poolwanne, Folie, Pumpe) als <strong>Artikel</strong> im Stammdatum.
                        Einbau, Erdarbeiten, Anschluss als <strong>Dienstleistung</strong> (Artikel mit „Dienstleistung / kein Lager“).
                    </p>

                    <h5>Projekt abwickeln (Einbau)</h5>
                    <table class="manual-table">
                        <thead>
                            <tr><th>Phase</th><th>Was im System</th></tr>
                        </thead>
                        <tbody>
                            <tr><td>Auftragserteilung</td><td><strong>Auftrag</strong> mit allen Positionen, verknüpft mit <strong>Projekt</strong></td></tr>
                            <tr><td>Anzahlung erhalten</td><td><strong>Anzahlungsrechnung</strong> (automatisch bei Mollie oder manuell)</td></tr>
                            <tr><td>Material reservieren</td><td><strong>Artikel</strong> / Bestellungen an Lieferanten</td></tr>
                            <tr><td>Montage planen</td><td><strong>Projekt</strong> → Einsätze / Field App für Monteure</td></tr>
                            <tr><td>Teilleistung abrechnen</td><td><strong>Teilrechnung</strong> aus Auftrag (z.&nbsp;B. nach Rohbau)</td></tr>
                            <tr><td>Fertigstellung</td><td><strong>Schlussrechnung</strong> (zieht Anzahlungen ab)</td></tr>
                            <tr><td>Übergabe</td><td>Wartungsanlage im Modul <strong>Pool-Wartung</strong> anlegen</td></tr>
                        </tbody>
                    </table>
                    <p>Monteure nutzen die <strong>Field App</strong> für Einsätze und Zeiterfassung — getrennt von der Kasse.</p>

                    <h5>Showroom / Lager-Verkauf (HelloCash-Kasse)</h5>
                    <p><strong>Wann an die Kasse?</strong> Immer wenn der Kunde <strong>sofort zahlt</strong> und einen <strong>Kassenbeleg (RKSV)</strong> braucht:</p>
                    <ul>
                        <li>Chlor, pH-Minus, Flockungsmittel, Teststreifen</li>
                        <li>Skimmer, Bürsten, Ersatzdichtungen</li>
                        <li>Kleine Technik (LED, Düsen, …) aus dem Regal</li>
                        <li>Kurzservice vor Ort: „Wasserprobe + Nachfüllung“ gegen Bar/Karte</li>
                    </ul>
                    <p><strong>Tagesablauf Kasse:</strong></p>
                    <ol>
                        <li><strong>Morgens:</strong> Kassensitzung öffnen (Wechselgeld); ggf. Synchronisation neuer Artikel</li>
                        <li><strong>Verkauf:</strong> Artikel wählen → optional Kunde → Gutschein/Rabatt → Bar/Karte → BEZAHLEN → Bon</li>
                        <li><strong>Abends:</strong> Tagesabschluss, Auswertungen (Bar vs. Karte), Kassabuch prüfen</li>
                    </ol>
                    <div class="manual-callout">
                        <strong>Nicht an die Kasse:</strong> Pool-Komplettanlage mit Anzahlung und Schlussrechnung — das bleibt im <strong>CRM-Rechnungswesen</strong>.
                    </div>

                    <h5>Pool-Wartung (wiederkehrend)</h5>
                    <div class="manual-flow">
                        Kunde + Projekt/Poolstandort → Pool/Anlage im Wartungsmodul anlegen
                        → Wartungsintervall (z.&nbsp;B. saisonal) → Erinnerungen im Dashboard
                        → Monteur führt Wartung durch → Protokoll (Wasserwerte, …)
                        → Abrechnung: Jahrespauschale = CRM-Rechnung; Einzelwartung vor Ort, sofort bezahlt = Kasse
                    </div>
                    <p>
                        Dienstleistungen wie „Frühjahrscheck“, „Winterfest machen“, „Wasseranalyse“ als Artikel mit Flag
                        <strong>Dienstleistung</strong> — in der Kasse unter <em>Dienstleistungen</em> sichtbar.
                    </p>

                    <h5>Rollen im Betrieb</h5>
                    <table class="manual-table">
                        <thead>
                            <tr><th>Rolle</th><th>Hauptaufgaben</th><th>Module</th></tr>
                        </thead>
                        <tbody>
                            <tr><td><strong>Büro / Verkauf</strong></td><td>Angebote, Aufträge, Rechnungen, Mollie</td><td>CRM, Pool-Konfigurator</td></tr>
                            <tr><td><strong>Kasse / Shop</strong></td><td>Chemie, Zubehör, Sofortverkauf</td><td>HelloCash-Kasse</td></tr>
                            <tr><td><strong>Monteur</strong></td><td>Einbau, Wartung vor Ort</td><td>Field App, Wartungsprotokolle</td></tr>
                            <tr><td><strong>Chef / Buchhaltung</strong></td><td>Auswertungen, offene Posten</td><td>Auswertungen, offene Rechnungen</td></tr>
                        </tbody>
                    </table>

                    <h5>Typische Szenarien aus dem Poolbau-Alltag</h5>
                    <p><strong>Szenario 1 — Familie bestellt Pool online mit 500&nbsp;€ Anzahlung:</strong></p>
                    <ol>
                        <li>Mollie-Zahlung → CRM legt Angebot, Auftrag, Anzahlungsrechnung an</li>
                        <li>Büro ruft an, vereinbart Besichtigung; Projekt mit Baustellenadresse pflegen</li>
                        <li>Rest über Schlussrechnung nach Fertigstellung; nach Übergabe Pool in <strong>Pool-Wartung</strong> aufnehmen</li>
                    </ol>
                    <p class="hint" style="margin-top:0;">→ <strong>Keine Kasse</strong>, alles CRM.</p>

                    <p><strong>Szenario 2 — Stammkunde kauft im Shop Chemie für 85&nbsp;€:</strong></p>
                    <ol>
                        <li>Kasse → Artikel in den Warenkorb → optional Kunde → Karte → BEZAHLEN</li>
                        <li>HelloCash erstellt RKSV-Beleg, Lager −1</li>
                    </ol>
                    <p class="hint" style="margin-top:0;">→ <strong>Keine CRM-Rechnung</strong>, nur Kassenbeleg.</p>

                    <p><strong>Szenario 3 — Wartungstermin, 120&nbsp;€, Kunde zahlt bar:</strong></p>
                    <ol>
                        <li>Monteur erledigt Wartung → Wartungsprotokoll</li>
                        <li>Im Büro oder mobil: Kasse → Dienstleistung „Pool-Wartung“ → Bar bezahlen → Beleg</li>
                    </ol>
                    <p class="hint" style="margin-top:0;">Alternativ: CRM-Rechnung mit Zahlungsziel — nur wenn der Kunde <em>nicht sofort</em> zahlt.</p>

                    <p><strong>Szenario 4 — Gutschein 100&nbsp;€, Einkauf 150&nbsp;€:</strong></p>
                    <ol>
                        <li>Kasse → Gutscheincode einlösen → 100&nbsp;€ verrechnet</li>
                        <li>Rest 50&nbsp;€ bar oder Karte → ein HelloCash-Beleg über alles</li>
                    </ol>
                    <p class="hint" style="margin-top:0;">Gutschein vorher unter <strong>Gutscheinverwaltung</strong> anlegen (z.&nbsp;B. Weihnachtsgeschenk).</p>

                    <h5>Artikel-Stammdaten (Empfehlung)</h5>
                    <table class="manual-table">
                        <thead>
                            <tr><th>Kategorie</th><th>Lager?</th><th>Verkauf über</th></tr>
                        </thead>
                        <tbody>
                            <tr><td>Pool-Chemie, Zubehör</td><td>Ja</td><td><strong>Kasse</strong> (+ Lagerbuchung)</td></tr>
                            <tr><td>Technik (Pumpe, Filter)</td><td>Ja</td><td>Kasse oder Auftrag/Rechnung</td></tr>
                            <tr><td>Einbau, Erdarbeiten, Anschluss</td><td>Nein (Dienstleistung)</td><td>Angebot/Auftrag oder Kasse</td></tr>
                            <tr><td>Komplett-Pool Paket</td><td>Nein / Sammelposition</td><td>Angebot → Auftrag</td></tr>
                            <tr><td>Wartungspauschale</td><td>Nein</td><td>Rechnung (Jahresvertrag)</td></tr>
                        </tbody>
                    </table>
                    <p>Neue Shop-Artikel: CRM <strong>Artikel</strong> anlegen → <strong>Sync</strong> nach HelloCash → in der Kasse verfügbar.</p>

                    <h5>Test vs. Live (Saisonstart)</h5>
                    <p>Vor Saisonstart prüfen:</p>
                    <ul>
                        <li>HelloCash <strong>Testmodus aus</strong> (MasterDesk und HelloCash)</li>
                        <li>POS-Lizenz aktiv (kein abgelaufener Test)</li>
                        <li>Artikel syncen (Saison-Sortiment, aktuelle Preise)</li>
                        <li>Kassier / Mitarbeiter in HelloCash prüfen</li>
                        <li>Mollie für Online-Anzahlungen: Live-Key statt Test</li>
                    </ul>

                    <h5>Kurz-Entscheidungshilfe</h5>
                    <div class="manual-flow">
                        <strong>Kunde zahlt SOFORT am Tresen/vor Ort?</strong><br>
                        &nbsp;&nbsp;JA → HelloCash-Kasse<br>
                        &nbsp;&nbsp;NEIN → CRM-Rechnung (evtl. mit Mollie-Link)<br><br>
                        <strong>Betrag &gt; 500&nbsp;€, Projektbezug, Anzahlung?</strong><br>
                        &nbsp;&nbsp;→ Pool-Konfigurator / Angebot / Auftrag / Rechnung<br><br>
                        <strong>Wiederkehrende Wartung?</strong><br>
                        &nbsp;&nbsp;→ Pool-Wartungsmodul + Rechnung oder Kasse<br><br>
                        <strong>Nur Lagerabgang Chemie?</strong><br>
                        &nbsp;&nbsp;→ Kasse (Bestand wird automatisch reduziert)
                    </div>

                    <div class="shot">
                        <strong>Layout-Hinweis: HelloCash-Kassen-Design</strong>
                        <p>Drei Spalten wie in HelloCash: Sidebar links, Warenkorb mitte, Artikelraster rechts. Blaues Farbschema, Vollbild ohne CRM-Header.</p>
                    </div>
                </section>

                <?php help_render_auto_sections($helpAsset); ?>
                <?php help_render_changelog_section($helpAsset); ?>
                <?php include __DIR__ . '/betrieb_section.php'; ?>

                <section id="tipps">
                    <h2><?php echo (int) $helpTippsNum; ?>) Tipps &amp; Best Practices</h2>
                    <ol>
                        <li>Statusprozesse sauber nutzen: Entwurf → Versendet → Bezahlt/Abgeschlossen.</li>
                        <li>Stammdaten zuerst: Kunden, Projekte, Artikel, Lieferanten.</li>
                        <li>Poolshop: Festbetrag-Anzahlung statt Prozent bei hohen Pool-Summen (Mollie-Limits).</li>
                        <li>SMTP testen (Verwaltung → E-Mail) bevor Online-Zahlungen oder Belegversand live gehen.</li>
                        <li>Wartungserinnerungen im Dashboard und am Menü-Badge im Blick behalten.</li>
                        <li>Bei fehlendem E-Mail-Versand nach Mollie: Tabelle <code>pool_shop_mollie_payments</code>, Spalte <code>fulfillment_error</code> prüfen.</li>
                        <li><strong>E-Mail:</strong> SMTP und optional IMAP unter Verwaltung → E-Mail einrichten.</li>
                        <li><strong>POS:</strong> HelloCash-Testmodus deaktivieren, bevor live verkauft wird.</li>
                        <li><strong>POS:</strong> Artikel vor dem ersten Verkauf nach HelloCash synchronisieren.</li>
                        <li><strong>POS:</strong> Bei HelloCash-Belegproblemen Testmodus in HelloCash <em>und</em> MasterDesk prüfen.</li>
                        <li><strong>Inventur:</strong> Vor dem Abschluss offene Positionen prüfen oder „Offene als 0 setzen“; Bestandsübernahme erst nach Abschluss und mit Bestätigung.</li>
                        <li><strong>Preispflege:</strong> Immer zuerst die Vorschau prüfen; Übernahme und Rückgängig nur mit Manager-Recht. Testversion begrenzt auf die ersten 200 Artikel (niedrigste IDs).</li>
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
