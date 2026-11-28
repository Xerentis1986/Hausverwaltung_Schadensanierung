<?php
/**
 * Helix Presets – ERP-Platzhalter (Parse + Resolve gegen Stammdaten/Belege)
 *
 * Syntax (Doppel-Klammern):
 *   {{kunde.name}} / {{kunde.id}} / {{kunde.firma}}
 *   {{artikel:ART-NR}} / {{artikel.id:123}} / {{artikel.suche:Salzfilter}}
 *   {{angebot.nummer}} / {{projekt:...}} / {{lieferant:...}}
 *   {{menge:2}} / {{angebot.titel:Pool Standard}}
 *   {{input:kundenname}} – fragt nach, wenn fehlend
 */
declare(strict_types=1);

require_once __DIR__ . '/assistant_actions.class.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../articles/article.class.php';
require_once __DIR__ . '/../offers/offer.class.php';
require_once __DIR__ . '/../orders/order.class.php';
require_once __DIR__ . '/../invoices/invoice.class.php';
require_once __DIR__ . '/../projects/project.class.php';

class AssistantPresetPlaceholders
{
    private const TOKEN_RE = '/\{\{\s*([^{}]+?)\s*\}\}/u';

    /** Entity-Aliase → kanonischer Key */
    private const ENTITY_ALIASES = [
        'kunde' => 'kunde',
        'customer' => 'kunde',
        'artikel' => 'artikel',
        'article' => 'artikel',
        'angebot' => 'angebot',
        'offer' => 'angebot',
        'projekt' => 'projekt',
        'project' => 'projekt',
        'lieferant' => 'lieferant',
        'supplier' => 'lieferant',
        'rechnung' => 'rechnung',
        'invoice' => 'rechnung',
        'auftrag' => 'auftrag',
        'order' => 'auftrag',
        'menge' => 'menge',
        'qty' => 'menge',
        'quantity' => 'menge',
        'input' => 'input',
    ];

    /**
     * Katalog für Settings-UI / Picker-Kurzliste.
     *
     * @return list<array{token:string,label:string,group:string,hint:string}>
     */
    public static function catalog(): array
    {
        return [
            ['token' => '{{kunde.name}}', 'label' => 'Kunde – Anzeigename', 'group' => 'kunde', 'hint' => 'Aus Kontext oder Rückfrage'],
            ['token' => '{{kunde.id}}', 'label' => 'Kunde – ID', 'group' => 'kunde', 'hint' => 'Numerische Kunden-ID'],
            ['token' => '{{kunde.firma}}', 'label' => 'Kunde – Firma', 'group' => 'kunde', 'hint' => 'company_name'],
            ['token' => '{{kunde.nummer}}', 'label' => 'Kunde – Nummer', 'group' => 'kunde', 'hint' => 'customer_number'],
            ['token' => '{{kunde.id:1}}', 'label' => 'Kunde fest (ID)', 'group' => 'kunde', 'hint' => 'Feste ID – per Picker ersetzen'],
            ['token' => '{{artikel.id:1}}', 'label' => 'Artikel fest (ID)', 'group' => 'artikel', 'hint' => 'Per Picker einfügen'],
            ['token' => '{{artikel:ART-NR}}', 'label' => 'Artikel per Nr.', 'group' => 'artikel', 'hint' => 'article_number'],
            ['token' => '{{artikel.suche:Salzfilter}}', 'label' => 'Artikel-Suche', 'group' => 'artikel', 'hint' => 'Laufzeit-Suche im Stamm'],
            ['token' => '{{artikel.name}}', 'label' => 'Artikel – Name', 'group' => 'artikel', 'hint' => 'Aus gebundenem Artikel'],
            ['token' => '{{artikel.nummer}}', 'label' => 'Artikel – Nummer', 'group' => 'artikel', 'hint' => 'Aus gebundenem Artikel'],
            ['token' => '{{menge}}', 'label' => 'Menge (dynamisch)', 'group' => 'menge', 'hint' => 'Fragt nach wenn fehlend'],
            ['token' => '{{menge:1}}', 'label' => 'Menge fest', 'group' => 'menge', 'hint' => 'Literal z. B. 1'],
            ['token' => '{{angebot.titel}}', 'label' => 'Angebotstitel', 'group' => 'angebot', 'hint' => 'Aus Kontext / Parameter'],
            ['token' => '{{angebot.titel:Pool-Standardangebot}}', 'label' => 'Angebotstitel fest', 'group' => 'angebot', 'hint' => 'Literal'],
            ['token' => '{{angebot.nummer}}', 'label' => 'Angebotsnummer', 'group' => 'angebot', 'hint' => 'Bestehendes Angebot'],
            ['token' => '{{angebot.id:1}}', 'label' => 'Angebot fest (ID)', 'group' => 'angebot', 'hint' => 'Zum Lesen'],
            ['token' => '{{projekt.name}}', 'label' => 'Projekt – Name', 'group' => 'projekt', 'hint' => 'Aus Kontext oder Suche'],
            ['token' => '{{projekt:NR}}', 'label' => 'Projekt per Nr./Name', 'group' => 'projekt', 'hint' => 'Lookup'],
            ['token' => '{{lieferant.name}}', 'label' => 'Lieferant – Name', 'group' => 'lieferant', 'hint' => 'Best effort'],
            ['token' => '{{lieferant:Firma}}', 'label' => 'Lieferant suchen', 'group' => 'lieferant', 'hint' => 'Lookup'],
            ['token' => '{{rechnung.nummer}}', 'label' => 'Rechnung – Nummer', 'group' => 'rechnung', 'hint' => 'Lesen'],
            ['token' => '{{auftrag.nummer}}', 'label' => 'Auftrag – Nummer', 'group' => 'auftrag', 'hint' => 'Lesen'],
            ['token' => '{{input:kundenname}}', 'label' => 'Freie Eingabe', 'group' => 'input', 'hint' => 'Helix fragt nach wenn fehlend'],
            ['token' => '{{input:masse}}', 'label' => 'Eingabe Maße', 'group' => 'input', 'hint' => 'z. B. 8x5x1,5'],
        ];
    }

    /** Beispiel-Anweisung „Pool-Standardangebot“ mit Platzhaltern. */
    public static function examplePromptPoolOffer(): string
    {
        return "Erstelle ein Pool-Standardangebot für {{kunde.name}}.\n"
            . "Titel: {{angebot.titel:Pool-Standardangebot}}\n"
            . "Maße (falls bekannt): {{input:masse}}\n"
            . "Positionen aus dem Artikelstamm:\n"
            . "- {{artikel.suche:Poolfolie}} × {{menge:1}}\n"
            . "- {{artikel.suche:Salzfilter}} × {{menge:1}}\n"
            . "Nutze propose_create_offer mit echten Artikel-IDs und warte auf Bestätigung.\n"
            . "Fehlende Werte (Kunde, Maße) kurz nachfragen.";
    }

    /**
     * Alle {{…}}-Tokens aus Text (+ optional JSON-Params) extrahieren.
     *
     * @param array<string,mixed>|null $params
     * @return list<string> Rohinhalte ohne Klammern
     */
    public static function extractRawTokens(string $prompt, ?array $params = null): array
    {
        $blob = $prompt;
        if (is_array($params) && $params !== []) {
            $enc = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($enc)) {
                $blob .= "\n" . $enc;
            }
        }
        if (!preg_match_all(self::TOKEN_RE, $blob, $m)) {
            return [];
        }
        $out = [];
        foreach ($m[1] as $raw) {
            $t = trim((string) $raw);
            if ($t !== '' && !in_array($t, $out, true)) {
                $out[] = $t;
            }
        }
        return $out;
    }

    /**
     * Token zerlegen: entity, field, lookup, mode (context|fixed|search|input|literal).
     *
     * @return array{raw:string,entity:string,field:string,lookup:string,mode:string}|null
     */
    public static function parseToken(string $raw): ?array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        $entityPart = $raw;
        $lookup = '';
        if (preg_match('/^(.+?):(.+)$/us', $raw, $m)) {
            $entityPart = trim($m[1]);
            $lookup = trim($m[2]);
        }

        $parts = preg_split('/\./u', $entityPart) ?: [];
        $parts = array_values(array_filter(array_map('trim', $parts), static fn($p) => $p !== ''));
        if ($parts === []) {
            return null;
        }

        $entityKey = mb_strtolower($parts[0], 'UTF-8');
        $entity = self::ENTITY_ALIASES[$entityKey] ?? null;
        if ($entity === null) {
            // Unbekanntes Entity – als freies input behandeln wenn Lookup fehlt
            $entity = $entityKey;
        }

        $field = isset($parts[1]) ? mb_strtolower($parts[1], 'UTF-8') : '';
        // {{artikel.id:123}} → field=id, lookup=123, mode=fixed
        // {{artikel.suche:Salzfilter}} → field=suche, mode=search
        // {{artikel:ART-NR}} → field='', lookup=ART-NR, mode=fixed
        // {{kunde.name}} → field=name, mode=context
        // {{input:kundenname}} → mode=input
        // {{menge:2}} → mode=literal
        // {{angebot.titel:Pool}} → field=titel, lookup=Pool – literal für titel/name wenn kein Lookup-Entity

        $mode = 'context';
        if ($entity === 'input') {
            $mode = 'input';
            if ($field === '' && $lookup !== '') {
                $field = mb_strtolower($lookup, 'UTF-8');
                $lookup = '';
            } elseif ($field === '' && $lookup === '') {
                $field = 'wert';
            }
        } elseif ($entity === 'menge') {
            if ($lookup !== '') {
                $mode = 'literal';
            } else {
                $mode = 'context';
            }
        } elseif ($field === 'suche' || $field === 'search') {
            $mode = 'search';
            $field = 'suche';
        } elseif ($lookup !== '') {
            // feste Felder die Literal sind (kein Stammdaten-Lookup)
            if (in_array($field, ['titel', 'title', 'name', 'beschreibung', 'description'], true)
                && !in_array($entity, ['kunde', 'artikel', 'projekt', 'lieferant', 'angebot', 'rechnung', 'auftrag'], true)
            ) {
                $mode = 'literal';
            } elseif (in_array($field, ['titel', 'title'], true) && $entity === 'angebot' && !preg_match('/^\d+$/', $lookup)) {
                // {{angebot.titel:Pool-Standard}} = Literal-Titel
                $mode = 'literal';
            } else {
                $mode = 'fixed';
            }
        }

        return [
            'raw' => $raw,
            'entity' => $entity,
            'field' => $field,
            'lookup' => $lookup,
            'mode' => $mode,
        ];
    }

    /**
     * Prompt + Params auflösen.
     *
     * @param array<string,mixed> $params
     * @param array<string,mixed> $context bindings, answers, message, customer_hint, …
     * @return array{
     *   ok:bool,
     *   needs_input:bool,
     *   awaiting:string,
     *   message:string,
     *   prompt:string,
     *   params:array,
     *   bindings:array,
     *   replacements:array<string,string>,
     *   offer_items:list<array>,
     *   options?:list<array>
     * }
     */
    public static function resolve(string $prompt, array $params, array $context = []): array
    {
        $bindings = is_array($context['bindings'] ?? null) ? $context['bindings'] : [];
        $answers = is_array($context['answers'] ?? null) ? $context['answers'] : [];
        $message = trim((string) ($context['message'] ?? ''));

        // Vorab: Kunden-Hinweis aus Nachricht
        if (empty($bindings['kunde']) && $message !== '') {
            $hint = self::guessCustomerFromMessage($message);
            if ($hint !== null) {
                $bindings['kunde'] = $hint;
            }
        }

        $rawTokens = self::extractRawTokens($prompt, $params);
        $replacements = [];
        $needsAwaiting = '';
        $needsMessage = '';
        $needsOptions = [];

        foreach ($rawTokens as $raw) {
            $parsed = self::parseToken($raw);
            if ($parsed === null) {
                continue;
            }
            $tokenKey = '{{' . $raw . '}}';
            if (isset($replacements[$tokenKey])) {
                continue;
            }

            // Bereits beantwortete Inputs
            $answerKey = self::answerKey($parsed);
            if ($answerKey !== '' && array_key_exists($answerKey, $answers)) {
                $val = trim((string) $answers[$answerKey]);
                if ($parsed['entity'] === 'input' || $parsed['mode'] === 'input') {
                    $replacements[$tokenKey] = $val;
                    $bindings['input'][$parsed['field'] ?: $answerKey] = $val;
                    continue;
                }
                if ($parsed['entity'] === 'menge') {
                    $replacements[$tokenKey] = $val;
                    $bindings['menge'] = $val;
                    continue;
                }
                // Antwort als Lookup für Entity nutzen
                if (in_array($parsed['entity'], ['kunde', 'artikel', 'projekt', 'lieferant', 'angebot'], true)) {
                    $resolved = self::resolveEntity($parsed['entity'], 'fixed', $parsed['field'] ?: 'id', $val, $bindings);
                    if (($resolved['status'] ?? '') === 'ok') {
                        $bindings[$parsed['entity']] = $resolved['entity_data'] ?? $bindings[$parsed['entity']] ?? null;
                        $replacements[$tokenKey] = (string) ($resolved['value'] ?? $val);
                        continue;
                    }
                    if (($resolved['status'] ?? '') === 'clarify') {
                        $needsAwaiting = 'preset_ph:' . $answerKey;
                        $needsMessage = (string) ($resolved['message'] ?? 'Bitte genauer angeben.');
                        $needsOptions = is_array($resolved['options'] ?? null) ? $resolved['options'] : [];
                        break;
                    }
                }
                $replacements[$tokenKey] = $val;
                continue;
            }

            $res = self::resolveOne($parsed, $bindings, $message);
            if (($res['status'] ?? '') === 'ok') {
                if (isset($res['entity_data']) && is_array($res['entity_data']) && $parsed['entity'] !== 'input' && $parsed['entity'] !== 'menge') {
                    // Suche/fixed kann mehrere Artikel-Refs erzeugen – unter entity + article_hits
                    if ($parsed['mode'] === 'search' || ($parsed['entity'] === 'artikel' && $parsed['mode'] === 'fixed')) {
                        $hitKey = 'artikel_ref:' . md5($raw);
                        $bindings[$hitKey] = $res['entity_data'];
                        if (empty($bindings['artikel'])) {
                            $bindings['artikel'] = $res['entity_data'];
                        }
                        if (!isset($bindings['artikel_hits']) || !is_array($bindings['artikel_hits'])) {
                            $bindings['artikel_hits'] = [];
                        }
                        $bindings['artikel_hits'][] = $res['entity_data'];
                    } else {
                        $bindings[$parsed['entity']] = $res['entity_data'];
                    }
                }
                if ($parsed['entity'] === 'menge') {
                    $bindings['menge'] = (string) ($res['value'] ?? '');
                }
                if ($parsed['entity'] === 'input') {
                    $bindings['input'][$parsed['field']] = (string) ($res['value'] ?? '');
                }
                $replacements[$tokenKey] = (string) ($res['value'] ?? '');
                continue;
            }

            if (($res['status'] ?? '') === 'clarify' || ($res['status'] ?? '') === 'missing') {
                $needsAwaiting = 'preset_ph:' . ($answerKey !== '' ? $answerKey : $raw);
                $needsMessage = (string) ($res['message'] ?? 'Bitte fehlenden Wert angeben.');
                $needsOptions = is_array($res['options'] ?? null) ? $res['options'] : [];
                break;
            }

            // Unauflösbar → Token stehen lassen mit Hinweis
            $replacements[$tokenKey] = (string) ($res['value'] ?? ('[' . $raw . '?]'));
        }

        if ($needsAwaiting !== '') {
            return [
                'ok' => false,
                'needs_input' => true,
                'awaiting' => $needsAwaiting,
                'message' => $needsMessage,
                'prompt' => $prompt,
                'params' => $params,
                'bindings' => $bindings,
                'replacements' => $replacements,
                'offer_items' => [],
                'options' => $needsOptions,
            ];
        }

        $resolvedPrompt = self::applyReplacements($prompt, $replacements);
        $resolvedParams = self::replaceInStructure($params, $replacements);
        $offerItems = self::buildOfferItems($resolvedParams, $bindings, $replacements);

        // Offer-Items in Params spiegeln wenn intent create_offer
        if ($offerItems !== [] && is_array($resolvedParams)) {
            if (empty($resolvedParams['items']) || !is_array($resolvedParams['items'])) {
                $resolvedParams['items'] = $offerItems;
            }
            if (!empty($bindings['kunde']['id'])) {
                $resolvedParams['customer_id'] = (int) $bindings['kunde']['id'];
                $resolvedParams['customer'] = self::customerLabel($bindings['kunde']);
            }
            if (!empty($bindings['angebot']['title']) && empty($resolvedParams['title'])) {
                $resolvedParams['title'] = (string) $bindings['angebot']['title'];
            }
            // Literal-Titel aus Replacements
            foreach ($replacements as $tok => $val) {
                if (preg_match('/^\{\{\s*angebot\.(titel|title)\s*:/ui', $tok) && $val !== '') {
                    $resolvedParams['title'] = $val;
                    break;
                }
            }
        }

        return [
            'ok' => true,
            'needs_input' => false,
            'awaiting' => '',
            'message' => '',
            'prompt' => $resolvedPrompt,
            'params' => $resolvedParams,
            'bindings' => $bindings,
            'replacements' => $replacements,
            'offer_items' => $offerItems,
        ];
    }

    /**
     * Bindings als kompakter Textblock für den Agenten.
     *
     * @param array<string,mixed> $bindings
     * @param list<array<string,mixed>> $offerItems
     */
    public static function bindingsPromptBlock(array $bindings, array $offerItems = []): string
    {
        $lines = ['Aufgelöste ERP-Platzhalter (verbindlich nutzen):'];
        if (!empty($bindings['kunde']) && is_array($bindings['kunde'])) {
            $c = $bindings['kunde'];
            $lines[] = '- Kunde: ' . self::customerLabel($c) . ' (ID ' . (int) ($c['id'] ?? 0) . ')'
                . (!empty($c['customer_number']) ? ', Nr. ' . $c['customer_number'] : '');
        }
        $hits = is_array($bindings['artikel_hits'] ?? null) ? $bindings['artikel_hits'] : [];
        if ($hits === [] && !empty($bindings['artikel']) && is_array($bindings['artikel'])) {
            $hits = [$bindings['artikel']];
        }
        foreach ($hits as $a) {
            if (!is_array($a)) {
                continue;
            }
            $lines[] = '- Artikel: ' . trim((string) ($a['article_number'] ?? '')) . ' – '
                . trim((string) ($a['name'] ?? '')) . ' (ID ' . (int) ($a['id'] ?? 0) . ')';
        }
        if (!empty($bindings['projekt']) && is_array($bindings['projekt'])) {
            $p = $bindings['projekt'];
            $lines[] = '- Projekt: ' . trim((string) ($p['name'] ?? '')) . ' (ID ' . (int) ($p['id'] ?? 0) . ')';
        }
        if (!empty($bindings['angebot']) && is_array($bindings['angebot']) && !empty($bindings['angebot']['id'])) {
            $o = $bindings['angebot'];
            $lines[] = '- Angebot: ' . trim((string) ($o['offer_number'] ?? '')) . ' – '
                . trim((string) ($o['title'] ?? '')) . ' (ID ' . (int) ($o['id'] ?? 0) . ')';
        }
        if (!empty($bindings['lieferant']) && is_array($bindings['lieferant'])) {
            $s = $bindings['lieferant'];
            $lines[] = '- Lieferant: ' . trim((string) ($s['company_name'] ?? $s['name'] ?? ''))
                . ' (ID ' . (int) ($s['id'] ?? 0) . ')';
        }
        if (!empty($bindings['menge'])) {
            $lines[] = '- Menge: ' . (string) $bindings['menge'];
        }
        if (!empty($bindings['input']) && is_array($bindings['input'])) {
            foreach ($bindings['input'] as $k => $v) {
                $lines[] = '- Eingabe ' . $k . ': ' . (string) $v;
            }
        }
        if ($offerItems !== []) {
            $lines[] = 'Vorgeschlagene Angebotspositionen (params.items):';
            foreach ($offerItems as $it) {
                $lines[] = sprintf(
                    '- article_id=%d qty=%s %s',
                    (int) ($it['article_id'] ?? 0),
                    (string) ($it['quantity'] ?? $it['qty'] ?? '1'),
                    trim((string) ($it['name'] ?? $it['article_number'] ?? ''))
                );
            }
        }
        return count($lines) > 1 ? implode("\n", $lines) : '';
    }

    /**
     * Entity-Suche für Settings-Picker (Artikel/Kunde/Projekt/Lieferant).
     *
     * @return list<array{id:int,label:string,token:string,meta?:string}>
     */
    public static function searchForPicker(string $entity, string $q, int $limit = 12): array
    {
        $entity = self::ENTITY_ALIASES[mb_strtolower(trim($entity), 'UTF-8')] ?? mb_strtolower(trim($entity), 'UTF-8');
        $q = trim($q);
        $limit = max(1, min(30, $limit));
        if ($q === '') {
            return [];
        }

        $out = [];
        switch ($entity) {
            case 'artikel':
                $rows = AssistantActions::searchArticles($q, $limit);
                foreach ($rows as $r) {
                    $id = (int) ($r['id'] ?? 0);
                    $nr = trim((string) ($r['article_number'] ?? ''));
                    $name = trim((string) ($r['name'] ?? ''));
                    $label = trim(($nr !== '' ? $nr . ' – ' : '') . $name);
                    $out[] = [
                        'id' => $id,
                        'label' => $label !== '' ? $label : ('Artikel #' . $id),
                        'token' => '{{artikel.id:' . $id . '}}',
                        'token_nr' => $nr !== '' ? '{{artikel:' . $nr . '}}' : '{{artikel.id:' . $id . '}}',
                        'meta' => $nr,
                    ];
                }
                break;
            case 'kunde':
                $rows = AssistantActions::searchCustomers($q, $limit);
                foreach ($rows as $r) {
                    $id = (int) ($r['id'] ?? 0);
                    $label = self::customerLabel($r);
                    $out[] = [
                        'id' => $id,
                        'label' => $label . ' (#' . $id . ')',
                        'token' => '{{kunde.id:' . $id . '}}',
                        'token_name' => '{{kunde.name}}',
                        'meta' => trim((string) ($r['customer_number'] ?? '')),
                    ];
                }
                break;
            case 'projekt':
                $rows = self::searchProjects($q, $limit);
                foreach ($rows as $r) {
                    $id = (int) ($r['id'] ?? 0);
                    $nr = trim((string) ($r['project_number'] ?? ''));
                    $name = trim((string) ($r['name'] ?? ''));
                    $label = trim(($nr !== '' ? $nr . ' – ' : '') . $name);
                    $out[] = [
                        'id' => $id,
                        'label' => $label !== '' ? $label : ('Projekt #' . $id),
                        'token' => '{{projekt.id:' . $id . '}}',
                        'meta' => $nr,
                    ];
                }
                break;
            case 'lieferant':
                $rows = self::searchSuppliers($q, $limit);
                foreach ($rows as $r) {
                    $id = (int) ($r['id'] ?? 0);
                    $name = trim((string) ($r['company_name'] ?? ''));
                    $out[] = [
                        'id' => $id,
                        'label' => $name !== '' ? $name : ('Lieferant #' . $id),
                        'token' => '{{lieferant.id:' . $id . '}}',
                        'meta' => trim((string) ($r['supplier_number'] ?? '')),
                    ];
                }
                break;
            case 'angebot':
                $rows = self::searchOffers($q, $limit);
                foreach ($rows as $r) {
                    $id = (int) ($r['id'] ?? 0);
                    $nr = trim((string) ($r['offer_number'] ?? ''));
                    $title = trim((string) ($r['title'] ?? ''));
                    $out[] = [
                        'id' => $id,
                        'label' => trim(($nr !== '' ? $nr . ' – ' : '') . $title),
                        'token' => '{{angebot.id:' . $id . '}}',
                        'meta' => $nr,
                    ];
                }
                break;
        }
        return $out;
    }

    /** Kurzer Hilfetext für Settings-Panel. */
    public static function helpMarkdown(): string
    {
        return "Platzhalter werden zur Laufzeit gegen ERP-Stammdaten/Belege aufgelöst.\n\n"
            . "**Syntax**\n"
            . "- `{{kunde.name}}` / `{{kunde.id}}` / `{{kunde.firma}}` – aus Kontext oder Nachfrage\n"
            . "- `{{kunde.id:42}}` – fester Kunde\n"
            . "- `{{artikel:ART-NR}}` oder `{{artikel.id:123}}` – fester Artikel\n"
            . "- `{{artikel.suche:Salzfilter}}` – Suche zur Laufzeit\n"
            . "- `{{menge:2}}` – feste Menge; `{{menge}}` fragt nach\n"
            . "- `{{angebot.titel:Pool-Standardangebot}}` / `{{angebot.nummer}}`\n"
            . "- `{{projekt:…}}`, `{{lieferant:…}}`, `{{rechnung.nummer}}` (best effort)\n"
            . "- `{{input:kundenname}}` – Helix fragt nach, wenn der Wert fehlt\n\n"
            . "In **Parameter (JSON)** können dieselben Tokens stehen, z. B. feste Positionen "
            . "mit `article_id` / `{{artikel.id:…}}` für propose_offer.";
    }

    // ── internal ──────────────────────────────────────────────

    /**
     * @param array{raw:string,entity:string,field:string,lookup:string,mode:string} $parsed
     * @param array<string,mixed> $bindings
     * @return array{status:string,value?:string,message?:string,entity_data?:array,options?:list}
     */
    private static function resolveOne(array $parsed, array &$bindings, string $message): array
    {
        $entity = $parsed['entity'];
        $field = $parsed['field'];
        $lookup = $parsed['lookup'];
        $mode = $parsed['mode'];

        if ($entity === 'input' || $mode === 'input') {
            $key = $field !== '' ? $field : 'wert';
            if (!empty($bindings['input'][$key])) {
                return ['status' => 'ok', 'value' => (string) $bindings['input'][$key]];
            }
            $label = self::inputLabel($key);
            return [
                'status' => 'missing',
                'message' => 'Für die Vordefinition fehlt noch: **' . $label . '**. Bitte kurz angeben.',
            ];
        }

        if ($entity === 'menge') {
            if ($mode === 'literal' && $lookup !== '') {
                return ['status' => 'ok', 'value' => $lookup];
            }
            if (!empty($bindings['menge'])) {
                return ['status' => 'ok', 'value' => (string) $bindings['menge']];
            }
            return [
                'status' => 'missing',
                'message' => 'Welche **Menge** soll verwendet werden?',
            ];
        }

        // Literal-Felder (z. B. angebot.titel:Pool)
        if ($mode === 'literal' && $lookup !== '') {
            if ($entity === 'angebot' && in_array($field, ['titel', 'title'], true)) {
                if (!isset($bindings['angebot']) || !is_array($bindings['angebot'])) {
                    $bindings['angebot'] = [];
                }
                $bindings['angebot']['title'] = $lookup;
            }
            return ['status' => 'ok', 'value' => $lookup];
        }

        return self::resolveEntity($entity, $mode, $field, $lookup, $bindings);
    }

    /**
     * @param array<string,mixed> $bindings
     * @return array{status:string,value?:string,message?:string,entity_data?:array,options?:list}
     */
    private static function resolveEntity(
        string $entity,
        string $mode,
        string $field,
        string $lookup,
        array &$bindings
    ): array {
        // Bereits gebunden?
        if ($mode === 'context' && !empty($bindings[$entity]) && is_array($bindings[$entity])) {
            $val = self::fieldValue($entity, $field, $bindings[$entity]);
            if ($val !== null && $val !== '') {
                return ['status' => 'ok', 'value' => $val, 'entity_data' => $bindings[$entity]];
            }
            // Entity da, aber Feld leer → Label
            $val = self::fieldValue($entity, $field !== '' ? $field : 'name', $bindings[$entity]);
            return ['status' => 'ok', 'value' => (string) ($val ?? ''), 'entity_data' => $bindings[$entity]];
        }

        if ($mode === 'context' && ($lookup === '' || $lookup === null)) {
            // Dynamisch ohne Binding → Nachfrage
            $labels = [
                'kunde' => 'Welcher **Kunde**? (Name, Firma oder #ID)',
                'artikel' => 'Welcher **Artikel**? (Nummer, Name oder #ID)',
                'angebot' => 'Welches **Angebot**? (Nummer oder #ID)',
                'projekt' => 'Welches **Projekt**? (Nummer, Name oder #ID)',
                'lieferant' => 'Welcher **Lieferant**?',
                'rechnung' => 'Welche **Rechnung**? (Nummer oder #ID)',
                'auftrag' => 'Welcher **Auftrag**? (Nummer oder #ID)',
            ];
            return [
                'status' => 'missing',
                'message' => $labels[$entity] ?? ('Bitte Wert für „' . $entity . '“ angeben.'),
            ];
        }

        $q = $lookup;
        if ($mode === 'fixed' && $field === 'id' && $lookup !== '') {
            $q = $lookup;
            return self::loadById($entity, (int) $lookup, $field);
        }
        if ($mode === 'fixed' && in_array($field, ['nummer', 'number', 'nr'], true) && $lookup !== '') {
            return self::loadByNumber($entity, $lookup, $field);
        }
        if ($mode === 'search' || $mode === 'fixed') {
            return self::lookupEntity($entity, $q, $field !== '' && $field !== 'suche' ? $field : 'name');
        }

        return [
            'status' => 'missing',
            'message' => 'Platzhalter „' . $entity . '“ konnte nicht aufgelöst werden.',
        ];
    }

    /**
     * @return array{status:string,value?:string,message?:string,entity_data?:array,options?:list}
     */
    private static function loadById(string $entity, int $id, string $field): array
    {
        if ($id <= 0) {
            return ['status' => 'missing', 'message' => ucfirst($entity) . '-ID ungültig.'];
        }
        $row = null;
        switch ($entity) {
            case 'kunde':
                $row = Customer::getById($id);
                break;
            case 'artikel':
                $row = Article::getById($id);
                break;
            case 'angebot':
                $row = class_exists('Offer') ? Offer::getById($id) : null;
                break;
            case 'auftrag':
                $row = class_exists('Order') ? Order::getById($id) : null;
                break;
            case 'rechnung':
                $row = class_exists('Invoice') ? Invoice::getById($id) : null;
                break;
            case 'projekt':
                $row = self::fetchProjectById($id);
                break;
            case 'lieferant':
                $row = self::fetchSupplierById($id);
                break;
        }
        if (!$row) {
            return ['status' => 'missing', 'message' => ucfirst($entity) . ' #' . $id . ' nicht gefunden.'];
        }
        $val = self::fieldValue($entity, $field !== '' && $field !== 'id' ? $field : 'name', $row);
        if ($field === 'id' || $val === null || $val === '') {
            // Für {{artikel.id:123}} im Text oft die ID selbst oder sprechendes Label
            if ($field === 'id') {
                $label = self::fieldValue($entity, 'name', $row);
                $val = $label !== null && $label !== ''
                    ? ($label . ' (ID ' . $id . ')')
                    : (string) $id;
            } else {
                $val = (string) $id;
            }
        }
        return ['status' => 'ok', 'value' => (string) $val, 'entity_data' => $row];
    }

    /**
     * @return array{status:string,value?:string,message?:string,entity_data?:array,options?:list}
     */
    private static function loadByNumber(string $entity, string $number, string $field): array
    {
        return self::lookupEntity($entity, $number, $field);
    }

    /**
     * @return array{status:string,value?:string,message?:string,entity_data?:array,options?:list}
     */
    private static function lookupEntity(string $entity, string $q, string $preferField): array
    {
        $q = trim($q);
        if ($q === '') {
            return ['status' => 'missing', 'message' => 'Leere Suche für ' . $entity . '.'];
        }

        if (preg_match('/^#?(\d+)$/', $q, $m)) {
            return self::loadById($entity, (int) $m[1], $preferField);
        }

        $rows = [];
        switch ($entity) {
            case 'kunde':
                $rows = AssistantActions::searchCustomers($q, 8);
                break;
            case 'artikel':
                if (method_exists('Article', 'getByArticleNumber')) {
                    $exact = Article::getByArticleNumber($q);
                    if ($exact) {
                        $rows = [$exact];
                        break;
                    }
                }
                $rows = AssistantActions::searchArticles($q, 8);
                break;
            case 'projekt':
                $rows = self::searchProjects($q, 8);
                break;
            case 'lieferant':
                $rows = self::searchSuppliers($q, 8);
                break;
            case 'angebot':
                $rows = self::searchOffers($q, 8);
                break;
            case 'rechnung':
                $rows = self::searchInvoices($q, 8);
                break;
            case 'auftrag':
                $rows = self::searchOrders($q, 8);
                break;
            default:
                return ['status' => 'missing', 'message' => 'Unbekanntes Entity „' . $entity . '“.'];
        }

        if (count($rows) === 1) {
            $row = $rows[0];
            $val = self::fieldValue($entity, $preferField, $row);
            if ($val === null || $val === '') {
                $val = self::fieldValue($entity, 'name', $row) ?? (string) ($row['id'] ?? '');
            }
            return ['status' => 'ok', 'value' => (string) $val, 'entity_data' => $row];
        }
        if (count($rows) === 0) {
            return [
                'status' => 'missing',
                'message' => ucfirst($entity) . ' „' . $q . '“ nicht gefunden. Bitte anders angeben oder #ID.',
            ];
        }

        $opts = [];
        $lines = [];
        foreach (array_slice($rows, 0, 6) as $r) {
            $id = (int) ($r['id'] ?? 0);
            $label = (string) (self::fieldValue($entity, 'name', $r) ?? ('#' . $id));
            $lines[] = '• ' . $label . ' (#' . $id . ')';
            $opts[] = ['id' => $id, 'label' => $label];
        }
        return [
            'status' => 'clarify',
            'message' => "Mehrere Treffer für „{$q}“. Welchen meinen Sie?\n" . implode("\n", $lines),
            'options' => $opts,
        ];
    }

    /**
     * @param array<string,mixed> $row
     */
    private static function fieldValue(string $entity, string $field, array $row): ?string
    {
        $field = mb_strtolower(trim($field), 'UTF-8');
        if ($field === '' || $field === 'name' || $field === 'label') {
            if ($entity === 'kunde') {
                return self::customerLabel($row);
            }
            if ($entity === 'artikel') {
                return trim((string) ($row['name'] ?? ''));
            }
            if ($entity === 'lieferant') {
                return trim((string) ($row['company_name'] ?? $row['name'] ?? ''));
            }
            if ($entity === 'angebot') {
                return trim((string) ($row['title'] ?? $row['offer_number'] ?? ''));
            }
            if ($entity === 'projekt') {
                return trim((string) ($row['name'] ?? ''));
            }
            if ($entity === 'rechnung') {
                return trim((string) ($row['invoice_number'] ?? $row['title'] ?? ''));
            }
            if ($entity === 'auftrag') {
                return trim((string) ($row['order_number'] ?? $row['title'] ?? ''));
            }
        }

        $map = [
            'kunde' => [
                'id' => 'id',
                'firma' => 'company_name',
                'company' => 'company_name',
                'nummer' => 'customer_number',
                'number' => 'customer_number',
                'nr' => 'customer_number',
                'email' => 'email',
                'vorname' => 'first_name',
                'nachname' => 'last_name',
                'ort' => 'city',
                'strasse' => 'street',
            ],
            'artikel' => [
                'id' => 'id',
                'nummer' => 'article_number',
                'number' => 'article_number',
                'nr' => 'article_number',
                'name' => 'name',
                'preis' => 'selling_price',
                'vk' => 'selling_price',
                'ek' => 'purchase_price',
                'beschreibung' => 'description',
            ],
            'angebot' => [
                'id' => 'id',
                'nummer' => 'offer_number',
                'number' => 'offer_number',
                'nr' => 'offer_number',
                'titel' => 'title',
                'title' => 'title',
                'status' => 'status',
            ],
            'projekt' => [
                'id' => 'id',
                'nummer' => 'project_number',
                'number' => 'project_number',
                'nr' => 'project_number',
                'name' => 'name',
                'status' => 'status',
            ],
            'lieferant' => [
                'id' => 'id',
                'firma' => 'company_name',
                'name' => 'company_name',
                'nummer' => 'supplier_number',
                'number' => 'supplier_number',
            ],
            'rechnung' => [
                'id' => 'id',
                'nummer' => 'invoice_number',
                'number' => 'invoice_number',
                'titel' => 'title',
                'title' => 'title',
            ],
            'auftrag' => [
                'id' => 'id',
                'nummer' => 'order_number',
                'number' => 'order_number',
                'titel' => 'title',
                'title' => 'title',
            ],
        ];

        $col = $map[$entity][$field] ?? $field;
        if (!array_key_exists($col, $row)) {
            return null;
        }
        $v = $row[$col];
        if ($v === null) {
            return null;
        }
        return is_scalar($v) ? (string) $v : null;
    }

    /**
     * @param array{raw:string,entity:string,field:string,lookup:string,mode:string} $parsed
     */
    private static function answerKey(array $parsed): string
    {
        if ($parsed['entity'] === 'input') {
            return 'input:' . ($parsed['field'] !== '' ? $parsed['field'] : 'wert');
        }
        if ($parsed['entity'] === 'menge' && $parsed['mode'] !== 'literal') {
            return 'menge';
        }
        if ($parsed['mode'] === 'context' || $parsed['mode'] === 'search' || $parsed['mode'] === 'fixed') {
            $base = $parsed['entity'];
            if ($parsed['mode'] === 'search') {
                return $base . ':suche:' . md5($parsed['lookup']);
            }
            if ($parsed['mode'] === 'fixed' && $parsed['lookup'] !== '') {
                return $base . ':fixed:' . $parsed['field'] . ':' . $parsed['lookup'];
            }
            return $base;
        }
        return $parsed['raw'];
    }

    private static function inputLabel(string $key): string
    {
        $map = [
            'kundenname' => 'Kundenname / Firma',
            'kunde' => 'Kunde',
            'masse' => 'Maße (z. B. 8×5×1,5 m)',
            'maße' => 'Maße',
            'titel' => 'Titel',
            'menge' => 'Menge',
            'notiz' => 'Notiz',
            'wert' => 'Wert',
        ];
        $k = mb_strtolower($key, 'UTF-8');
        return $map[$k] ?? $key;
    }

    /**
     * @param array<string,string> $replacements
     */
    private static function applyReplacements(string $text, array $replacements): string
    {
        if ($replacements === []) {
            return $text;
        }
        // Längere Tokens zuerst
        uksort($replacements, static function ($a, $b) {
            return mb_strlen($b) <=> mb_strlen($a);
        });
        return strtr($text, $replacements);
    }

    /**
     * @param mixed $data
     * @param array<string,string> $replacements
     * @return mixed
     */
    private static function replaceInStructure($data, array $replacements)
    {
        if (is_string($data)) {
            return self::applyReplacements($data, $replacements);
        }
        if (!is_array($data)) {
            return $data;
        }
        $out = [];
        foreach ($data as $k => $v) {
            $out[$k] = self::replaceInStructure($v, $replacements);
        }
        return $out;
    }

    /**
     * Angebotspositionen aus params.items oder artikel_hits ableiten.
     *
     * @param array<string,mixed> $params
     * @param array<string,mixed> $bindings
     * @param array<string,string> $replacements
     * @return list<array<string,mixed>>
     */
    private static function buildOfferItems(array $params, array $bindings, array $replacements): array
    {
        $items = [];
        $rawItems = is_array($params['items'] ?? null) ? $params['items'] : [];
        foreach ($rawItems as $it) {
            if (!is_array($it)) {
                continue;
            }
            $aid = (int) ($it['article_id'] ?? $it['id'] ?? 0);
            $aNum = trim((string) ($it['article_number'] ?? $it['nummer'] ?? ''));
            // Token-Reste in article_ref
            $ref = trim((string) ($it['article_ref'] ?? $it['artikel'] ?? ''));
            if ($aid <= 0 && $ref !== '') {
                if (preg_match('/artikel\.id:(\d+)/ui', $ref, $m)) {
                    $aid = (int) $m[1];
                } elseif (preg_match('/^\d+$/', $ref)) {
                    $aid = (int) $ref;
                } elseif ($aNum === '') {
                    $aNum = $ref;
                }
            }
            if ($aid <= 0 && $aNum !== '') {
                // ggf. noch Token
                if (preg_match(self::TOKEN_RE, $aNum)) {
                    $aNum = self::applyReplacements($aNum, $replacements);
                }
                if (method_exists('Article', 'getByArticleNumber')) {
                    $art = Article::getByArticleNumber($aNum);
                    if ($art) {
                        $aid = (int) ($art['id'] ?? 0);
                        $it = array_merge($it, [
                            'name' => $art['name'] ?? ($it['name'] ?? ''),
                            'article_number' => $art['article_number'] ?? $aNum,
                        ]);
                    }
                }
            }
            if ($aid <= 0) {
                continue;
            }
            $art = Article::getById($aid);
            $qty = $it['quantity'] ?? $it['qty'] ?? $it['menge'] ?? 1;
            if (is_string($qty) && preg_match(self::TOKEN_RE, $qty)) {
                $qty = self::applyReplacements($qty, $replacements);
            }
            $items[] = [
                'article_id' => $aid,
                'article_number' => (string) ($art['article_number'] ?? $it['article_number'] ?? ''),
                'name' => (string) ($art['name'] ?? $it['name'] ?? ''),
                'quantity' => is_numeric($qty) ? (float) $qty : 1.0,
                'unit_price' => isset($it['unit_price']) ? (float) $it['unit_price'] : null,
            ];
        }

        if ($items === [] && !empty($bindings['artikel_hits']) && is_array($bindings['artikel_hits'])) {
            $defaultQty = !empty($bindings['menge']) && is_numeric($bindings['menge'])
                ? (float) $bindings['menge']
                : 1.0;
            foreach ($bindings['artikel_hits'] as $a) {
                if (!is_array($a) || empty($a['id'])) {
                    continue;
                }
                $items[] = [
                    'article_id' => (int) $a['id'],
                    'article_number' => (string) ($a['article_number'] ?? ''),
                    'name' => (string) ($a['name'] ?? ''),
                    'quantity' => $defaultQty,
                    'unit_price' => null,
                ];
            }
        }

        return $items;
    }

    /** @return array<string,mixed>|null */
    private static function guessCustomerFromMessage(string $message): ?array
    {
        // „für Max Mustermann“ / „Kunde Firma XY“
        if (preg_match('/\b(?:für|kunde|firma)\s+([A-ZÄÖÜ][\wÄÖÜäöüß\.\-]+(?:\s+[A-ZÄÖÜ][\wÄÖÜäöüß\.\-]+){0,3})/u', $message, $m)) {
            $q = trim($m[1]);
            $rows = AssistantActions::searchCustomers($q, 5);
            if (count($rows) === 1) {
                return $rows[0];
            }
            foreach ($rows as $r) {
                if (mb_strtolower(self::customerLabel($r), 'UTF-8') === mb_strtolower($q, 'UTF-8')) {
                    return $r;
                }
            }
        }
        if (preg_match('/\bkunde\s*#?\s*(\d+)\b/ui', $message, $m)) {
            $c = Customer::getById((int) $m[1]);
            return $c ?: null;
        }
        return null;
    }

    /** @param array<string,mixed> $c */
    private static function customerLabel(array $c): string
    {
        $company = trim((string) ($c['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        $name = trim(trim((string) ($c['first_name'] ?? '')) . ' ' . trim((string) ($c['last_name'] ?? '')));
        return $name !== '' ? $name : ('Kunde #' . (int) ($c['id'] ?? 0));
    }

    /** @return list<array<string,mixed>> */
    private static function searchProjects(string $q, int $limit): array
    {
        $q = trim($q);
        if ($q === '' || !function_exists('db')) {
            return [];
        }
        if (preg_match('/^#?(\d+)$/', $q, $m)) {
            $row = self::fetchProjectById((int) $m[1]);
            return $row ? [$row] : [];
        }
        $like = '%' . $q . '%';
        try {
            return db()->fetchAll(
                "SELECT p.* FROM projects p
                 WHERE p.name LIKE ? OR p.project_number LIKE ?
                 ORDER BY p.created_at DESC LIMIT " . max(1, min(50, $limit)),
                [$like, $like]
            ) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @return array<string,mixed>|null */
    private static function fetchProjectById(int $id): ?array
    {
        if ($id <= 0 || !function_exists('db')) {
            return null;
        }
        try {
            $row = db()->fetchOne('SELECT * FROM projects WHERE id = ?', [$id]);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** @return list<array<string,mixed>> */
    private static function searchSuppliers(string $q, int $limit): array
    {
        $q = trim($q);
        if ($q === '' || !function_exists('db') || !db()->tableExists('suppliers')) {
            return [];
        }
        if (preg_match('/^#?(\d+)$/', $q, $m)) {
            $row = self::fetchSupplierById((int) $m[1]);
            return $row ? [$row] : [];
        }
        $like = '%' . $q . '%';
        try {
            return db()->fetchAll(
                'SELECT * FROM suppliers
                 WHERE company_name LIKE ? OR IFNULL(supplier_number,\'\') LIKE ?
                 ORDER BY company_name ASC LIMIT ' . max(1, min(50, $limit)),
                [$like, $like]
            ) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @return array<string,mixed>|null */
    private static function fetchSupplierById(int $id): ?array
    {
        if ($id <= 0 || !function_exists('db') || !db()->tableExists('suppliers')) {
            return null;
        }
        try {
            $row = db()->fetchOne('SELECT * FROM suppliers WHERE id = ?', [$id]);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** @return list<array<string,mixed>> */
    private static function searchOffers(string $q, int $limit): array
    {
        $q = trim($q);
        if ($q === '' || !function_exists('db')) {
            return [];
        }
        if (preg_match('/^#?(\d+)$/', $q, $m) && class_exists('Offer')) {
            $row = Offer::getById((int) $m[1]);
            return $row ? [$row] : [];
        }
        $like = '%' . $q . '%';
        try {
            return db()->fetchAll(
                'SELECT o.* FROM offers o
                 WHERE o.offer_number LIKE ? OR IFNULL(o.title,\'\') LIKE ?
                 ORDER BY o.created_at DESC LIMIT ' . max(1, min(50, $limit)),
                [$like, $like]
            ) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @return list<array<string,mixed>> */
    private static function searchInvoices(string $q, int $limit): array
    {
        $q = trim($q);
        if ($q === '' || !function_exists('db')) {
            return [];
        }
        if (preg_match('/^#?(\d+)$/', $q, $m) && class_exists('Invoice')) {
            $row = Invoice::getById((int) $m[1]);
            return $row ? [$row] : [];
        }
        $like = '%' . $q . '%';
        try {
            return db()->fetchAll(
                'SELECT i.* FROM invoices i
                 WHERE i.invoice_number LIKE ? OR IFNULL(i.title,\'\') LIKE ?
                 ORDER BY i.created_at DESC LIMIT ' . max(1, min(50, $limit)),
                [$like, $like]
            ) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @return list<array<string,mixed>> */
    private static function searchOrders(string $q, int $limit): array
    {
        $q = trim($q);
        if ($q === '' || !function_exists('db')) {
            return [];
        }
        if (preg_match('/^#?(\d+)$/', $q, $m) && class_exists('Order')) {
            $row = Order::getById((int) $m[1]);
            return $row ? [$row] : [];
        }
        $like = '%' . $q . '%';
        try {
            return db()->fetchAll(
                'SELECT o.* FROM orders o
                 WHERE o.order_number LIKE ? OR IFNULL(o.title,\'\') LIKE ?
                 ORDER BY o.created_at DESC LIMIT ' . max(1, min(50, $limit)),
                [$like, $like]
            ) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}
