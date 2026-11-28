<?php
/**
 * Helix – ERP-Handbuch-Generator (Module, Entities, Flows, Tools)
 * Speichert strukturierte Knowledge-Chunks für RAG im Agent-Prompt.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

class AssistantErpHandbook
{
    private const STORAGE_REL = 'uploads/assistant/erp_handbook.json';
    private const COOLDOWN_SEC = 3600;

    public static function tableReady(): bool
    {
        return function_exists('db') && db()->tableExists('assistant_erp_knowledge');
    }

    /**
     * @return array{ran:bool,message:string,stats?:array<string,int|string>}
     */
    public static function maybeRebuild(bool $force = false): array
    {
        if (!$force) {
            $last = self::getMeta('erp_handbook_at');
            if ($last !== '' && (time() - strtotime($last)) < self::COOLDOWN_SEC) {
                return [
                    'ran' => false,
                    'message' => 'ERP-Handbuch kürzlich aktualisiert.',
                    'stats' => self::getStats(),
                ];
            }
        }
        return self::rebuild();
    }

    /**
     * @return array{ran:bool,message:string,stats:array<string,int|string>}
     */
    public static function rebuild(): array
    {
        $handbook = self::generate();
        $chunks = self::flattenToChunks($handbook);
        $written = 0;

        if (self::tableReady()) {
            db()->query('DELETE FROM assistant_erp_knowledge');
            $now = date('Y-m-d H:i:s');
            foreach ($chunks as $chunk) {
                db()->insert('assistant_erp_knowledge', [
                    'chunk_key' => mb_substr((string) $chunk['key'], 0, 120),
                    'kind' => mb_substr((string) $chunk['kind'], 0, 40),
                    'title' => mb_substr((string) $chunk['title'], 0, 255),
                    'content' => (string) $chunk['content'],
                    'tokens_approx' => (int) max(1, (int) ceil(mb_strlen((string) $chunk['content']) / 4)),
                    'updated_at' => $now,
                ]);
                $written++;
            }
        }

        self::writeStorageFile($handbook);
        self::setMeta('erp_handbook_at', date('Y-m-d H:i:s'));
        self::setMeta('erp_handbook_chunks', (string) $written);
        self::setMeta('erp_handbook_version', (string) ($handbook['version'] ?? '1'));

        return [
            'ran' => true,
            'message' => sprintf('ERP-Handbuch aktualisiert: %d Wissens-Chunks, %d Module.', $written, count($handbook['modules'] ?? [])),
            'stats' => [
                'chunks' => $written,
                'modules' => count($handbook['modules'] ?? []),
                'flows' => count($handbook['flows'] ?? []),
                'tools' => count($handbook['tools'] ?? []),
                'last_at' => self::getMeta('erp_handbook_at'),
            ],
        ];
    }

    /**
     * Relevante Chunks für eine User-Nachricht (einfaches Keyword-RAG).
     *
     * @return list<array{title:string,content:string,kind:string,score:int}>
     */
    public static function retrieveRelevant(string $query, int $limit = 6): array
    {
        $limit = max(1, min(20, $limit));
        $tokens = self::tokenize($query);
        $alwaysKinds = ['overview', 'flow', 'tools'];

        if (self::tableReady()) {
            $rows = db()->fetchAll(
                'SELECT chunk_key, kind, title, content FROM assistant_erp_knowledge ORDER BY kind, chunk_key'
            );
            if ($rows !== []) {
                return self::scoreRows($rows, $tokens, $alwaysKinds, $limit);
            }
        }

        // Fallback: Datei / frisch generieren
        $handbook = self::loadFromStorage() ?? self::generate();
        $chunks = self::flattenToChunks($handbook);
        $asRows = [];
        foreach ($chunks as $c) {
            $asRows[] = [
                'chunk_key' => $c['key'],
                'kind' => $c['kind'],
                'title' => $c['title'],
                'content' => $c['content'],
            ];
        }
        return self::scoreRows($asRows, $tokens, $alwaysKinds, $limit);
    }

    /**
     * Kompakter Block für System-Prompt.
     */
    public static function promptBlock(string $userMessage, int $maxChunks = 6): string
    {
        $hits = self::retrieveRelevant($userMessage, $maxChunks);
        if ($hits === []) {
            // Mindestens Overview
            $handbook = self::loadFromStorage() ?? self::generate();
            $summary = (string) ($handbook['summary'] ?? '');
            return $summary !== '' ? ("ERP-Systemwissen:\n" . $summary) : '';
        }
        $lines = ['ERP-Systemwissen (aktueller Index):'];
        foreach ($hits as $h) {
            $lines[] = '### ' . $h['title'];
            $lines[] = mb_substr($h['content'], 0, 1200);
        }
        return implode("\n", $lines);
    }

    /** @return array<string,int|string> */
    public static function getStats(): array
    {
        $chunks = 0;
        if (self::tableReady()) {
            $chunks = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM assistant_erp_knowledge')['c'] ?? 0);
        }
        return [
            'chunks' => $chunks,
            'last_at' => self::getMeta('erp_handbook_at'),
            'version' => self::getMeta('erp_handbook_version'),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public static function generate(): array
    {
        $modules = self::buildModules();
        $entities = self::buildEntities();
        $flows = self::buildFlows();
        $tools = self::buildToolsCatalog();
        $summary = "MasterDesk Pro ist ein ERP mit Modulen für Kunden, Artikel, Angebote, Aufträge, "
            . "Rechnungen, Projekte, Lager, Disposition u. a. Helix führt mehrstufige Aufgaben aus "
            . "(suchen → vorschlagen → Entwurf → Bestätigung → Anlegen). Schreibaktionen immer erst nach User-Bestätigung.";

        return [
            'version' => '2.85',
            'generated_at' => date('c'),
            'summary' => $summary,
            'modules' => $modules,
            'entities' => $entities,
            'flows' => $flows,
            'tools' => $tools,
            'principles' => [
                'Human-in-the-loop: propose_* Tools, nie stillschweigend schreiben',
                'Session-Gedächtnis: Folgefragen beziehen sich auf die aktuelle Unterhaltung',
                'Lernen: Memory-Korrekturen > historische Belegmuster > Artikelsuche',
                'Deutsch antworten; bei Unklarheit nachfragen (clarify)',
            ],
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function buildModules(): array
    {
        require_once __DIR__ . '/../../includes/License.php';
        $labels = Settings::getModulePermissionCatalog();
        $license = class_exists('License') ? License::getModuleCatalog() : [];
        $descriptions = self::moduleDescriptions();
        $actions = self::moduleActions();
        $out = [];
        foreach ($labels as $key => $label) {
            $key = (string) $key;
            $lic = is_array($license[$key] ?? null) ? $license[$key] : [];
            $out[] = [
                'key' => $key,
                'label' => (string) $label,
                'description' => $descriptions[$key] ?? ('Modul „' . $label . '“ in MasterDesk Pro.'),
                'typical_actions' => $actions[$key] ?? ['Öffnen und Datensätze pflegen'],
                'licensed' => $lic !== [],
                'license_label' => (string) ($lic['label'] ?? ''),
            ];
        }
        return $out;
    }

    /** @return array<string,array<string,mixed>> */
    private static function buildEntities(): array
    {
        return [
            'customer' => [
                'label' => 'Kunde',
                'tables' => ['customers'],
                'key_fields' => ['company_name', 'first_name', 'last_name', 'email', 'phone'],
                'search_via' => 'search_erp type=customer',
                'create_via' => 'propose_create_customer',
            ],
            'article' => [
                'label' => 'Artikel',
                'tables' => ['articles'],
                'key_fields' => ['article_number', 'name', 'selling_price', 'stock_quantity'],
                'search_via' => 'search_erp type=article / suggest_articles_for_request',
            ],
            'offer' => [
                'label' => 'Angebot',
                'tables' => ['offers', 'offer_items', 'assistant_article_research'],
                'flow' => 'Kunde → Requirements → Artikelstamm+Research → propose_create_offer → Bestätigen',
                'create_via' => 'propose_create_offer',
            ],
            'order' => [
                'label' => 'Auftrag',
                'tables' => ['orders', 'order_items'],
                'flow' => 'Oft aus Angebot; sonst Kunde + Positionen → propose_create_order',
                'create_via' => 'propose_create_order',
            ],
            'invoice' => [
                'label' => 'Rechnung',
                'tables' => ['invoices', 'invoice_items'],
                'flow' => 'Kunde/Auftrag → Positionen → propose_create_invoice',
                'create_via' => 'propose_create_invoice',
            ],
            'project' => [
                'label' => 'Projekt',
                'tables' => ['projects'],
                'search_via' => 'search_erp type=project',
            ],
            'appointment' => [
                'label' => 'Termin',
                'create_via' => 'propose_create_appointment',
            ],
            'task' => [
                'label' => 'Aufgabe / Lead',
                'create_via' => 'propose_create_task',
            ],
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function buildFlows(): array
    {
        return [
            [
                'id' => 'create_offer',
                'title' => 'Wie erstelle ich ein Angebot',
                'steps' => [
                    '1. Kunden finden (search_erp type=customer) oder Namen aus der Anfrage übernehmen',
                    '2. Freie Beschreibung verstehen (Maße, Folie, Filter …); suggest_articles_for_request',
                    '3. Kandidaten aus Artikelstamm + assistant_article_research; nur echte article_id wählen',
                    '4. Memory/Historie ergänzen wenn vorhanden; Mengen schätzen (z.B. Folie m²)',
                    '5. propose_create_offer mit customer + request_text (und optional items)',
                    '6. User bestätigt → Anlegen; Live-Research für gewählte Artikel ohne Eintrag speichern',
                ],
            ],
            [
                'id' => 'create_order',
                'title' => 'Wie erstelle ich einen Auftrag',
                'steps' => [
                    '1. Kunde klären',
                    '2. Positionen aus Anfrage oder aus angenommenem Angebot',
                    '3. propose_create_order → Bestätigung',
                ],
            ],
            [
                'id' => 'create_invoice',
                'title' => 'Wie erstelle ich eine Rechnung',
                'steps' => [
                    '1. Kunde/Projekt/Positionen klären',
                    '2. propose_create_invoice → Bestätigung',
                    '3. Optional: offene Posten mit get_analytics prüfen',
                ],
            ],
            [
                'id' => 'complex_sales',
                'title' => 'Komplexe Verkaufsaufgabe (mehrstufig)',
                'steps' => [
                    'Plan: Kunde finden → Artikel/Set vorschlagen → Angebot-Draft → Bestätigen → Anlegen',
                    'Bei jedem Write-Schritt: propose_* und auf Bestätigung warten',
                    'Session-Kontext nutzen für Folgefragen („ändere Menge“, „füge Filter hinzu“)',
                ],
            ],
            [
                'id' => 'learn_from_docs',
                'title' => 'Aus Belegen lernen',
                'steps' => [
                    'Knowledge-Index läuft über Angebote/Aufträge/Rechnungen (Cron + Button)',
                    'Bei Angebots-Tasks Evidence-Hinweis einbinden',
                    'User-Korrekturen mit remember_correction dauerhaft speichern',
                ],
            ],
        ];
    }

    /** @return list<array{name:string,description:string}> */
    private static function buildToolsCatalog(): array
    {
        $path = __DIR__ . '/assistant_tools.class.php';
        if (!is_file($path)) {
            return [];
        }
        require_once $path;
        if (!class_exists('AssistantTools')) {
            return [];
        }
        $schemas = AssistantTools::openaiToolSchemas();
        $out = [];
        foreach ($schemas as $s) {
            $fn = $s['function'] ?? [];
            $out[] = [
                'name' => (string) ($fn['name'] ?? ''),
                'description' => (string) ($fn['description'] ?? ''),
            ];
        }
        return $out;
    }

    /** @return array<string,string> */
    private static function moduleDescriptions(): array
    {
        return [
            'dashboard' => 'Überblick und Kennzahlen.',
            'customers' => 'Kundenstamm: Firmen/Privatkunden, Kontakte, Historie.',
            'offers' => 'Angebote mit Positionen; Ausgangspunkt für Aufträge.',
            'orders' => 'Aufträge / Auftragsabwicklung.',
            'invoices' => 'Rechnungen, Zahlungsstatus, offene Posten.',
            'delivery_notes' => 'Lieferscheine zur Warenauslieferung.',
            'issue_slips' => 'Ausfolgescheine / Materialausgabe.',
            'articles' => 'Artikelstamm, Preise, Lagerbestände.',
            'projects' => 'Projekte verknüpfen Belege und Arbeiten.',
            'disposition' => 'Disposition & Bestellvorschläge aus Meldebeständen.',
            'purchase_orders' => 'Einkaufsbestellungen an Lieferanten.',
            'suppliers' => 'Lieferantenstammdaten.',
            'assistant' => 'Helix – selbstlernende ERP-KI mit Chat, Tools und Knowledge.',
            'reports' => 'Auswertungen und Berichte.',
            'controlling' => 'Nachkalkulation / Controlling.',
            'maintenance' => 'Wartung und Serviceeinsätze.',
            'trockenlegung' => 'Trockenlegungsgeräte, Einsätze bei Kunden/Projekten und Versicherungsbericht.',
            'field_app' => 'Mobile App für Monteure.',
            'reminders' => 'Mahnwesen.',
            'payments' => 'Zahlungseingänge.',
            'cashbook' => 'Kassabuch.',
            'expenses' => 'Ausgaben und Eingangsrechnungen.',
            'mail' => 'E-Mail / Belegversand.',
            'pos' => 'Registrierkasse (HelloCash).',
            'inventur' => 'Inventur und Bestandsaufnahme.',
            'preispflege' => 'Preispflege und Aktionen.',
            'stuecklisten' => 'Stücklisten / Set-Artikel.',
            'mehrlager' => 'Mehrlager und Umlagerung.',
            'kundenpreise' => 'Kundenindividuelle Preise.',
            'datev' => 'Buchhaltungsexport nach BMD NTCS oder DATEV EXTF.',
            'chargen' => 'Chargen- und Seriennummern.',
            'servicevertraege' => 'Serviceverträge.',
            'aussendienst_pro' => 'Außendienst Pro.',
            'administration' => 'Systemverwaltung und Einstellungen.',
            'website' => 'Website / CMS.',
            'help' => 'Hilfe und Anleitungen.',
            'labels' => 'Artikeletiketten drucken.',
            'warehouse_worker' => 'Mobile Scan für Lagerarbeiter.',
        ];
    }

    /** @return array<string,list<string>> */
    private static function moduleActions(): array
    {
        return [
            'customers' => ['Kunde suchen', 'Kunde anlegen', 'Kontaktdaten pflegen'],
            'offers' => ['Angebot erstellen', 'Positionen aus Historie vorschlagen', 'Angebot → Auftrag'],
            'orders' => ['Auftrag anlegen', 'Status prüfen'],
            'invoices' => ['Rechnung erstellen', 'Offene Posten prüfen'],
            'articles' => ['Artikel suchen', 'Bestand prüfen', 'Preise anzeigen'],
            'projects' => ['Projekt suchen', 'Mit Belegen verknüpfen'],
            'disposition' => ['Unterbestand prüfen', 'Bestellvorschlag erzeugen'],
            'assistant' => ['Chat', 'Komplexe Aufgaben orchestrieren', 'Wissen aktualisieren'],
            'reports' => ['Umsatz', 'Offene Posten', 'Lagerkennzahlen'],
        ];
    }

    /**
     * @param array<string,mixed> $handbook
     * @return list<array{key:string,kind:string,title:string,content:string}>
     */
    private static function flattenToChunks(array $handbook): array
    {
        $chunks = [];
        $chunks[] = [
            'key' => 'overview',
            'kind' => 'overview',
            'title' => 'ERP Überblick',
            'content' => (string) ($handbook['summary'] ?? '')
                . "\nPrinzipien:\n- " . implode("\n- ", (array) ($handbook['principles'] ?? [])),
        ];

        foreach ((array) ($handbook['modules'] ?? []) as $m) {
            if (!is_array($m)) {
                continue;
            }
            $key = (string) ($m['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $acts = implode('; ', (array) ($m['typical_actions'] ?? []));
            $chunks[] = [
                'key' => 'mod:' . $key,
                'kind' => 'module',
                'title' => 'Modul: ' . ($m['label'] ?? $key),
                'content' => ($m['description'] ?? '') . "\nTypische Aktionen: " . $acts
                    . (!empty($m['licensed']) ? "\n(Lizenzmodul)" : ''),
            ];
        }

        foreach ((array) ($handbook['entities'] ?? []) as $ek => $e) {
            if (!is_array($e)) {
                continue;
            }
            $chunks[] = [
                'key' => 'ent:' . $ek,
                'kind' => 'entity',
                'title' => 'Entity: ' . ($e['label'] ?? $ek),
                'content' => json_encode($e, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '',
            ];
        }

        foreach ((array) ($handbook['flows'] ?? []) as $f) {
            if (!is_array($f)) {
                continue;
            }
            $id = (string) ($f['id'] ?? 'flow');
            $chunks[] = [
                'key' => 'flow:' . $id,
                'kind' => 'flow',
                'title' => (string) ($f['title'] ?? $id),
                'content' => implode("\n", (array) ($f['steps'] ?? [])),
            ];
        }

        $toolLines = [];
        foreach ((array) ($handbook['tools'] ?? []) as $t) {
            if (!is_array($t)) {
                continue;
            }
            $toolLines[] = '- ' . ($t['name'] ?? '') . ': ' . ($t['description'] ?? '');
        }
        if ($toolLines !== []) {
            $chunks[] = [
                'key' => 'tools',
                'kind' => 'tools',
                'title' => 'Ausführbare Helix-Tools',
                'content' => implode("\n", $toolLines),
            ];
        }

        return $chunks;
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param list<string> $tokens
     * @param list<string> $alwaysKinds
     * @return list<array{title:string,content:string,kind:string,score:int}>
     */
    private static function scoreRows(array $rows, array $tokens, array $alwaysKinds, int $limit): array
    {
        $scored = [];
        foreach ($rows as $row) {
            $kind = (string) ($row['kind'] ?? '');
            $hay = mb_strtolower(
                (string) ($row['title'] ?? '') . ' ' . (string) ($row['content'] ?? '') . ' ' . (string) ($row['chunk_key'] ?? ''),
                'UTF-8'
            );
            $score = in_array($kind, $alwaysKinds, true) ? 1 : 0;
            foreach ($tokens as $tok) {
                if ($tok !== '' && str_contains($hay, $tok)) {
                    $score += 2;
                }
            }
            // Boost für Angebots-/Kunden-Begriffe
            if (preg_match('/angebot|kunde|artikel|rechnung|auftrag|pool|modul/u', $hay) && $tokens !== []) {
                foreach ($tokens as $tok) {
                    if (str_contains('angebot kunde artikel rechnung auftrag pool modul helix', $tok)) {
                        $score += 1;
                    }
                }
            }
            if ($score <= 0) {
                continue;
            }
            $scored[] = [
                'title' => (string) ($row['title'] ?? ''),
                'content' => (string) ($row['content'] ?? ''),
                'kind' => $kind,
                'score' => $score,
            ];
        }
        usort($scored, static fn($a, $b) => $b['score'] <=> $a['score']);
        // Overview immer vorne halten falls vorhanden
        $overview = [];
        $rest = [];
        foreach ($scored as $s) {
            if ($s['kind'] === 'overview') {
                $overview[] = $s;
            } else {
                $rest[] = $s;
            }
        }
        return array_slice(array_merge($overview, $rest), 0, $limit);
    }

    /** @return list<string> */
    private static function tokenize(string $text): array
    {
        $text = mb_strtolower($text, 'UTF-8');
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $text) ?: [];
        $stop = ['der', 'die', 'das', 'und', 'oder', 'ein', 'eine', 'für', 'mit', 'von', 'zu', 'im', 'in', 'bitte', 'mir', 'ich'];
        $out = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if (mb_strlen($p) < 3 || in_array($p, $stop, true)) {
                continue;
            }
            $out[] = $p;
        }
        return array_values(array_unique($out));
    }

    /** @param array<string,mixed> $handbook */
    private static function writeStorageFile(array $handbook): void
    {
        $path = dirname(__DIR__, 2) . '/' . self::STORAGE_REL;
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents(
            $path,
            json_encode($handbook, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}'
        );
        // Markdown-Kurzfassung
        $mdPath = $dir . '/erp_handbook.md';
        $md = "# MasterDesk ERP – Helix Handbuch\n\n";
        $md .= ($handbook['summary'] ?? '') . "\n\n## Flows\n";
        foreach ((array) ($handbook['flows'] ?? []) as $f) {
            if (!is_array($f)) {
                continue;
            }
            $md .= '### ' . ($f['title'] ?? '') . "\n";
            foreach ((array) ($f['steps'] ?? []) as $step) {
                $md .= '- ' . $step . "\n";
            }
            $md .= "\n";
        }
        @file_put_contents($mdPath, $md);
    }

    /** @return array<string,mixed>|null */
    private static function loadFromStorage(): ?array
    {
        $path = dirname(__DIR__, 2) . '/' . self::STORAGE_REL;
        if (!is_file($path)) {
            return null;
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        return is_array($decoded) ? $decoded : null;
    }

    private static function getMeta(string $key): string
    {
        if (!db()->tableExists('assistant_knowledge_meta')) {
            return '';
        }
        $row = db()->fetchOne('SELECT meta_value FROM assistant_knowledge_meta WHERE meta_key = ?', [$key]);
        return $row ? (string) $row['meta_value'] : '';
    }

    private static function setMeta(string $key, string $value): void
    {
        if (!db()->tableExists('assistant_knowledge_meta')) {
            return;
        }
        $existing = db()->fetchOne('SELECT id FROM assistant_knowledge_meta WHERE meta_key = ?', [$key]);
        if ($existing) {
            db()->update('assistant_knowledge_meta', [
                'meta_value' => $value,
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'meta_key = ?', [$key]);
        } else {
            db()->insert('assistant_knowledge_meta', [
                'meta_key' => $key,
                'meta_value' => $value,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }
}
