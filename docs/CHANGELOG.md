# Changelog

## 0.3.2
- Fehler in der automatischen LCN-Rückmeldeerkennung behoben: native LCN-Unit-Ausgänge werden nicht mehr im Objektbaum unter dem LCN-Modul gesucht, sondern systemweit nach Modul-ID und über die echte `ConnectionID` dem gewählten LCN-Modul zugeordnet.
- `Unit=0` und `Channel=Ausgang-1` werden weiterhin strikt geprüft.
- Rückmeldevariable `Intensity` wird zusätzlich robust über den lokalisierten Namen `Intensität` bzw. das Profil erkannt.
- Native LCN-Ausgangsinstanz kann als manueller Fallback direkt in der Konfiguration gewählt werden.
- Manuelle Diagnoseabfrage verwendet nun die offizielle `LCN_RequestStatus()`-Funktion; keine automatische Abfrage nach Benutzerbefehlen.
- Regressionstest ergänzt: LCN-Ausgang darf im Objektbaum ausdrücklich **nicht** Kind des LCN-Moduls sein und muss trotzdem gefunden werden.

## 0.3.1

- Status-Rückmeldung korrigiert: bei LCN-Ausgängen ist die native `Status`-Variable jetzt für EIN/AUS maßgeblich; `Intensity` dient nur noch der Helligkeit.
- Regression behoben: ein verspätetes oder veraltetes `Intensity = 0` darf eine vom LCN weiterhin als EIN gemeldete Leuchte nicht mehr auf AUS setzen.
- Bei `Status = EIN` und vorübergehend `Intensity = 0` bleibt der letzte gültige Helligkeitswert erhalten.
- Erst eine echte native `Status = AUS`-Rückmeldung setzt den Modulstatus und die Helligkeit auf AUS/0 %.
- Beide nativen Rückmeldevariablen (`Status` und `Intensity`) werden abonniert und unabhängig verarbeitet.
- `ApplyChanges()` sendet keine automatische Ausgangsabfrage mehr auf den Bus.
- Zusätzliche Debug-Ausgabe zeigt STATUS, INTENSITY und das daraus gebildete Ergebnis.
- Dimmweg gegenüber 0.3.0 unverändert; die separate Dimm-Problematik wird nicht durch diese Statuskorrektur verdeckt.

## 0.3.0

- `LCN Licht` auf die native IP-Symcon-Visualisierung (`SetVisualizationType(0)`) umgestellt; die fehleranfällige eigene HTML-Kachel wird für Einzellichter nicht mehr verwendet.
- Instanzname, Schrift, Schalter und Slider werden dadurch nativ von Symcon dargestellt; keine überlappenden HTML-Texte mehr.
- Neue Konfiguration `Ausgang 1..4`; alte `OutputInstance` bleibt nur für Update-Kompatibilität erhalten.
- `Migrate()` übernimmt bei vorhandenen 0.2.x-Instanzen die Ausgangsnummer aus der bisherigen nativen LCN-Ausgangsinstanz, soweit eindeutig.
- Dimmen vollständig neu umgesetzt: kein `LCN_SetIntensity()` und kein `RequestAction()` auf einer LCN-Unit-Variable mehr.
- Prozentwerte werden über den dokumentierten direkten PCK-Weg `LCN_SendCommand()` gesendet, z. B. 33 % an Ausgang 1 als `A1` + `DI033000`.
- Nach EIN/AUS oder Dimmen erfolgt keine sofortige Statusabfrage mehr. Damit kann ein während der LCN-Memory-/Rampenphase noch alter Wert die Visualisierung nicht künstlich auf AUS/0 % zurücksetzen.
- Bei Apply wird nur der konfigurierte Ausgang mit `SMA1..SMA4` abgefragt; kein breiter `LCN_RequestStatus()` in der Bedienlogik.
- Istwert kommt ausschließlich aus der nativen `Intensity`-Rückmeldung des ausgewählten Ausgangs: 0 = AUS, >0 = EIN.
- Dimmbares Licht verwendet die nativen Variablen `Status`, `Dimmen` und `Helligkeit`; `Helligkeit` ist standardmäßig verborgen und wird mit `Dimmen` ein-/ausgeblendet.
- Nicht dimmbare Leuchten behalten nur eine sichtbare `Status`-Variable.
- Keine Timer, keine Sollwertnachführung, kein Klick-Debounce und keine fortzusetzenden Hardwareaktionen eingeführt.
- Regressionstests erweitert: Migration, native Visualisierung, direkte PCK-Dimmung, keine problematischen Alt-API-Pfade, schnelle Doppel-Toggles, Rückmeldung und Gruppenlogik.

## 0.2.1

- Fehler aus 0.2.0 behoben: `LCN_SetIntensity()` wird vom Lichtmodul nicht mehr direkt aufgerufen.
- Dimmer nutzt jetzt `RequestAction()` auf der nativen LCN-`Intensity`-Variable – denselben Standardaktionsweg wie die originale Symcon-Bedienung.
- `Befehl ist laut Programmierung nicht erlaubt` aus der direkten `LCN_SetIntensity()`-Zeile kann dadurch nicht mehr von unserem Modul erzeugt werden.
- Bei dimmbaren Leuchten ist ausschließlich `Intensity` für EIN/AUS und 0–100 % maßgeblich; `Status` wird nicht mehr mit der Helligkeit vermischt.
- Heuristische Rückmeldeerkennung entfernt. Es werden nur noch eindeutige native Idents `Intensity`/`Status` oder eine explizit gewählte Rückmeldevariable akzeptiert.
- Direkte Benutzeraktionen (Kachel, Statusvariable, Dimmer) lösen genau eine `LCN_RequestStatus()`-Synchronisation aus; Gruppenaktionen erzeugen keine zusätzliche Statusabfrage pro Mitglied.
- Kein Polling, keine neuen Timer, kein Sollwert-Nachregeln und keine gespeicherten Hardwarebefehle.

## 0.2.0

- `LCN Licht` vollständig auf echte Modulvariablen umgestellt.
- `Status` ist immer sichtbar; `Helligkeit` wird ausschließlich bei `Dimmbar = Ja` angelegt.
- Update von 0.1.x über `Migrate()` abgesichert; Bibliotheks-/Modul-GUIDs und Prefixe bleiben unverändert.
- Alte 0.1.x-Rückmelde-Registrierungen werden beim Apply sauber entfernt.
- Rückmeldeerkennung priorisiert native LCN-Idents `INTENSITY` und `STATUS` und kann beide parallel auswerten.
- Asynchron eintreffende STATUS-/INTENSITY-Telegramme erzeugen keinen gewollten 0-%-/AUS-Blitzer.
- Kein optimistischer Status- oder Helligkeitswert nach einem Symcon-Befehl; nur echte LCN-Rückmeldung ändert den Istzustand.
- Keine Timer oder fortzusetzenden Hardwareaktionen neu eingeführt; ein Modulupdate sendet keine alten Befehle weiter.
- Keine automatische Bus-Statusabfrage beim Bibliotheksupdate; `LCN_RequestStatus()` nur auf ausdrückliche Anforderung.
- Instanzname wird über Namensänderungsnachricht in der Kachel aktualisiert.
- Lichtkachel überarbeitet: Symcon-nahe Systemschrift, kompakte Abstände, keine Befehlssperre/Ausgrauung und keine überlappenden Texte.
- Kein Klick-Debounce: schnelle echte EIN/AUS-Bedienungen werden nicht künstlich verworfen.
- Dimmer-Einblendung bleibt UI-only und erzeugt keine zusätzliche Variable.
- `LCN Lichtgruppe` nutzt die stabilen Statusvariablen der Mitgliedsinstanzen.
- Gruppenbefehle senden ausschließlich normale LCN-Memory-Kurzbefehle und niemals 100 %.
- Gruppenbefehle werden nur bei abweichendem, bekanntem Zustand gesendet und um 50 ms entzerrt.
- `LCN Befehl` bleibt statuslos und eignet sich für bestehende LCN-Zentralfunktionen wie `Zentral AUS`.

## 0.1.2

- HTML-SDK-Aktivierung korrigiert: `SetVisualizationType(1)` statt nicht verfügbarer Konstante.

## 0.1.1

- `library.json` an IP-Symcon-Schema angepasst.
- `compatibility.version` als String `"9.0"`.

## 0.1.0

- Erste Testversion.
