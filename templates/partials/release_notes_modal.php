<?php
/**
 * Modal: Neuerungen nach Login
 *
 * @var array{title:string,month:string,items:list<array{title:string,description:string,version?:string}>} $releaseNotes
 */
declare(strict_types=1);

require_once __DIR__ . '/../paths.php';
$r = crm_path_to_root();
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($r); ?>assets/css/release_notes.css">
<div id="release-notes-modal" class="erp-mail-modal release-notes-modal" hidden aria-hidden="true">
    <div class="erp-mail-modal-backdrop" data-release-notes-close></div>
    <div class="erp-mail-modal-dialog release-notes-dialog" role="dialog" aria-labelledby="release-notes-title">
        <header class="erp-mail-modal-header">
            <div>
                <h2 id="release-notes-title"><?php echo htmlspecialchars($releaseNotes['title']); ?></h2>
                <?php if (defined('CRM_RELEASE_VERSION')): ?>
                <p class="release-notes-date">Version <?php echo htmlspecialchars(CRM_RELEASE_VERSION); ?><?php if (!empty($releaseNotes['month'])): ?> · <?php echo htmlspecialchars($releaseNotes['month']); ?><?php endif; ?></p>
                <?php endif; ?>
            </div>
            <button type="button" class="btn btn-sm btn-secondary" data-release-notes-close aria-label="Schließen">✕</button>
        </header>
        <div class="release-notes-body">
            <p class="release-notes-intro">Folgende Funktionen wurden neu implementiert oder verbessert:</p>
            <ul class="release-notes-list">
                <?php foreach ($releaseNotes['items'] as $item): ?>
                <li class="release-notes-item">
                    <strong><?php echo htmlspecialchars($item['title']); ?></strong>
                    <?php if (!empty($item['version'])): ?>
                    <span class="release-notes-item-version">v<?php echo htmlspecialchars($item['version']); ?></span>
                    <?php endif; ?>
                    <span><?php echo htmlspecialchars($item['description']); ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <footer class="erp-mail-modal-footer release-notes-footer">
            <label class="erp-mail-check release-notes-dismiss">
                <input type="checkbox" id="release-notes-dismiss" value="1">
                Bei diesen Neuerungen nicht mehr anzeigen
            </label>
            <button type="button" class="btn btn-primary" id="release-notes-confirm">Verstanden</button>
        </footer>
    </div>
</div>
<script>
window.CRM_RELEASE_NOTES = {
    version: <?php echo json_encode(CRM_RELEASE_VERSION, JSON_UNESCAPED_UNICODE); ?>,
    month: <?php echo json_encode($releaseNotes['month'] ?? '', JSON_UNESCAPED_UNICODE); ?>,
    dismissUrl: <?php echo json_encode($r . 'modules/settings/dismiss_release_notes.php', JSON_UNESCAPED_UNICODE); ?>
};
</script>
<script src="<?php echo htmlspecialchars($r); ?>assets/js/release_notes.js"></script>
