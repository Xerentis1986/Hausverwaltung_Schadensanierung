<?php
/**
 * Massenaktion: Artikel als Webshop-Artikel markieren / entfernen
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/article.class.php';

Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

initDatabase();

$action = (string) ($_POST['action'] ?? '');
$returnQuery = trim((string) ($_POST['return_query'] ?? ''));
$redirect = 'index.php' . ($returnQuery !== '' ? '?' . $returnQuery : '');

if (!Article::supportsWebshop()) {
    header('Location: ' . $redirect . ($returnQuery !== '' ? '&' : '?') . 'error=' . urlencode('Webshop-Funktion fehlt (DB-Update 2.43.0).'));
    exit;
}

$enable = null;
if (in_array($action, ['enable_selected', 'enable_filtered', 'enable_all'], true)) {
    $enable = true;
} elseif (in_array($action, ['disable_selected', 'disable_filtered', 'disable_all'], true)) {
    $enable = false;
}

if ($enable === null) {
    header('Location: ' . $redirect . ($returnQuery !== '' ? '&' : '?') . 'error=' . urlencode('Unbekannte Aktion.'));
    exit;
}

$result = ['success' => false, 'message' => 'Aktion fehlgeschlagen.'];

if ($action === 'enable_selected' || $action === 'disable_selected') {
    $selectScope = (string) ($_POST['select_scope'] ?? '');
    if ($selectScope === 'all_stamm') {
        $result = Article::setWebshopByFilters([], $enable);
    } else {
        $ids = $_POST['article_ids'] ?? [];
        if (!is_array($ids)) {
            $ids = [];
        }
        $result = Article::setWebshopBulk($ids, $enable);
    }
} elseif ($action === 'enable_filtered' || $action === 'disable_filtered') {
    $filters = [
        'search' => trim((string) ($_POST['filter_search'] ?? '')),
        'category_id' => (int) ($_POST['filter_category_id'] ?? 0) ?: null,
        'supplier_id' => (int) ($_POST['filter_supplier_id'] ?? 0) ?: null,
        'hauptwarengruppe' => trim((string) ($_POST['filter_hauptwarengruppe'] ?? '')),
        'is_active' => isset($_POST['filter_is_active']) && $_POST['filter_is_active'] !== '' ? $_POST['filter_is_active'] : null,
        'low_stock' => !empty($_POST['filter_low_stock']) ? true : null,
        'is_webshop' => isset($_POST['filter_is_webshop']) && $_POST['filter_is_webshop'] !== '' ? $_POST['filter_is_webshop'] : null,
    ];
    $result = Article::setWebshopByFilters($filters, $enable);
} elseif ($action === 'enable_all' || $action === 'disable_all') {
    $result = Article::setWebshopByFilters([], $enable);
}

$sep = strpos($redirect, '?') !== false ? '&' : '?';
if (!empty($result['success'])) {
    header('Location: ' . $redirect . $sep . 'success=' . urlencode((string) ($result['message'] ?? 'Gespeichert.')));
    exit;
}

header('Location: ' . $redirect . $sep . 'error=' . urlencode((string) ($result['message'] ?? 'Aktion fehlgeschlagen.')));
exit;
