<?php

declare(strict_types=1);

class LCNLight extends IPSModuleStrict
{
    private const STATUS_ACTIVE = 102;
    private const STATUS_INACTIVE = 104;
    private const STATUS_NO_FEEDBACK = 201;

    private const MSG_VARIABLE_UPDATE = 10603; // VM_UPDATE

    // Native IP-Symcon LCN Unit instance.
    private const LCN_UNIT_MODULE_ID = '{2D871359-14D8-493F-9B01-26432E3A710F}';

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyInteger('SendModule', 0);
        $this->RegisterPropertyString('Table', 'A');
        $this->RegisterPropertyInteger('Key', 1);
        $this->RegisterPropertyInteger('OutputNumber', 1);
        $this->RegisterPropertyBoolean('Dimmable', false);

        // 0.1/0.2 compatibility. OutputInstance is no longer needed for control,
        // but can still be used as a preferred feedback source after an update.
        $this->RegisterPropertyInteger('OutputInstance', 0);
        $this->RegisterPropertyInteger('FeedbackVariable', 0);

        $this->RegisterAttributeInteger('ActiveFeedbackVariable', 0);
        $this->RegisterAttributeInteger('ActiveIntensityVariable', 0);
        $this->RegisterAttributeInteger('ActiveStatusVariable', 0);
        $this->RegisterAttributeBoolean('FeedbackValid', false);
        $this->RegisterAttributeInteger('LastLevel', 0);
        $this->RegisterAttributeBoolean('LastOn', false);
        $this->RegisterAttributeInteger('LastFeedbackTimestamp', 0);

        $this->EnsureVariables();

        // Deliberately no custom HTML tile. The instance uses the native Symcon
        // visualization so typography, spacing and title always match Symcon.
        $this->SetVisualizationType(0);
    }

    /**
     * Preserve existing instances across library updates. In particular, 0.2.x
     * stored a native OutputInstance instead of OutputNumber. If possible, the
     * selected LCN Unit channel is converted to the new 1..4 output number.
     */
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

        if (!property_exists($data->configuration, 'OutputNumber')) {
            $outputNumber = 1;
            $legacy = (int) ($data->configuration->OutputInstance ?? 0);
            if ($legacy > 0 && IPS_InstanceExists($legacy)) {
                try {
                    $instance = IPS_GetInstance($legacy);
                    $moduleID = strtoupper((string) ($instance['ModuleInfo']['ModuleID'] ?? ''));
                    if ($moduleID === self::LCN_UNIT_MODULE_ID && (int) IPS_GetProperty($legacy, 'Unit') === 0) {
                        $channel = (int) IPS_GetProperty($legacy, 'Channel');
                        if ($channel >= 0 && $channel <= 3) {
                            $outputNumber = $channel + 1;
                        }
                    }
                } catch (Throwable) {
                    // Keep safe default output 1; user can change it in the form.
                }
            }
            $data->configuration->OutputNumber = $outputNumber;
            $changed = true;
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

        $this->SetVisualizationType(0);
        $this->EnsureVariables();
        $this->DetachFeedbackMessages();
        $this->ResetReferences();

        $sendModule = $this->ReadPropertyInteger('SendModule');
        if ($sendModule > 0 && IPS_InstanceExists($sendModule)) {
            $this->RegisterReference($sendModule);
        }

        $legacyOutput = $this->ReadPropertyInteger('OutputInstance');
        if ($legacyOutput > 0 && IPS_InstanceExists($legacyOutput)) {
            $this->RegisterReference($legacyOutput);
        }

        $manualFeedback = $this->ReadPropertyInteger('FeedbackVariable');
        if ($manualFeedback > 0 && IPS_VariableExists($manualFeedback)) {
            $this->RegisterReference($manualFeedback);
        }

        $intensityVariable = $this->ResolveIntensityVariable();
        if ($intensityVariable > 0) {
            $this->RegisterReference($intensityVariable);
            $this->RegisterMessage($intensityVariable, self::MSG_VARIABLE_UPDATE);
            $this->WriteAttributeInteger('ActiveIntensityVariable', $intensityVariable);
            $this->WriteAttributeInteger('ActiveFeedbackVariable', $intensityVariable);
        }

        $statusVariable = $this->ResolveStatusVariable();
        if ($statusVariable > 0) {
            $this->RegisterReference($statusVariable);
            $this->RegisterMessage($statusVariable, self::MSG_VARIABLE_UPDATE);
            $this->WriteAttributeInteger('ActiveStatusVariable', $statusVariable);
            if ($this->ReadAttributeInteger('ActiveFeedbackVariable') <= 0) {
                $this->WriteAttributeInteger('ActiveFeedbackVariable', $statusVariable);
            }
        }

        if ($intensityVariable <= 0 && $statusVariable <= 0) {
            $this->WriteAttributeBoolean('FeedbackValid', false);
        }

        $this->UpdateSummary($intensityVariable, $statusVariable);
        $this->UpdateModuleStatus($sendModule, $intensityVariable, $statusVariable);

        // Nur den bereits in IP-Symcon vorhandenen nativen Istwert übernehmen.
        // Keine automatische Statusabfrage beim Apply: ein Update/Übernehmen darf
        // weder zusätzliche Buslast erzeugen noch einen alten Zwischenwert erzwingen.
        $this->SyncFeedback();
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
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
                // EIN/AUS behaves exactly like the configured physical LCN key:
                // one short key command, no direct 0/100 output command.
                $this->Toggle();
                break;

            case 'DimmerVisible':
                if (!$this->ReadPropertyBoolean('Dimmable')) {
                    return;
                }
                $visible = (bool) $Value;
                $this->SetValue('DimmerVisible', $visible);
                $this->ApplyBrightnessVisibility($visible);
                break;

            case 'Brightness':
            case 'SetLevel':
                $this->SetLevel((int) $Value);
                break;

            case 'Toggle':
                $this->Toggle();
                break;

            case 'Refresh':
                $this->RequestOutputStatus();
                break;

            default:
                throw new InvalidArgumentException('Unbekannte Aktion: ' . $Ident);
        }
    }

    /**
     * Send exactly one virtual LCN short-key command. No status request follows
     * automatically: an immediate query can return the old value while an LCN
     * ramp/memory command is still starting and would overwrite the correct UI.
     */
    public function Toggle(): bool
    {
        return $this->SendShortKey();
    }

    /**
     * Defined group action. Only sends the normal LCN memory key if the confirmed
     * feedback differs from the requested state. Never sends 100%.
     */
    public function SetPower(bool $State): bool
    {
        $current = $this->GetPowerState();
        if ($current < 0) {
            $this->SendDebug('SetPower', 'Keine gültige Rückmeldung; definierter Gruppenbefehl wird nicht blind getoggelt.', 0);
            return false;
        }

        if (($current === 1) === $State) {
            return true;
        }

        return $this->SendShortKey();
    }

    /**
     * Set a dimmable output once to 0..100 %. Control deliberately uses the raw
     * PCK command on the LCN module/splitter. This avoids the native LCN Unit's
     * "command not allowed according to programming" action restriction.
     *
     * The PCK ramp is fixed to 000 (= immediate). There is no ramp parameter in
     * this module and no later setpoint enforcement.
     */
    public function SetLevel(int $Level): bool
    {
        if (!$this->ReadPropertyBoolean('Dimmable')) {
            $this->SendDebug('SetLevel', 'Abgewiesen: Leuchte ist nicht als dimmbar konfiguriert.', 0);
            return false;
        }

        $sendModule = $this->ReadPropertyInteger('SendModule');
        if ($sendModule <= 0 || !IPS_InstanceExists($sendModule)) {
            $this->SendDebug('SetLevel', 'Ungültiges LCN-Sendemodul.', 0);
            return false;
        }

        $output = $this->GetOutputNumber();
        $level = max(0, min(100, $Level));
        $function = 'A' . $output;
        $data = sprintf('DI%03d000', $level);

        try {
            $result = LCN_SendCommand($sendModule, $function, $data);
            $this->SendDebug('SetLevel', sprintf('PCK %s%s -> %d %% über #%d', $function, $data, $level, $sendModule), 0);
            return (bool) $result;
        } catch (Throwable $e) {
            $this->SendDebug('SetLevel', 'LCN_SendCommand fehlgeschlagen: ' . $e->getMessage(), 0);
            return false;
        }
    }

    /**
     * Manuelle Diagnoseabfrage. LCN_RequestStatus aktualisiert die nativen
     * Symcon-LCN-Rückmeldungen des Moduls (Ausgänge/Relais/binäre Sensoren).
     * Sie wird bewusst niemals automatisch nach einem Schalt- oder Dimmbefehl
     * ausgelöst, damit keine unnötige Buslast bzw. alte Zwischenwerte entstehen.
     */
    public function RequestOutputStatus(): bool
    {
        $sendModule = $this->ReadPropertyInteger('SendModule');
        if ($sendModule <= 0 || !IPS_InstanceExists($sendModule)) {
            return false;
        }

        try {
            $result = LCN_RequestStatus($sendModule);
            $this->SendDebug('RequestOutputStatus', sprintf('LCN_RequestStatus über Modul #%d', $sendModule), 0);
            return (bool) $result;
        } catch (Throwable $e) {
            $this->SendDebug('RequestOutputStatus', 'Fehler: ' . $e->getMessage(), 0);
            return false;
        }
    }

    /** Backward-compatible public method name from 0.2.x. */
    public function RequestHardwareStatus(): bool
    {
        return $this->RequestOutputStatus();
    }

    /**
     * Synchronisiert die Modulvariablen aus den nativen LCN-Rückmeldungen.
     *
     * Wichtig:
     * - Der native LCN-Status ist für EIN/AUS maßgeblich, sofern vorhanden.
     * - INTENSITY ist ausschließlich der Helligkeitswert.
     * - Ein verspätetes INTENSITY=0 darf eine gleichzeitig als EIN gemeldete
     *   Leuchte niemals wieder auf AUS setzen.
     */
    public function SyncFeedback(): void
    {
        $intensityID = $this->ReadAttributeInteger('ActiveIntensityVariable');
        $statusID = $this->ReadAttributeInteger('ActiveStatusVariable');

        $levelKnown = false;
        $level = 0;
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
                $this->SendDebug('SyncFeedback', 'INTENSITY nicht lesbar: ' . $e->getMessage(), 0);
            }
        }

        $statusKnown = false;
        $statusOn = false;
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
                $this->SendDebug('SyncFeedback', 'STATUS nicht lesbar: ' . $e->getMessage(), 0);
            }
        }

        if (!$statusKnown && !$levelKnown) {
            $this->WriteAttributeBoolean('FeedbackValid', false);
            return;
        }

        // Bei LCN-Dimmern ist STATUS die verlässliche EIN/AUS-Information.
        // Nur wenn keine STATUS-Variable existiert, wird >0 % als Fallback benutzt.
        $on = $statusKnown ? $statusOn : ($level > 0);

        $this->SetVariableIfChanged('Status', $on);

        if ($this->ReadPropertyBoolean('Dimmable')) {
            if (!$on) {
                // AUS ist eindeutig: Helligkeit in unserer Darstellung = 0 %.
                $this->SetVariableIfChanged('Brightness', 0);
            } elseif ($levelKnown && $level > 0) {
                // Nur einen plausiblen positiven INTENSITY-Wert übernehmen.
                $this->SetVariableIfChanged('Brightness', $level);
                $this->WriteAttributeInteger('LastLevel', $level);
            } else {
                // STATUS=EIN bei INTENSITY=0/noch alt:
                // letzten gültigen Dimmwert beibehalten, niemals AUS vortäuschen.
                $last = $this->ReadAttributeInteger('LastLevel');
                if ($last > 0) {
                    $this->SetVariableIfChanged('Brightness', $last);
                }
            }
        } elseif ($on) {
            $this->WriteAttributeInteger('LastLevel', 100);
        }

        $this->WriteAttributeBoolean('LastOn', $on);
        $this->WriteAttributeBoolean('FeedbackValid', true);
        $this->WriteAttributeInteger('LastFeedbackTimestamp', time());

        $this->SendDebug(
            'SyncFeedback',
            sprintf(
                'STATUS=%s%s · INTENSITY=%s%s · Ergebnis=%s',
                $statusKnown ? ($statusOn ? 'EIN' : 'AUS') : 'n/a',
                $statusID > 0 ? ' #' . $statusID : '',
                $levelKnown ? $level . '%' : 'n/a',
                $intensityID > 0 ? ' #' . $intensityID : '',
                $on ? 'EIN' : 'AUS'
            ),
            0
        );
    }

    /** Actual confirmed level 0..100, or -1 when feedback is unknown. */
    public function GetCurrentLevel(): int
    {
        if (!$this->ReadAttributeBoolean('FeedbackValid')) {
            return -1;
        }

        if (!$this->GetPowerStateInternal()) {
            return 0;
        }

        if ($this->ReadPropertyBoolean('Dimmable')) {
            try {
                return max(0, min(100, (int) $this->GetValue('Brightness')));
            } catch (Throwable) {
                return max(1, $this->ReadAttributeInteger('LastLevel'));
            }
        }

        return 100;
    }

    /** -1 unknown, 0 off, 1 on. */
    public function GetPowerState(): int
    {
        if (!$this->ReadAttributeBoolean('FeedbackValid')) {
            return -1;
        }
        return $this->GetPowerStateInternal() ? 1 : 0;
    }

    public function GetStatusVariableID(): int
    {
        return $this->FindOwnVariable('Status');
    }

    public function GetBrightnessVariableID(): int
    {
        return $this->FindOwnVariable('Brightness');
    }

    /** Backward-compatible getter. */
    public function GetFeedbackVariableID(): int
    {
        $id = $this->ReadAttributeInteger('ActiveIntensityVariable');
        return $id > 0 && IPS_VariableExists($id) ? $id : 0;
    }

    public function IsDimmable(): bool
    {
        return $this->ReadPropertyBoolean('Dimmable');
    }

    public function GetResolvedOutputInstanceID(): int
    {
        return $this->ResolveNativeOutputInstance();
    }

    private function EnsureVariables(): void
    {
        $createdStatus = $this->MaintainVariable('Status', 'Status', 0, '~Switch', 10, true);
        if ($createdStatus) {
            $this->SetValue('Status', false);
        }
        $this->EnableAction('Status');

        $statusID = $this->FindOwnVariable('Status');
        if ($statusID > 0) {
            @IPS_SetIcon($statusID, 'Light');
        }
        @IPS_SetIcon($this->InstanceID, 'Light');

        $dimmable = $this->ReadPropertyBoolean('Dimmable');

        $createdVisible = $this->MaintainVariable('DimmerVisible', 'Dimmen', 0, '~Switch', 20, $dimmable);
        if ($dimmable) {
            if ($createdVisible) {
                $this->SetValue('DimmerVisible', false);
            }
            $this->EnableAction('DimmerVisible');
            $visible = (bool) $this->GetValue('DimmerVisible');

            $createdBrightness = $this->MaintainVariable('Brightness', 'Helligkeit', 1, '~Intensity.100', 30, true);
            if ($createdBrightness) {
                $this->SetValue('Brightness', 0);
            }
            $this->EnableAction('Brightness');
            $this->ApplyBrightnessVisibility($visible);

            $brightnessID = $this->FindOwnVariable('Brightness');
            if ($brightnessID > 0) {
                @IPS_SetIcon($brightnessID, 'Intensity');
            }
        } else {
            $this->MaintainVariable('DimmerVisible', 'Dimmen', 0, '~Switch', 20, false);
            $this->MaintainVariable('Brightness', 'Helligkeit', 1, '~Intensity.100', 30, false);
        }
    }

    private function ApplyBrightnessVisibility(bool $Visible): void
    {
        $brightnessID = $this->FindOwnVariable('Brightness');
        if ($brightnessID > 0) {
            @IPS_SetHidden($brightnessID, !$Visible);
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

    private function GetOutputNumber(): int
    {
        return max(1, min(4, $this->ReadPropertyInteger('OutputNumber')));
    }

    private function ResolveIntensityVariable(): int
    {
        $manual = $this->ReadPropertyInteger('FeedbackVariable');
        if ($manual > 0 && IPS_VariableExists($manual)) {
            $variable = IPS_GetVariable($manual);
            $type = (int) ($variable['VariableType'] ?? -1);
            if (in_array($type, [0, 1, 2], true)) {
                return $manual;
            }
        }

        $outputInstance = $this->ResolveNativeOutputInstance();
        if ($outputInstance <= 0) {
            return 0;
        }

        return $this->FindVariableByIdents($outputInstance, ['Intensity', 'INTENSITY', 'intensity']);
    }

    private function ResolveStatusVariable(): int
    {
        $outputInstance = $this->ResolveNativeOutputInstance();
        if ($outputInstance <= 0) {
            return 0;
        }

        return $this->FindVariableByIdents($outputInstance, ['Status', 'STATUS', 'status']);
    }

    private function ResolveNativeOutputInstance(): int
    {
        $wantedChannel = $this->GetOutputNumber() - 1;
        $sendModule = $this->ReadPropertyInteger('SendModule');
        if ($sendModule <= 0 || !IPS_InstanceExists($sendModule)) {
            return 0;
        }

        // Explicit/manual selection has highest priority. The object-tree position
        // is irrelevant; the native LCN Unit is linked to its LCN Module via the
        // instance ConnectionID, not necessarily as an object-tree child.
        $configured = $this->ReadPropertyInteger('OutputInstance');
        if ($configured > 0 && $this->IsMatchingLCNOutputUnit($configured, $wantedChannel, $sendModule)) {
            return $configured;
        }

        // Native LCN output instances are often sorted into categories by the LCN
        // configurator and are therefore not descendants of the LCN Module in the
        // object tree. Search all native LCN Unit instances and match the real
        // parent connection + Unit/Channel instead.
        try {
            $units = IPS_GetInstanceListByModuleID(self::LCN_UNIT_MODULE_ID);
        } catch (Throwable $e) {
            $this->SendDebug('ResolveNativeOutputInstance', 'LCN-Unit-Liste nicht lesbar: ' . $e->getMessage(), 0);
            return 0;
        }

        foreach ($units as $instanceID) {
            if ($this->IsMatchingLCNOutputUnit((int) $instanceID, $wantedChannel, $sendModule)) {
                return (int) $instanceID;
            }
        }

        return 0;
    }

    private function IsMatchingLCNOutputUnit(int $InstanceID, int $WantedChannel, int $SendModule): bool
    {
        if ($InstanceID <= 0 || !IPS_InstanceExists($InstanceID)) {
            return false;
        }

        try {
            $instance = IPS_GetInstance($InstanceID);
            $moduleID = strtoupper((string) ($instance['ModuleInfo']['ModuleID'] ?? ''));
            if ($moduleID !== self::LCN_UNIT_MODULE_ID) {
                return false;
            }

            $connectionID = (int) ($instance['ConnectionID'] ?? 0);
            if ($connectionID !== $SendModule) {
                return false;
            }

            $unit = (int) IPS_GetProperty($InstanceID, 'Unit');
            $channel = (int) IPS_GetProperty($InstanceID, 'Channel');
            return $unit === 0 && $channel === $WantedChannel;
        } catch (Throwable) {
            return false;
        }
    }

    private function FindVariableByIdents(int $ParentID, array $Idents): int
    {
        foreach ($Idents as $ident) {
            $id = @IPS_GetObjectIDByIdent($ident, $ParentID);
            if (is_int($id) && $id > 0 && IPS_VariableExists($id)) {
                return $id;
            }
        }

        // Defensive fallback for older/localized Symcon installations: native LCN
        // output variables have historically been shown as "Intensität" while the
        // canonical ident is "Intensity". Do not pick an arbitrary numeric child;
        // only accept an unmistakable name/profile match.
        foreach (IPS_GetChildrenIDs($ParentID) as $childID) {
            if (!IPS_VariableExists($childID)) {
                continue;
            }
            $object = IPS_GetObject($childID);
            $variable = IPS_GetVariable($childID);
            $haystack = strtolower(
                (string) ($object['ObjectName'] ?? '') . ' ' .
                (string) ($object['ObjectIdent'] ?? '') . ' ' .
                (string) ($variable['VariableProfile'] ?? '') . ' ' .
                (string) ($variable['VariableCustomProfile'] ?? '')
            );

            foreach ($Idents as $ident) {
                $needle = strtolower((string) $ident);
                if ($needle === 'intensity' && (str_contains($haystack, 'intensität') || str_contains($haystack, 'intensity'))) {
                    return (int) $childID;
                }
                if ($needle === 'status' && preg_match('/(^|\s)status($|\s)/u', $haystack) === 1) {
                    return (int) $childID;
                }
            }
        }

        return 0;
    }

    private function FindOwnVariable(string $Ident): int
    {
        $id = @IPS_GetObjectIDByIdent($Ident, $this->InstanceID);
        return is_int($id) && $id > 0 && IPS_VariableExists($id) ? $id : 0;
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
        $id = $this->FindOwnVariable($Ident);
        if ($id <= 0) {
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
        $summary = sprintf(
            '%s%d · Ausgang %d%s',
            $this->NormalizeTable($this->ReadPropertyString('Table')),
            $this->ReadPropertyInteger('Key'),
            $this->GetOutputNumber(),
            $this->ReadPropertyBoolean('Dimmable') ? ' · dimmbar' : ''
        );

        if ($StatusVariable > 0) {
            $summary .= ' · STATUS #' . $StatusVariable;
        }
        if ($IntensityVariable > 0) {
            $summary .= ' · INTENSITY #' . $IntensityVariable;
        }
        $this->SetSummary($summary);
    }

    private function UpdateModuleStatus(int $SendModule, int $IntensityVariable, int $StatusVariable): void
    {
        if ($SendModule <= 0 || !IPS_InstanceExists($SendModule)) {
            $this->SetStatus(self::STATUS_INACTIVE);
            return;
        }

        if ($IntensityVariable <= 0 && $StatusVariable <= 0) {
            $this->SetStatus(self::STATUS_NO_FEEDBACK);
            return;
        }

        $this->SetStatus(self::STATUS_ACTIVE);
    }

    private function DetachFeedbackMessages(): void
    {
        $ids = array_unique([
            $this->ReadAttributeInteger('ActiveFeedbackVariable'),
            $this->ReadAttributeInteger('ActiveIntensityVariable'),
            $this->ReadAttributeInteger('ActiveStatusVariable')
        ]);

        foreach ($ids as $id) {
            if ($id <= 0) {
                continue;
            }
            try {
                $this->UnregisterMessage($id, self::MSG_VARIABLE_UPDATE);
            } catch (Throwable) {
                // Already removed.
            }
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
                // Already removed.
            }
        }
    }
}
