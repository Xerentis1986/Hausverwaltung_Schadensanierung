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
        if ($profile === 'fensterbau') {
            return [
                'key' => 'fensterbau',
                'module_title' => 'Fenster- & Türenwartung',
                'module_subtitle' => 'Fenster, Türen, Beschläge und Montageobjekte – Intervalle, Protokolle und Serviceverträge.',
                'equipment_title' => 'Fenster, Türen & Montageobjekte',
                'equipment_subtitle' => 'Objekte nach Gebäudeart mit Wartungsintervall, Beschlags-/Dichtungspflege und Erinnerungen.',
                'item_label' => 'Objekt',
                'item_label_plural' => 'Objekte',
                'list_label' => 'Objektliste',
                'type_label' => 'Gebäudeart *',
                'name_placeholder' => 'z. B. EFH Musterstraße 12 – Fenster/Türen',
                'show_manufacturer_fields' => true,
                'show_pool_fields' => false,
                'types' => [
                    'Privat EFH',
                    'Privat MFH',
                    'Reihenhaus',
                    'Doppelhaus',
                    'Mehrpartienhaus',
                    'Genossenschaft',
                    'Gemeindebau',
                    'Gewerbe / Büro',
                    'Hotel / Gastronomie',
                    'Öffentliche Einrichtung',
                    'Sonstiges',
                ],
                'service_types' => [
                    'routine' => 'Regelwartung Fenster/Türen',
                    'hardware' => 'Beschlagspflege / Nachjustierung',
                    'seals' => 'Dichtungsprüfung',
                    'glass' => 'Glas- & Rahmenkontrolle',
                    'montage' => 'Montage-Nachsorge',
                    'repair' => 'Reparatur / Störung',
                ],
                'interval_presets' => [
                    ['months' => 6, 'label' => 'Halbjährlich (6 Mon.)'],
                    ['months' => 12, 'label' => 'Jährlich (12 Mon.)'],
                    ['months' => 24, 'label' => 'Alle 2 Jahre'],
                ],
                'checklists' => [
                    'routine' => [
                        'Gängigkeit / Leichtgängigkeit geprüft',
                        'Beschläge geschmiert und nachgestellt',
                        'Dichtungen auf Risse, Versprödung und Sitz geprüft',
                        'Entwässerungsschlitze / Entwässerung frei',
                        'Rahmen, Flügel und Glas auf Schäden geprüft',
                        'Anschlussfugen / Montagefugen kontrolliert',
                        'Schließfunktion / Verriegelung getestet',
                        'Kunde über Pflege- und Bedienhinweise informiert',
                    ],
                    'hardware' => [
                        'Beschläge gereinigt und geschmiert',
                        'Schließblech / Riegel nachjustiert',
                        'Bandseitige Einstellung geprüft',
                        'Griff / Getriebe Funktionstest',
                        'Verschleißteile dokumentiert / empfohlen',
                        'Kunde über Bedienung informiert',
                    ],
                    'seals' => [
                        'Dichtprofile auf Vollständigkeit geprüft',
                        'Elastizität / Anpressung kontrolliert',
                        'Ecken und Stoßstellen geprüft',
                        'Empfehlung zu Austausch / Pflege dokumentiert',
                        'Zugluft / Schlagregendichtheit besprochen',
                    ],
                    'glass' => [
                        'Scheiben auf Risse / Kratzer / Kondensat geprüft',
                        'Glasleisten und Versiegelung kontrolliert',
                        'Abstandhalter / Randverbund Sichtprüfung',
                        'Rahmenecken und Oberflächen geprüft',
                        'Reinigungs- und Pflegehinweise übergeben',
                    ],
                    'montage' => [
                        'Einbauzustand und Lot-/Waagerecht geprüft',
                        'Befestigungen und Lastabtragung kontrolliert',
                        'Anschluss an Mauerwerk / Fassade geprüft',
                        'Dampf-/Schlagregendichtung kontrolliert',
                        'Nachjustierung durchgeführt / empfohlen',
                        'Abnahmehinweise an Kunden übergeben',
                    ],
                    'repair' => [
                        'Störung / Mangel dokumentiert',
                        'Ursache identifiziert',
                        'Reparatur durchgeführt',
                        'Funktionstest nach Reparatur',
                        'Ersatzteile verbaut / bestellt',
                        'Kunde informiert',
                    ],
                ],
                'legal_note' => 'Hinweis AT: Wartungs- und Montageprotokolle führen; Herstellervorgaben zu Beschlägen/Verglasung beachten. Dokumentation von Hinweis- und Warnpflichten nach ABGB (§ 1168a) sowie vertraglich vereinbarter ÖNORM empfohlen.',
            ];
        }
        if ($profile === 'pool') {
            return [
                'key' => 'pool',
                'module_title' => 'Pool-Wartungsmanagement',
                'module_subtitle' => 'Schwimmbäder, Technik und Wasserpflege – Erinnerungen, Wartungsprotokolle und Kundenkontakt.',
                'equipment_title' => 'Pools & Anlagentechnik',
                'equipment_subtitle' => 'Becken, Filter, Pumpen und Zusatztechnik mit Intervallen, Wasserwerten und Folgeerinnerungen.',
                'item_label' => 'Pool / Anlage',
                'item_label_plural' => 'Pools / Anlagen',
                'list_label' => 'Anlagenliste',
                'type_label' => 'Anlagentyp *',
                'name_placeholder' => 'z. B. Familienpool Garten – 8×4 m',
                'show_manufacturer_fields' => true,
                'show_pool_fields' => true,
                'types' => [
                    'Schwimmbecken (Ganzjährig)',
                    'Schwimmbecken (Saison)',
                    'Whirlpool / Spa',
                    'Filteranlage',
                    'Umwälzpumpe',
                    'Salzelektrolyse',
                    'Chlorinator / Dosierung',
                    'Wärmepumpe Pool',
                    'Poolroboter / Reinigung',
                    'Gegenstromanlage',
                    'Überlaufrinne / Skimmer',
                    'Poolabdeckung / Rollladen',
                    'Sonstiges',
                ],
                'pool_types' => [
                    'skimmer' => 'Skimmerbecken',
                    'overflow' => 'Überlaufbecken',
                    'natural' => 'Naturpool / Biotop',
                    'indoor' => 'Hallenbad',
                ],
                'water_care_systems' => [
                    'chlor' => 'Chlor / Tabs',
                    'salt_electrolysis' => 'Salzelektrolyse',
                    'ozone' => 'Ozon',
                    'bromine' => 'Brom',
                    'natural' => 'Bio / ohne Chlor',
                ],
                'season_modes' => [
                    'year_round' => 'Ganzjährig in Betrieb',
                    'seasonal' => 'Saisonbetrieb (Sommer)',
                ],
                'service_types' => [
                    'routine' => 'Regelwartung',
                    'spring_startup' => 'Frühjahrs-Inbetriebnahme',
                    'winterize' => 'Winterfeststellung',
                    'water_analysis' => 'Wasseranalyse',
                    'repair' => 'Reparatur / Störung',
                ],
                'interval_presets' => [
                    ['months' => 3, 'label' => 'Quartalsweise (3 Mon.)'],
                    ['months' => 6, 'label' => 'Halbjährlich (6 Mon.)'],
                    ['months' => 12, 'label' => 'Jährlich (12 Mon.)'],
                ],
                'checklists' => [
                    'routine' => [
                        'Wasserwerte messen (pH, freies Chlor)',
                        'Skimmerkorb / Siebe reinigen',
                        'Filterdruck prüfen / ggf. rückspülen',
                        'Pumpenvorlage / Dichtungen kontrollieren',
                        'Boden und Wandlinie sichtprüfen',
                        'Technikraum / Elektroanschlüsse prüfen',
                        'Dosieranlage / Salzgehalt prüfen',
                        'Kunde über Pflegehinweise informiert',
                    ],
                    'spring_startup' => [
                        'Poolabdeckung demontiert und gelagert',
                        'Becken gereinigt und gefüllt',
                        'Technik in Betrieb genommen',
                        'Filteranlage rückgespült / vorgefiltert',
                        'Wasserwerte eingestellt (pH, Chlor, TA)',
                        'Undichtigkeiten / Leitungen geprüft',
                        'Winterstopfen / Armaturen entfernt',
                        'Kunde zur Saisoneröffnung informiert',
                    ],
                    'winterize' => [
                        'Wasserstand angepasst / Leitungen entleert',
                        'Frostschutz / Winterchemie dosiert',
                        'Technik winterfest geschaltet',
                        'Poolabdeckung montiert',
                        'Pumpen / Filter entleert oder geschützt',
                        'Dosieranlage stillgelegt',
                        'Elektroanschlüsse gesichert',
                        'Winterfeststellungs-Protokoll übergeben',
                    ],
                    'water_analysis' => [
                        'pH-Wert gemessen und dokumentiert',
                        'Freies Chlor gemessen',
                        'Gesamtalkalität (TA) geprüft',
                        'Stabilisator (CYA) geprüft',
                        'Wassertemperatur dokumentiert',
                        'Dosierung / Korrektur empfohlen',
                    ],
                    'repair' => [
                        'Störung / Mangel dokumentiert',
                        'Ursache identifiziert',
                        'Reparatur durchgeführt',
                        'Funktionstest nach Reparatur',
                        'Ersatzteile verbaut / bestellt',
                        'Kunde informiert',
                    ],
                ],
                'legal_note' => 'Hinweis: Wartungs- und Wasserwerte-Protokolle dokumentieren, Sicherheits- und Betriebshinweise des Herstellers beachten. Bei öffentlichen Pools zusätzliche behördliche Vorgaben einhalten.',
            ];
        }
        if ($profile === 'tile_stone') {
            return [
                'key' => 'tile_stone',
                'module_title' => 'Wartungsmanagement Fliesen/Stein',
                'module_subtitle' => 'Regelmäßige Prüfung von Fugen, Abdichtungen und Natursteinoberflächen inkl. Wartungsdokumentation.',
                'equipment_title' => 'Wartungsobjekte Fliesen/Stein',
                'equipment_subtitle' => 'Beläge, Fugen und Abdichtungsbereiche mit Intervallen und Folgeerinnerungen.',
                'item_label' => 'Wartungsobjekt',
                'item_label_plural' => 'Wartungsobjekte',
                'list_label' => 'Objektliste',
                'type_label' => 'Objekttyp *',
                'name_placeholder' => 'z. B. Silikonfuge Dusche OG',
                'show_manufacturer_fields' => false,
                'show_pool_fields' => false,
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
            'item_label_plural' => 'Anlagen',
            'list_label' => 'Anlagenliste',
            'type_label' => 'Gerätetyp *',
            'name_placeholder' => 'z. B. Luft-Wärmepumpe Außeneinheit',
            'show_manufacturer_fields' => true,
            'show_pool_fields' => false,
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
        $orderSql = (isset($filters['order_sql']) && is_string($filters['order_sql']) && $filters['order_sql'] !== '')
            ? $filters['order_sql']
            : 'e.next_maintenance_date IS NULL, e.next_maintenance_date ASC, e.name';
        $sql .= " ORDER BY {$orderSql} LIMIT " . intval($limit) . " OFFSET " . intval($offset);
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
            'installation_date', 'location', 'pool_type', 'pool_volume_m3', 'water_care_system', 'season_mode',
            'warranty_until', 'maintenance_interval_months',
            'last_maintenance_date', 'next_maintenance_date', 'reminder_lead_days', 'default_contact_method',
            'notes', 'status', 'created_by',
        ];
        $data = array_intersect_key($data, array_flip($allowed));
        foreach (['pool_type', 'water_care_system', 'season_mode'] as $poolCol) {
            if (!db()->columnExists('equipment', $poolCol)) {
                unset($data[$poolCol]);
            }
        }
        if (array_key_exists('pool_volume_m3', $data) && !db()->columnExists('equipment', 'pool_volume_m3')) {
            unset($data['pool_volume_m3']);
        }
        if (array_key_exists('pool_volume_m3', $data) && $data['pool_volume_m3'] !== null && $data['pool_volume_m3'] !== '') {
            $data['pool_volume_m3'] = round((float) $data['pool_volume_m3'], 2);
        } elseif (array_key_exists('pool_volume_m3', $data)) {
            $data['pool_volume_m3'] = null;
        }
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
            'installation_date', 'location', 'pool_type', 'pool_volume_m3', 'water_care_system', 'season_mode',
            'warranty_until', 'maintenance_interval_months',
            'last_maintenance_date', 'next_maintenance_date', 'reminder_lead_days', 'default_contact_method',
            'notes', 'status',
        ];
        $data = array_intersect_key($data, array_flip($allowed));
        foreach (['pool_type', 'water_care_system', 'season_mode'] as $poolCol) {
            if (!db()->columnExists('equipment', $poolCol)) {
                unset($data[$poolCol]);
            }
        }
        if (array_key_exists('pool_volume_m3', $data) && !db()->columnExists('equipment', 'pool_volume_m3')) {
            unset($data['pool_volume_m3']);
        }
        if (array_key_exists('pool_volume_m3', $data)) {
            $data['pool_volume_m3'] = ($data['pool_volume_m3'] === '' || $data['pool_volume_m3'] === null)
                ? null
                : round((float) $data['pool_volume_m3'], 2);
        }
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
        if (!$template && in_array(self::getMaintenanceProfile(), ['tile_stone', 'pool', 'fensterbau'], true)) {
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
        require_once dirname(__DIR__) . '/crm_suite/crm_mailer.class.php';
        $mailResult = CrmMailer::send($to, $subject, $body, $company);
        $sent = !empty($mailResult['ok']) && !empty($mailResult['sent']);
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
        return ['success' => false, 'message' => (string) ($mailResult['message'] ?? 'E-Mail konnte nicht gesendet werden.')];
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

    /**
     * Wartung durchführen: Protokoll speichern, Anlage aktualisieren, Folgeerinnerung anlegen.
     *
     * @param array<string,mixed> $data
     */
    public static function recordServiceLog(array $data) {
        if (!db()->tableExists('maintenance_service_logs')) {
            return ['success' => false, 'message' => 'Wartungsprotokolle sind noch nicht verfügbar (DB-Update 2.33.0 ausführen).'];
        }

        $equipmentId = (int) ($data['equipment_id'] ?? 0);
        $equipment = self::getEquipmentById($equipmentId);
        if (!$equipment) {
            return ['success' => false, 'message' => 'Anlage nicht gefunden'];
        }

        $serviceType = trim((string) ($data['service_type'] ?? 'routine'));
        $profile = self::getProfileConfig();
        $allowedTypes = array_keys($profile['service_types'] ?? ['routine' => 'Regelwartung']);
        if (!in_array($serviceType, $allowedTypes, true)) {
            $serviceType = 'routine';
        }

        $performedAt = !empty($data['performed_at']) ? (string) $data['performed_at'] : date('Y-m-d');
        $checklist = $data['checklist'] ?? [];
        if (!is_array($checklist)) {
            $checklist = [];
        }
        $checklist = array_values(array_filter(array_map('strval', $checklist)));

        $db = db();
        $reminderId = !empty($data['reminder_id']) ? (int) $data['reminder_id'] : null;
        if (!$reminderId) {
            $pendingRem = $db->fetchOne(
                "SELECT id FROM maintenance_reminders WHERE equipment_id = ? AND status IN ('pending','sent') ORDER BY id DESC LIMIT 1",
                [$equipmentId]
            );
            if ($pendingRem) {
                $reminderId = (int) $pendingRem['id'];
            }
        }

        $logRow = [
            'equipment_id' => $equipmentId,
            'customer_id' => (int) $equipment['customer_id'],
            'reminder_id' => $reminderId ?: null,
            'service_type' => $serviceType,
            'performed_at' => $performedAt,
            'performed_by' => $_SESSION['user_id'] ?? null,
            'ph_value' => self::nullableDecimal($data['ph_value'] ?? null, 2),
            'free_chlorine' => self::nullableDecimal($data['free_chlorine'] ?? null, 2),
            'total_alkalinity' => self::nullableInt($data['total_alkalinity'] ?? null),
            'cyanuric_acid' => self::nullableInt($data['cyanuric_acid'] ?? null),
            'water_temp_c' => self::nullableDecimal($data['water_temp_c'] ?? null, 1),
            'checklist_json' => $checklist !== [] ? json_encode($checklist, JSON_UNESCAPED_UNICODE) : null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'customer_notified' => !empty($data['customer_notified']) ? 1 : 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $logId = $db->insert('maintenance_service_logs', $logRow);

        $interval = max(1, (int) ($equipment['maintenance_interval_months'] ?? 12));
        $nextDate = date('Y-m-d', strtotime($performedAt . ' +' . $interval . ' months'));

        self::updateEquipment($equipmentId, [
            'last_maintenance_date' => $performedAt,
            'next_maintenance_date' => $nextDate,
        ]);

        if ($reminderId) {
            $rem = $db->fetchOne('SELECT id, status FROM maintenance_reminders WHERE id = ? AND equipment_id = ?', [$reminderId, $equipmentId]);
            if ($rem && in_array($rem['status'], ['pending', 'sent'], true)) {
                $db->update('maintenance_reminders', [
                    'status' => 'completed',
                    'completed_at' => date('Y-m-d H:i:s'),
                    'completed_by' => $_SESSION['user_id'] ?? null,
                    'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
                    'updated_at' => date('Y-m-d H:i:s'),
                ], 'id = ?', [$reminderId]);
                $db->insert('reminder_logs', [
                    'reminder_id' => $reminderId,
                    'action' => 'service_completed',
                    'action_by' => $_SESSION['user_id'] ?? null,
                    'details' => 'Wartung protokolliert (Protokoll #' . $logId . ')',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }

        $fresh = self::getEquipmentById($equipmentId);
        if ($fresh) {
            self::createReminderForEquipment($equipmentId, $fresh);
        }

        return ['success' => true, 'id' => $logId, 'next_maintenance_date' => $nextDate];
    }

    public static function getServiceLogs(array $filters = [], $limit = 50, $offset = 0) {
        if (!db()->tableExists('maintenance_service_logs')) {
            return [];
        }
        $sql = "SELECT l.*,
                e.name AS equipment_name, e.device_type,
                c.company_name, c.first_name, c.last_name
                FROM maintenance_service_logs l
                JOIN equipment e ON l.equipment_id = e.id
                JOIN customers c ON l.customer_id = c.id
                WHERE 1=1";
        $params = [];
        if (!empty($filters['equipment_id'])) {
            $sql .= ' AND l.equipment_id = ?';
            $params[] = (int) $filters['equipment_id'];
        }
        if (!empty($filters['customer_id'])) {
            $sql .= ' AND l.customer_id = ?';
            $params[] = (int) $filters['customer_id'];
        }
        if (!empty($filters['service_type'])) {
            $sql .= ' AND l.service_type = ?';
            $params[] = $filters['service_type'];
        }
        $sql .= ' ORDER BY l.performed_at DESC, l.id DESC LIMIT ' . max(1, min(500, (int) $limit));
        $sql .= ' OFFSET ' . max(0, (int) $offset);
        return db()->fetchAll($sql, $params);
    }

    public static function getServiceLogById($id) {
        if (!db()->tableExists('maintenance_service_logs')) {
            return null;
        }
        return db()->fetchOne(
            "SELECT l.*,
                    e.name AS equipment_name, e.device_type, e.location, e.pool_volume_m3,
                    c.company_name, c.first_name, c.last_name, c.email, c.phone,
                    c.street, c.zip_code, c.city,
                    u.username AS performed_by_name
             FROM maintenance_service_logs l
             JOIN equipment e ON l.equipment_id = e.id
             JOIN customers c ON l.customer_id = c.id
             LEFT JOIN users u ON l.performed_by = u.id
             WHERE l.id = ?",
            [(int) $id]
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function updateServiceLog($id, array $data) {
        if (!db()->tableExists('maintenance_service_logs')) {
            return ['success' => false, 'message' => 'Wartungsprotokolle sind noch nicht verfügbar.'];
        }

        $logId = (int) $id;
        $existing = self::getServiceLogById($logId);
        if (!$existing) {
            return ['success' => false, 'message' => 'Wartungsprotokoll nicht gefunden'];
        }

        $serviceType = trim((string) ($data['service_type'] ?? $existing['service_type']));
        $profile = self::getProfileConfig();
        $allowedTypes = array_keys($profile['service_types'] ?? ['routine' => 'Regelwartung']);
        if (!in_array($serviceType, $allowedTypes, true)) {
            $serviceType = (string) $existing['service_type'];
        }

        $checklist = $data['checklist'] ?? [];
        if (!is_array($checklist)) {
            $checklist = [];
        }
        $checklist = array_values(array_filter(array_map('strval', $checklist)));

        $performedAt = !empty($data['performed_at']) ? (string) $data['performed_at'] : (string) $existing['performed_at'];

        db()->update('maintenance_service_logs', [
            'service_type' => $serviceType,
            'performed_at' => $performedAt,
            'ph_value' => self::nullableDecimal($data['ph_value'] ?? null, 2),
            'free_chlorine' => self::nullableDecimal($data['free_chlorine'] ?? null, 2),
            'total_alkalinity' => self::nullableInt($data['total_alkalinity'] ?? null),
            'cyanuric_acid' => self::nullableInt($data['cyanuric_acid'] ?? null),
            'water_temp_c' => self::nullableDecimal($data['water_temp_c'] ?? null, 1),
            'checklist_json' => $checklist !== [] ? json_encode($checklist, JSON_UNESCAPED_UNICODE) : null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'customer_notified' => !empty($data['customer_notified']) ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$logId]);

        self::syncEquipmentMaintenanceDates((int) $existing['equipment_id']);

        return ['success' => true, 'id' => $logId];
    }

    public static function deleteServiceLog($id) {
        if (!db()->tableExists('maintenance_service_logs')) {
            return ['success' => false, 'message' => 'Wartungsprotokolle sind noch nicht verfügbar.'];
        }

        $logId = (int) $id;
        $existing = self::getServiceLogById($logId);
        if (!$existing) {
            return ['success' => false, 'message' => 'Wartungsprotokoll nicht gefunden'];
        }

        $equipmentId = (int) $existing['equipment_id'];
        db()->delete('maintenance_service_logs', 'id = ?', [$logId]);
        self::syncEquipmentMaintenanceDates($equipmentId);

        return ['success' => true];
    }

    private static function syncEquipmentMaintenanceDates($equipmentId) {
        $equipmentId = (int) $equipmentId;
        $equipment = self::getEquipmentById($equipmentId);
        if (!$equipment) {
            return;
        }

        $latest = db()->fetchOne(
            'SELECT performed_at FROM maintenance_service_logs WHERE equipment_id = ? ORDER BY performed_at DESC, id DESC LIMIT 1',
            [$equipmentId]
        );

        if (!$latest) {
            self::updateEquipment($equipmentId, [
                'last_maintenance_date' => null,
            ]);
            return;
        }

        $interval = max(1, (int) ($equipment['maintenance_interval_months'] ?? 12));
        $lastDate = (string) $latest['performed_at'];
        $nextDate = date('Y-m-d', strtotime($lastDate . ' +' . $interval . ' months'));
        self::updateEquipment($equipmentId, [
            'last_maintenance_date' => $lastDate,
            'next_maintenance_date' => $nextDate,
        ]);
    }

    public static function getChecklistForServiceType($serviceType) {
        $profile = self::getProfileConfig();
        $lists = $profile['checklists'] ?? [];
        if (isset($lists[$serviceType]) && is_array($lists[$serviceType])) {
            return $lists[$serviceType];
        }
        return $lists['routine'] ?? [];
    }

    private static function nullableDecimal($value, $decimals = 2) {
        if ($value === null || $value === '') {
            return null;
        }
        return round((float) $value, $decimals);
    }

    private static function nullableInt($value) {
        if ($value === null || $value === '') {
            return null;
        }
        return (int) $value;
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
     * Sorgt für profilbezogene Standardvorlagen (ohne Duplikate).
     */
    public static function ensureProfileTemplates(): void {
        // Fenestria-Standard: Fensterbau/Montage, sofern noch kein anderes Branchenprofil gewählt.
        $storedProfile = Settings::get('maintenance_profile', null);
        if ($storedProfile === null || $storedProfile === '' || $storedProfile === 'installer') {
            Settings::set('maintenance_profile', 'fensterbau');
        }

        $profile = self::getMaintenanceProfile();
        if ($profile === 'fensterbau') {
            self::ensureFensterbauProfileTemplates();
            return;
        }
        if ($profile === 'pool') {
            self::ensurePoolProfileTemplates();
            return;
        }
        if ($profile !== 'tile_stone') {
            return;
        }

        $templates = [
            [
                'name' => 'Wartung Fliesenleger',
                'device_type' => 'Fliesenleger',
                'subject' => 'Wartungserinnerung Fliesen/Fugen – {next_maintenance_date}',
                'body' => "Guten Tag {customer_name},\n\n"
                    . "wir erinnern Sie an die bevorstehende Wartung Ihrer Fliesen-/Fugenbereiche am {next_maintenance_date}.\n\n"
                    . "Wartungsobjekt: {equipment_name}\n"
                    . "Kategorie: {device_type}\n"
                    . "Standort: {location}\n\n"
                    . "Im Zuge der Wartung prüfen wir u. a. Fugen, Abdichtungen und den Zustand der Oberflächen.\n"
                    . "Bitte geben Sie uns kurz Bescheid, ob der Termin für Sie passt.\n\n"
                    . "Freundliche Grüße\n"
                    . "{company_name}\n"
                    . "Tel.: {company_phone}\n"
                    . "E-Mail: {company_email}",
                'is_default' => 0,
                'is_active' => 1,
            ],
            [
                'name' => 'Wartung Steinmetz',
                'device_type' => 'Steinmetz',
                'subject' => 'Wartungserinnerung Naturstein – {next_maintenance_date}',
                'body' => "Guten Tag {customer_name},\n\n"
                    . "hiermit erinnern wir Sie an die anstehende Wartung Ihres Natursteinbereichs am {next_maintenance_date}.\n\n"
                    . "Wartungsobjekt: {equipment_name}\n"
                    . "Kategorie: {device_type}\n"
                    . "Standort: {location}\n\n"
                    . "Bei der Wartung werden Oberfläche, Fugen und sensible Bereiche kontrolliert sowie Pflegehinweise abgestimmt.\n"
                    . "Bitte bestätigen Sie uns kurz den Wartungstermin.\n\n"
                    . "Freundliche Grüße\n"
                    . "{company_name}\n"
                    . "Tel.: {company_phone}\n"
                    . "E-Mail: {company_email}",
                'is_default' => 0,
                'is_active' => 1,
            ],
        ];

        $db = db();
        foreach ($templates as $tpl) {
            $existing = $db->fetchOne(
                "SELECT id FROM maintenance_templates WHERE name = ? AND COALESCE(device_type, '') = ? LIMIT 1",
                [$tpl['name'], (string)($tpl['device_type'] ?? '')]
            );
            if ($existing) {
                self::saveTemplate($tpl, (int)$existing['id']);
            } else {
                self::saveTemplate($tpl, null);
            }
        }
    }

    private static function ensureFensterbauProfileTemplates(): void {
        $templates = [
            [
                'name' => 'Fenster-/Türen-Wartung',
                'device_type' => '',
                'subject' => 'Wartungstermin Fenster/Türen – {next_maintenance_date}',
                'body' => "Guten Tag {customer_name},\n\n"
                    . "wir erinnern Sie an die anstehende Wartung Ihrer Fenster/Türen (Termin: {next_maintenance_date}).\n\n"
                    . "Objekt: {equipment_name}\n"
                    . "Gebäudeart: {device_type}\n"
                    . "Standort: {location}\n\n"
                    . "Im Rahmen der Wartung prüfen wir Gängigkeit, Beschläge, Dichtungen und den Zustand von Rahmen und Glas.\n"
                    . "Bitte geben Sie uns kurz Bescheid, wann ein Termin für Sie passt.\n\n"
                    . "Freundliche Grüße\n"
                    . "{company_name}\n"
                    . "Tel.: {company_phone}\n"
                    . "E-Mail: {company_email}",
                'is_default' => 1,
                'is_active' => 1,
            ],
            [
                'name' => 'Beschlagspflege',
                'device_type' => '',
                'subject' => 'Beschlagspflege / Nachjustierung – {next_maintenance_date}',
                'body' => "Guten Tag {customer_name},\n\n"
                    . "für Ihr Objekt {equipment_name} steht die Beschlagspflege / Nachjustierung an ({next_maintenance_date}).\n\n"
                    . "Standort: {location}\n\n"
                    . "Wir schmieren und stellen die Beschläge nach und prüfen die Schließfunktion.\n"
                    . "Bitte bestätigen Sie uns einen passenden Termin.\n\n"
                    . "Freundliche Grüße\n"
                    . "{company_name}\n"
                    . "Tel.: {company_phone}",
                'is_default' => 0,
                'is_active' => 1,
            ],
            [
                'name' => 'Montage-Nachsorge',
                'device_type' => '',
                'subject' => 'Montage-Nachsorge – Termin {next_maintenance_date}',
                'body' => "Guten Tag {customer_name},\n\n"
                    . "wir möchten die Montage-Nachsorge für {equipment_name} am {next_maintenance_date} mit Ihnen abstimmen.\n\n"
                    . "Standort: {location}\n\n"
                    . "Dabei prüfen wir Einbauzustand, Anschlüsse und führen bei Bedarf eine Nachjustierung durch.\n"
                    . "Bitte melden Sie sich zur Terminvereinbarung.\n\n"
                    . "Freundliche Grüße\n"
                    . "{company_name}\n"
                    . "Tel.: {company_phone}",
                'is_default' => 0,
                'is_active' => 1,
            ],
        ];

        $db = db();
        foreach ($templates as $tpl) {
            $existing = $db->fetchOne(
                'SELECT id FROM maintenance_templates WHERE name = ? LIMIT 1',
                [$tpl['name']]
            );
            if ($existing) {
                self::saveTemplate($tpl, (int) $existing['id']);
            } else {
                self::saveTemplate($tpl, null);
            }
        }
    }

    private static function ensurePoolProfileTemplates(): void {
        $templates = [
            [
                'name' => 'Pool Regelwartung',
                'device_type' => 'Schwimmbecken (Ganzjährig)',
                'subject' => 'Pool-Wartungstermin – {next_maintenance_date}',
                'body' => "Guten Tag {customer_name},\n\n"
                    . "wir möchten Sie an die anstehende Wartung Ihres Pools erinnern (Termin: {next_maintenance_date}).\n\n"
                    . "Pool / Anlage: {equipment_name}\n"
                    . "Typ: {device_type}\n"
                    . "Standort: {location}\n\n"
                    . "Im Rahmen der Wartung prüfen wir Technik, Filter und Wasserwerte und stimmen die Pflege mit Ihnen ab.\n"
                    . "Bitte geben Sie uns kurz Bescheid, wann ein Termin für Sie passt.\n\n"
                    . "Freundliche Grüße\n"
                    . "{company_name}\n"
                    . "Tel.: {company_phone}\n"
                    . "E-Mail: {company_email}",
                'is_default' => 1,
                'is_active' => 1,
            ],
            [
                'name' => 'Pool Frühjahrs-Inbetriebnahme',
                'device_type' => 'Schwimmbecken (Saison)',
                'subject' => 'Frühjahrs-Inbetriebnahme Ihres Pools – {next_maintenance_date}',
                'body' => "Guten Tag {customer_name},\n\n"
                    . "die Saison steht bevor – wir planen die Inbetriebnahme Ihres Pools für {next_maintenance_date}.\n\n"
                    . "Pool: {equipment_name}\n"
                    . "Standort: {location}\n\n"
                    . "Wir bereiten Becken, Technik und Wasserwerte für den Sommerbetrieb vor.\n"
                    . "Bitte bestätigen Sie uns einen passenden Termin.\n\n"
                    . "Freundliche Grüße\n"
                    . "{company_name}\n"
                    . "Tel.: {company_phone}",
                'is_default' => 0,
                'is_active' => 1,
            ],
            [
                'name' => 'Pool Winterfeststellung',
                'device_type' => 'Schwimmbecken (Saison)',
                'subject' => 'Winterfeststellung Pool – Termin {next_maintenance_date}',
                'body' => "Guten Tag {customer_name},\n\n"
                    . "wir erinnern Sie an die bevorstehende Winterfeststellung Ihres Pools (geplant: {next_maintenance_date}).\n\n"
                    . "Pool: {equipment_name}\n"
                    . "Standort: {location}\n\n"
                    . "Wir winterfesten Becken und Technik fachgerecht und dokumentieren alle Schritte.\n"
                    . "Bitte melden Sie sich für die Terminvereinbarung.\n\n"
                    . "Freundliche Grüße\n"
                    . "{company_name}\n"
                    . "Tel.: {company_phone}",
                'is_default' => 0,
                'is_active' => 1,
            ],
        ];

        $db = db();
        foreach ($templates as $tpl) {
            $existing = $db->fetchOne(
                'SELECT id FROM maintenance_templates WHERE name = ? LIMIT 1',
                [$tpl['name']]
            );
            if ($existing) {
                self::saveTemplate($tpl, (int) $existing['id']);
            } else {
                self::saveTemplate($tpl, null);
            }
        }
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
