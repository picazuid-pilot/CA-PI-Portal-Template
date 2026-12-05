<?php
/**
 * Social planner: prepare posts with photos and video for several networks at once, put them in the calendar and
 *
 * optionally push them to BrightBean Studio or Postiz (which then publish to the networks). Without a connection ("manual")
 * the planner just remembers what has to be posted when and puts it in the shared calendar.
 */

require_once __DIR__ . '/lib_mail.php';   // mail_http(), mail_tekst(), mail_een_regel()

const SOCIAL_ROLLEN = ['admin', 'voorzitter', 'media_coordinator', 'social_media_coordinator'];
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
        'brightbean' => ['naam' => 'BrightBean Studio', 'sleutelLabel' => 'BrightBean API key', 'sleutelHint' => 'If you use the free hosted version, leave the web address empty (https://studio.brightbean.xyz is used); if you run your own server, enter its address. Connect your networks in BrightBean Studio itself first. Then in BrightBean Studio go to “Organization Settings → API Keys → Issue new key” and create a key with the permissions to create posts, publish directly and upload media, and choose the accounts it may post to. The key is shown only once; paste it here. BrightBean itself does the posting to the networks.', 'geenSleutel' => false, 'urlLabel' => 'BrightBean Studio web address (without /api/v1; empty = free hosted version)', 'urlStandaard' => 'https://studio.brightbean.xyz', 'patroon' => '/^[A-Za-z0-9_\-\.]{16,300}$/'],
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

// ---- BrightBean Studio ----------------------------------------------------------------

function bb_basis() { return preg_replace('#/api/v1/?$#', '', rtrim(social_url('brightbean'), '/')) . '/api/v1'; }
/** Call to BrightBean Studio. On a 404 or a redirect we try the same address with/without a trailing slash,
 * because that differs per installation. Redirects are never followed. */
function bb_aanroep($methode, $pad, $params = null, $idem = null, $opties = []) {
    $k = social_sleutel('brightbean');
    if ($k === '') return [0, null, sprintf('%s is not connected yet (API key missing).', 'BrightBean Studio')];
    if (social_url('brightbean') === '') return [0, null, 'The address of the connection has not been set yet (ask IT).'];
    if (!social_url_geldig(social_url('brightbean')) || !social_host_veilig(social_url('brightbean'))) return [0, null, 'The address of the connection is not valid. Use an https address to a public server, without credentials in the address.'];
    $h = ['Authorization: Bearer ' . $k];
    if ($idem) $h[] = 'Idempotency-Key: ' . $idem;
    $res = mail_http('BrightBean Studio', $methode, bb_basis() . $pad, $h, null, $params, $opties);
    if (in_array($res[0], [301, 302, 307, 308, 404], true)) {
        $alt = substr($pad, -1) === '/' ? rtrim($pad, '/') : $pad . '/';
        $res2 = mail_http('BrightBean Studio', $methode, bb_basis() . $alt, $h, null, $params, $opties);
        if (!in_array($res2[0], [301, 302, 307, 308, 404], true)) return $res2;
    }
    return $res;
}
function bb_accounts() {
    [$st, $j, $f] = bb_aanroep('GET', '/accounts/');
    if ($f) return [[], $st, $f];
    $uit = [];
    foreach (social_lijst_uit($j, ['accounts', 'results', 'data', 'items']) as $a) {
        if (!is_array($a)) continue;
        $id = $a['id'] ?? ($a['account_id'] ?? null);
        if ($id === null || $id === '') continue;
        $pl = (string)($a['platform'] ?? ($a['provider'] ?? ($a['type'] ?? '')));
        $naam = $a['name'] ?? ($a['display_name'] ?? ($a['username'] ?? ($a['handle'] ?? $pl)));
        $uit[] = ['id' => (string)$id, 'netwerk' => social_netwerk_normaliseer($pl), 'naam' => mb_substr((string)$naam, 0, 80)];
    }
    return [$uit, 200, null];
}
function bb_media_upload($rec) {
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
/** BrightBean has two documented call styles (self-hosted "studio" and hosted "platform"). In automatic mode
 * we try the most likely one first, fall back to the other on a rejection (400/422) and remember what worked. */
function bb_dialecten() {
    $i = social_instellingen_ruw();
    $keuze = (string)($i['bbDialect'] ?? 'auto');
    if ($keuze === 'studio') return ['studio'];
    if ($keuze === 'platform') return ['platform'];
    $geleerd = $i['bbDialectGebruikt'] ?? null;
    if ($geleerd === 'platform') return ['platform', 'studio'];
    if ($geleerd === 'studio') return ['studio', 'platform'];
    $host = (string)parse_url(social_url('brightbean'), PHP_URL_HOST);
    return strpos($host, 'api-platform.') === 0 ? ['platform', 'studio'] : ['studio', 'platform'];
}
function bb_lichaam($dialect, $acc, $tekst, $titel, $mediaIds, $dt) {
    if ($dialect === 'platform') {
        $b = ['accounts' => [$acc], 'caption' => $tekst];
        if ($dt) $b['delivery'] = ['mode' => 'at', 'at' => social_utc($dt)];
    } else {
        $b = ['social_account_id' => $acc, 'caption' => $tekst];
        if ($dt) { $b['action'] = 'schedule'; $b['scheduled_at'] = social_utc($dt); }
    }
    if ($titel !== '') $b['title'] = $titel;
    if ($mediaIds) $b['media_asset_ids'] = array_values($mediaIds);
    return $b;
}
function bb_post_maken($postId, $acc, $tekst, $titel, $mediaIds, $dt) {
    $fouten = []; $geprobeerd = 0;
    foreach (bb_dialecten() as $dialect) {
        if ($dialect === 'platform' && !$dt) continue;   // The platform request style has no known draft mode; without "delivery" the tool might publish at once, so we never send a draft in that style.
        $geprobeerd++;
        $body = bb_lichaam($dialect, $acc, $tekst, $titel, $mediaIds, $dt);
        $idem = 'ca-' . substr(sha1($postId . '|' . $acc . '|' . $dialect . '|' . ($dt ? $dt->getTimestamp() : 'concept') . '|' . md5($tekst)), 0, 40);
        [$st, $j, $f] = bb_aanroep('POST', '/posts/', $body, $idem);
        if (!$f) {
            $id = social_id_uit($j);
            if ($id === null) return [null, 'The connection returned no post ID; check in the tool whether the post was created.'];
            $i = social_instellingen_ruw();
            if (($i['bbDialectGebruikt'] ?? '') !== $dialect) { $i['bbDialectGebruikt'] = $dialect; write_json(social_instellingen_pad(), $i); }
            return [$id, null];
        }
        $fouten[] = $f;
        if (!in_array($st, [400, 422], true)) break;
    }
    if (!$geprobeerd) return [null, 'This BrightBean connection (API platform) has no drafts; schedule the post with a date instead, or choose the Studio request style in the connection settings.'];
    return [null, count($fouten) > 1 ? $fouten[0] . ' (' . 'also tried:' . ' ' . $fouten[1] . ')' : $fouten[0]];
}
function bb_post_intrekken($id) {
    [$st, $j, $f] = bb_aanroep('POST', '/posts/' . rawurlencode($id) . '/cancel/', [], 'ca-cancel-' . $id);
    return $f;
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
        if ($p === 'brightbean') [$pid, $f] = bb_post_maken($post['id'], $id, $tekst, $post['titel'] ?? '', $mediaIds, $dt);
        else [$pid, $f] = pz_post_maken($id, $a['platform'] ?? '', $tekst, $post['titel'] ?? '', $mediaIds, $dt);
        $uit['resultaten'][$id] = $f ? ['ok' => false, 'fout' => $f, 'netwerk' => $a['netwerk'], 'naam' => $a['naam']] : ['ok' => true, 'externId' => (string)$pid, 'netwerk' => $a['netwerk'], 'naam' => $a['naam']];
    }
    return $uit;
}
function social_extern_naam($post) { return social_provider_naam($post['externProvider'] ?? ''); }
function social_status_tekst($post) {
    $st = $post['status'] ?? 'concept';
    $x = !empty($post['externProvider']);
    if ($st === 'doorgezet') return sprintf('Pushed to %s', social_extern_naam($post));
    if ($st === 'ingepland') return $x ? sprintf('Scheduled in %s', social_extern_naam($post)) : 'In the calendar (post it yourself)';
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
