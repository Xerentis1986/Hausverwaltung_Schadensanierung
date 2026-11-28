<?php
require_once dirname(__DIR__, 3) . '/core/Module/Hook.php';

Hook::addFilter('module_permission_catalog', function (array $catalog) {
    if (!isset($catalog['pdf_templates'])) {
        $catalog['pdf_templates'] = 'PDF-Vorlagen';
    }
    return $catalog;
});
