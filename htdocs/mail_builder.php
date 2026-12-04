<?php
require __DIR__ . '/config.php';
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if (!heeft_rol(['admin', 'voorzitter', 'media_coordinator', 'social_media_coordinator'])) {
    http_response_code(403);
    echo 'Only the coordinators, the chair and IT may build email campaigns.';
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
      <?php if ($magInstellen): ?><button class="secondary" onclick="openInstellingen()">⚙ Laposta connection</button><?php endif; ?>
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
        <div class="mb-veld"><label>Recipients (Laposta lists)</label><div id="f-lijsten" style="font-size:13px;">Loading…</div></div>
        <div class="mb-veld" style="display:flex; gap:8px;">
          <div style="flex:1;"><label>Send date</label><input type="date" id="f-datum" onchange="mail.uitvoerDatum=this.value; markeerWijziging()"></div>
          <div style="flex:1;"><label>Time</label><input type="time" id="f-tijd" onchange="mail.uitvoerTijd=this.value; markeerWijziging()"></div>
        </div>
        <p class="mb-hint">The send date automatically appears in the shared agenda. Times are in the Laposta account's timezone (Europe/Amsterdam by default).</p>
        <p class="mb-hint" id="f-afzender"></p>
        <div style="display:flex; flex-direction:column; gap:6px; margin-top:10px;">
          <button class="secondary" id="mb-doorzetten" onclick="doorzetten(false)">Push to Laposta as a draft</button>
          <button class="primary" id="mb-inplannen" onclick="doorzetten(true)">Schedule in Laposta for the send date</button>
        </div>
        <p class="mb-hint">After pushing, Laposta reviews the email and sends it at the chosen time, including an unsubscribe link. It can then no longer be changed here.</p>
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

<?php if ($magInstellen): ?>
<div class="mb-modal" id="modal-laposta" onclick="if(event.target===this) this.style.display='none'">
  <div class="doos">
    <h2 style="margin-top:0;">Laposta connection</h2>
    <p class="mb-hint">Create the API key in Laposta under Account → Integrations → API. It is stored on the server only and is never shown again. The sender address must be approved as a sender in Laposta, and the data processing agreement must be signed.</p>
    <div class="mb-veld"><label>API key <span id="i-sleutelstatus" class="mb-badge"></span></label><input type="password" id="i-sleutel" autocomplete="off" placeholder="Leave empty to keep the current one"></div>
    <div class="mb-veld"><label>Sender name</label><input type="text" id="i-naam" maxlength="100"></div>
    <div class="mb-veld"><label>Sender address</label><input type="email" id="i-email"></div>
    <div class="mb-veld"><label>Reply-to address (optional)</label><input type="email" id="i-antwoord"></div>
    <div class="mb-veld"><label><input type="checkbox" id="i-wissen"> Remove API key</label></div>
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
Object.values(TYPES).forEach(t => t.velden.push(['achtergrond', 'Background colour of this block', 'kleurblok']));
const NETWERKEN = { facebook: 'Facebook', instagram: 'Instagram', x: 'X', linkedin: 'LinkedIn', youtube: 'YouTube', website: 'Website' };
const KLEUREN = [['achtergrond', 'Background'], ['kaart', 'Content area'], ['tekst', 'Text'], ['titel', 'Titles'], ['knop', 'Button'], ['knoptekst', 'Button text'], ['link', 'Links']];
const LETTERTYPEN = { arial: 'Arial', verdana: 'Verdana', tahoma: 'Tahoma', trebuchet: 'Trebuchet MS', georgia: 'Georgia', times: 'Times New Roman' };

let mail = { id: null, naam: '', onderwerp: '', voorbeeldtekst: '', huisstijl: {}, blokken: [], lijsten: [], uitvoerDatum: '', uitvoerTijd: '', status: 'concept' };
let instellingen = {}, lapostaGekoppeld = false, vergrendeld = false, gewijzigd = false, openBlok = -1, sleepIndex = null, sleepNieuw = null;

function melding(tekst, soort = 'info', doel = 'mb-melding') { $(doel).innerHTML = tekst ? `<div class="mb-melding ${soort}">${esc(tekst)}</div>` : ''; }
function markeerWijziging() { gewijzigd = true; planVoorbeeld(); }
window.addEventListener('beforeunload', e => { if (gewijzigd && !vergrendeld) { e.preventDefault(); e.returnValue = ''; } });

function getPad(o, pad) { return pad.split('.').reduce((a, k) => (a == null ? a : a[k]), o); }
function setPad(o, pad, w) { const d = pad.split('.'); const l = d.pop(); const t = d.reduce((a, k) => a[k], o); t[l] = w; }

// ---------- Kleuren: kiezer + kleurcode ----------
let kleurTeller = 0; const kleurCb = {};
function kleurHtml(w, cb, leeg) {
  const id = 'k' + (++kleurTeller); kleurCb[id] = cb; const dis = vergrendeld ? 'disabled' : '';
  return `<span style="display:inline-flex; gap:6px; align-items:center;"><input type="color" id="${id}c" ${dis} value="${esc(w || '#ffffff')}" oninput="kleurPick('${id}', this.value)">
    <input type="text" id="${id}t" ${dis} value="${esc(w || '')}" placeholder="#00594f" maxlength="7" style="width:92px;" oninput="kleurTik('${id}', this.value)">${leeg ? ` <button class="secondary" ${dis} onclick="kleurPick('${id}', '')">None</button>` : ''}<br><span style="display:inline-flex; gap:4px; flex-wrap:wrap; margin-top:4px;">${kleurSnel().map(c => `<button type="button" ${dis} title="${c}" onclick="kleurPick('${id}', '${c}')" style="width:20px; height:20px; padding:0; border:1px solid #999; border-radius:4px; background:${c}; cursor:pointer;"></button>`).join('')}</span></span>`;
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
  $('mb-pal').innerHTML = Object.entries(TYPES).map(([t, d]) => `<button class="secondary" draggable="true" ondragstart="sleepStartNieuw(event,'${t}')" ondragend="sleepEinde()" onclick="voegToe('${t}')"><span style="display:inline-block;width:22px;">${d.icoon}</span> ${esc(d.naam)}</button>`).join('');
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

// ---------- House style ----------
function tekenHuisstijl() {
  const h = mail.huisstijl, dis = vergrendeld ? 'disabled' : '';
  $('tab-huisstijl').innerHTML = KLEUREN.map(([k, n]) => `<div class="mb-veld" style="display:flex; align-items:center; gap:8px;">${kleurHtml(h[k], v => { mail.huisstijl[k] = v; markeerWijziging(); }, false)}<label style="margin:0;">${n}</label></div>`).join('')
    + `<div class="mb-veld"><label>Font</label><select ${dis} onchange="mail.huisstijl.lettertype=this.value; markeerWijziging()">${Object.entries(LETTERTYPEN).map(([v, n]) => `<option value="${v}" ${h.lettertype === v ? 'selected' : ''}>${n}</option>`).join('')}</select><div class="mb-hint">Only fonts that work in every email program.</div></div>`
    + `<div class="mb-veld"><label>Logo at the top</label>${afbeeldingVeld(h.logo || '', "mail.huisstijl.logo=this.value; markeerWijziging()", 'uploadLogo(this)')}</div>`
    + `<div class="mb-veld"><label>Logo width (px)</label><input type="number" ${dis} min="40" max="400" value="${esc(h.logoBreedte)}" oninput="mail.huisstijl.logoBreedte=Number(this.value); markeerWijziging()"></div>`
    + `<div class="mb-veld"><label>Text at the bottom (e.g. address or contact)</label><textarea ${dis} style="min-height:70px;" oninput="mail.huisstijl.voettekst=this.value; markeerWijziging()">${esc(h.voettekst)}</textarea><div class="mb-hint">Laposta adds the unsubscribe link itself.</div></div>`;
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
  const r = await post('mail_testmail_versturen', payload());
  melding(r.ok ? 'Test email sent to ' + r.data.naar + '.' : (r.data.error || 'Sending failed.'), r.ok ? 'ok' : 'fout');
}
async function doorzetten(inplannen) {
  if (inplannen && !mail.uitvoerDatum) { toonTab('verzenden'); melding('Choose a send date and time first.', 'fout'); return; }
  const tekst = inplannen ? `The email will be scheduled in Laposta for ${mail.uitvoerDatum} ${mail.uitvoerTijd || '09:00'} and then sent to the chosen lists. Continue?` : 'The email will be placed in Laposta as a draft. Continue?';
  if (!confirm(tekst)) return;
  if (!(await opslaan(true))) return;
  melding('Pushing to Laposta…', 'info');
  const r = await post('mail_doorzetten', { inplannen }, '&id=' + encodeURIComponent(mail.id));
  if (r.data.mail) { mail = Object.assign(mail, r.data.mail); zetStatus(); }
  if (!r.ok) { melding(r.data.error || 'Pushing failed.', 'fout'); return; }
  const extra = (r.data.meldingen || []).length ? ' Laposta reports: ' + r.data.meldingen.join('; ') : '';
  melding((inplannen ? 'Scheduled in Laposta.' : 'Draft is ready in Laposta.') + extra, extra ? 'info' : 'ok');
}
function zetStatus() {
  const namen = { concept: 'Draft', doorgezet: 'Draft in Laposta', ingepland: 'Scheduled in Laposta', verzonden: 'Sent' };
  $('mb-status').textContent = namen[mail.status] || mail.status;
  vergrendeld = ['ingepland', 'verzonden'].includes(mail.status);
  ['mb-opslaan', 'mb-doorzetten', 'mb-inplannen'].forEach(id => { $(id).disabled = vergrendeld; });
  tekenBlokken(); tekenHuisstijl();
  document.querySelectorAll('#tab-verzenden input').forEach(e => { e.disabled = vergrendeld; });
  if (vergrendeld) melding('This email is already in Laposta and can no longer be changed here.', 'info');
}

// ---------- Lists ----------
let lapostaLijsten = null;
function tekenLijsten() {
  const doel = $('f-lijsten');
  if (!lapostaGekoppeld) { doel.innerHTML = '<span class="mb-hint">Laposta is not connected yet. Ask IT to set up the connection.</span>'; return; }
  if (lapostaLijsten === null) { doel.innerHTML = 'Loading…'; return; }
  const bekend = new Set(lapostaLijsten.map(l => l.id));
  const alles = lapostaLijsten.concat(mail.lijsten.filter(id => !bekend.has(id)).map(id => ({ id, naam: id, aantal: 0 })));
  doel.innerHTML = alles.map(l => `<label style="display:block;"><input type="checkbox" ${mail.lijsten.includes(l.id) ? 'checked' : ''} ${vergrendeld ? 'disabled' : ''} onchange="kiesLijst('${esc(l.id)}', this.checked)"> ${esc(l.naam)}${l.aantal ? ` <span class="mb-hint">(${l.aantal} active)</span>` : ''}</label>`).join('') || '<span class="mb-hint">No lists found in Laposta.</span>';
}
function kiesLijst(id, aan) { mail.lijsten = mail.lijsten.filter(x => x !== id); if (aan) mail.lijsten.push(id); gewijzigd = true; }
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
  const i = r.data.instellingen;
  $('i-naam').value = i.afzenderNaam; $('i-email').value = i.afzenderEmail; $('i-antwoord').value = i.antwoordEmail; $('i-sleutel').value = ''; $('i-wissen').checked = false;
  $('i-sleutelstatus').textContent = r.data.sleutelAanwezig ? 'set' : 'not set';
  $('i-melding').innerHTML = ''; $('modal-laposta').style.display = 'flex';
}
async function opslaanInstellingen(lijstenOphalen) {
  const r = await post('mail_instellingen_update', { lapostaSleutel: $('i-sleutel').value, sleutelWissen: $('i-wissen').checked, afzenderNaam: $('i-naam').value, afzenderEmail: $('i-email').value, antwoordEmail: $('i-antwoord').value });
  if (!r.ok) { melding(r.data.error || 'Saving failed.', 'fout', 'i-melding'); return; }
  lapostaGekoppeld = r.data.sleutelAanwezig;
  instellingen.afzenderNaam = $('i-naam').value; instellingen.afzenderEmail = $('i-email').value; toonAfzender();
  $('i-sleutelstatus').textContent = lapostaGekoppeld ? 'set' : 'not set'; $('i-sleutel').value = '';
  if (lijstenOphalen && lapostaGekoppeld) {
    const l = await api('mail_lijsten');
    if (!l.ok) { melding(l.data.error || 'The key does not work.', 'fout', 'i-melding'); return; }
    lapostaLijsten = l.data.lijsten; tekenLijsten();
    melding('Connection works: ' + l.data.lijsten.length + ' list(s) found.', 'ok', 'i-melding');
  } else melding('Saved.', 'ok', 'i-melding');
  tekenLijsten();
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
  toonAfzender(); zetStatus(); tekenLijsten(); vernieuwVoorbeeld(); haalLijsten();
}
start();
</script>
</body>
</html>
