<?php
require_role(['admin','organisateur','officiel','club','entraineur','nageur']);
$base='index.php?page=rankings';$canScale=in_array($role,['admin','organisateur'],true);
if($_SERVER['REQUEST_METHOD']==='POST'&&$canScale){verify_csrf();$act=$_POST['action']??'';$pdo=db();
 if($act==='save_scale'){
  $pts=$_POST['points']??[];$ok=true;$clean=[];
  if(is_array($pts))foreach($pts as $place=>$p){$place=(int)$place;if($place<1||$p===''||!is_numeric($p)||(int)$p<0){$ok=false;break;}$clean[$place]=(int)$p;}
  if(!$ok||!$clean)flash('Barème invalide : indiquez un nombre de points (≥ 0) pour chaque place.','error');
  else{$pdo->beginTransaction();$upd=$pdo->prepare('INSERT INTO point_scale(place_no,points) VALUES(?,?) ON DUPLICATE KEY UPDATE points=VALUES(points)');foreach($clean as $pl=>$p)$upd->execute([$pl,$p]);$pdo->commit();flash('Barème enregistré. Les classements sont recalculés.');}
 }elseif($act==='add_place'){$n=(int)$pdo->query('SELECT COALESCE(MAX(place_no),0) FROM point_scale')->fetchColumn()+1;$pdo->prepare('INSERT INTO point_scale(place_no,points) VALUES(?,0)')->execute([$n]);flash('Place '.$n.' ajoutée : indiquez ses points puis enregistrez.');}
 elseif($act==='remove_place'){$n=(int)$pdo->query('SELECT COALESCE(MAX(place_no),0) FROM point_scale')->fetchColumn();if($n>1){$pdo->prepare('DELETE FROM point_scale WHERE place_no=?')->execute([$n]);flash('Dernière place supprimée du barème.');}else flash('Le barème doit garder au moins une place.','error');}
 redirect($base.(isset($_POST['competition_id'])?'&competition_id='.(int)$_POST['competition_id']:''));
}
$competitions=competitions_list();
$cid=(int)($_GET['competition_id']??($competitions[0]['id']??0));
$comp=null;foreach($competitions as $c)if((int)$c['id']===$cid)$comp=$c;
$rankings=$comp?competition_rankings($cid):[];
$clubs=club_standings($rankings);$swimmers=swimmer_standings($rankings);$scale=point_scale();
$mine=['club'=>null,'swimmer'=>null];
if($role==='nageur')$mine['swimmer']=(int)($u['swimmer_id']??0);
?>
<section class="panel live-head"><div><b>Classements et points</b><p class="muted">Points attribués selon le barème ci-dessous. Quand une finale existe, les points sont attribués d'après la finale. Ex æquo : même place, mêmes points.</p></div>
<form method="get"><input type="hidden" name="page" value="rankings"><label>Compétition</label><select name="competition_id" onchange="this.form.submit()"><?php foreach($competitions as $c):?><option value="<?=$c['id']?>" <?=$cid===(int)$c['id']?'selected':''?>><?=e($c['name'].' — '.$c['event_date'])?></option><?php endforeach;?></select></form></section>
<?php if(!$comp):?><section class="panel"><p class="muted">Aucune compétition.</p></section><?php else:?>
<div>
<section class="panel"><h3>Classement des clubs</h3><?=export_bar('club_ranking',$competitions,$cid,'Exporter')?><div class="table-wrap"><table><tr><th>Rang</th><th>Club</th><th>Points</th><th>Or</th><th>Argent</th><th>Bronze</th></tr><?php foreach($clubs as $c):?><tr><td><?=e($c['place'])?></td><td><?=e($c['club'])?></td><td class="time"><?=e($c['points'])?></td><td><?=e($c['gold'])?></td><td><?=e($c['silver'])?></td><td><?=e($c['bronze'])?></td></tr><?php endforeach;?></table><?php if(!$clubs):?><p class="muted">Aucun résultat classé pour cette compétition.</p><?php endif;?></div></section>
<section class="panel"><h3>Classement des nageurs</h3><?=export_bar('swimmer_ranking',$competitions,$cid,'Exporter')?><div class="table-wrap"><table><tr><th>Rang</th><th>Nageur</th><th>Club</th><th>Catégorie</th><th>Points</th><th>Or</th><th>Argent</th><th>Bronze</th></tr><?php foreach($swimmers as $s):$hl=($mine['swimmer']!==null&&(int)$s['swimmer_id']===$mine['swimmer'])||(in_array($role,['club','entraineur'],true)&&(int)$s['club_id']===(int)($u['club_id']??-1));?><tr<?=$hl?' class="hl"':''?>><td><?=e($s['place'])?></td><td><?=e($s['name'])?></td><td><?=e($s['club'])?></td><td><?=e($s['category'])?></td><td class="time"><?=e($s['points'])?></td><td><?=e($s['gold'])?></td><td><?=e($s['silver'])?></td><td><?=e($s['bronze'])?></td></tr><?php endforeach;?></table><?php if(!$swimmers):?><p class="muted">Aucun résultat individuel classé.</p><?php endif;?></div></section>
</div>
<section class="panel"><h3>Podiums par épreuve</h3><?php $any=false;foreach($rankings as $e):$pod=array_values(array_filter($e['rows'],fn($r)=>$r['rank']&&$r['rank']<=3));if(!$pod)continue;$any=true;?>
<h4><?=e($e['name'])?> <small class="muted">— <?=e($e['distance'])?> m <?=e($e['stroke'])?><?=$e['sex']!=='Mixte'?' · '.($e['sex']==='F'?'Dames':'Messieurs'):' · Mixte'?></small><?php if($e['phase']==='finale'):?> <span class="pill good">Finale</span><?php endif;?><?php if(!$e['counts']):?> <span class="pill">Points attribués par la finale</span><?php endif;?></h4>
<div class="table-wrap"><table><tr><th>Place</th><th>Nageur / équipe</th><th>Club</th><th>Temps</th><th>Points</th></tr><?php foreach($pod as $r):?><tr><td><?=e($r['rank'])?></td><td><?=e($r['name'])?></td><td><?=e($r['club']??'—')?></td><td class="time"><?=e(fmt_time($r['time_sec']))?></td><td><?=$e['counts']?e($r['points']):'—'?></td></tr><?php endforeach;?></table></div>
<?php endforeach;if(!$any):?><p class="muted">Aucun podium disponible : les résultats apparaîtront ici dès leur saisie.</p><?php endif;?></section>
<?php endif;?>
<section class="panel"><h3>Barème des points</h3>
<?php if($canScale):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="competition_id" value="<?=$cid?>"><div class="scale-grid"><?php foreach($scale as $place=>$pts):?><div><label>Place <?=$place?></label><input type="number" min="0" name="points[<?=$place?>]" value="<?=e($pts)?>"></div><?php endforeach;?></div>
<div class="scale-actions"><button class="btn primary" name="action" value="save_scale">Enregistrer le barème</button><button class="btn light" name="action" value="add_place">+ Ajouter une place</button><button class="btn light" name="action" value="remove_place" onclick="return confirm('Supprimer la dernière place du barème ?')">− Retirer la dernière place</button></div></form>
<p class="small muted">Les places au-delà du barème ne marquent pas de point. Modifier le barème recalcule immédiatement tous les classements.</p>
<?php else:?><div class="table-wrap"><table><tr><?php foreach($scale as $pl=>$p):?><th>Place <?=$pl?></th><?php endforeach;?></tr><tr><?php foreach($scale as $p):?><td><?=e($p)?></td><?php endforeach;?></tr></table></div><?php endif;?></section>
