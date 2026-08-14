# IPSymcon LCN Light Control 0.6.0

Vollständige IP-Symcon-Bibliothek mit:

- **LCN Licht**: Einzellicht über LCN-Tastenbefehl
  - Aktortyp **LCN-Ausgang**: bestehende Funktion, optional dimmbar
  - Aktortyp **LCN-Relais (SR6/R6H/R2H)**: nur EIN/AUS, Status über native Relais-Rückmeldung
- **LCN Lichtgruppe**
- **LCN Befehl**

## Update-Sicherheit

Bestehende LCN-Lichtinstanzen werden durch das Update nicht auf den Relaismodus umgestellt. Der neue Property `ControlType` wird bei alten Instanzen auf `LCN-Ausgang` migriert. Bibliotheks- und Modul-GUIDs sowie Prefixe bleiben unverändert.

## Relaismodus

1. LCN-Sendemodul wählen.
2. Aktortyp `LCN-Relais – SR6 / R6H / R2H, nur EIN/AUS` wählen.
3. Tastentabelle und Taste wie bisher festlegen.
4. Native boolesche Statusvariable des betreffenden LCN-Relais auswählen.
5. Kein Ausgang und keine Dimmparameter erforderlich.

Das Modul sendet zum Schalten weiterhin nur den LCN-KURZ-Tastenbefehl. Die Relais-Statusvariable dient ausschließlich als reale Rückmeldung. Externe GT8-/LCN-Umschaltungen werden über VM_UPDATE und die vorhandene Statusabsicherung übernommen.

Die Relais-Rückmeldung wird technisch validiert: Die native LCN-Unit muss über `ConnectionID` mit genau dem gewählten LCN-Sendemodul verbunden sein.
