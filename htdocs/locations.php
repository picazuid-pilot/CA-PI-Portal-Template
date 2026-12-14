<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
// External tools the Campaigns tab links to. Override in district.php with define('FOTO_ANONYMIZER_URL', 'https://…');
$fotoAnonymizerUrl = defined('FOTO_ANONYMIZER_URL') && preg_match('#^https://#i', (string)FOTO_ANONYMIZER_URL) ? FOTO_ANONYMIZER_URL : 'https://picazuid-pilot.github.io/face-anonymizer/';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>PI Locations — <?= htmlspecialchars(DISTRICT_NAME) ?></title>
<link rel="stylesheet" href="style.css.php" />
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;700&display=swap" rel="stylesheet">
<script src="vendor/papaparse.min.js"></script>
<script src="spreadsheet_reader.js"></script>
</head>
<body>
<?php include __DIR__ . '/partials/topbar.php'; ?>

<div class="container">

  <div class="toolbar">
    <div style="display:flex; gap:6px;">
      <button class="secondary" data-view="lijst" onclick="toonView('lijst')">Customer directory</button>
      <?php if (module_aan('bulk')): ?><button class="secondary" data-view="bulk" onclick="toonView('bulk')">Bulk import</button><?php endif; ?>
      <?php if (module_aan('campagnes')): ?><button class="secondary" data-view="campagnes" onclick="toonView('campagnes')">Campaigns</button><?php endif; ?>
      <?php if (module_aan('targets')): ?><button class="secondary" data-view="targets" onclick="toonView('targets')">Targets</button><?php endif; ?>
      <?php if (module_aan('ideeen')): ?><button class="secondary" data-view="campagne_ideeen" onclick="toonView('campagne_ideeen')">Idea development</button><?php endif; ?>
    </div>
    <div class="right" id="lijst-tools">
      <input id="zoek" placeholder="Search by name or city…" style="width:220px;" oninput="renderLijst()" />
      <select id="sorteer" onchange="renderLijst()" style="width:auto;">
        <option value="instantie-az">Institution A-Z</option>
        <option value="instantie-za">Institution Z-A</option>
        <option value="plaats-az">City A-Z</option>
        <option value="plaats-za">City Z-A</option>
        <option value="toegevoegd-nieuw">Date added (newest first)</option>
        <option value="toegevoegd-oud">Date added (oldest first)</option>
        <option value="activiteit-nieuw">Last activity (newest first)</option>
        <option value="activiteit-oud">Last activity (oldest first)</option>
        <option value="activiteiten-hoog">Activities high-low</option>
        <option value="activiteiten-laag">Activities low-high</option>
      </select>
      <?php if (heeft_rol(['admin'])): ?>
      <button class="secondary" onclick="checkDuplicaten()">🧹 Clean up duplicates</button>
      <?php endif; ?>
      <button class="primary" onclick="openNieuweLocatie()">+ New location</button>
    </div>
    <?php // Button row of the Campaigns tab: in the same place as the search bar in the customer directory. New buttons go here, side by side.
?>
    <div class="right" id="campagnes-tools" style="display:none; flex-basis:100%;">
      <?php if (heeft_rol(['admin', 'chair', 'social_media_coordinator'])): ?>
      <a class="btn-primary" href="campaign_statistics.php">📊 Campaign statistics</a>
      <?php endif; ?>
      <a class="btn-primary" href="<?= htmlspecialchars($fotoAnonymizerUrl) ?>" target="_blank" rel="noopener noreferrer" title="Make faces in photos unrecognisable for flyers and social posts (runs entirely in your browser)">📷 Photo Anonymizer</a>
      <a class="btn-primary" href="flyer_editor.php" title="Quickly make a flyer with C.A. logos and the 6th Tradition sentence (export as PNG or PDF)">🎨 Flyer editor</a>
    </div>
  </div>

  <!-- ===== Customer directory ===== -->
  <div id="view-lijst" class="card">
    <table>
      <thead>
        <tr><th></th><th>Institution</th><th>City</th><th>Contact person</th><th>Last activity</th><th># activities</th></tr>
      </thead>
      <tbody id="lijst-body"><tr><td colspan="6">Loading…</td></tr></tbody>
    </table>
  </div>

  <!-- ===== Bulk import ===== -->
  <div id="view-bulk" class="card" style="display:none;">
    <h3 style="margin-top:0;">Bulk-import locations</h3>
    <p style="color:var(--grey); font-size:13.5px;">
      First download a template, fill it in with Excel, LibreOffice or Google Sheets, and upload it below
      (.xlsx, .xls, .ods, .ots or .csv). Existing locations are not recognised/merged — so use this for new locations only.
    </p>
    <ul style="color:var(--grey); font-size:13.5px; margin:0 0 12px 18px; padding:0;">
      <li>Fill in yes/no columns with <strong>yes</strong> or <strong>no</strong> (ja/nee, true/false and 1/0 are read as well).</li>
      <li>Dates: YYYY-MM-DD, or a real date in your spreadsheet.</li>
      <li>Only the first sheet is read; the first row must be the header row from the template. Delete or overwrite the example row.</li>
      <li>Phone numbers: keep the column formatted as <em>text</em>, otherwise the leading zero disappears (the template already has this right).</li>
    </ul>
    <div style="margin-bottom:10px;">
      <a class="btn-primary" href="templates/locaties_bulk_sjabloon.xlsx" download style="display:inline-block; margin:0 8px 6px 0;">⬇ Excel template (.xlsx)</a>
      <a class="btn-primary" href="templates/locaties_bulk_sjabloon.ods" download style="display:inline-block; margin:0 8px 6px 0;">⬇ OpenDocument template (.ods)</a>
      <a class="btn-primary" href="templates/locaties_bulk_sjabloon.csv" download style="display:inline-block; margin:0 8px 6px 0;">⬇ CSV template</a>
    </div>
    <div>
      <input type="file" id="csvInput" accept=".csv,.xlsx,.xlsm,.xls,.ods,.ots" />
    </div>
    <div id="bulk-preview" style="margin-top:14px;"></div>
  </div>

  <!-- ===== Campaigns ===== -->
  <div id="view-campagnes" class="card" style="display:none;">
    <div class="toolbar" style="margin-bottom:0;">
      <strong>Campaigns — Physical</strong>
      <button class="primary" onclick="openNieuweCampagne('fysiek')">+ New campaign (physical)</button>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Print, press, media — approved by the Media Coordinator.</p>
    <table>
      <thead><tr><th>Campaign</th><th>Date</th><th>Channel</th><th># participants</th><th>Status</th></tr></thead>
      <tbody id="campagnes-body-fysiek"><tr><td colspan="5">Loading…</td></tr></tbody>
    </table>

    <div class="toolbar" style="margin-top:26px; margin-bottom:0;">
      <strong>Other online campaigns</strong>
      <button class="primary" onclick="openNieuweCampagne('online')">+ New campaign (online)</button>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Online advertising (with budget and planning) and other online actions that bring C.A. to people's attention — approved by the Social Media Coordinator. Emails and social posts have their own overview below.</p>
    <table>
      <thead><tr><th>Campaign</th><th>Date</th><th>Channel</th><th># participants</th><th>Status</th></tr></thead>
      <tbody id="campagnes-body-online"><tr><td colspan="5">Loading…</td></tr></tbody>
    </table>

    <?php if (heeft_rol(['admin', 'chair', 'social_media_coordinator'])): ?>
    <div class="toolbar" style="margin-top:26px; margin-bottom:0;">
      <strong>Email campaigns</strong>
      <a class="btn-primary" href="mail_builder.php">✉ Build email</a>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Built with the email builder (sent via Laposta, Mailchimp, Brevo or as an HTML export). The send date automatically appears in the shared agenda.</p>
    <table>
      <thead><tr><th>Email</th><th>Subject</th><th>Send time</th><th>Status</th><th></th></tr></thead>
      <tbody id="mails-body"><tr><td colspan="5">Loading…</td></tr></tbody>
    </table>

    <div class="toolbar" style="margin-top:26px; margin-bottom:0;">
      <strong>Social posts</strong>
      <a class="btn-primary" href="social_planner.php">📣 Social planner</a>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Made with the social planner (photos and video for several networks at once). Posts with a date automatically appear in the shared agenda.</p>
    <table>
      <thead><tr><th>Post</th><th>Networks</th><th>Date</th><th>Status</th><th></th></tr></thead>
      <tbody id="social-body"><tr><td colspan="5">Loading…</td></tr></tbody>
    </table>
    <?php endif; ?>
  </div>

  <!-- ===== Modal: reject campaign ===== -->
  <div id="modal-campagne-afwijzen" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-campagne-afwijzen')">
    <div class="modal">
      <button class="modal-close" onclick="sluitModal('modal-campagne-afwijzen')">✕</button>
      <h2>Reject campaign</h2>
      <label>Note (optional, goes to the submitter)</label>
      <textarea id="ca-opmerking" rows="2"></textarea>
      <div style="margin-top:14px; text-align:right;">
        <button class="primary" onclick="campagneAfwijzenBevestigen()">Confirm rejection</button>
      </div>
    </div>
  </div>

  <!-- ===== Targets (institutions for media campaigns) ===== -->
  <div id="view-targets" class="card" style="display:none;">
    <?php if (module_aan('targets')) require __DIR__ . '/monthly_targets_block.php'; ?>
    <div class="toolbar" style="margin-bottom:0;">
      <strong>Targets — Physical</strong>
      <button class="primary" onclick="openTargetForm('fysiek')">+ Add target (physical)</button>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Print/media institutions (e.g. a local newspaper).</p>
    <table>
      <thead><tr><th>Name</th><th>Description</th><th></th></tr></thead>
      <tbody id="targets-body-fysiek"><tr><td colspan="3">Loading…</td></tr></tbody>
    </table>

    <div class="toolbar" style="margin-top:26px; margin-bottom:0;">
      <strong>Targets — Online</strong>
      <button class="primary" onclick="openTargetForm('online')">+ Add target (online)</button>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Social media channels/accounts.</p>
    <table>
      <thead><tr><th>Name</th><th>Description</th><th></th></tr></thead>
      <tbody id="targets-body-online"><tr><td colspan="3">Loading…</td></tr></tbody>
    </table>
  </div>

  <!-- ===== Modal: add/edit target ===== -->
  <div id="modal-target" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-target')">
    <div class="modal">
      <button class="modal-close" onclick="sluitModal('modal-target')">✕</button>
      <h2 id="target-titel-kop">Add target</h2>
      <label>Name</label><input id="tg-naam" />
      <label>Description</label><textarea id="tg-omschrijving" rows="3"></textarea>
      <label>Attachments</label>
      <input type="file" id="tg-bijlage-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt,.eml,.msg" style="display:none;" onchange="bijlageUploaden('tg')" />
      <button type="button" class="secondary" onclick="document.getElementById('tg-bijlage-input').click()">+ Add attachment</button>
      <div id="tg-bijlage-status" style="font-size:12px; color:var(--grey); margin-top:4px;"></div>
      <div id="tg-bijlage-lijst" style="margin-top:6px;"></div>
      <div style="margin-top:14px; text-align:right;">
        <button class="primary" onclick="targetOpslaan()">Save</button>
      </div>
    </div>
  </div>

  <!-- ===== Idea development ===== -->
  <div id="view-campagne_ideeen" class="card" style="display:none;">
    <div class="toolbar" style="margin-bottom:0;">
      <strong>Idea development — Physical</strong>
      <button class="primary" onclick="openIdeeForm('fysiek')">+ Submit idea (physical)</button>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Carried out by the Media Coordinator.</p>
    <div id="ideeen-lijst-fysiek"></div>

    <div class="toolbar" style="margin-top:26px; margin-bottom:0;">
      <strong>Idea development — Online</strong>
      <button class="primary" onclick="openIdeeForm('online')">+ Submit idea (online)</button>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Carried out by the Social Media Coordinator.</p>
    <div id="ideeen-lijst-online"></div>
  </div>

  <!-- ===== Modal: submit/edit idea ===== -->
  <div id="modal-idee" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-idee')">
    <div class="modal" style="max-width:640px;">
      <button class="modal-close" onclick="sluitModal('modal-idee')">✕</button>
      <h2 id="idee-titel-kop">Submit idea</h2>

      <label>Plan (e.g. "Submit an ad and/or article to the local newspaper")</label>
      <input id="id-titel" />

      <label>Target (institution, optional)</label>
      <div class="form-grid">
        <div<?= module_aan('targets') ? '' : ' style="display:none;"' ?>><select id="id-target-select" onchange="targetSelectGewijzigd()"><option value="">— choose an existing target —</option></select></div>
        <div><input id="id-target-vrij" placeholder="Or type a name (no target yet)" /></div>
      </div>

      <div class="form-grid" style="margin-top:8px;">
        <div><label>Deadline for submission (optional)</label><input id="id-deadline" type="date" /></div>
        <div><label>Date of first contact (optional)</label><input id="id-eerstecontact" type="date" /></div>
      </div>
      <label style="display:flex; align-items:center; gap:6px; margin-top:8px;">
        <input type="checkbox" id="id-benaderd" style="width:auto;" /> Already contacted
      </label>

      <label style="margin-top:10px;">Materials (ad concept, letter, article, correspondence — multiple allowed)</label>
      <input type="file" id="id-materiaal-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt,.eml,.msg" style="display:none;" onchange="materiaalUploaden()" />
      <button type="button" class="secondary" onclick="document.getElementById('id-materiaal-input').click()">+ Add material</button>
      <div id="id-materiaal-status" style="font-size:12px; color:var(--grey); margin-top:4px;"></div>
      <div id="id-materialen-lijst" style="margin-top:6px;"></div>

      <label style="margin-top:10px;">Follow-up actions</label>
      <div id="id-vervolgacties-lijst"></div>
      <button type="button" class="secondary" onclick="voegVervolgactieToe()">+ Add follow-up action</button>

      <div style="margin-top:14px; text-align:right;">
        <button class="primary" onclick="ideeOpslaan()">Save</button>
      </div>
    </div>
  </div>

</div>

<!-- ===== Modal: location detail / edit ===== -->
<div id="modal-locatie" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-locatie')">
  <div class="modal" style="max-width:680px;">
    <button class="modal-close" onclick="sluitModal('modal-locatie')">✕</button>
    <h2 id="loc-titel">New location</h2>

    <div class="form-grid">
      <div class="full"><label>Institution name *</label><input id="f-naam" /></div>
      <div><label>Type</label><input id="f-type" placeholder="e.g. GP practice" /></div>
      <div><label>City</label><input id="f-plaats" /></div>
      <div class="full"><label>Address</label><input id="f-adres" /></div>
      <div><label>Postal code</label><input id="f-postcode" /></div>
      <div><label>Coordinates (for the map)</label>
        <div style="display:flex; gap:6px;">
          <input id="f-lat" placeholder="lat" />
          <input id="f-lng" placeholder="lng" />
          <button type="button" class="secondary" style="white-space:nowrap; padding:8px 10px;" onclick="zoekCoordinaten()">📍 Search</button>
        </div>
        <div id="geocode-status" style="font-size:11.5px; color:var(--grey); margin-top:3px;"></div>
      </div>

      <div class="full"><hr style="border:none; border-top:1px solid var(--border); margin:14px 0;"></div>
      <div><label>Reception phone number</label><input id="f-receptieTelefoon" /></div>
      <div><label>General email address</label><input id="f-algemeenEmail" /></div>
      <div><label>Contact person name</label><input id="f-contactpersoonNaam" /></div>
      <div><label>Contact person phone</label><input id="f-contactpersoonTelefoon" /></div>
      <div class="full"><label>Contact person email</label><input id="f-contactpersoonEmail" /></div>

      <div class="full"><hr style="border:none; border-top:1px solid var(--border); margin:14px 0;"></div>
      <div class="full">
        <div class="checkbox-row"><input type="checkbox" id="f-flyersToegestaan" /><label style="margin:0;">Flyers allowed</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-posterToegestaan" /><label style="margin:0;">Poster allowed</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-voorlichtingPersoneelInteresse" /><label style="margin:0;">Interested in a staff presentation</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-folderClientenInteresse" /><label style="margin:0;">Interested in client information leaflets</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-infoPakketGeleverd" /><label style="margin:0;">Has received a C.A. info pack (front desk/mailbox or in person)</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-heeftFolderrek" /><label style="margin:0;">Already has a leaflet rack</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-wilFolderrek" /><label style="margin:0;">Wants a leaflet rack</label></div>
        <div class="checkbox-row">
          <input type="checkbox" id="f-contactOnderhoudGewenst" /><label style="margin:0;">Wants regular follow-up contact</label>
          <select id="f-contactOnderhoudMethode" style="width:auto; margin-left:8px;">
            <option value="">method…</option><option value="email">email</option><option value="telefoon">phone</option>
          </select>
        </div>
        <div class="checkbox-row">
          <input type="checkbox" id="f-schermAanwezig" /><label style="margin:0;">Has a screen (e.g. waiting room)</label>
          <select id="f-schermOrientatie" style="width:auto; margin-left:8px;">
            <option value="">orientation…</option><option value="horizontaal">landscape</option><option value="verticaal">portrait</option>
          </select>
        </div>
        <div class="checkbox-row"><input type="checkbox" id="f-schermAnimatieInteresse" /><label style="margin:0;">Interested in on-screen animation</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-isInrichting" /><label style="margin:0;">This is a treatment/residential facility</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-heeftClientenBibliotheek" /><label style="margin:0;">Has a client library</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-literatuurBehoefteCA_AA" /><label style="margin:0;">Needs C.A./A.A. literature</label></div>
      </div>

      <div class="full"><label>Note</label><textarea id="f-notitie" rows="2"></textarea></div>
    </div>

    <div style="margin-top:16px; display:flex; gap:8px; justify-content:space-between;">
      <button id="btn-verwijder-locatie" class="secondary" style="display:none; color:#c9432f; border-color:#c9432f;" onclick="verwijderLocatie()">Delete</button>
      <div style="display:flex; gap:8px; margin-left:auto;">
        <button class="secondary" onclick="sluitModal('modal-locatie')">Cancel</button>
        <button class="primary" onclick="opslaanLocatie()">Save</button>
      </div>
    </div>

    <div id="detail-activiteiten" style="display:none; margin-top:22px; border-top:1px solid var(--border); padding-top:16px;">
      <div class="toolbar" style="margin-bottom:6px;">
        <strong>Activity timeline</strong>
        <button class="secondary" onclick="toonActiviteitForm()">+ Add activity</button>
      </div>
      <div id="activiteit-form" style="display:none; background:var(--primary-light-95); border-radius:8px; padding:12px; margin-bottom:12px;">
        <div class="form-grid">
          <div><label>Date</label><input type="date" id="a-datum" /></div>
          <div><label>Type</label>
            <select id="a-type">
              <option value="bezoek">Visit</option>
              <option value="folders_bijgevuld">Leaflets restocked</option>
              <option value="poster_gecontroleerd">Poster checked</option>
              <option value="telefonisch_contact">Phone contact</option>
              <option value="voorlichting_gegeven">Presentation given</option>
              <option value="wijziging_gesignaleerd">Change noticed (e.g. new screen/staff)</option>
              <option value="anders">Other</option>
            </select>
          </div>
          <div class="full"><label>Description</label><textarea id="a-omschrijving" rows="2"></textarea></div>
        </div>
        <div style="text-align:right; margin-top:8px;"><button class="primary" onclick="opslaanActiviteit()">Add</button></div>
      </div>
      <div id="activiteiten-lijst"></div>
    </div>
  </div>
</div>

<!-- ===== Modal: new campaign ===== -->
<div id="modal-campagne" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-campagne')">
  <div class="modal">
    <button class="modal-close" onclick="sluitModal('modal-campagne')">✕</button>
    <h2 id="c-kop">New campaign</h2>
    <label>Name</label><input id="c-naam" />
    <label>Date</label><input id="c-datum" type="date" />
    <label>Channel</label><input id="c-kanaal" value="Laposta" list="c-kanaal-lijst" /><datalist id="c-kanaal-lijst"></datalist>
    <label>Description</label><textarea id="c-omschrijving" rows="2"></textarea>
    <label>Attachments</label>
    <input type="file" id="c-bijlage-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt,.eml,.msg" style="display:none;" onchange="bijlageUploaden('c')" />
    <button type="button" class="secondary" onclick="document.getElementById('c-bijlage-input').click()">+ Add attachment</button>
    <div id="c-bijlage-status" style="font-size:12px; color:var(--grey); margin-top:4px;"></div>
    <div id="c-bijlage-lijst" style="margin-top:6px;"></div>
    <div style="margin-top:14px; text-align:right;">
      <button class="primary" id="c-opslaan" onclick="opslaanCampagne()">Create</button>
    </div>
  </div>
</div>

<script>
const isAdmin = <?= heeft_rol(['admin']) ? 'true' : 'false' ?>;
// Which parts are on (IT Settings). A tab of a part that is switched off falls back to the Customer directory.
const MODULES = <?= modules_js() ?>;
const VIEW_MODULE = { bulk: 'bulk', campagnes: 'campagnes', targets: 'targets', campagne_ideeen: 'ideeen' };
const magFysiekGoedkeuren = <?= heeft_rol(['admin', 'media_coordinator']) ? 'true' : 'false' ?>;
const magOnlineGoedkeuren = <?= heeft_rol(['admin', 'social_media_coordinator']) ? 'true' : 'false' ?>;
let locaties = [];
let huidigeLocatieId = null;

function toonView(v) {
  if (VIEW_MODULE[v] && !MODULES[VIEW_MODULE[v]]) v = 'lijst';
  ['lijst','bulk','campagnes','targets','campagne_ideeen'].forEach(x => document.getElementById('view-' + x).style.display = x === v ? '' : 'none');
  // Search, sort, clean up duplicates and + New location only belong to the Customer directory.
  document.getElementById('lijst-tools').style.display = v === 'lijst' ? '' : 'none';
  // The button row (statistics, Photo Anonymizer, …) only belongs to Campaigns.
  document.getElementById('campagnes-tools').style.display = v === 'campagnes' ? '' : 'none';
  if (v === 'campagnes') laadCampagnes();
  if (v === 'targets') laadTargets();
  if (v === 'campagne_ideeen') laadIdeeen();
}

function sluitModal(id) { document.getElementById(id).style.display = 'none'; }

// ---- Customer directory ----------------------------------------------------

async function laadLocaties() {
  const res = await fetch('api_locations.php?action=list');
  const data = await res.json();
  locaties = data.locaties;
  renderLijst();
}

function renderLijst() {
  const zoek = document.getElementById('zoek').value.toLowerCase();
  const sortering = document.getElementById('sorteer').value;
  const sorteerFuncties = {
    'instantie-az': (a, b) => a.naam.localeCompare(b.naam),
    'instantie-za': (a, b) => b.naam.localeCompare(a.naam),
    'plaats-az': (a, b) => (a.plaats || '').localeCompare(b.plaats || ''),
    'plaats-za': (a, b) => (b.plaats || '').localeCompare(a.plaats || ''),
    'toegevoegd-nieuw': (a, b) => (b.createdAt || 0) - (a.createdAt || 0),
    'toegevoegd-oud': (a, b) => (a.createdAt || 0) - (b.createdAt || 0),
    'activiteit-nieuw': (a, b) => (b.laatsteActiviteit || '').localeCompare(a.laatsteActiviteit || ''),
    'activiteit-oud': (a, b) => (a.laatsteActiviteit || '9999-99-99').localeCompare(b.laatsteActiviteit || '9999-99-99'),
    'activiteiten-hoog': (a, b) => (b.aantalActiviteiten || 0) - (a.aantalActiviteiten || 0),
    'activiteiten-laag': (a, b) => (a.aantalActiviteiten || 0) - (b.aantalActiviteiten || 0),
  };
  const rows = locaties
    .filter(l => !zoek || l.naam.toLowerCase().includes(zoek) || (l.plaats || '').toLowerCase().includes(zoek))
    .sort(sorteerFuncties[sortering] || sorteerFuncties['instantie-az'])
    .map(l => `
      <tr onclick="openLocatie('${l.id}')">
        <td><span class="status-dot ${l.statusKleur}"></span></td>
        <td>${escapeHtml(l.naam)}</td>
        <td>${escapeHtml(l.plaats || '')}</td>
        <td>${escapeHtml(l.contact.contactpersoonNaam || '—')}</td>
        <td>${l.laatsteActiviteit ? formatDatum(l.laatsteActiviteit) + ' (' + l.dagenSindsLaatsteActiviteit + 'd)' : '<span class="badge grijs">none yet</span>'}</td>
        <td>${l.aantalActiviteiten}</td>
      </tr>`).join('');
  document.getElementById('lijst-body').innerHTML = rows || '<tr><td colspan="6">No locations found.</td></tr>';
}

function escapeHtml(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }

let datumformaatVolgorde = 'dmy'; // 'dmy' | 'mdy' | 'ymd' — loaded via laadInstellingenLocations()
function formatDatum(iso) {
  const d = new Date(iso);
  if (isNaN(d.getTime())) return '';
  const dd = String(d.getDate()).padStart(2, '0');
  const mm = String(d.getMonth() + 1).padStart(2, '0');
  const yy = d.getFullYear();
  if (datumformaatVolgorde === 'mdy') return `${mm}-${dd}-${yy}`;
  if (datumformaatVolgorde === 'ymd') return `${yy}-${mm}-${dd}`;
  return `${dd}-${mm}-${yy}`;
}
async function laadInstellingenLocations() {
  const res = await fetch('api_members.php?action=instellingen_get', { cache: 'no-store' });
  const data = await res.json();
  datumformaatVolgorde = data.instellingen.datumformaat || 'dmy';
}

function leegFormulier() {
  ['naam','type','plaats','adres','postcode','lat','lng','receptieTelefoon','algemeenEmail',
   'contactpersoonNaam','contactpersoonTelefoon','contactpersoonEmail','notitie'].forEach(id => document.getElementById('f-' + id).value = '');
  ['flyersToegestaan','posterToegestaan','voorlichtingPersoneelInteresse','folderClientenInteresse','infoPakketGeleverd','heeftFolderrek',
   'wilFolderrek','contactOnderhoudGewenst','schermAanwezig','schermAnimatieInteresse','isInrichting',
   'heeftClientenBibliotheek','literatuurBehoefteCA_AA'].forEach(id => document.getElementById('f-' + id).checked = false);
  document.getElementById('f-contactOnderhoudMethode').value = '';
  document.getElementById('f-schermOrientatie').value = '';
}

function openNieuweLocatie() {
  huidigeLocatieId = null;
  leegFormulier();
  document.getElementById('loc-titel').textContent = 'New location';
  document.getElementById('detail-activiteiten').style.display = 'none';
  document.getElementById('btn-verwijder-locatie').style.display = 'none';
  document.getElementById('modal-locatie').style.display = 'flex';
}

async function openLocatie(id) {
  const res = await fetch('api_locations.php?action=get&id=' + encodeURIComponent(id));
  const data = await res.json();
  const l = data.locatie;
  huidigeLocatieId = l.id;
  document.getElementById('loc-titel').textContent = l.naam;

  document.getElementById('f-naam').value = l.naam;
  document.getElementById('f-type').value = l.type || '';
  document.getElementById('f-plaats').value = l.plaats || '';
  document.getElementById('f-adres').value = l.adres || '';
  document.getElementById('f-postcode').value = l.postcode || '';
  document.getElementById('f-lat').value = l.lat ?? '';
  document.getElementById('f-lng').value = l.lng ?? '';
  document.getElementById('f-receptieTelefoon').value = l.contact.receptieTelefoon || '';
  document.getElementById('f-algemeenEmail').value = l.contact.algemeenEmail || '';
  document.getElementById('f-contactpersoonNaam').value = l.contact.contactpersoonNaam || '';
  document.getElementById('f-contactpersoonTelefoon').value = l.contact.contactpersoonTelefoon || '';
  document.getElementById('f-contactpersoonEmail').value = l.contact.contactpersoonEmail || '';
  document.getElementById('f-notitie').value = l.notitie || '';
  Object.entries(l.acties).forEach(([k, v]) => {
    const el = document.getElementById('f-' + k);
    if (!el) return;
    if (el.type === 'checkbox') el.checked = !!v; else el.value = v || '';
  });

  document.getElementById('detail-activiteiten').style.display = '';
  document.getElementById('btn-verwijder-locatie').style.display = isAdmin ? 'inline-block' : 'none';
  document.getElementById('activiteit-form').style.display = 'none';
  renderActiviteiten(l.activiteiten);
  document.getElementById('modal-locatie').style.display = 'flex';
}

function verzamelFormulier() {
  return {
    naam: document.getElementById('f-naam').value.trim(),
    type: document.getElementById('f-type').value,
    plaats: document.getElementById('f-plaats').value,
    adres: document.getElementById('f-adres').value,
    postcode: document.getElementById('f-postcode').value,
    lat: document.getElementById('f-lat').value || null,
    lng: document.getElementById('f-lng').value || null,
    notitie: document.getElementById('f-notitie').value,
    contact: {
      receptieTelefoon: document.getElementById('f-receptieTelefoon').value,
      algemeenEmail: document.getElementById('f-algemeenEmail').value,
      contactpersoonNaam: document.getElementById('f-contactpersoonNaam').value,
      contactpersoonTelefoon: document.getElementById('f-contactpersoonTelefoon').value,
      contactpersoonEmail: document.getElementById('f-contactpersoonEmail').value,
    },
    acties: {
      flyersToegestaan: document.getElementById('f-flyersToegestaan').checked,
      posterToegestaan: document.getElementById('f-posterToegestaan').checked,
      voorlichtingPersoneelInteresse: document.getElementById('f-voorlichtingPersoneelInteresse').checked,
      folderClientenInteresse: document.getElementById('f-folderClientenInteresse').checked,
      infoPakketGeleverd: document.getElementById('f-infoPakketGeleverd').checked,
      heeftFolderrek: document.getElementById('f-heeftFolderrek').checked,
      wilFolderrek: document.getElementById('f-wilFolderrek').checked,
      contactOnderhoudGewenst: document.getElementById('f-contactOnderhoudGewenst').checked,
      contactOnderhoudMethode: document.getElementById('f-contactOnderhoudMethode').value,
      schermAanwezig: document.getElementById('f-schermAanwezig').checked,
      schermOrientatie: document.getElementById('f-schermOrientatie').value,
      schermAnimatieInteresse: document.getElementById('f-schermAnimatieInteresse').checked,
      isInrichting: document.getElementById('f-isInrichting').checked,
      heeftClientenBibliotheek: document.getElementById('f-heeftClientenBibliotheek').checked,
      literatuurBehoefteCA_AA: document.getElementById('f-literatuurBehoefteCA_AA').checked,
    },
  };
}

async function zoekCoordinaten() {
  const adres = document.getElementById('f-adres').value;
  const postcode = document.getElementById('f-postcode').value;
  const plaats = document.getElementById('f-plaats').value;
  const statusEl = document.getElementById('geocode-status');
  if (!adres && !plaats) { statusEl.textContent = 'Enter an address or city first.'; return; }

  statusEl.textContent = 'Searching…';
  const params = new URLSearchParams({ adres, postcode, plaats });
  try {
    const res = await fetch('api_locations.php?action=geocode&' + params.toString());
    const data = await res.json();
    if (data.gevonden) {
      document.getElementById('f-lat').value = data.lat;
      document.getElementById('f-lng').value = data.lng;
      statusEl.textContent = '✓ Found: ' + (data.label || (data.lat + ', ' + data.lng));
    } else {
      statusEl.textContent = 'Not found — enter the coordinates manually if needed.';
    }
  } catch (e) {
    statusEl.textContent = 'Search failed — enter the coordinates manually if needed.';
  }
}

async function opslaanLocatie() {
  const body = verzamelFormulier();
  if (!body.naam) { alert('The institution\'s name is required.'); return; }

  // Automatically geocode if no coordinates have been entered yet, so the
  // location also appears on the map without anyone having to look it up
  // themselves. If it fails, we simply save without coordinates.
  if (!body.lat || !body.lng) {
    try {
      const params = new URLSearchParams({ adres: body.adres, postcode: body.postcode, plaats: body.plaats });
      const res = await fetch('api_locations.php?action=geocode&' + params.toString());
      const data = await res.json();
      if (data.gevonden) { body.lat = data.lat; body.lng = data.lng; }
    } catch (e) { /* not a problem, just save without coordinates */ }
  }

  const url = huidigeLocatieId
    ? 'api_locations.php?action=update&id=' + encodeURIComponent(huidigeLocatieId)
    : 'api_locations.php?action=create';
  const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  if (!res.ok) { alert('Save failed.'); return; }
  sluitModal('modal-locatie');
  laadLocaties();
}

async function verwijderLocatie() {
  if (!huidigeLocatieId) return;
  if (!confirm('Permanently delete this location? All activities linked to it will also be removed.')) return;
  await fetch('api_locations.php?action=delete&id=' + encodeURIComponent(huidigeLocatieId), { method: 'POST', credentials: 'same-origin' });
  sluitModal('modal-locatie');
  laadLocaties();
}

// ---- Cleaning up duplicates ---------------------------------------------

async function checkDuplicaten() {
  const res = await fetch('api_locations.php?action=duplicaten_zoeken');
  const data = await res.json();
  if (!data.groepen.length) { alert('No duplicates found (same name + postal code + city).'); return; }

  const aantalTeVerwijderen = data.groepen.reduce((som, g) => som + g.length - 1, 0);
  const overzicht = data.groepen.map(g => `- "${g[0].naam}" (${g.length}x)`).join('\n');
  const bevestiging = confirm(
    `${data.groepen.length} group(s) with duplicates found, ${aantalTeVerwijderen} location(s) will be deleted:\n\n${overzicht}\n\n` +
    `For each group, the location with the most activities is kept (if tied: the oldest one). Continue?`
  );
  if (!bevestiging) return;

  const verwRes = await fetch('api_locations.php?action=duplicaten_verwijderen', { method: 'POST', credentials: 'same-origin' });
  const verwData = await verwRes.json();
  alert(verwData.verwijderd + ' duplicate(s) removed.');
  laadLocaties();
}

// ---- Activities --------------------------------------------------

function renderActiviteiten(activiteiten) {
  const labels = {
    bezoek: 'Visit', folders_bijgevuld: 'Leaflets restocked', poster_gecontroleerd: 'Poster checked',
    telefonisch_contact: 'Phone contact', voorlichting_gegeven: 'Presentation given',
    wijziging_gesignaleerd: 'Change noticed', anders: 'Other',
  };
  const el = document.getElementById('activiteiten-lijst');
  if (!activiteiten.length) { el.innerHTML = '<p style="color:var(--grey); font-size:13px;">No activities recorded yet.</p>'; return; }
  el.innerHTML = activiteiten.map(a => `
    <div class="activity-item">
      <div><strong>${labels[a.type] || a.type}</strong> — ${formatDatum(a.datum)}</div>
      ${a.omschrijving ? `<div>${escapeHtml(a.omschrijving)}</div>` : ''}
      <div class="meta">by ${escapeHtml(a.door)}</div>
    </div>`).join('');
}

function toonActiviteitForm() {
  document.getElementById('a-datum').value = new Date().toISOString().slice(0, 10);
  document.getElementById('activiteit-form').style.display = '';
}

async function opslaanActiviteit() {
  const body = { datum: document.getElementById('a-datum').value, type: document.getElementById('a-type').value, omschrijving: document.getElementById('a-omschrijving').value };
  const res = await fetch('api_locations.php?action=activity_add&id=' + encodeURIComponent(huidigeLocatieId), {
    method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body),
  });
  const data = await res.json();
  if (!res.ok) { alert(data.error || 'Save failed.'); return; }
  document.getElementById('activiteit-form').style.display = 'none';
  document.getElementById('a-omschrijving').value = '';
  renderActiviteiten(data.locatie.activiteiten.sort((a, b) => b.datum.localeCompare(a.datum)));
  laadLocaties();
}

// ---- Bulk import (CSV, Excel, OpenDocument) -----------------------------------------------

let laatstIngelezenRijen = [];
// Columns the import knows; the header row may be in any order.
const BULK_KOLOMMEN = ['naam', 'type', 'adres', 'postcode', 'plaats', 'lat', 'lng', 'receptieTelefoon', 'algemeenEmail', 'contactpersoonNaam', 'contactpersoonTelefoon', 'contactpersoonEmail', 'flyersToegestaan', 'posterToegestaan', 'voorlichtingPersoneelInteresse', 'folderClientenInteresse', 'infoPakketGeleverd', 'heeftFolderrek', 'wilFolderrek', 'contactOnderhoudGewenst', 'contactOnderhoudMethode', 'schermAanwezig', 'schermOrientatie', 'schermAnimatieInteresse', 'isInrichting', 'heeftClientenBibliotheek', 'literatuurBehoefteCA_AA', 'notitie', 'laatsteActiviteitDatum', 'laatsteActiviteitType', 'laatsteActiviteitOmschrijving'];
const bulkSleutel = (h) => String(h).toLowerCase().replace(/[\s_-]+/g, '');
const BULK_KAART = new Map(BULK_KOLOMMEN.map(k => [bulkSleutel(k), k]));
const BULK_MAX_RIJEN = 5000;
const BULK_TEKST = {
  lezen: 'Reading file…',
  blad: 'sheet',
  leeg: 'The file is empty.',
  geen_rijen: 'The file has a header row but no data rows.',
  te_groot: 'The file is too large (maximum 15 MB).',
  te_veel_rijen: 'The file has too many rows (maximum 5000 at a time). Split it into several files.',
  versleuteld: 'This file is password protected. Save it without a password and try again.',
  beschadigd: 'This file seems damaged or incomplete. Open it in Excel or LibreOffice and save it again.',
  browser: 'This browser cannot read this file type. Use a recent version of Chrome, Edge, Firefox or Safari, or upload a CSV file.',
  xls_oud: 'This is a very old Excel format (Excel 5/95). Open it in Excel or LibreOffice and save it as .xlsx.',
  html: 'This is not a real Excel file but a web page or XML file. Open it in Excel or LibreOffice and save it as .xlsx.',
  onbekend: 'This file type cannot be read. Use .xlsx, .xls, .ods, .ots or .csv (UTF-8).',
  onleesbaar: 'The file could not be read.',
  geen_naam: 'No “naam” column found. The first row of the file must be the header row from the template (naam, type, adres, …).',
  gevonden: 'Columns found',
  genegeerd: 'These columns are not used',
  meerBladen: (n) => `This file has ${n} sheets; only the first sheet is read.`,
  zonderNaam: (n, lijst) => `${n === 1 ? '1 row has' : n + ' rows have'} no name and will not be imported (row ${lijst}).`,
  rijenGevonden: (n) => `${n} rows found. Check the first few and click import.`,
  importeer: (n) => `Import ${n} locations`,
  bezig: 'Importing…',
  mislukt: (status) => `Import failed${status ? ' (HTTP ' + status + ')' : ''}. Please try again.`,
  klaar: (n) => `${n} locations imported.`,
  fouten: 'Errors — these rows were not imported:',
  letOp: 'Please check these values — the locations were imported:',
};

// Zet de kolomnamen uit het bestand om naar de namen die de import kent (hoofdletters/spaties/streepjes maken niet uit)
// en geef de kolommen terug die genegeerd worden.
function bulkKolommen(rijen, kolomnamen) {
  const kaart = new Map(), genegeerd = [];
  for (const k of kolomnamen) {
    if (!String(k).trim()) continue;
    const c = BULK_KAART.get(bulkSleutel(k));
    if (c && ![...kaart.values()].includes(c)) kaart.set(k, c); else genegeerd.push(k);
  }
  return {
    genegeerd,
    heeftNaam: [...kaart.values()].includes('naam'),
    rijen: rijen.map((r, i) => { const o = {}; for (const [k, c] of kaart) o[c] = r[k] == null ? '' : String(r[k]); o._rij = r._rij || i + 2; return o; }),
  };
}

let bulkVolgnr = 0;

document.getElementById('csvInput').addEventListener('change', async (e) => {
  const file = e.target.files[0];
  const volgnr = ++bulkVolgnr;
  const uit = document.getElementById('bulk-preview');
  laatstIngelezenRijen = [];
  if (!file) { uit.innerHTML = ''; return; }
  uit.innerHTML = `<p>${BULK_TEKST.lezen}</p>`;
  const fout = (html) => { if (volgnr === bulkVolgnr) uit.innerHTML = `<p style="color:var(--status-donkerrood);">${html}</p>`; };
  try {
    const soort = SpreadsheetReader.detect(await file.slice(0, 4096).arrayBuffer());
    let tabel, blad = '', bladen = 1;
    if (soort === 'zip' || soort === 'cfb') {
      const res = await SpreadsheetReader.lees(file);
      tabel = SpreadsheetReader.naarObjecten(res); blad = res.blad; bladen = res.bladen || 1;
    } else if (soort === 'leeg' || soort === 'binair') {
      throw new SpreadsheetReader.LeesFout(soort === 'leeg' ? 'leeg' : 'onbekend');
    } else if (soort === 'markup' && SpreadsheetReader.extensies.test(file.name)) {
      throw new SpreadsheetReader.LeesFout('html');
    } else {
      tabel = await new Promise((ok, nee) => Papa.parse(file, {
        header: true, skipEmptyLines: true, transformHeader: (h) => h.trim(),
        complete: (r) => ok({ kolommen: r.meta.fields || [], rijen: r.data }), error: nee,
      }));
    }
    if (volgnr !== bulkVolgnr) return;
    const k = bulkKolommen(tabel.rijen, tabel.kolommen);
    if (!k.heeftNaam) {
      fout(`${escapeHtml(BULK_TEKST.geen_naam)}<br><span style="font-size:13.5px;">${BULK_TEKST.gevonden}: <em>${escapeHtml(tabel.kolommen.filter(x => String(x).trim()).slice(0, 12).join(', ') || '—')}</em></span>`);
      return;
    }
    if (k.rijen.length > BULK_MAX_RIJEN) throw new SpreadsheetReader.LeesFout('te_veel_rijen');
    if (!k.rijen.length) throw new SpreadsheetReader.LeesFout('geen_rijen');
    laatstIngelezenRijen = k.rijen;
    const zonderNaam = k.rijen.filter(r => !r.naam.trim()).map(r => r._rij);
    const importeerbaar = k.rijen.length - zonderNaam.length;
    const notitie = (t, kleur) => `<p style="color:${kleur || 'var(--grey)'}; font-size:13.5px; margin:6px 0;">${t}</p>`;
    let html = `<p><strong>${escapeHtml(file.name)}</strong>${blad ? ` (${BULK_TEKST.blad} “${escapeHtml(blad)}”)` : ''} — ${BULK_TEKST.rijenGevonden(k.rijen.length)}</p>`;
    if (bladen > 1) html += notitie(escapeHtml(BULK_TEKST.meerBladen(bladen)));
    if (k.genegeerd.length) html += notitie(`${BULK_TEKST.genegeerd}: <em>${k.genegeerd.slice(0, 12).map(escapeHtml).join(', ')}${k.genegeerd.length > 12 ? ', …' : ''}</em>`);
    if (zonderNaam.length) html += notitie('⚠ ' + escapeHtml(BULK_TEKST.zonderNaam(zonderNaam.length, zonderNaam.slice(0, 10).join(', ') + (zonderNaam.length > 10 ? ', …' : ''))), 'var(--status-donkerrood)');
    html += `<table><thead><tr><th>Name</th><th>City</th><th>Contact person</th></tr></thead>
        <tbody>${k.rijen.slice(0, 5).map(r => `<tr><td>${escapeHtml(r.naam)}</td><td>${escapeHtml(r.plaats || '')}</td><td>${escapeHtml(r.contactpersoonNaam || '')}</td></tr>`).join('')}</tbody></table>
        <button class="primary" id="btn-importeer" style="margin-top:12px;"${importeerbaar ? '' : ' disabled'}>${BULK_TEKST.importeer(importeerbaar)}</button>`;
    uit.innerHTML = html;
    document.getElementById('btn-importeer').addEventListener('click', importeerRijen);
  } catch (err) {
    fout(escapeHtml(BULK_TEKST[err && err.code] || BULK_TEKST.onleesbaar));
  }
});

async function importeerRijen() {
  const rijen = laatstIngelezenRijen;
  const knop = document.getElementById('btn-importeer');
  if (!rijen.length || !knop || knop.disabled) return;
  const knopTekst = knop.textContent;
  knop.disabled = true; knop.textContent = BULK_TEKST.bezig;
  let data = null, status = 0;
  try {
    const res = await fetch('api_locations.php?action=bulk_import', {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ rijen }),
    });
    status = res.status;
    data = await res.json();
  } catch (e) { data = null; }
  if (!data || data.error || typeof data.aangemaakt !== 'number') {
    knop.disabled = false; knop.textContent = knopTekst;
    knop.insertAdjacentHTML('beforebegin', `<p style="color:var(--status-donkerrood);">${escapeHtml(data && data.error ? data.error : BULK_TEKST.mislukt(status))}</p>`);
    return;
  }
  const lijst = (titel, items) => items && items.length ? `<p><strong>${titel}</strong></p><ul>${items.map(f => `<li>${escapeHtml(f)}</li>`).join('')}</ul>` : '';
  laatstIngelezenRijen = [];
  document.getElementById('csvInput').value = '';
  document.getElementById('bulk-preview').innerHTML = `<p>${BULK_TEKST.klaar(data.aangemaakt)}</p>` +
    lijst(BULK_TEKST.fouten, data.fouten) + lijst(BULK_TEKST.letOp, data.waarschuwingen);
  laadLocaties();
}

// ---- Attachments widget (campaigns and targets; ideas have their own, same endpoint) ----------
const bijlagen = { c: [], tg: [] };
function bijlagenHtml(lijst) {
  if (!lijst || !lijst.length) return '';
  return '<div style="font-size:12px; margin-top:3px;">' + lijst.map(m => `📎 <a href="api_locations.php?action=materiaal_stream&bestand=${encodeURIComponent(m.pad)}&naam=${encodeURIComponent(m.bestandsnaam)}">${escapeHtml(m.bestandsnaam)}</a>`).join(' &nbsp; ') + '</div>';
}
function bijlageStart(p, lijst) {
  bijlagen[p] = [...(lijst || [])];
  document.getElementById(p + '-bijlage-status').textContent = '';
  document.getElementById(p + '-bijlage-input').value = '';
  bijlageRender(p);
}
function bijlageRender(p) {
  document.getElementById(p + '-bijlage-lijst').innerHTML = bijlagen[p].map((m, i) => `
    <div style="display:flex; justify-content:space-between; align-items:center; padding:3px 0; font-size:12.5px;">
      <span>📎 ${escapeHtml(m.bestandsnaam)}</span>
      <button type="button" class="secondary" style="padding:1px 8px;" onclick="bijlagen['${p}'].splice(${i},1); bijlageRender('${p}');">✕</button>
    </div>`).join('');
}
async function bijlageUploaden(p) {
  const inputEl = document.getElementById(p + '-bijlage-input');
  if (!inputEl.files.length) return;
  const statusEl = document.getElementById(p + '-bijlage-status');
  statusEl.textContent = 'Uploading…';
  const fd = new FormData();
  fd.append('bestand', inputEl.files[0]);
  let res, data = {};
  try { res = await fetch('api_locations.php?action=materiaal_upload', { method: 'POST', credentials: 'same-origin', body: fd }); data = await res.json(); }
  catch (e) { statusEl.textContent = 'Upload failed (connection problem or file too large).'; inputEl.value = ''; return; }
  inputEl.value = '';
  if (!res.ok) { statusEl.textContent = data.error || 'Upload failed.'; return; }
  statusEl.textContent = '✓ added: ' + data.bestandsnaam;
  bijlagen[p].push(data);
  bijlageRender(p);
}

// ---- Campaigns ----------------------------------------------------

async function laadCampagnes() {
  if (!MODULES.campagnes) return;
  const res = await fetch('api_locations.php?action=campaign_list', { cache: 'no-store' });
  const data = await res.json();
  const statusBadge = { wacht_op_goedkeuring: 'geel', goedgekeurd: 'groen', afgewezen: 'rood' };
  const statusLabel = { wacht_op_goedkeuring: 'awaiting approval', goedgekeurd: 'approved', afgewezen: 'rejected' };

  const renderRij = (c, magGoedkeuren) => `
    <tr>
      <td>${escapeHtml(c.naam)}${bijlagenHtml(c.materialen)}</td><td>${formatDatum(c.datum)}</td><td>${escapeHtml(c.kanaal)}</td><td>${c.deelnemers.length}</td>
      <td>
        <span class="badge ${statusBadge[c.status] || 'grijs'}">${statusLabel[c.status] || c.status}</span>
        <button class="secondary" onclick="openNieuweCampagne(${escapeHtml(JSON.stringify(c.type || 'fysiek'))}, ${escapeHtml(JSON.stringify(c))})" title="Edit / add attachments">✎</button>
        ${c.magVerwijderen ? `<button class="secondary" onclick="campagneVerwijderen('${c.id}', ${escapeHtml(JSON.stringify(c.naam))})" title="Delete campaign">🗑</button>` : ''}
        ${c.status === 'wacht_op_goedkeuring' && magGoedkeuren ? `
          <button class="secondary" onclick="campagneGoedkeuren('${c.id}')">✓ Approve</button>
          <button class="secondary" onclick="campagneAfwijzenOpenen('${c.id}')">✕ Reject</button>
        ` : ''}
      </td>
    </tr>`;

  document.getElementById('campagnes-body-fysiek').innerHTML = data.campagnes.filter(c => (c.type || 'fysiek') === 'fysiek').map(c => renderRij(c, magFysiekGoedkeuren)).join('') || '<tr><td colspan="5">No campaigns yet.</td></tr>';
  document.getElementById('campagnes-body-online').innerHTML = data.campagnes.filter(c => c.type === 'online').map(c => renderRij(c, magOnlineGoedkeuren)).join('') || '<tr><td colspan="5">No campaigns yet.</td></tr>';
  laadMails();
  laadSocial();
}

async function laadMails() {
  const body = document.getElementById('mails-body');
  if (!body) return;
  try {
    const res = await fetch('api_mail_builder.php?action=mail_list', { cache: 'no-store', credentials: 'same-origin' });
    const data = await res.json();
    if (!res.ok) { body.innerHTML = '<tr><td colspan="5">' + escapeHtml(data.error || 'Loading failed') + '</td></tr>'; return; }
    const statusTekst = { concept: 'Draft', doorgezet: 'Draft in ', ingepland: 'Scheduled', verzonden: 'Sent' };
    body.innerHTML = data.mails.map(m => `<tr>
      <td><strong>${escapeHtml(m.naam)}</strong></td><td>${escapeHtml(m.onderwerp || '—')}</td>
      <td>${m.uitvoerDatum ? escapeHtml(m.uitvoerDatum + ' ' + (m.uitvoerTijd || '')) : '—'}</td>
      <td>${escapeHtml((statusTekst[m.status] || m.status) + (m.status === 'doorgezet' ? (m.externNaam || '') : ''))}</td>
      <td><a href="mail_builder.php?id=${encodeURIComponent(m.id)}">${m.status === 'ingepland' || m.status === 'verzonden' ? 'View' : 'Open'}</a></td></tr>`).join('') || '<tr><td colspan="5">No email campaigns yet. Click “Build email”.</td></tr>';
  } catch (e) { body.innerHTML = '<tr><td colspan="5">Loading failed.</td></tr>'; }
}

async function laadSocial() {
  const body = document.getElementById('social-body');
  if (!body) return;
  try {
    const res = await fetch('api_social_planner.php?action=social_list', { cache: 'no-store', credentials: 'same-origin' });
    const data = await res.json();
    if (!res.ok) { body.innerHTML = '<tr><td colspan="5">' + escapeHtml(data.error || 'Loading failed') + '</td></tr>'; return; }
    body.innerHTML = data.posts.map(p => `<tr>
      <td><strong>${escapeHtml(p.naam)}</strong></td><td>${escapeHtml((p.netwerken || []).join(', ') || '—')}</td>
      <td>${p.uitvoerDatum ? escapeHtml(p.uitvoerDatum + ' ' + (p.uitvoerTijd || '')) : '—'}</td>
      <td>${escapeHtml(p.statusTekst)}</td>
      <td><a href="social_planner.php?id=${encodeURIComponent(p.id)}">${['concept'].includes(p.status) ? 'Open' : 'View'}</a></td></tr>`).join('') || '<tr><td colspan="5">No social posts yet. Click “Social planner”.</td></tr>';
  } catch (e) { body.innerHTML = '<tr><td colspan="5">Loading failed.</td></tr>'; }
}

async function campagneGoedkeuren(id) {
  await fetch('api_locations.php?action=campaign_goedkeuren&id=' + encodeURIComponent(id), { method: 'POST', credentials: 'same-origin' });
  laadCampagnes();
}

let huidigAfTeWijzenCampagneId = null;
function campagneAfwijzenOpenen(id) {
  huidigAfTeWijzenCampagneId = id;
  document.getElementById('ca-opmerking').value = '';
  document.getElementById('modal-campagne-afwijzen').style.display = 'flex';
}
async function campagneAfwijzenBevestigen() {
  await fetch('api_locations.php?action=campaign_afwijzen&id=' + encodeURIComponent(huidigAfTeWijzenCampagneId), {
    method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ opmerking: document.getElementById('ca-opmerking').value }),
  });
  sluitModal('modal-campagne-afwijzen');
  laadCampagnes();
}

let huidigCampagneType = 'fysiek';
let huidigBewerkCampagneId = null;
function openNieuweCampagne(type, bestaand) {
  huidigCampagneType = type;
  huidigBewerkCampagneId = bestaand ? bestaand.id : null;
  document.getElementById('c-kop').textContent = bestaand ? 'Edit campaign' : 'New campaign';
  document.getElementById('c-opslaan').textContent = bestaand ? 'Save' : 'Create';
  document.getElementById('c-naam').value = bestaand ? bestaand.naam : '';
  document.getElementById('c-datum').value = bestaand ? (bestaand.datum || '') : new Date().toISOString().slice(0, 10);
  document.getElementById('c-kanaal').value = bestaand ? (bestaand.kanaal || '') : (type === 'online' ? 'Online ad' : 'Laposta');
  // Suggestions for the channel of an online campaign (free text is fine too).
  document.getElementById('c-kanaal-lijst').innerHTML = (type === 'online' ? ['Online ad', 'Google Ads', 'Facebook / Instagram ad', 'Website / banner', 'Video / podcast', 'Other online'] : []).map(t => '<option value="' + escapeHtml(t) + '">').join('');
  document.getElementById('c-omschrijving').value = bestaand ? (bestaand.omschrijving || '') : '';
  bijlageStart('c', bestaand ? bestaand.materialen : []);
  document.getElementById('modal-campagne').style.display = 'flex';
}

async function opslaanCampagne() {
  const body = { naam: document.getElementById('c-naam').value, datum: document.getElementById('c-datum').value, kanaal: document.getElementById('c-kanaal').value, omschrijving: document.getElementById('c-omschrijving').value, type: huidigCampagneType, materialen: bijlagen.c };
  if (!body.naam.trim()) { alert('Name is required.'); return; }
  const url = huidigBewerkCampagneId ? 'api_locations.php?action=campaign_update&id=' + encodeURIComponent(huidigBewerkCampagneId) : 'api_locations.php?action=campaign_create';
  const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Save failed.'); return; }
  sluitModal('modal-campagne');
  laadCampagnes();
}

laadInstellingenLocations().then(laadLocaties);

// ---- Targets ----------------------------------------------------

let targetsData = [];

async function laadTargets() {
  if (!MODULES.targets) { targetsData = []; return; }
  if (window.laadMaandTargets) window.laadMaandTargets();
  const res = await fetch('api_locations.php?action=target_list', { cache: 'no-store' });
  const data = await res.json();
  targetsData = data.targets;
  const renderRij = (t) => `
    <tr>
      <td>${escapeHtml(t.naam)}${bijlagenHtml(t.materialen)}</td>
      <td>${escapeHtml(t.omschrijving || '—')}</td>
      <td style="white-space:nowrap;">
        <button class="secondary" onclick="openTargetForm(${escapeHtml(JSON.stringify(t.type || 'fysiek'))}, ${escapeHtml(JSON.stringify(t))})">✎</button>
        <button class="secondary" onclick="targetVerwijderen('${t.id}')">✕</button>
      </td>
    </tr>`;
  document.getElementById('targets-body-fysiek').innerHTML = targetsData.filter(t => (t.type || 'fysiek') === 'fysiek').map(renderRij).join('') || '<tr><td colspan="3">No targets yet.</td></tr>';
  document.getElementById('targets-body-online').innerHTML = targetsData.filter(t => t.type === 'online').map(renderRij).join('') || '<tr><td colspan="3">No targets yet.</td></tr>';
}

let huidigBewerkTargetId = null;
let huidigTargetType = 'fysiek';
function openTargetForm(type, bestaand) {
  huidigTargetType = type;
  huidigBewerkTargetId = bestaand ? bestaand.id : null;
  document.getElementById('target-titel-kop').textContent = bestaand ? 'Edit target' : 'Add target (' + (type === 'online' ? 'online' : 'physical') + ')';
  document.getElementById('tg-naam').value = bestaand ? bestaand.naam : '';
  document.getElementById('tg-omschrijving').value = bestaand ? (bestaand.omschrijving || '') : '';
  bijlageStart('tg', bestaand ? bestaand.materialen : []);
  document.getElementById('modal-target').style.display = 'flex';
}

async function targetOpslaan() {
  const body = { naam: document.getElementById('tg-naam').value, omschrijving: document.getElementById('tg-omschrijving').value, type: huidigTargetType, materialen: bijlagen.tg };
  if (!body.naam.trim()) { alert('Name is required.'); return; }
  const url = huidigBewerkTargetId
    ? 'api_locations.php?action=target_update&id=' + encodeURIComponent(huidigBewerkTargetId)
    : 'api_locations.php?action=target_create';
  const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Save failed.'); return; }
  sluitModal('modal-target');
  laadTargets();
}

async function campagneVerwijderen(id, naam) {
  if (!confirm('Delete campaign "' + naam + '"?\n\nIts participants and attachments are deleted too. Linked emails and social posts stay, but no longer belong to a campaign.')) return;
  const res = await fetch('api_locations.php?action=campaign_delete&id=' + encodeURIComponent(id), { method: 'POST', credentials: 'same-origin' });
  if (!res.ok) { const d = await res.json().catch(() => ({})); alert(d.error || 'Deletion failed.'); return; }
  laadCampagnes();
}

async function targetVerwijderen(id) {
  if (!confirm('Delete this target?')) return;
  const res = await fetch('api_locations.php?action=target_delete&id=' + encodeURIComponent(id), { method: 'POST', credentials: 'same-origin' });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Deletion failed.'); return; }
  laadTargets();
}

// ---- Idea development ----------------------------------------------------

let ideeenData = [];
let huidigBewerkIdeeId = null;
let materialenHuidigIdee = [];
let vervolgactiesHuidigIdee = [];

async function laadIdeeen() {
  if (!MODULES.ideeen) return;
  if (!targetsData.length) await laadTargets();
  const res = await fetch('api_locations.php?action=idee_list', { cache: 'no-store' });
  const data = await res.json();
  ideeenData = data.ideeen;
  renderIdeeen();
}

function renderIdeeen() {
  const vandaag = new Date().toISOString().slice(0, 10);
  const maakKaart = (idee, magAfronden) => {
    const teLaat = idee.deadline && idee.deadline < vandaag && idee.status !== 'afgerond';
    const openVervolgacties = idee.vervolgacties.filter(v => !v.voltooid).length;
    return `
    <div class="card" style="margin-bottom:12px; ${idee.status === 'afgerond' ? 'opacity:0.6;' : ''}">
      <div style="display:flex; justify-content:space-between; align-items:flex-start;">
        <div>
          <strong>${escapeHtml(idee.titel)}</strong>
          <span class="badge ${idee.status === 'afgerond' ? 'groen' : (idee.benaderd ? 'geel' : 'grijs')}">${idee.status === 'afgerond' ? 'done' : (idee.benaderd ? 'contacted' : 'not yet contacted')}</span>
          ${teLaat ? '<span class="badge rood">deadline passed</span>' : ''}
          ${idee.targetNaam ? `<div style="font-size:12.5px; color:var(--grey); margin-top:2px;">Target: ${escapeHtml(idee.targetNaam)}</div>` : ''}
          <div style="font-size:12px; color:var(--grey); margin-top:2px;">
            Registered: ${formatDatum(idee.datumRegistratie)}
            ${idee.datumEersteContact ? ' — First contact: ' + formatDatum(idee.datumEersteContact) : ''}
            ${idee.deadline ? ' — Deadline: ' + formatDatum(idee.deadline) : ''}
          </div>
          ${idee.materialen.length ? `<div style="font-size:12.5px; margin-top:6px;">📎 ${idee.materialen.map(m => `<a href="api_locations.php?action=materiaal_stream&bestand=${encodeURIComponent(m.pad)}&naam=${encodeURIComponent(m.bestandsnaam)}" target="_blank">${escapeHtml(m.bestandsnaam)}</a>`).join(', ')}</div>` : ''}
          ${idee.vervolgacties.length ? `
            <div style="margin-top:8px;">
              <strong style="font-size:12.5px;">Follow-up actions (${idee.vervolgacties.length - openVervolgacties}/${idee.vervolgacties.length} done):</strong>
              <ul style="margin:4px 0 0; padding-left:18px; font-size:12.5px;">
                ${idee.vervolgacties.map(v => `<li style="${v.voltooid ? 'text-decoration:line-through; color:var(--grey);' : ''}">${escapeHtml(v.tekst)}${v.datum ? ' — ' + formatDatum(v.datum) : ''}${v.voltooid ? ' ✓ (' + formatDatum(v.voltooidOp) + ')' : ''}</li>`).join('')}
              </ul>
            </div>` : ''}
        </div>
        <div style="white-space:nowrap;">
          ${magAfronden ? `<button class="secondary" onclick="ideeStatusWijzigen('${idee.id}', '${idee.status === 'afgerond' ? 'open' : 'afgerond'}')">${idee.status === 'afgerond' ? '↺ Reopen' : '✓ Mark done'}</button>` : ''}
          <button class="secondary" onclick="openIdeeForm(${escapeHtml(JSON.stringify(idee.type || 'fysiek'))}, ${escapeHtml(JSON.stringify(idee))})">✎</button>
          <button class="secondary" onclick="ideeVerwijderen('${idee.id}')">✕</button>
        </div>
      </div>
    </div>`;
  };

  document.getElementById('ideeen-lijst-fysiek').innerHTML = ideeenData.filter(i => (i.type || 'fysiek') === 'fysiek').map(i => maakKaart(i, magFysiekGoedkeuren)).join('') || '<p style="color:var(--grey);">No ideas submitted yet.</p>';
  document.getElementById('ideeen-lijst-online').innerHTML = ideeenData.filter(i => i.type === 'online').map(i => maakKaart(i, magOnlineGoedkeuren)).join('') || '<p style="color:var(--grey);">No ideas submitted yet.</p>';
}

async function ideeStatusWijzigen(id, status) {
  const res = await fetch('api_locations.php?action=idee_update&id=' + encodeURIComponent(id), {
    method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ status }),
  });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Change failed.'); return; }
  laadIdeeen();
}

let huidigIdeeType = 'fysiek';
async function openIdeeForm(type, bestaand) {
  huidigIdeeType = bestaand ? (bestaand.type || 'fysiek') : type;
  huidigBewerkIdeeId = bestaand ? bestaand.id : null;
  document.getElementById('idee-titel-kop').textContent = bestaand ? 'Edit idea' : 'Submit idea (' + (huidigIdeeType === 'online' ? 'online' : 'physical') + ')';
  document.getElementById('id-titel').value = bestaand ? bestaand.titel : '';
  document.getElementById('id-deadline').value = bestaand ? (bestaand.deadline || '') : '';
  document.getElementById('id-eerstecontact').value = bestaand ? (bestaand.datumEersteContact || '') : '';
  document.getElementById('id-benaderd').checked = bestaand ? bestaand.benaderd : false;
  document.getElementById('id-target-vrij').value = bestaand ? (bestaand.targetId ? '' : (bestaand.targetNaam || '')) : '';

  if (!targetsData.length) await laadTargets();
  const relevanteTargets = targetsData.filter(t => (t.type || 'fysiek') === huidigIdeeType);
  document.getElementById('id-target-select').innerHTML = '<option value="">— choose an existing target —</option>' +
    relevanteTargets.map(t => `<option value="${t.id}" ${bestaand?.targetId === t.id ? 'selected' : ''}>${escapeHtml(t.naam)}</option>`).join('');

  materialenHuidigIdee = bestaand ? [...bestaand.materialen] : [];
  vervolgactiesHuidigIdee = bestaand ? bestaand.vervolgacties.map(v => ({ ...v })) : [];
  renderMaterialenLijst();
  renderVervolgactiesLijst();
  document.getElementById('id-materiaal-status').textContent = '';
  document.getElementById('id-materiaal-input').value = '';

  document.getElementById('modal-idee').style.display = 'flex';
}

function targetSelectGewijzigd() {
  if (document.getElementById('id-target-select').value) document.getElementById('id-target-vrij').value = '';
}

function renderMaterialenLijst() {
  document.getElementById('id-materialen-lijst').innerHTML = materialenHuidigIdee.map((m, i) => `
    <div style="display:flex; justify-content:space-between; align-items:center; padding:3px 0; font-size:12.5px;">
      <span>📎 ${escapeHtml(m.bestandsnaam)}</span>
      <button type="button" class="secondary" style="padding:1px 8px;" onclick="materialenHuidigIdee.splice(${i},1); renderMaterialenLijst();">✕</button>
    </div>`).join('');
}

async function materiaalUploaden() {
  const inputEl = document.getElementById('id-materiaal-input');
  if (!inputEl.files.length) return;
  const statusEl = document.getElementById('id-materiaal-status');
  statusEl.textContent = 'Uploading…';
  const fd = new FormData();
  fd.append('bestand', inputEl.files[0]);
  const res = await fetch('api_locations.php?action=materiaal_upload', { method: 'POST', credentials: 'same-origin', body: fd });
  const data = await res.json();
  inputEl.value = '';
  if (!res.ok) { statusEl.textContent = data.error || 'Upload failed.'; return; }
  statusEl.textContent = '✓ added: ' + data.bestandsnaam;
  materialenHuidigIdee.push(data);
  renderMaterialenLijst();
}

function renderVervolgactiesLijst() {
  document.getElementById('id-vervolgacties-lijst').innerHTML = vervolgactiesHuidigIdee.map((v, i) => `
    <div class="checkbox-row" data-idx="${i}">
      <input type="checkbox" ${v.voltooid ? 'checked' : ''} onchange="vervolgactieToggle(${i}, this.checked)" style="width:auto;" />
      <input class="vv-tekst" placeholder="Action (e.g. send reminder email)" value="${escapeHtml(v.tekst)}" oninput="vervolgactiesHuidigIdee[${i}].tekst = this.value" style="flex:2; ${v.voltooid ? 'text-decoration:line-through; color:var(--grey);' : ''}" />
      <input type="date" class="vv-datum" value="${v.datum || ''}" onchange="vervolgactiesHuidigIdee[${i}].datum = this.value" style="width:150px;" />
      ${v.voltooid ? `<span class="badge groen" style="white-space:nowrap;">✓ ${v.voltooidOp ? formatDatum(v.voltooidOp) : ''}</span>` : ''}
      <button type="button" class="secondary" onclick="vervolgactiesHuidigIdee.splice(${i},1); renderVervolgactiesLijst();">✕</button>
    </div>`).join('');
}

function vervolgactieToggle(i, voltooid) {
  vervolgactiesHuidigIdee[i].voltooid = voltooid;
  vervolgactiesHuidigIdee[i].voltooidOp = voltooid ? new Date().toISOString().slice(0, 10) : null;
  renderVervolgactiesLijst(); // re-render so the strikethrough/badge is immediately correct; still fully editable (unchecking reopens it)
}

function voegVervolgactieToe() {
  vervolgactiesHuidigIdee.push({ id: null, tekst: '', datum: '', voltooid: false, voltooidOp: null });
  renderVervolgactiesLijst();
}

async function ideeOpslaan() {
  const targetSelect = document.getElementById('id-target-select').value;
  const targetVrij = document.getElementById('id-target-vrij').value.trim();
  const body = {
    titel: document.getElementById('id-titel').value,
    type: huidigIdeeType,
    targetId: targetSelect || null,
    targetNaam: targetSelect ? (targetsData.find(t => t.id === targetSelect)?.naam || '') : targetVrij,
    deadline: document.getElementById('id-deadline').value,
    datumEersteContact: document.getElementById('id-eerstecontact').value,
    benaderd: document.getElementById('id-benaderd').checked,
    materialen: materialenHuidigIdee,
    vervolgacties: vervolgactiesHuidigIdee,
  };
  if (!body.titel.trim()) { alert('A plan/title is required.'); return; }
  const url = huidigBewerkIdeeId
    ? 'api_locations.php?action=idee_update&id=' + encodeURIComponent(huidigBewerkIdeeId)
    : 'api_locations.php?action=idee_create';
  const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Save failed.'); return; }
  sluitModal('modal-idee');
  laadIdeeen();
}

async function ideeVerwijderen(id) {
  if (!confirm('Completely delete this idea? Any uploaded materials will also be removed.')) return;
  const res = await fetch('api_locations.php?action=idee_delete&id=' + encodeURIComponent(id), { method: 'POST', credentials: 'same-origin' });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Deletion failed.'); return; }
  laadIdeeen();
}

// URL parameters from the dashboard (?nieuw=1, ?tab=bulk, ?tab=campagnes, ?open=location-id)
const params = new URLSearchParams(location.search);
if (params.get('nieuw') === '1') openNieuweLocatie();
if (params.get('tab')) toonView(params.get('tab'));
if (params.get('open')) openLocatie(params.get('open'));
</script>
</body>
</html>
