<?php
/**
 * Zurück-Navigation: ?return=… merkt sich die vorherige Seite.
 */

function nav_return_sanitize(?string $url, string $fallback = 'index.php'): string
{
    $url = trim((string)$url);
    if ($url === '') {
        return $fallback;
    }
    if (preg_match('#^(javascript|data|vbscript):#i', $url)) {
        return $fallback;
    }
    if (preg_match('#^https?://#i', $url) || str_starts_with($url, '//')) {
        return $fallback;
    }
    if (str_contains($url, "\0") || str_contains($url, "\r") || str_contains($url, "\n")) {
        return $fallback;
    }
    return $url;
}

function nav_return_current(): string
{
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    if ($uri === '') {
        return '';
    }
    return nav_return_sanitize($uri, '');
}

function nav_return_from_request(string $fallback = 'index.php'): string
{
    $raw = $_POST['return'] ?? $_GET['return'] ?? '';
    if (is_string($raw) && trim($raw) !== '') {
        return nav_return_sanitize($raw, $fallback);
    }
    return $fallback;
}

function nav_return_param(?string $url = null): string
{
    $url = nav_return_sanitize($url ?? nav_return_current(), '');
    if ($url === '') {
        return '';
    }
    return 'return=' . rawurlencode($url);
}

function nav_return_append(string $href, ?string $returnUrl = null): string
{
    $param = nav_return_param($returnUrl);
    if ($param === '') {
        return $href;
    }
    return $href . (str_contains($href, '?') ? '&' : '?') . $param;
}

function nav_return_href(string $fallback = 'index.php'): string
{
    return htmlspecialchars(nav_return_from_request($fallback), ENT_QUOTES, 'UTF-8');
}

function nav_return_hidden_input(): string
{
    $ret = nav_return_sanitize($_GET['return'] ?? '', '');
    if ($ret === '') {
        return '';
    }
    return '<input type="hidden" name="return" value="' . htmlspecialchars($ret, ENT_QUOTES, 'UTF-8') . '">';
}

function nav_redirect(string $url, ?string $preserveReturn = null): void
{
    $ret = $preserveReturn ?? ($_POST['return'] ?? $_GET['return'] ?? '');
    $ret = nav_return_sanitize($ret, '');
    if ($ret !== '') {
        $url = nav_return_append($url, $ret);
    }
    header('Location: ' . $url);
    exit;
}

/**
 * Nach Speichern: zur Detailansicht (mit return) oder Listenübersicht.
 */
function nav_redirect_after_save(
    string $viewScript,
    ?int $entityId,
    string $indexUrl,
    string $successMsg,
    bool $isEdit
): void {
    $encodedSuccess = rawurlencode($successMsg);
    if ($entityId && ($isEdit || nav_return_sanitize($_POST['return'] ?? $_GET['return'] ?? '', '') !== '')) {
        nav_redirect($viewScript . '?id=' . $entityId . '&success=' . $encodedSuccess);
    }
    header('Location: ' . $indexUrl . '?success=' . $encodedSuccess);
    exit;
}
