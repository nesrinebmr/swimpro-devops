
<?php
require_once __DIR__ . '/../lib/observability.php';

require_role(['admin','organisateur','club','entraineur']);
$clubScope=in_array($role,['club','entraineur'],true);
$base='index.php?page=entries';

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $action=$_POST['action']??'save';
    $id=(int)($_POST['id']??0);

    if($action==='delete'){
        $sql='DELETE en FROM entries en JOIN swimmers s ON s.id=en.swimmer_id WHERE en.id=?';
        $args=[$id];

        if($clubScope){
            $sql.=' AND s.club_id=?';
            $args[]=(int)$u['club_id'];
        }

        db()->prepare($sql)->execute($args);
        app_log('INFO','Engagement supprimé',['entry_id'=>$id]);

        flash('Engagement supprimé.');
        redirect($base);
    }

    $event=(int)($_POST['event_id']??0);
    $swimmer=(int)($_POST['swimmer_id']??0);
    $time=parse_time($_POST['seed_time']??'');
    $status=$_POST['status']??'engagé';

    if($action==='update'){
        $checkSql='SELECT en.id FROM entries en JOIN swimmers s ON s.id=en.swimmer_id WHERE en.id=?';
        $checkArgs=[$id];

        if($clubScope){
            $checkSql.=' AND s.club_id=?';
            $checkArgs[]=(int)$u['club_id'];
        }

        $check=db()->prepare($checkSql);
        $check->execute($checkArgs);

        if(!$check->fetchColumn()){
            http_response_code(403);
            exit('Engagement introuvable ou accès interdit.');
        }
    }

    $q=db()->prepare('SELECT e.id,e.sex,e.relay,e.category_id,c.event_date,c.status competition_status,c.deadline FROM events e JOIN competitions c ON c.id=e.competition_id WHERE e.id=?');
    $q->execute([$event]);
    $ev=$q->fetch();

    $q=db()->prepare('SELECT id,sex,club_id,birth_date,first_name,last_name FROM swimmers WHERE id=?');
    $q->execute([$swimmer]);
    $sw=$q->fetch();

    $valid=$ev&&$sw&&(!$clubScope||(int)$sw['club_id']===(int)$u['club_id']);

    if(!$valid)
        flash('Épreuve ou nageur introuvable, ou nageur hors de votre club.','error');
    elseif($time===null)
        flash('Temps invalide. Exemple : 01:12.30 ou 58.45.','error');
    elseif(!in_array($status,['engagé','DNS','DSQ'],true))
        flash('Statut invalide.','error');
    elseif($ev['competition_status']!=='open'&&$action!=='update')
        flash('Les engagements sont fermés.','error');
    elseif($ev['deadline']&&$ev['deadline']<date('Y-m-d')&&$action!=='update')
        flash('La date limite est dépassée.','error');
    elseif($ev['sex']!=='Mixte'&&$ev['sex']!==$sw['sex'])
        flash('Le sexe du nageur ne correspond pas à cette épreuve.','error');
    elseif((int)$ev['relay']===1)
        flash('Cette épreuve est un relais : composez l’équipe dans la page Relais.','error');
    elseif(($catErr=category_error($ev['category_id']!==null?(int)$ev['category_id']:null,$sw['birth_date'],$ev['event_date'],$sw['first_name'].' '.$sw['last_name']))!==null)
        flash($catErr,'error');
    else{
        $q=db()->prepare('SELECT COUNT(*) FROM entries WHERE event_id=? AND swimmer_id=? AND id<>?');
        $q->execute([$event,$swimmer,$id]);

        if((int)$q->fetchColumn()>0){
            flash('Ce nageur est déjà engagé dans cette épreuve.','error');
        }else{
            $q=db()->prepare('SELECT max_entries FROM events WHERE id=?');
            $q->execute([$event]);
            $max=(int)$q->fetchColumn();

            $q=db()->prepare('SELECT COUNT(*) FROM entries WHERE event_id=? AND id<>?');
            $q->execute([$event,$id]);

            if((int)$q->fetchColumn()>=$max){
                flash('Le nombre maximal de participants est atteint.','error');
            }elseif($action==='update'){
                $pdo=db();
                $pdo->beginTransaction();

                try{
                    $pdo->prepare('DELETE FROM heat_lanes WHERE entry_id=?')->execute([$id]);
                    $pdo->prepare('DELETE FROM results WHERE entry_id=?')->execute([$id]);

                    $sql='UPDATE entries en JOIN swimmers s ON s.id=en.swimmer_id SET en.event_id=?,en.swimmer_id=?,en.seed_time=?,en.status=? WHERE en.id=?';
                    $args=[$event,$swimmer,$time,$status,$id];

                    if($clubScope){
                        $sql.=' AND s.club_id=?';
                        $args[]=(int)$u['club_id'];
                    }

                    $pdo->prepare($sql)->execute($args);
                    $pdo->commit();

                    app_log('INFO','Engagement modifié',['entry_id'=>$id,'event_id'=>$event]);

                    flash('Engagement modifié. Les anciennes séries et le résultat associé ont été réinitialisés pour éviter une incohérence.');
                }catch(Throwable $e){
                    if($pdo->inTransaction()){
                        $pdo->rollBack();
                    }

                    app_log('ERROR','Échec de modification d’un engagement',['entry_id'=>$id]);
                    flash('Modification impossible.','error');
                }
            }else{
                db()->prepare('INSERT INTO entries(event_id,swimmer_id,seed_time,status) VALUES(?,?,?,?)')->execute([$event,$swimmer,$time,$status]);

                app_log('INFO','Nouvel engagement enregistré',['event_id'=>$event]);

                flash('Engagement enregistré.');
            }
        }
    }

    redirect($base);
}

$edit=null;

if(isset($_GET['edit'])){
    $sql='SELECT en.* FROM entries en JOIN swimmers s ON s.id=en.swimmer_id WHERE en.id=?';
    $args=[(int)$_GET['edit']];

    if($clubScope){
        $sql.=' AND s.club_id=?';
        $args[]=(int)$u['club_id'];
    }

    $q=db()->prepare($sql);
    $q->execute($args);
    $edit=$q->fetch();

    if(!$edit){
        http_response_code(403);
        exit('Engagement introuvable ou accès interdit.');
    }
}

$events=db()->query("SELECT e.id,e.name,e.distance,e.stroke,c.name competition FROM events e JOIN competitions c ON c.id=e.competition_id WHERE c.status='open' AND e.relay=0 ORDER BY c.event_date,e.name")->fetchAll();

$sql='SELECT s.id,s.first_name,s.last_name,s.license_no,s.sex,s.club_id,c.name club FROM swimmers s LEFT JOIN clubs c ON c.id=s.club_id';
$args=[];

if($clubScope){
    $sql.=' WHERE s.club_id=?';
    $args[]=(int)$u['club_id'];
}

$sql.=' ORDER BY s.last_name,s.first_name';
$q=db()->prepare($sql);
$q->execute($args);
$swimmers=$q->fetchAll();

$sql="SELECT en.id,en.seed_time,en.status,ev.name event_name,ev.distance,ev.stroke,co.name competition,sw.first_name,sw.last_name,sw.license_no,cl.name club FROM entries en JOIN events ev ON ev.id=en.event_id JOIN competitions co ON co.id=ev.competition_id JOIN swimmers sw ON sw.id=en.swimmer_id LEFT JOIN clubs cl ON cl.id=sw.club_id";
$args=[];

if($clubScope){
    $sql.=' WHERE sw.club_id=?';
    $args[]=(int)$u['club_id'];
}

$sql.=' ORDER BY co.event_date DESC,ev.name,sw.last_name';
$list=db()->prepare($sql);
$list->execute($args);
$rows=$list->fetchAll();
?>

<section class="panel">
    <h3><?=$edit?'Modifier un engagement':'Nouvel engagement'?></h3>
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
        <input type="hidden" name="action" value="<?=$edit?'update':'save'?>">
        <input type="hidden" name="id" value="<?=e($edit['id']??'')?>">

        <div>
            <label>Compétition / épreuve</label>
            <select name="event_id" required>
                <option value="">Sélectionner une épreuve</option>
                <?php foreach($events as $ev):?>
                    <option value="<?=$ev['id']?>" <?=((int)($edit['event_id']??0)===(int)$ev['id'])?'selected':''?>>
                        <?=e($ev['competition'].' — '.$ev['name'].' ('.$ev['distance'].' m '.$ev['stroke'].')')?>
                    </option>
                <?php endforeach;?>
            </select>
        </div>

        <div>
            <label>Nageur</label>
            <select name="swimmer_id" required>
                <option value="">Sélectionner un nageur</option>
                <?php foreach($swimmers as $sw):?>
                    <option value="<?=$sw['id']?>" <?=((int)($edit['swimmer_id']??0)===(int)$sw['id'])?'selected':''?>>
                        <?=e($sw['first_name'].' '.$sw['last_name'].' — '.$sw['license_no'])?>
                    </option>
                <?php endforeach;?>
            </select>
        </div>

        <div>
            <label>Temps d'engagement</label>
            <input name="seed_time" required placeholder="01:12.30" value="<?=e(isset($edit['seed_time'])?fmt_time($edit['seed_time']):'')?>">
        </div>

        <div>
            <label>Statut</label>
            <select name="status">
                <?php foreach(['engagé'=>'Engagé','DNS'=>'DNS','DSQ'=>'DSQ'] as $k=>$v):?>
                    <option value="<?=$k?>" <?=($edit['status']??'engagé')===$k?'selected':''?>>
                        <?=$v?>
                    </option>
                <?php endforeach;?>
            </select>
        </div>

        <div class="span2">
            <button class="btn primary"><?=$edit?'Enregistrer les modifications':'Enregistrer l’engagement'?></button>
            <?php if($edit):?>
                <a class="btn light" href="<?=$base?>">Annuler</a>
            <?php endif;?>
        </div>
    </form>
</section>

<section class="panel">
    <h3>Liste des engagements</h3>
    <div class="table-wrap">
        <table>
            <tr>
                <th>Compétition</th>
                <th>Épreuve</th>
                <th>Nageur</th>
                <th>Licence</th>
                <th>Club</th>
                <th>Temps</th>
                <th>Statut</th>
                <th>Actions</th>
            </tr>
            <?php foreach($rows as $r):?>
                <tr>
                    <td><?=e($r['competition'])?></td>
                    <td><?=e($r['event_name'].' ('.$r['distance'].' m)')?></td>
                    <td><?=e($r['first_name'].' '.$r['last_name'])?></td>
                    <td><?=e($r['license_no'])?></td>
                    <td><?=e($r['club']??'—')?></td>
                    <td><?=e(fmt_time($r['seed_time']))?></td>
                    <td><span class="pill"><?=e($r['status'])?></span></td>
                    <td class="actions">
                        <a class="link" href="<?=$base?>&edit=<?=$r['id']?>">Modifier</a>
                        <form class="inline" method="post" onsubmit="return confirm('Supprimer cet engagement ?')">
                            <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?=$r['id']?>">
                            <button class="link danger">Supprimer</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach;?>
        </table>

        <?php if(!$rows):?>
            <p class="muted">Aucun engagement enregistré.</p>
        <?php endif;?>
    </div>
</section>
