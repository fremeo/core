<?php
namespace fremeo\core;

class LanguageCatalog {
	private const CODES = [
		'DE', 'EN', 'FR', 'ES', 'IT', 'PT', 'NL',
		'PL', 'CS', 'SV', 'DA', 'TR', 'RU', 'UK',
	];

	public function getCodes(): array {
		return self::CODES;
	}

	public function getOptions(string $displayLanguage = 'DE'): array {
		$options = [];
		foreach (self::CODES as $code) {
			$language = strtolower($code);
			$name = \Locale::getDisplayLanguage($language, strtolower($displayLanguage)) ?: $code;
			$native = \Locale::getDisplayLanguage($language, $language) ?: $code;
			$options[] = $code . '|' . $name . ($name !== $native ? " ($native)" : '');
		}
		return $options;
	}
}
