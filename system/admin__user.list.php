<?php 
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($R['ACTION'] ?? null) === 'save') {
	foreach ((array)($R['DeleteUser'] ?? []) as $id) {
		$D['USER']['D'][$id] = '__DELETE__';
	}
	$C['fremeo/core']['CData']->set_object($D);
	unset($D['USER']);
}

$F['USER']['GROUP']['W'][0]['Active'] = 1;
$F['USER_GROUP']['W'][0]['Active'] = 1;
