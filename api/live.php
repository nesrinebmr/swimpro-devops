<?php
require_once __DIR__.'/../config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
$cid=(int)($_GET['competition_id']??0);
if($cid<=0){echo json_encode(['ok'=>true,'events'=>[],'stats'=>['results'=>0,'events'=>0],'updated'=>date('H:i:s')]);exit;}
$q=db()->prepare("SELECT e.id,e.name,e.distance,e.stroke,e.sex,e.category,e.relay,e.phase,
 (SELECT COUNT(*) FROM entries x WHERE x.event_id=e.id) entry_count
 FROM events e WHERE e.competition_id=? ORDER BY e.id");$q->execute([$cid]);$events=$q->fetchAll();
$out=[];$total=0;
foreach($events as $ev){
 if((int)$ev['relay']===1){
  $s=db()->prepare("SELECT rt.name,'' first_name,'' last_name,cl.name club,hl.lane_no,h.heat_no,r.time_sec,r.status,r.updated_at
  FROM relay_teams rt LEFT JOIN clubs cl ON cl.id=rt.club_id
  LEFT JOIN results r ON r.team_id=rt.id LEFT JOIN heat_lanes hl ON hl.team_id=rt.id LEFT JOIN heats h ON h.id=hl.heat_id
  WHERE rt.event_id=? ORDER BY CASE WHEN r.status='OK' THEN 0 WHEN r.status='DNS' THEN 1 WHEN r.status='DSQ' THEN 2 ELSE 3 END,r.time_sec ASC,rt.seed_time ASC");
 }else{
  $s=db()->prepare("SELECT CONCAT(s.first_name,' ',s.last_name) name,s.first_name,s.last_name,cl.name club,hl.lane_no,h.heat_no,r.time_sec,r.status,r.updated_at
  FROM entries en JOIN swimmers s ON s.id=en.swimmer_id LEFT JOIN clubs cl ON cl.id=s.club_id
  LEFT JOIN results r ON r.entry_id=en.id LEFT JOIN heat_lanes hl ON hl.entry_id=en.id LEFT JOIN heats h ON h.id=hl.heat_id
  WHERE en.event_id=? ORDER BY CASE WHEN r.status='OK' THEN 0 WHEN r.status='DNS' THEN 1 WHEN r.status='DSQ' THEN 2 ELSE 3 END,r.time_sec ASC,en.seed_time ASC");
 }
 $s->execute([$ev['id']]);$rows=$s->fetchAll();
 $times=[];foreach($rows as $r)if($r['status']==='OK'&&$r['time_sec']!==null)$times[]=(float)$r['time_sec'];
 foreach($rows as &$r){if($r['status']==='OK'&&$r['time_sec']!==null){$t=(float)$r['time_sec'];$r['rank']=1+count(array_filter($times,fn($x)=>$x<$t));}else{$r['rank']=null;}if($r['status']!==null)$total++;$r['time_display']=$r['time_sec']===null?'—':fmt_time($r['time_sec']);}unset($r);
 $ev['rows']=$rows;$out[]=$ev;
}
echo json_encode(['ok'=>true,'events'=>$out,'stats'=>['results'=>$total,'events'=>count($events)],'updated'=>date('H:i:s')],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
