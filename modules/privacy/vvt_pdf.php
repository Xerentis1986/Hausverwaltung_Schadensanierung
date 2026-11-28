<?php
/**
 * Verzeichnis der Verarbeitungstätigkeiten als PDF.
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/privacy.class.php';
require_once __DIR__ . '/gdpr_ops.class.php';

initDatabase();
Auth::requireLogin();
Auth::requireAdmin();
GdprOps::downloadVvtPdf();
