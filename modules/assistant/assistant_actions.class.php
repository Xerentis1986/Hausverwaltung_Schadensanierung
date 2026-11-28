<?php
/**
 * ERP-Assistent – Action-Handler (echte Datensätze über bestehende Klassen)
 */
declare(strict_types=1);

require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../articles/article.class.php';
require_once __DIR__ . '/../offers/offer.class.php';
require_once __DIR__ . '/../orders/order.class.php';
require_once __DIR__ . '/../invoices/invoice.class.php';
require_once __DIR__ . '/../projects/project.class.php';
require_once __DIR__ . '/../crm_tasks/crm_task.class.php';
require_once __DIR__ . '/assistant_memory.class.php';
require_once __DIR__ . '/assistant_knowledge.class.php';
require_once __DIR__ . '/assistant_parser.class.php';
require_once __DIR__ . '/assistant_article_research.class.php';

class AssistantActions
{
    /**
     * Intent vorbereiten: Entitäten auflösen, ggf. Rückfrage oder Bestätigung.
     *
     * @param array<string,mixed> $parsed
     * @return array<string,mixed>
     */
    public static function prepare(array $parsed): array
    {
        $intent = (string) ($parsed['intent'] ?? 'unknown');
        $slots = is_array($parsed['slots'] ?? null) ? $parsed['slots'] : [];
        $clarification = isset($parsed['clarification']) ? (string) $parsed['clarification'] : '';
        $rawMessage = trim((string) ($parsed['raw_message'] ?? ''));
        if ($rawMessage !== '' && empty($slots['raw_message'])) {
            $slots['raw_message'] = $rawMessage;
        }

        // Parser-Clarification nicht kurzschließen: Handler prüfen Slots selbst
        // und liefern awaiting + slots für Multi-Turn (Draft in Session).
        switch ($intent) {
            case 'help':
                return [
                    'type' => 'message',
                    'message' => self::helpText(),
                ];
            case 'search':
                return self::prepareSearch($slots);
            case 'analytics':
                return self::prepareAnalytics($slots);
            case 'create_customer':
                return self::prepareCreateCustomer($slots);
            case 'create_offer':
                return self::prepareCreateOffer($slots);
            case 'create_order':
                return self::prepareCreateOrder($slots);
            case 'create_invoice':
                return self::prepareCreateInvoice($slots);
            case 'create_appointment':
                return self::prepareCreateAppointment($slots);
            case 'create_task':
                return self::prepareCreateTask($slots);
            default:
                if ($clarification !== '') {
                    return self::clarify($clarification, 'unknown', $slots, '');
                }
                return [
                    'type' => 'message',
                    'message' => "Das habe ich nicht verstanden.\n\n" . self::helpText(),
                ];
        }
    }

    /**
     * Clarify-Antwort inkl. Draft-Metadaten für den nächsten User-Turn.
     *
     * @param array<string,mixed> $slots
     * @param array<string,mixed> $extra
     * @return array<string,mixed>
     */
    public static function clarify(string $message, string $intent, array $slots, string $awaiting, array $extra = []): array
    {
        return array_merge([
            'type' => 'clarify',
            'message' => $message,
            'intent' => $intent,
            'slots' => $slots,
            'awaiting' => $awaiting,
        ], $extra);
    }

    /**
     * Bestätigte Aktion ausführen.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public static function execute(string $intent, array $payload): array
    {
        switch ($intent) {
            case 'create_customer':
                return self::executeCreateCustomer($payload);
            case 'create_offer':
                return self::executeCreateOffer($payload);
            case 'create_order':
                return self::executeCreateOrder($payload);
            case 'create_invoice':
                return self::executeCreateInvoice($payload);
            case 'create_appointment':
                return self::executeCreateAppointment($payload);
            case 'create_task':
                return self::executeCreateTask($payload);
            default:
                return ['success' => false, 'message' => 'Unbekannte Aktion.'];
        }
    }

    public static function helpText(): string
    {
        return "Ich bin Helix – Ihr ERP-Agent mit Gedächtnis und Systemwissen. Ich kann u. a.:\n"
            . "• Mehrstufige Aufgaben: Kunde finden → Artikel vorschlagen → Angebot-Draft → Bestätigen\n"
            . "• Angebot aus freier Beschreibung: Artikelstamm + Recherche (z. B. Pool 8×5×1,5 mit Sandfolie & Salzfilter)\n"
            . "• Angebot/Auftrag/Rechnung mit gelernten Sets und historischen Belegen\n"
            . "• Kunden, Termine, Aufgaben anlegen\n"
            . "• Suche & Auswertungen; Module/Flows erklären (ERP-Handbuch)\n"
            . "• Aus Chat-Korrekturen, Belegen und Artikel-Recherche lernen\n"
            . "• Sessions fortsetzen; allgemeine Fragen (mit API-Key)\n\n"
            . "Tippen oder sprechen. Vor dem Anlegen frage ich zur Bestätigung.";
    }

    private static function requireModule(string $moduleKey): ?string
    {
        $role = isset($_SESSION['role']) ? (string) $_SESSION['role'] : 'user';
        if (class_exists('Auth') && method_exists('Auth', 'isMasterUser') && Auth::isMasterUser()) {
            return null;
        }
        require_once dirname(__DIR__, 2) . '/includes/ModuleRollout.php';
        if (!ModuleRollout::canAccess($moduleKey)) {
            return 'Keine Berechtigung für Modul „' . $moduleKey . '“.';
        }
        if (!Settings::isModuleEnabledForRole($moduleKey, $role)) {
            return 'Keine Berechtigung für Modul „' . $moduleKey . '“.';
        }
        return null;
    }

    /**
     * @param array<string,mixed> $slots
     * @return array<string,mixed>
     */
    private static function prepareSearch(array $slots): array
    {
        $type = strtolower(trim((string) ($slots['search_type'] ?? 'all')));
        if ($type === '' || $type === 'null') {
            $type = 'all';
        }
        $q = trim((string) ($slots['search_query'] ?? ''));
        if ($q === '') {
            return self::clarify('Wonach soll ich suchen?', 'search', $slots, 'search_query');
        }

        $types = $type === 'all'
            ? ['customer', 'article', 'project', 'offer', 'order', 'invoice']
            : [$type];

        $limitArg = (int) ($slots['search_limit'] ?? 0);
        $defaultLimit = $type === 'all' ? 4 : ($type === 'article' ? 40 : 8);
        $limit = $limitArg > 0 ? max(1, min(50, $limitArg)) : $defaultLimit;

        $lines = [];
        $links = [];
        $any = false;

        foreach ($types as $t) {
            $section = self::searchSection($t, $q, $type === 'all' ? min(4, $limit) : $limit);
            if (($section['error'] ?? '') !== '') {
                if ($type !== 'all') {
                    return ['type' => 'message', 'message' => (string) $section['error']];
                }
                continue;
            }
            if (empty($section['lines'])) {
                if ($type !== 'all') {
                    $lines[] = (string) ($section['empty'] ?? ('Keine Treffer für „' . $q . '“.'));
                }
                continue;
            }
            $any = true;
            foreach ($section['lines'] as $line) {
                $lines[] = $line;
            }
            foreach ($section['links'] as $link) {
                $links[] = $link;
            }
        }

        if ($type === 'all' && !$any) {
            $lines[] = 'Keine Treffer in Kunden, Artikeln, Projekten oder Belegen für „' . $q . '“.';
        }
        if ($lines === []) {
            $lines[] = 'Unbekannter Suchtyp „' . $type . '“. Nutze: customer, article, project, offer, order, invoice, all.';
        }

        return [
            'type' => 'message',
            'message' => implode("\n", $lines),
            'links' => $links,
        ];
    }

    /**
     * @return array{lines?:list<string>,links?:list<array{label:string,url:string}>,empty?:string,error?:string}
     */
    private static function searchSection(string $type, string $q, int $limit): array
    {
        $links = [];
        switch ($type) {
            case 'customer':
                $err = self::requireModule('customers');
                if ($err) {
                    return ['error' => $err];
                }
                $rows = self::searchCustomers($q, $limit);
                if (!$rows) {
                    return ['empty' => 'Keine Kunden gefunden für „' . $q . '“. Bitte anderen Namen/Firma versuchen oder Kunden zuerst anlegen.'];
                }
                $lines = ['Kunden:'];
                foreach ($rows as $r) {
                    $label = self::customerLabel($r);
                    $lines[] = '• ' . $label . ' (#' . (int) $r['id'] . ')';
                    $links[] = ['label' => $label, 'url' => 'modules/customers/view.php?id=' . (int) $r['id']];
                }
                return ['lines' => $lines, 'links' => $links];

            case 'article':
                $err = self::requireModule('articles');
                if ($err) {
                    return ['error' => $err];
                }
                $rows = self::searchArticles($q, $limit);
                if (!$rows) {
                    return ['empty' => 'Keine Artikel gefunden für „' . $q . '“.'];
                }
                $lines = ['Artikel:'];
                foreach ($rows as $r) {
                    $label = trim(($r['article_number'] ?? '') . ' – ' . ($r['name'] ?? ''));
                    $price = number_format((float) ($r['selling_price'] ?? 0), 2, ',', '.') . ' €';
                    $lines[] = '• ID ' . (int) ($r['id'] ?? 0) . ' · ' . $label . ' (' . $price . ')';
                    $links[] = ['label' => $label, 'url' => 'modules/articles/form.php?id=' . (int) $r['id']];
                }
                return ['lines' => $lines, 'links' => $links];

            case 'project':
                $err = self::requireModule('projects');
                if ($err) {
                    return ['error' => $err];
                }
                $rows = self::searchProjects($q, $limit);
                if (!$rows) {
                    return ['empty' => 'Keine Projekte gefunden für „' . $q . '“.'];
                }
                $lines = ['Projekte:'];
                foreach ($rows as $r) {
                    $label = trim(($r['project_number'] ?? '') . ' – ' . ($r['name'] ?? ''));
                    $lines[] = '• ' . $label;
                    $links[] = ['label' => $label, 'url' => 'modules/projects/view.php?id=' . (int) $r['id']];
                }
                return ['lines' => $lines, 'links' => $links];

            case 'offer':
                $err = self::requireModule('offers');
                if ($err) {
                    return ['error' => $err];
                }
                $rows = self::searchOffers($q, $limit);
                if (!$rows) {
                    return ['empty' => 'Keine Angebote gefunden für „' . $q . '“.'];
                }
                $lines = ['Angebote:'];
                foreach ($rows as $r) {
                    $label = trim(($r['offer_number'] ?? '') . ' – ' . ($r['title'] ?? ''));
                    $lines[] = '• ' . $label;
                    $links[] = ['label' => $label, 'url' => 'modules/offers/view.php?id=' . (int) $r['id']];
                }
                return ['lines' => $lines, 'links' => $links];

            case 'order':
                $err = self::requireModule('orders');
                if ($err) {
                    return ['error' => $err];
                }
                $rows = self::searchOrders($q, $limit);
                if (!$rows) {
                    return ['empty' => 'Keine Aufträge gefunden für „' . $q . '“.'];
                }
                $lines = ['Aufträge:'];
                foreach ($rows as $r) {
                    $label = trim(($r['order_number'] ?? '') . ' – ' . ($r['title'] ?? ''));
                    $lines[] = '• ' . $label;
                    $links[] = ['label' => $label, 'url' => 'modules/orders/view.php?id=' . (int) $r['id']];
                }
                return ['lines' => $lines, 'links' => $links];

            case 'invoice':
                $err = self::requireModule('invoices');
                if ($err) {
                    return ['error' => $err];
                }
                $rows = self::searchInvoices($q, $limit);
                if (!$rows) {
                    return ['empty' => 'Keine Rechnungen gefunden für „' . $q . '“.'];
                }
                $lines = ['Rechnungen:'];
                foreach ($rows as $r) {
                    $label = trim(($r['invoice_number'] ?? '') . ' – ' . ($r['title'] ?? ''));
                    $lines[] = '• ' . $label;
                    $links[] = ['label' => $label, 'url' => 'modules/invoices/view.php?id=' . (int) $r['id']];
                }
                return ['lines' => $lines, 'links' => $links];

            default:
                return ['empty' => 'Unbekannter Suchtyp.'];
        }
    }

    /**
     * @param array<string,mixed> $slots
     * @return array<string,mixed>
     */
    private static function prepareAnalytics(array $slots): array
    {
        $metric = (string) ($slots['metric'] ?? 'revenue');
        $days = max(1, min(365, (int) ($slots['days'] ?? 30)));
        $from = date('Y-m-d', strtotime('-' . $days . ' days'));

        if ($metric === 'revenue') {
            if (!db()->tableExists('invoices')) {
                return ['type' => 'message', 'message' => 'Rechnungsdaten nicht verfügbar.'];
            }
            $err = self::requireModule('invoices');
            if ($err) {
                return ['type' => 'message', 'message' => $err];
            }
            $row = db()->fetchOne(
                "SELECT COALESCE(SUM(total_amount),0) AS gross, COALESCE(SUM(paid_amount),0) AS paid, COUNT(*) AS cnt
                 FROM invoices WHERE status NOT IN ('cancelled','draft') AND DATE(invoice_date) >= ?",
                [$from]
            );
            return ['type' => 'message', 'message' => sprintf(
                "Umsatz letzte %d Tage:\n• Rechnungen: %d\n• Brutto: %s €\n• Bezahlt: %s €",
                $days,
                (int) ($row['cnt'] ?? 0),
                number_format((float) ($row['gross'] ?? 0), 2, ',', '.'),
                number_format((float) ($row['paid'] ?? 0), 2, ',', '.')
            )];
        }
        if ($metric === 'open_invoices') {
            $err = self::requireModule('invoices');
            if ($err) {
                return ['type' => 'message', 'message' => $err];
            }
            $rows = db()->fetchAll(
                "SELECT invoice_number, total_amount, paid_amount, due_date, status
                 FROM invoices
                 WHERE status IN ('sent','partially_paid','overdue')
                 ORDER BY due_date ASC LIMIT 15"
            );
            if (!$rows) {
                return ['type' => 'message', 'message' => 'Keine offenen Posten.'];
            }
            $lines = ['Offene Posten:'];
            foreach ($rows as $r) {
                $open = (float) $r['total_amount'] - (float) $r['paid_amount'];
                $lines[] = '• ' . ($r['invoice_number'] ?? '') . ' – offen '
                    . number_format($open, 2, ',', '.') . ' € (fällig ' . ($r['due_date'] ?? '–') . ')';
            }
            return ['type' => 'message', 'message' => implode("\n", $lines)];
        }
        if ($metric === 'low_stock') {
            $err = self::requireModule('articles');
            if ($err) {
                return ['type' => 'message', 'message' => $err];
            }
            $rows = db()->fetchAll(
                'SELECT article_number, name, stock_quantity, reorder_point FROM articles
                 WHERE is_active = 1 AND reorder_point > 0 AND stock_quantity <= reorder_point
                 ORDER BY stock_quantity ASC LIMIT 15'
            );
            if (!$rows) {
                return ['type' => 'message', 'message' => 'Keine Unterbestände gemeldet.'];
            }
            $lines = ['Niedrige Bestände:'];
            foreach ($rows as $r) {
                $lines[] = '• ' . ($r['article_number'] ?? '') . ' ' . ($r['name'] ?? '')
                    . ' – Bestand ' . ($r['stock_quantity'] ?? 0) . ' / Melde ' . ($r['reorder_point'] ?? 0);
            }
            return ['type' => 'message', 'message' => implode("\n", $lines)];
        }
        if ($metric === 'projects') {
            $err = self::requireModule('projects');
            if ($err) {
                return ['type' => 'message', 'message' => $err];
            }
            $rows = db()->fetchAll(
                "SELECT project_number, name, status FROM projects
                 WHERE status IN ('planning','active','on_hold') ORDER BY updated_at DESC LIMIT 15"
            );
            $lines = ['Projektstatus:'];
            foreach ($rows ?: [] as $r) {
                $lines[] = '• ' . ($r['project_number'] ?? '') . ' – ' . ($r['name'] ?? '') . ' [' . ($r['status'] ?? '') . ']';
            }
            return ['type' => 'message', 'message' => count($lines) === 1 ? 'Keine offenen Projekte.' : implode("\n", $lines)];
        }
        return ['type' => 'message', 'message' => 'Unbekannte Auswertung. Verfügbar: Umsatz, offene Posten, Bestände, Projekte.'];
    }

    /**
     * @param array<string,mixed> $slots
     * @return array<string,mixed>
     */
    private static function prepareCreateCustomer(array $slots): array
    {
        $err = self::requireModule('customers');
        if ($err) {
            return ['type' => 'message', 'message' => $err];
        }

        $company = trim((string) ($slots['company_name'] ?? ''));
        $first = trim((string) ($slots['first_name'] ?? ''));
        $last = trim((string) ($slots['last_name'] ?? ''));
        if ($company === '' && $last === '' && $first === '') {
            $fallback = trim((string) ($slots['customer'] ?? ''));
            if ($fallback !== '') {
                $company = $fallback;
            }
        }
        if ($company === '' && $last === '' && $first === '') {
            return self::clarify(
                'Wie heißt der neue Kunde? (Firma oder Vor-/Nachname)',
                'create_customer',
                $slots,
                'customer_name'
            );
        }

        $data = [
            'company_name' => $company !== '' ? $company : null,
            'first_name' => $first !== '' ? $first : null,
            'last_name' => $last !== '' ? $last : null,
            'email' => trim((string) ($slots['email'] ?? '')) ?: null,
            'phone' => trim((string) ($slots['phone'] ?? '')) ?: null,
            'status' => 'active',
            'country' => 'Österreich',
        ];

        $preview = self::customerLabel($data);
        $msg = "Kunden anlegen?\n• " . $preview;
        if (!empty($data['email'])) {
            $msg .= "\n• E-Mail: " . $data['email'];
        }
        if (!empty($data['phone'])) {
            $msg .= "\n• Telefon: " . $data['phone'];
        }

        return [
            'type' => 'confirm',
            'message' => $msg,
            'intent' => 'create_customer',
            'payload' => $data,
            'confirm_label' => 'Kunde anlegen',
        ];
    }

    /**
     * @param array<string,mixed> $slots
     * @return array<string,mixed>
     */
    private static function prepareCreateOffer(array $slots): array
    {
        $err = self::requireModule('offers');
        if ($err) {
            return ['type' => 'message', 'message' => $err];
        }

        if (trim((string) ($slots['customer'] ?? '')) === '') {
            return self::clarify(
                'Für welchen Kunden soll das Angebot erstellt werden?',
                'create_offer',
                $slots,
                'customer'
            );
        }

        $customerRes = self::resolveCustomer($slots['customer'] ?? null);
        if (($customerRes['status'] ?? '') === 'clarify') {
            return self::clarify(
                (string) ($customerRes['message'] ?? 'Welchen Kunden meinen Sie?'),
                'create_offer',
                $slots,
                'customer',
                ['options' => $customerRes['options'] ?? []]
            );
        }
        if (($customerRes['status'] ?? '') !== 'ok') {
            return self::clarify(
                (string) ($customerRes['message'] ?? 'Kunde nicht gefunden.'),
                'create_offer',
                $slots,
                'customer'
            );
        }
        /** @var array<string,mixed> $customer */
        $customer = $customerRes['customer'];
        $slots['customer'] = self::customerLabel($customer);
        $slots['customer_id'] = (int) $customer['id'];

        $projectId = null;
        $projectLabel = null;
        if (!empty($slots['project'])) {
            $pRes = self::resolveProject((string) $slots['project'], (int) $customer['id']);
            if (($pRes['status'] ?? '') === 'clarify') {
                return self::clarify(
                    (string) ($pRes['message'] ?? 'Welches Projekt?'),
                    'create_offer',
                    $slots,
                    'project'
                );
            }
            if (($pRes['status'] ?? '') === 'ok') {
                $projectId = (int) $pRes['project']['id'];
                $projectLabel = trim(($pRes['project']['project_number'] ?? '') . ' – ' . ($pRes['project']['name'] ?? ''));
            }
        }

        $learningNote = '';
        $rawItems = is_array($slots['items'] ?? null) ? $slots['items'] : [];
        $learnMeta = [];
        $requestText = trim((string) ($slots['raw_message'] ?? $slots['title'] ?? ''));
        if ($rawItems === []) {
            $auto = self::suggestItemsFromLearning($requestText, (int) $customer['id']);
            if (!empty($auto['items']) || !empty($auto['raw_items'])) {
                $rawItems = !empty($auto['raw_items']) ? $auto['raw_items'] : [];
                if ($rawItems === [] && !empty($auto['items'])) {
                    // bereits aufgelöst – unten nutzen
                    $rawItems = array_map(static function (array $it): array {
                        return [
                            'query' => (string) ($it['description'] ?? ''),
                            'quantity' => (float) ($it['quantity'] ?? 1),
                            'article_id' => (int) ($it['article_id'] ?? 0),
                            'from_memory' => !empty($it['from_memory']),
                            'from_knowledge' => !empty($it['from_knowledge']),
                        ];
                    }, $auto['items']);
                }
                $learningNote = (string) ($auto['evidence'] ?? '');
                $learnMeta = $auto['meta'] ?? [];
            }
        }
        // Artikel-Recherche: freie Beschreibung → echte Artikel-IDs
        if ($rawItems === [] && $requestText !== '') {
            $research = AssistantArticleResearch::suggestOfferItemsFromRequest($requestText, (int) $customer['id']);
            if (!empty($research['raw_items'])) {
                $rawItems = $research['raw_items'];
                $learningNote = (string) ($research['evidence'] ?? 'Artikel-Recherche');
                $learnMeta = array_merge($learnMeta, is_array($research['meta'] ?? null) ? $research['meta'] : []);
            }
        }

        $itemsRes = $rawItems !== [] ? self::resolveItems($rawItems) : ['status' => 'missing', 'items' => []];
        $needsFallback = (($itemsRes['status'] ?? '') !== 'ok' || empty($itemsRes['items']));
        if ($needsFallback && $requestText !== '') {
            // Research vor Rückfrage: freie Beschreibung oft besser als Parser-Items
            $research = AssistantArticleResearch::suggestOfferItemsFromRequest($requestText, (int) $customer['id']);
            if (!empty($research['raw_items'])) {
                $retry = self::resolveItems($research['raw_items']);
                if (($retry['status'] ?? '') === 'ok' && !empty($retry['items'])) {
                    $itemsRes = $retry;
                    $learningNote = (string) ($research['evidence'] ?? 'Artikel-Recherche');
                    $learnMeta = array_merge($learnMeta, is_array($research['meta'] ?? null) ? $research['meta'] : []);
                    $needsFallback = false;
                }
            }
        }
        if ($needsFallback) {
            $auto = self::suggestItemsFromLearning((string) ($slots['raw_message'] ?? ''), (int) $customer['id']);
            if (!empty($auto['items'])) {
                $itemsRes = ['status' => 'ok', 'items' => $auto['items']];
                $learningNote = (string) ($auto['evidence'] ?? '');
                $learnMeta = $auto['meta'] ?? [];
                $needsFallback = false;
            }
        }
        if (($itemsRes['status'] ?? '') === 'clarify') {
            return self::clarify(
                (string) ($itemsRes['message'] ?? 'Welche Positionen?'),
                'create_offer',
                $slots,
                'items'
            );
        }
        if (($itemsRes['status'] ?? '') !== 'ok' || empty($itemsRes['items'])) {
            return self::clarify(
                'Welche Artikel/Positionen sollen auf das Angebot? '
                . '(z. B. „2x Filter, Pumpe“ oder „Pool 8x5x1,5 mit Sandfolie und Salzfilter“)',
                'create_offer',
                $slots,
                'items'
            );
        }

        $title = trim((string) ($slots['title'] ?? ''));
        if ($title === '') {
            $title = 'Angebot ' . self::customerLabel($customer);
        }

        $taxRate = Settings::getDefaultTaxRate();
        $validDays = method_exists('Settings', 'getDefaultOfferValidityDays')
            ? (int) Settings::getDefaultOfferValidityDays()
            : 30;

        $payload = [
            'customer_id' => (int) $customer['id'],
            'project_id' => $projectId,
            'title' => $title,
            'status' => 'draft',
            'tax_rate' => $taxRate,
            'discount_percent' => 0,
            'valid_until' => date('Y-m-d', strtotime('+' . max(1, $validDays) . ' days')),
            'user_id' => (int) ($_SESSION['user_id'] ?? 0) ?: null,
            'items' => $itemsRes['items'],
            '_learn_meta' => array_merge($learnMeta, [
                'title' => $title,
                'customer_id' => (int) $customer['id'],
                'raw_message' => (string) ($slots['raw_message'] ?? ''),
            ]),
        ];
        $addr = Customer::getDocumentBillingSnapshot($customer);
        $del = Customer::getDocumentDeliverySnapshot($customer);
        $payload = array_merge($payload, $addr, $del);

        $msg = "Angebot anlegen?\n"
            . '• Kunde: ' . self::customerLabel($customer) . "\n"
            . '• Titel: ' . $title . "\n";
        if ($projectLabel) {
            $msg .= '• Projekt: ' . $projectLabel . "\n";
        }
        if ($learningNote !== '') {
            $msg .= '• Wissen: ' . $learningNote . "\n";
        }
        $msg .= "• Positionen:\n";
        $sum = 0.0;
        foreach ($itemsRes['items'] as $it) {
            $sum += (float) $it['total_price'];
            $src = !empty($it['from_memory']) ? ' [gelernt]'
                : (!empty($it['from_knowledge']) ? ' [Historie]'
                : (!empty($it['from_research']) ? ' [Recherche]' : ''));
            $msg .= '  – ' . $it['quantity'] . ' × ' . $it['description']
                . ' à ' . number_format((float) $it['unit_price'], 2, ',', '.') . ' €' . $src . "\n";
        }
        $msg .= '• Netto ca.: ' . number_format($sum, 2, ',', '.') . ' € (zzgl. ' . $taxRate . ' % USt)';
        $next = AssistantKnowledge::suggestNextSteps('angebot ' . ($slots['raw_message'] ?? ''));
        if ($next !== []) {
            $msg .= "\n• Danach typisch: " . implode(' · ', $next);
        }

        return [
            'type' => 'confirm',
            'message' => $msg,
            'intent' => 'create_offer',
            'payload' => $payload,
            'confirm_label' => 'Angebot anlegen',
            'learning_note' => $learningNote,
        ];
    }

    /**
     * @param array<string,mixed> $slots
     * @return array<string,mixed>
     */
    private static function prepareCreateInvoice(array $slots): array
    {
        $err = self::requireModule('invoices');
        if ($err) {
            return ['type' => 'message', 'message' => $err];
        }

        $customer = null;
        $project = null;
        $projectId = null;

        if (!empty($slots['project'])) {
            $pRes = self::resolveProject((string) $slots['project'], null);
            if (($pRes['status'] ?? '') === 'clarify') {
                return self::clarify(
                    (string) ($pRes['message'] ?? 'Welches Projekt?'),
                    'create_invoice',
                    $slots,
                    'project'
                );
            }
            if (($pRes['status'] ?? '') !== 'ok') {
                return self::clarify(
                    (string) ($pRes['message'] ?? 'Projekt nicht gefunden.'),
                    'create_invoice',
                    $slots,
                    'project'
                );
            }
            $project = $pRes['project'];
            $projectId = (int) $project['id'];
            $customer = Customer::getById((int) $project['customer_id']);
            if (!$customer) {
                return self::clarify(
                    'Zum Projekt wurde kein Kunde gefunden. Für welchen Kunden soll die Rechnung erstellt werden?',
                    'create_invoice',
                    $slots,
                    'customer'
                );
            }
        }

        // Antwort auf „Kunde oder Projekt?“: zuerst Projekt, sonst Kunde
        if (!$customer && empty($slots['project'])) {
            $cop = trim((string) ($slots['_customer_or_project'] ?? ''));
            if ($cop !== '') {
                $pTry = self::resolveProject($cop, null);
                if (($pTry['status'] ?? '') === 'ok') {
                    $project = $pTry['project'];
                    $projectId = (int) $project['id'];
                    $slots['project'] = trim(($project['project_number'] ?? '') . ' – ' . ($project['name'] ?? ''));
                    $customer = Customer::getById((int) $project['customer_id']);
                } elseif (($pTry['status'] ?? '') === 'clarify') {
                    return self::clarify(
                        (string) ($pTry['message'] ?? 'Welches Projekt?'),
                        'create_invoice',
                        $slots,
                        'project'
                    );
                } else {
                    $slots['customer'] = $cop;
                }
                unset($slots['_customer_or_project']);
            }
        }

        if (!$customer && !empty($slots['customer'])) {
            $cRes = self::resolveCustomer($slots['customer']);
            if (($cRes['status'] ?? '') === 'clarify') {
                return self::clarify(
                    (string) ($cRes['message'] ?? 'Welchen Kunden meinen Sie?'),
                    'create_invoice',
                    $slots,
                    'customer',
                    ['options' => $cRes['options'] ?? []]
                );
            }
            if (($cRes['status'] ?? '') !== 'ok') {
                return self::clarify(
                    (string) ($cRes['message'] ?? 'Kunde nicht gefunden.'),
                    'create_invoice',
                    $slots,
                    'customer'
                );
            }
            $customer = $cRes['customer'];
            $slots['customer'] = self::customerLabel($customer);
            $slots['customer_id'] = (int) $customer['id'];
        }

        if (!$customer) {
            return self::clarify(
                'Für welchen Kunden oder welches Projekt soll die Rechnung erstellt werden?',
                'create_invoice',
                $slots,
                'customer_or_project'
            );
        }

        $rawItems = is_array($slots['items'] ?? null) ? $slots['items'] : [];
        $items = [];
        $learningNote = '';
        if ($rawItems === []) {
            $auto = self::suggestItemsFromLearning((string) ($slots['raw_message'] ?? $slots['title'] ?? ''), (int) $customer['id']);
            if (!empty($auto['raw_items'])) {
                $rawItems = $auto['raw_items'];
                $learningNote = (string) ($auto['evidence'] ?? '');
            }
        }
        if ($rawItems) {
            $itemsRes = self::resolveItems($rawItems);
            if (($itemsRes['status'] ?? '') === 'clarify') {
                return self::clarify(
                    (string) ($itemsRes['message'] ?? 'Welche Positionen?'),
                    'create_invoice',
                    $slots,
                    'items'
                );
            }
            if (($itemsRes['status'] ?? '') === 'ok') {
                $items = $itemsRes['items'];
            }
        }

        if (!$items) {
            $desc = $project
                ? ('Leistung gemäß Projekt ' . trim(($project['project_number'] ?? '') . ' ' . ($project['name'] ?? '')))
                : ('Leistung gemäß Auftrag / Absprache');
            $items = [[
                'position' => 1,
                'item_type' => 'normal',
                'outline_position' => null,
                'description' => $desc,
                'quantity' => 1,
                'unit' => 'Stk',
                'unit_price' => 0,
                'discount_percent' => 0,
                'discount_amount' => 0,
                'total_price' => 0,
                'article_id' => null,
            ]];
        }

        $title = trim((string) ($slots['title'] ?? ''));
        if ($title === '') {
            $title = $project
                ? ('Rechnung ' . trim((string) ($project['name'] ?? '')))
                : ('Rechnung ' . self::customerLabel($customer));
        }

        $taxRate = Settings::getDefaultTaxRate();
        $dueDays = Settings::getDefaultPaymentTerms();

        $payload = [
            'customer_id' => (int) $customer['id'],
            'project_id' => $projectId,
            'title' => $title,
            'status' => 'draft',
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+' . max(1, $dueDays) . ' days')),
            'tax_rate' => $taxRate,
            'discount_percent' => 0,
            'user_id' => (int) ($_SESSION['user_id'] ?? 0) ?: null,
            'items' => $items,
        ];
        $payload = array_merge(
            $payload,
            Customer::getDocumentBillingSnapshot($customer),
            Customer::getDocumentDeliverySnapshot($customer)
        );

        $msg = "Rechnung (Entwurf) anlegen?\n"
            . '• Kunde: ' . self::customerLabel($customer) . "\n"
            . '• Titel: ' . $title . "\n";
        if ($project) {
            $msg .= '• Projekt: ' . trim(($project['project_number'] ?? '') . ' – ' . ($project['name'] ?? '')) . "\n";
        }
        if ($learningNote !== '') {
            $msg .= '• Wissen: ' . $learningNote . "\n";
        }
        $msg .= "• Positionen:\n";
        foreach ($items as $it) {
            $msg .= '  – ' . $it['quantity'] . ' × ' . $it['description']
                . ' à ' . number_format((float) $it['unit_price'], 2, ',', '.') . " €\n";
        }
        $msg .= 'Hinweis: Die Rechnung wird als Entwurf gespeichert und kann danach bearbeitet werden.';

        return [
            'type' => 'confirm',
            'message' => $msg,
            'intent' => 'create_invoice',
            'payload' => $payload,
            'confirm_label' => 'Rechnung anlegen',
            'learning_note' => $learningNote,
        ];
    }

    /**
     * @param array<string,mixed> $slots
     * @return array<string,mixed>
     */
    private static function prepareCreateOrder(array $slots): array
    {
        $err = self::requireModule('orders');
        if ($err) {
            return ['type' => 'message', 'message' => $err];
        }

        if (trim((string) ($slots['customer'] ?? '')) === '') {
            return self::clarify(
                'Für welchen Kunden soll der Auftrag erstellt werden?',
                'create_order',
                $slots,
                'customer'
            );
        }

        $customerRes = self::resolveCustomer($slots['customer'] ?? null);
        if (($customerRes['status'] ?? '') === 'clarify') {
            return self::clarify(
                (string) ($customerRes['message'] ?? 'Welchen Kunden meinen Sie?'),
                'create_order',
                $slots,
                'customer',
                ['options' => $customerRes['options'] ?? []]
            );
        }
        if (($customerRes['status'] ?? '') !== 'ok') {
            return self::clarify(
                (string) ($customerRes['message'] ?? 'Kunde nicht gefunden.'),
                'create_order',
                $slots,
                'customer'
            );
        }
        /** @var array<string,mixed> $customer */
        $customer = $customerRes['customer'];
        $slots['customer'] = self::customerLabel($customer);
        $slots['customer_id'] = (int) $customer['id'];

        $projectId = null;
        $projectLabel = null;
        if (!empty($slots['project'])) {
            $pRes = self::resolveProject((string) $slots['project'], (int) $customer['id']);
            if (($pRes['status'] ?? '') === 'clarify') {
                return self::clarify(
                    (string) ($pRes['message'] ?? 'Welches Projekt?'),
                    'create_order',
                    $slots,
                    'project'
                );
            }
            if (($pRes['status'] ?? '') === 'ok') {
                $projectId = (int) $pRes['project']['id'];
                $projectLabel = trim(($pRes['project']['project_number'] ?? '') . ' – ' . ($pRes['project']['name'] ?? ''));
            }
        }

        $learningNote = '';
        $rawItems = is_array($slots['items'] ?? null) ? $slots['items'] : [];
        $learnMeta = [];
        if ($rawItems === []) {
            $auto = self::suggestItemsFromLearning((string) ($slots['raw_message'] ?? $slots['title'] ?? ''), (int) $customer['id']);
            if (!empty($auto['items'])) {
                $rawItems = $auto['raw_items'];
                $learningNote = (string) ($auto['evidence'] ?? '');
                $learnMeta = $auto['meta'] ?? [];
            }
        }

        $itemsRes = self::resolveItems($rawItems);
        if (($itemsRes['status'] ?? '') === 'clarify') {
            return self::clarify(
                (string) ($itemsRes['message'] ?? 'Welche Positionen?'),
                'create_order',
                $slots,
                'items'
            );
        }
        if (($itemsRes['status'] ?? '') !== 'ok' || empty($itemsRes['items'])) {
            $auto = self::suggestItemsFromLearning((string) ($slots['raw_message'] ?? ''), (int) $customer['id']);
            if (!empty($auto['items'])) {
                $itemsRes = ['status' => 'ok', 'items' => $auto['items']];
                $learningNote = (string) ($auto['evidence'] ?? '');
                $learnMeta = $auto['meta'] ?? [];
            } else {
                return self::clarify(
                    'Welche Artikel/Positionen sollen auf den Auftrag? (z. B. „2x Filter, Pumpe“)',
                    'create_order',
                    $slots,
                    'items'
                );
            }
        }

        $title = trim((string) ($slots['title'] ?? ''));
        if ($title === '') {
            $title = 'Auftrag ' . self::customerLabel($customer);
        }

        $taxRate = Settings::getDefaultTaxRate();
        $payload = [
            'customer_id' => (int) $customer['id'],
            'project_id' => $projectId,
            'title' => $title,
            'status' => 'draft',
            'tax_rate' => $taxRate,
            'discount_percent' => 0,
            'order_date' => date('Y-m-d'),
            'user_id' => (int) ($_SESSION['user_id'] ?? 0) ?: null,
            'items' => $itemsRes['items'],
            '_learn_meta' => array_merge($learnMeta, [
                'title' => $title,
                'customer_id' => (int) $customer['id'],
                'raw_message' => (string) ($slots['raw_message'] ?? ''),
            ]),
        ];
        $payload = array_merge(
            $payload,
            Customer::getDocumentBillingSnapshot($customer),
            Customer::getDocumentDeliverySnapshot($customer)
        );

        $msg = "Auftrag anlegen?\n"
            . '• Kunde: ' . self::customerLabel($customer) . "\n"
            . '• Titel: ' . $title . "\n";
        if ($projectLabel) {
            $msg .= '• Projekt: ' . $projectLabel . "\n";
        }
        if ($learningNote !== '') {
            $msg .= '• Wissen: ' . $learningNote . "\n";
        }
        $msg .= "• Positionen:\n";
        $sum = 0.0;
        foreach ($itemsRes['items'] as $it) {
            $sum += (float) $it['total_price'];
            $src = !empty($it['from_memory']) ? ' [gelernt]' : (!empty($it['from_knowledge']) ? ' [Historie]' : '');
            $msg .= '  – ' . $it['quantity'] . ' × ' . $it['description']
                . ' à ' . number_format((float) $it['unit_price'], 2, ',', '.') . ' €' . $src . "\n";
        }
        $msg .= '• Netto ca.: ' . number_format($sum, 2, ',', '.') . ' € (zzgl. ' . $taxRate . ' % USt)';

        return [
            'type' => 'confirm',
            'message' => $msg,
            'intent' => 'create_order',
            'payload' => $payload,
            'confirm_label' => 'Auftrag anlegen',
            'learning_note' => $learningNote,
        ];
    }

    /**
     * @param array<string,mixed> $slots
     * @return array<string,mixed>
     */
    private static function prepareCreateAppointment(array $slots): array
    {
        if (!is_file(__DIR__ . '/../crm_suite/crm_suite.class.php')) {
            return ['type' => 'message', 'message' => 'Terminmodul nicht verfügbar.'];
        }
        require_once __DIR__ . '/../crm_suite/crm_suite.class.php';
        if (!db()->tableExists('crm_appointments')) {
            return ['type' => 'message', 'message' => 'Termine-Tabelle fehlt (DB-Update erforderlich).'];
        }

        $customerId = null;
        $customerLabel = null;
        if (!empty($slots['customer'])) {
            $cRes = self::resolveCustomer($slots['customer']);
            if (($cRes['status'] ?? '') === 'clarify') {
                return self::clarify(
                    (string) ($cRes['message'] ?? 'Welchen Kunden meinen Sie?'),
                    'create_appointment',
                    $slots,
                    'customer',
                    ['options' => $cRes['options'] ?? []]
                );
            }
            if (($cRes['status'] ?? '') === 'ok') {
                $customerId = (int) $cRes['customer']['id'];
                $customerLabel = self::customerLabel($cRes['customer']);
                $slots['customer'] = $customerLabel;
                $slots['customer_id'] = $customerId;
            } else {
                return self::clarify(
                    (string) ($cRes['message'] ?? 'Kunde nicht gefunden.'),
                    'create_appointment',
                    $slots,
                    'customer'
                );
            }
        }

        $starts = trim((string) ($slots['starts_at'] ?? ''));
        if ($starts === '') {
            return self::clarify('Wann soll der Termin stattfinden?', 'create_appointment', $slots, 'starts_at');
        }
        $startsNorm = self::normalizeDateTime($starts);
        if ($startsNorm === null) {
            return self::clarify(
                'Datum/Uhrzeit konnte ich nicht lesen. Bitte z. B. „15.08.2026 14:30“ angeben.',
                'create_appointment',
                $slots,
                'starts_at'
            );
        }

        $title = trim((string) ($slots['title'] ?? ''));
        if ($title === '' || $title === 'Termin') {
            $title = $customerLabel ? ('Termin ' . $customerLabel) : 'Termin';
        }

        $payload = [
            'customer_id' => $customerId,
            'title' => $title,
            'starts_at' => $startsNorm,
            'ends_at' => date('Y-m-d H:i:s', strtotime($startsNorm . ' +1 hour')),
            'location' => trim((string) ($slots['location'] ?? '')) ?: null,
            'status' => 'planned',
            'assigned_to' => (int) ($_SESSION['user_id'] ?? 0) ?: null,
            'notes' => trim((string) ($slots['notes'] ?? '')) ?: null,
        ];

        $msg = "Termin anlegen?\n"
            . '• Titel: ' . $title . "\n"
            . '• Start: ' . date('d.m.Y H:i', strtotime($startsNorm));
        if ($customerLabel) {
            $msg .= "\n• Kunde: " . $customerLabel;
        }
        if (!empty($payload['location'])) {
            $msg .= "\n• Ort: " . $payload['location'];
        }

        return [
            'type' => 'confirm',
            'message' => $msg,
            'intent' => 'create_appointment',
            'payload' => $payload,
            'confirm_label' => 'Termin anlegen',
        ];
    }

    /**
     * @param array<string,mixed> $slots
     * @return array<string,mixed>
     */
    private static function prepareCreateTask(array $slots): array
    {
        $title = trim((string) ($slots['title'] ?? ''));
        if ($title === '' || $title === 'Aufgabe') {
            return self::clarify(
                'Welchen Titel soll die Aufgabe haben?',
                'create_task',
                $slots,
                'title'
            );
        }

        $customerId = null;
        $customerLabel = null;
        if (!empty($slots['customer'])) {
            $cRes = self::resolveCustomer($slots['customer']);
            if (($cRes['status'] ?? '') === 'clarify') {
                return self::clarify(
                    (string) ($cRes['message'] ?? 'Welchen Kunden meinen Sie?'),
                    'create_task',
                    $slots,
                    'customer',
                    ['options' => $cRes['options'] ?? []]
                );
            }
            if (($cRes['status'] ?? '') === 'ok') {
                $customerId = (int) $cRes['customer']['id'];
                $customerLabel = self::customerLabel($cRes['customer']);
                $slots['customer'] = $customerLabel;
                $slots['customer_id'] = $customerId;
            } else {
                return self::clarify(
                    (string) ($cRes['message'] ?? 'Kunde nicht gefunden.'),
                    'create_task',
                    $slots,
                    'customer'
                );
            }
        }

        $payload = [
            'title' => $title,
            'description' => trim((string) ($slots['notes'] ?? '')) ?: null,
            'customer_id' => $customerId,
            'assigned_to' => (int) ($_SESSION['user_id'] ?? 0) ?: null,
            'priority' => 'medium',
            'status' => 'open',
            'source' => 'manual',
            'due_date' => date('Y-m-d', strtotime('+2 days')),
        ];

        $msg = "Aufgabe anlegen?\n• Titel: " . $title;
        if ($customerLabel) {
            $msg .= "\n• Kunde: " . $customerLabel;
        }

        return [
            'type' => 'confirm',
            'message' => $msg,
            'intent' => 'create_task',
            'payload' => $payload,
            'confirm_label' => 'Aufgabe anlegen',
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private static function executeCreateCustomer(array $payload): array
    {
        $err = self::requireModule('customers');
        if ($err) {
            return ['success' => false, 'message' => $err];
        }
        $result = Customer::create($payload);
        if (empty($result['success'])) {
            return ['success' => false, 'message' => $result['message'] ?? 'Kunde konnte nicht angelegt werden.'];
        }
        $id = (int) $result['customer_id'];
        return [
            'success' => true,
            'message' => 'Kunde wurde angelegt.',
            'links' => [
                ['label' => 'Kunde öffnen', 'url' => 'modules/customers/view.php?id=' . $id],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private static function executeCreateOffer(array $payload): array
    {
        $err = self::requireModule('offers');
        if ($err) {
            return ['success' => false, 'message' => $err];
        }
        require_once __DIR__ . '/assistant_learning.class.php';
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        $learnMeta = is_array($payload['_learn_meta'] ?? null) ? $payload['_learn_meta'] : [];
        unset($payload['items'], $payload['_learn_meta']);
        $result = Offer::create($payload, $items);
        if (empty($result['success'])) {
            return ['success' => false, 'message' => $result['message'] ?? 'Angebot konnte nicht angelegt werden.'];
        }
        $id = (int) $result['offer_id'];
        $offer = Offer::getById($id);
        $num = $offer['offer_number'] ?? ('#' . $id);

        // Aktiv lernen aus bestätigtem Angebot (Mappings + Paket + Metriken)
        $hints = AssistantMemory::extractPatternHints((string) ($learnMeta['raw_message'] ?? $payload['title'] ?? ''));
        AssistantMemory::learnFromConfirmedOffer($items, array_merge($learnMeta, [
            'dimensions' => $hints['dimensions'],
            'features' => $hints['features'],
            'customer_id' => (int) ($payload['customer_id'] ?? 0),
        ]));
        $patternKey = trim(($hints['dimensions'] ?? '') . ' ' . implode(' ', $hints['features']));
        if ($patternKey === '') {
            $patternKey = (string) ($payload['title'] ?? 'offer');
        }
        AssistantLearning::recordAccept($patternKey, 'suggestion', [
            'title' => (string) ($payload['title'] ?? 'Angebot'),
            'snippet' => (string) ($learnMeta['snippet'] ?? ('Bestätigtes Angebot: ' . $patternKey)),
        ]);
        foreach ($items as $it) {
            $aid = (int) ($it['article_id'] ?? 0);
            if ($aid > 0) {
                AssistantLearning::recordAccept('hist_article:' . $aid, 'suggestion', null);
            }
        }
        try {
            AssistantKnowledge::maybeIndex(false);
        } catch (Throwable $e) {
            // non-blocking
        }

        $next = AssistantKnowledge::suggestNextSteps('angebot erstellt');
        $msg = 'Angebot ' . $num . ' wurde als Entwurf angelegt.';
        if ($next !== []) {
            $msg .= "\nNächste Schritte: " . implode(' · ', $next);
        }
        return [
            'success' => true,
            'message' => $msg,
            'links' => [
                ['label' => 'Angebot öffnen', 'url' => 'modules/offers/view.php?id=' . $id],
                ['label' => 'Bearbeiten', 'url' => 'modules/offers/form.php?id=' . $id],
                ['label' => 'Auftrag erzeugen', 'url' => 'modules/offers/convert.php?id=' . $id],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private static function executeCreateOrder(array $payload): array
    {
        $err = self::requireModule('orders');
        if ($err) {
            return ['success' => false, 'message' => $err];
        }
        require_once __DIR__ . '/assistant_learning.class.php';
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        $learnMeta = is_array($payload['_learn_meta'] ?? null) ? $payload['_learn_meta'] : [];
        unset($payload['items'], $payload['_learn_meta']);
        $result = Order::create($payload, $items);
        if (empty($result['success'])) {
            return ['success' => false, 'message' => $result['message'] ?? 'Auftrag konnte nicht angelegt werden.'];
        }
        $id = (int) $result['order_id'];
        $order = Order::getById($id);
        $num = $order['order_number'] ?? ('#' . $id);

        $hints = AssistantMemory::extractPatternHints((string) ($learnMeta['raw_message'] ?? $payload['title'] ?? ''));
        AssistantMemory::learnFromConfirmedOffer($items, array_merge($learnMeta, [
            'dimensions' => $hints['dimensions'],
            'features' => $hints['features'],
            'customer_id' => (int) ($payload['customer_id'] ?? 0),
        ]));
        try {
            AssistantKnowledge::maybeIndex(false);
        } catch (Throwable $e) {
            // non-blocking
        }

        return [
            'success' => true,
            'message' => 'Auftrag ' . $num . ' wurde als Entwurf angelegt.',
            'links' => [
                ['label' => 'Auftrag öffnen', 'url' => 'modules/orders/view.php?id=' . $id],
                ['label' => 'Bearbeiten', 'url' => 'modules/orders/form.php?id=' . $id],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private static function executeCreateInvoice(array $payload): array
    {
        $err = self::requireModule('invoices');
        if ($err) {
            return ['success' => false, 'message' => $err];
        }
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        unset($payload['items']);
        $result = Invoice::create($payload, $items);
        if (empty($result['success'])) {
            return ['success' => false, 'message' => $result['message'] ?? 'Rechnung konnte nicht angelegt werden.'];
        }
        $id = (int) $result['invoice_id'];
        $inv = Invoice::getById($id);
        $num = $inv['invoice_number'] ?? ('#' . $id);
        return [
            'success' => true,
            'message' => 'Rechnung ' . $num . ' wurde als Entwurf angelegt.',
            'links' => [
                ['label' => 'Rechnung öffnen', 'url' => 'modules/invoices/view.php?id=' . $id],
                ['label' => 'Bearbeiten', 'url' => 'modules/invoices/form.php?id=' . $id],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private static function executeCreateAppointment(array $payload): array
    {
        require_once __DIR__ . '/../crm_suite/crm_suite.class.php';
        try {
            $id = CrmSuite::saveAppointment($payload);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        return [
            'success' => true,
            'message' => 'Termin wurde angelegt.',
            'links' => [
                ['label' => 'Termine öffnen', 'url' => 'modules/crm_suite/appointments.php'],
                ['label' => 'Termin #' . $id, 'url' => 'modules/crm_suite/appointments.php?id=' . $id],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private static function executeCreateTask(array $payload): array
    {
        try {
            $id = CrmTask::create($payload, (int) ($_SESSION['user_id'] ?? 0) ?: null);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        return [
            'success' => true,
            'message' => 'Aufgabe wurde angelegt.',
            'links' => [
                ['label' => 'Aufgabe öffnen', 'url' => 'modules/crm_tasks/view.php?id=' . $id],
            ],
        ];
    }

    /**
     * Kunden-Suchbegriff bereinigen (Anreden, Artikelwörter).
     */
    public static function normalizeCustomerQuery(string $q): string
    {
        // Artikelreste abschneiden („asmir cemal für poolfolie…“ → „asmir cemal“)
        $q = AssistantParser::sanitizeCustomerName($q);
        $q = preg_replace('/^(den|die|das|der|dem|einen?|eine)\s+/ui', '', $q) ?? $q;
        $q = preg_replace('/^(herrn?|frau|hr\.?|fr\.?|firma|kunden?)\s+/ui', '', $q) ?? $q;
        $q = preg_replace('/^(herrn?|frau|hr\.?|fr\.?)\s+/ui', '', trim($q)) ?? $q;
        return trim($q, " \t\n\r\0\x0B.,:;\"'„“");
    }

    /**
     * Fuzzy Kundensuche: Firma, Vor-/Nachname, Vollname, Kontakte, ID.
     *
     * @return list<array<string,mixed>>
     */
    public static function searchCustomers(string $q, int $limit = 10): array
    {
        $q = self::normalizeCustomerQuery($q);
        if ($q === '') {
            return [];
        }
        $limit = max(1, min(50, $limit));

        if (preg_match('/^#?(\d+)$/', $q, $m)) {
            $row = Customer::getById((int) $m[1]);
            return $row ? [$row] : [];
        }

        $likeFull = '%' . $q . '%';
        $params = [];
        $nameParts = "CONCAT(IFNULL(c.first_name,''), ' ', IFNULL(c.last_name,''))";
        $namePartsRev = "CONCAT(IFNULL(c.last_name,''), ' ', IFNULL(c.first_name,''))";
        $nameComma = "CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,''))";

        $or = [
            'c.company_name LIKE ?',
            'c.first_name LIKE ?',
            'c.last_name LIKE ?',
            'c.email LIKE ?',
            'c.customer_number LIKE ?',
            "{$nameParts} LIKE ?",
            "{$namePartsRev} LIKE ?",
            "{$nameComma} LIKE ?",
        ];
        $params = array_merge($params, [$likeFull, $likeFull, $likeFull, $likeFull, $likeFull, $likeFull, $likeFull, $likeFull]);

        $tokens = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($tokens) >= 2) {
            $tokenAnd = [];
            foreach ($tokens as $tok) {
                $tok = trim($tok);
                if (mb_strlen($tok) < 2) {
                    continue;
                }
                $lt = '%' . $tok . '%';
                $tokenAnd[] = '(c.company_name LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ? OR '
                    . $nameParts . ' LIKE ?)';
                $params = array_merge($params, [$lt, $lt, $lt, $lt]);
            }
            if ($tokenAnd !== []) {
                $or[] = '(' . implode(' AND ', $tokenAnd) . ')';
            }
        }

        if (function_exists('db') && db()->tableExists('customer_contacts')) {
            $or[] = 'EXISTS (
                SELECT 1 FROM customer_contacts cc
                WHERE cc.customer_id = c.id
                  AND (
                    cc.first_name LIKE ? OR cc.last_name LIKE ?
                    OR CONCAT(IFNULL(cc.first_name,\'\'), \' \', IFNULL(cc.last_name,\'\')) LIKE ?
                    OR CONCAT(IFNULL(cc.last_name,\'\'), \' \', IFNULL(cc.first_name,\'\')) LIKE ?
                  )
            )';
            $params = array_merge($params, [$likeFull, $likeFull, $likeFull, $likeFull]);
            if (count($tokens) >= 2) {
                $ccAnd = [];
                foreach ($tokens as $tok) {
                    $tok = trim($tok);
                    if (mb_strlen($tok) < 2) {
                        continue;
                    }
                    $lt = '%' . $tok . '%';
                    $ccAnd[] = '(cc.first_name LIKE ? OR cc.last_name LIKE ?)';
                    $params = array_merge($params, [$lt, $lt]);
                }
                if ($ccAnd !== []) {
                    $or[] = 'EXISTS (
                        SELECT 1 FROM customer_contacts cc
                        WHERE cc.customer_id = c.id AND ' . implode(' AND ', $ccAnd) . '
                    )';
                }
            }
        }

        $sql = 'SELECT c.* FROM customers c WHERE (' . implode(' OR ', $or) . ')
                ORDER BY
                  CASE
                    WHEN LOWER(IFNULL(c.company_name,\'\')) = LOWER(?) THEN 0
                    WHEN LOWER(TRIM(CONCAT(IFNULL(c.first_name,\'\'), \' \', IFNULL(c.last_name,\'\')))) = LOWER(?) THEN 0
                    WHEN LOWER(IFNULL(c.last_name,\'\')) = LOWER(?) THEN 1
                    WHEN IFNULL(c.company_name,\'\') LIKE ? THEN 2
                    ELSE 3
                  END,
                  c.company_name ASC, c.last_name ASC, c.first_name ASC
                LIMIT ?';
        $params[] = $q;
        $params[] = $q;
        $params[] = $q;
        $params[] = $likeFull;
        $params[] = $limit;

        try {
            $rows = db()->fetchAll($sql, $params);
            return is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            error_log('Assistant searchCustomers: ' . $e->getMessage());
            // Fallback auf alte Suche
            return Customer::getAll(['search' => $q], $limit, 0);
        }
    }

    /**
     * @param mixed $query
     * @return array<string,mixed>
     */
    private static function resolveCustomer($query): array
    {
        $q = self::normalizeCustomerQuery((string) $query);
        if ($q === '') {
            return ['status' => 'missing', 'message' => 'Kein Kunde angegeben.'];
        }

        $err = self::requireModule('customers');
        if ($err) {
            return ['status' => 'error', 'message' => $err];
        }

        $rows = self::searchCustomers($q, 10);
        if (count($rows) === 1) {
            return ['status' => 'ok', 'customer' => $rows[0]];
        }
        if (count($rows) === 0) {
            return [
                'status' => 'missing',
                'message' => 'Kunde „' . $q . '“ nicht gefunden. Bitte anderen Namen/Firma nennen oder zuerst anlegen.',
            ];
        }

        $qLower = mb_strtolower($q, 'UTF-8');
        foreach ($rows as $r) {
            $label = self::customerLabel($r);
            $full = trim(trim((string) ($r['first_name'] ?? '')) . ' ' . trim((string) ($r['last_name'] ?? '')));
            if (mb_strtolower($label, 'UTF-8') === $qLower
                || mb_strtolower((string) ($r['company_name'] ?? ''), 'UTF-8') === $qLower
                || mb_strtolower($full, 'UTF-8') === $qLower
                || mb_strtolower((string) ($r['last_name'] ?? ''), 'UTF-8') === $qLower
            ) {
                return ['status' => 'ok', 'customer' => $r];
            }
        }

        $opts = [];
        foreach (array_slice($rows, 0, 6) as $r) {
            $opts[] = '• ' . self::customerLabel($r) . ' (#' . (int) $r['id'] . ')';
        }
        return [
            'status' => 'clarify',
            'type' => 'clarify',
            'message' => "Mehrere Kunden passen zu „{$q}“. Welchen meinen Sie?\n"
                . implode("\n", $opts)
                . "\n(Antwort z. B. mit Namen oder #ID)",
            'options' => array_map(static function ($r) {
                return ['id' => (int) $r['id'], 'label' => self::customerLabel($r)];
            }, array_slice($rows, 0, 6)),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function resolveProject(string $query, ?int $customerId): array
    {
        $q = trim($query);
        if ($q === '') {
            return ['status' => 'missing', 'message' => 'Kein Projekt angegeben.'];
        }
        $rows = self::searchProjects($q, 10, $customerId);
        if (count($rows) === 1) {
            return ['status' => 'ok', 'project' => $rows[0]];
        }
        if (count($rows) === 0) {
            return ['status' => 'missing', 'message' => 'Projekt „' . $q . '“ nicht gefunden.'];
        }
        foreach ($rows as $r) {
            if (strcasecmp((string) ($r['project_number'] ?? ''), $q) === 0
                || mb_strtolower((string) ($r['name'] ?? ''), 'UTF-8') === mb_strtolower($q, 'UTF-8')
            ) {
                return ['status' => 'ok', 'project' => $r];
            }
        }
        $opts = [];
        foreach (array_slice($rows, 0, 6) as $r) {
            $opts[] = '• ' . trim(($r['project_number'] ?? '') . ' – ' . ($r['name'] ?? '')) . ' (#' . (int) $r['id'] . ')';
        }
        return [
            'status' => 'clarify',
            'type' => 'clarify',
            'message' => "Mehrere Projekte passen zu „{$q}“:\n" . implode("\n", $opts),
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function searchArticles(string $q, int $limit = 8): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $limit = max(1, min(50, $limit));
        $rows = Article::getAll(['search' => $q, 'is_active' => 1], $limit, 0);
        if ($rows) {
            return self::rankArticlesByQuery($rows, $q);
        }

        // Mehrwort-Suche: alle Tokens müssen vorkommen (sonst zu eng bei "Pool Filter")
        $tokens = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokens = array_values(array_filter($tokens, static fn($t) => mb_strlen(trim((string) $t)) >= 2));
        if (count($tokens) < 2) {
            return [];
        }
        $sql = 'SELECT a.* FROM articles a WHERE a.is_active = 1';
        $params = [];
        foreach ($tokens as $tok) {
            $lt = '%' . $tok . '%';
            $sql .= ' AND (a.article_number LIKE ? OR a.name LIKE ? OR IFNULL(a.description,\'\') LIKE ?
                      OR IFNULL(a.barcode,\'\') LIKE ? OR IFNULL(a.datanorm_matchcode,\'\') LIKE ?)';
            $params = array_merge($params, [$lt, $lt, $lt, $lt, $lt]);
        }
        $sql .= ' ORDER BY a.article_number ASC LIMIT ' . $limit;
        try {
            $rows = db()->fetchAll($sql, $params);
            return is_array($rows) ? self::rankArticlesByQuery($rows, $q) : [];
        } catch (Throwable $e) {
            error_log('Assistant searchArticles: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Treffer mit Namens-Präfix (z. B. „Mehraufwand …“) nach vorn sortieren.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private static function rankArticlesByQuery(array $rows, string $q): array
    {
        $ql = mb_strtolower(trim($q), 'UTF-8');
        if ($ql === '' || $rows === []) {
            return $rows;
        }
        usort($rows, static function ($a, $b) use ($ql) {
            $an = mb_strtolower((string) ($a['name'] ?? ''), 'UTF-8');
            $bn = mb_strtolower((string) ($b['name'] ?? ''), 'UTF-8');
            $ap = mb_strpos($an, $ql) === 0 ? 0 : 1;
            $bp = mb_strpos($bn, $ql) === 0 ? 0 : 1;
            if ($ap !== $bp) {
                return $ap - $bp;
            }
            return strnatcasecmp((string) ($a['article_number'] ?? ''), (string) ($b['article_number'] ?? ''));
        });
        return $rows;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function searchProjects(string $q, int $limit = 10, ?int $customerId = null): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        if (preg_match('/^#?(\d+)$/', $q, $m)) {
            $row = db()->fetchOne(
                'SELECT p.*, c.company_name, c.first_name, c.last_name
                 FROM projects p JOIN customers c ON p.customer_id = c.id WHERE p.id = ?',
                [(int) $m[1]]
            );
            return $row ? [$row] : [];
        }
        $like = '%' . $q . '%';
        $sql = "SELECT p.*, c.company_name, c.first_name, c.last_name
                FROM projects p
                JOIN customers c ON p.customer_id = c.id
                WHERE (p.name LIKE ? OR p.project_number LIKE ?
                       OR c.company_name LIKE ? OR c.last_name LIKE ?
                       OR CONCAT(IFNULL(c.first_name,''), ' ', IFNULL(c.last_name,'')) LIKE ?)";
        $params = [$like, $like, $like, $like, $like];
        if ($customerId !== null && $customerId > 0) {
            $sql .= ' AND p.customer_id = ?';
            $params[] = $customerId;
        }
        $sql .= ' ORDER BY p.created_at DESC LIMIT ' . max(1, min(50, $limit));
        return db()->fetchAll($sql, $params) ?: [];
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function searchOffers(string $q, int $limit = 8): array
    {
        $like = '%' . trim($q) . '%';
        return db()->fetchAll(
            "SELECT o.*, c.company_name, c.first_name, c.last_name
             FROM offers o JOIN customers c ON o.customer_id = c.id
             WHERE o.offer_number LIKE ? OR o.title LIKE ?
                OR c.company_name LIKE ? OR c.last_name LIKE ? OR c.first_name LIKE ?
             ORDER BY o.created_at DESC LIMIT " . max(1, min(50, $limit)),
            [$like, $like, $like, $like, $like]
        ) ?: [];
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function searchOrders(string $q, int $limit = 8): array
    {
        $like = '%' . trim($q) . '%';
        return db()->fetchAll(
            "SELECT o.*, c.company_name, c.first_name, c.last_name
             FROM orders o JOIN customers c ON o.customer_id = c.id
             WHERE o.order_number LIKE ? OR IFNULL(o.title,'') LIKE ?
                OR c.company_name LIKE ? OR c.last_name LIKE ? OR c.first_name LIKE ?
             ORDER BY o.created_at DESC LIMIT " . max(1, min(50, $limit)),
            [$like, $like, $like, $like, $like]
        ) ?: [];
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function searchInvoices(string $q, int $limit = 8): array
    {
        $like = '%' . trim($q) . '%';
        return db()->fetchAll(
            "SELECT i.*, c.company_name, c.first_name, c.last_name
             FROM invoices i JOIN customers c ON i.customer_id = c.id
             WHERE i.invoice_number LIKE ? OR IFNULL(i.title,'') LIKE ?
                OR c.company_name LIKE ? OR c.last_name LIKE ? OR c.first_name LIKE ?
             ORDER BY i.created_at DESC LIMIT " . max(1, min(50, $limit)),
            [$like, $like, $like, $like, $like]
        ) ?: [];
    }

    /**
     * Lernen → Aufgaben: Items aus Memory (User) + Knowledge-Index (ERP-Historie).
     *
     * @return array{items?:list<array<string,mixed>>,raw_items?:list<array<string,mixed>>,evidence?:string,meta?:array<string,mixed>}
     */
    public static function suggestItemsFromLearning(string $text, int $customerId = 0): array
    {
        require_once __DIR__ . '/assistant_learning.class.php';
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        $hints = AssistantMemory::extractPatternHints($text);
        $evidenceParts = [];
        $rawItems = [];
        $seen = [];

        // a) User-bestätigte Pakete / Korrekturen
        $pkgs = AssistantMemory::lookupPackagePatterns($hints['dimensions'], $hints['features'], 3);
        foreach ($pkgs as $pkg) {
            $w = AssistantLearning::weightFor((string) ($pkg['label'] ?? 'pkg'), 'suggestion');
            if ($w < 0.35) {
                continue;
            }
            foreach ((array) ($pkg['payload']['items'] ?? []) as $it) {
                $aid = (int) ($it['article_id'] ?? 0);
                if ($aid <= 0 || isset($seen[$aid])) {
                    continue;
                }
                $seen[$aid] = true;
                $a = Article::getById($aid);
                if (!$a) {
                    continue;
                }
                $rawItems[] = [
                    'query' => (string) ($a['article_number'] ?: $a['name']),
                    'quantity' => (float) ($it['quantity'] ?? 1),
                    'article_id' => $aid,
                    'from_memory' => true,
                    'source_query' => (string) ($pkg['label'] ?? ''),
                ];
            }
            if ($rawItems !== []) {
                $evidenceParts[] = 'Aus früheren Eingaben gelernt („' . ($pkg['label'] ?? 'Paket') . '“)';
                break;
            }
        }

        // Feature-Mappings für Keywords
        foreach ($hints['features'] as $feat) {
            $map = AssistantMemory::lookupArticleMapping($feat);
            if (!$map) {
                continue;
            }
            $aid = (int) $map['article_id'];
            if ($aid <= 0 || isset($seen[$aid])) {
                continue;
            }
            $seen[$aid] = true;
            $a = Article::getById($aid);
            if (!$a) {
                continue;
            }
            $rawItems[] = [
                'query' => $feat,
                'quantity' => 1,
                'article_id' => $aid,
                'from_memory' => true,
                'source_query' => $feat,
            ];
            $evidenceParts[] = 'Mapping „' . $feat . '“ aus Korrekturen/Bestätigungen';
        }

        // b) Historische Belege (Knowledge-Index), Gewichte anwenden
        $hist = AssistantKnowledge::suggestFromHistory($text, $hints['features'], 12);
        if (!empty($hist['items'])) {
            foreach ($hist['items'] as $it) {
                $aid = (int) ($it['article_id'] ?? 0);
                if ($aid <= 0 || isset($seen[$aid])) {
                    continue;
                }
                $key = 'hist_article:' . $aid;
                $w = AssistantLearning::weightFor($key, 'suggestion');
                if ($w < 0.35) {
                    continue;
                }
                $score = (float) ($it['score'] ?? 1) * $w;
                if ($score < 1) {
                    continue;
                }
                $seen[$aid] = true;
                $rawItems[] = [
                    'query' => (string) (($it['article_number'] ?? '') !== '' ? $it['article_number'] : ($it['name'] ?? '')),
                    'quantity' => 1,
                    'article_id' => $aid,
                    'from_knowledge' => true,
                    'source_query' => (string) ($it['name'] ?? ''),
                ];
            }
            if (!empty($hist['evidence'])) {
                $evidenceParts[] = $hist['evidence'];
            }
        }

        // Kunde → häufige Artikel
        if ($customerId > 0 && AssistantKnowledge::tablesReady()) {
            $row = db()->fetchOne(
                "SELECT payload_json, support_count FROM assistant_knowledge_patterns WHERE pattern_key = ?",
                ['customer_articles:' . $customerId]
            );
            if ($row) {
                $payload = json_decode((string) ($row['payload_json'] ?? '{}'), true);
                $ids = is_array($payload['article_ids'] ?? null) ? $payload['article_ids'] : [];
                foreach (array_slice($ids, 0, 5) as $aid) {
                    $aid = (int) $aid;
                    if ($aid <= 0 || isset($seen[$aid])) {
                        continue;
                    }
                    $seen[$aid] = true;
                    $a = Article::getById($aid);
                    if (!$a) {
                        continue;
                    }
                    $rawItems[] = [
                        'query' => (string) ($a['article_number'] ?: $a['name']),
                        'quantity' => 1,
                        'article_id' => $aid,
                        'from_knowledge' => true,
                        'source_query' => 'kunde',
                    ];
                }
                if ($ids !== []) {
                    $evidenceParts[] = 'Häufige Artikel dieses Kunden (Historie)';
                }
            }
        }

        if ($rawItems === []) {
            return [];
        }

        $resolved = self::resolveItems($rawItems);
        if (($resolved['status'] ?? '') !== 'ok') {
            return [
                'raw_items' => $rawItems,
                'evidence' => implode('; ', array_unique($evidenceParts)),
                'meta' => [
                    'dimensions' => $hints['dimensions'],
                    'features' => $hints['features'],
                    'title' => mb_substr($text, 0, 120),
                    'snippet' => 'Angebot aus gelerntem Set: ' . implode(', ', $hints['features']),
                ],
            ];
        }

        // Flags durchreichen
        foreach ($resolved['items'] as &$it) {
            $aid = (int) ($it['article_id'] ?? 0);
            foreach ($rawItems as $r) {
                if ((int) ($r['article_id'] ?? 0) === $aid) {
                    if (!empty($r['from_memory'])) {
                        $it['from_memory'] = true;
                    }
                    if (!empty($r['from_knowledge'])) {
                        $it['from_knowledge'] = true;
                    }
                    if (!empty($r['from_research'])) {
                        $it['from_research'] = true;
                    }
                    $it['source_query'] = $r['source_query'] ?? ($r['query'] ?? '');
                }
            }
        }
        unset($it);

        return [
            'items' => $resolved['items'],
            'raw_items' => $rawItems,
            'evidence' => implode('; ', array_unique($evidenceParts)),
            'meta' => [
                'dimensions' => $hints['dimensions'],
                'features' => $hints['features'],
                'title' => mb_substr($text, 0, 120),
                'snippet' => 'Erfolgreiches Set für: ' . implode(', ', array_merge(
                    $hints['dimensions'] ? [$hints['dimensions']] : [],
                    $hints['features']
                )),
            ],
        ];
    }

    /**
     * @param list<array<string,mixed>> $rawItems
     * @return array<string,mixed>
     */
    private static function resolveItems(array $rawItems): array
    {
        $resolved = [];
        $position = 1;
        $ambiguous = [];

        foreach ($rawItems as $raw) {
            $query = trim((string) ($raw['query'] ?? $raw['description'] ?? $raw['name'] ?? ''));
            $forcedId = (int) ($raw['article_id'] ?? 0);
            if ($query === '' && $forcedId <= 0) {
                continue;
            }
            $qty = isset($raw['quantity']) ? (float) $raw['quantity'] : 1.0;
            if ($qty <= 0) {
                $qty = 1.0;
            }
            $forcedPrice = isset($raw['unit_price']) && $raw['unit_price'] !== null && $raw['unit_price'] !== ''
                ? (float) $raw['unit_price']
                : null;

            $fromMemory = !empty($raw['from_memory']);
            $fromKnowledge = !empty($raw['from_knowledge']);
            $fromResearch = !empty($raw['from_research']);
            $article = null;

            // Priorität a) explizite ID / Memory-Mapping
            if ($forcedId > 0) {
                $article = Article::getById($forcedId);
            }
            if (!$article && $query !== '') {
                $mem = AssistantMemory::lookupArticleMapping($query);
                if ($mem) {
                    $article = Article::getById((int) $mem['article_id']);
                    $fromMemory = true;
                }
            }
            if (!$article && $query !== '') {
                $article = Article::getByArticleNumber($query);
            }
            if (!$article && $query !== '') {
                $article = Article::resolveFromDescription($query);
            }
            $candidates = [];
            if ($article) {
                $candidates = [$article];
            } elseif ($query !== '') {
                $candidates = self::searchArticles($query, 6);
            }

            if (count($candidates) === 0) {
                if ($forcedPrice === null) {
                    $ambiguous[] = 'Artikel „' . $query . '“ nicht gefunden. Bitte Artikelnummer nennen oder Preis angeben (z. B. „Service à 120“).';
                    continue;
                }
                $unitPrice = $forcedPrice;
                $desc = $query;
                $unit = 'Stk';
                $articleId = null;
            } elseif (count($candidates) > 1 && !$article) {
                // Exakter Name?
                $exact = null;
                foreach ($candidates as $c) {
                    if (mb_strtolower(trim((string) ($c['name'] ?? '')), 'UTF-8') === mb_strtolower($query, 'UTF-8')) {
                        $exact = $c;
                        break;
                    }
                }
                if ($exact) {
                    $candidates = [$exact];
                } else {
                    $opts = [];
                    foreach ($candidates as $c) {
                        $opts[] = '• ' . ($c['article_number'] ?? '') . ' – ' . ($c['name'] ?? '');
                    }
                    $ambiguous[] = "Artikel „{$query}“ ist nicht eindeutig:\n" . implode("\n", $opts);
                    continue;
                }
            }

            if (count($candidates) >= 1) {
                $a = $candidates[0];
                $unitPrice = $forcedPrice !== null ? $forcedPrice : (float) ($a['selling_price'] ?? 0);
                $desc = trim((string) (($a['article_number'] ?? '') !== '' ? ($a['article_number'] . ' – ' . ($a['name'] ?? '')) : ($a['name'] ?? $query)));
                $unit = trim((string) ($a['unit'] ?? 'Stk')) ?: 'Stk';
                $articleId = (int) $a['id'];
            }

            $total = round($qty * ($unitPrice ?? 0), 2);
            $rowOut = [
                'position' => $position++,
                'item_type' => 'normal',
                'outline_position' => null,
                'description' => $desc ?? $query,
                'quantity' => $qty,
                'unit' => $unit ?? 'Stk',
                'unit_price' => $unitPrice ?? 0,
                'discount_percent' => 0,
                'discount_amount' => 0,
                'total_price' => $total,
                'article_id' => $articleId ?? null,
                'source_query' => $query !== '' ? $query : (string) ($raw['source_query'] ?? ''),
            ];
            if ($fromMemory) {
                $rowOut['from_memory'] = true;
            }
            if ($fromKnowledge) {
                $rowOut['from_knowledge'] = true;
            }
            if ($fromResearch) {
                $rowOut['from_research'] = true;
            }
            $resolved[] = $rowOut;
        }

        if ($ambiguous) {
            return [
                'status' => 'clarify',
                'type' => 'clarify',
                'message' => implode("\n\n", $ambiguous),
            ];
        }
        if (!$resolved) {
            return ['status' => 'missing', 'message' => 'Keine Positionen erkannt.'];
        }
        return ['status' => 'ok', 'items' => $resolved];
    }

    /**
     * @param array<string,mixed> $c
     */
    private static function customerLabel(array $c): string
    {
        $company = trim((string) ($c['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        $name = trim(trim((string) ($c['first_name'] ?? '')) . ' ' . trim((string) ($c['last_name'] ?? '')));
        return $name !== '' ? $name : ('Kunde #' . (int) ($c['id'] ?? 0));
    }

    private static function normalizeDateTime(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            $ts = strtotime($value);
            return $ts ? date('Y-m-d H:i:s', $ts) : null;
        }
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2,4})(?:\s+(\d{1,2})[:\.](\d{2}))?/', $value, $m)) {
            $y = (int) $m[3];
            if ($y < 100) {
                $y += 2000;
            }
            $h = isset($m[4]) ? (int) $m[4] : 9;
            $i = isset($m[5]) ? (int) $m[5] : 0;
            return sprintf('%04d-%02d-%02d %02d:%02d:00', $y, (int) $m[2], (int) $m[1], $h, $i);
        }
        $ts = strtotime($value);
        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }
}
