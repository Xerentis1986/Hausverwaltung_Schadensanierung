<?php
/**
 * Projekt löschen
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/project.class.php';

Auth::requireLogin();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    header('Location: index.php?error=' . urlencode('Keine Projekt-ID angegeben'));
    exit;
}

$result = Project::delete($id);
if ($result['success']) {
    header('Location: index.php?success=' . urlencode($result['message']));
} else {
    header('Location: index.php?error=' . urlencode($result['message']));
}
exit;
