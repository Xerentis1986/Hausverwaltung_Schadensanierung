<?php

/**

 * Montageauftrag-PDF – Layout wie Belege (pdf.php / pdf_branding.php)

 */



require_once __DIR__ . '/../../db/database.php';

require_once __DIR__ . '/montage_order.class.php';

require_once __DIR__ . '/deployment_documents.class.php';

require_once __DIR__ . '/../settings/settings.class.php';



class MontageOrderPdfGenerator {



    private const X_TABLE = 15.0;

    private const COL_POS = 10.0;

    private const COL_DESC = 72.0;

    private const COL_MENGE = 18.0;

    private const COL_EINH = 14.0;

    private const COL_NOTES = 66.0;



    public static function loadContext(int $montageOrderId): ?array {

        $montage = MontageOrder::getById($montageOrderId);

        if (!$montage) {

            return null;

        }



        $deploymentId = (int) ($montage['deployment_id'] ?? 0);

        $sourceOrderId = (int) ($montage['source_order_id'] ?? 0);



        $deployment = $deploymentId > 0

            ? db()->fetchOne(

                "SELECT d.*,

                        c.company_name, c.first_name, c.last_name, c.customer_number,

                        c.street, c.zip_code, c.city, c.phone AS customer_phone,

                        c.email AS customer_email, c.vat_id,

                        u.first_name AS user_first_name, u.last_name AS user_last_name,

                        u.email AS user_email

                 FROM project_deployments d

                 LEFT JOIN customers c ON c.id = d.customer_id

                 LEFT JOIN users u ON u.id = d.assigned_user_id

                 WHERE d.id = ?",

                [$deploymentId]

            )

            : null;



        $projectId = (int) ($montage['project_id'] ?? $deployment['project_id'] ?? 0);

        $project = $projectId > 0

            ? db()->fetchOne(

                "SELECT p.*,

                        pm.first_name AS manager_first_name, pm.last_name AS manager_last_name,

                        c.company_name, c.first_name AS cust_first_name, c.last_name AS cust_last_name,

                        c.customer_number, c.street AS cust_street, c.zip_code AS cust_zip_code,

                        c.city AS cust_city, c.phone AS cust_phone, c.email AS cust_email, c.vat_id AS cust_vat_id

                 FROM projects p

                 LEFT JOIN users pm ON pm.id = p.manager_id

                 LEFT JOIN customers c ON c.id = p.customer_id

                 WHERE p.id = ?",

                [$projectId]

            )

            : null;



        $sourceOrder = $sourceOrderId > 0

            ? db()->fetchOne('SELECT order_number, title FROM orders WHERE id = ?', [$sourceOrderId])

            : null;



        return [

            'montage' => $montage,

            'items' => MontageOrder::getItems($montageOrderId),

            'deployment' => $deployment,

            'project' => $project,

            'source_order' => $sourceOrder,

            'attachments' => MontageOrder::getDeploymentAttachments($deploymentId),

            'company' => Settings::getCompanyData(),

        ];

    }



    public static function buildCustomerArray(?array $deployment, ?array $project): array {

        if ($deployment && (

            !empty($deployment['company_name'])

            || !empty($deployment['first_name'])

            || !empty($deployment['last_name'])

        )) {

            return [

                'company_name' => (string) ($deployment['company_name'] ?? ''),

                'first_name' => (string) ($deployment['first_name'] ?? ''),

                'last_name' => (string) ($deployment['last_name'] ?? ''),

                'street' => (string) ($deployment['street'] ?? ''),

                'zip_code' => (string) ($deployment['zip_code'] ?? ''),

                'city' => (string) ($deployment['city'] ?? ''),

                'phone' => (string) ($deployment['customer_phone'] ?? ''),

                'email' => (string) ($deployment['customer_email'] ?? ''),

                'customer_number' => (string) ($deployment['customer_number'] ?? ''),

                'vat_id' => (string) ($deployment['vat_id'] ?? ''),

            ];

        }



        if ($project) {

            return [

                'company_name' => (string) ($project['company_name'] ?? ''),

                'first_name' => (string) ($project['cust_first_name'] ?? ''),

                'last_name' => (string) ($project['cust_last_name'] ?? ''),

                'street' => (string) ($project['cust_street'] ?? ''),

                'zip_code' => (string) ($project['cust_zip_code'] ?? ''),

                'city' => (string) ($project['cust_city'] ?? ''),

                'phone' => (string) ($project['cust_phone'] ?? ''),

                'email' => (string) ($project['cust_email'] ?? ''),

                'customer_number' => (string) ($project['customer_number'] ?? ''),

                'vat_id' => (string) ($project['cust_vat_id'] ?? ''),

            ];

        }



        return [];

    }



    public static function buildMetaRows(array $ctx, string $docNumber, string $docDate): array {

        $montage = $ctx['montage'];

        $deployment = $ctx['deployment'];

        $project = $ctx['project'];

        $sourceOrder = $ctx['source_order'];

        $customer = self::buildCustomerArray($deployment, $project);



        $statusLabels = ['draft' => 'Entwurf', 'released' => 'Freigegeben', 'completed' => 'Erledigt'];

        $projectStatusLabels = [

            'planning' => 'Planung',

            'active' => 'Aktiv',

            'on_hold' => 'Pausiert',

            'completed' => 'Abgeschlossen',

            'cancelled' => 'Storniert',

        ];



        $customerNumber = trim((string) ($customer['customer_number'] ?? ''));

        if ($customerNumber === '' && !empty($deployment['customer_id'])) {

            $customerNumber = 'K-' . str_pad((string) $deployment['customer_id'], 5, '0', STR_PAD_LEFT);

        } elseif ($customerNumber === '' && $project && !empty($project['customer_id'])) {

            $customerNumber = 'K-' . str_pad((string) $project['customer_id'], 5, '0', STR_PAD_LEFT);

        }



        $projectLabel = '-';

        if ($project) {

            $projectLabel = trim((string) ($project['project_number'] ?? '') . ' - ' . (string) ($project['name'] ?? ''));

            if ($projectLabel === '' || $projectLabel === '-') {

                $projectLabel = (string) ($project['name'] ?? '-');

            }

        }



        $monteur = '-';

        if ($deployment) {

            $monteur = trim((string) ($deployment['user_first_name'] ?? '') . ' ' . (string) ($deployment['user_last_name'] ?? ''));

            if ($monteur === '') {

                $monteur = '-';

            }

        }



        $manager = '-';

        if ($project) {

            $manager = trim((string) ($project['manager_first_name'] ?? '') . ' ' . (string) ($project['manager_last_name'] ?? ''));

            if ($manager === '') {

                $manager = '-';

            }

        }



        $metaRows = [

            'Belegnummer:' => $docNumber,

            'Belegdatum:' => date('d.m.Y', strtotime($docDate)),

            'Projekt:' => $projectLabel,

        ];



        if ($deployment && !empty($deployment['deployment_date'])) {

            $metaRows['Einsatzdatum:'] = date('d.m.Y', strtotime((string) $deployment['deployment_date']));

        }



        $metaRows['Monteur:'] = $monteur;

        $metaRows['Projektleiter:'] = $manager;



        if ($project && !empty($project['status'])) {

            $metaRows['Projektstatus:'] = $projectStatusLabels[$project['status']] ?? (string) $project['status'];

        }



        if ($sourceOrder) {

            $ref = trim((string) ($sourceOrder['order_number'] ?? ''));

            if (!empty($sourceOrder['title'])) {

                $ref = $ref !== '' ? ($ref . ' – ' . (string) $sourceOrder['title']) : (string) $sourceOrder['title'];

            }

            if ($ref !== '') {

                $metaRows['Referenzauftrag:'] = $ref;

            }

        }



        $metaRows['Status:'] = $statusLabels[$montage['status'] ?? 'draft'] ?? (string) ($montage['status'] ?? '-');

        $metaRows['Kundennummer:'] = $customerNumber !== '' ? $customerNumber : '-';

        $metaRows['Kundentelefonnr.:'] = trim((string) ($customer['phone'] ?? '')) !== '' ? (string) $customer['phone'] : '-';

        $metaRows['Kunden Email:'] = trim((string) ($customer['email'] ?? '')) !== '' ? (string) $customer['email'] : '-';

        $metaRows['Kunden UID-Nr.:'] = trim((string) ($customer['vat_id'] ?? '')) !== '' ? (string) $customer['vat_id'] : '-';



        return $metaRows;

    }



    private static function renderItemsTableHeader(TCPDF $pdf): void {

        $pdf->SetFillColor(240, 240, 240);

        $pdf->SetTextColor(35, 35, 35);

        $pdf->SetFont('helvetica', 'B', 8);

        $pdf->SetDrawColor(255, 255, 255);

        $pdf->SetX(self::X_TABLE);

        $pdf->Cell(self::COL_POS, 8, 'POS', 0, 0, 'C', true);

        $pdf->Cell(self::COL_DESC, 8, ' BEZEICHNUNG', 0, 0, 'L', true);

        $pdf->Cell(self::COL_MENGE, 8, 'MENGE', 0, 0, 'R', true);

        $pdf->Cell(self::COL_EINH, 8, 'EINH.', 0, 0, 'C', true);

        $pdf->Cell(self::COL_NOTES, 8, 'ANMERKUNG', 0, 1, 'L', true);

        $pdf->SetDrawColor(210, 210, 210);

        $pdf->SetLineWidth(0.2);

    }



    private static function renderItemsTableRow(TCPDF $pdf, array $item, int $displayPos): void {
        if ($pdf->GetY() > 250) {
            $pdf->AddPage();
            self::renderItemsTableHeader($pdf);
        }

        $yStart = $pdf->GetY();
        $xDesc = self::X_TABLE + self::COL_POS;
        $xMenge = $xDesc + self::COL_DESC;
        $xEinheit = $xMenge + self::COL_MENGE;
        $xNotes = $xEinheit + self::COL_EINH;

        $desc = (string) ($item['description'] ?? '');
        if (!empty($item['article_number'])) {
            $desc = 'Art.-Nr. ' . (string) $item['article_number'] . "\n" . $desc;
        }
        $notes = (string) ($item['notes'] ?? '');

        $pdf->startTransaction();
        $pdf->SetXY($xDesc, $yStart + 1.5);
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->MultiCell(self::COL_DESC, 4, $desc, 0, 'L');
        $yAfterDesc = $pdf->GetY();
        $pdf->rollbackTransaction(true);

        $pdf->startTransaction();
        $pdf->SetXY($xNotes, $yStart + 1.5);
        $pdf->SetFont('helvetica', '', 7);
        $pdf->MultiCell(self::COL_NOTES, 3.5, $notes, 0, 'L');
        $yAfterNotes = $pdf->GetY();
        $pdf->rollbackTransaction(true);

        $hNum = max(7.0, $yAfterDesc - $yStart + 2, $yAfterNotes - $yStart + 2, 7.0);

        $pdf->SetXY($xDesc, $yStart + 1.5);
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetTextColor(30, 30, 30);
        $pdf->MultiCell(self::COL_DESC, 4, $desc, 0, 'L');

        if ($notes !== '') {
            $pdf->SetXY($xNotes, $yStart + 1.5);
            $pdf->SetFont('helvetica', '', 7);
            $pdf->SetTextColor(80, 80, 80);
            $pdf->MultiCell(self::COL_NOTES, 3.5, $notes, 0, 'L');
        }

        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(30, 30, 30);
        $pdf->SetXY(self::X_TABLE, $yStart);
        $pdf->Cell(self::COL_POS, $hNum, (string) $displayPos, 0, 0, 'C');
        $pdf->SetXY($xMenge, $yStart);
        $pdf->Cell(self::COL_MENGE, $hNum, number_format((float) ($item['quantity'] ?? 0), 1, ',', '.'), 0, 0, 'R');
        $pdf->SetXY($xEinheit, $yStart);
        $pdf->Cell(self::COL_EINH, $hNum, (string) ($item['unit'] ?? 'Stk'), 0, 0, 'C');

        $pdf->SetDrawColor(210, 210, 210);
        $pdf->SetLineWidth(0.2);
        $pdf->Line(self::X_TABLE, $yStart + $hNum, self::X_TABLE + 180, $yStart + $hNum);
        $pdf->SetY($yStart + $hNum);
    }



    private static function renderTextSection(TCPDF $pdf, string $title, string $text): void {

        if (trim($text) === '') {

            return;

        }

        pdfRenderSectionHeading($pdf, mb_strtoupper($title, 'UTF-8'));

        $pdf->SetFont('helvetica', '', 8);

        $pdf->SetTextColor(60, 60, 60);

        $pdf->SetX(15);

        $pdf->MultiCell(180, 5, $text, 0, 'L');

        $pdf->Ln(2);

    }



    private static function renderAttachments(TCPDF $pdf, array $attachments): void {

        pdfRenderSectionHeading($pdf, 'ANHANGVERMERK');

        $pdf->SetFont('helvetica', '', 8);

        $pdf->SetTextColor(60, 60, 60);

        $pdf->SetX(15);

        if (empty($attachments)) {

            $pdf->MultiCell(180, 5, 'Zu diesem Einsatz sind keine separaten Dateien hinterlegt.', 0, 'L');

            return;

        }

        $pdf->MultiCell(180, 5, 'Folgende Dateien sind dem Einsatz als Anhang hinterlegt und separat abrufbar:', 0, 'L');

        foreach ($attachments as $file) {

            $name = (string) ($file['original_filename'] ?? 'Datei');

            $desc = trim((string) ($file['description'] ?? ''));

            $line = '• ' . $name;

            if ($desc !== '') {

                $line .= ' (' . $desc . ')';

            }

            $pdf->SetX(18);

            $pdf->MultiCell(177, 5, $line, 0, 'L');

        }

    }



    public static function generateBinary(int $montageOrderId): string {

        $ctx = self::loadContext($montageOrderId);

        if (!$ctx) {

            throw new RuntimeException('Montageauftrag nicht gefunden.');

        }



        $tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';

        if (!is_file($tcpdfPath)) {

            throw new RuntimeException('TCPDF nicht installiert.');

        }

        require_once $tcpdfPath;

        require_once __DIR__ . '/../documents/pdf_branding.php';



        $montage = $ctx['montage'];

        $items = $ctx['items'];

        $deployment = $ctx['deployment'];

        $project = $ctx['project'];

        $attachments = $ctx['attachments'];

        $company = $ctx['company'];



        $docNumber = 'MO-' . str_pad((string) $montageOrderId, 5, '0', STR_PAD_LEFT);

        $docDate = !empty($deployment['deployment_date'])

            ? (string) $deployment['deployment_date']

            : (!empty($montage['updated_at']) ? substr((string) $montage['updated_at'], 0, 10) : date('Y-m-d'));



        $customer = self::buildCustomerArray($deployment, $project);

        $metaRows = self::buildMetaRows($ctx, $docNumber, $docDate);



        $secondaryAddress = null;

        if ($project && trim((string) ($project['project_address'] ?? '')) !== '') {

            $secondaryAddress = [

                'label' => 'Montageort',

                'text' => trim((string) $project['project_address']),

            ];

        }



        $subline = trim((string) ($montage['title'] ?? ''));

        if ($subline === '' && $project) {

            $subline = trim((string) ($project['project_number'] ?? '') . ' ' . (string) ($project['name'] ?? ''));

        }



        $pdf = new MYPDF('P', 'mm', 'A4', true, 'UTF-8', false);

        $pdf->company = $company;

        $pdf->brandRibbonRgb = pdfResolveBrandDarkBlueFromLogo($company);

        $pdf->pdfDocType = 'montage';

        $pdf->pdfHeaderTitle = '';

        $pdf->logoAlign = 'left';



        $pdf->SetCreator((string) ($company['name'] ?? 'CRM'));

        $pdf->SetAuthor((string) ($company['name'] ?? 'CRM'));

        $pdf->SetTitle('Montageauftrag ' . $docNumber);

        $pdf->setPrintHeader(true);

        $pdf->setPrintFooter(true);

        $pdf->SetMargins(15, 15, 15);

        $pdf->SetAutoPageBreak(true, 30);

        $pdf->AddPage();



        $contentStartY = pdfRenderDocumentAddressHeader($pdf, $company, $customer, $metaRows, 'KUNDE', 52.0, $secondaryAddress);

        $y = pdfRenderDocumentTitleBlock($pdf, 'Montageauftrag', $subline, $contentStartY);



        $pdf->SetY($y);



        self::renderTextSection($pdf, 'Hinweise für den Monteur', (string) ($montage['monteur_notes'] ?? ''));



        if ($project && trim((string) ($project['description'] ?? '')) !== '') {

            self::renderTextSection($pdf, 'Projektbeschreibung', trim((string) $project['description']));

        }



        if ($deployment) {

            self::renderTextSection($pdf, 'Werkzeug & Ausstattung', (string) ($deployment['tool_notes'] ?? ''));

            self::renderTextSection($pdf, 'Material', (string) ($deployment['material_notes'] ?? ''));

            self::renderTextSection($pdf, 'Einsatz & Ablauf', (string) ($deployment['general_notes'] ?? ''));

        }



        if ($project && trim((string) ($project['notes'] ?? '')) !== '') {

            self::renderTextSection($pdf, 'Projektnotizen', trim((string) $project['notes']));

        }



        $pdf->Ln(3);

        pdfRenderSectionHeading($pdf, 'MONTAGEPOSITIONEN');

        self::renderItemsTableHeader($pdf);



        if (empty($items)) {

            $pdf->SetX(self::X_TABLE);

            $pdf->SetFont('helvetica', '', 8);

            $pdf->SetTextColor(100, 100, 100);

            $pdf->Cell(180, 8, 'Keine Positionen erfasst.', 'B', 1, 'C');

        } else {

            $pos = 1;

            foreach ($items as $item) {

                self::renderItemsTableRow($pdf, $item, $pos++);

            }

        }



        $pdf->Ln(3);

        self::renderAttachments($pdf, $attachments);



        return $pdf->Output('', 'S');

    }

}


