<?php
declare(strict_types=1);

/**
 * Zeitlich begrenzte Preisaktionen – Snapshot der Basis-VK, Schreiben der Aktions-VK, Restore bei Ende.
 */
class PreispflegePromotionService
{
    public const STATUSES = [
        'draft' => 'Entwurf',
        'scheduled' => 'Geplant',
        'active' => 'Aktiv',
        'ended' => 'Beendet',
        'cancelled' => 'Storniert',
    ];

    /** Nur VK-relevante Formeln (EK bleibt unverändert). */
    public const ACTION_TYPES = [
        'percent_vk' => '% auf VK',
        'absolute_vk' => 'Betrag auf VK',
        'vk_from_ek' => 'VK aus EK (Marge %)',
        'fixed_vk' => 'Fester Aktions-VK',
    ];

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
        $prefix = 'PP-' . $year . '-';
        $row = db()->fetchOne(
            'SELECT number FROM price_promotions WHERE number LIKE ? ORDER BY id DESC LIMIT 1',
            [$prefix . '%']
        );
        $seq = 1;
        if ($row && preg_match('/(\d+)$/', (string) $row['number'], $m)) {
            $seq = ((int) $m[1]) + 1;
        }
        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /** @return list<array<string,mixed>> */
    public static function getPromotions(array $filters = []): array
    {
        $sql = "SELECT p.*,
                       CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,'')) AS created_by_name
                FROM price_promotions p
                LEFT JOIN users u ON u.id = p.created_by
                WHERE 1=1";
        $params = [];
        if (!empty($filters['status'])) {
            $sql .= ' AND p.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            $sql .= ' AND (p.number LIKE ? OR p.name LIKE ? OR IFNULL(p.notes,\'\') LIKE ?)';
            $q = '%' . $filters['search'] . '%';
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
        }
        $sql .= ' ORDER BY p.id DESC LIMIT 200';
        return $params === [] ? db()->fetchAll($sql) : db()->fetchAll($sql, $params);
    }

    /** @return array<string,mixed>|null */
    public static function getPromotion(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = db()->fetchOne(
            "SELECT p.*,
                    CONCAT(IFNULL(uc.first_name,''), ' ', IFNULL(uc.last_name,'')) AS created_by_name,
                    CONCAT(IFNULL(ua.first_name,''), ' ', IFNULL(ua.last_name,'')) AS activated_by_name,
                    CONCAT(IFNULL(ue.first_name,''), ' ', IFNULL(ue.last_name,'')) AS ended_by_name
             FROM price_promotions p
             LEFT JOIN users uc ON uc.id = p.created_by
             LEFT JOIN users ua ON ua.id = p.activated_by
             LEFT JOIN users ue ON ue.id = p.ended_by
             WHERE p.id = ?",
            [$id]
        );
        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public static function getLines(int $promotionId, int $limit = 5000): array
    {
        $limit = max(1, min(20000, $limit));
        return db()->fetchAll(
            'SELECT * FROM price_promotion_lines WHERE promotion_id = ?
             ORDER BY skipped_trial ASC, skipped_overlap ASC, article_number ASC LIMIT ' . $limit,
            [$promotionId]
        );
    }

    /** @return list<array<string,mixed>> */
    public static function getAudit(int $promotionId, int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        return db()->fetchAll(
            "SELECT a.*, CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,'')) AS user_name
             FROM price_promotion_audit a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE a.promotion_id = ?
             ORDER BY a.id DESC
             LIMIT " . $limit,
            [$promotionId]
        );
    }

    /**
     * Artikel-IDs, die aktuell in einer aktiven Aktion stecken (applied, nicht restored).
     *
     * @return array<int, int> article_id => promotion_id
     */
    public static function getActiveArticlePromotionMap(?int $excludePromotionId = null): array
    {
        $sql = "SELECT l.article_id, l.promotion_id
                FROM price_promotion_lines l
                INNER JOIN price_promotions p ON p.id = l.promotion_id
                WHERE p.status = 'active' AND l.applied = 1 AND l.restored = 0 AND l.skipped_trial = 0 AND l.skipped_overlap = 0";
        $params = [];
        if ($excludePromotionId !== null && $excludePromotionId > 0) {
            $sql .= ' AND l.promotion_id <> ?';
            $params[] = $excludePromotionId;
        }
        $rows = $params === [] ? db()->fetchAll($sql) : db()->fetchAll($sql, $params);
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['article_id']] = (int) $row['promotion_id'];
        }
        return $map;
    }

    /**
     * @return array{purchase_price:float,selling_price:float,vk_markup_percent:?float}
     */
    public static function computePromoPrices(array $article, string $actionType, float $value, string $direction): array
    {
        $ek = round((float) ($article['purchase_price'] ?? 0), 4);
        $vk = round((float) ($article['selling_price'] ?? 0), 4);
        $markup = isset($article['vk_markup_percent']) && $article['vk_markup_percent'] !== null && $article['vk_markup_percent'] !== ''
            ? (float) $article['vk_markup_percent']
            : null;
        $sign = $direction === 'down' ? -1.0 : 1.0;
        $value = abs($value);

        switch ($actionType) {
            case 'percent_vk':
                $vk = round($vk * (1 + ($sign * $value / 100)), 4);
                break;
            case 'absolute_vk':
                $vk = round($vk + ($sign * $value), 4);
                break;
            case 'vk_from_ek':
                if ($ek > 0) {
                    $vk = round($ek * (1 + ($value / 100)), 4);
                    $markup = round($value, 4);
                }
                break;
            case 'fixed_vk':
                $vk = round($value, 4);
                break;
            default:
                break;
        }

        if ($vk < 0) {
            $vk = 0.0;
        }
        if ($ek > 0 && $vk > 0 && $actionType !== 'vk_from_ek') {
            $markup = round((($vk / $ek) - 1) * 100, 4);
        }

        return [
            'purchase_price' => $ek,
            'selling_price' => $vk,
            'vk_markup_percent' => $markup,
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array{success:bool,message?:string,lines?:list<array<string,mixed>>,summary?:array<string,mixed>,parsed?:array<string,mixed>}
     */
    public static function preview(array $data): array
    {
        $parsed = self::parseInput($data);
        if (!$parsed['ok']) {
            return ['success' => false, 'message' => $parsed['message']];
        }

        $articles = PreispflegeService::fetchArticles($parsed['filters']);
        if ($articles === []) {
            return ['success' => false, 'message' => 'Keine Artikel für die gewählten Filter gefunden.'];
        }

        $trialLimited = PreispflegeService::isTrialLimited();
        $allowed = $trialLimited ? PreispflegeService::getTrialAllowedArticleIds() : [];
        $overlapMap = self::getActiveArticlePromotionMap();

        $lines = [];
        $sumVkDiff = 0.0;
        $affected = 0;
        $skippedTrial = 0;
        $skippedOverlap = 0;
        $unchanged = 0;

        foreach ($articles as $article) {
            $articleId = (int) $article['id'];
            $new = self::computePromoPrices(
                $article,
                $parsed['action_type'],
                $parsed['action_value'],
                $parsed['action_direction']
            );
            $oldVk = round((float) ($article['selling_price'] ?? 0), 4);
            $oldMarkup = isset($article['vk_markup_percent']) && $article['vk_markup_percent'] !== null && $article['vk_markup_percent'] !== ''
                ? (float) $article['vk_markup_percent']
                : null;

            $changed = abs($new['selling_price'] - $oldVk) >= 0.00005;
            $isSkippedTrial = $trialLimited && !isset($allowed[$articleId]);
            $isOverlap = !$isSkippedTrial && isset($overlapMap[$articleId]);

            if ($isSkippedTrial) {
                $skippedTrial++;
            } elseif ($isOverlap) {
                $skippedOverlap++;
            } elseif ($changed) {
                $affected++;
                $sumVkDiff += ($new['selling_price'] - $oldVk);
            } else {
                $unchanged++;
            }

            $lines[] = [
                'article_id' => $articleId,
                'article_number' => (string) ($article['article_number'] ?? ''),
                'article_name' => (string) ($article['name'] ?? ''),
                'base_selling_price' => $oldVk,
                'promo_selling_price' => $new['selling_price'],
                'base_vk_markup_percent' => $oldMarkup,
                'promo_vk_markup_percent' => $new['vk_markup_percent'],
                'skipped_trial' => $isSkippedTrial ? 1 : 0,
                'skipped_overlap' => $isOverlap ? 1 : 0,
                'changed' => ($changed && !$isSkippedTrial && !$isOverlap) ? 1 : 0,
                'overlap_promotion_id' => $isOverlap ? ($overlapMap[$articleId] ?? 0) : 0,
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
                'skipped_overlap' => $skippedOverlap,
                'sum_vk_diff' => round($sumVkDiff, 2),
                'trial_limited' => $trialLimited,
                'trial_limit' => PreispflegeService::TRIAL_ARTICLE_LIMIT,
                'valid_from' => $parsed['valid_from'],
                'valid_to' => $parsed['valid_to'],
            ],
            'parsed' => $parsed,
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array{success:bool,message:string,id?:int}
     */
    public static function createPromotion(array $data, int $userId): array
    {
        if (!PreispflegeService::canCreate()) {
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
            $name = 'Preisaktion ' . date('d.m.Y H:i');
        }
        $notes = trim((string) ($data['notes'] ?? ''));

        if ((int) $summary['affected'] <= 0 && (int) $summary['skipped_trial'] > 0) {
            return [
                'success' => false,
                'message' => 'In der Testversion dürfen nur die ersten ' . PreispflegeService::TRIAL_ARTICLE_LIMIT
                    . ' Artikel angepasst werden. Kein freier Artikel im Filter.',
            ];
        }
        if ((int) $summary['affected'] <= 0 && (int) $summary['skipped_overlap'] > 0) {
            return [
                'success' => false,
                'message' => 'Alle Treffer liegen bereits in einer aktiven Preisaktion. Bitte Scope anpassen oder die andere Aktion beenden.',
            ];
        }
        if ((int) $summary['affected'] <= 0) {
            return ['success' => false, 'message' => 'Keine VK-Änderungen – alle Treffer bleiben unverändert.'];
        }

        try {
            db()->beginTransaction();
            $promoId = (int) db()->insert('price_promotions', [
                'number' => self::nextNumber(),
                'name' => mb_substr($name, 0, 200),
                'notes' => $notes !== '' ? $notes : null,
                'status' => 'draft',
                'valid_from' => $parsed['valid_from'],
                'valid_to' => $parsed['valid_to'],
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
                'skipped_overlap_count' => (int) $summary['skipped_overlap'],
                'sum_vk_diff' => (float) $summary['sum_vk_diff'],
                'created_by' => $userId > 0 ? $userId : null,
            ]);

            foreach ($preview['lines'] as $line) {
                if (empty($line['changed']) && empty($line['skipped_trial']) && empty($line['skipped_overlap'])) {
                    continue;
                }
                db()->insert('price_promotion_lines', [
                    'promotion_id' => $promoId,
                    'article_id' => (int) $line['article_id'],
                    'article_number' => mb_substr((string) $line['article_number'], 0, 80),
                    'article_name' => mb_substr((string) $line['article_name'], 0, 255),
                    'base_selling_price' => $line['base_selling_price'],
                    'promo_selling_price' => $line['promo_selling_price'],
                    'base_vk_markup_percent' => $line['base_vk_markup_percent'],
                    'promo_vk_markup_percent' => $line['promo_vk_markup_percent'],
                    'skipped_trial' => (int) $line['skipped_trial'],
                    'skipped_overlap' => (int) $line['skipped_overlap'],
                    'applied' => 0,
                    'restored' => 0,
                ]);
            }

            self::audit($promoId, $userId, 'preview', sprintf(
                'Vorschau: %d anpassbar, %d Test-gesperrt, %d Überlappung, ΔVK %s · %s – %s',
                (int) $summary['affected'],
                (int) $summary['skipped_trial'],
                (int) $summary['skipped_overlap'],
                number_format((float) $summary['sum_vk_diff'], 2, ',', '.'),
                date('d.m.Y', strtotime($parsed['valid_from'])),
                date('d.m.Y', strtotime($parsed['valid_to']))
            ));

            db()->commit();
            return [
                'success' => true,
                'message' => 'Preisaktion mit Vorschau gespeichert.',
                'id' => $promoId,
            ];
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            error_log('Preispflege createPromotion: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Fehler beim Speichern: ' . $e->getMessage()];
        }
    }

    /**
     * Aktivieren: sofort (wenn Zeitraum läuft) oder als „geplant“ vormerken.
     *
     * @return array{success:bool,message:string,status?:string,applied?:int}
     */
    public static function activatePromotion(int $promotionId, int $userId): array
    {
        if (!PreispflegeService::canManage()) {
            return ['success' => false, 'message' => 'Nur Manager dürfen Preisaktionen aktivieren.'];
        }

        $promo = self::getPromotion($promotionId);
        if (!$promo) {
            return ['success' => false, 'message' => 'Preisaktion nicht gefunden.'];
        }
        if (!in_array($promo['status'] ?? '', ['draft', 'scheduled'], true)) {
            return ['success' => false, 'message' => 'Nur Entwürfe oder geplante Aktionen können aktiviert werden.'];
        }

        $today = date('Y-m-d');
        $validFrom = (string) $promo['valid_from'];
        $validTo = (string) $promo['valid_to'];

        if ($validTo < $today) {
            return ['success' => false, 'message' => 'Gültig-bis liegt in der Vergangenheit – bitte Zeitraum anpassen oder Aktion stornieren.'];
        }

        // Noch nicht gestartet → nur planen
        if ($validFrom > $today) {
            db()->update('price_promotions', [
                'status' => 'scheduled',
                'activated_by' => $userId > 0 ? $userId : null,
                'activated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$promotionId]);
            self::audit($promotionId, $userId, 'schedule', 'Preisaktion geplant ab ' . date('d.m.Y', strtotime($validFrom)) . '.');
            return [
                'success' => true,
                'message' => 'Preisaktion geplant. Aktionspreise werden ab ' . date('d.m.Y', strtotime($validFrom)) . ' automatisch geschrieben.',
                'status' => 'scheduled',
                'applied' => 0,
            ];
        }

        return self::applyPromoPrices($promotionId, $userId, false);
    }

    /**
     * Schreibt Aktions-VK auf Artikel (intern / Cron).
     *
     * @return array{success:bool,message:string,status?:string,applied?:int}
     */
    public static function applyPromoPrices(int $promotionId, int $userId, bool $fromJob = false): array
    {
        $promo = self::getPromotion($promotionId);
        if (!$promo) {
            return ['success' => false, 'message' => 'Preisaktion nicht gefunden.'];
        }
        if (!in_array($promo['status'] ?? '', ['draft', 'scheduled'], true)) {
            return ['success' => false, 'message' => 'Aktion kann nicht gestartet werden (Status: ' . ($promo['status'] ?? '') . ').'];
        }

        $today = date('Y-m-d');
        if ((string) $promo['valid_from'] > $today) {
            return ['success' => false, 'message' => 'Gültig-von liegt noch in der Zukunft.'];
        }
        if ((string) $promo['valid_to'] < $today) {
            return ['success' => false, 'message' => 'Gültig-bis ist abgelaufen.'];
        }

        $trialLimited = PreispflegeService::isTrialLimited();
        $allowed = $trialLimited ? PreispflegeService::getTrialAllowedArticleIds() : [];
        $overlapMap = self::getActiveArticlePromotionMap($promotionId);

        $lines = db()->fetchAll(
            'SELECT * FROM price_promotion_lines WHERE promotion_id = ? AND skipped_trial = 0 AND skipped_overlap = 0',
            [$promotionId]
        );
        if ($lines === []) {
            return ['success' => false, 'message' => 'Keine übernehmbaren Positionen.'];
        }

        $applied = 0;
        $skippedOverlap = 0;
        try {
            db()->beginTransaction();
            foreach ($lines as $line) {
                $articleId = (int) $line['article_id'];
                if ($trialLimited && !isset($allowed[$articleId])) {
                    db()->update('price_promotion_lines', ['skipped_trial' => 1], 'id = ?', [(int) $line['id']]);
                    continue;
                }
                if (isset($overlapMap[$articleId])) {
                    db()->update('price_promotion_lines', ['skipped_overlap' => 1], 'id = ?', [(int) $line['id']]);
                    $skippedOverlap++;
                    continue;
                }

                // Aktuellen VK als Snapshot sichern (falls sich der Stamm seit Vorschau geändert hat)
                $article = db()->fetchOne(
                    'SELECT selling_price, vk_markup_percent, purchase_price FROM articles WHERE id = ?',
                    [$articleId]
                );
                if (!$article) {
                    continue;
                }
                $baseVk = round((float) $article['selling_price'], 4);
                $baseMarkup = isset($article['vk_markup_percent']) && $article['vk_markup_percent'] !== null && $article['vk_markup_percent'] !== ''
                    ? (float) $article['vk_markup_percent']
                    : null;

                // Promo-Preis aus gespeicherter Formel neu berechnen auf Basis des aktuellen VK
                $computed = self::computePromoPrices(
                    [
                        'purchase_price' => $article['purchase_price'],
                        'selling_price' => $baseVk,
                        'vk_markup_percent' => $baseMarkup,
                    ],
                    (string) $promo['action_type'],
                    (float) $promo['action_value'],
                    (string) $promo['action_direction']
                );
                $promoVk = $computed['selling_price'];
                $promoMarkup = $computed['vk_markup_percent'];

                $update = ['selling_price' => $promoVk];
                if ($promoMarkup !== null) {
                    $update['vk_markup_percent'] = $promoMarkup;
                }
                db()->update('articles', $update, 'id = ?', [$articleId]);
                db()->update('price_promotion_lines', [
                    'base_selling_price' => $baseVk,
                    'promo_selling_price' => $promoVk,
                    'base_vk_markup_percent' => $baseMarkup,
                    'promo_vk_markup_percent' => $promoMarkup,
                    'applied' => 1,
                    'restored' => 0,
                ], 'id = ?', [(int) $line['id']]);
                $applied++;
            }

            if ($applied <= 0) {
                db()->rollback();
                return [
                    'success' => false,
                    'message' => 'Keine Preise geschrieben'
                        . ($skippedOverlap > 0 ? ' (alle Positionen in anderer aktiver Aktion).' : '.'),
                ];
            }

            db()->update('price_promotions', [
                'status' => 'active',
                'activated_by' => $userId > 0 ? $userId : ($promo['activated_by'] ?? null),
                'activated_at' => date('Y-m-d H:i:s'),
                'affected_count' => $applied,
                'skipped_overlap_count' => (int) ($promo['skipped_overlap_count'] ?? 0) + $skippedOverlap,
            ], 'id = ?', [$promotionId]);

            $detail = $applied . ' Aktions-VK geschrieben'
                . ($fromJob ? ' (automatisch).' : '.')
                . ($skippedOverlap > 0 ? ' ' . $skippedOverlap . ' wegen Überlappung übersprungen.' : '');
            self::audit($promotionId, $userId, 'activate', $detail);
            db()->commit();

            return [
                'success' => true,
                'message' => $detail,
                'status' => 'active',
                'applied' => $applied,
            ];
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            error_log('Preispflege applyPromoPrices: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Fehler bei Aktivierung: ' . $e->getMessage()];
        }
    }

    /**
     * Beendet Aktion und stellt Basis-VK wieder her.
     *
     * @return array{success:bool,message:string,restored?:int}
     */
    public static function endPromotion(int $promotionId, int $userId, bool $fromJob = false): array
    {
        if (!$fromJob && !PreispflegeService::canManage()) {
            return ['success' => false, 'message' => 'Nur Manager dürfen Preisaktionen beenden.'];
        }

        $promo = self::getPromotion($promotionId);
        if (!$promo) {
            return ['success' => false, 'message' => 'Preisaktion nicht gefunden.'];
        }

        $status = (string) ($promo['status'] ?? '');
        if ($status === 'scheduled') {
            db()->update('price_promotions', [
                'status' => 'cancelled',
                'ended_by' => $userId > 0 ? $userId : null,
                'ended_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$promotionId]);
            self::audit($promotionId, $userId, 'cancel', 'Geplante Aktion vor Start beendet/storniert.');
            return ['success' => true, 'message' => 'Geplante Preisaktion storniert.', 'restored' => 0];
        }

        if ($status !== 'active') {
            return ['success' => false, 'message' => 'Nur aktive (oder geplante) Aktionen können beendet werden.'];
        }

        return self::restorePromoPrices($promotionId, $userId, $fromJob);
    }

    /**
     * @return array{success:bool,message:string,restored?:int}
     */
    public static function restorePromoPrices(int $promotionId, int $userId, bool $fromJob = false): array
    {
        $promo = self::getPromotion($promotionId);
        if (!$promo) {
            return ['success' => false, 'message' => 'Preisaktion nicht gefunden.'];
        }
        if (($promo['status'] ?? '') !== 'active') {
            return ['success' => false, 'message' => 'Nur aktive Aktionen können zurückgesetzt werden.'];
        }

        $lines = db()->fetchAll(
            'SELECT * FROM price_promotion_lines WHERE promotion_id = ? AND applied = 1 AND restored = 0',
            [$promotionId]
        );

        $restored = 0;
        try {
            db()->beginTransaction();
            foreach ($lines as $line) {
                $update = [
                    'selling_price' => (float) $line['base_selling_price'],
                ];
                if ($line['base_vk_markup_percent'] !== null && $line['base_vk_markup_percent'] !== '') {
                    $update['vk_markup_percent'] = (float) $line['base_vk_markup_percent'];
                } else {
                    $update['vk_markup_percent'] = null;
                }
                db()->update('articles', $update, 'id = ?', [(int) $line['article_id']]);
                db()->update('price_promotion_lines', ['restored' => 1, 'applied' => 0], 'id = ?', [(int) $line['id']]);
                $restored++;
            }

            db()->update('price_promotions', [
                'status' => 'ended',
                'ended_by' => $userId > 0 ? $userId : null,
                'ended_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$promotionId]);

            $detail = $restored . ' Basis-VK wiederhergestellt'
                . ($fromJob ? ' (Ablauf automatisch).' : '.');
            self::audit($promotionId, $userId, $fromJob ? 'expire' : 'end', $detail);
            db()->commit();

            return [
                'success' => true,
                'message' => $detail,
                'restored' => $restored,
            ];
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            error_log('Preispflege restorePromoPrices: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Fehler beim Beenden: ' . $e->getMessage()];
        }
    }

    /** @return array{success:bool,message:string} */
    public static function cancelPromotion(int $promotionId, int $userId): array
    {
        if (!PreispflegeService::canManage()) {
            return ['success' => false, 'message' => 'Keine Berechtigung.'];
        }
        $promo = self::getPromotion($promotionId);
        if (!$promo) {
            return ['success' => false, 'message' => 'Nicht gefunden.'];
        }
        if (!in_array($promo['status'] ?? '', ['draft', 'scheduled'], true)) {
            return ['success' => false, 'message' => 'Nur Entwürfe/geplante Aktionen können storniert werden. Aktive Aktionen bitte beenden.'];
        }
        db()->update('price_promotions', [
            'status' => 'cancelled',
            'ended_by' => $userId > 0 ? $userId : null,
            'ended_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$promotionId]);
        self::audit($promotionId, $userId, 'cancel', 'Preisaktion storniert.');
        return ['success' => true, 'message' => 'Preisaktion storniert.'];
    }

    /**
     * Startet fällige geplante Aktionen und beendet abgelaufene.
     *
     * @return array{activated:int,ended:int,messages:list<string>}
     */
    public static function processDuePromotions(): array
    {
        $today = date('Y-m-d');
        $activated = 0;
        $ended = 0;
        $messages = [];

        try {
            $dueStart = db()->fetchAll(
                "SELECT id FROM price_promotions
                 WHERE status = 'scheduled' AND valid_from <= ? AND valid_to >= ?
                 ORDER BY id ASC LIMIT 50",
                [$today, $today]
            );
            foreach ($dueStart as $row) {
                $result = self::applyPromoPrices((int) $row['id'], 0, true);
                if (!empty($result['success'])) {
                    $activated++;
                    $messages[] = (string) ($result['message'] ?? '');
                } else {
                    error_log('Preispflege processDue start #' . $row['id'] . ': ' . ($result['message'] ?? ''));
                }
            }

            $dueEnd = db()->fetchAll(
                "SELECT id FROM price_promotions
                 WHERE status = 'active' AND valid_to < ?
                 ORDER BY id ASC LIMIT 50",
                [$today]
            );
            foreach ($dueEnd as $row) {
                $result = self::restorePromoPrices((int) $row['id'], 0, true);
                if (!empty($result['success'])) {
                    $ended++;
                    $messages[] = (string) ($result['message'] ?? '');
                } else {
                    error_log('Preispflege processDue end #' . $row['id'] . ': ' . ($result['message'] ?? ''));
                }
            }
        } catch (Throwable $e) {
            error_log('Preispflege processDuePromotions: ' . $e->getMessage());
        }

        return [
            'activated' => $activated,
            'ended' => $ended,
            'messages' => $messages,
        ];
    }

    public static function audit(int $promotionId, int $userId, string $action, string $details = ''): void
    {
        try {
            db()->insert('price_promotion_audit', [
                'promotion_id' => $promotionId,
                'user_id' => $userId > 0 ? $userId : null,
                'action' => mb_substr($action, 0, 50),
                'details' => $details !== '' ? mb_substr($details, 0, 1000) : null,
            ]);
        } catch (Throwable $e) {
            error_log('Preispflege promotion audit: ' . $e->getMessage());
        }
    }

    public static function formulaLabel(array $promo): string
    {
        $type = (string) ($promo['action_type'] ?? '');
        $value = (float) ($promo['action_value'] ?? 0);
        $dir = (string) ($promo['action_direction'] ?? 'up');
        $label = self::actionTypeLabel($type);
        $valStr = number_format($value, 2, ',', '.');
        if ($type === 'vk_from_ek') {
            return $label . ': ' . $valStr . ' %';
        }
        if ($type === 'fixed_vk') {
            return $label . ': ' . $valStr . ' €';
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

    public static function filterSummary(array $promo): string
    {
        return PreispflegeService::filterSummary($promo);
    }

    public static function periodLabel(array $promo): string
    {
        $from = !empty($promo['valid_from']) ? date('d.m.Y', strtotime((string) $promo['valid_from'])) : '–';
        $to = !empty($promo['valid_to']) ? date('d.m.Y', strtotime((string) $promo['valid_to'])) : '–';
        return $from . ' – ' . $to;
    }

    /**
     * @param array<string,mixed> $data
     * @return array{ok:bool,message?:string,action_type?:string,action_value?:float,action_direction?:string,valid_from?:string,valid_to?:string,filters?:array<string,mixed>}
     */
    private static function parseInput(array $data): array
    {
        $actionType = trim((string) ($data['action_type'] ?? ''));
        if (!isset(self::ACTION_TYPES[$actionType])) {
            return ['ok' => false, 'message' => 'Ungültiger Aktionstyp. Preisaktionen ändern nur den VK.'];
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
        if (in_array($actionType, ['vk_from_ek', 'fixed_vk'], true)) {
            $direction = 'up';
        }

        $validFrom = trim((string) ($data['valid_from'] ?? ''));
        $validTo = trim((string) ($data['valid_to'] ?? ''));
        if ($validFrom === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $validFrom)) {
            return ['ok' => false, 'message' => 'Bitte „Gültig von“ als Datum angeben.'];
        }
        if ($validTo === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $validTo)) {
            return ['ok' => false, 'message' => 'Bitte „Gültig bis“ als Datum angeben.'];
        }
        if ($validTo < $validFrom) {
            return ['ok' => false, 'message' => '„Gültig bis“ darf nicht vor „Gültig von“ liegen.'];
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
            'valid_from' => $validFrom,
            'valid_to' => $validTo,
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
