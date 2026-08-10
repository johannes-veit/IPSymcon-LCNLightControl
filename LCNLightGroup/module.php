<?php

declare(strict_types=1);

class LCNLightGroup extends IPSModuleStrict
{
    private const STATUS_ACTIVE = 102;
    private const STATUS_INACTIVE = 104;
    private const VM_UPDATE = 10603;
    private const LIGHT_MODULE_ID = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
    private const COMMAND_DELAY_US = 50000; // 50 ms interne Bus-Entzerrung

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('Members', '[]');
        $this->RegisterAttributeString('FeedbackVariables', '[]');
        $this->SetVisualizationType(INSTANCE_VISUALIZATION_TYPE_HTML);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->SetVisualizationType(INSTANCE_VISUALIZATION_TYPE_HTML);
        $this->DetachFeedbackMessages();
        $this->ResetReferences();

        $members = $this->GetMemberIDs();
        $feedbackVariables = [];

        foreach ($members as $memberID) {
            if (!$this->IsLCNLightInstance($memberID)) {
                continue;
            }

            $this->RegisterReference($memberID);

            try {
                $feedbackID = LCL_GetFeedbackVariableID($memberID);
            } catch (Throwable $e) {
                $this->SendDebug('ApplyChanges', sprintf('Mitglied #%d: Rückmelde-ID nicht lesbar: %s', $memberID, $e->getMessage()), 0);
                continue;
            }

            if ($feedbackID > 0 && IPS_VariableExists($feedbackID)) {
                $feedbackVariables[] = $feedbackID;
                $this->RegisterReference($feedbackID);
                $this->RegisterMessage($feedbackID, self::VM_UPDATE);
            }
        }

        $feedbackVariables = array_values(array_unique($feedbackVariables));
        $this->WriteAttributeString('FeedbackVariables', json_encode($feedbackVariables));
        $this->SetSummary(count($members) . ' Licht' . (count($members) === 1 ? '' : 'er'));
        $this->SetStatus(count($members) > 0 ? self::STATUS_ACTIVE : self::STATUS_INACTIVE);
        $this->Refresh();
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message !== self::VM_UPDATE) {
            return;
        }

        $feedbackVariables = json_decode($this->ReadAttributeString('FeedbackVariables'), true);
        if (is_array($feedbackVariables) && in_array($SenderID, $feedbackVariables, true)) {
            $this->Refresh();
        }
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'On':
                $this->SetPower(true);
                break;

            case 'Off':
                $this->SetPower(false);
                break;

            case 'Refresh':
                $this->Refresh();
                break;

            default:
                throw new InvalidArgumentException('Unbekannte Aktion: ' . $Ident);
        }
    }

    /**
     * Schaltet die ausgewählten LCNLight-Instanzen definiert EIN oder AUS.
     * Jedes Mitglied prüft zuerst seine echte LCN-Rückmeldung und sendet den
     * normalen Memory-Kurzbefehl nur bei Bedarf. Zwischen tatsächlich gesendeten
     * Mitgliedsaktionen liegen 50 ms.
     */
    public function SetPower(bool $State): bool
    {
        $members = $this->GetMemberIDs();
        if ($members === []) {
            return false;
        }

        $allSuccessful = true;
        $validMembers = [];
        foreach ($members as $memberID) {
            if ($this->IsLCNLightInstance($memberID)) {
                $validMembers[] = $memberID;
            }
        }

        foreach ($validMembers as $index => $memberID) {
            try {
                $before = LCL_GetCurrentLevel($memberID);
                $needsCommand = $before >= 0 && (($before > 0) !== $State);
                $result = LCL_SetPower($memberID, $State);
                $allSuccessful = $result && $allSuccessful;

                // Nur bei einem tatsächlich nötigen Telegramm entzerren.
                if ($needsCommand && $index < count($validMembers) - 1) {
                    usleep(self::COMMAND_DELAY_US);
                }
            } catch (Throwable $e) {
                $allSuccessful = false;
                $this->SendDebug('SetPower', sprintf('Mitglied #%d Fehler: %s', $memberID, $e->getMessage()), 0);
            }
        }

        // Anzeige wird zusätzlich durch die echten LCN-Rückmeldungen aktualisiert.
        $this->Refresh();
        return $allSuccessful;
    }

    /** 0=alle aus, 1=alle ein, 2=gemischt, 3=unbekannt/leer */
    public function GetGroupState(): int
    {
        $levels = $this->GetMemberLevels();
        if ($levels === []) {
            return 3;
        }

        $known = array_values(array_filter($levels, static fn (int $level): bool => $level >= 0));
        if ($known === []) {
            return 3;
        }

        $onCount = count(array_filter($known, static fn (int $level): bool => $level > 0));
        if ($onCount === 0) {
            return 0;
        }
        if ($onCount === count($known) && count($known) === count($levels)) {
            return 1;
        }

        return 2;
    }

    public function Refresh(): void
    {
        $payload = json_encode($this->BuildTileState(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload !== false) {
            $this->UpdateVisualizationValue($payload);
        }
    }

    public function GetVisualizationTile(): string
    {
        $html = file_get_contents(__DIR__ . '/module.html');
        if ($html === false) {
            return '<div>LCN Light Group: module.html konnte nicht geladen werden.</div>';
        }

        $initial = json_encode($this->BuildTileState(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if ($initial === false) {
            $initial = '{}';
        }

        return str_replace('%%INITIAL_DATA%%', $initial, $html);
    }

    private function GetMemberIDs(): array
    {
        $rows = json_decode($this->ReadPropertyString('Members'), true);
        if (!is_array($rows)) {
            return [];
        }

        $ids = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['InstanceID'] ?? 0);
            if ($id > 0 && IPS_InstanceExists($id)) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function GetMemberLevels(): array
    {
        $levels = [];
        foreach ($this->GetMemberIDs() as $memberID) {
            if (!$this->IsLCNLightInstance($memberID)) {
                continue;
            }

            try {
                $levels[] = LCL_GetCurrentLevel($memberID);
            } catch (Throwable) {
                $levels[] = -1;
            }
        }
        return $levels;
    }

    private function IsLCNLightInstance(int $InstanceID): bool
    {
        if ($InstanceID <= 0 || !IPS_InstanceExists($InstanceID)) {
            return false;
        }

        $instance = IPS_GetInstance($InstanceID);
        return strtoupper((string) $instance['ModuleInfo']['ModuleID']) === self::LIGHT_MODULE_ID;
    }

    private function BuildTileState(): array
    {
        $members = $this->GetMemberIDs();
        $levels = $this->GetMemberLevels();
        $known = array_values(array_filter($levels, static fn (int $level): bool => $level >= 0));
        $state = $this->GetGroupState();

        return [
            'name'        => IPS_GetName($this->InstanceID),
            'memberCount' => count($members),
            'knownCount'  => count($known),
            'state'       => $state,
            'on'          => $state === 1,
            'mixed'       => $state === 2
        ];
    }

    private function DetachFeedbackMessages(): void
    {
        $old = json_decode($this->ReadAttributeString('FeedbackVariables'), true);
        if (is_array($old)) {
            foreach ($old as $variableID) {
                $variableID = (int) $variableID;
                if ($variableID <= 0) {
                    continue;
                }
                try {
                    $this->UnregisterMessage($variableID, self::VM_UPDATE);
                } catch (Throwable) {
                    // Bereits entfernt.
                }
            }
        }
        $this->WriteAttributeString('FeedbackVariables', '[]');
    }

    private function ResetReferences(): void
    {
        foreach ($this->GetReferenceList() as $referenceID) {
            try {
                $this->UnregisterReference($referenceID);
            } catch (Throwable) {
                // Bereits entfernt.
            }
        }
    }
}
