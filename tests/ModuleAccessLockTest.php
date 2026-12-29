<?php
namespace fremeo\core\tests;

use fremeo\core\ModuleAccessLock;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class ModuleAccessLockTest extends TestCase {
	private string $tmp;

	protected function setUp(): void {
		$this->tmp = sys_get_temp_dir() . '/fremeo_module_locks_' . bin2hex(random_bytes(6));
		mkdir($this->tmp);
	}

	protected function tearDown(): void {
		(new Filesystem())->remove($this->tmp);
	}

	private function child(string $mode): array {
		$script = <<<'PHP'
require $argv[1];
file_put_contents($argv[2] . DIRECTORY_SEPARATOR . $argv[4] . '-waiting', '1');
$lock = in_array($argv[4], ['shared', 'shutdown'], true)
	? \fremeo\core\ModuleAccessLock::shared($argv[2], $argv[3])
	: \fremeo\core\ModuleAccessLock::exclusive($argv[2], $argv[3], 5);
if ($argv[4] === 'shutdown') {
	$lock->holdUntilRequestEnd();
	unset($lock);
	register_shutdown_function(static function () use ($argv): void {
		file_put_contents($argv[2] . DIRECTORY_SEPARATOR . 'shutdown-handler', '1');
		fgets(STDIN);
	});
	$guard = new class($argv[2]) {
		function __construct(private string $dir) {}
		function __destruct() {
			file_put_contents($this->dir . DIRECTORY_SEPARATOR . 'destructor', '1');
			fgets(STDIN);
		}
	};
}
file_put_contents($argv[2] . DIRECTORY_SEPARATOR . $argv[4] . '-acquired', '1');
if ($argv[4] !== 'shutdown') fgets(STDIN);
PHP;
		$process = proc_open([PHP_BINARY, '-r', $script, __DIR__ . '/../system/core/ModuleAccessLock.php',
			$this->tmp, 'example/module', $mode], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		$this->assertIsResource($process);
		return [$process, $pipes];
	}

	private function waitForMarker(string $name): void {
		$end = microtime(true) + 8;
		do {
			clearstatcache(true, $this->tmp . '/' . $name);
			if (is_file($this->tmp . '/' . $name)) return;
			usleep(10000);
		} while (microtime(true) < $end);
		$this->fail('Kindprozess hat nicht rechtzeitig geantwortet: ' . $name);
	}

	private function finish($process, array $pipes): void {
		fclose($pipes[0]);
		$output = stream_get_contents($pipes[1]);
		$error = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$this->assertSame(0, proc_close($process), $output . $error);
	}

	private function stopWindowsProcess($process): void {
		$status = proc_get_status($process);
		$this->assertTrue($status['running']);
		$stop = proc_open(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command',
			'Stop-Process -Id ' . (int)$status['pid'] . ' -ErrorAction Stop'],
			[1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $stopPipes);
		$this->assertIsResource($stop);
		$output = stream_get_contents($stopPipes[1]);
		$error = stream_get_contents($stopPipes[2]);
		fclose($stopPipes[1]);
		fclose($stopPipes[2]);
		$this->assertSame(0, proc_close($stop), $output . $error);
	}

	public function testExclusiveWaitsForReadersAndBlocksNewReaders(): void {
		[$reader, $readerPipes] = $this->child('shared');
		$writer = null;
		try {
			$this->waitForMarker('shared-waiting');
			$this->waitForMarker('shared-acquired');
			[$writer, $writerPipes] = $this->child('exclusive');
			$this->waitForMarker('exclusive-waiting');

			$blocked = false;
			$end = microtime(true) + 3;
			do {
				try {
					$additional = ModuleAccessLock::shared($this->tmp, 'example/module');
					$additional->release();
				} catch (\RuntimeException $e) {
					$this->assertStringContainsString('deaktiviert oder wiederhergestellt', $e->getMessage());
					$blocked = true;
					break;
				}
				usleep(10000);
			} while (microtime(true) < $end);
			$this->assertTrue($blocked, 'Ein wartender exklusiver Zugriff muss neue Leser stoppen.');
			$this->assertFileDoesNotExist($this->tmp . '/exclusive-acquired', 'Exklusiver Zugriff darf nicht vor dem Ende des Lesers beginnen.');
			$other = ModuleAccessLock::shared($this->tmp, 'example/other');
			$other->release();
			$this->finish($reader, $readerPipes);
			$reader = null;
			$this->waitForMarker('exclusive-acquired');
			$this->assertFileExists($this->tmp . '/exclusive-acquired');
			try {
				ModuleAccessLock::shared($this->tmp, 'example/module');
				$this->fail('Ein exklusiver Zugriff muss neue Leser stoppen.');
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString('deaktiviert oder wiederhergestellt', $e->getMessage());
			}
		} finally {
			if (is_resource($reader)) $this->finish($reader, $readerPipes);
			if (is_resource($writer)) $this->finish($writer, $writerPipes);
		}
		$after = ModuleAccessLock::shared($this->tmp, 'example/module');
		$after->release();
	}

	public function testTimeoutReleasesGateAndLeavesExistingReaderUsable(): void {
		[$reader, $pipes] = $this->child('shared');
		try {
			$this->waitForMarker('shared-waiting');
			$this->waitForMarker('shared-acquired');
			try {
				ModuleAccessLock::exclusive($this->tmp, 'example/module', 0.1);
				$this->fail('Exklusiver Zugriff darf bestehende Leser nicht verdraengen.');
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString('Zeitlimit', $e->getMessage());
			}
			$another = ModuleAccessLock::shared($this->tmp, 'example/module');
			$another->release();
		} finally {
			$this->finish($reader, $pipes);
		}
		$exclusive = ModuleAccessLock::exclusive($this->tmp, 'example/module', 0.1);
		$exclusive->release();
	}

	public function testConcurrentExclusiveAccessTimesOutAndReleasesOnExit(): void {
		[$writer, $pipes] = $this->child('exclusive');
		try {
			$this->waitForMarker('exclusive-waiting');
			$this->waitForMarker('exclusive-acquired');
			try {
				ModuleAccessLock::exclusive($this->tmp, 'example/module', 0.1);
				$this->fail('Ein zweiter exklusiver Zugriff muss warten.');
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString('Zeitlimit', $e->getMessage());
			}
		} finally {
			$this->finish($writer, $pipes);
		}
		$lock = ModuleAccessLock::exclusive($this->tmp, 'example/module', 0.1);
		$lock->release();
		$this->assertSame(60.0, (new \ReflectionMethod(ModuleAccessLock::class, 'exclusive'))->getParameters()[2]->getDefaultValue());
	}

	public function testExclusiveManyReleasesEarlierLocksWhenLaterModuleTimesOut(): void {
		[$reader, $pipes] = $this->child('shared');
		try {
			$this->waitForMarker('shared-acquired');
			try {
				ModuleAccessLock::exclusiveMany($this->tmp, ['example/module', 'example/aaa'], 0.1);
				$this->fail('Ein gesperrtes Modul muss die gesamte Sammelaktion abbrechen.');
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString('Zeitlimit', $e->getMessage());
			}
			$lock = ModuleAccessLock::exclusive($this->tmp, 'example/aaa', 0.1);
			$lock->release();
		} finally {
			$this->finish($reader, $pipes);
		}
		$locks = ModuleAccessLock::exclusiveMany($this->tmp, ['example/module', 'example/aaa', 'example/module'], 1);
		$this->assertSame(['example/aaa', 'example/module'], array_keys($locks));
		foreach ($locks as $lock) $lock->release();
	}

	public function testInvalidModuleCannotCreateLockFilesOutsideDirectory(): void {
		try {
			ModuleAccessLock::shared($this->tmp, '../module/extra');
			$this->fail('Ungueltige Modulkennungen muessen abgelehnt werden.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('Ungueltige Modulkennung', $e->getMessage());
		}
		$this->assertSame([], array_values(array_diff(scandir($this->tmp), ['.', '..'])));
	}

	public function testRequestLockStillProtectsDestructorWork(): void {
		[$reader, $pipes] = $this->child('shutdown');
		try {
			$this->waitForMarker('shutdown-waiting');
			$this->waitForMarker('shutdown-acquired');
			$this->waitForMarker('shutdown-handler');
			try {
				ModuleAccessLock::exclusive($this->tmp, 'example/module', 0.1);
				$this->fail('Ein Shutdown-Handler darf nicht seinen Zugriffsschutz verlieren.');
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString('Zeitlimit', $e->getMessage());
			}
			fwrite($pipes[0], "continue\n");
			fflush($pipes[0]);
			$this->waitForMarker('destructor');
			try {
				ModuleAccessLock::exclusive($this->tmp, 'example/module', 0.1);
				$this->fail('Ein Destruktor darf nicht seinen Zugriffsschutz verlieren.');
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString('Zeitlimit', $e->getMessage());
			}
		} finally {
			$this->finish($reader, $pipes);
		}
		$lock = ModuleAccessLock::exclusive($this->tmp, 'example/module', 0.1);
		$lock->release();
	}

	public function testWindowsReleasesLocksAfterProcessTermination(): void {
		if (PHP_OS_FAMILY !== 'Windows') $this->markTestSkipped('Der Prozessabbruch wird hier mit Windows Stop-Process getestet.');
		foreach (['shared', 'exclusive'] as $mode) {
			[$process, $pipes] = $this->child($mode);
			try {
				$this->waitForMarker($mode . '-acquired');
				$this->stopWindowsProcess($process);
			} finally {
				fclose($pipes[0]);
				fclose($pipes[1]);
				fclose($pipes[2]);
				proc_close($process);
			}
			$lock = ModuleAccessLock::exclusive($this->tmp, 'example/module', 1);
			$lock->release();
		}
	}

	public function testRequestLocksExpireBetweenHttpRequests(): void {
		if (PHP_OS_FAMILY !== 'Windows') $this->markTestSkipped('Der Testserver wird hier mit Windows Stop-Process beendet.');
		$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
		$this->assertIsResource($socket, $error);
		$address = stream_socket_get_name($socket, false);
		fclose($socket);
		$code = <<<'PHP'
<?php
require LOCK_CLASS;
if (isset($_GET['check'])) {
	$lock = \fremeo\core\ModuleAccessLock::exclusive(__DIR__, 'example/module', 1);
	echo 'released';
	return;
}
$lock = \fremeo\core\ModuleAccessLock::shared(__DIR__, 'example/module');
$lock->holdUntilRequestEnd();
register_shutdown_function(static function (): void {
	file_put_contents(__DIR__ . '/web-shutdown', '1');
	$deadline = microtime(true) + 10;
	while (!is_file(__DIR__ . '/web-proceed') && microtime(true) < $deadline) {
		clearstatcache();
		usleep(10000);
	}
});
echo 'ok';
PHP;
		$code = str_replace('LOCK_CLASS', var_export(realpath(__DIR__ . '/../system/core/ModuleAccessLock.php'), true), $code);
		file_put_contents($this->tmp . '/index.php', $code);
		$server = proc_open([PHP_BINARY, '-S', $address, '-t', $this->tmp],
			[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $serverPipes);
		$this->assertIsResource($server);
		$client = null;
		try {
			$ready = false;
			$deadline = microtime(true) + 8;
			do {
				$probe = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
				if ($probe !== false) {
					fclose($probe);
					$ready = true;
					break;
				}
				usleep(10000);
			} while (microtime(true) < $deadline);
			$this->assertTrue($ready, 'PHP-Testserver konnte nicht gestartet werden.');
			$url = 'http://' . $address . '/';
			$client = proc_open([PHP_BINARY, '-d', 'default_socket_timeout=15', '-r',
				'$body = file_get_contents($argv[1]); if ($body === false) exit(1); echo $body;', $url],
				[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $clientPipes);
			$this->assertIsResource($client);
			$this->waitForMarker('web-shutdown');
			try {
				ModuleAccessLock::exclusive($this->tmp, 'example/module', 0.1);
				$this->fail('Der HTTP-Shutdown-Handler muss geschuetzt bleiben.');
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString('Zeitlimit', $e->getMessage());
			}
			file_put_contents($this->tmp . '/web-proceed', '1');
			fclose($clientPipes[0]);
			$body = stream_get_contents($clientPipes[1]);
			$error = stream_get_contents($clientPipes[2]);
			fclose($clientPipes[1]);
			fclose($clientPipes[2]);
			$this->assertSame(0, proc_close($client), $error);
			$client = null;
			$this->assertSame('ok', $body);
			$this->assertSame('released', file_get_contents($url . '?check=1'));
		} finally {
			file_put_contents($this->tmp . '/web-proceed', '1');
			if (is_resource($client)) {
				fclose($clientPipes[0]);
				fclose($clientPipes[1]);
				fclose($clientPipes[2]);
				proc_close($client);
			}
			$this->stopWindowsProcess($server);
			foreach ($serverPipes as $pipe) fclose($pipe);
			proc_close($server);
		}
	}

	public function testApacheRequestLockProtectsShutdownAndDestructor(): void {
		$apache = getenv('FREMEO_TEST_APACHE');
		$phpModule = getenv('FREMEO_TEST_APACHE_PHP');
		if (PHP_OS_FAMILY !== 'Windows' || !$apache || !$phpModule) {
			$this->markTestSkipped('Apache-Test benoetigt FREMEO_TEST_APACHE und FREMEO_TEST_APACHE_PHP unter Windows.');
		}
		$this->assertFileExists($apache);
		$this->assertFileExists($phpModule);
		$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
		$this->assertIsResource($socket, $error);
		$address = stream_socket_get_name($socket, false);
		fclose($socket);

		$code = <<<'PHP'
<?php
require LOCK_CLASS;
if (isset($_GET['check'])) {
	$lock = \fremeo\core\ModuleAccessLock::exclusive(__DIR__, 'example/module', 1);
	echo json_encode(['sapi' => PHP_SAPI, 'pid' => getmypid(), 'ini' => php_ini_loaded_file(), 'state' => 'released']);
	return;
}
$lock = \fremeo\core\ModuleAccessLock::shared(__DIR__, 'example/module');
$lock->holdUntilRequestEnd();
register_shutdown_function(static function (): void {
	file_put_contents(__DIR__ . '/apache-shutdown', '1');
	$deadline = microtime(true) + 10;
	while (!is_file(__DIR__ . '/apache-shutdown-proceed') && microtime(true) < $deadline) {
		clearstatcache();
		usleep(10000);
	}
});
$guard = new class {
	function __destruct() {
		file_put_contents(__DIR__ . '/apache-destructor', '1');
		$deadline = microtime(true) + 10;
		while (!is_file(__DIR__ . '/apache-destructor-proceed') && microtime(true) < $deadline) {
			clearstatcache();
			usleep(10000);
		}
	}
};
echo json_encode(['sapi' => PHP_SAPI, 'pid' => getmypid(), 'ini' => php_ini_loaded_file(), 'state' => 'ok']);
PHP;
		$code = str_replace('LOCK_CLASS', var_export(realpath(__DIR__ . '/../system/core/ModuleAccessLock.php'), true), $code);
		file_put_contents($this->tmp . DIRECTORY_SEPARATOR . 'index.php', $code);
		$quote = static fn (string $path): string => '"' . str_replace('\\', '\\\\', $path) . '"';
		$apacheRoot = dirname(dirname($apache));
		$phpDir = dirname($phpModule);
		$this->assertFileExists($phpDir . DIRECTORY_SEPARATOR . 'php.ini');
		$config = 'ServerRoot ' . $quote($apacheRoot) . "\n"
			. "Listen $address\nServerName localhost\n"
			. 'PidFile ' . $quote($this->tmp . DIRECTORY_SEPARATOR . 'httpd.pid') . "\n"
			. 'ErrorLog ' . $quote($this->tmp . DIRECTORY_SEPARATOR . 'error.log') . "\n"
			. 'LoadModule authz_core_module ' . $quote($apacheRoot . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'mod_authz_core.so') . "\n"
			. 'LoadModule dir_module ' . $quote($apacheRoot . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'mod_dir.so') . "\n"
			. 'LoadFile ' . $quote($phpDir . DIRECTORY_SEPARATOR . 'php' . PHP_MAJOR_VERSION . 'ts.dll') . "\n"
			. 'LoadModule php_module ' . $quote($phpModule) . "\n"
			. 'PHPIniDir ' . $quote($phpDir) . "\n"
			. 'DocumentRoot ' . $quote($this->tmp) . "\n"
			. '<Directory ' . $quote($this->tmp) . ">\nRequire all granted\n</Directory>\n"
			. "<FilesMatch \"\\.php$\">\nSetHandler application/x-httpd-php\n</FilesMatch>\n"
			. "DirectoryIndex index.php\n";
		$configFile = $this->tmp . DIRECTORY_SEPARATOR . 'httpd.conf';
		file_put_contents($configFile, $config);
		$environment = getenv();
		$environment['PATH'] = $phpDir . PATH_SEPARATOR . ($environment['PATH'] ?? '');
		$server = proc_open([$apache, '-X', '-f', $configFile],
			[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $serverPipes, null, $environment);
		$this->assertIsResource($server);
		$client = null;
		try {
			$ready = false;
			$deadline = microtime(true) + 8;
			do {
				$probe = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
				if ($probe !== false) {
					fclose($probe);
					$ready = true;
					break;
				}
				if (!proc_get_status($server)['running']) break;
				usleep(10000);
			} while (microtime(true) < $deadline);
			$log = $this->tmp . DIRECTORY_SEPARATOR . 'error.log';
			$this->assertTrue($ready, 'Isolierter Apache konnte nicht gestartet werden. ' . (is_file($log) ? file_get_contents($log) : ''));
			$url = 'http://' . $address . '/';
			$client = proc_open([PHP_BINARY, '-d', 'default_socket_timeout=25', '-r',
				'$body = file_get_contents($argv[1]); if ($body === false) exit(1); echo $body;', $url],
				[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $clientPipes);
			$this->assertIsResource($client);
			foreach (['shutdown', 'destructor'] as $stage) {
				$this->waitForMarker('apache-' . $stage);
				try {
					ModuleAccessLock::exclusive($this->tmp, 'example/module', 0.1);
					$this->fail('Der Apache-' . $stage . ' muss geschuetzt bleiben.');
				} catch (\RuntimeException $e) {
					$this->assertStringContainsString('Zeitlimit', $e->getMessage());
				}
				file_put_contents($this->tmp . '/apache-' . $stage . '-proceed', '1');
			}
			fclose($clientPipes[0]);
			$body = stream_get_contents($clientPipes[1]);
			$error = stream_get_contents($clientPipes[2]);
			fclose($clientPipes[1]);
			fclose($clientPipes[2]);
			$this->assertSame(0, proc_close($client), $error);
			$client = null;
			$first = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
			$this->assertSame('apache2handler', $first['sapi']);
			$this->assertSame('ok', $first['state']);
			$this->assertIsString($first['ini']);
			$this->assertSame(realpath($phpDir . DIRECTORY_SEPARATOR . 'php.ini'), realpath($first['ini']));
			$second = json_decode(file_get_contents($url . '?check=1'), true, 512, JSON_THROW_ON_ERROR);
			$this->assertSame('apache2handler', $second['sapi']);
			$this->assertSame('released', $second['state']);
			$this->assertSame($first['pid'], $second['pid']);
		} finally {
			file_put_contents($this->tmp . '/apache-shutdown-proceed', '1');
			file_put_contents($this->tmp . '/apache-destructor-proceed', '1');
			if (is_resource($client)) {
				fclose($clientPipes[0]);
				fclose($clientPipes[1]);
				fclose($clientPipes[2]);
				proc_close($client);
			}
			if (proc_get_status($server)['running']) $this->stopWindowsProcess($server);
			foreach ($serverPipes as $pipe) fclose($pipe);
			proc_close($server);
		}
	}
}
