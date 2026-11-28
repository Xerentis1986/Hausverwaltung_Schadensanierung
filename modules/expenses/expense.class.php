<?php
/**
 * Expense Klasse - Erweiterte Ausgabenverwaltung
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../cashbook/cashbook.class.php';

class Expense {

    private static function hasSupplierLink(): bool {
        return db()->columnExists('expenses', 'supplier_id');
    }

    private static function supplierJoinSql(): string {
        return self::hasSupplierLink()
            ? ' LEFT JOIN suppliers sup ON sup.id = e.supplier_id'
            : '';
    }

    private static function supplierSelectSql(): string {
        return self::hasSupplierLink()
            ? ', sup.company_name AS supplier_master_name, sup.supplier_number AS supplier_master_number, sup.vat_id AS supplier_master_vat_id'
            : '';
    }

    /**
     * Lieferant im Stammdaten anhand Firmenname finden.
     */
    public static function findSupplierByName(?string $name): ?array {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        $row = db()->fetchOne(
            'SELECT id, company_name, vat_id, supplier_number FROM suppliers WHERE LOWER(TRIM(company_name)) = LOWER(TRIM(?)) LIMIT 1',
            [$name]
        );
        return $row ?: null;
    }

    /**
     * supplier_id, supplier_name und UID aus Formular / Stammdaten auflösen.
     */
    private static function normalizeSupplierFields(array $data): array {
        $result = [
            'supplier_id' => null,
            'supplier_name' => null,
            'supplier_vat_id' => null,
        ];

        if (!self::hasSupplierLink()) {
            $supplierName = trim((string) ($data['supplier_name'] ?? ''));
            $supplierVat = trim((string) ($data['supplier_vat_id'] ?? ''));
            return [
                'supplier_id' => null,
                'supplier_name' => $supplierName !== '' ? $supplierName : null,
                'supplier_vat_id' => $supplierVat !== '' ? $supplierVat : null,
            ];
        }

        $supplierId = !empty($data['supplier_id']) ? (int) $data['supplier_id'] : null;
        $supplierName = trim((string) ($data['supplier_name'] ?? ''));
        $pendingName = trim((string) ($data['pending_supplier_name'] ?? ''));
        if ($supplierName === '' && $pendingName !== '') {
            $supplierName = $pendingName;
        }
        $supplierVat = trim((string) ($data['supplier_vat_id'] ?? ''));

        if (!$supplierId && $supplierName !== '') {
            $found = self::findSupplierByName($supplierName);
            if ($found) {
                $supplierId = (int) $found['id'];
            }
        }

        if (!empty($data['create_supplier']) && !$supplierId && $supplierName !== '') {
            $supplierId = self::ensureSupplierByName($supplierName);
        }

        if ($supplierId) {
            $supplier = db()->fetchOne(
                'SELECT id, company_name, vat_id FROM suppliers WHERE id = ?',
                [$supplierId]
            );
            if ($supplier) {
                $result['supplier_id'] = (int) $supplier['id'];
                $result['supplier_name'] = $supplier['company_name'];
                $result['supplier_vat_id'] = $supplierVat !== ''
                    ? $supplierVat
                    : (!empty($supplier['vat_id']) ? $supplier['vat_id'] : null);
                return $result;
            }
        }

        $result['supplier_name'] = $supplierName !== '' ? $supplierName : null;
        $result['supplier_vat_id'] = $supplierVat !== '' ? $supplierVat : null;
        return $result;
    }

    /**
     * Alle Ausgaben laden
     */
    public static function getAll($filters = [], $limit = 50, $offset = 0) {
        $sql = 'SELECT e.*, p.name as project_name, p.project_number,
                       u.first_name, u.last_name' . self::supplierSelectSql() . '
                FROM expenses e
                LEFT JOIN projects p ON e.project_id = p.id
                LEFT JOIN users u ON e.user_id = u.id' . self::supplierJoinSql() . '
                WHERE 1=1';
        $params = [];
        
        if (!empty($filters['status'])) {
            $sql .= " AND e.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['category'])) {
            $sql .= " AND e.category = ?";
            $params[] = $filters['category'];
        }
        
        if (!empty($filters['project_id'])) {
            $sql .= " AND e.project_id = ?";
            $params[] = $filters['project_id'];
        }
        
        if (!empty($filters['date_from'])) {
            $sql .= " AND e.expense_date >= ?";
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $sql .= " AND e.expense_date <= ?";
            $params[] = $filters['date_to'];
        }
        
        $orderSql = (isset($filters['order_sql']) && is_string($filters['order_sql']) && $filters['order_sql'] !== '')
            ? $filters['order_sql']
            : 'e.expense_date DESC, e.id DESC';
        $sql .= " ORDER BY {$orderSql}
                  LIMIT " . intval($limit) . " OFFSET " . intval($offset);
        
        return db()->fetchAll($sql, $params);
    }
    
    /**
     * Einzelne Ausgabe laden
     */
    public static function getById($id) {
        $sql = 'SELECT e.*, p.name as project_name, p.project_number,
                       u.first_name, u.last_name' . self::supplierSelectSql() . '
                FROM expenses e
                LEFT JOIN projects p ON e.project_id = p.id
                LEFT JOIN users u ON e.user_id = u.id' . self::supplierJoinSql() . '
                WHERE e.id = ?';
        return db()->fetchOne($sql, [$id]);
    }
    
    /**
     * Ausgaben eines bestimmten Projekts laden
     */
    public static function getByProject($projectId) {
        $sql = 'SELECT e.*, p.name as project_name, p.project_number,
                       u.first_name, u.last_name' . self::supplierSelectSql() . '
                FROM expenses e
                LEFT JOIN projects p ON e.project_id = p.id
                LEFT JOIN users u ON e.user_id = u.id' . self::supplierJoinSql() . '
                WHERE e.project_id = ?
                ORDER BY e.expense_date DESC, e.id DESC';
        return db()->fetchAll($sql, [$projectId]);
    }
    
    /**
     * Nächste Ausgabennummer generieren
     */
    public static function generateNumber() {
        require_once __DIR__ . '/../settings/settings.class.php';
        return Settings::generateDocumentNumber('expense');
    }
    
    /**
     * Ausgabe erstellen
     */
    public static function create($data) {
        $db = db();
        
        // Belegnummer immer zentral vergeben (inkl. aktuellem Jahr).
        $data['expense_number'] = self::generateNumber();
        if (empty($data['receipt_number'])) {
            // Mindestanforderung "keine Buchung ohne Belegnummer": Fallback auf interne Ausgabennummer
            $data['receipt_number'] = $data['expense_number'];
        }

        $dup = self::findPotentialDuplicate($data, null);
        if ($dup) {
            return [
                'success' => false,
                'message' => 'Möglicher Doppelbeleg erkannt: ' . ($dup['expense_number'] ?? ('ID ' . $dup['id']))
                    . ' vom ' . (!empty($dup['expense_date']) ? date('d.m.Y', strtotime($dup['expense_date'])) : '-')
                    . ' (' . number_format(floatval($dup['total_amount'] ?? 0), 2, ',', '.') . ' €).'
            ];
        }
        
        // Beträge berechnen
        $amount = floatval($data['amount'] ?? 0);
        $taxRate = floatval($data['tax_rate'] ?? 20);
        $taxAmount = $amount * ($taxRate / 100);
        $totalAmount = $amount + $taxAmount;

        $supplierFields = self::normalizeSupplierFields($data);
        
        $expenseData = [
            'expense_number' => $data['expense_number'],
            'project_id' => !empty($data['project_id']) ? $data['project_id'] : null,
            'category' => $data['category'] ?? 'Sonstiges',
            'description' => $data['description'],
            'amount' => $amount,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
            'expense_date' => $data['expense_date'] ?? date('Y-m-d'),
            'supplier_name' => $supplierFields['supplier_name'],
            'supplier_vat_id' => $supplierFields['supplier_vat_id'],
            'receipt_number' => !empty($data['receipt_number']) ? trim((string)$data['receipt_number']) : null,
            'payment_method' => in_array(($data['payment_method'] ?? ''), ['cash', 'bank_transfer'], true) ? $data['payment_method'] : 'bank_transfer',
            'receipt_path' => $data['receipt_path'] ?? null,
            'ocr_data' => $data['ocr_data'] ?? null,
            'ocr_confidence' => $data['ocr_confidence'] ?? 0,
            'status' => $data['status'] ?? 'draft',
            'user_id' => $data['user_id'] ?? $_SESSION['user_id'] ?? null,
            'notes' => $data['notes'] ?? null
        ];
        if (self::hasSupplierLink()) {
            $expenseData['supplier_id'] = $supplierFields['supplier_id'];
        }
        self::applyHouseFields($expenseData, $data);
        
        $dup = self::findPotentialDuplicate($expenseData, null);
        if ($dup) {
            return [
                'success' => false,
                'message' => 'Möglicher Doppelbeleg erkannt: ' . ($dup['expense_number'] ?? ('ID ' . $dup['id']))
                    . ' vom ' . (!empty($dup['expense_date']) ? date('d.m.Y', strtotime($dup['expense_date'])) : '-')
                    . ' (' . number_format(floatval($dup['total_amount'] ?? 0), 2, ',', '.') . ' €).'
            ];
        }

        $id = $db->insert('expenses', $expenseData);
        self::syncCashbookForExpense($id);
        
        return ['success' => true, 'id' => $id, 'message' => 'Ausgabe erstellt'];
    }
    
    /**
     * Ausgabe aktualisieren
     */
    public static function update($id, $data) {
        $db = db();
        $existing = self::getById($id);
        
        // Beträge neu berechnen
        $amount = floatval($data['amount'] ?? 0);
        $taxRate = floatval($data['tax_rate'] ?? 20);
        $taxAmount = $amount * ($taxRate / 100);
        $totalAmount = $amount + $taxAmount;

        $supplierFields = self::normalizeSupplierFields($data);
        
        $expenseData = [
            'project_id' => !empty($data['project_id']) ? $data['project_id'] : null,
            'category' => $data['category'] ?? 'Sonstiges',
            'description' => $data['description'],
            'amount' => $amount,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
            'expense_date' => $data['expense_date'] ?? date('Y-m-d'),
            'supplier_name' => $supplierFields['supplier_name'],
            'supplier_vat_id' => $supplierFields['supplier_vat_id'],
            'receipt_number' => !empty($data['receipt_number'])
                ? trim((string)$data['receipt_number'])
                : (!empty($existing['receipt_number']) ? $existing['receipt_number'] : (!empty($existing['expense_number']) ? $existing['expense_number'] : null)),
            'payment_method' => in_array(($data['payment_method'] ?? ''), ['cash', 'bank_transfer'], true) ? $data['payment_method'] : 'bank_transfer',
            'status' => $data['status'] ?? 'draft',
            'notes' => $data['notes'] ?? null
        ];
        if (self::hasSupplierLink()) {
            $expenseData['supplier_id'] = $supplierFields['supplier_id'];
        }
        self::applyHouseFields($expenseData, $data);

        $dup = self::findPotentialDuplicate($expenseData, intval($id));
        if ($dup) {
            return [
                'success' => false,
                'message' => 'Möglicher Doppelbeleg erkannt: ' . ($dup['expense_number'] ?? ('ID ' . $dup['id']))
                    . ' vom ' . (!empty($dup['expense_date']) ? date('d.m.Y', strtotime($dup['expense_date'])) : '-')
                    . ' (' . number_format(floatval($dup['total_amount'] ?? 0), 2, ',', '.') . ' €).'
            ];
        }
        
        // Nur aktualisieren wenn neuer Beleg hochgeladen
        if (!empty($data['receipt_path'])) {
            $expenseData['receipt_path'] = $data['receipt_path'];
        }
        if (!empty($data['ocr_data'])) {
            $expenseData['ocr_data'] = $data['ocr_data'];
            $expenseData['ocr_confidence'] = $data['ocr_confidence'] ?? 0;
        }
        
        $db->update('expenses', $expenseData, 'id = ?', [$id]);
        self::syncCashbookForExpense($id);
        
        return ['success' => true, 'message' => 'Ausgabe aktualisiert'];
    }

    /**
     * Prüft potenzielle Duplikate auf Basis von Belegnummer + Lieferant + Datum + Betrag.
     */
    private static function applyHouseFields(array &$expenseData, array $data): void
    {
        $db = db();
        if (array_key_exists('hv_weg_id', $data) && $db->columnExists('expenses', 'hv_weg_id')) {
            $expenseData['hv_weg_id'] = !empty($data['hv_weg_id']) ? (int) $data['hv_weg_id'] : null;
        }
        if (array_key_exists('hv_cost_type', $data) && $db->columnExists('expenses', 'hv_cost_type')) {
            $type = (string) $data['hv_cost_type'];
            $allowed = ['energie', 'versicherung', 'hausbetreuung', 'lift', 'sonstiges'];
            $expenseData['hv_cost_type'] = in_array($type, $allowed, true) ? $type : null;
        }
        if (array_key_exists('hv_is_heating', $data) && $db->columnExists('expenses', 'hv_is_heating')) {
            $expenseData['hv_is_heating'] = !empty($data['hv_is_heating']) ? 1 : 0;
        }
        if (array_key_exists('hv_allocatable', $data) && $db->columnExists('expenses', 'hv_allocatable')) {
            $expenseData['hv_allocatable'] = !empty($data['hv_allocatable']) ? 1 : 0;
        }
    }

    /**
     * Prüft potenzielle Duplikate auf Basis von Belegnummer + Lieferant + Datum + Betrag.
     */
    private static function findPotentialDuplicate($data, $excludeId = null) {
        $receiptNumber = trim((string)($data['receipt_number'] ?? ''));
        $supplierName = trim((string)($data['supplier_name'] ?? ''));
        $supplierId = !empty($data['supplier_id']) ? (int) $data['supplier_id'] : 0;
        $expenseDate = trim((string)($data['expense_date'] ?? ''));
        $totalAmount = round(floatval($data['total_amount'] ?? 0), 2);

        if ($expenseDate === '' || $totalAmount <= 0) {
            return null;
        }

        $sql = "SELECT id, expense_number, expense_date, total_amount
                FROM expenses
                WHERE expense_date = ?
                  AND ABS(total_amount - ?) < 0.01";
        $params = [$expenseDate, $totalAmount];

        if ($receiptNumber !== '') {
            $sql .= " AND receipt_number = ?";
            $params[] = $receiptNumber;
        }
        if (self::hasSupplierLink() && $supplierId > 0) {
            $sql .= ' AND supplier_id = ?';
            $params[] = $supplierId;
        } elseif ($supplierName !== '') {
            $sql .= " AND LOWER(TRIM(COALESCE(supplier_name, ''))) = LOWER(TRIM(?))";
            $params[] = $supplierName;
        }
        if (!empty($excludeId)) {
            $sql .= " AND id <> ?";
            $params[] = intval($excludeId);
        }
        $sql .= " ORDER BY id DESC LIMIT 1";

        return db()->fetchOne($sql, $params);
    }
    
    /**
     * Ausgabe löschen (in Papierkorb verschieben)
     */
    public static function delete($id) {
        $db = db();
        
        // In Papierkorb verschieben
        require_once __DIR__ . '/../../db/trash_system.php';
        $expense = self::getById($id);
        
        if ($expense) {
            self::removeCashbookForExpense($id);
            TrashSystem::moveToTrash('expenses', $id, $expense);
            $db->delete('expenses', 'id = ?', [$id]);
        }
        
        return ['success' => true, 'message' => 'Ausgabe in Papierkorb verschoben'];
    }
    
    /**
     * Ausgabe genehmigen
     */
    public static function approve($id, $approvedBy) {
        $db = db();
        
        $db->update('expenses', [
            'status' => 'approved',
            'approved_by' => $approvedBy,
            'approved_at' => date('Y-m-d H:i:s')
        ], 'id = ?', [$id]);
        
        return ['success' => true, 'message' => 'Ausgabe genehmigt'];
    }
    
    /**
     * Ausgabe ablehnen
     */
    public static function reject($id) {
        db()->update('expenses', ['status' => 'rejected'], 'id = ?', [$id]);
        return ['success' => true, 'message' => 'Ausgabe abgelehnt'];
    }
    
    /**
     * Ausgabe buchen
     */
    public static function book($id) {
        db()->update('expenses', ['status' => 'booked'], 'id = ?', [$id]);
        return ['success' => true, 'message' => 'Ausgabe gebucht'];
    }
    
    /**
     * Kategorien laden
     */
    public static function getCategories() {
        return db()->fetchAll("SELECT * FROM expense_categories WHERE is_active = 1 ORDER BY name");
    }
    
    /**
     * Statistiken
     */
    public static function getStats($year = null) {
        if (!$year) $year = date('Y');
        
        $sql = "SELECT 
                    COUNT(*) as total_count,
                    SUM(total_amount) as total_amount,
                    SUM(CASE WHEN status = 'booked' THEN total_amount ELSE 0 END) as booked_amount,
                    SUM(CASE WHEN status = 'approved' THEN total_amount ELSE 0 END) as approved_amount,
                    SUM(CASE WHEN status = 'draft' THEN total_amount ELSE 0 END) as pending_amount
                FROM expenses 
                WHERE YEAR(expense_date) = ?";
        
        return db()->fetchOne($sql, [$year]);
    }
    
    /**
     * Monatliche Übersicht
     */
    public static function getMonthlyOverview($year = null) {
        if (!$year) $year = date('Y');
        
        $sql = "SELECT 
                    MONTH(expense_date) as month,
                    category,
                    COUNT(*) as count,
                    SUM(total_amount) as total
                FROM expenses 
                WHERE YEAR(expense_date) = ? AND status = 'booked'
                GROUP BY MONTH(expense_date), category
                ORDER BY month, category";
        
        return db()->fetchAll($sql, [$year]);
    }

    /**
     * Offene Überweisungs-Ausgaben (noch nicht gebucht, Zahlungsart Überweisung).
     *
     * @return list<array<string,mixed>>
     */
    public static function getUnpaidBankTransfers(array $filters = []): array {
        $hasBankCols = db()->columnExists('suppliers', 'bank_name');
        $bankSelect = $hasBankCols
            ? ', s.supplier_number, s.company_name AS supplier_company_name,
                   s.bank_name AS supplier_bank_name, s.iban AS supplier_iban, s.bic AS supplier_bic,
                   s.vat_id AS supplier_master_vat_id'
            : ', s.supplier_number, s.company_name AS supplier_company_name,
                   NULL AS supplier_bank_name, NULL AS supplier_iban, NULL AS supplier_bic,
                   s.vat_id AS supplier_master_vat_id';

        $supplierJoin = self::hasSupplierLink()
            ? 'LEFT JOIN suppliers s ON s.id = e.supplier_id'
            : 'LEFT JOIN suppliers s ON LOWER(TRIM(s.company_name)) = LOWER(TRIM(e.supplier_name))';

        $sql = 'SELECT e.*' . $bankSelect . '
                FROM expenses e
                ' . $supplierJoin . '
                WHERE e.payment_method = \'bank_transfer\'
                  AND e.status IN (\'approved\', \'draft\')';
        $params = [];

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '' && in_array($status, ['approved', 'draft'], true)) {
            $sql = 'SELECT e.*' . $bankSelect . '
                    FROM expenses e
                    ' . $supplierJoin . '
                    WHERE e.payment_method = \'bank_transfer\'
                      AND e.status = ?';
            $params[] = $status;
        }

        if (!empty($filters['date_from'])) {
            $sql .= ' AND e.expense_date >= ?';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $sql .= ' AND e.expense_date <= ?';
            $params[] = $filters['date_to'];
        }

        $sql .= ' ORDER BY COALESCE(NULLIF(TRIM(s.company_name), \'\'), NULLIF(TRIM(e.supplier_name), \'\'), \'ZZZ\') ASC,
                         e.expense_date ASC, e.id ASC';

        return db()->fetchAll($sql, $params);
    }

    /**
     * Gruppiert Überweisungs-Ausgaben nach Lieferant.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    public static function groupTransferListBySupplier(array $rows): array {
        $groups = [];
        foreach ($rows as $row) {
            $supplierLabel = trim((string) ($row['supplier_company_name'] ?? ''));
            if ($supplierLabel === '') {
                $supplierLabel = trim((string) ($row['supplier_name'] ?? ''));
            }
            if ($supplierLabel === '') {
                $supplierLabel = 'Ohne Lieferantenangabe';
            }

            $supplierId = !empty($row['supplier_id']) ? (int) $row['supplier_id'] : 0;
            $groupKey = $supplierId > 0 ? 'supplier_' . $supplierId : 'name_' . md5(strtolower($supplierLabel));

            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'key' => $groupKey,
                    'supplier_id' => $supplierId > 0 ? $supplierId : null,
                    'supplier_name' => $supplierLabel,
                    'supplier_number' => $row['supplier_number'] ?? null,
                    'bank_name' => $row['supplier_bank_name'] ?? null,
                    'iban' => $row['supplier_iban'] ?? null,
                    'bic' => $row['supplier_bic'] ?? null,
                    'vat_id' => $row['supplier_master_vat_id'] ?? ($row['supplier_vat_id'] ?? null),
                    'items' => [],
                    'total' => 0.0,
                ];
            }

            $amount = round(floatval($row['total_amount'] ?? 0), 2);
            $groups[$groupKey]['items'][] = $row;
            $groups[$groupKey]['total'] += $amount;
        }

        $result = array_values($groups);
        usort($result, static function ($a, $b) {
            return strcasecmp((string) $a['supplier_name'], (string) $b['supplier_name']);
        });

        return $result;
    }

    /**
     * Lieferant anhand Firmenname finden oder minimal anlegen (für OCR-Workflow).
     */
    public static function ensureSupplierByName($name) {
        $name = trim((string)$name);
        if ($name === '') {
            return null;
        }

        $db = db();
        $found = $db->fetchOne(
            'SELECT id FROM suppliers WHERE LOWER(company_name) = LOWER(?) LIMIT 1',
            [$name]
        );
        if ($found) {
            return (int)$found['id'];
        }

        $prefix = 'LI' . date('Y');
        $result = $db->fetchOne(
            'SELECT MAX(CAST(SUBSTRING(supplier_number, 7) AS UNSIGNED)) as max_num FROM suppliers WHERE supplier_number LIKE ?',
            [$prefix . '%']
        );
        $nextNum = ($result['max_num'] ?? 0) + 1;
        $supplierNumber = $prefix . str_pad((string)$nextNum, 4, '0', STR_PAD_LEFT);

        return (int)$db->insert('suppliers', [
            'supplier_number' => $supplierNumber,
            'company_name' => $name,
            'country' => 'Deutschland',
            'is_active' => 1
        ]);
    }

    /**
     * Löscht automatisch erzeugte Kassabuch-Einträge zu einer Ausgabe.
     */
    private static function removeCashbookForExpense($expenseId) {
        if (!Cashbook::isAvailable()) {
            return;
        }
        $entry = Cashbook::getActiveEntryByReference('expense', intval($expenseId));
        if ($entry) {
            Cashbook::stornoEntry($entry['id'], 'Automatisches Storno durch Ausgaben-Aenderung', $_SESSION['user_id'] ?? null);
        }
    }

    /**
     * Synchronisiert eine Ausgabe mit dem Kassabuch (nur bei Barzahlung).
     */
    private static function syncCashbookForExpense($expenseId) {
        if (!Cashbook::isAvailable()) {
            return;
        }

        $expense = self::getById($expenseId);
        if (!$expense) {
            return;
        }

        $existingEntry = Cashbook::getActiveEntryByReference('expense', intval($expenseId));
        $shouldBeCash = (($expense['payment_method'] ?? 'bank_transfer') === 'cash');

        if (!$shouldBeCash) {
            if ($existingEntry) {
                Cashbook::stornoEntry($existingEntry['id'], 'Automatisches Storno durch Zahlungsart-Umstellung', $_SESSION['user_id'] ?? null);
            }
            return;
        }

        $description = 'Ausgabe ' . ($expense['expense_number'] ?? ('#' . intval($expenseId))) . ': ' . trim((string)($expense['description'] ?? ''));
        $description = trim($description);
        if ($description === '') {
            $description = 'Bar-Ausgabe';
        }

        $mustRecreate = true;
        if ($existingEntry) {
            $sameDate = (string)($existingEntry['date'] ?? '') === (string)($expense['expense_date'] ?? '');
            $sameAmount = abs(floatval($existingEntry['amount'] ?? 0) - floatval($expense['total_amount'] ?? 0)) < 0.01;
            $sameReceipt = (string)($existingEntry['receipt_number'] ?? '') === (string)($expense['expense_number'] ?? '');
            $sameDescription = (string)($existingEntry['description'] ?? '') === (string)$description;
            $sameTaxRate = abs(floatval($existingEntry['tax_rate'] ?? 0) - floatval($expense['tax_rate'] ?? 0)) < 0.01;
            $sameTaxAmount = abs(floatval($existingEntry['tax_amount'] ?? 0) - floatval($expense['tax_amount'] ?? 0)) < 0.01;
            $mustRecreate = !($sameDate && $sameAmount && $sameReceipt && $sameDescription && $sameTaxRate && $sameTaxAmount);
        }

        if (!$mustRecreate) {
            return;
        }

        if ($existingEntry) {
            Cashbook::stornoEntry($existingEntry['id'], 'Automatisches Storno durch Ausgaben-Aenderung', $_SESSION['user_id'] ?? null);
        }

        Cashbook::addEntry([
            'date' => $expense['expense_date'] ?? date('Y-m-d'),
            'receipt_number' => $expense['expense_number'] ?? ('AUSGABE-' . intval($expenseId)),
            'description' => $description,
            'type' => 'expense',
            'amount' => floatval($expense['total_amount'] ?? 0),
            'tax_rate' => floatval($expense['tax_rate'] ?? 0),
            'tax_amount' => floatval($expense['tax_amount'] ?? 0),
            'category' => $expense['category'] ?? 'Ausgabe',
            'user_id' => $expense['user_id'] ?? ($_SESSION['user_id'] ?? null),
            'notes' => 'Automatisch aus Ausgabe erzeugt',
            'reference_type' => 'expense',
            'reference_id' => intval($expenseId),
            'is_system_generated' => 1
        ]);
    }
}
