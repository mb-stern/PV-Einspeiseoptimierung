# PV-Einspeiseoptimierung

Die PV-Einspeiseoptimierung ergänzt den Symcon Energie Manager und hilft, Kosten bei negativer Einspeisevergütung zu vermeiden. Sie berechnet die Vergütung und liefert dem Energie Manager eine §9-Vorgabe. Der Energie Manager berücksichtigt den Eigenverbrauch, koordiniert die Verbraucher und regelt allein die Wechselrichter.

Mit der optionalen Wallboxregelung lässt sich eine laufende Ladung in ein bevorstehendes Minuspreisfenster verschieben. Dafür muss der erwartete Solarüberschuss im Fenster für die restliche Ladung bis 100 % reichen. Der Energie Manager bestimmt weiterhin die Ladeleistung.

## Einrichtung ab Symcon 10

**Vor dem Update** in der alten Version die PV-Automatik ausschalten, Tests beenden und die Rückstellung von Grenzwert und Freigabe am Wechselrichter prüfen. Die neue Version entfernt die lokale Anlagenliste und schreibt keine Gerätewerte mehr. Bei abweichenden Altwerten zeigen Konfiguration und Regelungsstatus die gespeicherten IDs und Ausgangswerte zur manuellen Prüfung.

1. **Modul installieren.** Im IP-Symcon Modul-Store nach dem vollständigen Namen **PV-Einspeiseoptimierung** suchen, das Modul von **mb-stern** installieren und eine Instanz **PV-Einspeiseoptimierung** anlegen.
2. **Energie Manager verbinden.** Dort unter **Energiepreise** die Variable **Marktdaten** des Symcon-Moduls **Strompreis** auswählen. In der PV-Einspeiseoptimierung auf **Energie Manager finden** klicken und die Auswahl übernehmen.
3. **Einspeisevergütung eintragen.** Währung, Anteil, Zuschläge und Abzüge gemäss Vertrag einstellen. **Negative Einspeisevergütung auf 0 begrenzen** nur aktivieren, wenn der Vertrag pro Intervall eine Untergrenze von 0 garantiert. Dann entfallen preisbedingte PV-Abregelungen und Wallbox-Ladepausen.
4. **Energieproduktion einrichten.** PV-Anlagen nur im Energie Manager erfassen. Pro Anlage sind die Leistungsvariable in Watt, eine geeignete Stellvariable für die Produktionsgrenze in Watt und die maximale Produktion erforderlich.
5. **§9 verbinden.** Unter **Einspeisebegrenzung (§9)** im Optimierer die erlaubte Einspeisung wählen (Standard **0 W**). Sie gilt nur bei negativer effektiver Vergütung. Bei null, positiver Vergütung oder fehlenden Preisdaten ist die Vorgabe inaktiv.

Im Energie Manager unter **Konfiguration für §14a und §9** die Ausgaben manuell zuordnen.

| Feld | Auswahl |
| --- | --- |
| Eingabetyp für maximale Einspeisung (§9) | Absolute Begrenzung (W) |
| Einspeisebegrenzung (§9) | Erlaubte Einspeisung (§9) (`MaximumFeedIn`, Integer in W) |
| Einspeisebegrenzung aktiv (§9) | Einspeisebegrenzung aktiv (§9) (`MaximumFeedInActive`, Boolean) |

**Netzbetreibervorgaben haben Vorrang.** Bereits dafür belegte Eingänge nicht überschreiben. Das Modul führt verschiedene Vorgaben nicht zusammen.

## Optionale Funktionen

- **Wallbox-Ladepause** – Im Energie Manager unter **Wallboxen** die gewünschte Wallbox bearbeiten. In der obersten **UND**-Gruppe **Wallbox-Ladepause = Aus** aus der PV-Einspeiseoptimierung ergänzen. Steckerbedingung beibehalten und **Übernehmen** klicken. Die Wallbox auf **Automatisch** stellen und eine stündliche Solarprognose einrichten.
- **Push-Benachrichtigungen** – Im gleichnamigen Hauptmenü die Kachel-Visualisierungen hinzufügen. **Prognosekorrektur**, **§9-Vorgabe**, **Wallboxregelung** und **Störungen** lassen sich pro Visualisierung einzeln wählen. Bei neuen Einträgen sind alle vier angehakt. Meldungen erfolgen nur bei Änderungen. [Details zu Push](ANLEITUNG.md#push-benachrichtigungen)

Mit **Übernehmen** speichern und **Konfiguration prüfen** ausführen. Kachel, Protokoll und Push melden Änderungen der Vorgabe. Die tatsächliche Umsetzung am Netzanschluss kontrollieren.

Erhält der Energie Manager von der Wallbox keinen oder nur verzögert einen Ladestand, lässt sich unter **Datenquelle Energie Manager → Optional · Externer Fahrzeug-SoC** eine eigene Prozentvariable auswählen.

**Haus ohne Wallbox** zeigt unter **Netzanschluss** den aktuellen Hausverbrauch in kW. Das Modul addiert PV-Leistung, Netzbezug und Speicherentladung und zieht Einspeisung, Speicherladung und die Ladeleistung aller Wallboxen ab. Fehlen Messwerte, erscheint ein Strich. Dafür ist keine zusätzliche Aufzeichnung erforderlich.

Die Wallbox-Kachel lernt auch aus Teil- und Überschussladungen. Ab fünf Prozentpunkten gibt es eine erste Schätzung, ab zehn zählt die Ladung für das [Ladeprofil](ANLEITUNG.md#wie-die-wallbox-ladeprofile-lernt).

[Ausführliche Anleitung zu Einstellungen, Regelung und Fehlersuche](ANLEITUNG.md)
