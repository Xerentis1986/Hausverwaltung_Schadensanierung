<?php
/**
 * Wartungsmanagement (installierte Anlagen, Erinnerungen, E-Mail-Vorlagen)
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

class MaintenanceManager {
    public static function getMaintenanceProfile() {
        return Settings::getMaintenanceProfile();
    }

    public static function getProfileConfig() {
        $profile = self::getMaintenanceProfile();
        if ($profile === 'tile_stone') {
            return [
                'key' => 'tile_stone',
                'module_title' => 'Wartungsmanagement Fliesen/Stein',
                'module_subtitle' => 'Regelmäßige Prüfung von Fugen, Abdichtungen und Natursteinoberflächen inkl. Wartungsdokumentation.',
                'equipment_title' => 'Wartungsobjekte Fliesen/Stein',
                'equipment_subtitle' => 'Beläge, Fugen und Abdichtungsbereiche mit Intervallen und Folgeerinnerungen.',
                'item_label' => 'Wartungsobjekt',
                'types' => [
                    'Elastische Fugen (Innenbereich)',
                    'Elastische Fugen (Nassbereich)',
                    'Fliesenbelag gewerblich',
                    'Natursteinbelag innen',
                    'Natursteinbelag außen',
                    'Terrasse / Balkon Belag',
                    'Abdichtung Verbundsystem',
                    'Silikonfugen Sanitär',
                    'Stufen / Podeste Naturstein',
                    'Sonstiges'
                ],
                'legal_note' => 'Hinweis AT: Dokumentation von Prüf-/Wartungsintervallen und Hinweis-/Warnpflicht nach ABGB (§ 1168a) sowie vertraglich vereinbarter ÖNORM (z. B. B 2110, B 3407) empfohlen.',
            ];
        }

        return [
            'key' => 'installer',
            'module_title' => 'Wartungsmanagement',
            'module_subtitle' => 'Erinnerungen an Ihr Team: Kunden zur Wartung kontaktieren (E-Mail-Vorlage oder Anruf).',
            'equipment_title' => 'Installierte Anlagen',
            'equipment_subtitle' => 'Wärmepumpen, Heizungen u. a. mit Wartungsintervall und Erinnerung.',
            'item_label' => 'Anlage',
            'types' => ['Luftwärmepumpe', 'Gasheizung', 'Ölheizung', 'Solaranlage', 'Klimaanlage', 'Lüftungsanlage', 'Wasserenthärtung', 'Pelletkessel', 'Wärmespeicher', 'Sonstiges'],
            'legal_note' => 'Hinweis: Wartungsdokumentation und Kundeninformation gemäß vertraglichen Vorgaben führen.',
        ];
    }

    public static function getAllEquipment($filters = [], $limit = 50, $offset = 0) {
        $db = db();
        $sql = "SELECT e.*,
                c.company_name, c.first_name, c.last_name, c.email, c.phone,
                TIMESTAMPDIFF(DAY, CURDATE(), e.next_maintenance_date) AS days_until_maintenance
                FROM equipment e
                JOIN customers c ON e.customer_id = c.id
                WHERE 1=1";
        $params = [];
        if (!empty($filters['customer_id'])) {
            $sql .= " AND e.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        if (!empty($filters['project_id']) && db()->columnExists('equipment', 'project_id')) {
            $sql .= ' AND e.project_id = ?';
            $params[] = (int)$filters['project_id'];
        }
        if (!empty($filters['device_type'])) {
            $sql .= " AND e.device_type = ?";
            $params[] = $filters['device_type'];
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $sql .= " AND e.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            $sql .= " AND (e.name LIKE ? OR e.model LIKE ? OR e.serial_number LIKE ? OR c.company_name LIKE ? OR c.last_name LIKE ?)";
            $search = '%' . $filters['search'] . '%';
            $params = array_merge($params, [$search, $search, $search, $search, $search]);
        }
        $sql .= " ORDER BY e.next_maintenance_date IS NULL, e.next_maintenance_date ASC, e.name LIMIT " . intval($limit) . " OFFSET " . intval($offset);
        return $db->fetchAll($sql, $params);
    }

    public static function getEquipmentById($id) {
        $db = db();
        return $db->fetchOne(
            "SELECT e.*, c.company_name, c.first_name, c.last_name, c.email, c.phone, c.salutation
             FROM equipment e
             JOIN customers c ON e.customer_id = c.id
             WHERE e.id = ?",
            [$id]
        );
    }

    public static function createEquipment($data) {
        $db = db();
        $allowed = [
            'customer_id', 'project_id', 'article_id', 'name', 'device_type', 'manufacturer', 'model', 'serial_number',
            'installation_date', 'location', 'warranty_until', 'maintenance_interval_months',
            'last_maintenance_date', 'next_maintenance_date', 'reminder_lead_days', 'default_contact_method',
            'notes', 'status', 'created_by',
        ];
        $data = array_intersect_key($data, array_flip($allowed));
        if (array_key_exists('project_id', $data) && $data['project_id'] !== null && $data['project_id'] !== '') {
            $data['project_id'] = (int)$data['project_id'] ?: null;
        } elseif (array_key_exists('project_id', $data)) {
            $data['project_id'] = null;
        }
        if (!db()->columnExists('equipment', 'project_id')) {
            unset($data['project_id']);
        }
        $interval = max(1, intval($data['maintenance_interval_months'] ?? 12));
        $data['maintenance_interval_months'] = $interval;
        $data['reminder_lead_days'] = max(0, min(366, intval($data['reminder_lead_days'] ?? 14)));
        $data['default_contact_method'] = ($data['default_contact_method'] ?? 'email') === 'phone' ? 'phone' : 'email';
        if (empty($data['article_id'])) {
            unset($data['article_id']);
        }
        if (!empty($data['installation_date'])) {
            $data['next_maintenance_date'] = date('Y-m-d', strtotime($data['installation_date'] . ' +' . $interval . ' months'));
        }
        $data['created_at'] = date('Y-m-d H:i:s');
        $data['updated_at'] = date('Y-m-d H:i:s');

        $id = $db->insert('equipment', $data);
        self::createReminderForEquipment($id, array_merge($data, ['customer_id' => $data['customer_id']]));

        return ['success' => true, 'id' => $id];
    }

    public static function updateEquipment($id, $data) {
        $db = db();
        $allowed = [
            'customer_id', 'project_id', 'article_id', 'name', 'device_type', 'manufacturer', 'model', 'serial_number',
            'installation_date', 'location', 'warranty_until', 'maintenance_interval_months',
            'last_maintenance_date', 'next_maintenance_date', 'reminder_lead_days', 'default_contact_method',
            'notes', 'status',
        ];
        $data = array_intersect_key($data, array_flip($allowed));
        if (array_key_exists('project_id', $data)) {
            $data['project_id'] = ($data['project_id'] === '' || $data['project_id'] === null) ? null : (int)$data['project_id'];
        }
        if (!db()->columnExists('equipment', 'project_id')) {
            unset($data['project_id']);
        }
        if (array_key_exists('article_id', $data) && $data['article_id'] === '') {
            $data['article_id'] = null;
        }
        if (isset($data['customer_id'])) {
            $data['customer_id'] = (int)$data['customer_id'];
        }
        if (isset($data['maintenance_interval_months'])) {
            $data['maintenance_interval_months'] = max(1, intval($data['maintenance_interval_months']));
        }
        if (isset($data['reminder_lead_days'])) {
            $data['reminder_lead_days'] = max(0, min(366, intval($data['reminder_lead_days'])));
        }
        if (isset($data['default_contact_method'])) {
            $data['default_contact_method'] = $data['default_contact_method'] === 'phone' ? 'phone' : 'email';
        }

        if (!empty($data['maintenance_interval_months'])) {
            $equipment = self::getEquipmentById($id);
            $baseDate = $data['last_maintenance_date'] ?? $equipment['last_maintenance_date'] ?? $equipment['installation_date'] ?? null;
            if ($baseDate) {
                $data['next_maintenance_date'] = date('Y-m-d', strtotime(
                    $baseDate . ' +' . intval($data['maintenance_interval_months']) . ' months'
                ));
            }
        }

        $data['updated_at'] = date('Y-m-d H:i:s');
        $db->update('equipment', $data, 'id = ?', [$id]);
        if (isset($data['customer_id'])) {
            $db->update('maintenance_reminders', [
                'customer_id' => (int)$data['customer_id'],
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'equipment_id = ? AND status = ?', [$id, 'pending']);
        }
        self::syncPendingReminderForEquipment($id);

        return ['success' => true];
    }

    public static function deleteEquipment($id) {
        db()->delete('equipment', 'id = ?', [$id]);
        return ['success' => true];
    }

    /**
     * Passt die offene (pending) Erinnerung an geänderte Wartungsdaten an.
     */
    public static function syncPendingReminderForEquipment($equipmentId) {
        $eq = self::getEquipmentById($equipmentId);
        if (!$eq || empty($eq['next_maintenance_date'])) {
            return;
        }
        $db = db();
        $rem = $db->fetchOne(
            "SELECT id FROM maintenance_reminders WHERE equipment_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1",
            [$equipmentId]
        );
        if (!$rem) {
            return;
        }
        $lead = max(0, min(366, intval($eq['reminder_lead_days'] ?? 14)));
        $scheduled = date('Y-m-d', strtotime($eq['next_maintenance_date'] . ' -' . $lead . ' days'));
        $cm = ($eq['default_contact_method'] ?? 'email') === 'phone' ? 'phone' : 'email';
        $db->update('maintenance_reminders', [
            'scheduled_date' => $scheduled,
            'contact_method' => $cm,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$rem['id']]);
    }

    public static function createReminderForEquipment($equipmentId, $equipmentData) {
        $db = db();
        $deviceType = $equipmentData['device_type'] ?? '';
        $template = $db->fetchOne(
            "SELECT * FROM maintenance_templates
             WHERE (device_type = ? OR is_default = 1) AND is_active = 1
             ORDER BY (device_type = ?) DESC, is_default ASC, id DESC LIMIT 1",
            [$deviceType, $deviceType]
        );
        if (!$template && self::getMaintenanceProfile() === 'tile_stone') {
            $template = $db->fetchOne(
                "SELECT * FROM maintenance_templates
                 WHERE is_active = 1
                 ORDER BY id DESC LIMIT 1"
            );
        }

        $nextDate = $equipmentData['next_maintenance_date'] ?? null;
        if (!$nextDate) {
            return null;
        }
        $lead = max(0, min(366, intval($equipmentData['reminder_lead_days'] ?? 14)));
        $scheduledDate = date('Y-m-d', strtotime($nextDate . ' -' . $lead . ' days'));
        $cm = ($equipmentData['default_contact_method'] ?? 'email') === 'phone' ? 'phone' : 'email';

        return $db->insert('maintenance_reminders', [
            'equipment_id' => $equipmentId,
            'customer_id' => $equipmentData['customer_id'],
            'scheduled_date' => $scheduledDate,
            'contact_method' => $cm,
            'template_id' => $template ? $template['id'] : null,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function getPendingReminders($filters = []) {
        $db = db();
        $sql = "SELECT r.*,
                e.name AS equipment_name, e.device_type, e.serial_number, e.installation_date, e.location,
                c.company_name, c.first_name, c.last_name, c.email, c.phone, c.salutation,
                t.name AS template_name, t.subject AS template_subject, t.body AS template_body,
                TIMESTAMPDIFF(DAY, CURDATE(), r.scheduled_date) AS days_overdue
                FROM maintenance_reminders r
                JOIN equipment e ON r.equipment_id = e.id
                JOIN customers c ON r.customer_id = c.id
                LEFT JOIN maintenance_templates t ON r.template_id = t.id
                WHERE 1=1";
        $params = [];
        if (!empty($filters['status'])) {
            $sql .= " AND r.status = ?";
            $params[] = $filters['status'];
        } else {
            $sql .= " AND r.status IN ('pending', 'sent')";
        }
        if (!empty($filters['customer_id'])) {
            $sql .= " AND r.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        if (!empty($filters['equipment_id'])) {
            $sql .= " AND r.equipment_id = ?";
            $params[] = $filters['equipment_id'];
        }
        if (!empty($filters['from_date'])) {
            $sql .= " AND r.scheduled_date >= ?";
            $params[] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $sql .= " AND r.scheduled_date <= ?";
            $params[] = $filters['to_date'];
        }
        $sql .= " ORDER BY r.scheduled_date ASC, r.id DESC";
        if (array_key_exists('limit', $filters) && $filters['limit'] !== null && $filters['limit'] !== '') {
            $lim = max(1, min(500, (int)$filters['limit']));
            $sql .= ' LIMIT ' . $lim;
            if (!empty($filters['offset'])) {
                $sql .= ' OFFSET ' . max(0, (int)$filters['offset']);
            }
        }
        return $db->fetchAll($sql, $params);
    }

    public static function getReminderRowForActions($reminderId) {
        return db()->fetchOne(
            "SELECT r.*,
                    e.name AS equipment_name, e.device_type, e.serial_number, e.installation_date,
                    e.next_maintenance_date, e.location, e.model, e.manufacturer,
                    c.company_name, c.salutation, c.first_name, c.last_name, c.email, c.phone,
                    t.subject AS tmpl_subject, t.body AS tmpl_body, t.name AS tmpl_name
             FROM maintenance_reminders r
             JOIN equipment e ON r.equipment_id = e.id
             JOIN customers c ON r.customer_id = c.id
             LEFT JOIN maintenance_templates t ON r.template_id = t.id
             WHERE r.id = ?",
            [$reminderId]
        );
    }

    public static function sendReminderEmail($reminderId, $customSubject = null, $customBody = null) {
        $reminder = self::getReminderRowForActions($reminderId);
        if (!$reminder) {
            return ['success' => false, 'message' => 'Erinnerung nicht gefunden'];
        }
        if (($reminder['status'] ?? '') !== 'pending') {
            return ['success' => false, 'message' => 'Diese Erinnerung ist nicht mehr offen (bereits E-Mail gesendet oder erledigt).'];
        }
        $company = Settings::getCompanyData();
        $customerName = trim(($reminder['salutation'] ?? '') . ' ' . ($reminder['first_name'] ?? '') . ' ' . ($reminder['last_name'] ?? ''));
        $placeholders = [
            '{customer_name}' => $customerName,
            '{company_name}' => $company['name'] ?? '',
            '{company_phone}' => $company['phone'] ?? '',
            '{company_email}' => $company['email'] ?? '',
            '{company_street}' => $company['street'] ?? '',
            '{company_zip}' => $company['zip'] ?? '',
            '{company_city}' => $company['city'] ?? '',
            '{equipment_name}' => $reminder['equipment_name'] ?? '',
            '{device_type}' => $reminder['device_type'] ?? '',
            '{serial_number}' => $reminder['serial_number'] ?? '',
            '{installation_date}' => !empty($reminder['installation_date']) ? date('d.m.Y', strtotime($reminder['installation_date'])) : '',
            '{next_maintenance_date}' => !empty($reminder['next_maintenance_date']) ? date('d.m.Y', strtotime($reminder['next_maintenance_date'])) : '',
            '{location}' => $reminder['location'] ?? '',
            '{model}' => $reminder['model'] ?? '',
            '{manufacturer}' => $reminder['manufacturer'] ?? '',
        ];
        $subject = $customSubject ?? $reminder['tmpl_subject'] ?? 'Wartungserinnerung';
        $body = $customBody ?? $reminder['tmpl_body'] ?? 'Ihre Wartung steht an.';
        foreach ($placeholders as $key => $value) {
            $subject = str_replace($key, $value, $subject);
            $body = str_replace($key, $value, $body);
        }
        $to = $reminder['email'] ?? '';
        if ($to === '') {
            return ['success' => false, 'message' => 'Keine Kunden-E-Mail hinterlegt'];
        }
        $fromEmail = $company['email'] ?? '';
        if ($fromEmail === '') {
            return ['success' => false, 'message' => 'Bitte Firmen-E-Mail in den Einstellungen hinterlegen'];
        }
        $headers = 'From: ' . self::encodeMailHeaderName($company['name'] ?? 'CRM') . ' <' . $fromEmail . ">\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $headers .= 'Reply-To: ' . $fromEmail . "\r\n";
        $sent = @mail($to, self::encodeMailSubject($subject), $body, $headers);
        $db = db();
        if ($sent) {
            $db->update('maintenance_reminders', [
                'status' => 'sent',
                'email_subject' => $subject,
                'email_body' => $body,
                'email_sent_at' => date('Y-m-d H:i:s'),
                'email_sent_by' => $_SESSION['user_id'] ?? null,
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$reminderId]);
            $db->insert('reminder_logs', [
                'reminder_id' => $reminderId,
                'action' => 'email_sent',
                'action_by' => $_SESSION['user_id'] ?? null,
                'details' => 'E-Mail an ' . $to . ' gesendet: ' . $subject,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            return ['success' => true, 'message' => 'E-Mail erfolgreich gesendet'];
        }
        return ['success' => false, 'message' => 'E-Mail konnte nicht gesendet werden (Server mail()).'];
    }

    private static function encodeMailHeaderName($name) {
        $name = str_replace(["\r", "\n"], '', $name);
        if (preg_match('/[^\x20-\x7E]/', $name)) {
            return '=?UTF-8?B?' . base64_encode($name) . '?=';
        }
        return $name;
    }

    private static function encodeMailSubject($subject) {
        $subject = str_replace(["\r", "\n"], '', $subject);
        if (preg_match('/[^\x20-\x7E]/', $subject)) {
            return '=?UTF-8?B?' . base64_encode($subject) . '?=';
        }
        return $subject;
    }

    public static function markReminderCalled($reminderId, $notes = '') {
        $db = db();
        $db->update('maintenance_reminders', [
            'status' => 'completed',
            'phone_called_at' => date('Y-m-d H:i:s'),
            'phone_called_by' => $_SESSION['user_id'] ?? null,
            'phone_notes' => $notes,
            'completed_at' => date('Y-m-d H:i:s'),
            'completed_by' => $_SESSION['user_id'] ?? null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$reminderId]);
        $db->insert('reminder_logs', [
            'reminder_id' => $reminderId,
            'action' => 'phone_called',
            'action_by' => $_SESSION['user_id'] ?? null,
            'details' => 'Telefonat: ' . $notes,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return ['success' => true];
    }

    public static function completeReminder($reminderId) {
        $db = db();
        $db->update('maintenance_reminders', [
            'status' => 'completed',
            'completed_at' => date('Y-m-d H:i:s'),
            'completed_by' => $_SESSION['user_id'] ?? null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$reminderId]);
        $db->insert('reminder_logs', [
            'reminder_id' => $reminderId,
            'action' => 'completed',
            'action_by' => $_SESSION['user_id'] ?? null,
            'details' => 'Erinnerung als abgeschlossen markiert',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return ['success' => true];
    }

    public static function skipReminder($reminderId) {
        db()->update('maintenance_reminders', [
            'status' => 'skipped',
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$reminderId]);
        return ['success' => true];
    }

    public static function getTemplates($deviceType = null) {
        $db = db();
        if ($deviceType) {
            return $db->fetchAll(
                "SELECT * FROM maintenance_templates WHERE (device_type = ? OR is_default = 1) AND is_active = 1 ORDER BY is_default, name",
                [$deviceType]
            );
        }
        return $db->fetchAll("SELECT * FROM maintenance_templates WHERE is_active = 1 ORDER BY device_type, name");
    }

    public static function getTemplateById($id) {
        return db()->fetchOne("SELECT * FROM maintenance_templates WHERE id = ?", [$id]);
    }

    public static function saveTemplate($data, $id = null) {
        $db = db();
        $data['updated_at'] = date('Y-m-d H:i:s');
        if ($id) {
            $db->update('maintenance_templates', $data, 'id = ?', [$id]);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $id = $db->insert('maintenance_templates', $data);
        }
        return ['success' => true, 'id' => $id];
    }

    /**
     * Anzahl offener Wartungserinnerungen, die heute fällig oder überfällig sind (für Navigations-Badge).
     */
    public static function getNavigationDueCount() {
        if (!function_exists('db')) {
            return 0;
        }
        try {
            $db = db();
            if (!$db->tableExists('maintenance_reminders')) {
                return 0;
            }
            $row = $db->fetchOne(
                "SELECT COUNT(*) AS count FROM maintenance_reminders
                 WHERE status IN ('pending', 'sent') AND scheduled_date <= CURDATE()"
            );
            return (int)($row['count'] ?? 0);
        } catch (Throwable $e) {
            return 0;
        }
    }

    public static function getDashboardStats() {
        $db = db();
        $stats = [
            'today' => 0,
            'overdue' => 0,
            'this_week' => 0,
            'active_equipment' => 0,
            'by_type' => [],
        ];
        try {
            if ($db->tableExists('maintenance_reminders')) {
                $stats['today'] = (int)($db->fetchOne(
                    "SELECT COUNT(*) AS count FROM maintenance_reminders
                     WHERE scheduled_date = CURDATE() AND status IN ('pending', 'sent')"
                )['count'] ?? 0);
                $stats['overdue'] = (int)($db->fetchOne(
                    "SELECT COUNT(*) AS count FROM maintenance_reminders
                     WHERE scheduled_date < CURDATE() AND status = 'pending'"
                )['count'] ?? 0);
                $stats['this_week'] = (int)($db->fetchOne(
                    "SELECT COUNT(*) AS count FROM maintenance_reminders
                     WHERE scheduled_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
                     AND status IN ('pending', 'sent')"
                )['count'] ?? 0);
            }
            if ($db->tableExists('equipment')) {
                $stats['active_equipment'] = (int)($db->fetchOne(
                    "SELECT COUNT(*) AS count FROM equipment WHERE status = 'active'"
                )['count'] ?? 0);
                $stats['by_type'] = $db->fetchAll(
                    "SELECT device_type, COUNT(*) AS count FROM equipment WHERE status = 'active' GROUP BY device_type ORDER BY count DESC"
                );
            }
        } catch (Throwable $e) {
            // Dashboard: bei DB-Fehler neutrale Nullwerte
        }
        return $stats;
    }

    public static function getDeviceTypes() {
        return db()->fetchAll("SELECT DISTINCT device_type FROM equipment WHERE status = 'active' ORDER BY device_type");
    }
}
