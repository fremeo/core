# Formular-Upload im Core

**Stand: Die Grundfunktion ist bereits in `File::add()` vorhanden.**
Es braucht weder eine zusätzliche Upload-Klasse noch einen separaten
Endpunkt oder neue Rechte. Die gemeinsame Warteschlange steht optional
bei `image` und `fileinput` zur Verfuegung; bestehende Formulare ohne
`queue` bleiben unveraendert.

## Einbindung

Das Formular sendet die Dateien per `multipart/form-data` an die bestehende
Modul-Seite. Nach ihrer Rechteprüfung übergibt die Seite den passenden Eintrag
aus `$_FILES` und die erlaubten Endungen an ihren
[modulgebundenen `File`-Dienst](Klasse_File.md). Bei `image` bestimmt `upload`
den Feldnamen. Bei `fileinput` muss der Handler den tatsächlich gesendeten
Feldnamen berücksichtigen, auch wenn die Feldnamen-Security aktiv ist.
Mit `queue=1` und `upload_token` sendet `fileinput` Dateien wie `image`
nach dem bestaetigten Formularrequest einzeln. Der Handler prueft das
zweckgebundene Token und antwortet mit `saved` und `received`; ein
verstecktes Feld mit `data-upload-context` wird auch bei Einzelrequests
uebermittelt. Alle Queue-Felder eines Formulars verwenden dasselbe Token.
Bei Fehlern bleiben Fortschritt und Wiederholung erhalten.

```php
$saved = $C['vendor/modul']['File']->add($_FILES['cover'] ?? ['name' => [], 'tmp_name' => []], ['jpg', 'png']);
$ids = array_keys($saved);
```

[`File::add()`](../system/core/File.php) speichert die Datei unter
`data/<vendor>~<modul>/file/` und registriert sie im selben Aufruf unter `FILE`
in `data/<vendor>~<modul>/data.db`. Das Ziel ergibt sich aus dem `File`-Dienst
des Moduls, nicht aus den Formulardaten. Die Rückgabe enthält die serverseitig
berechneten MD5-Datei-IDs als Schlüssel. Der Formular-Handler kann diese IDs
als Referenzen in anderen Tabellen speichern und behandelt Uploadfehler selbst.
Gallery verwendet diesen Weg bereits für Start- und Albumbilder.

Mit `preview=1` zeigt das Bildfeld lokale Miniaturen. `deletable` entfernt
neue Dateien aus der Auswahl und `sortable` erlaubt das Verschieben zwischen
gespeicherten Bildern. Die Dateiliste folgt der Reihenfolge der neuen Bilder;
eine gemeinsame Reihenfolge mit vorhandenen Datei-IDs muss die Formularseite
beim Speichern selbst übernehmen. Die Vorschau löst keinen Upload aus.

## Später separat

Weitere Formulare können den vorhandenen Dienst bei Bedarf direkt nutzen.
Frontend-Freigaben, Kontingente und die Bereinigung nicht zugeordneter
Dateien sind nicht Teil dieses Plans.
