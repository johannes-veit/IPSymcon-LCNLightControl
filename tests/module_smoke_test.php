<?php

declare(strict_types=1);

$GLOBALS['SIM'] = [
    'instances' => [],
    'variables' => [],
    'objects' => [],
    'children' => [],
    'commands' => [],
    'hidden' => [],
    'icons' => [],
    'timers' => [],
    'nextVar' => 5000,
];

class IPSModuleStrict
{
    public int $InstanceID;
    protected array $properties = [];
    protected array $attributes = [];
    protected array $idents = [];
    protected array $references = [];
    public string $lastVisualization = '';

    public function __construct(int $id = 0) { $this->InstanceID = $id; $GLOBALS['SIM']['instances'][$id]['object'] = $this; }
    public function Create(): void {}
    public function ApplyChanges(): void {}
    public function Migrate(string $JSONData): string { return ''; }
    public function SetTestProperty(string $name, mixed $value): void { $this->properties[$name] = $value; $GLOBALS['SIM']['instances'][$this->InstanceID]['properties'][$name] = $value; }
    protected function RegisterPropertyInteger(string $n, int $v): void { $this->properties[$n] ??= $v; }
    protected function RegisterPropertyString(string $n, string $v): void { $this->properties[$n] ??= $v; }
    protected function RegisterPropertyBoolean(string $n, bool $v): void { $this->properties[$n] ??= $v; }
    protected function ReadPropertyInteger(string $n): int { return (int) ($this->properties[$n] ?? 0); }
    protected function ReadPropertyString(string $n): string { return (string) ($this->properties[$n] ?? ''); }
    protected function ReadPropertyBoolean(string $n): bool { return (bool) ($this->properties[$n] ?? false); }
    protected function RegisterAttributeInteger(string $n, int $v): void { $this->attributes[$n] ??= $v; }
    protected function RegisterAttributeString(string $n, string $v): void { $this->attributes[$n] ??= $v; }
    protected function RegisterAttributeBoolean(string $n, bool $v): void { $this->attributes[$n] ??= $v; }
    protected function ReadAttributeInteger(string $n): int { return (int) ($this->attributes[$n] ?? 0); }
    protected function ReadAttributeString(string $n): string { return (string) ($this->attributes[$n] ?? ''); }
    protected function ReadAttributeBoolean(string $n): bool { return (bool) ($this->attributes[$n] ?? false); }
    protected function WriteAttributeInteger(string $n, int $v): void { $this->attributes[$n] = $v; }
    protected function WriteAttributeString(string $n, string $v): void { $this->attributes[$n] = $v; }
    protected function WriteAttributeBoolean(string $n, bool $v): void { $this->attributes[$n] = $v; }
    protected function MaintainVariable(string $ident, string $name, int $type, mixed $profile, int $pos, bool $keep): bool {
        if ($keep) {
            $created = !isset($this->idents[$ident]);
            $this->makeVar($ident, $name, $type, $type === 0 ? false : 0, $profile);
            return $created;
        }
        if (isset($this->idents[$ident])) {
            $id = $this->idents[$ident];
            unset($GLOBALS['SIM']['variables'][$id], $GLOBALS['SIM']['objects'][$id], $this->idents[$ident], $GLOBALS['SIM']['hidden'][$id]);
            $GLOBALS['SIM']['children'][$this->InstanceID] = array_values(array_filter($GLOBALS['SIM']['children'][$this->InstanceID] ?? [], static fn (int $child): bool => $child !== $id));
        }
        return false;
    }
    private function makeVar(string $ident, string $name, int $type, mixed $default, mixed $profile): void {
        if (isset($this->idents[$ident])) return;
        $id = ++$GLOBALS['SIM']['nextVar'];
        $this->idents[$ident] = $id;
        $GLOBALS['SIM']['variables'][$id] = ['VariableType'=>$type,'VariableProfile'=>$profile,'VariableCustomProfile'=>'','VariableUpdated'=>time(),'value'=>$default];
        $GLOBALS['SIM']['objects'][$id] = ['ObjectName'=>$name,'ObjectIdent'=>$ident,'ParentID'=>$this->InstanceID];
        $GLOBALS['SIM']['children'][$this->InstanceID][] = $id;
    }
    protected function EnableAction(string $ident): void {}
    protected function SetVisualizationType(int $type): bool { $GLOBALS['SIM']['instances'][$this->InstanceID]['visualizationType'] = $type; return true; }
    protected function RegisterReference(int $id): void { $this->references[$id] = $id; }
    protected function UnregisterReference(int $id): void { unset($this->references[$id]); }
    protected function GetReferenceList(): array { return array_values($this->references); }
    protected function RegisterMessage(int $id, int $msg): void {}
    protected function UnregisterMessage(int $id, int $msg): void {}
    protected function RegisterTimer(string $name, int $interval, string $script): void { $GLOBALS['SIM']['timers'][$this->InstanceID][$name] = ['interval'=>$interval,'script'=>$script]; }
    protected function SetTimerInterval(string $name, int $interval): void { $GLOBALS['SIM']['timers'][$this->InstanceID][$name]['interval'] = $interval; }
    protected function SetSummary(string $s): void { $GLOBALS['SIM']['instances'][$this->InstanceID]['summary'] = $s; }
    protected function SetStatus(int $s): void { $GLOBALS['SIM']['instances'][$this->InstanceID]['status'] = $s; }
    protected function UpdateVisualizationValue(string $v): void { $this->lastVisualization = $v; }
    protected function SendDebug(string $a, string $b, int $c): void {}
    protected function GetValue(string $ident): mixed { return GetValue($this->idents[$ident]); }
    protected function SetValue(string $ident, mixed $value): void { SetValue($this->idents[$ident], $value); }
    public function GetIDForIdent(string $ident): int { return $this->idents[$ident] ?? 0; }
}

function IPS_InstanceExists(int $id): bool { return isset($GLOBALS['SIM']['instances'][$id]); }
function IPS_VariableExists(int $id): bool { return isset($GLOBALS['SIM']['variables'][$id]); }
function IPS_ObjectExists(int $id): bool { return isset($GLOBALS['SIM']['instances'][$id]) || isset($GLOBALS['SIM']['variables'][$id]) || isset($GLOBALS['SIM']['objects'][$id]); }
function IPS_HasChildren(int $id): bool { return (bool) ($GLOBALS['SIM']['children'][$id] ?? []); }
function IPS_GetVariable(int $id): array { return $GLOBALS['SIM']['variables'][$id]; }
function IPS_GetObject(int $id): array { return $GLOBALS['SIM']['objects'][$id] ?? ['ObjectName'=>'','ObjectIdent'=>'','ParentID'=>0]; }
function IPS_GetChildrenIDs(int $id): array { return $GLOBALS['SIM']['children'][$id] ?? []; }
function IPS_GetObjectIDByIdent(string $ident, int $parent): int|false {
    foreach (IPS_GetChildrenIDs($parent) as $id) if (($GLOBALS['SIM']['objects'][$id]['ObjectIdent'] ?? '') === $ident) return $id;
    if (isset($GLOBALS['SIM']['instances'][$parent]['object'])) return $GLOBALS['SIM']['instances'][$parent]['object']->GetIDForIdent($ident) ?: false;
    return false;
}
function GetValue(int $id): mixed { return $GLOBALS['SIM']['variables'][$id]['value']; }
function SetValue(int $id, mixed $v): void { $GLOBALS['SIM']['variables'][$id]['value'] = $v; $GLOBALS['SIM']['variables'][$id]['VariableUpdated'] = time(); }
function IPS_GetName(int $id): string { return $GLOBALS['SIM']['instances'][$id]['name'] ?? ('#'.$id); }
function IPS_GetInstance(int $id): array { return ['ModuleInfo'=>['ModuleID'=>$GLOBALS['SIM']['instances'][$id]['moduleID'] ?? ''],'ConnectionID'=>$GLOBALS['SIM']['instances'][$id]['connectionID'] ?? 0]; }
function IPS_GetProperty(int $id, string $name): mixed { return $GLOBALS['SIM']['instances'][$id]['properties'][$name] ?? null; }
function IPS_GetInstanceListByModuleID(string $moduleID): array {
    $result = [];
    foreach ($GLOBALS['SIM']['instances'] as $id => $instance) {
        if (strtoupper((string) ($instance['moduleID'] ?? '')) === strtoupper($moduleID)) $result[] = (int) $id;
    }
    return $result;
}
function IPS_SetIcon(int $id, string $icon): bool { $GLOBALS['SIM']['icons'][$id] = $icon; return true; }
function IPS_SetHidden(int $id, bool $hidden): bool { $GLOBALS['SIM']['hidden'][$id] = $hidden; return true; }
function LCN_SendCommand(int $id, string $fn, string $data): bool { $GLOBALS['SIM']['commands'][] = ['send',$id,$fn,$data]; return true; }
function LCN_SetIntensity(int $id, int $level, int $ramp): bool { $GLOBALS['SIM']['commands'][] = ['forbidden-level',$id,$level,$ramp]; return true; }
function RequestAction(int $id, mixed $value): bool { $GLOBALS['SIM']['commands'][] = ['forbidden-requestAction',$id,$value]; return true; }
function LCN_RequestStatus(int $id): bool { $GLOBALS['SIM']['commands'][] = ['request-status',$id]; return true; }
function IPS_Sleep(int $ms): void {}

require_once dirname(__DIR__) . '/LCNLight/module.php';
require_once dirname(__DIR__) . '/LCNLightGroup/module.php';
require_once dirname(__DIR__) . '/LCNCommand/module.php';

function LCL_GetStatusVariableID(int $id): int { return $GLOBALS['SIM']['instances'][$id]['object']->GetStatusVariableID(); }
function LCL_GetPowerState(int $id): int { return $GLOBALS['SIM']['instances'][$id]['object']->GetPowerState(); }
function LCL_SetPower(int $id, bool $s): bool { return $GLOBALS['SIM']['instances'][$id]['object']->SetPower($s); }
function LCL_RequestHardwareStatus(int $id): bool { return $GLOBALS['SIM']['instances'][$id]['object']->RequestHardwareStatus(); }
function LCL_SyncFeedback(int $id): void { $GLOBALS['SIM']['instances'][$id]['object']->SyncFeedback(); }
function LCL_PollExternalStatus(int $id): void { $GLOBALS['SIM']['instances'][$id]['object']->PollExternalStatus(); }

function assertTrue(bool $v, string $m): void { if (!$v) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

// M31 + native LCN output instance. The output instance is intentionally NOT a
// child of M31 in the object tree; only its Intensity variable is selected manually.
$GLOBALS['SIM']['instances'][200] = ['name'=>'M31','moduleID'=>'{LCN-MODULE}'];
$GLOBALS['SIM']['instances'][300] = [
    'name'=>'Ausgang 1',
    'moduleID'=>'{2D871359-14D8-493F-9B01-26432E3A710F}',
    'connectionID'=>999,
    'properties'=>['Unit'=>0,'Channel'=>0]
];
$GLOBALS['SIM']['variables'][301] = ['VariableType'=>1,'VariableProfile'=>'~Intensity.100','VariableCustomProfile'=>'','VariableUpdated'=>time(),'value'=>55];
$GLOBALS['SIM']['objects'][301] = ['ObjectName'=>'Intensität','ObjectIdent'=>'Intensity','ParentID'=>300];
$GLOBALS['SIM']['children'][300][] = 301;
$GLOBALS['SIM']['variables'][302] = ['VariableType'=>0,'VariableProfile'=>'~Switch','VariableCustomProfile'=>'','VariableUpdated'=>time(),'value'=>true];
$GLOBALS['SIM']['objects'][302] = ['ObjectName'=>'Status','ObjectIdent'=>'Status','ParentID'=>300];
$GLOBALS['SIM']['children'][300][] = 302;

$light = new LCNLight(1000);
$GLOBALS['SIM']['instances'][1000]['name'] = 'EG Wohnen Kamin';
$GLOBALS['SIM']['instances'][1000]['moduleID'] = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
$light->Create();
$light->SetTestProperty('SendModule', 200);
$light->SetTestProperty('OutputNumber', 1);
$light->SetTestProperty('Table', 'A');
$light->SetTestProperty('Key', 3);
$light->SetTestProperty('Dimmable', true);
$light->SetTestProperty('LightType', 1); // AO1R: linear 0..100 %
$light->SetTestProperty('FeedbackVariable', 301);
$light->ApplyChanges();

assertTrue(($GLOBALS['SIM']['instances'][1000]['visualizationType'] ?? -1) === 1, 'LCNLight muss HTML-SDK als individuelle Kacheldarstellung verwenden');
$tile = $light->GetVisualizationTile();
assertTrue(str_contains($tile, 'id="full100"'), 'Visualisierung muss den 100%-Button enthalten');
assertTrue(str_contains($tile, "requestAction('Brightness', 100)"), '100%-Button muss Brightness=100 auslösen');
assertTrue(($GLOBALS['SIM']['instances'][1000]['status'] ?? 0) === 102, 'Manuelle native Intensity muss als gültige Rückmeldung akzeptiert werden');
assertTrue($light->GetFeedbackVariableID() === 301, 'Exakt manuell gewählte Intensity muss verwendet werden');
assertTrue(str_contains((string) ($GLOBALS['SIM']['instances'][1000]['summary'] ?? ''), 'STATUS #302'), 'Native Status-Variable derselben Ausgangsinstanz muss automatisch gekoppelt werden');
assertTrue(GetValue($light->GetIDForIdent('Status')) === true, 'Intensity=55 muss EIN ergeben');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 55, 'Helligkeit muss 55% sein');
assertTrue($light->GetResolvedOutputInstanceID() === 300, 'Parent der Intensity muss als native Ausgangsinstanz geliefert werden');
assertTrue(count($GLOBALS['SIM']['commands']) === 0, 'ApplyChanges darf keinen automatischen Busbefehl senden');

$brightnessID = $light->GetBrightnessVariableID();
assertTrue(($GLOBALS['SIM']['hidden'][$brightnessID] ?? false) === true, 'Dimmer muss standardmäßig verborgen sein');
$light->RequestAction('DimmerVisible', true);
assertTrue(($GLOBALS['SIM']['hidden'][$brightnessID] ?? true) === false, 'Dimmer-Schalter muss Helligkeit einblenden');

// Core regression: native visualization must not fall back after its temporary UI
// action state. We write our own variable immediately after successful command.
$beforeOff = count($GLOBALS['SIM']['commands']);
$light->RequestAction('Status', false);
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeOff + 1, 'Status AUS muss genau einen TS-Befehl senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',200,'TS','K---00100000'], 'A3 Kurzkommando falsch');
assertTrue(GetValue($light->GetIDForIdent('Status')) === false, 'Eigener Status muss nach erfolgreichem AUS sofort stabil auf AUS stehen');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 0, 'AUS muss eigene Helligkeit auf 0 setzen');

// Unchanged stale source value must not overwrite local state.
$light->MessageSink(time(), 301, 10603, [55, false, 55, time()]);
assertTrue(GetValue($light->GetIDForIdent('Status')) === false, 'Unveränderte Rückmeldungs-Wiederholung darf lokalen Zustand nicht überschreiben');

// Real native OFF confirms OFF: Status and Intensity belong to the same output.
$GLOBALS['SIM']['variables'][301]['value'] = 0;
$GLOBALS['SIM']['variables'][301]['VariableUpdated'] = time();
$GLOBALS['SIM']['variables'][302]['value'] = false;
$GLOBALS['SIM']['variables'][302]['VariableUpdated'] = time();
$light->MessageSink(time(), 302, 10603, []);
assertTrue($light->GetPowerState() === 0, 'Native Status AUS + Intensity 0 muss AUS bestätigen');

// ON: local state is updated immediately and uses last known memory level for display.
$beforeOn = count($GLOBALS['SIM']['commands']);
$light->RequestAction('Status', true);
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeOn + 1, 'Status EIN muss genau einen TS-Befehl senden');
assertTrue(GetValue($light->GetIDForIdent('Status')) === true, 'Eigener Status muss nach erfolgreichem EIN sofort stabil auf EIN stehen');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 55, 'EIN darf letzten bekannten Dimmwert für die Anzeige wiederverwenden');

// Again: an unchanged old zero update cannot undo the local action.
$light->MessageSink(time(), 301, 10603, [0, false, 0, time()]);
assertTrue(GetValue($light->GetIDForIdent('Status')) === true, 'Unverändertes 0 darf EIN nicht zurücksetzen');

// Real hardware feedback remains authoritative (GT8 priority).
$GLOBALS['SIM']['variables'][301]['value'] = 60;
$GLOBALS['SIM']['variables'][301]['VariableUpdated'] = time();
$light->MessageSink(time(), 301, 10603, []);
assertTrue(GetValue($light->GetIDForIdent('Status')) === true, 'Echte externe Rückmeldung 60% muss EIN setzen');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 60, 'Echte externe Rückmeldung 60% muss Helligkeit setzen');


// Core 0.5.15 regression: an external GT8/LCN memory command may update the native
// Status immediately while Intensity remains 0/stale. The module must still show EIN.
$GLOBALS['SIM']['variables'][301]['value'] = 0;
$GLOBALS['SIM']['variables'][301]['VariableUpdated'] = time();
$GLOBALS['SIM']['variables'][302]['value'] = true;
$GLOBALS['SIM']['variables'][302]['VariableUpdated'] = time();
$light->MessageSink(time(), 302, 10603, []);
assertTrue(GetValue($light->GetIDForIdent('Status')) === true, 'Externer GT8-Status EIN muss trotz Intensity 0 als EIN übernommen werden');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 60, 'Status EIN bei noch 0/staler Intensity darf den letzten Dimmwert nicht auf 0 zurücksetzen');

// Dimming: send one PCK command and mirror the value locally immediately.
$beforeDim = count($GLOBALS['SIM']['commands']);
$light->SetLevel(33);
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeDim + 1, 'Dimmen darf nur ein PCK-Kommando senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',200,'A1','DI033000'], '33% muss als A1DI033000 gesendet werden');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 33, 'Dimmbefehl muss eigenen Wert sofort auf 33% setzen');
assertTrue(GetValue($light->GetIDForIdent('Status')) === true, '33% muss lokalen Status EIN setzen');

// An unchanged stale 60% repeat must not undo 33%; a real changed value may.
$light->MessageSink(time(), 301, 10603, [60, false, 60, time()]);
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 33, 'Unveränderte alte 60%-Wiederholung darf 33% nicht überschreiben');
$GLOBALS['SIM']['variables'][301]['value'] = 72;
$GLOBALS['SIM']['variables'][301]['VariableUpdated'] = time();
$light->MessageSink(time(), 301, 10603, []);
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 72, 'Echte GT8-/LCN-Änderung muss Symcon überschreiben');

// Regression 0.5.13: Symcon documents MessageSink-$Data as undocumented.
// Even if Data[1] looks false, a real change of the native variable itself must
// be detected by reading GetValue() and must update the module (GT8 priority).
$GLOBALS['SIM']['variables'][301]['value'] = 68;
$GLOBALS['SIM']['variables'][301]['VariableUpdated'] = time();
$light->MessageSink(time(), 301, 10603, [999, false, 999, time()]);
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 68, 'GT8/LCN-Aenderung muss auch bei unbrauchbarem VM_UPDATE-Data anhand des echten Variablenwerts erkannt werden');

$forbidden = array_column($GLOBALS['SIM']['commands'], 0);
assertTrue(!in_array('forbidden-level', $forbidden, true), 'LCN_SetIntensity darf nicht aufgerufen werden');
assertTrue(!in_array('forbidden-requestAction', $forbidden, true), 'Native Variable RequestAction darf nicht aufgerufen werden');
assertTrue(($GLOBALS['SIM']['timers'][1000]['ExternalStatusPoll']['interval'] ?? 0) === 3000, 'Externe Statusabsicherung muss mit 3000 ms aktiv sein');
$beforeRequest = count($GLOBALS['SIM']['commands']);
$light->RequestOutputStatus();
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeRequest + 1, 'Manuelle Statusabfrage muss genau einen LCN_RequestStatus senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['request-status',200], 'Manuelle Statusabfrage muss das gewählte LCN-Modul abfragen');

// No auto detection: native output exists, but without explicit feedback selection
// a fresh instance must remain in feedback warning state.
$noAuto = new LCNLight(1001);
$GLOBALS['SIM']['instances'][1001]['name'] = 'Keine Auto-Erkennung';
$GLOBALS['SIM']['instances'][1001]['moduleID'] = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
$noAuto->Create();
$noAuto->SetTestProperty('SendModule', 200);
$noAuto->SetTestProperty('Dimmable', true);
$noAuto->ApplyChanges();
assertTrue($noAuto->GetFeedbackVariableID() === 0, 'Ohne manuelle Auswahl darf keine globale Auto-Erkennung stattfinden');
assertTrue(($GLOBALS['SIM']['instances'][1001]['status'] ?? 0) === 201, 'Ohne Rückmeldung muss Status 201 gesetzt werden');

// Wrong manual feedback (own module variable) must be rejected.
$wrong = new LCNLight(1002);
$GLOBALS['SIM']['instances'][1002]['name'] = 'Falsche Rückmeldung';
$GLOBALS['SIM']['instances'][1002]['moduleID'] = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
$wrong->Create();
$wrong->SetTestProperty('SendModule', 200);
$wrong->SetTestProperty('Dimmable', true);
$wrong->SetTestProperty('FeedbackVariable', $wrong->GetStatusVariableID());
$wrong->ApplyChanges();
assertTrue($wrong->GetFeedbackVariableID() === 0, 'Eigene Helligkeitsvariable darf nicht als LCN-Rückmeldung akzeptiert werden');
assertTrue(($GLOBALS['SIM']['instances'][1002]['status'] ?? 0) === 202, 'Falsche Rückmeldung muss Status 202 setzen');

// Migration: legacy OutputInstance -> exact native Intensity variable.
$persist = json_encode([
    'attributes' => ['ActiveFeedbackVariable'=>0],
    'configuration' => ['OutputInstance'=>300,'FeedbackVariable'=>0,'SendModule'=>200,'Table'=>'A','Key'=>3,'Dimmable'=>true,'OutputNumber'=>1]
]);
$migrated = $light->Migrate((string) $persist);
assertTrue($migrated !== '', 'Migrate muss alte OutputInstance-Auswahl in FeedbackVariable überführen');
$m = json_decode($migrated, true);
assertTrue(($m['configuration']['FeedbackVariable'] ?? null) === 301, 'Migrate muss native Intensity #301 übernehmen');
assertTrue(($m['configuration']['LightType'] ?? null) === 0, 'Bestehende 0.4.x-Instanz muss standardmäßig auf 230-V-LED-Spot migrieren');
assertTrue(($m['configuration']['ControlType'] ?? null) === 0, 'Bestehende Instanz muss beim Update sicher im bisherigen Ausgangsmodus bleiben');
assertTrue(($m['configuration']['RelayFeedbackVariable'] ?? null) === 0, 'Bestehende Instanz darf keine erfundene Relais-Rückmeldung erhalten');

// 230-V LED spot mapping: visual 0..100 % -> physical LCN 30..100 %.
$GLOBALS['SIM']['instances'][310] = [
    'name'=>'Ausgang 2',
    'moduleID'=>'{2D871359-14D8-493F-9B01-26432E3A710F}',
    'connectionID'=>999,
    'properties'=>['Unit'=>0,'Channel'=>1]
];
$GLOBALS['SIM']['variables'][311] = ['VariableType'=>1,'VariableProfile'=>'~Intensity.100','VariableCustomProfile'=>'','VariableUpdated'=>time(),'value'=>30];
$GLOBALS['SIM']['objects'][311] = ['ObjectName'=>'Intensität','ObjectIdent'=>'Intensity','ParentID'=>310];
$GLOBALS['SIM']['children'][310][] = 311;

$spot = new LCNLight(1010);
$GLOBALS['SIM']['instances'][1010]['name'] = '230V LED Spot';
$GLOBALS['SIM']['instances'][1010]['moduleID'] = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
$spot->Create();
$spot->SetTestProperty('SendModule', 200);
$spot->SetTestProperty('OutputNumber', 2);
$spot->SetTestProperty('Table', 'A');
$spot->SetTestProperty('Key', 4);
$spot->SetTestProperty('Dimmable', true);
$spot->SetTestProperty('LightType', 0);
$spot->SetTestProperty('FeedbackVariable', 311);
$spot->ApplyChanges();
assertTrue(GetValue($spot->GetIDForIdent('Status')) === true, 'LCN 30% muss beim 230-V-Spot als EIN gelten');
assertTrue(GetValue($spot->GetIDForIdent('Brightness')) === 0, 'LCN 30% muss beim 230-V-Spot als Visu 0% erscheinen');

$beforeSpot0 = count($GLOBALS['SIM']['commands']);
$spot->SetLevel(0);
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeSpot0 + 1, 'Spot 0% muss genau einen Dimm-Befehl senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',200,'A2','DI030000'], 'Spot Visu 0% muss LCN 30% senden');
assertTrue(GetValue($spot->GetIDForIdent('Status')) === true, 'Spot-Regler 0% ist Mindesthelligkeit und darf Status nicht ausschalten');
assertTrue(GetValue($spot->GetIDForIdent('Brightness')) === 0, 'Spot-Regler muss nach Mindesthelligkeit Visu 0% anzeigen');

$beforeSpot50 = count($GLOBALS['SIM']['commands']);
$spot->SetLevel(50);
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeSpot50 + 1, 'Spot 50% muss genau einen Dimm-Befehl senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',200,'A2','DI065000'], 'Spot Visu 50% muss LCN 65% senden');
assertTrue(GetValue($spot->GetIDForIdent('Brightness')) === 50, 'Spot Visu muss 50% beibehalten');

// Native feedback is mapped back from physical to visual scale.
$GLOBALS['SIM']['variables'][311]['value'] = 65;
$spot->MessageSink(time(), 311, 10603, [65, true, 30, time()]);
assertTrue(GetValue($spot->GetIDForIdent('Brightness')) === 50, 'LCN 65% muss als Spot-Visu 50% zurückgerechnet werden');
$GLOBALS['SIM']['variables'][311]['value'] = 100;
$spot->MessageSink(time(), 311, 10603, [100, true, 65, time()]);
assertTrue(GetValue($spot->GetIDForIdent('Brightness')) === 100, 'LCN 100% muss als Spot-Visu 100% erscheinen');
$GLOBALS['SIM']['variables'][311]['value'] = 20;
$spot->MessageSink(time(), 311, 10603, [20, true, 100, time()]);
assertTrue(GetValue($spot->GetIDForIdent('Status')) === false, 'LCN unter 30% muss beim getesteten 230-V-Spot als effektiv AUS gelten');
assertTrue(GetValue($spot->GetIDForIdent('Brightness')) === 0, 'LCN unter 30% darf keinen unbrauchbaren Prozentbereich in der Visu zeigen');

// AO1R remains exactly linear including 0% = off.
$light->SetTestProperty('LightType', 1);
$light->ApplyChanges();
$beforeAo0 = count($GLOBALS['SIM']['commands']);
$light->SetLevel(0);
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeAo0 + 1, 'AO1R 0% muss genau einen Befehl senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',200,'A1','DI000000'], 'AO1R Visu 0% muss LCN 0% senden');
assertTrue(GetValue($light->GetIDForIdent('Status')) === false, 'AO1R 0% muss Status AUS setzen');
$beforeAo50 = count($GLOBALS['SIM']['commands']);
$light->SetLevel(50);
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeAo50 + 1, 'AO1R 50% muss genau einen Befehl senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',200,'A1','DI050000'], 'AO1R Visu 50% muss LCN 50% linear senden');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 50, 'AO1R Visu 50% muss 50% bleiben');

// Dimmable false: no wasted Dimmer/Brightness variables.
$light->SetTestProperty('Dimmable', false);
$light->ApplyChanges();
assertTrue($light->GetBrightnessVariableID() === 0, 'Nicht dimmbar darf keine Helligkeitsvariable behalten');
assertTrue($light->GetIDForIdent('DimmerVisible') === 0, 'Nicht dimmbar darf keinen Dimmen-Schalter behalten');
$light->SetTestProperty('Dimmable', true);
$light->ApplyChanges();
assertTrue($light->GetBrightnessVariableID() > 0, 'Dimmbar muss Helligkeitsvariable anlegen');
assertTrue($light->GetIDForIdent('DimmerVisible') > 0, 'Dimmbar muss Dimmen-Schalter anlegen');


// 0.6.1: LCN relay light with intentionally different send and actor modules.
// Example pattern: M111/A3 sends a short key whose LCN programming toggles M194/relay 1.
$GLOBALS['SIM']['instances'][202] = ['name'=>'M111 Sender','moduleID'=>'{0E31FED6-E465-4621-95D4-AAF2683C41EC}'];
$GLOBALS['SIM']['instances'][203] = ['name'=>'M194 Relay Actor','moduleID'=>'{0E31FED6-E465-4621-95D4-AAF2683C41EC}'];
$GLOBALS['SIM']['instances'][320] = [
    'name'=>'Relais 2',
    'moduleID'=>'{2D871359-14D8-493F-9B01-26432E3A710F}',
    'connectionID'=>203,
    'properties'=>['Unit'=>1,'Channel'=>2]
];
$GLOBALS['SIM']['variables'][321] = ['VariableType'=>0,'VariableProfile'=>'~Switch','VariableCustomProfile'=>'','VariableUpdated'=>time(),'value'=>true];
$GLOBALS['SIM']['objects'][321] = ['ObjectName'=>'Status','ObjectIdent'=>'Status','ParentID'=>320];
$GLOBALS['SIM']['children'][320][] = 321;

$relayLight = new LCNLight(1020);
$GLOBALS['SIM']['instances'][1020]['name'] = 'Relaislicht';
$GLOBALS['SIM']['instances'][1020]['moduleID'] = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
$relayLight->Create();
$relayLight->SetTestProperty('SendModule', 202);
$relayLight->SetTestProperty('ControlType', 1);
$relayLight->SetTestProperty('Table', 'A');
$relayLight->SetTestProperty('Key', 5);
$relayLight->SetTestProperty('Dimmable', true); // muss im Relaismodus wirkungslos bleiben
$relayLight->SetTestProperty('RelayFeedbackVariable', 321);
$relayLight->ApplyChanges();
assertTrue(($GLOBALS['SIM']['instances'][1020]['status'] ?? 0) === 102, 'Gültige native Relais-Statusvariable muss Relaislicht aktiv setzen');
assertTrue($relayLight->GetFeedbackVariableID() === 321, 'Relaismodus muss exakt die manuell gewählte boolesche Rückmeldung verwenden');
assertTrue($relayLight->GetPowerState() === 1, 'Relaisstatus EIN muss als Licht EIN erscheinen');
assertTrue($relayLight->IsDimmable() === false, 'Relaismodus darf nie dimmbar sein');
assertTrue($relayLight->GetBrightnessVariableID() === 0, 'Relaismodus darf keine Helligkeitsvariable verschwenden');
assertTrue($relayLight->GetIDForIdent('DimmerVisible') === 0, 'Relaismodus darf keinen Dimmen-Schalter erzeugen');
assertTrue(str_contains((string)($GLOBALS['SIM']['instances'][1020]['summary'] ?? ''), 'LCN-Relais'), 'Relaismodus muss in der Summary erkennbar sein');
$relayForm = json_decode($relayLight->GetConfigurationForm(), true);
$relayFormJson = json_encode($relayForm, JSON_UNESCAPED_UNICODE);
assertTrue(str_contains((string)$relayFormJson, '"name":"RelayFeedbackVariable","caption":"LCN Relais-Status","visible":true'), 'Gespeicherter Relaismodus muss Relais-Rückmeldung sichtbar machen');
assertTrue(str_contains((string)$relayFormJson, '"name":"OutputNumber","caption":"Ausgang","minimum":1,"maximum":4,"visible":false'), 'Gespeicherter Relaismodus muss Ausgangsfeld ausblenden');
assertTrue(str_contains((string)($GLOBALS['SIM']['instances'][1020]['summary'] ?? ''), 'Aktor #203'), 'Relais-Summary muss das tatsächliche Aktormodul anzeigen');
$beforeRelayStatusRequest = count($GLOBALS['SIM']['commands']);
assertTrue($relayLight->RequestOutputStatus() === true, 'Manuelle Relais-Statusabfrage muss möglich sein');
assertTrue(end($GLOBALS['SIM']['commands']) === ['request-status',203], 'Relais-Statusabfrage muss das Aktormodul M194 und nicht das Sendemodul M111 abfragen');

$beforeRelayOff = count($GLOBALS['SIM']['commands']);
$relayLight->RequestAction('Status', false);
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeRelayOff + 1, 'Relaislicht AUS muss genau einen LCN-KURZ-Befehl senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',202,'TS','K---00001000'], 'Relaislicht A5 Kurzkommando falsch');
assertTrue($relayLight->GetPowerState() === 0, 'Relaislicht muss lokalen AUS-Zustand unmittelbar spiegeln');

// Native Bestätigung AUS und danach externer GT8-Umschaltvorgang EIN.
$GLOBALS['SIM']['variables'][321]['value'] = false;
$GLOBALS['SIM']['variables'][321]['VariableUpdated'] = time();
$relayLight->MessageSink(time(), 321, 10603, []);
$GLOBALS['SIM']['variables'][321]['value'] = true;
$GLOBALS['SIM']['variables'][321]['VariableUpdated'] = time();
$relayLight->MessageSink(time(), 321, 10603, []);
assertTrue($relayLight->GetPowerState() === 1, 'Externer GT8-/LCN-Relaiswechsel muss den Lichtstatus auf EIN aktualisieren');

$beforeForbiddenRelayDim = count($GLOBALS['SIM']['commands']);
assertTrue($relayLight->SetLevel(50) === false, 'Relaismodus muss Dimmen ablehnen');
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeForbiddenRelayDim, 'Relaismodus darf beim Dimmen keinen Busbefehl senden');

// Strukturell falscher Parent muss weiterhin abgewiesen werden: die gewählte
// Relais-Unit hängt hier nicht an einem nativen LCN-Modul.
$GLOBALS['SIM']['instances'][999] = ['name'=>'Kein LCN Modul','moduleID'=>'{NOT-LCN-MODULE}'];
$GLOBALS['SIM']['instances'][322] = [
    'name'=>'Relais falscher Parent',
    'moduleID'=>'{2D871359-14D8-493F-9B01-26432E3A710F}',
    'connectionID'=>999,
    'properties'=>['Unit'=>1,'Channel'=>3]
];
$GLOBALS['SIM']['variables'][323] = ['VariableType'=>0,'VariableProfile'=>'~Switch','VariableCustomProfile'=>'','VariableUpdated'=>time(),'value'=>false];
$GLOBALS['SIM']['objects'][323] = ['ObjectName'=>'Status','ObjectIdent'=>'Status','ParentID'=>322];
$GLOBALS['SIM']['children'][322][] = 323;
$wrongRelay = new LCNLight(1021);
$GLOBALS['SIM']['instances'][1021]['name'] = 'Relais falsche Zuordnung';
$GLOBALS['SIM']['instances'][1021]['moduleID'] = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
$wrongRelay->Create();
$wrongRelay->SetTestProperty('SendModule', 202);
$wrongRelay->SetTestProperty('ControlType', 1);
$wrongRelay->SetTestProperty('RelayFeedbackVariable', 323);
$wrongRelay->ApplyChanges();
assertTrue($wrongRelay->GetFeedbackVariableID() === 0, 'Relaisstatus ohne gültiges LCN-Aktormodul darf nicht akzeptiert werden');
assertTrue(($GLOBALS['SIM']['instances'][1021]['status'] ?? 0) === 202, 'Ungültige Relais-ConnectionID muss Status 202 auslösen');

// Regression 0.5.14: if spontaneous GT8 feedback is missing, the elected master
// must request every unique LCN module and then explicitly re-read native Intensity.
// At this point only light #1000 is fully configured for polling among the existing
// valid lights on send module #200 (spot #1010 uses the same module, so it must be deduped).
$GLOBALS['SIM']['variables'][301]['value'] = 84;
$beforePoll = count($GLOBALS['SIM']['commands']);
$light->PollExternalStatus();
$pollCommands = array_slice($GLOBALS['SIM']['commands'], $beforePoll);
$request200 = array_values(array_filter($pollCommands, static fn(array $c): bool => $c === ['request-status',200]));
assertTrue(count($request200) === 1, 'Polling muss dasselbe LCN-Modul pro Zyklus genau einmal abfragen');
$request203 = array_values(array_filter($pollCommands, static fn(array $c): bool => $c === ['request-status',203]));
assertTrue(count($request203) === 1, 'Polling muss im Relaismodus das tatsächliche Aktormodul M194 genau einmal abfragen');
$request202 = array_values(array_filter($pollCommands, static fn(array $c): bool => $c === ['request-status',202]));
assertTrue(count($request202) === 0, 'Polling darf im Relaismodus nicht fälschlich das reine Sendemodul M111 abfragen');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 84, 'Polling muss extern geänderte native Intensity auch ohne VM_UPDATE übernehmen');

// Group regression with two members: first visual press always ON, second OFF.
// Member 1 starts ON; member 2 starts OFF. The first group press may therefore
// send only to member 2, while the second press must send to both.
$GLOBALS['SIM']['variables'][301]['value'] = 60;
$light->MessageSink(time(), 301, 10603, [60, true, 72, time()]);

$GLOBALS['SIM']['instances'][201] = ['name'=>'M32','moduleID'=>'{LCN-MODULE}'];
$GLOBALS['SIM']['instances'][400] = [
    'name'=>'Ausgang 1 M32',
    'moduleID'=>'{2D871359-14D8-493F-9B01-26432E3A710F}',
    'connectionID'=>998,
    'properties'=>['Unit'=>0,'Channel'=>0]
];
$GLOBALS['SIM']['variables'][401] = ['VariableType'=>1,'VariableProfile'=>'~Intensity.100','VariableCustomProfile'=>'','VariableUpdated'=>time(),'value'=>0];
$GLOBALS['SIM']['objects'][401] = ['ObjectName'=>'Intensität','ObjectIdent'=>'Intensity','ParentID'=>400];
$GLOBALS['SIM']['children'][400][] = 401;

$light2 = new LCNLight(1003);
$GLOBALS['SIM']['instances'][1003]['name'] = 'EG Flur';
$GLOBALS['SIM']['instances'][1003]['moduleID'] = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
$light2->Create();
$light2->SetTestProperty('SendModule', 201);
$light2->SetTestProperty('OutputNumber', 1);
$light2->SetTestProperty('Table', 'A');
$light2->SetTestProperty('Key', 4);
$light2->SetTestProperty('Dimmable', false);
$light2->SetTestProperty('FeedbackVariable', 401);
$light2->ApplyChanges();
assertTrue($light->GetPowerState() === 1, 'Gruppentest: Licht 1 muss initial EIN sein');
assertTrue($light2->GetPowerState() === 0, 'Gruppentest: Licht 2 muss initial AUS sein');

$group = new LCNLightGroup(1100);
$GLOBALS['SIM']['instances'][1100]['name'] = 'Paniklicht';
$GLOBALS['SIM']['instances'][1100]['moduleID'] = '{496D7C2B-32AD-42B8-B1BF-51CD220F8665}';
$group->Create();
$group->SetTestProperty('Members', json_encode([['InstanceID'=>1000], ['InstanceID'=>1003]]));
$group->ApplyChanges();
$groupTile = $group->GetVisualizationTile();
assertTrue(str_contains($groupTile, 'EG Wohnen Kamin'), 'Gruppenkachel muss Mitglied 1 namentlich auflisten');
assertTrue(str_contains($groupTile, 'EG Flur'), 'Gruppenkachel muss Mitglied 2 namentlich auflisten');
assertTrue(str_contains($groupTile, "sendAction('ToggleGroup', true)"), 'Gruppenkachel muss einen einzelnen ToggleGroup-Powerbutton besitzen');

$beforeGroupOn = count($GLOBALS['SIM']['commands']);
$group->ToggleGroup();
$groupFeedback = json_decode($group->lastVisualization, true);
assertTrue((int) ($groupFeedback['feedbackSerial'] ?? 0) === 1, 'Erster Gruppendruck muss FeedbackSerial erhöhen');
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeGroupOn + 1, 'Erster Gruppendruck EIN darf nur das noch ausgeschaltete Licht schalten');
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',201,'TS','K---00010000'], 'Erster Gruppendruck muss das ausgeschaltete A4-Licht per Memory-Kurz einschalten');
assertTrue($light->GetPowerState() === 1 && $light2->GetPowerState() === 1, 'Nach erstem Gruppendruck müssen alle Mitglieder EIN sein');

$beforeGroupOff = count($GLOBALS['SIM']['commands']);
$group->ToggleGroup();
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeGroupOff + 2, 'Zweiter Gruppendruck AUS muss beide eingeschalteten Lichter schalten');
$lastTwo = array_slice($GLOBALS['SIM']['commands'], -2);
assertTrue($lastTwo[0] === ['send',200,'TS','K---00100000'], 'Gruppe AUS: Licht 1 muss normalen Memory-Kurzbefehl erhalten');
assertTrue($lastTwo[1] === ['send',201,'TS','K---00010000'], 'Gruppe AUS: Licht 2 muss normalen Memory-Kurzbefehl erhalten');
assertTrue($light->GetPowerState() === 0 && $light2->GetPowerState() === 0, 'Nach zweitem Gruppendruck müssen alle Mitglieder AUS sein');

$beforeGroupOnAgain = count($GLOBALS['SIM']['commands']);
$group->ToggleGroup();
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeGroupOnAgain + 2, 'Dritter Gruppendruck muss wieder alle Lichter EIN schalten');
assertTrue($light->GetPowerState() === 1 && $light2->GetPowerState() === 1, 'Dritter Gruppendruck muss wieder EIN ergeben');

$cmd = new LCNCommand(1200);
$GLOBALS['SIM']['instances'][1200]['name'] = 'Zentral AUS';
$GLOBALS['SIM']['instances'][1200]['moduleID'] = '{2A715971-485C-48A6-B081-1F56F64F54EE}';
$cmd->Create();
$cmd->SetTestProperty('SendModule', 200);
$cmd->SetTestProperty('Table', 'D');
$cmd->SetTestProperty('Key', 4);
$cmd->ApplyChanges();
$cmdTile = $cmd->GetVisualizationTile();
assertTrue(str_contains($cmdTile, 'EG Wohnen Kamin'), 'LCNCommand muss automatisch EG Wohnen Kamin in der Statusliste anzeigen');
assertTrue(str_contains($cmdTile, 'EG Flur'), 'LCNCommand muss automatisch EG Flur in der Statusliste anzeigen');
$beforeCmd = count($GLOBALS['SIM']['commands']);
$cmd->Trigger();
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeCmd + 1, 'LCNCommand muss pro Druck genau einen Tastentelegramm senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',200,'TS','---K00010000'], 'LCNCommand D4 falsch');
$cmdFeedback = json_decode($cmd->lastVisualization, true);
assertTrue((int) ($cmdFeedback['feedbackSerial'] ?? 0) === 1, 'LCNCommand muss nach erfolgreichem Befehl FeedbackSerial erhöhen');
assertTrue(count($cmdFeedback['members'] ?? []) >= 2, 'LCNCommand muss automatisch alle vorhandenen LCNLight-Instanzen an die Visualisierung liefern');
$cmd->Trigger();
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeCmd + 2, 'Zweiter LCNCommand-Druck muss denselben Befehl erneut senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',200,'TS','---K00010000'], 'Zweiter LCNCommand-Druck muss identisch bleiben');
$cmdFeedback2 = json_decode($cmd->lastVisualization, true);
assertTrue((int) ($cmdFeedback2['feedbackSerial'] ?? 0) === 2, 'Zweiter LCNCommand-Druck muss Feedback erneut auslösen');

echo "Module smoke tests OK\n";
