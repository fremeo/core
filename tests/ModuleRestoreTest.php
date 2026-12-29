<?php
namespace fremeo\core\tests;

use fremeo\core\Backup;
use phploader\CData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class ModuleRestoreTest extends TestCase {
	private string $tmp;
	private string $name;

	protected function setUp(): void {
		$this->tmp = sys_get_temp_dir() . '/fremeo_restore_' . bin2hex(random_bytes(6));
		(new Filesystem())->mkdir([
			$this->tmp . '/data/example~module',
			$this->tmp . '/system/vendor/example/module/system/migration',
		]);
		file_put_contents($this->tmp . '/system/vendor/example/module/composer.json', '{"name":"example/module","type":"module","extra":{"db_compatible_version":0}}');
		file_put_contents($this->tmp . '/system/vendor/example/module/init.php', <<<'PHP'
<?php
$C['example/module']['CData']->registerPattern(['ITEM' => ['Name' => ['Type' => 'text']]]);
PHP);
		$db = new CData(['DB' => ['FILENAME' => $this->tmp . '/data/example~module/data.db']]);
		$db->registerPattern(['ITEM' => ['Name' => ['Type' => 'text']]]);
		$db->registerPattern(include dirname(__DIR__) . '/system/default/default.global.pattern.php');
		$data = ['ITEM' => ['D' => ['one' => ['Name' => 'Old']]]];
		$db->set_object($data);
		$this->name = (new Backup($this->tmp))->create('example/module', '1.0.0', $db);
		$data['ITEM']['D']['one']['Name'] = 'Current';
		$db->set_object($data);
		unset($db);
		$core = new CData(['DB' => ['FILENAME' => $this->tmp . '/core.db']]);
		$core->registerPattern(include dirname(__DIR__) . '/system/default/default.pattern.php');
		$status = ['MODULE' => ['D' => ['example/module' => ['Active' => 1]]]];
		$core->set_object($status);
	}

	protected function tearDown(): void {
		gc_collect_cycles();
		(new Filesystem())->remove($this->tmp);
	}

	private function runRestore(string $before = 'no', string $version = '1.1.0'): array {
		$script = <<<'PHP'
require $argv[1];
require $argv[2];
define('PROJECT_ROOT', $argv[3] . '/');
chdir(PROJECT_ROOT);
$C = new \fremeo\core\Container();
$core = new \phploader\CData(['DB' => ['FILENAME' => PROJECT_ROOT . 'core.db']]);
$core->registerPattern(include $argv[4] . '/system/default/default.pattern.php');
$C->set('CData', $core, 'fremeo/core');
$C->set('Logger', new class {
	function error($message, $context) { file_put_contents(PROJECT_ROOT . 'error.log', $context['error']); }
	function withName($name) { return $this; }
}, 'fremeo/core');
$C->set('Filesystem', new \Symfony\Component\Filesystem\Filesystem());
$C->set('Composer', new class($argv[7]) {
	function __construct(private string $version) {}
	function getInstalledPackages() { return ['example/module' => ['version' => $this->version]]; }
});
$globalPattern = include $argv[4] . '/system/default/default.global.pattern.php';
$Pattern = [];
$_restoreModule = 'example/module';
$D = ['C' => $C, 'MODULE' => ['D' => ['example/module' => ['INFO' => [
	'Type' => json_decode(file_get_contents(PROJECT_ROOT . 'system/vendor/example/module/composer.json'), true)['type'],
	'ModulDir' => PROJECT_ROOT . 'system/vendor/example/module'
]]]]];
$R = ['BackupName' => $argv[5], 'BackupBeforeRestore' => $argv[6]];
$_SESSION = [];
register_shutdown_function(function () { file_put_contents(PROJECT_ROOT . 'result.json', json_encode($_SESSION['BackupResult'] ?? null)); });
require $argv[4] . '/system/admin__module.restore.php';
PHP;
		$process = proc_open([PHP_BINARY, '-r', $script,
			(new \ReflectionClass(CData::class))->getFileName(), dirname(__DIR__, 3) . '/autoload.php',
			$this->tmp, dirname(__DIR__), $this->name, $before, $version], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		$this->assertIsResource($process);
		$output = stream_get_contents($pipes[1]);
		$error = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$this->assertSame(0, proc_close($process), $output . $error);
		return json_decode(file_get_contents($this->tmp . '/result.json'), true, 512, JSON_THROW_ON_ERROR);
	}

	private function state(): array {
		$core = new CData(['DB' => ['FILENAME' => $this->tmp . '/core.db']]);
		$core->registerPattern(include dirname(__DIR__) . '/system/default/default.pattern.php');
		$filter = ['MODULE' => []];
		$core->get_object($read, $filter);
		$sql = new \SQLite3($this->tmp . '/data/example~module/data.db', SQLITE3_OPEN_READONLY);
		try {
			return [(int)$read['MODULE']['D']['example/module']['Active'],
				$sql->querySingle("SELECT value FROM wp_data_att WHERE attribute_id = 'Name'")];
		} finally {
			$sql->close();
		}
	}

	public function testRestoreCreatesBackupAndReactivatesModule(): void {
		(new Filesystem())->mkdir($this->tmp . '/data_c/example~module');
		file_put_contents($this->tmp . '/data_c/example~module/stale.txt', 'stale');
		$result = $this->runRestore('yes');
		$this->assertTrue($result['success'], $result['message']);
		$this->assertSame([1, 'Old'], $this->state());
		$this->assertFileDoesNotExist($this->tmp . '/data_c/example~module/stale.txt');
		$this->assertCount(2, (new Backup($this->tmp))->list('example/module'));
	}

	public function testMissingChoiceFailsWithoutChangingState(): void {
		$result = $this->runRestore('');
		$this->assertFalse($result['success']);
		$this->assertSame([1, 'Current'], $this->state());
	}

	public function testFailedPreBackupDoesNotChangeDataOrStatus(): void {
		$result = $this->runRestore('yes', '');
		$this->assertFalse($result['success']);
		$this->assertStringContainsString('Modulversion', $result['message']);
		$this->assertSame([1, 'Current'], $this->state());
	}

	public function testTemplateDatabaseCanBeRestored(): void {
		file_put_contents($this->tmp . '/system/vendor/example/module/composer.json', '{"name":"example/module","type":"template","extra":{"db_compatible_version":0}}');
		$result = $this->runRestore();
		$this->assertTrue($result['success'], $result['message']);
		$this->assertSame([1, 'Old'], $this->state());
	}

	public function testFailedReactivationKeepsModuleDisabledAndReportsError(): void {
		$sql = new \SQLite3($this->tmp . '/core.db');
		$sql->enableExceptions(true);
		$sql->exec("CREATE TRIGGER reject_reactivation BEFORE INSERT ON wp_data_att WHEN NEW.type_id='MODULE' AND NEW.id='example/module' AND NEW.attribute_id='Active' AND NEW.value='1' BEGIN SELECT RAISE(FAIL, 'reactivation failed'); END");
		$sql->close();
		$result = $this->runRestore();
		$this->assertFalse($result['success']);
		$this->assertStringContainsString('reactivation failed', $result['message']);
		$this->assertSame([0, 'Old'], $this->state());
	}

	public function testFailedMigrationDisablesModuleAndRestoreCanBeRepeated(): void {
		$file = $this->tmp . '/system/vendor/example/module/system/migration/20260101000000_test.php';
		file_put_contents($file, '<?php return new class { function up() { throw new \RuntimeException("test failure"); } };');
		$result = $this->runRestore();
		$this->assertFalse($result['success']);
		$this->assertStringContainsString('test failure', $result['message']);
		$this->assertStringContainsString('test failure', file_get_contents($this->tmp . '/error.log'));
		$this->assertSame([0, 'Old'], $this->state());
		file_put_contents($file, '<?php return new class { function up() {} };');
		$result = $this->runRestore();
		$this->assertTrue($result['success'], $result['message']);
		$this->assertSame([0, 'Old'], $this->state());
	}

	public function testBootstrapRequiresPageRightBeforeRestoring(): void {
		(new Filesystem())->mkdir($this->tmp . '/data/fremeo~core');
		$core = new CData(['DB' => ['FILENAME' => $this->tmp . '/data/fremeo~core/data.db', 'FILENAME_C' => $this->tmp . '/data_c/fremeo~core/data.db']]);
		$core->registerPattern(include dirname(__DIR__) . '/system/default/default.pattern.php');
		$data = [
			'SETTING' => ['D' => ['security_enable_hash_input_names' => ['Value' => 0]]],
			'MODULE' => ['D' => ['example/module' => ['Active' => 1]]],
			'USER' => ['D' => ['admin' => ['Active' => 1, 'GROUP' => ['D' => ['admins' => ['Active' => 1]]]]]],
			'USER_GROUP' => ['D' => ['admins' => ['Active' => 1, 'PAGE' => ['D' => []]]]],
		];
		$core->set_object($data);
		unset($core);
		$script = <<<'PHP'
define('PROJECT_ROOT', $argv[1] . '/');
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
session_name('fremeo');
session_start();
$_SESSION['UserId'] = 'admin';
$_REQUEST['R'] = ['Page' => 'admin__module.backup', 'ModuleId' => 'fremeo/core', 'ACTION' => 'restore',
	'BackupModule' => 'example/module', 'BackupName' => $argv[2], 'BackupBeforeRestore' => 'no'];
register_shutdown_function(function () { file_put_contents(PROJECT_ROOT . 'bootstrap-result.json', json_encode($_SESSION['BackupResult'] ?? null)); });
require $argv[3] . '/init.php';
PHP;
		$run = function () use ($script): mixed {
			$process = proc_open([PHP_BINARY, '-r', $script, $this->tmp, $this->name, dirname(__DIR__)],
				[1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 5));
			$this->assertIsResource($process);
			$output = stream_get_contents($pipes[1]);
			$error = stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);
			$this->assertSame(0, proc_close($process), $output . $error);
			return json_decode(file_get_contents($this->tmp . '/bootstrap-result.json'), true, 512, JSON_THROW_ON_ERROR);
		};
		$this->assertNull($run());
		$this->assertSame([1, 'Current'], $this->state());
		$core = new CData(['DB' => ['FILENAME' => $this->tmp . '/data/fremeo~core/data.db', 'FILENAME_C' => $this->tmp . '/data_c/fremeo~core/data.db']]);
		$core->registerPattern(include dirname(__DIR__) . '/system/default/default.pattern.php');
		$rights = ['USER_GROUP' => ['D' => ['admins' => ['PAGE' => ['D' => ['admin__module.backup' => ['Active' => 1]]]]]]];
		$core->set_object($rights);
		unset($core);
		$result = $run();
		$this->assertTrue($result['success'], $result['message'] ?? 'Keine Restore-Antwort.');
		$this->assertSame([1, 'Old'], $this->state());
	}
}
