<?php
// Pixabay connection for the flyer editor: search and fetch a single image. The API key lives on the server only (data/pixabay_sleutel.php or the constant PIXABAY_API_KEY) and never goes to the browser.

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
// Only addresses on Pixabay itself are followed or handed to the browser (https; http only if PIXABAY_CDN_HOSTS is set, for tests). The browser sends only a number, never an address.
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
// Our own small GET helper: Pixabay answers an invalid key with plain text (not JSON), and for the image we want a hard size cap. Follows no redirects.
/** @return array [httpStatus, body|null, foutTekst|null] */
function pixabay_http($url, $maxBytes, $binair = false) {
    if (!function_exists('curl_init')) return [0, null, 'This server has no cURL; the Pixabay connection cannot work.'];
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
    if ($teGroot) return [$status, null, 'The image is too large to fetch.'];
    if ($ok === false) return [0, null, sprintf('No connection to Pixabay%s.', $cerr ? ' (' . $cerr . ')' : '')];
    return [$status, $buf, null];
}

// Frugal with the key: per user, per IP address and together below the Pixabay limit (100 per 60 seconds).
/** @return array [httpStatus, json|null, foutTekst|null] */
function pixabay_aanroep($params, $sleutel = null) {
    $k = $sleutel === null ? pixabay_sleutel() : $sleutel;
    if ($k === '') return [0, null, 'Pixabay is not connected yet. Ask IT to set up a (free) API key.'];
    if (!rate_limit_toegestaan('pixabay_globaal', 80, 60)) return [429, null, 'Pixabay is busy right now. Try again in a minute.'];
    rate_limit_registreer('pixabay_globaal');
    $url = rtrim(PIXABAY_API_BASE, '/') . '/?' . http_build_query(array_merge(['key' => $k], $params), '', '&', PHP_QUERY_RFC3986);
    [$st, $body, $fout] = pixabay_http($url, 2 * 1048576);
    if ($fout) return [$st, null, str_replace($k, '…', $fout)];
    if ($st === 400 && stripos((string)$body, 'key') !== false) return [400, null, 'Pixabay does not accept this API key.'];
    if ($st === 429) return [429, null, 'Pixabay is busy right now. Try again in a minute.'];
    $json = $st === 200 ? json_decode((string)$body, true) : null;
    if (!is_array($json)) return [$st, null, sprintf('Unexpected reply from Pixabay (HTTP %d).', $st)];
    return [200, $json, null];
}

// ---- Cache ------------------------------------------------------------------------------------------------------------
// Pixabay requires results to be cached for 24 hours; this also protects the limit of 100 requests per 60 seconds per key. The cache holds only the trimmed search results, no images.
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
    if (mb_strlen($q) < 2) return [null, 'Enter a search term (at least 2 characters).', 400];
    $type = in_array($type, ['all', 'photo', 'illustration', 'vector'], true) ? $type : 'all';
    $pagina = max(1, min(25, (int)$pagina));
    if (pixabay_sleutel() === '') return [null, 'Pixabay is not connected yet. Ask IT to set up a (free) API key.', 400];
    $ck = 'z|en|' . mb_strtolower($q) . '|' . $type . '|' . $pagina;
    $res = pixabay_cache_lees($ck);
    if ($res === null) {
        [$st, $json, $fout] = pixabay_aanroep(['q' => $q, 'lang' => 'en', 'image_type' => $type, 'safesearch' => 'true', 'per_page' => PIXABAY_PER_PAGINA, 'page' => $pagina]);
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
    [$st, $json, $fout] = pixabay_aanroep(['id' => $id, 'lang' => 'en']);
    if ($fout) return [null, $fout, $st === 429 ? 429 : ($st === 400 ? 400 : 502)];
    $h = $json['hits'][0] ?? null;
    if (!is_array($h) || (int)($h['id'] ?? 0) !== (int)$id) return [null, 'This image no longer exists on Pixabay.', 404];
    $rec = ['id' => (int)$id, 'groot' => (string)($h['largeImageURL'] ?? ''), 'auteur' => pixabay_tekst($h['user'] ?? '', 60), 'tags' => pixabay_tekst($h['tags'] ?? '', 120),
            'pagina' => pixabay_url_ok((string)($h['pageURL'] ?? '')) ? (string)$h['pageURL'] : '', 'b' => (int)($h['imageWidth'] ?? 0), 'h' => (int)($h['imageHeight'] ?? 0)];
    pixabay_cache_schrijf($ck, $rec);
    return [$rec, null, 200];
}
// The image is not stored on the server: it goes to the browser as a data URL and becomes part of the design there (so nothing links permanently to Pixabay).
/** @return array [resultaat|null, foutTekst|null, httpStatus] */
function pixabay_afbeelding($id) {
    $id = (int)$id;
    if ($id <= 0) return [null, 'This image no longer exists on Pixabay.', 404];
    if (pixabay_sleutel() === '') return [null, 'Pixabay is not connected yet. Ask IT to set up a (free) API key.', 400];
    for ($poging = 0; $poging < 2; $poging++) {
        [$rec, $fout, $code] = pixabay_record($id, $poging > 0);
        if ($fout) return [null, $fout, $code];
        if (!pixabay_url_ok($rec['groot'])) return [null, 'Pixabay returned an address outside Pixabay; the image was not fetched.', 502];
        [$st, $data, $fout] = pixabay_http($rec['groot'], 8 * 1048576, true);
        if ($fout) return [null, $fout, 502];
        if ($st === 200 && is_string($data) && $data !== '') {
            $mime = pixabay_afbeeldingstype($data);
            if (!$mime) return [null, 'The image has an unknown file type.', 502];
            return [['src' => 'data:' . $mime . ';base64,' . base64_encode($data), 'id' => $rec['id'], 'auteur' => $rec['auteur'], 'tags' => $rec['tags'], 'pagina' => $rec['pagina'], 'b' => $rec['b'], 'h' => $rec['h']], null, 200];
        }
        if (!in_array($st, [403, 404, 410], true)) break;       // verlopen adres? dan één keer vers opvragen
    }
    return [null, 'The image could not be fetched. Try again later.', 502];
}

// ---- Gastlinks --------------------------------------------------------------------------------------------------------
// Guest links: people outside the committee can use the flyer editor without an account. The link holds a secret (128 random bits); the server stores only its hash, so a leak of data/ yields no working links. A guest can do nothing but fetch logos and Pixabay images; the design stays in the guest's browser.
// Who may do what: every member with an account of their own (so every PI liaison too) creates guest links and manages their own; IT, the chair, the Media Coordinator and the PI Social Media Coordinator see and manage all links and choose the validity themselves.
const FLYER_GAST_BEHEER = ['admin', 'chair', 'media_coordinator', 'social_media_coordinator'];
// The only actions that work with a guest link; anything else gives 403.
const FLYER_GAST_ACTIES = ['logos', 'logo_importeren', 'pixabay_status', 'pixabay_zoeken', 'pixabay_importeren'];
// Limits: at most FLYER_GAST_MAX active links in total, at most FLYER_GAST_MAX_EIGEN active links per member without a manager role, who choose from FLYER_GAST_DAGEN_EIGEN days. Expired or revoked links stay in the list for FLYER_GAST_BEWAAR_DAGEN more days.
const FLYER_GAST_MAX = 100;
const FLYER_GAST_MAX_EIGEN = 10;
const FLYER_GAST_DAGEN_EIGEN = [7, 30, 90];
const FLYER_GAST_BEWAAR_DAGEN = 180;
// Manager: sees and manages everyone's links and chooses the validity freely (also 1 year or unlimited).
function flyer_gast_mag_beheren() { return heeft_rol(FLYER_GAST_BEHEER); }
// May create a guest link: every logged-in member with an existing account, not the demo account. A deleted account with a session still running therefore does not count.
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
// Read, change and write under one file lock so that two simultaneous changes cannot overwrite each other.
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
// Checks the guest link (hash, not revoked, not expired). Failed attempts are counted per IP address: too many gives 429.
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
// Own links: the owner is the account (doorId, never in the output). Links without a doorId (from before this rule) are for managers only.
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
    if ($label === '') return [null, 'Give the guest link a name (who is it for?).', 400];
    $alles = flyer_gast_mag_beheren();
    $dagen = in_array((int)$dagen, $alles ? [7, 30, 90, 365, 0] : FLYER_GAST_DAGEN_EIGEN, true) ? (int)$dagen : 30;
    $token = bin2hex(random_bytes(16));
    $id = 'g' . bin2hex(random_bytes(4));
    $nu = time();
    $naam = mb_substr((string)($_SESSION['user_name'] ?? ''), 0, 80);
    $uid = (string)($_SESSION['user_id'] ?? '');
    $res = flyer_gasten_wijzig(static function (&$d) use ($token, $id, $label, $dagen, $nu, $naam, $uid, $alles) {
        // Tidy up under the same lock: links that expired or were revoked more than FLYER_GAST_BEWAAR_DAGEN days ago disappear. Only active links count towards the limits.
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
    if ($res === null) return [null, 'The guest link could not be saved (write permission on data/?).', 500];
    if ($res === 'max') return [null, sprintf('There are already %d active guest links. Revoke an old one first.', FLYER_GAST_MAX), 400];
    if ($res === 'max_eigen') return [null, sprintf('You already have %d active guest links. Revoke one first.', FLYER_GAST_MAX_EIGEN), 400];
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
    return $res ? [true, null, 200] : [false, 'This guest link is not in the list.', 404];
}
function flyer_gast_verwijder($id, $alles = false) {
    $res = flyer_gasten_wijzig(static function (&$d) use ($id, $alles) {
        if (!isset($d[$id]) || !is_array($d[$id])) return false;
        if (!$alles && !flyer_gast_eigen($d[$id])) return false;
        unset($d[$id]);
        return true;
    });
    return $res ? [true, null, 200] : [false, 'This guest link is not in the list.', 404];
}

