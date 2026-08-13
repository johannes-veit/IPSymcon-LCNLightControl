# IPSymcon LCN Light Control 0.5.12

Gesamtbibliothek mit allen drei Modulen:

- **LCN Licht** – unverändert gegenüber 0.5.11.
- **LCN Lichtgruppe** – zusätzlich 3 Sekunden sichtbares Feedback **„Befehl gesendet“** nach Gruppenbetätigung.
- **LCN Befehl** – optional auswählbare LCN-Lichtinstanzen werden mit aktuellem **AN/AUS**-Status in der Kachel aufgelistet; nach erfolgreichem Impuls erscheint 3 Sekunden **„Befehl gesendet“**.

Der Zentralbefehl bleibt zustandslos: jeder Druck sendet erneut exakt denselben konfigurierten LCN-Kurzbefehl. Die ausgewählten Lichter der Statusliste werden vom Modul nicht direkt geschaltet.
