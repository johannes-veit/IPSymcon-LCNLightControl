# Changelog

## 0.4.0

- automatische LCN-Rückmeldeerkennung entfernt
- native `Intensity/Intensität` muss eindeutig manuell gewählt werden
- zweite `Status`-Rückmeldung vollständig aus der Lichtlogik entfernt
- Status- und Dimm-Aktionen aktualisieren die eigenen Symcon-Variablen nach erfolgreichem Sendebefehl sofort
- echte externe LCN-Intensity-Änderungen bleiben maßgeblich und überschreiben den lokalen Zustand
- VM_UPDATE-Wiederholungen ohne echte Wertänderung werden ignoriert
- Validierung verhindert Auswahl einer falschen bzw. eigenen Modulvariable als Rückmeldung
- keine Timer, kein periodisches Polling, keine Sollwertnachführung

## 0.3.2

- automatische Suche der LCN-Unit über ConnectionID ergänzt (in 0.4.0 wieder entfernt, da nicht zuverlässig genug)
