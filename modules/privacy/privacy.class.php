<?php
/**
 * DSGVO im Produkt: Auskunft/Export, Anonymisieren, AVV-Vorlage.
 * Keine Zertifizierungsbehauptung (kein ISO 27001 / kein Hosting-SLA).
 */
declare(strict_types=1);

require_once __DIR__ . '/../settings/settings.class.php';
$auditLogFile = __DIR__ . '/../../includes/audit_log.php';
if (is_file($auditLogFile)) {
    require_once $auditLogFile;
}

class PrivacyService
{
    public static function defaultAvvText(): string
    {
        return "Auftragsverarbeitungsvertrag (Vorlage – vom Betreiber auszufüllen)\n\n"
            . "1. Verantwortlicher (Auftraggeber)\n"
            . "Name / Firma: [Firma]\n"
            . "Adresse: [Adresse]\n"
            . "E-Mail: [E-Mail]\n\n"
            . "2. Auftragsverarbeiter (falls zutreffend, z. B. IT-Betreuer)\n"
            . "Name / Firma: [Auftragsverarbeiter]\n"
            . "Adresse: [Adresse]\n"
            . "E-Mail: [E-Mail]\n\n"
            . "3. Gegenstand\n"
            . "Verarbeitung personenbezogener Daten in der CRM-Software MasterDesk Pro "
            . "auf dem vom Auftraggeber betriebenen Hosting (eine Installation = ein Mandant).\n\n"
            . "4. Art der Daten\n"
            . "Kundenstammdaten, Ansprechpartner, Projekt- und Belegdaten, Benutzerkonten der Mitarbeiter.\n\n"
            . "5. Zwecke\n"
            . "Kundenverwaltung, Angebotswesen, Auftragsabwicklung, Rechnungslegung, Service und interne Organisation.\n\n"
            . "6. Weisungen und Löschung\n"
            . "Der Auftragsverarbeiter verarbeitet Daten nur nach Weisung. Nach Ende des Auftrags "
            . "werden Daten nach Vorgabe des Verantwortlichen gelöscht oder zurückgegeben, soweit "
            . "keine gesetzliche Aufbewahrungspflicht entgegensteht.\n\n"
            . "7. Hinweis\n"
            . "Diese Vorlage ersetzt keine individuelle Rechtsberatung. Der Betreiber passt den Text an "
            . "und schließt den Vertrag mit dem jeweiligen Auftragsverarbeiter.\n";
    }

    public static function defaultTomText(): string
    {
        return "Technische und organisatorische Maßnahmen (Kurzliste, vom Betreiber zu pflegen)\n\n"
            . "– Zugang zum CRM nur mit persönlichem Benutzerkonto und Passwort; optional TOTP (Authenticator).\n"
            . "– Rechte nach Rolle (Benutzer / Manager / Administrator / Masteruser).\n"
            . "– Sitzungen serverseitig, Abmeldung und optionale Zwangsabmeldung durch Administratoren bzw. den Masteruser.\n"
            . "– Protokollierung fachlicher Änderungen im Audit-Log (ohne Passwörter und Secrets).\n"
            . "– Regelmäßige System-Backups (SQL + Dateien) mit konfigurierbarer lokaler Aufbewahrung und Offline-Export.\n"
            . "– Wartungsfenster der Anwendung: Login für Administratoren und den Masteruser, Hinweis an alle Benutzer.\n"
            . "– Standort der Systeme, Rechenzentrumsbetrieb, physische Sicherheit sowie Maßnahmen der Netzwerksicherheit am Perimeter liegen im Verantwortungsbereich des Hosters.\n"
            . "– Zertifizierungen der Infrastruktur (z. B. ISO 27001) liegen im Verantwortungsbereich des Hosters und werden in dieser Software nicht behauptet.\n";
    }

    public static function defaultNoticeText(): string
    {
        return "Datenschutzhinweis (Vorlage – bitte anpassen)\n\n"
            . "Verantwortlich für die Verarbeitung in dieser CRM-Installation ist das unten genannte Unternehmen. "
            . "Die Software läuft als Einzelmandant. Der Betrieb der Hosting-Infrastruktur liegt im Verantwortungsbereich des Hosters. "
            . "Betroffene Personen können Auskunft, Berichtigung sowie Löschung bzw. Anonymisierung verlangen, "
            . "soweit keine gesetzlichen Aufbewahrungspflichten (z. B. steuerliche Belege) entgegenstehen.\n\n"
            . "Kontakt Datenschutz: [E-Mail]\n";
    }

    public static function getSetting(string $key, string $fallback): string
    {
        $val = trim((string) Settings::get($key, ''));
        return $val !== '' ? $val : $fallback;
    }

    /**
     * @return array<string,mixed>
     */
    public static function exportCustomer(int $customerId): array
    {
        $customer = db()->fetchOne('SELECT * FROM customers WHERE id = ?', [$customerId]);
        if (!$customer) {
            throw new RuntimeException('Kunde nicht gefunden.');
        }
        $bundle = [
            'exported_at' => date('c'),
            'type' => 'customer_gdpr_export',
            'disclaimer' => 'Personenbezogene Daten dieser CRM-Installation. Keine Zertifizierungsaussage.',
            'customer' => self::stripSecrets($customer),
            'contacts' => [],
            'notes' => [],
            'projects' => [],
            'offers' => [],
            'orders' => [],
            'invoices' => [],
            'equipment' => [],
        ];
        if (db()->tableExists('customer_contacts')) {
            $bundle['contacts'] = db()->fetchAll('SELECT * FROM customer_contacts WHERE customer_id = ?', [$customerId]) ?: [];
        }
        if (db()->tableExists('customer_notes')) {
            $bundle['notes'] = db()->fetchAll(
                'SELECT id, customer_id, user_id, note, created_at FROM customer_notes WHERE customer_id = ?',
                [$customerId]
            ) ?: [];
        }
        if (db()->tableExists('projects')) {
            $bundle['projects'] = db()->fetchAll(
                'SELECT id, project_number, name, status, start_date, end_date, site_street, site_zip_code, site_city, created_at
                 FROM projects WHERE customer_id = ?',
                [$customerId]
            ) ?: [];
        }
        foreach (['offers' => 'offer_number', 'orders' => 'order_number', 'invoices' => 'invoice_number'] as $table => $numCol) {
            if (!db()->tableExists($table)) {
                continue;
            }
            $bundle[$table] = db()->fetchAll(
                "SELECT id, {$numCol} AS document_number, status, total_amount, created_at FROM {$table} WHERE customer_id = ?",
                [$customerId]
            ) ?: [];
        }
        if (db()->tableExists('equipment')) {
            try {
                $eqCols = 'id, created_at';
                if (db()->columnExists('equipment', 'name')) {
                    $eqCols .= ', name';
                }
                if (db()->columnExists('equipment', 'serial_number')) {
                    $eqCols .= ', serial_number';
                }
                $bundle['equipment'] = db()->fetchAll(
                    "SELECT {$eqCols} FROM equipment WHERE customer_id = ?",
                    [$customerId]
                ) ?: [];
            } catch (Throwable $e) {
                $bundle['equipment'] = [];
            }
        }
        return $bundle;
    }

    /**
     * @return array<string,mixed>
     */
    public static function exportUser(int $userId): array
    {
        $user = db()->fetchOne('SELECT * FROM users WHERE id = ?', [$userId]);
        if (!$user) {
            throw new RuntimeException('Benutzer nicht gefunden.');
        }
        $safe = $user;
        unset($safe['password_hash'], $safe['mfa_secret'], $safe['mfa_backup_codes'], $safe['preferences']);
        return [
            'exported_at' => date('c'),
            'type' => 'user_gdpr_export',
            'disclaimer' => 'Personenbezogene Benutzerdaten dieser Installation. Secrets sind nicht enthalten.',
            'user' => $safe,
        ];
    }

    public static function sendZip(string $filename, array $payload): void
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('ZipArchive ist nicht verfügbar.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'gdpr_');
        if ($tmp === false) {
            throw new RuntimeException('Temporäre Datei fehlgeschlagen.');
        }
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('ZIP konnte nicht erzeugt werden.');
        }
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('JSON-Export fehlgeschlagen.');
        }
        $zip->addFromString('daten.json', $json);
        $zip->addFromString(
            'HINWEIS.txt',
            "DSGVO-Auskunft aus MasterDesk Pro\nErstellt: " . date('d.m.Y H:i') . "\n"
            . "Diese Datei enthält personenbezogene Daten. Vertraulich behandeln.\n"
        );
        $zip->close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . (string) filesize($tmp));
        readfile($tmp);
        @unlink($tmp);
        exit;
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function anonymizeCustomer(int $customerId, string $reason, int $actorId): array
    {
        $customer = db()->fetchOne('SELECT * FROM customers WHERE id = ?', [$customerId]);
        if (!$customer) {
            return ['ok' => false, 'message' => 'Kunde nicht gefunden.'];
        }
        $label = 'Anonymisiert-' . $customerId;
        $update = [
            'company_name' => $label,
            'salutation' => null,
            'first_name' => null,
            'last_name' => null,
            'email' => null,
            'phone' => null,
            'mobile' => null,
            'fax' => null,
            'website' => null,
            'tax_number' => null,
            'vat_id' => null,
            'street' => null,
            'zip_code' => null,
            'city' => null,
            'billing_street' => null,
            'billing_zip_code' => null,
            'billing_city' => null,
            'notes' => 'Nach DSGVO anonymisiert am ' . date('d.m.Y H:i') . '.',
            'status' => 'inactive',
        ];
        if (db()->columnExists('customers', 'contact_person')) {
            $update['contact_person'] = null;
        }
        if (db()->columnExists('customers', 'gdpr_anonymized_at')) {
            $update['gdpr_anonymized_at'] = date('Y-m-d H:i:s');
        }
        db()->beginTransaction();
        try {
            db()->update('customers', $update, 'id = ?', [$customerId]);
            if (db()->tableExists('customer_contacts')) {
                $contacts = db()->fetchAll('SELECT id FROM customer_contacts WHERE customer_id = ?', [$customerId]) ?: [];
                foreach ($contacts as $c) {
                    db()->update('customer_contacts', [
                        'first_name' => null,
                        'last_name' => 'Anonymisiert',
                        'email' => null,
                        'phone' => null,
                        'mobile' => null,
                    ], 'id = ?', [(int) $c['id']]);
                }
            }
            if (db()->tableExists('customer_notes')) {
                db()->delete('customer_notes', 'customer_id = ?', [$customerId]);
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollback();
            return ['ok' => false, 'message' => 'Anonymisierung fehlgeschlagen.'];
        }

        if (class_exists('AuditLog')) {
            AuditLog::record(AuditLog::DELETE, 'customer', $customerId, [
                'anonymized' => 1,
                'gdpr_reason' => mb_substr($reason, 0, 200),
                'company_name' => $label,
                'status' => 'inactive',
            ], ['module' => 'privacy']);
        }
        unset($actorId);
        return [
            'ok' => true,
            'message' => 'Kunde und abhängige Kontaktdaten wurden anonymisiert. Belege bleiben mit anonymisiertem Namen aus Aufbewahrungsgründen erhalten.',
        ];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function anonymizeUser(int $userId, string $reason): array
    {
        if (class_exists('Auth') && (int) ($_SESSION['user_id'] ?? 0) === $userId) {
            return ['ok' => false, 'message' => 'Das eigene Konto kann so nicht anonymisiert werden.'];
        }
        $user = db()->fetchOne('SELECT * FROM users WHERE id = ?', [$userId]);
        if (!$user) {
            return ['ok' => false, 'message' => 'Benutzer nicht gefunden.'];
        }
        if (class_exists('Auth') && Auth::isMasterAccount($user)) {
            return ['ok' => false, 'message' => 'Der Masteruser kann nicht anonymisiert werden.'];
        }
        $uname = 'anon_' . $userId . '_' . substr(bin2hex(random_bytes(3)), 0, 6);
        $update = [
            'username' => $uname,
            'email' => $uname . '@invalid.local',
            'first_name' => null,
            'last_name' => 'Anonymisiert',
            'is_active' => 0,
        ];
        if (db()->columnExists('users', 'whatsapp_number')) {
            $update['whatsapp_number'] = null;
        }
        if (db()->columnExists('users', 'mfa_secret')) {
            $update['mfa_secret'] = null;
            $update['mfa_enabled'] = 0;
            $update['mfa_backup_codes'] = null;
        }
        if (db()->columnExists('users', 'gdpr_anonymized_at')) {
            $update['gdpr_anonymized_at'] = date('Y-m-d H:i:s');
        }
        if (!db()->columnExists('users', 'mfa_secret')) {
            unset($update['mfa_secret'], $update['mfa_enabled'], $update['mfa_backup_codes']);
        }
        db()->update('users', $update, 'id = ?', [$userId]);
        if (class_exists('AuditLog')) {
            AuditLog::record(AuditLog::DELETE, 'user', $userId, [
                'anonymized' => 1,
                'gdpr_reason' => mb_substr($reason, 0, 200),
                'username' => $uname,
                'is_active' => 0,
            ], ['module' => 'privacy']);
        }
        return ['ok' => true, 'message' => 'Benutzer wurde anonymisiert und deaktiviert.'];
    }

    public static function downloadAvvPdf(): void
    {
        $company = Settings::getCompanyData();
        $controller = self::getSetting('privacy_controller_name', (string) ($company['name'] ?? ''));
        $address = trim(
            self::getSetting('privacy_controller_address', trim(($company['street'] ?? '') . ', ' . ($company['zip'] ?? '') . ' ' . ($company['city'] ?? '')))
        );
        $email = self::getSetting('privacy_controller_email', (string) ($company['email'] ?? ''));
        $processor = self::getSetting('privacy_avv_processor', '');
        $body = self::getSetting('privacy_avv_text', self::defaultAvvText());
        $tom = self::getSetting('privacy_tom_text', self::defaultTomText());

        $html = '<h1>Auftragsverarbeitung / Datenschutz</h1>'
            . '<p><em>Vorlage zum Ausfüllen durch den Betreiber. Keine Zertifizierungsaussage. Standort und Rechenzentrumsbetrieb liegen im Verantwortungsbereich des Hosters.</em></p>'
            . '<p><strong>Verantwortlicher:</strong> ' . htmlspecialchars($controller) . '<br>'
            . htmlspecialchars($address) . '<br>'
            . htmlspecialchars($email) . '</p>'
            . '<p><strong>Auftragsverarbeiter (Angabe des Betreibers):</strong> '
            . htmlspecialchars($processor !== '' ? $processor : '[noch nicht hinterlegt]') . '</p>'
            . '<pre style="white-space:pre-wrap;font-family:DejaVu Sans,sans-serif;font-size:10pt;">'
            . htmlspecialchars($body) . '</pre>'
            . '<h2>TOM (Kurzliste)</h2>'
            . '<pre style="white-space:pre-wrap;font-family:DejaVu Sans,sans-serif;font-size:10pt;">'
            . htmlspecialchars($tom) . '</pre>';

        $tcpdf = dirname(__DIR__, 2) . '/vendor/tcpdf/tcpdf.php';
        if (!is_file($tcpdf)) {
            $tcpdf = dirname(__DIR__, 2) . '/vendor/TCPDF-6.7.4/tcpdf.php';
        }
        if (!is_file($tcpdf)) {
            header('Content-Type: text/plain; charset=UTF-8');
            header('Content-Disposition: attachment; filename="AVV-Vorlage.txt"');
            echo strip_tags(str_replace(['<br>', '<br/>', '<h1>', '</h1>', '<h2>', '</h2>'], ["\n", "\n", "\n", "\n", "\n", "\n"], $html));
            exit;
        }
        require_once $tcpdf;
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->SetCreator('MasterDesk Pro');
        $pdf->SetTitle('AVV-Vorlage');
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();
        $pdf->writeHTML($html, true, false, true, false, '');
        $pdf->Output('AVV-Vorlage.pdf', 'D');
        exit;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private static function stripSecrets(array $row): array
    {
        foreach (array_keys($row) as $key) {
            $k = strtolower((string) $key);
            if (strpos($k, 'password') !== false || strpos($k, 'secret') !== false || strpos($k, 'token') !== false) {
                unset($row[$key]);
            }
        }
        return $row;
    }
}
