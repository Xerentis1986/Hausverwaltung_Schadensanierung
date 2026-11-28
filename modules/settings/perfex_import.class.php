<?php
/**
 * Mehrstufiger Perfex-Import (Serverpfad-basiert)
 *
 * Perfex-Begriffe (wie in eurem CRM): Proposals = Angebote, Estimates = Aufträge,
 * Invoices = Rechnungen, Credit Notes = Gutschriften.
 *
 * Schritte:
 *  - core: Kunden, Kontakte, Projekte
 *  - offers: tblproposals → Angebote (tblitemable rel_type proposal); tblestimates → Aufträge (rel_type estimate)
 *  - invoices: Rechnungen + Positionen; Verknüpfung Rechnung↔Auftrag (estimate.invoiceid); Zahlungsbuchungen
 *  - credits: Gutschriften + Positionen
 *
 * Ohne tblproposals im Dump: Fallback wie früher (tblestimates → Angebote, keine separaten Aufträge aus Estimates).
 */

require_once __DIR__ . '/../../db/database.php';

class PerfexImport {
    public static function runStep($dumpPath, $step) {
        self::ensureSchema();

        $step = trim((string) $step);
        if (!in_array($step, ['core', 'offers', 'invoices', 'credits'], true)) {
            throw new Exception('Unbekannter Perfex-Importschritt.');
        }
        if (!is_readable($dumpPath)) {
            throw new Exception('Perfex-Dump nicht lesbar: ' . $dumpPath);
        }

        $allowed = self::allowedTablesForStep($step);
        $stageStats = self::stageFromDump($dumpPath, $allowed);

        $db = db();
        $db->beginTransaction();
        try {
            $importStats = [];
            if ($step === 'core') {
                $importStats['customers'] = self::importCustomers();
                $importStats['contacts'] = self::importContacts();
                $importStats['projects'] = self::importProjects();
            } elseif ($step === 'offers') {
                $importStats['offers'] = self::importOffersStep();
            } elseif ($step === 'invoices') {
                $importStats['invoices'] = self::importInvoices();
                $importStats['invoice_order_links'] = self::linkInvoicesToOrdersFromEstimates();
                $importStats['invoice_payments'] = self::importInvoicePayments();
            } else {
                $importStats['credits'] = self::importCredits();
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return [
            'step' => $step,
            'stage' => $stageStats,
            'import' => $importStats,
        ];
    }

    private static function ensureSchema() {
        db()->query(
            "CREATE TABLE IF NOT EXISTS import_perfex_map (
                id INT AUTO_INCREMENT PRIMARY KEY,
                entity_type VARCHAR(50) NOT NULL,
                perfex_id INT NOT NULL,
                local_id INT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_entity_perfex (entity_type, perfex_id),
                KEY idx_entity_local (entity_type, local_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    private static function allowedTablesForStep($step) {
        if ($step === 'core') {
            return ['tblclients', 'tblcontacts', 'tblprojects'];
        }
        if ($step === 'offers') {
            // tbloptions: u. a. proposal_number_prefix (Perfex zeigt sonst nur die Proposal-ID)
            return ['tblproposals', 'tblestimates', 'tblitemable', 'tbloptions'];
        }
        if ($step === 'invoices') {
            return ['tblinvoices', 'tblitemable', 'tblinvoicepaymentrecords', 'tblestimates'];
        }
        return ['tblcreditnotes', 'tblitemable'];
    }

    private static function statementTargetsAllowedTable($sql, $allowedTables) {
        $patterns = [
            '/^DROP\s+TABLE\s+IF\s+EXISTS\s+`?([a-zA-Z0-9_]+)`?/i',
            '/^CREATE\s+TABLE\s+`?([a-zA-Z0-9_]+)`?/i',
            '/^INSERT\s+INTO\s+`?([a-zA-Z0-9_]+)`?/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $sql, $m)) {
                return in_array(strtolower($m[1]), $allowedTables, true);
            }
        }
        return false;
    }

    /**
     * Entfernt Perfex-Staging-Tabellen aus derselben Datenbank vor dem Einspielen des Dumps.
     * Sonst schlägt CREATE TABLE aus dem Dump mit „already exists“ fehl, wenn ein Schritt wiederholt wird.
     */
    private static function dropStagingPerfexTables(array $allowedTables) {
        if ($allowedTables === []) {
            return;
        }
        $db = db();
        $db->query('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($allowedTables as $t) {
                $t = strtolower((string) $t);
                if (!preg_match('/^[a-z0-9_]+$/', $t)) {
                    continue;
                }
                $db->query('DROP TABLE IF EXISTS `' . $t . '`');
            }
        } finally {
            $db->query('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private static function stageFromDump($dumpPath, $allowedTables) {
        self::dropStagingPerfexTables($allowedTables);

        $handle = fopen($dumpPath, 'r');
        if (!$handle) {
            throw new Exception('Dump-Datei konnte nicht geöffnet werden.');
        }

        $stmt = '';
        $inString = false;
        $escaped = false;
        $executed = 0;
        $skipped = 0;

        while (($line = fgets($handle)) !== false) {
            $trimmed = ltrim($line);
            if (!$inString && ($trimmed === '' || strpos($trimmed, '--') === 0 || strpos($trimmed, '#') === 0)) {
                continue;
            }
            $stmt .= $line;
            $len = strlen($line);
            for ($i = 0; $i < $len; $i++) {
                $ch = $line[$i];
                if ($inString) {
                    if ($escaped) {
                        $escaped = false;
                    } elseif ($ch === '\\') {
                        $escaped = true;
                    } elseif ($ch === "'") {
                        $inString = false;
                    }
                    continue;
                }
                if ($ch === "'") {
                    $inString = true;
                    continue;
                }
                if ($ch === ';') {
                    $sql = trim($stmt);
                    $stmt = '';
                    if ($sql === '') {
                        continue;
                    }
                    if (self::statementTargetsAllowedTable($sql, $allowedTables)) {
                        db()->query($sql);
                        $executed++;
                    } else {
                        $skipped++;
                    }
                }
            }
        }
        fclose($handle);

        return ['executed' => $executed, 'skipped' => $skipped];
    }

    private static function mapGet($entity, $perfexId) {
        $r = db()->fetchOne(
            'SELECT local_id FROM import_perfex_map WHERE entity_type = ? AND perfex_id = ?',
            [$entity, (int) $perfexId]
        );
        return $r ? (int) $r['local_id'] : null;
    }

    /**
     * Liefert gemappte lokale ID nur, wenn der Datensatz noch existiert.
     * Verhindert „totes“ Mapping nach manuellem Löschen im CRM (sonst: immer nur gemappt, nie neu).
     */
    private static function mapGetValid($entity, $perfexId) {
        $localId = self::mapGet($entity, $perfexId);
        if ($localId === null) {
            return null;
        }
        $table = null;
        if ($entity === 'customer') {
            $table = 'customers';
        } elseif ($entity === 'contact') {
            $table = 'customer_contacts';
        } elseif ($entity === 'project') {
            $table = 'projects';
        } elseif ($entity === 'offer') {
            $table = 'offers';
        } elseif ($entity === 'proposal') {
            $table = 'offers';
        } elseif ($entity === 'invoice') {
            $table = 'invoices';
        } elseif ($entity === 'credit') {
            $table = 'credit_notes';
        } elseif ($entity === 'order') {
            $table = 'orders';
        } elseif ($entity === 'invoice_payment') {
            $table = 'payments';
        }
        if ($table === null || !db()->tableExists($table)) {
            return $localId;
        }
        $exists = db()->fetchOne("SELECT id FROM {$table} WHERE id = ?", [$localId]);
        if ($exists) {
            return $localId;
        }
        db()->delete('import_perfex_map', 'entity_type = ? AND perfex_id = ?', [$entity, (int) $perfexId]);
        return null;
    }

    private static function mapUpsert($entity, $perfexId, $localId) {
        $r = db()->fetchOne(
            'SELECT id FROM import_perfex_map WHERE entity_type = ? AND perfex_id = ?',
            [$entity, (int) $perfexId]
        );
        if ($r) {
            db()->update('import_perfex_map', ['local_id' => (int) $localId], 'id = ?', [(int) $r['id']]);
            return;
        }
        db()->insert('import_perfex_map', [
            'entity_type' => $entity,
            'perfex_id' => (int) $perfexId,
            'local_id' => (int) $localId,
        ]);
    }

    private static function valOrNull($v) {
        if ($v === null) return null;
        $s = trim((string) $v);
        if ($s === '' || $s === 'NULL' || $s === '0000-00-00' || $s === '0000-00-00 00:00:00') return null;
        return $s;
    }

    /**
     * Perfex tblcontacts: je nach Version/Export heißt die Kundenreferenz unterschiedlich.
     * Übliche Kandidaten: userid (älter), user_id, clientid (wie bei Projekten/Rechnungen).
     */
    private static function perfexContactClientUserId(array $row) {
        foreach (['userid', 'user_id', 'clientid', 'customer_id', 'client_id'] as $k) {
            if (!array_key_exists($k, $row)) {
                continue;
            }
            $id = (int) $row[$k];
            if ($id > 0) {
                return $id;
            }
        }
        return 0;
    }

    /**
     * Perfex-Rechnungen/Angebote/Gutschriften: Kundenreferenz je nach Export/Version.
     */
    private static function perfexRelClientUserId(array $row) {
        foreach (['clientid', 'userid', 'customer_id', 'user_id', 'client_id'] as $k) {
            if (!array_key_exists($k, $row)) {
                continue;
            }
            $id = (int) $row[$k];
            if ($id > 0) {
                return $id;
            }
        }
        return 0;
    }

    /**
     * Perfex tblproposals: Kunde über rel_type/rel_id (typ. customer + userid).
     */
    private static function perfexProposalCustomerId(array $row) {
        $rt = strtolower(trim((string) ($row['rel_type'] ?? '')));
        $rid = (int) ($row['rel_id'] ?? 0);
        if (($rt === 'customer' || $rt === 'client' || $rt === 'tblclients') && $rid > 0) {
            return $rid;
        }
        return self::perfexRelClientUserId($row);
    }

    /**
     * Anzeige-/Belegnummer: formatted_number oder prefix + number (Perfex berechnet oft nur in der App).
     */
    private static function perfexDocumentLabel(array $row, $perfexId, $fallbackPrefix = 'Perfex #') {
        $fn = self::valOrNull($row['formatted_number'] ?? null);
        if ($fn !== null) {
            return $fn;
        }
        $prefix = self::valOrNull($row['prefix'] ?? null) ?? '';
        $num = isset($row['number']) ? trim((string) (int) $row['number']) : '';
        if ($prefix !== '' || ($num !== '' && $num !== '0')) {
            return trim($prefix . $num);
        }
        return $fallbackPrefix . (int) $perfexId;
    }

    /**
     * Angebotsnummer aus Perfex-Daten (nicht aus subject — der ist der Titel/Betreff).
     * tblproposals im SQL-Dump hat oft keine formatted_number/prefix/number; dann wie Perfex: ID,
     * ggf. mit proposal_number_prefix aus tbloptions (wenn im Dump mit importiert).
     */
    private static function perfexProposalOfferPreferredNumber(array $row, $proposalId) {
        $pid = (int) $proposalId;
        $label = trim(self::perfexDocumentLabel($row, $pid, ''));
        if ($label === '') {
            $label = (string) $pid;
        }
        if (db()->tableExists('tbloptions')) {
            $opt = db()->fetchOne("SELECT value FROM tbloptions WHERE name = 'proposal_number_prefix' LIMIT 1");
            $pfx = isset($opt['value']) ? trim((string) $opt['value']) : '';
            if ($pfx !== '' && preg_match('/^\d+$/', $label)) {
                $label = $pfx . $label;
            }
        }
        return $label;
    }

    private static function countryName($countryId) {
        $id = (int) $countryId;
        if ($id === 15 || $id === 0) return 'Österreich';
        return 'Deutschland';
    }

    private static function mapProjectStatus($status) {
        $s = (int) $status;
        if ($s === 1) return 'planning';
        if ($s === 2) return 'active';
        if ($s === 3) return 'on_hold';
        if ($s === 4) return 'completed';
        if ($s === 5) return 'cancelled';
        return 'active';
    }

    private static function mapOfferStatus($status) {
        $s = (int) $status;
        if ($s === 1) return 'draft';
        if ($s === 2) return 'sent';
        if ($s === 3) return 'expired';
        if ($s === 4) return 'accepted';
        if ($s === 5) return 'rejected';
        return 'draft';
    }

    /**
     * Perfex tblproposals → offers.status
     *
     * Übliche Konstanten (Perfex, z. B. proposals_helper): 6=Entwurf, 4=Gesendet, 1=Offen,
     * 5=Verhandlung/überarbeitet, 2=Abgelehnt, 3=Angenommen; optional 7=Überarbeitet → wie „offen“.
     * Wenn bereits Rechnung oder Auftrag (Estimate) aus dem Proposal: im CRM „accepted“.
     */
    private static function mapProposalStatusFromRow(array $r) {
        $s = (int) ($r['status'] ?? 0);
        $invoiceId = (int) ($r['invoice_id'] ?? 0);
        $estimateId = (int) ($r['estimate_id'] ?? 0);
        if ($s !== 6 && ($invoiceId > 0 || $estimateId > 0)) {
            return 'accepted';
        }
        switch ($s) {
            case 6:
                return 'draft';
            case 2:
                return 'rejected';
            case 3:
                return 'accepted';
            case 4:
            case 1:
            case 5:
            case 7:
                return 'sent';
            default:
                return 'draft';
        }
    }

    /**
     * Perfex tblestimates → orders.status
     *
     * Übliche Konstanten (Perfex Estimates): 1=Entwurf, 2=Gesendet, 3=Abgelaufen,
     * 4=Angenommen, 5=Abgelehnt.
     * Mit verknüpfter Rechnung (invoiceid): Auftrag im CRM „completed“ (abgerechnet).
     */
    private static function mapEstimateOrderStatusFromRow(array $r) {
        $invLink = (int) ($r['invoiceid'] ?? $r['invoice_id'] ?? 0);
        if ($invLink > 0) {
            return 'completed';
        }
        $s = (int) ($r['status'] ?? 0);
        switch ($s) {
            case 5:
                return 'cancelled';
            case 3:
                return 'cancelled';
            case 4:
                return 'confirmed';
            case 2:
                return 'in_progress';
            case 1:
                return 'draft';
            default:
                return 'confirmed';
        }
    }

    private static function mapInvoiceStatus($status) {
        $s = (int) $status;
        if ($s === 6) return 'draft';
        if ($s === 2) return 'paid';
        if ($s === 3) return 'partially_paid';
        if ($s === 4) return 'overdue';
        if ($s === 5) return 'cancelled';
        return 'sent';
    }

    private static function mapCreditStatus($status) {
        $s = (int) $status;
        if ($s === 2) return 'refunded';
        if ($s === 1) return 'sent';
        return 'draft';
    }

    /**
     * Projektzuordnung robust auflösen:
     * 1) import_perfex_map
     * 2) projektnummer "PFX-P<id>" (falls Mapping fehlt/gelöscht wurde)
     */
    private static function resolveLocalProjectId($perfexProjectId) {
        $pid = (int) $perfexProjectId;
        if ($pid <= 0) {
            return null;
        }
        $mapped = self::mapGetValid('project', $pid);
        if ($mapped !== null) {
            return $mapped;
        }
        $nr = 'PFX-P' . $pid;
        $row = db()->fetchOne('SELECT id FROM projects WHERE project_number = ?', [$nr]);
        if ($row) {
            $localId = (int) $row['id'];
            self::mapUpsert('project', $pid, $localId);
            return $localId;
        }
        return null;
    }

    private static function uniqueNumber($table, $column, $preferred, $fallbackPrefix, $perfexId, $maxLen) {
        $base = trim((string) $preferred);
        if ($base === '' || strlen($base) > $maxLen) {
            $base = $fallbackPrefix . $perfexId;
        }
        if (strlen($base) > $maxLen) {
            $base = substr($base, 0, $maxLen);
        }
        $exists = db()->fetchOne("SELECT id FROM {$table} WHERE {$column} = ?", [$base]);
        if (!$exists) return $base;
        $alt = $fallbackPrefix . $perfexId;
        if (strlen($alt) > $maxLen) $alt = substr($alt, 0, $maxLen);
        $i = 2;
        $candidate = $alt;
        while (db()->fetchOne("SELECT id FROM {$table} WHERE {$column} = ?", [$candidate])) {
            $suffix = '-' . $i;
            $candidate = substr($alt, 0, max(1, $maxLen - strlen($suffix))) . $suffix;
            $i++;
        }
        return $candidate;
    }

    private static function importCustomers() {
        $rows = db()->fetchAll('SELECT * FROM tblclients ORDER BY userid ASC');
        $stats = ['total' => count($rows), 'created' => 0, 'mapped' => 0, 'skipped' => 0];
        foreach ($rows as $r) {
            $pid = (int) ($r['userid'] ?? 0);
            if ($pid <= 0) { $stats['skipped']++; continue; }
            if (self::mapGetValid('customer', $pid) !== null) { $stats['mapped']++; continue; }
            $nr = 'PFX-C' . $pid;
            $existing = db()->fetchOne('SELECT id FROM customers WHERE customer_number = ?', [$nr]);
            if ($existing) { self::mapUpsert('customer', $pid, (int)$existing['id']); $stats['mapped']++; continue; }
            $id = (int) db()->insert('customers', [
                'customer_number' => $nr,
                'company_name' => self::valOrNull($r['company']) ?? ('Perfex Kunde #' . $pid),
                'email' => self::valOrNull($r['email_secondary']),
                'phone' => self::valOrNull($r['phonenumber']),
                'website' => self::valOrNull($r['website']),
                'vat_id' => self::valOrNull($r['vat']),
                'street' => self::valOrNull($r['address']),
                'zip_code' => self::valOrNull($r['zip']),
                'city' => self::valOrNull($r['city']),
                'country' => self::countryName($r['country'] ?? 0),
                'billing_street' => self::valOrNull($r['billing_street']) ?? self::valOrNull($r['address']),
                'billing_zip_code' => self::valOrNull($r['billing_zip']) ?? self::valOrNull($r['zip']),
                'billing_city' => self::valOrNull($r['billing_city']) ?? self::valOrNull($r['city']),
                'billing_country' => self::countryName($r['billing_country'] ?? ($r['country'] ?? 0)),
                'status' => ((int)($r['active'] ?? 1) === 1) ? 'active' : 'inactive',
                'created_at' => self::valOrNull($r['datecreated']) ?? date('Y-m-d H:i:s'),
            ]);
            self::mapUpsert('customer', $pid, $id);
            $stats['created']++;
        }
        return $stats;
    }

    private static function importContacts() {
        $rows = db()->fetchAll('SELECT * FROM tblcontacts ORDER BY id ASC');
        $stats = ['total' => count($rows), 'created' => 0, 'mapped' => 0, 'skipped' => 0];
        foreach ($rows as $r) {
            $pid = (int)($r['id'] ?? 0);
            $pc = self::perfexContactClientUserId($r);
            if ($pid <= 0 || $pc <= 0) { $stats['skipped']++; continue; }
            if (self::mapGetValid('contact', $pid) !== null) { $stats['mapped']++; continue; }
            $cid = self::mapGetValid('customer', $pc);
            if ($cid === null) { $stats['skipped']++; continue; }

            $email = self::valOrNull($r['email'] ?? null);
            if ($email !== null) {
                $dup = db()->fetchOne(
                    'SELECT id FROM customer_contacts WHERE customer_id = ? AND email = ? LIMIT 1',
                    [$cid, $email]
                );
                if ($dup) {
                    self::mapUpsert('contact', $pid, (int) $dup['id']);
                    $stats['mapped']++;
                    continue;
                }
            }

            $id = (int) db()->insert('customer_contacts', [
                'customer_id' => $cid,
                'first_name' => self::valOrNull($r['firstname']) ?? 'Kontakt',
                'last_name' => self::valOrNull($r['lastname']) ?? '',
                'email' => self::valOrNull($r['email']),
                'phone' => self::valOrNull($r['phonenumber']),
                'position' => self::valOrNull($r['title']),
                'is_main_contact' => ((int)($r['is_primary'] ?? 0) === 1) ? 1 : 0,
                'created_at' => self::valOrNull($r['datecreated']) ?? date('Y-m-d H:i:s'),
            ]);
            self::mapUpsert('contact', $pid, $id);
            $stats['created']++;
        }
        return $stats;
    }

    private static function importProjects() {
        $rows = db()->fetchAll('SELECT * FROM tblprojects ORDER BY id ASC');
        $stats = ['total' => count($rows), 'created' => 0, 'mapped' => 0, 'skipped' => 0];
        foreach ($rows as $r) {
            $pid = (int)($r['id'] ?? 0);
            $pc = (int)($r['clientid'] ?? 0);
            if ($pid <= 0 || $pc <= 0) { $stats['skipped']++; continue; }
            if (self::mapGetValid('project', $pid) !== null) { $stats['mapped']++; continue; }
            $cid = self::mapGetValid('customer', $pc);
            if ($cid === null) { $stats['skipped']++; continue; }
            $nr = 'PFX-P' . $pid;
            $id = (int) db()->insert('projects', [
                'project_number' => $nr,
                'customer_id' => $cid,
                'name' => self::valOrNull($r['name']) ?? ('Perfex Projekt #' . $pid),
                'description' => self::valOrNull($r['description']),
                'status' => self::mapProjectStatus($r['status'] ?? 0),
                'start_date' => self::valOrNull($r['start_date']),
                'end_date' => self::valOrNull($r['deadline']),
                'planned_hours' => (float)($r['estimated_hours'] ?? 0),
                'budget' => (float)($r['project_cost'] ?? 0),
                'hourly_rate' => (float)($r['project_rate_per_hour'] ?? 0),
                'created_at' => self::valOrNull($r['project_created']) ?? date('Y-m-d H:i:s'),
            ]);
            self::mapUpsert('project', $pid, $id);
            $stats['created']++;
        }
        return $stats;
    }

    /**
     * Schritt „offers“: mit tblproposals wie im aktuellen Perfex (Proposals=Angebote, Estimates=Aufträge),
     * sonst Fallback tblestimates → Angebote (ältere Importe).
     */
    private static function importOffersStep() {
        if (db()->tableExists('tblproposals')) {
            $offers = self::importProposals();
            $orders = self::importEstimatesToOrders();
            $links = self::linkOrdersToProposalsByEstimateId();
            return [
                'offers' => $offers,
                'orders' => $orders,
                'order_proposal_links' => $links,
            ];
        }
        return ['offers' => self::importEstimatesAsLegacyOffers()];
    }

    /**
     * Perfex tblproposals → offers (import_perfex_map entity „proposal“, perfex_id = Proposal-ID).
     */
    private static function importProposals() {
        if (!db()->tableExists('tblproposals')) {
            return ['total' => 0, 'created' => 0, 'mapped' => 0, 'items' => 0, 'skipped' => 0];
        }
        $rows = db()->fetchAll('SELECT * FROM tblproposals ORDER BY id ASC');
        $stats = ['total' => count($rows), 'created' => 0, 'mapped' => 0, 'items' => 0, 'skipped' => 0];
        foreach ($rows as $r) {
            $pid = (int) ($r['id'] ?? 0);
            $pc = self::perfexProposalCustomerId($r);
            if ($pid <= 0 || $pc <= 0) {
                $stats['skipped']++;
                continue;
            }
            if (self::mapGetValid('proposal', $pid) !== null) {
                $stats['mapped']++;
                continue;
            }
            $cid = self::mapGetValid('customer', $pc);
            if ($cid === null) {
                $stats['skipped']++;
                continue;
            }
            $title = self::valOrNull($r['subject'] ?? null) ?? ('Perfex Proposal #' . $pid);
            $number = self::uniqueNumber(
                'offers',
                'offer_number',
                self::perfexProposalOfferPreferredNumber($r, $pid),
                'PFX-PR',
                $pid,
                20
            );
            $proj = (int) ($r['project_id'] ?? 0);
            $projectId = self::resolveLocalProjectId($proj);
            $taxRate = ((float) ($r['subtotal'] ?? 0)) > 0
                ? (((float) ($r['total_tax'] ?? 0) * 100.0) / (float) $r['subtotal'])
                : 20;
            $content = self::valOrNull($r['content'] ?? null);
            if ($content === '{proposal_items}') {
                $content = null;
            }
            $oid = (int) db()->insert('offers', [
                'offer_number' => $number,
                'customer_id' => $cid,
                'project_id' => $projectId,
                'title' => $title,
                'description' => $content,
                'status' => self::mapProposalStatusFromRow($r),
                'valid_until' => self::valOrNull($r['open_till'] ?? null),
                'subtotal' => (float) ($r['subtotal'] ?? 0),
                'discount_percent' => (float) ($r['discount_percent'] ?? 0),
                'discount_amount' => (float) ($r['discount_total'] ?? 0),
                'tax_rate' => $taxRate,
                'tax_amount' => (float) ($r['total_tax'] ?? 0),
                'total_amount' => (float) ($r['total'] ?? 0),
                'notes' => null,
                'internal_notes' => null,
                'created_at' => self::valOrNull($r['datecreated']) ?? date('Y-m-d H:i:s'),
            ]);
            self::mapUpsert('proposal', $pid, $oid);
            $items = db()->fetchAll(
                "SELECT * FROM tblitemable WHERE rel_type IN ('proposal','proposals') AND rel_id = ? ORDER BY COALESCE(item_order,id)",
                [$pid]
            );
            $pos = 1;
            foreach ($items as $it) {
                $desc = trim((string) ($it['description'] ?? ''));
                $ld = trim((string) ($it['long_description'] ?? ''));
                if ($ld !== '') {
                    $desc .= ($desc !== '' ? "\n" : '') . $ld;
                }
                $qty = (float) ($it['qty'] ?? 0);
                $rate = (float) ($it['rate'] ?? 0);
                $disc = (float) ($it['line_discount_rate'] ?? 0);
                $total = $qty * $rate * (1 - ($disc / 100.0));
                db()->insert('offer_items', [
                    'offer_id' => $oid,
                    'position' => $pos++,
                    'description' => $desc !== '' ? $desc : 'Position',
                    'quantity' => $qty,
                    'unit' => self::valOrNull($it['unit']) ?? 'Stk',
                    'unit_price' => $rate,
                    'discount_percent' => $disc,
                    'total_price' => $total,
                ]);
                $stats['items']++;
            }
            $stats['created']++;
        }
        return $stats;
    }

    /**
     * Legacy: nur tblestimates im Dump (ohne tblproposals) → wie früher Angebote aus Estimates.
     * import_perfex_map entity „offer“, perfex_id = Estimate-ID.
     */
    private static function importEstimatesAsLegacyOffers() {
        if (!db()->tableExists('tblestimates')) {
            return ['total' => 0, 'created' => 0, 'mapped' => 0, 'items' => 0, 'skipped' => 0];
        }
        $rows = db()->fetchAll('SELECT * FROM tblestimates ORDER BY id ASC');
        $stats = ['total' => count($rows), 'created' => 0, 'mapped' => 0, 'items' => 0, 'skipped' => 0];
        foreach ($rows as $r) {
            $pid = (int) ($r['id'] ?? 0);
            $pc = self::perfexRelClientUserId($r);
            if ($pid <= 0 || $pc <= 0) {
                $stats['skipped']++;
                continue;
            }
            if (self::mapGetValid('offer', $pid) !== null) {
                $stats['mapped']++;
                continue;
            }
            $cid = self::mapGetValid('customer', $pc);
            if ($cid === null) {
                $stats['skipped']++;
                continue;
            }
            $docLabel = self::perfexDocumentLabel($r, $pid, 'Perfex Angebot #');
            $number = self::uniqueNumber('offers', 'offer_number', $docLabel, 'PFX-O', $pid, 20);
            $proj = (int) ($r['project_id'] ?? 0);
            $projectId = self::resolveLocalProjectId($proj);
            $taxRate = ((float) ($r['subtotal'] ?? 0)) > 0
                ? (((float) ($r['total_tax'] ?? 0) * 100.0) / (float) $r['subtotal'])
                : 20;
            $oid = (int) db()->insert('offers', [
                'offer_number' => $number,
                'customer_id' => $cid,
                'project_id' => $projectId,
                'title' => $docLabel,
                'description' => self::valOrNull($r['clientnote']),
                'status' => self::mapOfferStatus($r['status'] ?? 0),
                'valid_until' => self::valOrNull($r['expirydate']),
                'subtotal' => (float) ($r['subtotal'] ?? 0),
                'discount_percent' => (float) ($r['discount_percent'] ?? 0),
                'discount_amount' => (float) ($r['discount_total'] ?? 0),
                'tax_rate' => $taxRate,
                'tax_amount' => (float) ($r['total_tax'] ?? 0),
                'total_amount' => (float) ($r['total'] ?? 0),
                'notes' => self::valOrNull($r['terms']),
                'internal_notes' => self::valOrNull($r['adminnote']),
                'created_at' => self::valOrNull($r['datecreated']) ?? date('Y-m-d H:i:s'),
            ]);
            self::mapUpsert('offer', $pid, $oid);
            $items = db()->fetchAll(
                "SELECT * FROM tblitemable WHERE rel_type IN ('estimate','estimates') AND rel_id = ? ORDER BY COALESCE(item_order,id)",
                [$pid]
            );
            $pos = 1;
            foreach ($items as $it) {
                $desc = trim((string) ($it['description'] ?? ''));
                $ld = trim((string) ($it['long_description'] ?? ''));
                if ($ld !== '') {
                    $desc .= ($desc !== '' ? "\n" : '') . $ld;
                }
                $qty = (float) ($it['qty'] ?? 0);
                $rate = (float) ($it['rate'] ?? 0);
                $disc = (float) ($it['line_discount_rate'] ?? 0);
                $total = $qty * $rate * (1 - ($disc / 100.0));
                db()->insert('offer_items', [
                    'offer_id' => $oid,
                    'position' => $pos++,
                    'description' => $desc !== '' ? $desc : 'Position',
                    'quantity' => $qty,
                    'unit' => self::valOrNull($it['unit']) ?? 'Stk',
                    'unit_price' => $rate,
                    'discount_percent' => $disc,
                    'total_price' => $total,
                ]);
                $stats['items']++;
            }
            $stats['created']++;
        }
        return $stats;
    }

    /**
     * Perfex tblestimates → orders (import_perfex_map entity „order“, perfex_id = Estimate-ID).
     */
    private static function importEstimatesToOrders() {
        if (!db()->tableExists('orders') || !db()->tableExists('tblestimates')) {
            return ['total' => 0, 'created' => 0, 'mapped' => 0, 'skipped' => 0, 'items' => 0];
        }
        $rows = db()->fetchAll('SELECT * FROM tblestimates ORDER BY id ASC');
        $stats = ['total' => count($rows), 'created' => 0, 'mapped' => 0, 'skipped' => 0, 'items' => 0];
        foreach ($rows as $r) {
            $eid = (int) ($r['id'] ?? 0);
            $pc = self::perfexRelClientUserId($r);
            if ($eid <= 0 || $pc <= 0) {
                $stats['skipped']++;
                continue;
            }
            if (self::mapGetValid('order', $eid) !== null) {
                $stats['mapped']++;
                continue;
            }
            $cid = self::mapGetValid('customer', $pc);
            if ($cid === null) {
                $stats['skipped']++;
                continue;
            }
            $docLabel = self::perfexDocumentLabel($r, $eid, 'Perfex Auftrag #');
            $number = self::uniqueNumber('orders', 'order_number', $docLabel, 'PFX-AU', $eid, 20);
            $proj = (int) ($r['project_id'] ?? 0);
            $projectId = self::resolveLocalProjectId($proj);
            $taxRate = ((float) ($r['subtotal'] ?? 0)) > 0
                ? (((float) ($r['total_tax'] ?? 0) * 100.0) / (float) $r['subtotal'])
                : 20;
            $orderDate = self::valOrNull($r['date'] ?? null) ?? date('Y-m-d');
            if (strlen($orderDate) > 10) {
                $orderDate = substr($orderDate, 0, 10);
            }
            $orderId = (int) db()->insert('orders', [
                'order_number' => $number,
                'offer_id' => null,
                'customer_id' => $cid,
                'contact_id' => null,
                'project_id' => $projectId,
                'user_id' => null,
                'title' => $docLabel,
                'description' => self::valOrNull($r['clientnote']),
                'status' => self::mapEstimateOrderStatusFromRow($r),
                'order_date' => $orderDate,
                'subtotal' => (float) ($r['subtotal'] ?? 0),
                'discount_percent' => (float) ($r['discount_percent'] ?? 0),
                'discount_amount' => (float) ($r['discount_total'] ?? 0),
                'tax_rate' => $taxRate,
                'tax_amount' => (float) ($r['total_tax'] ?? 0),
                'total_amount' => (float) ($r['total'] ?? 0),
                'notes' => self::valOrNull($r['terms']),
                'internal_notes' => self::valOrNull($r['adminnote']),
            ]);
            self::mapUpsert('order', $eid, $orderId);
            $items = db()->fetchAll(
                "SELECT * FROM tblitemable WHERE rel_type IN ('estimate','estimates') AND rel_id = ? ORDER BY COALESCE(item_order,id)",
                [$eid]
            );
            $pos = 1;
            foreach ($items as $it) {
                $desc = trim((string) ($it['description'] ?? ''));
                $ld = trim((string) ($it['long_description'] ?? ''));
                if ($ld !== '') {
                    $desc .= ($desc !== '' ? "\n" : '') . $ld;
                }
                $qty = (float) ($it['qty'] ?? 0);
                $rate = (float) ($it['rate'] ?? 0);
                $disc = (float) ($it['line_discount_rate'] ?? 0);
                $total = $qty * $rate * (1 - ($disc / 100.0));
                $itemRow = [
                    'order_id' => $orderId,
                    'position' => $pos++,
                    'description' => $desc !== '' ? $desc : 'Position',
                    'quantity' => $qty,
                    'unit' => self::valOrNull($it['unit']) ?? 'Stk',
                    'unit_price' => $rate,
                    'discount_percent' => $disc,
                    'total_price' => $total,
                ];
                if (db()->columnExists('order_items', 'item_type')) {
                    $itemRow['item_type'] = 'normal';
                }
                db()->insert('order_items', $itemRow);
                $stats['items']++;
            }
            $stats['created']++;
        }
        return $stats;
    }

    /**
     * Proposal.estimate_id → orders.offer_id (Angebot, aus dem der Auftrag entstand).
     */
    private static function linkOrdersToProposalsByEstimateId() {
        if (!db()->tableExists('tblproposals') || !db()->tableExists('orders')) {
            return ['total' => 0, 'linked' => 0, 'skipped' => 0];
        }
        $rows = db()->fetchAll('SELECT id, estimate_id FROM tblproposals WHERE estimate_id IS NOT NULL AND estimate_id > 0 ORDER BY id ASC');
        $stats = ['total' => count($rows), 'linked' => 0, 'skipped' => 0];
        foreach ($rows as $r) {
            $propId = (int) ($r['id'] ?? 0);
            $estId = (int) ($r['estimate_id'] ?? 0);
            if ($propId <= 0 || $estId <= 0) {
                $stats['skipped']++;
                continue;
            }
            $orderLocal = self::mapGetValid('order', $estId);
            $offerLocal = self::mapGetValid('proposal', $propId);
            if ($orderLocal === null || $offerLocal === null) {
                $stats['skipped']++;
                continue;
            }
            db()->update('orders', ['offer_id' => $offerLocal], 'id = ?', [$orderLocal]);
            $stats['linked']++;
        }
        return $stats;
    }

    private static function importInvoices() {
        $rows = db()->fetchAll('SELECT * FROM tblinvoices ORDER BY id ASC');
        $stats = ['total' => count($rows), 'created' => 0, 'mapped' => 0, 'items' => 0, 'skipped' => 0];
        foreach ($rows as $r) {
            $pid = (int)($r['id'] ?? 0);
            $pc = self::perfexRelClientUserId($r);
            if ($pid <= 0 || $pc <= 0) { $stats['skipped']++; continue; }
            if (self::mapGetValid('invoice', $pid) !== null) { $stats['mapped']++; continue; }
            $cid = self::mapGetValid('customer', $pc);
            if ($cid === null) { $stats['skipped']++; continue; }
            $docLabel = self::perfexDocumentLabel($r, $pid, 'Perfex Rechnung #');
            $number = self::uniqueNumber('invoices', 'invoice_number', $docLabel, 'PFX-I', $pid, 40);
            $proj = (int)($r['project_id'] ?? 0);
            $projectId = self::resolveLocalProjectId($proj);
            $taxRate = ((float)($r['subtotal'] ?? 0)) > 0 ? (((float)($r['total_tax'] ?? 0) * 100.0) / (float)$r['subtotal']) : 20;
            $iid = (int) db()->insert('invoices', [
                'invoice_number' => $number,
                'customer_id' => $cid,
                'project_id' => $projectId,
                'title' => $docLabel,
                'description' => self::valOrNull($r['clientnote']),
                'status' => self::mapInvoiceStatus($r['status'] ?? 0),
                'invoice_date' => self::valOrNull($r['date']),
                'due_date' => self::valOrNull($r['duedate']),
                'subtotal' => (float)($r['subtotal'] ?? 0),
                'discount_percent' => (float)($r['discount_percent'] ?? 0),
                'discount_amount' => (float)($r['discount_total'] ?? 0),
                'tax_rate' => $taxRate,
                'tax_amount' => (float)($r['total_tax'] ?? 0),
                'total_amount' => (float)($r['total'] ?? 0),
                'notes' => self::valOrNull($r['terms']),
                'internal_notes' => self::valOrNull($r['adminnote']),
                'created_at' => self::valOrNull($r['datecreated']) ?? date('Y-m-d H:i:s'),
            ]);
            self::mapUpsert('invoice', $pid, $iid);
            $depProp = (int) ($r['deposit_from_proposal_id'] ?? 0);
            $depEst = (int) ($r['deposit_from_estimate_id'] ?? 0);
            if ($depProp > 0 || $depEst > 0) {
                $updInv = [];
                if ($depProp > 0) {
                    $oid = self::mapGetValid('proposal', $depProp);
                    if ($oid === null) {
                        $oid = self::mapGetValid('offer', $depProp);
                    }
                    if ($oid !== null) {
                        $updInv['offer_id'] = $oid;
                    }
                }
                if ($depEst > 0) {
                    $ord = self::mapGetValid('order', $depEst);
                    if ($ord !== null) {
                        $updInv['order_id'] = $ord;
                    }
                }
                if ($updInv !== []) {
                    db()->update('invoices', $updInv, 'id = ?', [$iid]);
                }
            }
            $items = db()->fetchAll("SELECT * FROM tblitemable WHERE rel_type = 'invoice' AND rel_id = ? ORDER BY COALESCE(item_order,id)", [$pid]);
            $pos = 1;
            foreach ($items as $it) {
                $desc = trim((string)($it['description'] ?? ''));
                $ld = trim((string)($it['long_description'] ?? ''));
                if ($ld !== '') $desc .= ($desc !== '' ? "\n" : '') . $ld;
                $qty = (float)($it['qty'] ?? 0);
                $rate = (float)($it['rate'] ?? 0);
                $disc = (float)($it['line_discount_rate'] ?? 0);
                $total = $qty * $rate * (1 - ($disc / 100.0));
                db()->insert('invoice_items', [
                    'invoice_id' => $iid,
                    'position' => $pos++,
                    'description' => $desc !== '' ? $desc : 'Position',
                    'quantity' => $qty,
                    'unit' => self::valOrNull($it['unit']) ?? 'Stk',
                    'unit_price' => $rate,
                    'discount_percent' => $disc,
                    'total_price' => $total,
                ]);
                $stats['items']++;
            }
            $stats['created']++;
        }
        return $stats;
    }

    private static function importCredits() {
        $rows = db()->fetchAll('SELECT * FROM tblcreditnotes ORDER BY id ASC');
        $stats = ['total' => count($rows), 'created' => 0, 'mapped' => 0, 'items' => 0, 'skipped' => 0];
        foreach ($rows as $r) {
            $pid = (int)($r['id'] ?? 0);
            $pc = self::perfexRelClientUserId($r);
            if ($pid <= 0 || $pc <= 0) { $stats['skipped']++; continue; }
            if (self::mapGetValid('credit', $pid) !== null) { $stats['mapped']++; continue; }
            $cid = self::mapGetValid('customer', $pc);
            if ($cid === null) { $stats['skipped']++; continue; }
            $refNo = self::valOrNull($r['reference_no']);
            $invoiceId = null;
            $invoiceProjectId = null;
            if ($refNo !== null) {
                $inv = db()->fetchOne('SELECT id, project_id FROM invoices WHERE invoice_number = ?', [$refNo]);
                if ($inv) {
                    $invoiceId = (int)$inv['id'];
                    $invoiceProjectId = isset($inv['project_id']) ? (int)$inv['project_id'] : null;
                    if ($invoiceProjectId === 0) {
                        $invoiceProjectId = null;
                    }
                }
            }
            if ($invoiceId === null) {
                $perfexInvRef = (int) ($r['invoiceid'] ?? $r['invoice_id'] ?? 0);
                if ($perfexInvRef > 0) {
                    $mappedInvId = self::mapGetValid('invoice', $perfexInvRef);
                    if ($mappedInvId !== null) {
                        $inv = db()->fetchOne('SELECT id, project_id FROM invoices WHERE id = ?', [$mappedInvId]);
                        if ($inv) {
                            $invoiceId = (int) $inv['id'];
                            $invoiceProjectId = isset($inv['project_id']) ? (int) $inv['project_id'] : null;
                            if ($invoiceProjectId === 0) {
                                $invoiceProjectId = null;
                            }
                        }
                    }
                }
            }
            if ($invoiceId === null) {
                $anyInv = db()->fetchOne('SELECT id, project_id FROM invoices WHERE customer_id = ? ORDER BY id DESC LIMIT 1', [$cid]);
                $invoiceId = $anyInv ? (int)$anyInv['id'] : null;
                if ($anyInv && isset($anyInv['project_id'])) {
                    $invoiceProjectId = (int)$anyInv['project_id'];
                    if ($invoiceProjectId === 0) {
                        $invoiceProjectId = null;
                    }
                }
            }
            if ($invoiceId === null) {
                $stats['skipped']++;
                continue;
            }
            $cnLabel = self::perfexDocumentLabel($r, $pid, 'Perfex Gutschrift #');
            $number = self::uniqueNumber('credit_notes', 'credit_note_number', $cnLabel, 'PFX-CN', $pid, 20);
            $taxRate = ((float)($r['subtotal'] ?? 0)) > 0 ? (((float)($r['total_tax'] ?? 0) * 100.0) / (float)$r['subtotal']) : 20;
            $cnData = [
                'credit_note_number' => $number,
                'invoice_id' => $invoiceId,
                'customer_id' => $cid,
                'reason' => self::valOrNull($r['clientnote']) ?? self::valOrNull($r['adminnote']),
                'status' => self::mapCreditStatus($r['status'] ?? 0),
                'credit_date' => self::valOrNull($r['date']),
                'subtotal' => (float)($r['subtotal'] ?? 0),
                'tax_rate' => $taxRate,
                'tax_amount' => (float)($r['total_tax'] ?? 0),
                'total_amount' => (float)($r['total'] ?? 0),
                'notes' => self::valOrNull($r['terms']),
                'created_at' => self::valOrNull($r['datecreated']) ?? date('Y-m-d H:i:s'),
            ];
            if (db()->columnExists('credit_notes', 'project_id') && $invoiceProjectId !== null && $invoiceProjectId > 0) {
                $cnData['project_id'] = $invoiceProjectId;
            }
            $cnId = (int) db()->insert('credit_notes', $cnData);
            self::mapUpsert('credit', $pid, $cnId);
            $items = db()->fetchAll("SELECT * FROM tblitemable WHERE rel_type = 'credit_note' AND rel_id = ? ORDER BY COALESCE(item_order,id)", [$pid]);
            $pos = 1;
            foreach ($items as $it) {
                $desc = trim((string)($it['description'] ?? ''));
                $ld = trim((string)($it['long_description'] ?? ''));
                if ($ld !== '') $desc .= ($desc !== '' ? "\n" : '') . $ld;
                $qty = (float)($it['qty'] ?? 0);
                $rate = (float)($it['rate'] ?? 0);
                $total = $qty * $rate;
                db()->insert('credit_note_items', [
                    'credit_note_id' => $cnId,
                    'position' => $pos++,
                    'description' => $desc !== '' ? $desc : 'Position',
                    'quantity' => $qty,
                    'unit' => self::valOrNull($it['unit']) ?? 'Stk',
                    'unit_price' => $rate,
                    'total_price' => $total,
                ]);
                $stats['items']++;
            }
            $stats['created']++;
        }
        return $stats;
    }

    /**
     * Rechnung mit Auftrag/Angebot verknüpfen (Perfex: Estimate.invoiceid).
     */
    private static function linkInvoicesToOrdersFromEstimates() {
        if (!db()->tableExists('tblestimates')) {
            return ['total' => 0, 'linked' => 0, 'skipped' => 0];
        }
        $rows = db()->fetchAll('SELECT * FROM tblestimates ORDER BY id ASC');
        $stats = ['total' => 0, 'linked' => 0, 'skipped' => 0];
        foreach ($rows as $r) {
            $perfexInv = (int) ($r['invoiceid'] ?? $r['invoice_id'] ?? 0);
            if ($perfexInv <= 0) {
                continue;
            }
            $stats['total']++;
            $estId = (int) ($r['id'] ?? 0);
            $localInv = self::mapGetValid('invoice', $perfexInv);
            $localOrd = self::mapGetValid('order', $estId);
            if ($localInv === null) {
                $stats['skipped']++;
                continue;
            }
            $upd = [];
            if ($localOrd !== null) {
                $upd['order_id'] = $localOrd;
                $ordRow = db()->fetchOne('SELECT offer_id FROM orders WHERE id = ?', [$localOrd]);
                if ($ordRow && !empty($ordRow['offer_id']) && (int) $ordRow['offer_id'] > 0) {
                    $upd['offer_id'] = (int) $ordRow['offer_id'];
                }
            }
            if ($upd === []) {
                $stats['skipped']++;
                continue;
            }
            db()->update('invoices', $upd, 'id = ?', [$localInv]);
            $stats['linked']++;
        }
        return $stats;
    }

    private static function mapPerfexPaymentModeToLocal($mode) {
        $m = is_numeric($mode) ? (int) $mode : 0;
        $map = [
            1 => 'bank_transfer',
            2 => 'paypal',
            3 => 'credit_card',
            4 => 'cash',
        ];
        return $map[$m] ?? 'bank_transfer';
    }

    /**
     * paid_amount und Status aus payments-Tabelle ableiten (nach Zahlungsimport).
     */
    private static function reconcileInvoicePaidTotals($localInvoiceId) {
        $inv = db()->fetchOne('SELECT id, total_amount, status FROM invoices WHERE id = ?', [(int) $localInvoiceId]);
        if (!$inv || ($inv['status'] ?? '') === 'cancelled') {
            return;
        }
        $sumRow = db()->fetchOne(
            'SELECT COALESCE(SUM(amount),0) AS s, MAX(payment_date) AS md FROM payments WHERE invoice_id = ?',
            [(int) $localInvoiceId]
        );
        $sum = round((float) ($sumRow['s'] ?? 0), 2);
        $total = round((float) ($inv['total_amount'] ?? 0), 2);
        if ($sum <= 0.001) {
            db()->update('invoices', ['paid_amount' => 0], 'id = ?', [(int) $localInvoiceId]);
            return;
        }
        $update = ['paid_amount' => $sum];
        if ($total > 0 && $sum >= $total - 0.02) {
            $update['status'] = 'paid';
            $md = self::valOrNull($sumRow['md'] ?? null);
            $update['paid_date'] = $md !== null ? (strlen($md) > 10 ? substr($md, 0, 10) : $md) : date('Y-m-d');
        } else {
            $update['status'] = 'partially_paid';
        }
        db()->update('invoices', $update, 'id = ?', [(int) $localInvoiceId]);
    }

    /**
     * Zahlungsbuchungen (tblinvoicepaymentrecords) → payments; idempotent über entity „invoice_payment“.
     */
    private static function importInvoicePayments() {
        if (!db()->tableExists('tblinvoicepaymentrecords')) {
            return ['total' => 0, 'created' => 0, 'mapped' => 0, 'skipped' => 0];
        }
        $rows = db()->fetchAll('SELECT * FROM tblinvoicepaymentrecords ORDER BY id ASC');
        $touched = [];
        $stats = ['total' => count($rows), 'created' => 0, 'mapped' => 0, 'skipped' => 0];
        foreach ($rows as $r) {
            $payId = (int) ($r['id'] ?? 0);
            $invPerfex = (int) ($r['invoiceid'] ?? $r['invoice_id'] ?? 0);
            if ($payId <= 0 || $invPerfex <= 0) {
                $stats['skipped']++;
                continue;
            }
            if (self::mapGetValid('invoice_payment', $payId) !== null) {
                $stats['mapped']++;
                continue;
            }
            $localInv = self::mapGetValid('invoice', $invPerfex);
            if ($localInv === null) {
                $stats['skipped']++;
                continue;
            }
            $amount = (float) ($r['amount'] ?? 0);
            if ($amount <= 0) {
                $stats['skipped']++;
                continue;
            }
            $payDate = self::valOrNull($r['date'] ?? $r['daterecorded'] ?? null);
            if ($payDate === null) {
                $payDate = date('Y-m-d');
            } elseif (strlen($payDate) > 10) {
                $payDate = substr($payDate, 0, 10);
            }
            $method = self::mapPerfexPaymentModeToLocal($r['paymentmode'] ?? null);
            $refParts = array_filter([
                self::valOrNull($r['transactionid'] ?? null),
                self::valOrNull($r['note'] ?? null),
            ]);
            $reference = $refParts !== [] ? substr(implode(' ', $refParts), 0, 100) : null;
            $newId = (int) db()->insert('payments', [
                'invoice_id' => $localInv,
                'amount' => $amount,
                'payment_date' => $payDate,
                'payment_method' => $method,
                'reference' => $reference,
                'notes' => self::valOrNull($r['note'] ?? null),
            ]);
            self::mapUpsert('invoice_payment', $payId, $newId);
            $touched[$localInv] = true;
            $stats['created']++;
        }
        foreach (array_keys($touched) as $lid) {
            self::reconcileInvoicePaidTotals((int) $lid);
        }
        return $stats;
    }
}

