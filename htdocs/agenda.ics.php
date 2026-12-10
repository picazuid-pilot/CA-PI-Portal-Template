<?php
/**
 * iCal feed of the shared calendar, to subscribe to from Thunderbird,
 * Google Calendar, Apple Calendar or Outlook (read-only).
 *
 * Access uses a personal token in the URL (?token=...), because calendar
 * apps cannot log in. The token belongs to one member and only works as
 * long as that member exists. Created/renewed via
 * api_outreach.php?action=agenda_abonnement.
 */
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_monthly_targets.php';

$token = (string)($_GET['token'] ?? '');
$gebruikerId = null;
if ($token !== '') {
    foreach (read_json(DATA_DIR . '/agenda_tokens.json', []) as $t) {
        if (isset($t['token']) && hash_equals($t['token'], $token)) { $gebruikerId = $t['userId'] ?? null; break; }
    }
}
$bestaat = false;
if ($gebruikerId !== null) {
    foreach (read_json(DATA_DIR . '/users.json', []) as $u) {
        if (($u['id'] ?? '') === $gebruikerId) { $bestaat = true; break; }
    }
}
if (!$bestaat) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Invalid or revoked calendar link. Get a new link in the portal.';
    exit;
}

// The session is not needed here; releasing it prevents the feed from
// blocking this member's other requests.
session_write_close();

function ics_tekst($s) {
    $s = str_replace('\\', '\\\\', (string)$s);
    $s = str_replace([';', ','], ['\\;', '\\,'], $s);
    return str_replace(["\r\n", "\n", "\r"], '\\n', $s);
}
// RFC 5545: lines longer than 75 bytes are folded (continuation line starts with a space).
function ics_regel($regel) {
    $uit = '';
    $max = 75;
    while (strlen($regel) > $max) {
        $stuk = substr($regel, 0, $max);
        // Do not cut in the middle of a UTF-8 character.
        while ($stuk !== '' && (ord($regel[strlen($stuk)]) & 0xC0) === 0x80) $stuk = substr($stuk, 0, -1);
        $uit .= $stuk . "\r\n ";
        $regel = substr($regel, strlen($stuk));
        // Continuation lines start with a space, which counts toward the 75 bytes.
        $max = 74;
    }
    return $uit . $regel . "\r\n";
}

$typeLabels = [
    'maandtarget' => 'Monthly target',
    'voorlichting' => 'Outreach', 'evenement' => 'Event',
    'district_vergadering' => 'District meeting', 'area_vergadering' => 'Area meeting', 'overig' => 'Other',
];
$tz = new DateTimeZone(date_default_timezone_get());
$utc = new DateTimeZone('UTC');
$nu = gmdate('Ymd\THis\Z');
$host = $_SERVER['HTTP_HOST'] ?? 'portal';

$uit = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//PI Work Portal//Shared calendar//EN\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\n";
$uit .= ics_regel('X-WR-CALNAME:' . ics_tekst('PI Calendar — ' . DISTRICT_NAME));
$uit .= "REFRESH-INTERVAL;VALUE=DURATION:PT1H\r\nX-PUBLISHED-TTL:PT1H\r\n";

foreach (glob(DATA_DIR . '/agenda/*.json') as $file) {
    $a = read_json($file, null);
    if (!$a || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $a['datum'] ?? '')) continue;

    $uit .= "BEGIN:VEVENT\r\n";
    $uit .= ics_regel('UID:' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $a['id'] ?? basename($file, '.json')) . '@' . $host);
    $uit .= 'DTSTAMP:' . $nu . "\r\n";

    if (preg_match('/^\d{1,2}:\d{2}$/', $a['tijd'] ?? '')) {
        // With a time: converted to UTC so every calendar app shows the correct clock time. Duration: 1 hour.
        $start = DateTime::createFromFormat('Y-m-d H:i', $a['datum'] . ' ' . $a['tijd'], $tz);
        if ($start) {
            $eind = (clone $start)->modify('+1 hour');
            $uit .= 'DTSTART:' . $start->setTimezone($utc)->format('Ymd\THis\Z') . "\r\n";
            $uit .= 'DTEND:' . $eind->setTimezone($utc)->format('Ymd\THis\Z') . "\r\n";
        }
    } else {
        // Without a time: all-day event.
        $dag = DateTime::createFromFormat('Y-m-d', $a['datum'], $utc);
        $uit .= 'DTSTART;VALUE=DATE:' . $dag->format('Ymd') . "\r\n";
        $uit .= 'DTEND;VALUE=DATE:' . $dag->modify('+1 day')->format('Ymd') . "\r\n";
    }

    $uit .= ics_regel('SUMMARY:' . ics_tekst($a['titel'] ?? 'Agenda item'));
    if (($a['locatie'] ?? '') !== '') $uit .= ics_regel('LOCATION:' . ics_tekst($a['locatie']));
    if (($a['omschrijving'] ?? '') !== '') $uit .= ics_regel('DESCRIPTION:' . ics_tekst($a['omschrijving']));
    $uit .= ics_regel('CATEGORIES:' . ics_tekst($typeLabels[$a['type'] ?? 'overig'] ?? 'Other'));
    $uit .= "END:VEVENT\r\n";
}
// Monthly targets: one multi-day all-day event per target (first through last day of the month). DTEND is exclusive, so the day after.
// TRANSPARENT: a monthly target does not mark your calendar as busy.
foreach (maandtargets_agenda_items() as $mt) {
    $van = DateTime::createFromFormat('Y-m-d', $mt['datum'], $utc);
    $tot = DateTime::createFromFormat('Y-m-d', $mt['datumTot'], $utc);
    if (!$van || !$tot || $tot < $van) continue;
    $uit .= "BEGIN:VEVENT\r\n";
    $uit .= ics_regel('UID:' . $mt['id'] . '@' . $host);
    $uit .= 'DTSTAMP:' . $nu . "\r\n";
    $uit .= 'DTSTART;VALUE=DATE:' . $van->format('Ymd') . "\r\n";
    $uit .= 'DTEND;VALUE=DATE:' . $tot->modify('+1 day')->format('Ymd') . "\r\n";
    $uit .= ics_regel('SUMMARY:' . ics_tekst($mt['titel']));
    $beschrijving = $mt['omschrijving'] . ($mt['tekst'] !== '' ? "\n\n" . $mt['tekst'] : '') . "\n\n" . APP_URL . '/locations.php?tab=targets';
    $uit .= ics_regel('DESCRIPTION:' . ics_tekst($beschrijving));
    $uit .= "TRANSP:TRANSPARENT\r\n";
    $uit .= ics_regel('CATEGORIES:' . ics_tekst($typeLabels['maandtarget']));
    $uit .= "END:VEVENT\r\n";
}
$uit .= "END:VCALENDAR\r\n";

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: inline; filename="pi-agenda.ics"');
header('Cache-Control: no-cache');
echo $uit;
