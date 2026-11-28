<?php
require __DIR__ . '/bootstrap.php';

if (!Hv::ready()) {
    hv_begin('Hausverwaltung');
    echo '<div class="alert alert-error">Die Datenbank ist noch nicht auf dem Stand der Hausverwaltung.</div>';
    hv_end();
    exit;
}

$open = db()->fetchOne("SELECT COUNT(*) AS c FROM hv_damage_cases WHERE status NOT IN ('fertig','abgelehnt')");
$charges = db()->fetchOne("SELECT COUNT(*) AS c FROM hv_charges WHERE status <> 'bezahlt'");
hv_begin('Hausverwaltung');
hv_nav('index');
hv_alerts();
echo '<div class="form-section"><h3>Überblick</h3>';
echo '<p>Offene Vorgänge: <strong>' . (int) ($open['c'] ?? 0) . '</strong>. Offene Sollstellungen: <strong>' . (int) ($charges['c'] ?? 0) . '</strong>.</p>';
echo '<p><a class="btn btn-primary" href="schaden.php">Schaden anlegen</a> ';
echo '<a class="btn btn-secondary" href="abrechnung.php">Wirtschaftsplan und Sollstellung</a></p></div>';
echo '<div class="form-section"><h3>Letzte Schäden</h3><table class="data-table"><thead><tr><th>Nummer</th><th>Art</th><th>Titel</th><th>Status</th></tr></thead><tbody>';
foreach (db()->fetchAll('SELECT * FROM hv_damage_cases ORDER BY id DESC LIMIT 8') as $case) {
    echo '<tr><td><a href="schaden.php?id=' . (int) $case['id'] . '">' . hv_h($case['case_number']) . '</a></td>';
    echo '<td>' . hv_h(Hv::label(Hv::KINDS, (string) $case['kind'])) . '</td>';
    echo '<td>' . hv_h($case['title']) . '</td>';
    echo '<td>' . hv_h(Hv::label(Hv::PROGRESS, (string) $case['status'])) . '</td></tr>';
}
echo '</tbody></table></div>';
hv_end();
