<?php
/**
 * Patch: Snapshot-Dateien für alle Belege erzeugen/aktualisieren.
 *
 * Belegtypen:
 * - offer
 * - order
 * - invoice
 * - reminder
 * - credit_note
 * - purchase_order
 *
 * Hinweis:
 * Der Patch ruft den bestehenden PDF-Endpunkt auf, damit exakt dieselbe
 * PDF-Generierung wie im normalen System verwendet wird.
 *
 * Nutzung (Web, empfohlen - mit aktiver Session):
 *   /patch_generate_all_document_snapshots.php?dry-run=1
 *   /patch_generate_all_document_snapshots.php?dry-run=0
 *
 * Nutzung (CLI):
 *   php patch_generate_all_document_snapshots.php --dry-run=1 --base-url=http://localhost/zm-crm-erp/modules/documents --session-id=...
 *   php patch_generate_all_document_snapshots.php --dry-run=0 --base-url=http://localhost/zm-crm-erp/modules/documents --session-id=...
 */

require_once __DIR__ . '/db/database.php';

function isCliMode(): bool {
    return php_sapi_name() === 'cli';
}

function outLine(string $message): void {
    if (isCliMode()) {
        echo $message . PHP_EOL;
        return;
    }
    echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "<br>\n";
}

function argValue(array $argv, string $name, $default = null) {
    foreach ($argv as $arg) {
        if (strpos($arg, '--' . $name . '=') === 0) {
            return substr($arg, strlen($name) + 3);
        }
    }
    return $default;
}

function requestValue(string $name, $default = null) {
    if (isCliMode()) {
        global $argv;
        return argValue($argv ?? [], $name, $default);
    }
    return $_GET[$name] ?? $_POST[$name] ?? $default;
}

function resolveBaseUrl(): string {
    $explicit = trim((string)requestValue('base-url', ''));
    if ($explicit !== '') {
        return rtrim($explicit, '/');
    }

    if (!isCliMode()) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
        if ($host !== '') {
            return $scheme . '://' . $host . $basePath . '/modules/documents';
        }
    }

    throw new RuntimeException('base-url konnte nicht automatisch ermittelt werden. Bitte --base-url angeben.');
}

function buildEndpointCandidates(string $baseUrl, string $type, int $id): array {
    $normalizedBase = rtrim($baseUrl, '/');
    $query = '?type=' . rawurlencode($type) . '&id=' . $id;
    $candidates = [];

    // Wenn bereits direkt auf ein PHP-Skript gezeigt wird, genau dieses verwenden.
    if (preg_match('/\/[a-z0-9_\-]+\.php$/i', $normalizedBase)) {
        $candidates[] = $normalizedBase . $query;
        return array_values(array_unique($candidates));
    }

    // Basis-Pfade ermitteln: entweder bereits /modules/documents oder Root-URL.
    $docBase = $normalizedBase;
    if (!preg_match('#/modules/documents$#i', $docBase)) {
        $docBase = $normalizedBase . '/modules/documents';
    }

    $candidates[] = $docBase . '/pdf.php' . $query;

    // Legacy-Fallback (nur für klassische Typen verfügbar).
    if (in_array($type, ['offer', 'order', 'invoice'], true)) {
        $candidates[] = $docBase . '/download_pdf.php' . $query;
    }

    return array_values(array_unique($candidates));
}

function resolveSessionId(): string {
    $explicit = trim((string)requestValue('session-id', ''));
    if ($explicit !== '') {
        return $explicit;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        return session_id();
    }
    return '';
}

function fetchRowsByType(Database $db, string $type, bool $includeDrafts): array {
    switch ($type) {
        case 'offer':
            $sql = "SELECT id FROM offers";
            if (!$includeDrafts) {
                $sql .= " WHERE status <> 'draft'";
            }
            $sql .= " ORDER BY id ASC";
            return $db->fetchAll($sql);

        case 'order':
            $sql = "SELECT id FROM orders";
            if (!$includeDrafts) {
                $sql .= " WHERE status <> 'draft'";
            }
            $sql .= " ORDER BY id ASC";
            return $db->fetchAll($sql);

        case 'invoice':
            $sql = "SELECT id FROM invoices";
            if (!$includeDrafts) {
                $sql .= " WHERE status <> 'draft'";
            }
            $sql .= " ORDER BY id ASC";
            return $db->fetchAll($sql);

        case 'reminder':
            return $db->fetchAll("SELECT id FROM reminders ORDER BY id ASC");

        case 'credit_note':
            $sql = "SELECT id FROM credit_notes";
            if (!$includeDrafts) {
                $sql .= " WHERE status <> 'draft'";
            }
            $sql .= " ORDER BY id ASC";
            return $db->fetchAll($sql);

        case 'purchase_order':
            $sql = "SELECT id FROM purchase_orders";
            if (!$includeDrafts) {
                $sql .= " WHERE status <> 'draft'";
            }
            $sql .= " ORDER BY id ASC";
            return $db->fetchAll($sql);
    }

    return [];
}

function renderViaPdfEndpoint(string $baseUrl, string $sessionId, string $type, int $id): string {
    if (!function_exists('curl_init')) {
        throw new RuntimeException('cURL ist nicht verfügbar.');
    }

    $headers = ['Accept: application/pdf'];
    $cookie = '';
    if ($sessionId !== '') {
        $cookie = session_name() . '=' . $sessionId;
    }

    $candidates = buildEndpointCandidates($baseUrl, $type, $id);
    $attemptErrors = [];

    foreach ($candidates as $url) {
        $ch = curl_init();
        if (!$ch) {
            throw new RuntimeException('cURL konnte nicht initialisiert werden.');
        }

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_COOKIE => $cookie,
        ]);

        $body = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if (is_string($body) && $body !== '' && strpos($body, '%PDF') === 0 && $httpCode < 400) {
            return $body;
        }

        $detail = $url . ' -> HTTP ' . ($httpCode > 0 ? (string)$httpCode : '-');
        if ($curlErr !== '') {
            $detail .= ' (' . $curlErr . ')';
        }
        $attemptErrors[] = $detail;
    }

    $msg = 'PDF-Endpunkt fehlgeschlagen (' . $type . ' #' . $id . ')';
    if (!empty($attemptErrors)) {
        $msg .= ' | Versuche: ' . implode(' ; ', $attemptErrors);
    }
    throw new RuntimeException($msg);
}

try {
    initDatabase();
    $db = db();

    $dryRunRaw = requestValue('dry-run', '1');
    $dryRun = !in_array(strtolower((string)$dryRunRaw), ['0', 'false', 'no'], true);
    $includeDrafts = !in_array(strtolower((string)requestValue('include-drafts', '1')), ['0', 'false', 'no'], true);

    $baseUrl = resolveBaseUrl();
    $sessionId = resolveSessionId();

    outLine('Patch gestartet (' . ($dryRun ? 'DRY-RUN' : 'APPLY') . ')');
    outLine('PDF-Base-URL: ' . $baseUrl);
    if ($sessionId === '') {
        outLine('Hinweis: Keine Session-ID erkannt. Falls Auth greift, bitte --session-id angeben.');
    }

    $types = ['offer', 'order', 'invoice', 'reminder', 'credit_note', 'purchase_order'];
    $total = 0;
    $perType = [];
    foreach ($types as $type) {
        $rows = fetchRowsByType($db, $type, $includeDrafts);
        $count = count($rows);
        $perType[$type] = $rows;
        $total += $count;
        outLine('- ' . $type . ': ' . $count . ' Belege');
    }

    if ($total === 0) {
        outLine('Keine Belege gefunden.');
        exit(0);
    }

    if ($dryRun) {
        outLine('Dry-Run beendet. Es würden ' . $total . ' Snapshots erzeugt/aktualisiert.');
        exit(0);
    }

    $ok = 0;
    $failed = 0;
    foreach ($types as $type) {
        foreach ($perType[$type] as $row) {
            $id = (int)$row['id'];
            try {
                renderViaPdfEndpoint($baseUrl, $sessionId, $type, $id);
                $ok++;
            } catch (Throwable $e) {
                $failed++;
                outLine('FEHLER: ' . $e->getMessage());
            }
        }
    }

    outLine('Fertig. Erfolgreich: ' . $ok . ' | Fehler: ' . $failed . ' | Gesamt: ' . $total);
    exit($failed > 0 ? 1 : 0);
} catch (Throwable $e) {
    if (isCliMode()) {
        fwrite(STDERR, 'FEHLER: ' . $e->getMessage() . PHP_EOL);
    } else {
        http_response_code(400);
        echo '<strong>FEHLER:</strong> ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "<br>\n";
    }
    exit(1);
}

