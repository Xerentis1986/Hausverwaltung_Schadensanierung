<?php
/**
 * ERP-Assistent – Intent-Parsing (LLM + regelbasierter Fallback)
 */
declare(strict_types=1);

require_once __DIR__ . '/assistant_settings.class.php';

class AssistantParser
{
    /** @var list<string> */
    public const INTENTS = [
        'create_offer',
        'create_order',
        'create_invoice',
        'create_customer',
        'create_appointment',
        'create_task',
        'search',
        'analytics',
        'help',
        'unknown',
    ];

    /**
     * @param list<array{role:string,content:string}> $history
     * @return array{intent:string,slots:array<string,mixed>,confidence:float,source:string,clarification:?string,raw_message:string}
     */
    public static function parse(string $message, array $history = []): array
    {
        $message = trim($message);
        $fallback = self::parseRules($message);

        if (AssistantSettings::hasLlm()) {
            $llm = self::parseWithLlm($message, $history);
            if ($llm !== null) {
                $llm['raw_message'] = $message;
                if (($llm['intent'] ?? 'unknown') === 'unknown' && ($fallback['intent'] ?? 'unknown') !== 'unknown') {
                    $fallback['source'] = 'rules_after_llm';
                    return $fallback;
                }
                return $llm;
            }
        }

        return $fallback;
    }

    /**
     * @return array{intent:string,slots:array<string,mixed>,confidence:float,source:string,clarification:?string,raw_message:string}
     */
    public static function parseRules(string $message): array
    {
        $text = trim($message);
        $lower = mb_strtolower($text, 'UTF-8');
        $slots = [];
        $clarification = null;
        $intent = 'unknown';
        $confidence = 0.4;

        if (preg_match('/\b(hilfe|was kannst du|funktionen|befehle|help)\b/u', $lower)) {
            return self::result('help', [], 0.95, 'rules', null, $text);
        }

        // Erklär-/Konzeptfragen (z. B. Angebot vs. Auftrag) → unknown → LLM-Chat
        if (self::looksLikeGeneralQuestion($lower)) {
            return self::result('unknown', [], 0.15, 'rules', null, $text);
        }

        // Auswertungen (auch ohne LLM)
        if (preg_match('/\b(umsatz|auswertung(?:en)?|statistik|offene\s+posten|offene\s+rechnungen|unterbestand|niedrige?\s+best[aä]nde|lagerbestand|projektstatus|projekte?\s+status)\b/u', $lower)
            && !preg_match('/\b(erstell|anleg|mach|schreib)\b/u', $lower)
        ) {
            $intent = 'analytics';
            $confidence = 0.85;
            if (preg_match('/\b(offene\s+posten|offene\s+rechnungen|offen)\b/u', $lower)) {
                $slots['metric'] = 'open_invoices';
            } elseif (preg_match('/\b(unterbestand|niedrige?\s+best|lagerbestand|bestand)\b/u', $lower)) {
                $slots['metric'] = 'low_stock';
            } elseif (preg_match('/\b(projektstatus|projekte?\s+status|offene\s+projekte)\b/u', $lower)) {
                $slots['metric'] = 'projects';
            } else {
                $slots['metric'] = 'revenue';
            }
            if (preg_match('/\b(\d+)\s*(tage|tag|days?)\b/u', $lower, $dm)) {
                $slots['days'] = (int) $dm[1];
            } elseif (preg_match('/\b(letzte[rn]?\s+)?(monat|30\s*tage)\b/u', $lower)) {
                $slots['days'] = 30;
            } elseif (preg_match('/\b(jahr|365|12\s*monate)\b/u', $lower)) {
                $slots['days'] = 365;
            } else {
                $slots['days'] = 30;
            }
            return self::result($intent, $slots, $confidence, 'rules', null, $text);
        }

        // „zeig mir den Unterschied …“ ist keine ERP-Suche
        if (preg_match('/\b(suche|finde|zeig(?:e|t)?|list(?:e)?)\b/u', $lower)
            && !preg_match('/\b(unterschied|erklär\w*|erklaer\w*|bedeutet|warum|wieso|wie\s+funktioniert)\b/u', $lower)
        ) {
            $intent = 'search';
            $confidence = 0.7;
            if (preg_match('/\b(kunde|kunden|firma)\b/u', $lower)) {
                $slots['search_type'] = 'customer';
            } elseif (preg_match('/\b(artikel|produkt)\b/u', $lower)) {
                $slots['search_type'] = 'article';
            } elseif (preg_match('/\b(projekt)\b/u', $lower)) {
                $slots['search_type'] = 'project';
            } elseif (preg_match('/\b(angebot)\b/u', $lower)) {
                $slots['search_type'] = 'offer';
            } elseif (preg_match('/\b(auftrag|order)\b/u', $lower)) {
                $slots['search_type'] = 'order';
            } elseif (preg_match('/\b(rechnung)\b/u', $lower)) {
                $slots['search_type'] = 'invoice';
            } else {
                $slots['search_type'] = 'all';
            }
            $q = self::extractAfterKeywords($text, ['suche', 'finde', 'zeige', 'zeig', 'liste']);
            $q = preg_replace('/\b(kunde|kunden|firma|artikel|produkt|projekt|angebot|auftrag|order|rechnung|nach|für|alle)\b/ui', '', (string) $q);
            $slots['search_query'] = trim((string) $q, " \t\n\r\0\x0B.,:;\"'");
            if ($slots['search_query'] === '') {
                $clarification = 'Wonach soll ich suchen? (Kunde, Artikel, Projekt, Angebot, Auftrag, Rechnung …)';
            }
            return self::result($intent, $slots, $confidence, 'rules', $clarification, $text);
        }

        if (preg_match('/\b(neuen?\s+kunden|kunde\s+(anlegen|erstellen)|kunden\s+(anlegen|erstellen)|lege\s+.*kunde)/u', $lower)) {
            $intent = 'create_customer';
            $confidence = 0.75;
            $slots = array_merge($slots, self::extractCustomerCreateSlots($text));
            if (empty($slots['company_name']) && empty($slots['last_name']) && empty($slots['first_name'])) {
                $clarification = 'Wie heißt der neue Kunde? (Firmenname oder Vor- und Nachname)';
            }
            return self::result($intent, $slots, $confidence, 'rules', $clarification, $text);
        }

        if (preg_match('/\b(termin|appointment|besprechung)\b/u', $lower)
            && preg_match('/\b(erstell|anleg|mach|plan|vereinbar)/u', $lower)
        ) {
            $intent = 'create_appointment';
            $confidence = 0.7;
            $slots['customer'] = self::extractCustomerName($text);
            $slots['title'] = self::extractQuotedOrTitle($text, 'Termin');
            $slots['starts_at'] = self::extractDateTime($text);
            $slots['location'] = self::extractLocation($text);
            if (empty($slots['starts_at'])) {
                $clarification = 'Wann soll der Termin stattfinden? (z. B. morgen 10:00 oder 15.08.2026 14:30)';
            }
            return self::result($intent, $slots, $confidence, 'rules', $clarification, $text);
        }

        if (preg_match('/\b(aufgabe|lead|todo|to-do)\b/u', $lower)
            && preg_match('/\b(erstell|anleg|mach)/u', $lower)
        ) {
            $intent = 'create_task';
            $confidence = 0.7;
            $slots['customer'] = self::extractCustomerName($text);
            $slots['title'] = self::extractQuotedOrTitle($text, 'Aufgabe');
            if (empty($slots['title']) || $slots['title'] === 'Aufgabe') {
                $clarification = 'Welchen Titel soll die Aufgabe haben?';
            }
            return self::result($intent, $slots, $confidence, 'rules', $clarification, $text);
        }

        if (preg_match('/\b(rechnung|faktura)\b/u', $lower)
            && preg_match('/\b(erstell|anleg|mach|schreib)/u', $lower)
        ) {
            $intent = 'create_invoice';
            $confidence = 0.8;
            $slots['customer'] = self::extractCustomerName($text);
            $slots['project'] = self::extractProjectName($text);
            $slots['title'] = self::extractQuotedOrTitle($text, '');
            $slots['items'] = self::extractItems($text);
            if (empty($slots['customer']) && empty($slots['project'])) {
                $clarification = 'Für welchen Kunden oder welches Projekt soll die Rechnung erstellt werden?';
            }
            return self::result($intent, $slots, $confidence, 'rules', $clarification, $text);
        }

        if (preg_match('/\b(auftrag|order)\b/u', $lower)
            && preg_match('/\b(erstell|anleg|mach|schreib)/u', $lower)
            && !preg_match('/\b(angebot|offerte)\b/u', $lower)
        ) {
            $intent = 'create_order';
            $confidence = 0.85;
            $slots['customer'] = self::extractCustomerName($text);
            $slots['project'] = self::extractProjectName($text);
            $slots['title'] = self::extractQuotedOrTitle($text, '');
            $slots['items'] = self::extractItems($text);
            if (empty($slots['customer'])) {
                $clarification = 'Für welchen Kunden soll der Auftrag erstellt werden?';
            } elseif (empty($slots['items'])) {
                $clarification = 'Welche Artikel oder Positionen sollen auf den Auftrag? (Name/Nummer und Menge)';
            }
            return self::result($intent, $slots, $confidence, 'rules', $clarification, $text);
        }

        if (preg_match('/\b(angebot|offerte|kostenvoranschlag)\b/u', $lower)
            && preg_match('/\b(erstell|anleg|mach|schreib)/u', $lower)
        ) {
            $intent = 'create_offer';
            $confidence = 0.85;
            $slots['customer'] = self::extractCustomerName($text);
            $slots['project'] = self::extractProjectName($text);
            $slots['title'] = self::extractQuotedOrTitle($text, '');
            if ($slots['title'] === '') {
                $slots['title'] = self::extractOfferTitle($text);
            }
            $slots['items'] = self::extractItems($text);
            if (empty($slots['customer'])) {
                $clarification = 'Für welchen Kunden soll das Angebot erstellt werden?';
            } elseif (empty($slots['items'])) {
                $clarification = 'Welche Artikel oder Positionen sollen auf das Angebot? (Name/Nummer und Menge)';
            }
            return self::result($intent, $slots, $confidence, 'rules', $clarification, $text);
        }

        return self::result('unknown', $slots, 0.2, 'rules', null, $text);
    }

    /** Konzept-/Erklärfragen → nicht als ERP-Befehl parsen. */
    public static function looksLikeGeneralQuestion(string $lower): bool
    {
        if (preg_match('/\b(erstell|anleg|mach|schreib|suche|finde|lege\s+.*kunde)\b/u', $lower)) {
            return false;
        }
        return (bool) preg_match(
            '/\b(erklär\w*|erklaer\w*|unterschied|was\s+ist|was\s+bedeutet|warum|wieso|wie\s+funktioniert|wofür|wozu|definition|bedeutung|vergleiche?)\b/u',
            $lower
        );
    }

    /**
     * @param list<array{role:string,content:string}> $history
     * @return array{intent:string,slots:array<string,mixed>,confidence:float,source:string,clarification:?string}|null
     */
    private static function parseWithLlm(string $message, array $history): ?array
    {
        $system = <<<'PROMPT'
Du bist der Intent-Parser für MasterDesk Pro (deutsches ERP/CRM).
Antworte NUR mit gültigem JSON (kein Markdown), Schema:
{
  "intent": "create_offer|create_order|create_invoice|create_customer|create_appointment|create_task|search|analytics|help|unknown",
  "slots": {
    "customer": "Kundenname oder Firma oder null",
    "project": "Projektname/-nummer oder null",
    "title": "Beleg-/Aufgaben-/Termintitel oder null",
    "items": [{"query":"Artikelname oder -nummer","quantity":1,"unit_price":null}],
    "company_name": null,
    "first_name": null,
    "last_name": null,
    "email": null,
    "phone": null,
    "starts_at": "ISO-ähnlich YYYY-MM-DD HH:MM oder deutsch oder null",
    "location": null,
    "search_query": null,
    "search_type": "customer|article|project|offer|order|invoice|all|null",
    "metric": "revenue|open_invoices|low_stock|projects|null",
    "days": 30,
    "notes": null
  },
  "clarification": "Rückfrage auf Deutsch wenn Angaben fehlen, sonst null",
  "confidence": 0.0
}
Regeln:
- Nur Intents aus der Liste.
- Mengen aus Formulierungen wie "2x Filter" oder "3 rollen" → quantity.
- "Angebot für Max Mustermann für Poolfolie, Pumpe" → customer="Max Mustermann", items getrennt (nicht den Artikelrest in customer).
- Wenn der User Hilfe fragt → help.
- Umsatz/Auswertung/offene Posten/Bestände/Projektstatus → analytics mit passender metric.
- Auftrag anlegen → create_order (nicht create_offer).
- Suche ohne Entitätstyp → search_type=all.
- Erklärungen/Unterschiede/Definitionen (z. B. „Unterschied Angebot und Auftrag“) → intent=unknown (kein create_*/search).
- Allgemeine Wissensfragen ohne ERP-Aktion → unknown.
- Wenn die letzte Assistenten-Nachricht nach einem Kunden/Namen gefragt hat und der User nur einen Namen/Firma antwortet: intent der offenen Aktion beibehalten und slots.customer setzen (nicht unknown).
- Wenn unklar → unknown oder clarification setzen.
PROMPT;

        $messages = [['role' => 'system', 'content' => $system]];
        foreach (array_slice($history, -6) as $h) {
            $role = ($h['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = trim((string) ($h['content'] ?? ''));
            if ($content !== '') {
                $messages[] = ['role' => $role, 'content' => $content];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        $payload = [
            'model' => AssistantSettings::getModel(),
            'temperature' => 0.1,
            'messages' => $messages,
            'response_format' => ['type' => 'json_object'],
        ];
        if (!AssistantSettings::supportsJsonResponseFormat()) {
            unset($payload['response_format']);
        }

        $url = AssistantSettings::getBaseUrl() . '/chat/completions';
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => AssistantSettings::buildAuthHeaders(),
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => AssistantSettings::llmTimeoutSeconds(),
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($errno !== 0 || $code < 200 || $code >= 300 || !is_string($body) || $body === '') {
            error_log('Assistant LLM Fehler: HTTP ' . $code . ' errno=' . $errno);
            return null;
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            return null;
        }
        $content = (string) ($decoded['choices'][0]['message']['content'] ?? '');
        $content = trim($content);
        if ($content === '') {
            return null;
        }
        // Falls Modell Markdown-Fences liefert
        if (preg_match('/\{.*\}/s', $content, $m)) {
            $content = $m[0];
        }
        $data = json_decode($content, true);
        if (!is_array($data)) {
            return null;
        }

        $intent = (string) ($data['intent'] ?? 'unknown');
        if (!in_array($intent, self::INTENTS, true)) {
            $intent = 'unknown';
        }
        $slots = is_array($data['slots'] ?? null) ? $data['slots'] : [];
        // LLM kann Kundennamen mit Artikelrest füllen – wie Rule-Parser bereinigen
        if (!empty($slots['customer']) && is_string($slots['customer'])) {
            $slots['customer'] = self::sanitizeCustomerName((string) $slots['customer']);
            if ($slots['customer'] === '') {
                unset($slots['customer']);
            }
        }
        if (empty($slots['items']) || !is_array($slots['items'])) {
            $items = self::extractItems($message);
            if ($items !== []) {
                $slots['items'] = $items;
            }
        }
        $clarification = isset($data['clarification']) && is_string($data['clarification']) && trim($data['clarification']) !== ''
            ? trim($data['clarification'])
            : null;
        $confidence = isset($data['confidence']) ? (float) $data['confidence'] : 0.75;

        return [
            'intent' => $intent,
            'slots' => $slots,
            'confidence' => $confidence,
            'source' => 'llm',
            'clarification' => $clarification,
        ];
    }

    /**
     * @param array<string,mixed> $slots
     * @return array{intent:string,slots:array<string,mixed>,confidence:float,source:string,clarification:?string,raw_message:string}
     */
    private static function result(
        string $intent,
        array $slots,
        float $confidence,
        string $source,
        ?string $clarification,
        string $raw
    ): array {
        return [
            'intent' => $intent,
            'slots' => $slots,
            'confidence' => $confidence,
            'source' => $source,
            'clarification' => $clarification,
            'raw_message' => $raw,
        ];
    }

    private static function extractCustomerName(string $text): ?string
    {
        // Nach „für …“ den Rest nehmen und an Stop-Grenzen (2. für, mit, Mengen, Komma) schneiden.
        $patterns = [
            '/\bfür\s+(?:den\s+|die\s+|das\s+|dem\s+)?(?:herrn?\s+|frau\s+|hr\.?\s+|fr\.?\s+)?(?:kunden?\s+|firma\s+)?[„"]?(.+)/ui',
            '/\bkunden?\s+[„"]?(.+)/ui',
            '/\bfirma\s+[„"]?(.+)/ui',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $name = self::sanitizeCustomerName(trim($m[1], " \t\n\r\0\x0B.,:;\"'„“"));
                if ($name !== '' && mb_strlen($name) >= 2) {
                    return $name;
                }
            }
        }
        return null;
    }

    /**
     * Kundennamen von nachfolgenden Artikel-/Mengen-Phrasen trennen.
     * z. B. „asmir cemal für poolfolie beige 3 rollen“ → „asmir cemal“
     */
    public static function sanitizeCustomerName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '';
        }

        // Harte Grenzen: 2. „für“, „mit/über/sowie“, Komma, Artikel-/Positions-Marker, Mengenangaben
        $unit = '(?:x|×|stk|stück|st\.?|rollen?|rolle|meter|mtr?\.?|m²|qm|stunden?|std\.?|liter|l|kg|pakete?|packen?|sets?)';
        if (preg_match(
            '/^(.*?)(?:\s+für\s+|\s+mit\s+|\s+über\s+|\s+sowie\s+|\s+plus\s+|,\s*|\s+(?:artikel|positionen?)\b|\s+(?:\d+(?:[.,]\d+)?)\s*' . $unit . '\b|\s+' . $unit . '\s+\d+)/ui',
            $name,
            $m
        )) {
            $cut = trim($m[1]);
            if ($cut !== '') {
                $name = $cut;
            }
        }

        // Trailing Stop-Wörter entfernen
        $name = preg_replace('/\s+(ein|eine|mit|für|über|angebot|rechnung|auftrag)\s*$/ui', '', $name) ?? $name;
        $name = self::stripCustomerHonorifics(trim($name));

        // Wenn noch Produktreste (mehr als 3 Tokens ohne Firmen-Suffix): Vor- + Nachname behalten
        $tokens = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($tokens) > 3) {
            $joined = mb_strtolower(implode(' ', $tokens), 'UTF-8');
            $companyHint = (bool) preg_match('/\b(gmbh|ag|kg|og|e\.?\s*u\.?|ltd|inc|gbr|ug|co\.?|firma)\b/u', $joined);
            if (!$companyHint) {
                $name = trim($tokens[0] . ' ' . $tokens[1]);
            }
        }

        return trim($name, " \t\n\r\0\x0B.,:;\"'„“");
    }

    /** Anreden/Artikel aus Kundenangaben entfernen. */
    public static function stripCustomerHonorifics(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/^(den|die|das|der|dem|einen?|eine)\s+/ui', '', $name) ?? $name;
        $name = preg_replace('/^(herrn?|frau|hr\.?|fr\.?|firma|kunden?)\s+/ui', '', trim($name)) ?? $name;
        return trim($name, " \t\n\r\0\x0B.,:;\"'„“");
    }

    /**
     * Freitext-Antwort als Artikelliste (z. B. „2x Filter, Pumpe“).
     *
     * @return list<array{query:string,quantity:float,unit_price:?float}>
     */
    public static function parseItemList(string $text): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        $items = self::extractItems($text);
        if ($items !== []) {
            return $items;
        }
        // Reine Artikelliste ohne „mit/für“-Marker
        return self::parseItemChunk($text);
    }

    /**
     * Antwort auf „Wie heißt der neue Kunde?“ in create_customer-Slots mappen.
     *
     * @return array<string,mixed>
     */
    public static function parseCustomerNameReply(string $text): array
    {
        $text = trim($text);
        $slots = [];
        if ($text === '') {
            return $slots;
        }
        $name = self::stripCustomerHonorifics($text);
        if (strpos($name, ' ') !== false) {
            $parts = preg_split('/\s+/u', $name) ?: [];
            if (count($parts) >= 2) {
                $slots['first_name'] = $parts[0];
                $slots['last_name'] = $parts[count($parts) - 1];
                return $slots;
            }
        }
        $slots['company_name'] = $name;
        $slots['customer'] = $name;
        return $slots;
    }

    private static function extractProjectName(string $text): ?string
    {
        if (preg_match('/\bprojekt\s+[„"]?([^„"\n,]+?)[“"]?(?:\s+ein|\s+eine|\s+mit|,|$)/ui', $text, $m)) {
            $name = trim($m[1], " \t\n\r\0\x0B.,:;\"'");
            if ($name !== '') {
                return $name;
            }
        }
        return null;
    }

    private static function extractOfferTitle(string $text): string
    {
        // „Angebot für <Kunde> …“ ist kein Titel – nur „über/zu“
        if (preg_match('/\bangebot\s+(?:über|zu)\s+(.+)$/ui', $text, $m)) {
            $t = trim($m[1]);
            $t = self::sanitizeCustomerName($t); // gleiche Stop-Grenzen (mit, Mengen, …)
            $t = preg_replace('/\b(kunden?|firma)\s+.+$/ui', '', $t);
            $t = trim((string) $t, " \t\n\r\0\x0B.,:;\"'");
            if ($t !== '' && mb_strlen($t) >= 3) {
                return $t;
            }
        }
        return '';
    }

    private static function extractQuotedOrTitle(string $text, string $default): string
    {
        if (preg_match('/[„"]([^„"]+)[“"]/u', $text, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/\btitel\s*[:=]\s*(.+)$/ui', $text, $m)) {
            return trim($m[1]);
        }
        return $default;
    }

    /**
     * @return list<array{query:string,quantity:float,unit_price:?float}>
     */
    private static function extractItems(string $text): array
    {
        $chunk = self::extractItemsChunk($text);
        if ($chunk === '') {
            return [];
        }
        return self::parseItemChunk($chunk);
    }

    /**
     * Artikelfhrase aus Gesamttext (nach 2. „für“, nach „mit/artikel“, oder Rest nach Kundenname).
     */
    private static function extractItemsChunk(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        // 1) „für <Kunde> für <Artikel…>“
        if (preg_match('/\bfür\s+(?:den\s+|die\s+|das\s+|dem\s+)?(?:herrn?\s+|frau\s+|hr\.?\s+|fr\.?\s+)?(?:kunden?\s+|firma\s+)?[„"]?.+?[“"]?\s+für\s+(.+)$/ui', $text, $m)) {
            return trim($m[1], " \t\n\r\0\x0B.;:\"'");
        }

        // 2) Explizit „artikel:/positionen:“
        if (preg_match('/\b(?:artikel|positionen?)\s*[:=]\s*(.+)$/ui', $text, $m)) {
            return trim($m[1]);
        }

        // 3) „mit <Positionen>“ – aber nicht das „mit“ mitten in einer Artikelkette nach 2. für
        if (preg_match('/\bmit\s+(\d+\s*[x×].+)$/ui', $text, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/\bmit\s+(.+)$/ui', $text, $m)) {
            $afterMit = trim($m[1]);
            // Wenn vor „mit“ schon ein Kunden-„für“ steht: Rest = Positionen
            if (preg_match('/\bfür\s+/ui', $text) && !preg_match('/\bfür\s+.+\bfür\s+/ui', $text)) {
                return $afterMit;
            }
        }

        // 4) Nach erstem „für <Kunde>“ den Rest hinter dem bereinigten Namen
        if (preg_match('/\bfür\s+(?:den\s+|die\s+|das\s+|dem\s+)?(?:herrn?\s+|frau\s+|hr\.?\s+|fr\.?\s+)?(?:kunden?\s+|firma\s+)?[„"]?(.+)$/ui', $text, $m)) {
            $rest = trim($m[1], " \t\n\r\0\x0B.;:\"'");
            $customer = self::sanitizeCustomerName($rest);
            if ($customer !== '' && mb_strlen($rest) > mb_strlen($customer)) {
                $after = trim(mb_substr($rest, mb_strlen($customer)));
                $after = preg_replace('/^(für|mit|sowie|plus|,)\s+/ui', '', $after) ?? $after;
                $after = trim($after, " \t\n\r\0\x0B.,:;\"'");
                if ($after !== '' && mb_strlen($after) >= 2) {
                    return $after;
                }
            }
        }

        return '';
    }

    /**
     * @return list<array{query:string,quantity:float,unit_price:?float}>
     */
    private static function parseItemChunk(string $chunk): array
    {
        $chunk = trim($chunk);
        if ($chunk === '') {
            return [];
        }
        $items = [];
        $parts = preg_split('/\s*(?:,|;|\bund\b)\s*/ui', $chunk) ?: [];
        $unit = '(?:stk|stück|st\.?|x|rollen?|rolle|meter|mtr?\.?|m²|qm|stunden?|std\.?|liter|l|kg|pakete?|packen?|sets?)';

        foreach ($parts as $part) {
            $part = trim($part);
            $part = preg_replace('/^(sowie|plus|auch)\s+/ui', '', $part) ?? $part;
            $part = trim((string) $part);
            if ($part === '') {
                continue;
            }
            $qty = 1.0;
            $price = null;
            if (preg_match('/^(\d+(?:[.,]\d+)?)\s*[x×]\s*(.+)$/ui', $part, $qm)) {
                $qty = (float) str_replace(',', '.', $qm[1]);
                $part = trim($qm[2]);
            } elseif (preg_match('/^(.+?)\s+(\d+(?:[.,]\d+)?)\s*' . $unit . '$/ui', $part, $qm)) {
                $part = trim($qm[1]);
                $qty = (float) str_replace(',', '.', $qm[2]);
            } elseif (preg_match('/^(\d+(?:[.,]\d+)?)\s*' . $unit . '\s+(.+)$/ui', $part, $qm)) {
                $qty = (float) str_replace(',', '.', $qm[1]);
                $part = trim($qm[2]);
            }
            if (preg_match('/^(.*?)\s+(?:à|je|zu)\s+(\d+(?:[.,]\d+)?)\s*€?/ui', $part, $pm)) {
                $part = trim($pm[1]);
                $price = (float) str_replace(',', '.', $pm[2]);
            }
            // „pooltechnik mit salzwasseranlage“ als eine Position belassen
            $part = trim($part, " \t\n\r\0\x0B.,:;\"'");
            if ($part !== '' && mb_strlen($part) >= 2) {
                $items[] = ['query' => $part, 'quantity' => $qty, 'unit_price' => $price];
            }
        }
        return $items;
    }

    /**
     * @return array<string,mixed>
     */
    private static function extractCustomerCreateSlots(string $text): array
    {
        $slots = [];
        if (preg_match('/\bfirma\s+[„"]?([^„"\n,]+?)[“"]?(?:,|$|\s+mit|\s+e-?mail)/ui', $text, $m)) {
            $slots['company_name'] = trim($m[1]);
        }
        if (preg_match('/\b(?:namens?|heißt)\s+([A-ZÄÖÜ][\wÄÖÜäöüß\-]+)\s+([A-ZÄÖÜ][\wÄÖÜäöüß\-]+)/u', $text, $m)) {
            $slots['first_name'] = $m[1];
            $slots['last_name'] = $m[2];
        }
        if (preg_match('/[\w.\-+]+@[\w.\-]+\.\w+/u', $text, $m)) {
            $slots['email'] = $m[0];
        }
        if (preg_match('/\b(?:tel|telefon|phone)\s*[:=]?\s*([\d\s\/\+\-\(\)]{6,})/ui', $text, $m)) {
            $slots['phone'] = trim($m[1]);
        }
        if (empty($slots['company_name']) && empty($slots['last_name'])) {
            if (preg_match('/\bkunden?\s+(?:anlegen|erstellen)\s*[:=]?\s*(.+)$/ui', $text, $m)) {
                $name = trim($m[1], " \t\n\r\0\x0B.,:;\"'");
                $name = preg_replace('/\s+e-?mail.+$/ui', '', $name);
                if (strpos($name, ' ') !== false) {
                    $parts = preg_split('/\s+/', $name) ?: [];
                    if (count($parts) >= 2) {
                        $slots['first_name'] = $parts[0];
                        $slots['last_name'] = $parts[count($parts) - 1];
                    } else {
                        $slots['company_name'] = $name;
                    }
                } else {
                    $slots['company_name'] = $name;
                }
            }
        }
        return $slots;
    }

    private static function extractDateTime(string $text): ?string
    {
        if (preg_match('/\b(\d{1,2})\.(\d{1,2})\.(\d{2,4})(?:\s+(\d{1,2})[:\.](\d{2}))?/u', $text, $m)) {
            $y = (int) $m[3];
            if ($y < 100) {
                $y += 2000;
            }
            $h = isset($m[4]) ? (int) $m[4] : 9;
            $i = isset($m[5]) ? (int) $m[5] : 0;
            return sprintf('%04d-%02d-%02d %02d:%02d:00', $y, (int) $m[2], (int) $m[1], $h, $i);
        }
        if (preg_match('/\bmorgen(?:\s+um)?\s+(\d{1,2})[:\.](\d{2})\b/ui', $text, $m)) {
            $ts = strtotime('tomorrow');
            return date('Y-m-d', $ts ?: time()) . sprintf(' %02d:%02d:00', (int) $m[1], (int) $m[2]);
        }
        if (preg_match('/\bmorgen\b/ui', $text)) {
            $ts = strtotime('tomorrow 09:00');
            return date('Y-m-d H:i:s', $ts ?: time());
        }
        if (preg_match('/\bheute(?:\s+um)?\s+(\d{1,2})[:\.](\d{2})\b/ui', $text, $m)) {
            return date('Y-m-d') . sprintf(' %02d:%02d:00', (int) $m[1], (int) $m[2]);
        }
        return null;
    }

    private static function extractLocation(string $text): ?string
    {
        if (preg_match('/\b(?:in|am|ort|location)\s+[„"]?([^„"\n,]+?)[“"]?(?:,|$)/ui', $text, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    /**
     * @param list<string> $keywords
     */
    private static function extractAfterKeywords(string $text, array $keywords): string
    {
        $lower = mb_strtolower($text, 'UTF-8');
        foreach ($keywords as $kw) {
            $pos = mb_strpos($lower, mb_strtolower($kw, 'UTF-8'));
            if ($pos !== false) {
                return trim(mb_substr($text, $pos + mb_strlen($kw)));
            }
        }
        return $text;
    }
}
