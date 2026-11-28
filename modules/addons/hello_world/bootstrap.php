<?php
require_once dirname(__DIR__, 3) . '/core/Module/Hook.php';

Hook::addFilter('module_permission_catalog', function (array $catalog) {
    if (!isset($catalog['hello_world'])) {
        $catalog['hello_world'] = 'Hello World';
    }
    return $catalog;
});
