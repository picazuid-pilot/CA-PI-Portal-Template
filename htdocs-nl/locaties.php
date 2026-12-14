<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
// Externe hulpmiddelen waar het tabblad Campagnes naar verwijst. Aanpassen kan in district.php met define('FOTO_ANONYMIZER_URL', 'https://…');
$fotoAnonymizerUrl = defined('FOTO_ANONYMIZER_URL') && preg_match('#^https://#i', (string)FOTO_ANONYMIZER_URL) ? FOTO_ANONYMIZER_URL : 'https://picazuid-pilot.github.io/face-anonymizer/';
?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>PI Locaties — <?= htmlspecialchars(DISTRICT_NAME) ?></title>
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
      <button class="secondary" data-view="lijst" onclick="toonView('lijst')">Klantenbestand</button>
      <?php if (module_aan('bulk')): ?><button class="secondary" data-view="bulk" onclick="toonView('bulk')">Bulk-import</button><?php endif; ?>
      <?php if (module_aan('campagnes')): ?><button class="secondary" data-view="campagnes" onclick="toonView('campagnes')">Campagnes</button><?php endif; ?>
      <?php if (module_aan('targets')): ?><button class="secondary" data-view="targets" onclick="toonView('targets')">Targets</button><?php endif; ?>
      <?php if (module_aan('ideeen')): ?><button class="secondary" data-view="campagne_ideeen" onclick="toonView('campagne_ideeen')">Ideeontwikkeling</button><?php endif; ?>
    </div>
    <div class="right" id="lijst-tools">
      <input id="zoek" placeholder="Zoek op naam of plaats…" style="width:220px;" oninput="renderLijst()" />
      <select id="sorteer" onchange="renderLijst()" style="width:auto;">
        <option value="instantie-az">Instantie A-Z</option>
        <option value="instantie-za">Instantie Z-A</option>
        <option value="plaats-az">Plaats A-Z</option>
        <option value="plaats-za">Plaats Z-A</option>
        <option value="toegevoegd-nieuw">Datum toegevoegd (nieuw-oud)</option>
        <option value="toegevoegd-oud">Datum toegevoegd (oud-nieuw)</option>
        <option value="activiteit-nieuw">Datum laatste activiteit (nieuw-oud)</option>
        <option value="activiteit-oud">Datum laatste activiteit (oud-nieuw)</option>
        <option value="activiteiten-hoog">Activiteiten hoog-laag</option>
        <option value="activiteiten-laag">Activiteiten laag-hoog</option>
      </select>
      <?php if (heeft_rol(['admin'])): ?>
      <button class="secondary" onclick="checkDuplicaten()">🧹 Duplicaten opruimen</button>
      <?php endif; ?>
      <button class="primary" onclick="openNieuweLocatie()">+ Nieuwe locatie</button>
    </div>
    <?php // Knoppenrij van het tabblad Campagnes: op dezelfde plek als de zoekbalk bij het Klantenbestand. Nieuwe knoppen komen hier, naast elkaar.
?>
    <div class="right" id="campagnes-tools" style="display:none; flex-basis:100%;">
      <?php if (heeft_rol(['admin', 'voorzitter', 'social_media_coordinator'])): ?>
      <a class="btn-primary" href="campagnestatistieken.php">📊 Campagne statistieken</a>
      <?php endif; ?>
      <a class="btn-primary" href="<?= htmlspecialchars($fotoAnonymizerUrl) ?>" target="_blank" rel="noopener noreferrer" title="Gezichten in foto's onherkenbaar maken voor flyers en social posts (draait volledig in je browser)">📷 Foto Anonymizer</a>
      <a class="btn-primary" href="flyereditor.php" title="Snel een flyer maken met C.A.-logo's en de zin van de 6e Traditie (export als PNG of PDF)">🎨 Flyer-editor</a>
    </div>
  </div>

  <!-- ===== Klantenbestand ===== -->
  <div id="view-lijst" class="card">
    <table>
      <thead>
        <tr><th></th><th>Instantie</th><th>Plaats</th><th>Contactpersoon</th><th>Laatste activiteit</th><th># activiteiten</th></tr>
      </thead>
      <tbody id="lijst-body"><tr><td colspan="6">Laden…</td></tr></tbody>
    </table>
  </div>

  <!-- ===== Bulk-import ===== -->
  <div id="view-bulk" class="card" style="display:none;">
    <h3 style="margin-top:0;">Bulk-locaties importeren</h3>
    <p style="color:var(--grey); font-size:13.5px;">
      Download eerst een sjabloon, vul het aan in Excel, LibreOffice of Google Sheets, en upload het hieronder
      (.xlsx, .xls, .ods, .ots of .csv). Bestaande locaties worden niet herkend/samengevoegd — gebruik dit dus voor nieuwe locaties.
    </p>
    <ul style="color:var(--grey); font-size:13.5px; margin:0 0 12px 18px; padding:0;">
      <li>Ja/nee-kolommen vul je in met <strong>ja</strong> of <strong>nee</strong> (ook yes/no, true/false en 1/0 worden gelezen).</li>
      <li>Datums: JJJJ-MM-DD, of een echte datum in je spreadsheet.</li>
      <li>Alleen het eerste blad wordt gelezen; de eerste rij moet de kopregel uit het sjabloon zijn. Verwijder of overschrijf de voorbeeldrij.</li>
      <li>Telefoonnummers: laat de kolom op <em>tekst</em> staan, anders verdwijnt de nul aan het begin (in het sjabloon staat dat al goed).</li>
    </ul>
    <div style="margin-bottom:10px;">
      <a class="btn-primary" href="templates/locaties_bulk_sjabloon.xlsx" download style="display:inline-block; margin:0 8px 6px 0;">⬇ Excel-sjabloon (.xlsx)</a>
      <a class="btn-primary" href="templates/locaties_bulk_sjabloon.ods" download style="display:inline-block; margin:0 8px 6px 0;">⬇ OpenDocument-sjabloon (.ods)</a>
      <a class="btn-primary" href="templates/locaties_bulk_sjabloon.csv" download style="display:inline-block; margin:0 8px 6px 0;">⬇ CSV-sjabloon</a>
    </div>
    <div>
      <input type="file" id="csvInput" accept=".csv,.xlsx,.xlsm,.xls,.ods,.ots" />
    </div>
    <div id="bulk-preview" style="margin-top:14px;"></div>
  </div>

  <!-- ===== Campagnes ===== -->
  <div id="view-campagnes" class="card" style="display:none;">
    <div class="toolbar" style="margin-bottom:0;">
      <strong>Campagnes — Fysiek</strong>
      <button class="primary" onclick="openNieuweCampagne('fysiek')">+ Nieuwe campagne (fysiek)</button>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Drukwerk, pers, media — goedkeuring door de Media Coördinator.</p>
    <table>
      <thead><tr><th>Campagne</th><th>Datum</th><th>Kanaal</th><th># deelnemers</th><th>Status</th></tr></thead>
      <tbody id="campagnes-body-fysiek"><tr><td colspan="5">Laden…</td></tr></tbody>
    </table>

    <div class="toolbar" style="margin-top:26px; margin-bottom:0;">
      <strong>Andere online campagnes</strong>
      <button class="primary" onclick="openNieuweCampagne('online')">+ Nieuwe campagne (online)</button>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Online reclame (met budget en planning) en andere online acties om C.A. onder de aandacht te brengen — goedkeuring door de Coördinator Social Media. E-mails en social posts hebben hieronder hun eigen overzicht.</p>
    <table>
      <thead><tr><th>Campagne</th><th>Datum</th><th>Kanaal</th><th># deelnemers</th><th>Status</th></tr></thead>
      <tbody id="campagnes-body-online"><tr><td colspan="5">Laden…</td></tr></tbody>
    </table>

    <?php if (heeft_rol(['admin', 'voorzitter', 'social_media_coordinator'])): ?>
    <div class="toolbar" style="margin-top:26px; margin-bottom:0;">
      <strong>E-mailcampagnes</strong>
      <a class="btn-primary" href="mailbouwer.php">✉ E-mail bouwen</a>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Gebouwd met de e-mailbouwer (verzonden via Laposta, Mailchimp, Brevo of als HTML-export). De uitvoerdatum staat automatisch in de Gezamenlijke agenda.</p>
    <table>
      <thead><tr><th>E-mail</th><th>Onderwerp</th><th>Uitvoering</th><th>Status</th><th></th></tr></thead>
      <tbody id="mails-body"><tr><td colspan="5">Laden…</td></tr></tbody>
    </table>

    <div class="toolbar" style="margin-top:26px; margin-bottom:0;">
      <strong>Social posts</strong>
      <a class="btn-primary" href="social.php">📣 Social plannen</a>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Gemaakt met de social planner (foto's en video voor meerdere netwerken tegelijk). Posts met een datum staan automatisch in de Gezamenlijke agenda.</p>
    <table>
      <thead><tr><th>Post</th><th>Netwerken</th><th>Uitvoering</th><th>Status</th><th></th></tr></thead>
      <tbody id="social-body"><tr><td colspan="5">Laden…</td></tr></tbody>
    </table>
    <?php endif; ?>
  </div>

  <!-- ===== Modal: campagne afwijzen ===== -->
  <div id="modal-campagne-afwijzen" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-campagne-afwijzen')">
    <div class="modal">
      <button class="modal-close" onclick="sluitModal('modal-campagne-afwijzen')">✕</button>
      <h2>Campagne afwijzen</h2>
      <label>Toelichting (optioneel, gaat naar de indiener)</label>
      <textarea id="ca-opmerking" rows="2"></textarea>
      <div style="margin-top:14px; text-align:right;">
        <button class="primary" onclick="campagneAfwijzenBevestigen()">Bevestig afwijzen</button>
      </div>
    </div>
  </div>

  <!-- ===== Targets (instanties voor mediacampagnes) ===== -->
  <div id="view-targets" class="card" style="display:none;">
    <?php if (module_aan('targets')) require __DIR__ . '/maandtargets_blok.php'; ?>
    <div class="toolbar" style="margin-bottom:0;">
      <strong>Targets — Fysiek</strong>
      <button class="primary" onclick="openTargetForm('fysiek')">+ Target toevoegen (fysiek)</button>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Drukwerk/media-instanties (bijv. Interplay Media).</p>
    <table>
      <thead><tr><th>Naam</th><th>Omschrijving</th><th></th></tr></thead>
      <tbody id="targets-body-fysiek"><tr><td colspan="3">Laden…</td></tr></tbody>
    </table>

    <div class="toolbar" style="margin-top:26px; margin-bottom:0;">
      <strong>Targets — Online</strong>
      <button class="primary" onclick="openTargetForm('online')">+ Target toevoegen (online)</button>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Social-mediakanalen/-instanties.</p>
    <table>
      <thead><tr><th>Naam</th><th>Omschrijving</th><th></th></tr></thead>
      <tbody id="targets-body-online"><tr><td colspan="3">Laden…</td></tr></tbody>
    </table>
  </div>

  <!-- ===== Modal: target toevoegen/bewerken ===== -->
  <div id="modal-target" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-target')">
    <div class="modal">
      <button class="modal-close" onclick="sluitModal('modal-target')">✕</button>
      <h2 id="target-titel-kop">Target toevoegen</h2>
      <label>Naam</label><input id="tg-naam" />
      <label>Omschrijving</label><textarea id="tg-omschrijving" rows="3"></textarea>
      <label>Bijlagen</label>
      <input type="file" id="tg-bijlage-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt,.eml,.msg" style="display:none;" onchange="bijlageUploaden('tg')" />
      <button type="button" class="secondary" onclick="document.getElementById('tg-bijlage-input').click()">+ Bijlage toevoegen</button>
      <div id="tg-bijlage-status" style="font-size:12px; color:var(--grey); margin-top:4px;"></div>
      <div id="tg-bijlage-lijst" style="margin-top:6px;"></div>
      <div style="margin-top:14px; text-align:right;">
        <button class="primary" onclick="targetOpslaan()">Opslaan</button>
      </div>
    </div>
  </div>

  <!-- ===== Ideeontwikkeling ===== -->
  <div id="view-campagne_ideeen" class="card" style="display:none;">
    <div class="toolbar" style="margin-bottom:0;">
      <strong>Ideeontwikkeling — Fysiek</strong>
      <button class="primary" onclick="openIdeeForm('fysiek')">+ Idee indienen (fysiek)</button>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Uitvoering door de Media Coördinator.</p>
    <div id="ideeen-lijst-fysiek"></div>

    <div class="toolbar" style="margin-top:26px; margin-bottom:0;">
      <strong>Ideeontwikkeling — Online</strong>
      <button class="primary" onclick="openIdeeForm('online')">+ Idee indienen (online)</button>
    </div>
    <p style="color:var(--grey); font-size:12px; margin:4px 0 10px;">Uitvoering door de Coördinator Social Media.</p>
    <div id="ideeen-lijst-online"></div>
  </div>

  <!-- ===== Modal: idee indienen/bewerken ===== -->
  <div id="modal-idee" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-idee')">
    <div class="modal" style="max-width:640px;">
      <button class="modal-close" onclick="sluitModal('modal-idee')">✕</button>
      <h2 id="idee-titel-kop">Idee indienen</h2>

      <label>Plan (bijv. "Advertentie en/of artikel indienen aan Interplay Media")</label>
      <input id="id-titel" />

      <label>Target (instantie, optioneel)</label>
      <div class="form-grid">
        <div<?= module_aan('targets') ? '' : ' style="display:none;"' ?>><select id="id-target-select" onchange="targetSelectGewijzigd()"><option value="">— kies een bestaande target —</option></select></div>
        <div><input id="id-target-vrij" placeholder="Of typ een naam (nog geen target)" /></div>
      </div>

      <div class="form-grid" style="margin-top:8px;">
        <div><label>Deadline voor indienen (optioneel)</label><input id="id-deadline" type="date" /></div>
        <div><label>Datum eerste contact (optioneel)</label><input id="id-eerstecontact" type="date" /></div>
      </div>
      <label style="display:flex; align-items:center; gap:6px; margin-top:8px;">
        <input type="checkbox" id="id-benaderd" style="width:auto;" /> Al benaderd
      </label>

      <label style="margin-top:10px;">Materialen (advertentie-concept, brief, artikel, correspondentie — meerdere mogelijk)</label>
      <input type="file" id="id-materiaal-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt,.eml,.msg" style="display:none;" onchange="materiaalUploaden()" />
      <button type="button" class="secondary" onclick="document.getElementById('id-materiaal-input').click()">+ Materiaal toevoegen</button>
      <div id="id-materiaal-status" style="font-size:12px; color:var(--grey); margin-top:4px;"></div>
      <div id="id-materialen-lijst" style="margin-top:6px;"></div>

      <label style="margin-top:10px;">Vervolgacties</label>
      <div id="id-vervolgacties-lijst"></div>
      <button type="button" class="secondary" onclick="voegVervolgactieToe()">+ Vervolgactie toevoegen</button>

      <div style="margin-top:14px; text-align:right;">
        <button class="primary" onclick="ideeOpslaan()">Opslaan</button>
      </div>
    </div>
  </div>

</div>

<!-- ===== Modal: locatie detail / bewerken ===== -->
<div id="modal-locatie" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-locatie')">
  <div class="modal" style="max-width:680px;">
    <button class="modal-close" onclick="sluitModal('modal-locatie')">✕</button>
    <h2 id="loc-titel">Nieuwe locatie</h2>

    <div class="form-grid">
      <div class="full"><label>Naam instantie *</label><input id="f-naam" /></div>
      <div><label>Type</label><input id="f-type" placeholder="bijv. huisartsenpraktijk" /></div>
      <div><label>Plaats</label><input id="f-plaats" /></div>
      <div class="full"><label>Adres</label><input id="f-adres" /></div>
      <div><label>Postcode</label><input id="f-postcode" /></div>
      <div><label>Coördinaten (voor de kaart)</label>
        <div style="display:flex; gap:6px;">
          <input id="f-lat" placeholder="lat" />
          <input id="f-lng" placeholder="lng" />
          <button type="button" class="secondary" style="white-space:nowrap; padding:8px 10px;" onclick="zoekCoordinaten()">📍 Zoeken</button>
        </div>
        <div id="geocode-status" style="font-size:11.5px; color:var(--grey); margin-top:3px;"></div>
      </div>

      <div class="full"><hr style="border:none; border-top:1px solid var(--border); margin:14px 0;"></div>
      <div><label>Receptie telefoonnummer</label><input id="f-receptieTelefoon" /></div>
      <div><label>Algemeen e-mailadres</label><input id="f-algemeenEmail" /></div>
      <div><label>Naam contactpersoon</label><input id="f-contactpersoonNaam" /></div>
      <div><label>Telefoon contactpersoon</label><input id="f-contactpersoonTelefoon" /></div>
      <div class="full"><label>E-mail contactpersoon</label><input id="f-contactpersoonEmail" /></div>

      <div class="full"><hr style="border:none; border-top:1px solid var(--border); margin:14px 0;"></div>
      <div class="full">
        <div class="checkbox-row"><input type="checkbox" id="f-flyersToegestaan" /><label style="margin:0;">Flyers plaatsen toegestaan</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-posterToegestaan" /><label style="margin:0;">Poster ophangen toegestaan</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-voorlichtingPersoneelInteresse" /><label style="margin:0;">Interesse in voorlichting voor personeel</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-folderClientenInteresse" /><label style="margin:0;">Interesse in informatiefolders voor cliënten</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-infoPakketGeleverd" /><label style="margin:0;">Heeft een C.A. infopakket ontvangen (balie/brievenbus of fysiek)</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-heeftFolderrek" /><label style="margin:0;">Heeft al een folderrek</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-wilFolderrek" /><label style="margin:0;">Wil een folderrek</label></div>
        <div class="checkbox-row">
          <input type="checkbox" id="f-contactOnderhoudGewenst" /><label style="margin:0;">Regelmatig contact onderhouden</label>
          <select id="f-contactOnderhoudMethode" style="width:auto; margin-left:8px;">
            <option value="">methode…</option><option value="email">e-mail</option><option value="telefoon">telefoon</option>
          </select>
        </div>
        <div class="checkbox-row">
          <input type="checkbox" id="f-schermAanwezig" /><label style="margin:0;">Scherm aanwezig (bijv. wachtkamer)</label>
          <select id="f-schermOrientatie" style="width:auto; margin-left:8px;">
            <option value="">oriëntatie…</option><option value="horizontaal">horizontaal</option><option value="verticaal">verticaal</option>
          </select>
        </div>
        <div class="checkbox-row"><input type="checkbox" id="f-schermAnimatieInteresse" /><label style="margin:0;">Interesse in animatie op scherm</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-isInrichting" /><label style="margin:0;">Betreft een inrichting</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-heeftClientenBibliotheek" /><label style="margin:0;">Heeft cliëntenbibliotheek</label></div>
        <div class="checkbox-row"><input type="checkbox" id="f-literatuurBehoefteCA_AA" /><label style="margin:0;">Behoefte aan CA/AA-literatuur</label></div>
      </div>

      <div class="full"><label>Notitie</label><textarea id="f-notitie" rows="2"></textarea></div>
    </div>

    <div style="margin-top:16px; display:flex; gap:8px; justify-content:space-between;">
      <button id="btn-verwijder-locatie" class="secondary" style="display:none; color:#c9432f; border-color:#c9432f;" onclick="verwijderLocatie()">Verwijderen</button>
      <div style="display:flex; gap:8px; margin-left:auto;">
        <button class="secondary" onclick="sluitModal('modal-locatie')">Annuleren</button>
        <button class="primary" onclick="opslaanLocatie()">Opslaan</button>
      </div>
    </div>

    <div id="detail-activiteiten" style="display:none; margin-top:22px; border-top:1px solid var(--border); padding-top:16px;">
      <div class="toolbar" style="margin-bottom:6px;">
        <strong>Activiteiten-tijdlijn</strong>
        <button class="secondary" onclick="toonActiviteitForm()">+ Activiteit toevoegen</button>
      </div>
      <div id="activiteit-form" style="display:none; background:var(--primary-light-95); border-radius:8px; padding:12px; margin-bottom:12px;">
        <div class="form-grid">
          <div><label>Datum</label><input type="date" id="a-datum" /></div>
          <div><label>Type</label>
            <select id="a-type">
              <option value="bezoek">Bezoek</option>
              <option value="folders_bijgevuld">Folders bijgevuld</option>
              <option value="poster_gecontroleerd">Poster gecontroleerd</option>
              <option value="telefonisch_contact">Telefonisch contact</option>
              <option value="voorlichting_gegeven">Voorlichting gegeven</option>
              <option value="wijziging_gesignaleerd">Wijziging gesignaleerd (bijv. nieuw scherm/personeel)</option>
              <option value="anders">Anders</option>
            </select>
          </div>
          <div class="full"><label>Omschrijving</label><textarea id="a-omschrijving" rows="2"></textarea></div>
        </div>
        <div style="text-align:right; margin-top:8px;"><button class="primary" onclick="opslaanActiviteit()">Toevoegen</button></div>
      </div>
      <div id="activiteiten-lijst"></div>
    </div>
  </div>
</div>

<!-- ===== Modal: nieuwe campagne ===== -->
<div id="modal-campagne" class="modal-backdrop" style="display:none;" onclick="if(event.target===this) sluitModal('modal-campagne')">
  <div class="modal">
    <button class="modal-close" onclick="sluitModal('modal-campagne')">✕</button>
    <h2 id="c-kop">Nieuwe campagne</h2>
    <label>Naam</label><input id="c-naam" />
    <label>Datum</label><input id="c-datum" type="date" />
    <label>Kanaal</label><input id="c-kanaal" value="Laposta" list="c-kanaal-lijst" /><datalist id="c-kanaal-lijst"></datalist>
    <label>Omschrijving</label><textarea id="c-omschrijving" rows="2"></textarea>
    <label>Bijlagen</label>
    <input type="file" id="c-bijlage-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt,.eml,.msg" style="display:none;" onchange="bijlageUploaden('c')" />
    <button type="button" class="secondary" onclick="document.getElementById('c-bijlage-input').click()">+ Bijlage toevoegen</button>
    <div id="c-bijlage-status" style="font-size:12px; color:var(--grey); margin-top:4px;"></div>
    <div id="c-bijlage-lijst" style="margin-top:6px;"></div>
    <div style="margin-top:14px; text-align:right;">
      <button class="primary" id="c-opslaan" onclick="opslaanCampagne()">Aanmaken</button>
    </div>
  </div>
</div>

<script>
const isAdmin = <?= heeft_rol(['admin']) ? 'true' : 'false' ?>;
// Welke onderdelen aan staan (IT-Instellingen). Een tabblad van een uitgezet onderdeel valt terug op het Klantenbestand.
const MODULES = <?= modules_js() ?>;
const VIEW_MODULE = { bulk: 'bulk', campagnes: 'campagnes', targets: 'targets', campagne_ideeen: 'ideeen' };
const magFysiekGoedkeuren = <?= heeft_rol(['admin', 'media_coordinator']) ? 'true' : 'false' ?>;
const magOnlineGoedkeuren = <?= heeft_rol(['admin', 'social_media_coordinator']) ? 'true' : 'false' ?>;
let locaties = [];
let huidigeLocatieId = null;

function toonView(v) {
  if (VIEW_MODULE[v] && !MODULES[VIEW_MODULE[v]]) v = 'lijst';
  ['lijst','bulk','campagnes','targets','campagne_ideeen'].forEach(x => document.getElementById('view-' + x).style.display = x === v ? '' : 'none');
  // Zoeken, sorteren, duplicaten opruimen en + Nieuwe locatie horen alleen bij het Klantenbestand.
  document.getElementById('lijst-tools').style.display = v === 'lijst' ? '' : 'none';
  // De knoppenrij (statistieken, Foto Anonymizer, …) hoort alleen bij Campagnes.
  document.getElementById('campagnes-tools').style.display = v === 'campagnes' ? '' : 'none';
  if (v === 'campagnes') laadCampagnes();
  if (v === 'targets') laadTargets();
  if (v === 'campagne_ideeen') laadIdeeen();
}

function sluitModal(id) { document.getElementById(id).style.display = 'none'; }

// ---- Klantenbestand ----------------------------------------------------

async function laadLocaties() {
  const res = await fetch('api_locaties.php?action=list');
  const data = await res.json();
  locaties = data.locaties;
  renderLijst();
}

function renderLijst() {
  const zoek = document.getElementById('zoek').value.toLowerCase();
  const sortering = document.getElementById('sorteer').value;
  const sorteerFuncties = {
    'instantie-az': (a, b) => a.naam.localeCompare(b.naam, 'nl'),
    'instantie-za': (a, b) => b.naam.localeCompare(a.naam, 'nl'),
    'plaats-az': (a, b) => (a.plaats || '').localeCompare(b.plaats || '', 'nl'),
    'plaats-za': (a, b) => (b.plaats || '').localeCompare(a.plaats || '', 'nl'),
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
        <td>${l.laatsteActiviteit ? formatDatum(l.laatsteActiviteit) + ' (' + l.dagenSindsLaatsteActiviteit + 'd)' : '<span class="badge grijs">nog geen</span>'}</td>
        <td>${l.aantalActiviteiten}</td>
      </tr>`).join('');
  document.getElementById('lijst-body').innerHTML = rows || '<tr><td colspan="6">Geen locaties gevonden.</td></tr>';
}

function escapeHtml(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }

let datumformaatVolgorde = 'dmy'; // 'dmy' | 'mdy' | 'ymd' — geladen via laadInstellingenLocaties()
function formatDatum(iso) {
  const d = new Date(iso);
  if (isNaN(d.getTime())) return '';
  const dd = String(d.getDate()).padStart(2, '0');
  const mm = String(d.getMonth() + 1).padStart(2, '0');
  const jj = d.getFullYear();
  if (datumformaatVolgorde === 'mdy') return `${mm}-${dd}-${jj}`;
  if (datumformaatVolgorde === 'ymd') return `${jj}-${mm}-${dd}`;
  return `${dd}-${mm}-${jj}`;
}
async function laadInstellingenLocaties() {
  const res = await fetch('api_leden.php?action=instellingen_get', { cache: 'no-store' });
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
  document.getElementById('loc-titel').textContent = 'Nieuwe locatie';
  document.getElementById('detail-activiteiten').style.display = 'none';
  document.getElementById('btn-verwijder-locatie').style.display = 'none';
  document.getElementById('modal-locatie').style.display = 'flex';
}

async function openLocatie(id) {
  const res = await fetch('api_locaties.php?action=get&id=' + encodeURIComponent(id));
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
  if (!adres && !plaats) { statusEl.textContent = 'Vul eerst een adres of plaats in.'; return; }

  statusEl.textContent = 'Zoeken…';
  const params = new URLSearchParams({ adres, postcode, plaats });
  try {
    const res = await fetch('api_locaties.php?action=geocode&' + params.toString());
    const data = await res.json();
    if (data.gevonden) {
      document.getElementById('f-lat').value = data.lat;
      document.getElementById('f-lng').value = data.lng;
      statusEl.textContent = '✓ Gevonden: ' + (data.label || (data.lat + ', ' + data.lng));
    } else {
      statusEl.textContent = 'Niet gevonden — vul de coördinaten zo nodig handmatig in.';
    }
  } catch (e) {
    statusEl.textContent = 'Zoeken mislukt — vul de coördinaten zo nodig handmatig in.';
  }
}

async function opslaanLocatie() {
  const body = verzamelFormulier();
  if (!body.naam) { alert('Naam van de instantie is verplicht.'); return; }

  // Automatisch geocoden als er nog geen coördinaten zijn ingevuld, zodat
  // de locatie ook op de kaart verschijnt zonder dat iemand het zelf hoeft
  // op te zoeken. Lukt het niet, dan slaan we gewoon op zonder coördinaten.
  if (!body.lat || !body.lng) {
    try {
      const params = new URLSearchParams({ adres: body.adres, postcode: body.postcode, plaats: body.plaats });
      const res = await fetch('api_locaties.php?action=geocode&' + params.toString());
      const data = await res.json();
      if (data.gevonden) { body.lat = data.lat; body.lng = data.lng; }
    } catch (e) { /* geen probleem, gewoon zonder coördinaten opslaan */ }
  }

  const url = huidigeLocatieId
    ? 'api_locaties.php?action=update&id=' + encodeURIComponent(huidigeLocatieId)
    : 'api_locaties.php?action=create';
  const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  if (!res.ok) { alert('Opslaan mislukt.'); return; }
  sluitModal('modal-locatie');
  laadLocaties();
}

async function verwijderLocatie() {
  if (!huidigeLocatieId) return;
  if (!confirm('Deze locatie definitief verwijderen? Alle activiteiten die hierbij horen gaan ook mee weg.')) return;
  await fetch('api_locaties.php?action=delete&id=' + encodeURIComponent(huidigeLocatieId), { method: 'POST', credentials: 'same-origin' });
  sluitModal('modal-locatie');
  laadLocaties();
}

// ---- Duplicaten opruimen ---------------------------------------------

async function checkDuplicaten() {
  const res = await fetch('api_locaties.php?action=duplicaten_zoeken');
  const data = await res.json();
  if (!data.groepen.length) { alert('Geen duplicaten gevonden (zelfde naam + postcode + plaats).'); return; }

  const aantalTeVerwijderen = data.groepen.reduce((som, g) => som + g.length - 1, 0);
  const overzicht = data.groepen.map(g => `- "${g[0].naam}" (${g.length}x)`).join('\n');
  const bevestiging = confirm(
    `${data.groepen.length} groep(en) met duplicaten gevonden, ${aantalTeVerwijderen} locatie(s) worden verwijderd:\n\n${overzicht}\n\n` +
    `Per groep blijft de locatie met de meeste activiteiten staan (bij gelijke stand: de oudste). Doorgaan?`
  );
  if (!bevestiging) return;

  const verwRes = await fetch('api_locaties.php?action=duplicaten_verwijderen', { method: 'POST', credentials: 'same-origin' });
  const verwData = await verwRes.json();
  alert(verwData.verwijderd + ' duplicaat/duplicaten verwijderd.');
  laadLocaties();
}

// ---- Activiteiten --------------------------------------------------

function renderActiviteiten(activiteiten) {
  const labels = {
    bezoek: 'Bezoek', folders_bijgevuld: 'Folders bijgevuld', poster_gecontroleerd: 'Poster gecontroleerd',
    telefonisch_contact: 'Telefonisch contact', voorlichting_gegeven: 'Voorlichting gegeven',
    wijziging_gesignaleerd: 'Wijziging gesignaleerd', anders: 'Anders',
  };
  const el = document.getElementById('activiteiten-lijst');
  if (!activiteiten.length) { el.innerHTML = '<p style="color:var(--grey); font-size:13px;">Nog geen activiteiten geregistreerd.</p>'; return; }
  el.innerHTML = activiteiten.map(a => `
    <div class="activity-item">
      <div><strong>${labels[a.type] || a.type}</strong> — ${formatDatum(a.datum)}</div>
      ${a.omschrijving ? `<div>${escapeHtml(a.omschrijving)}</div>` : ''}
      <div class="meta">door ${escapeHtml(a.door)}</div>
    </div>`).join('');
}

function toonActiviteitForm() {
  document.getElementById('a-datum').value = new Date().toISOString().slice(0, 10);
  document.getElementById('activiteit-form').style.display = '';
}

async function opslaanActiviteit() {
  const body = { datum: document.getElementById('a-datum').value, type: document.getElementById('a-type').value, omschrijving: document.getElementById('a-omschrijving').value };
  const res = await fetch('api_locaties.php?action=activity_add&id=' + encodeURIComponent(huidigeLocatieId), {
    method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body),
  });
  const data = await res.json();
  if (!res.ok) { alert(data.error || 'Opslaan mislukt.'); return; }
  document.getElementById('activiteit-form').style.display = 'none';
  document.getElementById('a-omschrijving').value = '';
  renderActiviteiten(data.locatie.activiteiten.sort((a, b) => b.datum.localeCompare(a.datum)));
  laadLocaties();
}

// ---- Bulk-import (CSV, Excel, OpenDocument) -----------------------------------------------

let laatstIngelezenRijen = [];
// Kolommen die de import kent; de kopregel mag in elke volgorde staan.
const BULK_KOLOMMEN = ['naam', 'type', 'adres', 'postcode', 'plaats', 'lat', 'lng', 'receptieTelefoon', 'algemeenEmail', 'contactpersoonNaam', 'contactpersoonTelefoon', 'contactpersoonEmail', 'flyersToegestaan', 'posterToegestaan', 'voorlichtingPersoneelInteresse', 'folderClientenInteresse', 'infoPakketGeleverd', 'heeftFolderrek', 'wilFolderrek', 'contactOnderhoudGewenst', 'contactOnderhoudMethode', 'schermAanwezig', 'schermOrientatie', 'schermAnimatieInteresse', 'isInrichting', 'heeftClientenBibliotheek', 'literatuurBehoefteCA_AA', 'notitie', 'laatsteActiviteitDatum', 'laatsteActiviteitType', 'laatsteActiviteitOmschrijving'];
const bulkSleutel = (h) => String(h).toLowerCase().replace(/[\s_-]+/g, '');
const BULK_KAART = new Map(BULK_KOLOMMEN.map(k => [bulkSleutel(k), k]));
const BULK_MAX_RIJEN = 5000;
const BULK_TEKST = {
  lezen: 'Bestand lezen…',
  blad: 'blad',
  leeg: 'Het bestand is leeg.',
  geen_rijen: 'Het bestand heeft wel een kopregel, maar geen gegevensrijen.',
  te_groot: 'Het bestand is te groot (maximaal 15 MB).',
  te_veel_rijen: 'Het bestand heeft te veel rijen (maximaal 5000 per keer). Splits het in meerdere bestanden.',
  versleuteld: 'Dit bestand is met een wachtwoord beveiligd. Sla het zonder wachtwoord op en probeer het opnieuw.',
  beschadigd: 'Dit bestand lijkt beschadigd of onvolledig. Open het in Excel of LibreOffice en sla het opnieuw op.',
  browser: 'Deze browser kan dit bestandstype niet lezen. Gebruik een recente versie van Chrome, Edge, Firefox of Safari, of upload een CSV-bestand.',
  xls_oud: 'Dit is een heel oud Excel-formaat (Excel 5/95). Open het in Excel of LibreOffice en sla het op als .xlsx.',
  html: 'Dit is geen echt Excel-bestand maar een webpagina of XML-bestand. Open het in Excel of LibreOffice en sla het op als .xlsx.',
  onbekend: 'Dit bestandstype kan niet gelezen worden. Gebruik .xlsx, .xls, .ods, .ots of .csv (UTF-8).',
  onleesbaar: 'Het bestand kon niet worden gelezen.',
  geen_naam: 'Geen kolom “naam” gevonden. De eerste rij van het bestand moet de kopregel uit het sjabloon zijn (naam, type, adres, …).',
  gevonden: 'Gevonden kolommen',
  genegeerd: 'Deze kolommen worden niet gebruikt',
  meerBladen: (n) => `Dit bestand heeft ${n} bladen; alleen het eerste blad wordt gelezen.`,
  zonderNaam: (n, lijst) => `${n === 1 ? '1 rij heeft' : n + ' rijen hebben'} geen naam en ${n === 1 ? 'wordt' : 'worden'} niet geïmporteerd (rij ${lijst}).`,
  rijenGevonden: (n) => `${n} rijen gevonden. Controleer de eerste paar en klik op importeren.`,
  importeer: (n) => `Importeer ${n} locaties`,
  bezig: 'Bezig met importeren…',
  mislukt: (status) => `Importeren mislukt${status ? ' (HTTP ' + status + ')' : ''}. Probeer het opnieuw.`,
  klaar: (n) => `${n} locaties geïmporteerd.`,
  fouten: 'Fouten — deze rijen zijn niet geïmporteerd:',
  letOp: 'Controleer deze waarden — de locaties zijn wél geïmporteerd:',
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
    html += `<table><thead><tr><th>Naam</th><th>Plaats</th><th>Contactpersoon</th></tr></thead>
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
    const res = await fetch('api_locaties.php?action=bulk_import', {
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

// ---- Bijlagen-widget (campagnes en targets; ideeën hebben hun eigen, zelfde endpoint) ----------
const bijlagen = { c: [], tg: [] };
function bijlagenHtml(lijst) {
  if (!lijst || !lijst.length) return '';
  return '<div style="font-size:12px; margin-top:3px;">' + lijst.map(m => `📎 <a href="api_locaties.php?action=materiaal_stream&bestand=${encodeURIComponent(m.pad)}&naam=${encodeURIComponent(m.bestandsnaam)}">${escapeHtml(m.bestandsnaam)}</a>`).join(' &nbsp; ') + '</div>';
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
  statusEl.textContent = 'Uploaden…';
  const fd = new FormData();
  fd.append('bestand', inputEl.files[0]);
  let res, data = {};
  try { res = await fetch('api_locaties.php?action=materiaal_upload', { method: 'POST', credentials: 'same-origin', body: fd }); data = await res.json(); }
  catch (e) { statusEl.textContent = 'Upload mislukt (verbinding of bestand te groot).'; inputEl.value = ''; return; }
  inputEl.value = '';
  if (!res.ok) { statusEl.textContent = data.error || 'Upload mislukt.'; return; }
  statusEl.textContent = '✓ toegevoegd: ' + data.bestandsnaam;
  bijlagen[p].push(data);
  bijlageRender(p);
}

// ---- Campagnes ----------------------------------------------------

async function laadCampagnes() {
  if (!MODULES.campagnes) return;
  const res = await fetch('api_locaties.php?action=campaign_list', { cache: 'no-store' });
  const data = await res.json();
  const statusBadge = { wacht_op_goedkeuring: 'geel', goedgekeurd: 'groen', afgewezen: 'rood' };
  const statusLabel = { wacht_op_goedkeuring: 'wacht op goedkeuring', goedgekeurd: 'goedgekeurd', afgewezen: 'afgewezen' };

  const renderRij = (c, magGoedkeuren) => `
    <tr>
      <td>${escapeHtml(c.naam)}${bijlagenHtml(c.materialen)}</td><td>${formatDatum(c.datum)}</td><td>${escapeHtml(c.kanaal)}</td><td>${c.deelnemers.length}</td>
      <td>
        <span class="badge ${statusBadge[c.status] || 'grijs'}">${statusLabel[c.status] || c.status}</span>
        <button class="secondary" onclick="openNieuweCampagne(${escapeHtml(JSON.stringify(c.type || 'fysiek'))}, ${escapeHtml(JSON.stringify(c))})" title="Bewerken / bijlagen toevoegen">✎</button>
        ${c.magVerwijderen ? `<button class="secondary" onclick="campagneVerwijderen('${c.id}', ${escapeHtml(JSON.stringify(c.naam))})" title="Campagne verwijderen">🗑</button>` : ''}
        ${c.status === 'wacht_op_goedkeuring' && magGoedkeuren ? `
          <button class="secondary" onclick="campagneGoedkeuren('${c.id}')">✓ Goedkeuren</button>
          <button class="secondary" onclick="campagneAfwijzenOpenen('${c.id}')">✕ Afwijzen</button>
        ` : ''}
      </td>
    </tr>`;

  document.getElementById('campagnes-body-fysiek').innerHTML = data.campagnes.filter(c => (c.type || 'fysiek') === 'fysiek').map(c => renderRij(c, magFysiekGoedkeuren)).join('') || '<tr><td colspan="5">Nog geen campagnes.</td></tr>';
  document.getElementById('campagnes-body-online').innerHTML = data.campagnes.filter(c => c.type === 'online').map(c => renderRij(c, magOnlineGoedkeuren)).join('') || '<tr><td colspan="5">Nog geen campagnes.</td></tr>';
  laadMails();
  laadSocial();
}

async function laadMails() {
  const body = document.getElementById('mails-body');
  if (!body) return;
  try {
    const res = await fetch('api_mailbouwer.php?action=mail_list', { cache: 'no-store', credentials: 'same-origin' });
    const data = await res.json();
    if (!res.ok) { body.innerHTML = '<tr><td colspan="5">' + escapeHtml(data.error || 'Laden mislukt') + '</td></tr>'; return; }
    const statusTekst = { concept: 'Concept', doorgezet: 'Concept in ', ingepland: 'Ingepland', verzonden: 'Verzonden' };
    body.innerHTML = data.mails.map(m => `<tr>
      <td><strong>${escapeHtml(m.naam)}</strong></td><td>${escapeHtml(m.onderwerp || '—')}</td>
      <td>${m.uitvoerDatum ? escapeHtml(m.uitvoerDatum + ' ' + (m.uitvoerTijd || '')) : '—'}</td>
      <td>${escapeHtml((statusTekst[m.status] || m.status) + (m.status === 'doorgezet' ? (m.externNaam || '') : ''))}</td>
      <td><a href="mailbouwer.php?id=${encodeURIComponent(m.id)}">${m.status === 'ingepland' || m.status === 'verzonden' ? 'Bekijken' : 'Openen'}</a></td></tr>`).join('') || '<tr><td colspan="5">Nog geen e-mailcampagnes. Klik op “E-mail bouwen”.</td></tr>';
  } catch (e) { body.innerHTML = '<tr><td colspan="5">Laden mislukt.</td></tr>'; }
}

async function laadSocial() {
  const body = document.getElementById('social-body');
  if (!body) return;
  try {
    const res = await fetch('api_social.php?action=social_list', { cache: 'no-store', credentials: 'same-origin' });
    const data = await res.json();
    if (!res.ok) { body.innerHTML = '<tr><td colspan="5">' + escapeHtml(data.error || 'Laden mislukt') + '</td></tr>'; return; }
    body.innerHTML = data.posts.map(p => `<tr>
      <td><strong>${escapeHtml(p.naam)}</strong></td><td>${escapeHtml((p.netwerken || []).join(', ') || '—')}</td>
      <td>${p.uitvoerDatum ? escapeHtml(p.uitvoerDatum + ' ' + (p.uitvoerTijd || '')) : '—'}</td>
      <td>${escapeHtml(p.statusTekst)}</td>
      <td><a href="social.php?id=${encodeURIComponent(p.id)}">${['concept'].includes(p.status) ? 'Openen' : 'Bekijken'}</a></td></tr>`).join('') || '<tr><td colspan="5">Nog geen social posts. Klik op “Social plannen”.</td></tr>';
  } catch (e) { body.innerHTML = '<tr><td colspan="5">Laden mislukt.</td></tr>'; }
}

async function campagneGoedkeuren(id) {
  await fetch('api_locaties.php?action=campaign_goedkeuren&id=' + encodeURIComponent(id), { method: 'POST', credentials: 'same-origin' });
  laadCampagnes();
}

let huidigAfTeWijzenCampagneId = null;
function campagneAfwijzenOpenen(id) {
  huidigAfTeWijzenCampagneId = id;
  document.getElementById('ca-opmerking').value = '';
  document.getElementById('modal-campagne-afwijzen').style.display = 'flex';
}
async function campagneAfwijzenBevestigen() {
  await fetch('api_locaties.php?action=campaign_afwijzen&id=' + encodeURIComponent(huidigAfTeWijzenCampagneId), {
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
  document.getElementById('c-kop').textContent = bestaand ? 'Campagne bewerken' : 'Nieuwe campagne';
  document.getElementById('c-opslaan').textContent = bestaand ? 'Opslaan' : 'Aanmaken';
  document.getElementById('c-naam').value = bestaand ? bestaand.naam : '';
  document.getElementById('c-datum').value = bestaand ? (bestaand.datum || '') : new Date().toISOString().slice(0, 10);
  document.getElementById('c-kanaal').value = bestaand ? (bestaand.kanaal || '') : (type === 'online' ? 'Online advertentie' : 'Laposta');
  // Suggesties voor het kanaal van een online campagne (vrij invulbaar).
  document.getElementById('c-kanaal-lijst').innerHTML = (type === 'online' ? ['Online advertentie', 'Google Ads', 'Facebook / Instagram-advertentie', 'Website / banner', 'Video / podcast', 'Overig online'] : []).map(t => '<option value="' + escapeHtml(t) + '">').join('');
  document.getElementById('c-omschrijving').value = bestaand ? (bestaand.omschrijving || '') : '';
  bijlageStart('c', bestaand ? bestaand.materialen : []);
  document.getElementById('modal-campagne').style.display = 'flex';
}

async function opslaanCampagne() {
  const body = { naam: document.getElementById('c-naam').value, datum: document.getElementById('c-datum').value, kanaal: document.getElementById('c-kanaal').value, omschrijving: document.getElementById('c-omschrijving').value, type: huidigCampagneType, materialen: bijlagen.c };
  if (!body.naam.trim()) { alert('Naam is verplicht.'); return; }
  const url = huidigBewerkCampagneId ? 'api_locaties.php?action=campaign_update&id=' + encodeURIComponent(huidigBewerkCampagneId) : 'api_locaties.php?action=campaign_create';
  const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Opslaan mislukt.'); return; }
  sluitModal('modal-campagne');
  laadCampagnes();
}

laadInstellingenLocaties().then(laadLocaties);

// ---- Targets ----------------------------------------------------

let targetsData = [];

async function laadTargets() {
  if (!MODULES.targets) { targetsData = []; return; }
  if (window.laadMaandTargets) window.laadMaandTargets();
  const res = await fetch('api_locaties.php?action=target_list', { cache: 'no-store' });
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
  document.getElementById('targets-body-fysiek').innerHTML = targetsData.filter(t => (t.type || 'fysiek') === 'fysiek').map(renderRij).join('') || '<tr><td colspan="3">Nog geen targets.</td></tr>';
  document.getElementById('targets-body-online').innerHTML = targetsData.filter(t => t.type === 'online').map(renderRij).join('') || '<tr><td colspan="3">Nog geen targets.</td></tr>';
}

let huidigBewerkTargetId = null;
let huidigTargetType = 'fysiek';
function openTargetForm(type, bestaand) {
  huidigTargetType = type;
  huidigBewerkTargetId = bestaand ? bestaand.id : null;
  document.getElementById('target-titel-kop').textContent = bestaand ? 'Target bewerken' : 'Target toevoegen (' + (type === 'online' ? 'online' : 'fysiek') + ')';
  document.getElementById('tg-naam').value = bestaand ? bestaand.naam : '';
  document.getElementById('tg-omschrijving').value = bestaand ? (bestaand.omschrijving || '') : '';
  bijlageStart('tg', bestaand ? bestaand.materialen : []);
  document.getElementById('modal-target').style.display = 'flex';
}

async function targetOpslaan() {
  const body = { naam: document.getElementById('tg-naam').value, omschrijving: document.getElementById('tg-omschrijving').value, type: huidigTargetType, materialen: bijlagen.tg };
  if (!body.naam.trim()) { alert('Naam is verplicht.'); return; }
  const url = huidigBewerkTargetId
    ? 'api_locaties.php?action=target_update&id=' + encodeURIComponent(huidigBewerkTargetId)
    : 'api_locaties.php?action=target_create';
  const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Opslaan mislukt.'); return; }
  sluitModal('modal-target');
  laadTargets();
}

async function campagneVerwijderen(id, naam) {
  if (!confirm('Campagne "' + naam + '" verwijderen?\n\nDe deelnemers en bijlagen van deze campagne worden ook verwijderd. Gekoppelde e-mails en social posts blijven bestaan, maar horen dan niet meer bij een campagne.')) return;
  const res = await fetch('api_locaties.php?action=campaign_delete&id=' + encodeURIComponent(id), { method: 'POST', credentials: 'same-origin' });
  if (!res.ok) { const d = await res.json().catch(() => ({})); alert(d.error || 'Verwijderen mislukt.'); return; }
  laadCampagnes();
}

async function targetVerwijderen(id) {
  if (!confirm('Deze target verwijderen?')) return;
  const res = await fetch('api_locaties.php?action=target_delete&id=' + encodeURIComponent(id), { method: 'POST', credentials: 'same-origin' });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Verwijderen mislukt.'); return; }
  laadTargets();
}

// ---- Ideeontwikkeling ----------------------------------------------------

let ideeenData = [];
let huidigBewerkIdeeId = null;
let materialenHuidigIdee = [];
let vervolgactiesHuidigIdee = [];

async function laadIdeeen() {
  if (!MODULES.ideeen) return;
  if (!targetsData.length) await laadTargets();
  const res = await fetch('api_locaties.php?action=idee_list', { cache: 'no-store' });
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
          <span class="badge ${idee.status === 'afgerond' ? 'groen' : (idee.benaderd ? 'geel' : 'grijs')}">${idee.status === 'afgerond' ? 'afgerond' : (idee.benaderd ? 'benaderd' : 'nog niet benaderd')}</span>
          ${teLaat ? '<span class="badge rood">deadline verstreken</span>' : ''}
          ${idee.targetNaam ? `<div style="font-size:12.5px; color:var(--grey); margin-top:2px;">Target: ${escapeHtml(idee.targetNaam)}</div>` : ''}
          <div style="font-size:12px; color:var(--grey); margin-top:2px;">
            Geregistreerd: ${formatDatum(idee.datumRegistratie)}
            ${idee.datumEersteContact ? ' — Eerste contact: ' + formatDatum(idee.datumEersteContact) : ''}
            ${idee.deadline ? ' — Deadline: ' + formatDatum(idee.deadline) : ''}
          </div>
          ${idee.materialen.length ? `<div style="font-size:12.5px; margin-top:6px;">📎 ${idee.materialen.map(m => `<a href="api_locaties.php?action=materiaal_stream&bestand=${encodeURIComponent(m.pad)}&naam=${encodeURIComponent(m.bestandsnaam)}" target="_blank">${escapeHtml(m.bestandsnaam)}</a>`).join(', ')}</div>` : ''}
          ${idee.vervolgacties.length ? `
            <div style="margin-top:8px;">
              <strong style="font-size:12.5px;">Vervolgacties (${idee.vervolgacties.length - openVervolgacties}/${idee.vervolgacties.length} afgerond):</strong>
              <ul style="margin:4px 0 0; padding-left:18px; font-size:12.5px;">
                ${idee.vervolgacties.map(v => `<li style="${v.voltooid ? 'text-decoration:line-through; color:var(--grey);' : ''}">${escapeHtml(v.tekst)}${v.datum ? ' — ' + formatDatum(v.datum) : ''}${v.voltooid ? ' ✓ (' + formatDatum(v.voltooidOp) + ')' : ''}</li>`).join('')}
              </ul>
            </div>` : ''}
        </div>
        <div style="white-space:nowrap;">
          ${magAfronden ? `<button class="secondary" onclick="ideeStatusWijzigen('${idee.id}', '${idee.status === 'afgerond' ? 'open' : 'afgerond'}')">${idee.status === 'afgerond' ? '↺ Heropenen' : '✓ Afronden'}</button>` : ''}
          <button class="secondary" onclick="openIdeeForm(${escapeHtml(JSON.stringify(idee.type || 'fysiek'))}, ${escapeHtml(JSON.stringify(idee))})">✎</button>
          <button class="secondary" onclick="ideeVerwijderen('${idee.id}')">✕</button>
        </div>
      </div>
    </div>`;
  };

  document.getElementById('ideeen-lijst-fysiek').innerHTML = ideeenData.filter(i => (i.type || 'fysiek') === 'fysiek').map(i => maakKaart(i, magFysiekGoedkeuren)).join('') || '<p style="color:var(--grey);">Nog geen ideeën ingediend.</p>';
  document.getElementById('ideeen-lijst-online').innerHTML = ideeenData.filter(i => i.type === 'online').map(i => maakKaart(i, magOnlineGoedkeuren)).join('') || '<p style="color:var(--grey);">Nog geen ideeën ingediend.</p>';
}

async function ideeStatusWijzigen(id, status) {
  const res = await fetch('api_locaties.php?action=idee_update&id=' + encodeURIComponent(id), {
    method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ status }),
  });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Wijzigen mislukt.'); return; }
  laadIdeeen();
}

let huidigIdeeType = 'fysiek';
async function openIdeeForm(type, bestaand) {
  huidigIdeeType = bestaand ? (bestaand.type || 'fysiek') : type;
  huidigBewerkIdeeId = bestaand ? bestaand.id : null;
  document.getElementById('idee-titel-kop').textContent = bestaand ? 'Idee bewerken' : 'Idee indienen (' + (huidigIdeeType === 'online' ? 'online' : 'fysiek') + ')';
  document.getElementById('id-titel').value = bestaand ? bestaand.titel : '';
  document.getElementById('id-deadline').value = bestaand ? (bestaand.deadline || '') : '';
  document.getElementById('id-eerstecontact').value = bestaand ? (bestaand.datumEersteContact || '') : '';
  document.getElementById('id-benaderd').checked = bestaand ? bestaand.benaderd : false;
  document.getElementById('id-target-vrij').value = bestaand ? (bestaand.targetId ? '' : (bestaand.targetNaam || '')) : '';

  if (!targetsData.length) await laadTargets();
  const relevanteTargets = targetsData.filter(t => (t.type || 'fysiek') === huidigIdeeType);
  document.getElementById('id-target-select').innerHTML = '<option value="">— kies een bestaande target —</option>' +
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
  statusEl.textContent = 'Uploaden…';
  const fd = new FormData();
  fd.append('bestand', inputEl.files[0]);
  const res = await fetch('api_locaties.php?action=materiaal_upload', { method: 'POST', credentials: 'same-origin', body: fd });
  const data = await res.json();
  inputEl.value = '';
  if (!res.ok) { statusEl.textContent = data.error || 'Upload mislukt.'; return; }
  statusEl.textContent = '✓ toegevoegd: ' + data.bestandsnaam;
  materialenHuidigIdee.push(data);
  renderMaterialenLijst();
}

function renderVervolgactiesLijst() {
  document.getElementById('id-vervolgacties-lijst').innerHTML = vervolgactiesHuidigIdee.map((v, i) => `
    <div class="checkbox-row" data-idx="${i}">
      <input type="checkbox" ${v.voltooid ? 'checked' : ''} onchange="vervolgactieToggle(${i}, this.checked)" style="width:auto;" />
      <input class="vv-tekst" placeholder="Actie (bijv. herinneringsmail sturen)" value="${escapeHtml(v.tekst)}" oninput="vervolgactiesHuidigIdee[${i}].tekst = this.value" style="flex:2; ${v.voltooid ? 'text-decoration:line-through; color:var(--grey);' : ''}" />
      <input type="date" class="vv-datum" value="${v.datum || ''}" onchange="vervolgactiesHuidigIdee[${i}].datum = this.value" style="width:150px;" />
      ${v.voltooid ? `<span class="badge groen" style="white-space:nowrap;">✓ ${v.voltooidOp ? formatDatum(v.voltooidOp) : ''}</span>` : ''}
      <button type="button" class="secondary" onclick="vervolgactiesHuidigIdee.splice(${i},1); renderVervolgactiesLijst();">✕</button>
    </div>`).join('');
}

function vervolgactieToggle(i, voltooid) {
  vervolgactiesHuidigIdee[i].voltooid = voltooid;
  vervolgactiesHuidigIdee[i].voltooidOp = voltooid ? new Date().toISOString().slice(0, 10) : null;
  renderVervolgactiesLijst(); // hertekenen zodat doorstreping/badge meteen klopt; blijft gewoon aanpasbaar (checkbox uitzetten maakt 'm weer open)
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
  if (!body.titel.trim()) { alert('Plan/titel is verplicht.'); return; }
  const url = huidigBewerkIdeeId
    ? 'api_locaties.php?action=idee_update&id=' + encodeURIComponent(huidigBewerkIdeeId)
    : 'api_locaties.php?action=idee_create';
  const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Opslaan mislukt.'); return; }
  sluitModal('modal-idee');
  laadIdeeen();
}

async function ideeVerwijderen(id) {
  if (!confirm('Dit idee helemaal verwijderen? Geüploade materialen worden dan ook verwijderd.')) return;
  const res = await fetch('api_locaties.php?action=idee_delete&id=' + encodeURIComponent(id), { method: 'POST', credentials: 'same-origin' });
  if (!res.ok) { const d = await res.json(); alert(d.error || 'Verwijderen mislukt.'); return; }
  laadIdeeen();
}

// URL-parameters vanaf het dashboard (?nieuw=1, ?tab=bulk, ?tab=campagnes, ?open=locatie-id)
const params = new URLSearchParams(location.search);
if (params.get('nieuw') === '1') openNieuweLocatie();
if (params.get('tab')) toonView(params.get('tab'));
if (params.get('open')) openLocatie(params.get('open'));
</script>
</body>
</html>
