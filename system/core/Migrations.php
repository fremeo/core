<?php
namespace fremeo\core;

/**
 * Die Klasse Migrations ist für die Verwaltung und Ausführung von Datenbankmigrationen innerhalb eines bestimmten Moduls verantwortlich. 
 * Sie ermöglicht das Auffinden, Ausführen und Zurücksetzen von Migrationen, die in einem definierten Verzeichnis innerhalb des Moduls gespeichert sind. 
 * Die Klasse verwendet die CData-Komponente, um den Status der Migrationen in der Datenbank zu speichern und sicherzustellen, dass Migrationen nicht mehrfach ausgeführt werden.
 */
class Migrations {
    private string $ModuleId;
    private array $D;
    private Container $C;
    private \phploader\CData $CData;

    public function __construct(string $ModuleId, &$D) {
        $this->ModuleId = $ModuleId;
		$this->D = &$D;
		$this->C = $D['C'];
		$this->CData = $this->C[$ModuleId]['CData'];
    }

	private function migrationPath(): string {
		return "system/vendor/{$this->ModuleId}/system/migration";
	}

	/**
	 * Gibt eine Liste aller Migrationsdateien im Migrationsverzeichnis des Moduls zurück.
	 * @return array Eine Liste der Migrationsdateien ohne Dateiendung.
	 */
	public function getMigrations(): array {
		$migrationPath = $this->migrationPath();
		$migrations = [];
		if (is_dir($migrationPath)) {
			foreach (glob($migrationPath . '/*.php') ?: [] as $file) {
				$migrations[] = pathinfo($file, PATHINFO_FILENAME);
			}
			sort($migrations, SORT_STRING);
		}
		return $migrations;
	}


	/**
	 * Finde die Migrationsdatei anhand der Migrations-ID. Die Migrations-ID ist der erste Teil des Dateinamens vor dem Unterstrich.
	 * @param string $migrationId Die Migrations-ID, die im Dateinamen der Migrationsdatei enthalten ist.
	 * @return string|null Der vollständige Dateiname der Migrationsdatei oder null, wenn keine Datei gefunden wurde.
	 */
	public function findMigrationFile(string $migrationId): ?string {
		$migrationPath = $this->migrationPath();
		if (is_dir($migrationPath)) {
			$exactFile = $migrationId . '.php';
			if (basename($exactFile) === $exactFile && is_file($migrationPath . '/' . $exactFile)) return $exactFile;
			$matches = glob($migrationPath . '/' . $migrationId . '_*.php') ?: [];
			sort($matches, SORT_STRING);
			if ($matches) return basename($matches[0]);
			foreach (glob($migrationPath . '/' . $migrationId . '*.php') ?: [] as $file) {
				return basename($file);
			}
		}
		return null;
	}

	public function runMigrationUp(string $migrationId): bool {
		$migrationPath = $this->migrationPath() . '/';
		$migrationFile = $this->findMigrationFile($migrationId);
		if (!$this->isMigrationRecorded($migrationId, $migrationFile)) {
			if ($migrationFile && file_exists($migrationPath.$migrationFile)) {
				$D = &$this->D; #Damit die Migration auf die Daten zugreifen kann.
				$migration = require $migrationPath.$migrationFile;
				if (is_object($migration) && method_exists($migration, 'up')) {
					$migration->up();
					$d['MIGRATION']['D'][$migrationId] = [
						'File' => pathinfo($migrationPath.$migrationFile, PATHINFO_FILENAME),
						'Timestamp' => time()
					];
					$this->CData->set_object($d);
					return true;
				}
			}
		}
		return false;
	}

	private function isMigrationRecorded($migrationId, $migrationFile): bool {
		$f['MIGRATION']['W'][0]['Id'] = [$migrationId];
		$this->CData->get_object($_d, $f);
		if (!empty($_d['MIGRATION']['D'][$migrationId])) return true;
		if ($migrationFile && preg_match('/\A([0-9]{14})_/', $migrationFile, $match) && $migrationId !== $match[1]) {
			$legacyFilter['MIGRATION']['W'][0]['Id'] = [$match[1]];
			$this->CData->get_object($legacy, $legacyFilter);
			$recordedFile = $legacy['MIGRATION']['D'][$match[1]]['File'] ?? null;
			return $recordedFile === $migrationFile || $recordedFile === substr($migrationFile, 0, -4);
		}
		return false;
	}

	/** Fuehrt offene Migrationen aus und verlangt einen gespeicherten Nachweis. */
	public function runPending(): array {
		$executed = [];
		foreach ($this->getMigrations() as $migrationId) {
			if ($this->runMigrationUp($migrationId)) $executed[] = $migrationId;
			if (!$this->isMigrationRecorded($migrationId, $this->findMigrationFile($migrationId))) {
				throw new \RuntimeException("Migration konnte nicht ausgefuehrt oder nachgewiesen werden: {$this->ModuleId}/{$migrationId}");
			}
		}
		return $executed;
	}

	public function runMigrationDown(string $migrationId): bool {
		$migrationFile = $this->findMigrationFile($migrationId);
		$f['MIGRATION']['W'][0]['Id'] = [$migrationId];
		$this->CData->get_object($_d, $f);
		if (!empty($_d['MIGRATION']['D'][$migrationId])) {
			$migrationPath = $this->migrationPath() . '/' . $migrationFile;
			if ($migrationFile && is_file($migrationPath)) {
				$D = &$this->D;
				$migration = require $migrationPath;
				if (is_object($migration) && method_exists($migration, 'down')) {
					$migration->down();
					$d['MIGRATION']['D'][$migrationId] = '__DELETE__';
					$this->CData->set_object($d);
					return true;
				}
			}
		}
		return false;
	}
}