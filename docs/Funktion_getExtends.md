# Template- & PHP-Vererbungssystem (`Template::getExtends()`)

Die bisherige Funktion liegt als Methode in
[`fremeo\core\Template`](../system/core/Template.php). Der globale Dienst wird in
`init.php` registriert und ueber `$C['Template']` verwendet; eine globale Funktion
`getExtends()` gibt es nicht mehr. PHP-Dateien koennen die Kette auch ohne
gleichnamige Smarty-Vorlage bilden.
Seit der Theme-Integration wird der Modultyp aus `INFO.Type` gelesen
(bisherige flache Metadaten bleiben unterstuetzt). Bibliotheken werden ausgeschlossen;
Modul-Ableitungen werden ausschliesslich anhand von `extra.module-parent`
in `composer.json` einsortiert; der Elternname muss auch unter `require` stehen.
`__` in Paketnamen wird nicht mehr ausgewertet. `__` in TPL-Dateinamen und
Theme-Ordnern bleibt unveraendert.
Bei Anbietern mit Themes bestimmt die gewaehlte Herkunft (`<template-id>:<theme>`)
die zugelassenen Template-Module: nur diese Ableitung und ihre Eltern werden
nach TPL/PHP durchsucht. Aktivierte Geschwister bleiben ausserhalb der Kette.
Theme-only-Children erben die vorhandenen Elternvorlagen. Layouts ohne Themes
behalten die bisherige strukturelle Vererbung.
Die bisherige Root-Auswahl ist nicht eingeschraenkt.
Der weitere Ausbau ist im [Template-/Theme-Konzept](Konzept_Template_Theme.md)
beschrieben.

| Abschnitt | Beschreibung |
|----------|--------------|
| **Zweck der Funktion** | Die Funktion `getExtends()` erzeugt automatisch eine vollständige Vererbungskette für Smarty‑Templates und die dazugehörigen (optionalen) PHP‑Dateien. Dadurch können Templates und PHP‑Logik modular erweitert werden, ohne sich gegenseitig zu überschreiben. |
| **Grundprinzip** | Das System basiert auf einer Namenskonvention: `base__sub.tpl`. Daraus wird eine hierarchische Vererbungskette erzeugt, die von einem Root‑Template bis zur konkreten Seite reicht. |
| **Namenskonvention** | Templates folgen dem Muster:<br>• `index.tpl`<br>• `index__frontend.tpl`<br>• `frontend__frontend.tpl`<br>• `frontend__user.register.tpl`<br>• `user.register__user.register.tpl` |
| **Modulübergreifende Suche** | Die Funktion durchsucht **alle Module** nach passenden Templates und PHP‑Dateien. Dadurch können Templates aus verschiedenen Modulen miteinander vererbt werden. |
| **TPL‑Vererbung** | Die Vererbungskette wird automatisch ermittelt und am Ende in der korrekten Reihenfolge ausgegeben:<br>1. `index.tpl`<br>2. `index__frontend.tpl`<br>3. `frontend__frontend.tpl`<br>4. `frontend__user.register.tpl`<br>5. `user.register__user.register.tpl` |
| **PHP‑Vererbung (optional)** | Eine gleichnamige PHP-Datei wird zusammen mit der Vorlage eingeordnet. Ohne Vorlage kann eine PHP-Datei auch allein eingebunden werden. Bei der Suche nach Eltern hat eine vorhandene Template-Verbindung weiterhin Vorrang. |
| **Sinn der PHP‑Vererbung** | Durch die parallele Verkettung können PHP‑Dateien **Logik ergänzen**, statt sie zu ersetzen. Jede Ebene kann zusätzliche Funktionen, Hooks oder Datenbereitstellung hinzufügen. Das ermöglicht modulare, erweiterbare Backend‑Logik. |
| **Sub‑Root‑Templates (`sub__sub.tpl`)** | Templates wie `user.register__user.register.tpl` repräsentieren die logische Wurzel eines Sub‑Bereichs. Sie werden bewusst so einsortiert, dass sie **immer am Ende der finalen Vererbungskette** stehen. |
| **Ablauf der Funktion** | 1. Prüfen, ob die Seite eine Vererbung besitzt<br>2. Zerlegen in `base` und `sub`<br>3. Konkrete Seite laden (`base__sub.tpl`)<br>4. Sub‑Root‑Template laden (`sub__sub.tpl`)<br>5. Base‑Root‑Template laden (`base__base.tpl`)<br>6. Rekursive Suche nach `*__base.tpl`<br>7. Root‑Template bestimmen (`base.tpl`)<br>8. Reihenfolge umdrehen → fertige Vererbungskette |
| **Smarty‑Ausgabe** | Smarty verwendet nur vorhandene Vorlagen. Ohne Vorlage liefert die Funktion `extends = ''` und `tpl = []`; `start.php` führt die PHP-Kette aus, rendert aber weder Smarty noch `include/input.tpl`. Eine vorhandene Root-Vorlage bleibt Teil der Ausgabe. |
| **Rückgabewert** | ```php<br>[<br>  'extends' => 'extends:…',<br>  'tpl'     => [...],<br>  'php'     => [...]<br>]``` |
| **Verwendung im Code** | Siehe [`start.php`](../start.php): PHP-Dateien in Kettenreihenfolge einbinden; nur bei nicht leerer `tpl`-Kette rendern. |
| **Vorteile des Systems** | • Klare, modulare Template‑Struktur<br>• PHP‑Logik kann sich ergänzen statt überschreiben<br>• Wiederverwendbarkeit von Layouts und Logik<br>• Automatische, fehlerfreie Vererbung<br>• Erweiterbar für beliebige Module und Seiten |
| **Erweiterbarkeit** | Neue Templates, Module oder Sub‑Bereiche können ohne Anpassung der Funktion hinzugefügt werden. Die Vererbung wird automatisch erkannt. |

## Beispiel ohne gleichnamige Templates

Für `R[Page]=io__upload` kann der Resolver über `service__io.php` und
`index__service.php` bis zu `index.php` aufsteigen. Das illustriert die
Namenskonvention; es legt keine Upload-Aktion an. Bei einer vorhandenen
`index.tpl` wird diese weiterhin gerendert, auch wenn keine der übrigen
Ebenen ein Template hat.

Bei neu erkannten PHP-Fallbacks steht die Core-`system/index.php` mit der
Rechteprüfung auch dann am Anfang, wenn keine Root-Vorlage vorhanden ist.
Weiterhin wird das Recht der angeforderten Seite geprüft, nicht das Recht
einer Elternebene. Die Verkettung führt keine Rechtevererbung ein.

Ein bewusst oeffentlicher Endpunkt benoetigt daher ein Gastrecht fuer die
angeforderte Seite. Die Standardinstallation vergibt der Gastgruppe das
Wildcard-Recht `index__` fuer `index__*`; alternativ kann die konkrete Seite
freigegeben sein. Die Rechte koennen installationsabhaengig abweichen und das
Modul muss aktiv sein. Die Gastfreigabe ersetzt keine endpunktspezifischen
Schutzmechanismen, etwa die Signaturpruefung eines Webhooks.

Endpunkte mit der vorgesehenen HTTP-Methode ohne Anmeldung ueber die
tatsaechliche Route pruefen. Insbesondere belegt eine Login-Weiterleitung oder
eine HTML-Antwort nicht die erfolgreiche Ausfuehrung eines JSON-Endpunkts.
