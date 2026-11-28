<?php
/**
 * Helix – Infoseite (UI ist global als Floating-Chat)
 */
declare(strict_types=1);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/License.php';
require_once __DIR__ . '/assistant_settings.class.php';
require_once __DIR__ . '/assistant_knowledge.class.php';
require_once __DIR__ . '/assistant_learning.class.php';
require_once __DIR__ . '/assistant_presets.class.php';

Auth::requireLogin();
initDatabase();
License::enforceModule('assistant');

$config = AssistantSettings::getPublicConfig();
$trial = License::getModuleTrialStatus('assistant');
$knowledge = AssistantKnowledge::getStats();
$learning = AssistantLearning::getOverview();
$presetsStats = AssistantPresets::getStats();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Helix – MasterDesk Pro</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/assistant.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Helix</h1>
        <p style="color:#64748b;margin:0;">selbstlernende ERP-KI</p>
    </div>
    <div class="card" style="max-width:720px;">
        <p>Helix ist global über den violetten Button unten rechts erreichbar. Tippen oder sprechen – vor dem Anlegen bestätigt Helix.</p>
        <ul>
            <li>Status: <strong><?php echo License::isModuleLicensed('assistant') ? 'Lizenziert' : 'Test aktiv'; ?></strong>
                <?php if (($trial['state'] ?? '') === 'active'): ?>
                    (noch <?php echo (int) ($trial['days_left'] ?? 0); ?> Tag(e))
                <?php endif; ?>
            </li>
            <li>KI-API: <strong><?php echo !empty($config['has_llm']) ? 'konfiguriert (' . htmlspecialchars($config['model']) . ')' : 'nicht konfiguriert (Regel-Fallback)'; ?></strong></li>
            <li>Helix aktiviert: <strong><?php echo !empty($config['enabled']) ? 'Ja' : 'Nein (Einstellungen)'; ?></strong></li>
            <li>Knowledge-Index: <strong><?php echo (int) ($knowledge['patterns'] ?? 0); ?></strong> Muster,
                <strong><?php echo (int) ($knowledge['pairs'] ?? 0); ?></strong> Artikel-Paare
                <?php if (!empty($knowledge['last_index_at'])): ?>
                    (Stand <?php echo htmlspecialchars(date('d.m.Y H:i', strtotime((string) $knowledge['last_index_at']))); ?>)
                <?php endif; ?>
            </li>
            <li>Lernmetriken: <strong><?php echo (int) ($learning['accepts'] ?? 0); ?></strong> bestätigt /
                <strong><?php echo (int) ($learning['rejects'] ?? 0); ?></strong> abgelehnt,
                <strong><?php echo (int) ($learning['playbooks'] ?? 0); ?></strong> gelernte Playbooks</li>
            <li>Vordefinierungen: <strong><?php echo (int) ($presetsStats['active'] ?? 0); ?></strong> aktiv /
                <strong><?php echo (int) ($presetsStats['total'] ?? 0); ?></strong> gesamt
                <?php if (empty($presetsStats['ready'])): ?>
                    <span style="color:#842029;">(DB-Update 2.86.0 nötig)</span>
                <?php endif; ?>
            </li>
        </ul>
        <p>
            <a class="btn btn-primary" href="../settings/index.php?tab=assistant">Einstellungen / Vordefinierungen</a>
            <a class="btn btn-secondary" href="../settings/index.php?tab=licenses&module=assistant">Lizenz</a>
            <button type="button" class="btn btn-secondary" id="helix-refresh-knowledge">Wissen aktualisieren</button>
        </p>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
<script>
(function () {
    var btn = document.getElementById('helix-refresh-knowledge');
    if (!btn) return;
    btn.addEventListener('click', function () {
        btn.disabled = true;
        fetch('api.php?action=refresh_knowledge', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({full: false}),
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (d) {
            alert(d.message || (d.success ? 'Aktualisiert' : 'Fehler'));
            location.reload();
        }).catch(function () {
            alert('Fehler beim Aktualisieren');
            btn.disabled = false;
        });
    });
})();
</script>
</body>
</html>
