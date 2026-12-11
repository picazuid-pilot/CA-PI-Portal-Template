<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
// Staat het onderdeel uit (IT-Instellingen), dan werkt deze API niet.
module_bewaak_api('reserveren');
require_once __DIR__ . '/lib_reserveringen.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$action = $_GET['action'] ?? '';
$beheerRollen = ['admin', 'coordinator_drukwerk'];
const RESERVERING_MAX_DAGEN = 31;      // één reservering mag maximaal zo lang duren
const RESERVERING_MAX_ACTIEF_PER_LID = 20;
const RESERVERING_MAX_VOORUIT_DAGEN = 400;

function promo_items() {
    $items = read_json(DATA_DIR . '/drukwerk/voorraad.json', []);
    return array_values(array_filter($items, fn($i) => ($i['hoofdcategorie'] ?? 'drukwerk') === 'promotie'));
}

switch ($action) {

    // Lijst van actieve reserveringen die nog niet voorbij zijn (+ de promotiemiddelen zelf).
    case 'reserveringen_list': {
        $vandaag = date('Y-m-d');
        $ik = $_SESSION['user_id'] ?? '';
        $beheer = heeft_rol($beheerRollen);
        $lijst = [];
        foreach (reserveringen_actief() as $r) {
            if ($r['datumTot'] < $vandaag) continue;
            $r['kanAnnuleren'] = $beheer || ($r['userId'] ?? '') === $ik;
            unset($r['userId']); // e-mailadres van de reserveerder hoeft niet naar iedereen
            $lijst[] = $r;
        }
        $items = array_map(fn($i) => ['id' => $i['id'], 'naam' => $i['naam'], 'aantal' => (int)$i['huidigeVoorraad'], 'eenheid' => $i['eenheid'] ?? 'stuks', 'notitie' => $i['notitie'] ?? ''], promo_items());
        respond(['reserveringen' => $lijst, 'items' => $items]);
        break;
    }

    case 'reservering_create': {
        $in = json_input();
        $uid = $_SESSION['user_id'] ?? '';
        if ($uid === '' || $uid === DEMO_ACCOUNT_ID) respond(['error' => 'Niet beschikbaar voor dit account.'], 403);
        if (!rate_limit_toegestaan('reservering:' . $uid, 30, 3600)) respond(['error' => 'Te veel reserveringen in korte tijd; probeer het later opnieuw.'], 429);

        $itemId = (string)($in['itemId'] ?? '');
        $item = null;
        foreach (promo_items() as $i) { if ($i['id'] === $itemId) { $item = $i; break; } }
        if (!$item) respond(['error' => 'Dit promotiemiddel bestaat niet (of is niet reserveerbaar).'], 404);

        $van = (string)($in['datumVan'] ?? ''); $tot = (string)($in['datumTot'] ?? $van);
        if (!reservering_datum_geldig($van) || !reservering_datum_geldig($tot)) respond(['error' => 'Kies een geldige begin- en einddatum.'], 400);
        if ($tot < $van) respond(['error' => 'De einddatum kan niet voor de begindatum liggen.'], 400);
        if ($van < date('Y-m-d')) respond(['error' => 'Je kunt niet in het verleden reserveren.'], 400);
        $dagen = (int)((strtotime($tot) - strtotime($van)) / 86400) + 1;
        if ($dagen > RESERVERING_MAX_DAGEN) respond(['error' => 'Een reservering mag maximaal ' . RESERVERING_MAX_DAGEN . ' dagen duren.'], 400);
        if ($van > date('Y-m-d', strtotime('+' . RESERVERING_MAX_VOORUIT_DAGEN . ' days'))) respond(['error' => 'Zo ver vooruit kun je nog niet reserveren.'], 400);
        $aantal = (int)($in['aantal'] ?? 1);
        if ($aantal < 1) respond(['error' => 'Kies een aantal van minimaal 1.'], 400);
        $totaal = (int)$item['huidigeVoorraad'];
        if ($aantal > $totaal) respond(['error' => 'Er zijn maar ' . $totaal . ' van dit item.'], 400);
        $doel = mb_substr(trim(strip_tags((string)($in['doel'] ?? ''))), 0, 200);
        if ($doel === '') respond(['error' => 'Vul in waarvoor je het gebruikt (bijv. naam van het evenement).'], 400);

        // Lock: controleren en schrijven moet één geheel zijn, anders kunnen
        // twee gelijktijdige reserveringen samen toch te veel claimen.
        $lock = fopen(reserveringen_dir() . '/.lock', 'c');
        flock($lock, LOCK_EX);
        $actief = reserveringen_actief();
        $eigen = 0;
        foreach ($actief as $r) { if ($r['userId'] === $uid) $eigen++; }
        // Per dag in de gevraagde periode de bezetting optellen; het drukste moment bepaalt wat vrij is.
        $druk = 0;
        for ($d = new DateTime($van), $eind = new DateTime($tot); $d <= $eind; $d->modify('+1 day')) {
            $dag = $d->format('Y-m-d'); $som = 0;
            foreach ($actief as $r) if ($r['itemId'] === $itemId && $r['datumVan'] <= $dag && $r['datumTot'] >= $dag) $som += (int)$r['aantal'];
            $druk = max($druk, $som);
        }
        $vrij = $totaal - $druk;
        if ($eigen >= RESERVERING_MAX_ACTIEF_PER_LID) { flock($lock, LOCK_UN); respond(['error' => 'Je hebt al ' . RESERVERING_MAX_ACTIEF_PER_LID . ' actieve reserveringen.'], 400); }
        if ($aantal > $vrij) { flock($lock, LOCK_UN); respond(['error' => $vrij > 0 ? 'In die periode is nog maar ' . $vrij . ' beschikbaar.' : 'In die periode is alles al gereserveerd.'], 409); }
        $id = uuid();
        $r = [
            'id' => $id, 'itemId' => $itemId, 'itemNaam' => $item['naam'], 'aantal' => $aantal,
            'datumVan' => $van, 'datumTot' => $tot, 'doel' => $doel,
            'userId' => $uid, 'naam' => $_SESSION['user_name'] ?? $uid,
            'status' => 'actief', 'createdAt' => time() * 1000,
        ];
        write_json(reservering_pad($id), $r);
        flock($lock, LOCK_UN);
        notify_role('coordinator_drukwerk', 'Nieuwe reservering: ' . $item['naam'], ($r['naam']) . ' reserveert ' . $aantal . 'x ' . $item['naam'] . ' van ' . $van . ' t/m ' . $tot . ' (' . $doel . ').', 'voorlichting.php');
        unset($r['userId']);
        respond(['reservering' => $r], 201);
        break;
    }

    case 'reservering_annuleren': {
        $id = (string)(json_input()['id'] ?? ($_GET['id'] ?? ''));
        $r = read_json(reservering_pad($id), null);
        if (!$r || ($r['status'] ?? '') !== 'actief') respond(['error' => 'Reservering niet gevonden.'], 404);
        $uid = $_SESSION['user_id'] ?? '';
        if (!heeft_rol($beheerRollen) && ($r['userId'] ?? '') !== $uid) respond(['error' => 'Je kunt alleen je eigen reservering annuleren.'], 403);
        $r['status'] = 'geannuleerd'; $r['geannuleerdOp'] = time() * 1000; $r['geannuleerdDoor'] = $uid;
        write_json(reservering_pad($id), $r);
        if (($r['userId'] ?? '') !== $uid) {
            notify([$r['userId']], 'Reservering geannuleerd', 'Je reservering van ' . $r['aantal'] . 'x ' . $r['itemNaam'] . ' (' . $r['datumVan'] . ' t/m ' . $r['datumTot'] . ') is geannuleerd door de beheerder.', 'voorlichting.php', false);
        }
        respond(['geannuleerd' => true]);
        break;
    }

    default:
        respond(['error' => 'Onbekende actie.'], 400);
}
