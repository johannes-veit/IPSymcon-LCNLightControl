# LCN Light Control 0.5.15

Gesamtbibliothek für IP-Symcon 9.0.

## Änderung 0.5.15

- Externe GT8-/LCN-Befehle werden jetzt über die beiden nativen Variablen derselben LCN-Ausgangsinstanz ausgewertet.
- Die manuell ausgewählte `Intensität / Intensity` bleibt die Zuordnung.
- Die native `Status`-Variable wird automatisch als exakter Geschwisterknoten derselben Ausgangsinstanz ermittelt.
- `Status` bestimmt EIN/AUS, `Intensity` den Dimmwert. Bei zeitversetzten Meldungen wird die jeweils neuere native Rückmeldung berücksichtigt.
- Wiederholte unveränderte native Werte dürfen einen zuvor lokal gesetzten Zustand nicht zurücksetzen.
- Einzellicht-Visualisierung, Dimmkennlinien, Lichtgruppen, Panik-Farbe und LCN-Befehl/Zentral-Aus bleiben erhalten.
