<?php
/**
 * Beleg-Adressen (Rechnungs- / Lieferadresse auf Angebot, Auftrag, Rechnung).
 */

function documentAddressColumnNames(): array
{
    return [
        'doc_billing_street', 'doc_billing_zip_code', 'doc_billing_city', 'doc_billing_country',
        'doc_delivery_street', 'doc_delivery_zip_code', 'doc_delivery_city', 'doc_delivery_country',
    ];
}

function documentAddressExtractFromPost(array $post): array
{
    $nullIfEmpty = static function ($v) {
        $v = isset($v) ? trim((string)$v) : '';
        return $v === '' ? null : $v;
    };
    $out = [];
    foreach (documentAddressColumnNames() as $col) {
        $out[$col] = $nullIfEmpty($post[$col] ?? null);
    }
    return $out;
}

function documentAddressAnyNonEmpty(array $row, array $keys): bool
{
    foreach ($keys as $k) {
        if (trim((string)($row[$k] ?? '')) !== '') {
            return true;
        }
    }
    return false;
}

/**
 * Setzt $row['street'|'zip_code'|…] und delivery_* für PDF/Druck:
 * zuerst Beleg-Felder, sonst Kunden-Rechnungsadresse, sonst unverändert (Hauptadresse).
 */
function documentAddressMergeRowForDisplay(array $row): array
{
    $billDoc = ['doc_billing_street', 'doc_billing_zip_code', 'doc_billing_city', 'doc_billing_country'];
    $delDoc = ['doc_delivery_street', 'doc_delivery_zip_code', 'doc_delivery_city', 'doc_delivery_country'];
    $billCust = ['billing_street', 'billing_zip_code', 'billing_city', 'billing_country'];

    if (documentAddressAnyNonEmpty($row, array_slice($billDoc, 0, 3))) {
        $row['street'] = (string)($row['doc_billing_street'] ?? '');
        $row['zip_code'] = (string)($row['doc_billing_zip_code'] ?? '');
        $row['city'] = (string)($row['doc_billing_city'] ?? '');
        $row['country'] = (string)($row['doc_billing_country'] ?? '');
    } elseif (documentAddressAnyNonEmpty($row, array_slice($billCust, 0, 3))) {
        $row['street'] = (string)($row['billing_street'] ?? '');
        $row['zip_code'] = (string)($row['billing_zip_code'] ?? '');
        $row['city'] = (string)($row['billing_city'] ?? '');
        $row['country'] = (string)($row['billing_country'] ?? '');
    }

    if (documentAddressAnyNonEmpty($row, array_slice($delDoc, 0, 3))) {
        $row['delivery_street'] = (string)($row['doc_delivery_street'] ?? '');
        $row['delivery_zip_code'] = (string)($row['doc_delivery_zip_code'] ?? '');
        $row['delivery_city'] = (string)($row['doc_delivery_city'] ?? '');
        $row['delivery_country'] = (string)($row['doc_delivery_country'] ?? '');
    }

    return $row;
}

/**
 * Zusatz-Spalten für JOIN customers (delivery_*, customer_number) – SHOW COLUMNS.
 */
function documentAddressCustomerJoinExtras($db): string
{
    static $fragment = null;
    if ($fragment !== null) {
        return $fragment;
    }
    $fragment = '';
    try {
        $rows = $db->fetchAll('SHOW COLUMNS FROM `customers`');
        $have = [];
        foreach ($rows as $r) {
            $have[strtolower((string)($r['Field'] ?? ''))] = true;
        }
        $parts = [];
        if (!empty($have['customer_number'])) {
            $parts[] = 'c.customer_number';
        }
        foreach (['delivery_street', 'delivery_zip_code', 'delivery_city', 'delivery_country'] as $dc) {
            if (!empty($have[strtolower($dc)])) {
                $parts[] = 'c.' . $dc;
            }
        }
        foreach (['title_prefix', 'title_suffix'] as $tc) {
            if (!empty($have[strtolower($tc)])) {
                $parts[] = 'c.' . $tc;
            }
        }
        $fragment = $parts === [] ? '' : (', ' . implode(', ', $parts));
    } catch (Throwable $e) {
        $fragment = '';
    }
    return $fragment;
}
