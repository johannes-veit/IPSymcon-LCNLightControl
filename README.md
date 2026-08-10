# LCN Light Control für IP-Symcon 9

Version **0.1.0** – erste Testversion.

Die Bibliothek bildet LCN-Lichtbedienung so ab, dass die vorhandene LCN-Pro-Logik maßgeblich bleibt. Physische GT-Taster arbeiten unabhängig von IP-Symcon weiter und werden von Symcon nicht nachgeregelt.

## Enthaltene Instanzen

### 1. LCN Licht (`LCNLight`)

Für eine einzelne Leuchte.

Konfiguration:

- **LCN-Sendemodul (Splitter)** – das LCN-Modul, über das der virtuelle Tastenbefehl gesendet wird
- **Tastentabelle A–D**
- **Taste 1–8**
- **LCN-Ausgang** – native LCN-Geräteinstanz des Ausgangs
- **Dimmbar: Ja/Nein**
- optional eine manuell gewählte Rückmeldevariable; normalerweise wird sie automatisch erkannt

Verhalten:

- Tippen auf die Lichtkachel: virtueller **KURZ**-Tastenbefehl an LCN
- EIN/AUS/Memory/Rampen bleiben in **LCN-Pro**
- bei `Dimmbar = Ja` kann in der Kachel mit einem kleinen Schalter der 0–100-%-Slider eingeblendet werden
- der Slider setzt den LCN-Ausgang einmalig auf den gewünschten Prozentwert
- anschließend gibt es **keine Sollwert-Nachführung** durch Symcon
- Änderungen über GT8 werden über die echte LCN-Rückmeldung in der Kachel angezeigt

### 2. LCN Lichtgruppe (`LCNLightGroup`)

Fasst mehrere `LCNLight`-Instanzen zusammen.

- `EIN`: nur Leuchten, die laut echter Rückmeldung AUS sind, erhalten ihren normalen KURZ-/Memory-Befehl
- `AUS`: nur Leuchten, die laut echter Rückmeldung EIN sind, erhalten ihren normalen KURZ-/Memory-Befehl
- zwischen tatsächlich notwendigen Einzelbefehlen liegen intern **50 ms**
- keine Gruppen-Helligkeit, kein 100-%-Panikwert und keine Sollwert-Nachführung

Damit eignet sich eine Gruppe z. B. für **Paniklicht EIN**, ohne die LCN-Memory-Dimmwerte durch einen 100-%-Befehl zu ersetzen.

### 3. LCN Befehl (`LCNCommand`)

Universeller virtueller LCN-Kurzbefehl ohne Ausgang und ohne Rückmeldung.

Geeignet z. B. für ein bereits in LCN-Pro programmiertes **Zentral AUS**:

- Sendemodul auswählen
- Tastentabelle auswählen
- Taste auswählen
- Kachel löst nur diesen einen LCN-Kurzbefehl aus

## Variablenverbrauch

Die Bibliothek erzeugt in Version 0.1.0 **keine zusätzlichen Statusvariablen**.

Die `LCNLight`-Kachel liest die bereits vorhandene native LCN-Ausgangsrückmeldung. Die HTML-Kacheln werden direkt über das IP-Symcon HTML-SDK aktualisiert. Dadurch werden keine doppelten Status-/Helligkeitsvariablen angelegt.

## LCN-Kurzbefehl

Das Modul erzeugt für virtuelle Tasten das 12-stellige TS-Datenfeld. Beispiel:

- Tabelle A, Taste 3 -> `TS K---00100000`

Vor dem Anlegen vieler Instanzen zuerst **eine einzelne Testleuchte** verwenden und im Debug prüfen, ob der erwartete LCN-Kurzbefehl ankommt.

## Dimmer-Slider und Rampen

Es gibt bewusst **keinen Rampenparameter** in der Modulkonfiguration.

Der normale EIN/AUS-Befehl läuft über die in LCN-Pro programmierte Taste und damit über die dort hinterlegte Memory-/Rampenlogik.

Für einen frei gewählten Sliderwert verlangt die IP-Symcon-Funktion `LCN_SetIntensity()` technisch einen Rampenparameter. Das Modul verwendet intern fest `0` (= sofort) und stellt diesen Wert nicht als Konfiguration bereit. Dadurch wird keine zweite Rampenlogik in Symcon gepflegt.

## Installation als lokale Bibliothek

1. Ordner `IPSymcon-LCNLightControl` in den IP-Symcon-Modulordner kopieren.
2. Module neu laden bzw. IP-Symcon neu starten.
3. Instanz **LCN Licht** anlegen.
4. Erst eine einzelne Leuchte konfigurieren und testen.
5. Danach weitere Leuchten, Gruppen und ggf. **LCN Befehl** für Zentralfunktionen anlegen.

## Empfohlener erster Test

Für das Beispiel `M31 / A3 / Ausgang 1`:

1. `LCN Licht` anlegen.
2. Sendemodul = native LCN-Splitterinstanz von M31.
3. Tabelle = `A`.
4. Taste = `3`.
5. Ausgang = native LCN-Ausgangsinstanz für Ausgang 1.
6. Dimmbar aktivieren.
7. Übernehmen.
8. Prüfen, ob die Kachel den tatsächlichen Ausgangszustand anzeigt.
9. Einmal auf das Lampensymbol tippen und prüfen, ob sich die Leuchte exakt wie bei GT8-KURZ verhält.
10. GT8 betätigen und prüfen, ob die Kachel anschließend nur den neuen Zustand übernimmt.
11. Erst danach den optionalen Slider testen.

## Sicherheit / Verhalten bei fehlender Rückmeldung

Ein manueller Kacheldruck (`Toggle`) kann den konfigurierten virtuellen LCN-Tastenbefehl auch dann senden, wenn keine Rückmeldung erkannt wird.

Eine **definierte Gruppenaktion EIN/AUS** wird für eine Leuchte ohne gültige Rückmeldung dagegen nicht ausgeführt. Das verhindert, dass ein unbekannter Zustand durch einen Toggle versehentlich in die falsche Richtung geschaltet wird.
