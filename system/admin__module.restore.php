<?php

$lock = null;
$restoreStarted = false;
$disabled = false;
$statusAttempted = false;
try {
	$name = $R['BackupName'] ?? null;
	$before = $R['BackupBeforeRestore'] ?? null;
	if (!is_string($name) || !in_array($before, ['yes', 'no'], true)) {
		throw new \RuntimeException('Backup und Vorab-Backup-Auswahl sind erforderlich.');
	}
	$module = $D['MODULE']['D'][$_restoreModule];
	$databasePath = PROJECT_ROOT . 'data/' . str_replace('/', '~', $_restoreModule) . '/data.db';
	if (!is_file($databasePath)) throw new \RuntimeException('Moduldatenbank ist nicht vorhanden.');
	$backup = new \fremeo\core\Backup(PROJECT_ROOT);
	$lock = \fremeo\core\ModuleAccessLock::exclusive(PROJECT_ROOT . 'data/fremeo~core/module-locks', $_restoreModule);
	$manifest = @file_get_contents($module['INFO']['ModulDir'] . '/composer.json');
	if ($manifest === false) throw new \RuntimeException('Modulmetadaten konnten nicht gelesen werden.');
	$metadata = json_decode($manifest, true, 512, JSON_THROW_ON_ERROR);
	if (($metadata['name'] ?? null) !== $_restoreModule || !in_array($metadata['type'] ?? null, ['module', 'template'], true)) {
		throw new \RuntimeException('Wiederherstellung ist nur fuer das angegebene Modul oder Template erlaubt.');
	}
	$filter = ['MODULE' => []];
	$state = null;
	$C['fremeo/core']['CData']->get_object($state, $filter);
	$wasActive = (int)($state['MODULE']['D'][$_restoreModule]['Active'] ?? 1) === 1;
	$moduleDb = new \phploader\CData(['DB' => [
		'FILENAME' => $databasePath,
		'FILENAME_C' => PROJECT_ROOT . 'data_c/' . str_replace('/', '~', $_restoreModule) . '/data.db',
	]]);
	$moduleDb->registerPattern($globalPattern);
	$backup->withVerifiedDatabase($_restoreModule, $name, function (string $path) use (
		&$C, &$D, &$R, &$Pattern, &$globalPattern, &$restoreStarted, &$disabled, &$statusAttempted, &$moduleDb,
		$before, $backup, $databasePath, $module, $wasActive, $_restoreModule
	): void {
		if ($before === 'yes') {
			$packages = $C['Composer']->getInstalledPackages();
			$backup->create($_restoreModule, $packages[$_restoreModule]['version'] ?? '', $moduleDb);
		}
		$status = ['MODULE' => ['D' => [$_restoreModule => ['Active' => 0]]]];
		set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
			throw new \ErrorException($message, 0, $severity, $file, $line);
		}, E_WARNING);
		try {
			$statusAttempted = true;
			$C['fremeo/core']['CData']->set_object($status);
			$disabled = true;
			$restoreStarted = true;
			$moduleDb->restore($path);
			$moduleDb = null;
			$cachePath = PROJECT_ROOT . 'data_c/' . str_replace('/', '~', $_restoreModule);
			$C['Filesystem']->remove($cachePath);
			$moduleDb = new \phploader\CData(['DB' => [
				'FILENAME' => $databasePath, 'FILENAME_C' => $cachePath . '/data.db',
			]]);
			$moduleDb->registerPattern($globalPattern);
			foreach ($D['MODULE']['D'] as $moduleId => $info) {
				if (!in_array($info['INFO']['Type'], ['module', 'template'], true)
					|| ($moduleId !== $_restoreModule && empty($info['Active']))) continue;
				if ($moduleId === $_restoreModule) {
					$C->set('CData', $moduleDb, $moduleId);
				} else {
					$modulePath = str_replace('/', '~', $moduleId);
					$C->set('CData', new \phploader\CData(['DB' => [
						'FILENAME' => PROJECT_ROOT . 'data/' . $modulePath . '/data.db',
						'FILENAME_C' => PROJECT_ROOT . 'data_c/' . $modulePath . '/data.db',
					]]), $moduleId);
					$C[$moduleId]['CData']->registerPattern($globalPattern);
				}
				$C->set('Logger', fn () => $C['fremeo/core']['Logger']->withName($moduleId), $moduleId);
				require $info['INFO']['ModulDir'] . '/init.php';
				$C->set('File', fn () => new \fremeo\core\File($C, $moduleId), $moduleId);
			}
			$migrations = new \fremeo\core\Migrations($_restoreModule, $D);
			$migrations->runPending();
			if ($moduleDb->get_database_version() !== $backup->expectedDatabaseVersion($module['INFO']['ModulDir'])) {
				throw new \RuntimeException('Die Migrationen haben die Datenbank-Sollversion nicht erreicht.');
			}
			if ($wasActive) {
				$status['MODULE']['D'][$_restoreModule]['Active'] = 1;
				$C['fremeo/core']['CData']->set_object($status);
			}
		} finally {
			restore_error_handler();
		}
	}, $module['INFO']['ModulDir']);
	$_SESSION['BackupResult'] = ['success' => true, 'message' => 'Datenbank wurde wiederhergestellt: ' . $_restoreModule];
} catch (\Throwable $e) {
	$message = $e->getMessage();
	if ($restoreStarted) {
		try {
			$status = ['MODULE' => ['D' => [$_restoreModule => ['Active' => 0]]]];
			set_error_handler(static function (int $severity, string $text, string $file, int $line): bool {
				throw new \ErrorException($text, 0, $severity, $file, $line);
			}, E_WARNING);
			try {
				$C['fremeo/core']['CData']->set_object($status);
			} finally {
				restore_error_handler();
			}
			$message = 'Die Datenbank kann bereits veraendert sein. Das Modul wurde deaktiviert. ' . $message;
		} catch (\Throwable $statusError) {
			$message = 'Die Datenbank kann bereits veraendert sein; der Modulstatus konnte nicht zuverlaessig deaktiviert werden: '
				. $statusError->getMessage() . '; Wiederherstellungsfehler: ' . $message;
		}
	} elseif ($disabled) {
		$message = 'Das Modul bleibt deaktiviert. ' . $message;
	} elseif ($statusAttempted) {
		$message = 'Der Modulstatus konnte nicht zuverlaessig gespeichert werden und kann teilweise geaendert sein. ' . $message;
	}
	$C['fremeo/core']['Logger']->error('Wiederherstellung fuer {module} fehlgeschlagen: {error}', [
		'module' => $_restoreModule, 'error' => $message, 'exception' => $e,
	]);
	$_SESSION['BackupResult'] = ['success' => false, 'message' => $message];
} finally {
	if ($lock !== null) $lock->release();
}
header('Location: ?R[Page]=admin__module.backup&R[ModuleId]=fremeo/core');
exit;
