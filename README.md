# IPSymcon LCN Light Control 0.6.1

Vollständige IP-Symcon-Bibliothek mit LCN Licht, LCN Lichtgruppe und LCN Befehl.

## Relaismodus

Der LCN-Kurzbefehl kann von einem Sendemodul (z. B. M111/A3) an ein anderes LCN-Modul mit SR6/R6H/R2H-Relais (z. B. M194/Relais 1) gesendet werden. Die native boolesche Statusvariable dieses Relais wird als Rückmeldung gewählt. Sendemodul und Aktormodul müssen nicht identisch sein.

Die Rückmeldung wird technisch validiert: native LCN-Unit -> ConnectionID -> gültiges LCN-Aktormodul. Statusabfragen werden automatisch an das tatsächliche Aktormodul gesendet.

Bestehende Ausgangsinstanzen werden durch das Update nicht in den Relaismodus migriert.
