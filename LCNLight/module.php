<?php

declare(strict_types=1);

class LCNLight extends IPSModuleStrict
{
    private const STATUS_ACTIVE = 102;
    private const STATUS_INACTIVE = 104;
    private const STATUS_NO_FEEDBACK = 201;

    // IP-Symcon Nachrichten numerisch, damit keine optionalen PHP-Konstanten benötigt werden.
    private const MSG_VARIABLE_UPDATE = 10603;      // VM_UPDATE
    private const MSG_OBJECT_NAME_CHANGED = 10404; // OM_CHANGENAME

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyInteger('SendModule', 0);
        $this->RegisterPropertyString('Table', 'A');
        $this->RegisterPropertyInteger('Key', 1);
        $this->RegisterPropertyInteger('OutputInstance', 0);
        $this->RegisterPropertyBoolean('Dimmable', false);
        $this->RegisterPropertyInteger('FeedbackVariable', 0);

        // Alte 0.1.x-Persistenz bewusst weiter registrieren, damit Updates verlustfrei bleiben.
        $this->RegisterAttributeInteger('ActiveFeedbackVariable', 0);

        // Interne, nicht sichtbare Zustände. Keine Hilfsvariablen im Objektbaum.
        $this->RegisterAttributeInteger('ActiveIntensityVariable', 0);
        $this->RegisterAttributeInteger('ActiveStatusVariable', 0);
        $this->RegisterAttributeBoolean('FeedbackValid', false);
        $this->RegisterAttributeInteger('LastLevel', 0);
        $this->RegisterAttributeBoolean('LastOn', false);
        $this->RegisterAttributeInteger('LastFeedbackTimestamp', 0);

        $this->EnsureVariables();
        $this->SetVisualizationType(1);
    }

    /**
     * Ergänzt bei Updates von 0.1.x die neuen Attribute, bevor ApplyChanges ausgeführt wird.
     * Hardwareaktionen werden bei einer Migration ausdrücklich nicht ausgelöst.
     */
    public function Migrate(string $JSONData): string
    {
        parent::Migrate($JSONData);

        $data = json_decode($JSONData);
        if (!is_object($data)) {
            return '';
        }
        if (!isset($data->attributes) || !is_object($data->attributes)) {
            $data->attributes = new stdClass();
        }

        $defaults = [
            'ActiveFeedbackVariable' => 0,
            'ActiveIntensityVariable' => 0,
            'ActiveStatusVariable' => 0,
            'FeedbackValid' => false,
            'LastLevel' => 0,
            'LastOn' => false,
            'LastFeedbackTimestamp' => 0
        ];

        $changed = false;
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
        $this->EnsureVariables();

        $oldIntensity = $this->ReadAttributeInteger('ActiveIntensityVariable');
        $oldStatus = $this->ReadAttributeInteger('ActiveStatusVariable');

        $this->DetachFeedbackMessages();
        $this->ResetReferences();

        $sendModule = $this->ReadPropertyInteger('SendModule');
        $outputInstance = $this->ReadPropertyInteger('OutputInstance');

        if ($sendModule > 0 && IPS_InstanceExists($sendModule)) {
            $this->RegisterReference($sendModule);
        }
        if ($outputInstance > 0 && IPS_InstanceExists($outputInstance)) {
            $this->RegisterReference($outputInstance);
        }

        [$intensityVariable, $statusVariable] = $this->ResolveFeedbackVariables();

        if ($intensityVariable > 0) {
            $this->RegisterReference($intensityVariable);
            $this->RegisterMessage($intensityVariable, self::MSG_VARIABLE_UPDATE);
            $this->WriteAttributeInteger('ActiveIntensityVariable', $intensityVariable);
        }

        if ($statusVariable > 0) {
            if ($statusVariable !== $intensityVariable) {
                $this->RegisterReference($statusVariable);
                $this->RegisterMessage($statusVariable, self::MSG_VARIABLE_UPDATE);
            }
            $this->WriteAttributeInteger('ActiveStatusVariable', $statusVariable);
        }

        $this->RegisterMessage($this->InstanceID, self::MSG_OBJECT_NAME_CHANGED);

        if ($oldIntensity !== $intensityVariable || $oldStatus !== $statusVariable) {
            // Niemals 0/AUS erfinden, nur weil die Rückmeldequelle gewechselt hat.
            $this->WriteAttributeBoolean('FeedbackValid', false);
        }

        $this->UpdateSummary($intensityVariable, $statusVariable);
        $this->UpdateModuleStatus($sendModule, $outputInstance, $intensityVariable, $statusVariable);

        // Nur vorhandene native LCN-Werte lesen. Kein Telegramm und keine Hardwareaktion beim Update/Neustart.
        $this->SyncFeedback();
        $this->RefreshVisualization();
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message === self::MSG_OBJECT_NAME_CHANGED && $SenderID === $this->InstanceID) {
            $this->RefreshVisualization();
            return;
        }

        if ($Message !== self::MSG_VARIABLE_UPDATE) {
            return;
        }

        $intensityID = $this->ReadAttributeInteger('ActiveIntensityVariable');
        $statusID = $this->ReadAttributeInteger('ActiveStatusVariable');
        if ($SenderID !== $intensityID && $SenderID !== $statusID) {
            return;
        }

        $this->SyncFeedback();
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'Status':
                $this->SetPower((bool) $Value);
                break;

            case 'Brightness':
            case 'SetLevel':
                $this->SetLevel((int) $Value);
                break;

            case 'Toggle':
                $this->Toggle();
                break;

            case 'Refresh':
                $this->RequestHardwareStatus();
                break;

            default:
                throw new InvalidArgumentException('Unbekannte Aktion: ' . $Ident);
        }
    }

    /**
     * Sendet genau einen virtuellen LCN-Kurzbefehl.
     * LCN-Pro entscheidet über EIN/AUS, Memory und Rampen.
     */
    public function Toggle(): bool
    {
        return $this->SendShortKey();
    }

    /**
     * Definierte Aktion für Gruppen oder die native Statusvariable.
     * Ein Toggle wird nur gesendet, wenn die echte Rückmeldung bekannt ist und abweicht.
     */
    public function SetPower(bool $State): bool
    {
        $currentState = $this->GetPowerState();
        if ($currentState < 0) {
            $this->SendDebug('SetPower', 'Abgewiesen: LCN-Rückmeldung ist nicht gültig. Kein blindes Toggeln.', 0);
            return false;
        }

        if (($currentState === 1) === $State) {
            return true;
        }

        return $this->SendShortKey();
    }

    /**
     * Setzt bei dimmbaren Leuchten einmalig 0..100 %. Es gibt keinen Symcon-Sollwert,
     * keine Nachregelung und keine Modul-Rampe. Die nächste echte LCN-Rückmeldung ist maßgeblich.
     */
    public function SetLevel(int $Level): bool
    {
        if (!$this->ReadPropertyBoolean('Dimmable')) {
            $this->SendDebug('SetLevel', 'Abgewiesen: Leuchte ist nicht als dimmbar konfiguriert.', 0);
            return false;
        }

        $outputInstance = $this->ReadPropertyInteger('OutputInstance');
        if ($outputInstance <= 0 || !IPS_InstanceExists($outputInstance)) {
            $this->SendDebug('SetLevel', 'Ungültige LCN-Ausgangsinstanz.', 0);
            return false;
        }

        $level = max(0, min(100, $Level));

        try {
            // LCN_SetIntensity verlangt technisch einen Rampenparameter; 0 = sofort.
            // Die in LCN-Pro programmierten Tastenrampen bleiben davon unberührt.
            $result = LCN_SetIntensity($outputInstance, $level, 0);
            $this->SendDebug('SetLevel', sprintf('Ausgang #%d einmalig auf %d %% gesetzt.', $outputInstance, $level), 0);
            return (bool) $result;
        } catch (Throwable $e) {
            $this->SendDebug('SetLevel', 'Fehler: ' . $e->getMessage(), 0);
            return false;
        }
    }

    /** Fordert auf Wunsch den aktuellen LCN-Modulstatus an. Keine automatische Busabfrage bei Updates. */
    public function RequestHardwareStatus(): bool
    {
        $sendModule = $this->ReadPropertyInteger('SendModule');
        if ($sendModule <= 0 || !IPS_InstanceExists($sendModule)) {
            return false;
        }

        try {
            $result = LCN_RequestStatus($sendModule);
            $this->SendDebug('RequestHardwareStatus', sprintf('LCN_RequestStatus #%d', $sendModule), 0);
            return (bool) $result;
        } catch (Throwable $e) {
            $this->SendDebug('RequestHardwareStatus', 'Fehler: ' . $e->getMessage(), 0);
            return false;
        }
    }

    /** Liest ausschließlich die verknüpften nativen LCN-Rückmeldungen ein. */
    public function SyncFeedback(): void
    {
        $snapshot = $this->ReadFeedbackSnapshot();
        if (!$snapshot['valid']) {
            $this->WriteAttributeBoolean('FeedbackValid', false);
            $this->RefreshVisualization();
            return;
        }

        $on = $snapshot['on'];
        $level = $snapshot['level'];

        if ($on && $level <= 0) {
            // STATUS und INTENSITY treffen nicht zwingend gleichzeitig ein.
            // Bei STATUS=EIN niemals kurz 0 % anzeigen.
            $level = max(1, $this->ReadAttributeInteger('LastLevel'));
        }
        if (!$on) {
            $level = 0;
        }

        $this->SetVariableIfChanged('Status', $on);

        if ($this->ReadPropertyBoolean('Dimmable')) {
            $this->SetVariableIfChanged('Brightness', $level);
        }

        if ($level > 0) {
            $this->WriteAttributeInteger('LastLevel', $level);
        }
        $this->WriteAttributeBoolean('LastOn', $on);
        $this->WriteAttributeBoolean('FeedbackValid', true);
        $this->WriteAttributeInteger('LastFeedbackTimestamp', time());

        $this->RefreshVisualization();
    }

    /** Tatsächlicher aktueller Pegel 0..100 oder -1, wenn keine gültige Rückmeldung vorliegt. */
    public function GetCurrentLevel(): int
    {
        if (!$this->ReadAttributeBoolean('FeedbackValid')) {
            return -1;
        }

        if (!$this->GetPowerStateInternal()) {
            return 0;
        }

        if ($this->ReadPropertyBoolean('Dimmable')) {
            $brightnessID = $this->GetBrightnessVariableID();
            if ($brightnessID > 0) {
                return max(0, min(100, (int) $this->GetValue('Brightness')));
            }
        }

        return 100;
    }

    /** -1=unbekannt, 0=AUS, 1=EIN. */
    public function GetPowerState(): int
    {
        if (!$this->ReadAttributeBoolean('FeedbackValid')) {
            return -1;
        }
        return $this->GetPowerStateInternal() ? 1 : 0;
    }

    public function GetStatusVariableID(): int
    {
        $id = @IPS_GetObjectIDByIdent('Status', $this->InstanceID);
        return is_int($id) && $id > 0 && IPS_VariableExists($id) ? $id : 0;
    }

    public function GetBrightnessVariableID(): int
    {
        $id = @IPS_GetObjectIDByIdent('Brightness', $this->InstanceID);
        return is_int($id) && $id > 0 && IPS_VariableExists($id) ? $id : 0;
    }

    /** Abwärtskompatibel zu 0.1.x: bevorzugt INTENSITY, sonst STATUS. */
    public function GetFeedbackVariableID(): int
    {
        $intensity = $this->ReadAttributeInteger('ActiveIntensityVariable');
        if ($intensity > 0 && IPS_VariableExists($intensity)) {
            return $intensity;
        }
        $status = $this->ReadAttributeInteger('ActiveStatusVariable');
        return $status > 0 && IPS_VariableExists($status) ? $status : 0;
    }

    public function IsDimmable(): bool
    {
        return $this->ReadPropertyBoolean('Dimmable');
    }

    public function GetVisualizationTile(): string
    {
        $html = file_get_contents(__DIR__ . '/module.html');
        if ($html === false) {
            return '<div>LCN Light: module.html konnte nicht geladen werden.</div>';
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

    private function EnsureVariables(): void
    {
        $createdStatus = $this->MaintainVariable('Status', 'Status', 0, '~Switch', 10, true);
        if ($createdStatus) {
            $this->SetValue('Status', false);
        }
        $this->EnableAction('Status');

        $dimmable = $this->ReadPropertyBoolean('Dimmable');
        $createdBrightness = $this->MaintainVariable('Brightness', 'Helligkeit', 1, '~Intensity.100', 20, $dimmable);
        if ($dimmable) {
            if ($createdBrightness) {
                $this->SetValue('Brightness', 0);
            }
            $this->EnableAction('Brightness');
        }
    }

    private function SendShortKey(): bool
    {
        $sendModule = $this->ReadPropertyInteger('SendModule');
        if ($sendModule <= 0 || !IPS_InstanceExists($sendModule)) {
            $this->SendDebug('SendShortKey', 'Ungültiges LCN-Sendemodul.', 0);
            return false;
        }

        $table = $this->NormalizeTable($this->ReadPropertyString('Table'));
        $key = $this->ReadPropertyInteger('Key');
        if ($key < 1 || $key > 8) {
            $this->SendDebug('SendShortKey', 'Ungültige Tastennummer: ' . $key, 0);
            return false;
        }

        $data = $this->BuildShortTSData($table, $key);

        try {
            $result = LCN_SendCommand($sendModule, 'TS', $data);
            $this->SendDebug('SendShortKey', sprintf('%s%d KURZ -> TS %s über #%d', $table, $key, $data, $sendModule), 0);
            return (bool) $result;
        } catch (Throwable $e) {
            $this->SendDebug('SendShortKey', 'Fehler: ' . $e->getMessage(), 0);
            return false;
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

    /** @return array{0:int,1:int} INTENSITY-ID, STATUS-ID */
    private function ResolveFeedbackVariables(): array
    {
        $manual = $this->ReadPropertyInteger('FeedbackVariable');
        if ($manual > 0 && IPS_VariableExists($manual)) {
            $variable = IPS_GetVariable($manual);
            $type = (int) ($variable['VariableType'] ?? -1);
            if ($type === 0) {
                return [0, $manual];
            }
            if ($type === 1 || $type === 2) {
                return [$manual, 0];
            }
        }

        $outputInstance = $this->ReadPropertyInteger('OutputInstance');
        if ($outputInstance <= 0 || !IPS_InstanceExists($outputInstance)) {
            return [0, 0];
        }

        // Native LCN-Ausgänge verwenden üblicherweise die Idents INTENSITY und STATUS.
        $intensity = $this->FindVariableByIdents($outputInstance, ['INTENSITY', 'Intensity', 'intensity']);
        $status = $this->FindVariableByIdents($outputInstance, ['STATUS', 'Status', 'status']);

        if ($intensity <= 0) {
            $intensity = $this->FindBestFeedbackVariable($outputInstance, true, [$status]);
        }
        if ($status <= 0) {
            $status = $this->FindBestFeedbackVariable($outputInstance, false, [$intensity]);
        }

        return [$intensity, $status];
    }

    private function FindVariableByIdents(int $ParentID, array $Idents): int
    {
        foreach ($Idents as $ident) {
            $id = @IPS_GetObjectIDByIdent($ident, $ParentID);
            if (is_int($id) && $id > 0 && IPS_VariableExists($id)) {
                return $id;
            }
        }
        return 0;
    }

    private function FindBestFeedbackVariable(int $ParentID, bool $PreferLevel, array $Excluded): int
    {
        $bestID = 0;
        $bestScore = PHP_INT_MIN;

        foreach (IPS_GetChildrenIDs($ParentID) as $childID) {
            if (!IPS_VariableExists($childID) || in_array($childID, $Excluded, true)) {
                continue;
            }

            $variable = IPS_GetVariable($childID);
            $type = (int) ($variable['VariableType'] ?? -1);
            if (!in_array($type, [0, 1, 2], true)) {
                continue;
            }

            $object = IPS_GetObject($childID);
            $search = strtolower(
                (string) ($object['ObjectName'] ?? '') . ' ' .
                (string) ($object['ObjectIdent'] ?? '') . ' ' .
                (string) ($variable['VariableProfile'] ?? '') . ' ' .
                (string) ($variable['VariableCustomProfile'] ?? '')
            );

            $score = 0;
            if ($PreferLevel) {
                if ($type === 1 || $type === 2) {
                    $score += 50;
                }
                foreach (['intensity', 'intensität', 'intensitaet', 'helligkeit', 'brightness', 'dimm'] as $keyword) {
                    if (str_contains($search, $keyword)) {
                        $score += 50;
                    }
                }
                if (str_contains($search, '~intensity')) {
                    $score += 150;
                }
            } else {
                if ($type === 0) {
                    $score += 100;
                }
                foreach (['status', 'state', 'schalt'] as $keyword) {
                    if (str_contains($search, $keyword)) {
                        $score += 50;
                    }
                }
            }

            if ($score > $bestScore && $score > 0) {
                $bestScore = $score;
                $bestID = $childID;
            }
        }

        return $bestID;
    }

    /** @return array{valid:bool,on:bool,level:int} */
    private function ReadFeedbackSnapshot(): array
    {
        $intensityID = $this->ReadAttributeInteger('ActiveIntensityVariable');
        $statusID = $this->ReadAttributeInteger('ActiveStatusVariable');

        $levelKnown = false;
        $statusKnown = false;
        $level = 0;
        $statusOn = false;

        if ($intensityID > 0 && IPS_VariableExists($intensityID)) {
            try {
                $raw = GetValue($intensityID);
                if (is_bool($raw)) {
                    $level = $raw ? 100 : 0;
                    $levelKnown = true;
                } elseif (is_int($raw) || is_float($raw)) {
                    $level = max(0, min(100, (int) round((float) $raw)));
                    $levelKnown = true;
                }
            } catch (Throwable $e) {
                $this->SendDebug('ReadFeedback', 'INTENSITY nicht lesbar: ' . $e->getMessage(), 0);
            }
        }

        if ($statusID > 0 && IPS_VariableExists($statusID)) {
            try {
                $raw = GetValue($statusID);
                if (is_bool($raw)) {
                    $statusOn = $raw;
                    $statusKnown = true;
                } elseif (is_int($raw) || is_float($raw)) {
                    $statusOn = ((float) $raw) > 0.0;
                    $statusKnown = true;
                }
            } catch (Throwable $e) {
                $this->SendDebug('ReadFeedback', 'STATUS nicht lesbar: ' . $e->getMessage(), 0);
            }
        }

        if (!$levelKnown && !$statusKnown) {
            return ['valid' => false, 'on' => false, 'level' => 0];
        }

        if ($levelKnown && $statusKnown) {
            // LCN kann STATUS und INTENSITY nacheinander melden. EIN gilt sobald eine echte Quelle
            // EIN/>0 meldet; AUS erst wenn beide AUS/0 melden. So entsteht kein 0-/AUS-Blitzer.
            $on = $statusOn || $level > 0;
        } elseif ($levelKnown) {
            $on = $level > 0;
        } else {
            $on = $statusOn;
            $level = $on ? max(1, $this->ReadAttributeInteger('LastLevel')) : 0;
        }

        return ['valid' => true, 'on' => $on, 'level' => $level];
    }

    private function GetPowerStateInternal(): bool
    {
        try {
            return (bool) $this->GetValue('Status');
        } catch (Throwable) {
            return $this->ReadAttributeBoolean('LastOn');
        }
    }

    private function SetVariableIfChanged(string $Ident, bool|int $Value): void
    {
        $id = @IPS_GetObjectIDByIdent($Ident, $this->InstanceID);
        if (!is_int($id) || $id <= 0 || !IPS_VariableExists($id)) {
            return;
        }

        try {
            if ($this->GetValue($Ident) !== $Value) {
                $this->SetValue($Ident, $Value);
            }
        } catch (Throwable $e) {
            $this->SendDebug('SetVariableIfChanged', $Ident . ': ' . $e->getMessage(), 0);
        }
    }

    private function UpdateSummary(int $IntensityVariable, int $StatusVariable): void
    {
        $table = $this->NormalizeTable($this->ReadPropertyString('Table'));
        $key = $this->ReadPropertyInteger('Key');
        $outputInstance = $this->ReadPropertyInteger('OutputInstance');

        $summary = $table . $key;
        if ($outputInstance > 0) {
            $summary .= ' · Ausgang #' . $outputInstance;
        }
        if ($this->ReadPropertyBoolean('Dimmable')) {
            $summary .= ' · dimmbar';
        }
        if ($IntensityVariable > 0) {
            $summary .= ' · INTENSITY #' . $IntensityVariable;
        } elseif ($StatusVariable > 0) {
            $summary .= ' · STATUS #' . $StatusVariable;
        }
        $this->SetSummary($summary);
    }

    private function UpdateModuleStatus(int $SendModule, int $OutputInstance, int $IntensityVariable, int $StatusVariable): void
    {
        if ($SendModule <= 0 || !IPS_InstanceExists($SendModule) || $OutputInstance <= 0 || !IPS_InstanceExists($OutputInstance)) {
            $this->SetStatus(self::STATUS_INACTIVE);
            return;
        }

        $hasFeedback = $IntensityVariable > 0 || $StatusVariable > 0;
        if (!$hasFeedback || ($this->ReadPropertyBoolean('Dimmable') && $IntensityVariable <= 0)) {
            $this->SetStatus(self::STATUS_NO_FEEDBACK);
            return;
        }

        $this->SetStatus(self::STATUS_ACTIVE);
    }

    private function BuildTileState(): array
    {
        $configured = $this->ReadPropertyInteger('SendModule') > 0 && $this->ReadPropertyInteger('OutputInstance') > 0;
        $feedback = $this->ReadAttributeBoolean('FeedbackValid');
        $on = $this->GetPowerStateInternal();
        $level = 0;

        if ($this->ReadPropertyBoolean('Dimmable')) {
            $brightnessID = $this->GetBrightnessVariableID();
            if ($brightnessID > 0) {
                try {
                    $level = max(0, min(100, (int) $this->GetValue('Brightness')));
                } catch (Throwable) {
                    $level = $on ? max(1, $this->ReadAttributeInteger('LastLevel')) : 0;
                }
            }
        } else {
            $level = $on ? 100 : 0;
        }

        return [
            'instanceID' => $this->InstanceID,
            'name' => IPS_GetName($this->InstanceID),
            'configured' => $configured,
            'feedback' => $feedback,
            'dimmable' => $this->ReadPropertyBoolean('Dimmable'),
            'level' => $level,
            'on' => $on
        ];
    }

    private function RefreshVisualization(): void
    {
        $payload = json_encode($this->BuildTileState(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload !== false) {
            $this->UpdateVisualizationValue($payload);
        }
    }

    private function DetachFeedbackMessages(): void
    {
        $oldIDs = array_unique([
            $this->ReadAttributeInteger('ActiveFeedbackVariable'),
            $this->ReadAttributeInteger('ActiveIntensityVariable'),
            $this->ReadAttributeInteger('ActiveStatusVariable')
        ]);

        foreach ($oldIDs as $id) {
            if ($id <= 0) {
                continue;
            }
            try {
                $this->UnregisterMessage($id, self::MSG_VARIABLE_UPDATE);
            } catch (Throwable) {
                // Bereits entfernt oder Variable existiert nicht mehr.
            }
        }

        try {
            $this->UnregisterMessage($this->InstanceID, self::MSG_OBJECT_NAME_CHANGED);
        } catch (Throwable) {
            // Noch nicht registriert.
        }

        $this->WriteAttributeInteger('ActiveFeedbackVariable', 0);
        $this->WriteAttributeInteger('ActiveIntensityVariable', 0);
        $this->WriteAttributeInteger('ActiveStatusVariable', 0);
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
}
