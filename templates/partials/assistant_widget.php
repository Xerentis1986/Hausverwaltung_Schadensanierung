<?php
/**
 * Helix – globaler Floating-Chat
 * Sichtbar für eingeloggte User mit Modulrecht (auch ohne Trial/Lizenz → Lock → license.php).
 * Mit Lizenz/Trial + Setting „Helix aktiv“: voller Chat.
 * Mit Lizenz/Trial + Setting aus: Button bleibt, Hinweis „in Settings aktivieren“.
 */
declare(strict_types=1);

if (!class_exists('Auth') || !Auth::isLoggedIn()) {
    return;
}
if (method_exists('Auth', 'isFieldAppOnlyUser') && Auth::isFieldAppOnlyUser()) {
    return;
}

$scriptName = strtolower(basename((string) ($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '')));
if ($scriptName === 'login.php') {
    return;
}

require_once __DIR__ . '/../../includes/License.php';
require_once __DIR__ . '/../../includes/ModuleRollout.php';
require_once __DIR__ . '/../../modules/settings/settings.class.php';
require_once __DIR__ . '/../../modules/assistant/assistant_settings.class.php';
require_once __DIR__ . '/../../modules/assistant/assistant_llm.class.php';
require_once __DIR__ . '/../paths.php';

$r = crm_path_to_root();
$licensed = License::isModuleAccessible('assistant');
$enabled = AssistantSettings::isEnabled();
$chatReady = $licensed && $enabled;
$llmConfigured = $chatReady && AssistantLlm::isConfigured();

$user = method_exists('Auth', 'getCurrentUser') ? Auth::getCurrentUser() : null;
$role = is_array($user) && !empty($user['role'])
    ? (string) $user['role']
    : (string) ($_SESSION['role'] ?? 'user');

// Fehlenden Modulrecht-Key „assistant“ in alter module_permissions-JSON nachziehen
$permRaw = (string) Settings::get('module_permissions', '');
if ($permRaw !== '' && strpos($permRaw, '"assistant"') === false
    && method_exists('Settings', 'ensureMissingModulePermissionKeys')) {
    Settings::ensureMissingModulePermissionKeys();
}

if (!(method_exists('Auth', 'isMasterUser') && Auth::isMasterUser())) {
    if (!ModuleRollout::canAccess('assistant', is_array($user) ? $user : null)) {
        return;
    }
    if (!Settings::isModuleEnabledForRole('assistant', $role)) {
        return;
    }
}

$greetName = '';
if (is_array($user)) {
    $greetName = trim((string) ($user['first_name'] ?? ''));
    if ($greetName === '') {
        $greetName = trim((string) ($user['username'] ?? ''));
    }
}
try {
    $greetHour = (int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna')))->format('G');
} catch (Exception $e) {
    $greetHour = (int) date('G');
}
if ($greetHour >= 5 && $greetHour < 12) {
    $greetWord = 'Guten Morgen';
} elseif ($greetHour >= 12 && $greetHour < 18) {
    $greetWord = 'Guten Tag';
} else {
    $greetWord = 'Guten Abend';
}
$greetText = $greetName !== '' ? $greetWord . ' ' . $greetName : $greetWord;
$showGreet = !empty($_SESSION['helix_greet']);
if ($showGreet) {
    unset($_SESSION['helix_greet']);
}

$assetVer = '20260917wave3';
$apiUrl = $r . 'modules/assistant/api.php';
$cssUrl = $r . 'modules/assistant/assets/assistant.css?v=' . $assetVer;
$jsUrl = $r . 'modules/assistant/assets/assistant.js?v=' . $assetVer;
$licenseUrl = $r . 'modules/assistant/license.php';
$settingsUrl = $r . 'modules/settings/index.php?tab=assistant';
if ($chatReady) {
    $fabTitle = 'Helix – ERP-Agent';
} elseif ($licensed) {
    $fabTitle = 'Helix – in Einstellungen aktivieren';
} else {
    $fabTitle = 'Helix – Test starten / Lizenz';
}
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($cssUrl, ENT_QUOTES, 'UTF-8'); ?>">
<style id="helix-fab-critical">
#helix-root{position:relative;z-index:2147483000}
#helix-fab.asst-fab{
    position:fixed!important;right:22px!important;bottom:22px!important;z-index:2147483000!important;
    width:56px!important;height:56px!important;border:none!important;border-radius:50%!important;
    background:linear-gradient(145deg,#7c3aed,#5b21b6)!important;color:#fff!important;
    box-shadow:0 10px 28px rgba(91,33,182,.4)!important;cursor:pointer!important;
    display:flex!important;align-items:center!important;justify-content:center!important;
    font-size:22px!important;line-height:1!important;text-decoration:none!important;
    opacity:1!important;visibility:visible!important;pointer-events:auto!important;
}
#helix-fab.asst-fab.is-locked{opacity:.92!important}
#helix-root.is-greeting #helix-fab.asst-fab{opacity:0!important;visibility:hidden!important;pointer-events:none!important}
#helix-greet.helix-greet{
    position:fixed!important;right:10px!important;bottom:10px!important;left:auto!important;
    z-index:2147483002!important;width:auto!important;max-width:none!important;max-height:none!important;
    height:auto!important;overflow:visible!important;background:transparent!important;border:0!important;
    box-shadow:none!important;padding:0!important;border-radius:0!important;color:inherit!important;
    display:flex!important;flex-direction:column!important;align-items:flex-end!important;gap:8px!important;
    pointer-events:none!important;animation:none!important;
}
#helix-greet.helix-greet[hidden]{display:none!important}
.helix-greet-row{display:flex;align-items:flex-end;gap:14px;pointer-events:none}
.helix-greet-copy{position:relative;display:flex;flex-direction:column;align-items:flex-end;gap:6px;pointer-events:none}
.helix-greet-close{
    pointer-events:auto!important;position:absolute!important;top:-10px!important;right:-8px!important;
    width:28px!important;height:28px!important;border:0!important;border-radius:50%!important;
    background:#1e1b4b!important;color:#fff!important;font:700 18px/1 system-ui,sans-serif!important;
    cursor:pointer!important;z-index:2!important;padding:0!important;
}
.helix-greet-bubble{
    pointer-events:auto!important;max-width:min(340px,calc(100vw - 160px))!important;
    border:1px solid #ddd6fe!important;background:#fff!important;color:#1e1b4b!important;
    border-radius:20px 20px 6px 20px!important;box-shadow:0 14px 36px rgba(15,23,42,.18)!important;
    padding:16px 20px!important;font:650 18px/1.35 system-ui,Segoe UI,sans-serif!important;
    text-align:left!important;cursor:pointer!important;
}
.helix-greet-ask{display:block;margin-top:6px;font:500 14px/1.35 system-ui,Segoe UI,sans-serif;color:#5b21b6}
.helix-greet-snooze{
    pointer-events:auto!important;border:0!important;background:transparent!important;color:#64748b!important;
    font:600 12px/1.2 system-ui,sans-serif!important;cursor:pointer!important;padding:2px 4px!important;
    text-decoration:underline!important;
}
.helix-greet-mascot{
    pointer-events:auto;width:120px;height:120px;flex:0 0 120px;border:0;padding:0;background:transparent;
    cursor:pointer;filter:drop-shadow(0 12px 22px rgba(91,33,182,.38))
}
.helix-greet-svg{display:block;width:120px;height:120px}
.helix-greet-arm{transform-origin:40px 32px;animation:helix-wave .65s ease-in-out 6}
@keyframes helix-wave{0%,100%{transform:rotate(0)}25%{transform:rotate(22deg)}50%{transform:rotate(-8deg)}75%{transform:rotate(16deg)}}
.helix-greet.is-hiding .helix-greet-bubble,.helix-greet.is-hiding .helix-greet-mascot,.helix-greet.is-hiding .helix-greet-snooze,.helix-greet.is-hiding .helix-greet-close{opacity:0;transition:opacity .25s ease}
@media (max-width:640px){
    #helix-greet.helix-greet{right:6px!important;bottom:6px!important}
    .helix-greet-bubble{max-width:min(220px,calc(100vw - 130px))!important;font-size:16px!important;padding:12px 14px!important}
    .helix-greet-mascot,.helix-greet-svg{width:96px;height:96px}
    .helix-greet-mascot{flex-basis:96px}
}
@media (prefers-reduced-motion:reduce){.helix-greet-arm{animation:none!important}}
</style>
<div id="helix-root"
     data-api="<?php echo htmlspecialchars($apiUrl, ENT_QUOTES, 'UTF-8'); ?>"
     data-root="<?php echo htmlspecialchars($r, ENT_QUOTES, 'UTF-8'); ?>"
     data-license="modules/assistant/license.php"
     data-settings="modules/settings/index.php?tab=assistant"
     data-licensed="<?php echo $licensed ? '1' : '0'; ?>"
     data-enabled="<?php echo $chatReady ? '1' : '0'; ?>"
     data-llm="<?php echo $llmConfigured ? '1' : '0'; ?>"
     data-greet="<?php echo htmlspecialchars($greetText, ENT_QUOTES, 'UTF-8'); ?>"
     data-show-greet="<?php echo $showGreet ? '1' : '0'; ?>">
<?php if ($chatReady): ?>
    <button type="button" class="asst-fab" id="helix-fab" title="<?php echo htmlspecialchars($fabTitle, ENT_QUOTES, 'UTF-8'); ?>" aria-label="Helix öffnen">✦</button>
    <div class="asst-panel" id="helix-panel" role="dialog" aria-label="Helix Chat">
        <div class="asst-header">
            <div>
                <h3>Helix</h3>
                <small id="helix-session-label">ERP-Agent · neue Session</small>
            </div>
            <div class="asst-header-meta">
                <button type="button" class="asst-icon-btn" id="helix-sessions-toggle" title="Sessions" aria-label="Sessions">☰</button>
                <button type="button" class="asst-icon-btn" id="helix-new-session" title="Neue Session" aria-label="Neue Session">＋</button>
                <span class="asst-mode <?php echo $llmConfigured ? 'asst-mode--llm' : 'asst-mode--rules'; ?>" id="helix-mode"><?php echo $llmConfigured ? 'KI aktiv' : 'Regelmodus'; ?></span>
                <button type="button" id="helix-close" aria-label="Schließen">×</button>
            </div>
        </div>
        <div class="asst-sessions" id="helix-sessions" hidden>
            <div class="asst-sessions-head">Unterhaltungen</div>
            <ul class="asst-sessions-list" id="helix-sessions-list"></ul>
        </div>
        <div class="asst-presets" id="helix-presets" hidden>
            <div class="asst-presets-head">Vordefinierungen</div>
            <div class="asst-presets-chips" id="helix-presets-chips"></div>
        </div>
        <div class="asst-messages" id="helix-messages"></div>
        <p class="asst-hint" id="helix-active-preset-hint">Sessions · Vordefinierungen · ERP-Wissen · Bestätigung vor Anlegen</p>
        <div class="asst-composer">
            <textarea id="helix-input" rows="1" placeholder="Helix fragen… z. B. Angebot für Pool 8×5…"></textarea>
            <button type="button" id="helix-mic" title="Spracherkennung">🎤</button>
            <button type="button" class="asst-send" id="helix-send" title="Senden">➤</button>
        </div>
    </div>
<?php elseif ($licensed): ?>
    <button type="button" class="asst-fab is-locked" id="helix-fab"
            title="<?php echo htmlspecialchars($fabTitle, ENT_QUOTES, 'UTF-8'); ?>"
            aria-label="Helix – in Einstellungen aktivieren">✦</button>
    <div class="asst-panel asst-panel--locked" id="helix-panel" role="dialog" aria-label="Helix deaktiviert">
        <div class="asst-header">
            <div>
                <h3>Helix</h3>
                <small>In Einstellungen aktivieren</small>
            </div>
            <button type="button" id="helix-close" aria-label="Schließen">×</button>
        </div>
        <div class="asst-messages" id="helix-messages">
            <div class="asst-msg bot">Helix ist lizenziert, aber in den Einstellungen deaktiviert. Aktivieren Sie „Helix aktiv (Floating-Chat)“ unter Einstellungen → Helix.</div>
        </div>
        <div class="asst-composer asst-composer--locked">
            <a class="asst-btn-ok" id="helix-settings-cta" href="<?php echo htmlspecialchars($settingsUrl, ENT_QUOTES, 'UTF-8'); ?>">Zu den Einstellungen</a>
        </div>
    </div>
<?php else: ?>
    <a class="asst-fab is-locked" id="helix-fab"
       href="<?php echo htmlspecialchars($licenseUrl, ENT_QUOTES, 'UTF-8'); ?>"
       title="<?php echo htmlspecialchars($fabTitle, ENT_QUOTES, 'UTF-8'); ?>"
       aria-label="Helix – Test starten oder Lizenz">✦</a>
    <div class="asst-panel asst-panel--locked" id="helix-panel" role="dialog" aria-label="Helix Lizenz">
        <div class="asst-header">
            <div>
                <h3>Helix</h3>
                <small>Test oder Lizenz erforderlich</small>
            </div>
            <button type="button" id="helix-close" aria-label="Schließen">×</button>
        </div>
        <div class="asst-messages" id="helix-messages">
            <div class="asst-msg bot">Helix ist noch nicht freigeschaltet. Starten Sie den 14-Tage-Test oder aktivieren Sie die Lizenz.</div>
        </div>
        <div class="asst-composer asst-composer--locked">
            <a class="asst-btn-ok" id="helix-license-cta" href="<?php echo htmlspecialchars($licenseUrl, ENT_QUOTES, 'UTF-8'); ?>">Test starten / Lizenz</a>
        </div>
    </div>
<?php endif; ?>
    <div class="helix-greet" id="helix-greet" hidden>
        <div class="helix-greet-row">
            <div class="helix-greet-copy">
                <button type="button" class="helix-greet-close" id="helix-greet-close" aria-label="Begrüßung schließen">×</button>
                <button type="button" class="helix-greet-bubble" id="helix-greet-bubble">
                    <span class="helix-greet-text"><?php echo htmlspecialchars($greetText, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="helix-greet-ask">Wie kann ich helfen?</span>
                </button>
            </div>
            <button type="button" class="helix-greet-mascot" id="helix-greet-mascot" aria-label="Helix öffnen">
            <svg class="helix-greet-svg" viewBox="0 0 64 64" width="120" height="120" focusable="false">
                <defs>
                    <linearGradient id="helix-suit" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0%" stop-color="#7c3aed"/>
                        <stop offset="100%" stop-color="#5b21b6"/>
                    </linearGradient>
                </defs>
                <ellipse cx="32" cy="58" rx="14" ry="3.2" fill="rgba(91,33,182,.22)"/>
                <path fill="url(#helix-suit)" d="M20 34c0-1.4 1.2-2.6 2.8-2.6h18.4c1.6 0 2.8 1.2 2.8 2.6v16.2c0 2.4-2 4.4-4.4 4.4H24.4c-2.4 0-4.4-2-4.4-4.4V34z"/>
                <path fill="#ede9fe" d="M26.2 32.2h11.6l1.4 5.2c0 2.4-2.8 4-7.2 4s-7.2-1.6-7.2-4l1.4-5.2z"/>
                <path fill="#c4b5fd" d="M29.6 36.6h4.8l.6 1.6c0 .7-1.2 1.2-3 1.2s-3-.5-3-1.2l.6-1.6z"/>
                <circle cx="32" cy="20.5" r="9.4" fill="#f5f3ff"/>
                <path fill="#4c1d95" d="M22.8 20.2c.4-6 4.2-9.6 9.2-9.6s8.8 3.6 9.2 9.6c-1.8-3.4-4.8-5-9.2-5s-7.4 1.6-9.2 5z"/>
                <circle cx="28.6" cy="21.2" r="1.15" fill="#1e1b4b"/>
                <circle cx="35.4" cy="21.2" r="1.15" fill="#1e1b4b"/>
                <path fill="none" stroke="#5b21b6" stroke-width="1.2" stroke-linecap="round" d="M29.6 25.2c1.4.9 3.4.9 4.8 0"/>
                <path fill="#5b21b6" d="M18.8 36.4c-.2-2.2.6-3.6 2.2-4.2l3.6 6.4-3.2 1.6c-1.6.2-2.4-1.4-2.6-3.8z"/>
                <g class="helix-greet-arm">
                    <path fill="#f5f3ff" d="M48.6 18.2c1.7-.2 3.3 1.2 3.4 2.8.2 1.6-1.2 3.1-2.9 3.2-1.2.1-2.1-.5-2.7-1.4l-6.2 7.1-3.2-2.6 7.4-8.2c.8-.4 2.4-.8 4.2-.9z"/>
                    <path fill="url(#helix-suit)" d="M38.8 31.6l6.8-8.4 3.4 2.4-6.4 8.8z"/>
                </g>
                <text x="32" y="50.6" text-anchor="middle" fill="#fff" font-size="8" font-weight="700">✦</text>
            </svg>
            </button>
        </div>
        <button type="button" class="helix-greet-snooze" id="helix-greet-snooze">Nicht mehr heute</button>
    </div>
    <script src="<?php echo htmlspecialchars($jsUrl, ENT_QUOTES, 'UTF-8'); ?>" defer></script>
</div>
