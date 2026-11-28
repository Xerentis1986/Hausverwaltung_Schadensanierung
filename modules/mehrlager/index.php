<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/mehrlager_bootstrap.php';
mehrlager_bootstrap();

$msg = '';
$msgType = 'info';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['warehouse'])) {
    $r = MehrlagerService::saveWarehouse($_POST);
    $msg = $r['message'];
    $msgType = !empty($r['success']) ? 'success' : 'error';
}

$warehouses = MehrlagerService::listWarehouses();
$transfers = MehrlagerService::listTransfers();
$pageTitle = 'Mehrlager';
$activeNav = 'overview';
include __DIR__ . '/includes/mehrlager_layout_top.php';
?>

<?php if ($msg !== ''): ?>
<div class="alert alert-<?php echo htmlspecialchars($msgType); ?>"><?php echo htmlspecialchars($msg); ?></div>
<?php endif; ?>

<div class="mehrlager-grid">
    <section class="mehrlager-card">
        <div class="mehrlager-card-head">
            <h2>Lagerorte</h2>
            <span class="hint"><?php echo count($warehouses); ?> Standort(e)</span>
        </div>
        <p class="hint">Stammdaten für mehrere Lager. Der Gesamtbestand im Artikel bleibt die Summe der Bewegungen; hier pflegen Sie Bestände je Lagerort.</p>
        <div class="data-table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Bezeichnung</th>
                        <th>Artikel</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($warehouses === []): ?>
                    <tr><td colspan="5" class="hint">Noch keine Lagerorte. Legen Sie z.&nbsp;B. Hauptlager und Fahrzeuglager an.</td></tr>
                <?php else: ?>
                    <?php foreach ($warehouses as $w): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars((string) $w['code']); ?></strong>
                            <?php if (!empty($w['is_default'])): ?> <span class="mehrlager-badge">Standard</span><?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars((string) $w['name']); ?>
                            <?php if (!empty($w['address'])): ?><br><small class="hint"><?php echo htmlspecialchars((string) $w['address']); ?></small><?php endif; ?>
                        </td>
                        <td><?php echo (int) ($w['article_count'] ?? 0); ?></td>
                        <td><?php echo !empty($w['is_active']) ? 'aktiv' : 'inaktiv'; ?></td>
                        <td><a href="view.php?warehouse_id=<?php echo (int) $w['id']; ?>">Bestand</a></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <h3 style="margin-top:1.25rem;">Lagerort anlegen / pflegen</h3>
        <form method="post" class="mehrlager-form-inline">
            <input type="hidden" name="warehouse" value="1">
            <label>Code
                <input type="text" name="code" required maxlength="40" placeholder="z. B. HL">
            </label>
            <label>Bezeichnung
                <input type="text" name="name" required maxlength="200" placeholder="Hauptlager">
            </label>
            <label>Adresse
                <input type="text" name="address" maxlength="500" placeholder="optional">
            </label>
            <label style="flex-direction:row;align-items:center;gap:8px;">
                <input type="checkbox" name="is_active" value="1" checked> aktiv
            </label>
            <label style="flex-direction:row;align-items:center;gap:8px;">
                <input type="checkbox" name="is_default" value="1"> Standardlager
            </label>
            <button type="submit" class="btn btn-primary">Speichern</button>
        </form>
    </section>

    <section class="mehrlager-card">
        <div class="mehrlager-card-head">
            <h2>Umlagerungen</h2>
            <a class="btn btn-primary" href="create.php">+ Umlagerung</a>
        </div>
        <p class="hint">Belegähnliche Umbuchung zwischen Lagerorten. Entwürfe können gebucht werden; danach sind die Bestände je Lager aktualisiert.</p>
        <div class="data-table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nummer</th>
                        <th>Von</th>
                        <th>Nach</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($transfers === []): ?>
                    <tr><td colspan="4" class="hint">Noch keine Umlagerungen.</td></tr>
                <?php else: ?>
                    <?php foreach ($transfers as $t):
                        $st = (string) ($t['status'] ?? '');
                        $badgeClass = $st === 'posted' ? 'is-posted' : 'is-draft';
                        ?>
                    <tr>
                        <td><a href="view.php?id=<?php echo (int) $t['id']; ?>"><?php echo htmlspecialchars((string) $t['number']); ?></a></td>
                        <td><?php echo htmlspecialchars((string) ($t['from_name'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string) ($t['to_name'] ?? '')); ?></td>
                        <td><span class="mehrlager-badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars(MehrlagerService::statusLabel($st)); ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<div class="mehrlager-card">
    <h2>ERP-Anbindung</h2>
    <p class="hint" style="margin:0;">
        Bestand je Lager sehen Sie auch in der <a href="../articles/index.php">Artikeldetailansicht</a>.
        Im <a href="../warehouse_worker/mobile.php">Lager-Scan</a> können Sie bei aktiver Lizenz ein Lager wählen.
        Ohne Mehrlager-Lizenz bleibt das bestehende Einzel-Lager unverändert.
    </p>
</div>

<?php include __DIR__ . '/includes/mehrlager_layout_bottom.php'; ?>
