<?php
/**
 * Papierkorb-System
 * CRM & ERP System
 */

require_once __DIR__ . '/database.php';

class TrashSystem {
    
    /**
     * Element in den Papierkorb verschieben
     */
    public static function moveToTrash($table, $id, $data = null, $relatedData = []) {
        $db = db();

        try {
            // Kein eigenes beginTransaction: Aufrufer (z. B. delete_process) kann bereits
            // eine Transaktion offen haben — PDO/MySQL erlauben keine verschachtelten Transaktionen.
            if ($data === null) {
                $data = $db->fetchOne("SELECT * FROM {$table} WHERE id = ?", [$id]);
            }

            if (!$data) {
                throw new Exception('Element nicht gefunden');
            }

            $trashData = [
                'original_table' => $table,
                'original_id' => $id,
                'data_json' => json_encode($data),
                'related_data_json' => !empty($relatedData) ? json_encode($relatedData) : null,
                'deleted_by' => $_SESSION['user_id'] ?? null,
                'deleted_at' => date('Y-m-d H:i:s')
            ];

            $trashId = $db->insert('trash', $trashData);

            return ['success' => true, 'trash_id' => $trashId];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Element aus Papierkorb wiederherstellen
     */
    public static function restore($trashId) {
        $db = db();
        
        try {
            $db->beginTransaction();
            
            $trashItem = $db->fetchOne("SELECT * FROM trash WHERE id = ?", [$trashId]);
            if (!$trashItem) {
                throw new Exception('Element nicht im Papierkorb gefunden');
            }
            
            $table = $trashItem['original_table'];
            $data = json_decode($trashItem['data_json'], true);
            $relatedData = $trashItem['related_data_json'] ? json_decode($trashItem['related_data_json'], true) : [];
            
            // Prüfen ob ID bereits wieder vergeben wurde
            $existing = $db->fetchOne("SELECT id FROM {$table} WHERE id = ?", [$data['id']]);
            if ($existing) {
                // Neue ID generieren
                unset($data['id']);
            }
            
            // Hauptelement wiederherstellen
            $newId = $db->insert($table, $data);
            
            // Verknüpfte Daten wiederherstellen
            if (!empty($relatedData)) {
                foreach ($relatedData as $related) {
                    $relTable = $related['table'];
                    $relItems = $related['items'];
                    
                    foreach ($relItems as $relItem) {
                        // Fremdschlüssel anpassen
                        $relItem[$related['foreign_key']] = $newId;
                        unset($relItem['id']);
                        $db->insert($relTable, $relItem);
                    }
                }
            }
            
            // Aus Papierkorb entfernen
            $db->delete('trash', "id = ?", [$trashId]);
            
            $db->commit();
            
            return ['success' => true, 'new_id' => $newId];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Element endgültig löschen
     */
    public static function deletePermanently($trashId) {
        $db = db();
        
        try {
            $db->delete('trash', "id = ?", [$trashId]);
            return ['success' => true];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Papierkorb-Inhalt anzeigen
     */
    public static function getTrashItems($filters = []) {
        $db = db();
        
        $sql = "SELECT t.*, u.first_name, u.last_name 
                FROM trash t 
                LEFT JOIN users u ON t.deleted_by = u.id 
                WHERE 1=1";
        $params = [];
        
        if (!empty($filters['table'])) {
            $sql .= " AND t.original_table = ?";
            $params[] = $filters['table'];
        }

        $orderSql = (isset($filters['order_sql']) && is_string($filters['order_sql']) && $filters['order_sql'] !== '')
            ? $filters['order_sql']
            : 't.deleted_at DESC';
        $sql .= " ORDER BY {$orderSql}";
        
        return $db->fetchAll($sql, $params);
    }
    
    /**
     * Einzelnes Element aus Papierkorb laden
     */
    public static function getTrashItem($trashId) {
        $db = db();
        return $db->fetchOne("SELECT * FROM trash WHERE id = ?", [$trashId]);
    }
    
    /**
     * Papierkorb leeren (älter als X Tage)
     */
    public static function emptyTrash($days = 30) {
        $db = db();
        
        $date = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        $db->delete('trash', "deleted_at < ?", [$date]);
        
        return ['success' => true];
    }
    
    /**
     * Admin-Passwort prüfen (Master-Benutzer ohne Passwort).
     */
    public static function verifyAdminPassword($password) {
        require_once __DIR__ . '/../modules/auth.php';
        if (Auth::isMasterUser()) {
            return true;
        }

        $db = db();
        
        // Admin-Benutzer laden
        $admin = $db->fetchOne("SELECT password_hash FROM users WHERE role = 'admin' LIMIT 1");
        if (!$admin || empty($admin['password_hash'])) {
            return false;
        }

        return password_verify($password, $admin['password_hash']);
    }

    /**
     * Muss vor kritischen Löschungen ein Admin-Passwort eingegeben werden?
     */
    public static function isDeletePasswordRequired(): bool {
        require_once __DIR__ . '/../modules/auth.php';
        return !Auth::isMasterUser();
    }
}
