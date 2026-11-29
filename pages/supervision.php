<?php
require_role(['admin','organisateur','officiel']);
$competitions=db()->query('SELECT id,name,event_date,status FROM competitions ORDER BY event_date DESC')->fetchAll();
$selected=(int)($_GET['competition_id']??($competitions[0]['id']??0));
?>
<section class="panel live-head"><div><span class="live-dot"></span><b>SUPERVISION EN DIRECT</b><p class="muted">Les résultats et statuts se mettent à jour automatiquement toutes les 3 secondes.</p></div><div><label>Compétition</label><select id="liveCompetition"><?php foreach($competitions as $c):?><option value="<?=$c['id']?>" <?=$selected===$c['id']?'selected':''?>><?=e($c['name'])?></option><?php endforeach;?></select></div></section>
<div class="stats" id="liveStats"><div class="stat"><span>Résultats enregistrés</span><strong id="statResults">—</strong></div><div class="stat"><span>Épreuves</span><strong id="statEvents">—</strong></div><div class="stat"><span>Dernière actualisation</span><strong id="statUpdated">—</strong></div></div>
<div id="liveBoard" class="live-board"><div class="panel"><p>Chargement des résultats en direct…</p></div></div>
<script>window.SWIMPRO_LIVE={url:'api/live.php',competition:<?=json_encode($selected)?>};</script>