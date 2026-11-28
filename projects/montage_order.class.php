<?php
/**
 * Montageauftrag – operativer Beleg für Monteure (ohne Preise), verknüpft mit Einsatzplanung.
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../orders/order.class.php';
require_once __DIR__ . '/deployment_documents.class.php';

class MontageOrder {

    public static function tablesEnabled(): bool {
        return db()->tableExists('montage_orders') && db()->tableExists('montage_order_items');
    }

    public static function getByDeploymentId(int $deploymentId): ?array {
        if (!self::tablesEnabled() || $deploymentId <= 0) {
            return null;
        }
        return db()->fetchOne('SELECT * FROM montage_orders WHERE deployment_id = ?', [$deploymentId]) ?: null;
    }

    public static function getById(int $id): ?array {
        if (!self::tablesEnabled() || $id <= 0) {
            return null;
        }
        return db()->fetchOne('SELECT * FROM montage_orders WHERE id = ?', [$id]) ?: null;
    }

    public static function getItems(int $montageOrderId): array {
        if (!self::tablesEnabled() || $montageOrderId <= 0) {
            return [];
        }
        return db()->fetchAll(
            "SELECT moi.*, a.article_number
             FROM montage_order_items moi
             LEFT JOIN articles a ON a.id = moi.article_id
             WHERE moi.montage_order_id = ?
             ORDER BY moi.position ASC, moi.id ASC",
            [$montageOrderId]
        );
    }

    /**
     * Projektaufträge mit Positionen (ohne Preise) für Import-Auswahl.
     */
    public static function getProjectOrdersForImport(int $projectId): array {
        if ($projectId <= 0) {
            return [];
        }
        $orders = db()->fetchAll(
            "SELECT id, order_number, title, order_date, status
             FROM orders
             WHERE project_id = ? AND status != 'cancelled'
             ORDER BY order_date DESC, id DESC",
            [$projectId]
        );
        foreach ($orders as &$order) {
            $items = Order::getItems((int) $order['id']);
            $order['items'] = array_values(array_filter(array_map(static function (array $item): ?array {
                $type = (string) ($item['item_type'] ?? 'normal');
                if (in_array($type, ['info', 'title', 'subtitle'], true)) {
                    return null;
                }
                return [
                    'id' => (int) ($item['id'] ?? 0),
                    'position' => (int) ($item['position'] ?? 0),
                    'description' => (string) ($item['description'] ?? ''),
                    'quantity' => (float) ($item['quantity'] ?? 0),
                    'unit' => (string) ($item['unit'] ?? 'Stk'),
                    'article_id' => !empty($item['article_id']) ? (int) $item['article_id'] : null,
                    'item_type' => $type,
                ];
            }, $items)));
        }
        unset($order);
        return $orders;
    }

    public static function payloadForDeployment(int $deploymentId): array {
        $deployment = db()->fetchOne('SELECT * FROM project_deployments WHERE id = ?', [$deploymentId]);
        if (!$deployment) {
            return ['success' => false, 'message' => 'Einsatz nicht gefunden.'];
        }
        $montage = self::getByDeploymentId($deploymentId);
        $items = $montage ? self::getItems((int) $montage['id']) : [];
        $projectId = (int) ($deployment['project_id'] ?? 0);
        return [
            'success' => true,
            'montage' => $montage,
            'items' => $items,
            'project_orders' => $projectId > 0 ? self::getProjectOrdersForImport($projectId) : [],
            'pdf_url' => $montage ? 'montage_order_pdf.php?id=' . (int) $montage['id'] : null,
        ];
    }

    public static function saveForDeployment(int $deploymentId, array $data, array $items, int $userId): array {
        if (!self::tablesEnabled()) {
            return ['success' => false, 'message' => 'Montageauftrag-Tabellen fehlen. Bitte Datenbank aktualisieren.'];
        }
        if ($deploymentId <= 0) {
            return ['success' => false, 'message' => 'Bitte Einsatz zuerst speichern.'];
        }

        $deployment = db()->fetchOne('SELECT * FROM project_deployments WHERE id = ?', [$deploymentId]);
        if (!$deployment) {
            return ['success' => false, 'message' => 'Einsatz nicht gefunden.'];
        }

        $projectId = (int) ($deployment['project_id'] ?? 0);
        $sourceOrderId = isset($data['source_order_id']) && $data['source_order_id'] !== ''
            ? (int) $data['source_order_id'] : null;

        $row = [
            'deployment_id' => $deploymentId,
            'project_id' => $projectId > 0 ? $projectId : null,
            'source_order_id' => $sourceOrderId,
            'title' => trim((string) ($data['title'] ?? '')) !== '' ? trim((string) $data['title']) : null,
            'monteur_notes' => trim((string) ($data['monteur_notes'] ?? '')) !== '' ? trim((string) $data['monteur_notes']) : null,
            'status' => in_array((string) ($data['status'] ?? 'draft'), ['draft', 'released', 'completed'], true)
                ? (string) $data['status'] : 'draft',
        ];

        $existing = self::getByDeploymentId($deploymentId);
        try {
            if ($existing) {
                db()->update('montage_orders', $row, 'id = ?', [(int) $existing['id']]);
                $montageId = (int) $existing['id'];
            } else {
                $row['created_by'] = $userId > 0 ? $userId : null;
                $montageId = (int) db()->insert('montage_orders', $row);
            }

            db()->delete('montage_order_items', 'montage_order_id = ?', [$montageId]);

            $pos = 1;
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $desc = trim((string) ($item['description'] ?? ''));
                if ($desc === '') {
                    continue;
                }
                db()->insert('montage_order_items', [
                    'montage_order_id' => $montageId,
                    'source_order_item_id' => !empty($item['source_order_item_id']) ? (int) $item['source_order_item_id'] : null,
                    'article_id' => !empty($item['article_id']) ? (int) $item['article_id'] : null,
                    'position' => $pos++,
                    'description' => $desc,
                    'quantity' => max(0, (float) ($item['quantity'] ?? 1)),
                    'unit' => trim((string) ($item['unit'] ?? 'Stk')) !== '' ? trim((string) $item['unit']) : 'Stk',
                    'notes' => trim((string) ($item['notes'] ?? '')) !== '' ? trim((string) $item['notes']) : null,
                ]);
            }

            $syncResult = self::syncProjectDocumentPdf($montageId);

            return [
                'success' => true,
                'id' => $montageId,
                'pdf_url' => 'montage_order_pdf.php?id=' . $montageId,
                'project_doc' => $syncResult,
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Montageauftrag-PDF in Projektdokumenten ablegen/aktualisieren.
     */
    public static function syncProjectDocumentPdf(int $montageOrderId): array {
        require_once __DIR__ . '/project_documents.class.php';
        if (!ProjectDocuments::hasSourceMontageColumn()) {
            return ['success' => false, 'message' => 'Datenbank-Update 2.58.0 erforderlich.'];
        }
        return ProjectDocuments::syncMontageOrderPdf($montageOrderId);
    }

    /**
     * Alle Einsatz-Anhänge für PDF-Anhangvermerk.
     */
    public static function getDeploymentAttachments(int $deploymentId): array {
        if ($deploymentId <= 0 || !DeploymentDocuments::ensureTables()) {
            return [];
        }
        return db()->fetchAll(
            'SELECT id, original_filename, description, mime_type, storage_relative
             FROM deployment_doc_files
             WHERE deployment_id = ?
             ORDER BY original_filename ASC',
            [$deploymentId]
        );
    }

    public static function getDeploymentForMontage(array $montage): ?array {
        $deploymentId = (int) ($montage['deployment_id'] ?? 0);
        if ($deploymentId <= 0) {
            return null;
        }
        return db()->fetchOne('SELECT * FROM project_deployments WHERE id = ?', [$deploymentId]) ?: null;
    }

    public static function userCanViewPdf(int $montageOrderId, int $userId, string $role): bool {
        $montage = self::getById($montageOrderId);
        if (!$montage) {
            return false;
        }
        if (in_array($role, ['admin', 'manager'], true)) {
            return true;
        }
        $deployment = self::getDeploymentForMontage($montage);
        if (!$deployment) {
            return false;
        }
        if ((int) ($deployment['assigned_user_id'] ?? 0) === $userId) {
            return in_array((string) ($montage['status'] ?? ''), ['released', 'completed'], true);
        }
        return true;
    }

    public static function userCanEditDeployment(int $deploymentId, int $userId, string $role): bool {
        if (in_array($role, ['admin', 'manager'], true)) {
            return true;
        }
        $deployment = db()->fetchOne('SELECT assigned_user_id FROM project_deployments WHERE id = ?', [$deploymentId]);
        return $deployment && (int) ($deployment['assigned_user_id'] ?? 0) === $userId;
    }

    /**
     * Eingeschränktes Speichern für Monteure (Notizen + Status).
     */
    public static function saveFieldNotes(int $deploymentId, array $data, int $userId, string $role): array {
        if (!self::tablesEnabled()) {
            return ['success' => false, 'message' => 'Montageauftrag-Tabellen fehlen.'];
        }
        if (!self::userCanEditDeployment($deploymentId, $userId, $role)) {
            return ['success' => false, 'message' => 'Kein Zugriff auf diesen Einsatz.'];
        }
        $existing = self::getByDeploymentId($deploymentId);
        if (!$existing) {
            return ['success' => false, 'message' => 'Für diesen Einsatz wurde noch kein Montageauftrag angelegt.'];
        }
        if (!in_array((string) ($existing['status'] ?? ''), ['released', 'completed'], true) && !in_array($role, ['admin', 'manager'], true)) {
            return ['success' => false, 'message' => 'Der Montageauftrag ist noch nicht freigegeben.'];
        }

        $status = (string) ($data['status'] ?? $existing['status'] ?? 'released');
        if (!in_array($role, ['admin', 'manager'], true)) {
            $status = in_array($status, ['released', 'completed'], true) ? $status : 'released';
        } elseif (!in_array($status, ['draft', 'released', 'completed'], true)) {
            $status = (string) ($existing['status'] ?? 'draft');
        }

        try {
            db()->update('montage_orders', [
                'monteur_notes' => trim((string) ($data['monteur_notes'] ?? '')) !== ''
                    ? trim((string) $data['monteur_notes']) : null,
                'status' => $status,
            ], 'id = ?', [(int) $existing['id']]);

            $montageId = (int) $existing['id'];
            $syncResult = self::syncProjectDocumentPdf($montageId);

            return [
                'success' => true,
                'id' => $montageId,
                'pdf_url' => 'montage_order_pdf.php?id=' . $montageId,
                'project_doc' => $syncResult,
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public static function isVisibleForFieldMonteur(array $montageRow): bool {
        return in_array((string) ($montageRow['status'] ?? ''), ['released', 'completed'], true);
    }
}
