<?php
/**
 * ERP Mail – Versand, Speicherung, IMAP-Abruf
 */
declare(strict_types=1);

require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../settings/mail_settings.class.php';
require_once __DIR__ . '/../pool_shop/pool_shop_quote_mailer.php';
require_once __DIR__ . '/../users/user_preferences.class.php';
require_once __DIR__ . '/../../includes/document_mail.php';

use PHPMailer\PHPMailer\PHPMailer;

class MailService
{
    public const FOLDERS = ['inbox', 'sent', 'drafts', 'trash'];

    /** Max. Größe pro Anhang (Upload / Staging) – SMTP-Limits beachten */
    public const MAX_ATTACHMENT_BYTES = 15728640; // 15 MB

    /** Max. Anzahl Anhänge pro Nachricht */
    public const MAX_ATTACHMENTS = 10;

    /** Erlaubte Dateiendungen für Upload */
    public const ALLOWED_ATTACHMENT_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt',
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'zip',
    ];

    /** Marker im HTML, um doppelte Signaturen zu vermeiden */
    public const USER_SIGNATURE_MARKER = '<!--erp-mail-user-signature-->';

    public const PREF_SIGNATURE_HTML = 'mail_signature_html';

    /** Globale Standard-Signaturvorlage (company_settings) */
    public const SETTING_SIGNATURE_TEMPLATE = 'mail_signature_template_html';

    /** Globale Standard-Schriftart/-größe für Editor und Outbound-Wrapper */
    public const SETTING_EMAIL_FONT_FAMILY = 'mail_email_font_family';
    public const SETTING_EMAIL_FONT_SIZE = 'mail_email_font_size';

    /** Einheitliche Typografie – Fallback wenn keine Einstellung gesetzt */
    public const EMAIL_FONT_FAMILY = 'Arial, Helvetica, sans-serif';
    public const EMAIL_FONT_SIZE = '15px';
    public const EMAIL_FONT_FAMILY_KEY = 'arial';
    public const EMAIL_LINE_HEIGHT = '1.55';
    public const EMAIL_TEXT_COLOR = '#1a1c1c';

    /**
     * Schriftarten wie TinyMCE font_family_formats (Key → Label / CSS / TinyMCE-Wert).
     *
     * @return array<string, array{label: string, css: string, tinymce: string}>
     */
    public static function emailFontFamilyChoices(): array
    {
        return [
            'arial' => [
                'label' => 'Arial',
                'css' => 'Arial, Helvetica, sans-serif',
                'tinymce' => 'arial,helvetica,sans-serif',
            ],
            'courier_new' => [
                'label' => 'Courier New',
                'css' => '"Courier New", Courier, monospace',
                'tinymce' => 'courier new,courier,monospace',
            ],
            'georgia' => [
                'label' => 'Georgia',
                'css' => 'Georgia, Palatino, serif',
                'tinymce' => 'georgia,palatino,serif',
            ],
            'tahoma' => [
                'label' => 'Tahoma',
                'css' => 'Tahoma, Arial, Helvetica, sans-serif',
                'tinymce' => 'tahoma,arial,helvetica,sans-serif',
            ],
            'times_new_roman' => [
                'label' => 'Times New Roman',
                'css' => '"Times New Roman", Times, serif',
                'tinymce' => 'times new roman,times,serif',
            ],
            'trebuchet_ms' => [
                'label' => 'Trebuchet MS',
                'css' => '"Trebuchet MS", Geneva, sans-serif',
                'tinymce' => 'trebuchet ms,geneva,sans-serif',
            ],
            'verdana' => [
                'label' => 'Verdana',
                'css' => 'Verdana, Geneva, sans-serif',
                'tinymce' => 'verdana,geneva,sans-serif',
            ],
        ];
    }

    /** @return list<string> */
    public static function emailFontSizeChoices(): array
    {
        return ['12px', '13px', '14px', '15px', '16px', '18px'];
    }

    public static function getEmailFontFamilyKey(): string
    {
        $key = strtolower(trim((string) Settings::get(self::SETTING_EMAIL_FONT_FAMILY, self::EMAIL_FONT_FAMILY_KEY)));
        $choices = self::emailFontFamilyChoices();
        return isset($choices[$key]) ? $key : self::EMAIL_FONT_FAMILY_KEY;
    }

    public static function getEmailFontFamilyCss(): string
    {
        $choices = self::emailFontFamilyChoices();
        return $choices[self::getEmailFontFamilyKey()]['css'] ?? self::EMAIL_FONT_FAMILY;
    }

    public static function getEmailFontFamilyTinymce(): string
    {
        $choices = self::emailFontFamilyChoices();
        return $choices[self::getEmailFontFamilyKey()]['tinymce'] ?? 'arial,helvetica,sans-serif';
    }

    public static function getEmailFontSize(): string
    {
        $size = strtolower(trim((string) Settings::get(self::SETTING_EMAIL_FONT_SIZE, self::EMAIL_FONT_SIZE)));
        if (!in_array($size, self::emailFontSizeChoices(), true)) {
            return self::EMAIL_FONT_SIZE;
        }
        return $size;
    }

    public static function setEmailTypographyDefaults(string $familyKey, string $fontSize): void
    {
        $choices = self::emailFontFamilyChoices();
        $key = strtolower(trim($familyKey));
        if (!isset($choices[$key])) {
            $key = self::EMAIL_FONT_FAMILY_KEY;
        }
        $size = strtolower(trim($fontSize));
        if (!in_array($size, self::emailFontSizeChoices(), true)) {
            $size = self::EMAIL_FONT_SIZE;
        }
        Settings::set(self::SETTING_EMAIL_FONT_FAMILY, $key);
        Settings::set(self::SETTING_EMAIL_FONT_SIZE, $size);
    }

    public static function emailBodyInlineStyle(): string
    {
        return 'font-family:' . self::getEmailFontFamilyCss()
            . ';font-size:' . self::getEmailFontSize()
            . ';line-height:' . self::EMAIL_LINE_HEIGHT
            . ';color:' . self::EMAIL_TEXT_COLOR
            . ';';
    }

    /** TinyMCE content_style – Basis ohne Override auf span (sonst greifen Schrift/Farbe nicht) */
    public static function emailEditorContentStyle(): string
    {
        return 'body { font-family: ' . self::getEmailFontFamilyCss()
            . '; font-size: ' . self::getEmailFontSize()
            . '; line-height: ' . self::EMAIL_LINE_HEIGHT
            . '; color: ' . self::EMAIL_TEXT_COLOR . '; }';
    }

    /**
     * Gemeinsame TinyMCE-Optionen für Compose, Signatur und Belegversand.
     *
     * @return array<string,mixed>
     */
    public static function emailTinyMceOptions(): array
    {
        return [
            'language' => 'de',
            'language_url' => 'https://cdn.jsdelivr.net/npm/tinymce-i18n@24.12.9/langs7/de.js',
            'menubar' => false,
            'plugins' => [
                'advlist', 'autolink', 'lists', 'link', 'image', 'charmap',
                'searchreplace', 'visualblocks', 'code', 'table',
            ],
            'toolbar' => 'undo redo | fontfamily fontsize | bold italic underline strikethrough | forecolor backcolor | alignleft aligncenter alignright | bullist numlist | link image | removeformat | code',
            'block_formats' => 'Absatz=p; Überschrift 3=h3; Überschrift 4=h4',
            'font_family_formats' => 'Arial=arial,helvetica,sans-serif;'
                . ' Courier New=courier new,courier,monospace;'
                . ' Georgia=georgia,palatino,serif;'
                . ' Tahoma=tahoma,arial,helvetica,sans-serif;'
                . ' Times New Roman=times new roman,times,serif;'
                . ' Trebuchet MS=trebuchet ms,geneva,sans-serif;'
                . ' Verdana=verdana,geneva,sans-serif',
            'font_size_formats' => '10px 11px 12px 13px 14px 15px 16px 18px 20px 22px 24px 28px 32px 36px',
            'color_map' => [
                '000000', 'Schwarz',
                '1a1c1c', 'Anthrazit',
                '42484a', 'Grau',
                'FFFFFF', 'Weiß',
                'DC2626', 'Rot',
                'EA580C', 'Orange',
                'CA8A04', 'Gelb',
                '16A34A', 'Grün',
                '2563EB', 'Blau',
                '1994AA', 'Türkis',
                '7C3AED', 'Violett',
            ],
            'branding' => false,
            'promotion' => false,
            'license_key' => 'gpl',
            'relative_urls' => false,
            'remove_script_host' => false,
            'convert_urls' => false,
            'content_style' => self::emailEditorContentStyle(),
            // Defaults für Toolbar / Editor-Init (CrmMailEditor)
            'crm_default_font_family' => self::getEmailFontFamilyTinymce(),
            'crm_default_font_size' => self::getEmailFontSize(),
            // Inline-Styles für Schrift/Farbe explizit erlauben
            'valid_styles' => [
                '*' => 'font-family,font-size,color,background-color,text-align,text-decoration,font-weight,font-style,line-height,margin,padding,border,width,height,max-width',
            ],
        ];
    }

    private static function wrapMailHtmlDocument(string $innerHtml): string
    {
        return '<div style="' . self::emailBodyInlineStyle() . '">' . $innerHtml . '</div>';
    }

    private static function signatureBlockHtml(string $sigHtml): string
    {
        // Basis-Typografie am Container; innere TinyMCE-Formatierungen (Größe/Farbe/Fett) bleiben erhalten
        return self::USER_SIGNATURE_MARKER
            . '<div class="erp-mail-user-signature" style="margin-top:24px;padding-top:16px;border-top:1px solid #e4e7e9;'
            . self::emailBodyInlineStyle() . '">'
            . $sigHtml
            . '</div>';
    }

    /**
     * Nur für Firmen-Fallback-Signatur: äußere fest verdrahtete Schrift entfernen,
     * damit sie zur Mail-Basis passt – ohne Benutzer-Formatierungen zu zerstören.
     */
    private static function normalizeCompanySignatureTypography(string $html): string
    {
        // Nur auf dem äußersten Wrapper (table/div mit margin-top der Poolshop-Signatur)
        $html = preg_replace_callback(
            '/(<(?:table|div)\b[^>]*style=")([^"]*)(")/i',
            static function (array $m): string {
                $style = $m[2];
                $style = preg_replace('/\s*font-family\s*:\s*[^;]+;?/i', '', $style) ?? $style;
                $style = preg_replace('/\s*font-size\s*:\s*[^;]+;?/i', '', $style) ?? $style;
                $style = trim($style, '; ');
                return $m[1] . $style . ($style !== '' ? ';' : '') . $m[3];
            },
            $html,
            1
        ) ?? $html;
        return $html;
    }

    /** @return list<string> */
    public static function documentTemplateTypes(): array
    {
        return ['offer', 'order', 'invoice', 'delivery_note', 'credit_note', 'reminder'];
    }

    /** @return array<string,string> */
    public static function documentTemplateTypeLabels(): array
    {
        return [
            'offer' => 'Angebot',
            'order' => 'Auftrag',
            'invoice' => 'Rechnung',
            'delivery_note' => 'Lieferschein',
            'credit_note' => 'Gutschrift',
            'reminder' => 'Mahnung',
        ];
    }

    public static function documentTemplateSubjectKey(string $type): string
    {
        return 'mail_doc_template_' . $type . '_subject';
    }

    public static function documentTemplateBodyKey(string $type): string
    {
        return 'mail_doc_template_' . $type . '_body';
    }

    /**
     * Persönliche Signatur (roh, ohne Fallback/Platzhalter).
     */
    public static function getUserSignatureHtml(?int $userId): string
    {
        if ($userId === null || $userId <= 0) {
            return '';
        }
        $html = UserPreferences::get($userId, self::PREF_SIGNATURE_HTML, '');
        return is_string($html) ? trim($html) : '';
    }

    public static function setUserSignatureHtml(int $userId, string $html): void
    {
        if ($userId <= 0) {
            return;
        }
        UserPreferences::set($userId, self::PREF_SIGNATURE_HTML, self::sanitizeSignatureHtml($html));
    }

    public static function getDefaultSignatureTemplateHtml(): string
    {
        $html = Settings::get(self::SETTING_SIGNATURE_TEMPLATE, '');
        return is_string($html) ? trim($html) : '';
    }

    public static function setDefaultSignatureTemplateHtml(string $html): void
    {
        Settings::set(self::SETTING_SIGNATURE_TEMPLATE, self::sanitizeSignatureHtml($html));
    }

    /**
     * Effektive Signatur: persönliche Version oder aufgelöste Standardvorlage.
     */
    public static function getEffectiveSignatureHtml(?int $userId): string
    {
        $personal = self::getUserSignatureHtml($userId);
        if ($personal !== '') {
            return self::resolveSignaturePlaceholders($personal, $userId);
        }
        $template = self::getDefaultSignatureTemplateHtml();
        if ($template === '') {
            return '';
        }
        return self::resolveSignaturePlaceholders($template, $userId);
    }

    public static function resolveSignaturePlaceholders(string $html, ?int $userId): string
    {
        if ($html === '') {
            return $html;
        }

        // TinyMCE speichert Klammern manchmal als Entities
        $html = str_replace(
            ['&#123;', '&#125;', '&#x7b;', '&#x7d;', '&lbrace;', '&rbrace;'],
            ['{', '}', '{', '}', '{', '}'],
            $html
        );
        if (strpos($html, '{') === false) {
            return $html;
        }

        $first = '';
        $last = '';
        $email = '';
        $username = '';
        $position = '';
        $phone = '';
        $mobile = '';
        $role = '';
        $roleKey = '';

        if ($userId !== null && $userId > 0 && function_exists('db')) {
            $cols = ['username', 'email', 'first_name', 'last_name', 'role'];
            foreach (['job_position', 'phone', 'mobile'] as $extra) {
                if (db()->columnExists('users', $extra)) {
                    $cols[] = $extra;
                }
            }
            $row = db()->fetchOne(
                'SELECT ' . implode(', ', $cols) . ' FROM users WHERE id = ?',
                [$userId]
            );
            if ($row) {
                $first = trim((string) ($row['first_name'] ?? ''));
                $last = trim((string) ($row['last_name'] ?? ''));
                $email = trim((string) ($row['email'] ?? ''));
                $username = trim((string) ($row['username'] ?? ''));
                $position = trim((string) ($row['job_position'] ?? ''));
                $phone = trim((string) ($row['phone'] ?? ''));
                $mobile = trim((string) ($row['mobile'] ?? ''));
                $roleKey = trim((string) ($row['role'] ?? ''));
                if (class_exists('Settings') && method_exists('Settings', 'getUserRoles')) {
                    $roles = Settings::getUserRoles();
                    $role = (string) ($roles[$roleKey] ?? $roleKey);
                } else {
                    $role = $roleKey;
                }
            }
        }

        $full = trim($first . ' ' . $last);

        $map = [
            'first_name' => $first,
            'last_name' => $last,
            'full_name' => $full,
            'email' => $email,
            'username' => $username,
            'position' => $position,
            'job_position' => $position,
            'phone' => $phone,
            'mobile' => $mobile,
            'role' => $role,
        ];
        foreach ($map as $k => $v) {
            $map[$k] = htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        }

        // 1) Saubere Platzhalter inkl. optionaler Leerzeichen: { full_name }
        foreach ($map as $name => $value) {
            $html = preg_replace('/\{\s*' . preg_quote($name, '/') . '\s*\}/iu', $value, $html) ?? $html;
        }

        // 2) TinyMCE zerlegt oft formatierte Platzhalter mit Tags dazwischen:
        //    {full_<span style="...">name</span>} → Wert behält umschließende Formatierung
        foreach ($map as $name => $value) {
            $chars = preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($chars === []) {
                continue;
            }
            $parts = ['\{\s*'];
            $lastIdx = count($chars) - 1;
            foreach ($chars as $i => $ch) {
                $parts[] = preg_quote($ch, '/');
                if ($i < $lastIdx) {
                    $parts[] = '(?:\s|<[^>]+>)*';
                }
            }
            $parts[] = '\s*\}';
            $pattern = '/' . implode('', $parts) . '/iu';
            $html = preg_replace($pattern, $value, $html) ?? $html;
        }

        return $html;
    }

    public static function sanitizeSignatureHtml(string $html): string
    {
        return self::sanitizeMailHtml($html);
    }

    public static function sanitizeMailHtml(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        // Leere TinyMCE-Inhalte
        if (preg_match('/^(<p>(\s|&nbsp;|<br\s*\/?>)*<\/p>)+$/i', $html)) {
            return '';
        }
        $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html) ?? $html;
        $html = preg_replace('#<iframe\b[^>]*>.*?</iframe>#is', '', $html) ?? $html;
        $html = preg_replace('#\son\w+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)#i', '', $html) ?? $html;
        $html = preg_replace('#javascript\s*:#i', '', $html) ?? $html;
        $html = preg_replace('#data\s*:\s*text/html#i', '', $html) ?? $html;
        return trim($html);
    }

    public static function looksLikeHtml(string $body): bool
    {
        $body = trim($body);
        if ($body === '') {
            return false;
        }
        return (bool) preg_match('/<(p|div|br|span|table|ul|ol|li|h[1-6]|strong|em|b|i|a|img|blockquote)\b/i', $body);
    }

    public static function signatureHtmlToPlain(string $html): string
    {
        if ($html === '') {
            return '';
        }
        if (function_exists('poolshop_html_to_plain_alt')) {
            return poolshop_html_to_plain_alt($html);
        }
        $text = preg_replace('/<br\s*\/?>/i', "\n", $html) ?? $html;
        $text = preg_replace('/<\/p>/i', "\n\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }

    public static function getDocumentTemplateSubject(string $type): string
    {
        $type = strtolower(trim($type));
        if (!in_array($type, self::documentTemplateTypes(), true)) {
            return '';
        }
        return trim((string) Settings::get(self::documentTemplateSubjectKey($type), ''));
    }

    public static function getDocumentTemplateBody(string $type): string
    {
        $type = strtolower(trim($type));
        if (!in_array($type, self::documentTemplateTypes(), true)) {
            return '';
        }
        return trim((string) Settings::get(self::documentTemplateBodyKey($type), ''));
    }

    public static function setDocumentTemplate(string $type, string $subject, string $bodyHtml): void
    {
        $type = strtolower(trim($type));
        if (!in_array($type, self::documentTemplateTypes(), true)) {
            throw new InvalidArgumentException('Unbekannter Belegtyp.');
        }
        Settings::set(self::documentTemplateSubjectKey($type), trim($subject));
        Settings::set(self::documentTemplateBodyKey($type), self::sanitizeMailHtml($bodyHtml));
    }

    public static function ensureTables(): void
    {
        if (!db()->tableExists('erp_mail_messages')) {
            initDatabase();
        }
        // Exchange ItemIds sind oft länger als 120 Zeichen
        try {
            if (db()->tableExists('erp_mail_messages') && db()->columnExists('erp_mail_messages', 'message_uid')) {
                db()->query('ALTER TABLE erp_mail_messages MODIFY message_uid VARCHAR(512) NULL');
            }
        } catch (Throwable $e) {
            // ignorieren, falls keine Rechte / bereits angepasst
        }
        // Remote-Anhänge (EWS): nur Metadaten, Inhalt bei Bedarf
        try {
            if (db()->tableExists('erp_mail_attachments') && !db()->columnExists('erp_mail_attachments', 'remote_ref')) {
                db()->query('ALTER TABLE erp_mail_attachments ADD remote_ref TEXT NULL');
            }
        } catch (Throwable $e) {
            // ignorieren
        }
    }

    public static function uploadRoot(): string
    {
        $dir = dirname(__DIR__, 2) . '/uploads/mail';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /** Temp-Staging für Compose-Anhänge (pro Benutzer). */
    public static function tempRoot(int $userId): string
    {
        $dir = self::uploadRoot() . '/tmp/' . max(0, $userId);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Datei-Upload in Temp-Staging.
     *
     * @param array<string,mixed> $file Element aus $_FILES
     * @return array{ok:bool,message?:string,token?:string,name?:string,mime?:string,size?:int}
     */
    public static function stageUploadedFile(array $file, int $userId): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'Nicht angemeldet.'];
        }
        if (empty($file['tmp_name']) || !is_uploaded_file((string) $file['tmp_name'])) {
            return ['ok' => false, 'message' => 'Keine gültige Upload-Datei.'];
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0) {
            return ['ok' => false, 'message' => 'Die Datei ist leer.'];
        }
        if ($size > self::MAX_ATTACHMENT_BYTES) {
            return ['ok' => false, 'message' => 'Datei ist zu groß (max. ' . self::formatBytes(self::MAX_ATTACHMENT_BYTES) . ').'];
        }

        $orig = self::sanitizeAttachmentFilename((string) ($file['name'] ?? 'Anhang.bin'));
        $ext = strtolower((string) pathinfo($orig, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, self::ALLOWED_ATTACHMENT_EXTENSIONS, true)) {
            return ['ok' => false, 'message' => 'Dateityp nicht erlaubt. Erlaubt: ' . implode(', ', self::ALLOWED_ATTACHMENT_EXTENSIONS)];
        }

        $mime = !empty($file['type'])
            ? (string) $file['type']
            : (function_exists('mime_content_type') ? (@mime_content_type((string) $file['tmp_name']) ?: 'application/octet-stream') : 'application/octet-stream');

        $token = bin2hex(random_bytes(16));
        $binPath = self::stagedBinPath($userId, $token);
        if (!@move_uploaded_file((string) $file['tmp_name'], $binPath)) {
            return ['ok' => false, 'message' => 'Speichern der Datei fehlgeschlagen.'];
        }

        $meta = [
            'token' => $token,
            'name' => $orig,
            'mime' => substr($mime, 0, 250),
            'size' => (int) (@filesize($binPath) ?: $size),
            'source' => 'upload',
            'created_at' => date('c'),
        ];
        if (!self::writeStagedMeta($userId, $token, $meta)) {
            @unlink($binPath);
            return ['ok' => false, 'message' => 'Metadaten konnten nicht gespeichert werden.'];
        }

        return [
            'ok' => true,
            'token' => $token,
            'name' => $meta['name'],
            'mime' => $meta['mime'],
            'size' => $meta['size'],
        ];
    }

    /**
     * Beleg als PDF erzeugen und im Temp-Staging ablegen (ohne Statusänderung).
     * Beim Senden wird das PDF erneut final erzeugt (inkl. Nummer/Status).
     *
     * @return array{ok:bool,message?:string,token?:string,name?:string,mime?:string,size?:int,document_type?:string,document_id?:int,label?:string,context?:array<string,mixed>}
     */
    public static function stageDocumentPdf(string $type, int $docId, int $userId): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'Nicht angemeldet.'];
        }
        $type = strtolower(trim($type));
        if (!in_array($type, self::documentTemplateTypes(), true) || $docId <= 0) {
            return ['ok' => false, 'message' => 'Ungültiger Beleg.'];
        }

        $ctx = document_mail_context($type, $docId);
        if (!$ctx) {
            return ['ok' => false, 'message' => 'Beleg nicht gefunden.'];
        }

        require_once __DIR__ . '/../documents/pdf_export.php';
        if (!function_exists('generateDocumentPdfBinary')) {
            return ['ok' => false, 'message' => 'PDF-Export nicht verfügbar.'];
        }

        try {
            $pdf = generateDocumentPdfBinary($type, $docId);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'PDF konnte nicht erstellt werden: ' . $e->getMessage()];
        }
        if ($pdf === '') {
            return ['ok' => false, 'message' => 'PDF ist leer.'];
        }
        if (strlen($pdf) > self::MAX_ATTACHMENT_BYTES) {
            return ['ok' => false, 'message' => 'Beleg-PDF ist zu groß für den E-Mail-Versand.'];
        }

        require_once __DIR__ . '/../../includes/document_pdf_filename.php';
        $filename = document_pdf_filename_for($type, $docId, null, (string) ($ctx['number'] ?? ''));
        $token = bin2hex(random_bytes(16));
        $binPath = self::stagedBinPath($userId, $token);
        if (@file_put_contents($binPath, $pdf) === false) {
            return ['ok' => false, 'message' => 'PDF konnte nicht gespeichert werden.'];
        }

        $meta = [
            'token' => $token,
            'name' => $filename,
            'mime' => 'application/pdf',
            'size' => strlen($pdf),
            'source' => 'document',
            'document_type' => $type,
            'document_id' => $docId,
            'label' => (string) ($ctx['label'] ?? $filename),
            'created_at' => date('c'),
        ];
        if (!self::writeStagedMeta($userId, $token, $meta)) {
            @unlink($binPath);
            return ['ok' => false, 'message' => 'Metadaten konnten nicht gespeichert werden.'];
        }

        return [
            'ok' => true,
            'token' => $token,
            'name' => $meta['name'],
            'mime' => $meta['mime'],
            'size' => $meta['size'],
            'document_type' => $type,
            'document_id' => $docId,
            'label' => $meta['label'],
            'context' => [
                'email' => (string) ($ctx['email'] ?? ''),
                'subject' => (string) ($ctx['subject'] ?? ''),
                'customer_id' => $ctx['customer_id'] ?? null,
                'document_number' => (string) ($ctx['number'] ?? ''),
                'label' => (string) ($ctx['label'] ?? ''),
            ],
        ];
    }

    /**
     * @return array{ok:bool,message?:string}
     */
    public static function removeStagedAttachment(string $token, int $userId): array
    {
        if ($userId <= 0 || !self::isValidStagingToken($token)) {
            return ['ok' => false, 'message' => 'Ungültiger Anhang.'];
        }
        self::deleteStagedFiles($userId, $token);
        return ['ok' => true, 'message' => 'Anhang entfernt.'];
    }

    /**
     * Belege für ERP-Picker suchen.
     *
     * @return list<array{id:int,type:string,number:string,label:string,customer:string,date:?string,status:string}>
     */
    public static function searchDocuments(string $type, string $q, int $limit = 30): array
    {
        $type = strtolower(trim($type));
        if (!in_array($type, self::documentTemplateTypes(), true)) {
            return [];
        }
        $limit = max(1, min(50, $limit));
        $q = trim($q);
        $like = '%' . $q . '%';

        try {
            switch ($type) {
                case 'offer':
                    require_once __DIR__ . '/../offers/offer.class.php';
                    $rows = Offer::getAll($q !== '' ? ['search' => $q] : [], $limit, 0);
                    return self::mapDocumentSearchRows($type, $rows, 'offer_number', 'created_at');

                case 'invoice':
                    require_once __DIR__ . '/../invoices/invoice.class.php';
                    $rows = Invoice::getAll($q !== '' ? ['search' => $q] : [], $limit, 0);
                    return self::mapDocumentSearchRows($type, $rows, 'invoice_number', 'invoice_date');

                case 'order':
                    $sql = "SELECT o.id, o.order_number AS number, o.status, o.created_at AS doc_date,
                                   c.company_name, c.first_name, c.last_name
                            FROM orders o
                            JOIN customers c ON o.customer_id = c.id
                            WHERE 1=1";
                    $params = [];
                    if ($q !== '') {
                        $sql .= ' AND (o.order_number LIKE ? OR o.title LIKE ? OR c.company_name LIKE ? OR c.last_name LIKE ?)';
                        array_push($params, $like, $like, $like, $like);
                    }
                    $sql .= ' ORDER BY o.created_at DESC LIMIT ' . $limit;
                    return self::mapRawDocumentSearchRows($type, db()->fetchAll($sql, $params), 'Auftrag');

                case 'delivery_note':
                    $sql = "SELECT d.id, d.delivery_note_number AS number, d.status, d.created_at AS doc_date,
                                   c.company_name, c.first_name, c.last_name
                            FROM delivery_notes d
                            JOIN customers c ON d.customer_id = c.id
                            WHERE 1=1";
                    $params = [];
                    if ($q !== '') {
                        $sql .= ' AND (d.delivery_note_number LIKE ? OR c.company_name LIKE ? OR c.last_name LIKE ?)';
                        array_push($params, $like, $like, $like);
                    }
                    $sql .= ' ORDER BY d.created_at DESC LIMIT ' . $limit;
                    return self::mapRawDocumentSearchRows($type, db()->fetchAll($sql, $params), 'Lieferschein');

                case 'credit_note':
                    $sql = "SELECT cn.id, cn.credit_note_number AS number, cn.status, cn.created_at AS doc_date,
                                   c.company_name, c.first_name, c.last_name
                            FROM credit_notes cn
                            JOIN customers c ON cn.customer_id = c.id
                            WHERE 1=1";
                    $params = [];
                    if ($q !== '') {
                        $sql .= ' AND (cn.credit_note_number LIKE ? OR c.company_name LIKE ? OR c.last_name LIKE ?)';
                        array_push($params, $like, $like, $like);
                    }
                    $sql .= ' ORDER BY cn.created_at DESC LIMIT ' . $limit;
                    return self::mapRawDocumentSearchRows($type, db()->fetchAll($sql, $params), 'Gutschrift');

                case 'reminder':
                    $sql = "SELECT r.id, r.reminder_number AS number, r.status, r.reminder_date AS doc_date,
                                   c.company_name, c.first_name, c.last_name, i.invoice_number
                            FROM reminders r
                            JOIN invoices i ON r.invoice_id = i.id
                            JOIN customers c ON i.customer_id = c.id
                            WHERE 1=1";
                    $params = [];
                    if ($q !== '') {
                        $sql .= ' AND (r.reminder_number LIKE ? OR i.invoice_number LIKE ? OR c.company_name LIKE ? OR c.last_name LIKE ?)';
                        array_push($params, $like, $like, $like, $like);
                    }
                    $sql .= ' ORDER BY r.reminder_date DESC LIMIT ' . $limit;
                    $rows = db()->fetchAll($sql, $params);
                    $out = [];
                    $labels = self::documentTemplateTypeLabels();
                    foreach ($rows as $row) {
                        $number = (string) ($row['number'] ?? '');
                        $cust = self::formatCustomerName($row);
                        $inv = trim((string) ($row['invoice_number'] ?? ''));
                        $out[] = [
                            'id' => (int) ($row['id'] ?? 0),
                            'type' => $type,
                            'number' => $number,
                            'label' => ($labels[$type] ?? 'Mahnung') . ' ' . $number . ($inv !== '' ? ' (Rechnung ' . $inv . ')' : ''),
                            'customer' => $cust,
                            'date' => isset($row['doc_date']) ? (string) $row['doc_date'] : null,
                            'status' => (string) ($row['status'] ?? ''),
                        ];
                    }
                    return $out;

                default:
                    return [];
            }
        } catch (Throwable $e) {
            error_log('MailService::searchDocuments: ' . $e->getMessage());
            return [];
        }
    }

    public static function formatBytes(int $bytes): string
    {
        $b = (float) $bytes;
        if ($b < 1024) {
            return (int) $b . ' B';
        }
        if ($b < 1048576) {
            return number_format($b / 1024, 1, ',', '.') . ' KB';
        }
        return number_format($b / 1048576, 1, ',', '.') . ' MB';
    }

    public static function sanitizeAttachmentFilename(string $name): string
    {
        $base = basename(str_replace(["\0", '../', '..\\'], '', $name));
        $base = preg_replace('/[^\w.\- äöüÄÖÜß()]+/u', '_', $base) ?: 'Anhang.bin';
        return mb_substr($base, 0, 180);
    }

    /**
     * Erweiterungspunkt: Listen/Auswertungen als Mail-Anhang.
     * Aktuell bewusst nicht angebunden – Auswertungs-PDFs benötigen Filter/Report-Typ
     * (siehe modules/reports/export.php). Nutzer können exportierte PDFs per Datei-Upload anhängen.
     *
     * @return list<array{id:string,label:string,category:string}>
     */
    public static function listExportAttachmentSources(): array
    {
        // Hook für künftige Kategorien (Reports, Kassabuch, Überweisungsliste, …)
        return [];
    }

    /** @return list<array<string,mixed>> */
    public static function listMessages(string $folder, ?int $userId, string $search = '', int $limit = 80): array
    {
        self::ensureTables();
        $folder = self::normalizeFolder($folder);
        $params = [$folder];
        $sql = "SELECT id, folder, direction, from_email, from_name, to_emails, subject,
                       is_read, customer_id, document_type, document_id, document_number,
                       sent_at, created_at
                FROM erp_mail_messages WHERE folder = ?";
        if ($userId !== null && $userId > 0) {
            $sql .= ' AND (user_id IS NULL OR user_id = ?)';
            $params[] = $userId;
        }
        if ($search !== '') {
            $sql .= ' AND (subject LIKE ? OR to_emails LIKE ? OR from_email LIKE ? OR body_text LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $sql .= ' ORDER BY COALESCE(sent_at, created_at) DESC LIMIT ' . max(1, min(200, $limit));
        return db()->fetchAll($sql, $params);
    }

    public static function getMessage(int $id): ?array
    {
        self::ensureTables();
        $row = db()->fetchOne('SELECT * FROM erp_mail_messages WHERE id = ?', [$id]);
        if (!$row) {
            return null;
        }
        $cols = 'id, filename, mime_type, file_size, storage_path';
        if (db()->columnExists('erp_mail_attachments', 'remote_ref')) {
            $cols .= ', remote_ref';
        }
        $atts = db()->fetchAll(
            'SELECT ' . $cols . ' FROM erp_mail_attachments WHERE message_id = ? ORDER BY id ASC',
            [$id]
        );
        $row['attachments'] = [];
        foreach ($atts as $att) {
            $row['attachments'][] = [
                'id' => (int) $att['id'],
                'filename' => (string) $att['filename'],
                'mime_type' => (string) $att['mime_type'],
                'file_size' => (int) $att['file_size'],
                'is_remote' => self::isRemoteAttachment($att),
            ];
        }
        return $row;
    }

    public static function markRead(int $id): void
    {
        db()->update('erp_mail_messages', ['is_read' => 1], 'id = ?', [$id]);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{ok:bool,message?:string,id?:int}
     */
    public static function saveDraft(array $payload, ?int $userId): array
    {
        self::ensureTables();
        $id = (int) ($payload['id'] ?? 0);
        $data = self::normalizePayload($payload, 'drafts', 'outbound', $userId);
        $attachments = self::buildAttachments($payload, $userId);

        // Bidirektional: Entwurf auch in Outlook/Exchange (EWS) speichern
        if (self::usesExchangeEws()) {
            $existingUid = '';
            if ($id > 0) {
                $row = db()->fetchOne('SELECT message_uid FROM erp_mail_messages WHERE id = ?', [$id]);
                $existingUid = (string) ($row['message_uid'] ?? '');
            }
            $ews = self::ewsSaveDraftMessage($payload, $attachments, $existingUid);
            if (!empty($ews['ok']) && !empty($ews['message_uid'])) {
                $data['message_uid'] = (string) $ews['message_uid'];
            }
        }

        if ($id > 0) {
            db()->update('erp_mail_messages', $data, 'id = ?', [$id]);
            self::replaceAttachments($id, $payload['attachments'] ?? [], $attachments);
            return ['ok' => true, 'id' => $id, 'message' => 'Entwurf gespeichert' . (self::usesExchangeEws() ? ' (CRM + Outlook).' : '.')];
        }
        $newId = (int) db()->insert('erp_mail_messages', $data);
        self::replaceAttachments($newId, $payload['attachments'] ?? [], $attachments);
        return ['ok' => true, 'id' => $newId, 'message' => 'Entwurf gespeichert' . (self::usesExchangeEws() ? ' (CRM + Outlook).' : '.')];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{ok:bool,message?:string,id?:int}
     */
    public static function sendMessage(array $payload, ?int $userId): array
    {
        self::ensureTables();
        $company = Settings::getCompanyData();
        $toList = self::parseEmailList((string) ($payload['to'] ?? ''));
        if ($toList === []) {
            return ['ok' => false, 'message' => 'Bitte mindestens einen Empfänger angeben.'];
        }

        $subject = trim((string) ($payload['subject'] ?? ''));
        $body = trim((string) ($payload['body'] ?? ''));
        if ($subject === '') {
            return ['ok' => false, 'message' => 'Betreff fehlt.'];
        }

        $attachments = self::buildAttachments($payload, $userId);
        if (count($attachments) > self::MAX_ATTACHMENTS) {
            return ['ok' => false, 'message' => 'Zu viele Anhänge (max. ' . self::MAX_ATTACHMENTS . ').'];
        }

        $draftId = (int) ($payload['id'] ?? 0);
        $ewsMessageUid = '';
        $sentViaEws = false;
        $hasFiles = $attachments !== [];

        // Mit Anhängen: zuerst SMTP. EWS-CreateItem mit PDF sprengt oft Timeout/Speicher
        // und liefert dann eine leere API-Antwort.
        if (self::usesExchangeEws() && !$hasFiles) {
            $existingUid = '';
            if ($draftId > 0) {
                $row = db()->fetchOne('SELECT message_uid FROM erp_mail_messages WHERE id = ?', [$draftId]);
                $existingUid = (string) ($row['message_uid'] ?? '');
            }
            $ewsSend = self::ewsSendMessage($toList, $payload, $subject, $body, $attachments, $existingUid);
            if (!empty($ewsSend['ok'])) {
                $sentViaEws = true;
                $ewsMessageUid = (string) ($ewsSend['message_uid'] ?? '');
            } else {
                $sendResult = self::dispatchEmail($toList, $payload, $subject, $body, $company, $attachments, $userId);
                if (!$sendResult['ok']) {
                    return [
                        'ok' => false,
                        'message' => 'Exchange-Versand fehlgeschlagen: ' . (string) ($ewsSend['message'] ?? '')
                            . ' · SMTP: ' . (string) ($sendResult['message'] ?? ''),
                    ];
                }
            }
        } else {
            $sendResult = self::dispatchEmail($toList, $payload, $subject, $body, $company, $attachments, $userId);
            $attBytes = 0;
            foreach ($attachments as $att) {
                $attBytes += strlen((string) ($att['data'] ?? ''));
            }
            // Große PDFs nicht nochmal über EWS versuchen (Timeout/Speicher → leere Antwort)
            if (!$sendResult['ok'] && self::usesExchangeEws() && $attBytes < 400000) {
                $ewsSend = self::ewsSendMessage($toList, $payload, $subject, $body, $attachments, '');
                if (!empty($ewsSend['ok'])) {
                    $sentViaEws = true;
                    $ewsMessageUid = (string) ($ewsSend['message_uid'] ?? '');
                } else {
                    return [
                        'ok' => false,
                        'message' => 'SMTP: ' . (string) ($sendResult['message'] ?? '')
                            . ' · Exchange: ' . (string) ($ewsSend['message'] ?? ''),
                    ];
                }
            } elseif (!$sendResult['ok']) {
                return $sendResult;
            }
        }

        $data = self::normalizePayload($payload, 'sent', 'outbound', $userId);
        $data['sent_at'] = date('Y-m-d H:i:s');
        $data['is_read'] = 1;
        if ($ewsMessageUid !== '') {
            $data['message_uid'] = $ewsMessageUid;
        }

        if ($draftId > 0) {
            db()->update('erp_mail_messages', $data, 'id = ?', [$draftId]);
            self::replaceAttachments($draftId, $payload['attachments'] ?? [], $attachments);
            $messageId = $draftId;
        } else {
            $messageId = (int) db()->insert('erp_mail_messages', $data);
            self::storeAttachments($messageId, $attachments);
        }

        self::cleanupStagedTokens($payload, $userId);
        self::maybeMarkDocumentSent($payload);

        $msg = $sentViaEws
            ? 'E-Mail wurde gesendet (CRM + Outlook/Exchange).'
            : 'E-Mail wurde gesendet.';
        return ['ok' => true, 'id' => $messageId, 'message' => $msg];
    }

    /**
     * @return array{ok:bool,message?:string,id?:int}
     */
    public static function sendDocument(array $payload, ?int $userId): array
    {
        @set_time_limit(120);
        $type = (string) ($payload['document_type'] ?? '');
        $docId = (int) ($payload['document_id'] ?? 0);
        if ($type === '' || $docId <= 0) {
            return ['ok' => false, 'message' => 'Beleg fehlt.'];
        }

        $ctxBefore = document_mail_context($type, $docId);
        if (!$ctxBefore) {
            return ['ok' => false, 'message' => 'Beleg nicht gefunden.'];
        }

        // Status/Nummer vor PDF-Erzeugung finalisieren (z. B. ENTW- → echte Rechnungsnummer)
        self::prepareDocumentForSend($type, $docId);

        $ctx = document_mail_context($type, $docId);
        if (!$ctx) {
            return ['ok' => false, 'message' => 'Beleg nicht gefunden.'];
        }

        $oldNumber = (string) ($ctxBefore['number'] ?? '');
        $newNumber = (string) ($ctx['number'] ?? '');
        if ($oldNumber !== '' && $newNumber !== '' && $oldNumber !== $newNumber) {
            foreach (['subject', 'body'] as $field) {
                if (!empty($payload[$field])) {
                    $payload[$field] = str_replace($oldNumber, $newNumber, (string) $payload[$field]);
                }
            }
        }

        $attachDocument = !isset($payload['attach_document']) || (string) $payload['attach_document'] === '1';

        if ($attachDocument) {
            require_once __DIR__ . '/../documents/pdf_export.php';
            if (!function_exists('generateDocumentPdfBinary')) {
                return ['ok' => false, 'message' => 'PDF-Export nicht verfügbar.'];
            }

            try {
                $pdf = generateDocumentPdfBinary($type, $docId);
            } catch (Throwable $e) {
                return ['ok' => false, 'message' => 'PDF konnte nicht erstellt werden: ' . $e->getMessage()];
            }

            require_once __DIR__ . '/../../includes/document_pdf_filename.php';
            $filename = document_pdf_filename_for($type, $docId, null, (string) ($ctx['number'] ?? ''));
            $payload['attachments'] = array_merge(
                [['name' => $filename, 'content_base64' => base64_encode($pdf), 'mime' => 'application/pdf']],
                is_array($payload['attachments'] ?? null) ? $payload['attachments'] : []
            );
        }

        if ($type === 'invoice'
            && !empty($payload['attach_stored_files'])
            && (string) $payload['attach_stored_files'] === '1') {
            require_once __DIR__ . '/../invoices/invoice_attachments.class.php';
            if (InvoiceAttachments::tableExists()) {
                $stored = InvoiceAttachments::buildMailAttachmentsPayload($docId);
                if ($stored !== []) {
                    $payload['attachments'] = array_merge(
                        is_array($payload['attachments'] ?? null) ? $payload['attachments'] : [],
                        $stored
                    );
                }
            }
        }

        $payload['document_type'] = $type;
        $payload['document_id'] = $docId;
        $payload['document_number'] = $ctx['number'];
        if (empty($payload['customer_id']) && !empty($ctx['customer_id'])) {
            $payload['customer_id'] = $ctx['customer_id'];
        }

        return self::sendMessage($payload, $userId);
    }

    public static function moveToTrash(int $id): array
    {
        self::ensureTables();
        $row = db()->fetchOne('SELECT id, message_uid, folder FROM erp_mail_messages WHERE id = ?', [$id]);
        if (!$row) {
            return ['ok' => false, 'message' => 'Nachricht nicht gefunden.'];
        }

        $remoteOk = true;
        $remoteMsg = '';
        if (self::usesExchangeEws()) {
            $uid = (string) ($row['message_uid'] ?? '');
            if (strpos($uid, 'ews:') === 0) {
                $del = self::ewsDeleteOrTrashMessage($uid);
                $remoteOk = !empty($del['ok']);
                $remoteMsg = (string) ($del['message'] ?? '');
            }
        }

        db()->update('erp_mail_messages', ['folder' => 'trash'], 'id = ?', [$id]);
        if (!$remoteOk && $remoteMsg !== '') {
            return [
                'ok' => true,
                'message' => 'Im CRM gelöscht, Outlook-Sync fehlgeschlagen: ' . $remoteMsg,
            ];
        }
        return [
            'ok' => true,
            'message' => self::usesExchangeEws()
                ? 'Nachricht gelöscht (CRM + Outlook).'
                : 'Nachricht gelöscht.',
        ];
    }

    public static function usesExchangeEws(): bool
    {
        return self::getMailProvider() === 'w4y_exchange';
    }

    /**
     * Posteingang-Provider: imap | exchange_imap | exchange_graph
     */
    public static function getMailProvider(): string
    {
        $provider = strtolower(trim((string) Settings::get('mail_provider', 'imap')));
        $allowed = ['imap', 'w4y_imap', 'w4y_exchange', 'exchange_imap', 'exchange_graph'];
        if (!in_array($provider, $allowed, true)) {
            return 'imap';
        }
        return $provider;
    }

    /** Provider, die über IMAP verbinden (nicht Graph/EWS). */
    public static function isImapProvider(?string $provider = null): bool
    {
        $provider = $provider ?? self::getMailProvider();
        return in_array($provider, ['imap', 'w4y_imap', 'exchange_imap'], true);
    }

    /**
     * Empfohlene Defaults je Provider (für UI-Vorausfüllung).
     *
     * @return array{imap_host:string,imap_port:int,imap_encryption:string,smtp_host:string,smtp_port:int,smtp_encryption:string,hint:string}
     */
    public static function providerDefaults(string $provider): array
    {
        if ($provider === 'w4y_exchange') {
            return [
                'imap_host' => 'exchange.world4you.com',
                'imap_port' => 993,
                'imap_encryption' => 'ssl',
                'smtp_host' => 'smtp.world4you.com',
                'smtp_port' => 587,
                'smtp_encryption' => 'tls',
                'hint' => 'World4You Hosted Exchange: Abruf über EWS/HTTPS (Port 443) – IMAP Port 993 ist vom Webhost oft gesperrt. Benutzer = volle E-Mail, Passwort = Postfach-Passwort (OWA: exchange.world4you.com).',
            ];
        }
        if ($provider === 'w4y_imap') {
            return [
                'imap_host' => 'imap.world4you.com',
                'imap_port' => 993,
                'imap_encryption' => 'ssl',
                'smtp_host' => 'smtp.world4you.com',
                'smtp_port' => 587,
                'smtp_encryption' => 'tls',
                'hint' => 'World4You Standard-Mail: imap.world4you.com:993 SSL. Benutzer = volle E-Mail. Passwort im Webmail prüfen; bei Exchange-Produkt stattdessen „World4You Exchange“ wählen.',
            ];
        }
        if ($provider === 'exchange_imap' || $provider === 'exchange_graph') {
            return [
                'imap_host' => 'outlook.office365.com',
                'imap_port' => 993,
                'imap_encryption' => 'ssl',
                'smtp_host' => 'smtp.office365.com',
                'smtp_port' => 587,
                'smtp_encryption' => 'tls',
                'hint' => 'Microsoft 365 / Exchange Online: Bei AUTHENTICATIONFAILED meist Basic Auth deaktiviert – dann „Microsoft Graph“ nutzen oder App-Kennwort / SMTP AUTH aktivieren.',
            ];
        }
        return [
            'imap_host' => '',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'smtp_host' => '',
            'smtp_port' => 587,
            'smtp_encryption' => 'tls',
            'hint' => 'Klassisches IMAP. Benutzer = vollständige E-Mail-Adresse. Passwort mit Webmail prüfen.',
        ];
    }

    /** @return array{ok:bool,message:string} */
    public static function testInboxConnection(): array
    {
        $provider = self::getMailProvider();
        if ($provider === 'exchange_graph') {
            $token = self::exchangeGraphGetToken();
            if (empty($token['ok'])) {
                return ['ok' => false, 'message' => (string) ($token['message'] ?? 'Graph-Anmeldung fehlgeschlagen.')];
            }
            $mailbox = trim((string) Settings::get('mail_exchange_mailbox', Settings::get('mail_imap_user', '')));
            if ($mailbox === '') {
                return ['ok' => false, 'message' => 'Exchange-Mailbox (UPN / E-Mail) fehlt.'];
            }
            $probe = self::exchangeGraphRequest(
                'GET',
                'https://graph.microsoft.com/v1.0/users/' . rawurlencode($mailbox) . '/mailFolders/inbox?$select=displayName,totalItemCount',
                (string) $token['access_token']
            );
            if (empty($probe['ok'])) {
                return ['ok' => false, 'message' => 'Graph-Verbindung fehlgeschlagen: ' . (string) ($probe['message'] ?? 'unbekannt')];
            }
            $count = (int) (($probe['data']['totalItemCount'] ?? 0));
            return ['ok' => true, 'message' => 'Exchange Graph OK – Posteingang erreichbar (' . $count . ' Nachrichten).'];
        }

        // World4You Hosted Exchange: EWS über HTTPS (Port 443) – IMAP 993 oft vom Webhost gesperrt
        if ($provider === 'w4y_exchange') {
            return self::testInboxViaEws();
        }

        $imap = self::openImapConnection(true);
        if (empty($imap['ok'])) {
            $msg = (string) ($imap['message'] ?? 'IMAP-Verbindung fehlgeschlagen.');
            // Typischer Fall: Exchange-Postfach fälschlich gegen imap.world4you.com
            if ($provider === 'w4y_imap' && stripos($msg, 'AUTHENTICATIONFAILED') !== false) {
                $ews = self::testInboxViaEws();
                if (!empty($ews['ok'])) {
                    Settings::set('mail_provider', 'w4y_exchange');
                    Settings::set('mail_imap_host', 'exchange.world4you.com');
                    return [
                        'ok' => true,
                        'message' => 'IMAP-Login abgelehnt, aber Exchange EWS/HTTPS funktioniert. Provider wurde auf „World4You Exchange“ umgestellt. ' . (string) $ews['message'],
                    ];
                }
                $msg .= ' Hinweis: office@… ist oft ein Exchange-Postfach – Provider „World4You Exchange“ wählen (Abruf per HTTPS, nicht IMAP).';
            }
            return ['ok' => false, 'message' => $msg];
        }
        $check = @imap_check($imap['connection']);
        $n = $check ? (int) ($check->Nmsgs ?? 0) : 0;
        imap_close($imap['connection']);
        $labels = [
            'w4y_imap' => 'World4You IMAP',
            'exchange_imap' => 'Microsoft 365 IMAP',
        ];
        $label = $labels[$provider] ?? 'IMAP';
        return ['ok' => true, 'message' => $label . ' OK – Posteingang erreichbar (' . $n . ' Nachrichten).'];
    }

    /**
     * Synchronisiert Posteingang, Gesendet, Entwürfe und Papierkorb.
     *
     * @return array{ok:bool,message:string,imported?:int,folders?:array<string,int>}
     */
    public static function syncInbox(?int $userId): array
    {
        self::ensureTables();
        @set_time_limit(120);
        $provider = self::getMailProvider();
        if ($provider === 'exchange_graph') {
            return self::syncFoldersViaGraph($userId);
        }
        if ($provider === 'w4y_exchange') {
            return self::syncFoldersViaEws($userId);
        }
        return self::syncFoldersViaImap($userId);
    }

    /**
     * CRM-Ordner → EWS DistinguishedFolderId / Graph-Ordner.
     *
     * @return array<string,string>
     */
    private static function remoteFolderMap(): array
    {
        return [
            'inbox' => 'inbox',
            'sent' => 'sentitems',
            'drafts' => 'drafts',
            'trash' => 'deleteditems',
        ];
    }

    private static function folderDirection(string $folder): string
    {
        return in_array($folder, ['sent', 'drafts'], true) ? 'outbound' : 'inbound';
    }

    /**
     * Nachricht speichern oder Ordner aktualisieren (bei Verschiebung auf dem Server).
     *
     * @param array<string,mixed> $data
     * @return array{is_new:bool,id:int}
     */
    private static function upsertSyncedMessage(string $messageUid, string $folder, array $data): array
    {
        $existing = db()->fetchOne(
            'SELECT id, folder, message_uid FROM erp_mail_messages WHERE message_uid = ? LIMIT 1',
            [$messageUid]
        );
        // Ältere UIDs mit ChangeKey-Suffix (ews:id::ck)
        if (!$existing && strpos($messageUid, 'ews:') === 0) {
            $existing = db()->fetchOne(
                'SELECT id, folder, message_uid FROM erp_mail_messages WHERE message_uid LIKE ? LIMIT 1',
                [$messageUid . '::%']
            );
        }
        if ($existing) {
            $upd = [
                'folder' => $folder,
                'message_uid' => $messageUid,
            ];
            if (isset($data['is_read'])) {
                $upd['is_read'] = $data['is_read'];
            }
            db()->update('erp_mail_messages', $upd, 'id = ?', [(int) $existing['id']]);
            return ['is_new' => false, 'id' => (int) $existing['id']];
        }
        $data['message_uid'] = $messageUid;
        $data['folder'] = $folder;
        $id = (int) db()->insert('erp_mail_messages', $data);
        return ['is_new' => true, 'id' => $id];
    }

    /**
     * @param bool $quickTest Kurze Timeouts, kein Host-Fallback (für „Verbindung testen“)
     * @return array{ok:bool,message?:string,connection?:mixed}
     */
    private static function openImapConnection(bool $quickTest = false): array
    {
        if (!function_exists('imap_open')) {
            return ['ok' => false, 'message' => 'PHP-IMAP-Erweiterung nicht verfügbar. Posteingang-Sync deaktiviert.'];
        }

        // Sonst blockieren fehlgeschlagene Versuche minutenlang (Default-Timeouts oft 60s+)
        $openTimeout = $quickTest ? 8 : 12;
        if (function_exists('imap_timeout')) {
            @imap_timeout(IMAP_OPENTIMEOUT, $openTimeout);
            @imap_timeout(IMAP_READTIMEOUT, $openTimeout);
            @imap_timeout(IMAP_WRITETIMEOUT, $openTimeout);
            @imap_timeout(IMAP_CLOSETIMEOUT, 5);
        }
        if ($quickTest) {
            @set_time_limit(25);
        }

        $host = trim((string) Settings::get('mail_imap_host', ''));
        $user = trim((string) Settings::get('mail_imap_user', ''));
        // Nur äußere Leerzeichen entfernen – Passwörter können interne Spaces haben
        $pass = preg_replace('/^\s+|\s+$/u', '', (string) Settings::get('mail_imap_pass', '')) ?? '';
        if ($host === '' || $user === '') {
            return ['ok' => false, 'message' => 'IMAP ist nicht konfiguriert (E-Mail → Einstellungen → Posteingang).'];
        }
        if ($pass === '') {
            return ['ok' => false, 'message' => 'IMAP-Passwort fehlt. Bitte unter E-Mail → Einstellungen speichern und Passwort neu eintragen.'];
        }

        $provider = self::getMailProvider();
        if (strpos($user, '@') === false) {
            return ['ok' => false, 'message' => 'Benutzer muss die vollständige E-Mail-Adresse sein (z. B. office@firma.at), nicht nur der Name vor dem @.'];
        }

        // World4You: Host fest zum gewählten Produkt
        if ($provider === 'w4y_exchange') {
            $host = 'exchange.world4you.com';
        } elseif ($provider === 'w4y_imap') {
            $host = 'imap.world4you.com';
        } elseif ($provider === 'exchange_imap' && ($host === '' || stripos($host, 'world4you') !== false)) {
            $host = 'outlook.office365.com';
        }

        $port = max(1, (int) Settings::get('mail_imap_port', '993'));
        if (in_array($provider, ['w4y_exchange', 'w4y_imap', 'exchange_imap'], true)) {
            $port = 993;
        }
        $enc = strtolower(trim((string) Settings::get('mail_imap_encryption', 'ssl')));
        if (in_array($provider, ['w4y_exchange', 'w4y_imap', 'exchange_imap'], true)) {
            $enc = 'ssl';
        }

        // Schneller TCP-Check bevor imap_open hängt
        $tcp = self::probeTcpPort($host, $port, $quickTest ? 5 : 8);
        if (empty($tcp['ok'])) {
            return [
                'ok' => false,
                'message' => 'IMAP-Server nicht erreichbar (' . $host . ':' . $port . '). '
                    . (string) ($tcp['message'] ?? 'Timeout')
                    . ' – Oft blockiert der Webhost ausgehende Verbindungen auf Port 993. World4You-Support fragen oder Abruf von einem Server mit freiem Outbound-IMAP.',
            ];
        }

        // Expliziter Provider: nur ein Host, max. 2 Verbindungsstrings
        $hostsToTry = [$host];
        if (!$quickTest && $provider === 'imap') {
            if (stripos($host, 'imap.world4you.com') !== false) {
                $hostsToTry[] = 'exchange.world4you.com';
            } elseif (stripos($host, 'exchange.world4you.com') !== false) {
                $hostsToTry[] = 'imap.world4you.com';
            }
        }

        $lastErr = '';
        foreach ($hostsToTry as $tryHost) {
            $candidates = [];
            $base = '{' . $tryHost . ':' . $port . '/imap';
            if ($enc === 'ssl') {
                $candidates[] = $base . '/ssl/novalidate-cert}INBOX';
                if (!$quickTest) {
                    $candidates[] = $base . '/ssl}INBOX';
                }
            } elseif ($enc === 'tls') {
                $candidates[] = $base . '/tls/novalidate-cert}INBOX';
                if (!$quickTest) {
                    $candidates[] = $base . '/tls}INBOX';
                }
            } else {
                $candidates[] = $base . '/notls}INBOX';
            }

            foreach (array_unique($candidates) as $mailbox) {
                imap_errors();
                imap_alerts();
                $imap = @imap_open($mailbox, $user, $pass, 0, 1);
                if ($imap) {
                    if ($tryHost !== trim((string) Settings::get('mail_imap_host', ''))) {
                        Settings::set('mail_imap_host', $tryHost);
                    }
                    return ['ok' => true, 'connection' => $imap];
                }
                $err = (string) (imap_last_error() ?: 'keine Antwort');
                $lastErr = $err;
                // Auth-Fehler: sofort abbrechen (weitere Varianten bringen nichts)
                if (stripos($err, 'AUTHENTICATIONFAILED') !== false || stripos($err, 'Authentication failed') !== false) {
                    break 2;
                }
            }
        }

        $diag = ' (Server: ' . $host . ':' . $port . ', Benutzer: ' . $user . ', Passwort: '
            . strlen($pass) . ' Zeichen, Provider: ' . $provider . ')';

        $hint = '';
        if (stripos($lastErr, 'AUTHENTICATIONFAILED') !== false || stripos($lastErr, 'Authentication failed') !== false) {
            if ($provider === 'exchange_imap' || stripos($host, 'office365') !== false || stripos($host, 'outlook.') !== false) {
                $hint = ' Microsoft 365 blockiert oft Basic Auth – Provider auf „Exchange (Microsoft Graph)“ umstellen.';
            } elseif (stripos($host, 'world4you') !== false || $provider === 'w4y_imap' || $provider === 'w4y_exchange') {
                $hint = ' World4You: Webmail-Login mit denselben Daten prüfen; bei Exchange exchange.world4you.com; Passwort neu setzen und speichern.';
            } else {
                $hint = ' Benutzer (volle E-Mail), Postfach-Passwort und Server prüfen.';
            }
        } elseif ($lastErr === '' || stripos($lastErr, 'timed out') !== false || stripos($lastErr, 'timeout') !== false) {
            $hint = ' Verbindungs-Timeout – ausgehendes IMAP (Port 993) vom Webhost ggf. gesperrt.';
        }

        return ['ok' => false, 'message' => 'IMAP-Verbindung fehlgeschlagen: ' . ($lastErr !== '' ? $lastErr : 'Timeout') . $diag . $hint];
    }

    /**
     * Schneller Erreichbarkeitscheck (vermeidet lange imap_open-Hänger).
     *
     * @return array{ok:bool,message?:string}
     */
    private static function probeTcpPort(string $host, int $port, int $timeoutSec = 5): array
    {
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client(
            'tcp://' . $host . ':' . $port,
            $errno,
            $errstr,
            max(1, $timeoutSec),
            STREAM_CLIENT_CONNECT
        );
        if ($fp) {
            fclose($fp);
            return ['ok' => true];
        }
        return [
            'ok' => false,
            'message' => trim($errstr !== '' ? $errstr : ('TCP-Fehler ' . $errno)),
        ];
    }

    /** @var int|null Erfolgreiche cURL-Auth für EWS (wird pro Request-Lauf gecacht). */
    private static $ewsAuthMode = null;

    private static function ewsEndpointUrl(): string
    {
        $custom = trim((string) Settings::get('mail_ews_url', ''));
        if ($custom !== '') {
            return $custom;
        }
        return 'https://exchange.world4you.com/EWS/Exchange.asmx';
    }

    private static function ewsMailboxAddress(): string
    {
        $mailbox = trim((string) Settings::get('mail_exchange_mailbox', ''));
        if ($mailbox === '' || strpos($mailbox, '@') === false) {
            $mailbox = trim((string) Settings::get('mail_imap_user', ''));
        }
        return $mailbox;
    }

    /** DistinguishedFolderId inkl. Mailbox (nötig bei Hosted Exchange). */
    private static function ewsFolderIdXml(string $distinguishedId): string
    {
        $id = htmlspecialchars($distinguishedId, ENT_QUOTES, 'UTF-8');
        $mailbox = htmlspecialchars(self::ewsMailboxAddress(), ENT_QUOTES, 'UTF-8');
        $inner = '';
        if ($mailbox !== '' && strpos($mailbox, '@') !== false) {
            $inner = '<t:Mailbox><t:EmailAddress>' . $mailbox . '</t:EmailAddress></t:Mailbox>';
        }
        return '<t:DistinguishedFolderId Id="' . $id . '">' . $inner . '</t:DistinguishedFolderId>';
    }

    private static function ewsSoapErrorMessage(string $body): string
    {
        if (!preg_match('/ResponseClass\s*=\s*["\']Error["\']/i', $body)
            && stripos($body, '<faultstring') === false
            && stripos($body, 'Fault>') === false
        ) {
            return '';
        }
        if (preg_match('/<(?:[\w.]+:)?MessageText[^>]*>([^<]+)</i', $body, $m)
            || preg_match('/<(?:[\w.]+:)?faultstring[^>]*>([^<]+)</i', $body, $m)
            || preg_match('/<(?:[\w.]+:)?ResponseCode[^>]*>([^<]+)</i', $body, $m)
        ) {
            return trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
        }
        return 'SOAP-Fehler';
    }

    /**
     * @return array{user:string,pass:string}|array{ok:false,message:string}
     */
    private static function ewsCredentials(): array
    {
        $user = trim((string) Settings::get('mail_imap_user', ''));
        $pass = preg_replace('/^\s+|\s+$/u', '', (string) Settings::get('mail_imap_pass', '')) ?? '';
        if ($user === '' || strpos($user, '@') === false) {
            return ['ok' => false, 'message' => 'EWS: Benutzer muss die vollständige E-Mail-Adresse sein.'];
        }
        if ($pass === '') {
            return ['ok' => false, 'message' => 'EWS: Passwort fehlt. Bitte speichern und erneut testen.'];
        }
        return ['user' => $user, 'pass' => $pass];
    }

    /** @return array{ok:bool,message:string} */
    private static function testInboxViaEws(): array
    {
        $creds = self::ewsCredentials();
        if (isset($creds['ok']) && $creds['ok'] === false) {
            return ['ok' => false, 'message' => (string) ($creds['message'] ?? 'EWS-Zugangsdaten fehlen.')];
        }

        $folderXml = self::ewsFolderIdXml('inbox');
        $xml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"
 xmlns:t="http://schemas.microsoft.com/exchange/services/2006/types"
 xmlns:m="http://schemas.microsoft.com/exchange/services/2006/messages">
  <soap:Header>
    <t:RequestServerVersion Version="Exchange2013"/>
  </soap:Header>
  <soap:Body>
    <m:GetFolder>
      <m:FolderShape>
        <t:BaseShape>Default</t:BaseShape>
      </m:FolderShape>
      <m:FolderIds>
        {$folderXml}
      </m:FolderIds>
    </m:GetFolder>
  </soap:Body>
</soap:Envelope>
XML;

        $res = self::ewsRequest($xml, (string) $creds['user'], (string) $creds['pass'], 'GetFolder');
        if (empty($res['ok'])) {
            return ['ok' => false, 'message' => 'World4You Exchange (EWS/HTTPS) fehlgeschlagen: ' . (string) ($res['message'] ?? 'unbekannt')];
        }

        $count = 0;
        if (preg_match('/<(?:[\w.]+:)?TotalCount[^>]*>(\d+)</i', (string) $res['body'], $m)) {
            $count = (int) $m[1];
        }

        return [
            'ok' => true,
            'message' => 'World4You Exchange (EWS/HTTPS) OK – Posteingang erreichbar (' . $count . ' Nachrichten).',
        ];
    }

    /**
     * @return array{ok:bool,message:string,imported?:int,folders?:array<string,int>}
     */
    private static function syncFoldersViaEws(?int $userId): array
    {
        self::ensureTables();
        $creds = self::ewsCredentials();
        if (isset($creds['ok']) && $creds['ok'] === false) {
            return ['ok' => false, 'message' => (string) ($creds['message'] ?? 'EWS-Zugangsdaten fehlen.')];
        }

        $totals = ['inbox' => 0, 'sent' => 0, 'drafts' => 0, 'trash' => 0];
        $found = ['inbox' => 0, 'sent' => 0, 'drafts' => 0, 'trash' => 0];
        $errors = [];
        foreach (self::remoteFolderMap() as $localFolder => $ewsFolder) {
            $r = self::syncOneEwsFolder($localFolder, $ewsFolder, (string) $creds['user'], (string) $creds['pass'], $userId);
            if (!empty($r['ok'])) {
                $totals[$localFolder] = (int) ($r['imported'] ?? 0);
                $found[$localFolder] = (int) ($r['found'] ?? 0);
            } else {
                $errors[] = self::folderLabelDe($localFolder) . ': ' . (string) ($r['message'] ?? 'Fehler');
            }
        }

        $imported = array_sum($totals);
        $foundSum = array_sum($found);
        if ($imported === 0 && $foundSum === 0 && count($errors) === 4) {
            return ['ok' => false, 'message' => 'EWS-Sync fehlgeschlagen: ' . implode(' · ', $errors), 'folders' => $totals];
        }

        $parts = [];
        foreach ($totals as $f => $n) {
            $parts[] = self::folderLabelDe($f) . ' ' . (int) $found[$f] . ' gefunden, +' . $n . ' neu';
        }
        $msg = 'Sync: ' . implode('; ', $parts) . ' (EWS/HTTPS).';
        if ($errors !== []) {
            $msg .= ' Hinweise: ' . implode(' · ', $errors);
        }
        if ($foundSum === 0 && $errors === []) {
            $msg .= ' Keine Nachrichten vom Server – Mailbox/Passwort und OWA prüfen.';
        }
        return ['ok' => true, 'message' => $msg, 'imported' => $imported, 'folders' => $totals];
    }

    private static function folderLabelDe(string $folder): string
    {
        return match ($folder) {
            'sent' => 'Gesendet',
            'drafts' => 'Entwürfe',
            'trash' => 'Papierkorb',
            default => 'Posteingang',
        };
    }

    /**
     * @return array{ok:bool,message?:string,imported?:int,found?:int}
     */
    private static function syncOneEwsFolder(
        string $localFolder,
        string $ewsFolderId,
        string $user,
        string $pass,
        ?int $userId
    ): array {
        $folderXml = self::ewsFolderIdXml($ewsFolderId);
        // Kein SortOrder: DateTimeReceived schlägt bei Entwürfen/Gesendet oft fehl und liefert 0 Items.
        $findXml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"
 xmlns:t="http://schemas.microsoft.com/exchange/services/2006/types"
 xmlns:m="http://schemas.microsoft.com/exchange/services/2006/messages">
  <soap:Header>
    <t:RequestServerVersion Version="Exchange2013"/>
  </soap:Header>
  <soap:Body>
    <m:FindItem Traversal="Shallow">
      <m:ItemShape>
        <t:BaseShape>IdOnly</t:BaseShape>
      </m:ItemShape>
      <m:IndexedPageItemView MaxEntriesReturned="50" Offset="0" BasePoint="Beginning"/>
      <m:ParentFolderIds>
        {$folderXml}
      </m:ParentFolderIds>
    </m:FindItem>
  </soap:Body>
</soap:Envelope>
XML;

        $find = self::ewsRequest($findXml, $user, $pass, 'FindItem');
        if (empty($find['ok'])) {
            return ['ok' => false, 'message' => (string) ($find['message'] ?? 'FindItem fehlgeschlagen')];
        }

        $ids = self::ewsParseItemIds((string) $find['body']);
        $imported = 0;
        foreach (array_slice($ids, 0, 50) as $item) {
            $idAttr = htmlspecialchars($item['id'], ENT_QUOTES, 'UTF-8');
            $ckXml = $item['changeKey'] !== ''
                ? ' ChangeKey="' . htmlspecialchars($item['changeKey'], ENT_QUOTES, 'UTF-8') . '"'
                : '';
            $getXml = self::ewsGetItemXml($idAttr, $ckXml, true);
            $got = self::ewsRequest($getXml, $user, $pass, 'GetItem');
            if (empty($got['ok'])) {
                $got = self::ewsRequest(self::ewsGetItemXml($idAttr, $ckXml, false), $user, $pass, 'GetItem');
            }
            $parsed = null;
            $attMetas = [];
            if (!empty($got['ok'])) {
                $bodyXml = (string) $got['body'];
                $parsed = self::ewsParseMessage($bodyXml);
                $attMetas = self::ewsParseFileAttachmentMetas($bodyXml);
                $hasAtt = (bool) preg_match('/<(?:[\w.]+:)?HasAttachments>\s*true\s*<\/(?:[\w.]+:)?HasAttachments>/i', $bodyXml);
                if ($attMetas === [] && $hasAtt) {
                    $gotAll = self::ewsRequest(self::ewsGetItemXml($idAttr, $ckXml, false, true), $user, $pass, 'GetItem');
                    if (!empty($gotAll['ok'])) {
                        $attMetas = self::ewsParseFileAttachmentMetas((string) $gotAll['body']);
                    }
                }
            }
            if ($parsed === null) {
                $parsed = [
                    'subject' => '(Ohne Betreff)',
                    'from_email' => '',
                    'from_name' => '',
                    'to_emails' => '',
                    'body_text' => '',
                    'body_html' => '',
                    'is_read' => false,
                    'sent_at' => date('Y-m-d H:i:s'),
                ];
            }

            $uid = self::formatEwsUid($item['id']);
            $up = self::upsertSyncedMessage($uid, $localFolder, [
                'user_id' => $userId,
                'direction' => self::folderDirection($localFolder),
                'from_email' => $parsed['from_email'],
                'from_name' => $parsed['from_name'] !== '' ? $parsed['from_name'] : null,
                'to_emails' => $parsed['to_emails'],
                'subject' => mb_substr($parsed['subject'], 0, 500),
                'body_text' => $parsed['body_text'],
                'body_html' => $parsed['body_html'],
                'is_read' => $parsed['is_read'] ? 1 : 0,
                'sent_at' => $parsed['sent_at'],
            ]);
            if (!empty($up['is_new'])) {
                $imported++;
            }
            if (!empty($up['id']) && $attMetas !== []) {
                self::ewsUpsertRemoteAttachmentMetas((int) $up['id'], $attMetas);
            }
        }

        return ['ok' => true, 'imported' => $imported, 'found' => count($ids)];
    }

    private static function formatEwsUid(string $id, string $changeKey = ''): string
    {
        return $changeKey !== '' ? ('ews:' . $id . '::' . $changeKey) : ('ews:' . $id);
    }

    /**
     * @return array{id:string,changeKey:string}|null
     */
    private static function parseEwsUid(string $uid): ?array
    {
        if (strpos($uid, 'ews:') !== 0) {
            return null;
        }
        $rest = substr($uid, 4);
        if ($rest === '') {
            return null;
        }
        $parts = explode('::', $rest, 2);
        return [
            'id' => $parts[0],
            'changeKey' => $parts[1] ?? '',
        ];
    }

    /**
     * @param list<string> $toList
     * @param list<array{name:string,data:string,mime:string}> $attachments
     * @return array{ok:bool,message?:string,message_uid?:string}
     */
    private static function ewsSendMessage(
        array $toList,
        array $payload,
        string $subject,
        string $body,
        array $attachments,
        string $existingUid = ''
    ): array {
        $creds = self::ewsCredentials();
        if (isset($creds['ok']) && $creds['ok'] === false) {
            return ['ok' => false, 'message' => (string) ($creds['message'] ?? 'EWS-Zugangsdaten fehlen.')];
        }

        // Vorhandenen Exchange-Entwurf entfernen, dann neu senden
        $parsedExisting = self::parseEwsUid($existingUid);
        if ($parsedExisting) {
            self::ewsDeleteOrTrashMessage($existingUid, true);
        }

        $xml = self::ewsBuildCreateMessageXml(
            'SendAndSaveCopy',
            'sentitems',
            $toList,
            $payload,
            $subject,
            $body,
            $attachments
        );
        $res = self::ewsRequest($xml, (string) $creds['user'], (string) $creds['pass'], 'CreateItem', $attachments !== [] ? 90 : 25);
        if (empty($res['ok'])) {
            return ['ok' => false, 'message' => (string) ($res['message'] ?? 'CreateItem/Send fehlgeschlagen')];
        }
        $ids = self::ewsParseItemIds((string) $res['body']);
        $uid = $ids !== [] ? self::formatEwsUid($ids[0]['id']) : '';
        return ['ok' => true, 'message_uid' => $uid];
    }

    /**
     * @param list<array{name:string,data:string,mime:string}> $attachments
     * @return array{ok:bool,message?:string,message_uid?:string}
     */
    private static function ewsSaveDraftMessage(array $payload, array $attachments, string $existingUid = ''): array
    {
        $creds = self::ewsCredentials();
        if (isset($creds['ok']) && $creds['ok'] === false) {
            return ['ok' => false, 'message' => (string) ($creds['message'] ?? 'EWS-Zugangsdaten fehlen.')];
        }

        $toList = self::parseEmailList((string) ($payload['to'] ?? ''));
        $subject = trim((string) ($payload['subject'] ?? ''));
        $body = (string) ($payload['body'] ?? '');

        $parsedExisting = self::parseEwsUid($existingUid);
        if ($parsedExisting) {
            self::ewsDeleteOrTrashMessage($existingUid, true);
        }

        $xml = self::ewsBuildCreateMessageXml(
            'SaveOnly',
            'drafts',
            $toList,
            $payload,
            $subject !== '' ? $subject : '(Ohne Betreff)',
            $body,
            $attachments
        );
        $res = self::ewsRequest($xml, (string) $creds['user'], (string) $creds['pass'], 'CreateItem', $attachments !== [] ? 90 : 25);
        if (empty($res['ok'])) {
            return ['ok' => false, 'message' => (string) ($res['message'] ?? 'Entwurf auf Exchange fehlgeschlagen')];
        }
        $ids = self::ewsParseItemIds((string) $res['body']);
        if ($ids === []) {
            return ['ok' => false, 'message' => 'Exchange-Entwurf ohne ItemId.'];
        }
        return [
            'ok' => true,
            'message_uid' => self::formatEwsUid($ids[0]['id']),
        ];
    }

    /**
     * @return array{ok:bool,message?:string}
     */
    private static function ewsDeleteOrTrashMessage(string $messageUid, bool $hardDelete = false): array
    {
        $parsed = self::parseEwsUid($messageUid);
        if (!$parsed) {
            return ['ok' => false, 'message' => 'Keine Exchange-ID für diese Nachricht.'];
        }
        $creds = self::ewsCredentials();
        if (isset($creds['ok']) && $creds['ok'] === false) {
            return ['ok' => false, 'message' => (string) ($creds['message'] ?? 'EWS-Zugangsdaten fehlen.')];
        }

        $idAttr = htmlspecialchars($parsed['id'], ENT_QUOTES, 'UTF-8');
        $ckXml = $parsed['changeKey'] !== ''
            ? ' ChangeKey="' . htmlspecialchars($parsed['changeKey'], ENT_QUOTES, 'UTF-8') . '"'
            : '';
        $deleteType = $hardDelete ? 'HardDelete' : 'MoveToDeletedItems';

        $xml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"
 xmlns:t="http://schemas.microsoft.com/exchange/services/2006/types"
 xmlns:m="http://schemas.microsoft.com/exchange/services/2006/messages">
  <soap:Header>
    <t:RequestServerVersion Version="Exchange2013"/>
  </soap:Header>
  <soap:Body>
    <m:DeleteItem DeleteType="{$deleteType}" AffectedTaskOccurrences="AllOccurrences">
      <m:ItemIds>
        <t:ItemId Id="{$idAttr}"{$ckXml}/>
      </m:ItemIds>
    </m:DeleteItem>
  </soap:Body>
</soap:Envelope>
XML;

        $res = self::ewsRequest($xml, (string) $creds['user'], (string) $creds['pass'], 'DeleteItem');
        if (empty($res['ok'])) {
            return ['ok' => false, 'message' => (string) ($res['message'] ?? 'DeleteItem fehlgeschlagen')];
        }
        return ['ok' => true];
    }

    /**
     * @param list<string> $toList
     * @param list<array{name:string,data:string,mime:string}> $attachments
     */
    private static function ewsBuildCreateMessageXml(
        string $disposition,
        string $folderId,
        array $toList,
        array $payload,
        string $subject,
        string $body,
        array $attachments
    ): string {
        $disposition = $disposition === 'SendAndSaveCopy' ? 'SendAndSaveCopy' : 'SaveOnly';
        $folderXml = self::ewsFolderIdXml($folderId);
        $subjectXml = htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');

        if (self::looksLikeHtml($body)) {
            $bodyType = 'HTML';
            $bodyInner = '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $body) . ']]>';
        } else {
            $bodyType = 'Text';
            $bodyInner = htmlspecialchars($body, ENT_QUOTES, 'UTF-8');
        }

        $recipientsXml = '';
        if ($toList !== []) {
            $toXml = '';
            foreach ($toList as $to) {
                $toXml .= '<t:Mailbox><t:EmailAddress>' . htmlspecialchars($to, ENT_QUOTES, 'UTF-8') . '</t:EmailAddress></t:Mailbox>';
            }
            $recipientsXml .= '<t:ToRecipients>' . $toXml . '</t:ToRecipients>';
        }
        $ccList = self::parseEmailList((string) ($payload['cc'] ?? ''));
        if ($ccList !== []) {
            $ccXml = '';
            foreach ($ccList as $cc) {
                $ccXml .= '<t:Mailbox><t:EmailAddress>' . htmlspecialchars($cc, ENT_QUOTES, 'UTF-8') . '</t:EmailAddress></t:Mailbox>';
            }
            $recipientsXml .= '<t:CcRecipients>' . $ccXml . '</t:CcRecipients>';
        }
        $bccList = self::parseEmailList((string) ($payload['bcc'] ?? ''));
        if ($bccList !== []) {
            $bccXml = '';
            foreach ($bccList as $bcc) {
                $bccXml .= '<t:Mailbox><t:EmailAddress>' . htmlspecialchars($bcc, ENT_QUOTES, 'UTF-8') . '</t:EmailAddress></t:Mailbox>';
            }
            $recipientsXml .= '<t:BccRecipients>' . $bccXml . '</t:BccRecipients>';
        }

        $attXml = '';
        foreach (array_slice($attachments, 0, self::MAX_ATTACHMENTS) as $att) {
            $name = htmlspecialchars((string) ($att['name'] ?? 'anhang.bin'), ENT_QUOTES, 'UTF-8');
            $content = base64_encode((string) ($att['data'] ?? ''));
            $attXml .= '<t:FileAttachment><t:Name>' . $name . '</t:Name><t:Content>' . $content . '</t:Content></t:FileAttachment>';
        }
        if ($attXml !== '') {
            $attXml = '<t:Attachments>' . $attXml . '</t:Attachments>';
        }

        return <<<XML
<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"
 xmlns:t="http://schemas.microsoft.com/exchange/services/2006/types"
 xmlns:m="http://schemas.microsoft.com/exchange/services/2006/messages">
  <soap:Header>
    <t:RequestServerVersion Version="Exchange2013"/>
  </soap:Header>
  <soap:Body>
    <m:CreateItem MessageDisposition="{$disposition}">
      <m:SavedItemFolderId>
        {$folderXml}
      </m:SavedItemFolderId>
      <m:Items>
        <t:Message>
          <t:Subject>{$subjectXml}</t:Subject>
          <t:Body BodyType="{$bodyType}">{$bodyInner}</t:Body>
          {$recipientsXml}
          {$attXml}
        </t:Message>
      </m:Items>
    </m:CreateItem>
  </soap:Body>
</soap:Envelope>
XML;
    }

    /**
     * @return list<array{id:string,changeKey:string}>
     */
    private static function ewsParseItemIds(string $body): array
    {
        $ids = [];
        if (!preg_match_all('/<([^:\s>]+:)?ItemId\b([^>]*)>/i', $body, $tags, PREG_SET_ORDER)) {
            return [];
        }
        foreach ($tags as $row) {
            $tag = $row[0];
            $id = '';
            $ck = '';
            if (preg_match('/\bId\s*=\s*"([^"]+)"/', $tag, $m1)
                || preg_match("/\bId\s*=\s*'([^']+)'/", $tag, $m1)
            ) {
                $id = html_entity_decode($m1[1], ENT_QUOTES, 'UTF-8');
            }
            if (preg_match('/\bChangeKey\s*=\s*"([^"]+)"/', $tag, $m2)
                || preg_match("/\bChangeKey\s*=\s*'([^']+)'/", $tag, $m2)
            ) {
                $ck = html_entity_decode($m2[1], ENT_QUOTES, 'UTF-8');
            }
            if ($id !== '') {
                $ids[] = ['id' => $id, 'changeKey' => $ck];
            }
        }
        return $ids;
    }

    /**
     * @return array{subject:string,from_email:string,from_name:string,to_emails:string,body_text:string,body_html:string,is_read:bool,sent_at:string}|null
     */
    private static function ewsParseMessage(string $bodyXml): ?array
    {
        $subject = self::ewsXmlText($bodyXml, 'Subject');
        $fromEmail = '';
        $fromName = '';
        if (preg_match('/<(?:[\w.]+:)?From\b.*?<(?:[\w.]+:)?EmailAddress[^>]*>([^<]+)<\/(?:[\w.]+:)?EmailAddress>/s', $bodyXml, $fm)) {
            $fromEmail = strtolower(trim($fm[1]));
        }
        if (preg_match('/<(?:[\w.]+:)?From\b.*?<(?:[\w.]+:)?Name[^>]*>([^<]*)<\/(?:[\w.]+:)?Name>/s', $bodyXml, $fn)) {
            $fromName = trim(html_entity_decode($fn[1], ENT_QUOTES, 'UTF-8'));
        }
        $toEmails = [];
        if (preg_match_all('/<(?:[\w.]+:)?ToRecipients\b.*?<(?:[\w.]+:)?EmailAddress[^>]*>([^<]+)<\/(?:[\w.]+:)?EmailAddress>/s', $bodyXml, $tos)) {
            foreach ($tos[1] as $addr) {
                $toEmails[] = trim($addr);
            }
        }

        $bodyContent = '';
        $bodyType = 'Text';
        if (preg_match('/<(?:[\w.]+:)?Body\b[^>]*BodyType="(HTML|Text)"[^>]*>(.*?)<\/(?:[\w.]+:)?Body>/s', $bodyXml, $bm)) {
            $bodyType = $bm[1];
            $bodyContent = html_entity_decode($bm[2], ENT_QUOTES, 'UTF-8');
        }

        if (strcasecmp($bodyType, 'HTML') === 0) {
            $bodyHtml = $bodyContent;
            $bodyText = trim(html_entity_decode(strip_tags($bodyContent), ENT_QUOTES, 'UTF-8'));
        } else {
            $bodyText = $bodyContent;
            $bodyHtml = nl2br(htmlspecialchars($bodyText, ENT_QUOTES, 'UTF-8'));
        }

        $received = self::ewsXmlText($bodyXml, 'DateTimeReceived');
        if ($received === '') {
            $received = self::ewsXmlText($bodyXml, 'DateTimeSent');
        }
        $sentAt = $received !== '' ? date('Y-m-d H:i:s', strtotime($received)) : date('Y-m-d H:i:s');
        $isRead = (bool) preg_match('/<(?:t:)?IsRead>true<\/(?:t:)?IsRead>/i', $bodyXml);

        return [
            'subject' => $subject,
            'from_email' => $fromEmail,
            'from_name' => $fromName,
            'to_emails' => implode(', ', array_filter($toEmails)),
            'body_text' => $bodyText,
            'body_html' => $bodyHtml,
            'is_read' => $isRead,
            'sent_at' => $sentAt,
        ];
    }

    private static function ewsXmlText(string $xml, string $localName): string
    {
        $name = preg_quote($localName, '/');
        if (preg_match('/<(?:[\w.]+:)?' . $name . '\b[^>]*>([^<]*)<\/(?:[\w.]+:)?' . $name . '>/', $xml, $m)) {
            return trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
        }
        return '';
    }

    private static function ewsGetItemXml(string $idAttr, string $ckXml, bool $includeAttachments, bool $allProperties = false): string
    {
        $shape = $allProperties ? 'AllProperties' : 'Default';
        $extra = '';
        if ($includeAttachments) {
            $extra = <<<XML
        <t:AdditionalProperties>
          <t:FieldURI FieldURI="item:Attachments"/>
          <t:FieldURI FieldURI="item:HasAttachments"/>
        </t:AdditionalProperties>
XML;
        }
        return <<<XML
<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"
 xmlns:t="http://schemas.microsoft.com/exchange/services/2006/types"
 xmlns:m="http://schemas.microsoft.com/exchange/services/2006/messages">
  <soap:Header>
    <t:RequestServerVersion Version="Exchange2013"/>
  </soap:Header>
  <soap:Body>
    <m:GetItem>
      <m:ItemShape>
        <t:BaseShape>{$shape}</t:BaseShape>
        <t:BodyType>Best</t:BodyType>
{$extra}
      </m:ItemShape>
      <m:ItemIds>
        <t:ItemId Id="{$idAttr}"{$ckXml}/>
      </m:ItemIds>
    </m:GetItem>
  </soap:Body>
</soap:Envelope>
XML;
    }

    /**
     * Nur Metadaten – Dateiinhalt wird nicht heruntergeladen.
     *
     * @return list<array{id:string,name:string,mime:string,size:int}>
     */
    private static function ewsParseFileAttachmentMetas(string $bodyXml): array
    {
        $out = [];
        if (!preg_match_all('/<(?:[\w.]+:)?FileAttachment\b[^>]*>(.*?)<\/(?:[\w.]+:)?FileAttachment>/s', $bodyXml, $blocks)) {
            return [];
        }
        foreach ($blocks[1] as $inner) {
            if (preg_match('/<(?:[\w.]+:)?IsInline>\s*true\s*<\/(?:[\w.]+:)?IsInline>/i', $inner)) {
                continue;
            }
            $id = '';
            if (preg_match('/<(?:[\w.]+:)?AttachmentId\b([^>]*)>/i', $inner, $tag)) {
                if (preg_match('/\bId\s*=\s*"([^"]+)"/', $tag[1], $m)
                    || preg_match("/\bId\s*=\s*'([^']+)'/", $tag[1], $m)
                ) {
                    $id = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
                }
            }
            if ($id === '') {
                continue;
            }
            $name = self::ewsXmlText($inner, 'Name');
            if ($name === '') {
                $name = 'Anhang.bin';
            }
            $mime = self::ewsXmlText($inner, 'ContentType');
            if ($mime === '') {
                $mime = 'application/octet-stream';
            }
            $out[] = [
                'id' => $id,
                'name' => $name,
                'mime' => substr($mime, 0, 120),
                'size' => (int) self::ewsXmlText($inner, 'Size'),
            ];
            if (count($out) >= self::MAX_ATTACHMENTS) {
                break;
            }
        }
        return $out;
    }

    /**
     * Anhänge als Verweis speichern (kein Dateiinhalt auf dem Webspace).
     *
     * @param list<array{id:string,name:string,mime:string,size:int}> $metas
     */
    private static function ewsUpsertRemoteAttachmentMetas(int $messageId, array $metas): void
    {
        if ($messageId <= 0 || $metas === []) {
            return;
        }
        $hasRemoteCol = db()->columnExists('erp_mail_attachments', 'remote_ref');
        $existing = db()->fetchAll(
            'SELECT id, filename, storage_path' . ($hasRemoteCol ? ', remote_ref' : '') . ' FROM erp_mail_attachments WHERE message_id = ?',
            [$messageId]
        );
        $byRef = [];
        $byName = [];
        foreach ($existing as $row) {
            $ref = (string) ($row['remote_ref'] ?? '');
            if ($ref !== '') {
                $byRef[$ref] = true;
            }
            $byName[mb_strtolower((string) $row['filename'])] = true;
        }
        foreach ($metas as $meta) {
            $ref = 'ews:' . $meta['id'];
            if (isset($byRef[$ref])) {
                continue;
            }
            $safe = self::sanitizeAttachmentFilename($meta['name']);
            $key = mb_strtolower($safe);
            if (isset($byName[$key])) {
                continue;
            }
            $row = [
                'message_id' => $messageId,
                'filename' => $safe,
                'mime_type' => $meta['mime'] !== '' ? $meta['mime'] : 'application/octet-stream',
                'file_size' => max(0, (int) $meta['size']),
                'storage_path' => 'remote:ews',
            ];
            if ($hasRemoteCol) {
                $row['remote_ref'] = $ref;
            }
            db()->insert('erp_mail_attachments', $row);
            $byRef[$ref] = true;
            $byName[$key] = true;
        }
    }

    /** @param array<string,mixed> $row */
    private static function isRemoteAttachment(array $row): bool
    {
        $ref = (string) ($row['remote_ref'] ?? '');
        if ($ref !== '' && strpos($ref, 'ews:') === 0) {
            return true;
        }
        $path = (string) ($row['storage_path'] ?? '');
        return $path === 'remote:ews' || strpos($path, 'remote:') === 0;
    }

    /**
     * Dateiinhalt eines EWS-Anhangs bei Bedarf laden (nicht dauerhaft speichern).
     *
     * @return array{ok:bool,data?:string,message?:string}
     */
    private static function ewsFetchAttachmentBytes(string $attachmentId, string $user, string $pass): array
    {
        $idAttr = htmlspecialchars($attachmentId, ENT_QUOTES, 'UTF-8');
        $xml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"
 xmlns:t="http://schemas.microsoft.com/exchange/services/2006/types"
 xmlns:m="http://schemas.microsoft.com/exchange/services/2006/messages">
  <soap:Header>
    <t:RequestServerVersion Version="Exchange2013"/>
  </soap:Header>
  <soap:Body>
    <m:GetAttachment>
      <m:AttachmentIds>
        <t:AttachmentId Id="{$idAttr}"/>
      </m:AttachmentIds>
    </m:GetAttachment>
  </soap:Body>
</soap:Envelope>
XML;
        $got = self::ewsRequest($xml, $user, $pass, 'GetAttachment', 60);
        if (empty($got['ok'])) {
            return ['ok' => false, 'message' => (string) ($got['message'] ?? 'Anhang konnte nicht geladen werden.')];
        }
        $body = (string) ($got['body'] ?? '');
        if (!preg_match('/<(?:[\w.]+:)?Content(?:\s[^>]*)?>([^<]+)<\/(?:[\w.]+:)?Content>/s', $body, $m)) {
            return ['ok' => false, 'message' => 'Anhang ohne Dateiinhalt (Exchange).'];
        }
        $bin = base64_decode(preg_replace('/\s+/', '', $m[1]) ?? '', true);
        if ($bin === false || $bin === '') {
            return ['ok' => false, 'message' => 'Anhang konnte nicht dekodiert werden.'];
        }
        if (strlen($bin) > self::MAX_ATTACHMENT_BYTES) {
            return ['ok' => false, 'message' => 'Anhang ist zu groß (max. ' . self::formatBytes(self::MAX_ATTACHMENT_BYTES) . ').'];
        }
        return ['ok' => true, 'data' => $bin];
    }

    /** Frische AttachmentId anhand Dateiname, falls die gespeicherte ID veraltet ist. */
    private static function ewsRefreshRemoteAttachmentId(int $messageId, string $filename): ?string
    {
        $msg = db()->fetchOne('SELECT message_uid FROM erp_mail_messages WHERE id = ?', [$messageId]);
        if (!$msg) {
            return null;
        }
        $parsed = self::parseEwsUid((string) ($msg['message_uid'] ?? ''));
        if ($parsed === null) {
            return null;
        }
        $creds = self::ewsCredentials();
        if (isset($creds['ok']) && $creds['ok'] === false) {
            return null;
        }
        $idAttr = htmlspecialchars($parsed['id'], ENT_QUOTES, 'UTF-8');
        $ckXml = $parsed['changeKey'] !== ''
            ? ' ChangeKey="' . htmlspecialchars($parsed['changeKey'], ENT_QUOTES, 'UTF-8') . '"'
            : '';
        $got = self::ewsRequest(self::ewsGetItemXml($idAttr, $ckXml, true), (string) $creds['user'], (string) $creds['pass'], 'GetItem');
        if (empty($got['ok'])) {
            return null;
        }
        $want = mb_strtolower(self::sanitizeAttachmentFilename($filename));
        foreach (self::ewsParseFileAttachmentMetas((string) $got['body']) as $meta) {
            if (mb_strtolower(self::sanitizeAttachmentFilename($meta['name'])) === $want) {
                return $meta['id'];
            }
        }
        return null;
    }

    /**
     * @return array{ok:bool,message?:string,body?:string,http_code?:int}
     */
    private static function ewsRequest(string $soapXml, string $user, string $pass, string $soapAction = 'FindItem', int $timeout = 25): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'message' => 'cURL fehlt (für EWS/HTTPS erforderlich).'];
        }

        $url = self::ewsEndpointUrl();
        $authModes = self::$ewsAuthMode !== null
            ? [self::$ewsAuthMode]
            : [CURLAUTH_NTLM, CURLAUTH_BASIC, CURLAUTH_ANY];
        $lastErr = '';
        $lastCode = 0;
        $lastBody = '';
        $actionHeader = 'http://schemas.microsoft.com/exchange/services/2006/messages/' . $soapAction;

        foreach ($authModes as $authMode) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $soapXml,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => max(8, $timeout),
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_USERPWD => $user . ':' . $pass,
                CURLOPT_HTTPAUTH => $authMode,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: text/xml; charset=utf-8',
                    'SOAPAction: "' . $actionHeader . '"',
                ],
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $raw = curl_exec($ch);
            $err = curl_error($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            unset($ch);

            $lastCode = $code;
            $lastBody = is_string($raw) ? $raw : '';
            if ($raw === false || $err !== '') {
                $lastErr = $err !== '' ? $err : 'keine Antwort';
                continue;
            }
            if ($code === 401 || $code === 403) {
                $lastErr = 'Anmeldung abgelehnt (HTTP ' . $code . '). E-Mail/Passwort prüfen (OWA: https://exchange.world4you.com).';
                continue;
            }
            if ($code < 200 || $code >= 300) {
                $lastErr = 'HTTP ' . $code;
                continue;
            }

            $soapErr = self::ewsSoapErrorMessage($lastBody);
            if ($soapErr !== '') {
                $lastErr = $soapErr;
                if (stripos($soapErr, 'access') !== false
                    || stripos($soapErr, 'denied') !== false
                    || stripos($soapErr, 'auth') !== false
                    || stripos($soapErr, 'unauthorized') !== false
                ) {
                    continue;
                }
                return ['ok' => false, 'message' => $lastErr, 'http_code' => $code, 'body' => $lastBody];
            }

            self::$ewsAuthMode = $authMode;
            return ['ok' => true, 'body' => $lastBody, 'http_code' => $code];
        }

        return [
            'ok' => false,
            'message' => $lastErr !== '' ? $lastErr : ('EWS fehlgeschlagen (HTTP ' . $lastCode . ')'),
            'http_code' => $lastCode,
            'body' => $lastBody,
        ];
    }

    /**
     * @return array{ok:bool,message:string,imported?:int,folders?:array<string,int>}
     */
    private static function syncFoldersViaImap(?int $userId): array
    {
        $opened = self::openImapConnection();
        if (empty($opened['ok'])) {
            return ['ok' => false, 'message' => (string) ($opened['message'] ?? 'IMAP-Verbindung fehlgeschlagen.')];
        }
        /** @var mixed $imap */
        $imap = $opened['connection'];

        $host = trim((string) Settings::get('mail_imap_host', ''));
        $port = max(1, (int) Settings::get('mail_imap_port', '993'));
        $enc = strtolower(trim((string) Settings::get('mail_imap_encryption', 'ssl')));
        $ref = '{' . $host . ':' . $port . '/imap'
            . ($enc === 'ssl' ? '/ssl/novalidate-cert' : ($enc === 'tls' ? '/tls/novalidate-cert' : '/notls'))
            . '}';

        $folderNames = self::resolveImapFolderNames($imap, $ref);
        $totals = ['inbox' => 0, 'sent' => 0, 'drafts' => 0, 'trash' => 0];
        $errors = [];

        foreach ($folderNames as $local => $remote) {
            if ($remote === '') {
                $errors[] = $local . ': Ordner nicht gefunden';
                continue;
            }
            if (!@imap_reopen($imap, $ref . $remote)) {
                $errors[] = $local . ': ' . (string) (imap_last_error() ?: 'öffnen fehlgeschlagen');
                continue;
            }
            $imported = 0;
            $uids = imap_search($imap, 'ALL') ?: [];
            rsort($uids);
            foreach (array_slice($uids, 0, 50) as $num) {
                $header = imap_headerinfo($imap, (int) $num);
                if (!$header) {
                    continue;
                }
                $imapUid = (string) imap_uid($imap, (int) $num);
                $uid = 'imap:' . $local . ':' . $imapUid;
                $fromEmail = '';
                $fromName = '';
                if (!empty($header->from[0])) {
                    $fromEmail = strtolower(trim((string) ($header->from[0]->mailbox ?? '') . '@' . (string) ($header->from[0]->host ?? '')));
                    $fromName = trim((string) ($header->from[0]->personal ?? ''));
                }
                $toEmails = [];
                if (!empty($header->to)) {
                    foreach ($header->to as $to) {
                        $toEmails[] = trim((string) ($to->mailbox ?? '') . '@' . (string) ($to->host ?? ''));
                    }
                }
                $structure = imap_fetchstructure($imap, (int) $num);
                $bodyText = self::imapFetchBodyText($imap, (int) $num, $structure);
                $subject = isset($header->subject) ? self::decodeMimeStr((string) $header->subject) : '';
                $up = self::upsertSyncedMessage($uid, $local, [
                    'user_id' => $userId,
                    'direction' => self::folderDirection($local),
                    'from_email' => $fromEmail,
                    'from_name' => $fromName !== '' ? $fromName : null,
                    'to_emails' => implode(', ', array_filter($toEmails)),
                    'subject' => mb_substr($subject, 0, 500),
                    'body_text' => $bodyText,
                    'body_html' => nl2br(htmlspecialchars($bodyText, ENT_QUOTES, 'UTF-8')),
                    'is_read' => 0,
                    'sent_at' => isset($header->date) ? date('Y-m-d H:i:s', strtotime((string) $header->date)) : date('Y-m-d H:i:s'),
                ]);
                if (!empty($up['is_new'])) {
                    $imported++;
                }
            }
            $totals[$local] = $imported;
        }

        imap_close($imap);
        $sum = array_sum($totals);
        $parts = [];
        foreach ($totals as $f => $n) {
            $parts[] = self::folderLabelDe($f) . ' +' . $n;
        }
        $msg = 'Sync: ' . implode(', ', $parts) . ' (IMAP).';
        if ($errors !== []) {
            $msg .= ' Hinweise: ' . implode(' · ', $errors);
        }
        return ['ok' => true, 'message' => $msg, 'imported' => $sum, 'folders' => $totals];
    }

    /**
     * @param mixed $imap
     * @return array<string,string>
     */
    private static function resolveImapFolderNames($imap, string $ref): array
    {
        $map = [
            'inbox' => 'INBOX',
            'sent' => '',
            'drafts' => '',
            'trash' => '',
        ];
        $candidates = [
            'sent' => ['Sent', 'Sent Items', 'INBOX.Sent', 'Gesendet', 'Sent Messages'],
            'drafts' => ['Drafts', 'INBOX.Drafts', 'Entwürfe', 'Draft'],
            'trash' => ['Trash', 'Deleted Items', 'INBOX.Trash', 'Papierkorb', 'Deleted'],
        ];
        $list = @imap_list($imap, $ref, '*') ?: [];
        $normalized = [];
        foreach ($list as $box) {
            $name = str_replace($ref, '', $box);
            $normalized[strtolower($name)] = $name;
        }
        foreach ($candidates as $local => $names) {
            foreach ($names as $try) {
                if (isset($normalized[strtolower($try)])) {
                    $map[$local] = $normalized[strtolower($try)];
                    break;
                }
            }
        }
        return $map;
    }

    /**
     * @return array{ok:bool,message:string,imported?:int,folders?:array<string,int>}
     */
    private static function syncFoldersViaGraph(?int $userId): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'message' => 'cURL ist erforderlich für Microsoft Graph / Exchange.'];
        }

        $token = self::exchangeGraphGetToken();
        if (empty($token['ok'])) {
            return ['ok' => false, 'message' => (string) ($token['message'] ?? 'Graph-Token fehlgeschlagen.')];
        }

        $mailbox = trim((string) Settings::get('mail_exchange_mailbox', Settings::get('mail_imap_user', '')));
        if ($mailbox === '' || strpos($mailbox, '@') === false) {
            return ['ok' => false, 'message' => 'Exchange-Mailbox fehlt (vollständige E-Mail / UPN).'];
        }

        $totals = ['inbox' => 0, 'sent' => 0, 'drafts' => 0, 'trash' => 0];
        $errors = [];
        foreach (self::remoteFolderMap() as $local => $remote) {
            $url = 'https://graph.microsoft.com/v1.0/users/' . rawurlencode($mailbox)
                . '/mailFolders/' . rawurlencode($remote) . '/messages'
                . '?$top=50&$orderby=receivedDateTime%20desc'
                . '&$select=id,subject,bodyPreview,body,from,toRecipients,receivedDateTime,isRead';
            $res = self::exchangeGraphRequest('GET', $url, (string) $token['access_token']);
            if (empty($res['ok'])) {
                $errors[] = $local . ': ' . (string) ($res['message'] ?? 'Fehler');
                continue;
            }
            $items = $res['data']['value'] ?? [];
            if (!is_array($items)) {
                $items = [];
            }
            $imported = 0;
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $uid = 'graph:' . (string) ($item['id'] ?? '');
                if ($uid === 'graph:') {
                    continue;
                }
                $fromEmail = strtolower(trim((string) ($item['from']['emailAddress']['address'] ?? '')));
                $fromName = trim((string) ($item['from']['emailAddress']['name'] ?? ''));
                $toEmails = [];
                foreach (($item['toRecipients'] ?? []) as $to) {
                    if (!is_array($to)) {
                        continue;
                    }
                    $addr = trim((string) ($to['emailAddress']['address'] ?? ''));
                    if ($addr !== '') {
                        $toEmails[] = $addr;
                    }
                }
                $bodyContent = (string) ($item['body']['content'] ?? '');
                $bodyType = strtolower((string) ($item['body']['contentType'] ?? 'text'));
                if ($bodyType === 'html') {
                    $bodyHtml = $bodyContent;
                    $bodyText = trim(html_entity_decode(strip_tags($bodyContent), ENT_QUOTES, 'UTF-8'));
                } else {
                    $bodyText = $bodyContent !== '' ? $bodyContent : (string) ($item['bodyPreview'] ?? '');
                    $bodyHtml = nl2br(htmlspecialchars($bodyText, ENT_QUOTES, 'UTF-8'));
                }
                $received = (string) ($item['receivedDateTime'] ?? '');
                $sentAt = $received !== '' ? date('Y-m-d H:i:s', strtotime($received)) : date('Y-m-d H:i:s');
                $up = self::upsertSyncedMessage($uid, $local, [
                    'user_id' => $userId,
                    'direction' => self::folderDirection($local),
                    'from_email' => $fromEmail,
                    'from_name' => $fromName !== '' ? $fromName : null,
                    'to_emails' => implode(', ', array_filter($toEmails)),
                    'subject' => mb_substr((string) ($item['subject'] ?? ''), 0, 500),
                    'body_text' => $bodyText,
                    'body_html' => $bodyHtml,
                    'is_read' => !empty($item['isRead']) ? 1 : 0,
                    'sent_at' => $sentAt,
                ]);
                if (!empty($up['is_new'])) {
                    $imported++;
                }
            }
            $totals[$local] = $imported;
        }

        $sum = array_sum($totals);
        $parts = [];
        foreach ($totals as $f => $n) {
            $parts[] = self::folderLabelDe($f) . ' +' . $n;
        }
        $msg = 'Sync: ' . implode(', ', $parts) . ' (Graph).';
        if ($errors !== []) {
            $msg .= ' Hinweise: ' . implode(' · ', $errors);
        }
        return ['ok' => true, 'message' => $msg, 'imported' => $sum, 'folders' => $totals];
    }

    /**
     * @return array{ok:bool,message?:string,access_token?:string}
     */
    private static function exchangeGraphGetToken(): array
    {
        $tenant = trim((string) Settings::get('mail_exchange_tenant_id', ''));
        $clientId = trim((string) Settings::get('mail_exchange_client_id', ''));
        $secret = (string) Settings::get('mail_exchange_client_secret', '');
        if ($tenant === '' || $clientId === '' || trim($secret) === '') {
            return [
                'ok' => false,
                'message' => 'Exchange Graph: Tenant-ID, Client-ID und Client-Secret erforderlich (Azure App-Registrierung).',
            ];
        }

        $url = 'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/token';
        $post = http_build_query([
            'client_id' => $clientId,
            'client_secret' => $secret,
            'scope' => 'https://graph.microsoft.com/.default',
            'grant_type' => 'client_credentials',
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $post,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        if ($raw === false || $err !== '') {
            return ['ok' => false, 'message' => 'Graph-Token-Anfrage fehlgeschlagen: ' . ($err !== '' ? $err : 'keine Antwort')];
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data) || empty($data['access_token'])) {
            $msg = is_array($data) ? (string) ($data['error_description'] ?? $data['error'] ?? '') : '';
            return [
                'ok' => false,
                'message' => 'Graph-Token ungültig (HTTP ' . $code . ')' . ($msg !== '' ? ': ' . $msg : '')
                    . '. App-Berechtigung Mail.Read (Application) + Admin-Zustimmung prüfen.',
            ];
        }
        return ['ok' => true, 'access_token' => (string) $data['access_token']];
    }

    /**
     * @return array{ok:bool,message?:string,data?:array}
     */
    private static function exchangeGraphRequest(string $method, string $url, string $accessToken): array
    {
        $ch = curl_init($url);
        $headers = [
            'Authorization: Bearer ' . $accessToken,
            'Accept: application/json',
        ];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
        ];
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        if ($raw === false || $err !== '') {
            return ['ok' => false, 'message' => $err !== '' ? $err : 'keine Antwort'];
        }
        $data = json_decode((string) $raw, true);
        if ($code < 200 || $code >= 300) {
            $msg = is_array($data) ? (string) ($data['error']['message'] ?? $data['error']['code'] ?? '') : '';
            return ['ok' => false, 'message' => 'HTTP ' . $code . ($msg !== '' ? ': ' . $msg : '')];
        }
        return ['ok' => true, 'data' => is_array($data) ? $data : []];
    }

    /**
     * Anhang für Download auflösen. Remote-Anhänge (Exchange) werden nur bei Bedarf
     * geladen und nicht auf dem Webspace gespeichert.
     *
     * @return array{ok:bool,message?:string,filename?:string,mime?:string,data?:string,path?:string}
     */
    public static function resolveAttachmentForDownload(int $attachmentId): array
    {
        self::ensureTables();
        $row = db()->fetchOne(
            'SELECT a.*, m.user_id, m.id AS mail_message_id
             FROM erp_mail_attachments a
             JOIN erp_mail_messages m ON m.id = a.message_id
             WHERE a.id = ?',
            [$attachmentId]
        );
        if (!$row) {
            return ['ok' => false, 'message' => 'Anhang nicht gefunden.'];
        }
        $filename = (string) ($row['filename'] ?? 'Anhang.bin');
        $mime = (string) ($row['mime_type'] ?? '') ?: 'application/octet-stream';
        $path = (string) ($row['storage_path'] ?? '');
        if ($path !== '' && is_file($path)) {
            return ['ok' => true, 'filename' => $filename, 'mime' => $mime, 'path' => $path];
        }
        if (!self::isRemoteAttachment($row)) {
            return ['ok' => false, 'message' => 'Datei nicht auf dem Server.'];
        }

        $creds = self::ewsCredentials();
        if (isset($creds['ok']) && $creds['ok'] === false) {
            return ['ok' => false, 'message' => (string) ($creds['message'] ?? 'Exchange-Zugangsdaten fehlen.')];
        }
        $user = (string) $creds['user'];
        $pass = (string) $creds['pass'];

        $ref = (string) ($row['remote_ref'] ?? '');
        $attId = strpos($ref, 'ews:') === 0 ? substr($ref, 4) : '';
        if ($attId === '') {
            $attId = (string) (self::ewsRefreshRemoteAttachmentId((int) $row['message_id'], $filename) ?? '');
        }
        if ($attId === '') {
            return ['ok' => false, 'message' => 'Anhang-Verweis ungültig. Bitte erneut mit Outlook synchronisieren.'];
        }

        $fetched = self::ewsFetchAttachmentBytes($attId, $user, $pass);
        if (empty($fetched['ok'])) {
            $fresh = self::ewsRefreshRemoteAttachmentId((int) $row['message_id'], $filename);
            if ($fresh !== null && $fresh !== $attId) {
                $attId = $fresh;
                $fetched = self::ewsFetchAttachmentBytes($attId, $user, $pass);
                if (!empty($fetched['ok']) && db()->columnExists('erp_mail_attachments', 'remote_ref')) {
                    db()->update('erp_mail_attachments', ['remote_ref' => 'ews:' . $attId], 'id = ?', [$attachmentId]);
                }
            }
        }
        if (empty($fetched['ok'])) {
            return ['ok' => false, 'message' => (string) ($fetched['message'] ?? 'Anhang konnte nicht aus Outlook geladen werden.')];
        }
        return [
            'ok' => true,
            'filename' => $filename,
            'mime' => $mime,
            'data' => (string) $fetched['data'],
        ];
    }

    public static function attachmentPath(int $attachmentId): ?array
    {
        $resolved = self::resolveAttachmentForDownload($attachmentId);
        if (empty($resolved['ok']) || empty($resolved['path'])) {
            return null;
        }
        return [
            'filename' => $resolved['filename'] ?? 'Anhang.bin',
            'mime_type' => $resolved['mime'] ?? 'application/octet-stream',
            'storage_path' => $resolved['path'],
        ];
    }

    private static function normalizeFolder(string $folder): string
    {
        $folder = strtolower(trim($folder));
        return in_array($folder, self::FOLDERS, true) ? $folder : 'inbox';
    }

    /** @param array<string,mixed> $payload */
    private static function normalizePayload(array $payload, string $folder, string $direction, ?int $userId): array
    {
        return [
            'user_id' => $userId ?: null,
            'folder' => $folder,
            'direction' => $direction,
            'from_email' => trim((string) ($payload['from_email'] ?? Settings::get('shop_smtp_from_email', ''))),
            'from_name' => trim((string) ($payload['from_name'] ?? Settings::get('shop_smtp_from_name', ''))) ?: null,
            'to_emails' => trim((string) ($payload['to'] ?? '')),
            'cc_emails' => trim((string) ($payload['cc'] ?? '')) ?: null,
            'bcc_emails' => trim((string) ($payload['bcc'] ?? '')) ?: null,
            'subject' => mb_substr(trim((string) ($payload['subject'] ?? '')), 0, 500),
            'body_text' => self::bodyTextWithUserSignature((string) ($payload['body'] ?? ''), $userId, $folder === 'sent'),
            'body_html' => self::bodyToHtml((string) ($payload['body'] ?? ''), $userId, $folder === 'sent'),
            'customer_id' => !empty($payload['customer_id']) ? (int) $payload['customer_id'] : null,
            'document_type' => !empty($payload['document_type']) ? (string) $payload['document_type'] : null,
            'document_id' => !empty($payload['document_id']) ? (int) $payload['document_id'] : null,
            'document_number' => !empty($payload['document_number']) ? (string) $payload['document_number'] : null,
        ];
    }

    /** @return list<string> */
    private static function parseEmailList(string $raw): array
    {
        $parts = preg_split('/[,;]+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $email = trim($part);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[] = $email;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Anhänge aus Base64-Payload und/oder Staging-Tokens auflösen.
     * Beleg-Tokens (source=document) werden beim Senden final neu als PDF erzeugt.
     *
     * @return list<array{name:string,data:string,mime:string}>
     */
    private static function buildAttachments(array $payload, ?int $userId = null): array
    {
        $items = [];
        foreach ((array) ($payload['attachments'] ?? []) as $att) {
            if (!is_array($att)) {
                continue;
            }
            $name = trim((string) ($att['name'] ?? 'Anhang.bin'));
            $b64 = (string) ($att['content_base64'] ?? '');
            if ($b64 === '') {
                continue;
            }
            $bin = base64_decode($b64, true);
            if ($bin === false) {
                continue;
            }
            if (strlen($bin) > self::MAX_ATTACHMENT_BYTES) {
                continue;
            }
            $items[] = [
                'name' => self::sanitizeAttachmentFilename($name),
                'data' => $bin,
                'mime' => (string) ($att['mime'] ?? 'application/octet-stream'),
            ];
        }

        $tokens = $payload['attachment_tokens'] ?? [];
        if (is_string($tokens)) {
            $decoded = json_decode($tokens, true);
            $tokens = is_array($decoded) ? $decoded : (preg_split('/\s*,\s*/', $tokens) ?: []);
        }
        if (is_array($tokens) && $userId !== null && $userId > 0) {
            foreach ($tokens as $token) {
                $token = trim((string) $token);
                if ($token === '' || !self::isValidStagingToken($token)) {
                    continue;
                }
                $resolved = self::resolveStagedAttachment($token, $userId);
                if ($resolved !== null) {
                    $items[] = $resolved;
                }
            }
        }

        return $items;
    }

    /** @return array{name:string,data:string,mime:string}|null */
    private static function resolveStagedAttachment(string $token, int $userId): ?array
    {
        $meta = self::readStagedMeta($userId, $token);
        if ($meta === null) {
            return null;
        }

        $docType = strtolower(trim((string) ($meta['document_type'] ?? '')));
        $docId = (int) ($meta['document_id'] ?? 0);
        if (($meta['source'] ?? '') === 'document' && $docType !== '' && $docId > 0
            && in_array($docType, self::documentTemplateTypes(), true)) {
            self::prepareDocumentForSend($docType, $docId);
            require_once __DIR__ . '/../documents/pdf_export.php';
            require_once __DIR__ . '/../../includes/document_pdf_filename.php';
            if (!function_exists('generateDocumentPdfBinary')) {
                return null;
            }
            try {
                $pdf = generateDocumentPdfBinary($docType, $docId);
            } catch (Throwable $e) {
                return null;
            }
            if ($pdf === '' || strlen($pdf) > self::MAX_ATTACHMENT_BYTES) {
                return null;
            }
            $ctx = document_mail_context($docType, $docId);
            $filename = document_pdf_filename_for($docType, $docId, null, (string) ($ctx['number'] ?? ''));
            return [
                'name' => $filename,
                'data' => $pdf,
                'mime' => 'application/pdf',
            ];
        }

        $binPath = self::stagedBinPath($userId, $token);
        if (!is_file($binPath)) {
            return null;
        }
        $realRoot = realpath(self::tempRoot($userId));
        $realFile = realpath($binPath);
        if ($realRoot === false || $realFile === false || strpos($realFile, $realRoot) !== 0) {
            return null;
        }
        $data = @file_get_contents($binPath);
        if ($data === false || $data === '' || strlen($data) > self::MAX_ATTACHMENT_BYTES) {
            return null;
        }
        return [
            'name' => self::sanitizeAttachmentFilename((string) ($meta['name'] ?? 'Anhang.bin')),
            'data' => $data,
            'mime' => (string) ($meta['mime'] ?? 'application/octet-stream'),
        ];
    }

    private static function isValidStagingToken(string $token): bool
    {
        return (bool) preg_match('/^[a-f0-9]{32}$/', $token);
    }

    private static function stagedBinPath(int $userId, string $token): string
    {
        return self::tempRoot($userId) . '/' . $token . '.bin';
    }

    private static function stagedMetaPath(int $userId, string $token): string
    {
        return self::tempRoot($userId) . '/' . $token . '.json';
    }

    /** @param array<string,mixed> $meta */
    private static function writeStagedMeta(int $userId, string $token, array $meta): bool
    {
        $json = json_encode($meta, JSON_UNESCAPED_UNICODE);
        return $json !== false && @file_put_contents(self::stagedMetaPath($userId, $token), $json) !== false;
    }

    /** @return array<string,mixed>|null */
    private static function readStagedMeta(int $userId, string $token): ?array
    {
        if (!self::isValidStagingToken($token)) {
            return null;
        }
        $path = self::stagedMetaPath($userId, $token);
        $realRoot = realpath(self::tempRoot($userId));
        $realFile = realpath($path);
        if ($realRoot === false || $realFile === false || strpos($realFile, $realRoot) !== 0 || !is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return null;
        }
        $meta = json_decode($raw, true);
        return is_array($meta) ? $meta : null;
    }

    private static function deleteStagedFiles(int $userId, string $token): void
    {
        if (!self::isValidStagingToken($token) || $userId <= 0) {
            return;
        }
        $bin = self::stagedBinPath($userId, $token);
        $meta = self::stagedMetaPath($userId, $token);
        $root = realpath(self::tempRoot($userId));
        foreach ([$bin, $meta] as $path) {
            $real = realpath($path);
            if ($root && $real && strpos($real, $root) === 0 && is_file($real)) {
                @unlink($real);
            }
        }
    }

    /** @param array<string,mixed> $payload */
    private static function cleanupStagedTokens(array $payload, ?int $userId): void
    {
        if ($userId === null || $userId <= 0) {
            return;
        }
        $tokens = $payload['attachment_tokens'] ?? [];
        if (is_string($tokens)) {
            $decoded = json_decode($tokens, true);
            $tokens = is_array($decoded) ? $decoded : (preg_split('/\s*,\s*/', $tokens) ?: []);
        }
        if (!is_array($tokens)) {
            return;
        }
        foreach ($tokens as $token) {
            self::deleteStagedFiles($userId, trim((string) $token));
        }
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return list<array{id:int,type:string,number:string,label:string,customer:string,date:?string,status:string}>
     */
    private static function mapDocumentSearchRows(string $type, array $rows, string $numberKey, string $dateKey): array
    {
        $labels = self::documentTemplateTypeLabels();
        $typeLabel = $labels[$type] ?? $type;
        $out = [];
        foreach ($rows as $row) {
            $number = (string) ($row[$numberKey] ?? '');
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'type' => $type,
                'number' => $number,
                'label' => $typeLabel . ' ' . $number,
                'customer' => self::formatCustomerName($row),
                'date' => isset($row[$dateKey]) ? (string) $row[$dateKey] : null,
                'status' => (string) ($row['status'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return list<array{id:int,type:string,number:string,label:string,customer:string,date:?string,status:string}>
     */
    private static function mapRawDocumentSearchRows(string $type, array $rows, string $typeLabel): array
    {
        $out = [];
        foreach ($rows as $row) {
            $number = (string) ($row['number'] ?? '');
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'type' => $type,
                'number' => $number,
                'label' => $typeLabel . ' ' . $number,
                'customer' => self::formatCustomerName($row),
                'date' => isset($row['doc_date']) ? (string) $row['doc_date'] : null,
                'status' => (string) ($row['status'] ?? ''),
            ];
        }
        return $out;
    }

    /** @param array<string,mixed> $row */
    private static function formatCustomerName(array $row): string
    {
        $company = trim((string) ($row['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        return trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
    }

    /** @param list<array{name:string,data:string,mime:string}> $attachments */
    private static function dispatchEmail(
        array $toList,
        array $payload,
        string $subject,
        string $body,
        array $company,
        array $attachments,
        ?int $userId = null
    ): array {
        if (poolshop_require_phpmailer() === null) {
            return ['ok' => false, 'message' => 'PHPMailer fehlt.'];
        }

        $mailCfg = poolshop_get_mail_config();
        $ctx = poolshop_prepare_mail_context($company, $mailCfg);
        if (!empty($ctx['error'])) {
            return ['ok' => false, 'message' => (string) $ctx['error']];
        }

        $mail = new PHPMailer(true);
        try {
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            if ($ctx['use_smtp']) {
                poolshop_apply_smtp_to_mailer($mail, $mailCfg);
            } elseif ($ctx['local_mailer'] === 'sendmail') {
                $mail->isSendmail();
            } else {
                $mail->isMail();
            }
            poolshop_apply_from_and_reply($mail, $ctx);

            foreach ($toList as $to) {
                $mail->addAddress($to);
            }
            foreach (self::parseEmailList((string) ($payload['cc'] ?? '')) as $cc) {
                $mail->addCC($cc);
            }
            foreach (self::parseEmailList((string) ($payload['bcc'] ?? '')) as $bcc) {
                $mail->addBCC($bcc);
            }

            $mail->Subject = $subject;
            self::applyOutboundEmailBody($mail, $body, $company, $userId);
            foreach ($attachments as $att) {
                $mail->addStringAttachment($att['data'], $att['name'], PHPMailer::ENCODING_BASE64, $att['mime']);
            }
            $mail->send();
            return ['ok' => true];
        } catch (Throwable $e) {
            $msg = $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
            return ['ok' => false, 'message' => $msg];
        }
    }

    /**
     * Nachrichtentext (HTML oder Plain) + effektive Benutzersignatur bzw. Firmen-Signatur als Fallback.
     */
    private static function applyOutboundEmailBody(PHPMailer $mail, string $body, array $company, ?int $userId): void
    {
        $body = rtrim($body);
        $userSigHtml = self::getEffectiveSignatureHtml($userId);
        $alreadyHasUserSig = $userSigHtml !== '' && (
            stripos($body, self::USER_SIGNATURE_MARKER) !== false
            || stripos($body, 'erp-mail-user-signature') !== false
        );

        if (self::looksLikeHtml($body)) {
            $content = self::sanitizeMailHtml($body);
            $altBody = self::signatureHtmlToPlain($content);
        } else {
            $content = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
            $altBody = $body;
        }

        // Body + Signatur im selben Typografie-Container (gleiche Schrift/Größe)
        if ($userSigHtml !== '' && !$alreadyHasUserSig) {
            $content .= self::signatureBlockHtml($userSigHtml);
            $sigPlain = self::signatureHtmlToPlain($userSigHtml);
            if ($sigPlain !== '') {
                $altBody .= "\n\n--\n" . $sigPlain;
            }
        } elseif ($userSigHtml === '') {
            $sigPlain = poolshop_build_email_signature_plain($company);
            $sigHtml = poolshop_build_email_signature_html($company, $mail);
            if ($sigHtml !== '') {
                $content .= self::signatureBlockHtml(self::normalizeCompanySignatureTypography($sigHtml));
            }
            if ($sigPlain !== '') {
                $altBody .= $sigPlain;
            }
        }

        $mail->isHTML(true);
        $mail->Body = self::wrapMailHtmlDocument($content);
        $mail->AltBody = $altBody;
    }

    /** @param list<array{name:string,data:string,mime:string}> $binaryAttachments */
    private static function storeAttachments(int $messageId, array $binaryAttachments): void
    {
        foreach ($binaryAttachments as $att) {
            $safe = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $att['name']) ?: 'Anhang.bin';
            $path = self::uploadRoot() . '/' . $messageId . '_' . uniqid('', true) . '_' . $safe;
            file_put_contents($path, $att['data']);
            db()->insert('erp_mail_attachments', [
                'message_id' => $messageId,
                'filename' => $safe,
                'mime_type' => $att['mime'],
                'file_size' => strlen($att['data']),
                'storage_path' => $path,
            ]);
        }
    }

    /** @param list<array{name:string,data:string,mime:string}> $binaryAttachments */
    private static function replaceAttachments(int $messageId, array $metaAttachments, array $binaryAttachments = []): void
    {
        if ($binaryAttachments !== []) {
            db()->delete('erp_mail_attachments', 'message_id = ?', [$messageId]);
            self::storeAttachments($messageId, $binaryAttachments);
        }
    }

    /** Beleg vor Versand finalisieren (Status, echte Nummer). Idempotent. */
    private static function prepareDocumentForSend(string $type, int $docId): void
    {
        if ($docId <= 0 || $type === '') {
            return;
        }
        if ($type === 'offer') {
            require_once __DIR__ . '/../offers/offer.class.php';
            Offer::markAsSent($docId);
        } elseif ($type === 'invoice') {
            require_once __DIR__ . '/../invoices/invoice.class.php';
            Invoice::markAsSent($docId);
        } elseif ($type === 'order') {
            require_once __DIR__ . '/../orders/order.class.php';
            Order::markAsSent($docId);
        } elseif ($type === 'delivery_note') {
            $row = db()->fetchOne('SELECT status FROM delivery_notes WHERE id = ?', [$docId]);
            if ($row && ($row['status'] ?? '') === 'draft') {
                db()->update('delivery_notes', ['status' => 'sent'], 'id = ?', [$docId]);
            }
        } elseif ($type === 'credit_note') {
            db()->update('credit_notes', ['status' => 'sent'], 'id = ? AND status = ?', [$docId, 'draft']);
        }
    }

    /** @param array<string,mixed> $payload */
    private static function maybeMarkDocumentSent(array $payload): void
    {
        self::prepareDocumentForSend(
            (string) ($payload['document_type'] ?? ''),
            (int) ($payload['document_id'] ?? 0)
        );
    }

    private static function bodyToHtml(string $body, ?int $userId = null, bool $appendSignature = false): string
    {
        if (self::looksLikeHtml($body)) {
            $content = self::sanitizeMailHtml($body);
        } else {
            $content = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
        }
        if ($appendSignature) {
            $sig = self::getEffectiveSignatureHtml($userId);
            if ($sig !== '') {
                $content .= self::signatureBlockHtml($sig);
            }
        }
        return self::wrapMailHtmlDocument($content);
    }

    private static function bodyTextWithUserSignature(string $body, ?int $userId, bool $appendSignature): string
    {
        $plain = self::looksLikeHtml($body) ? self::signatureHtmlToPlain($body) : $body;
        if (!$appendSignature) {
            return $plain;
        }
        $sigPlain = self::signatureHtmlToPlain(self::getEffectiveSignatureHtml($userId));
        if ($sigPlain === '') {
            return $plain;
        }
        return rtrim($plain) . "\n\n--\n" . $sigPlain;
    }

    private static function decodeMimeStr(string $str): string
    {
        $elements = imap_mime_header_decode($str);
        if (!is_array($elements)) {
            return $str;
        }
        $out = '';
        foreach ($elements as $el) {
            $charset = ($el->charset ?? 'default') === 'default' ? 'UTF-8' : $el->charset;
            $out .= iconv($charset, 'UTF-8//IGNORE', $el->text) ?: $el->text;
        }
        return $out;
    }

    private static function imapFetchBodyText($imap, int $num, $structure): string
    {
        if (!$structure) {
            return trim(imap_body($imap, $num) ?: '');
        }
        if ($structure->type === TYPETEXT && strtolower($structure->subtype ?? '') === 'plain') {
            return trim(imap_fetchbody($imap, $num, '1') ?: '');
        }
        if (!empty($structure->parts)) {
            foreach ($structure->parts as $idx => $part) {
                if ($part->type === TYPETEXT && strtolower($part->subtype ?? '') === 'plain') {
                    return trim(imap_fetchbody($imap, $num, (string) ($idx + 1)) ?: '');
                }
            }
        }
        return trim(strip_tags(imap_fetchbody($imap, $num, '1') ?: ''));
    }
}
