<?php
/**
 * Lieferant Detailansicht
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}

Auth::requireLogin();

$supplierId = $_GET['id'] ?? null;
if (!$supplierId) {
    header('Location: index.php?error=Keine Lieferant-ID angegeben');
    exit;
}

$supplier = db()->fetchOne("SELECT * FROM suppliers WHERE id = ?", [$supplierId]);
if (!$supplier) {
    header('Location: index.php?error=Lieferant nicht gefunden');
    exit;
}

// Bestellungen dieses Lieferanten laden
$orders = db()->fetchAll(
    "SELECT * FROM purchase_orders WHERE supplier_id = ? ORDER BY created_at DESC",
    [$supplierId]
);

// Artikel dieses Lieferanten laden
$articles = db()->fetchAll(
    "SELECT * FROM articles WHERE supplier_id = ? ORDER BY name ASC",
    [$supplierId]
);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($supplier['company_name']); ?> - Lieferant</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .supplier-header {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }
        .info-item {
            padding: 10px;
            background: white;
            border-radius: 4px;
            border: 1px solid #e0e0e0;
        }
        .info-label {
            font-size: 0.85em;
            color: #666;
        }
        .info-value {
            font-weight: bold;
            font-size: 1.1em;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo htmlspecialchars($supplier['company_name']); ?></h1>
            <div class="page-actions">
                <a href="form.php?id=<?php echo $supplier['id']; ?>" class="btn btn-primary">Bearbeiten</a>
                <a href="index.php" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>
        
        <!-- Lieferanten-Header -->
        <div class="supplier-header">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <?php if ($supplier['supplier_number']): ?>
                        <span class="project-number">Lieferanten-Nr.: <?php echo htmlspecialchars($supplier['supplier_number']); ?></span>
                    <?php endif; ?>
                    <span class="badge <?php echo $supplier['is_active'] ? 'badge-success' : 'badge-secondary'; ?>" style="margin-left: 10px;">
                        <?php echo $supplier['is_active'] ? 'Aktiv' : 'Inaktiv'; ?>
                    </span>
                </div>
            </div>
        </div>
        
        <!-- Kontaktdaten -->
        <div class="form-section">
            <h3>Kontaktdaten</h3>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Ansprechpartner</div>
                    <div class="info-value"><?php echo htmlspecialchars($supplier['contact_person'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">E-Mail</div>
                    <div class="info-value"><?php echo htmlspecialchars($supplier['email'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Telefon</div>
                    <div class="info-value"><?php echo htmlspecialchars($supplier['phone'] ?? '-'); ?></div>
                </div>
            </div>
        </div>
        
        <!-- Adresse -->
        <div class="form-section">
            <h3>Adresse</h3>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Straße</div>
                    <div class="info-value"><?php echo htmlspecialchars($supplier['street'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">PLZ / Ort</div>
                    <div class="info-value"><?php echo htmlspecialchars(($supplier['zip_code'] ?? '') . ' ' . ($supplier['city'] ?? '')); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Land</div>
                    <div class="info-value"><?php echo htmlspecialchars($supplier['country'] ?? 'Deutschland'); ?></div>
                </div>
            </div>
        </div>
        
        <!-- Geschäftsdaten -->
        <div class="form-section">
            <h3>Geschäftsdaten</h3>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">UID-Nummer</div>
                    <div class="info-value"><?php echo htmlspecialchars($supplier['vat_id'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Zahlungsbedingungen</div>
                    <div class="info-value"><?php echo htmlspecialchars($supplier['payment_terms'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Lieferzeit</div>
                    <div class="info-value"><?php echo intval($supplier['delivery_time_days'] ?? 0); ?> Tage</div>
                </div>
            </div>
        </div>

        <?php if (db()->columnExists('suppliers', 'bank_name') && (!empty($supplier['bank_name']) || !empty($supplier['iban']) || !empty($supplier['bic']))): ?>
        <div class="form-section">
            <h3>Bankverbindung</h3>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Bank</div>
                    <div class="info-value"><?php echo htmlspecialchars($supplier['bank_name'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">IBAN</div>
                    <div class="info-value"><?php echo htmlspecialchars($supplier['iban'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">BIC / SWIFT</div>
                    <div class="info-value"><?php echo htmlspecialchars($supplier['bic'] ?? '-'); ?></div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Bestellungen -->
        <div class="form-section">
            <h3>Bestellungen (<?php echo count($orders); ?>)</h3>
            <?php if (empty($orders)): ?>
                <p>Keine Bestellungen vorhanden.</p>
            <?php else: ?>
                <div class="data-table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Bestell-Nr.</th>
                                <th>Datum</th>
                                <th>Betrag</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td><a href="../purchase_orders/view.php?id=<?php echo $order['id']; ?>"><?php echo htmlspecialchars($order['order_number']); ?></a></td>
                                    <td><?php echo !empty($order['order_date']) ? date('d.m.Y', strtotime($order['order_date'])) : '-'; ?></td>
                                    <td><?php echo number_format(floatval($order['total_amount'] ?? 0), 2, ',', '.'); ?> €</td>
                                    <td><span class="badge badge-secondary"><?php echo $order['status']; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Artikel -->
        <div class="form-section">
            <h3>Artikel dieses Lieferanten (<?php echo count($articles); ?>)</h3>
            <?php if (empty($articles)): ?>
                <p>Keine Artikel vorhanden.</p>
            <?php else: ?>
                <div class="data-table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Artikel-Nr.</th>
                                <th>Name</th>
                                <th>Einkaufspreis</th>
                                <th>Bestand</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($articles as $article): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($article['article_number']); ?></td>
                                    <td><a href="../articles/view.php?id=<?php echo $article['id']; ?>"><?php echo htmlspecialchars($article['name']); ?></a></td>
                                    <td><?php echo number_format(floatval($article['purchase_price'] ?? 0), 2, ',', '.'); ?> €</td>
                                    <td><?php echo number_format(floatval($article['stock_quantity'] ?? 0), 2, ',', '.'); ?> <?php echo htmlspecialchars($article['unit']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        
        <?php if ($supplier['notes']): ?>
            <div class="form-section">
                <h3>Notizen</h3>
                <p><?php echo nl2br(htmlspecialchars($supplier['notes'])); ?></p>
            </div>
        <?php endif; ?>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
