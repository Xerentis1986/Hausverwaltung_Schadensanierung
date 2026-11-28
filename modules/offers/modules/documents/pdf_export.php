<?php
/**
 * PDF Export für alle Belege mit einheitlichem Design
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/document_template.php';
require_once __DIR__ . '/pdf_snapshot_store.php';

/**
 * Beleg als PDF exportieren
 */
function exportDocumentPDF($type, $id) {
    $company = Settings::getCompanyData();

    // Daten laden basierend auf Typ
    switch ($type) {
        case 'offer':
            require_once __DIR__ . '/../offers/offer.class.php';
            $document = Offer::getById($id);
            $items = Offer::getItems($id);
            $docType = 'offer';
            $docNumber = $document['offer_number'];
            $docDate = $document['created_at'];
            $paymentTermsText = Settings::getPaymentTermsDisplayTextForDocument($document['payment_term_id'] ?? null);
            $additionalInfo = [
                'Sachbearbeiter' => ($document['user_first_name'] ?? '') . ' ' . ($document['user_last_name'] ?? ''),
                'Gültig bis' => !empty($document['valid_until']) ? date('d.m.Y', strtotime($document['valid_until'])) : '',
                'Projekt' => $document['title'] ?? '',
                'Zahlungsbedingungen' => $paymentTermsText
            ];
            break;

        case 'order':
            require_once __DIR__ . '/../orders/order.class.php';
            $document = Order::getById($id);
            $items = Order::getItems($id);
            $docType = 'order';
            $docNumber = $document['order_number'];
            $docDate = $document['order_date'] ?? date('Y-m-d');
            $statusLabels = ['draft' => 'Entwurf', 'confirmed' => 'Bestätigt', 'in_progress' => 'In Bearbeitung', 'completed' => 'Abgeschlossen', 'cancelled' => 'Storniert'];
            $paymentTermsText = Settings::getPaymentTermsDisplayTextForDocument($document['payment_term_id'] ?? null);
            $additionalInfo = [
                'Auftragsdatum' => !empty($document['order_date']) ? date('d.m.Y', strtotime($document['order_date'])) : date('d.m.Y'),
                'Status' => $statusLabels[$document['status']] ?? $document['status'],
                'Projekt' => $document['title'] ?? '',
                'Zahlungsbedingungen' => $paymentTermsText
            ];
            break;

        case 'delivery_note':
            require_once __DIR__ . '/../delivery_notes/delivery_note.class.php';
            $document = DeliveryNote::getById($id);
            $items = DeliveryNote::getItems($id);
            $docType = 'delivery';
            $docNumber = $document['delivery_note_number'];
            $docDate = $document['delivery_date'] ?? date('Y-m-d');
            $statusLabels = ['draft' => 'Entwurf', 'sent' => 'Versendet', 'delivered' => 'Geliefert', 'cancelled' => 'Storniert'];
            $additionalInfo = [
                'Lieferdatum' => !empty($document['delivery_date']) ? date('d.m.Y', strtotime($document['delivery_date'])) : date('d.m.Y'),
                'Status' => $statusLabels[$document['status']] ?? $document['status'],
                'Projekt' => $document['title'] ?? '',
            ];
            break;

        case 'invoice':
            require_once __DIR__ . '/../invoices/invoice.class.php';
            $document = Invoice::getById($id);
            $items = Invoice::getItems($id);

            if ($document['invoice_type'] === 'partial') {
                $docType = 'partial';
            } elseif ($document['invoice_type'] === 'final') {
                $docType = 'final';
            } else {
                $docType = 'invoice';
            }

            $docNumber = $document['invoice_number'];
            $docDate = $document['invoice_date'] ?? date('Y-m-d');

            $paymentTermsText = Settings::getPaymentTermsDisplayTextForDocument($document['payment_term_id'] ?? null);

            $statusLabels = ['draft' => 'Entwurf', 'sent' => 'Versendet', 'paid' => 'Bezahlt', 'partially_paid' => 'Teilweise bezahlt', 'overdue' => 'Überfällig', 'cancelled' => 'Storniert'];
            $additionalInfo = [
                'Rechnungsdatum' => !empty($document['invoice_date']) ? date('d.m.Y', strtotime($document['invoice_date'])) : date('d.m.Y'),
                'Fällig bis' => !empty($document['due_date']) ? date('d.m.Y', strtotime($document['due_date'])) . ' (' . $paymentTermsText . ')' : '',
                'Status' => $statusLabels[$document['status']] ?? $document['status'],
                'Zahlungsbedingungen' => $paymentTermsText
            ];
            break;

        default:
            throw new Exception('Unbekannter Dokumenttyp');
    }

    if (!$document) {
        throw new Exception('Dokument nicht gefunden');
    }

    if (!empty($document['project_id'])) {
        $projectRow = db()->fetchOne("SELECT name, project_address FROM projects WHERE id = ?", [(int)$document['project_id']]);
        if ($projectRow) {
            if (empty($additionalInfo['Projekt']) && !empty($projectRow['name'])) {
                $additionalInfo['Projekt'] = (string)$projectRow['name'];
            }
            if (!empty($projectRow['project_address'])) {
                $additionalInfo['Projektadresse'] = trim((string)$projectRow['project_address']);
            }
        }
    }

    // HTML für PDF erstellen
    $html = '<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>' . ucfirst($type) . ' ' . htmlspecialchars($docNumber) . '</title>
    ' . getDocumentStyles() . '
</head>
<body>';

    // Header
    $html .= renderDocumentHeader($company, $document, $docType, $docNumber, $docDate, $additionalInfo);
    $html .= renderDocumentDescription($document['description'] ?? '');

    $docPref = trim((string) Settings::getDocumentTextPrefix($type));
    if ($docPref !== '') {
        $html .= '<div style="margin: 14px 0 18px; font-size: 9pt; line-height: 1.45; color: #444;">'
            . nl2br(htmlspecialchars($docPref, ENT_QUOTES, 'UTF-8')) . '</div>';
    }

    // Positionen (Lieferscheine immer ohne Preise)
    $showPrices = ($type !== 'delivery_note');
    $html .= renderItemsTable($items, $showPrices);

    // Bei Schlussrechnung: Teilzahlungen
    if ($docType === 'final' && !empty($document['order_id'])) {
        $partialInvoices = Invoice::getPartialInvoicesByOrder($document['order_id'], $document['id']);
        $totalPaid = 0;
        foreach ($partialInvoices as $pi) {
            $totalPaid += $pi['total_amount'];
        }

        if (!empty($partialInvoices)) {
            $html .= '<div class="partial-payments">
                <h4>Abschlagszahlungen</h4>
                <table class="partial-table">
                    <thead>
                        <tr>
                            <th>Datum</th>
                            <th>Rechnung</th>
                            <th class="number">Betrag</th>
                            <th class="number">zzgl. USt. ' . $document['tax_rate'] . '%</th>
                            <th class="number">Gesamtpreis</th>
                        </tr>
                    </thead>
                    <tbody>';

            foreach ($partialInvoices as $pi) {
                $piNetto = $pi['total_amount'] / (1 + ($pi['tax_rate'] / 100));
                $piTax = $pi['total_amount'] - $piNetto;
                $html .= '<tr>
                    <td>' . date('d.m.Y', strtotime($pi['invoice_date'])) . '</td>
                    <td>' . htmlspecialchars($pi['invoice_number']) . '</td>
                    <td class="number">' . number_format($piNetto, 2, ',', '.') . ' €</td>
                    <td class="number">' . number_format($piTax, 2, ',', '.') . ' €</td>
                    <td class="number">' . number_format($pi['total_amount'], 2, ',', '.') . ' €</td>
                </tr>';
            }

            $html .= '</tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" style="text-align: right;">Bereits bezahlt:</td>
                        <td class="number">' . number_format($totalPaid, 2, ',', '.') . ' €</td>
                    </tr>
                </tfoot>
                </table>
            </div>
            <div class="final-total">
                <table>
                    <tr><td>Gesamtrechnungsbetrag:</td><td class="number">' . number_format($document['total_amount'] + $totalPaid, 2, ',', '.') . ' €</td></tr>
                    <tr style="color: #666;"><td>davon bereits bezahlt:</td><td class="number">- ' . number_format($totalPaid, 2, ',', '.') . ' €</td></tr>
                    <tr class="total-row"><td><strong>Rechnungsbetrag (Restzahlung):</strong></td><td class="number"><strong>' . number_format($document['total_amount'], 2, ',', '.') . ' €</strong></td></tr>
                </table>
            </div>';
        } else {
            $html .= renderTotals($document['subtotal'], $document['tax_rate'], $document['tax_amount'], $document['total_amount'], $document['discount_amount'] ?? 0);
        }
    } else {
        if ($showPrices) {
            $html .= renderTotals($document['subtotal'], $document['tax_rate'], $document['tax_amount'], $document['total_amount'], $document['discount_amount'] ?? 0);
        }
    }

    // Notizen
    if (!empty($document['notes'])) {
        $html .= '<div style="margin: 20px 0; font-size: 9pt;">
            <strong>Bemerkungen:</strong><br>' . nl2br(htmlspecialchars($document['notes'])) . '
        </div>';
    }

    if ($type === 'invoice' && ($document['status'] ?? '') === 'paid' && floatval($document['skonto_amount'] ?? 0) > 0) {
        $html .= '<div style="margin: 10px 0; font-size: 9pt;">'
            . '<strong>Skontoabzug:</strong> '
            . number_format(floatval($document['skonto_percent'] ?? 0), 2, ',', '.') . '% = '
            . number_format(floatval($document['skonto_amount'] ?? 0), 2, ',', '.') . ' €'
            . ' | Überweisungssumme: '
            . number_format(floatval($document['skonto_paid_amount'] ?? 0), 2, ',', '.') . ' €'
            . (!empty($document['skonto_payment_date']) ? ' am ' . date('d.m.Y', strtotime($document['skonto_payment_date'])) : '')
            . '</div>';
    }

    // 0% MwSt. Hinweis
    if ($document['tax_rate'] == 0) {
        $zeroTaxNotice = Settings::getZeroTaxNotice();
        $html .= '<div style="margin: 15px 0; font-size: 8pt; color: #666; font-style: italic;">' . htmlspecialchars($zeroTaxNotice) . '</div>';
    }

    $docSuf = trim((string) Settings::getDocumentTextSuffix($type));
    if ($docSuf !== '') {
        $html .= '<div style="margin: 18px 0; font-size: 9pt; line-height: 1.45; color: #444;">'
            . nl2br(htmlspecialchars($docSuf, ENT_QUOTES, 'UTF-8')) . '</div>';
    }

    $agb = trim((string) Settings::getDocumentAgbText());
    if ($agb !== '') {
        $html .= '<div style="page-break-before: always; margin-top: 24px;">';
        $html .= '<h2 style="font-size: 14pt; color: #1e3a8a;">ALLGEMEINE GESCHÄFTSBEDINGUNGEN</h2>';
        $html .= '<div style="font-size: 8.5pt; line-height: 1.45;">' . nl2br(htmlspecialchars($agb, ENT_QUOTES, 'UTF-8')) . '</div>';
        $html .= '</div>';
    }

    // Footer
    $html .= renderDocumentFooter($company);
    $html .= '</body></html>';

    return $html;
}

/**
 * PDF generieren und ausgeben
 */
function generatePDF($type, $id, $download = true) {
    $composerAutoload = __DIR__ . '/../../vendor/autoload.php';
    $dompdfAvailable = false;
    if (is_file($composerAutoload)) {
        require_once $composerAutoload;
        $dompdfAvailable = class_exists(\Dompdf\Dompdf::class);
    }

    if (!$dompdfAvailable) {
        return generatePDFWithTCPDF($type, $id, $download);
    }

    $html = exportDocumentPDF($type, $id);

    $options = new \Dompdf\Options();
    $options->set('isRemoteEnabled', true);
    $options->set('defaultFont', 'Helvetica');

    $dompdf = new \Dompdf\Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $pdfBinary = $dompdf->output();
    $docNumber = resolveDocumentSnapshotNumber($type, (int)$id);
    saveDocumentPdfSnapshot($type, (int)$id, $docNumber, $pdfBinary, 'pdf_export_dompdf');

    $filename = $type . '_' . $id . '_' . date('Y-m-d') . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdfBinary));
    echo $pdfBinary;
    exit;
}

/**
 * Alternative PDF Generierung mit TCPDF
 */
function generatePDFWithTCPDF($type, $id, $download = true) {
    // Prüfe ob TCPDF verfügbar ist
    $tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';

    if (!file_exists($tcpdfPath)) {
        // Installiere TCPDF
        installTCPDF();
    }

    if (!file_exists($tcpdfPath)) {
        throw new Exception('Keine PDF-Bibliothek verfügbar');
    }

    require_once $tcpdfPath;

    $html = exportDocumentPDF($type, $id);

    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
    $pdf->SetCreator('CRM ERP System');
    $pdf->SetAuthor('CRM ERP');
    $pdf->SetTitle(ucfirst($type) . ' ' . $id);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(10, 10, 50); // Rechter Rand größer für Banner
    $pdf->AddPage();
    $pdf->writeHTML($html, true, false, true, false, '');

    $pdfBinary = $pdf->Output('', 'S');
    $docNumber = resolveDocumentSnapshotNumber($type, (int)$id);
    saveDocumentPdfSnapshot($type, (int)$id, $docNumber, $pdfBinary, 'pdf_export_tcpdf');

    $filename = $type . '_' . $id . '_' . date('Y-m-d') . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdfBinary));
    echo $pdfBinary;
    exit;
}

/**
 * TCPDF installieren
 */
function installTCPDF() {
    $vendorDir = __DIR__ . '/../../vendor';
    $tcpdfDir = $vendorDir . '/tcpdf';

    if (!is_dir($vendorDir)) {
        mkdir($vendorDir, 0755, true);
    }

    if (is_dir($tcpdfDir)) {
        return; // Bereits installiert
    }

    // Lade TCPDF herunter
    $url = 'https://github.com/tecnickcom/TCPDF/archive/refs/tags/6.7.4.zip';
    $zipFile = $vendorDir . '/tcpdf.zip';

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $zipContent = curl_exec($ch);
    curl_close($ch);

    if ($zipContent) {
        file_put_contents($zipFile, $zipContent);

        $zip = new ZipArchive();
        if ($zip->open($zipFile) === true) {
            $zip->extractTo($vendorDir);
            $zip->close();

            // Umbenennen
            if (is_dir($vendorDir . '/TCPDF-6.7.4') && !is_dir($tcpdfDir)) {
                rename($vendorDir . '/TCPDF-6.7.4', $tcpdfDir);
            }
        }
        unlink($zipFile);
    }
}
