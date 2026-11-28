<?php
/**
 * Gemeinsame Hilfsfunktionen für Layout-Editor API und index.php
 */

if (!function_exists('layoutEditorMissingFilesError')) {
    function layoutEditorMissingFilesError() {
        static $error = null;
        static $checked = false;
        if ($checked) {
            return $error;
        }
        $checked = true;
        $required = [
            'layout_preview_renderer.php',
            'layout_editor_app.js',
            'layout_base.helper.php',
        ];
        foreach ($required as $label) {
            if (!is_file(__DIR__ . '/' . $label)) {
                $error = 'Fehlende Datei im Layout-Editor: ' . $label;
                return $error;
            }
        }
        return null;
    }
}

if (!function_exists('layoutEditorEnsurePreviewRendererLoaded')) {
    function layoutEditorEnsurePreviewRendererLoaded() {
        $missing = layoutEditorMissingFilesError();
        if ($missing !== null) {
            return $missing;
        }
        if (!function_exists('renderLayoutEditorPreview')) {
            require_once __DIR__ . '/layout_preview_renderer.php';
        }
        if (!function_exists('renderLayoutEditorPreview')) {
            return 'Vorschau-Renderer konnte nicht geladen werden (layout_preview_renderer.php).';
        }
        return null;
    }
}

if (!function_exists('layoutEditorBootstrapError')) {
    function layoutEditorBootstrapError() {
        return layoutEditorMissingFilesError();
    }
}

if (!function_exists('layoutEditorSafePreviewHtml')) {
    function layoutEditorSafePreviewHtml($docType) {
        $loadError = layoutEditorEnsurePreviewRendererLoaded();
        if ($loadError !== null) {
            return '<div class="alert alert-error" style="margin:20px;">'
                . htmlspecialchars($loadError, ENT_QUOTES, 'UTF-8')
                . '</div>';
        }
        try {
            return renderLayoutEditorPreview($docType, defaultBaseLayout($docType));
        } catch (Throwable $e) {
            error_log('Layout-Editor Vorschau: ' . $e->getMessage());
            return '<div class="alert alert-error" style="margin:20px;">Vorschau konnte nicht geladen werden: '
                . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
        }
    }
}

if (!function_exists('layoutEditorSafePreviewStyles')) {
    function layoutEditorSafePreviewStyles() {
        $loadError = layoutEditorEnsurePreviewRendererLoaded();
        if ($loadError !== null) {
            return '';
        }
        try {
            return renderLayoutEditorPreviewStyles();
        } catch (Throwable $e) {
            error_log('Layout-Editor Styles: ' . $e->getMessage());
            return '';
        }
    }
}

if (!function_exists('ensureAnReferenceTemplatesExist')) {
    function ensureAnReferenceTemplatesExist() {
        $types = Settings::getDocumentLayoutTypes();
        foreach ($types as $typeKey => $typeLabel) {
            $existing = LayoutTemplate::getAllByDocType($typeKey);
            $exists = false;
            foreach ($existing as $tpl) {
                if (mb_strtolower(trim((string)($tpl['name'] ?? '')), 'UTF-8') === mb_strtolower('AN Referenzlayout', 'UTF-8')) {
                    $exists = true;
                    break;
                }
            }
            if ($exists) {
                continue;
            }
            $layout = defaultBaseLayout($typeKey);
            foreach ($layout['elements'] as &$el) {
                if (($el['type'] ?? '') === 'field' && ($el['field'] ?? '') === 'doc_title') {
                    $el['text'] = mb_strtoupper((string)$typeLabel, 'UTF-8');
                }
            }
            unset($el);
            LayoutTemplate::save([
                'doc_type' => $typeKey,
                'name' => 'AN Referenzlayout',
                'layout_json' => json_encode($layout, JSON_UNESCAPED_UNICODE),
                'is_active' => 1,
            ], null);
        }
    }
}

if (!function_exists('ensureBasisAltTemplatesExist')) {
    function ensureBasisAltTemplatesExist() {
        $types = Settings::getDocumentLayoutTypes();
        foreach ($types as $typeKey => $_typeLabel) {
            $existing = LayoutTemplate::getAllByDocType($typeKey);
            $found = false;
            foreach ($existing as $tpl) {
                if (mb_strtolower(trim((string)($tpl['name'] ?? '')), 'UTF-8') === mb_strtolower('Basis Alt', 'UTF-8')) {
                    $found = true;
                    break;
                }
            }
            if ($found) {
                continue;
            }
            $baseLayout = defaultBaseLayout($typeKey);
            LayoutTemplate::save([
                'doc_type' => $typeKey,
                'name' => 'Basis Alt',
                'layout_json' => json_encode($baseLayout, JSON_UNESCAPED_UNICODE),
                'is_active' => 1,
            ], null);
        }
    }
}

if (!function_exists('offerReferenceLayoutByDocType')) {
    function offerReferenceLayoutByDocType($docType) {
        return defaultBaseLayout($docType);
    }
}

if (!function_exists('ensureOfferPdfBasedTemplatesForAllDocTypes')) {
    function ensureOfferPdfBasedTemplatesForAllDocTypes() {
        $templateName = 'Musterlayout offer_AN-2026-0009_3';
        $types = Settings::getDocumentLayoutTypes();
        foreach ($types as $typeKey => $_typeLabel) {
            $existing = LayoutTemplate::getAllByDocType($typeKey);
            $targetId = null;
            foreach ($existing as $tpl) {
                if (trim((string)($tpl['name'] ?? '')) === $templateName) {
                    $targetId = (int)$tpl['id'];
                    break;
                }
            }
            $layout = offerReferenceLayoutByDocType($typeKey);
            $result = LayoutTemplate::save([
                'doc_type' => $typeKey,
                'name' => $templateName,
                'layout_json' => json_encode($layout, JSON_UNESCAPED_UNICODE),
                'is_active' => 1,
            ], $targetId);
            if (!empty($result['success']) && !empty($result['id'])) {
                $key = Settings::documentLayoutSettingKey($typeKey);
                if ($key) {
                    Settings::set($key, 'tpl:' . (int)$result['id']);
                }
            }
        }
    }
}
