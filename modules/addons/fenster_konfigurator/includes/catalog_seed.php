<?php
/**
 * Standard-Katalog Profilhersteller & Optionen
 * @return array<int, array<string, mixed>>
 */
return [
    // Hersteller
    ['category' => 'manufacturer', 'code' => 'internorm', 'label' => 'Internorm', 'parent_id' => null, 'sort_order' => 10],
    ['category' => 'manufacturer', 'code' => 'schueco', 'label' => 'Schüco', 'parent_id' => null, 'sort_order' => 20],
    ['category' => 'manufacturer', 'code' => 'rehau', 'label' => 'Rehau', 'parent_id' => null, 'sort_order' => 30],
    ['category' => 'manufacturer', 'code' => 'aluplast', 'label' => 'Aluplast', 'parent_id' => null, 'sort_order' => 40],
    ['category' => 'manufacturer', 'code' => 'salamander', 'label' => 'Salamander', 'parent_id' => null, 'sort_order' => 50],
    ['category' => 'manufacturer', 'code' => 'holz', 'label' => 'Holzhersteller', 'parent_id' => null, 'sort_order' => 60],

    // Profile (parent = manufacturer code, resolved at seed time)
    ['category' => 'profile_system', 'code' => 'classic', 'label' => 'Classic', 'parent_code' => 'internorm', 'sort_order' => 10],
    ['category' => 'profile_system', 'code' => 'modern', 'label' => 'Modern', 'parent_code' => 'internorm', 'sort_order' => 20],
    ['category' => 'profile_system', 'code' => 'passivhaus', 'label' => 'Passivhaus', 'parent_code' => 'internorm', 'sort_order' => 30],
    ['category' => 'profile_system', 'code' => 'slimline', 'label' => 'SlimLine', 'parent_code' => 'schueco', 'sort_order' => 10],
    ['category' => 'profile_system', 'code' => 'classic', 'label' => 'Classic', 'parent_code' => 'rehau', 'sort_order' => 10],
    ['category' => 'profile_system', 'code' => 'modern', 'label' => 'Modern', 'parent_code' => 'aluplast', 'sort_order' => 10],
    ['category' => 'profile_system', 'code' => 'classic', 'label' => 'Classic', 'parent_code' => 'salamander', 'sort_order' => 10],
    ['category' => 'profile_system', 'code' => 'landhaus', 'label' => 'Landhaus', 'parent_code' => 'holz', 'sort_order' => 10],

    ['category' => 'glazing', 'code' => '2fach', 'label' => '2-fach Verglasung', 'parent_id' => null, 'sort_order' => 10],
    ['category' => 'glazing', 'code' => '3fach', 'label' => '3-fach Verglasung', 'parent_id' => null, 'sort_order' => 20],
    ['category' => 'glazing', 'code' => 'sicherheit', 'label' => 'Sicherheitsglas', 'parent_id' => null, 'sort_order' => 30],
    ['category' => 'glazing', 'code' => 'sonnenschutz', 'label' => 'Sonnenschutzglas', 'parent_id' => null, 'sort_order' => 40],
    ['category' => 'glazing', 'code' => 'schall', 'label' => 'Schallschutzglas', 'parent_id' => null, 'sort_order' => 50],

    ['category' => 'color_inner', 'code' => 'weiss', 'label' => 'Weiß', 'parent_id' => null, 'sort_order' => 10, 'meta' => ['hex' => '#f8fafc']],
    ['category' => 'color_inner', 'code' => 'anthrazit', 'label' => 'Anthrazit', 'parent_id' => null, 'sort_order' => 20, 'meta' => ['hex' => '#374151']],
    ['category' => 'color_inner', 'code' => 'eiche', 'label' => 'Eiche-Dekor', 'parent_id' => null, 'sort_order' => 30, 'meta' => ['hex' => '#b45309']],
    ['category' => 'color_inner', 'code' => 'nussbaum', 'label' => 'Nussbaum-Dekor', 'parent_id' => null, 'sort_order' => 40, 'meta' => ['hex' => '#78350f']],

    ['category' => 'color_outer', 'code' => 'weiss', 'label' => 'Weiß', 'parent_id' => null, 'sort_order' => 10, 'meta' => ['hex' => '#f8fafc']],
    ['category' => 'color_outer', 'code' => 'anthrazit', 'label' => 'Anthrazit', 'parent_id' => null, 'sort_order' => 20, 'meta' => ['hex' => '#374151']],
    ['category' => 'color_outer', 'code' => 'grau', 'label' => 'Grau metallic', 'parent_id' => null, 'sort_order' => 30, 'meta' => ['hex' => '#6b7280']],
    ['category' => 'color_outer', 'code' => 'sonder', 'label' => 'Sonderfarbe / DB', 'parent_id' => null, 'sort_order' => 90, 'meta' => ['hex' => '#94a3b8']],

    ['category' => 'decor', 'code' => 'none', 'label' => 'Kein Dekor', 'parent_id' => null, 'sort_order' => 5],
    ['category' => 'decor', 'code' => 'holzdekor', 'label' => 'Holzdekor', 'parent_id' => null, 'sort_order' => 10],
    ['category' => 'decor', 'code' => 'foile', 'label' => 'Acrylfolie Sonder', 'parent_id' => null, 'sort_order' => 20],

    ['category' => 'material', 'code' => 'kunststoff', 'label' => 'Kunststoff', 'parent_id' => null, 'sort_order' => 10],
    ['category' => 'material', 'code' => 'kunststoff_alu', 'label' => 'Kunststoff/Alu', 'parent_id' => null, 'sort_order' => 20],
    ['category' => 'material', 'code' => 'holz', 'label' => 'Holz', 'parent_id' => null, 'sort_order' => 30],
    ['category' => 'material', 'code' => 'holz_alu', 'label' => 'Holz/Alu', 'parent_id' => null, 'sort_order' => 40],
    ['category' => 'material', 'code' => 'alu', 'label' => 'Aluminium', 'parent_id' => null, 'sort_order' => 50],

    ['category' => 'hardware', 'code' => 'standard', 'label' => 'Standard', 'parent_id' => null, 'sort_order' => 10],
    ['category' => 'hardware', 'code' => 'sicherheit', 'label' => 'Sicherheitsbeschlag', 'parent_id' => null, 'sort_order' => 20],
    ['category' => 'hardware', 'code' => 'verdeckt', 'label' => 'Verdeckter Beschlag', 'parent_id' => null, 'sort_order' => 30],
    ['category' => 'hardware', 'code' => 'rc2', 'label' => 'RC2 Sicherheitsausführung', 'parent_id' => null, 'sort_order' => 40],

    ['category' => 'handle', 'code' => 'standard', 'label' => 'Standardgriff', 'parent_id' => null, 'sort_order' => 10],
    ['category' => 'handle', 'code' => 'edelstahl', 'label' => 'Edelstahlgriff', 'parent_id' => null, 'sort_order' => 20],
    ['category' => 'handle', 'code' => 'abschliessbar', 'label' => 'Abschließbarer Griff', 'parent_id' => null, 'sort_order' => 30],
    ['category' => 'handle', 'code' => 'design', 'label' => 'Designgriff', 'parent_id' => null, 'sort_order' => 40],

    ['category' => 'windowsill', 'code' => 'mit', 'label' => 'Mit Fensterbankanschluss', 'parent_id' => null, 'sort_order' => 10],
    ['category' => 'windowsill', 'code' => 'ohne', 'label' => 'Ohne Fensterbankanschluss', 'parent_id' => null, 'sort_order' => 20],

    ['category' => 'purenit', 'code' => 'mit', 'label' => 'Mit Purenitsockel', 'parent_id' => null, 'sort_order' => 10],
    ['category' => 'purenit', 'code' => 'ohne', 'label' => 'Ohne Purenitsockel', 'parent_id' => null, 'sort_order' => 20],

    ['category' => 'threshold', 'code' => 'flach', 'label' => 'Flache Bodenschwelle', 'parent_id' => null, 'sort_order' => 10],
    ['category' => 'threshold', 'code' => 'rahmen', 'label' => 'Rahmenschwelle', 'parent_id' => null, 'sort_order' => 20],

    // Beschattung
    ['category' => 'shading_type', 'code' => 'rollo', 'label' => 'Raffstore / Rollladen', 'parent_id' => null, 'sort_order' => 10],
    ['category' => 'shading_type', 'code' => 'jalousie', 'label' => 'Außenjalousie', 'parent_id' => null, 'sort_order' => 20],
    ['category' => 'shading_type', 'code' => 'screens', 'label' => 'Textilscreen', 'parent_id' => null, 'sort_order' => 30],
    ['category' => 'shading_type', 'code' => 'markise', 'label' => 'Markise', 'parent_id' => null, 'sort_order' => 40],
];
