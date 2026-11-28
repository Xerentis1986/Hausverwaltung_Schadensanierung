<?php
/**
 * Gutschriften Übersicht
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/credit_note.class.php';
require_once __DIR__ . '/../../includes/document_mail.php';

initDatabase();
Auth::requireLogin();

$sort = list_sort_from_request([
    'number' => 'cn.credit_note_number',
    'date' => 'cn.credit_date',
    'invoice' => 'i.invoice_number',
    'project' => 'p.project_number',
    'customer' => "COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,'')))",
    'amount' => 'cn.total_amount',
    'status' => 'cn.status',
], 'date', 'desc');
$sortParams = list_sort_query_params([], $sort);
$list = CreditNote::getAll(200, 0, $sort['sql']);
$statusLabels = ['draft' => 'Entwurf', 'sent' => 'Versendet', 'refunded' => 'Ausgeglichen'];
$error = $_GET['error'] ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Gutschriften - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Gutschriften</h1>
            <a href="index.php" class="btn btn-secondary">← Rechnungen</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="data-table-container">
            <table class="data-table" data-server-sort="1">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Nr.', 'number', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Datum', 'date', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Rechnung', 'invoice', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Projekt', 'project', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Kunde', 'customer', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Betrag', 'amount', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($list)): ?>
                        <tr><td colspan="8">Keine Gutschriften vorhanden.</td></tr>
                    <?php else: ?>
                        <?php foreach ($list as $row): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['credit_note_number']); ?></td>
                                <td><?php echo date('d.m.Y', strtotime($row['credit_date'])); ?></td>
                                <td><?php echo htmlspecialchars($row['ref_invoice_number'] ?? ''); ?></td>
                                <td>
                                    <?php if (!empty($row['project_name'])): ?>
                                        <?php echo htmlspecialchars(trim(($row['project_number'] ?? '') . ' - ' . $row['project_name'], ' -')); ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($row['company_name'] ?? trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))); ?></td>
                                <td><?php echo number_format($row['total_amount'], 2, ',', '.'); ?> €</td>
                                <td><?php echo htmlspecialchars($statusLabels[$row['status']] ?? $row['status']); ?></td>
                                <td class="actions">
                                    <a href="credit_note_view.php?id=<?php echo (int)$row['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                                    <a href="../documents/pdf.php?type=credit_note&id=<?php echo (int)$row['id']; ?>" class="<?php echo ui_action_btn_class('pdf'); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
                                    <?php document_mail_render_send_button('credit_note', (int) $row['id'], true); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>

    <?php document_mail_render_assets(); ?>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
