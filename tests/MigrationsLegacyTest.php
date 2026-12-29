<?php
namespace fremeo\core\tests;

use fremeo\core\Container;
use fremeo\core\Migrations;
use phploader\CData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class MigrationsLegacyTest extends TestCase {
	private string $tmp;
	private string $cwd;
	private CData $db;
	private array $data;

	protected function setUp(): void {
		$this->cwd = getcwd();
		$this->tmp = sys_get_temp_dir() . '/fremeo_migration_' . bin2hex(random_bytes(6));
		$directory = $this->tmp . '/system/vendor/test/module/system/migration';
		(new Filesystem())->mkdir($directory);
		file_put_contents($directory . '/20260219000000_0.0.2_update.php',
			'<?php return new class { function up() { $GLOBALS["migration_runs"]++; } };');
		$this->db = new CData(['DB' => ['FILENAME' => $this->tmp . '/data.db']]);
		$this->db->registerPattern(include __DIR__ . '/../system/default/default.global.pattern.php');
		$container = new Container();
		$container->set('CData', $this->db, 'test/module');
		$this->data = ['C' => $container];
		$GLOBALS['migration_runs'] = 0;
		chdir($this->tmp);
	}

	protected function tearDown(): void {
		chdir($this->cwd);
		unset($this->data, $this->db, $GLOBALS['migration_runs']);
		gc_collect_cycles();
		(new Filesystem())->remove($this->tmp);
	}

	public function testLegacyTimestampRecordPreventsReexecution(): void {
		$record = ['MIGRATION' => ['D' => [
			'20260219000000' => ['File' => '20260219000000_0.0.2_update.php', 'Timestamp' => time()],
		]]];
		$this->db->set_object($record);
		$migrations = new Migrations('test/module', $this->data);
		$this->assertFalse($migrations->runMigrationUp('20260219000000_0.0.2_update'));
		$this->assertSame(0, $GLOBALS['migration_runs']);
	}

	public function testDifferentLegacyFileDoesNotSuppressMigration(): void {
		$record = ['MIGRATION' => ['D' => [
			'20260219000000' => ['File' => '20260219000000_other.php', 'Timestamp' => time()],
		]]];
		$this->db->set_object($record);
		$migrations = new Migrations('test/module', $this->data);
		$this->assertTrue($migrations->runMigrationUp('20260219000000_0.0.2_update'));
		$this->assertFalse($migrations->runMigrationUp('20260219000000_0.0.2_update'));
		$this->assertSame(1, $GLOBALS['migration_runs']);
	}

	public function testLegacyFileWithoutExtensionIsRecognized(): void {
		$record = ['MIGRATION' => ['D' => [
			'20260219000000' => ['File' => '20260219000000_0.0.2_update', 'Timestamp' => time()],
		]]];
		$this->db->set_object($record);
		$migrations = new Migrations('test/module', $this->data);
		$this->assertFalse($migrations->runMigrationUp('20260219000000_0.0.2_update'));
		$this->assertSame(0, $GLOBALS['migration_runs']);
	}

	public function testFullMigrationNameDoesNotExecuteLongerMatchingPrefix(): void {
		$directory = $this->tmp . '/system/vendor/test/module/system/migration';
		file_put_contents($directory . '/20260219000000_0.0.2_update-extra.php',
			'<?php return new class { function up() { $GLOBALS["migration_runs"] += 100; } };');
		$migrations = new Migrations('test/module', $this->data);
		$this->assertSame('20260219000000_0.0.2_update-extra.php', $migrations->findMigrationFile('20260219000000'));
		$this->assertTrue($migrations->runMigrationUp('20260219000000_0.0.2_update'));
		$this->assertSame(1, $GLOBALS['migration_runs']);
		$this->assertTrue($migrations->runMigrationUp('20260219000000_0.0.2_update-extra'));
		$this->assertSame(101, $GLOBALS['migration_runs']);
	}

	public function testRunPendingExecutesOnceAndAcceptsRecordedMigrations(): void {
		$migrations = new Migrations('test/module', $this->data);
		$this->assertSame(['20260219000000_0.0.2_update'], $migrations->runPending());
		$this->assertSame([], $migrations->runPending());
		$this->assertSame(1, $GLOBALS['migration_runs']);
	}

	public function testRunMigrationDownRollsBackAndRemovesRecord(): void {
		$directory = $this->tmp . '/system/vendor/test/module/system/migration';
		file_put_contents($directory . '/20260221000000_down.php',
			'<?php return new class { function up() { $GLOBALS["migration_runs"]++; } function down() { $GLOBALS["migration_runs"] -= 1; } };');
		$migrations = new Migrations('test/module', $this->data);
		$this->assertTrue($migrations->runMigrationUp('20260221000000_down'));
		$this->assertSame(1, $GLOBALS['migration_runs']);
		$this->assertTrue($migrations->runMigrationDown('20260221000000_down'));
		$this->assertSame(0, $GLOBALS['migration_runs']);
		$this->assertFalse($migrations->runMigrationDown('20260221000000_down'));
	}

	public function testRunPendingReportsMissingUpMethod(): void {
		$directory = $this->tmp . '/system/vendor/test/module/system/migration';
		file_put_contents($directory . '/20260220000000_incomplete.php', '<?php return new class {};');
		$migrations = new Migrations('test/module', $this->data);
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('20260220000000_incomplete');
		$migrations->runPending();
	}

	public function testRestoredMigrationRecordsDeterminePendingMigrations(): void {
		$backup = new \fremeo\core\Backup($this->tmp);
		file_put_contents($this->tmp . '/composer.json', '{"name":"test/module","type":"module","extra":{"db_compatible_version":0}}');
		$name = $backup->create('test/module', '1.0.0', $this->db);
		$migrations = new Migrations('test/module', $this->data);
		$this->assertCount(1, $migrations->runPending());
		$this->assertSame(1, $GLOBALS['migration_runs']);

		$backup->restore('test/module', $name, $this->tmp, $this->db);
		$this->assertCount(1, $migrations->runPending());
		$this->assertSame(2, $GLOBALS['migration_runs']);
		$this->assertSame([], $migrations->runPending());
	}

	public function testRunPendingPropagatesMigrationFailureAfterRestore(): void {
		$backup = new \fremeo\core\Backup($this->tmp);
		file_put_contents($this->tmp . '/composer.json', '{"name":"test/module","type":"module","extra":{"db_compatible_version":0}}');
		$name = $backup->create('test/module', '1.0.0', $this->db);
		$directory = $this->tmp . '/system/vendor/test/module/system/migration';
		file_put_contents($directory . '/20260220000000_failure.php',
			'<?php return new class { function up() { throw new \RuntimeException("migration failed"); } };');
		$backup->restore('test/module', $name, $this->tmp, $this->db);
		$migrations = new Migrations('test/module', $this->data);
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('migration failed');
		$migrations->runPending();
	}
}
