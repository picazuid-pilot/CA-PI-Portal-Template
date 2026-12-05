<?php
/**
 * Social planner: prepare posts with photos and video for several networks at once, put them in the calendar and
 *
 * optionally push them to BrightBean or Postiz (which then publish to the networks). Without a connection ("manual")
 * the planner just remembers what has to be posted when and puts it in the shared calendar.
 */

require_once __DIR__ . '/lib_mail.php';   // mail_http(), mail_tekst(), mail_een_regel()

const SOCIAL_ROLLEN = ['admin', 'chair', 'social_media_coordinator'];
const SOCIAL_MAX_MEDIA = 10;
const SOCIAL_NETWERKEN = [
    'facebook'       => ['naam' => 'Facebook', 'max' => 63206, 'media' => 'optioneel'],
    'instagram'      => ['naam' => 'Instagram', 'max' => 2200, 'media' => 'verplicht'],
    'linkedin'       => ['naam' => 'LinkedIn', 'max' => 3000, 'media' => 'optioneel'],
    'x'              => ['naam' => 'X', 'max' => 280, 'media' => 'optioneel'],
    'threads'        => ['naam' => 'Threads', 'max' => 500, 'media' => 'optioneel'],
    'bluesky'        => ['naam' => 'Bluesky', 'max' => 300, 'media' => 'optioneel'],
    'mastodon'       => ['naam' => 'Mastodon', 'max' => 500, 'media' => 'optioneel'],
    'tiktok'         => ['naam' => 'TikTok', 'max' => 2200, 'media' => 'video'],
    'youtube'        => ['naam' => 'YouTube', 'max' => 5000, 'media' => 'video'],
    'pinterest'      => ['naam' => 'Pinterest', 'max' => 500, 'media' => 'afbeelding'],
    'googlebusiness' => ['naam' => 'Google Business Profile', 'max' => 1500, 'media' => 'optioneel'],
    'overig'         => ['naam' => 'Other', 'max' => 5000, 'media' => 'optioneel'],
];

// ---- Storage: one JSON file per post and per media file in data/ (that folder is protected) -------------------------------------------------------------------

function social_dir() {
    $d = DATA_DIR . '/socialposts';
    if (!is_dir($d)) @mkdir($d, 0775, true);
    return $d;
}
function social_pad($id) { return social_dir() . '/' . preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$id) . '.json'; }
function social_lees($id) { return read_json(social_pad($id), null); }
function social_alle() {
    $out = [];
    foreach (glob(social_dir() . '/*.json') ?: [] as $f) { $p = read_json($f, null); if ($p) $out[] = $p; }
    usort($out, fn($a, $b) => ($b['updatedAt'] ?? 0) <=> ($a['updatedAt'] ?? 0));
    return $out;
}
function social_media_dir() {
    $d = DATA_DIR . '/social_media';
    if (!is_dir($d)) @mkdir($d, 0775, true);
    return $d;
}
function social_media_lees($id) {
    if (!preg_match('/^[a-f0-9]{32}$/', (string)$id)) return null;
    return read_json(social_media_dir() . '/' . $id . '.json', null);
}
function social_media_bestand($rec) { return social_media_dir() . '/' . $rec['id'] . '.' . $rec['ext']; }
function social_media_schrijf($rec) { write_json(social_media_dir() . '/' . $rec['id'] . '.json', $rec); }
function social_media_verwijder($id) {
    $r = social_media_lees($id);
    if (!$r) return;
    @unlink(social_media_bestand($r));
    @unlink(social_media_dir() . '/' . $r['id'] . '.json');
}
/** Removes uploaded files that were never attached to a post (older than a day). */
function social_media_opruimen() {
    foreach (glob(social_media_dir() . '/*.json') ?: [] as $f) {
        $r = read_json($f, null);
        if ($r && empty($r['postId']) && ($r['createdAt'] ?? 0) < (time() - 86400) * 1000) social_media_verwijder($r['id']);
    }
}
/** Total space taken by the social media files (so the hosting disk does not fill up). */
function social_media_totaal() {
    $t = 0;
    foreach (glob(social_media_dir() . '/*.json') ?: [] as $f) { $r = read_json($f, null); if ($r) $t += (int)($r['grootte'] ?? 0); }
    return $t;
}
function social_ini_bytes($v) {
    $v = trim((string)$v); if ($v === '') return 0;
    $n = (float)$v; $u = strtolower(substr($v, -1));
    if ($u === 'g') $n *= 1073741824; elseif ($u === 'm') $n *= 1048576; elseif ($u === 'k') $n *= 1024;
    return (int)$n;
}
function social_max_upload() {
    $cap = (defined('SOCIAL_MEDIA_MAX_MB') ? (int)SOCIAL_MEDIA_MAX_MB : 200) * 1048576;
    $ini = array_filter([social_ini_bytes(ini_get('upload_max_filesize')), social_ini_bytes(ini_get('post_max_size'))]);
    return $ini ? min($cap, min($ini)) : $cap;
}
/** Determines the type from the contents of the file (not from the file name or what the browser claims). */
function social_media_type($tmp) {
    $info = @getimagesize($tmp);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
    if ($ext) return ['afbeelding', $ext, $info['mime']];
    $fh = @fopen($tmp, 'rb'); $kop = $fh ? (string)fread($fh, 16) : ''; if ($fh) fclose($fh);
    if (strlen($kop) >= 12 && substr($kop, 4, 4) === 'ftyp') return substr($kop, 8, 2) === 'qt' ? ['video', 'mov', 'video/quicktime'] : ['video', 'mp4', 'video/mp4'];
    if (substr($kop, 0, 4) === "\x1A\x45\xDF\xA3") return ['video', 'webm', 'video/webm'];
    return [null, null, null];
}
/** @return array [record|null, foutTekst|null] */
function social_media_opslaan($f) {
    $code = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    $max = social_max_upload();
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE || ($f['size'] ?? 0) > $max) return [null, sprintf('This file is too large; this server allows at most %d MB per file.', round($max / 1048576))];
    if ($code !== UPLOAD_ERR_OK) return [null, 'Upload failed. The file may be larger than this server allows.'];
    [$type, $ext, $mime] = social_media_type($f['tmp_name']);
    if (!$type) return [null, 'This file type is not supported. Use JPG, PNG, GIF, WebP or video (MP4, MOV, WebM).'];
    if ($type === 'afbeelding' && $f['size'] > 20 * 1048576) return [null, 'An image can be 20 MB at most.'];
    $cap = (defined('SOCIAL_MEDIA_TOTAL_MB') ? (int)SOCIAL_MEDIA_TOTAL_MB : 2000) * 1048576;
    if (social_media_totaal() + (int)$f['size'] > $cap) return [null, sprintf('The social media storage is full (%d MB). Delete old posts or ask IT to raise the limit.', (int)round($cap / 1048576))];
    $id = bin2hex(random_bytes(16));
    $rec = ['id' => $id, 'ext' => $ext, 'type' => $type, 'mime' => $mime, 'grootte' => (int)$f['size'],
        'naam' => mb_substr(preg_replace('/[^\p{L}\p{N}._\- ]/u', '', basename((string)($f['name'] ?? ''))), 0, 80) ?: ($id . '.' . $ext),
        'postId' => null, 'createdAt' => time() * 1000, 'createdBy' => current_user_slug()];
    $doel = social_media_bestand($rec);
    $ok = is_uploaded_file($f['tmp_name']) ? move_uploaded_file($f['tmp_name'], $doel) : @rename($f['tmp_name'], $doel);
    if (!$ok) return [null, 'The file could not be saved on the server.'];
    @chmod($doel, 0640);
    social_media_schrijf($rec);
    return [$rec, null];
}

// ---- Time -----------------------------------------------------------------------

function social_tz() { return defined('SOCIAL_TIMEZONE') ? SOCIAL_TIMEZONE : (defined('MAIL_TIMEZONE') ? MAIL_TIMEZONE : 'Europe/Amsterdam'); }
function social_tijdstip($datum, $tijd) {
    try { return new DateTime($datum . ' ' . $tijd, new DateTimeZone(social_tz())); } catch (Exception $e) { return null; }
}
function social_utc($dt, $ms = false) { return (clone $dt)->setTimezone(new DateTimeZone('UTC'))->format($ms ? 'Y-m-d\TH:i:s.000\Z' : 'Y-m-d\TH:i:s') . ($ms ? '' : '+00:00'); }
/** @return array [datum, tijd, fout|null] */
function social_tijd_schoon($datum, $tijd) {
    $datum = trim((string)$datum); $tijd = trim((string)$tijd);
    if ($datum === '') return ['', '', null];   // a time without a date means nothing (the screen fills in 09:00 by default)
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum) || !checkdate((int)substr($datum, 5, 2), (int)substr($datum, 8, 2), (int)substr($datum, 0, 4))) return ['', '', 'Invalid date.'];
    if ($tijd === '') $tijd = '09:00';
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $tijd)) return ['', '', 'Invalid time.'];
    return [$datum, $tijd, null];
}

// ---- Settings and keys (the API key only lives on the server and never goes to the browser) ---------------------------------------------------------------

function social_providers() {
    return [
        'handmatig'  => ['naam' => 'Manual (no connection)', 'sleutelLabel' => '', 'sleutelHint' => 'Without a connection you build the post here, put it in the calendar and post it to the networks yourself. The planner remembers what has to happen when.', 'geenSleutel' => true, 'urlLabel' => '', 'urlStandaard' => '', 'patroon' => ''],
        'brightbean' => ['naam' => 'BrightBean', 'sleutelLabel' => 'BrightBean API key', 'sleutelHint' => 'Connect your networks in BrightBean itself first. Then in BrightBean go to Settings → Workspace → API & MCP and create a key (it starts with bb_live_). Tick “Create drafts and send for approval” and, for photos and video, “Upload media”; for numbers also “Read analytics”. With “Publish and schedule without approval” on, BrightBean publishes scheduled posts without approval; with it off they wait in BrightBean’s Review list. The key is shown only once; paste it here and nowhere else. Leave the web address empty for hosted BrightBean; if you run your own BrightBean Studio server, enter its address. BrightBean itself does the posting to the networks.', 'geenSleutel' => false, 'urlLabel' => 'BrightBean web address (without /api/v1; empty = https://api-platform.brightbean.xyz)', 'urlStandaard' => 'https://api-platform.brightbean.xyz', 'patroon' => '/^[A-Za-z0-9_\-\.]{16,300}$/'],
        'postiz'     => ['naam' => 'Postiz', 'sleutelLabel' => 'Postiz API key', 'sleutelHint' => 'Get the API key from the Postiz settings (under Public API). For Postiz Cloud the address is https://api.postiz.com/public/v1; when self-hosting the address ends in /public/v1 (usually your-server/api/public/v1). Postiz itself posts to the networks. According to the Postiz documentation the API allows 30 requests per hour; the portal uses a few per post.', 'geenSleutel' => false, 'urlLabel' => 'Postiz API address (ends in /public/v1)', 'urlStandaard' => 'https://api.postiz.com/public/v1', 'patroon' => '/^[A-Za-z0-9_\-\.]{16,300}$/'],
    ];
}
function social_instellingen_pad() { return DATA_DIR . '/social_instellingen.json'; }
function social_instellingen_ruw() { return read_json(social_instellingen_pad(), []); }
function social_provider_actief() {
    $i = social_instellingen_ruw();
    $p = (string)($i['provider'] ?? (defined('SOCIAL_PROVIDER') ? SOCIAL_PROVIDER : 'handmatig'));
    return isset(social_providers()[$p]) ? $p : 'handmatig';
}
function social_provider_naam($p) { return social_providers()[$p]['naam'] ?? '?'; }
function social_extern($p) { return $p !== 'handmatig' && isset(social_providers()[$p]); }
function social_url_const($p) { return ['brightbean' => 'BRIGHTBEAN_URL', 'postiz' => 'POSTIZ_URL'][$p] ?? null; }
function social_url($p) {
    $i = social_instellingen_ruw();
    $u = trim((string)($i[$p . 'Url'] ?? ''));
    $c = social_url_const($p);
    if ($u === '' && $c && defined($c)) $u = (string)constant($c);
    return $u !== '' ? $u : (social_providers()[$p]['urlStandaard'] ?? '');
}
/** The address of a connection is set by IT but is still checked: https only and no internal network address,
 * so the server can never be made to look inside for an attacker (SSRF). Only tests can switch this off. */
function social_url_geldig($u) {
    $d = parse_url((string)$u);
    if (!$d || empty($d['host']) || isset($d['user']) || isset($d['pass']) || isset($d['query']) || isset($d['fragment'])) return false;
    $schema = strtolower($d['scheme'] ?? '');
    $los = defined('SOCIAL_ALLOW_INSECURE_URLS') && SOCIAL_ALLOW_INSECURE_URLS;
    if ($schema !== 'https' && !($los && $schema === 'http')) return false;
    if ($los) return true;
    $h = strtolower($d['host']);
    if ($h === 'localhost' || strpos($h, '[') !== false || substr($h, -6) === '.local' || substr($h, -9) === '.internal') return false;
    if (filter_var($h, FILTER_VALIDATE_IP)) return (bool)filter_var($h, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    return (bool)preg_match('/^[a-z0-9]([a-z0-9\-\.]*[a-z0-9])?$/', $h);
}
/** Also checks where the server name points to: a domain name can just as well refer to the internal network. */
function social_host_veilig($u) {
    if (defined('SOCIAL_ALLOW_INSECURE_URLS') && SOCIAL_ALLOW_INSECURE_URLS) return true;
    $h = (string)parse_url($u, PHP_URL_HOST);
    if ($h === '' || filter_var($h, FILTER_VALIDATE_IP) || !function_exists('gethostbynamel')) return true;
    $ips = @gethostbynamel($h);
    if (!$ips) return true;   // not found: the call itself then gives a clear error message
    foreach ($ips as $ip) if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    return true;
}
function social_sleutel_const($p) { return ['brightbean' => 'BRIGHTBEAN_API_KEY', 'postiz' => 'POSTIZ_API_KEY'][$p] ?? null; }
function social_sleutel_pad($p) { return DATA_DIR . '/social_sleutel_' . preg_replace('/[^a-z]/', '', $p) . '.php'; }
function social_sleutel_in_config($p) { $c = social_sleutel_const($p); return $c && defined($c) && constant($c) !== ''; }
function social_sleutel($p) {
    $c = social_sleutel_const($p);
    if ($c && defined($c) && constant($c) !== '') return (string)constant($c);
    if (!social_extern($p)) return '';
    $pad = social_sleutel_pad($p);
    if (!is_file($pad)) return '';
    $k = (static function ($f) { return include $f; })($pad);
    return is_string($k) ? $k : '';
}
function social_sleutel_opslaan($p, $sleutel) {
    if (!social_extern($p)) return false;
    $pad = social_sleutel_pad($p);
    if ($sleutel === '') { if (is_file($pad)) @unlink($pad); return true; }
    $ok = @file_put_contents($pad, "<?php\nreturn " . var_export($sleutel, true) . ";\n", LOCK_EX) !== false;
    if ($ok) @chmod($pad, 0640);
    return $ok;
}
function social_gekoppeld($p) { return !social_extern($p) || social_sleutel($p) !== ''; }

// ---- Helpers for the answers of the connections --------------------------------------------------------------------

function social_netwerk_normaliseer($s) {
    $s = strtolower(trim((string)$s));
    foreach (['facebook' => 'facebook', 'instagram' => 'instagram', 'linkedin' => 'linkedin', 'tiktok' => 'tiktok', 'youtube' => 'youtube', 'pinterest' => 'pinterest',
        'threads' => 'threads', 'bluesky' => 'bluesky', 'mastodon' => 'mastodon', 'google' => 'googlebusiness', 'gmb' => 'googlebusiness', 'twitter' => 'x'] as $deel => $net) {
        if (strpos($s, $deel) !== false) return $net;
    }
    return $s === 'x' ? 'x' : 'overig';
}
/** Takes a list out of a response, whether the service returns a bare list or an object holding a list. */
function social_lijst_uit($j, $sleutels) {
    if (!is_array($j)) return [];
    if (isset($j[0]) || $j === []) return $j;
    foreach ($sleutels as $k) if (isset($j[$k]) && is_array($j[$k])) return $j[$k];
    return [];
}
function social_id_uit($j) {
    if (!is_array($j)) return null;
    foreach (['id', 'postId', 'post_id', 'media_id', 'asset_id', 'uuid'] as $k) if (isset($j[$k]) && (is_string($j[$k]) || is_int($j[$k])) && $j[$k] !== '') return (string)$j[$k];
    foreach (['post', 'data', 'media', 'asset', 'result'] as $k) if (isset($j[$k]) && is_array($j[$k])) { $r = social_id_uit($j[$k]); if ($r !== null) return $r; }
    foreach (['posts', 'results', 'items'] as $k) if (isset($j[$k][0]) && is_array($j[$k][0])) { $r = social_id_uit($j[$k][0]); if ($r !== null) return $r; }
    if (isset($j[0]) && is_array($j[0])) return social_id_uit($j[0]);
    return null;
}

// ---- BrightBean -----------------------------------------------------------------------

function bb_basis() { return preg_replace('#/api/v1/?$#', '', rtrim(social_url('brightbean'), '/')) . '/api/v1'; }
/** BrightBean has two call styles: the hosted "platform" (key bb_live_…, api-platform.brightbean.xyz) and the self-hosted "studio".
 * We never fall back from one to the other: the choice follows the IT setting, otherwise the key, otherwise the web address. */
function bb_dialect() {
    $keuze = (string)(social_instellingen_ruw()['bbDialect'] ?? 'auto');
    if ($keuze === 'studio' || $keuze === 'platform') return $keuze;
    $k = social_sleutel('brightbean');
    if (strpos($k, 'bb_live_') === 0) return 'platform';
    if (strpos($k, 'bb_studio_') === 0) return 'studio';
    return strpos((string)parse_url(social_url('brightbean'), PHP_URL_HOST), 'api-platform.') === 0 ? 'platform' : 'studio';
}
/** Call to BrightBean. For the hosted platform we use the paths exactly as documented; for a self-hosted Studio we try the same address with/without a trailing slash
 * on a 404 or a redirect (that differs per installation). Redirects are never followed. */
function bb_aanroep($methode, $pad, $params = null, $idem = null, $opties = []) {
    $k = social_sleutel('brightbean');
    if ($k === '') return [0, null, sprintf('%s is not connected yet (API key missing).', 'BrightBean')];
    if (social_url('brightbean') === '') return [0, null, 'The address of the connection has not been set yet (ask IT).'];
    if (!social_url_geldig(social_url('brightbean')) || !social_host_veilig(social_url('brightbean'))) return [0, null, 'The address of the connection is not valid. Use an https address to a public server, without credentials in the address.'];
    $h = ['Authorization: Bearer ' . $k];
    if ($idem) $h[] = 'Idempotency-Key: ' . $idem;
    $res = mail_http('BrightBean', $methode, bb_basis() . $pad, $h, null, $params, $opties);
    if (bb_dialect() === 'studio') {
        if (in_array($res[0], [301, 302, 307, 308, 404], true)) {
            $alt = substr($pad, -1) === '/' ? rtrim($pad, '/') : $pad . '/';
            $res2 = mail_http('BrightBean', $methode, bb_basis() . $alt, $h, null, $params, $opties);
            if (!in_array($res2[0], [301, 302, 307, 308, 404], true)) return $res2;
        }
        return $res;
    }
    if ($res[0] === 403 && is_array($res[1]) && is_string($res[1]['detail'] ?? null) && trim($res[1]['detail']) !== '') {
        $res[2] = sprintf('BrightBean refuses this: %s (check the permissions of the API key, such as “Read analytics” for numbers, and which channels it covers).', mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $res[1]['detail'])), 0, 250));
    }
    return $res;
}
/** Pakt een antwoord uit dat soms in "data" of "post" zit. */
function bb_uitpakken($j, $sleutel) {
    if (!is_array($j)) return [];
    if (isset($j[$sleutel])) return $j;
    foreach (['data', 'post'] as $w) if (isset($j[$w]) && is_array($j[$w]) && isset($j[$w][$sleutel])) return $j[$w];
    return $j;
}
function bb_accounts() {
    [$st, $j, $f] = bb_aanroep('GET', '/accounts/');
    if ($f) return [[], $st, $f];
    $platform = bb_dialect() === 'platform';
    $uit = [];
    foreach (social_lijst_uit($j, ['data', 'accounts', 'results', 'items']) as $a) {
        if (!is_array($a)) continue;
        $id = $a['id'] ?? ($a['account_id'] ?? null);
        if ($id === null || $id === '') continue;
        if ($platform && (($a['status'] ?? '') === 'disconnected' || !empty($a['needsReconnect']))) continue;   // Disconnected channels cannot post; we do not show them.
        $pl = (string)($a['platform'] ?? ($a['provider'] ?? ($a['type'] ?? '')));
        $naam = $a['name'] ?? ($a['display_name'] ?? ($a['handle'] ?? ($a['username'] ?? $pl)));
        $uit[] = ['id' => (string)$id, 'netwerk' => social_netwerk_normaliseer($pl), 'naam' => mb_substr((string)$naam, 0, 80)];
    }
    return [$uit, 200, null];
}
function bb_media_upload($rec) { return bb_dialect() === 'platform' ? bb_media_platform($rec) : bb_media_studio($rec); }
function bb_media_studio($rec) {
    $bestand = social_media_bestand($rec);
    if (!is_file($bestand)) return [null, 'The media file is missing on the server.'];
    $laatste = null;
    foreach (['file', 'media'] as $veld) {
        $cf = new CURLFile($bestand, $rec['mime'], $rec['naam']);
        [$st, $j, $f] = bb_aanroep('POST', '/media/', null, 'ca-media-' . $rec['id'] . '-' . $veld, ['multipart' => [$veld => $cf], 'timeout' => 600]);
        if (!$f) { $id = social_id_uit($j); return $id !== null ? [$id, null] : [null, 'The connection gave no usable answer after the upload.']; }
        $laatste = $f;
        if (!in_array($st, [400, 422], true)) break;
    }
    return [null, $laatste];
}
/** Gehoste platform: uploaden in delen naar tijdelijke opslagadressen (init, delen PUT-en, afronden). */
function bb_media_platform($rec) {
    $bestand = social_media_bestand($rec);
    $grootte = is_file($bestand) ? (int)filesize($bestand) : 0;
    if ($grootte <= 0) return [null, 'The media file is missing on the server.'];
    $type = $rec['type'] === 'video' ? 'video' : (($rec['mime'] ?? '') === 'image/gif' ? 'gif' : 'image');
    $sleutel = 'ca-media-' . $rec['id'];
    [$st, $j, $f] = bb_aanroep('POST', '/media/uploads', ['mediaType' => $type, 'sizeBytes' => $grootte, 'idempotencyKey' => $sleutel], $sleutel);
    if ($f) return [null, $f];
    $j = bb_uitpakken($j, 'mediaAssetId');
    $mid = (string)($j['mediaAssetId'] ?? '');
    $deel = (int)($j['partSize'] ?? 0); $aantal = (int)($j['partCount'] ?? 0);
    if ($mid === '' || $deel <= 0 || $aantal <= 0 || $aantal > 500 || $aantal !== (int)ceil($grootte / $deel)) return [null, 'The connection gave no usable answer after the upload.'];
    $urls = [];
    $leesUrls = function ($antwoord) use (&$urls) {
        foreach ((array)($antwoord['urls'] ?? []) as $u) if (is_array($u) && isset($u['partNumber'], $u['url']) && is_string($u['url'])) $urls[(int)$u['partNumber']] = $u['url'];
    };
    $leesUrls($j);
    $delen = [];
    for ($n = 1; $n <= $aantal; $n++) {
        $van = ($n - 1) * $deel; $len = min($deel, $grootte - $van);
        $klaar = false; $fout = null;
        for ($poging = 0; $poging < 2 && !$klaar; $poging++) {
            if (empty($urls[$n]) || $poging > 0) {   // nieuwe adressen: verlopen of nog niet gegeven
                [$s2, $j2, $f2] = bb_aanroep('POST', '/media/uploads/' . rawurlencode($mid) . '/parts', ['fromPart' => $n, 'count' => min(16, $aantal - $n + 1)]);
                if ($f2) return [null, $f2];
                $leesUrls(bb_uitpakken($j2, 'urls'));
                if (empty($urls[$n])) return [null, 'The connection gave no usable answer after the upload.'];
            }
            [$s3, $etag, $f3] = bb_put_deel($urls[$n], $bestand, $van, $len);
            if ($f3) $fout = $f3; elseif ($etag === '') $fout = 'BrightBean\'s storage returned no receipt (ETag).';
            else { $delen[] = ['partNumber' => $n, 'etag' => $etag]; $klaar = true; }
        }
        if (!$klaar) return [null, $fout];
    }
    for ($t = 0; $t < 2; $t++) {   // 503 = tijdelijke opslagstoring: dezelfde aanroep mag opnieuw
        [$s4, $j4, $f4] = bb_aanroep('POST', '/media/uploads/' . rawurlencode($mid) . '/complete', ['parts' => $delen], null, ['timeout' => 120]);
        if (!$f4 || $s4 !== 503) break;
    }
    if ($f4) return [null, $f4];
    return [social_id_uit($j4) ?? $mid, null];
}
/** Sends one part of a large file to BrightBean's temporary storage addresses. The file is read in chunks, never fully into memory. @return array [httpStatus, etag, foutTekst|null] */
function bb_put_deel($url, $bestand, $van, $len) {
    $basis = preg_replace('/[?#].*$/', '', $url);   // A signed storage address always carries a query string with a signature; we leave that out of the check.
    if (!social_url_geldig($basis) || !social_host_veilig($basis)) return [0, '', 'BrightBean returned a storage address that is not safe to use; the file was not sent.'];
    $fp = @fopen($bestand, 'rb');
    if (!$fp) return [0, '', 'The media file is missing on the server.'];
    fseek($fp, $van);
    $rest = $len; $kop = [];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => 'PUT', CURLOPT_UPLOAD => true, CURLOPT_INFILESIZE => $len,
        CURLOPT_READFUNCTION => function ($c, $h, $max) use ($fp, &$rest) {
            if ($rest <= 0) return '';
            $d = fread($fp, (int)min($max, $rest, 1048576));
            if ($d === false || $d === '') { $rest = 0; return ''; }
            $rest -= strlen($d);
            return $d;
        },
        CURLOPT_HEADERFUNCTION => function ($c, $regel) use (&$kop) { $d = explode(':', $regel, 2); if (count($d) === 2) $kop[strtolower(trim($d[0]))] = trim($d[1]); return strlen($regel); },
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 900, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_USERAGENT => 'PI-Werkportaal/1.0', CURLOPT_HTTPHEADER => ['Expect:'],
    ]);
    $body = curl_exec($ch);
    $st = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $cerr = curl_error($ch);
    curl_close($ch); fclose($fp);
    if ($body === false) return [0, '', 'No connection to BrightBean\'s storage' . ($cerr ? ' (' . $cerr . ')' : '') . '.'];
    if ($st < 200 || $st >= 300) return [$st, '', sprintf('BrightBean\'s storage refused a part of the file (HTTP %d).', $st)];
    return [$st, (string)($kop['etag'] ?? ''), null];
}
/**
 * Maakt de post voor één account. Gehost platform: eerst een concept (zonder "delivery"), daarna - bij inplannen - versturen met
 * een uitvoertijd. Zo blijft een geweigerde planning een bekend concept dat we opnieuw kunnen gebruiken.
 * @return array resultaat voor dit account (ok, externId, toestand | fout, concept, hash, poging)
 */
function bb_post_maken($postId, $acc, $tekst, $titel, $netwerk, $mediaIds, $dt, $vorig = []) {
    if (bb_dialect() !== 'platform') {
        [$id, $f] = bb_post_studio($postId, $acc, $tekst, $titel, $mediaIds, $dt);
        return $f ? ['ok' => false, 'fout' => $f] : ['ok' => true, 'externId' => (string)$id];
    }
    $body = ['accounts' => [$acc], 'caption' => $tekst];
    if ($titel !== '' && in_array($netwerk, ['youtube', 'pinterest'], true)) $body['title'] = $titel;
    if ($mediaIds) $body['mediaAssetIds'] = array_values($mediaIds);
    $hash = sha1(json_encode($body));
    $poging = (int)($vorig['poging'] ?? 0);
    $did = (string)($vorig['concept'] ?? '');
    if ($did !== '' && ($vorig['hash'] ?? '') !== $hash) { bb_post_verwijderen($did); $did = ''; $poging++; }   // An earlier draft with different content (the post was edited since) is deleted and created again; an identical draft is reused.
    if ($did === '') {
        $sleutel = 'ca-' . substr(sha1($postId . '|' . $acc . '|' . $poging . '|' . $hash), 0, 40);
        [$st, $j, $f] = bb_aanroep('POST', '/posts/', $body + ['idempotencyKey' => $sleutel], $sleutel);
        if ($f) return ['ok' => false, 'fout' => $f, 'poging' => $poging];
        $did = social_id_uit($j);
        if ($did === null) return ['ok' => false, 'fout' => 'The connection returned no post ID; check in the tool whether the post was created.', 'poging' => $poging];
    }
    if (!$dt) return ['ok' => true, 'externId' => $did, 'toestand' => 'concept'];
    $delivery = ['mode' => 'at', 'at' => social_utc($dt)];
    $sleutel2 = 'ca-s-' . substr(sha1($did . '|' . $delivery['at']), 0, 40);
    [$st, $j, $f] = bb_aanroep('POST', '/posts/' . rawurlencode($did) . '/submit', ['delivery' => $delivery, 'idempotencyKey' => $sleutel2], $sleutel2);
    if ($f) return ['ok' => false, 'fout' => $f, 'concept' => $did, 'hash' => $hash, 'poging' => $poging];
    $routed = (string)(bb_uitpakken($j, 'routed')['routed'] ?? '');
    return ['ok' => true, 'externId' => $did, 'toestand' => $routed === 'pending_approval' ? 'wacht' : 'ingepland'];
}
function bb_post_studio($postId, $acc, $tekst, $titel, $mediaIds, $dt) {
    $b = ['social_account_id' => $acc, 'caption' => $tekst];
    if ($dt) { $b['action'] = 'schedule'; $b['scheduled_at'] = social_utc($dt); }
    if ($titel !== '') $b['title'] = $titel;
    if ($mediaIds) $b['media_asset_ids'] = array_values($mediaIds);
    $idem = 'ca-' . substr(sha1($postId . '|' . $acc . '|' . ($dt ? $dt->getTimestamp() : 'concept') . '|' . md5($tekst)), 0, 40);
    [$st, $j, $f] = bb_aanroep('POST', '/posts/', $b, $idem);
    if ($f) return [null, $f];
    $id = social_id_uit($j);
    return $id === null ? [null, 'The connection returned no post ID; check in the tool whether the post was created.'] : [$id, null];
}
/** Reads the state of a post in BrightBean. Also returns the raw status so withdrawing can pick the right route. @return array fout|null, status, toestand, url, liveFout */
function bb_post_status($id) {
    [$st, $j, $f] = bb_aanroep('GET', '/posts/' . rawurlencode($id));
    if ($f) return $st === 404 ? ['fout' => null, 'status' => '', 'toestand' => 'weg', 'url' => '', 'liveFout' => null] : ['fout' => $f];
    $p = bb_uitpakken($j, 'status');
    $kanaal = null;
    foreach ((array)($p['channels'] ?? []) as $c) if (is_array($c)) { $kanaal = $c; break; }
    $status = (string)($p['status'] ?? ($kanaal['status'] ?? ''));
    $map = ['draft' => 'concept', 'pending_approval' => 'wacht', 'approved' => 'goedgekeurd', 'changes_requested' => 'wijzigingen', 'rejected' => 'afgewezen',
        'queued' => 'ingepland', 'scheduled' => 'ingepland', 'publishing' => 'bezig', 'published' => 'gepubliceerd', 'partially_published' => 'deels', 'failed' => 'mislukt', 'on_hold' => 'gepauzeerd'];
    $url = is_string($kanaal['url'] ?? null) ? trim($kanaal['url']) : '';
    if (!preg_match('#^https?://[^\s]{1,480}$#i', $url)) $url = '';
    $fout = $kanaal['error'] ?? ($p['error'] ?? null);
    $fout = is_string($fout) && trim($fout) !== '' ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $fout)), 0, 300) : null;
    return ['fout' => null, 'status' => $status, 'toestand' => $map[$status] ?? 'onbekend', 'url' => $url, 'liveFout' => $fout];
}
function bb_post_verwijderen($id) {
    [$st, $j, $f] = bb_aanroep('DELETE', '/posts/' . rawurlencode($id));
    return $f && $st !== 404 ? $f : null;
}
/** @return string|null foutTekst */
function bb_post_intrekken($id) {
    if (bb_dialect() !== 'platform') {
        [$st, $j, $f] = bb_aanroep('POST', '/posts/' . rawurlencode($id) . '/cancel/', [], 'ca-cancel-' . $id);
        return $f;
    }
    $s = bb_post_status($id);
    if ($s['fout'] !== null) return $s['fout'];
    if ($s['toestand'] === 'weg') return null;
    $stap = null;
    if (in_array($s['status'], ['pending_approval', 'approved', 'changes_requested'], true)) $stap = 'withdraw';
    elseif (in_array($s['status'], ['queued', 'scheduled', 'on_hold'], true)) $stap = 'cancel';
    elseif (!in_array($s['status'], ['draft', 'rejected', 'failed'], true)) {
        if (in_array($s['status'], ['published', 'partially_published'], true)) return 'This post is already published in BrightBean; delete it on the network itself.';
        return $s['status'] === 'publishing' ? 'BrightBean is publishing this post right now; try again in a few minutes.' : sprintf('A post with the status “%s” cannot be withdrawn here; do it in BrightBean itself.', $s['status'] ?: '?');
    }
    if ($stap) {
        [$st, $j, $f] = bb_aanroep('POST', '/posts/' . rawurlencode($id) . '/' . $stap, new stdClass());
        if ($f) return $f;
    }
    return bb_post_verwijderen($id);
}
/** Takes only numbers out of the response (one level deep), so we never pass on unknown fields. */
function bb_cijfers($m, $diepte = 0) {
    $uit = [];
    if (!is_array($m)) return $uit;
    foreach ($m as $k => $v) {
        if (!is_string($k) || count($uit) >= 40) continue;
        $k = substr(preg_replace('/[^A-Za-z0-9_.\-]/', '', $k), 0, 60);
        if ($k === '') continue;
        if (is_int($v) || is_float($v)) $uit[$k] = $v;
        elseif (is_array($v) && isset($v['value']) && (is_int($v['value']) || is_float($v['value']))) $uit[$k] = $v['value'];
        elseif (is_array($v) && $diepte < 1) foreach (bb_cijfers($v, 1) as $k2 => $w) $uit[$k . '.' . $k2] = $w;
    }
    return $uit;
}
/** Cijfers van één BrightBean-post. @return array [rijen [accountId, cijfers, vastgelegd], foutTekst|null] */
function bb_analytics_post($id) {
    [$st, $j, $f] = bb_aanroep('GET', '/analytics/posts/' . rawurlencode($id));
    if ($f) return [[], $f];
    $uit = [];
    foreach (social_lijst_uit($j, ['data']) as $r) {
        if (!is_array($r)) continue;
        $laatste = null;
        foreach ((array)($r['snapshots'] ?? []) as $sn) {
            if (!is_array($sn)) continue;
            if ($laatste === null || (string)($sn['capturedAt'] ?? '') >= (string)($laatste['capturedAt'] ?? '')) $laatste = $sn;
        }
        $m = $laatste === null ? [] : (is_array($laatste['metrics'] ?? null) ? $laatste['metrics'] : $laatste);
        $uit[] = ['accountId' => (string)($r['accountId'] ?? ''), 'cijfers' => bb_cijfers($m), 'vastgelegd' => (string)($laatste['capturedAt'] ?? '')];
    }
    return [$uit, null];
}
/** Cijfers van een kanaal (laatste 30 dagen). @return array [[cijfers, vastgelegd], foutTekst|null] */
function bb_analytics_kanaal($id) {
    [$st, $j, $f] = bb_aanroep('GET', '/analytics/accounts/' . rawurlencode($id) . '?windowDays=30');
    if ($f) return [null, $f];
    $d = bb_uitpakken($j, 'metrics');
    return [['cijfers' => bb_cijfers($d['metrics'] ?? []), 'vastgelegd' => (string)($d['capturedAt'] ?? '')], null];
}

// ---- Postiz ------------------------------------------------------------------------------

function pz_aanroep($methode, $pad, $params = null, $opties = []) {
    $k = social_sleutel('postiz');
    if ($k === '') return [0, null, sprintf('%s is not connected yet (API key missing).', 'Postiz')];
    $u = rtrim(social_url('postiz'), '/');
    if (!social_url_geldig($u) || !social_host_veilig($u)) return [0, null, 'The address of the connection is not valid. Use an https address to a public server, without credentials in the address.'];
    return mail_http('Postiz', $methode, $u . $pad, ['Authorization: ' . $k], null, $params, $opties);
}
function pz_accounts() {
    [$st, $j, $f] = pz_aanroep('GET', '/integrations');
    if ($f) return [[], $st, $f];
    $uit = [];
    foreach (social_lijst_uit($j, ['integrations', 'data']) as $a) {
        if (!is_array($a) || empty($a['id']) || !empty($a['disabled'])) continue;
        $uit[] = ['id' => (string)$a['id'], 'netwerk' => social_netwerk_normaliseer((string)($a['identifier'] ?? '')), 'naam' => mb_substr((string)($a['name'] ?? $a['profile'] ?? $a['identifier'] ?? ''), 0, 80), 'platform' => (string)($a['identifier'] ?? '')];
    }
    return [$uit, 200, null];
}
function pz_media_upload($rec) {
    $bestand = social_media_bestand($rec);
    if (!is_file($bestand)) return [null, 'The media file is missing on the server.'];
    [$st, $j, $f] = pz_aanroep('POST', '/upload', null, ['multipart' => ['file' => new CURLFile($bestand, $rec['mime'], $rec['naam'])], 'timeout' => 600]);
    if ($f) return [null, $f];
    $id = social_id_uit($j);
    return $id !== null && !empty($j['path']) ? [['id' => $id, 'path' => (string)$j['path']], null] : [null, 'The connection gave no usable answer after the upload.'];
}
/** Postiz wants a settings block per channel; we only send the channels whose shape is known. */
function pz_instellingen($identifier, $titel) {
    $i = strtolower($identifier);
    if ($i === 'x' || $i === 'twitter') return ['__type' => $identifier, 'who_can_reply_post' => 'everyone'];
    if ($i === 'youtube') return ['__type' => $identifier, 'title' => $titel, 'type' => 'public'];
    if (in_array($i, ['instagram', 'instagram-standalone'], true)) return ['__type' => $identifier, 'post_type' => 'post'];
    if (in_array($i, ['linkedin', 'linkedin-page', 'facebook', 'threads', 'mastodon', 'bluesky'], true)) return ['__type' => $identifier];
    return null;
}
function pz_post_maken($acc, $platform, $tekst, $titel, $media, $dt) {
    $set = pz_instellingen($platform, $titel);
    if ($set === null) return [null, sprintf('Postiz channel "%s" is not supported by the portal connection yet; post to this network in Postiz itself.', $platform ?: '?')];
    $body = ['type' => $dt ? 'schedule' : 'draft', 'date' => social_utc($dt ?: new DateTime('+1 day', new DateTimeZone('UTC')), true), 'shortLink' => false, 'tags' => [],
        'posts' => [['integration' => ['id' => $acc], 'value' => [['content' => $tekst, 'image' => array_values($media)]], 'settings' => $set]]];
    [$st, $j, $f] = pz_aanroep('POST', '/posts', $body);
    if ($f) return [null, $f];
    $id = social_id_uit($j);
    return $id !== null ? [$id, null] : [null, 'The connection returned no post ID; check in the tool whether the post was created.'];
}
function pz_post_intrekken($id) {
    [$st, $j, $f] = pz_aanroep('DELETE', '/posts/' . rawurlencode($id));
    return $f;
}

// ---- Pushing to an external tool -----------------------------------------------------------------------

/** @return array [accounts, httpStatus, foutTekst|null] */
function social_accounts_ophalen($p) {
    if ($p === 'brightbean') return bb_accounts();
    if ($p === 'postiz') return pz_accounts();
    $uit = [];
    foreach (SOCIAL_NETWERKEN as $k => $d) if ($k !== 'overig') $uit[] = ['id' => $k, 'netwerk' => $k, 'naam' => $d['naam']];
    return [$uit, 200, null];
}
function social_media_uitgebreid($lijst) {
    $uit = [];
    foreach ((array)$lijst as $m) {
        $r = social_media_lees($m['id'] ?? '');
        if ($r) $uit[] = ['id' => $r['id'], 'type' => $r['type'], 'naam' => $r['naam'], 'mime' => $r['mime'], 'grootte' => $r['grootte']];
    }
    return $uit;
}
/** Checks a post against the requirements of the chosen networks. Returns a list of problems (empty = fine). */
function social_controle($post, $accs) {
    $p = [];
    $media = [];
    foreach ($post['media'] ?? [] as $m) { $r = social_media_lees($m['id']); if ($r) $media[] = $r; }
    $video = count(array_filter($media, fn($r) => $r['type'] === 'video'));
    $afb = count($media) - $video;
    if (trim($post['tekst'] ?? '') === '' && !$media && !array_filter($post['perNetwerk'] ?? [])) $p[] = 'The post has no text or media yet.';
    foreach ($accs as $id => $a) {
        $n = $a['netwerk']; $def = SOCIAL_NETWERKEN[$n] ?? SOCIAL_NETWERKEN['overig'];
        $tekst = $post['perNetwerk'][$n] ?? $post['tekst'];
        $len = mb_strlen($tekst);
        $label = $def['naam'] . ' (' . ($a['naam'] ?? $id) . ')';
        if ($len > $def['max']) $p[] = sprintf('%s: the text is %d characters; maximum %d.', $label, $len, $def['max']);
        if ($def['media'] === 'verplicht' && !$media) $p[] = sprintf('%s: this network needs at least one photo or video.', $label);
        if ($n === 'tiktok') { if ($video !== 1 || $afb > 0) $p[] = sprintf('%s: TikTok needs exactly one video and no photos.', $label); }
        elseif ($def['media'] === 'video' && $video < 1) $p[] = sprintf('%s: this network needs a video.', $label);
        if ($def['media'] === 'afbeelding' && $afb < 1) $p[] = sprintf('%s: this network needs at least one image.', $label);
        if ($n === 'youtube' && mb_strlen($post['titel'] ?? '') < 2) $p[] = sprintf('%s: enter a title (at least 2 characters).', $label);
    }
    return array_values(array_unique($p));
}
/**
 * Pushes a post: first upload the media, then create one post per account. Accounts that already succeeded are skipped,
 * so retrying never posts twice.
 * @return array ['fout' => ?, 'problemen' => [], 'resultaten' => [], 'externMedia' => []]
 */
function social_doorzet_extern($p, $post, $dt) {
    $uit = ['fout' => null, 'problemen' => [], 'resultaten' => $post['resultaten'] ?? [], 'externMedia' => $post['externMedia'] ?? []];
    [$lijst, $st, $f] = social_accounts_ophalen($p);
    if ($f) { $uit['fout'] = $f; return $uit; }
    $beschikbaar = [];
    foreach ($lijst as $a) $beschikbaar[$a['id']] = $a;
    $todo = [];
    foreach ($post['accounts'] as $id) {
        if (!empty($uit['resultaten'][$id]['ok'])) continue;
        if (!isset($beschikbaar[$id])) { $uit['problemen'][] = sprintf('%s is no longer in %s (account removed or disconnected).', $post['accountInfo'][$id]['naam'] ?? $id, social_provider_naam($p)); continue; }
        $todo[$id] = $beschikbaar[$id];
    }
    if (!$todo && !$uit['problemen']) { $uit['fout'] = 'There is nothing left to push.'; return $uit; }
    $uit['problemen'] = array_merge($uit['problemen'], social_controle($post, $todo));
    if ($uit['problemen']) return $uit;
    foreach ($post['media'] as $m) {
        if (!empty($uit['externMedia'][$p][$m['id']])) continue;
        $rec = social_media_lees($m['id']);
        if (!$rec) continue;
        [$mid, $f] = $p === 'brightbean' ? bb_media_upload($rec) : pz_media_upload($rec);
        if ($f) { $uit['fout'] = sprintf('Uploading %s to the connection failed.', $rec['naam']) . ' ' . $f; return $uit; }
        $uit['externMedia'][$p][$m['id']] = $mid;
    }
    $mediaIds = [];
    foreach ($post['media'] as $m) if (!empty($uit['externMedia'][$p][$m['id']])) $mediaIds[] = $uit['externMedia'][$p][$m['id']];
    foreach ($todo as $id => $a) {
        $tekst = $post['perNetwerk'][$a['netwerk']] ?? $post['tekst'];
        if ($p === 'brightbean') $r = bb_post_maken($post['id'], $id, $tekst, $post['titel'] ?? '', $a['netwerk'], $mediaIds, $dt, $uit['resultaten'][$id] ?? []);
        else {
            [$pid, $f] = pz_post_maken($id, $a['platform'] ?? '', $tekst, $post['titel'] ?? '', $mediaIds, $dt);
            $r = $f ? ['ok' => false, 'fout' => $f] : ['ok' => true, 'externId' => (string)$pid];
        }
        $uit['resultaten'][$id] = $r + ['netwerk' => $a['netwerk'], 'naam' => $a['naam']];
    }
    return $uit;
}
function social_extern_naam($post) { return social_provider_naam($post['externProvider'] ?? ''); }
/** Staat er (nog) iets te wachten op goedkeuring in de externe tool? */
function social_wacht_op_goedkeuring($post) {
    foreach ($post['resultaten'] ?? [] as $r) if (!empty($r['ok']) && empty($r['ingetrokken']) && ($r['toestand'] ?? '') === 'wacht') return true;
    return false;
}
/** Fetches the state of all pushed accounts and marks the post as "posted" when everything is published. @return array [post, foutTekst|null] */
function social_extern_bijwerken($post) {
    $n = 0; $mis = 0; $eerste = null;
    foreach ($post['resultaten'] ?? [] as $id => $r) {
        if (empty($r['ok']) || !empty($r['ingetrokken']) || empty($r['externId'])) continue;
        $n++;
        $s = bb_post_status($r['externId']);
        if ($s['fout'] !== null) { $mis++; $eerste = $eerste ?? $s['fout']; continue; }
        $post['resultaten'][$id]['toestand'] = $s['toestand'];
        $post['resultaten'][$id]['url'] = $s['url'];
        $post['resultaten'][$id]['liveFout'] = $s['liveFout'];
        $post['resultaten'][$id]['gecontroleerd'] = time() * 1000;
    }
    if ($n && $mis === $n) return [$post, $eerste];
    $actief = array_filter($post['resultaten'] ?? [], fn($r) => !empty($r['ok']) && empty($r['ingetrokken']));
    if ($actief && !array_filter($actief, fn($r) => ($r['toestand'] ?? '') !== 'gepubliceerd') && in_array($post['status'] ?? '', ['doorgezet', 'ingepland'], true)) $post['status'] = 'geplaatst';
    $post['updatedAt'] = time() * 1000;
    return [$post, null];
}
function social_status_tekst($post) {
    $st = $post['status'] ?? 'concept';
    $x = !empty($post['externProvider']);
    if ($st === 'doorgezet') return sprintf('Pushed to %s', social_extern_naam($post));
    if ($st === 'ingepland') return !$x ? 'In the calendar (post it yourself)' : (social_wacht_op_goedkeuring($post) ? sprintf('Waiting for approval in %s', social_extern_naam($post)) : sprintf('Scheduled in %s', social_extern_naam($post)));
    if ($st === 'geplaatst') return 'Posted';
    if ($st === 'ingetrokken') return 'Withdrawn';
    return 'Draft';
}
function social_netwerknamen($post) {
    $n = [];
    foreach ($post['accountInfo'] ?? [] as $a) { $nm = SOCIAL_NETWERKEN[$a['netwerk']]['naam'] ?? ''; if ($nm !== '' && !in_array($nm, $n, true)) $n[] = $nm; }
    return $n;
}
function social_velden_uit_invoer($in, $b) {
    $p = $b;
    $p['naam'] = mail_een_regel($in['naam'] ?? ($b['naam'] ?? ''), 120);
    $p['tekst'] = mail_tekst($in['tekst'] ?? ($b['tekst'] ?? ''), 10000);
    $pn = [];
    foreach ((array)($in['perNetwerk'] ?? ($b['perNetwerk'] ?? [])) as $k => $t) {
        if (is_string($k) && isset(SOCIAL_NETWERKEN[$k])) { $t = mail_tekst($t, 10000); if ($t !== '') $pn[$k] = $t; }
    }
    $p['perNetwerk'] = $pn;
    $p['titel'] = mail_een_regel($in['titel'] ?? ($b['titel'] ?? ''), 100);
    $acc = []; $info = [];
    $invoerInfo = (array)($in['accountInfo'] ?? ($b['accountInfo'] ?? []));
    foreach ((array)($in['accounts'] ?? ($b['accounts'] ?? [])) as $a) {
        $a = (string)$a;
        if (!preg_match('/^[A-Za-z0-9_\-:.]{1,64}$/', $a) || isset($info[$a])) continue;
        $i = (array)($invoerInfo[$a] ?? []);
        $net = (string)($i['netwerk'] ?? '');
        if (!isset(SOCIAL_NETWERKEN[$net])) $net = 'overig';
        $info[$a] = ['netwerk' => $net, 'naam' => mail_een_regel($i['naam'] ?? $a, 80) ?: $a];
        $acc[] = $a;
        if (count($acc) >= 30) break;
    }
    $p['accounts'] = $acc; $p['accountInfo'] = $info;
    $media = [];
    foreach ((array)($in['media'] ?? ($b['media'] ?? [])) as $m) {
        $id = is_array($m) ? (string)($m['id'] ?? '') : (string)$m;
        $r = social_media_lees($id);
        if (!$r || (!empty($r['postId']) && $r['postId'] !== ($b['id'] ?? null))) continue;
        if (in_array($id, array_column($media, 'id'), true)) continue;
        $media[] = ['id' => $id];
        if (count($media) >= SOCIAL_MAX_MEDIA) break;
    }
    $p['media'] = $media;
    return $p;
}
/** Attaches the media files to the post and deletes files that are no longer in it. */
function social_media_koppelen($post, $oud) {
    $nieuw = array_column($post['media'], 'id');
    foreach ($post['media'] as $m) { $r = social_media_lees($m['id']); if ($r && ($r['postId'] ?? null) !== $post['id']) { $r['postId'] = $post['id']; social_media_schrijf($r); } }
    foreach (array_column($oud['media'] ?? [], 'id') as $id) if (!in_array($id, $nieuw, true)) social_media_verwijder($id);
}

// Fetch the numbers of a post from BrightBean (per channel); used by the planner and the statistics page.
function social_post_cijfers_ophalen($post) {
    $uit = []; $fouten = [];
    foreach ($post['resultaten'] ?? [] as $id => $r) {
        if (empty($r['ok']) || !empty($r['ingetrokken']) || empty($r['externId'])) continue;
        $naam = ($r['naam'] ?? $id);
        [$rijen, $f] = bb_analytics_post($r['externId']);
        if ($f) { $fouten[] = $naam . ': ' . $f; if (!$uit) break; continue; }
        $c = []; $v = '';
        foreach ($rijen as $x) { $c += $x['cijfers']; if ($x['vastgelegd'] > $v) $v = $x['vastgelegd']; }
        $uit[] = ['id' => $id, 'netwerk' => $r['netwerk'] ?? '', 'naam' => $naam, 'cijfers' => (object)$c, 'vastgelegd' => $v];
    }
    return [$uit, $fouten];
}
