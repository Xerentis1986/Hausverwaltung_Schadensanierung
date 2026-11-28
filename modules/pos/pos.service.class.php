<?php
/**
 * POS Geschäftslogik: Warenkorb, Checkout, Sync, Offline-Queue
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/hellocash_client.class.php';
require_once __DIR__ . '/pos_settings.class.php';
require_once __DIR__ . '/../articles/article.class.php';
require_once __DIR__ . '/../settings/settings.class.php';

class PosService
{
    public static function searchArticles(string $q, int $limit = 80, ?bool $servicesOnly = null): array
    {
        $q = trim($q);
        $params = [];
        $where = 'a.is_active = 1 AND (a.sales_allowed IS NULL OR a.sales_allowed = 1)';
        if ($q !== '') {
            $where .= ' AND (a.name LIKE ? OR a.article_number LIKE ? OR a.barcode LIKE ?)';
            $like = '%' . $q . '%';
            $params = [$like, $like, $like];
        }
        if ($servicesOnly === true && db()->columnExists('articles', 'is_service')) {
            $where .= ' AND COALESCE(a.is_service, 0) = 1';
        } elseif ($servicesOnly === false && db()->columnExists('articles', 'is_service')) {
            $where .= ' AND COALESCE(a.is_service, 0) = 0';
        }
        return db()->fetchAll(
            "SELECT a.id, a.article_number, a.name, a.barcode, a.selling_price, a.tax_rate, a.unit, a.stock_quantity
             FROM articles a
             WHERE {$where}
             ORDER BY a.name ASC
             LIMIT " . max(1, min(100, $limit)),
            $params
        );
    }

    public static function findByBarcode(string $barcode): ?array
    {
        $barcode = trim($barcode);
        if ($barcode === '') {
            return null;
        }
        $row = db()->fetchOne(
            'SELECT id, article_number, name, barcode, selling_price, tax_rate, unit, stock_quantity
             FROM articles WHERE is_active = 1 AND barcode = ? LIMIT 1',
            [$barcode]
        );
        if ($row) {
            return $row;
        }
        return db()->fetchOne(
            'SELECT id, article_number, name, barcode, selling_price, tax_rate, unit, stock_quantity
             FROM articles WHERE is_active = 1 AND article_number = ? LIMIT 1',
            [$barcode]
        ) ?: null;
    }

    public static function checkout(array $cart, string $paymentMethod, float $discountPercent = 0, ?int $customerId = null, float $voucherAmount = 0, string $voucherCode = ''): array
    {
        if (!PosSettings::isConfigured()) {
            return ['success' => false, 'message' => 'HelloCash ist nicht konfiguriert.'];
        }
        if ($cart === []) {
            return ['success' => false, 'message' => 'Warenkorb ist leer.'];
        }

        $items = [];
        $totalGross = 0.0;
        foreach ($cart as $line) {
            $articleId = (int) ($line['article_id'] ?? 0);
            $qty = max(0.001, (float) ($line['quantity'] ?? 1));
            $unitPrice = (float) ($line['unit_price'] ?? 0);
            $name = trim((string) ($line['name'] ?? ''));
            $taxRate = (float) ($line['tax_rate'] ?? 20);

            if ($name === '' && $articleId > 0) {
                $article = Article::getById($articleId);
                if ($article) {
                    $name = (string) $article['name'];
                    if ($unitPrice <= 0) {
                        $unitPrice = (float) $article['selling_price'];
                    }
                    $taxRate = (float) ($article['tax_rate'] ?? 20);
                }
            }
            if ($name === '') {
                continue;
            }

            $lineTotal = round($qty * $unitPrice, 2);
            $totalGross += $lineTotal;

            $item = [
                'item_name' => $name,
                'item_quantity' => $qty,
                'item_gross' => round($unitPrice, 2),
                'item_tax_rate' => $taxRate,
            ];
            $hcId = $articleId > 0 ? PosSettings::getArticleHcId($articleId) : null;
            if ($hcId) {
                $item['item_article_id'] = $hcId;
            }
            if (!empty($line['discount_percent'])) {
                $item['item_discount_percent'] = (float) $line['discount_percent'];
            }
            $items[] = $item;
        }

        if ($items === []) {
            return ['success' => false, 'message' => 'Keine gültigen Positionen im Warenkorb.'];
        }

        $voucherAmount = round(max(0, $voucherAmount), 2);
        if ($voucherAmount > 0) {
            $voucherLabel = 'Gutschein';
            if ($voucherCode !== '') {
                $voucherLabel .= ' ' . $voucherCode;
            }
            $items[] = [
                'item_name' => $voucherLabel,
                'item_quantity' => 1,
                'item_gross' => round(-$voucherAmount, 2),
                'item_tax_rate' => 0,
            ];
            $totalGross = max(0, round($totalGross - $voucherAmount, 2));
        }

        $payload = [
            'cashier_id' => PosSettings::getCashierId(),
            'invoice_testMode' => PosSettings::isTestMode(),
            'invoice_paymentMethod' => $paymentMethod !== '' ? $paymentMethod : 'cash',
            'items' => $items,
        ];
        if ($discountPercent > 0) {
            $payload['invoice_discount_percent'] = $discountPercent;
        }
        if ($customerId) {
            $payload['invoice_user_id'] = $customerId;
        }

        try {
            $client = new HelloCashClient();
            $response = $client->createInvoice($payload);
        } catch (Throwable $e) {
            self::enqueueOffline('checkout', $payload);
            return [
                'success' => false,
                'message' => 'Verbindung fehlgeschlagen – Vorgang in Offline-Warteschlange.',
                'queued' => true,
            ];
        }

        if (!empty($response['error'])) {
            if (self::isOfflineError($response)) {
                self::enqueueOffline('checkout', $payload);
                return [
                    'success' => false,
                    'message' => HelloCashClient::mapError($response) . ' – in Offline-Warteschlange gespeichert.',
                    'queued' => true,
                ];
            }
            return ['success' => false, 'message' => HelloCashClient::mapError($response)];
        }

        $receiptId = self::storeReceipt($response, $cart, $paymentMethod, $customerId, $totalGross, $voucherAmount, $voucherCode);

        foreach ($cart as $line) {
            $aid = (int) ($line['article_id'] ?? 0);
            $qty = (float) ($line['quantity'] ?? 0);
            if ($aid > 0 && $qty > 0) {
                Article::quickBook($aid, -$qty, $_SESSION['user_id'] ?? null, 'POS-Verkauf #' . ($response['invoice_id'] ?? ''));
            }
        }

        return [
            'success' => true,
            'message' => 'Beleg erstellt.',
            'receipt_id' => $receiptId,
            'hellocash_invoice_id' => (int) ($response['invoice_id'] ?? 0),
            'response' => $response,
        ];
    }

    public static function storno(int $receiptId, string $reason = ''): array
    {
        $receipt = db()->fetchOne('SELECT * FROM pos_receipts WHERE id = ?', [$receiptId]);
        if (!$receipt) {
            return ['success' => false, 'message' => 'Beleg nicht gefunden.'];
        }
        $hcId = (int) ($receipt['hellocash_receipt_id'] ?? 0);
        if ($hcId <= 0) {
            return ['success' => false, 'message' => 'Kein HelloCash-Beleg verknüpft.'];
        }

        $client = new HelloCashClient();
        $body = [
            'cancellation_cashier_id' => PosSettings::getCashierId(),
            'cancellation_reason' => $reason !== '' ? $reason : 'Storno',
        ];
        $response = $client->cancelInvoice($hcId, $body);
        if (!empty($response['error'])) {
            return ['success' => false, 'message' => HelloCashClient::mapError($response)];
        }

        db()->update('pos_receipts', [
            'status' => 'cancelled',
            'raw_response' => json_encode($response, JSON_UNESCAPED_UNICODE),
        ], 'id = ?', [$receiptId]);

        return ['success' => true, 'message' => 'Beleg storniert.', 'response' => $response];
    }

    public static function syncArticle(int $articleId): array
    {
        $article = Article::getById($articleId);
        if (!$article) {
            return ['success' => false, 'message' => 'Artikel nicht gefunden.'];
        }

        $body = [
            'article_name' => (string) $article['name'],
            'article_code' => (string) $article['article_number'],
            'article_unit' => (string) ($article['unit'] ?? 'Stk'),
            'article_stock' => (float) ($article['stock_quantity'] ?? 0),
            'article_ean_code' => (string) ($article['barcode'] ?? ''),
            'article_tax_rate' => (float) ($article['tax_rate'] ?? 20),
            'article_gross_selling_price' => number_format((float) ($article['selling_price'] ?? 0), 2, '.', ''),
            'article_net_purchase_price' => (float) ($article['purchase_price'] ?? 0),
        ];
        $hcId = PosSettings::getArticleHcId($articleId);
        if ($hcId) {
            $body['article_id'] = $hcId;
        }

        $client = new HelloCashClient();
        $response = $client->createOrUpdateArticle($body);
        self::logSync('article', $articleId, 'to_hellocash', empty($response['error']) ? 'ok' : 'error', $body, $response);

        if (!empty($response['error'])) {
            return ['success' => false, 'message' => HelloCashClient::mapError($response)];
        }

        $newHcId = (int) ($response['article_id'] ?? $response['id'] ?? $hcId ?? 0);
        if ($newHcId > 0) {
            PosSettings::setArticleHcId($articleId, $newHcId);
        }

        return ['success' => true, 'message' => 'Artikel synchronisiert.', 'hellocash_id' => $newHcId];
    }

    public static function syncAllArticles(int $limit = 200): array
    {
        $rows = db()->fetchAll(
            'SELECT id FROM articles WHERE is_active = 1 ORDER BY id ASC LIMIT ' . max(1, min(500, $limit))
        );
        $ok = 0;
        $fail = 0;
        foreach ($rows as $row) {
            $r = self::syncArticle((int) $row['id']);
            if ($r['success']) {
                $ok++;
            } else {
                $fail++;
            }
        }
        return ['success' => true, 'message' => "Sync abgeschlossen: {$ok} OK, {$fail} Fehler.", 'ok' => $ok, 'fail' => $fail];
    }

    public static function pullRecentInvoices(int $days = 7): array
    {
        $client = new HelloCashClient();
        $from = date('Y-m-d', strtotime('-' . max(1, $days) . ' days'));
        $response = $client->getInvoices(['dateFrom' => $from, 'limit' => 100, 'showDetails' => true]);
        if (!empty($response['error'])) {
            return ['success' => false, 'message' => HelloCashClient::mapError($response)];
        }
        $imported = 0;
        foreach ($response['invoices'] ?? [] as $inv) {
            $hcId = (int) ($inv['invoice_id'] ?? $inv['id'] ?? 0);
            if ($hcId <= 0) {
                continue;
            }
            $exists = db()->fetchOne('SELECT id FROM pos_receipts WHERE hellocash_receipt_id = ?', [(string) $hcId]);
            if ($exists) {
                continue;
            }
            db()->insert('pos_receipts', [
                'hellocash_receipt_id' => (string) $hcId,
                'receipt_number' => (string) ($inv['invoice_number'] ?? $inv['number'] ?? $hcId),
                'receipt_type' => 'import',
                'total_gross' => (float) ($inv['invoice_gross'] ?? $inv['total'] ?? 0),
                'payment_method' => (string) ($inv['invoice_paymentMethod'] ?? ''),
                'status' => 'imported',
                'test_mode' => !empty($inv['invoice_testMode']) ? 1 : 0,
                'raw_response' => json_encode($inv, JSON_UNESCAPED_UNICODE),
            ]);
            $imported++;
        }
        self::logSync('invoice', null, 'from_hellocash', 'ok', ['dateFrom' => $from], ['imported' => $imported]);
        return ['success' => true, 'message' => "{$imported} Belege importiert.", 'imported' => $imported];
    }

    public static function processOfflineQueue(int $max = 10): array
    {
        if (!db()->tableExists('pos_offline_queue')) {
            return ['success' => true, 'processed' => 0];
        }
        $rows = db()->fetchAll(
            "SELECT * FROM pos_offline_queue WHERE status = 'pending' ORDER BY id ASC LIMIT " . max(1, min(50, $max))
        );
        $client = new HelloCashClient();
        $processed = 0;
        foreach ($rows as $row) {
            $payload = json_decode($row['payload'] ?? '{}', true);
            if (!is_array($payload)) {
                db()->update('pos_offline_queue', ['status' => 'failed', 'last_error' => 'Ungültiges JSON'], 'id = ?', [$row['id']]);
                continue;
            }
            $response = $client->createInvoice($payload);
            if (!empty($response['error'])) {
                db()->update('pos_offline_queue', [
                    'attempts' => (int) $row['attempts'] + 1,
                    'last_error' => HelloCashClient::mapError($response),
                ], 'id = ?', [$row['id']]);
                continue;
            }
            self::storeReceipt($response, [], (string) ($payload['invoice_paymentMethod'] ?? 'cash'), null, 0);
            db()->update('pos_offline_queue', [
                'status' => 'done',
                'processed_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$row['id']]);
            $processed++;
        }
        return ['success' => true, 'processed' => $processed];
    }

    public static function getOpenSession(): ?array
    {
        if (!db()->tableExists('pos_cash_sessions')) {
            return null;
        }
        return db()->fetchOne("SELECT * FROM pos_cash_sessions WHERE status = 'open' ORDER BY id DESC LIMIT 1") ?: null;
    }

    public static function openSession(float $openingBalance = 0): array
    {
        if (self::getOpenSession()) {
            return ['success' => false, 'message' => 'Es ist bereits eine Kassensitzung offen.'];
        }
        $id = db()->insert('pos_cash_sessions', [
            'user_id' => $_SESSION['user_id'] ?? null,
            'opened_at' => date('Y-m-d H:i:s'),
            'opening_balance' => $openingBalance,
            'status' => 'open',
        ]);
        return ['success' => true, 'session_id' => (int) $id];
    }

    public static function closeSession(?float $closingBalance = null, string $notes = ''): array
    {
        $session = self::getOpenSession();
        if (!$session) {
            return ['success' => false, 'message' => 'Keine offene Kassensitzung.'];
        }
        db()->update('pos_cash_sessions', [
            'closed_at' => date('Y-m-d H:i:s'),
            'closing_balance' => $closingBalance,
            'status' => 'closed',
            'notes' => $notes,
        ], 'id = ?', [$session['id']]);
        return ['success' => true, 'message' => 'Kassensitzung abgeschlossen.'];
    }

    public static function getDaySummary(?string $date = null): array
    {
        $date = $date ?: date('Y-m-d');
        $from = $date . ' 00:00:00';
        $to = $date . ' 23:59:59';
        $rows = db()->fetchAll(
            "SELECT * FROM pos_receipts WHERE created_at BETWEEN ? AND ? AND status != 'cancelled' ORDER BY created_at DESC",
            [$from, $to]
        );
        $total = 0.0;
        foreach ($rows as $r) {
            $total += (float) $r['total_gross'];
        }
        return ['date' => $date, 'receipts' => $rows, 'total_gross' => $total, 'count' => count($rows)];
    }

    public static function searchCustomers(string $q, int $limit = 20): array
    {
        $q = trim($q);
        if ($q === '' || !db()->tableExists('customers')) {
            return [];
        }
        $like = '%' . $q . '%';
        return db()->fetchAll(
            "SELECT id,
                    COALESCE(NULLIF(TRIM(company_name), ''), CONCAT(TRIM(first_name), ' ', TRIM(last_name))) AS label
             FROM customers
             WHERE (company_name LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR customer_number LIKE ?)
             ORDER BY label ASC
             LIMIT " . max(1, min(50, $limit)),
            [$like, $like, $like, $like]
        );
    }

    public static function listHelloCashEmployees(): array
    {
        if (!PosSettings::getApiToken()) {
            return [];
        }
        $client = new HelloCashClient();
        $res = $client->getEmployees();
        if (!empty($res['error'])) {
            return [];
        }
        if (isset($res['employees']) && is_array($res['employees'])) {
            return $res['employees'];
        }
        if (isset($res[0])) {
            return $res;
        }
        return is_array($res) ? $res : [];
    }

    private static function isOfflineError(array $response): bool
    {
        $msg = strtolower((string) ($response['error'] ?? ''));
        return str_contains($msg, 'netzwerk')
            || str_contains($msg, 'timeout')
            || str_contains($msg, 'connection')
            || str_contains($msg, 'rate');
    }

    private static function storeReceipt(array $response, array $cart, string $paymentMethod, ?int $customerId, float $totalGross, float $voucherAmount = 0, string $voucherCode = ''): int
    {
        $hcId = (int) ($response['invoice_id'] ?? 0);
        $receiptId = db()->insert('pos_receipts', [
            'hellocash_receipt_id' => $hcId > 0 ? (string) $hcId : null,
            'receipt_number' => (string) ($response['invoice_number'] ?? $response['number'] ?? $hcId),
            'receipt_type' => 'sale',
            'total_gross' => $totalGross > 0 ? $totalGross : (float) ($response['invoice_gross'] ?? 0),
            'payment_method' => $paymentMethod,
            'customer_id' => $customerId,
            'user_id' => $_SESSION['user_id'] ?? null,
            'status' => 'completed',
            'test_mode' => PosSettings::isTestMode() ? 1 : 0,
            'raw_response' => json_encode($response, JSON_UNESCAPED_UNICODE),
        ]);

        foreach ($cart as $line) {
            db()->insert('pos_receipt_items', [
                'receipt_id' => $receiptId,
                'article_id' => !empty($line['article_id']) ? (int) $line['article_id'] : null,
                'description' => (string) ($line['name'] ?? ''),
                'quantity' => (float) ($line['quantity'] ?? 1),
                'unit_price' => (float) ($line['unit_price'] ?? 0),
                'tax_rate' => (float) ($line['tax_rate'] ?? 20),
                'line_total' => round((float) ($line['quantity'] ?? 1) * (float) ($line['unit_price'] ?? 0), 2),
            ]);
        }

        if ($voucherAmount > 0) {
            db()->insert('pos_receipt_items', [
                'receipt_id' => $receiptId,
                'article_id' => null,
                'description' => 'Gutschein' . ($voucherCode !== '' ? ' ' . $voucherCode : ''),
                'quantity' => 1,
                'unit_price' => round(-$voucherAmount, 2),
                'tax_rate' => 0,
                'line_total' => round(-$voucherAmount, 2),
            ]);
        }

        return (int) $receiptId;
    }

    private static function enqueueOffline(string $actionType, array $payload): void
    {
        if (!db()->tableExists('pos_offline_queue')) {
            return;
        }
        db()->insert('pos_offline_queue', [
            'action_type' => $actionType,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'status' => 'pending',
        ]);
    }

    private static function logSync(string $entity, ?int $entityId, string $direction, string $status, $payload, $response): void
    {
        if (!db()->tableExists('pos_sync_log')) {
            return;
        }
        db()->insert('pos_sync_log', [
            'entity_type' => $entity,
            'entity_id' => $entityId,
            'direction' => $direction,
            'status' => $status,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'response' => json_encode($response, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /**
     * Kassabuch-Daten aus lokalen POS-Belegen (HelloCash hat kein /cashbook-API).
     *
     * @return array{success:bool,message?:string,entries:array<int,array<string,mixed>>,saldo:array<string,float>,hint?:string,source?:string}
     */
    public static function getHelloCashCashBook(?string $dateFrom = null, ?string $dateTo = null): array
    {
        if (!PosSettings::isConfigured()) {
            return ['success' => false, 'message' => 'HelloCash ist nicht konfiguriert.', 'entries' => [], 'saldo' => []];
        }

        $dateFrom = $dateFrom ?: date('Y-m-01');
        $dateTo = $dateTo ?: date('Y-m-d');
        $from = $dateFrom . ' 00:00:00';
        $to = $dateTo . ' 23:59:59';

        if (!db()->tableExists('pos_receipts')) {
            return [
                'success' => true,
                'source' => 'pos_receipts',
                'entries' => [],
                'saldo' => ['income' => 0, 'cancelled' => 0, 'net' => 0],
                'hint' => 'HelloCash stellt kein Kassabuch über die API bereit. Belege erscheinen hier nach Kassenschluss.',
            ];
        }

        $receipts = db()->fetchAll(
            "SELECT * FROM pos_receipts WHERE created_at BETWEEN ? AND ? ORDER BY created_at ASC, id ASC",
            [$from, $to]
        );

        $entries = [];
        $totalIncome = 0.0;
        $totalCancelled = 0.0;
        foreach ($receipts as $r) {
            $amount = (float) ($r['total_gross'] ?? 0);
            $cancelled = ($r['status'] ?? '') === 'cancelled';
            $label = trim((string) ($r['receipt_number'] ?? $r['hellocash_receipt_id'] ?? 'Beleg'));
            $payment = trim((string) ($r['payment_method'] ?? ''));
            $text = 'Beleg ' . $label;
            if ($payment !== '') {
                $text .= ' · ' . $payment;
            }
            if ($cancelled) {
                $text .= ' (Storno)';
            }
            if (!empty($r['test_mode'])) {
                $text .= ' [Test]';
            }

            $signedAmount = $cancelled ? -abs($amount) : $amount;
            $entries[] = [
                'date' => $r['created_at'],
                'text' => $text,
                'amount' => $signedAmount,
                'status' => (string) ($r['status'] ?? ''),
                'receipt_id' => (int) ($r['id'] ?? 0),
                'hellocash_id' => (string) ($r['hellocash_receipt_id'] ?? ''),
            ];

            if ($cancelled) {
                $totalCancelled += abs($amount);
            } else {
                $totalIncome += $amount;
            }
        }

        return [
            'success' => true,
            'source' => 'pos_receipts',
            'entries' => $entries,
            'saldo' => [
                'income' => round($totalIncome, 2),
                'cancelled' => round($totalCancelled, 2),
                'net' => round($totalIncome - $totalCancelled, 2),
            ],
            'hint' => 'HelloCash bietet keinen Kassabuch-API-Endpunkt. Angezeigt werden Kassenbelege aus MasterDesk (HelloCash-Sync).',
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public static function getPosReports(string $dateFrom, string $dateTo): array
    {
        $from = $dateFrom . ' 00:00:00';
        $to = $dateTo . ' 23:59:59';
        $receipts = db()->fetchAll(
            "SELECT * FROM pos_receipts WHERE created_at BETWEEN ? AND ? AND status != 'cancelled' ORDER BY created_at ASC",
            [$from, $to]
        );
        $totalGross = 0.0;
        $byPayment = [];
        $byDay = [];
        foreach ($receipts as $r) {
            $amount = (float) $r['total_gross'];
            $totalGross += $amount;
            $pay = (string) ($r['payment_method'] ?? 'unbekannt');
            $byPayment[$pay] = ($byPayment[$pay] ?? 0) + $amount;
            $day = date('Y-m-d', strtotime($r['created_at']));
            if (!isset($byDay[$day])) {
                $byDay[$day] = ['count' => 0, 'total' => 0.0];
            }
            $byDay[$day]['count']++;
            $byDay[$day]['total'] += $amount;
        }

        $topArticles = [];
        if (db()->tableExists('pos_receipt_items')) {
            $topArticles = db()->fetchAll(
                "SELECT ri.description AS name, SUM(ri.quantity) AS qty, SUM(ri.line_total) AS total
                 FROM pos_receipt_items ri
                 INNER JOIN pos_receipts r ON r.id = ri.receipt_id
                 WHERE r.created_at BETWEEN ? AND ? AND r.status != 'cancelled'
                 GROUP BY ri.description
                 ORDER BY total DESC
                 LIMIT 15",
                [$from, $to]
            );
        }

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'receipt_count' => count($receipts),
            'total_gross' => round($totalGross, 2),
            'by_payment' => $byPayment,
            'by_day' => $byDay,
            'top_articles' => $topArticles,
        ];
    }

    public static function getArticleHelloCashMap(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $stored = PosSettings::getArticleMap();
        $map = [];
        foreach ($articleIds as $articleId) {
            $articleId = (int) $articleId;
            if ($articleId > 0 && isset($stored[(string) $articleId])) {
                $map[$articleId] = (string) $stored[(string) $articleId];
            }
        }
        return $map;
    }
}
