<?php
/**
 * Sachbearbeiter-Auswahl für Belegformulare
 * Erwartet: $entity, $users
 */
$selectedUserId = (int)($entity['user_id'] ?? 0);
if ($selectedUserId <= 0 && !empty($_SESSION['user_id'])) {
    $selectedUserId = (int)$_SESSION['user_id'];
}
?>
<div class="form-group bearbeiter-field">
    <label for="user_id">Sachbearbeiter</label>
    <select id="user_id" name="user_id">
        <?php foreach ($users as $user): ?>
            <option value="<?php echo (int)$user['id']; ?>" <?php echo $selectedUserId === (int)$user['id'] ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars(trim(($user['last_name'] ?? '') . ', ' . ($user['first_name'] ?? ''))); ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>
