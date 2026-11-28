import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const outDir = path.join(__dirname, '..', 'assets', 'help');
fs.mkdirSync(outDir, { recursive: true });

const esc = (s) =>
  String(s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

const writeSvg = (file, inner) => {
  const svg = `<?xml version="1.0" encoding="UTF-8"?>\n<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="720" viewBox="0 0 1200 720" role="img">\n${inner}\n</svg>`;
  fs.writeFileSync(path.join(outDir, file + '.svg'), svg, 'utf8');
  console.log('OK', file + '.svg');
};

const shellChrome = (navLabel, pageTitle, body) => `  <rect width="1200" height="720" fill="#f1f5f9"/>
  <rect width="220" height="720" fill="#0f172a"/>
  <text x="24" y="42" fill="#94a3b8" font-family="Segoe UI,Arial,sans-serif" font-size="11">CRM &amp; ERP</text>
  <rect x="16" y="58" width="188" height="34" rx="8" fill="#2563eb"/>
  <text x="32" y="80" fill="#fff" font-family="Segoe UI,Arial,sans-serif" font-size="13">${esc(navLabel)}</text>
  <rect x="16" y="102" width="188" height="28" rx="6" fill="#1e293b"/>
  <rect x="16" y="138" width="188" height="28" rx="6" fill="#1e293b"/>
  <rect x="16" y="174" width="188" height="28" rx="6" fill="#1e293b"/>
  <rect x="240" y="0" width="960" height="64" fill="#fff" stroke="#e2e8f0"/>
  <text x="264" y="40" fill="#1e293b" font-family="Segoe UI,Arial,sans-serif" font-size="22" font-weight="600">${esc(pageTitle)}</text>
  <rect x="1020" y="16" width="160" height="32" rx="8" fill="#2563eb"/>
  <text x="1048" y="37" fill="#fff" font-family="Segoe UI,Arial,sans-serif" font-size="13">+ Neu</text>
  ${body}
  <text x="240" y="700" fill="#94a3b8" font-family="Segoe UI,Arial,sans-serif" font-size="11">UI-Schema — Hilfe / Benutzerhandbuch</text>`;

const listTable = (headers, rows) => {
  const y = 96;
  const x = [280, 420, 560, 720, 880, 1020];
  let html = '<rect x="264" y="80" width="896" height="560" rx="12" fill="#fff" stroke="#e2e8f0"/>';
  headers.forEach((h, i) => {
    html += `<text x="${x[i]}" y="${y + 28}" fill="#64748b" font-family="Segoe UI,Arial,sans-serif" font-size="12" font-weight="600">${esc(h)}</text>`;
  });
  html += `<line x1="280" y1="${y + 38}" x2="1144" y2="${y + 38}" stroke="#e2e8f0"/>`;
  let rowY = y + 62;
  for (const row of rows) {
    row.forEach((cell, i) => {
      html += `<text x="${x[i]}" y="${rowY}" fill="#1e293b" font-family="Segoe UI,Arial,sans-serif" font-size="13">${esc(cell)}</text>`;
    });
    rowY += 34;
  }
  return html;
};

const formPanel = (fields) => {
  let html = '<rect x="264" y="80" width="896" height="560" rx="12" fill="#fff" stroke="#e2e8f0"/>';
  let y = 120;
  for (const [label, value] of Object.entries(fields)) {
    html += `<text x="288" y="${y}" fill="#64748b" font-family="Segoe UI,Arial,sans-serif" font-size="12">${esc(label)}</text>`;
    html += `<rect x="288" y="${y + 8}" width="520" height="34" rx="8" fill="#f8fafc" stroke="#cbd5e1"/>`;
    html += `<text x="300" y="${y + 30}" fill="#1e293b" font-family="Segoe UI,Arial,sans-serif" font-size="13">${esc(value)}</text>`;
    y += 58;
  }
  html += `<rect x="288" y="${y + 10}" width="140" height="36" rx="8" fill="#2563eb"/>`;
  html += `<text x="338" y="${y + 33}" fill="#fff" font-family="Segoe UI,Arial,sans-serif" font-size="13">Speichern</text>`;
  return html;
};

const dashboardTiles = () => {
  const tiles = [
    ['Ausstehende Rechnungen', '12', '#2563eb'],
    ['Projekte in Arbeit', '5', '#10b981'],
    ['Mahnungen', '2', '#ef4444'],
    ['Wartung heute', '3', '#f59e0b'],
  ];
  let html = '';
  let x = 280;
  for (const [label, val, color] of tiles) {
    html += `<rect x="${x}" y="96" width="200" height="96" rx="12" fill="#fff" stroke="#e2e8f0"/>`;
    html += `<text x="${x + 16}" y="128" fill="#64748b" font-family="Segoe UI,Arial,sans-serif" font-size="12">${esc(label)}</text>`;
    html += `<text x="${x + 16}" y="168" fill="${color}" font-family="Segoe UI,Arial,sans-serif" font-size="28" font-weight="700">${esc(val)}</text>`;
    x += 216;
  }
  html += listTable(
    ['Status', 'Anzahl', 'Betrag', 'Modul', 'Link', ''],
    [
      ['Entwurf', '4', '8.420 €', 'Angebote', '→', ''],
      ['Versendet', '7', '21.300 €', 'Rechnungen', '→', ''],
      ['Bestätigt', '3', '45.900 €', 'Aufträge', '→', ''],
    ]
  );
  return html;
};

const poolKonfigurator = `  <rect width="1200" height="720" fill="#0b1220"/>
  <rect x="40" y="40" width="1120" height="640" rx="16" fill="#fff"/>
  <text x="72" y="88" fill="#1e293b" font-family="Segoe UI,Arial,sans-serif" font-size="24" font-weight="600">Pool-Konfigurator — Ihr Preisüberblick</text>
  <rect x="72" y="110" width="640" height="420" rx="12" fill="#f8fafc" stroke="#e2e8f0"/>
  <text x="96" y="150" fill="#64748b" font-family="Segoe UI,Arial,sans-serif" font-size="13">Pool · Maße · Paket · Extras</text>
  <rect x="96" y="170" width="200" height="36" rx="8" fill="#2563eb"/>
  <text x="118" y="193" fill="#fff" font-family="Segoe UI,Arial,sans-serif" font-size="13">Schritt 4: Kontakt</text>
  <rect x="96" y="290" width="420" height="52" rx="8" fill="#eef6ff" stroke="#93c5fd"/>
  <text x="112" y="322" fill="#1e40af" font-family="Segoe UI,Arial,sans-serif" font-size="13">☑ Anzahlung online per Mollie (fester Betrag 500 €)</text>
  <rect x="96" y="360" width="260" height="40" rx="8" fill="#2563eb"/>
  <text x="118" y="386" fill="#fff" font-family="Segoe UI,Arial,sans-serif" font-size="14">Anfrage senden &amp; Anzahlung zahlen</text>
  <rect x="760" y="110" width="360" height="420" rx="12" fill="#fff" stroke="#e2e8f0"/>
  <text x="784" y="150" fill="#1e293b" font-family="Segoe UI,Arial,sans-serif" font-size="16" font-weight="600">Gesamt brutto: 52.400,00 €</text>
  <text x="784" y="182" fill="#64748b" font-family="Segoe UI,Arial,sans-serif" font-size="13">Online-Anzahlung: ca. 500,00 €</text>`;

const poolZahlung = `  <rect width="1200" height="720" fill="#f3f4f6"/>
  <rect x="200" y="80" width="800" height="560" rx="16" fill="#fff" stroke="#e2e8f0"/>
  <text x="240" y="130" fill="#1e293b" font-family="Segoe UI,Arial,sans-serif" font-size="22" font-weight="600">Mollie Checkout — Testmodus</text>
  <rect x="240" y="190" width="720" height="80" rx="12" fill="#f8fafc" stroke="#e2e8f0"/>
  <text x="260" y="238" fill="#1e293b" font-family="Segoe UI,Arial,sans-serif" font-size="28" font-weight="700">500,00 €</text>
  <rect x="240" y="370" width="720" height="120" rx="10" fill="#fffbeb" stroke="#fde68a"/>
  <text x="260" y="404" fill="#92400e" font-family="Segoe UI,Arial,sans-serif" font-size="13">Testkarte Visa: 4543 4740 0224 9996</text>
  <text x="240" y="620" fill="#94a3b8" font-family="Segoe UI,Arial,sans-serif" font-size="11">Nach Erfolg: Angebot, Auftrag, Anzahlungsrechnung per E-Mail</text>`;

const screens = {
  'help-kunden-liste': shellChrome('Kundenstamm', 'Kundenstamm', listTable(['Nr.', 'Name', 'Ort', 'E-Mail', 'Status', 'Aktion'], [['K-1024', 'Muster GmbH', 'Wien', 'office@muster.at', 'Aktiv', '👁']])),
  'help-kunden-formular': shellChrome('Kundenstamm', 'Neuer Kunde', formPanel({ Kundentyp: 'Firma', Firmenname: 'Muster Poolbau GmbH', 'E-Mail': 'office@muster.at', Status: 'Prospekt' })),
  'help-projekte-liste': shellChrome('Projekte', 'Projekte', listTable(['Nr.', 'Projekt', 'Kunde', 'Status', 'Start', 'Aktion'], [['P-2401', 'Pool Neubau Huber', 'Huber Hans', 'Aktiv', '03/2026', '👁']])),
  'help-projekt-uebersicht': shellChrome('Projekte', 'Projekt — Übersicht', formPanel({ Projektname: 'Pool Neubau Huber', Kunde: 'Huber Hans', Budget: '48.500 €' })),
  'help-angebote-liste': shellChrome('Angebote', 'Angebote', listTable(['Nr.', 'Titel', 'Kunde', 'Summe', 'Status', 'Aktion'], [['A-2026-014', 'Pool Konfigurator', 'Weber Maria', '52.400 €', 'Angenommen', '👁']])),
  'help-angebot-formular': shellChrome('Angebote', 'Angebot bearbeiten', formPanel({ Kunde: 'Weber Maria', Status: 'Angenommen (via Poolshop)' })),
  'help-auftraege-liste': shellChrome('Aufträge', 'Aufträge', listTable(['Nr.', 'Titel', 'Kunde', 'Summe', 'Status', 'Aktion'], [['AU-2026-008', 'Pool Online', 'Weber Maria', '52.400 €', 'Bestätigt', '👁']])),
  'help-auftrag-formular': shellChrome('Aufträge', 'Auftrag — Bemerkungen', formPanel({ Bemerkungen: 'AUFTRAGSBESTÄTIGUNG — Online-Pool-Konfigurator', Status: 'Bestätigt' })),
  'help-rechnungen-liste': shellChrome('Rechnungen', 'Rechnungen', listTable(['Nr.', 'Typ', 'Kunde', 'Betrag', 'Status', 'Aktion'], [['R-2026-031', 'Anzahlung', 'Weber Maria', '500,00 €', 'Bezahlt', '👁']])),
  'help-rechnung-formular': shellChrome('Rechnungen', 'Anzahlungsrechnung', formPanel({ Rechnungstyp: 'Anzahlungsrechnung', Zahlung: 'Mollie — bezahlt' })),
  'help-gutschriften': shellChrome('Rechnungen', 'Gutschriften', listTable(['Nr.', 'Rechnung', 'Kunde', 'Betrag', 'Status', 'Aktion'], [['G-2026-004', 'R-2026-028', 'Muster GmbH', '-320,00 €', 'Versendet', '👁']])),
  'help-papierkorb': shellChrome('Verwaltung', 'Papierkorb', listTable(['Typ', 'Bezeichnung', 'Gelöscht am', 'Benutzer', 'Aktion', ''], [['Angebot', 'A-2025-099', '12.03.2026', 'admin', '↩', '']])),
  'help-artikel-liste': shellChrome('Lager / Artikel', 'Artikel', listTable(['Artikel', 'Bestand', 'Min.', 'EK', 'VK', 'Schnell'], [['Skimmer Premium', '24', '5', '89 €', '149 €', '+1']])),
  'help-artikel-formular': shellChrome('Lager / Artikel', 'Neuer Artikel', formPanel({ Bezeichnung: 'LED-Scheinwerfer RGB', Bestand: '15' })),
  'help-lieferanten-liste': shellChrome('Lieferanten', 'Lieferanten', listTable(['Firma', 'Kontakt', 'Ort', 'Lieferzeit', 'Status', ''], [['PoolTech AG', 'Hr. Brandt', 'Salzburg', '5 Tage', 'Aktiv', '👁']])),
  'help-lieferant-formular': shellChrome('Lieferanten', 'Neuer Lieferant', formPanel({ Firma: 'PoolTech AG', Kontakt: 'Max Brandt' })),
  'help-bestellungen-liste': shellChrome('Bestellungen', 'Bestellungen', listTable(['Nr.', 'Lieferant', 'Datum', 'Summe', 'Status', ''], [['B-2026-011', 'PoolTech AG', '20.03.2026', '2.450 €', 'Versendet', '👁']])),
  'help-bestellung-formular': shellChrome('Bestellungen', 'Neue Bestellung', formPanel({ Lieferant: 'PoolTech AG', Status: 'Entwurf' })),
  'help-wartung': shellChrome('Wartung', 'Wartungsmanagement', dashboardTiles()),
  'help-dashboard': shellChrome('Dashboard', 'Unternehmensübersicht', dashboardTiles()),
  'help-poolshop-admin': shellChrome('Pool-Konfigurator', 'Online-Zahlung (Mollie)', formPanel({ 'Mollie aktivieren': '☑ aktiviert', Anzahlungsmodus: 'Fester Betrag — 500 €', 'Maximalbetrag online': '2.500 €' })),
  'help-poolshop-konfigurator': poolKonfigurator,
  'help-poolshop-zahlung': poolZahlung,
  'help-poolshop-fulfillment': shellChrome('Aufträge', 'Automatik nach Mollie-Zahlung', listTable(['Schritt', 'Dokument', 'Status', 'Versand', 'CRM', ''], [['1', 'Angebot angenommen', '✓', 'E-Mail', 'Angebote', ''], ['2', 'Auftrag', '✓', 'E-Mail', 'Aufträge', ''], ['3', 'Anzahlungsrechnung', 'Bezahlt', 'E-Mail', 'Rechnungen', '']])),
};

for (const [name, inner] of Object.entries(screens)) {
  writeSvg(name, inner);
}
console.log('Fertig:', Object.keys(screens).length, 'SVG-Dateien');
