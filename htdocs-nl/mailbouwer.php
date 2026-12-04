<?php
require __DIR__ . '/config.php';
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if (!heeft_rol(['admin', 'voorzitter', 'media_coordinator', 'social_media_coordinator'])) {
    http_response_code(403);
    echo 'Alleen de coördinatoren, de voorzitter en IT mogen e-mailcampagnes bouwen.';
    exit;
}
$magInstellen = heeft_vaste_it();
?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>E-mail bouwen — <?= htmlspecialchars(DISTRICT_NAME) ?></title>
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
      <a href="locaties.php?tab=campagnes" class="secondary" style="padding:8px 12px; border-radius:6px; text-decoration:none;">← Campagnes</a>
      <strong style="font-size:18px;">✉ E-mail bouwen</strong>
      <span id="mb-status" class="mb-badge">Nieuw</span>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <?php if ($magInstellen): ?><button class="secondary" onclick="openInstellingen()">⚙ Laposta-koppeling</button><?php endif; ?>
      <button class="secondary" id="mb-test" onclick="testmail()">Testmail naar mezelf</button>
      <button class="primary" id="mb-opslaan" onclick="opslaan()">Opslaan</button>
    </div>
  </div>
  <div id="mb-melding"></div>

  <div class="mb-wrap">
    <!-- Links: onderdelen, huisstijl, verzenden -->
    <div class="mb-paneel">
      <div class="mb-tabs">
        <button class="secondary actief" data-tab="blokken" onclick="toonTab('blokken')">Blokken</button>
        <button class="secondary" data-tab="huisstijl" onclick="toonTab('huisstijl')">Huisstijl</button>
        <button class="secondary" data-tab="verzenden" onclick="toonTab('verzenden')">Verzenden</button>
      </div>

      <div id="tab-blokken">
        <p class="mb-hint" style="margin-top:0;">Sleep een blok naar de e-mail of klik erop om het onderaan toe te voegen.</p>
        <div class="mb-pal" id="mb-pal"></div>
      </div>

      <div id="tab-huisstijl" style="display:none;"></div>

      <div id="tab-verzenden" style="display:none;">
        <div class="mb-veld"><label>Naam (alleen voor ons)</label><input type="text" id="f-naam" maxlength="120" oninput="mail.naam=this.value; markeerWijziging()"></div>
        <div class="mb-veld"><label>Onderwerp van de e-mail</label><input type="text" id="f-onderwerp" maxlength="150" oninput="mail.onderwerp=this.value; markeerWijziging()"></div>
        <div class="mb-veld"><label>Voorbeeldtekst (korte tekst naast het onderwerp)</label><input type="text" id="f-voorbeeld" maxlength="150" oninput="mail.voorbeeldtekst=this.value; markeerWijziging()"></div>
        <div class="mb-veld"><label>Ontvangers (Laposta-lijsten)</label><div id="f-lijsten" style="font-size:13px;">Laden…</div></div>
        <div class="mb-veld" style="display:flex; gap:8px;">
          <div style="flex:1;"><label>Uitvoerdatum</label><input type="date" id="f-datum" onchange="mail.uitvoerDatum=this.value; markeerWijziging()"></div>
          <div style="flex:1;"><label>Tijd</label><input type="time" id="f-tijd" onchange="mail.uitvoerTijd=this.value; markeerWijziging()"></div>
        </div>
        <p class="mb-hint">De uitvoerdatum komt automatisch in de Gezamenlijke agenda. Tijden zijn Nederlandse tijd.</p>
        <p class="mb-hint" id="f-afzender"></p>
        <div style="display:flex; flex-direction:column; gap:6px; margin-top:10px;">
          <button class="secondary" id="mb-doorzetten" onclick="doorzetten(false)">Zet als concept door naar Laposta</button>
          <button class="primary" id="mb-inplannen" onclick="doorzetten(true)">Plan in bij Laposta op de uitvoerdatum</button>
        </div>
        <p class="mb-hint">Na doorzetten kijkt Laposta de e-mail na en verstuurt hem op het gekozen moment, inclusief afmeldlink. Hier is hij dan niet meer te wijzigen.</p>
      </div>
    </div>

    <!-- Midden: de blokken -->
    <div class="mb-paneel">
      <div id="mb-blokken"></div>
      <div class="mb-dropzone" id="mb-drop-einde" ondragover="sleepOver(event, null)" ondragleave="sleepWeg(event)" ondrop="neerzetten(event, null)"></div>
      <div id="mb-leeg" class="mb-hint" style="text-align:center; padding:30px 0;">Nog geen blokken. Begin links met een blok te kiezen, bijvoorbeeld een Titel.</div>
    </div>

    <!-- Rechts: voorbeeld -->
    <div class="mb-paneel mb-voorbeeld" id="mb-voorbeeld">
      <div style="display:flex; gap:6px; margin-bottom:8px;">
        <button class="secondary actief" id="v-desk" onclick="zetVoorbeeld(false)">🖥 Computer</button>
        <button class="secondary" id="v-mob" onclick="zetVoorbeeld(true)">📱 Mobiel</button>
      </div>
      <iframe id="mb-iframe" sandbox="" title="Voorbeeld van de e-mail"></iframe>
    </div>
  </div>
</div>

<?php if ($magInstellen): ?>
<div class="mb-modal" id="modal-laposta" onclick="if(event.target===this) this.style.display='none'">
  <div class="doos">
    <h2 style="margin-top:0;">Laposta-koppeling</h2>
    <p class="mb-hint">De API-sleutel maak je in Laposta onder Account → Integraties → API. Hij wordt alleen op de server bewaard en is nooit meer zichtbaar. Het afzenderadres moet in Laposta als afzender zijn goedgekeurd, en de verwerkersovereenkomst moet getekend zijn.</p>
    <div class="mb-veld"><label>API-sleutel <span id="i-sleutelstatus" class="mb-badge"></span></label><input type="password" id="i-sleutel" autocomplete="off" placeholder="Laat leeg om de huidige te houden"></div>
    <div class="mb-veld"><label>Afzendernaam</label><input type="text" id="i-naam" maxlength="100"></div>
    <div class="mb-veld"><label>Afzenderadres</label><input type="email" id="i-email"></div>
    <div class="mb-veld"><label>Antwoordadres (optioneel)</label><input type="email" id="i-antwoord"></div>
    <div class="mb-veld"><label><input type="checkbox" id="i-wissen"> API-sleutel verwijderen</label></div>
    <div id="i-melding"></div>
    <div style="display:flex; gap:8px; justify-content:flex-end;">
      <button class="secondary" onclick="document.getElementById('modal-laposta').style.display='none'">Sluiten</button>
      <button class="secondary" onclick="opslaanInstellingen(true)">Opslaan en lijsten ophalen</button>
      <button class="primary" onclick="opslaanInstellingen(false)">Opslaan</button>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
const API = 'api_mailbouwer.php';
const $ = id => document.getElementById(id);
function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
async function api(actie, opties = {}, query = '') {
  const res = await fetch(API + '?action=' + actie + query, Object.assign({ credentials: 'same-origin', cache: 'no-store' }, opties));
  let data = {}; try { data = await res.json(); } catch (e) {}
  return { ok: res.ok, status: res.status, data };
}
const post = (actie, body, query = '') => api(actie, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }, query);

const TYPES = {
  titel: { naam: 'Titel', icoon: 'H', velden: [['tekst', 'Titel', 'tekst'], ['niveau', 'Grootte', 'keuze', [['1', 'Groot'], ['2', 'Kleiner']]], ['uitlijning', 'Uitlijning', 'uitlijning']], nieuw: () => ({ tekst: 'Titel van dit blok', niveau: 1, uitlijning: 'left' }) },
  tekst: { naam: 'Tekst', icoon: '¶', velden: [['tekst', 'Tekst', 'tekstvlak'], ['uitlijning', 'Uitlijning', 'uitlijning']], nieuw: () => ({ tekst: 'Schrijf hier je tekst.', uitlijning: 'left' }) },
  afbeelding: { naam: 'Afbeelding', icoon: '🖼', velden: [['src', 'Afbeelding', 'afbeelding'], ['alt', 'Omschrijving (voor als de afbeelding niet laadt)', 'tekst'], ['link', 'Link bij klikken (optioneel)', 'url'], ['breedte', 'Breedte van de afbeelding', 'schuif'], ['uitlijning', 'Uitlijning', 'uitlijning'], ['volledig', 'Over de volle breedte', 'vink']], nieuw: () => ({ src: '', alt: '', link: '', volledig: false, breedte: 100, uitlijning: 'center' }) },
  tekstafbeelding: { naam: 'Tekst + afbeelding', icoon: '▥', velden: [['src', 'Afbeelding', 'afbeelding'], ['alt', 'Omschrijving afbeelding', 'tekst'], ['positie', 'Afbeelding staat', 'keuze', [['links', 'Links'], ['rechts', 'Rechts']]], ['titel', 'Titel', 'tekst'], ['tekst', 'Tekst', 'tekstvlak'], ['knopLabel', 'Knoptekst (optioneel)', 'tekst'], ['knopUrl', 'Knoplink', 'url']], nieuw: () => ({ src: '', alt: '', positie: 'links', titel: 'Titel', tekst: 'Schrijf hier je tekst.', knopLabel: '', knopUrl: '' }) },
  kolommen: { naam: 'Kolommen', icoon: '▥▥', velden: [['aantal', 'Aantal kolommen', 'keuze', [['2', '2'], ['3', '3']], true]], nieuw: () => ({ aantal: 2, kolommen: [{ titel: 'Kolom 1', tekst: 'Tekst' }, { titel: 'Kolom 2', tekst: 'Tekst' }, { titel: '', tekst: '' }] }) },
  knop: { naam: 'Knop', icoon: '⬭', velden: [['label', 'Tekst op de knop', 'tekst'], ['url', 'Link (https://…)', 'url'], ['uitlijning', 'Uitlijning', 'uitlijning']], nieuw: () => ({ label: 'Lees meer', url: '', uitlijning: 'center' }) },
  lijn: { naam: 'Lijn', icoon: '—', velden: [], nieuw: () => ({}) },
  witruimte: { naam: 'Witruimte', icoon: '↕', velden: [['hoogte', 'Hoogte (px)', 'getal']], nieuw: () => ({ hoogte: 24 }) },
  filmpje: { naam: 'Filmpje (link)', icoon: '▶', velden: [['url', 'Link naar het filmpje (YouTube e.d.)', 'url'], ['titel', 'Tekst bij de link', 'tekst']], nieuw: () => ({ url: '', titel: 'Bekijk het filmpje' }) },
  sociaal: { naam: 'Sociale media', icoon: '@', velden: [['uitlijning', 'Uitlijning', 'uitlijning']], nieuw: () => ({ links: {}, uitlijning: 'center' }) },
};
Object.values(TYPES).forEach(t => t.velden.push(['achtergrond', 'Achtergrondkleur van dit blok', 'kleurblok']));
const NETWERKEN = { facebook: 'Facebook', instagram: 'Instagram', x: 'X', linkedin: 'LinkedIn', youtube: 'YouTube', website: 'Website' };
const KLEUREN = [['achtergrond', 'Achtergrond'], ['kaart', 'Vlak met inhoud'], ['tekst', 'Tekst'], ['titel', 'Titels'], ['knop', 'Knop'], ['knoptekst', 'Tekst op knop'], ['link', 'Links']];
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
    <input type="text" id="${id}t" ${dis} value="${esc(w || '')}" placeholder="#00594f" maxlength="7" style="width:92px;" oninput="kleurTik('${id}', this.value)">${leeg ? ` <button class="secondary" ${dis} onclick="kleurPick('${id}', '')">Geen</button>` : ''}<br><span style="display:inline-flex; gap:4px; flex-wrap:wrap; margin-top:4px;">${kleurSnel().map(c => `<button type="button" ${dis} title="${c}" onclick="kleurPick('${id}', '${c}')" style="width:20px; height:20px; padding:0; border:1px solid #999; border-radius:4px; background:${c}; cursor:pointer;"></button>`).join('')}</span></span>`;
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

// ---------- Blokken ----------
function maakPalet() {
  $('mb-pal').innerHTML = Object.entries(TYPES).map(([t, d]) => `<button class="secondary" draggable="true" ondragstart="sleepStartNieuw(event,'${t}')" ondragend="sleepEinde()" onclick="voegToe('${t}')"><span style="display:inline-block;width:22px;">${d.icoon}</span> ${esc(d.naam)}</button>`).join('');
}
function voegToe(type, index = null) {
  if (vergrendeld) return;
  if (mail.blokken.length >= 60) { melding('Maximaal 60 blokken per e-mail.', 'fout'); return; }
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
  else if (soort === 'tekstvlak') inv = `<textarea ${dis} oninput="wijzig(${i},${pad},this.value)">${esc(w)}</textarea><div class="mb-hint">**vet**, [linktekst](https://adres), regels die met “- ” beginnen worden een opsomming, lege regel = nieuwe alinea.</div>`;
  else if (soort === 'uitlijning') inv = `<select ${dis} onchange="wijzig(${i},${pad},this.value)">${[['left', 'Links'], ['center', 'Midden'], ['right', 'Rechts']].map(([v, n]) => `<option value="${v}" ${w === v ? 'selected' : ''}>${n}</option>`).join('')}</select>`;
  else if (soort === 'keuze') inv = `<select ${dis} onchange="wijzig(${i},${pad},this.value${opties && f[4] ? ',true' : ''})">${opties.map(([v, n]) => `<option value="${v}" ${String(w) === v ? 'selected' : ''}>${n}</option>`).join('')}</select>`;
  else if (soort === 'vink') inv = `<label><input type="checkbox" ${dis} ${w ? 'checked' : ''} onchange="wijzig(${i},${pad},this.checked)"> ${esc(label)}</label>`;
  else if (soort === 'afbeelding') inv = afbeeldingVeld(w, `wijzig(${i},${pad},this.value)`, `uploadAfbeelding(this, ${i}, ${pad})`);
  return `<div class="mb-veld">${soort === 'vink' ? '' : `<label>${esc(label)}</label>`}${inv}</div>`;
}
function afbeeldingVeld(w, oninput, onupload) {
  const dis = vergrendeld ? 'disabled' : '';
  const thumb = w ? `<img class="mb-thumb" src="${esc(w)}" alt="">` : '';
  return `${thumb}<input type="text" ${dis} value="${esc(w)}" placeholder="Adres van de afbeelding of upload hieronder" oninput="${oninput}">
    <input type="file" ${dis} accept="image/jpeg,image/png,image/gif,image/webp" style="margin-top:4px;" onchange="${onupload}">`;
}
function blokBody(i, b) {
  const t = TYPES[b.type];
  let h = t.velden.map(f => veldHtml(i, f, b)).join('');
  if (b.type === 'kolommen') {
    for (let k = 0; k < b.aantal; k++) h += `<div class="mb-veld" style="border-top:1px solid #e3e8e6; padding-top:6px;"><label>Kolom ${k + 1} — titel</label><input type="text" ${vergrendeld ? 'disabled' : ''} value="${esc(b.kolommen[k].titel)}" oninput="wijzig(${i},'kolommen.${k}.titel',this.value)"><label style="margin-top:4px;">Tekst</label><textarea ${vergrendeld ? 'disabled' : ''} oninput="wijzig(${i},'kolommen.${k}.tekst',this.value)">${esc(b.kolommen[k].tekst)}</textarea></div>`;
  }
  if (b.type === 'sociaal') {
    h += Object.entries(NETWERKEN).map(([n, naam]) => `<div class="mb-veld"><label>${naam} (link)</label><input type="url" ${vergrendeld ? 'disabled' : ''} placeholder="https://" value="${esc((b.links || {})[n] || '')}" oninput="wijzig(${i},'links.${n}',this.value)"></div>`).join('');
  }
  if (!h) h = '<div class="mb-hint">Dit blok heeft geen instellingen.</div>';
  return h;
}
function tekenBlokken() {
  $('mb-leeg').style.display = mail.blokken.length ? 'none' : 'block';
  $('mb-blokken').innerHTML = mail.blokken.map((b, i) => `
    <div class="mb-dropzone" data-i="${i}" ondragover="sleepOver(event, ${i})" ondragleave="sleepWeg(event)" ondrop="neerzetten(event, ${i})"></div>
    <div class="mb-blok ${i === openBlok ? 'open' : ''}" id="blok-${i}">
      <div class="mb-blok-kop" onclick="schakel(${i})">
        <span class="greep" ${vergrendeld ? '' : 'draggable="true"'} ondragstart="sleepStartBlok(event,${i})" ondragend="sleepEinde()" onclick="event.stopPropagation()" title="Slepen">⠿</span>
        <span class="titel">${esc(blokSamenvatting(b))}</span>
        ${vergrendeld ? '' : `<button class="secondary" title="Omhoog" onclick="event.stopPropagation(); verplaats(${i},-1)">↑</button>
        <button class="secondary" title="Omlaag" onclick="event.stopPropagation(); verplaats(${i},1)">↓</button>
        <button class="secondary" title="Dupliceren" onclick="event.stopPropagation(); dupliceer(${i})">⧉</button>
        <button class="secondary" title="Verwijderen" onclick="event.stopPropagation(); verwijderBlok(${i})">✕</button>`}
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
function verwijderBlok(i) { if (!confirm('Dit blok verwijderen?')) return; mail.blokken.splice(i, 1); openBlok = -1; tekenBlokken(); markeerWijziging(); }

// ---------- Slepen ----------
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

// ---------- Afbeeldingen ----------
async function uploadBestand(bestand) {
  const fd = new FormData(); fd.append('bestand', bestand);
  const res = await fetch(API + '?action=mail_afbeelding_upload', { method: 'POST', credentials: 'same-origin', body: fd });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(data.error || 'Upload mislukt.');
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

// ---------- Huisstijl ----------
function tekenHuisstijl() {
  const h = mail.huisstijl, dis = vergrendeld ? 'disabled' : '';
  $('tab-huisstijl').innerHTML = KLEUREN.map(([k, n]) => `<div class="mb-veld" style="display:flex; align-items:center; gap:8px;">${kleurHtml(h[k], v => { mail.huisstijl[k] = v; markeerWijziging(); }, false)}<label style="margin:0;">${n}</label></div>`).join('')
    + `<div class="mb-veld"><label>Lettertype</label><select ${dis} onchange="mail.huisstijl.lettertype=this.value; markeerWijziging()">${Object.entries(LETTERTYPEN).map(([v, n]) => `<option value="${v}" ${h.lettertype === v ? 'selected' : ''}>${n}</option>`).join('')}</select><div class="mb-hint">Alleen lettertypen die in elk e-mailprogramma werken.</div></div>`
    + `<div class="mb-veld"><label>Logo bovenaan</label>${afbeeldingVeld(h.logo || '', "mail.huisstijl.logo=this.value; markeerWijziging()", 'uploadLogo(this)')}</div>`
    + `<div class="mb-veld"><label>Breedte logo (px)</label><input type="number" ${dis} min="40" max="400" value="${esc(h.logoBreedte)}" oninput="mail.huisstijl.logoBreedte=Number(this.value); markeerWijziging()"></div>`
    + `<div class="mb-veld"><label>Tekst onderaan (bijv. adres of contact)</label><textarea ${dis} style="min-height:70px;" oninput="mail.huisstijl.voettekst=this.value; markeerWijziging()">${esc(h.voettekst)}</textarea><div class="mb-hint">De afmeldlink voegt Laposta zelf toe.</div></div>`;
}

// ---------- Voorbeeld ----------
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

// ---------- Opslaan / verzenden ----------
function payload() {
  return { naam: mail.naam, onderwerp: mail.onderwerp, voorbeeldtekst: mail.voorbeeldtekst, huisstijl: mail.huisstijl, blokken: mail.blokken, lijsten: mail.lijsten, uitvoerDatum: mail.uitvoerDatum, uitvoerTijd: mail.uitvoerTijd };
}
async function opslaan(stil = false) {
  if (vergrendeld) return true;
  if (!mail.naam.trim()) { toonTab('verzenden'); $('f-naam').focus(); melding('Geef de e-mail eerst een naam (tabblad Verzenden).', 'fout'); return false; }
  const r = mail.id ? await post('mail_update', payload(), '&id=' + encodeURIComponent(mail.id)) : await post('mail_create', payload());
  if (!r.ok) { melding(r.data.error || 'Opslaan mislukt.', 'fout'); return false; }
  mail = Object.assign(mail, r.data.mail); gewijzigd = false;
  history.replaceState(null, '', 'mailbouwer.php?id=' + encodeURIComponent(mail.id));
  if (!stil) melding('Opgeslagen.', 'ok');
  zetStatus(); return true;
}
async function testmail() {
  melding('Testmail wordt verstuurd…', 'info');
  const r = await post('mail_testmail_versturen', payload());
  melding(r.ok ? 'Testmail verstuurd naar ' + r.data.naar + '.' : (r.data.error || 'Versturen mislukt.'), r.ok ? 'ok' : 'fout');
}
async function doorzetten(inplannen) {
  if (inplannen && !mail.uitvoerDatum) { toonTab('verzenden'); melding('Kies eerst een uitvoerdatum en tijd.', 'fout'); return; }
  const tekst = inplannen ? `De e-mail wordt in Laposta ingepland voor ${mail.uitvoerDatum} ${mail.uitvoerTijd || '09:00'} en daarna verstuurd naar de gekozen lijsten. Doorgaan?` : 'De e-mail wordt als concept in Laposta gezet. Doorgaan?';
  if (!confirm(tekst)) return;
  if (!(await opslaan(true))) return;
  melding('Bezig met doorzetten naar Laposta…', 'info');
  const r = await post('mail_doorzetten', { inplannen }, '&id=' + encodeURIComponent(mail.id));
  if (r.data.mail) { mail = Object.assign(mail, r.data.mail); zetStatus(); }
  if (!r.ok) { melding(r.data.error || 'Doorzetten mislukt.', 'fout'); return; }
  const extra = (r.data.meldingen || []).length ? ' Laposta meldt: ' + r.data.meldingen.join('; ') : '';
  melding((inplannen ? 'Ingepland in Laposta.' : 'Concept staat klaar in Laposta.') + extra, extra ? 'info' : 'ok');
}
function zetStatus() {
  const namen = { concept: 'Concept', doorgezet: 'Concept in Laposta', ingepland: 'Ingepland in Laposta', verzonden: 'Verzonden' };
  $('mb-status').textContent = namen[mail.status] || mail.status;
  vergrendeld = ['ingepland', 'verzonden'].includes(mail.status);
  ['mb-opslaan', 'mb-doorzetten', 'mb-inplannen'].forEach(id => { $(id).disabled = vergrendeld; });
  tekenBlokken(); tekenHuisstijl();
  document.querySelectorAll('#tab-verzenden input').forEach(e => { e.disabled = vergrendeld; });
  if (vergrendeld) melding('Deze e-mail staat al in Laposta en kan hier niet meer worden gewijzigd.', 'info');
}

// ---------- Lijsten ----------
let lapostaLijsten = null;
function tekenLijsten() {
  const doel = $('f-lijsten');
  if (!lapostaGekoppeld) { doel.innerHTML = '<span class="mb-hint">Laposta is nog niet gekoppeld. Vraag IT om de koppeling in te stellen.</span>'; return; }
  if (lapostaLijsten === null) { doel.innerHTML = 'Laden…'; return; }
  const bekend = new Set(lapostaLijsten.map(l => l.id));
  const alles = lapostaLijsten.concat(mail.lijsten.filter(id => !bekend.has(id)).map(id => ({ id, naam: id, aantal: 0 })));
  doel.innerHTML = alles.map(l => `<label style="display:block;"><input type="checkbox" ${mail.lijsten.includes(l.id) ? 'checked' : ''} ${vergrendeld ? 'disabled' : ''} onchange="kiesLijst('${esc(l.id)}', this.checked)"> ${esc(l.naam)}${l.aantal ? ` <span class="mb-hint">(${l.aantal} actief)</span>` : ''}</label>`).join('') || '<span class="mb-hint">Geen lijsten gevonden in Laposta.</span>';
}
function kiesLijst(id, aan) { mail.lijsten = mail.lijsten.filter(x => x !== id); if (aan) mail.lijsten.push(id); gewijzigd = true; }
async function haalLijsten() {
  if (!lapostaGekoppeld) { tekenLijsten(); return; }
  const r = await api('mail_lijsten');
  if (!r.ok) { lapostaLijsten = []; $('f-lijsten').innerHTML = `<span class="mb-hint">${esc(r.data.error || 'Lijsten ophalen mislukt.')}</span>`; return; }
  lapostaLijsten = r.data.lijsten; tekenLijsten();
}
function toonAfzender() {
  $('f-afzender').textContent = instellingen.afzenderEmail ? `Afzender: ${instellingen.afzenderNaam} <${instellingen.afzenderEmail}>` : 'Afzender is nog niet ingesteld (IT).';
}

// ---------- Instellingen (IT) ----------
async function openInstellingen() {
  const r = await api('mail_instellingen_get');
  if (!r.ok) { melding(r.data.error || 'Laden mislukt.', 'fout'); return; }
  const i = r.data.instellingen;
  $('i-naam').value = i.afzenderNaam; $('i-email').value = i.afzenderEmail; $('i-antwoord').value = i.antwoordEmail; $('i-sleutel').value = ''; $('i-wissen').checked = false;
  $('i-sleutelstatus').textContent = r.data.sleutelAanwezig ? 'ingesteld' : 'niet ingesteld';
  $('i-melding').innerHTML = ''; $('modal-laposta').style.display = 'flex';
}
async function opslaanInstellingen(lijstenOphalen) {
  const r = await post('mail_instellingen_update', { lapostaSleutel: $('i-sleutel').value, sleutelWissen: $('i-wissen').checked, afzenderNaam: $('i-naam').value, afzenderEmail: $('i-email').value, antwoordEmail: $('i-antwoord').value });
  if (!r.ok) { melding(r.data.error || 'Opslaan mislukt.', 'fout', 'i-melding'); return; }
  lapostaGekoppeld = r.data.sleutelAanwezig;
  instellingen.afzenderNaam = $('i-naam').value; instellingen.afzenderEmail = $('i-email').value; toonAfzender();
  $('i-sleutelstatus').textContent = lapostaGekoppeld ? 'ingesteld' : 'niet ingesteld'; $('i-sleutel').value = '';
  if (lijstenOphalen && lapostaGekoppeld) {
    const l = await api('mail_lijsten');
    if (!l.ok) { melding(l.data.error || 'De sleutel werkt niet.', 'fout', 'i-melding'); return; }
    lapostaLijsten = l.data.lijsten; tekenLijsten();
    melding('Verbinding werkt: ' + l.data.lijsten.length + ' lijst(en) gevonden.', 'ok', 'i-melding');
  } else melding('Opgeslagen.', 'ok', 'i-melding');
  tekenLijsten();
}

// ---------- Start ----------
async function start() {
  maakPalet();
  const id = new URLSearchParams(location.search).get('id');
  if (id) {
    const r = await api('mail_get', {}, '&id=' + encodeURIComponent(id));
    if (!r.ok) { melding(r.data.error || 'Laden mislukt.', 'fout'); return; }
    mail = r.data.mail; instellingen = r.data.instellingen; lapostaGekoppeld = r.data.lapostaGekoppeld;
  } else {
    const r = await api('mail_nieuw_defaults');
    if (!r.ok) { melding(r.data.error || 'Laden mislukt.', 'fout'); return; }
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
