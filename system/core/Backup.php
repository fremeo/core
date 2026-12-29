<?php
namespace fremeo\core;

use phploader\CData;
use RuntimeException;
use ZipArchive;

class Backup {
	public function __construct(private string $root) {}

	public function expectedDatabaseVersion(string $moduleDirectory): int {
		$file = $moduleDirectory . '/composer.json';
		$json = @file_get_contents($file);
		if ($json === false) throw new RuntimeException('Modulmetadaten konnten nicht gelesen werden: ' . $file);
		try {
			$metadata = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
		} catch (\JsonException $e) {
			throw new RuntimeException('Modulmetadaten sind ungueltig: ' . $file, 0, $e);
		}
		if (!is_array($metadata) || (array_key_exists('extra', $metadata) && !is_array($metadata['extra']))) {
			throw new RuntimeException('Modulmetadaten sind ungueltig: ' . $file);
		}
		if (!array_key_exists('db_compatible_version', $metadata['extra'] ?? [])) return 0;
		$version = $metadata['extra']['db_compatible_version'];
		if (!is_int($version) || $version < 0 || $version > 2147483647) {
			throw new RuntimeException('Datenbank-Sollversion ist ungueltig: ' . $file);
		}
		return $version;
	}

	private function directory(string $module): string {
		if (!preg_match('#\A[a-z0-9_.-]+/[a-z0-9_.-]+\z#i', $module)) {
			throw new RuntimeException('Ungueltige Modulkennung.');
		}
		$directory = $this->root . '/data/' . str_replace('/', '~', $module) . '/backup';
		if (is_link($directory)) throw new RuntimeException('Backup-Verzeichnis darf kein symbolischer Link sein.');
		return $directory;
	}

	private function filenamePattern(string $module): string {
		$id = preg_quote(str_replace('/', '~', $module), '#');
		return '#\A(?|([0-9]{8})_' . $id . '|' . $id . '_([0-9]{8}))_([A-Za-z0-9.+-]+)_db-([0-9]+)_([a-f0-9]{64})\.zip\z#D';
	}

	private function file(string $module, string $name): string {
		if (!preg_match($this->filenamePattern($module), $name)) {
			throw new RuntimeException('Ungueltiger Backup-Dateiname.');
		}
		$directory = $this->directory($module);
		$file = $directory . '/' . $name;
		if (!is_file($file) || is_link($file) || realpath(dirname($file)) !== realpath($directory)) {
			throw new RuntimeException('Backup-Datei nicht gefunden.');
		}
		return $file;
	}

	public function list(string $module): array {
		$directory = $this->directory($module);
		if (!is_dir($directory)) return [];
		$items = [];
		foreach (new \DirectoryIterator($directory) as $entry) {
			if (!$entry->isFile() || $entry->isLink()) continue;
			$name = $entry->getFilename();
			if (!preg_match($this->filenamePattern($module), $name, $match)) continue;
			$items[] = ['name' => $name, 'date' => $match[1], 'version' => $match[2],
				'databaseVersion' => $match[3], 'size' => $entry->getSize()];
		}
		usort($items, static fn ($a, $b) => strcmp($b['date'], $a['date']) ?: strcmp($b['name'], $a['name']));
		return $items;
	}

	public function create(string $module, string $version, CData $db): string {
		if (!preg_match('/\A[A-Za-z0-9.+-]+\z/D', $version)) {
			throw new RuntimeException('Installierte Modulversion ist nicht verfuegbar oder ungueltig.');
		}
		$directory = $this->directory($module);
		if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
			throw new RuntimeException('Backup-Verzeichnis konnte nicht erstellt werden.');
		}
		$temporary = $directory . '/.backup-' . bin2hex(random_bytes(16)) . '.zip';
		$created = false;
		$target = null;
		try {
			$db->backup($temporary, true);
			$created = true;
			$zip = new ZipArchive();
			if ($zip->open($temporary) !== true) throw new RuntimeException('Backup-Archiv konnte nicht gelesen werden.');
			try {
				if ($zip->numFiles !== 1) throw new RuntimeException('Backup-Archiv enthaelt keine eindeutige Datenbank.');
				$stream = $zip->getStream($zip->getNameIndex(0));
				if ($stream === false) throw new RuntimeException('Backup-Datenbank konnte nicht gelesen werden.');
				try {
					$header = fread($stream, 100);
				} finally {
					fclose($stream);
				}
				if ($header === false || strlen($header) !== 100 || substr($header, 0, 16) !== "SQLite format 3\0") {
					throw new RuntimeException('Backup-Datenbank besitzt keinen gueltigen SQLite-Header.');
				}
				$dbVersion = unpack('Nversion', substr($header, 60, 4))['version'];
				if ($dbVersion > 2147483647) throw new RuntimeException('Negative Datenbankversionen werden nicht unterstuetzt.');
			} finally {
				$zip->close();
			}
			$hash = hash_file('sha256', $temporary);
			if ($hash === false) throw new RuntimeException('Backup-Pruefsumme konnte nicht berechnet werden.');
			$name = date('Ymd') . '_' . str_replace('/', '~', $module) . '_' . $version . '_db-' . $dbVersion . '_' . $hash . '.zip';
			$target = $directory . '/' . $name;
			$destination = @fopen($target, 'x+b');
			if ($destination === false) throw new RuntimeException('Backup-Datei existiert bereits oder kann nicht angelegt werden.');
			try {
				$source = fopen($temporary, 'rb');
				if ($source === false) throw new RuntimeException('Backup-Archiv konnte nicht geoeffnet werden.');
				try {
					$bytes = stream_copy_to_stream($source, $destination);
					if ($bytes === false || $bytes !== filesize($temporary) || !fflush($destination)) {
						throw new RuntimeException('Backup-Archiv konnte nicht vollstaendig gespeichert werden.');
					}
				} finally {
					fclose($source);
				}
			} catch (\Throwable $e) {
				if (!fclose($destination)) {
					if (!unlink($target)) throw new RuntimeException('Unvollstaendiges Backup konnte nicht entfernt werden: ' . $target);
					throw new RuntimeException('Backup-Archiv konnte nicht geschlossen werden.');
				}
				if (!unlink($target)) throw new RuntimeException('Unvollstaendiges Backup konnte nicht entfernt werden: ' . $target, 0, $e);
				throw $e;
			}
			fclose($destination);
			return $name;
		} finally {
			if ($created && is_file($temporary) && !unlink($temporary)) {
				throw new RuntimeException('Temporaeres Backup konnte nicht entfernt werden: ' . $temporary);
			}
		}
	}

	public function path(string $module, string $name): string {
		return $this->file($module, $name);
	}

	/**
	 * Der Aufrufer muss Modulzugriffe ausschliessen und anschliessend
	 * Migrationen sowie den Modulstatus behandeln.
	 */
	public function restore(string $module, string $name, string $moduleDirectory, CData $db, ?string $backupVersion = null): ?string {
		$manifest = @file_get_contents($moduleDirectory . '/composer.json');
		if ($manifest === false) throw new RuntimeException('Modulmetadaten konnten nicht gelesen werden.');
		try {
			$metadata = json_decode($manifest, true, 512, JSON_THROW_ON_ERROR);
		} catch (\JsonException $e) {
			throw new RuntimeException('Modulmetadaten sind ungueltig.', 0, $e);
		}
		if (!is_array($metadata) || ($metadata['name'] ?? null) !== $module
			|| $module === 'fremeo/core' || !in_array($metadata['type'] ?? null, ['module', 'template'], true)) {
			throw new RuntimeException('Wiederherstellung ist nur fuer das angegebene Modul oder Template erlaubt.');
		}
		return $this->withVerifiedDatabase($module, $name, function (string $databasePath) use ($module, $db, $backupVersion): ?string {
			$previousBackup = $backupVersion !== null ? $this->create($module, $backupVersion, $db) : null;
			$db->restore($databasePath);
			return $previousBackup;
		}, $moduleDirectory);
	}

	/** Der temporaere Datenbankpfad gilt nur waehrend des Callbacks. */
	public function withVerifiedDatabase(string $module, string $name, callable $useDatabase, ?string $moduleDirectory = null): mixed {
		if (!class_exists(ZipArchive::class)) throw new RuntimeException('ZIP-Erweiterung fuer das Backup ist nicht verfuegbar.');
		if (!class_exists(\SQLite3::class)) throw new RuntimeException('SQLite3-Erweiterung fuer das Backup ist nicht verfuegbar.');
		$path = $this->file($module, $name);
		preg_match($this->filenamePattern($module), $name, $match);
		$source = @fopen($path, 'rb');
		if ($source === false) throw new RuntimeException('Backup-Archiv konnte nicht geoeffnet werden.');
		$archiveFile = tmpfile();
		if ($archiveFile === false) {
			fclose($source);
			throw new RuntimeException('Temporaeres Backup-Archiv konnte nicht angelegt werden.');
		}
		try {
			if (stream_copy_to_stream($source, $archiveFile) === false || !fflush($archiveFile)) {
				throw new RuntimeException('Backup-Archiv konnte nicht vollstaendig gelesen werden.');
			}
			$archivePath = stream_get_meta_data($archiveFile)['uri'];
			$hash = hash_file('sha256', $archivePath);
			if ($hash === false || !hash_equals($match[4], $hash)) {
				throw new RuntimeException('Backup-Pruefsumme stimmt nicht mit dem Dateinamen ueberein.');
			}
			$zip = new ZipArchive();
			if ($zip->open($archivePath) !== true) throw new RuntimeException('Backup-Archiv konnte nicht gelesen werden.');
			try {
				if ($zip->numFiles !== 1) throw new RuntimeException('Backup-Archiv enthaelt keine eindeutige Datenbank.');
				$entry = $zip->statIndex(0);
				if ($entry === false) throw new RuntimeException('Backup-Datenbank konnte nicht gelesen werden.');
				$stream = $zip->getStream($zip->getNameIndex(0));
				if ($stream === false) throw new RuntimeException('Backup-Datenbank konnte nicht gelesen werden.');
				$databaseFile = tmpfile();
				if ($databaseFile === false) {
					fclose($stream);
					throw new RuntimeException('Temporaere Backup-Datenbank konnte nicht angelegt werden.');
				}
				try {
					try {
						$bytes = stream_copy_to_stream($stream, $databaseFile);
						if ($bytes === false || $bytes !== $entry['size'] || !fflush($databaseFile)) {
							throw new RuntimeException('Backup-Datenbank konnte nicht vollstaendig gelesen werden.');
						}
					} finally {
						fclose($stream);
					}
					rewind($databaseFile);
					$header = fread($databaseFile, 100);
					if ($header === false || strlen($header) !== 100 || substr($header, 0, 16) !== "SQLite format 3\0") {
						throw new RuntimeException('Backup-Datenbank besitzt keinen gueltigen SQLite-Header.');
					}
					$databasePath = stream_get_meta_data($databaseFile)['uri'];
					try {
						$database = new \SQLite3($databasePath, SQLITE3_OPEN_READONLY);
						$database->enableExceptions(true);
						try {
							$integrity = $database->querySingle('PRAGMA integrity_check');
							$version = $database->querySingle('PRAGMA user_version');
						} finally {
							$database->close();
						}
					} catch (\Exception $e) {
						throw new RuntimeException('Backup-Datenbank konnte nicht geprueft werden: ' . $e->getMessage(), 0, $e);
					}
					if ($integrity !== 'ok') throw new RuntimeException('Backup-Datenbank ist beschaedigt: ' . (string)$integrity);
					if (!is_int($version) || $version < 0 || (string)$version !== $match[3]) {
						throw new RuntimeException('Datenbankversion stimmt nicht mit dem Backup-Dateinamen ueberein.');
					}
					if ($moduleDirectory !== null && $version > $this->expectedDatabaseVersion($moduleDirectory)) {
						throw new RuntimeException('Backup-Datenbankversion ist neuer als die Datenbank-Sollversion des Moduls.');
					}
					return $useDatabase($databasePath, $version);
				} finally {
					fclose($databaseFile);
				}
			} finally {
				$zip->close();
			}
		} finally {
			fclose($source);
			fclose($archiveFile);
		}
	}

	public function delete(string $module, string $name): void {
		if (!unlink($this->file($module, $name))) {
			throw new RuntimeException('Backup konnte nicht geloescht werden.');
		}
	}
}
