<?php
// Modules: switch parts of the portal on or off. Built-in parts are on by default; loose parts arrive as modules/<id>.json (see modules/README.txt) and are off by default. The choices are kept in data/modules.json.

const MODULES_LOG_MAX = 200;
const MODULES_TAAL = 'en';

function modules_pad()     { return DATA_DIR . '/modules.json'; }
function modules_log_pad() { return DATA_DIR . '/modules_log.json'; }
function modules_map_pad() { return __DIR__ . '/modules'; }

// The dashboard cards, in order. basis = what is always on (information for the IT page only).
function modules_groepen() {
    return [
        'locaties'  => ['titel' => '📍 PI Locations',  'basis' => 'Customer directory, New location'],
        'drukwerk'  => ['titel' => '📦 Print',  'basis' => 'Stock, Requests, Packages'],
        'planning'  => ['titel' => '📅 Planning & Calendar',  'basis' => 'Shared calendar, Outreach'],
        'financien' => ['titel' => '💶 Finance', 'basis' => 'Overview, Reimbursements & requests, Bookkeeping, Balance sheet'],
        'drive'     => ['titel' => '💾 Drive Database',     'basis' => 'Files, Minutes & Agendas'],
        'leden'     => ['titel' => '👥 Members and IT Settings',     'basis' => 'Profiles, Committee Service Roles, Member Management, IT Settings'],
    ];
}

// The ten optional built-in parts: id => group, name, explanation and the dashboard button(s). All of them are on by default.
function modules_ingebouwd() {
    static $m = null;
    if ($m !== null) return $m;
    $maak = function ($groep, $naam, $uitleg, $href) {
        return ['groep' => $groep, 'groep_naam' => null, 'naam' => $naam, 'uitleg' => $uitleg, 'standaard' => true, 'bron' => 'ingebouwd',
                'knoppen' => [['label' => $naam, 'href' => $href]]];
    };
    $loc = 'locations.php'; $drk = 'print.php'; $voor = 'outreach.php'; $fin = 'finance.php';
    return $m = [
        'bulk'                => $maak('locaties',  'Bulk import',                'Import many locations at once from a CSV file.',                $loc . '?tab=bulk'),
        'campagnes'           => $maak('locaties',  'Campaigns',           'Campaigns with participants and approval, plus the e-mail builder, social planner, flyer editor and campaign statistics.',           $loc . '?tab=campagnes'),
        'targets'             => $maak('locaties',  'Targets',             'Monthly targets for the committee, with a task, attachments, reminders and calendar items.',             $loc . '?tab=targets'),
        'ideeen'              => $maak('locaties',  'Idea development',              'Collect and develop campaign ideas, with follow-up actions. Also works without Targets.',              $loc . '?tab=campagne_ideeen'),
        'bestellingen'        => $maak('drukwerk',  'Orders',        'Order printed materials from suppliers, and approve and track the orders.',        $drk . '?tab=bestellingen'),
        'leveranciers'        => $maak('drukwerk',  'Suppliers & pricing',        'Suppliers and their prices per product, to compare when ordering.',        $drk . '?tab=leveranciers'),
        'todo'                => $maak('planning',  'To-do',                'Keep track of tasks and assign them to members, with a notification to whoever gets the task.',                $voor . '?tab=todo'),
        'reserveren'          => $maak('planning',  'Reserve',          'Reserve promotional items (banners, tablecloths, roll-ups); reservations also appear in the Shared calendar.',          $voor . '?tab=reserveren'),
        'doorverkopen'        => $maak('financien', 'Resales',        'Keep track of resales to contacts (open and settled), with contact management and CSV export.',        $fin . '?tab=posten'),
        'gezamenlijke_inkoop' => $maak('financien', 'Joint purchases', 'Buy together with other districts: contributions and purchases automatically become entries in the bookkeeping.', $fin . '?tab=reroutes'),
    ];
}

// A text may be a plain string or {nl, en}; we take the language of this portal.
function modules_manifest_tekst($v, $max) {
    if (is_array($v)) $v = $v[MODULES_TAAL] ?? ($v['nl'] ?? ($v['en'] ?? ''));
    if (!is_string($v)) return null;
    $v = trim(preg_replace('/\s+/u', ' ', $v));
    if ($v === '' || mb_strlen($v) > $max) return null;
    return $v;
}

// Reads a loose module file (modules/<id>.json) and validates it strictly. Returns [definition, null] or [null, error].
function modules_manifest_lees($pad) {
    $bestand = basename($pad);
    $d = json_decode((string)@file_get_contents($pad), true);
    if (!is_array($d)) return [null, 'is not a valid JSON file'];
    $id = $d['id'] ?? '';
    if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{1,29}$/', $id)) return [null, 'id is missing or invalid (only lowercase letters, digits and _; 2 to 30 characters)'];
    if (isset(modules_ingebouwd()[$id])) return [null, 'this id is already used by a built-in part'];
    if ($bestand !== $id . '.json') return [null, 'the file name must equal the id (id.json)'];
    $groep = $d['groep'] ?? '';
    if (!is_string($groep) || !preg_match('/^[a-z][a-z0-9_]{1,19}$/', $groep)) return [null, 'group is missing or invalid; a new group also needs groep_naam'];
    $groepNaam = null;
    if (!isset(modules_groepen()[$groep])) {
        $groepNaam = modules_manifest_tekst($d['groep_naam'] ?? null, 40);
        if ($groepNaam === null) return [null, 'group is missing or invalid; a new group also needs groep_naam'];
    }
    $naam = modules_manifest_tekst($d['naam'] ?? null, 60);
    if ($naam === null) return [null, 'name is missing or too long (60 characters at most)'];
    $uitleg = isset($d['uitleg']) ? (modules_manifest_tekst($d['uitleg'], 300) ?? '') : '';
    $knoppen = [];
    foreach (array_slice(is_array($d['knoppen'] ?? null) ? $d['knoppen'] : [], 0, 4) as $k) {
        $label = is_array($k) ? modules_manifest_tekst($k['label'] ?? null, 40) : null;
        $href = (is_array($k) && is_string($k['href'] ?? null)) ? $k['href'] : '';
        if ($label === null || !preg_match('/^[A-Za-z0-9_\-]+\.php(\?[A-Za-z0-9_=&%.\-]*)?$/', $href)) return [null, 'a button has an invalid label or link (only a .php file in the same folder)'];
        $knoppen[] = ['label' => $label, 'href' => $href];
    }
    return [['groep' => $groep, 'groep_naam' => $groepNaam, 'naam' => $naam, 'uitleg' => $uitleg,
             'standaard' => (($d['standaard'] ?? false) === true), 'bron' => 'los', 'knoppen' => $knoppen], null];
}

// All loose module files, read once per request. Invalid files are skipped and reported on the IT page.
function modules_extern() {
    static $c = null;
    if ($c !== null) return $c;
    $ok = []; $fouten = [];
    foreach (glob(modules_map_pad() . '/*.json') ?: [] as $pad) {
        [$def, $fout] = modules_manifest_lees($pad);
        if ($def === null) { $fouten[] = ['bestand' => basename($pad), 'fout' => $fout]; continue; }
        $ok[basename($pad, '.json')] = $def;
    }
    return $c = [$ok, $fouten];
}

function modules_alle() {
    static $c = null;
    if ($c !== null) return $c;
    return $c = modules_ingebouwd() + modules_extern()[0];
}

function module_def($id) {
    if (!is_string($id)) return null;
    $b = modules_ingebouwd();
    if (isset($b[$id])) return $b[$id];
    return modules_extern()[0][$id] ?? null;
}

function modules_groepen_alle() {
    $g = modules_groepen();
    foreach (modules_extern()[0] as $m) {
        if (!isset($g[$m['groep']]) && $m['groep_naam'] !== null) $g[$m['groep']] = ['titel' => $m['groep_naam'], 'basis' => '', 'extra' => true];
    }
    return $g;
}

function modules_ingesteld($vers = false) {
    static $c = null;
    if ($vers) $c = null;
    if ($c !== null) return $c;
    $d = read_json(modules_pad(), []);
    $c = [];
    if (is_array($d) && is_array($d['aan'] ?? null)) {
        foreach ($d['aan'] as $id => $v) if (is_bool($v)) $c[(string)$id] = $v;
    }
    return $c;
}

// Is this part on? An unknown id counts as off, so a typo or a missing module file never opens anything by accident.
function module_aan($id) {
    $def = module_def($id);
    if ($def === null) return false;
    $s = modules_ingesteld();
    return array_key_exists($id, $s) ? $s[$id] : !empty($def['standaard']);
}

// The state of all parts as a JSON object for the page scripts (const MODULES = ...).
function modules_js() {
    $o = [];
    foreach (modules_alle() as $id => $m) $o[$id] = module_aan($id);
    return json_encode((object)$o, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}

// The dashboard buttons of the parts that are on, for one card (optional ones only; the fixed buttons are in index.php).
function module_dashboard_knoppen($groep) {
    $h = '';
    foreach (modules_alle() as $id => $m) {
        if ($m['groep'] !== $groep || !module_aan($id)) continue;
        foreach ($m['knoppen'] as $k) {
            $h .= '        <a class="sub-btn" href="' . htmlspecialchars($k['href'], ENT_QUOTES) . '">' . htmlspecialchars($k['label'], ENT_QUOTES) . "</a>\n";
        }
    }
    return $h;
}

function module_dashboard_extra_kaarten() {
    $h = '';
    foreach (modules_groepen_alle() as $gid => $g) {
        if (empty($g['extra'])) continue;
        $knoppen = module_dashboard_knoppen($gid);
        if ($knoppen === '') continue;
        $h .= "    <div class=\"category-card\">\n      <h3>" . htmlspecialchars($g['titel'], ENT_QUOTES) . "</h3>\n      <div class=\"sub-buttons\">\n" . $knoppen . "      </div>\n    </div>\n\n";
    }
    return $h;
}

// Saves the choices. Unknown ids in the file are kept; only real changes go into the log.
function modules_opslaan(array $nieuw, $door) {
    $oud = [];
    foreach (modules_alle() as $id => $m) $oud[$id] = module_aan($id);
    $map = modules_ingesteld();
    $wijz = [];
    foreach ($oud as $id => $was) {
        $wordt = array_key_exists($id, $nieuw) ? (bool)$nieuw[$id] : $was;
        $map[$id] = $wordt;
        if ($wordt !== $was) $wijz[] = ['module' => $id, 'aan' => $wordt];
    }
    if (!write_json(modules_pad(), ['versie' => 1, 'aan' => $map])) return null;
    modules_ingesteld(true);
    if ($wijz) {
        $log = read_json(modules_log_pad(), []);
        if (!is_array($log)) $log = [];
        array_unshift($log, ['tijd' => (int)round(microtime(true) * 1000), 'door' => (string)$door, 'wijzigingen' => $wijz]);
        write_json(modules_log_pad(), array_slice($log, 0, MODULES_LOG_MAX));
    }
    return $wijz;
}

function modules_tijd($ms) {
    try {
        $d = new DateTime('@' . intdiv((int)$ms, 1000));
        $d->setTimezone(new DateTimeZone(defined('MAIL_TIMEZONE') ? MAIL_TIMEZONE : 'Europe/Amsterdam'));
        return $d->format('Y-m-d H:i');
    } catch (Exception $e) {
        return '';
    }
}

function modules_status() {
    $mods = [];
    foreach (modules_alle() as $id => $m) {
        $mods[] = ['id' => $id, 'groep' => $m['groep'], 'naam' => $m['naam'], 'uitleg' => $m['uitleg'],
                   'aan' => module_aan($id), 'standaard' => !empty($m['standaard']), 'bron' => $m['bron']];
    }
    $groepen = [];
    foreach (modules_groepen_alle() as $gid => $g) $groepen[] = ['id' => $gid, 'titel' => $g['titel'], 'basis' => $g['basis']];
    $log = read_json(modules_log_pad(), []);
    return ['groepen' => $groepen, 'modules' => $mods, 'fouten' => modules_extern()[1], 'log' => array_slice(is_array($log) ? $log : [], 0, 10)];
}

// A tidy page (in the style of the portal) for "part is off" and "IT only".
function modules_pagina_melding($titel, $tekst, $hint = '', $it_knop = false) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES); };
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title><?= $e($titel) ?> — <?= $e(DISTRICT_NAME) ?></title>
<link rel="stylesheet" href="style.css.php" />
</head>
<body>
<?php if (!empty($_SESSION['user_id'])) include __DIR__ . '/partials/topbar.php'; ?>
<div class="container">
  <div class="card" style="max-width:560px; margin:40px auto;">
    <h3 style="margin-top:0;"><?= $e($titel) ?></h3>
    <p><?= $e($tekst) ?></p>
    <?php if ($hint !== ''): ?><p style="color:var(--grey); font-size:13px;"><?= $e($hint) ?></p><?php endif; ?>
    <p style="margin-bottom:0;">
      <a class="btn-primary" href="index.php">Back to the dashboard</a>
      <?php if ($it_knop): ?><a style="margin-left:14px;" href="it_settings.php">Go to IT Settings</a><?php endif; ?>
    </p>
  </div>
</div>
</body>
</html>
<?php
    exit;
}

// Guards: one line at the top of a page or API. Page: tidy 403 page; API: JSON with 403 and the module id.
function module_blok_pagina($id) {
    $def = module_def($id);
    $vasteIt = !empty($_SESSION['user_id']) && function_exists('heeft_vaste_it') && heeft_vaste_it() && !is_demo_gebruiker();
    modules_pagina_melding('This part is switched off', sprintf('The part “%s” has been switched off for this district.', $def ? $def['naam'] : (string)$id), 'IT can switch it back on under IT Settings.', $vasteIt);
}

function module_blok_api($id) {
    if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
    respond(['error' => 'This part is switched off for this district.', 'module' => (string)$id], 403);
}

function module_bewaak_pagina($id) {
    if (!module_aan($id)) module_blok_pagina($id);
}

function module_bewaak_api($id) {
    if (!module_aan($id)) module_blok_api($id);
}

// For an API with mixed actions: action => module (or "a|b" = either may be on; a trailing * is a prefix).
function module_bewaak_acties(array $kaart) {
    $actie = (string)($_GET['action'] ?? '');
    $mods = $kaart[$actie] ?? null;
    if ($mods === null) {
        foreach ($kaart as $patroon => $m) {
            $p = (string)$patroon;
            if ($p !== '*' && substr($p, -1) === '*' && strncmp($actie, substr($p, 0, -1), strlen($p) - 1) === 0) { $mods = $m; break; }
        }
    }
    if ($mods === null) return;
    $ids = explode('|', $mods);
    foreach ($ids as $id) if (module_aan($id)) return;
    module_blok_api($ids[0]);
}
