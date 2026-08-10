<?php

declare(strict_types=1);

class LCNCommand extends IPSModuleStrict
{
    private const STATUS_ACTIVE = 102;
    private const STATUS_INACTIVE = 104;
    private const MSG_OBJECT_NAME_CHANGED = 10404;

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyInteger('SendModule', 0);
        $this->RegisterPropertyString('Table', 'A');
        $this->RegisterPropertyInteger('Key', 1);

        $this->SetVisualizationType(1);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->SetVisualizationType(1);
        $this->ResetReferences();

        try {
            $this->UnregisterMessage($this->InstanceID, self::MSG_OBJECT_NAME_CHANGED);
        } catch (Throwable) {
            // Noch nicht registriert.
        }
        $this->RegisterMessage($this->InstanceID, self::MSG_OBJECT_NAME_CHANGED);

        $sendModule = $this->ReadPropertyInteger('SendModule');
        if ($sendModule > 0 && IPS_InstanceExists($sendModule)) {
            $this->RegisterReference($sendModule);
        }

        $table = $this->NormalizeTable($this->ReadPropertyString('Table'));
        $key = $this->ReadPropertyInteger('Key');
        $this->SetSummary($table . $key . ' · KURZ');
        $this->SetStatus($sendModule > 0 && IPS_InstanceExists($sendModule) ? self::STATUS_ACTIVE : self::STATUS_INACTIVE);
        $this->RefreshVisualization();
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message === self::MSG_OBJECT_NAME_CHANGED && $SenderID === $this->InstanceID) {
            $this->RefreshVisualization();
        }
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident !== 'Trigger') {
            throw new InvalidArgumentException('Unbekannte Aktion: ' . $Ident);
        }
        $this->Trigger();
    }

    /** Sendet genau einen virtuellen LCN-Kurzbefehl; keine Ausgangs- oder Statuslogik. */
    public function Trigger(): bool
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
            $result = LCN_SendCommand($sendModule, 'TS', $data);
            $this->SendDebug('Trigger', sprintf('%s%d KURZ -> TS %s über #%d', $table, $key, $data, $sendModule), 0);
            return (bool) $result;
        } catch (Throwable $e) {
            $this->SendDebug('Trigger', 'Fehler: ' . $e->getMessage(), 0);
            return false;
        }
    }

    public function GetVisualizationTile(): string
    {
        $html = file_get_contents(__DIR__ . '/module.html');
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

    private function BuildTileState(): array
    {
        return [
            'name' => IPS_GetName($this->InstanceID),
            'configured' => $this->ReadPropertyInteger('SendModule') > 0,
            'key' => $this->NormalizeTable($this->ReadPropertyString('Table')) . $this->ReadPropertyInteger('Key')
        ];
    }

    private function RefreshVisualization(): void
    {
        $payload = json_encode($this->BuildTileState(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload !== false) {
            $this->UpdateVisualizationValue($payload);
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
