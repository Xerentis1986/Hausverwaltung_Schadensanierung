<?php
/**
 * Wird bei aktiven Modulen von ModuleManager::boot() geladen.
 */
$hookFile = dirname(__DIR__, 2) . '/core/Module/Hook.php';
if (!is_file($hookFile)) {
    return;
}
require_once $hookFile;

Hook::addFilter('module_permission_catalog', static function (array $catalog) {
    if (!isset($catalog['preispflege'])) {
        $catalog['preispflege'] = 'Preispflege';
    }
    return $catalog;
});
