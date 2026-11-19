# Plan: Update-Level und erneute Updatesuche

## Ziel und Entscheidungen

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

Die Auswahl entspricht Composer-Mindeststabilitäten: `Stable` lässt stabile
Releases zu, `RC` zusätzlich Release Candidates und `Beta` zusätzlich
Beta-Releases. Alpha und Dev sind nicht Teil der Auswahl. Bestehende
Composer-Versions- und Stabilitätsvorgaben bleiben unverändert. Composer
entscheidet weiterhin über Kompatibilität, Abhängigkeiten und tatsächliche
Installierbarkeit; `prefer-stable` bleibt ebenfalls erhalten. Deshalb können
Beta oder RC nur installiert werden, wenn die bestehenden Projektvorgaben
dies bereits erlauben. Das aktuelle Hauptprojekt hat standardmäßig `stable`,
wodurch dort Beta-/RC-Updates derzeit nicht installierbar sind.

## Aufgaben

1. **Composer-Verhalten zuerst mit lokalen Testpaketen prüfen.**
   - Mit dem vorhandenen Composer für alle drei Mindeststabilitäten und für
     bereits freigegebene bzw. gesperrte Vorabversionen prüfen, wie sich das
     gewählte Level bei Einzel-, Sammel- und „Alle aktualisieren“-Aktionen
     sicher durchsetzen lässt, ohne `composer.json`, vorhandene Constraints
     oder Stabilitätsvorgaben umzuschreiben. Versionsgrenzen und bestehende
     Sperren dürfen nicht umgangen werden; `composer.lock` wird bei einem
     tatsächlichen Update wie bisher durch Composer aktualisiert.
   - Insbesondere sicherstellen, dass `Stable` keine unerwünschte Vorabversion
     installiert, wenn das Projekt Vorabversionen bereits zulässt. Anzeige
     und ausgeführte Aktion dürfen nicht unterschiedliche Level verwenden.
   - Falls der vorhandene Composer dies ohne Änderung projektweiter
     Vorgaben oder des Loader-Setups nicht sicher ermöglicht, vor einer
     Implementierung anhalten und die konkrete Einschränkung sowie
     Alternativen mit dem Nutzer abstimmen. Keine selbstgebaute
     Stabilitätsumgehung und keine ungefragte Änderung eines anderen Moduls.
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
     Vorabversionen berücksichtigen. Keine Gleichsetzung einer auf
     Packagist gefundenen Version mit einer von Composer garantiert
     installierbaren Version.
   - Den vorhandenen `Package`-Cache so verwenden, dass die Level keine
     fremden Ergebnisse übernehmen. Der neue Suchknopf invalidiert nur den
     dafür vorhandenen Paket-Cache und lädt die Liste für das gewählte
     Level erneut; sonstige Modul-, Daten- und Store-Caches bleiben erhalten.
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
   - Core-`README.md` ergänzt Einstellung und Bedienung, Mindeststabilität,
     bestehende Composer-Grenzen, Packagist-Verzögerung und Tag-Beispiele
     `v0.1.0-beta.1`, `v0.1.0-RC1`, `v0.1.0`. Der vorhandene Core-`CHANGELOG`
     erhält den Eintrag unter der nächsten fortlaufenden Version.
   - `tests/ModuleListTest.php`, passende Einstellungs- und vorhandene
     Composer-Tests ergänzen: Standard und persistierte Auswahl, beide
     Einstellungswege, sofortiges Speichern ohne vorzeitiges Neuladen,
     Speicherfehler, Suche nach Wechsel und sichere Aktionen vor der Suche;
     außerdem stable/RC/beta mit nummerierten Tags, kein Downgrade,
     Cachetreffer und gezieltes Aktualisieren, Netzfehler, alle Updatewege,
     gesperrte Vorgaben sowie bisherige Schutz- und Nicht-Update-Aktionen.
   - PHP-Lint und gezielte Core-Tests mit echten Klassen und temporären
     Datenbanken sowie isolierte Composer-Integrationstests ausführen.
     Browserdarstellung, Sicherheit der Feldnamen und schmale/übliche
     Desktopbreiten prüfen, soweit die Umgebung es erlaubt.

## Technische Hinweise

- Die bestehende Liste liest `repo.packagist.org` und wählt bisher den
  ersten Eintrag; ihre Paketdaten werden unter dem Tag `Package` gespeichert.
- Composer `update --with` ist eine zusätzliche temporäre
  Versionsbeschränkung, keine dokumentierte Option zum Herabsetzen der
  Projekt-Mindeststabilität. Es darf nicht als solche ausgegeben werden.
- Der vorhandene Composer erkennt auch `v0.1.0b`, `v0.1.0beta` und
  `v0.1.0rc1`; die ausgeschriebenen, getrennten Tag-Beispiele sind besser
  lesbar und entsprechen der Standardkonvention.
- Die lokale PHP-CLI meldete beim Online-Aufruf eine fehlende
  OpenSSL-Erweiterung. Lokale isolierte Composer-Tests sollen diese
  Einschränkung umgehen, ohne TLS-Schutz abzuschalten; nicht mögliche
  Online-Prüfungen werden ausdrücklich benannt.
