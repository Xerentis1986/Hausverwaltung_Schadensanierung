<?php
/**
 * Kassabuch-Logik (ordnungsgemaesse Erfassung, Salden, Storno)
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';

class Cashbook {
    public static function isAvailable() {
        try {
            $exists = db()->fetchOne("SHOW TABLES LIKE 'cashbook'");
            return !empty($exists);
        } catch (Exception $e) {
            return false;
        }
    }

    public static function addEntry(array $data) {
        if (!self::isAvailable()) {
            throw new Exception('Kassabuch-Tabelle ist nicht verfuegbar.');
        }

        $date = $data['date'] ?? date('Y-m-d');
        $type = $data['type'] ?? '';
        $amount = round(floatval($data['amount'] ?? 0), 2);
        $description = trim((string)($data['description'] ?? ''));
        $receiptNumber = trim((string)($data['receipt_number'] ?? ''));

        if (!in_array($type, ['income', 'expense'], true)) {
            throw new Exception('Ungueltiger Buchungstyp.');
        }
        if ($amount <= 0) {
            throw new Exception('Betrag muss groesser als 0 sein.');
        }
        if ($description === '') {
            throw new Exception('Beschreibung ist erforderlich.');
        }
        if ($receiptNumber === '') {
            throw new Exception('Belegnummer ist erforderlich.');
        }

        $taxRate = round(floatval($data['tax_rate'] ?? 0), 2);
        $taxAmount = round(floatval($data['tax_amount'] ?? 0), 2);
        $userId = !empty($data['user_id']) ? intval($data['user_id']) : null;

        $lastEntry = db()->fetchOne(
            "SELECT closing_balance FROM cashbook WHERE date <= ? ORDER BY date DESC, id DESC LIMIT 1",
            [$date]
        );
        $openingBalance = round(floatval($lastEntry['closing_balance'] ?? 0), 2);
        $closingBalance = $type === 'income'
            ? ($openingBalance + $amount)
            : ($openingBalance - $amount);

        if ($type === 'expense' && $closingBalance < 0) {
            throw new Exception('Kassenbestand wuerde negativ werden. Bitte pruefen Sie Betrag/Datum.');
        }

        $bookingNumber = self::generateBookingNumber($date);
        $entry = [
            'booking_number' => $bookingNumber,
            'date' => $date,
            'receipt_number' => $receiptNumber,
            'description' => $description,
            'type' => $type,
            'amount' => $amount,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'opening_balance' => $openingBalance,
            'closing_balance' => $closingBalance,
            'category' => $data['category'] ?? null,
            'user_id' => $userId,
            'notes' => $data['notes'] ?? null,
            'reference_type' => $data['reference_type'] ?? null,
            'reference_id' => !empty($data['reference_id']) ? intval($data['reference_id']) : null,
            'is_system_generated' => !empty($data['is_system_generated']) ? 1 : 0,
            'is_storno' => !empty($data['is_storno']) ? 1 : 0,
            'storno_of_id' => !empty($data['storno_of_id']) ? intval($data['storno_of_id']) : null,
            'storno_reason' => $data['storno_reason'] ?? null
        ];

        $id = db()->insert('cashbook', $entry);
        self::recalculateBalances();
        return $id;
    }

    public static function recalculateBalances() {
        if (!self::isAvailable()) {
            return;
        }

        $entries = db()->fetchAll("SELECT id, type, amount FROM cashbook ORDER BY date ASC, id ASC");
        $runningBalance = 0.0;

        foreach ($entries as $entry) {
            $opening = $runningBalance;
            if (($entry['type'] ?? '') === 'income') {
                $runningBalance += round(floatval($entry['amount'] ?? 0), 2);
            } else {
                $runningBalance -= round(floatval($entry['amount'] ?? 0), 2);
            }

            db()->update('cashbook', [
                'opening_balance' => $opening,
                'closing_balance' => $runningBalance
            ], 'id = ?', [$entry['id']]);
        }
    }

    public static function stornoEntry($entryId, $reason = 'Korrekturbuchung', $userId = null) {
        if (!self::isAvailable()) {
            throw new Exception('Kassabuch-Tabelle ist nicht verfuegbar.');
        }

        $entry = db()->fetchOne("SELECT * FROM cashbook WHERE id = ?", [$entryId]);
        if (!$entry) {
            throw new Exception('Kassabuch-Eintrag nicht gefunden.');
        }
        if (intval($entry['is_storno'] ?? 0) === 1) {
            throw new Exception('Storno-Eintraege koennen nicht erneut storniert werden.');
        }

        $already = db()->fetchOne("SELECT id FROM cashbook WHERE storno_of_id = ? LIMIT 1", [$entryId]);
        if ($already) {
            throw new Exception('Dieser Eintrag wurde bereits storniert.');
        }

        $inverseType = ($entry['type'] ?? '') === 'income' ? 'expense' : 'income';
        $stornoDescription = 'Storno zu ' . ($entry['booking_number'] ?? ('#' . $entry['id'])) . ' - ' . ($entry['description'] ?? '');

        self::addEntry([
            'date' => date('Y-m-d'),
            'receipt_number' => 'STORNO-' . ($entry['receipt_number'] ?? $entry['id']),
            'description' => $stornoDescription,
            'type' => $inverseType,
            'amount' => floatval($entry['amount'] ?? 0),
            'tax_rate' => floatval($entry['tax_rate'] ?? 0),
            'tax_amount' => floatval($entry['tax_amount'] ?? 0) * -1,
            'category' => $entry['category'] ?? null,
            'user_id' => $userId,
            'notes' => $entry['notes'] ?? null,
            'reference_type' => $entry['reference_type'] ?? 'storno',
            'reference_id' => $entry['reference_id'] ?? null,
            'is_system_generated' => 1,
            'is_storno' => 1,
            'storno_of_id' => intval($entryId),
            'storno_reason' => $reason
        ]);
    }

    public static function getActiveEntryByReference($referenceType, $referenceId) {
        if (!self::isAvailable()) {
            return null;
        }

        $sql = "SELECT c.*
                FROM cashbook c
                LEFT JOIN cashbook s ON s.storno_of_id = c.id
                WHERE c.reference_type = ? AND c.reference_id = ? AND c.is_storno = 0 AND s.id IS NULL
                ORDER BY c.id DESC
                LIMIT 1";
        return db()->fetchOne($sql, [$referenceType, intval($referenceId)]);
    }

    private static function generateBookingNumber($date) {
        $year = date('Y', strtotime($date));
        $prefix = 'KB-' . $year . '-';
        $last = db()->fetchOne(
            "SELECT booking_number FROM cashbook WHERE booking_number LIKE ? ORDER BY id DESC LIMIT 1",
            [$prefix . '%']
        );
        $next = 1;
        if (!empty($last['booking_number']) && preg_match('/(\d+)$/', (string)$last['booking_number'], $m)) {
            $next = intval($m[1]) + 1;
        }
        return $prefix . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
    }
}

