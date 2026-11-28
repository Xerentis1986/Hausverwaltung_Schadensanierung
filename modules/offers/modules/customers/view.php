<?php
/**
 * Kunden Detailansicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/customer.class.php';

initDatabase();
Auth::requireLogin();

$customerId = $_GET['id'] ?? null;

if (!$customerId) {
    header('Location: index.php?error=Keine Kunden-ID angegeben');
    exit;
}

$customer = Customer::getById($customerId);

if (!$customer) {
    header('Location: index.php?error=Kunde nicht gefunden');
    exit;
}

$contacts = Customer::getContacts($customerId);
$notes = Customer::getNotes($customerId);
$statistics = Customer::getStatistics($customerId);

$customerEquipment = [];
if (db()->tableExists('equipment')) {
    require_once __DIR__ . '/../maintenance/maintenance.class.php';
    $customerEquipment = MaintenanceManager::getAllEquipment(['customer_id' => (int)$customerId], 80, 0);
}

// Neue Notiz hinzufügen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['note'])) {
    $user = Auth::getCurrentUser();
    Customer::addNote($customerId, $_POST['note'], $user['id']);
    header('Location: view.php?id=' . $customerId . '#notes');
    exit;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($customer['company_name'] ?? $customer['last_name']); ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>
                <?php 
                if ($customer['company_name']) {
                    echo htmlspecialchars($customer['company_name']);
                } else {
                    echo htmlspecialchars(trim($customer['first_name'] . ' ' . $customer['last_name']));
                }
                ?>
            </h1>
            <div class="page-actions">
                <a href="form.php?id=<?php echo $customerId; ?>" class="btn btn-warning">Bearbeiten</a>
                <a href="index.php" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>
        
        <div class="detail-grid">
            <!-- Basisdaten -->
            <div class="detail-card">
                <h3>Basisdaten</h3>
                <table class="detail-table">
                    <tr>
                        <th>Kundennummer:</th>
                        <td><?php echo htmlspecialchars($customer['customer_number']); ?></td>
                    </tr>
                    <tr>
                        <th>Status:</th>
                        <td>
                            <span class="status-badge status-<?php echo $customer['status']; ?>">
                                <?php 
                                $statusLabels = ['active' => 'Aktiv', 'inactive' => 'Inaktiv', 'prospect' => 'Interessent'];
                                echo $statusLabels[$customer['status']] ?? $customer['status'];
                                ?>
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <th>Name:</th>
                        <td><?php echo htmlspecialchars(trim($customer['salutation'] . ' ' . $customer['first_name'] . ' ' . $customer['last_name'])); ?></td>
                    </tr>
                    <tr>
                        <th>E-Mail:</th>
                        <td><a href="mailto:<?php echo htmlspecialchars($customer['email']); ?>"><?php echo htmlspecialchars($customer['email']); ?></a></td>
                    </tr>
                    <tr>
                        <th>Telefon:</th>
                        <td><?php echo htmlspecialchars($customer['phone'] ?? '-'); ?></td>
                    </tr>
                    <tr>
                        <th>Mobil:</th>
                        <td><?php echo htmlspecialchars($customer['mobile'] ?? '-'); ?></td>
                    </tr>
                    <tr>
                        <th>Fax:</th>
                        <td><?php echo htmlspecialchars($customer['fax'] ?? '-'); ?></td>
                    </tr>
                    <tr>
                        <th>Website:</th>
                        <td>
                            <?php if ($customer['website']): ?>
                                <a href="<?php echo htmlspecialchars($customer['website']); ?>" target="_blank"><?php echo htmlspecialchars($customer['website']); ?></a>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
            </div>
            
            <!-- Adresse -->
            <div class="detail-card">
                <h3>Adresse</h3>
                <p>
                    <?php echo htmlspecialchars($customer['street'] ?? ''); ?><br>
                    <?php echo htmlspecialchars($customer['zip_code'] ?? ''); ?> <?php echo htmlspecialchars($customer['city'] ?? ''); ?><br>
                    <?php echo htmlspecialchars($customer['country'] ?? 'Deutschland'); ?>
                </p>
            </div>
            
            <!-- Steuerliche Informationen -->
            <div class="detail-card">
                <h3>Steuerliche Informationen</h3>
                <table class="detail-table">
                    <tr>
                        <th>Steuernummer:</th>
                        <td><?php echo htmlspecialchars($customer['tax_number'] ?? '-'); ?></td>
                    </tr>
                    <tr>
                        <th>USt-IdNr.:</th>
                        <td><?php echo htmlspecialchars($customer['vat_id'] ?? '-'); ?></td>
                    </tr>
                </table>
            </div>
            
            <!-- Statistik -->
            <div class="detail-card">
                <h3>Statistik</h3>
                <table class="detail-table">
                    <tr>
                        <th>Angebote:</th>
                        <td><?php echo $statistics['offers']['count']; ?> (<?php echo number_format($statistics['offers']['total'], 2, ',', '.'); ?> €)</td>
                    </tr>
                    <tr>
                        <th>Aufträge:</th>
                        <td><?php echo $statistics['orders']['count']; ?> (<?php echo number_format($statistics['orders']['total'], 2, ',', '.'); ?> €)</td>
                    </tr>
                    <tr>
                        <th>Rechnungen:</th>
                        <td><?php echo $statistics['invoices']['count']; ?> (<?php echo number_format($statistics['invoices']['total'], 2, ',', '.'); ?> €)</td>
                    </tr>
                    <tr>
                        <th>Bereits bezahlt:</th>
                        <td><?php echo number_format($statistics['invoices']['paid'], 2, ',', '.'); ?> €</td>
                    </tr>
                    <tr>
                        <th>Projekte:</th>
                        <td><?php echo $statistics['projects']['count']; ?></td>
                    </tr>
                </table>
            </div>

            <?php if (!empty($customerEquipment)): ?>
            <div class="detail-card full-width">
                <h3>Installierte Anlagen & Wartung</h3>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Bezeichnung</th>
                            <th>Typ</th>
                            <th>Nächste Wartung</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($customerEquipment as $eq): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($eq['name']); ?></td>
                            <td><?php echo htmlspecialchars($eq['device_type']); ?></td>
                            <td><?php echo !empty($eq['next_maintenance_date']) ? date('d.m.Y', strtotime($eq['next_maintenance_date'])) : '–'; ?></td>
                            <td><a href="../maintenance/equipment_form.php?id=<?php echo (int)$eq['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <a href="../maintenance/equipment_form.php?customer_id=<?php echo (int)$customerId; ?>" class="btn btn-secondary">+ Anlage erfassen</a>
                <a href="../maintenance/reminders.php?customer_id=<?php echo (int)$customerId; ?>" class="btn btn-secondary">Erinnerungen</a>
            </div>
            <?php elseif (db()->tableExists('equipment')): ?>
            <div class="detail-card full-width">
                <h3>Installierte Anlagen & Wartung</h3>
                <p>Noch keine Anlage hinterlegt.</p>
                <a href="../maintenance/equipment_form.php?customer_id=<?php echo (int)$customerId; ?>" class="btn btn-primary">+ Anlage erfassen</a>
            </div>
            <?php endif; ?>
            
            <!-- Kontakte -->
            <div class="detail-card full-width">
                <h3>Kontakte</h3>
                <?php if (empty($contacts)): ?>
                    <p>Keine Kontakte vorhanden.</p>
                <?php else: ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>E-Mail</th>
                                <th>Telefon</th>
                                <th>Mobil</th>
                                <th>Abteilung</th>
                                <th>Position</th>
                                <th>Hauptkontakt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($contacts as $contact): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars(trim($contact['salutation'] . ' ' . $contact['first_name'] . ' ' . $contact['last_name'])); ?></td>
                                    <td><?php echo htmlspecialchars($contact['email'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($contact['phone'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($contact['mobile'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($contact['department'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($contact['position'] ?? '-'); ?></td>
                                    <td><?php echo $contact['is_main_contact'] ? '✓' : '-'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                <a href="contact_form.php?customer_id=<?php echo $customerId; ?>" class="btn btn-secondary">+ Kontakt hinzufügen</a>
            </div>
            
            <!-- Notizen -->
            <div class="detail-card full-width" id="notes">
                <h3>Notizen</h3>
                
                <form method="POST" action="" class="note-form">
                    <div class="form-group">
                        <textarea name="note" rows="3" placeholder="Neue Notiz hinzufügen..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Notiz speichern</button>
                </form>
                
                <?php if (empty($notes)): ?>
                    <p>Keine Notizen vorhanden.</p>
                <?php else: ?>
                    <div class="notes-list">
                        <?php foreach ($notes as $note): ?>
                            <div class="note-item">
                                <div class="note-meta">
                                    <span class="note-author">
                                        <?php echo htmlspecialchars($note['first_name'] . ' ' . $note['last_name']); ?>
                                    </span>
                                    <span class="note-date">
                                        <?php echo date('d.m.Y H:i', strtotime($note['created_at'])); ?>
                                    </span>
                                </div>
                                <div class="note-content">
                                    <?php echo nl2br(htmlspecialchars($note['note'])); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>