/* Spreadsheet-lezer voor de bulk-import — zonder externe bibliotheken.
 * Leest in de browser het eerste zichtbare blad van .xlsx/.xlsm (Excel), .ods/.ots (OpenDocument) en .xls (Excel 97-2003, BIFF8)
 * en geeft de cellen terug als gewone tekst. Het bestand verlaat de browser niet; de server krijgt alleen de rijen.
 * Alleen gegevens: formules worden niet doorgerekend (de laatst opgeslagen uitkomst wordt gelezen) en macro's worden nooit uitgevoerd.
 * Veiligheidsgrenzen: bestand ≤ 15 MB, uitgepakt ≤ 96 MB (elk onderdeel ≤ 48 MB), ≤ 5000 gegevensrijen, ≤ 100 kolommen,
 * geen DOCTYPE/ENTITY in de XML. Fouten zijn LeesFout met .code:
 *   leeg | te_groot | te_veel_rijen | versleuteld | onbekend | beschadigd | browser | xls_oud
 * Uitvoer van lees(): { soort, blad, rijen: [[tekst, …], …], nummers: [rijnummer in het bestand, …] } — lege rijen zijn weggelaten,
 * de eerste rij is de kopregel. Datums worden JJJJ-MM-DD (met tijd: JJJJ-MM-DD UU:MM), ja/nee-cellen true/false, getallen zonder ruis.
 */
(function (root) {
  'use strict';
  const MAX_BESTAND = 15 * 1024 * 1024, MAX_ONDERDEEL = 48 * 1024 * 1024, MAX_UITGEPAKT = 96 * 1024 * 1024;
  const MAX_RIJEN = 5000, MAX_KOLOMMEN = 100;
  const NS_TABLE = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0', NS_OFFICE = 'urn:oasis:names:tc:opendocument:xmlns:office:1.0';
  const NS_TEXT = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0', NS_STYLE = 'urn:oasis:names:tc:opendocument:xmlns:style:1.0';

  class LeesFout extends Error { constructor(code) { super(code); this.name = 'LeesFout'; this.code = code; } }
  const fout = code => new LeesFout(code);

  // ---------- gedeelde hulpjes ----------
  const p2 = n => String(n).padStart(2, '0');
  // getal als nette tekst (Excel bewaart soms 17 cijfers: 51.922499999999999 → 51.9225)
  function getal(v) {
    const x = typeof v === 'number' ? v : parseFloat(v);
    if (!isFinite(x)) return String(v).trim();
    if (Number.isInteger(x) && Math.abs(x) < 1e15) return String(x);
    return String(Number(x.toPrecision(15)));
  }
  const FMT_INGEBOUWD = { 14: 'd', 15: 'd', 16: 'd', 17: 'd', 18: 't', 19: 't', 20: 't', 21: 't', 22: 'dt', 27: 'd', 28: 'd', 29: 'd', 30: 'd', 31: 'd', 32: 't', 33: 't', 34: 't', 35: 't', 36: 'd', 45: 't', 46: 't', 47: 't', 50: 'd', 51: 'd', 52: 'd', 53: 'd', 54: 'd', 55: 'd', 56: 'd', 57: 'd', 58: 'd' };
  // 'd' = datum, 't' = tijd, 'dt' = beide, null = gewoon getal
  function fmtSoort(code) {
    if (code == null) return null;
    const c = String(code).replace(/"[^"]*"/g, '').replace(/\\./g, '').replace(/_./g, '').replace(/\*./g, '').replace(/\[(?!h+\]|m+\]|s+\])[^\]]*\]/gi, '');
    const heeftD = /[yd]/i.test(c), heeftT = /[hs]/i.test(c), heeftM = /m/i.test(c);
    if (!heeftD && !heeftT && !heeftM) return null;
    const datum = heeftD || (heeftM && !heeftT);
    return datum && heeftT ? 'dt' : datum ? 'd' : 't';
  }
  function datumTekst(v, soort, d1904) {
    if (!(v >= 0 && v < 2958466)) return getal(v);
    let dagen = Math.floor(v), sec = Math.round((v - dagen) * 86400);
    if (sec >= 86400) { dagen++; sec -= 86400; }
    const tijd = p2(Math.floor(sec / 3600)) + ':' + p2(Math.floor(sec % 3600 / 60)) + (sec % 60 ? ':' + p2(sec % 60) : '');
    if (soort === 't' || (dagen === 0 && !d1904 && sec > 0)) return tijd;
    const basis = d1904 ? Date.UTC(1904, 0, 1) : (dagen < 61 ? Date.UTC(1899, 11, 31) : Date.UTC(1899, 11, 30));
    const dd = new Date(basis + dagen * 86400000);
    const datum = dd.getUTCFullYear() + '-' + p2(dd.getUTCMonth() + 1) + '-' + p2(dd.getUTCDate());
    return sec && soort === 'dt' ? datum + ' ' + tijd : datum;
  }
  const latin1 = b => { let s = ''; for (let i = 0; i < b.length; i++) s += String.fromCharCode(b[i]); return s; };
  const utf16 = b => { let s = ''; for (let i = 0; i + 1 < b.length; i += 2) s += String.fromCharCode(b[i] | (b[i + 1] << 8)); return s; };
  const concat = delen => { let n = 0; for (const d of delen) n += d.length; const u = new Uint8Array(n); let o = 0; for (const d of delen) { u.set(d, o); o += d.length; } return u; };

  function xmlDoc(tekst) {
    if (/<!(DOCTYPE|ENTITY)/i.test(tekst)) throw fout('onbekend');
    const d = new DOMParser().parseFromString(tekst, 'application/xml');
    if (d.getElementsByTagName('parsererror').length) throw fout('beschadigd');
    return d;
  }
  const ns = (el, naam) => el.getElementsByTagNameNS('*', naam);
  const kinderen = (el, naam) => Array.from(el.children).filter(c => c.localName === naam);
  function relId(el) { for (const a of el.attributes) if (a.localName === 'id' && /relationships/.test(a.namespaceURI || '')) return a.value; return null; }
  function kolomNr(ref) { const m = /^([A-Za-z]+)/.exec(ref || ''); if (!m) return -1; let n = 0; for (const ch of m[1].toUpperCase()) n = n * 26 + ch.charCodeAt(0) - 64; return n - 1; }
  function pad(doel, basisDir) {
    if (doel.startsWith('/')) return doel.slice(1);
    const delen = [];
    for (const d of (basisDir + doel).split('/')) { if (d === '..') delen.pop(); else if (d !== '.' && d !== '') delen.push(d); }
    return delen.join('/');
  }
  function lijstNaarRijen(kaart) {   // Map(rijnummer → cellen) → { rijen, nummers }
    const nummers = Array.from(kaart.keys()).sort((a, b) => a - b);
    if (nummers.length > MAX_RIJEN + 1) throw fout('te_veel_rijen');
    const rijen = nummers.map(n => { const c = kaart.get(n), uit = new Array(c.length); for (let i = 0; i < c.length; i++) uit[i] = c[i] == null ? '' : c[i]; return uit; });
    if (!rijen.length) throw fout('leeg');
    return { rijen, nummers };
  }

  // ---------- zip ----------
  async function zipLees(buf) {
    const u8 = new Uint8Array(buf), dv = new DataView(buf);
    let e = -1;
    for (let i = u8.length - 22; i >= Math.max(0, u8.length - 22 - 65535); i--) if (dv.getUint32(i, true) === 0x06054b50) { e = i; break; }
    if (e < 0) throw fout('beschadigd');
    const n = dv.getUint16(e + 10, true); let p = dv.getUint32(e + 16, true);
    if (n === 0xFFFF || p === 0xFFFFFFFF) throw fout('onbekend');
    const dec = new TextDecoder('utf-8'), items = new Map();
    for (let k = 0; k < n; k++) {
      if (p + 46 > u8.length || dv.getUint32(p, true) !== 0x02014b50) throw fout('beschadigd');
      const nl = dv.getUint16(p + 28, true), el = dv.getUint16(p + 30, true), cl = dv.getUint16(p + 32, true);
      if (dv.getUint16(p + 8, true) & 1) throw fout('versleuteld');
      items.set(dec.decode(u8.subarray(p + 46, p + 46 + nl)).replace(/\\/g, '/'), { methode: dv.getUint16(p + 10, true), csize: dv.getUint32(p + 20, true), usize: dv.getUint32(p + 24, true), lho: dv.getUint32(p + 42, true) });
      p += 46 + nl + el + cl;
    }
    return { u8, dv, items, totaal: 0 };
  }
  async function zipBytes(z, naam) {
    const it = z.items.get(naam); if (!it) return null;
    if (it.usize > MAX_ONDERDEEL) throw fout('te_groot');
    const { u8, dv } = z, l = it.lho;
    if (l + 30 > u8.length || dv.getUint32(l, true) !== 0x04034b50) throw fout('beschadigd');
    const start = l + 30 + dv.getUint16(l + 26, true) + dv.getUint16(l + 28, true);
    const raw = u8.subarray(start, start + it.csize);
    if (raw.length !== it.csize) throw fout('beschadigd');
    if (it.methode === 0) { z.totaal += raw.length; if (z.totaal > MAX_UITGEPAKT) throw fout('te_groot'); return raw; }
    if (it.methode !== 8) throw fout('onbekend');
    if (typeof DecompressionStream === 'undefined' || typeof Blob === 'undefined' || !Blob.prototype.stream) throw fout('browser');
    const lezer = new Blob([raw]).stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader();
    const delen = []; let n = 0;
    try {
      for (;;) {
        const { done, value } = await lezer.read();
        if (done) break;
        n += value.length; z.totaal += value.length;
        if (n > MAX_ONDERDEEL || z.totaal > MAX_UITGEPAKT) { await lezer.cancel(); throw fout('te_groot'); }
        delen.push(value);
      }
    } catch (e) { if (e instanceof LeesFout) throw e; throw fout('beschadigd'); }
    return concat(delen);
  }
  const zipTekst = async (z, naam) => { const b = await zipBytes(z, naam); return b === null ? null : new TextDecoder('utf-8').decode(b); };

  // ---------- xlsx ----------
  function xlsxTekst(el) {   // gewone en rijke tekst, zonder fonetische hulp (rPh)
    let s = '';
    for (const c of el.children) {
      if (c.localName === 't') s += c.textContent;
      else if (c.localName === 'r') for (const t of c.children) if (t.localName === 't') s += t.textContent;
    }
    return s;
  }
  async function leesXlsx(z) {
    if (z.items.has('xl/workbook.bin')) throw fout('onbekend');   // .xlsb
    let wbPad = 'xl/workbook.xml';
    const r0 = await zipTekst(z, '_rels/.rels');
    if (r0) for (const r of ns(xmlDoc(r0), 'Relationship')) if (/officeDocument$/.test(r.getAttribute('Type') || '')) { wbPad = pad(r.getAttribute('Target') || '', ''); break; }
    const wbTxt = await zipTekst(z, wbPad);
    if (wbTxt === null) throw fout('onbekend');
    const dir = wbPad.includes('/') ? wbPad.slice(0, wbPad.lastIndexOf('/') + 1) : '', basis = wbPad.slice(dir.length);
    const wb = xmlDoc(wbTxt), wp = ns(wb, 'workbookPr')[0], d1904 = !!wp && /^(1|true)$/i.test(wp.getAttribute('date1904') || '');
    const relTxt = await zipTekst(z, dir + '_rels/' + basis + '.rels'), rels = new Map();
    if (relTxt) for (const r of ns(xmlDoc(relTxt), 'Relationship')) rels.set(r.getAttribute('Id'), { doel: r.getAttribute('Target') || '', type: r.getAttribute('Type') || '' });
    let blad = null, zichtbaar = 0;
    for (const s of ns(wb, 'sheet')) {
      const st = s.getAttribute('state'); if (st === 'hidden' || st === 'veryHidden') continue;
      const rel = rels.get(relId(s)); if (!rel || !/\/worksheet$/.test(rel.type)) continue;
      zichtbaar++;
      if (!blad) blad = { naam: s.getAttribute('name') || '', pad: pad(rel.doel, dir) };
    }
    if (!blad) throw fout('leeg');
    const vind = (eind, standaard) => { for (const r of rels.values()) if (new RegExp('/' + eind + '$').test(r.type)) return pad(r.doel, dir); return standaard; };
    const sstTxt = await zipTekst(z, vind('sharedStrings', dir + 'sharedStrings.xml')), sst = [];
    if (sstTxt) for (const si of kinderen(xmlDoc(sstTxt).documentElement, 'si')) sst.push(xlsxTekst(si));
    const stTxt = await zipTekst(z, vind('styles', dir + 'styles.xml')), xfSoort = [];
    if (stTxt) {
      const st = xmlDoc(stTxt), fm = new Map();
      for (const nf of ns(st, 'numFmt')) fm.set(+nf.getAttribute('numFmtId'), nf.getAttribute('formatCode'));
      const cx = ns(st, 'cellXfs')[0];
      if (cx) for (const xf of kinderen(cx, 'xf')) { const id = +xf.getAttribute('numFmtId') || 0; xfSoort.push(fm.has(id) ? fmtSoort(fm.get(id)) : (FMT_INGEBOUWD[id] || null)); }
    }
    const shTxt = await zipTekst(z, blad.pad);
    if (shTxt === null) throw fout('beschadigd');
    const data = ns(xmlDoc(shTxt), 'sheetData')[0];
    if (!data) throw fout('leeg');
    const cel = c => {
      const t = c.getAttribute('t') || 'n'; let v = null, is = null;
      for (const k of c.children) { if (k.localName === 'v') v = k.textContent; else if (k.localName === 'is') is = k; }
      switch (t) {
        case 's': return v === null ? '' : (sst[+v] === undefined ? '' : sst[+v]);
        case 'str': return v === null ? '' : v;
        case 'inlineStr': return is ? xlsxTekst(is) : (v === null ? '' : v);
        case 'b': return v === null ? '' : (v === '1' || v === 'true' ? 'true' : 'false');
        case 'e': return '';
        case 'd': { if (!v) return ''; const m = /^(\d{4}-\d{2}-\d{2})(?:T(\d{2}):(\d{2})(?::(\d{2}))?)?/.exec(v); return !m ? v : (m[2] && (m[2] !== '00' || m[3] !== '00') ? m[1] + ' ' + m[2] + ':' + m[3] : m[1]); }
        default: {
          if (v === null || v.trim() === '') return '';
          const x = parseFloat(v); if (!isFinite(x)) return v;
          const soort = xfSoort[+c.getAttribute('s') || 0];
          return soort ? datumTekst(x, soort, d1904) : getal(x);
        }
      }
    };
    const kaart = new Map(); let auto = 0;
    for (const row of data.children) {
      if (row.localName !== 'row') continue;
      const rn = +row.getAttribute('r') || auto + 1; auto = rn;
      const cellen = []; let ac = -1;
      for (const c of row.children) {
        if (c.localName !== 'c') continue;
        const col = c.getAttribute('r') ? kolomNr(c.getAttribute('r')) : ac + 1; ac = col;
        if (col < 0 || col >= MAX_KOLOMMEN) continue;
        const w = cel(c); if (w !== '') cellen[col] = w;
      }
      if (cellen.length) kaart.set(rn, cellen);
    }
    return Object.assign({ soort: 'xlsx', blad: blad.naam, bladen: zichtbaar }, lijstNaarRijen(kaart));
  }

  // ---------- ods / ots ----------
  function odsTekst(el) {
    let s = '';
    for (const n of el.childNodes) {
      if (n.nodeType === 3) s += n.data;
      else if (n.nodeType === 1) {
        if (n.namespaceURI === NS_TEXT) {
          if (n.localName === 's') { s += ' '.repeat(Math.min(+n.getAttributeNS(NS_TEXT, 'c') || 1, 1000)); continue; }
          if (n.localName === 'tab') { s += '\t'; continue; }
          if (n.localName === 'line-break') { s += '\n'; continue; }
        }
        s += odsTekst(n);
      }
    }
    return s;
  }
  function odsCel(c) {
    const t = c.getAttributeNS(NS_OFFICE, 'value-type');
    if (!t) return '';
    const tekstvak = () => Array.from(c.children).filter(p => p.namespaceURI === NS_TEXT && p.localName === 'p').map(odsTekst).join('\n');
    switch (t) {
      case 'float': case 'percentage': case 'currency': { const v = c.getAttributeNS(NS_OFFICE, 'value'); return v === '' ? '' : getal(v); }
      case 'boolean': return c.getAttributeNS(NS_OFFICE, 'boolean-value') === 'true' ? 'true' : 'false';
      case 'date': {
        const v = c.getAttributeNS(NS_OFFICE, 'date-value'), m = /^(\d{4}-\d{2}-\d{2})(?:T(\d{2}):(\d{2})(?::(\d{2}))?)?/.exec(v);
        if (!m) return v;
        return m[2] && (m[2] !== '00' || m[3] !== '00' || (m[4] && m[4] !== '00')) ? m[1] + ' ' + m[2] + ':' + m[3] + (m[4] && m[4] !== '00' ? ':' + m[4] : '') : m[1];
      }
      case 'time': { const m = /^PT(\d+)H(\d+)M(?:(\d+)(?:\.\d+)?S)?$/.exec(c.getAttributeNS(NS_OFFICE, 'time-value') || ''); return m ? p2(m[1]) + ':' + m[2] + (m[3] && m[3] !== '0' && m[3] !== '00' ? ':' + p2(m[3]) : '') : ''; }
      case 'string': return c.hasAttributeNS(NS_OFFICE, 'string-value') ? c.getAttributeNS(NS_OFFICE, 'string-value') : tekstvak();
      default: return tekstvak();
    }
  }
  async function leesOds(z) {
    const man = await zipTekst(z, 'META-INF/manifest.xml');
    if (man && /encryption-data/.test(man)) throw fout('versleuteld');
    const ct = await zipTekst(z, 'content.xml');
    if (ct === null) throw fout('onbekend');
    const doc = xmlDoc(ct), sp = doc.getElementsByTagNameNS(NS_OFFICE, 'spreadsheet')[0];
    if (!sp) throw fout('onbekend');
    const verborgen = new Set();
    for (const st of doc.getElementsByTagNameNS(NS_STYLE, 'style')) {
      if (st.getAttributeNS(NS_STYLE, 'family') !== 'table') continue;
      const tp = st.getElementsByTagNameNS(NS_STYLE, 'table-properties')[0];
      if (tp && tp.getAttributeNS(NS_TABLE, 'display') === 'false') verborgen.add(st.getAttributeNS(NS_STYLE, 'name'));
    }
    let tabel = null, zichtbaar = 0;
    for (const t of sp.children) if (t.namespaceURI === NS_TABLE && t.localName === 'table' && !verborgen.has(t.getAttributeNS(NS_TABLE, 'style-name'))) { zichtbaar++; if (!tabel) tabel = t; }
    if (!tabel) throw fout('leeg');
    const rijEls = [];
    (function verzamel(el) {
      for (const k of el.children) {
        if (k.namespaceURI !== NS_TABLE) continue;
        if (k.localName === 'table-row') rijEls.push(k);
        else if (k.localName === 'table-header-rows' || k.localName === 'table-rows' || k.localName === 'table-row-group') verzamel(k);
      }
    })(tabel);
    const kaart = new Map(); let rn = 0;
    for (const row of rijEls) {
      const herh = Math.max(1, +row.getAttributeNS(NS_TABLE, 'number-rows-repeated') || 1);
      const cellen = []; let col = 0;
      for (const c of row.children) {
        if (c.namespaceURI !== NS_TABLE || (c.localName !== 'table-cell' && c.localName !== 'covered-table-cell')) continue;
        const kh = Math.max(1, +c.getAttributeNS(NS_TABLE, 'number-columns-repeated') || 1);
        const w = c.localName === 'table-cell' ? odsCel(c) : '';
        if (w !== '') for (let i = 0; i < kh && col + i < MAX_KOLOMMEN; i++) cellen[col + i] = w;
        col += kh;
      }
      if (cellen.length) for (let r = 0; r < herh; r++) { kaart.set(rn + 1 + r, cellen); if (kaart.size > MAX_RIJEN + 1) throw fout('te_veel_rijen'); }
      rn += herh;
    }
    return Object.assign({ soort: 'ods', blad: tabel.getAttributeNS(NS_TABLE, 'name') || '', bladen: zichtbaar }, lijstNaarRijen(kaart));
  }

  // ---------- xls (BIFF8 in een OLE2-container) ----------
  function cfbStroom(buf) {
    const u = new Uint8Array(buf), dv = new DataView(buf);
    const sh = dv.getUint16(30, true); if (sh !== 9 && sh !== 12) throw fout('beschadigd');
    const ss = 1 << sh, mss = 1 << dv.getUint16(32, true), dirStart = dv.getUint32(48, true), grens = dv.getUint32(56, true);
    const mfStart = dv.getUint32(60, true), difStart = dv.getUint32(68, true), nDif = dv.getUint32(72, true), EIND = 0xFFFFFFFA;
    const sec = s => { const o = (s + 1) * ss; if (o >= u.length) throw fout('beschadigd'); return u.subarray(o, Math.min(o + ss, u.length)); };
    const u32s = b => { const d = new DataView(b.buffer, b.byteOffset, b.byteLength), r = []; for (let i = 0; i + 4 <= b.length; i += 4) r.push(d.getUint32(i, true)); return r; };
    const fatSecs = [];
    for (let i = 0; i < 109; i++) { const s = dv.getUint32(76 + i * 4, true); if (s < EIND) fatSecs.push(s); }
    for (let d = difStart, k = 0; k < nDif && d < EIND; k++) { const w = u32s(sec(d)); for (let i = 0; i < w.length - 1; i++) if (w[i] < EIND) fatSecs.push(w[i]); d = w[w.length - 1]; }
    const fat = []; for (const s of fatSecs) for (const w of u32s(sec(s))) fat.push(w);
    const ketting = (start, tabel) => { const uit = []; let s = start; while (s < EIND) { if (uit.length > 1e6 || tabel[s] === undefined) throw fout('beschadigd'); uit.push(s); s = tabel[s]; } return uit; };
    const lees = (start, n) => { const b = concat(ketting(start, fat).map(sec)); return n === undefined ? b : b.subarray(0, n); };
    const dir = lees(dirStart), dd = new DataView(dir.buffer, dir.byteOffset, dir.byteLength), items = [];
    for (let o = 0; o + 128 <= dir.length; o += 128) {
      const nl = dd.getUint16(o + 64, true);
      items.push({ naam: utf16(dir.subarray(o, o + Math.max(0, nl - 2))), type: dir[o + 66], start: dd.getUint32(o + 116, true), grootte: dd.getUint32(o + 120, true) });
    }
    const vind = naam => items.find(i => i.type === 2 && i.naam.toLowerCase() === naam);
    if (vind('encryptedpackage')) throw fout('versleuteld');
    const wbItem = vind('workbook'), oud = vind('book');
    if (!wbItem) throw fout(oud ? 'xls_oud' : 'onbekend');
    if (wbItem.grootte >= grens) return lees(wbItem.start, wbItem.grootte);
    const root = items[0], miniStroom = lees(root.start, root.grootte), mini = u32s(lees(mfStart));
    return concat(ketting(wbItem.start, mini).map(s => miniStroom.subarray(s * mss, s * mss + mss))).subarray(0, wbItem.grootte);
  }
  function biffRk(v) {
    let x;
    if (v & 2) x = v >> 2;
    else { const b = new DataView(new ArrayBuffer(8)); b.setUint32(4, v & 0xFFFFFFFC, true); x = b.getFloat64(0, true); }
    return (v & 1) ? x / 100 : x;
  }
  function biffSst(segs, aantal) {
    const uit = []; let si = 0, off = 0;
    const nodig = () => { while (si < segs.length && off >= segs[si].length) { si++; off = 0; } if (si >= segs.length) throw fout('beschadigd'); };
    const u8 = () => { nodig(); return segs[si][off++]; };
    const u16 = () => u8() | (u8() << 8), u32 = () => (u16() | (u16() << 16)) >>> 0;
    const sla = n => { while (n > 0) { nodig(); const k = Math.min(n, segs[si].length - off); off += k; n -= k; } };
    for (let k = 0; k < aantal; k++) {
      const cch = u16(), fl = u8(); let rijk = 0, ext = 0;
      if (fl & 8) rijk = u16();
      if (fl & 4) ext = u32();
      let breed = fl & 1, tekst = '', rest = cch;
      while (rest > 0) {
        if (si >= segs.length) throw fout('beschadigd');
        if (off >= segs[si].length) { si++; off = 0; if (si >= segs.length) throw fout('beschadigd'); breed = segs[si][off++] & 1; continue; }
        const per = breed ? 2 : 1, neem = Math.min(rest, Math.floor((segs[si].length - off) / per));
        if (neem === 0) throw fout('beschadigd');
        const stuk = segs[si].subarray(off, off + neem * per);
        tekst += breed ? utf16(stuk) : latin1(stuk); off += neem * per; rest -= neem;
      }
      sla(rijk * 4 + ext); uit.push(tekst);
    }
    return uit;
  }
  function leesXls(buf) {
    const s = cfbStroom(buf), dv = new DataView(s.buffer, s.byteOffset, s.byteLength);
    if (s.length < 8 || dv.getUint16(0, true) !== 0x0809) throw fout('onbekend');
    if (dv.getUint16(4, true) !== 0x0600) throw fout('xls_oud');
    const tekstAt = (o, lenBytes) => {   // BIFF8-tekst: lengte (1 of 2 bytes), vlaggen, tekens
      const cch = lenBytes === 1 ? s[o] : dv.getUint16(o, true); o += lenBytes;
      const breed = s[o++] & 1, n = cch * (breed ? 2 : 1);
      return breed ? utf16(s.subarray(o, o + n)) : latin1(s.subarray(o, o + n));
    };
    let sst = [], d1904 = false, p = 0; const fmt = new Map(), xf = [], bladen = [];
    for (; p + 4 <= s.length;) {   // werkmap-deel
      const t = dv.getUint16(p, true), len = dv.getUint16(p + 2, true), d0 = p + 4;
      if (d0 + len > s.length) break;
      p = d0 + len;
      if (t === 0x002F) throw fout('versleuteld');
      else if (t === 0x0022) d1904 = dv.getUint16(d0, true) === 1;
      else if (t === 0x0085) bladen.push({ pos: dv.getUint32(d0, true), staat: s[d0 + 4], type: s[d0 + 5], naam: tekstAt(d0 + 6, 1) });
      else if (t === 0x041E) fmt.set(dv.getUint16(d0, true), tekstAt(d0 + 2, 2));
      else if (t === 0x00E0) xf.push(dv.getUint16(d0 + 2, true));
      else if (t === 0x00FC) {
        const segs = [s.subarray(d0 + 8, d0 + len)];
        while (p + 4 <= s.length && dv.getUint16(p, true) === 0x003C) { const l2 = dv.getUint16(p + 2, true); segs.push(s.subarray(p + 4, p + 4 + l2)); p += 4 + l2; }
        sst = biffSst(segs, dv.getUint32(d0 + 4, true));
      } else if (t === 0x000A) break;
    }
    const blad = bladen.find(b => b.type === 0 && b.staat === 0);
    if (!blad) throw fout('leeg');
    const soortVan = ixfe => { const f = xf[ixfe]; return f === undefined ? null : (fmt.has(f) ? fmtSoort(fmt.get(f)) : (FMT_INGEBOUWD[f] || null)); };
    const kaart = new Map(); let wachtOpTekst = null, diepte = 0;
    const zet = (r, c, w) => { if (w === '' || c >= MAX_KOLOMMEN) return; let rij = kaart.get(r + 1); if (!rij) { rij = []; kaart.set(r + 1, rij); } rij[c] = w; };
    const getalCel = (r, c, ixfe, x) => { const sd = soortVan(ixfe); zet(r, c, sd ? datumTekst(x, sd, d1904) : getal(x)); };
    for (p = blad.pos; p + 4 <= s.length;) {
      const t = dv.getUint16(p, true), len = dv.getUint16(p + 2, true), d0 = p + 4;
      if (d0 + len > s.length) break;
      p = d0 + len;
      if (t === 0x0809) { diepte++; continue; }
      if (t === 0x000A) { if (--diepte <= 0) break; continue; }
      if (diepte !== 1) continue;   // alleen het werkblad zelf, geen ingebedde grafieken e.d.
      const r = len >= 2 ? dv.getUint16(d0, true) : 0, c = len >= 4 ? dv.getUint16(d0 + 2, true) : 0, ixfe = len >= 6 ? dv.getUint16(d0 + 4, true) : 0;
      if (t === 0x00FD) zet(r, c, sst[dv.getUint32(d0 + 6, true)] || '');
      else if (t === 0x0204) zet(r, c, tekstAt(d0 + 6, 2));
      else if (t === 0x0203) getalCel(r, c, ixfe, dv.getFloat64(d0 + 6, true));
      else if (t === 0x027E) getalCel(r, c, ixfe, biffRk(dv.getUint32(d0 + 6, true)));
      else if (t === 0x00BD) { const n = (len - 6) / 6; for (let k = 0; k < n; k++) getalCel(r, c + k, dv.getUint16(d0 + 4 + k * 6, true), biffRk(dv.getUint32(d0 + 6 + k * 6, true))); }
      else if (t === 0x0205) zet(r, c, s[d0 + 7] ? '' : (s[d0 + 6] ? 'true' : 'false'));
      else if (t === 0x0006) {
        if (s[d0 + 12] === 0xFF && s[d0 + 13] === 0xFF) {
          const k = s[d0 + 6];
          if (k === 0) wachtOpTekst = [r, c]; else if (k === 1) zet(r, c, s[d0 + 8] ? 'true' : 'false');
        } else getalCel(r, c, ixfe, dv.getFloat64(d0 + 6, true));
      } else if (t === 0x0207 && wachtOpTekst) { zet(wachtOpTekst[0], wachtOpTekst[1], tekstAt(d0, 2)); wachtOpTekst = null; }
    }
    return Object.assign({ soort: 'xls', blad: blad.naam, bladen: bladen.filter(b => b.type === 0 && b.staat === 0).length }, lijstNaarRijen(kaart));
  }

  // ---------- ingang ----------
  // 'zip' | 'cfb' | 'tekst' | 'markup' (html/xml) | 'binair' | 'leeg'
  function detect(buf) {
    const u = new Uint8Array(buf);
    if (!u.length) return 'leeg';
    if (u.length >= 4 && u[0] === 0x50 && u[1] === 0x4B && (u[2] === 3 || u[2] === 5)) return 'zip';
    if (u.length >= 8 && u[0] === 0xD0 && u[1] === 0xCF && u[2] === 0x11 && u[3] === 0xE0 && u[4] === 0xA1 && u[5] === 0xB1 && u[6] === 0x1A && u[7] === 0xE1) return 'cfb';
    const kop = u.subarray(0, 4096);
    for (let i = 0; i < kop.length; i++) if (kop[i] === 0) return 'binair';
    for (let i = 0; i < kop.length; i++) { const b = kop[i]; if (b === 0x20 || b === 9 || b === 10 || b === 13 || (i === 0 && b === 0xEF)) continue; return b === 0x3C ? 'markup' : 'tekst'; }
    return 'tekst';
  }
  async function lees(bron) {
    const buf = bron instanceof ArrayBuffer ? bron : await bron.arrayBuffer();
    if (!buf.byteLength) throw fout('leeg');
    if (buf.byteLength > MAX_BESTAND) throw fout('te_groot');
    const soort = detect(buf);
    if (soort === 'zip') {
      const z = await zipLees(buf);
      return z.items.has('content.xml') && z.items.has('mimetype') ? leesOds(z) : leesXlsx(z);
    }
    if (soort === 'cfb') return leesXls(buf);
    throw fout('onbekend');
  }
  // rijen → objecten met de kopregel als sleutels (net als PapaParse met header: true); _rij = rijnummer in het bestand
  function naarObjecten(res) {
    const kop = res.rijen[0], kolommen = [];
    kop.forEach((h, i) => { const k = String(h == null ? '' : h).trim(); if (k) kolommen.push([i, k]); });
    const rijen = res.rijen.slice(1).map((r, j) => { const o = Object.create(null); o._rij = res.nummers[j + 1]; for (const [i, k] of kolommen) o[k] = r[i] === undefined ? '' : r[i]; return o; });
    return { kolommen: kolommen.map(x => x[1]), rijen };
  }
  root.SpreadsheetReader = { lees, detect, naarObjecten, LeesFout, MAX_RIJEN, MAX_KOLOMMEN, MAX_BESTAND, extensies: /\.(xlsx|xlsm|xls|ods|ots)$/i };
})(typeof window !== 'undefined' ? window : globalThis);
