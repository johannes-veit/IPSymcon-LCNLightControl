<?php
declare(strict_types=1);

/*
 * EINRICHTUNG EG GARDEROBE - IP-Symcon 9.0, LCN Light Control >= 0.6.3
 * Standard: NUR LESEN. Shelly-IDs anhand des Screenshots vom 22.12.2026 festgelegt.
 * APPLY=true erzeugt / ergänzt ausschließlich die unten geprüften Objekte.
 * ACTIVATE=false lässt Synchronisierung deaktiviert. Aktivierung separat.
 * Keine LCN-Programmierung, keine Lampenschaltbefehle in diesem Skript.
 */
$SHELLY_INSTANCE_ID = 57272;
$SHELLY_STATUS_ID = 42587;
$SHELLY_REACH_ID = 57136;
$SHELLY_IP_ID = 43540;
$SHELLY_IP = '192.168.103.89';
$APPLY = false;
$ACTIVATE = false;

$guid = '{2B4EE716-9D8F-40E2-A821-BB8809F9F9E8}';
$lightGuid = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
$groupGuid = '{496D7C2B-32AD-42B8-B1BF-51CD220F8665}';
$commandGuid = '{2A715971-485C-48A6-B081-1F56F64F54EE}';
$lcnGuid = '{0E31FED6-E465-4621-95D4-AAF2683C41EC}';
$unitGuid = '{2D871359-14D8-493F-9B01-26432E3A710F}';
$shellyGuid = '{86104D43-1A2F-EFA8-CB86-EBE8979F8D1A}';
$category=39787; $send=57174; $actor=15856; $unit=38076; $status=28202; $level=12270;
$panic=50185; $central=48277; $centralSender=44345; $centralGarage=59684; $name='EG Garderobe'; $ident='JV_EG_Garderobe_Sync';

function gvAssert(bool $ok, string $msg): void { if (!$ok) throw new RuntimeException($msg); }
function gvModule(int $id, string $guid): void {
    gvAssert($id>0 && IPS_InstanceExists($id) && strtoupper(IPS_GetInstance($id)['ModuleInfo']['ModuleID'])===$guid,'Falsche/fehlende Instanz #'.$id);
}
function gvVariable(int $id,int $parent,string $ident,int $type): void {
    gvAssert(IPS_VariableExists($id) && IPS_GetParent($id)===$parent &&
        IPS_GetObject($id)['ObjectIdent']===$ident && IPS_GetVariable($id)['VariableType']===$type,
        'Variable nicht eindeutig: #'.$id.' / '.$ident);
}
function gvConfig(int $id): array {
    $value=json_decode(IPS_GetConfiguration($id),true,512,JSON_THROW_ON_ERROR);
    gvAssert(is_array($value),'Konfiguration nicht lesbar: #'.$id);
    return $value;
}
function gvRows(string $json): array {
    $rows=json_decode($json,true,512,JSON_THROW_ON_ERROR);
    gvAssert(is_array($rows) && array_is_list($rows),'Ungültige Mitgliederliste');
    foreach ($rows as $row) gvAssert(is_array($row) && isset($row['InstanceID']) && (int)$row['InstanceID']>0,'Ungültiges Mitglied');
    return $rows;
}
function gvAppend(array $rows,int $id): array {
    foreach ($rows as $row) if ((int)$row['InstanceID']===$id) return $rows;
    $rows[]=['InstanceID'=>$id]; return $rows;
}
function gvHidden(int $id): bool {
    return (bool)IPS_GetObject($id)['ObjectIsHidden'];
}
function gvSetHidden(int $id,bool $hidden): void {
    if (gvHidden($id)===$hidden) return;
    gvAssert(IPS_SetHidden($id,$hidden) && gvHidden($id)===$hidden,'Sichtbarkeit nicht bestätigt: #'.$id);
}
$created=0; $existing=0; $changed=[]; $oldSync=null; $oldPanic=null; $oldCentral=null;
$writeAttempted=false; $backupPath=''; $oldShellyHidden=null; $oldSyncHidden=null;

try {
    gvAssert(IPS_GetKernelRunlevel()===10103,'Symcon nicht betriebsbereit.');
    gvAssert(!$ACTIVATE || $APPLY,'ACTIVATE setzt APPLY voraus.');
    gvAssert(IPS_CategoryExists($category) && IPS_GetName($category)==='Licht','Licht-Kategorie stimmt nicht.');
    gvModule($send,$lcnGuid); gvModule($actor,$lcnGuid); gvModule($unit,$unitGuid);
    gvAssert((int)IPS_GetProperty($send,'Segment')===0 && (int)IPS_GetProperty($send,'Target')===61,'M61 stimmt nicht.');
    gvAssert((int)IPS_GetProperty($actor,'Segment')===0 && (int)IPS_GetProperty($actor,'Target')===51,'M51 stimmt nicht.');
    gvAssert((int)IPS_GetInstance($unit)['ConnectionID']===$actor &&
        (int)IPS_GetProperty($unit,'Channel')===2 && (int)IPS_GetProperty($unit,'Unit')===0,'Aktor-Ausgang stimmt nicht.');
    gvVariable($status,$unit,'Status',0); gvVariable($level,$unit,'Intensity',1);
    gvModule($panic,$groupGuid); gvModule($central,$commandGuid);
    gvAssert(IPS_GetParent($panic)===$category && strcasecmp(IPS_GetName($panic),'Panik')===0,'Panik-Instanz stimmt nicht.');
    // Live diagnosis 22.12.2026: central OFF moved to M32/A2 since the backups.
    // These are preconditions only; the telegram and garage settings are never rewritten.
    gvModule($centralSender,$lcnGuid);
    gvAssert((int)IPS_GetProperty($centralSender,'Segment')===0 &&
        (int)IPS_GetProperty($centralSender,'Target')===32,'Zentral-AUS-Sendemodul M32 stimmt nicht.');
    gvAssert(strcasecmp(IPS_GetName($central),'alle Lichter aus')===0 &&
        (int)IPS_GetProperty($central,'SendModule')===$centralSender &&
        IPS_GetProperty($central,'Table')==='A' && (int)IPS_GetProperty($central,'Key')===2 &&
        (int)IPS_GetProperty($central,'GarageAmpelInstance')===$centralGarage,
        'Zentral-AUS-Instanz, M32/A2 oder RGB-Garagenzuordnung stimmt nicht.');
    $oldPanic=gvConfig($panic); $oldCentral=gvConfig($central);
    $pRows=gvRows((string)$oldPanic['Members']);
    gvAssert(isset($oldCentral['SyncOffMembers']),'Modulupdate 0.6.3 zuerst manuell installieren.');
    $cRows=gvRows((string)$oldCentral['SyncOffMembers']);

    // No implicit name-based assignment or deletion, even if a duplicate exists.
    foreach (IPS_GetChildrenIDs($category) as $child) {
        $obj=IPS_GetObject($child);
        if ($obj['ObjectIdent']===$ident || strcasecmp(IPS_GetName($child),$name)===0) {
            gvAssert($existing===0,'Mehrdeutige Garderobenobjekte; Abbruch.');
            gvModule($child,$guid);
            gvAssert($obj['ObjectIdent']===$ident && IPS_GetName($child)===$name,'Vorhandene Instanz nicht durch dieses Skript identifizierbar.');
            $existing=$child;
        }
    }
    foreach (IPS_GetInstanceListByModuleID($lightGuid) as $id) {
        gvAssert((int)IPS_GetProperty($id,'FeedbackVariable')!==$level &&
            (int)IPS_GetProperty($id,'OutputInstance')!==$unit, 'Ausgang bereits als Einzellicht #'.$id.' eingerichtet.');
    }
    foreach (IPS_GetInstanceListByModuleID($guid) as $id) {
        if ($id===$existing) continue;
        gvAssert((int)IPS_GetProperty($id,'LCNUnit')!==$unit &&
            ($SHELLY_STATUS_ID===0 || (int)IPS_GetProperty($id,'ShellyStatus')!==$SHELLY_STATUS_ID),
            'Endpunkt bereits durch Synchronlicht #'.$id.' belegt.');
    }
    if ($SHELLY_INSTANCE_ID>0 || $SHELLY_STATUS_ID>0) {
        gvModule($SHELLY_INSTANCE_ID,$shellyGuid);
        gvVariable($SHELLY_STATUS_ID,$SHELLY_INSTANCE_ID,'switch_0_output',0);
        $v=IPS_GetVariable($SHELLY_STATUS_ID);
        gvAssert((int)$v['VariableAction']===$SHELLY_INSTANCE_ID && (int)$v['VariableCustomAction']===0,'Shelly-Aktionszuordnung stimmt nicht.');
        $reach=IPS_GetObjectIDByIdent('Reachable',$SHELLY_INSTANCE_ID);
        gvAssert($reach===$SHELLY_REACH_ID,'Shelly-Erreichbarkeits-ID stimmt nicht.');
        gvVariable($reach,$SHELLY_INSTANCE_ID,'Reachable',0);
        gvVariable($SHELLY_IP_ID,$SHELLY_INSTANCE_ID,'wifi_sta_ip',3);
        gvAssert(GetValueString($SHELLY_IP_ID)===$SHELLY_IP,'Shelly-IP stimmt nicht.');
        gvAssert(IPS_GetParent($SHELLY_INSTANCE_ID)===$category,'Shelly liegt nicht in Licht; keine automatische Verschiebung.');
        gvAssert(IPS_GetName($SHELLY_INSTANCE_ID)==='Kleiderständer','Shelly-Instanzname stimmt nicht.');
        $oldShellyHidden=gvHidden($SHELLY_INSTANCE_ID);
        echo "Shelly bestätigt: #".$SHELLY_INSTANCE_ID.", Status #".$SHELLY_STATUS_ID.", Reachable #".$reach."\n";
    } else {
        gvAssert(!$APPLY,'Shelly-Instanz und Status-ID fehlen.');
        echo "Shelly noch nicht eingetragen. Keine Installation.\n";
    }
    if ($existing>0) {
        $oldSync=gvConfig($existing); $oldSyncHidden=gvHidden($existing);
        gvAssert((int)$oldSync['LCNUnit']===$unit &&
            (int)$oldSync['ExpectedSegment']===0 && (int)$oldSync['ExpectedModule']===51 &&
            (int)$oldSync['ExpectedOutput']===2 &&
            ($SHELLY_STATUS_ID===0 || (int)$oldSync['ShellyStatus']===$SHELLY_STATUS_ID),
            'Vorhandenes Synchronlicht passt nicht zur Zielkonfiguration; keine Umstellung.');
    }
    echo "LCN M61/C2 -> M51/A2: bestätigt. Garderobenstatus #$status, Intensität #$level.\n";
    echo "Panik #$panic, Zentral AUS #$central (M32/A2, RGB Garage #$centralGarage); bestehende Mitglieder bleiben erhalten.\n";
    echo "Vorhandene Synchroninstanz: ".($existing?:'keine')."\n";
    if (!$APPLY) { echo "NUR LESEN: keine Änderungen.\n"; return; }

    // Write only a local, scoped backup of the affected configs; no credentials.
    $backupPath=rtrim(IPS_GetKernelDir(),"/\\").DIRECTORY_SEPARATOR.'user'.DIRECTORY_SEPARATOR.'EG_Garderobe_Einrichtung_'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.json';
    $snapshot=['datum'=>date(DATE_ATOM),'panicID'=>$panic,'panic'=>$oldPanic,'centralID'=>$central,'central'=>$oldCentral,
        'syncID'=>$existing,'sync'=>$oldSync,'syncHidden'=>$oldSyncHidden,
        'shellyID'=>$SHELLY_INSTANCE_ID,'shellyHidden'=>$oldShellyHidden];
    gvAssert(file_put_contents($backupPath,json_encode($snapshot,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX)!==false,'Sicherung fehlgeschlagen; keine Änderungen.');
    echo "Konfigurationssicherung erstellt: ".$backupPath."\n";
    $writeAttempted=true;
    $id=$existing;
    if (!$id) {
        $created=$id=IPS_CreateInstance($guid);
        gvAssert($id>0,'Erstellung fehlgeschlagen.');
        IPS_SetParent($id,$category); IPS_SetName($id,$name); IPS_SetIdent($id,$ident);
        IPS_SetIcon($id,'Light');
        gvSetHidden($id,true); // no duplicate light tile while inactive
        IPS_SetProperty($id,'Enabled',false);
        IPS_SetProperty($id,'LCNUnit',$unit);
        IPS_SetProperty($id,'ExpectedSegment',0);
        IPS_SetProperty($id,'ExpectedModule',51);
        IPS_SetProperty($id,'ExpectedOutput',2);
        IPS_SetProperty($id,'ShellyStatus',$SHELLY_STATUS_ID);
        IPS_ApplyChanges($id);
    }
    // Never disable an already active instance on an idempotent rerun.
    $newP=gvAppend($pRows,$id); $newC=gvAppend($cRows,$id);
    if ($newP!==$pRows) {
        $changed[]='panic';
        IPS_SetProperty($panic,'Members',json_encode($newP,JSON_THROW_ON_ERROR));
        IPS_ApplyChanges($panic);
    }
    if ($newC!==$cRows) {
        $changed[]='central';
        IPS_SetProperty($central,'SyncOffMembers',json_encode($newC,JSON_THROW_ON_ERROR));
        IPS_ApplyChanges($central);
    }
    // Validate before explicitly arming, including actual membership and all unchanged properties.
    $pNow=gvConfig($panic); $cNow=gvConfig($central);
    gvAssert(gvRows($pNow['Members'])===$newP && gvRows($cNow['SyncOffMembers'])===$newC,'Mitgliedschaft nicht bestätigt.');
    unset($pNow['Members'],$oldPanic['Members'],$cNow['SyncOffMembers'],$oldCentral['SyncOffMembers']);
    gvAssert($pNow==$oldPanic && $cNow==$oldCentral,'Unerwartete Änderung an Panik/Zentral-Konfiguration.');
    if ($ACTIVATE && !IPS_GetProperty($id,'Enabled')) {
        $changed[]='sync';
        gvAssert(GetValueBoolean($reach),'Shelly nicht erreichbar. Aktivierung verweigert.');
        // All configured data have been verified. This permits later timer
        // commands only after fresh feedback, never direct commands in installer.
        IPS_SetProperty($id,'Enabled',true);
        IPS_ApplyChanges($id);
        gvAssert(IPS_GetInstance($id)['InstanceStatus']!==201,'Synchronlicht meldet Konfigurationsfehler.');
    }
    if ($ACTIVATE) {
        gvAssert(IPS_GetProperty($id,'Enabled')===true,'Synchronisierung ist nicht aktiviert.');
        $changed[]='visibility';
        gvSetHidden($SHELLY_INSTANCE_ID,true);
        gvSetHidden($id,false);
    }
    echo "Instanz #".$id." bereit. Aktiviert: ".(IPS_GetProperty($id,'Enabled')?'JA':'NEIN')."\n";
    echo "Statusvariable #".IPS_GetObjectIDByIdent('Status',$id)."\n";
    echo LCS_Diagnosis($id)."\n";
} catch (Throwable $e) {
    // Roll back only touched properties, never restore or delete other objects.
    echo "ABBRUCH: ".$e->getMessage()."\n";
    if ($writeAttempted) {
        try {
            if ($created && IPS_InstanceExists($created)) {
                IPS_SetProperty($created,'Enabled',false); IPS_ApplyChanges($created);
            } elseif (in_array('sync',$changed,true) && $existing && $oldSync!==null) {
                IPS_SetProperty($existing,'Enabled',(bool)$oldSync['Enabled']); IPS_ApplyChanges($existing);
            }
            if (in_array('central',$changed,true)) {
                IPS_SetProperty($central,'SyncOffMembers',$snapshot['central']['SyncOffMembers']); IPS_ApplyChanges($central);
            }
            if (in_array('panic',$changed,true)) {
                IPS_SetProperty($panic,'Members',$snapshot['panic']['Members']); IPS_ApplyChanges($panic);
            }
            if (in_array('visibility',$changed,true) && $oldShellyHidden!==null) {
                gvSetHidden($SHELLY_INSTANCE_ID,$oldShellyHidden);
                if ($existing && $oldSyncHidden!==null) gvSetHidden($existing,$oldSyncHidden);
            }
            if ($created && IPS_InstanceExists($created)) gvSetHidden($created,true);
            // Keep only the newly created, disabled instance for inspection; never delete objects.
            if ($created && IPS_InstanceExists($created)) echo "Neue Instanz #$created bleibt deaktiviert zur Prüfung.\n";
            echo "Betroffene Änderungen zurückgesetzt; Sicherung: $backupPath\n";
        } catch (Throwable $rollback) {
            echo "Rollback nur teilweise möglich: ".$rollback->getMessage()."; Sicherung: $backupPath\n";
        }
    }
}
