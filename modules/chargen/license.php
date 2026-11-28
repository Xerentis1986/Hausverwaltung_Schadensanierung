<?php
/**
 * Chargen – Lizenz / Testzeitraum
 */
declare(strict_types=1);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/License.php';
require_once __DIR__ . '/../../includes/module_license.php';

initDatabase();
Auth::requireLogin();

$moduleKey = 'chargen';
$theme = module_license_theme($moduleKey);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$theme['start_field']])) {
    $result = License::startModuleTrial($moduleKey);
    $param = $result['status'] === 'success' ? 'success' : 'error';
    header('Location: license.php?' . $param . '=' . urlencode((string) $result['message']));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$theme['reset_field']])) {
    if (!Auth::isMasterUser()) {
        header('Location: license.php?error=' . urlencode('Keine Berechtigung für diese Aktion.'));
        exit;
    }
    $result = License::resetModuleTrial($moduleKey);
    $param = $result['status'] === 'success' ? 'success' : 'error';
    header('Location: license.php?' . $param . '=' . urlencode((string) $result['message']));
    exit;
}

if (License::isModuleAccessible($moduleKey)) {
    header('Location: ' . $theme['redirect']);
    exit;
}

$info = License::getModuleInfo($moduleKey) ?? [];
$label = $info['label'] ?? 'Chargen- & Seriennummern';
$email = $info['contact_email'] ?? 'office@codekreativ.at';
$url = $info['contact_url'] ?? 'https://www.codekreativ.at';
$priceLabel = $info['price_label'] ?? '599 € einmalig';
$trialDays = License::getModuleTrialDays($moduleKey);
$trialStatus = License::getModuleTrialStatus($moduleKey);
$flashSuccess = trim((string) ($_GET['success'] ?? ''));
$flashError = trim((string) ($_GET['error'] ?? ''));
$canStartTrial = License::isLicensed() && ($trialStatus['state'] ?? '') === 'none';
$canResetTrial = Auth::isMasterUser()
    && in_array($trialStatus['state'] ?? '', ['active', 'expired'], true)
    && !License::isModuleLicensed($moduleKey);

$moduleTheme = 'chargen';
$startTrialField = $theme['start_field'];
$resetTrialField = $theme['reset_field'];
$brandHtml = $theme['brand_html'];
$brandSubtitle = $theme['subtitle'];
$priceDisplay = module_license_price_display($info, $priceLabel);
$priceNote = $theme['price_note'];
$trialIntro = $theme['trial_intro'];
$trialBullets = module_license_apply_price_placeholders($theme['trial_bullets'], $priceLabel);
$purchaseIntro = str_replace('{price}', htmlspecialchars($priceLabel, ENT_QUOTES, 'UTF-8'), (string) $theme['purchase_intro']);
$mailSubject = $theme['mail_subject'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lizenz – <?php echo htmlspecialchars($label); ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../../assets/css/module_license.css">
    <link rel="stylesheet" href="assets/chargen.css">
</head>
<body class="module-license-page <?php echo htmlspecialchars($theme['class']); ?>">
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <?php include __DIR__ . '/../../templates/partials/module_license_page.php'; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
