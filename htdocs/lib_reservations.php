<?php
/**
 * Reservations of promotional items (fixed accessories from the stock,
 * main category 'promotie'). One file per reservation in
 * data/reserveringen/. Used by api_reservations.php, api_outreach.php
 * (calendar) and api_print.php (clean-up when an item is deleted).
 */

function reserveringen_dir() {
    $d = DATA_DIR . '/reserveringen';
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}
function reservering_pad($id) {
    return reserveringen_dir() . '/' . preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$id) . '.json';
}
/** All active reservations (cancelled ones are skipped), sorted by start date. */
function reserveringen_actief() {
    $out = [];
    foreach (glob(reserveringen_dir() . '/*.json') ?: [] as $f) {
        $r = read_json($f, null);
        if (!$r || ($r['status'] ?? '') !== 'actief') continue;
        $out[] = $r;
    }
    usort($out, fn($a, $b) => strcmp($a['datumVan'] . $a['id'], $b['datumVan'] . $b['id']));
    return $out;
}
function reservering_datum_geldig($d) {
    $dt = DateTime::createFromFormat('Y-m-d', (string)$d);
    return $dt && $dt->format('Y-m-d') === $d;
}
/** Deletes all reservations of a stock item (when the item is deleted). */
function reserveringen_van_item_wissen($itemId) {
    foreach (glob(reserveringen_dir() . '/*.json') ?: [] as $f) {
        $r = read_json($f, null);
        if ($r && ($r['itemId'] ?? '') === $itemId) @unlink($f);
    }
}
/** Every day of a reservation as a date string (max. 62, for the calendar). */
function reservering_dagen($r) {
    $dagen = [];
    $d = new DateTime($r['datumVan']); $eind = new DateTime($r['datumTot']);
    for ($i = 0; $d <= $eind && $i < 62; $i++, $d->modify('+1 day')) $dagen[] = $d->format('Y-m-d');
    return $dagen;
}
