<?php
/**
 * POS-Gutscheine
 */

require_once __DIR__ . '/../../db/database.php';

class PosVoucher
{
    public static function ensureTable(): void
    {
        if (db()->tableExists('pos_vouchers')) {
            return;
        }
        db()->query("CREATE TABLE IF NOT EXISTS pos_vouchers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL,
            title VARCHAR(120) NULL,
            initial_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            balance DECIMAL(12,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            customer_id INT NULL,
            expires_at DATE NULL,
            notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            redeemed_at DATETIME NULL,
            UNIQUE KEY uq_pos_voucher_code (code),
            INDEX idx_pos_voucher_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function getAll(string $search = '', int $limit = 100): array
    {
        self::ensureTable();
        $sql = "SELECT v.*,
                       COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(TRIM(c.first_name), ' ', TRIM(c.last_name))) AS customer_label
                FROM pos_vouchers v
                LEFT JOIN customers c ON c.id = v.customer_id
                WHERE 1=1";
        $params = [];
        if ($search !== '') {
            $sql .= " AND (v.code LIKE ? OR v.title LIKE ? OR v.notes LIKE ?)";
            $like = '%' . $search . '%';
            $params = [$like, $like, $like];
        }
        $sql .= ' ORDER BY v.created_at DESC LIMIT ' . max(1, min(500, $limit));
        return db()->fetchAll($sql, $params);
    }

    public static function findByCode(string $code): ?array
    {
        self::ensureTable();
        $code = strtoupper(trim($code));
        if ($code === '') {
            return null;
        }
        return db()->fetchOne('SELECT * FROM pos_vouchers WHERE code = ? LIMIT 1', [$code]) ?: null;
    }

    /**
     * @param array<string,mixed> $data
     * @return array{success:bool,message:string,id?:int}
     */
    public static function create(array $data): array
    {
        self::ensureTable();
        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        if ($code === '') {
            $code = self::generateCode();
        }
        if (self::findByCode($code)) {
            return ['success' => false, 'message' => 'Gutscheincode existiert bereits.'];
        }
        $amount = round(max(0.01, (float) ($data['initial_amount'] ?? $data['amount'] ?? 0)), 2);
        $expires = trim((string) ($data['expires_at'] ?? ''));
        $id = db()->insert('pos_vouchers', [
            'code' => $code,
            'title' => trim((string) ($data['title'] ?? '')) ?: null,
            'initial_amount' => $amount,
            'balance' => $amount,
            'status' => 'active',
            'customer_id' => !empty($data['customer_id']) ? (int) $data['customer_id'] : null,
            'expires_at' => $expires !== '' ? $expires : null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'created_by' => $_SESSION['user_id'] ?? null,
        ]);
        return ['success' => true, 'message' => 'Gutschein angelegt.', 'id' => (int) $id];
    }

    /**
     * @return array{success:bool,message:string,amount?:float,balance_left?:float,partial?:bool,remaining_due?:float}
     */
    public static function redeem(string $code, float $amount): array
    {
        self::ensureTable();
        $voucher = self::findByCode($code);
        if (!$voucher) {
            return ['success' => false, 'message' => 'Gutschein nicht gefunden.'];
        }
        if (($voucher['status'] ?? '') !== 'active') {
            return ['success' => false, 'message' => 'Gutschein ist nicht aktiv.'];
        }
        if (!empty($voucher['expires_at']) && strtotime((string) $voucher['expires_at']) < strtotime('today')) {
            db()->update('pos_vouchers', ['status' => 'expired'], 'id = ?', [(int) $voucher['id']]);
            return ['success' => false, 'message' => 'Gutschein ist abgelaufen.'];
        }

        $requested = round(max(0.01, $amount), 2);
        $balance = round((float) $voucher['balance'], 2);
        if ($balance <= 0) {
            return ['success' => false, 'message' => 'Kein Gutscheinguthaben mehr vorhanden.'];
        }

        // Teilweise Einlösung: verfügbares Guthaben nutzen, Rest zahlt der Kunde bar/karte
        $redeemAmount = min($requested, $balance);
        $newBalance = round($balance - $redeemAmount, 2);
        $update = ['balance' => $newBalance];
        if ($newBalance <= 0) {
            $update['status'] = 'redeemed';
            $update['redeemed_at'] = date('Y-m-d H:i:s');
        }
        db()->update('pos_vouchers', $update, 'id = ?', [(int) $voucher['id']]);

        $remainingDue = round(max(0, $requested - $redeemAmount), 2);
        $partial = $remainingDue > 0.001;
        $message = number_format($redeemAmount, 2, ',', '.') . ' € vom Gutschein verrechnet.';
        if ($partial) {
            $message .= ' Restbetrag ' . number_format($remainingDue, 2, ',', '.') . ' € bitte bar oder per Karte bezahlen.';
        }

        return [
            'success' => true,
            'message' => $message,
            'amount' => $redeemAmount,
            'balance_left' => $newBalance,
            'partial' => $partial,
            'remaining_due' => $remainingDue,
        ];
    }

    public static function cancel(int $id): array
    {
        self::ensureTable();
        db()->update('pos_vouchers', ['status' => 'cancelled'], 'id = ?', [$id]);
        return ['success' => true, 'message' => 'Gutschein storniert.'];
    }

    private static function generateCode(): string
    {
        do {
            $code = 'GS-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        } while (self::findByCode($code));
        return $code;
    }
}
