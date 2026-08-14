<?php

declare(strict_types=1);

class LCNLight extends IPSModuleStrict
{
    private const STATUS_ACTIVE = 102;
    private const STATUS_INACTIVE = 104;
    private const STATUS_NO_FEEDBACK = 201;
    private const STATUS_INVALID_FEEDBACK = 202;

    private const MSG_VARIABLE_UPDATE = 10603; // VM_UPDATE

    // Exactly one LCNLight instance acts as polling master. This is a fallback for
    // installations where external GT8/LCN changes are not pushed into Symcon.
    private const MODULE_ID = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
    private const EXTERNAL_STATUS_POLL_MS = 3000;
    private const POLL_REQUEST_GAP_MS = 35;
    private const POLL_SETTLE_MS = 250;

    // Native IP-Symcon LCN instances.
    private const LCN_UNIT_MODULE_ID = '{2D871359-14D8-493F-9B01-26432E3A710F}';
    private const LCN_MODULE_MODULE_ID = '{0E31FED6-E465-4621-95D4-AAF2683C41EC}';

    // Aktortypen. Bestehende Instanzen bleiben standardmäßig im Ausgangsmodus.
    private const CONTROL_TYPE_OUTPUT = 0;
    private const CONTROL_TYPE_RELAY = 1;

    // Dimmkennlinien / Leuchtmittel
    private const LIGHT_TYPE_230V_LED_SPOT = 0;
    private const LIGHT_TYPE_AO1R = 1;
    private const LED_SPOT_MIN_OUTPUT = 30;

    public function Create(): void
    {
        parent::Create();

        // Timer is registered on every instance, but only the elected master performs
        // bus requests. This keeps the fallback update-safe and avoids N× polling.
        $this->RegisterTimer('ExternalStatusPoll', 0, 'LCL_PollExternalStatus($_IPS[\'TARGET\']);');

        $this->RegisterPropertyInteger('SendModule', 0);
        $this->RegisterPropertyString('Table', 'A');
        $this->RegisterPropertyInteger('Key', 1);
        $this->RegisterPropertyInteger('ControlType', self::CONTROL_TYPE_OUTPUT);
        $this->RegisterPropertyInteger('OutputNumber', 1);
        $this->RegisterPropertyBoolean('Dimmable', false);
        // 0 = 230-V-LED-Spot direkt am elektronischen LCN-Ausgang,
        // 1 = LED-Panel/EVG über LCN-AO1R (linear 0..100 %).
        $this->RegisterPropertyInteger('LightType', self::LIGHT_TYPE_230V_LED_SPOT);

        // FeedbackVariable is deliberately the authoritative feedback source in 0.4.x.
        // It must point to the native LCN output variable "Intensity".
        $this->RegisterPropertyInteger('FeedbackVariable', 0);
        // Relaismodus: native boolesche Statusvariable der LCN-Relaisinstanz.
        $this->RegisterPropertyInteger('RelayFeedbackVariable', 0);

        // Legacy 0.1-0.3 property. Kept only so existing instances migrate cleanly.
        $this->RegisterPropertyInteger('OutputInstance', 0);

        $this->RegisterAttributeInteger('ActiveFeedbackVariable', 0);
        $this->RegisterAttributeInteger('ActiveIntensityVariable', 0);
        $this->RegisterAttributeInteger('ActiveStatusVariable', 0);
        $this->RegisterAttributeInteger('ActiveRelayVariable', 0);
        $this->RegisterAttributeBoolean('FeedbackValid', false);
        $this->RegisterAttributeInteger('LastLevel', 0);
        $this->RegisterAttributeBoolean('LastOn', false);
        $this->RegisterAttributeInteger('LastFeedbackTimestamp', 0);
        // Letzter tatsächlich aus der nativen LCN-Intensity gelesener Rohwert.
        // Dient zur sicheren Erkennung externer GT8/LCN-Änderungen ohne Annahmen
        // über den undokumentierten Inhalt von MessageSink-$Data.
        $this->RegisterAttributeInteger('LastNativeIntensity', -1);
        $this->RegisterAttributeInteger('LastNativeStatus', -1);
        $this->RegisterAttributeInteger('LastNativeRelayState', -1);

        $this->EnsureVariables();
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

        if (!property_exists($data->configuration, 'ControlType')) {
            // Sicherheitswichtig: alle bestehenden Instanzen bleiben exakt im bisherigen Ausgangsmodus.
            $data->configuration->ControlType = self::CONTROL_TYPE_OUTPUT;
            $changed = true;
        }
        if (!property_exists($data->configuration, 'OutputNumber')) {
            $data->configuration->OutputNumber = 1;
            $changed = true;
        }
        if (!property_exists($data->configuration, 'FeedbackVariable')) {
            $data->configuration->FeedbackVariable = 0;
            $changed = true;
        }
        if (!property_exists($data->configuration, 'RelayFeedbackVariable')) {
            $data->configuration->RelayFeedbackVariable = 0;
            $changed = true;
        }
        // Existing dimmable 0.4.x installations used the Wohnzimmer-style direct
        // 230-V LED spots. Preserve that behaviour as the migration default.
        if (!property_exists($data->configuration, 'LightType')) {
            $data->configuration->LightType = self::LIGHT_TYPE_230V_LED_SPOT;
            $changed = true;
        }
        if (!property_exists($data->configuration, 'OutputInstance')) {
            $data->configuration->OutputInstance = 0;
            $changed = true;
        }

        // If an older instance already had a native LCN output instance selected,
        // migrate its exact Intensity child to the new explicit feedback property.
        $feedback = (int) ($data->configuration->FeedbackVariable ?? 0);
        $legacyOutput = (int) ($data->configuration->OutputInstance ?? 0);
        if ($feedback <= 0 && $legacyOutput > 0 && IPS_InstanceExists($legacyOutput)) {
            $candidate = $this->FindNativeIntensityChild($legacyOutput);
            if ($candidate > 0) {
                $data->configuration->FeedbackVariable = $candidate;
                $changed = true;
            }
        }

        $defaults = [
            'ActiveFeedbackVariable' => 0,
            'ActiveIntensityVariable' => 0,
            'ActiveStatusVariable' => 0,
            'ActiveRelayVariable' => 0,
            'FeedbackValid' => false,
            'LastLevel' => 0,
            'LastOn' => false,
            'LastFeedbackTimestamp' => 0,
            'LastNativeIntensity' => -1,
            'LastNativeStatus' => -1,
            'LastNativeRelayState' => -1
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
        $this->EnsureVariables();
        $this->DetachFeedbackMessages();
        $this->ResetReferences();

        $sendModule = $this->ReadPropertyInteger('SendModule');
        if ($sendModule > 0 && IPS_InstanceExists($sendModule)) {
            $this->RegisterReference($sendModule);
        }

        $controlType = $this->GetControlType();
        $configuredFeedback = 0;
        $resolvedFeedback = 0;
        $statusVariable = 0;

        if ($controlType === self::CONTROL_TYPE_RELAY) {
            // Relaismodus: nur die explizit gewählte native Relais-Statusvariable verwenden.
            // Keine Ausgangs-/Intensity-Abhängigkeit und keine automatische globale Suche.
            $configuredFeedback = $this->ReadPropertyInteger('RelayFeedbackVariable');
            if ($configuredFeedback > 0 && IPS_VariableExists($configuredFeedback)) {
                $this->RegisterReference($configuredFeedback);
            }

            $relayVariable = $this->ResolveRelayStatusVariable();
            if ($relayVariable > 0) {
                $this->RegisterReference($relayVariable);
                $this->RegisterMessage($relayVariable, self::MSG_VARIABLE_UPDATE);
                $this->WriteAttributeInteger('ActiveRelayVariable', $relayVariable);
                $resolvedFeedback = $relayVariable;
            }

            // Ausgangs-Rückmeldungen in diesem Modus ausdrücklich deaktivieren.
            $this->WriteAttributeInteger('ActiveFeedbackVariable', 0);
            $this->WriteAttributeInteger('ActiveIntensityVariable', 0);
            $this->WriteAttributeInteger('ActiveStatusVariable', 0);
        } else {
            // Bestehender Ausgangsmodus bleibt unverändert.
            $configuredFeedback = $this->ReadPropertyInteger('FeedbackVariable');
            if ($configuredFeedback > 0 && IPS_VariableExists($configuredFeedback)) {
                $this->RegisterReference($configuredFeedback);
            }

            $legacyOutput = $this->ReadPropertyInteger('OutputInstance');
            if ($legacyOutput > 0 && IPS_InstanceExists($legacyOutput)) {
                $this->RegisterReference($legacyOutput);
            }

            $intensityVariable = $this->ResolveIntensityVariable();
            if ($intensityVariable > 0) {
                $this->RegisterReference($intensityVariable);
                $this->RegisterMessage($intensityVariable, self::MSG_VARIABLE_UPDATE);
                $this->WriteAttributeInteger('ActiveFeedbackVariable', $intensityVariable);
                $this->WriteAttributeInteger('ActiveIntensityVariable', $intensityVariable);
                $resolvedFeedback = $intensityVariable;
            }

            // Native Status-Variable ausschließlich als exaktes Geschwister der gewählten Intensity.
            $statusVariable = $this->ResolveNativeStatusVariable($intensityVariable);
            if ($statusVariable > 0) {
                $this->RegisterReference($statusVariable);
                $this->RegisterMessage($statusVariable, self::MSG_VARIABLE_UPDATE);
                $this->WriteAttributeInteger('ActiveStatusVariable', $statusVariable);
            } else {
                $this->WriteAttributeInteger('ActiveStatusVariable', 0);
            }
            $this->WriteAttributeInteger('ActiveRelayVariable', 0);
        }

        $this->UpdateSummary($resolvedFeedback, $statusVariable);
        $this->UpdateModuleStatus($sendModule, $configuredFeedback, $resolvedFeedback);

        // All instances keep the timer alive; PollExternalStatus() elects exactly one
        // active master dynamically. If the master is deleted, the next-lowest light
        // automatically takes over on the next timer tick.
        $this->SetTimerInterval('ExternalStatusPoll', self::EXTERNAL_STATUS_POLL_MS);

        // On Apply, adopt an existing real LCN value once. Afterwards only actual
        // value CHANGES (VM_UPDATE Data[1] = true) may overwrite our local state.
        // This prevents repeated unchanged/stale 0 reports from undoing a command.
        if ($resolvedFeedback > 0) {
            $this->SyncFeedback();
        } else {
            $this->WriteAttributeBoolean('FeedbackValid', false);
            $this->WriteAttributeInteger('LastNativeIntensity', -1);
            $this->WriteAttributeInteger('LastNativeStatus', -1);
            $this->WriteAttributeInteger('LastNativeRelayState', -1);
        }
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message !== self::MSG_VARIABLE_UPDATE) {
            return;
        }

        $intensityID = $this->ReadAttributeInteger('ActiveIntensityVariable');
        $statusID = $this->ReadAttributeInteger('ActiveStatusVariable');
        $relayID = $this->ReadAttributeInteger('ActiveRelayVariable');
        if ($SenderID !== $intensityID && $SenderID !== $statusID && $SenderID !== $relayID) {
            return;
        }

        // $Data wird absichtlich nicht interpretiert. Bei jeder nativen LCN-Aktualisierung
        // den realen aktuellen Wert direkt aus Symcon lesen. Das gilt auch für externe
        // GT8-Befehle auf SR6/R6H/R2H-Relais.
        $this->SyncFeedback();
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'Status':
                $this->SetPowerFromVisualization((bool) $Value);
                break;

            case 'DimmerVisible':
                if (!$this->IsDimmable()) {
                    return;
                }
                $visible = (bool) $Value;
                $this->SetValue('DimmerVisible', $visible);
                $this->ApplyBrightnessVisibility($visible);
                $this->PublishVisualizationState();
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
     * Direct visualization action. EIN/AUS remains a single LCN short key.
     * On successful transmission the local Symcon variable is updated immediately
     * so the native visualization does not fall back after its action timeout.
     */
    public function SetPowerFromVisualization(bool $State): bool
    {
        $current = $this->GetLocalPowerState();
        if ($current === $State) {
            return true;
        }

        if (!$this->SendShortKey()) {
            return false;
        }

        $this->ApplyLocalPowerState($State);
        return true;
    }

    /** Sends exactly one configured short key and mirrors the expected toggle locally. */
    public function Toggle(): bool
    {
        if (!$this->SendShortKey()) {
            return false;
        }

        $this->ApplyLocalPowerState(!$this->GetLocalPowerState());
        return true;
    }

    /**
     * Defined group action. Unknown states are never blindly toggled. If the state
     * is known and differs, the same normal LCN memory key is used; never 100%.
     */
    public function SetPower(bool $State): bool
    {
        $current = $this->GetPowerState();
        if ($current < 0) {
            $this->SendDebug('SetPower', 'Rückmeldung unbekannt; Gruppenbefehl wird nicht blind getoggelt.', 0);
            return false;
        }

        if (($current === 1) === $State) {
            return true;
        }

        if (!$this->SendShortKey()) {
            return false;
        }

        $this->ApplyLocalPowerState($State);
        return true;
    }

    /**
     * Set a dimmable output once to 0..100% via raw PCK. No ramp parameter exists
     * in this module and no setpoint is enforced afterwards. The local Symcon value
     * is mirrored immediately; any later real Intensity CHANGE from LCN overrides it.
     */
    public function SetLevel(int $Level): bool
    {
        if (!$this->IsDimmable()) {
            $this->SendDebug('SetLevel', 'Abgewiesen: Leuchte ist nicht als dimmbarer LCN-Ausgang konfiguriert.', 0);
            return false;
        }

        $sendModule = $this->ReadPropertyInteger('SendModule');
        if ($sendModule <= 0 || !IPS_InstanceExists($sendModule)) {
            $this->SendDebug('SetLevel', 'Ungültiges LCN-Sendemodul.', 0);
            return false;
        }

        $output = $this->GetOutputNumber();
        $visualLevel = max(0, min(100, $Level));
        $lcnLevel = $this->MapVisualToLCNLevel($visualLevel);
        $function = 'A' . $output;
        $data = sprintf('DI%03d000', $lcnLevel);

        try {
            $result = (bool) LCN_SendCommand($sendModule, $function, $data);
            $this->SendDebug(
                'SetLevel',
                sprintf(
                    'Visu %d %% -> LCN %d %% (%s), PCK %s%s über #%d',
                    $visualLevel,
                    $lcnLevel,
                    $this->GetLightTypeLabel(),
                    $function,
                    $data,
                    $sendModule
                ),
                0
            );
            if (!$result) {
                return false;
            }

            // Mirror the *visual* value immediately. For 230-V LED spots, visual
            // 0 % means the lowest usable dim level (LCN 30 %), not OFF. OFF is
            // still controlled exclusively by the Status/Memory short command.
            $this->ApplyLocalDimmingState($visualLevel, $lcnLevel);
            return true;
        } catch (Throwable $e) {
            $this->SendDebug('SetLevel', 'LCN_SendCommand fehlgeschlagen: ' . $e->getMessage(), 0);
            return false;
        }
    }

    /**
     * Bus-protected fallback for external GT8/LCN changes.
     *
     * PCHK is normally able to deliver output status changes automatically. In this
     * installation the native Intensity variables do not reliably change after an
     * external GT8 command, so one elected LCNLight instance periodically requests
     * the status of every *unique* LCN module used by LCNLight instances. Afterwards
     * every light re-reads its explicitly selected native Intensity variable.
     *
     * No additional Symcon variables are created. Multiple lights on the same LCN
     * module cause only one LCN_RequestStatus() request per polling cycle.
     */
    public function PollExternalStatus(): void
    {
        if (!$this->IsPollingMaster()) {
            return;
        }

        $lightIDs = $this->GetConfiguredLightInstanceIDs();
        if ($lightIDs === []) {
            return;
        }

        $statusModules = [];
        foreach ($lightIDs as $lightID) {
            try {
                $controlType = (int) IPS_GetProperty($lightID, 'ControlType');
                if ($controlType === self::CONTROL_TYPE_RELAY) {
                    $relayVariable = (int) IPS_GetProperty($lightID, 'RelayFeedbackVariable');
                    $statusModule = $this->GetRelayActorModuleID($relayVariable);
                } else {
                    $statusModule = (int) IPS_GetProperty($lightID, 'SendModule');
                }
            } catch (Throwable) {
                $statusModule = 0;
            }
            if ($statusModule > 0 && IPS_InstanceExists($statusModule)) {
                $statusModules[$statusModule] = true;
            }
        }

        foreach (array_keys($statusModules) as $statusModule) {
            try {
                LCN_RequestStatus((int) $statusModule);
                $this->SendDebug('ExternalStatusPoll', sprintf('Statusabfrage LCN-Aktormodul #%d', $statusModule), 0);
            } catch (Throwable $e) {
                $this->SendDebug('ExternalStatusPoll', sprintf('LCN-Aktormodul #%d: %s', $statusModule, $e->getMessage()), 0);
            }

            if (count($statusModules) > 1 && function_exists('IPS_Sleep')) {
                IPS_Sleep(self::POLL_REQUEST_GAP_MS);
            }
        }

        // Give PCHK/Symcon a short moment to process the requested replies. MessageSink
        // remains the fastest path; this explicit re-read is the fallback if no
        // VM_UPDATE reaches the custom module.
        if (function_exists('IPS_Sleep')) {
            IPS_Sleep(self::POLL_SETTLE_MS);
        }

        foreach ($lightIDs as $lightID) {
            try {
                if ($lightID === $this->InstanceID) {
                    $this->SyncFeedback();
                } elseif (function_exists('LCL_SyncFeedback')) {
                    LCL_SyncFeedback($lightID);
                }
            } catch (Throwable $e) {
                $this->SendDebug('ExternalStatusPoll', sprintf('Sync #%d: %s', $lightID, $e->getMessage()), 0);
            }
        }
    }

    private function IsPollingMaster(): bool
    {
        $ids = $this->GetConfiguredLightInstanceIDs();
        if ($ids === []) {
            return false;
        }
        sort($ids, SORT_NUMERIC);
        return (int) $ids[0] === $this->InstanceID;
    }

    /** @return int[] */
    private function GetConfiguredLightInstanceIDs(): array
    {
        try {
            $ids = IPS_GetInstanceListByModuleID(self::MODULE_ID);
        } catch (Throwable) {
            return [];
        }

        $result = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id <= 0 || !IPS_InstanceExists($id)) {
                continue;
            }

            try {
                $sendModule = (int) IPS_GetProperty($id, 'SendModule');
                $controlType = (int) IPS_GetProperty($id, 'ControlType');
                $feedback = $controlType === self::CONTROL_TYPE_RELAY
                    ? (int) IPS_GetProperty($id, 'RelayFeedbackVariable')
                    : (int) IPS_GetProperty($id, 'FeedbackVariable');
            } catch (Throwable) {
                continue;
            }

            if ($sendModule > 0 && IPS_InstanceExists($sendModule) && $feedback > 0 && IPS_VariableExists($feedback)) {
                $result[] = $id;
            }
        }
        return array_values(array_unique($result));
    }

    /** Manual diagnostic query for the module that actually owns the feedback. */
    public function RequestOutputStatus(): bool
    {
        $statusModule = $this->GetControlType() === self::CONTROL_TYPE_RELAY
            ? $this->GetRelayActorModuleID()
            : $this->ReadPropertyInteger('SendModule');

        if ($statusModule <= 0 || !IPS_InstanceExists($statusModule)) {
            return false;
        }

        try {
            $result = LCN_RequestStatus($statusModule);
            $this->SendDebug('RequestOutputStatus', sprintf('LCN_RequestStatus über Aktormodul #%d', $statusModule), 0);
            return (bool) $result;
        } catch (Throwable $e) {
            $this->SendDebug('RequestOutputStatus', 'Fehler: ' . $e->getMessage(), 0);
            return false;
        }
    }

    public function RequestHardwareStatus(): bool
    {
        return $this->RequestOutputStatus();
    }

    /** Read the selected native Intensity variable and copy it to the module state. */
    public function SyncFeedback(): void
    {
        if ($this->GetControlType() === self::CONTROL_TYPE_RELAY) {
            $relayID = $this->ReadAttributeInteger('ActiveRelayVariable');
            if ($relayID <= 0 || !IPS_VariableExists($relayID)) {
                $this->WriteAttributeBoolean('FeedbackValid', false);
                return;
            }

            try {
                $relayState = (bool) GetValue($relayID);
                $info = IPS_GetVariable($relayID);
                $updated = (int) ($info['VariableUpdated'] ?? 0);
                $watermark = $this->ReadAttributeInteger('LastFeedbackTimestamp');

                // Rückmeldungen, die sicher älter als der letzte eigene Tastendruck sind,
                // dürfen den lokal gespiegelten Zustand nicht zurücksetzen.
                if ($updated > 0 && $watermark > 0 && $updated < $watermark) {
                    return;
                }

                $raw = $relayState ? 1 : 0;
                if ($this->ReadAttributeInteger('LastNativeRelayState') === $raw) {
                    // Unveränderte Status-Wiederholungen ignorieren. Ein echter externer
                    // GT8-Umschaltvorgang ändert den booleschen Relaiswert und wird übernommen.
                    return;
                }

                $this->SetVariableIfChanged('Status', $relayState);
                $this->WriteAttributeBoolean('LastOn', $relayState);
                $this->WriteAttributeBoolean('FeedbackValid', true);
                $this->WriteAttributeInteger('LastFeedbackTimestamp', $updated > 0 ? $updated : time());
                $this->WriteAttributeInteger('LastNativeRelayState', $raw);
                $this->PublishVisualizationState();
                $this->SendDebug('RelayFeedback', sprintf('LCN Relais STATUS=%s', $relayState ? 'EIN' : 'AUS'), 0);
            } catch (Throwable $e) {
                $this->WriteAttributeBoolean('FeedbackValid', false);
                $this->SendDebug('SyncFeedback', 'Native LCN-Relaisrückmeldung nicht lesbar: ' . $e->getMessage(), 0);
            }
            return;
        }

        $intensityID = $this->ReadAttributeInteger('ActiveIntensityVariable');
        if ($intensityID <= 0 || !IPS_VariableExists($intensityID)) {
            $this->WriteAttributeBoolean('FeedbackValid', false);
            return;
        }

        $statusID = $this->ReadAttributeInteger('ActiveStatusVariable');
        $hasStatus = $statusID > 0 && IPS_VariableExists($statusID);

        try {
            $lcnLevel = $this->NormalizeLevel(GetValue($intensityID));
            $intensityInfo = IPS_GetVariable($intensityID);
            $intensityUpdated = (int) ($intensityInfo['VariableUpdated'] ?? 0);

            $statusValue = false;
            $statusUpdated = 0;
            if ($hasStatus) {
                $statusValue = (bool) GetValue($statusID);
                $statusInfo = IPS_GetVariable($statusID);
                $statusUpdated = (int) ($statusInfo['VariableUpdated'] ?? 0);
            }

            $latestUpdated = max($intensityUpdated, $statusUpdated);
            $watermark = $this->ReadAttributeInteger('LastFeedbackTimestamp');

            // A local Symcon command mirrors its expected state immediately and sets
            // LastFeedbackTimestamp. Native values older than that command are stale
            // and must not undo the local state a few seconds later. As soon as LCN
            // supplies a newer update (including an external GT8 command), it wins.
            if ($latestUpdated > 0 && $watermark > 0 && $latestUpdated < $watermark) {
                $this->SendDebug(
                    'Feedback',
                    sprintf('Veraltete native Rückmeldung ignoriert (native=%d, watermark=%d).', $latestUpdated, $watermark),
                    0
                );
                return;
            }

            // Exact native Status is the preferred EIN/AUS source. If Status and
            // Intensity arrive at different times, the newer source wins. On equal
            // timestamps an active Status OR a positive Intensity means EIN.
            if ($hasStatus) {
                if ($statusUpdated > $intensityUpdated) {
                    $on = $statusValue;
                } elseif ($intensityUpdated > $statusUpdated) {
                    $on = $this->IsLCNLevelEffectivelyOn($lcnLevel);
                } else {
                    $on = $statusValue || $this->IsLCNLevelEffectivelyOn($lcnLevel);
                }
            } else {
                $on = $this->IsLCNLevelEffectivelyOn($lcnLevel);
            }

            // Do not let a repeated, unchanged native state overwrite the optimistic
            // local state after a Symcon command. This was the original 5-second
            // fallback problem. A real GT8/LCN change modifies Status and/or Intensity
            // and therefore changes this raw pair immediately.
            $rawStatus = $hasStatus ? ($statusValue ? 1 : 0) : -1;
            $lastNativeIntensity = $this->ReadAttributeInteger('LastNativeIntensity');
            $lastNativeStatus = $this->ReadAttributeInteger('LastNativeStatus');
            if ($lastNativeIntensity === $lcnLevel && $lastNativeStatus === $rawStatus) {
                $this->SendDebug(
                    'Feedback',
                    sprintf('Native Rückmeldung unverändert (STATUS=%d, INTENSITY=%d%%) - ignoriert.', $rawStatus, $lcnLevel),
                    0
                );
                return;
            }

            $this->ApplyCombinedFeedback($on, $lcnLevel, $latestUpdated > 0 ? $latestUpdated : time());
            $this->WriteAttributeInteger('LastNativeIntensity', $lcnLevel);
            $this->WriteAttributeInteger('LastNativeStatus', $rawStatus);
        } catch (Throwable $e) {
            $this->WriteAttributeBoolean('FeedbackValid', false);
            $this->SendDebug('SyncFeedback', 'Native LCN-Rückmeldung nicht lesbar: ' . $e->getMessage(), 0);
        }
    }

    public function GetCurrentLevel(): int
    {
        if (!$this->ReadAttributeBoolean('FeedbackValid')) {
            return -1;
        }

        if (!$this->GetLocalPowerState()) {
            return 0;
        }

        if ($this->IsDimmable()) {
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
        return $this->GetLocalPowerState() ? 1 : 0;
    }

    public function GetStatusVariableID(): int
    {
        return $this->FindOwnVariable('Status');
    }

    public function GetBrightnessVariableID(): int
    {
        return $this->FindOwnVariable('Brightness');
    }

    public function GetFeedbackVariableID(): int
    {
        $id = $this->GetControlType() === self::CONTROL_TYPE_RELAY
            ? $this->ReadAttributeInteger('ActiveRelayVariable')
            : $this->ReadAttributeInteger('ActiveIntensityVariable');
        return $id > 0 && IPS_VariableExists($id) ? $id : 0;
    }

    public function IsDimmable(): bool
    {
        return $this->GetControlType() === self::CONTROL_TYPE_OUTPUT && $this->ReadPropertyBoolean('Dimmable');
    }

    /**
     * Native-looking Symcon HTML-SDK tile. The instance title is deliberately not
     * rendered here because Symcon itself already shows it in the tile header.
     * This avoids the duplicate/overlapping instance name seen in early versions.
     */
    public function GetVisualizationTile(): string
    {
        $html = @file_get_contents(__DIR__ . '/module.html');
        if ($html === false) {
            return '<div>LCN Licht: module.html konnte nicht geladen werden.</div>';
        }

        $initial = json_encode(
            $this->BuildVisualizationState(),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        if ($initial === false) {
            $initial = '{}';
        }

        return str_replace('%%INITIAL_DATA%%', $initial, $html);
    }

    public function GetResolvedOutputInstanceID(): int
    {
        $id = $this->GetFeedbackVariableID();
        if ($id <= 0) {
            return 0;
        }
        $object = IPS_GetObject($id);
        $parentID = (int) ($object['ParentID'] ?? 0);
        return $parentID > 0 && IPS_InstanceExists($parentID) ? $parentID : 0;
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

        $dimmable = $this->IsDimmable();

        $createdVisible = $this->MaintainVariable('DimmerVisible', 'Dimmen', 0, '~Switch', 20, $dimmable);
        if ($dimmable) {
            if ($createdVisible) {
                $this->SetValue('DimmerVisible', false);
            }
            $this->EnableAction('DimmerVisible');
            $visible = (bool) $this->GetValue('DimmerVisible');

            // Eigene Slider-Darstellung ohne Usage=Intensität. Dadurch qualifiziert sich
            // die Instanz nicht mehr automatisch für die native Sammeldarstellung "Licht".
            // Diese würde zusätzliche Bedienelemente wie unseren 100-%-Button ausblenden.
            // Der Wert und die Variablenaktion bleiben unverändert 0..100 %.
            $brightnessPresentation = [
                'PRESENTATION' => '{6B9CAEEC-5958-C223-30F7-BD36569FC57A}', // Slider
                'MIN'          => 0,
                'MAX'          => 100,
                'STEP_SIZE'    => 1,
                'USAGE_TYPE'   => 5, // Keine zusammengefasste Verwendung
                'SUFFIX'       => ' %',
                'PERCENTAGE'   => true,
                'ICON'         => 'Intensity'
            ];
            $createdBrightness = $this->MaintainVariable('Brightness', 'Helligkeit', 1, $brightnessPresentation, 30, true);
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

    private function ApplyLocalPowerState(bool $State): void
    {
        $this->WriteAttributeInteger('LastFeedbackTimestamp', time());
        $this->SetVariableIfChanged('Status', $State);

        if ($this->IsDimmable()) {
            if (!$State) {
                $current = $this->FindOwnVariable('Brightness') > 0 ? (int) $this->GetValue('Brightness') : 0;
                if ($current > 0) {
                    $this->WriteAttributeInteger('LastLevel', $current);
                }
                $this->SetVariableIfChanged('Brightness', 0);
            } else {
                $last = $this->ReadAttributeInteger('LastLevel');
                if ($last > 0) {
                    $this->SetVariableIfChanged('Brightness', $last);
                }
            }
        }

        $this->WriteAttributeBoolean('LastOn', $State);
        $this->WriteAttributeBoolean('FeedbackValid', true);
        $this->PublishVisualizationState();
    }

    private function ApplyCombinedFeedback(bool $On, int $LCNLevel, int $Timestamp): void
    {
        $lcnLevel = max(0, min(100, $LCNLevel));
        $visualLevel = $this->MapLCNToVisualLevel($lcnLevel);

        $this->SetVariableIfChanged('Status', $On);
        if ($this->IsDimmable()) {
            if (!$On) {
                $this->SetVariableIfChanged('Brightness', 0);
            } elseif ($this->IsLCNLevelEffectivelyOn($lcnLevel)) {
                // A real usable intensity is available: update the slider.
                $this->SetVariableIfChanged('Brightness', $visualLevel);
                $this->WriteAttributeInteger('LastLevel', $visualLevel);
            }
            // If native Status says EIN while Intensity is still 0/stale, keep the
            // last displayed brightness instead of falsely forcing it to 0.
        }

        $this->WriteAttributeBoolean('LastOn', $On);
        $this->WriteAttributeBoolean('FeedbackValid', true);
        $this->WriteAttributeInteger('LastFeedbackTimestamp', $Timestamp > 0 ? $Timestamp : time());

        $this->SendDebug(
            'Feedback',
            sprintf(
                'Native LCN: STATUS=%s, INTENSITY=%d%% -> %s / Visu=%d%%',
                $this->ReadAttributeInteger('ActiveStatusVariable') > 0 ? 'verwendet' : 'nicht vorhanden',
                $lcnLevel,
                $On ? 'EIN' : 'AUS',
                $visualLevel
            ),
            0
        );
        $this->PublishVisualizationState();
    }

    private function ApplyFeedbackLevel(int $Level, int $Timestamp): void
    {
        $lcnLevel = max(0, min(100, $Level));
        $visualLevel = $this->MapLCNToVisualLevel($lcnLevel);
        $on = $this->IsLCNLevelEffectivelyOn($lcnLevel);

        $this->SetVariableIfChanged('Status', $on);
        if ($this->IsDimmable()) {
            $this->SetVariableIfChanged('Brightness', $visualLevel);
        }

        // Remember the visual level whenever the lamp is actually on. For the
        // 230-V spot curve, visual 0 % is a valid minimum brightness (LCN 30 %).
        if ($on) {
            $this->WriteAttributeInteger('LastLevel', $visualLevel);
        }
        $this->WriteAttributeBoolean('LastOn', $on);
        $this->WriteAttributeBoolean('FeedbackValid', true);
        $this->WriteAttributeInteger('LastFeedbackTimestamp', $Timestamp > 0 ? $Timestamp : time());

        $this->SendDebug(
            'Feedback',
            sprintf(
                'LCN INTENSITY=%d%% -> Visu=%d%% -> %s (%s)',
                $lcnLevel,
                $visualLevel,
                $on ? 'EIN' : 'AUS',
                $this->GetLightTypeLabel()
            ),
            0
        );
        $this->PublishVisualizationState();
    }

    /**
     * Mirrors a successful dimming command without waiting for feedback.
     * $VisualLevel is always 0..100 in the Symcon UI; $LCNLevel is the mapped
     * physical output value sent to LCN.
     */
    private function ApplyLocalDimmingState(int $VisualLevel, int $LCNLevel): void
    {
        $this->WriteAttributeInteger('LastFeedbackTimestamp', time());
        $visualLevel = max(0, min(100, $VisualLevel));
        $lcnLevel = max(0, min(100, $LCNLevel));
        $on = $this->IsLCNLevelEffectivelyOn($lcnLevel);

        $this->SetVariableIfChanged('Status', $on);
        if ($this->IsDimmable()) {
            $this->SetVariableIfChanged('Brightness', $visualLevel);
        }

        if ($on) {
            $this->WriteAttributeInteger('LastLevel', $visualLevel);
        }
        $this->WriteAttributeBoolean('LastOn', $on);
        $this->WriteAttributeBoolean('FeedbackValid', true);
        $this->PublishVisualizationState();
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


    private function GetLightType(): int
    {
        $type = $this->ReadPropertyInteger('LightType');
        return in_array($type, [self::LIGHT_TYPE_230V_LED_SPOT, self::LIGHT_TYPE_AO1R], true)
            ? $type
            : self::LIGHT_TYPE_230V_LED_SPOT;
    }

    private function GetLightTypeLabel(): string
    {
        return $this->GetLightType() === self::LIGHT_TYPE_AO1R
            ? 'LED-Panel / AO1R 0-10 V'
            : '230-V LED-Spot 30-100 %';
    }

    /**
     * Converts the 0..100 % value shown in Symcon to the physical LCN output.
     *
     * 230-V LED spot:
     *   visual 0 %   -> LCN 30 % (lowest usable illuminated level)
     *   visual 100 % -> LCN 100 %
     *   OFF is deliberately NOT encoded by the slider; use the Status switch.
     *
     * AO1R / 0-10 V:
     *   visual 0..100 % -> LCN 0..100 % linearly.
     */
    private function MapVisualToLCNLevel(int $VisualLevel): int
    {
        $visual = max(0, min(100, $VisualLevel));
        if ($this->GetLightType() === self::LIGHT_TYPE_AO1R) {
            return $visual;
        }

        $range = 100 - self::LED_SPOT_MIN_OUTPUT;
        return self::LED_SPOT_MIN_OUTPUT + (int) round(($visual / 100) * $range);
    }

    /** Converts native LCN Intensity back to the user-facing 0..100 % scale. */
    private function MapLCNToVisualLevel(int $LCNLevel): int
    {
        $lcn = max(0, min(100, $LCNLevel));
        if ($this->GetLightType() === self::LIGHT_TYPE_AO1R) {
            return $lcn;
        }

        // Values below 30 % are below the usable illumination range of the tested
        // 230-V spots. Display them as 0 % instead of exposing an unusable range.
        if ($lcn <= self::LED_SPOT_MIN_OUTPUT) {
            return 0;
        }

        $range = 100 - self::LED_SPOT_MIN_OUTPUT;
        return max(0, min(100, (int) round((($lcn - self::LED_SPOT_MIN_OUTPUT) / $range) * 100)));
    }

    /** Whether the selected lamp type is visibly/effectively on at this LCN value. */
    private function IsLCNLevelEffectivelyOn(int $LCNLevel): bool
    {
        $lcn = max(0, min(100, $LCNLevel));
        if ($this->GetLightType() === self::LIGHT_TYPE_AO1R) {
            return $lcn > 0;
        }

        return $lcn >= self::LED_SPOT_MIN_OUTPUT;
    }

    /**
     * No automatic system-wide search in 0.4.x. The explicitly selected native
     * LCN Intensity variable is used. This removes ambiguous/wrong auto matches.
     */
    private function GetControlType(): int
    {
        return $this->ReadPropertyInteger('ControlType') === self::CONTROL_TYPE_RELAY
            ? self::CONTROL_TYPE_RELAY
            : self::CONTROL_TYPE_OUTPUT;
    }

    /**
     * Relaismodus: exakt die manuell gewählte native boolesche LCN-Statusvariable.
     * Sendemodul und Aktormodul dürfen bewusst verschieden sein (z. B. M111/A3
     * sendet auf M194/Relais 1). Geprüft wird deshalb die technische Integrität
     * der gewählten Relais-Unit selbst, nicht die Gleichheit mit dem Sendemodul.
     */
    private function ResolveRelayStatusVariable(): int
    {
        $id = $this->ReadPropertyInteger('RelayFeedbackVariable');
        return $this->IsValidNativeRelayStatusVariable($id) ? $id : 0;
    }

    private function IsValidNativeRelayStatusVariable(int $VariableID): bool
    {
        if ($VariableID <= 0 || !IPS_VariableExists($VariableID)) {
            return false;
        }

        $variable = IPS_GetVariable($VariableID);
        if ((int) ($variable['VariableType'] ?? -1) !== 0) {
            return false;
        }

        $object = IPS_GetObject($VariableID);
        $parentID = (int) ($object['ParentID'] ?? 0);
        if ($parentID <= 0 || !IPS_InstanceExists($parentID)) {
            return false;
        }

        try {
            $unitInstance = IPS_GetInstance($parentID);
            $unitModuleID = strtoupper((string) ($unitInstance['ModuleInfo']['ModuleID'] ?? ''));
            if ($unitModuleID !== self::LCN_UNIT_MODULE_ID) {
                return false;
            }

            // Die native Relais-Unit muss technisch an irgendeinem echten LCN-Modul
            // hängen. Dieses Aktormodul darf ausdrücklich vom Sendemodul abweichen.
            $actorModule = (int) ($unitInstance['ConnectionID'] ?? 0);
            if ($actorModule <= 0 || !IPS_InstanceExists($actorModule)) {
                return false;
            }
            $actorInstance = IPS_GetInstance($actorModule);
            $actorModuleID = strtoupper((string) ($actorInstance['ModuleInfo']['ModuleID'] ?? ''));
            if ($actorModuleID !== self::LCN_MODULE_MODULE_ID) {
                return false;
            }
        } catch (Throwable) {
            return false;
        }

        $ident = strtolower((string) ($object['ObjectIdent'] ?? ''));
        $name = strtolower((string) ($object['ObjectName'] ?? ''));
        return $ident === 'status' || str_contains($name, 'status') || str_contains($name, 'relais');
    }

    /** Liefert im Relaismodus das tatsächliche LCN-Aktormodul der Statusvariable. */
    private function GetRelayActorModuleID(int $VariableID = 0): int
    {
        $variableID = $VariableID > 0 ? $VariableID : $this->ReadPropertyInteger('RelayFeedbackVariable');
        if ($variableID <= 0 || !IPS_VariableExists($variableID)) {
            return 0;
        }
        try {
            $object = IPS_GetObject($variableID);
            $unitID = (int) ($object['ParentID'] ?? 0);
            if ($unitID <= 0 || !IPS_InstanceExists($unitID)) {
                return 0;
            }
            $unit = IPS_GetInstance($unitID);
            if (strtoupper((string) ($unit['ModuleInfo']['ModuleID'] ?? '')) !== self::LCN_UNIT_MODULE_ID) {
                return 0;
            }
            $actorModule = (int) ($unit['ConnectionID'] ?? 0);
            if ($actorModule <= 0 || !IPS_InstanceExists($actorModule)) {
                return 0;
            }
            $actor = IPS_GetInstance($actorModule);
            return strtoupper((string) ($actor['ModuleInfo']['ModuleID'] ?? '')) === self::LCN_MODULE_MODULE_ID
                ? $actorModule
                : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    /** Dynamische Konfigurationsansicht beim Umschalten zwischen Ausgang und Relais. */
    public function UpdateControlTypeForm(int $ControlType): void
    {
        $relay = $ControlType === self::CONTROL_TYPE_RELAY;
        foreach (['OutputNumber', 'Dimmable', 'LightType', 'OutputFeedbackLabel', 'FeedbackVariable', 'OutputFeedbackHint'] as $field) {
            $this->UpdateFormField($field, 'visible', !$relay);
        }
        foreach (['RelayFeedbackLabel', 'RelayFeedbackVariable', 'RelayFeedbackHint'] as $field) {
            $this->UpdateFormField($field, 'visible', $relay);
        }
    }

    public function GetConfigurationForm(): string
    {
        $json = @file_get_contents(__DIR__ . '/form.json');
        if ($json === false) {
            return '{}';
        }
        $form = json_decode($json, true);
        if (!is_array($form)) {
            return '{}';
        }

        $relay = $this->GetControlType() === self::CONTROL_TYPE_RELAY;
        $visibility = [
            'OutputNumber' => !$relay,
            'Dimmable' => !$relay,
            'LightType' => !$relay,
            'OutputFeedbackLabel' => !$relay,
            'FeedbackVariable' => !$relay,
            'OutputFeedbackHint' => !$relay,
            'RelayFeedbackLabel' => $relay,
            'RelayFeedbackVariable' => $relay,
            'RelayFeedbackHint' => $relay,
        ];

        $applyVisibility = function (&$items) use (&$applyVisibility, $visibility): void {
            if (!is_array($items)) return;
            foreach ($items as &$item) {
                if (!is_array($item)) continue;
                $name = $item['name'] ?? null;
                if (is_string($name) && array_key_exists($name, $visibility)) {
                    $item['visible'] = $visibility[$name];
                }
                if (isset($item['items']) && is_array($item['items'])) {
                    $applyVisibility($item['items']);
                }
            }
        };
        if (isset($form['elements'])) $applyVisibility($form['elements']);

        $encoded = json_encode($form, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded === false ? '{}' : $encoded;
    }

    private function ResolveIntensityVariable(): int
    {
        $manual = $this->ReadPropertyInteger('FeedbackVariable');
        if ($manual > 0 && $this->IsValidNativeIntensityVariable($manual)) {
            return $manual;
        }

        // Migration fallback only: exact Intensity child of an explicitly selected
        // old OutputInstance. No automatic traversal or ConnectionID assumptions.
        $legacyOutput = $this->ReadPropertyInteger('OutputInstance');
        if ($legacyOutput > 0 && IPS_InstanceExists($legacyOutput)) {
            $candidate = $this->FindNativeIntensityChild($legacyOutput);
            if ($candidate > 0 && $this->IsValidNativeIntensityVariable($candidate)) {
                return $candidate;
            }
        }

        return 0;
    }

    private function ResolveNativeStatusVariable(int $IntensityVariableID): int
    {
        if ($IntensityVariableID <= 0 || !IPS_VariableExists($IntensityVariableID)) {
            return 0;
        }

        $object = IPS_GetObject($IntensityVariableID);
        $parentID = (int) ($object['ParentID'] ?? 0);
        if ($parentID <= 0 || !IPS_InstanceExists($parentID)) {
            return 0;
        }

        // Only the Status variable of the exact same native LCN output instance is
        // accepted. This avoids the splitter/output mix-up seen in other modules.
        foreach (['Status', 'STATUS', 'status'] as $ident) {
            $id = @IPS_GetObjectIDByIdent($ident, $parentID);
            if (is_int($id) && $id > 0 && IPS_VariableExists($id)) {
                $variable = IPS_GetVariable($id);
                if ((int) ($variable['VariableType'] ?? -1) === 0) {
                    return $id;
                }
            }
        }

        foreach (IPS_GetChildrenIDs($parentID) as $childID) {
            if (!IPS_VariableExists($childID)) {
                continue;
            }
            $variable = IPS_GetVariable($childID);
            if ((int) ($variable['VariableType'] ?? -1) !== 0) {
                continue;
            }
            $child = IPS_GetObject($childID);
            if (strtolower((string) ($child['ObjectName'] ?? '')) === 'status') {
                return (int) $childID;
            }
        }

        return 0;
    }

    private function IsValidNativeIntensityVariable(int $VariableID): bool
    {
        if ($VariableID <= 0 || !IPS_VariableExists($VariableID)) {
            return false;
        }

        $variable = IPS_GetVariable($VariableID);
        $type = (int) ($variable['VariableType'] ?? -1);
        if (!in_array($type, [1, 2], true)) {
            return false;
        }

        $object = IPS_GetObject($VariableID);
        $parentID = (int) ($object['ParentID'] ?? 0);
        if ($parentID <= 0 || !IPS_InstanceExists($parentID)) {
            return false;
        }

        try {
            $instance = IPS_GetInstance($parentID);
            $moduleID = strtoupper((string) ($instance['ModuleInfo']['ModuleID'] ?? ''));
            if ($moduleID !== self::LCN_UNIT_MODULE_ID) {
                return false;
            }
            if ((int) IPS_GetProperty($parentID, 'Unit') !== 0) {
                return false;
            }
        } catch (Throwable) {
            return false;
        }

        $ident = strtolower((string) ($object['ObjectIdent'] ?? ''));
        $name = strtolower((string) ($object['ObjectName'] ?? ''));
        $profile = strtolower(
            (string) ($variable['VariableProfile'] ?? '') . ' ' .
            (string) ($variable['VariableCustomProfile'] ?? '')
        );

        return $ident === 'intensity'
            || str_contains($name, 'intensität')
            || str_contains($name, 'intensity')
            || str_contains($profile, 'intensity');
    }

    private function FindNativeIntensityChild(int $OutputInstance): int
    {
        if ($OutputInstance <= 0 || !IPS_InstanceExists($OutputInstance)) {
            return 0;
        }

        foreach (['Intensity', 'INTENSITY', 'intensity'] as $ident) {
            $id = @IPS_GetObjectIDByIdent($ident, $OutputInstance);
            if (is_int($id) && $id > 0 && IPS_VariableExists($id)) {
                return $id;
            }
        }

        foreach (IPS_GetChildrenIDs($OutputInstance) as $childID) {
            if (!IPS_VariableExists($childID)) {
                continue;
            }
            $object = IPS_GetObject($childID);
            $name = strtolower((string) ($object['ObjectName'] ?? ''));
            if (str_contains($name, 'intensität') || str_contains($name, 'intensity')) {
                return (int) $childID;
            }
        }

        return 0;
    }

    private function NormalizeLevel(mixed $Value): int
    {
        if (is_bool($Value)) {
            return $Value ? 100 : 0;
        }
        if (is_int($Value) || is_float($Value)) {
            return max(0, min(100, (int) round((float) $Value)));
        }
        throw new InvalidArgumentException('Ungültiger INTENSITY-Wert.');
    }

    private function FindOwnVariable(string $Ident): int
    {
        $id = @IPS_GetObjectIDByIdent($Ident, $this->InstanceID);
        return is_int($id) && $id > 0 && IPS_VariableExists($id) ? $id : 0;
    }

    private function GetLocalPowerState(): bool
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

    private function BuildVisualizationState(): array
    {
        $dimmable = $this->IsDimmable();
        $dimmerVisible = false;
        $brightness = 0;

        if ($dimmable) {
            try {
                $dimmerVisible = (bool) $this->GetValue('DimmerVisible');
                $brightness = max(0, min(100, (int) $this->GetValue('Brightness')));
            } catch (Throwable) {
                $dimmerVisible = false;
                $brightness = max(0, min(100, $this->ReadAttributeInteger('LastLevel')));
            }
        }

        return [
            'status'        => $this->GetLocalPowerState(),
            'dimmable'      => $dimmable,
            'dimmerVisible' => $dimmerVisible,
            'brightness'    => $brightness,
            'feedbackValid' => $this->ReadAttributeBoolean('FeedbackValid'),
            'canControl'    => $this->ReadPropertyInteger('SendModule') > 0,
            'lightType'     => $this->GetLightType()
        ];
    }

    private function PublishVisualizationState(): void
    {
        $payload = json_encode($this->BuildVisualizationState(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload !== false) {
            try {
                $this->UpdateVisualizationValue($payload);
            } catch (Throwable $e) {
                $this->SendDebug('Visualisierung', 'UpdateVisualizationValue: ' . $e->getMessage(), 0);
            }
        }
    }

    private function GetFeedbackConnectionWarning(int $VariableID): string
    {
        if ($VariableID <= 0 || !IPS_VariableExists($VariableID)) {
            return '';
        }
        try {
            $object = IPS_GetObject($VariableID);
            $parentID = (int) ($object['ParentID'] ?? 0);
            if ($parentID <= 0 || !IPS_InstanceExists($parentID)) {
                return ' · ⚠ Rückmelde-Parent fehlt';
            }
            $instance = IPS_GetInstance($parentID);
            $actual = (int) ($instance['ConnectionID'] ?? 0);

            if ($this->GetControlType() === self::CONTROL_TYPE_RELAY) {
                // Im Relaismodus ist ein anderes Aktormodul ausdrücklich erlaubt.
                if ($actual <= 0 || !IPS_InstanceExists($actual)) {
                    return ' · ⚠ Aktormodul fehlt';
                }
                $actor = IPS_GetInstance($actual);
                if (strtoupper((string) ($actor['ModuleInfo']['ModuleID'] ?? '')) !== self::LCN_MODULE_MODULE_ID) {
                    return sprintf(' · ⚠ ConnectionID #%d ist kein LCN-Modul', $actual);
                }
                return '';
            }

            $expected = $this->ReadPropertyInteger('SendModule');
            if ($expected > 0 && $actual !== $expected) {
                return sprintf(' · ⚠ ConnectionID #%d ≠ LCN-Modul #%d', $actual, $expected);
            }
        } catch (Throwable) {
            return ' · ⚠ Rückmeldezuordnung nicht prüfbar';
        }
        return '';
    }

    private function UpdateSummary(int $FeedbackVariable, int $StatusVariable = 0): void
    {
        if ($this->GetControlType() === self::CONTROL_TYPE_RELAY) {
            $summary = sprintf('%s%d · LCN-Relais', $this->NormalizeTable($this->ReadPropertyString('Table')), $this->ReadPropertyInteger('Key'));
            if ($FeedbackVariable > 0) {
                $parent = IPS_GetObject($FeedbackVariable);
                $parentID = (int) ($parent['ParentID'] ?? 0);
                $channelText = '';
                if ($parentID > 0 && IPS_InstanceExists($parentID)) {
                    try {
                        $channel = IPS_GetProperty($parentID, 'Channel');
                        if (is_numeric($channel)) $channelText = ' · Kanal ' . (int) $channel;
                    } catch (Throwable) {}
                }
                $summary .= $channelText . ' · STATUS #' . $FeedbackVariable;
                $actorModule = $this->GetRelayActorModuleID($FeedbackVariable);
                if ($actorModule > 0) {
                    $summary .= ' · Aktor #' . $actorModule;
                }
                $summary .= $this->GetFeedbackConnectionWarning($FeedbackVariable);
            } else {
                $configured = $this->ReadPropertyInteger('RelayFeedbackVariable');
                if ($configured > 0) {
                    $summary .= ' · STATUS #' . $configured . ' ungültig';
                    $summary .= $this->GetFeedbackConnectionWarning($configured);
                } else {
                    $summary .= ' · Relais-Rückmeldung manuell wählen';
                }
            }
            $this->SetSummary($summary);
            return;
        }

        $summary = sprintf(
            '%s%d · Ausgang %d%s',
            $this->NormalizeTable($this->ReadPropertyString('Table')),
            $this->ReadPropertyInteger('Key'),
            $this->GetOutputNumber(),
            $this->IsDimmable() ? ' · dimmbar · ' . $this->GetLightTypeLabel() : ''
        );

        if ($FeedbackVariable > 0) {
            $summary .= ' · INTENSITY #' . $FeedbackVariable;
            if ($StatusVariable > 0) {
                $summary .= ' · STATUS #' . $StatusVariable;
            }
            // Nur Diagnose, keine Verhaltensänderung: macht falsche native Splitter-/
            // ConnectionID-Zuordnungen sichtbar, ohne bestehende Instanzen umzubauen.
            $summary .= $this->GetFeedbackConnectionWarning($FeedbackVariable);
        } else {
            $summary .= ' · Rückmeldung manuell wählen';
        }
        $this->SetSummary($summary);
    }

    private function UpdateModuleStatus(int $SendModule, int $ConfiguredFeedback, int $ResolvedFeedback): void
    {
        if ($SendModule <= 0 || !IPS_InstanceExists($SendModule)) {
            $this->SetStatus(self::STATUS_INACTIVE);
            return;
        }

        if ($ConfiguredFeedback > 0 && $ResolvedFeedback <= 0) {
            $this->SetStatus(self::STATUS_INVALID_FEEDBACK);
            return;
        }

        if ($ResolvedFeedback <= 0) {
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
            $this->ReadAttributeInteger('ActiveStatusVariable'),
            $this->ReadAttributeInteger('ActiveRelayVariable')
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
        $this->WriteAttributeInteger('ActiveRelayVariable', 0);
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
