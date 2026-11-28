<?php
/**
 * Wird bei jedem Request geladen, solange das Modul aktiv ist.
 * Hier Hooks registrieren (Actions & Filter).
 */

require_once dirname(__DIR__, 3) . '/core/Module/Hook.php';

Hook::addAction('modules_booted', function () {
    // Beispiel: Hook::doAction('my_event') an anderer Stelle im CRM auslösen
});

Hook::addFilter('module_permission_catalog', function (array $catalog) {
  return $catalog;
});
