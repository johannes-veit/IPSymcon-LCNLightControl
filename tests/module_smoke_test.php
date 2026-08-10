<?php

declare(strict_types=1);

$GLOBALS['SIM'] = [
    'instances' => [],
    'variables' => [],
    'objects' => [],
    'children' => [],
    'commands' => [],
    'nextVar' => 5000,
];

class IPSModuleStrict
{
    public int $InstanceID;
    protected array $properties = [];
    protected array $attributes = [];
    protected array $idents = [];
    protected array $references = [];
    protected array $timers = [];
    public string $lastVisualization = '';

    public function __construct(int $id = 0) { $this->InstanceID = $id; $GLOBALS['SIM']['instances'][$id]['object'] = $this; }
    public function Create(): void {}
    public function ApplyChanges(): void {}
    public function Migrate(string $JSONData): string { return ''; }
    public function SetTestProperty(string $name, mixed $value): void { $this->properties[$name] = $value; }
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
    protected function RegisterTimer(string $n, int $i, string $s): void { $this->timers[$n] = $i; }
    protected function SetTimerInterval(string $n, int $i): void { $this->timers[$n] = $i; }
    protected function RegisterVariableBoolean(string $ident, string $name, string $profile, int $pos): void { $this->makeVar($ident, $name, 0, false, $profile); }
    protected function RegisterVariableInteger(string $ident, string $name, string $profile, int $pos): void { $this->makeVar($ident, $name, 1, 0, $profile); }
    protected function MaintainVariable(string $ident, string $name, int $type, string $profile, int $pos, bool $keep): bool {
        if ($keep) {
            $created = !isset($this->idents[$ident]);
            $this->makeVar($ident, $name, $type, $type === 0 ? false : 0, $profile);
            return $created;
        }
        if (isset($this->idents[$ident])) {
            $id = $this->idents[$ident];
            unset($GLOBALS['SIM']['variables'][$id], $GLOBALS['SIM']['objects'][$id], $this->idents[$ident]);
            $GLOBALS['SIM']['children'][$this->InstanceID] = array_values(array_filter($GLOBALS['SIM']['children'][$this->InstanceID] ?? [], static fn (int $child): bool => $child !== $id));
        }
        return false;
    }
    private function makeVar(string $ident, string $name, int $type, mixed $default, string $profile): void {
        if (isset($this->idents[$ident])) return;
        $id = ++$GLOBALS['SIM']['nextVar'];
        $this->idents[$ident] = $id;
        $GLOBALS['SIM']['variables'][$id] = ['VariableType'=>$type,'VariableProfile'=>$profile,'VariableCustomProfile'=>'','value'=>$default];
        $GLOBALS['SIM']['objects'][$id] = ['ObjectName'=>$name,'ObjectIdent'=>$ident,'ParentID'=>$this->InstanceID];
        $GLOBALS['SIM']['children'][$this->InstanceID][] = $id;
    }
    protected function EnableAction(string $ident): void {}
    protected function SetVisualizationType(int $type): bool { return true; }
    protected function RegisterReference(int $id): void { $this->references[$id] = $id; }
    protected function UnregisterReference(int $id): void { unset($this->references[$id]); }
    protected function GetReferenceList(): array { return array_values($this->references); }
    protected function RegisterMessage(int $id, int $msg): void {}
    protected function UnregisterMessage(int $id, int $msg): void {}
    protected function SetSummary(string $s): void {}
    protected function SetStatus(int $s): void {}
    protected function UpdateVisualizationValue(string $v): void { $this->lastVisualization = $v; }
    protected function SendDebug(string $a, string $b, int $c): void {}
    protected function GetValue(string $ident): mixed { return GetValue($this->idents[$ident]); }
    protected function SetValue(string $ident, mixed $value): void { SetValue($this->idents[$ident], $value); }
    public function GetIDForIdent(string $ident): int { return $this->idents[$ident] ?? 0; }
}

function IPS_InstanceExists(int $id): bool { return isset($GLOBALS['SIM']['instances'][$id]); }
function IPS_VariableExists(int $id): bool { return isset($GLOBALS['SIM']['variables'][$id]); }
function IPS_GetVariable(int $id): array { return $GLOBALS['SIM']['variables'][$id]; }
function IPS_GetObject(int $id): array { return $GLOBALS['SIM']['objects'][$id] ?? ['ObjectName'=>'','ObjectIdent'=>'']; }
function IPS_GetChildrenIDs(int $id): array { return $GLOBALS['SIM']['children'][$id] ?? []; }
function IPS_GetObjectIDByIdent(string $ident, int $parent): int|false {
    foreach (IPS_GetChildrenIDs($parent) as $id) if (($GLOBALS['SIM']['objects'][$id]['ObjectIdent'] ?? '') === $ident) return $id;
    if (isset($GLOBALS['SIM']['instances'][$parent]['object'])) return $GLOBALS['SIM']['instances'][$parent]['object']->GetIDForIdent($ident) ?: false;
    return false;
}
function GetValue(int $id): mixed { return $GLOBALS['SIM']['variables'][$id]['value']; }
function SetValue(int $id, mixed $v): void { $GLOBALS['SIM']['variables'][$id]['value'] = $v; }
function IPS_GetName(int $id): string { return $GLOBALS['SIM']['instances'][$id]['name'] ?? ('#'.$id); }
function IPS_GetInstance(int $id): array { return ['ModuleInfo'=>['ModuleID'=>$GLOBALS['SIM']['instances'][$id]['moduleID'] ?? '']]; }
function LCN_SendCommand(int $id, string $fn, string $data): bool { $GLOBALS['SIM']['commands'][] = ['send',$id,$fn,$data]; return true; }
function LCN_SetIntensity(int $id, int $level, int $ramp): bool { $GLOBALS['SIM']['commands'][] = ['forbidden-level',$id,$level,$ramp]; return true; }
function RequestAction(int $id, mixed $value): bool { $GLOBALS['SIM']['commands'][] = ['requestAction',$id,$value]; return true; }
function LCN_RequestStatus(int $id): bool { $GLOBALS['SIM']['commands'][] = ['status',$id]; return true; }

require_once dirname(__DIR__) . '/LCNLight/module.php';
require_once dirname(__DIR__) . '/LCNLightGroup/module.php';
require_once dirname(__DIR__) . '/LCNCommand/module.php';

function LCL_GetStatusVariableID(int $id): int { return $GLOBALS['SIM']['instances'][$id]['object']->GetStatusVariableID(); }
function LCL_GetPowerState(int $id): int { return $GLOBALS['SIM']['instances'][$id]['object']->GetPowerState(); }
function LCL_SetPower(int $id, bool $s): bool { return $GLOBALS['SIM']['instances'][$id]['object']->SetPower($s); }
function LCL_RequestHardwareStatus(int $id): bool { return $GLOBALS['SIM']['instances'][$id]['object']->RequestHardwareStatus(); }

function assertTrue(bool $v, string $m): void { if (!$v) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

// Fake native LCN instances/feedback.
$GLOBALS['SIM']['instances'][200] = ['name'=>'M31','moduleID'=>'{LCN-MODULE}'];
$GLOBALS['SIM']['instances'][300] = ['name'=>'Ausgang 1','moduleID'=>'{LCN-OUTPUT}'];
foreach ([[301,'INTENSITY',1,55],[302,'STATUS',0,true]] as [$id,$ident,$type,$value]) {
    $GLOBALS['SIM']['variables'][$id] = ['VariableType'=>$type,'VariableProfile'=>$type===1?'~Intensity.100':'~Switch','VariableCustomProfile'=>'','value'=>$value];
    $GLOBALS['SIM']['objects'][$id] = ['ObjectName'=>$ident==='INTENSITY'?'Intensität':'Status','ObjectIdent'=>$ident,'ParentID'=>300];
    $GLOBALS['SIM']['children'][300][] = $id;
}

$light = new LCNLight(1000);
$GLOBALS['SIM']['instances'][1000]['name'] = 'EG Wohnen Kamin';
$GLOBALS['SIM']['instances'][1000]['moduleID'] = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
$light->Create();
$light->SetTestProperty('SendModule', 200);
$light->SetTestProperty('OutputInstance', 300);
$light->SetTestProperty('Table', 'A');
$light->SetTestProperty('Key', 3);
$light->SetTestProperty('Dimmable', true);
$beforeApplyCommands = count($GLOBALS['SIM']['commands']);
$light->ApplyChanges();
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeApplyCommands, 'ApplyChanges darf keinen Hardwarebefehl senden');
assertTrue(GetValue($light->GetIDForIdent('Status')) === true, 'LCNLight Status muss aus echter Rückmeldung EIN sein');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 55, 'LCNLight Helligkeit muss 55 sein');
assertTrue($light->GetPowerState() === 1, 'GetPowerState EIN');
$beforeRapid = count($GLOBALS['SIM']['commands']);
$light->Toggle();
$light->Toggle();
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeRapid + 4, 'Zwei schnelle Toggle-Aufrufe müssen zwei TS-Befehle plus zwei einmalige Statusabfragen ergeben');
$recent = array_slice($GLOBALS['SIM']['commands'], -4);
assertTrue($recent[0] === ['send',200,'TS','K---00100000'] && $recent[2] === ['send',200,'TS','K---00100000'], 'A3 TS-Kurzbefehl falsch');
$light->SetLevel(33);
$recent = array_slice($GLOBALS['SIM']['commands'], -2);
assertTrue($recent[0] === ['requestAction',301,33], 'Dimmer muss native Intensity per RequestAction auf 33% setzen');
assertTrue($recent[1] === ['status',200], 'Dimmer muss danach genau eine Statussynchronisation anfordern');
assertTrue(!in_array('forbidden-level', array_column($GLOBALS['SIM']['commands'], 0), true), 'LCN_SetIntensity darf vom Lichtmodul nicht direkt benutzt werden');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 55, 'Slider darf eigenen Istwert nicht optimistisch setzen');
$GLOBALS['SIM']['variables'][301]['value'] = 33;
$light->MessageSink(time(), 301, 10603, []);
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 33, 'Feedback 33% muss übernommen werden');
$GLOBALS['SIM']['variables'][302]['value'] = false;
$light->MessageSink(time(), 302, 10603, []);
assertTrue($light->GetPowerState() === 1, 'Asynchrones Status AUS darf bei Intensity >0 keinen AUS-Blitzer erzeugen');
$GLOBALS['SIM']['variables'][301]['value'] = 0;
$light->MessageSink(time(), 301, 10603, []);
assertTrue($light->GetPowerState() === 0, 'Dimmbares Licht muss bei Intensity 0 AUS sein');
$GLOBALS['SIM']['variables'][302]['value'] = true;
$light->MessageSink(time(), 302, 10603, []);
assertTrue($light->GetPowerState() === 0, 'Status darf bei dimmbaren Leuchten Intensity 0 nicht überschreiben');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 0, 'Bei Intensity 0 muss Helligkeit 0 bleiben');
$GLOBALS['SIM']['variables'][301]['value'] = 33;
$light->MessageSink(time(), 301, 10603, []);
$GLOBALS['SIM']['instances'][1000]['name'] = 'EG Wohnen Kamin neu';
$light->MessageSink(time(), 1000, 10404, []);
assertTrue(str_contains($light->lastVisualization, 'Kamin neu'), 'Namensänderung muss Visualisierung aktualisieren');


// Ein Bibliotheksupdate darf neue Attribute aus einer 0.1.x-Persistenz ergänzen, ohne Hardwareaktion.
$oldLightPersist = json_encode(['attributes' => ['ActiveFeedbackVariable' => 301], 'configuration' => []]);
$migratedLight = $light->Migrate((string) $oldLightPersist);
assertTrue($migratedLight !== '', 'LCNLight Migrate muss 0.1.x-Persistenz ergänzen');
$migratedLightData = json_decode($migratedLight, true);
assertTrue(array_key_exists('ActiveIntensityVariable', $migratedLightData['attributes']), 'Migrate: ActiveIntensityVariable fehlt');
assertTrue(array_key_exists('FeedbackValid', $migratedLightData['attributes']), 'Migrate: FeedbackValid fehlt');

// Dimmbar AUS muss die zusätzliche Helligkeitsvariable wieder entfernen.
$light->SetTestProperty('Dimmable', false);
$light->ApplyChanges();
assertTrue($light->GetBrightnessVariableID() === 0, 'Nicht dimmbar darf keine Helligkeitsvariable behalten');
$light->SetTestProperty('Dimmable', true);
$light->ApplyChanges();
assertTrue($light->GetBrightnessVariableID() > 0, 'Dimmbar muss Helligkeitsvariable anlegen');

$group = new LCNLightGroup(1100);
$GLOBALS['SIM']['instances'][1100]['name'] = 'Paniklicht';
$GLOBALS['SIM']['instances'][1100]['moduleID'] = '{496D7C2B-32AD-42B8-B1BF-51CD220F8665}';
$group->Create();
$oldGroupPersist = json_encode(['attributes' => ['FeedbackVariables' => '[301]'], 'configuration' => []]);
$migratedGroup = $group->Migrate((string) $oldGroupPersist);
assertTrue($migratedGroup !== '', 'LCNLightGroup Migrate muss 0.1.x-Persistenz ergänzen');
$migratedGroupData = json_decode($migratedGroup, true);
assertTrue(array_key_exists('ObservedStatusVariables', $migratedGroupData['attributes']), 'Gruppen-Migrate: ObservedStatusVariables fehlt');
$group->SetTestProperty('Members', json_encode([['InstanceID'=>1000]]));
$group->ApplyChanges();
assertTrue((int) GetValue($group->GetIDForIdent('Status')) === 1, 'Gruppenstatus EIN erwartet');
$group->SetPower(false);
assertTrue(count($GLOBALS['SIM']['commands']) >= 3, 'Gruppe AUS muss LCN-Light auslösen');

$cmd = new LCNCommand(1200);
$GLOBALS['SIM']['instances'][1200]['name'] = 'Zentral AUS';
$GLOBALS['SIM']['instances'][1200]['moduleID'] = '{2A715971-485C-48A6-B081-1F56F64F54EE}';
$cmd->Create();
$cmd->SetTestProperty('SendModule', 200);
$cmd->SetTestProperty('Table', 'D');
$cmd->SetTestProperty('Key', 4);
$cmd->ApplyChanges();
$cmd->Trigger();
$last = end($GLOBALS['SIM']['commands']);
assertTrue($last === ['send',200,'TS','---K00010000'], 'LCNCommand D4 falsch');

echo "Module smoke tests OK\n";
