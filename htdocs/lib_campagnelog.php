<?php
// Log of online campaigns: every action on emails, social posts and campaigns is added as one JSON line to data/campagnelog/<year>.jsonl (append only, never edited).
const CAMPAGNELOG_ROLLEN = ['admin', 'chair', 'social_media_coordinator'];
function campagnelog_mag() { return heeft_rol(CAMPAGNELOG_ROLLEN); }
function campagnelog_dir() { return DATA_DIR . '/campagnelog'; }
function campagnelog_pad($jaar) { return campagnelog_dir() . '/' . (int)$jaar . '.jsonl'; }

function campagnelog_jaren() {
    $j = [];
    foreach (glob(campagnelog_dir() . '/*.jsonl') ?: [] as $f) if (preg_match('/(\d{4})\.jsonl$/', $f, $m)) $j[] = (int)$m[1];
    rsort($j);
    return $j;
}

function campagnelog_alle($jaar) {
    $pad = campagnelog_pad($jaar);
    if (!is_file($pad)) return [];
    $uit = [];
    foreach (file($pad, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $regel) {
        $r = json_decode($regel, true);
        if (is_array($r) && isset($r['id'], $r['t'])) $uit[] = $r;
    }
    return $uit;
}

function campagnelog_staart($pad, $bytes) {
    $f = @fopen($pad, 'rb');
    if (!$f) return [];
    $start = max(0, (int)filesize($pad) - $bytes);
    fseek($f, $start);
    $tekst = (string)stream_get_contents($f);
    fclose($f);
    $regels = explode("\n", $tekst);
    if ($start > 0) array_shift($regels);
    $uit = [];
    foreach ($regels as $regel) { $r = json_decode($regel, true); if (is_array($r)) $uit[] = $r; }
    return $uit;
}

/** Eén regel aan het logboek toevoegen. Geeft het id van de regel terug, of '' als er niets is geschreven. */
function campagne_log($bron, $actie, $d = [], $samenvoegen = 0) {
    // Logging must never make an action fail.
    try {
        $dir = campagnelog_dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return '';
        $pad = campagnelog_pad(date('Y'));
        $slug = function_exists('current_user_slug') ? (string)current_user_slug() : '';
        $schoon = function ($v) { return preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$v); };
        $iid = $schoon($d['itemId'] ?? '');
        if ($samenvoegen > 0 && $iid !== '' && is_file($pad)) {   // Merging: an equal entry (same user, action and item) within the given number of seconds is skipped, as with repeated saving.
            $grens = (time() - $samenvoegen) * 1000;
            foreach (array_reverse(campagnelog_staart($pad, 24576)) as $r) {
                if (($r['t'] ?? 0) < $grens) break;
                if (($r['actie'] ?? '') === $actie && ($r['itemId'] ?? '') === $iid && ($r['doorSlug'] ?? '') === $slug) return '';
            }
        }
        $rij = [
            'id' => bin2hex(random_bytes(6)), 't' => (int)round(microtime(true) * 1000),
            'door' => mb_substr((string)($_SESSION['user_name'] ?? $slug), 0, 80), 'doorSlug' => $slug,
            'bron' => (string)$bron, 'actie' => (string)$actie,
            'campagneId' => $schoon($d['campagneId'] ?? ''), 'itemId' => $iid,
            'naam' => mb_substr(trim((string)($d['naam'] ?? '')), 0, 160), 'tekst' => mb_substr(trim((string)($d['tekst'] ?? '')), 0, 600),
        ];
        if (!empty($d['extra']) && is_array($d['extra'])) $rij['extra'] = array_filter($d['extra'], 'is_scalar');
        $ok = @file_put_contents($pad, json_encode($rij, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
        return $ok === false ? '' : $rij['id'];
    } catch (Throwable $e) {
        return '';
    }
}

/** Nieuwste regels eerst, met filters (campagneId, '-' = zonder campagne, bron, q, van, tot). Geeft [regels, meerBeschikbaar]. */
function campagnelog_lees($f, $offset = 0, $limit = 50) {
    $q = mb_strtolower(trim((string)($f['q'] ?? '')));
    $cid = (string)($f['campagneId'] ?? '');
    $bron = (string)($f['bron'] ?? '');
    $van = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($f['van'] ?? '')) ? strtotime($f['van'] . ' 00:00:00') * 1000 : 0;
    $tot = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($f['tot'] ?? '')) ? (strtotime($f['tot'] . ' 23:59:59') + 1) * 1000 : PHP_INT_MAX;
    $verborgen = []; $uit = []; $over = max(0, (int)$offset);
    foreach (campagnelog_jaren() as $jaar) {
        $regels = campagnelog_alle($jaar);
        for ($i = count($regels) - 1; $i >= 0; $i--) {
            $r = $regels[$i];
            if (isset($verborgen[$r['id']])) continue;
            if (($r['actie'] ?? '') === 'verwijderd' && ($r['bron'] ?? '') === 'handmatig') $verborgen[(string)($r['extra']['id'] ?? '')] = true;   // A deleted manual activity stays visible as a "deleted" entry; the original entry is then hidden.
            if ($bron !== '' && ($r['bron'] ?? '') !== $bron) continue;
            $rc = (string)($r['campagneId'] ?? '');
            if ($cid === '-') { if ($rc !== '') continue; }
            elseif ($cid !== '' && $rc !== $cid) continue;
            if ($r['t'] < $van || $r['t'] >= $tot) continue;
            if ($q !== '' && mb_strpos(mb_strtolower(($r['naam'] ?? '') . ' ' . ($r['tekst'] ?? '') . ' ' . ($r['door'] ?? '')), $q) === false) continue;
            if ($over > 0) { $over--; continue; }
            if (count($uit) >= $limit) return [$uit, true];
            $uit[] = $r;
        }
    }
    return [$uit, false];
}

/** Aantal regels en laatste tijdstip per campagne ('' = zonder campagne), plus het aantal regels van de laatste 30 dagen. */
function campagnelog_samenvatting() {
    $per = []; $dertig = 0; $grens = (time() - 30 * 86400) * 1000; $verborgen = []; $alle = []; $verwijderd = [];
    foreach (campagnelog_jaren() as $jaar) foreach (campagnelog_alle($jaar) as $r) {
        if (($r['actie'] ?? '') === 'verwijderd' && ($r['bron'] ?? '') === 'handmatig') $verborgen[(string)($r['extra']['id'] ?? '')] = true;
        if (($r['actie'] ?? '') === 'campagne_verwijderd' && ($r['campagneId'] ?? '') !== '') $verwijderd[(string)$r['campagneId']] = (string)($r['naam'] ?? '');   // A deleted campaign stays recognisable in the statistics by its name (taken from the log entry).
        $alle[] = $r;
    }
    foreach ($alle as $r) {
        if (isset($verborgen[$r['id']])) continue;
        $c = (string)($r['campagneId'] ?? '');
        $per[$c]['n'] = ($per[$c]['n'] ?? 0) + 1;
        $per[$c]['laatste'] = max($per[$c]['laatste'] ?? 0, (int)$r['t']);
        if ($r['t'] >= $grens) $dertig++;
    }
    return ['per' => $per, 'dertig' => $dertig, 'verwijderd' => $verwijderd];
}

/**
 * Haalt de koppeling van mails en social posts met een campagne los (voor het verwijderen van die campagne).
 * De mails en posts zelf blijven bestaan. Geeft het aantal losgemaakte items terug.
 */
function campagne_ontkoppelen($id) {   // The emails and social posts themselves stay; only their link to the campaign is removed.
    $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$id);
    $n = ['mails' => 0, 'posts' => 0];
    if ($id === '') return $n;
    foreach (['mails' => DATA_DIR . '/mailcampagnes', 'posts' => DATA_DIR . '/socialposts'] as $soort => $dir) {
        foreach (glob($dir . '/*.json') ?: [] as $f) {
            $x = read_json($f, null);
            if (!is_array($x) || ($x['campagneId'] ?? null) !== $id) continue;
            $x['campagneId'] = null;
            if (write_json($f, $x) !== false) $n[$soort]++;
        }
    }
    return $n;
}

function campagne_online_alle() {
    $uit = [];
    foreach (glob(DATA_DIR . '/campagnes/*.json') ?: [] as $f) {
        $c = read_json($f, null);
        if (is_array($c) && ($c['type'] ?? '') === 'online' && !empty($c['id'])) $uit[$c['id']] = $c;
    }
    return $uit;
}

/**
 * Permanent IT only: remove one entry from the log for good (no trace) or clear the whole log (one entry stays behind to record that). Done under a file lock so an entry added at the same time is not lost.
 * Verwijdert de regels met een id uit $weg (id => true) uit het bestand van één jaar. Geeft het aantal verwijderde regels terug.
 */
function campagnelog_wis_ids($jaar, $weg) {
    $fh = @fopen(campagnelog_pad($jaar), 'c+');
    if (!$fh) return 0;
    $n = 0;
    if (flock($fh, LOCK_EX)) {
        $houd = [];
        foreach (explode("\n", (string)stream_get_contents($fh)) as $regel) {
            if (trim($regel) === '') continue;
            $r = json_decode($regel, true);
            if (is_array($r) && isset($r['id']) && isset($weg[(string)$r['id']])) { $n++; continue; }
            $houd[] = $regel;
        }
        if ($n > 0) { ftruncate($fh, 0); rewind($fh); fwrite($fh, $houd ? implode("\n", $houd) . "\n" : ''); fflush($fh); }
        flock($fh, LOCK_UN);
    }
    fclose($fh);
    return $n;
}

/** Eén regel definitief wissen. Een handmatige activiteit gaat samen met zijn 'verwijderd'-regel (en andersom). Geeft het aantal gewiste regels terug (0 = niet gevonden). */
function campagnelog_regel_wissen($id) {
    $id = preg_replace('/[^a-f0-9]/', '', (string)$id);
    if ($id === '') return 0;
    $alle = []; $doel = null;
    foreach (campagnelog_jaren() as $jaar) foreach (campagnelog_alle($jaar) as $r) { $alle[] = $r; if (($r['id'] ?? '') === $id) $doel = $r; }
    if (!$doel) return 0;
    $grafsteen = function ($r) { return ($r['actie'] ?? '') === 'verwijderd' && ($r['bron'] ?? '') === 'handmatig'; };
    $weg = [$id => true];
    if ($grafsteen($doel) && !empty($doel['extra']['id'])) $weg[(string)$doel['extra']['id']] = true;
    foreach ($alle as $r) if ($grafsteen($r) && (string)($r['extra']['id'] ?? '') === $id) $weg[(string)$r['id']] = true;
    $n = 0;
    foreach (campagnelog_jaren() as $jaar) $n += campagnelog_wis_ids($jaar, $weg);
    return $n;
}

/** Het hele logboek leegmaken. Er blijft één regel achter die vastlegt wie het wanneer deed. Geeft het aantal gewiste (zichtbare) regels terug. */
function campagnelog_leegmaken() {
    $zichtbaar = count(campagnelog_lees([], 0, 1000000)[0]);
    foreach (campagnelog_jaren() as $jaar) {
        $fh = @fopen(campagnelog_pad($jaar), 'c+');
        if (!$fh) continue;
        if (flock($fh, LOCK_EX)) { ftruncate($fh, 0); fflush($fh); flock($fh, LOCK_UN); }
        fclose($fh);
    }
    campagne_log('campagne', 'log_geleegd', ['tekst' => sprintf('%d entries erased', $zichtbaar), 'extra' => ['gewist' => $zichtbaar]]);
    return $zichtbaar;
}
