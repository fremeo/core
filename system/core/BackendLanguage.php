<?php
namespace fremeo\core;

class BackendLanguage {
	public function __construct(private Container $C) {}

	public function getEnabled(): array {
		return array_values(array_unique(array_filter(array_map(
			static fn ($code) => strtoupper(trim($code)),
			explode('|', (string)$this->C['Setting']->get('fremeo/core', 'backend_languages'))
		))));
	}

	public function resolve(?string $userId, string $acceptLanguage = ''): string {
		$enabled = $this->getEnabled();
		if ($userId !== null && $userId !== '') {
			$filter['USER']['W'][0]['ID'] = $userId;
			$this->C['fremeo/core']['CData']->get_object($data, $filter);
			$chosen = strtoupper(trim((string)($data['USER']['D'][$userId]['LanguageId'] ?? '')));
			if ($chosen !== '') return in_array($chosen, $enabled, true) ? $chosen : 'EN';
		}

		return self::resolveBrowser($enabled, $acceptLanguage);
	}

	public static function resolveBrowser(array $enabled, string $acceptLanguage): string {
		$preferences = [];
		foreach (explode(',', $acceptLanguage) as $position => $part) {
			if (!preg_match('/^\s*([a-zA-Z]{2})(?:-[a-zA-Z0-9]{1,8})*(?:\s*;\s*q\s*=\s*(0(?:\.\d{0,3})?|1(?:\.0{0,3})?))?\s*$/', $part, $match)) continue;
			$quality = isset($match[2]) ? (float)$match[2] : 1.0;
			if ($quality > 0) $preferences[] = ['code' => strtoupper($match[1]), 'quality' => $quality, 'position' => $position];
		}
		usort($preferences, static fn ($a, $b) => ($b['quality'] <=> $a['quality']) ?: ($a['position'] <=> $b['position']));
		foreach ($preferences as $preference) {
			if (in_array($preference['code'], $enabled, true)) return $preference['code'];
		}
		return 'EN';
	}
}
