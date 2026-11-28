<?php
declare(strict_types=1);

/**
 * Preispflege – massenhafte EK-/VK-Anpassungen mit Vorschau, Audit und Rückgängig.
 */
class PreispflegeService
{
    public const TRIAL_ARTICLE_LIMIT = 200;

    public const STATUSES = [
        'draft' => 'Entwurf',
        'previewed' => 'Vorschau',
        'applied' => 'Übernommen',
        'undone' => 'Rückgängig',
        'cancelled' => 'Storniert',
    ];

    public const ACTION_TYPES = [
        'percent_ek' => '% auf EK',
        'percent_vk' => '% auf VK',
        'absolute_ek' => 'Betrag auf EK',
        'absolute_vk' => 'Betrag auf VK',
        'vk_from_ek' => 'VK aus EK (Marge %)',
    ];

    public static function canView(): bool
    {
        return Auth::isLoggedIn();
    }

    /** Vorschau / Entwurf anlegen */
    public static function canCreate(): bool
    {
        return Auth::isLoggedIn();
    }

    /** Übernehmen / Rückgängig (Manager) */
    public static function canManage(): bool
    {
        return Auth::isManager();
    }

    public static function isTrialLimited(): bool
    {
        return !License::isModuleLicensed('preispflege')
            && License::isModuleTrialActive('preispflege');
    }

    /**
     * Erste N Artikel-IDs (niedrigste IDs) – fest für Testversion.
     *
     * @return array<int, true> id => true
     */
    public static function getTrialAllowedArticleIds(): array
    {
        static $cache = null;
        if (is_array($cache)) {
            return $cache;
        }
        $rows = db()->fetchAll(
            'SELECT id FROM articles ORDER BY id ASC LIMIT ' . (int) self::TRIAL_ARTICLE_LIMIT
        );
        $cache = [];
        foreach ($rows as $row) {
            $cache[(int) $row['id']] = true;
        }
        return $cache;
    }

    public static function statusLabel(string $status): string
    {
        return self::STATUSES[$status] ?? $status;
    }

    public static function actionTypeLabel(string $type): string
    {
        return self::ACTION_TYPES[$type] ?? $type;
    }

    public static function nextNumber(): string
    {
        $year = date('Y');
        $prefix = 'PA-' . $year . '-';
        $row = db()->fetchOne(
            'SELECT number FROM price_adjustment_runs WHERE number LIKE ? ORDER BY id DESC LIMIT 1',
            [$prefix . '%']
        );
        $seq = 1;
        if ($row && preg_match('/(\d+)$/', (string) $row['number'], $m)) {
            $seq = ((int) $m[1]) + 1;
        }
        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /** @return list<array<string,mixed>> */
    public static function getRuns(array $filters = []): array
    {
        $sql = "SELECT r.*,
                       CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,'')) AS created_by_name
                FROM price_adjustment_runs r
                LEFT JOIN users u ON u.id = r.created_by
                WHERE 1=1";
        $params = [];
        if (!empty($filters['status'])) {
            $sql .= ' AND r.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            $sql .= ' AND (r.number LIKE ? OR r.name LIKE ? OR IFNULL(r.notes,\'\') LIKE ?)';
            $q = '%' . $filters['search'] . '%';
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
        }
        $sql .= ' ORDER BY r.id DESC LIMIT 200';
        return $params === [] ? db()->fetchAll($sql) : db()->fetchAll($sql, $params);
    }

    /** @return array<string,mixed>|null */
    public static function getRun(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = db()->fetchOne(
            "SELECT r.*,
                    CONCAT(IFNULL(uc.first_name,''), ' ', IFNULL(uc.last_name,'')) AS created_by_name,
                    CONCAT(IFNULL(ua.first_name,''), ' ', IFNULL(ua.last_name,'')) AS applied_by_name,
                    CONCAT(IFNULL(uu.first_name,''), ' ', IFNULL(uu.last_name,'')) AS undone_by_name
             FROM price_adjustment_runs r
             LEFT JOIN users uc ON uc.id = r.created_by
             LEFT JOIN users ua ON ua.id = r.applied_by
             LEFT JOIN users uu ON uu.id = r.undone_by
             WHERE r.id = ?",
            [$id]
        );
        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public static function getLines(int $runId, int $limit = 5000): array
    {
        $limit = max(1, min(20000, $limit));
        return db()->fetchAll(
            'SELECT * FROM price_adjustment_lines WHERE run_id = ? ORDER BY skipped_trial ASC, article_number ASC LIMIT ' . $limit,
            [$runId]
        );
    }

    /** @return list<array<string,mixed>> */
    public static function getAudit(int $runId, int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        return db()->fetchAll(
            "SELECT a.*, CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,'')) AS user_name
             FROM price_adjustment_audit a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE a.run_id = ?
             ORDER BY a.id DESC
             LIMIT " . $limit,
            [$runId]
        );
    }

    /** @return list<string> */
    public static function distinctDiscountGroups(): array
    {
        $rows = db()->fetchAll(
            "SELECT DISTINCT discount_group AS v FROM articles
             WHERE discount_group IS NOT NULL AND TRIM(discount_group) <> ''
             ORDER BY discount_group ASC LIMIT 500"
        );
        return array_values(array_filter(array_map(static fn($r) => trim((string) ($r['v'] ?? '')), $rows)));
    }

    /** @return list<string> */
    public static function distinctHauptwarengruppen(): array
    {
        $rows = db()->fetchAll(
            "SELECT DISTINCT datanorm_group_1 AS v FROM articles
             WHERE datanorm_group_1 IS NOT NULL AND TRIM(datanorm_group_1) <> ''
             ORDER BY datanorm_group_1 ASC LIMIT 500"
        );
        return array_values(array_filter(array_map(static fn($r) => trim((string) ($r['v'] ?? '')), $rows)));
    }

    /**
     * @param array<string,mixed> $filters
     * @return list<array<string,mixed>>
     */
    public static function fetchArticles(array $filters): array
    {
        $sql = "SELECT a.id, a.article_number, a.name, a.purchase_price, a.selling_price,
                       a.vk_markup_percent, a.discount_group, a.datanorm_group_1,
                       a.category_id, a.supplier_id, a.is_active,
                       ac.name AS category_name, s.company_name AS supplier_name
                FROM articles a
                LEFT JOIN article_categories ac ON a.category_id = ac.id
                LEFT JOIN suppliers s ON a.supplier_id = s.id
                WHERE 1=1";
        $params = [];

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $sql .= ' AND a.is_active = ?';
            $params[] = (int) $filters['is_active'];
        }

        if (!empty($filters['category_id'])) {
            $sql .= ' AND a.category_id = ?';
            $params[] = (int) $filters['category_id'];
        }
        if (!empty($filters['supplier_id'])) {
            $sql .= ' AND a.supplier_id = ?';
            $params[] = (int) $filters['supplier_id'];
        }
        if (!empty($filters['article_id'])) {
            $sql .= ' AND a.id = ?';
            $params[] = (int) $filters['article_id'];
        }
        if (!empty($filters['discount_group'])) {
            $sql .= ' AND a.discount_group = ?';
            $params[] = trim((string) $filters['discount_group']);
        }
        if (!empty($filters['hauptwarengruppe'])) {
            $hw = '%' . trim((string) $filters['hauptwarengruppe']) . '%';
            $sql .= ' AND (IFNULL(a.datanorm_group_1,\'\') LIKE ? OR IFNULL(ac.name,\'\') LIKE ? OR IFNULL(ac.datanorm_code,\'\') LIKE ?)';
            $params[] = $hw;
            $params[] = $hw;
            $params[] = $hw;
        }
        if (!empty($filters['search'])) {
            $search = '%' . trim((string) $filters['search']) . '%';
            $sql .= ' AND (a.article_number LIKE ? OR a.name LIKE ? OR IFNULL(a.barcode,\'\') LIKE ? OR IFNULL(a.discount_group,\'\') LIKE ?)';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        $sql .= ' ORDER BY a.id ASC LIMIT 20000';
        return $params === [] ? db()->fetchAll($sql) : db()->fetchAll($sql, $params);
    }

    /**
     * Berechnet neue Preise für einen Artikel.
     *
     * @return array{purchase_price:float,selling_price:float,vk_markup_percent:?float}
     */
    public static function computeNewPrices(array $article, string $actionType, float $value, string $direction): array
    {
        $ek = round((float) ($article['purchase_price'] ?? 0), 4);
        $vk = round((float) ($article['selling_price'] ?? 0), 4);
        $markup = isset($article['vk_markup_percent']) && $article['vk_markup_percent'] !== null && $article['vk_markup_percent'] !== ''
            ? (float) $article['vk_markup_percent']
            : null;
        $sign = $direction === 'down' ? -1.0 : 1.0;
        $value = abs($value);

        switch ($actionType) {
            case 'percent_ek':
                $ek = round($ek * (1 + ($sign * $value / 100)), 4);
                break;
            case 'percent_vk':
                $vk = round($vk * (1 + ($sign * $value / 100)), 4);
                break;
            case 'absolute_ek':
                $ek = round($ek + ($sign * $value), 4);
                break;
            case 'absolute_vk':
                $vk = round($vk + ($sign * $value), 4);
                break;
            case 'vk_from_ek':
                // Marge %: VK = EK * (1 + marge/100); direction irrelevant, value = marge
                if ($ek > 0) {
                    $vk = round($ek * (1 + ($value / 100)), 4);
                    $markup = round($value, 4);
                }
                break;
            default:
                break;
        }

        if ($ek < 0) {
            $ek = 0.0;
        }
        if ($vk < 0) {
            $vk = 0.0;
        }

        // Bei EK-Änderung und vorhandenem Markup optional VK nachziehen, wenn Aktion EK betrifft
        // und nicht explizit nur EK/VK-Prozent getrennt – nur bei percent_ek/absolute_ek:
        // VK bleibt unverändert (Benutzer steuert bewusst). Bei vk_from_ek bereits gesetzt.

        if (in_array($actionType, ['percent_ek', 'absolute_ek'], true) && $ek > 0 && $vk > 0) {
            $markup = round((($vk / $ek) - 1) * 100, 4);
        } elseif (in_array($actionType, ['percent_vk', 'absolute_vk'], true) && $ek > 0 && $vk > 0) {
            $markup = round((($vk / $ek) - 1) * 100, 4);
        }

        return [
            'purchase_price' => $ek,
            'selling_price' => $vk,
            'vk_markup_percent' => $markup,
        ];
    }

    /**
     * Dry-Run ohne Speichern.
     *
     * @param array<string,mixed> $data
     * @return array{success:bool,message?:string,lines?:list<array<string,mixed>>,summary?:array<string,mixed>}
     */
    public static function preview(array $data): array
    {
        $parsed = self::parseActionInput($data);
        if (!$parsed['ok']) {
            return ['success' => false, 'message' => $parsed['message']];
        }

        $articles = self::fetchArticles($parsed['filters']);
        if ($articles === []) {
            return ['success' => false, 'message' => 'Keine Artikel für die gewählten Filter gefunden.'];
        }

        $trialLimited = self::isTrialLimited();
        $allowed = $trialLimited ? self::getTrialAllowedArticleIds() : [];

        $lines = [];
        $sumEkDiff = 0.0;
        $sumVkDiff = 0.0;
        $affected = 0;
        $skippedTrial = 0;
        $unchanged = 0;

        foreach ($articles as $article) {
            $articleId = (int) $article['id'];
            $new = self::computeNewPrices(
                $article,
                $parsed['action_type'],
                $parsed['action_value'],
                $parsed['action_direction']
            );
            $oldEk = round((float) ($article['purchase_price'] ?? 0), 4);
            $oldVk = round((float) ($article['selling_price'] ?? 0), 4);
            $oldMarkup = isset($article['vk_markup_percent']) && $article['vk_markup_percent'] !== null && $article['vk_markup_percent'] !== ''
                ? (float) $article['vk_markup_percent']
                : null;

            $changed = abs($new['purchase_price'] - $oldEk) >= 0.00005
                || abs($new['selling_price'] - $oldVk) >= 0.00005;

            $isSkipped = $trialLimited && !isset($allowed[$articleId]);
            if ($isSkipped) {
                $skippedTrial++;
            } elseif ($changed) {
                $affected++;
                $sumEkDiff += ($new['purchase_price'] - $oldEk);
                $sumVkDiff += ($new['selling_price'] - $oldVk);
            } else {
                $unchanged++;
            }

            $lines[] = [
                'article_id' => $articleId,
                'article_number' => (string) ($article['article_number'] ?? ''),
                'article_name' => (string) ($article['name'] ?? ''),
                'old_purchase_price' => $oldEk,
                'new_purchase_price' => $new['purchase_price'],
                'old_selling_price' => $oldVk,
                'new_selling_price' => $new['selling_price'],
                'old_vk_markup_percent' => $oldMarkup,
                'new_vk_markup_percent' => $new['vk_markup_percent'],
                'skipped_trial' => $isSkipped ? 1 : 0,
                'changed' => $changed && !$isSkipped ? 1 : 0,
            ];
        }

        return [
            'success' => true,
            'lines' => $lines,
            'summary' => [
                'total' => count($lines),
                'affected' => $affected,
                'unchanged' => $unchanged,
                'skipped_trial' => $skippedTrial,
                'sum_ek_diff' => round($sumEkDiff, 2),
                'sum_vk_diff' => round($sumVkDiff, 2),
                'trial_limited' => $trialLimited,
                'trial_limit' => self::TRIAL_ARTICLE_LIMIT,
            ],
            'parsed' => $parsed,
        ];
    }

    /**
     * Speichert Vorschau als Lauf (Status previewed).
     *
     * @param array<string,mixed> $data
     * @return array{success:bool,message:string,id?:int}
     */
    public static function createRun(array $data, int $userId): array
    {
        if (!self::canCreate()) {
            return ['success' => false, 'message' => 'Keine Berechtigung.'];
        }

        $preview = self::preview($data);
        if (empty($preview['success'])) {
            return ['success' => false, 'message' => (string) ($preview['message'] ?? 'Vorschau fehlgeschlagen.')];
        }

        $parsed = $preview['parsed'];
        $summary = $preview['summary'];
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            $name = 'Preispflege ' . date('d.m.Y H:i');
        }
        $notes = trim((string) ($data['notes'] ?? ''));

        if ((int) $summary['affected'] <= 0 && (int) $summary['skipped_trial'] > 0) {
            return [
                'success' => false,
                'message' => 'In der Testversion dürfen nur die ersten ' . self::TRIAL_ARTICLE_LIMIT
                    . ' Artikel (niedrigste IDs) angepasst werden. Kein freier Artikel im Filter – bitte Vollizenz erwerben oder Filter anpassen.',
            ];
        }
        if ((int) $summary['affected'] <= 0) {
            return ['success' => false, 'message' => 'Keine Preisänderungen – alle Treffer bleiben unverändert.'];
        }

        try {
            db()->beginTransaction();
            $runId = (int) db()->insert('price_adjustment_runs', [
                'number' => self::nextNumber(),
                'name' => mb_substr($name, 0, 200),
                'notes' => $notes !== '' ? $notes : null,
                'status' => 'previewed',
                'action_type' => $parsed['action_type'],
                'action_value' => $parsed['action_value'],
                'action_direction' => $parsed['action_direction'],
                'filter_category_id' => $parsed['filters']['category_id'] ?: null,
                'filter_discount_group' => $parsed['filters']['discount_group'] !== '' ? $parsed['filters']['discount_group'] : null,
                'filter_hauptwarengruppe' => $parsed['filters']['hauptwarengruppe'] !== '' ? $parsed['filters']['hauptwarengruppe'] : null,
                'filter_supplier_id' => $parsed['filters']['supplier_id'] ?: null,
                'filter_article_id' => $parsed['filters']['article_id'] ?: null,
                'filter_search' => $parsed['filters']['search'] !== '' ? $parsed['filters']['search'] : null,
                'filter_is_active' => $parsed['filters']['is_active'],
                'affected_count' => (int) $summary['affected'],
                'skipped_trial_count' => (int) $summary['skipped_trial'],
                'sum_ek_diff' => (float) $summary['sum_ek_diff'],
                'sum_vk_diff' => (float) $summary['sum_vk_diff'],
                'created_by' => $userId > 0 ? $userId : null,
            ]);

            foreach ($preview['lines'] as $line) {
                // Nur geänderte oder trial-gesperrte Zeilen speichern (Übersichtlichkeit)
                if (empty($line['changed']) && empty($line['skipped_trial'])) {
                    continue;
                }
                db()->insert('price_adjustment_lines', [
                    'run_id' => $runId,
                    'article_id' => (int) $line['article_id'],
                    'article_number' => mb_substr((string) $line['article_number'], 0, 80),
                    'article_name' => mb_substr((string) $line['article_name'], 0, 255),
                    'old_purchase_price' => $line['old_purchase_price'],
                    'new_purchase_price' => $line['new_purchase_price'],
                    'old_selling_price' => $line['old_selling_price'],
                    'new_selling_price' => $line['new_selling_price'],
                    'old_vk_markup_percent' => $line['old_vk_markup_percent'],
                    'new_vk_markup_percent' => $line['new_vk_markup_percent'],
                    'skipped_trial' => (int) $line['skipped_trial'],
                    'applied' => 0,
                ]);
            }

            self::audit($runId, $userId, 'preview', sprintf(
                'Vorschau: %d anpassbar, %d Test-gesperrt, ΔEK %s, ΔVK %s',
                (int) $summary['affected'],
                (int) $summary['skipped_trial'],
                number_format((float) $summary['sum_ek_diff'], 2, ',', '.'),
                number_format((float) $summary['sum_vk_diff'], 2, ',', '.')
            ));

            db()->commit();
            return [
                'success' => true,
                'message' => 'Preispflege-Lauf mit Vorschau gespeichert.',
                'id' => $runId,
            ];
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            error_log('Preispflege createRun: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Fehler beim Speichern: ' . $e->getMessage()];
        }
    }

    /**
     * Übernimmt Preise in den Artikelstamm.
     *
     * @return array{success:bool,message:string,applied?:int}
     */
    public static function applyRun(int $runId, int $userId): array
    {
        if (!self::canManage()) {
            return ['success' => false, 'message' => 'Nur Manager dürfen Preise übernehmen.'];
        }

        $run = self::getRun($runId);
        if (!$run) {
            return ['success' => false, 'message' => 'Preisaktion nicht gefunden.'];
        }
        if (($run['status'] ?? '') !== 'previewed') {
            return ['success' => false, 'message' => 'Nur Läufe im Status „Vorschau“ können übernommen werden.'];
        }

        $trialLimited = self::isTrialLimited();
        $allowed = $trialLimited ? self::getTrialAllowedArticleIds() : [];

        $lines = db()->fetchAll(
            'SELECT * FROM price_adjustment_lines WHERE run_id = ? AND skipped_trial = 0',
            [$runId]
        );
        if ($lines === []) {
            return ['success' => false, 'message' => 'Keine übernehmbaren Positionen.'];
        }

        $applied = 0;
        try {
            db()->beginTransaction();
            foreach ($lines as $line) {
                $articleId = (int) $line['article_id'];
                if ($trialLimited && !isset($allowed[$articleId])) {
                    db()->update('price_adjustment_lines', ['skipped_trial' => 1], 'id = ?', [(int) $line['id']]);
                    continue;
                }

                $update = [
                    'purchase_price' => (float) $line['new_purchase_price'],
                    'selling_price' => (float) $line['new_selling_price'],
                    'cost_price' => (float) $line['new_purchase_price'],
                ];
                if ($line['new_vk_markup_percent'] !== null && $line['new_vk_markup_percent'] !== '') {
                    $update['vk_markup_percent'] = (float) $line['new_vk_markup_percent'];
                }

                db()->update('articles', $update, 'id = ?', [$articleId]);
                db()->update('price_adjustment_lines', ['applied' => 1], 'id = ?', [(int) $line['id']]);
                $applied++;
            }

            db()->update('price_adjustment_runs', [
                'status' => 'applied',
                'applied_by' => $userId > 0 ? $userId : null,
                'applied_at' => date('Y-m-d H:i:s'),
                'affected_count' => $applied,
            ], 'id = ?', [$runId]);

            self::audit($runId, $userId, 'apply', $applied . ' Artikelpreise übernommen.');
            db()->commit();

            return [
                'success' => true,
                'message' => $applied . ' Artikelpreis(e) übernommen.',
                'applied' => $applied,
            ];
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            error_log('Preispflege applyRun: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Fehler bei Übernahme: ' . $e->getMessage()];
        }
    }

    /**
     * Stellt vorherige Preise aus dem Protokoll wieder her.
     *
     * @return array{success:bool,message:string,restored?:int}
     */
    public static function undoRun(int $runId, int $userId): array
    {
        if (!self::canManage()) {
            return ['success' => false, 'message' => 'Nur Manager dürfen Preisaktionen rückgängig machen.'];
        }

        $run = self::getRun($runId);
        if (!$run) {
            return ['success' => false, 'message' => 'Preisaktion nicht gefunden.'];
        }
        if (($run['status'] ?? '') !== 'applied') {
            return ['success' => false, 'message' => 'Nur übernommene Aktionen können rückgängig gemacht werden.'];
        }

        $lines = db()->fetchAll(
            'SELECT * FROM price_adjustment_lines WHERE run_id = ? AND applied = 1',
            [$runId]
        );
        if ($lines === []) {
            return ['success' => false, 'message' => 'Keine übernommenen Positionen zum Rückgängigmachen.'];
        }

        $restored = 0;
        try {
            db()->beginTransaction();
            foreach ($lines as $line) {
                $update = [
                    'purchase_price' => (float) $line['old_purchase_price'],
                    'selling_price' => (float) $line['old_selling_price'],
                    'cost_price' => (float) $line['old_purchase_price'],
                ];
                if ($line['old_vk_markup_percent'] !== null && $line['old_vk_markup_percent'] !== '') {
                    $update['vk_markup_percent'] = (float) $line['old_vk_markup_percent'];
                } else {
                    $update['vk_markup_percent'] = null;
                }
                db()->update('articles', $update, 'id = ?', [(int) $line['article_id']]);
                db()->update('price_adjustment_lines', ['applied' => 0], 'id = ?', [(int) $line['id']]);
                $restored++;
            }

            db()->update('price_adjustment_runs', [
                'status' => 'undone',
                'undone_by' => $userId > 0 ? $userId : null,
                'undone_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$runId]);

            self::audit($runId, $userId, 'undo', $restored . ' Artikelpreise wiederhergestellt.');
            db()->commit();

            return [
                'success' => true,
                'message' => $restored . ' Artikelpreis(e) wiederhergestellt.',
                'restored' => $restored,
            ];
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            error_log('Preispflege undoRun: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Fehler beim Rückgängigmachen: ' . $e->getMessage()];
        }
    }

    /** @return array{success:bool,message:string} */
    public static function cancelRun(int $runId, int $userId): array
    {
        if (!self::canManage()) {
            return ['success' => false, 'message' => 'Keine Berechtigung.'];
        }
        $run = self::getRun($runId);
        if (!$run) {
            return ['success' => false, 'message' => 'Nicht gefunden.'];
        }
        if (!in_array($run['status'] ?? '', ['draft', 'previewed'], true)) {
            return ['success' => false, 'message' => 'Nur Entwürfe/Vorschauen können storniert werden.'];
        }
        db()->update('price_adjustment_runs', ['status' => 'cancelled'], 'id = ?', [$runId]);
        self::audit($runId, $userId, 'cancel', 'Preisaktion storniert.');
        return ['success' => true, 'message' => 'Preisaktion storniert.'];
    }

    public static function audit(int $runId, int $userId, string $action, string $details = ''): void
    {
        try {
            db()->insert('price_adjustment_audit', [
                'run_id' => $runId,
                'user_id' => $userId > 0 ? $userId : null,
                'action' => mb_substr($action, 0, 50),
                'details' => $details !== '' ? mb_substr($details, 0, 1000) : null,
            ]);
        } catch (Throwable $e) {
            error_log('Preispflege audit: ' . $e->getMessage());
        }
    }

    /**
     * Effektiver VK: Bei Snapshot/Restore-Aktionen steht der Aktionspreis bereits in selling_price.
     * Liefert zusätzlich Infos zur aktiven Preisaktion, falls vorhanden.
     *
     * @param array<string,mixed>|int $article Artikelzeile oder ID
     * @return array{selling_price:float,is_promo:bool,promotion_id:?int,promotion_number:?string,base_selling_price:?float,valid_to:?string}
     */
    public static function getEffectiveSellPrice($article): array
    {
        $articleId = 0;
        $selling = 0.0;
        if (is_array($article)) {
            $articleId = (int) ($article['id'] ?? 0);
            $selling = round((float) ($article['selling_price'] ?? 0), 4);
        } else {
            $articleId = (int) $article;
            if ($articleId > 0) {
                $row = db()->fetchOne('SELECT id, selling_price FROM articles WHERE id = ?', [$articleId]);
                if ($row) {
                    $selling = round((float) $row['selling_price'], 4);
                }
            }
        }

        $result = [
            'selling_price' => $selling,
            'is_promo' => false,
            'promotion_id' => null,
            'promotion_number' => null,
            'base_selling_price' => null,
            'valid_to' => null,
        ];

        if ($articleId <= 0 || !class_exists('PreispflegePromotionService')) {
            return $result;
        }

        try {
            $row = db()->fetchOne(
                "SELECT l.promotion_id, l.base_selling_price, p.number, p.valid_to
                 FROM price_promotion_lines l
                 INNER JOIN price_promotions p ON p.id = l.promotion_id
                 WHERE l.article_id = ? AND p.status = 'active' AND l.applied = 1 AND l.restored = 0
                 ORDER BY l.id DESC LIMIT 1",
                [$articleId]
            );
            if ($row) {
                $result['is_promo'] = true;
                $result['promotion_id'] = (int) $row['promotion_id'];
                $result['promotion_number'] = (string) ($row['number'] ?? '');
                $result['base_selling_price'] = round((float) $row['base_selling_price'], 4);
                $result['valid_to'] = (string) ($row['valid_to'] ?? '');
            }
        } catch (Throwable $e) {
            // Tabellen ggf. noch nicht migriert
        }

        return $result;
    }

    public static function formulaLabel(array $run): string
    {
        $type = (string) ($run['action_type'] ?? '');
        $value = (float) ($run['action_value'] ?? 0);
        $dir = (string) ($run['action_direction'] ?? 'up');
        $label = self::actionTypeLabel($type);
        $valStr = number_format($value, 2, ',', '.');
        if ($type === 'vk_from_ek') {
            return $label . ': ' . $valStr . ' %';
        }
        $arrow = $dir === 'down' ? 'Abschlag' : 'Aufschlag';
        if (str_starts_with($type, 'percent_')) {
            return $label . ' · ' . $arrow . ' ' . $valStr . ' %';
        }
        if (str_starts_with($type, 'absolute_')) {
            return $label . ' · ' . $arrow . ' ' . $valStr . ' €';
        }
        return $label . ' ' . $valStr;
    }

    public static function filterSummary(array $run): string
    {
        $parts = [];
        if (!empty($run['filter_category_id'])) {
            $cat = db()->fetchOne('SELECT name FROM article_categories WHERE id = ?', [(int) $run['filter_category_id']]);
            $parts[] = 'Kategorie: ' . ($cat['name'] ?? ('#' . $run['filter_category_id']));
        }
        if (!empty($run['filter_discount_group'])) {
            $parts[] = 'Rabattgruppe: ' . $run['filter_discount_group'];
        }
        if (!empty($run['filter_hauptwarengruppe'])) {
            $parts[] = 'HWG: ' . $run['filter_hauptwarengruppe'];
        }
        if (!empty($run['filter_supplier_id'])) {
            $sup = db()->fetchOne('SELECT company_name FROM suppliers WHERE id = ?', [(int) $run['filter_supplier_id']]);
            $parts[] = 'Lieferant: ' . ($sup['company_name'] ?? ('#' . $run['filter_supplier_id']));
        }
        if (!empty($run['filter_article_id'])) {
            $art = db()->fetchOne('SELECT article_number FROM articles WHERE id = ?', [(int) $run['filter_article_id']]);
            $parts[] = 'Artikel: ' . ($art['article_number'] ?? ('#' . $run['filter_article_id']));
        }
        if (!empty($run['filter_search'])) {
            $parts[] = 'Suche: ' . $run['filter_search'];
        }
        if (isset($run['filter_is_active']) && $run['filter_is_active'] !== null) {
            $parts[] = ((int) $run['filter_is_active'] === 1) ? 'nur aktive' : 'nur inaktive';
        }
        return $parts === [] ? 'Alle Artikel' : implode(' · ', $parts);
    }

    /**
     * @param array<string,mixed> $data
     * @return array{ok:bool,message?:string,action_type?:string,action_value?:float,action_direction?:string,filters?:array<string,mixed>}
     */
    private static function parseActionInput(array $data): array
    {
        $actionType = trim((string) ($data['action_type'] ?? ''));
        if (!isset(self::ACTION_TYPES[$actionType])) {
            return ['ok' => false, 'message' => 'Ungültiger Aktionstyp.'];
        }

        $rawValue = str_replace([' ', "\t"], '', (string) ($data['action_value'] ?? '0'));
        $rawValue = str_replace(',', '.', $rawValue);
        $value = (float) $rawValue;
        if ($value < 0) {
            $value = abs($value);
        }
        if ($actionType !== 'vk_from_ek' && $value <= 0) {
            return ['ok' => false, 'message' => 'Bitte einen Wert größer 0 eingeben.'];
        }
        if ($actionType === 'vk_from_ek' && $value < 0) {
            return ['ok' => false, 'message' => 'Marge in % darf nicht negativ sein.'];
        }

        $direction = trim((string) ($data['action_direction'] ?? 'up'));
        if (!in_array($direction, ['up', 'down'], true)) {
            $direction = 'up';
        }
        if ($actionType === 'vk_from_ek') {
            $direction = 'up';
        }

        $isActiveRaw = $data['filter_is_active'] ?? '1';
        $isActive = null;
        if ($isActiveRaw === '1' || $isActiveRaw === 1) {
            $isActive = 1;
        } elseif ($isActiveRaw === '0' || $isActiveRaw === 0) {
            $isActive = 0;
        } elseif ($isActiveRaw === '' || $isActiveRaw === 'all') {
            $isActive = null;
        } else {
            $isActive = 1;
        }

        return [
            'ok' => true,
            'action_type' => $actionType,
            'action_value' => $value,
            'action_direction' => $direction,
            'filters' => [
                'category_id' => (int) ($data['filter_category_id'] ?? 0),
                'discount_group' => trim((string) ($data['filter_discount_group'] ?? '')),
                'hauptwarengruppe' => trim((string) ($data['filter_hauptwarengruppe'] ?? '')),
                'supplier_id' => (int) ($data['filter_supplier_id'] ?? 0),
                'article_id' => (int) ($data['filter_article_id'] ?? 0),
                'search' => trim((string) ($data['filter_search'] ?? '')),
                'is_active' => $isActive,
            ],
        ];
    }
}
