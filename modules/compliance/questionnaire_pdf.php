<?php
/**
 * Fragebogen-/Betriebs-PDF aus Systemeinstellungen.
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/ops.class.php';

initDatabase();
Auth::requireLogin();
if (!Auth::isAdmin() && !Auth::isMasterUser()) {
    header('Location: ../../index.php?error=' . rawurlencode('Keine Berechtigung.'));
    exit;
}
OpsService::downloadQuestionnairePdf();
