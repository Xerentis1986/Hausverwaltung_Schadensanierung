<?php
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../../db/database.php';

initDatabase();
Auth::requireLogin();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hello World – Add-on</title>
    <link rel="stylesheet" href="../../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../../templates/navigation.php'; ?>
<main class="main-content" style="padding:24px;">
    <h1>👋 Hello World</h1>
    <p>Dieses Add-on wurde erfolgreich installiert und ist aktiv.</p>
    <p>Entwickeln Sie weitere Module anhand der Vorlage in <code>modules/_template/</code>.</p>
</main>
</body>
</html>
