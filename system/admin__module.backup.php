<?php

if (!isset($D['SESSION']['UserId'])) {
	http_response_code(403);
	echo 'Keine Berechtigung fuer Datenbank-Backups.';
	exit;
}

if (isset($_SESSION['BackupResult'])) {
	$R['BackupResult'] = $_SESSION['BackupResult'];
	unset($_SESSION['BackupResult']);
}

$R['BackupModules'] = [];
$backup = new \fremeo\core\Backup(PROJECT_ROOT);
foreach ($D['MODULE']['D'] ?? [] as $id => $module) {
	if (!in_array($module['INFO']['Type'] ?? '', ['core', 'template', 'module'], true)) continue;
	$R['BackupModules'][$id] = [
		'type' => $module['INFO']['Type'],
		'active' => (bool)($module['Active'] ?? false),
		'hasDatabase' => is_file(PROJECT_ROOT . 'data/' . str_replace('/', '~', $id) . '/data.db'),
		'backups' => [],
		'expectedDatabaseVersion' => null,
	];
	try {
		$R['BackupModules'][$id]['expectedDatabaseVersion'] = $backup->expectedDatabaseVersion($module['INFO']['ModulDir']);
	} catch (\RuntimeException $e) {
		$R['BackupModules'][$id]['metadataError'] = $e->getMessage();
		$C['fremeo/core']['Logger']->error('Backup-Metadaten fuer {module} konnten nicht gelesen werden: {error}', [
			'module' => $id, 'error' => $e->getMessage(),
		]);
	}
}

$action = $R['ACTION'] ?? '';
$moduleId = $R['BackupModule'] ?? '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && in_array($action, ['create', 'delete', 'download', 'restore'], true)) {
	try {
		if (!is_string($moduleId) || !isset($R['BackupModules'][$moduleId])) throw new \RuntimeException('Ungueltiges Modul.');
		if ($action === 'restore') {
			if ($moduleId === 'fremeo/core' || $D['MODULE']['D'][$moduleId]['INFO']['Type'] === 'core') {
				throw new \RuntimeException('Die Wiederherstellung des Core-Moduls ist nicht verfuegbar.');
			}
			throw new \RuntimeException('Wiederherstellung ist derzeit nicht verfuegbar.');
		}
		if ($action === 'create') {
			if (!empty($D['MODULE']['D'][$moduleId]['AccessBlocked'])) {
				throw new \RuntimeException('Das Modul wird gerade deaktiviert oder wiederhergestellt. Backup bitte spaeter erneut versuchen.');
			}
			$database = PROJECT_ROOT . 'data/' . str_replace('/', '~', $moduleId) . '/data.db';
			if (!$R['BackupModules'][$moduleId]['hasDatabase'] || !is_file($database)) throw new \RuntimeException('Moduldatenbank ist nicht vorhanden.');
			$packages = $C['Composer']->getInstalledPackages();
			$version = $packages[$moduleId]['version'] ?? '';
			if (!isset($C[$moduleId]['CData'])) {
				try {
					$moduleDb = new \phploader\CData(['DB' => ['FILENAME' => $database,
						'FILENAME_C' => PROJECT_ROOT . 'data_c/' . str_replace('/', '~', $moduleId) . '/data.db']]);
				} catch (\Exception $e) {
					throw new \RuntimeException('Moduldatenbank konnte nicht geoeffnet werden: ' . $e->getMessage(), 0, $e);
				}
			} else {
				$moduleDb = $C[$moduleId]['CData'];
			}
			$backup->create($moduleId, $version, $moduleDb);
			unset($moduleDb);
		} else {
			$name = $R['BackupName'] ?? '';
			if (!is_string($name)) throw new \RuntimeException('Ungueltiger Backup-Dateiname.');
			if ($action === 'delete') {
				$backup->delete($moduleId, $name);
			} else {
				$path = $backup->path($moduleId, $name);
				header('Content-Type: application/zip');
				header('Content-Disposition: attachment; filename="' . $name . '"');
				header('Content-Length: ' . filesize($path));
				header('Cache-Control: private, no-store');
				if (readfile($path) === false) {
					$C['fremeo/core']['Logger']->error('Backup-Download fuer {module} fehlgeschlagen: {file}', [
						'module' => $moduleId, 'file' => $name,
					]);
				}
				exit;
			}
		}
		header('Location: ?R[Page]=admin__module.backup&R[ModuleId]=fremeo/core');
		exit;
	} catch (\RuntimeException | \JsonException $e) {
		$R['BackupError'] = $e->getMessage();
		$C['fremeo/core']['Logger']->error('Backup-Aktion {action} fuer {module} fehlgeschlagen: {error}', [
			'action' => $action,
			'module' => is_string($moduleId) && isset($R['BackupModules'][$moduleId]) ? $moduleId : 'unbekannt',
			'error' => $e->getMessage(),
		]);
	}
}

foreach ($R['BackupModules'] as $id => &$module) {
	try {
		$module['backups'] = $backup->list($id);
	} catch (\RuntimeException $e) {
		$R['BackupError'] = $e->getMessage();
		$C['fremeo/core']['Logger']->error('Backups fuer {module} konnten nicht aufgelistet werden: {error}', [
			'module' => $id, 'error' => $e->getMessage(),
		]);
	}
}
unset($module);
