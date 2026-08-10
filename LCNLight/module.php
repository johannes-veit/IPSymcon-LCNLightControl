<?php

declare(strict_types=1);

class LCNLight extends IPSModuleStrict
{
    private const STATUS_ACTIVE = 102;
    private const STATUS_INACTIVE = 104;
    private const STATUS_NO_FEEDBACK = 201;
    private const VM_UPDATE = 10603;

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyInteger('SendModule', 0);
        $this->RegisterPropertyString('Table', 'A');
        $this->RegisterPropertyInteger('Key', 1);
        $this->RegisterPropertyInteger('OutputInstance', 0);
        $this->RegisterPropertyBoolean('Dimmable', false);
        $this->RegisterPropertyInteger('FeedbackVariable', 0);

        $this->RegisterAttributeInteger('ActiveFeedbackVariable', 0);

        $this->SetVisualizationType(INSTANCE_VISUALIZATION_TYPE_HTML);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->SetVisualizationType(INSTANCE_VISUALIZATION_TYPE_HTML);
        $this->DetachOldFeedback();
        $this->ResetReferences();

        $sendModule = $this->ReadPropertyInteger('SendModule');
        $outputInstance = $this->ReadPropertyInteger('OutputInstance');

        if ($sendModule > 0 && IPS_InstanceExists($sendModule)) {
            $this->RegisterReference($sendModule);
        }
        if ($outputInstance > 0 && IPS_InstanceExists($outputInstance)) {
            $this->RegisterReference($outputInstance);
        }

        $feedbackVariable = $this->ResolveFeedbackVariableID();
        if ($feedbackVariable > 0) {
            $this->RegisterReference($feedbackVariable);
            $this->RegisterMessage($feedbackVariable, self::VM_UPDATE);
            $this->WriteAttributeInteger('ActiveFeedbackVariable', $feedbackVariable);
        }

        $table = $this->NormalizeTable($this->ReadPropertyString('Table'));
        $key = $this->ReadPropertyInteger('Key');
        $summary = $table . $key;
        if ($outputInstance > 0) {
            $summary .= ' · Ausgang #' . $outputInstance;
        }
        if ($this->ReadPropertyBoolean('Dimmable')) {
            $summary .= ' · dimmbar';
        }
        $this->SetSummary($summary);

        if ($sendModule <= 0 || $outputInstance <= 0) {
            $this->SetStatus(self::STATUS_INACTIVE);
        } elseif ($feedbackVariable <= 0) {
            $this->SetStatus(self::STATUS_NO_FEEDBACK);
        } else {
            $this->SetStatus(self::STATUS_ACTIVE);
        }

        $this->Refresh();
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message === self::VM_UPDATE && $SenderID === $this->ReadAttributeInteger('ActiveFeedbackVariable')) {
            $this->Refresh();
        }
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'Toggle':
                $this->Toggle();
                break;

            case 'SetLevel':
                $this->SetLevel((int) $Value);
                break;

            case 'Refresh':
                $this->Refresh();
                break;

            default:
                throw new InvalidArgumentException('Unbekannte Aktion: ' . $Ident);
        }
    }

    /**
     * Sendet exakt einen virtuellen LCN-Kurzbefehl.
     * Die eigentliche EIN/AUS-/Memory-Logik bleibt vollständig in LCN-Pro.
     */
    public function Toggle(): bool
    {
        return $this->SendShortKey();
    }

    /**
     * Definierte Gruppenaktion EIN/AUS.
     * Es wird nur dann ein Kurzbefehl gesendet, wenn der IST-Zustand abweicht.
     * Dadurch kann eine bereits eingeschaltete Leuchte durch eine Gruppen-EIN-Aktion
     * nicht versehentlich ausgeschaltet werden.
     */
    public function SetPower(bool $State): bool
    {
        $level = $this->ReadActualLevel();
        if ($level < 0) {
            $this->SendDebug('SetPower', 'Keine gültige Rückmeldung vorhanden - definierter Gruppenbefehl wird nicht gesendet.', 0);
            return false;
        }

        $isOn = $level > 0;
        if ($isOn === $State) {
            return true;
        }

        return $this->SendShortKey();
    }

    /**
     * Setzt bei dimmbaren Leuchten einmalig den gewünschten LCN-Ausgangswert.
     * Die API verlangt einen Rampenparameter; er wird bewusst fest auf 0 (sofort)
     * gesetzt und nicht als Modulparameter angeboten. Die in LCN-Pro programmierten
     * Kurz-/Lang-Rampen bleiben dadurch unangetastet.
     */
    public function SetLevel(int $Level): bool
    {
        if (!$this->ReadPropertyBoolean('Dimmable')) {
            $this->SendDebug('SetLevel', 'Abgewiesen: Leuchte ist als nicht dimmbar konfiguriert.', 0);
            return false;
        }

        $outputInstance = $this->ReadPropertyInteger('OutputInstance');
        if ($outputInstance <= 0 || !IPS_InstanceExists($outputInstance)) {
            $this->SendDebug('SetLevel', 'Ungültige LCN-Ausgangsinstanz.', 0);
            return false;
        }

        $Level = max(0, min(100, $Level));

        try {
            $result = LCN_SetIntensity($outputInstance, $Level, 0);
            $this->SendDebug('SetLevel', sprintf('Ausgang #%d -> %d%% (Rampe 0 / sofort)', $outputInstance, $Level), 0);
            return $result;
        } catch (Throwable $e) {
            $this->SendDebug('SetLevel', 'Fehler: ' . $e->getMessage(), 0);
            return false;
        }
    }

    /** Gibt den tatsächlichen rückgemeldeten Pegel 0..100 oder -1 bei unbekannt zurück. */
    public function GetCurrentLevel(): int
    {
        return $this->ReadActualLevel();
    }

    /** Gibt die aktuell verwendete native LCN-Rückmeldevariable zurück. */
    public function GetFeedbackVariableID(): int
    {
        return $this->ReadAttributeInteger('ActiveFeedbackVariable');
    }

    public function IsDimmable(): bool
    {
        return $this->ReadPropertyBoolean('Dimmable');
    }

    /** Liest die native LCN-Rückmeldung neu ein und aktualisiert ausschließlich die Kachel. */
    public function Refresh(): void
    {
        $state = $this->BuildTileState();
        $payload = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload !== false) {
            $this->UpdateVisualizationValue($payload);
        }
    }

    public function GetVisualizationTile(): string
    {
        $html = file_get_contents(__DIR__ . '/module.html');
        if ($html === false) {
            return '<div>LCN Light: module.html konnte nicht geladen werden.</div>';
        }

        $initial = json_encode($this->BuildTileState(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if ($initial === false) {
            $initial = '{}';
        }

        return str_replace('%%INITIAL_DATA%%', $initial, $html);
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
            return $result;
        } catch (Throwable $e) {
            $this->SendDebug('SendShortKey', 'Fehler: ' . $e->getMessage(), 0);
            return false;
        }
    }

    private function BuildShortTSData(string $Table, int $Key): string
    {
        $tableIndex = array_search($Table, ['A', 'B', 'C', 'D'], true);
        if ($tableIndex === false) {
            $tableIndex = 0;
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

    private function ReadActualLevel(): int
    {
        $feedbackVariable = $this->ReadAttributeInteger('ActiveFeedbackVariable');
        if ($feedbackVariable <= 0 || !IPS_VariableExists($feedbackVariable)) {
            return -1;
        }

        try {
            $value = GetValue($feedbackVariable);
        } catch (Throwable $e) {
            $this->SendDebug('ReadActualLevel', 'Lesefehler: ' . $e->getMessage(), 0);
            return -1;
        }

        if (is_bool($value)) {
            return $value ? 100 : 0;
        }

        if (is_int($value) || is_float($value)) {
            return max(0, min(100, (int) round((float) $value)));
        }

        return -1;
    }

    private function ResolveFeedbackVariableID(): int
    {
        $manual = $this->ReadPropertyInteger('FeedbackVariable');
        if ($manual > 0 && IPS_VariableExists($manual)) {
            return $manual;
        }

        $outputInstance = $this->ReadPropertyInteger('OutputInstance');
        if ($outputInstance <= 0 || !IPS_InstanceExists($outputInstance)) {
            return 0;
        }

        $bestID = 0;
        $bestScore = PHP_INT_MIN;

        foreach (IPS_GetChildrenIDs($outputInstance) as $childID) {
            if (!IPS_VariableExists($childID)) {
                continue;
            }

            $variable = IPS_GetVariable($childID);
            $type = (int) $variable['VariableType'];
            if (!in_array($type, [0, 1, 2], true)) {
                continue;
            }

            $object = IPS_GetObject($childID);
            $search = strtolower(
                (string) $object['ObjectName'] . ' ' .
                (string) $object['ObjectIdent'] . ' ' .
                (string) $variable['VariableProfile'] . ' ' .
                (string) $variable['VariableCustomProfile']
            );

            $score = 0;
            if ($type === 1 || $type === 2) {
                $score += 20;
            }
            if ($type === 0) {
                $score += 10;
            }

            foreach (['intensity', 'intensität', 'helligkeit', 'brightness', 'dimm', 'ausgang', 'output', 'wert', 'value', 'status'] as $keyword) {
                if (str_contains($search, $keyword)) {
                    $score += 20;
                }
            }
            if (str_contains($search, '~intensity')) {
                $score += 100;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestID = $childID;
            }
        }

        return $bestID;
    }

    private function BuildTileState(): array
    {
        $level = $this->ReadActualLevel();

        return [
            'name'       => IPS_GetName($this->InstanceID),
            'configured' => $this->ReadPropertyInteger('SendModule') > 0 && $this->ReadPropertyInteger('OutputInstance') > 0,
            'feedback'   => $level >= 0,
            'dimmable'   => $this->ReadPropertyBoolean('Dimmable'),
            'level'      => max(0, $level),
            'on'         => $level > 0
        ];
    }

    private function DetachOldFeedback(): void
    {
        $old = $this->ReadAttributeInteger('ActiveFeedbackVariable');
        if ($old > 0) {
            try {
                $this->UnregisterMessage($old, self::VM_UPDATE);
            } catch (Throwable) {
                // Bereits entfernt oder nicht mehr existent.
            }
        }
        $this->WriteAttributeInteger('ActiveFeedbackVariable', 0);
    }

    private function ResetReferences(): void
    {
        foreach ($this->GetReferenceList() as $referenceID) {
            try {
                $this->UnregisterReference($referenceID);
            } catch (Throwable) {
                // Referenz ist bereits entfernt.
            }
        }
    }
}
