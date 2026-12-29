<?php
if (($R['ACTION'] ?? null) === 'new') $R['Id'] = 'new';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && in_array($R['ACTION'] ?? null, ['save', 'new'], true)) {
	if (($D['USER']['D'][$R['Id']]['Password'] ?? '') !== '') {
		$D['USER']['D'][$R['Id']]['Password'] = password_hash($D['USER']['D'][$R['Id']]['Password'], PASSWORD_DEFAULT);
	} else {
		unset($D['USER']['D'][$R['Id']]['Password']);
	}
	if ($R['ACTION'] === 'new') {
		$f = [];
		do {
			$id = hash('crc32b', (string)hrtime(true));
			$existing = [];
			$f['USER']['W'][0]['ID'] = $id;
			$C['fremeo/core']['CData']->get_object($existing, $f);
		} while (!empty($existing['USER']['D']));
		$D['USER']['D'][$id] = $D['USER']['D']['new'] ?? [];
		unset($D['USER']['D']['new']);
		$R['Id'] = $id;
	}
	$C['fremeo/core']['CData']->set_object($D);
	header('Location: ?' . http_build_query(['R' => ['Page' => 'admin__user.edit', 'ModuleId' => 'fremeo/core', 'Id' => $R['Id']]]));
	exit;
}

$enabledLanguages = $C['BackendLanguage']->getEnabled();
$R['BackendLanguageOptions'] = array_values(array_filter(
	$C['LanguageCatalog']->getOptions($R['BackendLanguage'] ?? 'DE'),
	fn ($option) => in_array(explode('|', $option, 2)[0], $enabledLanguages, true)
));
if (($R['ACTION'] ?? null) === 'new') {
	$D['USER']['D']['new'] = [];
} else {
	$F['USER']['W'][0]['ID'] = ($R['Id'] ?? null);
	$F['USER']['GROUP'] = [];
}
$F['USER_GROUP']['W'][0]['Active'] = 1;
