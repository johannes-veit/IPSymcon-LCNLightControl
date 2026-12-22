<?php
declare(strict_types=1);
// Isolated fixture: actual adapter, group and command classes execute against
// native-looking Symcon endpoints. No connection to a real installation.
const SYNC='{2B4EE716-9D8F-40E2-A821-BB8809F9F9E8}';
const NATIVE='{0E31FED6-E465-4621-95D4-AAF2683C41EC}';
const UNIT='{2D871359-14D8-493F-9B01-26432E3A710F}';
const PLUG='{86104D43-1A2F-EFA8-CB86-EBE8979F8D1A}';
const LIGHT='{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
const GROUP='{496D7C2B-32AD-42B8-B1BF-51CD220F8665}';
const COMMAND='{2A715971-485C-48A6-B081-1F56F64F54EE}';
$I=[];$V=[];$C=[];$next=80000;$count=0;
function ck(bool $b,string $label):void {global $count; if(!$b)throw new RuntimeException($label);$count++;}
function inst(int $id,string $guid,string $name,int $connection=0,array $props=[]):void {global $I;$I[$id]=['ModuleInfo'=>['ModuleID'=>$guid],'ObjectName'=>$name,'ConnectionID'=>$connection,'InstanceStatus'=>102,'p'=>$props];}
function variable(int $id,int $parent,string $ident,int $type,mixed $value,int $action=0):void {global $V;$V[$id]=['ParentID'=>$parent,'ObjectIdent'=>$ident,'VariableType'=>$type,'VariableUpdated'=>time(),'VariableChanged'=>time()-5,'VariableAction'=>$action,'VariableCustomAction'=>0,'value'=>$value,'hidden'=>false];}
function feedback(int $id,mixed $value):void {global $V;if($V[$id]['value']!==$value)$V[$id]['VariableChanged']=time();$V[$id]['value']=$value;$V[$id]['VariableUpdated']=time();}
function IPS_InstanceExists($id){global $I;return isset($I[$id]);}
function IPS_GetInstance($id){global $I;return $I[$id];}
function IPS_GetParent($id){global $V;return $V[$id]['ParentID']??0;}
function IPS_GetProperty($id,$name){global $I;return $I[$id]['p'][$name]??null;}
function IPS_GetInstanceListByModuleID($guid){global $I;return array_keys(array_filter($I,fn($i)=>$i['ModuleInfo']['ModuleID']===$guid));}
function IPS_GetName($id){global $I;return $I[$id]['ObjectName']??'#'.$id;}
function IPS_GetVariable($id){global $V;return $V[$id];}
function IPS_VariableExists($id){global $V;return isset($V[$id]);}
function IPS_GetObjectIDByIdent($ident,$parent){global $V;foreach($V as $id=>$v)if($v['ParentID']===$parent&&$v['ObjectIdent']===$ident)return $id;return false;}
function IPS_GetKernelRunlevel(){return 10103;}
function IPS_SemaphoreEnter(...$args){return true;}
function IPS_SemaphoreLeave(...$args){}
function IPS_SetIcon(...$args){}
function IPS_SetHidden($id,$value){global $V;$V[$id]['hidden']=$value;}
function GetValueBoolean($id){global $V;return (bool)$V[$id]['value'];}
function GetValueInteger($id){global $V;return (int)$V[$id]['value'];}
function LCN_SwitchMemory($id,$ramp){global $C;$C[]=['memory',$id,$ramp];return true;}
function LCN_SetIntensity($id,$value,$ramp){global $C;$C[]=['intensity',$id,$value,$ramp];return true;}
function LCN_RequestStatus($id){global $C;$C[]=['query-lcn',$id];return true;}
function SHY_requestComponentsStatus($id){global $C;$C[]=['query-shelly',$id];}
function RequestAction($id,$value){global $C;$C[]=['action',$id,$value];return true;}
function LCN_SendCommand(...$args){global $C;$C[]=['lcn',...$args];return true;}
function LCL_GetPowerState($id){return 0;}
function LCL_SetPower($id,$value){global $C;$C[]=['ordinary',$id,$value];return true;}
function LCS_SetPower($id,$value){global $I;return $I[$id]['object']->SetPower($value);}
function LCS_CentralOff($id){global $I;return $I[$id]['object']->CentralOff();}
function LCS_GetPowerState($id){global $I;return $I[$id]['object']->GetPowerState();}

class IPSModuleStrict {
 public int $InstanceID;public array $b=[],$a=[],$refs=[],$timers=[];public int $vis=-1; public array $visualizations=[];
 public function __construct(int $id){global $I;$this->InstanceID=$id;$I[$id]['object']=$this;}
 public function Create():void {}
 public function ApplyChanges():void {}
 public function Migrate(string $JSONData):string{return '';}
 public function p($k,$v){global $I;$I[$this->InstanceID]['p'][$k]=$v;}
 public function RegisterPropertyBoolean($n,$v){if(IPS_GetProperty($this->InstanceID,$n)===null)$this->p($n,$v);}
 public function RegisterPropertyInteger($n,$v){$this->RegisterPropertyBoolean($n,$v);}
 public function RegisterPropertyString($n,$v){$this->RegisterPropertyBoolean($n,$v);}
 public function ReadPropertyBoolean($n){return (bool)IPS_GetProperty($this->InstanceID,$n);}
 public function ReadPropertyInteger($n){return (int)IPS_GetProperty($this->InstanceID,$n);}
 public function ReadPropertyString($n){return (string)IPS_GetProperty($this->InstanceID,$n);}
 public function RegisterAttributeString($n,$v){$this->a[$n]??=$v;}
 public function RegisterAttributeBoolean($n,$v){$this->a[$n]??=$v;}
 public function RegisterAttributeInteger($n,$v){$this->a[$n]??=$v;}
 public function ReadAttributeString($n){return $this->a[$n]??'';}
 public function ReadAttributeBoolean($n){return $this->a[$n]??true;}
 public function ReadAttributeInteger($n){return $this->a[$n]??0;}
 public function WriteAttributeString($n,$v){$this->a[$n]=$v;}
 public function WriteAttributeBoolean($n,$v){$this->a[$n]=$v;}
 public function WriteAttributeInteger($n,$v){$this->a[$n]=$v;}
 public function RegisterTimer($n,$interval,$script){$this->timers[$n]=$interval;}
 public function SetTimerInterval($n,$v){$this->timers[$n]=$v;}
 public function SetVisualizationType($n){$this->vis=$n;}
 public function MaintainVariable($ident,$name,$type,$profile,$position,$keep){global $next,$V;if($keep&&!$this->GetIDForIdent($ident)){variable($next++,$this->InstanceID,$ident,$type,$type===0?false:0);$V[$next-1]['profile']=$profile;}}
 public function EnableAction($ident){global $V;$V[$this->GetIDForIdent($ident)]['VariableAction']=$this->InstanceID;}
 public function GetIDForIdent($ident){return IPS_GetObjectIDByIdent($ident,$this->InstanceID);}
 public function GetValue($ident){global $V;return $V[$this->GetIDForIdent($ident)]['value'];}
 public function SetValue($ident,$value){feedback($this->GetIDForIdent($ident),$value);}
 public function GetReferenceList(){return $this->refs;}
 public function UnregisterReference($id){$this->refs=array_diff($this->refs,[$id]);}
 public function RegisterReference($id){$this->refs[]=$id;}
 public function SetBuffer($n,$v){$this->b[$n]=$v;}
 public function GetBuffer($n){return $this->b[$n]??'';}
 public function SetStatus($s){global $I;$I[$this->InstanceID]['InstanceStatus']=$s;}
 public function SetSummary($s){}
 public function SendDebug(...$args){}
 public function UpdateVisualizationValue($v){$this->visualizations[]=$v;}
}
require __DIR__.'/../LCNSyncLight/module.php';
require __DIR__.'/../LCNLightGroup/module.php';
require __DIR__.'/../LCNCommand/module.php';
inst(15856,NATIVE,'M51',0,['Segment'=>0,'Target'=>51]);
inst(38076,UNIT,'Garderobe',15856,['Unit'=>0,'Channel'=>2]);
inst(10001,PLUG,'Neuer Shelly');
inst(10002,PLUG,'Anderer Shelly');
inst(25260,LIGHT,'Anderes Licht',0,['FeedbackVariable'=>55555,'OutputInstance'=>55554]);
inst(61000,SYNC,'EG Garderobe');
inst(50185,GROUP,'Panik');
inst(48277,COMMAND,'alle Lichter aus');
variable(70001,50185,'Status',1,3);
variable(28202,38076,'Status',0,false);variable(12270,38076,'Intensity',1,0);
variable(10003,10001,'switch_0_output',0,false,10001);variable(10004,10001,'Reachable',0,true);
variable(10005,10002,'switch_0_output',0,true,10002);variable(10006,10002,'Reachable',0,true);
$m=new LCNSyncLight(61000);$m->Create();$m->ApplyChanges();
ck($C===[]&&$m->timers['Check']===0&&$m->vis===1,'disabled by default, shared tile');
$html=file_get_contents(__DIR__.'/../LCNLight/module.html');
$initialDisabled=['status'=>false,'dimmable'=>false,'dimmerVisible'=>false,'brightness'=>0,'feedbackValid'=>false,'canControl'=>false,'lightType'=>0];
ck($m->GetVisualizationTile()===str_replace('%%INITIAL_DATA%%',json_encode($initialDisabled),$html),'exact existing HTML template, no custom copy');
ck(!is_file(__DIR__.'/../LCNSyncLight/module.html'),'no duplicate sync HTML');
ck($V[$m->GetIDForIdent('Status')]['profile']==='~Switch'&&$V[$m->GetIDForIdent('SyncState')]['hidden'],'native bool status, internal hidden');
foreach(['Enabled'=>true,'LCNUnit'=>38076,'ExpectedSegment'=>0,'ExpectedModule'=>51,'ExpectedOutput'=>2,'ShellyStatus'=>10003] as $k=>$v)$m->p($k,$v);
$m->ApplyChanges();ck($C===[]&&$m->timers['Check']===250,'activation schedules, never sends');
$m->Check();ck($C===[],'retained initial OFFs do not cause any switching');
// Simulate fresh feedback after an initial real status query.
foreach(['LCN','Shelly'] as $side){$m->b['Epoch'.$side]=(string)(time()-3);$m->b[$side.'Online']='1';$m->b['Last'.$side.'Query']=(string)time();}
$m->Check();ck($C===[]&&$m->GetPowerState()===0,'both off confirmed');
$off=json_decode(end($m->visualizations),true);
ck($off['status']===false&&$off['canControl']===true&&$off['dimmable']===false&&$off['feedbackValid']===true,'shared tile off and operable');
$n=count($m->visualizations);$m->Check();ck(count($m->visualizations)===$n,'unchanged state no repeated visualization push');
feedback(28202,true);feedback(12270,100);$m->Check();
ck($C===[['action',10003,true]],'GT2/BWM affects only designated Shelly');
feedback(10003,true);$m->Check();ck($m->GetPowerState()===1&&$m->GetValue('Status')===true,'real feedback sets shared tile');
$on=json_decode(end($m->visualizations),true);
ck($on['status']===true&&$on['dimmable']===false&&$on['feedbackValid']===true,'shared tile ON feedback and yellow halo');
ck($m->GetVisualizationTile()===str_replace('%%INITIAL_DATA%%',json_encode($on),$html),'ON rendered from same template');
$sideEffects=count($C);
try{$m->RequestAction('Brightness',100);ck(false,'dimming unexpectedly accepted');}catch(InvalidArgumentException $expected){ck(count($C)===$sideEffects,'dimming rejected without commands');}

$m->b['Engine']=json_encode(LCNSyncEngine::initial());$m->Check();
$C=[];feedback(10003,false);$m->Check();
ck($C===[['intensity',38076,0,0]],'Shelly app OFF targets only M51/A2');
feedback(28202,false);feedback(12270,0);$m->Check();
$m->b['Engine']=json_encode(LCNSyncEngine::initial());$m->Check();
$C=[];feedback(10003,true);$m->Check();ck($C===[['memory',38076,0]],'Shelly app ON uses explicit memory');
feedback(28202,true);feedback(12270,100);$m->Check();
$m->b['Engine']=json_encode(LCNSyncEngine::initial());$m->Check();
$C=[];feedback(10004,false);feedback(10003,false);$m->Check();ck($C===[]&&$m->GetPowerState()===-1,'offline false not propagated');
ck(GetValueBoolean(10005),'other plug untouched');
$offline=json_decode(end($m->visualizations),true);
ck($offline['status']===true&&$offline['canControl']===true,'LCN ON displayed and operable with offline Shelly');
$m->RequestAction('Status',false);$m->Check();
ck($C===[['intensity',38076,0,0]],'Visu OFF while plug offline: only native LCN');
feedback(28202,false);feedback(12270,0);$m->Check();$C=[];
$m->RequestAction('Status',true);$m->Check();
ck($C===[['memory',38076,0]],'Visu ON while plug offline: only native LCN');
feedback(28202,true);feedback(12270,100);$m->Check();
ck(json_decode($m->b['Engine'],true)['goal']===null,'offline intent completed by LCN alone');
$C=[];feedback(28202,false);feedback(12270,0);$m->Check();
ck($C===[]&&$m->GetValue('Status')===false,'GT2 or GUS OFF after Visu ON is never undone');
$gOffline=new LCNLightGroup(50185);$gOffline->p('Members','[{"InstanceID":61000}]');
ck($gOffline->SetPower(true),'Panik ON accepted even offline');$m->Check();
ck($C===[['memory',38076,0]],'Panik ON with offline plug controls LCN');
feedback(28202,true);feedback(12270,100);$m->Check();$C=[];
ck($gOffline->SetPower(false),'Panik OFF accepted even offline');$m->Check();
ck($C===[['intensity',38076,0,0]],'Panik OFF with offline plug controls LCN');
feedback(28202,false);feedback(12270,0);$m->Check();
$C=[];feedback(28202,true);feedback(12270,100);$m->Check();
ck($C===[]&&$m->GetValue('Status')===true,'LCN change still displayed without plug');
// Restore fresh states and verify only registered group targets are sent.
feedback(10004,true);$m->b['EpochShelly']=(string)(time()-3);$V[10004]['VariableChanged']=time()-5;$m->b['ShellyOnline']='1';$m->b['LastShellyQuery']=(string)time();feedback(10003,true);
$m->b['Engine']=json_encode(LCNSyncEngine::initial());$m->Check();$C=[];
$g=new LCNLightGroup(50185);$g->p('Members','[{"InstanceID":25260},{"InstanceID":61000}]');
ck($g->SetPower(false),'Panik OFF accepts sync light');ck($C===[],'ordinary already off, sync queued only');
$m->Check();ck($C===[['intensity',38076,0,0],['action',10003,false]],'Panik OFF only designated endpoints');
feedback(28202,false);feedback(12270,0);feedback(10003,false);$m->Check();
$C=[];ck($g->SetPower(true),'Panik ON accepted');ck($C===[['ordinary',25260,true]],'ordinary member uses untouched path');
$m->Check();ck($C===[['ordinary',25260,true],['memory',38076,0],['action',10003,true]],'Panik ON sync queued');
feedback(28202,true);feedback(12270,100);feedback(10003,true);$m->Check();
$c=new LCNCommand(48277);$c->p('SendModule',15856);$c->p('Table','C');$c->p('Key',2);$C=[];
ck($c->Trigger(),'old central command successful');ck($C===[['lcn',15856,'TS','--K-01000000']],'existing central telegram unmodified');
ck($m->b['Intent']==='','no opt-in no sync target');
$c->p('SyncOffMembers','[{"InstanceID":61000},{"InstanceID":25260},{"InstanceID":61000},{"InstanceID":10002}]');
$C=[];ck($c->Trigger(),'central successful with sync');ck($C===[['lcn',15856,'TS','--K-01000000']],'original goes first, queue no foreign action');
$m->Check();ck($C===[['lcn',15856,'TS','--K-01000000'],['action',10003,false]],'central queued Shelly OFF, no immediate LCN duplicate');
$C=[];$m->p('ExpectedModule',999);$m->Check();ck($C===[]&&IPS_GetInstance(61000)['InstanceStatus']===201,'wrong module cannot switch');
echo "Sync adapter: $count tests OK\n";
