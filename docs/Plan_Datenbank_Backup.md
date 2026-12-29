# Plan: Datenbank-Backups der Module

## Status und Pflege

Planungsstand: Die allgemeinen CData-Methoden und die manuelle
Backup-Verwaltung im Core sind lokal umgesetzt. Die Backupverwaltung liest
die Soll-Version aus den Modulmetadaten und zeigt Abweichungen zur
Backup-Version im Dateinamen an. Modul-Restore mit Versionspruefung und
anschliessender Migration ist lokal eingebunden. Automatische Backups
vor Updates sind noch nicht umgesetzt. Dieses Dokument wird bei weiteren
Entscheidungen sowie bei der Umsetzung der einzelnen Etappen im selben
Arbeitsschritt aktualisiert. Dabei bestaetigte Festlegungen, offene Punkte und
den tatsaechlichen Umsetzungsstand auseinanderhalten; ueberholte Aussagen
ersetzen.

Die aktuelle Etappe konzentriert sich auf die Wiederherstellung ueber die
Backupverwaltung. Beim Modulupdate wird keine Datenbank wiederhergestellt.
Das zuvor besprochene automatische Erstellen von Backups vor Updates ist
ein davon getrennter, derzeit zurueckgestellter Arbeitsschritt.

## Vorschlag: erforderliche Schritte fuer Modul-Restore

Dieser Abschnitt beschreibt den lokal eingebundenen Ablauf. Wiederhergestellt werden einzelne Module und
Template-Module ueber die Backupverwaltung; Core und Libraries bleiben
ausgeschlossen. Direkte
SQLite-Zugriffe externer Programme werden auf Wunsch fuer diese Etappe
vernachlaessigt und von der Fremeo-Koordination nicht erfasst.

1. Vorhandene Adminrechte und den serverseitigen Core-Ausschluss erhalten.
   In der bestehenden Maske Restore pro Backup bestaetigen lassen und
   ausdruecklich nach einem zusaetzlichen Backup des Istzustands fragen.
2. Die vorhandene Archivpruefung wiederverwenden: Moduldatei, Hash,
   SQLite-Integritaet und Datenbankversion pruefen; neuere Versionen
   ablehnen. Die gepruefte temporaere Kopie an `CData::restore()` uebergeben.
   Ein vom Administrator gewaehltes Vorab-Backup muss vorher erfolgreich sein.
3. Fuer Fremeo-Zugriffe ist eine Modulsperre notwendig, wenn laufende
   Requests nicht nach dem Restore alte Daten schreiben sollen. Dafuer die
   vorbereitete exklusive Sperre in einem getrennten, weiterhin
   rechtegeprueften Verwaltungsrequest verwenden, der keine eigene
   gemeinsame Sperre fuer das Ziel haelt. Die Sperre muss bis nach Restore
   und erforderlichen Migrationen bestehen; Timeout und Fehler melden.
4. Fehler sichtbar melden und mit Einzelheiten protokollieren. Bei Fehlern
   nach der Wiederherstellung bleibt das betroffene Modul deaktiviert;
   eine erneute Wiederherstellung muss weiterhin moeglich sein.
   `CData::restore()` bereinigt seine Caches; ein Fehler nach Commit muss als
   bereits erfolgte Wiederherstellung erkennbar bleiben.
5. Benoetigte Migrationen nach dem Restore ausfuehren. Welche Dienste bei
   deaktivierten Modulen dafuer bereitstehen und Fehler werden gemeldet.
   Eine umfassende neue
   Migrationspfadpruefung wurde fuer spaeter zurueckgestellt; gleiche
   Datenbankversionen allein garantieren keinen gleichen Migrationsstand.
6. Mit temporaeren Datenbanken und getrennten Prozessen Rechte, Archiv- und
   Versionsfehler, Vorab-Backup, Sperrkonflikte, Restore, Cache und
   Migrationsfehler pruefen.

Kein Core-Restore, kein Wartungsmodus, keine automatischen Backups beim
Modulupdate und keine weiteren CData-Aenderungen sind Teil dieses Vorschlags.

## Ziel und Geltungsbereich

- Eine allgemeine Backup-Klasse im Core erstellt und verwaltet
  Datenbank-Backups je Modul.
- Die Backups werden automatisch vor Modulupdates und bei Bedarf manuell
  ueber eine neue Backendseite erstellt. Die Seite erlaubt auch Anzeigen,
  Herunterladen, Loeschen und bei Kompatibilitaet Wiederherstellen.
- Gesichert wird ausschliesslich die Moduldatenbank. Bilder und andere
  Moduldateien sind nicht enthalten und muessen separat gesichert werden.
- Fruehere Backups vor Einfuehrung des Verfahrens muessen nicht unterstuetzt
  werden. Backups ohne verlaesslich nachweisbare Datenbankversion duerfen
  nicht automatisch wiederhergestellt werden.
- Die Pruefung betrachtet vorerst nur die **modulinterne** Datenstruktur.
  Globale Core-Patterns bleiben auf Wunsch unberuecksichtigt.
  Moduluebergreifende Abhaengigkeiten und nicht zeitgleich gesicherte
  Datenbanken werden ebenfalls nicht auf fachliche Zusammengehoerigkeit
  geprueft. Ein passendes Einzelbackup garantiert daher keine vollstaendige
  Wiederherstellung des Gesamtsystems.

## Ausgangslage

- Jedes aktive Core-, Template- oder Funktionsmodul bekommt eine eigene
  CData-Datenbank. Der Core oeffnet seine eigene Datenbank bereits beim Start,
  vor dem Modulscan. Deaktivierte Module erhalten dort keinen CData-Dienst.
- Das globale Pattern wird bei jeder Moduldatenbank registriert. Die
  modulbezogenen Patterns liegen nicht bei allen vorhandenen Modulen bereits
  in einer eigenen `default.pattern.php`; Blog registriert sein Pattern
  beispielsweise noch in `init.php`.
- CData erstellt in `backup()` bereits mit der SQLite-Backup-API eine
  Datenbankkopie und verpackt sie als ZIP. Diese Funktion ist noch nicht der
  hier geplante Modul-Backupdienst mit Modulkennung, Versions- und
  Kompatibilitaetspruefung. Sie gibt lokal den absoluten ZIP-Pfad zurueck
  und meldet Fehler bei SQLite- und ZIP-Erstellung mit Exceptions. Sie
  entfernt lokal bei einem Fehler die im Versuch neu angelegten Dateien
  und lehnt Namenskollisionen ab. Ein ZIP-Zielpfad und eine
  Integritaetspruefung der Datenbankkopie koennen optional angegeben werden.
- Die Core-Migrationsklasse speichert ausgefuehrte Migrationen in der
  jeweiligen Datenbank. Datenmigrationen koennen auch ohne Patternaenderung
  fuer die Kompatibilitaet entscheidend sein, etwa die Migration zum Schutz
  der Systembenutzer. Migrationen koennen derzeit ueber die Modulverwaltung
  oder CLI aufgerufen werden; ein durchgaengig automatischer Ablauf nach
  Modulupdate oder Wiederherstellung ist damit noch nicht nachgewiesen.
- Die Modulverwaltung bietet Einzel-, Sammel- und Gesamtupdates. Das
  Einzelupdate verwendet `--with-dependencies`. Auch andere Composer-Aktionen
  wie die Paketinstallation koennen Abhaengigkeiten veraendern. Die
  bestehende Sperre fuer Paketaktionen liegt im Loader-Setup.

## Versionierung und Kompatibilitaet

### Vorgeschlagenes Modell

Modulversion und Datenbankversion sind unabhaengig:

1. Das Modul deklariert seine erwartete **Soll-Datenbankversion** als
   fortlaufende Ganzzahl unter `extra.db_compatible_version` seiner
   `composer.json`. Andere Angaben koennen bei Bedarf unter `extra`
   ergaenzt werden; vorhandene Eintraege bleiben erhalten. Die Metadaten
   sind ohne lesbare Moduldatenbank zugaenglich. Die Backupverwaltung liest
   und zeigt die Soll-Version; die Einfuehrung in den Modulen ist noch offen.
2. Die Datenbank enthaelt die tatsaechlich erreichte **Ist-Datenbankversion**
   in SQLite `user_version`. Die ausdruecklich beauftragten allgemeinen
   CData-Methoden `get_database_version()` und `set_database_version()`
   sind lokal implementiert; CData aendert den Wert nicht automatisch.
   Fehlt eine Versionsangabe, entspricht sie zunaechst `0`. Backups mit
   Version `0` duerfen erstellt und anhand der vorhandenen Versions- und
   Migrationspruefungen wiederhergestellt werden. Die allgemeine
   API erlaubt den gesamten vorzeichenbehafteten 32-Bit-Bereich und meldet
   ungueltige Werte sowie Lese- und Schreibfehler.
   Bestehende externe Nutzungen von `user_version` sind nicht bekannt und
   muessen vor der Einfuehrung beruecksichtigt werden. Eine etwaige
   CData-eigene Formatversion darf nicht mit der fachlichen
   Modul-Datenbankversion vermischt werden.
3. Bei Aenderungen der modulbezogenen `default.pattern.php`-Struktur,
   etwa neuen oder umbenannten Feldern, beruecksichtigt der KI-Assistent
   die Erhoehung der Soll-Version in der `composer.json` selbststaendig
   und erstellt die zugehoerige Migration. Das ist eine Entwicklungsregel,
   keine automatische Patternerkennung zur Laufzeit. Reine
   Funktionserweiterungen erhoehen die Datenbankversion nicht automatisch.
4. Die Aktualisierung der Ist-Version in SQLite `user_version` erfolgt
   ueber die Migrationsdateien. Dieselben Migrationen bringen die Datenbank
   beim Modulupdate und nach Wiederherstellung eines aelteren Backups auf
   den vorgesehenen Stand. Die Ist-Version darf den jeweiligen Stand erst
   nach dessen erfolgreicher Migration anzeigen; Abbrueche oder teilweise
   ausgefuehrte Migrationen duerfen keinen vollstaendigen Stand vortaeuschen.
   Neue Migrationen erhalten `up()` und ein passendes `down()`.

Beispiel fuer den erweiterbaren Metadatenzweig der Modul-`composer.json`:

```json
{
  "extra": {
    "db_compatible_version": 1
  }
}
```

Dies ist ein Ausschnitt: Bestehende `extra`-Angaben wie `module-parent`
bleiben erhalten. Die installierte Modulversion und Paketkennung werden
weiterhin aus den bestehenden Composer-Paketinformationen bezogen und
nicht in diesem Zweig dupliziert. Fehlt `extra.db_compatible_version`,
gilt die Soll-Version als `0`. Der Eintrag wird bei spaeteren Arbeiten am
jeweiligen Modul nachgetragen. Unlesbare oder ungueltige Modulmetadaten
bleiben Fehler und duerfen nicht als `0` ausgegeben werden. Ein gleicher
Versionswert allein belegt keine Kompatibilitaet.
Die spaetere Auswertung muss auch ohne Zugriff auf die Moduldatenbank
moeglich sein. Ist die Moduldatei selbst nicht verfuegbar, ist damit kein
unabhaengiger historischer Versionsnachweis gegeben.

| Modulversion | Datenbankversion | Aenderung | Backup DB 1 |
|---|---:|---|---|
| 1.0.0 | 1 | Anfangsstand | passend |
| 1.1.0 | 1 | reine Funktionserweiterung | passend, sofern der Migrationsstand ebenfalls passt |
| 1.2.0 | 2 | Patternaenderung mit Migration | Warnung; Wiederherstellung mit anschliessender Migration vorgesehen |

Die erwartete Datenbankversion ist aus den installierten Moduldateien
lesbar, auch wenn die aktuelle Datenbank nicht mehr lesbar ist. Eine
historische Modulversion ohne entsprechende Metadaten laesst sich damit
nicht automatisch zuordnen.

### Einfuehrung und Migrationen

Bestehende Datenbanken erhalten vor Beginn des Backupbetriebs einen
dokumentierten Anfangsstand; Neuinstallationen erhalten den vorgesehenen
Initialstand. Die Initialisierung muss den tatsaechlichen Migrationsstand
beruecksichtigen und darf fehlgeschlagene, nicht ausgefuehrte oder
unbekannte Migrationen nicht als erfolgreich ausgeben. Das gilt auch fuer
deaktivierte Module.

Migrationen koennen Dienste des betroffenen Moduls benoetigen. So verwendet
die Frontend-Navigationsmigration den Dienst `fremeo/frontend/Frontend`,
der erst in der `init.php` des aktiven Moduls registriert wird. Eine
Ausfuehrung bei deaktiviertem Modul ist deshalb nicht allein durch Oeffnen
seiner CData-Datenbank moeglich. Vor der Freigabe ist ein Ablauf zu pruefen,
der die notwendigen Dienste fuer Migrationen bereitstellt, ohne parallele
Modulzugriffe zuzulassen; auch deren weitere Abhaengigkeiten und moegliche
Nebenwirkungen sind zu beruecksichtigen.

Ein gleicher DB-Versionswert allein beweist nicht, dass alle benoetigten
Migrationen ausgefuehrt wurden. Die gespeicherten Migrationsnachweise sind
Teil des Backups und bestimmen die noch offenen Migrationen. Auch
Datenmigrationen ohne Patternaenderung koennen erforderlich sein; sie
duerfen nicht allein wegen gleicher Datenbankversion uebersprungen werden.
Ein Test mit zwei echten Backups derselben Datenbankversion belegt, dass
deren gespeicherte Migrationsnachweise voneinander abweichen koennen.
Der Migrationsdienst erkennt bei Aufruf mit vollstaendigem Dateinamen auch
einen historischen Nachweis mit Zeitstempel-ID, sofern dessen gespeicherter
Dateiname exakt zur auszufuehrenden Datei passt. Ein abweichender Dateiname
wird nicht als Nachweis fuer diese Migration verwendet. Dies verhindert
eine doppelte Ausfuehrung in diesem konkreten Fall, belegt aber weder einen
vollstaendigen Migrationspfad noch atomaren Ablauf oder Wiederherstellbarkeit.
Bei der Dateisuche wird ein exakt angegebener Migrationsname vor laengeren
Treffern mit gleichem Praefix bevorzugt. Die bisherige Praefixsuche bleibt
fuer bestehende Aufrufe bestehen und beweist fuer sich allein nicht, dass
eine benoetigte Migrationsdatei vorhanden ist.
Die genaue Pruefung eines vollstaendigen Migrationspfads und der Umgang mit
unterbrochenen Migrationen sind vor der Umsetzung festzulegen.
Vor Einfuehrung dieses Mechanismus entstandene Backups muessen nicht
nachtraeglich unterstuetzt werden.

## Speicherort und Archiv

Jedes Modul verwendet seinen eigenen Datenordner:

```text
data/
└── fremeo~shop/
    ├── data.db
    └── backup/
        └── 20261227_fremeo~shop_1.1.12_db-1_<hash>.zip
```

- Der `backup`-Ordner wird beim ersten Erstellen angelegt.
- Neue Dateinamen enthalten Datum, Modulkennung, installierte Modulversion,
  Datenbankversion und Dateihash in dieser Reihenfolge. Bereits erstellte
  Backups mit Modulkennung vor dem Datum bleiben lesbar und verwaltbar.
- ZIP ist das vorgesehene Archivformat und enthaelt die konsistente
  SQLite-Kopie. Ein zusaetzliches Manifest ist nicht vorgesehen; die
  genannten Angaben stehen im Dateinamen.
- Vorgeschlagen ist SHA-256 ueber die **vollstaendig fertiggestellte
  ZIP-Datei**: Archiv erst unter temporaerem Namen schreiben, schliessen,
  Hash berechnen und anschliessend entsprechend benennen. Der Hash steht
  nicht gleichzeitig als Hash des fertigen Archivs in dessen eigenem Inhalt.
  Bei Pruefung wird er neu berechnet und mit dem Dateinamen verglichen.
  Der Hash erkennt unbeabsichtigte Veraenderungen, belegt aber keine
  vertrauenswuerdige Herkunft: Archiv und Dateiname koennen gemeinsam
  veraendert werden.
- Mehrere Backups am selben Tag duerfen nicht unbeabsichtigt ueberschrieben
  werden. Dateinamenskollisionen, unbekannte Composer-Entwicklungsversionen
  und unzulaessige Zeichen sind bei der Festlegung des Formats zu behandeln.
- Die Version im Dateinamen ist fuer die Anzeige gedacht. Der Dateiname allein
  ist kein Nachweis fuer die Wiederherstellbarkeit.

## Backup erstellen

1. Modul und zugehoerige vorhandene Datenbank eindeutig bestimmen; Libraries
   sind keine Module fuer diese Verwaltung.
2. Eine neue SQLite-Datei mit der SQLite-Backup-API aus der Datenbank
   erstellen, statt eine moeglicherweise geoeffnete `data.db` direkt zu
   kopieren. SQLite-WAL und gleichzeitiger Betrieb muessen dabei korrekt
   beruecksichtigt werden.
3. Die **fertige Kopie** auf Lesbarkeit und Integritaet pruefen. Die
   Ist-DB-Version aus dem konsistenten Zustand bestimmen. Der
   Migrationsstand wird derzeit nicht ausgewertet; seine Pruefung ist
   fuer die Wiederherstellung noch umzusetzen. Fehlt der Versionsnachweis,
   ist der Standardwert `0`; ein solches Backup darf erstellt werden, aber
   nicht allein deshalb als nachweislich wiederherstellbar gelten.
4. Datenbank als ZIP verpacken, Hash des fertigen Archivs berechnen und das
   Archiv mit den vereinbarten Angaben im Dateinamen ablegen. Ein erst
   teilweise erstelltes oder fehlgeschlagenes Backup darf nicht als
   erfolgreich erscheinen.
5. Fehler beim Erstellen, Pruefen, Verpacken oder Speichern sichtbar
   melden. Unbeabsichtigtes Anlegen einer leeren Datenbank statt Sichern
   einer fehlenden oder beschaedigten Datenbank verhindern.

Die Core-Klasse nutzt die bereits vereinbarte allgemeine CData-Backupfunktion
mit Integritaetspruefung. Fuer weitere Bibliotheksanpassungen ist vorher
Zustimmung erforderlich.

## Automatisches Backup vor Updates

- Vor einem Modulupdate werden **alle vom Update betroffenen Module mit
  vorhandener Datenbank**, einschliesslich mitaktualisierter Abhaengigkeiten,
  gesichert. Dies gilt fuer Einzel-, Sammel- und Gesamtupdates.
- Erst wenn alle erforderlichen Backups erstellt und geprueft sind, darf das
  Update starten. Schlaegt eine Sicherung fehl oder ist der erforderliche
  Stand nicht sicher feststellbar, wird das Update nicht gestartet und der
  Fehler angezeigt. Bereits erfolgreich erstellte Backups bleiben erhalten.
- Die Bestimmung aller betroffenen Module muss zu der tatsaechlich
  ausgefuehrten Composer-Aufloesung passen. Ein blosses gesondertes Dry-run
  ohne Schutz gegen zwischenzeitlich geaenderte Abhaengigkeiten garantiert
  dies nicht. Den Bereich von Ermittlung und Sicherung bis zum Update gegen
  parallele Paketaktionen absichern; die vorhandene projektweite
  Composer-Sperre und ihre Grenzen beachten.
- Ein Modul ohne vorhandene Datenbank darf nicht durch den Backupvorgang
  kuenstlich eine erhalten. Deaktivierte Module mit vorhandener Datenbank
  duerfen nicht uebersehen werden, obwohl ihr CData-Dienst nicht initialisiert
  ist.
- Auch Paketinstallationen per `require` koennen andere Module aktualisieren.
  Wie diese und andere Composer-Aktionen einbezogen werden, ist vor Umsetzung
  der Automatik ausdruecklich festzulegen. Direkt ausserhalb der Anwendung
  gestartete Composer-Befehle umgehen den Core-Pfad; ohne eigene Integration
  kann fuer sie keine automatische Sicherung zugesagt werden.
- Datenbank-Backups sichern keine Moduldateien oder Composer-Metadaten.
  Nach einem fehlgeschlagenen, nicht atomaren Composer-Update koennen
  zusaetzliche Dateisicherungen oder Reparaturschritte erforderlich sein.

## Backend: `admin__module.backup`

Die neue Core-Adminseite listet Module, keine Libraries, und zeigt je Modul
die vorhandenen Backups. Fuer jedes Modul wird ein Button zum Erstellen
angeboten. Fuer jedes Backup werden Aktionen zum Herunterladen und Loeschen
angezeigt. Aktive und inaktive Module werden aufgefuehrt; ist keine Datenbank
vorhanden, ist das Erstellen gesperrt. Wiederherstellen wird fuer Module
und Templates mit passender oder aelterer Datenbankversion angeboten;
Core und neuere Backupversionen bleiben ausgeschlossen.

Anzuzeigen sind die fuer die Zuordnung wichtigen Informationen, insbesondere
Datum, Modulversion, Datenbankversion und Groesse. Ein Kompatibilitaetsstatus
ist noch nicht implementiert.
Ein Warndreieck zeigt bei unterschiedlichen Datenbankversionen laut
Dateiname und Composer-Metadaten das Risiko an, dass eine kuenftige
automatische Migration nicht gelingt. Dies ist keine Kompatibilitaetspruefung.
Bei einer aelteren Backup-Version ist die Wiederherstellung mit anschliessender
Migration vorgesehen; der Warnhinweis muss das Risiko benennen und die
erforderliche ausdrueckliche Bestaetigung begleiten.
Loeschen und Wiederherstellen sind destruktive Aktionen und benoetigen eine
eindeutige Bestaetigung. Vorhandene Adminberechtigungen und Schutzmechanismen
gelten weiterhin; Download und alle Aktionen muessen serverseitig auf
berechtigte Benutzer und den vorgesehenen Modul-Backupordner begrenzt sein.

Die neue Seite folgt den bestehenden Admin-Konventionen und ist unter System
in der Adminnavigation verlinkt; sie verwendet nicht den AJAX-/Footer-Standard
des Workspace.

### Gemeinsame sichere Modul-Deaktivierung

Fuer die beauftragte Wiederherstellung ist die oben beschriebene
Koordination der Fremeo-Zugriffe vorgesehen. SQLite-WAL serialisiert Schreibzugriffe,
verhindert aber nicht, dass ein Request vor dem Restore Daten liest und
nach dessen Abschluss veraltete Werte speichert. Auch die separate
Cachebereinigung erfolgt nach dem Datenbank-Commit und ist nicht Teil dieser
Transaktion. Ein sicherer Betrieb ohne die nachfolgend beschriebene
automatische Koordination setzt daher voraus, dass entsprechende Zugriffe
waehrend Wiederherstellung und Migration anderweitig ausgeschlossen sind.
Der geschuetzte Verwaltungsablauf verwendet die vorbereitete Modulsperre;
bestehende Schutzmechanismen werden nicht entfernt oder umgangen.

`CData::restore()` setzt fuer die Hauptdatenbank `locking_mode=EXCLUSIVE`
und erwirbt vor Datenaenderungen `BEGIN EXCLUSIVE`. Bei gescheitertem
Sperrerwerb bricht die Wiederherstellung mit einer Fehlermeldung ab.
SQLite verwendet ohne weitere Angabe den konfigurierten `busy_timeout`
(normalerweise fuenf Sekunden). Optional nimmt `restore()` einen Timeout
in Millisekunden entgegen, begrenzt ihn auf 60000 ms und stellt danach den
vorherigen Verbindungswert wieder her. SQLite wartet nur, soweit der Konflikt
es zulaesst; der Timeout begrenzt nicht die Gesamtdauer und gilt nicht fuer
die separate Cache-Verbindung. Weitere eigene Wiederholungen sind nicht
vorgesehen. Die Sperre wird nach der
Cachebereinigung freigegeben, sofern zuvor der normale Sperrmodus galt;
ein bereits exklusiver Modus bleibt bestehen. Lokale Mehrprozess-Tests fuer
WAL und Rollback-Journal pruefen blockierte Lese- und Schreibzugriffe
waehrend der Datenuebertragung und Cachebereinigung sowie die Freigabe.
Im WAL-Modus verhindert `BEGIN EXCLUSIVE` allein keine parallelen Leser.
Die Sperre beendet keine laufenden Requests, erfasst den separaten Cache
nicht und verhindert nicht, dass Requests nach der Freigabe mit alten
Werten weiterschreiben. Quellen:
[SQLite-Transaktionen](https://www.sqlite.org/lang_transaction.html),
[WAL](https://www.sqlite.org/wal.html) und
[locking_mode](https://www.sqlite.org/pragma.html#pragma_locking_mode).

Fuer den spaeteren Ausbau soll die vorhandene Deaktivierung zentral
so erweitert werden, dass keine neuen beteiligten Fremeo-Zugriffe beginnen
und bestehende Zugriffe vor Abschluss auslaufen. Dies gilt sowohl fuer die
manuelle Deaktivierung als auch fuer die Wiederherstellung. Die derzeitige
Aktivflagge allein ist keine solche Sperre: Anfragen koennen den Aktivstatus
vorher gelesen oder die Datenbank bereits geoeffnet haben.

Der vorgesehene Schutz muss vor dem Oeffnen einer Moduldatenbank greifen,
den Status nach geeigneter Sperrkoordinierung beruecksichtigen und Web- und
CLI-Prozesse einbeziehen. Auch die Backupverwaltung oeffnet Datenbanken
inaktiver Module direkt und muss an dieser Koordinierung teilnehmen.
Kooperative Sperren erfassen keine externen Programme, die SQLite direkt
oeffnen; diese werden fuer die aktuelle Etappe auf Wunsch vernachlaessigt.
Die Sperre schuetzt nicht vor deren Zugriffen.
Bei mehreren Servern ist die gemeinsame Wirksamkeit der Sperre auf dem
eingesetzten Dateisystem nachzuweisen.

Die vorbereitete Klasse `ModuleAccessLock` stellt gemeinsame und exklusive
kooperative Dateisperren bereit. Ihr Gate verhindert weitere Leser, waehrend
eine exklusive Sperre auf vorhandene Leser wartet. Mehrprozess-Tests pruefen
diese Koordination lokal unter Windows einschliesslich Timeout, konkurrierender
exklusiver Zugriffe und Freigabe bei Prozessabbruch. Die vorgesehene
Request-Lebensdauer gemeinsamer Sperren wurde mit PHP-CLI fuer
Shutdown-Handler und Destruktoren sowie mit dem eingebauten PHP-Testserver
ueber zwei HTTP-Requests geprueft. Ein isolierter lokaler Apache-Test mit
dem XAMPP-Apache-Modul und der lokalen `php.ini` prueft zusaetzlich die
Sperre waehrend Shutdown-Handler und Destruktor sowie deren Freigabe vor
dem naechsten Request im selben Apache-Prozess. Der Test verwendet ein
temporaeres Verzeichnis und einen eigenen lokalen Port, nicht den laufenden
Apache oder produktive Daten. Die Wirksamkeit auf dem tatsaechlichen
Produktionsdateisystem und bei mehreren Hosts ist damit nicht nachgewiesen.
Der optionale Test benoetigt unter Windows die Umgebungsvariablen
`FREMEO_TEST_APACHE` und `FREMEO_TEST_APACHE_PHP` mit den Pfaden zu
`httpd.exe` und dem zugehoerigen PHP-Apache-Modul.
Fuer spaetere Sammelaktionen koennen exklusive Sperren in stabiler
Modulreihenfolge mit einem gemeinsamen Zeitlimit erworben werden; bei einem
Fehler werden bereits erworbene Sperren wieder freigegeben.

Der Core-Bootstrap erwirbt jetzt vor dem Lesen des Aktivstatus fuer jedes
Modul und Template eine gemeinsame Sperre bis zum Requestende, auch fuer
inaktive Module. Bei einer laufenden exklusiven Sperre wird das betroffene
Modul fuer diesen Request nicht initialisiert; abhaengige Templates werden
wie bei einer Deaktivierung ausgeschlossen. Die Backupverwaltung lehnt in
diesem Fall auch die direkte Oeffnung einer inaktiven Datenbank ab. Lokale
Mehrprozess-Tests pruefen dies am echten CLI-Bootstrap. Die bestehende
Modulverwaltung lehnt Aktivierungs- und Deaktivierungsaktionen fuer bei
Requestbeginn exklusiv gesperrte Module ab und meldet und protokolliert
den Grund; bei einer Sammelauswahl wird kein Status geaendert. Sie verwendet
noch keine exklusive Sperre; die normale
Deaktivierung wartet daher weiterhin **nicht** auf laufende Requests.
Die manuelle Aktion zum Leeren von Modul-Caches ueberspringt ein bei
Requestbeginn exklusiv gesperrtes Modul, zeigt und protokolliert den Grund
und bearbeitet andere ausgewaehlte Module weiter. Sie ersetzt nicht die
Cachebereinigung innerhalb der Wiederherstellung.

Fuer den Statuswechsel besteht eine weitere technische Grenze: CData bietet
derzeit keine oeffentliche Transaktionssteuerung fuer `set_object()`, und
SQLite-Fehler werden bei dessen Schreiboperationen nicht durchgaengig als
Ausnahme gemeldet. Ein lokaler Fehlertest mit einem SQLite-Trigger zeigte,
dass ein fehlgeschlagenes Schreiben von `MODULE.Active` eine Warnung
ausgibt, waehrend der zuvor geschriebene Moduldatensatz bestehen bleibt.
Ein weiterer lokaler Fehlertest mit zwei zuvor aktiven Modulen und einem
Trigger mit `RAISE(FAIL)` beim zweiten Modul zeigte eine teilweise
Statusaenderung: Das erste Modul war anschliessend deaktiviert, das zweite
blieb aktiv; `set_object()` meldete nur eine Warnung. Dieser kuenstlich
ausgeloeste Fehler belegt die Moeglichkeit eines Teilergebnisses, nicht die
Haeufigkeit des Fehlers im Betrieb. Ein Aufruf allein belegt daher weder
vollstaendigen Erfolg noch atomaren Abbruch. Deaktivierung und Wiederherstellung
erfolgen je Modul. Bei mehreren Wiederherstellungen werden die Module
nacheinander bearbeitet; Ergebnisse und Fehler sind je Modul auszuweisen.
Schreibfehler muessen zuverlaessig erkannt werden, bevor ein Restore die
Datenbank austauscht. Fehler- und Cacheverhalten sind vor der produktiven
Einbindung zu testen. Die vorgeschlagene optionale CData-Methode
`set_object_atomic()` wurde vom Nutzer abgelehnt; der Plan soll ohne diese
Erweiterung umgesetzt werden. Ein alternativer Weg muss denselben Schutz
nachweislich bieten, ohne vorhandene Mechanismen zu umgehen.
Ein zusaetzlicher dauerhafter Wartungszustand wurde ebenfalls abgelehnt:
Das Modul soll wie urspruenglich vorgesehen ueber seinen bestehenden
Aktivstatus deaktiviert werden. Core bleibt von der Wiederherstellung
ausgeschlossen.

Ein weiterer isolierter Test fuer ein einzelnes Modul zeigte die Bedeutung
des Cacheverhaltens: Ein kuenstlich ausgeloester Fehler beim Aktualisieren
von `wp_data_cache` liess `MODULE.Active` in `wp_data_att` auf `0` stehen,
waehrend `get_object()` weiterhin `1` zurueckgab. Der Fehler wurde nur als
SQLite-Warnung gemeldet. Eine blosse Kontrolle ueber `get_object()` nach dem
Schreiben beweist deshalb nicht, dass die beim naechsten Modulstart gelesene
Aktivflagge und die persistenten Daten uebereinstimmen. Dieser Test beschreibt
einen Fehlerfall und keine Aussage zu dessen Haeufigkeit im Betrieb.
Der Fall ist nun mit der echten CData-Klasse und temporaeren Datenbanken
als Charakterisierungstest reproduzierbar: Auch wenn eine Anwendung die
L1-Cache-Warnung in eine Exception umwandelt, ist der vorherige Datenbankwert
nicht automatisch zurueckgesetzt. Ein weiterer kuenstlicher Fehler beim
Invalidieren des separaten L2-Caches zeigte `Active=0` in Datenbank und
L1-Cache, aber weiterhin `Active=1` beim Lesen aus L2. Die Tests beschreiben
den aktuellen Fehlerzustand und muessen bei einer spaeteren Korrektur durch
Tests des gewuenschten konsistenten Verhaltens ersetzt werden. Sie begruenden
fuer sich allein weder eine bestimmte Implementierung noch eine Freigabe zur
Erweiterung von CData.

Die bisherige manuelle Statusaktion faengt PHP-Warnungen beim CData-Schreiben
ab und meldet und protokolliert einen moeglichen teilweisen Schreibstand,
statt einen Erfolg anzuzeigen. Dies stellt keinen Rollback bereit und weist
nicht alle moeglichen CData-Fehler zuverlaessig nach.

Fuer die weitere Umsetzung wird auf ausdruecklichen Wunsch angenommen, dass
der Core-Cache fuer den Modulstatus wie vorgesehen funktioniert. Eine
besondere Korrektur oder ein direkter Datenbankabgleich des Core-Status ist
in dieser Etappe nicht vorgesehen. Die obigen Fehlertests bleiben als bekannte,
unter dieser Annahme nicht behobene Einschraenkung dokumentiert; die Annahme
ist kein Nachweis fuer korrektes Verhalten bei Cache- oder Schreibfehlern.
Erkannte Fehler duerfen weiterhin nicht als Erfolg ausgegeben werden.

Fuer die Cache-Bereinigung sollen vorhandene Funktionen wiederverwendet
werden. Die Modulverwaltung kann bereits den Cache-Ordner entfernen und
`CCache::flush()` kann L2-Eintraege leeren. `CData::repair()` aktualisiert
den L1-Cache in der Moduldatenbank, leert aber weder den L1-Cache vollstaendig
noch eigenstaendig den L2-Cache. Ob diese Wege bei geschlossenen Verbindungen
und exklusiver Modulsperre fuer den Restore ausreichen und ob Fehler
zuverlaessig erkennbar sind, ist vor der Einbindung zu pruefen. Die
Bereinigung des Modul-Caches behebt nicht den separat in der Core-Datenbank
gespeicherten Modulstatus.

Ein isolierter Test mit echter CData-Datenbank und geschlossenem Cache
zeigt fuer den Normalfall: Nach Austausch der Datenbank fuehrt der alte
separate L2-Cache zunaechst zu alten Lesewerten; das Entfernen des
Modul-Cacheordners mit dem vorhandenen Filesystem-Dienst und erneutes
Oeffnen liefert die wiederhergestellten Werte. Der Test belegt weder den
Umgang mit offenen Fremdzugriffen, Fehlern oder Abbruechen noch die
Konsistenz eines bereits fehlerhaften L1-Caches.

Ein isolierter Test mit einer kuenstlich erzeugten Cache-Inkonsistenz
bestaetigt eine Grenze von `repair()`: Ein Datensatz, der nur noch in
`wp_data_cache` vorhanden war, blieb nach `repair()` dort und wurde von
`get_object()` weiterhin angezeigt. Fuer einen vollstaendigen Neuaufbau
genuegt der alleinige Aufruf daher nicht. Der Test belegt den Umgang mit
diesem gezielt erzeugten Zustand, nicht dessen Haeufigkeit im Betrieb.

Ausfuehrliche Fehler bei Backup und Wiederherstellung werden mit dem
zentralen Core-Logger protokolliert; die Fehlermeldung im Backend bleibt
erhalten. Der Logger speichert ausschliesslich angemessene Informationen
ohne Geheimnisse oder unnoetige personenbezogene Daten. Die Backupverwaltung
protokolliert auch Fehler der Wiederherstellung.

Das gemeinsame Sperrverzeichnis liegt unter
`data/fremeo~core/module-locks`, ausserhalb loeschbarer Cache-Verzeichnisse.
Sperrdateien duerfen waehrend des Betriebs nicht ersetzt oder entfernt werden.
Der Schutz umfasst nur Prozesse, die den Bootstrap beziehungsweise diese
Sperrkoordination verwenden; direkte externe Datenbankzugriffe werden fuer
diese Etappe vernachlaessigt und sind nicht geschuetzt.

Der gesonderte Restore-Request prueft vor dem Erwerb der Modulsperren die Seitenrechte,
laesst die eigene gemeinsame Sperre des Zielmoduls aus und wartet hoechstens
60 Sekunden auf dessen exklusive Sperre. Bei Timeout bleibt der Aktivstatus
unveraendert. Status-, Cache- und Composeraktionen der Modulverwaltung
beruecksichtigen gesperrte Module. Core bleibt ausgeschlossen; ein globaler
Frontend-Wartungsmodus ist nicht vorgesehen.

## Wiederherstellung

Die allgemeine CData-Methode `restore()` ist fuer die technische
Wiederherstellung vorbereitet: Sie uebernimmt die CData-Datentabellen aus
einer entpackten SQLite-Datei in einer Transaktion, baut den internen Cache
neu auf, uebernimmt `user_version` und leert anschliessend den separaten
CData-Cache. Andere Tabellen der Zieldatenbank bleiben unveraendert. Ein
Cachefehler nach dem Commit wird als Fehler mit Hinweis auf die bereits
erfolgte Datenwiederherstellung gemeldet. Die Methode ersetzt nicht die
Modulsperre, die Kompatibilitaetspruefung oder die Migration. Die
Backupverwaltung verwendet sie im gesonderten Restore-Request.
Ein Integrationstest prueft die Uebergabe der isoliert geprueften
Backup-Datenbank an `CData::restore()` einschliesslich Cachebereinigung.
Zusaetzliche Tests decken den Verwaltungsablauf mit temporaeren Datenbanken,
optionales Vorab-Backup, Cachebereinigung und Migrationsfehler ab.
`Backup::restore()` verbindet diese Pruefung mit einem optionalen
Vorab-Backup und der CData-Wiederherstellung. Es setzt voraus, dass der
Aufrufer Modulzugriffe ausschliesst und Modulstatus und Migrationen
behandelt. Der Verwaltungsablauf verwendet den Archivpruefungs-Callback
direkt, um den Modulstatus vor der Datenuebertragung zu deaktivieren.
`Migrations::runPending()` fuehrt die vorhandenen Migrationen aus und
meldet fehlende Ausfuehrungsnachweise als Fehler, statt ein `false` des
Einzellaeufers pauschal als bereits ausgefuehrte Migration zu werten.
Der Verwaltungsablauf verwendet diesen Lauf nach der Wiederherstellung.

Vor einem Schreibzugriff:

1. Angaben aus dem Dateinamen, Archivformat und Lesbarkeit pruefen; den
   angegebenen Dateihash anhand des fertigen Archivs ueberpruefen.
2. Die Datenbank im Archiv isoliert pruefen: SQLite-Integritaet, gespeicherte
   Ist-Version und Migrationsstand. Die Version muss mit dem Dateinamen
   uebereinstimmen und mit der unabhaengig lesbaren Soll-Version verglichen
   werden. Unlesbare, ungueltige oder widerspruechliche Angaben, falsches Modul
   und neuere DB-Versionen ablehnen. Bei einer aelteren Version Warnung und
   Bestaetigung vorsehen. Eine vollstaendige Vorabpruefung des Migrationspfads
   wurde zurueckgestellt; Migrationsfehler werden nach Restore gemeldet.
3. Eine reine Modulversionsdifferenz ist kein Ablehnungsgrund, wenn die
   vorgenannten Pruefungen erfolgreich sind.
4. Fuer eine wiederhergestellte aeltere Datenbank die laut deren
   Migrationsnachweisen offenen Migrationen ausfuehren. Die Migrationen
   aktualisieren `user_version` auf den erreichten Stand. Fehler muessen
   sichtbar sein und duerfen keinen erfolgreichen Abschluss vortaeuschen.

Vor dem Austausch waehlt der Administrator ausdruecklich, ob ein Backup der
aktuellen Datenbank erstellt werden soll. Wird dies gewaehlt und schlaegt
das Backup fehl, wird abgebrochen. Nach Erfolg wird nur ein zuvor aktives
Modul wieder aktiviert. Kann ein Fehler beim Austausch oder bei der Migration
nicht sicher behoben werden, bleibt das Modul deaktiviert und der Fehler
wird angezeigt.

Die Backupklasse kann ein Archiv bereits isoliert in temporaere Dateien
kopieren und dessen SHA-256, eindeutigen ZIP-Inhalt, SQLite-Integritaet und
die Uebereinstimmung von `user_version` mit dem Dateinamen pruefen. Die
gepruefte Datenbank ist nur waehrend des Callbacks verfuegbar und wird dort
direkt wiederhergestellt. Dies prueft weder die Herkunft noch den
vollstaendigen Migrationspfad.
Wird der Pruefung zusaetzlich das installierte Modulverzeichnis uebergeben,
liest sie dessen Sollversion und lehnt neuere Backup-Datenbankversionen vor
dem Callback ab. Ein gleicher oder niedrigerer Wert ist noch kein
Kompatibilitaetsnachweis; Rechte, Modulzuordnung, Migrationspfad und
Schutz beim Austausch muessen weiterhin gesondert sichergestellt werden.
Offene Migrationen werden nach der Wiederherstellung ausgefuehrt und die
erreichte Datenbankversion mit der Sollversion verglichen.

Die Angaben im Dateinamen und der ungeschuetzte Hash beweisen die Herkunft
oder Modulzuordnung nicht, da Archiv und Dateiname gemeinsam veraendert
werden koennen. Diese Einschraenkung bleibt ohne Manifest bestehen.
Ein Herkunftsnachweis bleibt eine spaetere Erweiterung.

Die Wiederherstellung soll die bestehende Datenbank mit `CData::restore()`
befuellen und nicht mehr durch Austausch der Datenbankdatei erfolgen.
Die SQLite-Sperre der Funktion schuetzt nicht vor spaeteren Schreibzugriffen
laufender Requests. Die Modulsperre ist im Verwaltungsablauf eingebunden; die
Paketaktionssperre allein genuegt nicht. Die aktuelle Datenbank wird nur bei
ausdruecklicher Auswahl zuvor gesichert. Nach einem Fehler muss erkennbar
sein, ob die Wiederherstellung bereits abgeschlossen wurde.

**Notfallgrenze:** Bei defekter Core-Datenbank kann das normale Backend nicht
zuverlaessig starten. Ein davon unabhaengiger Wiederherstellungszugang ist
fuer diesen Fall erforderlich, aber Form und Umsetzung sind noch nicht
entschieden. Die bestehende CLI startet ueber die regulaere Initialisierung
und ist nicht automatisch ein solcher Notfallzugang.

## Schutz und Betrieb

Backups koennen vertrauliche Daten enthalten. Der Zugriff auf den
Backupordner und auf Downloads muss auf berechtigte Personen beschraenkt
sein. Schutz vor direktem Webzugriff ist auf dem tatsaechlichen Webserver
nachzuweisen; ein Ordnername oder eine nur unter bestimmten Servern wirksame
Regel allein ist keine allgemeine Garantie. Dateisystemrechte und
Datensicherung sind entsprechend zu konfigurieren.

Die Erstellung benoetigt die PHP-ZIP-Erweiterung. Beim Backup eines
inaktiven Moduls wird dessen vorhandene Datenbank mit CData geoeffnet:
Dabei koennen wie bei einer regulaeren Initialisierung Cache-Dateien
entstehen und ein leerer Datenbank-Cache repariert werden.

Dateihashes sind kein Ersatz fuer Berechtigungen und beweisen keine
Manipulationssicherheit. Aufbewahrungsdauer, automatische Bereinigung,
Verschluesselung und externe Sicherungsziele sind nicht beauftragt.

## Umsetzung in Etappen

1. **Vertrag und offene Entscheidungen:** Integration des Versionsspeichers,
   Migrationsstandsregel,
   Wartungs-/Notfallzugang sowie genauen Umfang weiterer Composer-Aktionen
   festlegen. Beteiligte Module und Schnittstellen ermitteln.
2. **Versionierung einfuehren:** Allgemeine CData-Methoden lokal umgesetzt;
   Core-Integrationsvertrag und betroffene Module nach
   abgestimmter moduluebergreifender Aenderung versionieren.
   Initialisierung, Migrationen und Fehlerfaelle testen. Bei tatsaechlichem
   Bedarf Composer-Mindestversionen und Changelogs der betroffenen Module
   anpassen.
3. **Core-Backupklasse:** Lokal umgesetzt: SQLite-Kopie per CData,
   Integritaetspruefung, ZIP, Hash und modulbezogener Dateiname. Sicheres
   Wiederherstellen bleibt offen.
4. **Backend-Verwaltung:** Lokal umgesetzt: Modulliste, Anzeige mit Groesse,
   Erstellen, Herunterladen, Loeschen und Modul-Restore.
5. **Modul-Wiederherstellung und Notfallweg:** Modul-Restore mit exklusiver
   Sperre, optionaler Vorab-Sicherung, Migration und Cachebereinigung lokal
   umgesetzt. Nach Fehlern wird das Modul deaktiviert; Schreibfehler des
   Core-Modulstatus bleiben eine dokumentierte Grenze. Ein unabhaengiger
   Notfallzugang fuer Core bleibt eine spaetere Etappe.
6. **Automatik vor Updates:** Betroffene Module und Abhaengigkeiten
   zuverlaessig ermitteln, atomar gegen Paketaktionen absichern, Backups
   erzwingen und Update bei Fehlern abbrechen. Alle vorgesehenen Updatewege
   und ihre Grenzen testen. Diese Etappe folgt erst nach der ausdruecklich
   gewuenschten Ueberpruefung der manuellen Backupverwaltung.

Jede Etappe wird vor ihrer Umsetzung gesondert abgestimmt. Konzept,
betroffene Dokumentation und Modul-Changelogs werden beim jeweiligen
Arbeitsschritt aktualisiert.

## Mindesttests

- Modul 1.0.0 / DB 1: Backup kann in Modul 1.1.0 / DB 1 bei passendem
  Migrationsstand wiederhergestellt werden. Bei Modul 1.2.0 / DB 2
  Warnung und Bestaetigung pruefen, offene Migrationen ausfuehren und die
  erreichte DB-Version pruefen; Fehlerfaelle duerfen keinen Erfolg melden.
- Nicht initialisierte und beschaedigte Datenbanken, fehlende oder
  fehlerhafte Migrationen sowie deaktivierte Module korrekt behandeln;
  keine leere Datenbank versehentlich als Backup erstellen.
- SQLite-Kopie unter WAL und gleichzeitigen Schreibzugriffen testen;
  fertiges ZIP, Dateinamen, Hash und enthaltene Datenbank pruefen.
- Zwei Backups am selben Tag nicht ueberschreiben; manipulierte Dateinamen,
  Hashabweichungen, defekte Archive, falsches Modul und widerspruechliche
  Angaben zwischen Dateiname und Datenbank ablehnen.
- Adminseite: Libraries ausgeschlossen; berechtigte und unberechtigte
  Aktionen, Download, Bestaetigung und serverseitige Restore-Pruefung testen.
- Restore bei geoeffneten Verbindungen, parallel anlaufenden Requests,
  fehlgeschlagenem Austausch, alten WAL-/SHM-Dateien und Cache pruefen.
  Ohne Exklusivitaet muss die Wiederherstellung gesperrt bleiben.
- Einzel-, Sammel- und Gesamtupdate mit Abhaengigkeitsupdate testen:
  jede erforderliche Sicherung vor Aenderungen, Updateabbruch bei einem
  Backupfehler und keine Umgehung durch parallele Paketaktionen.
- Defekte Core-Datenbank: Sobald der Notfallzugang festgelegt ist, diesen
  unabhaengig vom normalen Core-Start testen.
