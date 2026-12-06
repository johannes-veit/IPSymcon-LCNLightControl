<?php
declare(strict_types=1);
class IPSModuleStrict {
 public int $InstanceID=48277; public array $p=['SendModule'=>44345,'Table'=>'A','Key'=>2,'GarageAmpelInstance'=>59684],$a=[];
 public function ReadPropertyInteger($n){return $this->p[$n]??0;} public function ReadPropertyString($n){return $this->p[$n]??'';}
 public int $refreshes=0; public array $timers=[]; public function ReadAttributeString($n){return $this->a[$n]??'[]';} public function WriteAttributeString($n,$v){$this->a[$n]=$v;} public function SetTimerInterval($n,$v){$this->timers[$n]=$v;}
 public function ReadAttributeInteger($n){return $this->a[$n]??0;} public function WriteAttributeInteger($n,$v){$this->a[$n]=$v;}
 public function SendDebug(...$args){} public function UpdateVisualizationValue($p){$this->refreshes++;}
}
const LIGHT='{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';const AMPEL='{AF82C291-662E-46F8-99AE-3CD478B1EB5D}';const RGB='{25C467B7-0A4F-4EBC-BC8B-4A903F50AE49}';
$commands=[];$queued=0;$queueMode='ok';$lcnResult=true;$garageState=0;$rgbState=0;$count=0;$rgbList=[54139];$probes=0;$invalidations=0;$order=[];
function IPS_InstanceExists($id){return in_array($id,[44345,59684,10001,10002,12345,12346,12347],true);}
function IPS_GetInstance($id){return ['ModuleInfo'=>['ModuleID'=>$id===59684?AMPEL:LIGHT],'ConnectionID'=>in_array($id,[12345,12346],true)?12347:0];}
function IPS_GetInstanceListByModuleID($id){global $rgbList;return $id===LIGHT?[10002,10001]:($id===RGB?$rgbList:[]);}
function IPS_GetName($id){return [48277=>'alle Lichter aus',10001=>'EG Küche',10002=>'OG Bad'][$id]??'Ampel';}
function IPS_GetProperty($id,$name){return ['PowerVariable'=>29605,'RearPowerVariable'=>16055][$name]??0;} function IPS_GetParent($id){return $id===29605?12345:12346;}
function LCL_GetPowerState($id){return $id===10001?1:0;}
function IPS_GetObjectIDByIdent($ident,$id){return 90001;} function IPS_VariableExists($id){return true;} function GetValue($id){return '';}
function JVGA_GetCentralLightingState($id){global $garageState;return $garageState;}
function JVWL_CentralOff($rgb,$id){global $queued,$queueMode,$order;$order[]='rgb';$queued++;if($queueMode==='throw')throw new RuntimeException('unavailable');return $queueMode==='ok';}
function JVWL_GetCentralLightingState($rgb,$id){global $rgbState;return $rgbState;}
function JVWL_RefreshCentralStatus($rgb,$id){global $probes;$probes++;}
function JVWL_InvalidateCentralStatus($rgb,$id){global $invalidations;$invalidations++;}
function LCN_SendCommand(...$args){global $commands,$lcnResult,$order;$order[]='lcn';$commands[]=$args;if($lcnResult==='throw')throw new RuntimeException('LCN unavailable');return $lcnResult;}
function check($ok,$msg){global $count;$count++;if(!$ok)throw new RuntimeException($msg);}
require __DIR__.'/../LCNCommand/module.php';
$m=new LCNCommand();$method=new ReflectionMethod($m,'GetMemberInfo');
foreach([0,59684,10001,99999] as $amp)foreach(['ok','reject','throw'] as $mode)foreach([false,true] as $result){
 $m->p['GarageAmpelInstance']=$amp;$queueMode=$mode;$lcnResult=$result;$before=count($commands);$q=$queued;$order=[];
 check($m->Trigger()===$result,'LCN return unchanged');
 check(count($commands)===$before+1 && end($commands)===[44345,'TS','K---01000000'],'exact A2 impulse');
 check($queued===$q+(int)($amp===59684),'optional RGB only on correct instance');
 check($order===($amp===59684?['lcn','rgb']:['lcn']),'LCN always first');
 $members=$method->invoke($m);
 check($members[0]['name']==='EG Küche' && $members[0]['state']===1 && $members[1]['name']==='OG Bad','existing members intact');
 check(count($members)===($amp>0?3:2),'optional row count');
 if($amp>0)check(end($members)['name']==='RGB Garage','garage at bottom');
}
$m->p['GarageAmpelInstance']=59684;
foreach([-1,0,1] as $state){$garageState=$state;$list=$method->invoke($m);check(end($list)['state']===$state,'amp owned states');}
$garageState=-2;foreach([-1,0,1] as $state){$rgbState=$state;$list=$method->invoke($m);check(end($list)['state']===$state,'verified RGB idle state');}
$rgbList=[];$list=$method->invoke($m);check(end($list)['state']===-1,'RGB missing unknown');$rgbList=[54139];
$c=new ReflectionMethod($m,'GetGarageConnectionIDs');
check($c->invoke($m,59684)===[59684,12345,12347,12346],'connection hierarchy unique');
$m->a['ObservedGarageConnections']='[59684,12345,12346,12347]';
$n=$m->refreshes;$m->MessageSink(time(),12347,10505,[]);
check($m->refreshes===$n+1,'connection failure/recovery triggers status refresh');
$m->MessageSink(time(),44345,10505,[]);
check($m->refreshes===$n+1,'unrelated connection ignored');
check($invalidations===1&&$m->timers['GarageRefresh']===400,'connection invalidated, one shot scheduled');
$rgbState=-1;$m->RefreshGarageStatus();check($probes===1&&$m->timers['GarageRefresh']===0,'one read then stops');
$rgbState=0;$m->RefreshGarageStatus();check($probes===1,'known state no poll');
$garageState=1;$m->RefreshGarageStatus();check($probes===1,'active amp no probe');
// Exhaustively check all LCN tables/keys, correct and absent RGB, and send failures.
foreach(['A','B','C','D','a',' c ','invalid'] as $table)
foreach(range(0,9) as $key)
foreach([0,44345,99999] as $sender)
foreach([0,59684] as $amp)
foreach([true,false,'throw'] as $lcn)
foreach(['ok','reject','throw'] as $rgbMode){
 $m=new LCNCommand();$m->p=['Table'=>$table,'Key'=>$key,'SendModule'=>$sender,'GarageAmpelInstance'=>$amp];
 $commands=[];$queued=0;$order=[];$lcnResult=$lcn;$queueMode=$rgbMode;
 $valid=$sender===44345&&$key>=1&&$key<=8;
 check($m->Trigger()===($valid&&$lcn===true),'preserve LCN result');
 check(count($commands)===(int)$valid,'exactly one original command or none');
 if($valid){
  $normalized=strtoupper(trim($table));if(!in_array($normalized,['A','B','C','D'],true))$normalized='A';
  $t='----';$t[strpos('ABCD',$normalized)]='K';$bits='00000000';$bits[$key-1]='1';
  check($commands[0]===[44345,'TS',$t.$bits],'exact TS payload');
 }
 check($queued===(int)($amp===59684),'optional RGB isolated');
 check($order===array_merge($valid?['lcn']:[],$amp===59684?['rgb']:[]),'no RGB call precedes LCN');
 check(($m->a['FeedbackSerial']??0)===(int)($valid&&$lcn===true),'LCN success feedback unchanged');
}
echo "LCN checks: $count\n";
