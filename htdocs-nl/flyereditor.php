<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_flyer.php';
require_once __DIR__ . '/lib_modules.php';
if (!isset($_GET['gast'])) module_bewaak_pagina('campagnes'); // Bewaker: staat het onderdeel uit (IT-Instellingen), dan opent deze pagina niet.
// Gastmodus: geen sessie nodig. Zonder geldige link een neutrale foutpagina, zonder te verklappen waarom (onbekend, verlopen of ingetrokken).
$gastToken = '';
if (isset($_GET['gast'])) {
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    [$gastRec, $gastCode] = module_aan('campagnes') ? flyer_gast_controle((string)$_GET['gast']) : [null, 403]; // Staat Campagnes uit, dan werken ook de gastlinks niet: een gast ziet dezelfde neutrale melding als bij een ongeldige link, en de link wordt niet eens meegeteld.
    if (!$gastRec) {
        http_response_code($gastCode === 429 ? 429 : 403);
?><!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta name="robots" content="noindex, nofollow" />
<title>Gastlink niet geldig</title>
<link rel="stylesheet" href="style.css.php" />
</head>
<body>
<div class="container" style="max-width:560px; margin-top:60px;">
  <h2>Gastlink niet geldig</h2>
  <p><?= $gastCode === 429 ? 'Te veel pogingen. Probeer het over een kwartier opnieuw.' : 'Deze link werkt niet (meer). Hij kan verlopen of ingetrokken zijn, of er zit een typefout in. Vraag degene die je de link gaf om een nieuwe.' ?></p>
</div>
</body>
</html>
<?php
        exit;
    }
    flyer_gast_gebruikt($gastRec['id']);
    $gastToken = (string)$_GET['gast'];
} elseif (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$magGasten = $gastToken === '' && flyer_gast_mag_aanmaken();
$gastAlles = $magGasten && flyer_gast_mag_beheren();
// Zinnen van de 6e Traditie en de adressen van de hulpmiddelen (aan te passen in district.php: FLYER_TRADITIEZINNEN, PRINT_READY_URL, DRUKWERK_CHECKER_URL, FOTO_ANONYMIZER_URL).
$zinnen = include __DIR__ . '/flyer_zinnen.php';
if (defined('FLYER_TRADITIEZINNEN') && is_array(FLYER_TRADITIEZINNEN)) {
    foreach (FLYER_TRADITIEZINNEN as $code => $z) {
        $code = preg_replace('/[^a-zA-Z\-]/', '', (string)$code);
        if ($code !== '' && is_array($z) && trim((string)($z['zin'] ?? '')) !== '') $zinnen[$code] = ['naam' => (string)($z['naam'] ?? $code), 'zin' => trim((string)$z['zin'])];
    }
}
$https = function ($const, $standaard) { return defined($const) && preg_match('#^https://#i', (string)constant($const)) ? constant($const) : $standaard; };
$links = [
    'printReady' => $https('PRINT_READY_URL', 'https://github.com/picazuid-pilot/Print-Ready-Maker.py'),
    'checker' => $https('DRUKWERK_CHECKER_URL', 'https://github.com/picazuid-pilot/CA-Drukwerk-Checker'),
    'anonymizer' => $https('FOTO_ANONYMIZER_URL', 'https://picazuid-pilot.github.io/face-anonymizer/'),
];
$autoSleutel = $gastToken !== '' ? 'fe_auto_v1_g' . substr(hash('sha256', $gastToken), 0, 8) : 'fe_auto_v1_' . substr(md5((string)($_SESSION['user_id'] ?? '')), 0, 8);
$json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;
?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<?php if ($gastToken !== ''): ?><meta name="robots" content="noindex, nofollow" />
<meta name="referrer" content="no-referrer" />
<?php endif; ?>
<title>Flyer-editor — <?= htmlspecialchars(DISTRICT_NAME) ?></title>
<link rel="stylesheet" href="style.css.php" />
<link rel="stylesheet" href="vendor/fonts/fonts.css" />
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:ital,wght@0,400;0,600;0,700;1,400;1,700&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Open+Sans+Condensed:ital,wght@0,300;0,700;1,300&display=swap" rel="stylesheet">
<style>
  .fe-wrap { display:grid; grid-template-columns: 276px minmax(320px, 1fr) 276px; gap:12px; align-items:start; }
  @media (max-width: 1150px) { .fe-wrap { grid-template-columns: 1fr; } }
  .fe-paneel { background:#fff; border:1px solid var(--border); border-radius:10px; padding:12px; }
  .fe-tabs { display:flex; gap:4px; margin-bottom:10px; flex-wrap:wrap; }
  .fe-tabs button { padding:7px 10px; }
  .fe-tabs button.actief { background:var(--primary); color:#fff; }
  .fe-knoppen { display:grid; grid-template-columns:1fr 1fr; gap:6px; }
  .fe-knoppen button, .fe-knoppen label.fe-knop { text-align:left; padding:9px 10px; }
  label.fe-knop { margin:0; display:block; background:var(--white); color:var(--primary); border:1px solid var(--primary-light-50); border-radius:7px; font-size:13.5px; font-weight:600; cursor:pointer; box-sizing:border-box; }
  .fe-balk { display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; margin-bottom:10px; }
  .fe-balk .fe-veld { margin:0; }
  .fe-balk label { margin:0 0 2px; }
  .fe-veld { margin-bottom:9px; }
  .fe-veld > label { display:block; font-size:12px; color:var(--grey); margin:0 0 3px; }
  .fe-rij { display:flex; gap:6px; align-items:center; flex-wrap:wrap; }
  .fe-rij button { padding:6px 9px; }
  .fe-rij button.aan { background:var(--primary); color:#fff; }
  .fe-bord { background:#dfe5e3; border:1px solid var(--border); border-radius:10px; overflow:auto; height:calc(100vh - 250px); min-height:520px; display:flex; }
  #fe-stage { margin:auto; flex:none; }
  .fe-eig input[type=number], .fe-balk input[type=number] { width:78px; }
  .fe-eig input[type=color], .fe-balk input[type=color] { width:44px; height:34px; padding:2px; cursor:pointer; }
  .fe-eig input[type=range] { padding:0; }
  .fe-eig input[type=checkbox], .fe-balk input[type=checkbox] { width:auto; }
  .fe-eig textarea { min-height:90px; font-family:inherit; }
  .fe-sw { display:flex; gap:4px; margin-top:4px; flex-wrap:wrap; }
  .fe-sw button { width:20px; height:20px; padding:0; border-radius:50%; border:1px solid #9aa3a0; cursor:pointer; }
  .fe-logogrid { display:grid; grid-template-columns:1fr 1fr; gap:6px; max-height:360px; overflow:auto; margin-top:8px; }
  .fe-logogrid button { padding:5px; text-align:center; cursor:grab; }
  .fe-logogrid span { display:block; background:#9aa3a0; border-radius:4px; padding:4px; }
  .fe-logogrid img { max-width:100%; height:54px; object-fit:contain; display:block; margin:0 auto; }
  .fe-fotogrid { display:grid; grid-template-columns:repeat(3, 1fr); gap:5px; max-height:330px; overflow:auto; margin-top:8px; }
  .fe-fotogrid button { padding:0; line-height:0; overflow:hidden; border:2px solid transparent; border-radius:5px; cursor:grab; }
  .fe-fotogrid button:hover, .fe-fotogrid button:focus-visible { border-color:var(--primary); }
  .fe-fotogrid img { width:100%; height:78px; object-fit:cover; display:block; background:#dfe4e2; }
  .fe-zin { border:1px dashed var(--primary); border-radius:8px; padding:10px; cursor:grab; background:var(--primary-light-95, #f4faf8); font-size:13px; line-height:1.4; margin:8px 0; }
  .fe-hint { font-size:12px; color:var(--grey); line-height:1.45; }
  .fe-melding { border-radius:8px; padding:10px 12px; font-size:13px; margin-bottom:10px; line-height:1.5; }
  .fe-melding.info { background:#eef6f4; border:1px solid #cfe3de; }
  .fe-melding.ok { background:#eaf6ee; border:1px solid #bfe0c9; }
  .fe-melding.fout { background:#fdeeee; border:1px solid #f0c4c4; }
  .fe-melding a { color:var(--primary); font-weight:600; }
  .fe-dropmarkering { outline:3px dashed var(--primary); outline-offset:-6px; }
  .fe-kbd { font-size:11.5px; color:var(--grey); margin-top:8px; line-height:1.6; }
  .fe-inl { margin:0; display:flex; gap:5px; align-items:center; font-size:13px; }
  .fe-mini { flex:1; min-width:70px; }
  .fe-mini label { display:block; font-size:11.5px; color:var(--grey); margin:0 0 2px; }
  .fe-mini input[type=number] { width:100%; box-sizing:border-box; }
  .fe-lagen { margin:8px 0; display:flex; flex-direction:column; gap:3px; max-height:300px; overflow:auto; }
  .fe-laag { display:flex; align-items:center; gap:6px; padding:4px 6px; border:1px solid var(--border); border-radius:6px; background:#fff; font-size:13px; cursor:grab; user-select:none; }
  .fe-laag.actief { background:var(--primary-light-95, #eef6f4); border-color:var(--primary); }
  .fe-laag.sleep-boven { box-shadow:0 -2px 0 var(--primary); }
  .fe-laag.sleep-onder { box-shadow:0 2px 0 var(--primary); }
  .fe-licoon { width:22px; text-align:center; flex:none; color:var(--grey); font-size:12px; }
  .fe-lnaam { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .fe-laag button { padding:1px 6px; font-size:11px; line-height:1.5; }
  .fe-gastrij { display:flex; gap:10px; align-items:center; justify-content:space-between; padding:8px 2px; border-bottom:1px solid var(--border, #d9dedc); }
  .fe-gastinfo { flex:1; min-width:0; }
  .fe-gastinfo .fe-hint { margin:2px 0 0; }
  .fe-badge { display:inline-block; font-size:11px; padding:1px 8px; border-radius:10px; background:#e1f0ea; color:#0b4a3f; margin-left:6px; }
  .fe-badge.verlopen { background:#ececec; color:#555; }
  .fe-badge.ingetrokken { background:#fde8e8; color:#9b1c1c; }
</style>
</head>
<body>
<?php if ($gastToken === ''): include __DIR__ . '/partials/topbar.php'; else: ?>
<div class="topbar">
  <div class="brand">🎨 Flyer-editor <span class="district">— <?= htmlspecialchars(DISTRICT_NAME) ?></span></div>
  <nav><span style="background:#fff3; border-radius:10px; padding:2px 10px; font-size:13px;">Gast</span></nav>
</div>
<?php endif; ?>

<div class="container" style="max-width:1620px;">
  <div class="toolbar" style="flex-wrap:wrap; gap:8px;">
    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
      <?php if ($gastToken === ''): ?><a href="locaties.php?tab=campagnes" class="secondary" style="padding:8px 12px; border-radius:6px; text-decoration:none;">← Campagnes</a><?php endif; ?>
      <?php if ($gastToken === ''): ?><strong style="font-size:18px;">🎨 Flyer-editor</strong><?php endif; ?>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
      <?php if ($magGasten): ?><button class="secondary" id="fe-gast-open" title="Maak een link waarmee iemand buiten het comité de editor kan gebruiken">🔗 Gastlink</button><?php endif; ?>
      <select id="fe-nieuw" style="width:auto;" title="Begin opnieuw met een nieuwe flyer">
        <option value="">Nieuwe flyer…</option>
        <option value="basis">Basis-flyer (voorbeeld)</option>
        <option value="leeg">Leeg vel</option>
      </select>
      <button class="secondary" id="fe-undo" title="Ctrl+Z">↶ Ongedaan</button>
      <button class="secondary" id="fe-redo" title="Ctrl+Y">↷ Opnieuw</button>
      <button class="primary" id="fe-png" title="Download als PNG (300 dpi bij drukformaten)">⬇ PNG</button>
      <button class="primary" id="fe-pdf" title="Download als PDF (één pagina, 300 dpi)">⬇ PDF</button>
    </div>
  </div>
  <?php if ($gastToken !== ''): ?><div class="fe-melding info" id="fe-gast-banner"><b>Je werkt als gast</b> — Je ontwerp blijft alleen in deze browser staan; er wordt niets op de server van het portaal bewaard. Download je flyer als PNG of PDF en stuur die door naar degene die je deze link gaf.</div><?php endif; ?>
  <div id="fe-melding"></div>

  <div class="fe-wrap">
    <!-- Links: toevoegen, logo's, zin van de 6e Traditie -->
    <div>
    <div class="fe-paneel">
      <div class="fe-tabs">
        <button class="secondary actief" data-tab="toevoegen">Toevoegen</button>
        <button class="secondary" data-tab="logos">Logo's</button>
        <button class="secondary" data-tab="fotos">Foto's</button>
        <button class="secondary" data-tab="fonts">Lettertypen</button>
        <button class="secondary" data-tab="zin">6e Traditie</button>
      </div>

      <!-- Eén bestandskiezer buiten de tabbladen; de knop in Toevoegen en die in het Foto-tabblad openen dezelfde kiezer. -->
      <input type="file" id="fe-bestand" accept="image/png,image/jpeg,image/webp,image/gif" multiple style="display:none;" />

      <div id="fe-tab-toevoegen">
        <div class="fe-knoppen">
          <button class="secondary" id="fe-add-titel">Aa Titel</button>
          <button class="secondary" id="fe-add-tekst">¶ Tekst</button>
          <button class="secondary" id="fe-add-rect">▭ Vierkant</button>
          <button class="secondary" id="fe-add-ellipse">◯ Cirkel</button>
          <button class="secondary" id="fe-add-lijn">— Lijn</button>
          <label class="fe-knop" for="fe-bestand">🖼 Eigen foto</label>
        </div>
        <p class="fe-hint" style="margin-top:12px;">Sleep afbeeldingen vanaf je computer op de flyer, of plak een screenshot (Ctrl+V). Foto's en logo's kun je daarna verplaatsen, vergroten en draaien.</p>
        <p class="fe-hint">Staan er herkenbare gezichten op een foto? Maak ze eerst onherkenbaar (Traditie 12): <a href="<?= htmlspecialchars($links['anonymizer']) ?>" target="_blank" rel="noopener noreferrer">📷 Foto Anonymizer</a></p>
      </div>

      <div id="fe-tab-logos" style="display:none;">
        <p class="fe-hint" style="margin-top:0;">De officiële C.A.-logo's uit de logo-finder. Klik op een logo of sleep het op de flyer.</p>
        <div class="fe-veld"><label for="fe-logo-taal">Taal</label><select id="fe-logo-taal"></select></div>
        <div class="fe-rij" style="gap:6px; margin-bottom:6px;">
          <div style="flex:1; min-width:80px;"><label style="font-size:11.5px; color:var(--grey); margin:0 0 2px;" for="fe-logo-lijn">Lijnkleur</label><select id="fe-logo-lijn"></select></div>
          <div style="flex:1; min-width:80px;"><label style="font-size:11.5px; color:var(--grey); margin:0 0 2px;" for="fe-logo-achter">Achtergrond</label><select id="fe-logo-achter"></select></div>
        </div>
        <div id="fe-logo-status" class="fe-hint" role="status"></div>
        <div id="fe-logogrid" class="fe-logogrid">Laden…</div>
      </div>

      <!-- Pixabay-tabblad: de browser stuurt alleen zoekwoorden en een nummer naar onze eigen server; die praat met Pixabay (de sleutel blijft op de server). -->
      <div id="fe-tab-fotos" style="display:none;">
        <div class="fe-veld">
          <strong style="font-size:13px;">Eigen foto of afbeelding</strong>
          <div style="margin-top:6px;"><label class="fe-knop" id="fe-ph-eigen" for="fe-bestand" style="text-align:left; padding:9px 10px;">🖼 Kies van je computer</label></div>
          <p class="fe-hint" style="margin:6px 0 0;">Of sleep het bestand op de flyer, of plak met Ctrl+V. JPG, PNG, WebP of GIF tot 25 MB; grote foto's worden verkleind tot 3000 pixels.</p>
        </div>
        <div class="fe-veld" style="border-top:1px solid var(--border, #d9dedc); padding-top:10px; margin-top:12px;"><strong style="font-size:13px;">Zoeken bij Pixabay</strong></div>
        <p class="fe-hint" style="margin-top:0;">Zoek vrij te gebruiken foto's, illustraties en vectoren bij Pixabay. De Pixabay-licentie staat gebruik toe, ook commercieel, zonder bronvermelding.</p>
        <div id="fe-ph-zoek" style="display:none;">
          <div class="fe-rij" style="gap:6px; margin-bottom:6px;">
            <input type="search" id="fe-ph-q" maxlength="100" placeholder="Zoek bijv. berg, zonsopgang, handen…" aria-label="Zoek bijv. berg, zonsopgang, handen…" style="flex:1; min-width:80px;" />
            <button class="primary" id="fe-ph-go">Zoeken</button>
          </div>
          <div class="fe-veld"><select id="fe-ph-type" aria-label="Type"></select></div>
          <div id="fe-ph-status" class="fe-hint" role="status"></div>
          <div id="fe-ph-grid" class="fe-fotogrid"></div>
          <button class="secondary" id="fe-ph-meer" style="display:none; width:100%; margin-top:6px;">Meer laden</button>
          <p class="fe-hint">Afbeeldingen via <a href="https://pixabay.com/" target="_blank" rel="noopener noreferrer">Pixabay ↗</a></p>
        </div>
        <div id="fe-ph-fout" class="fe-melding fout" style="display:none;" role="alert"></div>
        <div id="fe-ph-geenkey" class="fe-melding info" style="display:none;"><b>Pixabay is nog niet gekoppeld</b><br>Voor het zoeken is een gratis Pixabay API-sleutel nodig. Vraag IT die in te stellen. Tot die tijd: download een afbeelding op pixabay.com en sleep het bestand naar het werkvlak.</div>
        <div class="fe-melding info" style="margin-top:8px;"><b>Let op bij het kiezen</b><br>Niet toegestaan volgens Pixabay: een afbeelding ongewijzigd doorverkopen, in een logo of merk gebruiken, of herkenbare mensen zo tonen dat het misleidend is of een aandoening (zoals verslaving) suggereert. Kies bij voorkeur sfeerbeelden zonder herkenbare gezichten (Traditie 11 en 12: anonimiteit naar pers, radio en film).<br>Toch iemand op de foto? Maak gezichten onherkenbaar met <a href="<?= htmlspecialchars($links['anonymizer']) ?>" target="_blank" rel="noopener noreferrer">📷 Foto Anonymizer</a>.</div>
        <p class="fe-hint">Via de gratis Pixabay-koppeling krijg je afbeeldingen tot 1280 px breed: prima voor scherm en kleine afdrukken, voor een grote afdruk kan de scherpte tegenvallen (zie de afdrukkwaliteit bij de afbeelding).</p>
        <div id="fe-ph-beheer" style="display:none; border-top:1px solid var(--border, #d9dedc); padding-top:8px; margin-top:8px;">
          <strong style="font-size:13px;">Pixabay-koppeling instellen (alleen IT)</strong> <span id="fe-ph-key-actief" class="fe-hint" style="display:none;">✓ Gekoppeld</span>
          <div id="fe-ph-key-config" class="fe-hint" style="display:none;">De sleutel staat in config.php en kan hier niet worden gewijzigd.</div>
          <div id="fe-ph-key-form">
            <p class="fe-hint" style="margin:4px 0;">Maak een gratis account op pixabay.com en kopieer je API-sleutel van de API-documentatiepagina. De sleutel wordt alleen op de server bewaard en daarna niet meer getoond.</p>
            <div class="fe-rij" style="gap:6px;">
              <input type="password" id="fe-ph-key" autocomplete="off" spellcheck="false" maxlength="80" aria-label="API-sleutel" placeholder="API-sleutel" style="flex:1; min-width:80px;" />
              <button class="secondary" id="fe-ph-key-opslaan">Controleren en opslaan</button>
            </div>
            <button class="secondary" id="fe-ph-key-wis" style="display:none; margin-top:6px;">Sleutel verwijderen</button>
          </div>
        </div>
      </div>

      <div id="fe-tab-fonts" style="display:none;">
        <p class="fe-hint" style="margin-top:0;">Kies bij een tekst een lettertype in het paneel rechts. Hier voeg je er zelf een aan: upload een lettertypebestand (.ttf, .otf, .woff of .woff2) of een .zip, bijvoorbeeld van DaFont. Je eigen lettertypen blijven bewaard in deze browser; ze worden niet naar de server gestuurd.</p>
        <div class="fe-knoppen" style="grid-template-columns:1fr;"><label class="fe-knop" for="fe-font-bestand">＋ Lettertype of zip uploaden</label></div>
        <input type="file" id="fe-font-bestand" accept=".ttf,.otf,.woff,.woff2,.zip" multiple style="display:none;" />
        <div class="fe-melding info" style="margin-top:10px;"><b>Let op de licentie</b><br>Veel lettertypen op DaFont zijn alleen gratis voor persoonlijk gebruik. Een flyer die je uitdeelt of online zet is geen persoonlijk gebruik. Kies bij DaFont daarom de licentie "100% Free" of "Public domain / GPL / OFL", of vraag de maker om toestemming. De lettertypen onder "Meer lettertypen" zijn vrij te gebruiken (SIL Open Font License).<br><a href="https://www.dafont.com/" target="_blank" rel="noopener noreferrer">DaFont openen ↗</a></div>
        <p class="fe-hint">DaFont heeft geen koppeling waarmee we het hier kunnen doorzoeken. Download daar een lettertype (zip) en upload het hierna op deze plek, of sleep het bestand op de flyer.</p>
        <div id="fe-font-lijst" class="fe-lagen" style="max-height:220px;"></div>
      </div>

      <div id="fe-tab-zin" style="display:none;">
        <p class="fe-hint" style="margin-top:0;">De verplichte zin van de 6e Traditie, letterlijk zoals de Drukwerk Checker hem controleert. Sleep de zin op de flyer of klik op de knop.</p>
        <div class="fe-veld"><label for="fe-zin-taal">Taal van de zin</label><select id="fe-zin-taal"></select></div>
        <div id="fe-zinkaart" class="fe-zin" draggable="true" title="Sleep naar de flyer"></div>
        <button class="primary" id="fe-zin-toevoegen" style="width:100%;">Zin onderaan toevoegen</button>
        <p class="fe-hint" style="margin-top:10px;">Andere talen komen erbij zodra de officiële zin gecontroleerd is, net als bij de <a href="<?= htmlspecialchars($links['checker']) ?>" target="_blank" rel="noopener noreferrer">CA Drukwerk Checker</a>.</p>
      </div>
    </div>
    <!-- Lagenpaneel: lijst van alle onderdelen, voorgrond bovenaan; kiezen, omhoog/omlaag en slepen -->
    <div class="fe-paneel" id="fe-lagen" style="margin-top:10px;">
      <strong>Lagen</strong>
      <div id="fe-lagenlijst" class="fe-lagen" role="list"></div>
      <div class="fe-hint">Bovenaan staat de voorgrond. Klik op een laag om hem te kiezen, ook als hij achter iets anders zit. Sleep een laag om hem te verplaatsen, of gebruik de pijltjes.</div>
    </div>
    </div>

    <!-- Midden: pagina-instellingen en het werkvlak -->
    <div>
      <div class="fe-paneel" style="margin-bottom:10px; padding:10px 12px;">
        <div class="fe-balk" style="margin:0;">
          <div class="fe-veld" style="flex:1; min-width:140px;"><label for="fe-naam">Naam van de flyer</label><input type="text" id="fe-naam" maxlength="60" placeholder="bijv. Flyer ziekenhuis" /></div>
          <div class="fe-veld"><label for="fe-formaat">Formaat</label><select id="fe-formaat" style="width:auto; max-width:230px;"></select></div>
          <div class="fe-veld"><label for="fe-stand">Stand</label><select id="fe-stand" style="width:auto;"><option value="staand">Staand</option><option value="liggend">Liggend</option></select></div>
          <div class="fe-veld"><label for="fe-pagekleur">Achtergrond</label><input type="color" id="fe-pagekleur" value="#ffffff" /></div>
          <div class="fe-veld"><label for="fe-marge" style="white-space:nowrap;">Veilige rand</label><input type="checkbox" id="fe-marge" checked title="Toon een stippellijn op 5 mm van de rand: houd tekst en logo's daarbinnen" /></div>
          <div class="fe-veld"><label>Zoom</label><div class="fe-rij"><button class="secondary" id="fe-zoom-min" title="-">−</button><span id="fe-zoomlabel" style="min-width:42px; text-align:center; font-size:13px;">100%</span><button class="secondary" id="fe-zoom-plus" title="+">+</button><button class="secondary" id="fe-zoom-fit">Passend</button></div></div>
        </div>
      </div>
      <div class="fe-bord" id="fe-bord"><div id="fe-stage"></div></div>
      <div class="fe-kbd">Sneltoetsen: <b>Ctrl+Z</b> ongedaan · <b>Ctrl+Y</b> opnieuw · <b>Ctrl+D</b> dupliceren · <b>Delete</b> verwijderen · pijltjes verschuiven (met Shift 10×) · houd <b>Alt</b> ingedrukt tijdens het slepen om het magnetisch uitlijnen uit te zetten · dubbelklik op tekst om te typen.</div>
    </div>

    <!-- Rechts: eigenschappen van het gekozen onderdeel -->
    <div class="fe-paneel fe-eig" id="fe-eig">
      <div id="fe-geen" class="fe-hint">Klik op een onderdeel van de flyer om het aan te passen, of voeg links iets toe.</div>

      <div id="fe-sec-tekst" style="display:none;">
        <div class="fe-veld"><label for="fe-tekst">Tekst</label><textarea id="fe-tekst"></textarea><div class="fe-hint">Typ hier; de flyer past zich direct aan.</div></div>
        <div class="fe-veld"><label for="fe-font">Lettertype</label><select id="fe-font"></select></div>
        <div class="fe-veld"><label for="fe-grootte" id="fe-grootte-label">Grootte</label>
          <div class="fe-rij"><input type="number" id="fe-grootte" min="4" max="400" step="1" />
            <button class="secondary" id="fe-vet" title="Vet"><b>B</b></button><button class="secondary" id="fe-cursief" title="Cursief"><i>I</i></button></div></div>
        <div class="fe-veld"><label>Uitlijning</label>
          <div class="fe-rij"><button class="secondary" data-al="left">Links</button><button class="secondary" data-al="center">Midden</button><button class="secondary" data-al="right">Rechts</button></div></div>
        <!-- Tekst: vulling, rand (achter de vulling getekend) en schaduw. Schaduw bestaat alleen voor tekst, nooit voor logo's of afbeeldingen. -->
        <div class="fe-veld"><label for="fe-kleur">Vulling</label><div class="fe-rij"><input type="color" id="fe-kleur" /><label class="fe-inl"><input type="checkbox" id="fe-geenkleur" /> geen</label><div class="fe-sw" data-voor="fe-kleur"></div></div></div>
        <div class="fe-veld"><label for="fe-trand">Rand</label><div class="fe-rij"><input type="color" id="fe-trand" /><input type="number" id="fe-trandd" min="0" max="80" step="1" title="Dikte van de rand" /></div></div>
        <div class="fe-veld"><label class="fe-inl"><input type="checkbox" id="fe-schaduw" /> <b>Schaduw</b></label>
          <div id="fe-sch-opties" style="display:none; margin-top:6px;">
            <div class="fe-rij"><input type="color" id="fe-sch-kleur" title="Kleur van de schaduw" /><div class="fe-mini"><label for="fe-sch-blur">Vervaging</label><input type="number" id="fe-sch-blur" min="0" max="200" step="1" /></div></div>
            <div class="fe-rij" style="margin-top:6px;"><div class="fe-mini"><label for="fe-sch-x">Horizontaal</label><input type="number" id="fe-sch-x" min="-200" max="200" step="1" /></div><div class="fe-mini"><label for="fe-sch-y">Verticaal</label><input type="number" id="fe-sch-y" min="-200" max="200" step="1" /></div></div>
            <div class="fe-mini" style="margin-top:6px;"><label for="fe-sch-dek">Dekking van de schaduw</label><input type="range" id="fe-sch-dek" min="5" max="100" step="5" /></div>
          </div></div>
        <div class="fe-veld"><label for="fe-lh">Regelafstand</label><input type="number" id="fe-lh" min="0.8" max="3" step="0.05" /></div>
      </div>

      <div id="fe-sec-vorm" style="display:none;">
        <div class="fe-veld"><label for="fe-vul">Vulling</label><div class="fe-rij"><input type="color" id="fe-vul" /><label style="margin:0; display:flex; gap:4px; align-items:center;"><input type="checkbox" id="fe-geenvul" /> geen</label></div><div class="fe-sw" data-voor="fe-vul"></div></div>
        <div class="fe-veld"><label for="fe-rand">Rand</label><div class="fe-rij"><input type="color" id="fe-rand" /><input type="number" id="fe-randdikte" min="0" max="80" step="1" title="Dikte van de rand" /></div></div>
        <div class="fe-veld" id="fe-hoek-veld"><label for="fe-hoek">Afgeronde hoeken</label><input type="number" id="fe-hoek" min="0" max="400" step="1" /></div>
      </div>

      <div id="fe-sec-lijn" style="display:none;">
        <div class="fe-veld"><label for="fe-lijnkleur">Kleur</label><div class="fe-rij"><input type="color" id="fe-lijnkleur" /><div class="fe-sw" data-voor="fe-lijnkleur"></div></div></div>
        <div class="fe-veld"><label for="fe-lijndikte">Dikte</label><input type="number" id="fe-lijndikte" min="1" max="80" step="1" /></div>
      </div>

      <div id="fe-sec-img" style="display:none;">
        <!-- Logo's (afbeeldingen uit de catalogus) kunnen alleen in verhouding schalen; foto's kunnen dat met een vinkje vastzetten. -->
        <div class="fe-veld"><div id="fe-img-info" class="fe-hint"></div><div id="fe-img-bron" class="fe-hint"></div></div>
        <div class="fe-veld" id="fe-logo-meldingen" style="display:none;"></div>
        <div class="fe-veld" id="fe-img-lock-veld"><label class="fe-inl"><input type="checkbox" id="fe-img-lock" /> Verhouding vast (niet uitrekken)</label></div>
        <div class="fe-veld"><label for="fe-img-breedte" id="fe-img-breedte-label">Breedte</label><input type="number" id="fe-img-breedte" min="1" step="1" /></div>
        <div class="fe-veld" id="fe-img-herstel-veld" style="display:none;"><div class="fe-hint" style="margin-bottom:5px;" id="fe-img-herstel-tekst"></div><button class="secondary" id="fe-img-herstel">Oorspronkelijke verhouding herstellen</button></div>
      </div>

      <div id="fe-sec-alg" style="display:none;">
        <div class="fe-veld" id="fe-opac-veld"><label for="fe-opac">Dekking</label><input type="range" id="fe-opac" min="5" max="100" step="5" /></div>
        <div class="fe-veld"><label>Uitlijnen op de pagina</label>
          <div class="fe-rij"><button class="secondary" data-ul="l" title="Links tegen de rand">⇤</button><button class="secondary" data-ul="c" title="Horizontaal in het midden">↔</button><button class="secondary" data-ul="r" title="Rechts tegen de rand">⇥</button>
            <button class="secondary" data-ul="t" title="Boven">⤒</button><button class="secondary" data-ul="m" title="Verticaal in het midden">↕</button><button class="secondary" data-ul="b" title="Onder">⤓</button></div></div>
        <div class="fe-veld"><label>Volgorde (voor/achter)</label>
          <div class="fe-rij"><button class="secondary" data-vg="top" title="Helemaal voor">⇈</button><button class="secondary" data-vg="up" title="Eén naar voren">↑</button><button class="secondary" data-vg="down" title="Eén naar achteren">↓</button><button class="secondary" data-vg="bottom" title="Helemaal achter">⇊</button></div></div>
        <div class="fe-rij" style="margin-top:12px;"><button class="secondary" id="fe-dup" title="Ctrl+D">⧉ Dupliceren</button><button class="secondary" id="fe-del" title="Delete">🗑 Verwijderen</button></div>
      </div>
    </div>
  </div>

  <div class="fe-paneel" style="margin-top:12px;">
    <strong>Na het ontwerpen: controleren en drukklaar maken</strong>
    <p class="fe-hint" style="margin:6px 0 0;">De editor exporteert alleen PNG of PDF (300 dpi, zonder afloop). Voor drukwerk:</p>
    <ol class="fe-hint" style="margin:6px 0 0 18px; padding:0;">
      <li><a href="<?= htmlspecialchars($links['checker']) ?>" target="_blank" rel="noopener noreferrer"><b>CA Drukwerk Checker</b></a> — controleert logo, 6e-Traditiezin, anonimiteit, contactgegevens en drukklaarheid</li>
      <li><a href="<?= htmlspecialchars($links['printReady']) ?>" target="_blank" rel="noopener noreferrer"><b>Print-Ready-Maker</b></a> — voegt afloop (bleed) toe en zet het bestand om naar CMYK / PDF-X voor de drukker</li>
    </ol>
  </div>
</div>

<script src="vendor/konva.min.js"></script>
<?php if ($magGasten): ?>
<!-- Gastlinks beheren (alleen zichtbaar voor wie dat mag): lijst, nieuwe link (wordt één keer getoond, de link wordt in de browser opgebouwd), intrekken, verwijderen. -->
<div id="fe-gast-modal" class="modal-backdrop" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="fe-gast-titel">
  <div class="modal" style="max-width:700px;">
    <button class="modal-close" id="fe-gast-sluit" aria-label="Sluiten">✕</button>
    <h2 id="fe-gast-titel">Gastlink voor mensen buiten het comité</h2>
    <p class="fe-hint" style="margin-top:0;">Wie de link heeft, kan de flyer-editor gebruiken zonder account. Gasten zien en wijzigen niets anders in het portaal: hun ontwerp blijft in hun eigen browser en ze downloaden het als PNG of PDF. Deel de link alleen met mensen die je vertrouwt; je kunt hem op elk moment intrekken.</p>
    <strong style="font-size:13px;">Nieuwe gastlink</strong>
    <div class="fe-rij" style="gap:8px; align-items:flex-end; margin:6px 0 10px;">
      <div style="flex:2; min-width:190px;"><label for="fe-gast-label" style="font-size:12px; color:var(--grey);">Voor wie is deze link?</label><input id="fe-gast-label" maxlength="60" placeholder="bijv. Anna, PI-commissie Noord" /></div>
      <div style="flex:1; min-width:150px;"><label for="fe-gast-dagen" style="font-size:12px; color:var(--grey);">Geldig</label><select id="fe-gast-dagen"></select></div>
      <button class="primary" id="fe-gast-maak" style="padding:8px 12px;">Link maken</button>
    </div>
    <div id="fe-gast-melding"></div>
    <div id="fe-gast-nieuw" class="fe-melding ok" style="display:none;">
      <div id="fe-gast-nieuw-tekst" style="margin-bottom:6px;"></div>
      <div class="fe-rij" style="gap:6px; flex-wrap:nowrap;"><input id="fe-gast-url" readonly style="flex:1; min-width:0;" aria-label="URL" /><button class="secondary" id="fe-gast-kopie"></button></div>
    </div>
    <strong style="font-size:13px;">Bestaande gastlinks</strong>
    <p class="fe-hint" id="fe-gast-bereik" style="margin:2px 0 6px;"><?= $gastAlles ? 'Je ziet de links van iedereen en kunt ze allemaal intrekken of verwijderen.' : 'Je ziet en beheert hier alleen je eigen links. IT, de voorzitter en de Media- en Social Media-coördinatoren kunnen alle links zien.' ?></p>
    <div id="fe-gast-lijst" class="fe-lagen" style="max-height:300px;"></div>
  </div>
</div>
<?php endif; ?>
<script>
(() => {
'use strict';
const $ = id => document.getElementById(id);
const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const API = 'api_flyereditor.php';
const GAST = <?= json_encode($gastToken) ?>, GASTQ = GAST ? '&gast=' + encodeURIComponent(GAST) : '', GAST_ALLES = <?= json_encode($gastAlles) ?>;
const UI = {"fmt_square": "Social vierkant (1080 × 1080 px)", "fmt_story": "Social story (1080 × 1920 px)", "p_size_pt": "Grootte (pt)", "p_size_px": "Grootte (px)", "dpi_good": "Scherp genoeg voor drukwerk.", "dpi_ok": "Net scherp genoeg; kleiner maken geeft een scherper resultaat.", "dpi_low": "Te onscherp voor drukwerk: maak de afbeelding kleiner of gebruik een foto met meer pixels.", "img_info": "Afbeelding: {w} × {h} px — op papier ongeveer {dpi} dpi.", "img_info_px": "Afbeelding: {w} × {h} px.", "sample_title": "Titel van je flyer", "sample_subtitle": "Ondertitel, datum of plaats", "sample_text": "Schrijf hier je tekst.", "sample_body": "Schrijf hier je tekst. Sleep een C.A.-logo of een afbeelding vanaf de linkerkant op de flyer en pas alles aan in het paneel rechts.", "err_type": "Alleen PNG-, JPG-, WebP- en GIF-afbeeldingen kunnen worden toegevoegd.", "err_size": "Dit bestand is te groot (maximaal 25 MB).", "err_read": "De afbeelding kon niet worden gelezen.", "all": "Alle", "err_logos": "De logo's konden niet worden geladen.", "no_logos": "Geen logo's met deze keuze.", "logo_loading": "Logo ophalen…", "err_logo": "Het logo kon niet worden opgehaald. Probeer het later opnieuw.", "logo_added": "Logo toegevoegd. Sleep het naar de juiste plek.", "exporting": "Bezig met exporteren…", "err_export": "Exporteren is mislukt. Probeer een kleiner formaat of een andere browser.", "done": "Gedownload: {naam} ({reso}, {mb} MB).", "done_dpi": "{w} × {h} px, {dpi} dpi", "done_px": "{w} × {h} px", "done_lower": "Let op: deze browser kon niet op 300 dpi exporteren; het bestand is {dpi} dpi.", "done_next": "Volgende stap voor drukwerk:", "checker_name": "CA Drukwerk Checker", "printready_name": "Print-Ready-Maker", "confirm_new": "De huidige flyer wordt vervangen. Doorgaan?", "restored_lost": "Je flyer is hersteld, maar {n} geüploade afbeelding(en) waren te groot om te bewaren en zijn weggelaten.", "layers_empty": "Nog geen onderdelen op de flyer.", "layers_up": "Naar voren (omhoog in de lijst)", "layers_down": "Naar achteren (omlaag in de lijst)", "k_rect": "Vierkant", "k_ellipse": "Cirkel", "k_line": "Lijn", "k_logo": "Logo", "k_image": "Afbeelding", "k_text": "Tekst", "layer_front": "voorgrond", "img_width_label": "Breedte", "img_unit_mm": "mm", "img_unit_px": "px", "logo_ratio": "Een logo kun je alleen in verhouding vergroten of verkleinen, zodat het niet vervormt. Schaduw, rand of dekking is bij een logo niet mogelijk.", "logo_transparent": "⚠ Dit logo heeft een doorzichtige achtergrond. Zorg dat de achtergrond achter het logo één egale kleur is (geen foto, verloop of drukke vlakken), anders is het logo slecht leesbaar.", "logo_bg_ok": "✓ De achtergrond achter het logo is egaal.", "logo_bg_bad": "✗ Achter het logo ligt geen egale kleur. Leg het logo op een effen vlak of verander de achtergrond.", "img_stretched": "Let op: deze afbeelding is uitgerekt (de verhouding wijkt af van het origineel).", "fg_brand": "Huisstijl", "fg_system": "Systeem", "fg_more": "Meer lettertypen", "fg_mine": "Mijn lettertypen", "font_upload_opt": "＋ Eigen lettertype…", "font_missing": "{naam} (niet beschikbaar)", "font_delete": "Dit lettertype verwijderen", "font_confirm_delete": "Dit lettertype verwijderen? Tekst die het gebruikt valt terug op een ander lettertype.", "font_added": "Lettertype toegevoegd: {naam}.", "font_added_n": "{n} lettertypen toegevoegd: {namen}.", "font_licence_note": "Controleer de licentie: \"alleen persoonlijk gebruik\" geldt niet voor een flyer die je verspreidt.", "font_err_type": "Alleen lettertypen (.ttf, .otf, .woff, .woff2) en zip-bestanden kunnen worden toegevoegd.", "font_err_size": "Dit bestand is te groot (een lettertype maximaal 8 MB, een zip maximaal 30 MB).", "font_err_read": "\"{naam}\" is geen geldig lettertype en is overgeslagen.", "font_err_zip": "Het zip-bestand kon niet worden gelezen of bevat geen lettertypen.", "font_err_nozip": "Deze browser kan een zip-bestand niet uitpakken. Pak het zelf uit en upload het lettertype.", "font_err_many": "Een zip met veel lettertypen: alleen de eerste {n} zijn toegevoegd.", "font_err_store": "Het lettertype werkt nu, maar kon niet in deze browser worden bewaard; na het sluiten van de pagina moet je het opnieuw uploaden.", "font_err_quota": "Er is geen ruimte meer voor eigen lettertypen (maximaal 40 MB). Verwijder er eerst een paar.", "ph_short": "Typ een zoekwoord (minstens 2 tekens).", "ph_searching": "Zoeken…", "ph_none": "Niets gevonden. Probeer een ander woord (Nederlands of Engels).", "ph_total": "{n} resultaten", "ph_by": "door {user}", "ph_adding": "Afbeelding ophalen…", "ph_added": "✓ Toegevoegd: afbeelding van {user} via Pixabay.", "ph_err": "Pixabay is niet bereikbaar. Probeer het later opnieuw.", "ph_key_saved": "✓ Sleutel gecontroleerd en opgeslagen.", "ph_key_cleared": "Sleutel verwijderd.", "ph_key_confirm_clear": "De Pixabay-sleutel verwijderen?", "ph_source": "Bron: Pixabay, {user}", "ph_open": "Pixabay-pagina ↗", "ph_type_all": "Alles", "ph_type_photo": "Foto's", "ph_type_illustration": "Illustraties", "ph_type_vector": "Vectoren", "gast_d7": "7 dagen", "gast_d30": "30 dagen", "gast_d90": "90 dagen", "gast_d365": "1 jaar", "gast_d0": "Onbeperkt (tot je hem intrekt)", "gast_make": "Link maken", "gast_made": "Gastlink gemaakt. Kopieer hem nu: hij wordt maar één keer getoond.", "gast_copy": "Kopiëren", "gast_copied": "✓ Gekopieerd", "gast_none": "Nog geen gastlinks.", "gast_active": "Actief", "gast_expired": "Verlopen", "gast_revoked": "Ingetrokken", "gast_by": "door {naam}", "gast_created": "gemaakt {datum}", "gast_expires": "verloopt {datum}", "gast_never": "verloopt niet", "gast_last": "laatst gebruikt {datum}", "gast_unused": "nog niet gebruikt", "gast_opened": "{n}× geopend", "gast_revoke": "Intrekken", "gast_delete": "Verwijderen", "gast_confirm_revoke": "Deze gastlink intrekken? Wie hem gebruikt kan daarna niet meer verder.", "gast_confirm_delete": "Deze gastlink uit de lijst verwijderen?", "gast_err": "Dat lukte niet. Probeer het opnieuw.", "gast_label_req": "Geef de gastlink een naam (voor wie is hij?)."};
const LOGO_TALEN = {"Chinese": "Chinees", "Danish": "Deens", "Dutch": "Nederlands", "English": "Engels", "Farsi": "Farsi", "French": "Frans", "French Canadian": "Frans (Canada)", "Gaelic": "Gaelic", "German": "Duits", "Italian": "Italiaans", "Norwegian": "Noors", "Polish": "Pools", "Portuguese": "Portugees", "Russian": "Russisch", "Spanish": "Spaans", "Swedish": "Zweeds", "Thai": "Thai", "Welsh": "Welsh"}, LOGO_BG = {"Green": "Groen", "White": "Wit", "Transparent": "Doorzichtig"}, LOGO_LN = {"Green": "Groen", "White": "Wit", "Black": "Zwart"};
const ZINNEN = <?= json_encode($zinnen, $json) ?>;
const LINKS = <?= json_encode($links, $json) ?>;
const AUTOKEY = <?= json_encode($autoSleutel) ?>;
const STD_LOGO_TAAL = 'Dutch', STD_ZIN_TAAL = 'nl';
const fmt = (s, v) => String(s).replace(/\{(\w+)\}/g, (m, k) => (v && k in v ? v[k] : m));

// ---------------------------------------------------------------- Vaste waarden
const M = 60;                          // ruimte rond de pagina in het werkvlak, zodat onderdelen buiten de pagina bereikbaar blijven
const PX_MM = 96 / 25.4;
const GROEN = '#00594F';               // Deep Green uit de C.A. merkrichtlijnen (RGB 0 89 79)
const INK = '#1c2321';
const FORMATEN = [
  { id: 'a3', naam: 'A3 (297 × 420 mm)', mm: [297, 420] },
  { id: 'a4', naam: 'A4 (210 × 297 mm)', mm: [210, 297] },
  { id: 'a5', naam: 'A5 (148 × 210 mm)', mm: [148, 210] },
  { id: 'a6', naam: 'A6 (105 × 148 mm)', mm: [105, 148] },
  { id: 'dl', naam: 'DL (99 × 210 mm)', mm: [99, 210] },
  { id: 'sq', naam: UI.fmt_square, px: [1080, 1080] },
  { id: 'story', naam: UI.fmt_story, px: [1080, 1920] },
];
// Lettertypen: ingebouwde open lettertypen (vendor/fonts), eigen lettertypen uploaden (ttf/otf/woff/woff2/zip), bewaren in IndexedDB van deze browser en klaarzetten voor tekening en export
const MEER = [['Abril Fatface', 'serif'], ['Amatic SC', 'cursive'], ['Anton', 'sans-serif'], ['Archivo Black', 'sans-serif'], ['Bebas Neue', 'sans-serif'], ['Caveat', 'cursive'], ['Dancing Script', 'cursive'],
  ['Lato', 'sans-serif'], ['Lobster', 'cursive'], ['Lora', 'serif'], ['Merriweather', 'serif'], ['Montserrat', 'sans-serif'], ['Nunito', 'sans-serif'], ['Oswald', 'sans-serif'], ['Pacifico', 'cursive'],
  ['Permanent Marker', 'cursive'], ['Playfair Display', 'serif'], ['Poppins', 'sans-serif'], ['Raleway', 'sans-serif'], ['Righteous', 'sans-serif'], ['Roboto', 'sans-serif']];
const FONTS = [
  ['"Open Sans", Arial, sans-serif', 'Open Sans', 'brand'],
  ['"Open Sans Condensed", "Arial Narrow", Arial, sans-serif', 'Open Sans Condensed', 'brand'],
  ['Arial, Helvetica, sans-serif', 'Arial', 'system'],
  ['Georgia, serif', 'Georgia', 'system'],
  ['"Times New Roman", Times, serif', 'Times New Roman', 'system'],
  ['Verdana, Geneva, sans-serif', 'Verdana', 'system'],
  ['"Courier New", monospace', 'Courier New', 'system'],
].concat(MEER.map(m => ['"' + m[0] + '", ' + m[1], m[0], 'more']));
const MIJN = [];                       // [{ family, faces: [{ key, weight, style, face, naam, size }] }]
const KLEUREN = [GROEN, '#ffffff', '#000000', INK, '#6b7573', '#d9ebe8'];
const uid = () => 'n' + Math.random().toString(36).slice(2, 9) + Date.now().toString(36).slice(-3);
const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
const kleurOk = v => /^#[0-9a-fA-F]{6}$/.test(v || '') ? v : '#000000';

// ---------------------------------------------------------------- Toestand
let pagina = { fmt: 'a4', staand: true, kleur: '#ffffff' };
let afm = { w: 794, h: 1123, mmW: 210, mmH: 297, print: true };
let zoom = 1, autoPas = true, gekozen = null, teller = 0;
const beelden = new Map();             // afbeeldingen: id -> { src, img, naam }; een afbeelding kan meerdere keren op de flyer staan
let stage, backdropLaag, paginaLaag, content, uiLaag, tr, paginaRect, schaduwRect, margeRect, guideV, guideH;
const hist = []; let hpos = -1, histTimer = null, autoTimer = null, bezig = false;

function maten() {
  const f = FORMATEN.find(x => x.id === pagina.fmt) || FORMATEN[1];
  let w, h, mmW = 0, mmH = 0;
  if (f.mm) { [mmW, mmH] = f.mm; w = Math.round(mmW * PX_MM); h = Math.round(mmH * PX_MM); } else { [w, h] = f.px; }
  if (!pagina.staand && f.mm) { [w, h] = [h, w]; [mmW, mmH] = [mmH, mmW]; }
  return { w, h, mmW, mmH, print: !!f.mm };
}
const PT = () => afm.print ? 0.75 : 1;                      // px -> pt voor drukformaten (96 dpi scherm tegenover 72 pt per inch)
const MARGE5 = () => afm.print ? 5 * PX_MM : 24;           // veilige rand: 5 mm bij drukformaten

// ---------------------------------------------------------------- Onderdelen: bouwen, opslaan in gewone objecten en koppelen van gebeurtenissen
function maak(o) {
  const basis = { id: o.id || uid(), x: o.x || 0, y: o.y || 0, rotation: o.r || 0, opacity: o.o == null ? 1 : o.o, draggable: true, name: 'fe-item' };
  let n;
  switch (o.k) {
    case 'tekst': n = new Konva.Text(Object.assign({}, basis, { text: o.t, fontFamily: o.ff, fontSize: o.fs, fontStyle: o.fst || 'normal', align: o.al || 'left', fill: o.fill || undefined, width: o.w, lineHeight: o.lh || 1.2,
      stroke: o.st || undefined, strokeWidth: o.sw || 0, fillAfterStrokeEnabled: true, lineJoin: 'round' }, schaduwAttrs(o.sh))); break;
    case 'rect': n = new Konva.Rect(Object.assign({}, basis, { width: o.w, height: o.h, fill: o.fill || undefined, stroke: o.st || undefined, strokeWidth: o.sw || 0, cornerRadius: o.cr || 0 })); break;
    case 'ellipse': n = new Konva.Ellipse(Object.assign({}, basis, { radiusX: o.rx, radiusY: o.ry, fill: o.fill || undefined, stroke: o.st || undefined, strokeWidth: o.sw || 0 })); break;
    case 'lijn': n = new Konva.Line(Object.assign({}, basis, { points: [0, 0, o.len, 0], stroke: o.st, strokeWidth: o.sw, hitStrokeWidth: Math.max(18, o.sw) })); break;
    case 'img': {
      const b = beelden.get(o.b);
      n = new Konva.Image(Object.assign({}, basis, { image: b.img, width: o.w, height: o.h, shadowEnabled: false }));   // Tekst: vulling, rand (achter de vulling getekend) en schaduw. Schaduw bestaat alleen voor tekst, nooit voor logo's of afbeeldingen.
      n.setAttr('bid', o.b); n.setAttr('lg', o.lg == null ? /mail_afbeeldingen\/[0-9a-f]{32}_vol\.png/.test(b.src) : !!o.lg); n.setAttr('vv', o.vv == null ? true : !!o.vv);
      if (n.getAttr('lg')) n.opacity(1);   // Een logo is altijd volledig dekkend: geen dekking-schuif, en ook oudere opgeslagen flyers met een doorzichtig logo komen volledig dekkend binnen.
      break;
    }
    default: return null;
  }
  n.setAttr('fk', o.k);
  bind(n);
  if (o.k === 'tekst') laadFont(o.ff).then(() => hermeet(n));
  return n;
}
const schaduwAttrs = sh => sh ? { shadowEnabled: true, shadowColor: kleurOk(sh.c), shadowBlur: clamp(+sh.b || 0, 0, 200), shadowOffsetX: clamp(+sh.x || 0, -200, 200), shadowOffsetY: clamp(+sh.y || 0, -200, 200), shadowOpacity: clamp(sh.o == null ? 0.5 : +sh.o, 0.05, 1) } : { shadowEnabled: false };
const schaduwUit = n => n.shadowEnabled() && n.shadowColor() ? { c: n.shadowColor(), b: n.shadowBlur(), x: n.shadowOffsetX(), y: n.shadowOffsetY(), o: n.shadowOpacity() } : null;
const tekstFx = (n, s) => ({ strokeWidth: n.strokeWidth() * s, shadowBlur: n.shadowBlur() * s, shadowOffsetX: n.shadowOffsetX() * s, shadowOffsetY: n.shadowOffsetY() * s });
function serialiseer(n) {
  const k = n.getAttr('fk');
  const o = { k, id: n.id(), x: n.x(), y: n.y(), r: n.rotation(), o: n.opacity() };
  if (k === 'tekst') Object.assign(o, { t: n.text(), ff: n.fontFamily(), fs: n.fontSize(), fst: n.fontStyle(), al: n.align(), fill: n.fill() || '', w: n.width(), lh: n.lineHeight(), st: n.stroke() || '', sw: n.strokeWidth() || 0, sh: schaduwUit(n) });
  else if (k === 'rect') Object.assign(o, { w: n.width(), h: n.height(), fill: n.fill() || '', st: n.stroke() || '', sw: n.strokeWidth(), cr: n.cornerRadius() });
  else if (k === 'ellipse') Object.assign(o, { rx: n.radiusX(), ry: n.radiusY(), fill: n.fill() || '', st: n.stroke() || '', sw: n.strokeWidth() });
  else if (k === 'lijn') Object.assign(o, { len: n.points()[2], st: n.stroke(), sw: n.strokeWidth() });
  else if (k === 'img') Object.assign(o, { w: n.width(), h: n.height(), b: n.getAttr('bid'), lg: n.getAttr('lg') ? 1 : 0, vv: n.getAttr('vv') ? 1 : 0 });
  return o;
}
function bind(n) {
  n.on('mousedown touchstart', () => { if (gekozen !== n) kies(n); });
  n.on('dragmove', e => snap(n, e));
  n.on('dragend', () => { toonGuides(null, null); snapshot(); vulPaneel(); });
  n.on('transform', () => bakeer(n, false));
  n.on('transformend', () => { bakeer(n, true); snapshot(); vulPaneel(); });
  n.on('dblclick dbltap', () => { if (n.getAttr('fk') === 'tekst') { const t = $('fe-tekst'); t.focus(); t.select(); } });
}
// Schalen omzetten in echte maten, zodat tekst niet uitrekt en de getallen in het paneel kloppen
function bakeer(n, eind) {
  const k = n.getAttr('fk'), sx = n.scaleX(), sy = n.scaleY();
  if (k === 'tekst') {
    const a = tr.getActiveAnchor();
    if (a === 'middle-left' || a === 'middle-right') n.setAttrs({ width: Math.max(40, n.width() * sx), scaleX: 1, scaleY: 1 });
    else if (a && a !== 'rotater') { const s = Math.max(sx, sy); n.setAttrs(Object.assign({ fontSize: clamp(n.fontSize() * s, 4, 600), width: Math.max(40, n.width() * s), scaleX: 1, scaleY: 1 }, tekstFx(n, s))); }
    else if (eind) n.setAttrs({ scaleX: 1, scaleY: 1 });
  } else if (eind || k === 'lijn') {
    if (k === 'img' && (n.getAttr('lg') || n.getAttr('vv'))) { const s = Math.max(sx, sy); n.setAttrs({ width: Math.max(4, n.width() * s), height: Math.max(4, n.height() * s), scaleX: 1, scaleY: 1 }); }
    else if (k === 'rect' || k === 'img') n.setAttrs({ width: Math.max(4, n.width() * sx), height: Math.max(4, n.height() * sy), scaleX: 1, scaleY: 1 });
    else if (k === 'ellipse') n.setAttrs({ radiusX: Math.max(2, n.radiusX() * sx), radiusY: Math.max(2, n.radiusY() * sy), scaleX: 1, scaleY: 1 });
    else if (k === 'lijn') { const p = n.points(); n.points([0, 0, Math.max(10, p[2] * sx), 0]); n.setAttrs({ scaleX: 1, scaleY: 1 }); }
  }
}

// ---------------------------------------------------------------- Werkvlak en pagina
function initStage() {
  stage = new Konva.Stage({ container: 'fe-stage', width: 400, height: 400 });
  backdropLaag = new Konva.Layer({ listening: false });
  paginaLaag = new Konva.Layer(); content = new Konva.Layer(); uiLaag = new Konva.Layer();
  stage.add(backdropLaag, paginaLaag, content, uiLaag);
  schaduwRect = new Konva.Rect({ fill: '#ffffff', shadowColor: '#000', shadowBlur: 16, shadowOpacity: 0.28, shadowOffset: { x: 0, y: 3 } });
  backdropLaag.add(schaduwRect);
  paginaRect = new Konva.Rect({ name: 'pagina' });
  paginaLaag.add(paginaRect);
  margeRect = new Konva.Rect({ stroke: '#d6336c', strokeWidth: 1, dash: [6, 5], listening: false, strokeScaleEnabled: false });
  guideV = new Konva.Line({ stroke: '#d6336c', strokeWidth: 1, dash: [4, 4], listening: false, visible: false, strokeScaleEnabled: false });
  guideH = new Konva.Line({ stroke: '#d6336c', strokeWidth: 1, dash: [4, 4], listening: false, visible: false, strokeScaleEnabled: false });
  tr = new Konva.Transformer({ rotateEnabled: true, ignoreStroke: true, anchorSize: 11, borderStroke: GROEN, anchorStroke: GROEN, anchorFill: '#fff', rotationSnaps: [0, 45, 90, 135, 180, 225, 270, 315], rotationSnapTolerance: 4,
    boundBoxFunc: (o, n) => (Math.abs(n.width) < 8 || Math.abs(n.height) < 8 ? o : n) });
  uiLaag.add(margeRect, guideV, guideH, tr);
  stage.on('mousedown touchstart', e => { if (e.target === stage || e.target === paginaRect) kies(null); });
}
function zetPagina(p, zonderSnapshot) {
  pagina = Object.assign({ fmt: 'a4', staand: true, kleur: '#ffffff' }, p);
  afm = maten();
  paginaRect.setAttrs({ x: 0, y: 0, width: afm.w, height: afm.h, fill: pagina.kleur });
  schaduwRect.setAttrs({ x: 0, y: 0, width: afm.w, height: afm.h });
  const m = MARGE5();
  margeRect.setAttrs({ x: m, y: m, width: Math.max(1, afm.w - 2 * m), height: Math.max(1, afm.h - 2 * m), visible: $('fe-marge').checked });
  $('fe-formaat').value = pagina.fmt; $('fe-stand').value = pagina.staand ? 'staand' : 'liggend'; $('fe-pagekleur').value = pagina.kleur;
  $('fe-stand').disabled = !FORMATEN.find(x => x.id === pagina.fmt).mm;
  $('fe-grootte-label').textContent = afm.print ? UI.p_size_pt : UI.p_size_px;
  zetZoom(autoPas ? pasZoom() : zoom);
  if (!zonderSnapshot) snapshot();
}
function pasZoom() { const b = $('fe-bord'); return clamp(Math.min((b.clientWidth - 24) / (afm.w + 2 * M), (b.clientHeight - 24) / (afm.h + 2 * M)), 0.1, 2); }
function zetZoom(z) {
  zoom = clamp(z, 0.1, 3);
  stage.scale({ x: zoom, y: zoom }); stage.position({ x: M * zoom, y: M * zoom });
  stage.size({ width: Math.round((afm.w + 2 * M) * zoom), height: Math.round((afm.h + 2 * M) * zoom) });
  $('fe-zoomlabel').textContent = Math.round(zoom * 100) + '%';
  stage.batchDraw();
}
function schaalItems(oud, nieuw) {
  if (!oud.w || !oud.h) return;
  const rx = nieuw.w / oud.w, ry = nieuw.h / oud.h, s = Math.min(rx, ry);
  if (Math.abs(rx - 1) < 1e-6 && Math.abs(ry - 1) < 1e-6) return;
  content.children.slice().forEach(n => {
    const k = n.getAttr('fk');
    n.x(n.x() * rx); n.y(n.y() * ry);
    if (k === 'tekst') n.setAttrs(Object.assign({ fontSize: n.fontSize() * s, width: n.width() * s }, tekstFx(n, s)));
    else if (k === 'rect' || k === 'img') n.setAttrs({ width: n.width() * s, height: n.height() * s, cornerRadius: k === 'rect' ? n.cornerRadius() * s : 0, strokeWidth: k === 'rect' ? n.strokeWidth() * s : 0 });
    else if (k === 'ellipse') n.setAttrs({ radiusX: n.radiusX() * s, radiusY: n.radiusY() * s, strokeWidth: n.strokeWidth() * s });
    else if (k === 'lijn') { n.points([0, 0, n.points()[2] * s, 0]); n.strokeWidth(n.strokeWidth() * s); }
  });
}
function wijzigFormaat() {
  const oud = Object.assign({}, afm);
  pagina.fmt = $('fe-formaat').value; pagina.staand = $('fe-stand').value === 'staand';
  zetPagina(pagina, true);
  schaalItems(oud, afm);
  tr.nodes(gekozen ? [gekozen] : []); content.batchDraw(); vulPaneel(); snapshot();
}

// ---------------------------------------------------------------- Selecteren en eigenschappenpaneel
const HOEKEN = ['top-left', 'top-right', 'bottom-left', 'bottom-right'], ALLE = ['top-left', 'top-center', 'top-right', 'middle-right', 'middle-left', 'bottom-left', 'bottom-center', 'bottom-right'];
function isLogo(n) { return n.getAttr('fk') === 'img' && !!n.getAttr('lg'); }
function vastVerhouding(n) { return n.getAttr('fk') === 'img' && !!(n.getAttr('lg') || n.getAttr('vv')); }
function zetAnkers(n) {
  const k = n.getAttr('fk');
  tr.enabledAnchors(k === 'lijn' ? ['middle-left', 'middle-right'] : k === 'tekst' ? ['top-left', 'top-right', 'middle-left', 'middle-right', 'bottom-left', 'bottom-right'] : k === 'img' ? (vastVerhouding(n) ? HOEKEN : ALLE) : ALLE);
  tr.keepRatio(!(k === 'img' && !vastVerhouding(n)));
}
function kies(n) {
  gekozen = n; tr.nodes(n ? [n] : []);
  if (n) {
    const k = n.getAttr('fk');
    zetAnkers(n);
  }
  uiLaag.batchDraw(); vulPaneel(); planLagen();
}
function stijl(n) { const s = n.fontStyle() || ''; return { vet: /bold/.test(s), cur: /italic/.test(s) }; }
function zetStijl(n, vet, cur) { n.fontStyle([cur ? 'italic' : '', vet ? 'bold' : ''].filter(Boolean).join(' ') || 'normal'); }
function vulPaneel() {
  const n = gekozen, k = n && n.getAttr('fk');
  $('fe-geen').style.display = n ? 'none' : '';
  ['tekst', 'vorm', 'lijn', 'img', 'alg'].forEach(s => { $('fe-sec-' + s).style.display = 'none'; });
  if (!n) return;
  $('fe-sec-alg').style.display = '';
  $('fe-opac-veld').style.display = isLogo(n) ? 'none' : '';   // Een logo is altijd volledig dekkend: geen dekking-schuif, en ook oudere opgeslagen flyers met een doorzichtig logo komen volledig dekkend binnen.
  $('fe-opac').value = Math.round(n.opacity() * 100);
  if (k === 'tekst') {
    $('fe-sec-tekst').style.display = '';
    if (document.activeElement !== $('fe-tekst')) $('fe-tekst').value = n.text();
    zetFontKeuze(n.fontFamily());
    if (document.activeElement !== $('fe-grootte')) $('fe-grootte').value = Math.round(n.fontSize() * PT() * 10) / 10;
    const st = stijl(n); $('fe-vet').classList.toggle('aan', st.vet); $('fe-cursief').classList.toggle('aan', st.cur);
    document.querySelectorAll('[data-al]').forEach(b => b.classList.toggle('aan', b.dataset.al === n.align()));
    $('fe-kleur').value = kleurOk(n.fill()); $('fe-geenkleur').checked = !n.fill(); $('fe-lh').value = n.lineHeight();
    $('fe-trand').value = kleurOk(n.stroke()); $('fe-trandd').value = Math.round(n.strokeWidth() || 0);
    const sh = schaduwUit(n); $('fe-schaduw').checked = !!sh; $('fe-sch-opties').style.display = sh ? '' : 'none';
    if (sh) { $('fe-sch-kleur').value = kleurOk(sh.c); $('fe-sch-blur').value = Math.round(sh.b); $('fe-sch-x').value = Math.round(sh.x); $('fe-sch-y').value = Math.round(sh.y); $('fe-sch-dek').value = Math.round(sh.o * 100); }
  } else if (k === 'rect' || k === 'ellipse') {
    $('fe-sec-vorm').style.display = '';
    $('fe-vul').value = kleurOk(n.fill()); $('fe-geenvul').checked = !n.fill();
    $('fe-rand').value = kleurOk(n.stroke()); $('fe-randdikte').value = Math.round(n.strokeWidth() || 0);
    $('fe-hoek-veld').style.display = k === 'rect' ? '' : 'none'; if (k === 'rect') $('fe-hoek').value = Math.round(n.cornerRadius() || 0);
  } else if (k === 'lijn') {
    $('fe-sec-lijn').style.display = '';
    $('fe-lijnkleur').value = kleurOk(n.stroke()); $('fe-lijndikte').value = Math.round(n.strokeWidth());
  } else if (k === 'img') {
    $('fe-sec-img').style.display = '';
    const b = beelden.get(n.getAttr('bid')), el = b && b.img, logo = !!n.getAttr('lg');
    if (el && afm.print) {
      const dpi = Math.round(el.naturalWidth / (n.width() * Math.abs(n.scaleX()) / 96));
      const kl = dpi >= 250 ? UI.dpi_good : dpi >= 150 ? UI.dpi_ok : UI.dpi_low;
      $('fe-img-info').innerHTML = fmt(UI.img_info, { w: el.naturalWidth, h: el.naturalHeight, dpi }) + '<br><b>' + esc(kl) + '</b>';
    } else if (el) $('fe-img-info').textContent = fmt(UI.img_info_px, { w: el.naturalWidth, h: el.naturalHeight });
    const bron = b && b.bron;
    $('fe-img-bron').innerHTML = bron ? esc(fmt(UI.ph_source, { user: bron.user || '—' })) + (/^https?:\/\//.test(bron.url || '') ? ' · <a href="' + esc(bron.url) + '" target="_blank" rel="noopener noreferrer">' + esc(UI.ph_open) + '</a>' : '') : '';
    $('fe-img-lock-veld').style.display = logo ? 'none' : ''; $('fe-img-lock').checked = !!n.getAttr('vv');
    $('fe-img-breedte-label').textContent = UI.img_width_label + ' (' + (afm.print ? UI.img_unit_mm : UI.img_unit_px) + ')';
    if (document.activeElement !== $('fe-img-breedte')) $('fe-img-breedte').value = Math.round((afm.print ? n.width() / PX_MM : n.width()) * 10) / 10;
    const nr = el ? el.naturalHeight / el.naturalWidth : 0, uitgerekt = nr && Math.abs((n.height() / n.width()) / nr - 1) > 0.02;
    $('fe-img-herstel-veld').style.display = uitgerekt ? '' : 'none'; $('fe-img-herstel-tekst').textContent = uitgerekt ? UI.img_stretched : '';
    const mb = [];
    if (logo) mb.push('<div class="fe-hint">' + esc(UI.logo_ratio) + '</div>');
    if (logo && b && heeftTransparantie(b)) mb.push('<div class="fe-melding info" style="margin:8px 0 0;">' + esc(UI.logo_transparent) + '</div><div id="fe-bgcheck" class="fe-hint" role="status" style="margin-top:6px;"></div>');
    $('fe-logo-meldingen').style.display = mb.length ? '' : 'none'; $('fe-logo-meldingen').innerHTML = mb.join('');
    if (logo && b && heeftTransparantie(b)) planBgCheck(n);
  }
}

// ---------------------------------------------------------------- Controleert of de achtergrond achter een doorzichtig logo egaal is: de pagina zonder het logo (en wat erboven ligt) wordt klein gerenderd en gemeten op de plekken waar het logo dekkend is.
function heeftTransparantie(b) {
  if (b.transp != null) return b.transp;
  const seg = String(b.naam || '').replace(/\.png$/i, '').split(' - '), cat = seg.length >= 3 && / Background$/.test(seg[2]);
  let t = cat ? /^Transparent/.test(seg[2]) : false;
  if (!cat && b.img && b.img.naturalWidth) {
    try {
      const w = Math.min(64, b.img.naturalWidth), h = Math.min(64, b.img.naturalHeight), c = document.createElement('canvas'); c.width = w; c.height = h;
      const x = c.getContext('2d'); x.drawImage(b.img, 0, 0, w, h);
      const d = x.getImageData(0, 0, w, h).data; let k = 0; for (let i = 3; i < d.length; i += 4) if (d[i] < 128) k++;
      t = k > w * h * 0.15;
    } catch (e) { t = false; }
  }
  return b.transp = t;
}
let bgTimer = null;
function planBgCheck(n) { clearTimeout(bgTimer); bgTimer = setTimeout(() => { if (gekozen === n && $('fe-bgcheck')) { const r = achtergrondEgaal(n); if ($('fe-bgcheck') && gekozen === n && r !== null) { $('fe-bgcheck').className = 'fe-hint'; $('fe-bgcheck').style.color = r ? '#1d7a3e' : '#b3261e'; $('fe-bgcheck').textContent = r ? UI.logo_bg_ok : UI.logo_bg_bad; } } }, 250); }
function achtergrondEgaal(n) {
  try {
    const alle = content.children.slice(), vis = alle.map(c => c.visible()), idx = alle.indexOf(n), r = Math.min(0.5, 320 / Math.max(afm.w, afm.h));
    alle.forEach((c, i) => c.visible(i < idx));
    const bg = maakCanvas(r);
    alle.forEach(c => c.visible(c === n)); paginaLaag.hide();
    const mk = maakCanvas(r);
    paginaLaag.show(); alle.forEach((c, i) => c.visible(vis[i])); content.batchDraw();
    const w = bg.width, h = bg.height, B = bg.getContext('2d').getImageData(0, 0, w, h).data, K = mk.getContext('2d').getImageData(0, 0, w, h).data, pts = [];
    for (let i = 0; i < K.length; i += 4) if (K[i + 3] > 160) pts.push(i);
    if (pts.length < 30) return null;
    let mr = 0, mg = 0, mb = 0; pts.forEach(i => { mr += B[i]; mg += B[i + 1]; mb += B[i + 2]; }); mr /= pts.length; mg /= pts.length; mb /= pts.length;
    let ver = 0; pts.forEach(i => { if (Math.max(Math.abs(B[i] - mr), Math.abs(B[i + 1] - mg), Math.abs(B[i + 2] - mb)) > 24) ver++; });
    return ver / pts.length < 0.04;
  } catch (e) { return null; }
}

// ---------------------------------------------------------------- Lagenpaneel: lijst van alle onderdelen, voorgrond bovenaan; kiezen, omhoog/omlaag en slepen
let lagenFrame = 0;
function planLagen() { if (lagenFrame) return; lagenFrame = requestAnimationFrame(() => { lagenFrame = 0; tekenLagen(); }); }
function laagNaam(n) {
  const k = n.getAttr('fk');
  if (k === 'tekst') return (n.text() || '').replace(/\s+/g, ' ').trim().slice(0, 40) || UI.k_text;
  if (k === 'rect') return UI.k_rect; if (k === 'ellipse') return UI.k_ellipse; if (k === 'lijn') return UI.k_line;
  const b = beelden.get(n.getAttr('bid')), nm = ((b && b.naam) || '').replace(/\.(png|jpe?g|webp|gif)$/i, '');
  return (n.getAttr('lg') ? UI.k_logo : UI.k_image) + (nm ? ': ' + nm : '');
}
const LAAGICOON = { tekst: 'Aa', rect: '▭', ellipse: '◯', lijn: '—', img: '🖼' };
function tekenLagen() {
  const box = $('fe-lagenlijst'); if (!box) return;
  const items = content.children.slice().reverse();
  if (!items.length) { box.innerHTML = '<div class="fe-hint">' + esc(UI.layers_empty) + '</div>'; return; }
  box.innerHTML = items.map((n, i) => '<div class="fe-laag' + (n === gekozen ? ' actief' : '') + '" role="listitem" draggable="true" data-id="' + esc(n.id()) + '"><span class="fe-licoon">' + (n.getAttr('lg') ? '🏷' : LAAGICOON[n.getAttr('fk')] || '?') + '</span><span class="fe-lnaam" title="' + esc(laagNaam(n)) + '">' + esc(laagNaam(n)) + '</span>'
    + '<button class="secondary" data-lv="up" title="' + esc(UI.layers_up) + '" aria-label="' + esc(UI.layers_up) + '"' + (i === 0 ? ' disabled' : '') + '>▲</button><button class="secondary" data-lv="down" title="' + esc(UI.layers_down) + '" aria-label="' + esc(UI.layers_down) + '"' + (i === items.length - 1 ? ' disabled' : '') + '>▼</button></div>').join('');
}
function laagVerplaats(n, d) { const i = n.zIndex(), nieuw = clamp(i + d, 0, content.children.length - 1); if (nieuw === i) return; n.zIndex(nieuw); content.batchDraw(); snapshot(); tekenLagen(); }
function laagNaast(n, doel, boven) {
  if (!n || !doel || n === doel) return;
  const rest = content.children.filter(c => c !== n), q = rest.indexOf(doel) + (boven ? 1 : 0);
  if (n.zIndex() === q) return;
  n.zIndex(q); content.batchDraw(); snapshot(); tekenLagen();
}

// ---------------------------------------------------------------- Ongedaan maken en automatisch bewaren (in deze browser)
function maakDoc(metData) {
  const items = content.children.map(serialiseer), imgs = {};
  let weggelaten = 0;
  items.forEach(o => { if (o.k === 'img') { const b = beelden.get(o.b); if (b) { if (!metData && /^data:/.test(b.src)) weggelaten++; else imgs[o.b] = { src: b.src, naam: b.naam || '', bron: b.bron || null }; } } });
  return { v: 1, naam: $('fe-naam').value, p: pagina, items: metData ? items : items.filter(o => o.k !== 'img' || imgs[o.b]), imgs, weggelaten };
}
function snapshot() {
  if (bezig) return;
  const s = JSON.stringify({ p: pagina, naam: $('fe-naam').value, items: content.children.map(serialiseer) });
  if (hist[hpos] === s) return;
  hist.length = hpos + 1; hist.push(s); if (hist.length > 120) hist.shift(); hpos = hist.length - 1;
  zetKnoppen(); planAuto(); planLagen();
}
function planSnapshot() { clearTimeout(histTimer); histTimer = setTimeout(snapshot, 450); }
function zetKnoppen() { $('fe-undo').disabled = hpos <= 0; $('fe-redo').disabled = hpos >= hist.length - 1; }
function herstelStaat(s) {
  const st = JSON.parse(s); bezig = true;
  $('fe-naam').value = st.naam || '';
  zetPagina(st.p, true);
  content.destroyChildren(); kies(null);
  st.items.forEach(o => { const n = maak(o); if (n) content.add(n); });
  bezig = false; content.batchDraw(); zetKnoppen(); planAuto(); planLagen();
}
function undo() { clearTimeout(histTimer); snapshot(); if (hpos > 0) { hpos--; herstelStaat(hist[hpos]); } }
function redo() { if (hpos < hist.length - 1) { hpos++; herstelStaat(hist[hpos]); } }
function planAuto() {
  clearTimeout(autoTimer);
  autoTimer = setTimeout(() => {
    try { localStorage.setItem(AUTOKEY, JSON.stringify(maakDoc(true))); }
    catch (e) { try { localStorage.setItem(AUTOKEY, JSON.stringify(maakDoc(false))); } catch (e2) { /* geen ruimte meer in de browseropslag: niet erg, dan wordt er niet automatisch bewaard */ } }
  }, 700);
}
async function herstelDoc(doc) {
  for (const id of Object.keys(doc.imgs || {})) {
    try { const img = await laadImg(doc.imgs[id].src); beelden.set(id, { src: doc.imgs[id].src, img, naam: doc.imgs[id].naam, bron: doc.imgs[id].bron || null }); } catch (e) { /* afbeelding niet te herstellen: die laten we weg */ }
  }
  await Promise.race([Promise.all([...new Set((doc.items || []).filter(o => o.k === 'tekst').map(o => o.ff))].map(laadFont)), new Promise(r => setTimeout(r, 3000))]);
  bezig = true;
  $('fe-naam').value = doc.naam || '';
  zetPagina(doc.p, true);
  content.destroyChildren();
  (doc.items || []).forEach(o => { if (o.k === 'img' && !beelden.has(o.b)) return; const n = maak(o); if (n) content.add(n); });
  bezig = false; content.batchDraw();
}

// ---------------------------------------------------------------- Onderdelen toevoegen
function laadImg(src) { return new Promise((ok, fout) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => fout(new Error('img')); i.src = src; }); }
function plaats(n, pos) {
  content.add(n);
  const b = n.getClientRect({ relativeTo: content });
  if (pos) { n.x(n.x() + clamp(pos.x - b.width / 2, -b.width / 2, afm.w - b.width / 2) - b.x); n.y(n.y() + clamp(pos.y - b.height / 2, -b.height / 2, afm.h - b.height / 2) - b.y); }
  kies(n); snapshot(); return n;
}
function startPos() { const d = (teller++ % 6) * Math.round(afm.w * 0.02); return { x: afm.w * 0.1 + d, y: afm.h * 0.12 + d }; }
function nieuweTekst(titel, pos) {
  const w = afm.w, s = startPos();
  const o = titel
    ? { k: 'tekst', t: UI.sample_title, ff: FONTS[0][0], fs: Math.round(w * 0.075), fst: 'bold', al: 'left', fill: GROEN, w: Math.round(w * 0.8), lh: 1.15, x: s.x, y: s.y }
    : { k: 'tekst', t: UI.sample_text, ff: FONTS[0][0], fs: Math.round(w * 0.03), fst: 'normal', al: 'left', fill: INK, w: Math.round(w * 0.8), lh: 1.35, x: s.x, y: s.y + afm.h * 0.12 };
  return plaats(maak(o), pos);
}
function nieuweVorm(soort, pos) {
  const w = afm.w, s = startPos();
  const o = soort === 'rect' ? { k: 'rect', w: Math.round(w * 0.4), h: Math.round(w * 0.22), fill: GROEN, st: '', sw: 0, cr: 0, x: s.x, y: s.y }
    : soort === 'ellipse' ? { k: 'ellipse', rx: Math.round(w * 0.12), ry: Math.round(w * 0.12), fill: GROEN, st: '', sw: 0, x: s.x + w * 0.12, y: s.y + w * 0.12 }
    : { k: 'lijn', len: Math.round(w * 0.5), st: GROEN, sw: Math.max(2, Math.round(w * 0.006)), x: s.x, y: s.y };
  return plaats(maak(o), pos);
}
async function voegAfbeeldingToe(src, naam, pos, breedte, opties) {
  const img = await laadImg(src), id = 'b' + uid();
  beelden.set(id, { src, img, naam: naam || '', bron: (opties && opties.bron) || null });
  const nw = img.naturalWidth, nh = img.naturalHeight, s = breedte && !pos ? { x: afm.w * 0.08, y: afm.h * 0.04 } : startPos();
  const f = breedte ? (afm.w * breedte) / nw : Math.min(1, (afm.w * 0.6) / nw, (afm.h * 0.6) / nh);   // logo's krijgen een vaste breedte (deel van de pagina), foto's passen binnen 60% van de pagina
  return plaats(maak({ k: 'img', b: id, w: Math.max(20, Math.round(nw * f)), h: Math.max(20, Math.round(nh * f)), x: s.x, y: s.y, lg: opties && opties.logo ? 1 : 0, vv: 1 }), pos);
}
function leesBestand(f) {
  return new Promise((ok, fout) => {
    if (!/^image\/(png|jpe?g|webp|gif)$/.test(f.type)) return fout(new Error(UI.err_type));
    if (f.size > 25 * 1024 * 1024) return fout(new Error(UI.err_size));
    const r = new FileReader();
    r.onload = async () => {
      try {
        const img = await laadImg(r.result), max = 3000, g = Math.max(img.naturalWidth, img.naturalHeight);
        if (g <= max) return ok(r.result);
        const c = document.createElement('canvas'), s = max / g; c.width = Math.round(img.naturalWidth * s); c.height = Math.round(img.naturalHeight * s);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        ok(f.type === 'image/jpeg' ? c.toDataURL('image/jpeg', 0.92) : c.toDataURL('image/png'));
      } catch (e) { fout(new Error(UI.err_read)); }
    };
    r.onerror = () => fout(new Error(UI.err_read));
    r.readAsDataURL(f);
  });
}
async function voegBestandenToe(lijst, pos) {
  for (const f of Array.from(lijst)) {
    try { const src = await leesBestand(f); await voegAfbeeldingToe(src, f.name, pos); }
    catch (e) { melding(e.message, 'fout'); }
  }
}
function melding(tekst, soort, html) { $('fe-melding').innerHTML = tekst ? `<div class="fe-melding ${soort || 'info'}">${html ? tekst : esc(tekst)}</div>` : ''; }

// ---------------------------------------------------------------- C.A.-logo's (catalogus en import via api)
let logoData = null, logoZicht = [];
const api = async (actie, opties) => { const r = await fetch(API + '?action=' + actie + GASTQ, Object.assign({ credentials: 'same-origin', cache: 'no-store' }, opties || {})); let d = {}; try { d = await r.json(); } catch (e) { /* geen JSON terug: de aanroeper kijkt naar de statuscode */ } return { ok: r.ok, status: r.status, data: d }; };
const post = (actie, body) => api(actie, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
function splits(n) { const p = n.replace(/\.png$/, '').split(' - '); return { naam: n, taal: p[0], lijn: (p[1] || '').replace(' Outline', ''), achtergrond: (p[2] || '').replace(' Background', ''), variant: p[3] || '' }; }
function vulKeuze(id, waarden, namen, alle, kies) {
  $(id).innerHTML = (alle ? `<option value="">${esc(UI.all)}</option>` : '') + waarden.map(w => `<option value="${esc(w)}"${w === kies ? ' selected' : ''}>${esc(namen[w] || w)}</option>`).join('');
}
async function laadLogos() {
  if (logoData) return;
  const r = await api('logos');
  if (!r.ok) { $('fe-logogrid').textContent = r.data.error || UI.err_logos; return; }
  logoData = { lijst: r.data.logos.map(splits), basis: r.data.miniatuurBasis };
  const uniek = k => [...new Set(logoData.lijst.map(l => l[k]))];
  const talen = uniek('taal').sort();
  vulKeuze('fe-logo-taal', talen, LOGO_TALEN, false, talen.includes(STD_LOGO_TAAL) ? STD_LOGO_TAAL : talen[0]);
  vulKeuze('fe-logo-lijn', uniek('lijn'), LOGO_LN, true, '');
  vulKeuze('fe-logo-achter', uniek('achtergrond'), LOGO_BG, true, '');
  tekenLogos();
}
function tekenLogos() {
  const t = $('fe-logo-taal').value, l = $('fe-logo-lijn').value, a = $('fe-logo-achter').value;
  logoZicht = logoData.lijst.filter(x => x.taal === t && (!l || x.lijn === l) && (!a || x.achtergrond === a));
  $('fe-logogrid').innerHTML = logoZicht.map((x, i) => `<button class="secondary" draggable="true" data-i="${i}" title="${esc(x.naam)}"><span><img src="${esc(logoData.basis + encodeURIComponent(x.naam))}" alt="${esc(x.naam)}" loading="lazy" draggable="false"></span></button>`).join('') || esc(UI.no_logos);
}
async function voegLogoToe(naam, pos) {
  $('fe-logo-status').textContent = UI.logo_loading;
  const r = await post('logo_importeren', { naam });
  if (!r.ok) { $('fe-logo-status').textContent = ''; melding(r.data.error || UI.err_logo, 'fout'); return; }
  try {
    await voegAfbeeldingToe(r.data.src, naam, pos, 0.28, { logo: true });
    $('fe-logo-status').textContent = UI.logo_added;
  } catch (e) { $('fe-logo-status').textContent = ''; melding(UI.err_logo, 'fout'); }
}

// ---------------------------------------------------------------- Zin van de 6e Traditie
function tekenZin() {
  const code = $('fe-zin-taal').value, z = ZINNEN[code];
  $('fe-zinkaart').textContent = z ? z.zin : '';
}
function voegZinToe(code, pos) {
  const z = ZINNEN[code]; if (!z) return;
  const w = Math.round(afm.w * 0.8);
  const n = maak({ k: 'tekst', t: z.zin, ff: FONTS[0][0], fs: Math.max(9, Math.round(afm.w * 0.022)), fst: 'normal', al: 'center', fill: INK, w, lh: 1.3, x: Math.round((afm.w - w) / 2), y: 0 });
  content.add(n);
  const h = n.height();
  if (pos) { n.x(clamp(pos.x - w / 2, 0, afm.w - w)); n.y(clamp(pos.y - h / 2, 0, afm.h - h)); }
  else n.y(afm.h - MARGE5() * 2 - h);
  kies(n); snapshot();
}

// ---------------------------------------------------------------- Lettertypen: ingebouwde open lettertypen (vendor/fonts), eigen lettertypen uploaden (ttf/otf/woff/woff2/zip), bewaren in IndexedDB van deze browser en klaarzetten voor tekening en export
let fontNaarSelectie = false;
const alleFonts = () => FONTS.concat(MIJN.map(f => ['"' + f.family + '", sans-serif', f.family, 'mine']));
const fontNaam = css => ((String(css).match(/^\s*"([^"]+)"/) || String(css).match(/^\s*([^,"]+)/) || [])[1] || '').trim();
function laadFont(css) {
  const f = fontNaam(css); if (!f || !document.fonts || !document.fonts.load) return Promise.resolve();
  return Promise.all(['400', '700', 'italic 400', 'italic 700'].map(v => document.fonts.load(v + ' 16px "' + f + '"', 'Abc').catch(() => []))).then(() => {}, () => {});
}
function hermeet(n) { try { if (n._setTextData) n._setTextData(); const l = n.getLayer(); if (l) { l.batchDraw(); tr.forceUpdate(); } } catch (e) { /* lettertype of onderdeel niet te herstellen of te lezen: overslaan */ } }
function fontKlaar(n) { return laadFont(n.fontFamily()).then(() => hermeet(n)); }
async function fontsKlaar() {
  const nodes = content.children.filter(n => n.getAttr('fk') === 'tekst');
  await Promise.race([Promise.all([...new Set(nodes.map(n => n.fontFamily()))].map(laadFont)), new Promise(r => setTimeout(r, 4000))]);
  nodes.forEach(hermeet);
}
function bouwFontSelect() {
  const sel = $('fe-font'), alle = alleFonts(), grp = (id, label) => { const g = alle.filter(f => f[2] === id); return g.length ? '<optgroup label="' + esc(label) + '">' + g.map(f => '<option value="' + esc(f[0]) + '">' + esc(f[1]) + '</option>').join('') + '</optgroup>' : ''; };
  const huidig = sel.value;
  sel.innerHTML = grp('brand', UI.fg_brand) + grp('system', UI.fg_system) + grp('more', UI.fg_more) + grp('mine', UI.fg_mine) + '<option value="__upload__">' + esc(UI.font_upload_opt) + '</option>';
  if (huidig && Array.from(sel.options).some(o => o.value === huidig)) sel.value = huidig;
}
function zetFontKeuze(css) {
  const sel = $('fe-font'); Array.from(sel.options).forEach(o => { if (o.dataset.tijdelijk && o.value !== css) o.remove(); });
  if (!Array.from(sel.options).some(o => o.value === css)) { const o = document.createElement('option'); o.value = css; o.textContent = fmt(UI.font_missing, { naam: fontNaam(css) || css }); o.dataset.tijdelijk = '1'; sel.insertBefore(o, sel.firstChild); }
  sel.value = css;
}
function toonTab(naam) {
  document.querySelectorAll('.fe-tabs button').forEach(x => x.classList.toggle('actief', x.dataset.tab === naam));
  document.querySelectorAll('[id^="fe-tab-"]').forEach(d => { d.style.display = d.id === 'fe-tab-' + naam ? '' : 'none'; });
  if (naam === 'logos') laadLogos();
  if (naam === 'fotos') laadFotos();
}
function tekenFontLijst() {
  const box = $('fe-font-lijst');
  box.innerHTML = MIJN.length ? '<strong style="font-size:13px;">' + esc(UI.fg_mine) + ' (' + MIJN.length + ')</strong>' + MIJN.map(f => '<div class="fe-laag" style="cursor:default;"><span class="fe-lnaam" style="font-family:\'' + esc(f.family) + '\', sans-serif; font-size:16px;" title="' + esc(f.family) + '">' + esc(f.family) + '</span><button class="secondary" data-del="' + esc(f.family) + '" title="' + esc(UI.font_delete) + '" aria-label="' + esc(UI.font_delete) + '">🗑</button></div>').join('') : '<div class="fe-hint">Je hebt nog geen eigen lettertypen.</div>';
}
const isFontBestand = f => /\.(ttf|otf|woff2?|zip)$/i.test(f.name || '');
// Leest de naam (familie en stijl) uit de name-tabel van een TrueType/OpenType-bestand; bij woff/woff2 komt de naam uit de bestandsnaam
function sfntNamen(buf) {
  const dv = new DataView(buf), tag = dv.getUint32(0);
  if (!(tag === 0x00010000 || tag === 0x4f54544f || tag === 0x74727565)) throw new Error('sfnt');
  const n = dv.getUint16(4); let off = 0;
  for (let i = 0; i < n; i++) { const o = 12 + i * 16; if (dv.getUint32(o) === 0x6e616d65) { off = dv.getUint32(o + 8); break; } }
  if (!off) throw new Error('name');
  const count = dv.getUint16(off + 2), so = off + dv.getUint16(off + 4), ids = {};
  for (let i = 0; i < count; i++) {
    const r = off + 6 + i * 12, plat = dv.getUint16(r), lang = dv.getUint16(r + 4), id = dv.getUint16(r + 6), l = dv.getUint16(r + 8), o = so + dv.getUint16(r + 10);
    if (id !== 1 && id !== 2 && id !== 16 && id !== 17) continue;
    let t = '';
    if (plat === 3 || plat === 0) for (let k = 0; k + 1 < l; k += 2) t += String.fromCharCode(dv.getUint16(o + k));
    else if (plat === 1) for (let k = 0; k < l; k++) t += String.fromCharCode(dv.getUint8(o + k));
    else continue;
    const pr = plat === 3 && lang === 0x409 ? 3 : plat === 3 ? 2 : 1; if (!ids[id] || pr > ids[id].p) ids[id] = { p: pr, t };
  }
  const g = id => (ids[id] || {}).t || '';
  return { fam: g(16) || g(1), sub: g(17) || g(2) };
}
function leesFontInfo(bestand, buf) {
  const basis = bestand.replace(/\.[^.]+$/, '').replace(/_+/g, ' ');
  let fam = '', sub = '';
  try { const nm = sfntNamen(buf); fam = nm.fam; sub = nm.sub; } catch (e) { /* woff/woff2: de naam komt uit de bestandsnaam */ }
  if (!fam) { const m = basis.match(/^(.*?)[\s-]+((?:(?:bold|black|heavy|semibold|extrabold|regular|normal|italic|oblique|light|thin|medium)[\s-]*)+)$/i); fam = m ? m[1] : basis; sub = m ? m[2] : ''; }
  fam = fam.replace(/[^\p{L}\p{N} _-]+/gu, ' ').replace(/\s+/g, ' ').trim().slice(0, 40) || 'Font';
  if (alleFonts().some(f => f[2] !== 'mine' && f[1].toLowerCase() === fam.toLowerCase())) fam += ' eigen';
  return { family: fam, weight: /bold|black|heavy/i.test(sub) ? 700 : 400, style: /italic|oblique/i.test(sub) ? 'italic' : 'normal' };
}
// Minimale zip-lezer: centrale directory, opgeslagen en gedeflate bestanden, met grenzen tegen te grote uitpakresultaten
function leesZip(buf) {
  const dv = new DataView(buf), u8 = new Uint8Array(buf); let e = -1;
  for (let i = buf.byteLength - 22; i >= Math.max(0, buf.byteLength - 65557); i--) if (dv.getUint32(i, true) === 0x06054b50) { e = i; break; }
  if (e < 0) throw new Error('zip');
  const n = dv.getUint16(e + 10, true), uit = []; let p = dv.getUint32(e + 16, true);
  for (let i = 0; i < n && p + 46 <= buf.byteLength; i++) {
    if (dv.getUint32(p, true) !== 0x02014b50) break;
    const nl = dv.getUint16(p + 28, true), xl = dv.getUint16(p + 30, true), cl = dv.getUint16(p + 32, true);
    uit.push({ flags: dv.getUint16(p + 8, true), meth: dv.getUint16(p + 10, true), csz: dv.getUint32(p + 20, true), usz: dv.getUint32(p + 24, true), lo: dv.getUint32(p + 42, true), naam: new TextDecoder('utf-8').decode(u8.subarray(p + 46, p + 46 + nl)) });
    p += 46 + nl + xl + cl;
  }
  return uit;
}
async function zipPak(buf, ent, max) {
  const dv = new DataView(buf); if (dv.getUint32(ent.lo, true) !== 0x04034b50) throw new Error('zip');
  const s = ent.lo + 30 + dv.getUint16(ent.lo + 26, true) + dv.getUint16(ent.lo + 28, true), data = new Uint8Array(buf, s, ent.csz);
  if (ent.meth === 0) { if (ent.csz > max) throw new Error('groot'); return data.slice().buffer; }
  if (ent.meth !== 8) throw new Error('methode');
  const rd = new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader(), delen = []; let tot = 0;
  for (;;) { const r = await rd.read(); if (r.done) break; tot += r.value.length; if (tot > max) { rd.cancel(); throw new Error('groot'); } delen.push(r.value); }
  const uit = new Uint8Array(tot); let q = 0; delen.forEach(d => { uit.set(d, q); q += d.length; });
  return uit.buffer;
}
// IndexedDB: eigen lettertypen per gebruiker (of per gastlink) in deze browser
const dbOpen = () => new Promise((ok, fout) => {
  if (!window.indexedDB) return fout(new Error('idb'));
  const r = indexedDB.open('fe-fonts-v1', 1); r.onupgradeneeded = () => r.result.createObjectStore('fonts', { keyPath: 'key' }); r.onsuccess = () => ok(r.result); r.onerror = () => fout(r.error);
});
const dbDoe = (modus, fn) => dbOpen().then(db => new Promise((ok, fout) => { const t = db.transaction('fonts', modus), req = fn(t.objectStore('fonts')); t.oncomplete = () => { db.close(); ok(req && req.result); }; t.onerror = t.onabort = () => { db.close(); fout(t.error || new Error('idb')); }; }));
async function registreerFont(info, bytes, naam, bewaar) {
  const face = new FontFace(info.family, bytes, { weight: String(info.weight), style: info.style });
  await face.load(); document.fonts.add(face);
  let m = MIJN.find(x => x.family.toLowerCase() === info.family.toLowerCase());
  if (!m) { m = { family: info.family, faces: [] }; MIJN.push(m); MIJN.sort((a, b) => a.family.localeCompare(b.family)); }
  const key = AUTOKEY + '|' + info.family + '|' + info.weight + '|' + info.style, oud = m.faces.find(f => f.key === key);
  if (oud) { document.fonts.delete(oud.face); m.faces = m.faces.filter(f => f !== oud); }
  m.faces.push({ key, weight: info.weight, style: info.style, face, naam, size: bytes.byteLength });
  if (bewaar) await dbDoe('readwrite', s => s.put({ key, scope: AUTOKEY, family: info.family, weight: info.weight, style: info.style, naam, data: bytes, t: Date.now() }));
  return info.family;
}
async function laadMijnFonts() {
  try {
    const recs = (await dbDoe('readonly', s => s.getAll())) || [];
    for (const r of recs.filter(x => x.scope === AUTOKEY)) { try { await registreerFont({ family: r.family, weight: r.weight, style: r.style }, r.data, r.naam, false); } catch (e) { /* lettertype of onderdeel niet te herstellen of te lezen: overslaan */ } }
  } catch (e) { /* geen IndexedDB (bijvoorbeeld een privévenster): eigen lettertypen werken dan alleen tijdens deze sessie */ }
  bouwFontSelect(); tekenFontLijst();
}
async function opgeslagenBytes() { try { return ((await dbDoe('readonly', s => s.getAll())) || []).filter(x => x.scope === AUTOKEY).reduce((a, r) => a + (r.data ? r.data.byteLength : 0), 0); } catch (e) { return 0; } }
async function voegFontsToe(lijst) {
  const gelukt = [], fouten = []; let nietBewaard = false;
  const verwerk = async (naam, buf) => {
    try {
      if ((await opgeslagenBytes()) + buf.byteLength > 40 * 1048576) { fouten.push(UI.font_err_quota); return; }
      const info = leesFontInfo(naam, buf); gelukt.push(await registreerFont(info, buf, naam, false));
      try { await dbDoe('readwrite', s => s.put({ key: AUTOKEY + '|' + info.family + '|' + info.weight + '|' + info.style, scope: AUTOKEY, family: info.family, weight: info.weight, style: info.style, naam, data: buf, t: Date.now() })); } catch (e) { nietBewaard = true; }
    } catch (e) { fouten.push(fmt(UI.font_err_read, { naam })); }
  };
  for (const f of Array.from(lijst)) {
    const lc = ((f.name.match(/\.([a-z0-9]+)$/i) || [])[1] || '').toLowerCase();
    if (!['ttf', 'otf', 'woff', 'woff2', 'zip'].includes(lc)) { fouten.push(UI.font_err_type); continue; }
    if (f.size > (lc === 'zip' ? 30 : 8) * 1048576) { fouten.push(UI.font_err_size); continue; }
    const buf = await f.arrayBuffer();
    if (lc !== 'zip') { await verwerk(f.name, buf); continue; }
    try {
      const ent = leesZip(buf).filter(x => /\.(ttf|otf|woff2?)$/i.test(x.naam) && !/(^|\/)(__MACOSX\/|\._)/.test(x.naam) && !(x.flags & 1) && x.usz <= 8 * 1048576);
      if (!ent.length) { fouten.push(UI.font_err_zip); continue; }
      for (const x of ent.slice(0, 10)) { const naam = x.naam.split('/').pop(); let b; try { b = await zipPak(buf, x, 8 * 1048576); } catch (e) { fouten.push(fmt(UI.font_err_read, { naam })); continue; } await verwerk(naam, b); }
      if (ent.length > 10) fouten.push(fmt(UI.font_err_many, { n: 10 }));
    } catch (e) { fouten.push(typeof DecompressionStream === 'undefined' ? UI.font_err_nozip : UI.font_err_zip); }
  }
  bouwFontSelect(); tekenFontLijst();
  const uniek = [...new Set(gelukt)];
  if (nietBewaard) fouten.push(UI.font_err_store);
  if (uniek.length) {
    if (fontNaarSelectie && gekozen && gekozen.getAttr('fk') === 'tekst') { gekozen.fontFamily('"' + uniek[0] + '", sans-serif'); await fontKlaar(gekozen); vulPaneel(); snapshot(); }
    melding('✓ ' + esc(fmt(uniek.length === 1 ? UI.font_added : UI.font_added_n, { naam: uniek[0], n: uniek.length, namen: uniek.join(', ') })) + '<br>' + esc(UI.font_licence_note) + (fouten.length ? '<br>' + fouten.map(esc).join('<br>') : ''), fouten.length ? 'info' : 'ok', true);
  } else if (fouten.length) melding(fouten.join(' '), 'fout');
  fontNaarSelectie = false;
}
async function verwijderFont(familie) {
  const m = MIJN.find(x => x.family === familie); if (!m) return;
  for (const f of m.faces) { try { document.fonts.delete(f.face); } catch (e) { /* weg */ } try { await dbDoe('readwrite', s => s.delete(f.key)); } catch (e) { /* weg */ } }
  MIJN.splice(MIJN.indexOf(m), 1); bouwFontSelect(); tekenFontLijst();
  content.children.forEach(n => { if (n.getAttr('fk') === 'tekst') hermeet(n); });
  if (gekozen) vulPaneel();
}

// ---------------------------------------------------------------- Pixabay-tabblad: de browser stuurt alleen zoekwoorden en een nummer naar onze eigen server; die praat met Pixabay (de sleutel blijft op de server).
const PX = { q: '', type: 'all', pagina: 0, bezig: false, status: null, n: 0 };
const jsonPost = d => ({ method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) });
async function laadFotos() {
  const toon = (id, aan) => { $(id).style.display = aan ? '' : 'none'; };
  if (!PX.status) {
    const r = await api('pixabay_status');
    if (!r.ok) { $('fe-ph-fout').textContent = r.data.error || UI.ph_err; ['fe-ph-zoek', 'fe-ph-geenkey', 'fe-ph-beheer'].forEach(id => toon(id, false)); toon('fe-ph-fout', true); return; }
    PX.status = r.data;
  }
  const st = PX.status; toon('fe-ph-fout', false);
  if (!$('fe-ph-type').options.length) $('fe-ph-type').innerHTML = [['all', UI.ph_type_all], ['photo', UI.ph_type_photo], ['illustration', UI.ph_type_illustration], ['vector', UI.ph_type_vector]].map(t => '<option value="' + t[0] + '">' + esc(t[1]) + '</option>').join('');
  toon('fe-ph-zoek', st.gekoppeld); toon('fe-ph-geenkey', !st.gekoppeld); toon('fe-ph-beheer', st.beheer);
  toon('fe-ph-key-actief', st.gekoppeld); toon('fe-ph-key-config', st.inConfig); toon('fe-ph-key-form', !st.inConfig); toon('fe-ph-key-wis', st.gekoppeld && !st.inConfig);
}
async function zoekFotos(meer) {
  if (PX.bezig) return;
  if (!meer) {
    const q = $('fe-ph-q').value.trim();
    if (q.length < 2) { $('fe-ph-status').textContent = UI.ph_short; return; }
    PX.q = q; PX.type = $('fe-ph-type').value; PX.pagina = 0; PX.n = 0; $('fe-ph-grid').innerHTML = ''; $('fe-ph-meer').style.display = 'none';
  }
  PX.bezig = true; $('fe-ph-status').textContent = UI.ph_searching;
  const r = await api('pixabay_zoeken&q=' + encodeURIComponent(PX.q) + '&type=' + encodeURIComponent(PX.type) + '&pagina=' + (PX.pagina + 1));
  PX.bezig = false;
  if (!r.ok) { $('fe-ph-status').textContent = r.data.error || UI.ph_err; return; }
  PX.pagina = r.data.pagina; PX.n += r.data.hits.length;
  $('fe-ph-grid').insertAdjacentHTML('beforeend', r.data.hits.map(h => '<button class="secondary" draggable="true" data-id="' + (+h.id) + '" title="' + esc(h.tags + ' — ' + fmt(UI.ph_by, { user: h.auteur })) + '"><img src="' + esc(h.voorbeeld) + '" alt="' + esc(h.tags) + '" loading="lazy" referrerpolicy="no-referrer" draggable="false" /></button>').join(''));
  $('fe-ph-status').textContent = PX.n ? fmt(UI.ph_total, { n: r.data.totaal }) : UI.ph_none;
  $('fe-ph-meer').style.display = r.data.meer ? '' : 'none';
}
async function voegPixabayToe(id, pos) {
  melding(UI.ph_adding, 'info');
  const r = await api('pixabay_importeren', jsonPost({ id }));
  if (!r.ok) { melding(r.data.error || UI.ph_err, 'fout'); return; }
  try {
    await voegAfbeeldingToe(r.data.src, 'pixabay-' + r.data.id, pos, 0, { bron: { site: 'pixabay', id: r.data.id, user: r.data.auteur, url: r.data.pagina } });
    melding(fmt(UI.ph_added, { user: r.data.auteur || '—' }), 'ok');
  } catch (e) { melding(UI.err_read, 'fout'); }
}
async function pixabaySleutel(wissen) {
  const k = wissen ? '' : $('fe-ph-key').value.trim();
  if (!wissen && !k) return;
  if (wissen && !confirm(UI.ph_key_confirm_clear)) return;
  $('fe-ph-key').value = '';
  const r = await api('pixabay_instellingen_bijwerken', jsonPost(wissen ? { wissen: true } : { sleutel: k }));
  if (!r.ok) { melding(r.data.error || UI.ph_err, 'fout'); return; }
  PX.status = null; await laadFotos(); melding(wissen ? UI.ph_key_cleared : UI.ph_key_saved, 'ok');
}

// ---------------------------------------------------------------- Gastlinks beheren (alleen zichtbaar voor wie dat mag): lijst, nieuwe link (wordt één keer getoond, de link wordt in de browser opgebouwd), intrekken, verwijderen.
const gastFormaat = (t, tijd) => new Intl.DateTimeFormat(document.documentElement.lang || undefined, tijd ? { dateStyle: 'medium', timeStyle: 'short' } : { dateStyle: 'medium' }).format(new Date(t * 1000));
const gastMelding = (tekst, soort) => { $('fe-gast-melding').innerHTML = tekst ? '<div class="fe-melding ' + (soort || 'info') + '">' + esc(tekst) + '</div>' : ''; };
function gastTeken(links) {
  $('fe-gast-lijst').innerHTML = links.length ? links.map(l => {
    const st = { actief: UI.gast_active, verlopen: UI.gast_expired, ingetrokken: UI.gast_revoked }[l.status] || l.status;
    const meta = [fmt(UI.gast_by, { naam: l.door || '—' }), fmt(UI.gast_created, { datum: gastFormaat(l.aangemaakt) }), l.verlooptOp ? fmt(UI.gast_expires, { datum: gastFormaat(l.verlooptOp) }) : UI.gast_never,
      l.laatst ? fmt(UI.gast_last, { datum: gastFormaat(l.laatst, true) }) : UI.gast_unused, fmt(UI.gast_opened, { n: l.aantal })].join(' · ');
    const actief = l.status === 'actief';
    return '<div class="fe-gastrij" data-id="' + esc(l.id) + '"><div class="fe-gastinfo"><b>' + esc(l.label) + '</b><span class="fe-badge ' + esc(l.status) + '">' + esc(st) + '</span><div class="fe-hint">' + esc(meta) + '</div></div><button class="secondary" data-act="' + (actief ? 'intrek' : 'weg') + '">' + esc(actief ? UI.gast_revoke : UI.gast_delete) + '</button></div>';
  }).join('') : '<div class="fe-hint">' + esc(UI.gast_none) + '</div>';
}
async function gastLaad() {
  const r = await api('gastlink_lijst');
  if (!r.ok) { gastMelding(r.data.error || UI.gast_err, 'fout'); return; }
  gastTeken(r.data.links);
}
function gastOpen() {
  if (!$('fe-gast-dagen').options.length) $('fe-gast-dagen').innerHTML = [[30, UI.gast_d30], [7, UI.gast_d7], [90, UI.gast_d90]].concat(GAST_ALLES ? [[365, UI.gast_d365], [0, UI.gast_d0]] : []).map(o => '<option value="' + o[0] + '">' + esc(o[1]) + '</option>').join('');
  $('fe-gast-kopie').textContent = UI.gast_copy; $('fe-gast-nieuw').style.display = 'none'; $('fe-gast-url').value = ''; gastMelding('');
  $('fe-gast-modal').style.display = 'flex'; gastLaad(); $('fe-gast-label').focus();
}
const gastSluit = () => { $('fe-gast-modal').style.display = 'none'; $('fe-gast-url').value = ''; $('fe-gast-nieuw').style.display = 'none'; };
async function gastMaak() {
  const label = $('fe-gast-label').value.trim();
  if (!label) { gastMelding(UI.gast_label_req, 'fout'); return; }
  const r = await api('gastlink_aanmaken', jsonPost({ label, dagen: +$('fe-gast-dagen').value }));
  if (!r.ok) { gastMelding(r.data.error || UI.gast_err, 'fout'); return; }
  gastMelding('');
  $('fe-gast-url').value = location.origin + location.pathname + '?gast=' + r.data.token;
  $('fe-gast-nieuw-tekst').textContent = UI.gast_made; $('fe-gast-nieuw').style.display = ''; $('fe-gast-label').value = ''; $('fe-gast-kopie').textContent = UI.gast_copy;
  $('fe-gast-url').focus(); $('fe-gast-url').select(); gastLaad();
}
async function gastKopieer() {
  const u = $('fe-gast-url'); u.focus(); u.select();
  try { await navigator.clipboard.writeText(u.value); } catch (e) { try { document.execCommand('copy'); } catch (e2) { return; } }
  $('fe-gast-kopie').textContent = UI.gast_copied;
}
async function gastActie(id, act) {
  if (!confirm(act === 'intrek' ? UI.gast_confirm_revoke : UI.gast_confirm_delete)) return;
  const r = await api(act === 'intrek' ? 'gastlink_intrekken' : 'gastlink_verwijderen', jsonPost({ id }));
  if (!r.ok) { gastMelding(r.data.error || UI.gast_err, 'fout'); return; }
  gastMelding(''); gastLaad();
}

// ---------------------------------------------------------------- Uitlijnen, volgorde, dupliceren, verwijderen en nieuwe flyer
function uitlijn(h) {
  const n = gekozen; if (!n) return;
  const b = n.getClientRect({ relativeTo: content });
  let dx = 0, dy = 0;
  if (h === 'l') dx = -b.x; else if (h === 'c') dx = afm.w / 2 - (b.x + b.width / 2); else if (h === 'r') dx = afm.w - (b.x + b.width);
  else if (h === 't') dy = -b.y; else if (h === 'm') dy = afm.h / 2 - (b.y + b.height / 2); else if (h === 'b') dy = afm.h - (b.y + b.height);
  n.x(n.x() + dx); n.y(n.y() + dy); content.batchDraw(); tr.forceUpdate(); snapshot();
}
function volgorde(w) {
  const n = gekozen; if (!n) return;
  if (w === 'top') n.moveToTop(); else if (w === 'up') n.moveUp(); else if (w === 'down') n.moveDown(); else n.moveToBottom();
  content.batchDraw(); snapshot();
}
function dupliceer() {
  const n = gekozen; if (!n) return;
  const o = serialiseer(n); o.id = uid(); o.x += 20; o.y += 20;
  const c = maak(o); content.add(c); kies(c); snapshot();
}
function verwijder() { const n = gekozen; if (!n) return; kies(null); n.destroy(); content.batchDraw(); snapshot(); }
function nieuweFlyer(soort) {
  clearTimeout(histTimer);
  bezig = true; content.destroyChildren(); kies(null); $('fe-naam').value = ''; bezig = false;
  if (soort === 'basis') basisLayout();
  content.batchDraw(); snapshot();
}
function basisLayout() {
  const w = afm.w, h = afm.h, m = Math.round(w * 0.08), add = o => content.add(maak(o));
  add({ k: 'rect', w, h: Math.round(h * 0.27), fill: GROEN, st: '', sw: 0, cr: 0, x: 0, y: 0 });
  add({ k: 'tekst', t: UI.sample_title, ff: FONTS[0][0], fs: Math.round(w * 0.08), fst: 'bold', al: 'left', fill: '#ffffff', w: w - 2 * m, lh: 1.1, x: m, y: Math.round(h * 0.06) });
  add({ k: 'tekst', t: UI.sample_subtitle, ff: FONTS[0][0], fs: Math.round(w * 0.036), fst: 'normal', al: 'left', fill: '#d9ebe8', w: w - 2 * m, lh: 1.2, x: m, y: Math.round(h * 0.18) });
  add({ k: 'tekst', t: UI.sample_body, ff: FONTS[0][0], fs: Math.round(w * 0.032), fst: 'normal', al: 'left', fill: INK, w: w - 2 * m, lh: 1.4, x: m, y: Math.round(h * 0.33) });
  const z = ZINNEN[STD_ZIN_TAAL] || ZINNEN[Object.keys(ZINNEN)[0]];
  if (z) {
    const fs = Math.max(9, Math.round(w * 0.022)), lw = w - 2 * m;
    add({ k: 'lijn', len: lw, st: GROEN, sw: 2, x: m, y: h - m - Math.round(fs * 3.4) });
    add({ k: 'tekst', t: z.zin, ff: FONTS[0][0], fs, fst: 'normal', al: 'center', fill: INK, w: lw, lh: 1.3, x: m, y: h - m - Math.round(fs * 2.6) });
  }
}

// ---------------------------------------------------------------- Magnetisch uitlijnen op de rand, het midden en andere onderdelen (Alt = uit)
function toonGuides(x, y) {
  guideV.visible(x != null); guideH.visible(y != null);
  if (x != null) guideV.points([x, -M, x, afm.h + M]);
  if (y != null) guideH.points([-M, y, afm.w + M, y]);
  uiLaag.batchDraw();
}
function snap(n, e) {
  if (e && e.evt && e.evt.altKey) { toonGuides(null, null); return; }
  const m = MARGE5(), v = [0, m, afm.w / 2, afm.w - m, afm.w], h = [0, m, afm.h / 2, afm.h - m, afm.h];
  content.children.forEach(c => { if (c === n) return; const b = c.getClientRect({ relativeTo: content }); v.push(b.x, b.x + b.width / 2, b.x + b.width); h.push(b.y, b.y + b.height / 2, b.y + b.height); });
  const b = n.getClientRect({ relativeTo: content }), grens = 6 / zoom;
  let bx = null, by = null;
  for (const c of [b.x, b.x + b.width / 2, b.x + b.width]) for (const s of v) { const d = s - c; if (Math.abs(d) < grens && (!bx || Math.abs(d) < Math.abs(bx.d))) bx = { d, s }; }
  for (const c of [b.y, b.y + b.height / 2, b.y + b.height]) for (const s of h) { const d = s - c; if (Math.abs(d) < grens && (!by || Math.abs(d) < Math.abs(by.d))) by = { d, s }; }
  if (bx) n.x(n.x() + bx.d); if (by) n.y(n.y() + by.d);
  toonGuides(bx ? bx.s : null, by ? by.s : null);
}

// ---------------------------------------------------------------- Exporteren: PNG (met dpi-gegevens) en PDF (één pagina met de afbeelding)
const CRC = (() => { const t = new Uint32Array(256); for (let n = 0; n < 256; n++) { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; t[n] = c >>> 0; } return t; })();
function crc32(b) { let c = 0xffffffff; for (let i = 0; i < b.length; i++) c = CRC[(c ^ b[i]) & 255] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; }
// Zet de resolutie (pHYs) in de PNG, zodat andere programma's de afdrukgrootte kennen
async function pngMetDpi(blob, dpi) {
  const buf = new Uint8Array(await blob.arrayBuffer());
  if (buf.length < 40 || buf[12] !== 0x49 || buf[13] !== 0x48) return blob;   // IHDR
  const ppm = Math.round(dpi / 0.0254), chunk = new Uint8Array(21), dv = new DataView(chunk.buffer);
  dv.setUint32(0, 9); chunk.set([0x70, 0x48, 0x59, 0x73], 4); dv.setUint32(8, ppm); dv.setUint32(12, ppm); chunk[16] = 1; dv.setUint32(17, crc32(chunk.subarray(4, 17)));
  const uit = new Uint8Array(buf.length + 21); uit.set(buf.subarray(0, 33)); uit.set(chunk, 33); uit.set(buf.subarray(33), 54);
  return new Blob([uit], { type: 'image/png' });
}
// Minimale PDF-schrijver: één pagina, de afbeelding als JPEG (DCTDecode) op de paginamaat in punten
function maakPdf(jpeg, pxW, pxH, ptW, ptH) {
  const enc = new TextEncoder(), delen = [], offs = []; let lengte = 0;
  const push = d => { const b = typeof d === 'string' ? enc.encode(d) : d; delen.push(b); lengte += b.length; };
  const obj = (n, body) => { offs[n] = lengte; push(n + ' 0 obj\n' + body + '\nendobj\n'); };
  push('%PDF-1.4\n%âãÏÓ\n');
  obj(1, '<< /Type /Catalog /Pages 2 0 R >>');
  obj(2, '<< /Type /Pages /Kids [3 0 R] /Count 1 >>');
  obj(3, '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + ptW + ' ' + ptH + '] /Resources << /ProcSet [/PDF /ImageC] /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>');
  offs[4] = lengte;
  push('4 0 obj\n<< /Type /XObject /Subtype /Image /Width ' + pxW + ' /Height ' + pxH + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + jpeg.length + ' >>\nstream\n');
  push(jpeg); push('\nendstream\nendobj\n');
  const inh = 'q ' + ptW + ' 0 0 ' + ptH + ' 0 0 cm /Im0 Do Q';
  obj(5, '<< /Length ' + inh.length + ' >>\nstream\n' + inh + '\nendstream');
  const xref = lengte; let x = 'xref\n0 6\n0000000000 65535 f \n';
  for (let i = 1; i <= 5; i++) x += String(offs[i]).padStart(10, '0') + ' 00000 n \n';
  push(x + 'trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n' + xref + '\n%%EOF\n');
  const uit = new Uint8Array(lengte); let p = 0; delen.forEach(d => { uit.set(d, p); p += d.length; });
  return new Blob([uit], { type: 'application/pdf' });
}
function maakCanvas(ratio) {
  const bewaar = { size: stage.size(), pos: stage.position(), sc: stage.scale() }, nodes = tr.nodes();
  tr.nodes([]); backdropLaag.hide(); uiLaag.hide();
  stage.size({ width: afm.w, height: afm.h }); stage.position({ x: 0, y: 0 }); stage.scale({ x: 1, y: 1 });
  try { return stage.toCanvas({ pixelRatio: ratio }); }
  finally { stage.size(bewaar.size); stage.position(bewaar.pos); stage.scale(bewaar.sc); backdropLaag.show(); uiLaag.show(); tr.nodes(nodes); stage.batchDraw(); }
}
function exportCanvas() {
  const dpis = afm.print ? [300, 250, 200, 150] : [0];
  for (const dpi of dpis) {
    const ew = afm.print ? Math.round(afm.mmW / 25.4 * dpi) : afm.w, eh = afm.print ? Math.round(afm.mmH / 25.4 * dpi) : afm.h;
    try {
      let c = maakCanvas((ew + 0.5) / afm.w);
      if (c.width !== ew || c.height !== eh) { const c2 = document.createElement('canvas'); c2.width = ew; c2.height = eh; c2.getContext('2d').drawImage(c, 0, 0, ew, eh); c = c2; }
      const t = c.getContext('2d').getImageData(Math.floor(ew / 2), Math.floor(eh / 2), 1, 1);   // De pagina is ondoorzichtig: een transparante middenpixel betekent dat de browser dit formaat niet aankan
      if (t && t.data && t.data[3] === 255) return { canvas: c, dpi: afm.print ? dpi : 0, w: ew, h: eh };
    } catch (e) { /* te groot voor deze browser: probeer een lagere dpi */ }
  }
  throw new Error(UI.err_export);
}
function bestandsnaam(ext) {
  const f = FORMATEN.find(x => x.id === pagina.fmt), nm = ($('fe-naam').value || 'flyer').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-zA-Z0-9]+/g, '-').replace(/^-+|-+$/g, '').toLowerCase() || 'flyer';
  const fm = (pagina.fmt === 'sq' ? 'vierkant' : pagina.fmt === 'story' ? 'story' : pagina.fmt) + (f.mm && !pagina.staand ? '-liggend' : '');
  return nm + '-' + fm + '-' + new Date().toISOString().slice(0, 10) + '.' + ext;
}
function bewaarBlob(blob, naam) {
  const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = naam; document.body.appendChild(a); a.click();
  setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 5000);
}
async function exporteer(soort) {
  kies(null); clearTimeout(histTimer);
  melding(UI.exporting, 'info');
  await new Promise(r => setTimeout(r, 30));
  try {
    await fontsKlaar();
    const r = exportCanvas(), naam = bestandsnaam(soort);
    let blob;
    if (soort === 'png') {
      blob = await new Promise((ok, fout) => r.canvas.toBlob(b => b ? ok(b) : fout(new Error(UI.err_export)), 'image/png'));
      if (r.dpi) blob = await pngMetDpi(blob, r.dpi);
    } else {
      const url = r.canvas.toDataURL('image/jpeg', 0.95), bin = atob(url.split(',')[1]), bytes = new Uint8Array(bin.length);
      for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
      const ptW = ((afm.print ? afm.mmW * 72 / 25.4 : afm.w * 0.75)).toFixed(2), ptH = ((afm.print ? afm.mmH * 72 / 25.4 : afm.h * 0.75)).toFixed(2);
      blob = maakPdf(bytes, r.w, r.h, ptW, ptH);
    }
    bewaarBlob(blob, naam);
    const mb = (blob.size / 1048576).toFixed(1);
    const reso = r.dpi ? fmt(UI.done_dpi, { w: r.w, h: r.h, dpi: r.dpi }) : fmt(UI.done_px, { w: r.w, h: r.h });
    const laag = r.dpi && r.dpi < 300 ? '<br>' + esc(fmt(UI.done_lower, { dpi: r.dpi })) : '';
    melding('✓ ' + esc(fmt(UI.done, { naam, reso, mb })) + laag + '<br>' + esc(UI.done_next) + ' <a href="' + esc(LINKS.checker) + '" target="_blank" rel="noopener noreferrer">' + esc(UI.checker_name) + '</a> · <a href="' + esc(LINKS.printReady) + '" target="_blank" rel="noopener noreferrer">' + esc(UI.printready_name) + '</a>', 'ok', true);
    window.FE.laatsteExport = { naam, soort, w: r.w, h: r.h, dpi: r.dpi, bytes: blob.size };
  } catch (e) { melding(e.message || UI.err_export, 'fout'); }
}

// ---------------------------------------------------------------- Knoppen en toetsen koppelen
function koppel() {
  $('fe-formaat').innerHTML = FORMATEN.map(f => `<option value="${f.id}">${esc(f.naam)}</option>`).join('');
  bouwFontSelect();
  document.querySelectorAll('.fe-sw').forEach(b => { b.innerHTML = KLEUREN.map(k => `<button type="button" style="background:${k}" data-kleur="${k}" title="${k}"></button>`).join(''); });
  $('fe-zin-taal').innerHTML = Object.keys(ZINNEN).map(c => `<option value="${esc(c)}">${esc(ZINNEN[c].naam)}</option>`).join('');
  if (ZINNEN[STD_ZIN_TAAL]) $('fe-zin-taal').value = STD_ZIN_TAAL;
  tekenZin();

  document.querySelectorAll('.fe-tabs button').forEach(b => b.addEventListener('click', () => toonTab(b.dataset.tab)));
  $('fe-add-titel').onclick = () => nieuweTekst(true); $('fe-add-tekst').onclick = () => nieuweTekst(false);
  $('fe-add-rect').onclick = () => nieuweVorm('rect'); $('fe-add-ellipse').onclick = () => nieuweVorm('ellipse'); $('fe-add-lijn').onclick = () => nieuweVorm('lijn');
  $('fe-bestand').onchange = e => { voegBestandenToe(e.target.files); e.target.value = ''; };
  ['fe-logo-taal', 'fe-logo-lijn', 'fe-logo-achter'].forEach(id => $(id).addEventListener('change', tekenLogos));
  $('fe-logogrid').addEventListener('click', e => { const b = e.target.closest('button[data-i]'); if (b) voegLogoToe(logoZicht[+b.dataset.i].naam); });
  $('fe-logogrid').addEventListener('dragstart', e => { const b = e.target.closest('button[data-i]'); if (!b) return; const nm = logoZicht[+b.dataset.i].naam; e.dataTransfer.setData('application/x-fe-logo', nm); e.dataTransfer.setData('text/plain', nm); e.dataTransfer.effectAllowed = 'copy'; });
  if ($('fe-gast-open')) {
    $('fe-gast-open').onclick = gastOpen; $('fe-gast-sluit').onclick = gastSluit; $('fe-gast-maak').onclick = gastMaak; $('fe-gast-kopie').onclick = gastKopieer;
    $('fe-gast-modal').addEventListener('click', e => { if (e.target === $('fe-gast-modal')) gastSluit(); });
    $('fe-gast-label').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); gastMaak(); } });
    $('fe-gast-lijst').addEventListener('click', e => { const b = e.target.closest('button[data-act]'); if (b) gastActie(b.closest('.fe-gastrij').dataset.id, b.dataset.act); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && $('fe-gast-modal').style.display !== 'none') gastSluit(); });
  }
  $('fe-ph-go').onclick = () => zoekFotos(false); $('fe-ph-meer').onclick = () => zoekFotos(true);
  $('fe-ph-q').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); zoekFotos(false); } });
  $('fe-ph-key-opslaan').onclick = () => pixabaySleutel(false); $('fe-ph-key-wis').onclick = () => pixabaySleutel(true);
  $('fe-ph-grid').addEventListener('click', e => { const b = e.target.closest('button[data-id]'); if (b) voegPixabayToe(+b.dataset.id); });
  $('fe-ph-grid').addEventListener('dragstart', e => { const b = e.target.closest('button[data-id]'); if (!b) return; e.dataTransfer.setData('application/x-fe-pixabay', b.dataset.id); e.dataTransfer.setData('text/plain', b.title); e.dataTransfer.effectAllowed = 'copy'; });
  $('fe-zin-taal').onchange = tekenZin;
  $('fe-zin-toevoegen').onclick = () => voegZinToe($('fe-zin-taal').value);
  $('fe-zinkaart').addEventListener('dragstart', e => { const c = $('fe-zin-taal').value; e.dataTransfer.setData('application/x-fe-zin', c); e.dataTransfer.setData('text/plain', ZINNEN[c].zin); e.dataTransfer.effectAllowed = 'copy'; });

  const bord = $('fe-bord'), isFe = e => { const t = Array.from(e.dataTransfer.types || []); return t.includes('application/x-fe-logo') || t.includes('application/x-fe-zin') || t.includes('application/x-fe-pixabay') || t.includes('Files'); };
  const pos = e => { const r = stage.container().getBoundingClientRect(); return { x: (e.clientX - r.left) / zoom - M, y: (e.clientY - r.top) / zoom - M }; };
  bord.addEventListener('dragover', e => { if (isFe(e)) { e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; bord.classList.add('fe-dropmarkering'); } });
  bord.addEventListener('dragleave', e => { if (e.target === bord) bord.classList.remove('fe-dropmarkering'); });
  bord.addEventListener('drop', e => {
    bord.classList.remove('fe-dropmarkering');
    if (!isFe(e)) return;
    e.preventDefault();
    const p = pos(e), logo = e.dataTransfer.getData('application/x-fe-logo'), zin = e.dataTransfer.getData('application/x-fe-zin'), px = e.dataTransfer.getData('application/x-fe-pixabay');
    if (logo) voegLogoToe(logo, p); else if (zin) voegZinToe(zin, p); else if (px) voegPixabayToe(+px, p);
    else if (e.dataTransfer.files && e.dataTransfer.files.length) {
      const fl = Array.from(e.dataTransfer.files), fo = fl.filter(isFontBestand), im = fl.filter(f => !isFontBestand(f));
      if (fo.length) voegFontsToe(fo); if (im.length) voegBestandenToe(im, p);
    }
  });
  document.addEventListener('paste', e => {
    if (/^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement || {}).tagName)) return;
    const f = Array.from((e.clipboardData && e.clipboardData.files) || []).filter(x => /^image\//.test(x.type));
    if (f.length) { e.preventDefault(); voegBestandenToe(f); }
  });

  $('fe-formaat').onchange = wijzigFormaat; $('fe-stand').onchange = wijzigFormaat;
  $('fe-pagekleur').oninput = e => { pagina.kleur = e.target.value; paginaRect.fill(pagina.kleur); paginaLaag.batchDraw(); planSnapshot(); };
  $('fe-marge').onchange = e => { margeRect.visible(e.target.checked); uiLaag.batchDraw(); };
  $('fe-naam').oninput = planSnapshot;
  $('fe-zoom-min').onclick = () => { autoPas = false; zetZoom(zoom / 1.2); }; $('fe-zoom-plus').onclick = () => { autoPas = false; zetZoom(zoom * 1.2); };
  $('fe-zoom-fit').onclick = () => { autoPas = true; zetZoom(pasZoom()); };
  window.addEventListener('resize', () => { if (autoPas) zetZoom(pasZoom()); });
  $('fe-undo').onclick = undo; $('fe-redo').onclick = redo;
  $('fe-png').onclick = () => exporteer('png'); $('fe-pdf').onclick = () => exporteer('pdf');
  $('fe-nieuw').onchange = e => {
    const v = e.target.value; e.target.value = ''; if (!v) return;
    if (content.children.length && !confirm(UI.confirm_new)) return;
    nieuweFlyer(v);
  };

  // Eigenschappenpaneel
  const aan = (id, fn, ev) => $(id).addEventListener(ev || 'input', e => { if (gekozen) { fn(gekozen, e.target); content.batchDraw(); tr.forceUpdate(); planSnapshot(); } });
  aan('fe-tekst', (n, t) => n.text(t.value));
  aan('fe-font', (n, t) => {
    if (t.value === '__upload__') { fontNaarSelectie = true; zetFontKeuze(n.fontFamily()); toonTab('fonts'); return; }
    n.fontFamily(t.value); fontKlaar(n);
  }, 'change');
  $('fe-font-bestand').onchange = e => { voegFontsToe(e.target.files); e.target.value = ''; };
  $('fe-font-lijst').addEventListener('click', e => { const b = e.target.closest('button[data-del]'); if (b && confirm(UI.font_confirm_delete)) verwijderFont(b.dataset.del); });
  aan('fe-grootte', (n, t) => { const v = parseFloat(t.value); if (v > 0) n.fontSize(clamp(v / PT(), 4, 600)); });
  const randStd = n => Math.max(2, Math.round(n.fontSize() * 0.04));
  aan('fe-kleur', (n, t) => { n.fill(t.value); $('fe-geenkleur').checked = false; });
  aan('fe-geenkleur', (n, t) => {
    if (t.checked) { const kl = n.fill() || $('fe-kleur').value; n.fill(undefined); if (!n.stroke() || !n.strokeWidth()) { n.stroke(kl); n.strokeWidth(randStd(n)); } }
    else n.fill($('fe-kleur').value);
    $('fe-trand').value = kleurOk(n.stroke()); $('fe-trandd').value = Math.round(n.strokeWidth() || 0);
  }, 'change');
  aan('fe-trand', (n, t) => { n.stroke(t.value); if (!n.strokeWidth()) { n.strokeWidth(randStd(n)); $('fe-trandd').value = Math.round(n.strokeWidth()); } });
  aan('fe-trandd', (n, t) => { const v = clamp(parseFloat(t.value) || 0, 0, 80); n.strokeWidth(v); if (v > 0 && !n.stroke()) n.stroke($('fe-trand').value); if (v === 0 && !n.fill()) { n.fill($('fe-kleur').value); $('fe-geenkleur').checked = false; } });
  aan('fe-schaduw', (n, t) => {
    if (t.checked) { const fs = n.fontSize(); n.setAttrs(schaduwAttrs({ c: '#000000', b: Math.max(2, Math.round(fs * 0.06)), x: Math.max(2, Math.round(fs * 0.05)), y: Math.max(2, Math.round(fs * 0.05)), o: 0.5 })); }
    else n.shadowEnabled(false);
    $('fe-sch-opties').style.display = t.checked ? '' : 'none';
    const sh = schaduwUit(n); if (sh) { $('fe-sch-kleur').value = kleurOk(sh.c); $('fe-sch-blur').value = Math.round(sh.b); $('fe-sch-x').value = Math.round(sh.x); $('fe-sch-y').value = Math.round(sh.y); $('fe-sch-dek').value = Math.round(sh.o * 100); }
  }, 'change');
  aan('fe-sch-kleur', (n, t) => n.shadowColor(t.value));
  aan('fe-sch-blur', (n, t) => n.shadowBlur(clamp(parseFloat(t.value) || 0, 0, 200)));
  aan('fe-sch-x', (n, t) => n.shadowOffsetX(clamp(parseFloat(t.value) || 0, -200, 200)));
  aan('fe-sch-y', (n, t) => n.shadowOffsetY(clamp(parseFloat(t.value) || 0, -200, 200)));
  aan('fe-sch-dek', (n, t) => n.shadowOpacity(clamp(parseFloat(t.value) / 100, 0.05, 1)));
  aan('fe-img-lock', (n, t) => { n.setAttr('vv', t.checked); zetAnkers(n); }, 'change');
  aan('fe-img-breedte', (n, t) => {
    const v = parseFloat(t.value); if (!(v > 0) || n.getAttr('fk') !== 'img') return;
    const px = clamp(afm.print ? v * PX_MM : v, 4, afm.w * 4), r = n.height() / n.width();
    n.width(px); if (vastVerhouding(n)) n.height(px * r);
  });
  $('fe-img-herstel').onclick = () => {
    const n = gekozen; if (!n || n.getAttr('fk') !== 'img') return; const b = beelden.get(n.getAttr('bid')); if (!b || !b.img.naturalWidth) return;
    n.height(n.width() * b.img.naturalHeight / b.img.naturalWidth); content.batchDraw(); tr.forceUpdate(); vulPaneel(); snapshot();
  };
  const lijst = $('fe-lagenlijst'); let sleepId = null;
  const laagVan = id => content.children.find(c => c.id() === id);
  lijst.addEventListener('click', e => {
    const r = e.target.closest('.fe-laag'); if (!r) return; const n = laagVan(r.dataset.id); if (!n) return;
    const b = e.target.closest('button[data-lv]'); if (b) { laagVerplaats(n, b.dataset.lv === 'up' ? 1 : -1); return; }
    kies(n); tekenLagen();
  });
  lijst.addEventListener('dragstart', e => { const r = e.target.closest('.fe-laag'); if (!r) return; sleepId = r.dataset.id; e.dataTransfer.setData('application/x-fe-laag', sleepId); e.dataTransfer.effectAllowed = 'move'; });
  lijst.addEventListener('dragover', e => {
    if (!sleepId) return; e.preventDefault(); e.dataTransfer.dropEffect = 'move';
    lijst.querySelectorAll('.fe-laag').forEach(x => x.classList.remove('sleep-boven', 'sleep-onder'));
    const r = e.target.closest('.fe-laag'); if (r && r.dataset.id !== sleepId) { const bb = r.getBoundingClientRect(); r.classList.add(e.clientY < bb.top + bb.height / 2 ? 'sleep-boven' : 'sleep-onder'); }
  });
  lijst.addEventListener('drop', e => {
    if (!sleepId) return; e.preventDefault();
    const r = e.target.closest('.fe-laag'), n = laagVan(sleepId); sleepId = null;
    if (r && n) { const bb = r.getBoundingClientRect(); laagNaast(n, laagVan(r.dataset.id), e.clientY < bb.top + bb.height / 2); }
    tekenLagen();
  });
  lijst.addEventListener('dragend', () => { sleepId = null; lijst.querySelectorAll('.fe-laag').forEach(x => x.classList.remove('sleep-boven', 'sleep-onder')); });
  aan('fe-lh', (n, t) => { const v = parseFloat(t.value); if (v > 0) n.lineHeight(clamp(v, 0.8, 3)); });
  aan('fe-vul', (n, t) => { n.fill(t.value); $('fe-geenvul').checked = false; });
  aan('fe-geenvul', (n, t) => n.fill(t.checked ? undefined : $('fe-vul').value), 'change');
  aan('fe-rand', (n, t) => { n.stroke(t.value); if (!n.strokeWidth()) { n.strokeWidth(4); $('fe-randdikte').value = 4; } });
  aan('fe-randdikte', (n, t) => { const v = parseFloat(t.value) || 0; n.strokeWidth(v); if (v > 0 && !n.stroke()) n.stroke($('fe-rand').value); });
  aan('fe-hoek', (n, t) => n.cornerRadius(Math.max(0, parseFloat(t.value) || 0)));
  aan('fe-lijnkleur', (n, t) => n.stroke(t.value));
  aan('fe-lijndikte', (n, t) => { const v = clamp(parseFloat(t.value) || 1, 1, 80); n.strokeWidth(v); n.hitStrokeWidth(Math.max(18, v)); });
  aan('fe-opac', (n, t) => { if (!isLogo(n)) n.opacity(clamp(parseFloat(t.value) / 100, 0.05, 1)); });
  $('fe-vet').onclick = () => { const n = gekozen; if (!n) return; const s = stijl(n); zetStijl(n, !s.vet, s.cur); content.batchDraw(); tr.forceUpdate(); vulPaneel(); snapshot(); };
  $('fe-cursief').onclick = () => { const n = gekozen; if (!n) return; const s = stijl(n); zetStijl(n, s.vet, !s.cur); content.batchDraw(); tr.forceUpdate(); vulPaneel(); snapshot(); };
  document.querySelectorAll('[data-al]').forEach(b => b.onclick = () => { if (!gekozen) return; gekozen.align(b.dataset.al); content.batchDraw(); vulPaneel(); snapshot(); });
  document.querySelectorAll('[data-ul]').forEach(b => b.onclick = () => uitlijn(b.dataset.ul));
  document.querySelectorAll('[data-vg]').forEach(b => b.onclick = () => volgorde(b.dataset.vg));
  document.querySelectorAll('.fe-sw').forEach(sw => sw.addEventListener('click', e => { const b = e.target.closest('button[data-kleur]'); if (!b) return; const inp = $(sw.dataset.voor); inp.value = b.dataset.kleur; inp.dispatchEvent(new Event('input', { bubbles: true })); }));
  $('fe-dup').onclick = dupliceer; $('fe-del').onclick = verwijder;

  document.addEventListener('keydown', e => {
    const typt = /^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement || {}).tagName);
    const ctrl = e.ctrlKey || e.metaKey, k = e.key.toLowerCase();
    if (ctrl && k === 'z' && !typt) { e.preventDefault(); e.shiftKey ? redo() : undo(); return; }
    if (ctrl && k === 'y' && !typt) { e.preventDefault(); redo(); return; }
    if (typt || !gekozen) return;
    if (ctrl && k === 'd') { e.preventDefault(); dupliceer(); }
    else if (k === 'delete' || k === 'backspace') { e.preventDefault(); verwijder(); }
    else if (k === 'escape') kies(null);
    else if (k.startsWith('arrow')) {
      e.preventDefault(); const d = e.shiftKey ? 10 : 1;
      if (k === 'arrowleft') gekozen.x(gekozen.x() - d); else if (k === 'arrowright') gekozen.x(gekozen.x() + d); else if (k === 'arrowup') gekozen.y(gekozen.y() - d); else gekozen.y(gekozen.y() + d);
      content.batchDraw(); tr.forceUpdate(); planSnapshot();
    }
  });
}

// ---------------------------------------------------------------- Starten
async function start() {
  initStage(); koppel();
  try { await Promise.race([Promise.all([document.fonts.load('400 16px "Open Sans"'), document.fonts.load('700 16px "Open Sans"')]), new Promise(r => setTimeout(r, 2500))]); } catch (e) { /* lettertypen niet te laden (geen internet): de browser neemt dan een vervangend lettertype */ }
  await laadMijnFonts();
  let doc = null;
  try { doc = JSON.parse(localStorage.getItem(AUTOKEY) || 'null'); } catch (e) { doc = null; }
  zetPagina(pagina, true);
  if (doc && doc.v === 1 && Array.isArray(doc.items) && doc.items.length) {
    await herstelDoc(doc);
    if (doc.weggelaten) melding(fmt(UI.restored_lost, { n: doc.weggelaten }), 'info');
  } else basisLayout();
  content.batchDraw(); snapshot(); zetKnoppen(); vulPaneel();
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(() => { content.batchDraw(); tr.forceUpdate(); });
  window.FE.klaar = true;
}
window.FE = {
  klaar: false, laatsteExport: null,
  items: () => content.children.map(serialiseer), pagina: () => Object.assign({}, pagina, afm), zoom: () => zoom,
  geschiedenis: () => ({ n: hist.length, pos: hpos }), gekozen: () => gekozen ? serialiseer(gekozen) : null,
  kies: i => kies(content.children[i] || null), stage: () => stage, node: i => content.children[i],
};
start();
})();
</script>
</body>
</html>
