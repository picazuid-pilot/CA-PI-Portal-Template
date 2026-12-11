<?php
// API of the IT Settings: read and save the state of the parts. Permanent IT only (not temporary IT).
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_login();
if (!heeft_vaste_it() || is_demo_gebruiker()) respond(['error' => 'Only permanent IT administrators may view and change the IT Settings.'], 403);

$action = $_GET['action'] ?? '';

switch ($action) {

    case 'lijst': {
        respond(modules_status());
        break;
    }

    case 'opslaan': {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            respond(['error' => 'Use POST to save.'], 405);
        }
        $in = json_input();
        $aan = $in['aan'] ?? null;
        if (!is_array($aan)) respond(['error' => 'Invalid data: expected a list of modules with on/off.'], 400);
        $nieuw = [];
        foreach ($aan as $id => $waarde) {
            if (module_def((string)$id) === null) respond(['error' => sprintf('Unknown module: %s', (string)$id)], 400);
            if (!is_bool($waarde)) respond(['error' => 'Invalid data: expected a list of modules with on/off.'], 400);
            $nieuw[(string)$id] = $waarde;
        }
        $wijz = modules_opslaan($nieuw, $_SESSION['user_name'] ?? '');
        if ($wijz === null) respond(['error' => 'Saving failed.'], 500);
        respond(['ok' => true, 'wijzigingen' => $wijz] + modules_status());
        break;
    }

    default:
        respond(['error' => 'Unknown action.'], 400);
}
