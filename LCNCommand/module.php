<?php

declare(strict_types=1);

class LCNCommand extends IPSModuleStrict
{
    private const STATUS_ACTIVE = 102;
    private const STATUS_INACTIVE = 104;
    private const MSG_VARIABLE_UPDATE = 10603;
    private const MSG_INSTANCE_STATUS = 10505;
    private const MSG_OBJECT_NAME_CHANGED = 10404;
    private const GARAGE_AMPEL_MODULE_ID = '{AF82C291-662E-46F8-99AE-3CD478B1EB5D}';
    private const GARAGE_RGB_MODULE_ID = '{25C467B7-0A4F-4EBC-BC8B-4A903F50AE49}';
    private const GARAGE_GATE_MODULE_ID = '{8193BC5B-9A6A-48A3-A70C-B69A73472328}';
    private const SYNC_MODULE_ID = '{2B4EE716-9D8F-40E2-A821-BB8809F9F9E8}';
    private const LIGHT_MODULE_ID = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyInteger('SendModule', 0);
        $this->RegisterPropertyInteger('GarageAmpelInstance', 0);
        $this->RegisterPropertyString('Table', 'A');
        $this->RegisterPropertyInteger('Key', 1);

        // Legacy-Eigenschaft aus 0.5.12. Sie bleibt zur Update-Kompatibilität
        // erhalten, wird aber nicht mehr benötigt: LCN Befehl zeigt automatisch
        // alle vorhandenen LCNLight-Instanzen an.
        $this->RegisterPropertyString('Members', '[]');
        $this->RegisterPropertyString('SyncOffMembers', '[]');

        $this->RegisterAttributeString('ObservedStatusVariables', '[]');
        $this->RegisterAttributeString('ObservedMemberInstances', '[]');
        $this->RegisterAttributeString('ObservedGarageConnections', '[]');
        $this->RegisterAttributeString('ObservedGarageRefresh', '[]');
        $this->RegisterAttributeString('GarageOffFeedback', '');
        $this->RegisterTimer('GarageRefresh',0,'LCLC_RefreshGarageStatus($_IPS["TARGET"]);');
        $this->RegisterAttributeInteger('FeedbackSerial', 0);

        $this->SetVisualizationType(1);
    }

    public function Migrate(string $JSONData): string
    {
        parent::Migrate($JSONData);

        $data = json_decode($JSONData);
        if (!is_object($data)) {
            return '';
        }
        if (!isset($data->configuration) || !is_object($data->configuration)) {
            $data->configuration = new stdClass();
        }
        if (!isset($data->attributes) || !is_object($data->attributes)) {
            $data->attributes = new stdClass();
        }

        $changed = false;
        if (!property_exists($data->configuration, 'Members')) {
            $data->configuration->Members = '[]';
            $changed = true;
        }

        if (!property_exists($data->configuration, 'SyncOffMembers')) {
            $data->configuration->SyncOffMembers = '[]';
            $changed = true;
        }

        $defaults = [
            'ObservedStatusVariables' => '[]',
            'ObservedMemberInstances' => '[]',
            'ObservedGarageConnections' => '[]',
            'ObservedGarageRefresh' => '[]',
            'GarageOffFeedback' => '',
            'FeedbackSerial' => 0
        ];
        foreach ($defaults as $name => $default) {
            if (!property_exists($data->attributes, $name)) {
                $data->attributes->{$name} = $default;
                $changed = true;
            }
        }

        if (!$changed) {
            return '';
        }

        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded === false ? '' : $encoded;
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->SetVisualizationType(1);
        $this->SetTimerInterval('GarageRefresh',0);
        $this->WriteAttributeString('GarageOffFeedback','');
        $this->DetachMessages();
        $this->ResetReferences();

        $sendModule = $this->ReadPropertyInteger('SendModule');
        if ($sendModule > 0 && IPS_InstanceExists($sendModule)) {
            $this->RegisterReference($sendModule);
        }

        $members = $this->GetValidMemberIDs();
        $observedStatus = [];
        $observedMembers = [];

        foreach ($members as $memberID) {
            $this->RegisterReference($memberID);
            $observedMembers[] = $memberID;
            $this->RegisterMessage($memberID, self::MSG_OBJECT_NAME_CHANGED);

            try {
                $statusID = $this->IsSyncLight($memberID) ? LCS_GetStatusVariableID($memberID) : LCL_GetStatusVariableID($memberID);
            } catch (Throwable $e) {
                $this->SendDebug('ApplyChanges', sprintf('Status von Licht #%d nicht lesbar: %s', $memberID, $e->getMessage()), 0);
                continue;
            }

            if ($statusID > 0 && IPS_VariableExists($statusID)) {
                $observedStatus[] = $statusID;
                $this->RegisterReference($statusID);
                $this->RegisterMessage($statusID, self::MSG_VARIABLE_UPDATE);
            }
        }

        $garageConnections = [];
        $garageRefresh=[];
        $garage = $this->GetGarageAmpel();
        if ($garage > 0) {
            $this->RegisterReference($garage);
            $garageRefresh=$this->GetGarageStatusIDs($garage);
            $garageStatus=$garageRefresh;
            $rgb=$this->GetGarageRGB();
            if ($rgb>0) {
                try {
                    $diagnose=IPS_GetObjectIDByIdent('Diagnose',$rgb);
                    if (IPS_VariableExists($diagnose)) $garageStatus[]=$diagnose;
                } catch (Throwable $e) {}
            }
            foreach (array_unique($garageStatus) as $statusID) {
                if (!in_array($statusID, $observedStatus, true)) {
                    $observedStatus[] = $statusID;
                    $this->RegisterReference($statusID);
                    $this->RegisterMessage($statusID, self::MSG_VARIABLE_UPDATE);
                }
            }
            foreach ($this->GetGarageConnectionIDs($garage) as $connectionID) {
                try {
                    $this->RegisterMessage($connectionID,self::MSG_INSTANCE_STATUS);
                    $garageConnections[]=$connectionID;
                } catch (Throwable $e) { $this->SendDebug('RGB Garage',$e->getMessage(),0); }
            }
        }
        $this->WriteAttributeString('ObservedGarageConnections',$this->EncodeIDs($garageConnections));
        $this->WriteAttributeString('ObservedGarageRefresh',$this->EncodeIDs($garageRefresh));

        $this->RegisterMessage($this->InstanceID, self::MSG_OBJECT_NAME_CHANGED);
        $this->WriteAttributeString('ObservedStatusVariables', $this->EncodeIDs($observedStatus));
        $this->WriteAttributeString('ObservedMemberInstances', $this->EncodeIDs($observedMembers));

        $table = $this->NormalizeTable($this->ReadPropertyString('Table'));
        $key = $this->ReadPropertyInteger('Key');
        $summary = $table . $key . ' · KURZ';
        if ($members !== []) {
            $summary .= ' · ' . count($members) . ' Licht' . (count($members) === 1 ? '' : 'er');
        }
        $this->SetSummary($summary);
        $this->SetStatus($sendModule > 0 && IPS_InstanceExists($sendModule) ? self::STATUS_ACTIVE : self::STATUS_INACTIVE);
        $this->RefreshVisualization();
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message === self::MSG_OBJECT_NAME_CHANGED) {
            $observedMembers = $this->DecodeIDs($this->ReadAttributeString('ObservedMemberInstances'));
            if ($SenderID === $this->InstanceID || in_array($SenderID, $observedMembers, true)) {
                $this->RefreshVisualization();
            }
            return;
        }

        if ($Message === self::MSG_INSTANCE_STATUS) {
            if (in_array($SenderID,$this->DecodeIDs($this->ReadAttributeString('ObservedGarageConnections')),true)) {
                $garage=$this->GetGarageAmpel();$rgb=$this->GetGarageRGB();
                try { if ($garage>0&&$rgb>0) JVWL_InvalidateCentralStatus($rgb,$garage); } catch (Throwable $e) {}
                $this->RefreshVisualization();
                $this->SetTimerInterval('GarageRefresh',400);
            }
            return;
        }
        if ($Message !== self::MSG_VARIABLE_UPDATE) {
            return;
        }

        $observedStatus = $this->DecodeIDs($this->ReadAttributeString('ObservedStatusVariables'));
        if (in_array($SenderID, $observedStatus, true)) {
            $this->RefreshVisualization();
            if (($Data[1]??true) && in_array($SenderID,$this->DecodeIDs($this->ReadAttributeString('ObservedGarageRefresh')),true))
                $this->SetTimerInterval('GarageRefresh',400);
        }
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident==='RefreshGarage' && $Value===true) { $this->RefreshGarage(true); return; }
        if ($Ident !== 'Trigger') {
            throw new InvalidArgumentException('Unbekannte Aktion: ' . $Ident);
        }
        $this->Trigger();
    }

    /**
     * Sendet genau einen virtuellen LCN-Kurzbefehl. Jeder Tastendruck erzeugt
     * erneut denselben Impuls. Die optional ausgewählten Lichtinstanzen dienen
     * ausschließlich der Statusanzeige in der Visualisierung.
     */
    public function Trigger(): bool
    {
        // Send the original LCN command FIRST. Optional RGB work cannot delay
        // or change its result, and is never queued for later execution.
        try { return $this->TriggerLCN(); }
        finally {
            try { $this->QueueGarageOff(); } catch (Throwable $e) { $this->SendDebug('RGB Garage',$e->getMessage(),0); }
            try { $this->QueueSyncOff(); } catch (Throwable $e) { $this->SendDebug('Synchronlicht',$e->getMessage(),0); }
        }
    }

    private function TriggerLCN(): bool
    {
        $sendModule = $this->ReadPropertyInteger('SendModule');
        if ($sendModule <= 0 || !IPS_InstanceExists($sendModule)) {
            $this->SendDebug('Trigger', 'Ungültiges LCN-Sendemodul.', 0);
            return false;
        }

        $table = $this->NormalizeTable($this->ReadPropertyString('Table'));
        $key = $this->ReadPropertyInteger('Key');
        if ($key < 1 || $key > 8) {
            $this->SendDebug('Trigger', 'Ungültige Tastennummer: ' . $key, 0);
            return false;
        }

        $data = $this->BuildShortTSData($table, $key);

        try {
            $result = (bool) LCN_SendCommand($sendModule, 'TS', $data);
            $this->SendDebug('Trigger', sprintf('%s%d KURZ -> TS %s über #%d', $table, $key, $data, $sendModule), 0);
            if ($result) {
                $this->SignalCommandSent();
            }
            return $result;
        } catch (Throwable $e) {
            $this->SendDebug('Trigger', 'Fehler: ' . $e->getMessage(), 0);
            return false;
        }
    }

    public function GetVisualizationTile(): string
    {
        $html = @file_get_contents(__DIR__ . '/module.html');
        if ($html === false) {
            return '<div>LCN Command: module.html konnte nicht geladen werden.</div>';
        }

        $initial = json_encode(
            $this->BuildTileState(),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        if ($initial === false) {
            $initial = '{}';
        }

        return str_replace('%%INITIAL_DATA%%', $initial, $html);
    }

    private function SignalCommandSent(): void
    {
        $serial = $this->ReadAttributeInteger('FeedbackSerial');
        $serial = $serial >= PHP_INT_MAX - 1 ? 1 : $serial + 1;
        $this->WriteAttributeInteger('FeedbackSerial', $serial);
        $this->RefreshVisualization();
    }

    private function BuildTileState(): array
    {
        return [
            'name' => IPS_GetName($this->InstanceID),
            'configured' => $this->ReadPropertyInteger('SendModule') > 0,
            'key' => $this->NormalizeTable($this->ReadPropertyString('Table')) . $this->ReadPropertyInteger('Key'),
            'members' => $this->GetMemberInfo(),
            'feedbackSerial' => $this->ReadAttributeInteger('FeedbackSerial')
        ];
    }

    private function RefreshVisualization(): void
    {
        $payload = json_encode($this->BuildTileState(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload !== false) {
            try {
                $this->UpdateVisualizationValue($payload);
            } catch (Throwable $e) {
                $this->SendDebug('Visualisierung', 'UpdateVisualizationValue: ' . $e->getMessage(), 0);
            }
        }
    }

    private function GetMemberIDs(): array
    {
        // Zentralbefehle besitzen selbst keine Lichtmitglieder. Für die reine
        // Statusanzeige werden deshalb automatisch ALLE Instanzen unseres
        // LCNLight-Moduls verwendet. Die alte Members-Konfiguration wird absichtlich
        // nicht mehr benötigt.
        try {
            $ids = IPS_GetInstanceListByModuleID(self::LIGHT_MODULE_ID);
        } catch (Throwable $e) {
            $this->SendDebug('GetMemberIDs', 'LCNLight-Instanzliste nicht lesbar: ' . $e->getMessage(), 0);
            return [];
        }

        $ids = array_values(array_unique(array_merge(array_map('intval', is_array($ids) ? $ids : []), $this->GetSyncOffIDs())));
        usort($ids, static function (int $a, int $b): int {
            return strnatcasecmp(IPS_GetName($a), IPS_GetName($b));
        });
        return $ids;
    }

    private function GetValidMemberIDs(): array
    {
        return array_values(array_filter(
            $this->GetMemberIDs(),
            fn (int $id): bool => $this->IsLCNLightInstance($id)
        ));
    }

    private function GetMemberInfo(): array
    {
        $result = [];
        foreach ($this->GetValidMemberIDs() as $memberID) {
            $state = -1;
            try {
                $state = (int) ($this->IsSyncLight($memberID) ? LCS_GetPowerState($memberID) : LCL_GetPowerState($memberID));
            } catch (Throwable $e) {
                $this->SendDebug('GetMemberInfo', sprintf('Licht #%d: %s', $memberID, $e->getMessage()), 0);
            }

            $result[] = [
                'id' => $memberID,
                'name' => IPS_GetName($memberID),
                'state' => in_array($state, [-1, 0, 1], true) ? $state : -1
            ];
        }
        if ($this->ReadPropertyInteger('GarageAmpelInstance') > 0) {
            $garage = $this->GetGarageAmpel();
            $state = -1;
            $note = '';
            if ($garage > 0) {
                try {
                    $ampState = (int) JVGA_GetCentralLightingState($garage);
                    $state=$ampState;
                    if ($ampState===-2) {
                        $rgb=$this->GetGarageRGB();
                        $state=$rgb>0?(int)JVWL_GetCentralLightingState($rgb,$garage):-1;
                    } elseif ($ampState===0) {
                        $statusID = IPS_GetObjectIDByIdent('CentralOffStatus', $garage);
                        if (IPS_VariableExists($statusID)&&GetValue($statusID)==='AUS nach Ampel') $note='AUS nach Ampel';
                    }
                    if ($note==='' && $state===-1 && $this->ReadAttributeString('GarageOffFeedback')==='AUS nicht bestätigt')
                        $note='AUS nicht bestätigt';
                } catch (Throwable $e) {
                    $this->SendDebug('RGB Garage', $e->getMessage(), 0);
                }
            }
            $result[] = ['id'=>$garage, 'name'=>'RGB Garage', 'state'=>in_array($state,[-1,0,1],true)?$state:-1,
                'garage'=>true, 'note'=>$note];
        }
        return $result;
    }

    private function GetGarageAmpel(): int
    {
        try {
            $id = $this->ReadPropertyInteger('GarageAmpelInstance');
            if ($id <= 0 || !IPS_InstanceExists($id)) return 0;
            $instance = IPS_GetInstance($id);
            return strtoupper((string)($instance['ModuleInfo']['ModuleID']??''))===self::GARAGE_AMPEL_MODULE_ID ? $id : 0;
        } catch (Throwable $e) { return 0; }
    }

    private function GetGarageRGB(): int
    {
        try {
            $ids=IPS_GetInstanceListByModuleID(self::GARAGE_RGB_MODULE_ID);
            return count($ids)===1?(int)$ids[0]:0;
        } catch (Throwable $e) { return 0; }
    }

    /** One read on tile opening / changed feedback; never a recurring poll.
     * In a signal phase the amp snapshot is the only status source. */
    public function RefreshGarageStatus(): void { $this->RefreshGarage(false); }

    private function RefreshGarage(bool $Force): void
    {
        $this->SetTimerInterval('GarageRefresh',0);
        $garage=$this->GetGarageAmpel();$rgb=$this->GetGarageRGB();
        if ($garage<=0||$rgb<=0) return;
        try {
            if (JVGA_GetCentralLightingState($garage)===-2 &&
                ($Force || JVWL_GetCentralLightingState($rgb,$garage)===-1)) JVWL_RefreshCentralStatus($rgb,$garage);
        } catch (Throwable $e) { $this->SendDebug('RGB Garage',$e->getMessage(),0); }
        $this->RefreshVisualization();
    }

    private function GetGarageStatusIDs(int $garage): array
    {
        $ids = [];
        foreach (['AmpelStatus','CentralOffStatus'] as $ident) {
            try { $ids[] = IPS_GetObjectIDByIdent($ident,$garage); } catch (Throwable $e) {}
        }
        foreach (['PowerVariable','RearPowerVariable','SignalVariable'] as $property) {
            try { $ids[] = (int) IPS_GetProperty($garage,$property); } catch (Throwable $e) {}
        }
        try {
            if ((int)IPS_GetProperty($garage,'SignalVariable')===0) {
                $gates = IPS_GetInstanceListByModuleID(self::GARAGE_GATE_MODULE_ID);
                if (count($gates)===1) $ids[] = IPS_GetObjectIDByIdent('Signal',(int)$gates[0]);
            }
        } catch (Throwable $e) {}
        return array_values(array_unique(array_filter($ids,static fn($id)=>$id>0&&IPS_VariableExists($id))));
    }

    private function GetGarageConnectionIDs(int $garage): array
    {
        $ids=[$garage];
        foreach (['PowerVariable','RearPowerVariable'] as $property) {
            try {
                $var=(int)IPS_GetProperty($garage,$property);
                if (!IPS_VariableExists($var)) continue;
                $id=IPS_GetParent($var);$seen=[];
                while ($id>0 && IPS_InstanceExists($id) && !isset($seen[$id])) {
                    $seen[$id]=true;$ids[]=$id;
                    $id=(int)(IPS_GetInstance($id)['ConnectionID']??0);
                }
            } catch (Throwable $e) {}
        }
        return array_values(array_unique($ids));
    }

    private function QueueGarageOff(): void
    {
        $garage = $this->GetGarageAmpel();
        if ($garage<=0) return;
        try {
            $rgb=$this->GetGarageRGB();
            $ok=$rgb>0 && JVWL_CentralOff($rgb,$garage);
            $this->WriteAttributeString('GarageOffFeedback',$ok?'':'AUS nicht bestätigt');
            if (!$ok) $this->SendDebug('RGB Garage','Zentral AUS nicht angenommen; keine Wiederholung',0);
        } catch (Throwable $e) {
            $this->WriteAttributeString('GarageOffFeedback','AUS nicht bestätigt');
            $this->SendDebug('RGB Garage','Zentral AUS nicht verfügbar: '.$e->getMessage(),0);
        }
        $this->RefreshVisualization();
    }

    private function IsLCNLightInstance(int $InstanceID): bool
    {
        if ($InstanceID <= 0 || !IPS_InstanceExists($InstanceID)) {
            return false;
        }

        $instance = IPS_GetInstance($InstanceID);
        return in_array(strtoupper((string) ($instance['ModuleInfo']['ModuleID'] ?? '')), [self::LIGHT_MODULE_ID,self::SYNC_MODULE_ID], true);
    }

    private function IsSyncLight(int $id): bool
    {
        return IPS_InstanceExists($id) && strtoupper((string)(IPS_GetInstance($id)['ModuleInfo']['ModuleID']??'')) === self::SYNC_MODULE_ID;
    }

    private function GetSyncOffIDs(): array
    {
        $rows = json_decode($this->ReadPropertyString('SyncOffMembers'),true);
        if (!is_array($rows)) return [];
        $ids = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $id = (int)($row['InstanceID']??0);
            if ($id > 0 && $this->IsSyncLight($id)) $ids[] = $id;
        }
        return array_values(array_unique($ids));
    }

    private function QueueSyncOff(): void
    {
        foreach ($this->GetSyncOffIDs() as $id) {
            try {
                if (!LCS_CentralOff($id)) $this->SendDebug('Synchronlicht','Zentral AUS nicht angenommen: #'.$id,0);
            } catch (Throwable $e) { $this->SendDebug('Synchronlicht',$e->getMessage(),0); }
        }
    }

    private function BuildShortTSData(string $Table, int $Key): string
    {
        $tableIndex = array_search($Table, ['A', 'B', 'C', 'D'], true);
        if ($tableIndex === false || $Key < 1 || $Key > 8) {
            throw new InvalidArgumentException('Ungültige LCN-Taste.');
        }

        $tables = ['-', '-', '-', '-'];
        $tables[$tableIndex] = 'K';
        $keys = array_fill(0, 8, '0');
        $keys[$Key - 1] = '1';

        return implode('', $tables) . implode('', $keys);
    }

    private function NormalizeTable(string $Table): string
    {
        $table = strtoupper(trim($Table));
        return in_array($table, ['A', 'B', 'C', 'D'], true) ? $table : 'A';
    }

    private function DetachMessages(): void
    {
        foreach ($this->DecodeIDs($this->ReadAttributeString('ObservedStatusVariables')) as $variableID) {
            try {
                $this->UnregisterMessage($variableID, self::MSG_VARIABLE_UPDATE);
            } catch (Throwable) {
                // Bereits entfernt.
            }
        }

        foreach ($this->DecodeIDs($this->ReadAttributeString('ObservedGarageConnections')) as $connectionID) {
            try { $this->UnregisterMessage($connectionID,self::MSG_INSTANCE_STATUS); } catch (Throwable $e) {}
        }
        $this->WriteAttributeString('ObservedGarageConnections','[]');
        $this->WriteAttributeString('ObservedGarageRefresh','[]');

        foreach ($this->DecodeIDs($this->ReadAttributeString('ObservedMemberInstances')) as $memberID) {
            try {
                $this->UnregisterMessage($memberID, self::MSG_OBJECT_NAME_CHANGED);
            } catch (Throwable) {
                // Bereits entfernt.
            }
        }

        try {
            $this->UnregisterMessage($this->InstanceID, self::MSG_OBJECT_NAME_CHANGED);
        } catch (Throwable) {
            // Noch nicht registriert.
        }

        $this->WriteAttributeString('ObservedStatusVariables', '[]');
        $this->WriteAttributeString('ObservedMemberInstances', '[]');
    }

    private function ResetReferences(): void
    {
        foreach ($this->GetReferenceList() as $referenceID) {
            try {
                $this->UnregisterReference($referenceID);
            } catch (Throwable) {
                // Referenz bereits entfernt.
            }
        }
    }

    private function EncodeIDs(array $IDs): string
    {
        $ids = array_values(array_unique(array_map('intval', $IDs)));
        $encoded = json_encode($ids);
        return $encoded === false ? '[]' : $encoded;
    }

    private function DecodeIDs(string $JSON): array
    {
        $decoded = json_decode($JSON, true);
        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $decoded), static fn (int $id): bool => $id > 0)));
    }
}
