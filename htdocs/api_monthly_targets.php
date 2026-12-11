<?php
// API for the monthly targets: reading for everyone who is logged in; posting, editing, deleting and sending only for the chair.
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
module_bewaak_api('targets'); // Guard: when the part is switched off (IT Settings), this API does not work.
require_once __DIR__ . '/lib_monthly_targets.php';

$action = $_GET['action'] ?? '';
require_login();

// Show or download an attachment (everyone who is logged in).
if ($action === 'bijlage') {
    $t = maandtarget_zoek((string)($_GET['id'] ?? ''));
    $b = $t ? maandtarget_bijlage_zoek($t, (string)($_GET['b'] ?? '')) : null;
    if (!$b) { http_response_code(404); exit; }
    maandtarget_bijlage_stream($b, empty($_GET['dl']));
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Input is JSON, or multipart with a data field (JSON) and files for the attachments.
function maandtarget_invoer() {
    if (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') === 0) {
        $d = json_decode((string)($_POST['data'] ?? ''), true);
        return is_array($d) ? $d : [];
    }
    $d = json_input();
    return is_array($d) ? $d : [];
}
function maandtarget_mag_mailen() {
    return rate_limit_toegestaan('maandtarget_mail_' . current_user_slug(), 12, 3600);
}
function maandtarget_telt_mail($verzending) {
    if ($verzending) rate_limit_registreer('maandtarget_mail_' . current_user_slug());
}
function maandtarget_antwoord($r) {
    if ($r['fout']) respond(['error' => $r['fout']], $r['code']);
    respond(['ok' => true, 'target' => maandtarget_publiek($r['rec']), 'verzending' => $r['verzending'] ?? null]);
}

switch ($action) {

    // Everything for the screen in one go; the list of roles with counts for the chair only.
    case 'lijst': {
        $mag = maandtarget_mag_beheren();
        $uit = [
            'targets' => maandtargets_publiek_lijst(), 'mag' => $mag, 'nu' => date('Y-m'), 'maanden' => maandtarget_maandnamen(),
            'jaren' => maandtarget_jaren(), 'limieten' => maandtarget_limieten(),
        ];
        if ($mag) {
            $aantallen = maandtarget_aantallen_per_rol();
            $uit['rollen'] = [];
            foreach (ROLES as $sleutel => $label) $uit['rollen'][] = ['sleutel' => (string)$sleutel, 'label' => $label, 'aantal' => $aantallen[$sleutel] ?? 0];
            $uit['standaardRol'] = 'liaison';
            $uit['mailAan'] = defined('SMTP_HOST') && SMTP_HOST !== '';
        }
        respond($uit);
        break;
    }

    case 'log': {
        respond(['log' => maandtargets_log_lijst((int)($_GET['limiet'] ?? 300))]);
        break;
    }

    // How many people receive the target with these roles (for the line in the form).
    case 'ontvangers': {
        if (!maandtarget_mag_beheren()) respond(['error' => 'Only the chair can post, edit or delete monthly targets.'], 403);
        $rollen = array_filter(array_map('trim', explode(',', (string)($_GET['rollen'] ?? ''))), static function ($r) { return array_key_exists($r, ROLES); });
        $lijst = maandtarget_ontvangers($rollen);
        respond(['aantal' => count($lijst), 'metMail' => count(array_filter(array_column($lijst, 'email'), 'strlen'))]);
        break;
    }

    // All members for the forwarding dialog, with per person whether they already received the target or are new for its roles.
    case 'personen': {
        if (!maandtarget_mag_beheren()) respond(['error' => 'Only the chair can post, edit or delete monthly targets.'], 403);
        $t = maandtarget_zoek((string)($_GET['id'] ?? ''));
        if (!$t) respond(['error' => 'This target no longer exists.'], 404);
        respond(['personen' => maandtarget_personen_lijst($t), 'mailAan' => defined('SMTP_HOST') && SMTP_HOST !== '']);
        break;
    }

    // Write actions for the chair only; sending e-mail is limited to 12 times per hour.
    case 'aanmaken': {
        if (!maandtarget_mag_beheren()) respond(['error' => 'Only the chair can post, edit or delete monthly targets.'], 403);
        if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') === 0) {
            respond(['error' => sprintf('The files are too large together for this server (at most %s per save). Choose fewer or smaller files.', (string)ini_get('post_max_size'))], 413);
        }
        $in = maandtarget_invoer();
        $versturen = !array_key_exists('versturen', $in) || !empty($in['versturen']);
        if ($versturen && !maandtarget_mag_mailen()) respond(['error' => 'A lot of e-mails were sent recently. Try again in an hour.'], 429);
        $r = maandtarget_maak($in, maandtarget_uploads(), $versturen);
        if (!$r['fout']) maandtarget_telt_mail($r['verzending']);
        maandtarget_antwoord($r);
        break;
    }

    case 'bijwerken': {
        if (!maandtarget_mag_beheren()) respond(['error' => 'Only the chair can post, edit or delete monthly targets.'], 403);
        if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') === 0) {
            respond(['error' => sprintf('The files are too large together for this server (at most %s per save). Choose fewer or smaller files.', (string)ini_get('post_max_size'))], 413);
        }
        $in = maandtarget_invoer();
        $opnieuw = !empty($in['opnieuwVersturen']);
        if ($opnieuw && !maandtarget_mag_mailen()) respond(['error' => 'A lot of e-mails were sent recently. Try again in an hour.'], 429);
        $r = maandtarget_wijzig((string)($in['id'] ?? ''), $in, maandtarget_uploads(), is_array($in['verwijderBijlagen'] ?? null) ? $in['verwijderBijlagen'] : [], $opnieuw);
        if (!$r['fout']) maandtarget_telt_mail($r['verzending']);
        maandtarget_antwoord($r);
        break;
    }

    case 'verwijderen': {
        if (!maandtarget_mag_beheren()) respond(['error' => 'Only the chair can post, edit or delete monthly targets.'], 403);
        $in = maandtarget_invoer();
        $r = maandtarget_verwijder((string)($in['id'] ?? ''));
        if ($r['fout']) respond(['error' => $r['fout']], $r['code']);
        respond(['ok' => true]);
        break;
    }

    case 'versturen': {
        if (!maandtarget_mag_beheren()) respond(['error' => 'Only the chair can post, edit or delete monthly targets.'], 403);
        if (!maandtarget_mag_mailen()) respond(['error' => 'A lot of e-mails were sent recently. Try again in an hour.'], 429);
        $in = maandtarget_invoer();
        $t = maandtarget_zoek((string)($in['id'] ?? ''));
        if (!$t) respond(['error' => 'This target no longer exists.'], 404);
        $soort = (string)($in['soort'] ?? '');
        if (!in_array($soort, MAANDTARGET_SOORTEN, true)) $soort = empty($t['mail']) ? 'nieuw' : 'herinnering';
        $verzending = maandtarget_verstuur($t['id'], $soort);
        maandtarget_telt_mail($verzending);
        respond(['ok' => true, 'target' => maandtarget_publiek(maandtarget_zoek($t['id'])), 'verzending' => $verzending]);
        break;
    }

    // Forward to chosen people: portal message and e-mail with the attachments. POST only, with the same mail limit as sending.
    case 'versturen_personen': {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); respond(['error' => 'This action requires a POST request.'], 405); }
        if (!maandtarget_mag_beheren()) respond(['error' => 'Only the chair can post, edit or delete monthly targets.'], 403);
        $in = maandtarget_invoer();
        $t = maandtarget_zoek((string)($in['id'] ?? ''));
        if (!$t) respond(['error' => 'This target no longer exists.'], 404);
        $ids = array_values(array_unique(array_filter(is_array($in['personen'] ?? null) ? $in['personen'] : [], static function ($x) { return is_string($x) && $x !== ''; })));
        if (!$ids) respond(['error' => 'Choose at least one person.'], 400);
        if (count($ids) > MAANDTARGET_PERSONEN_MAX) respond(['error' => sprintf('You can forward a target to at most %d people at once.', MAANDTARGET_PERSONEN_MAX)], 400);
        if (!maandtarget_mag_mailen()) respond(['error' => 'A lot of e-mails were sent recently. Try again in an hour.'], 429);
        $verzending = maandtarget_verstuur_naar($t['id'], $ids);
        if (!$verzending) respond(['error' => 'Choose at least one person.'], 400);
        maandtarget_telt_mail($verzending);
        respond(['ok' => true, 'target' => maandtarget_publiek(maandtarget_zoek($t['id'])), 'verzending' => $verzending]);
        break;
    }

    default:
        respond(['error' => 'Unknown action.'], 400);
}
