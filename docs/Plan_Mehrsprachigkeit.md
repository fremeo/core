# Plan: Mehrsprachigkeit fuer Fremeo

## Ziel und Abgrenzung

Eine gemeinsame Grundlage fuer Backend- und Frontend-Sprachen bereitstellen,
die mitgelieferte Oberflaechentexte sowie individuelle Inhalts- und
Konfigurationstexte beruecksichtigt. Sprachkatalog sowie Backend- und
Frontend-Sprachauswahl sind umgesetzt; weitere Schritte bleiben Planung.
Inhaltsmasken und Ausgabeseiten einzelner Funktionsmodule werden nach
gesonderter Abstimmung umgestellt; `fremeo/page` ist dafuer beauftragt.

Das verbindliche Konzept und der aktuelle Implementierungsstand der
Sprachvariablen stehen in [Konzept_Sprachvariablen.md](Konzept_Sprachvariablen.md).

## Festgelegte Ziele

- Backend- und Frontend-Sprachen werden getrennt aktiviert. Die
  Frontend-Auswahl erfolgt je Template-Modul; es gibt keine zusaetzliche
  Sprachaktivierung je Funktionsmodul.
- Englisch (`EN`) ist die systemweite Standardsprache und Ersatzsprache fuer
  alle Module; im Backend muss es aktiviert bleiben.
- Die Backend-Oberflaechensprache soll dauerhaft je Benutzer waehlbar sein.
  Sie ist unabhaengig von der Sprache bearbeiteter Frontend-Inhalte.
- Das Frontend soll einen Sprachumschalter und eine Browser-Vorauswahl bieten.
- Fehlende Inhaltsuebersetzungen sollen auf die geltende Standardsprache
  zurueckfallen. Sprachbezogene SEO-URLs werden weiterverwendet; verpflichtende
  Sprachpraefixe sind nicht vorgesehen.
- Zunaechst bleiben zweibuchstabige Codes wie `DE` und `EN` erhalten.
  Regionale Varianten wie `de-CH` werden gesondert geplant.
- Flaggen sind nicht Bestandteil des Sprachkatalogs oder dieser Planung.

## Bestehender Stand

- Der globale Dienst [LanguageCatalog](../system/core/LanguageCatalog.php)
  stellt 14 zweibuchstabige Codes unabhaengig von aktivierten Sprachen und
  vorhandenen Uebersetzungen bereit. `getCodes()` liefert die Codes;
  `getOptions($displayLanguage)` liefert Multiselect-Optionen mit
  ICU-Sprachnamen und gegebenenfalls Eigenbezeichnung. Bei fehlendem Namen
  dient der Code als Ersatz. Die Core-Einstellungsansicht zeigt die Namen in
  der gewaehlten Backend-Sprache.
- [default.config.php](../system/default/default.config.php) bietet
  `backend_languages` fuer das Backend und behaelt `enable_languages` fuer
  bestehende Modulpfade. Beide verwenden den Katalog und `DE|EN` als
  Dateistandard. Frontend und Focusbox bieten getrennte Einstellungen
  `frontend_languages` mit Dateistandard `EN`.
- Das [globale Pattern](../system/default/default.global.pattern.php) enthaelt
  `SETTING` und `LANGUAGE/I18N` fuer die Datenbanken der jeweiligen Module.
  [LanguageVariable](../system/core/LanguageVariable.php) verwendet
  Sprachdateien und individuelle Datenbank-Overrides inklusive
  Template-Vererbung.
- [start.php](../start.php) verwendet im Backend `USER.LanguageId` oder die
  Browsersprache und als Ersatz `EN`. Im Frontend wird vor der
  Resolver-Konfiguration der Sprachdienst des aktiven Templates aufgerufen;
  ohne Dienst gilt `EN`.
  Compiler-Caches trennen Ausgabe-, Ersatzsprache und Template-Kontext.
- `fremeo/frontend` und Focusbox stellen ihre eigene Sprachenliste und den
  Sprachumschalter bereit. Die Browserauswahl und weitere Wechsel gelten fuer
  die Sitzung; beim Anmelden hat eine gespeicherte Profil-Sprache Vorrang.
- `fremeo/page` verwendet seine `LANGUAGE`-Unterdaten fuer die Bearbeitung und
  Ausgabe mehrsprachiger Seiten. Der Sprachwechsel fuehrt zur passenden
  SEO-URL; fehlt diese, antwortet `page` mit 404. Bei vorhandener URL fallen
  fehlende Inhalte auf Englisch zurueck. Fehlt auch der englische Inhalt,
  antwortet `page` mit 404.
  Der Builder und weitere Module benoetigen jeweils eigene Umsetzungen.
- Viele Oberflaechentexte nutzen bereits `{i18n}`; bestehende Seiten sind
  jedoch noch nicht vollstaendig umgestellt. Fuer unberuehrte Seiten ist keine
  pauschale Migration vorgesehen.

## Fachliche Trennung

Es gibt nicht das eine verbindliche CMS-Datenbankschema. Ein etablierter
Ansatz trennt Sprachkonfiguration, Anwendungsuebersetzungen, redaktionelle
Inhalte und gegebenenfalls uebersetzbare Konfiguration. Drupal unterscheidet
beispielsweise Interface-, Content- und Configuration-Translation. Symfony
verwendet fuer Anwendungstexte Kataloge und einen je Anfrage gesetzten
Locale-Kontext.

### 1. Sprachkatalog und Aktivierung

Der Core-Katalog ist der Vorrat der grundsaetzlich auswaehlbaren Sprachen.
Er enthaelt keine Uebersetzungen und ist unabhaengig von Sprachdateien:
Franzoesisch kann ausgewaehlt werden, auch wenn noch keine franzoesischen
Texte vorliegen. Neue Katalogcodes werden derzeit durch eine Softwareaenderung
ergaenzt, nicht durch eine Backend-Verwaltung.

Die Backend-Auswahl wird ueber `SETTING` gespeichert. Die Frontend-Sprachen
werden je unterstuetztem Template getrennt gespeichert und angeboten:

```text
Katalog:          EN, DE, FR, ...
Backend im Core:  EN, DE
Frontend-Template: EN, DE, FR
```

Die Sprachvariablenverwaltung bietet derzeit die Vereinigung der aktivierten
Backend-Sprachen und der bestehenden `enable_languages`-Einstellung an.
Spaeter sollen auch die Sprachen relevanter Frontend-Templates einbezogen werden.
Damit kann `FR` fuer Modultexte gepflegt werden, ohne `FR` als
Backend-Oberflaechensprache zu aktivieren. Vorhandene Schluessel ohne
Uebersetzung sollen als fehlend erkennbar sein und nachgetragen werden koennen.
Wie relevante Templates und deren Vererbung bestimmt werden, ist noch offen.

Eine spaetere allgemeine Core-Schnittstelle soll verfuegbare und aktivierte
Sprachen sowie geltende Standard- und Ausgabesprache fuer den jeweiligen
Kontext bereitstellen. Funktionsmodule duerfen dabei nicht von einem
bestimmten Template-Modul abhaengen. Fuer die spaetere Bearbeitung von
Frontend-Inhalten sind die dort aktiven Sprachen massgeblich, nicht die
Oberflaechensprache des Redakteurs.

### 2. Oberflaechentexte

- Das bestehende System `system/template/language/<sprache>.php`, `{i18n}`
  und `LanguageVariable` beibehalten. Texte gehoeren zum jeweiligen Modul
  beziehungsweise zur bestehenden Template-Vererbung; individuelle Overrides
  bleiben in dessen `LANGUAGE/I18N`-Daten.
- Backend: die aktivierte Sprache aus dem Benutzerprofil bestimmen. Ist keine
  gespeichert, die Browserpraeferenzen pruefen. Bei deaktivierter Benutzerwahl
  oder ohne passende Browserpraeferenz gilt `EN`; dies gilt auch vor Anmeldung.
- Frontend: den Dienst des aktiven Templates vor
  `LanguageVariable::configure()` aufrufen; ohne Dienst gilt `EN`.
  Browser- und Besucherauswahl bleiben in der Sitzung. Bei Anmeldung
  uebernimmt die Sitzung die Profil-Sprache, wenn vorhanden; ein spaeterer
  Wechsel aendert das Profil nicht. Nicht verfuegbare Sprachen fallen auf `EN`.
- Smarty-Kompilat- und gegebenenfalls HTML-Caches nach Sprache und Kontext
  korrekt trennen und bei relevanten Aenderungen invalidieren. Bestehende
  Prioritaeten, bewusst leere Overrides und ICU-Platzhalter erhalten.
- Die technische Grundlage uebersetzt keine fest eingebauten Texte. Deren
  Umstellung erfolgt nach bestehender Projektregel bei spaeterer Ueberarbeitung
  beziehungsweise nach gesonderter Abstimmung.

### 3. Individuelle Inhalte und Konfiguration

- Redaktionelle Inhalte bleiben Eigentum des jeweiligen Moduls und seines
  Datensatzes, nicht `I18N`-Sprachvariablen des Core. Ein Datensatz kann
  sprachneutrale Daten und darunter pro Sprache uebersetzbare Daten enthalten,
  passend zum bestehenden Muster `ENTITY.D.<id>.LANGUAGE.D.<code>`.
- Bei spaeterer Modulumsetzung legt das zustaendige Modul fest, welche Felder
  sprachabhaengig sind und wie Aktivierung, Entwurf, Veroeffentlichung und
  Links funktionieren. Eine aktivierte Sprache bedeutet nicht automatisch,
  dass eine Inhaltsuebersetzung vorhanden ist.
- Auch individuelle Einstellungs- oder Navigationstexte koennen
  sprachabhaengig sein; Eigentum und Struktur werden bei der jeweiligen
  Funktion geklaert, nicht pauschal in `I18N` ueberfuehrt.
- Beim Rueckfall auf die Standardsprache sind fehlende, bewusst leere,
  deaktivierte und unveroeffentlichte Inhalte zu unterscheiden. Tatsaechliche
  Ausgabesprache und Quellenzustand muessen erkennbar bleiben. SEO und
  Veroeffentlichungsrechte duerfen nicht unterlaufen werden.

### 4. Frontend-Auswahl und sprachbezogene URLs

- Anfragen ohne ausdrueckliche Wahl verwenden eine aktivierte Browsersprache,
  sonst `EN`. Eine Besucherwahl gilt fuer die Sitzung; die gespeicherte
  Profil-Sprache hat bei der Anmeldung Vorrang. `Accept-Language` ist kein
  Nachweis fuer Land, Waehrung oder Zeitzone.
- Die folgenden Vorgaben gelten fuer alle Module, die mehrsprachige Inhalte
  mit sprachbezogenen SEO-URLs bereitstellen. Ihre Umsetzung erfolgt bei der
  jeweiligen Weiterentwicklung des Moduls; der gemeinsame Sprachumschalter
  behaelt derzeit ohne modulspezifische Umsetzung die aktuelle URL bei.
- Eine sprachbezogene SEO-URL bestimmt die Sprache des angeforderten Inhalts.
  Beim Sprachwechsel wird die entsprechende SEO-URL desselben Inhalts in der
  gewaehlten Sprache aufgerufen.
- Fehlt fuer die gewaehlte Sprache eine aktive SEO-URL, wird keine URL einer
  anderen Sprache oder Ersatz-Parameter-URL verwendet. Ein entsprechender
  Aufruf liefert HTTP 404. Ein direkt aufgerufener aktiver SEO-Link bestimmt
  weiterhin die Sprache. Ist seine Frontend-Sprache inaktiv, gilt HTTP 404
  ohne Weiterleitung. Aktivierungs- und Veroeffentlichungssperren bleiben gewahrt.
- Fehlt der Inhalt zur vorhandenen sprachbezogenen URL, wird ausschliesslich
  der aktive englische Standardinhalt ausgegeben; URL und gewaehlte Sprache
  bleiben unveraendert. Fehlt auch der Standardinhalt, gilt HTTP 404.
- Fuer `fremeo/page` gilt ergaenzend: Ist auch die englische Standardversion
  nicht vorhanden oder nicht aktiv, wird HTTP 404 zurueckgegeben.
- Fuer gemeinsame Menues bieten Inhaltsmodule optional einen Dienst
  `LanguageLink` an, der `LanguageLinkProvider` implementiert. Er ordnet
  erkannte URLs gesammelt dem gleichen Inhalt in der gewaehlten Sprache zu;
  ein fehlender Ergebnisschluessel bedeutet nicht zustaendig, `null` bedeutet
  kein veroeffentlichtes Ziel. Nicht erkannte und externe Links bleiben
  unveraendert. Page stellt den Dienst bereit; andere Module koennen ihn bei
  ihrer Mehrsprachigkeitsumsetzung ergaenzen.
- Im Menue wird ein erkanntes Ziel ohne aktive URL der gewaehlten Sprache
  ausgeblendet. Ist die URL vorhanden, aber weder der gewaehlte noch der
  englische Inhalt verfuegbar, wird der Menuepunkt ebenfalls ausgeblendet.
  Page erkennt auch bestehende SEO-Eintraege des frueheren Moduls `papp/page`.
- Fuer Suchmaschinen sind unterschiedliche URLs und `hreflang` fuer echte
  Sprachalternativen sinnvoll. Eine Browser-Vorauswahl darf direkte Sprach-URLs
  nicht unzugaenglich machen; eine Rueckfallseite darf nicht unbesehen als
  eigenstaendige Uebersetzung ausgezeichnet werden.

## Rolle von `default.pattern.php`

Keine zentrale Sammlung aller Uebersetzungen im Core-Pattern anlegen. Die
allgemeinen Pattern `SETTING` und `LANGUAGE/I18N` haben bereits getrennte
Aufgaben. Einstellungen werden ueber den vorhandenen Mechanismus gespeichert;
Modulinhalte bleiben in den Patterns der jeweiligen Module. Ein Feld im
Core-`USER`-Pattern speichert die persoenliche Sprachpraeferenz. Eine eigene Datenbankentitaet
fuer den Katalog waere erst bei einer ausdruecklich gewuenschten editierbaren
Sprachverwaltung zu pruefen.

## Arbeitspakete

1. **Erledigt:** gemeinsamen Sprachkatalog im Core bereitstellen und die
   bestehende Sprachauswahl daran anbinden.
2. **Erledigt:** Backend-Sprachen aktivieren, Benutzerpraeferenz und
   Browserauswahl mit dem Resolver verbinden; `EN` ist Ersatzsprache.
3. **Erledigt:** Frontend und Focusbox koennen Sprachen getrennt einstellen
   und per Sitzung auswaehlen; ohne Sprachdienst verwendet der Core `EN`.
4. **Erledigt:** Template-Sprachwahl vor dem Resolver aufrufen; Profilwahl
   beim Anmelden und Browserpraeferenz beruecksichtigen.
5. **Teilweise erledigt:** Inhaltsbearbeitung, Ausgabe und SEO-Sprachwechsel
   fuer `fremeo/page`. Weitere Inhaltsmodule und Textmigration jeweils
   gesondert planen und beauftragen.
6. Bei jeder freigegebenen Implementierung betroffene Konzepte und
   Modul-Changelogs aktualisieren, Abhaengigkeitsversionen beachten sowie
   Auswahl, Fallback, Caches, Datenbestand und Rechte testen.

## Kompatibilitaet und offene Entscheidungen

- `enable_languages` und bestehende Modulpfade bleiben unveraendert. Die
  Backend-Ausgabe verwendet auf ausdruecklichen Wunsch auch bei bestehenden
  Installationen `EN` als Ersatz; eine bisher nicht gespeicherte Benutzerwahl
  nutzt zuerst die Browserpraeferenz.
- Fuer das spaetere Frontend ist noch festzulegen, ob dessen Standardsprache
  ebenfalls verpflichtend aktiviert sein muss.
- Das ausgewaehlte Theme bestimmt das aktive Template und dessen Sprachdienst.
  Ohne Dienst gilt `EN`; weitergehende Vererbungsregeln bleiben offen.
- Gilt der gemeinsame Standard auch fuer jedes Template oder braucht dieses
  einen eigenen Frontend-Standard?
- Die ausdrueckliche Besuchersprache bleibt in der Sitzung; das Profil wird
  dadurch nicht geaendert.
- Die Behandlung bewusst leerer oder nicht veroeffentlichter Inhalte ist
  unter Beachtung der obigen Sprach- und Veroeffentlichungsregeln bei der
  jeweiligen Modulumsetzung zu klaeren.
- Regionale Varianten und sprachspezifische Formatierung werden gesondert
  betrachtet; zweibuchstabige Codes decken diese nicht vollstaendig ab.

## Quellen

- [W3C: Sprach-Tags und BCP 47](https://www.w3.org/International/articles/language-tags/)
- [W3C: Grenzen von Accept-Language](https://www.w3.org/International/questions/qa-accept-lang-locales)
- [Drupal: Trennung von Interface-, Konfigurations- und Inhaltsuebersetzung](https://www.drupal.org/docs/administering-a-drupal-site/multilingual-guide/translating-configuration)
- [Drupal: uebersetzbare Inhaltstypen und Felder](https://www.drupal.org/docs/user_guide/en/language-content-config.html)
- [Symfony: Uebersetzungskataloge und Locale](https://symfony.com/doc/current/translation.html)
- [Google Search Central: mehrsprachige Websites](https://developers.google.com/search/docs/specialty/international/managing-multi-regional-sites)
