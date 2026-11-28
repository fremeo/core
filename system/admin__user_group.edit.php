<?php
if (($R['ACTION'] ?? null) === 'new') $R['Id'] = 'new';
$R['GroupIdError'] = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && in_array($R['ACTION'] ?? null, ['save', 'new'], true)) {
	if ($R['ACTION'] === 'new') {
		$R['GroupId'] = trim($R['GroupId'] ?? '');
		if ($R['GroupId'] !== '' && !preg_match('/^[A-Za-z0-9._-]+$/D', $R['GroupId'])) {
			$R['GroupIdError'] = 'invalid';
		} else {
			$f = [];
			do {
				$id = $R['GroupId'] !== '' ? $R['GroupId'] : hash('crc32b', (string)hrtime(true));
				$existing = [];
				$f['USER_GROUP']['W'][0]['ID'] = $id;
				$C['fremeo/core']['CData']->get_object($existing, $f);
			} while ($R['GroupId'] === '' && !empty($existing['USER_GROUP']['D']));
			if (!empty($existing['USER_GROUP']['D'])) $R['GroupIdError'] = 'duplicate';
		}
		if (!$R['GroupIdError']) {
			$D['USER_GROUP']['D'][$id] = $D['USER_GROUP']['D']['new'] ?? [];
			if ($id !== 'new') unset($D['USER_GROUP']['D']['new']);
			$R['Id'] = $id;
		}
	}
	if (!$R['GroupIdError']) {
		$C['fremeo/core']['CData']->set_object($D);
		header('Location: ?' . http_build_query(['R' => ['Page' => 'admin__user_group.edit', 'ModuleId' => 'fremeo/core', 'Id' => $R['Id']]]));
		exit;
	}
}

if (($R['ACTION'] ?? null) === 'new') {
	$D['USER_GROUP']['D']['new'] ??= [];
} else {
	$f = [];
	$f['USER_GROUP']['W'][0]['ID'] = $R['Id'] ?? '';
	$f['USER_GROUP']['PAGE'] = [];
	$C['fremeo/core']['CData']->get_object($D, $f);
}

$rights = [];
foreach ($C['Template']->getModuleInheritance() as $module) {
	foreach (['system/*.php', 'system/template/*.tpl'] as $pattern) {
		foreach (glob($module['Directory'] . '/' . $pattern) as $file) {
			$page = pathinfo($file, PATHINFO_FILENAME);
			$rights[$page] = true;
			if (str_contains($page, '__')) $rights[explode('__', $page, 2)[0] . '__'] = true;
		}
	}
}
foreach ($D['USER_GROUP']['D'][$R['Id'] ?? '']['PAGE']['D'] ?? [] as $page => $value) $rights[$page] = true;
ksort($rights, SORT_NATURAL | SORT_FLAG_CASE);
$R['GroupRights'] = array_keys($rights);
