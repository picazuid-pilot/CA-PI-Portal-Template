<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$isCoordinator = heeft_rol(['admin', 'coordinator_voorlichting']);
$eigenUserId = $_SESSION['user_id'];
?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Planning &amp; Agenda — <?= htmlspecialchars(DISTRICT_NAME) ?></title>
<link rel="stylesheet" href="style.css.php" />
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;700&display=swap" rel="stylesheet">
<link href="vendor/maplibre-gl.css" rel="stylesheet" />
<script src="vendor/maplibre-gl.js"></script>
</head>
<body>
<?php include __DIR__ . '/partials/topbar.php'; ?>

<div class="container">

  <div class="toolbar">
    <div style="display:flex; gap:6px;">
      <button class="secondary" onclick="toonView('agenda')">Gezamenlijke agenda</button>
      <button class="secondary" onclick="toonView('voorlichting')">Voorlichting</button>
      <?php if (module_aan('reserveren')): ?><button class="secondary" onclick="toonView('reserveren')">Reserveren</button><?php endif; ?>
      <?php if (module_aan('todo')): ?><button class="secondary" onclick="toonView('todo')">To-Do</button><?php endif; ?>
    </div>
    <div class="right" id="voorlichting-acties" style="display:none;">
      <button class="secondary" onclick="kopieerExterneLink()">🔗 Kopieer externe aanvraaglink</button>
      <button class="primary" onclick="openAanvraagForm()">+ Voorlichting aanvragen</button>
    </div>
    <div class="right" id="agenda-acties">
      <button class="secondary" onclick="openAbonnement()">🔔 Abonneer op agenda</button>
      <?php if (heeft_rol(['admin'])): ?><button class="secondary" onclick="openInstellingenForm()">⚙️ Instellingen</button><?php endif; ?>
      <button class="primary" onclick="openAgendaForm()">+ Agendapunt toevoegen</button>
    </div>
    <div class="right" id="todo-acties" style="display:none;">
      <button class="primary" onclick="openTodoForm()">+ Taak toevoegen</button>
    </div>
  </div>

  <!-- ===== To-Do ===== -->
  <div id="view-todo" class="card" style="display:none;">
    <strong>To-Do</strong>
    <div id="todo-lijst" style="margin-top:12px;"></div>
  </div>

  <!-- ===== Modal: taak toevoegen/bewerken ===== -->
  <div id="modal-todo" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-todo')">
    <div class="modal">
      <button class="modal-close" onclick="sluitModal('modal-todo')">✕</button>
      <h2 id="todo-titel-kop">Taak toevoegen</h2>
      <label>Titel</label><input id="td-titel" />
      <label>Omschrijving (optioneel)</label><textarea id="td-omschrijving" rows="2"></textarea>
      <label>Deadline (optioneel)</label><input id="td-deadline" type="date" style="max-width:200px;" />
      <label>Toewijzen aan (optioneel — leeg = open taak)</label>
      <div id="td-toegewezen-lijst"></div>
      <div style="margin-top:14px; text-align:right;">
        <button class="primary" onclick="todoOpslaan()">Opslaan</button>
      </div>
    </div>
  </div>

  <!-- ===== Reserveren van promotiemiddelen ===== -->
  <div id="view-reserveren" class="card" style="display:none;">
    <strong>Promotiemiddelen reserveren</strong>
    <p style="font-size:13px; color:var(--grey); margin:6px 0 12px;">Banners, tafelkleden, roll-ups en ander vast materiaal uit de voorraad. Iedereen kan reserveren; een reservering verschijnt in de Gezamenlijke agenda zodat ook anderen zien wat er al vergeven is.</p>
    <div class="form-grid">
      <div><label>Wat wil je reserveren?</label><select id="rs-item"></select></div>
      <div><label>Aantal</label><input id="rs-aantal" type="number" min="1" value="1" /></div>
      <div><label>Vanaf</label><input id="rs-van" type="date" /></div>
      <div><label>Tot en met</label><input id="rs-tot" type="date" /></div>
    </div>
    <label>Waarvoor gebruik je het?</label>
    <input id="rs-doel" maxlength="200" placeholder="bijv. Informatiemarkt Breda" />
    <div id="rs-info" style="font-size:12.5px; color:var(--grey); margin-top:6px;"></div>
    <div style="margin-top:10px;"><button class="primary" onclick="reserveringMaken()">Reserveren</button></div>
    <h3 style="margin:22px 0 6px; font-size:15px;">Komende reserveringen</h3>
    <div id="rs-lijst"></div>
  </div>

  <!-- ===== Gezamenlijke agenda ===== -->
  <div id="view-agenda" class="card">
    <div class="toolbar" style="margin-bottom:0;">
      <strong>Gezamenlijke agenda</strong>
      <div class="right">
        <button class="secondary" id="btn-kalenderweergave" onclick="wisselAgendaWeergave('kalender')">📅 Kalender</button>
        <button class="secondary" id="btn-lijstweergave" onclick="wisselAgendaWeergave('lijst')">☰ Lijst</button>
      </div>
    </div>

    <div id="agenda-kalender" style="margin-top:12px;">
      <div class="toolbar" style="margin-bottom:10px;">
        <div style="display:flex; align-items:center; gap:10px;">
          <button class="secondary" onclick="kalenderMaandWijzig(-1)">‹</button>
          <strong id="kalender-maand-label" style="min-width:150px; text-align:center;"></strong>
          <button class="secondary" onclick="kalenderMaandWijzig(1)">›</button>
        </div>
        <button class="secondary" onclick="kalenderNaarVandaag()">Vandaag</button>
      </div>
      <div id="kalender-grid"></div>
      <div id="kalender-legenda" style="display:flex; flex-wrap:wrap; gap:10px 16px; margin-top:14px; font-size:12px; color:var(--grey);"></div>
      <div id="kalender-maand-strook" style="display:flex; gap:10px; overflow-x:auto; margin-top:14px; padding-bottom:6px;"></div>
    </div>

    <div id="agenda-lijst" style="display:none;"></div>
  </div>

  <!-- ===== Modal: abonneren op de agenda ===== -->
  <div id="modal-abonnement" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-abonnement')">
    <div class="modal" style="max-width:600px;">
      <button class="modal-close" onclick="sluitModal('modal-abonnement')">✕</button>
      <h2>Abonneer op de agenda</h2>
      <p style="font-size:13.5px; color:var(--grey); margin-top:0;">
        Zo verschijnen alle agendapunten automatisch in je eigen agenda-app (alleen-lezen; wijzigingen in het portaal komen vanzelf mee, meestal binnen een paar uur).
      </p>
      <label>Jouw persoonlijke agenda-link</label>
      <div style="display:flex; gap:6px;">
        <input id="abo-url" readonly onclick="this.select()" />
        <button class="secondary" onclick="kopieerAbonnementLink()">Kopieer</button>
      </div>
      <div id="abo-status" style="font-size:12px; color:var(--grey); margin-top:4px; min-height:16px;"></div>
      <p style="font-size:13px; margin:14px 0 4px;"><strong>Toevoegen in je agenda-app:</strong></p>
      <ul style="font-size:13px; margin:0; padding-left:18px; line-height:1.6;">
        <li><strong>Thunderbird:</strong> Agenda → rechtsklik in de agendalijst → <em>Nieuwe agenda…</em> → <em>Op het netwerk</em> → <em>iCalendar (ICS)</em> → plak de link.</li>
        <li><strong>Google Agenda (computer):</strong> <em>Andere agenda's</em> → <em>+</em> → <em>Via URL</em> → plak de link. (Google ververst zelf, dat kan tot een dag duren.)</li>
        <li><strong>iPhone/Mac:</strong> Instellingen → Agenda → Accounts → <em>Account toevoegen</em> → <em>Overig</em> → <em>Agenda-abonnement</em> → plak de link.</li>
        <li><strong>Outlook:</strong> <em>Agenda toevoegen</em> → <em>Abonneren vanaf web</em> → plak de link.</li>
      </ul>
      <p style="font-size:12px; color:var(--grey); margin:12px 0 0;">
        Deel deze link niet: wie hem heeft kan de agenda lezen. Is hij toch uitgelekt? Maak dan een nieuwe aan; de oude werkt dan meteen niet meer.
      </p>
      <div style="margin-top:12px; text-align:right;">
        <button class="secondary" style="color:#c9432f; border-color:#c9432f;" onclick="nieuweAbonnementLink()">Nieuwe link genereren</button>
      </div>
    </div>
  </div>

  <!-- ===== Modal: dagdetail in kalenderweergave ===== -->
  <div id="modal-dag-detail" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-dag-detail')">
    <div class="modal" style="max-width:500px;">
      <button class="modal-close" onclick="sluitModal('modal-dag-detail')">✕</button>
      <h2 id="dd-titel">Agendapunten</h2>
      <div id="dd-inhoud"></div>
    </div>
  </div>

  <!-- ===== Voorlichting (sub-tabs: aankomend + aanvragen) ===== -->
  <div id="view-voorlichting" class="card" style="display:none;">
    <div class="toolbar" style="margin-bottom:12px;">
      <div style="display:flex; gap:6px;">
        <button class="secondary" onclick="toonVoorlichtingSubView('aankomend')">Aankomende voorlichtingen</button>
        <button class="secondary" onclick="toonVoorlichtingSubView('aanvragen')">Alle aanvragen</button>
      </div>
    </div>

    <div id="subview-aankomend">
      <div class="toolbar" style="margin-bottom:8px;">
        <span></span>
        <button class="secondary" id="btn-kaart-toggle" onclick="toggleVoorlichtingKaart()">🗺️ Toon kaart</button>
      </div>
      <div id="voorlichting-kaart" style="display:none; height:220px; border-radius:8px; overflow:hidden; margin-bottom:12px;"></div>
      <div id="aankomend-lijst"></div>
    </div>

    <div id="subview-aanvragen" style="display:none;">
      <table>
        <thead><tr><th></th><th>Instantie</th><th>Aanvrager</th><th>Gewenste datum</th><th>Status</th><th></th></tr></thead>
        <tbody id="aanvragen-body"><tr><td colspan="6">Laden…</td></tr></tbody>
      </table>
    </div>
  </div>

</div>

<!-- ===== Modal: voorlichting-detailoverzicht (klik op aankomende voorlichting) ===== -->
<div id="modal-voorlichting-detail" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-voorlichting-detail')">
  <div class="modal" style="max-width:560px;">
    <button class="modal-close" onclick="sluitModal('modal-voorlichting-detail')">✕</button>
    <h2 id="vld-titel">Voorlichting</h2>
    <div id="vld-inhoud"></div>
  </div>
</div>

<!-- ===== Modal: aanvraag detail / inplannen ===== -->
<div id="modal-aanvraag-detail" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-aanvraag-detail')">
  <div class="modal" style="max-width:640px;">
    <button class="modal-close" onclick="sluitModal('modal-aanvraag-detail')">✕</button>
    <h2 id="detail-titel">Voorlichtingsaanvraag</h2>
    <div id="detail-info" style="font-size:13.5px; color:var(--grey); margin-bottom:14px;"></div>

    <div id="detail-acties-open">
      <div class="toolbar" style="margin-bottom:10px;">
        <button class="secondary" onclick="oproepVersturen()">📣 Oproep versturen naar alle leden</button>
        <a id="whatsapp-link" href="#" target="_blank" rel="noopener" class="btn-primary" style="display:none;">📱 Open in WhatsApp</a>
        <button class="secondary" style="color:#c9432f; border-color:#c9432f;" onclick="toonAfwijzenForm()">Afwijzen</button>
      </div>
      <div id="aanmeldingen-lijst" style="margin-bottom:14px;"></div>

      <div id="afwijzen-form" style="display:none; background:var(--primary-light-95); border-radius:8px; padding:12px; margin-bottom:14px;">
        <label>Reden (optioneel, gaat mee naar de aanvrager)</label>
        <textarea id="afwijzen-opmerking" rows="2"></textarea>
        <div style="text-align:right; margin-top:8px;"><button class="primary" onclick="aanvraagAfwijzen()">Bevestig afwijzen</button></div>
      </div>

      <div id="inplan-sectie">
        <h3 style="color:var(--primary); margin:18px 0 8px;">Definitief inplannen</h3>
        <label>Adres (straat, huisnummer, postcode, plaats) <a href="#" onclick="openMapsVoorInplan(); return false;" style="margin-left:6px; font-weight:normal;">📍 Open in Maps</a></label>
        <input id="ip-adres" placeholder="voor de kaart en routebeschrijving" />
        <div class="form-grid">
          <div><label>Datum</label><input id="ip-datum" type="date" /></div>
          <div><label>Tijd</label><input id="ip-tijd" type="time" /></div>
          <div><label>Duur (minuten)</label><input id="ip-duur" type="number" min="15" step="15" value="60" /></div>
          <div><label>Contactpersoon instantie</label><input id="ip-contactpersoon" /></div>
          <div><label>Telefoon</label><input id="ip-telefoon" /></div>
          <div><label>E-mail</label><input id="ip-email" /></div>
        </div>
        <label>Welke PI-leden geven de voorlichting?</label>
        <div id="ip-leden-lijst"></div>
        <div style="display:flex; gap:6px; margin-top:6px;">
          <input id="ip-lid-overig" placeholder="Ander lid (naam, niet uit aanmeldingen)" style="flex:1;" />
          <button class="secondary" onclick="voegOverigLidToe()">+ Toevoegen</button>
        </div>
        <label>Opmerking (optioneel)</label><textarea id="ip-opmerking" rows="2"></textarea>
        <div style="margin-top:14px; text-align:right;">
          <button class="primary" onclick="aanvraagInplannen()">Definitief inplannen &amp; agenda bijwerken</button>
        </div>
      </div>
    </div>

    <div id="detail-acties-lid" style="display:none;">
      <p style="color:var(--grey); font-size:13.5px;">Er is een oproep verstuurd voor deze voorlichting. Wil je meedoen?</p>
      <button class="primary" id="btn-aanmelden" onclick="aanmelden()">Ik meld me aan</button>
      <button class="secondary" id="btn-afmelden" onclick="afmelden()" style="display:none;">Ik meld me af</button>
    </div>

    <div id="detail-ingepland" style="display:none;"></div>
  </div>
</div>

<!-- ===== Modal: voorlichting aanvragen (intern) ===== -->
<div id="modal-aanvraag-nieuw" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-aanvraag-nieuw')">
  <div class="modal">
    <button class="modal-close" onclick="sluitModal('modal-aanvraag-nieuw')">✕</button>
    <h2>Voorlichting aanvragen</h2>
    <label>Naam instantie</label><input id="na-instelling" />
    <label>Adres (straat, huisnummer, postcode, plaats)</label><input id="na-adres" placeholder="voor de kaart en routebeschrijving" />
    <label>Contactpersoon</label><input id="na-contactpersoon" />
    <div class="form-grid">
      <div><label>E-mail</label><input id="na-email" type="email" /></div>
      <div><label>Telefoon</label><input id="na-telefoon" /></div>
    </div>
    <div class="form-grid">
      <div><label>Gewenste datum</label><input id="na-datum" type="date" /></div>
      <div><label>Gewenste tijd</label><input id="na-tijd" type="time" /></div>
    </div>
    <label>Verwacht aantal deelnemers</label><input id="na-aantal" type="number" min="1" style="max-width:200px;" />
    <label>Toelichting</label><textarea id="na-toelichting" rows="2"></textarea>
    <div style="margin-top:14px; text-align:right;">
      <button class="primary" onclick="nieuweAanvraagOpslaan()">Aanvraag indienen</button>
    </div>
  </div>
</div>

<!-- ===== Modal: agendapunt toevoegen ===== -->
<div id="modal-agenda" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-agenda')">
  <div class="modal">
    <button class="modal-close" onclick="sluitModal('modal-agenda')">✕</button>
    <h2>Agendapunt toevoegen</h2>
    <label>Titel</label><input id="ag-titel" />
    <label>Type</label>
    <select id="ag-type">
      <option value="evenement">Evenement</option>
      <option value="district_vergadering">District-vergadering</option>
      <option value="area_vergadering">Area-vergadering</option>
      <option value="overig">Overig</option>
    </select>
    <div class="form-grid">
      <div><label>Datum</label><input id="ag-datum" type="date" /></div>
      <div><label>Tijd (optioneel)</label><input id="ag-tijd" type="time" /></div>
    </div>
    <label>Locatie</label><input id="ag-locatie" />
    <label>Omschrijving</label><textarea id="ag-omschrijving" rows="2"></textarea>
    <div style="margin-top:14px; text-align:right;">
      <button class="primary" onclick="agendaOpslaan()">Toevoegen</button>
    </div>
  </div>
</div>

<!-- ===== Modal: instellingen (alleen IT) ===== -->
<div id="modal-instellingen" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-instellingen')">
  <div class="modal">
    <button class="modal-close" onclick="sluitModal('modal-instellingen')">✕</button>
    <h2>Instellingen — Planning &amp; Agenda</h2>
    <label>Tijdweergave</label>
    <div class="checkbox-row"><input type="radio" name="is-tijdformaat" id="is-tijd-24" value="24" style="width:auto;" /><label style="margin:0;">24-uurs (bijv. 14:30)</label></div>
    <div class="checkbox-row"><input type="radio" name="is-tijdformaat" id="is-tijd-12" value="12" style="width:auto;" /><label style="margin:0;">12-uurs met AM/PM (bijv. 2:30 PM)</label></div>
    <label style="margin-top:10px;">Datumvolgorde</label>
    <select id="is-datumformaat">
      <option value="dmy">Dag-maand-jaar (bijv. 12-09-2026)</option>
      <option value="mdy">Maand-dag-jaar (bijv. 09-12-2026)</option>
      <option value="ymd">Jaar-maand-dag (bijv. 2026-09-12)</option>
    </select>
    <p style="font-size:11.5px; color:var(--grey); margin-top:6px;">Geldt voor alle leden en overal in het portaal — dit is een instelling voor het hele district, niet persoonlijk.</p>
    <div style="margin-top:14px; text-align:right;">
      <button class="primary" onclick="instellingenOpslaan()">Opslaan</button>
    </div>
  </div>
</div>

<script>
const isCoordinator = <?= $isCoordinator ? 'true' : 'false' ?>;
const eigenUserId = <?= json_encode($eigenUserId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
let aanvragenData = [];
let huidigeDetailAanvraag = null;
let tijdformaat24 = true;
let datumformaatVolgorde = 'dmy'; // 'dmy' | 'mdy' | 'ymd'

const NL_MAANDEN = ['januari','februari','maart','april','mei','juni','juli','augustus','september','oktober','november','december'];
const NL_MAANDEN_KORT = ['jan','feb','mrt','apr','mei','jun','jul','aug','sep','okt','nov','dec'];
const NL_DAGEN = ['zondag','maandag','dinsdag','woensdag','donderdag','vrijdag','zaterdag'];
const NL_DAGEN_KORT = ['zo','ma','di','wo','do','vr','za'];

// Vervangt overal in dit bestand new Date(x).toLocaleDateString('nl-NL', {...})
// — zelfde opties-vorm (month/weekday/year), maar houdt rekening met de
// gekozen dag-maand-jaar-volgorde uit de instellingen. Zonder opties
// geeft dit een puur numerieke datum in die volgorde (bijv. 12-09-2026).
function formatDatum(input, opts = {}) {
  const d = input instanceof Date ? input : new Date(input);
  if (isNaN(d.getTime())) return '';
  const dagNr = d.getDate();
  const jaar = d.getFullYear();
  const maandNaam = opts.month === 'long' ? NL_MAANDEN[d.getMonth()] : (opts.month === 'short' ? NL_MAANDEN_KORT[d.getMonth()] : null);
  const weekdagNaam = opts.weekday === 'long' ? NL_DAGEN[d.getDay()] : (opts.weekday === 'short' ? NL_DAGEN_KORT[d.getDay()] : null);

  if (!maandNaam) {
    const dd = String(dagNr).padStart(2, '0');
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    if (datumformaatVolgorde === 'mdy') return `${mm}-${dd}-${jaar}`;
    if (datumformaatVolgorde === 'ymd') return `${jaar}-${mm}-${dd}`;
    return `${dd}-${mm}-${jaar}`;
  }

  const kern = datumformaatVolgorde === 'mdy'
    ? (opts.year ? `${maandNaam} ${dagNr}, ${jaar}` : `${maandNaam} ${dagNr}`)
    : (opts.year ? `${dagNr} ${maandNaam} ${jaar}` : `${dagNr} ${maandNaam}`);
  return weekdagNaam ? `${weekdagNaam} ${kern}` : kern;
}

function formatTijd(tijd) {
  if (!tijd) return '';
  if (tijdformaat24) return tijd;
  const delen = tijd.split(':');
  let u = parseInt(delen[0], 10);
  const m = delen[1] || '00';
  if (isNaN(u)) return tijd;
  const ampm = u >= 12 ? 'PM' : 'AM';
  u = u % 12; if (u === 0) u = 12;
  return `${u}:${m} ${ampm}`;
}

async function laadInstellingen() {
  const res = await fetch('api_leden.php?action=instellingen_get', { cache: 'no-store' });
  const data = await res.json();
  tijdformaat24 = (data.instellingen.tijdformaat || '24') === '24';
  datumformaatVolgorde = data.instellingen.datumformaat || 'dmy';
}

function openInstellingenForm() {
  document.getElementById(tijdformaat24 ? 'is-tijd-24' : 'is-tijd-12').checked = true;
  document.getElementById('is-datumformaat').value = datumformaatVolgorde;
  document.getElementById('modal-instellingen').style.display = 'flex';
}

async function instellingenOpslaan() {
  const tijdformaat = document.querySelector('input[name="is-tijdformaat"]:checked')?.value || '24';
  const datumformaat = document.getElementById('is-datumformaat').value;
  await fetch('api_leden.php?action=instellingen_bijwerken', {
    method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ tijdformaat, datumformaat }),
  });
  tijdformaat24 = tijdformaat === '24';
  datumformaatVolgorde = datumformaat;
  sluitModal('modal-instellingen');
  // Alle datum-/tijdweergaves opnieuw renderen met het nieuwe formaat.
  renderAankomendeVoorlichtingen();
  laadAanvragen();
  renderAgendaLijst();
  renderKalender();
  renderTodos();
}

// Welke onderdelen aan staan (IT-Instellingen). Het tabblad van een uitgezet onderdeel valt terug op de Gezamenlijke agenda.
const MODULES = <?= modules_js() ?>;
const VIEW_MODULE = { todo: 'todo', reserveren: 'reserveren' };
function toonView(v) {
  if (VIEW_MODULE[v] && !MODULES[VIEW_MODULE[v]]) v = 'agenda';
  ['agenda', 'voorlichting', 'todo', 'reserveren'].forEach(x => document.getElementById('view-' + x).style.display = x === v ? '' : 'none');
  if (v === 'reserveren') laadReserveringen();
  document.getElementById('agenda-acties').style.display = v === 'agenda' ? 'flex' : 'none';
  document.getElementById('voorlichting-acties').style.display = v === 'voorlichting' ? 'flex' : 'none';
  document.getElementById('todo-acties').style.display = v === 'todo' ? 'flex' : 'none';
}
function toonVoorlichtingSubView(v) {
  ['aankomend', 'aanvragen'].forEach(x => document.getElementById('subview-' + x).style.display = x === v ? '' : 'none');
}
function sluitModal(id) { document.getElementById(id).style.display = 'none'; }

// ---- Agenda-abonnement (iCal-link) ------------------------------------------

async function haalAbonnementLink(nieuw) {
  const res = await fetch('api_voorlichting.php?action=agenda_abonnement', {
    method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ nieuw: !!nieuw }),
  });
  const data = await res.json();
  if (!res.ok) { alert(data.error || 'Link ophalen mislukt.'); return false; }
  document.getElementById('abo-url').value = data.url;
  document.getElementById('abo-status').textContent = '';
  return true;
}
async function openAbonnement() {
  if (await haalAbonnementLink(false)) document.getElementById('modal-abonnement').style.display = 'flex';
}
async function nieuweAbonnementLink() {
  if (!confirm('Een nieuwe link maken? De oude link werkt dan niet meer; je moet de agenda-app dan opnieuw koppelen met de nieuwe link.')) return;
  if (await haalAbonnementLink(true)) document.getElementById('abo-status').textContent = '✓ Nieuwe link aangemaakt.';
}
async function kopieerAbonnementLink() {
  const input = document.getElementById('abo-url');
  try { await navigator.clipboard.writeText(input.value); document.getElementById('abo-status').textContent = '✓ Gekopieerd.'; }
  catch (e) { input.select(); document.getElementById('abo-status').textContent = 'Selecteer de link en kopieer met Ctrl+C.'; }
}
function escapeHtml(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }

function kopieerExterneLink() {
  const link = window.location.origin + window.location.pathname.replace(/voorlichting\.php$/, '') + 'extern_bestellen.php';
  navigator.clipboard.writeText(link).then(
    () => alert('Link gekopieerd naar klembord:\n' + link),
    () => prompt('Kon niet automatisch kopiëren — kopieer deze link handmatig:', link)
  );
}

// ---- Aanvragen ----------------------------------------------------

async function laadAanvragen() {
  const res = await fetch('api_voorlichting.php?action=aanvraag_list', { cache: 'no-store' });
  const data = await res.json();
  aanvragenData = data.aanvragen;
  const statusBadge = { open: 'geel', ingepland: 'groen', afgewezen: 'rood' };

  document.getElementById('aanvragen-body').innerHTML = aanvragenData.map(a => `
    <tr onclick="openDetail(${escapeHtml(JSON.stringify(a.id))})">
      <td>${a.extern ? '<span class="badge grijs">extern</span>' : ''}</td>
      <td>${escapeHtml(a.instellingNaam)}</td>
      <td>${escapeHtml(a.aanvragerNaam || (a.contactpersoon || '—'))}</td>
      <td>${escapeHtml(a.gewensteDatum || '—')}${a.gewensteTijd ? ' om ' + formatTijd(a.gewensteTijd) : ''}</td>
      <td><span class="badge ${statusBadge[a.status]}">${a.status}</span>${a.oproepVerstuurd && a.status === 'open' ? ' <span class="badge geel">oproep verstuurd</span>' : ''}</td>
      <td>${isCoordinator ? `<button class="secondary" onclick="event.stopPropagation(); aanvraagVerwijderen('${a.id}')">✕</button>` : ''}</td>
    </tr>`).join('') || '<tr><td colspan="6">Nog geen aanvragen.</td></tr>';

  renderAankomendeVoorlichtingen();
}

let voorlichtingKaart = null;
let voorlichtingKaartGeladen = false;

async function toggleVoorlichtingKaart() {
  const container = document.getElementById('voorlichting-kaart');
  const zichtbaar = container.style.display !== 'none';
  container.style.display = zichtbaar ? 'none' : 'block';
  document.getElementById('btn-kaart-toggle').textContent = zichtbaar ? '🗺️ Toon kaart' : '🗺️ Verberg kaart';
  if (!zichtbaar && !voorlichtingKaartGeladen) {
    voorlichtingKaartGeladen = true;
    await laadVoorlichtingKaart();
  } else if (!zichtbaar && voorlichtingKaart) {
    setTimeout(() => voorlichtingKaart.resize(), 50); // container was display:none, MapLibre moet even herberekenen
  }
}

async function laadVoorlichtingKaart() {
  voorlichtingKaart = new maplibregl.Map({
    container: 'voorlichting-kaart',
    style: '<?= MAP_STYLE_URL ?>',
    center: [<?= MAP_CENTER_LNG ?>, <?= MAP_CENTER_LAT ?>],
    zoom: <?= MAP_ZOOM ?>,
  });
  voorlichtingKaart.addControl(new maplibregl.NavigationControl(), 'top-right');

  const vandaag = new Date().toISOString().slice(0, 10);
  const aankomend = aanvragenData.filter(a => a.status === 'ingepland' && a.definitief?.datum >= vandaag);

  const bounds = new maplibregl.LngLatBounds();
  let gevondenErgens = false;

  await Promise.all(aankomend.map(async (a) => {
    const zoekterm = a.adres || a.instellingNaam;
    if (!zoekterm) return;
    try {
      const res = await fetch('api_locaties.php?action=geocode&adres=' + encodeURIComponent(zoekterm), { cache: 'no-store' });
      const data = await res.json();
      if (!data.gevonden) return;
      gevondenErgens = true;
      const el = document.createElement('div');
      el.style.width = '14px'; el.style.height = '14px'; el.style.borderRadius = '50%';
      el.style.border = '2px solid white'; el.style.boxShadow = '0 0 0 1px rgba(0,0,0,.15)';
      el.style.background = 'var(--primary)'; el.style.cursor = 'pointer';
      const popup = new maplibregl.Popup({ offset: 12 }).setHTML(
        `<strong>${escapeHtml(a.instellingNaam)}</strong><br>${formatDatum(a.definitief.datum, { month: 'short' })}${a.definitief.tijd ? ' om ' + formatTijd(a.definitief.tijd) : ''}`
      );
      new maplibregl.Marker({ element: el }).setLngLat([data.lng, data.lat]).setPopup(popup).addTo(voorlichtingKaart);
      bounds.extend([data.lng, data.lat]);
    } catch (e) { /* geocoding mislukt voor dit adres — gewoon overslaan, niet blokkeren */ }
  }));

  if (gevondenErgens) voorlichtingKaart.fitBounds(bounds, { padding: 40, maxZoom: 12 });
}

function renderAankomendeVoorlichtingen() {
  const vandaag = new Date().toISOString().slice(0, 10);
  const aankomend = aanvragenData
    .filter(a => a.status === 'ingepland' && a.definitief?.datum >= vandaag)
    .sort((a, b) => (a.definitief.datum + (a.definitief.tijd || '')).localeCompare(b.definitief.datum + (b.definitief.tijd || '')));

  document.getElementById('aankomend-lijst').innerHTML = aankomend.map(a => `
    <div class="activity-item" style="display:flex; justify-content:space-between; align-items:center;">
      <div style="cursor:pointer; flex:1;" onclick="toonVoorlichtingDetail(${escapeHtml(JSON.stringify(a.id))})">
        <div><strong>${escapeHtml(a.instellingNaam)}</strong></div>
        <div class="meta">${formatDatum(a.definitief.datum, { weekday: 'short', month: 'short' })}${a.definitief.tijd ? ' om ' + formatTijd(a.definitief.tijd) : ''} — ${a.definitief.leden.length} lid/leden ingepland</div>
      </div>
      ${isCoordinator ? `<button class="secondary" onclick="aanvraagVerwijderen('${a.id}')">✕</button>` : ''}
    </div>`).join('') || '<p style="color:var(--grey); font-size:13px;">Geen aankomende voorlichtingen ingepland.</p>';
}

function toonVoorlichtingDetail(id) {
  const a = aanvragenData.find(x => x.id === id);
  if (!a || !a.definitief) return;
  const d = a.definitief;
  const magBewerken = isCoordinator;

  document.getElementById('vld-titel').textContent = a.instellingNaam;
  const adresTekst = a.contactpersoon || a.contactTelefoon || a.contactEmail
    ? `${escapeHtml(a.contactpersoon || '')}${a.contactTelefoon ? ' — ' + escapeHtml(a.contactTelefoon) : ''}${a.contactEmail ? ' — ' + escapeHtml(a.contactEmail) : ''}`
    : '—';
  const zoekterm = a.adres || a.instellingNaam;
  const mapsLink = zoekterm ? `<a href="https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(zoekterm)}" target="_blank" rel="noopener">📍 Open in Maps</a>` : '';

  document.getElementById('vld-inhoud').innerHTML = `
    <p style="margin:0 0 6px;"><strong>Datum &amp; tijd:</strong> ${formatDatum(d.datum, { weekday: 'long', month: 'long', year: true })}${d.tijd ? ' om ' + formatTijd(d.tijd) : ''} (${d.duurMinuten} min)</p>
    <p style="margin:0 0 6px;"><strong>Instantie / locatie:</strong> ${escapeHtml(a.instellingNaam)} ${mapsLink}</p>
    ${a.adres ? `<p style="margin:0 0 6px;"><strong>Adres:</strong> ${escapeHtml(a.adres)}</p>` : ''}
    <p style="margin:0 0 6px;"><strong>Contactpersoon:</strong> ${adresTekst}</p>
    <p style="margin:0 0 6px;"><strong>Verwacht aantal deelnemers:</strong> ${escapeHtml(a.aantalDeelnemers || '—')}</p>
    <p style="margin:0 0 6px;"><strong>Leden die de voorlichting geven:</strong> ${d.leden.map(l => escapeHtml(l.naam)).join(', ') || '—'}</p>
    ${d.opmerking ? `<p style="margin:0 0 6px;"><strong>Opmerking:</strong> ${escapeHtml(d.opmerking)}</p>` : ''}
    ${a.toelichting ? `<p style="margin:0 0 6px;"><strong>Toelichting aanvraag:</strong> ${escapeHtml(a.toelichting)}</p>` : ''}
    ${magBewerken ? `<div style="margin-top:14px; text-align:right;"><button class="secondary" style="color:#c9432f; border-color:#c9432f;" onclick="aanvraagVerwijderen('${a.id}')">Verwijderen</button> <button class="secondary" onclick="sluitModal('modal-voorlichting-detail'); openDetail('${a.id}');">Bewerken</button></div>` : `<p style="margin-top:10px; font-size:11.5px; color:var(--grey);">Alleen de Coördinator Voorlichting of IT kan dit wijzigen.</p>`}
  `;
  document.getElementById('modal-voorlichting-detail').style.display = 'flex';
}

function toonInplanFormuliermodus(zichtbaar) {
  const el = document.getElementById('inplan-sectie');
  if (!el) return;
  el.style.display = zichtbaar ? '' : 'none';
  if (zichtbaar) {
    el.style.outline = '2px solid var(--primary)';
    el.style.borderRadius = '8px';
    el.style.padding = '10px';
    setTimeout(() => { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 50);
    setTimeout(() => { el.style.outline = 'none'; el.style.padding = '0'; }, 2000);
  }
}

function openMapsVoorInplan() {
  const adres = document.getElementById('ip-adres').value.trim() || (huidigeDetailAanvraag?.instellingNaam || '');
  if (!adres) { alert('Vul eerst een adres of instantienaam in.'); return; }
  window.open('https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(adres), '_blank');
}

function openDetail(id) {
  const a = aanvragenData.find(x => x.id === id);
  if (!a) return;
  huidigeDetailAanvraag = a;

  document.getElementById('detail-titel').textContent = a.instellingNaam;
  document.getElementById('detail-info').innerHTML = `
    ${a.adres ? 'Adres: ' + escapeHtml(a.adres) + ' <a href="https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(a.adres) + '" target="_blank" rel="noopener">📍 Open in Maps</a><br>' : ''}
    ${a.contactpersoon ? 'Contactpersoon: ' + escapeHtml(a.contactpersoon) + '<br>' : ''}
    ${a.contactEmail ? 'E-mail: ' + escapeHtml(a.contactEmail) + '<br>' : ''}
    ${a.contactTelefoon ? 'Telefoon: ' + escapeHtml(a.contactTelefoon) + '<br>' : ''}
    ${a.gewensteDatum ? 'Gewenste datum: ' + escapeHtml(formatDatum(a.gewensteDatum)) + (a.gewensteTijd ? ' om ' + formatTijd(a.gewensteTijd) : '') + '<br>' : ''}
    ${a.aantalDeelnemers ? 'Verwacht aantal deelnemers: ' + escapeHtml(String(a.aantalDeelnemers)) + '<br>' : ''}
    ${a.toelichting ? 'Toelichting: ' + escapeHtml(a.toelichting) : ''}
  `;

  document.getElementById('detail-acties-open').style.display = 'none';
  document.getElementById('detail-acties-lid').style.display = 'none';
  document.getElementById('detail-ingepland').style.display = 'none';
  document.getElementById('afwijzen-form').style.display = 'none';

  if (a.status === 'ingepland' && isCoordinator) {
    // Ook een al ingeplande voorlichting moet de coördinator kunnen
    // wijzigen (andere datum, andere leden, etc.) — niet alleen read-only.
    const d = a.definitief;
    document.getElementById('detail-ingepland').style.display = 'block';
    document.getElementById('detail-ingepland').innerHTML = `<p><span class="badge groen">Ingepland</span> <button class="secondary" onclick="toonInplanFormuliermodus(true)" style="margin-left:8px;">Wijzig planning</button></p>`;
    document.getElementById('detail-acties-open').style.display = 'block';
    document.querySelector('#detail-acties-open > .toolbar').style.display = 'none'; // oproep/afwijzen horen hier niet meer bij
    document.getElementById('afwijzen-form').style.display = 'none';
    renderAanmeldingen(a);
    document.getElementById('ip-datum').value = d.datum || '';
    document.getElementById('ip-tijd').value = d.tijd || '';
    document.getElementById('ip-duur').value = d.duurMinuten || 60;
    document.getElementById('ip-adres').value = a.adres || '';
    document.getElementById('ip-contactpersoon').value = a.contactpersoon || '';
    document.getElementById('ip-telefoon').value = a.contactTelefoon || '';
    document.getElementById('ip-email').value = a.contactEmail || '';
    document.getElementById('ip-opmerking').value = d.opmerking || '';
    renderLedenKeuze(a, d.leden || []);
    // Leden die niet in de aanmeldingenlijst staan (bijv. eerder handmatig
    // toegevoegd) alsnog als extra regel tonen, aangevinkt.
    (d.leden || []).forEach(l => {
      const bestaatAl = l.userId
        ? document.querySelector(`#ip-leden-lijst input[data-user-id="${CSS.escape(l.userId)}"]`)
        : [...document.querySelectorAll('#ip-leden-lijst input[data-user-id=""]')].find(cb => cb.dataset.naam === l.naam);
      if (!bestaatAl) {
        document.getElementById('ip-leden-lijst').insertAdjacentHTML('beforeend', `
          <div class="checkbox-row">
            <input type="checkbox" class="ip-lid-checkbox" data-user-id="${l.userId || ''}" data-naam="${escapeHtml(l.naam)}" checked />
            <label style="margin:0;">${escapeHtml(l.naam)}</label>
          </div>`);
      }
    });
    document.getElementById('whatsapp-link').style.display = 'none';
    toonInplanFormuliermodus(false); // start ingeklapt, alleen tonen via de "Wijzig planning"-knop
  } else if (a.status === 'ingepland') {
    const d = a.definitief;
    document.getElementById('detail-ingepland').style.display = 'block';
    document.getElementById('detail-ingepland').innerHTML = `
      <p><span class="badge groen">Ingepland</span></p>
      <p><strong>${formatDatum(d.datum)}${d.tijd ? ' om ' + formatTijd(d.tijd) : ''}</strong> (${d.duurMinuten} min)</p>
      <p>Leden: ${d.leden.map(l => escapeHtml(l.naam)).join(', ') || '—'}</p>
      ${d.opmerking ? '<p>Opmerking: ' + escapeHtml(d.opmerking) + '</p>' : ''}
    `;
  } else if (a.status === 'afgewezen') {
    document.getElementById('detail-ingepland').style.display = 'block';
    document.getElementById('detail-ingepland').innerHTML = `<p><span class="badge rood">Afgewezen</span></p>` +
      (a.opmerkingCoordinator ? `<p>${escapeHtml(a.opmerkingCoordinator)}</p>` : '');
  } else if (isCoordinator) {
    document.getElementById('detail-acties-open').style.display = 'block';
    const toolbarEl = document.querySelector('#detail-acties-open > .toolbar');
    if (toolbarEl) toolbarEl.style.display = 'flex';
    toonInplanFormuliermodus(true); // bij een nog-open aanvraag altijd meteen zichtbaar
    renderAanmeldingen(a);
    document.getElementById('ip-datum').value = a.gewensteDatum || '';
    document.getElementById('ip-adres').value = a.adres || '';
    document.getElementById('ip-tijd').value = a.gewensteTijd || '';
    document.getElementById('ip-duur').value = 60;
    document.getElementById('ip-adres').value = a.adres || '';
    document.getElementById('ip-contactpersoon').value = a.contactpersoon || '';
    document.getElementById('ip-telefoon').value = a.contactTelefoon || '';
    document.getElementById('ip-email').value = a.contactEmail || '';
    document.getElementById('ip-opmerking').value = '';
    renderLedenKeuze(a);
    if (a.oproepVerstuurd) { toonWhatsappKnop(a); } else { document.getElementById('whatsapp-link').style.display = 'none'; }
  } else {
    document.getElementById('detail-acties-lid').style.display = 'block';
    const algAangemeld = a.aanmeldingen.some(x => x.userId === eigenUserId);
    document.getElementById('btn-aanmelden').style.display = algAangemeld ? 'none' : 'inline-block';
    document.getElementById('btn-afmelden').style.display = algAangemeld ? 'inline-block' : 'none';
    if (!a.oproepVerstuurd) {
      document.getElementById('detail-acties-lid').innerHTML = '<p style="color:var(--grey); font-size:13.5px;">Er is nog geen oproep verstuurd voor deze aanvraag.</p>';
    }
  }

  document.getElementById('modal-aanvraag-detail').style.display = 'flex';
}

function renderAanmeldingen(a) {
  const el = document.getElementById('aanmeldingen-lijst');
  if (!a.aanmeldingen.length) { el.innerHTML = a.oproepVerstuurd ? '<p style="color:var(--grey); font-size:13px;">Nog geen aanmeldingen.</p>' : ''; return; }
  el.innerHTML = '<strong style="font-size:13px;">Aanmeldingen:</strong><br>' +
    a.aanmeldingen.map(x => escapeHtml(x.naam)).join(', ');
}

function renderLedenKeuze(a, voorgeselecteerd) {
  const el = document.getElementById('ip-leden-lijst');
  const magChecked = (userId, naam) => voorgeselecteerd
    ? voorgeselecteerd.some(l => (l.userId && l.userId === userId) || (!l.userId && l.naam === naam))
    : true; // nieuw inplannen: standaard iedereen die zich aanmeldde aanvinken
  if (!a.aanmeldingen.length) { el.innerHTML = '<p style="color:var(--grey); font-size:13px;">Nog geen aanmeldingen — voeg hieronder handmatig leden toe.</p>'; return; }
  el.innerHTML = a.aanmeldingen.map(x => `
    <div class="checkbox-row">
      <input type="checkbox" class="ip-lid-checkbox" data-user-id="${x.userId}" data-naam="${escapeHtml(x.naam)}" ${magChecked(x.userId, x.naam) ? 'checked' : ''} />
      <label style="margin:0;">${escapeHtml(x.naam)}</label>
    </div>`).join('');
}

function voegOverigLidToe() {
  const naam = document.getElementById('ip-lid-overig').value.trim();
  if (!naam) return;
  document.getElementById('ip-leden-lijst').insertAdjacentHTML('beforeend', `
    <div class="checkbox-row">
      <input type="checkbox" class="ip-lid-checkbox" data-user-id="" data-naam="${escapeHtml(naam)}" checked />
      <label style="margin:0;">${escapeHtml(naam)} <span class="badge grijs">handmatig</span></label>
    </div>`);
  document.getElementById('ip-lid-overig').value = '';
}

async function aanvraagVerwijderen(id) {
  if (!confirm('Deze voorlichtingsaanvraag helemaal verwijderen? Een eventueel gekoppeld agendapunt verdwijnt dan ook.')) return;
  await fetch('api_voorlichting.php?action=aanvraag_delete&id=' + encodeURIComponent(id), { method: 'POST', credentials: 'same-origin' });
  sluitModal('modal-aanvraag-detail');
  laadAanvragen();
  laadAgenda();
}

async function oproepVersturen() {
  await fetch('api_voorlichting.php?action=oproep_versturen&id=' + encodeURIComponent(huidigeDetailAanvraag.id), { method: 'POST', credentials: 'same-origin' });
  await laadAanvragen();
  openDetail(huidigeDetailAanvraag.id);
  toonWhatsappKnop(huidigeDetailAanvraag);
}

function toonWhatsappKnop(a) {
  const portaalLink = window.location.origin + window.location.pathname + '?tab=aanvragen';
  let bericht = `📣 Wie geeft mee voorlichting bij *${a.instellingNaam}*?\n`;
  if (a.gewensteDatum) bericht += `Gewenste datum: ${a.gewensteDatum}${a.gewensteTijd ? ' om ' + formatTijd(a.gewensteTijd) : ''}\n`;
  if (a.toelichting) bericht += `${a.toelichting}\n`;
  bericht += `\nMeld je aan in het portaal: ${portaalLink}`;

  const link = document.getElementById('whatsapp-link');
  link.href = 'https://wa.me/?text=' + encodeURIComponent(bericht);
  link.style.display = 'inline-block';
}

function toonAfwijzenForm() { document.getElementById('afwijzen-form').style.display = 'block'; }

async function aanvraagAfwijzen() {
  const opmerking = document.getElementById('afwijzen-opmerking').value;
  await fetch('api_voorlichting.php?action=aanvraag_afwijzen&id=' + encodeURIComponent(huidigeDetailAanvraag.id), {
    method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ opmerking }),
  });
  sluitModal('modal-aanvraag-detail');
  laadAanvragen();
}

async function aanmelden() {
  const res = await fetch('api_voorlichting.php?action=aanmelden&id=' + encodeURIComponent(huidigeDetailAanvraag.id), { method: 'POST', credentials: 'same-origin' });
  const data = await res.json();
  huidigeDetailAanvraag = data.aanvraag;
  const idx = aanvragenData.findIndex(x => x.id === data.aanvraag.id);
  if (idx > -1) aanvragenData[idx] = data.aanvraag;
  openDetail(data.aanvraag.id);
}
async function afmelden() {
  const res = await fetch('api_voorlichting.php?action=afmelden&id=' + encodeURIComponent(huidigeDetailAanvraag.id), { method: 'POST', credentials: 'same-origin' });
  const data = await res.json();
  const idx = aanvragenData.findIndex(x => x.id === data.aanvraag.id);
  if (idx > -1) aanvragenData[idx] = data.aanvraag;
  openDetail(data.aanvraag.id);
}

async function aanvraagInplannen() {
  const leden = [...document.querySelectorAll('.ip-lid-checkbox')]
    .filter(cb => cb.checked)
    .map(cb => ({ userId: cb.dataset.userId || null, naam: cb.dataset.naam }));

  const body = {
    datum: document.getElementById('ip-datum').value,
    tijd: document.getElementById('ip-tijd').value,
    duurMinuten: document.getElementById('ip-duur').value,
    adres: document.getElementById('ip-adres').value,
    contactpersoon: document.getElementById('ip-contactpersoon').value,
    contactTelefoon: document.getElementById('ip-telefoon').value,
    contactEmail: document.getElementById('ip-email').value,
    opmerking: document.getElementById('ip-opmerking').value,
    leden,
  };
  if (!body.datum) { alert('Kies een datum.'); return; }

  const res = await fetch('api_voorlichting.php?action=aanvraag_inplannen&id=' + encodeURIComponent(huidigeDetailAanvraag.id), {
    method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body),
  });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Inplannen mislukt.'); return; }
  sluitModal('modal-aanvraag-detail');
  laadAanvragen();
  laadAgenda();
}

// ---- Nieuwe (interne) aanvraag ----------------------------------------------------

function openAanvraagForm() {
  ['na-instelling','na-adres','na-contactpersoon','na-email','na-telefoon','na-datum','na-tijd','na-aantal','na-toelichting'].forEach(id => document.getElementById(id).value = '');
  document.getElementById('modal-aanvraag-nieuw').style.display = 'flex';
}

async function nieuweAanvraagOpslaan() {
  const body = {
    instellingNaam: document.getElementById('na-instelling').value,
    adres: document.getElementById('na-adres').value,
    contactpersoon: document.getElementById('na-contactpersoon').value,
    contactEmail: document.getElementById('na-email').value,
    contactTelefoon: document.getElementById('na-telefoon').value,
    gewensteDatum: document.getElementById('na-datum').value,
    gewensteTijd: document.getElementById('na-tijd').value,
    aantalDeelnemers: document.getElementById('na-aantal').value,
    toelichting: document.getElementById('na-toelichting').value,
  };
  if (!body.instellingNaam.trim()) { alert('Naam van de instantie is verplicht.'); return; }
  const res = await fetch('api_voorlichting.php?action=aanvraag_create', {
    method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body),
  });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Indienen mislukt.'); return; }
  sluitModal('modal-aanvraag-nieuw');
  laadAanvragen();
}

// ---- To-Do ----------------------------------------------------

let todosData = [];
let ledenLijstVoorTaken = [];
let huidigeTodoId = null;

async function laadTodos() {
  if (!MODULES.todo) return;
  const res = await fetch('api_voorlichting.php?action=todo_list', { cache: 'no-store' });
  const data = await res.json();
  todosData = data.todos;
  renderTodos();
}

function renderTodos() {
  const vandaag = new Date().toISOString().slice(0, 10);
  document.getElementById('todo-lijst').innerHTML = todosData.map(t => {
    const afgerond = t.status === 'afgerond';
    const teLaat = !afgerond && t.deadline && t.deadline < vandaag;
    return `
    <div style="display:flex; align-items:flex-start; gap:10px; padding:10px 0; border-bottom:1px solid var(--border); ${afgerond ? 'opacity:0.55;' : ''}">
      <input type="checkbox" ${afgerond ? 'checked' : ''} onchange="todoToggle('${t.id}')" style="width:auto; margin-top:3px; cursor:pointer;" />
      <div style="flex:1; min-width:0; ${afgerond ? 'text-decoration:line-through; color:var(--grey);' : ''}">
        <strong>${escapeHtml(t.titel)}</strong>
        ${t.deadline ? ` <span class="badge ${afgerond ? 'grijs' : (teLaat ? 'rood' : 'geel')}">${formatDatum(t.deadline, { month: 'short' })}</span>` : ''}
        ${t.toegewezenAan.length ? `<div style="font-size:12px; color:var(--grey); margin-top:2px;">👤 ${t.toegewezenAan.map(l => escapeHtml(l.naam)).join(', ')}</div>` : '<div style="font-size:12px; color:var(--grey); margin-top:2px;">Open taak — niemand toegewezen</div>'}
        ${t.omschrijving ? `<div style="font-size:12.5px; margin-top:4px;">${escapeHtml(t.omschrijving)}</div>` : ''}
        ${afgerond ? `<div style="font-size:11px; color:var(--grey); margin-top:2px;">Afgerond door ${escapeHtml(t.afgerondDoor)}</div>` : ''}
      </div>
      <div style="flex:0 0 auto; white-space:nowrap;">
        <button class="secondary" onclick="openTodoForm(${escapeHtml(JSON.stringify(t))})">✎</button>
        <button class="secondary" onclick="todoVerwijderen('${t.id}')">✕</button>
      </div>
    </div>`;
  }).join('') || '<p style="color:var(--grey);">Nog geen taken.</p>';
}

async function todoToggle(id) {
  await fetch('api_voorlichting.php?action=todo_toggle&id=' + encodeURIComponent(id), { method: 'POST', credentials: 'same-origin' });
  laadTodos();
}

async function todoVerwijderen(id) {
  if (!confirm('Deze taak verwijderen?')) return;
  const res = await fetch('api_voorlichting.php?action=todo_delete&id=' + encodeURIComponent(id), { method: 'POST', credentials: 'same-origin' });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Verwijderen mislukt.'); return; }
  laadTodos();
}

async function openTodoForm(bestaand) {
  huidigeTodoId = bestaand ? bestaand.id : null;
  document.getElementById('todo-titel-kop').textContent = bestaand ? 'Taak bewerken' : 'Taak toevoegen';
  document.getElementById('td-titel').value = bestaand ? bestaand.titel : '';
  document.getElementById('td-omschrijving').value = bestaand ? (bestaand.omschrijving || '') : '';
  document.getElementById('td-deadline').value = bestaand ? (bestaand.deadline || '') : '';

  if (!ledenLijstVoorTaken.length) {
    const res = await fetch('api_leden.php?action=profielen_overzicht', { cache: 'no-store' });
    const data = await res.json();
    ledenLijstVoorTaken = data.leden;
  }
  const toegewezenIds = (bestaand?.toegewezenAan || []).map(l => l.userId);
  document.getElementById('td-toegewezen-lijst').innerHTML = ledenLijstVoorTaken.map(l => `
    <div class="checkbox-row">
      <input type="checkbox" class="td-lid-checkbox" data-user-id="${l.id}" data-naam="${escapeHtml(l.naam)}" ${toegewezenIds.includes(l.id) ? 'checked' : ''} />
      <label style="margin:0;">${escapeHtml(l.naam)}</label>
    </div>`).join('');

  document.getElementById('modal-todo').style.display = 'flex';
}

async function todoOpslaan() {
  const toegewezenAan = [...document.querySelectorAll('.td-lid-checkbox')]
    .filter(cb => cb.checked)
    .map(cb => ({ userId: cb.dataset.userId, naam: cb.dataset.naam }));

  const body = {
    titel: document.getElementById('td-titel').value,
    omschrijving: document.getElementById('td-omschrijving').value,
    deadline: document.getElementById('td-deadline').value,
    toegewezenAan,
  };
  if (!body.titel.trim()) { alert('Titel is verplicht.'); return; }
  const url = huidigeTodoId
    ? 'api_voorlichting.php?action=todo_update&id=' + encodeURIComponent(huidigeTodoId)
    : 'api_voorlichting.php?action=todo_create';
  const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Opslaan mislukt.'); return; }
  sluitModal('modal-todo');
  laadTodos();
}

// ---- Gezamenlijke agenda ----------------------------------------------------

let kleurenData = {};
let agendaData = [];
let huidigeKalenderMaand = new Date(); huidigeKalenderMaand.setDate(1);

async function laadKleuren() {
  const res = await fetch('api_leden.php?action=kleuren_list', { cache: 'no-store' });
  const data = await res.json();
  kleurenData = data.kleuren;
}

const typeLabel = { maandtarget: 'Maandtarget', socialpost: 'Social post', mailcampagne: 'E-mailcampagne', reservering: 'Reservering', voorlichting: 'Voorlichting', evenement: 'Evenement', district_vergadering: 'District-vergadering', area_vergadering: 'Area-vergadering', overig: 'Overig' };
const typeKleurSleutel = { voorlichting: 'voorlichting_event', district_vergadering: 'district_vergadering', area_vergadering: 'area_vergadering' };
function kleurVoorItem(item) { if (item.type === 'maandtarget') return '#a8326a'; if (item.type === 'reservering') return '#7a5cc7'; if (item.type === 'mailcampagne') return '#d9822b'; if (item.type === 'socialpost') return '#0f8b8d'; return kleurenData[typeKleurSleutel[item.type]] || '#9aa3a0'; }

// Doorlopende punten (maandtargets): datum t/m datumTot. In de kalender staan ze als balk door alle dagen van de periode, in de lijst en het dagdetail als een punt met de hele periode.
function itemsOpDatum(datumStr) {
  return agendaData.filter(i => typeof i?.datum === 'string' && (i.datum === datumStr || (typeof i.datumTot === 'string' && i.datum <= datumStr && datumStr <= i.datumTot)));
}
function bereikRegel(item, metJaar) {
  return formatDatum(item.datum, { month: 'short' }) + ' t/m ' + formatDatum(item.datumTot, { month: 'short', year: !!metJaar });
}
function periodeRegel(item) {
  return (item.type === 'maandtarget' ? 'Hele maand · ' : '') + bereikRegel(item, true);
}
function bijlagenRegel(item) {
  const n = Number(item.bijlagenAantal) || 0;
  return n ? ' · 📎 ' + n + ' ' + (n === 1 ? 'bijlage' : 'bijlagen') : '';
}
function agendaTekstHtml(item, open) {
  if (!item.tekst) return '';
  return `<details${open ? ' open' : ''} style="margin-top:4px;"><summary style="cursor:pointer; font-size:12.5px; color:var(--primary);">Opdracht lezen</summary><div style="white-space:pre-line; font-size:12.5px; margin-top:4px; overflow-wrap:anywhere;">${escapeHtml(item.tekst)}</div></details>`;
}
// Balk door de dagen van een doorlopend punt: de naam staat op de eerste dag en bovenaan elke week (maandag).
function kalenderBalk(item, datumStr, kolom) {
  const kleur = kleurVoorItem(item);
  const eerste = datumStr === item.datum, laatste = datumStr === item.datumTot;
  const naam = eerste || kolom === 0 ? escapeHtml(item.titel || '') : '&nbsp;';
  return `<div title="${escapeHtml(item.titel || '')}" style="font-size:9.5px; line-height:14px; height:14px; margin:2px ${laatste ? 2 : -4}px 0 ${eerste ? 2 : -4}px; padding:0 4px; background:${kleur}; color:#fff; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; border-radius:${eerste ? 3 : 0}px ${laatste ? 3 : 0}px ${laatste ? 3 : 0}px ${eerste ? 3 : 0}px;">${naam}</div>`;
}

async function laadAgenda() {
  if (!Object.keys(kleurenData).length) await laadKleuren();
  const res = await fetch('api_voorlichting.php?action=agenda_list', { cache: 'no-store' });
  const tekst = await res.text();
  let data;
  try { data = JSON.parse(tekst); } catch (err) {
    console.error('agenda_list gaf geen geldige JSON terug:', tekst);
    return;
  }
  agendaData = data.agenda;

  renderAgendaLijst();
  renderKalender();
}

function renderAgendaLijst() {
  document.getElementById('agenda-lijst').innerHTML = agendaData.map(item => {
    const kleur = kleurVoorItem(item);
    const betrokkenen = item.betrokkenen || [];
    return `
    <div style="display:flex; justify-content:space-between; align-items:flex-start; padding:10px 0; border-bottom:1px solid var(--border); border-left:4px solid ${kleur}; padding-left:10px;">
      <div>
        <span class="badge" style="background:${kleur}22; color:${kleur};">${typeLabel[item.type] || item.type || 'Overig'}</span>
        <strong style="margin-left:6px;">${escapeHtml(item.titel || '(geen titel)')}</strong><br>
        <span style="font-size:12.5px; color:var(--grey);">
          ${item.datum ? (item.datumTot ? periodeRegel(item) : formatDatum(item.datum, { weekday: 'short', month: 'short', year: true })) : '(geen datum)'}
          ${item.tijd ? ' om ' + formatTijd(item.tijd) : ''}
          ${item.locatie ? ' — ' + escapeHtml(item.locatie) : ''}
        </span><br>
        ${item.omschrijving ? `<span style="font-size:12.5px;">${escapeHtml(item.omschrijving)}${bijlagenRegel(item)}</span><br>` : ''}
        ${agendaTekstHtml(item, false)}
        ${betrokkenen.length ? `<span style="font-size:12px; color:var(--grey);">Met: ${betrokkenen.map(b => escapeHtml(b.naam || b)).join(', ')}</span>` : ''}
      </div>
      <div style="white-space:nowrap;">
        ${item.alleenLezen ? (item.type === 'socialpost' ? `<a class="secondary" style="padding:6px 12px; border-radius:6px; text-decoration:none;" href="social.php?id=${encodeURIComponent(item.socialId)}">Openen</a>` : item.type === 'mailcampagne' ? `<a class="secondary" style="padding:6px 12px; border-radius:6px; text-decoration:none;" href="mailbouwer.php?id=${encodeURIComponent(item.mailId)}">Openen</a>` : item.type === 'maandtarget' ? `<a class="secondary" style="padding:6px 12px; border-radius:6px; text-decoration:none;" href="locaties.php?tab=targets">Openen</a>` : `<button class="secondary" onclick="toonView('reserveren')">Beheren</button>`) : `${!item.voorlichtingId ? `<button class="secondary" onclick="openAgendaForm(${escapeHtml(JSON.stringify(item))})">Bewerken</button> ` : ''}
        <button class="secondary" onclick="agendaVerwijderen('${item.id}')">✕</button>`}
      </div>
    </div>`;
  }).join('') || '<p style="color:var(--grey);">Nog geen agendapunten.</p>';
}

function wisselAgendaWeergave(v) {
  document.getElementById('agenda-kalender').style.display = v === 'kalender' ? '' : 'none';
  document.getElementById('agenda-lijst').style.display = v === 'lijst' ? '' : 'none';
  document.getElementById('btn-kalenderweergave').classList.toggle('primary', v === 'kalender');
  document.getElementById('btn-kalenderweergave').classList.toggle('secondary', v !== 'kalender');
  document.getElementById('btn-lijstweergave').classList.toggle('primary', v === 'lijst');
  document.getElementById('btn-lijstweergave').classList.toggle('secondary', v !== 'lijst');
}

function kalenderMaandWijzig(delta) {
  huidigeKalenderMaand.setMonth(huidigeKalenderMaand.getMonth() + delta);
  renderKalender();
}
function kalenderNaarVandaag() {
  huidigeKalenderMaand = new Date(); huidigeKalenderMaand.setDate(1);
  renderKalender();
}

function renderKalender() {
  const jaar = huidigeKalenderMaand.getFullYear();
  const maand = huidigeKalenderMaand.getMonth();
  document.getElementById('kalender-maand-label').textContent = huidigeKalenderMaand.toLocaleDateString('nl-NL', { month: 'long', year: 'numeric' });

  try {
    // Per-dag agendapunten groeperen (YYYY-MM-DD -> lijst) — punten zonder
    // (geldige) datum negeren we, in plaats van de hele kalender te laten
    // crashen op één kapot/ouder agendapunt.
    const geldigeItems = agendaData.filter(item => typeof item?.datum === 'string' && item.datum.length >= 10);
    const bereikItems = geldigeItems.filter(item => typeof item.datumTot === 'string' && item.datumTot >= item.datum);
    const perDag = {};
    geldigeItems.filter(item => !bereikItems.includes(item)).forEach(item => { (perDag[item.datum] = perDag[item.datum] || []).push(item); });

    const eersteVanMaand = new Date(jaar, maand, 1);
    const startWeekdag = (eersteVanMaand.getDay() + 6) % 7; // 0 = maandag
    const dagenInMaand = new Date(jaar, maand + 1, 0).getDate();
    const vandaagStr = new Date().toISOString().slice(0, 10);

    let html = '<div style="display:grid; grid-template-columns:repeat(7,1fr); gap:1px; background:var(--border); border:1px solid var(--border); border-radius:8px; overflow:hidden;">';
    ['Ma','Di','Wo','Do','Vr','Za','Zo'].forEach(d => {
      html += `<div style="background:var(--primary-light-95); padding:6px; text-align:center; font-size:11.5px; font-weight:600; color:var(--primary);">${d}</div>`;
    });

    const totaalCellen = startWeekdag + dagenInMaand;
    const rijen = Math.ceil(totaalCellen / 7);
    for (let i = 0; i < rijen * 7; i++) {
      const dagNr = i - startWeekdag + 1;
      if (dagNr < 1 || dagNr > dagenInMaand) { html += '<div style="background:#fafbfa; min-height:76px;"></div>'; continue; }
      const datumStr = `${jaar}-${String(maand + 1).padStart(2, '0')}-${String(dagNr).padStart(2, '0')}`;
      const items = perDag[datumStr] || [];
      const lopend = bereikItems.filter(b => b.datum <= datumStr && datumStr <= b.datumTot);
      const klikbaar = items.length > 0 || lopend.length > 0;
      const isVandaag = datumStr === vandaagStr;
      html += `<div style="background:#fff; min-height:76px; min-width:0; overflow:hidden; box-sizing:border-box; padding:4px; cursor:${klikbaar ? 'pointer' : 'default'};" ${klikbaar ? `onclick="toonDagDetail('${datumStr}')"` : ''}>
        <div style="font-size:11.5px; ${isVandaag ? 'background:var(--primary); color:#fff; border-radius:50%; width:18px; height:18px; display:flex; align-items:center; justify-content:center;' : 'color:var(--grey); height:18px; line-height:18px;'}">${dagNr}</div>
        ${lopend.map(b => kalenderBalk(b, datumStr, i % 7)).join('')}
        ${items.slice(0, 3).map(item => `<div style="font-size:10px; background:${kleurVoorItem(item)}22; color:${kleurVoorItem(item)}; border-radius:3px; padding:1px 4px; margin-top:2px; width:100%; box-sizing:border-box; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${escapeHtml(item.titel || '(geen titel)')}</div>`).join('')}
        ${items.length > 3 ? `<div style="font-size:9.5px; color:var(--grey); margin-top:2px;">+${items.length - 3} meer</div>` : ''}
      </div>`;
    }
    html += '</div>';
    document.getElementById('kalender-grid').innerHTML = html;

    // Legenda: alleen types die in deze maand daadwerkelijk voorkomen
    const maandPrefix = `${jaar}-${String(maand + 1).padStart(2, '0')}`;
    const maandStart = `${maandPrefix}-01`, maandEind = `${maandPrefix}-${String(dagenInMaand).padStart(2, '0')}`;
    const itemsDezeMaand = geldigeItems.filter(i => i.datum.startsWith(maandPrefix) || (typeof i.datumTot === 'string' && i.datum <= maandEind && i.datumTot >= maandStart)).sort((a, b) => (a.datum + (a.tijd || '')).localeCompare(b.datum + (b.tijd || '')));
    const gebruikteTypes = [...new Set(itemsDezeMaand.map(i => i.type))];
    document.getElementById('kalender-legenda').innerHTML = gebruikteTypes.map(t => `
      <span style="display:flex; align-items:center; gap:4px;"><span style="width:10px; height:10px; border-radius:3px; background:${kleurVoorItem({ type: t })}; display:inline-block;"></span>${typeLabel[t] || t}</span>
    `).join('') || '<span>Geen agendapunten deze maand.</span>';

    // Inhoudelijke strook: elk agendapunt van deze maand als los kaartje
    // met titel, datum/tijd en locatie — niet alleen een kleurenlegenda.
    document.getElementById('kalender-maand-strook').innerHTML = itemsDezeMaand.map(item => {
      const kleur = kleurVoorItem(item);
      return `
      <div onclick="toonDagDetail('${item.datum < maandStart ? maandStart : item.datum}')" style="min-width:180px; max-width:220px; flex:0 0 auto; cursor:pointer; border:1px solid var(--border); border-top:3px solid ${kleur}; border-radius:8px; padding:8px 10px;">
        <div style="font-size:11px; color:var(--grey);">${item.datumTot ? periodeRegel(item).replace(/ \d{4}$/, '') : formatDatum(item.datum, { weekday: 'short', month: 'short' })}${item.tijd ? ' · ' + formatTijd(item.tijd) : ''}</div>
        <div style="font-size:13px; font-weight:600; margin:2px 0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${escapeHtml(item.titel || '(geen titel)')}</div>
        <div style="font-size:11.5px; color:${kleur};">${typeLabel[item.type] || item.type || 'Overig'}</div>
        ${item.locatie ? `<div style="font-size:11.5px; color:var(--grey); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">📍 ${escapeHtml(item.locatie)}</div>` : ''}
      </div>`;
    }).join('') || '';
  } catch (err) {
    console.error('Kalender kon niet gerenderd worden:', err);
    document.getElementById('kalender-grid').innerHTML = '<p style="color:var(--status-rood);">Er ging iets mis bij het tonen van de kalender. Probeer de Lijst-weergave, of meld dit aan IT.</p>';
    document.getElementById('kalender-legenda').innerHTML = '';
    document.getElementById('kalender-maand-strook').innerHTML = '';
  }
}

function toonDagDetail(datumStr) {
  const items = itemsOpDatum(datumStr);
  document.getElementById('dd-titel').textContent = formatDatum(datumStr, { weekday: 'long', month: 'long', year: true });
  document.getElementById('dd-inhoud').innerHTML = items.map(item => {
    const kleur = kleurVoorItem(item);
    const betrokkenen = item.betrokkenen || [];
    return `
    <div style="border-left:4px solid ${kleur}; padding:6px 0 6px 10px; margin-bottom:8px;">
      <span class="badge" style="background:${kleur}22; color:${kleur};">${typeLabel[item.type] || item.type || 'Overig'}</span>
      <strong style="margin-left:6px;">${escapeHtml(item.titel || '(geen titel)')}</strong><br>
      <span style="font-size:12.5px; color:var(--grey);">${item.datumTot ? periodeRegel(item) : (item.tijd ? 'om ' + formatTijd(item.tijd) : '')}${item.locatie ? ' — ' + escapeHtml(item.locatie) : ''}</span><br>
      ${item.omschrijving ? `<span style="font-size:12.5px;">${escapeHtml(item.omschrijving)}${bijlagenRegel(item)}</span><br>` : ''}
      ${agendaTekstHtml(item, true)}
      ${item.type === 'maandtarget' ? `<a href="locaties.php?tab=targets" style="font-size:12.5px;">Openen op het tabblad Targets →</a><br>` : ''}
      ${betrokkenen.length ? `<span style="font-size:12px; color:var(--grey);">Met: ${betrokkenen.map(b => escapeHtml(b.naam || b)).join(', ')}</span>` : ''}
    </div>`;
  }).join('') || '<p style="color:var(--grey);">Geen agendapunten op deze dag.</p>';
  document.getElementById('modal-dag-detail').style.display = 'flex';
}

let huidigBewerkAgendaId = null;

function openAgendaForm(bestaand) {
  huidigBewerkAgendaId = bestaand ? bestaand.id : null;
  document.getElementById('ag-titel').value = bestaand ? bestaand.titel : '';
  document.getElementById('ag-datum').value = bestaand ? bestaand.datum : '';
  document.getElementById('ag-tijd').value = bestaand ? (bestaand.tijd || '') : '';
  document.getElementById('ag-locatie').value = bestaand ? (bestaand.locatie || '') : '';
  document.getElementById('ag-omschrijving').value = bestaand ? (bestaand.omschrijving || '') : '';
  document.getElementById('ag-type').value = bestaand ? bestaand.type : 'evenement';
  document.querySelector('#modal-agenda h2').textContent = bestaand ? 'Agendapunt bewerken' : 'Agendapunt toevoegen';
  document.getElementById('modal-agenda').style.display = 'flex';
}

async function agendaOpslaan() {
  const body = {
    titel: document.getElementById('ag-titel').value,
    type: document.getElementById('ag-type').value,
    datum: document.getElementById('ag-datum').value,
    tijd: document.getElementById('ag-tijd').value,
    locatie: document.getElementById('ag-locatie').value,
    omschrijving: document.getElementById('ag-omschrijving').value,
  };
  if (!body.titel.trim() || !body.datum) { alert('Titel en datum zijn verplicht.'); return; }
  const url = huidigBewerkAgendaId
    ? 'api_voorlichting.php?action=agenda_update&id=' + encodeURIComponent(huidigBewerkAgendaId)
    : 'api_voorlichting.php?action=agenda_create';
  const res = await fetch(url, {
    method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body),
  });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Opslaan mislukt.'); return; }
  sluitModal('modal-agenda');
  laadAgenda();
}

async function agendaVerwijderen(id) {
  if (!confirm('Dit agendapunt verwijderen?')) return;
  await fetch('api_voorlichting.php?action=agenda_delete&id=' + encodeURIComponent(id), { method: 'POST', credentials: 'same-origin' });
  laadAgenda();
}

(async function initPlanningAgenda() {
  await laadInstellingen();
  laadAanvragen();
  laadAgenda();
  wisselAgendaWeergave('kalender');
  laadTodos();
})();

// ---- Reserveren van promotiemiddelen ----
let rsData = { items: [], reserveringen: [] };
async function laadReserveringen() {
  if (!MODULES.reserveren) return;
  const res = await fetch('api_reserveringen.php?action=reserveringen_list', { cache: 'no-store' });
  if (!res.ok) return;
  rsData = await res.json();
  const sel = document.getElementById('rs-item');
  const gekozen = sel.value;
  sel.innerHTML = rsData.items.length
    ? rsData.items.map(i => `<option value="${escapeHtml(i.id)}">${escapeHtml(i.naam)} (${i.aantal} ${escapeHtml(i.eenheid)})</option>`).join('')
    : '<option value="">Er zijn nog geen promotiemiddelen in de voorraad</option>';
  if (gekozen) sel.value = gekozen;
  const vandaag = new Date().toISOString().slice(0, 10);
  const van = document.getElementById('rs-van'); if (!van.value) van.value = vandaag; van.min = vandaag;
  const tot = document.getElementById('rs-tot'); if (!tot.value) tot.value = vandaag; tot.min = vandaag;
  document.getElementById('rs-lijst').innerHTML = rsData.reserveringen.map(r => `
    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; padding:8px 0 8px 10px; border-bottom:1px solid var(--border); border-left:4px solid #7a5cc7;">
      <div><strong>${r.aantal}× ${escapeHtml(r.itemNaam)}</strong> — ${escapeHtml(r.naam)}<br>
        <span style="font-size:12.5px; color:var(--grey);">${formatDatum(r.datumVan, { weekday: 'short', month: 'short', year: true })}${r.datumTot !== r.datumVan ? ' t/m ' + formatDatum(r.datumTot, { weekday: 'short', month: 'short', year: true }) : ''} · ${escapeHtml(r.doel)}</span></div>
      ${r.kanAnnuleren ? `<button class="secondary" onclick="reserveringAnnuleren(${escapeHtml(JSON.stringify(r.id))})">Annuleren</button>` : ''}
    </div>`).join('') || '<p style="color:var(--grey);">Er zijn geen komende reserveringen.</p>';
}
async function reserveringMaken() {
  const body = {
    itemId: document.getElementById('rs-item').value, aantal: document.getElementById('rs-aantal').value,
    datumVan: document.getElementById('rs-van').value, datumTot: document.getElementById('rs-tot').value || document.getElementById('rs-van').value,
    doel: document.getElementById('rs-doel').value,
  };
  const res = await fetch('api_reserveringen.php?action=reservering_create', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  const d = await res.json().catch(() => ({}));
  const info = document.getElementById('rs-info');
  if (!res.ok) { info.style.color = 'var(--status-rood)'; info.textContent = d.error || 'Reserveren mislukt.'; return; }
  info.style.color = 'var(--status-groen, #2e7d32)'; info.textContent = '✓ Gereserveerd.';
  document.getElementById('rs-doel').value = '';
  laadReserveringen(); laadAgenda();
}
async function reserveringAnnuleren(id) {
  if (!confirm('Deze reservering annuleren?')) return;
  await fetch('api_reserveringen.php?action=reservering_annuleren', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id }) });
  laadReserveringen(); laadAgenda();
}

const params = new URLSearchParams(location.search);
if (params.get('tab')) toonView(params.get('tab'));
</script>
</body>
</html>
