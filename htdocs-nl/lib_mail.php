<?php
/**
 * E-mailcampagnes: bouwen (blokken -> e-mailveilige HTML) en doorzetten naar Laposta.
 *
 * - mail_render()         zet de blokken + huisstijl om naar één HTML-bestand (tabellen, inline CSS)
 * - mail_*_schoon()       alles wat de browser stuurt wordt hier opgeschoond (nooit blind vertrouwen)
 * - laposta_*()           kleine API-client (https://api.laposta.org/v2, Basic auth met API-sleutel)
 *
 * Laposta voegt zelf een afmeldlink toe als de HTML er geen heeft (staat zo in hun API-documentatie),
 * dus die bouwen we hier bewust niet na.
 */

if (!defined('LAPOSTA_API_BASE')) define('LAPOSTA_API_BASE', 'https://api.laposta.org/v2');

const MAIL_MAX_BLOKKEN = 60;
const MAIL_BLOK_TYPES = ['titel', 'tekst', 'afbeelding', 'tekstafbeelding', 'kolommen', 'knop', 'lijn', 'filmpje', 'sociaal', 'witruimte', 'standaard'];
const MAIL_LETTERTYPES = [
    'opensans' => "'Open Sans', Arial, Helvetica, sans-serif",
    'arial'    => 'Arial, Helvetica, sans-serif',
    'verdana'  => 'Verdana, Geneva, sans-serif',
    'tahoma'   => 'Tahoma, Geneva, sans-serif',
    'trebuchet' => '"Trebuchet MS", Helvetica, sans-serif',
    'georgia'  => 'Georgia, "Times New Roman", serif',
    'times'    => '"Times New Roman", Times, serif',
];
const MAIL_NETWERKEN = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'website' => 'Website'];

// ---- Opslag --------------------------------------------------------------------

function mail_dir() {
    $d = DATA_DIR . '/mailcampagnes';
    if (!is_dir($d)) @mkdir($d, 0775, true);
    return $d;
}
function mail_pad($id) { return mail_dir() . '/' . preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$id) . '.json'; }
function mail_lees($id) { return read_json(mail_pad($id), null); }
function mail_alle() {
    $out = [];
    foreach (glob(mail_dir() . '/*.json') ?: [] as $f) { $m = read_json($f, null); if ($m) $out[] = $m; }
    usort($out, fn($a, $b) => ($b['updatedAt'] ?? 0) <=> ($a['updatedAt'] ?? 0));
    return $out;
}
function mail_afbeeldingen_dir() { return dirname(__FILE__) . '/mail_afbeeldingen'; }

// ---- Opschonen -----------------------------------------------------------------

function mail_kleur($c, $standaard) { return (is_string($c) && preg_match('/^#[0-9a-fA-F]{6}$/', $c)) ? strtolower($c) : $standaard; }
function mail_tekst($t, $max) { return mb_substr(str_replace("\r", '', trim((string)$t)), 0, $max); }
function mail_een_regel($t, $max) { return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$t))), 0, $max); }

/** Alleen http(s)/mailto/tel-links; of een eigen afbeelding uit mail_afbeeldingen/. Anders ''. */
function mail_url($u, $schemas = ['http', 'https', 'mailto', 'tel']) {
    $u = trim((string)$u);
    if ($u === '' || strlen($u) > 600 || preg_match('/[\x00-\x20"<>\\\\]/', $u)) return '';
    $s = strtolower((string)parse_url($u, PHP_URL_SCHEME));
    if ($s === '' ) return '';
    if (!in_array($s, $schemas, true)) return '';
    if (in_array($s, ['http', 'https'], true) && !parse_url($u, PHP_URL_HOST)) return '';
    return $u;
}
/** Afbeeldingsbron: eigen upload ("mail_afbeeldingen/<hex>.<ext>") of een http(s)-adres. */
function mail_afbeelding_bron($s) {
    $s = trim((string)$s);
    if (preg_match('#^mail_afbeeldingen/[a-f0-9]{32}\.(jpg|png|gif|webp)$#', $s)) return $s;
    return mail_url($s, ['http', 'https']);
}
function mail_afbeelding_absoluut($s) {
    if ($s === '') return '';
    if (strpos($s, 'mail_afbeeldingen/') === 0) return rtrim(APP_URL, '/') . '/' . $s;
    return $s;
}
function mail_uitlijning($u) { return in_array($u, ['left', 'center', 'right'], true) ? $u : 'left'; }

function mail_huisstijl_schoon($h) {
    $h = is_array($h) ? $h : [];
    $lt = (string)($h['lettertype'] ?? 'opensans');
    $basis = defined('COLOR_PRIMARY') ? mail_kleur(COLOR_PRIMARY, '#00594f') : '#00594f';
    return [
        'achtergrond' => mail_kleur($h['achtergrond'] ?? null, $basis),
        'kaart'       => mail_kleur($h['kaart'] ?? null, '#ffffff'),
        'tekst'       => mail_kleur($h['tekst'] ?? null, '#222222'),
        'titel'       => mail_kleur($h['titel'] ?? null, $basis),
        'knop'        => mail_kleur($h['knop'] ?? null, $basis),
        'knoptekst'   => mail_kleur($h['knoptekst'] ?? null, '#ffffff'),
        'link'        => mail_kleur($h['link'] ?? null, $basis),
        'lettertype'  => isset(MAIL_LETTERTYPES[$lt]) ? $lt : 'opensans',
        'eigenFont'   => preg_match('/^[A-Za-z0-9 ]{2,40}$/', (string)($h['eigenFont'] ?? '')) ? trim((string)$h['eigenFont']) : '',
        'logo'        => mail_afbeelding_bron($h['logo'] ?? ''),
        'logoBreedte' => max(40, min(400, (int)($h['logoBreedte'] ?? 160))),
        'voettekst'   => mail_tekst($h['voettekst'] ?? '', 500),
    ];
}

function mail_blok_schoon($b) {
    if (!is_array($b)) return null;
    $type = (string)($b['type'] ?? '');
    if (!in_array($type, MAIL_BLOK_TYPES, true)) return null;
    switch ($type) {
        case 'titel':
            return ['type' => $type, 'tekst' => mail_een_regel($b['tekst'] ?? '', 200), 'niveau' => ((int)($b['niveau'] ?? 1)) === 2 ? 2 : 1, 'uitlijning' => mail_uitlijning($b['uitlijning'] ?? 'left')];
        case 'tekst':
            return ['type' => $type, 'tekst' => mail_tekst($b['tekst'] ?? '', 5000), 'uitlijning' => mail_uitlijning($b['uitlijning'] ?? 'left')];
        case 'afbeelding':
            return ['type' => $type, 'src' => mail_afbeelding_bron($b['src'] ?? ''), 'alt' => mail_een_regel($b['alt'] ?? '', 200), 'link' => mail_url($b['link'] ?? ''), 'volledig' => !empty($b['volledig']),
                'breedte' => max(10, min(100, (int)($b['breedte'] ?? 100))), 'uitlijning' => mail_uitlijning($b['uitlijning'] ?? 'center')];
        case 'tekstafbeelding':
            return ['type' => $type, 'src' => mail_afbeelding_bron($b['src'] ?? ''), 'alt' => mail_een_regel($b['alt'] ?? '', 200), 'positie' => (($b['positie'] ?? '') === 'rechts') ? 'rechts' : 'links',
                'titel' => mail_een_regel($b['titel'] ?? '', 200), 'tekst' => mail_tekst($b['tekst'] ?? '', 3000), 'knopLabel' => mail_een_regel($b['knopLabel'] ?? '', 60), 'knopUrl' => mail_url($b['knopUrl'] ?? '')];
        case 'kolommen': {
            $aantal = ((int)($b['aantal'] ?? 2)) === 3 ? 3 : 2;
            $kol = [];
            $bron = is_array($b['kolommen'] ?? null) ? array_values($b['kolommen']) : [];
            for ($i = 0; $i < $aantal; $i++) {
                $k = is_array($bron[$i] ?? null) ? $bron[$i] : [];
                $kol[] = ['titel' => mail_een_regel($k['titel'] ?? '', 120), 'tekst' => mail_tekst($k['tekst'] ?? '', 2000)];
            }
            return ['type' => $type, 'aantal' => $aantal, 'kolommen' => $kol];
        }
        case 'knop':
            return ['type' => $type, 'label' => mail_een_regel($b['label'] ?? '', 60), 'url' => mail_url($b['url'] ?? ''), 'uitlijning' => mail_uitlijning($b['uitlijning'] ?? 'center')];
        case 'lijn':
            return ['type' => $type];
        case 'filmpje':
            return ['type' => $type, 'url' => mail_url($b['url'] ?? '', ['http', 'https']), 'titel' => mail_een_regel($b['titel'] ?? '', 200)];
        case 'sociaal': {
            $l = [];
            $bron = is_array($b['links'] ?? null) ? $b['links'] : [];
            foreach (array_keys(MAIL_NETWERKEN) as $n) $l[$n] = mail_url($bron[$n] ?? '', ['http', 'https']);
            return ['type' => $type, 'links' => $l, 'uitlijning' => mail_uitlijning($b['uitlijning'] ?? 'center')];
        }
        case 'standaard':
            return ['type' => $type, 'soort' => in_array($b['soort'] ?? '', ['slogan_tm', 'slogan_r', 'traditie6', 'disclaimer', 'eigen'], true) ? $b['soort'] : 'eigen', 'taal' => mail_een_regel($b['taal'] ?? '', 5), 'tekst' => mail_tekst($b['tekst'] ?? '', 3000), 'uitlijning' => mail_uitlijning($b['uitlijning'] ?? 'center')];
        case 'witruimte':
            return ['type' => $type, 'hoogte' => max(8, min(100, (int)($b['hoogte'] ?? 24)))];
    }
    return null;
}
function mail_blokken_schoon($lijst) {
    $uit = [];
    foreach (is_array($lijst) ? $lijst : [] as $b) {
        $s = mail_blok_schoon($b);
        if ($s) {
            foreach (['achtergrond', 'kleur', 'knopkleur', 'knoptekstkleur'] as $kv) $s[$kv] = (isset($b[$kv]) && is_string($b[$kv]) && preg_match('/^#[0-9a-fA-F]{6}$/', $b[$kv])) ? strtolower($b[$kv]) : '';
            $uit[] = $s;
        }
        if (count($uit) >= MAIL_MAX_BLOKKEN) break;
    }
    return $uit;
}

// ---- Lettertype ---------------------------------------------------------------

/** CSS-lettertypestapel: eigen Google-font (alleen letters/cijfers/spaties) of een van de vaste keuzes. */
function mail_font_stack($hs) {
    if (($hs['eigenFont'] ?? '') !== '') return "'" . $hs['eigenFont'] . "', Arial, Helvetica, sans-serif";
    return MAIL_LETTERTYPES[$hs['lettertype']] ?? MAIL_LETTERTYPES['opensans'];
}
/** <link> naar Google Fonts voor Open Sans of het eigen lettertype (mailprogramma's die geen web-fonts tonen vallen terug op Arial). */
function mail_font_link($hs) {
    if (($hs['eigenFont'] ?? '') !== '') return '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=' . str_replace(' ', '+', $hs['eigenFont']) . '&amp;display=swap">';
    if (($hs['lettertype'] ?? '') === 'opensans') return '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;700&amp;display=swap">';
    return '';
}

// ---- C.A.-logo's (logo-finder) ----------------------------------------------------

function mail_logo_basis() { return defined('MAIL_LOGO_BASE') ? MAIL_LOGO_BASE : 'https://raw.githubusercontent.com/CAWSCIT/logo-finder/main/public/img/'; }
function mail_logo_catalogus() { $l = include __DIR__ . '/lib_mail_logos.php'; return is_array($l) ? $l : []; }

/**
 * Haalt een logo uit de catalogus op, verkleint het (standaard max. 800 px breed; $max = 0 laat de oorspronkelijke grootte staan, tot 3000 px; verhouding blijft gelijk) en bewaart het
 * onder een vaste naam (md5 van de bestandsnaam) in mail_afbeeldingen/. Geeft [src, fout] terug.
 */
function mail_logo_importeren($naam, $max = 800) {
    if (!in_array($naam, mail_logo_catalogus(), true)) return [null, 'Dit logo staat niet in de catalogus.'];
    $dir = mail_afbeeldingen_dir();
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $bestandsnaam = md5($naam) . ($max > 0 ? '' : '_vol') . '.png';
    $breed = $max > 0 ? (int)$max : 3000;
    if (is_file($dir . '/' . $bestandsnaam)) return ['mail_afbeeldingen/' . $bestandsnaam, null];
    $url = mail_logo_basis() . rawurlencode($naam);
    $data = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => (int)($opties['timeout'] ?? 40), CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_MAXFILESIZE => 6 * 1024 * 1024]);
        $data = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($code !== 200) $data = false;
    } else {
        $data = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 40]]));
    }
    if (!is_string($data) || strlen($data) > 6 * 1024 * 1024 || substr($data, 0, 8) !== "\x89PNG\r\n\x1a\n") return [null, 'Het logo kon niet worden opgehaald. Probeer het later opnieuw.'];
    if (function_exists('imagecreatefromstring') && function_exists('imagepng')) {
        $im = @imagecreatefromstring($data);
        if ($im) {
            $w = imagesx($im); $h = imagesy($im);
            if ($w > $breed) {
                $nh = (int)round($h * $breed / $w);
                $nw = imagecreatetruecolor($breed, $nh);
                imagealphablending($nw, false); imagesavealpha($nw, true);
                imagefill($nw, 0, 0, imagecolorallocatealpha($nw, 0, 0, 0, 127));
                imagecopyresampled($nw, $im, 0, 0, 0, 0, $breed, $nh, $w, $h);
                ob_start(); imagepng($nw, null, 8); $kleiner = ob_get_clean();
                if ($kleiner) $data = $kleiner;
                imagedestroy($nw);
            }
            imagedestroy($im);
        }
    }
    if (@file_put_contents($dir . '/' . $bestandsnaam, $data) === false) return [null, 'Opslaan van het logo is mislukt.'];
    return ['mail_afbeeldingen/' . $bestandsnaam, null];
}

// ---- Renderen ------------------------------------------------------------------

function mail_e($t) { return htmlspecialchars((string)$t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/**
 * Eenvoudige opmaak -> HTML. Alles wordt eerst ge-escaped; daarna alleen:
 * **vet**, [tekst](https://link), regels die met "- " beginnen = opsomming, lege regel = nieuwe alinea.
 */
function mail_tekst_html($tekst, $stijl) {
    $tekst = trim(str_replace("\r", '', (string)$tekst));
    if ($tekst === '') return '';
    $inline = function ($regel) use ($stijl) {
        $r = mail_e($regel);
        $r = preg_replace_callback('/\[([^\]]{1,200})\]\(([^)\s]{1,600})\)/u', function ($m) use ($stijl) {
            $url = mail_url(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($url === '') return $m[0];
            return '<a href="' . mail_e($url) . '" style="color:' . $stijl['link'] . ';text-decoration:underline;">' . $m[1] . '</a>';
        }, $r);
        return preg_replace('/\*\*(.+?)\*\*/us', '<strong>$1</strong>', $r);
    };
    $uit = '';
    foreach (preg_split('/\n{2,}/', $tekst) as $alinea) {
        $regels = explode("\n", $alinea);
        $isLijst = true;
        foreach ($regels as $r) { if (!preg_match('/^\s*-\s+\S/', $r)) { $isLijst = false; break; } }
        if ($isLijst) {
            $uit .= '<ul style="margin:0 0 14px 0;padding-left:22px;">';
            foreach ($regels as $r) $uit .= '<li style="margin:0 0 4px 0;">' . $inline(preg_replace('/^\s*-\s+/', '', $r)) . '</li>';
            $uit .= '</ul>';
        } else {
            $uit .= '<p style="margin:0 0 14px 0;">' . implode('<br>', array_map($inline, $regels)) . '</p>';
        }
    }
    return $uit;
}

function mail_knop_html($label, $url, $uitlijning, $stijl) {
    if ($label === '' || $url === '') return '';
    return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="' . $uitlijning . '" style="margin:6px 0;"><tr>'
        . '<td align="center" bgcolor="' . $stijl['knop'] . '" style="border-radius:6px;">'
        . '<a href="' . mail_e($url) . '" style="display:inline-block;padding:12px 24px;font-family:' . $stijl['font'] . ';font-size:16px;font-weight:bold;color:' . $stijl['knoptekst'] . ';text-decoration:none;border-radius:6px;">' . mail_e($label) . '</a>'
        . '</td></tr></table>';
}

function mail_youtube_id($url) {
    $p = parse_url($url);
    $host = strtolower($p['host'] ?? '');
    $host = preg_replace('/^(www|m)\./', '', $host);
    if ($host === 'youtu.be') { $id = trim((string)($p['path'] ?? ''), '/'); }
    elseif ($host === 'youtube.com' || $host === 'youtube-nocookie.com') {
        parse_str($p['query'] ?? '', $q);
        $id = $q['v'] ?? '';
        if ($id === '' && preg_match('#^/(embed|shorts|live)/([^/?]+)#', $p['path'] ?? '', $m)) $id = $m[2];
    } else return '';
    return preg_match('/^[A-Za-z0-9_\-]{6,20}$/', (string)$id) ? $id : '';
}

/** Per-blok achtergrondkleur (optioneel) om de rij van het blok heen. */
function mail_blok_html($b, $stijl) {
    $st = $stijl;
    if (!empty($b['kleur'])) { $st['tekst'] = $st['titel'] = $st['link'] = $b['kleur']; }
    if (!empty($b['knopkleur'])) $st['knop'] = $b['knopkleur'];
    if (!empty($b['knoptekstkleur'])) $st['knoptekst'] = $b['knoptekstkleur'];
    $h = mail_blok_html_basis($b, $st);
    $bg = $b['achtergrond'] ?? '';
    if ($h === '' || !preg_match('/^#[0-9a-f]{6}$/', $bg)) return $h;
    $h = preg_replace('/^<tr><td /', '<tr><td bgcolor="' . $bg . '" ', $h, 1);
    return preg_replace('/style="/', 'style="background:' . $bg . ';', $h, 1);
}

function mail_blok_html_basis($b, $stijl) {
    $font = $stijl['font'];
    $pad = 'padding:12px 30px;';
    switch ($b['type']) {
        case 'titel': {
            if ($b['tekst'] === '') return '';
            $px = $b['niveau'] === 2 ? 20 : 28;
            return '<tr><td style="' . $pad . 'font-family:' . $font . ';text-align:' . $b['uitlijning'] . ';"><h' . $b['niveau'] . ' style="margin:0;font-size:' . $px . 'px;line-height:1.25;color:' . $stijl['titel'] . ';font-family:' . $font . ';">' . mail_e($b['tekst']) . '</h' . $b['niveau'] . '></td></tr>';
        }
        case 'tekst': {
            $h = mail_tekst_html($b['tekst'], $stijl);
            if ($h === '') return '';
            return '<tr><td style="' . $pad . 'font-family:' . $font . ';font-size:16px;line-height:1.55;color:' . $stijl['tekst'] . ';text-align:' . $b['uitlijning'] . ';">' . $h . '</td></tr>';
        }
        case 'afbeelding': {
            $src = mail_afbeelding_absoluut($b['src']);
            if ($src === '') return '';
            $px = $b['volledig'] ? 600 : max(40, (int)round(540 * $b['breedte'] / 100));
            $img = '<img src="' . mail_e($src) . '" alt="' . mail_e($b['alt']) . '" width="' . $px . '" style="display:inline-block;width:' . ($b['volledig'] ? '100%' : $px . 'px') . ';max-width:100%;height:auto;border:0;">';
            if ($b['link'] !== '') $img = '<a href="' . mail_e($b['link']) . '">' . $img . '</a>';
            return '<tr><td style="' . ($b['volledig'] ? 'padding:0;' : 'padding:12px 30px;') . 'text-align:' . ($b['volledig'] ? 'left' : $b['uitlijning']) . ';line-height:0;font-size:0;">' . $img . '</td></tr>';
        }
        case 'tekstafbeelding': {
            $src = mail_afbeelding_absoluut($b['src']);
            $tekst = '';
            if ($b['titel'] !== '') $tekst .= '<h2 style="margin:0 0 10px 0;font-size:20px;line-height:1.25;color:' . $stijl['titel'] . ';font-family:' . $font . ';">' . mail_e($b['titel']) . '</h2>';
            $tekst .= mail_tekst_html($b['tekst'], $stijl);
            $tekst .= mail_knop_html($b['knopLabel'], $b['knopUrl'], 'left', $stijl);
            $img = $src !== '' ? '<img src="' . mail_e($src) . '" alt="' . mail_e($b['alt']) . '" width="250" style="display:block;width:100%;max-width:100%;height:auto;border:0;">' : '';
            $cI = '<td class="kol" width="270" valign="top" style="width:270px;padding:0 10px 0 0;">' . $img . '</td>';
            $cT = '<td class="kol" width="270" valign="top" style="width:270px;padding:0 0 0 10px;font-family:' . $font . ';font-size:16px;line-height:1.55;color:' . $stijl['tekst'] . ';">' . $tekst . '</td>';
            if ($b['positie'] === 'rechts') { $cI = str_replace('padding:0 10px 0 0', 'padding:0 0 0 10px', $cI); $cT = str_replace('padding:0 0 0 10px', 'padding:0 10px 0 0', $cT); }
            return '<tr><td style="' . $pad . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . ($b['positie'] === 'rechts' ? $cT . $cI : $cI . $cT) . '</tr></table></td></tr>';
        }
        case 'kolommen': {
            $w = $b['aantal'] === 3 ? 180 : 270;
            $cellen = '';
            foreach ($b['kolommen'] as $i => $k) {
                $inh = '';
                if ($k['titel'] !== '') $inh .= '<h2 style="margin:0 0 8px 0;font-size:18px;line-height:1.25;color:' . $stijl['titel'] . ';font-family:' . $font . ';">' . mail_e($k['titel']) . '</h2>';
                $inh .= mail_tekst_html($k['tekst'], $stijl);
                $cellen .= '<td class="kol" width="' . $w . '" valign="top" style="width:' . $w . 'px;padding:0 ' . ($i < $b['aantal'] - 1 ? '10' : '0') . 'px 0 ' . ($i > 0 ? '10' : '0') . 'px;font-family:' . $font . ';font-size:15px;line-height:1.5;color:' . $stijl['tekst'] . ';">' . $inh . '</td>';
            }
            return '<tr><td style="' . $pad . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . $cellen . '</tr></table></td></tr>';
        }
        case 'knop': {
            $k = mail_knop_html($b['label'], $b['url'], $b['uitlijning'], $stijl);
            return $k === '' ? '' : '<tr><td style="' . $pad . 'text-align:' . $b['uitlijning'] . ';">' . $k . '</td></tr>';
        }
        case 'lijn':
            return '<tr><td style="padding:12px 30px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-top:1px solid #d9dedc;font-size:0;line-height:0;height:1px;">&nbsp;</td></tr></table></td></tr>';
        case 'filmpje': {
            if ($b['url'] === '') return '';
            $id = mail_youtube_id($b['url']);
            $titel = $b['titel'] !== '' ? $b['titel'] : 'Bekijk het filmpje';
            $uit = '<tr><td style="' . $pad . 'font-family:' . $font . ';text-align:center;">';
            if ($id !== '') $uit .= '<a href="' . mail_e($b['url']) . '"><img src="https://img.youtube.com/vi/' . $id . '/hqdefault.jpg" alt="' . mail_e($titel) . '" width="540" style="display:block;width:100%;max-width:100%;height:auto;border:0;"></a>';
            $uit .= '<p style="margin:10px 0 0 0;font-size:16px;"><a href="' . mail_e($b['url']) . '" style="color:' . $stijl['link'] . ';font-weight:bold;text-decoration:underline;">▶ ' . mail_e($titel) . '</a></p></td></tr>';
            return $uit;
        }
        case 'sociaal': {
            $delen = [];
            foreach (MAIL_NETWERKEN as $n => $naam) if ($b['links'][$n] !== '') $delen[] = '<a href="' . mail_e($b['links'][$n]) . '" style="color:' . $stijl['link'] . ';font-weight:bold;text-decoration:none;">' . $naam . '</a>';
            if (!$delen) return '';
            return '<tr><td style="' . $pad . 'font-family:' . $font . ';font-size:15px;text-align:' . $b['uitlijning'] . ';">' . implode(' &nbsp;·&nbsp; ', $delen) . '</td></tr>';
        }
        case 'standaard': {
            if ($b['tekst'] === '') return '';
            return '<tr><td style="' . $pad . 'font-family:' . $font . ';font-size:12px;line-height:1.5;color:' . $stijl['tekst'] . ';text-align:' . $b['uitlijning'] . ';">' . nl2br(mail_e($b['tekst'])) . '</td></tr>';
        }
        case 'witruimte':
            return '<tr><td style="height:' . (int)$b['hoogte'] . 'px;line-height:' . (int)$b['hoogte'] . 'px;font-size:0;">&nbsp;</td></tr>';
    }
    return '';
}

/** Volledige HTML van de e-mail. $mail = opgeslagen of (schoon gemaakt) concept. */
function mail_render($mail, $doel = '') {
    $hs = mail_huisstijl_schoon($mail['huisstijl'] ?? []);
    $hs['font'] = mail_font_stack($hs);
    $rijen = '';
    $laatsteBg = '';
    foreach (mail_blokken_schoon($mail['blokken'] ?? []) as $b) { $r = mail_blok_html($b, $hs); if ($r !== '') $laatsteBg = $b['achtergrond'] ?? ''; $rijen .= $r; }
    if ($rijen === '') $rijen = '<tr><td style="padding:40px 30px;font-family:' . $hs['font'] . ';color:#8a9390;text-align:center;">Voeg blokken toe om je e-mail op te bouwen.</td></tr>';
    $logo = '';
    if ($hs['logo'] !== '') {
        $logo = '<tr><td align="center" style="padding:0 0 18px 0;"><img src="' . mail_e(mail_afbeelding_absoluut($hs['logo'])) . '" alt="" width="' . $hs['logoBreedte'] . '" style="display:block;width:' . $hs['logoBreedte'] . 'px;max-width:100%;height:auto;border:0;"></td></tr>';
    }
    $voet = $hs['voettekst'] !== '' ? '<tr><td align="center" style="padding:18px 20px 0 20px;font-family:' . $hs['font'] . ';font-size:12px;line-height:1.5;color:#ffffff;">' . nl2br(mail_e($hs['voettekst'])) . '</td></tr>' : '';
    $voet .= mail_afmeld_html($doel, $hs);
    $voorbeeld = mail_een_regel($mail['voorbeeldtekst'] ?? '', 120);
    $pre = $voorbeeld !== '' ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:' . $hs['achtergrond'] . ';">' . mail_e($voorbeeld) . '</div>' : '';
    return '<!DOCTYPE html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . mail_e($mail['onderwerp'] ?? '') . '</title>' . mail_font_link($hs)
        . '<style>body{margin:0;padding:0;}img{-ms-interpolation-mode:bicubic;}a{word-wrap:break-word;}@media only screen and (max-width:620px){.hoofd{width:100%!important;}.kol{display:block!important;width:100%!important;padding:0 0 16px 0!important;}}</style>'
        . '</head><body style="margin:0;padding:0;background:' . $hs['achtergrond'] . ';">' . $pre
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $hs['achtergrond'] . '" style="background:' . $hs['achtergrond'] . ';"><tr><td align="center" style="padding:24px 10px;">'
        . '<table role="presentation" class="hoofd" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:100%;">' . $logo
        . '<tr><td><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $hs['kaart'] . '" style="background:' . $hs['kaart'] . ';border-radius:4px;">' . $rijen . '<tr><td' . ($laatsteBg !== '' ? ' bgcolor="' . $laatsteBg . '" style="background:' . $laatsteBg . ';height:18px;font-size:0;line-height:0;"' : ' style="height:18px;font-size:0;line-height:0;"') . '>&nbsp;</td></tr></table></td></tr>'
        . $voet . '</table></td></tr></table></body></html>';
}

// ---- Laposta -------------------------------------------------------------------

function mail_instellingen_pad() { return DATA_DIR . '/mail_instellingen.json'; }
/**
 * De API-sleutel staat in een eigen PHP-bestand (data/laposta_sleutel.php) dat alleen een waarde teruggeeft.
 * Mocht de .htaccess van data/ ooit niet werken, dan toont de webserver dus een leeg scherm in plaats van de sleutel.
 */
function laposta_sleutel_pad() { return DATA_DIR . '/laposta_sleutel.php'; }
function laposta_sleutel() {
    if (defined('LAPOSTA_API_KEY') && LAPOSTA_API_KEY !== '') return LAPOSTA_API_KEY;
    $pad = laposta_sleutel_pad();
    if (!is_file($pad)) return '';
    $k = (static function ($p) { return include $p; })($pad);
    return is_string($k) ? $k : '';
}
function laposta_sleutel_opslaan($sleutel) {
    $pad = laposta_sleutel_pad();
    if ($sleutel === '') { if (is_file($pad)) @unlink($pad); return true; }
    $ok = @file_put_contents($pad, "<?php\nreturn " . var_export($sleutel, true) . ";\n", LOCK_EX) !== false;
    if ($ok) @chmod($pad, 0640);
    return $ok;
}

/** Form-encoding zoals Laposta het wil: from[name]=..&list_ids[]=a&list_ids[]=b */
function laposta_codeer($params) {
    $delen = [];
    foreach ($params as $k => $v) {
        if (is_array($v)) {
            $lijstig = array_keys($v) === range(0, count($v) - 1);
            foreach ($v as $k2 => $v2) $delen[] = rawurlencode($k . '[' . ($lijstig ? '' : $k2) . ']') . '=' . rawurlencode(is_bool($v2) ? ($v2 ? 'true' : 'false') : (string)$v2);
        } else {
            $delen[] = rawurlencode($k) . '=' . rawurlencode(is_bool($v) ? ($v ? 'true' : 'false') : (string)$v);
        }
    }
    return implode('&', $delen);
}

/** @return array [httpStatus, json|null, foutTekst|null] */
function laposta_aanroep($methode, $pad, $params = []) {
    $sleutel = laposta_sleutel();
    if ($sleutel === '') return [0, null, 'Laposta is nog niet gekoppeld (API-sleutel ontbreekt).'];
    if (!function_exists('curl_init')) return [0, null, 'Op deze server ontbreekt cURL; de Laposta-koppeling kan niet werken.'];
    $url = rtrim(LAPOSTA_API_BASE, '/') . $pad;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => (int)($opties['timeout'] ?? 40),
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_USERPWD => $sleutel . ':',
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_CUSTOMREQUEST => $methode,
    ]);
    if ($methode === 'POST') curl_setopt($ch, CURLOPT_POSTFIELDS, laposta_codeer($params));
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($body === false) return [0, null, 'Geen verbinding met Laposta' . ($cerr ? ' (' . $cerr . ')' : '') . '.'];
    $json = json_decode($body, true);
    if ($status >= 400 || !is_array($json)) {
        $msg = is_array($json) ? ($json['error']['message'] ?? null) : null;
        if ($status === 401) $msg = 'De Laposta API-sleutel wordt niet geaccepteerd.';
        if ($status === 429) $msg = 'Laposta zegt: te veel verzoeken, probeer het over een minuut opnieuw.';
        if ($status === 402) $msg = 'Laposta: de verwerkersovereenkomst is nog niet getekend (nodig om te versturen).';
        return [$status, $json, $msg ?: ('Onverwacht antwoord van Laposta (HTTP ' . $status . ').')];
    }
    return [$status, $json, null];
}

/** Tijdstip in de tijdzone van het Laposta-account (standaard Europe/Amsterdam; zet MAIL_TIMEZONE in district.php om dit te wijzigen). */
function laposta_tijdstip($datum, $tijd) {
    try {
        $dt = new DateTime($datum . ' ' . $tijd, new DateTimeZone(defined('MAIL_TIMEZONE') ? MAIL_TIMEZONE : 'Europe/Amsterdam'));
        return $dt;
    } catch (Exception $e) { return null; }
}

// ---- Verzendkoppelingen: Laposta, Mailchimp, Brevo of alleen HTML-export (district kiest in de instellingen). ----------------------------------------------------------

if (!defined('BREVO_API_BASE')) define('BREVO_API_BASE', 'https://api.brevo.com/v3');

function mail_providers() {
    return [
        'laposta' => ['naam' => 'Laposta', 'sleutelLabel' => 'Laposta API-sleutel', 'sleutelHint' => 'Laposta → Account → Integraties → API.', 'patroon' => '/^[A-Za-z0-9_\-]{8,100}$/', 'meerdereLijsten' => true, 'geenSleutel' => false],
        'mailchimp' => ['naam' => 'Mailchimp', 'sleutelLabel' => 'Mailchimp API-key', 'sleutelHint' => 'Mailchimp → Profile → Extras → API keys (eindigt op bijv. -us21).', 'patroon' => '/^[A-Za-z0-9]{16,64}-[a-z]{2}[0-9]{1,3}$/', 'meerdereLijsten' => false, 'geenSleutel' => false],
        'brevo' => ['naam' => 'Brevo', 'sleutelLabel' => 'Brevo API-sleutel', 'sleutelHint' => 'Brevo → SMTP & API → API-sleutels (v3).', 'patroon' => '/^[A-Za-z0-9_\-]{20,200}$/', 'meerdereLijsten' => true, 'geenSleutel' => false],
        'export' => ['naam' => 'Alleen HTML-export', 'sleutelLabel' => '', 'sleutelHint' => 'Geen koppeling: je downloadt de HTML en plakt die in je eigen mailtool.', 'patroon' => '', 'meerdereLijsten' => true, 'geenSleutel' => true],
    ];
}
function mail_provider_actief() {
    $i = read_json(mail_instellingen_pad(), []);
    $p = (string)($i['provider'] ?? (defined('MAIL_PROVIDER') ? MAIL_PROVIDER : 'laposta'));
    return isset(mail_providers()[$p]) ? $p : 'laposta';
}
function mail_provider_naam($p) { return mail_providers()[$p]['naam'] ?? 'Laposta'; }
function mail_sleutel_const($p) { return ['laposta' => 'LAPOSTA_API_KEY', 'mailchimp' => 'MAILCHIMP_API_KEY', 'brevo' => 'BREVO_API_KEY'][$p] ?? null; }
function mail_sleutel_pad($p) { return DATA_DIR . '/mail_sleutel_' . preg_replace('/[^a-z]/', '', $p) . '.php'; }
function mail_sleutel($p) {
    if ($p === 'laposta') return laposta_sleutel();
    $c = mail_sleutel_const($p);
    if ($c && defined($c) && constant($c) !== '') return (string)constant($c);
    if (!isset(mail_providers()[$p]) || mail_providers()[$p]['geenSleutel']) return '';
    $pad = mail_sleutel_pad($p);
    if (!is_file($pad)) return '';
    $k = (static function ($f) { return include $f; })($pad);
    return is_string($k) ? $k : '';
}
function mail_sleutel_opslaan($p, $sleutel) {
    if ($p === 'laposta') return laposta_sleutel_opslaan($sleutel);
    if (!isset(mail_providers()[$p]) || mail_providers()[$p]['geenSleutel']) return false;
    $pad = mail_sleutel_pad($p);
    if ($sleutel === '') { if (is_file($pad)) @unlink($pad); return true; }
    $ok = @file_put_contents($pad, "<?php\nreturn " . var_export($sleutel, true) . ";\n", LOCK_EX) !== false;
    if ($ok) @chmod($pad, 0640);
    return $ok;
}
function mail_sleutel_in_config($p) { $c = mail_sleutel_const($p); return $c && defined($c) && constant($c) !== ''; }
function mail_gekoppeld($p) { return mail_sleutel($p) !== ''; }

/** Gewone JSON-aanroep (Mailchimp, Brevo). @return array [httpStatus, json|null, foutTekst|null] */
function mail_http($naam, $methode, $url, $headers, $userpwd, $params, $opties = []) {
    if (!function_exists('curl_init')) return [0, null, 'Op deze server ontbreekt cURL; de koppeling kan niet werken.'];
    $h = array_merge(['Accept: application/json'], $headers);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => (int)($opties['timeout'] ?? 40), CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_USERAGENT => 'PI-Werkportaal/1.0'];
    if ($userpwd !== null) $opt[CURLOPT_USERPWD] = $userpwd;
    if (!empty($opties['multipart'])) { $opt[CURLOPT_POSTFIELDS] = $opties['multipart']; $h[] = 'Expect:'; }
    elseif ($params !== null) { $opt[CURLOPT_POSTFIELDS] = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $h[] = 'Content-Type: application/json'; }
    $opt[CURLOPT_HTTPHEADER] = $h;
    $ch = curl_init($url);
    curl_setopt_array($ch, $opt);
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($body === false) return [0, null, sprintf('Geen verbinding met %s', $naam) . ($cerr ? ' (' . $cerr . ')' : '') . '.'];
    $json = json_decode($body, true);
    if ($status >= 300) {
        $msg = null;
        if (is_array($json)) {
            $msg = $json['detail'] ?? $json['message'] ?? $json['title'] ?? null;
            if (!empty($json['errors'][0]['message'])) $msg = ($msg ? $msg . ' ' : '') . $json['errors'][0]['message'];
            if (!is_string($msg)) $msg = null;
            if ($msg !== null) $msg = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $msg)), 0, 300);
        }
        if ($status === 401 || $status === 403) $msg = sprintf('De API-sleutel van %s wordt niet geaccepteerd.', $naam);
        if ($status === 429) $msg = sprintf('%s zegt: te veel verzoeken (sommige diensten staan maar enkele aanvragen per uur toe). Probeer het later opnieuw.', $naam);
        return [$status, is_array($json) ? $json : null, $msg ?: sprintf('Onverwacht antwoord van %s (HTTP %d).', $naam, $status)];
    }
    return [$status, is_array($json) ? $json : [], null];
}
function mailchimp_aanroep($methode, $pad, $params = null) {
    $k = mail_sleutel('mailchimp');
    if ($k === '') return [0, null, sprintf('%s is nog niet gekoppeld (API-sleutel ontbreekt).', 'Mailchimp')];
    if (defined('MAILCHIMP_API_BASE')) $basis = rtrim(MAILCHIMP_API_BASE, '/');
    elseif (preg_match('/-([a-z]{2}[0-9]{1,3})$/', $k, $mm)) $basis = 'https://' . $mm[1] . '.api.mailchimp.com/3.0';
    else return [0, null, 'De Mailchimp API-key moet eindigen op een datacenter, zoals -us21.'];
    return mail_http('Mailchimp', $methode, $basis . $pad, [], 'ca-portal:' . $k, $params);
}
function brevo_aanroep($methode, $pad, $params = null) {
    $k = mail_sleutel('brevo');
    if ($k === '') return [0, null, sprintf('%s is nog niet gekoppeld (API-sleutel ontbreekt).', 'Brevo')];
    return mail_http('Brevo', $methode, rtrim(BREVO_API_BASE, '/') . $pad, ['api-key: ' . $k], null, $params);
}

/** Ontvangerslijsten van de actieve koppeling. @return array [lijsten, httpStatus, foutTekst|null] */
function mail_provider_lijsten($p) {
    $lijsten = [];
    if ($p === 'laposta') {
        [$st, $json, $fout] = laposta_aanroep('GET', '/list');
        if ($fout) return [[], $st, $fout];
        foreach ($json['data'] ?? [] as $r) {
            $l = $r['list'] ?? [];
            if (!empty($l['list_id'])) $lijsten[] = ['id' => (string)$l['list_id'], 'naam' => $l['name'] ?? $l['list_id'], 'aantal' => (int)($l['members']['active_count'] ?? $l['members']['active'] ?? 0)];
        }
    } elseif ($p === 'mailchimp') {
        [$st, $json, $fout] = mailchimp_aanroep('GET', '/lists?count=100&fields=lists.id,lists.name,lists.stats.member_count');
        if ($fout) return [[], $st, $fout];
        foreach ($json['lists'] ?? [] as $l) if (!empty($l['id'])) $lijsten[] = ['id' => (string)$l['id'], 'naam' => $l['name'] ?? $l['id'], 'aantal' => (int)($l['stats']['member_count'] ?? 0)];
    } elseif ($p === 'brevo') {
        [$st, $json, $fout] = brevo_aanroep('GET', '/contacts/lists?limit=50&offset=0');
        if ($fout) return [[], $st, $fout];
        foreach ($json['lists'] ?? [] as $l) if (isset($l['id'])) $lijsten[] = ['id' => (string)$l['id'], 'naam' => $l['name'] ?? (string)$l['id'], 'aantal' => (int)($l['uniqueSubscribers'] ?? $l['totalSubscribers'] ?? 0)];
    }
    return [$lijsten, 200, null];
}

/** Afmeldlink per doeltool: elke dienst heeft een eigen opmaaktag die zij zelf invullen. Laposta voegt de link zelf toe. */
function mail_export_doelen() {
    return [
        'algemeen'  => ['naam' => 'Andere tool (zonder afmeldlink)', 'afmeld' => '', 'adres' => ''],
        'laposta'   => ['naam' => 'Laposta', 'afmeld' => '', 'adres' => ''],
        'mailchimp' => ['naam' => 'Mailchimp', 'afmeld' => '*|UNSUB|*', 'adres' => '*|HTML:LIST_ADDRESS_HTML|*'],
        'brevo'     => ['naam' => 'Brevo', 'afmeld' => '{{ unsubscribe }}', 'adres' => ''],
        'mailerlite' => ['naam' => 'MailerLite', 'afmeld' => '{$unsubscribe}', 'adres' => ''],
    ];
}
function mail_afmeld_html($doel, $hs) {
    $d = mail_export_doelen()[$doel] ?? null;
    if (!$d || ($d['afmeld'] === '' && $d['adres'] === '')) return '';
    $stijl = 'padding:10px 20px 0 20px;font-family:' . $hs['font'] . ';font-size:12px;line-height:1.5;color:#ffffff;';
    $r = '';
    if ($d['afmeld'] !== '') $r .= '<tr><td align="center" style="' . $stijl . '"><a href="' . $d['afmeld'] . '" style="color:#ffffff;text-decoration:underline;">Afmelden voor deze e-mails</a></td></tr>';
    if ($d['adres'] !== '') $r .= '<tr><td align="center" style="' . $stijl . '">' . $d['adres'] . '</td></tr>';
    return $r;
}
function mail_bestandsnaam($naam) {
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$naam) ?: (string)$naam)), '-');
    return ($s !== '' ? mb_substr($s, 0, 60) : 'e-mail') . '.html';
}
function mail_extern_naam($m) { return mail_provider_naam($m['externProvider'] ?? 'laposta'); }

/** Hergebruikt het id van een eerder doorgezette campagne, maar alleen bij dezelfde dienst. */
function mail_extern_id($m, $p) {
    if (($m['externProvider'] ?? ($m['lapostaCampaignId'] ?? null ? 'laposta' : '')) !== $p) return null;
    return $m['externId'] ?? ($p === 'laposta' ? ($m['lapostaCampaignId'] ?? null) : null);
}

/** Gezamenlijke vorm van de uitkomst: ['fout' => ?, 'id' => ?, 'meldingen' => [], 'concept' => bool, 'ingepland' => bool] */
function mail_uitkomst() { return ['fout' => null, 'id' => null, 'meldingen' => [], 'concept' => false, 'ingepland' => false]; }

function mail_doorzet_laposta($m, $inst, $dt) {
    $u = mail_uitkomst();
    $velden = ['name' => $m['naam'], 'subject' => $m['onderwerp'], 'from' => ['name' => $inst['afzenderNaam'], 'email' => $inst['afzenderEmail']], 'list_ids' => $m['lijsten']];
    if ($m['voorbeeldtekst'] !== '') $velden['previewtext'] = $m['voorbeeldtekst'];
    if ($inst['antwoordEmail'] !== '') $velden['reply_to'] = $inst['antwoordEmail'];
    $lid = mail_extern_id($m, 'laposta');
    if ($lid) {
        [$st, $json, $fout] = laposta_aanroep('POST', '/campaign/' . rawurlencode($lid), $velden);
    } else {
        $velden['type'] = 'regular';
        [$st, $json, $fout] = laposta_aanroep('POST', '/campaign', $velden);
        if (!$fout) { $lid = $json['campaign']['campaign_id'] ?? null; if (!$lid) $fout = 'Laposta gaf geen campagne-nummer terug.'; }
    }
    $u['id'] = $lid;
    if ($fout) { $u['fout'] = 'Laposta: ' . $fout; return $u; }
    $u['concept'] = true;
    [$st, $json, $fout] = laposta_aanroep('POST', '/campaign/' . rawurlencode($lid) . '/content', ['html' => mail_render($m, 'laposta'), 'inline_css' => 'true']);
    if ($fout) { $u['fout'] = 'Laposta (inhoud): ' . $fout; return $u; }
    foreach ((array)($json['campaign']['report'] ?? $json['report'] ?? []) as $r) { if (is_string($r)) $u['meldingen'][] = $r; elseif (is_array($r) && !empty($r['message'])) $u['meldingen'][] = (string)$r['message']; }
    if ($dt) {
        [$st, $json, $fout] = laposta_aanroep('POST', '/campaign/' . rawurlencode($lid) . '/action/schedule', ['delivery_requested' => $dt->format('Y-m-d H:i:s')]);
        if ($fout) { $u['fout'] = sprintf('De e-mail staat als concept in %s, maar inplannen lukte niet: ', 'Laposta') . $fout; return $u; }
        $u['ingepland'] = true;
    }
    return $u;
}

function mail_doorzet_mailchimp($m, $inst, $dt) {
    $u = mail_uitkomst();
    if (count($m['lijsten']) > 1) $u['meldingen'][] = 'Mailchimp gebruikt één lijst per campagne: alleen de eerste gekozen lijst is gebruikt.';
    $inst_reply = $inst['antwoordEmail'] !== '' ? $inst['antwoordEmail'] : $inst['afzenderEmail'];
    $settings = ['subject_line' => $m['onderwerp'], 'title' => $m['naam'], 'from_name' => $inst['afzenderNaam'], 'reply_to' => $inst_reply];
    if ($m['voorbeeldtekst'] !== '') $settings['preview_text'] = $m['voorbeeldtekst'];
    $body = ['recipients' => ['list_id' => $m['lijsten'][0]], 'settings' => $settings];
    $cid = mail_extern_id($m, 'mailchimp');
    if ($cid) {
        [$st, $json, $fout] = mailchimp_aanroep('PATCH', '/campaigns/' . rawurlencode($cid), $body);
    } else {
        $body['type'] = 'regular';
        [$st, $json, $fout] = mailchimp_aanroep('POST', '/campaigns', $body);
        if (!$fout) { $cid = $json['id'] ?? null; if (!$cid) $fout = sprintf('%s gaf geen campagne-nummer terug.', 'Mailchimp'); }
    }
    $u['id'] = $cid;
    if ($fout) { $u['fout'] = 'Mailchimp: ' . $fout; return $u; }
    $u['concept'] = true;
    [$st, $json, $fout] = mailchimp_aanroep('PUT', '/campaigns/' . rawurlencode($cid) . '/content', ['html' => mail_render($m, 'mailchimp')]);
    if ($fout) { $u['fout'] = sprintf('%s (inhoud): ', 'Mailchimp') . $fout; return $u; }
    if ($dt) {
        $utc = (clone $dt)->setTimezone(new DateTimeZone('UTC'));
        [$st, $json, $fout] = mailchimp_aanroep('POST', '/campaigns/' . rawurlencode($cid) . '/actions/schedule', ['schedule_time' => $utc->format('Y-m-d\TH:i:s') . '+00:00']);
        if ($fout) { $u['fout'] = sprintf('De e-mail staat als concept in %s, maar inplannen lukte niet: ', 'Mailchimp') . $fout; return $u; }
        $u['ingepland'] = true;
    }
    return $u;
}

function mail_doorzet_brevo($m, $inst, $dt) {
    $u = mail_uitkomst();
    $body = ['name' => $m['naam'], 'subject' => $m['onderwerp'], 'sender' => ['name' => $inst['afzenderNaam'], 'email' => $inst['afzenderEmail']],
        'htmlContent' => mail_render($m, 'brevo'), 'recipients' => ['listIds' => array_map('intval', $m['lijsten'])]];
    if ($inst['antwoordEmail'] !== '') $body['replyTo'] = $inst['antwoordEmail'];
    if ($m['voorbeeldtekst'] !== '') $body['previewText'] = $m['voorbeeldtekst'];
    if ($dt) $body['scheduledAt'] = $dt->format('c');
    $cid = mail_extern_id($m, 'brevo');
    if ($cid) {
        [$st, $json, $fout] = brevo_aanroep('PUT', '/emailCampaigns/' . rawurlencode($cid), $body);
    } else {
        [$st, $json, $fout] = brevo_aanroep('POST', '/emailCampaigns', $body);
        if (!$fout) { $cid = $json['id'] ?? null; if (!$cid) $fout = sprintf('%s gaf geen campagne-nummer terug.', 'Brevo'); }
    }
    $u['id'] = $cid ? (string)$cid : null;
    if ($fout) { $u['fout'] = 'Brevo: ' . $fout; return $u; }
    $u['concept'] = true;
    if ($dt) $u['ingepland'] = true;
    return $u;
}

/** Cijfers van een doorgezette e-mail ophalen bij de dienst. Geeft [cijfers, fout]; de cijfers hebben bij elke dienst dezelfde velden. */
function mail_cijfers_ophalen($m) {
    $p = $m['externProvider'] ?? (!empty($m['lapostaCampaignId']) ? 'laposta' : '');
    $id = $p !== '' ? mail_extern_id($m, $p) : null;
    if (!$id) return [null, 'Deze e-mail is nog niet doorgezet.'];
    $g = function ($a, ...$sleutels) { foreach ($sleutels as $k) if (is_array($a) && isset($a[$k]) && is_numeric($a[$k])) return (int)$a[$k]; return 0; };
    if ($p === 'laposta') {
        [$st, $json, $fout] = laposta_aanroep('GET', '/report/' . rawurlencode((string)$id));
        if ($fout) return [null, $fout];
        $r = $json['report'] ?? $json;
        if (!is_array($r) || !isset($r['sent'])) return [null, sprintf('%s gaf geen cijfers terug.', 'Laposta')];
        $c = ['verzonden' => $g($r, 'sent'), 'afgeleverd' => $g($r, 'accepted'), 'geopend' => $g($r, 'opened_unique'), 'kliks' => $g($r, 'clicked_unique'),
            'afgemeld' => $g($r, 'unsubscribed'), 'bounces' => $g($r, 'hardbounced') + $g($r, 'softbounced'), 'klachten' => $g($r, 'complained')];
    } elseif ($p === 'mailchimp') {
        [$st, $json, $fout] = mailchimp_aanroep('GET', '/reports/' . rawurlencode((string)$id));
        if ($fout) return [null, $fout];
        if (!is_array($json) || !isset($json['emails_sent'])) return [null, sprintf('%s gaf geen cijfers terug.', 'Mailchimp')];
        $bounces = $g($json['bounces'] ?? [], 'hard_bounces') + $g($json['bounces'] ?? [], 'soft_bounces');
        $c = ['verzonden' => $g($json, 'emails_sent'), 'afgeleverd' => max(0, $g($json, 'emails_sent') - $bounces), 'geopend' => $g($json['opens'] ?? [], 'unique_opens'),
            'kliks' => $g($json['clicks'] ?? [], 'unique_subscriber_clicks', 'unique_clicks'), 'afgemeld' => $g($json, 'unsubscribed'), 'bounces' => $bounces, 'klachten' => $g($json, 'abuse_reports')];
    } elseif ($p === 'brevo') {
        [$st, $json, $fout] = brevo_aanroep('GET', '/emailCampaigns/' . rawurlencode((string)$id) . '?statistics=globalStats');
        if ($fout) return [null, $fout];
        $s = $json['statistics']['globalStats'] ?? null;
        if (!is_array($s) || !isset($s['sent'])) return [null, sprintf('%s gaf geen cijfers terug.', 'Brevo')];
        $c = ['verzonden' => $g($s, 'sent'), 'afgeleverd' => $g($s, 'delivered'), 'geopend' => $g($s, 'uniqueViews'), 'kliks' => $g($s, 'uniqueClicks'),
            'afgemeld' => $g($s, 'unsubscriptions'), 'bounces' => $g($s, 'hardBounces') + $g($s, 'softBounces'), 'klachten' => $g($s, 'complaints')];
    } else {
        return [null, sprintf('%s gaf geen cijfers terug.', mail_provider_naam($p))];
    }
    return [$c, null];
}
