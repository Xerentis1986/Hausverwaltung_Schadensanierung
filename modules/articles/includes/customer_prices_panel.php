<?php
if (!isset($articleId) || (int) $articleId <= 0) {
    return;
}
ArticlePricing::ensureSchema();
$customerPrices = ArticlePricing::listForArticle((int) $articleId);
$customerWhere = db()->columnExists('customers', 'is_active')
    ? 'is_active = 1'
    : "status = 'active'";
$customers = db()->fetchAll(
    "SELECT id, COALESCE(NULLIF(TRIM(company_name), ''), CONCAT(TRIM(first_name), ' ', TRIM(last_name))) AS label
     FROM customers WHERE {$customerWhere} ORDER BY label ASC LIMIT 2000"
);
?>
<div class="form-section" id="kundenpreise">
    <h3>Kundenpreise (Sonderpreise)</h3>
    <p class="hint">
        <strong>Global:</strong> Verkaufspreis <?php echo number_format((float) ($article['selling_price'] ?? 0), 2, ',', '.'); ?> €.
        Ohne Eintrag unten gilt dieser Preis für alle Kunden.
        <?php
        require_once __DIR__ . '/../../../includes/upgrade_module_hooks.php';
        if (upgrade_module_is_pro('kundenpreise')) {
            echo ' · <a class="btn btn-sm btn-secondary" href="../kundenpreise/index.php">Preislisten / Staffeln <span class="badge" style="background:#0f766e;color:#fff;">Pro aktiv</span></a>';
        } else {
            echo ' · ' . upgrade_module_pro_link('kundenpreise', 'Preislisten / Staffeln', ['from' => 'articles', 'class' => 'btn btn-sm btn-secondary']);
        }
        ?>
    </p>
    <form method="post" class="form-row" style="align-items:flex-end;margin-bottom:16px;">
        <input type="hidden" name="article_customer_price_action" value="1">
        <div class="form-group" style="flex:2;">
            <label>Kunde</label>
            <select name="customer_id" required>
                <option value="">— Kunde wählen —</option>
                <?php foreach ($customers as $c): ?>
                    <option value="<?php echo (int) $c['id']; ?>"><?php echo htmlspecialchars($c['label']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Kundenpreis (€)</label>
            <input type="number" name="unit_price" step="0.0001" min="0" required value="<?php echo htmlspecialchars((string) ($article['selling_price'] ?? '0')); ?>">
        </div>
        <div class="form-group"><label>Gültig von</label><input type="date" name="valid_from"></div>
        <div class="form-group"><label>Gültig bis</label><input type="date" name="valid_to"></div>
        <div class="form-group"><label>Notiz</label><input type="text" name="note" maxlength="255"></div>
        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
    <?php if (empty($customerPrices)): ?>
        <p class="hint">Keine kundenspezifischen Preise hinterlegt.</p>
    <?php else: ?>
    <table class="data-table">
        <thead><tr><th>Kunde</th><th>Kundenpreis</th><th>Gültigkeit</th><th>Notiz</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($customerPrices as $row): ?>
            <tr>
                <td><a href="../customers/view.php?id=<?php echo (int) $row['customer_id']; ?>"><?php echo htmlspecialchars($row['customer_label']); ?></a></td>
                <td style="color:#0f766e;font-weight:600;"><?php echo number_format((float) $row['unit_price'], 4, ',', '.'); ?> €</td>
                <td><?php $vf = $row['valid_from'] ?? ''; $vt = $row['valid_to'] ?? ''; echo ($vf || $vt) ? htmlspecialchars(trim($vf . ' – ' . $vt, ' –')) : '—'; ?></td>
                <td><?php echo htmlspecialchars($row['note'] ?? ''); ?></td>
                <td>
                    <form method="post" style="display:inline;" onsubmit="return confirm('Sonderpreis entfernen?');">
                        <input type="hidden" name="article_customer_price_action" value="1">
                        <input type="hidden" name="customer_id" value="<?php echo (int) $row['customer_id']; ?>">
                        <button type="submit" name="delete_customer_price" value="1" class="btn btn-sm btn-danger">Entfernen</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
