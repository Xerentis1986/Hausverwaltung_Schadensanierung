<?php
/**
 * Kundenauswahl mit Live-Suche und Schnellanlage
 *
 * Erwartet: $entity (Beleg-Array mit customer_id), optional $customers (für Label-Vorbelegung)
 */
if (!function_exists('document_customer_display_label')) {
    function document_customer_display_label(array $customer): string {
        $label = trim((string)($customer['company_name'] ?? ''));
        if ($label === '') {
            $label = trim((string)($customer['first_name'] ?? '') . ' ' . (string)($customer['last_name'] ?? ''));
        }
        $number = trim((string)($customer['customer_number'] ?? ''));
        if ($number !== '') {
            $label = $number . ' – ' . $label;
        }
        return $label;
    }
}

$selectedCustomerId = (int)($entity['customer_id'] ?? 0);
$selectedCustomerLabel = '';
if ($selectedCustomerId > 0 && !empty($customers) && is_array($customers)) {
    foreach ($customers as $customerRow) {
        if ((int)($customerRow['id'] ?? 0) === $selectedCustomerId) {
            $selectedCustomerLabel = document_customer_display_label($customerRow);
            break;
        }
    }
}
if ($selectedCustomerLabel === '' && $selectedCustomerId > 0 && class_exists('Customer')) {
    $loaded = Customer::getById($selectedCustomerId);
    if ($loaded) {
        $selectedCustomerLabel = document_customer_display_label($loaded);
    }
}
?>
<div class="form-group customer-search-wrap">
    <label for="customer_search">Kunde <span class="required">*</span></label>
    <div class="customer-search-container">
        <input type="text" id="customer_search" class="customer-search-input form-control"
               placeholder="Kunde suchen (Name, Nummer, E-Mail)…"
               value="<?php echo htmlspecialchars($selectedCustomerLabel, ENT_QUOTES, 'UTF-8'); ?>"
               autocomplete="off">
        <input type="hidden" id="customer_id" name="customer_id" value="<?php echo $selectedCustomerId > 0 ? $selectedCustomerId : ''; ?>" required>
        <div class="customer-suggestions"></div>
    </div>
</div>
