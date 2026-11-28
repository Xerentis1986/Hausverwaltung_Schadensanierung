<?php
/**
 * Mahnwesen Modul Klasse
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';

class Reminder {

    /**
     * Standard-Mahnungstext (wie gängige ERP/Mahnwesen-Tools: freundlicher Vortext + Zahlungsziel).
     * $payUntilFormatted z. B. 16.01.2026
     */
    public static function getStandardLetterBody($payUntilFormatted) {
        $d = $payUntilFormatted;
        return "Sehr geehrte Damen und Herren,\n\n"
            . "wir mussten leider feststellen, dass unsere Rechnung trotz Fälligkeit\n"
            . "noch nicht ausgeglichen wurde.\n\n"
            . "Wir bitten Sie, den offenen Betrag inklusive der aufgelisteten\n"
            . "Gebühren vollständig bis zum {$d} zu überweisen.";
    }

    /**
     * Alle Mahnungen holen
     */
    public static function getAll($filters = [], $limit = 50, $offset = 0) {
        $sql = "SELECT r.*, i.invoice_number, i.total_amount, i.paid_amount,
                       (i.total_amount - i.paid_amount) as open_amount,
                       c.company_name, c.first_name, c.last_name, c.email,
                       DATEDIFF(CURDATE(), i.due_date) as days_overdue
                FROM reminders r 
                JOIN invoices i ON r.invoice_id = i.id 
                JOIN customers c ON i.customer_id = c.id 
                WHERE 1=1";
        $params = [];
        
        if (!empty($filters['status'])) {
            $sql .= " AND r.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['level'])) {
            $sql .= " AND r.reminder_level = ?";
            $params[] = $filters['level'];
        }
        
        $orderSql = (isset($filters['order_sql']) && is_string($filters['order_sql']) && $filters['order_sql'] !== '')
            ? $filters['order_sql']
            : 'r.reminder_date DESC';
        $sql .= " ORDER BY {$orderSql} LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return db()->fetchAll($sql, $params);
    }
    
    /**
     * Einzelne Mahnung holen
     */
    public static function getById($id) {
        return db()->fetchOne(
            "SELECT r.*, i.*, c.*,
                    (i.total_amount - i.paid_amount) as open_amount,
                    DATEDIFF(CURDATE(), i.due_date) as days_overdue
             FROM reminders r 
             JOIN invoices i ON r.invoice_id = i.id 
             JOIN customers c ON i.customer_id = c.id 
             WHERE r.id = ?",
            [$id]
        );
    }
    
    /**
     * Mahnstufen holen
     */
    public static function getLevels() {
        return db()->fetchAll(
            "SELECT * FROM reminder_levels WHERE is_active = 1 ORDER BY level"
        );
    }
    
    /**
     * Mahnnummer generieren
     */
    public static function generateReminderNumber($invoiceId, $level) {
        return 'M' . $invoiceId . '-' . $level;
    }
    
    /**
     * Nächste Mahnstufe ermitteln
     */
    public static function getNextLevel($invoiceId) {
        $db = db();
        
        // Aktuelle höchste Mahnstufe
        $current = $db->fetchOne(
            "SELECT MAX(reminder_level) as max_level FROM reminders WHERE invoice_id = ?",
            [$invoiceId]
        );
        
        $nextLevel = ($current['max_level'] ?? 0) + 1;
        
        // Prüfe ob diese Stufe existiert
        $levelConfig = $db->fetchOne(
            "SELECT * FROM reminder_levels WHERE level = ? AND is_active = 1",
            [$nextLevel]
        );
        
        if (!$levelConfig && $nextLevel <= 3) {
            // Standardwerte für fehlende Stufe
            $levelConfig = [
                'level' => $nextLevel,
                'name' => $nextLevel . '. Mahnung',
                'days_after_due' => 14 * $nextLevel,
                'fee' => 5 * $nextLevel,
                'interest_rate' => $nextLevel > 1 ? 5 + ($nextLevel - 2) * 3 : 0
            ];
        }
        
        if (!$levelConfig) {
            // Kein DB-Eintrag (z. B. Stufe > konfiguriert): sichere Defaults mit Gebühr
            $levelConfig = [
                'level' => $nextLevel,
                'name' => $nextLevel . '. Mahnung',
                'days_after_due' => 14 * min($nextLevel, 6),
                'fee' => min(5 * $nextLevel, 25),
                'interest_rate' => $nextLevel > 1 ? 5.0 : 0
            ];
        }
        
        return $levelConfig;
    }
    
    /**
     * Mahnung erstellen
     * @param array $overrides optional: reminder_fee, interest_amount, payment_due_date (Y-m-d), status (draft|sent)
     */
    public static function create($invoiceId, $level = null, $notes = '', array $overrides = []) {
        $db = db();
        
        try {
            $db->beginTransaction();
            
            $invoice = $db->fetchOne(
                "SELECT * FROM invoices WHERE id = ?",
                [$invoiceId]
            );
            
            if (!$invoice) {
                throw new Exception('Rechnung nicht gefunden.');
            }
            if (($invoice['status'] ?? '') === 'cancelled') {
                throw new Exception('Stornierte Rechnungen können nicht gemahnt werden.');
            }
            
            // Automatisch nächste Stufe ermitteln
            if ($level === null) {
                $levelConfig = self::getNextLevel($invoiceId);
                $level = $levelConfig['level'];
            } else {
                $levelConfig = $db->fetchOne(
                    "SELECT * FROM reminder_levels WHERE level = ?",
                    [$level]
                );
            }

            if (!$levelConfig) {
                throw new Exception('Ungültige Mahnstufe.');
            }
            $feeDefault = floatval($levelConfig['fee'] ?? 0);
            $interestRate = floatval($levelConfig['interest_rate'] ?? 0);
            $daysAfter = intval($levelConfig['days_after_due'] ?? 14);
            
            // Prüfe ob Mahnung dieser Stufe bereits existiert
            $existing = $db->fetchOne(
                "SELECT id FROM reminders WHERE invoice_id = ? AND reminder_level = ?",
                [$invoiceId, $level]
            );
            
            if ($existing) {
                throw new Exception('Eine Mahnung dieser Stufe existiert bereits.');
            }
            
            $openAmount = floatval($invoice['total_amount']) - floatval($invoice['paid_amount']);
            
            // Gebühren und Zinsen (überschreibbar wie in Lexware, DATEV & Co.)
            $reminderFee = array_key_exists('reminder_fee', $overrides)
                ? floatval($overrides['reminder_fee'])
                : $feeDefault;

            if (array_key_exists('interest_amount', $overrides) && $overrides['interest_amount'] !== '') {
                $interestAmount = floatval($overrides['interest_amount']);
            } else {
                $daysOverdue = max(0, intval((time() - strtotime($invoice['due_date'])) / 86400));
                $interestAmount = $openAmount * ($interestRate / 100) * ($daysOverdue / 365);
            }
            
            $totalAmount = $openAmount + $reminderFee + $interestAmount;

            $paymentDue = !empty($overrides['payment_due_date'])
                ? $overrides['payment_due_date']
                : date('Y-m-d', strtotime('+' . max(1, $daysAfter) . ' days'));
            
            $reminderData = [
                'invoice_id' => $invoiceId,
                'reminder_number' => self::generateReminderNumber($invoiceId, $level),
                'reminder_level' => $level,
                'reminder_date' => date('Y-m-d'),
                'due_date' => $paymentDue,
                'reminder_fee' => $reminderFee,
                'interest_amount' => $interestAmount,
                'total_amount' => $totalAmount,
                'status' => 'sent',
                'notes' => $notes
            ];
            
            $reminderId = $db->insert('reminders', $reminderData);
            
            // Rechnung aktualisieren
            $db->update('invoices', [
                'reminder_level' => $level,
                'last_reminder_date' => date('Y-m-d')
            ], 'id = ?', [$invoiceId]);
            
            $db->commit();
            
            return ['success' => true, 'reminder_id' => $reminderId];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Mahnung als bezahlt markieren
     */
    public static function markAsPaid($reminderId) {
        $db = db();
        
        $db->update('reminders', ['status' => 'paid'], 'id = ?', [$reminderId]);
        
        return ['success' => true];
    }
    
    /**
     * Mahnung an Inkasso übergeben
     */
    public static function escalateToCollection($reminderId) {
        $db = db();
        
        $db->update('reminders', ['status' => 'escalated'], 'id = ?', [$reminderId]);
        
        return ['success' => true];
    }
    
    /**
     * Überfällige Rechnungen für Mahnung prüfen
     */
    public static function checkInvoicesForReminder() {
        $db = db();
        
        // Rechnungen die gemahnt werden sollten
        $invoices = $db->fetchAll(
            "SELECT i.*, c.company_name, c.email,
                    DATEDIFF(CURDATE(), i.due_date) as days_overdue,
                    COALESCE(MAX(r.reminder_level), 0) as current_level
             FROM invoices i 
             JOIN customers c ON i.customer_id = c.id 
             LEFT JOIN reminders r ON i.id = r.invoice_id
             WHERE i.status IN ('sent', 'partially_paid', 'overdue')
             AND i.due_date < CURDATE()
             GROUP BY i.id
             HAVING days_overdue > (current_level * 14)
             ORDER BY days_overdue DESC"
        );
        
        return $invoices;
    }
    
    /**
     * Mahnungs-Statistik
     */
    public static function getStatistics() {
        $db = db();
        
        $stats = [];
        
        // Anzahl Mahnungen pro Stufe
        $stats['by_level'] = $db->fetchAll(
            "SELECT reminder_level, COUNT(*) as count, SUM(total_amount) as total 
             FROM reminders WHERE status = 'sent' GROUP BY reminder_level"
        );
        
        // Gesamtbeträge
        $stats['total'] = $db->fetchOne(
            "SELECT COUNT(*) as count, SUM(total_amount) as amount FROM reminders WHERE status = 'sent'"
        );
        
        // Inkasso
        $stats['escalated'] = $db->fetchOne(
            "SELECT COUNT(*) as count, SUM(total_amount) as amount FROM reminders WHERE status = 'escalated'"
        );
        
        return $stats;
    }
}

?>