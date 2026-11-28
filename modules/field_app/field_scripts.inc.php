<?php
/** Gemeinsame Field-App-Modals und Skripte */
$fieldScriptApiBase = $fieldScriptApiBase ?? 'field_api.php';
$fieldScriptDocBase = $fieldScriptDocBase ?? '../projects/';
$fieldScriptFeatures = $fieldScriptFeatures ?? ['project', 'customer', 'time', 'expense', 'maintenance'];
?>
<?php include __DIR__ . '/field_modals.inc.php'; ?>
<?php if (in_array('project', $fieldScriptFeatures, true)): ?>
<script src="field_project_modal.js"></script>
<?php endif; ?>
<?php if (in_array('customer', $fieldScriptFeatures, true)): ?>
<script src="field_customer_modal.js"></script>
<?php endif; ?>
<?php if (in_array('time', $fieldScriptFeatures, true)): ?>
<script src="field_time_modal.js"></script>
<?php endif; ?>
<?php if (in_array('expense', $fieldScriptFeatures, true)): ?>
<script src="field_expense_modal.js"></script>
<?php endif; ?>
<?php if (in_array('maintenance', $fieldScriptFeatures, true)): ?>
<script src="field_maintenance_modal.js"></script>
<?php endif; ?>
<?php if (in_array('montage', $fieldScriptFeatures, true)): ?>
<script src="field_montage_modal.js"></script>
<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const apiBase = <?php echo json_encode($fieldScriptApiBase, JSON_UNESCAPED_UNICODE); ?>;
    const docBase = <?php echo json_encode($fieldScriptDocBase, JSON_UNESCAPED_UNICODE); ?>;
    <?php if (in_array('project', $fieldScriptFeatures, true)): ?>
    if (typeof initFieldProjectModal === 'function') {
        initFieldProjectModal({ apiBase: apiBase, docBase: docBase });
    }
    <?php endif; ?>
    <?php if (in_array('customer', $fieldScriptFeatures, true)): ?>
    if (typeof initFieldCustomerModal === 'function') {
        initFieldCustomerModal({ apiBase: apiBase });
    }
    <?php endif; ?>
    <?php if (in_array('time', $fieldScriptFeatures, true)): ?>
    if (typeof initFieldTimeModal === 'function') {
        initFieldTimeModal({ apiBase: apiBase });
    }
    <?php endif; ?>
    <?php if (in_array('expense', $fieldScriptFeatures, true)): ?>
    if (typeof initFieldExpenseModal === 'function') {
        initFieldExpenseModal({ apiBase: apiBase });
    }
    <?php endif; ?>
    <?php if (in_array('maintenance', $fieldScriptFeatures, true)): ?>
    if (typeof initFieldMaintenanceModal === 'function') {
        initFieldMaintenanceModal({ apiBase: apiBase });
    }
    <?php endif; ?>
    <?php if (in_array('montage', $fieldScriptFeatures, true)): ?>
    if (typeof initFieldMontageModal === 'function') {
        initFieldMontageModal({ apiBase: apiBase, docBase: docBase });
    }
    <?php endif; ?>
    document.querySelectorAll('.js-field-open-time').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!window.FieldTimeModal) return;
            FieldTimeModal.open({
                project_id: parseInt(btn.getAttribute('data-project-id') || '0', 10) || undefined,
                description: btn.getAttribute('data-description') || '',
                subtitle: btn.getAttribute('data-subtitle') || ''
            });
        });
    });
    document.querySelectorAll('.js-field-open-expense').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!window.FieldExpenseModal) return;
            FieldExpenseModal.open({
                project_id: parseInt(btn.getAttribute('data-project-id') || '0', 10) || undefined
            });
        });
    });
});
</script>
