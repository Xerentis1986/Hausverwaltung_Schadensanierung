<?php
/**
 * Firmendaten und Logo nach Installation
 */

class CompanySetup
{
    public static function save(array $data, ?array $logoFile = null): array
    {
        require_once CRM_ROOT . '/db/database.php';
        require_once CRM_ROOT . '/modules/settings/settings.class.php';

        $mapped = [
            'company_name' => trim($data['company_name'] ?? ''),
            'company_street' => trim($data['company_street'] ?? ''),
            'company_zip' => trim($data['company_zip'] ?? ''),
            'company_city' => trim($data['company_city'] ?? ''),
            'company_phone' => trim($data['company_phone'] ?? ''),
            'company_email' => trim($data['company_email'] ?? ''),
            'company_website' => trim($data['company_website'] ?? ''),
            'company_vat_id' => trim($data['company_vat_id'] ?? ''),
            'company_commercial_register' => trim($data['company_commercial_register'] ?? ''),
            'company_tax_number' => trim($data['company_tax_number'] ?? ''),
            'company_bank' => trim($data['company_bank'] ?? ''),
            'company_iban' => trim($data['company_iban'] ?? ''),
            'company_bic' => trim($data['company_bic'] ?? ''),
            'default_tax_rate' => $data['default_tax_rate'] ?? '20',
            'default_payment_terms' => $data['default_payment_terms'] ?? '14',
        ];

        if ($mapped['company_name'] === '') {
            return ['success' => false, 'message' => 'Firmenname ist erforderlich.'];
        }

        if ($logoFile && !empty($logoFile['tmp_name']) && ($logoFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $logoResult = self::handleLogoUpload($logoFile);
            if (!$logoResult['success']) {
                return $logoResult;
            }
            $mapped['company_logo'] = $logoResult['path'];
        }

        Settings::saveCompanyData($mapped);

        return ['success' => true, 'message' => 'Firmendaten gespeichert.'];
    }

    private static function handleLogoUpload(array $file): array
    {
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $mime = (string) ($file['type'] ?? '');
        if (!in_array($mime, $allowed, true)) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = (string) finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
            }
        }

        if (!in_array($mime, $allowed, true)) {
            return ['success' => false, 'message' => 'Logo: nur JPG, PNG, GIF oder WebP erlaubt.'];
        }

        $uploadDir = CRM_ROOT . '/uploads/logos/';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
            return ['success' => false, 'message' => 'Upload-Verzeichnis uploads/logos/ konnte nicht erstellt werden.'];
        }

        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string) $file['name']));
        $filename = 'logo_' . time() . '_' . $safeName;
        $target = $uploadDir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $target)) {
            return ['success' => false, 'message' => 'Logo konnte nicht gespeichert werden.'];
        }

        return ['success' => true, 'path' => 'uploads/logos/' . $filename];
    }
}
