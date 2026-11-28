<?php
/**
 * Kunden Formular (Erstellen/Bearbeiten)
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/customer.class.php';

initDatabase();
Auth::requireLogin();

$customerId = $_GET['id'] ?? null;
$customer = null;
$contacts = [];
$isEdit = false;

if ($customerId) {
    $customer = Customer::getById($customerId);
    if (!$customer) {
        header('Location: index.php?error=Kunde nicht gefunden');
        exit;
    }
    $contacts = Customer::getContacts($customerId);
    $isEdit = true;
}

$users = Auth::getFilterUsers();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    
    try {
        if ($isEdit) {
            $result = Customer::update($customerId, $data);
            if ($result['success']) {
                header('Location: index.php?success=Kunde erfolgreich aktualisiert');
                exit;
            } else {
                $error = $result['message'];
            }
        } else {
            $result = Customer::create($data);
            if ($result['success']) {
                header('Location: index.php?success=Kunde erfolgreich erstellt');
                exit;
            } else {
                $error = $result['message'];
            }
        }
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
    <title><?php echo $isEdit ? 'Kunde bearbeiten' : 'Neuer Kunde'; ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo $isEdit ? 'Kunde bearbeiten' : 'Neuer Kunde'; ?></h1>
            <a href="index.php" class="btn btn-secondary">← Zurück zur Übersicht</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="" class="form-container">
            <div class="form-sections">
                <!-- Basisdaten -->
                <div class="form-section">
                    <h3>Basisdaten</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="customer_number">Kundennummer</label>
                            <input type="text" id="customer_number" name="customer_number" value="<?php echo htmlspecialchars($customer['customer_number'] ?? ''); ?>" placeholder="Automatisch, z. B. K-2026-0001">
                            <p class="hint">Format: Präfix-Jahr-laufende Nummer (z. B. K-2026-0001).</p>
                        </div>
                        
                        <div class="form-group">
                            <label for="status">Status</label>
                            <select id="status" name="status" required>
                                <option value="active" <?php echo ($customer['status'] ?? '') === 'active' ? 'selected' : ''; ?>>Aktiv</option>
                                <option value="inactive" <?php echo ($customer['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inaktiv</option>
                                <option value="prospect" <?php echo ($customer['status'] ?? '') === 'prospect' ? 'selected' : ''; ?>>Interessent</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="customer_type">Kundentyp</label>
                            <select id="customer_type" name="customer_type">
                                <option value="private" <?php echo ($customer['customer_type'] ?? 'private') === 'private' ? 'selected' : ''; ?>>Privat (B2C)</option>
                                <option value="b2b" <?php echo ($customer['customer_type'] ?? '') === 'b2b' ? 'selected' : ''; ?>>Gewerbe / Firma (B2B)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="contact_person">Ansprechpartner</label>
                            <input type="text" id="contact_person" name="contact_person" value="<?php echo htmlspecialchars($customer['contact_person'] ?? ''); ?>" placeholder="z. B. Firmenkontakt">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="company_name">Firmenname</label>
                        <input type="text" id="company_name" name="company_name" value="<?php echo htmlspecialchars($customer['company_name'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="salutation">Anrede</label>
                            <select id="salutation" name="salutation">
                                <option value="">-</option>
                                <option value="Herr" <?php echo ($customer['salutation'] ?? '') === 'Herr' ? 'selected' : ''; ?>>Herr</option>
                                <option value="Frau" <?php echo ($customer['salutation'] ?? '') === 'Frau' ? 'selected' : ''; ?>>Frau</option>
                                <option value="Divers" <?php echo ($customer['salutation'] ?? '') === 'Divers' ? 'selected' : ''; ?>>Divers</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="first_name">Vorname</label>
                            <input type="text" id="first_name" name="first_name" value="<?php echo htmlspecialchars($customer['first_name'] ?? ''); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="last_name">Nachname</label>
                            <input type="text" id="last_name" name="last_name" value="<?php echo htmlspecialchars($customer['last_name'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="email">E-Mail</label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($customer['email'] ?? ''); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="phone">Telefon</label>
                            <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($customer['phone'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="mobile">Mobil</label>
                            <input type="tel" id="mobile" name="mobile" value="<?php echo htmlspecialchars($customer['mobile'] ?? ''); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="fax">Fax</label>
                            <input type="tel" id="fax" name="fax" value="<?php echo htmlspecialchars($customer['fax'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="website">Website</label>
                        <input type="url" id="website" name="website" value="<?php echo htmlspecialchars($customer['website'] ?? ''); ?>">
                    </div>
                </div>
                
                <!-- Adresse -->
                <div class="form-section">
                    <h3>Adresse</h3>
                    
                    <div class="form-group">
                        <label for="street">Straße</label>
                        <input type="text" id="street" name="street" value="<?php echo htmlspecialchars($customer['street'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="zip_code">PLZ</label>
                            <input type="text" id="zip_code" name="zip_code" list="zip_code_suggestions" value="<?php echo htmlspecialchars($customer['zip_code'] ?? ''); ?>">
                            <datalist id="zip_code_suggestions"></datalist>
                        </div>
                        
                        <div class="form-group">
                            <label for="city">Ort</label>
                            <input type="text" id="city" name="city" list="city_suggestions" value="<?php echo htmlspecialchars($customer['city'] ?? ''); ?>">
                            <datalist id="city_suggestions"></datalist>
                            <select id="city_multi_select" style="display:none;margin-top:6px;"></select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="country">Land</label>
                        <input type="text" id="country" name="country" value="<?php echo htmlspecialchars($customer['country'] ?? 'Österreich'); ?>">
                    </div>
                    <div class="form-row" id="business-validation-row" style="display:none;">
                        <div class="form-group">
                            <button type="button" class="btn btn-secondary" id="btn-business-validation">Firmenname & Adresse online prüfen</button>
                            <div id="business-validation-result" class="hint" style="margin-top:8px;"></div>
                        </div>
                    </div>
                </div>
                
                <!-- Rechnungsadresse -->
                <div class="form-section">
                    <h3>Rechnungsadresse (falls abweichend)</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <button type="button" class="btn btn-secondary" id="copy-customer-to-billing">Gleiche wie Kundenadresse</button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="billing_street">Straße</label>
                        <input type="text" id="billing_street" name="billing_street" value="<?php echo htmlspecialchars($customer['billing_street'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="billing_zip_code">PLZ</label>
                            <input type="text" id="billing_zip_code" name="billing_zip_code" list="billing_zip_code_suggestions" value="<?php echo htmlspecialchars($customer['billing_zip_code'] ?? ''); ?>">
                            <datalist id="billing_zip_code_suggestions"></datalist>
                        </div>
                        
                        <div class="form-group">
                            <label for="billing_city">Ort</label>
                            <input type="text" id="billing_city" name="billing_city" list="billing_city_suggestions" value="<?php echo htmlspecialchars($customer['billing_city'] ?? ''); ?>">
                            <datalist id="billing_city_suggestions"></datalist>
                            <select id="billing_city_multi_select" style="display:none;margin-top:6px;"></select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="billing_country">Land</label>
                        <input type="text" id="billing_country" name="billing_country" value="<?php echo htmlspecialchars($customer['billing_country'] ?? 'Österreich'); ?>">
                    </div>
                </div>

                <!-- Lieferadresse -->
                <div class="form-section">
                    <h3>Lieferadresse (falls abweichend)</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <button type="button" class="btn btn-secondary" id="copy-customer-to-delivery">Gleiche wie Kundenadresse</button>
                        </div>
                        <div class="form-group">
                            <button type="button" class="btn btn-secondary" id="copy-billing-to-delivery">Gleiche wie Rechnungsadresse</button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="delivery_street">Straße</label>
                        <input type="text" id="delivery_street" name="delivery_street" value="<?php echo htmlspecialchars($customer['delivery_street'] ?? ''); ?>">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="delivery_zip_code">PLZ</label>
                            <input type="text" id="delivery_zip_code" name="delivery_zip_code" list="delivery_zip_code_suggestions" value="<?php echo htmlspecialchars($customer['delivery_zip_code'] ?? ''); ?>">
                            <datalist id="delivery_zip_code_suggestions"></datalist>
                        </div>
                        <div class="form-group">
                            <label for="delivery_city">Ort</label>
                            <input type="text" id="delivery_city" name="delivery_city" list="delivery_city_suggestions" value="<?php echo htmlspecialchars($customer['delivery_city'] ?? ''); ?>">
                            <datalist id="delivery_city_suggestions"></datalist>
                            <select id="delivery_city_multi_select" style="display:none;margin-top:6px;"></select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="delivery_country">Land</label>
                        <input type="text" id="delivery_country" name="delivery_country" value="<?php echo htmlspecialchars($customer['delivery_country'] ?? 'Österreich'); ?>">
                    </div>
                </div>
                
                <!-- Steuerliche Informationen -->
                <div class="form-section">
                    <h3>Steuerliche Informationen</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="tax_number">Steuernummer</label>
                            <input type="text" id="tax_number" name="tax_number" value="<?php echo htmlspecialchars($customer['tax_number'] ?? ''); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="vat_id">USt-IdNr.</label>
                            <input type="text" id="vat_id" name="vat_id" value="<?php echo htmlspecialchars($customer['vat_id'] ?? ''); ?>">
                        </div>
                    </div>
                </div>
                
                <!-- Zuweisung -->
                <div class="form-section">
                    <h3>Zuweisung</h3>
                    
                    <div class="form-group">
                        <label for="assigned_to">Zugewiesen an</label>
                        <select id="assigned_to" name="assigned_to">
                            <option value="">-</option>
                            <?php foreach ($users as $user): ?>
                                <option value="<?php echo $user['id']; ?>" <?php echo ($customer['assigned_to'] ?? '') == $user['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($user['last_name'] . ', ' . $user['first_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <!-- Notizen -->
                <div class="form-section">
                    <h3>Notizen</h3>
                    
                    <div class="form-group">
                        <textarea id="notes" name="notes" rows="4"><?php echo htmlspecialchars($customer['notes'] ?? ''); ?></textarea>
                    </div>
                </div>
                
                <?php if (!$isEdit): ?>
                <!-- Hauptkontakt (nur bei Neuanlage) -->
                <div class="form-section">
                    <h3>Hauptkontakt (optional)</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="contact_salutation">Anrede</label>
                            <select id="contact_salutation" name="contact_salutation">
                                <option value="">-</option>
                                <option value="Herr">Herr</option>
                                <option value="Frau">Frau</option>
                                <option value="Divers">Divers</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="contact_first_name">Vorname</label>
                            <input type="text" id="contact_first_name" name="contact_first_name">
                        </div>
                        
                        <div class="form-group">
                            <label for="contact_last_name">Nachname</label>
                            <input type="text" id="contact_last_name" name="contact_last_name">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="contact_email">E-Mail</label>
                            <input type="email" id="contact_email" name="contact_email">
                        </div>
                        
                        <div class="form-group">
                            <label for="contact_phone">Telefon</label>
                            <input type="tel" id="contact_phone" name="contact_phone">
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <a href="index.php" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
        
        <?php if ($isEdit && !empty($contacts)): ?>
        <div class="form-section">
            <h3>Kontakte</h3>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>E-Mail</th>
                        <th>Telefon</th>
                        <th>Hauptkontakt</th>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($contacts as $contact): ?>
                        <tr>
                            <td><?php echo htmlspecialchars(trim($contact['first_name'] . ' ' . $contact['last_name'])); ?></td>
                            <td><?php echo htmlspecialchars($contact['email'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($contact['phone'] ?? '-'); ?></td>
                            <td><?php echo $contact['is_main_contact'] ? '✓' : '-'; ?></td>
                            <td class="actions">
                                <a href="contact_form.php?customer_id=<?php echo $customerId; ?>&id=<?php echo $contact['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                                <a href="delete_contact.php?id=<?php echo $contact['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" onclick="return confirm('Kontakt wirklich löschen?');"><?php echo ui_action_btn('delete'); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <a href="contact_form.php?customer_id=<?php echo $customerId; ?>" class="btn btn-secondary">+ Kontakt hinzufügen</a>
        </div>
        <?php endif; ?>
    </main>
    
    <script>
    (function() {
        const endpointCandidates = [
            '/modules/common/at_postal_lookup.php',
            '../common/at_postal_lookup.php'
        ];
        const customerType = document.getElementById('customer_type');
        const validationRow = document.getElementById('business-validation-row');
        const validationBtn = document.getElementById('btn-business-validation');
        const validationResult = document.getElementById('business-validation-result');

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
            if (validationResult) {
                validationResult.textContent = 'PLZ/Ort-Service aktuell nicht erreichbar.';
            }
            return [];
        }

        function setDatalistOptions(listEl, values) {
            if (!listEl) return;
            listEl.innerHTML = '';
            values.forEach(v => {
                const opt = document.createElement('option');
                opt.value = v;
                listEl.appendChild(opt);
            });
        }

        function attachZipCityPair(zipId, cityId, zipListId, cityListId, multiSelectId) {
            const zipInput = document.getElementById(zipId);
            const cityInput = document.getElementById(cityId);
            const zipList = document.getElementById(zipListId);
            const cityList = document.getElementById(cityListId);
            const multiSelect = multiSelectId ? document.getElementById(multiSelectId) : null;
            if (!zipInput || !cityInput) return;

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
        }

        attachZipCityPair('zip_code', 'city', 'zip_code_suggestions', 'city_suggestions', 'city_multi_select');
        attachZipCityPair('billing_zip_code', 'billing_city', 'billing_zip_code_suggestions', 'billing_city_suggestions', 'billing_city_multi_select');
        attachZipCityPair('delivery_zip_code', 'delivery_city', 'delivery_zip_code_suggestions', 'delivery_city_suggestions', 'delivery_city_multi_select');

        function copyAddress(fromPrefix, toPrefix) {
            const map = [
                ['street', 'street'],
                ['zip_code', 'zip_code'],
                ['city', 'city'],
                ['country', 'country']
            ];
            map.forEach(([fromKey, toKey]) => {
                const fromId = (fromPrefix ? fromPrefix + '_' : '') + fromKey;
                const toId = (toPrefix ? toPrefix + '_' : '') + toKey;
                const fromEl = document.getElementById(fromId);
                const toEl = document.getElementById(toId);
                if (fromEl && toEl) {
                    toEl.value = fromEl.value;
                }
            });
        }

        const copyCustomerToBillingBtn = document.getElementById('copy-customer-to-billing');
        if (copyCustomerToBillingBtn) {
            copyCustomerToBillingBtn.addEventListener('click', function() {
                copyAddress('', 'billing');
            });
        }

        const copyBillingToDeliveryBtn = document.getElementById('copy-billing-to-delivery');
        if (copyBillingToDeliveryBtn) {
            copyBillingToDeliveryBtn.addEventListener('click', function() {
                copyAddress('billing', 'delivery');
            });
        }

        const copyCustomerToDeliveryBtn = document.getElementById('copy-customer-to-delivery');
        if (copyCustomerToDeliveryBtn) {
            copyCustomerToDeliveryBtn.addEventListener('click', function() {
                copyAddress('', 'delivery');
            });
        }

        function toggleValidationVisibility() {
            if (!customerType || !validationRow) return;
            validationRow.style.display = (customerType.value === 'b2b') ? 'flex' : 'none';
        }

        async function runBusinessValidation() {
            const companyName = (document.getElementById('company_name')?.value || '').trim();
            const street = (document.getElementById('street')?.value || '').trim();
            const zipCode = (document.getElementById('zip_code')?.value || '').trim();
            const city = (document.getElementById('city')?.value || '').trim();
            const country = (document.getElementById('country')?.value || 'Österreich').trim();

            if (!validationResult) return;
            validationResult.textContent = 'Prüfung läuft...';
            if (validationBtn) validationBtn.disabled = true;

            try {
                const body = new URLSearchParams();
                body.set('company_name', companyName);
                body.set('street', street);
                body.set('zip_code', zipCode);
                body.set('city', city);
                body.set('country', country);

                const resp = await fetch('online_validation.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString()
                });
                const data = await resp.json();
                if (!resp.ok || !data.success) {
                    throw new Error(data.message || 'Prüfung fehlgeschlagen');
                }

                const lines = [];
                const a = data.address_check || {};
                const c = data.company_check || {};

                lines.push('Adressprüfung: ' + (a.message || '—'));
                if (a.best_match && a.best_match.display_name) {
                    lines.push('  Treffer: ' + a.best_match.display_name);
                }

                lines.push('Firmenwortlaut: ' + (c.message || '—'));
                if (c.best_match && c.best_match.name) {
                    const nr = c.best_match.company_number ? ' (' + c.best_match.company_number + ')' : '';
                    const st = c.best_match.current_status ? ' - Status: ' + c.best_match.current_status : '';
                    lines.push('  Treffer: ' + c.best_match.name + nr + st);
                }
                if (Array.isArray(c.alternatives) && c.alternatives.length > 0) {
                    lines.push('  Alternative Treffer: ' + c.alternatives.slice(0, 3).map(x => x.name).join(' | '));
                }

                validationResult.textContent = lines.join('\n');
                validationResult.style.whiteSpace = 'pre-line';
            } catch (err) {
                validationResult.textContent = 'Prüfung fehlgeschlagen: ' + (err.message || 'Unbekannter Fehler');
            } finally {
                if (validationBtn) validationBtn.disabled = false;
            }
        }

        if (customerType) {
            customerType.addEventListener('change', toggleValidationVisibility);
        }
        if (validationBtn) {
            validationBtn.addEventListener('click', runBusinessValidation);
        }
        toggleValidationVisibility();
    })();
    </script>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>