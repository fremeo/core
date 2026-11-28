<?php 
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($R['ACTION'] ?? null) === 'save') {
	foreach ((array)($R['DeleteGroup'] ?? []) as $id) {
		$D['USER_GROUP']['D'][$id] = '__DELETE__';
	}
	$C['fremeo/core']['CData']->set_object($D);
	unset($D['USER_GROUP']);
}

$F['USER_GROUP']['PAGE'] = [];
