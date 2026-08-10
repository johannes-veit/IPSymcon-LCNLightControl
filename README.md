# LCN Light Control für IP-Symcon 9

## Version 0.3.2

Version 0.3.2 behebt die Rückmeldeerkennung der nativen LCN-Ausgänge. Die vom LCN-Konfigurator erzeugten `LCN Unit`-Instanzen müssen im logischen Objektbaum **nicht** unter dem gewählten LCN-Modul liegen. Das Modul sucht deshalb alle nativen `LCN Unit`-Instanzen und ordnet sie über deren reale `ConnectionID` dem gewählten LCN-Modul zu. Anschließend werden `Unit = 0` und der konfigurierte Ausgangskanal geprüft.

Damit ist die native LCN-Variable `Intensity` wieder die verlässliche Quelle für den Istzustand eines Ausgangs:

- `0 %` → AUS
- `> 0 %` → EIN
- Wert `0..100 %` → Helligkeit

Die physische GT8-/LCN-Bedienung bleibt maßgeblich. Symcon erzwingt keinen gespeicherten Sollwert.

## Updateprinzip

Bibliotheks-GUID, Modul-GUIDs und Prefixe bleiben unverändert. Der **gesamte Inhalt des GitHub-Repository-Ordners** kann bei einem Update durch den Inhalt dieser Version ersetzt werden. Den lokalen `.git`-Ordner von GitHub Desktop nicht löschen.

## 1. LCN Licht (`LCNLight`)

### Konfiguration

- **LCN-Modul** – Ziel-/Sendemodul, z. B. M31
- **Tastentabelle A–D**
- **Taste 1–8**
- **Ausgang 1–4**
- **Dimmbar: Ja/Nein**

Unter **Rückmeldung / Diagnose** gibt es zwei optionale Fallbacks:

- native LCN-Ausgangsinstanz manuell auswählen
- native `Intensity`-Variable manuell auswählen

Normalerweise sind beide Felder leer; die Zuordnung erfolgt automatisch über `ConnectionID`, `Unit` und `Channel`.

### EIN/AUS

Die Symcon-Variable **Status** sendet beim Betätigen exakt einen virtuellen LCN-Kurzbefehl. Beispiel A3:

`TS K---00100000`

Die eigentliche Memory-/Rampenlogik bleibt in LCN-Pro. Das Modul setzt bei EIN/AUS weder 0 % noch 100 % direkt auf den Ausgang.

### Dimmen

Bei `Dimmbar = Ja` werden zusätzlich angelegt:

- **Dimmen** – kleiner Schalter zum Ein-/Ausblenden des Reglers
- **Helligkeit** – nativer 0–100-%-Schieberegler

Der Prozentwert wird einmalig als PCK-Ausgangsbefehl gesendet, z. B. 33 % an Ausgang 1 als:

`A1` + `DI033000`

Es gibt keine Sollwertnachführung und keine Rampeneinstellung im Modul.

### Rückmeldung

Für einen normalen LCN-Ausgang (`LCN Unit`, `Unit = 0`) ist die native `Intensity`-Variable maßgeblich. Das Modul übernimmt jede Änderung dieser Variable – egal ob der Ausgang durch Symcon, GT8 oder eine andere LCN-Logik verändert wurde.

Falls die automatische Erkennung nicht gelingt, wird die Instanz auf Fehlerstatus gesetzt. Dann kann unter **Rückmeldung / Diagnose** die native Ausgangsinstanz oder direkt deren `Intensity`-Variable ausgewählt werden.

Der Button **„Ausgangsstatus jetzt abfragen“** führt nur auf ausdrücklichen Benutzerwunsch `LCN_RequestStatus()` für das gewählte LCN-Modul aus. Nach Schalt- oder Dimmbefehlen wird keine automatische Statusabfrage ausgelöst.

### Native Visualisierung

`LCN Licht` verwendet die normale IP-Symcon-Visualisierung. Sichtbare Variablen:

- **nicht dimmbar:** `Status`
- **dimmbar, Regler zugeklappt:** `Status` + `Dimmen`
- **dimmbar, Regler eingeblendet:** `Status` + `Dimmen` + `Helligkeit`

## 2. LCN Lichtgruppe (`LCNLightGroup`)

Mehrere `LCNLight`-Instanzen können zu einer Gruppe zusammengefasst werden.

- `EIN`: nur bestätigte AUS-Leuchten erhalten ihren normalen KURZ-/Memory-Befehl
- `AUS`: nur bestätigte EIN-Leuchten erhalten ihren normalen KURZ-/Memory-Befehl
- unbekannter Zustand wird nicht blind getoggelt
- zwischen tatsächlich erforderlichen Telegrammen liegen 50 ms
- **kein 100-%-Panikwert**

Damit bleiben die in LCN gespeicherten Memory-Dimmwerte erhalten.

## 3. LCN Befehl (`LCNCommand`)

Für bereits in LCN-Pro vorhandene Zentralfunktionen wie **Zentral AUS**:

- Sendemodul
- Tastentabelle
- Taste

Kein Ausgang und keine Rückmeldevariable erforderlich. Die Instanz sendet nur den virtuellen Kurzbefehl.

## Empfohlener Test nach Update auf 0.3.2

Für `M31 / A3 / Ausgang 1`:

1. Bibliothek aktualisieren.
2. vorhandene `LCN Licht`-Instanz öffnen.
3. prüfen: `M31`, `A`, `3`, `Ausgang 1`, `Dimmbar`.
4. **Übernehmen**.
5. Status der bereits geschalteten Lampe prüfen.
6. über `Status` EIN/AUS schalten und mehrere Sekunden beobachten.
7. am GT8 EIN/AUS bzw. dimmen und prüfen, ob die Symcon-Rückmeldung folgt.
8. `Dimmen` einschalten; der Helligkeitsregler muss erscheinen.
9. einmal z. B. 30 % senden und auf echte LCN-Rückmeldung warten.
10. anschließend wieder am GT8 bedienen; Symcon darf keinen alten Sollwert zurückstellen.

## Regressionstests

Unter `tests/` werden u. a. geprüft:

- TS-Codierung A3 → `K---00100000`
- native Visualisierung für `LCNLight`
- Update-/Migrationspfad von 0.2.x
- Zuordnung Ausgang 1–4
- Rückmeldung aus `Intensity`
- kein optimistisches Umschalten
- kein automatischer Statusrequest unmittelbar nach Schalt-/Dimmbefehl
- Dimmen 33 % → exakt `A1` / `DI033000`
- kein Aufruf von `LCN_SetIntensity()`
- kein `RequestAction()` auf der nativen LCN-Ausgangsvariable
- `LCN_RequestStatus()` nur bei manueller Diagnose, niemals automatisch nach Benutzeraktionen
- Gruppenbefehle nur über Memory-Kurzbefehl, niemals 100 %
- unveränderte GUIDs und Prefixe
