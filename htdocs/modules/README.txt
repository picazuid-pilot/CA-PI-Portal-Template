MODULES: switch parts of the portal on or off
=============================================

For IT only (permanent IT administrators).

Switching on and off
--------------------
Open "IT Settings" on the dashboard (on the Members and IT Settings card). All optional parts are
listed there with a checkbox. Tick or untick and click Save. A part that is off disappears from the
dashboard and from the tabs and can no longer be opened; its data is kept. Switch the part back on
later and everything is there again. Everything is on by default.

Adding a loose part (module)
----------------------------
A new part thought of later arrives on the server as loose files:
  1. The pages and APIs of the part go in the normal portal folder (next to index.php).
  2. The module file goes in this folder: modules/<id>.json.
The part then shows up in IT Settings with a checkbox, OFF by default. Only when IT ticks it and
saves do its buttons appear on the dashboard.

The module file (modules/<id>.json), example:

  {
    "id": "example",
    "groep": "locaties",
    "naam": { "nl": "Voorbeeld", "en": "Example" },
    "uitleg": { "nl": "Wat dit onderdeel doet, in een zin.", "en": "What this part does, in one sentence." },
    "standaard": false,
    "knoppen": [ { "label": { "nl": "Voorbeeld", "en": "Example" }, "href": "example.php" } ]
  }

Rules:
  - id: lowercase letters, digits and _ (2 to 30 characters). The file name is the id plus .json.
    The id must not equal that of a built-in part.
  - groep: the dashboard card: locaties, drukwerk, planning, financien, drive or leden.
    A new group is allowed too: then also give "groep_naam"; it gets its own card.
  - naam, uitleg and the button labels may be plain text or { "nl": ..., "en": ... }.
  - knoppen: at most 4. The link (href) is a .php file in the portal folder, optionally with ?tab=...
  - standaard: true if the part should be on right away (otherwise off).
A module file that is not valid is skipped; IT Settings shows which file and why.

For whoever writes the pages of a new part
------------------------------------------
At the top of the page (right after the line with config.php):
  require_once __DIR__ . '/lib_modules.php';
  module_bewaak_pagina('example');
and at the top of an API:
  require_once __DIR__ . '/lib_modules.php';
  module_bewaak_api('example');
That way the part is really closed when it is off, even if someone knows the link.
