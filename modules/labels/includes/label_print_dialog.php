<?php

require_once __DIR__ . '/../label_template.class.php';

LabelTemplate::ensureSystemTemplates();

$labelTemplates = LabelTemplate::getAll();

$defaultTpl = LabelTemplate::getDefault();

$labelApiUrl = ($r ?? '../../') . 'modules/labels/api.php';

?>

<div id="label-print-modal" class="label-print-modal" hidden aria-hidden="true">

    <div class="label-print-backdrop" data-label-print-close></div>

    <div class="label-print-dialog" role="dialog" aria-labelledby="label-print-title">

        <h2 id="label-print-title">Etiketten drucken</h2>

        <form method="POST" action="<?php echo htmlspecialchars(($r ?? '../../') . 'modules/labels/print.php'); ?>" target="_blank" id="label-print-form">

            <div id="label-print-ids"></div>



            <div class="label-print-articles-panel">

                <div class="label-print-articles-toolbar">

                    <input type="search" id="label-print-search" placeholder="Artikel suchen (Nr., Name, EAN)…" autocomplete="off">

                    <button type="button" class="btn btn-sm btn-secondary" id="label-print-select-all">Alle</button>

                    <button type="button" class="btn btn-sm btn-secondary" id="label-print-select-none">Keine</button>

                </div>

                <div id="label-print-articles" class="label-print-articles-list">

                    <p class="hint">Artikel werden geladen …</p>

                </div>

            </div>



            <div class="form-group">

                <label for="label-print-template">Vorlage</label>

                <select name="template_id" id="label-print-template" required>

                    <?php foreach ($labelTemplates as $tpl): ?>

                        <option value="<?php echo (int)$tpl['id']; ?>"<?php echo !empty($tpl['is_default']) || ($defaultTpl && (int)$tpl['id'] === (int)$defaultTpl['id']) ? ' selected' : ''; ?>>

                            <?php echo htmlspecialchars($tpl['name']); ?>

                            (<?php echo number_format((float)$tpl['width_mm'], 0); ?>×<?php echo number_format((float)$tpl['height_mm'], 0); ?> mm)

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="label-print-options-row">

                <div class="form-group">

                    <label for="label-print-copies">Kopien pro Artikel</label>

                    <input type="number" name="copies" id="label-print-copies" value="1" min="1" max="999" required>

                </div>

                <div class="form-group">

                    <label for="label-print-format">Ausgabe</label>

                    <select name="format" id="label-print-format">

                        <option value="pdf">PDF (Browser / Druck)</option>

                        <option value="zpl">ZPL (Thermodrucker)</option>

                    </select>

                </div>

            </div>

            <p class="hint" id="label-print-count">0 Artikel ausgewählt</p>

            <div class="label-print-actions">

                <button type="submit" class="btn btn-primary">Drucken</button>

                <button type="button" class="btn btn-secondary" data-label-print-close>Abbrechen</button>

                <a href="<?php echo htmlspecialchars(($r ?? '../../') . 'modules/labels/index.php'); ?>" class="btn btn-link">Vorlagen verwalten</a>

            </div>

        </form>

    </div>

</div>

<script>window.LABEL_PRINT_API = <?php echo json_encode($labelApiUrl); ?>;</script>


