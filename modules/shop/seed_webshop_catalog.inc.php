<?php
/**
 * 100 Musterartikel für den öffentlichen Webshop (SHK / Installateur).
 *
 * @return list<array{category:string,cat_desc:string,color:string,items:list<array<string,mixed>>}>
 */
function seed_webshop_catalog(): array
{
    return [
        [
            'category' => 'Heizung',
            'cat_desc' => 'Heiztechnik, Regelung und Heizkörper',
            'color' => [198, 54, 32],
            'items' => [
                ['Thermostatkopf Prestige M30', 'Präziser Heizkörperthermostat mit Flüssigkeitsfühler, Anschluss M30 × 1,5, Einstellbereich 6–28 °C, Frostschutzstellung.', 'Stk', 12.40, 24.90, 0.18, 'HEZ-A-01', 'M30'],
                ['Heizkörperventil DN15 Durchgang', 'Thermostatventil Durchgang DN15 (1/2"), voreinstellbar, Messing vernickelt, für Pumpenwarmwasserheizung.', 'Stk', 9.80, 19.90, 0.22, 'HEZ-A-02', 'DN15'],
                ['Fußbodenheizkreisverteiler 8-fach', 'Edelstahl-Verteilerbalken 8 Heizkreise, Durchflussmesser 0–5 l/min, Entlüfter und Kugelhähne inklusive.', 'Stk', 148.00, 289.00, 4.80, 'HEZ-B-01', '8K'],
                ['Digitaler Heizungsregler 2-Kreis', 'Witterungsgeführte Regelung für Kessel und Mischer, Wochenprogramm, Fühler inklusive, 230 V.', 'Stk', 186.00, 349.00, 1.10, 'HEZ-B-02', '2K'],
                ['Heizungsumwälzpumpe 25/60-130', 'Hocheffizienzpumpe DN25, Einbaulänge 130 mm, Förderhöhe 6 m, EEI ≤ 0,20, Autoadapt.', 'Stk', 92.00, 179.00, 2.40, 'HEZ-C-01', '25/60'],
                ['Ausdehnungsgefäß 25 l rot', 'Membran-Ausdehnungsgefäß 25 Liter, Vordruck 1,5 bar, max. 3 bar, für geschlossene Heizungsanlagen.', 'Stk', 38.50, 74.90, 4.20, 'HEZ-C-02', '25L'],
                ['Magnetit-Schlammabscheider 1"', 'Heizungsfilter mit Magneteinsatz gegen Magnetitschlamm, Anschluss 1", inkl. Isolierschale.', 'Stk', 54.00, 99.90, 1.65, 'HEZ-C-03', '1Z'],
                ['Kompaktheizkörper 600×1000 Typ 22', 'Flachheizkörper Typ 22, Bauhöhe 600 mm, Länge 1000 mm, Mittenanschluss, inkl. Befestigung.', 'Stk', 78.00, 149.00, 18.50, 'HEZ-D-01', 'T22'],
                ['Sicherheitsgruppe Heizung 3 bar', 'Kesselsicherheitsgruppe mit Manometer, Entlüfter und Sicherheitsventil 3 bar, Anschluss 1".', 'Stk', 22.00, 44.90, 0.85, 'HEZ-D-02', '3B'],
                ['Verbundrohr Heizung 16×2 mm 100 m', 'PE-Xc/Al/PE-Xc Verbundrohr 16 × 2 mm, Ring 100 m, sauerstoffdicht, für Fußbodenheizung und Radiatoren.', 'Rolle', 86.00, 159.00, 12.80, 'HEZ-E-01', '16X2'],
            ],
        ],
        [
            'category' => 'Sanitär',
            'cat_desc' => 'Bad, WC und Sanitärobjekte',
            'color' => [14, 116, 144],
            'items' => [
                ['Waschtischarmatur chrom 150 mm', 'Einhebelmischer Waschtisch, Ausladung 150 mm, Keramikkartusche, Push-Open Ablaufgarnitur, glanzverchromt.', 'Stk', 42.00, 89.00, 1.45, 'SAN-A-01', 'WT150'],
                ['Duschsystem Regenfall 250 mm', 'Aufputz-Duschsystem mit Kopfbrause 250 mm, Handbrause 3 Strahlarten, Thermostat und Brausestange 900 mm.', 'Stk', 128.00, 249.00, 4.90, 'SAN-A-02', 'RS250'],
                ['WC-Set spülrandlos DirectFlush', 'Wand-WC spülrandlos, spülrandfreie Keramik, Sitz mit Absenkautomatik, weiß alpin.', 'Stk', 164.00, 319.00, 24.00, 'SAN-B-01', 'DF'],
                ['Unterputz-Spülkasten 8 cm', 'UP-Spülkasten Bautiefe 8 cm, Spülmenge 3/6 l einstellbar, für Betätigungsplatte, Isolierung gegen Kondensat.', 'Stk', 72.00, 139.00, 3.20, 'SAN-B-02', 'UP8'],
                ['Design-Siphon Waschtisch 1 1/4"', 'Röhrensiphon Messing verchromt, Geruchsverschluss, Reinigungsöffnung, Anschluss 1 1/4" × 32 mm.', 'Stk', 18.90, 39.90, 0.42, 'SAN-C-01', '114'],
                ['Eckventil 1/2" mit Rosette', 'Geräte-Eckventil selbstdichtend, 1/2" × 3/8", Filter, verchromt, für Waschtisch und Spüle.', 'Stk', 6.40, 12.90, 0.16, 'SAN-C-02', '12'],
                ['Brauseschlauch 1600 mm knickfest', 'Metallbrauseschlauch 1600 mm, doppelt verriegelt, knickfeste Übergänge, Anschluss 1/2".', 'Stk', 9.20, 18.90, 0.38, 'SAN-C-03', '1600'],
                ['Waschtisch 60 cm mit Überlauf', 'Keramik-Waschtisch 600 × 480 mm, Hahnloch mittig, Überlauf, weiß, zur Wandmontage.', 'Stk', 58.00, 119.00, 14.20, 'SAN-D-01', 'W60'],
                ['Duschwanne 90×90 flach 45 mm', 'Acryl-Duschwanne 90 × 90 cm, Bauhöhe 45 mm, rutschhemmend Klasse B, inkl. Ablauf senkrecht.', 'Stk', 96.00, 189.00, 11.50, 'SAN-D-02', '9090'],
                ['Bidet-Einhebelmischer chrom', 'Bidetarmatur mit Kugelgelenk-Strahlregler, Ablaufgarnitur, glanzverchromt, Keramikkartusche 35 mm.', 'Stk', 36.00, 74.90, 1.28, 'SAN-D-03', 'BID'],
            ],
        ],
        [
            'category' => 'Armaturen',
            'cat_desc' => 'Küche, Thermostate und Absperrarmaturen',
            'color' => [30, 96, 213],
            'items' => [
                ['Küchenarmatur mit Brause ausziehbar', 'Spültischmischer Edelstahl-Optik, ausziehbare Brause mit Umschaltung Strahl/Brause, Schwenkauslauf 360°.', 'Stk', 68.00, 139.00, 2.10, 'ARM-A-01', 'KB360'],
                ['Brausethermostat UP mit Brauseabgang', 'Unterputz-Thermostatbatterie, Sicherheitssperre 38 °C, Brauseabgang oben, verchromt.', 'Stk', 84.00, 169.00, 1.85, 'ARM-A-02', 'THUP'],
                ['Kugelhahn 1" Messing voller Durchgang', 'Absperrkugelhahn 1", voller Durchgang, Hebelgriff, beidseitig Innengewinde, PN 25.', 'Stk', 8.90, 17.90, 0.48, 'ARM-B-01', 'KH1'],
                ['Schrägsitzventil DN20 Entleerung', 'Schrägsitzventil 3/4" mit Entleerung, Stopfbuchse, Messing blank, für Trinkwasser.', 'Stk', 11.20, 22.50, 0.36, 'ARM-B-02', 'SS20'],
                ['Rückflussverhinderer 3/4" EA', 'Rückflussverhinderung Typ EA, 3/4", federbelastet, DVGW-tauglich für Trinkwasser.', 'Stk', 14.80, 29.90, 0.29, 'ARM-B-03', 'EA34'],
                ['Druckminderer 1/2" 1,5–6 bar', 'Trinkwasser-Druckminderer, Einstellbereich 1,5–6 bar, Filter, Manometeranschluss, DN15.', 'Stk', 28.00, 54.90, 0.72, 'ARM-C-01', 'DM15'],
                ['Systemtrenner BA DN20', 'Rohrtrenner Typ BA, DN20, kontrollierbare Rückflussverhinderung für Gefahrenklasse 4.', 'Stk', 118.00, 229.00, 2.80, 'ARM-C-02', 'BA20'],
                ['Gartenventil 1/2" mit Belüfter', 'Außenwandventil frostsicher vorbereitbar, Rückflussverhinderer und Rohrbelüfter, verchromt.', 'Stk', 16.40, 32.90, 0.41, 'ARM-C-03', 'GV12'],
                ['Spülkasten-Füllventil 3/8"', 'Schwimmerventil für Aufputz-Spülkasten, Anschluss 3/8", geräuscharm, Nachfüllmenge einstellbar.', 'Stk', 7.80, 15.90, 0.12, 'ARM-D-01', 'FV38'],
                ['Waschtisch-Kartusche 35 mm', 'Ersatz-Keramikkartusche 35 mm, niedrige Drehbewegung, für Einhebelmischer Standardmaß.', 'Stk', 8.50, 16.90, 0.08, 'ARM-D-02', 'K35'],
            ],
        ],
        [
            'category' => 'Elektro',
            'cat_desc' => 'Installation, Schalter und LED',
            'color' => [202, 138, 4],
            'items' => [
                ['FI-Schutzschalter 40A 30mA 4-polig', 'Fehlerstrom-Schutzschalter Typ A, 40 A, 30 mA, 4-polig, für TN-S-Anlagen, DIN-Schiene.', 'Stk', 32.00, 64.90, 0.35, 'ELK-A-01', 'FI40'],
                ['Leitungsschutzschalter B16 1-polig', 'LS-Schalter Charakteristik B, 16 A, 1-polig, 6 kA, für Steckdosenstromkreise.', 'Stk', 3.80, 7.90, 0.11, 'ELK-A-02', 'B16'],
                ['NYM-J 3×1,5 mm² 100 m Ring', 'Installationsleitung NYM-J 3×1,5, Ring 100 m, für feste Verlegung in Wohngebäuden.', 'Rolle', 48.00, 89.00, 9.40, 'ELK-B-01', 'NYM15'],
                ['NYM-J 5×2,5 mm² 50 m Ring', 'Installationsleitung NYM-J 5×2,5, Ring 50 m, für Herdanschluss und Unterverteilung.', 'Rolle', 62.00, 119.00, 8.10, 'ELK-B-02', 'NYM25'],
                ['Schalterprogramm weiß Wechselschalter', 'Unterputz-Wechselschalter 10 AX, Rahmen 1-fach, alpinweiß, Krallen-/Schraubbefestigung.', 'Stk', 4.20, 8.90, 0.09, 'ELK-C-01', 'WS'],
                ['Steckdose SCHUKO mit erhöhtem Berührschutz', 'UP-Steckdose 16 A, erhöhtem Berührungsschutz, Steckklemmen, alpinweiß.', 'Stk', 2.90, 5.90, 0.08, 'ELK-C-02', 'STD'],
                ['LED-Downlight 8 W 3000 K IP44', 'Einbau-Downlight 8 W, 3000 K warmweiß, 700 lm, dimmbar, IP44, Lochmaß 68 mm.', 'Stk', 9.60, 19.90, 0.22, 'ELK-D-01', 'DL8'],
                ['LED-Feuchtraumleuchte 36 W 120 cm', 'Wannenleuchte 1200 mm, 36 W, 4000 K, IP65, für Keller, Garage und Technikraum.', 'Stk', 22.00, 44.90, 1.15, 'ELK-D-02', 'FR120'],
                ['Bewegungsmelder 180° AP IP54', 'Aufputz-Bewegungsmelder 180°, Reichweite 12 m, Zeit 8 s–12 min, Dämmerungsschwelle einstellbar.', 'Stk', 14.50, 29.90, 0.28, 'ELK-D-03', 'BM180'],
                ['Hohlwanddose 68 mm 5er-Pack', 'Gerätedose Hohlwand, Ø 68 mm, Tiefe 61 mm, Schraubdome, Packung 5 Stück.', 'Pack', 4.80, 9.90, 0.25, 'ELK-E-01', 'HWD5'],
            ],
        ],
        [
            'category' => 'Lüftung',
            'cat_desc' => 'Wohnraumlüftung und Abluft',
            'color' => [13, 148, 136],
            'items' => [
                ['Badlüfter 100 mm Nachlauf IP45', 'Kleinraumventilator Ø 100 mm, 95 m³/h, Nachlauf 6–15 min, Feuchteschutz IP45, sehr leise.', 'Stk', 28.00, 54.90, 0.52, 'LUE-A-01', 'BL100'],
                ['Wärmerückgewinner dezentral 50 m³/h', 'Einzelraum-Lüftungsgerät mit WRG, 50 m³/h, Keramikspeicher, Fernbedienung, Wandhülse 160 mm.', 'Stk', 196.00, 379.00, 3.80, 'LUE-A-02', 'WRG50'],
                ['Rohrventilator 125 mm 2-stufig', 'Rohreinschub-Ventilator Ø 125 mm, 2 Drehzahlen, 220/280 m³/h, für Zu- und Abluftleitungen.', 'Stk', 42.00, 84.90, 1.05, 'LUE-B-01', 'RV125'],
                ['Flexrohr Lüftung 125 mm 6 m', 'Alu-Flexschlauch isoliert Ø 125 mm, Länge 6 m, für Zu-/Abluft, temperaturbeständig.', 'Stk', 18.40, 36.90, 1.40, 'LUE-B-02', 'FX125'],
                ['Tellerventil Zuluft 125 mm weiß', 'Zuluft-Tellerventil Stahl lackiert, Ø 125 mm, Volumenstrom einstellbar, für Deckenmontage.', 'Stk', 8.20, 16.90, 0.24, 'LUE-C-01', 'TV125'],
                ['Abluftgitter 150×150 mit Insektenschutz', 'Kunststoff-Abluftgitter weiß, 150 × 150 mm, Insektengitter, für Außenwand.', 'Stk', 5.60, 11.90, 0.14, 'LUE-C-02', 'AG150'],
                ['Kondensatablauf-Siphon DN32', 'Trockensiphon für Klimageräte und WRG, DN32, Geruchsverschluss auch bei langem Stillstand.', 'Stk', 12.80, 24.90, 0.19, 'LUE-C-03', 'KS32'],
                ['Schalldämpfer Rund 160 mm 600 lg', 'Kulissenschalldämpfer rund Ø 160 mm, Länge 600 mm, 50 mm Dämmung, verzinktes Stahlblech.', 'Stk', 34.00, 69.00, 2.60, 'LUE-D-01', 'SD160'],
                ['Filterset G4/F7 für WRG 2 Stück', 'Ersatzfilter G4 und F7, Paar, für dezentrale und zentrale Wohnraumlüftung, Jahreswechsel.', 'Set', 16.90, 32.90, 0.18, 'LUE-D-02', 'FLT'],
                ['Außenhaube Edelstahl 150 mm', 'Wetterschutzhaube Edelstahl, Stutzen 150 mm, Insektenschutz, für Abluft Küche/Bad.', 'Stk', 24.00, 49.90, 0.62, 'LUE-D-03', 'AH150'],
            ],
        ],
        [
            'category' => 'Pumpen',
            'cat_desc' => 'Trinkwasser, Abwasser und Druckerhöhung',
            'color' => [67, 56, 202],
            'items' => [
                ['Hauswasserwerk 24 l 1100 W', 'Garten- und Hauswasserwerk, 1100 W, 3600 l/h, Druckschalter, 24-l-Kessel, Ansaugtiefe 8 m.', 'Stk', 118.00, 229.00, 12.40, 'PMP-A-01', 'HWW24'],
                ['Druckerhöhungsanlage 1-Pumpen', 'Kompakte Druckerhöhung mit Frequenzumrichter, 4,8 m³/h, max. 4,8 bar, für 1–2 Wohnungen.', 'Stk', 420.00, 789.00, 18.00, 'PMP-A-02', 'DEA1'],
                ['Schmutzwasserpumpe 10 m³/h', 'Tauchpumpe Schmutzwasser, 750 W, 10 m³/h, Korngröße 30 mm, Schwimmerschalter.', 'Stk', 64.00, 129.00, 6.80, 'PMP-B-01', 'SWP10'],
                ['Fäkalienhebeanlage Klein', 'Kleinhebeanlage für WC + Waschtisch, Fremdkörperzerkleinerer, Zulauf DN100, Druckleitung DN32.', 'Stk', 248.00, 469.00, 9.50, 'PMP-B-02', 'FHA'],
                ['Zirkulationspumpe Trinkwasser 15/1-4', 'Trinkwasser-Zirkulationspumpe DN15, Einbaulänge 80 mm, Zeitschaltuhr, DVGW-konform.', 'Stk', 86.00, 169.00, 1.35, 'PMP-C-01', 'ZIR15'],
                ['Solarpumpe PWM 15/6', 'Hocheffizienzpumpe für Solarthermie, PWM-Ansteuerung, DN15, 130 mm, bis 110 °C.', 'Stk', 98.00, 189.00, 1.55, 'PMP-C-02', 'SOL15'],
                ['Kondensatpumpe Klimaanlage', 'Kondensatförderpumpe 6 l/h, 10 m Förderhöhe, Schwimmerschalter, inkl. Schlauch 6 mm.', 'Stk', 32.00, 64.90, 0.68, 'PMP-C-03', 'KON'],
                ['Rückstauautomatik DN110', 'Fäkalienrückstauverschluss DN110, motorisch, Warnsystem, für erdverlegte Grundleitungen.', 'Stk', 286.00, 549.00, 7.20, 'PMP-D-01', 'RSA110'],
                ['Pumpenverschraubung 1½" flachdichtend', 'Überwurfverschraubung 1½", flachdichtend, Dichtung inklusive, Messing vernickelt, Paar.', 'Paar', 9.40, 18.90, 0.32, 'PMP-D-02', 'PV112'],
                ['Schwimmerschalter 10 m Kabel', 'Pegelschalter mit Gegengewicht, 10 m H07RN-F, Umschaltkontakt, für Schmutzwasserpumpen.', 'Stk', 18.00, 36.90, 0.55, 'PMP-D-03', 'SFS10'],
            ],
        ],
        [
            'category' => 'Speicher & Boiler',
            'cat_desc' => 'Warmwasserbereitung und Speichertechnik',
            'color' => [180, 83, 9],
            'items' => [
                ['Warmwasserspeicher 200 l emailliert', 'Standspeicher 200 Liter, emailliert, Magnesiumanode, Wärmetauscher 0,9 m², 2,2 kW Flansch.', 'Stk', 420.00, 799.00, 68.00, 'SPB-A-01', 'WW200'],
                ['Warmwasserspeicher 300 l 2 WT', 'Bivalent-Speicher 300 l, zwei Glattrohr-Wärmetauscher, Solar + Kessel, Isolierung 50 mm.', 'Stk', 680.00, 1290.00, 92.00, 'SPB-A-02', 'WW300'],
                ['Kleinspeicher 5 l Übertisch', 'Offener Kleinspeicher 5 Liter, 2 kW, Übertisch, für Handwaschbecken, drucklos.', 'Stk', 48.00, 94.90, 3.40, 'SPB-B-01', 'KS5'],
                ['Durchlauferhitzer 18/21/24 kW', 'Elektronischer Durchlauferhitzer, Leistung 18/21/24 kW wählbar, Gradgenau, Untertisch.', 'Stk', 186.00, 359.00, 4.10, 'SPB-B-02', 'DLE24'],
                ['Pufferspeicher 500 l ungeladen', 'Heizungspuffer 500 Liter, ungeladen, 2 Muffenpaare, 100 mm Isolierung, stehend.', 'Stk', 540.00, 990.00, 78.00, 'SPB-C-01', 'PF500'],
                ['Hygienespeicher 800 l Frischwasser', 'Kombispeicher 800 l mit Frischwasserstation, Legionellensicher, Solarregister.', 'Stk', 1480.00, 2690.00, 145.00, 'SPB-C-02', 'HY800'],
                ['Magnesiumanode 33×500 mm 5/4"', 'Opferanode Magnesium, 33 × 500 mm, Gewinde 5/4", für emaillierte Speicher.', 'Stk', 14.20, 28.90, 0.48, 'SPB-D-01', 'ANO'],
                ['Speicherisolierung 200 l Nachrüstset', 'Weichschaum-Isolierung 100 mm für 200-l-Speicher, mit Reißverschluss, grau.', 'Stk', 62.00, 119.00, 3.90, 'SPB-D-02', 'ISO200'],
                ['Flanschheizkörper 2,2 kW 5/4"', 'Einschraubheizkörper 2,2 kW, 230 V, 5/4", mit Thermostat 30–75 °C, für Standspeicher.', 'Stk', 54.00, 109.00, 1.20, 'SPB-D-03', 'FH22'],
                ['Zirkulationsleitung Dämmung 18 mm 10 m', 'Rohrisolierung 18/13 mm, 10 m, für Warmwasser-Zirkulation, geschlossenzellig.', 'Stk', 11.80, 23.90, 0.55, 'SPB-E-01', 'ZD18'],
            ],
        ],
        [
            'category' => 'Werkzeuge',
            'cat_desc' => 'Handwerkzeuge und Montagehilfen',
            'color' => [75, 85, 99],
            'items' => [
                ['Presszange Radial 16–32 mm', 'Manuelle Radial-Presszange für Mehrschichtverbund, Backen 16/20/26/32 mm im Koffer.', 'Stk', 168.00, 329.00, 4.60, 'WRK-A-01', 'PZ32'],
                ['Rohrabschneider Kupfer 3–28 mm', 'Mini-Rohrabschneider für Kupfer und Edelstahl, Arbeitsbereich 3–28 mm, Ersatzrad inklusive.', 'Stk', 14.90, 29.90, 0.28, 'WRK-A-02', 'RA28'],
                ['Gewindeschneidkluppe 1/2–1 1/4"', 'Ratsche-Kluppe Set 1/2" bis 1 1/4", Schneideisen HSS, Schneidöl, Metallkoffer.', 'Stk', 96.00, 189.00, 5.80, 'WRK-B-01', 'GSK'],
                ['Rohrzange 2" S-Maul', 'Eckrohrzange 2", S-Maul, induktionsgehärtete Backen, Länge 560 mm.', 'Stk', 18.40, 36.90, 1.45, 'WRK-B-02', 'RZ2'],
                ['Wasserwaage 60 cm magnetisch', 'Aluminium-Wasserwaage 600 mm, 3 Libellen, Magnetkante, stoßfeste Kappen.', 'Stk', 12.20, 24.90, 0.38, 'WRK-C-01', 'WW60'],
                ['Installateurhammer 300 g', 'Schlosserhammer 300 g, Hickorystiel, für leichte Montage und Ausrichten.', 'Stk', 8.60, 16.90, 0.42, 'WRK-C-02', 'IH300'],
                ['Steckschlüssel-Satz 1/2" 22-teilig', 'Knarrenkasten 1/2", 10–32 mm, 72 Zähne, CV-Stahl, im Kunststoffkoffer.', 'Set', 42.00, 84.90, 3.10, 'WRK-C-03', 'SK22'],
                ['Leitungsortungsgerät analog', 'Leitungssucher Sender/Empfänger, Ortung von Metallrohren und stromführenden Leitungen.', 'Stk', 58.00, 119.00, 0.85, 'WRK-D-01', 'LO'],
                ['Dichtheitsprüfpumpe analog 0–10 bar', 'Prüfpumpe für Trinkwasser und Heizung, 0–10 bar, 12-l-Tank, Analogmanometer.', 'Stk', 72.00, 139.00, 6.40, 'WRK-D-02', 'DP10'],
                ['Montagekoffer Kleinteile 30 Fächer', 'Sortimentskoffer 30 variable Fächer, transparenter Deckel, für Fittinge und Schrauben.', 'Stk', 16.80, 32.90, 1.20, 'WRK-D-03', 'MK30'],
            ],
        ],
        [
            'category' => 'Rohre & Fittinge',
            'cat_desc' => 'Rohrleitungssysteme und Verbindungstechnik',
            'color' => [21, 128, 61],
            'items' => [
                ['Mehrschichtverbundrohr 20×2 50 m', 'PE-Xc/Al/PE-RT 20 × 2 mm, Ring 50 m, DVGW, für Trinkwasser und Heizung.', 'Rolle', 64.00, 124.00, 8.60, 'ROR-A-01', 'MV20'],
                ['Pressfitting Winkel 90° 20 mm', 'Radial-Presswinkel 90° 20 mm, PPSU-Körper, Edelstahl-Presshülse, SC-Kontur.', 'Stk', 3.40, 6.90, 0.05, 'ROR-A-02', 'W20'],
                ['Pressfitting T-Stück 20 mm', 'Press-T-Stück gleich 20 mm, PPSU, für Trinkwasser, mit Sichtfenster vor dem Pressen.', 'Stk', 4.20, 8.50, 0.06, 'ROR-A-03', 'T20'],
                ['Kupferrohr weich 15×1 25 m Ring', 'Kupferrohr EN 1057, weich, 15 × 1 mm, Ring 25 m, für Trinkwasser und Gas (zulässig).', 'Rolle', 78.00, 149.00, 10.20, 'ROR-B-01', 'CU15'],
                ['Kupferfitting Bogen 90° 15 mm', 'Hartlötbogen 90° 15 mm, Kupfer, beiderseits Einsteckende, nach EN 1254.', 'Stk', 0.85, 1.90, 0.02, 'ROR-B-02', 'CB15'],
                ['HT-Rohr DN110 250 mm mit Muffe', 'Abwasserrohr HT DN110, Länge 250 mm, mit Steckmuffe, PP mineralverstärkt, grau.', 'Stk', 2.40, 4.90, 0.38, 'ROR-C-01', 'HT110'],
                ['HT-Bogen 87° DN110', 'HT-Bogen 87° DN110, mit Muffe, für Fallleitungen und Grundleitungen.', 'Stk', 1.80, 3.90, 0.16, 'ROR-C-02', 'HB110'],
                ['KG-Rohr DN160 1 m SN8', 'Kanalgrundrohr KG DN160, 1 m, SN8, Steckmuffe mit Dichtung, orange-braun.', 'Stk', 6.80, 13.90, 2.40, 'ROR-C-03', 'KG160'],
                ['Edelstahlwellrohr DN20 1 m ÜM', 'Wellrohr Edelstahl DN20, 1 m, beidseitig Überwurf 3/4", für Gas und Solar (freigegeben).', 'Stk', 18.60, 36.90, 0.42, 'ROR-D-01', 'EW20'],
                ['Rohrhalterung Gelenk 15–19 mm', 'Gelenk-Rohrschelle 15–19 mm, M8/M10, Schalldämmeinlage, verzinkt.', 'Stk', 0.95, 1.90, 0.04, 'ROR-D-02', 'RH15'],
            ],
        ],
        [
            'category' => 'Zubehör & Dämmung',
            'cat_desc' => 'Dichtmittel, Dämmung und Verbrauchsmaterial',
            'color' => [107, 114, 128],
            'items' => [
                ['Hanf-Dichtset mit Paste', 'Installateur-Hanf 80 g plus Dichtpaste 150 g, für metallische Gewinde im Trinkwasser.', 'Set', 8.40, 16.90, 0.28, 'ZUB-A-01', 'HANF'],
                ['Sanitärsilikon weiß 310 ml', 'Neutralvernetzendes Sanitärsilikon, schimmelhemmend, 310-ml-Kartusche, für Bad und Küche.', 'Stk', 4.60, 9.90, 0.38, 'ZUB-A-02', 'SIL'],
                ['Gewindedichtfaden 150 m', 'Universelles Dichtband/Faden 150 m, für Metall- und Kunststoffgewinde, DVGW.', 'Stk', 9.80, 19.90, 0.08, 'ZUB-A-03', 'GDF'],
                ['Rohrisolierung 22/13 mm 10 m', 'PE-Rohrdämmung 22 mm Rohr / 13 mm Dämmstärke, 10 m, selbstklebender Verschluss.', 'Stk', 12.40, 24.90, 0.62, 'ZUB-B-01', 'ISO22'],
                ['Rohrisolierung 35/20 mm 10 m', 'Kautschukähnliche Dämmung 35/20 mm, 10 m, für Warmwasser und Kälte, geschlossenporig.', 'Stk', 18.90, 37.90, 0.95, 'ZUB-B-02', 'ISO35'],
                ['Alu-Klebeband 50 mm 50 m', 'Gewebeverstärktes Aluminium-Klebeband, 50 mm × 50 m, für Dämmstöße und Lüftung.', 'Stk', 7.20, 14.90, 0.32, 'ZUB-B-03', 'ALU50'],
                ['Pressfitting-Kalibrierer 16–32', 'Kalibrier- und Entgrater-Set 16/20/26/32 mm, für Mehrschichtverbund vor dem Pressen.', 'Stk', 22.00, 44.90, 0.35, 'ZUB-C-01', 'KAL'],
                ['Löt- und Flussmittel-Set Kupfer', 'Weichlot 3 mm 250 g plus Flussmittel 250 g, für Trinkwasserkupferleitungen.', 'Set', 16.40, 32.90, 0.55, 'ZUB-C-02', 'LOT'],
                ['Dübel-Schrauben-Sortiment 240 Stk', 'Universaldübel 6/8/10 mm mit Schrauben, 240-teilig, für Beton, Ziegel und Leichtbau.', 'Set', 11.50, 22.90, 0.85, 'ZUB-D-01', 'DUE'],
                ['Putzwolle / Putzlappen 5 kg', 'Industrieputzlappen bunt, 5 kg Karton, fusselfrei, für Baustelle und Werkstatt.', 'Karton', 9.90, 19.90, 5.20, 'ZUB-D-02', 'PUTZ'],
            ],
        ],
    ];
}
