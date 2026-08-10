# LCN Light Control für IP-Symcon 9

## Version 0.5.1

Version 0.5.1 ergänzt für dimmbare Leuchten eine Auswahl der **Leuchtmittel-/Dimmart**. Damit kann dieselbe Symcon-Visualisierung 0–100 % verwenden, obwohl unterschiedliche LCN-/Leuchtmittel-Kombinationen einen unterschiedlichen technisch nutzbaren Ausgangsbereich haben.

Die in Version 0.4.0 stabilisierte Grundlogik bleibt erhalten:

- EIN/AUS ausschließlich über virtuellen LCN-Kurzbefehl / Memory-Taste
- GT8 und die LCN-Programmierung bleiben maßgeblich
- keine Rampeneinstellung in Symcon
- keine Sollwertnachführung
- kein periodisches Polling
- native LCN-`Intensity / Intensität` wird weiterhin einmal manuell als Rückmeldung ausgewählt
- Lichtgruppen senden nur normale Memory-Kurzbefehle
- Zentralbefehle benötigen weiterhin keinen Ausgang

## 1. LCN Licht (`LCNLight`)

### Konfiguration

- **LCN-Modul** – Ziel-/Sendemodul, z. B. M31
- **Tastentabelle A–D**
- **Taste 1–8**
- **Ausgang 1–4**
- **Dimmbar: Ja/Nein**
- **Leuchtmittel / Dimmart**
- **LCN Intensität / Intensity** – native Rückmeldevariable des zugehörigen Ausgangs

### Leuchtmittel / Dimmart

#### A) 230 V LED-Spot direkt am LCN-Ausgang

Für die getesteten 230-V-LED-Spots ist der Bereich unter 30 % praktisch nicht nutzbar. Deshalb wird dieser Bereich in Symcon vollständig ausgeblendet.

Die Visualisierung bleibt trotzdem bei **0–100 %**:

- Visu 0 % → LCN 30 %
- Visu 50 % → LCN 65 %
- Visu 100 % → LCN 100 %

Die Umrechnung erfolgt linear innerhalb des nutzbaren Bereichs 30–100 %.

**Wichtig:** Beim 230-V-Spot bedeutet `0 %` am Helligkeitsregler die **kleinste nutzbare Leuchtstufe**, nicht AUS. AUS wird weiterhin ausschließlich über den Schalter **Status** ausgelöst. Dadurch bleibt die LCN-Memory-Tastenlogik unverändert.

Die Rückmeldung wird ebenfalls zurückgerechnet:

- LCN 30 % → Visu 0 %
- LCN 65 % → Visu 50 %
- LCN 100 % → Visu 100 %

LCN-Werte unter 30 % werden als nicht nutzbarer Bereich behandelt und in der Visualisierung als 0 % / effektiv AUS dargestellt.

#### B) LED-Panel / Controller über LCN-AO1R

Hier erfolgt keine Skalierung:

- Visu 0 % → LCN 0 %
- Visu 50 % → LCN 50 %
- Visu 100 % → LCN 100 %

Die native Rückmeldung wird ebenfalls linear 1:1 übernommen.

### EIN/AUS

Die Symcon-Variable **Status** sendet beim Betätigen exakt einen virtuellen LCN-Kurzbefehl. Beispiel A3:

`TS K---00100000`

Die eigentliche Memory-/Rampenlogik bleibt vollständig in LCN-Pro. Das Modul setzt beim normalen EIN/AUS-Befehl keinen direkten Prozentwert auf den Ausgang.

### Dimmen

Bei `Dimmbar = Ja` werden zusätzlich angelegt:

- **Dimmen** – kleiner Schalter zum Ein-/Ausblenden des Reglers
- **Helligkeit** – nativer 0–100-%-Schieberegler

Der Wert wird abhängig von der gewählten Leuchtmittelart umgerechnet und anschließend einmalig per PCK an den gewählten LCN-Ausgang gesendet. Es gibt keine spätere Nachregelung.

### Rückmeldung / GT8-Vorrang

Die manuell ausgewählte native LCN-`Intensity` bleibt die externe Istquelle. Eingehende LCN-Werte werden abhängig von der gewählten Dimmart in den Visualisierungswert umgerechnet.

Eine echte Änderung durch GT8 oder eine andere LCN-Funktion wird damit weiterhin von Symcon übernommen. Unveränderte Wiederholungsmeldungen werden ignoriert.

## 2. LCN Lichtgruppe (`LCNLightGroup`)

Mehrere `LCNLight`-Instanzen können zusammengefasst werden.

- `EIN`: nur als AUS bekannte Leuchten erhalten den normalen KURZ-/Memory-Befehl
- `AUS`: nur als EIN bekannte Leuchten erhalten den normalen KURZ-/Memory-Befehl
- unbekannte Zustände werden nicht blind getoggelt
- 50 ms Abstand zwischen tatsächlich notwendigen Telegrammen
- kein 100-%-Panikwert

Die neue Dimmkennlinie verändert die Gruppenlogik nicht.

## 3. LCN Befehl (`LCNCommand`)

Für bereits in LCN-Pro vorhandene Zentralfunktionen, z. B. **Zentral AUS**:

- Sendemodul
- Tastentabelle
- Taste

Kein Ausgang und keine Rückmeldung erforderlich.

## Update von 0.4.0

Bibliotheks-GUID, Modul-GUIDs und Prefixe sind unverändert. Vorhandene Instanzen bleiben erhalten.

Bei bestehenden 0.4.x-Instanzen wird als neue Dimmart standardmäßig **230 V LED-Spot direkt am LCN-Ausgang** gesetzt. Das entspricht der bisher getesteten Wohnzimmer-Konfiguration. Räume mit AO1R müssen anschließend einmal auf **LED-Panel / Controller über LCN-AO1R** umgestellt werden.

Der komplette Inhalt dieses Ordners kann wieder den Inhalt des lokalen GitHub-Repository-Ordners ersetzen. Den `.git`-Ordner von GitHub Desktop nicht löschen.

## Empfohlener Test nach dem Update

### Wohnzimmer / 230-V-Spots

1. Instanz öffnen.
2. `Dimmbar = Ja` prüfen.
3. `Leuchtmittel / Dimmart = 230 V LED-Spot direkt am LCN-Ausgang` wählen.
4. Rückmeldevariable `Intensity / Intensität` kontrollieren.
5. Übernehmen.
6. Dimmer auf 0 % stellen: LCN erhält 30 %, Lampe bleibt auf kleinster nutzbarer Helligkeit EIN.
7. Dimmer auf 50 % stellen: LCN erhält 65 %.
8. Dimmer auf 100 % stellen: LCN erhält 100 %.
9. AUS weiterhin über `Status` testen.
10. GT8 dimmen und kontrollieren, dass der zurückgemeldete LCN-Wert korrekt auf 0–100 % zurückgerechnet wird.

### Raum mit AO1R

1. `Leuchtmittel / Dimmart = LED-Panel / Controller über LCN-AO1R` wählen.
2. 0 %, 50 % und 100 % testen.
3. Die Werte müssen 1:1 an LCN gesendet und 1:1 zurückgemeldet werden.

## Regressionstests 0.5.1

Geprüft werden unter anderem:

- PHP-Syntax und JSON-Struktur
- unveränderte GUIDs und Prefixe
- TS-Codierung A3 → `K---00100000`
- 230-V-Spot: Visu 0 % → LCN 30 %
- 230-V-Spot: Visu 50 % → LCN 65 %
- 230-V-Spot: Visu 100 % → LCN 100 %
- 230-V-Spot: LCN 65 % → Visu 50 %
- AO1R: lineare 0–100-%-Übertragung
- Statusverhalten bei Spot-Mindesthelligkeit
- keine Änderung an Lichtgruppen- oder Zentralbefehlslogik
- keine Verwendung von `LCN_SetIntensity()` oder nativer `RequestAction()` für das Dimmen

## Neu in 0.5.1

Bei dimmbaren Leuchten besitzt die Visualisierung jetzt rechts neben dem Helligkeitsregler einen direkten **100-%-Button**. Er setzt die visuelle Helligkeit über denselben geprüften Dimmweg wie der Slider auf 100 %. Für 230-V-LED-Spots entspricht dies LCN 100 %, beim AO1R ebenfalls 100 %. Der Button benötigt keine zusätzliche Symcon-Variable.

Der EIN/AUS-Schalter und der kleine Schalter zum Einblenden des Dimmers bleiben erhalten. Der Instanzname wird nur von Symcon selbst angezeigt und nicht zusätzlich innerhalb der HTML-Darstellung gerendert.
