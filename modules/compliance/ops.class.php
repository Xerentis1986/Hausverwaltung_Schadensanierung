<?php
/**
 * Betriebs-SLAs der Anwendung, Fragebogen-Snapshot, Störungsprotokoll.
 * Infrastruktur-Verfügbarkeit liegt im Verantwortungsbereich des Hosters.
 */
declare(strict_types=1);

require_once __DIR__ . '/../settings/settings.class.php';

class OpsService
{
    public static function tablesReady(): bool
    {
        try {
            return function_exists('db') && db()->tableExists('ops_incidents');
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function tableSql(): string
    {
        return "CREATE TABLE IF NOT EXISTS ops_incidents (
            id INT AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            title VARCHAR(200) NOT NULL,
            started_at DATETIME NULL,
            resolved_at DATETIME NULL,
            impact TEXT NULL,
            actions TEXT NULL,
            created_by INT NULL,
            INDEX idx_ops_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    }

    /** @return array<string,string> */
    public static function getSla(): array
    {
        return [
            'data_location' => trim((string) Settings::get('ops_data_location', '')),
            'hoster_name' => trim((string) Settings::get('ops_hoster_name', '')),
            'hoster_region' => trim((string) Settings::get('ops_hoster_region', '')),
            'support_hours' => trim((string) Settings::get('ops_support_hours', 'Montag–Freitag 08:00–16:00 Uhr')),
            'reaction_hours' => (string) max(1, min(168, (int) Settings::get('ops_reaction_hours', '8'))),
            'maintenance_windows' => trim((string) Settings::get('ops_maintenance_windows', 'Geplante Anwendungs-Wartung nach Ankündigung, bevorzugt außerhalb der Supportzeiten.')),
            'rto_hours' => (string) max(1, min(168, (int) Settings::get('ops_rto_hours', '8'))),
        ];
    }

    /** @param array<string,mixed> $post */
    public static function saveSla(array $post): void
    {
        Settings::set('ops_data_location', trim((string) ($post['ops_data_location'] ?? '')));
        Settings::set('ops_hoster_name', trim((string) ($post['ops_hoster_name'] ?? '')));
        Settings::set('ops_hoster_region', trim((string) ($post['ops_hoster_region'] ?? '')));
        Settings::set('ops_support_hours', trim((string) ($post['ops_support_hours'] ?? '')));
        Settings::set('ops_reaction_hours', (string) max(1, min(168, (int) ($post['ops_reaction_hours'] ?? 8))));
        Settings::set('ops_maintenance_windows', trim((string) ($post['ops_maintenance_windows'] ?? '')));
        Settings::set('ops_rto_hours', (string) max(1, min(168, (int) ($post['ops_rto_hours'] ?? 8))));
    }

    public static function rpoText(): string
    {
        $enabled = Settings::get('backup_enabled', '0') === '1';
        $time = (string) Settings::get('backup_schedule_time', '02:00');
        $retention = max(1, (int) Settings::get('backup_retention_count', '10'));
        if ($enabled) {
            return 'Anwendung (RPO): bis zum letzten erfolgreichen System-Backup, geplant täglich um '
                . $time . ' Uhr (Serverzeit), ' . $retention . ' lokale Generationen. '
                . 'Wiederherstellungspunkt der Infrastruktur (Strom, Speicher, Netz) liegt im Verantwortungsbereich des Hosters.';
        }
        return 'Anwendung (RPO): abhängig vom letzten manuellen oder geplanten System-Backup '
            . '(Automatik derzeit deaktiviert). Infrastruktur-RPO liegt im Verantwortungsbereich des Hosters.';
    }

    public static function rtoText(): string
    {
        $sla = self::getSla();
        return 'Anwendung (RTO): Ziel etwa ' . $sla['rto_hours']
            . ' Stunden nach Bereitstellung eines gültigen Backups auf einem lauffähigen System. '
            . 'Wiederanlauf von Strom, Kühlung, Netz und Rechenzentrum liegt im Verantwortungsbereich des Hosters.';
    }

    /**
     * @return array<string,mixed>
     */
    public static function questionnaireSnapshot(): array
    {
        $sla = self::getSla();
        $mfaGlobal = Settings::get('mfa_required_global', '0') === '1';
        $mfaUsers = 0;
        $mfaOn = 0;
        $userTotal = 0;
        try {
            if (function_exists('db') && db()->tableExists('users')) {
                $userTotal = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM users WHERE is_active = 1')['c'] ?? 0);
                if (db()->columnExists('users', 'mfa_enabled')) {
                    $mfaOn = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM users WHERE mfa_enabled = 1 AND is_active = 1')['c'] ?? 0);
                    $mfaUsers = $mfaOn;
                }
            }
        } catch (Throwable $e) {
            // ignore
        }

        $maint = null;
        if (class_exists('SystemControl')) {
            $maint = SystemControl::activeMaintenance();
        }

        $backupEnabled = Settings::get('backup_enabled', '0') === '1';
        $company = [];
        try {
            $company = Settings::getCompanyData();
        } catch (Throwable $e) {
            $company = [];
        }

        return [
            'generated_at' => date('c'),
            'company_name' => (string) ($company['name'] ?? Settings::get('company_name', 'MasterDesk Pro')),
            'tenant' => 'Eine Installation = ein Mandant. Es gibt keine Multi-Tenant-Cloud; Kundendaten anderer Betreiber liegen nicht in dieser Datenbank.',
            'mfa_global' => $mfaGlobal,
            'mfa_users_enabled' => $mfaOn,
            'users_active' => $userTotal,
            'backup_enabled' => $backupEnabled,
            'backup_time' => (string) Settings::get('backup_schedule_time', '02:00'),
            'backup_retention' => (int) Settings::get('backup_retention_count', '10'),
            'backup_last_status' => (string) Settings::get('backup_last_status', ''),
            'backup_last_run' => (string) Settings::get('backup_last_run_at', ''),
            'maintenance' => $maint,
            'maintenance_windows' => $sla['maintenance_windows'],
            'data_location' => $sla['data_location'],
            'hoster_name' => $sla['hoster_name'],
            'hoster_region' => $sla['hoster_region'],
            'support_hours' => $sla['support_hours'],
            'reaction_hours' => $sla['reaction_hours'],
            'rpo' => self::rpoText(),
            'rto' => self::rtoText(),
            'mfa_users' => $mfaUsers,
        ];
    }

    public static function downloadQuestionnairePdf(): void
    {
        $s = self::questionnaireSnapshot();
        $loc = $s['data_location'] !== '' ? $s['data_location'] : '[nicht hinterlegt – bitte unter Betrieb pflegen]';
        $hoster = trim($s['hoster_name'] . ($s['hoster_region'] !== '' ? ', Region: ' . $s['hoster_region'] : ''));
        if ($hoster === '') {
            $hoster = '[nicht hinterlegt]';
        }
        $mfa = $s['mfa_global']
            ? 'Verpflichtend für alle Benutzer (global).'
            : 'Optional bzw. je Benutzer. Global nicht verpflichtend.';
        $mfa .= ' Aktiv eingerichtet: ' . (int) $s['mfa_users_enabled'] . ' von ' . (int) $s['users_active'] . ' aktiven Konten.';
        $backup = ($s['backup_enabled'] ? 'Aktiv' : 'Deaktiviert') . ', geplant täglich um '
            . htmlspecialchars((string) $s['backup_time']) . ' Uhr, '
            . (int) $s['backup_retention'] . ' lokale Generationen.';
        if ($s['backup_last_run'] !== '') {
            $backup .= ' Letzter Lauf: ' . htmlspecialchars((string) $s['backup_last_run'])
                . ' (' . htmlspecialchars((string) $s['backup_last_status']) . ').';
        }
        $maintText = (string) $s['maintenance_windows'];
        if (!empty($s['maintenance']) && is_array($s['maintenance'])) {
            $m = $s['maintenance'];
            $maintText .= ' Aktuell geplant/aktiv: '
                . htmlspecialchars((string) ($m['message'] ?? ''))
                . (!empty($m['starts_at']) ? ' von ' . htmlspecialchars((string) $m['starts_at']) : '')
                . (!empty($m['ends_at']) ? ' bis ' . htmlspecialchars((string) $m['ends_at']) : '') . '.';
        }

        $html = '<h1>MasterDesk Pro – Angaben zum Betrieb</h1>'
            . '<p><em>Auszug aus den Systemeinstellungen. Stand: '
            . htmlspecialchars(date('d.m.Y H:i')) . '. Keine Zertifizierungsaussage.</em></p>'
            . '<p><strong>Firma / Installation:</strong> ' . htmlspecialchars((string) $s['company_name']) . '</p>'
            . '<h2>1. Mandantentrennung</h2>'
            . '<p>' . htmlspecialchars((string) $s['tenant']) . '</p>'
            . '<h2>2. Zwei-Faktor-Authentifizierung</h2>'
            . '<p>' . htmlspecialchars($mfa) . '</p>'
            . '<h2>3. Datensicherung (Anwendung)</h2>'
            . '<p>' . $backup . '</p>'
            . '<p>' . htmlspecialchars((string) $s['rpo']) . '</p>'
            . '<p>' . htmlspecialchars((string) $s['rto']) . '</p>'
            . '<h2>4. Wartungsfenster der Anwendung</h2>'
            . '<p>' . nl2br(htmlspecialchars($maintText)) . '</p>'
            . '<p>Supportzeiten: ' . htmlspecialchars((string) $s['support_hours'])
            . '. Reaktionszeit (Anwendung): ' . htmlspecialchars((string) $s['reaction_hours']) . ' Stunden.</p>'
            . '<h2>5. Datenstandort / Hoster-Region</h2>'
            . '<p>Angabe der Installation (keine automatische Behauptung der Software):<br>'
            . '<strong>Standort / Region:</strong> ' . htmlspecialchars($loc) . '<br>'
            . '<strong>Hoster:</strong> ' . htmlspecialchars($hoster) . '</p>'
            . '<p>Infrastruktur, Serverstandort, Rechenzentrumsbetrieb sowie Firewall/WAF am Perimeter '
            . 'liegen im Verantwortungsbereich des Hosters. Eine Perimeter-WAF ist nicht Bestandteil der Anwendung.</p>';

        self::outputPdf('MasterDesk-Betrieb-Fragebogen.pdf', 'Betrieb und Wiederherstellung', $html);
    }

    public static function outputPdf(string $filename, string $title, string $html): void
    {
        $tcpdf = dirname(__DIR__, 2) . '/vendor/tcpdf/tcpdf.php';
        if (!is_file($tcpdf)) {
            $tcpdf = dirname(__DIR__, 2) . '/vendor/TCPDF-6.7.4/tcpdf.php';
        }
        if (!is_file($tcpdf)) {
            header('Content-Type: text/plain; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . preg_replace('/\.pdf$/i', '.txt', $filename) . '"');
            echo html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<h1>', '</h1>', '<h2>', '</h2>'], ["\n", "\n", "\n", "\n", "\n", "\n"], $html)), ENT_QUOTES, 'UTF-8');
            exit;
        }
        require_once $tcpdf;
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->SetCreator('MasterDesk Pro');
        $pdf->SetTitle($title);
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();
        $pdf->writeHTML($html, true, false, true, false, '');
        $pdf->Output($filename, 'D');
        exit;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listIncidents(int $limit = 50): array
    {
        if (!self::tablesReady()) {
            return [];
        }
        return db()->fetchAll('SELECT * FROM ops_incidents ORDER BY id DESC LIMIT ' . max(1, min(200, $limit))) ?: [];
    }

    /**
     * @param array<string,mixed> $post
     * @return array{ok:bool,message:string}
     */
    public static function addIncident(array $post, int $userId): array
    {
        if (!self::tablesReady()) {
            return ['ok' => false, 'message' => 'Bitte zuerst das Datenbank-Update 2.90.0 ausführen.'];
        }
        $title = trim((string) ($post['incident_title'] ?? ''));
        if ($title === '') {
            return ['ok' => false, 'message' => 'Bitte eine Kurzbezeichnung angeben.'];
        }
        db()->insert('ops_incidents', [
            'title' => mb_substr($title, 0, 200),
            'started_at' => self::nullableDt((string) ($post['incident_started_at'] ?? '')),
            'resolved_at' => self::nullableDt((string) ($post['incident_resolved_at'] ?? '')),
            'impact' => mb_substr(trim((string) ($post['incident_impact'] ?? '')), 0, 4000),
            'actions' => mb_substr(trim((string) ($post['incident_actions'] ?? '')), 0, 4000),
            'created_by' => $userId > 0 ? $userId : null,
        ]);
        if (class_exists('AuditLog')) {
            AuditLog::record(AuditLog::CREATE, 'ops_incident', null, ['title' => $title], ['module' => 'compliance']);
        }
        return ['ok' => true, 'message' => 'Störungsprotokoll gespeichert.'];
    }

    private static function nullableDt(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $ts = strtotime($value);
        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }
}
