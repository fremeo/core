<?php
namespace fremeo\core\tests;

use fremeo\core\Container;
use phploader\CData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class AdminUserTest extends TestCase {
	private string $tmp;
	private Container $C;
	private CData $db;

	protected function setUp(): void {
		$this->tmp = sys_get_temp_dir() . '/fremeo_user_' . bin2hex(random_bytes(6));
		$this->C = new Container();
		$this->db = new CData(['DB' => ['FILENAME' => $this->tmp . '/data.db']]);
		$this->db->registerPattern(require __DIR__ . '/../system/default/default.global.pattern.php');
		$this->db->registerPattern(require __DIR__ . '/../system/default/default.pattern.php');
		$this->C->set('CData', $this->db, 'fremeo/core');
		$this->C->set('LanguageCatalog', new \fremeo\core\LanguageCatalog());
		$this->C->set('BackendLanguage', new class {
			public function getEnabled(): array { return ['DE', 'EN']; }
		});
	}

	protected function tearDown(): void {
		unset($this->C['fremeo/core']['CData'], $this->db, $this->C);
		gc_collect_cycles();
		(new Filesystem())->remove($this->tmp);
	}

	private function read(): array {
		$filter = ['USER' => ['GROUP' => []], 'USER_GROUP' => [], 'SETTING' => []];
		$this->db->get_object($data, $filter);
		return $data ?? [];
	}

	public function testMigrationProtectsExistingSystemRecordsAndRestoresOriginalValues(): void {
		$data = [
			'USER' => ['D' => [
				'guest' => ['Name' => 'guest'],
				'admin' => ['Name' => 'admin', 'Undeletable' => 1],
				'other' => ['Name' => 'other'],
			]],
			'USER_GROUP' => ['D' => ['user' => ['Name' => 'user', 'Undeletable' => 0]]],
		];
		$this->db->set_object($data);
		$D = ['C' => $this->C];
		$migration = require __DIR__ . '/../system/migration/20261125220000_0.0.12_protect_system_users.php';
		$migration->up();
		$result = $this->read();
		$this->assertSame('1', $result['USER']['D']['guest']['Undeletable']);
		$this->assertSame('1', $result['USER']['D']['admin']['Undeletable']);
		$this->assertSame('1', $result['USER_GROUP']['D']['user']['Undeletable']);
		$this->assertArrayNotHasKey('user', $result['USER']['D']);
		$this->assertArrayNotHasKey('Undeletable', $result['USER']['D']['other']);
		$migration->down();
		$result = $this->read();
		$this->assertArrayNotHasKey('Undeletable', $result['USER']['D']['guest']);
		$this->assertSame('1', $result['USER']['D']['admin']['Undeletable']);
		$this->assertSame('0', $result['USER_GROUP']['D']['user']['Undeletable']);
		$this->assertArrayNotHasKey('migration_protect_system_users', $result['SETTING']['D'] ?? []);
	}

	public function testListDeletionIsSavedAndOtherChangesRemain(): void {
		$data = ['USER' => ['D' => ['a' => ['Name' => 'A', 'Active' => 1], 'b' => ['Name' => 'B', 'Active' => 1]]]];
		$this->db->set_object($data);
		$C = $this->C;
		$D = ['USER' => ['D' => ['a' => ['Active' => 0]]]];
		$R = ['ACTION' => 'save', 'DeleteUser' => ['b']];
		$F = [];
		$method = $_SERVER['REQUEST_METHOD'] ?? null;
		$_SERVER['REQUEST_METHOD'] = 'POST';
		include __DIR__ . '/../system/admin__user.list.php';
		if ($method === null) unset($_SERVER['REQUEST_METHOD']);
		else $_SERVER['REQUEST_METHOD'] = $method;
		$result = $this->read();
		$this->assertSame('0', $result['USER']['D']['a']['Active']);
		$this->assertArrayNotHasKey('b', $result['USER']['D']);
		$this->assertArrayNotHasKey('USER', $D);
	}

	public function testListDoesNotDeleteOnGet(): void {
		$data = ['USER' => ['D' => ['a' => ['Name' => 'A']]]];
		$this->db->set_object($data);
		$C = $this->C;
		$D = [];
		$R = ['ACTION' => 'save', 'DeleteUser' => ['a']];
		$F = [];
		$method = $_SERVER['REQUEST_METHOD'] ?? null;
		$_SERVER['REQUEST_METHOD'] = 'GET';
		include __DIR__ . '/../system/admin__user.list.php';
		if ($method === null) unset($_SERVER['REQUEST_METHOD']);
		else $_SERVER['REQUEST_METHOD'] = $method;
		$this->assertArrayHasKey('a', $this->read()['USER']['D']);
	}

	public function testNewActionOnGetDisplaysEmptyUserWithoutSaving(): void {
		$C = $this->C;
		$D = [];
		$R = ['ACTION' => 'new'];
		$F = [];
		$method = $_SERVER['REQUEST_METHOD'] ?? null;
		$_SERVER['REQUEST_METHOD'] = 'GET';
		include __DIR__ . '/../system/admin__user.edit.php';
		if ($method === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $method;
		$this->assertSame('new', $R['Id']);
		$this->assertArrayHasKey('new', $D['USER']['D']);
		$this->assertArrayNotHasKey('USER', $this->read());
	}

	public function testNewUserIsSavedWithHashedPasswordAndGroup(): void {
		$script = <<<'PHP'
require $argv[1];
$C = new \fremeo\core\Container();
$db = new \phploader\CData(['DB' => ['FILENAME' => $argv[2]]]);
$db->registerPattern(require $argv[3]);
$C->set('CData', $db, 'fremeo/core');
if (isset($argv[5])) {
	$D = ['USER' => ['D' => [$argv[5] => ['Name' => 'Updated']]]];
	$R = ['Id' => $argv[5], 'ACTION' => 'save'];
} else {
	$D = ['USER' => ['D' => ['new' => ['Name' => 'New', 'Mail' => 'new@example.test', 'Active' => 1, 'LanguageId' => 'EN', 'Password' => 'test-password', 'GROUP' => ['D' => ['staff' => ['Active' => 1]]]]]]];
	$R = ['ACTION' => 'new'];
}
$F = [];
$_SERVER['REQUEST_METHOD'] = 'POST';
include $argv[4];
PHP;
		$process = proc_open([PHP_BINARY, '-r', $script, __DIR__ . '/bootstrap.php', $this->tmp . '/data.db',
			__DIR__ . '/../system/default/default.pattern.php', __DIR__ . '/../system/admin__user.edit.php'],
			[1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		$this->assertIsResource($process);
		$output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$this->assertSame(0, proc_close($process), $output);
		$result = $this->read();
		$users = $result['USER']['D'];
		$this->assertCount(1, $users);
		$id = array_key_first($users);
		$this->assertMatchesRegularExpression('/^[a-f0-9]{8}$/', (string)$id);
		$this->assertSame('New', $users[$id]['Name']);
		$this->assertSame('EN', $users[$id]['LanguageId']);
		$this->assertTrue(password_verify('test-password', $users[$id]['Password']));
		$this->assertSame('1', $users[$id]['GROUP']['D']['staff']['Active']);
		$hash = $users[$id]['Password'];
		$process = proc_open([PHP_BINARY, '-r', $script, __DIR__ . '/bootstrap.php', $this->tmp . '/data.db',
			__DIR__ . '/../system/default/default.pattern.php', __DIR__ . '/../system/admin__user.edit.php', (string)$id],
			[1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		$this->assertIsResource($process);
		$output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$this->assertSame(0, proc_close($process), $output);
		$updated = $this->read()['USER']['D'][$id];
		$this->assertSame('Updated', $updated['Name']);
		$this->assertSame('EN', $updated['LanguageId']);
		$this->assertSame($hash, $updated['Password']);
		$this->assertSame('1', $updated['GROUP']['D']['staff']['Active']);
	}
}
