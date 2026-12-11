<?php
// API voor de maandelijkse targets: lezen voor iedereen die is ingelogd; plaatsen, wijzigen, verwijderen en versturen alleen voor de voorzitter.
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
module_bewaak_api('targets'); // Bewaker: staat het onderdeel uit (IT-Instellingen), dan werkt deze API niet.
require_once __DIR__ . '/lib_maandtargets.php';

$action = $_GET['action'] ?? '';
require_login();

// Bijlage tonen of downloaden (iedereen die is ingelogd).
if ($action === 'bijlage') {
    $t = maandtarget_zoek((string)($_GET['id'] ?? ''));
    $b = $t ? maandtarget_bijlage_zoek($t, (string)($_GET['b'] ?? '')) : null;
    if (!$b) { http_response_code(404); exit; }
    maandtarget_bijlage_stream($b, empty($_GET['dl']));
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Invoer is JSON, of multipart met een veld data (JSON) en bestanden voor de bijlagen.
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

    // Alles voor het scherm in een keer; de rollenlijst met aantallen alleen voor de voorzitter.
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
            $uit['standaardRol'] = 'lid';
            $uit['mailAan'] = defined('SMTP_HOST') && SMTP_HOST !== '';
        }
        respond($uit);
        break;
    }

    case 'log': {
        respond(['log' => maandtargets_log_lijst((int)($_GET['limiet'] ?? 300))]);
        break;
    }

    // Hoeveel mensen krijgen de target bij deze rollen (voor de regel in het formulier).
    case 'ontvangers': {
        if (!maandtarget_mag_beheren()) respond(['error' => 'Alleen de voorzitter kan maandelijkse targets plaatsen, wijzigen of verwijderen.'], 403);
        $rollen = array_filter(array_map('trim', explode(',', (string)($_GET['rollen'] ?? ''))), static function ($r) { return array_key_exists($r, ROLES); });
        $lijst = maandtarget_ontvangers($rollen);
        respond(['aantal' => count($lijst), 'metMail' => count(array_filter(array_column($lijst, 'email'), 'strlen'))]);
        break;
    }

    // Alle leden voor het nastuurvenster, met per persoon of hij de target al kreeg of nieuw is voor de rollen van de target.
    case 'personen': {
        if (!maandtarget_mag_beheren()) respond(['error' => 'Alleen de voorzitter kan maandelijkse targets plaatsen, wijzigen of verwijderen.'], 403);
        $t = maandtarget_zoek((string)($_GET['id'] ?? ''));
        if (!$t) respond(['error' => 'Deze target bestaat niet (meer).'], 404);
        respond(['personen' => maandtarget_personen_lijst($t), 'mailAan' => defined('SMTP_HOST') && SMTP_HOST !== '']);
        break;
    }

    // Schrijfacties alleen voor de voorzitter; mail versturen is begrensd tot 12 keer per uur.
    case 'aanmaken': {
        if (!maandtarget_mag_beheren()) respond(['error' => 'Alleen de voorzitter kan maandelijkse targets plaatsen, wijzigen of verwijderen.'], 403);
        if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') === 0) {
            respond(['error' => sprintf('De bestanden zijn samen te groot voor deze server (maximaal %s per keer opslaan). Kies minder of kleinere bestanden.', (string)ini_get('post_max_size'))], 413);
        }
        $in = maandtarget_invoer();
        $versturen = !array_key_exists('versturen', $in) || !empty($in['versturen']);
        if ($versturen && !maandtarget_mag_mailen()) respond(['error' => 'Er zijn de laatste tijd veel e-mails verstuurd. Probeer het over een uur opnieuw.'], 429);
        $r = maandtarget_maak($in, maandtarget_uploads(), $versturen);
        if (!$r['fout']) maandtarget_telt_mail($r['verzending']);
        maandtarget_antwoord($r);
        break;
    }

    case 'bijwerken': {
        if (!maandtarget_mag_beheren()) respond(['error' => 'Alleen de voorzitter kan maandelijkse targets plaatsen, wijzigen of verwijderen.'], 403);
        if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') === 0) {
            respond(['error' => sprintf('De bestanden zijn samen te groot voor deze server (maximaal %s per keer opslaan). Kies minder of kleinere bestanden.', (string)ini_get('post_max_size'))], 413);
        }
        $in = maandtarget_invoer();
        $opnieuw = !empty($in['opnieuwVersturen']);
        if ($opnieuw && !maandtarget_mag_mailen()) respond(['error' => 'Er zijn de laatste tijd veel e-mails verstuurd. Probeer het over een uur opnieuw.'], 429);
        $r = maandtarget_wijzig((string)($in['id'] ?? ''), $in, maandtarget_uploads(), is_array($in['verwijderBijlagen'] ?? null) ? $in['verwijderBijlagen'] : [], $opnieuw);
        if (!$r['fout']) maandtarget_telt_mail($r['verzending']);
        maandtarget_antwoord($r);
        break;
    }

    case 'verwijderen': {
        if (!maandtarget_mag_beheren()) respond(['error' => 'Alleen de voorzitter kan maandelijkse targets plaatsen, wijzigen of verwijderen.'], 403);
        $in = maandtarget_invoer();
        $r = maandtarget_verwijder((string)($in['id'] ?? ''));
        if ($r['fout']) respond(['error' => $r['fout']], $r['code']);
        respond(['ok' => true]);
        break;
    }

    case 'versturen': {
        if (!maandtarget_mag_beheren()) respond(['error' => 'Alleen de voorzitter kan maandelijkse targets plaatsen, wijzigen of verwijderen.'], 403);
        if (!maandtarget_mag_mailen()) respond(['error' => 'Er zijn de laatste tijd veel e-mails verstuurd. Probeer het over een uur opnieuw.'], 429);
        $in = maandtarget_invoer();
        $t = maandtarget_zoek((string)($in['id'] ?? ''));
        if (!$t) respond(['error' => 'Deze target bestaat niet (meer).'], 404);
        $soort = (string)($in['soort'] ?? '');
        if (!in_array($soort, MAANDTARGET_SOORTEN, true)) $soort = empty($t['mail']) ? 'nieuw' : 'herinnering';
        $verzending = maandtarget_verstuur($t['id'], $soort);
        maandtarget_telt_mail($verzending);
        respond(['ok' => true, 'target' => maandtarget_publiek(maandtarget_zoek($t['id'])), 'verzending' => $verzending]);
        break;
    }

    // Nasturen aan gekozen personen: bericht in het portaal en e-mail met de bijlagen. Alleen via POST en met dezelfde mailbegrenzing als versturen.
    case 'versturen_personen': {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); respond(['error' => 'Deze actie vereist een POST-aanvraag.'], 405); }
        if (!maandtarget_mag_beheren()) respond(['error' => 'Alleen de voorzitter kan maandelijkse targets plaatsen, wijzigen of verwijderen.'], 403);
        $in = maandtarget_invoer();
        $t = maandtarget_zoek((string)($in['id'] ?? ''));
        if (!$t) respond(['error' => 'Deze target bestaat niet (meer).'], 404);
        $ids = array_values(array_unique(array_filter(is_array($in['personen'] ?? null) ? $in['personen'] : [], static function ($x) { return is_string($x) && $x !== ''; })));
        if (!$ids) respond(['error' => 'Kies minstens één persoon.'], 400);
        if (count($ids) > MAANDTARGET_PERSONEN_MAX) respond(['error' => sprintf('Je kunt een target aan maximaal %d personen tegelijk nasturen.', MAANDTARGET_PERSONEN_MAX)], 400);
        if (!maandtarget_mag_mailen()) respond(['error' => 'Er zijn de laatste tijd veel e-mails verstuurd. Probeer het over een uur opnieuw.'], 429);
        $verzending = maandtarget_verstuur_naar($t['id'], $ids);
        if (!$verzending) respond(['error' => 'Kies minstens één persoon.'], 400);
        maandtarget_telt_mail($verzending);
        respond(['ok' => true, 'target' => maandtarget_publiek(maandtarget_zoek($t['id'])), 'verzending' => $verzending]);
        break;
    }

    default:
        respond(['error' => 'Onbekende actie.'], 400);
}
