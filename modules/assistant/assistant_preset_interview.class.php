<?php
/**
 * Helix – serverseitiges Angebots-Interview (Playbooks).
 * Fragt Stufe für Stufe, sucht Artikel selbst, legt das Angebot erst am Schluss vor.
 */
declare(strict_types=1);

require_once __DIR__ . '/assistant_actions.class.php';
require_once __DIR__ . '/assistant_sessions.class.php';
require_once __DIR__ . '/../articles/article.class.php';
require_once __DIR__ . '/../customers/customer.class.php';

class AssistantPresetInterview
{
    public const KIND_KOMPLETTMONTAGE = 'montage_b5320';
    public const META_KEY = 'preset_interview';

    public static function kindFromPreset(array $preset): string
    {
        $params = is_array($preset['params'] ?? null) ? $preset['params'] : [];
        $v = $params['interview'] ?? '';
        if ($v === true || $v === 1 || $v === '1') {
            return self::KIND_KOMPLETTMONTAGE;
        }
        $s = is_string($v) ? trim($v) : '';
        if ($s === 'komplettmontage_b5320') {
            return self::KIND_KOMPLETTMONTAGE;
        }
        return $s;
    }

    public static function isInterviewPreset(array $preset): bool
    {
        return self::kindFromPreset($preset) !== '';
    }

    /**
     * @param array<string,mixed> $preset
     * @param array<string,mixed> $bindings
     * @return array<string,mixed>|null  Helix-Antwort oder null = nicht zuständig
     */
    public static function handle(string $message, int $sessionId, array $preset, array $bindings, bool $isStart): array
    {
        $kind = self::kindFromPreset($preset);
        if ($kind === '') {
            return [
                'success' => true,
                'type' => 'message',
                'message' => 'Diese Vordefinition hat kein Interview.',
                'source' => 'preset_interview',
            ];
        }

        $meta = AssistantSessions::getMeta($sessionId);
        $state = is_array($meta[self::META_KEY] ?? null) ? $meta[self::META_KEY] : [];
        if ($isStart || ($state['kind'] ?? '') !== $kind || ($state['step'] ?? '') === '') {
            $state = self::freshState($kind, $preset, $bindings);
        } else {
            $state = self::mergeCustomer($state, $bindings);
        }

        $out = self::advanceKomplettmontage($message, $state, $isStart);
        $newState = is_array($out['state'] ?? null) ? $out['state'] : $state;
        AssistantSessions::patchMeta($sessionId, [self::META_KEY => $newState]);

        if (!empty($out['cancelled'])) {
            AssistantSessions::patchMeta($sessionId, [self::META_KEY => null]);
            return [
                'success' => true,
                'type' => 'message',
                'message' => trim((string) ($out['message'] ?? 'Interview abgebrochen.')),
                'source' => 'preset_interview',
                '_interview_cancel' => true,
            ];
        }

        if (!empty($out['prepared']) && is_array($out['prepared'])) {
            if (($out['prepared']['type'] ?? '') === 'confirm') {
                AssistantSessions::patchMeta($sessionId, [self::META_KEY => null]);
            }
            return $out['prepared'] + ['_interview_done' => true];
        }

        $msg = trim((string) ($out['message'] ?? 'Bitte kurz antworten.'));
        return [
            'success' => true,
            'type' => 'clarify',
            'message' => $msg,
            'intent' => 'preset_interview',
            'awaiting' => 'interview',
            'source' => 'preset_interview',
            'mode' => 'rules',
        ];
    }

    /**
     * @param array<string,mixed> $preset
     * @param array<string,mixed> $bindings
     * @return array<string,mixed>
     */
    private static function freshState(string $kind, array $preset, array $bindings): array
    {
        $params = is_array($preset['params'] ?? null) ? $preset['params'] : [];
        $kunde = is_array($bindings['kunde'] ?? null) ? $bindings['kunde'] : [];
        $main = trim((string) ($params['main_article'] ?? $params['title'] ?? ''));
        $queries = is_array($params['main_queries'] ?? null) ? array_values($params['main_queries']) : [];
        $follow = is_array($params['follow_articles'] ?? null) ? array_values($params['follow_articles']) : [];
        return [
            'kind' => $kind,
            'step' => 'main_find',
            'title' => trim((string) ($params['title'] ?? $main)),
            'main_article' => $main,
            'main_queries' => $queries,
            'follow_articles' => $follow,
            'follow_idx' => 0,
            'customer_id' => (int) ($kunde['id'] ?? 0),
            'customer' => self::customerLabel($kunde),
            'items' => [],
            'hits' => [],
            'pending_article' => null,
            'mehr_selected' => [],
            'mehr_qty_idx' => 0,
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @param array<string,mixed> $bindings
     * @return array<string,mixed>
     */
    private static function mergeCustomer(array $state, array $bindings): array
    {
        $kunde = is_array($bindings['kunde'] ?? null) ? $bindings['kunde'] : [];
        if ((int) ($state['customer_id'] ?? 0) <= 0 && (int) ($kunde['id'] ?? 0) > 0) {
            $state['customer_id'] = (int) $kunde['id'];
            $state['customer'] = self::customerLabel($kunde);
        }
        return $state;
    }

    /**
     * @param array<string,mixed> $state
     * @return array{message?:string,state:array,prepared?:array}
     */
    private static function advanceKomplettmontage(string $message, array $state, bool $isStart): array
    {
        $answer = trim($message);
        if (self::isCancel($answer) && !$isStart) {
            return [
                'message' => 'Interview abgebrochen. Kein Angebot angelegt.',
                'state' => ['kind' => $state['kind'] ?? '', 'step' => ''],
                'cancelled' => true,
            ];
        }

        $step = (string) ($state['step'] ?? 'main_find');
        if ($isStart) {
            $step = 'main_find';
        }

        switch ($step) {
            case 'main_find':
                return self::stepMainFind($state);

            case 'main_pick':
                $picked = self::pickFromHits($answer, $state['hits'] ?? []);
                if ($picked === null) {
                    return [
                        'message' => "Bitte eine Nummer aus der Liste wählen.\n\n" . self::formatHits($state['hits'] ?? []),
                        'state' => $state,
                    ];
                }
                $state['pending_article'] = $picked;
                $state['step'] = 'main_qty';
                return [
                    'message' => 'Welche **Menge** für „' . self::artName($picked) . '“?',
                    'state' => $state,
                ];

            case 'main_qty':
                $qty = self::parseQty($answer);
                if ($qty === null || $qty <= 0) {
                    return [
                        'message' => 'Bitte eine Menge nennen (z. B. 1 oder 2,5).',
                        'state' => $state,
                    ];
                }
                $state = self::addItem($state, $state['pending_article'] ?? [], $qty);
                $state['pending_article'] = null;
                return self::askFollow($state, 0);

            case 'follow_ask':
                return self::stepFollowAnswer($answer, $state);

            case 'follow_pick':
                $picked = self::pickFromHits($answer, $state['hits'] ?? []);
                if ($picked === null) {
                    return [
                        'message' => "Bitte eine Nummer wählen.\n\n" . self::formatHits($state['hits'] ?? []),
                        'state' => $state,
                    ];
                }
                $qty = (float) ($state['fix_qty'] ?? 1);
                $state = self::addItem($state, $picked, $qty > 0 ? $qty : 1);
                $state['pending_article'] = null;
                $state['hits'] = [];
                return self::askFollow($state, (int) ($state['follow_idx'] ?? 0) + 1);

            case 'main_query':
                if (self::isNo($answer)) {
                    return self::askFollow($state, 0);
                }
                return self::stepMainSearchTerm($state, $answer);

            case 'mehr_which':
                if (self::isNo($answer)) {
                    return self::askFix($state, 'fix_pvc');
                }
                $sel = self::parseIndexList($answer, $state['hits'] ?? []);
                if ($sel === []) {
                    return [
                        'message' => "Welche Mehraufwände? Nummer(n) nennen, z. B. `1, 3` oder `keine`.\n\n"
                            . self::formatHits($state['hits'] ?? []),
                        'state' => $state,
                    ];
                }
                $withQty = self::parseIndexQtyMap($answer, $state['hits'] ?? []);
                if ($withQty !== []) {
                    foreach ($withQty as $row) {
                        $state = self::addItem($state, $row['article'], (float) $row['qty']);
                    }
                    return self::askFix($state, 'fix_pvc');
                }
                $state['mehr_selected'] = $sel;
                $state['mehr_qty_idx'] = 0;
                $state['step'] = 'mehr_qty';
                $first = $sel[0];
                return [
                    'message' => 'Menge für „' . self::artName($first) . '“?',
                    'state' => $state,
                ];

            case 'mehr_qty':
                $qty = self::parseQty($answer);
                if ($qty === null || $qty <= 0) {
                    return ['message' => 'Bitte eine Menge nennen (oder 0 zum Weglassen).', 'state' => $state];
                }
                $idx = (int) ($state['mehr_qty_idx'] ?? 0);
                $sel = is_array($state['mehr_selected'] ?? null) ? $state['mehr_selected'] : [];
                if (isset($sel[$idx]) && $qty > 0) {
                    $state = self::addItem($state, $sel[$idx], $qty);
                }
                $idx++;
                if ($idx < count($sel)) {
                    $state['mehr_qty_idx'] = $idx;
                    return [
                        'message' => 'Menge für „' . self::artName($sel[$idx]) . '“?',
                        'state' => $state,
                    ];
                }
                $state['mehr_selected'] = [];
                return self::askFix($state, 'fix_pvc');

            case 'fix_pvc':
                return self::stepFixAnswer(
                    $answer,
                    $state,
                    'fix_pvc',
                    'Einglasen von Fixverglasungen PVC und Aluminium',
                    ['Einglasen Fixverglasungen PVC', 'Fixverglasungen PVC und Aluminium'],
                    'fix_holz'
                );

            case 'fix_holz':
                return self::stepFixAnswer(
                    $answer,
                    $state,
                    'fix_holz',
                    'Einglasen von Fixverglasungen Holz-Alu',
                    ['Einglasen Fixverglasungen Holz-Alu', 'Fixverglasungen Holz-Alu'],
                    'fix_schwer'
                );

            case 'fix_schwer':
                return self::stepFixAnswer(
                    $answer,
                    $state,
                    'fix_schwer',
                    'Aufzahlung Fixverglasungen in Schwerlastausführung',
                    ['Aufzahlung Fixverglasungen Schwerlast', 'Schwerlastausführung'],
                    'anfahrt_ask'
                );

            case 'fix_pick':
                $picked = self::pickFromHits($answer, $state['hits'] ?? []);
                if ($picked === null) {
                    return [
                        'message' => "Bitte eine Nummer wählen.\n\n" . self::formatHits($state['hits'] ?? []),
                        'state' => $state,
                    ];
                }
                $state['pending_article'] = $picked;
                $next = (string) ($state['fix_next'] ?? 'anfahrt_ask');
                $qty = (float) ($state['fix_qty'] ?? 1);
                $state = self::addItem($state, $picked, $qty > 0 ? $qty : 1);
                $state['pending_article'] = null;
                $state['hits'] = [];
                return self::afterFix($state, $next);

            case 'anfahrt_ask':
                if (self::isNo($answer)) {
                    return self::askNatur($state);
                }
                if (!self::isYes($answer) && self::parseQty($answer) === null) {
                    return [
                        'message' => 'Soll eine **Anfahrtspauschale** angeboten werden? (ja / nein)',
                        'state' => $state,
                    ];
                }
                $hits = self::search('Anfahrtspauschale', 40);
                if ($hits === []) {
                    $hits = self::search('Anfahrt', 40);
                }
                if ($hits === []) {
                    return self::askNatur($state, "Keine Anfahrtspauschale im Stamm gefunden.\n\n");
                }
                if (count($hits) === 1) {
                    $state = self::addItem($state, $hits[0], 1);
                    return self::askNatur($state, 'Anfahrtspauschale übernommen (Menge 1).\n\n');
                }
                $state['hits'] = $hits;
                $state['step'] = 'anfahrt_pick';
                return [
                    'message' => "Welche **Anfahrtspauschale**?\n\n" . self::formatHits($hits),
                    'state' => $state,
                ];

            case 'anfahrt_pick':
                $picked = self::pickFromHits($answer, $state['hits'] ?? []);
                if ($picked === null) {
                    if (self::isNo($answer)) {
                        return self::askNatur($state);
                    }
                    return [
                        'message' => "Bitte eine Nummer wählen.\n\n" . self::formatHits($state['hits'] ?? []),
                        'state' => $state,
                    ];
                }
                $state = self::addItem($state, $picked, 1);
                $state['hits'] = [];
                return self::askNatur($state);

            case 'natur_ask':
                if (self::isNo($answer)) {
                    return self::askExtra($state);
                }
                if (!self::isYes($answer) && self::parseQty($answer) === null) {
                    return [
                        'message' => 'Soll eine **Naturmaßnahme** angeboten werden? (ja / nein)',
                        'state' => $state,
                    ];
                }
                $qty = self::parseQty($answer);
                $hits = self::search('Naturmaßnahme', 20);
                if ($hits === []) {
                    $hits = self::search('Naturmassnahme', 20);
                }
                if ($hits === []) {
                    $hits = self::search('Naturmaß', 20);
                }
                if ($hits === []) {
                    return self::askExtra($state, "Keine Naturmaßnahme im Stamm gefunden.\n\n");
                }
                $useQty = ($qty !== null && $qty > 0) ? $qty : 1.0;
                if (count($hits) === 1) {
                    $state = self::addItem($state, $hits[0], $useQty);
                    return self::askExtra($state);
                }
                $state['hits'] = $hits;
                $state['fix_qty'] = $useQty;
                $state['step'] = 'natur_pick';
                return [
                    'message' => "Welche **Naturmaßnahme**?\n\n" . self::formatHits($hits),
                    'state' => $state,
                ];

            case 'natur_pick':
                $picked = self::pickFromHits($answer, $state['hits'] ?? []);
                if ($picked === null) {
                    if (self::isNo($answer)) {
                        return self::askExtra($state);
                    }
                    return [
                        'message' => "Bitte eine Nummer wählen.\n\n" . self::formatHits($state['hits'] ?? []),
                        'state' => $state,
                    ];
                }
                $qty = (float) ($state['fix_qty'] ?? 1);
                $state = self::addItem($state, $picked, $qty > 0 ? $qty : 1);
                $state['hits'] = [];
                return self::askExtra($state);

            case 'extra_ask':
                if (self::isNo($answer) || self::isDone($answer)) {
                    return self::finishOffer($state);
                }
                if (self::isYes($answer) || $answer === '') {
                    $state['step'] = 'extra_query';
                    return [
                        'message' => 'Welchen Artikel soll ich suchen? (Name oder Nummer)',
                        'state' => $state,
                    ];
                }
                // Freitext = direkt suchen
                return self::stepExtraSearch($state, $answer);

            case 'extra_query':
                if (self::isNo($answer) || self::isDone($answer)) {
                    return self::finishOffer($state);
                }
                return self::stepExtraSearch($state, $answer);

            case 'extra_pick':
                $picked = self::pickFromHits($answer, $state['hits'] ?? []);
                if ($picked === null) {
                    if (self::isNo($answer)) {
                        return self::askExtra($state);
                    }
                    return [
                        'message' => "Bitte eine Nummer wählen.\n\n" . self::formatHits($state['hits'] ?? []),
                        'state' => $state,
                    ];
                }
                $state['pending_article'] = $picked;
                $state['step'] = 'extra_qty';
                return [
                    'message' => 'Menge für „' . self::artName($picked) . '“?',
                    'state' => $state,
                ];

            case 'extra_qty':
                $qty = self::parseQty($answer);
                if ($qty === null || $qty <= 0) {
                    return ['message' => 'Bitte eine Menge nennen.', 'state' => $state];
                }
                $state = self::addItem($state, $state['pending_article'] ?? [], $qty);
                $state['pending_article'] = null;
                $state['hits'] = [];
                return self::askExtra($state);

            default:
                return self::stepMainFind($state);
        }
    }

    /**
     * @param array<string,mixed> $state
     * @return array{message:string,state:array}
     */
    private static function stepMainFind(array $state): array
    {
        $label = self::mainLabel($state);
        $queries = is_array($state['main_queries'] ?? null) ? $state['main_queries'] : [];
        if ($queries === []) {
            $queries = [$label];
        }
        $hits = [];
        foreach ($queries as $q) {
            $q = trim((string) $q);
            if ($q === '') {
                continue;
            }
            $hits = self::search($q, 20);
            if ($hits !== []) {
                break;
            }
        }
        if ($hits === []) {
            $state['step'] = 'main_query';
            $state['pending_article'] = null;
            return [
                'message' => 'Den Artikel **' . $label . '** habe ich im Stamm nicht gefunden. Bitte einen Suchbegriff oder die Artikelnummer nennen (oder `nein` zum Überspringen).',
                'state' => $state,
            ];
        }
        if (count($hits) === 1) {
            $state['pending_article'] = $hits[0];
            $state['step'] = 'main_qty';
            return [
                'message' => 'Hauptposition: **' . self::artName($hits[0]) . '**'
                    . ' (' . self::artPrice($hits[0]) . ")\n\nWelche **Menge**?",
                'state' => $state,
            ];
        }
        $state['hits'] = $hits;
        $state['step'] = 'main_pick';
        return [
            'message' => 'Mehrere Treffer für **' . $label . "**. Welche Position?\n\n"
                . self::formatHits($hits),
            'state' => $state,
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @return array{message:string,state:array}
     */
    private static function stepMainSearchTerm(array $state, string $query): array
    {
        $q = trim($query);
        $hits = self::search($q, 20);
        if ($hits === []) {
            $state['step'] = 'main_query';
            return [
                'message' => 'Keine Artikel für „' . $q . '“. Anderen Suchbegriff nennen oder `nein` zum Überspringen.',
                'state' => $state,
            ];
        }
        if (count($hits) === 1) {
            $state['pending_article'] = $hits[0];
            $state['step'] = 'main_qty';
            return [
                'message' => 'Hauptposition: **' . self::artName($hits[0]) . '** (' . self::artPrice($hits[0]) . ")\n\nWelche **Menge**?",
                'state' => $state,
            ];
        }
        $state['hits'] = $hits;
        $state['step'] = 'main_pick';
        return [
            'message' => "Mehrere Treffer. Welche Nummer?\n\n" . self::formatHits($hits),
            'state' => $state,
        ];
    }

    /** @param array<string,mixed> $state */
    private static function mainLabel(array $state): string
    {
        $m = trim((string) ($state['main_article'] ?? ''));
        if ($m !== '') {
            return $m;
        }
        $t = trim((string) ($state['title'] ?? ''));
        return $t !== '' ? $t : 'Hauptposition';
    }

    /**
     * @param array<string,mixed> $state
     * @return list<array{label:string,queries?:list<string>}|string>
     */
    private static function followList(array $state): array
    {
        return is_array($state['follow_articles'] ?? null) ? $state['follow_articles'] : [];
    }

    /**
     * @param array<string,mixed> $state
     * @return array{message:string,state:array}
     */
    private static function askFollow(array $state, int $idx, string $prefix = ''): array
    {
        $list = self::followList($state);
        if ($idx >= count($list)) {
            return self::stepMehrList($state, $prefix);
        }
        $row = $list[$idx];
        $label = is_array($row) ? trim((string) ($row['label'] ?? '')) : trim((string) $row);
        $state['follow_idx'] = $idx;
        $state['step'] = 'follow_ask';
        $state['hits'] = [];
        return [
            'message' => $prefix . 'Gibt es **' . $label . '**? (ja + Menge / nein)',
            'state' => $state,
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @return array{message?:string,state:array}
     */
    private static function stepFollowAnswer(string $answer, array $state): array
    {
        $idx = (int) ($state['follow_idx'] ?? 0);
        $list = self::followList($state);
        $row = $list[$idx] ?? null;
        $label = is_array($row) ? trim((string) ($row['label'] ?? '')) : trim((string) $row);
        if ($label === '') {
            return self::askFollow($state, $idx + 1);
        }
        if (self::isNo($answer)) {
            return self::askFollow($state, $idx + 1);
        }
        $qty = self::parseQty($answer);
        $yes = self::isYes($answer);
        if (!$yes && $qty === null) {
            $state['step'] = 'follow_ask';
            return [
                'message' => '**' . $label . '** – ja oder nein? Bei ja bitte die Menge angeben (z. B. `ja 2` oder `2`).',
                'state' => $state,
            ];
        }
        $useQty = ($qty !== null && $qty > 0) ? $qty : 1.0;
        $queries = is_array($row) && is_array($row['queries'] ?? null) ? $row['queries'] : [$label];
        $hits = [];
        foreach ($queries as $q) {
            $q = trim((string) $q);
            if ($q === '') {
                continue;
            }
            $hits = self::search($q, 15);
            if ($hits !== []) {
                break;
            }
        }
        if ($hits === []) {
            return self::askFollow($state, $idx + 1, 'Artikel „' . $label . "“ nicht gefunden.\n\n");
        }
        if (count($hits) === 1) {
            $state = self::addItem($state, $hits[0], $useQty);
            return self::askFollow($state, $idx + 1);
        }
        $state['hits'] = $hits;
        $state['fix_qty'] = $useQty;
        $state['step'] = 'follow_pick';
        return [
            'message' => "Mehrere Treffer für „{$label}“. Welche?\n\n" . self::formatHits($hits),
            'state' => $state,
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @return array{message:string,state:array}
     */
    private static function stepMehrList(array $state, string $prefix = ''): array
    {
        $hits = self::search('Mehraufwand', 40, true);
        if ($hits === []) {
            return self::askFix($state, 'fix_pvc', $prefix . "Keine Artikel mit Namen beginnend auf „Mehraufwand“ gefunden.\n\n");
        }
        $state['hits'] = $hits;
        $state['step'] = 'mehr_which';
        return [
            'message' => $prefix . "Welche **Mehraufwände** sollen ins Angebot? (Nummern, z. B. `1, 3` – oder `keine`)\n\n"
                . self::formatHits($hits),
            'state' => $state,
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @param list<string> $fallbackQueries
     * @return array{message?:string,state:array,prepared?:array}
     */
    private static function stepFixAnswer(
        string $answer,
        array $state,
        string $currentStep,
        string $label,
        array $fallbackQueries,
        string $nextStep
    ): array {
        if (self::isNo($answer)) {
            return self::afterFix($state, $nextStep);
        }
        $qty = self::parseQty($answer);
        $yes = self::isYes($answer);
        if (!$yes && $qty === null) {
            $state['step'] = $currentStep;
            return [
                'message' => '**' . $label . '** – ja oder nein? Bei ja bitte die Menge angeben (z. B. `ja 2` oder `2`).',
                'state' => $state,
            ];
        }
        $useQty = ($qty !== null && $qty > 0) ? $qty : 1.0;
        $hits = self::search($label, 15);
        if ($hits === []) {
            foreach ($fallbackQueries as $q) {
                $hits = self::search($q, 15);
                if ($hits !== []) {
                    break;
                }
            }
        }
        if ($hits === []) {
            return self::afterFix($state, $nextStep, 'Artikel „' . $label . "“ nicht gefunden.\n\n");
        }
        if (count($hits) === 1) {
            $state = self::addItem($state, $hits[0], $useQty);
            return self::afterFix($state, $nextStep);
        }
        $state['hits'] = $hits;
        $state['fix_qty'] = $useQty;
        $state['fix_next'] = $nextStep;
        $state['step'] = 'fix_pick';
        return [
            'message' => "Mehrere Treffer für „{$label}“. Welche?\n\n" . self::formatHits($hits),
            'state' => $state,
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @return array{message:string,state:array}
     */
    private static function afterFix(array $state, string $next, string $prefix = ''): array
    {
        if ($next === 'fix_holz') {
            return self::askFix($state, 'fix_holz', $prefix);
        }
        if ($next === 'fix_schwer') {
            return self::askFix($state, 'fix_schwer', $prefix);
        }
        $state['step'] = 'anfahrt_ask';
        $state['hits'] = [];
        return [
            'message' => $prefix . 'Soll eine **Anfahrtspauschale** angeboten werden? (ja / nein)',
            'state' => $state,
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @return array{message:string,state:array}
     */
    private static function askFix(array $state, string $step, string $prefix = ''): array
    {
        $labels = [
            'fix_pvc' => 'Gibt es **Einglasen von Fixverglasungen PVC und Aluminium**? (ja + Menge / nein)',
            'fix_holz' => 'Gibt es **Einglasen von Fixverglasungen Holz-Alu**? (ja + Menge / nein)',
            'fix_schwer' => 'Gibt es eine **Aufzahlung Fixverglasungen in Schwerlastausführung**? (ja + Menge / nein)',
        ];
        $state['step'] = $step;
        $state['hits'] = [];
        return [
            'message' => $prefix . ($labels[$step] ?? 'Weiter?'),
            'state' => $state,
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @return array{message:string,state:array}
     */
    private static function askNatur(array $state, string $prefix = ''): array
    {
        $state['step'] = 'natur_ask';
        $state['hits'] = [];
        return [
            'message' => $prefix . 'Soll eine **Naturmaßnahme** angeboten werden? (ja / nein)',
            'state' => $state,
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @return array{message:string,state:array}
     */
    private static function askExtra(array $state, string $prefix = ''): array
    {
        $state['step'] = 'extra_ask';
        $state['hits'] = [];
        $sum = self::summarizeItems($state);
        return [
            'message' => $prefix . $sum . "\nSollen noch **weitere Artikel** ins Angebot? (ja + Suchbegriff / nein = fertig)",
            'state' => $state,
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @return array{message:string,state:array}
     */
    private static function stepExtraSearch(array $state, string $query): array
    {
        $q = trim($query);
        $q = preg_replace('/^(ja|yes|ok)\s*[,:]?\s*/ui', '', $q) ?? $q;
        $q = trim((string) $q);
        if ($q === '') {
            $state['step'] = 'extra_query';
            return [
                'message' => 'Welchen Artikel soll ich suchen?',
                'state' => $state,
            ];
        }
        $hits = self::search($q, 20);
        if ($hits === []) {
            $state['step'] = 'extra_query';
            return [
                'message' => 'Keine Artikel für „' . $q . '“. Anderen Suchbegriff nennen oder `nein` zum Abschluss.',
                'state' => $state,
            ];
        }
        if (count($hits) === 1) {
            $state['pending_article'] = $hits[0];
            $state['step'] = 'extra_qty';
            return [
                'message' => 'Gefunden: **' . self::artName($hits[0]) . '** (' . self::artPrice($hits[0]) . ")\n\nWelche Menge?",
                'state' => $state,
            ];
        }
        $state['hits'] = $hits;
        $state['step'] = 'extra_pick';
        return [
            'message' => "Treffer für „{$q}“. Welche Nummer?\n\n" . self::formatHits($hits),
            'state' => $state,
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @return array{message?:string,state:array,prepared?:array}
     */
    private static function finishOffer(array $state): array
    {
        $items = is_array($state['items'] ?? null) ? $state['items'] : [];
        if ($items === []) {
            return [
                'message' => 'Es sind keine Positionen gesammelt. Interview beendet.',
                'state' => $state,
            ];
        }
        $customer = trim((string) ($state['customer'] ?? ''));
        $cid = (int) ($state['customer_id'] ?? 0);
        $rawItems = [];
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $aid = (int) ($it['article_id'] ?? 0);
            $qty = (float) ($it['quantity'] ?? 0);
            if ($aid <= 0 || $qty <= 0) {
                continue;
            }
            $rawItems[] = [
                'article_id' => $aid,
                'query' => (string) ($it['name'] ?? ''),
                'quantity' => $qty,
            ];
        }
        $prepared = AssistantActions::prepare([
            'intent' => 'create_offer',
            'slots' => [
                'customer' => $cid > 0 ? (string) $cid : $customer,
                'customer_id' => $cid,
                'title' => (string) ($state['title'] ?? self::mainLabel($state)),
                'items' => $rawItems,
                'raw_message' => (string) ($state['title'] ?? self::mainLabel($state)),
            ],
            'clarification' => null,
            'raw_message' => (string) ($state['title'] ?? self::mainLabel($state)),
        ]);
        return [
            'state' => $state,
            'prepared' => $prepared,
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @param array<string,mixed> $article
     * @return array<string,mixed>
     */
    private static function addItem(array $state, array $article, float $qty): array
    {
        $id = (int) ($article['id'] ?? $article['article_id'] ?? 0);
        if ($id <= 0 || $qty <= 0) {
            return $state;
        }
        if (!isset($state['items']) || !is_array($state['items'])) {
            $state['items'] = [];
        }
        $state['items'][] = [
            'article_id' => $id,
            'name' => self::artName($article),
            'quantity' => $qty,
            'unit_price' => (float) ($article['selling_price'] ?? 0),
        ];
        return $state;
    }

    /**
     * @param array<string,mixed> $state
     */
    private static function summarizeItems(array $state): string
    {
        $items = is_array($state['items'] ?? null) ? $state['items'] : [];
        if ($items === []) {
            return "Bisher keine Positionen.\n";
        }
        $lines = ["**Bisherige Positionen:**"];
        $n = 1;
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $lines[] = $n . ') ' . ($it['name'] ?? '') . ' × ' . self::fmtQty((float) ($it['quantity'] ?? 0));
            $n++;
        }
        return implode("\n", $lines) . "\n";
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function search(string $q, int $limit = 20, bool $nameStartsWith = false): array
    {
        $rows = AssistantActions::searchArticles($q, $limit);
        if ($nameStartsWith) {
            $ql = mb_strtolower(trim($q), 'UTF-8');
            $rows = array_values(array_filter($rows, static function ($r) use ($ql) {
                $name = mb_strtolower((string) ($r['name'] ?? ''), 'UTF-8');
                return $ql !== '' && mb_strpos($name, $ql) === 0;
            }));
        }
        return $rows;
    }

    /**
     * @param list<array<string,mixed>> $hits
     */
    private static function formatHits(array $hits): string
    {
        $lines = [];
        $i = 1;
        foreach ($hits as $h) {
            $lines[] = $i . ') ID ' . (int) ($h['id'] ?? 0) . ' · ' . self::artName($h) . ' (' . self::artPrice($h) . ')';
            $i++;
            if ($i > 40) {
                break;
            }
        }
        return implode("\n", $lines);
    }

    /**
     * @param list<array<string,mixed>> $hits
     * @return array<string,mixed>|null
     */
    private static function pickFromHits(string $answer, array $hits): ?array
    {
        if ($hits === []) {
            return null;
        }
        $a = trim($answer);
        if (preg_match('/^#?(\d+)$/', $a, $m)) {
            $n = (int) $m[1];
            if ($n >= 1 && $n <= count($hits)) {
                return $hits[$n - 1];
            }
            foreach ($hits as $h) {
                if ((int) ($h['id'] ?? 0) === $n) {
                    return $h;
                }
            }
        }
        $al = mb_strtolower($a, 'UTF-8');
        foreach ($hits as $h) {
            $nr = mb_strtolower(trim((string) ($h['article_number'] ?? '')), 'UTF-8');
            $name = mb_strtolower(trim((string) ($h['name'] ?? '')), 'UTF-8');
            if ($nr !== '' && $nr === $al) {
                return $h;
            }
            if ($name !== '' && $name === $al) {
                return $h;
            }
        }
        return null;
    }

    /**
     * @param list<array<string,mixed>> $hits
     * @return list<array<string,mixed>>
     */
    private static function parseIndexList(string $answer, array $hits): array
    {
        $al = mb_strtolower(trim($answer), 'UTF-8');
        if ($al === 'alle' || $al === 'alles') {
            return $hits;
        }
        $out = [];
        if (preg_match_all('/\d+/', $answer, $m)) {
            $seen = [];
            foreach ($m[0] as $num) {
                $n = (int) $num;
                if ($n >= 1 && $n <= count($hits) && empty($seen[$n])) {
                    $out[] = $hits[$n - 1];
                    $seen[$n] = true;
                }
            }
        }
        return $out;
    }

    /**
     * z. B. "1:2, 3:1" → Artikel mit Mengen. Leer wenn keine expliziten Mengen.
     *
     * @param list<array<string,mixed>> $hits
     * @return list<array{article:array,qty:float}>
     */
    private static function parseIndexQtyMap(string $answer, array $hits): array
    {
        if (!preg_match_all('/(\d+)\s*[:x×]\s*(\d+(?:[.,]\d+)?)/ui', $answer, $m, PREG_SET_ORDER)) {
            return [];
        }
        $out = [];
        foreach ($m as $row) {
            $n = (int) $row[1];
            $qty = (float) str_replace(',', '.', $row[2]);
            if ($n >= 1 && $n <= count($hits) && $qty > 0) {
                $out[] = ['article' => $hits[$n - 1], 'qty' => $qty];
            }
        }
        return $out;
    }

    private static function parseQty(string $s): ?float
    {
        $s = trim($s);
        if ($s === '') {
            return null;
        }
        if (preg_match('/(\d+(?:[.,]\d+)?)/u', $s, $m)) {
            $n = (float) str_replace(',', '.', $m[1]);
            return $n >= 0 ? $n : null;
        }
        return null;
    }

    private static function isYes(string $s): bool
    {
        $l = mb_strtolower(trim($s), 'UTF-8');
        return (bool) preg_match('/^(ja|yes|ok|okay|jo|j|y)\b/u', $l);
    }

    private static function isNo(string $s): bool
    {
        $l = mb_strtolower(trim($s), 'UTF-8');
        return (bool) preg_match('/^(nein|no|n|keine|keiner|keins|ohne|skip|überspringen|ueberspringen)\b/u', $l);
    }

    private static function isDone(string $s): bool
    {
        $l = mb_strtolower(trim($s), 'UTF-8');
        return (bool) preg_match('/^(fertig|abschluss|weiter\s*ohne|das wars|das war\'s)\b/u', $l);
    }

    private static function isCancel(string $s): bool
    {
        $l = mb_strtolower(trim($s), 'UTF-8');
        return (bool) preg_match('/^(abbrechen|cancel|stop|abbruch)\b/u', $l);
    }

    /** @param array<string,mixed> $a */
    private static function artName(array $a): string
    {
        $nr = trim((string) ($a['article_number'] ?? ''));
        $name = trim((string) ($a['name'] ?? ''));
        if ($nr !== '' && $name !== '') {
            return $nr . ' – ' . $name;
        }
        return $name !== '' ? $name : $nr;
    }

    /** @param array<string,mixed> $a */
    private static function artPrice(array $a): string
    {
        return number_format((float) ($a['selling_price'] ?? 0), 2, ',', '.') . ' €';
    }

    private static function fmtQty(float $q): string
    {
        if (abs($q - round($q)) < 0.001) {
            return (string) (int) round($q);
        }
        return number_format($q, 2, ',', '.');
    }

    /** @param array<string,mixed> $c */
    private static function customerLabel(array $c): string
    {
        if ($c === []) {
            return '';
        }
        $company = trim((string) ($c['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        return trim(trim((string) ($c['first_name'] ?? '')) . ' ' . trim((string) ($c['last_name'] ?? '')));
    }
}
