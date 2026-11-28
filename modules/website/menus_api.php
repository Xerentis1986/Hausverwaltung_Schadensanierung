<?php
declare(strict_types=1);

require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$menuId = (int) ($_GET['menu_id'] ?? $_POST['menu_id'] ?? 0);

if ($action === 'reorder' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    $ids = is_array($data['order'] ?? null) ? $data['order'] : [];
    if ($menuId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'menu_id fehlt']);
        exit;
    }
    WebsiteCms::reorderMenuItems($menuId, $ids);
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'save_tree' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    $tree = is_array($data['tree'] ?? null) ? $data['tree'] : [];
    if ($menuId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'menu_id fehlt']);
        exit;
    }
    WebsiteCms::saveMenuTreeFromNested($menuId, $tree);
    echo json_encode(['ok' => true]);
    exit;
}

echo json_encode(['ok' => false, 'message' => 'Unbekannte Aktion']);
