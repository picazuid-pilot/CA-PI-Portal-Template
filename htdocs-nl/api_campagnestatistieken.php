<?php
// Statistieken en logboek van online campagnes (alleen voorzitter, IT en Coördinator Social Media).
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
module_bewaak_api('campagnes'); // Bewaker: staat het onderdeel uit (IT-Instellingen), dan werkt deze API niet.
header('Content-Type: application/json; charset=utf-8');
require_login();
require_once __DIR__ . '/lib_mail.php';
require_once __DIR__ . '/lib_social.php';
require_once __DIR__ . '/lib_campagnelog.php';

$action = $_GET['action'] ?? '';
if (!campagnelog_mag()) respond(['error' => 'Alleen de PI Coördinator Social Media, de voorzitter en IT mogen de campagnestatistieken zien.'], 403);

function cl_tijd($d, $t) {
    return ($d ?? '') !== '' ? (int)strtotime($d . ' ' . (($t ?? '') !== '' ? $t : '09:00')) : 0;
}
// Een onderdeel telt als uitgevoerd als het verzonden of geplaatst is, of ingepland met een datum die voorbij is.
function cl_mail_rij($m) {
    $p = $m['externProvider'] ?? (!empty($m['lapostaCampaignId']) ? 'laposta' : '');
    $st = (string)($m['status'] ?? 'concept');
    $dt = cl_tijd($m['uitvoerDatum'] ?? '', $m['uitvoerTijd'] ?? '');
    return ['id' => (string)$m['id'], 'naam' => (string)($m['naam'] ?? ''), 'onderwerp' => (string)($m['onderwerp'] ?? ''), 'status' => $st,
        'uitvoerDatum' => (string)($m['uitvoerDatum'] ?? ''), 'uitvoerTijd' => (string)($m['uitvoerTijd'] ?? ''),
        'dienst' => $p !== '' ? mail_provider_naam($p) : '', 'campagneId' => (string)($m['campagneId'] ?? ''),
        'uitgevoerd' => $st === 'verzonden' || ($st === 'ingepland' && $dt > 0 && $dt <= time()), 'cijfers' => $m['cijfers'] ?? null];
}
function cl_post_rij($p) {
    $st = (string)($p['status'] ?? 'concept');
    $dt = cl_tijd($p['uitvoerDatum'] ?? '', $p['uitvoerTijd'] ?? '');
    return ['id' => (string)$p['id'], 'naam' => (string)($p['naam'] ?? ''), 'status' => $st, 'netwerken' => social_netwerknamen($p),
        'uitvoerDatum' => (string)($p['uitvoerDatum'] ?? ''), 'uitvoerTijd' => (string)($p['uitvoerTijd'] ?? ''),
        'dienst' => !empty($p['externProvider']) ? social_provider_naam($p['externProvider']) : '', 'campagneId' => (string)($p['campagneId'] ?? ''),
        'uitgevoerd' => $st === 'geplaatst' || (in_array($st, ['ingepland', 'doorgezet'], true) && $dt > 0 && $dt <= time()), 'cijfers' => $p['cijfers'] ?? null];
}
function cl_post_cijfers($uit) {
    $tot = []; $kan = [];
    foreach ($uit as $k) {
        $c = [];
        foreach ((array)($k['cijfers'] ?? []) as $naam => $w) {
            if (!is_numeric($w)) continue;
            $naam = mb_substr((string)$naam, 0, 40);
            $c[$naam] = $w + 0;
            $tot[$naam] = ($tot[$naam] ?? 0) + $w;
        }
        $kan[] = ['naam' => (string)($k['naam'] ?? ''), 'netwerk' => (string)($k['netwerk'] ?? ''), 'cijfers' => (object)$c];
    }
    arsort($tot);
    return ['totalen' => (object)array_slice($tot, 0, 20, true), 'kanalen' => $kan, 'opgehaald' => time() * 1000, 'dienst' => 'brightbean'];
}
function cl_campagne_id($v) { return preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$v); }

switch ($action) {

    case 'overzicht': {
        $camps = campagne_online_alle();
        $rij = [];
        foreach ($camps as $id => $c) $rij[$id] = ['id' => $id, 'naam' => (string)($c['naam'] ?? ''), 'datum' => (string)($c['datum'] ?? ''), 'kanaal' => (string)($c['kanaal'] ?? ''),
            'status' => (string)($c['status'] ?? ''), 'deelnemers' => count($c['deelnemers'] ?? []), 'mails' => [], 'posts' => []];
        $zonder = ['mails' => [], 'posts' => []];
        foreach (mail_alle() as $m) { $r = cl_mail_rij($m); $c = $r['campagneId']; if ($c !== '' && isset($rij[$c])) $rij[$c]['mails'][] = $r; else $zonder['mails'][] = $r; }
        foreach (social_alle() as $p) { $r = cl_post_rij($p); $c = $r['campagneId']; if ($c !== '' && isset($rij[$c])) $rij[$c]['posts'][] = $r; else $zonder['posts'][] = $r; }
        $samen = campagnelog_samenvatting();
        $uitgevoerd = 0; $tm = $tmp = $tp = $tpp = 0;
        foreach ($rij as $id => &$r) {
            $uit = false;
            foreach (array_merge($r['mails'], $r['posts']) as $x) if ($x['uitgevoerd']) $uit = true;
            $r['uitgevoerd'] = $uit; if ($uit) $uitgevoerd++;
            $r['laatste'] = (int)($samen['per'][$id]['laatste'] ?? 0); $r['acties'] = (int)($samen['per'][$id]['n'] ?? 0);
        }
        unset($r);
        $zonder['laatste'] = (int)($samen['per']['']['laatste'] ?? 0); $zonder['acties'] = (int)($samen['per']['']['n'] ?? 0);
        $alleMails = $zonder['mails']; $allePosts = $zonder['posts'];
        foreach ($rij as $r) { $alleMails = array_merge($alleMails, $r['mails']); $allePosts = array_merge($allePosts, $r['posts']); }
        foreach ($alleMails as $x) { $tm++; if (in_array($x['status'], ['ingepland', 'verzonden'], true)) $tmp++; }
        foreach ($allePosts as $x) { $tp++; if (in_array($x['status'], ['ingepland', 'geplaatst'], true)) $tpp++; }
        $lijst = array_values($rij);
        usort($lijst, function ($a, $b) { return strcmp($b['datum'], $a['datum']) ?: strcmp($a['naam'], $b['naam']); });
        respond(['ik' => ['slug' => current_user_slug(), 'admin' => heeft_rol(['admin']), 'vasteIt' => heeft_vaste_it()], 'campagnes' => $lijst, 'zonder' => $zonder, 'verwijderd' => (object)array_diff_key($samen['verwijderd'], $rij),
            'totalen' => ['campagnes' => count($rij), 'uitgevoerd' => $uitgevoerd, 'mails' => $tm, 'mailsPlan' => $tmp, 'posts' => $tp, 'postsPlan' => $tpp, 'acties30' => $samen['dertig'], 'logRegels' => array_sum(array_column($samen['per'], 'n'))]]);
        break;
    }

    case 'log': {
        $f = ['campagneId' => $_GET['campagneId'] ?? '', 'bron' => $_GET['bron'] ?? '', 'q' => $_GET['q'] ?? '', 'van' => $_GET['van'] ?? '', 'tot' => $_GET['tot'] ?? ''];
        [$items, $meer] = campagnelog_lees($f, (int)($_GET['offset'] ?? 0), min(200, max(1, (int)($_GET['limit'] ?? 50))));
        respond(['items' => $items, 'meer' => $meer]);
        break;
    }

    case 'activiteit_aanmaken': {
        $in = json_input();
        $tekst = trim((string)($in['omschrijving'] ?? ''));
        if ($tekst === '') respond(['error' => 'Beschrijf de activiteit.'], 400);
        $cid = cl_campagne_id($in['campagneId'] ?? '');
        if ($cid !== '' && !isset(campagne_online_alle()[$cid])) respond(['error' => 'Kies een online campagne.'], 400);
        $soort = in_array($in['soort'] ?? '', ['mail', 'social', 'advertentie', 'persbericht', 'overig'], true) ? $in['soort'] : 'overig';
        $datum = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['datum'] ?? '')) ? $in['datum'] : date('Y-m-d');
        $id = campagne_log('handmatig', 'handmatig', ['campagneId' => $cid, 'tekst' => $tekst, 'extra' => ['soort' => $soort, 'datum' => $datum]]);
        if ($id === '') respond(['error' => 'Opslaan in het logboek is niet gelukt (schrijfrechten op data/?).'], 500);
        respond(['ok' => true, 'id' => $id], 201);
        break;
    }

    case 'activiteit_verwijderen': {
        $in = json_input();
        $id = preg_replace('/[^a-f0-9]/', '', (string)($in['id'] ?? ''));
        $rij = null;
        foreach (campagnelog_jaren() as $jaar) foreach (campagnelog_alle($jaar) as $r) if (($r['id'] ?? '') === $id) { $rij = $r; break 2; }
        if (!$rij || ($rij['bron'] ?? '') !== 'handmatig' || ($rij['actie'] ?? '') !== 'handmatig') respond(['error' => 'Niet gevonden.'], 404);
        if (($rij['doorSlug'] ?? '') !== current_user_slug() && !heeft_rol(['admin'])) respond(['error' => 'Alleen de maker of IT kan een handmatige activiteit verwijderen.'], 403);
        $nieuw = campagne_log('handmatig', 'verwijderd', ['campagneId' => $rij['campagneId'] ?? '', 'tekst' => $rij['tekst'] ?? '', 'extra' => ['id' => $id]]);
        if ($nieuw === '') respond(['error' => 'Opslaan in het logboek is niet gelukt (schrijfrechten op data/?).'], 500);
        respond(['ok' => true]);
        break;
    }

    case 'logregel_verwijderen': {   // Alleen vaste IT: een regel definitief uit het logboek halen (zonder spoor) of het hele logboek leegmaken (er blijft één regel achter die dat vastlegt). Onder een bestandsslot, zodat een gelijktijdig toegevoegde regel niet verloren gaat.
        if (!heeft_vaste_it()) respond(['error' => 'Alleen vaste IT mag het logboek opschonen.'], 403);
        $in = json_input();
        $n = campagnelog_regel_wissen($in['id'] ?? '');
        if ($n === 0) respond(['error' => 'Niet gevonden.'], 404);
        respond(['ok' => true, 'gewist' => $n]);
        break;
    }

    case 'log_wissen': {
        if (!heeft_vaste_it()) respond(['error' => 'Alleen vaste IT mag het logboek opschonen.'], 403);
        respond(['ok' => true, 'gewist' => campagnelog_leegmaken()]);
        break;
    }

    case 'koppeling_bijwerken': {
        $in = json_input();
        $soort = (string)($in['soort'] ?? '');
        $cid = cl_campagne_id($in['campagneId'] ?? '');
        if ($cid !== '' && !isset(campagne_online_alle()[$cid])) respond(['error' => 'Kies een online campagne.'], 400);
        if ($soort === 'mail') { $it = mail_lees($in['id'] ?? ''); $pad = $it ? mail_pad($it['id']) : ''; }
        elseif ($soort === 'social') { $it = social_lees($in['id'] ?? ''); $pad = $it ? social_pad($it['id']) : ''; }
        else respond(['error' => 'Dit onderdeel bestaat niet (meer).'], 400);
        if (!$it) respond(['error' => 'Dit onderdeel bestaat niet (meer).'], 404);
        $van = (string)($it['campagneId'] ?? '');
        if ($van !== $cid) {
            $it['campagneId'] = $cid === '' ? null : $cid;
            write_json($pad, $it);
            campagne_log($soort, $soort . '_gekoppeld', ['campagneId' => $cid !== '' ? $cid : $van, 'itemId' => $it['id'], 'naam' => $it['naam'] ?? '', 'extra' => ['van' => $van, 'naar' => $cid]]);
        }
        respond(['ok' => true]);
        break;
    }

    case 'cijfers_bijwerken': {
        $in = json_input();
        $doel = (string)($in['campagneId'] ?? '*');
        if ($doel !== '*' && $doel !== '-') $doel = cl_campagne_id($doel);
        if (!rate_limit_toegestaan('camp_cijfers_' . current_user_slug(), 20, 600)) respond(['error' => 'Even rustig aan — probeer het over een paar minuten opnieuw.'], 429);
        rate_limit_registreer('camp_cijfers_' . current_user_slug());
        @set_time_limit(120);
        $inDoel = function ($it) use ($doel) { $c = (string)($it['campagneId'] ?? ''); return $doel === '*' || ($doel === '-' ? $c === '' : $c === $doel); };
        $max = 25; $n = 0; $meer = false; $klaarM = 0; $klaarP = 0; $fouten = []; $groep = [];
        foreach (mail_alle() as $m) {
            if (!$inDoel($m)) continue;
            $prov = $m['externProvider'] ?? (!empty($m['lapostaCampaignId']) ? 'laposta' : '');
            if ($prov === '' || !mail_extern_id($m, $prov) || !in_array($m['status'] ?? '', ['doorgezet', 'ingepland', 'verzonden'], true)) continue;
            if ($n >= $max) { $meer = true; break; }
            $n++;
            [$c, $f] = mail_cijfers_ophalen($m);
            $naam = ($m['naam'] ?? '') !== '' ? $m['naam'] : ($m['onderwerp'] ?? '');
            if ($f) { $fouten[] = $naam . ': ' . $f; continue; }
            $m['cijfers'] = $c + ['opgehaald' => time() * 1000, 'dienst' => $prov];
            if ($c['verzonden'] > 0 && in_array($m['status'], ['doorgezet', 'ingepland'], true)) {
                $m['status'] = 'verzonden';
                campagne_log('mail', 'mail_verzonden', ['itemId' => $m['id'], 'naam' => $naam, 'campagneId' => $m['campagneId'] ?? '', 'tekst' => mail_provider_naam($prov)]);
            }
            write_json(mail_pad($m['id']), $m);
            $klaarM++; $k = (string)($m['campagneId'] ?? ''); $groep[$k]['m'] = ($groep[$k]['m'] ?? 0) + 1;
        }
        foreach (social_alle() as $p) {
            if (!$inDoel($p)) continue;
            if (($p['externProvider'] ?? '') !== 'brightbean' || bb_dialect() !== 'platform' || social_sleutel('brightbean') === '') continue;
            if (!array_filter($p['resultaten'] ?? [], function ($r) { return !empty($r['ok']) && empty($r['ingetrokken']); })) continue;
            if ($n >= $max) { $meer = true; break; }
            $n++;
            [$uit, $f] = social_post_cijfers_ophalen($p);
            if ($f) $fouten[] = ($p['naam'] ?? '') . ': ' . implode(' ', $f);
            if (!$uit) continue;
            $p['cijfers'] = cl_post_cijfers($uit);
            write_json(social_pad($p['id']), $p);
            $klaarP++; $k = (string)($p['campagneId'] ?? ''); $groep[$k]['p'] = ($groep[$k]['p'] ?? 0) + 1;
        }
        foreach ($groep as $k => $g) {
            if (!empty($g['m'])) campagne_log('mail', 'mail_cijfers', ['campagneId' => $k, 'extra' => ['aantal' => $g['m']]]);
            if (!empty($g['p'])) campagne_log('social', 'social_cijfers', ['campagneId' => $k, 'extra' => ['aantal' => $g['p']]]);
        }
        respond(['mails' => $klaarM, 'posts' => $klaarP, 'fouten' => $fouten, 'meer' => $meer]);
        break;
    }

    default:
        respond(['error' => 'Niet gevonden.'], 404);
}
