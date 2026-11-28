<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/system_control.php';
require_once __DIR__ . '/hv.class.php';

initDatabase();
Auth::requireLogin();

function hv_h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function hv_csrf(): string
{
    return SystemControl::csrfToken();
}

function hv_check(): void
{
    if (!SystemControl::csrfCheck((string) ($_POST['csrf'] ?? ''))) {
        throw new Exception('Die Sitzung ist abgelaufen. Bitte das Formular erneut senden.');
    }
}

function hv_flash(string $type, string $message): void
{
    $_SESSION['hv_flash'] = [$type, $message];
}

function hv_secret(string $plain): void
{
    $_SESSION['hv_once_secret'] = $plain;
}

function hv_redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function hv_alerts(): void
{
    if (!empty($_SESSION['hv_flash']) && is_array($_SESSION['hv_flash'])) {
        [$type, $message] = $_SESSION['hv_flash'];
        unset($_SESSION['hv_flash']);
        $class = $type === 'err' ? 'alert-error' : 'alert-success';
        echo '<div class="alert ' . $class . '">' . hv_h($message) . '</div>';
    }
    if (!empty($_SESSION['hv_once_secret'])) {
        $secret = (string) $_SESSION['hv_once_secret'];
        unset($_SESSION['hv_once_secret']);
        echo '<div class="alert alert-success">Startpasswort, nur dieses eine Mal: <strong>' . hv_h($secret) . '</strong></div>';
    }
}

function hv_nav(string $active): void
{
    $items = [
        'index' => ['Übersicht', 'index.php'],
        'liegenschaften' => ['Liegenschaften', 'liegenschaften.php'],
        'einheit' => ['Einheiten', 'einheit.php'],
        'professionisten' => ['Professionisten', 'professionisten.php'],
        'portale' => ['Portale', 'portale.php'],
        'registrierungen' => ['Registrierungen', 'registrierungen.php'],
        'abrechnung' => ['Abrechnung', 'abrechnung.php'],
        'zahlungen' => ['Zahlungen', 'zahlungen.php'],
        'versammlung' => ['Versammlung', 'versammlung.php'],
        'schaeden' => ['Schäden', 'schaeden.php'],
    ];
    echo '<p>';
    foreach ($items as $key => $item) {
        $class = $key === $active ? 'btn btn-primary' : 'btn btn-secondary';
        echo '<a class="' . $class . '" href="' . hv_h($item[1]) . '" style="margin:0 6px 6px 0;">' . hv_h($item[0]) . '</a>';
    }
    echo '</p>';
}

function hv_begin(string $title): void
{
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . hv_h($title) . ' - MasterDesk</title><link rel="stylesheet" href="../../assets/css/style.css"></head><body>';
    include __DIR__ . '/../../templates/header.php';
    include __DIR__ . '/../../templates/navigation.php';
    echo '<main class="main-content"><div class="page-header"><h1>' . hv_h($title) . '</h1></div>';
}

function hv_end(): void
{
    echo '</main>';
    include __DIR__ . '/../../templates/footer.php';
    echo '</body></html>';
}

function hv_options(string $level): string
{
    require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
    $html = '';
    foreach (Hv::customersOf($level) as $row) {
        $html .= '<option value="' . (int) $row['id'] . '">' . hv_h(Sorglos24::customerLabel($row)) . '</option>';
    }
    return $html;
}
