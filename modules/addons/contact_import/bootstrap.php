<?php
require_once dirname(__DIR__, 3) . '/core/Module/Hook.php';

Hook::addFilter('module_permission_catalog', function (array $catalog) {
    if (!isset($catalog['contact_import'])) {
        $catalog['contact_import'] = 'Kontakt-Import (CSV)';
    }
    return $catalog;
});
