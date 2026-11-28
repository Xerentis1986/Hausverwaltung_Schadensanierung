<?php
declare(strict_types=1);
function kundenpreise_bootstrap(): void { require_once __DIR__ . '/../../auth.php'; require_once __DIR__ . '/../../../db/database.php'; require_once __DIR__ . '/../../../includes/License.php'; require_once __DIR__ . '/../kundenpreise.service.class.php'; initDatabase(); Auth::requireLogin(); License::enforceModule('kundenpreise'); }
function kundenpreise_trial_banner(): void { $s=License::getModuleTrialStatus('kundenpreise'); if (($s['state']??'')==='active') echo '<div class="alert alert-info">Testzeitraum Kundenpreise: noch '.(int)($s['days_left']??0).' Tag(e).</div>'; }
