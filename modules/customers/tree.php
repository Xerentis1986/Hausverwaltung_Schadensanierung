<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';

initDatabase();
Auth::requireLogin();

$users = Auth::getFilterUsers();
$hasKind = db()->columnExists('customer_contacts', 'contact_kind');
$hasActive = db()->columnExists('customer_contacts', 'is_active');

$rows = db()->fetchAll(
    'SELECT c.*, u.first_name AS assigned_first_name, u.last_name AS assigned_last_name
     FROM customers c
     LEFT JOIN users u ON u.id = c.assigned_to
     ORDER BY c.company_name, c.last_name, c.id'
);
$contactsByCustomer = [];
$contactRows = db()->fetchAll('SELECT * FROM customer_contacts ORDER BY last_name, first_name, id');
foreach ($contactRows as $contact) {
    $contactsByCustomer[(int) $contact['customer_id']][] = $contact;
}

$projectCounts = [];
$projectSql = 'SELECT customer_id AS id, id AS pid FROM projects WHERE customer_id IS NOT NULL';
if (db()->tableExists('project_customers')) {
    $projectSql .= ' UNION SELECT customer_id, project_id FROM project_customers';
}
foreach (db()->fetchAll('SELECT id, COUNT(*) AS c FROM (' . $projectSql . ') t GROUP BY id') as $projectRow) {
    $projectCounts[(int) $projectRow['id']] = (int) $projectRow['c'];
}

$byId = [];
foreach ($rows as $row) {
    $byId[(int) $row['id']] = $row;
}

$get = static function (string $key): string {
    return trim((string) ($_GET[$key] ?? ''));
};

$filters = [
    'q' => $get('q'),
    'level' => $get('level'),
    'status' => $get('status'),
    'type' => $get('type'),
    'assigned' => $get('assigned'),
    'district' => $get('district'),
    'city' => $get('city'),
    'zip' => $get('zip'),
    'country' => $get('country'),
    'prefix' => $get('prefix'),
    'salutation' => $get('salutation'),
    'email' => $get('email'),
    'phone' => $get('phone'),
    'contacts' => $get('contacts'),
    'projects' => $get('projects'),
];

$distinct = static function (array $rows, string $column): array {
    $values = [];
    foreach ($rows as $row) {
        $value = trim((string) ($row[$column] ?? ''));
        if ($value !== '') {
            $values[$value] = $value;
        }
    }
    natcasesort($values);
    return array_values($values);
};

$options = [
    'district' => $distinct($rows, 'district'),
    'city' => $distinct($rows, 'city'),
    'zip' => $distinct($rows, 'zip_code'),
    'country' => $distinct($rows, 'country'),
    'prefix' => $distinct($rows, 'org_prefix'),
    'salutation' => $distinct($rows, 'salutation'),
];

$haystack = static function (array $row, array $contacts) use ($hasKind): string {
    $parts = [
        $row['customer_number'] ?? '',
        $row['org_prefix'] ?? '',
        $row['org_level'] ?? '',
        $row['company_name'] ?? '',
        $row['contact_person'] ?? '',
        $row['salutation'] ?? '',
        $row['title_prefix'] ?? '',
        $row['first_name'] ?? '',
        $row['last_name'] ?? '',
        $row['title_suffix'] ?? '',
        $row['email'] ?? '',
        $row['phone'] ?? '',
        $row['mobile'] ?? '',
        $row['fax'] ?? '',
        $row['website'] ?? '',
        $row['tax_number'] ?? '',
        $row['vat_id'] ?? '',
        $row['street'] ?? '',
        $row['house_number'] ?? '',
        $row['staircase'] ?? '',
        $row['floor_label'] ?? '',
        $row['top_label'] ?? '',
        $row['zip_code'] ?? '',
        $row['city'] ?? '',
        $row['district'] ?? '',
        $row['country'] ?? '',
        $row['notes'] ?? '',
        $row['assigned_first_name'] ?? '',
        $row['assigned_last_name'] ?? '',
    ];
    foreach ($contacts as $contact) {
        $parts[] = $contact['first_name'] ?? '';
        $parts[] = $contact['last_name'] ?? '';
        $parts[] = $contact['email'] ?? '';
        $parts[] = $contact['phone'] ?? '';
        $parts[] = $contact['mobile'] ?? '';
        $parts[] = $contact['department'] ?? '';
        $parts[] = $contact['position'] ?? '';
        if ($hasKind) {
            $parts[] = Sorglos24::contactKindLabel((string) ($contact['contact_kind'] ?? ''));
        }
    }
    return mb_strtolower(implode(' ', $parts));
};

$matches = static function (array $row) use ($filters, $contactsByCustomer, $projectCounts, $haystack, $hasKind, $hasActive): bool {
    $id = (int) $row['id'];
    $contacts = $contactsByCustomer[$id] ?? [];
    if ($filters['q'] !== '') {
        $hay = $haystack($row, $contacts);
        foreach (preg_split('/\s+/u', mb_strtolower($filters['q'])) as $token) {
            if ($token !== '' && !str_contains($hay, $token)) {
                return false;
            }
        }
    }
    $level = (string) ($row['org_level'] ?? '');
    if ($filters['level'] === 'kunde' && $level !== '') {
        return false;
    }
    if (in_array($filters['level'], ['genossenschaft', 'privatperson', 'weg', 'top'], true) && $level !== $filters['level']) {
        return false;
    }
    if ($filters['status'] !== '' && (string) ($row['status'] ?? '') !== $filters['status']) {
        return false;
    }
    if ($filters['type'] !== '' && (string) ($row['customer_type'] ?? 'private') !== $filters['type']) {
        return false;
    }
    if ($filters['assigned'] !== '' && (string) ($row['assigned_to'] ?? '') !== $filters['assigned']) {
        return false;
    }
    if ($filters['district'] !== '' && (string) ($row['district'] ?? '') !== $filters['district']) {
        return false;
    }
    if ($filters['city'] !== '' && (string) ($row['city'] ?? '') !== $filters['city']) {
        return false;
    }
    if ($filters['zip'] !== '' && (string) ($row['zip_code'] ?? '') !== $filters['zip']) {
        return false;
    }
    if ($filters['country'] !== '' && (string) ($row['country'] ?? '') !== $filters['country']) {
        return false;
    }
    if ($filters['prefix'] !== '' && (string) ($row['org_prefix'] ?? '') !== $filters['prefix']) {
        return false;
    }
    if ($filters['salutation'] !== '' && (string) ($row['salutation'] ?? '') !== $filters['salutation']) {
        return false;
    }
    $hasEmail = trim((string) ($row['email'] ?? '')) !== '';
    if ($filters['email'] === '1' && !$hasEmail) {
        return false;
    }
    if ($filters['email'] === '0' && $hasEmail) {
        return false;
    }
    $hasPhone = trim((string) ($row['phone'] ?? '')) !== '' || trim((string) ($row['mobile'] ?? '')) !== '';
    if ($filters['phone'] === '1' && !$hasPhone) {
        return false;
    }
    if ($filters['phone'] === '0' && $hasPhone) {
        return false;
    }
    $activeContacts = 0;
    $inactiveContacts = 0;
    $tenants = 0;
    $partners = 0;
    foreach ($contacts as $contact) {
        $active = !$hasActive || (int) ($contact['is_active'] ?? 1) === 1;
        if ($active) {
            $activeContacts++;
        } else {
            $inactiveContacts++;
        }
        if ($hasKind && ($contact['contact_kind'] ?? '') === 'mieter') {
            $tenants++;
        } elseif (($contact['contact_kind'] ?? '') !== 'eigentuemer') {
            $partners++;
        }
    }
    $contactCount = count($contacts);
    if ($filters['contacts'] === 'with' && $contactCount === 0) {
        return false;
    }
    if ($filters['contacts'] === 'without' && $contactCount > 0) {
        return false;
    }
    if ($filters['contacts'] === 'mieter' && $tenants === 0) {
        return false;
    }
    if ($filters['contacts'] === 'ansprechpartner' && $partners === 0) {
        return false;
    }
    if ($filters['contacts'] === 'inactive' && $inactiveContacts === 0) {
        return false;
    }
    if ($filters['contacts'] === 'active' && $activeContacts === 0) {
        return false;
    }
    $projects = $projectCounts[$id] ?? 0;
    if ($filters['projects'] === 'with' && $projects === 0) {
        return false;
    }
    if ($filters['projects'] === 'without' && $projects > 0) {
        return false;
    }
    return true;
};

$filterActive = implode('', $filters) !== '';
$matched = [];
foreach ($rows as $row) {
    if ($matches($row)) {
        $matched[(int) $row['id']] = true;
    }
}
$visible = $matched;
foreach (array_keys($matched) as $id) {
    $guard = 0;
    $parentId = (int) ($byId[$id]['parent_id'] ?? 0);
    while ($parentId > 0 && isset($byId[$parentId]) && $guard < 30) {
        $visible[$parentId] = true;
        $parentId = (int) ($byId[$parentId]['parent_id'] ?? 0);
        $guard++;
    }
}

$byParent = [];
foreach ($rows as $row) {
    $id = (int) $row['id'];
    if (!isset($visible[$id])) {
        continue;
    }
    $parentId = (int) ($row['parent_id'] ?? 0);
    if ($parentId === $id || !isset($visible[$parentId])) {
        $parentId = 0;
    }
    $byParent[$parentId][] = $row;
}
$levelOrder = ['genossenschaft' => 0, 'privatperson' => 0, 'weg' => 1, 'top' => 2];
foreach ($byParent as &$siblings) {
    usort($siblings, static function (array $a, array $b) use ($levelOrder): int {
        $la = $levelOrder[$a['org_level'] ?? ''] ?? 3;
        $lb = $levelOrder[$b['org_level'] ?? ''] ?? 3;
        if ($la !== $lb) {
            return $la <=> $lb;
        }
        return strcasecmp(Sorglos24::customerLabel($a), Sorglos24::customerLabel($b));
    });
}
unset($siblings);

$hasMatchBelow = static function (int $id) use (&$hasMatchBelow, $byParent, $matched): bool {
    foreach ($byParent[$id] ?? [] as $child) {
        $childId = (int) $child['id'];
        if (isset($matched[$childId]) || $hasMatchBelow($childId)) {
            return true;
        }
    }
    return false;
};

$statusLabels = ['active' => 'Aktiv', 'inactive' => 'Inaktiv', 'prospect' => 'Interessent'];
$h = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
};

$render = static function (int $parentId) use (&$render, $byParent, $contactsByCustomer, $projectCounts, $matched, $filterActive, $hasMatchBelow, $statusLabels, $hasKind, $hasActive, $haystack, $h): void {
    foreach ($byParent[$parentId] ?? [] as $row) {
        $id = (int) $row['id'];
        $levelKey = (string) ($row['org_level'] ?? '');
        $level = Sorglos24::LEVELS[$levelKey] ?? 'Kunde';
        $contacts = $contactsByCustomer[$id] ?? [];
        $children = $byParent[$id] ?? [];
        $isMatch = isset($matched[$id]);
        $open = $filterActive && ($isMatch || $hasMatchBelow($id));
        $address = trim(implode(' ', array_filter([
            trim((string) ($row['street'] ?? '')),
            trim((string) ($row['house_number'] ?? '')),
        ])));
        $place = trim(implode(' ', array_filter([
            trim((string) ($row['zip_code'] ?? '')),
            trim((string) ($row['city'] ?? '')),
        ])));
        $topLabel = trim((string) ($row['top_label'] ?? ''));
        if ($topLabel !== '' && !preg_match('/^top\b/iu', $topLabel)) {
            $topLabel = 'Top ' . $topLabel;
        }
        $addressLine = implode(', ', array_filter([
            $address,
            $topLabel,
            $place,
            trim((string) ($row['district'] ?? '')),
        ]));
        $assigned = trim(((string) ($row['assigned_last_name'] ?? '')) . ', ' . ((string) ($row['assigned_first_name'] ?? '')), ' ,');
        $search = $haystack($row, $contacts);
        echo '<article class="ctile ctile--' . $h($levelKey !== '' ? $levelKey : 'kunde') . ($isMatch || !$filterActive ? '' : ' ctile--path') . ($open ? ' is-open' : '') . '"';
        echo ' data-id="' . $id . '" data-parent="' . (int) ($row['parent_id'] ?? 0) . '" data-search="' . $h($search) . '">';
        echo '<div class="ctile-head">';
        echo '<button type="button" class="ctile-toggle" aria-expanded="' . ($open ? 'true' : 'false') . '" aria-label="Auf- oder zuklappen">';
        echo '<span class="ctile-chevron" aria-hidden="true"></span></button>';
        echo '<div class="ctile-main">';
        echo '<div class="ctile-kicker">';
        echo '<span class="ctile-badge">' . $h($level) . '</span>';
        if (!$isMatch && $filterActive) {
            echo '<span class="ctile-path">Pfad zum Treffer</span>';
        }
        echo '<span class="status-badge status-' . $h((string) ($row['status'] ?? 'active')) . '">' . $h($statusLabels[$row['status'] ?? ''] ?? (string) ($row['status'] ?? '')) . '</span>';
        echo '</div>';
        echo '<h2>' . $h(Sorglos24::customerLabel($row)) . '</h2>';
        echo '<p class="ctile-meta">';
        $meta = array_filter([
            trim((string) ($row['customer_number'] ?? '')),
            $addressLine,
            trim((string) ($row['email'] ?? '')),
            trim((string) ($row['phone'] ?? '')) !== '' ? trim((string) $row['phone']) : trim((string) ($row['mobile'] ?? '')),
        ]);
        echo $h($meta ? implode(' · ', $meta) : 'Keine Adresse hinterlegt');
        echo '</p></div>';
        echo '<div class="ctile-side">';
        echo '<span class="ctile-count">' . count($children) . ' darunter</span>';
        echo '<span class="ctile-count">' . count($contacts) . ' Kontakte</span>';
        echo '<span class="ctile-count">' . (int) ($projectCounts[$id] ?? 0) . ' Projekte</span>';
        echo '<a class="btn btn-secondary btn-sm" href="view.php?id=' . $id . '">Ansehen</a>';
        echo '<a class="btn btn-primary btn-sm" href="form.php?id=' . $id . '">Bearbeiten</a>';
        echo '</div></div>';
        echo '<div class="ctile-panel"' . ($open ? '' : ' hidden') . '>';
        echo '<dl class="ctile-facts">';
        $facts = [
            'Präfix' => (string) ($row['org_prefix'] ?? ''),
            'Typ' => (($row['customer_type'] ?? 'private') === 'b2b') ? 'Gewerbe' : 'Privat',
            'Ansprechpartner' => (string) ($row['contact_person'] ?? ''),
            'E-Mail' => (string) ($row['email'] ?? ''),
            'Telefon' => (string) ($row['phone'] ?? ''),
            'Mobil' => (string) ($row['mobile'] ?? ''),
            'Stiege' => (string) ($row['staircase'] ?? ''),
            'Stockwerk' => (string) ($row['floor_label'] ?? ''),
            'Bezirk' => (string) ($row['district'] ?? ''),
            'Land' => (string) ($row['country'] ?? ''),
            'Zugewiesen' => $assigned,
        ];
        foreach ($facts as $label => $value) {
            if (trim($value) === '') {
                continue;
            }
            echo '<div><dt>' . $h($label) . '</dt><dd>' . $h($value) . '</dd></div>';
        }
        echo '</dl>';
        if ($contacts) {
            echo '<ul class="ctile-contacts">';
            foreach ($contacts as $contact) {
                $name = trim(((string) ($contact['first_name'] ?? '')) . ' ' . ((string) ($contact['last_name'] ?? '')));
                $kind = Sorglos24::contactKindLabel((string) ($contact['contact_kind'] ?? ''));
                $inactive = $hasActive && (int) ($contact['is_active'] ?? 1) === 0;
                $reach = implode(' · ', array_filter([
                    trim((string) ($contact['email'] ?? '')),
                    trim((string) ($contact['phone'] ?? '')),
                    trim((string) ($contact['mobile'] ?? '')),
                    trim((string) ($contact['position'] ?? '')),
                ]));
                echo '<li><strong>' . $h($name !== '' ? $name : 'Ohne Namen') . '</strong> ';
                echo '<span class="hint">' . $h($kind) . ($inactive ? ' · inaktiv' : '') . '</span>';
                if ($reach !== '') {
                    echo '<br><span class="hint">' . $h($reach) . '</span>';
                }
                echo '</li>';
            }
            echo '</ul>';
        }
        if ($children) {
            echo '<div class="ctile-kids">';
            $render($id);
            echo '</div>';
        }
        echo '</div></article>';
    }
};

$select = static function (string $name, string $label, array $choices, string $current) use ($h): void {
    echo '<label class="ctree-field"><span>' . $h($label) . '</span><select name="' . $h($name) . '">';
    echo '<option value="">Alle</option>';
    foreach ($choices as $value => $text) {
        $optionValue = is_int($value) ? (string) $text : (string) $value;
        $optionText = (string) $text;
        if (is_int($value)) {
            $optionValue = (string) $text;
        }
        echo '<option value="' . $h($optionValue) . '"' . ($current === $optionValue ? ' selected' : '') . '>' . $h($optionText) . '</option>';
    }
    echo '</select></label>';
};
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kundenbaum</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .ctree-filters { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 10px 12px; align-items: end; }
        .ctree-filters .ctree-field { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
        .ctree-filters .ctree-field span { font-size: 12px; color: var(--text-muted); }
        .ctree-filters input, .ctree-filters select { width: 100%; padding: 8px 10px; border: 1px solid var(--border-color); border-radius: var(--radius-sm); font-size: 14px; background: #fff; }
        .ctree-filters .ctree-search { grid-column: 1 / -1; }
        .ctree-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
        .ctree-toolbar { display: flex; justify-content: space-between; gap: 12px; align-items: center; margin: 4px 0 14px; }
        .ctree-toolbar p { margin: 0; color: var(--text-muted); }
        .ctree { display: flex; flex-direction: column; gap: 12px; }
        .ctile { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: var(--radius-lg); box-shadow: var(--shadow-sm); overflow: hidden; }
        .ctile--path { opacity: .72; }
        .ctile-head { display: flex; gap: 12px; align-items: flex-start; padding: 14px 16px; }
        .ctile-toggle { width: 36px; height: 36px; border: 1px solid var(--border-color); background: #f8fafc; border-radius: 10px; cursor: pointer; flex: 0 0 auto; }
        .ctile-chevron { display: block; width: 8px; height: 8px; margin: 0 auto; border-right: 2px solid #334155; border-bottom: 2px solid #334155; transform: rotate(-45deg); }
        .ctile.is-open > .ctile-head .ctile-chevron { transform: rotate(45deg); margin-top: -2px; }
        .ctile-main { flex: 1; min-width: 0; }
        .ctile-main h2 { font-size: 1.05rem; margin: 4px 0; line-height: 1.3; }
        .ctile-kicker, .ctile-side, .ctile-meta { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .ctile-meta { color: var(--text-muted); font-size: 13px; }
        .ctile-badge { font-size: 12px; font-weight: 700; letter-spacing: .02em; padding: 2px 8px; border-radius: 999px; background: #e0e7ff; color: #3730a3; }
        .ctile--weg > .ctile-head .ctile-badge { background: #ccfbf1; color: #0f766e; }
        .ctile--top > .ctile-head .ctile-badge { background: #fef3c7; color: #92400e; }
        .ctile--kunde > .ctile-head .ctile-badge { background: #f1f5f9; color: #334155; }
        .ctile-path { font-size: 12px; color: var(--text-muted); }
        .ctile-side { flex-direction: column; align-items: flex-end; }
        .ctile-count { font-size: 12px; color: var(--text-muted); }
        .ctile-panel { padding: 0 16px 16px 64px; }
        .ctile-facts { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 8px 16px; margin: 0 0 12px; }
        .ctile-facts dt { font-size: 12px; color: var(--text-muted); }
        .ctile-facts dd { margin: 0; }
        .ctile-contacts { list-style: none; padding: 0; margin: 0 0 12px; display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 8px; }
        .ctile-contacts li { background: #f8fafc; border-radius: 8px; padding: 8px 10px; }
        .ctile-kids { display: flex; flex-direction: column; gap: 10px; }
        .btn-sm { padding: 6px 10px; font-size: 13px; }
        @media (max-width: 800px) {
            .ctile-head, .ctile-side { flex-direction: column; align-items: stretch; }
            .ctile-panel { padding-left: 16px; }
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <div>
            <h1>Kundenbaum</h1>
            <p class="hint" style="margin:0;">Genossenschaften und Privatpersonen stehen nebeneinander. WEG und Tops nur unter einer Genossenschaft.</p>
        </div>
        <div>
            <a href="index.php" class="btn btn-secondary">← Kunden</a>
            <a href="form.php" class="btn btn-primary">+ Neuer Kunde</a>
        </div>
    </div>

    <form class="filter-bar" method="get" action="tree.php" id="ctree-form">
        <div class="ctree-filters">
            <label class="ctree-field ctree-search">
                <span>Suche</span>
                <input type="search" id="ctree-q" name="q" value="<?php echo $h($filters['q']); ?>" placeholder="Name, Nummer, Präfix, Adresse, Top, Bezirk, E-Mail, Telefon, Kontakt, Mieter">
            </label>
            <?php
            $select('level', 'Ebene', [
                'genossenschaft' => 'Genossenschaft',
                'privatperson' => 'Privatperson',
                'weg' => 'WEG',
                'top' => 'Top',
                'kunde' => 'normaler Kunde',
            ], $filters['level']);
            $select('status', 'Status', $statusLabels, $filters['status']);
            $select('type', 'Kundentyp', ['private' => 'Privat', 'b2b' => 'Gewerbe'], $filters['type']);
            $assignedChoices = [];
            foreach ($users as $user) {
                $assignedChoices[(string) $user['id']] = trim($user['last_name'] . ', ' . $user['first_name']);
            }
            $select('assigned', 'Mitarbeiter', $assignedChoices, $filters['assigned']);
            $select('district', 'Bezirk', array_combine($options['district'], $options['district']) ?: [], $filters['district']);
            $select('city', 'Ort', array_combine($options['city'], $options['city']) ?: [], $filters['city']);
            $select('zip', 'PLZ', array_combine($options['zip'], $options['zip']) ?: [], $filters['zip']);
            $select('country', 'Land', array_combine($options['country'], $options['country']) ?: [], $filters['country']);
            $select('prefix', 'Präfix', array_combine($options['prefix'], $options['prefix']) ?: [], $filters['prefix']);
            $select('salutation', 'Anrede', array_combine($options['salutation'], $options['salutation']) ?: [], $filters['salutation']);
            $select('email', 'E-Mail', ['1' => 'mit E-Mail', '0' => 'ohne E-Mail'], $filters['email']);
            $select('phone', 'Telefon', ['1' => 'mit Telefon', '0' => 'ohne Telefon'], $filters['phone']);
            $select('contacts', 'Kontakte', [
                'with' => 'mit Kontakten',
                'without' => 'ohne Kontakte',
                'mieter' => 'mit Mietern',
                'ansprechpartner' => 'mit Ansprechpartnern',
                'inactive' => 'mit inaktiven Kontakten',
                'active' => 'mit aktiven Kontakten',
            ], $filters['contacts']);
            $select('projects', 'Projekte', ['with' => 'mit Projekten', 'without' => 'ohne Projekte'], $filters['projects']);
            ?>
        </div>
        <div class="ctree-actions">
            <button type="submit" class="btn btn-secondary">Filtern</button>
            <a href="tree.php" class="btn btn-link">Zurücksetzen</a>
            <button type="button" class="btn btn-secondary" id="ctree-open">Alle aufklappen</button>
            <button type="button" class="btn btn-secondary" id="ctree-close">Alle zuklappen</button>
        </div>
    </form>

    <div class="ctree-toolbar">
        <p><?php echo count($matched); ?> Treffer<?php echo $filterActive ? ', ' . count($visible) . ' Kacheln inklusive Pfad' : ' im Baum'; ?> von <?php echo count($rows); ?> Kunden.</p>
    </div>

    <?php if ($rows === []): ?>
        <div class="alert alert-info">Noch keine Kunden. Legen Sie eine Genossenschaft an und hängen Sie WEG und Tops darunter.</div>
    <?php elseif ($visible === []): ?>
        <div class="alert alert-info">Keine Kunden für diese Suche oder Filter.</div>
    <?php else: ?>
        <div class="ctree" id="ctree">
            <?php $render(0); ?>
        </div>
        <div class="alert alert-info" id="ctree-live-empty" hidden>Keine Kachel enthält diese Suche.</div>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
<script>
(function () {
    var root = document.getElementById('ctree');
    if (!root) return;
    function tiles() { return Array.prototype.slice.call(root.querySelectorAll('.ctile')); }
    function setOpen(tile, open) {
        tile.classList.toggle('is-open', open);
        var panel = tile.querySelector(':scope > .ctile-panel');
        var button = tile.querySelector(':scope > .ctile-head .ctile-toggle');
        if (panel) panel.hidden = !open;
        if (button) button.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    root.addEventListener('click', function (event) {
        var button = event.target.closest('.ctile-toggle');
        if (!button || !root.contains(button)) return;
        var tile = button.closest('.ctile');
        setOpen(tile, !tile.classList.contains('is-open'));
    });
    document.getElementById('ctree-open').addEventListener('click', function () {
        tiles().forEach(function (tile) { setOpen(tile, true); });
    });
    document.getElementById('ctree-close').addEventListener('click', function () {
        tiles().forEach(function (tile) { setOpen(tile, false); });
    });
    var input = document.getElementById('ctree-q');
    var empty = document.getElementById('ctree-live-empty');
    input.addEventListener('input', function () {
        var query = input.value.trim().toLowerCase();
        var tokens = query.split(/\s+/).filter(Boolean);
        var all = tiles();
        var byId = {};
        all.forEach(function (tile) { byId[tile.getAttribute('data-id')] = tile; });
        if (!tokens.length) {
            all.forEach(function (tile) { tile.hidden = false; });
            if (empty) empty.hidden = true;
            return;
        }
        var hits = {};
        all.forEach(function (tile) {
            var hay = (tile.getAttribute('data-search') || '').toLowerCase();
            var ok = tokens.every(function (token) { return hay.indexOf(token) !== -1; });
            if (ok) hits[tile.getAttribute('data-id')] = true;
        });
        var visible = Object.assign({}, hits);
        Object.keys(hits).forEach(function (id) {
            var tile = byId[id];
            var guard = 0;
            while (tile && guard < 30) {
                var parentId = tile.getAttribute('data-parent');
                if (!parentId || parentId === '0' || !byId[parentId]) break;
                visible[parentId] = true;
                setOpen(byId[parentId], true);
                tile = byId[parentId];
                guard++;
            }
            setOpen(byId[id], true);
        });
        all.forEach(function (tile) {
            tile.hidden = !visible[tile.getAttribute('data-id')];
        });
        if (empty) empty.hidden = Object.keys(hits).length > 0;
    });
})();
</script>
</body>
</html>
