<?php
/**
 * AVV-Vorlage als PDF.
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/privacy.class.php';

initDatabase();
Auth::requireLogin();
Auth::requireAdmin();
PrivacyService::downloadAvvPdf();
