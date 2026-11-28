<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/hv_register.class.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_check();
        $id = (int) ($_POST['id'] ?? 0);
        if (($_POST['action'] ?? '') === 'reject') {
            HvRegister::reject($id);
            hv_flash('ok', 'Registrierung abgelehnt.');
        } else {
            HvRegister::approve($id, $_POST);
            hv_flash('ok', 'Registrierung freigegeben. Das Konto hängt an genau einem Stammdatensatz.');
        }
        hv_redirect('registrierungen.php');
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

hv_begin('Registrierungen');
hv_nav('registrierungen');
hv_alerts();
if ($error !== '') {
    echo '<div class="alert alert-error">' . hv_h($error) . '</div>';
}
echo '<p class="hint">Kundenportal: /hausportal/login.php und /hausportal/registrieren.php. Professionisten: /professionist/login.php und /professionist/registrieren.php. Ein Konto je Person.</p>';
$rows = db()->fetchAll("SELECT * FROM hv_registrations WHERE status IN ('admin_pending','email_pending','password_pending') ORDER BY id DESC");
if (!$rows) {
    echo '<div class="alert alert-info">Keine offenen Registrierungen.</div>';
}
foreach ($rows as $reg) {
    echo '<div class="form-section"><h3>' . hv_h($reg['first_name'] . ' ' . $reg['last_name']) . '</h3>';
    echo '<p>Rolle: ' . hv_h($reg['role']) . ' · Status: ' . hv_h($reg['status']) . '<br>E-Mail: ' . hv_h($reg['email']);
    if (!empty($reg['phone'])) {
        echo '<br>Telefon: ' . hv_h($reg['phone']);
    }
    echo '</p>';
    if (!empty($reg['reason'])) {
        echo '<p>Begründung: ' . hv_h($reg['reason']) . '</p>';
    }
    if (!empty($reg['company_name']) || !empty($reg['trade'])) {
        echo '<p>Firma / Gewerk: ' . hv_h(trim((string) $reg['company_name'] . ' ' . (string) $reg['trade'])) . '</p>';
    }
    if (!empty($reg['suggestion_label'])) {
        echo '<p>Vorschlag: ' . hv_h($reg['suggestion_label']) . '</p>';
    }
    if (!empty($reg['match_note'])) {
        echo '<p class="hint">' . hv_h($reg['match_note']) . '</p>';
    }
    if ((int) $reg['mail_sent'] === 1) {
        echo '<p>Bestätigungsmail wurde zugestellt. Der Link steht hier nicht.</p>';
    } elseif (!empty($reg['delivery_token']) && (Auth::isAdmin() || Auth::isMasterUser())) {
        echo '<p>Die Mail ist nicht hinausgegangen. Bestätigungslink nur für Administratoren: <a href="/hausportal/bestaetigen.php?token=' . hv_h($reg['delivery_token']) . '">Link öffnen</a></p>';
    } elseif (!empty($reg['delivery_token'])) {
        echo '<p>Die Mail ist nicht hinausgegangen. Den Link sieht nur ein Administrator.</p>';
    }
    echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="id" value="' . (int) $reg['id'] . '">';
    if ((string) $reg['status'] === 'admin_pending') {
        echo '<div class="form-group"><label>Zuordnung</label><select name="assign">';
        echo '<option value="suggestion">Vorschlag übernehmen</option><option value="existing">Bestehenden Stamm wählen</option><option value="new">Stamm neu anlegen</option></select></div>';
        if ((string) $reg['role'] === 'professionist') {
            echo '<div class="form-group"><label>Professionist</label><select name="professional_id"><option value="">—</option>';
            foreach (db()->fetchAll('SELECT id, company_name, trade FROM hv_professionals ORDER BY company_name') as $pro) {
                echo '<option value="' . (int) $pro['id'] . '">' . hv_h($pro['company_name'] . ' · ' . $pro['trade']) . '</option>';
            }
            echo '</select></div><div class="form-row"><div class="form-group"><label>Neue Firma</label><input name="company_name" value="' . hv_h($reg['company_name'] ?? '') . '"></div>';
            echo '<div class="form-group"><label>Gewerk</label><input name="trade" value="' . hv_h($reg['trade'] ?? '') . '"></div></div>';
        } else {
            echo '<div class="form-group"><label>Kontakt</label><select name="contact_id"><option value="">—</option>';
            $kind = (string) $reg['role'];
            foreach (db()->fetchAll('SELECT id, first_name, last_name, customer_id FROM customer_contacts WHERE contact_kind = ? ORDER BY last_name', [$kind]) as $contact) {
                echo '<option value="' . (int) $contact['id'] . '">' . hv_h(trim($contact['first_name'] . ' ' . $contact['last_name'])) . '</option>';
            }
            echo '</select></div><div class="form-group"><label>Neues Top</label><select name="unit_id"><option value="">—</option>';
            foreach (Hv::customersOf('top') as $top) {
                echo '<option value="' . (int) $top['id'] . '">' . hv_h(Sorglos24::customerLabel($top)) . '</option>';
            }
            echo '</select></div>';
        }
        echo '<button class="btn btn-primary" type="submit" name="action" value="approve">Freigeben</button> ';
    }
    echo '<button class="btn btn-secondary" type="submit" name="action" value="reject">Ablehnen</button></form></div>';
}
hv_end();
