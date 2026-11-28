<?php
/**
 * DSGVO-Erweiterung: Aufbewahrung, VVT, Löschfristen, Berichtigung, Auto-Anonymisierung.
 */
declare(strict_types=1);

require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/privacy.class.php';

class GdprOps
{
    public static function vvtTableSql(): string
    {
        return "CREATE TABLE IF NOT EXISTS gdpr_vvt (
            id INT AUTO_INCREMENT PRIMARY KEY,
            activity VARCHAR(200) NOT NULL,
            purpose TEXT NULL,
            data_categories TEXT NULL,
            data_subjects TEXT NULL,
            recipients TEXT NULL,
            legal_basis VARCHAR(255) NULL,
            retention VARCHAR(255) NULL,
            notes TEXT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    }

    public static function rectificationTableSql(): string
    {
        return "CREATE TABLE IF NOT EXISTS gdpr_rectifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NOT NULL,
            requested_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            requested_by INT NULL,
            summary VARCHAR(500) NOT NULL,
            reason VARCHAR(500) NULL,
            fields_note TEXT NULL,
            INDEX idx_gdpr_rect_cust (customer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    }

    public static function tablesReady(): bool
    {
        try {
            return function_exists('db') && db()->tableExists('gdpr_vvt');
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function defaultVvtText(): string
    {
        return "Verzeichnis von Verarbeitungstätigkeiten (Vorlage – bitte anpassen)\n\n"
            . "Verantwortlicher: siehe Datenschutz-Einstellungen.\n"
            . "Die Software läuft als Einzelmandant. Standort und Rechenzentrumsbetrieb liegen im Verantwortungsbereich des Hosters.\n\n"
            . "Tätigkeit 1: Kundenverwaltung\n"
            . "Zweck: Vertrag, Angebot, Service\n"
            . "Daten: Name, Adresse, Kontaktdaten, Belege\n"
            . "Betroffene: Kunden, Ansprechpartner\n"
            . "Empfänger: interne Benutzer, Steuerberatung (auf Weisung)\n"
            . "Rechtsgrundlage: Vertrag, gesetzliche Pflicht (Belege)\n"
            . "Speicherdauer: Stammdaten nach Einstellung; Belege gemäß steuerlicher Aufbewahrung\n\n"
            . "Tätigkeit 2: Benutzerkonten der Mitarbeiter\n"
            . "Zweck: Zugang zum CRM\n"
            . "Daten: Name, E-Mail, Rollen, Anmeldeprotokolle\n"
            . "Rechtsgrundlage: berechtigtes Interesse / Arbeitsverhältnis\n";
    }

    /** @return array<string,mixed> */
    public static function settings(): array
    {
        return [
            'retention_years' => max(1, min(30, (int) Settings::get('gdpr_retention_years', '10'))),
            'auto_anonymize' => Settings::get('gdpr_auto_anonymize', '0') === '1',
            'auto_anonymize_years' => max(1, min(30, (int) Settings::get('gdpr_auto_anonymize_years', '10'))),
            'diag_days' => max(7, min(730, (int) Settings::get('gdpr_diag_retention_days', '21'))),
            'activity_days' => max(7, min(730, (int) Settings::get('gdpr_activity_retention_days', '90'))),
            'vvt_text' => (string) Settings::get('privacy_vvt_text', ''),
        ];
    }

    /** @param array<string,mixed> $post */
    public static function saveSettings(array $post): void
    {
        Settings::set('gdpr_retention_years', (string) max(1, min(30, (int) ($post['gdpr_retention_years'] ?? 10))));
        Settings::set('gdpr_auto_anonymize', !empty($post['gdpr_auto_anonymize']) ? '1' : '0');
        Settings::set('gdpr_auto_anonymize_years', (string) max(1, min(30, (int) ($post['gdpr_auto_anonymize_years'] ?? 10))));
        Settings::set('gdpr_diag_retention_days', (string) max(7, min(730, (int) ($post['gdpr_diag_retention_days'] ?? 21))));
        Settings::set('gdpr_activity_retention_days', (string) max(7, min(730, (int) ($post['gdpr_activity_retention_days'] ?? 90))));
        if (isset($post['privacy_vvt_text'])) {
            Settings::set('privacy_vvt_text', (string) $post['privacy_vvt_text']);
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listVvt(): array
    {
        if (!self::tablesReady()) {
            return [];
        }
        return db()->fetchAll('SELECT * FROM gdpr_vvt ORDER BY id ASC') ?: [];
    }

    public static function seedDefaultVvt(): void
    {
        if (!self::tablesReady()) {
            return;
        }
        $count = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM gdpr_vvt')['c'] ?? 0);
        if ($count > 0) {
            return;
        }
        $rows = [
            [
                'activity' => 'Kunden- und Projektverwaltung',
                'purpose' => 'Vertragserfüllung, Angebotswesen, Service',
                'data_categories' => 'Stammdaten, Kontakte, Projekt- und Belegdaten',
                'data_subjects' => 'Kunden, Ansprechpartner',
                'recipients' => 'Interne Benutzer; Steuerberatung auf Weisung',
                'legal_basis' => 'Art. 6 Abs. 1 lit. b, c DSGVO',
                'retention' => 'Stammdaten gemäß Einstellung; Belege steuerliche Aufbewahrung',
                'notes' => 'Eine Installation = ein Mandant.',
            ],
            [
                'activity' => 'Benutzerkonten und Protokolle',
                'purpose' => 'Zugang, Nachvollziehbarkeit, Sicherheit',
                'data_categories' => 'Name, E-Mail, Rolle, Anmelde- und Aktivitätsprotokolle',
                'data_subjects' => 'Mitarbeiter, Administratoren',
                'recipients' => 'Interne Administratoren / Masteruser',
                'legal_basis' => 'Art. 6 Abs. 1 lit. f DSGVO, Arbeitsverhältnis',
                'retention' => 'Konfigurierbare Frist für Aktivitäts- und Diagnoseprotokolle',
                'notes' => 'Keine Passwörter oder Secrets in Protokollen.',
            ],
            [
                'activity' => 'Datensicherung der Anwendung',
                'purpose' => 'Wiederherstellung nach Störung',
                'data_categories' => 'Vollbackup Datenbank und Dateien',
                'data_subjects' => 'alle in der Instanz gespeicherten Personen',
                'recipients' => 'Administratoren; Speichersysteme gemäß Backup-Einstellung',
                'legal_basis' => 'Art. 6 Abs. 1 lit. f DSGVO',
                'retention' => 'Anzahl lokaler Generationen gemäß Backup-Einstellung',
                'notes' => 'Speicherort der Infrastruktur liegt im Verantwortungsbereich des Hosters.',
            ],
        ];
        foreach ($rows as $row) {
            db()->insert('gdpr_vvt', $row);
        }
    }

    /**
     * @param array<string,mixed> $post
     * @return array{ok:bool,message:string}
     */
    public static function saveVvtRow(array $post): array
    {
        if (!self::tablesReady()) {
            return ['ok' => false, 'message' => 'Bitte Datenbank-Update 2.90.0 ausführen.'];
        }
        $id = (int) ($post['vvt_id'] ?? 0);
        $data = [
            'activity' => mb_substr(trim((string) ($post['vvt_activity'] ?? '')), 0, 200),
            'purpose' => trim((string) ($post['vvt_purpose'] ?? '')),
            'data_categories' => trim((string) ($post['vvt_data_categories'] ?? '')),
            'data_subjects' => trim((string) ($post['vvt_data_subjects'] ?? '')),
            'recipients' => trim((string) ($post['vvt_recipients'] ?? '')),
            'legal_basis' => mb_substr(trim((string) ($post['vvt_legal_basis'] ?? '')), 0, 255),
            'retention' => mb_substr(trim((string) ($post['vvt_retention'] ?? '')), 0, 255),
            'notes' => trim((string) ($post['vvt_notes'] ?? '')),
        ];
        if ($data['activity'] === '') {
            return ['ok' => false, 'message' => 'Bitte eine Tätigkeit angeben.'];
        }
        if ($id > 0) {
            db()->update('gdpr_vvt', $data, 'id = ?', [$id]);
        } else {
            db()->insert('gdpr_vvt', $data);
        }
        return ['ok' => true, 'message' => 'Verarbeitungstätigkeit gespeichert.'];
    }

    public static function deleteVvt(int $id): void
    {
        if ($id > 0 && self::tablesReady()) {
            db()->delete('gdpr_vvt', 'id = ?', [$id]);
        }
    }

    public static function downloadVvtPdf(): void
    {
        $company = Settings::getCompanyData();
        $controller = PrivacyService::getSetting('privacy_controller_name', (string) ($company['name'] ?? ''));
        $free = PrivacyService::getSetting('privacy_vvt_text', self::defaultVvtText());
        $rows = self::listVvt();
        $html = '<h1>Verzeichnis von Verarbeitungstätigkeiten</h1>'
            . '<p><em>Vorlage zum Pflegen in dieser Installation. Keine Rechtsberatung, keine Zertifizierungsaussage. '
            . 'Standort und Rechenzentrumsbetrieb liegen im Verantwortungsbereich des Hosters.</em></p>'
            . '<p><strong>Verantwortlicher:</strong> ' . htmlspecialchars($controller) . '<br>'
            . 'Stand: ' . htmlspecialchars(date('d.m.Y H:i')) . '</p>';
        foreach ($rows as $row) {
            $html .= '<h2>' . htmlspecialchars((string) ($row['activity'] ?? '')) . '</h2>'
                . '<p><strong>Zweck:</strong> ' . nl2br(htmlspecialchars((string) ($row['purpose'] ?? ''))) . '<br>'
                . '<strong>Datenkategorien:</strong> ' . nl2br(htmlspecialchars((string) ($row['data_categories'] ?? ''))) . '<br>'
                . '<strong>Betroffene:</strong> ' . nl2br(htmlspecialchars((string) ($row['data_subjects'] ?? ''))) . '<br>'
                . '<strong>Empfänger:</strong> ' . nl2br(htmlspecialchars((string) ($row['recipients'] ?? ''))) . '<br>'
                . '<strong>Rechtsgrundlage:</strong> ' . htmlspecialchars((string) ($row['legal_basis'] ?? '')) . '<br>'
                . '<strong>Speicherdauer:</strong> ' . htmlspecialchars((string) ($row['retention'] ?? '')) . '<br>'
                . '<strong>Hinweise:</strong> ' . nl2br(htmlspecialchars((string) ($row['notes'] ?? ''))) . '</p>';
        }
        $html .= '<h2>Freitext / Ergänzungen</h2><pre style="white-space:pre-wrap;font-family:DejaVu Sans,sans-serif;font-size:10pt;">'
            . htmlspecialchars($free) . '</pre>';

        $tcpdf = dirname(__DIR__, 2) . '/vendor/tcpdf/tcpdf.php';
        if (!is_file($tcpdf)) {
            $tcpdf = dirname(__DIR__, 2) . '/vendor/TCPDF-6.7.4/tcpdf.php';
        }
        if (!is_file($tcpdf)) {
            header('Content-Type: text/plain; charset=UTF-8');
            header('Content-Disposition: attachment; filename="VVT.txt"');
            echo strip_tags(str_replace(['<br>', '<h1>', '</h1>', '<h2>', '</h2>'], ["\n", "\n", "\n", "\n", "\n"], $html));
            exit;
        }
        require_once $tcpdf;
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->SetCreator('MasterDesk Pro');
        $pdf->SetTitle('VVT');
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();
        $pdf->writeHTML($html, true, false, true, false, '');
        $pdf->Output('VVT-Verarbeitungsverzeichnis.pdf', 'D');
        exit;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listRectifications(int $customerId): array
    {
        if (!function_exists('db') || !db()->tableExists('gdpr_rectifications')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT * FROM gdpr_rectifications WHERE customer_id = ? ORDER BY id DESC',
            [$customerId]
        ) ?: [];
    }

    /**
     * @param array<string,mixed> $post
     * @return array{ok:bool,message:string}
     */
    public static function recordRectification(int $customerId, array $post, int $actorId): array
    {
        if (!function_exists('db') || !db()->tableExists('gdpr_rectifications')) {
            return ['ok' => false, 'message' => 'Bitte Datenbank-Update 2.90.0 ausführen.'];
        }
        $customer = db()->fetchOne('SELECT id FROM customers WHERE id = ?', [$customerId]);
        if (!$customer) {
            return ['ok' => false, 'message' => 'Kunde nicht gefunden.'];
        }
        $summary = trim((string) ($post['rectify_summary'] ?? ''));
        if ($summary === '') {
            return ['ok' => false, 'message' => 'Bitte kurz beschreiben, welche Angaben berichtigt wurden.'];
        }
        $reason = trim((string) ($post['rectify_reason'] ?? ''));
        db()->insert('gdpr_rectifications', [
            'customer_id' => $customerId,
            'requested_by' => $actorId > 0 ? $actorId : null,
            'summary' => mb_substr($summary, 0, 500),
            'reason' => mb_substr($reason, 0, 500),
            'fields_note' => mb_substr(trim((string) ($post['rectify_fields'] ?? '')), 0, 4000),
        ]);
        $audit = dirname(__DIR__, 2) . '/includes/audit_log.php';
        if (is_file($audit)) {
            require_once $audit;
        }
        if (class_exists('AuditLog')) {
            AuditLog::record(AuditLog::UPDATE, 'customer', $customerId, [
                'gdpr_rectification' => 1,
                'summary' => mb_substr($summary, 0, 200),
            ], ['module' => 'privacy']);
        }
        if (function_exists('db') && db()->tableExists('system_diag_actions')) {
            try {
                db()->insert('system_diag_actions', [
                    'user_id' => $actorId > 0 ? $actorId : null,
                    'module' => 'privacy',
                    'action' => 'gdpr_rectify',
                    'entity_id' => (string) $customerId,
                    'event_type' => 'audit',
                    'url' => substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 500),
                ]);
            } catch (Throwable $e) {
                // ignore
            }
        }
        return ['ok' => true, 'message' => 'Berichtigung als Vorgang protokolliert.'];
    }

    /**
     * Sichere Charge: nur explizit aktiviert, begrenzte Menge, keine Secrets.
     * @return array{ok:bool,message:string,count:int}
     */
    public static function runAutoAnonymize(int $limit = 20): array
    {
        $cfg = self::settings();
        if (!$cfg['auto_anonymize']) {
            return ['ok' => true, 'message' => 'Automatische Anonymisierung ist deaktiviert.', 'count' => 0];
        }
        if (!function_exists('db') || !db()->tableExists('customers')) {
            return ['ok' => false, 'message' => 'Kundentabelle fehlt.', 'count' => 0];
        }
        $years = $cfg['auto_anonymize_years'];
        $cutoff = date('Y-m-d H:i:s', strtotime('-' . $years . ' years'));
        $whereAnon = db()->columnExists('customers', 'gdpr_anonymized_at')
            ? 'AND (gdpr_anonymized_at IS NULL OR gdpr_anonymized_at = \'\')'
            : '';
        $sql = "SELECT id FROM customers WHERE created_at IS NOT NULL AND created_at < ? {$whereAnon} ORDER BY id ASC LIMIT "
            . max(1, min(50, $limit));
        $candidates = db()->fetchAll($sql, [$cutoff]) ?: [];
        $done = 0;
        foreach ($candidates as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            if (self::hasRecentBusiness($id, $cutoff)) {
                continue;
            }
            $res = PrivacyService::anonymizeCustomer($id, 'Automatische Anonymisierung nach ' . $years . ' Jahren (Job)', 0);
            if (!empty($res['ok'])) {
                $done++;
            }
        }
        return [
            'ok' => true,
            'message' => $done > 0
                ? $done . ' Kundenstammsätze anonymisiert (ohne jüngere Belege).'
                : 'Keine fälligen Kunden ohne jüngere Belege in dieser Charge.',
            'count' => $done,
        ];
    }

    public static function hasRecentBusiness(int $customerId, string $cutoff): bool
    {
        foreach (['invoices' => 'invoice_date', 'orders' => 'order_date', 'offers' => 'offer_date', 'projects' => 'updated_at'] as $table => $col) {
            try {
                if (!db()->tableExists($table)) {
                    continue;
                }
                $useCol = db()->columnExists($table, $col) ? $col : 'created_at';
                if (!db()->columnExists($table, $useCol)) {
                    continue;
                }
                $row = db()->fetchOne(
                    "SELECT id FROM {$table} WHERE customer_id = ? AND {$useCol} >= ? LIMIT 1",
                    [$customerId, $cutoff]
                );
                if ($row) {
                    return true;
                }
            } catch (Throwable $e) {
                continue;
            }
        }
        return false;
    }

    public static function pruneLogs(): void
    {
        $cfg = self::settings();
        try {
            if (class_exists('UserActivity')) {
                UserActivity::prune($cfg['activity_days']);
            } else {
                $ua = dirname(__DIR__) . '/users/user_activity.class.php';
                if (is_file($ua)) {
                    require_once $ua;
                    if (class_exists('UserActivity')) {
                        UserActivity::prune($cfg['activity_days']);
                    }
                }
            }
        } catch (Throwable $e) {
            // ignore
        }
        $diagDays = $cfg['diag_days'];
        $cut = date('Y-m-d H:i:s', time() - ($diagDays * 86400));
        try {
            if (db()->tableExists('system_diag_errors')) {
                db()->query('DELETE FROM system_diag_errors WHERE created_at < ?', [$cut]);
            }
            if (db()->tableExists('system_diag_actions')) {
                db()->query('DELETE FROM system_diag_actions WHERE created_at < ?', [$cut]);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
}
