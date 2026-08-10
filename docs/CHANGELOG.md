# 0.5.2

- Visualisierung des Einzellichts an die gewünschte runde Symcon-Lichtoptik angepasst.
- Zentraler EIN/AUS-Knopf und runder Dimmregler bleiben erhalten.
- Neuer `100 %`-Schnellbutton direkt rechts neben dem Dimmregler.
- `100 %` verwendet exakt denselben geprüften `Brightness`-Aktionspfad wie der Dimmer.
- Native Sammeldarstellung `Licht` wird für die Modulinstanz nicht mehr automatisch gewählt, damit der zusätzliche Button nicht ausgeblendet wird.
- Keine Änderung an LCN-Tastenlogik, Rückmeldung, Dimmkennlinie, Gruppen- oder Zentralfunktionen.

# Changelog

## 0.5.1
- Visualisierung von `LCN Licht` als kompakte HTML-SDK-Kachel im Symcon-Stil.
- Vorhandene EIN/AUS-Schalterlogik unverändert; Status wird weiterhin über den LCN-Kurzbefehl geschaltet.
- Dimmer bleibt optional ein-/ausblendbar.
- Neuer `100 %`-Button direkt rechts neben dem Helligkeitsregler; verwendet denselben `SetLevel(100)`-Pfad wie der Slider.
- Keine zusätzliche Symcon-Variable für den 100-%-Button.
- Instanzname wird nicht im HTML wiederholt, damit Symcons eigener Kacheltitel ohne Überlagerung sichtbar bleibt.

## 0.5.0

- Auswahl **Leuchtmittel / Dimmart** für dimmbare Leuchten ergänzt
- **230-V LED-Spot direkt am LCN-Ausgang:** nutzbarer LCN-Bereich 30–100 % wird auf 0–100 % in der Symcon-Visu skaliert
- beim 230-V-Spot bedeutet Regler 0 % = LCN 30 % (kleinste nutzbare Leuchtstufe); AUS bleibt ausschließlich der Status-/Memory-Kurzbefehl
- **LED-Panel / Controller über LCN-AO1R:** lineare 0–100-%-Übertragung ohne Skalierung
- Rückmeldung `Intensity` wird abhängig von der gewählten Dimmart in den Visualisierungswert zurückgerechnet
- bestehende 0.4.x-Instanzen migrieren standardmäßig auf 230-V-LED-Spot, damit das getestete Wohnzimmer-Verhalten erhalten bleibt
- keine Änderung an Gruppen-, Zentral-, Memory- oder GT8-Logik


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
