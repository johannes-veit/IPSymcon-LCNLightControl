# IP-Symcon LCN Light Control 0.5.14

Gesamtbibliothek mit LCN Licht, LCN Lichtgruppe und LCN Befehl.

## 0.5.14

- Externe GT8-/LCN-Schalt- und Dimmänderungen werden zusätzlich aktiv abgesichert.
- Eine einzige LCN-Lichtinstanz wird automatisch als Polling-Master gewählt.
- Der Master fragt alle von LCN-Licht verwendeten LCN-Module alle 3 Sekunden mit `LCN_RequestStatus()` ab.
- Mehrere Lichter auf demselben LCN-Modul erzeugen pro Zyklus nur eine Statusabfrage.
- Zwischen Statusabfragen werden 35 ms Busabstand eingehalten.
- Nach der Abfrage lesen alle Lichtinstanzen ihre manuell zugewiesene native `Intensity` erneut ein.
- Spontane LCN/PCHK-Rückmeldungen über `MessageSink` bleiben weiterhin der schnellste Weg.
- Keine zusätzlichen Statusvariablen.
- Einzellicht-, Gruppen-, Panik-, Zentral-Aus- und Visualisierungslogik aus 0.5.13 bleibt erhalten.

Die aktive Statusabfrage ist ein Fallback für Anlagen, bei denen externe LCN-Befehle die native Symcon-Intensity nicht zuverlässig spontan aktualisieren.
