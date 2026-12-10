<?php
// Required 6th Tradition sentence per language, verbatim as the C.A. Print Checker tests it
// (source: picazuid-pilot/CA-Drukwerk-Checker, i18n.py, only the languages whose sentence is marked as verified).
// More languages follow once the official sentence is known: add them here, or in district.php use
// define('FLYER_TRADITIEZINNEN', ['fr' => ['naam' => 'Français', 'zin' => '…']]);
// Do not invent or translate the sentence yourself: the checker tests against the official text.
return [
    'nl' => ['naam' => 'Nederlands', 'zin' => 'In de geest van de 6de Traditie is C.A. niet verbonden aan kerken, sekten, politieke of hulpverlenende instanties.'],
    'en' => ['naam' => 'English', 'zin' => 'In the spirit of Tradition Six, C.A. is not allied with any sect, denomination, politics, organisation or institution.'],
];
