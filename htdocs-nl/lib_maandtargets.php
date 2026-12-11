<?php
// Maandelijkse targets: de opdracht van de voorzitter per maand voor gekozen rollen. Opslag in data/maandtargets.json, logboek in data/maandtargets_log.json, bijlagen in data/maandtargets_bijlagen/ (alleen bereikbaar via de API achter de login).
require_once __DIR__ . '/lib_opslag.php';
require_once __DIR__ . '/lib_modules.php';

const MAANDTARGET_MAX = 600;
const MAANDTARGET_TITEL_TEKENS = 120;
const MAANDTARGET_OPDRACHT_TEKENS = 5000;
const MAANDTARGET_BERICHT_TEKENS = 2000;
const MAANDTARGET_BIJLAGEN_MAX = 6;
const MAANDTARGET_LOG_MAX = 500;
const MAANDTARGET_MAIL_PER_BERICHT = 50;
const MAANDTARGET_FOTO_MAX_PX = 2000;
const MAANDTARGET_FOTO_MAX_PIXELS = 30000000;
const MAANDTARGET_SOORTEN = ['nieuw', 'bijgewerkt', 'herinnering'];
const MAANDTARGET_PERSONEN_MAX = 200;
const MAANDTARGET_NAGESTUURD_MAX = 200;

// ---- Limieten ---------------------------------------------------------------------------------------------------------
// Grenzen voor bijlagen. Het totaal na verwerking blijft onder MAANDTARGET_BIJLAGEN_MB (standaard 12 MB), zodat de e-mail met bijlagen bij de meeste mailservers past. Een verzoek is ook begrensd door de PHP-instellingen van de host.
function maandtarget_bijlagen_totaal_max() {
    $mb = defined('MAANDTARGET_BIJLAGEN_MB') ? (float)MAANDTARGET_BIJLAGEN_MB : 12.0;
    return (int)(max(1.0, min(40.0, $mb)) * 1048576);
}
function maandtarget_ini_bytes($naam) {
    $v = trim((string)ini_get($naam));
    if ($v === '') return 0;
    $n = (float)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
        case 'm': $n *= 1024;
        case 'k': $n *= 1024;
    }
    return (int)$n;
}
function maandtarget_bestand_max() {
    $lim = [25 * 1048576];
    foreach (['upload_max_filesize', 'post_max_size'] as $n) {
        $b = maandtarget_ini_bytes($n);
        if ($b > 0) $lim[] = $b;
    }
    return min($lim);
}
function maandtarget_verzoek_max() {
    $b = maandtarget_ini_bytes('post_max_size');
    return $b > 0 ? max(0, $b - 262144) : 25 * 1048576;
}
function maandtarget_mb($bytes) {
    $mb = $bytes / 1048576;
    return rtrim(rtrim(number_format($mb, 1, ',', ''), '0'), ',');
}
function maandtarget_grootte_tekst($bytes) {
    return $bytes < 1048576 ? max(1, (int)round($bytes / 1024)) . ' KB' : number_format($bytes / 1048576, 1, ',', '') . ' MB';
}
function maandtarget_limieten() {
    return [
        'maxBestanden' => MAANDTARGET_BIJLAGEN_MAX,
        'maxTotaalBytes' => maandtarget_bijlagen_totaal_max(),
        'maxBestandBytes' => maandtarget_bestand_max(),
        'maxVerzoekBytes' => maandtarget_verzoek_max(),
        'titelTekens' => MAANDTARGET_TITEL_TEKENS,
        'opdrachtTekens' => MAANDTARGET_OPDRACHT_TEKENS,
        'berichtTekens' => MAANDTARGET_BERICHT_TEKENS,
    ];
}

// ---- Opslag -----------------------------------------------------------------------------------------------------------
// Lezen, wijzigen en schrijven onder een bestandsslot, zodat twee tegelijkse wijzigingen elkaar niet overschrijven.
function maandtargets_pad() { return DATA_DIR . '/maandtargets.json'; }
function maandtargets_log_pad() { return DATA_DIR . '/maandtargets_log.json'; }
function maandtargets_bijlagen_dir() { return DATA_DIR . '/maandtargets_bijlagen'; }

function maandtargets_bestand_wijzig($pad, $fn) {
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
function maandtargets_opslag_wijzig($fn) { return maandtargets_bestand_wijzig(maandtargets_pad(), $fn); }
function maandtargets_alle() {
    $d = read_json(maandtargets_pad(), []);
    return is_array($d) ? array_values(array_filter($d, 'is_array')) : [];
}
function maandtarget_id_ok($id) { return is_string($id) && preg_match('/^[a-f0-9]{16,32}$/', $id) === 1; }
function maandtarget_zoek($id) {
    if (!maandtarget_id_ok($id)) return null;
    foreach (maandtargets_alle() as $t) {
        if (($t['id'] ?? '') === $id) return $t;
    }
    return null;
}

// ---- Rechten ----------------------------------------------------------------------------------------------------------
// Alleen de voorzitter plaatst, wijzigt en verwijdert maandtargets (nooit het demo-account). Iedereen die is ingelogd mag ze lezen.
function maandtarget_mag_beheren() {
    return !empty($_SESSION['user_id']) && !is_demo_gebruiker() && heeft_rol(['voorzitter']);
}
function maandtarget_wie() {
    return [mb_substr((string)($_SESSION['user_name'] ?? ''), 0, 80), (string)($_SESSION['user_id'] ?? '')];
}

// ---- Maanden en teksten -----------------------------------------------------------------------------------------------
function maandtarget_maandnamen() {
    return ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
}
function maandtarget_jaren() { $nu = (int)date('Y'); return [$nu - 1, $nu + 5]; }
function maandtarget_maand_geldig($m, $strikt = true) {
    if (!is_string($m) || !preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $m, $x)) return false;
    if (!$strikt) return true;
    [$van, $tot] = maandtarget_jaren();
    return (int)$x[1] >= $van && (int)$x[1] <= $tot;
}
function maandtarget_maand_label($m) {
    if (!maandtarget_maand_geldig($m, false)) return (string)$m;
    return maandtarget_maandnamen()[(int)substr($m, 5, 2) - 1] . ' ' . substr($m, 0, 4);
}
function maandtarget_titel_standaard($m) {
    $namen = maandtarget_maandnamen();
    return sprintf('Target %1$s %2$d', $namen[(int)substr($m, 5, 2) - 1], (int)substr($m, 0, 4));
}
function maandtarget_laatste_dag($m) {
    return $m . '-' . date('t', mktime(0, 0, 0, (int)substr($m, 5, 2), 1, (int)substr($m, 0, 4)));
}
function maandtarget_rollen_namen($rollen) {
    $uit = [];
    foreach ((array)$rollen as $r) $uit[] = ROLES[$r] ?? (string)$r;
    return $uit;
}
// Tekst opschonen: stuurtekens weg, regeleinden gelijk, hooguit een lege regel achter elkaar.
function maandtarget_tekst($s) {
    $s = str_replace(["\r\n", "\r"], "\n", is_scalar($s) ? (string)$s : '');
    $s = preg_replace('/[^\P{Cc}\n\t]/u', '', $s) ?? '';
    $s = preg_replace("/[ \t]+\n/", "\n", $s);
    $s = preg_replace("/\n{3,}/", "\n\n", $s);
    return trim($s);
}
function maandtarget_een_regel($s) {
    return trim((string)preg_replace('/\s+/u', ' ', maandtarget_tekst($s)));
}

// ---- Controle van de invoer -------------------------------------------------------------------------------------------
// Controle van de invoer. Bij wijzigen worden alleen de meegestuurde velden vervangen; een lege titel wordt de standaardtitel.
/** @return array [velden|null, foutTekst|null] */
function maandtarget_valideer($in, $bestaand) {
    $nieuw = $bestaand === null;
    $in = is_array($in) ? $in : [];
    $uit = [];
    if ($nieuw || array_key_exists('maand', $in)) {
        $m = is_string($in['maand'] ?? null) ? trim($in['maand']) : '';
        $zelfde = !$nieuw && $m === ($bestaand['maand'] ?? '');
        if (!maandtarget_maand_geldig($m, !$zelfde)) {
            [$van, $tot] = maandtarget_jaren();
            return [null, sprintf('Kies een geldige maand en een jaar tussen %d en %d.', $van, $tot)];
        }
        $uit['maand'] = $m;
    }
    $maand = $uit['maand'] ?? $bestaand['maand'];
    if ($nieuw || array_key_exists('titel', $in)) {
        $titel = maandtarget_een_regel($in['titel'] ?? '');
        if (mb_strlen($titel) > MAANDTARGET_TITEL_TEKENS) return [null, sprintf('De titel mag maximaal %d tekens zijn.', MAANDTARGET_TITEL_TEKENS)];
        $uit['titel'] = $titel !== '' ? $titel : maandtarget_titel_standaard($maand);
    }
    if ($nieuw || array_key_exists('rollen', $in)) {
        $gevraagd = is_array($in['rollen'] ?? null) ? array_values(array_filter($in['rollen'], 'is_string')) : [];
        $rollen = array_values(array_filter(array_keys(ROLES), static function ($r) use ($gevraagd) { return in_array((string)$r, $gevraagd, true); }));
        if (!$rollen) return [null, 'Kies minstens één rol die deze target krijgt.'];
        $uit['rollen'] = array_map('strval', $rollen);
    }
    foreach (['berichtVoor', 'berichtNa'] as $k) {
        if ($nieuw || array_key_exists($k, $in)) {
            $t = maandtarget_tekst($in[$k] ?? '');
            if (mb_strlen($t) > MAANDTARGET_BERICHT_TEKENS) return [null, sprintf('Een extra bericht mag maximaal %d tekens zijn.', MAANDTARGET_BERICHT_TEKENS)];
            $uit[$k] = $t;
        }
    }
    if ($nieuw || array_key_exists('opdracht', $in)) {
        $t = maandtarget_tekst($in['opdracht'] ?? '');
        if ($t === '') return [null, 'Vul de opdracht omschrijving in.'];
        if (mb_strlen($t) > MAANDTARGET_OPDRACHT_TEKENS) return [null, sprintf('De opdracht omschrijving mag maximaal %d tekens zijn.', MAANDTARGET_OPDRACHT_TEKENS)];
        $uit['opdracht'] = $t;
    }
    return [$uit, null];
}

// ---- Ontvangers -------------------------------------------------------------------------------------------------------
// Ontvangers zijn alle accounts met een van de gekozen rollen (live uit Ledenbeheer). De aantallen per rol zijn alleen voor de voorzitter.
function maandtarget_personen() {
    $uit = [];
    foreach (read_json(DATA_DIR . '/users.json', []) as $u) {
        if (!is_array($u) || empty($u['id'])) continue;
        $mail = trim((string)($u['email'] ?? ''));
        $uit[] = [
            'id' => (string)$u['id'], 'naam' => (string)($u['name'] ?? ''),
            'email' => filter_var($mail, FILTER_VALIDATE_EMAIL) ? $mail : '',
            'rollen' => array_values(array_unique(array_filter((array)normaliseer_gebruiker_rollen($u)['roles'], 'is_string'))),
            'aangemaakt' => (int)($u['createdAt'] ?? 0),
        ];
    }
    return $uit;
}
function maandtarget_ontvangers($rollen) {
    $uit = [];
    foreach (maandtarget_personen() as $p) {
        if (count(array_intersect($p['rollen'], (array)$rollen)) > 0) $uit[] = $p;
    }
    return $uit;
}
function maandtarget_aantallen_per_rol() {
    $uit = array_fill_keys(array_keys(ROLES), 0);
    foreach (read_json(DATA_DIR . '/users.json', []) as $u) {
        if (!is_array($u) || empty($u['id'])) continue;
        foreach (array_unique(normaliseer_gebruiker_rollen($u)['roles']) as $r) {
            if (isset($uit[$r])) $uit[$r]++;
        }
    }
    return $uit;
}

// ---- Bijlagen ---------------------------------------------------------------------------------------------------------
// Bijlagen (documenten en afbeeldingen). Type en inhoud worden gecontroleerd met dezelfde regels als de ledenuploads; bestanden krijgen een willekeurige naam en zijn alleen via de API achter de login op te halen.
function maandtarget_uploads() {
    $f = $_FILES['bestanden'] ?? null;
    if (!is_array($f) || !isset($f['name'])) return [];
    $uit = [];
    foreach ((array)$f['name'] as $i => $naam) {
        $uit[] = [
            'name' => is_array($f['name']) ? (string)$naam : (string)$f['name'],
            'tmp_name' => is_array($f['name']) ? (string)$f['tmp_name'][$i] : (string)$f['tmp_name'],
            'error' => (int)(is_array($f['name']) ? $f['error'][$i] : $f['error']),
            'size' => (int)(is_array($f['name']) ? $f['size'][$i] : $f['size']),
        ];
    }
    return $uit;
}
function maandtarget_pad_ok($pad) { return is_string($pad) && preg_match('/^[a-f0-9]{64}\.[a-z0-9]{2,5}$/', $pad) === 1; }
function maandtarget_bijlage_pad($b) { return maandtargets_bijlagen_dir() . '/' . basename((string)($b['pad'] ?? '')); }
function maandtarget_bijlagen_wis($lijst) {
    foreach ((array)$lijst as $b) {
        if (is_array($b) && maandtarget_pad_ok($b['pad'] ?? null)) @unlink(maandtarget_bijlage_pad($b));
    }
}
function maandtarget_bijlagen_bytes($lijst) {
    $n = 0;
    foreach ((array)$lijst as $b) $n += (int)($b['grootte'] ?? 0);
    return $n;
}
function maandtarget_geheugen_ok($w, $h) {
    $lim = maandtarget_ini_bytes('memory_limit');
    if ($lim <= 0) return true;
    return $w * $h * 5 + memory_get_usage() + 8388608 < $lim;
}
// Foto verkleinen (langste zijde maximaal 2000 px) en rechtzetten volgens de EXIF-stand; de EXIF-gegevens verdwijnen daarbij. Is er geen reden om te bewerken, of ontbreekt GD of EXIF, dan blijft het origineel ongemoeid.
/** @return array [nieuwTijdelijkPad|null, foutCode|null] — null als de foto ongewijzigd blijft */
function maandtarget_foto_verwerk($pad, $ext) {
    $info = @getimagesize($pad);
    if (!$info || empty($info[0]) || empty($info[1])) return [null, 'ongeldig'];
    $w = (int)$info[0];
    $h = (int)$info[1];
    if ($w * $h > MAANDTARGET_FOTO_MAX_PIXELS) return [null, 'pixels'];
    if ($ext === 'gif' || !function_exists('imagecreatefromstring') || !maandtarget_geheugen_ok($w, $h)) return [null, null];
    $stand = 1;
    if ($ext === 'jpg') {
        if (!function_exists('exif_read_data')) return [null, null];
        $ex = @exif_read_data($pad);
        if (is_array($ex) && isset($ex['Orientation'])) $stand = (int)$ex['Orientation'];
    }
    $schaal = min(1.0, MAANDTARGET_FOTO_MAX_PX / max($w, $h));
    $origineel = (int)filesize($pad);
    if ($schaal >= 1.0 && $stand <= 1 && $origineel < 600000) return [null, null];
    $im = @imagecreatefromstring((string)file_get_contents($pad));
    if (!$im) return [null, 'ongeldig'];
    if (!imageistruecolor($im) && function_exists('imagepalettetotruecolor')) imagepalettetotruecolor($im);
    $draai = static function ($beeld, $hoek) { $r = imagerotate($beeld, $hoek, 0); return $r ?: $beeld; };
    switch ($stand) {
        case 2: imageflip($im, IMG_FLIP_HORIZONTAL); break;
        case 3: $im = $draai($im, 180); break;
        case 4: imageflip($im, IMG_FLIP_VERTICAL); break;
        case 5: $im = $draai($im, 270); imageflip($im, IMG_FLIP_HORIZONTAL); break;
        case 6: $im = $draai($im, 270); break;
        case 7: $im = $draai($im, 90); imageflip($im, IMG_FLIP_HORIZONTAL); break;
        case 8: $im = $draai($im, 90); break;
    }
    if ($schaal < 1.0) {
        $klein = imagescale($im, max(1, (int)round(imagesx($im) * $schaal)), -1, IMG_BICUBIC);
        if ($klein) $im = $klein;
    }
    $tmp = maandtargets_bijlagen_dir() . '/tmp_' . bin2hex(random_bytes(6));
    if ($ext === 'png') {
        imagealphablending($im, false);
        imagesavealpha($im, true);
        $ok = imagepng($im, $tmp, 6);
    } elseif ($ext === 'webp') {
        $ok = function_exists('imagewebp') && imagewebp($im, $tmp, 85);
    } else {
        $ok = imagejpeg($im, $tmp, 85);
    }
    if (!$ok || !is_file($tmp)) { @unlink($tmp); return [null, null]; }
    if ($stand <= 1 && $schaal >= 1.0 && filesize($tmp) >= $origineel) { @unlink($tmp); return [null, null]; }
    return [$tmp, null];
}
/** @return array [bijlagen[], foutTekst|null] — bij een fout blijft er niets op schijf achter */
function maandtarget_bijlagen_opslaan($uploads, $aantalBestaand, $bytesBestaand) {
    $nieuw = [];
    $bytes = $bytesBestaand;
    $typen = leden_toegestane_typen();
    ensure_dir(maandtargets_bijlagen_dir());
    foreach ($uploads as $u) {
        if ($u['error'] === UPLOAD_ERR_NO_FILE) continue;
        $naam = leden_schone_bestandsnaam($u['name']);
        $stop = static function ($tekst) use (&$nieuw) { maandtarget_bijlagen_wis($nieuw); return [[], $tekst]; };
        if ($aantalBestaand + count($nieuw) >= MAANDTARGET_BIJLAGEN_MAX) return $stop(sprintf('Maximaal %d bijlagen per target.', MAANDTARGET_BIJLAGEN_MAX));
        if ($u['error'] === UPLOAD_ERR_INI_SIZE || $u['error'] === UPLOAD_ERR_FORM_SIZE || $u['size'] > maandtarget_bestand_max()) {
            return $stop(sprintf('"%s" is te groot (maximaal %s MB per bestand).', $naam, maandtarget_mb(maandtarget_bestand_max())));
        }
        if ($u['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($u['tmp_name'])) return $stop(sprintf('Uploaden van "%s" is mislukt.', $naam));
        $ext = strtolower(pathinfo($naam, PATHINFO_EXTENSION));
        if ($ext === 'jpeg') $ext = 'jpg';
        if (!isset($typen[$ext])) return $stop(sprintf('"%s" kan niet worden bijgevoegd: kies een document (PDF, Word, ODT, Excel, PowerPoint, tekst) of een foto (JPG, PNG, WebP, GIF).', $naam));
        if (!leden_inhoud_klopt($u['tmp_name'], $ext)) return $stop(sprintf('De inhoud van "%s" past niet bij het bestandstype.', $naam));
        $foto = in_array($ext, leden_afbeelding_extensies(), true);
        $bron = $u['tmp_name'];
        $tijdelijk = null;
        if ($foto) {
            [$verwerkt, $code] = maandtarget_foto_verwerk($bron, $ext);
            if ($code === 'ongeldig') return $stop(sprintf('"%s" is geen geldige foto.', $naam));
            if ($code === 'pixels') return $stop(sprintf('De foto "%s" heeft te veel pixels (maximaal 30 megapixel).', $naam));
            if ($verwerkt !== null) { $tijdelijk = $verwerkt; $bron = $verwerkt; }
        }
        $grootte = (int)filesize($bron);
        if ($bytes + $grootte > maandtarget_bijlagen_totaal_max()) {
            if ($tijdelijk !== null) @unlink($tijdelijk);
            return $stop(sprintf('De bijlagen zijn samen groter dan %s MB. Kies kleinere bestanden.', maandtarget_mb(maandtarget_bijlagen_totaal_max())));
        }
        $pad = veilige_token() . '.' . $ext;
        $doel = maandtargets_bijlagen_dir() . '/' . $pad;
        $ok = $tijdelijk !== null ? @rename($tijdelijk, $doel) : @move_uploaded_file($bron, $doel);
        if (!$ok) {
            if ($tijdelijk !== null) @unlink($tijdelijk);
            return $stop('Een bijlage kon niet worden opgeslagen (schrijfrechten op data/?).');
        }
        @chmod($doel, 0640);
        $nieuw[] = ['id' => bin2hex(random_bytes(4)), 'naam' => $naam, 'ext' => $ext, 'soort' => $foto ? 'foto' : 'document', 'grootte' => $grootte, 'pad' => $pad];
        $bytes += $grootte;
    }
    return [$nieuw, null];
}
function maandtarget_bijlage_zoek($t, $bid) {
    foreach ((array)($t['bijlagen'] ?? []) as $b) {
        if (is_array($b) && ($b['id'] ?? '') === $bid) return $b;
    }
    return null;
}
// Bestand naar de browser sturen: afbeeldingen mogen inline (miniatuur), al het andere wordt gedownload.
function maandtarget_bijlage_stream($b, $inline) {
    $pad = maandtarget_bijlage_pad($b);
    $typen = leden_toegestane_typen();
    $ext = (string)($b['ext'] ?? '');
    if (!maandtarget_pad_ok($b['pad'] ?? null) || !isset($typen[$ext]) || !is_file($pad)) { http_response_code(404); exit; }
    $inline = $inline && in_array($ext, leden_afbeelding_extensies(), true);
    $naam = leden_schone_bestandsnaam($b['naam'] ?? 'bestand');
    header('Content-Type: ' . $typen[$ext]);
    header('Content-Length: ' . filesize($pad));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment')
        . '; filename="' . preg_replace('/[^\x20-\x7E]/', '_', $naam) . '"; filename*=UTF-8\'\'' . rawurlencode($naam));
    readfile($pad);
    exit;
}

// ---- Logboek ----------------------------------------------------------------------------------------------------------
// Logboek: wie deed wat en wanneer. Gebruikers kunnen het niet wissen; boven de 500 regels vallen de oudste af. Het account-id van de dader wordt nooit getoond.
function maandtargets_log_voeg_toe($regel) {
    [$naam, $uid] = maandtarget_wie();
    $regel = ['id' => bin2hex(random_bytes(6)), 'tijd' => time() * 1000, 'door' => $naam, 'doorId' => $uid] + $regel;
    maandtargets_bestand_wijzig(maandtargets_log_pad(), static function (&$d) use ($regel) {
        array_unshift($d, $regel);
        $d = array_slice(array_values($d), 0, MAANDTARGET_LOG_MAX);
    });
}
function maandtargets_log_lijst($max = 300) {
    $uit = [];
    foreach (array_slice(read_json(maandtargets_log_pad(), []), 0, max(1, min(MAANDTARGET_LOG_MAX, (int)$max))) as $r) {
        if (!is_array($r)) continue;
        unset($r['doorId']);
        if (is_array($r['mail'] ?? null) && !maandtarget_mag_beheren()) unset($r['mail']['fout']);
        $r['rollenNamen'] = maandtarget_rollen_namen($r['rollen'] ?? []);
        $uit[] = $r;
    }
    return $uit;
}

// ---- Uitvoer ----------------------------------------------------------------------------------------------------------
// Gegevens voor de pagina: nooit het account-id van de maker, en foutdetails van de mailserver alleen voor de voorzitter.
function maandtarget_publiek($t) {
    $bijlagen = [];
    foreach ((array)($t['bijlagen'] ?? []) as $b) {
        if (is_array($b)) $bijlagen[] = ['id' => $b['id'] ?? '', 'naam' => $b['naam'] ?? '', 'ext' => $b['ext'] ?? '', 'soort' => $b['soort'] ?? 'document', 'grootte' => (int)($b['grootte'] ?? 0)];
    }
    $rollen = array_values((array)($t['rollen'] ?? []));
    $mail = is_array($t['mail'] ?? null) ? $t['mail'] : null;
    if ($mail && !maandtarget_mag_beheren()) unset($mail['fout']);
    $na = [];
    foreach (array_reverse(array_values(array_filter((array)($t['nagestuurd'] ?? []), 'is_array'))) as $n) {
        $item = [
            'tijd' => (int)($n['tijd'] ?? 0), 'door' => (string)($n['door'] ?? ''), 'aantal' => (int)($n['aantal'] ?? 0),
            'namen' => array_slice(array_values(array_filter((array)($n['namen'] ?? []), 'is_string')), 0, 5),
            'status' => (string)($n['status'] ?? ''), 'portaal' => (int)($n['portaal'] ?? 0),
            'mailOntvangers' => (int)($n['mailOntvangers'] ?? 0), 'gelukt' => (int)($n['gelukt'] ?? 0),
        ];
        if (!empty($n['fout']) && maandtarget_mag_beheren()) $item['fout'] = (string)$n['fout'];
        $na[] = $item;
        if (count($na) >= 10) break;
    }
    return [
        'id' => $t['id'], 'maand' => $t['maand'], 'titel' => $t['titel'],
        'rollen' => $rollen, 'rollenNamen' => maandtarget_rollen_namen($rollen),
        'berichtVoor' => (string)($t['berichtVoor'] ?? ''), 'opdracht' => (string)($t['opdracht'] ?? ''), 'berichtNa' => (string)($t['berichtNa'] ?? ''),
        'bijlagen' => $bijlagen,
        'door' => (string)($t['door'] ?? ''), 'gemaaktOp' => (int)($t['gemaaktOp'] ?? 0),
        'gewijzigdOp' => $t['gewijzigdOp'] ?? null, 'gewijzigdDoor' => $t['gewijzigdDoor'] ?? null,
        'voorJou' => count(array_intersect(current_user_roles(), $rollen)) > 0,
        'mail' => $mail, 'nagestuurd' => $na,
    ];
}
function maandtargets_publiek_lijst() {
    $lijst = array_map('maandtarget_publiek', maandtargets_alle());
    usort($lijst, static function ($a, $b) {
        return strcmp($b['maand'], $a['maand']) ?: ($a['gemaaktOp'] <=> $b['gemaaktOp']);
    });
    return $lijst;
}

// ---- Aanmaken, wijzigen, verwijderen ----------------------------------------------------------------------------------
// Aanmaken, wijzigen en verwijderen. Bijlagen worden eerst gecontroleerd en opgeslagen; mislukt er iets, dan blijft er niets achter.
function maandtarget_maak($in, $uploads, $versturen) {
    [$v, $fout] = maandtarget_valideer($in, null);
    if ($fout) return ['fout' => $fout, 'code' => 400];
    if (count(maandtargets_alle()) >= MAANDTARGET_MAX) return ['fout' => sprintf('Er zijn al %d maandelijkse targets. Verwijder eerst een oude.', MAANDTARGET_MAX), 'code' => 400];
    [$bijlagen, $fout] = maandtarget_bijlagen_opslaan($uploads, 0, 0);
    if ($fout) return ['fout' => $fout, 'code' => 400];
    [$naam, $uid] = maandtarget_wie();
    $rec = $v + ['id' => uuid(), 'bijlagen' => $bijlagen, 'door' => $naam, 'doorId' => $uid, 'gemaaktOp' => time() * 1000, 'gewijzigdOp' => null, 'gewijzigdDoor' => null, 'mail' => null];
    $ok = maandtargets_opslag_wijzig(static function (&$d) use ($rec) {
        if (count($d) >= MAANDTARGET_MAX) return false;
        $d[] = $rec;
        return true;
    });
    if ($ok !== true) {
        maandtarget_bijlagen_wis($bijlagen);
        return ['fout' => 'Opslaan mislukt (schrijfrechten op data/?).', 'code' => 500];
    }
    maandtargets_log_voeg_toe(['actie' => 'aangemaakt', 'targetId' => $rec['id'], 'maand' => $rec['maand'], 'titel' => $rec['titel'], 'rollen' => $rec['rollen'], 'bijlagenToegevoegd' => array_column($bijlagen, 'naam')]);
    $verzending = $versturen ? maandtarget_verstuur($rec['id'], 'nieuw') : null;
    return ['fout' => null, 'code' => 200, 'rec' => maandtarget_zoek($rec['id']), 'verzending' => $verzending];
}
function maandtarget_wijzig($id, $in, $uploads, $verwijderIds, $opnieuw) {
    $oud = maandtarget_zoek($id);
    if (!$oud) return ['fout' => 'Deze target bestaat niet (meer).', 'code' => 404];
    [$v, $fout] = maandtarget_valideer($in, $oud);
    if ($fout) return ['fout' => $fout, 'code' => 400];
    $weg = [];
    foreach ((array)$verwijderIds as $bid) {
        $b = is_string($bid) ? maandtarget_bijlage_zoek($oud, $bid) : null;
        if ($b) $weg[$b['id']] = $b;
    }
    $blijft = array_values(array_filter((array)$oud['bijlagen'], static function ($b) use ($weg) { return !isset($weg[$b['id'] ?? '']); }));
    [$nieuwBijlagen, $fout] = maandtarget_bijlagen_opslaan($uploads, count($blijft), maandtarget_bijlagen_bytes($blijft));
    if ($fout) return ['fout' => $fout, 'code' => 400];
    $wijzigingen = [];
    foreach ($v as $k => $waarde) {
        if (($oud[$k] ?? null) !== $waarde) $wijzigingen[] = $k;
    }
    if ($weg || $nieuwBijlagen) $wijzigingen[] = 'bijlagen';
    [$naam] = maandtarget_wie();
    if ($wijzigingen) {
        $ok = maandtargets_opslag_wijzig(static function (&$d) use ($id, $v, $blijft, $nieuwBijlagen, $naam) {
            foreach ($d as &$r) {
                if (is_array($r) && ($r['id'] ?? '') === $id) {
                    foreach ($v as $k => $waarde) $r[$k] = $waarde;
                    $r['bijlagen'] = array_merge($blijft, $nieuwBijlagen);
                    $r['gewijzigdOp'] = time() * 1000;
                    $r['gewijzigdDoor'] = $naam;
                    return true;
                }
            }
            return false;
        });
        if ($ok !== true) {
            maandtarget_bijlagen_wis($nieuwBijlagen);
            return ['fout' => 'Opslaan mislukt (schrijfrechten op data/?).', 'code' => 500];
        }
        maandtarget_bijlagen_wis(array_values($weg));
        $nu = maandtarget_zoek($id);
        maandtargets_log_voeg_toe([
            'actie' => 'gewijzigd', 'targetId' => $id, 'maand' => $nu['maand'], 'titel' => $nu['titel'], 'rollen' => $nu['rollen'], 'wijzigingen' => $wijzigingen,
            'bijlagenToegevoegd' => array_column($nieuwBijlagen, 'naam'), 'bijlagenVerwijderd' => array_column(array_values($weg), 'naam'),
        ]);
    }
    $verzending = $opnieuw ? maandtarget_verstuur($id, 'bijgewerkt') : null;
    return ['fout' => null, 'code' => 200, 'rec' => maandtarget_zoek($id), 'verzending' => $verzending, 'gewijzigd' => $wijzigingen];
}
function maandtarget_verwijder($id) {
    $oud = maandtarget_zoek($id);
    if (!$oud) return ['fout' => 'Deze target bestaat niet (meer).', 'code' => 404];
    $ok = maandtargets_opslag_wijzig(static function (&$d) use ($id) {
        foreach ($d as $i => $r) {
            if (is_array($r) && ($r['id'] ?? '') === $id) { unset($d[$i]); $d = array_values($d); return true; }
        }
        return false;
    });
    if ($ok !== true) return ['fout' => 'Opslaan mislukt (schrijfrechten op data/?).', 'code' => 500];
    maandtarget_bijlagen_wis($oud['bijlagen'] ?? []);
    maandtargets_log_voeg_toe(['actie' => 'verwijderd', 'targetId' => $id, 'maand' => $oud['maand'], 'titel' => $oud['titel'], 'rollen' => $oud['rollen'], 'bijlagenVerwijderd' => array_column((array)($oud['bijlagen'] ?? []), 'naam')]);
    return ['fout' => null, 'code' => 200];
}

// ---- Versturen: bericht in het portaal en e-mail ----------------------------------------------------------------------
// Versturen: een bericht in het portaal voor iedereen met de gekozen rollen, plus een e-mail. Het resultaat wordt bij de target bewaard en gelogd.
function maandtarget_url() { return rtrim(APP_URL, '/') . '/locaties.php?tab=targets'; }
function maandtarget_onderwerp($t, $soort) {
    $f = ['nieuw' => 'Nieuwe maandelijkse target: %s', 'bijgewerkt' => 'Bijgewerkt: %s', 'herinnering' => 'Herinnering: %s', 'nagestuurd' => 'Maandelijkse target: %s'];
    return sprintf($f[$soort] ?? $f['herinnering'], $t['titel']);
}
function maandtarget_intro($t, $soort) {
    $f = ['nieuw' => 'Er is een nieuwe maandelijkse target geplaatst voor %s.', 'bijgewerkt' => 'De maandelijkse target voor %s is bijgewerkt. Dit is de nieuwe versie.', 'herinnering' => 'Een herinnering aan de maandelijkse target voor %s.', 'nagestuurd' => 'De voorzitter stuurt je de maandelijkse target voor %s.'];
    return sprintf($f[$soort] ?? $f['herinnering'], maandtarget_maand_label($t['maand']));
}
function maandtarget_bijlagen_tekst($t) {
    $r = [];
    foreach ((array)($t['bijlagen'] ?? []) as $b) $r[] = ($b['naam'] ?? '') . ' (' . maandtarget_grootte_tekst((int)($b['grootte'] ?? 0)) . ')';
    return $r;
}
function maandtarget_portaaltekst($t, $soort) {
    $r = [maandtarget_intro($t, $soort), ''];
    if (($t['berichtVoor'] ?? '') !== '') { $r[] = $t['berichtVoor']; $r[] = ''; }
    $r[] = $t['opdracht'];
    if (($t['berichtNa'] ?? '') !== '') { $r[] = ''; $r[] = $t['berichtNa']; }
    $b = maandtarget_bijlagen_tekst($t);
    if ($b) { $r[] = ''; $r[] = sprintf('Bijlagen: %s', implode(', ', $b)); }
    $tekst = implode("\n", $r);
    return mb_strlen($tekst) > 1500 ? mb_substr($tekst, 0, 1499) . '…' : $tekst;
}
function maandtarget_mailtekst($t, $soort) {
    [$naam] = maandtarget_wie();
    if ($naam === '') $naam = (string)($t['door'] ?? '');
    $r = ['Beste collega,', '', maandtarget_intro($t, $soort), sprintf('Deze target is bedoeld voor: %s', implode(', ', maandtarget_rollen_namen($t['rollen']))), '', $t['titel'] . ' (' . maandtarget_maand_label($t['maand']) . ')'];
    if (($t['berichtVoor'] ?? '') !== '') { $r[] = ''; $r[] = $t['berichtVoor']; }
    $r[] = '';
    $r[] = 'Opdracht:';
    $r[] = $t['opdracht'];
    if (($t['berichtNa'] ?? '') !== '') { $r[] = ''; $r[] = $t['berichtNa']; }
    $b = maandtarget_bijlagen_tekst($t);
    if ($b) {
        $r[] = '';
        $r[] = 'In de bijlage van deze e-mail:';
        foreach ($b as $regel) $r[] = '- ' . $regel;
    }
    array_push($r, '', sprintf('Bekijk de target in het portaal: %s', maandtarget_url()), '', 'Met vriendelijke groet,', sprintf('%s, namens %s', $naam, DISTRICT_NAME), '', $soort === 'nagestuurd' ? 'Je ontvangt deze e-mail omdat de voorzitter je deze target heeft nagestuurd.' : 'Je ontvangt deze e-mail omdat je een van de rollen hebt waarvoor deze target is bedoeld.');
    return implode("\n", $r);
}
// Opbouw van het e-mailbericht: tekst als quoted-printable, bijlagen als base64 in een multipart-bericht.
function maandtarget_mime_naam($n) {
    $n = trim(str_replace(["\r", "\n"], ' ', (string)$n));
    if (preg_match('/^[\x20-\x7E]*$/', $n)) return '"' . addcslashes($n, '"\\') . '"';
    return mb_encode_mimeheader($n, 'UTF-8', 'B', "\r\n", 6);
}
function maandtarget_mime_param($sleutel, $waarde) {
    // Lange namen met veel bijzondere tekens inkorten, zodat de kopregel onder de 998 tekens blijft (de extensie blijft staan); in het portaal blijft de naam heel.
    if (strlen(rawurlencode($waarde)) > 500) {
        $ext = (string)pathinfo($waarde, PATHINFO_EXTENSION);
        $ext = $ext === '' ? '' : '.' . $ext;
        $basis = mb_substr($waarde, 0, max(0, mb_strlen($waarde) - mb_strlen($ext)));
        while ($basis !== '' && strlen(rawurlencode($basis . $ext)) > 500) $basis = mb_substr($basis, 0, -1);
        $waarde = ($basis === '' ? 'bestand' : $basis) . $ext;
    }
    $ascii = preg_replace('/[^\x20-\x7E]/u', '_', $waarde);
    if ($ascii === null) $ascii = preg_replace('/[^\x20-\x7E]/', '_', $waarde);
    $ascii = str_replace(['"', '\\'], '', $ascii);
    if ($ascii === $waarde) return $sleutel . '="' . $ascii . '"';
    return $sleutel . '="' . $ascii . '"; ' . $sleutel . "*=UTF-8''" . rawurlencode($waarde);
}
/** @param array $bijlagen lijst van ['naam' =>, 'type' =>, 'pad' =>] */
function maandtarget_mail_bericht($onderwerp, $tekst, $bijlagen) {
    $van = SMTP_FROM;
    $domein = parse_url(APP_URL, PHP_URL_HOST) ?: 'localhost';
    $tekstdeel = quoted_printable_encode(str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", $tekst)));
    $tekstdeel = str_replace("\r\n.", "\r\n..", (strncmp($tekstdeel, '.', 1) === 0 ? '.' : '') . $tekstdeel);
    $kop = [
        'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
        'From: ' . maandtarget_mime_naam(DISTRICT_NAME) . ' <' . $van . '>',
        'To: <' . $van . '>',
        'Subject: ' . mb_encode_mimeheader(str_replace(["\r", "\n"], ' ', $onderwerp), 'UTF-8', 'B', "\r\n", 9),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domein . '>',
        'MIME-Version: 1.0',
    ];
    if (!$bijlagen) {
        $kop[] = 'Content-Type: text/plain; charset=UTF-8';
        $kop[] = 'Content-Transfer-Encoding: quoted-printable';
        return implode("\r\n", $kop) . "\r\n\r\n" . $tekstdeel . "\r\n";
    }
    $grens = '=_mt_' . bin2hex(random_bytes(12));
    $kop[] = 'Content-Type: multipart/mixed; boundary="' . $grens . '"';
    $uit = implode("\r\n", $kop) . "\r\n\r\nThis is a multi-part message in MIME format.\r\n\r\n"
        . '--' . $grens . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . $tekstdeel . "\r\n";
    foreach ($bijlagen as $b) {
        $inhoud = @file_get_contents($b['pad']);
        if ($inhoud === false) return null;
        $uit .= '--' . $grens . "\r\n"
            . 'Content-Type: ' . $b['type'] . '; ' . maandtarget_mime_param('name', $b['naam']) . "\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . 'Content-Disposition: attachment; ' . maandtarget_mime_param('filename', $b['naam']) . "\r\n\r\n"
            . chunk_split(base64_encode($inhoud), 76, "\r\n");
    }
    return $uit . '--' . $grens . "--\r\n";
}
// Een SMTP-sessie voor alle ontvangers (BCC-stijl, 50 per bericht): geen verbinding per persoon, dus snel genoeg voor de uitvoertijd van gratis hosting. Gebruikt dezelfde SMTP-instellingen als de rest van het portaal.
/** @return array [gelukt, mislukt, foutCode|null] */
function maandtarget_mail_bulk($adressen, $onderwerp, $tekst, $bijlagen) {
    $adressen = array_values(array_unique(array_filter((array)$adressen, static function ($a) {
        return is_string($a) && filter_var($a, FILTER_VALIDATE_EMAIL) && !preg_match('/[\r\n<>,;"]/', $a);
    })));
    $totaal = count($adressen);
    if ($totaal === 0) return [0, 0, null];
    if (!defined('SMTP_HOST') || SMTP_HOST === '') return [0, $totaal, 'niet_ingesteld'];
    $bericht = maandtarget_mail_bericht($onderwerp, $tekst, $bijlagen);
    if ($bericht === null) return [0, $totaal, 'bijlage'];
    $poort = (int)SMTP_PORT;
    $smtp = @stream_socket_client(($poort === 465 ? 'ssl://' : '') . SMTP_HOST . ':' . $poort, $errno, $errstr, 10);
    if (!$smtp) return [0, $totaal, 'connect'];
    stream_set_timeout($smtp, 30);
    $lees = static function () use ($smtp) {
        $tekst = '';
        while (($r = fgets($smtp, 1024)) !== false) {
            $tekst .= $r;
            if (strlen($r) < 4 || $r[3] !== '-') break;
        }
        return [(int)substr($tekst, 0, 3), $tekst];
    };
    $stuur = static function ($regel) use ($smtp, $lees) {
        fwrite($smtp, $regel . "\r\n");
        return $lees();
    };
    $klaar = static function ($fout, $gelukt = 0, $mislukt = null) use ($smtp, $totaal) {
        @fwrite($smtp, "QUIT\r\n");
        @fclose($smtp);
        return [$gelukt, $mislukt ?? $totaal - $gelukt, $fout];
    };
    $domein = parse_url(APP_URL, PHP_URL_HOST) ?: 'localhost';
    [$code] = $lees();
    if ($code !== 220) return $klaar('connect');
    [$code] = $stuur('EHLO ' . $domein);
    if ($code !== 250) return $klaar('connect');
    if ($poort !== 465) {
        [$code] = $stuur('STARTTLS');
        if ($code !== 220 || !@stream_socket_enable_crypto($smtp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return $klaar('tls');
        [$code] = $stuur('EHLO ' . $domein);
        if ($code !== 250) return $klaar('tls');
    }
    [$code] = $stuur('AUTH LOGIN');
    if ($code !== 334) return $klaar('auth');
    [$code] = $stuur(base64_encode(SMTP_USER));
    if ($code !== 334) return $klaar('auth');
    [$code] = $stuur(base64_encode(SMTP_PASS));
    if ($code !== 235) return $klaar('auth');
    $gelukt = 0;
    $fout = null;
    $uit = $bericht . ".\r\n";
    foreach (array_chunk($adressen, MAANDTARGET_MAIL_PER_BERICHT) as $groep) {
        [$code] = $stuur('MAIL FROM:<' . SMTP_FROM . '>');
        if ($code !== 250) { $fout = 'afgewezen'; break; }
        $aangenomen = 0;
        foreach ($groep as $a) {
            [$code] = $stuur('RCPT TO:<' . $a . '>');
            if ($code === 250 || $code === 251) $aangenomen++;
        }
        if ($aangenomen === 0) { $stuur('RSET'); $fout = 'afgewezen'; continue; }
        [$code] = $stuur('DATA');
        if ($code !== 354) { $stuur('RSET'); $fout = 'afgewezen'; continue; }
        for ($o = 0, $n = strlen($uit); $o < $n;) {
            $w = fwrite($smtp, substr($uit, $o, 65536));
            if ($w === false || $w === 0) return $klaar('afgewezen', $gelukt);
            $o += $w;
        }
        [$code] = $lees();
        if ($code === 250) $gelukt += $aangenomen; else $fout = 'afgewezen';
        if ($aangenomen < count($groep)) $fout = $fout ?? 'afgewezen';
    }
    $res = $klaar($fout, $gelukt);
    if ($gelukt === $totaal) $res[2] = null;
    return $res;
}
/** Kern: bericht in het portaal en e-mail met de bijlagen naar een lijst ontvangers (zonder iets op te slaan). */
function maandtarget_verzend($t, $ontvangers, $soort) {
    $adressen = array_values(array_filter(array_column($ontvangers, 'email'), 'strlen'));
    $res = ['soort' => $soort, 'tijd' => time() * 1000, 'ontvangers' => count($ontvangers), 'portaal' => 0, 'mailOntvangers' => count($adressen), 'gelukt' => 0, 'mislukt' => 0, 'status' => 'geen_ontvangers', 'fout' => null];
    if ($ontvangers) {
        notify_zonder_mail(array_column($ontvangers, 'id'), maandtarget_onderwerp($t, $soort), maandtarget_portaaltekst($t, $soort), 'locaties.php?tab=targets');
        $res['portaal'] = count($ontvangers);
        if (!defined('SMTP_HOST') || SMTP_HOST === '') {
            $res['status'] = 'niet_ingesteld';
        } elseif ($adressen) {
            $typen = leden_toegestane_typen();
            $bijlagen = [];
            foreach ((array)($t['bijlagen'] ?? []) as $b) {
                if (is_array($b) && maandtarget_pad_ok($b['pad'] ?? null) && is_file(maandtarget_bijlage_pad($b))) {
                    $bijlagen[] = ['naam' => (string)$b['naam'], 'type' => $typen[$b['ext']] ?? 'application/octet-stream', 'pad' => maandtarget_bijlage_pad($b)];
                }
            }
            [$ok, $mis, $fout] = maandtarget_mail_bulk($adressen, maandtarget_onderwerp($t, $soort), maandtarget_mailtekst($t, $soort), $bijlagen);
            $res['gelukt'] = $ok;
            $res['mislukt'] = $mis;
            $res['fout'] = $fout;
            $res['status'] = $ok > 0 && $mis === 0 ? 'verstuurd' : ($ok > 0 ? 'gedeeltelijk' : 'mislukt');
        }
    }
    return $res;
}
/** @return array|null verzendresultaat (ook bewaard bij de target) */
function maandtarget_verstuur($id, $soort) {
    if (!in_array($soort, MAANDTARGET_SOORTEN, true)) $soort = 'herinnering';
    $t = maandtarget_zoek($id);
    if (!$t) return null;
    $ontvangers = maandtarget_ontvangers($t['rollen']);
    $res = maandtarget_verzend($t, $ontvangers, $soort);
    $ids = array_column($ontvangers, 'id');
    maandtargets_opslag_wijzig(static function (&$d) use ($id, $res, $ids) {
        foreach ($d as &$r) {
            if (is_array($r) && ($r['id'] ?? '') === $id) {
                $r['mail'] = $res;
                $r['ontvangen'] = array_values(array_unique(array_merge(array_filter((array)($r['ontvangen'] ?? []), 'is_string'), $ids)));
            }
        }
    });
    maandtargets_log_voeg_toe(['actie' => 'verstuurd', 'targetId' => $id, 'maand' => $t['maand'], 'titel' => $t['titel'], 'rollen' => $t['rollen'], 'mail' => $res]);
    return $res;
}

// ---- Nasturen aan losse personen --------------------------------------------------------------------------------------
// Nasturen aan losse personen, bijvoorbeeld een nieuw lid dat na de eerste verzending kwam. De eerdere verzending blijft staan; het nasturen wordt apart bewaard en gelogd.
/** Alle leden met per persoon: ontvangen (kreeg de target al), nieuw (heeft een rol van de target maar kreeg hem nog niet) of leeg. */
function maandtarget_personen_lijst($t) {
    $rollen = (array)($t['rollen'] ?? []);
    $gevolgd = is_array($t['ontvangen'] ?? null);
    $kreeg = $gevolgd ? array_flip(array_filter($t['ontvangen'], 'is_string')) : [];
    foreach ((array)($t['nagestuurd'] ?? []) as $n) {
        foreach (is_array($n) ? (array)($n['personen'] ?? []) : [] as $pid) {
            if (is_string($pid)) $kreeg[$pid] = true;
        }
    }
    $mailTijd = is_array($t['mail'] ?? null) ? (int)($t['mail']['tijd'] ?? 0) : 0;
    $uit = [];
    foreach (maandtarget_personen() as $p) {
        $heeftRol = count(array_intersect($p['rollen'], $rollen)) > 0;
        $status = '';
        if (isset($kreeg[$p['id']])) $status = 'ontvangen';
        elseif ($mailTijd > 0 && $heeftRol && ($gevolgd || $p['aangemaakt'] > $mailTijd)) $status = 'nieuw';
        $uit[] = ['id' => $p['id'], 'naam' => $p['naam'], 'rollenNamen' => maandtarget_rollen_namen($p['rollen']), 'metMail' => $p['email'] !== '', 'status' => $status];
    }
    usort($uit, static function ($a, $b) {
        return ((int)($b['status'] === 'nieuw') <=> (int)($a['status'] === 'nieuw')) ?: strcmp(mb_strtolower($a['naam']), mb_strtolower($b['naam']));
    });
    return $uit;
}
/** @return array|null verzendresultaat met namen; null als de target of alle gekozen personen niet bestaan */
function maandtarget_verstuur_naar($id, $persoonIds) {
    $t = maandtarget_zoek($id);
    if (!$t) return null;
    $gekozen = array_flip(array_filter((array)$persoonIds, 'is_string'));
    $ontvangers = [];
    foreach (maandtarget_personen() as $p) {
        if (isset($gekozen[$p['id']])) $ontvangers[] = $p;
    }
    if (!$ontvangers) return null;
    $res = maandtarget_verzend($t, $ontvangers, 'nagestuurd');
    [$naam] = maandtarget_wie();
    $namen = array_slice(array_column($ontvangers, 'naam'), 0, 100);
    $item = [
        'tijd' => $res['tijd'], 'door' => $naam, 'personen' => array_column($ontvangers, 'id'), 'namen' => $namen, 'aantal' => count($ontvangers),
        'portaal' => $res['portaal'], 'mailOntvangers' => $res['mailOntvangers'], 'gelukt' => $res['gelukt'], 'mislukt' => $res['mislukt'],
        'status' => $res['status'], 'fout' => $res['fout'],
    ];
    maandtargets_opslag_wijzig(static function (&$d) use ($id, $item) {
        foreach ($d as &$r) {
            if (is_array($r) && ($r['id'] ?? '') === $id) {
                $lijst = array_values(array_filter((array)($r['nagestuurd'] ?? []), 'is_array'));
                $lijst[] = $item;
                $r['nagestuurd'] = array_slice($lijst, -MAANDTARGET_NAGESTUURD_MAX);
            }
        }
    });
    maandtargets_log_voeg_toe(['actie' => 'nagestuurd', 'targetId' => $id, 'maand' => $t['maand'], 'titel' => $t['titel'], 'personenNamen' => $namen, 'personenAantal' => count($ontvangers), 'mail' => $res]);
    unset($item['personen']);
    $item['namen'] = array_slice($item['namen'], 0, 5);
    return $item;
}

// ---- Agenda -----------------------------------------------------------------------------------------------------------
// Een alleen-lezen agendapunt voor de hele maand per target (datum tot en met datumTot).
function maandtargets_agenda_items() {
    if (!module_aan('targets')) return []; // Staat Targets uit, dan komen er geen targets in de agenda en de agenda-link.
    $uit = [];
    foreach (maandtargets_alle() as $t) {
        if (!maandtarget_maand_geldig($t['maand'] ?? '', false)) continue;
        $delen = array_values(array_filter([(string)($t['berichtVoor'] ?? ''), (string)($t['opdracht'] ?? ''), (string)($t['berichtNa'] ?? '')], 'strlen'));
        $uit[] = [
            'id' => 'maandtarget-' . $t['id'], 'titel' => '🎯 ' . $t['titel'], 'type' => 'maandtarget',
            'datum' => $t['maand'] . '-01', 'datumTot' => maandtarget_laatste_dag($t['maand']), 'tijd' => '', 'locatie' => '',
            'omschrijving' => sprintf('Voor: %s', implode(', ', maandtarget_rollen_namen($t['rollen']))),
            'tekst' => implode("\n\n", $delen), 'bijlagenAantal' => count((array)($t['bijlagen'] ?? [])),
            'voorlichtingId' => null, 'betrokkenen' => [], 'alleenLezen' => true, 'maandtargetId' => $t['id'],
            'createdBy' => (string)($t['door'] ?? ''), 'createdAt' => (int)($t['gemaaktOp'] ?? 0),
        ];
    }
    return $uit;
}
