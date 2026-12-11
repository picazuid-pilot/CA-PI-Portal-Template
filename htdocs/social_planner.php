<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
module_bewaak_pagina('campagnes'); // Guard: when the part is switched off (IT Settings), this page does not open.
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if (!heeft_rol(['admin', 'chair', 'social_media_coordinator'])) {
    http_response_code(403);
    echo 'Only the PI Social Media Coordinator, the chair and IT may plan social posts.';
    exit;
}
$magInstellen = heeft_vaste_it();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Social planner — <?= htmlspecialchars(DISTRICT_NAME) ?></title>
<link rel="stylesheet" href="style.css.php" />
<style>
  .sp-wrap { display:grid; grid-template-columns: 260px minmax(360px, 1.2fr) minmax(320px, 1fr); gap:14px; align-items:start; }
  @media (max-width: 1200px) { .sp-wrap { grid-template-columns: 1fr; } }
  .sp-paneel { background:#fff; border:1px solid var(--light50, #ccd); border-radius:10px; padding:12px; }
  .sp-paneel h3 { margin:0 0 8px; font-size:15px; }
  .sp-veld { margin-bottom:10px; }
  .sp-veld > label { display:block; font-size:12px; color:var(--grey); margin-bottom:2px; }
  .sp-veld input[type=text], .sp-veld input[type=url], .sp-veld input[type=password], .sp-veld input[type=date], .sp-veld input[type=time], .sp-veld select, .sp-veld textarea { width:100%; box-sizing:border-box; }
  .sp-veld textarea { min-height:140px; font-family:inherit; }
  .sp-hint { font-size:11px; color:var(--grey); margin-top:2px; }
  .sp-melding { padding:8px 10px; border-radius:6px; margin:8px 0; font-size:13px; }
  .sp-melding.fout { background:#fdecea; color:#8a1f11; }
  .sp-melding.ok { background:#e6f4ea; color:#14532d; }
  .sp-melding.info { background:#fff6e0; color:#6b4b00; }
  .sp-melding ul { margin:4px 0 0 18px; padding:0; }
  .sp-badge { display:inline-block; padding:2px 8px; border-radius:10px; background:#eef2f0; font-size:12px; }
  .sp-badge.groen { background:#e6f4ea; color:#14532d; }
  .sp-badge.oranje { background:#fff6e0; color:#6b4b00; }
  .sp-badge.rood { background:#fdecea; color:#8a1f11; }
  .sp-lijstitem { border:1px solid #d5dbd9; border-radius:8px; padding:8px 10px; margin-bottom:6px; cursor:pointer; background:#fafcfb; }
  .sp-lijstitem:hover { border-color:var(--primary); }
  .sp-lijstitem.actief { outline:2px solid var(--primary); }
  .sp-lijstitem .naam { font-weight:600; font-size:13px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .sp-lijstitem .meta { font-size:11px; color:var(--grey); margin-top:2px; }
  .sp-accgrid { display:grid; grid-template-columns:repeat(auto-fill, minmax(215px, 1fr)); gap:2px 10px; }
  .sp-acc { display:flex; gap:8px; align-items:center; justify-content:flex-start; padding:5px 6px; border-radius:6px; font-size:13px; cursor:pointer; margin:0; }
  .sp-acc:hover { background:#f3f6f5; }
  .sp-acc input[type=checkbox], .sp-veld input[type=checkbox] { width:auto; flex:none; margin:0 4px 0 0; }
  .sp-net { font-weight:600; }
  .sp-media { display:flex; gap:10px; align-items:center; border:1px solid #d5dbd9; border-radius:8px; padding:6px; margin-bottom:6px; background:#fafcfb; }
  .sp-media .info { flex:1; min-width:0; font-size:13px; }
  .sp-media .info strong { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .sp-thumb { width:96px; height:64px; flex:none; background:#e9edeb; border-radius:6px; overflow:hidden; display:flex; align-items:center; justify-content:center; }
  .sp-thumb img, .sp-thumb video { max-width:100%; max-height:100%; display:block; }
  .sp-kaart { border:1px solid #d5dbd9; border-radius:8px; padding:8px 10px; margin-bottom:8px; background:#fff; }
  .sp-kaart .kop { display:flex; justify-content:space-between; gap:8px; align-items:baseline; font-size:13px; }
  .sp-kaart .tekst { white-space:pre-wrap; word-break:break-word; font-size:13px; margin:6px 0; max-height:150px; overflow:auto; }
  .sp-teller { font-size:12px; color:var(--grey); }
  .sp-teller.over { color:#b3261e; font-weight:700; }
  .sp-modal { position:fixed; inset:0; background:rgba(0,0,0,.45); display:none; align-items:center; justify-content:center; z-index:50; }
  .sp-modal .doos { background:#fff; border-radius:10px; padding:18px; width:min(520px, 94vw); max-height:90vh; overflow:auto; }
  .sp-balk { height:6px; background:#e3e8e6; border-radius:3px; overflow:hidden; margin-top:4px; }
  .sp-balk > div { height:100%; background:var(--primary); width:0; }
  .sp-resultaat { font-size:13px; padding:3px 0; }
  .sp-resultaat.fout { color:#8a1f11; }
  .sp-cijfers { width:100%; font-size:13px; margin:4px 0; border-collapse:collapse; }
  .sp-cijfers td { padding:1px 4px; border-bottom:1px solid #eee; }
</style>
</head>
<body>
<?php include __DIR__ . '/partials/topbar.php'; ?>

<div class="container" style="max-width:1560px;">
  <div class="toolbar" style="flex-wrap:wrap; gap:8px;">
    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
      <a href="locations.php?tab=campagnes" class="secondary" style="padding:8px 12px; border-radius:6px; text-decoration:none;">← Campaigns</a>
      <strong style="font-size:18px;">📣 Social planner</strong>
      <span id="sp-provider" class="sp-badge"></span>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <?php if ($magInstellen): ?><button class="secondary" onclick="openInstellingen()">⚙ Connection</button><?php endif; ?>
      <button class="secondary" onclick="nieuw()">New post</button>
      <button class="primary" id="sp-opslaan" onclick="opslaan()">Save</button>
    </div>
  </div>
  <div id="sp-melding"></div>

  <div class="sp-wrap">
    <!-- Left: all posts -->
    <div class="sp-paneel">
      <h3>Posts</h3>
      <div id="sp-lijst"></div>
    </div>

    <!-- Middle: edit the post -->
    <div class="sp-paneel">
      <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:8px;">
        <h3 id="sp-titel" style="margin:0;">New post</h3>
        <span id="sp-status" class="sp-badge">Draft</span>
      </div>
      <div class="sp-veld"><label for="f-naam">Name (for us only)</label><input type="text" id="f-naam" maxlength="120" oninput="bericht.naam=this.value; markeerWijziging()"></div>
      <div class="sp-veld"><label for="f-tekst">Text of the post <span id="f-teller" class="sp-teller"></span></label><textarea id="f-tekst" oninput="bericht.tekst=this.value; markeerWijziging()"></textarea>
        <div class="sp-hint">Applies to all chosen networks, unless you enter a separate text for a network below.</div></div>
      <div class="sp-veld"><label for="f-titel">Title (only needed for YouTube)</label><input type="text" id="f-titel" maxlength="100" oninput="bericht.titel=this.value; markeerWijziging()"><div class="sp-hint">YouTube always needs a title; most other networks do not use it.</div></div>

      <div class="sp-veld"><label>Photos and video</label>
        <div id="sp-media"></div>
        <input type="file" id="f-bestand" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/quicktime,video/webm" multiple style="display:none" onchange="kiesBestanden(this)">
        <button class="secondary" id="btn-media" onclick="$('f-bestand').click()">＋ Add photo or video</button>
        <div id="sp-voortgang"></div>
        <div class="sp-hint" id="f-media-hint"></div>
      </div>

      <div class="sp-veld"><label>Where to post? <button class="secondary" id="btn-accounts" onclick="vernieuwAccounts()" style="padding:0 8px; margin-left:6px;" title="Fetch accounts again">↻</button></label>
        <div id="sp-accounts"></div>
        <details id="sp-pernet" style="margin-top:6px;"><summary style="cursor:pointer; font-size:13px;">Separate text per network (optional)</summary>
          <div class="sp-hint">Useful when a network needs a shorter text or different hashtags, for example X.</div>
          <div id="sp-pernet-lijst"></div>
        </details>
      </div>

      <div class="sp-veld" style="display:flex; gap:8px;">
        <div style="flex:1;"><label for="f-datum">Date</label><input type="date" id="f-datum" onchange="bericht.uitvoerDatum=this.value; markeerWijziging()"></div>
        <div style="flex:1;"><label for="f-tijd">Time</label><input type="time" id="f-tijd" onchange="bericht.uitvoerTijd=this.value; markeerWijziging()"></div>
      </div>
      <p class="sp-hint" id="f-wanneer-hint"></p>
    </div>

    <!-- Right: check, preview and posting -->
    <div class="sp-paneel">
      <h3>Check and post</h3>
      <div id="sp-controle"></div>
      <div id="sp-kaarten"></div>
      <div id="sp-resultaten"></div>
      <div id="sp-cijfers"></div>
      <div id="sp-acties" style="display:flex; flex-direction:column; gap:6px; margin-top:10px;"></div>
      <p class="sp-hint" id="sp-actiehint"></p>
      <details id="sp-kanalen" style="display:none; margin-top:12px;"><summary style="cursor:pointer; font-size:13px;">Numbers of your channels (last 30 days)</summary>
        <p class="sp-hint">Fetches the numbers of all connected channels from BrightBean. The key needs “Read analytics” for this.</p>
        <button class="secondary" id="btn-kanalen" onclick="haalKanaalCijfers()">Fetch numbers</button>
        <div id="sp-kanalen-uit"></div>
      </details>
    </div>
  </div>
</div>

<?php if ($magInstellen): ?>
<div class="sp-modal" id="modal-koppeling" onclick="if(event.target===this) this.style.display='none'">
  <div class="doos">
    <h2 style="margin-top:0;">Social connection</h2>
    <div class="sp-veld"><label for="i-provider">Connection</label><select id="i-provider" onchange="wisselProvider()"></select></div>
    <p class="sp-hint" id="i-hint"></p>
    <div class="sp-veld" id="i-urlveld"><label for="i-url" id="i-urllabel"></label><input type="url" id="i-url" placeholder="https://" autocomplete="off"></div>
    <div class="sp-veld" id="i-sleutelveld"><label for="i-sleutel"><span id="i-sleutellabel"></span> <span id="i-sleutelstatus" class="sp-badge"></span></label><input type="password" id="i-sleutel" autocomplete="off" placeholder="Leave empty to keep the current one"></div>
    <div class="sp-veld" id="i-wissenveld"><label><input type="checkbox" id="i-wissen"> Delete API key</label></div>
    <div class="sp-veld" id="i-dialectveld"><label for="i-dialect">Call style (only change if you get errors)</label>
      <select id="i-dialect"><option value="auto">Automatic (from the key and the address)</option><option value="studio">BrightBean Studio (self-hosted, older API)</option><option value="platform">BrightBean (hosted platform, key bb_live_…)</option></select>
      <div class="sp-hint">Automatic recognises the hosted platform from a key starting with bb_live_ or from the address api-platform.brightbean.xyz.</div></div>
    <div id="i-melding"></div>
    <div style="display:flex; gap:8px; justify-content:flex-end; flex-wrap:wrap;">
      <button class="secondary" onclick="document.getElementById('modal-koppeling').style.display='none'">Close</button>
      <button class="secondary" onclick="opslaanInstellingen(true)">Save and test</button>
      <button class="primary" onclick="opslaanInstellingen(false)">Save</button>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
const API = 'api_social_planner.php';
const $ = id => document.getElementById(id);
function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
function fmt(s, ...a) { let i = 0; return String(s).replace(/%[sd]/g, () => String(a[i++] ?? '')); }
function tekens(t) { return Array.from(t || '').length; }
function obj(x) { return (x && typeof x === 'object' && !Array.isArray(x)) ? x : {}; }
async function api(actie, opties = {}, query = '') {
  const res = await fetch(API + '?action=' + actie + query, Object.assign({ credentials: 'same-origin', cache: 'no-store' }, opties));
  let data = {}; try { data = await res.json(); } catch (e) {}
  return { ok: res.ok, status: res.status, data };
}
const verstuur = (actie, body, query = '') => api(actie, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) }, query);
function melding(tekst, soort = 'info', doel = 'sp-melding', lijst = null) {
  $(doel).innerHTML = tekst ? `<div class="sp-melding ${soort}">${esc(tekst)}${lijst && lijst.length ? '<ul>' + lijst.map(x => `<li>${esc(x)}</li>`).join('') + '</ul>' : ''}</div>` : '';
}

const STATUSKLEUR = { concept: '', ingepland: 'oranje', doorgezet: 'groen', geplaatst: 'groen', ingetrokken: 'rood' };
function nieuwBericht() { return { id: null, naam: '', tekst: '', perNetwerk: {}, titel: '', accounts: [], accountInfo: {}, media: [], uitvoerDatum: '', uitvoerTijd: '09:00', status: 'concept', statusTekst: 'Draft', externProvider: '', resultaten: {} }; }
let bericht = nieuwBericht(), instelling = { netwerken: {}, maxUpload: 0, maxMedia: 10 }, accounts = [], accountsFout = '', lijst = [];
let vergrendeld = false, mislukt = false, gewijzigd = false, bezig = false, provData = null;

function markeerWijziging() { gewijzigd = true; tekenTeller(); tekenControle(); tekenActies(); }
window.addEventListener('beforeunload', e => { if (gewijzigd && !vergrendeld) { e.preventDefault(); e.returnValue = ''; } });
function netNaam(k) { return (instelling.netwerken[k] || {}).naam || k; }
function grootte(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }

// ---------- Server state ----------
function neemInstellingenOver(i) { if (i) instelling = Object.assign(instelling, i); }
function neemOver(p, volledig) {
  p.perNetwerk = obj(p.perNetwerk); p.accountInfo = obj(p.accountInfo); p.resultaten = obj(p.resultaten);
  vergrendeld = !!p.vergrendeld; mislukt = !!p.mislukt;
  if (volledig) { bericht = Object.assign(nieuwBericht(), p); return; }
  ['id', 'status', 'statusTekst', 'externProvider', 'externNaam', 'resultaten'].forEach(k => { bericht[k] = p[k]; });
}
async function laadLijst() {
  const r = await api('social_list');
  if (!r.ok) { melding(r.data.error || 'Loading failed.', 'fout'); return false; }
  lijst = r.data.posts; neemInstellingenOver(r.data.instellingen); zetProviderBadge(); tekenLijst(); return true;
}
async function haalAccounts() {
  accounts = []; accountsFout = '';
  if (instelling.extern && !instelling.gekoppeld) { accountsFout = fmt('%s is not connected yet. Ask IT to set the API key via “⚙ Connection”.', instelling.providerNaam); return; }
  const r = await api('social_accounts');
  if (!r.ok) { accountsFout = r.data.error || 'Fetching accounts failed.'; return; }
  accounts = r.data.accounts;
}
async function vernieuwAccounts() { $('btn-accounts').disabled = true; await haalAccounts(); $('btn-accounts').disabled = false; tekenAccounts(); tekenPerNetwerk(); tekenControle(); }
function zetProviderBadge() {
  const b = $('sp-provider');
  b.textContent = instelling.extern ? fmt('Connection: %s', instelling.providerNaam) : 'Manual (no connection)';
  b.className = 'sp-badge ' + (instelling.extern ? (instelling.gekoppeld ? 'groen' : 'oranje') : '');
}

// ---------- List ----------
function tekenLijst() {
  const el = $('sp-lijst');
  if (!lijst.length) { el.innerHTML = `<p class="sp-hint">No posts yet. Click “New post”.</p>`; return; }
  el.innerHTML = lijst.map(p => `<div class="sp-lijstitem ${p.id === bericht.id ? 'actief' : ''}" data-id="${esc(p.id)}">
    <div class="naam">${esc(p.naam)}</div>
    <div><span class="sp-badge ${STATUSKLEUR[p.status] || ''}">${esc(p.statusTekst)}</span></div>
    <div class="meta">${p.uitvoerDatum ? esc(p.uitvoerDatum + (p.uitvoerTijd ? ' ' + p.uitvoerTijd : '')) + ' · ' : ''}${esc((p.netwerken || []).join(', ') || 'no networks')}${p.aantalMedia ? ' · ' + p.aantalMedia + ' attachment(s)' : ''}</div>
  </div>`).join('');
}
$('sp-lijst').addEventListener('click', e => { const it = e.target.closest('[data-id]'); if (it) laad(it.dataset.id); });

async function laad(id) {
  if (gewijzigd && !vergrendeld && !confirm('Unsaved changes will be lost. Continue?')) return;
  const r = await api('social_get', {}, '&id=' + encodeURIComponent(id));
  if (!r.ok) { melding(r.data.error || 'Loading failed.', 'fout'); return; }
  neemInstellingenOver(r.data.instellingen);
  neemOver(r.data.post, true); gewijzigd = false; melding('');
  history.replaceState(null, '', '?id=' + encodeURIComponent(id));
  tekenAlles();
  if (stijlPlatform() && bericht.externProvider === 'brightbean' && ['doorgezet', 'ingepland'].includes(bericht.status)) statusVerversen(true);
}
function nieuw(stil) {
  if (!stil && gewijzigd && !vergrendeld && !confirm('Unsaved changes will be lost. Continue?')) return;
  bericht = nieuwBericht(); vergrendeld = false; mislukt = false; gewijzigd = false; melding('');
  history.replaceState(null, '', location.pathname);
  tekenAlles();
}

// ---------- Draw ----------
function tekenAlles() {
  $('sp-cijfers').innerHTML = '';
  tekenLijst(); zetVeldwaarden(); tekenMedia(); tekenAccounts(); tekenPerNetwerk(); tekenControle(); tekenResultaten(); tekenActies(); zetVergrendeling(); zetKop();
}
function zetKop() {
  $('sp-titel').textContent = bericht.id ? bericht.naam || 'Edit post' : 'New post';
  const s = $('sp-status'); s.textContent = bericht.statusTekst || 'Draft'; s.className = 'sp-badge ' + (STATUSKLEUR[bericht.status] || '');
  $('f-wanneer-hint').textContent = fmt('Posts with a date appear in the shared calendar automatically. Times are %s.', instelling.tijdzone || '');
  $('f-media-hint').textContent = fmt('At most %d files, each up to %d MB (the limit of this server). Photo: JPG, PNG, GIF, WebP. Video: MP4, MOV, WebM.', instelling.maxMedia, Math.floor((instelling.maxUpload || 0) / 1048576));
}
function zetVeldwaarden() {
  $('f-naam').value = bericht.naam || ''; $('f-tekst').value = bericht.tekst || ''; $('f-titel').value = bericht.titel || '';
  $('f-datum').value = bericht.uitvoerDatum || ''; $('f-tijd').value = bericht.uitvoerTijd || '';
  tekenTeller();
}
function zetVergrendeling() {
  ['f-naam', 'f-tekst', 'f-titel', 'f-datum', 'f-tijd', 'btn-media'].forEach(id => { $(id).disabled = vergrendeld; });
  $('sp-opslaan').style.display = vergrendeld ? 'none' : '';
}
function tekenTeller() { $('f-teller').textContent = tekens(bericht.tekst) + ' characters'; }

function tekenMedia() {
  const dis = vergrendeld ? 'disabled' : '';
  $('sp-media').innerHTML = bericht.media.map((m, i) => {
    const src = API + '?action=social_media_download&id=' + encodeURIComponent(m.id);
    return `<div class="sp-media">
      <div class="sp-thumb">${m.type === 'video' ? `<video src="${src}" preload="metadata" muted controls></video>` : `<img src="${src}" alt="">`}</div>
      <div class="info"><strong title="${esc(m.naam)}">${esc(m.naam)}</strong><span class="sp-hint">${m.type === 'video' ? 'Video' : 'Image'} · ${grootte(m.grootte)}</span></div>
      <div style="display:flex; flex-direction:column; gap:2px;">
        <button class="secondary" ${dis} data-i="${i}" data-act="op" style="padding:0 8px;" title="Up" ${i === 0 ? 'disabled' : ''}>↑</button>
        <button class="secondary" ${dis} data-i="${i}" data-act="neer" style="padding:0 8px;" title="Down" ${i === bericht.media.length - 1 ? 'disabled' : ''}>↓</button>
        <button class="secondary" ${dis} data-i="${i}" data-act="weg" style="padding:0 8px;" title="Remove">✕</button>
      </div></div>`;
  }).join('');
}
$('sp-media').addEventListener('click', e => {
  const b = e.target.closest('button[data-act]'); if (!b || vergrendeld) return;
  const i = Number(b.dataset.i), m = bericht.media;
  if (b.dataset.act === 'weg') m.splice(i, 1);
  else { const j = i + (b.dataset.act === 'op' ? -1 : 1); if (j < 0 || j >= m.length) return; [m[i], m[j]] = [m[j], m[i]]; }
  tekenMedia(); markeerWijziging();
});
function uploadMedia(bestand, voortgang) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', API + '?action=social_media_upload'); xhr.withCredentials = true;
    xhr.upload.onprogress = e => { if (e.lengthComputable) voortgang(Math.round(100 * e.loaded / e.total)); };
    xhr.onload = () => { let d = {}; try { d = JSON.parse(xhr.responseText); } catch (e) {} if (xhr.status >= 200 && xhr.status < 300 && d.media) resolve(d.media); else reject(new Error(d.error || 'Upload failed. The file may be larger than this server allows.')); };
    xhr.onerror = () => reject(new Error('Upload failed (network error).'));
    const fd = new FormData(); fd.append('bestand', bestand); xhr.send(fd);
  });
}
async function kiesBestanden(inp) {
  const bestanden = Array.from(inp.files); inp.value = '';
  for (const f of bestanden) {
    if (bericht.media.length >= instelling.maxMedia) { melding(fmt('At most %d files per post.', instelling.maxMedia), 'fout'); break; }
    if (f.size > instelling.maxUpload) { melding(fmt('This file is too large; this server allows at most %d MB per file.', Math.floor(instelling.maxUpload / 1048576)), 'fout'); continue; }
    $('sp-voortgang').innerHTML = `<div class="sp-hint">${esc(f.name)}</div><div class="sp-balk"><div id="sp-balk-in"></div></div>`;
    try {
      const m = await uploadMedia(f, p => { const b = $('sp-balk-in'); if (b) b.style.width = p + '%'; });
      bericht.media.push(m); tekenMedia(); markeerWijziging(); melding('');
    } catch (e) { melding(e.message, 'fout'); }
  }
  $('sp-voortgang').innerHTML = '';
}

function accountsLijst() {
  const uit = accounts.map(a => Object.assign({}, a));
  bericht.accounts.forEach(id => { if (!uit.some(a => a.id === id)) { const i = bericht.accountInfo[id] || {}; uit.push({ id, netwerk: i.netwerk || 'overig', naam: i.naam || id, weg: true }); } });
  return uit;
}
function tekenAccounts() {
  const el = $('sp-accounts'), alle = accountsLijst(), dis = vergrendeld ? 'disabled' : '';
  let kop = '';
  if (accountsFout) kop = `<div class="sp-melding info">${esc(accountsFout)}</div>`;
  else if (!alle.length) kop = `<p class="sp-hint">No accounts available.</p>`;
  else if (!instelling.extern) kop = `<p class="sp-hint">Tick the networks you will post this to.</p>`;
  el.innerHTML = kop + '<div class="sp-accgrid">' + alle.map(a => `<label class="sp-acc"><input type="checkbox" data-acc="${esc(a.id)}" ${bericht.accounts.includes(a.id) ? 'checked' : ''} ${dis}> <span><span class="sp-net">${esc(netNaam(a.netwerk))}</span>${instelling.extern ? ' <span class="sp-hint" style="display:inline;">' + esc(a.naam) + '</span>' : ''}</span>${a.weg ? ` <span class="sp-badge oranje">no longer available</span>` : ''}</label>`).join('') + '</div>';
}
$('sp-accounts').addEventListener('change', e => {
  const c = e.target.closest('input[data-acc]'); if (!c || vergrendeld) return;
  const id = c.dataset.acc, a = accountsLijst().find(x => x.id === id);
  if (c.checked) { if (!bericht.accounts.includes(id) && a) { bericht.accounts.push(id); bericht.accountInfo[id] = { netwerk: a.netwerk, naam: a.naam }; } }
  else { bericht.accounts = bericht.accounts.filter(x => x !== id); delete bericht.accountInfo[id]; }
  tekenPerNetwerk(); markeerWijziging();
});
function gekozenNetwerken() { const n = []; bericht.accounts.forEach(id => { const k = (bericht.accountInfo[id] || {}).netwerk || 'overig'; if (!n.includes(k)) n.push(k); }); return n; }
function tekenPerNetwerk() {
  const nets = gekozenNetwerken(), dis = vergrendeld ? 'disabled' : '';
  $('sp-pernet').style.display = nets.length ? '' : 'none';
  $('sp-pernet-lijst').innerHTML = nets.map(k => `<div class="sp-veld" style="margin-top:8px;"><label>${esc(netNaam(k))} <span class="sp-teller" data-teller="${esc(k)}"></span></label><textarea data-net="${esc(k)}" ${dis} style="min-height:70px;" placeholder="Leave empty = the main text">${esc(bericht.perNetwerk[k] || '')}</textarea></div>`).join('');
  nets.forEach(tekenNetTeller);
}
function tekenNetTeller(k) {
  const el = document.querySelector(`[data-teller="${k}"]`); if (!el) return;
  const max = (instelling.netwerken[k] || {}).max || 0, n = tekens(tekstVoor(k));
  el.textContent = n + (max ? ' / ' + max : ''); el.classList.toggle('over', !!max && n > max);
}
$('sp-pernet-lijst').addEventListener('input', e => {
  const t = e.target.closest('textarea[data-net]'); if (!t || vergrendeld) return;
  if (t.value.trim() === '') delete bericht.perNetwerk[t.dataset.net]; else bericht.perNetwerk[t.dataset.net] = t.value;
  tekenNetTeller(t.dataset.net); markeerWijziging();
});
function tekstVoor(net) { const t = bericht.perNetwerk[net]; return t && t.trim() !== '' ? t : (bericht.tekst || ''); }

// ---------- Check ----------
function clientControle() {
  const p = [], media = bericht.media, video = media.filter(m => m.type === 'video').length, afb = media.length - video;
  if (!(bericht.tekst || '').trim() && !media.length && !Object.keys(bericht.perNetwerk).length) p.push('The post has no text or media yet.');
  bericht.accounts.forEach(id => {
    const a = bericht.accountInfo[id] || {}, k = a.netwerk || 'overig', def = instelling.netwerken[k] || instelling.netwerken.overig || { naam: k, max: 5000, media: 'optioneel' };
    const n = tekens(tekstVoor(k)), label = def.naam + ' (' + (a.naam || id) + ')';
    if (n > def.max) p.push(fmt('%s: the text is %d characters; maximum %d.', label, n, def.max));
    if (def.media === 'verplicht' && !media.length) p.push(fmt('%s: this network needs at least one photo or video.', label));
    if (k === 'tiktok') { if (video !== 1 || afb > 0) p.push(fmt('%s: TikTok needs exactly one video and no photos.', label)); }
    else if (def.media === 'video' && video < 1) p.push(fmt('%s: this network needs a video.', label));
    if (def.media === 'afbeelding' && afb < 1) p.push(fmt('%s: this network needs at least one image.', label));
    if (k === 'youtube' && tekens(bericht.titel) < 2) p.push(fmt('%s: enter a title (at least 2 characters).', label));
  });
  return Array.from(new Set(p));
}
function tekenControle() {
  const p = clientControle(), cards = [];
  if (!bericht.accounts.length) $('sp-controle').innerHTML = `<div class="sp-melding info">First choose where the post should go.</div>`;
  else if (p.length) $('sp-controle').innerHTML = `<div class="sp-melding fout"><strong>This still needs fixing:</strong><ul>${p.map(x => `<li>${esc(x)}</li>`).join('')}</ul></div>`;
  else $('sp-controle').innerHTML = `<div class="sp-melding ok">✓ The post meets the requirements of the chosen networks.</div>`;
  bericht.accounts.forEach(id => {
    const a = bericht.accountInfo[id] || {}, k = a.netwerk || 'overig', max = (instelling.netwerken[k] || {}).max || 0, t = tekstVoor(k), n = tekens(t);
    cards.push(`<div class="sp-kaart"><div class="kop"><strong>${esc(netNaam(k))}${instelling.extern ? ' · ' + esc(a.naam || id) : ''}</strong><span class="sp-teller ${max && n > max ? 'over' : ''}">${n}${max ? ' / ' + max : ''}</span></div>
      <div class="tekst">${t.trim() ? esc(t) : '<span class="sp-hint">(no text)</span>'}</div>
      <button class="secondary" style="padding:2px 8px;" data-kopieer="${esc(id)}">⧉ Copy text</button></div>`);
  });
  $('sp-kaarten').innerHTML = cards.join('');
}
async function kopieer(tekst) {
  try { await navigator.clipboard.writeText(tekst); melding('Text copied.', 'ok'); }
  catch (e) {
    const t = document.createElement('textarea'); t.value = tekst; t.style.position = 'fixed'; t.style.opacity = '0'; document.body.appendChild(t); t.select();
    let ok = false; try { ok = document.execCommand('copy'); } catch (e2) {} t.remove();
    melding(ok ? 'Text copied.' : 'Copying did not work.', ok ? 'ok' : 'fout');
  }
}
$('sp-kaarten').addEventListener('click', e => {
  const b = e.target.closest('button[data-kopieer]'); if (!b) return;
  const a = bericht.accountInfo[b.dataset.kopieer] || {}; kopieer(tekstVoor(a.netwerk || 'overig'));
});
const TOESTAND = { concept: 'draft in BrightBean', wacht: 'waiting for approval in BrightBean', goedgekeurd: 'approved', wijzigingen: 'changes requested', afgewezen: 'rejected in BrightBean', ingepland: 'scheduled', bezig: 'being published now', gepubliceerd: 'published', deels: 'only partly published', mislukt: 'publishing failed', gepauzeerd: 'on hold', weg: 'no longer found in BrightBean', onbekend: 'status unknown' };
const SLECHT = ['afgewezen', 'wijzigingen', 'mislukt', 'weg', 'deels'];
function datumTekst(v) { const d = new Date(v); return isNaN(d) ? String(v) : d.toLocaleString(); }
function tekenResultaten() {
  const r = bericht.resultaten || {}, ids = Object.keys(r);
  $('sp-resultaten').innerHTML = !ids.length ? '' : `<h3 style="margin-top:12px;">Result per account</h3>` + ids.map(id => {
    const x = r[id], naam = netNaam(x.netwerk) + ' · ' + (x.naam || id);
    if (!x.ok) return `<div class="sp-resultaat fout">✗ ${esc(naam)} — ${esc(x.fout || 'failed')}</div>`;
    if (x.ingetrokken) return `<div class="sp-resultaat">✓ ${esc(naam)} — withdrawn</div>`;
    const slecht = SLECHT.includes(x.toestand);
    const link = /^https?:\/\//i.test(x.url || '') ? ` · <a href="${esc(x.url)}" target="_blank" rel="noopener noreferrer">view online</a>` : '';
    const live = x.liveFout ? `<div class="sp-hint">${esc(x.liveFout)}</div>` : '';
    const ctrl = x.gecontroleerd ? `<div class="sp-hint">${esc(fmt('checked %s', datumTekst(x.gecontroleerd)))}</div>` : '';
    return `<div class="sp-resultaat ${slecht ? 'fout' : ''}">${slecht ? '✗' : '✓'} ${esc(naam)} — ${esc(x.toestand ? (TOESTAND[x.toestand] || x.toestand) : 'received by the connection')}${link}${live}${ctrl}</div>`;
  }).join('');
}

// ---------- Read status and numbers back from BrightBean (hosted platform only) ----------
const AN_NAMEN = {views:'Views',likes:'Likes',comments:'Comments',shares:'Shares',impressions:'Impressions',reach:'Reach',clicks:'Clicks',saves:'Saves',followers:'Followers',subscribers:'Subscribers',engagement:'Engagement'};
function stijlPlatform() { return instelling.provider === 'brightbean' && instelling.stijl === 'platform' && !!instelling.gekoppeld; }
async function statusVerversen(stil) {
  if (!bericht.id || bezig) return;
  bezig = true; tekenActies(); if (!stil) melding('Fetching status…', 'info');
  const r = await verstuur('social_extern_bijwerken', {}, '&id=' + encodeURIComponent(bericht.id));
  bezig = false;
  if (!r.ok) { if (!stil) melding(r.data.error || 'Fetching the status failed.', 'fout'); tekenActies(); return; }
  neemOver(r.data.post, false); if (!stil) melding('Status updated.', 'ok');
  zetKop(); tekenResultaten(); zetVergrendeling(); tekenActies(); laadLijst();
}
function cijferNaam(k) {
  if (AN_NAMEN[k]) return AN_NAMEN[k];
  const t = k.replace(/[._\-]+/g, ' ').replace(/([a-z])([A-Z])/g, '$1 $2').toLowerCase();
  return t.charAt(0).toUpperCase() + t.slice(1);
}
function cijfersHtml(rijen) {
  return rijen.map(x => {
    const c = obj(x.cijfers), ks = Object.keys(c);
    const tabel = ks.length ? '<table class="sp-cijfers">' + ks.map(k => `<tr><td>${esc(cijferNaam(k))}</td><td style="text-align:right;">${esc(Number(c[k]).toLocaleString())}</td></tr>`).join('') + '</table>' : `<div class="sp-hint">No numbers available yet; they only appear after the post has been online for a while.</div>`;
    const stand = x.vastgelegd ? `<div class="sp-hint">${esc(fmt('as of %s', datumTekst(x.vastgelegd)))}</div>` : '';
    return `<div class="sp-resultaat"><strong>${esc(netNaam(x.netwerk))} · ${esc(x.naam)}</strong>${tabel}${stand}</div>`;
  }).join('');
}
async function haalCijfers() {
  if (!bericht.id || bezig) return;
  $('sp-cijfers').innerHTML = `<p class="sp-hint">Fetching numbers…</p>`;
  const r = await api('social_analytics', {}, '&id=' + encodeURIComponent(bericht.id));
  if (!r.ok) { $('sp-cijfers').innerHTML = `<div class="sp-melding fout">${esc(r.data.error || 'Fetching the numbers failed.')}</div>`; return; }
  const fouten = (r.data.fouten || []).length ? `<div class="sp-hint">${esc(r.data.fouten.join(' '))}</div>` : '';
  $('sp-cijfers').innerHTML = `<h3 style="margin-top:12px;">Numbers per account</h3>` + cijfersHtml(r.data.cijfers || []) + fouten;
}
async function haalKanaalCijfers() {
  $('btn-kanalen').disabled = true; $('sp-kanalen-uit').innerHTML = `<p class="sp-hint">Fetching numbers…</p>`;
  const r = await api('social_analytics_kanalen');
  $('btn-kanalen').disabled = false;
  if (!r.ok) { $('sp-kanalen-uit').innerHTML = `<div class="sp-melding fout">${esc(r.data.error || 'Fetching the numbers failed.')}</div>`; return; }
  const fouten = (r.data.fouten || []).length ? `<div class="sp-hint">${esc(r.data.fouten.join(' '))}</div>` : '';
  $('sp-kanalen-uit').innerHTML = cijfersHtml(r.data.kanalen || []) + fouten;
}

// ---------- Actions ----------
function tekenActies() {
  const st = bericht.status, extern = !!instelling.extern, dis = bezig ? 'disabled' : '', k = [];
  const kn = (tekst, fn, soort) => `<button class="${soort || 'secondary'}" ${dis} onclick="${fn}">${esc(tekst)}</button>`;
  let hint = '';
  if (bericht.externProvider) {
    // Post already sits in an external tool
    const naam = bericht.externNaam || bericht.externProvider;
    if (stijlPlatform() && bericht.externProvider === 'brightbean') k.push(kn('Fetch status from BrightBean', 'statusVerversen(false)'), kn('Fetch numbers', 'haalCijfers()'));
    if (mislukt && ['doorgezet', 'ingepland'].includes(st)) { k.push(kn('Try again (failed accounts)', "doorzetten(bericht.status === 'ingepland')", 'primary')); hint = 'It did not work for some accounts. See the message per account above and try again; accounts that already succeeded will not be posted again.'; }
    if (['doorgezet', 'ingepland'].includes(st)) { k.push(kn(fmt('Withdraw from %s', naam), 'annuleren()')); if (!hint) hint = fmt('This post is in %s and can no longer be changed here. You can still withdraw it.', naam); }
  } else if (!extern) {
    // No connection: the planner only keeps track of what has to happen when
    if (st === 'concept') { k.push(kn('Put in the calendar', 'doorzetten(true)', 'primary')); hint = 'The post goes in the calendar. You post to the networks yourself: copy the text per network above.'; }
    else if (st === 'ingepland') { k.push(kn('Mark as posted', "statusWissel('geplaatst')", 'primary'), kn('Back to draft', "statusWissel('concept')")); hint = 'Did you post it? Then mark it as posted.'; }
    else if (st === 'geplaatst') k.push(kn('Back to scheduled', "statusWissel('ingepland')"));
  } else if (['concept', 'ingepland'].includes(st)) {
    // With a connection: push as a draft or schedule
    const naam = instelling.providerNaam;
    if (!instelling.gekoppeld) hint = fmt('%s is not connected yet. Ask IT to set the API key via “⚙ Connection”.', naam);
    else { k.push(kn(fmt('Push to %s as a draft', naam), 'doorzetten(false)'), kn(fmt('Schedule in %s on the date', naam), 'doorzetten(true)', 'primary')); hint = fmt('As a draft, %s keeps the post without publishing it. When scheduled, %s publishes it on the date and time (or first puts it in the Review list if the key may not publish directly). After that you can no longer change it here.', naam, naam); }
  }
  if (bericht.id && (!vergrendeld || ['geplaatst', 'ingetrokken'].includes(st))) k.push(kn('Delete', 'verwijderen()'));
  $('sp-acties').innerHTML = k.join('');
  $('sp-kanalen').style.display = stijlPlatform() ? '' : 'none';
  $('sp-actiehint').textContent = hint;
}

async function opslaan(stil) {
  if (vergrendeld) return true;
  if (!bericht.naam.trim()) { melding('Give the post a name.', 'fout'); $('f-naam').focus(); return false; }
  const body = { naam: bericht.naam, tekst: bericht.tekst, perNetwerk: bericht.perNetwerk, titel: bericht.titel, accounts: bericht.accounts, accountInfo: bericht.accountInfo, media: bericht.media.map(m => ({ id: m.id })), uitvoerDatum: bericht.uitvoerDatum, uitvoerTijd: bericht.uitvoerTijd };
  const r = bericht.id ? await verstuur('social_update', body, '&id=' + encodeURIComponent(bericht.id)) : await verstuur('social_create', body);
  if (!r.ok) { melding(r.data.error || 'Saving failed.', 'fout'); return false; }
  neemOver(r.data.post, false); gewijzigd = false;
  history.replaceState(null, '', '?id=' + encodeURIComponent(bericht.id));
  if (!stil) melding('Saved.', 'ok');
  await laadLijst(); zetKop(); tekenActies();
  return true;
}
async function doorzetten(plan) {
  const extern = !!instelling.extern;
  const p = clientControle();
  if (!bericht.accounts.length) { melding('First choose where the post should go.', 'fout'); return; }
  if (p.length) { melding('This still needs fixing:', 'fout', 'sp-melding', p); return; }
  if (plan && !bericht.uitvoerDatum) { melding('First choose a date.', 'fout'); $('f-datum').focus(); return; }
  if (extern && !bericht.externProvider && !confirm(fmt(plan ? 'Schedule this post in %s for %d account(s)? After that you can no longer change it here.' : 'Push this post to %s as a draft for %d account(s)? After that you can no longer change it here.', instelling.providerNaam, bericht.accounts.length))) return;
  if (!(await opslaan(true))) return;
  bezig = true; tekenActies(); melding(extern ? fmt('Pushing to %s… this can take a while with video.', instelling.providerNaam) : '', 'info');
  const r = await verstuur('social_doorzetten', { inplannen: !!plan }, '&id=' + encodeURIComponent(bericht.id));
  bezig = false;
  if (r.data.post) neemOver(r.data.post, false);
  await laadLijst(); zetKop(); zetVergrendeling(); tekenAccounts(); tekenPerNetwerk(); tekenMedia(); tekenResultaten(); tekenActies();
  if (!r.ok) { melding(r.data.error || 'Pushing failed.', 'fout', 'sp-melding', r.data.problemen || null); return; }
  if (r.data.gedeeltelijk) melding('Partly done: it went wrong for one or more accounts (see below). You can try again.', 'info');
  else melding(extern ? fmt('The post has been pushed to %s.', instelling.providerNaam) : 'The post is in the calendar.', 'ok');
}
async function annuleren() {
  const naam = bericht.externNaam || bericht.externProvider;
  if (!confirm(fmt('Withdraw the post from %s? It will be cancelled or removed there.', naam))) return;
  bezig = true; tekenActies();
  const r = await verstuur('social_annuleren', {}, '&id=' + encodeURIComponent(bericht.id));
  bezig = false;
  if (r.data.post) neemOver(r.data.post, false);
  await laadLijst(); zetKop(); zetVergrendeling(); tekenAccounts(); tekenPerNetwerk(); tekenResultaten(); tekenActies();
  if (!r.ok) { melding(r.data.error || 'Withdrawing failed.', 'fout'); return; }
  melding(fmt('The post has been withdrawn from %s.', naam), 'ok');
}
async function statusWissel(nieuwe) {
  if (gewijzigd && !(await opslaan(true))) return;
  const r = await verstuur('social_status_update', { status: nieuwe }, '&id=' + encodeURIComponent(bericht.id));
  if (!r.ok) { melding(r.data.error || 'Saving failed.', 'fout'); return; }
  neemOver(r.data.post, false); await laadLijst(); zetKop(); zetVergrendeling(); tekenAccounts(); tekenPerNetwerk(); tekenMedia(); tekenActies();
}
async function verwijderen() {
  if (!confirm('Delete this post for good? The attached photos and videos are also erased from this server.')) return;
  const r = await verstuur('social_delete', {}, '&id=' + encodeURIComponent(bericht.id));
  if (!r.ok) { melding(r.data.error || 'Deleting failed.', 'fout'); return; }
  gewijzigd = false; nieuw(true); await laadLijst(); melding('Post deleted.', 'ok');
}

// ---------- Connection (IT) ----------
async function openInstellingen() {
  const r = await api('social_instellingen_get');
  if (!r.ok) { melding(r.data.error || 'Loading failed.', 'fout'); return; }
  provData = r.data;
  $('i-provider').innerHTML = r.data.providers.map(o => `<option value="${esc(o.id)}">${esc(o.naam)}</option>`).join('');
  $('i-provider').value = r.data.provider;
  wisselProvider(); $('i-melding').innerHTML = ''; $('modal-koppeling').style.display = 'flex';
}
function wisselProvider() {
  const p = $('i-provider').value, d = (provData.providers || []).find(x => x.id === p) || {};
  $('i-hint').textContent = (d.geenSleutel ? '' : 'The key is only stored on the server and is never visible again afterwards. ') + (d.sleutelHint || '');
  $('i-urlveld').style.display = d.urlLabel ? '' : 'none';
  $('i-urllabel').textContent = d.urlLabel || '';
  $('i-url').value = d.url || ''; $('i-url').placeholder = d.urlStandaard || 'https://';
  $('i-sleutelveld').style.display = d.geenSleutel ? 'none' : '';
  $('i-wissenveld').style.display = d.geenSleutel || d.sleutelInConfig ? 'none' : '';
  $('i-sleutellabel').textContent = d.sleutelLabel || '';
  $('i-sleutelstatus').textContent = d.sleutelInConfig ? 'set in district.php' : (d.sleutelAanwezig ? 'set' : 'not set');
  $('i-sleutel').value = ''; $('i-wissen').checked = false;
  $('i-dialectveld').style.display = p === 'brightbean' ? '' : 'none';
  $('i-dialect').value = provData.dialect || 'auto';
}
async function opslaanInstellingen(testen) {
  const p = $('i-provider').value, body = { provider: p, sleutel: $('i-sleutel').value, sleutelWissen: $('i-wissen').checked };
  if ($('i-urlveld').style.display !== 'none') body.url = $('i-url').value;
  if (p === 'brightbean') body.dialect = $('i-dialect').value;
  const r = await verstuur('social_instellingen_update', body);
  if (!r.ok) { melding(r.data.error || 'Saving failed.', 'fout', 'i-melding'); return; }
  neemInstellingenOver(r.data.instellingen);
  const g = await api('social_instellingen_get'); if (g.ok) { provData = g.data; wisselProvider(); }
  await haalAccounts(); zetProviderBadge(); tekenAccounts(); tekenPerNetwerk(); tekenControle(); tekenActies();
  if (testen && instelling.extern) {
    if (accountsFout) melding(accountsFout, 'fout', 'i-melding'); else melding(fmt('Connection works: %d account(s) found.', accounts.length), 'ok', 'i-melding');
  } else melding('Saved.', 'ok', 'i-melding');
}

// ---------- Start ----------
async function start() {
  if (!(await laadLijst())) return;
  await haalAccounts();
  const id = new URLSearchParams(location.search).get('id');
  if (id) { await laad(id); if (!bericht.id) tekenAlles(); } else nieuw(true);
}
start();
</script>
</body>
</html>
