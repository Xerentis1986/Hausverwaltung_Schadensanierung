<?php
declare(strict_types=1);
function stuecklisten_bootstrap(): void { require_once __DIR__ . '/../../auth.php'; require_once __DIR__ . '/../../../db/database.php'; require_once __DIR__ . '/../../../includes/License.php'; require_once __DIR__ . '/../stuecklisten.service.class.php'; initDatabase(); Auth::requireLogin(); License::enforceModule('stuecklisten'); }
function stuecklisten_trial_banner(): void { $s=License::getModuleTrialStatus('stuecklisten'); if (($s['state']??'')==='active') echo '<div class="alert alert-info">Testzeitraum Stücklisten: noch '.(int)($s['days_left']??0).' Tag(e).</div>'; }
