<?php
/**
 * Reserveringen van promotiemiddelen (vaste accessoires uit de voorraad,
 * hoofdcategorie 'promotie'). Eén bestand per reservering in
 * data/reserveringen/. Gebruikt door api_reserveringen.php, api_voorlichting.php
 * (agenda) en api_drukwerk.php (opruimen bij verwijderen van een item).
 */

function reserveringen_dir() {
    $d = DATA_DIR . '/reserveringen';
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}
function reservering_pad($id) {
    return reserveringen_dir() . '/' . preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$id) . '.json';
}
/** Alle actieve reserveringen (geannuleerde zijn weg), gesorteerd op startdatum. */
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
/** Verwijdert alle reserveringen van een voorraaditem (bij verwijderen van het item). */
function reserveringen_van_item_wissen($itemId) {
    foreach (glob(reserveringen_dir() . '/*.json') ?: [] as $f) {
        $r = read_json($f, null);
        if ($r && ($r['itemId'] ?? '') === $itemId) @unlink($f);
    }
}
/** Elke dag van een reservering als los datumstring (max. 62, voor de kalender). */
function reservering_dagen($r) {
    $dagen = [];
    $d = new DateTime($r['datumVan']); $eind = new DateTime($r['datumTot']);
    for ($i = 0; $d <= $eind && $i < 62; $i++, $d->modify('+1 day')) $dagen[] = $d->format('Y-m-d');
    return $dagen;
}
