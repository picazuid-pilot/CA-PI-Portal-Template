<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
// When the part is switched off (IT Settings), this page does not open.
module_bewaak_pagina('campagnes');
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if (!heeft_rol(['admin', 'chair', 'social_media_coordinator'])) {
    http_response_code(403);
    echo 'Only the PI Social Media Coordinator, the chair and IT may build email campaigns.';
    exit;
}
$magInstellen = heeft_vaste_it();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Build email — <?= htmlspecialchars(DISTRICT_NAME) ?></title>
<link rel="stylesheet" href="style.css.php" />
<style>
  .mb-wrap { display:grid; grid-template-columns: 290px minmax(300px, 1fr) minmax(420px, 1.3fr); gap:14px; align-items:start; }
  @media (max-width: 1200px) { .mb-wrap { grid-template-columns: 1fr; } }
  .mb-paneel { background:#fff; border:1px solid var(--light50, #ccd); border-radius:10px; padding:12px; }
  .mb-tabs { display:flex; gap:4px; margin-bottom:10px; flex-wrap:wrap; }
  .mb-tabs button.actief { background:var(--primary); color:#fff; }
  .mb-pal { display:grid; grid-template-columns:1fr 1fr; gap:6px; }
  .mb-pal button { text-align:left; padding:10px; cursor:grab; }
  .mb-blok { border:1px solid #d5dbd9; border-radius:8px; margin-bottom:8px; background:#fafcfb; }
  .mb-blok.sleep-over { outline:2px dashed var(--primary); }
  .mb-blok-kop { display:flex; align-items:center; gap:6px; padding:6px 8px; cursor:pointer; }
  .mb-blok-kop .greep { cursor:grab; padding:2px 6px; color:#888; user-select:none; }
  .mb-blok-kop .titel { flex:1; font-weight:600; font-size:13px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .mb-blok-kop button { padding:2px 8px; }
  .mb-blok-body { padding:8px 10px 10px; border-top:1px solid #e3e8e6; display:none; }
  .mb-blok.open .mb-blok-body { display:block; }
  .mb-veld { margin-bottom:8px; }
  .mb-veld label { display:block; font-size:12px; color:var(--grey); margin-bottom:2px; }
  .mb-veld input[type=text], .mb-veld input[type=url], .mb-veld input[type=number], .mb-veld input[type=date], .mb-veld input[type=time], .mb-veld input[type=email], .mb-veld input[type=password], .mb-veld select, .mb-veld textarea { width:100%; box-sizing:border-box; }
  .mb-veld textarea { min-height:110px; font-family:inherit; }
  .mb-hint { font-size:11px; color:var(--grey); margin-top:2px; }
  .mb-voorbeeld { position:sticky; top:8px; }
  .mb-voorbeeld iframe { width:100%; height:78vh; border:1px solid #ccd; border-radius:8px; background:#e9edeb; }
  .mb-voorbeeld.mobiel iframe { width:375px; max-width:100%; margin:0 auto; display:block; }
  .mb-dropzone { height:10px; border-radius:4px; }
  .mb-dropzone.actief { background:var(--primary); height:14px; }
  .mb-thumb { max-width:120px; max-height:70px; display:block; margin-bottom:4px; border:1px solid #ccd; }
  .mb-melding { padding:8px 10px; border-radius:6px; margin:8px 0; font-size:13px; }
  .mb-melding.fout { background:#fdecea; color:#8a1f11; }
  .mb-melding.ok { background:#e6f4ea; color:#14532d; }
  .mb-melding.info { background:#fff6e0; color:#6b4b00; }
  .mb-badge { display:inline-block; padding:2px 8px; border-radius:10px; background:#eef2f0; font-size:12px; }
  .mb-modal { position:fixed; inset:0; background:rgba(0,0,0,.45); display:none; align-items:center; justify-content:center; z-index:50; }
  .mb-modal .doos { background:#fff; border-radius:10px; padding:18px; width:min(480px, 94vw); max-height:90vh; overflow:auto; }
</style>
</head>
<body>
<?php include __DIR__ . '/partials/topbar.php'; ?>

<div class="container" style="max-width:1560px;">
  <div class="toolbar" style="flex-wrap:wrap; gap:8px;">
    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
      <a href="locations.php?tab=campagnes" class="secondary" style="padding:8px 12px; border-radius:6px; text-decoration:none;">← Campaigns</a>
      <strong style="font-size:18px;">✉ Build email</strong>
      <span id="mb-status" class="mb-badge">New</span>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <?php if ($magInstellen): ?><button class="secondary" onclick="openInstellingen()">⚙ Email connection</button><?php endif; ?>
      <button class="secondary" id="mb-test" onclick="testmail()">Test email to myself</button>
      <button class="primary" id="mb-opslaan" onclick="opslaan()">Save</button>
    </div>
  </div>
  <div id="mb-melding"></div>

  <div class="mb-wrap">
    <!-- Left: blocks, house style, send -->
    <div class="mb-paneel">
      <div class="mb-tabs">
        <button class="secondary actief" data-tab="blokken" onclick="toonTab('blokken')">Blocks</button>
        <button class="secondary" data-tab="huisstijl" onclick="toonTab('huisstijl')">House style</button>
        <button class="secondary" data-tab="verzenden" onclick="toonTab('verzenden')">Send</button>
      </div>

      <div id="tab-blokken">
        <p class="mb-hint" style="margin-top:0;">Drag a block into the email or click it to add it at the bottom.</p>
        <div class="mb-pal" id="mb-pal"></div>
      </div>

      <div id="tab-huisstijl" style="display:none;"></div>

      <div id="tab-verzenden" style="display:none;">
        <div class="mb-veld"><label>Name (for internal use only)</label><input type="text" id="f-naam" maxlength="120" oninput="mail.naam=this.value; markeerWijziging()"></div>
        <div class="mb-veld"><label>Email subject</label><input type="text" id="f-onderwerp" maxlength="150" oninput="mail.onderwerp=this.value; markeerWijziging()"></div>
        <div class="mb-veld"><label>Preview text (short text next to the subject)</label><input type="text" id="f-voorbeeld" maxlength="150" oninput="mail.voorbeeldtekst=this.value; markeerWijziging()"></div>
        <div id="blok-koppeling">
        <div class="mb-veld"><label>Recipients <span id="f-lijstnaam" class="mb-hint"></span></label><div id="f-lijsten" style="font-size:13px;">Loading…</div></div>
        <div class="mb-veld" style="display:flex; gap:8px;">
          <div style="flex:1;"><label>Send date</label><input type="date" id="f-datum" onchange="mail.uitvoerDatum=this.value; markeerWijziging()"></div>
          <div style="flex:1;"><label>Time</label><input type="time" id="f-tijd" onchange="mail.uitvoerTijd=this.value; markeerWijziging()"></div>
        </div>
        <p class="mb-hint">The send date automatically appears in the shared agenda. Times are in the account's timezone (Europe/Amsterdam by default).</p>
        <p class="mb-hint" id="f-afzender"></p>
        <div style="display:flex; flex-direction:column; gap:6px; margin-top:10px;">
          <button class="secondary" id="mb-doorzetten" onclick="doorzetten(false)">Push to Laposta as a draft</button>
          <button class="primary" id="mb-inplannen" onclick="doorzetten(true)">Schedule in Laposta for the send date</button>
        </div>
        <p class="mb-hint" id="f-nahint"></p>
        </div>
      <div id="blok-export" style="margin-top:14px; border-top:1px solid #d9dfdd; padding-top:12px;">
        <div class="mb-veld"><label>Export HTML</label>
          <label style="font-weight:400; font-size:12px;">Formatted for</label>
          <select id="f-doel" onchange="try{localStorage.setItem('mb-doel', this.value)}catch(e){}"></select></div>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
          <button class="secondary" id="mb-export-dl" onclick="exporteer('download')">⬇ Download .html</button>
          <button class="secondary" id="mb-export-cp" onclick="exporteer('kopieer')">⧉ Copy HTML</button>
        </div>
        <p class="mb-hint">For districts that use another mail tool: paste the HTML into the custom-HTML block ("Code your own" / "Custom HTML") of your mail tool. Images stay hosted on this portal, so keep the portal online as long as the email is being read.</p>
      </div>
      </div>
    </div>

    <!-- Middle: the blocks -->
    <div class="mb-paneel">
      <div id="mb-blokken"></div>
      <div class="mb-dropzone" id="mb-drop-einde" ondragover="sleepOver(event, null)" ondragleave="sleepWeg(event)" ondrop="neerzetten(event, null)"></div>
      <div id="mb-leeg" class="mb-hint" style="text-align:center; padding:30px 0;">No blocks yet. Start by choosing a block on the left, for example a Title.</div>
    </div>

    <!-- Right: preview -->
    <div class="mb-paneel mb-voorbeeld" id="mb-voorbeeld">
      <div style="display:flex; gap:6px; margin-bottom:8px;">
        <button class="secondary actief" id="v-desk" onclick="zetVoorbeeld(false)">🖥 Desktop</button>
        <button class="secondary" id="v-mob" onclick="zetVoorbeeld(true)">📱 Mobile</button>
      </div>
      <iframe id="mb-iframe" sandbox="" title="Email preview"></iframe>
    </div>
  </div>
</div>

<div class="mb-modal" id="modal-logo" onclick="if(event.target===this) this.style.display='none'">
  <div class="doos" style="width:min(820px, 96vw);">
    <h2 style="margin-top:0;">Choose C.A. logo</h2>
    <p class="mb-hint">Official logos from the C.A. Logo Finder (cawscit.github.io/logo-finder). The chosen logo is stored on your own server and scaled down keeping its proportions. Do not distort the logo or put text or images through it (C.A. Brand Guide 2025).</p>
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
      <div class="mb-veld"><label>Language</label><select id="logo-taal" onchange="tekenLogos()"></select></div>
      <div class="mb-veld"><label>Background</label><select id="logo-achter" onchange="tekenLogos()"></select></div>
      <div class="mb-veld"><label>Logo line colour</label><select id="logo-lijn" onchange="tekenLogos()"></select></div>
    </div>
    <div id="logo-status" class="mb-hint"></div>
    <div id="logo-grid" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(130px, 1fr)); gap:8px; max-height:52vh; overflow:auto;"></div>
    <div style="text-align:right; margin-top:10px;"><button class="secondary" onclick="document.getElementById('modal-logo').style.display='none'">Close</button></div>
  </div>
</div>
<?php if ($magInstellen): ?>
<div class="mb-modal" id="modal-laposta" onclick="if(event.target===this) this.style.display='none'">
  <div class="doos">
    <h2 style="margin-top:0;">Email connection</h2>
    <div class="mb-veld"><label>Sending connection</label><select id="i-provider" onchange="wisselProvider()"></select></div>
    <p class="mb-hint" id="i-hint"></p>
    <div class="mb-veld" id="i-sleutelveld"><label><span id="i-sleutellabel">API key</span> <span id="i-sleutelstatus" class="mb-badge"></span></label><input type="password" id="i-sleutel" autocomplete="off" placeholder="Leave empty to keep the current one"></div>
    <div class="mb-veld"><label>Sender name</label><input type="text" id="i-naam" maxlength="100"></div>
    <div class="mb-veld"><label>Sender address</label><input type="email" id="i-email"></div>
    <div class="mb-veld"><label>Reply-to address (optional)</label><input type="email" id="i-antwoord"></div>
    <div class="mb-veld" id="i-wissenveld"><label><input type="checkbox" id="i-wissen"> Remove API key</label></div>
    <div id="i-melding"></div>
    <div style="display:flex; gap:8px; justify-content:flex-end;">
      <button class="secondary" onclick="document.getElementById('modal-laposta').style.display='none'">Close</button>
      <button class="secondary" onclick="opslaanInstellingen(true)">Save and fetch lists</button>
      <button class="primary" onclick="opslaanInstellingen(false)">Save</button>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
const API = 'api_mail_builder.php';
const $ = id => document.getElementById(id);
function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
async function api(actie, opties = {}, query = '') {
  const res = await fetch(API + '?action=' + actie + query, Object.assign({ credentials: 'same-origin', cache: 'no-store' }, opties));
  let data = {}; try { data = await res.json(); } catch (e) {}
  return { ok: res.ok, status: res.status, data };
}
const post = (actie, body, query = '') => api(actie, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }, query);

const TYPES = {
  titel: { naam: 'Title', icoon: 'H', velden: [['tekst', 'Title', 'tekst'], ['niveau', 'Size', 'keuze', [['1', 'Large'], ['2', 'Smaller']]], ['uitlijning', 'Alignment', 'uitlijning']], nieuw: () => ({ tekst: 'Title of this block', niveau: 1, uitlijning: 'left' }) },
  tekst: { naam: 'Text', icoon: '¶', velden: [['tekst', 'Text', 'tekstvlak'], ['uitlijning', 'Alignment', 'uitlijning']], nieuw: () => ({ tekst: 'Write your text here.', uitlijning: 'left' }) },
  afbeelding: { naam: 'Image', icoon: '🖼', velden: [['src', 'Image', 'afbeelding'], ['alt', 'Description (shown if the image does not load)', 'tekst'], ['link', 'Link when clicked (optional)', 'url'], ['breedte', 'Image width', 'schuif'], ['uitlijning', 'Alignment', 'uitlijning'], ['volledig', 'Full width', 'vink']], nieuw: () => ({ src: '', alt: '', link: '', volledig: false, breedte: 100, uitlijning: 'center' }) },
  tekstafbeelding: { naam: 'Text + image', icoon: '▥', velden: [['src', 'Image', 'afbeelding'], ['alt', 'Image description', 'tekst'], ['positie', 'Image position', 'keuze', [['links', 'Left'], ['rechts', 'Right']]], ['titel', 'Title', 'tekst'], ['tekst', 'Text', 'tekstvlak'], ['knopLabel', 'Button text (optional)', 'tekst'], ['knopUrl', 'Button link', 'url']], nieuw: () => ({ src: '', alt: '', positie: 'links', titel: 'Title', tekst: 'Write your text here.', knopLabel: '', knopUrl: '' }) },
  kolommen: { naam: 'Columns', icoon: '▥▥', velden: [['aantal', 'Number of columns', 'keuze', [['2', '2'], ['3', '3']], true]], nieuw: () => ({ aantal: 2, kolommen: [{ titel: 'Column 1', tekst: 'Text' }, { titel: 'Column 2', tekst: 'Text' }, { titel: '', tekst: '' }] }) },
  knop: { naam: 'Button', icoon: '⬭', velden: [['label', 'Button text', 'tekst'], ['url', 'Link (https://…)', 'url'], ['uitlijning', 'Alignment', 'uitlijning']], nieuw: () => ({ label: 'Read more', url: '', uitlijning: 'center' }) },
  lijn: { naam: 'Divider', icoon: '—', velden: [], nieuw: () => ({}) },
  witruimte: { naam: 'Spacer', icoon: '↕', velden: [['hoogte', 'Height (px)', 'getal']], nieuw: () => ({ hoogte: 24 }) },
  filmpje: { naam: 'Video (link)', icoon: '▶', velden: [['url', 'Link to the video (YouTube etc.)', 'url'], ['titel', 'Text for the link', 'tekst']], nieuw: () => ({ url: '', titel: 'Watch the video' }) },
  sociaal: { naam: 'Social media', icoon: '@', velden: [['uitlijning', 'Alignment', 'uitlijning']], nieuw: () => ({ links: {}, uitlijning: 'center' }) },
};
TYPES.standaard = { naam: 'Standard text', icoon: '©', velden: [['soort', 'Type', 'keuze', [['traditie6', 'Tradition Six'], ['disclaimer', 'Disclaimer'], ['slogan_tm', 'We’re Here and We’re Free ™'], ['slogan_r', 'We’re Here and We’re Free ®'], ['eigen', 'Custom text']], true], ['taal', 'Language', 'keuze', [['nl', 'Dutch'], ['en', 'English']], true], ['tekst', 'Text', 'tekstvlak'], ['uitlijning', 'Alignment', 'uitlijning']], nieuw: () => { const b = { soort: 'traditie6', taal: 'en', tekst: '', uitlijning: 'center' }; standaardVul(b); return b; } };
['titel', 'tekst', 'tekstafbeelding', 'kolommen', 'filmpje', 'sociaal', 'standaard'].forEach(k => TYPES[k].velden.push(['kleur', 'Text colour of this block', 'kleurblok']));
['knop', 'tekstafbeelding'].forEach(k => TYPES[k].velden.push(['knopkleur', 'Button colour', 'kleurblok'], ['knoptekstkleur', 'Text colour on button', 'kleurblok']));
Object.values(TYPES).forEach(t => t.velden.push(['achtergrond', 'Background colour of this block', 'kleurblok']));
const TEKSTEN = {
  slogan_tm: { nl: 'We’re Here and We’re Free ™', en: 'We’re Here and We’re Free ™' },
  slogan_r: { nl: 'We’re Here and We’re Free ®, United States and Canada ONLY', en: 'We’re Here and We’re Free ®, United States and Canada ONLY' },
  traditie6: { nl: 'In de geest van de 6de Traditie is C.A. niet verbonden aan kerken, sekten, politieke of hulpverlenende instanties.', en: 'In the spirit of Tradition Six, C.A. is not allied with any sect, denomination, politics, organisation or institution.' },
  disclaimer: { nl: 'Cocaine Anonymous® is een Fellowship van, door en voor verslaafden die op zoek zijn naar herstel. Cocaine Anonymous® World Services, Inc. “C.A.”, “Cocaïne Anonymous®”, en het C.A.-logo zijn gedeponeerde handelsmerken van Cocaine Anonymous® World Services, Inc. Alle rechten voorbehouden. Alle andere rechten zijn volledig voorbehouden. Cocaïne Anonymous® is niet verbonden aan Alcoholics Anonymous® of enige andere, gelijkaardige organisatie.', en: 'Cocaine Anonymous® is a Fellowship of, by and for addicts who are seeking recovery. Cocaine Anonymous® World Services, Inc. “C.A.”, “Cocaine Anonymous®”, and the C.A. logo are registered trademarks of Cocaine Anonymous® World Services, Inc. All rights reserved. All other rights are fully reserved. Cocaine Anonymous® is not affiliated with Alcoholics Anonymous® or any other similar organization.' },
};
function standaardVul(b) { const t = (TEKSTEN[b.soort] || {})[b.taal]; if (t) b.tekst = t; }
const NETWERKEN = { facebook: 'Facebook', instagram: 'Instagram', x: 'X', linkedin: 'LinkedIn', youtube: 'YouTube', website: 'Website' };
const KLEUREN = [['achtergrond', 'Background'], ['kaart', 'Content area'], ['tekst', 'Text'], ['titel', 'Titles'], ['knop', 'Button'], ['knoptekst', 'Button text'], ['link', 'Links']];
const LETTERTYPEN = { opensans: 'Open Sans', arial: 'Arial', verdana: 'Verdana', tahoma: 'Tahoma', trebuchet: 'Trebuchet MS', georgia: 'Georgia', times: 'Times New Roman' };

let mail = { id: null, naam: '', onderwerp: '', voorbeeldtekst: '', huisstijl: {}, blokken: [], lijsten: [], uitvoerDatum: '', uitvoerTijd: '', status: 'concept' };
let provData = null, instellingen = {}, lapostaGekoppeld = false, vergrendeld = false, gewijzigd = false, openBlok = -1, sleepIndex = null, sleepNieuw = null;

function melding(tekst, soort = 'info', doel = 'mb-melding') { $(doel).innerHTML = tekst ? `<div class="mb-melding ${soort}">${esc(tekst)}</div>` : ''; }
function markeerWijziging() { gewijzigd = true; planVoorbeeld(); }
window.addEventListener('beforeunload', e => { if (gewijzigd && !vergrendeld) { e.preventDefault(); e.returnValue = ''; } });

function getPad(o, pad) { return pad.split('.').reduce((a, k) => (a == null ? a : a[k]), o); }
function setPad(o, pad, w) { const d = pad.split('.'); const l = d.pop(); const t = d.reduce((a, k) => a[k], o); t[l] = w; }

// ---------- Sending connection (provider) ----------
const PROVNAMEN = { laposta: 'Laposta', mailchimp: 'Mailchimp', brevo: 'Brevo' };
const DOELEN = [['algemeen', 'Other tool (no unsubscribe link)'], ['laposta', 'Laposta'], ['mailchimp', 'Mailchimp'], ['brevo', 'Brevo'], ['mailerlite', 'MailerLite']];
const PROV_HINTS = {laposta: 'Create the API key in Laposta under Account → Integrations → API. The sender address must be approved as a sender in Laposta, and the data processing agreement must be signed.', mailchimp: 'Create the API key in Mailchimp under Profile → Extras → API keys. Mailchimp sends from the default sender address of the chosen list; scheduling is only possible on whole quarter hours and one list per campaign.', brevo: 'Create the API key in Brevo under SMTP & API → API keys. The sender address must be validated as a sender in Brevo.', export: 'Without a connection you build the email here and export the HTML to paste into your own mail tool.'};
const PROV_OPTIES = [['laposta', 'Laposta'], ['mailchimp', 'Mailchimp'], ['brevo', 'Brevo'], ['export', 'HTML export only (no connection)']];
function pn(p) { return PROVNAMEN[p || instellingen.provider] || instellingen.providerNaam || 'Laposta'; }
function zetProviderTeksten() {
  const exp = !!instellingen.providerExport, naam = pn();
  $('blok-koppeling').style.display = exp ? 'none' : '';
  $('mb-doorzetten').textContent = 'Push to %s as a draft'.replace('%s', naam);
  $('mb-inplannen').textContent = 'Schedule in %s for the send date'.replace('%s', naam);
  $('f-nahint').textContent = 'After pushing, %s reviews the email and sends it at the chosen time, including an unsubscribe link. It can then no longer be changed here.'.replace('%s', naam);
  $('f-lijstnaam').textContent = '(' + naam + (instellingen.providerEenLijst ? ' — ' + 'This service uses one list per campaign.' : '') + ')';
  const sel = $('f-doel');
  if (!sel.options.length) {
    sel.innerHTML = DOELEN.map(d => `<option value="${d[0]}">${esc(d[1])}</option>`).join('');
    let v = null; try { v = localStorage.getItem('mb-doel'); } catch (e) {}
    sel.value = DOELEN.some(d => d[0] === v) ? v : (['laposta', 'mailchimp', 'brevo'].includes(instellingen.provider) ? instellingen.provider : 'algemeen');
  }
}
function bestandOpslaan(naam, tekst) {
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob([tekst], { type: 'text/html;charset=utf-8' }));
  a.download = naam; document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 2000);
}
async function exporteer(wat) {
  const r = await post('mail_html_export', Object.assign(payload(), { doel: $('f-doel').value }), mail.id ? '&id=' + encodeURIComponent(mail.id) : '');
  if (!r.ok) { melding(r.data.error || 'Export failed.', 'fout'); return; }
  if (wat === 'download') { bestandOpslaan(r.data.bestandsnaam, r.data.html); melding('HTML downloaded.', 'ok'); return; }
  try { await navigator.clipboard.writeText(r.data.html); melding('HTML copied to the clipboard.', 'ok'); }
  catch (e) {
    const t = document.createElement('textarea'); t.value = r.data.html; t.style.position = 'fixed'; t.style.opacity = '0'; document.body.appendChild(t); t.select();
    let ok = false; try { ok = document.execCommand('copy'); } catch (e2) {} t.remove();
    melding(ok ? 'HTML copied to the clipboard.' : 'Copying failed; use Download.', ok ? 'ok' : 'fout');
  }
}

// ---------- Kleuren: kiezer + kleurcode ----------
let kleurTeller = 0; const kleurCb = {};
function kleurHtml(w, cb, leeg) {
  const id = 'k' + (++kleurTeller); kleurCb[id] = cb; const dis = vergrendeld ? 'disabled' : '';
  return `<div><div style="display:flex; gap:6px; align-items:center;"><input type="color" id="${id}c" ${dis} value="${esc(w || '#ffffff')}" oninput="kleurPick('${id}', this.value)" style="width:44px; height:34px; padding:2px; flex:none;">
    <input type="text" id="${id}t" ${dis} value="${esc(w || '')}" placeholder="#00594f" maxlength="7" style="width:92px; flex:none;" oninput="kleurTik('${id}', this.value)">${leeg ? ` <button type="button" class="secondary" ${dis} onclick="kleurPick('${id}', '')">None</button>` : ''}</div>
    <div style="display:flex; gap:4px; flex-wrap:wrap; margin-top:4px;">${kleurSnel().map(c => `<button type="button" ${dis} title="${c}" onclick="kleurPick('${id}', '${c}')" style="width:20px; height:20px; padding:0; border:1px solid #999; border-radius:4px; background:${c}; cursor:pointer;"></button>`).join('')}</div></div>`;
}
function kleurSnel() {
  const uit = []; Object.values(mail.huisstijl || {}).concat(['#ffffff', '#f2f2f2', '#000000', '#1a7f3c', '#00594f']).forEach(c => { if (typeof c === 'string' && /^#[0-9a-f]{6}$/i.test(c) && !uit.includes(c.toLowerCase())) uit.push(c.toLowerCase()); });
  return uit.slice(0, 14);
}
function kleurPick(id, v) { const t = document.getElementById(id + 't'); if (t) t.value = v; const c = document.getElementById(id + 'c'); if (c && v) c.value = v; kleurCb[id](v); }
function kleurTik(id, v) {
  v = v.trim(); if (v && v[0] !== '#') v = '#' + v;
  if (/^#[0-9a-fA-F]{3}$/.test(v)) v = '#' + v.slice(1).split('').map(c => c + c).join('');
  if (!/^#[0-9a-fA-F]{6}$/.test(v)) return;
  v = v.toLowerCase(); const c = document.getElementById(id + 'c'); if (c) c.value = v; kleurCb[id](v);
}

// ---------- Blocks ----------
function maakPalet() {
  $('mb-pal').innerHTML = Object.entries(TYPES).map(([t, d]) => `<button class="secondary" draggable="true" ondragstart="sleepStartNieuw(event,'${t}')" ondragend="sleepEinde()" onclick="voegToe('${t}')"><span style="display:inline-block;width:22px;">${d.icoon}</span> ${esc(d.naam)}</button>`).join('') + `<button class="secondary" onclick="openLogoKiezer('blok')"><span style="display:inline-block;width:22px;">🏷</span> C.A. logo</button>`;
}
function voegToe(type, index = null) {
  if (vergrendeld) return;
  if (mail.blokken.length >= 60) { melding('Maximum of 60 blocks per email.', 'fout'); return; }
  const blok = Object.assign({ type }, TYPES[type].nieuw());
  const i = index == null ? mail.blokken.length : index;
  mail.blokken.splice(i, 0, blok);
  openBlok = i; tekenBlokken(); markeerWijziging();
}
function blokSamenvatting(b) {
  const t = TYPES[b.type];
  const hint = b.tekst || b.titel || b.label || b.url || (b.kolommen && b.kolommen[0] && b.kolommen[0].titel) || '';
  return t.naam + (hint ? ' — ' + String(hint).slice(0, 40) : '');
}
function veldHtml(i, f, b) {
  const [sleutel, label, soort, opties] = f;
  const w = getPad(b, sleutel);
  const dis = vergrendeld ? 'disabled' : '';
  const pad = `'${sleutel}'`;
  let inv = '';
  if (soort === 'tekst') inv = `<input type="text" ${dis} value="${esc(w)}" oninput="wijzig(${i},${pad},this.value)">`;
  else if (soort === 'url') inv = `<input type="url" ${dis} value="${esc(w)}" placeholder="https://" oninput="wijzig(${i},${pad},this.value)">`;
  else if (soort === 'schuif') inv = `<input type="range" ${dis} min="10" max="100" step="5" value="${esc(w ?? 100)}" style="width:80%;" oninput="this.nextElementSibling.textContent=this.value+' %'; wijzig(${i},${pad},this.value)"> <span>${esc(w ?? 100)} %</span>`;
  else if (soort === 'kleurblok') inv = kleurHtml(w, v => wijzig(i, sleutel, v), true);
  else if (soort === 'getal') inv = `<input type="number" ${dis} min="8" max="100" value="${esc(w)}" oninput="wijzig(${i},${pad},this.value)">`;
  else if (soort === 'tekstvlak') inv = `<textarea ${dis} oninput="wijzig(${i},${pad},this.value)">${esc(w)}</textarea><div class="mb-hint">**bold**, [link text](https://address), lines starting with “- ” become a bullet list, blank line = new paragraph.</div>`;
  else if (soort === 'uitlijning') inv = `<select ${dis} onchange="wijzig(${i},${pad},this.value)">${[['left', 'Left'], ['center', 'Center'], ['right', 'Right']].map(([v, n]) => `<option value="${v}" ${w === v ? 'selected' : ''}>${n}</option>`).join('')}</select>`;
  else if (soort === 'keuze') inv = `<select ${dis} onchange="wijzig(${i},${pad},this.value${opties && f[4] ? ',true' : ''})">${opties.map(([v, n]) => `<option value="${v}" ${String(w) === v ? 'selected' : ''}>${n}</option>`).join('')}</select>`;
  else if (soort === 'vink') inv = `<label><input type="checkbox" ${dis} ${w ? 'checked' : ''} onchange="wijzig(${i},${pad},this.checked)"> ${esc(label)}</label>`;
  else if (soort === 'afbeelding') inv = afbeeldingVeld(w, `wijzig(${i},${pad},this.value)`, `uploadAfbeelding(this, ${i}, ${pad})`);
  return `<div class="mb-veld">${soort === 'vink' ? '' : `<label>${esc(label)}</label>`}${inv}</div>`;
}
function afbeeldingVeld(w, oninput, onupload) {
  const dis = vergrendeld ? 'disabled' : '';
  const thumb = w ? `<img class="mb-thumb" src="${esc(w)}" alt="">` : '';
  return `${thumb}<input type="text" ${dis} value="${esc(w)}" placeholder="Image address, or upload below" oninput="${oninput}">
    <input type="file" ${dis} accept="image/jpeg,image/png,image/gif,image/webp" style="margin-top:4px;" onchange="${onupload}">`;
}
function blokBody(i, b) {
  const t = TYPES[b.type];
  let h = t.velden.map(f => veldHtml(i, f, b)).join('');
  if (b.type === 'kolommen') {
    for (let k = 0; k < b.aantal; k++) h += `<div class="mb-veld" style="border-top:1px solid #e3e8e6; padding-top:6px;"><label>Column ${k + 1} — title</label><input type="text" ${vergrendeld ? 'disabled' : ''} value="${esc(b.kolommen[k].titel)}" oninput="wijzig(${i},'kolommen.${k}.titel',this.value)"><label style="margin-top:4px;">Text</label><textarea ${vergrendeld ? 'disabled' : ''} oninput="wijzig(${i},'kolommen.${k}.tekst',this.value)">${esc(b.kolommen[k].tekst)}</textarea></div>`;
  }
  if (b.type === 'sociaal') {
    h += Object.entries(NETWERKEN).map(([n, naam]) => `<div class="mb-veld"><label>${naam} (link)</label><input type="url" ${vergrendeld ? 'disabled' : ''} placeholder="https://" value="${esc((b.links || {})[n] || '')}" oninput="wijzig(${i},'links.${n}',this.value)"></div>`).join('');
  }
  if (!h) h = '<div class="mb-hint">This block has no settings.</div>';
  return h;
}
function tekenBlokken() {
  $('mb-leeg').style.display = mail.blokken.length ? 'none' : 'block';
  $('mb-blokken').innerHTML = mail.blokken.map((b, i) => `
    <div class="mb-dropzone" data-i="${i}" ondragover="sleepOver(event, ${i})" ondragleave="sleepWeg(event)" ondrop="neerzetten(event, ${i})"></div>
    <div class="mb-blok ${i === openBlok ? 'open' : ''}" id="blok-${i}">
      <div class="mb-blok-kop" onclick="schakel(${i})">
        <span class="greep" ${vergrendeld ? '' : 'draggable="true"'} ondragstart="sleepStartBlok(event,${i})" ondragend="sleepEinde()" onclick="event.stopPropagation()" title="Drag">⠿</span>
        <span class="titel">${esc(blokSamenvatting(b))}</span>
        ${vergrendeld ? '' : `<button class="secondary" title="Move up" onclick="event.stopPropagation(); verplaats(${i},-1)">↑</button>
        <button class="secondary" title="Move down" onclick="event.stopPropagation(); verplaats(${i},1)">↓</button>
        <button class="secondary" title="Duplicate" onclick="event.stopPropagation(); dupliceer(${i})">⧉</button>
        <button class="secondary" title="Delete" onclick="event.stopPropagation(); verwijderBlok(${i})">✕</button>`}
      </div>
      <div class="mb-blok-body">${blokBody(i, b)}</div>
    </div>`).join('');
}
function schakel(i) { openBlok = openBlok === i ? -1 : i; tekenBlokken(); }
function wijzig(i, pad, w, hertekenen = false) {
  const b = mail.blokken[i];
  if (pad === 'niveau' || pad === 'aantal' || pad === 'hoogte' || pad === 'breedte') w = Number(w);
  setPad(b, pad, w);
  if (b.type === 'standaard' && (pad === 'soort' || pad === 'taal')) standaardVul(b);
  if (hertekenen) tekenBlokken();
  markeerWijziging();
}
function verplaats(i, d) { const j = i + d; if (j < 0 || j >= mail.blokken.length) return; [mail.blokken[i], mail.blokken[j]] = [mail.blokken[j], mail.blokken[i]]; openBlok = j; tekenBlokken(); markeerWijziging(); }
function dupliceer(i) { mail.blokken.splice(i + 1, 0, JSON.parse(JSON.stringify(mail.blokken[i]))); openBlok = i + 1; tekenBlokken(); markeerWijziging(); }
function verwijderBlok(i) { if (!confirm('Delete this block?')) return; mail.blokken.splice(i, 1); openBlok = -1; tekenBlokken(); markeerWijziging(); }

// ---------- Drag and drop ----------
function sleepStartBlok(e, i) { sleepIndex = i; sleepNieuw = null; e.dataTransfer.setData('text/plain', 'blok'); e.dataTransfer.effectAllowed = 'move'; }
function sleepStartNieuw(e, t) { sleepNieuw = t; sleepIndex = null; e.dataTransfer.setData('text/plain', 'nieuw'); e.dataTransfer.effectAllowed = 'copy'; }
function sleepEinde() { sleepIndex = null; sleepNieuw = null; document.querySelectorAll('.mb-dropzone.actief').forEach(z => z.classList.remove('actief')); }
function sleepOver(e, i) { if (vergrendeld || (sleepIndex == null && !sleepNieuw)) return; e.preventDefault(); e.currentTarget.classList.add('actief'); }
function sleepWeg(e) { e.currentTarget.classList.remove('actief'); }
function neerzetten(e, i) {
  e.preventDefault(); e.currentTarget.classList.remove('actief');
  const doel = i == null ? mail.blokken.length : i;
  if (sleepNieuw) { voegToe(sleepNieuw, doel); }
  else if (sleepIndex != null) {
    const [b] = mail.blokken.splice(sleepIndex, 1);
    const nieuweIdx = doel > sleepIndex ? doel - 1 : doel;
    mail.blokken.splice(nieuweIdx, 0, b); openBlok = nieuweIdx; tekenBlokken(); markeerWijziging();
  }
  sleepEinde();
}

// ---------- Images ----------
async function uploadBestand(bestand) {
  const fd = new FormData(); fd.append('bestand', bestand);
  const res = await fetch(API + '?action=mail_afbeelding_upload', { method: 'POST', credentials: 'same-origin', body: fd });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(data.error || 'Upload failed.');
  return data.src;
}
async function uploadAfbeelding(inp, i, pad) {
  if (!inp.files[0]) return;
  try { const src = await uploadBestand(inp.files[0]); setPad(mail.blokken[i], pad, src); tekenBlokken(); markeerWijziging(); }
  catch (e) { melding(e.message, 'fout'); }
}
async function uploadLogo(inp) {
  if (!inp.files[0]) return;
  try { mail.huisstijl.logo = await uploadBestand(inp.files[0]); tekenHuisstijl(); markeerWijziging(); }
  catch (e) { melding(e.message, 'fout'); }
}

// ---------- C.A.-logo's ----------
const LOGO_TALEN = {}, LOGO_BG = {"Green": "Green", "White": "White", "Transparent": "Transparent"}, LOGO_LN = {"Green": "Green", "White": "White", "Black": "Black"};
let logoData = null, logoModus = 'blok', logoZicht = [];
function logoSplits(n) { const p = n.replace(/\.png$/, '').replace(/\.pdf$/, '').split(' - '); return { naam: n, taal: p[0], lijn: (p[1] || '').replace(' Outline', ''), achtergrond: (p[2] || '').replace(' Background', ''), variant: p[3] || '' }; }
function vulKeuze(id, waarden, namen, alle, kies) {
  $(id).innerHTML = (alle ? `<option value="">All</option>` : '') + waarden.map(w => `<option value="${esc(w)}" ${w === kies ? 'selected' : ''}>${esc(namen[w] || w)}</option>`).join('');
}
async function openLogoKiezer(modus) {
  logoModus = modus; $('modal-logo').style.display = 'flex'; $('logo-status').textContent = '';
  if (!logoData) {
    $('logo-grid').textContent = 'Loading…';
    const r = await api('mail_logos');
    if (!r.ok) { $('logo-grid').textContent = r.data.error || 'Loading failed.'; return; }
    logoData = { lijst: r.data.logos.map(logoSplits), basis: r.data.miniatuurBasis };
    const uniek = k => [...new Set(logoData.lijst.map(l => l[k]))];
    vulKeuze('logo-taal', uniek('taal').sort(), LOGO_TALEN, false, 'English');
    vulKeuze('logo-achter', uniek('achtergrond'), LOGO_BG, true, '');
    vulKeuze('logo-lijn', uniek('lijn'), LOGO_LN, true, '');
  }
  tekenLogos();
}
function tekenLogos() {
  const t = $('logo-taal').value, a = $('logo-achter').value, l = $('logo-lijn').value;
  logoZicht = logoData.lijst.filter(x => x.taal === t && (!a || x.achtergrond === a) && (!l || x.lijn === l));
  $('logo-grid').innerHTML = logoZicht.map((x, i) => `<button class="secondary" style="padding:6px; text-align:center;" onclick="logoKies(${i})" title="${esc(x.naam)}"><span style="display:block; background:#9aa3a0; border-radius:4px; padding:4px;"><img src="${esc(logoData.basis + encodeURIComponent(x.naam))}" alt="" loading="lazy" style="width:100%; height:auto; display:block;"></span><span class="mb-hint" style="display:block;">${esc((LOGO_LN[x.lijn] || x.lijn) + ' · ' + (LOGO_BG[x.achtergrond] || x.achtergrond) + ' · ' + x.variant)}</span></button>`).join('') || '<span class="mb-hint">No logos found.</span>';
}
async function logoKies(i) {
  const x = logoZicht[i]; if (!x) return;
  $('logo-status').textContent = 'Fetching logo…';
  const r = await post('mail_logo_importeren', { naam: x.naam });
  if (!r.ok) { $('logo-status').textContent = r.data.error || 'Failed.'; return; }
  if (logoModus === 'blok') {
    mail.blokken.push({ type: 'afbeelding', src: r.data.src, alt: 'C.A. logo (' + (LOGO_TALEN[x.taal] || x.taal) + ')', link: '', volledig: false, breedte: 40, uitlijning: 'center', achtergrond: '', kleur: '', knopkleur: '', knoptekstkleur: '' });
    openBlok = mail.blokken.length - 1; tekenBlokken();
  } else { mail.huisstijl.logo = r.data.src; tekenHuisstijl(); }
  markeerWijziging(); $('modal-logo').style.display = 'none';
}

// ---------- House style ----------
function tekenHuisstijl() {
  const h = mail.huisstijl, dis = vergrendeld ? 'disabled' : '';
  $('tab-huisstijl').innerHTML = KLEUREN.map(([k, n]) => `<div class="mb-veld"><label>${n}</label>${kleurHtml(h[k], v => { mail.huisstijl[k] = v; markeerWijziging(); }, false)}</div>`).join('')
    + `<div class="mb-veld"><label>Font</label><select ${dis} onchange="mail.huisstijl.lettertype=this.value; markeerWijziging()">${Object.entries(LETTERTYPEN).map(([v, n]) => `<option value="${v}" ${h.lettertype === v ? 'selected' : ''}>${n}</option>`).join('')}</select><div class="mb-hint">Only fonts that work in every email program.</div></div>`
    + `<div class="mb-veld"><label>Other font (name from Google Fonts, e.g. Lato)</label><input type="text" ${dis} maxlength="40" value="${esc(h.eigenFont || '')}" oninput="mail.huisstijl.eigenFont=this.value; markeerWijziging()"><div class="mb-hint">Leave empty = the font above. Not every email program shows web fonts (Gmail sometimes does not); Arial is used then.</div></div>`
    + `<div class="mb-veld"><label>Logo at the top <button class="secondary" ${dis} onclick="openLogoKiezer('huisstijl')" style="padding:2px 8px;">Choose C.A. logo</button></label>${afbeeldingVeld(h.logo || '', "mail.huisstijl.logo=this.value; markeerWijziging()", 'uploadLogo(this)')}</div>`
    + `<div class="mb-veld"><label>Logo width (px)</label><input type="number" ${dis} min="40" max="400" value="${esc(h.logoBreedte)}" oninput="mail.huisstijl.logoBreedte=Number(this.value); markeerWijziging()"></div>`
    + `<div class="mb-veld"><label>Text at the bottom (e.g. address or contact)</label><textarea ${dis} style="min-height:70px;" oninput="mail.huisstijl.voettekst=this.value; markeerWijziging()">${esc(h.voettekst)}</textarea><div class="mb-hint">The unsubscribe link is added by the chosen mail tool (with HTML export you pick the tool and the right unsubscribe tag is included).</div></div>`;
}

// ---------- Preview ----------
let voorbeeldTimer = null;
function planVoorbeeld() { clearTimeout(voorbeeldTimer); voorbeeldTimer = setTimeout(vernieuwVoorbeeld, 350); }
async function vernieuwVoorbeeld() {
  const r = await post('mail_preview_render', { huisstijl: mail.huisstijl, blokken: mail.blokken, onderwerp: mail.onderwerp, voorbeeldtekst: mail.voorbeeldtekst });
  if (r.ok) $('mb-iframe').srcdoc = r.data.html;
}
function zetVoorbeeld(mobiel) {
  $('mb-voorbeeld').classList.toggle('mobiel', mobiel);
  $('v-mob').classList.toggle('actief', mobiel); $('v-desk').classList.toggle('actief', !mobiel);
}

// ---------- Tabs ----------
function toonTab(t) {
  ['blokken', 'huisstijl', 'verzenden'].forEach(x => { $('tab-' + x).style.display = x === t ? '' : 'none'; });
  document.querySelectorAll('.mb-tabs button').forEach(b => b.classList.toggle('actief', b.dataset.tab === t));
}

// ---------- Save / send ----------
function payload() {
  return { naam: mail.naam, onderwerp: mail.onderwerp, voorbeeldtekst: mail.voorbeeldtekst, huisstijl: mail.huisstijl, blokken: mail.blokken, lijsten: mail.lijsten, uitvoerDatum: mail.uitvoerDatum, uitvoerTijd: mail.uitvoerTijd };
}
async function opslaan(stil = false) {
  if (vergrendeld) return true;
  if (!mail.naam.trim()) { toonTab('verzenden'); $('f-naam').focus(); melding('Give the email a name first (Send tab).', 'fout'); return false; }
  const r = mail.id ? await post('mail_update', payload(), '&id=' + encodeURIComponent(mail.id)) : await post('mail_create', payload());
  if (!r.ok) { melding(r.data.error || 'Saving failed.', 'fout'); return false; }
  mail = Object.assign(mail, r.data.mail); gewijzigd = false;
  history.replaceState(null, '', 'mail_builder.php?id=' + encodeURIComponent(mail.id));
  if (!stil) melding('Saved.', 'ok');
  zetStatus(); return true;
}
async function testmail() {
  melding('Sending test email…', 'info');
  const r = await post('mail_testmail_versturen', payload(), mail.id ? '&id=' + encodeURIComponent(mail.id) : '');
  melding(r.ok ? 'Test email sent to ' + r.data.naar + '.' : (r.data.error || 'Sending failed.'), r.ok ? 'ok' : 'fout');
}
async function doorzetten(inplannen) {
  if (inplannen && !mail.uitvoerDatum) { toonTab('verzenden'); melding('Choose a send date and time first.', 'fout'); return; }
  const tekst = inplannen ? `The email will be scheduled in ${pn()} for ${mail.uitvoerDatum} ${mail.uitvoerTijd || '09:00'} and then sent to the chosen lists. Continue?` : `The email will be placed in ${pn()} as a draft. Continue?`;
  if (!confirm(tekst)) return;
  if (!(await opslaan(true))) return;
  melding(`Pushing to ${pn()}…`, 'info');
  const r = await post('mail_doorzetten', { inplannen }, '&id=' + encodeURIComponent(mail.id));
  if (r.data.mail) { mail = Object.assign(mail, r.data.mail); zetStatus(); }
  if (!r.ok) { melding(r.data.error || 'Pushing failed.', 'fout'); return; }
  const extra = (r.data.meldingen || []).length ? ' ' + pn() + ' reports: ' + r.data.meldingen.join('; ') : '';
  melding((inplannen ? `Scheduled in ${pn()}.` : `Draft is ready in ${pn()}.`) + extra, extra ? 'info' : 'ok');
}
function zetStatus() {
  const pm = pn(mail.externProvider);
  const namen = { concept: 'Draft', doorgezet: 'Draft in ' + pm + '', ingepland: 'Scheduled in ' + pm + '', verzonden: 'Sent' };
  $('mb-status').textContent = namen[mail.status] || mail.status;
  vergrendeld = ['ingepland', 'verzonden'].includes(mail.status);
  ['mb-opslaan', 'mb-doorzetten', 'mb-inplannen'].forEach(id => { $(id).disabled = vergrendeld; });
  tekenBlokken(); tekenHuisstijl();
  document.querySelectorAll('#tab-verzenden input').forEach(e => { e.disabled = vergrendeld; });
  if (vergrendeld) melding(`This email is already in ${pn(mail.externProvider)} and can no longer be changed here.`, 'info');
}

// ---------- Lists ----------
let lapostaLijsten = null;
function tekenLijsten() {
  const doel = $('f-lijsten');
  if (!lapostaGekoppeld) { doel.innerHTML = `<span class="mb-hint">${esc(pn())} is not connected yet. Ask IT to set up the connection.</span>`; return; }
  if (lapostaLijsten === null) { doel.innerHTML = 'Loading…'; return; }
  const bekend = new Set(lapostaLijsten.map(l => l.id));
  const alles = lapostaLijsten.concat(mail.lijsten.filter(id => !bekend.has(id)).map(id => ({ id, naam: id, aantal: 0 })));
  doel.innerHTML = alles.map(l => `<label style="display:block;"><input type="checkbox" ${mail.lijsten.includes(l.id) ? 'checked' : ''} ${vergrendeld ? 'disabled' : ''} onchange="kiesLijst('${esc(l.id)}', this.checked)"> ${esc(l.naam)}${l.aantal ? ` <span class="mb-hint">(${l.aantal} active)</span>` : ''}</label>`).join('') || `<span class="mb-hint">No lists found in ${esc(pn())}.</span>`;
}
function kiesLijst(id, aan) {
  if (aan && instellingen.providerEenLijst) mail.lijsten = [];
  mail.lijsten = mail.lijsten.filter(x => x !== id); if (aan) mail.lijsten.push(id); gewijzigd = true;
  if (instellingen.providerEenLijst) tekenLijsten();
}
async function haalLijsten() {
  if (!lapostaGekoppeld) { tekenLijsten(); return; }
  const r = await api('mail_lijsten');
  if (!r.ok) { lapostaLijsten = []; $('f-lijsten').innerHTML = `<span class="mb-hint">${esc(r.data.error || 'Fetching lists failed.')}</span>`; return; }
  lapostaLijsten = r.data.lijsten; tekenLijsten();
}
function toonAfzender() {
  $('f-afzender').textContent = instellingen.afzenderEmail ? `Sender: ${instellingen.afzenderNaam} <${instellingen.afzenderEmail}>` : 'Sender is not set yet (IT).';
}

// ---------- Settings (IT) ----------
async function openInstellingen() {
  const r = await api('mail_instellingen_get');
  if (!r.ok) { melding(r.data.error || 'Loading failed.', 'fout'); return; }
  provData = r.data;
  const i = r.data.instellingen;
  $('i-provider').innerHTML = PROV_OPTIES.map(o => `<option value="${o[0]}">${esc(o[1])}</option>`).join('');
  $('i-provider').value = r.data.provider;
  $('i-naam').value = i.afzenderNaam; $('i-email').value = i.afzenderEmail; $('i-antwoord').value = i.antwoordEmail; $('i-sleutel').value = ''; $('i-wissen').checked = false;
  wisselProvider();
  $('i-melding').innerHTML = ''; $('modal-laposta').style.display = 'flex';
}
function wisselProvider() {
  const p = $('i-provider').value, d = (provData.providers || []).find(x => x.id === p) || {};
  $('i-hint').textContent = (d.geenSleutel ? '' : 'The key is stored on the server only and is never shown again. ') + (PROV_HINTS[p] || '');
  $('i-sleutelveld').style.display = d.geenSleutel ? 'none' : '';
  $('i-wissenveld').style.display = d.geenSleutel ? 'none' : '';
  $('i-sleutellabel').textContent = d.sleutelLabel || 'API key';
  $('i-sleutelstatus').textContent = d.sleutelAanwezig ? 'set' : 'not set';
  $('i-sleutel').value = ''; $('i-wissen').checked = false;
}
async function opslaanInstellingen(lijstenOphalen) {
  const r = await post('mail_instellingen_update', { provider: $('i-provider').value, sleutel: $('i-sleutel').value, sleutelWissen: $('i-wissen').checked, afzenderNaam: $('i-naam').value, afzenderEmail: $('i-email').value, antwoordEmail: $('i-antwoord').value });
  if (!r.ok) { melding(r.data.error || 'Saving failed.', 'fout', 'i-melding'); return; }
  lapostaGekoppeld = r.data.sleutelAanwezig; instellingen = Object.assign(instellingen, r.data.instellingen);
  const pd = (provData.providers || []).find(x => x.id === r.data.provider); if (pd) pd.sleutelAanwezig = r.data.sleutelAanwezig;
  provData.provider = r.data.provider; zetProviderTeksten(); lapostaLijsten = null; wisselProvider();
  instellingen.afzenderNaam = $('i-naam').value; instellingen.afzenderEmail = $('i-email').value; toonAfzender();
  if (lijstenOphalen && lapostaGekoppeld) {
    const l = await api('mail_lijsten');
    if (!l.ok) { melding(l.data.error || 'The key does not work.', 'fout', 'i-melding'); return; }
    lapostaLijsten = l.data.lijsten; tekenLijsten();
    melding('Connection works: ' + l.data.lijsten.length + ' list(s) found.', 'ok', 'i-melding');
  } else melding('Saved.', 'ok', 'i-melding');
  if (lapostaLijsten === null) haalLijsten(); else tekenLijsten();
}

// ---------- Start ----------
async function start() {
  maakPalet();
  const id = new URLSearchParams(location.search).get('id');
  if (id) {
    const r = await api('mail_get', {}, '&id=' + encodeURIComponent(id));
    if (!r.ok) { melding(r.data.error || 'Loading failed.', 'fout'); return; }
    mail = r.data.mail; instellingen = r.data.instellingen; lapostaGekoppeld = r.data.lapostaGekoppeld;
  } else {
    const r = await api('mail_nieuw_defaults');
    if (!r.ok) { melding(r.data.error || 'Loading failed.', 'fout'); return; }
    mail.huisstijl = r.data.huisstijl; instellingen = r.data.instellingen; lapostaGekoppeld = r.data.lapostaGekoppeld;
    mail.lijsten = (instellingen.standaardLijsten || []).slice();
  }
  $('f-naam').value = mail.naam || ''; $('f-onderwerp').value = mail.onderwerp || ''; $('f-voorbeeld').value = mail.voorbeeldtekst || '';
  $('f-datum').value = mail.uitvoerDatum || ''; $('f-tijd').value = mail.uitvoerTijd || '';
  toonAfzender(); zetProviderTeksten(); zetStatus(); tekenLijsten(); vernieuwVoorbeeld(); haalLijsten();
}
start();
</script>
</body>
</html>
