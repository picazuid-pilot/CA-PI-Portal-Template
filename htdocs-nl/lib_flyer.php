<?php
// Pixabay-koppeling voor de flyer-editor: zoeken en één afbeelding ophalen. De API-sleutel staat alleen op de server (data/pixabay_sleutel.php of de constante PIXABAY_API_KEY) en gaat nooit naar de browser.

if (!defined('PIXABAY_API_BASE')) define('PIXABAY_API_BASE', 'https://pixabay.com/api/');
const PIXABAY_PER_PAGINA = 20;

// ---- Sleutel ----------------------------------------------------------------------------------------------------------
function pixabay_sleutel_pad() { return DATA_DIR . '/pixabay_sleutel.php'; }
function pixabay_sleutel_in_config() { return defined('PIXABAY_API_KEY') && PIXABAY_API_KEY !== ''; }
function pixabay_sleutel() {
    if (pixabay_sleutel_in_config()) return (string)PIXABAY_API_KEY;
    $pad = pixabay_sleutel_pad();
    if (!is_file($pad)) return '';
    $k = (static function ($p) { return include $p; })($pad);
    return is_string($k) ? $k : '';
}
function pixabay_sleutel_geldig($k) { return is_string($k) && preg_match('/^[A-Za-z0-9_\-]{10,80}$/', $k) === 1; }
function pixabay_sleutel_opslaan($sleutel) {
    $pad = pixabay_sleutel_pad();
    if ($sleutel === '') { if (is_file($pad)) @unlink($pad); return true; }
    $ok = @file_put_contents($pad, "<?php\nreturn " . var_export($sleutel, true) . ";\n", LOCK_EX) !== false;
    if ($ok) @chmod($pad, 0640);
    return $ok;
}

// ---- Adressen ---------------------------------------------------------------------------------------------------------
// Alleen adressen op Pixabay zelf worden gevolgd of aan de browser doorgegeven (https; http alleen als PIXABAY_CDN_HOSTS is gezet, voor tests). De browser stuurt alleen een nummer, nooit een adres.
function pixabay_hosts() {
    $h = defined('PIXABAY_CDN_HOSTS') && is_array(PIXABAY_CDN_HOSTS) ? PIXABAY_CDN_HOSTS : ['pixabay.com'];
    return array_values(array_filter(array_map(static function ($x) { return strtolower(trim((string)$x)); }, $h)));
}
function pixabay_url_ok($url) {
    if (!is_string($url) || $url === '' || strlen($url) > 600 || preg_match('/[\x00-\x20\x7F"<>\\\\^`{|}]/', $url)) return false;
    $d = parse_url($url);
    if (!$d || empty($d['host']) || empty($d['scheme']) || isset($d['user']) || isset($d['pass'])) return false;
    $schema = strtolower($d['scheme']);
    if ($schema !== 'https' && !($schema === 'http' && defined('PIXABAY_CDN_HOSTS'))) return false;
    $host = strtolower($d['host']);
    foreach (pixabay_hosts() as $ok) {
        if ($host === $ok || substr($host, -(strlen($ok) + 1)) === '.' . $ok) return true;
    }
    return false;
}

// ---- HTTP -------------------------------------------------------------------------------------------------------------
// Eigen kleine GET-helper: Pixabay geeft bij een ongeldige sleutel gewone tekst terug (geen JSON), en voor de afbeelding willen we een harde bovengrens op de grootte. Volgt geen doorverwijzingen.
/** @return array [httpStatus, body|null, foutTekst|null] */
function pixabay_http($url, $maxBytes, $binair = false) {
    if (!function_exists('curl_init')) return [0, null, 'Op deze server ontbreekt cURL; de Pixabay-koppeling kan niet werken.'];
    $buf = ''; $teGroot = false;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXFILESIZE => $maxBytes,
        CURLOPT_USERAGENT => 'PI-Werkportaal/1.0', CURLOPT_HTTPHEADER => ['Accept: ' . ($binair ? 'image/*' : 'application/json')],
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_WRITEFUNCTION => static function ($c, $data) use (&$buf, &$teGroot, $maxBytes) {
            if (strlen($buf) + strlen($data) > $maxBytes) { $teGroot = true; return 0; }
            $buf .= $data;
            return strlen($data);
        },
    ]);
    $ok = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $cerr = curl_error($ch);
    if (curl_errno($ch) === 63) $teGroot = true;        // CURLE_FILESIZE_EXCEEDED
    curl_close($ch);
    if ($teGroot) return [$status, null, 'De afbeelding is te groot om op te halen.'];
    if ($ok === false) return [0, null, sprintf('Geen verbinding met Pixabay%s.', $cerr ? ' (' . $cerr . ')' : '')];
    return [$status, $buf, null];
}

// Zuinig met de sleutel: per gebruiker, per IP-adres en samen onder de limiet van Pixabay (100 per 60 seconden).
/** @return array [httpStatus, json|null, foutTekst|null] */
function pixabay_aanroep($params, $sleutel = null) {
    $k = $sleutel === null ? pixabay_sleutel() : $sleutel;
    if ($k === '') return [0, null, 'Pixabay is nog niet gekoppeld. Vraag IT om een (gratis) API-sleutel in te stellen.'];
    if (!rate_limit_toegestaan('pixabay_globaal', 80, 60)) return [429, null, 'Pixabay is op dit moment druk. Probeer het over een minuutje opnieuw.'];
    rate_limit_registreer('pixabay_globaal');
    $url = rtrim(PIXABAY_API_BASE, '/') . '/?' . http_build_query(array_merge(['key' => $k], $params), '', '&', PHP_QUERY_RFC3986);
    [$st, $body, $fout] = pixabay_http($url, 2 * 1048576);
    if ($fout) return [$st, null, str_replace($k, '…', $fout)];
    if ($st === 400 && stripos((string)$body, 'key') !== false) return [400, null, 'Pixabay accepteert deze API-sleutel niet.'];
    if ($st === 429) return [429, null, 'Pixabay is op dit moment druk. Probeer het over een minuutje opnieuw.'];
    $json = $st === 200 ? json_decode((string)$body, true) : null;
    if (!is_array($json)) return [$st, null, sprintf('Onverwacht antwoord van Pixabay (HTTP %d).', $st)];
    return [200, $json, null];
}

// ---- Cache ------------------------------------------------------------------------------------------------------------
// Pixabay eist dat resultaten 24 uur worden bewaard (cache); dat spaart ook de limiet van 100 aanvragen per 60 seconden per sleutel. De cache bevat alleen de ingekorte zoekresultaten, geen afbeeldingen.
function pixabay_cache_dir() { return DATA_DIR . '/flyer_pixabay_cache'; }
function pixabay_cache_lees($sleutel) {
    $pad = pixabay_cache_dir() . '/' . sha1($sleutel) . '.json';
    if (!is_file($pad) || filemtime($pad) < time() - 86400) return null;
    $d = json_decode((string)@file_get_contents($pad), true);
    return is_array($d) ? $d : null;
}
function pixabay_cache_schrijf($sleutel, $data) {
    $dir = pixabay_cache_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) return;
    @file_put_contents($dir . '/' . sha1($sleutel) . '.json', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    $files = glob($dir . '/*.json') ?: [];
    if (count($files) > 300) {                       // opruimen: verlopen en oudste eerst
        usort($files, static function ($a, $b) { return filemtime($a) <=> filemtime($b); });
        foreach (array_slice($files, 0, count($files) - 250) as $f) @unlink($f);
    }
    foreach ($files as $f) if (filemtime($f) < time() - 86400) @unlink($f);
}

// ---- Zoeken -----------------------------------------------------------------------------------------------------------
function pixabay_tekst($t, $max) { return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$t)), 0, $max); }
function pixabay_treffer_schoon($h) {
    if (!is_array($h)) return null;
    $id = (int)($h['id'] ?? 0);
    $voorbeeld = (string)($h['previewURL'] ?? '');
    if ($id <= 0 || !pixabay_url_ok($voorbeeld)) return null;
    $pagina = (string)($h['pageURL'] ?? '');
    $type = (string)($h['type'] ?? '');
    return [
        'id' => $id, 'tags' => pixabay_tekst($h['tags'] ?? '', 120), 'voorbeeld' => $voorbeeld,
        'vb' => (int)($h['previewWidth'] ?? 0), 'vh' => (int)($h['previewHeight'] ?? 0),
        'b' => (int)($h['imageWidth'] ?? 0), 'h' => (int)($h['imageHeight'] ?? 0),
        'auteur' => pixabay_tekst($h['user'] ?? '', 60), 'pagina' => pixabay_url_ok($pagina) ? $pagina : '',
        'soort' => in_array($type, ['photo', 'illustration', 'vector', 'vector/svg'], true) ? $type : '',
    ];
}
/** @return array [resultaat|null, foutTekst|null, httpStatus] */
function pixabay_zoeken($q, $type, $pagina) {
    $q = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$q)), 0, 100);
    if (mb_strlen($q) < 2) return [null, 'Typ een zoekwoord (minstens 2 tekens).', 400];
    $type = in_array($type, ['all', 'photo', 'illustration', 'vector'], true) ? $type : 'all';
    $pagina = max(1, min(25, (int)$pagina));
    if (pixabay_sleutel() === '') return [null, 'Pixabay is nog niet gekoppeld. Vraag IT om een (gratis) API-sleutel in te stellen.', 400];
    $ck = 'z|nl|' . mb_strtolower($q) . '|' . $type . '|' . $pagina;
    $res = pixabay_cache_lees($ck);
    if ($res === null) {
        [$st, $json, $fout] = pixabay_aanroep(['q' => $q, 'lang' => 'nl', 'image_type' => $type, 'safesearch' => 'true', 'per_page' => PIXABAY_PER_PAGINA, 'page' => $pagina]);
        if ($fout) return [null, $fout, $st === 429 ? 429 : ($st === 400 ? 400 : 502)];
        $hits = [];
        foreach (($json['hits'] ?? []) as $h) { $s = pixabay_treffer_schoon($h); if ($s) $hits[] = $s; }
        $res = ['totaal' => (int)($json['totalHits'] ?? count($hits)), 'hits' => $hits];
        pixabay_cache_schrijf($ck, $res);
    }
    $res['pagina'] = $pagina;
    $res['meer'] = $pagina * PIXABAY_PER_PAGINA < $res['totaal'] && count($res['hits']) > 0;
    return [$res, null, 200];
}

// ---- Eén afbeelding ophalen ----------------------------------------------------------------------------------------
function pixabay_afbeeldingstype($data) {
    if (strncmp($data, "\xFF\xD8\xFF", 3) === 0) return 'image/jpeg';
    if (strncmp($data, "\x89PNG\r\n\x1a\n", 8) === 0) return 'image/png';
    if (strncmp($data, 'GIF8', 4) === 0) return 'image/gif';
    if (strlen($data) > 12 && substr($data, 0, 4) === 'RIFF' && substr($data, 8, 4) === 'WEBP') return 'image/webp';
    return null;
}
/** @return array [record|null, foutTekst|null, httpStatus] het Pixabay-record van één afbeelding */
function pixabay_record($id, $vers) {
    $ck = 'i|' . $id;
    if (!$vers && ($c = pixabay_cache_lees($ck)) !== null) return [$c, null, 200];
    [$st, $json, $fout] = pixabay_aanroep(['id' => $id, 'lang' => 'nl']);
    if ($fout) return [null, $fout, $st === 429 ? 429 : ($st === 400 ? 400 : 502)];
    $h = $json['hits'][0] ?? null;
    if (!is_array($h) || (int)($h['id'] ?? 0) !== (int)$id) return [null, 'Deze afbeelding bestaat niet meer bij Pixabay.', 404];
    $rec = ['id' => (int)$id, 'groot' => (string)($h['largeImageURL'] ?? ''), 'auteur' => pixabay_tekst($h['user'] ?? '', 60), 'tags' => pixabay_tekst($h['tags'] ?? '', 120),
            'pagina' => pixabay_url_ok((string)($h['pageURL'] ?? '')) ? (string)$h['pageURL'] : '', 'b' => (int)($h['imageWidth'] ?? 0), 'h' => (int)($h['imageHeight'] ?? 0)];
    pixabay_cache_schrijf($ck, $rec);
    return [$rec, null, 200];
}
// De afbeelding wordt niet op de server bewaard: ze gaat als data-URL naar de browser en wordt daar onderdeel van het ontwerp (zo hoeft er nergens permanent naar Pixabay verwezen te worden).
/** @return array [resultaat|null, foutTekst|null, httpStatus] */
function pixabay_afbeelding($id) {
    $id = (int)$id;
    if ($id <= 0) return [null, 'Deze afbeelding bestaat niet meer bij Pixabay.', 404];
    if (pixabay_sleutel() === '') return [null, 'Pixabay is nog niet gekoppeld. Vraag IT om een (gratis) API-sleutel in te stellen.', 400];
    for ($poging = 0; $poging < 2; $poging++) {
        [$rec, $fout, $code] = pixabay_record($id, $poging > 0);
        if ($fout) return [null, $fout, $code];
        if (!pixabay_url_ok($rec['groot'])) return [null, 'Pixabay gaf een adres buiten Pixabay; de afbeelding is niet opgehaald.', 502];
        [$st, $data, $fout] = pixabay_http($rec['groot'], 8 * 1048576, true);
        if ($fout) return [null, $fout, 502];
        if ($st === 200 && is_string($data) && $data !== '') {
            $mime = pixabay_afbeeldingstype($data);
            if (!$mime) return [null, 'De afbeelding heeft een onbekend bestandstype.', 502];
            return [['src' => 'data:' . $mime . ';base64,' . base64_encode($data), 'id' => $rec['id'], 'auteur' => $rec['auteur'], 'tags' => $rec['tags'], 'pagina' => $rec['pagina'], 'b' => $rec['b'], 'h' => $rec['h']], null, 200];
        }
        if (!in_array($st, [403, 404, 410], true)) break;       // verlopen adres? dan één keer vers opvragen
    }
    return [null, 'De afbeelding kon niet worden opgehaald. Probeer het later opnieuw.', 502];
}

// ---- Gastlinks --------------------------------------------------------------------------------------------------------
// Gastlinks: mensen buiten het comité kunnen de flyer-editor gebruiken zonder account. De link bevat een geheim (128 bits, willekeurig); op de server staat alleen de hash ervan, dus een lek van data/ geeft geen werkende links. Een gast kan niets anders dan logo's en Pixabay-afbeeldingen ophalen; het ontwerp blijft in de browser van de gast.
// Wie wat mag: elk lid met een eigen account (dus ook elke PI liaison) maakt gastlinks en beheert de eigen links; IT, de voorzitter, de Media Coördinator en de PI Coördinator Social Media zien en beheren alle links en kiezen de geldigheid zelf.
const FLYER_GAST_BEHEER = ['admin', 'voorzitter', 'media_coordinator', 'social_media_coordinator'];
// De enige acties die met een gastlink werken; alles hierbuiten geeft 403.
const FLYER_GAST_ACTIES = ['logos', 'logo_importeren', 'pixabay_status', 'pixabay_zoeken', 'pixabay_importeren'];
// Grenzen: samen maximaal FLYER_GAST_MAX actieve links, per lid zonder beheerrol maximaal FLYER_GAST_MAX_EIGEN actieve links, en zij kiezen uit FLYER_GAST_DAGEN_EIGEN dagen. Verlopen of ingetrokken links blijven nog FLYER_GAST_BEWAAR_DAGEN dagen in de lijst staan.
const FLYER_GAST_MAX = 100;
const FLYER_GAST_MAX_EIGEN = 10;
const FLYER_GAST_DAGEN_EIGEN = [7, 30, 90];
const FLYER_GAST_BEWAAR_DAGEN = 180;
// Beheerder: ziet en beheert de links van iedereen en kiest zelf de geldigheid (ook 1 jaar of onbeperkt).
function flyer_gast_mag_beheren() { return heeft_rol(FLYER_GAST_BEHEER); }
// Mag een gastlink maken: elk ingelogd lid met een bestaand account, niet het demo-account. Een verwijderd account met een nog lopende sessie telt dus niet mee.
function flyer_gast_mag_aanmaken() {
    $uid = (string)($_SESSION['user_id'] ?? '');
    if ($uid === '' || is_demo_gebruiker()) return false;
    foreach (read_json(DATA_DIR . '/users.json', []) as $u) {
        if (is_array($u) && ($u['id'] ?? null) === $uid) return true;
    }
    return false;
}
function flyer_gasten_pad() { return DATA_DIR . '/flyer_gasten.json'; }
function flyer_gast_hash($token) { return hash('sha256', (string)$token); }
function flyer_gast_token_ok($t) { return is_string($t) && preg_match('/^[0-9a-f]{32}$/', $t) === 1; }
// Lezen, wijzigen en schrijven onder één bestandsslot, zodat twee tegelijkse wijzigingen elkaar niet overschrijven.
function flyer_gasten_wijzig($fn) {
    $pad = flyer_gasten_pad();
    ensure_dir(dirname($pad));
    $fh = fopen($pad, 'c+');
    if (!$fh) return null;
    flock($fh, LOCK_EX);
    $d = json_decode((string)stream_get_contents($fh), true);
    if (!is_array($d)) $d = [];
    $uit = $fn($d);
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    @chmod($pad, 0640);
    return $uit;
}
function flyer_gast_status($r, $nu = null) {
    $nu = $nu ?? time();
    if (!empty($r['ingetrokken'])) return 'ingetrokken';
    if (!empty($r['verlooptOp']) && $r['verlooptOp'] < $nu) return 'verlopen';
    return 'actief';
}
function flyer_gast_zoek($token) {
    if (!flyer_gast_token_ok($token)) return null;
    $h = flyer_gast_hash($token);
    foreach (read_json(flyer_gasten_pad(), []) as $r) {
        if (is_array($r) && isset($r['hash']) && is_string($r['hash']) && hash_equals($r['hash'], $h)) return flyer_gast_status($r) === 'actief' ? $r : null;
    }
    return null;
}
// Controleert de gastlink (hash, niet ingetrokken, niet verlopen). Mislukte pogingen worden per IP-adres geteld: bij te veel pogingen volgt 429.
/** @return array [record|null, httpStatus] */
function flyer_gast_controle($token) {
    $sleutel = 'flyer_gast_fout_' . klant_ip();
    if (!rate_limit_toegestaan($sleutel, 20, 900)) return [null, 429];
    $r = flyer_gast_zoek($token);
    if (!$r) { rate_limit_registreer($sleutel); return [null, 403]; }
    return [$r, 200];
}
function flyer_gast_gebruikt($id) {
    flyer_gasten_wijzig(static function (&$d) use ($id) {
        if (!isset($d[$id])) return;
        $d[$id]['laatst'] = time();
        $d[$id]['aantal'] = (int)($d[$id]['aantal'] ?? 0) + 1;
    });
}
function flyer_gast_publiek($r) {
    return ['id' => $r['id'], 'label' => (string)($r['label'] ?? ''), 'door' => (string)($r['door'] ?? ''), 'aangemaakt' => (int)($r['aangemaakt'] ?? 0),
            'verlooptOp' => !empty($r['verlooptOp']) ? (int)$r['verlooptOp'] : null, 'laatst' => !empty($r['laatst']) ? (int)$r['laatst'] : null,
            'aantal' => (int)($r['aantal'] ?? 0), 'status' => flyer_gast_status($r), 'ingetrokkenDoor' => (string)($r['ingetrokkenDoor'] ?? '')];
}
// Eigen links: de eigenaar is het account (doorId, nooit in de uitvoer). Links zonder doorId (van vóór deze regel) zijn alleen voor beheerders.
function flyer_gast_eigen($r) {
    $uid = (string)($_SESSION['user_id'] ?? '');
    return $uid !== '' && is_array($r) && ($r['doorId'] ?? '') === $uid;
}
function flyer_gast_lijst($alles = false) {
    $lijst = array_values(array_filter(read_json(flyer_gasten_pad(), []), 'is_array'));
    if (!$alles) $lijst = array_values(array_filter($lijst, 'flyer_gast_eigen'));
    usort($lijst, static function ($a, $b) { return ($b['aangemaakt'] ?? 0) <=> ($a['aangemaakt'] ?? 0); });
    return array_map('flyer_gast_publiek', $lijst);
}
/** @return array [record+token|null, foutTekst|null, httpStatus] */
function flyer_gast_maak($label, $dagen) {
    $label = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$label))), 0, 60);
    if ($label === '') return [null, 'Geef de gastlink een naam (voor wie is hij?).', 400];
    $alles = flyer_gast_mag_beheren();
    $dagen = in_array((int)$dagen, $alles ? [7, 30, 90, 365, 0] : FLYER_GAST_DAGEN_EIGEN, true) ? (int)$dagen : 30;
    $token = bin2hex(random_bytes(16));
    $id = 'g' . bin2hex(random_bytes(4));
    $nu = time();
    $naam = mb_substr((string)($_SESSION['user_name'] ?? ''), 0, 80);
    $uid = (string)($_SESSION['user_id'] ?? '');
    $res = flyer_gasten_wijzig(static function (&$d) use ($token, $id, $label, $dagen, $nu, $naam, $uid, $alles) {
        // Opruimen onder hetzelfde slot: links die al langer dan FLYER_GAST_BEWAAR_DAGEN dagen verlopen of ingetrokken zijn, verdwijnen. Alleen actieve links tellen mee voor de grenzen.
        foreach ($d as $k => $r) {
            if (!is_array($r)) { unset($d[$k]); continue; }
            $einde = !empty($r['ingetrokken']) ? (int)$r['ingetrokken'] : (!empty($r['verlooptOp']) && $r['verlooptOp'] < $nu ? (int)$r['verlooptOp'] : 0);
            if ($einde > 0 && $einde < $nu - FLYER_GAST_BEWAAR_DAGEN * 86400) unset($d[$k]);
        }
        $actief = 0;
        $eigen = 0;
        foreach ($d as $r) {
            if (flyer_gast_status($r, $nu) !== 'actief') continue;
            $actief++;
            if (($r['doorId'] ?? '') === $uid) $eigen++;
        }
        if ($actief >= FLYER_GAST_MAX) return 'max';
        if (!$alles && $eigen >= FLYER_GAST_MAX_EIGEN) return 'max_eigen';
        $d[$id] = ['id' => $id, 'hash' => flyer_gast_hash($token), 'label' => $label, 'door' => $naam, 'doorId' => $uid, 'aangemaakt' => $nu, 'verlooptOp' => $dagen > 0 ? $nu + $dagen * 86400 : null, 'ingetrokken' => null, 'laatst' => null, 'aantal' => 0];
        return flyer_gast_publiek($d[$id]);
    });
    if ($res === null) return [null, 'De gastlink kon niet worden opgeslagen (schrijfrechten op data/?).', 500];
    if ($res === 'max') return [null, sprintf('Er zijn al %d actieve gastlinks. Trek eerst een oude in.', FLYER_GAST_MAX), 400];
    if ($res === 'max_eigen') return [null, sprintf('Je hebt al %d actieve gastlinks. Trek er eerst een in.', FLYER_GAST_MAX_EIGEN), 400];
    return [$res + ['token' => $token], null, 200];
}
/** @return array [ok, foutTekst|null, httpStatus] */
function flyer_gast_intrek($id, $alles = false) {
    $naam = mb_substr((string)($_SESSION['user_name'] ?? ''), 0, 80);
    $res = flyer_gasten_wijzig(static function (&$d) use ($id, $naam, $alles) {
        if (!isset($d[$id]) || !is_array($d[$id])) return false;
        if (!$alles && !flyer_gast_eigen($d[$id])) return false;
        if (empty($d[$id]['ingetrokken'])) { $d[$id]['ingetrokken'] = time(); $d[$id]['ingetrokkenDoor'] = $naam; }
        return true;
    });
    return $res ? [true, null, 200] : [false, 'Deze gastlink staat niet in de lijst.', 404];
}
function flyer_gast_verwijder($id, $alles = false) {
    $res = flyer_gasten_wijzig(static function (&$d) use ($id, $alles) {
        if (!isset($d[$id]) || !is_array($d[$id])) return false;
        if (!$alles && !flyer_gast_eigen($d[$id])) return false;
        unset($d[$id]);
        return true;
    });
    return $res ? [true, null, 200] : [false, 'Deze gastlink staat niet in de lijst.', 404];
}

