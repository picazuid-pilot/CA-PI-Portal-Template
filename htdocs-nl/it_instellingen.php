<?php
// IT-Instellingen: vinkjes voor de optionele onderdelen. Alleen voor vaste IT.
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib_modules.php';
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if (!heeft_vaste_it() || is_demo_gebruiker()) {
    modules_pagina_melding('Alleen voor IT', 'Deze pagina is alleen voor vaste IT-beheerders.');
}
// De pagina wordt op de server opgebouwd; het script verzamelt alleen de vinkjes en slaat ze op.
$status = modules_status();
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES); };
$namen = [];
foreach ($status['modules'] as $m) $namen[$m['id']] = $m['naam'];
?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>IT-Instellingen — <?= htmlspecialchars(DISTRICT_NAME) ?></title>
<link rel="stylesheet" href="style.css.php" />
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;700&display=swap" rel="stylesheet">
<style>
  .mod-uitleg { color: var(--grey); font-size: 13px; margin: 6px 0 0; line-height: 1.5; }
  .mod-groepen { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 14px; margin-top: 14px; }
  .mod-groep h3 { margin: 0 0 4px; color: var(--primary); font-size: 16px; }
  .mod-basis { font-size: 12.5px; color: var(--grey); margin: 0 0 8px; }
  .mod-rij { display: flex; gap: 10px; align-items: flex-start; padding: 9px 4px; border-top: 1px solid var(--border); cursor: pointer; }
  .mod-rij input { margin-top: 3px; width: 18px; height: 18px; flex: none; accent-color: var(--primary); cursor: pointer; }
  .mod-naam { font-weight: 700; font-size: 14px; color: var(--ink); }
  .mod-tekst small { display: block; color: var(--grey); font-size: 12.5px; margin-top: 2px; line-height: 1.4; }
  .mod-badge { font-size: 11px; background: var(--primary-light-95); color: var(--primary); border-radius: 10px; padding: 1px 8px; margin-left: 6px; font-weight: 600; white-space: nowrap; }
  .mod-balk { position: sticky; bottom: 0; background: var(--white); border: 1px solid var(--border); border-radius: 12px; padding: 10px 14px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-top: 16px; }
  #mod-status { font-size: 13px; color: var(--grey); flex: 1; min-width: 160px; }
  .mod-log { margin: 8px 0 0; padding: 0; list-style: none; font-size: 13px; }
  .mod-log li { padding: 4px 0; border-top: 1px solid var(--border); overflow-wrap: anywhere; }
  .mod-fout { color: #c9432f; font-size: 13px; margin: 4px 0; overflow-wrap: anywhere; }
</style>
</head>
<body>
<?php include __DIR__ . '/partials/topbar.php'; ?>

<div class="container">

  <div class="toolbar">
    <strong>IT-Instellingen</strong>
    <div class="right"><a class="btn-primary" href="index.php">← Dashboard</a></div>
  </div>

  <div class="card">
    <p class="mod-uitleg" style="margin-top:0;">Hier zet je onderdelen van het portaal aan of uit. Zo kan een district klein beginnen, bijvoorbeeld met alleen het klantenbestand, de voorraad en simpel financieel beheer, en later onderdelen erbij zetten.</p>
    <p class="mod-uitleg">Zet je een onderdeel uit, dan verdwijnen de knoppen en tabbladen en kan niemand het meer openen. De gegevens blijven gewoon bewaard: zet je het onderdeel later weer aan, dan staat alles er weer.</p>
  </div>

  <div class="mod-groepen">
  <?php foreach ($status['groepen'] as $g): ?>
    <?php $mods = array_values(array_filter($status['modules'], function ($m) use ($g) { return $m['groep'] === $g['id']; })); ?>
    <?php if ($g['basis'] === '' && !$mods) continue; ?>
    <div class="card mod-groep" data-groep="<?= $e($g['id']) ?>">
      <h3><?= $e($g['titel']) ?></h3>
      <?php if ($g['basis'] !== ''): ?><p class="mod-basis">Altijd aan: <?= $e($g['basis']) ?></p><?php endif; ?>
      <?php foreach ($mods as $m): ?>
      <label class="mod-rij">
        <input type="checkbox" class="mod-vink" data-id="<?= $e($m['id']) ?>" <?= $m['aan'] ? 'checked' : '' ?> />
        <span class="mod-tekst">
          <span class="mod-naam"><?= $e($m['naam']) ?></span><?php if ($m['bron'] === 'los'): ?><span class="mod-badge">los toegevoegd</span><?php endif; ?>
          <?php if ($m['uitleg'] !== ''): ?><small><?= $e($m['uitleg']) ?></small><?php endif; ?>
        </span>
      </label>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
  </div>

  <div class="mod-balk">
    <button class="primary" id="mod-opslaan" onclick="opslaan()">Opslaan</button>
    <button class="secondary" id="mod-alles-aan" onclick="allesZetten(true)">Alles aan</button>
    <button class="secondary" id="mod-alles-uit" onclick="allesZetten(false)">Alles uit</button>
    <span id="mod-status" role="status" aria-live="polite"></span>
  </div>

  <?php if ($status['fouten']): ?>
  <div class="card" style="margin-top:14px;" id="mod-fouten">
    <strong>Modulebestanden die zijn overgeslagen</strong>
    <?php foreach ($status['fouten'] as $f): ?>
    <p class="mod-fout">modules/<?= $e($f['bestand']) ?>: <?= $e($f['fout']) ?></p>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="card" style="margin-top:14px;" id="mod-logboek">
    <strong>Laatste wijzigingen</strong>
    <?php if (!$status['log']): ?>
    <p class="mod-uitleg">Nog geen wijzigingen.</p>
    <?php else: ?>
    <ul class="mod-log">
      <?php foreach ($status['log'] as $l): ?>
      <li><?= $e(modules_tijd($l['tijd'] ?? 0)) ?> — <?= $e($l['door'] ?? '') ?>: <?= $e(implode(', ', array_map(function ($w) use ($namen) {
          return ($namen[$w['module']] ?? $w['module']) . ' ' . (!empty($w['aan']) ? 'aan' : 'uit');
      }, $l['wijzigingen'] ?? []))) ?></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>

</div>

<script>
const vinkjes = () => Array.from(document.querySelectorAll('.mod-vink'));
const stand = () => { const o = {}; vinkjes().forEach(v => { o[v.dataset.id] = v.checked; }); return o; };
let beginstand = stand();
const isGewijzigd = () => { const s = stand(); return Object.keys(s).some(k => s[k] !== beginstand[k]); };
const toonStatus = t => { document.getElementById('mod-status').textContent = t; };
const bijwerken = () => toonStatus(isGewijzigd() ? 'Er zijn wijzigingen die nog niet zijn opgeslagen.' : '');
vinkjes().forEach(v => v.addEventListener('change', bijwerken));

function allesZetten(aan) {
  vinkjes().forEach(v => { v.checked = aan; });
  bijwerken();
}

async function opslaan() {
  const knop = document.getElementById('mod-opslaan');
  knop.disabled = true;
  try {
    const res = await fetch('api_modules.php?action=opslaan', {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ aan: stand() })
    });
    const d = await res.json().catch(() => ({}));
    if (!res.ok) { toonStatus(d.error || 'Opslaan mislukt.'); return; }
    beginstand = stand();
    toonStatus(d.wijzigingen && d.wijzigingen.length ? 'Opgeslagen ✓' : 'Niets gewijzigd.');
    if (d.wijzigingen && d.wijzigingen.length) setTimeout(() => location.reload(), 600);
  } catch (e) {
    toonStatus('Opslaan mislukt.');
  } finally {
    knop.disabled = false;
  }
}

window.addEventListener('beforeunload', e => { if (isGewijzigd()) { e.preventDefault(); e.returnValue = ''; } });
</script>
</body>
</html>
