<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/system_control.php';
require_once __DIR__ . '/hv.class.php';
require_once __DIR__ . '/hv_register.class.php';

initDatabase();

function hv_pub_h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function hv_pub_csrf(): string
{
    return SystemControl::csrfToken();
}

function hv_pub_check(): void
{
    if (!SystemControl::csrfCheck((string) ($_POST['csrf'] ?? ''))) {
        throw new Exception('Die Sitzung ist abgelaufen. Bitte das Formular erneut senden.');
    }
}

function hv_pub_page(string $title, string $hint, string $body): void
{
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="robots" content="noindex"><title>' . hv_pub_h($title) . '</title>';
    echo '<link rel="stylesheet" href="/assets/css/hv_portal.css"></head><body><div class="wrap">';
    echo '<header class="top"><div><h1>' . hv_pub_h($title) . '</h1><p>' . hv_pub_h($hint) . '</p></div>';
    $portal = Hv::currentPortal();
    if ($portal) {
        $home = $portal['hv_role'] === 'professionist' ? '/professionist/index.php' : '/hausportal/index.php';
        $out = $portal['hv_role'] === 'professionist' ? '/professionist/logout.php' : '/hausportal/logout.php';
        echo '<nav><a href="' . $home . '">Übersicht</a> <a href="' . $out . '">Abmelden</a></nav>';
    }
    echo '</header>' . $body . '</div></body></html>';
}
