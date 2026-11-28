<?php
/**
 * API-Handler für den Beleglayout-Editor
 */

require_once __DIR__ . '/layout_editor_json.helper.php';

if (!function_exists('layoutEditorHandleApiRequest')) {
    function layoutEditorHandleApiRequest(): void {
        $action = trim((string)($_POST['action'] ?? ''));
        $docType = trim((string)($_POST['doc_type'] ?? ''));

        if ($action === '') {
            layoutEditorJsonOut(['success' => false, 'message' => 'API-Aktion fehlt (action).'], 400);
            exit;
        }
        if ($docType === '' || !LayoutTemplate::isValidDocType($docType)) {
            layoutEditorJsonOut(['success' => false, 'message' => 'Ungültiger oder fehlender Belegtyp.'], 400);
            exit;
        }

        if ($action === 'list') {
            layoutEditorJsonOut([
                'success' => true,
                'templates' => layoutEditorSlimTemplates(LayoutTemplate::getAllByDocType($docType)),
            ]);
            exit;
        }

        if ($action === 'save') {
            $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
            layoutEditorJsonOut(LayoutTemplate::save([
                'doc_type' => $docType,
                'name' => (string)($_POST['name'] ?? ''),
                'layout_json' => (string)($_POST['layout_json'] ?? ''),
                'is_active' => 1,
            ], $id));
            exit;
        }

        if ($action === 'history') {
            layoutEditorJsonOut([
                'success' => true,
                'history' => LayoutTemplate::getVersionHistory((int)($_POST['id'] ?? 0)),
            ]);
            exit;
        }

        if ($action === 'rollback') {
            layoutEditorJsonOut(LayoutTemplate::rollbackToVersion(
                (int)($_POST['id'] ?? 0),
                (int)($_POST['version_no'] ?? 0)
            ));
            exit;
        }

        if ($action === 'export') {
            $data = LayoutTemplate::exportTemplate((int)($_POST['id'] ?? 0));
            if ($data === null) {
                layoutEditorJsonOut(['success' => false, 'message' => 'Template nicht gefunden.'], 404);
                exit;
            }
            layoutEditorJsonOut(['success' => true, 'data' => $data]);
            exit;
        }

        if ($action === 'import') {
            $name = trim((string)($_POST['name'] ?? ''));
            $json = (string)($_POST['layout_json'] ?? '');
            $decoded = json_decode($json, true);
            $layout = (isset($decoded['layout']) && is_array($decoded['layout'])) ? $decoded['layout'] : $decoded;
            layoutEditorJsonOut(LayoutTemplate::importTemplate($docType, $name, $layout));
            exit;
        }

        if ($action === 'delete') {
            layoutEditorJsonOut(LayoutTemplate::delete((int)($_POST['id'] ?? 0)));
            exit;
        }

        if ($action === 'base_layout') {
            layoutEditorJsonOut(['success' => true, 'layout' => defaultBaseLayout($docType)]);
            exit;
        }

        if ($action === 'preview') {
            $loadError = layoutEditorEnsurePreviewRendererLoaded();
            if ($loadError !== null) {
                layoutEditorJsonOut(['success' => false, 'message' => $loadError], 500);
                exit;
            }
            $layoutJson = (string)($_POST['layout_json'] ?? '');
            $decoded = json_decode($layoutJson, true);
            $layout = is_array($decoded) ? $decoded : defaultBaseLayout($docType);
            try {
                layoutEditorJsonOut([
                    'success' => true,
                    'html' => renderLayoutEditorPreview($docType, $layout, [
                        'scenario' => (string)($_POST['scenario'] ?? 'standard'),
                    ]),
                    'is_base' => layoutEditorIsProductionBaseLayout($layout),
                ]);
            } catch (Throwable $e) {
                error_log('Layout-Editor preview action: ' . $e->getMessage());
                layoutEditorJsonOut(['success' => false, 'message' => $e->getMessage()], 500);
            }
            exit;
        }

        if ($action === 'load_template') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                layoutEditorJsonOut(['success' => false, 'message' => 'Ungültige Vorlagen-ID.'], 400);
                exit;
            }
            $tpl = LayoutTemplate::getById($id);
            if (!$tpl || (string)($tpl['doc_type'] ?? '') !== $docType) {
                layoutEditorJsonOut(['success' => false, 'message' => 'Template nicht gefunden.'], 404);
                exit;
            }
            layoutEditorJsonOut(['success' => true, 'template' => $tpl]);
            exit;
        }

        if ($action === 'activate') {
            $id = (int)($_POST['id'] ?? 0);
            $mode = trim((string)($_POST['mode'] ?? 'tpl'));
            if ($mode === 'base' || $id <= 0) {
                Settings::setDocumentLayoutSelection($docType, 'base');
                layoutEditorJsonOut(['success' => true, 'message' => 'Basislayout ist für diesen Belegtyp aktiv.']);
                exit;
            }
            $tpl = LayoutTemplate::getById($id);
            if (!$tpl || (string)($tpl['doc_type'] ?? '') !== $docType) {
                layoutEditorJsonOut(['success' => false, 'message' => 'Template nicht gefunden.'], 404);
                exit;
            }
            Settings::setDocumentLayoutSelection($docType, 'tpl:' . $id);
            layoutEditorJsonOut(['success' => true, 'message' => 'Template „' . ($tpl['name'] ?? '') . '“ ist jetzt aktiv.']);
            exit;
        }

        if ($action === 'install_offer_reference_templates') {
            ensureOfferPdfBasedTemplatesForAllDocTypes();
            layoutEditorJsonOut(['success' => true, 'message' => 'Musterlayout wurde für alle Belegtypen installiert.']);
            exit;
        }

        if ($action === 'install_default_templates') {
            try {
                ensureAnReferenceTemplatesExist();
                ensureBasisAltTemplatesExist();
                layoutEditorJsonOut(['success' => true, 'message' => 'Standardvorlagen wurden angelegt.']);
            } catch (Throwable $e) {
                error_log('Layout-Editor install_default_templates: ' . $e->getMessage());
                layoutEditorJsonOut(['success' => false, 'message' => $e->getMessage()], 500);
            }
            exit;
        }

        layoutEditorJsonOut(['success' => false, 'message' => 'Unbekannte Aktion: ' . $action], 400);
        exit;
    }
}
