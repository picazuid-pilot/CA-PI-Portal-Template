<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
// When the part is switched off (IT Settings), this API does not work.
module_bewaak_api('reserveren');
require_once __DIR__ . '/lib_reservations.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$action = $_GET['action'] ?? '';
$beheerRollen = ['admin', 'coordinator_distribution'];
const RESERVERING_MAX_DAGEN = 31;      // one reservation may last at most this long
const RESERVERING_MAX_ACTIEF_PER_LID = 20;
const RESERVERING_MAX_VOORUIT_DAGEN = 400;

function promo_items() {
    $items = read_json(DATA_DIR . '/drukwerk/voorraad.json', []);
    return array_values(array_filter($items, fn($i) => ($i['hoofdcategorie'] ?? 'drukwerk') === 'promotie'));
}

switch ($action) {

    // List of active reservations that are not over yet (+ the promotional items themselves).
    case 'reserveringen_list': {
        $vandaag = date('Y-m-d');
        $ik = $_SESSION['user_id'] ?? '';
        $beheer = heeft_rol($beheerRollen);
        $lijst = [];
        foreach (reserveringen_actief() as $r) {
            if ($r['datumTot'] < $vandaag) continue;
            $r['kanAnnuleren'] = $beheer || ($r['userId'] ?? '') === $ik;
            unset($r['userId']); // the reserver's email address does not need to go to everyone
            $lijst[] = $r;
        }
        $items = array_map(fn($i) => ['id' => $i['id'], 'naam' => $i['naam'], 'aantal' => (int)$i['huidigeVoorraad'], 'eenheid' => $i['eenheid'] ?? 'stuks', 'notitie' => $i['notitie'] ?? ''], promo_items());
        respond(['reserveringen' => $lijst, 'items' => $items]);
        break;
    }

    case 'reservering_create': {
        $in = json_input();
        $uid = $_SESSION['user_id'] ?? '';
        if ($uid === '' || $uid === DEMO_ACCOUNT_ID) respond(['error' => 'Not available for this account.'], 403);
        if (!rate_limit_toegestaan('reservering:' . $uid, 30, 3600)) respond(['error' => 'Too many reservations in a short time; please try again later.'], 429);

        $itemId = (string)($in['itemId'] ?? '');
        $item = null;
        foreach (promo_items() as $i) { if ($i['id'] === $itemId) { $item = $i; break; } }
        if (!$item) respond(['error' => 'This promotional item does not exist (or cannot be reserved).'], 404);

        $van = (string)($in['datumVan'] ?? ''); $tot = (string)($in['datumTot'] ?? $van);
        if (!reservering_datum_geldig($van) || !reservering_datum_geldig($tot)) respond(['error' => 'Choose a valid start and end date.'], 400);
        if ($tot < $van) respond(['error' => 'The end date cannot be before the start date.'], 400);
        if ($van < date('Y-m-d')) respond(['error' => 'You cannot reserve in the past.'], 400);
        $dagen = (int)((strtotime($tot) - strtotime($van)) / 86400) + 1;
        if ($dagen > RESERVERING_MAX_DAGEN) respond(['error' => 'A reservation may last at most ' . RESERVERING_MAX_DAGEN . ' days.'], 400);
        if ($van > date('Y-m-d', strtotime('+' . RESERVERING_MAX_VOORUIT_DAGEN . ' days'))) respond(['error' => 'You cannot reserve that far ahead yet.'], 400);
        $aantal = (int)($in['aantal'] ?? 1);
        if ($aantal < 1) respond(['error' => 'Choose a quantity of at least 1.'], 400);
        $totaal = (int)$item['huidigeVoorraad'];
        if ($aantal > $totaal) respond(['error' => 'There are only ' . $totaal . ' of this item.'], 400);
        $doel = mb_substr(trim(strip_tags((string)($in['doel'] ?? ''))), 0, 200);
        if ($doel === '') respond(['error' => 'Fill in what you will use it for (e.g. the name of the event).'], 400);

        // Lock: checking and writing must be one unit, otherwise two simultaneous
        // reservations could together claim too much.
        $lock = fopen(reserveringen_dir() . '/.lock', 'c');
        flock($lock, LOCK_EX);
        $actief = reserveringen_actief();
        $eigen = 0;
        foreach ($actief as $r) { if ($r['userId'] === $uid) $eigen++; }
        // Add up the occupancy per day in the requested period; the busiest day decides what is free.
        $druk = 0;
        for ($d = new DateTime($van), $eind = new DateTime($tot); $d <= $eind; $d->modify('+1 day')) {
            $dag = $d->format('Y-m-d'); $som = 0;
            foreach ($actief as $r) if ($r['itemId'] === $itemId && $r['datumVan'] <= $dag && $r['datumTot'] >= $dag) $som += (int)$r['aantal'];
            $druk = max($druk, $som);
        }
        $vrij = $totaal - $druk;
        if ($eigen >= RESERVERING_MAX_ACTIEF_PER_LID) { flock($lock, LOCK_UN); respond(['error' => 'You already have ' . RESERVERING_MAX_ACTIEF_PER_LID . ' active reservations.'], 400); }
        if ($aantal > $vrij) { flock($lock, LOCK_UN); respond(['error' => $vrij > 0 ? 'Only ' . $vrij . ' still available in that period.' : 'Everything is already reserved in that period.'], 409); }
        $id = uuid();
        $r = [
            'id' => $id, 'itemId' => $itemId, 'itemNaam' => $item['naam'], 'aantal' => $aantal,
            'datumVan' => $van, 'datumTot' => $tot, 'doel' => $doel,
            'userId' => $uid, 'naam' => $_SESSION['user_name'] ?? $uid,
            'status' => 'actief', 'createdAt' => time() * 1000,
        ];
        write_json(reservering_pad($id), $r);
        flock($lock, LOCK_UN);
        notify_role('coordinator_distribution', 'New reservation: ' . $item['naam'], ($r['naam']) . ' reserves ' . $aantal . 'x ' . $item['naam'] . ' from ' . $van . ' to ' . $tot . ' (' . $doel . ').', 'outreach.php');
        unset($r['userId']);
        respond(['reservering' => $r], 201);
        break;
    }

    case 'reservering_annuleren': {
        $id = (string)(json_input()['id'] ?? ($_GET['id'] ?? ''));
        $r = read_json(reservering_pad($id), null);
        if (!$r || ($r['status'] ?? '') !== 'actief') respond(['error' => 'Reservation not found.'], 404);
        $uid = $_SESSION['user_id'] ?? '';
        if (!heeft_rol($beheerRollen) && ($r['userId'] ?? '') !== $uid) respond(['error' => 'You can only cancel your own reservation.'], 403);
        $r['status'] = 'geannuleerd'; $r['geannuleerdOp'] = time() * 1000; $r['geannuleerdDoor'] = $uid;
        write_json(reservering_pad($id), $r);
        if (($r['userId'] ?? '') !== $uid) {
            notify([$r['userId']], 'Reservation cancelled', 'Your reservation of ' . $r['aantal'] . 'x ' . $r['itemNaam'] . ' (' . $r['datumVan'] . ' to ' . $r['datumTot'] . ') was cancelled by the administrator.', 'outreach.php', false);
        }
        respond(['geannuleerd' => true]);
        break;
    }

    default:
        respond(['error' => 'Unknown action.'], 400);
}
