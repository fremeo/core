# Zentrales Modul-Logging

## Stand

Die Core-Implementierung verwendet Monolog als PSR-3-Logger und speichert
ausdruecklich protokollierte Ereignisse in `LOG` in der bestehenden
`data/fremeo~core/data.db`. Eine separate `log.db`, ein globales Pattern und
ein eigenes Modul `fremeo/log` sind nicht vorgesehen.

**Lokale Testumgebung:** Das Core-Manifest verlangt CData `^v2.18`; die lokal
vorhandene CData-Arbeitskopie enthaelt die benoetigte Korrektur. Monolog ist
lokal im Projekt-Autoloader verfuegbar. Der Core-Start sowie Core- und
Modul-Logger wurden mit einer temporaeren Core-Datenbank getestet.

**Release noch offen:** CData 2.18 ist noch nicht veroeffentlicht. Die
Core-Lockdatei enthaelt weiterhin den bisher veroeffentlichten Stand 2.17 und
muss nach der Veroeffentlichung passend aktualisiert werden. Monolog und PSR-3
sind in der Lockdatei manuell ergaenzt. Ohne passenden Lock- und
Installationsstand ist die Funktion nicht auslieferungsbereit.

## Verwendung fuer Module

Der Core registriert einen modulgebundenen Logger vor der Initialisierung
aktiver Module. Der Kanal ist die Modul-ID. Beispiel:

```php
$C['fremeo/shop']['Logger']->warning(
    'Artikel {article} konnte nicht gespeichert werden',
    ['article' => $articleId]
);
```

Core verwendet `$C['fremeo/core']['Logger']`. Platzhalter werden vor der
Speicherung ersetzt; gespeichert werden Zeitpunkt, Modul-ID, PSR-3-Level und
Nachricht. Kontext und Exceptiondetails werden nicht separat gespeichert.
Keine Passwoerter, Zugangstoken, Session-IDs oder unnoetigen personenbezogenen
Daten in Nachrichten oder Platzhalter aufnehmen.

Die Infrastruktur fuegt keine Logger-Aufrufe zu bestehenden Modulen hinzu.
PHP-Warnungen, fatale Fehler und unbehandelte Ausnahmen werden nicht
automatisch an Monolog weitergeleitet.

## Backend

Unter **System > Log** werden Zeitpunkt, Modul, Level und Nachricht angezeigt.
Alle Eintraege koennen geloescht werden oder nur die Eintraege vor einem
gewaehlten Datum; das Datum selbst bleibt erhalten. Das Datum bezieht sich
auf die konfigurierte PHP-Zeitzone. Es gelten die vorhandenen Adminrechte.

## Grenzen und Betrieb

- Ein Zeitstempel wird mit CRC32 zu einer ID verarbeitet. Eine Sperrdatei
  serialisiert Logger-Aufrufe waehrend Kollisionspruefung und Speichern.
- Bei einem erkannten Fehler meldet der Handler diesen an das native
  PHP-Fehlerlog. CData meldet nicht jeden SQL-Schreibfehler als Ausnahme oder
  Rueckgabewert: PHP-Warnungen und unvollstaendige Datensaetze sind moeglich.
  Diese Einschraenkung der bestehenden CData-Verarbeitung bleibt unveraendert.
- Die Datenbank enthaelt Betriebsinformationen und muss wie die uebrigen
  Core-Daten vor direktem Zugriff geschuetzt und gesichert werden.
- Die urspruengliche Planung einer separaten Logdatenbank je Modul und die
  spaetere Idee einer zentralen separaten `log.db` sind ueberholt.
