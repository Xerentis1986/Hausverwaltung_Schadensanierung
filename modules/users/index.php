<?php
/**
 * Benutzerverwaltung
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/../settings/settings.class.php';

initDatabase();
Auth::requireAdmin();

$sort = list_sort_from_request([
    'username' => 'username',
    'name' => "CONCAT(IFNULL(last_name,''), ', ', IFNULL(first_name,''))",
    'email' => 'email',
    'role' => 'role',
    'status' => 'is_active',
    'login' => 'last_login',
], 'name', 'asc');
$sortParams = list_sort_query_params([], $sort);
$users = Auth::getAllUsers($sort['sql']);

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benutzerverwaltung - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Benutzerverwaltung</h1>
            <div class="page-actions">
                <?php if (Auth::isMasterUser()): ?>
                    <a href="activity.php" class="btn btn-secondary">Aktivitätsprotokoll</a>
                <?php endif; ?>
                <a href="form.php" class="btn btn-primary">+ Neuer Benutzer</a>
            </div>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <div class="data-table-container">
            <table class="data-table" data-server-sort="1">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Benutzername', 'username', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Name', 'name', $sort, $sortParams); ?>
                        <?php echo list_sort_th('E-Mail', 'email', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Rolle', 'role', $sort, $sortParams); ?>
                        <th>Field App</th>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams); ?>
                        <th>MFA</th>
                        <?php echo list_sort_th('Letzter Login', 'login', $sort, $sortParams); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($user['username']); ?></td>
                            <td><?php echo htmlspecialchars(trim($user['first_name'] . ' ' . $user['last_name'])); ?></td>
                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                            <td>
                                <?php
                                $roleLabels = Settings::getUserRoles();
                                echo htmlspecialchars($roleLabels[$user['role']] ?? $user['role']);
                                ?>
                            </td>
                            <td>
                                <?php if (db()->columnExists('users', 'field_app_access')): ?>
                                    <span class="hint"><?php echo htmlspecialchars(Auth::fieldAppAccessSummary($user)); ?></span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $user['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                    <?php echo $user['is_active'] ? 'Aktiv' : 'Inaktiv'; ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                if (!empty($user['mfa_enabled'])) {
                                    echo 'Aktiv';
                                } elseif (!empty($user['mfa_required'])) {
                                    echo 'verpflichtend';
                                } else {
                                    echo '—';
                                }
                                ?>
                            </td>
                            <td><?php echo $user['last_login'] ? date('d.m.Y H:i', strtotime($user['last_login'])) : '-'; ?></td>
                            <td class="actions">
                                <a href="form.php?id=<?php echo $user['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                    <a href="delete.php?id=<?php echo $user['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" onclick="return confirm('Benutzer wirklich löschen?');"><?php echo ui_action_btn('delete'); ?></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>