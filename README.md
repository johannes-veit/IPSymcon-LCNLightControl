# LCN Light Control für IP-Symcon 9

## Version 0.4.0

Version 0.4.0 beseitigt die bisherige automatische Rückmeldeerkennung vollständig. Sie war in realen LCN-/Symcon-Installationen nicht zuverlässig genug und konnte eine falsche bzw. ungeeignete Rückmeldung auswählen.

Die Rückmeldung wird jetzt **einmal eindeutig manuell** zugeordnet: Es wird ausschließlich die native IP-Symcon-LCN-Variable **`Intensität / Intensity`** des betreffenden LCN-Ausgangs ausgewählt. Diese eine Variable ist die einzige externe Istquelle des Moduls.

Zusätzlich wurde das Verhalten der nativen Symcon-Visualisierung korrigiert: Nach einem erfolgreich gesendeten Schalt- oder Dimm-Befehl schreibt das Modul den neuen Zustand sofort in seine eigenen Variablen. Dadurch fällt die Visualisierung nach dem internen Aktions-Timeout nicht mehr auf den vorherigen Wert zurück. Eine spätere **echte Änderung** der gewählten LCN-Intensity-Rückmeldung überschreibt den lokalen Wert wieder. Damit bleibt eine Bedienung am GT8 maßgeblich.

Wesentliche Regeln:

- EIN/AUS: ausschließlich virtueller LCN-Kurzbefehl
- Dimmen: einmaliger direkter PCK-Wert 0–100 %
- keine Rampeneinstellung in Symcon
- kein periodisches Polling
- keine Sollwertnachführung
- keine zweite STATUS-Rückmeldung
- unveränderte LCN-Memory-Logik

## Updateprinzip

Bibliotheks-GUID, Modul-GUIDs und Prefixe bleiben unverändert. Der **gesamte Inhalt des GitHub-Repository-Ordners** kann bei einem Update durch den Inhalt dieser Version ersetzt werden. Den lokalen `.git`-Ordner von GitHub Desktop nicht löschen.

## 1. LCN Licht (`LCNLight`)

### Konfiguration

- **LCN-Modul** – Ziel-/Sendemodul, z. B. M31
- **Tastentabelle A–D**
- **Taste 1–8**
- **Ausgang 1–4**
- **Dimmbar: Ja/Nein**
- **LCN Intensität / Intensity** – native Rückmeldevariable des zugehörigen LCN-Ausgangs

Die Rückmeldevariable wird nicht mehr automatisch gesucht. Das Modul akzeptiert nur eine numerische Variable, die unter einer nativen IP-Symcon-`LCN Unit` mit `Unit = 0` liegt und eindeutig als `Intensity/Intensität` erkennbar ist. Dadurch kann nicht versehentlich die eigene `Helligkeit`-Variable des LCN-Light-Control-Moduls ausgewählt werden.

### EIN/AUS

Die Symcon-Variable **Status** sendet beim Betätigen exakt einen virtuellen LCN-Kurzbefehl. Beispiel A3:

`TS K---00100000`

Die eigentliche Memory-/Rampenlogik bleibt in LCN-Pro. Das Modul setzt bei EIN/AUS weder 0 % noch 100 % direkt auf den Ausgang.

Nach erfolgreichem Senden wird die eigene Statusvariable sofort auf den vom Benutzer gewählten Zustand gesetzt. Damit bleibt die native Symcon-Kachel stabil und fällt nicht nach einigen Sekunden auf den alten Wert zurück.

### Dimmen

Bei `Dimmbar = Ja` werden zusätzlich angelegt:

- **Dimmen** – kleiner Schalter zum Ein-/Ausblenden des Reglers
- **Helligkeit** – nativer 0–100-%-Schieberegler

Der Prozentwert wird einmalig als PCK-Ausgangsbefehl gesendet, z. B. 33 % an Ausgang 1 als:

`A1` + `DI033000`

Nach erfolgreichem Senden übernimmt die eigene Helligkeitsvariable sofort den Zielwert. Es gibt keine spätere Sollwertnachführung.

### Rückmeldung / GT8-Vorrang

Die ausgewählte native LCN-`Intensity` ist die einzige externe Istquelle:

- `0 %` → AUS
- `> 0 %` → EIN
- Wert `0..100 %` → Helligkeit

Das Modul reagiert nur auf **echte Wertänderungen** der Rückmeldevariable. Reine Wiederholungs-/Refresh-Meldungen mit unverändertem Wert werden ignoriert. Dadurch kann ein unveränderter alter 0-Wert nicht einige Sekunden nach einer Bedienung die Symcon-Anzeige zurücksetzen.

Wenn der GT8 bzw. eine andere LCN-Logik den Ausgang verändert und die native LCN-Intensity dadurch einen neuen Wert bekommt, übernimmt das Modul diesen Wert sofort. Dieser Rückmeldewert hat damit Vorrang vor dem zuvor in Symcon gesetzten Wert.

Der Diagnoseknopf **„LCN-Ausgangsstatus jetzt abfragen“** führt nur auf ausdrücklichen Benutzerwunsch `LCN_RequestStatus()` aus. Es gibt kein periodisches Polling.

### Native Visualisierung

`LCN Licht` verwendet die normale IP-Symcon-Visualisierung. Sichtbare Variablen:

- **nicht dimmbar:** `Status`
- **dimmbar, Regler zugeklappt:** `Status` + `Dimmen`
- **dimmbar, Regler eingeblendet:** `Status` + `Dimmen` + `Helligkeit`

## 2. LCN Lichtgruppe (`LCNLightGroup`)

Mehrere `LCNLight`-Instanzen können zu einer Gruppe zusammengefasst werden.

- `EIN`: nur als AUS bekannte Leuchten erhalten ihren normalen KURZ-/Memory-Befehl
- `AUS`: nur als EIN bekannte Leuchten erhalten ihren normalen KURZ-/Memory-Befehl
- unbekannter Zustand wird nicht blind getoggelt
- zwischen tatsächlich erforderlichen Telegrammen liegen 50 ms
- kein 100-%-Panikwert

Damit bleiben die in LCN gespeicherten Memory-Dimmwerte erhalten.

## 3. LCN Befehl (`LCNCommand`)

Für bereits in LCN-Pro vorhandene Zentralfunktionen wie **Zentral AUS**:

- Sendemodul
- Tastentabelle
- Taste

Kein Ausgang und keine Rückmeldevariable erforderlich. Die Instanz sendet nur den virtuellen Kurzbefehl.

## Empfohlener Test nach Update auf 0.4.0

Für `M31 / A3 / Ausgang 1`:

1. Bibliothek aktualisieren.
2. vorhandene `LCN Licht`-Instanz öffnen.
3. `M31`, `A`, `3`, `Ausgang 1`, `Dimmbar` prüfen.
4. Unter **Rückmeldung** ausdrücklich die native Variable `Intensität / Intensity` von Ausgang 1 auswählen.
5. **Übernehmen**.
6. Licht über `Status` einschalten und mindestens 10 Sekunden beobachten. Die Anzeige muss EIN bleiben.
7. `Dimmen` einschalten und z. B. 30 % einstellen. Der Regler muss bei 30 % bleiben.
8. Danach den GT8 bedienen. Ändert sich die native LCN-Intensity, muss Symcon dieser Änderung folgen.
9. Falls der GT8 in Symcon nicht nachgeführt wird, direkt die ausgewählte native `Intensity`-Variable beobachten. Wenn diese sich beim GT8 nicht ändert, liegt die fehlende Rückmeldung außerhalb des LCN-Light-Control-Moduls; dann muss die native LCN-Rückmeldung bzw. PCHK-Anbindung geprüft werden.

## Regressionstests

Unter `tests/` werden u. a. geprüft:

- TS-Codierung A3 → `K---00100000`
- native Symcon-Visualisierung
- keine automatische globale Rückmeldesuche
- nur explizite native `LCN Unit / Intensity` als Rückmeldung zulässig
- Statusaktion schreibt den lokalen Wert sofort stabil
- Dimmaktion schreibt den lokalen Wert sofort stabil
- unveränderte VM_UPDATE-Wiederholungen werden ignoriert
- echte externe Intensity-Änderungen überschreiben den lokalen Wert
- Dimmen 33 % → exakt `A1` / `DI033000`
- kein `LCN_SetIntensity()`
- kein `RequestAction()` auf der nativen LCN-Ausgangsvariable
- `LCN_RequestStatus()` nur bei manueller Diagnose
- Gruppenbefehle nur über Memory-Kurzbefehl, niemals 100 %
- unveränderte GUIDs und Prefixe
