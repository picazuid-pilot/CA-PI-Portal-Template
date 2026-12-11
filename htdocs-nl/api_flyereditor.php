<?php
// Flyer-editor: C.A.-logo's ophalen voor gebruik op de canvas. Voor elke ingelogde gebruiker (de editor verstuurt niets).
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/lib_mail.php';
require_once __DIR__ . '/lib_flyer.php';
require_once __DIR__ . '/lib_modules.php';

$action = $_GET['action'] ?? '';
// Gastlinks: mensen buiten het comité kunnen de flyer-editor gebruiken zonder account. De link bevat een geheim (128 bits, willekeurig); op de server staat alleen de hash ervan, dus een lek van data/ geeft geen werkende links. Een gast kan niets anders dan logo's en Pixabay-afbeeldingen ophalen; het ontwerp blijft in de browser van de gast.
$gast = null;
if (isset($_GET['gast'])) {
    header('Cache-Control: no-store');
    [$gast, $gastCode] = module_aan('campagnes') ? flyer_gast_controle((string)$_GET['gast']) : [null, 403]; // Staat Campagnes uit, dan werken ook de gastlinks niet: een gast ziet dezelfde neutrale melding als bij een ongeldige link, en de link wordt niet eens meegeteld.
    if (!$gast) respond(['error' => 'Deze gastlink is niet (meer) geldig.'], $gastCode === 429 ? 429 : 403);
    if (!in_array($action, FLYER_GAST_ACTIES, true)) respond(['error' => 'Dit kan niet met een gastlink.'], 403);
} else {
    require_login();
    module_bewaak_api('campagnes'); // Bewaker: staat het onderdeel uit (IT-Instellingen), dan werkt deze API niet.
}
$wie = $gast ? 'g' . substr($gast['hash'], 0, 12) : current_user_slug();      // Teller voor de beperkingen: ingelogde gebruiker, of de gastlink (alleen een stuk van de hash)

switch ($action) {

    // Catalogus van de officiële logo's (zelfde lijst als de e-mailbouwer).
    case 'logos': {
        respond(['logos' => mail_logo_catalogus(), 'miniatuurBasis' => mail_logo_basis() . 'thumbnail/']);
        break;
    }

    // Haalt het logo op in de oorspronkelijke grootte (max. 3000 px breed) en geeft een adres op deze site terug, zodat het canvas niet "besmet" raakt en exporteren blijft werken.
    case 'logo_importeren': {
        if (!rate_limit_toegestaan('flyer_logo_' . $wie, 40, 600) || !rate_limit_toegestaan('flyer_logo_ip_' . klant_ip(), 120, 600)) respond(['error' => 'Even rustig aan — probeer het over een paar minuten opnieuw.'], 429);
        rate_limit_registreer('flyer_logo_' . $wie);
        rate_limit_registreer('flyer_logo_ip_' . klant_ip());
        $in = json_input();
        [$src, $fout] = mail_logo_importeren((string)($in['naam'] ?? ''), 0);
        if ($fout) respond(['error' => $fout], 502);
        respond(['src' => $src]);
        break;
    }

    // Is Pixabay gekoppeld? (De sleutel zelf wordt nooit teruggegeven.)
    case 'pixabay_status': {
        respond(['gekoppeld' => pixabay_sleutel() !== '', 'inConfig' => pixabay_sleutel_in_config(), 'beheer' => !$gast && heeft_vaste_it()]);
        break;
    }

    // Zoeken (24 uur gecachet).
    case 'pixabay_zoeken': {
        if (!rate_limit_toegestaan('flyer_px_' . $wie, 60, 600) || !rate_limit_toegestaan('flyer_px_ip_' . klant_ip(), 120, 600)) respond(['error' => 'Even rustig aan — probeer het over een paar minuten opnieuw.'], 429);
        rate_limit_registreer('flyer_px_' . $wie);
        rate_limit_registreer('flyer_px_ip_' . klant_ip());
        [$res, $fout, $code] = pixabay_zoeken((string)($_GET['q'] ?? ''), (string)($_GET['type'] ?? 'all'), (int)($_GET['pagina'] ?? 1));
        if ($fout) respond(['error' => $fout], $code);
        respond($res);
        break;
    }

    // Eén afbeelding ophalen op nummer (max. 1280 px breed) en als data-URL teruggeven.
    case 'pixabay_importeren': {
        if (!rate_limit_toegestaan('flyer_pxi_' . $wie, 40, 600) || !rate_limit_toegestaan('flyer_pxi_ip_' . klant_ip(), 80, 600)) respond(['error' => 'Even rustig aan — probeer het over een paar minuten opnieuw.'], 429);
        rate_limit_registreer('flyer_pxi_' . $wie);
        rate_limit_registreer('flyer_pxi_ip_' . klant_ip());
        $in = json_input();
        [$res, $fout, $code] = pixabay_afbeelding((int)($in['id'] ?? 0));
        if ($fout) respond(['error' => $fout], $code);
        respond($res);
        break;
    }

    // Sleutel instellen of wissen (alleen vaste IT); de sleutel wordt eerst met een proefaanvraag gecontroleerd.
    case 'pixabay_instellingen_bijwerken': {
        if (!heeft_vaste_it()) respond(['error' => 'Alleen IT mag de Pixabay-koppeling instellen.'], 403);
        $in = json_input();
        if (!empty($in['wissen'])) {
            if (pixabay_sleutel_in_config()) respond(['error' => 'Alleen IT mag de Pixabay-koppeling instellen.'], 400);
            pixabay_sleutel_opslaan('');
        } else {
            $nieuw = trim((string)($in['sleutel'] ?? ''));
            if (!pixabay_sleutel_geldig($nieuw)) respond(['error' => 'Dit lijkt geen geldige Pixabay API-sleutel.'], 400);
            [$st, $json, $fout] = pixabay_aanroep(['q' => 'sky', 'per_page' => 3], $nieuw);
            if ($fout) respond(['error' => $fout], $st === 400 ? 400 : 502);
            if (!pixabay_sleutel_opslaan($nieuw)) respond(['error' => 'De API-sleutel kon niet worden opgeslagen (schrijfrechten op data/?).'], 500);
        }
        respond(['ok' => true, 'gekoppeld' => pixabay_sleutel() !== '', 'inConfig' => pixabay_sleutel_in_config()]);
        break;
    }

    // Gastlinks: lijst (zonder geheimen), aanmaken (geheim wordt één keer getoond), intrekken en verwijderen.
    case 'gastlink_lijst': {
        if (!flyer_gast_mag_aanmaken()) respond(['error' => 'Gastlinks maak je met je eigen portaalaccount; met dit account kan dat niet.'], 403);
        $alles = flyer_gast_mag_beheren();
        respond(['links' => flyer_gast_lijst($alles), 'max' => FLYER_GAST_MAX, 'maxEigen' => $alles ? null : FLYER_GAST_MAX_EIGEN, 'alles' => $alles]);
        break;
    }
    case 'gastlink_aanmaken': {
        if (!flyer_gast_mag_aanmaken()) respond(['error' => 'Gastlinks maak je met je eigen portaalaccount; met dit account kan dat niet.'], 403);
        $in = json_input();
        [$res, $fout, $code] = flyer_gast_maak($in['label'] ?? '', $in['dagen'] ?? 30);
        if ($fout) respond(['error' => $fout], $code);
        respond($res, 201);
        break;
    }
    case 'gastlink_intrekken': {
        if (!flyer_gast_mag_aanmaken()) respond(['error' => 'Gastlinks maak je met je eigen portaalaccount; met dit account kan dat niet.'], 403);
        [$ok, $fout, $code] = flyer_gast_intrek((string)(json_input()['id'] ?? ''), flyer_gast_mag_beheren());
        if ($fout) respond(['error' => $fout], $code);
        respond(['ok' => true]);
        break;
    }
    case 'gastlink_verwijderen': {
        if (!flyer_gast_mag_aanmaken()) respond(['error' => 'Gastlinks maak je met je eigen portaalaccount; met dit account kan dat niet.'], 403);
        [$ok, $fout, $code] = flyer_gast_verwijder((string)(json_input()['id'] ?? ''), flyer_gast_mag_beheren());
        if ($fout) respond(['error' => $fout], $code);
        respond(['ok' => true]);
        break;
    }

    default:
        respond(['error' => 'Onbekende actie.'], 404);
}
