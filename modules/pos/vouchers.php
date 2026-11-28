<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/pos_voucher.class.php';

pos_bootstrap();

$message = trim((string) ($_GET['success'] ?? ''));
$error = trim((string) ($_GET['error'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create_voucher'])) {
        $r = PosVoucher::create([
            'code' => $_POST['code'] ?? '',
            'title' => $_POST['title'] ?? '',
            'initial_amount' => $_POST['initial_amount'] ?? 0,
            'expires_at' => $_POST['expires_at'] ?? '',
            'notes' => $_POST['notes'] ?? '',
        ]);
        $param = $r['success'] ? 'success' : 'error';
        header('Location: vouchers.php?' . $param . '=' . urlencode((string) $r['message']));
        exit;
    }
    if (isset($_POST['cancel_voucher_id'])) {
        $r = PosVoucher::cancel((int) $_POST['cancel_voucher_id']);
        $param = $r['success'] ? 'success' : 'error';
        header('Location: vouchers.php?' . $param . '=' . urlencode((string) $r['message']));
        exit;
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$vouchers = PosVoucher::getAll($search);

pos_layout_start('vouchers', 'Gutscheinverwaltung');

pos_page_header('Gutscheinverwaltung', ['<a href="register.php" class="btn btn-secondary">Zur Kasse (Einlösung)</a>']);
?>

<?php if ($message !== ''): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

<div class="form-section">
    <h3>Neuen Gutschein anlegen</h3>
    <form method="POST" class="form-row hc-pos-form-row">
        <input type="hidden" name="create_voucher" value="1">
        <div class="form-group"><label>Code (optional)</label><input type="text" name="code" placeholder="Auto-Generierung"></div>
        <div class="form-group"><label>Bezeichnung</label><input type="text" name="title" placeholder="z. B. Weihnachtsgutschein"></div>
        <div class="form-group"><label>Betrag (€)</label><input type="number" step="0.01" min="0.01" name="initial_amount" required></div>
        <div class="form-group"><label>Gültig bis</label><input type="date" name="expires_at"></div>
        <div class="form-group"><label>Notiz</label><input type="text" name="notes"></div>
        <button type="submit" class="btn btn-primary">Anlegen</button>
    </form>
</div>

<form method="GET" class="form-row hc-pos-form-row" style="margin-bottom:16px;">
    <div class="form-group"><label>Suche</label><input type="search" name="search" value="<?php echo htmlspecialchars($search); ?>"></div>
    <button type="submit" class="btn btn-secondary">Suchen</button>
</form>

<div class="data-table-container">
    <table class="data-table">
        <thead>
            <tr>
                <th>Code</th>
                <th>Bezeichnung</th>
                <th>Start</th>
                <th>Rest</th>
                <th>Status</th>
                <th>Gültig bis</th>
                <th>Aktionen</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($vouchers as $v): ?>
                <tr>
                    <td><code><?php echo htmlspecialchars($v['code']); ?></code></td>
                    <td><?php echo htmlspecialchars($v['title'] ?? ''); ?></td>
                    <td><?php echo number_format((float) $v['initial_amount'], 2, ',', '.'); ?> €</td>
                    <td><?php echo number_format((float) $v['balance'], 2, ',', '.'); ?> €</td>
                    <td><?php echo htmlspecialchars($v['status']); ?></td>
                    <td><?php echo !empty($v['expires_at']) ? date('d.m.Y', strtotime($v['expires_at'])) : '—'; ?></td>
                    <td>
                        <?php if (($v['status'] ?? '') === 'active'): ?>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Gutschein stornieren?');">
                                <input type="hidden" name="cancel_voucher_id" value="<?php echo (int) $v['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Stornieren</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($vouchers === []): ?>
                <tr><td colspan="7" class="hint">Noch keine Gutscheine angelegt.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<p class="hint">Gutscheine können an der Kasse unter „Rabatt“ → Gutscheinfeld eingelöst werden.</p>

<?php pos_layout_end(); ?>
