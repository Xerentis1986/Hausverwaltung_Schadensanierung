<?php
/**
 * Kunden Modul Klasse
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

class Customer {
    
    /**
     * Alle Kunden holen
     */
    public static function getAll($filters = [], $limit = 50, $offset = 0) {
        $sql = "SELECT c.*, u.first_name as assigned_first_name, u.last_name as assigned_last_name 
                FROM customers c 
                LEFT JOIN users u ON c.assigned_to = u.id 
                WHERE 1=1";
        $params = [];
        
        if (!empty($filters['status'])) {
            $sql .= " AND c.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['search'])) {
            $search = "%{$filters['search']}%";
            $nameSql = "(c.company_name LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ? OR c.email LIKE ? OR c.customer_number LIKE ?"
                . " OR CONCAT(IFNULL(c.first_name,''), ' ', IFNULL(c.last_name,'')) LIKE ?"
                . " OR CONCAT(IFNULL(c.last_name,''), ' ', IFNULL(c.first_name,'')) LIKE ?"
                . " OR CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,'')) LIKE ?)";
            $params = array_merge($params, [$search, $search, $search, $search, $search, $search, $search, $search]);
            // Mehrteilige Namen: jedes Wort irgendwo in Name/Firma (z. B. „Max Mustermann“)
            $tokenSql = '';
            $tokens = preg_split('/\s+/u', trim((string) $filters['search']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (count($tokens) >= 2) {
                $parts = [];
                foreach ($tokens as $tok) {
                    if (mb_strlen($tok) < 2) {
                        continue;
                    }
                    $t = '%' . $tok . '%';
                    $parts[] = '(c.company_name LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ?'
                        . " OR CONCAT(IFNULL(c.first_name,''), ' ', IFNULL(c.last_name,'')) LIKE ?)";
                    $params = array_merge($params, [$t, $t, $t, $t]);
                }
                if ($parts !== []) {
                    $tokenSql = ' OR (' . implode(' AND ', $parts) . ')';
                }
            }
            $sql .= ' AND (' . $nameSql . $tokenSql . ')';
        }
        
        if (!empty($filters['assigned_to'])) {
            $sql .= " AND c.assigned_to = ?";
            $params[] = $filters['assigned_to'];
        }
        
        $orderSql = (isset($filters['order_sql']) && is_string($filters['order_sql']) && $filters['order_sql'] !== '')
            ? $filters['order_sql']
            : 'c.created_at DESC, c.id DESC';
        $sql .= " ORDER BY {$orderSql} LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return db()->fetchAll($sql, $params);
    }
    
    /**
     * Einzelnen Kunden holen
     */
    public static function getById($id) {
        return db()->fetchOne(
            "SELECT c.*, u.first_name as assigned_first_name, u.last_name as assigned_last_name 
             FROM customers c 
             LEFT JOIN users u ON c.assigned_to = u.id 
             WHERE c.id = ?",
            [$id]
        );
    }

    /**
     * Rechnungsadresse aus Kundenstamm für Belegfelder (billing_* sonst Hauptadresse).
     *
     * @return array{doc_billing_street:string,doc_billing_zip_code:string,doc_billing_city:string,doc_billing_country:string}
     */
    public static function getDocumentBillingSnapshot(array $c) {
        $hasBill = trim((string)($c['billing_street'] ?? '') . (string)($c['billing_zip_code'] ?? '') . (string)($c['billing_city'] ?? '')) !== '';
        if ($hasBill) {
            return [
                'doc_billing_street' => (string)($c['billing_street'] ?? ''),
                'doc_billing_zip_code' => (string)($c['billing_zip_code'] ?? ''),
                'doc_billing_city' => (string)($c['billing_city'] ?? ''),
                'doc_billing_country' => (string)($c['billing_country'] ?? ''),
            ];
        }
        return [
            'doc_billing_street' => (string)($c['street'] ?? ''),
            'doc_billing_zip_code' => (string)($c['zip_code'] ?? ''),
            'doc_billing_city' => (string)($c['city'] ?? ''),
            'doc_billing_country' => (string)($c['country'] ?? ''),
        ];
    }

    /**
     * Lieferadresse aus Kundenstamm (delivery_* sonst Hauptadresse).
     *
     * @return array{doc_delivery_street:string,doc_delivery_zip_code:string,doc_delivery_city:string,doc_delivery_country:string}
     */
    public static function getDocumentDeliverySnapshot(array $c) {
        $hasDel = trim((string)($c['delivery_street'] ?? '') . (string)($c['delivery_zip_code'] ?? '') . (string)($c['delivery_city'] ?? '')) !== '';
        if ($hasDel) {
            return [
                'doc_delivery_street' => (string)($c['delivery_street'] ?? ''),
                'doc_delivery_zip_code' => (string)($c['delivery_zip_code'] ?? ''),
                'doc_delivery_city' => (string)($c['delivery_city'] ?? ''),
                'doc_delivery_country' => (string)($c['delivery_country'] ?? ''),
            ];
        }
        return [
            'doc_delivery_street' => (string)($c['street'] ?? ''),
            'doc_delivery_zip_code' => (string)($c['zip_code'] ?? ''),
            'doc_delivery_city' => (string)($c['city'] ?? ''),
            'doc_delivery_country' => (string)($c['country'] ?? ''),
        ];
    }
    
    /**
     * Kundennummer generieren
     */
    public static function generateCustomerNumber() {
        return Settings::generateDocumentNumber('customer');
    }

    /**
     * Erzwingt das aktuelle Jahr in der Kundennummer.
     */
    private static function normalizeCustomerNumber($rawNumber) {
        $number = strtoupper(trim((string)$rawNumber));
        $pattern = '/^K-' . date('y') . '-\d+$/';
        if ($number === '' || !preg_match($pattern, $number)) {
            $patternLegacy = '/^K-' . date('Y') . '-\d+$/';
            if ($number !== '' && preg_match($patternLegacy, $number)) {
                return $number;
            }
            return self::generateCustomerNumber();
        }
        return $number;
    }
    
    /**
     * Kunden erstellen
     */
    public static function create($data) {
        // Kundennummer generieren falls nicht angegeben
        $data['customer_number'] = self::normalizeCustomerNumber($data['customer_number'] ?? '');
        
        // Hilfsfunktion für NULL-Werte
        $nullIfEmpty = function($value) {
            return (isset($value) && $value !== '') ? $value : null;
        };
        
        $insertData = [
            'customer_number' => $data['customer_number'],
            'company_name' => $nullIfEmpty($data['company_name'] ?? null),
            'salutation' => $nullIfEmpty($data['salutation'] ?? null),
            'first_name' => $nullIfEmpty($data['first_name'] ?? null),
            'last_name' => $nullIfEmpty($data['last_name'] ?? null),
            'email' => $nullIfEmpty($data['email'] ?? null),
            'phone' => $nullIfEmpty($data['phone'] ?? null),
            'mobile' => $nullIfEmpty($data['mobile'] ?? null),
            'fax' => $nullIfEmpty($data['fax'] ?? null),
            'website' => $nullIfEmpty($data['website'] ?? null),
            'tax_number' => $nullIfEmpty($data['tax_number'] ?? null),
            'vat_id' => $nullIfEmpty($data['vat_id'] ?? null),
            'street' => $nullIfEmpty($data['street'] ?? null),
            'zip_code' => $nullIfEmpty($data['zip_code'] ?? null),
            'city' => $nullIfEmpty($data['city'] ?? null),
            'country' => $nullIfEmpty($data['country'] ?? 'Österreich'),
            'billing_street' => $nullIfEmpty($data['billing_street'] ?? null),
            'billing_zip_code' => $nullIfEmpty($data['billing_zip_code'] ?? null),
            'billing_city' => $nullIfEmpty($data['billing_city'] ?? null),
            'billing_country' => $nullIfEmpty($data['billing_country'] ?? null),
            'notes' => $nullIfEmpty($data['notes'] ?? null),
            'status' => $nullIfEmpty($data['status'] ?? 'active'),
            'assigned_to' => $nullIfEmpty($data['assigned_to'] ?? null)
        ];
        if (db()->columnExists('customers', 'delivery_street')) {
            $insertData['delivery_street'] = $nullIfEmpty($data['delivery_street'] ?? null);
        }
        if (db()->columnExists('customers', 'delivery_zip_code')) {
            $insertData['delivery_zip_code'] = $nullIfEmpty($data['delivery_zip_code'] ?? null);
        }
        if (db()->columnExists('customers', 'delivery_city')) {
            $insertData['delivery_city'] = $nullIfEmpty($data['delivery_city'] ?? null);
        }
        if (db()->columnExists('customers', 'delivery_country')) {
            $insertData['delivery_country'] = $nullIfEmpty($data['delivery_country'] ?? null);
        }
        if (db()->columnExists('customers', 'customer_type')) {
            $type = (string) ($data['customer_type'] ?? 'private');
            $insertData['customer_type'] = in_array($type, ['b2b', 'private'], true) ? $type : 'private';
        }
        if (db()->columnExists('customers', 'contact_person')) {
            $insertData['contact_person'] = $nullIfEmpty($data['contact_person'] ?? null);
        }
        if (db()->columnExists('customers', 'title_prefix')) {
            $insertData['title_prefix'] = $nullIfEmpty($data['title_prefix'] ?? null);
        }
        if (db()->columnExists('customers', 'title_suffix')) {
            $insertData['title_suffix'] = $nullIfEmpty($data['title_suffix'] ?? null);
        }
        require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
        Sorglos24::applyCustomerFields($insertData, $data);
        self::applyHouseColumns($insertData, $data);
        
        try {
            $id = db()->insert('customers', $insertData);
        } catch (Exception $e) {
            $msg = (string)$e->getMessage();
            $isMissingDeliveryColumn = (
                strpos($msg, "Unknown column 'delivery_street'") !== false ||
                strpos($msg, "Unknown column 'delivery_zip_code'") !== false ||
                strpos($msg, "Unknown column 'delivery_city'") !== false ||
                strpos($msg, "Unknown column 'delivery_country'") !== false
            );
            if (!$isMissingDeliveryColumn) {
                throw $e;
            }

            // Fallback für ältere DB-Schemata ohne delivery_* Spalten.
            unset(
                $insertData['delivery_street'],
                $insertData['delivery_zip_code'],
                $insertData['delivery_city'],
                $insertData['delivery_country']
            );
            $id = db()->insert('customers', $insertData);
        }
        
        // Hauptkontakt erstellen falls Daten vorhanden
        if (!empty($data['contact_first_name']) || !empty($data['contact_last_name'])) {
            self::addContact($id, [
                'salutation' => $data['contact_salutation'] ?? null,
                'title_prefix' => $data['contact_title_prefix'] ?? null,
                'title_suffix' => $data['contact_title_suffix'] ?? null,
                'first_name' => $data['contact_first_name'] ?? null,
                'last_name' => $data['contact_last_name'] ?? null,
                'email' => $data['contact_email'] ?? null,
                'phone' => $data['contact_phone'] ?? null,
                'mobile' => $data['contact_mobile'] ?? null,
                'is_main_contact' => 1
            ]);
        }
        
        return ['success' => true, 'customer_id' => $id];
    }
    
    /**
     * Kunden aktualisieren
     */
    public static function update($id, $data) {
        // Hilfsfunktion für NULL-Werte
        $nullIfEmpty = function($value) {
            return (isset($value) && $value !== '') ? $value : null;
        };
        
        $updateData = [
            'company_name' => $nullIfEmpty($data['company_name'] ?? null),
            'salutation' => $nullIfEmpty($data['salutation'] ?? null),
            'first_name' => $nullIfEmpty($data['first_name'] ?? null),
            'last_name' => $nullIfEmpty($data['last_name'] ?? null),
            'email' => $nullIfEmpty($data['email'] ?? null),
            'phone' => $nullIfEmpty($data['phone'] ?? null),
            'mobile' => $nullIfEmpty($data['mobile'] ?? null),
            'fax' => $nullIfEmpty($data['fax'] ?? null),
            'website' => $nullIfEmpty($data['website'] ?? null),
            'tax_number' => $nullIfEmpty($data['tax_number'] ?? null),
            'vat_id' => $nullIfEmpty($data['vat_id'] ?? null),
            'street' => $nullIfEmpty($data['street'] ?? null),
            'zip_code' => $nullIfEmpty($data['zip_code'] ?? null),
            'city' => $nullIfEmpty($data['city'] ?? null),
            'country' => $nullIfEmpty($data['country'] ?? 'Österreich'),
            'billing_street' => $nullIfEmpty($data['billing_street'] ?? null),
            'billing_zip_code' => $nullIfEmpty($data['billing_zip_code'] ?? null),
            'billing_city' => $nullIfEmpty($data['billing_city'] ?? null),
            'billing_country' => $nullIfEmpty($data['billing_country'] ?? null),
            'notes' => $nullIfEmpty($data['notes'] ?? null),
            'status' => $nullIfEmpty($data['status'] ?? 'active'),
            'assigned_to' => $nullIfEmpty($data['assigned_to'] ?? null)
        ];
        if (db()->columnExists('customers', 'delivery_street')) {
            $updateData['delivery_street'] = $nullIfEmpty($data['delivery_street'] ?? null);
        }
        if (db()->columnExists('customers', 'delivery_zip_code')) {
            $updateData['delivery_zip_code'] = $nullIfEmpty($data['delivery_zip_code'] ?? null);
        }
        if (db()->columnExists('customers', 'delivery_city')) {
            $updateData['delivery_city'] = $nullIfEmpty($data['delivery_city'] ?? null);
        }
        if (db()->columnExists('customers', 'delivery_country')) {
            $updateData['delivery_country'] = $nullIfEmpty($data['delivery_country'] ?? null);
        }
        if (db()->columnExists('customers', 'customer_type')) {
            $type = (string) ($data['customer_type'] ?? 'private');
            $updateData['customer_type'] = in_array($type, ['b2b', 'private'], true) ? $type : 'private';
        }
        if (db()->columnExists('customers', 'contact_person')) {
            $updateData['contact_person'] = $nullIfEmpty($data['contact_person'] ?? null);
        }
        if (db()->columnExists('customers', 'title_prefix')) {
            $updateData['title_prefix'] = $nullIfEmpty($data['title_prefix'] ?? null);
        }
        if (db()->columnExists('customers', 'title_suffix')) {
            $updateData['title_suffix'] = $nullIfEmpty($data['title_suffix'] ?? null);
        }
        require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
        Sorglos24::applyCustomerFields($updateData, $data, (int) $id);
        self::applyHouseColumns($updateData, $data);
        
        try {
            db()->update('customers', $updateData, 'id = ?', [$id]);
        } catch (Exception $e) {
            $msg = (string)$e->getMessage();
            $isMissingDeliveryColumn = (
                strpos($msg, "Unknown column 'delivery_street'") !== false ||
                strpos($msg, "Unknown column 'delivery_zip_code'") !== false ||
                strpos($msg, "Unknown column 'delivery_city'") !== false ||
                strpos($msg, "Unknown column 'delivery_country'") !== false
            );
            if (!$isMissingDeliveryColumn) {
                throw $e;
            }
            unset(
                $updateData['delivery_street'],
                $updateData['delivery_zip_code'],
                $updateData['delivery_city'],
                $updateData['delivery_country']
            );
            db()->update('customers', $updateData, 'id = ?', [$id]);
        }
        
        return ['success' => true, 'message' => 'Kunde erfolgreich aktualisiert.'];
    }

    /**
     * Liegenschafts- und Einheitsfelder der Hausverwaltung. Nur wenn das Formular sie mitschickt.
     *
     * @param array<string,mixed> $row
     * @param array<string,mixed> $data
     */
    private static function applyHouseColumns(array &$row, array $data): void
    {
        if (!isset($data['hv_fields_present'])) {
            return;
        }
        $file = __DIR__ . '/../hausverwaltung/hv.class.php';
        if (!is_file($file)) {
            return;
        }
        require_once $file;
        Hv::applyCustomerColumns($row, $data);
    }
    
    /**
     * Kunden löschen
     */
    public static function delete($id) {
        // Prüfe ob Kunde noch verknüpfte Datensätze hat
        $hasOffers = db()->fetchOne("SELECT COUNT(*) as count FROM offers WHERE customer_id = ?", [$id]);
        $hasOrders = db()->fetchOne("SELECT COUNT(*) as count FROM orders WHERE customer_id = ?", [$id]);
        $hasInvoices = db()->fetchOne("SELECT COUNT(*) as count FROM invoices WHERE customer_id = ?", [$id]);
        $hasProjects = db()->fetchOne("SELECT COUNT(*) as count FROM projects WHERE customer_id = ?", [$id]);
        
        if ($hasOffers['count'] > 0 || $hasOrders['count'] > 0 || $hasInvoices['count'] > 0 || $hasProjects['count'] > 0) {
            return ['success' => false, 'message' => 'Kunde kann nicht gelöscht werden. Es existieren noch verknüpfte Datensätze.'];
        }

        if (db()->tableExists('crm_tasks')) {
            db()->delete('crm_tasks', 'customer_id = ?', [$id]);
        }
        
        db()->delete('customers', 'id = ?', [$id]);
        
        return ['success' => true, 'message' => 'Kunde erfolgreich gelöscht.'];
    }
    
    /**
     * Kontakt hinzufügen
     */
    public static function addContact($customerId, $data) {
        $contactData = [
            'customer_id' => $customerId,
            'salutation' => $data['salutation'] ?? null,
            'first_name' => $data['first_name'] ?? null,
            'last_name' => $data['last_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'mobile' => $data['mobile'] ?? null,
            'department' => $data['department'] ?? null,
            'position' => $data['position'] ?? null,
            'is_main_contact' => $data['is_main_contact'] ?? 0
        ];
        if (db()->columnExists('customer_contacts', 'title_prefix')) {
            $contactData['title_prefix'] = $data['title_prefix'] ?? null;
        }
        if (db()->columnExists('customer_contacts', 'title_suffix')) {
            $contactData['title_suffix'] = $data['title_suffix'] ?? null;
        }
        require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
        Sorglos24::applyContactFields($contactData, $data, true);
        
        $id = db()->insert('customer_contacts', $contactData);
        
        return ['success' => true, 'contact_id' => $id];
    }
    
    /**
     * Kontakt aktualisieren
     */
    public static function updateContact($contactId, $data) {
        $updateData = [
            'salutation' => $data['salutation'] ?? null,
            'first_name' => $data['first_name'] ?? null,
            'last_name' => $data['last_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'mobile' => $data['mobile'] ?? null,
            'department' => $data['department'] ?? null,
            'position' => $data['position'] ?? null,
            'is_main_contact' => $data['is_main_contact'] ?? 0
        ];
        if (db()->columnExists('customer_contacts', 'title_prefix')) {
            $updateData['title_prefix'] = $data['title_prefix'] ?? null;
        }
        if (db()->columnExists('customer_contacts', 'title_suffix')) {
            $updateData['title_suffix'] = $data['title_suffix'] ?? null;
        }
        require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
        Sorglos24::applyContactFields($updateData, $data, false);
        
        db()->update('customer_contacts', $updateData, 'id = ?', [$contactId]);
        
        return ['success' => true];
    }
    
    /**
     * Kontakt löschen
     */
    public static function deleteContact($contactId) {
        db()->delete('customer_contacts', 'id = ?', [$contactId]);
        return ['success' => true];
    }
    
    /**
     * Alle Kontakte eines Kunden holen
     */
    public static function getContacts($customerId) {
        return db()->fetchAll(
            "SELECT * FROM customer_contacts WHERE customer_id = ? ORDER BY is_main_contact DESC, last_name, first_name",
            [$customerId]
        );
    }
    
    /**
     * Einzelnen Kontakt holen
     */
    public static function getContact($contactId) {
        return db()->fetchOne("SELECT * FROM customer_contacts WHERE id = ?", [$contactId]);
    }
    
    /**
     * Notiz hinzufügen
     */
    public static function addNote($customerId, $note, $userId = null) {
        $noteData = [
            'customer_id' => $customerId,
            'user_id' => $userId,
            'note' => $note
        ];
        
        $id = db()->insert('customer_notes', $noteData);
        
        return ['success' => true, 'note_id' => $id];
    }
    
    /**
     * Notizen eines Kunden holen
     */
    public static function getNotes($customerId) {
        return db()->fetchAll(
            "SELECT n.*, u.first_name, u.last_name 
             FROM customer_notes n 
             LEFT JOIN users u ON n.user_id = u.id 
             WHERE n.customer_id = ? 
             ORDER BY n.created_at DESC",
            [$customerId]
        );
    }
    
    /**
     * Kundenstatistik
     */
    public static function getStatistics($customerId) {
        $stats = [];
        
        // Angebote
        $stats['offers'] = db()->fetchOne(
            "SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total 
             FROM offers WHERE customer_id = ?",
            [$customerId]
        );
        
        // Aufträge
        $stats['orders'] = db()->fetchOne(
            "SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total 
             FROM orders WHERE customer_id = ?",
            [$customerId]
        );
        
        // Rechnungen
        $stats['invoices'] = db()->fetchOne(
            "SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total,
                     COALESCE(SUM(CASE WHEN status = 'paid' THEN total_amount ELSE 0 END), 0) as paid
              FROM invoices WHERE customer_id = ?",
            [$customerId]
        );
        
        // Projekte
        $stats['projects'] = db()->fetchOne(
            "SELECT COUNT(*) as count FROM projects WHERE customer_id = ?",
            [$customerId]
        );

        if (db()->tableExists('delivery_notes')) {
            $stats['delivery_notes'] = db()->fetchOne(
                "SELECT COUNT(*) as count FROM delivery_notes WHERE customer_id = ?",
                [$customerId]
            );
        } else {
            $stats['delivery_notes'] = ['count' => 0];
        }

        if (db()->tableExists('credit_notes')) {
            $stats['credit_notes'] = db()->fetchOne(
                "SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total
                 FROM credit_notes WHERE customer_id = ?",
                [$customerId]
            );
        } else {
            $stats['credit_notes'] = ['count' => 0, 'total' => 0];
        }

        if (db()->tableExists('payments')) {
            $stats['payments'] = db()->fetchOne(
                "SELECT COUNT(*) as count, COALESCE(SUM(p.amount), 0) as total
                 FROM payments p
                 JOIN invoices i ON p.invoice_id = i.id
                 WHERE i.customer_id = ?",
                [$customerId]
            );
        } else {
            $stats['payments'] = ['count' => 0, 'total' => 0];
        }

        if (db()->tableExists('reminders')) {
            $stats['reminders'] = db()->fetchOne(
                "SELECT COUNT(*) as count
                 FROM reminders r
                 JOIN invoices i ON r.invoice_id = i.id
                 WHERE i.customer_id = ?",
                [$customerId]
            );
        } else {
            $stats['reminders'] = ['count' => 0];
        }
        
        return $stats;
    }

    /**
     * Belege eines Kunden für die Kundenakte.
     */
    public static function getOffersForCustomer($customerId, $limit = 200) {
        return db()->fetchAll(
            "SELECT * FROM offers WHERE customer_id = ? ORDER BY created_at DESC, id DESC LIMIT ?",
            [(int)$customerId, (int)$limit]
        );
    }

    public static function getOrdersForCustomer($customerId, $limit = 200) {
        return db()->fetchAll(
            "SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC, id DESC LIMIT ?",
            [(int)$customerId, (int)$limit]
        );
    }

    public static function getInvoicesForCustomer($customerId, $limit = 200) {
        return db()->fetchAll(
            "SELECT * FROM invoices WHERE customer_id = ? ORDER BY created_at DESC, id DESC LIMIT ?",
            [(int)$customerId, (int)$limit]
        );
    }

    public static function getDeliveryNotesForCustomer($customerId, $limit = 200) {
        if (!db()->tableExists('delivery_notes')) {
            return [];
        }
        return db()->fetchAll(
            "SELECT * FROM delivery_notes WHERE customer_id = ? ORDER BY created_at DESC, id DESC LIMIT ?",
            [(int)$customerId, (int)$limit]
        );
    }

    public static function getCreditNotesForCustomer($customerId, $limit = 200) {
        if (!db()->tableExists('credit_notes')) {
            return [];
        }
        return db()->fetchAll(
            "SELECT cn.*, i.invoice_number AS ref_invoice_number
             FROM credit_notes cn
             JOIN invoices i ON cn.invoice_id = i.id
             WHERE cn.customer_id = ?
             ORDER BY cn.created_at DESC, cn.id DESC
             LIMIT ?",
            [(int)$customerId, (int)$limit]
        );
    }

    public static function getPaymentsForCustomer($customerId, $limit = 200) {
        if (!db()->tableExists('payments')) {
            return [];
        }
        return db()->fetchAll(
            "SELECT p.*, i.invoice_number, i.customer_id
             FROM payments p
             JOIN invoices i ON p.invoice_id = i.id
             WHERE i.customer_id = ?
             ORDER BY p.payment_date DESC, p.id DESC
             LIMIT ?",
            [(int)$customerId, (int)$limit]
        );
    }

    public static function getRemindersForCustomer($customerId, $limit = 200) {
        if (!db()->tableExists('reminders')) {
            return [];
        }
        return db()->fetchAll(
            "SELECT r.*, i.invoice_number
             FROM reminders r
             JOIN invoices i ON r.invoice_id = i.id
             WHERE i.customer_id = ?
             ORDER BY r.created_at DESC, r.id DESC
             LIMIT ?",
            [(int)$customerId, (int)$limit]
        );
    }

    public static function getProjectsForCustomer($customerId, $limit = 200) {
        return db()->fetchAll(
            "SELECT * FROM projects WHERE customer_id = ? ORDER BY created_at DESC, id DESC LIMIT ?",
            [(int)$customerId, (int)$limit]
        );
    }

    public static function getIssueSlipsForCustomer($customerId, $limit = 200) {
        if (!db()->tableExists('issue_slips') || !db()->columnExists('issue_slips', 'customer_id')) {
            return [];
        }
        return db()->fetchAll(
            "SELECT * FROM issue_slips WHERE customer_id = ? ORDER BY created_at DESC, id DESC LIMIT ?",
            [(int)$customerId, (int)$limit]
        );
    }

    /**
     * Alle Beleglisten für Kundenakte auf einmal laden.
     *
     * @return array<string, list<array<string,mixed>>>
     */
    public static function getAllDocumentsForCustomer($customerId) {
        return [
            'offers' => self::getOffersForCustomer($customerId),
            'orders' => self::getOrdersForCustomer($customerId),
            'invoices' => self::getInvoicesForCustomer($customerId),
            'delivery_notes' => self::getDeliveryNotesForCustomer($customerId),
            'credit_notes' => self::getCreditNotesForCustomer($customerId),
            'payments' => self::getPaymentsForCustomer($customerId),
            'reminders' => self::getRemindersForCustomer($customerId),
            'projects' => self::getProjectsForCustomer($customerId),
            'issue_slips' => self::getIssueSlipsForCustomer($customerId),
        ];
    }

    /**
     * Website-Aktivität: Leads, Formular-Einsendungen, Konfigurator-Angebote.
     *
     * @return array{tasks:list<array<string,mixed>>,form_submissions:list<array<string,mixed>>,web_offers:list<array<string,mixed>>}
     */
    public static function getWebsiteActivity($customerId) {
        $customerId = (int) $customerId;
        $activity = [
            'tasks' => [],
            'form_submissions' => [],
            'web_offers' => [],
        ];
        if ($customerId <= 0) {
            return $activity;
        }

        if (db()->tableExists('crm_tasks')) {
            require_once __DIR__ . '/../crm_tasks/crm_task.class.php';
            $activity['tasks'] = CrmTask::getByCustomerId($customerId, 50);
        }

        if (db()->tableExists('website_form_submissions') && db()->tableExists('website_forms')) {
            $seen = [];
            $rows = [];
            if (db()->columnExists('website_form_submissions', 'customer_id')) {
                foreach (db()->fetchAll(
                    'SELECT s.*, f.title AS form_title, f.slug AS form_slug
                     FROM website_form_submissions s
                     JOIN website_forms f ON f.id = s.form_id
                     WHERE s.customer_id = ?
                     ORDER BY s.created_at DESC
                     LIMIT 30',
                    [$customerId]
                ) as $row) {
                    $seen[(int) $row['id']] = true;
                    $rows[] = $row;
                }
            }

            $customer = self::getById($customerId);
            $email = strtolower(trim((string) ($customer['email'] ?? '')));
            if ($email !== '') {
                $emailNeedle = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $email) . '%';
                foreach (db()->fetchAll(
                    'SELECT s.*, f.title AS form_title, f.slug AS form_slug
                     FROM website_form_submissions s
                     JOIN website_forms f ON f.id = s.form_id
                     WHERE (s.customer_id IS NULL OR s.customer_id = 0)
                       AND LOWER(s.data_json) LIKE ?
                     ORDER BY s.created_at DESC
                     LIMIT 20',
                    [$emailNeedle]
                ) as $row) {
                    $id = (int) ($row['id'] ?? 0);
                    if ($id > 0 && empty($seen[$id])) {
                        $rows[] = $row;
                    }
                }
            }

            usort($rows, static function ($a, $b) {
                return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
            });
            $activity['form_submissions'] = array_slice($rows, 0, 30);
        }

        $offerIds = [];
        foreach ($activity['tasks'] as $task) {
            if (!empty($task['offer_id'])) {
                $offerIds[(int) $task['offer_id']] = true;
            }
        }
        foreach ($activity['form_submissions'] as $submission) {
            if (!empty($submission['offer_id'])) {
                $offerIds[(int) $submission['offer_id']] = true;
            }
        }

        if (db()->tableExists('offers')) {
            $sql = "SELECT id, offer_number, title, status, total_amount, created_at, internal_notes
                    FROM offers
                    WHERE customer_id = ?
                      AND (internal_notes LIKE 'WEB-KONFIGURATOR%'";
            $params = [$customerId];
            if ($offerIds) {
                $placeholders = implode(',', array_fill(0, count($offerIds), '?'));
                $sql .= " OR id IN ($placeholders)";
                $params = array_merge($params, array_keys($offerIds));
            }
            $sql .= ') ORDER BY created_at DESC LIMIT 30';
            $activity['web_offers'] = db()->fetchAll($sql, $params);
        }

        return $activity;
    }
    
    /**
     * Bei Wohnungen (Top) den Namen der übergeordneten WEG anhängen.
     * company_name der WEG, sonst Vor- und Nachname. Keine ID.
     * Genossenschaft und WEG bleiben ohne diesen Hinweis.
     *
     * @param list<array<string,mixed>> $customers
     * @return list<array<string,mixed>>
     */
    public static function attachParentWegNames(array $customers): array
    {
        if ($customers === []) {
            return $customers;
        }
        if (!db()->columnExists('customers', 'parent_id') || !db()->columnExists('customers', 'org_level')) {
            return $customers;
        }
        $parentIds = [];
        foreach ($customers as $customer) {
            if ((string) ($customer['org_level'] ?? '') !== 'top') {
                continue;
            }
            $parentId = (int) ($customer['parent_id'] ?? 0);
            if ($parentId > 0) {
                $parentIds[$parentId] = $parentId;
            }
        }
        $names = [];
        if ($parentIds !== []) {
            $parentIds = array_values($parentIds);
            $placeholders = implode(',', array_fill(0, count($parentIds), '?'));
            $rows = db()->fetchAll(
                "SELECT id, company_name, first_name, last_name FROM customers WHERE org_level = 'weg' AND id IN ($placeholders)",
                $parentIds
            );
            foreach ($rows as $row) {
                $name = trim((string) ($row['company_name'] ?? ''));
                if ($name === '') {
                    $name = trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));
                }
                if ($name !== '') {
                    $names[(int) $row['id']] = $name;
                }
            }
        }
        foreach ($customers as $index => $customer) {
            $parentId = (int) ($customer['parent_id'] ?? 0);
            $customers[$index]['parent_weg_name'] = (
                (string) ($customer['org_level'] ?? '') === 'top' && isset($names[$parentId])
            ) ? $names[$parentId] : '';
        }
        return $customers;
    }

    /**
     * Anzahl der Kunden zählen
     */
    public static function count($status = null) {
        $sql = "SELECT COUNT(*) as count FROM customers";
        $params = [];
        
        if ($status) {
            $sql .= " WHERE status = ?";
            $params[] = $status;
        }
        
        $result = db()->fetchOne($sql, $params);
        return $result['count'];
    }
}

?>