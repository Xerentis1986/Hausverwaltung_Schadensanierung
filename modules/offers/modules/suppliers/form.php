<?php
/**
 * Lieferant Formular (Erstellen/Bearbeiten)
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
$supplier = null;
$isEdit = false;

if ($supplierId) {
    $supplier = db()->fetchOne("SELECT * FROM suppliers WHERE id = ?", [$supplierId]);
    if (!$supplier) {
        header('Location: index.php?error=Lieferant nicht gefunden');
        exit;
    }
    $isEdit = true;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    
    $nullIfEmpty = function($value) {
        return (isset($value) && $value !== '') ? $value : null;
    };
    
    $supplierData = [
        'company_name' => $data['company_name'],
        'contact_person' => $nullIfEmpty($data['contact_person'] ?? null),
        'email' => $nullIfEmpty($data['email'] ?? null),
        'phone' => $nullIfEmpty($data['phone'] ?? null),
        'street' => $nullIfEmpty($data['street'] ?? null),
        'zip_code' => $nullIfEmpty($data['zip_code'] ?? null),
        'city' => $nullIfEmpty($data['city'] ?? null),
        'country' => $data['country'] ?? 'Österreich',
        'vat_id' => $nullIfEmpty($data['vat_id'] ?? null),
        'payment_terms' => $nullIfEmpty($data['payment_terms'] ?? null),
        'delivery_time_days' => intval($data['delivery_time_days'] ?? 0),
        'is_active' => isset($data['is_active']) ? 1 : 0,
        'notes' => $nullIfEmpty($data['notes'] ?? null)
    ];
    if (db()->columnExists('suppliers', 'bank_name')) {
        $supplierData['bank_name'] = $nullIfEmpty($data['bank_name'] ?? null);
        $supplierData['iban'] = $nullIfEmpty($data['iban'] ?? null);
        $supplierData['bic'] = $nullIfEmpty($data['bic'] ?? null);
    }
    
    try {
        if ($isEdit) {
            db()->update('suppliers', $supplierData, "id = ?", [$supplierId]);
            header('Location: index.php?success=Lieferant aktualisiert');
        } else {
            // Lieferantennummer generieren
            $prefix = 'LI' . date('Y');
            $result = db()->fetchOne(
                "SELECT MAX(CAST(SUBSTRING(supplier_number, 7) AS UNSIGNED)) as max_num 
                 FROM suppliers WHERE supplier_number LIKE ?",
                [$prefix . '%']
            );
            $nextNum = ($result['max_num'] ?? 0) + 1;
            $supplierData['supplier_number'] = $prefix . str_pad($nextNum, 4, '0', STR_PAD_LEFT);
            
            db()->insert('suppliers', $supplierData);
            header('Location: index.php?success=Lieferant erstellt');
        }
        exit;
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $isEdit ? 'Lieferant bearbeiten' : 'Neuer Lieferant'; ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo $isEdit ? 'Lieferant bearbeiten' : 'Neuer Lieferant'; ?></h1>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="" class="form-container">
            <div class="form-sections">
                <!-- Basisdaten -->
                <div class="form-section">
                    <h3>Firmendaten</h3>
                    
                    <div class="form-group">
                        <label for="company_name">Firmenname *</label>
                        <input type="text" id="company_name" name="company_name" value="<?php echo htmlspecialchars($supplier['company_name'] ?? ''); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="contact_person">Ansprechpartner</label>
                        <input type="text" id="contact_person" name="contact_person" value="<?php echo htmlspecialchars($supplier['contact_person'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="email">E-Mail</label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($supplier['email'] ?? ''); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="phone">Telefon</label>
                            <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($supplier['phone'] ?? ''); ?>">
                        </div>
                    </div>
                </div>
                
                <!-- Adresse -->
                <div class="form-section">
                    <h3>Adresse</h3>
                    
                    <div class="form-group">
                        <label for="street">Straße</label>
                        <input type="text" id="street" name="street" value="<?php echo htmlspecialchars($supplier['street'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="zip_code">PLZ</label>
                            <input type="text" id="zip_code" name="zip_code" list="supplier_zip_suggestions" value="<?php echo htmlspecialchars($supplier['zip_code'] ?? ''); ?>">
                            <datalist id="supplier_zip_suggestions"></datalist>
                        </div>
                        
                        <div class="form-group">
                            <label for="city">Ort</label>
                            <input type="text" id="city" name="city" list="supplier_city_suggestions" value="<?php echo htmlspecialchars($supplier['city'] ?? ''); ?>">
                            <datalist id="supplier_city_suggestions"></datalist>
                            <select id="supplier_city_multi_select" style="display:none;margin-top:6px;"></select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="country">Land</label>
                        <input type="text" id="country" name="country" value="<?php echo htmlspecialchars($supplier['country'] ?? 'Österreich'); ?>">
                    </div>
                </div>
                
                <!-- Steuer & Zahlung -->
                <div class="form-section">
                    <h3>Steuer & Zahlung</h3>
                    
                    <div class="form-group">
                        <label for="vat_id">UID-Nummer</label>
                        <input type="text" id="vat_id" name="vat_id" value="<?php echo htmlspecialchars($supplier['vat_id'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="payment_terms">Zahlungsbedingungen</label>
                        <input type="text" id="payment_terms" name="payment_terms" value="<?php echo htmlspecialchars($supplier['payment_terms'] ?? ''); ?>" placeholder="z.B. 14 Tage netto">
                    </div>
                    
                    <div class="form-group">
                        <label for="delivery_time_days">Lieferzeit (Tage)</label>
                        <input type="number" id="delivery_time_days" name="delivery_time_days" value="<?php echo intval($supplier['delivery_time_days'] ?? 0); ?>" min="0">
                    </div>
                    <?php if (db()->columnExists('suppliers', 'bank_name')): ?>
                    <div class="form-group">
                        <label for="bank_name">Bank</label>
                        <input type="text" id="bank_name" name="bank_name" value="<?php echo htmlspecialchars($supplier['bank_name'] ?? ''); ?>" placeholder="z. B. Erste Bank">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="iban">IBAN</label>
                            <input type="text" id="iban" name="iban" value="<?php echo htmlspecialchars($supplier['iban'] ?? ''); ?>" placeholder="AT12 3456 7890 1234 5678" maxlength="34">
                        </div>
                        <div class="form-group">
                            <label for="bic">BIC / SWIFT</label>
                            <input type="text" id="bic" name="bic" value="<?php echo htmlspecialchars($supplier['bic'] ?? ''); ?>" placeholder="GIBAATWWXXX" maxlength="11">
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Weitere Einstellungen -->
                <div class="form-section">
                    <h3>Weitere Einstellungen</h3>
                    
                    <div class="form-group">
                        <label for="notes">Notizen</label>
                        <textarea id="notes" name="notes" rows="3"><?php echo htmlspecialchars($supplier['notes'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="is_active" value="1" <?php echo ($supplier['is_active'] ?? 1) ? 'checked' : ''; ?>>
                            Aktiv
                        </label>
                    </div>
                </div>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <a href="index.php" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
    </main>
    
    <script>
    (function() {
        const endpointCandidates = [
            '/modules/common/at_postal_lookup.php',
            '../common/at_postal_lookup.php'
        ];
        const zipInput = document.getElementById('zip_code');
        const cityInput = document.getElementById('city');
        const zipList = document.getElementById('supplier_zip_suggestions');
        const cityList = document.getElementById('supplier_city_suggestions');
        const multiSelect = document.getElementById('supplier_city_multi_select');
        if (!zipInput || !cityInput) return;

        async function lookup(mode, q) {
            if (!q || q.length < 2) return [];
            for (const endpoint of endpointCandidates) {
                try {
                    const resp = await fetch(endpoint + '?mode=' + encodeURIComponent(mode) + '&q=' + encodeURIComponent(q) + '&limit=20', { credentials: 'same-origin' });
                    if (!resp.ok) {
                        continue;
                    }
                    const data = await resp.json();
                    return Array.isArray(data.matches) ? data.matches : [];
                } catch (e) {
                    // nächster Kandidat
                }
            }
            return [];
        }

        function setDatalistOptions(listEl, values) {
            listEl.innerHTML = '';
            values.forEach(v => {
                const opt = document.createElement('option');
                opt.value = v;
                listEl.appendChild(opt);
            });
        }

        function hideMultiSelect() {
            if (!multiSelect) return;
            multiSelect.style.display = 'none';
            multiSelect.innerHTML = '';
        }

        function showMultiSelect(places) {
            if (!multiSelect) return;
            multiSelect.innerHTML = '<option value="">Ort auswählen ...</option>';
            places.forEach(p => {
                const opt = document.createElement('option');
                opt.value = p;
                opt.textContent = p;
                multiSelect.appendChild(opt);
            });
            multiSelect.style.display = 'block';
        }

        function normalizePostal(raw) {
            const v = (raw || '').trim();
            const m = v.match(/(\d{4})/);
            return m ? m[1] : v;
        }

        zipInput.addEventListener('input', async function() {
            const q = normalizePostal(zipInput.value);
            const rows = await lookup('postal', q);
            setDatalistOptions(zipList, rows.map(r => r.postal_code + ' ' + r.place_name));
            const exact = rows.find(r => r.postal_code === q) || rows[0];
            if (exact && exact.places && exact.places.length > 0) {
                setDatalistOptions(cityList, exact.places);
                if (!cityInput.value || !exact.places.includes(cityInput.value)) {
                    cityInput.value = exact.places[0];
                }
                if (q && q.length === 4) {
                    zipInput.value = q;
                }
                if (exact.places.length > 1) {
                    showMultiSelect(exact.places);
                } else {
                    hideMultiSelect();
                }
            } else {
                hideMultiSelect();
            }
        });

        cityInput.addEventListener('input', async function() {
            const q = (cityInput.value || '').trim();
            const rows = await lookup('place', q);
            setDatalistOptions(cityList, rows.map(r => r.place_name + ' (' + r.postal_code + ')'));
            const exact = rows.find(r => (r.place_name || '').toLowerCase() === q.toLowerCase());
            if (exact && exact.postal_codes && exact.postal_codes.length === 1) {
                zipInput.value = exact.postal_codes[0];
            }
            hideMultiSelect();
        });

        zipInput.addEventListener('change', function() {
            const val = (zipInput.value || '').trim();
            const m = val.match(/^(\d{4})\s+/);
            if (m) {
                zipInput.value = m[1];
                const cityFromMixed = val.replace(/^(\d{4})\s+/, '').trim();
                if (cityFromMixed) cityInput.value = cityFromMixed;
            }
        });

        cityInput.addEventListener('change', function() {
            const val = (cityInput.value || '').trim();
            const m = val.match(/^(.*?)\s+\((\d{4})\)$/);
            if (m) {
                cityInput.value = m[1];
                zipInput.value = m[2];
            }
            hideMultiSelect();
        });

        if (multiSelect) {
            multiSelect.addEventListener('change', function() {
                const v = (multiSelect.value || '').trim();
                if (v) cityInput.value = v;
            });
        }
    })();
    </script>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
