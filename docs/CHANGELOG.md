# Changelog

## 0.6.1
- Relaismodus: Sendemodul und Aktormodul dürfen verschieden sein (z. B. M111/A3 -> M194/Relais 1).
- Relais-Rückmeldung validiert jetzt die native LCN-Unit und deren tatsächliches Aktormodul statt Gleichheit mit dem Sendemodul.
- Polling und manuelle Statusabfrage fragen im Relaismodus das tatsächliche Aktormodul ab.
- Bestehender Ausgangsmodus sowie Lichtgruppe und LCN-Befehl unverändert.

# Changelog

## 0.6.0
- LCN Licht um zweiten Aktortyp **LCN-Relais (SR6/R6H/R2H)** erweitert.
- Bestehende Instanzen bleiben automatisch im bisherigen Aktortyp **LCN-Ausgang**; GUIDs, Prefixe und vorhandene Properties bleiben erhalten.
- Relaismodus benötigt keinen Ausgang und keine Dimmparameter; EIN/AUS wird weiterhin ausschließlich über den konfigurierten LCN-KURZ-Tastenbefehl ausgelöst.
- Relaisstatus wird aus einer explizit gewählten nativen booleschen LCN-Statusvariable übernommen, einschließlich externer GT8-/LCN-Änderungen.
- Technische Validierung der Relais-Rückmeldung über die ConnectionID zum gewählten LCN-Sendemodul; falsche Splitterzuordnungen werden abgewiesen.
- Relaismodus verwendet dieselbe Einzellicht-Visualisierung wie ein nicht dimmbares Licht.


## 0.5.15
- Native LCN-Statusvariable des exakt ausgewählten Ausgangs zusätzlich zu Intensity angebunden.
- Externe GT8-/LCN-Schaltvorgänge aktualisieren Status auch dann, wenn Intensity 0 bzw. verzögert ist.
- Schutz gegen unveränderte/stale Rückmeldungswiederholungen beibehalten.


## 0.5.14
- Aktive, zentrale und deduplizierte LCN-Statusabfrage als Fallback für externe GT8-/LCN-Befehle
- Polling-Master statt Statusabfrage durch jede Lichtinstanz
- Native Intensity wird nach Statusabfragen explizit erneut eingelesen


## 0.5.13
- GT8/LCN externe Intensity-Änderungen robust über realen GetValue-Wert synchronisiert
- Keine Auswertung des undokumentierten VM_UPDATE-$Data mehr
- Zentral AUS zeigt automatisch alle LCNLight-Instanzen

## 0.5.12
- LCN Befehl: optionale Liste von LCN-Lichtinstanzen mit AN/AUS-Status in der Visualisierung
- LCN Befehl: temporäres Feedback „Befehl gesendet“ für 3 Sekunden nach erfolgreichem Tastentelegramm
- LCN Lichtgruppe: dasselbe temporäre Feedback nach Gruppenbetätigung, einschließlich Panikgruppe
- Einzellicht unverändert gegenüber 0.5.11


## 0.5.11
- LCN Befehl: großer grüner Rundtaster in gleicher Flucht wie Einzellichter
- Zustandsloser Impuls: jeder Druck sendet denselben LCN-Kurzbefehl
- Kein Lichtkranz und keine Umschalt-/Statuslogik

# Changelog

## 0.5.10
- Panikgruppen automatisch am Instanznamen erkannt
- Gedämpft roter Gruppen-Powerbutton bei Namen mit `panik`
- Normale Gruppen unverändert türkis/grün

## 0.5.9
- Gruppenmitglieder ohne Scrollfenster, Kachel wächst nach unten
- Voller Lichtkranz bei eingeschalteten, nicht dimmbaren Einzellichtern

0.5.8
- Lichtgruppe mit Einzellicht-gleichem Powerbutton
- Mitgliederliste mit Status in der Gruppenkachel
- Feste Schaltfolge EIN/AUS/EIN/AUS
- 100 ms Bus-Entzerrung zwischen tatsächlich gesendeten Mitgliedsbefehlen

# Changelog

## 0.5.7
- Power-Button unabhängig vom Dimmen-Zustand positionsfest
- Unsichtbarer reservierter 100-%-Button-Slot für identische horizontale Ausrichtung
- Gleiches Raster auf Desktop und Smartphone

## 0.5.6
- Dimmen-Wahlschalter dauerhaft unten rechts bei dimmbaren Leuchten
- Dimmer AUS: nur runder Power-Button und Lichtkranz
- Dimmer EIN: Rundregler, Prozentanzeige und 100-%-Button sichtbar
- Steuerlogik unverändert


## 0.5.5
- runde Lichtdarstellung wiederhergestellt
- Runddimmer für Maus und Touch
- 100-%-Button rechts neben dem Rundregler
- vereinfachtes JavaScript für robuste HTML-SDK-Ausführung


## 0.5.4
- runde Symcon-nahe Lichtdarstellung wiederhergestellt
- großer Powerbutton mittig
- umlaufender runder Dimmbogen
- Leuchtkranz abhängig von EIN/AUS und Helligkeit
- 100-%-Button rechts neben dem Dimmbogen
- responsives Desktop-/Smartphone-Layout
- keine Änderung an der funktionierenden LCN-Steuerlogik