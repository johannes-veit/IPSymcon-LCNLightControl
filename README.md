# IPSymcon LCN Light Control 0.5.8

## Lichtgruppe 0.5.8

Die Lichtgruppen-Funktion wurde gezielt überarbeitet. Die funktionierende Einzellicht-, Dimm-, Rückmelde- und Zentralbefehl-Logik aus 0.5.7 bleibt unverändert.

### Visualisierung

- Großer runder Powerbutton an derselben Position wie bei `LCN Licht`.
- Keine Dimmfunktion, kein Rundbogen und kein 100-%-Button in der Gruppe.
- Gleiche reservierte Geometrie auf Desktop und Smartphone, damit Powerbuttons mehrerer Kacheln in einer Flucht stehen.
- Gelber Lichtkranz: stark bei `alle EIN`, schwächer bei gemischtem Zustand, aus bei `alle AUS`.
- Kleine Mitgliederliste mit Instanzname und aktuellem Status `EIN`, `AUS` oder `?`.

### Gruppenbedienung

- Erster Druck des Gruppen-Powerbuttons: **alle EIN**.
- Zweiter Druck: **alle AUS**.
- Danach abwechselnd EIN / AUS.
- Der nächste Zielzustand hängt bewusst nicht vom aktuellen Mischzustand der Gruppe ab. Das ist insbesondere für eine Panik-Lichtgruppe eindeutig.
- Bereits im Zielzustand befindliche Lichter erhalten keinen unnötigen Toggle-Befehl.
- Benötigte LCN-Kurzbefehl-Telegramme werden nacheinander mit 100 ms Abstand gesendet.
- Es werden niemals 100-%- oder andere Dimmwerte durch die Gruppe gesendet; die LCN-Memorywerte der Einzellichter bleiben erhalten.
- Ist der Status eines Mitglieds unbekannt, wird es nicht blind getoggelt und in der Kachel mit `?` gekennzeichnet.

### Update

Den kompletten Inhalt des Ordners `IPSymcon-LCNLightControl` in das vorhandene lokale GitHub-Repository kopieren und die vorhandenen Dateien ersetzen. Den `.git`-Ordner nicht löschen. Danach Commit, Push und in IP-Symcon die Bibliothek aktualisieren.
