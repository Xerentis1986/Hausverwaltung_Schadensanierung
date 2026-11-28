<?php
require __DIR__ . '/../modules/hausverwaltung/public_boot.php';
$account = Hv::requirePortal(['eigentuemer', 'mieter']);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_pub_check();
        $unitId = (int) ($account['unit_id'] ?? 0);
        $wegId = (int) ($account['weg_id'] ?? 0);
        $scope = $unitId;
        if ($account['hv_role'] === 'eigentuemer' && (($_POST['scope'] ?? '') === 'weg')) {
            $scope = $wegId;
        }
        if ($scope <= 0) {
            $scope = $wegId > 0 ? $wegId : $unitId;
        }
        if ($scope <= 0) {
            throw new Exception('Ihrem Konto ist noch kein Top oder keine WEG zugeordnet. Bitte die Verwaltung kontaktieren.');
        }
        $id = Hv::createCase([
            'kind' => (string) ($_POST['kind'] ?? 'schaden'),
            'title' => (string) ($_POST['title'] ?? ''),
            'description' => (string) ($_POST['description'] ?? ''),
            'scope_id' => $scope,
            'unit_id' => $unitId,
            'weg_id' => $wegId,
            'reporter_role' => (string) $account['hv_role'],
            'reporter_account_id' => (int) $account['id'],
            'reporter_name' => (string) ($account['username'] ?? ''),
        ]);
        if (!empty($_FILES['photos']['name'])) {
            Hv::storeUploads($id, null, (string) $account['hv_role'], $_FILES['photos']);
        }
        header('Location: /hausportal/vorgang.php?id=' . $id);
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
$body = '<div class="card">';
if ($error !== '') {
    $body .= '<p class="err">' . hv_pub_h($error) . '</p>';
}
$unitId = (int) ($account['unit_id'] ?? 0);
$wegId = (int) ($account['weg_id'] ?? 0);
if ($unitId <= 0 && $wegId <= 0) {
    $body .= '<p class="err">Ihrem Konto ist noch kein Top oder keine WEG zugeordnet. Bitte die Verwaltung kontaktieren.</p></div>';
    hv_pub_page('Anliegen', 'Schaden, Wunsch oder Nachricht', $body);
    exit;
}
$body .= '<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . hv_pub_h(hv_pub_csrf()) . '">';
$body .= '<label>Anliegen</label><select name="kind">';
foreach (Hv::KINDS as $key => $label) {
    $body .= '<option value="' . hv_pub_h($key) . '">' . hv_pub_h($label) . '</option>';
}
$body .= '</select>';
if ($account['hv_role'] === 'eigentuemer' && $unitId > 0 && $wegId > 0) {
    $body .= '<label>Betrifft</label><select name="scope"><option value="unit">Meine Einheit</option><option value="weg">Gemeinsame Teile der WEG</option></select>';
}
$body .= '<label>Überschrift</label><input name="title" required>';
$body .= '<label>Beschreibung</label><textarea name="description" rows="4" required></textarea>';
$body .= '<label>Fotos</label><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple>';
$body .= '<button type="submit">Senden</button></form></div>';
hv_pub_page('Anliegen', 'Schaden, Wunsch oder Nachricht', $body);
