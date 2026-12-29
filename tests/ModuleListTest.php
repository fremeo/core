<?php
namespace fremeo\core\tests;

use fremeo\core\Container;
use fremeo\core\Security;
use phploader\CData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class ModuleListTest extends TestCase {
	private string $tmp;
	private CData $db;
	private Container $C;
	private array $modules;
	private array $server;

	protected function setUp(): void {
		$this->server = $_SERVER;
		$this->tmp = sys_get_temp_dir() . '/fremeo_modules_' . bin2hex(random_bytes(8));
		mkdir($this->tmp);
		$this->db = new CData(['DB' => ['FILENAME' => "{$this->tmp}/data.db", 'FILENAME_C' => "{$this->tmp}/cache.db"]]);
		$this->db->registerPattern(include __DIR__ . '/../system/default/default.pattern.php');
		$this->C = new Container();
		$this->C->set('CData', $this->db, 'fremeo/core');
		$this->C->set('Logger', new class {
			public array $warnings = [];
			public array $errors = [];
			function warning(string $message, array $context = []): void { $this->warnings[] = [$message, $context]; }
			function error(string $message, array $context = []): void { $this->errors[] = [$message, $context]; }
		}, 'fremeo/core');
		$this->C->set('Security', new Security());
		$this->C->set('LanguageVariable', new class {
			public int $clears = 0;
			function clearCache(): void { $this->clears++; }
		});
		$this->modules = [];
		$packages = [];
		foreach (['fremeo/core' => 'core', 'fremeo/frontend' => 'template', 'fremeo/shop' => 'module', 'vendor/library' => 'library'] as $id => $type) {
			$this->modules[$id] = ['INFO' => ['Type' => $type]];
			$packages[$id] = ['type' => 'library', 'version' => '1.0', 'version_latest' => '1.0', 'description' => $id, 'url' => '', 'size' => 1, 'size_cache' => 0, 'size_data' => 0];
		}
		$this->C->set('Composer', new class($packages) {
			public array $commands = [];
			public bool $available = true;
			function isAvailable() { return $this->available; }
			function __construct(private array $packages) {}
			function getInstalledPackages() { return $this->packages; }
			function run($command) {
				$this->commands[] = $command;
				return ['success' => true, 'output' => $command];
			}
		});
		$this->C->set('CCache', new class($packages) {
			function __construct(private array $packages) {}
			function get_cache($id) { return [$id => ['Data' => serialize($this->packages[$id])]]; }
			function flush($filter) {}
		});
	}

	protected function tearDown(): void {
		$_SERVER = $this->server;
		unset($this->C['fremeo/core']['CData']);
		unset($this->C, $this->db);
		gc_collect_cycles();
		(new Filesystem())->remove($this->tmp);
	}

	private function page(array $R = [], string $method = 'POST', array $input = []): array {
		$_SERVER['REQUEST_METHOD'] = $method;
		$C = $this->C;
		$D = ['C' => $C, 'MODULE' => ['D' => $this->modules], 'R' => &$R] + $input;
		$F = [];
		include __DIR__ . '/../system/admin__module.list.php';
		return $D;
	}

	private function bulk(string $action, array $selected, string $method = 'POST'): array {
		return $this->page(['ACTION' => 'save'], $method, ['_MODULE_ACTION' => $action, '_MODULE_SELECTED' => $selected]);
	}

	public function testMissingSetupBlocksComposerActionsButNotModuleActivation(): void {
		$this->C['Composer']->available = false;
		$data = $this->page([], 'GET');
		$this->assertFalse($data['R']['ComposerAvailable']);
		$this->assertCount(3, $data['R']['ModuleTabs']['active']['Items']);
		foreach (['update-all', 'update-module', 'reinstall-module', 'uninstall-module'] as $action) {
			$data = $this->page(['ACTION' => $action, 'Module' => ['Id' => 'fremeo/shop']]);
			$this->assertFalse($data['R']['ComposerOutput']['success']);
		}
		foreach (['update', 'reinstall', 'uninstall'] as $action) {
			$data = $this->bulk($action, ['fremeo/shop' => '1']);
			$this->assertFalse($data['R']['ComposerOutput']['success']);
		}
		$this->assertSame([], $this->C['Composer']->commands);
		$data = $this->bulk('deactivate', ['fremeo/shop' => '1']);
		$this->assertTrue($data['R']['ComposerOutput']['success']);
		$this->assertSame(1, $this->C['LanguageVariable']->clears);
	}

	private function states(): array {
		$f['MODULE'] = [];
		$this->db->get_object($data, $f);
		return $data['MODULE']['D'] ?? [];
	}

	public function testConvertingL1CacheWarningToExceptionDoesNotRollBackStatus(): void {
		$seed['MODULE']['D']['fremeo/shop']['Active'] = 1;
		$this->db->set_object($seed);
		$this->assertEquals(1, $this->states()['fremeo/shop']['Active']);
		$sql = new \SQLite3("{$this->tmp}/data.db");
		$sql->enableExceptions(true);
		try {
			$sql->exec("CREATE TRIGGER reject_l1 BEFORE INSERT ON wp_data_cache WHEN NEW.type_id='MODULE' BEGIN SELECT RAISE(FAIL, 'test l1 failure'); END");
			$error = null;
			set_error_handler(static function (int $severity, string $message): never {
				throw new \ErrorException($message, 0, $severity);
			});
			try {
				$change['MODULE']['D']['fremeo/shop']['Active'] = 0;
				$this->db->set_object($change);
			} catch (\ErrorException $e) {
				$error = $e->getMessage();
			} finally {
				restore_error_handler();
			}
			$this->assertNotNull($error);
			$this->assertStringContainsString('test l1 failure', $error);
			$this->assertSame('0', $sql->querySingle("SELECT value FROM wp_data_att WHERE type_id='MODULE' AND id='fremeo/shop' AND attribute_id='Active'"));
			$l1 = json_decode($sql->querySingle("SELECT data FROM wp_data_cache WHERE type_id='MODULE' AND id='fremeo/shop'"), true, 512, JSON_THROW_ON_ERROR);
			$this->assertEquals(1, $l1['Active']);
			$this->assertEquals(1, $this->states()['fremeo/shop']['Active']);
		} finally {
			$sql->close();
		}
	}

	public function testL2InvalidationWarningCanLeaveStatusReadStale(): void {
		$seed['MODULE']['D']['fremeo/shop']['Active'] = 1;
		$this->db->set_object($seed);
		$this->assertEquals(1, $this->states()['fremeo/shop']['Active']);
		$cache = new \SQLite3("{$this->tmp}/cache.db.cache");
		$sql = new \SQLite3("{$this->tmp}/data.db", SQLITE3_OPEN_READONLY);
		$cache->enableExceptions(true);
		try {
			$cache->exec("CREATE TRIGGER reject_l2 BEFORE DELETE ON wp_cache WHEN OLD.tag LIKE 'MODULE/%' BEGIN SELECT RAISE(FAIL, 'test l2 failure'); END");
			$warnings = [];
			set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
				$warnings[] = $message;
				return true;
			});
			try {
				$change['MODULE']['D']['fremeo/shop']['Active'] = 0;
				$this->db->set_object($change);
			} finally {
				restore_error_handler();
			}
			$this->assertCount(1, $warnings);
			$this->assertStringContainsString('test l2 failure', $warnings[0]);
			$this->assertSame('0', $sql->querySingle("SELECT value FROM wp_data_att WHERE type_id='MODULE' AND id='fremeo/shop' AND attribute_id='Active'"));
			$l1 = json_decode($sql->querySingle("SELECT data FROM wp_data_cache WHERE type_id='MODULE' AND id='fremeo/shop'"), true, 512, JSON_THROW_ON_ERROR);
			$this->assertEquals(0, $l1['Active']);
			$this->assertEquals(1, $this->states()['fremeo/shop']['Active']);
		} finally {
			$cache->close();
			$sql->close();
		}
	}

	public function testSelectedModuleFlagsPersistAndTabsUseLocalTypes(): void {
		$initial = $this->page([], 'GET');
		$this->assertCount(3, $initial['R']['ModuleTabs']['active']['Items']);
		$this->assertSame(['vendor/library'], array_keys($initial['R']['ModuleTabs']['libraries']['Items']));
		$data = $this->bulk('deactivate', ['fremeo/shop' => '1', 'fremeo/frontend' => '1', 'fremeo/core' => '0']);
		$this->assertTrue($data['R']['ComposerOutput']['success']);
		$this->assertCount(2, $this->states());
		$this->assertEquals(0, $this->states()['fremeo/shop']['Active']);
		$this->assertCount(2, $data['R']['ModuleTabs']['inactive']['Items']);
		$this->assertSame(['fremeo/core'], array_keys($data['R']['ModuleTabs']['active']['Items']));
		$this->bulk('activate', ['fremeo/shop' => '1']);
		$this->assertEquals(1, $this->states()['fremeo/shop']['Active']);
		$this->assertEquals(0, $this->states()['fremeo/frontend']['Active']);
		$this->assertSame([], $this->C['Composer']->commands);
	}

	public function testStatusActionsRejectBlockedModulesWithoutChangingAnySelection(): void {
		$this->modules['fremeo/shop']['AccessBlocked'] = true;
		foreach (['activate', 'deactivate'] as $action) {
			$result = $this->bulk($action, ['fremeo/shop' => '1', 'fremeo/frontend' => '1']);
			$this->assertFalse($result['R']['ComposerOutput']['success']);
			$this->assertStringContainsString('fremeo/shop', $result['R']['ComposerOutput']['output']);
			$this->assertSame([], $this->states());
		}
		$this->assertCount(2, $this->C['fremeo/core']['Logger']->warnings);
	}

	public function testComposerActionsRejectModulesLockedForRestore(): void {
		$this->modules['fremeo/shop']['AccessBlocked'] = true;
		foreach (['update', 'reinstall', 'uninstall'] as $action) {
			$result = $this->bulk($action, ['fremeo/shop' => '1']);
			$this->assertFalse($result['R']['ComposerOutput']['success']);
		}
		foreach (['update-module', 'reinstall-module', 'remove-module', 'uninstall-module', 'update-all'] as $action) {
			$result = $this->page(['ACTION' => $action, 'Module' => ['Id' => 'fremeo/shop']]);
			$this->assertFalse($result['R']['ComposerOutput']['success']);
		}
		$this->assertSame([], $this->C['Composer']->commands);
	}

	public function testStatusWriteWarningIsNotReportedAsSuccess(): void {
		$seed['MODULE']['D']['fremeo/shop']['Active'] = 1;
		$this->db->set_object($seed);
		$sql = new \SQLite3("{$this->tmp}/data.db");
		$sql->enableExceptions(true);
		try {
			$sql->exec("CREATE TRIGGER reject_status BEFORE INSERT ON wp_data_att WHEN NEW.type_id='MODULE' AND NEW.id='fremeo/shop' AND NEW.attribute_id='Active' BEGIN SELECT RAISE(FAIL, 'test status failure'); END");
			$result = $this->bulk('deactivate', ['fremeo/shop' => '1']);
			$this->assertFalse($result['R']['ComposerOutput']['success']);
			$this->assertStringContainsString('test status failure', $result['R']['ComposerOutput']['output']);
			$this->assertStringContainsString('teilweise', $result['R']['ComposerOutput']['output']);
			$this->assertSame('1', $sql->querySingle("SELECT value FROM wp_data_att WHERE type_id='MODULE' AND id='fremeo/shop' AND attribute_id='Active'"));
			$this->assertCount(1, $this->C['fremeo/core']['Logger']->errors);
			$this->assertStringContainsString('test status failure', $this->C['fremeo/core']['Logger']->errors[0][1]['error']);
		} finally {
			$sql->close();
		}
	}

	public function testPartialBulkStatusWriteIsReportedAsFailure(): void {
		$seed['MODULE']['D'] = ['fremeo/frontend' => ['Active' => 1], 'fremeo/shop' => ['Active' => 1]];
		$this->db->set_object($seed);
		$sql = new \SQLite3("{$this->tmp}/data.db");
		$sql->enableExceptions(true);
		try {
			$sql->exec("CREATE TRIGGER reject_second_status BEFORE INSERT ON wp_data_att WHEN NEW.type_id='MODULE' AND NEW.id='fremeo/shop' AND NEW.attribute_id='Active' BEGIN SELECT RAISE(FAIL, 'test second failure'); END");
			$result = $this->bulk('deactivate', ['fremeo/frontend' => '1', 'fremeo/shop' => '1']);
			$this->assertFalse($result['R']['ComposerOutput']['success']);
			$this->assertStringContainsString('teilweise', $result['R']['ComposerOutput']['output']);
			$this->assertSame('0', $sql->querySingle("SELECT value FROM wp_data_att WHERE type_id='MODULE' AND id='fremeo/frontend' AND attribute_id='Active'"));
			$this->assertSame('1', $sql->querySingle("SELECT value FROM wp_data_att WHERE type_id='MODULE' AND id='fremeo/shop' AND attribute_id='Active'"));
			$this->assertCount(1, $this->C['fremeo/core']['Logger']->errors);
		} finally {
			$sql->close();
		}
	}

	public function testInvalidSelectionsAndGetNeverChangeState(): void {
		foreach ([
			['Action' => 'deactivate', 'Selected' => ['vendor/library' => '1', 'fremeo/shop' => '1']],
			['Action' => 'activate', 'Selected' => ['unknown/module' => '1']],
			['Action' => 'activate', 'Selected' => []],
			['Action' => 'uninstall', 'Selected' => ['fremeo/core' => '1']],
			['Action' => 'deactivate', 'Selected' => ['fremeo/core' => '1']],
			['Action' => '', 'Selected' => ['fremeo/shop' => '1']],
		] as $request) {
			$data = $this->bulk($request['Action'], $request['Selected']);
			$this->assertFalse($data['R']['ComposerOutput']['success']);
			$this->assertSame([], $this->states());
		}
		$this->bulk('deactivate', ['fremeo/shop' => '1'], 'GET');
		$this->assertSame([], $this->states());
		$this->assertSame([], $this->C['Composer']->commands);
	}

	public function testBulkComposerCommandsUseOnlyValidatedPackages(): void {
		foreach (['update' => 'update', 'reinstall' => 'reinstall', 'uninstall' => 'remove'] as $action => $command) {
			$data = $this->bulk($action, ['fremeo/shop' => '1', 'fremeo/frontend' => '1']);
			$this->assertTrue($data['R']['ComposerOutput']['success']);
			$this->assertSame($command . ' ' . escapeshellarg('fremeo/shop') . ' ' . escapeshellarg('fremeo/frontend') . ($action === 'update' ? ' --with-dependencies' : ''), end($this->C['Composer']->commands));
		}
		$this->assertSame([], $this->states());
	}

	public function testUpdateSearchRefreshesPackageCacheWithoutReadingOrFlushingIt(): void {
		$cache = new class(['DB' => ['FILENAME' => "{$this->tmp}/packages.db"]]) extends \phploader\CCache {
			public array $reads = [];
			public array $flushes = [];
			function get_cache($id) {
				$this->reads[] = $id;
				return parent::get_cache($id);
			}
			function flush($filter = null) {
				$this->flushes[] = $filter;
				parent::flush($filter);
			}
		};
		foreach ($this->C['Composer']->getInstalledPackages() as $id => $package) {
			$cache->set_cache([$id => ['Tag' => 'Package', 'Data' => serialize($package)]]);
		}
		$cache->set_cache(['store' => ['Tag' => 'Packagist', 'Data' => 'unveraendert']]);
		$this->C->set('CCache', $cache);
		$packagist = new class {
			public array $calls = [];
			function getProject($id) {
				$this->calls[] = $id;
				return ['versions' => [], 'version_latest' => $id === 'fremeo/frontend' ? null : '2.0',
					'description' => 'aktuell', 'url' => '', 'type' => ''];
			}
		};
		$this->C->set('Packagist', $packagist);
		$this->C['Composer']->available = false;
		$this->page(['ACTION' => 'search-updates'], 'GET');
		$this->assertSame([], $packagist->calls);
		$cache->reads = [];

		$data = $this->page(['ACTION' => 'search-updates']);
		$this->assertSame(array_keys($this->modules), $packagist->calls);
		$this->assertSame([], $cache->reads);
		$this->assertSame([], $cache->flushes);
		$this->assertSame([], $this->C['Composer']->commands);
		$this->assertSame(['fremeo/frontend'], $data['R']['UpdateSearchUnavailable']);
		$this->assertSame('2.0', $data['R']['Module']['D']['fremeo/shop']['version_latest']);
		$this->assertSame('2.0', unserialize($cache->get_cache('fremeo/shop')['fremeo/shop']['Data'])['version_latest']);
		$this->assertSame('1.0', unserialize($cache->get_cache('fremeo/frontend')['fremeo/frontend']['Data'])['version_latest']);
		$this->assertSame('unveraendert', $cache->get_cache('store')['store']['Data']);
		$this->assertSame([], $this->states());
		unset($this->C['CCache']);
	}

	public function testUpdateSearchReportsCacheWriteFailure(): void {
		$this->C->set('CCache', new class {
			function set_cache($data) { return false; }
		});
		$this->C->set('Packagist', new class {
			function getProject($id) {
				return ['versions' => [], 'version_latest' => '2.0', 'description' => '', 'url' => '', 'type' => ''];
			}
		});
		$data = $this->page(['ACTION' => 'search-updates']);
		$this->assertSame(array_keys($this->modules), $data['R']['UpdateSearchCacheFailed']);
		$this->assertSame('2.0', $data['R']['Module']['D']['fremeo/shop']['version_latest']);
		$this->assertSame([], $this->C['Composer']->commands);
	}

	public function testClearCacheOnlyRemovesSelectedModuleFolders(): void {
		if (!defined('PROJECT_ROOT')) define('PROJECT_ROOT', dirname(__DIR__, 5) . '/');
		$fs = new Filesystem();
		foreach (['fremeo~shop', 'fremeo~frontend', 'public/theme'] as $folder) {
			$fs->dumpFile("{$this->tmp}/data_c/$folder/keep.txt", 'cache');
		}
		$this->C->set('Filesystem', new class($this->tmp) {
			public array $paths = [];
			function __construct(private string $tmp) {}
			function remove(string $path): void {
				$this->paths[] = $path;
				(new Filesystem())->remove($this->tmp . '/data_c/' . basename($path));
			}
		});
		$result = $this->bulk('clear-cache', ['fremeo/shop' => '1']);
		$this->assertTrue($result['R']['ComposerOutput']['success']);
		$this->assertSame(1, $this->C['LanguageVariable']->clears);
		$this->assertSame([PROJECT_ROOT . 'data_c/fremeo~shop'], $this->C['Filesystem']->paths);
		$this->assertDirectoryDoesNotExist("{$this->tmp}/data_c/fremeo~shop");
		$this->assertFileExists("{$this->tmp}/data_c/fremeo~frontend/keep.txt");
		$this->assertFileExists("{$this->tmp}/data_c/public/theme/keep.txt");
		$this->assertSame([], $this->C['Composer']->commands);
		$this->assertSame([], $this->states());
		$this->assertTrue($this->bulk('clear-cache', ['fremeo/shop' => '1'])['R']['ComposerOutput']['success']);
		$this->assertFalse($this->bulk('clear-cache', ['vendor/library' => '1'])['R']['ComposerOutput']['success']);
		unset($this->C['Filesystem']);
		$this->C->set('Filesystem', new class {
			function remove(string $path): void { throw new \Symfony\Component\Filesystem\Exception\IOException('Datei ist gesperrt.', 0, null, $path); }
		});
		$error = $this->bulk('clear-cache', ['fremeo/shop' => '1']);
		$this->assertFalse($error['R']['ComposerOutput']['success']);
		$this->assertStringContainsString('Datei ist gesperrt.', $error['R']['ComposerOutput']['output']);
	}

	public function testClearCacheSkipsExclusivelyBlockedModules(): void {
		if (!defined('PROJECT_ROOT')) define('PROJECT_ROOT', dirname(__DIR__, 5) . '/');
		$fs = new Filesystem();
		$fs->dumpFile("{$this->tmp}/data_c/fremeo~shop/keep.txt", 'cache');
		$fs->dumpFile("{$this->tmp}/data_c/fremeo~frontend/keep.txt", 'cache');
		$this->modules['fremeo/shop']['AccessBlocked'] = true;
		$this->C->set('Filesystem', new class($this->tmp) {
			public array $paths = [];
			function __construct(private string $tmp) {}
			function remove(string $path): void {
				$this->paths[] = $path;
				(new Filesystem())->remove($this->tmp . '/data_c/' . basename($path));
			}
		});
		$result = $this->bulk('clear-cache', ['fremeo/shop' => '1', 'fremeo/frontend' => '1']);
		$this->assertFalse($result['R']['ComposerOutput']['success']);
		$this->assertStringContainsString('fremeo/shop', $result['R']['ComposerOutput']['output']);
		$this->assertStringContainsString('fremeo/frontend', $result['R']['ComposerOutput']['output']);
		$this->assertFileExists("{$this->tmp}/data_c/fremeo~shop/keep.txt");
		$this->assertDirectoryDoesNotExist("{$this->tmp}/data_c/fremeo~frontend");
		$this->assertSame([PROJECT_ROOT . 'data_c/fremeo~frontend'], $this->C['Filesystem']->paths);
		$this->assertCount(1, $this->C['fremeo/core']['Logger']->warnings);
	}

	public function testRealInitializationSkipsInactiveModulesAndTemplateDescendants(): void {
		$root = "{$this->tmp}/runtime";
		$fs = new Filesystem();
		foreach (['core' => 'core', 'frontend' => 'template', 'frontend__child' => 'template', 'shop' => 'module', 'page' => 'module'] as $name => $type) {
			$dir = "$root/system/vendor/test/$name";
			$meta = ['type' => $type];
			if ($name === 'frontend__child') {
				$meta['extra']['module-parent'] = 'test/frontend';
				$meta['require']['test/frontend'] = '*';
			}
			$fs->dumpFile("$dir/composer.json", json_encode($meta));
			$fs->dumpFile("$dir/init.php", '<?php $GLOBALS["loaded"][] = ' . var_export($name, true) . ';');
			$fs->dumpFile("$dir/cli.php", '<?php $GLOBALS["cliLoaded"][] = ' . var_export($name, true) . ';');
		}
		$fs->mkdir("$root/data/fremeo~core");
		$db = new CData(['DB' => ['FILENAME' => "$root/data/fremeo~core/data.db", 'FILENAME_C' => "$root/seed.db"]]);
		$db->registerPattern(include __DIR__ . '/../system/default/default.pattern.php');
		$update['MODULE']['D'] = ['test/core' => ['Active' => 0], 'test/shop' => ['Active' => 0], 'test/frontend' => ['Active' => 0]];
		$db->set_object($update);
		unset($db);
		$script = '<?php define("PROJECT_ROOT", ' . var_export("$root/", true) . '); $_SERVER["SCRIPT_NAME"]="/index.php"; require '
			. var_export(realpath(__DIR__ . '/../init.php'), true)
			. '; echo json_encode([$GLOBALS["loaded"], $GLOBALS["cliLoaded"], isset($C["test/shop"]["CData"]), $D["MODULE"]["D"]["test/core"]["Active"], $D["MODULE"]["D"]["test/shop"]["AccessBlocked"], $D["MODULE"]["D"]["test/frontend"]["AccessBlocked"]]);';
		$fs->dumpFile("$root/check.php", $script);
		$process = proc_open([PHP_BINARY, "$root/check.php"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 5));
		$this->assertIsResource($process);
		$output = stream_get_contents($pipes[1]);
		$error = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$this->assertSame(0, proc_close($process), $error);
		$this->assertSame([['page'], ['core', 'page'], false, 1, false, false], json_decode($output, true), $output . $error);

		$db = new CData(['DB' => ['FILENAME' => "$root/data/fremeo~core/data.db", 'FILENAME_C' => "$root/seed.db"]]);
		$db->registerPattern(include __DIR__ . '/../system/default/default.pattern.php');
		$update['MODULE']['D'] = ['test/shop' => ['Active' => 1], 'test/frontend' => ['Active' => 1]];
		$db->set_object($update);
		unset($db);
		$locks = [];
		try {
			foreach (['test/shop', 'test/frontend'] as $id) {
				$locks[] = \fremeo\core\ModuleAccessLock::exclusive("$root/data/fremeo~core/module-locks", $id, 1);
			}
			$process = proc_open([PHP_BINARY, "$root/check.php"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 5));
			$this->assertIsResource($process);
			$output = stream_get_contents($pipes[1]);
			$error = stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);
			$this->assertSame(0, proc_close($process), $error);
			$this->assertSame([['page'], ['core', 'page'], false, 1, true, true], json_decode($output, true), $output . $error);
		} finally {
			foreach ($locks as $lock) $lock->release();
		}

		$holdScript = 'require ' . var_export("$root/check.php", true) . '; file_put_contents('
			. var_export("$root/initialized", true) . ', "1"); fgets(STDIN);';
		$process = proc_open([PHP_BINARY, '-r', $holdScript], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 5));
		$this->assertIsResource($process);
		try {
			$deadline = microtime(true) + 10;
			do {
				clearstatcache(true, "$root/initialized");
				if (is_file("$root/initialized")) break;
				usleep(10000);
			} while (microtime(true) < $deadline);
			$this->assertFileExists("$root/initialized");
			try {
				\fremeo\core\ModuleAccessLock::exclusive("$root/data/fremeo~core/module-locks", 'test/shop', 0.1);
				$this->fail('Ein initialisierter Request muss die Modulsperre bis zu seinem Ende halten.');
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString('Zeitlimit', $e->getMessage());
			}
		} finally {
			fclose($pipes[0]);
			$output = stream_get_contents($pipes[1]);
			$error = stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);
			$this->assertSame(0, proc_close($process), $output . $error);
		}
		$lock = \fremeo\core\ModuleAccessLock::exclusive("$root/data/fremeo~core/module-locks", 'test/shop', 1);
		$lock->release();
	}

	public function testExistingSingleActionsRejectLibrariesAndCoreRemoval(): void {
		foreach (['uninstall-module' => 'fremeo/core', 'reinstall-module' => 'vendor/library', 'update-module' => 'unknown/module'] as $action => $id) {
			$data = $this->page(['ACTION' => $action, 'Module' => ['Id' => $id]]);
			$this->assertFalse($data['R']['ComposerOutput']['success']);
		}
		$this->assertSame([], $this->C['Composer']->commands);
		$this->page(['ACTION' => 'update-module', 'Module' => ['Id' => 'fremeo/shop']]);
		$this->assertSame(['update fremeo/shop --with-dependencies'], $this->C['Composer']->commands);
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testTemplateRendersTabsSelectionAndExternalFooterControls(): void {
		if (!defined('SCRIPT_NAME')) define('SCRIPT_NAME', '/test/');
		$smarty = new \Smarty();
		require_once __DIR__ . '/../system/core/smarty_plugin/compiler.i18n.php';
		$texts = require __DIR__ . '/../system/template/language/de.php';
		$plugin = new \Smarty_I18n('de', static function ($key) use ($texts) {
			foreach ($texts as $group) if (isset($group[$key])) return $group[$key];
			return null;
		});
		$smarty->registerPlugin(\Smarty::PLUGIN_COMPILER, 'i18n', [$plugin, 'compile']);
		$smarty->setTemplateDir(__DIR__ . '/../system/template');
		$smarty->setCompileDir($this->tmp);
		$smarty->error_reporting = E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED & ~E_USER_DEPRECATED;
		$data = $this->page([], 'GET');
		$data['R']['ComposerOutput'] = ['success' => true, 'output' => 'Modulstatus gespeichert.'];
		$data['R']['UpdateSearchUnavailable'] = ['fremeo/frontend'];
		$data['R']['UpdateSearchCacheFailed'] = ['fremeo/shop'];
		$smarty->assign('D', $data);
		$tpl = __DIR__ . '/../system/template/';
		$html = $smarty->fetch("extends:{$tpl}index__index.tpl|{$tpl}index__admin.tpl|{$tpl}admin__module.list.tpl|{$tpl}include/input.tpl");
		$smarty->clearAllAssign();
		$document = new \DOMDocument();
		$previous = libxml_use_internal_errors(true);
		try {
			$document->loadHTML($html);
			$xpath = new \DOMXPath($document);
			$this->assertSame(0, $xpath->query('//div[contains(@class,"alert-success")]//table | //div[contains(@class,"alert-success")]//ul')->length);
			$this->assertSame(1, $xpath->query('//div[contains(@class,"alert-success")]//pre')->length);
			$this->assertSame(substr_count($html, '<fieldset'), substr_count($html, '</fieldset>'));
			$this->assertStringContainsString('class="nav nav-tabs" role="tablist"', $html);
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
		$this->assertStringContainsString('id="modules-active"', $html);
		$this->assertStringContainsString('id="modules-inactive"', $html);
		$this->assertStringContainsString('id="modules-libraries"', $html);
		$this->assertStringContainsString($this->C['Security']->registerSecurityD('D[_MODULE_SELECTED][fremeo/shop]'), $html);
		$this->assertStringNotContainsString($this->C['Security']->registerSecurityD('D[_MODULE_SELECTED][vendor/library]'), $html);
		$this->assertStringContainsString('<select form="modForm"', $html);
		$this->assertStringContainsString('name="' . $this->C['Security']->registerSecurityD('D[_MODULE_ACTION]') . '"', $html);
		$this->assertStringContainsString('<option value="">---</option>', $html);
		$this->assertStringContainsString('value="uninstall">Uninstall', $html);
		$this->assertStringNotContainsString('disabled value="uninstall"', $html);
		$this->assertStringContainsString('form="modForm" class="btn btn-primary btn-sm">Speichern', $html);
		$this->assertStringContainsString('>Abbrechen</a>', $html);
		$this->assertStringContainsString("onclick=\"modAction('search-updates','')\">Nach Updates suchen</button>", $html);
		$this->assertStringContainsString('Keine aktuellen Versionsdaten verfuegbar; der bestehende Cache bleibt erhalten: fremeo/frontend', $html);
		$this->assertStringContainsString('Die aktuellen Daten konnten nicht im Cache gespeichert werden: fremeo/shop', $html);
		$this->assertStringNotContainsString('sticky-bottom', $html);
		$this->C['Composer']->available = false;
		$smarty->assign('D', $this->page([], 'GET'));
		$html = $smarty->fetch("extends:{$tpl}index__index.tpl|{$tpl}index__admin.tpl|{$tpl}admin__module.list.tpl|{$tpl}include/input.tpl");
		$this->assertStringContainsString('Paketverwaltung nicht verfuegbar', $html);
		$this->assertStringContainsString("onclick=\"modAction('search-updates','')\">Nach Updates suchen</button>", $html);
		$this->assertStringContainsString('<fieldset disabled>', $html);
		$this->assertStringContainsString('disabled data-confirm="Alle Pakete aktualisieren?" onclick="modAction(\'update-all\'', $html);
		$this->assertStringNotContainsString('value="uninstall">', $html);
		$this->assertStringNotContainsString('value="update">', $html);
		$this->assertStringContainsString('value="activate">Aktivieren', $html);
	}
}
