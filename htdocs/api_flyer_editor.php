<?php
// Flyer editor: fetch C.A. logos for use on the canvas. Open to every logged-in user (the editor sends nothing out).
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();
require_once __DIR__ . '/lib_mail.php';

$action = $_GET['action'] ?? '';

switch ($action) {

    // Catalogue of the official logos (the same list as the email builder).
    case 'logos': {
        respond(['logos' => mail_logo_catalogus(), 'miniatuurBasis' => mail_logo_basis() . 'thumbnail/']);
        break;
    }

    // Fetches the logo at its original size (max. 3000 px wide) and returns an address on this site, so the canvas is not tainted and exporting keeps working.
    case 'logo_importeren': {
        if (!rate_limit_toegestaan('flyer_logo_' . current_user_slug(), 40, 600)) respond(['error' => 'Slow down — try again in a few minutes.'], 429);
        rate_limit_registreer('flyer_logo_' . current_user_slug());
        $in = json_input();
        [$src, $fout] = mail_logo_importeren((string)($in['naam'] ?? ''), 0);
        if ($fout) respond(['error' => $fout], 502);
        respond(['src' => $src]);
        break;
    }

    default:
        respond(['error' => 'Unknown action.'], 404);
}
