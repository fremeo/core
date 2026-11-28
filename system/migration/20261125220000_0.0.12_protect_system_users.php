<?php
namespace fremeo\core;

return new class($D) {
	private $C;

	function __construct($D) {
		$this->C = $D['C'];
	}

	function up() {
		$db = $this->C['fremeo/core']['CData'];
		$filter['USER']['W'][0]['ID'] = ['guest', 'user', 'admin'];
		$filter['USER_GROUP']['W'][0]['ID'] = ['guest', 'user', 'admin'];
		$db->get_object($current, $filter);
		$before = [];
		foreach (['USER', 'USER_GROUP'] as $type) {
			foreach ($current[$type]['D'] ?? [] as $id => $row) {
				$before[$type][$id] = $row['Undeletable'] ?? null;
				$changes[$type]['D'][$id]['Undeletable'] = 1;
			}
		}
		$changes['SETTING']['D']['migration_protect_system_users']['Value'] = json_encode($before, JSON_THROW_ON_ERROR);
		$db->set_object($changes);
	}

	function down() {
		$db = $this->C['fremeo/core']['CData'];
		$filter['SETTING']['W'][0]['ID'] = 'migration_protect_system_users';
		$db->get_object($stored, $filter);
		$before = json_decode($stored['SETTING']['D']['migration_protect_system_users']['Value'], true, 512, JSON_THROW_ON_ERROR);
		$currentFilter['USER']['W'][0]['ID'] = array_keys($before['USER'] ?? []);
		$currentFilter['USER_GROUP']['W'][0]['ID'] = array_keys($before['USER_GROUP'] ?? []);
		$db->get_object($current, $currentFilter);
		foreach ($before as $type => $rows) {
			foreach ($rows as $id => $value) {
				if (isset($current[$type]['D'][$id])) $changes[$type]['D'][$id]['Undeletable'] = $value;
			}
		}
		$changes['SETTING']['D']['migration_protect_system_users'] = '__DELETE__';
		$db->set_object($changes);
	}
};
