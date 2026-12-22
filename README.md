# IPSymcon LCN Light Control 0.6.1

Vollständige IP-Symcon-Bibliothek mit LCN Licht, LCN Lichtgruppe und LCN Befehl.

## Relaismodus

Der LCN-Kurzbefehl kann von einem Sendemodul (z. B. M111/A3) an ein anderes LCN-Modul mit SR6/R6H/R2H-Relais (z. B. M194/Relais 1) gesendet werden. Die native boolesche Statusvariable dieses Relais wird als Rückmeldung gewählt. Sendemodul und Aktormodul müssen nicht identisch sein.

Die Rückmeldung wird technisch validiert: native LCN-Unit -> ConnectionID -> gültiges LCN-Aktormodul. Statusabfragen werden automatisch an das tatsächliche Aktormodul gesendet.

Bestehende Ausgangsinstanzen werden durch das Update nicht in den Relaismodus migriert.

## 0.6.6 – Symcon-kompatible Bibliotheksstruktur

Einrichtungsskript von `setup/` nach `docs/` verschoben. Der Ordner
`docs/` wird von Symcon bei der Modulerkennung ignoriert. Neuer
Strukturtest verhindert irrtümlich erkannte Modulordner.
Keine Änderung an der Schaltlogik oder den Modul-GUIDs.

## 0.6.5 – LCN-Ausfallsicherheit bei Shelly offline

Bei nicht erreichbarem Shelly bleibt die normale Garderobenleuchte
über LCN, Visu, Panik, Zentral AUS und Zeitpläne bedienbar. Sobald
LCN einen Auftrag bestätigt, ist er auch ohne Shelly abgeschlossen.
Ein neuer GT2-/GUS-Schaltvorgang darf nicht von einem alten
Synchronisationsauftrag rückgängig gemacht werden. Bei Wiederverbindung
ist der aktuelle LCN-Zustand maßgeblich; kein altes Ziel nachspielen.
Keine Änderungen an LCN-Programm, Kacheln oder anderen Lichtinstanzen.

## 0.6.4 – EG Garderobe mit identischer Lichtdarstellung

LCNSyncLight nutzt direkt die unveränderte vorhandene Vorlage
`LCNLight/module.html`: gleicher türkisfarbener Rundbutton, gleiche Größe,
Position und gleicher gelber Lichtkranz. Keine separate HTML-Datei;
Boolean Status bleibt für Zeitpläne und externe Aktionen verfügbar.

## 0.6.3 – Vorbereitung EG Garderobe

Zusätzlicher (standardmäßig deaktivierter) Instanztyp `LCN Synchronlicht`.
Die Klasse `LCNLight` und alle vorhandenen HTML-Dateien sind unverändert.
Ursprünglich native Visualisierung; ab 0.6.4 verwendet das Synchronlicht
die identische bestehende LCNLight-Vorlage. Keine eigene HTML-Datei und keine sichtbare zweite Leuchte. Die interne Variable
`SyncState` ist verborgen; Diagnose in der Konsole.

- LCN: ausschließlich native, überprüfte M51/A2-Rückmeldung (Status 28202 +
  Intensity 12270), direkter dedizierter Ausgang 38076; Memory EIN / 0% AUS
  mittels dokumentierter Symcon-Funktionen. Keine LCN-PRO-Änderung.
- Shelly: ausschließlich vorhandenes ShellyDevice Gen2+ mit nativer
  `switch_0_output`-Aktionsvariable und `Reachable`. Am 22.12.2026 per Screenshot bestätigt: Instanz 57272, Status 42587,
  Reachable 57136, Wifi-IP 43540 (192.168.103.89).
- Nach Start und Wiederverbindung warten beide Einheiten auf aktuelle Zustände;
  bei initialem Unterschied hat das ursprüngliche LCN-Licht Vorrang.
- Geräteoffline / unbekannt ist niemals AUS; keine Weiterleitung des vom
  Shelly-Modul ggf. auf 0 gesetzten Status. Die primäre Kachel zeigt nur
  tatsächliche LCN-Rückmeldung; gemischte/unbekannte Zustände gehen auf den
  Instanzstatus und die unsichtbare interne Statusvariable.
- Bei laufender Transaktion begrenzte Bestätigungszeit und max. zwei absolute
  Schaltversuche je Endpunkt; keine blind wiederholten Toggle-Befehle.
  Neue explizite Befehle überschreiben ältere; bei externer schneller
  Gegenbedienung während einer Übertragung wird die begonnene Transaktion
  zunächst bestätigt, um Rückkopplungen durch verspätete Meldungen zu vermeiden.
- LCNLightGroup akzeptiert optional Synchronlicht. LCNCommand besitzt die
  voreingestellte leere Liste SyncOffMembers; nur ausdrücklich ausgewählte
  Synchronlichter reagieren auf diesen Zentral-AUS-Befehl. Live-Diagnose 22.12.2026: Zentral AUS #48277
  sendet über #44345 (M32/A2), RGB-Garagenampel #59684. Ursprüngliches
  LCN-Telegramm und RGB-Garagenpfad bleiben erhalten.
- Wilkware Timer Switch: als DeviceVariable die normale Statusvariable der
  neuen Instanz wählen; keine Zeitschaltuhr automatisch angelegt.

### Installation erst nach Shelly-Screenshot
1. Modulstand nach Prüfung freigeben. Keine Aktualisierung auf dem Live-System
   allein durch diese Entwicklungsfassung.
2. Aktuelles vollständiges SymBox-Backup erstellen.
3. `docs/EG_Garderobe_Einrichtung.php` in ein leeres Symcon-Skript kopieren.
   Die vier Shelly-IDs sind bereits eingetragen. Zunächst
   `APPLY=false; ACTIVATE=false` ausführen und Diagnose prüfen.
4. `APPLY=true; ACTIVATE=false`: Erstellt ausschließlich die neue Instanz in
   #39787 und ergänzt die Mitgliederlisten #50185 sowie #48277, ohne
   andere Eigenschaften anzutasten. Die neue Instanz bleibt bis zur Aktivierung verborgen. Vor jeder Änderung wird eine lokale
   Sicherung der betroffenen Konfigurationen erzeugt. Wiederholung erstellt
   keine Duplikate. Bei Problemen wird eine gezielte Rücknahme versucht.
5. Mit `APPLY=true; ACTIVATE=true` ausdrücklich aktivieren. Nur die Rohinstanz
   57272 wird in der Visu verborgen und die neue EG Garderobe sichtbar;
   MQTT-Konfiguration und Variablen bleiben unverändert. Vor Ort die
   Rückmeldungen/Schaltzeiten prüfen. Die Geräteschaltung startet erst in
   der Synchroninstanz nach gültigen Rückmeldungen.

### Abnahme vor Freigabe auf der Anlage
GT2 EIN/AUS, GUS EIN/AUS inkl. Nachlauf, Shelly-App EIN/AUS, gemeinsame Visu-Vorlage,
Panik EIN/AUS, Zentral AUS (LCN bereits aus/Shelly noch ein), Zeitplan
(optional), Shelly offline ohne falsches LCN-AUS, Wiederverbindung, Symcon-Neustart,
schnelle Wechsel, unveränderte RGB/Garage-Freigaben. Kein Live-Test ohne
installiertes Gerät. 
