<?php
declare(strict_types=1);
require_once __DIR__ . '/SyncEngine.php';

/** Separate, opt-in adapter. Existing LCNLight code/HTML is untouched. */
class LCNSyncLight extends IPSModuleStrict
{
    private const MODULE_ID = '{2B4EE716-9D8F-40E2-A821-BB8809F9F9E8}';
    private const UNIT_ID = '{2D871359-14D8-493F-9B01-26432E3A710F}';
    private const LCN_ID = '{0E31FED6-E465-4621-95D4-AAF2683C41EC}';
    private const SHELLY_ID = '{86104D43-1A2F-EFA8-CB86-EBE8979F8D1A}';
    private const LIGHT_ID = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
    private const TICK_MS = 250;

    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyBoolean('Enabled', false);
        $this->RegisterPropertyInteger('LCNUnit', 0);
        $this->RegisterPropertyInteger('ExpectedSegment', 0);
        $this->RegisterPropertyInteger('ExpectedModule', 0);
        $this->RegisterPropertyInteger('ExpectedOutput', 0);
        $this->RegisterPropertyInteger('ShellyStatus', 0);
        $this->RegisterTimer('Check', 0, 'LCS_Check($_IPS["TARGET"]);');
        $this->RegisterAttributeString('Diagnostic', 'Noch nicht konfiguriert');
        $this->EnsureVariables();
    }

    private function EnsureVariables(): void
    {
        $this->SetVisualizationType(1); // use the existing LCNLight tile, no new HTML template
        $this->MaintainVariable('Status', 'Status', 0, '~Switch', 10, true);
        $this->EnableAction('Status');
        $this->MaintainVariable('SyncState', 'Interner Synchronzustand', 1, '', 100, true);
        IPS_SetIcon($this->InstanceID, 'Light');
        IPS_SetIcon($this->GetIDForIdent('Status'), 'Light');
        IPS_SetHidden($this->GetIDForIdent('SyncState'), true);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->SetTimerInterval('Check', 0);
        if (!IPS_SemaphoreEnter($this->Lock(), 5000)) {
            $this->SetStatus(201);
            return;
        }
        try {
            $this->EnsureVariables();
            foreach ($this->GetReferenceList() as $id) $this->UnregisterReference($id);
            $this->SetBuffer('Engine', json_encode(LCNSyncEngine::initial()));
            $this->SetBuffer('Intent', '');
            $this->SetBuffer('LastVisuPayload', '');
            $this->SetBuffer('EpochLCN', (string)time());
            $this->SetBuffer('EpochShelly', (string)time());
            $this->SetBuffer('ShellyOnline', '0');
            $this->SetBuffer('LCNOnline', '0');
            $this->SetBuffer('LastLCNQuery', '0');
            $this->SetBuffer('LastShellyQuery', '0');
            $this->SetValue('SyncState', -1);
            if (!$this->ReadPropertyBoolean('Enabled')) {
                $this->SetSummary('Deaktiviert');
                $this->SetStatus(104);
                $this->WriteAttributeString('Diagnostic', 'Deaktiviert; keine Schaltbefehle.');
                return;
            }
            $ids = $this->Resolve();
            foreach (array_unique($ids) as $id) if ($id > 0) $this->RegisterReference($id);
            $this->SetSummary('LCN + Shelly');
            $this->SetStatus(202); // no switches on ApplyChanges
            $this->WriteAttributeString('Diagnostic', 'Warte auf frische Rückmeldungen.');
            $this->SetTimerInterval('Check', self::TICK_MS);
        } catch (Throwable $e) {
            $this->SetStatus(201);
            $this->WriteAttributeString('Diagnostic', $e->getMessage());
        } finally {
            IPS_SemaphoreLeave($this->Lock());
            $this->PublishVisualizationState();
        }
    }

    private function Lock(): string { return 'LCNSyncLight.' . $this->InstanceID; }

    private function ModuleID(int $id): string
    {
        if ($id <= 0 || !IPS_InstanceExists($id)) throw new RuntimeException('Instanz fehlt: #' . $id);
        return strtoupper((string)IPS_GetInstance($id)['ModuleInfo']['ModuleID']);
    }

    private function Variable(int $parent, string $ident, int $type): int
    {
        $id = IPS_GetObjectIDByIdent($ident, $parent);
        if (!IPS_VariableExists($id) || IPS_GetParent($id) !== $parent || IPS_GetVariable($id)['VariableType'] !== $type) {
            throw new RuntimeException('Ungültige Variable ' . $ident . ' unter #' . $parent);
        }
        return $id;
    }

    /** Structural and identity verification before every command. */
    private function Resolve(bool $checkConflicts = true): array
    {
        $unit = $this->ReadPropertyInteger('LCNUnit');
        $s = $this->ReadPropertyInteger('ShellyStatus');
        if ($this->ModuleID($unit) !== self::UNIT_ID) throw new RuntimeException('Kein nativer LCN-Ausgang.');
        $channel = $this->ReadPropertyInteger('ExpectedOutput');
        if ($channel < 1 || $channel > 4 || (int)IPS_GetProperty($unit,'Unit') !== 0 ||
            (int)IPS_GetProperty($unit,'Channel') !== $channel) throw new RuntimeException('LCN-Kanal/Unit stimmt nicht.');
        $lcn = (int)IPS_GetInstance($unit)['ConnectionID'];
        if ($this->ModuleID($lcn) !== self::LCN_ID ||
            (int)IPS_GetProperty($lcn,'Segment') !== $this->ReadPropertyInteger('ExpectedSegment') ||
            (int)IPS_GetProperty($lcn,'Target') !== $this->ReadPropertyInteger('ExpectedModule')) {
            throw new RuntimeException('LCN-Adresse stimmt nicht.');
        }
        $ls = $this->Variable($unit,'Status',0);
        $li = $this->Variable($unit,'Intensity',1);
        if ($s <= 0 || !IPS_VariableExists($s)) throw new RuntimeException('Shelly-Schaltvariable fehlt.');
        $shelly = IPS_GetParent($s);
        if ($this->ModuleID($shelly) !== self::SHELLY_ID ||
            $s !== $this->Variable($shelly,'switch_0_output',0) || $s === $ls) {
            throw new RuntimeException('Nur Status des ausgewählten Shelly Gen2+ Schaltausgangs 0 erlaubt.');
        }
        $sv = IPS_GetVariable($s);
        if ((int)$sv['VariableAction'] !== $shelly || (int)$sv['VariableCustomAction'] !== 0) {
            throw new RuntimeException('Shelly-Status hat keine unveränderte native Schaltaktion.');
        }
        $reachable = $this->Variable($shelly,'Reachable',0);
        if ($checkConflicts) {
        foreach (IPS_GetInstanceListByModuleID(self::MODULE_ID) as $other) {
            if ($other === $this->InstanceID || !IPS_GetProperty($other,'Enabled')) continue;
            if ((int)IPS_GetProperty($other,'LCNUnit') === $unit || (int)IPS_GetProperty($other,'ShellyStatus') === $s) {
                throw new RuntimeException('Endpunkt bereits durch Synchronlicht #' . $other . ' belegt.');
            }
        }
        foreach (IPS_GetInstanceListByModuleID(self::LIGHT_ID) as $other) {
            if ((int)IPS_GetProperty($other,'FeedbackVariable') === $li ||
                (int)IPS_GetProperty($other,'OutputInstance') === $unit) {
                throw new RuntimeException('LCN-Ausgang bereits als Einzellicht #' . $other . ' eingebunden.');
            }
        }
        }
        return ['unit'=>$unit,'lcn'=>$lcn,'ls'=>$ls,'li'=>$li,'shelly'=>$shelly,'ss'=>$s,'reach'=>$reachable];
    }

    private function ActiveChain(int $id): bool
    {
        $seen = [];
        while ($id > 0) {
            if (isset($seen[$id]) || !IPS_InstanceExists($id)) return false;
            $seen[$id] = true;
            $instance = IPS_GetInstance($id);
            if ((int)$instance['InstanceStatus'] !== 102) return false;
            $id = (int)$instance['ConnectionID'];
        }
        return true;
    }

    private function Fresh(int $id, int $epoch, int $maxAge, int $now): bool
    {
        $updated = (int)IPS_GetVariable($id)['VariableUpdated'];
        return $updated > $epoch && $updated <= $now && $now-$updated <= $maxAge;
    }

    private function ReadLCN(array $ids, int $now): ?bool
    {
        if (!$this->ActiveChain($ids['unit'])) return null;
        $epoch = (int)$this->GetBuffer('EpochLCN');
        if (!$this->Fresh($ids['ls'],$epoch,18,$now) || !$this->Fresh($ids['li'],$epoch,18,$now)) return null;
        $state = GetValueBoolean($ids['ls']);
        if ($state !== (GetValueInteger($ids['li']) > 0)) return null;
        return $state;
    }

    private function ReadShelly(array $ids, int $now): ?bool
    {
        if (!$this->ActiveChain($ids['shelly']) || !GetValueBoolean($ids['reach'])) return null;
        $epoch = (int)$this->GetBuffer('EpochShelly');
        if (!$this->Fresh($ids['ss'],$epoch,50,$now)) return null;
        return GetValueBoolean($ids['ss']);
    }

    private function Queue(bool $target, string $source): bool
    {
        if (!$this->ReadPropertyBoolean('Enabled') || IPS_GetKernelRunlevel() !== 10103 ||
            !IPS_SemaphoreEnter($this->Lock(), 1500)) return false;
        try {
            $this->Resolve(); // no commands here
            $this->SetBuffer('Intent', json_encode(['target'=>$target,'source'=>$source]));
            return true;
        } catch (Throwable $e) {
            $this->SendDebug('Bedienung',$e->getMessage(),0);
            return false;
        } finally { IPS_SemaphoreLeave($this->Lock()); }
    }

    public function SetPower(bool $State): bool { return $this->Queue($State,'explicit'); }
    public function CentralOff(): bool { return $this->Queue(false,'central'); }
    public function GetPowerState(): int { return (int)$this->GetValue('SyncState'); }
    public function GetStatusVariableID(): int { return $this->GetIDForIdent('SyncState'); }
    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident !== 'Status' || !is_bool($Value)) throw new InvalidArgumentException('Ungültige Aktion.');
        if (!$this->SetPower($Value)) throw new RuntimeException('Synchronlicht nicht bereit.');
    }

    /** Reuse exactly the user's existing non-dimmable LCNLight tile.
     * The native boolean remains available for timers and scripts.
     * No additional HTML file, dimming action or device command is introduced.
     */
    public function GetVisualizationTile(): string
    {
        $html = @file_get_contents(__DIR__ . '/../LCNLight/module.html');
        if ($html === false) return '<div>LCN Licht: module.html konnte nicht geladen werden.</div>';
        $initial = json_encode($this->BuildVisualizationState(),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG |
            JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        return str_replace('%%INITIAL_DATA%%', $initial === false ? '{}' : $initial, $html);
    }

    private function BuildVisualizationState(): array
    {
        return [
            'status' => (bool)$this->GetValue('Status'),
            'dimmable' => false,
            'dimmerVisible' => false,
            'brightness' => 0,
            'feedbackValid' => $this->GetPowerState() >= 0,
            'canControl' => $this->ReadPropertyBoolean('Enabled') &&
                in_array((int)IPS_GetInstance($this->InstanceID)['InstanceStatus'], [102,202,203], true),
            'lightType' => 0
        ];
    }

    /** Push only changes, not four identical updates per second. */
    private function PublishVisualizationState(): void
    {
        try {
            $payload = json_encode($this->BuildVisualizationState(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payload === false || $payload === $this->GetBuffer('LastVisuPayload')) return;
            $this->UpdateVisualizationValue($payload);
            $this->SetBuffer('LastVisuPayload',$payload);
        } catch (Throwable $e) { $this->SendDebug('Visualisierung',$e->getMessage(),0); }
    }

    private function RefreshInputs(array $ids, int $now): void
    {
        $lOnline = $this->ActiveChain($ids['unit']);
        $sOnline = $this->ActiveChain($ids['shelly']) && GetValueBoolean($ids['reach']);
        $reachChanged = (int)IPS_GetVariable($ids['reach'])['VariableChanged'];
        foreach (['LCN'=>$lOnline,'Shelly'=>$sOnline] as $side=>$online) {
            $was = $this->GetBuffer($side.'Online') === '1';
            if ($was !== $online || ($side==='Shelly' && $online && $reachChanged > (int)$this->GetBuffer('EpochShelly'))) {
                // Ignore retained or zeroed values after disconnect/reconnect.
                $this->SetBuffer('Epoch'.$side,(string)$now);
                $this->SetBuffer('Last'.$side.'Query','0');
                $this->SetBuffer($side.'Online',$online ? '1' : '0');
            }
        }
        if ($lOnline && $now > (int)$this->GetBuffer('EpochLCN') &&
            $this->ReadLCN($ids,$now) === null && $now-(int)$this->GetBuffer('LastLCNQuery') >= 8) {
            $this->SetBuffer('LastLCNQuery',(string)$now);
            try { LCN_RequestStatus($ids['lcn']); } catch (Throwable $e) { $this->SendDebug('LCN-Abfrage',$e->getMessage(),0); }
        }
        if ($sOnline && $now > (int)$this->GetBuffer('EpochShelly') &&
            $now-(int)$this->GetBuffer('LastShellyQuery') >= 30) {
            $this->SetBuffer('LastShellyQuery',(string)$now);
            // Module API confirmed in the installed Shelly Gen2+ backup.
            try { SHY_requestComponentsStatus($ids['shelly']); } catch (Throwable $e) { $this->SendDebug('Shelly-Abfrage',$e->getMessage(),0); }
        }
    }

    public function Check(): void
    {
        if (!$this->ReadPropertyBoolean('Enabled') || IPS_GetKernelRunlevel() !== 10103 ||
            !IPS_SemaphoreEnter($this->Lock(), 0)) return;
        try {
            $ids = $this->Resolve(false);
            $now = time();
            $this->RefreshInputs($ids,$now);
            $l = $this->ReadLCN($ids,$now);
            $s = $this->ReadShelly($ids,$now);
            $state = json_decode($this->GetBuffer('Engine'),true);
            if (!is_array($state)) $state = LCNSyncEngine::initial();
            $intent = json_decode($this->GetBuffer('Intent'),true);
            $this->SetBuffer('Intent','');
            $result = LCNSyncEngine::step($state,$l,$s,microtime(true),is_array($intent)?$intent:null);
            // Persist intents BEFORE invoking device functions, never optimistically
            // overwrite either device's status or the visualised power state.
            $this->SetBuffer('Engine',json_encode($result['state']));
            foreach ($result['actions'] as [$side,$target]) {
                try {
                    // Revalidate conflicts and identity before every device command.
                    $ids = $this->Resolve();
                    $fresh = $side==='lcn' ? $this->ReadLCN($ids,time()) : $this->ReadShelly($ids,time());
                    if ($fresh === null || $fresh === $target) continue;
                    if ($side === 'lcn') {
                        // Explicit memory ON / 0% OFF instead of blind toggle.
                        // No PCK programming nor alteration of other outputs.
                        $ok = $target ? LCN_SwitchMemory($ids['unit'],0) : LCN_SetIntensity($ids['unit'],0,0);
                    } else {
                        $ok = RequestAction($ids['ss'],$target);
                    }
                    $this->SendDebug('Synchronisierung',sprintf('%s => %s (%s)', $side, $target?'EIN':'AUS',$ok?'gesendet':'fehlgeschlagen'),0);
                } catch (Throwable $e) { $this->SendDebug('Synchronisierung',$e->getMessage(),0); }
            }
            $sync = ($l !== null && $s !== null && $l === $s) ? ($l?1:0) : -1;
            // One ordinary light indicator follows the real main LCN output.
            // Unknown status preserves last value; instance diagnosis shows fault.
            if ($l !== null && $this->GetValue('Status') !== $l) $this->SetValue('Status',$l);
            if ($this->GetValue('SyncState') !== $sync) $this->SetValue('SyncState',$sync);
            $status = $l===null || $s===null ? 202 : ($sync<0 ? 203 : 102);
            if (IPS_GetInstance($this->InstanceID)['InstanceStatus'] !== $status) $this->SetStatus($status);
            $msg = $result['state']['fault'] ?: ($status === 102?'Synchronisiert':($status===202?'Rückmeldung fehlt / Gerät offline':'Bestätigung ausstehend'));
            if ($this->ReadAttributeString('Diagnostic') !== $msg) $this->WriteAttributeString('Diagnostic',$msg);
        } catch (Throwable $e) {
            $this->SetStatus(201);
            if ($this->GetValue('SyncState') !== -1) $this->SetValue('SyncState',-1);
            $this->WriteAttributeString('Diagnostic',$e->getMessage());
        } finally {
            IPS_SemaphoreLeave($this->Lock());
            $this->PublishVisualizationState();
        }
    }

    public function Diagnosis(): string
    {
        $out = ['instanz'=>$this->InstanceID,'aktiviert'=>$this->ReadPropertyBoolean('Enabled'),
            'zustand'=>$this->ReadAttributeString('Diagnostic'),'intern'=>$this->GetPowerState()];
        try {
            $out['zuordnung'] = $this->Resolve();
            $out['lcn'] = $this->ReadLCN($out['zuordnung'],time());
            $out['shelly'] = $this->ReadShelly($out['zuordnung'],time());
        } catch (Throwable $e) { $out['fehler']=$e->getMessage(); }
        return json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
}
