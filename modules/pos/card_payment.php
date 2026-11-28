<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/pos.service.class.php';

pos_bootstrap();

header('Location: register.php?payment=card');
exit;
