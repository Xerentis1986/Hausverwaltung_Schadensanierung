<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../../includes/ModuleRollout.php';
require_once __DIR__ . '/../field_app/field_app.class.php';

/**
 * REST-Handler für native ERP-Module (List/Get/Save/Items/PDF/Lookups).
 */
class MobileErpApi {

    private static array $pdfTypes = [
        'offers' => 'offer', 'orders' => 'order', 'invoices' => 'invoice',
        'delivery_notes' => 'delivery_note', 'reminders' => 'reminder',
        'credit_notes' => 'credit_note', 'purchase_orders' => 'purchase_order',
    ];

    private static array $itemGetters = [
        'offers' => ['Offer', __DIR__ . '/../offers/offer.class.php', 'getItems'],
        'orders' => ['Order', __DIR__ . '/../orders/order.class.php', 'getItems'],
        'invoices' => ['Invoice', __DIR__ . '/../invoices/invoice.class.php', 'getItems'],
        'delivery_notes' => ['DeliveryNote', __DIR__ . '/../delivery_notes/delivery_note.class.php', 'getItems'],
        'purchase_orders' => ['PurchaseOrder', __DIR__ . '/../purchase_orders/purchase_order.class.php', 'getItems'],
    ];

    public static function handle(string $entity, string $verb, int $userId, string $role, array $params): array {
        $entity = strtolower(trim($entity));
        $verb = strtolower(trim($verb));

        if ($entity === 'lookups') {
            return self::lookups($params);
        }
        if ($entity === 'users') {
            self::requireAdmin($role);
            return self::users($verb, $params);
        }
        if ($entity === 'settings') {
            self::requireAdmin($role);
            return self::settingsData($verb, $params);
        }

        $perm = self::permFor($entity);
        $rolloutUser = ['id' => $userId];
        if (class_exists('Auth') && method_exists('Auth', 'getUser')) {
            $loaded = Auth::getUser($userId);
            if (is_array($loaded)) {
                $rolloutUser = $loaded;
            }
        }
        if ($perm && !ModuleRollout::canAccess($perm, $rolloutUser)) {
            throw new Exception('Kein Zugriff auf Modul: ' . $entity);
        }
        if ($perm && !Settings::isModuleEnabledForRole($perm, $role)) {
            throw new Exception('Kein Zugriff auf Modul: ' . $entity);
        }

        return match ($entity) {
            'dashboard' => self::dashboard($role),
            'customers' => self::customers($verb, $params),
            'offers' => self::documents('Offer', __DIR__ . '/../offers/offer.class.php', 'offers', $verb, $params, $userId),
            'orders' => self::documents('Order', __DIR__ . '/../orders/order.class.php', 'orders', $verb, $params, $userId),
            'invoices' => self::documents('Invoice', __DIR__ . '/../invoices/invoice.class.php', 'invoices', $verb, $params, $userId),
            'delivery_notes' => self::documents('DeliveryNote', __DIR__ . '/../delivery_notes/delivery_note.class.php', 'delivery_notes', $verb, $params, $userId),
            'issue_slips' => self::issueSlips($verb, $params),
            'projects' => self::projects($verb, $params),
            'expenses' => self::expenses($verb, $params, $userId),
            'articles' => self::articles($verb, $params),
            'suppliers' => self::suppliers($verb, $params),
            'purchase_orders' => self::documents('PurchaseOrder', __DIR__ . '/../purchase_orders/purchase_order.class.php', 'purchase_orders', $verb, $params, $userId),
            'reminders' => self::reminders($verb, $params),
            'payments' => self::payments($verb, $params, $userId),
            'cashbook' => self::cashbook($verb, $params, $userId),
            'maintenance' => self::maintenance($verb, $params, $userId, $role),
            'crm_tasks' => self::crmTasks($verb, $params, $userId),
            'crm_suite' => self::crmSuite($verb, $params, $userId),
            'reports' => self::reports($verb, $params),
            'warehouse_worker' => self::warehouse($verb, $params, $userId),
            'controlling' => self::controlling($verb, $params),
            'credit_notes' => self::creditNotes($verb, $params),
            'trash' => self::trash($verb, $params, $role),
            default => throw new Exception('Unbekanntes Modul: ' . $entity),
        };
    }

    private static function permFor(string $entity): ?string {
        $map = [
            'dashboard' => 'dashboard', 'customers' => 'customers', 'offers' => 'offers',
            'orders' => 'orders', 'invoices' => 'invoices', 'delivery_notes' => 'delivery_notes',
            'issue_slips' => 'issue_slips', 'projects' => 'projects', 'expenses' => 'expenses',
            'articles' => 'articles', 'suppliers' => 'suppliers', 'purchase_orders' => 'purchase_orders',
            'reminders' => 'reminders', 'payments' => 'payments', 'cashbook' => 'cashbook',
            'maintenance' => 'maintenance', 'crm_tasks' => 'crm_tasks', 'crm_suite' => 'dashboard',
            'reports' => 'reports', 'warehouse_worker' => 'warehouse_worker', 'controlling' => 'controlling',
            'credit_notes' => 'invoices',
        ];
        return $map[$entity] ?? null;
    }

    private static function requireAdmin(string $role): void {
        if (!in_array($role, ['admin', 'manager'], true)) {
            throw new Exception('Admin-Rechte erforderlich.');
        }
    }

    private static function pageParams(array $params, ?string $entity = null): array {
        $page = max(1, (int) ($params['page'] ?? 1));
        $defaultLimit = match ($entity) {
            'articles' => 200,
            'customers' => 100,
            default => 25,
        };
        $maxLimit = match ($entity) {
            'articles' => 500,
            default => 100,
        };
        $limit = max(1, min($maxLimit, (int) ($params['limit'] ?? $defaultLimit)));
        return [$page, $limit, ($page - 1) * $limit];
    }

    private static function meta(int $page, int $limit, int $total): array {
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'server_time' => date('c')];
    }

    private static function filters(array $params): array {
        $f = [
            'status' => (string) ($params['status'] ?? ''),
            'search' => (string) ($params['search'] ?? $params['q'] ?? ''),
            'customer_id' => (string) ($params['customer_id'] ?? ''),
            'project_id' => (string) ($params['project_id'] ?? ''),
        ];
        return array_filter($f, static fn($v) => $v !== '');
    }

    private static function listResult(array $items, int $page, int $limit, ?int $total = null): array {
        return ['items' => $items, 'meta' => self::meta($page, $limit, $total ?? count($items))];
    }

    private static function normalizeArticleRow(array $row): array {
        $vk = (float) ($row['selling_price'] ?? 0);
        $row['sale_price'] = $vk;
        if (!isset($row['effective_price']) || (float) $row['effective_price'] <= 0) {
            $row['effective_price'] = round($vk, 4);
        }
        return $row;
    }

    private static function searchArticles(array $params): array {
        require_once __DIR__ . '/../articles/article_pricing.class.php';
        $q = trim((string) ($params['q'] ?? ''));
        $customerId = (int) ($params['customer_id'] ?? 0);
        $limit = max(1, min(100, (int) ($params['limit'] ?? 50)));
        $filters = ['is_active' => 1];
        if ($q !== '') {
            $filters['search'] = $q;
        }
        $rows = Article::getAll($filters, $limit, 0);
        $items = array_map([self::class, 'normalizeArticleRow'], $rows);
        if ($customerId > 0) {
            ArticlePricing::ensureSchema();
            $items = ArticlePricing::applyCustomerPrices($items, $customerId);
        }
        return ['items' => $items];
    }

    private static function parseItems(array $params): array {
        $raw = $params['items'] ?? [];
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        }
        return is_array($raw) ? $raw : [];
    }

    private static function extractId(array $result, int $fallbackId = 0): int {
        foreach (['id', 'offer_id', 'order_id', 'invoice_id', 'delivery_note_id', 'reminder_id', 'customer_id', 'expense_id'] as $key) {
            if (!empty($result[$key])) {
                return (int) $result[$key];
            }
        }
        return $fallbackId;
    }

    private static function defaultItem(array $params): array {
        if (!empty(self::parseItems($params))) {
            return self::normalizeItems($params);
        }
        $desc = trim((string) ($params['item_description'] ?? $params['description'] ?? 'Position'));
        $qty = (float) ($params['item_quantity'] ?? 1);
        $price = (float) ($params['item_unit_price'] ?? $params['total_amount'] ?? 0);
        return [[
            'description' => $desc, 'quantity' => $qty, 'unit' => 'Stk',
            'unit_price' => $price, 'item_type' => 'normal', 'position' => 1,
            'discount_percent' => 0, 'discount_amount' => 0, 'total_price' => $qty * $price,
        ]];
    }

    private static function normalizeItems(array $params): array {
        $raw = self::parseItems($params);
        if (empty($raw)) {
            return self::defaultItem($params);
        }
        $out = [];
        $pos = 1;
        foreach ($raw as $item) {
            if (!is_array($item)) continue;
            $desc = trim((string) ($item['description'] ?? ''));
            if ($desc === '') continue;
            $type = strtolower((string) ($item['item_type'] ?? 'normal'));
            if (in_array($type, ['optional', 'alternative', 'text'], true)) $type = 'normal';
            if (!in_array($type, ['normal', 'info', 'title', 'subtitle', 'group', 'header'], true)) {
                $type = 'normal';
            }
            $qty = (float) ($item['quantity'] ?? 1);
            $price = (float) ($item['unit_price'] ?? 0);
            $discP = (float) ($item['discount_percent'] ?? 0);
            $discA = (float) ($item['discount_amount'] ?? 0);
            $subtotal = $qty * $price;
            $total = array_key_exists('total_price', $item)
                ? (float) $item['total_price']
                : max(0, $subtotal - ($subtotal * $discP / 100) - $discA);
            if ($type !== 'normal') {
                $qty = 0;
                $price = 0;
                $total = 0;
                $discP = 0;
                $discA = 0;
            }
            $out[] = [
                'position' => $pos++,
                'item_type' => $type,
                'outline_position' => isset($item['outline_position']) && $item['outline_position'] !== ''
                    ? (int) $item['outline_position'] : null,
                'article_id' => !empty($item['article_id']) ? (int) $item['article_id'] : null,
                'description' => $desc,
                'quantity' => $qty,
                'unit' => (string) ($item['unit'] ?? 'Stk'),
                'unit_price' => $price,
                'discount_percent' => $discP,
                'discount_amount' => $discA,
                'total_price' => $total,
            ];
        }
        return $out ?: self::defaultItem($params);
    }

    private static function parseJsonArray(mixed $val): array {
        if (is_array($val)) {
            return $val;
        }
        if (is_string($val) && trim($val) !== '') {
            $decoded = json_decode($val, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    private static function parseJsonMap(mixed $val): array {
        $arr = self::parseJsonArray($val);
        if ($arr !== [] && array_is_list($arr)) {
            return [];
        }
        return $arr;
    }

    private static function createInvoiceFromOrder(int $orderId, array $params): array {
        require_once __DIR__ . '/../invoices/invoice.class.php';
        $selectedIds = self::parseJsonArray($params['selected_order_item_ids'] ?? []);
        $selectedQtys = self::parseJsonMap($params['selected_order_item_quantities'] ?? []);
        return self::requireResult(Invoice::createFromOrder(
            $orderId,
            (string) ($params['invoice_type'] ?? 'standard'),
            isset($params['partial_amount']) && $params['partial_amount'] !== '' ? (float) $params['partial_amount'] : null,
            $selectedIds,
            (string) ($params['partial_method'] ?? 'items'),
            isset($params['down_payment_percent']) && $params['down_payment_percent'] !== '' ? (float) $params['down_payment_percent'] : null,
            (string) ($params['down_payment_method'] ?? 'amount'),
            $selectedQtys
        ));
    }

    private static function requireResult(array $result, string $fallback = 'Aktion fehlgeschlagen.'): array {
        if (empty($result['success'])) {
            throw new Exception($result['message'] ?? $fallback);
        }
        return $result;
    }

    private static function pdfUrl(string $entityKey, int $id): ?string {
        $type = self::$pdfTypes[$entityKey] ?? null;
        if (!$type || $id <= 0) {
            return null;
        }
        return 'modules/documents/pdf.php?type=' . rawurlencode($type) . '&id=' . $id;
    }

    private static function documents(string $class, string $file, string $entityKey, string $verb, array $params, int $userId): array {
        require_once $file;
        if ($verb === 'list') {
            [$page, $limit, $offset] = self::pageParams($params);
            return self::listResult($class::getAll(self::filters($params), $limit, $offset), $page, $limit);
        }
        if ($verb === 'search') {
            return ['items' => $class::getAll(['search' => (string) ($params['q'] ?? '')], 20, 0)];
        }
        if ($verb === 'get') {
            $id = (int) ($params['id'] ?? 0);
            $row = $class::getById($id);
            if (!$row) throw new Exception('Datensatz nicht gefunden.');
            $row['pdf_url'] = self::pdfUrl($entityKey, $id);
            return ['item' => $row];
        }
        if ($verb === 'items') {
            $id = (int) ($params['id'] ?? 0);
            if (!isset(self::$itemGetters[$entityKey])) throw new Exception('Keine Positionen.');
            [$c, $f, $m] = self::$itemGetters[$entityKey];
            require_once $f;
            return ['items' => $c::$m($id)];
        }
        if ($verb === 'pdf') {
            $id = (int) ($params['id'] ?? 0);
            $url = self::pdfUrl($entityKey, $id);
            if (!$url) throw new Exception('PDF nicht verfügbar.');
            return ['pdf_url' => $url];
        }
        if ($verb === 'invoicing_summary' && $entityKey === 'orders') {
            require_once __DIR__ . '/../invoices/invoice.class.php';
            return Invoice::getOrderInvoicingSummary((int) ($params['id'] ?? 0));
        }
        if ($verb === 'save') {
            $data = $params;
            $data['user_id'] = $userId;
            $items = self::normalizeItems($params);
            $id = (int) ($params['id'] ?? 0);
            if ($id > 0 && method_exists($class, 'update')) {
                $result = $class::update($id, $data, $items);
            } else {
                $result = $class::create($data, $items);
            }
            if (is_array($result) && empty($result['success'])) {
                throw new Exception($result['message'] ?? 'Speichern fehlgeschlagen.');
            }
            $newId = is_array($result) ? self::extractId($result, $id) : (int) $result;
            if ($newId <= 0 && $id > 0) $newId = $id;
            return ['id' => $newId, 'message' => 'Gespeichert.'];
        }
        if ($verb === 'delete') {
            $id = (int) ($params['id'] ?? 0);
            if ($id <= 0 || !method_exists($class, 'delete')) {
                throw new Exception('Löschen nicht unterstützt.');
            }
            $result = $class::delete($id);
            if (is_array($result)) self::requireResult($result, 'Löschen fehlgeschlagen.');
            return ['message' => 'Gelöscht.'];
        }
        if ($verb === 'action') {
            return self::documentAction($class, $file, $entityKey, $params, $userId);
        }
        throw new Exception('Verb nicht unterstützt: ' . $verb);
    }

    private static function documentAction(string $class, string $file, string $entityKey, array $params, int $userId): array {
        require_once $file;
        $action = (string) ($params['action_name'] ?? $params['action'] ?? '');
        $id = (int) ($params['id'] ?? 0);
        if ($action === '' || $id <= 0) {
            throw new Exception('Aktion und ID erforderlich.');
        }

        if ($entityKey === 'offers' && $action === 'convert_to_order') {
            $r = self::requireResult($class::convertToOrder($id, $userId));
            return ['id' => (int) ($r['order_id'] ?? 0), 'message' => $r['message'] ?? 'In Auftrag umgewandelt.'];
        }
        if ($entityKey === 'orders') {
            if ($action === 'convert_to_delivery') {
                require_once __DIR__ . '/../delivery_notes/delivery_note.class.php';
                $r = self::requireResult(DeliveryNote::createFromOrder($id, $userId, [
                    'ignore_shortage_prompt' => !empty($params['ignore_shortage_prompt']),
                ]));
                return ['id' => self::extractId($r, 0), 'message' => 'Lieferschein erstellt.'];
            }
            if ($action === 'convert_to_invoice') {
                $r = self::createInvoiceFromOrder($id, $params);
                return ['id' => (int) ($r['invoice_id'] ?? 0), 'message' => 'Rechnung erstellt.'];
            }
            if ($action === 'update_tracking' && method_exists($class, 'updateTracking')) {
                $class::updateTracking($id, (string) ($params['tracking_number'] ?? ''));
                return ['message' => 'Tracking gespeichert.'];
            }
        }
        if ($entityKey === 'delivery_notes' && $action === 'convert_to_issue_slip') {
            require_once __DIR__ . '/../issue_slips/issue_slip.class.php';
            $r = self::requireResult(IssueSlip::createFromDeliveryNote($id, $userId));
            return ['id' => self::extractId($r, 0), 'message' => 'Ausfolgeschein erstellt.'];
        }
        if ($entityKey === 'invoices') {
            if ($action === 'cancel' && method_exists($class, 'cancel')) {
                self::requireResult($class::cancel($id, (string) ($params['reason'] ?? '')));
                return ['message' => 'Rechnung storniert.'];
            }
            if ($action === 'add_payment' && method_exists($class, 'addPayment')) {
                self::requireResult($class::addPayment(
                    $id,
                    (float) ($params['amount'] ?? 0),
                    $params['payment_date'] ?? null,
                    (string) ($params['payment_method'] ?? 'bank_transfer'),
                    (string) ($params['reference'] ?? '')
                ));
                return ['message' => 'Zahlung erfasst.'];
            }
            if ($action === 'add_payment_skonto' && method_exists($class, 'addPaymentWithSkonto')) {
                self::requireResult($class::addPaymentWithSkonto(
                    $id,
                    (float) ($params['amount'] ?? 0),
                    $params['payment_date'] ?? null,
                    (string) ($params['payment_method'] ?? 'bank_transfer'),
                    (string) ($params['reference'] ?? ''),
                    isset($params['skonto_percent']) ? (float) $params['skonto_percent'] : null
                ));
                return ['message' => 'Zahlung mit Skonto erfasst.'];
            }
            if ($action === 'create_from_order') {
                $orderId = (int) ($params['order_id'] ?? 0);
                $r = self::createInvoiceFromOrder($orderId, $params);
                return ['id' => (int) ($r['invoice_id'] ?? 0), 'message' => 'Rechnung erstellt.'];
            }
            if ($action === 'create_credit_note') {
                require_once __DIR__ . '/../invoices/credit_note.class.php';
                if (!db()->tableExists('credit_notes')) {
                    throw new Exception('Gutschriften nicht verfügbar.');
                }
                $r = self::requireResult(CreditNote::createFullFromInvoice(
                    $id,
                    (string) ($params['reason'] ?? 'Gutschrift'),
                    (string) ($params['status'] ?? 'sent'),
                    $params['project_id'] ?? null
                ));
                return ['id' => (int) ($r['credit_note_id'] ?? 0), 'message' => 'Gutschrift erstellt.'];
            }
        }
        if ($entityKey === 'purchase_orders' && $action === 'receive_goods') {
            $items = $params['received_items'] ?? $params['items'] ?? [];
            if (is_string($items)) {
                $items = json_decode($items, true) ?: [];
            }
            $r = self::requireResult($class::receiveGoods($id, $items, $userId));
            return ['message' => $r['message'] ?? 'Wareneingang gebucht.'];
        }
        throw new Exception('Unbekannte Aktion: ' . $action);
    }

    private static function customers(string $verb, array $params): array {
        require_once __DIR__ . '/../customers/customer.class.php';
        if ($verb === 'list') {
            [$page, $limit, $offset] = self::pageParams($params);
            return self::listResult(Customer::getAll(self::filters($params), $limit, $offset), $page, $limit);
        }
        if ($verb === 'search') {
            return ['items' => Customer::getAll(['search' => (string) ($params['q'] ?? '')], 20, 0)];
        }
        if ($verb === 'get') {
            $id = (int) ($params['id'] ?? 0);
            $row = Customer::getById($id);
            if (!$row) throw new Exception('Kunde nicht gefunden.');
            return ['item' => $row];
        }
        if ($verb === 'save') {
            $id = (int) ($params['id'] ?? 0);
            if ($id > 0) {
                $r = Customer::update($id, $params);
            } else {
                $r = Customer::create($params);
            }
            if (is_array($r) && empty($r['success'])) throw new Exception($r['message'] ?? 'Fehler');
            return ['id' => $id > 0 ? $id : self::extractId(is_array($r) ? $r : []), 'message' => 'Kunde gespeichert.'];
        }
        if ($verb === 'delete') {
            $id = (int) ($params['id'] ?? 0);
            self::requireResult(Customer::delete($id), 'Löschen fehlgeschlagen.');
            return ['message' => 'Kunde gelöscht.'];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function projects(string $verb, array $params): array {
        require_once __DIR__ . '/../projects/project.class.php';
        if ($verb === 'list') {
            [$page, $limit, $offset] = self::pageParams($params);
            return self::listResult(Project::getAll(self::filters($params), $limit, $offset), $page, $limit);
        }
        if ($verb === 'get') {
            $id = (int) ($params['id'] ?? 0);
            $row = Project::getById($id);
            if (!$row) throw new Exception('Projekt nicht gefunden.');
            return ['item' => $row, 'time_entries' => Project::getTimeEntries($id)];
        }
        if ($verb === 'save') {
            $db = db();
            $id = (int) ($params['id'] ?? 0);
            $allowed = ['customer_id','name','description','status','start_date','end_date','budget','hourly_rate','manager_id','project_address','site_color'];
            $data = [];
            foreach ($allowed as $k) {
                if (array_key_exists($k, $params)) $data[$k] = $params[$k] === '' ? null : $params[$k];
            }
            if ($id > 0) {
                $db->update('projects', $data, 'id = ?', [$id]);
                return ['id' => $id, 'message' => 'Projekt aktualisiert.'];
            }
            $data['project_number'] = Project::generateProjectNumber();
            $newId = (int) $db->insert('projects', $data);
            return ['id' => $newId, 'message' => 'Projekt erstellt.'];
        }
        if ($verb === 'delete') {
            $id = (int) ($params['id'] ?? 0);
            self::requireResult(Project::delete($id), 'Löschen fehlgeschlagen.');
            return ['message' => 'Projekt gelöscht.'];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function expenses(string $verb, array $params, int $userId): array {
        require_once __DIR__ . '/../expenses/expense.class.php';
        if ($verb === 'list') {
            [$page, $limit, $offset] = self::pageParams($params);
            return self::listResult(Expense::getAll(self::filters($params), $limit, $offset), $page, $limit);
        }
        if ($verb === 'get') {
            $row = Expense::getById((int) ($params['id'] ?? 0));
            if (!$row) throw new Exception('Ausgabe nicht gefunden.');
            return ['item' => $row];
        }
        if ($verb === 'save') {
            $params['user_id'] = $userId;
            $id = (int) ($params['id'] ?? 0);
            if ($id > 0) {
                $r = Expense::update($id, $params);
            } else {
                $params['status'] = $params['status'] ?? 'pending';
                $r = Expense::create($params);
            }
            if (is_array($r) && empty($r['success'])) throw new Exception($r['message'] ?? 'Fehler');
            return ['id' => $id ?: (int) ($r['id'] ?? 0), 'message' => 'Ausgabe gespeichert.'];
        }
        if ($verb === 'delete') {
            $id = (int) ($params['id'] ?? 0);
            self::requireResult(Expense::delete($id), 'Löschen fehlgeschlagen.');
            return ['message' => 'Ausgabe gelöscht.'];
        }
        if ($verb === 'action') {
            $id = (int) ($params['id'] ?? 0);
            $action = (string) ($params['action_name'] ?? $params['action'] ?? '');
            $r = match ($action) {
                'approve' => Expense::approve($id, $userId),
                'reject' => Expense::reject($id),
                'book' => Expense::book($id),
                default => throw new Exception('Unbekannte Aktion.'),
            };
            self::requireResult(is_array($r) ? $r : ['success' => true]);
            return ['message' => 'Status aktualisiert.'];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function articles(string $verb, array $params): array {
        require_once __DIR__ . '/../articles/article.class.php';
        if ($verb === 'list') {
            [$page, $limit, $offset] = self::pageParams($params, 'articles');
            $filters = self::filters($params);
            $rows = Article::getAll($filters, $limit, $offset);
            $items = array_map([self::class, 'normalizeArticleRow'], $rows);
            $total = Article::countAll($filters);
            return self::listResult($items, $page, $limit, $total);
        }
        if ($verb === 'search') {
            return self::searchArticles($params);
        }
        if ($verb === 'get') {
            $row = Article::getById((int) ($params['id'] ?? 0));
            if (!$row) throw new Exception('Artikel nicht gefunden.');
            return ['item' => self::normalizeArticleRow($row)];
        }
        if ($verb === 'save') {
            $id = (int) ($params['id'] ?? 0);
            $r = $id > 0 ? Article::update($id, $params) : Article::create($params);
            if (is_array($r) && empty($r['success'])) throw new Exception($r['message'] ?? 'Fehler');
            return ['id' => $id ?: (int) ($r['id'] ?? 0), 'message' => 'Artikel gespeichert.'];
        }
        if ($verb === 'barcode') {
            $code = trim((string) ($params['barcode'] ?? $params['code'] ?? ''));
            if ($code === '') throw new Exception('Barcode erforderlich.');
            $row = Article::getByBarcode($code);
            if (!$row) throw new Exception('Artikel nicht gefunden.');
            $customerId = (int) ($params['customer_id'] ?? 0);
            $item = self::normalizeArticleRow($row);
            if ($customerId > 0) {
                require_once __DIR__ . '/../articles/article_pricing.class.php';
                ArticlePricing::ensureSchema();
                $priced = ArticlePricing::applyCustomerPrices([$item], $customerId);
                $item = $priced[0] ?? $item;
            }
            return ['item' => $item];
        }
        if ($verb === 'delete') {
            $id = (int) ($params['id'] ?? 0);
            self::requireResult(Article::delete($id), 'Löschen fehlgeschlagen.');
            return ['message' => 'Artikel gelöscht.'];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function issueSlips(string $verb, array $params): array {
        require_once __DIR__ . '/../issue_slips/issue_slip.class.php';
        if ($verb === 'list') {
            $items = db()->fetchAll(
                "SELECT i.*, c.company_name, p.name AS project_name FROM issue_slips i
                 LEFT JOIN customers c ON c.id = i.customer_id LEFT JOIN projects p ON p.id = i.project_id
                 ORDER BY i.created_at DESC LIMIT 100"
            );
            return self::listResult($items, 1, 100);
        }
        if ($verb === 'get') {
            $id = (int) ($params['id'] ?? 0);
            $row = IssueSlip::getById($id);
            if (!$row) throw new Exception('Nicht gefunden.');
            $row['pdf_url'] = 'modules/documents/pdf.php?type=issue_slip&id=' . $id;
            return ['item' => $row, 'items' => IssueSlip::getItems($id)];
        }
        if ($verb === 'items') {
            $id = (int) ($params['id'] ?? 0);
            return ['items' => IssueSlip::getItems($id)];
        }
        if ($verb === 'save') {
            $id = (int) ($params['id'] ?? 0);
            $items = self::parseItems($params);
            $r = IssueSlip::update($id, $params, $items);
            self::requireResult($r, 'Speichern fehlgeschlagen.');
            return ['id' => $id, 'message' => 'Ausfolgeschein aktualisiert.'];
        }
        if ($verb === 'delete') {
            $id = (int) ($params['id'] ?? 0);
            self::requireResult(IssueSlip::delete($id), 'Löschen fehlgeschlagen.');
            return ['message' => 'Ausfolgeschein gelöscht.'];
        }
        if ($verb === 'action') {
            $id = (int) ($params['id'] ?? 0);
            $action = (string) ($params['action_name'] ?? $params['action'] ?? '');
            if ($action === 'release') {
                IssueSlip::setReleased($id);
                return ['message' => 'Ausfolgeschein freigegeben.'];
            }
            if ($action === 'save_signature') {
                IssueSlip::saveSignature($id, (string) ($params['signature_name'] ?? ''), (string) ($params['signature_data'] ?? ''));
                return ['message' => 'Signatur gespeichert.'];
            }
            if ($action === 'create_from_delivery') {
                $deliveryId = (int) ($params['delivery_note_id'] ?? $params['source_id'] ?? 0);
                $userId = (int) ($params['user_id'] ?? 0);
                $r = self::requireResult(IssueSlip::createFromDeliveryNote($deliveryId, $userId ?: null));
                return ['id' => self::extractId($r, 0), 'message' => 'Ausfolgeschein erstellt.'];
            }
            throw new Exception('Unbekannte Aktion.');
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function suppliers(string $verb, array $params): array {
        if ($verb === 'list' || $verb === 'search') {
            $search = (string) ($params['search'] ?? $params['q'] ?? '');
            $sql = "SELECT * FROM suppliers WHERE 1=1";
            $bind = [];
            if ($search !== '') {
                $sql .= " AND (company_name LIKE ? OR contact_person LIKE ?)";
                $bind = ['%' . $search . '%', '%' . $search . '%'];
            }
            $sql .= " ORDER BY company_name LIMIT 100";
            return self::listResult(db()->fetchAll($sql, $bind), 1, 100);
        }
        if ($verb === 'get') {
            $row = db()->fetchOne("SELECT * FROM suppliers WHERE id = ?", [(int) ($params['id'] ?? 0)]);
            if (!$row) throw new Exception('Lieferant nicht gefunden.');
            return ['item' => $row];
        }
        if ($verb === 'save') {
            $id = (int) ($params['id'] ?? 0);
            $data = [
                'company_name' => (string) ($params['company_name'] ?? ''),
                'contact_person' => $params['contact_person'] ?? null,
                'email' => $params['email'] ?? null,
                'phone' => $params['phone'] ?? null,
                'street' => $params['street'] ?? null,
                'zip_code' => $params['zip_code'] ?? null,
                'city' => $params['city'] ?? null,
                'country' => $params['country'] ?? 'Österreich',
                'is_active' => (int) ($params['is_active'] ?? 1),
            ];
            if ($data['company_name'] === '') throw new Exception('Firmenname erforderlich.');
            if ($id > 0) {
                db()->update('suppliers', $data, 'id = ?', [$id]);
                return ['id' => $id, 'message' => 'Lieferant aktualisiert.'];
            }
            $newId = (int) db()->insert('suppliers', $data);
            return ['id' => $newId, 'message' => 'Lieferant erstellt.'];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function payments(string $verb, array $params, int $userId): array {
        if ($verb === 'list') {
            $items = db()->fetchAll(
                "SELECT p.*, i.invoice_number, c.company_name FROM payments p
                 LEFT JOIN invoices i ON i.id = p.invoice_id LEFT JOIN customers c ON c.id = i.customer_id
                 ORDER BY p.payment_date DESC LIMIT 100"
            );
            return self::listResult($items, 1, 100);
        }
        if ($verb === 'get') {
            $row = db()->fetchOne("SELECT * FROM payments WHERE id = ?", [(int) ($params['id'] ?? 0)]);
            if (!$row) throw new Exception('Zahlung nicht gefunden.');
            return ['item' => $row];
        }
        if ($verb === 'save') {
            $data = [
                'invoice_id' => (int) ($params['invoice_id'] ?? 0),
                'amount' => (float) ($params['amount'] ?? 0),
                'payment_date' => (string) ($params['payment_date'] ?? date('Y-m-d')),
                'payment_method' => (string) ($params['payment_method'] ?? 'bank'),
                'reference' => (string) ($params['reference'] ?? ''),
                'notes' => (string) ($params['notes'] ?? ''),
                'user_id' => $userId,
            ];
            if ($data['invoice_id'] <= 0 || $data['amount'] <= 0) throw new Exception('Rechnung und Betrag erforderlich.');
            $id = (int) db()->insert('payments', $data);
            return ['id' => $id, 'message' => 'Zahlung erfasst.'];
        }
        if ($verb === 'action') {
            require_once __DIR__ . '/../invoices/invoice.class.php';
            $action = (string) ($params['action_name'] ?? $params['action'] ?? '');
            if ($action === 'add_payment_skonto') {
                $invoiceId = (int) ($params['invoice_id'] ?? 0);
                self::requireResult(Invoice::addPaymentWithSkonto(
                    $invoiceId,
                    (float) ($params['amount'] ?? 0),
                    $params['payment_date'] ?? null,
                    (string) ($params['payment_method'] ?? 'bank_transfer'),
                    (string) ($params['reference'] ?? ''),
                    isset($params['skonto_percent']) ? (float) $params['skonto_percent'] : null
                ));
                return ['message' => 'Zahlung mit Skonto erfasst.'];
            }
            throw new Exception('Unbekannte Aktion.');
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function cashbook(string $verb, array $params, int $userId): array {
        require_once __DIR__ . '/../cashbook/cashbook.class.php';
        if ($verb === 'list') {
            if (!Cashbook::isAvailable()) return self::listResult([], 1, 0);
            $month = (string) ($params['month'] ?? date('Y-m'));
            $items = db()->fetchAll(
                "SELECT * FROM cashbook WHERE DATE_FORMAT(date, '%Y-%m') = ? ORDER BY date DESC LIMIT 200",
                [$month]
            );
            return self::listResult($items, 1, 200);
        }
        if ($verb === 'save') {
            $params['user_id'] = $userId;
            $id = Cashbook::addEntry($params);
            return ['id' => $id, 'message' => 'Kassabuch-Eintrag gespeichert.'];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function maintenance(string $verb, array $params, int $userId, string $role): array {
        require_once __DIR__ . '/../maintenance/maintenance.class.php';
        if ($verb === 'list' || $verb === 'search') {
            $items = MaintenanceManager::getAllEquipment(['search' => (string) ($params['q'] ?? '')], 50, 0);
            return self::listResult($items, 1, 50);
        }
        if ($verb === 'get') {
            $row = MaintenanceManager::getEquipmentById((int) ($params['id'] ?? 0));
            if (!$row) throw new Exception('Anlage nicht gefunden.');
            return ['item' => $row];
        }
        if ($verb === 'save') {
            $params['created_by'] = $userId;
            $id = (int) ($params['id'] ?? 0);
            if ($id > 0) {
                $r = MaintenanceManager::updateEquipment($id, $params);
            } else {
                $r = MaintenanceManager::createEquipment($params);
            }
            if (is_array($r) && empty($r['success'])) {
                throw new Exception($r['message'] ?? 'Speichern fehlgeschlagen.');
            }
            return ['id' => $id > 0 ? $id : (int) ($r['id'] ?? $r['equipment_id'] ?? 0), 'message' => 'Anlage gespeichert.'];
        }
        if ($verb === 'action') {
            MaintenanceManager::ensureProfileTemplates();
            $equipmentId = (int) ($params['equipment_id'] ?? $params['id'] ?? 0);
            if ($equipmentId <= 0 || !FieldApp::userCanAccessEquipment($userId, $role, $equipmentId)) {
                throw new Exception('Kein Zugriff auf Anlage.');
            }
            $action = (string) ($params['action_name'] ?? $params['action'] ?? 'service_log');
            if ($action === 'service_log') {
                $result = MaintenanceManager::recordServiceLog([
                    'equipment_id' => $equipmentId,
                    'service_type' => $params['service_type'] ?? 'routine',
                    'performed_at' => $params['performed_at'] ?? date('Y-m-d'),
                    'notes' => trim((string) ($params['notes'] ?? '')),
                ]);
                if (empty($result['success'])) throw new Exception($result['message'] ?? 'Fehler');
                return ['message' => 'Wartung gespeichert.'];
            }
            throw new Exception('Unbekannte Aktion.');
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function crmTasks(string $verb, array $params, int $userId): array {
        require_once __DIR__ . '/../crm_tasks/crm_task.class.php';
        if ($verb === 'list') {
            $status = ($params['status'] ?? '') !== '' ? (string) $params['status'] : null;
            return self::listResult(CrmTask::getAll($status, 50, null, $userId), 1, 50);
        }
        if ($verb === 'get') {
            $row = CrmTask::getById((int) ($params['id'] ?? 0));
            if (!$row) throw new Exception('Lead nicht gefunden.');
            return ['item' => $row];
        }
        if ($verb === 'save') {
            $id = (int) ($params['id'] ?? 0);
            if ($id > 0) {
                CrmTask::update($id, $params, $userId);
                return ['id' => $id, 'message' => 'Lead aktualisiert.'];
            }
            $newId = CrmTask::create($params, $userId);
            return ['id' => $newId, 'message' => 'Lead erstellt.'];
        }
        if ($verb === 'delete') {
            CrmTask::delete((int) ($params['id'] ?? 0));
            return ['message' => 'Lead gelöscht.'];
        }
        if ($verb === 'status') {
            CrmTask::updateStatus((int) ($params['id'] ?? 0), (string) ($params['status'] ?? 'open'), $userId);
            return ['message' => 'Status aktualisiert.'];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function reminders(string $verb, array $params): array {
        require_once __DIR__ . '/../reminders/reminder.class.php';
        if ($verb === 'list') {
            [$page, $limit, $offset] = self::pageParams($params);
            return self::listResult(Reminder::getAll(self::filters($params), $limit, $offset), $page, $limit);
        }
        if ($verb === 'get') {
            $row = Reminder::getById((int) ($params['id'] ?? 0));
            if (!$row) throw new Exception('Mahnung nicht gefunden.');
            $row['pdf_url'] = self::pdfUrl('reminders', (int) $row['id']);
            return ['item' => $row];
        }
        if ($verb === 'save') {
            $invoiceId = (int) ($params['invoice_id'] ?? 0);
            if ($invoiceId <= 0) throw new Exception('Rechnung erforderlich.');
            $r = Reminder::create($invoiceId, $params['level'] ?? null, (string) ($params['notes'] ?? ''));
            if (is_array($r) && empty($r['success'])) throw new Exception($r['message'] ?? 'Fehler');
            return ['id' => (int) ($r['id'] ?? 0), 'message' => 'Mahnung erstellt.'];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function crmSuite(string $verb, array $params, int $userId): array {
        require_once __DIR__ . '/../crm_suite/crm_suite.class.php';
        if ($verb === 'list' || $verb === 'get') {
            return [
                'funnel' => CrmSuite::getFunnelStats(),
                'appointments' => CrmSuite::getAppointments(['limit' => 30]),
            ];
        }
        if ($verb === 'save') {
            $id = isset($params['id']) ? (int) $params['id'] : null;
            $newId = CrmSuite::saveAppointment($params, $id ?: null);
            return ['id' => $newId, 'message' => 'Termin gespeichert.'];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function reports(string $verb, array $params): array {
        $type = (string) ($params['report_type'] ?? 'revenue');
        $from = (string) ($params['date_from'] ?? date('Y-m-01'));
        $to = (string) ($params['date_to'] ?? date('Y-m-d'));
        $db = db();
        $summary = match ($type) {
            'revenue', 'sales' => [
                'total' => (float) ($db->fetchOne("SELECT COALESCE(SUM(total_amount),0) AS t FROM invoices WHERE invoice_date BETWEEN ? AND ?", [$from, $to])['t'] ?? 0),
                'count' => (int) ($db->fetchOne("SELECT COUNT(*) AS c FROM invoices WHERE invoice_date BETWEEN ? AND ?", [$from, $to])['c'] ?? 0),
            ],
            'expenses' => [
                'total' => (float) ($db->fetchOne("SELECT COALESCE(SUM(total_amount),0) AS t FROM expenses WHERE expense_date BETWEEN ? AND ?", [$from, $to])['t'] ?? 0),
                'count' => (int) ($db->fetchOne("SELECT COUNT(*) AS c FROM expenses WHERE expense_date BETWEEN ? AND ?", [$from, $to])['c'] ?? 0),
            ],
            'offers' => [
                'total' => (float) ($db->fetchOne("SELECT COALESCE(SUM(total_amount),0) AS t FROM offers WHERE DATE(created_at) BETWEEN ? AND ?", [$from, $to])['t'] ?? 0),
                'count' => (int) ($db->fetchOne("SELECT COUNT(*) AS c FROM offers WHERE DATE(created_at) BETWEEN ? AND ?", [$from, $to])['c'] ?? 0),
            ],
            default => ['total' => 0, 'count' => 0],
        };
        return ['report_type' => $type, 'date_from' => $from, 'date_to' => $to, 'summary' => $summary];
    }

    private static function warehouse(string $verb, array $params, int $userId): array {
        require_once __DIR__ . '/../issue_slips/issue_slip.class.php';
        require_once __DIR__ . '/../../includes/License.php';
        require_once __DIR__ . '/../inventur/inventur.service.class.php';

        $mode = trim((string) ($params['mode'] ?? 'issue'));
        if ($mode === 'inventur') {
            if (!License::isModuleAccessible('inventur')) {
                throw new Exception('Inventur-Modul nicht freigeschaltet.');
            }
            if ($verb === 'list') {
                return self::listResult(InventurService::getRunningForMobile(), 1, 50);
            }
            if ($verb === 'save' || $verb === 'scan') {
                $countMode = (($params['count_mode'] ?? 'set') === 'add') ? 'add' : 'set';
                $result = InventurService::countByCode(
                    (int) ($params['session_id'] ?? 0),
                    (string) ($params['scan_code'] ?? $params['code'] ?? ''),
                    (float) ($params['qty'] ?? 0),
                    $userId,
                    $countMode
                );
                if (empty($result['success'])) {
                    throw new Exception($result['message'] ?? 'Inventur-Scan fehlgeschlagen.');
                }
                return $result;
            }
            throw new Exception('Verb nicht unterstützt.');
        }

        if ($verb === 'list') {
            $items = IssueSlip::getOpenForMobile();
            $inventuren = License::isModuleAccessible('inventur')
                ? InventurService::getRunningForMobile()
                : [];
            return array_merge(self::listResult($items, 1, 50), [
                'inventur_sessions' => $inventuren,
                'inventur_available' => $inventuren !== [],
            ]);
        }
        if ($verb === 'save' || $verb === 'scan') {
            $result = IssueSlip::processScan(
                (int) ($params['issue_slip_id'] ?? 0),
                (string) ($params['scan_code'] ?? ''),
                (float) ($params['qty'] ?? 1),
                $userId
            );
            if (empty($result['success'])) throw new Exception($result['message'] ?? 'Scan fehlgeschlagen.');
            return $result;
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function dashboard(string $role): array {
        $db = db();
        return ['stats' => [
            'open_invoices' => (int) ($db->fetchOne("SELECT COUNT(*) AS c FROM invoices WHERE status IN ('sent','partially_paid')")['c'] ?? 0),
            'overdue_invoices' => (int) ($db->fetchOne("SELECT COUNT(*) AS c FROM invoices WHERE status='overdue' OR (status='sent' AND due_date<CURDATE())")['c'] ?? 0),
            'active_projects' => (int) ($db->fetchOne("SELECT COUNT(*) AS c FROM projects WHERE status='active'")['c'] ?? 0),
            'customers' => (int) ($db->fetchOne("SELECT COUNT(*) AS c FROM customers WHERE status='active'")['c'] ?? 0),
            'monthly_revenue' => (float) ($db->fetchOne("SELECT COALESCE(SUM(total_amount),0) AS t FROM invoices WHERE status='paid' AND MONTH(paid_date)=MONTH(CURDATE())")['t'] ?? 0),
            'open_offers' => (int) ($db->fetchOne("SELECT COUNT(*) AS c FROM offers WHERE status IN ('draft','sent')")['c'] ?? 0),
            'open_orders' => (int) ($db->fetchOne("SELECT COUNT(*) AS c FROM orders WHERE status IN ('confirmed','in_progress')")['c'] ?? 0),
        ], 'role' => $role];
    }

    private static function lookups(array $params): array {
        require_once __DIR__ . '/../customers/customer.class.php';
        require_once __DIR__ . '/../projects/project.class.php';
        $type = (string) ($params['type'] ?? 'all');
        $out = [];
        if ($type === 'all' || $type === 'customers') {
            $out['customers'] = array_map(static fn($c) => [
                'id' => $c['id'], 'label' => $c['company_name'] ?: trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')),
            ], Customer::getAll([], 200, 0));
        }
        if ($type === 'all' || $type === 'projects') {
            $out['projects'] = array_map(static fn($p) => [
                'id' => $p['id'], 'label' => trim(($p['project_number'] ?? '') . ' ' . ($p['name'] ?? '')),
            ], Project::getAll([], 200, 0));
        }
        if ($type === 'all' || $type === 'invoices') {
            $out['invoices'] = db()->fetchAll("SELECT id, invoice_number AS label FROM invoices ORDER BY id DESC LIMIT 100");
        }
        return $out;
    }

    private static function users(string $verb, array $params): array {
        require_once __DIR__ . '/../auth.php';
        if ($verb === 'list') {
            return self::listResult(Auth::getAllUsers(), 1, 100);
        }
        if ($verb === 'get') {
            $row = Auth::getUser((int) ($params['id'] ?? 0));
            if (!$row) throw new Exception('Benutzer nicht gefunden.');
            unset($row['password_hash']);
            return ['item' => $row];
        }
        if ($verb === 'save') {
            $id = (int) ($params['id'] ?? 0);
            if ($id > 0) {
                $r = Auth::updateUser($id, $params);
            } else {
                $r = Auth::createUser($params);
            }
            self::requireResult($r, 'Speichern fehlgeschlagen.');
            return ['id' => $id > 0 ? $id : (int) ($r['user_id'] ?? 0), 'message' => 'Benutzer gespeichert.'];
        }
        if ($verb === 'delete') {
            $r = Auth::deleteUser((int) ($params['id'] ?? 0));
            self::requireResult($r, 'Löschen fehlgeschlagen.');
            return ['message' => 'Benutzer gelöscht.'];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function settingsData(string $verb, array $params = []): array {
        if ($verb === 'get' || $verb === 'list') {
            $company = Settings::getCompanyData();
            return ['company' => $company, 'modules' => Settings::getBuiltinModulePermissionCatalog()];
        }
        if ($verb === 'save') {
            Settings::saveCompanyData($params);
            return ['message' => 'Einstellungen gespeichert.'];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function controlling(string $verb, array $params): array {
        require_once __DIR__ . '/../projects/project.class.php';
        if ($verb === 'list') {
            [$page, $limit, $offset] = self::pageParams($params);
            return self::listResult(Project::getAll(self::filters($params), $limit, $offset), $page, $limit);
        }
        if ($verb === 'get') {
            $id = (int) ($params['id'] ?? $params['project_id'] ?? 0);
            $project = Project::getById($id);
            if (!$project) throw new Exception('Projekt nicht gefunden.');
            return ['item' => $project, 'costs' => Project::calculateCosts($id)];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function creditNotes(string $verb, array $params): array {
        if (!db()->tableExists('credit_notes')) {
            throw new Exception('Gutschriften nicht verfügbar.');
        }
        require_once __DIR__ . '/../invoices/credit_note.class.php';
        if ($verb === 'list') {
            [$page, $limit, $offset] = self::pageParams($params);
            return self::listResult(CreditNote::getAll($limit, $offset), $page, $limit);
        }
        if ($verb === 'get') {
            $id = (int) ($params['id'] ?? 0);
            $row = CreditNote::getById($id);
            if (!$row) throw new Exception('Gutschrift nicht gefunden.');
            $row['pdf_url'] = self::pdfUrl('credit_notes', $id);
            return ['item' => $row, 'items' => CreditNote::getItems($id)];
        }
        if ($verb === 'items') {
            return ['items' => CreditNote::getItems((int) ($params['id'] ?? 0))];
        }
        throw new Exception('Verb nicht unterstützt.');
    }

    private static function trash(string $verb, array $params, string $role): array {
        self::requireAdmin($role);
        require_once __DIR__ . '/../../db/trash_system.php';
        if ($verb === 'list') {
            $items = TrashSystem::getTrashItems(['table' => (string) ($params['table'] ?? '')]);
            return self::listResult($items, 1, count($items));
        }
        if ($verb === 'get') {
            $row = TrashSystem::getTrashItem((int) ($params['id'] ?? 0));
            if (!$row) throw new Exception('Eintrag nicht gefunden.');
            return ['item' => $row];
        }
        if ($verb === 'action') {
            $action = (string) ($params['action_name'] ?? $params['action'] ?? '');
            $id = (int) ($params['id'] ?? 0);
            if ($action === 'restore') {
                self::requireResult(TrashSystem::restore($id), 'Wiederherstellen fehlgeschlagen.');
                return ['message' => 'Wiederhergestellt.'];
            }
            if ($action === 'delete_permanent') {
                self::requireResult(TrashSystem::deletePermanently($id), 'Löschen fehlgeschlagen.');
                return ['message' => 'Endgültig gelöscht.'];
            }
            if ($action === 'empty') {
                TrashSystem::emptyTrash((int) ($params['days'] ?? 0) ?: 99999);
                return ['message' => 'Papierkorb geleert.'];
            }
            throw new Exception('Unbekannte Aktion.');
        }
        throw new Exception('Verb nicht unterstützt.');
    }
}
