<?php
// Flyer-editor: C.A.-logo's ophalen voor gebruik op de canvas. Voor elke ingelogde gebruiker (de editor verstuurt niets).
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();
require_once __DIR__ . '/lib_mail.php';

$action = $_GET['action'] ?? '';

switch ($action) {

    // Catalogus van de officiële logo's (zelfde lijst als de e-mailbouwer).
    case 'logos': {
        respond(['logos' => mail_logo_catalogus(), 'miniatuurBasis' => mail_logo_basis() . 'thumbnail/']);
        break;
    }

    // Haalt het logo op in de oorspronkelijke grootte (max. 3000 px breed) en geeft een adres op deze site terug, zodat het canvas niet "besmet" raakt en exporteren blijft werken.
    case 'logo_importeren': {
        if (!rate_limit_toegestaan('flyer_logo_' . current_user_slug(), 40, 600)) respond(['error' => 'Even rustig aan — probeer het over een paar minuten opnieuw.'], 429);
        rate_limit_registreer('flyer_logo_' . current_user_slug());
        $in = json_input();
        [$src, $fout] = mail_logo_importeren((string)($in['naam'] ?? ''), 0);
        if ($fout) respond(['error' => $fout], 502);
        respond(['src' => $src]);
        break;
    }

    default:
        respond(['error' => 'Onbekende actie.'], 404);
}
