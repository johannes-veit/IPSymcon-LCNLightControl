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
    protected function MaintainVariable(string $ident, string $name, int $type, string $profile, int $pos, bool $keep): bool {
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
    private function makeVar(string $ident, string $name, int $type, mixed $default, string $profile): void {
        if (isset($this->idents[$ident])) return;
        $id = ++$GLOBALS['SIM']['nextVar'];
        $this->idents[$ident] = $id;
        $GLOBALS['SIM']['variables'][$id] = ['VariableType'=>$type,'VariableProfile'=>$profile,'VariableCustomProfile'=>'','value'=>$default];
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
function IPS_GetInstance(int $id): array { return ['ModuleInfo'=>['ModuleID'=>$GLOBALS['SIM']['instances'][$id]['moduleID'] ?? ''],'ConnectionID'=>$GLOBALS['SIM']['instances'][$id]['connectionID'] ?? 0]; }
function IPS_GetProperty(int $id, string $name): mixed { return $GLOBALS['SIM']['instances'][$id]['properties'][$name] ?? null; }
function IPS_GetInstanceListByModuleID(string $moduleID): array {
    $result = [];
    foreach ($GLOBALS['SIM']['instances'] as $id => $instance) {
        if (strtoupper((string) ($instance['moduleID'] ?? '')) === strtoupper($moduleID)) {
            $result[] = (int) $id;
        }
    }
    return $result;
}

function IPS_SetIcon(int $id, string $icon): bool { $GLOBALS['SIM']['icons'][$id] = $icon; return true; }
function IPS_SetHidden(int $id, bool $hidden): bool { $GLOBALS['SIM']['hidden'][$id] = $hidden; return true; }
function LCN_SendCommand(int $id, string $fn, string $data): bool { $GLOBALS['SIM']['commands'][] = ['send',$id,$fn,$data]; return true; }
function LCN_SetIntensity(int $id, int $level, int $ramp): bool { $GLOBALS['SIM']['commands'][] = ['forbidden-level',$id,$level,$ramp]; return true; }
function RequestAction(int $id, mixed $value): bool { $GLOBALS['SIM']['commands'][] = ['forbidden-requestAction',$id,$value]; return true; }
function LCN_RequestStatus(int $id): bool { $GLOBALS['SIM']['commands'][] = ['request-status',$id]; return true; }

require_once dirname(__DIR__) . '/LCNLight/module.php';
require_once dirname(__DIR__) . '/LCNLightGroup/module.php';
require_once dirname(__DIR__) . '/LCNCommand/module.php';

function LCL_GetStatusVariableID(int $id): int { return $GLOBALS['SIM']['instances'][$id]['object']->GetStatusVariableID(); }
function LCL_GetPowerState(int $id): int { return $GLOBALS['SIM']['instances'][$id]['object']->GetPowerState(); }
function LCL_SetPower(int $id, bool $s): bool { return $GLOBALS['SIM']['instances'][$id]['object']->SetPower($s); }
function LCL_RequestHardwareStatus(int $id): bool { return $GLOBALS['SIM']['instances'][$id]['object']->RequestHardwareStatus(); }

function assertTrue(bool $v, string $m): void { if (!$v) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

// Native LCN module M31 with native LCN Unit output 1 (Unit=0, Channel=0).
$GLOBALS['SIM']['instances'][200] = ['name'=>'M31','moduleID'=>'{LCN-MODULE}'];
$GLOBALS['SIM']['instances'][300] = [
    'name'=>'Ausgang 1',
    'moduleID'=>'{2D871359-14D8-493F-9B01-26432E3A710F}',
    'connectionID'=>200,
    'properties'=>['Unit'=>0,'Channel'=>0]
];
$GLOBALS['SIM']['variables'][301] = ['VariableType'=>1,'VariableProfile'=>'~Intensity.100','VariableCustomProfile'=>'','value'=>55];
$GLOBALS['SIM']['objects'][301] = ['ObjectName'=>'Intensität','ObjectIdent'=>'Intensity','ParentID'=>300];
$GLOBALS['SIM']['children'][300][] = 301;

$light = new LCNLight(1000);
$GLOBALS['SIM']['instances'][1000]['name'] = 'EG Wohnen Kamin';
$GLOBALS['SIM']['instances'][1000]['moduleID'] = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
$light->Create();
$light->SetTestProperty('SendModule', 200);
$light->SetTestProperty('OutputNumber', 1);
$light->SetTestProperty('Table', 'A');
$light->SetTestProperty('Key', 3);
$light->SetTestProperty('Dimmable', true);
$light->ApplyChanges();

assertTrue(($GLOBALS['SIM']['instances'][1000]['visualizationType'] ?? -1) === 0, 'LCNLight muss native Symcon-Visualisierung verwenden');
assertTrue(GetValue($light->GetIDForIdent('Status')) === true, 'Intensity=55 muss ohne separate STATUS-Variable EIN ergeben');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 55, 'Helligkeit muss 55% sein');
assertTrue($light->GetPowerState() === 1, 'GetPowerState EIN');
assertTrue($light->GetResolvedOutputInstanceID() === 300, 'Nativer LCN-Ausgang 1 muss korrekt aufgelöst werden');
assertTrue(!in_array(300, $GLOBALS['SIM']['children'][200] ?? [], true), 'Regression: LCN Unit darf für die Erkennung nicht Objektbaum-Kind des LCN-Moduls sein müssen');
assertTrue(count($GLOBALS['SIM']['commands']) === 0, 'ApplyChanges darf keinen automatischen Busbefehl senden');

$brightnessID = $light->GetBrightnessVariableID();
assertTrue(($GLOBALS['SIM']['hidden'][$brightnessID] ?? false) === true, 'Dimmer muss standardmäßig verborgen sein');
$light->RequestAction('DimmerVisible', true);
assertTrue(($GLOBALS['SIM']['hidden'][$brightnessID] ?? true) === false, 'Dimmer-Schalter muss Helligkeit einblenden');

$beforeToggle = count($GLOBALS['SIM']['commands']);
$light->Toggle();
$light->Toggle();
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeToggle + 2, 'Zwei schnelle Toggles müssen exakt zwei TS-Kommandos senden');
assertTrue($GLOBALS['SIM']['commands'][$beforeToggle] === ['send',200,'TS','K---00100000'], 'A3 Kurzkommando falsch');
assertTrue($GLOBALS['SIM']['commands'][$beforeToggle + 1] === ['send',200,'TS','K---00100000'], 'Zweites A3 Kurzkommando darf nicht verschluckt werden');

$beforeDim = count($GLOBALS['SIM']['commands']);
$light->SetLevel(33);
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeDim + 1, 'Dimmen darf nur ein PCK-Kommando senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',200,'A1','DI033000'], '33% muss als A1DI033000 gesendet werden');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 55, 'Dimmbefehl darf Istwert nicht optimistisch auf 33% setzen');

$forbidden = array_column($GLOBALS['SIM']['commands'], 0);
assertTrue(!in_array('forbidden-level', $forbidden, true), 'LCN_SetIntensity darf nicht aufgerufen werden');
assertTrue(!in_array('forbidden-requestAction', $forbidden, true), 'Native Variable RequestAction darf nicht aufgerufen werden');
assertTrue(!in_array('request-status', $forbidden, true), 'LCN_RequestStatus darf nicht automatisch aufgerufen werden');
$beforeRequest = count($GLOBALS['SIM']['commands']);
$light->RequestOutputStatus();
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeRequest + 1, 'Manuelle Statusabfrage muss genau einen LCN_RequestStatus senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['request-status',200], 'Manuelle Statusabfrage muss das gewählte LCN-Modul abfragen');

// Exakte Rückmelde-Regression: native LCN-Ausgänge besitzen typischerweise nur
// die Intensity-Variable. Sie muss sowohl Status als auch Helligkeit treiben.
$GLOBALS['SIM']['variables'][301]['value'] = 33;
$light->MessageSink(time(), 301, 10603, []);
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 33, 'Feedback 33% muss übernommen werden');
assertTrue($light->GetPowerState() === 1, 'Intensity=33 muss EIN ergeben');

$GLOBALS['SIM']['variables'][301]['value'] = 0;
$light->MessageSink(time(), 301, 10603, []);
assertTrue($light->GetPowerState() === 0, 'Intensity=0 muss AUS ergeben');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 0, 'Intensity=0 muss Helligkeit auf 0 setzen');

// Physische GT8-/LCN-Bedienung muss über dieselbe native Intensity sofort wieder
// in die Modulvariablen übernommen werden.
$GLOBALS['SIM']['variables'][301]['value'] = 72;
$light->MessageSink(time(), 301, 10603, []);
assertTrue($light->GetPowerState() === 1, 'Externe LCN-Rückmeldung 72% muss Status EIN setzen');
assertTrue(GetValue($light->GetIDForIdent('Brightness')) === 72, 'Externe LCN-Rückmeldung 72% muss Helligkeit aktualisieren');

// Migration must preserve 0.2.x instances and derive output number from Channel.
$persist = json_encode([
    'attributes' => ['ActiveFeedbackVariable'=>301],
    'configuration' => ['OutputInstance'=>300,'SendModule'=>200,'Table'=>'A','Key'=>3,'Dimmable'=>true]
]);
$migrated = $light->Migrate((string) $persist);
assertTrue($migrated !== '', 'Migrate muss alte 0.2.x Persistenz ergänzen');
$m = json_decode($migrated, true);
assertTrue(($m['configuration']['OutputNumber'] ?? null) === 1, 'Migrate muss Channel 0 -> Ausgang 1 ableiten');
assertTrue(array_key_exists('ActiveIntensityVariable', $m['attributes']), 'Migrate muss fehlende Attribute ergänzen');

// Dimmable false: no wasted Dimmer/Brightness variables.
$light->SetTestProperty('Dimmable', false);
$light->ApplyChanges();
assertTrue($light->GetBrightnessVariableID() === 0, 'Nicht dimmbar darf keine Helligkeitsvariable behalten');
assertTrue($light->GetIDForIdent('DimmerVisible') === 0, 'Nicht dimmbar darf keinen Dimmen-Schalter behalten');
$light->SetTestProperty('Dimmable', true);
$light->ApplyChanges();
assertTrue($light->GetBrightnessVariableID() > 0, 'Dimmbar muss Helligkeitsvariable anlegen');
assertTrue($light->GetIDForIdent('DimmerVisible') > 0, 'Dimmbar muss Dimmen-Schalter anlegen');

// Group behavior: no 100% command, only memory-key toggles when needed.
$GLOBALS['SIM']['variables'][301]['value'] = 60;
$light->MessageSink(time(), 301, 10603, []);
$group = new LCNLightGroup(1100);
$GLOBALS['SIM']['instances'][1100]['name'] = 'Paniklicht';
$GLOBALS['SIM']['instances'][1100]['moduleID'] = '{496D7C2B-32AD-42B8-B1BF-51CD220F8665}';
$group->Create();
$group->SetTestProperty('Members', json_encode([['InstanceID'=>1000]]));
$group->ApplyChanges();
$beforeGroup = count($GLOBALS['SIM']['commands']);
$group->SetPower(false);
assertTrue(count($GLOBALS['SIM']['commands']) === $beforeGroup + 1, 'Gruppe AUS muss genau einen nötigen Kurzbefehl senden');
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',200,'TS','K---00100000'], 'Gruppe darf nur den LCN-Memory-Kurzbefehl senden');

$cmd = new LCNCommand(1200);
$GLOBALS['SIM']['instances'][1200]['name'] = 'Zentral AUS';
$GLOBALS['SIM']['instances'][1200]['moduleID'] = '{2A715971-485C-48A6-B081-1F56F64F54EE}';
$cmd->Create();
$cmd->SetTestProperty('SendModule', 200);
$cmd->SetTestProperty('Table', 'D');
$cmd->SetTestProperty('Key', 4);
$cmd->ApplyChanges();
$cmd->Trigger();
assertTrue(end($GLOBALS['SIM']['commands']) === ['send',200,'TS','---K00010000'], 'LCNCommand D4 falsch');

echo "Module smoke tests OK\n";
