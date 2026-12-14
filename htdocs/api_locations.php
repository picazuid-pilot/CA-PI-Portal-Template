<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
// Parts that can be switched off (IT Settings): the actions of a part that is off do not work.
module_bewaak_acties(['bulk_import' => 'bulk', 'campaign_*' => 'campagnes', 'target_*' => 'targets', 'idee_*' => 'ideeen', 'materiaal_*' => 'campagnes|targets|ideeen']);
header('Content-Type: application/json; charset=utf-8');
require_login();
require_once __DIR__ . '/lib_opslag.php';
require_once __DIR__ . '/lib_campagnelog.php';

$action = $_GET['action'] ?? '';

// ---- Bulk import: converting values from CSV, Excel or OpenDocument -------------------------
// Capitals and spaces at the edges do not matter; a "non-breaking space" saved by Excel/Word counts as a space too.
function bulk_trim($v) {
    $s = preg_replace('/^[\s\p{Z}\x{FEFF}\x{200B}]+|[\s\p{Z}\x{FEFF}\x{200B}]+$/u', '', (string)$v);
    return $s ?? trim((string)$v);
}

// yes/no cells: "yes", "no", "ja", "nee", "true", "false", "waar", "onwaar", "1", "0", "x" (ticked) …
// Returns true/false, or null when the value cannot be recognised (we then count it as no, with a warning).
function bulk_bool($v) {
    if (is_bool($v)) return $v;
    if ($v === null) return false;
    if (is_int($v) || is_float($v)) return $v == 1 ? true : ($v == 0 ? false : null);
    if (!is_string($v)) return null;
    $t = strtolower(bulk_trim($v));
    if ($t === '') return false;
    if (in_array($t, ['yes', 'y', 'ja', 'j', 'true', 'waar', 'x', 'on', '1'], true)) return true;
    if (in_array($t, ['no', 'n', 'nee', 'false', 'onwaar', 'off', '0'], true)) return false;
    if (is_numeric($t)) return (float)$t == 1.0 ? true : ((float)$t == 0.0 ? false : null);
    return null;
}

// Number with a dot or a comma as decimal separator (51,9225 or 51.9225); null when there is no number.
function bulk_getal($v) {
    if (is_int($v) || is_float($v)) return (float)$v;
    $t = str_replace(',', '.', bulk_trim($v));
    return ($t !== '' && is_numeric($t)) ? (float)$t : null;
}

// Date as YYYY-MM-DD. Accepted: YYYY-MM-DD (also followed by a time) and day/month/year with - . or / between;
// the order of day and month follows the portal's date format setting (dmy or mdy). null = not a valid date.
function bulk_datum($v, $volgorde = 'dmy') {
    $t = bulk_trim($v);
    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:[T ].*)?$/', $t, $m)) { $j = (int)$m[1]; $mnd = (int)$m[2]; $d = (int)$m[3]; }
    elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})(?:[T ].*)?$/', $t, $m)) {
        $j = (int)$m[3];
        if ($volgorde === 'mdy') { $mnd = (int)$m[1]; $d = (int)$m[2]; } else { $d = (int)$m[1]; $mnd = (int)$m[2]; }
    } else return null;
    return checkdate($mnd, $d, $j) ? sprintf('%04d-%02d-%02d', $j, $mnd, $d) : null;
}

// Fixed pick-lists (the portal stores the keys on the left); the file may also contain the Dutch or English name.
const BULK_METHODEN = ['email' => ['e-mail', 'mail'], 'telefoon' => ['phone', 'telephone', 'tel', 'telefonisch']];
const BULK_STANDEN = ['horizontaal' => ['horizontal', 'landscape', 'liggend'], 'verticaal' => ['vertical', 'portrait', 'staand']];
const BULK_SOORTEN = ['bezoek' => ['visit'], 'folders_bijgevuld' => ['leaflets restocked'], 'poster_gecontroleerd' => ['poster checked'],
    'telefonisch_contact' => ['phone contact'], 'voorlichting_gegeven' => ['presentation given'],
    'wijziging_gesignaleerd' => ['change noticed'], 'anders' => ['other']];

function locatie_path($id) {
    $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '', $id);
    return DATA_DIR . '/locaties/' . $safe . '.json';
}

function campagne_path($id) {
    $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '', $id);
    return DATA_DIR . '/campagnes/' . $safe . '.json';
}

function target_path($id) {
    $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '', $id);
    return DATA_DIR . '/campagne_targets/' . $safe . '.json';
}

function idee_path($id) {
    $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '', $id);
    return DATA_DIR . '/campagne_ideeen/' . $safe . '.json';
}

// ---- Attachments (materials) for ideas, campaigns and targets ---------------------
// Files live in data/campagne_ideeen/materialen/ under a random name.
// The browser only sends back {bestandsnaam, pad}; we never trust 'pad' blindly
// (otherwise a forged path such as ../../users.json could make a delete
// remove an arbitrary file).
function materialen_dir() { return DATA_DIR . '/campagne_ideeen/materialen'; }
function materialen_schoon($lijst) {
    $uit = [];
    foreach ((array)$lijst as $m) {
        if (!is_array($m)) continue;
        $pad = (string)($m['pad'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}\.[a-z0-9]{2,5}$/', $pad)) continue;
        $naam = leden_schone_bestandsnaam($m['bestandsnaam'] ?? $pad);
        $uit[] = ['bestandsnaam' => $naam, 'pad' => $pad];
        if (count($uit) >= 20) break;
    }
    return $uit;
}
function materialen_verwijder($lijst, $behoud = []) {
    $behoudPaden = array_column($behoud, 'pad');
    foreach ((array)$lijst as $m) {
        $pad = (string)($m['pad'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}\.[a-z0-9]{2,5}$/', $pad) || in_array($pad, $behoudPaden, true)) continue;
        $vol = materialen_dir() . '/' . $pad;
        if (is_file($vol)) @unlink($vol);
    }
}

// Who may approve/carry out a campaign or idea of a given type: physical
// (print/press/media) via the Media Coordinator, online (social media)
// via the Social Media Coordinator. IT can do both.
function goedkeurRollenVoorType($type) {
    return $type === 'online' ? ['admin', 'social_media_coordinator'] : ['admin', 'media_coordinator'];
}

// Who may delete a campaign: IT, the chairperson, the approving coordinator for the type, and the creator as long as the campaign is not yet approved.
function campagne_mag_verwijderen($c) {
    if (heeft_rol(array_merge(['admin', 'chair'], goedkeurRollenVoorType($c['type'] ?? 'fysiek')))) return true;
    return ($c['createdBy'] ?? '') === current_user_slug() && ($c['status'] ?? '') !== 'goedgekeurd';
}

// A small helper: MapTiler's &country= filter, only appended when
// GEOCODING_COUNTRY_CODE is actually set in district.php — leave that
// setting blank to search worldwide instead of restricting to one country.
function geocode_country_param() {
    return (defined('GEOCODING_COUNTRY_CODE') && GEOCODING_COUNTRY_CODE !== '')
        ? '&country=' . rawurlencode(GEOCODING_COUNTRY_CODE)
        : '';
}

// Determines the status colour based on the most recent activity date.
// The longer ago, the more "alarming" the colour — from dark green (just
// done) through the yellow/orange middle to dark red (a full year of
// nothing), and grey for locations with no activity recorded at all.
//   <30 days          dark green
//   30-60 days        light green
//   60-90 days        yellow-green
//   90 days-6 months  yellow
//   6-9 months        orange-yellow
//   9-12 months       red
//   >12 months        dark red
//   no activity yet   grey
function status_kleur($laatsteActiviteit) {
    if (!$laatsteActiviteit) return ['kleur' => 'grijs', 'dagen' => null];
    $dagen = floor((time() - strtotime($laatsteActiviteit)) / 86400);
    if ($dagen < 30) $kleur = 'donkergroen';
    elseif ($dagen < 60) $kleur = 'lichtgroen';
    elseif ($dagen < 90) $kleur = 'geelgroen';
    elseif ($dagen < 180) $kleur = 'geel';
    elseif ($dagen < 270) $kleur = 'oranjegeel';
    elseif ($dagen < 365) $kleur = 'rood';
    else $kleur = 'donkerrood';
    return ['kleur' => $kleur, 'dagen' => (int)$dagen];
}

function laatste_activiteit_datum($locatie) {
    $datums = array_column($locatie['activiteiten'] ?? [], 'datum');
    if (empty($datums)) return null;
    rsort($datums);
    return $datums[0];
}

function locatie_met_status($locatie) {
    $laatste = laatste_activiteit_datum($locatie);
    $status = status_kleur($laatste);
    $locatie['laatsteActiviteit'] = $laatste;
    $locatie['statusKleur'] = $status['kleur'];
    $locatie['dagenSindsLaatsteActiviteit'] = $status['dagen'];
    $locatie['aantalActiviteiten'] = count($locatie['activiteiten'] ?? []);
    return $locatie;
}

function alle_locaties() {
    $out = [];
    foreach (glob(DATA_DIR . '/locaties/*.json') as $file) {
        $locatie = read_json($file, null);
        if ($locatie) $out[] = locatie_met_status($locatie);
    }
    usort($out, fn($a, $b) => strcmp($a['naam'] ?? '', $b['naam'] ?? ''));
    return $out;
}

switch ($action) {

    // ---- Locations -----------------------------------------------------

    case 'list': {
        respond(['locaties' => alle_locaties()]);
        break;
    }

    case 'get': {
        $id = $_GET['id'] ?? '';
        $locatie = read_json(locatie_path($id), null);
        if (!$locatie) respond(['error' => 'Location not found.'], 404);
        // Most recent activity first, for the timeline.
        usort($locatie['activiteiten'], fn($a, $b) => strcmp($b['datum'], $a['datum']));
        respond(['locatie' => locatie_met_status($locatie)]);
        break;
    }

    case 'create': {
        $in = json_input();
        if (trim($in['naam'] ?? '') === '') respond(['error' => 'The institution\'s name is required.'], 400);

        $id = uuid();
        $locatie = [
            'id' => $id,
            'naam' => trim($in['naam']),
            'type' => $in['type'] ?? '',
            'adres' => $in['adres'] ?? '',
            'postcode' => $in['postcode'] ?? '',
            'plaats' => $in['plaats'] ?? '',
            'lat' => isset($in['lat']) ? (float)$in['lat'] : null,
            'lng' => isset($in['lng']) ? (float)$in['lng'] : null,
            'contact' => [
                'receptieTelefoon' => $in['contact']['receptieTelefoon'] ?? '',
                'algemeenEmail' => $in['contact']['algemeenEmail'] ?? '',
                'contactpersoonNaam' => $in['contact']['contactpersoonNaam'] ?? '',
                'contactpersoonTelefoon' => $in['contact']['contactpersoonTelefoon'] ?? '',
                'contactpersoonEmail' => $in['contact']['contactpersoonEmail'] ?? '',
            ],
            'acties' => [
                'flyersToegestaan' => (bool)($in['acties']['flyersToegestaan'] ?? false),
                'posterToegestaan' => (bool)($in['acties']['posterToegestaan'] ?? false),
                'voorlichtingPersoneelInteresse' => (bool)($in['acties']['voorlichtingPersoneelInteresse'] ?? false),
                'folderClientenInteresse' => (bool)($in['acties']['folderClientenInteresse'] ?? false),
                'infoPakketGeleverd' => (bool)($in['acties']['infoPakketGeleverd'] ?? false),
                'heeftFolderrek' => (bool)($in['acties']['heeftFolderrek'] ?? false),
                'wilFolderrek' => (bool)($in['acties']['wilFolderrek'] ?? false),
                'contactOnderhoudGewenst' => (bool)($in['acties']['contactOnderhoudGewenst'] ?? false),
                'contactOnderhoudMethode' => $in['acties']['contactOnderhoudMethode'] ?? '', // 'email' | 'telefoon'
                'schermAanwezig' => (bool)($in['acties']['schermAanwezig'] ?? false),
                'schermOrientatie' => $in['acties']['schermOrientatie'] ?? '', // 'horizontaal' | 'verticaal'
                'schermAnimatieInteresse' => (bool)($in['acties']['schermAnimatieInteresse'] ?? false),
                'isInrichting' => (bool)($in['acties']['isInrichting'] ?? false),
                'heeftClientenBibliotheek' => (bool)($in['acties']['heeftClientenBibliotheek'] ?? false),
                'literatuurBehoefteCA_AA' => (bool)($in['acties']['literatuurBehoefteCA_AA'] ?? false),
            ],
            'notitie' => $in['notitie'] ?? '',
            'activiteiten' => [],
            'createdAt' => time() * 1000,
            'createdBy' => current_user_slug(),
            'updatedAt' => time() * 1000,
        ];
        write_json(locatie_path($id), $locatie);
        respond(['locatie' => locatie_met_status($locatie)], 201);
        break;
    }

    case 'update': {
        $id = $_GET['id'] ?? '';
        $locatie = read_json(locatie_path($id), null);
        if (!$locatie) respond(['error' => 'Location not found.'], 404);
        $in = json_input();

        // Only overwrite known, allowed fields; activities and id stay
        // outside this route (those go via activity_add/delete).
        foreach (['naam', 'type', 'adres', 'postcode', 'plaats', 'lat', 'lng', 'notitie'] as $veld) {
            if (array_key_exists($veld, $in)) $locatie[$veld] = $in[$veld];
        }
        if (isset($in['contact']) && is_array($in['contact'])) {
            $locatie['contact'] = array_merge($locatie['contact'], $in['contact']);
        }
        if (isset($in['acties']) && is_array($in['acties'])) {
            $locatie['acties'] = array_merge($locatie['acties'], $in['acties']);
        }
        $locatie['updatedAt'] = time() * 1000;
        write_json(locatie_path($id), $locatie);
        respond(['locatie' => locatie_met_status($locatie)]);
        break;
    }

    case 'delete': {
        require_role(['admin']);
        $id = $_GET['id'] ?? '';
        $path = locatie_path($id);
        if (file_exists($path)) unlink($path);
        respond(['deleted' => true]);
        break;
    }

    case 'duplicaten_zoeken': {
        // Groups locations by name+postcode+city (case-insensitive, spaces
        // ignored) — exactly what would end up duplicated if the same CSV
        // file were imported more than once.
        $groepen = [];
        foreach (alle_locaties() as $l) {
            $sleutel = strtolower(preg_replace('/\s+/', '', $l['naam'] . '|' . $l['postcode'] . '|' . $l['plaats']));
            $groepen[$sleutel][] = $l;
        }
        $dubbels = array_values(array_filter($groepen, fn($g) => count($g) > 1));
        respond(['groepen' => $dubbels]);
        break;
    }

    case 'duplicaten_verwijderen': {
        require_role(['admin']);
        $groepen = [];
        foreach (alle_locaties() as $l) {
            $sleutel = strtolower(preg_replace('/\s+/', '', $l['naam'] . '|' . $l['postcode'] . '|' . $l['plaats']));
            $groepen[$sleutel][] = $l;
        }
        $verwijderd = 0;
        foreach ($groepen as $groep) {
            if (count($groep) <= 1) continue;
            // Keep the location with the most activities (or, if tied, the
            // oldest one) — that one likely holds the most already-entered
            // history. The rest get removed.
            usort($groep, fn($a, $b) => $b['aantalActiviteiten'] <=> $a['aantalActiviteiten'] ?: $a['createdAt'] <=> $b['createdAt']);
            for ($i = 1; $i < count($groep); $i++) {
                $path = locatie_path($groep[$i]['id']);
                if (file_exists($path)) { unlink($path); $verwijderd++; }
            }
        }
        respond(['verwijderd' => $verwijderd]);
        break;
    }

    // ---- Activities ---------------------------------------------------

    case 'activity_add': {
        $id = $_GET['id'] ?? '';
        $locatie = read_json(locatie_path($id), null);
        if (!$locatie) respond(['error' => 'Location not found.'], 404);
        $in = json_input();
        if (trim($in['type'] ?? '') === '') respond(['error' => 'Choose an activity type.'], 400);

        $locatie['activiteiten'][] = [
            'id' => uuid(),
            'datum' => $in['datum'] ?? date('Y-m-d'),
            'type' => $in['type'],
            'omschrijving' => $in['omschrijving'] ?? '',
            'door' => $_SESSION['user_name'] ?? current_user_slug(),
            'createdAt' => time() * 1000,
        ];
        $locatie['updatedAt'] = time() * 1000;
        write_json(locatie_path($id), $locatie);
        respond(['locatie' => locatie_met_status($locatie)], 201);
        break;
    }

    case 'activity_delete': {
        $id = $_GET['id'] ?? '';
        $activiteitId = $_GET['activiteitId'] ?? '';
        $locatie = read_json(locatie_path($id), null);
        if (!$locatie) respond(['error' => 'Location not found.'], 404);
        $locatie['activiteiten'] = array_values(array_filter(
            $locatie['activiteiten'],
            fn($a) => $a['id'] !== $activiteitId
        ));
        write_json(locatie_path($id), $locatie);
        respond(['locatie' => locatie_met_status($locatie)]);
        break;
    }

    // ---- Bulk import (CSV, Excel or OpenDocument — already parsed into rows by the browser) -------

    case 'bulk_import': {
        $in = json_input();
        $rijen = is_array($in['rijen'] ?? null) ? $in['rijen'] : [];
        if (count($rijen) > 5000) respond(['error' => 'Too many rows at once (maximum 5000). Split the file.'], 413);
        $datumVolgorde = read_json(DATA_DIR . '/portaal_instellingen.json', [])['datumformaat'] ?? 'dmy';
        $aangemaakt = 0;
        $fouten = [];
        $waarschuwingen = [];
        $aantalFouten = 0;
        $aantalWaarschuwingen = 0;

        foreach ($rijen as $i => $rij) {
            if (!is_array($rij)) continue;
            // Row number as you see it in the file (spreadsheet: _rij from the browser; CSV: position + header row).
            $nr = isset($rij['_rij']) && is_numeric($rij['_rij']) ? (int)$rij['_rij'] : $i + 2;
            $tekst = fn($k) => is_scalar($rij[$k] ?? null) ? bulk_trim($rij[$k]) : '';
            // A value we cannot read: the location is still imported, with a warning (max. 20 shown).
            $let = function ($kolom, $waarde, $gevolg) use (&$waarschuwingen, &$aantalWaarschuwingen, $nr) {
                if (++$aantalWaarschuwingen > 20) return;
                $w = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$waarde));
                $w = preg_match('/^.{0,40}/us', $w, $mm) ? $mm[0] . (strlen($w) > strlen($mm[0]) ? '…' : '') : '';
                $waarschuwingen[] = "Row {$nr}: value “{$w}” in column {$kolom} not recognised — {$gevolg}.";
            };
            $bool = function ($k) use ($rij, $let) {
                $b = bulk_bool($rij[$k] ?? null);
                if ($b !== null) return $b;
                $let($k, is_scalar($rij[$k]) ? $rij[$k] : '', 'read as no');
                return false;
            };
            $keuze = function ($k, $opties, $standaard, $gevolg) use ($tekst, $let) {
                $w = $tekst($k);
                if ($w === '') return $standaard;
                $t = strtolower(preg_replace('/[\s_]+/', ' ', $w));
                foreach ($opties as $sleutel => $namen) if ($t === str_replace('_', ' ', $sleutel) || in_array($t, $namen, true)) return $sleutel;
                $let($k, $w, $gevolg);
                return $standaard;
            };

            $naam = $tekst('naam');
            if ($naam === '') {
                if (++$aantalFouten <= 50) $fouten[] = "Row $nr: name is missing.";
                continue;
            }

            // Coordinates (dot or comma as decimal separator): only usable together. If they are missing we try to
            // geocode automatically based on address/postcode/city (same as for individual locations).
            $lat = $lng = null;
            foreach (['lat' => 90, 'lng' => 180] as $k => $grens) {
                $w = $tekst($k);
                if ($w === '') continue;
                $g = bulk_getal($w);
                if ($g === null || abs($g) > $grens) { $let($k, $w, 'ignored'); continue; }
                if ($k === 'lat') $lat = $g; else $lng = $g;
            }
            if ($lat === null || $lng === null) $lat = $lng = null;
            if ($lat === null && defined('MAPTILER_KEY') && MAPTILER_KEY !== '') {
                $adresVoorGeocode = trim($tekst('adres') . ' ' . $tekst('postcode') . ' ' . $tekst('plaats'));
                if ($adresVoorGeocode !== '') {
                    $geoUrl = 'https://api.maptiler.com/geocoding/' . rawurlencode($adresVoorGeocode) . '.json?key=' . MAPTILER_KEY . geocode_country_param() . '&limit=1';
                    $geoJson = @file_get_contents($geoUrl, false, stream_context_create(['http' => ['timeout' => 6]]));
                    $geoData = $geoJson ? json_decode($geoJson, true) : null;
                    if (!empty($geoData['features'])) {
                        [$lng, $lat] = $geoData['features'][0]['center'];
                    }
                }
            }

            $id = uuid();
            $locatie = [
                'id' => $id,
                'naam' => $naam,
                'type' => $tekst('type'),
                'adres' => $tekst('adres'),
                'postcode' => $tekst('postcode'),
                'plaats' => $tekst('plaats'),
                'lat' => $lat,
                'lng' => $lng,
                'contact' => [
                    'receptieTelefoon' => $tekst('receptieTelefoon'),
                    'algemeenEmail' => $tekst('algemeenEmail'),
                    'contactpersoonNaam' => $tekst('contactpersoonNaam'),
                    'contactpersoonTelefoon' => $tekst('contactpersoonTelefoon'),
                    'contactpersoonEmail' => $tekst('contactpersoonEmail'),
                ],
                'acties' => [
                    'flyersToegestaan' => $bool('flyersToegestaan'),
                    'posterToegestaan' => $bool('posterToegestaan'),
                    'voorlichtingPersoneelInteresse' => $bool('voorlichtingPersoneelInteresse'),
                    'folderClientenInteresse' => $bool('folderClientenInteresse'),
                    'infoPakketGeleverd' => $bool('infoPakketGeleverd'),
                    'heeftFolderrek' => $bool('heeftFolderrek'),
                    'wilFolderrek' => $bool('wilFolderrek'),
                    'contactOnderhoudGewenst' => $bool('contactOnderhoudGewenst'),
                    'contactOnderhoudMethode' => $keuze('contactOnderhoudMethode', BULK_METHODEN, '', 'left empty'),
                    'schermAanwezig' => $bool('schermAanwezig'),
                    'schermOrientatie' => $keuze('schermOrientatie', BULK_STANDEN, '', 'left empty'),
                    'schermAnimatieInteresse' => $bool('schermAnimatieInteresse'),
                    'isInrichting' => $bool('isInrichting'),
                    'heeftClientenBibliotheek' => $bool('heeftClientenBibliotheek'),
                    'literatuurBehoefteCA_AA' => $bool('literatuurBehoefteCA_AA'),
                ],
                'notitie' => $tekst('notitie'),
                'activiteiten' => [],
                'createdAt' => time() * 1000,
                'createdBy' => current_user_slug(),
                'updatedAt' => time() * 1000,
            ];

            // Optional: include a first activity right away if the row contains a laatsteActiviteitDatum/type/omschrijving.
            $datumRuw = $tekst('laatsteActiviteitDatum');
            if ($datumRuw !== '') {
                $datum = bulk_datum($datumRuw, $datumVolgorde);
                if ($datum === null) {
                    $let('laatsteActiviteitDatum', $datumRuw, 'activity skipped (use YYYY-MM-DD)');
                } else {
                    $locatie['activiteiten'][] = [
                        'id' => uuid(),
                        'datum' => $datum,
                        'type' => $keuze('laatsteActiviteitType', BULK_SOORTEN, 'bezoek', 'read as visit'),
                        'omschrijving' => $tekst('laatsteActiviteitOmschrijving') !== '' ? $tekst('laatsteActiviteitOmschrijving') : 'Imported via bulk import.',
                        'door' => $_SESSION['user_name'] ?? current_user_slug(),
                        'createdAt' => time() * 1000,
                    ];
                }
            }

            write_json(locatie_path($id), $locatie);
            $aangemaakt++;
        }

        if ($aantalFouten > 50) $fouten[] = '… and ' . ($aantalFouten - 50) . ' more.';
        if ($aantalWaarschuwingen > 20) $waarschuwingen[] = '… and ' . ($aantalWaarschuwingen - 20) . ' more warnings.';
        respond(['aangemaakt' => $aangemaakt, 'fouten' => $fouten, 'waarschuwingen' => $waarschuwingen]);
        break;
    }

    // ---- Map (GeoJSON for MapLibre) ----------------------------------

    // ---- Geocoding (address -> coordinates, via MapTiler) -----------------
    // Uses the same MAPTILER_KEY as the map. Only works if a key is filled
    // in in district.php; otherwise (or on a hosting-side network error)
    // this simply returns 'gevonden: false' — the user can still enter
    // lat/lng manually, so this must never block anything.
    case 'geocode': {
        $adres = trim(($_GET['adres'] ?? '') . ' ' . ($_GET['postcode'] ?? '') . ' ' . ($_GET['plaats'] ?? ''));
        if ($adres === '' || !defined('MAPTILER_KEY') || MAPTILER_KEY === '') {
            respond(['gevonden' => false]);
        }
        $url = 'https://api.maptiler.com/geocoding/' . rawurlencode($adres) . '.json?key=' . MAPTILER_KEY . geocode_country_param() . '&limit=1';
        $context = stream_context_create(['http' => ['timeout' => 8]]);
        $json = @file_get_contents($url, false, $context);
        $data = $json ? json_decode($json, true) : null;

        if (empty($data['features'])) respond(['gevonden' => false]);
        [$lng, $lat] = $data['features'][0]['center'];
        respond(['gevonden' => true, 'lat' => $lat, 'lng' => $lng, 'label' => $data['features'][0]['place_name'] ?? '']);
        break;
    }

    case 'geojson': {
        $features = [];
        foreach (alle_locaties() as $l) {
            if ($l['lat'] === null || $l['lng'] === null) continue;
            $features[] = [
                'type' => 'Feature',
                'geometry' => ['type' => 'Point', 'coordinates' => [$l['lng'], $l['lat']]],
                'properties' => [
                    'id' => $l['id'],
                    'naam' => $l['naam'],
                    'statusKleur' => $l['statusKleur'],
                    'dagenSindsLaatsteActiviteit' => $l['dagenSindsLaatsteActiviteit'],
                    'plaats' => $l['plaats'],
                ],
            ];
        }
        respond(['type' => 'FeatureCollection', 'features' => $features]);
        break;
    }

    // ---- Campaigns (category 1, campaign-mail tab) ---------------------

    case 'campaign_list': {
        $out = [];
        foreach (glob(DATA_DIR . '/campagnes/*.json') as $file) {
            $c = read_json($file, null);
            if ($c) { $c['magVerwijderen'] = campagne_mag_verwijderen($c); $out[] = $c; }
        }
        usort($out, fn($a, $b) => strcmp($b['datum'] ?? '', $a['datum'] ?? ''));
        respond(['campagnes' => $out]);
        break;
    }

    case 'campaign_create': {
        $in = json_input();
        if (trim($in['naam'] ?? '') === '') respond(['error' => 'The campaign name is required.'], 400);
        $type = ($in['type'] ?? '') === 'online' ? 'online' : 'fysiek';
        $id = uuid();
        $campagne = [
            'id' => $id,
            'naam' => trim($in['naam']),
            'type' => $type, // fysiek | online — determines who approves it
            'datum' => $in['datum'] ?? date('Y-m-d'),
            'kanaal' => $in['kanaal'] ?? 'Laposta',
            'omschrijving' => $in['omschrijving'] ?? '',
            'deelnemers' => [],
            // Anyone may create/propose a campaign — the appropriate
            // coordinator (Media for physical, Social Media for online, or
            // IT) approves or rejects it afterwards.
            'status' => 'wacht_op_goedkeuring', // wacht_op_goedkeuring | goedgekeurd | afgewezen
            'goedgekeurdDoor' => null,
            'goedgekeurdOp' => null,
            'opmerkingVoorzitter' => '',
            'materialen' => materialen_schoon($in['materialen'] ?? []),
            'createdAt' => time() * 1000,
            'createdBy' => current_user_slug(),
        ];
        write_json(campagne_path($id), $campagne);
        if (($campagne['type'] ?? '') === 'online') campagne_log('campagne', 'campagne_aangemaakt', ['campagneId' => $id, 'itemId' => $id, 'naam' => $campagne['naam'], 'tekst' => $campagne['kanaal']]);
        notify_role($type === 'online' ? 'social_media_coordinator' : 'media_coordinator', 'New campaign awaiting approval — ' . $campagne['naam'],
            ($_SESSION['user_name'] ?? current_user_slug()) . ' is proposing the campaign "' . $campagne['naam'] . '" (' . $campagne['kanaal'] . ').',
            'locations.php?tab=campagnes');
        respond(['campagne' => $campagne], 201);
        break;
    }

    // Edit a campaign (e.g. add attachments): the creator, the coordinators, the Chairperson or IT.
    case 'campaign_update': {
        $id = $_GET['id'] ?? '';
        $campagne = read_json(campagne_path($id), null);
        if (!$campagne) respond(['error' => 'Campaign not found.'], 404);
        $eigen = ($campagne['createdBy'] ?? '') === current_user_slug();
        if (!$eigen && !heeft_rol(['admin', 'chair', 'media_coordinator', 'social_media_coordinator'])) respond(['error' => 'You are not permitted to do this.'], 403);
        $in = json_input();
        if (isset($in['naam'])) {
            if (trim($in['naam']) === '') respond(['error' => 'The campaign name is required.'], 400);
            $campagne['naam'] = trim($in['naam']);
        }
        if (isset($in['datum'])) $campagne['datum'] = $in['datum'];
        if (isset($in['kanaal'])) $campagne['kanaal'] = mb_substr(trim($in['kanaal']), 0, 80);
        if (isset($in['omschrijving'])) $campagne['omschrijving'] = $in['omschrijving'];
        if (isset($in['materialen']) && is_array($in['materialen'])) {
            $nieuweMat = materialen_schoon($in['materialen']);
            materialen_verwijder($campagne['materialen'] ?? [], $nieuweMat);
            $campagne['materialen'] = $nieuweMat;
        }
        write_json(campagne_path($id), $campagne);
        if (($campagne['type'] ?? '') === 'online') campagne_log('campagne', 'campagne_gewijzigd', ['campagneId' => $id, 'itemId' => $id, 'naam' => $campagne['naam']], 600);
        respond(['campagne' => $campagne]);
        break;
    }

    case 'campaign_delete': {
        $id = $_GET['id'] ?? '';
        $campagne = read_json(campagne_path($id), null);
        if (!$campagne) respond(['error' => 'Campaign not found.'], 404);
        if (!campagne_mag_verwijderen($campagne)) respond(['error' => 'You are not permitted to do this.'], 403);
        materialen_verwijder($campagne['materialen'] ?? []);
        $ontkoppeld = ['mails' => 0, 'posts' => 0];
        $online = ($campagne['type'] ?? '') === 'online';
        if ($online) $ontkoppeld = campagne_ontkoppelen($id);
        $pad = campagne_path($id);
        if (file_exists($pad)) unlink($pad);
        if ($online) campagne_log('campagne', 'campagne_verwijderd', ['campagneId' => $id, 'itemId' => $id, 'naam' => $campagne['naam'] ?? '', 'extra' => ['mails' => $ontkoppeld['mails'], 'posts' => $ontkoppeld['posts']]]);
        respond(['deleted' => true]);
        break;
    }

    case 'campaign_get': {
        $id = $_GET['id'] ?? '';
        $campagne = read_json(campagne_path($id), null);
        if (!$campagne) respond(['error' => 'Campaign not found.'], 404);
        respond(['campagne' => $campagne]);
        break;
    }

    case 'campaign_add_deelnemer': {
        $id = $_GET['id'] ?? '';
        $campagne = read_json(campagne_path($id), null);
        if (!$campagne) respond(['error' => 'Campaign not found.'], 404);
        $in = json_input();
        $campagne['deelnemers'][] = [
            'id' => uuid(),
            'naam' => $in['naam'] ?? '',
            'email' => $in['email'] ?? '',
            'locatieId' => $in['locatieId'] ?? null,
            'reactie' => $in['reactie'] ?? '',           // e.g. 'no response', 'interested', 'appointment made'
            'vervolgactie' => $in['vervolgactie'] ?? '', // e.g. 'order', 'schedule outreach'
            'datum' => $in['datum'] ?? date('Y-m-d'),
            'createdAt' => time() * 1000,
        ];
        write_json(campagne_path($id), $campagne);
        if (($campagne['type'] ?? '') === 'online') campagne_log('campagne', 'campagne_deelnemer', ['campagneId' => $id, 'naam' => $campagne['naam']]);
        respond(['campagne' => $campagne], 201);
        break;
    }

    case 'campaign_goedkeuren': {
        $id = $_GET['id'] ?? '';
        $campagne = read_json(campagne_path($id), null);
        if (!$campagne) respond(['error' => 'Campaign not found.'], 404);
        require_role(goedkeurRollenVoorType($campagne['type'] ?? 'fysiek'));
        if (($campagne['status'] ?? '') !== 'wacht_op_goedkeuring') respond(['error' => 'This campaign is no longer awaiting approval.'], 400);
        $campagne['status'] = 'goedgekeurd';
        $campagne['goedgekeurdDoor'] = $_SESSION['user_name'] ?? current_user_slug();
        $campagne['goedgekeurdOp'] = time() * 1000;
        write_json(campagne_path($id), $campagne);
        if (($campagne['type'] ?? '') === 'online') campagne_log('campagne', 'campagne_goedgekeurd', ['campagneId' => $id, 'naam' => $campagne['naam']]);
        if (!empty($campagne['createdBy'])) {
            notify([$campagne['createdBy']], 'Campaign approved — ' . $campagne['naam'], 'Your proposed campaign "' . $campagne['naam'] . '" has been approved.', 'locations.php?tab=campagnes');
        }
        respond(['campagne' => $campagne]);
        break;
    }

    case 'campaign_afwijzen': {
        $id = $_GET['id'] ?? '';
        $campagne = read_json(campagne_path($id), null);
        if (!$campagne) respond(['error' => 'Campaign not found.'], 404);
        require_role(goedkeurRollenVoorType($campagne['type'] ?? 'fysiek'));
        if (($campagne['status'] ?? '') !== 'wacht_op_goedkeuring') respond(['error' => 'This campaign is no longer awaiting approval.'], 400);
        $in = json_input();
        $campagne['status'] = 'afgewezen';
        $campagne['opmerkingVoorzitter'] = trim($in['opmerking'] ?? '');
        write_json(campagne_path($id), $campagne);
        if (($campagne['type'] ?? '') === 'online') campagne_log('campagne', 'campagne_afgewezen', ['campagneId' => $id, 'naam' => $campagne['naam'], 'tekst' => $campagne['opmerkingVoorzitter']]);
        if (!empty($campagne['createdBy'])) {
            notify([$campagne['createdBy']], 'Campaign rejected — ' . $campagne['naam'], 'Your proposed campaign "' . $campagne['naam'] . '" has been rejected.' . ($campagne['opmerkingVoorzitter'] ? ("\nNote: " . $campagne['opmerkingVoorzitter']) : ''), 'locations.php?tab=campagnes');
        }
        respond(['campagne' => $campagne]);
        break;
    }

    // ================= TARGETS (institutions for media campaigns) =================

    case 'target_list': {
        $out = [];
        foreach (glob(DATA_DIR . '/campagne_targets/*.json') as $file) {
            $t = read_json($file, null);
            if ($t) $out[] = $t;
        }
        usort($out, fn($a, $b) => strcmp($a['naam'], $b['naam']));
        respond(['targets' => $out]);
        break;
    }

    case 'target_create': {
        $in = json_input();
        $naam = trim($in['naam'] ?? '');
        if ($naam === '') respond(['error' => 'Name is required.'], 400);
        $id = uuid();
        $target = [
            'id' => $id,
            'naam' => $naam,
            'type' => ($in['type'] ?? '') === 'online' ? 'online' : 'fysiek',
            'omschrijving' => trim($in['omschrijving'] ?? ''),
            'materialen' => materialen_schoon($in['materialen'] ?? []),
            'createdBy' => $_SESSION['user_name'] ?? current_user_slug(),
            'createdAt' => time() * 1000,
        ];
        write_json(target_path($id), $target);
        respond(['target' => $target], 201);
        break;
    }

    case 'target_update': {
        $id = $_GET['id'] ?? '';
        $target = read_json(target_path($id), null);
        if (!$target) respond(['error' => 'Target not found.'], 404);
        $in = json_input();
        if (isset($in['naam'])) {
            $naam = trim($in['naam']);
            if ($naam === '') respond(['error' => 'Name is required.'], 400);
            $target['naam'] = $naam;
        }
        if (isset($in['omschrijving'])) $target['omschrijving'] = trim($in['omschrijving']);
        if (isset($in['type'])) $target['type'] = $in['type'] === 'online' ? 'online' : 'fysiek';
        if (isset($in['materialen']) && is_array($in['materialen'])) {
            $nieuweMat = materialen_schoon($in['materialen']);
            materialen_verwijder($target['materialen'] ?? [], $nieuweMat);
            $target['materialen'] = $nieuweMat;
        }
        write_json(target_path($id), $target);
        respond(['target' => $target]);
        break;
    }

    case 'target_delete': {
        $id = $_GET['id'] ?? '';
        $target = read_json(target_path($id), null);
        if ($target) {
            $magVerwijderen = heeft_rol(['admin', 'chair']) || $target['createdBy'] === ($_SESSION['user_name'] ?? '');
            if (!$magVerwijderen) respond(['error' => 'You are not permitted to do this.'], 403);
            materialen_verwijder($target['materialen'] ?? []);
        }
        if (file_exists(target_path($id))) unlink(target_path($id));
        respond(['deleted' => true]);
        break;
    }

    // ================= CAMPAIGN IDEAS (per-idea pipeline overview) =================

    case 'idee_list': {
        $out = [];
        foreach (glob(DATA_DIR . '/campagne_ideeen/*.json') as $file) {
            $i = read_json($file, null);
            if ($i) $out[] = $i;
        }
        usort($out, fn($a, $b) => $b['createdAt'] <=> $a['createdAt']);
        respond(['ideeen' => $out]);
        break;
    }

    case 'idee_create': {
        $in = json_input();
        $titel = trim($in['titel'] ?? '');
        if ($titel === '') respond(['error' => 'A title/plan is required.'], 400);
        $type = ($in['type'] ?? '') === 'online' ? 'online' : 'fysiek';
        $id = uuid();
        $idee = [
            'id' => $id,
            'titel' => $titel,
            'type' => $type, // fysiek | online — determines who carries it out
            'targetId' => trim($in['targetId'] ?? '') ?: null,
            'targetNaam' => trim($in['targetNaam'] ?? ''),
            'materialen' => materialen_schoon($in['materialen'] ?? []),
            'deadline' => trim($in['deadline'] ?? '') ?: null,
            'benaderd' => !empty($in['benaderd']),
            'datumRegistratie' => date('Y-m-d'),
            'datumEersteContact' => trim($in['datumEersteContact'] ?? '') ?: null,
            'vervolgacties' => [],
            // Anyone may submit an idea/plan — carrying it out (marking it
            // done) happens via the appropriate coordinator: Media
            // (physical) or Social Media (online).
            'status' => 'open', // open | afgerond
            'createdBy' => $_SESSION['user_name'] ?? current_user_slug(),
            'createdAt' => time() * 1000,
        ];
        write_json(idee_path($id), $idee);
        notify_role($type === 'online' ? 'social_media_coordinator' : 'media_coordinator', 'New idea (Idea development) — ' . $titel,
            ($_SESSION['user_name'] ?? current_user_slug()) . ' has registered an idea: ' . $titel,
            'locations.php?tab=campagne_ideeen');
        respond(['idee' => $idee], 201);
        break;
    }

    case 'idee_update': {
        $id = $_GET['id'] ?? '';
        $idee = read_json(idee_path($id), null);
        if (!$idee) respond(['error' => 'Idea not found.'], 404);
        $in = json_input();
        if (isset($in['titel'])) {
            $titel = trim($in['titel']);
            if ($titel === '') respond(['error' => 'A title/plan is required.'], 400);
            $idee['titel'] = $titel;
        }
        if (isset($in['targetId'])) $idee['targetId'] = trim($in['targetId']) ?: null;
        if (isset($in['targetNaam'])) $idee['targetNaam'] = trim($in['targetNaam']);
        if (isset($in['type'])) $idee['type'] = $in['type'] === 'online' ? 'online' : 'fysiek';
        if (isset($in['materialen']) && is_array($in['materialen'])) {
            $nieuweMat = materialen_schoon($in['materialen']);
            materialen_verwijder($idee['materialen'] ?? [], $nieuweMat); // also remove deleted attachments from disk
            $idee['materialen'] = $nieuweMat;
        }
        if (isset($in['deadline'])) $idee['deadline'] = trim($in['deadline']) ?: null;
        if (isset($in['benaderd'])) $idee['benaderd'] = !empty($in['benaderd']);
        if (isset($in['datumEersteContact'])) $idee['datumEersteContact'] = trim($in['datumEersteContact']) ?: null;
        if (isset($in['vervolgacties']) && is_array($in['vervolgacties'])) {
            $idee['vervolgacties'] = array_map(function ($v) {
                return [
                    'id' => $v['id'] ?? uuid(),
                    'tekst' => trim($v['tekst'] ?? ''),
                    'datum' => trim($v['datum'] ?? '') ?: null,
                    'voltooid' => !empty($v['voltooid']),
                    'voltooidOp' => !empty($v['voltooid']) ? ($v['voltooidOp'] ?? date('Y-m-d')) : null,
                ];
            }, $in['vervolgacties']);
        }
        if (isset($in['status']) && in_array($in['status'], ['open', 'afgerond'], true)) {
            // Setting the status to "done" yourself is only allowed for the
            // coordinator who actually carries out this type of idea
            // (Media/Social Media) or IT — editing everything else
            // (materials, follow-up actions, etc.) stays open for everyone.
            if ($in['status'] !== $idee['status'] && !heeft_rol(goedkeurRollenVoorType($idee['type'] ?? 'fysiek'))) {
                respond(['error' => 'Only the Media Coordinator (physical) / Social Media Coordinator (online) or IT can change the status.'], 403);
            }
            $idee['status'] = $in['status'];
        }
        write_json(idee_path($id), $idee);
        respond(['idee' => $idee]);
        break;
    }

    case 'idee_delete': {
        $id = $_GET['id'] ?? '';
        $idee = read_json(idee_path($id), null);
        if ($idee) {
            $magVerwijderen = heeft_rol(['admin', 'chair']) || $idee['createdBy'] === ($_SESSION['user_name'] ?? '');
            if (!$magVerwijderen) respond(['error' => 'Only the creator, the Chairperson, or IT can delete this.'], 403);
            materialen_verwijder($idee['materialen'] ?? []);
        }
        if (file_exists(idee_path($id))) unlink(idee_path($id));
        respond(['deleted' => true]);
        break;
    }

    // Material (ad concept, letter, article, correspondence...) upload —
    // multiple per idea are possible, one at a time.
    case 'materiaal_upload': {
        if (empty($_FILES['bestand'])) respond(['error' => 'No file received.'], 400);
        $file = $_FILES['bestand'];
        if (is_array($file['name']) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) respond(['error' => 'Upload failed.'], 400);
        if ($file['size'] > 15 * 1024 * 1024) respond(['error' => 'File must be no larger than 15 MB.'], 400);
        if (!rate_limit_toegestaan('materiaalupload:' . ($_SESSION['user_id'] ?? ''), 40, 3600)) respond(['error' => 'Too many uploads; please try again later.'], 429);

        $toegestaan = [
            'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'text/plain' => 'txt', 'message/rfc822' => 'eml',
        ];
        // The file name's extension must be allowed (the MIME type alone is not enough).
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'txt', 'eml', 'msg'], true)) {
            respond(['error' => 'File type not supported.'], 400);
        }

        // The content must match the type (a script named letter.pdf is rejected).
        if ($ext === 'jpeg') $ext = 'jpg';
        if (isset(leden_toegestane_typen()[$ext]) && !leden_inhoud_klopt($file['tmp_name'], $ext)) respond(['error' => 'The file content does not match its type (.' . $ext . ').'], 400);
        rate_limit_registreer('materiaalupload:' . ($_SESSION['user_id'] ?? ''));

        $naam = veilige_token() . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], DATA_DIR . '/campagne_ideeen/materialen/' . $naam)) {
            respond(['error' => 'Saving failed.'], 500);
        }
        respond(['bestandsnaam' => leden_schone_bestandsnaam($file['name']), 'pad' => $naam]);
        break;
    }

    case 'materiaal_stream': {
        $bestand = basename($_GET['bestand'] ?? '');
        $pad = DATA_DIR . '/campagne_ideeen/materialen/' . $bestand;
        if ($bestand === '' || !file_exists($pad)) { http_response_code(404); exit; }
        if (!preg_match('/^[a-f0-9]{64}\.[a-z0-9]{2,5}$/', $bestand)) { http_response_code(404); exit; }
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', preg_replace('/[^\x20-\x7E]/', '_', basename($_GET['naam'] ?? $bestand))) . '"');
        header('Content-Length: ' . filesize($pad));
        readfile($pad);
        exit;
    }

    // ---- Activity feed for the dashboard ----------------------------
    // Only meaningful events (new location, new activity), not every
    // click — as requested.

    case 'feed': {
        $items = [];
        foreach (glob(DATA_DIR . '/locaties/*.json') as $file) {
            $l = read_json($file, null);
            if (!$l) continue;
            $items[] = [
                'tijd' => $l['createdAt'],
                'tekst' => htmlspecialchars($l['createdBy'] ?? 'Someone') . ' added location "' . htmlspecialchars($l['naam']) . '".',
            ];
            foreach ($l['activiteiten'] ?? [] as $a) {
                $items[] = [
                    'tijd' => $a['createdAt'],
                    'tekst' => htmlspecialchars($a['door'] ?? 'Someone') . ' logged "' . htmlspecialchars($a['type']) . '" at ' . htmlspecialchars($l['naam']) . '.',
                ];
            }
        }
        usort($items, fn($a, $b) => $b['tijd'] <=> $a['tijd']);
        respond(['items' => array_slice($items, 0, 20)]);
        break;
    }

    default:
        respond(['error' => 'unknown action'], 400);
}
