<?php
/**
 * Sichere TinyMCE-Config-Ausgabe für Mail-Modul.
 * Wichtig: Kein require von mail.service.class.php erzwingen –
 * ein Parse-Error dort wäre unfangbar und würde mail.js nie ausliefern.
 */
declare(strict_types=1);

/**
 * Client-Defaults (identisch zu mail_editor.js), falls MailService fehlt.
 *
 * @return array<string,mixed>
 */
function crm_mail_tinymce_fallback_options(): array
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
        'branding' => false,
        'promotion' => false,
        'license_key' => 'gpl',
        'crm_default_font_family' => 'arial,helvetica,sans-serif',
        'crm_default_font_size' => '15px',
        'content_style' => 'body { font-family: Arial, Helvetica, sans-serif; font-size: 15px; line-height: 1.55; color: #1a1c1c; }',
    ];
}

/**
 * @return array<string,mixed>
 */
function crm_mail_tinymce_options_safe(): array
{
    $fallback = crm_mail_tinymce_fallback_options();
    try {
        // Nur nutzen wenn Klasse bereits geladen – kein riskantes require hier.
        if (!class_exists('MailService', false) || !method_exists('MailService', 'emailTinyMceOptions')) {
            return $fallback;
        }
        $opts = MailService::emailTinyMceOptions();
        if (!is_array($opts)) {
            return $fallback;
        }
        return $opts + $fallback;
    } catch (Throwable $e) {
        return $fallback;
    }
}

/**
 * JSON für Inline-Script: immer gültiges Objekt-Literal.
 */
function crm_mail_tinymce_json_safe(): string
{
    try {
        $encoded = json_encode(
            crm_mail_tinymce_options_safe(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );
        if (is_string($encoded) && $encoded !== '' && $encoded !== 'null' && $encoded !== 'false') {
            return $encoded;
        }
    } catch (Throwable $e) {
        // ignore
    }
    return '{}';
}
