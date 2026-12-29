<?php
namespace fremeo\core\tests;

use fremeo\core\LogHandler;
use Monolog\Logger;
use Monolog\Processor\PsrLogMessageProcessor;
use phploader\CData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class LogHandlerTest extends TestCase {
	private string $tmp;
	private CData $db;

	protected function setUp(): void {
		$this->tmp = sys_get_temp_dir() . '/fremeo_log_' . bin2hex(random_bytes(6));
		mkdir($this->tmp);
		$this->db = new CData(['DB' => ['FILENAME' => $this->tmp . '/data.db']]);
		$this->db->registerPattern(require __DIR__ . '/../system/default/default.pattern.php');
	}

	protected function tearDown(): void {
		unset($this->db);
		gc_collect_cycles();
		(new Filesystem())->remove($this->tmp);
	}

	public function testModulesShareDatabaseAndRetainPsrLevels(): void {
		$handler = new LogHandler($this->db, $this->tmp . '/log.lock');
		$logger = new Logger('fremeo/core', [$handler], [new PsrLogMessageProcessor()]);
		$levels = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];
		foreach ($levels as $level) {
			$logger->withName('fremeo/shop')->log($level, 'Test {level}', ['level' => $level]);
		}
		$logger->withName('fremeo/paypal')->info('Payment');
		$logger->info('Core');
		$filter = ['LOG' => []];
		$this->db->get_object($data, $filter);
		$rows = $data['LOG']['D'];
		$this->assertCount(10, $rows);
		foreach (array_keys($rows) as $id) $this->assertMatchesRegularExpression('/^[a-f0-9]{8}$/', (string)$id);
		$shop = array_values(array_filter($rows, fn ($row) => $row['ModuleId'] === 'fremeo/shop'));
		$this->assertEqualsCanonicalizing($levels, array_column($shop, 'Level'));
		foreach ($shop as $row) {
			$this->assertSame('Test ' . $row['Level'], $row['Message']);
			$this->assertGreaterThan(0, (int)$row['Timestamp']);
		}
		$this->assertContains('fremeo/paypal', array_column($rows, 'ModuleId'));
		$this->assertContains('fremeo/core', array_column($rows, 'ModuleId'));
	}

	public function testLockFailureIsReportedToPhpLog(): void {
		$old = ini_get('error_log');
		ini_set('error_log', $this->tmp . '/php-error.log');
		set_error_handler(static fn () => true);
		try {
			$logger = new Logger('fremeo/core', [new LogHandler($this->db, $this->tmp . '/missing/log.lock')]);
			$logger->error('Test');
			$this->assertStringContainsString('Logeintrag konnte nicht gespeichert werden', file_get_contents($this->tmp . '/php-error.log'));
		} finally {
			restore_error_handler();
			ini_set('error_log', $old);
		}
	}

	public function testConcurrentWritersDoNotOverwriteEntries(): void {
		$script = <<<'PHP'
require $argv[1];
spl_autoload_register(static function ($class) use ($argv) {
	if (str_starts_with($class, 'Psr\\Log\\')) {
		$file = $argv[7] . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, substr($class, 8)) . '.php';
		if (is_file($file)) require $file;
		return;
	}
	if (!str_starts_with($class, 'Monolog\\')) return;
	$file = $argv[4] . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, substr($class, 8)) . '.php';
	if (is_file($file)) require $file;
});
$db = new \phploader\CData(['DB' => ['FILENAME' => $argv[2]]]);
$db->registerPattern(require $argv[3]);
$logger = new \Monolog\Logger($argv[6], [new \fremeo\core\LogHandler($db, $argv[5])]);
for ($i = 0; $i < 10; $i++) $logger->info($argv[6] . ':' . $i);
PHP;
		$monologPath = dirname((new \ReflectionClass(Logger::class))->getFileName());
		$psrPath = dirname((new \ReflectionClass(\Psr\Log\LoggerInterface::class))->getFileName());
		$processes = [];
		foreach (['fremeo/a', 'fremeo/b'] as $module) {
			$process = proc_open([PHP_BINARY, '-r', $script, __DIR__ . '/bootstrap.php', $this->tmp . '/data.db',
				__DIR__ . '/../system/default/default.pattern.php', $monologPath, $this->tmp . '/log.lock', $module, $psrPath],
				[1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
			$this->assertIsResource($process);
			$processes[] = [$process, $pipes];
		}
		foreach ($processes as [$process, $pipes]) {
			$output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);
			$this->assertSame(0, proc_close($process), $output);
		}
		$filter = ['LOG' => []];
		$this->db->get_object($data, $filter);
		$this->assertCount(20, $data['LOG']['D'] ?? []);
		$this->assertCount(20, array_unique(array_column($data['LOG']['D'], 'Message')));
	}
}
