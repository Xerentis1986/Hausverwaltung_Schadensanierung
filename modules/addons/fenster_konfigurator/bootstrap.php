<?php

require_once dirname(__DIR__, 3) . '/core/Module/Hook.php';



Hook::addFilter('module_permission_catalog', function (array $catalog) {

    if (!isset($catalog['fenster_konfigurator'])) {

        $catalog['fenster_konfigurator'] = 'Fenster & Beschattung';

    }

    return $catalog;

});



Hook::addAction('document_items_extra_buttons', function (array $ctx) {

    if (!class_exists('ModuleManager') || !ModuleManager::isActive('fenster_konfigurator')) {

        return;

    }



    echo '<button type="button" class="btn btn-info" onclick="openFensterKonfiguratorModal()">🪟 Fenster / Beschattung</button>';

});



Hook::addAction('document_items_modals', function () {

    if (!class_exists('ModuleManager') || !ModuleManager::isActive('fenster_konfigurator')) {

        return;

    }



    require_once __DIR__ . '/includes/FensterKonfigurator.php';

    FensterKonfigurator::ensureSchema();

    FensterKonfigurator::seedCatalogIfEmpty();

    include __DIR__ . '/includes/document_modal.php';

});



Hook::addAction('document_items_assets', function () {

    if (!class_exists('ModuleManager') || !ModuleManager::isActive('fenster_konfigurator')) {

        return;

    }



    $base = '../addons/fenster_konfigurator/assets';

    echo '<link rel="stylesheet" href="' . htmlspecialchars($base) . '/fenster-konfigurator.css">' . "\n";

    echo '<script>window.FK_DOC_CONFIG = { apiBase: "../addons/fenster_konfigurator/api.php" };</script>' . "\n";

    echo '<script src="' . htmlspecialchars($base) . '/fenster-sash-ui.js"></script>' . "\n";

    echo '<script src="' . htmlspecialchars($base) . '/fenster-document.js"></script>' . "\n";

});

