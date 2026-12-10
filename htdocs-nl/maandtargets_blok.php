<!-- Blok Maandelijkse targets bovenaan het tabblad Targets. Zelfstandig: eigen opmaak, script en vensters. -->
<section id="mt-blok">
  <style>
    #mt-blok .mt-uitleg { color: var(--grey); font-size: 12px; margin: 4px 0 6px; }
    #mt-blok .mt-groep { font-size: 12.5px; font-weight: 700; color: var(--primary); margin: 16px 0 2px; }
    #mt-blok .mt-leeg { color: var(--grey); font-size: 13px; margin: 8px 0; }
    #mt-blok details.mt-eerder { margin-top: 14px; }
    #mt-blok details.mt-eerder > summary { cursor: pointer; font-size: 12.5px; font-weight: 700; color: var(--primary); }
    .mt-kaart { border: 1px solid var(--border); border-left: 4px solid var(--primary-light-50); border-radius: 8px; margin: 8px 0; background: var(--white); }
    .mt-kaart.mt-jou { border-left-color: var(--primary); }
    .mt-kop { display: flex; gap: 10px; align-items: flex-start; padding: 9px 12px; cursor: pointer; list-style: none; border-radius: 7px; }
    .mt-kop::-webkit-details-marker { display: none; }
    .mt-kop::marker { content: ''; }
    .mt-kop:hover { background: var(--primary-light-95); }
    .mt-kop:focus-visible { outline: 2px solid var(--primary); outline-offset: -2px; }
    .mt-pijl { flex: none; width: 0; height: 0; margin-top: 6px; border-left: 6px solid var(--grey); border-top: 4.5px solid transparent; border-bottom: 4.5px solid transparent; transform-origin: 35% 50%; }
    .mt-kaart[open] > .mt-kop .mt-pijl { transform: rotate(90deg); }
    .mt-kopinhoud { display: block; flex: 1; min-width: 0; }
    .mt-titelrij { display: flex; gap: 4px 8px; align-items: center; flex-wrap: wrap; }
    .mt-titel { font-size: 14.5px; font-weight: 700; overflow-wrap: anywhere; }
    .mt-bijltel { font-size: 12px; color: var(--grey); white-space: nowrap; }
    .mt-meta { display: block; font-size: 12px; color: var(--grey); margin-top: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .mt-kaart[open] > .mt-kop .mt-meta { white-space: normal; overflow: visible; }
    .mt-inhoud { padding: 0 14px 12px 28px; }
    .mt-groeprij { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
    .mt-alles { padding: 3px 10px; font-size: 12px; white-space: nowrap; flex: none; }
    .mt-na-uitleg { color: var(--grey); font-size: 12.5px; margin: 6px 0 10px; }
    .mt-tekst { white-space: pre-wrap; font-size: 13.5px; margin: 8px 0; overflow-wrap: anywhere; line-height: 1.45; }
    .mt-tekst.mt-opdracht { background: var(--primary-light-95); border-radius: 6px; padding: 9px 11px; }
    .mt-tekst a { color: var(--primary); }
    .mt-bijlagen { display: flex; gap: 8px; flex-wrap: wrap; margin: 8px 0; align-items: center; }
    .mt-foto { width: 88px; height: 66px; object-fit: cover; border-radius: 6px; border: 1px solid var(--border); display: block; }
    .mt-doc { display: inline-flex; gap: 6px; align-items: center; border: 1px solid var(--border); border-radius: 6px; padding: 7px 11px; font-size: 12.5px; text-decoration: none; color: var(--ink); background: #fafbfa; }
    .mt-doc:hover { border-color: var(--primary); }
    .mt-voet { font-size: 11.5px; color: var(--grey); margin-top: 4px; }
    .mt-grijs { color: var(--grey); }
    .mt-acties { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
    .mt-acties button { padding: 6px 12px; font-size: 12.5px; }
    .mt-melding { font-size: 12.5px; margin: 6px 0 0; min-height: 0; }
    .mt-melding.mt-ok { color: var(--status-groen); }
    .mt-melding.mt-err, .mt-fout { color: var(--status-rood); font-size: 12.5px; }
    .mt-hint { font-size: 11.5px; color: var(--grey); margin-top: 3px; }
    .mt-rollen { border: 1px solid var(--border); border-radius: 7px; padding: 4px 10px; max-height: 190px; overflow-y: auto; }
    .mt-rol { display: flex; gap: 4px 8px; align-items: center; flex-wrap: wrap; margin: 5px 0; color: var(--ink); font-size: 13.5px; }
    .mt-personen { max-height: 300px; }
    .mt-rol input, .mt-modal-vink input { width: auto; }
    .mt-modal-vink { display: flex; gap: 8px; align-items: center; margin: 14px 0 4px; color: var(--ink); font-size: 13.5px; }
    .mt-bij { display: flex; gap: 8px; align-items: center; margin: 6px 0; font-size: 13px; flex-wrap: wrap; }
    .mt-bij.mt-weg span.mt-bnaam { text-decoration: line-through; color: var(--grey); }
    .mt-bij button { padding: 3px 9px; font-size: 12px; }
    .mt-logtabel td { cursor: default; vertical-align: top; font-size: 13px; }
    .mt-logtabel tr:hover td { background: none; cursor: default; }
    .mt-nw { white-space: nowrap; }
  </style>
  <div class="toolbar" style="margin-bottom:0;">
    <strong>🎯 Maandelijkse targets</strong>
    <div style="display:flex; gap:6px; flex-wrap:wrap;">
      <button type="button" class="secondary" id="mt-btn-log">📜 Logboek</button>
      <button type="button" class="primary" id="mt-btn-nieuw" style="display:none;">＋ Maandelijkse target</button>
    </div>
  </div>
  <p class="mt-uitleg">Hier staat de opdracht van de maand. De voorzitter plaatst en wijzigt de targets; iedereen kan ze en het logboek bekijken. Een target staat ook in de Gezamenlijke agenda en gaat per e-mail naar de gekozen rollen.</p>
  <div id="mt-melding" class="mt-melding" role="status"></div>
  <div id="mt-lijst">Laden…</div>
  <div style="border-top:1px solid var(--border); margin:24px 0 18px;"></div>
  <script>
  (function () {
    const UI = {"titel": "🎯 Maandelijkse targets", "logboek": "📜 Logboek", "nieuw": "＋ Maandelijkse target", "uitleg": "Hier staat de opdracht van de maand. De voorzitter plaatst en wijzigt de targets; iedereen kan ze en het logboek bekijken. Een target staat ook in de Gezamenlijke agenda en gaat per e-mail naar de gekozen rollen.", "laden": "Laden…", "laadfout": "De maandelijkse targets konden niet worden geladen.", "grp_nu": "Deze maand", "grp_komend": "Komende maanden", "grp_eerder": "Eerdere maanden", "geen_nu": "Voor %s is er nog geen maandelijkse target.", "geen_ooit": "Er is nog geen maandelijkse target geplaatst.", "voor_jou": "Voor jou", "voor": "Voor:", "geplaatst": "Geplaatst door %s op %s", "gewijzigd": "Laatst gewijzigd door %s op %s", "mail_nooit": "Nog niet verstuurd.", "mail_verstuurd": "Verstuurd op %s: bericht in het portaal aan %d personen en e-mail aan %d personen.", "mail_deels": "Verstuurd op %s: bericht in het portaal aan %d personen, e-mail aan %d van de %d.", "mail_mislukt": "Verstuurd op %s: bericht in het portaal aan %d personen, maar de e-mail is mislukt.", "mail_uit": "Verstuurd op %s: bericht in het portaal aan %d personen. E-mail staat uit (SMTP is niet ingesteld in district.php).", "mail_niemand": "Verstuurd op %s, maar niemand heeft de gekozen rol(len) (nog).", "mailfout_connect": "Geen verbinding met de mailserver: controleer SMTP_HOST en SMTP_PORT in district.php.", "mailfout_tls": "De beveiligde verbinding (STARTTLS) met de mailserver mislukte.", "mailfout_auth": "Inloggen bij de mailserver mislukte: controleer SMTP_USER en SMTP_PASS in district.php.", "mailfout_afgewezen": "De mailserver weigerde het bericht of (een deel van) de ontvangers.", "mailfout_bijlage": "De bijlagen konden niet worden gelezen.", "bewerk": "✎ Bewerken", "verstuur": "✉ Versturen", "opnieuw": "✉ Opnieuw versturen", "verwijder": "🗑 Verwijderen", "bevestig_verstuur": "Deze target nu versturen naar: %s? Ze krijgen een bericht in het portaal en een e-mail met de bijlagen.", "bevestig_verwijder": "Deze maandelijkse target met zijn bijlagen verwijderen? Het logboek bewaart wel dat hij heeft bestaan.", "bezig_versturen": "Bezig met versturen…", "opgeslagen": "Opgeslagen.", "form_nieuw": "Maandelijkse target plaatsen", "form_bewerk": "Maandelijkse target bewerken", "f_maand": "Maand", "f_jaar": "Jaar", "f_titel": "Titel", "f_titel_hint": "Leeg laten voor \"%s\".", "titel_standaard": "Target {m} {j}", "f_rollen": "Naar welke rollen gaat deze target?", "f_ontvangers": "Gaat naar %d personen (%d met een e-mailadres).", "f_ontvangers_nul": "Nog niemand heeft de gekozen rol(len).", "f_ontvangers_kies": "Kies minstens één rol.", "f_mail_uit": "Let op: e-mail staat uit (geen SMTP in district.php); ze krijgen alleen een bericht in het portaal.", "f_voor": "Extra optioneel bericht", "f_voor_hint": "Komt boven de opdracht, bijvoorbeeld een persoonlijk woord.", "f_opdracht": "Opdracht omschrijving", "f_opdracht_hint": "Zet gerust meerdere opdrachten onder elkaar. Links en e-mailadressen worden klikbaar.", "f_na": "Extra optioneel bericht", "f_na_hint": "Komt onder de opdracht, bijvoorbeeld een deadline of een bedankje.", "f_bijlagen": "Bijlagen", "f_bijlagen_knop": "＋ Document of foto's kiezen", "f_bijlagen_hint": "Documenten (PDF, Word, ODT, Excel, PowerPoint, tekst) en foto's (JPG, PNG, WebP, GIF). Ze gaan als bijlage mee in de e-mail; samen maximaal %s MB en %d bestanden.", "f_bijlage_nieuw": "nieuw", "f_bijlage_terug": "Toch houden", "f_verstuur_nieuw": "Meteen versturen naar de gekozen rollen (bericht in het portaal en e-mail met de bijlagen)", "f_verstuur_bewerk": "Na het opslaan opnieuw versturen naar de gekozen rollen", "opslaan": "Opslaan", "annuleer": "Annuleren", "bezig": "Bezig…", "sluit": "Sluiten", "fout_algemeen": "Opslaan mislukt.", "fout_versturen": "Versturen mislukt.", "fout_geen_rol": "Kies minstens één rol.", "fout_geen_opdracht": "Vul de opdracht omschrijving in.", "fout_aantal": "Maximaal %d bijlagen per target.", "fout_groot": "\"%s\" is te groot (maximaal %s MB per bestand).", "fout_verzoek": "De nieuwe bijlagen zijn samen te groot voor deze server (maximaal %s MB per keer opslaan). Voeg ze in meerdere keren toe.", "fout_totaal": "De bijlagen zijn samen groter dan %s MB. Kies kleinere bestanden.", "fout_type": "\"%s\" kan niet worden bijgevoegd: kies een document of een foto.", "log_titel": "Logboek maandelijkse targets", "log_leeg": "Er is nog niets gelogd.", "log_laadfout": "Het logboek kon niet worden geladen.", "log_wanneer": "Wanneer", "log_wie": "Wie", "log_wat": "Wat", "act_aangemaakt": "plaatste de target", "act_gewijzigd": "wijzigde de target", "act_verwijderd": "verwijderde de target", "act_verstuurd_nieuw": "verstuurde de nieuwe target", "act_verstuurd_bijgewerkt": "verstuurde de bijgewerkte target", "act_verstuurd_herinnering": "verstuurde een herinnering voor de target", "det_voor": "Voor: %s", "det_gewijzigd": "Gewijzigd: %s", "det_bijl_plus": "Bijlage toegevoegd: %s", "det_bijl_min": "Bijlage verwijderd: %s", "det_portaal": "bericht in het portaal aan %d personen", "det_mail_verstuurd": "e-mail aan %d personen", "det_mail_deels": "e-mail aan %d van de %d", "det_mail_mislukt": "e-mail mislukt", "det_mail_uit": "e-mail staat uit", "det_mail_niemand": "niemand met deze rol(len)", "alles_uit": "▾ Alles uitklappen", "alles_in": "▴ Alles inklappen", "bijl_aantal": "Bijlagen: %d", "badge_nooit": "Niet verstuurd", "nastuur": "✉ Nasturen aan personen", "na_kop": "Target nasturen aan personen", "na_uitleg": "Kies wie deze target nog moet krijgen, bijvoorbeeld een nieuw lid. Ze krijgen een bericht in het portaal en een e-mail met de bijlagen. Wie de target al kreeg, blijft uit de selectie tenzij je hem aanvinkt.", "na_zoek": "Zoek op naam of rol…", "na_nieuw": "Nieuw: nog niet ontvangen", "na_ontvangen": "Ontvangen", "na_geen_mail": "geen e-mailadres", "na_aantal": "%d gekozen (%d met een e-mailadres).", "na_geen_gekozen": "Kies minstens één persoon.", "na_leeg": "Er zijn geen leden gevonden.", "na_geen_treffer": "Niemand met deze naam.", "na_verstuur": "Versturen", "na_laadfout": "De ledenlijst kon niet worden geladen.", "na_regel": "Nagestuurd op %s aan %s", "na_ok": "bericht in het portaal en e-mail verstuurd", "na_deels": "bericht in het portaal verstuurd, e-mail aan %d van de %d", "na_mislukt": "bericht in het portaal verstuurd, maar de e-mail is mislukt", "na_uit": "alleen een bericht in het portaal (e-mail staat uit)", "na_zonder": "alleen een bericht in het portaal (geen e-mailadres)", "na_meer": "en %d anderen", "act_nagestuurd": "stuurde de target na", "det_aan": "Aan: %s", "veld_maand": "maand", "veld_titel": "titel", "veld_rollen": "rollen", "veld_berichtVoor": "bericht boven de opdracht", "veld_opdracht": "opdracht", "veld_berichtNa": "bericht onder de opdracht", "veld_bijlagen": "bijlagen"};
    const API = 'api_maandtargets.php';
    const LOCALE = 'nl-NL';
    const DEC = ',';
    const TOEGESTAAN = ['pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp', 'txt', 'csv', 'jpg', 'jpeg', 'png', 'webp', 'gif'];
    const FOTO = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    let data = null;
    let bewerk = null;
    let gekozen = [];
    let weg = new Set();
    let telTimer = null;
    let bezig = false;
    const open = new Set();      // Welke tegels zijn uitgeklapt en voor welke de standaardstand al is bepaald (deze maand staat standaard open). Blijft bewaard als de lijst opnieuw wordt getekend.
    const gezien = new Set();
    let eerderOpen = false;
    let focusId = null;
    let naTarget = null;

    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    const fmt = (t, ...a) => { let i = 0; return String(t).replace(/%[sd]/g, () => (a[i] == null ? '' : a[i++])); };
    const datum = (ms) => ms ? new Date(ms).toLocaleDateString(LOCALE, { day: '2-digit', month: '2-digit', year: 'numeric' }) : '';
    const datumTijd = (ms) => ms ? new Date(ms).toLocaleString(LOCALE, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '';
    const maandLabel = (m) => { const p = String(m).split('-'); return (data && data.maanden[+p[1] - 1] ? data.maanden[+p[1] - 1] : p[1]) + ' ' + p[0]; };
    const grootte = (b) => b < 1048576 ? Math.max(1, Math.round(b / 1024)) + ' KB' : (b / 1048576).toFixed(1).replace('.', DEC) + ' MB';
    const extVan = (naam) => (String(naam).split('.').pop() || '').toLowerCase();
    const isFoto = (naam) => FOTO.includes(extVan(naam));

    // Links en e-mailadressen in de tekst klikbaar maken (alleen http en https, de tekst is al ontsnapt).
    function tekstHtml(s) {
      return esc(s).replace(/(https?:\/\/[^\s<]+)|([A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,})/g, (m, url, mail) => {
        if (mail) return `<a href="mailto:${mail}">${mail}</a>`;
        let u = url, staart = '';
        const knip = u.search(/&(quot|#39|lt|gt);/);
        if (knip >= 0) { staart = u.slice(knip); u = u.slice(0, knip); }
        const punt = u.match(/[.,;:!?)\]]+$/);
        if (punt) { staart = punt[0] + staart; u = u.slice(0, -punt[0].length); }
        return `<a href="${u}" target="_blank" rel="noopener noreferrer">${u}</a>${staart}`;
      });
    }

    function melding(tekst, fout) {
      const el = $('mt-melding');
      el.textContent = tekst || '';
      el.className = 'mt-melding' + (tekst ? (fout ? ' mt-err' : ' mt-ok') : '');
    }

    // ---- Verzendregels --------------------------------------------------------------------------------------
    function verzendTekst(m) {
      if (!m) return UI.mail_nooit;
      const tijd = datumTijd(m.tijd);
      let s;
      if (m.status === 'verstuurd') s = fmt(UI.mail_verstuurd, tijd, m.portaal, m.gelukt);
      else if (m.status === 'gedeeltelijk') s = fmt(UI.mail_deels, tijd, m.portaal, m.gelukt, m.mailOntvangers);
      else if (m.status === 'mislukt') s = fmt(UI.mail_mislukt, tijd, m.portaal);
      else if (m.status === 'niet_ingesteld') s = fmt(UI.mail_uit, tijd, m.portaal);
      else s = fmt(UI.mail_niemand, tijd);
      if (m.fout && UI['mailfout_' + m.fout]) s += ' ' + UI['mailfout_' + m.fout];
      return s;
    }
    function verzendDetail(m) {
      const d = [];
      if (m.portaal) d.push(fmt(UI.det_portaal, m.portaal));
      if (m.status === 'verstuurd') d.push(fmt(UI.det_mail_verstuurd, m.gelukt));
      else if (m.status === 'gedeeltelijk') d.push(fmt(UI.det_mail_deels, m.gelukt, m.mailOntvangers));
      else if (m.status === 'mislukt') d.push(UI.det_mail_mislukt);
      else if (m.status === 'niet_ingesteld') d.push(UI.det_mail_uit);
      else d.push(UI.det_mail_niemand);
      return d.join(', ');
    }

    // ---- Lijst ----------------------------------------------------------------------------------------------
    function bijlagenHtml(t) {
      const url = (b, dl) => `${API}?action=bijlage&id=${encodeURIComponent(t.id)}&b=${encodeURIComponent(b.id)}${dl ? '&dl=1' : ''}`;
      return '<div class="mt-bijlagen">' + t.bijlagen.map((b) => b.soort === 'foto'
        ? `<a href="${url(b)}" target="_blank" rel="noopener" title="${esc(b.naam)}"><img class="mt-foto" src="${url(b)}" alt="${esc(b.naam)}" loading="lazy"></a>`
        : `<a class="mt-doc" href="${url(b, true)}" title="${esc(b.naam)}">📄 ${esc(b.naam)} <span class="mt-grijs">(${grootte(b.grootte)})</span></a>`).join('') + '</div>';
    }
    // Regels over wat aan losse personen is nagestuurd, voor de tegel, de melding en het logboek.
    function naNamen(n) {
      const namen = n.namen || [];
      const extra = Math.max(0, (n.aantal || 0) - namen.length);
      return namen.join(', ') + (extra ? ' ' + fmt(UI.na_meer, extra) : '');
    }
    function naStatus(n) {
      if (n.status === 'verstuurd') return UI.na_ok;
      if (n.status === 'gedeeltelijk') return fmt(UI.na_deels, n.gelukt, n.mailOntvangers);
      if (n.status === 'mislukt') return UI.na_mislukt;
      if (n.status === 'niet_ingesteld') return UI.na_uit;
      return UI.na_zonder;
    }
    function naRegel(n) {
      let s = fmt(UI.na_regel, datumTijd(n.tijd), naNamen(n)) + ': ' + naStatus(n) + '.';
      if (n.fout && UI['mailfout_' + n.fout]) s += ' ' + UI['mailfout_' + n.fout];
      return s;
    }
    function kaartHtml(t) {
      let h = `<details class="mt-kaart${t.voorJou ? ' mt-jou' : ''}" data-id="${esc(t.id)}"${open.has(t.id) ? ' open' : ''}>`;
      h += `<summary class="mt-kop"><span class="mt-pijl" aria-hidden="true"></span><span class="mt-kopinhoud"><span class="mt-titelrij"><span class="mt-titel">${esc(t.titel)}</span>`
        + (t.voorJou ? `<span class="badge groen">${esc(UI.voor_jou)}</span>` : '')
        + (data.mag && !t.mail ? `<span class="badge grijs">${esc(UI.badge_nooit)}</span>` : '')
        + (t.bijlagen.length ? `<span class="mt-bijltel" title="${esc(fmt(UI.bijl_aantal, t.bijlagen.length))}">📎 ${t.bijlagen.length}</span>` : '')
        + `</span><span class="mt-meta">${esc(maandLabel(t.maand))} · ${esc(UI.voor)} ${t.rollenNamen.map(esc).join(', ')}</span></span></summary>`;
      h += '<div class="mt-inhoud">';
      if (t.berichtVoor) h += `<div class="mt-tekst">${tekstHtml(t.berichtVoor)}</div>`;
      h += `<div class="mt-tekst mt-opdracht">${tekstHtml(t.opdracht)}</div>`;
      if (t.berichtNa) h += `<div class="mt-tekst">${tekstHtml(t.berichtNa)}</div>`;
      if (t.bijlagen.length) h += bijlagenHtml(t);
      h += `<div class="mt-voet">${esc(fmt(UI.geplaatst, t.door, datum(t.gemaaktOp)))}${t.gewijzigdOp ? ' · ' + esc(fmt(UI.gewijzigd, t.gewijzigdDoor || '', datum(t.gewijzigdOp))) : ''}</div>`;
      h += `<div class="mt-voet">${esc(verzendTekst(t.mail))}</div>`;
      (t.nagestuurd || []).slice(0, 3).forEach((n) => { h += `<div class="mt-voet">${esc(naRegel(n))}</div>`; });
      if (data.mag) {
        h += `<div class="mt-acties">`
          + `<button type="button" class="secondary" data-actie="bewerk" data-id="${esc(t.id)}">${esc(UI.bewerk)}</button>`
          + `<button type="button" class="secondary" data-actie="verstuur" data-id="${esc(t.id)}">${esc(t.mail ? UI.opnieuw : UI.verstuur)}</button>`
          + `<button type="button" class="secondary" data-actie="nastuur" data-id="${esc(t.id)}">${esc(UI.nastuur)}</button>`
          + `<button type="button" class="secondary" data-actie="verwijder" data-id="${esc(t.id)}">${esc(UI.verwijder)}</button>`
          + `</div>`;
      }
      return h + '</div></details>';
    }
    function alleOpen() { return data.targets.length > 0 && data.targets.every((t) => open.has(t.id)); }
    function werkAllesKnop() {
      const k = $('mt-lijst').querySelector('button[data-alles]');
      if (k && data) k.textContent = alleOpen() ? UI.alles_in : UI.alles_uit;
    }
    function render() {
      const nu = data.nu;
      if (focusId) {
        const f = data.targets.find((x) => x.id === focusId);
        if (f) { open.add(f.id); gezien.add(f.id); if (f.maand < nu) eerderOpen = true; }
        focusId = null;
      }
      data.targets.forEach((t) => { if (!gezien.has(t.id)) { gezien.add(t.id); if (t.maand === nu) open.add(t.id); } });
      const nuT = data.targets.filter((t) => t.maand === nu);
      const komend = data.targets.filter((t) => t.maand > nu).sort((a, b) => a.maand.localeCompare(b.maand) || a.gemaaktOp - b.gemaaktOp);
      const eerder = data.targets.filter((t) => t.maand < nu);
      const alles = data.targets.length > 1 ? `<button type="button" class="secondary mt-alles" data-alles="1">${esc(alleOpen() ? UI.alles_in : UI.alles_uit)}</button>` : '';
      let h = `<div class="mt-groep mt-groeprij"><span>${esc(UI.grp_nu)} — ${esc(maandLabel(nu))}</span>${alles}</div>`;
      h += nuT.length ? nuT.map(kaartHtml).join('') : `<p class="mt-leeg">${esc(data.targets.length ? fmt(UI.geen_nu, maandLabel(nu)) : UI.geen_ooit)}</p>`;
      if (komend.length) h += `<div class="mt-groep">${esc(UI.grp_komend)}</div>` + komend.map(kaartHtml).join('');
      if (eerder.length) h += `<details class="mt-eerder"${eerderOpen ? ' open' : ''}><summary>${esc(UI.grp_eerder)} (${eerder.length})</summary>${eerder.map(kaartHtml).join('')}</details>`;
      $('mt-lijst').innerHTML = h;
      $('mt-btn-nieuw').style.display = data.mag ? '' : 'none';
    }
    async function laad() {
      try {
        const res = await fetch(API + '?action=lijst', { cache: 'no-store', credentials: 'same-origin' });
        if (!res.ok) throw new Error('http');
        data = await res.json();
        render();
      } catch (e) {
        $('mt-lijst').innerHTML = `<p class="mt-fout">${esc(UI.laadfout)}</p>`;
      }
    }
    async function post(actie, body) {
      const res = await fetch(`${API}?action=${actie}`, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
      let d = {};
      try { d = await res.json(); } catch (e) { /* geen JSON */ }
      return { ok: res.ok, d };
    }

    // ---- Acties op een kaart --------------------------------------------------------------------------------
    async function verstuur(t, knop) {
      if (!confirm(fmt(UI.bevestig_verstuur, t.rollenNamen.join(', ')))) return;
      knop.disabled = true;
      melding(UI.bezig_versturen);
      const r = await post('versturen', { id: t.id });
      if (!r.ok) melding(r.d.error || UI.fout_algemeen, true);
      else melding(verzendTekst(r.d.verzending), r.d.verzending && (r.d.verzending.status === 'mislukt'));
      focusId = t.id;
      await laad();
    }
    async function verwijder(t, knop) {
      if (!confirm(UI.bevestig_verwijder)) return;
      knop.disabled = true;
      const r = await post('verwijderen', { id: t.id });
      melding(r.ok ? '' : (r.d.error || UI.fout_algemeen), !r.ok);
      await laad();
    }

    // ---- Formulier ------------------------------------------------------------------------------------------
    function titelStandaard() {
      const m = +$('mt-f-maand').value;
      return UI.titel_standaard.replace('{m}', data.maanden[m - 1]).replace('{j}', $('mt-f-jaar').value);
    }
    function werkTitelHint() {
      $('mt-f-titel').placeholder = titelStandaard();
      $('mt-f-titel-hint').textContent = fmt(UI.f_titel_hint, titelStandaard());
    }
    function gekozenRollen() { return [...document.querySelectorAll('#mt-f-rollen input:checked')].map((i) => i.value); }
    function werkAantal() {
      clearTimeout(telTimer);
      const rollen = gekozenRollen();
      const el = $('mt-f-aantal');
      if (!rollen.length) { el.textContent = UI.f_ontvangers_kies; return; }
      telTimer = setTimeout(async () => {
        try {
          const res = await fetch(`${API}?action=ontvangers&rollen=${encodeURIComponent(rollen.join(','))}`, { cache: 'no-store', credentials: 'same-origin' });
          const d = await res.json();
          if (!res.ok) throw new Error('http');
          el.textContent = (d.aantal ? fmt(UI.f_ontvangers, d.aantal, d.metMail) : UI.f_ontvangers_nul) + (data.mailAan ? '' : ' ' + UI.f_mail_uit);
        } catch (e) { el.textContent = ''; }
      }, 250);
    }
    function bijlagenForm() {
      const bestaand = (bewerk ? bewerk.bijlagen : []).map((b) => `<div class="mt-bij${weg.has(b.id) ? ' mt-weg' : ''}">${b.soort === 'foto' ? '🖼' : '📄'} <span class="mt-bnaam">${esc(b.naam)}</span> <span class="mt-grijs">(${grootte(b.grootte)})</span> <button type="button" class="secondary" data-bweg="${esc(b.id)}">${weg.has(b.id) ? esc(UI.f_bijlage_terug) : '✕'}</button></div>`);
      const nieuw = gekozen.map((f, i) => `<div class="mt-bij">${isFoto(f.name) ? '🖼' : '📄'} <span class="mt-bnaam">${esc(f.name)}</span> <span class="mt-grijs">(${grootte(f.size)})</span> <span class="badge groen">${esc(UI.f_bijlage_nieuw)}</span> <button type="button" class="secondary" data-nweg="${i}">✕</button></div>`);
      $('mt-f-bijlagen-lijst').innerHTML = bestaand.concat(nieuw).join('');
    }
    function formFout(tekst) { $('mt-f-fout').textContent = tekst || ''; }
    function sluitForm() { $('mt-modal').style.display = 'none'; }
    function maakModals() {
      if ($('mt-modal')) return;
      const lim = data.limieten;
      const w = document.createElement('div');
      w.innerHTML = `
        <div id="mt-modal" class="modal-backdrop" style="display:none;">
          <div class="modal" style="max-width:660px;">
            <button type="button" class="modal-close" id="mt-modal-x" aria-label="${esc(UI.annuleer)}">✕</button>
            <h2 id="mt-form-kop"></h2>
            <div class="form-grid">
              <div><label for="mt-f-maand">${esc(UI.f_maand)}</label><select id="mt-f-maand"></select></div>
              <div><label for="mt-f-jaar">${esc(UI.f_jaar)}</label><select id="mt-f-jaar"></select></div>
            </div>
            <label for="mt-f-titel">${esc(UI.f_titel)}</label><input id="mt-f-titel" maxlength="${lim.titelTekens}">
            <div class="mt-hint" id="mt-f-titel-hint"></div>
            <label>${esc(UI.f_rollen)}</label><div id="mt-f-rollen" class="mt-rollen"></div>
            <div class="mt-hint" id="mt-f-aantal"></div>
            <label for="mt-f-voor">${esc(UI.f_voor)}</label><textarea id="mt-f-voor" rows="3" maxlength="${lim.berichtTekens}"></textarea>
            <div class="mt-hint">${esc(UI.f_voor_hint)}</div>
            <label for="mt-f-opdracht">${esc(UI.f_opdracht)}</label><textarea id="mt-f-opdracht" rows="7" maxlength="${lim.opdrachtTekens}"></textarea>
            <div class="mt-hint">${esc(UI.f_opdracht_hint)}</div>
            <label for="mt-f-na">${esc(UI.f_na)}</label><textarea id="mt-f-na" rows="3" maxlength="${lim.berichtTekens}"></textarea>
            <div class="mt-hint">${esc(UI.f_na_hint)}</div>
            <label>${esc(UI.f_bijlagen)}</label>
            <input type="file" id="mt-f-bestand" multiple accept="${TOEGESTAAN.map((e) => '.' + e).join(',')}" style="display:none;">
            <button type="button" class="secondary" id="mt-f-kies">${esc(UI.f_bijlagen_knop)}</button>
            <div class="mt-hint">${esc(fmt(UI.f_bijlagen_hint, (lim.maxTotaalBytes / 1048576).toFixed(0), lim.maxBestanden))}</div>
            <div id="mt-f-bijlagen-lijst"></div>
            <label class="mt-modal-vink"><input type="checkbox" id="mt-f-verstuur"> <span id="mt-f-verstuur-tekst"></span></label>
            <div id="mt-f-fout" class="mt-fout" role="alert"></div>
            <div style="margin-top:14px; display:flex; gap:8px; justify-content:flex-end;">
              <button type="button" class="secondary" id="mt-f-annuleer">${esc(UI.annuleer)}</button>
              <button type="button" class="primary" id="mt-f-opslaan"></button>
            </div>
          </div>
        </div>
        <div id="mt-log-modal" class="modal-backdrop" style="display:none;">
          <div class="modal" style="max-width:820px;">
            <button type="button" class="modal-close" id="mt-log-x" aria-label="${esc(UI.sluit)}">✕</button>
            <h2>${esc(UI.log_titel)}</h2>
            <div id="mt-log-inhoud"></div>
          </div>
        </div>
        <div id="mt-na-modal" class="modal-backdrop" style="display:none;">
          <div class="modal" style="max-width:580px;">
            <button type="button" class="modal-close" id="mt-na-x" aria-label="${esc(UI.annuleer)}">✕</button>
            <h2>${esc(UI.na_kop)}</h2>
            <div class="mt-hint" id="mt-na-doel" style="font-weight:700; color:var(--ink);"></div>
            <p class="mt-na-uitleg">${esc(UI.na_uitleg)}</p>
            <input id="mt-na-zoek" type="search" placeholder="${esc(UI.na_zoek)}" autocomplete="off">
            <div id="mt-na-lijst" class="mt-rollen mt-personen" style="margin-top:8px;"></div>
            <div class="mt-hint" id="mt-na-aantal"></div>
            <div id="mt-na-fout" class="mt-fout" role="alert"></div>
            <div style="margin-top:14px; display:flex; gap:8px; justify-content:flex-end;">
              <button type="button" class="secondary" id="mt-na-annuleer">${esc(UI.annuleer)}</button>
              <button type="button" class="primary" id="mt-na-verstuur">${esc(UI.na_verstuur)}</button>
            </div>
          </div>
        </div>`;
      while (w.firstChild) document.body.appendChild(w.firstChild);
      $('mt-modal-x').onclick = sluitForm;
      $('mt-f-annuleer').onclick = sluitForm;
      $('mt-f-opslaan').onclick = opslaan;
      $('mt-f-kies').onclick = () => $('mt-f-bestand').click();
      $('mt-f-bestand').onchange = (e) => {
        formFout('');
        for (const f of Array.from(e.target.files)) {
          if (!TOEGESTAAN.includes(extVan(f.name))) { formFout(fmt(UI.fout_type, f.name)); continue; }
          if (!gekozen.some((g) => g.name === f.name && g.size === f.size && g.lastModified === f.lastModified)) gekozen.push(f);
        }
        e.target.value = '';
        bijlagenForm();
      };
      $('mt-f-bijlagen-lijst').onclick = (e) => {
        const b = e.target.closest('button');
        if (!b) return;
        if (b.dataset.bweg) { if (weg.has(b.dataset.bweg)) weg.delete(b.dataset.bweg); else weg.add(b.dataset.bweg); }
        if (b.dataset.nweg) gekozen.splice(+b.dataset.nweg, 1);
        bijlagenForm();
      };
      $('mt-f-rollen').onchange = werkAantal;
      $('mt-f-maand').onchange = werkTitelHint;
      $('mt-f-jaar').onchange = werkTitelHint;
      $('mt-na-x').onclick = sluitNa;
      $('mt-na-annuleer').onclick = sluitNa;
      $('mt-na-verstuur').onclick = naVerstuur;
      $('mt-na-zoek').oninput = naFilter;
      $('mt-na-lijst').onchange = naWerkAantal;
      $('mt-log-x').onclick = () => { $('mt-log-modal').style.display = 'none'; };
      $('mt-log-modal').onclick = (e) => { if (e.target === $('mt-log-modal')) $('mt-log-modal').style.display = 'none'; };
    }
    function openForm(t) {
      maakModals();
      bewerk = t || null;
      gekozen = [];
      weg = new Set();
      formFout('');
      const nu = data.nu.split('-');
      const m = t ? t.maand.split('-') : nu;
      $('mt-form-kop').textContent = t ? UI.form_bewerk : UI.form_nieuw;
      $('mt-f-maand').innerHTML = data.maanden.map((n, i) => `<option value="${i + 1}">${esc(n)}</option>`).join('');
      const jaren = [];
      for (let j = data.jaren[0]; j <= data.jaren[1]; j++) jaren.push(j);
      if (!jaren.includes(+m[0])) jaren.unshift(+m[0]);
      $('mt-f-jaar').innerHTML = jaren.map((j) => `<option value="${j}">${j}</option>`).join('');
      $('mt-f-maand').value = String(+m[1]);
      $('mt-f-jaar').value = m[0];
      const standaard = t ? t.titel : '';
      $('mt-f-titel').value = t && t.titel !== UI.titel_standaard.replace('{m}', data.maanden[+m[1] - 1]).replace('{j}', m[0]) ? standaard : '';
      $('mt-f-voor').value = t ? t.berichtVoor : '';
      $('mt-f-opdracht').value = t ? t.opdracht : '';
      $('mt-f-na').value = t ? t.berichtNa : '';
      const gekozenRol = t ? t.rollen : [data.standaardRol];
      $('mt-f-rollen').innerHTML = data.rollen.map((r) => `<label class="mt-rol"><input type="checkbox" value="${esc(r.sleutel)}"${gekozenRol.includes(r.sleutel) ? ' checked' : ''}> ${esc(r.label)} <span class="mt-grijs">(${r.aantal})</span></label>`).join('');
      $('mt-f-verstuur').checked = !t;
      $('mt-f-verstuur-tekst').textContent = t ? UI.f_verstuur_bewerk : UI.f_verstuur_nieuw;
      $('mt-f-opslaan').textContent = UI.opslaan;
      werkTitelHint();
      werkAantal();
      bijlagenForm();
      $('mt-modal').style.display = 'flex';
      $('mt-f-opdracht').focus();
    }
    async function opslaan() {
      if (bezig) return;
      formFout('');
      const lim = data.limieten;
      const rollen = gekozenRollen();
      const opdracht = $('mt-f-opdracht').value.trim();
      if (!rollen.length) return formFout(UI.fout_geen_rol);
      if (!opdracht) return formFout(UI.fout_geen_opdracht);
      const behouden = bewerk ? bewerk.bijlagen.filter((b) => !weg.has(b.id)) : [];
      if (behouden.length + gekozen.length > lim.maxBestanden) return formFout(fmt(UI.fout_aantal, lim.maxBestanden));
      const grootBestand = gekozen.find((f) => f.size > lim.maxBestandBytes);
      if (grootBestand) return formFout(fmt(UI.fout_groot, grootBestand.name, (lim.maxBestandBytes / 1048576).toFixed(0)));
      if (gekozen.reduce((s, f) => s + f.size, 0) > lim.maxVerzoekBytes) return formFout(fmt(UI.fout_verzoek, (lim.maxVerzoekBytes / 1048576).toFixed(1).replace('.', DEC)));
      const totaal = behouden.reduce((s, b) => s + b.grootte, 0) + gekozen.reduce((s, f) => s + f.size, 0);
      if (totaal > lim.maxTotaalBytes && gekozen.some((f) => !isFoto(f.name))) return formFout(fmt(UI.fout_totaal, (lim.maxTotaalBytes / 1048576).toFixed(0)));
      const verstuurNu = $('mt-f-verstuur').checked;
      const body = { maand: `${$('mt-f-jaar').value}-${String($('mt-f-maand').value).padStart(2, '0')}`, titel: $('mt-f-titel').value, rollen, berichtVoor: $('mt-f-voor').value, opdracht, berichtNa: $('mt-f-na').value };
      if (bewerk) { body.id = bewerk.id; body.opnieuwVersturen = verstuurNu; body.verwijderBijlagen = [...weg]; } else { body.versturen = verstuurNu; }
      const fd = new FormData();
      fd.append('data', JSON.stringify(body));
      gekozen.forEach((f) => fd.append('bestanden[]', f, f.name));
      bezig = true;
      const knop = $('mt-f-opslaan');
      knop.disabled = true;
      knop.textContent = UI.bezig;
      try {
        const res = await fetch(`${API}?action=${bewerk ? 'bijwerken' : 'aanmaken'}`, { method: 'POST', credentials: 'same-origin', body: fd });
        let d = {};
        try { d = await res.json(); } catch (e) { /* geen JSON */ }
        if (!res.ok) { formFout(d.error || UI.fout_algemeen); return; }
        focusId = (d.target && d.target.id) || (bewerk && bewerk.id) || null;
        sluitForm();
        melding(d.verzending ? verzendTekst(d.verzending) : UI.opgeslagen, !!(d.verzending && d.verzending.status === 'mislukt'));
        await laad();
      } catch (e) {
        formFout(UI.fout_algemeen);
      } finally {
        bezig = false;
        knop.disabled = false;
        knop.textContent = UI.opslaan;
      }
    }

    // ---- Nasturen aan personen ------------------------------------------------------------------------------
    // Venster om de target na te sturen aan personen; nieuwe leden staan al aangevinkt.
    function sluitNa() { $('mt-na-modal').style.display = 'none'; naTarget = null; }
    function naWerkAantal() {
      const rijen = [...document.querySelectorAll('#mt-na-lijst input:checked')];
      const metMail = rijen.filter((i) => i.dataset.mail === '1').length;
      $('mt-na-aantal').textContent = fmt(UI.na_aantal, rijen.length, metMail) + (data.mailAan ? '' : ' ' + UI.f_mail_uit);
      $('mt-na-verstuur').disabled = rijen.length === 0;
    }
    function naFilter() {
      const q = $('mt-na-zoek').value.trim().toLowerCase();
      let zichtbaar = 0;
      document.querySelectorAll('#mt-na-lijst label.mt-rol').forEach((l) => {
        const toon = !q || l.dataset.zoek.includes(q);
        l.style.display = toon ? '' : 'none';
        if (toon) zichtbaar++;
      });
      const g = $('mt-na-geen');
      if (g) g.style.display = zichtbaar ? 'none' : '';
    }
    async function openNa(t) {
      maakModals();
      naTarget = t;
      $('mt-na-fout').textContent = '';
      $('mt-na-doel').textContent = `${t.titel} · ${maandLabel(t.maand)}`;
      $('mt-na-zoek').value = '';
      $('mt-na-lijst').innerHTML = `<p class="mt-leeg">${esc(UI.laden)}</p>`;
      $('mt-na-aantal').textContent = '';
      $('mt-na-verstuur').disabled = true;
      $('mt-na-modal').style.display = 'flex';
      try {
        const res = await fetch(`${API}?action=personen&id=${encodeURIComponent(t.id)}`, { cache: 'no-store', credentials: 'same-origin' });
        const d = await res.json();
        if (!res.ok) throw new Error('http');
        if (naTarget !== t) return;
        $('mt-na-lijst').innerHTML = d.personen.length
          ? d.personen.map((p) => `<label class="mt-rol" data-zoek="${esc((p.naam + ' ' + p.rollenNamen.join(' ')).toLowerCase())}"><input type="checkbox" value="${esc(p.id)}" data-mail="${p.metMail ? '1' : '0'}"${p.status === 'nieuw' ? ' checked' : ''}> <span>${esc(p.naam)}</span> <span class="mt-grijs">(${esc(p.rollenNamen.join(', '))})</span>${p.status === 'nieuw' ? ` <span class="badge groen">${esc(UI.na_nieuw)}</span>` : ''}${p.status === 'ontvangen' ? ` <span class="badge grijs">${esc(UI.na_ontvangen)}</span>` : ''}${p.metMail ? '' : ` <span class="mt-grijs">${esc(UI.na_geen_mail)}</span>`}</label>`).join('') + `<p class="mt-leeg" id="mt-na-geen" style="display:none;">${esc(UI.na_geen_treffer)}</p>`
          : `<p class="mt-leeg">${esc(UI.na_leeg)}</p>`;
        naWerkAantal();
      } catch (e) {
        $('mt-na-lijst').innerHTML = `<p class="mt-fout">${esc(UI.na_laadfout)}</p>`;
      }
    }
    async function naVerstuur() {
      if (bezig || !naTarget) return;
      const ids = [...document.querySelectorAll('#mt-na-lijst input:checked')].map((i) => i.value);
      if (!ids.length) { $('mt-na-fout').textContent = UI.na_geen_gekozen; return; }
      $('mt-na-fout').textContent = '';
      bezig = true;
      const knop = $('mt-na-verstuur');
      knop.disabled = true;
      knop.textContent = UI.bezig;
      try {
        const r = await post('versturen_personen', { id: naTarget.id, personen: ids });
        if (!r.ok) { $('mt-na-fout').textContent = r.d.error || UI.fout_versturen; return; }
        focusId = naTarget.id;
        sluitNa();
        const n = r.d.verzending;
        melding(n ? naRegel(n) : UI.opgeslagen, !!(n && n.status === 'mislukt'));
        await laad();
      } catch (e) {
        $('mt-na-fout').textContent = UI.fout_versturen;
      } finally {
        bezig = false;
        knop.disabled = false;
        knop.textContent = UI.na_verstuur;
      }
    }

    // ---- Logboek --------------------------------------------------------------------------------------------
    function logRegel(r) {
      const soort = r.mail && r.mail.soort ? r.mail.soort : 'herinnering';
      const actie = r.actie === 'verstuurd' ? UI['act_verstuurd_' + soort] : UI['act_' + r.actie];
      const det = [];
      if (r.rollenNamen && r.rollenNamen.length) det.push(fmt(UI.det_voor, r.rollenNamen.join(', ')));
      if (r.actie === 'gewijzigd' && r.wijzigingen && r.wijzigingen.length) det.push(fmt(UI.det_gewijzigd, r.wijzigingen.map((k) => UI['veld_' + k] || k).join(', ')));
      if (r.bijlagenToegevoegd && r.bijlagenToegevoegd.length) det.push(fmt(UI.det_bijl_plus, r.bijlagenToegevoegd.join(', ')));
      if (r.bijlagenVerwijderd && r.bijlagenVerwijderd.length) det.push(fmt(UI.det_bijl_min, r.bijlagenVerwijderd.join(', ')));
      if (r.actie === 'verstuurd' && r.mail) det.push(verzendDetail(r.mail));
      if (r.actie === 'nagestuurd') {
        det.push(fmt(UI.det_aan, naNamen({ namen: r.personenNamen, aantal: r.personenAantal })));
        if (r.mail) det.push(naStatus(r.mail));
      }
      return `<tr><td class="mt-nw">${esc(datumTijd(r.tijd))}</td><td>${esc(r.door || '—')}</td><td>${esc(actie || r.actie)} <strong>${esc(r.titel)}</strong> <span class="mt-grijs">(${esc(maandLabel(r.maand))})</span>${det.map((x) => `<div class="mt-grijs">${esc(x)}</div>`).join('')}</td></tr>`;
    }
    async function toonLog() {
      if (!data) await laad();
      if (!data) return;
      maakModals();
      $('mt-log-modal').style.display = 'flex';
      $('mt-log-inhoud').textContent = UI.laden;
      try {
        const res = await fetch(API + '?action=log', { cache: 'no-store', credentials: 'same-origin' });
        if (!res.ok) throw new Error('http');
        const d = await res.json();
        $('mt-log-inhoud').innerHTML = d.log.length
          ? `<table class="mt-logtabel"><thead><tr><th>${esc(UI.log_wanneer)}</th><th>${esc(UI.log_wie)}</th><th>${esc(UI.log_wat)}</th></tr></thead><tbody>${d.log.map(logRegel).join('')}</tbody></table>`
          : `<p class="mt-leeg">${esc(UI.log_leeg)}</p>`;
      } catch (e) {
        $('mt-log-inhoud').innerHTML = `<p class="mt-fout">${esc(UI.log_laadfout)}</p>`;
      }
    }

    $('mt-lijst').addEventListener('click', (e) => {
      if (!data) return;
      if (e.target.closest('button[data-alles]')) {
        const uit = alleOpen();
        data.targets.forEach((t) => { if (uit) open.delete(t.id); else open.add(t.id); });
        eerderOpen = !uit;
        render();
        return;
      }
      const b = e.target.closest('button[data-actie]');
      if (!b) return;
      const t = data.targets.find((x) => x.id === b.dataset.id);
      if (!t) return;
      if (b.dataset.actie === 'bewerk') openForm(t);
      else if (b.dataset.actie === 'verstuur') verstuur(t, b);
      else if (b.dataset.actie === 'nastuur') openNa(t);
      else if (b.dataset.actie === 'verwijder') verwijder(t, b);
    });
    // Het toggle-event borrelt niet op, daarom luisteren we in de vangfase op de lijst. Zo onthouden we open en dicht.
    $('mt-lijst').addEventListener('toggle', (e) => {
      const d = e.target;
      if (!d || !d.classList) return;
      if (d.classList.contains('mt-kaart')) {
        if (d.open) open.add(d.dataset.id); else open.delete(d.dataset.id);
        werkAllesKnop();
      } else if (d.classList.contains('mt-eerder')) {
        eerderOpen = d.open;
      }
    }, true);
    $('mt-btn-nieuw').addEventListener('click', () => { if (data) openForm(null); });
    $('mt-btn-log').addEventListener('click', toonLog);
    window.laadMaandTargets = laad;
  })();
  </script>
</section>
