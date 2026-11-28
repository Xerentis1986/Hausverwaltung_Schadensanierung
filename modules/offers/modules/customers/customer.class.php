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
            $sql .= " AND (c.company_name LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ? OR c.email LIKE ? OR c.customer_number LIKE ?)";
            $search = "%{$filters['search']}%";
            $params = array_merge($params, [$search, $search, $search, $search, $search]);
        }
        
        if (!empty($filters['assigned_to'])) {
            $sql .= " AND c.assigned_to = ?";
            $params[] = $filters['assigned_to'];
        }
        
        $sql .= " ORDER BY c.created_at DESC, c.id DESC LIMIT ? OFFSET ?";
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
            $insertData['customer_type'] = in_array(($data['customer_type'] ?? 'private'), ['b2b', 'private'], true) ? $data['customer_type'] : 'private';
        }
        if (db()->columnExists('customers', 'contact_person')) {
            $insertData['contact_person'] = $nullIfEmpty($data['contact_person'] ?? null);
        }
        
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
            $updateData['customer_type'] = in_array(($data['customer_type'] ?? 'private'), ['b2b', 'private'], true) ? $data['customer_type'] : 'private';
        }
        if (db()->columnExists('customers', 'contact_person')) {
            $updateData['contact_person'] = $nullIfEmpty($data['contact_person'] ?? null);
        }
        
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
        
        return $stats;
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