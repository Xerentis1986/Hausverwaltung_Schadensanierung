<?php
/**
 * Artikelsuche für Pool-Konfigurator (CMS-Zugriff + gleiche API wie Angebote)
 */
require_once __DIR__ . '/../website/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';

initDatabase();
cms_require_access();

require __DIR__ . '/../offers/article_search.php';
