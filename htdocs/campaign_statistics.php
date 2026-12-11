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
    echo 'Only the PI Social Media Coordinator, the chair and IT may see the campaign statistics.';
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Campaign statistics — <?= htmlspecialchars(DISTRICT_NAME) ?></title>
<link rel="stylesheet" href="style.css.php" />
<style>
  .cl-tegels { display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:10px; margin:12px 0; }
  .cl-tegel { background:#fff; border:1px solid var(--border); border-radius:10px; padding:10px 12px; }
  .cl-tegel b { font-size:22px; display:block; line-height:1.2; }
  .cl-tegel span { font-size:12px; color:var(--grey); }
  .cl-melding { padding:8px 10px; border-radius:6px; margin:8px 0; font-size:13px; }
  .cl-melding.fout { background:#fdecea; color:#8a1f11; }
  .cl-melding.ok { background:#e6f4ea; color:#14532d; }
  .cl-melding.info { background:#fff6e0; color:#6b4b00; }
  .cl-melding ul { margin:4px 0 0 18px; padding:0; }
  .cl-badge { display:inline-block; padding:2px 8px; border-radius:10px; background:#eef2f0; font-size:12px; margin-right:4px; white-space:nowrap; }
  .cl-badge.groen { background:#e6f4ea; color:#14532d; }
  .cl-badge.oranje { background:#fff6e0; color:#6b4b00; }
  .cl-badge.rood { background:#fdecea; color:#8a1f11; }
  .cl-meta { font-size:12px; color:var(--grey); }
  .cl-scroll { overflow-x:auto; }
  .cl-tabel td, .cl-tabel th { vertical-align:top; }
  .cl-tabel th { white-space:nowrap; }
  .cl-log tr:hover td { background:none; cursor:default; }
  .cl-filters { display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin:8px 0; }
  .cl-filters select, .cl-filters input { width:auto; min-width:140px; }
  .cl-modal { position:fixed; inset:0; background:rgba(0,0,0,.45); display:none; align-items:center; justify-content:center; z-index:50; }
  .cl-modal .doos { background:#fff; border-radius:10px; padding:18px; width:min(1100px, 96vw); max-height:92vh; overflow:auto; }
  .cl-modal.smal .doos { width:min(520px, 94vw); }
  .cl-modal h3 { margin:0 0 4px; }
  .cl-modal h4 { margin:14px 0 6px; font-size:14px; }
  .cl-veld { margin-bottom:10px; }
  .cl-veld label { display:block; font-size:12px; color:var(--grey); margin-bottom:2px; }
  .cl-veld input, .cl-veld select, .cl-veld textarea { width:100%; box-sizing:border-box; font-family:inherit; }
  .cl-veld textarea { min-height:90px; }
  .cl-acties { display:flex; gap:8px; justify-content:flex-end; margin-top:12px; flex-wrap:wrap; }
  .cl-num { white-space:nowrap; }
  .cl-link { color:var(--primary); cursor:pointer; text-decoration:underline; background:none; border:none; padding:0; font-size:12px; }
  button.secondary.cl-gevaar { color:#8a1f11; border-color:#e3b5ae; }
</style>
</head>
<body>
<?php include __DIR__ . '/partials/topbar.php'; ?>

<div class="container">
  <div class="toolbar" style="flex-wrap:wrap; gap:8px;">
    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
      <a href="locations.php?tab=campagnes" class="secondary" style="padding:8px 12px; border-radius:6px; text-decoration:none;">← Campaigns</a>
      <strong style="font-size:18px;">Campaign statistics</strong>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <button class="secondary" id="cl-btn-refresh" onclick="cijfersBijwerken('*')">↻ Update numbers</button>
      <button class="primary" onclick="openActiviteit()">+ Add activity</button>
    </div>
  </div>
  <p class="cl-meta" style="margin:4px 0 0;">Everything that happens with online campaigns is logged here: emails and social posts you build, push or withdraw, approvals and what you add yourself. Link an email or post to a campaign to see the numbers per campaign.</p>
  <div id="cl-melding"></div>
  <div class="cl-tegels" id="cl-tegels"></div>

  <div class="card" style="margin-bottom:14px;">
    <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; align-items:center;">
      <strong>Per campaign</strong>
      <label style="display:flex; gap:6px; align-items:center; margin:0; font-size:13px; color:inherit;"><input type="checkbox" id="cl-alleen-uitgevoerd" style="width:auto;" onchange="tekenCampagnes()"> Executed campaigns only</label>
    </div>
    <div class="cl-scroll">
      <table class="cl-tabel">
        <thead><tr><th>Campaign</th><th>Date</th><th>Status</th><th>Emails</th><th>Social posts</th><th>Numbers</th><th>Last activity</th></tr></thead>
        <tbody id="cl-campagnes"><tr><td colspan="7" class="cl-meta">Loading…</td></tr></tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
      <strong>Activity log</strong>
      <button class="secondary cl-gevaar" id="cl-wis" style="display:none;" onclick="logLeegmaken()">🗑 Clear the log</button>
    </div>
    <div class="cl-filters">
      <select id="cl-f-campagne" onchange="logLaden(true)"></select>
      <select id="cl-f-bron" onchange="logLaden(true)">
        <option value="">All parts</option><option value="mail">Email</option><option value="social">Social</option>
        <option value="campagne">Campaign</option><option value="handmatig">Manual</option>
      </select>
      <input type="date" id="cl-f-van" onchange="logLaden(true)" />
      <input type="date" id="cl-f-tot" onchange="logLaden(true)" />
      <input type="text" id="cl-f-q" placeholder="Search…" oninput="zoekUitstel()" />
    </div>
    <div class="cl-scroll">
      <table class="cl-tabel cl-log">
        <thead><tr><th>When</th><th>By</th><th>Campaign</th><th>Action</th><th></th></tr></thead>
        <tbody id="cl-log"></tbody>
      </table>
    </div>
    <div style="text-align:center; margin-top:8px;"><button class="secondary" id="cl-meer" style="display:none;" onclick="logLaden(false)">Load more</button></div>
  </div>
</div>

<!-- Detail of one campaign: emails and social posts with numbers; link an item to a campaign here. -->
<div class="cl-modal" id="cl-detail" onclick="if (event.target === this) sluitDetail()">
  <div class="doos" id="cl-detail-doos"></div>
</div>

<div class="cl-modal smal" id="cl-act" onclick="if (event.target === this) sluitActiviteit()">
  <div class="doos">
    <h3>Add activity</h3>
    <p class="cl-meta">For things that happened outside the portal, such as a post someone placed themselves.</p>
    <div id="cl-act-melding"></div>
    <div class="cl-veld"><label for="cl-a-campagne">Campaign</label><select id="cl-a-campagne"></select></div>
    <div class="cl-veld"><label for="cl-a-datum">Date</label><input type="date" id="cl-a-datum" /></div>
    <div class="cl-veld"><label for="cl-a-soort">Type</label>
      <select id="cl-a-soort"><option value="mail">Email</option><option value="social">Social media</option><option value="advertentie">Advertisement</option><option value="persbericht">Press release</option><option value="overig" selected>Other</option></select></div>
    <div class="cl-veld"><label for="cl-a-tekst">Description</label><textarea id="cl-a-tekst" maxlength="600"></textarea></div>
    <div class="cl-acties"><button class="secondary" onclick="sluitActiviteit()">Cancel</button><button class="primary" id="cl-a-opslaan" onclick="activiteitOpslaan()">Save</button></div>
  </div>
</div>

<script>
const API = 'api_campaign_statistics.php';
const LANG = 'en';
const UI = {"error": "Something went wrong.", "loading": "Loading…", "all_campaigns": "All campaigns", "none_campaign": "No campaign", "deleted_suffix": "deleted", "no_campaigns": "No online campaigns yet. Create one under Campaigns → Other online campaigns.", "executed": "Executed", "sent": "sent", "opened": "opened", "clicked": "clicked", "unsub": "unsubscribed", "no_numbers": "no numbers yet", "updated_on": "updated", "update": "Update numbers", "close": "Close", "emails": "Emails", "posts": "Social posts", "none_mails": "No emails.", "none_posts": "No social posts.", "col_mail": "Email", "col_post": "Post", "col_status": "Status", "col_run": "Run", "col_service": "Service", "col_networks": "Networks", "col_numbers": "Numbers", "col_campaign": "Campaign", "link_none": "— no campaign —", "done": "Updated: %1 email(s) and %2 post(s).", "more": "There are more items; click again to update the rest.", "failed": "Failed: ", "nothing": "Nothing to update. Numbers can only be fetched for emails pushed to a mail service and for posts pushed to BrightBean.", "updating": "Fetching numbers…", "saved": "Activity saved.", "linked": "Link saved.", "confirm_delete": "Delete this manual activity? The deletion stays in the log.", "log_empty": "Nothing logged yet.", "delete": "Delete", "accounts": "accounts", "t_campaigns": "Online campaigns", "t_executed": "executed", "t_mails": "Emails", "t_posts": "Social posts", "delivered": "delivered", "bounced": "bounced", "complaints": "complaints", "only_exec": "Executed campaigns only", "no_log_filter": "Nothing found with these filters.", "manual": "added manually", "items": "items", "t_mails_sub": "sent or scheduled", "t_posts_sub": "published or scheduled", "t_actions": "Actions (30 days)", "wipe": "Clear the log", "erase": "Erase", "erase_title": "Permanently remove this entry from the log", "confirm_erase": "Permanently erase this entry from the log? This cannot be undone.", "confirm_wipe": "Permanently clear the whole log (%1 entries)? This cannot be undone. One entry stays behind to show that the log was cleared.", "erased": "Entry erased.", "wiped": "Log cleared (%1 entries erased)."}, ACTS = {"mail_aangemaakt": "Email created", "mail_gewijzigd": "Email saved", "mail_testmail": "Test email sent to self", "mail_html_export": "HTML export made", "mail_doorgezet": "Email pushed (draft at the service)", "mail_ingepland": "Email scheduled", "mail_doorzetten_mislukt": "Pushing the email failed", "mail_verzonden": "Email sent (reported by the service)", "mail_verwijderd": "Email deleted", "mail_gekoppeld": "Email linked to campaign", "mail_koppeling_gewijzigd": "Email connection changed", "mail_cijfers": "Email numbers updated", "social_aangemaakt": "Social post created", "social_gewijzigd": "Social post saved", "social_verwijderd": "Social post deleted", "social_in_agenda": "Social post put in the calendar (post it yourself)", "social_doorgezet": "Social post pushed (draft in the tool)", "social_ingepland": "Social post scheduled in the tool", "social_doorzetten_mislukt": "Pushing the social post failed", "social_ingetrokken": "Social post withdrawn", "social_geplaatst": "Social post marked as published", "social_terug": "Social post moved back", "social_status": "Social post status updated", "social_gekoppeld": "Social post linked to campaign", "social_koppeling_gewijzigd": "Social connection changed", "social_cijfers": "Social post numbers updated", "campagne_aangemaakt": "Campaign created", "campagne_gewijzigd": "Campaign edited", "campagne_goedgekeurd": "Campaign approved", "campagne_afgewezen": "Campaign rejected", "campagne_verwijderd": "Campaign deleted", "campagne_deelnemer": "Participant added to campaign", "handmatig": "Activity", "verwijderd": "Manual activity deleted", "log_geleegd": "Log cleared"}, MST = {"concept": "Draft", "doorgezet": "Pushed (draft at the service)", "ingepland": "Scheduled", "verzonden": "Sent"}, PST = {"concept": "Draft", "ingepland": "Scheduled", "doorgezet": "Pushed (draft in the tool)", "geplaatst": "Published", "ingetrokken": "Withdrawn"}, CST = {"wacht_op_goedkeuring": "Awaiting approval", "goedgekeurd": "Approved", "afgewezen": "Rejected"}, SOORT = {"mail": "Email", "social": "Social media", "advertentie": "Advertisement", "persbericht": "Press release", "overig": "Other"};
const $ = id => document.getElementById(id);
function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
function fmt(s, ...a) { return String(s).replace(/%(\d)/g, (m, i) => String(a[i - 1] ?? '')); }
async function api(actie, opties = {}, query = '') {
  const res = await fetch(API + '?action=' + actie + query, Object.assign({ credentials: 'same-origin', cache: 'no-store' }, opties));
  let data = {}; try { data = await res.json(); } catch (e) {}
  return { ok: res.ok, status: res.status, data };
}
const verstuur = (actie, body) => api(actie, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) });
function melding(tekst, soort = 'info', doel = 'cl-melding', lijst = null) {
  $(doel).innerHTML = tekst ? `<div class="cl-melding ${soort}">${esc(tekst)}${lijst && lijst.length ? '<ul>' + lijst.map(x => `<li>${esc(x)}</li>`).join('') + '</ul>' : ''}</div>` : '';
}
const LOCALE = LANG === 'nl' ? 'nl-NL' : 'en-GB';
function fmtDatum(d) { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? (LANG === 'nl' ? `${m[3]}-${m[2]}-${m[1]}` : `${m[3]}/${m[2]}/${m[1]}`) : ''; }
function fmtTijd(t) { return t ? new Date(t).toLocaleString(LOCALE, { dateStyle: 'short', timeStyle: 'short' }) : ''; }
function getal(n) { return Number(n || 0).toLocaleString(LOCALE); }
function pct(a, b) { return b > 0 ? ' (' + Math.round(100 * a / b) + '%)' : ''; }

let data = { campagnes: [], zonder: { mails: [], posts: [] }, totalen: {}, ik: {} };
let logOffset = 0, zoekTimer = null, open = null;

// ---------- Overzicht ----------
async function laden() {
  const r = await api('overzicht');
  if (!r.ok) { melding(r.data.error || UI.error, 'fout'); return; }
  data = r.data;
  tekenTegels(); tekenCampagnes(); vulKeuzes();
  $('cl-wis').style.display = (data.ik || {}).vasteIt ? '' : 'none';
  if (open !== null) tekenDetail();
}
function tekenTegels() {
  const t = data.totalen || {};
  const tegel = (groot, naam, sub) => `<div class="cl-tegel"><b>${esc(groot)}</b>${esc(naam)}<br><span>${esc(sub)}</span></div>`;
  $('cl-tegels').innerHTML = tegel(getal(t.uitgevoerd) + ' / ' + getal(t.campagnes), UI.t_campaigns, UI.t_executed)
    + tegel(getal(t.mails), UI.t_mails, getal(t.mailsPlan) + ' ' + UI.t_mails_sub)
    + tegel(getal(t.posts), UI.t_posts, getal(t.postsPlan) + ' ' + UI.t_posts_sub)
    + tegel(getal(t.acties30), UI.t_actions, '');
}
function vulKeuzes() {
  const opties = (leeg) => leeg + data.campagnes.map(c => `<option value="${esc(c.id)}">${esc(c.naam)}${c.datum ? ' (' + esc(fmtDatum(c.datum)) + ')' : ''}</option>`).join('');
  const f = $('cl-f-campagne'), huidig = f.value;
  f.innerHTML = `<option value="">${esc(UI.all_campaigns)}</option><option value="-">${esc(UI.none_campaign)}</option>` + data.campagnes.map(c => `<option value="${esc(c.id)}">${esc(c.naam)}</option>`).join('')
    + Object.keys(data.verwijderd || {}).map(id => `<option value="${esc(id)}">${esc(campNaam(id))}</option>`).join('');
  f.value = [...f.options].some(o => o.value === huidig) ? huidig : '';
  const a = $('cl-a-campagne'), ah = a.value;
  a.innerHTML = opties(`<option value="">${esc(UI.link_none)}</option>`);
  a.value = [...a.options].some(o => o.value === ah) ? ah : '';
}
function somMail(mails) {
  const s = { n: 0, verzonden: 0, geopend: 0, kliks: 0, afgemeld: 0 };
  mails.forEach(m => { const c = m.cijfers; if (!c) return; s.n++; s.verzonden += +c.verzonden || 0; s.geopend += +c.geopend || 0; s.kliks += +c.kliks || 0; s.afgemeld += +c.afgemeld || 0; });
  return s;
}
function somPosts(posts) {
  const t = {}; let n = 0;
  posts.forEach(p => { const c = p.cijfers && p.cijfers.totalen; if (!c) return; n++; Object.keys(c).forEach(k => { t[k] = (t[k] || 0) + (+c[k] || 0); }); });
  return { n, top: Object.entries(t).sort((a, b) => b[1] - a[1]) };
}
function mailTekst(s) {
  return `${getal(s.verzonden)} ${UI.sent} · ${getal(s.geopend)} ${UI.opened}${pct(s.geopend, s.verzonden)} · ${getal(s.kliks)} ${UI.clicked}${pct(s.kliks, s.verzonden)} · ${getal(s.afgemeld)} ${UI.unsub}`;
}
function postTekst(top, max) { return top.slice(0, max).map(([k, v]) => `${esc(k)} ${getal(v)}`).join(' · '); }
function cijferCel(c) {
  const m = somMail(c.mails), p = somPosts(c.posts), d = [];
  if (m.n) d.push('✉ ' + esc(mailTekst(m)));
  if (p.n) d.push('📣 ' + (postTekst(p.top, 3) || '—'));
  return d.length ? d.join('<br>') : `<span class="cl-meta">${esc(UI.no_numbers)}</span>`;
}
function tekenCampagnes() {
  const alleen = $('cl-alleen-uitgevoerd').checked;
  let rijen = data.campagnes.slice().sort((a, b) => (b.uitgevoerd - a.uitgevoerd) || String(b.datum).localeCompare(String(a.datum)) || String(a.naam).localeCompare(String(b.naam)));
  if (alleen) rijen = rijen.filter(c => c.uitgevoerd);
  const z = data.zonder || { mails: [], posts: [] };
  const toonZonder = !alleen && (z.mails.length || z.posts.length || z.acties);
  if (!rijen.length && !toonZonder) { $('cl-campagnes').innerHTML = `<tr><td colspan="7" class="cl-meta">${esc(UI.no_campaigns)}</td></tr>`; return; }
  const rij = (c, sleutel) => `<tr onclick="openDetail('${esc(sleutel)}')">
      <td><strong>${sleutel === '-' ? `<em>${esc(UI.none_campaign)}</em>` : esc(c.naam)}</strong>${c.kanaal ? `<div class="cl-meta">${esc(c.kanaal)}</div>` : ''}</td>
      <td class="cl-num">${esc(fmtDatum(c.datum))}</td>
      <td>${sleutel === '-' ? '' : `<span class="cl-badge ${c.status === 'goedgekeurd' ? 'groen' : c.status === 'afgewezen' ? 'rood' : 'oranje'}">${esc(CST[c.status] || c.status)}</span>`}${c.uitgevoerd ? `<span class="cl-badge groen">${esc(UI.executed)}</span>` : ''}</td>
      <td>${c.mails.length}</td><td>${c.posts.length}</td><td>${cijferCel(c)}</td>
      <td class="cl-meta">${c.laatste ? esc(fmtTijd(c.laatste)) + ' · ' + c.acties : '—'}</td></tr>`;
  $('cl-campagnes').innerHTML = rijen.map(c => rij(c, c.id)).join('') + (toonZonder ? rij(Object.assign({ naam: '', datum: '', kanaal: '', status: '', uitgevoerd: false }, z), '-') : '');
}

// ---------- Detail van een campagne ----------
function openDetail(id) { open = id; tekenDetail(); $('cl-detail').style.display = 'flex'; }
function sluitDetail() { open = null; $('cl-detail').style.display = 'none'; }
function campKeuze(soort, id, huidig) {
  return `<select onchange="koppel('${soort}', '${esc(id)}', this.value)"><option value="">${esc(UI.link_none)}</option>` + data.campagnes.map(c => `<option value="${esc(c.id)}"${c.id === huidig ? ' selected' : ''}>${esc(c.naam)}</option>`).join('') + '</select>';
}
function uitvoering(x) { return x.uitvoerDatum ? esc(fmtDatum(x.uitvoerDatum)) + (x.uitvoerTijd ? ' ' + esc(x.uitvoerTijd) : '') : '—'; }
function bijgewerkt(c) { return c && c.opgehaald ? `<div class="cl-meta">${esc(UI.updated_on)} ${esc(fmtTijd(c.opgehaald))}</div>` : ''; }
function mailDetail(x) {
  const c = x.cijfers;
  if (!c) return `<span class="cl-meta">${esc(UI.no_numbers)}</span>`;
  const extra = [];
  if (c.afgeleverd != null) extra.push(`${getal(c.afgeleverd)} ${esc(UI.delivered)}`);
  if (c.bounces) extra.push(`${getal(c.bounces)} ${esc(UI.bounced)}`);
  if (c.klachten) extra.push(`${getal(c.klachten)} ${esc(UI.complaints)}`);
  return esc(mailTekst(c)) + (extra.length ? '<br>' + extra.join(' · ') : '') + bijgewerkt(c);
}
function postDetail(x) {
  const c = x.cijfers;
  if (!c || !c.totalen) return `<span class="cl-meta">${esc(UI.no_numbers)}</span>`;
  const top = Object.entries(c.totalen);
  const kanalen = (c.kanalen || []).map(k => `<div class="cl-meta">${esc(k.naam || k.netwerk)}: ${Object.entries(k.cijfers || {}).map(([a, b]) => esc(a) + ' ' + getal(b)).join(' · ')}</div>`).join('');
  return (top.length ? postTekst(top, 8) : '—') + kanalen + bijgewerkt(c);
}
function tekenDetail() {
  const z = open === '-';
  const c = z ? Object.assign({ naam: UI.none_campaign, datum: '', kanaal: '', deelnemers: 0, status: '' }, data.zonder) : data.campagnes.find(x => x.id === open);
  if (!c) { sluitDetail(); return; }
  const mailRij = x => `<tr><td><strong>${esc(x.naam || x.onderwerp)}</strong>${x.onderwerp && x.naam ? `<div class="cl-meta">${esc(x.onderwerp)}</div>` : ''}</td><td>${esc(MST[x.status] || x.status)}${x.uitgevoerd ? ` <span class="cl-badge groen">${esc(UI.executed)}</span>` : ''}</td><td class="cl-num">${uitvoering(x)}</td><td>${esc(x.dienst)}</td><td>${mailDetail(x)}</td><td>${campKeuze('mail', x.id, x.campagneId)}</td></tr>`;
  const postRij = x => `<tr><td><strong>${esc(x.naam)}</strong></td><td>${esc(PST[x.status] || x.status)}${x.uitgevoerd ? ` <span class="cl-badge groen">${esc(UI.executed)}</span>` : ''}</td><td class="cl-num">${uitvoering(x)}</td><td>${esc(Array.isArray(x.netwerken) ? x.netwerken.join(', ') : x.netwerken || '')}</td><td>${postDetail(x)}</td><td>${campKeuze('social', x.id, x.campagneId)}</td></tr>`;
  const kop = (a) => `<thead><tr><th>${esc(a)}</th><th>${esc(UI.col_status)}</th><th>${esc(UI.col_run)}</th><th>${esc(a === UI.col_mail ? UI.col_service : UI.col_networks)}</th><th>${esc(UI.col_numbers)}</th><th>${esc(UI.col_campaign)}</th></tr></thead>`;
  $('cl-detail-doos').innerHTML = `<div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap;">
      <div><h3>${esc(c.naam)}</h3><div class="cl-meta">${[c.datum ? esc(fmtDatum(c.datum)) : '', esc(c.kanaal || '')].filter(Boolean).join(' · ')}</div></div>
      <div class="cl-acties" style="margin:0;"><button class="secondary" onclick="cijfersBijwerken('${esc(open)}')">↻ ${esc(UI.update)}</button><button class="primary" onclick="sluitDetail()">${esc(UI.close)}</button></div></div>
    <div id="cl-detail-melding"></div>
    <h4>${esc(UI.emails)} (${c.mails.length})</h4>
    ${c.mails.length ? `<div class="cl-scroll"><table class="cl-tabel cl-log">${kop(UI.col_mail)}<tbody>${c.mails.map(mailRij).join('')}</tbody></table></div>` : `<p class="cl-meta">${esc(UI.none_mails)}</p>`}
    <h4>${esc(UI.posts)} (${c.posts.length})</h4>
    ${c.posts.length ? `<div class="cl-scroll"><table class="cl-tabel cl-log">${kop(UI.col_post)}<tbody>${c.posts.map(postRij).join('')}</tbody></table></div>` : `<p class="cl-meta">${esc(UI.none_posts)}</p>`}`;
}
async function koppel(soort, id, campagneId) {
  const r = await verstuur('koppeling_bijwerken', { soort, id, campagneId });
  if (!r.ok) { melding(r.data.error || UI.error, 'fout', 'cl-detail-melding'); return; }
  await laden(); logLaden(true);
  melding(UI.linked, 'ok', 'cl-detail-melding');
}

// ---------- Cijfers bijwerken ----------
async function cijfersBijwerken(doel) {
  const knop = $('cl-btn-refresh'), uit = open !== null ? 'cl-detail-melding' : 'cl-melding';
  knop.disabled = true; melding(UI.updating, 'info', uit);
  const r = await verstuur('cijfers_bijwerken', { campagneId: doel });
  knop.disabled = false;
  if (!r.ok) { melding(r.data.error || UI.error, 'fout', uit); return; }
  const d = r.data, fouten = d.fouten || [];
  if (!d.mails && !d.posts && !fouten.length) melding(UI.nothing, 'info', uit);
  else melding((d.mails || d.posts ? fmt(UI.done, d.mails, d.posts) : UI.failed) + (d.meer ? ' ' + UI.more : ''), fouten.length ? 'info' : 'ok', uit, fouten);
  const tekst = $(uit).innerHTML;
  await laden(); logLaden(true);
  $(uit).innerHTML = tekst;
}

// ---------- Logboek ----------
function campNaam(id) {
  const c = data.campagnes.find(x => x.id === id);
  if (c) return c.naam;
  const v = data.verwijderd || {};
  return Object.prototype.hasOwnProperty.call(v, id) ? (v[id] || '…') + ' (' + UI.deleted_suffix + ')' : '';
}
function logDetails(r) {
  const e = r.extra || {}, d = [];
  if (e.ok !== undefined && e.totaal !== undefined) d.push(`${e.ok}/${e.totaal} ${UI.accounts}`);
  if (e.datum && r.actie !== 'handmatig') d.push(fmtDatum(e.datum) + (e.tijd ? ' ' + e.tijd : ''));
  if (e.aantal) d.push(`${e.aantal} ${UI.items}`);
  if ('van' in e || 'naar' in e) d.push(`${campNaam(e.van) || UI.link_none} → ${campNaam(e.naar) || UI.link_none}`);
  if (e.fouten) d.push(UI.failed + e.fouten);
  return d.join(' · ');
}
function logRij(r) {
  const handmatig = r.bron === 'handmatig' && r.actie === 'handmatig';
  const label = handmatig ? (SOORT[(r.extra || {}).soort] || SOORT.overig) : (ACTS[r.actie] || r.actie);
  const wie = r.door ? esc(r.door) : '';
  const kan = (r.campagneId ? esc(campNaam(r.campagneId) || '…') : `<span class="cl-meta">—</span>`);
  const det = logDetails(r);
  const knoppen = [];
  if (handmatig && (r.doorSlug === (data.ik || {}).slug || (data.ik || {}).admin)) knoppen.push(`<button class="cl-link" onclick="activiteitWissen('${esc(r.id)}')">${esc(UI.delete)}</button>`);
  if ((data.ik || {}).vasteIt) knoppen.push(`<button class="cl-link" title="${esc(UI.erase_title)}" onclick="logRegelWissen('${esc(r.id)}')">🗑 ${esc(UI.erase)}</button>`);
  const wis = knoppen.join('<br>');
  const datum = handmatig && (r.extra || {}).datum ? ` <span class="cl-meta">${esc(fmtDatum(r.extra.datum))}</span>` : '';
  return `<tr><td class="cl-num">${esc(fmtTijd(r.t))}</td><td>${wie}</td><td>${kan}</td>
    <td><strong>${esc(label)}</strong>${datum}${r.naam ? ': ' + esc(r.naam) : ''}${r.tekst ? `<div>${esc(r.tekst)}</div>` : ''}${det ? `<div class="cl-meta">${esc(det)}</div>` : ''}</td><td>${wis}</td></tr>`;
}
function zoekUitstel() { clearTimeout(zoekTimer); zoekTimer = setTimeout(() => logLaden(true), 300); }
async function logLaden(opnieuw) {
  if (opnieuw) logOffset = 0;
  const q = '&campagneId=' + encodeURIComponent($('cl-f-campagne').value) + '&bron=' + encodeURIComponent($('cl-f-bron').value) + '&van=' + encodeURIComponent($('cl-f-van').value)
    + '&tot=' + encodeURIComponent($('cl-f-tot').value) + '&q=' + encodeURIComponent($('cl-f-q').value) + '&offset=' + logOffset + '&limit=50';
  const r = await api('log', {}, q);
  if (!r.ok) { melding(r.data.error || UI.error, 'fout'); return; }
  const items = r.data.items || [];
  const html = items.map(logRij).join('');
  if (opnieuw) $('cl-log').innerHTML = html || `<tr><td colspan="5" class="cl-meta">${esc(logFilterActief() ? UI.no_log_filter : UI.log_empty)}</td></tr>`;
  else $('cl-log').insertAdjacentHTML('beforeend', html);
  logOffset += items.length;
  $('cl-meer').style.display = r.data.meer ? '' : 'none';
}
function logFilterActief() { return !!($('cl-f-campagne').value || $('cl-f-bron').value || $('cl-f-van').value || $('cl-f-tot').value || $('cl-f-q').value); }

// ---------- Handmatige activiteit ----------
function openActiviteit() {
  $('cl-a-tekst').value = ''; $('cl-a-datum').value = new Date().toISOString().slice(0, 10); $('cl-a-soort').value = 'overig'; melding('', 'info', 'cl-act-melding');
  $('cl-a-campagne').value = open && open !== '-' ? open : '';
  $('cl-act').style.display = 'flex';
}
function sluitActiviteit() { $('cl-act').style.display = 'none'; }
async function activiteitOpslaan() {
  const knop = $('cl-a-opslaan'); knop.disabled = true;
  const r = await verstuur('activiteit_aanmaken', { campagneId: $('cl-a-campagne').value, datum: $('cl-a-datum').value, soort: $('cl-a-soort').value, omschrijving: $('cl-a-tekst').value });
  knop.disabled = false;
  if (!r.ok) { melding(r.data.error || UI.error, 'fout', 'cl-act-melding'); return; }
  sluitActiviteit(); melding(UI.saved, 'ok'); await laden(); logLaden(true);
}
async function activiteitWissen(id) {
  if (!confirm(UI.confirm_delete)) return;
  const r = await verstuur('activiteit_verwijderen', { id });
  if (!r.ok) { melding(r.data.error || UI.error, 'fout'); return; }
  await laden(); logLaden(true);
}

// Permanent IT only: remove one entry from the log for good (no trace) or clear the whole log (one entry stays behind to record that). Done under a file lock so an entry added at the same time is not lost.
async function logRegelWissen(id) {
  if (!confirm(UI.confirm_erase)) return;
  const r = await verstuur('logregel_verwijderen', { id });
  if (!r.ok) { melding(r.data.error || UI.error, 'fout'); return; }
  melding(UI.erased, 'ok'); await laden(); logLaden(true);
}
async function logLeegmaken() {
  if (!confirm(fmt(UI.confirm_wipe, getal((data.totalen || {}).logRegels)))) return;
  const r = await verstuur('log_wissen', {});
  if (!r.ok) { melding(r.data.error || UI.error, 'fout'); return; }
  melding(fmt(UI.wiped, getal(r.data.gewist)), 'ok'); await laden(); logLaden(true);
}

(async () => {
  await laden(); await logLaden(true);
  const gevraagd = new URLSearchParams(location.search).get('campagne');
  if (gevraagd && data.campagnes.some(c => c.id === gevraagd)) openDetail(gevraagd);
})();
</script>
</body>
</html>
