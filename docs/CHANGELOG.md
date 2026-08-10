# Changelog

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
