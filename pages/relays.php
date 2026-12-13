<?php
require_role(['admin','organisateur','club','entraineur']);
$clubScope=in_array($role,['club','entraineur'],true);$myClub=(int)($u['club_id']??0);$base='index.php?page=relays';

/** Valide une équipe de relais. Retourne un message d'erreur ou null. */
function validate_relay_team(array $ev,int $clubId,array $members,int $excludeTeam): ?string {
    $size=(int)$ev['relay_size'];
    if((int)$ev['relay']!==1)return 'Cette épreuve n\'est pas un relais.';
    if($clubId<=0)return 'Choisissez le club de l\'équipe.';
    $members=array_values(array_filter(array_map('intval',$members)));
    if(count($members)!==$size)return 'Une équipe de relais compte exactement '.$size.' nageurs.';
    if(count(array_unique($members))!==$size)return 'Un même nageur ne peut pas apparaître deux fois dans l\'équipe.';
    $in=implode(',',array_fill(0,$size,'?'));
    $q=db()->prepare("SELECT id,first_name,last_name,sex,birth_date,club_id FROM swimmers WHERE id IN ($in)");$q->execute($members);$sw=$q->fetchAll();
    if(count($sw)!==$size)return 'Un des nageurs sélectionnés est introuvable.';
    $m=0;$f=0;
    foreach($sw as $s){
        $who=$s['first_name'].' '.$s['last_name'];
        if((int)$s['club_id']!==$clubId)return $who.' n\'appartient pas au club de l\'équipe.';
        if($ev['sex']!=='Mixte'&&$s['sex']!==$ev['sex'])return $who.' : le sexe ne correspond pas à cette épreuve ('.($ev['sex']==='F'?'féminin':'masculin').').';
        $ce=category_error($ev['category_id']!==null?(int)$ev['category_id']:null,$s['birth_date'],$ev['event_date'],$who);
        if($ce!==null)return $ce;
        if($s['sex']==='M')$m++;else $f++;
    }
    if($ev['sex']==='Mixte'&&abs($m-$f)>($size%2))return 'Un relais mixte doit être équilibré : '.($size%2?'à un nageur près':'autant de filles que de garçons').' (équipe actuelle : '.$f.' fille(s), '.$m.' garçon(s)).';
    $q=db()->prepare("SELECT s.first_name,s.last_name FROM relay_members rm JOIN swimmers s ON s.id=rm.swimmer_id WHERE rm.event_id=? AND rm.swimmer_id IN ($in) AND rm.team_id<>?");$q->execute(array_merge([(int)$ev['id']],$members,[$excludeTeam]));
    if($dup=$q->fetch())return $dup['first_name'].' '.$dup['last_name'].' participe déjà à un autre relais de cette épreuve (un seul relais par nageur et par épreuve).';
    $q=db()->prepare('SELECT COUNT(*) FROM relay_teams WHERE event_id=? AND id<>?');$q->execute([(int)$ev['id'],$excludeTeam]);
    if((int)$q->fetchColumn()>=(int)$ev['max_entries'])return 'Le nombre maximal d\'équipes est atteint pour cette épreuve ('.(int)$ev['max_entries'].').';
    return null;
}

if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$action=$_POST['action']??'save';$id=(int)($_POST['id']??0);
 // propriété d'une équipe existante (rôles club / entraîneur)
 if($id){$q=db()->prepare('SELECT id,club_id,event_id FROM relay_teams WHERE id=?');$q->execute([$id]);$cur=$q->fetch();
  if(!$cur||($clubScope&&(int)$cur['club_id']!==$myClub)){http_response_code(403);exit('Équipe introuvable ou accès interdit.');}}
 if($action==='delete'){db()->prepare('DELETE FROM relay_teams WHERE id=?')->execute([$id]);flash('Équipe de relais supprimée (avec ses couloirs et son résultat).');redirect($base);}
 $eventId=(int)($_POST['event_id']??0);$clubId=$clubScope?$myClub:(int)($_POST['club_id']??0);
 $name=trim($_POST['name']??'');$seedRaw=trim($_POST['seed_time']??'');$seed=$seedRaw===''?null:parse_time($seedRaw);$status=$_POST['status']??'engagé';$members=$_POST['members']??[];if(!is_array($members))$members=[];
 $q=db()->prepare('SELECT e.*,c.status competition_status,c.deadline,c.event_date FROM events e JOIN competitions c ON c.id=e.competition_id WHERE e.id=?');$q->execute([$eventId]);$ev=$q->fetch();
 $err=null;
 if(!$ev)$err='Épreuve introuvable.';
 elseif($seedRaw!==''&&$seed===null)$err='Temps invalide. Exemple : 03:58.40 ou 58.45.';
 elseif(!in_array($status,['engagé','DNS','DSQ'],true))$err='Statut invalide.';
 elseif(!$id&&$ev['competition_status']!=='open')$err='Les engagements sont fermés.';
 elseif(!$id&&$ev['deadline']&&$ev['deadline']<date('Y-m-d'))$err='La date limite est dépassée.';
 else $err=validate_relay_team($ev,$clubId,$members,$id);
 if($err){flash($err,'error');redirect($id?$base.'&edit='.$id:$base);}
 if($name==='')$name=null;
 $pdo=db();$pdo->beginTransaction();
 try{
  if(!$name){$q=$pdo->prepare('SELECT name FROM clubs WHERE id=?');$q->execute([$clubId]);$cn=$q->fetchColumn()?:'Équipe';$q=$pdo->prepare('SELECT COUNT(*) FROM relay_teams WHERE event_id=? AND club_id=? AND id<>?');$q->execute([$eventId,$clubId,$id]);$name=$cn.' '.chr(65+min(25,(int)$q->fetchColumn()));}
  if($id){
   $pdo->prepare('DELETE FROM heat_lanes WHERE team_id=?')->execute([$id]);$pdo->prepare('DELETE FROM results WHERE team_id=?')->execute([$id]);
   $pdo->prepare('DELETE FROM relay_members WHERE team_id=?')->execute([$id]);
   $pdo->prepare('UPDATE relay_teams SET event_id=?,club_id=?,name=?,seed_time=?,status=? WHERE id=?')->execute([$eventId,$clubId,$name,$seed,$status,$id]);$tid=$id;
  }else{
   $pdo->prepare('INSERT INTO relay_teams(event_id,club_id,name,seed_time,status) VALUES(?,?,?,?,?)')->execute([$eventId,$clubId,$name,$seed,$status]);$tid=(int)$pdo->lastInsertId();
  }
  $ins=$pdo->prepare('INSERT INTO relay_members(team_id,event_id,swimmer_id,leg_no) VALUES(?,?,?,?)');
  foreach(array_values(array_map('intval',$members)) as $i=>$sid)$ins->execute([$tid,$eventId,$sid,$i+1]);
  $pdo->commit();
  flash($id?'Équipe modifiée. Ses anciennes séries et son résultat ont été réinitialisés pour éviter une incohérence.':'Équipe de relais enregistrée.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('Enregistrement impossible : '.($e instanceof PDOException&&$e->getCode()==='23000'?'un nageur participe déjà à un relais de cette épreuve.':'données invalides.'),'error');}
 redirect($base);
}

$edit=null;$editMembers=[];
if(isset($_GET['edit'])){$q=db()->prepare('SELECT * FROM relay_teams WHERE id=?');$q->execute([(int)$_GET['edit']]);$edit=$q->fetch();
 if(!$edit||($clubScope&&(int)$edit['club_id']!==$myClub)){http_response_code(403);exit('Équipe introuvable ou accès interdit.');}
 foreach(relay_members_of((int)$edit['id']) as $m)$editMembers[]=(int)$m['id'];}

$sql="SELECT e.id,e.name,e.distance,e.stroke,e.sex,e.relay_size,e.category_id,e.max_entries,c.name competition FROM events e JOIN competitions c ON c.id=e.competition_id WHERE e.relay=1 AND (c.status='open' OR e.id=?) ORDER BY c.event_date,e.name";
$q=db()->prepare($sql);$q->execute([(int)($edit['event_id']??0)]);$events=$q->fetchAll();
$sql='SELECT s.id,s.first_name,s.last_name,s.license_no,s.sex,s.birth_date,s.club_id FROM swimmers s';$args=[];
if($clubScope){$sql.=' WHERE s.club_id=?';$args[]=$myClub;}else{$sql.=' WHERE s.club_id IS NOT NULL';}
$sql.=' ORDER BY s.last_name,s.first_name';$q=db()->prepare($sql);$q->execute($args);$swimmers=$q->fetchAll();
$clubs=$clubScope?[]:db()->query('SELECT id,name FROM clubs ORDER BY name')->fetchAll();
$maxLegs=4;foreach($events as $ev)$maxLegs=max($maxLegs,(int)$ev['relay_size']);
$rsql="SELECT rt.*,ev.name event_name,ev.distance,ev.stroke,ev.sex event_sex,ev.relay_size,co.name competition,cl.name club FROM relay_teams rt JOIN events ev ON ev.id=rt.event_id JOIN competitions co ON co.id=ev.competition_id LEFT JOIN clubs cl ON cl.id=rt.club_id";$rargs=[];
if($clubScope){$rsql.=' WHERE rt.club_id=?';$rargs[]=$myClub;}
$rsql.=' ORDER BY co.event_date DESC,ev.name,rt.name';$q=db()->prepare($rsql);$q->execute($rargs);$teams=$q->fetchAll();
?>
<?php if($clubScope&&$myClub<=0):?><section class="panel"><p>Votre compte n'est associé à aucun club : vous ne pouvez pas composer d'équipe de relais.</p></section><?php else:?>
<section class="panel"><h3><?=$edit?'Modifier une équipe de relais':'Composer une équipe de relais'?></h3>
<?php if(!$events):?><p class="muted">Aucune épreuve de relais ouverte aux engagements. Créez d'abord une épreuve cochée « Relais » dans la page Épreuves.</p><?php else:?>
<form method="post" class="form-grid" id="relayForm"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=e($edit['id']??'')?>">
<div class="span2"><label>Épreuve de relais</label><select name="event_id" id="relayEvent" required><option value="">Sélectionner une épreuve</option><?php foreach($events as $ev):$cat=category_by_id($ev['category_id']!==null?(int)$ev['category_id']:null);?><option value="<?=$ev['id']?>" data-size="<?=(int)$ev['relay_size']?>" <?=((int)($edit['event_id']??0)===(int)$ev['id'])?'selected':''?>><?=e($ev['competition'].' — '.$ev['name'].' ('.$ev['distance'].' m '.$ev['stroke'].', '.($ev['sex']==='F'?'Dames':($ev['sex']==='M'?'Messieurs':'Mixte')).', '.$ev['relay_size'].' nageurs'.($cat?', '.$cat['name']:'').')')?></option><?php endforeach;?></select></div>
<?php if(!$clubScope):?><div><label>Club</label><select name="club_id" id="relayClub" required><option value="">Sélectionner un club</option><?php foreach($clubs as $c):?><option value="<?=$c['id']?>" <?=((int)($edit['club_id']??0)===(int)$c['id'])?'selected':''?>><?=e($c['name'])?></option><?php endforeach;?></select></div><?php endif;?>
<div><label>Nom de l'équipe (facultatif)</label><input name="name" value="<?=e($edit['name']??'')?>" placeholder="Club A"></div>
<div><label>Temps d'engagement (facultatif)</label><input name="seed_time" placeholder="03:58.40" value="<?=e(isset($edit['seed_time'])&&$edit['seed_time']!==null?fmt_time($edit['seed_time']):'')?>"></div>
<div><label>Statut</label><select name="status"><?php foreach(['engagé'=>'Engagé','DNS'=>'DNS','DSQ'=>'DSQ'] as $k=>$v):?><option value="<?=$k?>" <?=($edit['status']??'engagé')===$k?'selected':''?>><?=$v?></option><?php endforeach;?></select></div>
<?php for($i=0;$i<$maxLegs;$i++):?><div class="leg" data-leg="<?=$i+1?>"><label>Nageur n°<?=$i+1?></label><select name="members[]" class="leg-select"><option value="">— Choisir —</option><?php foreach($swimmers as $s):?><option value="<?=$s['id']?>" data-club="<?=$s['club_id']?>" data-sex="<?=e($s['sex'])?>" <?=(($editMembers[$i]??0)===(int)$s['id'])?'selected':''?>><?=e($s['last_name'].' '.$s['first_name'].' ('.$s['sex'].', '.date('Y',strtotime($s['birth_date'])).')')?></option><?php endforeach;?></select></div><?php endfor;?>
<div class="span2"><p class="small muted">Contrôles automatiques : nageurs du même club, sexe de l'épreuve (relais mixte équilibré), catégorie d'âge, un seul relais par nageur et par épreuve, nombre maximal d'équipes.</p><button class="btn primary"><?=$edit?'Enregistrer les modifications':'Enregistrer l\'équipe'?></button><?php if($edit):?> <a class="btn light" href="<?=$base?>">Annuler</a><?php endif;?></div></form>
<script>
(function(){
 var ev=document.getElementById('relayEvent'),club=document.getElementById('relayClub'),legs=[].slice.call(document.querySelectorAll('#relayForm .leg'));
 function refresh(){
  var o=ev.options[ev.selectedIndex],size=o?(parseInt(o.getAttribute('data-size'))||0):0;
  var c=club?club.value:null;
  legs.forEach(function(l,i){
   var sel=l.querySelector('select'),show=size===0?i<4:i<size;
   l.style.display=show?'':'none';sel.disabled=!show;
   [].forEach.call(sel.options,function(o){if(!o.value)return;var ok=!c||o.getAttribute('data-club')===c;o.hidden=!ok;o.disabled=!ok;if(!ok&&o.selected)sel.value='';});
  });
 }
 ev.addEventListener('change',refresh);if(club)club.addEventListener('change',refresh);refresh();
})();
</script>
<?php endif;?></section>
<section class="panel"><h3>Équipes de relais</h3><?=export_bar('entries',competitions_list(),0,'Exporter les engagements')?><div class="table-wrap"><table><tr><th>Compétition</th><th>Épreuve</th><th>Équipe</th><th>Club</th><th>Nageurs</th><th>Temps</th><th>Statut</th><th>Actions</th></tr><?php foreach($teams as $t):$m=relay_members_of((int)$t['id']);?><tr><td><?=e($t['competition'])?></td><td><?=e($t['event_name'].' ('.$t['distance'].' m)')?></td><td><?=e($t['name'])?></td><td><?=e($t['club']??'—')?></td><td><?=e(implode(', ',array_map(fn($x)=>$x['first_name'].' '.$x['last_name'],$m)))?><?php if(count($m)!==(int)$t['relay_size']):?> <span class="pill pending">Incomplète (<?=count($m)?>/<?=(int)$t['relay_size']?>)</span><?php endif;?></td><td><?=e(fmt_time($t['seed_time']))?></td><td><span class="pill"><?=e($t['status'])?></span></td><td class="actions"><a class="link" href="<?=$base?>&edit=<?=$t['id']?>">Modifier</a><form class="inline" method="post" onsubmit="return confirm('Supprimer cette équipe de relais ?')"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$t['id']?>"><button class="link danger">Supprimer</button></form></td></tr><?php endforeach;?></table><?php if(!$teams):?><p class="muted">Aucune équipe de relais enregistrée.</p><?php endif;?></div></section>
<?php endif;?>
