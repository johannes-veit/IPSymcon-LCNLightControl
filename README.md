# IPSymcon LCN Light Control 0.5.13

Vollständige IP-Symcon-Bibliothek mit `LCNLight`, `LCNLightGroup` und `LCNCommand`.

## Änderungen 0.5.13

- Externe GT8-/LCN-Änderungen werden über jede `VM_UPDATE`-Meldung der manuell zugeordneten nativen LCN-`Intensity`-Variable erkannt.
- Der aktuelle Wert wird dabei immer direkt mit `GetValue()` gelesen; das undokumentierte `MessageSink`-`$Data` wird nicht mehr interpretiert.
- Unveränderte Wiederholungen desselben nativen Intensity-Rohwerts werden ignoriert, damit keine alten 0-%-Werte einen gerade ausgeführten Symcon-Befehl zurücksetzen.
- `LCN Befehl` / Zentral AUS listet automatisch alle vorhandenen `LCN Licht`-Instanzen mit AN/AUS-Status auf. Eine manuelle Mitgliederliste ist nicht mehr nötig.
- `Befehl gesendet` bei LCN Befehl und Lichtgruppe bleibt erhalten.
- Einzellicht-, Dimmkennlinien-, Gruppen- und Panik-Visualisierungslogik bleibt ansonsten unverändert.
