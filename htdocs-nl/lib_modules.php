<?php
// Modules: onderdelen van het portaal aan of uit zetten. Ingebouwde onderdelen staan standaard aan; losse onderdelen komen als modules/<id>.json (zie modules/README.txt) en staan standaard uit. De keuzes staan in data/modules.json.

const MODULES_LOG_MAX = 200;
const MODULES_TAAL = 'nl';

function modules_pad()     { return DATA_DIR . '/modules.json'; }
function modules_log_pad() { return DATA_DIR . '/modules_log.json'; }
function modules_map_pad() { return __DIR__ . '/modules'; }

// De kaarten van het dashboard, in volgorde. basis = wat altijd aan staat (alleen informatie voor de IT-pagina).
function modules_groepen() {
    return [
        'locaties'  => ['titel' => '📍 PI Locaties',  'basis' => 'Klantenbestand, Nieuwe locatie'],
        'drukwerk'  => ['titel' => '📦 Drukwerk',  'basis' => 'Voorraad, Aanvragen, Pakketten'],
        'planning'  => ['titel' => '📅 Planning & Agenda',  'basis' => 'Gezamenlijke agenda, Voorlichting'],
        'financien' => ['titel' => '💶 Financiën', 'basis' => 'Overzicht, Declaraties en aanvragen, Boekhouding, Balans, Bijlagen'],
        'drive'     => ['titel' => '💾 Drive-database',     'basis' => 'Bestanden, Notulen & Agenda\'s'],
        'leden'     => ['titel' => '👥 Leden en IT-Instellingen',     'basis' => 'Profielen, Comité service rollen, Ledenbeheer, IT-Instellingen'],
    ];
}

// De tien optionele ingebouwde onderdelen: id => groep, naam, uitleg en de knop(pen) op het dashboard. Staan standaard allemaal aan.
function modules_ingebouwd() {
    static $m = null;
    if ($m !== null) return $m;
    $maak = function ($groep, $naam, $uitleg, $href) {
        return ['groep' => $groep, 'groep_naam' => null, 'naam' => $naam, 'uitleg' => $uitleg, 'standaard' => true, 'bron' => 'ingebouwd',
                'knoppen' => [['label' => $naam, 'href' => $href]]];
    };
    $loc = 'locaties.php'; $drk = 'drukwerk.php'; $voor = 'voorlichting.php'; $fin = 'financien.php';
    return $m = [
        'bulk'                => $maak('locaties',  'Bulk-import',                'Meerdere locaties tegelijk uit een CSV-bestand importeren.',                $loc . '?tab=bulk'),
        'campagnes'           => $maak('locaties',  'Campagnes',           'Campagnes met deelnemers en goedkeuring, plus e-mail bouwen, social plannen, de flyer-editor en campagnestatistieken.',           $loc . '?tab=campagnes'),
        'targets'             => $maak('locaties',  'Targets',             'Maandelijkse targets voor de commissie, met opdracht, bijlagen, herinneringen en items in de agenda.',             $loc . '?tab=targets'),
        'ideeen'              => $maak('locaties',  'Ideeontwikkeling',              'Campagne-ideeën verzamelen en uitwerken, met vervolgacties. Werkt ook zonder Targets.',              $loc . '?tab=campagne_ideeen'),
        'bestellingen'        => $maak('drukwerk',  'Bestellingen',        'Drukwerk bij leveranciers bestellen, de bestelling goedkeuren en volgen.',        $drk . '?tab=bestellingen'),
        'leveranciers'        => $maak('drukwerk',  'Leveranciers & prijzen',        'Leveranciers en hun prijzen per product, om te vergelijken bij het bestellen.',        $drk . '?tab=leveranciers'),
        'todo'                => $maak('planning',  'To-Do',                'Taken bijhouden en toewijzen aan leden, met een melding aan wie de taak krijgt.',                $voor . '?tab=todo'),
        'reserveren'          => $maak('planning',  'Reserveren',          'Promotiemiddelen (banners, tafelkleden, roll-ups) reserveren; reserveringen staan ook in de Gezamenlijke agenda.',          $voor . '?tab=reserveren'),
        'doorverkopen'        => $maak('financien', 'Doorverkopen',        'Doorverkopen aan relaties bijhouden (openstaand en afgehandeld), met relatiebeheer en CSV-export.',        $fin . '?tab=posten'),
        'gezamenlijke_inkoop' => $maak('financien', 'Gezamenlijke inkoop', 'Samen met andere districten inkopen: bijdragen en aankopen worden automatisch boekingen in de boekhouding.', $fin . '?tab=reroutes'),
    ];
}

// Een tekst mag een gewone tekst zijn of {nl, en}; we pakken de taal van dit portaal.
function modules_manifest_tekst($v, $max) {
    if (is_array($v)) $v = $v[MODULES_TAAL] ?? ($v['nl'] ?? ($v['en'] ?? ''));
    if (!is_string($v)) return null;
    $v = trim(preg_replace('/\s+/u', ' ', $v));
    if ($v === '' || mb_strlen($v) > $max) return null;
    return $v;
}

// Leest een los modulebestand (modules/<id>.json) en controleert het streng. Geeft [definitie, null] of [null, foutmelding].
function modules_manifest_lees($pad) {
    $bestand = basename($pad);
    $d = json_decode((string)@file_get_contents($pad), true);
    if (!is_array($d)) return [null, 'is geen geldig JSON-bestand'];
    $id = $d['id'] ?? '';
    if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{1,29}$/', $id)) return [null, 'id ontbreekt of is ongeldig (alleen kleine letters, cijfers en _; 2 tot 30 tekens)'];
    if (isset(modules_ingebouwd()[$id])) return [null, 'dit id is al in gebruik door een ingebouwd onderdeel'];
    if ($bestand !== $id . '.json') return [null, 'de bestandsnaam moet gelijk zijn aan het id (id.json)'];
    $groep = $d['groep'] ?? '';
    if (!is_string($groep) || !preg_match('/^[a-z][a-z0-9_]{1,19}$/', $groep)) return [null, 'groep ontbreekt of is ongeldig; voor een nieuwe groep is ook groep_naam nodig'];
    $groepNaam = null;
    if (!isset(modules_groepen()[$groep])) {
        $groepNaam = modules_manifest_tekst($d['groep_naam'] ?? null, 40);
        if ($groepNaam === null) return [null, 'groep ontbreekt of is ongeldig; voor een nieuwe groep is ook groep_naam nodig'];
    }
    $naam = modules_manifest_tekst($d['naam'] ?? null, 60);
    if ($naam === null) return [null, 'naam ontbreekt of is te lang (maximaal 60 tekens)'];
    $uitleg = isset($d['uitleg']) ? (modules_manifest_tekst($d['uitleg'], 300) ?? '') : '';
    $knoppen = [];
    foreach (array_slice(is_array($d['knoppen'] ?? null) ? $d['knoppen'] : [], 0, 4) as $k) {
        $label = is_array($k) ? modules_manifest_tekst($k['label'] ?? null, 40) : null;
        $href = (is_array($k) && is_string($k['href'] ?? null)) ? $k['href'] : '';
        if ($label === null || !preg_match('/^[A-Za-z0-9_\-]+\.php(\?[A-Za-z0-9_=&%.\-]*)?$/', $href)) return [null, 'een knop heeft een ongeldig label of een ongeldige link (alleen een .php-bestand in dezelfde map)'];
        $knoppen[] = ['label' => $label, 'href' => $href];
    }
    return [['groep' => $groep, 'groep_naam' => $groepNaam, 'naam' => $naam, 'uitleg' => $uitleg,
             'standaard' => (($d['standaard'] ?? false) === true), 'bron' => 'los', 'knoppen' => $knoppen], null];
}

// Alle losse modulebestanden, eenmalig per aanvraag ingelezen. Ongeldige bestanden worden overgeslagen en gemeld op de IT-pagina.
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

// Staat dit onderdeel aan? Een onbekend id telt als uit, zodat een typfout of een ontbrekend modulebestand nooit per ongeluk iets openzet.
function module_aan($id) {
    $def = module_def($id);
    if ($def === null) return false;
    $s = modules_ingesteld();
    return array_key_exists($id, $s) ? $s[$id] : !empty($def['standaard']);
}

// De stand van alle onderdelen als JSON-object voor de pagina-scripts (const MODULES = ...).
function modules_js() {
    $o = [];
    foreach (modules_alle() as $id => $m) $o[$id] = module_aan($id);
    return json_encode((object)$o, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}

// De dashboardknoppen van de onderdelen die aan staan, voor één kaart (alleen de optionele; de vaste knoppen staan in index.php).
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

// Slaat de keuzes op. Onbekende ids uit het bestand blijven bewaard; alleen echte wijzigingen komen in het logboek.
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

// Een nette pagina (met de stijl van het portaal) voor "onderdeel staat uit" en "alleen voor IT".
function modules_pagina_melding($titel, $tekst, $hint = '', $it_knop = false) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES); };
    ?><!DOCTYPE html>
<html lang="nl">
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
      <a class="btn-primary" href="index.php">Naar het dashboard</a>
      <?php if ($it_knop): ?><a style="margin-left:14px;" href="it_instellingen.php">Naar IT-Instellingen</a><?php endif; ?>
    </p>
  </div>
</div>
</body>
</html>
<?php
    exit;
}

// Bewakers: één regel bovenaan een pagina of API. Pagina: nette 403-pagina; API: JSON met 403 en het id van de module.
function module_blok_pagina($id) {
    $def = module_def($id);
    $vasteIt = !empty($_SESSION['user_id']) && function_exists('heeft_vaste_it') && heeft_vaste_it() && !is_demo_gebruiker();
    modules_pagina_melding('Dit onderdeel staat uit', sprintf('Het onderdeel “%s” is voor dit district uitgezet.', $def ? $def['naam'] : (string)$id), 'IT kan het weer aanzetten bij IT-Instellingen.', $vasteIt);
}

function module_blok_api($id) {
    if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
    respond(['error' => 'Dit onderdeel staat uit voor dit district.', 'module' => (string)$id], 403);
}

function module_bewaak_pagina($id) {
    if (!module_aan($id)) module_blok_pagina($id);
}

function module_bewaak_api($id) {
    if (!module_aan($id)) module_blok_api($id);
}

// Voor een API met gemengde acties: actie => module (of "a|b" = één van beide mag aan staan; een * aan het eind is een voorvoegsel).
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
