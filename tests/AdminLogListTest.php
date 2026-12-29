<?php
namespace fremeo\core\tests;

use phploader\CData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use fremeo\core\Container;
use fremeo\core\LanguageVariable;
use fremeo\core\Template;

class AdminLogListTest extends TestCase {
	private string $tmp;
	private CData $db;

	protected function setUp(): void {
		$this->tmp = sys_get_temp_dir() . '/fremeo_admin_log_' . bin2hex(random_bytes(6));
		mkdir($this->tmp);
		$this->db = new CData(['DB' => ['FILENAME' => $this->tmp . '/data.db']]);
		$this->db->registerPattern(require __DIR__ . '/../system/default/default.pattern.php');
		$cutoff = (new \DateTimeImmutable('2026-01-15 00:00:00'))->getTimestamp();
		$data = ['LOG' => ['D' => [
			'old' => ['ModuleId' => 'fremeo/core', 'Message' => 'old', 'Timestamp' => $cutoff - 1],
			'boundary' => ['ModuleId' => 'fremeo/shop', 'Message' => 'boundary', 'Timestamp' => $cutoff],
			'new' => ['ModuleId' => 'fremeo/paypal', 'Message' => 'new', 'Timestamp' => $cutoff + 1],
		]]];
		$this->db->set_object($data);
	}

	protected function tearDown(): void {
		unset($this->db);
		gc_collect_cycles();
		(new Filesystem())->remove($this->tmp);
	}

	private function runPage(string $method, string $action, string $date = ''): void {
		$script = <<<'PHP'
require $argv[1];
$db = new \phploader\CData(['DB' => ['FILENAME' => $argv[2]]]);
$db->registerPattern(require $argv[3]);
$C = new \fremeo\core\Container();
$C->set('CData', $db, 'fremeo/core');
$D = [];
$R = ['ACTION' => $argv[5], 'BeforeDate' => $argv[6]];
$F = [];
$_SERVER['REQUEST_METHOD'] = $argv[4];
include $argv[7];
PHP;
		$process = proc_open([PHP_BINARY, '-r', $script, __DIR__ . '/bootstrap.php', $this->tmp . '/data.db',
			__DIR__ . '/../system/default/default.pattern.php', $method, $action, $date,
			__DIR__ . '/../system/admin__log.list.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		$this->assertIsResource($process);
		$output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$this->assertSame(0, proc_close($process), $output);
	}

	private function logIds(): array {
		$filter = ['LOG' => []];
		$this->db->get_object($data, $filter);
		$ids = array_keys($data['LOG']['D'] ?? []);
		sort($ids);
		return $ids;
	}

	public function testDeleteBeforeDateExcludesTheSelectedDate(): void {
		$this->runPage('POST', 'delete_before', '2026-01-15');
		$this->assertSame(['boundary', 'new'], $this->logIds());
	}

	public function testDeleteAll(): void {
		$this->runPage('POST', 'delete_all');
		$this->assertSame([], $this->logIds());
	}

	public function testGetAndInvalidDateDoNotDelete(): void {
		$this->runPage('GET', 'delete_all');
		$this->runPage('POST', 'delete_before', '2026-02-31');
		$this->assertSame(['boundary', 'new', 'old'], $this->logIds());
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testTemplateRendersEscapedLogAndBothActions(): void {
		$container = new Container();
		$container->set('Filesystem', new Filesystem());
		$container->set('CData', $this->db, 'fremeo/core');
		$data = ['C' => $container, 'R' => [], 'LOG' => ['D' => [
			'one' => ['Timestamp' => 1, 'ModuleId' => 'fremeo/shop', 'Level' => 'error', 'Message' => '<script>'],
		]], 'MODULE' => ['D' => ['fremeo/core' => ['Active' => 1, 'INFO' => [
			'Type' => 'core', 'ModulDir' => dirname(__DIR__), 'DataDir' => $this->tmp,
		]]]]];
		$container->set('Template', new Template($container, $data));
		$smarty = new \Smarty();
		$smarty->addTemplateDir(dirname(__DIR__) . '/system/template');
		$smarty->setCompileDir($this->tmp . '/compiled');
		$smarty->setCacheDir($this->tmp . '/html-cache');
		$smarty->error_reporting = E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED;
		$policy = new \Smarty_Security($smarty);
		$policy->php_functions = ['date', 'isset'];
		$policy->secure_dir = [$this->tmp, dirname(__DIR__) . '/system/template'];
		$smarty->enableSecurity($policy);
		$container->set('Smarty', $smarty);
		(new LanguageVariable($container, $data))->configure($smarty);
		$smarty->assign('D', $data);
		file_put_contents($this->tmp . '/base.tpl', '{block name="inner_body"}{/block}{block name="inner_footer"}{/block}');
		$html = $smarty->fetch('extends:' . $this->tmp . '/base.tpl|admin__log.list.tpl');
		$this->assertStringContainsString('&lt;script&gt;', $html);
		$this->assertStringNotContainsString('<script>', $html);
		$this->assertStringContainsString('fremeo/shop', $html);
		$this->assertStringContainsString('value="delete_all"', $html);
		$this->assertStringContainsString('value="delete_before"', $html);
		unset($container['fremeo/core']['CData']);
	}
}
