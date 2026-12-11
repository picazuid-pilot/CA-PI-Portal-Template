MODULES: onderdelen van het portaal aan of uit zetten
=====================================================

Alleen voor IT (vaste IT-beheerders).

Aan en uit zetten
-----------------
Open op het dashboard "IT-Instellingen" (op de kaart Leden en IT-Instellingen). Daar staan alle
optionele onderdelen met een vinkje. Vink aan of uit en klik op Opslaan. Een onderdeel dat uit staat,
verdwijnt van het dashboard en uit de tabbladen en is ook niet meer te openen; de gegevens blijven
bewaard. Zet je het onderdeel later weer aan, dan staat alles er weer. Alles staat standaard aan.

Een los onderdeel (module) toevoegen
------------------------------------
Een nieuw onderdeel dat later is bedacht, komt als losse bestanden naar de server:
  1. De pagina's en API's van het onderdeel komen in de gewone portaalmap (naast index.php).
  2. Het modulebestand komt in deze map: modules/<id>.json.
Het onderdeel verschijnt daarna in IT-Instellingen met een vinkje, standaard UIT. Pas als IT het
aanvinkt en opslaat, komen de knoppen op het dashboard.

Het modulebestand (modules/<id>.json), voorbeeld:

  {
    "id": "voorbeeld",
    "groep": "locaties",
    "naam": { "nl": "Voorbeeld", "en": "Example" },
    "uitleg": { "nl": "Wat dit onderdeel doet, in een zin.", "en": "What this part does, in one sentence." },
    "standaard": false,
    "knoppen": [ { "label": { "nl": "Voorbeeld", "en": "Example" }, "href": "voorbeeld.php" } ]
  }

Regels:
  - id: kleine letters, cijfers en _ (2 tot 30 tekens). De bestandsnaam is het id plus .json.
    Het id mag niet gelijk zijn aan dat van een ingebouwd onderdeel.
  - groep: de kaart op het dashboard: locaties, drukwerk, planning, financien, drive of leden.
    Een nieuwe groep mag ook: geef dan ook "groep_naam" mee; er komt dan een eigen kaart.
  - naam, uitleg en de labels van de knoppen mogen gewone tekst zijn of { "nl": ..., "en": ... }.
  - knoppen: hoogstens 4. De link (href) is een .php-bestand in de portaalmap, eventueel met ?tab=...
  - standaard: true als het onderdeel meteen aan moet staan (anders uit).
Een modulebestand dat niet klopt wordt overgeslagen; IT-Instellingen laat zien welk bestand en waarom.

Voor wie de pagina's van een nieuw onderdeel schrijft
-----------------------------------------------------
Zet bovenaan de pagina (direct na de regel met config.php):
  require_once __DIR__ . '/lib_modules.php';
  module_bewaak_pagina('voorbeeld');
en bovenaan een API:
  require_once __DIR__ . '/lib_modules.php';
  module_bewaak_api('voorbeeld');
Zo is het onderdeel echt dicht als het uit staat, ook als iemand de link kent.
