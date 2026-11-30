
<?php
require_once __DIR__ . '/../lib/observability.php';

require_role(['admin','organisateur','officiel','club','entraineur','nageur']);

$canEdit=in_array($role,['admin','organisateur'],true);
$base='index.php?page=heats';

if($_SERVER['REQUEST_METHOD']==='POST' && $canEdit){
 verify_csrf();
 $pdo=db();
 $action=$_POST['action']??'generate';

 if($action==='generate'){
  $eventId=(int)($_POST['event_id']??0);

  [$ok,$msg]=generate_heats_for_event($pdo,$eventId);

  app_log(
   $ok?'INFO':'WARNING',
   $ok?'Séries générées':'Échec de génération des séries',
   ['event_id'=>$eventId]
  );

  flash($msg,$ok?'success':'error');

 }elseif($action==='move_lane'){
  // Déplacer un nageur / une équipe vers un autre couloir de la même série : échange automatique si le couloir est occupé.
  $laneId=(int)($_POST['lane_id']??0);
  $target=(int)($_POST['lane_no']??0);

  $q=$pdo->prepare('SELECT hl.id,hl.heat_id,hl.lane_no,c.lanes FROM heat_lanes hl JOIN heats h ON h.id=hl.heat_id JOIN events e ON e.id=h.event_id JOIN competitions c ON c.id=e.competition_id WHERE hl.id=?');
  $q->execute([$laneId]);
  $cur=$q->fetch();

  if(!$cur)flash('Couloir introuvable.','error');

  elseif($target<1||$target>(int)$cur['lanes'])flash('Couloir invalide : choisissez un couloir entre 1 et '.(int)$cur['lanes'].'.','error');

  elseif($target===(int)$cur['lane_no'])flash('Le nageur est déjà dans ce couloir.','error');

  else{
   $q=$pdo->prepare('SELECT id FROM heat_lanes WHERE heat_id=? AND lane_no=?');
   $q->execute([$cur['heat_id'],$target]);
   $other=$q->fetchColumn();

   $pdo->beginTransaction();

   try{
    if($other){
     $pdo->prepare('UPDATE heat_lanes SET lane_no=0 WHERE id=?')->execute([$cur['id']]);
     $pdo->prepare('UPDATE heat_lanes SET lane_no=? WHERE id=?')->execute([$cur['lane_no'],$other]);
     $pdo->prepare('UPDATE heat_lanes SET lane_no=? WHERE id=?')->execute([$target,$cur['id']]);
    }else{
     $pdo->prepare('UPDATE heat_lanes SET lane_no=? WHERE id=?')->execute([$target,$cur['id']]);
    }

    $pdo->commit();

    app_log('INFO','Couloir déplacé',[
     'lane_id'=>$laneId,
     'heat_id'=>(int)$cur['heat_id'],
     'target_lane'=>$target
    ]);

    flash($other?'Échange effectué : le couloir '.$target.' était occupé, les deux places ont été inversées.':'Déplacé vers le couloir '.$target.'.');

   }catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();

    app_log('ERROR','Échec du déplacement d’un couloir',[
     'lane_id'=>$laneId
    ]);

    flash('Déplacement impossible.','error');
   }
  }

 }elseif($action==='remove_lane'){
  $laneId=(int)($_POST['lane_id']??0);

  $q=$pdo->prepare('SELECT id,heat_id FROM heat_lanes WHERE id=?');
  $q->execute([$laneId]);
  $cur=$q->fetch();

  if(!$cur)flash('Couloir introuvable.','error');

  else{
   $pdo->beginTransaction();

   try{
    $pdo->prepare('DELETE FROM heat_lanes WHERE id=?')->execute([$laneId]);

    $left=$pdo->prepare('SELECT COUNT(*) FROM heat_lanes WHERE heat_id=?');
    $left->execute([$cur['heat_id']]);

    if((int)$left->fetchColumn()===0){
     $pdo->prepare('DELETE FROM heats WHERE id=?')->execute([$cur['heat_id']]);
    }

    $pdo->commit();

    app_log('INFO','Couloir retiré d’une série',[
     'lane_id'=>$laneId,
     'heat_id'=>(int)$cur['heat_id']
    ]);

    flash('Retiré de la série (son engagement et son résultat éventuel sont conservés).');

   }catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();

    app_log('ERROR','Échec du retrait d’un couloir',[
     'lane_id'=>$laneId
    ]);

    flash('Retrait impossible.','error');
   }
  }

 }elseif($action==='create_final'){
  $eventId=(int)($_POST['event_id']??0);
  $number=(int)($_POST['n']??8);

  [$ok,$msg]=create_final($pdo,$eventId,$number);

  app_log(
   $ok?'INFO':'WARNING',
   $ok?'Finale créée':'Échec de création de finale',
   ['event_id'=>$eventId,'number'=>$number]
  );

  flash($msg,$ok?'success':'error');
 }

 redirect($base);
}

$eventRows=db()->query('SELECT e.id,e.name,e.distance,e.stroke,e.relay,e.phase,c.name competition FROM events e JOIN competitions c ON c.id=e.competition_id ORDER BY c.event_date DESC,e.id')->fetchAll();

$comps=competitions_list();
?>

<?php if($canEdit):?>
<section class="panel">
 <h3>Générer les séries</h3>

 <form method="post" class="form-grid">
  <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
  <input type="hidden" name="action" value="generate">

  <div class="span2">
   <label>Épreuve</label>
   <select name="event_id" required>
    <?php foreach($eventRows as $ev):?>
     <option value="<?=$ev['id']?>">
      <?=e($ev['competition'].' — '.$ev['name'].' '.$ev['distance'].' m '.$ev['stroke'].((int)$ev['relay']?' (relais)':'').($ev['phase']==='finale'?' — finale':''))?>
     </option>
    <?php endforeach;?>
   </select>
  </div>

  <div>
   <button class="btn primary">Générer / régénérer</button>
  </div>
 </form>

 <p class="small muted">
  Les meilleurs temps sont placés au centre (couloirs 4, 5, 3, 6…).
  Fonctionne pour les épreuves individuelles et les relais (équipes complètes uniquement).
  La série la plus lente évite de n'avoir qu'un seul nageur quand c'est possible.
  La régénération remplace la répartition des couloirs.
  Les résultats associés sont conservés, mais vérifiez les séries avant de poursuivre.
 </p>
</section>
<?php endif;?>

<section class="panel">
 <h3>Séries et couloirs</h3>

 <?=export_bar('heats',$comps,0,'Exporter les séries')?>

 <?php
 $scope=['club'=>null,'swimmer'=>null];

 if($role==='nageur'){
  $scope['swimmer']=(int)($u['swimmer_id']??0);
 }
 elseif(in_array($role,['club','entraineur'],true)){
  $scope['club']=(int)($u['club_id']??0);
 }

 $rows=lane_rows(null,$scope);

 $lastEvent=0;
 $lastHeat='';

 foreach($rows as $r){

  if((int)$r['event_id']!==$lastEvent){

   if($lastHeat!=='')echo '</table></div>';

   $lastEvent=(int)$r['event_id'];
   $lastHeat='';

   echo '<div class="event-bar"><b>'.e($r['competition'].' — '.$r['event_name']).'</b>';

   if($r['phase']==='finale')echo ' <span class="pill good">Finale</span>';

   if((int)$r['relay']===1)echo ' <span class="pill">Relais</span>';

   if($canEdit&&$r['phase']!=='finale'){
    echo '<form class="inline final-form" method="post" onsubmit="return confirm(\'Qualifier les meilleurs temps et créer (ou recréer) la finale de cette épreuve ?\')"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="create_final"><input type="hidden" name="event_id" value="'.(int)$r['event_id'].'"><label class="inline-label">Finalistes</label><input type="number" name="n" min="1" max="'.(int)$r['lanes'].'" value="'.min(8,(int)$r['lanes']).'" class="mini"><button class="btn light">Qualifier et créer la finale</button>'.((int)$r['has_final']>0?' <span class="pill pending">Finale déjà créée</span>':'').'</form>';
   }

   echo '</div>';
  }

  $key=$r['event_id'].'|'.$r['heat_no'];

  if($key!==$lastHeat){

   if($lastHeat!=='')echo '</table></div>';

   echo '<h4>'.e($r['competition'].' — '.$r['event_name'].' — Série '.$r['heat_no']).'</h4><div class="table-wrap"><table><tr><th>Couloir</th><th>'.((int)$r['relay']===1?'Équipe':'Nageur').'</th><th>Club</th><th>Engagement</th>'.($canEdit?'<th>Actions</th>':'').'</tr>';

   $lastHeat=$key;
  }

  echo '<tr><td>'.e($r['lane_no']).'</td><td>'.e($r['name']).($r['members']!==''?'<small class="block muted">'.e($r['members']).'</small>':'').'</td><td>'.e($r['club']??'—').'</td><td>'.e(fmt_time($r['seed_time'])).'</td>';

  if($canEdit){

   echo '<td class="actions"><form class="inline" method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="move_lane"><input type="hidden" name="lane_id" value="'.(int)$r['lane_id'].'"><select name="lane_no" class="mini" title="Nouveau couloir">';

   for($i=1;$i<=(int)$r['lanes'];$i++){
    echo '<option value="'.$i.'"'.($i===(int)$r['lane_no']?' selected':'').'>'.$i.'</option>';
   }

   echo '</select> <button class="link">Déplacer</button></form><form class="inline" method="post" onsubmit="return confirm(\'Retirer de cette série ?\')"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="remove_lane"><input type="hidden" name="lane_id" value="'.(int)$r['lane_id'].'"><button class="link danger">Retirer</button></form></td>';
  }

  echo '</tr>';
 }

 if($lastHeat!=='')echo '</table></div>';

 if(!$rows)echo '<p class="muted">Aucune série générée.</p>';
 ?>

</section>
