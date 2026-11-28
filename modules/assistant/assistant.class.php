<?php
/**
 * ERP-Assistent – selbstlernende Orchestrierung (Tools + Fallback + Knowledge)
 */
declare(strict_types=1);

require_once __DIR__ . '/assistant_settings.class.php';
require_once __DIR__ . '/assistant_parser.class.php';
require_once __DIR__ . '/assistant_actions.class.php';
require_once __DIR__ . '/assistant_llm.class.php';
require_once __DIR__ . '/assistant_tools.class.php';
require_once __DIR__ . '/assistant_knowledge.class.php';
require_once __DIR__ . '/assistant_learning.class.php';
require_once __DIR__ . '/assistant_sessions.class.php';
require_once __DIR__ . '/assistant_erp_handbook.class.php';
require_once __DIR__ . '/assistant_presets.class.php';
require_once __DIR__ . '/assistant_preset_placeholders.class.php';
require_once __DIR__ . '/assistant_preset_interview.class.php';
require_once __DIR__ . '/../../includes/License.php';

class Assistant
{
    private const PENDING_KEY = 'assistant_pending';
    private const DRAFT_KEY = 'assistant_draft';
    private const SESSION_KEY = 'assistant_active_session';
    private const PENDING_TTL = 600;
    private const MODULE = 'assistant';
    private const AGENT_MAX_ROUNDS = 8;

    public static function canUse(): bool
    {
        if (!class_exists('Auth') || !Auth::isLoggedIn()) {
            return false;
        }
        if (!License::isModuleAccessible(self::MODULE)) {
            return false;
        }
        if (!AssistantSettings::isEnabled()) {
            return false;
        }
        if (method_exists('Auth', 'isFieldAppOnlyUser') && Auth::isFieldAppOnlyUser()) {
            return false;
        }
        $role = isset($_SESSION['role']) ? (string) $_SESSION['role'] : 'user';
        if (method_exists('Auth', 'isMasterUser') && Auth::isMasterUser()) {
            return true;
        }
        require_once dirname(__DIR__, 2) . '/includes/ModuleRollout.php';
        if (!ModuleRollout::canAccess('assistant')) {
            return false;
        }
        return Settings::isModuleEnabledForRole('assistant', $role);
    }

    public static function isLicensedOrTrial(): bool
    {
        return License::isModuleAccessible(self::MODULE);
    }

    /**
     * @param list<array{role?:string,content?:string}> $history
     * @return array<string,mixed>
     */
    public static function chat(string $message, array $history = [], ?int $sessionId = null, ?int $presetId = null): array
    {
        if (!self::canUse()) {
            return [
                'success' => false,
                'type' => 'license',
                'message' => 'Helix benötigt eine gültige Lizenz oder einen aktiven Testzeitraum.',
                'license_url' => 'modules/assistant/license.php',
            ];
        }

        $message = trim($message);
        if ($message === '') {
            return ['success' => false, 'message' => 'Bitte eine Nachricht eingeben.'];
        }

        $session = AssistantSessions::ensure($sessionId ?? self::activeSessionId());
        $sid = $session ? (int) $session['id'] : null;
        if ($sid) {
            self::setActiveSessionId($sid);
        }

        // Vordefinition: explizit gewählt oder per Keyword → Session-Kontext
        self::applyPresetContext($sid, $message, $presetId);

        // Index / ERP-Handbuch bei Nutzung leicht aktualisieren (gedrosselt)
        try {
            AssistantKnowledge::maybeIndex(false);
        } catch (Throwable $e) {
            // ignore
        }
        try {
            AssistantErpHandbook::maybeRebuild(false);
        } catch (Throwable $e) {
            // ignore
        }

        // Session-History bevorzugen (persistentes Gedächtnis)
        if ($sid && AssistantSessions::tablesReady()) {
            $dbHistory = AssistantSessions::getHistory($sid, AssistantSessions::CONTEXT_MESSAGES);
            if ($dbHistory !== []) {
                $history = $dbHistory;
            }
        }

        $lower = mb_strtolower($message, 'UTF-8');
        $draftPeek = self::getDraft($sid);
        $interviewDraft = is_array($draftPeek)
            && (
                ($draftPeek['intent'] ?? '') === 'preset_interview'
                || ($draftPeek['awaiting'] ?? '') === 'interview'
            );

        if (preg_match('/^(ja|yes|ok|okay|bestätigen|bestaetigen|confirm|anlegen)$/u', $lower)) {
            $pending = self::getPending($sid);
            if ($pending) {
                self::logMessage('user', $message, 'confirm', null, 'ok', $sid);
                return self::attachSession(self::confirm((string) $pending['token'], $sid), $sid);
            }
        }
        // Im Interview bedeutet „nein“ = diesen Schritt überspringen, nicht die ganze Aktion abbrechen.
        if (!$interviewDraft && preg_match('/^(nein|no|abbrechen|cancel)$/u', $lower)) {
            $pending = self::getPending($sid);
            if ($pending) {
                $meta = is_array($pending['payload']['_learn_meta'] ?? null) ? $pending['payload']['_learn_meta'] : [];
                $pk = trim((string) (($meta['dimensions'] ?? '') . ' ' . implode(' ', (array) ($meta['features'] ?? []))));
                if ($pk !== '') {
                    AssistantLearning::recordReject($pk, 'suggestion', ['reason' => 'user_cancel']);
                }
                self::logMessage('user', $message, 'cancel', null, 'ok', $sid);
                return self::attachSession(self::cancel((string) $pending['token'], $sid), $sid);
            }
            if (self::getDraft($sid)) {
                self::clearDraft($sid);
                self::logMessage('user', $message, 'cancel', null, 'ok', $sid);
                $out = ['success' => true, 'type' => 'message', 'message' => 'Aktion abgebrochen.'];
                self::logMessage('assistant', $out['message'], 'cancel', null, 'ok', $sid);
                return self::attachSession($out, $sid);
            }
        }

        // Offene Rückfrage (Kunde/Positionen/Platzhalter/…) – Antwort zuerst als Slot füllen
        $draft = self::getDraft($sid);
        if ($draft) {
            $quick = AssistantParser::parseRules($message);
            $quickIntent = (string) ($quick['intent'] ?? 'unknown');
            $draftIntent = (string) ($draft['intent'] ?? '');
            $isNewCommand = $quickIntent !== 'unknown'
                && $quickIntent !== 'help'
                && $quickIntent !== $draftIntent
                && $draftIntent !== 'preset_placeholders'
                && $draftIntent !== 'preset_interview'
                && (bool) preg_match('/\b(erstell|anleg|mach|schreib|suche|finde|zeig|list)/ui', $message);
            if ($isNewCommand) {
                self::clearDraft($sid);
            } else {
                return self::attachSession(self::resumeDraft($message, $draft, $sid), $sid);
            }
        }

        // ERP-Platzhalter im Preset auflösen (nach Draft-Resume, sonst doppelte Rückfrage)
        $phGate = self::gatePresetPlaceholders($sid, $message);
        if ($phGate !== null) {
            return self::attachSession($phGate, $sid);
        }

        // Interview-Playbooks (Komplettmontage …): Server fragt selbst – Prompt nie als Artikelsuche.
        if ($sid) {
            $iv = self::runPresetInterview($message, $sid);
            if ($iv !== null) {
                return self::attachSession($iv, $sid);
            }
        }

        self::clearPending($sid);

        // 1) Klare ERP-Regel-Intents → Actions (deterministisch)
        $rules = AssistantParser::parseRules($message);
        if (self::isClearErpIntent($rules)) {
            return self::attachSession(
                self::finalizePrepared(AssistantActions::prepare($rules), $rules, $message, $sid),
                $sid
            );
        }

        // 2) API-Key gesetzt → Agent-Loop (Plan → Tools → Observe)
        if (AssistantLlm::isConfigured()) {
            $llmResult = self::chatWithTools($message, $history, $sid);
            if ($llmResult !== null) {
                return self::attachSession($llmResult, $sid);
            }
            return self::attachSession([
                'success' => true,
                'type' => 'message',
                'message' => "Die KI-Antwort ist fehlgeschlagen. Bitte erneut versuchen oder unter Einstellungen → Helix die API prüfen.\n\n"
                    . AssistantActions::helpText(),
                'source' => 'llm_error',
                'mode' => 'llm',
            ], $sid);
        }

        // 3) Ohne API-Key: nur Regel-Parser
        $parsed = AssistantParser::parse($message, $history);
        if (($parsed['intent'] ?? '') === 'unknown') {
            return self::attachSession([
                'success' => true,
                'type' => 'message',
                'message' => "Ohne API-Key verstehe ich vor allem ERP-Befehle (Angebot, Rechnung, Suche, Auswertungen).\n"
                    . "Für allgemeinen Chat und intelligente Sets bitte OpenAI-kompatiblen API-Key unter Einstellungen → Helix hinterlegen.\n\n"
                    . AssistantActions::helpText(),
                'source' => 'fallback',
                'mode' => 'rules',
            ], $sid);
        }
        return self::attachSession(
            self::finalizePrepared(AssistantActions::prepare($parsed), $parsed, $message, $sid),
            $sid
        );
    }

    /**
     * Hohe Regel-Confidence für echte ERP-Aktionen (nicht unknown / Erklärfragen).
     *
     * @param array<string,mixed> $parsed
     */
    private static function isClearErpIntent(array $parsed): bool
    {
        $intent = (string) ($parsed['intent'] ?? 'unknown');
        if ($intent === 'unknown' || $intent === '') {
            return false;
        }
        if ((float) ($parsed['confidence'] ?? 0) < 0.65) {
            return false;
        }
        $allowed = [
            'help',
            'analytics',
            'search',
            'create_offer',
            'create_order',
            'create_invoice',
            'create_customer',
            'create_appointment',
            'create_task',
        ];
        return in_array($intent, $allowed, true);
    }

    /**
     * Antwort auf eine offene Clarify-Frage in den Draft-Slots fortsetzen.
     *
     * @param array<string,mixed> $draft
     * @return array<string,mixed>
     */
    private static function resumeDraft(string $message, array $draft, ?int $sessionId = null): array
    {
        $intent = (string) ($draft['intent'] ?? 'unknown');
        $awaiting = (string) ($draft['awaiting'] ?? '');
        $slots = is_array($draft['slots'] ?? null) ? $draft['slots'] : [];
        $answer = trim($message);

        if ($intent === '' || $intent === 'unknown' || $awaiting === '' || $answer === '') {
            self::clearDraft($sessionId);
            return [
                'success' => true,
                'type' => 'message',
                'message' => "Das habe ich nicht verstanden.\n\n" . AssistantActions::helpText(),
            ];
        }

        // Preset-Platzhalter-Rückfrage ({{input:…}} / fehlender Kunde/Artikel)
        if ($intent === 'preset_placeholders' || str_starts_with($awaiting, 'preset_ph:')) {
            return self::resumePresetPlaceholderDraft($message, $draft, $sessionId);
        }
        if ($intent === 'preset_interview' || $awaiting === 'interview') {
            $sid = $sessionId ?? 0;
            $out = $sid > 0 ? self::runPresetInterview($message, $sid) : null;
            return $out ?? [
                'success' => true,
                'type' => 'message',
                'message' => 'Interview nicht mehr aktiv.',
                'source' => 'preset_interview',
            ];
        }

        switch ($awaiting) {
            case 'customer':
                $slots['customer'] = AssistantParser::sanitizeCustomerName($answer);
                unset($slots['customer_id']);
                break;
            case 'customer_or_project':
                $slots['_customer_or_project'] = AssistantParser::sanitizeCustomerName($answer);
                unset($slots['customer'], $slots['customer_id'], $slots['project']);
                break;
            case 'customer_name':
                $slots = array_merge($slots, AssistantParser::parseCustomerNameReply($answer));
                break;
            case 'items':
                $slots['items'] = AssistantParser::parseItemList($answer);
                $slots['raw_message'] = trim((string) (($slots['raw_message'] ?? '') . ' ' . $answer));
                break;
            case 'search_query':
                $slots['search_query'] = $answer;
                break;
            case 'project':
                $slots['project'] = $answer;
                break;
            case 'starts_at':
                $slots['starts_at'] = $answer;
                break;
            case 'title':
                $slots['title'] = $answer;
                break;
            default:
                $slots[$awaiting] = $answer;
                break;
        }

        self::clearDraft($sessionId);
        $parsed = [
            'intent' => $intent,
            'slots' => $slots,
            'confidence' => 0.9,
            'source' => 'draft_resume',
            'clarification' => null,
            'raw_message' => (string) ($slots['raw_message'] ?? $answer),
        ];
        return self::finalizePrepared(AssistantActions::prepare($parsed), $parsed, $message, $sessionId);
    }

    /**
     * Agent-Loop: Plan → Tool calls → observe → next step (max N rounds).
     *
     * @param list<array{role?:string,content?:string}> $history
     * @return array<string,mixed>|null
     */
    private static function chatWithTools(string $message, array $history, ?int $sessionId = null): ?array
    {
        $knowledgeCtx = '';
        $playbooks = '';
        $erpKnowledge = '';
        $presetBlock = '';
        try {
            $knowledgeCtx = AssistantKnowledge::buildTaskContext($message, 8);
        } catch (Throwable $e) {
            error_log('Assistant knowledge ctx: ' . $e->getMessage());
        }
        try {
            $playbooks = AssistantLearning::playbookPromptBlock(6);
        } catch (Throwable $e) {
            error_log('Assistant playbooks: ' . $e->getMessage());
        }
        try {
            $erpKnowledge = AssistantErpHandbook::promptBlock($message, 6);
        } catch (Throwable $e) {
            error_log('Assistant ERP handbook: ' . $e->getMessage());
        }
        try {
            $presetBlock = self::activePresetPromptBlock($sessionId);
        } catch (Throwable $e) {
            error_log('Assistant presets: ' . $e->getMessage());
        }

        $system = "Du bist Helix – die selbstlernende ERP-KI von MasterDesk Pro.\n"
            . "Technisch: Function-Calling, RAG über ERP-Handbuch + Belegwissen, Session-Gedächtnis – kein AGI.\n"
            . "Antworte immer auf Deutsch, klar und verständlich.\n"
            . "Du kennst die MasterDesk-Module, Entities und typischen Flows (siehe ERP-Systemwissen).\n"
            . "Komplexe Aufgaben mehrstufig lösen: Planen → Tools nutzen → Ergebnis beobachten → nächsten Schritt.\n"
            . "Beispiel-Flow: Kunde finden → Bedarf/Maße verstehen → Artikel aus Stamm+Recherche wählen "
            . "→ Angebot-Draft → User bestätigt → Anlegen.\n"
            . "Allgemeine oder erklärende Fragen (Unterschiede, Definitionen, Module erklären) "
            . "direkt als Textantwort – OHNE Tool, außer get_erp_knowledge hilft.\n"
            . "Nur bei konkreten ERP-Aktionen (anlegen, suchen, auswerten) die Tools nutzen.\n"
            . "Für Schreibaktionen IMMER die propose_*-Tools nutzen (Human-in-the-loop; User bestätigt).\n"
            . "Priorität bei Artikeln: 1) Memory/Korrekturen 2) Historie 3) Artikel-Recherche (Stamm) 4) Suche.\n"
            . "NIE erfundene Artikel-IDs – nur IDs aus Tool-Ergebnissen / Artikelstamm.\n"
            . "Bei freier Beschreibung (Pool 8x5x1,5 Sandfolie Salzfilter): "
            . "propose_create_offer mit customer + request_text (Helix recherchiert Positionen).\n"
            . "Nutze suggest_articles_for_request bei komplexen Anfragen.\n"
            . "Wenn Evidence aus Historie/Recherche vorliegt, im Entwurf erwähnen.\n"
            . "Wenn ein Kundenname genannt wird, sofort propose_*/search_erp mit diesem Namen – nicht nur nachfragen.\n"
            . "Antwortet der User nur mit einem Namen/Firma auf deine Kundenfrage, rufe propose_* mit customer=dieser Name auf.\n"
            . "Session-Kontext: Folgefragen beziehen sich auf diese Unterhaltung.\n"
            . "Aktive Vordefinitionen (Presets) haben Vorrang als Aufgaben-Leitfaden.\n";
        if ($presetBlock !== '') {
            $system .= "\n" . $presetBlock . "\n";
        }
        if ($erpKnowledge !== '') {
            $system .= "\n" . $erpKnowledge . "\n";
        }
        if ($knowledgeCtx !== '') {
            $system .= "\nAktueller Lernkontext aus Belegen/Memory:\n" . $knowledgeCtx . "\n";
        }
        if ($playbooks !== '') {
            $system .= "\n" . $playbooks . "\n";
        }

        $messages = [['role' => 'system', 'content' => $system]];
        foreach (array_slice($history, -AssistantSessions::CONTEXT_MESSAGES) as $h) {
            $role = ($h['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = trim((string) ($h['content'] ?? ''));
            if ($content !== '') {
                $messages[] = ['role' => $role, 'content' => $content];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        $preferPlainChat = AssistantParser::looksLikeGeneralQuestion(mb_strtolower($message, 'UTF-8'));
        // ERP-Fragen zu Modulen/Flows → Tools erlauben
        if ($preferPlainChat && preg_match('/\b(modul|wie erstelle|ablauf|flow|was kann helix|werkzeug)/ui', $message)) {
            $preferPlainChat = false;
        }
        $tools = $preferPlainChat ? [] : AssistantTools::openaiToolSchemas();
        $lastError = '';
        $maxRounds = self::AGENT_MAX_ROUNDS;
        $earlyReturnTools = [
            'get_analytics', 'help', 'search_erp', 'suggest_articles_for_request',
            'refresh_knowledge_index', 'run_article_research_batch',
            'remember_correction', 'reject_suggestion',
            'suggest_next_steps', 'get_erp_knowledge', 'get_customer', 'get_article',
        ];

        for ($round = 0; $round < $maxRounds; $round++) {
            $resp = AssistantLlm::chat($messages, $tools, $preferPlainChat ? 0.4 : 0.2);
            if (empty($resp['ok'])) {
                $lastError = trim((string) ($resp['message'] ?? 'LLM-Fehler'));
                error_log('Assistant chatWithTools fail: ' . $lastError);
                if ($tools !== []) {
                    $plain = self::plainLlmReply($messages, $message, 0.4, $sessionId);
                    if ($plain !== null) {
                        return $plain;
                    }
                }
                return [
                    'success' => true,
                    'type' => 'message',
                    'message' => $lastError !== ''
                        ? ('KI-Fehler: ' . $lastError)
                        : 'KI-Antwort fehlgeschlagen.',
                    'source' => 'llm_error',
                    'mode' => 'llm',
                ];
            }

            $toolCalls = is_array($resp['tool_calls'] ?? null) ? $resp['tool_calls'] : [];
            if ($toolCalls === []) {
                $content = trim((string) ($resp['content'] ?? ''));
                self::logMessage('user', $message, 'general_chat', null, 'ok', $sessionId);
                self::logMessage('assistant', $content, 'general_chat', null, 'ok', $sessionId);
                return [
                    'success' => true,
                    'type' => 'message',
                    'message' => $content !== '' ? $content : 'Keine Antwort.',
                    'source' => 'llm',
                    'mode' => 'llm',
                    'agent_rounds' => $round + 1,
                ];
            }

            $assistantMsg = $resp['raw'] ?? [
                'role' => 'assistant',
                'content' => $resp['content'] ?? null,
                'tool_calls' => [],
            ];
            $messages[] = $assistantMsg;

            foreach ($toolCalls as $tc) {
                $name = (string) ($tc['name'] ?? '');
                $args = is_array($tc['arguments'] ?? null) ? $tc['arguments'] : [];
                $result = AssistantTools::execute($name, $args);

                if (in_array(($result['type'] ?? ''), ['confirm', 'clarify'], true)) {
                    $out = self::finalizePrepared($result, [
                        'intent' => (string) ($result['intent'] ?? $name),
                        'slots' => is_array($result['slots'] ?? null) ? $result['slots'] : [],
                        'source' => 'llm_tools',
                        'raw_message' => $message,
                    ], $message, $sessionId);
                    $out['mode'] = 'llm';
                    $out['agent_rounds'] = $round + 1;
                    return $out;
                }

                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => (string) ($tc['id'] ?? ''),
                    'content' => json_encode([
                        'type' => $result['type'] ?? 'message',
                        'message' => $result['message'] ?? '',
                        'evidence' => $result['evidence'] ?? ($result['learning_note'] ?? ''),
                        'data' => $result['data'] ?? null,
                    ], JSON_UNESCAPED_UNICODE),
                ];

                // Bei klarer Einzel-Tool-Antwort ohne weiteren Loop-Bedarf (außer plan_task)
                if (in_array($name, $earlyReturnTools, true) && count($toolCalls) === 1 && $round === 0) {
                    // Bei Suche/Vorschlägen oft Folge-Schritt nötig → weiterloopen wenn komplex
                    $complex = (bool) preg_match('/\b(und dann|danach|angebot|erstell|anleg|komplett)/ui', $message);
                    if (!$complex || in_array($name, ['get_analytics', 'help', 'get_erp_knowledge'], true)) {
                        self::logMessage('user', $message, $name, null, 'ok', $sessionId);
                        self::logMessage('assistant', (string) ($result['message'] ?? ''), $name, null, 'ok', $sessionId);
                        return [
                            'success' => true,
                            'type' => (string) ($result['type'] ?? 'message'),
                            'message' => (string) ($result['message'] ?? ''),
                            'links' => $result['links'] ?? [],
                            'source' => 'llm_tools',
                            'mode' => 'llm',
                            'learning_note' => $result['evidence'] ?? ($result['learning_note'] ?? ''),
                            'agent_rounds' => $round + 1,
                        ];
                    }
                }
            }
        }

        $plain = self::plainLlmReply($messages, $message, 0.3, $sessionId);
        if ($plain !== null) {
            return $plain;
        }

        return [
            'success' => true,
            'type' => 'message',
            'message' => 'Die KI konnte die Anfrage nach mehreren Schritten nicht abschließen. Bitte kürzer formulieren oder bestätigen Sie einen Zwischenstand.',
            'source' => 'llm_error',
            'mode' => 'llm',
        ];
    }

    /**
     * Einfacher LLM-Textchat ohne Tools (General-Chat / Fallback).
     *
     * @param list<array<string,mixed>> $messages
     * @return array<string,mixed>|null
     */
    private static function plainLlmReply(array $messages, string $userMessage, float $temperature = 0.4, ?int $sessionId = null): ?array
    {
        $msgs = $messages;
        $msgs[] = [
            'role' => 'user',
            'content' => 'Bitte antworte jetzt direkt auf Deutsch als Fließtext, ohne Tools oder Funktionsaufrufe.',
        ];
        $resp = AssistantLlm::chat($msgs, [], $temperature);
        if (empty($resp['ok'])) {
            return null;
        }
        $content = trim((string) ($resp['content'] ?? ''));
        if ($content === '') {
            return null;
        }
        self::logMessage('user', $userMessage, 'general_chat', null, 'ok', $sessionId);
        self::logMessage('assistant', $content, 'general_chat', null, 'ok', $sessionId);
        return [
            'success' => true,
            'type' => 'message',
            'message' => $content,
            'source' => 'llm',
            'mode' => 'llm',
        ];
    }

    /**
     * @param array<string,mixed> $prepared
     * @param array<string,mixed> $parsed
     * @return array<string,mixed>
     */
    private static function finalizePrepared(array $prepared, array $parsed, string $message, ?int $sessionId = null): array
    {
        if (($prepared['type'] ?? '') === 'confirm') {
            self::clearDraft($sessionId);
            $token = bin2hex(random_bytes(16));
            $pending = [
                'token' => $token,
                'intent' => (string) ($prepared['intent'] ?? ''),
                'payload' => $prepared['payload'] ?? [],
                'expires' => time() + self::PENDING_TTL,
            ];
            self::setPending($pending, $sessionId);
            self::logMessage('user', $message, (string) ($parsed['intent'] ?? ''), null, 'ok', $sessionId);
            self::logMessage('assistant', (string) ($prepared['message'] ?? ''), (string) ($parsed['intent'] ?? ''), $token, 'ok', $sessionId);
            $src = (string) ($parsed['source'] ?? 'rules');
            return [
                'success' => true,
                'type' => 'confirm',
                'message' => (string) ($prepared['message'] ?? 'Aktion bestätigen?'),
                'confirm_token' => $token,
                'confirm_label' => (string) ($prepared['confirm_label'] ?? 'Bestätigen'),
                'intent' => (string) ($prepared['intent'] ?? ''),
                'source' => $src,
                'mode' => self::modeFromSource($src),
                'learning_note' => (string) ($prepared['learning_note'] ?? ''),
            ];
        }

        if (($prepared['type'] ?? '') === 'clarify') {
            $intent = (string) ($prepared['intent'] ?? $parsed['intent'] ?? '');
            $awaiting = (string) ($prepared['awaiting'] ?? '');
            $slots = is_array($prepared['slots'] ?? null)
                ? $prepared['slots']
                : (is_array($parsed['slots'] ?? null) ? $parsed['slots'] : []);
            if ($awaiting !== '' && $intent !== '' && $intent !== 'unknown') {
                self::setDraft([
                    'intent' => $intent,
                    'slots' => $slots,
                    'awaiting' => $awaiting,
                    'expires' => time() + self::PENDING_TTL,
                ], $sessionId);
            } else {
                self::clearDraft($sessionId);
            }
            self::logMessage('user', $message, $intent, null, 'ok', $sessionId);
            self::logMessage('assistant', (string) ($prepared['message'] ?? ''), $intent, null, 'ok', $sessionId);
            $src = (string) ($parsed['source'] ?? 'rules');
            return [
                'success' => true,
                'type' => 'clarify',
                'message' => (string) ($prepared['message'] ?? ''),
                'links' => $prepared['links'] ?? [],
                'intent' => $intent,
                'awaiting' => $awaiting,
                'source' => $src,
                'mode' => self::modeFromSource($src),
                'learning_note' => (string) ($prepared['learning_note'] ?? ''),
            ];
        }

        self::clearDraft($sessionId);
        self::logMessage('user', $message, (string) ($parsed['intent'] ?? ''), null, 'ok', $sessionId);
        self::logMessage('assistant', (string) ($prepared['message'] ?? ''), (string) ($parsed['intent'] ?? ''), null, 'ok', $sessionId);
        $src = (string) ($parsed['source'] ?? 'rules');
        return [
            'success' => true,
            'type' => (string) ($prepared['type'] ?? 'message'),
            'message' => (string) ($prepared['message'] ?? ''),
            'links' => $prepared['links'] ?? [],
            'intent' => (string) ($parsed['intent'] ?? ''),
            'source' => $src,
            'mode' => self::modeFromSource($src),
            'learning_note' => (string) ($prepared['learning_note'] ?? ''),
        ];
    }

    /**
     * Capability-Mode für API/Badge (nicht Antwort-Pfad – der steht in source).
     * Bei konfiguriertem Key immer llm, sonst rules.
     */
    private static function modeFromSource(string $source): string
    {
        if (AssistantLlm::isConfigured()) {
            return 'llm';
        }
        // Ohne Key: LLM-Quellen trotzdem als llm markieren (Fehlerfälle)
        if (str_starts_with($source, 'llm') || $source === 'general_chat') {
            return 'llm';
        }
        return 'rules';
    }

    /** @return array<string,mixed> */
    public static function confirm(string $token, ?int $sessionId = null): array
    {
        if (!self::canUse()) {
            return ['success' => false, 'message' => 'Helix ist nicht verfügbar.'];
        }
        $sid = $sessionId ?? self::activeSessionId();
        $pending = self::getPending($sid);
        if (!$pending || !hash_equals((string) $pending['token'], $token)) {
            return ['success' => false, 'message' => 'Keine ausstehende Aktion oder Sitzung abgelaufen.'];
        }
        $intent = (string) ($pending['intent'] ?? '');
        $payload = is_array($pending['payload'] ?? null) ? $pending['payload'] : [];
        self::clearPending($sid);
        $result = AssistantActions::execute($intent, $payload);
        $msg = (string) ($result['message'] ?? ($result['success'] ? 'Erledigt.' : 'Fehler.'));
        self::logMessage('assistant', $msg, $intent, null, !empty($result['success']) ? 'ok' : 'error', $sid);
        return self::attachSession([
            'success' => !empty($result['success']),
            'type' => !empty($result['success']) ? 'success' : 'error',
            'message' => $msg,
            'links' => $result['links'] ?? [],
            'intent' => $intent,
        ], $sid);
    }

    /** @return array<string,mixed> */
    public static function cancel(string $token, ?int $sessionId = null): array
    {
        $sid = $sessionId ?? self::activeSessionId();
        self::clearPending($sid);
        self::clearDraft($sid);
        return self::attachSession([
            'success' => true,
            'type' => 'message',
            'message' => 'Aktion abgebrochen.',
        ], $sid);
    }

    /** @return array<string,mixed>|null */
    private static function getPending(?int $sessionId = null): ?array
    {
        if ($sessionId && AssistantSessions::tablesReady()) {
            $meta = AssistantSessions::getMeta($sessionId);
            $p = is_array($meta['pending'] ?? null) ? $meta['pending'] : null;
            if (is_array($p)) {
                if ((int) ($p['expires'] ?? 0) < time()) {
                    AssistantSessions::patchMeta($sessionId, ['pending' => null]);
                    return null;
                }
                return $p;
            }
        }
        $p = $_SESSION[self::PENDING_KEY] ?? null;
        if (!is_array($p)) {
            return null;
        }
        if ((int) ($p['expires'] ?? 0) < time()) {
            unset($_SESSION[self::PENDING_KEY]);
            return null;
        }
        return $p;
    }

    /** @param array<string,mixed> $pending */
    private static function setPending(array $pending, ?int $sessionId = null): void
    {
        $_SESSION[self::PENDING_KEY] = $pending;
        if ($sessionId && AssistantSessions::tablesReady()) {
            AssistantSessions::patchMeta($sessionId, ['pending' => $pending]);
        }
    }

    private static function clearPending(?int $sessionId = null): void
    {
        unset($_SESSION[self::PENDING_KEY]);
        if ($sessionId && AssistantSessions::tablesReady()) {
            AssistantSessions::patchMeta($sessionId, ['pending' => null]);
        }
    }

    /** @return array<string,mixed>|null */
    private static function getDraft(?int $sessionId = null): ?array
    {
        if ($sessionId && AssistantSessions::tablesReady()) {
            $meta = AssistantSessions::getMeta($sessionId);
            $d = is_array($meta['draft'] ?? null) ? $meta['draft'] : null;
            if (is_array($d)) {
                if ((int) ($d['expires'] ?? 0) < time()) {
                    AssistantSessions::patchMeta($sessionId, ['draft' => null]);
                    return null;
                }
                return $d;
            }
        }
        $d = $_SESSION[self::DRAFT_KEY] ?? null;
        if (!is_array($d)) {
            return null;
        }
        if ((int) ($d['expires'] ?? 0) < time()) {
            unset($_SESSION[self::DRAFT_KEY]);
            return null;
        }
        return $d;
    }

    /** @param array<string,mixed> $draft */
    private static function setDraft(array $draft, ?int $sessionId = null): void
    {
        $_SESSION[self::DRAFT_KEY] = $draft;
        if ($sessionId && AssistantSessions::tablesReady()) {
            AssistantSessions::patchMeta($sessionId, ['draft' => $draft]);
        }
    }

    private static function clearDraft(?int $sessionId = null): void
    {
        unset($_SESSION[self::DRAFT_KEY]);
        if ($sessionId && AssistantSessions::tablesReady()) {
            AssistantSessions::patchMeta($sessionId, ['draft' => null]);
        }
    }

    private static function activeSessionId(): ?int
    {
        $id = (int) ($_SESSION[self::SESSION_KEY] ?? 0);
        return $id > 0 ? $id : null;
    }

    private static function setActiveSessionId(int $sessionId): void
    {
        $_SESSION[self::SESSION_KEY] = $sessionId;
    }

    /**
     * Vordefinition in Session-Meta legen (ID oder Keyword-Match).
     */
    private static function applyPresetContext(?int $sessionId, string $message, ?int $presetId = null): void
    {
        if (!$sessionId || !AssistantPresets::tablesReady()) {
            return;
        }
        try {
            $resolved = AssistantPresets::resolve($presetId, $message);
            $preset = $resolved['preset'] ?? null;
            if (!$preset || empty($preset['id'])) {
                return;
            }
            $prevId = 0;
            if (AssistantSessions::tablesReady()) {
                $prevMeta = AssistantSessions::getMeta($sessionId);
                $prevId = (int) ($prevMeta['active_preset_id'] ?? 0);
            }
            $patch = [
                'active_preset_id' => (int) $preset['id'],
                'active_preset_name' => (string) ($preset['name'] ?? ''),
                'active_preset_source' => (string) ($resolved['source'] ?? 'id'),
                'active_preset_params' => is_array($preset['params'] ?? null) ? $preset['params'] : [],
            ];
            // Neues Preset → aufgelöste Platzhalter zurücksetzen
            if ($prevId !== (int) $preset['id']) {
                $patch['active_preset_resolved'] = null;
                $patch['active_preset_ph_answers'] = [];
                $patch['active_preset_bindings'] = [];
                $patch['preset_interview'] = null;
            }
            AssistantSessions::patchMeta($sessionId, $patch);
        } catch (Throwable $e) {
            error_log('Assistant applyPresetContext: ' . $e->getMessage());
        }
    }

    /**
     * Platzhalter im aktiven Preset auflösen.
     * Bei fehlenden dynamischen Werten → Clarify/Draft; sonst Resolved in Meta.
     *
     * @return array<string,mixed>|null Clarify-Antwort oder null = weiter im Chat
     */
    private static function gatePresetPlaceholders(?int $sessionId, string $message): ?array
    {
        if (!$sessionId || !AssistantPresets::tablesReady() || !AssistantSessions::tablesReady()) {
            return null;
        }
        try {
            $meta = AssistantSessions::getMeta($sessionId);
            $pid = (int) ($meta['active_preset_id'] ?? 0);
            if ($pid <= 0) {
                return null;
            }
            // Bereits vollständig aufgelöst und gleiches Preset
            if (is_array($meta['active_preset_resolved'] ?? null)
                && !empty($meta['active_preset_resolved']['ok'])
            ) {
                return null;
            }

            $preset = AssistantPresets::get($pid);
            if (!$preset || empty($preset['is_active'])) {
                return null;
            }

            $prompt = (string) ($preset['prompt_text'] ?? '');
            $params = is_array($meta['active_preset_params'] ?? null)
                ? $meta['active_preset_params']
                : (is_array($preset['params'] ?? null) ? $preset['params'] : []);

            // Keine Platzhalter → nichts zu tun
            $tokens = AssistantPresetPlaceholders::extractRawTokens($prompt, $params);
            if ($tokens === []) {
                AssistantSessions::patchMeta($sessionId, [
                    'active_preset_resolved' => [
                        'ok' => true,
                        'prompt' => $prompt,
                        'params' => $params,
                        'bindings' => [],
                        'offer_items' => [],
                    ],
                ]);
                return null;
            }

            $answers = is_array($meta['active_preset_ph_answers'] ?? null)
                ? $meta['active_preset_ph_answers']
                : [];
            $bindings = is_array($meta['active_preset_bindings'] ?? null)
                ? $meta['active_preset_bindings']
                : [];

            $result = AssistantPresetPlaceholders::resolve($prompt, $params, [
                'message' => $message,
                'answers' => $answers,
                'bindings' => $bindings,
            ]);

            if (!empty($result['needs_input'])) {
                $awaiting = (string) ($result['awaiting'] ?? 'preset_ph:input');
                self::setDraft([
                    'intent' => 'preset_placeholders',
                    'slots' => [
                        'preset_id' => $pid,
                        'ph_answers' => $answers,
                        'raw_message' => $message,
                    ],
                    'awaiting' => $awaiting,
                    'expires' => time() + self::PENDING_TTL,
                ], $sessionId);
                AssistantSessions::patchMeta($sessionId, [
                    'active_preset_bindings' => $result['bindings'] ?? $bindings,
                    'active_preset_ph_answers' => $answers,
                    'active_preset_resolved' => null,
                ]);
                $msg = (string) ($result['message'] ?? 'Bitte fehlenden Wert für die Vordefinition angeben.');
                self::logMessage('user', $message, 'preset_placeholders', null, 'ok', $sessionId);
                self::logMessage('assistant', $msg, 'preset_placeholders', null, 'ok', $sessionId);
                return [
                    'success' => true,
                    'type' => 'clarify',
                    'message' => $msg,
                    'intent' => 'preset_placeholders',
                    'awaiting' => $awaiting,
                    'options' => $result['options'] ?? [],
                    'source' => 'preset_placeholders',
                    'mode' => AssistantLlm::isConfigured() ? 'llm' : 'rules',
                ];
            }

            AssistantSessions::patchMeta($sessionId, [
                'active_preset_resolved' => [
                    'ok' => true,
                    'prompt' => (string) ($result['prompt'] ?? $prompt),
                    'params' => is_array($result['params'] ?? null) ? $result['params'] : $params,
                    'bindings' => is_array($result['bindings'] ?? null) ? $result['bindings'] : [],
                    'offer_items' => is_array($result['offer_items'] ?? null) ? $result['offer_items'] : [],
                ],
                'active_preset_bindings' => is_array($result['bindings'] ?? null) ? $result['bindings'] : [],
                'active_preset_params' => is_array($result['params'] ?? null) ? $result['params'] : $params,
            ]);
            return null;
        } catch (Throwable $e) {
            error_log('Assistant gatePresetPlaceholders: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Antwort auf Preset-Platzhalter-Rückfrage speichern und erneut auflösen.
     *
     * @param array<string,mixed> $draft
     * @return array<string,mixed>
     */
    private static function resumePresetPlaceholderDraft(string $message, array $draft, ?int $sessionId): array
    {
        $answer = trim($message);
        $awaiting = (string) ($draft['awaiting'] ?? '');
        $key = str_starts_with($awaiting, 'preset_ph:')
            ? substr($awaiting, strlen('preset_ph:'))
            : $awaiting;
        if ($key === '') {
            $key = 'input:wert';
        }

        $answers = [];
        $bindings = [];
        if ($sessionId && AssistantSessions::tablesReady()) {
            $meta = AssistantSessions::getMeta($sessionId);
            $answers = is_array($meta['active_preset_ph_answers'] ?? null)
                ? $meta['active_preset_ph_answers']
                : [];
            $bindings = is_array($meta['active_preset_bindings'] ?? null)
                ? $meta['active_preset_bindings']
                : [];
            $slots = is_array($draft['slots'] ?? null) ? $draft['slots'] : [];
            if (is_array($slots['ph_answers'] ?? null)) {
                $answers = array_merge($answers, $slots['ph_answers']);
            }
        }
        $answers[$key] = $answer;

        // #ID-Shortcut für Entity-Antworten
        if (preg_match('/^#?(\d+)$/', $answer, $m) && !str_starts_with($key, 'input:')) {
            $answers[$key] = $m[1];
        }

        if ($sessionId && AssistantSessions::tablesReady()) {
            AssistantSessions::patchMeta($sessionId, [
                'active_preset_ph_answers' => $answers,
                'active_preset_bindings' => $bindings,
                'active_preset_resolved' => null,
            ]);
        }
        self::clearDraft($sessionId);

        // Erneut Gate – ggf. nächste Rückfrage oder Chat fortsetzen
        $again = self::gatePresetPlaceholders($sessionId, $answer);
        if ($again !== null) {
            return $again;
        }

        // Alle Platzhalter da → Interview oder Chat fortsetzen (nie den vollen Prompt als User-Text)
        $continueMsg = $answer;
        if ($sessionId && AssistantSessions::tablesReady()) {
            $meta = AssistantSessions::getMeta($sessionId);
            $pid = (int) ($meta['active_preset_id'] ?? 0);
            $preset = $pid > 0 ? AssistantPresets::get($pid) : null;
            if ($preset && AssistantPresets::isInterviewPreset($preset)) {
                $params = is_array($preset['params'] ?? null) ? $preset['params'] : [];
                $continueMsg = trim((string) (($params['start_text'] ?? '') ?: ($preset['name'] ?? 'Interview starten')));
            }
        }

        // Rekursiv in den normalen Flow (ohne erneutes Placeholder-Gate dank resolved.ok)
        return self::chat($continueMsg, [], $sessionId, null);
    }

    /**
     * Serverseitiges Playbook-Interview (z. B. Komplettmontage Sanierung).
     *
     * @return array<string,mixed>|null
     */
    private static function runPresetInterview(string $message, int $sessionId): ?array
    {
        if ($sessionId <= 0 || !AssistantPresets::tablesReady() || !AssistantSessions::tablesReady()) {
            return null;
        }
        $meta = AssistantSessions::getMeta($sessionId);
        $pid = (int) ($meta['active_preset_id'] ?? 0);
        if ($pid <= 0) {
            return null;
        }
        $preset = AssistantPresets::get($pid);
        if (!$preset || empty($preset['is_active'])) {
            return null;
        }
        $state = is_array($meta['preset_interview'] ?? null) ? $meta['preset_interview'] : [];
        $hasState = trim((string) ($state['step'] ?? '')) !== '';
        if (!AssistantPresets::isInterviewPreset($preset) && !$hasState) {
            return null;
        }
        if (!AssistantPresets::isInterviewPreset($preset)) {
            AssistantSessions::patchMeta($sessionId, ['preset_interview' => null]);
            return null;
        }

        $isStartMsg = self::looksLikePresetStart($message, $preset);
        if (!$hasState && !$isStartMsg) {
            return null;
        }

        $bindings = is_array($meta['active_preset_bindings'] ?? null) ? $meta['active_preset_bindings'] : [];
        $resolved = is_array($meta['active_preset_resolved'] ?? null) ? $meta['active_preset_resolved'] : [];
        if (is_array($resolved['bindings'] ?? null)) {
            $bindings = array_merge($bindings, $resolved['bindings']);
        }

        $isStart = !$hasState || $isStartMsg;
        $result = AssistantPresetInterview::handle($message, $sessionId, $preset, $bindings, $isStart);

        if (!empty($result['_interview_cancel'])) {
            unset($result['_interview_cancel']);
            self::clearDraft($sessionId);
            $msg = (string) ($result['message'] ?? 'Interview abgebrochen.');
            self::logMessage('user', $message, 'preset_interview', null, 'ok', $sessionId);
            self::logMessage('assistant', $msg, 'preset_interview', null, 'ok', $sessionId);
            return $result;
        }

        if (!empty($result['_interview_done'])) {
            unset($result['_interview_done']);
            self::clearDraft($sessionId);
            return self::finalizePrepared($result, [
                'intent' => (string) ($result['intent'] ?? 'create_offer'),
                'slots' => is_array($result['slots'] ?? null) ? $result['slots'] : [],
                'source' => 'preset_interview',
                'raw_message' => $message,
            ], $message, $sessionId);
        }

        self::setDraft([
            'intent' => 'preset_interview',
            'slots' => [],
            'awaiting' => 'interview',
            'expires' => time() + 3600,
        ], $sessionId);

        $msg = (string) ($result['message'] ?? '');
        self::logMessage('user', $message, 'preset_interview', null, 'ok', $sessionId);
        self::logMessage('assistant', $msg, 'preset_interview', null, 'ok', $sessionId);
        return $result;
    }

    /** @param array<string,mixed> $preset */
    private static function looksLikePresetStart(string $message, array $preset): bool
    {
        $m = trim($message);
        if ($m === '') {
            return true;
        }
        if (str_contains($m, 'search_erp') || str_contains($m, 'Stufe 1') || str_contains($m, '{{artikel')
            || str_contains($m, 'propose_create_offer')) {
            return true;
        }
        $name = trim((string) ($preset['name'] ?? ''));
        $params = is_array($preset['params'] ?? null) ? $preset['params'] : [];
        $start = trim((string) (($params['start_text'] ?? '') ?: $name));
        if ($name !== '' && mb_strtolower($m, 'UTF-8') === mb_strtolower($name, 'UTF-8')) {
            return true;
        }
        if ($start !== '' && mb_strtolower($m, 'UTF-8') === mb_strtolower($start, 'UTF-8')) {
            return true;
        }
        return false;
    }

    /** Aktives Preset aus Session-Meta als Prompt-Block. */
    private static function activePresetPromptBlock(?int $sessionId): string
    {
        if (!$sessionId || !AssistantPresets::tablesReady() || !AssistantSessions::tablesReady()) {
            return '';
        }
        $meta = AssistantSessions::getMeta($sessionId);
        $pid = (int) ($meta['active_preset_id'] ?? 0);
        if ($pid <= 0) {
            return '';
        }
        $preset = AssistantPresets::get($pid);
        if (!$preset || empty($preset['is_active'])) {
            return '';
        }
        if (is_array($meta['active_preset_params'] ?? null) && $meta['active_preset_params'] !== []) {
            $preset['params'] = $meta['active_preset_params'];
        }
        $resolved = is_array($meta['active_preset_resolved'] ?? null) ? $meta['active_preset_resolved'] : null;
        return AssistantPresets::promptBlock($preset, $resolved);
    }

    /**
     * Session-Meta + Capability-Mode anhängen.
     * mode/chat_mode = ob KI konfiguriert ist (Header-Badge), nicht der letzte Parser-Pfad.
     * source bleibt Antwort-Pfad (rules / llm / llm_tools / …) für Nachrichten-Badges.
     *
     * @param array<string,mixed> $out
     * @return array<string,mixed>
     */
    private static function attachSession(array $out, ?int $sessionId): array
    {
        $llm = AssistantLlm::isConfigured();
        $out['llm_configured'] = $llm;
        $out['chat_mode'] = $llm ? 'llm' : 'rules';
        $out['mode'] = $llm ? 'llm' : 'rules';
        if ($sessionId) {
            $out['session_id'] = $sessionId;
            $sess = AssistantSessions::getOwned($sessionId);
            if ($sess) {
                $out['session_title'] = (string) ($sess['title'] ?? '');
            }
            try {
                $meta = AssistantSessions::getMeta($sessionId);
                $pid = (int) ($meta['active_preset_id'] ?? 0);
                if ($pid > 0) {
                    $out['active_preset_id'] = $pid;
                    $out['active_preset_name'] = (string) ($meta['active_preset_name'] ?? '');
                }
            } catch (Throwable $e) {
                // ignore
            }
        }
        return $out;
    }

    private static function logMessage(
        string $role,
        string $content,
        string $intent = '',
        ?string $token = null,
        string $status = 'ok',
        ?int $sessionId = null
    ): void {
        if (!function_exists('db') || !db()->tableExists('assistant_messages')) {
            return;
        }
        try {
            $uid = (int) ($_SESSION['user_id'] ?? 0) ?: null;
            $sid = $sessionId ?? self::activeSessionId();
            if ($sid && AssistantSessions::tablesReady()) {
                AssistantSessions::addMessage($sid, $role, $content, [
                    'intent' => $intent,
                ], $intent, $token, $status);
            } else {
                $data = [
                    'user_id' => $uid,
                    'role' => in_array($role, ['user', 'assistant', 'system'], true) ? $role : 'assistant',
                    'content' => mb_substr($content, 0, 8000),
                    'intent' => $intent !== '' ? mb_substr($intent, 0, 64) : null,
                    'confirm_token' => $token,
                    'status' => mb_substr($status, 0, 32),
                    'created_at' => date('Y-m-d H:i:s'),
                ];
                if (db()->columnExists('assistant_messages', 'session_id') && $sid) {
                    $data['session_id'] = $sid;
                }
                db()->insert('assistant_messages', $data);
            }
            if ($uid && !$sid) {
                db()->query(
                    'DELETE FROM assistant_messages WHERE user_id = ? AND (session_id IS NULL OR session_id = 0) AND id NOT IN (
                        SELECT id FROM (
                            SELECT id FROM assistant_messages WHERE user_id = ? ORDER BY id DESC LIMIT 200
                        ) t
                    )',
                    [$uid, $uid]
                );
            }
        } catch (Throwable $e) {
            error_log('Assistant log: ' . $e->getMessage());
        }
    }
}
