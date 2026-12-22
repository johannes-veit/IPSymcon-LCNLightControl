<?php

declare(strict_types=1);

class LCNLightGroup extends IPSModuleStrict
{
    private const STATUS_ACTIVE = 102;
    private const STATUS_INACTIVE = 104;
    private const MSG_VARIABLE_UPDATE = 10603;
    private const MSG_OBJECT_NAME_CHANGED = 10404;
    private const SYNC_MODULE_ID = '{2B4EE716-9D8F-40E2-A821-BB8809F9F9E8}';
    private const LIGHT_MODULE_ID = '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}';

    // Bewusste Bus-Entzerrung. Es wird nur zwischen tatsächlich gesendeten
    // LCN-Kurzbefehl-Telegrammen gewartet, niemals vor dem ersten Telegramm.
    private const COMMAND_DELAY_US = 100000; // 100 ms

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('Members', '[]');

        // Kompatibilitäts-/Beobachtungsattribute.
        $this->RegisterAttributeString('FeedbackVariables', '[]');
        $this->RegisterAttributeString('ObservedStatusVariables', '[]');
        $this->RegisterAttributeString('ObservedMemberInstances', '[]');

        // Die Gruppenbedienung ist absichtlich unabhängig vom momentanen Mischzustand:
        // erster Druck = alle EIN, danach AUS, EIN, AUS ...
        $this->RegisterAttributeBoolean('NextCommandOn', true);
        $this->RegisterAttributeInteger('FeedbackSerial', 0);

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
        $defaults = [
            'FeedbackVariables' => '[]',
            'ObservedStatusVariables' => '[]',
            'ObservedMemberInstances' => '[]',
            // Bestehende Gruppen starten nach dem Update bewusst wieder mit EIN.
            'NextCommandOn' => true,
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
        $this->EnsureVariables();
        $this->DetachMessages();
        $this->ResetReferences();

        $members = $this->GetValidMemberIDs();
        $observedStatus = [];
        $observedMembers = [];

        foreach ($members as $memberID) {
            $this->RegisterReference($memberID);
            $observedMembers[] = $memberID;

            // Namensänderungen eines Mitglieds sofort in der kleinen Statusliste zeigen.
            $this->RegisterMessage($memberID, self::MSG_OBJECT_NAME_CHANGED);

            try {
                $statusID = $this->IsSyncLight($memberID) ? LCS_GetStatusVariableID($memberID) : LCL_GetStatusVariableID($memberID);
            } catch (Throwable $e) {
                $this->SendDebug('ApplyChanges', sprintf('Mitglied #%d: Statusvariable nicht lesbar: %s', $memberID, $e->getMessage()), 0);
                continue;
            }

            if ($statusID > 0 && IPS_VariableExists($statusID)) {
                $observedStatus[] = $statusID;
                $this->RegisterReference($statusID);
                $this->RegisterMessage($statusID, self::MSG_VARIABLE_UPDATE);
            }
        }

        $this->RegisterMessage($this->InstanceID, self::MSG_OBJECT_NAME_CHANGED);

        $this->WriteAttributeString('ObservedStatusVariables', $this->EncodeIDs($observedStatus));
        $this->WriteAttributeString('ObservedMemberInstances', $this->EncodeIDs($observedMembers));

        $count = count($members);
        $this->SetSummary($count . ' Licht' . ($count === 1 ? '' : 'er'));
        $this->SetStatus($count > 0 ? self::STATUS_ACTIVE : self::STATUS_INACTIVE);
        $this->Refresh();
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

        if ($Message !== self::MSG_VARIABLE_UPDATE) {
            return;
        }

        $observed = $this->DecodeIDs($this->ReadAttributeString('ObservedStatusVariables'));
        if (in_array($SenderID, $observed, true)) {
            $this->Refresh();
        }
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'ToggleGroup':
                $this->ToggleGroup();
                break;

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
     * Einziger visueller Gruppenknopf:
     * erster Druck = alle EIN, danach AUS, EIN, AUS ...
     * Der nächste Zielzustand wird absichtlich nicht aus dem Gruppen-Istzustand abgeleitet.
     * So bleibt die Panik-Funktion eindeutig, auch wenn einzelne Leuchten zuvor manuell
     * über GT8 verändert wurden.
     */
    public function ToggleGroup(): bool
    {
        $target = $this->ReadAttributeBoolean('NextCommandOn');
        return $this->SetPower($target);
    }

    /**
     * Schaltet alle ausgewählten LCN-Licht-Instanzen definiert auf den Zielzustand.
     * Bereits passende Leuchten werden nicht getoggelt. Alle anderen erhalten ihren
     * normalen LCN-Memory-Kurzbefehl über die jeweilige Einzellichtinstanz.
     * Zwischen tatsächlich gesendeten Telegrammen liegen 100 ms.
     *
     * Es werden keine Helligkeits-/100%-Befehle erzeugt; die Memorywerte bleiben erhalten.
     */
    public function SetPower(bool $State): bool
    {
        $members = $this->GetValidMemberIDs();
        if ($members === []) {
            return false;
        }

        $allSuccessful = true;
        $sentCount = 0;

        foreach ($members as $memberID) {
            try {
                // A synchronized light can have a mixed or unknown state; a
                // defined group command must still be queued (never toggled).
                if ($this->IsSyncLight($memberID)) {
                    $allSuccessful = (bool)LCS_SetPower($memberID, $State) && $allSuccessful;
                    continue;
                }
                $current = LCL_GetPowerState($memberID);

                if ($current < 0) {
                    // Mit einer reinen Memory-Toggle-Taste ist ein unbekannter Istzustand
                    // nicht deterministisch auf EIN/AUS setzbar. Nicht blind toggeln.
                    $allSuccessful = false;
                    $this->SendDebug(
                        'SetPower',
                        sprintf('Mitglied #%d (%s) nicht geschaltet: Status unbekannt.', $memberID, IPS_GetName($memberID)),
                        0
                    );
                    continue;
                }

                if (($current === 1) === $State) {
                    continue;
                }

                if ($sentCount > 0) {
                    usleep(self::COMMAND_DELAY_US);
                }

                $result = (bool) LCL_SetPower($memberID, $State);
                if (!$result) {
                    $allSuccessful = false;
                    $this->SendDebug(
                        'SetPower',
                        sprintf('Mitglied #%d (%s): Ziel %s konnte nicht gesendet werden.', $memberID, IPS_GetName($memberID), $State ? 'EIN' : 'AUS'),
                        0
                    );
                    continue;
                }

                $sentCount++;
            } catch (Throwable $e) {
                $allSuccessful = false;
                $this->SendDebug(
                    'SetPower',
                    sprintf('Mitglied #%d (%s) Fehler: %s', $memberID, IPS_GetName($memberID), $e->getMessage()),
                    0
                );
            }
        }

        // Die Bedienfolge bleibt bewusst eindeutig: nach EIN ist der nächste Druck AUS,
        // nach AUS wieder EIN. Auch bereits passende Mitglieder zählen zur Gruppenaktion.
        $this->WriteAttributeBoolean('NextCommandOn', !$State);

        // Visuelles Impulsfeedback: jeder gültige Gruppen-Tastendruck erhält eine
        // neue Seriennummer. Die Kachel blendet daraufhin für 3 s 'Befehl gesendet' ein.
        $this->AdvanceFeedbackSerial();

        // Einzellicht-Instanzen spiegeln erfolgreiche Befehle sofort lokal. Dadurch kann
        // die Mitgliederliste direkt aktualisiert werden, ohne einen zusätzlichen Bus-Read.
        $this->Refresh();
        return $allSuccessful;
    }

    /** 0=alle aus, 1=alle ein, 2=gemischt, 3=unbekannt/leer. */
    public function GetGroupState(): int
    {
        $members = $this->GetMemberInfo();
        if ($members === []) {
            return 3;
        }

        $known = array_values(array_filter($members, static fn (array $member): bool => $member['state'] >= 0));
        if (count($known) !== count($members)) {
            return 3;
        }

        $onCount = count(array_filter($known, static fn (array $member): bool => $member['state'] === 1));
        if ($onCount === 0) {
            return 0;
        }
        if ($onCount === count($known)) {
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
        $html = @file_get_contents(__DIR__ . '/module.html');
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
                $this->SendDebug('GetMemberInfo', sprintf('Mitglied #%d: %s', $memberID, $e->getMessage()), 0);
            }

            $result[] = [
                'id' => $memberID,
                'name' => IPS_GetName($memberID),
                'state' => in_array($state, [-1, 0, 1], true) ? $state : -1
            ];
        }
        return $result;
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

    private function BuildTileState(): array
    {
        $members = $this->GetMemberInfo();
        $known = count(array_filter($members, static fn (array $member): bool => $member['state'] >= 0));

        return [
            'memberCount' => count($members),
            'knownCount' => $known,
            'state' => $this->GetGroupState(),
            'nextCommandOn' => $this->ReadAttributeBoolean('NextCommandOn'),
            'members' => $members,
            'canControl' => count($members) > 0,
            'feedbackSerial' => $this->ReadAttributeInteger('FeedbackSerial'),
            // Reine Darstellungskennzeichnung: Enthält der Instanzname "panik",
            // wird nur der große Gruppen-Powerbutton rot dargestellt.
            'isPanic' => stripos(IPS_GetName($this->InstanceID), 'panik') !== false
        ];
    }


    private function AdvanceFeedbackSerial(): void
    {
        $serial = $this->ReadAttributeInteger('FeedbackSerial');
        $serial = $serial >= PHP_INT_MAX - 1 ? 1 : $serial + 1;
        $this->WriteAttributeInteger('FeedbackSerial', $serial);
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

    private function DetachMessages(): void
    {
        $statusLists = [
            $this->DecodeIDs($this->ReadAttributeString('FeedbackVariables')),
            $this->DecodeIDs($this->ReadAttributeString('ObservedStatusVariables'))
        ];

        foreach ($statusLists as $list) {
            foreach ($list as $variableID) {
                try {
                    $this->UnregisterMessage($variableID, self::MSG_VARIABLE_UPDATE);
                } catch (Throwable) {
                    // Bereits entfernt.
                }
            }
        }

        $memberInstances = $this->DecodeIDs($this->ReadAttributeString('ObservedMemberInstances'));
        foreach ($memberInstances as $memberID) {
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

        $this->WriteAttributeString('FeedbackVariables', '[]');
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
