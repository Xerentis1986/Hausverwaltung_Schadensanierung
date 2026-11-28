<?php
declare(strict_types=1);

function portal_auswahl(string $mode): void
{
    $register = $mode === 'registrieren';
    $title = $register ? 'Registrierung' : 'Portal';
    $lead = $register
        ? 'Zwei getrennte Registrierungen. Bitte den passenden Weg wählen.'
        : 'Zwei getrennte Zugänge. Bitte den passenden Weg wählen.';
    $residentHref = $register ? '/hausportal/registrieren.php' : '/hausportal/login.php';
    $residentAlt = $register ? '/hausportal/login.php' : '/hausportal/registrieren.php';
    $residentAltLabel = $register ? 'Zur Anmeldung' : 'Registrieren';
    $proHref = $register ? '/professionist/registrieren.php' : '/professionist/login.php';
    $proAlt = $register ? '/professionist/login.php' : '/professionist/registrieren.php';
    $proAltLabel = $register ? 'Zur Anmeldung' : 'Registrieren';
    header('Content-Type: text/html; charset=UTF-8');
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="stylesheet" href="/assets/css/hv_portal.css">
    <style>
        .choice { display: block; text-align: center; }
        .choice .btn { display: block; text-align: center; }
        .choice p { margin: 8px 0 0; }
    </style>
</head>
<body>
<div class="wrap">
    <header class="top"><div><h1><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h1><p><?php echo htmlspecialchars($lead, ENT_QUOTES, 'UTF-8'); ?></p></div></header>
    <div class="card choice">
        <h2>Mieter und Eigentümer</h2>
        <p>Eigenes Konto für Bewohner und Eigentümer.</p>
        <a class="btn" href="<?php echo $residentHref; ?>"><?php echo $register ? 'Registrieren' : 'Anmelden'; ?></a>
        <p><a href="<?php echo $residentAlt; ?>"><?php echo $residentAltLabel; ?></a></p>
    </div>
    <div class="card choice">
        <h2>Professionist</h2>
        <p>Eigenes Konto für beauftragte Firmen.</p>
        <a class="btn" href="<?php echo $proHref; ?>"><?php echo $register ? 'Registrieren' : 'Anmelden'; ?></a>
        <p><a href="<?php echo $proAlt; ?>"><?php echo $proAltLabel; ?></a></p>
    </div>
</div>
</body>
</html>
    <?php
}
