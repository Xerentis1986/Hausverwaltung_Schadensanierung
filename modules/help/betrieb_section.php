<?php
/**
 * Betrieb, Verfügbarkeit, Wiederherstellung – Hilfeabschnitt.
 * Hosting bleibt beim Kunden; Infrastruktur liegt im Verantwortungsbereich des Hosters.
 */
?>
<section id="betrieb">
    <h2>Betrieb, Verfügbarkeit und Wiederherstellung</h2>
    <p>
        MasterDesk Pro wird als <strong>eigene Instanz je Kunde</strong> betrieben (eine Installation, eine Datenbank).
        Der geografische Speicherort der Daten, der physische Rechenzentrumsbetrieb sowie vertragliche
        Vereinbarungen mit dem Hostinganbieter liegen im Verantwortungsbereich des Hosters.
    </p>

    <h3>Anwendung (MasterDesk)</h3>
    <ul>
        <li><strong>Wartungsfenster der Anwendung:</strong> Administratoren und der Masteruser planen sie unter Verwaltung → Systemwartung und können alle anderen Benutzer nach Speichern abmelden.</li>
        <li><strong>Zwei-Faktor-Authentifizierung:</strong> TOTP (Authenticator) mit Backup-Codes, optional verpflichtend.</li>
        <li><strong>Datenschutz:</strong> Auskunft (ZIP), Anonymisierung, AVV-/TOM-Vorlagen unter Verwaltung → Datenschutz.</li>
        <li><strong>Datensicherung:</strong> Tägliches Vollbackup (Datenbank + Dateien), konfigurierbare Generationen, Download zur Offline-Aufbewahrung, Wiederherstellung aus ZIP.</li>
        <li><strong>Anwendungssicherheit:</strong> Sitzungen, Rollen, CSRF, HTTP-Sicherheitsheader, Anmeldebegrenzung. Eine Perimeter-Firewall bzw. WAF liegt im Verantwortungsbereich des Hosters.</li>
    </ul>

    <h3>Infrastruktur (Hoster)</h3>
    <ul>
        <li>Verfügbarkeit von Strom, Kühlung, Internetanbindung und Speichersystemen liegt im Verantwortungsbereich des Hosters.</li>
        <li>Netzwerksicherheit am Perimeter (Firewall, Intrusion Detection, optionale WAF) liegt im Verantwortungsbereich des Hosters.</li>
        <li>Zertifizierungen des Rechenzentrums (z.&nbsp;B. ISO 27001) liegen im Verantwortungsbereich des Hosters und werden von der Software nicht behauptet.</li>
        <li>Eine verbindliche Betriebszeit (SLA) der Infrastruktur ergibt sich aus dem Vertrag mit dem Hoster, nicht aus der Anwendung.</li>
    </ul>

    <h3>Wiederherstellung</h3>
    <ol>
        <li>Aktuelles ZIP-Backup herunterladen oder aus der lokalen Generationenliste wählen (Verwaltung → System-Backup).</li>
        <li>Installation auf dem Zielsystem bereitstellen (PHP/MySQL gemäß Installationsanleitung).</li>
        <li>Backup einspielen (Wiederherstellung aus ZIP). Zugangsdaten der Datenbank liegen im Verantwortungsbereich des Hosters bzw. des Betreibers der Instanz.</li>
    </ol>

    <h3>Mobile Nutzung (iOS)</h3>
    <p>
        Für Android steht die Field-App (Capacitor) zur Verfügung. Für iPhone und iPad:
        MasterDesk in <strong>Safari</strong> öffnen → unten <strong>Teilen</strong> →
        <strong>Zum Home-Bildschirm</strong>. Beim ersten Öffnen anmelden. Ohne Netz erscheint ein Offline-Hinweis;
        Daten und Login brauchen eine Verbindung (der Service Worker speichert nur Bilder und CSS).
        Eine native iOS-App im App Store ist derzeit nicht Bestandteil des Produkts.
    </p>
</section>
