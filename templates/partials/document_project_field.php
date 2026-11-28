<?php
/**
 * Projekt-Auswahl für Belegformulare (optional, gefiltert nach Kunde).
 *
 * Erwartet: $entity (Beleg mit project_id), $projects (Liste aus Project::getProjectsForSelect)
 */
if (!isset($entity) || !is_array($entity)) {
    $entity = [];
}
if (!isset($projects) || !is_array($projects)) {
    $projects = [];
}
$selectedProjectId = (int) ($entity['project_id'] ?? 0);
?>
<div class="form-group document-project-field">
    <label for="project_id">Projekt (optional)</label>
    <select id="project_id" name="project_id" data-document-project-select>
        <option value="">— Projekt auswählen —</option>
        <?php foreach ($projects as $project): ?>
            <?php
            $pid = (int) ($project['id'] ?? 0);
            $cid = (int) ($project['customer_id'] ?? 0);
            ?>
            <option value="<?php echo $pid; ?>"
                    data-customer-id="<?php echo $cid; ?>"
                    <?php echo $selectedProjectId === $pid ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars(trim((string) ($project['project_number'] ?? '') . ' - ' . (string) ($project['name'] ?? ''))); ?>
            </option>
        <?php endforeach; ?>
    </select>
    <small class="hint document-project-hint" style="display:none;"></small>
</div>
