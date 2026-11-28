<?php
/**
 * Tool-/Function-Calling Registry für den ERP-Assistenten
 */
declare(strict_types=1);

require_once __DIR__ . '/assistant_actions.class.php';
require_once __DIR__ . '/assistant_knowledge.class.php';
require_once __DIR__ . '/assistant_memory.class.php';
require_once __DIR__ . '/assistant_learning.class.php';
require_once __DIR__ . '/assistant_erp_handbook.class.php';
require_once __DIR__ . '/assistant_article_research.class.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../articles/article.class.php';
require_once __DIR__ . '/../offers/offer.class.php';
require_once __DIR__ . '/../invoices/invoice.class.php';
require_once __DIR__ . '/../orders/order.class.php';
require_once __DIR__ . '/../projects/project.class.php';
require_once __DIR__ . '/../settings/settings.class.php';

class AssistantTools
{
    /** @return list<array<string,mixed>> */
    public static function openaiToolSchemas(): array
    {
        $props = static function (array $properties, array $required = []): array {
            return ['type' => 'object', 'properties' => $properties, 'required' => $required];
        };
        $tools = [
            ['name' => 'search_erp', 'description' => 'Suche in Kunden, Artikeln, Projekten, Angeboten, Rechnungen, Aufträgen. Bei Artikeln Volltext (Name, Nummer, Beschreibung). Für Listen (z. B. Mehraufwand) type=article und limit 40.', 'parameters' => $props([
                'query' => ['type' => 'string'],
                'type' => ['type' => 'string', 'enum' => ['customer', 'article', 'project', 'offer', 'invoice', 'order', 'all']],
                'limit' => ['type' => 'integer', 'description' => 'Max. Treffer (Artikel-Listen z. B. 40, Maximum 50)'],
            ], ['query'])],
            ['name' => 'suggest_articles_for_request', 'description' => 'Intelligente Artikelvorschläge: Memory → Knowledge → Artikel-Recherche (Stamm) → Suche. Für freie Beschreibungen (Pool, Sets).', 'parameters' => $props([
                'request_text' => ['type' => 'string'],
                'customer_name' => ['type' => 'string'],
            ], ['request_text'])],
            ['name' => 'propose_create_offer', 'description' => 'Angebot vorbereiten (Bestätigung nötig). Nutzt Lernen + Artikel-Recherche; request_text mit freier Beschreibung (z.B. Pool 8x5x1,5 Sandfolie Salzfilter). Nur echte Artikel-IDs.', 'parameters' => $props([
                'customer' => ['type' => 'string'],
                'project' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'request_text' => ['type' => 'string'],
                'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                    'query' => ['type' => 'string'],
                    'quantity' => ['type' => 'number'],
                    'unit_price' => ['type' => 'number'],
                    'article_id' => ['type' => 'integer'],
                ]]],
            ], ['customer'])],
            ['name' => 'propose_create_order', 'description' => 'Auftrag (Entwurf) vorbereiten (Bestätigung nötig). Nutzt Lernen automatisch.', 'parameters' => $props([
                'customer' => ['type' => 'string'],
                'project' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'request_text' => ['type' => 'string'],
                'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                    'query' => ['type' => 'string'],
                    'quantity' => ['type' => 'number'],
                    'unit_price' => ['type' => 'number'],
                    'article_id' => ['type' => 'integer'],
                ]]],
            ], ['customer'])],
            ['name' => 'propose_create_invoice', 'description' => 'Rechnung (Entwurf) vorbereiten', 'parameters' => $props([
                'customer' => ['type' => 'string'],
                'project' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'request_text' => ['type' => 'string'],
                'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                    'query' => ['type' => 'string'],
                    'quantity' => ['type' => 'number'],
                    'unit_price' => ['type' => 'number'],
                    'article_id' => ['type' => 'integer'],
                ]]],
            ])],
            ['name' => 'propose_create_customer', 'description' => 'Kundenanlage vorbereiten', 'parameters' => $props([
                'company_name' => ['type' => 'string'],
                'first_name' => ['type' => 'string'],
                'last_name' => ['type' => 'string'],
                'email' => ['type' => 'string'],
                'phone' => ['type' => 'string'],
            ])],
            ['name' => 'propose_create_appointment', 'description' => 'Termin vorbereiten', 'parameters' => $props([
                'customer' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'starts_at' => ['type' => 'string'],
                'location' => ['type' => 'string'],
            ], ['starts_at'])],
            ['name' => 'propose_create_task', 'description' => 'Aufgabe/Lead vorbereiten', 'parameters' => $props([
                'title' => ['type' => 'string'],
                'customer' => ['type' => 'string'],
                'notes' => ['type' => 'string'],
            ], ['title'])],
            ['name' => 'get_analytics', 'description' => 'Auswertungen: Umsatz, offene Posten, Bestände, Projekte', 'parameters' => $props([
                'metric' => ['type' => 'string', 'enum' => ['revenue', 'open_invoices', 'low_stock', 'projects']],
                'days' => ['type' => 'integer'],
            ], ['metric'])],
            ['name' => 'remember_correction', 'description' => 'User-Korrektur lernen: Phrase → Artikel', 'parameters' => $props([
                'phrase' => ['type' => 'string'],
                'article_id' => ['type' => 'integer'],
                'article_query' => ['type' => 'string'],
            ], ['phrase'])],
            ['name' => 'reject_suggestion', 'description' => 'Vorschlag downvoten (Selbstweiterentwicklung)', 'parameters' => $props([
                'pattern_key' => ['type' => 'string'],
                'reason' => ['type' => 'string'],
            ], ['pattern_key'])],
            ['name' => 'refresh_knowledge_index', 'description' => 'Beleg-Knowledge-Index und ERP-Handbuch aktualisieren', 'parameters' => $props([
                'full' => ['type' => 'boolean'],
            ])],
            ['name' => 'run_article_research_batch', 'description' => 'Artikel-Recherche-Batch starten/fortsetzen (braucht API-Key; speichert Kurzinfos pro Artikel)', 'parameters' => $props([
                'limit' => ['type' => 'integer', 'description' => 'Artikel pro Lauf (1–20, Default 8)'],
            ])],
            ['name' => 'get_erp_knowledge', 'description' => 'ERP-Systemwissen abrufen: Module, Flows (z.B. Angebot erstellen), Entities, verfügbare Tools', 'parameters' => $props([
                'topic' => ['type' => 'string', 'description' => 'z.B. angebot, module, tools, kunde, rechnung'],
            ])],
            ['name' => 'get_customer', 'description' => 'Kundendetails anhand ID oder Name laden', 'parameters' => $props([
                'customer_id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
            ])],
            ['name' => 'get_article', 'description' => 'Artikeldetails anhand ID oder Nummer/Name', 'parameters' => $props([
                'article_id' => ['type' => 'integer'],
                'query' => ['type' => 'string'],
            ])],
            ['name' => 'plan_complex_task', 'description' => 'Mehrstufigen Plan für eine komplexe ERP-Aufgabe skizzieren (ohne zu schreiben)', 'parameters' => $props([
                'goal' => ['type' => 'string'],
            ], ['goal'])],
            ['name' => 'suggest_next_steps', 'description' => 'Typische Folgeaufgaben aus Historie/Playbooks', 'parameters' => $props([
                'context' => ['type' => 'string'],
            ], ['context'])],
            ['name' => 'help', 'description' => 'Fähigkeiten erklären', 'parameters' => $props([])],
        ];

        $out = [];
        foreach ($tools as $t) {
            $out[] = [
                'type' => 'function',
                'function' => [
                    'name' => $t['name'],
                    'description' => $t['description'],
                    'parameters' => $t['parameters'],
                ],
            ];
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    public static function execute(string $name, array $args): array
    {
        switch ($name) {
            case 'search_erp':
                $stype = strtolower(trim((string) ($args['type'] ?? 'all')));
                if ($stype === '' || $stype === 'null') {
                    $stype = 'all';
                }
                return AssistantActions::prepare([
                    'intent' => 'search',
                    'slots' => [
                        'search_query' => (string) ($args['query'] ?? ''),
                        'search_type' => $stype,
                        'search_limit' => (int) ($args['limit'] ?? 0),
                    ],
                    'clarification' => null,
                    'raw_message' => (string) ($args['query'] ?? ''),
                ]);
            case 'suggest_articles_for_request':
                return self::toolSuggestArticles($args);
            case 'propose_create_offer':
                $items = is_array($args['items'] ?? null) ? $args['items'] : [];
                return AssistantActions::prepare([
                    'intent' => 'create_offer',
                    'slots' => [
                        'customer' => $args['customer'] ?? null,
                        'project' => $args['project'] ?? null,
                        'title' => $args['title'] ?? null,
                        'items' => $items,
                        'raw_message' => (string) ($args['request_text'] ?? $args['title'] ?? ''),
                    ],
                    'clarification' => null,
                    'raw_message' => (string) ($args['request_text'] ?? ''),
                ]);
            case 'propose_create_order':
                $items = is_array($args['items'] ?? null) ? $args['items'] : [];
                return AssistantActions::prepare([
                    'intent' => 'create_order',
                    'slots' => [
                        'customer' => $args['customer'] ?? null,
                        'project' => $args['project'] ?? null,
                        'title' => $args['title'] ?? null,
                        'items' => $items,
                        'raw_message' => (string) ($args['request_text'] ?? $args['title'] ?? ''),
                    ],
                    'clarification' => null,
                    'raw_message' => (string) ($args['request_text'] ?? ''),
                ]);
            case 'propose_create_invoice':
                return AssistantActions::prepare([
                    'intent' => 'create_invoice',
                    'slots' => [
                        'customer' => $args['customer'] ?? null,
                        'project' => $args['project'] ?? null,
                        'title' => $args['title'] ?? null,
                        'items' => is_array($args['items'] ?? null) ? $args['items'] : [],
                        'raw_message' => (string) ($args['request_text'] ?? ''),
                    ],
                    'clarification' => null,
                    'raw_message' => (string) ($args['request_text'] ?? ''),
                ]);
            case 'propose_create_customer':
                return AssistantActions::prepare([
                    'intent' => 'create_customer',
                    'slots' => $args,
                    'clarification' => null,
                    'raw_message' => '',
                ]);
            case 'propose_create_appointment':
                return AssistantActions::prepare([
                    'intent' => 'create_appointment',
                    'slots' => $args,
                    'clarification' => null,
                    'raw_message' => '',
                ]);
            case 'propose_create_task':
                return AssistantActions::prepare([
                    'intent' => 'create_task',
                    'slots' => $args,
                    'clarification' => null,
                    'raw_message' => '',
                ]);
            case 'get_analytics':
                return AssistantActions::prepare([
                    'intent' => 'analytics',
                    'slots' => [
                        'metric' => (string) ($args['metric'] ?? 'revenue'),
                        'days' => (int) ($args['days'] ?? 30),
                    ],
                    'clarification' => null,
                    'raw_message' => '',
                ]);
            case 'remember_correction':
                return self::toolRememberCorrection($args);
            case 'reject_suggestion':
                AssistantLearning::recordReject((string) ($args['pattern_key'] ?? ''), 'suggestion', [
                    'reason' => (string) ($args['reason'] ?? ''),
                ]);
                return ['type' => 'message', 'message' => 'Vorschlag abgewertet – zukünftige Rankings berücksichtigen das.'];
            case 'refresh_knowledge_index':
                $res = !empty($args['full'])
                    ? AssistantKnowledge::rebuildIndex(true)
                    : AssistantKnowledge::maybeIndex(true);
                $hb = AssistantErpHandbook::maybeRebuild(true);
                $msg = trim(($res['message'] ?? 'Index aktualisiert.') . ' ' . ($hb['message'] ?? ''));
                return ['type' => 'message', 'message' => $msg, 'stats' => array_merge($res['stats'] ?? [], $hb['stats'] ?? [])];
            case 'run_article_research_batch':
                $limit = (int) ($args['limit'] ?? 8);
                $batch = AssistantArticleResearch::runBatch($limit > 0 ? $limit : 8, 'batch');
                return [
                    'type' => 'message',
                    'message' => (string) ($batch['message'] ?? 'Research-Batch beendet.'),
                    'stats' => $batch['stats'] ?? [],
                    'status' => AssistantArticleResearch::getStatus(),
                ];
            case 'get_erp_knowledge':
                return self::toolErpKnowledge($args);
            case 'get_customer':
                return self::toolGetCustomer($args);
            case 'get_article':
                return self::toolGetArticle($args);
            case 'plan_complex_task':
                return self::toolPlanTask($args);
            case 'suggest_next_steps':
                $steps = AssistantKnowledge::suggestNextSteps((string) ($args['context'] ?? ''));
                return ['type' => 'message', 'message' => $steps !== [] ? ("Nächste Schritte:\n• " . implode("\n• ", $steps)) : 'Keine typischen Folgeschritte erkannt.'];
            case 'help':
                return ['type' => 'message', 'message' => AssistantActions::helpText()];
            default:
                return ['type' => 'message', 'message' => 'Unbekanntes Tool: ' . $name];
        }
    }

    /** @param array<string,mixed> $args */
    private static function toolErpKnowledge(array $args): array
    {
        $topic = trim((string) ($args['topic'] ?? 'overview'));
        $hits = AssistantErpHandbook::retrieveRelevant($topic !== '' ? $topic : 'module flow tools', 8);
        if ($hits === []) {
            $block = AssistantErpHandbook::promptBlock($topic, 4);
            return ['type' => 'message', 'message' => $block !== '' ? $block : 'Kein ERP-Wissen indexiert. Bitte Wissen aktualisieren.'];
        }
        $lines = ['ERP-Wissen zu „' . $topic . '“:'];
        foreach ($hits as $h) {
            $lines[] = '• ' . $h['title'] . ': ' . mb_substr(str_replace("\n", ' ', $h['content']), 0, 280);
        }
        return ['type' => 'message', 'message' => implode("\n", $lines), 'data' => $hits];
    }

    /** @param array<string,mixed> $args */
    private static function toolGetCustomer(array $args): array
    {
        $id = (int) ($args['customer_id'] ?? 0);
        $name = trim((string) ($args['name'] ?? ''));
        $c = null;
        if ($id > 0) {
            $c = Customer::getById($id);
        } elseif ($name !== '') {
            $hits = AssistantActions::searchCustomers($name, 5);
            if (count($hits) === 1) {
                $c = Customer::getById((int) ($hits[0]['id'] ?? 0));
            } elseif ($hits !== []) {
                $lines = ['Mehrere Kunden gefunden:'];
                foreach ($hits as $h) {
                    $lines[] = '• #' . ($h['id'] ?? '') . ' ' . trim(($h['company_name'] ?? '') . ' ' . ($h['last_name'] ?? ''));
                }
                return ['type' => 'message', 'message' => implode("\n", $lines), 'data' => $hits];
            }
        }
        if (!$c) {
            return ['type' => 'message', 'message' => 'Kunde nicht gefunden.'];
        }
        $label = trim((string) (($c['company_name'] ?? '') !== '' ? $c['company_name'] : trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''))));
        $msg = sprintf(
            "Kunde #%d: %s\nE-Mail: %s\nTelefon: %s\nOrt: %s",
            (int) $c['id'],
            $label,
            (string) ($c['email'] ?? '–'),
            (string) ($c['phone'] ?? ($c['mobile'] ?? '–')),
            (string) ($c['city'] ?? '–')
        );
        return ['type' => 'message', 'message' => $msg, 'data' => ['customer_id' => (int) $c['id'], 'label' => $label]];
    }

    /** @param array<string,mixed> $args */
    private static function toolGetArticle(array $args): array
    {
        $id = (int) ($args['article_id'] ?? 0);
        $q = trim((string) ($args['query'] ?? ''));
        $a = null;
        if ($id > 0) {
            $a = Article::getById($id);
        } elseif ($q !== '') {
            $a = Article::getByArticleNumber($q) ?: Article::resolveFromDescription($q);
            if (!$a) {
                $hits = AssistantActions::searchArticles($q, 5);
                if (count($hits) === 1) {
                    $a = $hits[0];
                } elseif ($hits !== []) {
                    $lines = ['Mehrere Artikel:'];
                    foreach ($hits as $h) {
                        $lines[] = '• #' . ($h['id'] ?? '') . ' ' . ($h['article_number'] ?? '') . ' – ' . ($h['name'] ?? '');
                    }
                    return ['type' => 'message', 'message' => implode("\n", $lines), 'data' => $hits];
                }
            }
        }
        if (!$a) {
            return ['type' => 'message', 'message' => 'Artikel nicht gefunden.'];
        }
        $msg = sprintf(
            "Artikel #%d: %s – %s\nPreis: %s € · Bestand: %s %s",
            (int) ($a['id'] ?? 0),
            (string) ($a['article_number'] ?? ''),
            (string) ($a['name'] ?? ''),
            number_format((float) ($a['selling_price'] ?? 0), 2, ',', '.'),
            (string) ($a['stock_quantity'] ?? '–'),
            (string) ($a['unit'] ?? '')
        );
        return ['type' => 'message', 'message' => $msg, 'data' => ['article_id' => (int) ($a['id'] ?? 0)]];
    }

    /** @param array<string,mixed> $args */
    private static function toolPlanTask(array $args): array
    {
        $goal = trim((string) ($args['goal'] ?? ''));
        $flowHits = AssistantErpHandbook::retrieveRelevant($goal !== '' ? $goal : 'komplexe verkaufsaufgabe angebot', 4);
        $lines = ['Plan für: ' . ($goal !== '' ? $goal : 'ERP-Aufgabe')];
        $lines[] = '1. Ziel und fehlende Slots klären (Kunde, Positionen, Termin …)';
        $lines[] = '2. Stammdaten suchen (search_erp / get_customer / get_article)';
        $lines[] = '3. Bei Sets/freier Beschreibung: suggest_articles_for_request (Memory → Historie → Recherche)';
        $lines[] = '4. Nur echte Artikel-IDs; Mengen schätzen (z.B. Folie m²)';
        $lines[] = '5. Entwurf mit propose_* vorbereiten';
        $lines[] = '6. User-Bestätigung abwarten, dann anlegen';
        if ($flowHits !== []) {
            $lines[] = '';
            $lines[] = 'Passende System-Flows:';
            foreach ($flowHits as $h) {
                if (($h['kind'] ?? '') === 'flow' || str_contains(mb_strtolower($h['title'], 'UTF-8'), 'wie')) {
                    $lines[] = '• ' . $h['title'];
                }
            }
        }
        $next = AssistantKnowledge::suggestNextSteps($goal);
        if ($next !== []) {
            $lines[] = 'Danach typisch: ' . implode('; ', $next);
        }
        return ['type' => 'message', 'message' => implode("\n", $lines)];
    }

    /** @param array<string,mixed> $args */
    private static function toolSuggestArticles(array $args): array
    {
        $text = trim((string) ($args['request_text'] ?? ''));
        $learned = AssistantActions::suggestItemsFromLearning($text, 0);
        $lines = [];
        if (!empty($learned['evidence'])) {
            $lines[] = $learned['evidence'];
        }
        $items = $learned['items'] ?? [];
        $evidence = (string) ($learned['evidence'] ?? '');
        if ($items === [] && !empty($learned['raw_items'])) {
            foreach ($learned['raw_items'] as $r) {
                $lines[] = '• ' . ($r['query'] ?? '') . (empty($r['from_memory']) ? '' : ' [gelernt]');
            }
        } else {
            foreach ($items as $it) {
                $tag = !empty($it['from_memory']) ? ' [gelernt]' : (!empty($it['from_knowledge']) ? ' [Historie]' : '');
                $lines[] = '• ' . ($it['description'] ?? '') . ' – '
                    . number_format((float) ($it['unit_price'] ?? 0), 2, ',', '.') . ' €' . $tag;
            }
        }
        if ($items === [] && empty($learned['raw_items'])) {
            $research = AssistantArticleResearch::suggestOfferItemsFromRequest($text, 0);
            if (!empty($research['raw_items'])) {
                if (!empty($research['evidence'])) {
                    $evidence = (string) $research['evidence'];
                    $lines[] = $evidence;
                }
                foreach ($research['raw_items'] as $r) {
                    $aid = (int) ($r['article_id'] ?? 0);
                    $a = $aid > 0 ? Article::getById($aid) : null;
                    $label = $a
                        ? (($a['article_number'] ?? '') . ' – ' . ($a['name'] ?? ''))
                        : (string) ($r['query'] ?? '');
                    $lines[] = '• ' . ($r['quantity'] ?? 1) . ' × ' . $label
                        . ' [Recherche]'
                        . (!empty($r['source_query']) ? ' – ' . $r['source_query'] : '');
                }
            }
        }
        if ($lines === []) {
            $arts = AssistantActions::searchArticles($text, 8);
            foreach ($arts as $a) {
                $lines[] = '• ' . ($a['article_number'] ?? '') . ' – ' . ($a['name'] ?? '');
            }
            if ($lines === []) {
                return ['type' => 'message', 'message' => 'Keine passenden Artikel/Sets gefunden.'];
            }
            array_unshift($lines, 'Artikelsuche:');
        }
        return [
            'type' => 'message',
            'message' => implode("\n", $lines),
            'learned_items' => $items,
            'evidence' => $evidence,
        ];
    }

    /** @param array<string,mixed> $args */
    private static function toolAnalytics(array $args): array
    {
        $metric = (string) ($args['metric'] ?? 'revenue');
        $days = max(1, min(365, (int) ($args['days'] ?? 30)));
        $from = date('Y-m-d', strtotime('-' . $days . ' days'));

        if ($metric === 'revenue' && db()->tableExists('invoices')) {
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
        if ($metric === 'open_invoices' && db()->tableExists('invoices')) {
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
        if ($metric === 'low_stock' && db()->tableExists('articles')) {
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
        if ($metric === 'projects' && db()->tableExists('projects')) {
            $rows = db()->fetchAll(
                "SELECT project_number, name, status FROM projects
                 WHERE status IN ('planning','active','on_hold') ORDER BY updated_at DESC LIMIT 15"
            );
            $lines = ['Projektstatus:'];
            foreach ($rows as $r) {
                $lines[] = '• ' . ($r['project_number'] ?? '') . ' – ' . ($r['name'] ?? '') . ' [' . ($r['status'] ?? '') . ']';
            }
            return ['type' => 'message', 'message' => $lines === ['Projektstatus:'] ? 'Keine offenen Projekte.' : implode("\n", $lines)];
        }
        return ['type' => 'message', 'message' => 'Auswertung nicht verfügbar.'];
    }

    /** @param array<string,mixed> $args */
    private static function toolRememberCorrection(array $args): array
    {
        $phrase = trim((string) ($args['phrase'] ?? ''));
        $aid = (int) ($args['article_id'] ?? 0);
        if ($aid <= 0 && !empty($args['article_query'])) {
            $a = Article::getByArticleNumber((string) $args['article_query'])
                ?: Article::resolveFromDescription((string) $args['article_query']);
            $aid = (int) ($a['id'] ?? 0);
        }
        if ($phrase === '' || $aid <= 0) {
            return ['type' => 'clarify', 'message' => 'Bitte Phrase und Artikel angeben.'];
        }
        $a = Article::getById($aid);
        AssistantMemory::rememberCorrection($phrase, $aid, $a ? (($a['article_number'] ?? '') . ' – ' . ($a['name'] ?? '')) : null);
        AssistantLearning::recordAccept('map:' . $phrase, 'correction', ['article_id' => $aid]);
        return ['type' => 'message', 'message' => 'Korrektur gespeichert: „' . $phrase . '“ → Artikel #' . $aid . ' (wird künftig priorisiert).'];
    }
}
