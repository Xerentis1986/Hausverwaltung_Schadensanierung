<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';

hv_begin('Schäden');
hv_nav('schaeden');
hv_alerts();
echo '<p><a class="btn btn-primary" href="schaden.php">Neuen Vorgang anlegen</a></p>';
echo '<div class="form-section"><table class="data-table"><thead><tr><th>Nummer</th><th>Art</th><th>Ort</th><th>Titel</th><th>Status</th></tr></thead><tbody>';
$rows = db()->fetchAll('SELECT * FROM hv_damage_cases ORDER BY id DESC LIMIT 200');
foreach ($rows as $case) {
    $placeId = (int) ($case['unit_id'] ?: ($case['weg_id'] ?: $case['genossenschaft_id']));
    echo '<tr><td><a href="schaden.php?id=' . (int) $case['id'] . '">' . hv_h($case['case_number']) . '</a></td>';
    echo '<td>' . hv_h(Hv::label(Hv::KINDS, (string) $case['kind'])) . '</td>';
    echo '<td>' . hv_h($placeId ? Sorglos24::customerLabel(Hv::customer($placeId) ?: []) : '') . '</td>';
    echo '<td>' . hv_h($case['title']) . '</td>';
    echo '<td>' . hv_h(Hv::label(Hv::PROGRESS, (string) $case['status'])) . '</td></tr>';
}
echo '</tbody></table></div>';
hv_end();
