<?php
/**
 * Wartungs-Kennzahlen (gleiches Markup wie modules/maintenance/index.php).
 * Erwartet: $maintenanceStats (array mit today, overdue, this_week, active_equipment).
 * Optional: $maintenanceStatsCompact (bool) — dichtere Darstellung im Dashboard.
 * Optional: $maintenanceStatLinkPrefix (string) — z. B. '' oder 'modules/maintenance/'; wenn gesetzt, sind Kacheln klickbar.
 */
if (!isset($maintenanceStats) || !is_array($maintenanceStats)) {
    return;
}
$msCompact = !empty($maintenanceStatsCompact);
$msLinkP = isset($maintenanceStatLinkPrefix) ? (string)$maintenanceStatLinkPrefix : null;
$msStatLink = static function ($suffix) use ($msLinkP) {
    if ($msLinkP === null) {
        return null;
    }
    return htmlspecialchars($msLinkP . $suffix, ENT_QUOTES, 'UTF-8');
};
?>
<div class="dashboard-stats<?php echo $msCompact ? ' dashboard-stats--compact' : ''; ?>">
    <?php if ($href = $msStatLink('reminders.php?filter=today')): ?>
    <a href="<?php echo $href; ?>" class="stat-card stat-card--link">
    <?php else: ?>
    <div class="stat-card">
    <?php endif; ?>
        <div class="stat-icon yellow"><?php echo ui_icon_svg('calendar', 24); ?></div>
        <div class="stat-info">
            <h4>Heute fällig</h4>
            <p><?php echo (int)($maintenanceStats['today'] ?? 0); ?></p>
        </div>
    <?php if ($msLinkP !== null): ?></a><?php else: ?></div><?php endif; ?>

    <?php if ($href = $msStatLink('reminders.php?filter=overdue')): ?>
    <a href="<?php echo $href; ?>" class="stat-card stat-card--link">
    <?php else: ?>
    <div class="stat-card">
    <?php endif; ?>
        <div class="stat-icon red"><?php echo ui_icon_svg('warning', 24); ?></div>
        <div class="stat-info">
            <h4>Überfällig</h4>
            <p><?php echo (int)($maintenanceStats['overdue'] ?? 0); ?></p>
        </div>
    <?php if ($msLinkP !== null): ?></a><?php else: ?></div><?php endif; ?>

    <?php if ($href = $msStatLink('reminders.php?filter=week')): ?>
    <a href="<?php echo $href; ?>" class="stat-card stat-card--link">
    <?php else: ?>
    <div class="stat-card">
    <?php endif; ?>
        <div class="stat-icon blue"><?php echo ui_icon_svg('calendar', 24); ?></div>
        <div class="stat-info">
            <h4>Diese Woche</h4>
            <p><?php echo (int)($maintenanceStats['this_week'] ?? 0); ?></p>
        </div>
    <?php if ($msLinkP !== null): ?></a><?php else: ?></div><?php endif; ?>

    <?php if ($href = $msStatLink('equipment.php?status=active')): ?>
    <a href="<?php echo $href; ?>" class="stat-card stat-card--link">
    <?php else: ?>
    <div class="stat-card">
    <?php endif; ?>
        <div class="stat-icon green"><?php echo ui_icon_svg('maintenance', 24); ?></div>
        <div class="stat-info">
            <h4>Aktive Objekte</h4>
            <p><?php echo (int)($maintenanceStats['active_equipment'] ?? 0); ?></p>
        </div>
    <?php if ($msLinkP !== null): ?></a><?php else: ?></div><?php endif; ?>
</div>
