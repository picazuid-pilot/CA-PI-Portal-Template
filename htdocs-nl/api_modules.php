<?php
// API van de IT-Instellingen: de stand van de onderdelen lezen en opslaan. Alleen voor vaste IT (niet voor tijdelijke IT).
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_login();
if (!heeft_vaste_it() || is_demo_gebruiker()) respond(['error' => 'Alleen vaste IT-beheerders mogen de IT-Instellingen bekijken en wijzigen.'], 403);

$action = $_GET['action'] ?? '';

switch ($action) {

    case 'lijst': {
        respond(modules_status());
        break;
    }

    case 'opslaan': {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            respond(['error' => 'Gebruik POST om op te slaan.'], 405);
        }
        $in = json_input();
        $aan = $in['aan'] ?? null;
        if (!is_array($aan)) respond(['error' => 'Ongeldige gegevens: verwacht een lijst met module en aan/uit.'], 400);
        $nieuw = [];
        foreach ($aan as $id => $waarde) {
            if (module_def((string)$id) === null) respond(['error' => sprintf('Onbekende module: %s', (string)$id)], 400);
            if (!is_bool($waarde)) respond(['error' => 'Ongeldige gegevens: verwacht een lijst met module en aan/uit.'], 400);
            $nieuw[(string)$id] = $waarde;
        }
        $wijz = modules_opslaan($nieuw, $_SESSION['user_name'] ?? '');
        if ($wijz === null) respond(['error' => 'Opslaan mislukt.'], 500);
        respond(['ok' => true, 'wijzigingen' => $wijz] + modules_status());
        break;
    }

    default:
        respond(['error' => 'Onbekende actie.'], 400);
}
