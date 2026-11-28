<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/pos.service.class.php';

pos_bootstrap();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['sync_articles'])) {
        $limit = (int) ($_POST['sync_limit'] ?? 100);
        $r = PosService::syncAllArticles($limit);
        if ($r['success']) {
            $message = $r['message'];
        } else {
            $error = $r['message'] ?? 'Sync fehlgeschlagen';
        }
    }
    if (isset($_POST['pull_invoices'])) {
        $r = PosService::pullRecentInvoices((int) ($_POST['pull_days'] ?? 7));
        if ($r['success']) {
            $message = $r['message'];
        } else {
            $error = $r['message'] ?? 'Import fehlgeschlagen';
        }
    }
    if (isset($_POST['sync_single']) && !empty($_POST['article_id'])) {
        $r = PosService::syncArticle((int) $_POST['article_id']);
        if ($r['success']) {
            $message = $r['message'];
        } else {
            $error = $r['message'];
        }
    }
}

$logs = db()->tableExists('pos_sync_log')
    ? db()->fetchAll('SELECT * FROM pos_sync_log ORDER BY id DESC LIMIT 50')
    : [];
$mode = PosSettings::getMode();

pos_layout_start('settings', 'Synchronisation', ['title' => 'HelloCash Sync']);

pos_page_header('HelloCash Synchronisation', [
    PosSettings::isFullMode() ? '<a href="register.php" class="btn btn-primary">Zur Kasse</a>' : '',
    '<a href="settings.php" class="btn btn-secondary">Einstellungen</a>',
]);

echo '<p class="hint">Modus: <strong>' . ($mode === 'sync_only' ? 'Nur Sync (ohne Kassen-UI)' : 'Vollkasse + Sync') . '</strong></p>';

if ($message !== '') {
    echo '<div class="alert alert-success">' . htmlspecialchars($message) . '</div>';
}
if ($error !== '') {
    echo '<div class="alert alert-error">' . htmlspecialchars($error) . '</div>';
}

if (!PosSettings::isConfigured()) {
    echo '<div class="alert alert-error">HelloCash ist nicht konfiguriert. <a href="settings.php">Jetzt einrichten →</a></div>';
} else {
    ?>
    <div class="form-section">
        <h3>Artikel → HelloCash</h3>
        <form method="POST" class="form-row hc-pos-form-row">
            <div class="form-group">
                <label>Max. Artikel</label>
                <input type="number" name="sync_limit" value="100" min="1" max="500">
            </div>
            <button type="submit" name="sync_articles" value="1" class="btn btn-primary">Artikel synchronisieren</button>
            <a href="article_sync.php?limit=100" class="btn btn-secondary" target="_blank">Sync-API (JSON)</a>
        </form>
        <form method="POST" class="form-row hc-pos-form-row" style="margin-top:12px;">
            <div class="form-group">
                <label>Einzelner Artikel (CRM-ID)</label>
                <input type="number" name="article_id" min="1" placeholder="Artikel-ID">
            </div>
            <button type="submit" name="sync_single" value="1" class="btn btn-secondary">Einzeln sync</button>
        </form>
    </div>

    <div class="form-section">
        <h3>Belege ← HelloCash</h3>
        <form method="POST" class="form-row hc-pos-form-row">
            <div class="form-group">
                <label>Tage zurück</label>
                <input type="number" name="pull_days" value="7" min="1" max="90">
            </div>
            <button type="submit" name="pull_invoices" value="1" class="btn btn-primary">Belege importieren</button>
        </form>
    </div>
    <?php
}

if ($logs !== []) {
    ?>
    <div class="form-section">
        <h3>Sync-Protokoll</h3>
        <table class="data-table">
            <thead><tr><th>Zeit</th><th>Entität</th><th>Richtung</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?php echo date('d.m.Y H:i', strtotime($log['created_at'])); ?></td>
                        <td><?php echo htmlspecialchars($log['entity_type']); ?> #<?php echo (int) ($log['entity_id'] ?? 0); ?></td>
                        <td><?php echo htmlspecialchars($log['direction']); ?></td>
                        <td><?php echo htmlspecialchars($log['status']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}

pos_layout_end();
