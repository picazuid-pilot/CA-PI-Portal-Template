<?php
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();
require_once __DIR__ . '/lib_mail.php';

$action = $_GET['action'] ?? '';
const MAIL_BOUW_ROLLEN = ['admin', 'voorzitter', 'media_coordinator', 'social_media_coordinator'];

function mail_mag_bouwen() { return heeft_rol(MAIL_BOUW_ROLLEN); }
function mail_mag_instellen() { return heeft_vaste_it(); }
function mail_eis_bouwen() { if (!mail_mag_bouwen()) respond(['error' => 'Alleen de coördinatoren, de voorzitter en IT mogen e-mailcampagnes bouwen.'], 403); }
function mail_eis_instellen() { if (!mail_mag_instellen()) respond(['error' => 'Alleen IT mag de Laposta-koppeling instellen.'], 403); }

function mail_instellingen_lees() {
    $i = read_json(mail_instellingen_pad(), []);
    return [
        'afzenderNaam' => mail_een_regel($i['afzenderNaam'] ?? '', 100),
        'afzenderEmail' => (string)($i['afzenderEmail'] ?? ''),
        'antwoordEmail' => (string)($i['antwoordEmail'] ?? ''),
        'standaardLijsten' => array_values(array_filter(array_map('strval', (array)($i['standaardLijsten'] ?? [])))),
    ];
}

/** Uitvoertijd controleren; geeft [datum, tijd] of een foutmelding terug. */
function mail_tijd_schoon($datum, $tijd) {
    $datum = trim((string)$datum); $tijd = trim((string)$tijd);
    if ($datum === '' && $tijd === '') return ['', '', null];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum) || !checkdate((int)substr($datum, 5, 2), (int)substr($datum, 8, 2), (int)substr($datum, 0, 4))) return ['', '', 'Kies een geldige uitvoerdatum.'];
    if ($tijd === '') $tijd = '09:00';
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $tijd)) return ['', '', 'Kies een geldige uitvoertijd (uu:mm).'];
    return [$datum, $tijd, null];
}

function mail_velden_uit_invoer($in, $bestaand) {
    $m = $bestaand;
    $m['naam'] = mail_een_regel($in['naam'] ?? ($bestaand['naam'] ?? ''), 120);
    $m['onderwerp'] = mail_een_regel($in['onderwerp'] ?? ($bestaand['onderwerp'] ?? ''), 150);
    $m['voorbeeldtekst'] = mail_een_regel($in['voorbeeldtekst'] ?? ($bestaand['voorbeeldtekst'] ?? ''), 150);
    $m['huisstijl'] = mail_huisstijl_schoon($in['huisstijl'] ?? ($bestaand['huisstijl'] ?? []));
    $m['blokken'] = mail_blokken_schoon($in['blokken'] ?? ($bestaand['blokken'] ?? []));
    $lijsten = [];
    foreach ((array)($in['lijsten'] ?? ($bestaand['lijsten'] ?? [])) as $l) { $l = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$l); if ($l !== '') $lijsten[] = $l; }
    $m['lijsten'] = array_slice(array_values(array_unique($lijsten)), 0, 10);
    return $m;
}

switch ($action) {

    case 'mail_list': {
        mail_eis_bouwen();
        $uit = [];
        foreach (mail_alle() as $m) {
            $uit[] = ['id' => $m['id'], 'naam' => $m['naam'], 'onderwerp' => $m['onderwerp'] ?? '', 'status' => $m['status'] ?? 'concept',
                'uitvoerDatum' => $m['uitvoerDatum'] ?? '', 'uitvoerTijd' => $m['uitvoerTijd'] ?? '', 'campagneId' => $m['campagneId'] ?? null,
                'updatedAt' => $m['updatedAt'] ?? 0, 'createdByNaam' => $m['createdByNaam'] ?? ''];
        }
        respond(['mails' => $uit, 'laposta' => laposta_sleutel() !== '']);
        break;
    }

    case 'mail_get': {
        mail_eis_bouwen();
        $m = mail_lees($_GET['id'] ?? '');
        if (!$m) respond(['error' => 'E-mailcampagne niet gevonden.'], 404);
        respond(['mail' => $m, 'instellingen' => mail_instellingen_lees(), 'lapostaGekoppeld' => laposta_sleutel() !== '']);
        break;
    }

    case 'mail_nieuw_defaults': {
        mail_eis_bouwen();
        respond(['huisstijl' => mail_huisstijl_schoon([]), 'instellingen' => mail_instellingen_lees(), 'lapostaGekoppeld' => laposta_sleutel() !== '',
            'lettertypen' => array_keys(MAIL_LETTERTYPES), 'netwerken' => MAIL_NETWERKEN]);
        break;
    }

    case 'mail_create': {
        mail_eis_bouwen();
        $in = json_input();
        $m = mail_velden_uit_invoer($in, []);
        if ($m['naam'] === '') respond(['error' => 'Geef de e-mailcampagne een naam.'], 400);
        [$d, $t, $fout] = mail_tijd_schoon($in['uitvoerDatum'] ?? '', $in['uitvoerTijd'] ?? '');
        if ($fout) respond(['error' => $fout], 400);
        $m += ['id' => uuid(), 'status' => 'concept', 'uitvoerDatum' => $d, 'uitvoerTijd' => $t, 'lapostaCampaignId' => null,
            'campagneId' => null, 'createdAt' => time() * 1000, 'createdBy' => current_user_slug(), 'createdByNaam' => $_SESSION['user_name'] ?? current_user_slug()];
        $m['updatedAt'] = time() * 1000;
        // Optionele koppeling aan een bestaande campagne (nog niet in de UI gebruikt).
        $cid = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($in['campagneId'] ?? ''));
        if ($cid !== '' && is_file(DATA_DIR . '/campagnes/' . $cid . '.json')) $m['campagneId'] = $cid;
        write_json(mail_pad($m['id']), $m);
        respond(['mail' => $m], 201);
        break;
    }

    case 'mail_update': {
        mail_eis_bouwen();
        $m = mail_lees($_GET['id'] ?? '');
        if (!$m) respond(['error' => 'E-mailcampagne niet gevonden.'], 404);
        if (in_array($m['status'] ?? 'concept', ['ingepland', 'verzonden'], true)) respond(['error' => 'Deze e-mail staat al ingepland of is verzonden in Laposta en kan hier niet meer gewijzigd worden.'], 409);
        $in = json_input();
        $m = mail_velden_uit_invoer($in, $m);
        if ($m['naam'] === '') respond(['error' => 'Geef de e-mailcampagne een naam.'], 400);
        [$d, $t, $fout] = mail_tijd_schoon($in['uitvoerDatum'] ?? ($m['uitvoerDatum'] ?? ''), $in['uitvoerTijd'] ?? ($m['uitvoerTijd'] ?? ''));
        if ($fout) respond(['error' => $fout], 400);
        $m['uitvoerDatum'] = $d; $m['uitvoerTijd'] = $t;
        $m['updatedAt'] = time() * 1000;
        write_json(mail_pad($m['id']), $m);
        respond(['mail' => $m]);
        break;
    }

    case 'mail_delete': {
        mail_eis_bouwen();
        $m = mail_lees($_GET['id'] ?? '');
        if (!$m) respond(['error' => 'E-mailcampagne niet gevonden.'], 404);
        if (in_array($m['status'] ?? 'concept', ['ingepland', 'verzonden'], true)) respond(['error' => 'Een ingeplande of verzonden e-mail kan hier niet worden verwijderd; trek hem eerst in via Laposta.'], 409);
        @unlink(mail_pad($m['id']));
        respond(['ok' => true]);
        break;
    }

    // Voorbeeld van wat er in het bouwscherm staat (nog niet opgeslagen); output is volledig opgeschoond.
    case 'mail_preview_render': {
        mail_eis_bouwen();
        $in = json_input();
        $m = mail_velden_uit_invoer($in, []);
        respond(['html' => mail_render($m)]);
        break;
    }

    case 'mail_afbeelding_upload': {
        mail_eis_bouwen();
        $f = $_FILES['bestand'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) respond(['error' => 'Upload mislukt.'], 400);
        if ($f['size'] > 5 * 1024 * 1024) respond(['error' => 'Afbeelding is groter dan 5 MB.'], 400);
        $info = @getimagesize($f['tmp_name']);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
        if (!$ext) respond(['error' => 'Alleen JPG, PNG, GIF of WebP.'], 400);
        $dir = mail_afbeeldingen_dir();
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $naam = bin2hex(random_bytes(16)) . '.' . $ext;
        $ok = is_uploaded_file($f['tmp_name']) ? move_uploaded_file($f['tmp_name'], $dir . '/' . $naam) : @rename($f['tmp_name'], $dir . '/' . $naam);
        if (!$ok) respond(['error' => 'Opslaan van de afbeelding is mislukt.'], 500);
        respond(['src' => 'mail_afbeeldingen/' . $naam], 201);
        break;
    }

    // ---- C.A.-logo's uit de logo-finder (catalogus + import) ----------------------------------

    case 'mail_logos': {
        mail_eis_bouwen();
        respond(['logos' => mail_logo_catalogus(), 'miniatuurBasis' => mail_logo_basis() . 'thumbnail/']);
        break;
    }

    case 'mail_logo_importeren': {
        mail_eis_bouwen();
        if (!rate_limit_toegestaan('mail_logo_' . current_user_slug(), 30, 600)) respond(['error' => 'Even rustig aan — probeer het over een paar minuten opnieuw.'], 429);
        rate_limit_registreer('mail_logo_' . current_user_slug());
        $in = json_input();
        [$src, $fout] = mail_logo_importeren((string)($in['naam'] ?? ''));
        if ($fout) respond(['error' => $fout], 502);
        respond(['src' => $src]);
        break;
    }

    // ---- Laposta-koppeling (instellingen: alleen IT) ----------------------------------

    case 'mail_instellingen_get': {
        mail_eis_bouwen();
        respond(['instellingen' => mail_instellingen_lees(), 'sleutelAanwezig' => laposta_sleutel() !== '', 'sleutelInConfig' => defined('LAPOSTA_API_KEY') && LAPOSTA_API_KEY !== '', 'magInstellen' => mail_mag_instellen()]);
        break;
    }

    case 'mail_instellingen_update': {
        mail_eis_bouwen();
        mail_eis_instellen();
        $in = json_input();
        $i = read_json(mail_instellingen_pad(), []);
        $email = trim((string)($in['afzenderEmail'] ?? ($i['afzenderEmail'] ?? '')));
        $antw = trim((string)($in['antwoordEmail'] ?? ($i['antwoordEmail'] ?? '')));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) respond(['error' => 'Het afzenderadres is geen geldig e-mailadres.'], 400);
        if ($antw !== '' && !filter_var($antw, FILTER_VALIDATE_EMAIL)) respond(['error' => 'Het antwoordadres is geen geldig e-mailadres.'], 400);
        $i['afzenderNaam'] = mail_een_regel($in['afzenderNaam'] ?? ($i['afzenderNaam'] ?? ''), 100);
        $i['afzenderEmail'] = $email;
        $i['antwoordEmail'] = $antw;
        if (isset($in['standaardLijsten'])) $i['standaardLijsten'] = array_values(array_filter(array_map(fn($l) => preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$l), (array)$in['standaardLijsten'])));
        // De sleutel wordt alleen overschreven als er een nieuwe is ingevuld; leeg laten = ongewijzigd, "wissen" = verwijderen.
        $nieuw = trim((string)($in['lapostaSleutel'] ?? ''));
        if (!empty($in['sleutelWissen'])) laposta_sleutel_opslaan('');
        elseif ($nieuw !== '') {
            if (!preg_match('/^[A-Za-z0-9_\-]{8,100}$/', $nieuw)) respond(['error' => 'Dit lijkt geen geldige Laposta API-sleutel.'], 400);
            if (!laposta_sleutel_opslaan($nieuw)) respond(['error' => 'De API-sleutel kon niet worden opgeslagen (schrijfrechten op data/?).'], 500);
        }
        unset($i['lapostaSleutel']);
        write_json(mail_instellingen_pad(), $i);
        respond(['ok' => true, 'sleutelAanwezig' => laposta_sleutel() !== '']);
        break;
    }

    // Test of de sleutel werkt + de lijsten ophalen om uit te kiezen.
    case 'mail_lijsten': {
        mail_eis_bouwen();
        if (!rate_limit_toegestaan('mail_laposta_' . current_user_slug(), 30, 600)) respond(['error' => 'Even rustig aan — probeer het over een paar minuten opnieuw.'], 429);
        rate_limit_registreer('mail_laposta_' . current_user_slug());
        [$st, $json, $fout] = laposta_aanroep('GET', '/list');
        if ($fout) respond(['error' => $fout], $st >= 400 ? 502 : 503);
        $lijsten = [];
        foreach ($json['data'] ?? [] as $r) {
            $l = $r['list'] ?? [];
            if (!empty($l['list_id'])) $lijsten[] = ['id' => $l['list_id'], 'naam' => $l['name'] ?? $l['list_id'], 'aantal' => (int)($l['members']['active_count'] ?? $l['members']['active'] ?? 0)];
        }
        respond(['lijsten' => $lijsten]);
        break;
    }

    // ---- Versturen / doorzetten --------------------------------------------------------

    case 'mail_testmail_versturen': {
        mail_eis_bouwen();
        $in = json_input();
        if (!rate_limit_toegestaan('mail_test_' . current_user_slug(), 10, 3600)) respond(['error' => 'Maximaal 10 testmails per uur.'], 429);
        $m = mail_velden_uit_invoer($in, []);
        $naar = (string)($_SESSION['user_id'] ?? '');
        if (!filter_var($naar, FILTER_VALIDATE_EMAIL)) respond(['error' => 'Je account heeft geen geldig e-mailadres.'], 400);
        rate_limit_registreer('mail_test_' . current_user_slug());
        // Testmail gaat altijd alleen naar jezelf, via de eigen mailserver van het portaal (niet via Laposta).
        $ok = smtp_send($naar, '[TEST] ' . ($m['onderwerp'] ?: $m['naam']), mail_render($m), true);
        if (!$ok) respond(['error' => 'De testmail kon niet verstuurd worden. Gebruik anders het voorbeeld in het scherm.'], 502);
        respond(['ok' => true, 'naar' => $naar]);
        break;
    }

    case 'mail_doorzetten': {
        mail_eis_bouwen();
        $m = mail_lees($_GET['id'] ?? '');
        if (!$m) respond(['error' => 'E-mailcampagne niet gevonden.'], 404);
        if (in_array($m['status'] ?? 'concept', ['ingepland', 'verzonden'], true)) respond(['error' => 'Deze e-mail is al doorgezet naar Laposta.'], 409);
        if (laposta_sleutel() === '') respond(['error' => 'Laposta is nog niet gekoppeld. Vraag IT om de API-sleutel in te stellen.'], 400);
        $inst = mail_instellingen_lees();
        $in = json_input();
        $plan = !empty($in['inplannen']);
        if ($m['onderwerp'] === '') respond(['error' => 'Vul eerst een onderwerp in.'], 400);
        if (!$m['blokken']) respond(['error' => 'De e-mail is nog leeg.'], 400);
        if (!$m['lijsten']) respond(['error' => 'Kies minstens één ontvangerslijst.'], 400);
        if ($inst['afzenderEmail'] === '' || $inst['afzenderNaam'] === '') respond(['error' => 'Afzendernaam en -adres zijn nog niet ingesteld (IT).'], 400);
        $dt = null;
        if ($plan) {
            if (($m['uitvoerDatum'] ?? '') === '') respond(['error' => 'Kies eerst een uitvoerdatum en -tijd.'], 400);
            $dt = laposta_tijdstip($m['uitvoerDatum'], $m['uitvoerTijd'] ?: '09:00');
            if (!$dt || $dt->getTimestamp() < time() + 600) respond(['error' => 'De uitvoertijd moet minstens 10 minuten in de toekomst liggen.'], 400);
        }
        if (!rate_limit_toegestaan('mail_laposta_' . current_user_slug(), 30, 600)) respond(['error' => 'Even rustig aan — probeer het over een paar minuten opnieuw.'], 429);
        rate_limit_registreer('mail_laposta_' . current_user_slug());

        $velden = ['name' => $m['naam'], 'subject' => $m['onderwerp'], 'from' => ['name' => $inst['afzenderNaam'], 'email' => $inst['afzenderEmail']], 'list_ids' => $m['lijsten']];
        if ($m['voorbeeldtekst'] !== '') $velden['previewtext'] = $m['voorbeeldtekst'];
        if ($inst['antwoordEmail'] !== '') $velden['reply_to'] = $inst['antwoordEmail'];
        $lid = $m['lapostaCampaignId'] ?? null;
        if ($lid) {
            [$st, $json, $fout] = laposta_aanroep('POST', '/campaign/' . rawurlencode($lid), $velden);
        } else {
            $velden['type'] = 'regular';
            [$st, $json, $fout] = laposta_aanroep('POST', '/campaign', $velden);
            if (!$fout) {
                $lid = $json['campaign']['campaign_id'] ?? null;
                if (!$lid) $fout = 'Laposta gaf geen campagne-nummer terug.';
                else { $m['lapostaCampaignId'] = $lid; write_json(mail_pad($m['id']), $m); }
            }
        }
        if ($fout) respond(['error' => 'Laposta: ' . $fout], 502);

        [$st, $json, $fout] = laposta_aanroep('POST', '/campaign/' . rawurlencode($lid) . '/content', ['html' => mail_render($m), 'inline_css' => 'true']);
        if ($fout) respond(['error' => 'Laposta (inhoud): ' . $fout], 502);
        $meldingen = [];
        foreach ((array)($json['campaign']['report'] ?? $json['report'] ?? []) as $r) { if (is_string($r)) $meldingen[] = $r; elseif (is_array($r) && !empty($r['message'])) $meldingen[] = (string)$r['message']; }

        $m['status'] = 'doorgezet';
        if ($plan) {
            [$st, $json, $fout] = laposta_aanroep('POST', '/campaign/' . rawurlencode($lid) . '/action/schedule', ['delivery_requested' => $dt->format('Y-m-d H:i:s')]);
            if ($fout) {
                $m['updatedAt'] = time() * 1000; write_json(mail_pad($m['id']), $m);
                respond(['error' => 'De e-mail staat als concept in Laposta, maar inplannen lukte niet: ' . $fout, 'mail' => $m], 502);
            }
            $m['status'] = 'ingepland';
        }
        $m['doorgezetOp'] = time() * 1000;
        $m['doorgezetDoor'] = $_SESSION['user_name'] ?? current_user_slug();
        $m['updatedAt'] = time() * 1000;
        write_json(mail_pad($m['id']), $m);
        respond(['mail' => $m, 'meldingen' => $meldingen]);
        break;
    }

    default:
        respond(['error' => 'Onbekende actie.'], 404);
}
