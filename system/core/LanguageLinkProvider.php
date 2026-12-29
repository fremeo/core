<?php
namespace fremeo\core;

/**
 * Sprachabhaengige Ziele eines Moduls aufloesen.
 *
 * Das Ergebnis ist nach den urspruenglichen URLs indiziert. Nicht erkannte
 * URLs fehlen; ein null-Wert bedeutet, dass kein veroeffentlichtes Ziel
 * verfuegbar ist. Eine Zeichenkette ist die URL fuer die gewaehlte Sprache.
 */
interface LanguageLinkProvider {
	public function resolve(array $urls, string $language): array;
}
