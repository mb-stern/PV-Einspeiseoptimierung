# PV-Einspeiseoptimierung

Die PV-Einspeiseoptimierung ergänzt den Symcon Energie Manager und hilft, Kosten bei negativer Einspeisevergütung zu vermeiden. Sie berechnet die Vergütung und gibt dem Energie Manager die maximal erlaubte Einspeisung vor. Der Energie Manager berücksichtigt den Eigenverbrauch, koordiniert die Verbraucher und regelt allein die Wechselrichter.

Der **Symcon Energie Manager** legt fest, welche Variablen der Optimierer für Börsenpreise, Netzanschluss, PV-Anlagen, Speicher und Wallbox liest. Die Geräte werden nur dort eingebunden. Für den Fahrzeugladestand kannst du eine externe Symcon-Variable angeben. Bei einer Währungsumrechnung verwendet der Optimierer Referenzkurse der Europäischen Zentralbank.

Die integrierte **Solarprognose** zeigt den erwarteten Solarertrag für heute, morgen und übermorgen. Sie kann Prognosen von Meteoblue und Solcast kombinieren und liefert Stundenwerte für die Ladeplanung der Wallbox.

Mit der optionalen Wallboxregelung lässt sich eine laufende Ladung in ein bevorstehendes Minuspreisfenster verschieben. Dafür muss der erwartete Solarüberschuss im Fenster für die restliche Ladung bis 100 % reichen. Der Energie Manager bestimmt die Ladeleistung. Ohne eingerichtete Wallbox blendet das Modul die Wallboxfunktionen automatisch aus.

## Einrichtung

Voraussetzung ist **Symcon ab 8.1** mit einem aktuellen [Energie Manager](https://www.symcon.de/de/module-store/de-symcon-energyoptimizer/). Für die PV-Abregelung muss der Energie Manager unter §9 den Eingabetyp **Absolute Begrenzung (W)** anbieten. Dort sind die beiden Variablen **Erlaubte Einspeisung** und **Einspeisebegrenzung aktiv** zuzuordnen. Die Kachel nutzt ab Symcon 9.1 zusätzlich den [HTML-Vollbildmodus](https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/module/setvisualizationtype/).

1. **Modul installieren.** Im IP-Symcon Modul-Store nach dem vollständigen Namen **PV-Einspeiseoptimierung** suchen, das Modul von **mb-stern** installieren und eine Instanz **PV-Einspeiseoptimierung** anlegen.
2. **Energie Manager verbinden.** Dort unter **Energiepreise** die Variable **Marktdaten** des Symcon-Moduls **Strompreis** auswählen. In der PV-Einspeiseoptimierung auf **Energie Manager finden** klicken und die Auswahl übernehmen.
3. **Einspeisevergütung eintragen.** Währung, Anteil, Zuschläge und Abzüge gemäss Vertrag einstellen. **Negative Einspeisevergütung auf 0 begrenzen** nur aktivieren, wenn der Vertrag pro Intervall eine Untergrenze von 0 garantiert. Dann entfallen preisbedingte PV-Abregelungen und Wallbox-Ladepausen.
4. **Energieproduktion einrichten.** PV-Anlagen nur im Energie Manager erfassen. Pro Anlage sind die Leistungsvariable in Watt, eine geeignete Stellvariable für die Produktionsgrenze in Watt und die maximale Produktion erforderlich.

Im Energie Manager unter **Konfiguration für §14a und §9** die Ausgaben manuell zuordnen.

| Feld | Auswahl |
| --- | --- |
| Eingabetyp für maximale Einspeisung (§9) | Absolute Begrenzung (W) |
| Einspeisebegrenzung (§9) | Erlaubte Einspeisung (`MaximumFeedIn`, Integer in W) |
| Einspeisebegrenzung aktiv (§9) | Einspeisebegrenzung aktiv (`MaximumFeedInActive`, Boolean) |

**Netzbetreibervorgaben haben Vorrang.** Bereits dafür belegte Eingänge nicht überschreiben. Das Modul führt verschiedene Vorgaben nicht zusammen.

Die **Automatische PV-Abregelung** gibt dem Energie Manager bei negativer Einspeisevergütung **0 W Netzeinspeisung** vor. Haus und Speicher können weiterhin Solarstrom nutzen. Die Automatik ist beim ersten Start eingeschaltet. Du kannst sie in der Kachel unabhängig von der Wallboxregelung ausschalten. Die Auswahl bleibt nach einem Neustart erhalten.

Der **Einspeisetest** oben in der Kachel begrenzt die erlaubte Netzeinspeisung für drei Minuten über den Energie Manager. Der Schieber reicht von 0 bis 10’000 W in 500-W-Schritten. Erst **Test starten** aktiviert die reale Vorgabe. Die Kachel vergleicht unter anderem Speicherleistung, Netzfluss und Wechselrichter-Sollwerte vor, während und nach dem Test. [Testablauf](ANLEITUNG.md#einspeisung-testen)

Das **Protokoll** erfasst die Einspeisebegrenzung mit Uhrzeit, Aktivstatus, Wattwert, Grund und verfügbarer Vergütung. Auch ein Wechsel der Automatik oder des inaktiven Wattwerts erscheint dort. Unveränderte Prüfungen erzeugen keine weiteren Einträge. Die Einträge dokumentieren die Ausgaben des Optimierers. Ob der Energie Manager sie umsetzt, zeigt der Netzanschluss.

## Variablen der Instanz

Beim festen Bezugstarif zeigt der Objektbaum sechs Variablen. Das sind **Erlaubte Einspeisung**, **Einspeisebegrenzung aktiv**, **Wallbox-Ladepause** und die Solarprognosen für **heute**, **morgen** und **übermorgen**. Beim dynamischen Bezugstarif kann die Ausgabe für Bezugspreise hinzukommen.

Das Modul aktiviert keine Archivaufzeichnung automatisch. Der Button **Eigene Modulvariablen aufzeichnen** startet nach Bestätigung nur die fehlenden Aufzeichnungen der drei Tagesprognosen. Externe Aufzeichnungen bleiben unverändert.

**Konfiguration prüfen** zeigt fehlende Messwerte und den passenden Menüpunkt. Fehlende externe Aufzeichnungen sind mit Name und ID aufgeführt. Für die meisten genügt **Energie Manager → Energie-Assistent → Archivierung**. Steckerstatus und ein separat gewählter Fahrzeug-SoC werden direkt im Symcon-Archiv aufgezeichnet, wenn du sie dort aktivierst.

## Einzelkacheln

Für die **Gesamtansicht** verlinkst du die Hauptinstanz **PV-Einspeiseoptimierung** direkt in der Kachel-Visualisierung. Alternativ oder zusätzlich kannst du einzelne Schalter und Anzeigen als **Einzelkacheln** platzieren.

1. In der **PV-Einspeiseoptimierung** den Abschnitt **Einzelkacheln** öffnen.
2. Die gewünschten Schalter und Anzeigen auswählen und mit **Übernehmen** speichern.
3. Die neu angelegten Variablen unter der Hauptinstanz in der Kachel-Visualisierung platzieren.

**Automatische PV-Abregelung** und **Automatische Wallboxregelung** sind native Symcon-Schalter. Sie bedienen dieselben Automatiken wie die Gesamtansicht. **Protokoll**, **Solarproduktion und Prognose**, **PV-Leistung**, **Preisübersicht**, **Netzanschluss**, **Wallbox** und **Speicher** sind Stringvariablen mit der Darstellung **Webinhalt**.

Standardmässig ist keine Einzelkachel ausgewählt. Beim Abwählen entfernt das Modul die jeweilige Variable. Der Zustand der Automatik und die Gesamtansicht bleiben erhalten. Die Diagramme passen ihre Höhe dem verfügbaren Platz an und lösen keine zusätzlichen Geräte-, Archiv- oder Prognoseabfragen aus.

## Optionale Funktionen

- **Solarprognose** – Teilanlagen derselben Prognosegruppe werden addiert. Die Kachel zeigt den Mittelwert vollständiger Gruppen. Neue Daten von Meteoblue und Solcast fliessen sofort in die laufende Stunde und die weiteren Prognosen ein. Das Modul fordert bei Solcast pro Abruf 72 Stunden an. Die Stundenansicht fasst dafür jeweils zwei Solcast-Halbstunden zusammen. Solcast kann schon ab dem ersten Morgenabruf einbezogen werden, auch wenn die Nachtwerte fehlen. Für Solcast mit zwei Anlagen und zehn Anfragen pro Tag «Abrufe gleichmässig über den Sonnentag verteilen» wählen. Das ergibt bis zu fünf gemeinsame Abrufe.
  - **Prognosekorrektur zurücksetzen** findest du unter **Solarprognose**. Wenn du etwa die Anlagendaten im Solcast-Portal geändert hast, wähle dort die betroffene Gruppe und bestätige den Neustart. Für diese Gruppe gilt sofort Faktor 1,000. Die bisherigen Prognosen bleiben bis zum nächsten Abruf sichtbar. Für das Lernen zählen erst neue Prognosen aller aktiven Quellen der Gruppe. Bei eingeschalteter Automatik beginnt die Korrektur nach drei geeigneten Vergleichstagen. Andere Gruppen und Archivmesswerte bleiben erhalten.
- **Wallbox-Ladepause** – Im Energie Manager unter **Wallboxen** die gewünschte Wallbox bearbeiten. In der obersten **UND**-Gruppe **Wallbox-Ladepause = Aus** aus der PV-Einspeiseoptimierung ergänzen. In derselben UND-Gruppe **Steckerstatus = Ein** hinterlegen und **Übernehmen** klicken. **Konfiguration prüfen** meldet fehlende oder falsch verknüpfte Bedingungen auch bei ausgeschalteter Wallboxregelung. Die Einrichtung erfolgt ausschliesslich manuell im Energie Manager. Der Optimierer liest die Steckerbedingung anhand von Name oder Ident (z. B. **Steckerstatus** oder `PlugState`). Es ist keine zweite Zuordnung nötig. Die Wallbox auf **Automatisch** stellen und eine stündliche Solarprognose einrichten.
- **Push-Benachrichtigungen** – Im gleichnamigen Hauptmenü die Kachel-Visualisierungen hinzufügen. **Solar-Tagesbilanz**, **Prognosekorrektur**, **Einspeisebegrenzung**, **Wallboxregelung** und **Störungen** lassen sich pro Visualisierung einzeln wählen. Bei neuen Einträgen sind alle verfügbaren Themen angehakt. Für bestehende Visualisierungen die **Solar-Tagesbilanz** bei Bedarf aktivieren. Sie vergleicht 30 Minuten nach Sonnenuntergang die letzte Tagesprognose mit dem gemessenen Ertrag und nennt die Prognose für morgen. Im Protokoll lassen sich Meteoblue und Solcast bei getrennten Prognosegruppen einzeln vergleichen. Die übrigen Meldungen erfolgen nur bei Änderungen. [Details zu Push](ANLEITUNG.md#push-benachrichtigungen)

Mit **Übernehmen** speichern und **Konfiguration prüfen** ausführen. Kachel, Protokoll und Push melden Änderungen der Vorgabe. Die tatsächliche Umsetzung am Netzanschluss kontrollieren.

Erhält der Energie Manager von der Wallbox keinen oder nur verzögert einen Ladestand, lässt sich unter **Datenquelle → Optional · Externer Fahrzeug-SoC** eine eigene Prozentvariable auswählen.

Der Netzverlauf zeigt die letzten sechs Stunden. **Haus ohne Wallbox** zeigt unter **Netzanschluss** den aktuellen Hausverbrauch in kW. Das Modul addiert PV-Leistung, Netzbezug und Speicherentladung und zieht Einspeisung, Speicherladung und die Ladeleistung aller Wallboxen ab. Fehlen Messwerte, erscheint ein Strich. Dafür ist keine zusätzliche Aufzeichnung erforderlich.

Die Ladeplanung nutzt die im Energie Manager zugeordneten Messwerte und Bedingungen, die berechnete Einspeisevergütung, die stündliche PV-Prognose und bei Bedarf den externen Fahrzeug-SoC. Der Optimierer öffnet keine eigene Verbindung zur Wallbox.

Die Wallbox-Kachel lernt auch aus Teil- und Überschussladungen. Für alle Wallboxen berechnet das Modul die Ladeenergie aus der archivierten Ladeleistung des Energie Managers. Ein separater Energiezähler ist dafür nicht erforderlich. Ab fünf Prozentpunkten gibt es eine erste Schätzung, ab zehn zählt die Ladung für das [Ladeprofil](ANLEITUNG.md#wie-die-wallbox-ladeprofile-lernt). Gelernte Profile bleiben auch bei längeren Ladepausen erhalten. Die Ladevorschau reserviert Platz für erwarteten PV-Überschuss im nächsten Minuspreisfenster mit 20 % Prognosereserve. Das geschätzte Ladeziel lässt sich für die aktuelle Steckverbindung ändern. Es dient ausschliesslich der Planung. Bei fehlendem Steckerstatus regelt allein der Energie Manager.

[Ausführliche Anleitung zu Einstellungen, Regelung und Fehlersuche](ANLEITUNG.md)

## Versionsverlauf

- **1.0** – Initiale Version
