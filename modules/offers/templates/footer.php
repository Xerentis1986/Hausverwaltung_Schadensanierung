<?php
/**
 * Footer Template
 * MasterDesk Pro
 */
require_once __DIR__ . '/paths.php';
$r = crm_path_to_root();
?>
<footer class="main-footer">
    <div class="footer-content">
        <p>&copy; <?php echo date('Y'); ?> MasterDesk Pro. Alle Rechte vorbehalten.</p>
        <p class="footer-version">Version 1.0.0</p>
    </div>
</footer>

<script>(function(){if(document.querySelector("link[data-crm-favicon]"))return;var h=<?php echo json_encode($r . 'favicon.php', JSON_UNESCAPED_SLASHES); ?>;var i=document.createElement("link");i.rel="icon";i.type="image/png";i.href=h;i.setAttribute("data-crm-favicon","1");document.head.appendChild(i);var a=document.createElement("link");a.rel="apple-touch-icon";a.href=h;document.head.appendChild(a);})();</script>
<script src="<?php echo htmlspecialchars($r); ?>assets/js/main.js"></script>
<script src="<?php echo htmlspecialchars($r); ?>assets/js/table-actions.js"></script>