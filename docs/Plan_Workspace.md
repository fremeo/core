# Plan: Workspace

Dieses Dokument wird bei bestaetigten Workspace-Erweiterungen im selben
Arbeitsschritt fortgeschrieben. Es beschreibt den aktuellen Stand und offene
Entscheidungen; neue Funktionen sind damit nicht automatisch beauftragt.

## Zweck und Abgrenzung

Der Workspace ist eine allgemeine Arbeitsoberflaeche fuer Fachmodule wie PIM
und Warenwirtschaft. Der bestehende Admin bleibt ein eigener Bereich und wird
fuer diese Oberflaeche nicht umgestaltet. Shop-Artikel und Kategorien bleiben
in ihren bisherigen Admin-Dateien; fachlich ausgearbeitete Workspace-Seiten
werden erst in einem spaeteren Schritt geplant.

Die beabsichtigte Abhaengigkeit von WaWi und Shop auf ein PIM sowie die
Aufteilung der Artikeldaten sind noch zu planen; kein PIM oder WaWi ist
mit diesem Grundrahmen implementiert.

## Umgesetzter Grundrahmen

- `index__workspace.tpl` stellt einen neutralen Rahmen mit
  `workspace_navigation`, `inner_body` und `inner_footer` bereit.
  Module koennen diese Smarty-Bloecke erweitern.
- CSS und JavaScript des Workspace werden nur fuer den `workspace`-Zweig
  eingebunden. Der Admin behaelt seine eigene Navigation und Seitenaktionen.
- Die gemeinsame Aktionsleiste unterhalb des Inhalts zeigt OK und Abbrechen
  nur fuer `form#save`. Rechts steht `workspace-action-extra` fuer seitliche
  Aktionen wie Paging zur Verfuegung.
- Markierte Links `data-workspace-ajax` laden nur den Inhalt; dabei bleibt
  die Browseradresse unveraendert. Abbrechen laedt die intern gespeicherte
  Inhaltsadresse per AJAX neu. Formularaktionen ohne eigene Adresse werden
  auf die geladene Seite gesetzt.
- `R[WorkspaceFragment]=1` liefert ausschliesslich im Workspace-Zweig den
  Inhaltsrahmen mit `data-workspace-fragment`; direkte Aufrufe liefern die
  vollstaendige Seite. Die vorhandene Seitenrechtepruefung bleibt erhalten.
- OK sendet das Formular per AJAX. Waehrenddessen ist OK rot; bei erfolgreichem
  Feedback wird der Vergleichsstand aktualisiert und OK wieder blau. Fehler
  werden im allgemeinen Modal angezeigt; OK bleibt rot und Wiederholen ist
  moeglich. `workspace-save-success` informiert Seiten mit eigenem
  Vergleichsstand.
- Bisher ist keine fachliche Workspace-Seite angeschlossen. Es werden keine
  neuen Rechte oder eine Startadresse vergeben. `admin__`-Rechte gelten nicht
  automatisch fuer `workspace__`; die Rechtevergabe ist gesondert festzulegen.

## Weitere Planung

- Navigation und fachliche Oberflaechen fuer PIM und WaWi sowie die Nutzung
  durch den Shop abstimmen, bevor Seiten oder Datenmodelle umgesetzt werden.
- Workspace-Zugriff und benoetigte Seitenrechte festlegen. Bestehende
  Berechtigungspruefungen und Feldnamen-Security nicht umgehen.
- Vor Anschluss einer Seite AJAX-Initialisierung, Antwortformate und
  Bereinigung pruefen. Die bestehende Bilder-Upload-Warteschlange hat einen
  eigenen Submit-Ablauf und ist noch nicht an die gemeinsame Leiste
  angeschlossen; technische Konflikte vorher abstimmen.
- Bei jeder Erweiterung dieses Dokuments den tatsaechlichen Umsetzungsstand,
  die offenen Entscheidungen und die zugehoerigen Richtlinien aktualisieren.
