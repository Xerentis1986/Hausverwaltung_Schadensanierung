<?php
$file = 'c:/Users/Asmir/Desktop/Asmir/Projekte/ZM/crm_new/modules/invoices/invoice.class.php';
$content = file_get_contents($file);

$searchStart = "    /**\n     * Auftrag in Rechnung umwandeln\n     */\n    public static function createFromOrder";
$searchEnd = "    /**\n     * Teilrechnungen zu einem Auftrag laden (für Schlussrechnung)\n     */\n    public static function getPartialInvoicesByOrder";

$posStart = strpos($content, $searchStart);
$posEnd = strpos($content, $searchEnd);

if ($posStart === false || $posEnd === false) {
    die("Markers not found");
}

$newMethods = <<<EOT
    /**
     * Gesamtbetrag einer Rechnungszeile/Rechnung brutto → Netto (über gespeicherten Steuersatz).
     */
    public static function totalAmountNet(array \$invoiceRow) {
        \$gross = floatval(\$invoiceRow['total_amount'] ?? 0);
        \$tax = floatval(\$invoiceRow['tax_rate'] ?? 0);
        if (abs(\$tax) < 0.00001) {
            return \$gross;
        }
        return \$gross / (1 + \$tax / 100);
    }

    /**
     * Positionsnummern, die bereits auf einer Rechnung zu diesem Auftrag vorkommen (nicht storniert).
     */
    public static function getBilledOrderPositionsMap(\$orderId) {
        \$db = db();
        \$billedRows = \$db->fetchAll(
            "SELECT DISTINCT ii.position
             FROM invoices i
             INNER JOIN invoice_items ii ON ii.invoice_id = i.id
             WHERE i.order_id = ?
               AND i.status != 'cancelled'",
            [\$orderId]
        );
        \$billedPositions = [];
        foreach (\$billedRows as \$row) {
            \$p = (int)(\$row['position'] ?? 0);
            if (\$p > 0) {
                \$billedPositions[\$p] = true;
            }
        }
        return \$billedPositions;
    }

    public static function getOpenOrderItemsForInvoicing(\$orderId) {
        \$db = db();
        \$allItems = \$db->fetchAll(
            "SELECT * FROM order_items WHERE order_id = ? ORDER BY position ASC, id ASC",
            [\$orderId]
        );

        if (empty(\$allItems)) {
            return [];
        }

        \$billedPositions = self::getBilledOrderPositionsMap(\$orderId);

        \$openItems = [];
        foreach (\$allItems as \$item) {
            \$pos = (int)(\$item['position'] ?? 0);
            if (\$pos <= 0 || isset(\$billedPositions[\$pos])) {
                continue;
            }
            \$openItems[] = \$item;
        }

        return \$openItems;
    }

    public static function getBilledOrderItemsForInvoicing(\$orderId) {
        \$db = db();
        return \$db->fetchAll(
            "SELECT oi.*, i.id AS invoice_id, i.invoice_number, i.invoice_type, i.status AS invoice_status
             FROM order_items oi
             INNER JOIN invoice_items ii ON ii.position = oi.position
             INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE oi.order_id = ?
               AND i.order_id = ?
               AND i.status != 'cancelled'
             ORDER BY oi.position, i.created_at ASC",
            [\$orderId, \$orderId]
        );
    }

    /**
     * Auftrag in Rechnung umwandeln
     */
    public static function createFromOrder(\$orderId, \$invoiceType = 'standard', \$partialAmount = null, \$selectedOrderItemIds = [], \$partialMethod = 'items', \$downPaymentPercent = null, \$downPaymentMethod = 'amount') {
        \$db = db();
        
        try {
            \$db->beginTransaction();
            \$finalRemainingGross = null;

            // Auftrag laden
            \$order = \$db->fetchOne("SELECT * FROM orders WHERE id = ?", [\$orderId]);
            if (!\$order) {
                throw new Exception('Auftrag nicht gefunden.');
            }
            
            // Prüfe ob bereits eine Schlussrechnung existiert
            if (\$invoiceType === 'final') {
                \$existingFinal = \$db->fetchOne(
                    "SELECT id FROM invoices WHERE order_id = ? AND invoice_type = 'final'",
                    [\$orderId]
                );
                if (\$existingFinal) {
                    throw new Exception('Für diesen Auftrag existiert bereits eine Schlussrechnung.');
                }
            }
            
            // Bereits berechnete Beträge ermitteln
            \$invoicedAmount = \$db->fetchOne(
                "SELECT COALESCE(SUM(total_amount), 0) as total FROM invoices WHERE order_id = ? AND status != 'cancelled'",
                [\$orderId]
            );
            \$alreadyInvoiced = floatval(\$invoicedAmount['total'] ?? 0);
            
            // Auftragspositionen laden
            \$orderItems = \$db->fetchAll("SELECT * FROM order_items WHERE order_id = ? ORDER BY position ASC, id ASC", [\$orderId]);
            \$openOrderItems = self::getOpenOrderItemsForInvoicing(\$orderId);
            
            // Anzahl der bestehenden Teilrechnungen ermitteln
            \$partialCount = \$db->fetchOne(
                "SELECT COUNT(*) as count FROM invoices WHERE order_id = ? AND invoice_type = 'partial' AND status != 'cancelled'",
                [\$orderId]
            );
            \$partialInvoiceNumber = intval(\$partialCount['count'] ?? 0) + 1;
            \$downPaymentCount = \$db->fetchOne(
                "SELECT COUNT(*) as count FROM invoices WHERE order_id = ? AND invoice_type = 'down_payment' AND status != 'cancelled'",
                [\$orderId]
            );
            \$downPaymentNumber = intval(\$downPaymentCount['count'] ?? 0) + 1;
            
            // Entwurf beim Erstellen aus Auftrag: keine produktive Rechnungsnummer ziehen
            \$invoiceNumber = self::generateDraftInvoiceNumber();
            
            // Null-Werte sicher behandeln
            \$orderTotal = floatval(\$order['total_amount'] ?? 0);
            \$orderSubtotal = floatval(\$order['subtotal'] ?? 0);
            \$orderDiscountPercent = floatval(\$order['discount_percent'] ?? 0);
            \$orderDiscountAmount = floatval(\$order['discount_amount'] ?? 0);
            \$orderTaxRate = floatval(\$order['tax_rate'] ?? 20);
            \$orderTaxAmount = floatval(\$order['tax_amount'] ?? 0);
            
            // Titel basierend auf Rechnungstyp
            \$orderNumber = \$order['order_number'] ?? 'Unbekannt';
            if (\$invoiceType === 'partial') {
                \$title = \$partialInvoiceNumber . '. Teilrechnung zu Auftrag ' . \$orderNumber;
            } elseif (\$invoiceType === 'down_payment') {
                \$title = 'Anzahlungsrechnung';
            } elseif (\$invoiceType === 'final') {
                \$title = 'Schlussrechnung zu Auftrag ' . \$orderNumber;
            } else {
                \$title = 'Rechnung zu Auftrag ' . \$orderNumber;
            }
            
            // Rechnungsdaten vorbereiten
            \$invoiceData = [
                'invoice_number' => \$invoiceNumber,
                'customer_id' => \$order['customer_id'],
                'order_id' => \$orderId,
                'project_id' => \$order['project_id'] ?? null,
                'user_id' => \$_SESSION['user_id'] ?? null,
                'invoice_type' => \$invoiceType,
                'partial_invoice_number' => (\$invoiceType === 'partial') ? \$partialInvoiceNumber : ((\$invoiceType === 'down_payment') ? \$downPaymentNumber : 0),
                'title' => \$title,
                'description' => \$order['description'] ?? null,
                'status' => 'draft',
                'invoice_date' => date('Y-m-d'),
                'due_date' => date('Y-m-d', strtotime('+14 days')),
                'service_period_from' => \$order['start_date'] ?? null,
                'service_period_to' => \$order['end_date'] ?? null,
                'tax_rate' => \$orderTaxRate,
                'notes' => \$order['notes'] ?? null,
                'internal_notes' => \$order['internal_notes'] ?? null
            ];
            
            \$billingMode = Settings::getInvoiceBillingMode();

            // Teilrechnung: freier Betrag (modusunabhängig)
            if ((\$invoiceType === 'partial' && \$partialMethod === 'amount') || \$invoiceType === 'down_payment') {
                if (\$invoiceType === 'down_payment' && \$downPaymentMethod === 'percent') {
                    if (\$downPaymentPercent === null || \$downPaymentPercent <= 0 || \$downPaymentPercent > 100) {
                        throw new Exception('Bitte einen gültigen Prozentsatz für die Anzahlungsrechnung eingeben (0,01 - 100).');
                    }
                    \$partialAmount = (\$orderTotal * \$downPaymentPercent) / 100;
                }
                if (\$partialAmount <= 0) {
                    throw new Exception(\$invoiceType === 'down_payment'
                        ? 'Bitte einen gültigen Anzahlungsbetrag eingeben.'
                        : 'Bitte einen gültigen Teilbetrag eingeben.');
                }
                \$remainingAmount = \$orderTotal - \$alreadyInvoiced;
                if (\$partialAmount > \$remainingAmount) {
                    throw new Exception(\$invoiceType === 'down_payment'
                        ? 'Der Anzahlungsbetrag ist höher als der verbleibende Restbetrag.'
                        : 'Der Teilbetrag ist höher als der verbleibende Restbetrag.');
                }

                \$orderDateText = !empty(\$order['order_date'])
                    ? date('d.m.Y', strtotime(\$order['order_date']))
                    : date('d.m.Y');
                \$lineDescription = (\$invoiceType === 'down_payment'
                    ? (\$downPaymentMethod === 'percent'
                        ? number_format((float)\$downPaymentPercent, 2, ',', '.') . '% Anzahlung zu Auftrag '
                        : 'Anzahlungsbetrag zu Auftrag ')
                    : 'Teilbetrag zu Auftrag ') . \$orderNumber . ' vom ' . \$orderDateText;

                // Netto-Basis für die spätere Gesamtberechnung (Rabatt/MwSt. der Rechnung bleiben aktiv)
                \$discountFactor = max(0, 1 - (\$orderDiscountPercent / 100));
                \$taxFactor = 1 + (\$orderTaxRate / 100);
                \$grossFactor = \$discountFactor * \$taxFactor;
                \$netLineTotal = \$grossFactor > 0 ? (\$partialAmount / \$grossFactor) : \$partialAmount;

                \$invoiceItems = [[
                    'position' => 1,
                    'item_type' => 'normal',
                    'description' => \$lineDescription,
                    'quantity' => 1,
                    'unit' => 'Pauschal',
                    'unit_price' => \$netLineTotal,
                    'discount_percent' => 0,
                    'discount_amount' => 0,
                    'total_price' => \$netLineTotal
                ]];
            }
            // Teilrechnung: je nach Modus
            elseif (\$invoiceType === 'partial' && \$billingMode === 'legacy') {
                if (\$partialAmount <= 0) {
                    throw new Exception('Bitte einen gültigen Teilbetrag eingeben.');
                }
                \$percentage = \$orderTotal > 0 ? min(100, (\$partialAmount / \$orderTotal) * 100) : 0;
                \$invoiceItems = [];
                foreach (\$orderItems as \$item) {
                    \$itemTotal = floatval(\$item['total_price'] ?? 0);
                    \$itemUnitPrice = floatval(\$item['unit_price'] ?? 0);
                    \$invoiceItems[] = [
                        'position' => \$item['position'] ?? 1,
                        'item_type' => \$item['item_type'] ?? 'normal',
                        'description' => (\$item['description'] ?? 'Position') . ' (Teilrechnung: ' . round(\$percentage, 0) . '%)',
                        'quantity' => floatval(\$item['quantity'] ?? 1),
                        'unit' => \$item['unit'] ?? 'Stk',
                        'unit_price' => \$itemUnitPrice * (\$percentage / 100),
                        'discount_percent' => floatval(\$item['discount_percent'] ?? 0),
                        'discount_amount' => floatval(\$item['discount_amount'] ?? 0) * (\$percentage / 100),
                        'total_price' => \$itemTotal * (\$percentage / 100)
                    ];
                }
            } elseif (\$invoiceType === 'partial') {
                \$selectedIds = array_values(array_unique(array_filter(array_map('intval', (array)\$selectedOrderItemIds))));
                if (empty(\$selectedIds)) {
                    throw new Exception('Bitte mindestens eine Position für die Teilrechnung auswählen.');
                }

                \$openById = [];
                foreach (\$openOrderItems as \$item) {
                    \$openById[(int)(\$item['id'] ?? 0)] = \$item;
                }

                \$selectedItems = [];
                foreach (\$selectedIds as \$itemId) {
                    if (!isset(\$openById[\$itemId])) {
                        throw new Exception('Eine ausgewählte Position ist nicht mehr offen oder ungültig.');
                    }
                    \$selectedItems[] = \$openById[\$itemId];
                }

                \$invoiceItems = [];
                foreach (\$selectedItems as \$item) {
                    \$invoiceItems[] = [
                        'position' => \$item['position'] ?? 1,
                        'item_type' => \$item['item_type'] ?? 'normal',
                        'description' => \$item['description'] ?? 'Position',
                        'quantity' => floatval(\$item['quantity'] ?? 1),
                        'unit' => \$item['unit'] ?? 'Stk',
                        'unit_price' => floatval(\$item['unit_price'] ?? 0),
                        'discount_percent' => floatval(\$item['discount_percent'] ?? 0),
                        'discount_amount' => floatval(\$item['discount_amount'] ?? 0),
                        'total_price' => floatval(\$item['total_price'] ?? 0)
                    ];
                }
            } 
            // Schlussrechnung: alle Auftragspositionen mit Originalbeträgen; Summe brutto = Auftrag − Teil-/Anzahlungsrechnungen
            elseif (\$invoiceType === 'final') {
                \$prepaymentsRow = \$db->fetchOne(
                    "SELECT COALESCE(SUM(total_amount), 0) AS total FROM invoices WHERE order_id = ? AND status != 'cancelled' AND invoice_type IN ('partial', 'down_payment')",
                    [\$orderId]
                );
                \$prepaymentsGross = floatval(\$prepaymentsRow['total'] ?? 0);
                \$remainingGross = \$orderTotal - \$prepaymentsGross;
                if (\$remainingGross <= 0) {
                    throw new Exception('Es ist kein Restbetrag mehr offen.');
                }

                \$partialInvoices = \$db->fetchAll(
                    "SELECT invoice_number, total_amount, tax_rate FROM invoices WHERE order_id = ? AND invoice_type IN ('partial','down_payment') AND status != 'cancelled' ORDER BY created_at",
                    [\$orderId]
                );

                \$paymentNote = '';
                \$paymentNote .= 'Auftragssumme brutto: ' . number_format(\$orderTotal, 2, ',', '.') . " €\\n";
                if (!empty(\$partialInvoices)) {
                    \$paymentNote .= "Bereits gestellte Teil-/Anzahlungsrechnungen:\\n";
                    foreach (\$partialInvoices as \$idx => \$partial) {
                        \$netPi = self::totalAmountNet(\$partial);
                        \$paymentNote .= (\$idx + 1) . '. Rechnung ' . \$partial['invoice_number']
                            . ': brutto ' . number_format((float)(\$partial['total_amount'] ?? 0), 2, ',', '.') . ' €'
                            . ', netto ' . number_format(\$netPi, 2, ',', '.') . " €\\n";
                    }
                    \$paymentNote .= 'Summe Teil-/Anzahlungen brutto: ' . number_format(\$prepaymentsGross, 2, ',', '.') . " €\\n";
                }
                \$paymentNote .= 'Restbetrag Schlussrechnung brutto: ' . number_format(\$remainingGross, 2, ',', '.') . " €\\n";
                \$invoiceData['internal_notes'] = \$paymentNote;

                \$invoiceItems = [];
                foreach (\$orderItems as \$item) {
                    \$invoiceItems[] = [
                        'position' => \$item['position'] ?? 1,
                        'item_type' => \$item['item_type'] ?? 'normal',
                        'description' => \$item['description'] ?? 'Position',
                        'quantity' => floatval(\$item['quantity'] ?? 1),
                        'unit' => \$item['unit'] ?? 'Stk',
                        'unit_price' => floatval(\$item['unit_price'] ?? 0),
                        'discount_percent' => floatval(\$item['discount_percent'] ?? 0),
                        'discount_amount' => floatval(\$item['discount_amount'] ?? 0),
                        'total_price' => floatval(\$item['total_price'] ?? 0)
                    ];
                }

                \$lineNetSum = 0.0;
                foreach (\$invoiceItems as \$it) {
                    if (self::sanitizeItemType(\$it['item_type'] ?? 'normal') === 'normal') {
                        \$lineNetSum += floatval(\$it['total_price'] ?? 0);
                    }
                }
                if (\$lineNetSum <= 0.00001) {
                    throw new Exception('Keine bepreisten Positionen für eine Schlussrechnung vorhanden.');
                }

                \$invoiceData['discount_percent'] = \$orderDiscountPercent;
                \$finalRemainingGross = \$remainingGross;
            }
            // Standard: Vollständige Rechnung
            else {
                \$invoiceData['subtotal'] = \$orderSubtotal;
                \$invoiceData['discount_percent'] = \$orderDiscountPercent;
                \$invoiceData['discount_amount'] = \$orderDiscountAmount;
                \$invoiceData['tax_amount'] = \$orderTaxAmount;
                \$invoiceData['total_amount'] = \$orderTotal;
                
                // Positionen kopieren
                \$invoiceItems = [];
                foreach (\$orderItems as \$item) {
                    \$invoiceItems[] = [
                        'position' => \$item['position'] ?? 1,
                        'item_type' => \$item['item_type'] ?? 'normal',
                        'description' => \$item['description'] ?? 'Position',
                        'quantity' => floatval(\$item['quantity'] ?? 1),
                        'unit' => \$item['unit'] ?? 'Stk',
                        'unit_price' => floatval(\$item['unit_price'] ?? 0),
                        'discount_percent' => floatval(\$item['discount_percent'] ?? 0),
                        'discount_amount' => floatval(\$item['discount_amount'] ?? 0),
                        'total_price' => floatval(\$item['total_price'] ?? 0)
                    ];
                }
            }
            
            // Rechnung direkt erstellen (nicht über self::create() aufrufen, da dies eine eigene Transaktion startet)
            \$nullIfEmpty = function(\$value) {
                return (isset(\$value) && \$value !== '') ? \$value : null;
            };
            
            \$invoiceData['status'] = 'draft';
            \$invoiceData['invoice_number'] = self::generateDraftInvoiceNumber();
            
            // Summen neu berechnen für die Positionen
            \$subtotal = 0;
            foreach (\$invoiceItems as \$item) {
                \$type = self::sanitizeItemType(\$item['item_type'] ?? 'normal');
                if (\$type === 'normal') {
                    \$subtotal += floatval(\$item['total_price'] ?? 0);
                }
            }
            \$discountAmount = \$subtotal * (\$invoiceData['discount_percent'] / 100);
            \$netAmount = \$subtotal - \$discountAmount;
            \$taxAmount = \$netAmount * (\$invoiceData['tax_rate'] / 100);
            \$totalAmount = \$netAmount + \$taxAmount;

            if ((\$invoiceData['invoice_type'] ?? '') === 'final' && \$finalRemainingGross !== null) {
                \$remainingGross = floatval(\$finalRemainingGross);
                \$discPct = floatval(\$invoiceData['discount_percent'] ?? 0);
                \$taxRate = floatval(\$invoiceData['tax_rate'] ?? 20);
                \$totalAmount = \$remainingGross;
                \$netAfterDiscount = \$remainingGross / (1 + \$taxRate / 100);
                \$taxAmount = \$remainingGross - \$netAfterDiscount;
                if (\$discPct > 0.00001) {
                    \$subtotal = \$netAfterDiscount / (1 - \$discPct / 100);
                    \$discountAmount = \$subtotal * (\$discPct / 100);
                } else {
                    \$subtotal = \$netAfterDiscount;
                    \$discountAmount = 0;
                }
            }

            \$finalInvoiceData = [
                'invoice_number' => \$invoiceData['invoice_number'],
                'customer_id' => \$invoiceData['customer_id'],
                'order_id' => \$nullIfEmpty(\$invoiceData['order_id'] ?? null),
                'project_id' => \$nullIfEmpty(\$invoiceData['project_id'] ?? null),
                'user_id' => \$nullIfEmpty(\$invoiceData['user_id'] ?? null),
                'invoice_type' => \$nullIfEmpty(\$invoiceData['invoice_type'] ?? 'standard'),
                'partial_invoice_number' => \$invoiceData['partial_invoice_number'] ?? 0,
                'reference_invoice_id' => \$nullIfEmpty(\$invoiceData['reference_invoice_id'] ?? null),
                'title' => \$nullIfEmpty(\$invoiceData['title'] ?? null),
                'description' => \$nullIfEmpty(\$invoiceData['description'] ?? null),
                'status' => \$nullIfEmpty(\$invoiceData['status'] ?? 'draft'),
                'invoice_date' => \$nullIfEmpty(\$invoiceData['invoice_date'] ?? date('Y-m-d')),
                'due_date' => \$nullIfEmpty(\$invoiceData['due_date'] ?? date('Y-m-d', strtotime('+14 days'))),
                'service_period_from' => \$nullIfEmpty(\$invoiceData['service_period_from'] ?? null),
                'service_period_to' => \$nullIfEmpty(\$invoiceData['service_period_to'] ?? null),
                'subtotal' => \$subtotal,
                'discount_percent' => \$invoiceData['discount_percent'] ?? 0,
                'discount_amount' => \$discountAmount,
                'tax_rate' => \$invoiceData['tax_rate'] ?? 20,
                'tax_amount' => \$taxAmount,
                'total_amount' => \$totalAmount,
                'paid_amount' => 0,
                'notes' => \$nullIfEmpty(\$invoiceData['notes'] ?? null),
                'internal_notes' => \$nullIfEmpty(\$invoiceData['internal_notes'] ?? null)
            ];
            
            \$invoiceId = \$db->insert('invoices', \$finalInvoiceData);
            
            foreach (\$invoiceItems as \$item) {
                \$itemData = [
                    'invoice_id' => \$invoiceId,
                    'position' => \$item['position'],
                    'item_type' => self::sanitizeItemType(\$item['item_type'] ?? 'normal'),
                    'description' => \$item['description'],
                    'quantity' => \$item['quantity'],
                    'unit' => \$item['unit'] ?? 'Stk',
                    'unit_price' => \$item['unit_price'],
                    'discount_percent' => \$item['discount_percent'] ?? 0,
                    'discount_amount' => \$item['discount_amount'] ?? 0,
                    'total_price' => \$item['total_price']
                ];
                \$db->insert('invoice_items', \$itemData);
            }
            
            \$db->commit();
            
            return [
                'success' => true, 
                'invoice_id' => \$invoiceId,
                'message' => 'Rechnung erfolgreich erstellt.'
            ];
            
        } catch (Exception \$e) {
            \$db->rollback();
            return ['success' => false, 'message' => \$e->getMessage()];
        }
    }

EOT;

$newContent = substr($content, 0, $posStart) . $newMethods . substr($content, $posEnd);
file_put_contents($file, $newContent);
echo "Done";
?>
