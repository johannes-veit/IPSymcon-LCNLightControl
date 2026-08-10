# LCN Light Control für IP-Symcon 9

Version **0.2.1** – Korrektur von Rückmeldung und Dimmerpfad nach Praxistest von 0.2.0.

Die Bibliothek bildet LCN-Lichtbedienung so ab, dass **LCN-Pro und die physischen GT-Taster maßgeblich bleiben**. Symcon sendet bei EIN/AUS nur den programmierten virtuellen LCN-Kurzbefehl und regelt anschließend nichts nach.

## Updateprinzip

Die Bibliotheks-GUIDs, Modul-GUIDs und Prefixe bleiben unverändert. Für ein Update kann deshalb der **gesamte Inhalt des lokalen GitHub-Repository-Ordners** durch den Inhalt dieser Version ersetzt werden. Danach in GitHub Desktop committen/pushen und in IP-Symcon die Bibliothek aktualisieren.

Ein Bibliotheksupdate löst **keine Lichtschaltung** aus. Neue interne Attribute werden über `Migrate()` ergänzt; neue sichtbare Statusvariablen werden in `ApplyChanges()` angelegt.

## 1. LCN Licht (`LCNLight`)

Für eine einzelne Leuchte.

Konfiguration:

- **LCN-Sendemodul** – das native LCN-Modul, über das der virtuelle Tastenbefehl gesendet wird
- **Tastentabelle A–D**
- **Taste 1–8**
- **LCN-Ausgang** – native LCN-Ausgangs-/Geräteinstanz
- **Dimmbar: Ja/Nein**
- optional eine manuelle Rückmeldevariable für Sonderfälle

Verhalten:

- Tippen auf die Lichtkachel: genau ein virtueller **KURZ**-Tastenbefehl an LCN
- EIN/AUS, Memory und die am GT8 verwendeten Rampen bleiben in **LCN-Pro**
- keine optimistische Statusänderung nach einem Symcon-Befehl; der echte LCN-Istwert bleibt die Wahrheit
- native LCN-Rückmeldungen werden nur noch über die eindeutigen Idents `Intensity`/`Status` erkannt; keine heuristische Variablensuche
- bei dimmbaren Leuchten ist `Intensity` alleinige Quelle für EIN/AUS und 0–100 %; `Status` wird nicht mehr mit der Helligkeit vermischt
- Namensänderungen der Instanz werden in der Kachel ohne Neuaufbau übernommen

### Dimmbar

Bei `Dimmbar = Ja` erscheint in der Kachel der kleine Schalter **Dimmen**. Erst danach wird der lange horizontale 0–100-%-Slider eingeblendet.

Der Slider ruft **einmalig die Standardaktion der nativen LCN-`Intensity`-Variable** mit dem gewählten Prozentwert auf. Dadurch nutzt er denselben Symcon-Gerätepfad wie die originale LCN-Ausgangsbedienung und nicht mehr den fehlerhaften direkten `LCN_SetIntensity()`-Aufruf aus 0.2.0. Es gibt:

- keine Rampeneinstellung im Modul
- keinen gespeicherten Symcon-Sollwert
- keine Nachregelung
- keine 100-%-Erzwingung

Die Einblendung des Dimmers ist nur ein lokaler UI-Zustand und verbraucht keine IP-Symcon-Variable.

## Sichtbare Variablen

`LCN Licht` verwendet bewusst nur die nötigen Variablen:

- **nicht dimmbar:** `Status` (Boolean)
- **dimmbar:** `Status` (Boolean) + `Helligkeit` (Integer 0–100 %)

Die Variablen sind echte Modulvariablen im Objektbaum. Hilfszustände werden ausschließlich als interne Attribute gehalten.

## 2. LCN Lichtgruppe (`LCNLightGroup`)

Fasst mehrere vorhandene `LCNLight`-Instanzen zusammen.

- `EIN`: nur Leuchten, die laut gültiger Rückmeldung AUS sind, erhalten ihren normalen LCN-KURZ-/Memory-Befehl
- `AUS`: nur Leuchten, die laut gültiger Rückmeldung EIN sind, erhalten ihren normalen LCN-KURZ-/Memory-Befehl
- bei unbekanntem Zustand wird **nicht blind getoggelt**
- zwischen tatsächlich gesendeten Einzeltelegrammen liegen **50 ms**
- keine Gruppenhelligkeit und insbesondere **kein 100-%-Panikwert**

Damit eignet sich die Gruppe z. B. für **Paniklicht EIN**, ohne LCN-Memory-Dimmwerte zu verändern.

Die Gruppe besitzt nur eine sichtbare Integer-Statusvariable (`0 = AUS`, `1 = EIN`, `2 = GEMISCHT`, `3 = UNBEKANNT`).

## 3. LCN Befehl (`LCNCommand`)

Universeller virtueller LCN-Kurzbefehl **ohne Ausgang und ohne Statusvariable**.

Geeignet z. B. für ein bereits in LCN-Pro programmiertes **Zentral AUS**:

- Sendemodul auswählen
- Tastentabelle auswählen
- Taste auswählen
- die Kachel sendet nur diesen einen LCN-Kurzbefehl

## LCN-Kurzbefehl

Das Modul erzeugt das 12-stellige TS-Datenfeld. Beispiel:

- Tabelle A, Taste 3 → `TS K---00100000`

## Rückmeldung / Diagnose

Bei einem nativen LCN-Ausgang werden ausschließlich die eindeutigen Idents **`Intensity`/`INTENSITY`** und **`Status`/`STATUS`** verwendet. Eine heuristische Suche nach ähnlich benannten Variablen gibt es nicht mehr. Bei `Dimmbar = Ja` muss eine native `Intensity`-Variable vorhanden sein. Für Sonderfälle kann weiterhin explizit eine Rückmeldevariable gewählt werden.

Die Schaltkachel darf auch bei noch unbekannter Rückmeldung einen normalen KURZ-Tastendruck senden – genau wie ein physischer Taster. Eine **definierte Gruppenaktion EIN/AUS** wird bei unbekanntem Zustand dagegen nicht durch blindes Toggeln ersetzt.

Nach einer direkten Benutzeraktion wird genau einmal `LCN_RequestStatus()` ausgelöst, damit die native LCN-Rückmeldung synchronisiert wird. Gruppenaktionen lösen diese Zusatzabfrage bewusst nicht für jedes Mitglied aus. Es gibt kein Polling. Bei Bibliotheksupdates werden weiterhin keinerlei Hardwarebefehle oder Statusabfragen erzeugt.

## Empfohlener Test nach dem Update

Für das Beispiel `M31 / A3 / Ausgang 1`:

1. vorhandene Bibliothek auf 0.2.1 aktualisieren
2. vorhandene `LCN Licht`-Instanz öffnen und **Übernehmen**
3. prüfen, ob unter der Instanz `Status` und bei dimmbarer Leuchte zusätzlich `Helligkeit` sichtbar sind
4. prüfen, ob der aktuelle LCN-Zustand korrekt übernommen wird
5. GT8 kurz betätigen und Status/Kachel beobachten
6. über die Kachel EIN/AUS testen
7. erst danach **Dimmen** einblenden und einen einzelnen Prozentwert testen
8. anschließend wieder am GT8 bedienen; Symcon darf den GT8-Wert nicht zurückstellen

## Tests im Repository

Unter `tests/` liegen Regressionstests für:

- TS-Tastencodierung
- unveränderte GUIDs/Prefixe und Bibliotheksstruktur
- Rückmeldeverarbeitung `STATUS` + `INTENSITY`
- kein optimistisches Zurückschreiben eines Slider-Sollwerts
- Vermeidung kurzer 0-%-/AUS-Anzeigen bei asynchroner LCN-Rückmeldung
- Gruppen-EIN/AUS ohne 100-%-Befehl
- Zentralbefehl
- Syntax-/Strukturprüfung der Bibliothek
