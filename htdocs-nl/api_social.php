<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
module_bewaak_api('campagnes'); // Bewaker: staat het onderdeel uit (IT-Instellingen), dan werkt deze API niet.
header('Content-Type: application/json; charset=utf-8');
require_login();
require_once __DIR__ . '/lib_social.php';
require_once __DIR__ . '/lib_campagnelog.php';

$action = $_GET['action'] ?? '';

function social_mag_bouwen() { return heeft_rol(SOCIAL_ROLLEN); }
function social_mag_instellen() { return heeft_vaste_it(); }
function social_eis_bouwen() { if (!social_mag_bouwen()) respond(['error' => 'Alleen de PI Coördinator Social Media, de voorzitter en IT mogen social posts plannen.'], 403); }
function social_eis_instellen() { if (!social_mag_instellen()) respond(['error' => 'Alleen IT mag de koppeling instellen.'], 403); }

function social_instellingen_lees() {
    $p = social_provider_actief();
    return ['provider' => $p, 'providerNaam' => social_provider_naam($p), 'extern' => social_extern($p), 'gekoppeld' => social_gekoppeld($p),
        'tijdzone' => social_tz(), 'maxUpload' => social_max_upload(), 'maxMedia' => SOCIAL_MAX_MEDIA, 'netwerken' => SOCIAL_NETWERKEN,
        'stijl' => $p === 'brightbean' ? bb_dialect() : ''];
}
/** Een post die bij een externe tool staat (of al geplaatst/ingetrokken is) kan hier niet meer worden gewijzigd. */
function social_vergrendeld($p) {
    $st = $p['status'] ?? 'concept';
    if (in_array($st, ['geplaatst', 'ingetrokken'], true)) return true;
    return !empty($p['externProvider']) && in_array($st, ['doorgezet', 'ingepland'], true);
}
function social_heeft_mislukt($p) {
    return !empty($p['externProvider']) && (bool)array_filter($p['resultaten'] ?? [], fn($r) => empty($r['ok']));
}
/** Wat de browser van een post te zien krijgt (zonder interne bestandsverwijzingen). */
function social_post_uit($p) {
    $p['media'] = social_media_uitgebreid($p['media'] ?? []);
    $p['statusTekst'] = social_status_tekst($p);
    $p['externProvider'] = (string)($p['externProvider'] ?? '');
    $p['externNaam'] = $p['externProvider'] !== '' ? social_extern_naam($p) : '';
    $p['vergrendeld'] = social_vergrendeld($p);
    $p['mislukt'] = social_heeft_mislukt($p);
    foreach (['perNetwerk', 'accountInfo', 'resultaten'] as $k) $p[$k] = (object)($p[$k] ?? []);
    unset($p['externMedia']);
    return $p;
}
/** Voorkomt dat dezelfde post tegelijk twee keer wordt doorgezet (dubbelklik, twee coördinatoren). Het slot vervalt aan het eind van het verzoek. */
function social_slot($id) {
    if (!is_file(social_pad($id))) respond(['error' => 'Niet gevonden.'], 404);
    $f = @fopen(social_pad($id) . '.lock', 'c');
    if ($f && !flock($f, LOCK_EX | LOCK_NB)) respond(['error' => 'Deze post wordt op dit moment al doorgezet; wacht even en kijk daarna opnieuw.'], 409);
    return $f;
}
function social_limiet($naam, $max) {
    $k = 'social_' . $naam . '_' . current_user_slug();
    if (!rate_limit_toegestaan($k, $max, 600)) respond(['error' => 'Even rustig aan: probeer het over een paar minuten opnieuw.'], 429);
    rate_limit_registreer($k);
}

switch ($action) {

    case 'social_list': {
        social_eis_bouwen();
        social_media_opruimen();
        $uit = [];
        foreach (social_alle() as $p) {
            $uit[] = ['id' => $p['id'], 'naam' => $p['naam'], 'status' => $p['status'] ?? 'concept', 'statusTekst' => social_status_tekst($p), 'uitvoerDatum' => $p['uitvoerDatum'] ?? '', 'uitvoerTijd' => $p['uitvoerTijd'] ?? '',
                'netwerken' => social_netwerknamen($p), 'aantalMedia' => count($p['media'] ?? []), 'updatedAt' => $p['updatedAt'] ?? 0, 'createdByNaam' => $p['createdByNaam'] ?? ''];
        }
        respond(['posts' => $uit, 'instellingen' => social_instellingen_lees()]);
        break;
    }

    case 'social_defaults': {
        social_eis_bouwen();
        respond(['instellingen' => social_instellingen_lees()]);
        break;
    }

    case 'social_get': {
        social_eis_bouwen();
        $p = social_lees($_GET['id'] ?? '');
        if (!$p) respond(['error' => 'Niet gevonden.'], 404);
        respond(['post' => social_post_uit($p), 'instellingen' => social_instellingen_lees()]);
        break;
    }

    // Accounts waaruit gekozen kan worden: bij een koppeling komen ze live uit de tool, handmatig is het de vaste netwerklijst
    case 'social_accounts': {
        social_eis_bouwen();
        $p = social_provider_actief();
        if (social_extern($p)) social_limiet('accounts', 40);
        [$lijst, $st, $f] = social_accounts_ophalen($p);
        if ($f) respond(['error' => $f], $st >= 400 ? 502 : 503);
        respond(['accounts' => $lijst, 'provider' => $p]);
        break;
    }

    case 'social_create': {
        social_eis_bouwen();
        $in = json_input();
        $p = social_velden_uit_invoer($in, ['id' => uuid()]);
        if ($p['naam'] === '') respond(['error' => 'Geef de post een naam.'], 400);
        [$d, $t, $fout] = social_tijd_schoon($in['uitvoerDatum'] ?? '', $in['uitvoerTijd'] ?? '');
        if ($fout) respond(['error' => $fout], 400);
        $p += ['status' => 'concept', 'uitvoerDatum' => $d, 'uitvoerTijd' => $t, 'resultaten' => [], 'externMedia' => [],
            'createdAt' => time() * 1000, 'createdBy' => current_user_slug(), 'createdByNaam' => $_SESSION['user_name'] ?? current_user_slug()];
        $p['updatedAt'] = time() * 1000;
        write_json(social_pad($p['id']), $p);
        social_media_koppelen($p, []);
        campagne_log('social', 'social_aangemaakt', ['itemId' => $p['id'], 'naam' => $p['naam']]);
        respond(['post' => social_post_uit($p)], 201);
        break;
    }

    case 'social_update': {
        social_eis_bouwen();
        $p = social_lees($_GET['id'] ?? '');
        if (!$p) respond(['error' => 'Niet gevonden.'], 404);
        if (social_vergrendeld($p)) respond(['error' => 'Deze post staat al bij de koppeling en kan hier niet meer worden gewijzigd.'], 409);
        $oud = $p;
        $in = json_input();
        $p = social_velden_uit_invoer($in, $p);
        if ($p['naam'] === '') respond(['error' => 'Geef de post een naam.'], 400);
        [$d, $t, $fout] = social_tijd_schoon($in['uitvoerDatum'] ?? ($p['uitvoerDatum'] ?? ''), $in['uitvoerTijd'] ?? ($p['uitvoerTijd'] ?? ''));
        if ($fout) respond(['error' => $fout], 400);
        $p['uitvoerDatum'] = $d; $p['uitvoerTijd'] = $t;
        if (empty($p['externProvider'])) {   // Oude foutmeldingen van een mislukte poging horen niet meer bij de aangepaste post.
            if (social_provider_actief() === 'brightbean' && social_sleutel('brightbean') !== '') {
                foreach ($oud['resultaten'] ?? [] as $r) if (empty($r['ok']) && !empty($r['concept'])) bb_post_verwijderen($r['concept']);
            }
            $p['resultaten'] = [];
        }
        $p['updatedAt'] = time() * 1000;
        write_json(social_pad($p['id']), $p);
        social_media_koppelen($p, $oud);
        campagne_log('social', 'social_gewijzigd', ['itemId' => $p['id'], 'naam' => $p['naam'], 'campagneId' => $p['campagneId'] ?? ''], 600);
        respond(['post' => social_post_uit($p)]);
        break;
    }

    case 'social_delete': {
        social_eis_bouwen();
        $p = social_lees($_GET['id'] ?? '');
        if (!$p) respond(['error' => 'Niet gevonden.'], 404);
        if (social_vergrendeld($p) && !in_array($p['status'], ['geplaatst', 'ingetrokken'], true)) respond(['error' => sprintf('Deze post staat nog bij %s. Trek hem eerst in.', social_extern_naam($p))], 409);
        if (social_provider_actief() === 'brightbean' && social_sleutel('brightbean') !== '') {
            foreach ($p['resultaten'] ?? [] as $r) if (empty($r['ok']) && !empty($r['concept'])) bb_post_verwijderen($r['concept']);
        }
        foreach ($p['media'] ?? [] as $m) social_media_verwijder($m['id']);
        @unlink(social_pad($p['id']));
        @unlink(social_pad($p['id']) . '.lock');
        campagne_log('social', 'social_verwijderd', ['itemId' => $p['id'], 'naam' => $p['naam'] ?? '', 'campagneId' => $p['campagneId'] ?? '']);
        respond(['ok' => true]);
        break;
    }

    case 'social_media_upload': {
        social_eis_bouwen();
        $f = $_FILES['bestand'] ?? null;
        if (!$f) respond(['error' => 'Uploaden mislukt. Het bestand is mogelijk groter dan deze server toestaat.'], 400);
        social_limiet('upload', 60);
        [$rec, $fout] = social_media_opslaan($f);
        if ($fout) respond(['error' => $fout], 400);
        respond(['media' => ['id' => $rec['id'], 'type' => $rec['type'], 'naam' => $rec['naam'], 'mime' => $rec['mime'], 'grootte' => $rec['grootte']]], 201);
        break;
    }

    // Mediabestand tonen of downloaden (alleen voor wie social posts mag plannen; ondersteunt "Range" zodat video kan spoelen)
    case 'social_media_download': {
        social_eis_bouwen();
        $rec = social_media_lees($_GET['id'] ?? '');
        $pad = $rec ? social_media_bestand($rec) : '';
        if (!$rec || !is_file($pad)) respond(['error' => 'Niet gevonden.'], 404);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $size = filesize($pad); $start = 0; $end = $size - 1; $code = 200;
        if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'], $m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') $start = max(0, $size - (int)$m[2]);
            else { $start = (int)$m[1]; if ($m[2] !== '') $end = min($end, (int)$m[2]); }
            if ($start > $end || $start >= $size) { http_response_code(416); header('Content-Range: bytes */' . $size); exit; }
            $code = 206; header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }
        http_response_code($code);
        header('Content-Type: ' . $rec['mime'], true);
        header('Content-Length: ' . ($end - $start + 1));
        header('Accept-Ranges: bytes');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        header("Content-Disposition: " . (isset($_GET['dl']) ? 'attachment' : 'inline') . "; filename*=UTF-8''" . rawurlencode($rec['naam']));
        $fh = fopen($pad, 'rb'); fseek($fh, $start); $rest = $end - $start + 1;
        while ($rest > 0 && !feof($fh)) { $blok = fread($fh, min(1048576, $rest)); if ($blok === false) break; echo $blok; $rest -= strlen($blok); flush(); }
        fclose($fh);
        exit;
    }

    // ---- Koppeling instellen (alleen IT) --------------------------------------------------------------

    case 'social_instellingen_get': {
        social_eis_bouwen();
        $i = social_instellingen_ruw();
        $provs = [];
        foreach (social_providers() as $id => $d) {
            $provs[] = ['id' => $id, 'naam' => $d['naam'], 'sleutelLabel' => $d['sleutelLabel'], 'sleutelHint' => $d['sleutelHint'], 'geenSleutel' => $d['geenSleutel'],
                'urlLabel' => $d['urlLabel'], 'urlStandaard' => $d['urlStandaard'], 'url' => social_extern($id) ? social_url($id) : '',
                'sleutelAanwezig' => social_sleutel($id) !== '', 'sleutelInConfig' => social_sleutel_in_config($id)];
        }
        respond(['instellingen' => social_instellingen_lees(), 'provider' => social_provider_actief(), 'providers' => $provs, 'dialect' => (string)($i['bbDialect'] ?? 'auto'), 'magInstellen' => social_mag_instellen()]);
        break;
    }

    case 'social_instellingen_update': {
        social_eis_bouwen();
        social_eis_instellen();
        $in = json_input();
        $i = social_instellingen_ruw();
        $p = (string)($in['provider'] ?? social_provider_actief());
        if (!isset(social_providers()[$p])) respond(['error' => 'Onbekende koppeling.'], 400);
        $i['provider'] = $p;
        if (social_extern($p)) {
            if (array_key_exists('url', $in)) {
                $u = rtrim(trim((string)$in['url']), '/');
                if ($u !== '' && !social_url_geldig($u)) respond(['error' => 'Het webadres van de koppeling is ongeldig. Gebruik een https-adres naar een openbare server, zonder inloggegevens in het adres.'], 400);
                if ($p === 'postiz' && $u !== '' && !preg_match('#/public/v1$#', $u)) respond(['error' => 'Het Postiz-adres moet eindigen op /public/v1.'], 400);
                $i[$p . 'Url'] = $u;
            }
            // De sleutel wordt nooit teruggestuurd; leeg laten betekent "ongewijzigd laten".
            $nieuw = trim((string)($in['sleutel'] ?? ''));
            if (!empty($in['sleutelWissen'])) social_sleutel_opslaan($p, '');
            elseif ($nieuw !== '') {
                if (!preg_match(social_providers()[$p]['patroon'], $nieuw)) respond(['error' => sprintf('Deze API-sleutel ziet er niet uit als een geldige sleutel voor %s.', social_provider_naam($p))], 400);
                if (!social_sleutel_opslaan($p, $nieuw)) respond(['error' => 'De API-sleutel kon niet worden opgeslagen (schrijfrechten op de data-map?).'], 500);
            }
            if ($p === 'brightbean' && isset($in['dialect'])) {
                $d = (string)$in['dialect'];
                $i['bbDialect'] = in_array($d, ['auto', 'studio', 'platform'], true) ? $d : 'auto';
                unset($i['bbDialectGebruikt']);
            }
        }
        write_json(social_instellingen_pad(), $i);
        campagne_log('social', 'social_koppeling_gewijzigd', ['tekst' => social_provider_naam(social_provider_actief())]);
        respond(['ok' => true, 'instellingen' => social_instellingen_lees()]);
        break;
    }

    // ---- Doorzetten en intrekken ---------------------------------------------------------------

    case 'social_doorzetten': {
        social_eis_bouwen();
        $slot = social_slot($_GET['id'] ?? '');
        $post = social_lees($_GET['id'] ?? '');
        if (!$post) respond(['error' => 'Niet gevonden.'], 404);
        $p = social_provider_actief();
        $st = $post['status'] ?? 'concept';
        $in = json_input();
        if (in_array($st, ['geplaatst', 'ingetrokken'], true)) respond(['error' => 'Deze post is afgerond en kan niet meer worden doorgezet.'], 409);
        if (trim($post['naam'] ?? '') === '') respond(['error' => 'Geef de post een naam.'], 400);
        if (!$post['accounts']) respond(['error' => social_extern($p) ? 'Kies eerst bij welke accounts de post moet komen.' : 'Kies eerst op welke netwerken je de post gaat plaatsen.'], 400);

        if (!social_extern($p)) {
            if (!empty($post['externProvider'])) respond(['error' => sprintf('Deze post staat al bij %s.', social_extern_naam($post))], 409);
            if (($post['uitvoerDatum'] ?? '') === '') respond(['error' => 'Kies eerst een uitvoerdatum.'], 400);
            $accs = [];
            foreach ($post['accounts'] as $id) $accs[$id] = $post['accountInfo'][$id] ?? ['netwerk' => 'overig', 'naam' => $id];
            $probleem = social_controle($post, $accs);
            if ($probleem) respond(['error' => implode(' ', $probleem), 'problemen' => $probleem], 400);
            $post['status'] = 'ingepland'; $post['updatedAt'] = time() * 1000;
            write_json(social_pad($post['id']), $post);
            campagne_log('social', 'social_in_agenda', ['itemId' => $post['id'], 'naam' => $post['naam'] ?? '', 'campagneId' => $post['campagneId'] ?? '', 'extra' => ['datum' => $post['uitvoerDatum'] ?? '', 'tijd' => $post['uitvoerTijd'] ?? '']]);
            respond(['post' => social_post_uit($post)]);
        }

        $herhaal = !empty($post['externProvider']);   // Bij een eerdere deels mislukte poging: alleen de nog niet gelukte accounts opnieuw, in dezelfde stand (concept of ingepland).
        if ($herhaal) {
            if ($post['externProvider'] !== $p) respond(['error' => sprintf('Deze post is doorgezet via %s; kies die koppeling weer om hem te beheren.', social_extern_naam($post))], 409);
            if (in_array($st, ['doorgezet', 'ingepland'], true) && !social_heeft_mislukt($post)) respond(['error' => sprintf('Deze post staat al bij %s.', social_extern_naam($post))], 409);
        }
        if (social_sleutel($p) === '') respond(['error' => sprintf('%s is nog niet gekoppeld; vraag IT om de API-sleutel in te stellen.', social_provider_naam($p))], 400);
        $plan = $herhaal ? ($st === 'ingepland') : ($st === 'ingepland' || !empty($in['inplannen']));
        $dt = null;
        if ($plan) {
            if (($post['uitvoerDatum'] ?? '') === '') respond(['error' => 'Kies eerst een uitvoerdatum.'], 400);
            $dt = social_tijdstip($post['uitvoerDatum'], $post['uitvoerTijd'] ?: '09:00');
            if (!$dt || $dt->getTimestamp() < time() + 600) respond(['error' => 'De uitvoertijd moet minstens 10 minuten in de toekomst liggen.'], 400);
        }
        social_limiet('push', 30);
        ignore_user_abort(true);
        @set_time_limit(600);

        $vorigeOk = count(array_filter($post['resultaten'] ?? [], fn($r) => !empty($r['ok'])));
        $u = social_doorzet_extern($p, $post, $dt);
        if ($u['fout'] || $u['problemen']) {
            $post['externMedia'] = $u['externMedia']; write_json(social_pad($post['id']), $post);
            respond(['error' => $u['fout'] ?: implode(' ', $u['problemen']), 'problemen' => $u['problemen']], $u['problemen'] ? 400 : 502);
        }
        $post['resultaten'] = $u['resultaten']; $post['externMedia'] = $u['externMedia'];
        $ok = count(array_filter($u['resultaten'], fn($r) => !empty($r['ok'])));
        if ($ok - $vorigeOk <= 0) {
            write_json(social_pad($post['id']), $post);
            $eerste = ''; foreach ($u['resultaten'] as $r) if (empty($r['ok'])) { $eerste = ($r['naam'] ?? '') . ': ' . ($r['fout'] ?? ''); break; }
            campagne_log('social', 'social_doorzetten_mislukt', ['itemId' => $post['id'], 'naam' => $post['naam'] ?? '', 'campagneId' => $post['campagneId'] ?? '', 'tekst' => $eerste]);
            respond(['error' => sprintf('Doorzetten is bij geen enkel account gelukt. %s', $eerste), 'post' => social_post_uit($post)], 502);
        }
        $post['externProvider'] = $p;
        $post['status'] = $plan ? 'ingepland' : 'doorgezet';
        $post['gedeeltelijk'] = $ok < count($post['accounts']);
        $post['doorgezetOp'] = time() * 1000;
        $post['doorgezetDoor'] = $_SESSION['user_name'] ?? current_user_slug();
        $post['updatedAt'] = time() * 1000;
        write_json(social_pad($post['id']), $post);
        campagne_log('social', $plan ? 'social_ingepland' : 'social_doorgezet', ['itemId' => $post['id'], 'naam' => $post['naam'] ?? '', 'campagneId' => $post['campagneId'] ?? '', 'tekst' => social_provider_naam($p), 'extra' => ['ok' => $ok, 'totaal' => count($post['accounts']), 'datum' => $post['uitvoerDatum'] ?? '', 'tijd' => $post['uitvoerTijd'] ?? '']]);
        respond(['post' => social_post_uit($post), 'gedeeltelijk' => $post['gedeeltelijk']]);
        break;
    }

    case 'social_annuleren': {
        social_eis_bouwen();
        $slot = social_slot($_GET['id'] ?? '');
        $post = social_lees($_GET['id'] ?? '');
        if (!$post) respond(['error' => 'Niet gevonden.'], 404);
        $p = $post['externProvider'] ?? '';
        if ($p === '' || !in_array($post['status'] ?? '', ['doorgezet', 'ingepland'], true)) respond(['error' => 'Deze post kan niet worden ingetrokken.'], 409);
        if (social_sleutel($p) === '') respond(['error' => sprintf('%s is nog niet gekoppeld; vraag IT om de API-sleutel in te stellen.', social_provider_naam($p))], 400);
        social_limiet('push', 30);
        $fouten = [];
        foreach ($post['resultaten'] as $id => $r) {
            if (empty($r['ok']) && !empty($r['concept']) && $p === 'brightbean' && bb_post_verwijderen($r['concept']) === null) { unset($post['resultaten'][$id]['concept'], $post['resultaten'][$id]['hash']); continue; }
            if (empty($r['ok']) || !empty($r['ingetrokken'])) continue;
            $f = $p === 'brightbean' ? bb_post_intrekken($r['externId']) : pz_post_intrekken($r['externId']);
            if ($f) $fouten[] = ($r['naam'] ?? $id) . ': ' . $f; else $post['resultaten'][$id]['ingetrokken'] = true;
        }
        if (!array_filter($post['resultaten'], fn($r) => !empty($r['ok']) && empty($r['ingetrokken']))) $post['status'] = 'ingetrokken';
        $post['updatedAt'] = time() * 1000;
        write_json(social_pad($post['id']), $post);
        campagne_log('social', 'social_ingetrokken', ['itemId' => $post['id'], 'naam' => $post['naam'] ?? '', 'campagneId' => $post['campagneId'] ?? '', 'extra' => ['fouten' => count($fouten)]]);
        if ($fouten) respond(['error' => implode(' ', $fouten), 'post' => social_post_uit($post)], 502);
        respond(['post' => social_post_uit($post)]);
        break;
    }

    // Status en cijfers uit BrightBean terughalen (alleen het gehoste platform)
    case 'social_extern_bijwerken': {
        social_eis_bouwen();
        $slot = social_slot($_GET['id'] ?? '');
        $post = social_lees($_GET['id'] ?? '');
        if (!$post) respond(['error' => 'Niet gevonden.'], 404);
        if (($post['externProvider'] ?? '') !== 'brightbean' || bb_dialect() !== 'platform') respond(['error' => 'Status ophalen kan alleen bij posts die naar het gehoste BrightBean zijn doorgezet.'], 409);
        if (social_sleutel('brightbean') === '') respond(['error' => sprintf('%s is nog niet gekoppeld; vraag IT om de API-sleutel in te stellen.', social_provider_naam('brightbean'))], 400);
        social_limiet('status', 60);
        @set_time_limit(120);
        $voor = ($post['status'] ?? '') . json_encode(array_map(function ($r) { return $r['toestand'] ?? ''; }, $post['resultaten'] ?? []));
        [$post, $fout] = social_extern_bijwerken($post);
        if ($fout) respond(['error' => $fout], 502);
        write_json(social_pad($post['id']), $post);
        if ($voor !== ($post['status'] ?? '') . json_encode(array_map(function ($r) { return $r['toestand'] ?? ''; }, $post['resultaten'] ?? []))) campagne_log('social', 'social_status', ['itemId' => $post['id'], 'naam' => $post['naam'] ?? '', 'campagneId' => $post['campagneId'] ?? '', 'tekst' => (string)($post['status'] ?? '')]);
        respond(['post' => social_post_uit($post)]);
        break;
    }

    case 'social_analytics': {
        social_eis_bouwen();
        $post = social_lees($_GET['id'] ?? '');
        if (!$post) respond(['error' => 'Niet gevonden.'], 404);
        if (($post['externProvider'] ?? '') !== 'brightbean' || bb_dialect() !== 'platform') respond(['error' => 'Cijfers ophalen kan alleen met het gehoste BrightBean (sleutel bb_live_…).'], 409);
        if (social_sleutel('brightbean') === '') respond(['error' => sprintf('%s is nog niet gekoppeld; vraag IT om de API-sleutel in te stellen.', social_provider_naam('brightbean'))], 400);
        social_limiet('cijfers', 40);
        @set_time_limit(120);
        [$uit, $fouten] = social_post_cijfers_ophalen($post);
        if (!$uit && $fouten) respond(['error' => implode(' ', $fouten)], 502);
        respond(['cijfers' => $uit, 'fouten' => $fouten]);
        break;
    }

    case 'social_analytics_kanalen': {
        social_eis_bouwen();
        if (social_provider_actief() !== 'brightbean' || bb_dialect() !== 'platform') respond(['error' => 'Cijfers ophalen kan alleen met het gehoste BrightBean (sleutel bb_live_…).'], 409);
        if (social_sleutel('brightbean') === '') respond(['error' => sprintf('%s is nog niet gekoppeld; vraag IT om de API-sleutel in te stellen.', social_provider_naam('brightbean'))], 400);
        social_limiet('cijfers', 40);
        @set_time_limit(120);
        [$lijst, $st, $f] = bb_accounts();
        if ($f) respond(['error' => $f], $st >= 400 ? 502 : 503);
        $uit = []; $fouten = [];
        foreach ($lijst as $a) {
            [$d, $f2] = bb_analytics_kanaal($a['id']);
            if ($f2) { $fouten[] = $a['naam'] . ': ' . $f2; if (!$uit) break; continue; }
            $uit[] = ['id' => $a['id'], 'netwerk' => $a['netwerk'], 'naam' => $a['naam'], 'cijfers' => (object)$d['cijfers'], 'vastgelegd' => $d['vastgelegd']];
        }
        if (!$uit && $fouten) respond(['error' => $fouten[0]], 502);
        respond(['kanalen' => $uit, 'fouten' => $fouten]);
        break;
    }

    // Alleen voor posts zonder externe tool: de status zelf bijhouden
    case 'social_status_update': {
        social_eis_bouwen();
        $post = social_lees($_GET['id'] ?? '');
        if (!$post) respond(['error' => 'Niet gevonden.'], 404);
        if (!empty($post['externProvider'])) respond(['error' => 'Deze post staat bij een externe tool; de status verandert daar.'], 409);
        $in = json_input();
        $nieuw = (string)($in['status'] ?? '');
        $toegestaan = ['ingepland' => ['geplaatst', 'concept'], 'geplaatst' => ['ingepland']];
        if (!in_array($nieuw, $toegestaan[$post['status'] ?? 'concept'] ?? [], true)) respond(['error' => 'Deze statuswijziging is niet toegestaan.'], 400);
        $post['status'] = $nieuw; $post['updatedAt'] = time() * 1000;
        write_json(social_pad($post['id']), $post);
        campagne_log('social', $nieuw === 'geplaatst' ? 'social_geplaatst' : 'social_terug', ['itemId' => $post['id'], 'naam' => $post['naam'] ?? '', 'campagneId' => $post['campagneId'] ?? '', 'tekst' => $nieuw]);
        respond(['post' => social_post_uit($post)]);
        break;
    }

    default:
        respond(['error' => 'Onbekende actie.'], 404);
}
