<?php
declare(strict_types=1);
// Each mode executes the actual installer in its own PHP process with a
// simulated object tree. No Symcon host, network, or physical outputs.
$mode=$argv[1]??'dry';
$simDir=sys_get_temp_dir().'/garderobe-'.bin2hex(random_bytes(6)).'/';mkdir($simDir.'user',0777,true);
const SYNC='{2B4EE716-9D8F-40E2-A821-BB8809F9F9E8}';
const LIGHT='{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
const GROUP='{496D7C2B-32AD-42B8-B1BF-51CD220F8665}';
const CMD='{2A715971-485C-48A6-B081-1F56F64F54EE}';
const LCN='{0E31FED6-E465-4621-95D4-AAF2683C41EC}';
const UNIT='{2D871359-14D8-493F-9B01-26432E3A710F}';
const SHELLY='{86104D43-1A2F-EFA8-CB86-EBE8979F8D1A}';
$I=[];$V=[];$W=[];$next=60000;$failed=false;
function node($id,$guid,$parent,$name,$props=[],$connection=0,$ident=''){global $I;$I[$id]=['ModuleInfo'=>['ModuleID'=>$guid],'ObjectIdent'=>$ident,'ObjectIsHidden'=>false,'ParentID'=>$parent,'ObjectName'=>$name,'ConnectionID'=>$connection,'InstanceStatus'=>102,'p'=>$props];}
function v($id,$parent,$ident,$type,$action=0,$value=false){global $V;$V[$id]=['ParentID'=>$parent,'ObjectIdent'=>$ident,'VariableType'=>$type,'VariableAction'=>$action,'VariableCustomAction'=>0,'value'=>$value];}
function IPS_GetKernelRunlevel(){return 10103;}
function IPS_GetKernelDir(){global $simDir;return $simDir;}
function IPS_InstanceExists($id){global $I;return isset($I[$id])&&$id!==39787;}
function IPS_CategoryExists($id){return $id===39787;}
function IPS_GetName($id){global $I;return $I[$id]['ObjectName']??'';}
function IPS_GetParent($id){global $I,$V;return $I[$id]['ParentID']??$V[$id]['ParentID']??0;}
function IPS_GetObject($id){global $I,$V;return $I[$id]??$V[$id];}
function IPS_GetInstance($id){global $I;return $I[$id];}
function IPS_GetVariable($id){global $V;return $V[$id];}
function IPS_VariableExists($id){global $V;return isset($V[$id]);}
function IPS_GetObjectIDByIdent($ident,$parent){global $V;foreach($V as $id=>$x)if($x['ParentID']===$parent&&$x['ObjectIdent']===$ident)return $id;return false;}
function IPS_GetChildrenIDs($parent){global $I;return array_keys(array_filter($I,fn($i)=>$i['ParentID']===$parent));}
function IPS_GetInstanceListByModuleID($guid){global $I;return array_keys(array_filter($I,fn($i)=>$i['ModuleInfo']['ModuleID']===$guid));}
function IPS_GetProperty($id,$name){global $I;return $I[$id]['p'][$name]??null;}
function IPS_GetConfiguration($id){global $I;return json_encode($I[$id]['p']);}
function IPS_CreateInstance($guid){global $next,$W;$id=$next++;$W[]=['create',$id,$guid];node($id,$guid,0,'',['Enabled'=>false]);v($id+1000,$id,'Status',0,$id);return $id;}
function IPS_SetParent($id,$value){global $I,$W;$W[]=['parent',$id,$value];$I[$id]['ParentID']=$value;}
function IPS_SetName($id,$value){global $I,$W;$W[]=['name',$id,$value];$I[$id]['ObjectName']=$value;}
function IPS_SetIdent($id,$value){global $I,$W;$W[]=['ident',$id,$value];$I[$id]['ObjectIdent']=$value;}
function IPS_SetIcon($id,$value){global $W;$W[]=['icon',$id,$value];}
function IPS_SetHidden($id,$hidden){global $I,$W,$mode;$W[]=['hidden',$id,$hidden];if($mode==='visibilityfail'&&$id===60000&&$hidden===false)return false;$I[$id]['ObjectIsHidden']=$hidden;return true;}
function IPS_SetProperty($id,$name,$value){global $I,$W;$W[]=['property',$id,$name,$value];$I[$id]['p'][$name]=$value;}
function IPS_ApplyChanges($id){global $I,$W,$mode,$failed;$W[]=['apply',$id];if($mode==='rollback'&&$id===48277&&!$failed){$failed=true;throw new RuntimeException('fixture central apply failed');}}
function GetValueBoolean($id){global $V;return $V[$id]['value'];}
function GetValueString($id){global $V;return $V[$id]['value'];}
function LCS_Diagnosis($id){return '{"fixture":true}';}
function assertSetup($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
node(39787,'category',0,'Licht');node(57174,LCN,0,'M61',['Segment'=>0,'Target'=>61]);node(15856,LCN,0,'M51',['Segment'=>0,'Target'=>51]);node(38076,UNIT,0,'Garderobe',['Unit'=>0,'Channel'=>2],15856);
v(28202,38076,'Status',0);v(12270,38076,'Intensity',1);
node(50185,GROUP,39787,'Panik',['Members'=>'[{"InstanceID":25260},{"InstanceID":27084}]','ExistingProperty'=>'keep']);
node(44345,LCN,0,'M32',['Segment'=>0,'Target'=>32]);
node(48277,CMD,0,'alle Lichter aus',['SendModule'=>44345,'Table'=>'A','Key'=>2,'SyncOffMembers'=>'[]','GarageAmpelInstance'=>59684,'ExistingProperty'=>'keep']);
node(25260,LIGHT,39787,'EG Küche',['FeedbackVariable'=>9988,'OutputInstance'=>9989]);
node(57272,SHELLY,39787,'Kleiderständer');v(42587,57272,'switch_0_output',0,57272);v(57136,57272,'Reachable',0,0,true);v(43540,57272,'wifi_sta_ip',3,0,'192.168.103.89');
node(10002,SHELLY,0,'Anderer Shelly');v(10005,10002,'switch_0_output',0,10002,true);
if($mode==='duplicate'){node(55000,LIGHT,39787,'Fremdes Licht',['FeedbackVariable'=>12270,'OutputInstance'=>38076]);}
if($mode==='mismatch'){$I[38076]['p']['Channel']=1;}
if($mode==='wrongcentral'){$I[48277]['p']['Table']='C';}
if($mode==='wronggarage'){$I[48277]['p']['GarageAmpelInstance']=99999;}
if($mode==='wrongip'){$V[43540]['value']='192.168.103.88';}
if($mode==='wrongreach'){$V[57136]['ObjectIdent']='Other';}
if($mode==='wrongplug'){$V[42587]['ParentID']=10002;}
if($mode==='existing'){node(61000,SYNC,39787,'EG Garderobe',['Enabled'=>true,'LCNUnit'=>38076,'ExpectedSegment'=>0,'ExpectedModule'=>51,'ExpectedOutput'=>2,'ShellyStatus'=>42587],0,'JV_EG_Garderobe_Sync');v(62000,61000,'Status',0,61000);$I[50185]['p']['Members']='[{"InstanceID":25260},{"InstanceID":27084},{"InstanceID":61000}]';$I[48277]['p']['SyncOffMembers']='[{"InstanceID":61000}]';}
if($mode==='unreachable'){$V[57136]['value']=false;}
$before=$I;$beforeV=$V;
$code=file_get_contents(__DIR__.'/../setup/EG_Garderobe_Einrichtung.php');
$code=substr($code,5);
if($mode!=='dry')$code=str_replace('$APPLY = false;','$APPLY = true;',$code);
if(in_array($mode,['activate','unreachable','visibilityfail'],true))$code=str_replace('$ACTIVATE = false;','$ACTIVATE = true;',$code);
ob_start();eval($code);$out=ob_get_clean();
try {
 if(in_array($mode,['dry','duplicate','mismatch','wrongplug','wrongip','wrongreach','wrongcentral','wronggarage'],true)){
  assertSetup($W===[]&&$I===$before&&$V===$beforeV,'unsafe changes in guard '.$mode.': '.$out);
  assertSetup($mode==='dry'?str_contains($out,'NUR LESEN'):str_contains($out,'ABBRUCH'),'incorrect guard outcome: '.$out);
 } elseif($mode==='existing'){
  assertSetup($W===[]&&$I===$before&&$V===$beforeV,'idempotent run changed existing object: '.$out);
 } elseif(in_array($mode,['apply','activate'],true)){
  assertSetup(!str_contains($out,'ABBRUCH'),'installer aborted: '.$out);
  $id=60000;
  assertSetup($I[$id]['ObjectName']==='EG Garderobe'&&$I[$id]['ParentID']===39787&&$I[$id]['p']['Enabled']===($mode==='activate'),'new instance wrong');
  assertSetup(json_decode($I[50185]['p']['Members'],true)===[['InstanceID'=>25260],['InstanceID'=>27084],['InstanceID'=>$id]],'panic append wrong');
  assertSetup(json_decode($I[48277]['p']['SyncOffMembers'],true)===[['InstanceID'=>$id]],'central append wrong');
  assertSetup($I[48277]['p']['GarageAmpelInstance']===59684,'garage permission changed');
  assertSetup($I[48277]['p']['SendModule']===44345&&$I[48277]['p']['Table']==='A'&&$I[48277]['p']['Key']===2,'central telegram changed');
  assertSetup($I[57272]['ObjectIsHidden']===($mode==='activate')&&$I[$id]['ObjectIsHidden']===($mode!=='activate'),'wrong light visibility');
 } elseif(in_array($mode,['rollback','unreachable','visibilityfail'],true)){
  assertSetup(str_contains($out,'ABBRUCH')&&$I[50185]===$before[50185]&&$I[48277]===$before[48277],'rollback failed: '.$out);
  assertSetup(!($I[60000]['p']['Enabled']??true),'new partial instance active');
  assertSetup($I[57272]===$before[57272]&&$I[60000]['ObjectIsHidden'],'visibility rollback failed');
 } else throw new RuntimeException('unknown mode');
 foreach($before as $id=>$obj)if(!in_array($id,[48277,50185,61000],true)){if($id===57272&&$mode==='activate')$obj['ObjectIsHidden']=true;assertSetup($I[$id]===$obj,'unrelated instance altered: '.$id);}
 foreach($beforeV as $id=>$obj)assertSetup($V[$id]===$obj,'foreign variable changed: '.$id);
 foreach($W as $write)assertSetup(in_array($write[1],[60000,50185,48277,57272],true),'unexpected write target '.json_encode($write));
 echo "Setup guard $mode OK\n";
} finally {
 foreach(glob($simDir.'user/*')?:[] as $f)unlink($f);rmdir($simDir.'user');rmdir($simDir);
}
