<?php
/**
 * Social planner: berichten met foto's en video voor meerdere netwerken tegelijk voorbereiden, in de agenda zetten en
 *
 * optioneel doorzetten naar BrightBean Studio of Postiz (die plaatsen dan op de netwerken). Zonder koppeling ("handmatig")
 * onthoudt de planner wat er wanneer geplaatst moet worden en zet het in de Gezamenlijke agenda.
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
    'googlebusiness' => ['naam' => 'Google Bedrijfsprofiel', 'max' => 1500, 'media' => 'optioneel'],
    'overig'         => ['naam' => 'Overig', 'max' => 5000, 'media' => 'optioneel'],
];

// ---- Opslag: een JSON-bestand per post en per mediabestand in data/ (die map is afgeschermd) -------------------------------------------------------------------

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
/** Ruimt geuploade bestanden op die nooit aan een post zijn gekoppeld (ouder dan een dag). */
function social_media_opruimen() {
    foreach (glob(social_media_dir() . '/*.json') ?: [] as $f) {
        $r = read_json($f, null);
        if ($r && empty($r['postId']) && ($r['createdAt'] ?? 0) < (time() - 86400) * 1000) social_media_verwijder($r['id']);
    }
}
/** Totale ruimte die de social media-bestanden innemen (om de schijf van de hosting niet vol te laten lopen). */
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
/** Bepaalt het type aan de hand van de inhoud van het bestand (niet aan de bestandsnaam of wat de browser opgeeft). */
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
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE || ($f['size'] ?? 0) > $max) return [null, sprintf('Dit bestand is te groot; deze server staat maximaal %d MB per bestand toe.', round($max / 1048576))];
    if ($code !== UPLOAD_ERR_OK) return [null, 'Uploaden mislukt. Het bestand is mogelijk groter dan deze server toestaat.'];
    [$type, $ext, $mime] = social_media_type($f['tmp_name']);
    if (!$type) return [null, 'Dit bestandstype wordt niet ondersteund. Gebruik JPG, PNG, GIF, WebP of video (MP4, MOV, WebM).'];
    if ($type === 'afbeelding' && $f['size'] > 20 * 1048576) return [null, 'Een afbeelding mag maximaal 20 MB zijn.'];
    $cap = (defined('SOCIAL_MEDIA_TOTAL_MB') ? (int)SOCIAL_MEDIA_TOTAL_MB : 2000) * 1048576;
    if (social_media_totaal() + (int)$f['size'] > $cap) return [null, sprintf('De opslag voor social media is vol (%d MB). Verwijder oude posts of vraag IT om de grens te verhogen.', (int)round($cap / 1048576))];
    $id = bin2hex(random_bytes(16));
    $rec = ['id' => $id, 'ext' => $ext, 'type' => $type, 'mime' => $mime, 'grootte' => (int)$f['size'],
        'naam' => mb_substr(preg_replace('/[^\p{L}\p{N}._\- ]/u', '', basename((string)($f['name'] ?? ''))), 0, 80) ?: ($id . '.' . $ext),
        'postId' => null, 'createdAt' => time() * 1000, 'createdBy' => current_user_slug()];
    $doel = social_media_bestand($rec);
    $ok = is_uploaded_file($f['tmp_name']) ? move_uploaded_file($f['tmp_name'], $doel) : @rename($f['tmp_name'], $doel);
    if (!$ok) return [null, 'Het bestand kon niet worden opgeslagen op de server.'];
    @chmod($doel, 0640);
    social_media_schrijf($rec);
    return [$rec, null];
}

// ---- Tijd -----------------------------------------------------------------------

function social_tz() { return defined('SOCIAL_TIMEZONE') ? SOCIAL_TIMEZONE : (defined('MAIL_TIMEZONE') ? MAIL_TIMEZONE : 'Europe/Amsterdam'); }
function social_tijdstip($datum, $tijd) {
    try { return new DateTime($datum . ' ' . $tijd, new DateTimeZone(social_tz())); } catch (Exception $e) { return null; }
}
function social_utc($dt, $ms = false) { return (clone $dt)->setTimezone(new DateTimeZone('UTC'))->format($ms ? 'Y-m-d\TH:i:s.000\Z' : 'Y-m-d\TH:i:s') . ($ms ? '' : '+00:00'); }
/** @return array [datum, tijd, fout|null] */
function social_tijd_schoon($datum, $tijd) {
    $datum = trim((string)$datum); $tijd = trim((string)$tijd);
    if ($datum === '') return ['', '', null];   // zonder datum is een tijd betekenisloos (het scherm vult standaard 09:00 in)
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum) || !checkdate((int)substr($datum, 5, 2), (int)substr($datum, 8, 2), (int)substr($datum, 0, 4))) return ['', '', 'Ongeldige datum.'];
    if ($tijd === '') $tijd = '09:00';
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $tijd)) return ['', '', 'Ongeldige tijd.'];
    return [$datum, $tijd, null];
}

// ---- Instellingen en sleutels (de API-sleutel staat alleen op de server en gaat nooit naar de browser) ---------------------------------------------------------------

function social_providers() {
    return [
        'handmatig'  => ['naam' => 'Handmatig (geen koppeling)', 'sleutelLabel' => '', 'sleutelHint' => 'Zonder koppeling bouw je de post hier, zet je hem in de agenda en plaats je hem zelf op de netwerken. De planner onthoudt wat er wanneer moet gebeuren.', 'geenSleutel' => true, 'urlLabel' => '', 'urlStandaard' => '', 'patroon' => ''],
        'brightbean' => ['naam' => 'BrightBean Studio', 'sleutelLabel' => 'BrightBean API-sleutel', 'sleutelHint' => 'Gebruik je de gratis gehoste versie, laat het webadres dan leeg (er wordt https://studio.brightbean.xyz gebruikt); heb je een eigen server, vul dan het adres daarvan in. Koppel je netwerken eerst in BrightBean Studio zelf. Maak daarna in BrightBean Studio onder “Organization Settings → API Keys → Issue new key” een sleutel met de rechten om posts te maken, direct te publiceren en media te uploaden, en kies de accounts waarop hij mag plaatsen. De sleutel wordt maar één keer getoond; plak hem hier. Het plaatsen op de netwerken doet BrightBean zelf.', 'geenSleutel' => false, 'urlLabel' => 'Webadres van BrightBean Studio (zonder /api/v1; leeg = gratis gehoste versie)', 'urlStandaard' => 'https://studio.brightbean.xyz', 'patroon' => '/^[A-Za-z0-9_\-\.]{16,300}$/'],
        'postiz'     => ['naam' => 'Postiz', 'sleutelLabel' => 'Postiz API-sleutel', 'sleutelHint' => 'Haal de API-sleutel uit de instellingen van Postiz (onder Public API). Bij Postiz Cloud is het adres https://api.postiz.com/public/v1; bij zelf hosten eindigt het adres op /public/v1 (meestal jouw-server/api/public/v1). Postiz plaatst zelf op de netwerken. Volgens de documentatie van Postiz staat de API 30 aanvragen per uur toe; het portaal gebruikt er per post een paar.', 'geenSleutel' => false, 'urlLabel' => 'Postiz API-adres (eindigt op /public/v1)', 'urlStandaard' => 'https://api.postiz.com/public/v1', 'patroon' => '/^[A-Za-z0-9_\-\.]{16,300}$/'],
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
/** Het webadres van een koppeling is door IT ingesteld, maar wordt toch gecontroleerd: alleen https en geen intern netwerkadres,
 * zodat de server nooit voor een aanvaller naar binnen kan kijken (SSRF). Alleen voor tests kan dit worden uitgezet. */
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
/** Controleert ook waar de naam van de server naartoe wijst: een domeinnaam kan namelijk net zo goed naar het interne netwerk verwijzen. */
function social_host_veilig($u) {
    if (defined('SOCIAL_ALLOW_INSECURE_URLS') && SOCIAL_ALLOW_INSECURE_URLS) return true;
    $h = (string)parse_url($u, PHP_URL_HOST);
    if ($h === '' || filter_var($h, FILTER_VALIDATE_IP) || !function_exists('gethostbynamel')) return true;
    $ips = @gethostbynamel($h);
    if (!$ips) return true;   // niet te vinden: de aanroep zelf geeft dan een duidelijke foutmelding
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

// ---- Hulpfuncties voor antwoorden van de koppelingen --------------------------------------------------------------------

function social_netwerk_normaliseer($s) {
    $s = strtolower(trim((string)$s));
    foreach (['facebook' => 'facebook', 'instagram' => 'instagram', 'linkedin' => 'linkedin', 'tiktok' => 'tiktok', 'youtube' => 'youtube', 'pinterest' => 'pinterest',
        'threads' => 'threads', 'bluesky' => 'bluesky', 'mastodon' => 'mastodon', 'google' => 'googlebusiness', 'gmb' => 'googlebusiness', 'twitter' => 'x'] as $deel => $net) {
        if (strpos($s, $deel) !== false) return $net;
    }
    return $s === 'x' ? 'x' : 'overig';
}
/** Haalt een lijst uit een antwoord, ongeacht of de dienst een kale lijst of een object met een lijst geeft. */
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
/** Aanroep naar BrightBean Studio. Bij 404 of een omleiding proberen we hetzelfde adres met/zonder slash aan het eind,
 * omdat dat per installatie verschilt. Omleidingen worden nooit gevolgd. */
function bb_aanroep($methode, $pad, $params = null, $idem = null, $opties = []) {
    $k = social_sleutel('brightbean');
    if ($k === '') return [0, null, sprintf('%s is nog niet gekoppeld (API-sleutel ontbreekt).', 'BrightBean Studio')];
    if (social_url('brightbean') === '') return [0, null, 'Het webadres van de koppeling is nog niet ingesteld (vraag IT).'];
    if (!social_url_geldig(social_url('brightbean')) || !social_host_veilig(social_url('brightbean'))) return [0, null, 'Het webadres van de koppeling is ongeldig. Gebruik een https-adres naar een openbare server, zonder inloggegevens in het adres.'];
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
    if (!is_file($bestand)) return [null, 'Het mediabestand ontbreekt op de server.'];
    $laatste = null;
    foreach (['file', 'media'] as $veld) {
        $cf = new CURLFile($bestand, $rec['mime'], $rec['naam']);
        [$st, $j, $f] = bb_aanroep('POST', '/media/', null, 'ca-media-' . $rec['id'] . '-' . $veld, ['multipart' => [$veld => $cf], 'timeout' => 600]);
        if (!$f) { $id = social_id_uit($j); return $id !== null ? [$id, null] : [null, 'De koppeling gaf na het uploaden geen bruikbaar antwoord.']; }
        $laatste = $f;
        if (!in_array($st, [400, 422], true)) break;
    }
    return [null, $laatste];
}
/** BrightBean heeft twee beschreven aanroepstijlen (zelf gehost "studio" en gehost "platform"). In automatische stand
 * proberen we de meest waarschijnlijke eerst, vallen bij een afwijzing (400/422) terug op de andere en onthouden wat werkte. */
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
        if ($dialect === 'platform' && !$dt) continue;   // De platform-aanroepstijl kent (voor zover bekend) geen concept; zonder "delivery" zou de tool de post mogelijk meteen plaatsen. Daarom sturen we in die stijl nooit een concept.
        $geprobeerd++;
        $body = bb_lichaam($dialect, $acc, $tekst, $titel, $mediaIds, $dt);
        $idem = 'ca-' . substr(sha1($postId . '|' . $acc . '|' . $dialect . '|' . ($dt ? $dt->getTimestamp() : 'concept') . '|' . md5($tekst)), 0, 40);
        [$st, $j, $f] = bb_aanroep('POST', '/posts/', $body, $idem);
        if (!$f) {
            $id = social_id_uit($j);
            if ($id === null) return [null, 'De koppeling gaf geen post-ID terug; controleer in de tool of de post is aangemaakt.'];
            $i = social_instellingen_ruw();
            if (($i['bbDialectGebruikt'] ?? '') !== $dialect) { $i['bbDialectGebruikt'] = $dialect; write_json(social_instellingen_pad(), $i); }
            return [$id, null];
        }
        $fouten[] = $f;
        if (!in_array($st, [400, 422], true)) break;
    }
    if (!$geprobeerd) return [null, 'Deze BrightBean-koppeling (API-platform) kent geen concepten; plan de post in met een uitvoerdatum, of kies in de koppeling de aanroepstijl Studio.'];
    return [null, count($fouten) > 1 ? $fouten[0] . ' (' . 'ook geprobeerd:' . ' ' . $fouten[1] . ')' : $fouten[0]];
}
function bb_post_intrekken($id) {
    [$st, $j, $f] = bb_aanroep('POST', '/posts/' . rawurlencode($id) . '/cancel/', [], 'ca-cancel-' . $id);
    return $f;
}

// ---- Postiz ------------------------------------------------------------------------------

function pz_aanroep($methode, $pad, $params = null, $opties = []) {
    $k = social_sleutel('postiz');
    if ($k === '') return [0, null, sprintf('%s is nog niet gekoppeld (API-sleutel ontbreekt).', 'Postiz')];
    $u = rtrim(social_url('postiz'), '/');
    if (!social_url_geldig($u) || !social_host_veilig($u)) return [0, null, 'Het webadres van de koppeling is ongeldig. Gebruik een https-adres naar een openbare server, zonder inloggegevens in het adres.'];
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
    if (!is_file($bestand)) return [null, 'Het mediabestand ontbreekt op de server.'];
    [$st, $j, $f] = pz_aanroep('POST', '/upload', null, ['multipart' => ['file' => new CURLFile($bestand, $rec['mime'], $rec['naam'])], 'timeout' => 600]);
    if ($f) return [null, $f];
    $id = social_id_uit($j);
    return $id !== null && !empty($j['path']) ? [['id' => $id, 'path' => (string)$j['path']], null] : [null, 'De koppeling gaf na het uploaden geen bruikbaar antwoord.'];
}
/** Postiz wil per kanaal een instellingenblok; we sturen alleen de kanalen waarvan de vorm bekend is. */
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
    if ($set === null) return [null, sprintf('Postiz-kanaal "%s" wordt nog niet ondersteund door de portaalkoppeling; plaats dit netwerk in Postiz zelf.', $platform ?: '?')];
    $body = ['type' => $dt ? 'schedule' : 'draft', 'date' => social_utc($dt ?: new DateTime('+1 day', new DateTimeZone('UTC')), true), 'shortLink' => false, 'tags' => [],
        'posts' => [['integration' => ['id' => $acc], 'value' => [['content' => $tekst, 'image' => array_values($media)]], 'settings' => $set]]];
    [$st, $j, $f] = pz_aanroep('POST', '/posts', $body);
    if ($f) return [null, $f];
    $id = social_id_uit($j);
    return $id !== null ? [$id, null] : [null, 'De koppeling gaf geen post-ID terug; controleer in de tool of de post is aangemaakt.'];
}
function pz_post_intrekken($id) {
    [$st, $j, $f] = pz_aanroep('DELETE', '/posts/' . rawurlencode($id));
    return $f;
}

// ---- Doorzetten naar een externe tool -----------------------------------------------------------------------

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
/** Controleert een post tegen de eisen van de gekozen netwerken. Geeft een lijst met problemen (leeg = in orde). */
function social_controle($post, $accs) {
    $p = [];
    $media = [];
    foreach ($post['media'] ?? [] as $m) { $r = social_media_lees($m['id']); if ($r) $media[] = $r; }
    $video = count(array_filter($media, fn($r) => $r['type'] === 'video'));
    $afb = count($media) - $video;
    if (trim($post['tekst'] ?? '') === '' && !$media && !array_filter($post['perNetwerk'] ?? [])) $p[] = 'De post heeft nog geen tekst of media.';
    foreach ($accs as $id => $a) {
        $n = $a['netwerk']; $def = SOCIAL_NETWERKEN[$n] ?? SOCIAL_NETWERKEN['overig'];
        $tekst = $post['perNetwerk'][$n] ?? $post['tekst'];
        $len = mb_strlen($tekst);
        $label = $def['naam'] . ' (' . ($a['naam'] ?? $id) . ')';
        if ($len > $def['max']) $p[] = sprintf('%s: de tekst is %d tekens; maximaal %d.', $label, $len, $def['max']);
        if ($def['media'] === 'verplicht' && !$media) $p[] = sprintf('%s: dit netwerk vraagt om minstens één foto of video.', $label);
        if ($n === 'tiktok') { if ($video !== 1 || $afb > 0) $p[] = sprintf('%s: TikTok wil precies één video en geen foto\'s.', $label); }
        elseif ($def['media'] === 'video' && $video < 1) $p[] = sprintf('%s: dit netwerk vraagt om een video.', $label);
        if ($def['media'] === 'afbeelding' && $afb < 1) $p[] = sprintf('%s: dit netwerk vraagt om minstens één afbeelding.', $label);
        if ($n === 'youtube' && mb_strlen($post['titel'] ?? '') < 2) $p[] = sprintf('%s: vul een titel in (minstens 2 tekens).', $label);
    }
    return array_values(array_unique($p));
}
/**
 * Zet een post door: eerst de media uploaden, dan per account een post aanmaken. Accounts die al gelukt zijn worden overgeslagen,
 * zodat opnieuw proberen nooit dubbel plaatst.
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
        if (!isset($beschikbaar[$id])) { $uit['problemen'][] = sprintf('%s staat niet meer in %s (account verwijderd of losgekoppeld).', $post['accountInfo'][$id]['naam'] ?? $id, social_provider_naam($p)); continue; }
        $todo[$id] = $beschikbaar[$id];
    }
    if (!$todo && !$uit['problemen']) { $uit['fout'] = 'Er is niets meer door te zetten.'; return $uit; }
    $uit['problemen'] = array_merge($uit['problemen'], social_controle($post, $todo));
    if ($uit['problemen']) return $uit;
    foreach ($post['media'] as $m) {
        if (!empty($uit['externMedia'][$p][$m['id']])) continue;
        $rec = social_media_lees($m['id']);
        if (!$rec) continue;
        [$mid, $f] = $p === 'brightbean' ? bb_media_upload($rec) : pz_media_upload($rec);
        if ($f) { $uit['fout'] = sprintf('Het uploaden van %s naar de koppeling is mislukt.', $rec['naam']) . ' ' . $f; return $uit; }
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
    if ($st === 'doorgezet') return sprintf('Doorgezet naar %s', social_extern_naam($post));
    if ($st === 'ingepland') return $x ? sprintf('Ingepland bij %s', social_extern_naam($post)) : 'In de agenda (zelf plaatsen)';
    if ($st === 'geplaatst') return 'Geplaatst';
    if ($st === 'ingetrokken') return 'Ingetrokken';
    return 'Concept';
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
/** Koppelt de mediabestanden aan de post en wist bestanden die er niet meer in zitten. */
function social_media_koppelen($post, $oud) {
    $nieuw = array_column($post['media'], 'id');
    foreach ($post['media'] as $m) { $r = social_media_lees($m['id']); if ($r && ($r['postId'] ?? null) !== $post['id']) { $r['postId'] = $post['id']; social_media_schrijf($r); } }
    foreach (array_column($oud['media'] ?? [], 'id') as $id) if (!in_array($id, $nieuw, true)) social_media_verwijder($id);
}
