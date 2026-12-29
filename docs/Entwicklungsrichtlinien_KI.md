# Entwicklungsrichtlinien (für KI und Entwickler)

Verbindliche Regeln für jede Weiterentwicklung im Projekt. **KI-Assistenten müssen dieses Dokument vor Änderungen lesen und befolgen.**
Ergänzend gilt [.github/Programmierleitfaden_Module.md](../../../../../.github/Programmierleitfaden_Module.md) (Modulstruktur, `$D`/`$R`, Formulareingaben, Tests). Bei Widerspruch gilt das jüngere, ausdrücklich vom Entwickler bestätigte Dokument, und der Widerspruch wird in beiden Dokumenten aufgelöst.

## 0. Pflege dieses Dokuments (Pflicht)

- Jede **neue Erkenntnis, die global gilt** (Architekturentscheidung, wiederkehrender Fehler, vom Entwickler festgelegte Regel, Eigenheit von `CData`/Smarty/`input.tpl`), wird **sofort hier eingetragen**, im passenden Abschnitt und kurz (eine Regel = ein bis drei Zeilen, mit dem Grund).
- **Veraltete oder widerlegte Regeln werden gelöscht oder korrigiert**, nicht durch Zusätze überlagert. Dieses Dokument beschreibt nur den aktuellen Stand.
- Nur Allgemeingültiges gehört hierher. Details einer einzelnen Klasse oder Seite stehen in `docs/Klasse_*.md` bzw. im Kopfkommentar der Datei.
- Wenn der Entwickler eine Entscheidung trifft oder eine Änderung ablehnt oder rückgängig machen lässt, ist das eine Regel: eintragen, und die abgelehnte Lösung nicht erneut vorschlagen.

## 1. Arbeitsweise

- **Nur ändern, was verlangt ist.** Keine zusätzlichen Features, keine Umbauten "nebenbei", keine neuen Dateien, wenn eine bestehende bearbeitet werden kann.
- Bestehende Funktionen und Schutzmechanismen niemals fuer eine neue Loesung beschaedigen, abschwaechen oder umgehen. Bei Konflikten oder technischen Grenzen vor der Umsetzung darauf hinweisen und das Vorgehen abstimmen. Registrierte Security-Feldnamen nicht per JavaScript durch gehashte Praefixe mit lesbaren Restpfaden ersetzen.
- Fruehe Core-Einstellungen vor dem Modulscan benoetigen bei fehlendem Datenbank-Override den Standard aus der Core-Konfiguration; Setting kennt zu diesem Zeitpunkt die Modulpfade noch nicht. Insbesondere darf ein fehlender Override die standardmaessig aktive Feldnamen-Security nicht deaktivieren.
- Bibliotheken wie CData bei Arbeiten an anderen Modulen niemals automatisch erweitern. Bei einem triftigen Grund diesen zuerst erlaeutern, nachfragen und die ausdrueckliche Zustimmung abwarten. Genehmigte Erweiterungen muessen allgemein wiederverwendbar sein; niemals speziell auf ein einzelnes Modul zuschneiden.
- Fehlende Anforderungen sind kein Zusatzauftrag: keine ungefragten `throw new`-Pruefungen, Validierungsschleifen, Feld-Whitelists, Uploadwege oder Layout-Umbauten hineininterpretieren. Bei Pattern-Anpassungen bestehende Maske minimal anpassen; echte Unklarheiten vorab klaeren.
- **Rückgängig heißt rückgängig:** Verlangt der Entwickler, eine Änderung zurückzunehmen, wird sie vollständig entfernt (auch Folgeänderungen in Templates/Configs), ohne Ersatz im selben Zug. Eine andere Lösung wird erst nach seiner Vorgabe umgesetzt.
- CData normalisiert `Type=checkbox` und `Type=bool` gleich: `1`, `'1'`, `true` zu `1`, `0`, `'0'`, `false` und andere Werte außer `null`, `''`, `'__DELETE__'` zu `0`. Diese drei Ausnahmen löschen normalerweise das Feld; bei `ForeignKey=1` werden `''` und `'__DELETE__'` gespeichert. Ab CData 2.17 werden auch `Active=true` und `Active=false` entsprechend gespeichert; `Active=-2` bleibt ein Löschmarker. `{input}` sendet standardmäßig `1`/`0`; keine unnötigen Checkbox-Schleifen einführen.
- **Erst die Ursache, dann die Korrektur.** Fehler vor dem Ändern nachstellen (kleines Skript mit der echten Klasse), nicht raten. Beispiele aus der Praxis stehen in Abschnitt 9.
- **Immer prüfen, bevor "fertig" gemeldet wird:** `php -l`, dazu ein Lauf mit den echten Klassen (`CData`, `Container`, `Setting`, Smarty) und temporärer Datenbank. Was nicht geprüft werden konnte (Browser, JavaScript), wird so benannt.
- Testskripte und temporäre Datenbanken liegen in `sys_get_temp_dir()` bzw. `%TEMP%`, nie im Projekt. Dauerhafte Tests gehören nach `<modul>/tests/`.
- Bei unklarer Umsetzung immer vor der Aenderung nachfragen; Anforderungen nicht eigenmaechtig interpretieren und umsetzen.
- Oeffentliche Endpunkte einschliesslich PHP-Seiten ohne Template laufen durch die zentrale Seitenrechtepruefung. Gastrecht fuer die angeforderte Seite und Modulaktivierung pruefen; die Standardinstallation erlaubt `index__*` ueber `index__`, abweichende Rechte sind moeglich. Unangemeldete HTTP-Aufrufe mit der benoetigten Methode testen und vorhandene Schutzmechanismen wie Webhook-Signaturpruefung erhalten. Einzelheiten: [Template- und PHP-Vererbung](Funktion_getExtends.md).

### Modulversionen und Releases

- Modul-Store-Installationen schreiben im Hauptprojekt explizit `paket:*`, niemals die angezeigte Releaseversion oder einen von Composer automatisch gewaehlten Constraint. Kompatibilitaetsgrenzen stehen in den Modulmanifesten; bestehende Root-Pins nicht ungefragt umschreiben. Die installierte Entwicklungsumgebung ist kein Manifest fuer eine modulfreie Loader-Auslieferung.

- Module duerfen nicht von einem Template-Modul abhaengen. Ausnahme: Ein Child-Template-Modul darf das von ihm erweiterte Template-Modul als Abhaengigkeit deklarieren. Funktionsmodule koennen allgemein angebotene Smarty-Bloecke nutzen, ohne ein bestimmtes Template-Modul vorauszusetzen.
- In `composer.json` kein eigenes Top-Level-Feld `version` eintragen, auch nicht bei Child-Templates. Composer leitet die Paketversion aus Git-Tags bzw. dem VCS-Stand ab; Versionsbedingungen unter `require` bleiben erhalten. Nach dem letzten GitHub-Tag die naechste fortlaufende Version im Changelog fuehren und alle weiteren Aenderungen bis zum naechsten Tag dort sammeln. Changelog-Version und Tag muessen uebereinstimmen (`0.1.5` / `v0.1.5`). Kompatibilitaetsgrenzen bei `0.x` pruefen. Bestehende Tags nicht verschieben.
- Vor jedem Changelog-Eintrag den letzten veroeffentlichten Tag des betreffenden Moduls direkt auf GitHub pruefen, z.B. mit `git ls-remote --tags --refs origin`, und den vorhandenen Abschnitt damit vergleichen. Ein unveroeffentlichter Abschnitt wird weiterverwendet, keine weitere Versionsueberschrift angelegt. Ist der Remote-Stand nicht pruefbar, keine neue Version annehmen; Einschraenkung nennen und Vorgehen abstimmen.
- Bei jeder Modulaenderung automatisch den zugehoerigen Changelog pflegen. Alle Module verwenden das Core-Format: Datei `CHANGELOG`, Versionsabschnitte `#<Version>` ohne Zusatz und `#Legende:` mit `+ Neu`, `- Entfernt`, `~ Überarbeitet`, `! Fehler`. Nur tatsaechliche Aenderungen dokumentieren; beim Release gemeinsam mit der passenden Modulversion vor dem Taggen committen.
- Neue Migrationen als `<YYYYMMDDHHMMSS>_<Modulversion>_<beschreibung>.php` benennen. Die Modulversion entspricht dem Changelog-Abschnitt fuer die naechste Version nach dem letzten GitHub-Tag; der innerhalb des Moduls eindeutige Zeitstempel bleibt fuer die bestehende Sortierung vorne. Aeltere Migrationsdateien nicht nachtraeglich umbenennen. Jede neue Migration stellt neben `up()` auch ein die Aenderungen rueckgaengig machendes `down()` bereit; der Core-Rollbackdienst kann diese derzeit nicht ausfuehren.
- Fuer die geplante Datenbankversionierung beruecksichtigt der KI-Assistent bei Aenderungen der modulbezogenen `default.pattern.php`-Struktur selbststaendig die Erhoehung von `extra.db_compatible_version` in der Modul-`composer.json` und eine zugehoerige Migration fuer SQLite `user_version`. Die Einfuehrung des Verfahrens und die Migration aelterer Backups sind noch nicht implementiert; Einzelheiten und Etappen stehen im [Backupplan](Plan_Datenbank_Backup.md).
- Fehlt `extra.db_compatible_version` in der Modul-`composer.json`, gilt die Soll-Datenbankversion als `0`. Bei spaeteren Arbeiten am jeweiligen Modul ist der Eintrag nachzutragen; unlesbare oder ungueltige Metadaten bleiben Fehler.
- Nutzt eine Aenderung neue Funktionen, Datenstrukturen oder Template-Bloecke einer zulaessigen Abhaengigkeit oder des Cores, dessen benoetigte Mindestversion unter `require` im abhaengigen Modul anheben. Erst die Abhaengigkeit veroeffentlichen, dann das abhaengige Modul; kompatible Obergrenzen beibehalten.
- Vor Releases sicherstellen, dass Constraints keine funktional unzureichenden Versionen erlauben. Vorhandene Lock-Dateien passend aktualisieren und pruefen; `composer install` aktualisiert einen veralteten Lock-Stand nicht automatisch.
- Vor jeder Veroeffentlichung die mitgelieferten deutschen Sprachtexte sinngemaess ins Englische uebersetzen und unter identischen Schluesseln in `system/template/language/en.php` des jeweiligen Moduls ergaenzen. ICU-Platzhalter und deren Bedeutung erhalten; englische Formulierungen und Pluralformen sprachgerecht waehlen.

## 2. Code-Stil (PHP)

- Sprachvariablen folgen [Konzept_Sprachvariablen.md](Konzept_Sprachvariablen.md); jede Regel- oder Implementierungsaenderung muss dieses Dokument im selben Arbeitsschritt aktualisieren. Dienst `LanguageVariable` als Resolver, allgemeines Compiler-Plugin `{i18n key="..." values=[...]}` mit ICU/ext-intl; Backend-Sprache nach Benutzerwahl oder Browser, Ersatzsprache EN. Das Frontend-Template bestimmt die Ausgabesprache vor der Resolver-Konfiguration; ohne Sprachdienst gilt EN. HTML im Muster erlaubt, kein Smarty-Code; dynamische Textwerte automatisch HTML-escapen, Ausgabe in Attributen vollstaendig escapen. Statische Texte direkt ins Kompilat, dynamische ICU-Muster ebenfalls einbetten; keine Sprachabfrage beim Rendern. Keine zusaetzliche Syntaxpruefung beim Speichern oder Rechteverwaltung. Bei Aenderungen Kompilate und Ausgabecache leeren, keine Revisionen.
- Neue Projekte, Module und Seiten hinterlegen Oberflaechentexte direkt in `system/template/language/de.php` des zustaendigen Moduls und verwenden `{i18n}` statt fest eingebauter Texte; waehrend der Entwicklung genuegt Deutsch. Bei jeder erneuten Ueberarbeitung einer bestehenden Seite deren Texte mitpruefen und verbliebene fest eingebaute Texte in die Modul-Sprachdatei portieren. Keine pauschale Migration unberuehrter Seiten; vor Veroeffentlichung gilt die englische Uebersetzungspflicht.

- Builder-Architektur und offene Entscheidungen stehen in [Konzept_Page_Builder.md](Konzept_Page_Builder.md). Bei jeder Builder-Aenderung oder -Erweiterung dieses Konzept im selben Arbeitsschritt korrigieren oder erweitern. Eine Core-Klasse `Builder` nur bei Bedarf; keine einmalig verwendeten oder trivialen internen Hilfsmethoden auslagern.

- Kurz und lesbar, wie von einem Menschen geschrieben: kein Over-Engineering, keine Hilfsfunktionen für Einmaliges, keine Fehlerbehandlung für Fälle, die nicht vorkommen. Geprüft wird nur an den Grenzen (Formular, Dateien, Netz).
- Bei tatsächlicher Wiederholung oder zwingendem Bedarf kleine Closures verwenden; keine einmalig genutzten Hilfsfunktionen nur zur Abstraktion einführen. `??` und `??=` können verschachtelte `isset` vereinfachen.
- Kommentare erklären das **Warum**, deutsch, einzeilig. Kein Kommentar zu Selbstverständlichem.
- Seiten laufen im gemeinsamen Scope von `start.php`: vorhandene Arrays und `$F` direkt nutzen statt kurzlebige Alias- und Filtervariablen einzufuehren; Filter schrittweise ueber Array-Pfade aufbauen und die Modulfilter danach aus `$F` entfernen, bevor `start.php` die Core-Datenbank abfragt.
- Einfache Pattern-Formulare speichern nach Aktionspruefung direkt mit `set_object($D)`; keine vorsorgliche rekursive Vorverarbeitung oder zweite Aenderungsfilterung neben `input.tpl`. Bestehende Berechtigungen und ausdrueckliche Schutzregeln erhalten, zusaetzliche Fachregeln zuerst klaeren. Keine zusaetzliche HTTP-Methodenpruefung nur aus Gewohnheit; GET kann auch durch Vorabrufe ausgeloest werden.
- Die Modulliste wird in `init.php` aus dem Verzeichnisscan aufgebaut: Core, Templates, Module, übrige Typen; innerhalb eines Typs bleibt die Scanreihenfolge erhalten. POST-Daten werden je Modul übernommen, dürfen aber niemals die Lade- oder Einstellungsreihenfolge bestimmen.
- Composer-Klasse und PHAR ausschliesslich im Loader-Setup ausserhalb von vendor bereitstellen; Core delegiert ueber PackageManager und liest Paketmetadaten unabhaengig davon. Fehlendes Setup deaktiviert nur Composer-Aktionen mit sichtbarem Hinweis, nicht die Anwendung. Keine Core- oder Laufzeitkopien pflegen; Setup nicht waehrend laufender Paketaktionen austauschen.
- Paketaktionen nur mit ausgewertetem Exitcode und projektweiter Sperre; keine eigene zeitgesteuerte Prozessbeendigung waehrend eines Dateiaustauschs. Composer ist nicht atomar, daher vor Updates sichern; Wiederherstellung siehe Core-README.
- `admin__module.list` speichert den Aktivstatus je installiertem Core-/Template-/Module-Paket in der Core-Datenbank unter `MODULE.D[<paket>].Active` (0/1; ohne Eintrag aktiv). Deaktivierte Module werden ab der naechsten Anfrage weder initialisiert noch fuer Routing, CLI, Einstellungen oder Template-/Theme-Erweiterungen geladen; Template-Ableitungen eines deaktivierten Elternmoduls entfallen ebenfalls. Core bleibt immer aktiv. Tabs trennen aktive/inaktive Module und Libraries; lokale Typen sind massgeblich. Sammelaktionen Update/Reinstall/Uninstall laufen ueber Composer mit validierten Paketnamen. Libraries sind nicht direkt bearbeitbar, Core ist weder deaktivierbar noch deinstallierbar. Die Aktionsauswahl startet mit `---` ohne Schreibaktion.
- **Konfigurationsdateien (`return [...]`) immer in isolierter Closure laden**: `(static fn (string $f): array => (array)include $f)($file)`. Sonst bleiben `$section`/`$setting` einer Datei im Scope und tauchen in der nächsten Datei auf (Fehler: Einstellung eines Moduls erschien bei einem anderen).
- Dateien enthalten **UTF-8**, Einrückung mit Tabs wie im Bestand.

## 3. Container (`$C`)

- Modul-Eltern werden ausschliesslich ueber `composer.json` mit `extra.module-parent` deklariert; das Elternpaket muss auch unter `require` stehen. Dies gilt fuer Templates und Funktionsmodule. Paketnamen (`__` eingeschlossen) definieren keine Vererbung mehr. Elternreihenfolge und Aktivstatus folgen dieser Beziehung; Dienste und globale Patterns bleiben unveraendert.

- Die Theme-Auswahl speichert Template-Herkunft und Theme gemeinsam (`<template-id>:<theme>`). Nur die gewaehlte Ableitung und deren Eltern erweitern TPL/PHP und Assets; aktivierte Geschwister nicht. Theme-only-Children sind erlaubt. Fehlende gespeicherte Auswahlen fallen erst bei der Aufloesung auf ein verfuegbares Eltern-Haupttheme zurueck, ohne UI-Meldung oder Schreibzugriff, mit PHP-Loghinweis. Andere Theme-Fehler nicht pauschal abfangen.

- Dienste sind **modulgebunden** oder **global**:
  - Global: `$C->set('Smarty', ...)`, Zugriff `$C['Smarty']`.
  - Modulgebunden: `$C->set('Link', ..., '<vendor/modul>')`, Zugriff **nur** `$C['<vendor/modul>']['Link']`. Jedes Modul hat seine eigene Instanz mit eigener Datenbank, genau wie `CData` und `File`.
- Modulgebundene Dienste **nie** zusätzlich global verfügbar machen und keinen "globalen Fallback" bauen. Das hebt die Modularität auf.
- Fachlich relevante Fehler und andere zu protokollierende Anwendungsereignisse bei neuen und geaenderten Fehlerpfaden selbststaendig ueber `$C['<vendor/modul>']['Logger']` protokollieren; sichtbare Fehlermeldungen bleiben erhalten. Der Core verwendet Monolog und speichert sie mit Modul-ID in seiner Datenbank. PHP-Fehler werden nicht automatisch weitergeleitet; keine Geheimnisse oder unnoetigen personenbezogenen Daten in Lognachrichten oder Platzhalter aufnehmen.
- Alle Module eines Dienstes: `$C->getAll('CData')` (liefert `[ModulId => Dienst]`, Libraries fehlen). Damit prüfen Funktionen modulübergreifend (z.B. SEO-Links in allen Datenbanken), geschrieben wird in die Datenbank des **aktiven** Moduls.
- `$C` ist ein `Container`-Objekt, kein Array: kein `array_filter($C, ...)`, `foreach` nur über `getIterator()`/`getAll()`.
- Einstellungen lesen/schreiben über `$C['Setting']->get('<vendor/modul>', '<id>')` bzw. `->set(...)`.
- Dienste mit Referenz auf den spaeter gefuellten Datenbaum registrieren ihre Closure mit `use ($C, &$D)`, nicht mit einer Arrow-Function, die `$D` kopiert. Referenzierte Datenbaum-Eigenschaften erlauben `null`, weil `CData::get_object()` den Baum voruebergehend zuruecksetzt.

## 4. Daten und Datenbank (`CData`)

- Fuer alle Module: eigene Pattern-Definitionen als `return [...]` in `system/default/default.pattern.php` hinterlegen, nicht in `init.php` aufbauen. Dort in isolierter Closure laden und nur beim moduleigenen `CData` registrieren, ohne gemeinsame `$Pattern`-Variablen zu ueberschreiben. Das zentrale globale Pattern bleibt getrennt; beim Auslagern bestehende Pfade, Felder, Typen und Optionen unveraendert erhalten.
- Die Modulaktion `Cache leeren` entfernt ausschliesslich `data_c/<vendor>~<paket>` fuer validierte, ausgewaehlte Module ueber den Filesystem-Dienst. Daten unter `data/`, andere Module und `data_c/public` bleiben erhalten. Gesperrte Dateien oder fehlende Rechte werden als Fehler angezeigt; benoetigte Cache-Dateien entstehen bei folgenden Zugriffen neu.
- Jedes Modul hat eine eigene Datenbank. In `init.php` wird das **globale Pattern** (`system/default/default.global.pattern.php`) bei **jedem** Modul registriert, auch beim Core (fehlt z.B. `LINK`, entsteht bei gelöschtem Cache ein SQL-Syntaxfehler).
- Globales Pattern (aktuell): `LINK`, `FILE`, `MIGRATION`, `SETTING` (`Value`), `LANGUAGE.D[<ISO2>].I18N.D[<id>].Value`.
- Speichern immer mit `set_object($Baum)`: eine **Variable** übergeben (Referenzparameter, kein Ausdruck). Löschen mit dem Wert `'__DELETE__'` an der Stelle des Datensatzes (`...['I18N']['D'][$id] = '__DELETE__'`), `set_object` entfernt Datensatz samt Unterdaten.
- Formularpfade bleiben bei `<TYP>['D'][<Id>]`; fuer Seitenanpassungen keine neuen Transportzweige oder CData-Erweiterungen einfuehren. Bei dynamischen Formularzeilen gemeinsame IDs fuer deren Felder per JavaScript vergeben und bestehende IDs beibehalten.
- **Verschachtelte Typen laden**: Kind-Typen müssen im Filter genannt werden, sonst fehlen sie im Ergebnis: `$F['LANGUAGE']['I18N'] = [];` (nicht nur `$F['LANGUAGE'] = []`).
- Nach dem Speichern die gepostete Struktur aus `$D` entfernen (`unset($D['MODULE']['D'][$kMOD]['LANGUAGE'])`) und neu aus der Datenbank laden. Sonst bleiben `__DELETE__`-Strings und Eingaben im Baum und erscheinen in der Anzeige (Fehler: gelöschte ID wurde mit leerem Wert weiter angezeigt).
- **Einstellungen und Sprachvariablen:** Nur Abweichungen von mitgelieferten Standardwerten speichern; ist ein gesendeter Wert gleich dem Standard, den Datenbankeintrag per `'__DELETE__'` entfernen. Anzeige: Datenbankwert, sonst Dateistandard. Diese Regel gilt nicht pauschal für fachliche Daten.
- Mehrere Werte in **einer Spalte** (z.B. mehrere Sprachen): als Text mit **`|`** getrennt (`DE|EN|FR`). Das ist das Trennzeichen des `multiselect` in `input.tpl`. Beim Lesen mit `explode('|', ...)`, trimmen, Leere entfernen, Großschreibung vereinheitlichen.

## 5. Formulare und `input.tpl` (Pflicht)

- **Formularelemente bevorzugt mit `{input p=[...]}`** aus `system/template/include/input.tpl` rendern. Fehlt ein Element oder erfordert es eine Erweiterung, vor Aenderungen an `input.tpl` oder einer eigenen Ersatzloesung den Benutzer nach dem gewuenschten Vorgehen fragen.
- Feldname = Pfad im Datenbaum: `D[MODULE][D][<modulid>][LANGUAGE][D][<ISO2>][I18N][D][<id>][Value]`, `D[MODULE][D][<modulid>][SETTING][D][<id>][Value]`.
- `input.tpl` ruft für jeden Namen `$D.C.Security->registerSecurityD(...)` auf (Namen werden bei aktivem `security_enable_hash_input_names` gehasht). **Selbst geschriebene Namen im Format `D[...]` immer ebenfalls durch `registerSecurityD` führen**, auch bei zusätzlichen Hidden-Feldern. Bei Pfaden mit Id: Präfix registrieren und `[{$id|escape}]` anhängen (wie `img-delflag` in `input.tpl`).
- Core-Login und -Logout verwenden `R[ACTION]` als Request-Aktion. Die Anmeldung bleibt ein POST; die Feldnamen-Hashung fuer `D[...]` bleibt unveraendert.
- Typen und ihre Besonderheiten (Auszug, Details im Kommentar von `input.tpl`):
  - `number`: `min`, `max` und `step` werden als HTML-Zahlengrenzen ausgegeben; Null ist als Grenze zulaessig. `always_submit` sendet den Wert auch unveraendert.
  - `text`, `checkbox`, `select`, `radio`, `textarea`: Optionen als `option`.
  - `select`: `allow_empty=false` unterdrueckt die automatisch erzeugte `---`-Option (Standard: sichtbar). In Einstellungskonfigurationen wird dies als `AllowEmpty => false` angegeben; explizite Optionen wie `|Standard` bleiben erhalten.
  - `select`: `form` ordnet das Feld einem Formular ausserhalb seines DOM-Elternbaums zu (z.B. Aktionsleiste); `disabled_options` sperrt einzelne Optionswerte. Serverseitige Aktionspruefung bleibt erforderlich.
  - `multiselect`: Parameter `option` als **Liste** `'DE|Deutsch'` (nicht assoziativ, `input.tpl` liest per Index), Wert `DE|EN` mit `|`.
  - `image`: `value` ist ein **Array** `Id => ['FileId' => ...]`, kein String (ein String führt zu `Cannot access offset of type string on string`). Einzelbild: `max=1`, `mainname` (Feld der Datei-Id), `main`, `upload` (Name in `$_FILES`).
  - `image` mit `preview=1` zeigt lokale Miniaturen (`.img-pending`). `deletable` entfernt sie aus der nativen Dateiauswahl, `sortable` erlaubt gemeinsames Sortieren mit gespeicherten Kacheln. Die sichtbare Reihenfolge der neuen Kacheln entspricht der Dateiliste; gemischte Referenzen speichert die jeweilige Formularseite.
  - `image` mit `queue=1` und `upload_token`: beim Speichern erst das Formular ohne Warteschlangen-Dateien, danach jede Datei separat senden. Die Seite muss `R[UploadQueue]=1` mit Token pruefen und JSON `saved=true, received=0` (Formular) bzw. `received=1` (`R[UploadOnly]=1`) bestaetigen; Fehler mit HTTP-Fehlerstatus und `error` melden. Ohne queue bleibt der normale Formularupload bestehen.
  - `fileinput` mit `queue=1` und `upload_token` nutzt dieselbe Warteschlange und dasselbe Antwortprotokoll; mit `data-upload-context` markierte Formularfelder werden auch bei Einzelrequests gesendet. Ohne `queue` bleibt der normale Datei-Upload unveraendert.
  - `data-upload-queue` nur an Queue-Bildfeldern setzen, niemals am Formular: sonst erfassen die Selektoren auch normale Datei-Uploads wie Startbilder. Bildfelder akzeptieren Dateien auch per Drop; das ausgeloeste bubbling-change nutzt dieselbe Mengenpruefung und Dateidatumerfassung wie die Auswahl per Klick. Upload weiterhin beim Speichern.
  - Bei mehreren Bildfeldern pro Queue-Formular Fortschritt und Fehler pro Feld halten: normale Dateien nach bestaetigtem Formularrequest, Queue-Dateien je bestaetigter Einzelanfrage zaehlen. Keine Fortschrittsanzeige an Feldern ohne ausgewaehlte Dateien; Retry behaelt bereits bestaetigte Zaehler.
- Optionen und Parameter eines Typs kommen aus der Config/dem Pattern und werden von der Seite **an `input` durchgereicht** (z.B. `'option' => $item.Meta.Options`).
- `{input}` unterstuetzt `type=password`; gespeicherte Werte duerfen nicht als `value` an den Renderer gegeben oder im HTML ausgegeben werden. Leere Eingaben sind beim Speichern als "unveraendert" zu behandeln, falls das Feld ein vorhandenes Secret ersetzt.
- Formulargebundene dynamische Properties: `type=file` mit `upload` nutzt einen nativen Mehrfach-Uploadnamen fuer `$_FILES` und einen registrierten Pattern-Wert (Datei-IDs mit `|`); die Seite speichert ueber ihren File-Dienst. `type=wysiwyg` nutzt die gemeinsame Werkzeugleiste, registrierte Namen und ein Sandbox-Iframe. Nach dynamischem Einfuegen `input_initialize(container)` aufrufen; kein separater editor-Modus.
- Beim WYSIWYG-Quelltextwechsel den Text nicht aus der HTML-Vorschau
  zurueckschreiben; der Browser normalisiert dort HTML und Smarty-Ausdruecke.
  Eingebettete Quelltexte fuer das aeussere `textarea` HTML-escapen.
- Erkannter Smarty-Code, Skript- und Style-Bloecke sowie Inline-JavaScript
  werden im WYSIWYG nur im Quelltext bearbeitet; die Vorschau ist
  schreibgeschuetzt. Die Erkennung ist vorsichtig und kann mehrdeutige
  geschweifte Klammern ebenfalls schuetzen. HTML-Inline-Styles bleiben erlaubt.
- Beim regulären Submit deaktiviert `input.tpl` unveränderte `ischanged`-Felder. Fehlende Felder bedeuten "unverändert"; eigene AJAX-Speicherwege sind gesondert zu prüfen. Eine geänderte `{input}`-Checkbox sendet standardmäßig `1` oder `0` über ein verborgenes Feld; eigene Optionen können davon abweichen.
- AJAX-geladene Workspace-Seiten muessen sich auch nach `DOMContentLoaded` initialisieren. `input_initializeForms(container)` bindet den bestehenden Aenderungsfilter einmalig je Formular; keine zweite Filterlogik ergaenzen. Navigation und Abbrechen ersetzen nur den Inhaltsbereich.
- AJAX-Navigation im Workspace laesst die Browseradresse unveraendert. Speichern, Abbrechen und seitenbezogene AJAX-Anfragen verwenden die intern geladene Inhaltsadresse bzw. die Formularaktion, nicht `location.href`.
- **Neue Workspace-Seiten:** gemeinsamen AJAX-/Footer-Standard verwenden. Navigation mit `data-workspace-ajax`, Laden ohne erneuten Rahmen oder URL-Aenderung; `form id="save"` ueber die gemeinsame OK-/Abbrechen-Leiste steuern. Aktionen als Hidden-Felder, Zusatzaktionen rechts in `workspace-action-extra`; keine doppelte seitenbezogene Leiste. Abbrechen laedt nur den Inhalt per AJAX neu. Dialogaktionen bleiben im Dialog.
- **Admin:** Admin-Seiten nicht auf den AJAX-Standard des Workspace umstellen und dazu nicht nachfragen. Browservalidierung, Berechtigungen, Feldnamen-Security sowie Upload-Sperren und Retry nicht beeintraechtigen; technische Grenzen vorab abstimmen.
- Bestaetigte Ergaenzungen des Workspace-Standards im selben Arbeitsschritt automatisch in diesen Richtlinien, im Programmierleitfaden und in [Plan_Workspace.md](Plan_Workspace.md) nachfuehren; ueberholte Aussagen ersetzen.
- **Keine unnoetigen horizontalen Scrollbalken:** Backend-Seiten aller Module muessen auf Desktop-Breiten in Dokument und Inhaltsbereich `scrollWidth <= clientWidth` einhalten, auch mit vertikaler Scrollleiste. Raster-Aussenabstaende ausgleichen, Felder anpassen und Texte umbrechen statt Inhalte mit `overflow-x: hidden` abzuschneiden. Nur fachlich zwingend breite Inhalte duerfen in einem eigenen responsiven Scrollcontainer horizontal scrollen. Bei mehreren Desktop-Breiten pruefen; Details im Programmierleitfaden.

## 6. Löschen in Listen

- Tabellen-IDs standardmaessig als Kopiersymbol statt als sichtbaren Text darstellen, sofern nichts anderes festgelegt ist: Hover zeigt die ID, Klick kopiert sie in die Zwischenablage. Symbolaktionen benoetigen eine zugaengliche Beschriftung.
- Standard: Löschung bestätigen, Zeile ausblenden und erst beim Speichern ausführen. CData erhält den Datensatzwert `'__DELETE__'`; alternativ kann die Seite ein `__DELETE__=1`-Flag vor dem Speichern umwandeln. Verdeckte Änderungen am gelöschten Datensatz dürfen die Löschung nicht verhindern. Sofortige Löschaktionen nur bei entsprechender Anforderung.
- Bearbeiten und Loeschen in Listen und Tabellen als reine Font-Awesome-Symbolaktionen darstellen: `fa-solid fa-pen` bzw. `fa-solid fa-trash`, ohne sichtbaren Aktionstext. Lokalisierte `aria-label` und `title` bezeichnen die Aktion; das Symbol erhaelt `aria-hidden="true"`.
- Müssen weitere Sprachen/Varianten mitgelöscht werden, ergänzt die Seite die `__DELETE__`-Einträge vor `set_object` (Sprachvariablen: Löschen entfernt die Id in **allen** Sprachen der Modul-Datenbank).

## 7. Einstellungen, Sprachen, Konfigurationsdateien

- Bei mehrsprachigen Inhaltsmodulen die moduluebergreifenden Regeln fuer
  Sprachwechsel, SEO-URLs und englische Standardinhalte aus
  [Plan_Mehrsprachigkeit.md](Plan_Mehrsprachigkeit.md) beachten. Die Regeln
  beschreiben den Zielzustand; ihre Umsetzung erfolgt je Modul.
- Ohne aktive URL der gewaehlten Sprache keine URL einer anderen Sprache und
  keine Ersatz-Parameter-URL verwenden: Aufruf mit 404 beantworten, erkannte
  Menueziele ausblenden. Inhaltsrueckfall aendert Sprache und URL nicht.
- Fuer automatisch sprachrichtige Menueziele koennen Inhaltsmodule den
  gemeinsamen `LanguageLinkProvider` als Modul-Dienst `LanguageLink`
  registrieren; Inhalte und Veroeffentlichungspruefungen bleiben beim Modul.
- Jedes Modul darf `system/default/default.config.php` liefern: `return ['SECTION' => $section, 'SETTING' => $setting]`.
  - `$setting[<id>] = ['InputType' => ..., 'Value' => <Standard>, 'Label' => ..., 'Description' => ..., 'Options' => ...]`.
  - `$section[<Tab>]['D'][<Gruppe>]['D'][...][<id>] = 1`: Sections sind **beliebig tief** verschachtelt, ein Array mit `D` ist eine Untergruppe, ein Skalar (`1`) ist eine Einstellung. Die erste Ebene wird als **Tab** dargestellt, tiefere als Gruppen (rekursive Smarty-`{function}`).
  - Sections werden über **alle Module** zusammengeführt (mehrere Module dürfen in dieselbe Section schreiben). Eine Einstellung erscheint nur dort, wo ihr eigenes Modul sie einer Section zuordnet. Ohne Zuordnung: Tab `default`.
- Gespeichert wird in der Datenbank des Moduls, dem die Einstellung gehört (`SETTING.D[<id>].Value`). Lesen: `Setting->get()` (Datenbank, sonst Standard aus der Config).
- Sprachvariablenverwaltung: aktive Sprachen aus `fremeo/core` → `enable_languages` (z.B. `DE|EN`), Rückfall `DE`.
- Sprachvariablen: Standardtexte in `<modul>/system/template/language/<iso2>.php` (`'<gruppe>' => ['<schluessel>' => 'Text']`). Die **Id ist nur der Schlüssel** (`login_btn_login`), die Gruppe gehört nicht zur Id und ein Schlüssel muss innerhalb einer Sprachdatei eindeutig sein.
- Seiten der Verwaltung: `system/admin__<name>.php` + `system/template/admin__<name>.tpl`, Menüeintrag in `index__admin.tpl` (Block `sidebar_system`). Listen mit Modulen als **Tabs** (nur Module mit eigener Datenbank, `type: library` wird nicht angezeigt), wie bei Link und Dateien.

## 8. Smarty-Templates

- Template-/Theme-Verhalten und Regeln sind in [Konzept_Template_Theme.md](Konzept_Template_Theme.md) beschrieben. Bei Umsetzung oder Aenderungen dieses Systemteils das Konzept im selben Arbeitsschritt aktualisieren; geplanten und implementierten Stand klar trennen.
- Theme-Anbieter sind nur `type: template` und Core als Basis-Ausnahme. Anbieter-Ableitungen verwenden `extra.module-parent` aus `composer.json`; normale Funktionsmodule liefern keine Themes.
- Die Smarty-Security erlaubt nur freigegebene PHP-Funktionen (Liste in `start.php`); nicht freigegebene Funktionen wie `min()` in PHP vorbereiten oder mit `{if}` ersetzen. `max()` ist aktuell freigegeben.
- `{function}` für wiederkehrende/rekursive Darstellung. Parameter explizit übergeben (Funktionen erben keine Variablen), Standardwerte im Kopf.
- `i18n` ist fuer das Compiler-Plugin reserviert. Keine gleichnamige `{function}` definieren: Smarty gibt Templatefunktionen Vorrang vor registrierten Plugins.
- Funktionen aus `input.tpl` sind im Template verfügbar, weil die Seitentemplates in der Kette stehen. Zum Testen mit Smarty den Text von `input.tpl` und `{input ...}` in **ein** Template schreiben (`{include}` registriert die Funktionen erst zur Laufzeit).
- Immer escapen (`|escape`), fehlende Werte mit `|default:''`. JavaScript in `{literal}`.
- Tabs/Layout: Bootstrap 5 (`data-bs-toggle`, `data-bs-target`), Icons Font Awesome.

## 9. Bekannte Stolpersteine (Kurzliste)

| Symptom | Ursache | Lösung |
|---|---|---|
| SQLite-Syntaxfehler nach Cache löschen | Pattern `LINK` im Core nicht registriert | globales Pattern bei jedem Modul registrieren (`init.php`) |
| Einstellung eines Moduls taucht bei anderem auf | `include` teilt Variablen-Scope | Config in isolierter Closure laden |
| `Argument #2 ($node) must be of type array, null given` | `array &$node` bei nicht vorhandenem Index | Referenzparameter ohne Typ, `$node ??= []` |
| `PHP function 'min' not allowed by security setting` | Smarty-Security | `{if}` oder Vorbereitung in PHP |
| `Cannot access offset of type string on string` bei `image` | `value` war String | Array `Id => ['FileId' => ...]` |
| Verschachtelte Daten fehlen nach `get_object` | Kind-Typ nicht im Filter | `$F['LANGUAGE']['I18N'] = []` |
| Gelöschte Id erscheint weiter in der Liste | gepostetes `__DELETE__` blieb in `$D` | nach `set_object` `unset(...)`, neu laden |
| `multiselect` zeigt keine Optionen | assoziatives Array statt Liste, `option` nicht durchgereicht | Liste `'KEY|Label'` und `'option' => ...` an `input` |
| Standardwert einer Einstellung `null` | `Setting` las alten Pfad | Config liegt unter `system/default/default.config.php` |

## 10. Checkliste vor jeder Abgabe

1. Habe ich nur geändert, was verlangt war, und keine abgelehnten Ansätze wieder eingebaut?
2. Eingabefelder über `input.tpl`, Namen = Datenbaum-Pfad, Namen mit `registerSecurityD`?
3. Speichern über `set_object` mit Variable, Löschmarker korrekt verarbeitet, geschützte Felder begrenzt und gepostete Daten vor dem Neuladen verworfen? Bei Einstellungen und Sprachvariablen nur Abweichungen vom Standard gespeichert?
4. Dienste modulgebunden (`$C[<modul>][...]`), kein globaler Fallback?
5. `php -l` und Lauf mit echten Klassen und temporärer Datenbank erfolgt, Ergebnis ehrlich berichtet (auch was nicht getestet wurde)?
6. Dieses Dokument bei neuen globalen Erkenntnissen ergänzt und Veraltetes entfernt?
