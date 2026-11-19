# Plan: Update-Level und erneute Updatesuche

## Umsetzungsstand

Der Button „Nach Updates suchen“ ist unabhaengig vom Update-Level umgesetzt:
Er ruft Paketdaten ohne vorherigen Cachezugriff ab und ersetzt erfolgreiche
Ergebnisse. Bei fehlenden Versionsdaten bleibt der bisherige Cacheeintrag
erhalten.

Die Umsetzung der Stable-/RC-/Beta-Updatekanaele wurde wegen der unten
beschriebenen Composer-Probleme vorerst zurueckgestellt. Es wurde keine
produktive Composer-Anbindung oder Auswahl fuer Updatekanaele umgesetzt.
Vor einer Fortsetzung muss der Loesungsweg erneut besprochen und sicher
nachgewiesen werden.

## Letzter diskutierter Ansatz

Statt einer globalen Auswahl wurde zuletzt eine dauerhaft gespeicherte
Auswahl je Modul vorgeschlagen: `Stable`, `Stable + RC` oder
`Stable + RC + Beta`. Dafuer kann das bereits vorhandene Pattern-Feld
`MODULE.UpdateChannel` verwendet werden; ein leerer Wert bedeutet `Stable`.
So sollen insbesondere einzelne Module in Testsystemen gezielt auf
Vorabversionen aktualisiert werden koennen, ohne die `composer.json` zu
aendern. Composer-Versionsgrenzen und Abhaengigkeiten bleiben bindend.

Die Auswahl wurde noch nicht umgesetzt. Zuvor war ausserdem vereinbart, dass
Bibliotheken weiterhin stabil bleiben und bei Stable gewaehlte Module nicht
ueber Abhaengigkeiten auf Beta oder RC wechseln sollen. Eine ausdrueckliche
Beta-Freigabe im Hauptprojekt sollte diese Einschraenkung nicht aufheben.
Wie sich diese Regeln mit der modulspezifischen Auswahl und allen
Updateaktionen sicher durchsetzen lassen, ist noch offen.

## Ergebnisse der Composer-Pruefung

Die folgenden Ergebnisse stammen aus isolierten lokalen Composer-Tests, nicht
aus einem produktiven Update. Plugins und Scripts sowie beide produktiven
Ausfuehrungswege wurden dabei nicht vollstaendig geprueft.

- Eine globale Beta-Freigabe kann auch bisher stabile Module und neue
  Bibliotheken als Beta installieren. Sie allein erfuellt die gewuenschte
  Trennung deshalb nicht.
- Eine temporaere paketbezogene Freigabe wie `--with paket:*@beta` wurde
  fuer ein direktes und ein indirektes Paket beruecksichtigt, ohne die
  `composer.json` zu aendern. Sie ist jedoch keine allgemeine harte
  Stabilitaetssperre: Im Test wurde trotz `@RC` eine Beta installiert, wenn
  diese im Hauptprojekt ausdruecklich freigegeben war.
- `prefer-stable: true` kann ein aelteres stabiles Release gegenueber einer
  neueren Beta oder einem RC bevorzugen. Eine konkrete Beta-Vorgabe wurde im
  Test installiert; welche konkrete Version mit allen Abhaengigkeiten
  kompatibel ist, muss Composer weiterhin entscheiden.
- Bei installierter Beta fuehrte ein Update nach Stable im Test zu einem
  Downgrade. Eine temporaere Untergrenze der installierten Version verhinderte
  das fuer dieses Paket; eine abhaengige Bibliothek konnte dennoch ein
  Downgrade erhalten. Bei inkompatiblen Vorgaben kann das Update scheitern.
- Die temporaere Freigabe liess die `composer.json` unveraendert, wurde im
  Test aber in den Stabilitaetsflags der `composer.lock` festgehalten. Ein
  frueherer In-Process-Prototyp schrieb zudem geaenderte Mindeststabilitaet
  und `prefer-stable` in die Lock-Datei und verursachte bei einem
  Inline-Alias einen Updatefehler, der ohne Prototyp nicht auftrat.
- Einzel-, Sammel- und globale Updates, neu hinzukommende Abhaengigkeiten,
  bestehende Projektfreigaben, Lock-Metadaten und der Erhalt von Composer-
  Sicherheitsfiltern, Plugins, Scripts und bestehenden Sperren muessen vor
  einer Umsetzung zusammenhaengend geklaert und getestet werden.

## Frueherer Planungsstand: globale Auswahl

Der folgende Abschnitt dokumentiert die fruehere Planung, ist aber keine
freigegebene aktuelle Umsetzungsanweisung. Insbesondere wurden die globale
Auswahl und die Ausnahme fuer ausdrueckliche Beta-Freigaben spaeter durch die
oben beschriebenen Anforderungen ersetzt. Die weitere Umsetzung ist
zurueckgestellt.

### Frueheres Ziel und Entscheidungen

Die Modulliste erhält rechts neben den Tabs eine Auswahl für das Update-Level
und unten die Aktion „Nach Updates suchen“. Zusätzlich wird unter
**Einstellungen → Security → Update** dieselbe Einstellung angeboten.

- Die Werte sind `Stable`, `RC` und `Beta`; der Standard ist `Stable`.
- Das Update-Level ist dauerhaft gespeichert. Eine Änderung in der
  Modulliste speichert es sofort; die Einstellung in der Einstellungsmaske
  und die Auswahl der Modulliste verwenden denselben Wert.
- Die Versionsdaten der Modulliste werden nach einer Auswahländerung erst
  beim Klick auf „Nach Updates suchen“ aktualisiert. Bis dahin darf eine
  Updateaktion nicht mit einem anderen Level ausgeführt werden, als die
  angezeigten Versionsdaten repräsentieren. Eine Lösung dafür bei der
  Umsetzung prüfen; eine zusätzliche dauerhafte Einstellung ist nicht nötig.
- Ein neu geöffneter Seitenaufruf verwendet das gespeicherte Update-Level
  und, falls keine Abweichung gespeichert ist, den Standard `Stable`.
- Der Standard wird in der Core-Konfiguration definiert. Er ist auch für
  bestehende Installationen verfügbar. Eine leere Migration wird nicht
  angelegt; nur vom Standard abweichende Werte werden wie bei den übrigen
  Einstellungen in der Datenbank gespeichert.

Das Update-Level steuert die zusätzliche Freigabe von Vorabversionen für den
jeweiligen Updatevorgang:

- `Stable` erlaubt im Normalfall nur stabile Versionen; `RC` erlaubt zusätzlich
  Release Candidates, `Beta` zusätzlich Beta-Versionen. Alpha und Dev sind
  nicht Teil dieser zusätzlichen Freigabe.
- Eine bereits im Hauptprojekt ausdrücklich konfigurierte Composer-Freigabe
  für weniger stabile Versionen gilt als bewusste Ausnahme und bleibt auch bei
  `Stable` erhalten. Das Update-Level ist daher keine absolute Sperre gegen
  bereits durch das Hauptprojekt erlaubte Vorabversionen.
- Bei `RC` oder `Beta` werden die entsprechenden Vorabversionen für den
  Updatevorgang zusätzlich zugelassen, auch wenn das Hauptprojekt sonst
  `stable` vorgibt. Die `composer.json` wird dafür nicht dauerhaft geändert.
  Versionsgrenzen und Abhängigkeiten bleiben bindend; Composer entscheidet
  über die tatsächlich installierbare Version.
- Ein Wechsel zurück auf `Stable` darf kein unbeabsichtigtes Downgrade einer
  bereits installierten Vorabversion auslösen. Diese bleibt installiert, bis
  ein neueres, passendes Update möglich ist.
- `prefer-stable` kann trotz Freigabe eine ältere stabile Version bevorzugen.
  Die Umsetzung muss prüfen, wie für den gewählten Updatevorgang eine passende
  neuere Vorabversion tatsächlich installiert werden kann, ohne die
  Projektkonfiguration dauerhaft zu verändern.

### Frueher geplante Aufgaben

1. **Composer-Verhalten mit lokalen Testpaketen prüfen und anbinden.**
   - Für Einzel-, Sammel- und „Alle aktualisieren“-Aktionen prüfen, wie die
     zusätzliche Stabilitätsfreigabe temporär für die betroffenen direkten und
     indirekten Pakete angewendet wird. Bereits vorhandene ausdrückliche
     Projektfreigaben bleiben erhalten. Versionsgrenzen und bestehende
     Schutzmechanismen dürfen nicht umgangen werden; `composer.lock` wird bei
     einem tatsächlichen Update wie bisher durch Composer aktualisiert.
   - Den Wechsel von installierter Beta oder RC zu `Stable` mit echten
     Updatevorgängen prüfen: keine ältere stabile Version installieren; ein
     neueres passendes Stable-Release später zulassen. Auch Abhängigkeiten,
     nicht ausgewählte Pakete und Konflikte berücksichtigen.
   - `prefer-stable` und die vorübergehende Freigabe so prüfen, dass eine
     zulässige neuere Beta- oder RC-Version nicht allein aufgrund einer
     bevorzugten älteren stabilen Version verborgen bleibt. Die
     Projektkonfiguration darf nicht dauerhaft umgeschrieben werden.
   - Eine allgemein wiederverwendbare Änderung im Loader-Setup wurde für diese
     Aufgabe ausdrücklich zur Untersuchung und, falls sie funktioniert, zur
     Umsetzung freigegeben. Beide vorhandenen Composer-Ausführungswege
     (separater Prozess und ohne Prozessstart), bestehende Sperren,
     Skriptausführung und Fehlerausgabe müssen unverändert funktionieren.
     Falls keine sichere Lösung gefunden wird, vor Umsetzung der betroffenen
     Funktion anhalten und die Einschränkung mit dem Nutzer abstimmen.
2. **Update-Level als Core-Einstellung anbinden.**
   - `system/default/default.config.php`: eine passend benannte
     Select-Einstellung, beispielsweise `update_level`, in der bestehenden
     Struktur unter `security` → `Update` mit den drei Werten und dem
     Standard `stable` definieren.
   - Den vorhandenen `Setting`-Dienst und den üblichen Speicherweg der
     Einstellungsmaske verwenden. Bei sofortigem Speichern aus der Modulliste
     dieselbe Standard-/Override-Regel einhalten: `stable` entspricht dem
     Standard, abweichende Werte werden gespeichert. Die Aktualisierung
     anderer Formulareingaben darf dabei nicht versehentlich ausgelöst werden.
   - Die Speicherung ohne Neuladen der Versionsliste über den bestehenden
     Schutz und die registrierten Feldnamen anbinden. Fehler beim Speichern
     sichtbar machen; nicht erfolgreich gespeicherte Werte dürfen nicht als
     gespeicherte Einstellung dargestellt werden.
3. **Versionsinformationen und Cache im Core anpassen.**
   - `system/core/Packagist.php` und `system/admin__module.list.php`:
     vorhandene Packagist-Versionsmetadaten für die drei Level auswerten,
     Composer-konforme Schreibweisen und Versionsreihenfolge beachten und
     nur wirklich neuere Versionen als neu kennzeichnen; installierte
     Vorabversionen und ausdrücklich im Hauptprojekt freigegebene Ausnahmen
     berücksichtigen. Erkennbar machen, dass eine auf Packagist gefundene
     Version nicht zwangsläufig von Composer installiert werden kann.
   - Den vorhandenen `Package`-Cache so verwenden, dass die Level keine
     fremden Ergebnisse übernehmen. Der Suchknopf ruft die Paketdaten ohne
     vorherigen Cachezugriff neu ab und ersetzt erfolgreiche Einträge;
     sonstige Modul-, Daten- und Store-Caches bleiben erhalten.
     Netzfehler dürfen nicht als erfolgreiche aktuelle Suche ausgegeben werden.
   - Packagist übernimmt Git-Tags zeitversetzt; der Knopf erzwingt keine
     Synchronisierung von GitHub zu Packagist und löscht nicht pauschal den
     Composer-Cache.
4. **Maske und Aktionen anbinden.**
   - `system/template/admin__module.list.tpl`: Auswahl rechts in der
     Tabnavigation und Suchknopf in der vorhandenen unteren Aktionsleiste.
     Einzel-, Sammel- und Gesamtupdates konsistent mit dem für die
     angezeigten Versionsdaten gültigen Level ausführen.
   - Bestehende Formular- und Feldnamen-Security, POST-Schutz,
     Paketnamenprüfung, gesperrte Library-Aktionen, Core-Schutz,
     Composer-Verfügbarkeit sowie unveränderte Eingaben und andere Aktionen
     erhalten. Insbesondere das `ischanged`-Verhalten von `{input}` beim
     Übermitteln der aktuellen Auswahl prüfen, statt Feldnamen zu umgehen.
   - Bestehende und neue Oberflächentexte der überarbeiteten Seite gemäß
     Modulrichtlinien in `system/template/language/de.php` führen.
5. **Dokumentation und Tests.**
   - Core-`README.md` ergänzt Einstellung und Bedienung, temporäre Freigabe,
     ausdrückliche Projekt-Ausnahmen, bestehende Composer-Grenzen,
     Packagist-Verzögerung und Tag-Beispiele
     `v0.1.0-beta.1`, `v0.1.0-RC1`, `v0.1.0`. Der vorhandene Core-`CHANGELOG`
     erhält den Eintrag unter der nächsten fortlaufenden Version.
   - `tests/ModuleListTest.php`, passende Einstellungs- und vorhandene
     Composer-Tests ergänzen: Standard und persistierte Auswahl, beide
     Einstellungswege, sofortiges Speichern ohne vorzeitiges Neuladen,
     Speicherfehler, Suche nach Wechsel und sichere Aktionen vor der Suche;
     außerdem stable/RC/beta mit nummerierten Tags, kein Downgrade,
     Cachetreffer und gezieltes Aktualisieren, Netzfehler, alle Updatewege,
     ausdrückliche Projekt-Ausnahmen, temporäre Freigabe bei ansonsten
     stabilem Projekt, `prefer-stable`, bestehende Versionsgrenzen und
     indirekte Abhängigkeiten sowie bisherige Schutz- und Nicht-Update-Aktionen.
   - PHP-Lint und gezielte Core-Tests mit echten Klassen und temporären
     Datenbanken sowie isolierte Composer-Integrationstests ausführen.
     Browserdarstellung, Sicherheit der Feldnamen und schmale/übliche
     Desktopbreiten prüfen, soweit die Umgebung es erlaubt.

### Technische Hinweise

- Die bestehende Liste liest `repo.packagist.org` und wählt bisher den
  ersten Eintrag; ihre Paketdaten werden unter dem Tag `Package` gespeichert.
- Lokale Composer-Tests zeigten, dass eine temporäre Paketvorgabe wie
  `--with paket:*@beta` die Stabilitätsfreigabe für dieses Paket auch bei
  projektweit `stable` erweitern kann; bestehende Versionsconstraints gelten
  weiter. Die konkrete Abdeckung aller betroffenen Pakete und Updatewege
  sowie das Zusammenspiel mit `prefer-stable` und Downgrade-Schutz sind noch
  zu prüfen. `--with` ist keine pauschale globale Mindeststabilitätsoption.
- Ein isolierter Test mit `1.1.0-beta1` im Lockfile und projektweit `stable`
  zeigte bei einem gewöhnlichen Update ein Downgrade auf `1.0.0`. Ein
  In-Process-Prototyp behielt die installierte Beta bei und wählte nach
  Freigabe den neueren RC. Er ist noch keine Umsetzung: insbesondere
  Abhängigkeiten, Projekt-Ausnahmen, der CLI-Ausführungsweg und der Erhalt der
  bestehenden Composer-Schutzmechanismen müssen weiterhin geprüft werden.
- Die projektweite `minimum-stability` und paketbezogene Freigaben werden vom
  Hauptprojekt bestimmt. Eine `minimum-stability` in einem abhängigen Modul
  setzt nicht diejenige des Hauptprojekts; dessen Versionsanforderungen gelten
  aber weiterhin. Composer interpretiert die Untergrenze `>=0.0.12`
  standardmäßig einschließlich `0.0.12-beta1`, sofern diese Stabilität
  freigegeben ist. Mit `>=0.0.12-stable` wird dagegen mindestens das finale
  Release verlangt.
- Der vorhandene Composer erkennt auch `v0.1.0b`, `v0.1.0beta` und
  `v0.1.0rc1`; die ausgeschriebenen, getrennten Tag-Beispiele sind besser
  lesbar und entsprechen der Standardkonvention.
- Die lokale PHP-CLI lädt OpenSSL und ZIP nicht standardmäßig. Für Tests
  wurden beide Erweiterungen temporär aktiviert, ohne TLS abzuschalten;
  nicht mögliche Online-Prüfungen werden ausdrücklich benannt.
