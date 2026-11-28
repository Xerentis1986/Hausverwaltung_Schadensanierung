<?php
/**
 * Artikel Detailansicht
 * CRM & ERP System - Lagerverwaltung
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/article.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}
Auth::requireLogin();

$articleId = $_GET['id'] ?? null;
if (!$articleId) {
    header('Location: index.php?error=Keine Artikel-ID angegeben');
    exit;
}

$article = Article::getById($articleId);
if (!$article) {
    header('Location: index.php?error=Artikel nicht gefunden');
    exit;
}

$stockMovements = Article::getStockMovements($articleId, 20);

require_once __DIR__ . '/../settings/settings.class.php';
$hauptwgLabel = null;
if (!empty($article['datanorm_group_1'])) {
    $hauptwgLabel = Settings::getWarengruppeName($article['datanorm_group_1']);
}
$setComponents = [];
$componentArticleIds = [];
if (db()->tableExists('datanorm_set_components')) {
    $setComponents = db()->fetchAll(
        'SELECT * FROM datanorm_set_components WHERE set_article_number = ? ORDER BY line_no',
        [$article['article_number']]
    );
    if (!empty($setComponents)) {
        $nums = array_unique(array_column($setComponents, 'component_article_number'));
        $nums = array_filter(array_map('trim', $nums));
        if (!empty($nums)) {
            $placeholders = implode(',', array_fill(0, count($nums), '?'));
            $rows = db()->fetchAll(
                "SELECT id, article_number FROM articles WHERE article_number IN ($placeholders)",
                array_values($nums)
            );
            foreach ($rows as $r) {
                $componentArticleIds[$r['article_number']] = (int) $r['id'];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($article['name']); ?> - Artikeldetails</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .article-header {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .article-number {
            font-size: 0.9em;
            color: #666;
        }
        .stock-display {
            font-size: 2em;
            font-weight: bold;
            text-align: center;
            padding: 20px;
            border-radius: 8px;
        }
        .stock-ok { background: #d4edda; color: #155724; }
        .stock-warning { background: #fff3cd; color: #856404; }
        .stock-low { background: #f8d7da; color: #721c24; }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }
        .info-item {
            padding: 10px;
            background: #f8f9fa;
            border-radius: 4px;
        }
        .info-label {
            font-size: 0.85em;
            color: #666;
        }
        .info-value {
            font-weight: bold;
            font-size: 1.1em;
        }
        .movement-in { color: #28a745; }
        .movement-out { color: #dc3545; }
        .movement-adjustment { color: #ffc107; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <div>
                <h1><?php echo htmlspecialchars($article['name']); ?></h1>
                <span class="article-number">Art.-Nr.: <?php echo htmlspecialchars($article['article_number']); ?></span>
                <?php if (!empty($article['is_set_article'])): ?>
                    <span class="badge badge-info" style="margin-left:8px;">Set-Artikel</span>
                <?php endif; ?>
            </div>
            <div class="page-actions">
                <button type="button" class="btn btn-secondary" data-label-print-open data-article-id="<?php echo (int) $article['id']; ?>">🏷 Etikett drucken</button>
                <a href="form.php?id=<?php echo $article['id']; ?>" class="btn btn-primary">Bearbeiten</a>
                <a href="index.php" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>
        
        <!-- Bestandsanzeige -->
        <?php 
        $stockClass = 'stock-ok';
        if ($article['stock_quantity'] <= $article['reorder_point'] && $article['reorder_point'] > 0) {
            $stockClass = 'stock-low';
        } elseif ($article['stock_quantity'] <= $article['reorder_point'] * 1.5 && $article['reorder_point'] > 0) {
            $stockClass = 'stock-warning';
        }
        ?>
        <div class="stock-display <?php echo $stockClass; ?>">
            <?php echo number_format($article['stock_quantity'], 2, ',', '.'); ?> <?php echo htmlspecialchars($article['unit']); ?>
            <div style="font-size: 0.5em; margin-top: 10px;">
                Meldebestand: <?php echo number_format($article['reorder_point'], 2, ',', '.'); ?> <?php echo htmlspecialchars($article['unit']); ?>
            </div>
        </div>
        
        <!-- Artikelinformationen -->
        <div class="form-section">
            <h3>Artikelinformationen</h3>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Einkaufspreis</div>
                    <div class="info-value"><?php echo number_format($article['purchase_price'], 2, ',', '.'); ?> €</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Verkaufspreis</div>
                    <div class="info-value"><?php echo number_format($article['selling_price'], 2, ',', '.'); ?> €</div>
                </div>
                <div class="info-item">
                    <div class="info-label">MwSt.</div>
                    <div class="info-value"><?php echo $article['tax_rate']; ?> %</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Lagerort</div>
                    <div class="info-value"><?php echo htmlspecialchars($article['storage_location'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">EAN / GTIN</div>
                    <div class="info-value"><?php echo htmlspecialchars($article['barcode'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Matchcode</div>
                    <div class="info-value"><?php echo htmlspecialchars($article['datanorm_matchcode'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Rabattgruppe</div>
                    <div class="info-value"><?php echo htmlspecialchars($article['discount_group'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Artikelkategorie</div>
                    <div class="info-value"><?php
                        $cn = trim((string)($article['article_category_display'] ?? ''));
                        echo $cn !== '' ? htmlspecialchars($cn) : '—';
                    ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Hauptwarengruppe (Code)</div>
                    <div class="info-value"><?php
                        $hw = trim((string)($article['datanorm_group_1'] ?? ''));
                        if ($hw === '') {
                            echo '—';
                        } else {
                            echo htmlspecialchars($hw);
                            $lbl = $hauptwgLabel !== null ? trim((string)$hauptwgLabel) : '';
                            if ($lbl !== '' && strcasecmp($lbl, $hw) !== 0) {
                                echo ' – ' . htmlspecialchars($lbl);
                            }
                        }
                    ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Warengruppe</div>
                    <div class="info-value"><?php echo htmlspecialchars($article['datanorm_group_2'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Preiskennzeichen</div>
                    <div class="info-value"><?php echo htmlspecialchars($article['price_indicator'] ?? '-'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Min. Verp. Menge</div>
                    <div class="info-value"><?php echo isset($article['min_sales_qty']) && $article['min_sales_qty'] !== null ? number_format((float)$article['min_sales_qty'], 3, ',', '.') : '-'; ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Status</div>
                    <div class="info-value">
                        <?php if ($article['is_active']): ?>
                            <span class="badge badge-success">Aktiv</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">Inaktiv</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-label">Lagerwert</div>
                    <div class="info-value"><?php echo number_format($article['stock_quantity'] * $article['purchase_price'], 2, ',', '.'); ?> €</div>
                </div>
            </div>
            
            <?php if ($article['description']): ?>
                <div style="margin-top: 15px;">
                    <div class="info-label">Beschreibung</div>
                    <p><?php echo nl2br(htmlspecialchars($article['description'])); ?></p>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($setComponents)): ?>
        <div class="form-section">
            <h3>Set-Stückliste (DATANORM DATASETS)</h3>
            <div class="data-table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Pos.</th>
                            <th>Menge</th>
                            <th>Komponente (Art.-Nr.)</th>
                            <th>Text (Zeile)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($setComponents as $row): ?>
                            <tr>
                                <td><?php echo (int) $row['line_no']; ?></td>
                                <td><?php echo htmlspecialchars(rtrim(rtrim(number_format((float) $row['quantity'], 4, ',', '.'), '0'), ',') ?: '0'); ?></td>
                                <td>
                                    <?php
                                    $comp = $row['component_article_number'];
                                    $cid = $componentArticleIds[$comp] ?? null;
                                    if ($cid): ?>
                                        <a href="view.php?id=<?php echo $cid; ?>"><?php echo htmlspecialchars($comp); ?></a>
                                    <?php else: ?>
                                        <?php echo htmlspecialchars($comp); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($row['line_label'] ?? ''); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Lagerbewegungen -->
        <div class="form-section">
            <h3>Lagerbewegungen</h3>
            <?php if (empty($stockMovements)): ?>
                <p>Keine Lagerbewegungen vorhanden.</p>
            <?php else: ?>
                <div class="data-table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Datum</th>
                                <th>Typ</th>
                                <th>Menge</th>
                                <th>Alter Bestand</th>
                                <th>Neuer Bestand</th>
                                <th>Referenz</th>
                                <th>Benutzer</th>
                                <th>Notiz</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stockMovements as $movement): ?>
                                <?php
                                $typeClass = 'movement-' . $movement['movement_type'];
                                $typeLabel = [
                                    'in' => 'Zugang',
                                    'out' => 'Abgang',
                                    'adjustment' => 'Korrektur',
                                    'transfer' => 'Umlagerung'
                                ][$movement['movement_type']] ?? $movement['movement_type'];
                                ?>
                                <tr>
                                    <td><?php echo date('d.m.Y H:i', strtotime($movement['created_at'])); ?></td>
                                    <td class="<?php echo $typeClass; ?>"><?php echo $typeLabel; ?></td>
                                    <td><?php echo number_format($movement['quantity'], 2, ',', '.'); ?></td>
                                    <td><?php echo number_format($movement['old_stock'], 2, ',', '.'); ?></td>
                                    <td><?php echo number_format($movement['new_stock'], 2, ',', '.'); ?></td>
                                    <td><?php echo htmlspecialchars($movement['reference_type']); ?></td>
                                    <td><?php echo htmlspecialchars(($movement['first_name'] ?? '') . ' ' . ($movement['last_name'] ?? '')); ?></td>
                                    <td><?php echo htmlspecialchars($movement['notes'] ?? ''); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </main>
    
    <link rel="stylesheet" href="../../../labels/assets/label_print.css">
    <?php
    require_once __DIR__ . '/../../../../templates/paths.php';
    $r = crm_path_to_root();
    include __DIR__ . '/../../../labels/includes/label_print_dialog.php';
    ?>
    <script src="../../../labels/assets/label_print.js?v=3"></script>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
