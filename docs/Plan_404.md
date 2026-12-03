# Plan: Template-eigene 404-Seite

## Ausgangslage und Ziel

Core beantwortet unbekannte SEO-URLs sowie Anfragen mit unbekanntem oder
deaktiviertem Modul mit HTTP 404 und der eigenstaendigen Core-Vorlage
`system/template/error.404.tpl`. Diese wird ohne Layout angezeigt.

Template-Module sollen optional eine Seite `<layout>__error.404.tpl`
bereitstellen. Core ermittelt nur die konkrete Seite und deren Modul;
die normale Template- und PHP-Vererbung bestimmt Layout, Navigation,
Theme und Inhalte. Core darf weder ein bestimmtes Template-Modul noch
dessen Blocknamen voraussetzen. Ohne angebotene Seite bleibt die
bisherige direkte Core-404-Ausgabe erhalten. HTTP-Status und Browseradresse
bleiben unveraendert.

## Vorgehen

1. Mit dem vorhandenen Resolver und Theme-System pruefen, wie konkrete Seiten,
   Sub-Roots, Eltern- und ausgewaehlte Child-Templates vererbt werden. Keine
   gesonderte 404-Vererbung einfuehren. Konflikte mit Vererbung oder
   Berechtigungspruefung vor Aenderungen abstimmen.
2. Beide zentralen Core-404-Wege um die Auffindung aktiver, zur Theme-Auswahl
   passender Template-Seiten ergaenzen; ohne Angebot die Core-Seite ausgeben.
   Von Funktionsmodulen selbst gesetzte 404-Status bleiben unveraendert.
3. Im Frontend-Template eine 404-Inhaltsvorlage nach der Konvention
   bereitstellen. Das Template bestimmt den eigenen Block und behaelt sein
   Layout mit Navigation und Footer.
4. Template-Konzept, Vererbungsdokumentation und Modul-Changelogs aktualisieren;
   bei neuer Core-Funktion die benoetigte Core-Mindestversion im abhaengigen
   Frontend-Modul anheben.
5. Resolver, Smarty, Theme-Auswahl, Rechte und HTTP-Antwort mit gezielten Tests
   pruefen: gefundene und fehlende Seite, fremdes Layout, Eltern und
   ausgewaehlte Childs, ausgeschlossene Geschwister, Core-Fallback und
   bestehende regulaere Seiten.

## Offene Entscheidung

Mehrere voneinander unabhaengige passende Anbieter besitzen derzeit keine
globale Auswahl. Diesen Fall vor der Umsetzung gesondert abstimmen; keine
zufaellige Reihenfolge, Einstellung oder stillschweigende Fallback-Regel
festlegen.

## Status

Der Resolver wurde mit einem ausgewaehlten Child-Theme und gleichnamigen
konkreten Seiten im Eltern- und Child-Modul geprueft: Er nimmt nur die
konkrete Seite des als aktiv angegebenen Moduls in die Kette auf. Die
gleichnamige Elternseite wird nicht mitvererbt. Layout- und Theme-Beitraege
der ausgewaehlten Modulableitung werden dagegen normal einbezogen. Dieses
normale Verhalten soll laut Entscheidung beibehalten werden; eine eigene
Child-Seite ersetzt die Elternseite. Die Anwendung wurde noch nicht umgestellt.
