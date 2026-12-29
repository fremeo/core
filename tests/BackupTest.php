<?php
namespace fremeo\core\tests;

use fremeo\core\Backup;
use phploader\CData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

class BackupTest extends TestCase {
	private string $tmp;
	private CData $db;
	private Backup $backup;

	protected function setUp(): void {
		if (!class_exists(ZipArchive::class)) $this->markTestSkipped('ZIP-Erweiterung fehlt.');
		$this->tmp = sys_get_temp_dir() . '/fremeo_backup_' . bin2hex(random_bytes(6));
		mkdir($this->tmp . '/data/example~module', 0777, true);
		$this->db = new CData(['DB' => ['FILENAME' => $this->tmp . '/data/example~module/data.db']]);
		$this->db->registerPattern(['ITEM' => ['Name' => ['Type' => 'text']]]);
		$this->db->set_database_version(2);
		$data = ['ITEM' => ['D' => ['id' => ['Name' => 'Example']]]];
		$this->db->set_object($data);
		$this->backup = new Backup($this->tmp);
	}

	protected function tearDown(): void {
		if (isset($this->db)) unset($this->db);
		gc_collect_cycles();
		if (isset($this->tmp)) (new Filesystem())->remove($this->tmp);
	}

	public function testCreateListDownloadAndDelete(): void {
		$name = $this->backup->create('example/module', '1.1.12', $this->db);
		$this->assertMatchesRegularExpression('/^[0-9]{8}_example~module_1\.1\.12_db-2_[a-f0-9]{64}\.zip$/D', $name);
		$items = $this->backup->list('example/module');
		$this->assertCount(1, $items);
		$this->assertSame($name, $items[0]['name']);
		$this->assertSame('1.1.12', $items[0]['version']);
		$this->assertSame('2', $items[0]['databaseVersion']);
		$path = $this->backup->path('example/module', $name);
		$this->assertSame(filesize($path), $items[0]['size']);
		$this->assertGreaterThan(0, $items[0]['size']);
		$this->assertStringEndsWith(hash_file('sha256', $path) . '.zip', $name);

		$zip = new ZipArchive();
		$this->assertTrue($zip->open($path));
		$this->assertSame(1, $zip->numFiles);
		$this->assertTrue($zip->extractTo($this->tmp));
		$filename = $zip->getNameIndex(0);
		$zip->close();
		$copy = new \SQLite3($this->tmp . '/' . $filename, SQLITE3_OPEN_READONLY);
		$this->assertSame(2, $copy->querySingle('PRAGMA user_version'));
		$this->assertSame('Example', $copy->querySingle("SELECT value FROM wp_data_att WHERE attribute_id = 'Name'"));
		$copy->close();
		$this->backup->delete('example/module', $name);
		$this->assertSame([], $this->backup->list('example/module'));
	}

	public function testPreviousFilenameRemainsAccessibleAndSortedByDate(): void {
		$name = $this->backup->create('example/module', '1.1.12', $this->db);
		$path = $this->backup->path('example/module', $name);
		$hash = hash_file('sha256', $path);
		$legacy = 'example~module_19991231_1.1.12_db-2_' . $hash . '.zip';
		$legacyPath = dirname($path) . '/' . $legacy;
		$this->assertTrue(copy($path, $legacyPath));

		$items = $this->backup->list('example/module');
		$this->assertSame([$name, $legacy], array_column($items, 'name'));
		$this->assertSame('19991231', $items[1]['date']);
		$this->assertSame('1.1.12', $items[1]['version']);
		$this->assertSame('2', $items[1]['databaseVersion']);
		$this->assertSame(file_get_contents($path), file_get_contents($this->backup->path('example/module', $legacy)));
		try {
			$this->backup->path('example/other', $legacy);
			$this->fail('Ein fremdes Modul darf das alte Backup nicht abrufen.');
		} catch (\RuntimeException $e) {
			$this->assertFileExists($legacyPath);
		}
		$this->backup->delete('example/module', $legacy);
		$this->assertFileDoesNotExist($legacyPath);
		$this->assertFileExists($path);
	}

	public function testUnknownVersionZeroAndPathIsolation(): void {
		$this->db->set_database_version(0);
		$name = $this->backup->create('example/module', '1.0.0', $this->db);
		$this->assertSame('0', $this->backup->list('example/module')[0]['databaseVersion']);
		$this->assertSame(0, $this->backup->withVerifiedDatabase('example/module', $name, fn ($path, $version) => $version));
		try {
			$this->backup->path('example/other', $name);
			$this->fail('Ein fremdes Modul darf das Backup nicht abrufen.');
		} catch (\RuntimeException $e) {
			$this->assertFileExists($this->backup->path('example/module', $name));
		}
		try {
			$this->backup->delete('example/module', '../' . $name);
			$this->fail('Ein Pfad darf nicht als Dateiname akzeptiert werden.');
		} catch (\RuntimeException $e) {
			$this->assertCount(1, $this->backup->list('example/module'));
		}
	}

	public function testExistingDatabaseCanBeBackedUpWhileInUse(): void {
		$this->db->set_database_version(3);
		$name = $this->backup->create('example/module', '1.0.1', $this->db);
		$this->assertStringContainsString('_db-3_', $name);
		$data = ['ITEM' => ['D' => ['next' => ['Name' => 'Next']]]];
		$this->db->set_object($data);
		$filter = ['ITEM' => []];
		$this->db->get_object($read, $filter);
		$this->assertSame('Next', $read['ITEM']['D']['next']['Name']);
	}

	public function testExistingModuleCacheRemovalAllowsRestoredDatabaseToBeRead(): void {
		$directory = $this->tmp . '/data/example~cache-test';
		$cache = $this->tmp . '/data_c/example~cache-test';
		mkdir($directory, 0777, true);
		$database = $directory . '/data.db';
		$pattern = ['ITEM' => ['Name' => ['Type' => 'text']]];
		$old = new CData(['DB' => ['FILENAME' => $database, 'FILENAME_C' => $cache . '/data.db']]);
		$old->registerPattern($pattern);
		$record = ['ITEM' => ['D' => ['id' => ['Name' => 'Old']]]];
		$old->set_object($record);
		$filter = ['ITEM' => []];
		$old->get_object($read, $filter);
		$this->assertSame('Old', $read['ITEM']['D']['id']['Name']);
		unset($old);
		gc_collect_cycles();

		$replacement = $this->tmp . '/replacement.db';
		$new = new CData(['DB' => ['FILENAME' => $replacement]]);
		$new->registerPattern($pattern);
		$record['ITEM']['D']['id']['Name'] = 'Restored';
		$new->set_object($record);
		unset($new);
		gc_collect_cycles();
		$source = new \SQLite3($replacement, SQLITE3_OPEN_READONLY);
		$target = new \SQLite3($database, SQLITE3_OPEN_READWRITE);
		try {
			$this->assertTrue($source->backup($target));
		} finally {
			$target->close();
			$source->close();
		}

		$stale = new CData(['DB' => ['FILENAME' => $database, 'FILENAME_C' => $cache . '/data.db']]);
		$stale->registerPattern($pattern);
		$read = null;
		$stale->get_object($read, $filter);
		$this->assertSame('Old', $read['ITEM']['D']['id']['Name']);
		unset($stale);
		gc_collect_cycles();

		(new Filesystem())->remove($cache);
		$this->assertDirectoryDoesNotExist($cache);
		$restored = new CData(['DB' => ['FILENAME' => $database, 'FILENAME_C' => $cache . '/data.db']]);
		$restored->registerPattern($pattern);
		$read = null;
		$restored->get_object($read, $filter);
		$this->assertSame('Restored', $read['ITEM']['D']['id']['Name']);
		unset($restored);
		gc_collect_cycles();
	}

	public function testVerifiedDatabaseUsesIsolatedSnapshotAndCleansItAfterUse(): void {
		$name = $this->backup->create('example/module', '1.0.0', $this->db);
		$snapshot = null;
		$result = $this->backup->withVerifiedDatabase('example/module', $name, function ($path, $version) use (&$snapshot) {
			$snapshot = $path;
			$this->assertFileExists($path);
			$this->assertNotSame(realpath($this->tmp . '/data/example~module/data.db'), realpath($path));
			$this->assertSame(2, $version);
			$db = new \SQLite3($path, SQLITE3_OPEN_READONLY);
			try {
				return $db->querySingle("SELECT value FROM wp_data_att WHERE attribute_id = 'Name'");
			} finally {
				$db->close();
			}
		});
		$this->assertSame('Example', $result);
		$this->assertFileDoesNotExist($snapshot);
		$this->assertFileExists($this->backup->path('example/module', $name));
	}

	public function testVerifiedDatabaseCanBeRestoredIntoCData(): void {
		$name = $this->backup->create('example/module', '1.0.0', $this->db);
		$changed = ['ITEM' => ['D' => [
			'id' => ['Name' => 'Changed'],
			'extra' => ['Name' => 'Extra'],
		]]];
		$this->db->set_object($changed);
		$filter = ['ITEM' => []];
		$this->db->get_object($read, $filter);
		$this->assertSame('Changed', $read['ITEM']['D']['id']['Name']);
		$this->assertArrayHasKey('extra', $read['ITEM']['D']);

		$this->backup->withVerifiedDatabase('example/module', $name, function ($path, $version): void {
			$this->assertSame(2, $version);
			$this->db->restore($path);
		});

		$read = null;
		$this->db->get_object($read, $filter);
		$this->assertSame('Example', $read['ITEM']['D']['id']['Name']);
		$this->assertArrayNotHasKey('extra', $read['ITEM']['D']);
	}

	public function testRestoreCreatesOptionalBackupBeforeReplacingData(): void {
		$name = $this->backup->create('example/module', '1.0.0', $this->db);
		file_put_contents($this->tmp . '/composer.json', '{"name":"example/module","type":"module","extra":{"db_compatible_version":2}}');
		$changed = ['ITEM' => ['D' => ['id' => ['Name' => 'Current']]]];
		$this->db->set_object($changed);

		$previous = $this->backup->restore('example/module', $name, $this->tmp, $this->db, '1.1.0');
		$this->assertNotNull($previous);
		$this->backup->withVerifiedDatabase('example/module', $previous, function (string $path): void {
			$sql = new \SQLite3($path, SQLITE3_OPEN_READONLY);
			try {
				$this->assertSame('Current', $sql->querySingle("SELECT value FROM wp_data_att WHERE attribute_id = 'Name'"));
			} finally {
				$sql->close();
			}
		});
		$filter = ['ITEM' => []];
		$this->db->get_object($read, $filter);
		$this->assertSame('Example', $read['ITEM']['D']['id']['Name']);

		$this->db->set_object($changed);
		$this->assertNull($this->backup->restore('example/module', $name, $this->tmp, $this->db));
		$read = null;
		$this->db->get_object($read, $filter);
		$this->assertSame('Example', $read['ITEM']['D']['id']['Name']);
		$this->assertCount(2, $this->backup->list('example/module'));
	}

	public function testRestoreDoesNotChangeDataWhenOptionalBackupFails(): void {
		$name = $this->backup->create('example/module', '1.0.0', $this->db);
		file_put_contents($this->tmp . '/composer.json', '{"name":"example/module","type":"template","extra":{"db_compatible_version":2}}');
		$changed = ['ITEM' => ['D' => ['id' => ['Name' => 'Current']]]];
		$this->db->set_object($changed);
		try {
			$this->backup->restore('example/module', $name, $this->tmp, $this->db, '');
			$this->fail('Ein fehlgeschlagenes Vorab-Backup muss den Restore verhindern.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('Modulversion', $e->getMessage());
		}
		$filter = ['ITEM' => []];
		$this->db->get_object($read, $filter);
		$this->assertSame('Current', $read['ITEM']['D']['id']['Name']);
		$this->assertCount(1, $this->backup->list('example/module'));
	}

	public function testRestoreRejectsNewerOrDamagedBackupWithoutChangingData(): void {
		$name = $this->backup->create('example/module', '1.0.0', $this->db);
		$changed = ['ITEM' => ['D' => ['id' => ['Name' => 'Current']]]];
		$this->db->set_object($changed);
		file_put_contents($this->tmp . '/composer.json', '{"name":"example/module","type":"module","extra":{"db_compatible_version":1}}');
		try {
			$this->backup->restore('example/module', $name, $this->tmp, $this->db, '1.1.0');
			$this->fail('Ein neueres Backup darf nicht wiederhergestellt werden.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('neuer als die Datenbank-Sollversion', $e->getMessage());
		}
		$this->assertCount(1, $this->backup->list('example/module'));
		file_put_contents($this->tmp . '/composer.json', '{"name":"example/module","type":"module","extra":{"db_compatible_version":2}}');
		file_put_contents($this->backup->path('example/module', $name), 'x', FILE_APPEND);
		try {
			$this->backup->restore('example/module', $name, $this->tmp, $this->db, '1.1.0');
			$this->fail('Ein beschaedigtes Backup darf nicht wiederhergestellt werden.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('Pruefsumme', $e->getMessage());
		}
		$this->assertCount(1, $this->backup->list('example/module'));
		$read = null;
		$filter = ['ITEM' => []];
		$this->db->get_object($read, $filter);
		$this->assertSame('Current', $read['ITEM']['D']['id']['Name']);
		$this->assertSame(2, $this->db->get_database_version());
	}

	public function testRestoreRejectsLibrariesCoreAndOtherModuleMetadata(): void {
		$name = $this->backup->create('example/module', '1.0.0', $this->db);
		foreach ([
			['name' => 'example/module', 'type' => 'library'],
			['name' => 'example/module', 'type' => 'core'],
			['name' => 'example/other', 'type' => 'module'],
		] as $metadata) {
			file_put_contents($this->tmp . '/composer.json', json_encode($metadata));
			try {
				$this->backup->restore('example/module', $name, $this->tmp, $this->db);
				$this->fail('Fremde Module, Libraries und Core duerfen nicht wiederhergestellt werden.');
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString('nur fuer das angegebene Modul oder Template', $e->getMessage());
			}
		}
	}

	public function testEqualDatabaseVersionsCanContainDifferentMigrationRecords(): void {
		$this->db->registerPattern(include __DIR__ . '/../system/default/default.global.pattern.php');
		$record = ['MIGRATION' => ['D' => [
			'20260101000000_install' => ['File' => '20260101000000_install', 'Timestamp' => 1],
		]]];
		$this->db->set_object($record);
		$before = $this->backup->create('example/module', '1.0.0', $this->db);

		$record = ['MIGRATION' => ['D' => [
			'20260201000000_data' => ['File' => '20260201000000_data', 'Timestamp' => 2],
		]]];
		$this->db->set_object($record);
		$after = $this->backup->create('example/module', '1.1.0', $this->db);
		file_put_contents($this->tmp . '/composer.json', '{"extra":{"db_compatible_version":2}}');

		$readRecords = function (string $path, int $version): array {
			$this->assertSame(2, $version);
			$database = new \SQLite3($path, SQLITE3_OPEN_READONLY);
			try {
				$result = $database->query("SELECT value FROM wp_data_att WHERE attribute_id = 'File' ORDER BY value");
				$records = [];
				while ($row = $result->fetchArray(SQLITE3_ASSOC)) $records[] = $row['value'];
				$result->finalize();
				return $records;
			} finally {
				$database->close();
			}
		};
		$this->assertSame(['20260101000000_install'],
			$this->backup->withVerifiedDatabase('example/module', $before, $readRecords, $this->tmp));
		$this->assertSame(['20260101000000_install', '20260201000000_data'],
			$this->backup->withVerifiedDatabase('example/module', $after, $readRecords, $this->tmp));
	}

	public function testVerifiedDatabaseCanRejectNewerVersionAgainstModuleMetadata(): void {
		$name = $this->backup->create('example/module', '1.0.0', $this->db);
		$called = false;
		$useDatabase = function ($path, $version) use (&$called) {
			$called = true;
			$this->assertFileExists($path);
			return $version;
		};
		foreach (['{"extra":{"db_compatible_version":1}}', '{"name":"example/module"}'] as $metadata) {
			file_put_contents($this->tmp . '/composer.json', $metadata);
			try {
				$this->backup->withVerifiedDatabase('example/module', $name, $useDatabase, $this->tmp);
				$this->fail('Eine neuere Backup-Datenbankversion muss abgelehnt werden.');
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString('neuer als die Datenbank-Sollversion', $e->getMessage());
			}
			$this->assertFalse($called);
		}
		foreach ([2, 3] as $expected) {
			file_put_contents($this->tmp . '/composer.json', json_encode(['extra' => ['db_compatible_version' => $expected]]));
			$called = false;
			$this->assertSame(2, $this->backup->withVerifiedDatabase('example/module', $name, $useDatabase, $this->tmp));
			$this->assertTrue($called);
		}
		file_put_contents($this->tmp . '/composer.json', '{"extra":{"db_compatible_version":"2"}}');
		$called = false;
		try {
			$this->backup->withVerifiedDatabase('example/module', $name, $useDatabase, $this->tmp);
			$this->fail('Ungueltige Metadaten muessen abgelehnt werden.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('Datenbank-Sollversion ist ungueltig', $e->getMessage());
		}
		$this->assertFalse($called);
		unlink($this->tmp . '/composer.json');
		try {
			$this->backup->withVerifiedDatabase('example/module', $name, $useDatabase, $this->tmp);
			$this->fail('Fehlende Modulmetadaten muessen abgelehnt werden.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('Modulmetadaten konnten nicht gelesen werden', $e->getMessage());
		}
		$this->assertFalse($called);

		$this->db->set_database_version(0);
		$zero = $this->backup->create('example/module', '1.0.0', $this->db);
		file_put_contents($this->tmp . '/composer.json', '{"name":"example/module"}');
		$this->assertSame(0, $this->backup->withVerifiedDatabase('example/module', $zero, $useDatabase, $this->tmp));
	}

	public function testVerificationRejectsChangedArchiveAndWrongDatabaseVersion(): void {
		$name = $this->backup->create('example/module', '1.0.0', $this->db);
		$path = $this->backup->path('example/module', $name);
		file_put_contents($this->tmp . '/composer.json', '{"extra":{"db_compatible_version":10}}');
		$wrongName = str_replace('_db-2_', '_db-9_', $name);
		$this->assertTrue(copy($path, dirname($path) . '/' . $wrongName));
		try {
			$this->backup->withVerifiedDatabase('example/module', $wrongName, fn () => $this->fail('Callback darf nicht ausgefuehrt werden.'), $this->tmp);
			$this->fail('Eine falsche Datenbankversion muss abgelehnt werden.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('Datenbankversion stimmt nicht', $e->getMessage());
		}
		file_put_contents($path, 'x', FILE_APPEND);
		try {
			$this->backup->withVerifiedDatabase('example/module', $name, fn () => $this->fail('Callback darf nicht ausgefuehrt werden.'), $this->tmp);
			$this->fail('Eine falsche Pruefsumme muss abgelehnt werden.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('Pruefsumme stimmt nicht', $e->getMessage());
		}
	}

	public function testVerifiedSnapshotDoesNotDependOnLaterArchiveChanges(): void {
		$name = $this->backup->create('example/module', '1.0.0', $this->db);
		$archive = $this->backup->path('example/module', $name);
		$result = $this->backup->withVerifiedDatabase('example/module', $name, function ($path) use ($archive) {
			$this->assertNotFalse(file_put_contents($archive, 'changed'));
			$db = new \SQLite3($path, SQLITE3_OPEN_READONLY);
			try {
				return $db->querySingle("SELECT value FROM wp_data_att WHERE attribute_id = 'Name'");
			} finally {
				$db->close();
			}
		});
		$this->assertSame('Example', $result);
	}

	public function testVerificationRejectsInvalidDatabaseAndMultipleFiles(): void {
		$directory = $this->tmp . '/data/example~module/backup';
		mkdir($directory);
		foreach ([['not sqlite', false, 'SQLite-Header'], ['not sqlite', true, 'eindeutige Datenbank']] as [$content, $multiple, $expected]) {
			$temporary = $this->tmp . '/candidate.zip';
			$zip = new ZipArchive();
			$this->assertTrue($zip->open($temporary, ZipArchive::CREATE | ZipArchive::OVERWRITE));
			$this->assertTrue($zip->addFromString('data.db', $content));
			if ($multiple) $this->assertTrue($zip->addFromString('other.db', $content));
			$this->assertTrue($zip->close());
			$name = '20261228_example~module_1.0.0_db-0_' . hash_file('sha256', $temporary) . '.zip';
			$this->assertTrue(rename($temporary, $directory . '/' . $name));
			try {
				$this->backup->withVerifiedDatabase('example/module', $name, fn () => $this->fail('Callback darf nicht ausgefuehrt werden.'));
				$this->fail('Ungueltige Archive muessen abgelehnt werden.');
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString($expected, $e->getMessage());
			}
		}
	}

	public function testVerificationRejectsNonZipEvenWithMatchingHash(): void {
		$directory = $this->tmp . '/data/example~module/backup';
		mkdir($directory);
		$content = 'not a zip archive';
		$name = '20261228_example~module_1.0.0_db-0_' . hash('sha256', $content) . '.zip';
		file_put_contents($directory . '/' . $name, $content);
		try {
			$this->backup->withVerifiedDatabase('example/module', $name, fn () => $this->fail('Callback darf nicht ausgefuehrt werden.'));
			$this->fail('Eine Datei ohne ZIP-Archiv muss abgelehnt werden.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('Backup-Archiv konnte nicht gelesen werden', $e->getMessage());
		}
	}

	public function testVerifiedSnapshotIsRemovedIfCallbackFails(): void {
		$name = $this->backup->create('example/module', '1.0.0', $this->db);
		$snapshot = null;
		try {
			$this->backup->withVerifiedDatabase('example/module', $name, function ($path) use (&$snapshot) {
				$snapshot = $path;
				throw new \LogicException('Callback fehlgeschlagen');
			});
			$this->fail('Der Fehler des Callbacks muss weitergegeben werden.');
		} catch (\LogicException $e) {
			$this->assertSame('Callback fehlgeschlagen', $e->getMessage());
		}
		$this->assertFileDoesNotExist($snapshot);
	}

	public function testVerificationRejectsTruncatedSQLiteDatabase(): void {
		$name = $this->backup->create('example/module', '1.0.0', $this->db);
		$source = new ZipArchive();
		$this->assertTrue($source->open($this->backup->path('example/module', $name)));
		$contents = $source->getFromIndex(0);
		$this->assertIsString($contents);
		$source->close();
		$temporary = $this->tmp . '/truncated.zip';
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($temporary, ZipArchive::CREATE | ZipArchive::OVERWRITE));
		$this->assertTrue($zip->addFromString('data.db', substr($contents, 0, 100)));
		$this->assertTrue($zip->close());
		$badName = '20261228_example~module_1.0.0_db-2_' . hash_file('sha256', $temporary) . '.zip';
		$this->assertTrue(rename($temporary, $this->tmp . '/data/example~module/backup/' . $badName));
		try {
			$this->backup->withVerifiedDatabase('example/module', $badName, fn () => $this->fail('Callback darf nicht ausgefuehrt werden.'));
			$this->fail('Eine abgeschnittene Datenbank muss abgelehnt werden.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('Backup-Datenbank', $e->getMessage());
		}
	}

	public function testExpectedDatabaseVersionIsReadWithoutDatabase(): void {
		$file = $this->tmp . '/composer.json';
		file_put_contents($file, '{"extra":{"module-parent":"example/base","db_compatible_version":2}}');
		$this->assertSame(2, $this->backup->expectedDatabaseVersion($this->tmp));
		file_put_contents($file, '{"extra":{"module-parent":"example/base"}}');
		$this->assertSame(0, $this->backup->expectedDatabaseVersion($this->tmp));
		file_put_contents($file, '{"name":"example/module"}');
		$this->assertSame(0, $this->backup->expectedDatabaseVersion($this->tmp));
		file_put_contents($file, '{"extra":{"db_compatible_version":0}}');
		$this->assertSame(0, $this->backup->expectedDatabaseVersion($this->tmp));
	}

	public function testInvalidDatabaseVersionIsReported(): void {
		file_put_contents($this->tmp . '/composer.json', '{"extra":{"db_compatible_version":"2"}}');
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Datenbank-Sollversion ist ungueltig');
		$this->backup->expectedDatabaseVersion($this->tmp);
	}

	public function testUnreadableAndMalformedModuleMetadataAreReported(): void {
		try {
			$this->backup->expectedDatabaseVersion($this->tmp);
			$this->fail('Fehlende Modulmetadaten muessen gemeldet werden.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('Modulmetadaten konnten nicht gelesen werden', $e->getMessage());
		}
		foreach (['{', '{"extra":null}', '{"extra":{"db_compatible_version":null}}', '{"extra":{"db_compatible_version":-1}}', '{"extra":{"db_compatible_version":2147483648}}'] as $json) {
			file_put_contents($this->tmp . '/composer.json', $json);
			try {
				$this->backup->expectedDatabaseVersion($this->tmp);
				$this->fail('Ungueltige Modulmetadaten muessen gemeldet werden: ' . $json);
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString('ungueltig', $e->getMessage());
			}
		}
	}

	public function testPageCreatesDownloadsAndDeletesBackup(): void {
		file_put_contents($this->tmp . '/composer.json', '{"extra":{"db_compatible_version":3}}');
		$script = <<<'PHP'
require $argv[6];
if (is_file($argv[8])) require $argv[8];
require $argv[1];
define('PROJECT_ROOT', $argv[2] . '/');
$C = new \fremeo\core\Container();
$db = new \phploader\CData(['DB' => ['FILENAME' => PROJECT_ROOT . 'data/example~module/data.db']]);
$C->set('CData', $db, 'example/module');
$logDb = new \phploader\CData(['DB' => ['FILENAME' => PROJECT_ROOT . 'log.db']]);
$logDb->registerPattern(include $argv[7] . '/system/default/default.pattern.php');
$C->set('Logger', new \Monolog\Logger('fremeo/core', [
	new \fremeo\core\LogHandler($logDb, PROJECT_ROOT . 'log.lock')
], [new \Monolog\Processor\PsrLogMessageProcessor()]), 'fremeo/core');
$C->set('Composer', new class {
	function getInstalledPackages(): array { return ['example/module' => ['version' => '1.2.3']]; }
});
$D = ['SESSION' => ['UserId' => 'admin'], 'MODULE' => ['D' => [
	'example/module' => ['Active' => 1, 'INFO' => ['Type' => 'module', 'ModulDir' => $argv[2]]],
	'example/inactive' => ['Active' => 0, 'INFO' => ['Type' => 'module', 'ModulDir' => $argv[2]]],
	'fremeo/core' => ['Active' => 1, 'INFO' => ['Type' => 'core', 'ModulDir' => $argv[2]]],
	'example/library' => ['Active' => 1, 'INFO' => ['Type' => 'library']],
]]];
$R = ['ACTION' => $argv[3], 'BackupModule' => 'example/module', 'BackupName' => $argv[4]];
if ($argv[3] === 'unauthorized') unset($D['SESSION']);
if ($argv[3] === 'unknown') $R = ['ACTION' => 'delete', 'BackupModule' => 'example/library', 'BackupName' => $argv[4]];
if ($argv[3] === 'restore-core') $R = ['ACTION' => 'restore', 'BackupModule' => 'fremeo/core', 'BackupName' => $argv[4]];
if ($argv[3] === 'blocked') {
	$D['MODULE']['D']['example/module']['AccessBlocked'] = true;
	$D['MODULE']['D']['example/module']['Active'] = 0;
	unset($C['example/module']['CData']);
	$R['ACTION'] = 'create';
}
$_SERVER['REQUEST_METHOD'] = 'POST';
include $argv[5];
if (in_array($argv[3], ['restore', 'restore-core', 'unknown', 'blocked'], true)) { echo json_encode($R); exit; }
if (isset($R['BackupError'])) { fwrite(STDERR, $R['BackupError']); exit(1); }
PHP;
		$execute = function (string $action, string $name = '') use ($script): string {
			$process = proc_open([PHP_BINARY, '-d', 'extension=zip', '-d', 'display_errors=stderr', '-r', $script,
				__DIR__ . '/bootstrap.php', $this->tmp, $action, $name,
				__DIR__ . '/../system/admin__module.backup.php', (new \ReflectionClass(CData::class))->getFileName(), dirname(__DIR__),
				dirname(__DIR__, 3) . '/autoload.php'],
				[1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
			$this->assertIsResource($process);
			$output = stream_get_contents($pipes[1]);
			$error = stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);
			$this->assertSame(0, proc_close($process), $error);
			return $output;
		};
		$execute('create');
		$items = $this->backup->list('example/module');
		$this->assertCount(1, $items);
		$name = $items[0]['name'];
		$current = ['ITEM' => ['D' => ['id' => ['Name' => 'Current']]]];
		$this->db->set_object($current);
		$this->db->set_database_version(3);
		$restore = json_decode($execute('restore', $name), true, 512, JSON_THROW_ON_ERROR);
		$this->assertArrayHasKey('example/module', $restore['BackupModules']);
		$this->assertArrayHasKey('example/inactive', $restore['BackupModules']);
		$this->assertArrayNotHasKey('example/library', $restore['BackupModules']);
		$this->assertSame(3, $restore['BackupModules']['example/module']['expectedDatabaseVersion']);
		$this->assertSame('Wiederherstellung ist derzeit nicht verfuegbar.', $restore['BackupError']);
		$coreRestore = json_decode($execute('restore-core', $name), true, 512, JSON_THROW_ON_ERROR);
		$this->assertSame('Die Wiederherstellung des Core-Moduls ist nicht verfuegbar.', $coreRestore['BackupError']);
		$currentDb = new \SQLite3($this->tmp . '/data/example~module/data.db', SQLITE3_OPEN_READONLY);
		$this->assertSame(3, $currentDb->querySingle('PRAGMA user_version'));
		$this->assertSame('Current', $currentDb->querySingle("SELECT value FROM wp_data_att WHERE attribute_id = 'Name'"));
		$currentDb->close();
		$this->assertFileExists($this->backup->path('example/module', $name));
		file_put_contents($this->tmp . '/composer.json', '{"name":"example/module"}');
		$restoreWithoutVersion = json_decode($execute('restore', $name), true, 512, JSON_THROW_ON_ERROR);
		$this->assertSame(0, $restoreWithoutVersion['BackupModules']['example/module']['expectedDatabaseVersion']);
		$this->assertSame('Keine Berechtigung fuer Datenbank-Backups.', $execute('unauthorized', $name));
		$unknown = json_decode($execute('unknown', $name), true, 512, JSON_THROW_ON_ERROR);
		$this->assertSame('Ungueltiges Modul.', $unknown['BackupError']);
		$blocked = json_decode($execute('blocked', $name), true, 512, JSON_THROW_ON_ERROR);
		$this->assertStringContainsString('Modul wird gerade deaktiviert oder wiederhergestellt', $blocked['BackupError']);
		$logDb = new \SQLite3($this->tmp . '/log.db', SQLITE3_OPEN_READONLY);
		$log = $logDb->querySingle("SELECT value FROM wp_data_att WHERE type_id='LOG' AND attribute_id='Message' AND value LIKE '%Backup-Aktion create fuer example/module fehlgeschlagen%'");
		$this->assertIsString($log);
		$this->assertStringContainsString('Modul wird gerade deaktiviert oder wiederhergestellt', $log);
		$logDb->close();
		$this->assertCount(1, $this->backup->list('example/module'));
		$this->assertSame(file_get_contents($this->backup->path('example/module', $name)), $execute('download', $name));
		$execute('delete', $name);
		$this->assertSame([], $this->backup->list('example/module'));
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testTemplateDisplaysSizeAndDisabledRestore(): void {
		$container = new \fremeo\core\Container();
		$container->set('Filesystem', new Filesystem());
		$container->set('CData', $this->db, 'fremeo/core');
		$data = ['C' => $container, 'R' => ['BackupModules' => ['example/module' => [
			'active' => true, 'hasDatabase' => true, 'expectedDatabaseVersion' => 2, 'backups' => [[
				'name' => 'test.zip', 'date' => '20261228', 'version' => '1.0',
				'databaseVersion' => '0', 'size' => 12345,
			]],
		]]], 'MODULE' => ['D' => ['fremeo/core' => ['Active' => 1, 'INFO' => [
			'Type' => 'core', 'ModulDir' => dirname(__DIR__), 'DataDir' => $this->tmp,
		]]]]];
		$container->set('Template', new \fremeo\core\Template($container, $data));
		$smarty = new \Smarty();
		$smarty->addTemplateDir(dirname(__DIR__) . '/system/template');
		$smarty->setCompileDir($this->tmp . '/compiled');
		$smarty->setCacheDir($this->tmp . '/html-cache');
		$smarty->error_reporting = E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED;
		$policy = new \Smarty_Security($smarty);
		$policy->secure_dir = [$this->tmp, dirname(__DIR__) . '/system/template'];
		$smarty->enableSecurity($policy);
		$container->set('Smarty', $smarty);
		(new \fremeo\core\LanguageVariable($container, $data))->configure($smarty);
		$smarty->assign('D', $data);
		file_put_contents($this->tmp . '/base.tpl', '{block name="inner_body"}{/block}');
		$html = $smarty->fetch('extends:' . $this->tmp . '/base.tpl|admin__module.backup.tpl');
		$this->assertStringContainsString('example/module', $html);
		$this->assertStringContainsString('12345 bytes', $html);
		$this->assertStringContainsString('fa-triangle-exclamation', $html);
		$this->assertStringContainsString('value="download"', $html);
		$this->assertStringContainsString('value="delete"', $html);
		$this->assertStringContainsString('disabled', $html);
		$data['R']['BackupModules']['example/module']['type'] = 'module';
		$smarty->assign('D', $data);
		$html = $smarty->fetch('extends:' . $this->tmp . '/base.tpl|admin__module.backup.tpl');
		$this->assertStringContainsString('value="restore"', $html);
		$this->assertStringContainsString('name="R[BackupBeforeRestore]"', $html);
		$this->assertStringContainsString('value="yes"', $html);
		$this->assertStringContainsString('value="no"', $html);
		$data['R']['BackupModules']['example/module']['type'] = 'core';
		$smarty->assign('D', $data);
		$html = $smarty->fetch('extends:' . $this->tmp . '/base.tpl|admin__module.backup.tpl');
		$this->assertStringNotContainsString('value="restore"', $html);
		$data['R']['BackupModules']['example/module']['expectedDatabaseVersion'] = 0;
		$smarty->assign('D', $data);
		$this->assertStringNotContainsString('fa-triangle-exclamation', $smarty->fetch('extends:' . $this->tmp . '/base.tpl|admin__module.backup.tpl'));
		$data['R']['BackupModules']['example/module']['expectedDatabaseVersion'] = null;
		$smarty->assign('D', $data);
		$this->assertStringNotContainsString('fa-triangle-exclamation', $smarty->fetch('extends:' . $this->tmp . '/base.tpl|admin__module.backup.tpl'));
		unset($container['fremeo/core']['CData']);
	}
}
