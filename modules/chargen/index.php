<?php
declare(strict_types=1);

require __DIR__ . '/includes/chargen_bootstrap.php';
chargen_bootstrap();

$action = (string) ($_GET['action'] ?? 'list');
$flash = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['create'])) {
            $r = ChargenService::createBatch($_POST, chargen_user_id());
        } elseif (isset($_POST['movement'])) {
            $r = ChargenService::addMovement((int) ($_POST['batch_id'] ?? 0), $_POST, chargen_user_id());
        } else {
            $r = ChargenService::saveArticleSetting(
                (int) ($_POST['article_id'] ?? 0),
                !empty($_POST['track_batch']),
                !empty($_POST['track_serial'])
            );
        }
        $flash = (string) ($r['message'] ?? '');
        if (empty($r['success'])) {
            $flashError = $flash;
            $flash = '';
        }
        if (!empty($r['id'])) {
            $action = 'view';
            $_GET['id'] = $r['id'];
        }
    } catch (Throwable $e) {
        error_log('chargen index POST: ' . $e->getMessage());
        $flashError = 'Aktion fehlgeschlagen. Bitte DB-Update 2.81.0 prüfen oder erneut versuchen.';
    }
}

if ($action === 'settings') {
    $pageTitle = 'Artikelregeln';
} elseif ($action === 'create') {
    $pageTitle = 'Neue Charge';
} elseif ($action === 'view') {
    $pageTitle = 'Charge';
} else {
    $pageTitle = 'Chargenübersicht';
}

include __DIR__ . '/includes/chargen_layout_top.php';

if ($flash !== '') {
    echo '<div class="alert alert-info">' . htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') . '</div>';
}
if ($flashError !== '') {
    echo '<div class="alert alert-error">' . htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') . '</div>';
}

try {
    if ($action === 'create') {
        $articles = db()->fetchAll('SELECT id, article_number, name FROM articles ORDER BY name LIMIT 1000');
        ?>
        <form method="post" class="card module-form">
            <label>Artikel
                <select name="article_id" required>
                    <?php foreach ($articles as $a): ?>
                        <option value="<?= (int) $a['id'] ?>"><?= htmlspecialchars(($a['article_number'] ?? '') . ' · ' . ($a['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Chargennummer<input name="batch_number" required></label>
            <label>Seriennummer<input name="serial_number"></label>
            <label>Menge<input type="number" step="0.01" name="qty" required></label>
            <label>Wareneingang<input type="date" name="received_at"></label>
            <label>Verfallsdatum<input type="date" name="expires_at"></label>
            <label>Lagerhinweis<input name="warehouse_hint"></label>
            <label>Notiz<textarea name="notes"></textarea></label>
            <button class="btn btn-primary" name="create" value="1">Charge anlegen</button>
        </form>
        <?php
    } elseif ($action === 'settings') {
        foreach (ChargenService::listArticleSettings() as $a):
            ?>
            <form method="post" class="card compact-row">
                <strong><?= htmlspecialchars(($a['article_number'] ?? '') . ' · ' . ($a['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                <input type="hidden" name="article_id" value="<?= (int) $a['id'] ?>">
                <label><input type="checkbox" name="track_batch" value="1" <?= !empty($a['track_batch']) ? 'checked' : '' ?>> Charge</label>
                <label><input type="checkbox" name="track_serial" value="1" <?= !empty($a['track_serial']) ? 'checked' : '' ?>> Serie</label>
                <button class="btn">Speichern</button>
            </form>
            <?php
        endforeach;
    } elseif ($action === 'view') {
        $b = ChargenService::getBatch((int) ($_GET['id'] ?? 0));
        if ($b):
            ?>
            <section class="card">
                <h2><?= htmlspecialchars((string) $b['batch_number'], ENT_QUOTES, 'UTF-8') ?></h2>
                <p><?= htmlspecialchars(($b['article_number'] ?? '') . ' · ' . ($b['article_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                    · Menge <?= htmlspecialchars((string) ($b['qty'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                <form method="post" class="inline-form">
                    <input type="hidden" name="batch_id" value="<?= (int) $b['id'] ?>">
                    <select name="movement_type">
                        <option value="we">Wareneingang</option>
                        <option value="out">Ausgang</option>
                        <option value="inventur">Inventur</option>
                        <option value="adjust">Korrektur</option>
                    </select>
                    <input type="number" step="0.01" name="qty" placeholder="Menge" required>
                    <input name="note" placeholder="Notiz">
                    <button class="btn" name="movement" value="1">Buchen</button>
                </form>
                <h3>Bewegungen</h3>
                <?php foreach (($b['movements'] ?? []) as $m): ?>
                    <p><?= htmlspecialchars(
                        ($m['created_at'] ?? '') . ' · ' . ($m['movement_type'] ?? '') . ' · ' . ($m['qty'] ?? '') . ' ' . ($m['note'] ?? ''),
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?></p>
                <?php endforeach; ?>
            </section>
            <?php
        else:
            echo '<div class="alert alert-error">Charge nicht gefunden oder Schema fehlt (DB-Update 2.81.0).</div>';
        endif;
    } else {
        $batches = ChargenService::listBatches(['search' => (string) ($_GET['q'] ?? '')]);
        ?>
        <form method="get">
            <input name="q" value="<?= htmlspecialchars((string) ($_GET['q'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Suchen">
            <button class="btn">Suchen</button>
        </form>
        <table class="data-table">
            <tr><th>Charge</th><th>Artikel</th><th>Menge</th><th>Verfall</th></tr>
            <?php if ($batches === []): ?>
                <tr><td colspan="4">Keine Chargen vorhanden oder Schema noch nicht installiert (DB-Update 2.81.0).</td></tr>
            <?php endif; ?>
            <?php foreach ($batches as $b): ?>
                <tr>
                    <td><a href="index.php?action=view&amp;id=<?= (int) $b['id'] ?>"><?= htmlspecialchars((string) ($b['batch_number'] ?? ''), ENT_QUOTES, 'UTF-8') ?></a></td>
                    <td><?= htmlspecialchars(($b['article_number'] ?? '') . ' · ' . ($b['article_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string) ($b['qty'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string) ($b['expires_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php
    }
} catch (Throwable $e) {
    error_log('chargen index render: ' . $e->getMessage());
    echo '<div class="alert alert-error">Chargen-Daten konnten nicht geladen werden. Bitte DB-Update 2.81.0 ausführen und Seite neu laden.</div>';
}

include __DIR__ . '/includes/chargen_layout_bottom.php';
