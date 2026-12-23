# PV-Einspeiseoptimierung – ausführliche Anleitung

[Zurück zur Kurzanleitung](README.md)

[Einrichtung](#einrichtung) · [Solarprognose](#solarprognose) · [PV-Regelung](#regelung) · [Wallbox](#automatische-wallboxregelung) · [Fehlersuche](#fehlersuche)

## Einrichtung

1. **Modul installieren.** Im IP-Symcon Modul-Store nach dem vollständigen Namen **PV-Einspeiseoptimierung** suchen, das Modul von **mb-stern** installieren und eine Instanz **PV-Einspeiseoptimierung** anlegen. Voraussetzung ist Symcon ab 8.1 mit einem aktuellen Energie Manager. Für die PV-Abregelung werden unter §9 die Option **Absolute Begrenzung (W)** und der Eingang **Einspeisebegrenzung aktiv** benötigt.
2. Beim Öffnen des Formulars sucht die PV-Einspeiseoptimierung nach vorhandenen Energie Managern, wenn eine Zuordnung fehlt. Unter **Datenquelle** auf **Energie Manager finden** klicken. Bei genau einer passenden Instanz trägt die Suche sie ins Formular ein. Bei mehreren werden Pfad und Objekt-ID angezeigt. Dann die passende Instanz in der gefilterten Auswahl wählen. Mit **Übernehmen** speichern.
3. Im **Energie Manager** unter **Energiepreise** die Variable **Marktdaten** der offiziellen Symcon-Instanz **Strompreis** auswählen und speichern. Für die Schweiz **EPEX Spot** und den Markt **CH** im Modul **Strompreis** einstellen. Die PV-Einspeiseoptimierung übernimmt die aktuellen und künftigen Preisintervalle über den Energie Manager.
4. Unter **Einspeisevergütung** die Währung wählen. Für CHF und andere Fremdwährungen übernimmt das Modul den EZB-Referenzkurs. Der verwendete Kurs und sein Datum stehen im Formular. Den Anteil und den Abzug entsprechend dem Vergütungsvertrag einstellen. Mit 100 % und 0 Abzug entspricht die berechnete Vergütung dem umgerechneten Börsenpreis. Uhrzeiten für die Kachel, den Niedertarif und die Tagesprognose folgen der Zeitzone des Symcon-Servers. [EZB-Referenzkurse](https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.de.html)
5. Die [Einspeisebegrenzung im Energie Manager einrichten](#regelung).
6. Die Instanz in der **Kachel-Visualisierung** hinzufügen. Mit dem zugeordneten Energie Manager und der gewählten Währung stehen die Marktdaten und bereits zugeordnete PV-Messwerte zur Verfügung. Abschnitte mit **Optional** lassen sich bei Bedarf öffnen. **Konfiguration prüfen** zeigt Hinweise zu den gespeicherten Zuordnungen und Messwerten. Vor der Prüfung Änderungen mit **Übernehmen** speichern.

**Übernehmen** aktualisiert mit der gespeicherten Konfiguration direkt die Kachel und die Ausgabevariablen. Für Prognoseabrufe gelten die eingestellten Intervalle und Abrufzeiten.

## Push-Benachrichtigungen

Im Hauptmenü **Push-Benachrichtigungen** die gewünschten Kachel-Visualisierungen hinzufügen. Für jede neue Zeile sind alle verfügbaren Meldungsarten angehakt. Die Empfängergeräte bestimmst du in der jeweiligen Visualisierung unter **Benachrichtigungen**. Ohne Ziel erfolgt kein Versand.

| Auswahl | Wann eine Nachricht kommt |
| --- | --- |
| Prognosekorrektur | Wenn sich die angewendete Korrektur der Solarprognose ändert. |
| Einspeisebegrenzung | Bei Aktivierung, Änderung der aktiven Wattgrenze oder Aufhebung. |
| Wallboxregelung | Wenn das Modul die Ladepause setzt oder aufhebt. Die Startmeldung nennt das geplante Ende. Nach Freigabe entscheidet der Energie Manager über die Ladung. |
| Störungen | Wenn aktuelle Preis- oder konfigurierte Prognosedaten 15 Minuten fehlen und sobald sie wieder verfügbar sind. |
| Solar-Tagesbilanz | Einmal täglich 30 Minuten nach Sonnenuntergang am Symcon-Standort. Bei bestehenden Visualisierungen separat aktivieren. |

Wiederholte Prüfungen bei gleichem Zustand lösen keine weiteren Nachrichten aus.

**Solar-Tagesbilanz** verwendet beim ersten Regeldurchlauf ab diesem Zeitpunkt die letzte verfügbare Tagesprognose aus der Kachel. Ein zusätzlicher Anbieterabruf entfällt. Der Push enthält Tagesprognose, gemessenen Solarertrag, Abweichung und Prognose für morgen. Eine positive Abweichung bedeutet Mehrertrag. Bei einer Prognose von 0 kWh entfällt die Prozentangabe. Bei fehlenden Messdaten erscheint ein Hinweis statt einer berechneten Abweichung.

Der Eintrag unter **Protokoll → Solarprognose** entsteht auch ohne Push-Empfänger. Für den direkten Vergleich Meteoblue und Solcast jeweils als eigene Prognosegruppe für die gesamte Anlage einrichten. Die Details zeigen je Gruppe die letzte Prognose und die Abweichung zum Ertrag. Teilanlagen innerhalb einer Gruppe werden zusammengezählt. Ohne konfigurierte Prognose oder ermittelbaren Sonnenuntergang entfällt die Bilanz.

## Untergrenze für die Einspeisevergütung

Die Option **Negative Einspeisevergütung auf 0 begrenzen** ist standardmässig aus. Aktiviere sie nur, wenn der Vertrag die Vergütung nach allen Zu- und Abschlägen in jedem einzelnen Intervall auf mindestens 0 begrenzt. Eine quartalsweise Minimalvergütung allein reicht dafür nicht aus.

Bei aktiver Option zeigen Preisübersicht und Vergütungsvariable für negative Ergebnisse 0 an. Damit gibt es für die PV-Abregelung und die Wallbox-Ladepause keine Minuspreisfenster mehr. Börsenpreis und Bezugstarif bleiben unverändert. Fehlende Preisdaten bleiben unbekannt.

## Daten aus dem Energie Manager

Der Energie Manager liefert Marktdaten, Netzwerte, Verbraucher, Wallbox- und Speicherdaten. Unter **Energieproduktion** jede PV-Anlage einmal eintragen. Die Leistungsvariablen in Watt sind auch die Grundlage für Solarertrag, Archivvergleich und Wallboxplanung. Die Solarprognosequellen bleiben im Optimierer.

**Konfiguration prüfen** kontrolliert die Zuordnung der Einspeisebegrenzung, die Messwerte, numerische Stellvariablen mit Aktion und die maximale Produktion. Ob eine Aktion wirklich die Produktion in Watt begrenzt, muss am Gerät geprüft werden. Für die Wallbox-Ladepause prüft das Modul Netz- und Ladeleistung, Modus, Fahrzeug-Ladestand, Steckerstatus, Archiv und Stundenprognose.

Änderungen an Freigabebedingungen, Steckerstatus und Betriebsart lösen eine Regelprüfung nach rund 250 ms aus. Leistungsänderungen am Netzanschluss und an den zugeordneten Geräten werden in einem Fenster von zwei Sekunden gebündelt. Der 15-Sekunden-Takt bleibt für Preiswechsel, zeitabhängige Bedingungen und als Rückfall bestehen. Vorhandene Archivwerte stehen sofort zur Verfügung. Das Modul liest den Verlauf alle fünf Minuten nach. Die Kachel zeigt **Netzanschluss** als eigenes Diagramm mit wahlweise 30 Minuten oder sechs Stunden Verlauf. Negative Werte stehen für Netzbezug, positive für Einspeisung. Der aktuelle Netzbezug oder die aktuelle Einspeisung steht in kW mit zwei Nachkommastellen neben dem Bezugstarif. Darunter stehen die aktuell gemessenen Verbraucher und Wallboxen des Energie Managers mit mehr als 50 W. Ihre Leistung steht ebenfalls in kW mit zwei Nachkommastellen.

**Archivaufzeichnungen prüfen und aktivieren**

1. Die gewünschte Zuordnung speichern und **Konfiguration prüfen** anklicken. Die Prüfung liest den Archivstatus und nennt fehlende Aufzeichnungen mit Namen und Objekt-ID.
2. **Eigene Modulvariablen aufzeichnen** erscheint nur, wenn Aufzeichnungen der PV-Einspeiseoptimierung fehlen. Der Button zeigt die betroffenen Modulvariablen. Erst **Ja** startet deren Aufzeichnung. Fehlende externe Aufzeichnungen stehen separat mit Name und ID im Prüfbericht. Bei Netz, PV, Speicher und Wallbox im **Energie Manager → Energie-Assistent → Archivierung** den genannten Messwert aktivieren. Für den Steckerstatus und einen separat gewählten Fahrzeug-SoC die genannte Variable direkt im **Symcon-Archiv** auswählen. Anschliessend erneut prüfen.
3. Das Modul prüft das Ergebnis und meldet, was noch fehlt. Die Aufzeichnung erfasst künftige Werte. Bestehende Daten bleiben erhalten. Speichern, Aktualisieren und ein Wechsel der Quelle ändern keine Aufzeichnungen. Alte Quellen können bei Bedarf direkt im Archiv deaktiviert werden.

Je nach Einrichtung umfasst die Prüfung die Leistung der PV-Anlagen, Netzbezug und Einspeisung, Ladestand der Speicher sowie Ladeleistung, Fahrzeug-SoC und Steckerstatus der gewählten Wallbox. Von den eigenen Modulvariablen prüft und aktiviert **Eigene Modulvariablen aufzeichnen** ausschliesslich die Aufzeichnung der drei Tagesprognosen.

**Solarertrag heute** zeigt den bisher erzeugten Ertrag in kWh. Das Modul integriert dafür die archivierten Leistungswerte aller eingebundenen PV-Anlagen seit Mitternacht in der Symcon-Zeitzone. Unter dem Tagesertrag steht die Uhrzeit der ersten positiven Leistungsmessung einer der eingebundenen Anlagen. Die Anzeige benötigt für jede Anlage eine vollständige Grundlage ab Tagesbeginn. Vom Energie Manager übernommene Anlagen verwenden dafür deren bereits zugeordnete Leistungsvariablen. Das Diagramm **Solarertrag** zeigt **Ist · gemessen** in Grün und **Soll · Prognose** in Orange. Die Stundenansicht zeigt die gemessenen und prognostizierten kWh je Stunde, die Tagesansicht die kWh je Tag. Für den laufenden Zeitraum zeigt der grüne Balken den bisherigen Ertrag.

## Protokoll

Der Optimierer protokolliert Änderungen der Einspeisebegrenzung mit Grund, Wallbox-Eingriffe und Prognosekorrekturen. Ein aktives Signal bestätigt allein die wirtschaftliche Entscheidung.

Die Schaltfläche **Protokoll** steht neben den Automatikschaltern. Das Protokoll zeigt je Seite zehn Einträge, jeweils den neuesten zuerst. Auf schmalen Kacheln öffnet es sich über die ganze Breite unter den Schaltern. Über **Ältere** und **Neuere** lassen sich die Seiten wechseln. Unter **Filter** kann die Liste nach Datum und Bereich eingeschränkt werden. Ein aufgeklappter Eintrag zeigt den Auslöser und die verfügbaren Werte zum Zeitpunkt des Eingriffs, etwa Vergütung, Netzleistung, Ladezustand und erwartetes Preisfenster. Markierungen in der Preisübersicht führen direkt zur Seite und zum passenden Eintrag. Die Zahl am Protokoll zeigt neue ungesehene Einträge. Beim ersten Laden der Kachel gilt der vorhandene Stand als gesehen. Beim Öffnen des Protokolls in der Gesamtansicht verschwindet die Zahl für alle bisherigen Einträge, auch bei aktiven Filtern oder mehreren Seiten. Nach dem Schliessen zählt sie neu eintreffende Meldungen. In der separaten Protokollkachel gelten die jeweils angezeigten Einträge als gesehen. Der Browser merkt sich den Stand pro Modulinstanz, sofern Browserspeicher verfügbar ist.

## Einspeisevergütung

`Vergütung [Zielwährung/kWh] = Spot [EUR/MWh] ÷ 1000 × Wechselkurs × Anteil [%] ÷ 100 − Abzug [Zielwährung/kWh] + HKN-Zuschlag [CHF/kWh bei CHF]`

Bei Marktdaten aus dem offiziellen Strompreis-Modul rechnet die PV-Einspeiseoptimierung dessen Basispreis, Aufschlag und Steuer auf den ursprünglichen Spotpreis zurück. Mit 80 EUR/MWh, 0,95 CHF/EUR, einem Anteil von 90 % und 0,01 CHF/kWh Abzug ergibt sich eine erwartete Vergütung von 0,0584 CHF/kWh. Mit 2 Rp./kWh HKN ergibt das 0,0784 CHF/kWh. Die optionale Nulluntergrenze gilt für das Endergebnis.

Die EZB veröffentlicht Referenzkurse an ihren Geschäftstagen. Das Modul verwendet auch am Wochenende die letzte Veröffentlichung und behält bei einer Störung den letzten verfügbaren Kurs bis zu sieben Tage. Fehlt danach ein aktueller Kurs, zeigt die Kachel den EUR-Börsenpreis weiter an und meldet die fehlende Umrechnung der Vergütung. [Veröffentlichung und Kursstand der EZB](https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.de.html)

## Solarprognose

Eine Prognosequelle für die Gesamtanlage genügt. Jede **Prognosegruppe** bildet die gesamte Anlage ab. Für eine gemeinsame Meteoblue-Abfrage Gruppe 1 wählen. Bei Solcast das Dach und den Carport jeweils mit ihrer eigenen Resource ID in Gruppe 2 eintragen. Das Modul addiert Dach und Carport und mittelt diese Summe mit Meteoblue. Aus 8 kWh und (6 + 4) kWh werden so 9 kWh. Unter **Gruppen vergleichen** zeigt die Kachel die einzelnen Ergebnisse.

Für jede Stunde und jeden Tag zählen nur vollständige Gruppen. Fehlt ein Teil, wird die Gruppe für diesen Zeitraum ausgelassen. Null ist ein gültiger Messwert.

Für **Solcast Rooftop** werden Standort, Anlagenleistung, Neigung, Ausrichtung und Wirkungsgrad im Solcast Toolkit gepflegt. Die **Rooftop Resource ID** steht in den Anlagendetails und der **API-Schlüssel** im Kontomenü. Der Symcon-Dialog zeigt diesen Hinweis bei der Anbieterwahl an. [Solcast Rooftop Sites](https://docs.solcast.com.au/docs/section/rooftop-sites-hobbyist)

Bei Meteoblue zeigt **Standort aus Symcon** die verwendeten Koordinaten aus **Kern-Instanzen → Standort** direkt im Dialog. Für einen abweichenden Anlagenstandort **Manuell** wählen. Bereits gespeicherte manuelle Koordinaten bleiben erhalten. Bei Symcon-Standort und Höhe `0` bestimmt Meteoblue die Höhe aus dem Geländemodell. Solcast verwendet den Standort der angegebenen Rooftop Resource ID. [Symcon-Standort](https://www.symcon.de/de/service/dokumentation/modulreferenz/kern-instanzen/location-control/) · [Meteoblue-Höhenmodell](https://docs.meteoblue.com/en/weather-apis/packages-api/overview)

Im Formular steht die Ausrichtung `0°` für Süd, `−90°` für Ost und `+90°` für West. Das Modul überträgt diese Werte als `180°`, `90°` und `270°` an Meteoblue. Bei fest montierten Modulen unter **Tracker** den Eintrag **Keiner** verwenden. Die weiteren Einträge entsprechen den API-Nachführungen `1` bis `5`. Korrekturfaktoren aus älteren Meteoblue-Prognosen werden nach dieser Korrektur auf Basis neuer Tageswerte ermittelt. [Meteoblue-Referenz für Ausrichtung und Tracker](https://docs.meteoblue.com/en/weather-apis/packages-api/history-and-climate-data)

Für eine gemeinsame Meteoblue-Abfrage mehrerer Flächen kann eine Ersatzfläche verwendet werden. Dazu die Ausrichtung und Neigung jeder Fläche als Flächennormale ausdrücken, die Normalen nach installierten kWp gewichten und aus ihrer Summe Neigung und Ausrichtung ableiten. Als Anlagenleistung gilt die Summe der installierten kWp. Bei spiegelbildlich geneigten, gleich grossen Ost- und Westflächen gleichen sich die seitlichen Anteile aus. Die Ersatzfläche liefert eine Gesamtprognose. Für die unterschiedlichen Stundenprofile einzelner Flächen werden separate Prognosen benötigt.

**Solarprognose und API-Schlüssel testen** ruft die gespeicherten aktiven Quellen sofort ab, auch nachts und vor Ablauf des eingestellten Abrufintervalls. Der Test meldet je Quelle empfangene Prognosewerte, einen abgelehnten Schlüssel oder weitere Abrufprobleme. Auch fehlgeschlagene Testabrufe zählen zum Tageslimit. Zeilen mit demselben Anbieter und API-Schlüssel teilen sich in einer Modulinstanz das Tageslimit in UTC. Bei mehreren Modulinstanzen mit demselben API-Konto die Kontolimite aufteilen.

**Abfragen von**, **Abfragen bis** und **Abrufintervall** legen den automatischen Abruf je Prognosezeile fest. Die Uhrzeiten folgen der Symcon-Zeitzone. Gleiche Uhrzeiten erlauben automatische Abrufe ganztägig. Die Option **Nur von Sonnenaufgang bis Sonnenuntergang** verwendet stattdessen das Tageslichtfenster aus **Kern-Instanzen → Standort**. Wenn Symcon bereits das nächste Ereignis anzeigt, werden die fehlenden Zeiten des aktuellen Tages aus den Standortkoordinaten berechnet. Die Konfiguration zeigt das Tageslichtfenster und den nächsten geplanten Abruf. Das Tageslimit bleibt wirksam. **Abrufe gleichmässig über den Sonnentag verteilen** teilt das Tageslichtfenster durch die Anzahl möglicher Abrufrunden. Ohne diese Option gilt tagsüber das feste Intervall (bei 0 jeweils 120 Minuten). Im eigenen Zeitfenster verteilt 0 die Abrufe gleichmässig. Das [kostenlose Solcast-Angebot](https://www.solcast.com/free-rooftop-solar-forecasting) erlaubt insgesamt bis zu zehn Anfragen täglich. Bei zwei Anlagen in beiden Zeilen dasselbe Tageslimit 10 einstellen. So sind bis zu fünf Runden möglich. Parallele Skripte deaktivieren. [Symcon Standort](https://www.symcon.de/de/service/dokumentation/modulreferenz/kern-instanzen/location-control/)

Sobald Meteoblue oder Solcast neue Werte liefert, werden die betroffenen Stunden einschliesslich der laufenden Stunde und die Tagesprognosen neu verrechnet. Beginnt eine Antwort erst in der nächsten Stunde, bleibt die bereits vorliegende Prognose für die laufende Stunde erhalten. Solcast liefert mittlere Leistungen in kW je halbe Stunde. Bei jedem Abruf werden die Stundenwerte für heute und morgen neu berechnet. Beispielsweise ergeben 2 kW und 4 kW für je eine halbe Stunde zusammen 3 kWh. Beginnt die Prognose bei Sonnenaufgang erst zur halben Stunde, zählt die verfügbare halbe Stunde ohne Hochrechnung. Bei jedem Abruf berechnet das Modul auch den heutigen Tagesertrag neu. Neue Halbstundenwerte ersetzen die bisherigen Prognosen für dieselben Zeiten. Für bereits vergangene oder im Abruf fehlende Intervalle bleiben die gespeicherten Prognosen des Tages erhalten. Fehlen Nachtwerte, zählt die Solcast-Prognose bereits am ersten Tag. Sie muss spätestens an der ersten Halbstundengrenze ab Sonnenaufgang beginnen und lückenlos bis Sonnenuntergang reichen. Das Modul übernimmt die verfügbaren Randintervalle vollständig. Bei Lücken am Tag nutzt es nur vollständige Prognosegruppen. Ohne Symcon-Standort bleibt ein vollständiger Kalendertag erforderlich. Meteoblue `pvpro-day` liefert Tageswerte direkt. Falls Meteoblue mehrere Energiefelder oder keine Einheiten liefert, den Feldnamen unter `data_day` und die Einheit in der Tabellenzeile angeben. Prognosen älter als 36 Stunden gelten als fehlend.

Unter der Modulinstanz stehen **Solarprognose heute**, **Solarprognose morgen** und **Solarprognose übermorgen** als Float-Variablen für die Gesamtprognose in kWh. Bei fehlenden Daten enthält die Tagesvariable `0 kWh`, und die Kachel zeigt eine Lücke.

In jeder Prognosequelle lässt sich die **automatische Prognosekorrektur** ein- und ausschalten. Sie vergleicht je Gruppe getrennt einmal täglich alle geeigneten Tage aus den letzten 14 abgeschlossenen Kalendertagen und braucht mindestens drei Vergleichstage mit gleichbleibenden Anlagenparametern und Messvariablen. Tage mit Abregelung oder fehlenden Messwerten zählen nicht. Bei einer einzelnen Meteoblue-Quelle bleiben Vergleichstage beim Ändern des Wirkungsgrads erhalten. Die gespeicherten Prognosen werden für den Vergleich mit dem neuen Ausgangswert umgerechnet. Die Anlagenparameter und Messvariablen müssen übereinstimmen. Der Korrekturfaktor ist auf 0,50 bis 1,50 begrenzt. Beim ersten Aktualisieren nach Mitternacht wendet das Modul die Korrektur für alle Gruppen auf die vorhandenen Tages- und Stundenprognosen an. Für eine einzelne Meteoblue-Quelle rechnet es vom bisherigen auf den neuen Wirkungsgrad um. Der nächste geplante Abruf verwendet diesen bereits, sodass die Korrektur nur einmal wirkt. Liegt der Ausgangswert bei 0,900 und der gemessene Ertrag 10 % unter der Prognose, fragt das Modul Meteoblue mit 0,810 ab. Der Wirkungsgrad bleibt auf höchstens 1,000 begrenzt. Bei mehreren Quellen korrigiert das Modul nur den Beitrag der ausgewählten Quellen. Bei gleichem Wirkungsgrad für heute und morgen zeigt die Kachel einen gemeinsamen Wert an. Ein gemeinsamer Abruf verwendet denselben Wirkungsgrad für alle gelieferten Tage. Das Protokoll zeigt bei Änderungen den vorherigen und neuen Wert und die verglichenen Erträge. Beim Ausschalten gilt ab der nächsten Aktualisierung wieder der Ausgangswert.

Oberhalb des Balkendiagramms lässt sich zwischen **Tagesansicht** und **Stundenansicht** umschalten. Ein Balken zeigt den Tagesertrag in kWh oder den Ertrag einer Stunde in kWh. Beim Antippen oder Überfahren erscheint der Wert im Kopf der Grafik. Die Tagesansicht deckt heute bis übermorgen ab. Die Umschaltung verwendet die bereits geladenen Daten.

Die **Preisübersicht** zeigt die Einspeisevergütung in der gewählten Währung. Für CHF erscheint sie in Rp./kWh. Jeder Balken entspricht einem Handelsintervall, etwa einer Viertelstunde oder einer Stunde. Negative Vergütungen stehen unter der Nulllinie. Die Grafik endet beim letzten verfügbaren Intervall, spätestens zum Ende des nächsten Kalendertags in der Symcon-Zeitzone.

Einen vereinbarten Zuschlag für Herkunftsnachweise bei **CHF** unter **Einspeisevergütung → Optional · Anteil, Zuschlag und Abzug → HKN-Zuschlag für eingespeisten Solarstrom** in Rp./kWh eintragen. Das Modul addiert ihn nach der Umrechnung des Börsenpreises und berücksichtigt ihn bei der PV-Abregelung und bei der Wallboxregelung.

Mit **Stundenwerte (PV Pro 1h)** enthält ein Meteoblue-Abruf Stunden- und Tageserträge. In der Stundenansicht zeigt jeder Balken den prognostizierten Ertrag der jeweiligen Stunde in kWh. Die Tagesvariablen verwenden die Tageserträge in kWh, einschliesslich des Tages übermorgen. Meteoblue berechnet bei mehreren Auflösungen desselben Pakets die teuerste Auflösung. Bei einem Abrufintervall von 120 Minuten und dem Fenster 07:00 bis 21:00 Uhr sind höchstens sieben automatische Abrufe pro Tag geplant. [Meteoblue Forecast API](https://my.meteoblue.com/packages/redoc)

Die Kachel nutzt je nach Breite eine, zwei oder drei Spalten. Auf breiten Bildschirmen stehen Solarproduktion und PV-Leistung, Preisübersicht und Netzanschluss sowie Wallbox und Speicher in drei unabhängigen Spalten. Der Abstand zwischen den Kacheln einer Spalte bleibt gleich, wenn eine andere Spalte höher wird. Der Netzanschluss zeigt die letzten sechs Stunden. Im Fenster **Solarproduktion** stehen der bisher gemessene Tagesertrag und die Prognosen für heute und morgen in kWh über dem Diagramm. Unter den Tageswerten stehen Anbieter und Zeitpunkt des nächsten Abrufs. Fallen mehrere Abrufe in dieselbe Minute, nennt die Kachel alle beteiligten Anbieter. **Gruppen vergleichen** zeigt den nächsten Termin je Quelle. **PV-Leistung** zeigt die aktuelle Gesamtleistung, Fünf-Minuten-Mittel in kW aus dem Archiv und die Leistung je Anlage. Die Zeitachse folgt Sonnenaufgang und Sonnenuntergang aus dem Symcon-Standort. Fehlen diese Zeiten, steht der bisherige Tagesverlauf zur Verfügung. Die aktuelle Einspeisevergütung steht in der **Preisübersicht** über der Grafik. Die Titelzeile zeigt den Status der Einspeisebegrenzung und der Wallbox bei genügend Platz nebeneinander. Bei aktiver Einspeisebegrenzung nennt sie das voraussichtliche Ende des laufenden Minuspreisfensters. Eine aktive Wallbox-Ladepause endet mit dem Beginn des geplanten Minuspreisfensters. Der **Speicher** steht unter der Wallbox und zeigt den aktuellen Ladezustand in Prozent und die Lade- oder Entladeleistung in kW nebeneinander. Die Verlaufsgrafik zeigt den Ladezustand der letzten sechs Stunden aus dem Symcon-Archiv. Ein gemeinsamer Wirkungsgrad steht klein unter den Prognosen. Bei abweichenden Wirkungsgraden oder Prognosefaktoren stehen die Werte beim jeweiligen Tageswert. Die Neuberechnung der Korrektur verursacht keinen zusätzlichen Abruf. Änderungen der angewendeten Korrektur stehen im **Protokoll** oben in der Kachel. Die Kachel übernimmt Text, Akzent und Hintergrund aus dem Symcon-Design. Für die Vollbildansicht steht der HTML-SDK-Vollbildmodus ab Symcon 9.1 zur Verfügung. [Symcon HTML-SDK](https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/html-sdk/)

## Einzelkacheln

Unter **Einzelkacheln** die gewünschten Schalter und Ansichten auswählen und mit **Übernehmen** speichern. Die Variablen unter der Hauptinstanz in der Kachel-Visualisierung platzieren oder am gewünschten Ort verlinken. Die Gesamtansicht bleibt unabhängig davon verfügbar.

Die beiden Schalter **Automatische PV-Abregelung** und **Automatische Wallboxregelung** sind boolesche Variablen. Sie schalten dieselbe Automatik wie die jeweiligen Buttons in der Gesamtansicht. Das Abwählen eines Schalters entfernt dessen Variable und lässt den letzten Schaltzustand bestehen.

Für die folgenden Anzeigen erstellt das Modul Stringvariablen mit der Darstellung **Webinhalt**.

| Ansicht | Inhalt |
| --- | --- |
| Protokoll | Neueste Einträge zuerst, zehn pro Seite, mit Datum und Bereich als Filter |
| Solarproduktion und Prognose | Gemessener Ertrag und Prognose mit Tages- und Stundenansicht |
| PV-Leistung | Aktuelle Leistung, Tagesverlauf und einzelne Anlagen |
| Preisübersicht | Aktuelle Einspeisevergütung und Preisverlauf |
| Netzanschluss | Netzleistung, Hausverbrauch, Bezugstarif und Verlauf |
| Wallbox | Ladestand, Ladevorschau, Ladeverlauf und gelernte Profile |
| Speicher | Ladestand, Leistung und Verlauf der letzten sechs Stunden |

Die Diagramme verwenden die bereits berechneten Daten und werden höchstens einmal pro 15 Sekunden aktualisiert. Das Protokoll folgt Änderungen der Einträge. Die Anzeigen benötigen keine eigene Archivaufzeichnung. Beim Abwählen wird die jeweilige Anzeigevariable entfernt. Verknüpfungen auf diese Variable verlieren dabei ihr Ziel.

Die Diagrammansicht kannst du in jeder Kachel unabhängig umschalten. Die Diagrammhöhe passt sich dem verfügbaren Platz an. Bei sehr kleinen Kacheln oder aufgeklappten Details lässt sich der Inhalt scrollen. Ladeziel und Einspeisetest bedienst du in der Gesamtansicht.

## Einspeisung testen

1. Bei Sonne und PV-Überschuss warten, bis der Speicher lädt. **Automatische PV-Abregelung** einschalten. Der Test benötigt eine gültige Vergütung von mindestens null, Netzmesswerte, die Zuordnung der Einspeisebegrenzung in Watt und eine steuerbare PV-Anlage im Energie Manager.
2. Oben **Einspeisetest** öffnen. Über dem Schieber stehen die aktuellen Leistungen von Netz, PV und Speicher in kW mit der Richtung des Stromflusses. Die maximal erlaubte Netzeinspeisung wählen. **0 W** bedeutet Nulleinspeisung als Ziel am Netzanschluss. Der Energie Manager bestimmt die Produktionsleistung. Der Test kann den vergüteten Ertrag reduzieren.
3. **Test starten** drücken. Erst jetzt gilt die Vorgabe. Für weitere Stufen den Schieber bewegen und **Wert übernehmen** drücken. Nach jeder Änderung die Reaktion des Energie Managers und neue Messwerte abwarten. Die Laufzeit bleibt insgesamt drei Minuten.
4. **Speicher** mit dem Ausgangswert vergleichen. Positive Werte bedeuten Laden. Beim Netz steht ein positiver Wert für Einspeisung. Die Stellvariablen zeigen Sollwerte in Symcon. Ob der Speicher weiterlädt, zeigt seine gemessene Leistung bei vergleichbarer Sonne und Last.
5. Den Test stoppen oder automatisch auslaufen lassen. Symcon überwacht die Laufzeit auch bei geschlossener Kachel. Nach rund einer Minute ergänzt die Tabelle den Vergleichswert **Danach**. Der nächste Test ersetzt den Vergleich.

Der Test verändert die Preisdaten nicht. Bei negativer Vergütung endet der Test und die automatische Grenze gilt. Beim Ausschalten der PV-Automatik oder bei ungültigen Preisen wird die Vorgabe inaktiv. Das Protokoll dokumentiert die Änderungen.

## Regelung

Im Energie Manager unter **Energieproduktion** je Anlage die aktuelle Produktion in Watt, die Aktion für die Produktionsgrenze in Watt und die maximale Produktion in Watt einrichten. Eine relative Prozentgrenze oder eine separate Begrenzung des Netzexports ist keine gleichwertige Produktionsvorgabe. Ohne Messwerte fehlen Verläufe und die Grundlage für die Ladepause.

Im Energie Manager unter **Konfiguration für §14a und §9** die Ausgaben manuell zuordnen.

| Feld | Auswahl |
| --- | --- |
| Eingabetyp für maximale Einspeisung (§9) | Absolute Begrenzung (W) |
| Einspeisebegrenzung (§9) | Erlaubte Einspeisung (`MaximumFeedIn`, Integer in W) |
| Einspeisebegrenzung aktiv (§9) | Einspeisebegrenzung aktiv (`MaximumFeedInActive`, Boolean) |

**Netzbetreibervorgaben haben Vorrang.** Bereits dafür belegte Eingänge nicht überschreiben. Das Modul führt verschiedene Vorgaben nicht zusammen.

Die PV-Automatik gibt bei negativer effektiver Einspeisevergütung **0 W** für den gesamten Netzanschluss vor. Nur während eines manuellen Einspeisetests gilt der am Schieber gewählte Wert. Bei null oder positiver Vergütung bleibt die automatische Begrenzung inaktiv. Bei fehlenden oder ungültigen Preisdaten wird die Vorgabe deaktiviert und die Kachel zeigt einen Hinweis. Die Ausgaben ändern sich nur bei Wertwechsel.

**Automatische PV-Abregelung** schaltet die preisabhängige Einspeisebegrenzung in der Kachel ein und aus. Beim ersten Start ist die Automatik eingeschaltet. Die Auswahl bleibt nach einem Neustart erhalten. **Aus** setzt die Aktivierung auf Nein. Der Energie Manager berücksichtigt den Wattwert nur bei aktiver Begrenzung. **Ein** prüft sofort die aktuelle Vergütung. Die Wallboxregelung ist unabhängig davon.

Das **Protokoll** erfasst die Einspeisebegrenzung mit Uhrzeit, Aktivstatus, Wattwert, Grund und verfügbarer Vergütung. Auch ein Wechsel der Automatik oder des inaktiven Wattwerts erscheint dort. Unveränderte Prüfungen erzeugen keine weiteren Einträge. Die Einträge dokumentieren die Ausgaben des Optimierers. Ob der Energie Manager sie umsetzt, zeigt der Netzanschluss.

Der Energie Manager berücksichtigt den Eigenverbrauch und verteilt die erlaubte Produktion. Die Kachel zeigt die Vorgabe und gegebenenfalls das voraussichtliche Ende des Minuspreisfensters. Die tatsächliche Reaktion anhand der Messwerte prüfen. Tage mit aktiver Vorgabe sind vom automatischen Prognosevergleich ausgeschlossen.

## Speicher und Bezugstarif

Der **Speicher** in der Kachel übernimmt Ladestand und Lade- oder Entladeleistung automatisch aus dem Energie Manager. Der Verlauf stammt aus dem Symcon-Archiv. Bei mehreren Speichern zeigt die Kachel die gesamte Lade- oder Entladeleistung und den nach Kapazität gewichteten Ladestand. Fehlt ein Messwert oder eine Kapazität für die Berechnung, erscheint beim betroffenen Gesamtwert ein Strich. Für die Wallbox-Ladepause berücksichtigt die Überschussrechnung alle im Energie Manager zugeordneten Speicher.

Die Speicherautomatik liegt beim Energie Manager oder Wechselrichter.

Unter **Bezugstarif → Tarifart** zwischen **Fix** und **Dynamisch** wählen. Bei **Fix** den Gesamtpreis oder Energiepreis und variable Netzkosten getrennt eingeben. Für Hoch-/Niedertarif den Niedertarif und sein lokales Zeitfenster ergänzen. Bei **CHF** die Preise in **Rp./kWh** eingeben, beispielsweise `24,8` für 0,248 CHF/kWh.

## Verbraucher bei hohem Netzbezug

Netzbezugsgrenze, Verbraucher und Überschussnutzung werden im Energie Manager eingerichtet.

## Automatische Wallboxregelung

Ohne Wallbox im Energie Manager entfallen in der Kachel der Wallboxbereich, der Schalter und die Statusmeldung. Der Netzanschluss und der Einspeisetest zeigen dann **Hausverbrauch**. Die Wallboxoptionen im Formular und bei den Push-Benachrichtigungen erscheinen nach dem Einrichten einer Wallbox beim nächsten Öffnen der Konfiguration. Die Variable **Wallbox-Ladepause** bleibt erhalten.

**Automatische Wallboxregelung** plant die Ladepause vor einem Minuspreisfenster. Eine einzelne Wallbox wird automatisch erkannt. Bei mehreren Wallboxen lässt sich das gewünschte Gerät unter **Datenquelle** wählen.

Die Kachel zeigt Ladeleistung, SoC und deren Verlauf aus dem Symcon-Archiv. Bei erkanntem Steckerstatus wird der Fahrzeug-SoC ausgeblendet, wenn der Stecker frei ist. Nach dem Anstecken steht **Warte auf aktuellen Ladestand**, bis die SoC-Variable in Symcon nach dem Steckerwechsel auf einen gültigen Prozentwert wechselt. Wiederholungen des alten Werts lösen den Hinweis nicht auf. Bis dahin läuft das Laden nach den Regeln des Energie Managers. Die PV-Einspeiseoptimierung verwendet den alten Wert weder für die Ladepause noch zur Beurteilung, ob die Wallbox Überschuss aufnehmen kann. Die **Ladevorschau** zeigt beim normalen Laden **Lädt über Energie Manager** und beim Erreichen des Planziels **Ladeziel erreicht**. Bei einer geplanten Ladepause stehen dort die Uhrzeit der Freigabe und der erwartete PV-Überschuss. Weitere negative Einspeisefenster und die erwartete PV-Erzeugung lassen sich bei Bedarf aufklappen. Die Vorschau steuert weder eine Abfahrtszeit noch das Ladelimit im Auto.

### Wie die Wallbox Ladeprofile lernt

**Externer Ladestand (optional).** Wenn der Energie Manager von der Wallbox keinen oder nur verzögert einen SoC erhält, unter **Datenquelle → Optional · Externer Fahrzeug-SoC** eine numerische Variable mit 0 bis 100 % auswählen. Bei mehreren Fahrzeugen muss sie den Ladestand des jeweils angeschlossenen Autos liefern. Die Auswahl gilt nur für die gewählte Wallbox. Zum Zurückwechseln auf den Energie Manager das Feld leeren und übernehmen.

Die Kachel, das Lernen der Ladeprofile und die Ladepause verwenden dieselbe Quelle. Nach einem Quellenwechsel die Aufzeichnung über **Konfiguration prüfen** kontrollieren. Ohne bisherige Archivwerte beginnt das Lernen mit den nächsten Ladungen. Bei fehlendem oder ungültigem externem SoC plant das Modul keine Ladepause. Der Energie Manager steuert weiter.

**Teilladungen genügen.** Das Fahrzeug muss weder 80 % noch 100 % erreichen. Das Modul lernt auch beim manuellen Laden und bei wechselnder Ladeleistung. Die Ladeleistung und standardmässig auch der Ladestand stammen aus den im Energie Manager hinterlegten Variablen. Für alle Wallboxen berechnet das Modul die Ladeenergie aus der archivierten Ladeleistung. Es multipliziert jeden Messwert über 50 W mit der Dauer bis zur nächsten Messung und addiert die Teilmengen in kWh. Ein Messwert gilt für höchstens 45 Minuten.

- **Ab 5 Prozentpunkten** zeigt die Kachel eine erste Schätzung. Bei jedem neuen verwertbaren SoC-Wert wird sie aktualisiert. Ein nach unten korrigierter Startwert setzt die Schätzung für den betroffenen Messabschnitt zurück.
- **Ab 10 Prozentpunkten** erscheint der laufende Vorgang unter **Gelernte Ladeprofile**, auch bei eingestecktem Fahrzeug und 0 W. Weitere Messungen aktualisieren denselben Vorgang. Bei der Zuordnung zu einem früheren Profil dient der aktuelle Vorgang nie als seine eigene Bestätigung.
- **Bei verzögertem Ladestand** prüft das Modul nach zehn verwertbaren Prozentpunkten im selben Ladeabschnitt, ob der Anstieg zur geladenen Energie passt. Bei starken Abweichungen bleibt die Schätzung vorerst gleich. Holt der Ladestand innerhalb von 45 Minuten auf, wertet das Modul Energie und Ladestand ab dem letzten plausiblen Wertepaar gemeinsam aus.
- **Bei Ladepausen** zählt das Modul verwertbare Messabschnitte zusammen, falls der Steckerstatus dieselbe Verbindung bestätigt. Sechs Prozentpunkte vor einer Pause und vier danach ergeben so einen Vorgang mit zehn Prozentpunkten.
- **Für die letzten 30 Tage** liest das Modul die Archivwerte in mehreren Abschnitten und fasst ähnliche Schätzungen zu Profilen zusammen. Die Kachel zeigt den Median je Profil. Das Modul speichert jeden verwertbaren Ladevorgang als Zusammenfassung dauerhaft in der Instanz, getrennt nach Wallbox und SoC-Quelle. Weitere Messungen desselben Vorgangs aktualisieren die Zusammenfassung. Einmal gespeicherte Vorgänge bleiben auch nach längeren Pausen und bei Archivlücken erhalten. Beim Zurückwechseln zu einer früheren Quelle stehen deren gespeicherte Profile wieder bereit.

Eine Ladung von 7,3 kWh für einen Anstieg von 40 auf 50 % entspricht hochgerechnet 73 kWh für 100 Prozentpunkte. Darin sind Ladeverluste enthalten. Die Restenergie bis zum Planziel ist eine Rechengrösse. Das Modul ändert weder das Ladeziel noch die Kapazitätseinstellung im Energie Manager. Ein Ladeprofil ist eine Schätzung und keine eindeutige Fahrzeugkennung.

### Ladeziel für die Planung

Bei eindeutig passendem Profil gilt das letzte plausibel erkannte Ladeziel, sonst 100 %. Unter **Ladevorschau → Ladeziel** lässt sich für die aktuelle Steckverbindung ein Wert von 1 bis 100 % wählen. **Automatisch** setzt die Auswahl zurück. Diese Vorgabe bestimmt nur, wie viel Energie für das Minuspreisfenster reserviert wird. Das Fahrzeug kann über das Planziel hinaus laden.

Nach mindestens zehn verwertbaren Prozentpunkten erkennt das Modul 100 % bei beendeter Ladung. Niedrigere Ziele sind Schätzungen. Dafür müssen bei eingestecktem Fahrzeug mindestens 15 Minuten lang der SoC stabil, die Ladeleistung höchstens 50 W und der Sollwert positiv sein. Im Automatikmodus muss zudem mindestens die konfigurierte Mindestladeleistung ins Netz fliessen. Eigene Ladepausen und manuell übersteuerte Ziele dienen nicht als Lernbeispiel. Ein Stromausfall oder ein fahrzeugseitiger Stopp kann dennoch wie ein Ladeziel aussehen.

Die Planung verwendet ausschliesslich die bisherigen Messwerte, Preise und Prognosen. Für die Pause und das einmalige Ziel braucht sie einen erkennbaren Anschlusszeitpunkt. Der Steckerstatus stammt aus der Freigabebedingung der Wallbox im Energie Manager. Fehlt ein sicherer Steckerstatus, bleibt die Ladung beim Energie Manager. Die Kapazitätsschätzung kann auch mit archivierter Ladeleistung und SoC arbeiten.

## Ladepause vor einem Minuspreisfenster

1. In der PV-Einspeiseoptimierung unter **Datenquelle** die passende Wallbox auswählen und die Konfiguration übernehmen. Der Abschnitt zeigt einen Hinweis, wenn die Bedingung für die Ladepause fehlt.
2. Im Energie Manager unter **Wallboxen** die gewählte Wallbox bearbeiten. In den Bedingungen die Variable **Wallbox-Ladepause** der PV-Einspeiseoptimierung anhand der angezeigten ID auswählen. Den Vergleich **gleich Aus** genau einmal in der obersten **UND**-Gruppe eintragen. In derselben Gruppe den Steckerstatus als boolesche Variable **gleich Ein** hinterlegen. Die Variable muss anhand von Name oder Ident eindeutig als Steckerstatus erkennbar sein, beispielsweise **Steckerstatus**, **Fahrzeug angeschlossen** oder `PlugState`. Bei fehlender oder mehrdeutiger Zuordnung bleibt die Ladepause aus. **Konfiguration prüfen** kontrolliert beide Bedingungen auch bei ausgeschalteter Wallboxregelung und nennt die erforderlichen manuellen Änderungen. Der Optimierer ändert die Bedingungen nicht. Weitere Bedingungen beibehalten. Bestehende **ODER**-Alternativen gemeinsam als Untergruppe der **UND**-Gruppe erhalten. Mit **Übernehmen** speichern. Beim erneuten Öffnen der PV-Einspeiseoptimierung verschwindet der Hinweis, wenn die Bedingung korrekt eingerichtet ist.
3. Den Wallbox-Modus **Automatisch** beibehalten und in der PV-Kachel **Automatische Wallboxregelung** einschalten. Falls die Regel noch fehlt oder anders verknüpft ist, zeigt die Kachel einen Hinweis und der Energie Manager lädt wie gewohnt.

Die PV-Einspeiseoptimierung hält nur bei angeschlossenem Fahrzeug ein bereits laufendes Laden an. Dazu braucht sie ein erkanntes Ladeprofil, den geschätzten Bedarf bis zum Planziel, aktuelle Netz- und PV-Messungen und eine vollständige Stundenprognose für das nächste negative Preisfenster. Vom erwarteten Ertrag zieht sie eine Prognosereserve von 20 %, den gemessenen Hausverbrauch, 200 W Reserve sowie die noch mögliche Ladung der Speicher ab. Das Modell berücksichtigt die Mindestleistung der Wallbox sowie die tatsächlich beobachtete Ladeleistung. Reicht der Überschuss nur für einen Teil der Restladung, zeigt die Kachel, bis zu welchem Ladestand der Energie Manager zunächst weiterladen kann. Die Planung wird fortlaufend überprüft. Die Pause greift, wenn der verbleibende Überschuss im Fenster voraussichtlich für die Restladung ausreicht. Zwischen fünf und zehn Prozentpunkten SoC-Anstieg verwendet sie die Schätzung nur bei einem eindeutig passenden vorhandenen Ladeprofil und rechnet mit einer Reserve für gerundete SoC-Meldungen. Bei mehreren passenden Profilen bleibt die normale Ladefreigabe bestehen. Aktives Nachtladen oder Günstiges Laden im Energie Manager hat Vorrang.

Zu Beginn des Minuspreisfensters setzt die PV-Einspeiseoptimierung **Wallbox-Ladepause** auf **Aus**. Der Energie Manager übernimmt die Ladeentscheidung mit seinen normalen Überschussregeln, der eingestellten Priorität und den vorhandenen Bedingungen. Auch bei ungenügender Prognose, fehlenden Messwerten, Abstecken, Moduswechsel oder ausgeschaltetem Kachelschalter endet die Pause. Die Pause läuft ebenfalls ab, wenn die Prognoseprüfung ausbleibt. Die Kachel zeigt die Pause, den erwarteten Überschuss und den Ladebedarf. Start und Ende erscheinen im **Protokoll**.

## Dynamischer Bezugstarif und günstiges Laden im Energie Manager

Unter **Bezugstarif → Tarifart → Dynamisch** lässt sich der Bezugspreis aus dem Day-Ahead-Preis berechnen. Das Modul rechnet den Börsenpreis in die konfigurierte Währung pro kWh um und addiert den eingegebenen Bezugskostenaufschlag. Die Kachel zeigt den aktuellen Bezugspreis. Das Modul stellt die berechneten Intervalle als Symcon-Variable bereit. Für CHF wird der Aufschlag in Rp./kWh eingegeben. Zum Aufschlag gehören die laut Vertrag zusätzlich anfallenden Kosten und Abgaben pro kWh. Die Einspeisevergütung verwendet ihre eigenen Konditionen.

Für **Günstiges Laden** im Energie Manager dessen Strompreisquelle auf die passenden Marktdaten einstellen und den Speicher ab Symcon 8.1 als direkt schaltbar einrichten. Beim Aktivieren des dynamischen Bezugstarifs legt die PV-Einspeiseoptimierung die Ausgabe **Bezugspreise für Energie Manager** bei Bedarf an. Die unter **Energiepreise** ausgewählte Variable bleibt die Quelle für die PV-Einspeiseoptimierung. In dieser Verbindung würde die Rückführung der Ausgabe in den Quell-Energie-Manager einen Kreis erzeugen. Günstiges Laden für den Speicher wird direkt im Energie Manager bedient.

## Fehlersuche

| Beobachtung | Was prüfen? |
| --- | --- |
| Keine Begrenzung trotz negativem Börsenpreis | Effektive Vergütung inklusive HKN und Nulluntergrenze prüfen. Bei aktiver Einspeisebegrenzung die Zuordnungen und Produktionsgrenzen im Energie Manager kontrollieren. |
| Wallbox lädt ohne Pause weiter | Modus **Automatisch**, Steckerbedingung, aktueller Ladestand und Stundenprognose prüfen. Bei zu wenig erwartetem Überschuss läuft das Laden regulär weiter. |
| Messwerte fehlen | Einstellungen mit **Übernehmen** speichern und **Konfiguration prüfen** aufrufen. Für Verläufe zusätzlich die Archivaufzeichnung kontrollieren. |

## Schnittstellen

- [IP-Symcon Entwicklerdokumentation (llms.txt)](https://www.symcon.de/de/llms.txt)
- [Symcon HTML-SDK](https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/html-sdk/)
- [Symcon Energie Manager](https://www.symcon.de/de/service/dokumentation/modulreferenz/energie/energie-manager/)
- [Offizielles IP-Symcon-Strompreis-Modul](https://github.com/symcon/Strompreis)
- [Meteoblue Weather API](https://docs.meteoblue.com/en/weather-apis)
- [Solcast API](https://docs.solcast.com.au/)
