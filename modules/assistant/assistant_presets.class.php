<?php
/**
 * Helix – Vordefinierungen / Templates / Playbooks (user-defined Presets)
 */
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/assistant_preset_placeholders.class.php';

class AssistantPresets
{
    public const CATEGORIES = [
        'angebot' => 'Angebot',
        'rechnung' => 'Rechnung',
        'auswertung' => 'Auswertung',
        'kunde' => 'Kunde',
        'projekt' => 'Projekt',
        'allgemein' => 'Allgemein',
    ];

    public static function tablesReady(): bool
    {
        return function_exists('db') && db()->tableExists('assistant_presets');
    }

    /**
     * Folgeartikel direkt nach der Hauptposition (Demontage / Entsorgung / beigestellte Montage).
     *
     * @return list<array{label:string,queries:list<string>}>
     */
    public static function montageFollowArticles(): array
    {
        return [
            [
                'label' => 'Demontage der Altfenster und Türen',
                'queries' => ['Demontage der Altfenster und Türen', 'Demontage Altfenster und Türen', 'Demontage Altfenster'],
            ],
            [
                'label' => 'Demontage von bestehenden Rollläden oder Raffstore',
                'queries' => [
                    'Demontage von bestehenden Rollläden oder Raffstore',
                    'Demontage Rollläden oder Raffstore',
                    'Demontage Rollläden',
                ],
            ],
            [
                'label' => 'Demontage bestehender Klappläden',
                'queries' => ['Demontage bestehender Klappläden', 'Demontage Klappläden'],
            ],
            [
                'label' => 'Demontage der bestehender Insektenschutzgitter',
                'queries' => [
                    'Demontage der bestehender Insektenschutzgitter',
                    'Demontage der bestehenden Insektenschutzgitter',
                    'Demontage Insektenschutzgitter',
                ],
            ],
            [
                'label' => 'Demontage der Innenfensterbänke',
                'queries' => ['Demontage der Innenfensterbänke', 'Demontage Innenfensterbänke'],
            ],
            [
                'label' => 'Demontage der Aussenfensterbänke',
                'queries' => [
                    'Demontage der Aussenfensterbänke',
                    'Demontage der Außenfensterbänke',
                    'Demontage Aussenfensterbänke',
                ],
            ],
            [
                'label' => 'Entsorgung der Altfenster und Türen',
                'queries' => ['Entsorgung der Altfenster und Türen', 'Entsorgung Altfenster und Türen', 'Entsorgung Altfenster'],
            ],
            [
                'label' => 'Entsorgung Rollläden, Raffstore, Klappläden oder Insektenschutzgitter',
                'queries' => [
                    'Entsorgung Rollläden, Raffstore, Klappläden oder Insektenschutzgitter',
                    'Entsorgung Rollläden Raffstore',
                    'Entsorgung Rollläden',
                ],
            ],
            [
                'label' => 'Montage der beigestellten Abdeckleisten oder Winkel PVC',
                'queries' => [
                    'Montage der beigestellten Abdeckleisten oder Winkel PVC',
                    'Montage beigestellten Abdeckleisten Winkel PVC',
                    'Abdeckleisten oder Winkel PVC',
                ],
            ],
            [
                'label' => 'Montage der beigestellten Abdeckleisten oder Winkel HOLZ',
                'queries' => [
                    'Montage der beigestellten Abdeckleisten oder Winkel HOLZ',
                    'Montage beigestellten Abdeckleisten Winkel HOLZ',
                    'Abdeckleisten oder Winkel HOLZ',
                ],
            ],
            [
                'label' => 'Montage der beigestellten Innenfensterbänke',
                'queries' => [
                    'Montage der beigestellten Innenfensterbänke',
                    'Montage beigestellten Innenfensterbänke',
                ],
            ],
            [
                'label' => 'Montage der beigestellten Außenfensterbänke',
                'queries' => [
                    'Montage der beigestellten Außenfensterbänke',
                    'Montage der beigestellten Aussenfensterbänke',
                    'Montage beigestellten Außenfensterbänke',
                ],
            ],
            [
                'label' => 'Montage der beigestellten Außenfensterbänke System Slide Unterputz',
                'queries' => [
                    'Montage der beigestellten Außenfensterbänke System Slide Unterputz',
                    'Außenfensterbänke System Slide Unterputz',
                    'System Slide Unterputz',
                ],
            ],
            [
                'label' => 'Montage der beigestellten Innenjalousie',
                'queries' => [
                    'Montage der beigestellten Innenjalousie',
                    'Montage beigestellten Innenjalousie',
                ],
            ],
            [
                'label' => 'Montage der beigestellten Rollläden oder Raffstore',
                'queries' => [
                    'Montage der beigestellten Rollläden oder Raffstore',
                    'Montage beigestellten Rollläden oder Raffstore',
                ],
            ],
            [
                'label' => 'Montage der beigestellten Raffstore Modell Schlotterer Raff-A',
                'queries' => [
                    'Montage der beigestellten Raffstore Modell Schlotterer Raff-A',
                    'Raffstore Modell Schlotterer Raff-A',
                    'Schlotterer Raff-A',
                ],
            ],
            [
                'label' => 'Montage der beigestellten Klappläden',
                'queries' => [
                    'Montage der beigestellten Klappläden',
                    'Montage beigestellten Klappläden',
                ],
            ],
            [
                'label' => 'Montage der beigestellten Insektenschutz-Spannrahmen',
                'queries' => [
                    'Montage der beigestellten Insektenschutz-Spannrahmen',
                    'Insektenschutz-Spannrahmen',
                ],
            ],
            [
                'label' => 'Montage der beigestellten Insektenschutz-Dreh- oder Schieberahmen',
                'queries' => [
                    'Montage der beigestellten Insektenschutz-Dreh- oder Schieberahmen',
                    'Insektenschutz-Dreh- oder Schieberahmen',
                    'Insektenschutz-Drehrahmen',
                ],
            ],
            [
                'label' => 'Montage der beigestellten Insektenschutz-Rollo',
                'queries' => [
                    'Montage der beigestellten Insektenschutz-Rollo',
                    'Insektenschutz-Rollo',
                ],
            ],
            [
                'label' => 'Montage Absturzbrüstung System IMB',
                'queries' => [
                    'Montage Absturzbrüstung System IMB',
                    'Absturzbrüstung System IMB',
                    'Absturzbrüstung IMB',
                ],
            ],
        ];
    }

    /**
     * @param list<string> $keywords
     * @param list<string> $mainQueries
     * @return array<string,mixed>
     */
    public static function montagePlaybook(
        string $name,
        string $mainArticle,
        array $keywords,
        int $sortOrder,
        array $mainQueries = []
    ): array {
        $queries = $mainQueries !== [] ? $mainQueries : [$mainArticle];
        $hints = array_merge(
            [$mainArticle],
            array_column(self::montageFollowArticles(), 'label'),
            [
                'Mehraufwand',
                'Einglasen von Fixverglasungen PVC und Aluminium',
                'Einglasen von Fixverglasungen Holz-Alu',
                'Aufzahlung Fixverglasungen in Schwerlastausführung',
                'Anfahrtspauschale',
                'Naturmaßnahme',
            ]
        );
        return [
            'name' => $name,
            'description' => 'Angebots-Interview: ' . $mainArticle
                . ', danach Demontage/Entsorgung, beigestellte Montage, Mehraufwände, Fixverglasungen, Anfahrt, Naturmaßnahme.',
            'category' => 'angebot',
            'sort_order' => $sortOrder,
            'prompt_text' => "Angebot {$mainArticle} für {{kunde.name}}.\n"
                . "Titel: {$mainArticle}.\n"
                . "Das Interview führt der Server selbst (Fragen, Artikelsuche, Mengen). Keine Tool-Suche mit diesem Text.",
            'params' => [
                'intent' => 'create_offer',
                'interview' => 'montage_b5320',
                'start_text' => $name,
                'title' => $mainArticle,
                'main_article' => $mainArticle,
                'main_queries' => $queries,
                'follow_articles' => self::montageFollowArticles(),
                'article_hints' => $hints,
            ],
            'keywords' => $keywords,
        ];
    }

    /**
     * System-Playbooks. Keine festen Artikel-IDs – Suche im Stamm.
     *
     * @return list<array<string,mixed>>
     */
    public static function systemCatalog(): array
    {
        return [
            self::montagePlaybook(
                'Komplettmontage Sanierung ÖNORM B5320',
                'KOMPLETTMONTAGE SANIERUNG gemäß ÖNORM B5320',
                [
                    'Komplettmontage Sanierung',
                    'KOMPLETTMONTAGE SANIERUNG',
                    'Komplettmontage Sanierung ÖNORM B5320',
                ],
                5,
                ['KOMPLETTMONTAGE SANIERUNG gemäß ÖNORM B5320', 'KOMPLETTMONTAGE SANIERUNG']
            ),
            self::montagePlaybook(
                'Komplettmontage Neubau ÖNORM B5320',
                'KOMPLETTMONTAGE NEUBAU gemäß ÖNORM B5320',
                [
                    'Komplettmontage Neubau',
                    'KOMPLETTMONTAGE NEUBAU',
                    'Komplettmontage Neubau ÖNORM B5320',
                ],
                6,
                ['KOMPLETTMONTAGE NEUBAU gemäß ÖNORM B5320', 'KOMPLETTMONTAGE NEUBAU']
            ),
            self::montagePlaybook(
                'Neubaumontage Sanierung ÖNORM B5320',
                'NEUBAUMONTAGE Sanierung gemäß ÖNORM B5320',
                [
                    'Neubaumontage Sanierung',
                    'NEUBAUMONTAGE Sanierung',
                    'NEUBAUMONTAGE SANIERUNG',
                    'Neubaumontage Sanierung ÖNORM B5320',
                ],
                7,
                ['NEUBAUMONTAGE Sanierung gemäß ÖNORM B5320', 'NEUBAUMONTAGE Sanierung', 'NEUBAUMONTAGE SANIERUNG']
            ),
        ];
    }

    /**
     * System-Presets anlegen. $updateExisting nur beim DB-Update – sonst keine User-Edits überschreiben.
     *
     * @return array{ok:bool,inserted:int,updated:int,message:string}
     */
    public static function ensureSystemPresets(bool $updateExisting = false): array
    {
        static $done = false;
        if ($done && !$updateExisting) {
            return ['ok' => true, 'inserted' => 0, 'updated' => 0, 'message' => 'bereits ausgeführt'];
        }
        if (!self::tablesReady()) {
            return ['ok' => false, 'inserted' => 0, 'updated' => 0, 'message' => 'Tabelle fehlt'];
        }
        $done = true;

        $inserted = 0;
        $updated = 0;
        $now = date('Y-m-d H:i:s');

        foreach (self::systemCatalog() as $seed) {
            $name = trim((string) ($seed['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $paramsJson = json_encode($seed['params'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE);
            $keywordsJson = json_encode(array_values($seed['keywords'] ?? []), JSON_UNESCAPED_UNICODE);
            if ($paramsJson === false) {
                $paramsJson = '{}';
            }
            if ($keywordsJson === false) {
                $keywordsJson = '[]';
            }

            $existing = db()->fetchOne(
                'SELECT id FROM assistant_presets WHERE is_system = 1 AND name = ? LIMIT 1',
                [$name]
            );
            $payload = [
                'description' => mb_substr(trim((string) ($seed['description'] ?? '')), 0, 500),
                'category' => self::normalizeCategory((string) ($seed['category'] ?? 'angebot')),
                'prompt_text' => (string) ($seed['prompt_text'] ?? ''),
                'params_json' => $paramsJson,
                'keywords_json' => $keywordsJson,
                'sort_order' => (int) ($seed['sort_order'] ?? 100),
                'updated_at' => $now,
            ];

            if ($existing && (int) ($existing['id'] ?? 0) > 0) {
                if ($updateExisting) {
                    db()->update('assistant_presets', $payload, 'id = ?', [(int) $existing['id']]);
                    $updated++;
                }
                continue;
            }

            $payload['name'] = mb_substr($name, 0, 120);
            $payload['is_active'] = 1;
            $payload['is_system'] = 1;
            $payload['created_by'] = null;
            $payload['created_at'] = $now;
            db()->insert('assistant_presets', $payload);
            $inserted++;
        }

        return [
            'ok' => true,
            'inserted' => $inserted,
            'updated' => $updated,
            'message' => 'System-Presets: ' . $inserted . ' neu, ' . $updated . ' aktualisiert.',
        ];
    }

    public static function canManage(): bool
    {
        if (!class_exists('Auth') || !Auth::isLoggedIn()) {
            return false;
        }
        return Auth::isManager() || Auth::isAdmin()
            || (method_exists('Auth', 'isMasterUser') && Auth::isMasterUser());
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listAll(bool $activeOnly = false, ?string $category = null): array
    {
        if (!self::tablesReady()) {
            return [];
        }
        try {
            self::ensureSystemPresets();
        } catch (Throwable $e) {
            error_log('AssistantPresets::ensureSystemPresets: ' . $e->getMessage());
        }
        $where = ['1=1'];
        $params = [];
        if ($activeOnly) {
            $where[] = 'is_active = 1';
        }
        if ($category !== null && $category !== '') {
            $where[] = 'category = ?';
            $params[] = self::normalizeCategory($category);
        }
        $sql = 'SELECT * FROM assistant_presets WHERE ' . implode(' AND ', $where)
            . ' ORDER BY sort_order ASC, name ASC';
        $rows = db()->fetchAll($sql, $params);
        return array_map([self::class, 'hydrate'], $rows);
    }

    /** @param array<string,mixed> $preset */
    public static function isInterviewPreset(array $preset): bool
    {
        $params = is_array($preset['params'] ?? null) ? $preset['params'] : [];
        $v = $params['interview'] ?? '';
        if ($v === true || $v === 1 || $v === '1') {
            return true;
        }
        return is_string($v) && trim($v) !== '';
    }

    /**
     * Kompakte Liste für Chat-Widget (aktive Presets).
     *
     * @return list<array<string,mixed>>
     */
    public static function listForWidget(int $limit = 24): array
    {
        $lim = max(1, min(50, $limit));
        $rows = self::listAll(true);
        $out = [];
        foreach (array_slice($rows, 0, $lim) as $r) {
            $out[] = [
                'id' => (int) ($r['id'] ?? 0),
                'name' => (string) ($r['name'] ?? ''),
                'description' => (string) ($r['description'] ?? ''),
                'category' => (string) ($r['category'] ?? 'allgemein'),
                'category_label' => self::categoryLabel((string) ($r['category'] ?? 'allgemein')),
                'start_text' => trim((string) (($r['params']['start_text'] ?? '') ?: ($r['name'] ?? ''))),
                'interview' => self::isInterviewPreset($r),
                'keywords' => is_array($r['keywords'] ?? null) ? $r['keywords'] : [],
                'params' => is_array($r['params'] ?? null) ? $r['params'] : [],
            ];
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    public static function get(int $id): ?array
    {
        if (!self::tablesReady() || $id <= 0) {
            return null;
        }
        $row = db()->fetchOne('SELECT * FROM assistant_presets WHERE id = ?', [$id]);
        return $row ? self::hydrate($row) : null;
    }

    /**
     * Keyword-Match gegen aktive Presets (längstes Keyword gewinnt).
     *
     * @return array<string,mixed>|null
     */
    public static function matchByKeywords(string $message): ?array
    {
        $msg = mb_strtolower(trim($message), 'UTF-8');
        if ($msg === '' || !self::tablesReady()) {
            return null;
        }
        $best = null;
        $bestLen = 0;
        foreach (self::listAll(true) as $preset) {
            $keywords = is_array($preset['keywords'] ?? null) ? $preset['keywords'] : [];
            foreach ($keywords as $kw) {
                $k = mb_strtolower(trim((string) $kw), 'UTF-8');
                if ($k === '') {
                    continue;
                }
                if (mb_strpos($msg, $k) !== false) {
                    $len = mb_strlen($k);
                    if ($len > $bestLen) {
                        $bestLen = $len;
                        $best = $preset;
                    }
                }
            }
        }
        return $best;
    }

    /**
     * Preset für Session/Agent auflösen (explizite ID oder Keyword).
     *
     * @return array{preset:?array, source:string}
     */
    public static function resolve(?int $presetId, string $message): array
    {
        if ($presetId !== null && $presetId > 0) {
            $p = self::get($presetId);
            if ($p && !empty($p['is_active'])) {
                return ['preset' => $p, 'source' => 'id'];
            }
        }
        $matched = self::matchByKeywords($message);
        if ($matched) {
            return ['preset' => $matched, 'source' => 'keyword'];
        }
        return ['preset' => null, 'source' => 'none'];
    }

    /**
     * System-Hinweis für LLM inkl. Parameter.
     * Optional: bereits aufgelöste Prompt/Params/Bindings (Platzhalter).
     *
     * @param array<string,mixed> $preset
     * @param array<string,mixed>|null $resolved Ergebnis von AssistantPresetPlaceholders::resolve
     */
    public static function promptBlock(array $preset, ?array $resolved = null): string
    {
        $name = trim((string) ($preset['name'] ?? ''));
        $cat = self::categoryLabel((string) ($preset['category'] ?? 'allgemein'));
        $prompt = trim((string) (($resolved['prompt'] ?? null) ?? ($preset['prompt_text'] ?? '')));
        $params = is_array($resolved['params'] ?? null)
            ? $resolved['params']
            : (is_array($preset['params'] ?? null) ? $preset['params'] : []);
        $lines = [
            'Aktive Vordefinition (Preset/Playbook) – befolge diese Anweisung als Leitfaden für die aktuelle Aufgabe:',
            'Name: ' . ($name !== '' ? $name : 'Ohne Name') . ' · Kategorie: ' . $cat,
        ];
        if ($prompt !== '') {
            $lines[] = 'Anweisung (Platzhalter aufgelöst):';
            $lines[] = $prompt;
        }
        if ($params !== []) {
            $json = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($json) && $json !== '' && $json !== '[]' && $json !== '{}') {
                $lines[] = 'Feste Parameter (JSON, verbindlich wo sinnvoll): ' . $json;
            }
        }
        $bindings = is_array($resolved['bindings'] ?? null) ? $resolved['bindings'] : [];
        $offerItems = is_array($resolved['offer_items'] ?? null) ? $resolved['offer_items'] : [];
        $bindBlock = AssistantPresetPlaceholders::bindingsPromptBlock($bindings, $offerItems);
        if ($bindBlock !== '') {
            $lines[] = $bindBlock;
        }
        if ($offerItems !== []) {
            $lines[] = 'Für Standard-Angebote: propose_create_offer mit customer_id/customer und den Positionen aus params.items (echte article_id).';
        }
        $lines[] = 'Kombiniere mit ERP-Wissen, Artikel-Recherche und vorhandenen Tools. Schreibaktionen nur via propose_* + Bestätigung.';
        return implode("\n", $lines);
    }

    /**
     * @param array<string,mixed> $data
     * @return array{ok:bool,message:string,id?:int,preset?:array}
     */
    public static function save(array $data, ?int $id = null): array
    {
        if (!self::tablesReady()) {
            return ['ok' => false, 'message' => 'Tabelle fehlt (DB-Update 2.86.0).'];
        }
        if (!self::canManage()) {
            return ['ok' => false, 'message' => 'Keine Berechtigung (Manager/Admin/Master).'];
        }

        $name = trim((string) ($data['name'] ?? ''));
        $prompt = trim((string) ($data['prompt_text'] ?? ''));
        if ($name === '') {
            return ['ok' => false, 'message' => 'Name ist erforderlich.'];
        }
        if ($prompt === '') {
            return ['ok' => false, 'message' => 'Anweisungs-Text (Prompt) ist erforderlich.'];
        }

        $category = self::normalizeCategory((string) ($data['category'] ?? 'allgemein'));
        $description = mb_substr(trim((string) ($data['description'] ?? '')), 0, 500);
        $paramsJson = self::normalizeJsonField($data['params_json'] ?? ($data['params'] ?? null), true);
        if ($paramsJson === false) {
            return ['ok' => false, 'message' => 'Parameter-JSON ist ungültig.'];
        }
        $keywordsJson = self::normalizeKeywordsField($data['keywords_json'] ?? ($data['keywords'] ?? null));
        if ($keywordsJson === false) {
            return ['ok' => false, 'message' => 'Keywords ungültig (JSON-Array oder komma-getrennt).'];
        }

        if (isset($data['from_form'])) {
            $isActive = !empty($data['is_active']) ? 1 : 0;
        } elseif (array_key_exists('is_active', $data)) {
            $v = $data['is_active'];
            $isActive = ($v === 0 || $v === '0' || $v === false || $v === '') ? 0 : 1;
        } else {
            $isActive = 1;
        }

        $sortOrder = (int) ($data['sort_order'] ?? 100);
        if ($sortOrder < 0) {
            $sortOrder = 0;
        }
        if ($sortOrder > 99999) {
            $sortOrder = 99999;
        }

        $now = date('Y-m-d H:i:s');
        $uid = (int) ($_SESSION['user_id'] ?? 0);
        $payload = [
            'name' => mb_substr($name, 0, 120),
            'description' => $description,
            'category' => $category,
            'prompt_text' => $prompt,
            'params_json' => $paramsJson,
            'keywords_json' => $keywordsJson,
            'is_active' => $isActive,
            'sort_order' => $sortOrder,
            'updated_at' => $now,
        ];

        if ($id !== null && $id > 0) {
            $existing = self::get($id);
            if (!$existing) {
                return ['ok' => false, 'message' => 'Vordefinition nicht gefunden.'];
            }
            db()->update('assistant_presets', $payload, 'id = ?', [$id]);
            $saved = self::get($id);
            return [
                'ok' => true,
                'message' => 'Vordefinition gespeichert.',
                'id' => $id,
                'preset' => $saved ?? [],
            ];
        }

        $payload['is_system'] = 0;
        $payload['created_by'] = $uid > 0 ? $uid : null;
        $payload['created_at'] = $now;
        $newId = (int) db()->insert('assistant_presets', $payload);
        $saved = self::get($newId);
        return [
            'ok' => $newId > 0,
            'message' => $newId > 0 ? 'Vordefinition angelegt.' : 'Speichern fehlgeschlagen.',
            'id' => $newId,
            'preset' => $saved ?? [],
        ];
    }

    /** @return array{ok:bool,message:string} */
    public static function delete(int $id): array
    {
        if (!self::tablesReady()) {
            return ['ok' => false, 'message' => 'Tabelle fehlt (DB-Update 2.86.0).'];
        }
        if (!self::canManage()) {
            return ['ok' => false, 'message' => 'Keine Berechtigung (Manager/Admin/Master).'];
        }
        if ($id <= 0) {
            return ['ok' => false, 'message' => 'Ungültige ID.'];
        }
        $existing = self::get($id);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Vordefinition nicht gefunden.'];
        }
        db()->delete('assistant_presets', 'id = ?', [$id]);
        return ['ok' => true, 'message' => 'Vordefinition gelöscht.'];
    }

    public static function categoryLabel(string $category): string
    {
        $c = self::normalizeCategory($category);
        return self::CATEGORIES[$c] ?? 'Allgemein';
    }

    public static function normalizeCategory(string $category): string
    {
        $c = mb_strtolower(trim($category), 'UTF-8');
        return array_key_exists($c, self::CATEGORIES) ? $c : 'allgemein';
    }

    /** @return array{ready:bool,total:int,active:int} */
    public static function getStats(): array
    {
        if (!self::tablesReady()) {
            return ['ready' => false, 'total' => 0, 'active' => 0];
        }
        $total = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM assistant_presets')['c'] ?? 0);
        $active = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM assistant_presets WHERE is_active = 1')['c'] ?? 0);
        return ['ready' => true, 'total' => $total, 'active' => $active];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private static function hydrate(array $row): array
    {
        $params = json_decode((string) ($row['params_json'] ?? ''), true);
        $keywords = json_decode((string) ($row['keywords_json'] ?? ''), true);
        $row['params'] = is_array($params) ? $params : [];
        $row['keywords'] = is_array($keywords) ? array_values(array_filter(array_map('strval', $keywords))) : [];
        $row['category_label'] = self::categoryLabel((string) ($row['category'] ?? 'allgemein'));
        $row['is_active'] = !empty($row['is_active']) ? 1 : 0;
        $row['is_system'] = !empty($row['is_system']) ? 1 : 0;
        $row['id'] = (int) ($row['id'] ?? 0);
        $row['sort_order'] = (int) ($row['sort_order'] ?? 100);
        return $row;
    }

    /**
     * @param mixed $raw
     * @return string|null|false false = invalid
     */
    private static function normalizeJsonField($raw, bool $allowEmptyObject = true)
    {
        if ($raw === null || $raw === '') {
            return $allowEmptyObject ? '{}' : null;
        }
        if (is_array($raw)) {
            $enc = json_encode($raw, JSON_UNESCAPED_UNICODE);
            return $enc !== false ? $enc : false;
        }
        $s = trim((string) $raw);
        if ($s === '') {
            return $allowEmptyObject ? '{}' : null;
        }
        $decoded = json_decode($s, true);
        if (!is_array($decoded)) {
            return false;
        }
        $enc = json_encode($decoded, JSON_UNESCAPED_UNICODE);
        return $enc !== false ? $enc : false;
    }

    /**
     * Keywords als JSON-Array-String oder komma-getrennte Liste.
     *
     * @param mixed $raw
     * @return string|false
     */
    private static function normalizeKeywordsField($raw)
    {
        if ($raw === null || $raw === '') {
            return '[]';
        }
        if (is_array($raw)) {
            $list = array_values(array_filter(array_map(static function ($v) {
                return trim((string) $v);
            }, $raw)));
            $enc = json_encode($list, JSON_UNESCAPED_UNICODE);
            return $enc !== false ? $enc : false;
        }
        $s = trim((string) $raw);
        if ($s === '') {
            return '[]';
        }
        if ($s[0] === '[') {
            $decoded = json_decode($s, true);
            if (!is_array($decoded)) {
                return false;
            }
            $list = array_values(array_filter(array_map(static function ($v) {
                return trim((string) $v);
            }, $decoded)));
            $enc = json_encode($list, JSON_UNESCAPED_UNICODE);
            return $enc !== false ? $enc : false;
        }
        $parts = preg_split('/\s*,\s*/u', $s) ?: [];
        $list = array_values(array_filter(array_map('trim', $parts)));
        $enc = json_encode($list, JSON_UNESCAPED_UNICODE);
        return $enc !== false ? $enc : false;
    }
}
