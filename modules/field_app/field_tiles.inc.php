<?php
/**
 * Field-App-Kacheln (gemeinsames Partial)
 *
 * @var array<int, array{id:string,label:string,icon:string,href:string,sort:int}> $fieldTiles
 */
if (empty($fieldTiles)) {
    echo '<p class="hint">Keine Module für diese Rolle freigeschaltet. Bitte unter Einstellungen → Module aktivieren.</p>';
    return;
}
?>
<div class="field-tiles">
    <?php foreach ($fieldTiles as $tile): ?>
        <a href="<?php echo htmlspecialchars((string) ($tile['href'] ?? '')); ?>" class="field-tile">
            <span class="field-tile-icon"><?php echo ui_icon_svg((string) ($tile['icon'] ?? 'list'), 32); ?></span>
            <strong><?php echo htmlspecialchars((string) ($tile['label'] ?? '')); ?></strong>
        </a>
    <?php endforeach; ?>
</div>
