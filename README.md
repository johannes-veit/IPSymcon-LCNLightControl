# LCN Light Control 0.5.11

## Änderung gegenüber 0.5.10

- **LCN Befehl** verwendet in der Visualisierung jetzt denselben großen grünen Rundbutton und dieselbe Position wie ein Einzellicht.
- Die Instanz ist ein reiner **Impulstaster ohne Zustand**: kein Lichtkranz, kein Umschalten, keine Statusvariable.
- Jeder Tastendruck sendet erneut exakt denselben konfigurierten LCN-Kurzbefehl, z. B. für `Zentral AUS`.
- Einzellicht- und Lichtgruppenlogik aus 0.5.10 wurden nicht verändert.

# IPSymcon LCN Light Control 0.5.10

Änderung gegenüber 0.5.9:

- Lichtgruppen, deren Instanzname `panik` enthält (Groß-/Kleinschreibung egal), erhalten einen gedämpft roten Powerbutton.
- Alle anderen Lichtgruppen behalten den bisherigen grünen/türkisen Powerbutton.
- Nur die Farbe des Gruppen-Powerbuttons ändert sich; Schaltlogik, Lichtkranz, Mitgliederstatus und Einzellichter bleiben unverändert.
