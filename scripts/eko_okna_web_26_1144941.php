<?php
/**
 * Positionsdaten Eko-Okna-Angebot WEB/26/1144941
 *
 * @return array{source:string,customer:array,offer:array,items:array<int,array>}
 */
return [
    'source' => 'WEB/26/1144941',
    'source_pdf' => 'c:\\Users\\Asmir\\Downloads\\web-26-1144941.pdf',
    'sketch_dir' => 'uploads/offer_sketches/web-26-1144941',
    'customer' => [
        'company_name' => '',
        'first_name' => 'Melanie',
        'last_name' => 'Wagner',
        'street' => '',
        'zip_code' => '4273',
        'city' => 'Purrath',
        'country' => 'Österreich',
        'phone' => '',
        'customer_type' => 'private',
        'status' => 'active',
        'notes' => 'Neubau Wohnhaus Purrath Gst. 423/1, Planung B. Kern. Eko-Okna WEB/26/1144941.',
    ],
    'offer' => [
        'title' => 'Fenster, Türen und Rollläden Neubau Wagner Purrath (WEB/26/1144941)',
        'description' => 'Import aus Eko-Okna-Angebot WEB/26/1144941 vom 06.09.2026. Positionen, Maße, Verglasung, Beschläge und Original-Fenstergrafiken entsprechen dem Herstellerangebot. Preise = EK Eko-Okna (netto).',
        'status' => 'draft',
        'tax_rate' => 20,
        'discount_percent' => 0,
        'internal_notes' => 'Quelle: Eko Okna WEB/26/1144941, PDF web-26-1144941.pdf. Kunde Melanie Wagner, Neubau Purrath. Lieferadresse Hersteller: Kremserstraße 20, 3454 Sitzenberg-Reidling. Referenz Ermir CEMAL. Netto 23.154,32 € / Brutto 27.785,18 €. Durchschnitt Uw 0,96 W/m²K, Gewicht 1.897,2 kg.',
        'notes' => 'System Aluplast Ideal 8000 / HST Aluplast 85 / Aluprof MB-78EI / MB-86N. Kern weiß, Dichtung schwarz, Aluschale RAL 7016. Rollläden Unterputz SP-E anthrazit RAL 7016, Motor ELERO RolTop/D+.',
    ],
    'items' => [
        [
            'code' => '001',
            'qty' => 12,
            'unit' => 'Stk',
            'price' => 368.48,
            'config' => [
                'product_type' => 'fenster',
                'manufacturer' => 'aluplast',
                'profile_system' => 'ideal_8000',
                'glazing' => '3fach',
                'color_inner' => 'weiss',
                'color_outer' => 'anthrazit',
                'material' => 'kunststoff_alu',
                'hardware' => 'standard',
                'handle' => 'standard',
                'windowsill' => 'ohne',
                'purenit' => 'ohne',
                'division_type' => 'teilig_1',
                'opening_sashes' => ['dreh_kipp_re'],
                'width_mm' => 1000,
                'height_mm' => 1300,
            ],
            'lines' => [
                'Fenster 001 – Aluplast Ideal 8000, weiß mit schwarzer Dichtung, Aluschale RAL 7016',
                'Maße: 1000 × 1300 mm (BxH), 1-teilig Dreh-Kipp ROTO NX',
                'Rahmen: 180005 STD (Einbautiefe 85 mm, H. 80 mm), Verstärkung Stahl 1,25 mm geschlossen',
                'Flügel: 180020 Flächenversetzt 77 mm, Glasleiste CLASSIC-LINE',
                'Aluschale Kurz Eko 60 mm, Lackierung Standard, Dichtung schwarz, Entwässerung unten',
                'Verschweißung FF verdecktgeschweißt (V Perfect), Montagebohrungen Ø 6,5 mm umlaufend',
                'Zusatzprofil unten: 144247 FBA Rezyklat / ALUPLAST 30×33 mm, 1000 mm',
                'Verglasung: 4th/18Ar/4/18Ar/4th [Ug=0,5] 48 mm [GrA], SWISSPACER ULTIMATE schwarz 9005',
                'g=54 %, Tv=74 %, Füllung 791 × 1091 mm, Griff Hoppe Elegance weiß',
                'Scharniere NX bis 130 kg, Rw=35 (−1;−4) dB, Uw=0,77 W/m²K, Gewicht 53,4 kg',
            ],
        ],
        [
            'code' => '002',
            'qty' => 12,
            'unit' => 'Stk',
            'price' => 317.99,
            'config' => [
                'product_type' => 'beschattung',
                'shading_type' => 'rollo',
                'manufacturer' => 'aluplast',
                'color_outer' => 'anthrazit',
                'division_type' => 'teilig_1',
                'opening_sashes' => [],
                'width_mm' => 1000,
                'height_mm' => 1465,
            ],
            'lines' => [
                'Rolllade 002 – Unterputzrollladen SP-E, Innenseite/Außenseite 23 anthrazitgrau (RAL 7016)',
                'Maße: 1000 mm Breite, Kastenhöhe 165 mm, Kastentiefe 165 mm, Gesamthöhe 1465 mm',
                'Panzer ALU 39 mm, perforiert 99 %, Führung PPDO53 Doppelschiene 53×43 mm mit Insektenschutz',
                'Putzträger XPS 8 mm von außen, Schiene 15 mm, Führungen 5° zugeschnitten, Bohrungen von vorne',
                'Antrieb Motor ELERO RolTop/D+ (Überlastungsmotor), Kabelsteuerung, ohne Schalter',
                'Insektenschutz aufgerollt von oben, Netz grau, Panzerlamelle 926 mm, Gewicht 9,1 kg',
                'Garantie Motor ELERO 5 Jahre',
            ],
        ],
        [
            'code' => '003',
            'qty' => 5,
            'unit' => 'Stk',
            'price' => 620.96,
            'config' => [
                'product_type' => 'fenster',
                'manufacturer' => 'aluplast',
                'profile_system' => 'ideal_8000',
                'glazing' => '3fach',
                'color_inner' => 'weiss',
                'color_outer' => 'anthrazit',
                'material' => 'kunststoff_alu',
                'hardware' => 'standard',
                'handle' => 'standard',
                'windowsill' => 'ohne',
                'purenit' => 'ohne',
                'division_type' => 'teilig_2_stulp',
                'opening_sashes' => ['stulp_passive', 'stulp_active'],
                'width_mm' => 1600,
                'height_mm' => 1300,
            ],
            'lines' => [
                'Fenster 003 – Aluplast Ideal 8000, weiß mit schwarzer Dichtung, Aluschale RAL 7016',
                'Maße: 1600 × 1300 mm (BxH), 2-teilig Stulp, Dreh + Dreh-Kipp ROTO NX',
                'Rahmen: 180005 STD 85 mm / H. 80 mm, Verstärkung Stahl 1,25 mm geschlossen',
                'Flügel: 180020 Flächenversetzt 77 mm + STULP, Stulp-Pfosten schmal 64 mm (STD)',
                'Aluschale Kurz Eko 60 mm, V Perfect, Montagebohrungen Ø 6,5 mm umlaufend',
                'Zusatzprofil unten: 144247 FBA Rezyklat / ALUPLAST 30×33 mm, 1600 mm',
                'Verglasung: 4th/18Ar/4/18Ar/4th [Ug=0,5] 48 mm [GrA], Füllung je 639 × 1091 mm',
                'SWISSPACER ULTIMATE schwarz, Griff Hoppe Elegance weiß, Scharniere NX 130 kg',
                'Rw=35 (−1;−4) dB, Uw=0,80 W/m²K, Gewicht 87,9 kg',
            ],
        ],
        [
            'code' => '004',
            'qty' => 5,
            'unit' => 'Stk',
            'price' => 390.74,
            'config' => [
                'product_type' => 'beschattung',
                'shading_type' => 'rollo',
                'color_outer' => 'anthrazit',
                'division_type' => 'teilig_1',
                'opening_sashes' => [],
                'width_mm' => 1600,
                'height_mm' => 1465,
            ],
            'lines' => [
                'Rolllade 004 – Unterputzrollladen SP-E, 23 anthrazitgrau (RAL 7016)',
                'Maße: 1600 mm Breite, Kastenhöhe 165 mm, Kastentiefe 165 mm, Gesamthöhe 1465 mm',
                'Panzer ALU 39 mm, perforiert 99 %, PPDO53 Doppelschiene mit Insektenschutz',
                'Putzträger XPS 8 mm außen, Führungen 5° / Bohrungen von vorne',
                'Motor ELERO RolTop/D+ Kabelsteuerung, Insektenschutz von oben, Panzerlamelle 1526 mm, 14,2 kg',
            ],
        ],
        [
            'code' => '005',
            'qty' => 1,
            'unit' => 'Stk',
            'price' => 317.51,
            'config' => [
                'product_type' => 'fenster',
                'manufacturer' => 'aluplast',
                'profile_system' => 'ideal_8000',
                'glazing' => '3fach',
                'color_inner' => 'weiss',
                'color_outer' => 'anthrazit',
                'material' => 'kunststoff_alu',
                'hardware' => 'standard',
                'handle' => 'standard',
                'windowsill' => 'ohne',
                'purenit' => 'ohne',
                'division_type' => 'teilig_1',
                'opening_sashes' => ['dreh_kipp_re'],
                'width_mm' => 700,
                'height_mm' => 1300,
            ],
            'lines' => [
                'Fenster 005 – Aluplast Ideal 8000, weiß mit schwarzer Dichtung, Aluschale RAL 7016',
                'Maße: 700 × 1300 mm (BxH), 1-teilig Dreh-Kipp ROTO NX',
                'Rahmen: 180005 STD 85 mm, Flügel 180020 Flächenversetzt 77 mm, CLASSIC-LINE',
                'Aluschale Kurz Eko 60 mm, V Perfect, FBA 30×33 mm unten 700 mm',
                'Verglasung: 4th/18Ar/4/18Ar/4th [Ug=0,5] 48 mm [GrA], Füllung 491 × 1091 mm',
                'Griff Hoppe Elegance weiß, Scharniere NX 130 kg, Uw=0,83 W/m²K, Gewicht 39,7 kg',
            ],
        ],
        [
            'code' => '006',
            'qty' => 1,
            'unit' => 'Stk',
            'price' => 286.44,
            'config' => [
                'product_type' => 'beschattung',
                'shading_type' => 'rollo',
                'color_outer' => 'anthrazit',
                'division_type' => 'teilig_1',
                'opening_sashes' => [],
                'width_mm' => 700,
                'height_mm' => 1465,
            ],
            'lines' => [
                'Rolllade 006 – Unterputzrollladen SP-E, 23 anthrazitgrau (RAL 7016)',
                'Maße: 700 mm Breite, Kastenhöhe 165 mm, Gesamthöhe 1465 mm',
                'Panzer ALU 39 mm, perforiert 99 %, PPDO53 Doppelschiene mit Insektenschutz',
                'Putzträger XPS außen, Motor ELERO RolTop/D+, Panzerlamelle 626 mm, Gewicht 6,5 kg',
            ],
        ],
        [
            'code' => '007',
            'qty' => 1,
            'unit' => 'Stk',
            'price' => 3596.96,
            'config' => [
                'product_type' => 'tuer',
                'manufacturer' => 'aluplast',
                'profile_system' => 'ideal_8000',
                'glazing' => 'sicherheit',
                'color_inner' => 'weiss',
                'color_outer' => 'anthrazit',
                'material' => 'kunststoff_alu',
                'hardware' => 'standard',
                'handle' => 'standard',
                'windowsill' => 'ohne',
                'purenit' => 'mit',
                'threshold' => 'flach',
                'division_type' => 'teilig_2_hst',
                'opening_sashes' => ['fest', 'hst_re'],
                'width_mm' => 2800,
                'height_mm' => 2150,
            ],
            'lines' => [
                'Fenster 007 – Hebeschiebetür HST Aluplast 85 mm (warm), weiß mit schwarzer Dichtung, Aluschale RAL 7016',
                'Maße: 2800 × 2150 mm (BxH), Schema A zwei Flügel / ein aktiv, Beschlag GU',
                'Rahmen HST 197 mm, Flügel 170081, Schwelle HST GU THERMO 50 mm, flache Schiene 5 mm',
                'Verstärkung isoliertes Aluminium, Verschweißung V-Super, Entwässerung unten am Flügel',
                'Zusatzprofil unten: Bodenprofil EkoOknaTherm / Purenit 200 mm, Fräser P11, Bautiefe 180 mm',
                'Verglasung: 4th ESG/18Ar/4/18Ar/4th ESG [Ug=0,5] Rw=33 dB 48 mm [GrB]',
                'Füllung je 1201 × 1852 mm, SWISSPACER ULTIMATE schwarz, g=54 %, Tv=74 %',
                'Drücker einseitig innen weiß, Außengriff Anthrazit RAL 7016',
                'Uw=0,80 W/m²K, Gewicht 357,1 kg',
            ],
        ],
        [
            'code' => '008',
            'qty' => 1,
            'unit' => 'Stk',
            'price' => 542.52,
            'config' => [
                'product_type' => 'beschattung',
                'shading_type' => 'rollo',
                'color_outer' => 'anthrazit',
                'division_type' => 'teilig_1',
                'opening_sashes' => [],
                'width_mm' => 2800,
                'height_mm' => 2330,
            ],
            'lines' => [
                'Rolllade 008 – Unterputzrollladen SP-E, 23 anthrazitgrau (RAL 7016)',
                'Maße: 2800 mm Breite, Kastenhöhe 180 mm, Kastentiefe 180 mm, Gesamthöhe 2330 mm',
                'Panzer ALU 39 mm, perforiert 99 %, Führung PPMO53 Einzelschiene 53×43 mm mit Moskito-Abstandshalter',
                'Putzträger XPS 8 mm außen, Führungen 5°, Bohrungen von vorne',
                'Motor ELERO RolTop/D+ Kabelsteuerung, Panzerlamelle 2726,6 mm, Gewicht 32,9 kg',
                'Hinweis: Panzerfläche > 6 m² – ohne Garantie auf den Panzer',
            ],
        ],
        [
            'code' => '009',
            'qty' => 1,
            'unit' => 'Stk',
            'price' => 1574.22,
            'config' => [
                'product_type' => 'tuer',
                'manufacturer' => 'aluplast',
                'profile_system' => 'ideal_8000',
                'glazing' => '2fach',
                'color_inner' => 'anthrazit',
                'color_outer' => 'anthrazit',
                'material' => 'alu',
                'hardware' => 'standard',
                'handle' => 'edelstahl',
                'windowsill' => 'ohne',
                'purenit' => 'ohne',
                'threshold' => 'flach',
                'division_type' => 'teilig_1',
                'opening_sashes' => ['tuer_dreh_re_in'],
                'width_mm' => 1000,
                'height_mm' => 2100,
            ],
            'lines' => [
                'Tür 009 – Aluprof MB-78EI Feuerschutzsystem, RAL 7016 Anthrazitgrau Matt',
                'Maße: 1000 × 2100 mm, nach innen öffnend, EI30 + Rauchschutz',
                'Rahmen K518138 72 mm, Flügel K518138 72 mm, Türschwelle 20 mm',
                'Füllung Schichtpaneel EI30, 27 mm, Blech 1 mm RAL 7016, Maß 733 × 1879 mm',
                'Beschlag Dreh Feuerschutz, Fallenschloss Karo, PZ beidseitig',
                'Drücker mit Kurzschild Inox innen/außen, dreiflügelige Scharniere WALA silber',
                'Türschließer GEZE 4000, Anti-Einbruchsbolzen, Uw=3,5 W/m²K, Gewicht 110,2 kg',
            ],
        ],
        [
            'code' => '010',
            'qty' => 1,
            'unit' => 'Stk',
            'price' => 214.14,
            'config' => [
                'product_type' => 'fenster',
                'manufacturer' => 'aluplast',
                'profile_system' => 'ideal_8000',
                'glazing' => '2fach',
                'color_inner' => 'anthrazit',
                'color_outer' => 'anthrazit',
                'material' => 'alu',
                'hardware' => 'standard',
                'handle' => 'standard',
                'windowsill' => 'ohne',
                'purenit' => 'ohne',
                'division_type' => 'teilig_1',
                'opening_sashes' => ['schiebe_re'],
                'width_mm' => 1400,
                'height_mm' => 2150,
            ],
            'lines' => [
                'Fenster 010 – verschiebbares Moskitonetz, RAL 7016 Anthrazitgrau',
                'Maße: 1400 × 2150 mm, 1 Flügel, Montage auf HST 85 / GU THERMOSCHWELLE 50 mm',
                'Netz klassisch schwarz, Dichtung schwarz, Stoßgriffhöhe 1000 mm',
                'Bodenschiene L, obere Schiene von vorne verschraubt, Füllung 1354 × 2006 mm',
                'Gewicht 7,2 kg',
            ],
        ],
        [
            'code' => '011',
            'qty' => 1,
            'unit' => 'Stk',
            'price' => 3326.39,
            'config' => [
                'product_type' => 'tuer',
                'manufacturer' => 'aluplast',
                'profile_system' => 'ideal_8000',
                'glazing' => '2fach',
                'color_inner' => 'anthrazit',
                'color_outer' => 'anthrazit',
                'material' => 'alu',
                'hardware' => 'verdeckt',
                'handle' => 'edelstahl',
                'windowsill' => 'ohne',
                'purenit' => 'mit',
                'threshold' => 'flach',
                'division_type' => 'teilig_1',
                'opening_sashes' => ['tuer_dreh_re_in'],
                'width_mm' => 1100,
                'height_mm' => 2200,
            ],
            'lines' => [
                'Tür 011 – Aluprof MB-86N, RAL 7016 Anthrazitgrau Matt, nach innen öffnend',
                'Maße: 1100 × 2200 mm, Despiro Flügelüberdeckend Modell DP1, Glas gemäß Katalog',
                'Rahmen K528730 69,5 mm, Flügel K528902 Aufsatz beidseitig, Schwelle 14,5 mm mit Floßen',
                'Bodenprofil Purenit (Termopan) 60×200 mm, Länge 1090 mm, Montage Zusatzprofil nein',
                'Beschlag Dreh Despiro, Verriegelung GU 3-Punkt Automatic, Hakenleiste, ohne PZ (Bohrungen beidseitig)',
                'Innen Drücker Basis Inox, außen Stoßgriff DP60 Q10 L=1600 mm Inox',
                'Verdeckte Scharniere WALA WU1R schwarz Anode, 3 Scharniere',
                'Paneel außen 950 × 2102 / innen 1000,2 × 2141, Uw=1,2 W/m²K, Gewicht 83,1 kg',
            ],
        ],
    ],
];
