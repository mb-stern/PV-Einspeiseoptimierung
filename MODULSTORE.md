# PV-Einspeiseoptimierung

## Beschreibung

Die PV-Einspeiseoptimierung ergänzt den Symcon Energie Manager und hilft, Kosten bei negativer Einspeisevergütung zu vermeiden. Sie berechnet die Vergütung und gibt dem Energie Manager die maximal erlaubte Einspeisung vor. Der Energie Manager berücksichtigt den Eigenverbrauch, koordiniert die Verbraucher und regelt allein die Wechselrichter.

Die optionale Wallboxregelung pausiert eine laufende Ladung vor einem Minuspreisfenster nur dann, wenn der erwartete Solarüberschuss im Fenster für die Restladung bis 100 % reicht. Zu Beginn des Fensters gibt das Modul die Ladung wieder frei. Ladeleistung und Priorität bleiben beim Energie Manager.

Unter **Einzelkacheln** lassen sich Solarproduktion und Prognose, PV-Leistung, Preisübersicht, Netzanschluss, Wallbox und Speicher als Webinhalt auswählen. Jede gewählte Ansicht erscheint als Stringvariable unter der Hauptinstanz. Die Gesamtansicht bleibt erhalten.

## Version 1.0 – Initiale Version

Ab Symcon 8.1 mit aktuellem Energie Manager. Der HTML-Vollbildmodus ist ab Symcon 9.1 verfügbar. Die PV-Anlagen werden ausschliesslich im Energie Manager eingerichtet. Beide Variablen zur Einspeisebegrenzung manuell zuordnen. Die Kachel zeigt Prognosen, Messwerte, Preisübersicht und Protokoll.

## Dokumentation

[Anleitung zur PV-Einspeiseoptimierung](https://github.com/mb-stern/PV-Einspeiseoptimierung/blob/development/ANLEITUNG.md)
