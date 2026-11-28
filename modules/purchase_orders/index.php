<?php
/**
 * Bestellwesen Übersicht
 * Mit Disposition-Pro: Tabs Bestellungen | Disposition | Vorschläge | Einstellungen
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/purchase_order.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}
Auth::requireLogin();

$filters = [
    'search' => $_GET['search'] ?? '',
    'supplier_id' => $_GET['supplier_id'] ?? '',
    'status' => $_GET['status'] ?? '',
    'project_id' => $_GET['project_id'] ?? '',
    'is_reorder_suggestion' => isset($_GET['suggestion']) && $_GET['suggestion'] === '1' ? '1' : '',
    'suggestion_kind' => $_GET['suggestion_kind'] ?? '',
    'sales_order_id' => $_GET['sales_order_id'] ?? '',
];

$sort = list_sort_from_request([
    'number' => 'po.order_number',
    'supplier' => 's.company_name',
    'project' => 'p.name',
    'date' => 'COALESCE(po.order_date, po.created_at)',
    'delivery' => 'po.expected_delivery',
    'amount' => 'po.total_amount',
    'status' => 'po.status',
    'created' => 'po.created_at',
], 'created', 'desc');
$filters['order_sql'] = $sort['sql'];
$sortParams = list_sort_query_params(array_merge($filters, [
    'suggestion' => (!empty($filters['is_reorder_suggestion']) ? '1' : ''),
]), $sort);

$suggestionView = isset($_GET['suggestion']) && $_GET['suggestion'] === '1';
$suggestionKind = (string) ($filters['suggestion_kind'] ?? '');
require_once __DIR__ . '/../../includes/upgrade_module_hooks.php';
$dispProActive = upgrade_module_is_pro('disposition');
$poTab = (string) ($_GET['tab'] ?? '');

// Legacy: disp=rules → Einstellungen
if ($poTab === 'disposition' && (string) ($_GET['disp'] ?? '') === 'rules') {
    $poTab = 'settings';
}

$dispositionView = $dispProActive && ($poTab === 'disposition' || $poTab === 'settings');
$settingsView = $dispProActive && $poTab === 'settings';

// Ohne Pro: suggestion bleibt wie bisher; mit Pro und Tab-Vorschläge
if ($dispProActive && $poTab === 'suggestions' && !$suggestionView) {
    header('Location: index.php?suggestion=1&suggestion_kind=min_stock');
    exit;
}

$page = intval($_GET['page'] ?? 1);
$limit = 25;
$offset = ($page - 1) * $limit;

$orders = $dispositionView ? [] : PurchaseOrder::getAll($filters, $limit, $offset);
$suppliers = PurchaseOrder::getSuppliers();
$projects = db()->fetchAll('SELECT id, project_number, name FROM projects ORDER BY created_at DESC');

$statusLabels = [
    'draft' => 'Entwurf',
    'sent' => 'Versendet',
    'confirmed' => 'Bestätigt',
    'partial' => 'Teilweise geliefert',
    'received' => 'Vollständig geliefert',
    'cancelled' => 'Storniert',
];

$statusClasses = [
    'draft' => 'badge-secondary',
    'sent' => 'badge-info',
    'confirmed' => 'badge-primary',
    'partial' => 'badge-warning',
    'received' => 'badge-success',
    'cancelled' => 'badge-danger',
];

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

$pageTitle = 'Bestellwesen';
if ($dispProActive) {
    $pageTitle = 'Disposition & Bestellungen';
    if ($settingsView) {
        $pageTitle = 'Disposition – Einstellungen';
    } elseif ($dispositionView) {
        $pageTitle = 'Disposition & Nachschub';
    } elseif ($suggestionView) {
        $pageTitle = 'Bestellvorschläge';
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <?php if ($dispProActive): ?>
    <link rel="stylesheet" href="../disposition/assets/disposition.css">
    <?php endif; ?>
</head>
<body class="<?php echo $dispProActive ? 'disposition-module' : ''; ?>">
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo htmlspecialchars($pageTitle); ?></h1>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <?php if (!$dispProActive): ?>
                    <a href="index.php?suggestion=1&amp;suggestion_kind=sales_order" class="btn btn-secondary">Auftrags-Vorschläge</a>
                    <a href="index.php?suggestion=1&amp;suggestion_kind=min_stock" class="<?php echo ui_action_btn_class('export', false); ?>"><?php echo ui_action_btn('export'); ?></a>
                    <?php echo upgrade_module_pro_link('disposition', 'Disposition', ['from' => 'purchase_orders', 'class' => 'btn btn-secondary']); ?>
                    <a href="index.php" class="btn btn-secondary">Alle Bestellungen</a>
                    <a href="form.php" class="btn btn-primary">+ Neue Bestellung</a>
                <?php else: ?>
                    <a href="form.php" class="btn btn-primary">+ Neue Bestellung</a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($dispProActive): ?>
        <nav class="disp-main-tabs" aria-label="Bestellwesen-Bereiche">
            <a href="index.php" class="<?php echo !$dispositionView && !$suggestionView ? 'is-active' : ''; ?>">Bestellungen</a>
            <a href="index.php?tab=disposition" class="<?php echo $dispositionView && !$settingsView ? 'is-active' : ''; ?>">Disposition</a>
            <a href="index.php?suggestion=1&amp;suggestion_kind=min_stock" class="<?php echo $suggestionView ? 'is-active' : ''; ?>">Vorschläge</a>
            <a href="index.php?tab=settings" class="<?php echo $settingsView ? 'is-active' : ''; ?>">Einstellungen</a>
            <a href="index.php?suggestion=1&amp;suggestion_kind=sales_order" class="disp-tab-secondary">Auftrags-Vorschläge</a>
        </nav>
        <?php endif; ?>

        <?php if ($dispositionView): ?>
            <?php include __DIR__ . '/includes/disposition_panel.php'; ?>
        <?php else: ?>

        <?php if ($suggestionView): ?>
            <div class="alert alert-info">
                <?php if ($suggestionKind === 'sales_order'): ?>
                    Vorschläge aus <strong>beauftragten Aufträgen</strong> — bearbeitbar, löschbar, pro Lieferant in Bestellungen umwandelbar. Projekt wird vom Auftrag übernommen.
                <?php elseif ($suggestionKind === 'min_stock'): ?>
                    Vorschläge aus dem <strong>Mindestbestand / Disposition</strong> (Lager). Mit „✓“ in eine echte Bestellung umwandeln.
                <?php else: ?>
                    Alle offenen <strong>Bestellvorschläge</strong> (Entwürfe).
                <?php endif; ?>
            </div>
        <?php elseif (!$dispProActive): ?>
            <div class="alert alert-info" style="margin-bottom:1rem;">
                Hier werden nur <strong>freigegebene Bestellungen</strong> angezeigt. Offene Vorschläge finden Sie unter „Bestellvorschläge“.
            </div>
            <?php include __DIR__ . '/includes/disposition_panel.php'; ?>
        <?php else: ?>
            <div class="alert alert-info" style="margin-bottom:1rem;">
                Freigegebene Bestellungen. Disposition und Vorschläge erreichen Sie über die Tabs oben.
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <!-- Filter -->
        <div class="filter-section">
            <form method="GET" class="filter-form">
                <?php echo list_sort_hidden_inputs($sort); ?>
                <?php if ($suggestionView): ?><input type="hidden" name="suggestion" value="1"><?php endif; ?>
                <?php if ($suggestionKind !== ''): ?><input type="hidden" name="suggestion_kind" value="<?php echo htmlspecialchars($suggestionKind); ?>"><?php endif; ?>
                <div class="form-row">
                    <div class="form-group">
                        <input type="text" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>" placeholder="Suche...">
                    </div>
                    <div class="form-group">
                        <select name="supplier_id">
                            <option value="">Alle Lieferanten</option>
                            <?php foreach ($suppliers as $supplier): ?>
                                <option value="<?php echo $supplier['id']; ?>" <?php echo $filters['supplier_id'] == $supplier['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($supplier['company_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <select name="status">
                            <option value="">Alle Status</option>
                            <?php foreach ($statusLabels as $key => $label): ?>
                                <option value="<?php echo $key; ?>" <?php echo $filters['status'] == $key ? 'selected' : ''; ?>>
                                    <?php echo $label; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-secondary">Filtern</button>
                    <a href="index.php<?php echo $suggestionView ? '?suggestion=1' . ($suggestionKind !== '' ? '&suggestion_kind=' . urlencode($suggestionKind) : '') : ''; ?>" class="btn btn-link">Zurücksetzen</a>
                </div>
            </form>
        </div>
        
        <!-- Bestellliste -->
        <div class="data-table-container">
            <table class="data-table" data-server-sort="1">
                <thead>
                    <tr>
                        <?php echo list_sort_th($suggestionView ? 'Vorschlag-Nr.' : 'Bestellnr.', 'number', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Lieferant', 'supplier', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Projekt', 'project', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Datum', 'date', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Liefertermin', 'delivery', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Betrag', 'amount', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <?php
                        $deleteConfirm = !empty($order['is_reorder_suggestion'])
                            ? 'Bestellvorschlag wirklich löschen?'
                            : ((($order['status'] ?? '') !== 'draft')
                                ? 'Bestellung wirklich löschen? Bereits gebuchte Wareneingänge werden am Lager korrigiert.'
                                : 'Bestellung wirklich löschen?');
                        ?>
                        <tr data-delete-url="delete.php?id=<?php echo (int) $order['id']; ?>">
                            <td>
                                <strong><?php echo htmlspecialchars($order['order_number'] ?? '-'); ?></strong>
                                <?php if (!empty($order['is_reorder_suggestion'])): ?>
                                    <span class="badge badge-warning" title="Bestellvorschlag">
                                        <?php echo ($order['suggestion_kind'] ?? '') === 'sales_order' ? 'Auftrag' : 'Vorschlag'; ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($order['supplier_name'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($order['project_name'] ?? '-'); ?></td>
                            <td><?php echo !empty($order['order_date']) ? date('d.m.Y', strtotime($order['order_date'])) : '-'; ?></td>
                            <td>
                                <?php if (!empty($order['expected_delivery'])): ?>
                                    <?php echo date('d.m.Y', strtotime($order['expected_delivery'])); ?>
                                    <?php if (strtotime($order['expected_delivery']) < time() && ($order['status'] ?? '') !== 'received'): ?>
                                        <span class="badge badge-danger">überfällig</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td><?php echo number_format(floatval($order['total_amount'] ?? 0), 2, ',', '.'); ?> €</td>
                            <td>
                                <span class="badge <?php echo $statusClasses[$order['status'] ?? 'draft'] ?? 'badge-secondary'; ?>">
                                    <?php echo $statusLabels[$order['status'] ?? 'draft'] ?? ($order['status'] ?? 'Unbekannt'); ?>
                                </span>
                            </td>
                            <td class="actions">
                                <a href="view.php?id=<?php echo $order['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                <?php if (($order['status'] ?? '') === 'draft'): ?>
                                    <a href="form.php?id=<?php echo $order['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                                    <?php if (!empty($order['is_reorder_suggestion'])): ?>
                                        <a href="convert_suggestion.php?id=<?php echo $order['id']; ?>" class="btn btn-sm btn-success" title="In Bestellung umwandeln" onclick="return confirm('Bestellvorschlag in Bestellung umwandeln?');">✓</a>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <a href="delete.php?id=<?php echo (int) $order['id']; ?>" class="btn btn-sm btn-danger" title="Löschen" data-delete-url="delete.php?id=<?php echo (int) $order['id']; ?>" onclick="return confirm('<?php echo htmlspecialchars($deleteConfirm, ENT_QUOTES, 'UTF-8'); ?>');"><?php echo ui_action_btn('delete'); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if (empty($orders)): ?>
            <p class="text-center">Keine Bestellungen gefunden.</p>
        <?php endif; ?>
        <?php endif; /* !$dispositionView */ ?>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
