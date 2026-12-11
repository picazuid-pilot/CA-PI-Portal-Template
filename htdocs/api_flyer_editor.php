<?php
// Flyer editor: fetch C.A. logos for use on the canvas. Open to every logged-in user (the editor sends nothing out).
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/lib_mail.php';
require_once __DIR__ . '/lib_flyer.php';
require_once __DIR__ . '/lib_modules.php';

$action = $_GET['action'] ?? '';
// Guest links: people outside the committee can use the flyer editor without an account. The link holds a secret (128 random bits); the server stores only its hash, so a leak of data/ yields no working links. A guest can do nothing but fetch logos and Pixabay images; the design stays in the guest's browser.
$gast = null;
if (isset($_GET['gast'])) {
    header('Cache-Control: no-store');
    [$gast, $gastCode] = module_aan('campagnes') ? flyer_gast_controle((string)$_GET['gast']) : [null, 403]; // When Campaigns is switched off the guest links stop working too: a guest sees the same neutral message as for an invalid link, and the link use is not even counted.
    if (!$gast) respond(['error' => 'This guest link is not (or no longer) valid.'], $gastCode === 429 ? 429 : 403);
    if (!in_array($action, FLYER_GAST_ACTIES, true)) respond(['error' => 'This is not possible with a guest link.'], 403);
} else {
    require_login();
    module_bewaak_api('campagnes'); // Guard: when the part is switched off (IT Settings), this API does not work.
}
$wie = $gast ? 'g' . substr($gast['hash'], 0, 12) : current_user_slug();      // Counter key for the limits: the logged-in user, or the guest link (only part of its hash)

switch ($action) {

    // Catalogue of the official logos (the same list as the email builder).
    case 'logos': {
        respond(['logos' => mail_logo_catalogus(), 'miniatuurBasis' => mail_logo_basis() . 'thumbnail/']);
        break;
    }

    // Fetches the logo at its original size (max. 3000 px wide) and returns an address on this site, so the canvas is not tainted and exporting keeps working.
    case 'logo_importeren': {
        if (!rate_limit_toegestaan('flyer_logo_' . $wie, 40, 600) || !rate_limit_toegestaan('flyer_logo_ip_' . klant_ip(), 120, 600)) respond(['error' => 'Slow down — try again in a few minutes.'], 429);
        rate_limit_registreer('flyer_logo_' . $wie);
        rate_limit_registreer('flyer_logo_ip_' . klant_ip());
        $in = json_input();
        [$src, $fout] = mail_logo_importeren((string)($in['naam'] ?? ''), 0);
        if ($fout) respond(['error' => $fout], 502);
        respond(['src' => $src]);
        break;
    }

    // Is Pixabay connected? (The key itself is never returned.)
    case 'pixabay_status': {
        respond(['gekoppeld' => pixabay_sleutel() !== '', 'inConfig' => pixabay_sleutel_in_config(), 'beheer' => !$gast && heeft_vaste_it()]);
        break;
    }

    // Search (cached for 24 hours).
    case 'pixabay_zoeken': {
        if (!rate_limit_toegestaan('flyer_px_' . $wie, 60, 600) || !rate_limit_toegestaan('flyer_px_ip_' . klant_ip(), 120, 600)) respond(['error' => 'Slow down — try again in a few minutes.'], 429);
        rate_limit_registreer('flyer_px_' . $wie);
        rate_limit_registreer('flyer_px_ip_' . klant_ip());
        [$res, $fout, $code] = pixabay_zoeken((string)($_GET['q'] ?? ''), (string)($_GET['type'] ?? 'all'), (int)($_GET['pagina'] ?? 1));
        if ($fout) respond(['error' => $fout], $code);
        respond($res);
        break;
    }

    // Fetch one image by number (max. 1280 px wide) and return it as a data URL.
    case 'pixabay_importeren': {
        if (!rate_limit_toegestaan('flyer_pxi_' . $wie, 40, 600) || !rate_limit_toegestaan('flyer_pxi_ip_' . klant_ip(), 80, 600)) respond(['error' => 'Slow down — try again in a few minutes.'], 429);
        rate_limit_registreer('flyer_pxi_' . $wie);
        rate_limit_registreer('flyer_pxi_ip_' . klant_ip());
        $in = json_input();
        [$res, $fout, $code] = pixabay_afbeelding((int)($in['id'] ?? 0));
        if ($fout) respond(['error' => $fout], $code);
        respond($res);
        break;
    }

    // Set or clear the key (permanent IT only); the key is first checked with a test request.
    case 'pixabay_instellingen_bijwerken': {
        if (!heeft_vaste_it()) respond(['error' => 'Only IT may set up the Pixabay connection.'], 403);
        $in = json_input();
        if (!empty($in['wissen'])) {
            if (pixabay_sleutel_in_config()) respond(['error' => 'Only IT may set up the Pixabay connection.'], 400);
            pixabay_sleutel_opslaan('');
        } else {
            $nieuw = trim((string)($in['sleutel'] ?? ''));
            if (!pixabay_sleutel_geldig($nieuw)) respond(['error' => 'This does not look like a valid Pixabay API key.'], 400);
            [$st, $json, $fout] = pixabay_aanroep(['q' => 'sky', 'per_page' => 3], $nieuw);
            if ($fout) respond(['error' => $fout], $st === 400 ? 400 : 502);
            if (!pixabay_sleutel_opslaan($nieuw)) respond(['error' => 'The API key could not be saved (write permission on data/?).'], 500);
        }
        respond(['ok' => true, 'gekoppeld' => pixabay_sleutel() !== '', 'inConfig' => pixabay_sleutel_in_config()]);
        break;
    }

    // Guest links: list (no secrets), create (the secret is shown once), revoke and delete.
    case 'gastlink_lijst': {
        if (!flyer_gast_mag_aanmaken()) respond(['error' => 'You create guest links with your own portal account; this account cannot do that.'], 403);
        $alles = flyer_gast_mag_beheren();
        respond(['links' => flyer_gast_lijst($alles), 'max' => FLYER_GAST_MAX, 'maxEigen' => $alles ? null : FLYER_GAST_MAX_EIGEN, 'alles' => $alles]);
        break;
    }
    case 'gastlink_aanmaken': {
        if (!flyer_gast_mag_aanmaken()) respond(['error' => 'You create guest links with your own portal account; this account cannot do that.'], 403);
        $in = json_input();
        [$res, $fout, $code] = flyer_gast_maak($in['label'] ?? '', $in['dagen'] ?? 30);
        if ($fout) respond(['error' => $fout], $code);
        respond($res, 201);
        break;
    }
    case 'gastlink_intrekken': {
        if (!flyer_gast_mag_aanmaken()) respond(['error' => 'You create guest links with your own portal account; this account cannot do that.'], 403);
        [$ok, $fout, $code] = flyer_gast_intrek((string)(json_input()['id'] ?? ''), flyer_gast_mag_beheren());
        if ($fout) respond(['error' => $fout], $code);
        respond(['ok' => true]);
        break;
    }
    case 'gastlink_verwijderen': {
        if (!flyer_gast_mag_aanmaken()) respond(['error' => 'You create guest links with your own portal account; this account cannot do that.'], 403);
        [$ok, $fout, $code] = flyer_gast_verwijder((string)(json_input()['id'] ?? ''), flyer_gast_mag_beheren());
        if ($fout) respond(['error' => $fout], $code);
        respond(['ok' => true]);
        break;
    }

    default:
        respond(['error' => 'Unknown action.'], 404);
}
