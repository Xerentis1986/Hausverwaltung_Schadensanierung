<?php
/**
 * Auftrag kopieren und Kunde neu zuweisen
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/order.class.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../common/copy_debug.php';

initDatabase();
Auth::requireLogin();

$orderId = (int)($_GET['id'] ?? $_POST['order_id'] ?? 0);
if ($orderId <= 0) {
    header('Location: index.php?error=Keine Auftrags-ID');
    exit;
}

$order = Order::getById($orderId);
if (!$order) {
    header('Location: index.php?error=Auftrag nicht gefunden');
    exit;
}

$items = Order::getItems($orderId);
$customers = Customer::getAll([], 1000, 0);
copyDebugLog('order', 'copy page loaded', ['order_id' => $orderId, 'items' => count($items)]);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
    copyDebugLog('order', 'post received', [
        'customer_mode' => (string)($_POST['customer_mode'] ?? ''),
        'target_customer_id' => (string)($_POST['target_customer_id'] ?? ''),
    ]);
    $customerMode = (string)($_POST['customer_mode'] ?? 'existing');
    $targetCustomerId = 0;

    if ($customerMode === 'new') {
        $newCustomerData = [
            'customer_number' => '',
            'customer_type' => (string)($_POST['new_customer_customer_type'] ?? 'private'),
            'contact_person' => trim((string)($_POST['new_customer_contact_person'] ?? '')),
            'company_name' => trim((string)($_POST['new_customer_company_name'] ?? '')),
            'first_name' => trim((string)($_POST['new_customer_first_name'] ?? '')),
            'last_name' => trim((string)($_POST['new_customer_last_name'] ?? '')),
            'email' => trim((string)($_POST['new_customer_email'] ?? '')),
            'phone' => trim((string)($_POST['new_customer_phone'] ?? '')),
            'street' => trim((string)($_POST['new_customer_street'] ?? '')),
            'zip_code' => trim((string)($_POST['new_customer_zip_code'] ?? '')),
            'city' => trim((string)($_POST['new_customer_city'] ?? '')),
            'country' => trim((string)($_POST['new_customer_country'] ?? 'Österreich')),
            'status' => 'active',
            'assigned_to' => $_SESSION['user_id'] ?? null,
        ];
        if ($newCustomerData['company_name'] === '' && $newCustomerData['last_name'] === '') {
            $error = 'Bitte für den neuen Kunden mindestens Firmenname oder Nachname eingeben.';
        } else {
            $created = Customer::create($newCustomerData);
            copyDebugLog('order', 'customer create result', $created);
            if (empty($created['success'])) {
                $error = $created['message'] ?? 'Kunde konnte nicht angelegt werden.';
            } else {
                $targetCustomerId = (int)$created['customer_id'];
            }
        }
    } else {
        $targetCustomerId = (int)($_POST['target_customer_id'] ?? 0);
        if ($targetCustomerId <= 0) {
            $error = 'Bitte einen Kunden auswählen.';
        }
    }

    if ($error === '') {
        $orderData = [
            'customer_id' => $targetCustomerId,
            'contact_id' => null,
            'project_id' => null,
            'user_id' => $_SESSION['user_id'],
            'title' => 'Kopie: ' . ($order['title'] ?? ''),
            'description' => $order['description'] ?? null,
            'status' => 'draft',
            'order_date' => date('Y-m-d'),
            'discount_percent' => $order['discount_percent'],
            'tax_rate' => $order['tax_rate'],
            'notes' => $order['notes'] ?? null,
            'internal_notes' => $order['internal_notes'] ?? null
        ];

        $newItems = [];
        foreach ($items as $item) {
            $newItems[] = [
                'position' => $item['position'],
                'article_id' => !empty($item['article_id']) ? (int)$item['article_id'] : null,
                'item_type' => $item['item_type'] ?? 'normal',
                'outline_position' => isset($item['outline_position']) && $item['outline_position'] !== '' ? (int)$item['outline_position'] : null,
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit' => $item['unit'],
                'unit_price' => $item['unit_price'],
                'discount_percent' => $item['discount_percent'],
                'discount_amount' => $item['discount_amount'] ?? 0,
                'total_price' => $item['total_price']
            ];
        }

        $result = Order::create($orderData, $newItems);
        copyDebugLog('order', 'order create result', $result);
        if (!empty($result['success'])) {
            header('Location: form.php?id=' . (int)$result['order_id'] . '&success=' . urlencode('Auftrag kopiert'));
            exit;
        }
        $error = $result['message'] ?? 'Kopie fehlgeschlagen.';
    }
    } catch (Throwable $e) {
        error_log('Order copy failed: ' . $e->getMessage());
        copyDebugLog('order', 'exception', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
        $error = 'Beim Kopieren ist ein technischer Fehler aufgetreten: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Auftrag kopieren - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Auftrag kopieren</h1>
        <a href="index.php" class="btn btn-secondary">← Zurück</a>
    </div>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <form method="POST" class="form-container">
        <?php if (copyDebugEnabled()): ?><input type="hidden" name="debug" value="1"><?php endif; ?>
        <input type="hidden" name="order_id" value="<?php echo (int)$orderId; ?>">
        <div class="form-section">
            <h3>Quelle</h3>
            <p><strong><?php echo htmlspecialchars($order['order_number']); ?></strong> - <?php echo htmlspecialchars($order['title'] ?? '-'); ?></p>
        </div>
        <div class="form-section">
            <h3>Zielkunde</h3>
            <div class="form-row">
                <div class="form-group" style="flex:0 0 220px;">
                    <label>Modus</label>
                    <select id="customer_mode" name="customer_mode">
                        <option value="existing">Bestehenden Kunden wählen</option>
                        <option value="new">Neuen Kunden anlegen</option>
                    </select>
                </div>
            </div>
            <div id="existing_customer_wrap">
                <div class="form-row">
                    <div class="form-group">
                        <label for="customer_search">Kunde suchen</label>
                        <input type="text" id="customer_search" placeholder="Name eingeben...">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="target_customer_id">Kunde</label>
                        <select id="target_customer_id" name="target_customer_id" required>
                            <option value="">- Kunde auswählen -</option>
                            <?php foreach ($customers as $c): $label = trim(($c['company_name'] ?? '') ?: trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''))); ?>
                                <option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div id="new_customer_wrap" style="display:none;">
                <div class="form-row">
                    <div class="form-group"><label>Firmenname</label><input type="text" name="new_customer_company_name"></div>
                    <div class="form-group"><label>Kundentyp</label><select name="new_customer_customer_type"><option value="private">Privat</option><option value="b2b">Firma (B2B)</option></select></div>
                    <div class="form-group"><label>Ansprechpartner</label><input type="text" name="new_customer_contact_person"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Vorname</label><input type="text" name="new_customer_first_name"></div>
                    <div class="form-group"><label>Nachname</label><input type="text" name="new_customer_last_name"></div>
                    <div class="form-group"><label>E-Mail</label><input type="email" name="new_customer_email"></div>
                    <div class="form-group"><label>Telefon</label><input type="text" name="new_customer_phone"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Straße</label><input type="text" name="new_customer_street"></div>
                    <div class="form-group"><label>PLZ</label><input type="text" name="new_customer_zip_code"></div>
                    <div class="form-group"><label>Ort</label><input type="text" name="new_customer_city"></div>
                    <div class="form-group"><label>Land</label><input type="text" name="new_customer_country" value="Österreich"></div>
                </div>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Beleg kopieren</button>
            <a href="index.php" class="btn btn-secondary">Abbrechen</a>
        </div>
    </form>
</main>
<script>
(function() {
    const mode = document.getElementById('customer_mode');
    const ex = document.getElementById('existing_customer_wrap');
    const nw = document.getElementById('new_customer_wrap');
    const target = document.getElementById('target_customer_id');
    const search = document.getElementById('customer_search');
    function syncMode() {
        const isNew = mode.value === 'new';
        ex.style.display = isNew ? 'none' : 'block';
        nw.style.display = isNew ? 'block' : 'none';
        target.required = !isNew;
    }
    mode.addEventListener('change', syncMode);
    syncMode();
    search.addEventListener('input', function() {
        const q = (search.value || '').toLowerCase();
        Array.from(target.options).forEach((o, idx) => {
            if (idx === 0) return;
            o.hidden = q !== '' && !o.text.toLowerCase().includes(q);
        });
    });
})();
</script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
