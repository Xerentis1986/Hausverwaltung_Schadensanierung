<?php
require __DIR__ . '/../modules/hausverwaltung/public_boot.php';
Hv::clearPortal();
header('Location: /hausportal/login.php');
exit;
