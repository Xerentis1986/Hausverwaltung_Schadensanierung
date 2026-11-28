<?php
/**
 * Gemeinsame Datenaufbereitung für den Beleglayout-Editor
 */

if (!function_exists('layoutEditorFirstDocType')) {
    function layoutEditorFirstDocType(array $docTypes) {
        foreach ($docTypes as $key => $_label) {
            return (string)$key;
        }
        return 'offer';
    }
}

if (!function_exists('layoutEditorPreparePageData')) {
    function layoutEditorPreparePageData() {
        $docTypes = Settings::getDocumentLayoutTypes();
        if ($docTypes === [] || $docTypes === null) {
            $docTypes = Settings::getDocumentTextTypes();
        }
        $warning = function_exists('layoutEditorMissingFilesError') ? layoutEditorMissingFilesError() : null;
        $docType = (string)($_GET['doc_type'] ?? '');
        if ($docType === '' || !isset($docTypes[$docType])) {
            $docType = layoutEditorFirstDocType($docTypes);
        }
        $activeLayoutSelection = Settings::getDocumentLayoutSelection($docType);
        $templateId = (int)($_GET['template_id'] ?? 0);
        if ($templateId > 0) {
            $openTpl = LayoutTemplate::getById($templateId);
            if ($openTpl && (string)($openTpl['doc_type'] ?? '') === $docType) {
                $activeLayoutSelection = 'tpl:' . $templateId;
            }
        }
        $layoutDocTypeLabels = Settings::getDocumentLayoutTypes();
        $layoutDefaultZones = [];
        try {
            $layoutDefaultZones = layoutEditorBaseZones();
        } catch (Throwable $e) {
            error_log('Layout-Editor Zonen: ' . $e->getMessage());
            $warning = $warning ?: ('Hilfszonen konnten nicht geladen werden: ' . $e->getMessage());
        }
        $templates = [];
        try {
            $templates = LayoutTemplate::getAllByDocType($docType);
        } catch (Throwable $e) {
            error_log('Layout-Editor Templates laden: ' . $e->getMessage());
            $warning = $warning ?: ('Layouts konnten nicht geladen werden: ' . $e->getMessage());
        }
        $companyData = Settings::getCompanyData();
        $companyLogoWebPath = '';
        if (!empty($companyData['logo'])) {
            $companyLogoWebPath = '../../' . ltrim((string)$companyData['logo'], '/');
        }
        $zonesJson = json_encode($layoutDefaultZones, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        if ($zonesJson === false) {
            $zonesJson = '[]';
        }
        $labelsJson = json_encode($layoutDocTypeLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        if ($labelsJson === false) {
            $labelsJson = '{}';
        }
        return compact(
            'docTypes',
            'docType',
            'warning',
            'activeLayoutSelection',
            'layoutDocTypeLabels',
            'layoutDefaultZones',
            'templates',
            'companyLogoWebPath',
            'zonesJson',
            'labelsJson'
        );
    }
}
