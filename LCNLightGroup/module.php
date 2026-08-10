<?php

declare(strict_types=1);

class LCNLightGroup extends IPSModuleStrict
{
    private const STATUS_ACTIVE = 102;
    private const STATUS_INACTIVE = 104;
    private const MSG_VARIABLE_UPDATE = 10603;
    private const MSG_OBJECT_NAME_CHANGED = 10404;
    private const LIGHT_MODULE_ID = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';
    private const COMMAND_DELAY_US = 50000; // 50 ms Bus-Entzerrung nur zwischen tatsächlich gesendeten Befehlen.

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('Members', '[]');

        // 0.1.x-Kompatibilität: alte Rückmeldeliste bleibt registriert und wird beim Apply abgemeldet.
        $this->RegisterAttributeString('FeedbackVariables', '[]');
        $this->RegisterAttributeString('ObservedStatusVariables', '[]');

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
        if (!isset($data->attributes) || !is_object($data->attributes)) {
            $data->attributes = new stdClass();
        }

        $changed = false;
        foreach (['FeedbackVariables' => '[]', 'ObservedStatusVariables' => '[]'] as $name => $default) {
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
        $this->DetachMessages();
        $this->ResetReferences();

        $members = $this->GetMemberIDs();
        $observed = [];
        $validMemberCount = 0;

        foreach ($members as $memberID) {
            if (!$this->IsLCNLightInstance($memberID)) {
                continue;
            }

            $validMemberCount++;
            $this->RegisterReference($memberID);

            try {
                $statusID = LCL_GetStatusVariableID($memberID);
            } catch (Throwable $e) {
                $this->SendDebug('ApplyChanges', sprintf('Mitglied #%d: Statusvariable nicht lesbar: %s', $memberID, $e->getMessage()), 0);
                continue;
            }

            if ($statusID > 0 && IPS_VariableExists($statusID)) {
                $observed[] = $statusID;
                $this->RegisterReference($statusID);
                $this->RegisterMessage($statusID, self::MSG_VARIABLE_UPDATE);
            }
        }

        $this->RegisterMessage($this->InstanceID, self::MSG_OBJECT_NAME_CHANGED);

        $observed = array_values(array_unique($observed));
        $encoded = json_encode($observed);
        $this->WriteAttributeString('ObservedStatusVariables', $encoded === false ? '[]' : $encoded);

        $this->SetSummary($validMemberCount . ' Licht' . ($validMemberCount === 1 ? '' : 'er'));
        $this->SetStatus($validMemberCount > 0 ? self::STATUS_ACTIVE : self::STATUS_INACTIVE);
        $this->Refresh();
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

        $observed = json_decode($this->ReadAttributeString('ObservedStatusVariables'), true);
        if (is_array($observed) && in_array($SenderID, $observed, true)) {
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
     * Schaltet die Mitglieder definiert EIN/AUS. Jede Leuchte entscheidet anhand ihrer echten
     * Rückmeldung, ob ihr normaler LCN-Memory-Kurzbefehl nötig ist. Keine 100%-Befehle.
     * Zwischen tatsächlich gesendeten Telegrammen liegen 50 ms.
     */
    public function SetPower(bool $State): bool
    {
        $members = array_values(array_filter(
            $this->GetMemberIDs(),
            fn (int $id): bool => $this->IsLCNLightInstance($id)
        ));

        if ($members === []) {
            return false;
        }

        $allSuccessful = true;
        $sentAny = false;

        foreach ($members as $memberID) {
            try {
                $current = LCL_GetPowerState($memberID);
                if ($current < 0) {
                    // Definierte Gruppenaktion niemals durch blindes Toggeln ersetzen.
                    $allSuccessful = false;
                    $this->SendDebug('SetPower', sprintf('Mitglied #%d übersprungen: Rückmeldung unbekannt.', $memberID), 0);
                    continue;
                }

                if (($current === 1) === $State) {
                    continue;
                }

                if ($sentAny) {
                    usleep(self::COMMAND_DELAY_US);
                }

                $result = LCL_SetPower($memberID, $State);
                $allSuccessful = $result && $allSuccessful;
                if ($result) {
                    $sentAny = true;
                }
            } catch (Throwable $e) {
                $allSuccessful = false;
                $this->SendDebug('SetPower', sprintf('Mitglied #%d Fehler: %s', $memberID, $e->getMessage()), 0);
            }
        }

        // Kein optimistischer Gruppenstatus. Die Mitglieds-Rückmeldungen aktualisieren die Gruppe.
        $this->Refresh();
        return $allSuccessful;
    }

    /** 0=alle aus, 1=alle ein, 2=gemischt, 3=unbekannt/leer. */
    public function GetGroupState(): int
    {
        $states = $this->GetMemberStates();
        if ($states === [] || in_array(-1, $states, true)) {
            return 3;
        }

        $onCount = count(array_filter($states, static fn (int $state): bool => $state === 1));
        if ($onCount === 0) {
            return 0;
        }
        if ($onCount === count($states)) {
            return 1;
        }
        return 2;
    }

    public function Refresh(): void
    {
        $state = $this->GetGroupState();
        try {
            if ((int) $this->GetValue('Status') !== $state) {
                $this->SetValue('Status', $state);
            }
        } catch (Throwable $e) {
            $this->SendDebug('Refresh', 'Statusvariable nicht schreibbar: ' . $e->getMessage(), 0);
        }
        $this->RefreshVisualization();
    }

    public function GetVisualizationTile(): string
    {
        $html = file_get_contents(__DIR__ . '/module.html');
        if ($html === false) {
            return '<div>LCN Light Group: module.html konnte nicht geladen werden.</div>';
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
        $created = $this->MaintainVariable('Status', 'Status', 1, '', 10, true);
        if ($created) {
            $this->SetValue('Status', 3);
        }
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

    private function GetMemberStates(): array
    {
        $states = [];
        foreach ($this->GetMemberIDs() as $memberID) {
            if (!$this->IsLCNLightInstance($memberID)) {
                continue;
            }
            try {
                $states[] = LCL_GetPowerState($memberID);
            } catch (Throwable) {
                $states[] = -1;
            }
        }
        return $states;
    }

    private function IsLCNLightInstance(int $InstanceID): bool
    {
        if ($InstanceID <= 0 || !IPS_InstanceExists($InstanceID)) {
            return false;
        }

        $instance = IPS_GetInstance($InstanceID);
        return strtoupper((string) ($instance['ModuleInfo']['ModuleID'] ?? '')) === self::LIGHT_MODULE_ID;
    }

    private function BuildTileState(): array
    {
        $members = array_values(array_filter(
            $this->GetMemberIDs(),
            fn (int $id): bool => $this->IsLCNLightInstance($id)
        ));
        $states = $this->GetMemberStates();
        $known = count(array_filter($states, static fn (int $state): bool => $state >= 0));

        return [
            'name' => IPS_GetName($this->InstanceID),
            'memberCount' => count($members),
            'knownCount' => $known,
            'state' => $this->GetGroupState()
        ];
    }

    private function RefreshVisualization(): void
    {
        $payload = json_encode($this->BuildTileState(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload !== false) {
            $this->UpdateVisualizationValue($payload);
        }
    }

    private function DetachMessages(): void
    {
        // Alte 0.1.x native Feedback-Messages und neue Status-Messages sauber entfernen.
        $lists = [
            json_decode($this->ReadAttributeString('FeedbackVariables'), true),
            json_decode($this->ReadAttributeString('ObservedStatusVariables'), true)
        ];

        foreach ($lists as $list) {
            if (!is_array($list)) {
                continue;
            }
            foreach ($list as $variableID) {
                $id = (int) $variableID;
                if ($id <= 0) {
                    continue;
                }
                try {
                    $this->UnregisterMessage($id, self::MSG_VARIABLE_UPDATE);
                } catch (Throwable) {
                    // Bereits entfernt.
                }
            }
        }

        try {
            $this->UnregisterMessage($this->InstanceID, self::MSG_OBJECT_NAME_CHANGED);
        } catch (Throwable) {
            // Noch nicht registriert.
        }

        $this->WriteAttributeString('FeedbackVariables', '[]');
        $this->WriteAttributeString('ObservedStatusVariables', '[]');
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
