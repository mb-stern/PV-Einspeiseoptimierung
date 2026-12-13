# PV-Einspeiseoptimierung

**Die PV-Einspeiseoptimierung ergänzt den Symcon Energie Manager und hilft, Kosten bei negativer Einspeisevergütung zu vermeiden.** Zuerst verteilt der Energie Manager den Solarstrom nach deinen Verbraucherprioritäten. Fliesst danach noch zu viel Strom ins Netz, kann das Modul die Wechselrichter vorübergehend begrenzen.

Mit der optionalen Wallboxregelung lässt sich eine laufende Ladung in ein bevorstehendes Minuspreisfenster verschieben. Dafür muss der erwartete Solarüberschuss im Fenster für die restliche Ladung bis 100 % reichen. Der Energie Manager bestimmt weiterhin die Ladeleistung.

## Zusammenspiel mit dem Energie Manager

| Funktion | Aufgabe der PV-Einspeiseoptimierung | Aufgabe des Energie Managers |
| --- | --- | --- |
| PV-Abregelung | Bei negativer Vergütung den verbleibenden Überschuss durch Eingriffe an den Wechselrichtern begrenzen. | Den Überschuss zuerst nach den eingestellten Verbraucherprioritäten verteilen. |
| Verdeckter Überschuss | Vor dem nächsten negativen Preisintervall eine aktive Begrenzung kurz aufheben, damit zusätzlich verfügbare Solarleistung sichtbar wird. | Erneut prüfen, ob z. B. Heizstäbe oder die Wallbox Leistung aufnehmen können. |
| Wallbox-Ladepause | Eine laufende Ladung in Automatik pausieren, wenn der erwartete PV-Überschuss im kommenden Minuspreisfenster für die Restladung bis 100 % reicht. | Beim Ende der Pause über Ladestart, Ladeleistung und Phasenumschaltung entscheiden. |

**Während ein Auto lädt**, greift die PV-Abregelung bei negativer Vergütung erst ein, wenn die Netzeinspeisung fünf Minuten lang durchgehend über 1 kW liegt. Ohne laufende Ladung gilt die normale Abregelungsgrenze. Die Ladeleistung bestimmt immer der Energie Manager.

Das **Protokoll** der Kachel zeigt Eingriffe und Rückgaben, manuelle Wechsel der PV- und Wallboxautomatik, geänderte Gerätetestergebnisse und die vorübergehende PV-Freigabe zur Überschussprüfung. Bei negativer Vergütung meldet es auch, wenn der Eigenverbrauch eine Abregelung erübrigt. Wiederholte Prüfungen desselben Zustands erzeugen keinen weiteren Eintrag.

## In fünf Schritten einrichten

1. **Modul installieren.** Im IP-Symcon Modul-Store nach dem vollständigen Namen **PV-Einspeiseoptimierung** suchen, das Modul von **mb-stern** installieren und eine Instanz **PV-Einspeiseoptimierung** anlegen.
2. **Energie Manager verbinden.** Dort unter **Energiepreise** die Variable **Marktdaten** des Symcon-Moduls **Strompreis** auswählen. In der PV-Einspeiseoptimierung auf **Energie Manager finden** klicken und die Auswahl übernehmen.
3. **Einspeisevergütung eintragen.** Währung, Anteil, Zuschläge und Abzüge gemäss Vertrag einstellen. **Negative Einspeisevergütung auf 0 begrenzen** nur aktivieren, wenn der Vertrag pro Intervall eine Untergrenze von 0 garantiert. Dann entfallen preisbedingte PV-Abregelungen und Wallbox-Ladepausen.
4. **Gewünschte Funktionen einrichten.**
   - **PV-Abregelung** – **PV-Anlagen finden** erscheint nur, wenn im Energie Manager oder unter den GoodWe- und Hoymiles/OpenDTU-Instanzen weitere Anlagen verfügbar sind. Der Button ergänzt sie am Listenende. Für neue GoodWe-Anlagen gelten nach dem Speichern standardmässig **0 W Netzeinspeisung bei Abregelung**. Eine andere Grenze lässt sich unter **Optional · Einspeisegrenze** eintragen. Einträge prüfen und die Zeilen in die gewünschte Reihenfolge ziehen. Die oberste steuerbare Anlage wird zuerst begrenzt.
   - **Wallbox-Ladepause** – Im Energie Manager unter **Wallboxen** die gewünschte Wallbox bearbeiten. In der obersten **UND**-Gruppe **Wallbox-Ladepause = Aus** aus der PV-Einspeiseoptimierung ergänzen. Steckerbedingung beibehalten und **Übernehmen** klicken. Die Wallbox auf **Automatisch** stellen und eine stündliche Solarprognose einrichten.
   - **Push-Benachrichtigungen** – Im gleichnamigen Hauptmenü die Kachel-Visualisierungen hinzufügen. **Prognosekorrektur**, **PV-Abregelung**, **Wallboxregelung** und **Störungen** lassen sich pro Visualisierung einzeln wählen. Bei neuen Einträgen sind alle vier angehakt. Meldungen erfolgen nur bei Änderungen. [Details zu Push](ANLEITUNG.md#push-benachrichtigungen)
5. **Prüfen und einschalten.** Mit **Übernehmen** speichern und **Konfiguration prüfen** ausführen. Fehlen eigene Aufzeichnungen, erscheint **Eigene Modulvariablen aufzeichnen**. Die Liste prüfen und bestätigen. Fehlende externe Aufzeichnungen nennt die Prüfung mit Name und ID. Diese bei Bedarf direkt im Symcon-Archiv aktivieren. Die gewünschten Automatiken in der Kachel einschalten.

Erhält der Energie Manager von der Wallbox keinen oder nur verzögert einen Ladestand, lässt sich unter **Datenquelle Energie Manager → Optional · Externer Fahrzeug-SoC** eine eigene Prozentvariable auswählen.

**Haus ohne Wallbox** zeigt unter **Netzanschluss** den aktuellen Hausverbrauch in kW. Das Modul addiert PV-Leistung, Netzbezug und Speicherentladung und zieht Einspeisung, Speicherladung und die Ladeleistung aller Wallboxen ab. Fehlen Messwerte, erscheint ein Strich. Dafür ist keine zusätzliche Aufzeichnung erforderlich.

Die Wallbox-Kachel lernt auch aus Teil- und Überschussladungen. Ab fünf Prozentpunkten gibt es eine erste Schätzung, ab zehn zählt die Ladung für das [Ladeprofil](ANLEITUNG.md#wie-die-wallbox-ladeprofile-lernt).

[Ausführliche Anleitung zu Einstellungen, Regelung und Fehlersuche](ANLEITUNG.md)
