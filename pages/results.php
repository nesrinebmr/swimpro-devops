
<?php
require_once __DIR__ . '/../lib/observability.php';

require_role(['admin','organisateur','officiel','club','entraineur','nageur']);

$canEdit=in_array($role,['admin','organisateur','officiel'],true);
$base='index.php?page=results';

if($_SERVER['REQUEST_METHOD']==='POST' && $canEdit){
 verify_csrf();
 $action=$_POST['action']??'save';
 $pdo=db();

 if($action==='delete'){
  $deleteId=(int)($_POST['id']??0);

  $pdo->prepare('DELETE FROM results WHERE id=?')->execute([$deleteId]);

  app_log('INFO','Résultat supprimé',[
   'result_id'=>$deleteId
  ]);

  flash('Résultat supprimé. Le nageur ou l’équipe réapparaît dans la liste des résultats à saisir.');
  redirect($base);
 }

 $status=$_POST['status']??'OK';
 $time=parse_time($_POST['time']??'');
 $resultId=(int)($_POST['result_id']??0);

 $target=(string)($_POST['entry_id']??'');
 $entry=0;
 $team=0;

 if(strpos($target,'team:')===0){
  $team=(int)substr($target,5);
 }else{
  $entry=(int)$target;
 }

 if($resultId){
  // modification d'un résultat existant : on retrouve son engagement / son équipe
  $q=$pdo->prepare('SELECT entry_id,team_id FROM results WHERE id=?');
  $q->execute([$resultId]);
  $cur=$q->fetch();

  if($cur){
   $entry=(int)$cur['entry_id'];
   $team=(int)$cur['team_id'];
  }else{
   $entry=0;
   $team=0;
  }
 }

 $exists=false;

 if($team){
  $q=$pdo->prepare('SELECT COUNT(*) FROM relay_teams WHERE id=?');
  $q->execute([$team]);
  $exists=(int)$q->fetchColumn()>0;
 }
 elseif($entry){
  $q=$pdo->prepare('SELECT COUNT(*) FROM entries WHERE id=?');
  $q->execute([$entry]);
  $exists=(int)$q->fetchColumn()>0;
 }

 if(!$exists||!in_array($status,['OK','DNS','DSQ'],true)||($status==='OK'&&$time===null)){
  flash('Résultat invalide. Pour un résultat OK, saisissez un temps valide.','error');
 }
 else{
  $t=$status==='OK'?$time:null;

  if($resultId){
   $pdo->prepare('UPDATE results SET time_sec=?,status=?,updated_by=? WHERE id=?')->execute([$t,$status,(int)$u['id'],$resultId]);

   app_log('INFO','Résultat modifié',[
    'result_id'=>$resultId
   ]);

   flash('Résultat modifié.');
  }
  elseif($team){
   $pdo->prepare('INSERT INTO results(team_id,time_sec,status,updated_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE time_sec=VALUES(time_sec),status=VALUES(status),updated_by=VALUES(updated_by)')->execute([$team,$t,$status,(int)$u['id']]);

   app_log('INFO','Résultat de relais enregistré',[
    'team_id'=>$team
   ]);

   flash('Résultat du relais enregistré. Il est maintenant visible dans la supervision live.');
  }
  else{
   $pdo->prepare('INSERT INTO results(entry_id,time_sec,status,updated_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE time_sec=VALUES(time_sec),status=VALUES(status),updated_by=VALUES(updated_by)')->execute([$entry,$t,$status,(int)$u['id']]);

   app_log('INFO','Résultat enregistré',[
    'entry_id'=>$entry
   ]);

   flash('Résultat enregistré. Il est maintenant visible dans la supervision live.');
  }
 }

 redirect($base);
}

$edit=null;
$editLabel='';

if($canEdit&&isset($_GET['edit'])){
 $q=db()->prepare('SELECT * FROM results WHERE id=?');
 $q->execute([(int)$_GET['edit']]);
 $edit=$q->fetch();

 if($edit){
  if($edit['team_id']){
   $q=db()->prepare('SELECT rt.name,ev.name event_name,co.name competition FROM relay_teams rt JOIN events ev ON ev.id=rt.event_id JOIN competitions co ON co.id=ev.competition_id WHERE rt.id=?');
   $q->execute([$edit['team_id']]);
   $x=$q->fetch();

   $editLabel=$x?$x['competition'].' — '.$x['event_name'].' — '.$x['name']:'';
  }
  else{
   $q=db()->prepare('SELECT s.first_name,s.last_name,ev.name event_name,co.name competition FROM entries en JOIN swimmers s ON s.id=en.swimmer_id JOIN events ev ON ev.id=en.event_id JOIN competitions co ON co.id=ev.competition_id WHERE en.id=?');
   $q->execute([$edit['entry_id']]);
   $x=$q->fetch();

   $editLabel=$x?$x['competition'].' — '.$x['event_name'].' — '.$x['first_name'].' '.$x['last_name']:'';
  }
 }
}

$entries=db()->query("SELECT en.id,ev.name event_name,ev.distance,co.name competition,s.first_name,s.last_name,cl.name club FROM entries en JOIN events ev ON ev.id=en.event_id JOIN competitions co ON co.id=ev.competition_id JOIN swimmers s ON s.id=en.swimmer_id LEFT JOIN clubs cl ON cl.id=s.club_id LEFT JOIN results r ON r.entry_id=en.id WHERE r.id IS NULL AND en.status='engagé' ORDER BY co.event_date,ev.name,s.last_name")->fetchAll();

$teams=db()->query("SELECT rt.id,rt.name,ev.name event_name,co.name competition FROM relay_teams rt JOIN events ev ON ev.id=rt.event_id JOIN competitions co ON co.id=ev.competition_id LEFT JOIN results r ON r.team_id=rt.id WHERE r.id IS NULL AND rt.status='engagé' AND (SELECT COUNT(*) FROM relay_members m WHERE m.team_id=rt.id)=ev.relay_size ORDER BY co.event_date,ev.name,rt.name")->fetchAll();
?>

<?php if($canEdit):?>
<section class="panel">
 <h3><?=$edit?'Modifier un résultat':'Saisir un résultat'?></h3>

 <form method="post" class="form-grid">
  <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="result_id" value="<?=e($edit['id']??'')?>">

  <div class="span2">
   <label>Nageur / équipe / épreuve</label>

   <?php if($edit):?>
    <input value="<?=e($editLabel)?>" disabled>
   <?php else:?>
    <select name="entry_id" required>
     <?php foreach($entries as $r):?>
      <option value="<?=$r['id']?>">
       <?=e($r['competition'].' — '.$r['event_name'].' — '.$r['first_name'].' '.$r['last_name'].' ('.$r['club'].')')?>
      </option>
     <?php endforeach;?>

     <?php if($teams):?>
      <optgroup label="Relais">
       <?php foreach($teams as $t):?>
        <option value="team:<?=$t['id']?>">
         <?=e($t['competition'].' — '.$t['event_name'].' — '.$t['name'])?>
        </option>
       <?php endforeach;?>
      </optgroup>
     <?php endif;?>
    </select>
   <?php endif;?>
  </div>

  <div>
   <label>Temps réalisé</label>
   <input name="time" placeholder="01:08.42" value="<?=e(isset($edit['time_sec'])&&$edit['time_sec']!==null?fmt_time($edit['time_sec']):'')?>">
  </div>

  <div>
   <label>Statut</label>
   <select name="status">
    <?php foreach(['OK','DNS','DSQ'] as $st):?>
     <option <?=($edit['status']??'OK')===$st?'selected':''?>><?=$st?></option>
    <?php endforeach;?>
   </select>
  </div>

  <div>
   <button class="btn primary">
    <?=$edit?'Enregistrer les modifications':'Enregistrer le résultat'?>
   </button>

   <?php if($edit):?>
    <a class="btn light" href="<?=$base?>">Annuler</a>
   <?php endif;?>
  </div>
 </form>
</section>
<?php endif;?>

<section class="panel">
 <h3>Classements enregistrés</h3>

 <?=export_bar('results',competitions_list(),0,'Exporter les résultats')?>

 <?php
 $mySw=$role==='nageur'?(int)($u['swimmer_id']??0):null;
 $myClub=in_array($role,['club','entraineur'],true)?(int)($u['club_id']??0):null;

 $lines=[];

 foreach(competitions_list() as $co){
  foreach(competition_rankings((int)$co['id']) as $ev){
   foreach($ev['rows'] as $r){

    if($mySw!==null){
     if($r['kind']==='swimmer'){
      if((int)$r['swimmer_id']!==$mySw)continue;
     }
     else{
      $ids=array_map(fn($m)=>(int)$m['id'],relay_members_of((int)$r['team_id']));
      if(!in_array($mySw,$ids,true))continue;
     }
    }

    if($myClub!==null&&(int)$r['club_id']!==$myClub)continue;

    $lines[]=[
     'competition'=>$co['name'],
     'event'=>$ev['name'].' ('.$ev['distance'].' m)'.($ev['phase']==='finale'?' — Finale':'').($r['kind']==='relay'?' — Relais':''),
     'r'=>$r
    ];
   }
  }
 }
 ?>

 <div class="table-wrap">
  <table>
   <tr>
    <th>Compétition</th>
    <th>Épreuve</th>
    <th>Rang</th>
    <th>Nageur / équipe</th>
    <th>Club</th>
    <th>Série / couloir</th>
    <th>Temps</th>
    <th>Statut</th>
    <?php if($canEdit):?>
     <th>Actions</th>
    <?php endif;?>
   </tr>

   <?php foreach($lines as $l):$r=$l['r'];?>
   <tr>
    <td><?=e($l['competition'])?></td>
    <td><?=e($l['event'])?></td>
    <td><?=$r['rank']!==null?e($r['rank']):'—'?></td>
    <td><?=e($r['name'])?></td>
    <td><?=e($r['club']??'—')?></td>
    <td><?=e($r['heat_no']?:'—')?> / <?=e($r['lane_no']?:'—')?></td>
    <td><?=e(fmt_time($r['time_sec']))?></td>
    <td><span class="pill"><?=e($r['status'])?></span></td>

    <?php if($canEdit):?>
    <td class="actions">
     <a class="link" href="<?=$base?>&edit=<?=(int)$r['result_id']?>">Modifier</a>

     <form class="inline" method="post" onsubmit="return confirm('Supprimer ce résultat ?')">
      <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" value="<?=(int)$r['result_id']?>">
      <button class="link danger">Supprimer</button>
     </form>
    </td>
    <?php endif;?>
   </tr>
   <?php endforeach;?>
  </table>

  <?php if(!$lines):?>
   <p class="muted">Aucun résultat enregistré.</p>
  <?php endif;?>
 </div>
</section>
