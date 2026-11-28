<?php
/**
 * Tab: Modul-Installer (Add-ons)
 */
require_once __DIR__ . '/../../core/Module/ModuleManager.php';

$installedModules = ModuleManager::getInstalledRows();
$discoveredModules = ModuleManager::discoverFilesystem();
$pendingInstall = [];
foreach ($discoveredModules as $slug => $manifest) {
    if ($manifest->isBundled()) {
        continue;
    }
    if (!ModuleManager::isInstalled($slug)) {
        $pendingInstall[$slug] = $manifest;
    }
}
?>
<div class="settings-section">
    <h2>Modul-Installer (Add-ons)</h2>
    <p>Installieren und verwalten Sie Zusatzmodule wie bei Perfex CRM. Kernmodule sind fest integriert; neue Module legen Sie unter <code>modules/addons/</code> ab oder laden Sie ein ZIP hoch.</p>

    <div class="card" style="margin-bottom:20px;padding:16px;background:#f8fafc;border-radius:8px;">
        <h3>Neues Modul hochladen (ZIP)</h3>
        <p>Das ZIP muss eine <code>module.json</code> im Wurzelordner oder in einem Unterordner enthalten.</p>
        <form method="post" enctype="multipart/form-data" action="?tab=extensions">
            <input type="hidden" name="upload_module_zip" value="1">
            <input type="file" name="module_zip" accept=".zip" required>
            <button type="submit" class="btn btn-primary" style="margin-left:8px;">Hochladen &amp; installieren</button>
        </form>
    </div>

    <?php if (!empty($pendingInstall)): ?>
    <h3>Im Dateisystem gefunden (noch nicht installiert)</h3>
    <table class="data-table">
        <thead><tr><th>Modul</th><th>Version</th><th>Aktion</th></tr></thead>
        <tbody>
        <?php foreach ($pendingInstall as $slug => $manifest): ?>
            <tr>
                <td><strong><?php echo htmlspecialchars($manifest->name()); ?></strong><br><code><?php echo htmlspecialchars($slug); ?></code></td>
                <td><?php echo htmlspecialchars($manifest->version()); ?></td>
                <td>
                    <form method="post" action="?tab=extensions" style="display:inline;">
                        <input type="hidden" name="module_action" value="install">
                        <input type="hidden" name="module_slug" value="<?php echo htmlspecialchars($slug); ?>">
                        <button type="submit" class="btn btn-sm btn-primary">Installieren</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <h3>Installierte Module</h3>
    <table class="data-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Slug</th>
                <th>Version</th>
                <th>Typ</th>
                <th>Status</th>
                <th>Aktionen</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($installedModules)): ?>
            <tr><td colspan="6">Noch keine Einträge – Datenbank-Update auf 2.20.0 ausführen (Seite neu laden).</td></tr>
        <?php else: ?>
            <?php foreach ($installedModules as $row): ?>
            <tr>
                <td><?php echo htmlspecialchars($row['name']); ?></td>
                <td><code><?php echo htmlspecialchars($row['slug']); ?></code></td>
                <td><?php echo htmlspecialchars($row['version']); ?></td>
                <td><?php echo (int)$row['is_bundled'] ? 'Kernmodul' : 'Add-on'; ?></td>
                <td><?php echo (int)$row['is_active'] ? '<span class="badge-ok">Aktiv</span>' : 'Inaktiv'; ?></td>
                <td>
                    <?php if ((int)$row['is_bundled'] === 0): ?>
                        <?php if (!(int)$row['is_active']): ?>
                        <form method="post" action="?tab=extensions" style="display:inline;">
                            <input type="hidden" name="module_action" value="activate">
                            <input type="hidden" name="module_slug" value="<?php echo htmlspecialchars($row['slug']); ?>">
                            <button type="submit" class="btn btn-sm btn-success">Aktivieren</button>
                        </form>
                        <?php else: ?>
                        <form method="post" action="?tab=extensions" style="display:inline;">
                            <input type="hidden" name="module_action" value="deactivate">
                            <input type="hidden" name="module_slug" value="<?php echo htmlspecialchars($row['slug']); ?>">
                            <button type="submit" class="btn btn-sm btn-secondary">Deaktivieren</button>
                        </form>
                        <?php endif; ?>
                        <form method="post" action="?tab=extensions" style="display:inline;" onsubmit="return confirm('Modul wirklich deinstallieren?');">
                            <input type="hidden" name="module_action" value="uninstall">
                            <input type="hidden" name="module_slug" value="<?php echo htmlspecialchars($row['slug']); ?>">
                            <button type="submit" class="btn btn-sm btn-danger">Deinstallieren</button>
                        </form>
                    <?php else: ?>
                        <em>Kernmodul</em>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>

    <h3 style="margin-top:24px;">Modul entwickeln</h3>
    <p>Vorlage kopieren: <code>modules/_template/</code> nach <code>modules/addons/ihr_modul/</code></p>
    <pre style="background:#1e293b;color:#e2e8f0;padding:12px;border-radius:8px;overflow:auto;">modules/addons/mein_modul/
  module.json      # Manifest
  install.php      # Tabellen anlegen
  bootstrap.php    # Hooks registrieren
  index.php        # Startseite
  uninstall.php    # optional</pre>
</div>
