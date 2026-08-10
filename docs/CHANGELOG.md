# Changelog

## 0.1.0

- Erste Testversion
- Einzellicht mit virtuellem LCN-Kurzbefehl
- optionaler 0–100-%-Dimmer in der HTML-Kachel
- echte LCN-Rückmeldung ohne doppelte Statusvariable
- Lichtgruppen mit zustandsabhängigem Memory-Kurzbefehl und 50-ms-Entzerrung
- universeller LCN-Zentralbefehl ohne Ausgang

## 0.1.1
- library.json an das offizielle IP-Symcon-Schema angepasst.
- compatibility.version von Zahl auf String "9.0" korrigiert.
- Nicht dokumentierte Felder aus library.json entfernt und url ergänzt.

## 0.1.2
- HTML-SDK-Aktivierung korrigiert: `SetVisualizationType(1)` statt der in IP-Symcon nicht definierten Konstante `INSTANCE_VISUALIZATION_TYPE_HTML`.
- Korrektur in allen drei Instanztypen (LCN Licht, LCN Lichtgruppe, LCN Befehl).
