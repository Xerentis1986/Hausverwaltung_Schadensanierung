<?php
/**
 * Angebot kopieren und Kunde neu zuweisen
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/offer.class.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../common/copy_debug.php';
require_once __DIR__ . '/../documents/document_address_helper.php';

initDatabase();
Auth::requireLogin();

$offerId = (int)($_GET['id'] ?? $_POST['offer_id'] ?? 0);
if ($offerId <= 0) {
    header('Location: index.php?error=Keine Angebots-ID');
    exit;
}

$offer = Offer::getById($offerId);
if (!$offer) {
    header('Location: index.php?error=Angebot nicht gefunden');
    exit;
}
$items = Offer::getItems($offerId);
$customers = Customer::getAll([], 1000, 0);
copyDebugLog('offer', 'copy page loaded', ['offer_id' => $offerId, 'items' => count($items)]);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
    copyDebugLog('offer', 'post received', [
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
            'salutation' => trim((string)($_POST['new_customer_salutation'] ?? '')),
            'first_name' => trim((string)($_POST['new_customer_first_name'] ?? '')),
            'last_name' => trim((string)($_POST['new_customer_last_name'] ?? '')),
            'email' => trim((string)($_POST['new_customer_email'] ?? '')),
            'phone' => trim((string)($_POST['new_customer_phone'] ?? '')),
            'mobile' => trim((string)($_POST['new_customer_mobile'] ?? '')),
            'fax' => trim((string)($_POST['new_customer_fax'] ?? '')),
            'website' => trim((string)($_POST['new_customer_website'] ?? '')),
            'street' => trim((string)($_POST['new_customer_street'] ?? '')),
            'zip_code' => trim((string)($_POST['new_customer_zip_code'] ?? '')),
            'city' => trim((string)($_POST['new_customer_city'] ?? '')),
            'country' => trim((string)($_POST['new_customer_country'] ?? 'Österreich')),
            'billing_street' => trim((string)($_POST['new_customer_billing_street'] ?? '')),
            'billing_zip_code' => trim((string)($_POST['new_customer_billing_zip_code'] ?? '')),
            'billing_city' => trim((string)($_POST['new_customer_billing_city'] ?? '')),
            'billing_country' => trim((string)($_POST['new_customer_billing_country'] ?? 'Österreich')),
            'delivery_street' => trim((string)($_POST['new_customer_delivery_street'] ?? '')),
            'delivery_zip_code' => trim((string)($_POST['new_customer_delivery_zip_code'] ?? '')),
            'delivery_city' => trim((string)($_POST['new_customer_delivery_city'] ?? '')),
            'delivery_country' => trim((string)($_POST['new_customer_delivery_country'] ?? 'Österreich')),
            'tax_number' => trim((string)($_POST['new_customer_tax_number'] ?? '')),
            'vat_id' => trim((string)($_POST['new_customer_vat_id'] ?? '')),
            'status' => 'active',
            'notes' => trim((string)($_POST['new_customer_notes'] ?? '')),
            'assigned_to' => $_SESSION['user_id'] ?? null,
        ];
        if ($newCustomerData['company_name'] === '' && $newCustomerData['last_name'] === '') {
            $error = 'Bitte für den neuen Kunden mindestens Firmenname oder Nachname eingeben.';
        } else {
            $created = Customer::create($newCustomerData);
            copyDebugLog('offer', 'customer create result', $created);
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
        $offerData = [
            'customer_id' => $targetCustomerId,
            'contact_id' => null,
            'project_id' => null,
            'user_id' => $_SESSION['user_id'],
            'title' => 'Kopie: ' . ($offer['title'] ?? ''),
            'description' => $offer['description'] ?? null,
            'status' => 'draft',
            'valid_until' => null,
            'discount_percent' => $offer['discount_percent'] ?? 0,
            'tax_rate' => $offer['tax_rate'] ?? 20,
            'notes' => $offer['notes'] ?? null,
            'internal_notes' => $offer['internal_notes'] ?? null,
            'payment_term_id' => $offer['payment_term_id'] ?? null,
        ];
        foreach (documentAddressColumnNames() as $col) {
            $offerData[$col] = null;
        }

        $newItems = [];
        foreach ($items as $item) {
            $newItems[] = [
                'position' => $item['position'] ?? 1,
                'item_type' => $item['item_type'] ?? 'normal',
                'outline_position' => $item['outline_position'] ?? null,
                'description' => $item['description'] ?? '',
                'quantity' => $item['quantity'] ?? 1,
                'unit' => $item['unit'] ?? 'Stk',
                'unit_price' => $item['unit_price'] ?? 0,
                'discount_percent' => $item['discount_percent'] ?? 0,
                'discount_amount' => $item['discount_amount'] ?? 0,
                'total_price' => $item['total_price'] ?? 0,
            ];
        }

        $result = Offer::create($offerData, $newItems);
        copyDebugLog('offer', 'offer create result', $result);
        if (!empty($result['success'])) {
            header('Location: form.php?id=' . (int)$result['offer_id'] . '&success=' . urlencode('Angebot kopiert'));
            exit;
        }
        $error = $result['message'] ?? 'Kopie fehlgeschlagen.';
    }
    } catch (Throwable $e) {
        error_log('Offer copy failed: ' . $e->getMessage());
        copyDebugLog('offer', 'exception', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
        $error = 'Beim Kopieren ist ein technischer Fehler aufgetreten: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Angebot kopieren - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Angebot kopieren</h1>
        <a href="index.php" class="btn btn-secondary">← Zurück</a>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <form method="POST" class="form-container">
        <?php if (copyDebugEnabled()): ?><input type="hidden" name="debug" value="1"><?php endif; ?>
        <input type="hidden" name="offer_id" value="<?php echo (int)$offerId; ?>">
        <div class="form-section">
            <h3>Quelle</h3>
            <p><strong><?php echo htmlspecialchars($offer['offer_number']); ?></strong> - <?php echo htmlspecialchars($offer['title'] ?? '-'); ?></p>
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
                    <div class="form-group">
                        <label>Firmenname</label>
                        <input type="text" name="new_customer_company_name">
                    </div>
                    <div class="form-group">
                        <label>Kundentyp</label>
                        <select name="new_customer_customer_type">
                            <option value="private">Privat</option>
                            <option value="b2b">Firma (B2B)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Ansprechpartner</label>
                        <input type="text" name="new_customer_contact_person">
                    </div>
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
