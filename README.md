# LCN Light Control für IP-Symcon 9

## Version 0.3.1

Statuskorrektur: native LCN-`Status`-Rückmeldung ist für EIN/AUS maßgeblich; `Intensity` wird nur noch für die Helligkeit verwendet. Ein verspätetes `Intensity=0` kann eine weiterhin eingeschaltete Leuchte dadurch nicht mehr fälschlich auf AUS setzen.

Version **0.3.0** – Umbau der Einzellicht-Steuerung auf native IP-Symcon-Visualisierung und direkten PCK-Dimmbefehl.

Die Bibliothek bildet LCN-Lichtbedienung so ab, dass **LCN-Pro und die physischen GT-Taster maßgeblich bleiben**. Symcon sendet bei EIN/AUS nur den programmierten virtuellen LCN-Kurzbefehl. Es gibt keinen Sollwert, der später erneut erzwungen wird.

## Updateprinzip

Bibliotheks-GUID, Modul-GUIDs und Prefixe bleiben unverändert. Der **gesamte Inhalt des GitHub-Repository-Ordners** kann bei einem Update durch den Inhalt dieser Version ersetzt werden. Den lokalen `.git`-Ordner von GitHub Desktop nicht löschen.

Vorhandene `LCN Licht`-Instanzen aus 0.1/0.2 bleiben erhalten. `Migrate()` ergänzt die neue Ausgangsnummer und leitet sie bei einer alten nativen `OutputInstance` nach Möglichkeit automatisch aus deren Kanal ab.

## 1. LCN Licht (`LCNLight`)

### Konfiguration

- **LCN-Modul** – Ziel-/Sendemodul, z. B. M31
- **Tastentabelle A–D**
- **Taste 1–8**
- **Ausgang 1–4**
- **Dimmbar: Ja/Nein**
- optional eine manuell gewählte native `Intensity`-Rückmeldevariable, falls die automatische Zuordnung im Objektbaum nicht gelingt

Beispiel aus LCN-Pro:

- M31
- A3
- Ausgang 1
- `Kurz`: Memory-Taster
- `Lang`: Umschalten/Dimmen
- `Los`: Rampe stop

Die Lang-/Los-/Rampenlogik bleibt vollständig in LCN-Pro.

### EIN/AUS

Die native Symcon-Variable **Status** sendet beim Betätigen exakt einen virtuellen LCN-Kurzbefehl. Beispiel A3:

`TS K---00100000`

Das Modul setzt den Ausgang bei EIN/AUS weder auf 0 % noch auf 100 %. Dadurch bleibt der LCN-Memorywert erhalten.

Nach einem EIN/AUS-Befehl wird **keine sofortige Statusabfrage** ausgelöst. Eine solche Abfrage kann während einer beginnenden LCN-Memory-/Rampenaktion noch den alten Ausgangswert liefern und die Visualisierung wieder auf AUS setzen. Die normale LCN-Rückmeldung aktualisiert den Istzustand.

### Dimmen

Bei `Dimmbar = Ja` werden zusätzlich angelegt:

- **Dimmen** – kleiner Schalter zum Ein-/Ausblenden des Reglers
- **Helligkeit** – nativer 0–100-%-Schieberegler

Der Regler wird standardmäßig ausgeblendet. `Dimmen = EIN` blendet ihn über die normale Symcon-Objektsichtbarkeit ein.

Das Setzen eines Prozentwerts erfolgt nicht mehr über `LCN_SetIntensity()` und nicht mehr über `RequestAction()` einer nativen LCN-Ausgangsvariable. Stattdessen sendet das Modul den dokumentierten PCK-Ausgangsbefehl direkt über `LCN_SendCommand()`.

Beispiele:

- Ausgang 1 auf 0 %: `A1` + `DI000000`
- Ausgang 1 auf 33 %: `A1` + `DI033000`
- Ausgang 1 auf 100 %: `A1` + `DI100000`

Die letzten drei Stellen bleiben intern `000` (= sofort). Es gibt bewusst **keinen Rampenparameter im Modul** und keine Nachregelung.

### Rückmeldung

Die Rückmeldung kommt von der nativen LCN-Ausgangsinstanz für den ausgewählten Ausgang. Das Modul sucht dort die Variable `Intensity` und übernimmt:

- `Intensity = 0` → Status AUS
- `Intensity > 0` → Status EIN
- `Intensity` → Helligkeit 0–100 %

Bei Apply/Neuinitialisierung wird einmal nur der ausgewählte Ausgang abgefragt (`SMA1` … `SMA4`). Nach Benutzerbefehlen erfolgt keine zusätzliche sofortige Abfrage.

### Native Visualisierung

`LCN Licht` verwendet ab 0.3.0 **keine eigene HTML-Kachel mehr**. Damit stammen Titel, Schriftart, Abstände, Schalter und Slider vollständig aus der IP-Symcon-Visualisierung.

Sichtbare Variablen:

- **nicht dimmbar:** nur `Status`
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

## Empfohlener Test nach Update auf 0.3.0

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
- kein breiter `LCN_RequestStatus()` nach Benutzeraktionen
- Gruppenbefehle nur über Memory-Kurzbefehl, niemals 100 %
- unveränderte GUIDs und Prefixe
