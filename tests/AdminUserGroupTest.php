<?php
namespace fremeo\core\tests;

use fremeo\core\Container;
use phploader\CData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class AdminUserGroupTest extends TestCase {
	private string $tmp;
	private Container $C;
	private CData $db;

	protected function setUp(): void {
		$this->tmp = sys_get_temp_dir() . '/fremeo_groups_' . bin2hex(random_bytes(6));
		$this->C = new Container();
		$this->db = new CData(['DB' => ['FILENAME' => $this->tmp . '/data.db']]);
		$this->db->registerPattern(require __DIR__ . '/../system/default/default.pattern.php');
		$this->C->set('CData', $this->db, 'fremeo/core');
		$this->C->set('Template', new class {
			function getModuleInheritance(): array {
				return [['Directory' => dirname(__DIR__)]];
			}
		});
	}

	protected function tearDown(): void {
		unset($this->C['fremeo/core']['CData'], $this->db, $this->C);
		gc_collect_cycles();
		(new Filesystem())->remove($this->tmp);
	}

	private function read(): array {
		$filter = ['USER_GROUP' => ['PAGE' => []]];
		$this->db->get_object($result, $filter);
		return $result['USER_GROUP']['D'] ?? [];
	}

	private function rejected(string $id): array {
		$C = $this->C;
		$D = ['USER_GROUP' => ['D' => ['new' => ['Name' => 'Draft', 'PAGE' => ['D' => ['admin__' => ['Active' => 1]]]]]]];
		$R = ['ACTION' => 'new', 'GroupId' => $id];
		$F = [];
		$method = $_SERVER['REQUEST_METHOD'] ?? null;
		$_SERVER['REQUEST_METHOD'] = 'POST';
		include __DIR__ . '/../system/admin__user_group.edit.php';
		if ($method === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $method;
		return [$D, $R];
	}

	private function save(string $requestedId, ?string $editId = null, int $right = 1, bool $empty = false): void {
		$script = <<<'PHP'
require $argv[1];
$C = new \fremeo\core\Container();
$db = new \phploader\CData(['DB' => ['FILENAME' => $argv[2]]]);
$db->registerPattern(require $argv[3]);
$C->set('CData', $db, 'fremeo/core');
$id = $argv[6] !== '' ? $argv[6] : 'new';
$D = $argv[8] === '1' ? [] : ['USER_GROUP' => ['D' => [$id => ['Name' => 'Saved', 'Active' => 1, 'PAGE' => ['D' => ['admin__' => ['Active' => (int)$argv[7]]]]]]]];
$R = ['ACTION' => $argv[6] !== '' ? 'save' : 'new', 'Id' => $argv[6], 'GroupId' => $argv[5]];
$F = [];
$_SERVER['REQUEST_METHOD'] = 'POST';
include $argv[4];
PHP;
		$process = proc_open([PHP_BINARY, '-r', $script, __DIR__ . '/bootstrap.php', $this->tmp . '/data.db',
			__DIR__ . '/../system/default/default.pattern.php', __DIR__ . '/../system/admin__user_group.edit.php',
			$requestedId, $editId ?? '', (string)$right, $empty ? '1' : '0'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		$this->assertIsResource($process);
		$output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$this->assertSame(0, proc_close($process), $output);
	}

	public function testCreationUsesChosenOrGeneratedIdAndStoresRights(): void {
		$this->save('staff-team');
		$this->save('');
		$groups = $this->read();
		$this->assertCount(2, $groups);
		$this->assertSame('1', $groups['staff-team']['PAGE']['D']['admin__']['Active']);
		$generated = array_diff(array_keys($groups), ['staff-team']);
		$this->assertMatchesRegularExpression('/^[a-f0-9]{8}$/', (string)reset($generated));
	}

	public function testSpecialIdsCanBeCreatedAndCannotOverwriteExistingGroups(): void {
		foreach (['0', 'new'] as $id) {
			$this->save($id);
			$this->assertSame('Saved', $this->read()[$id]['Name']);
			[, $R] = $this->rejected($id);
			$this->assertSame('duplicate', $R['GroupIdError']);
			$this->assertSame('Saved', $this->read()[$id]['Name']);
			$this->save('', $id, 0);
			$this->assertSame('0', $this->read()[$id]['PAGE']['D']['admin__']['Active']);
		}
	}

	public function testGroupCanBeCreatedWithoutChangedFields(): void {
		$this->save('empty-group', null, 1, true);
		$this->assertArrayHasKey('empty-group', $this->read());
	}

	public function testNewActionOnGetDisplaysEmptyGroupWithoutSaving(): void {
		$C = $this->C;
		$D = [];
		$R = ['ACTION' => 'new'];
		$F = [];
		$method = $_SERVER['REQUEST_METHOD'] ?? null;
		$_SERVER['REQUEST_METHOD'] = 'GET';
		include __DIR__ . '/../system/admin__user_group.edit.php';
		if ($method === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $method;
		$this->assertSame('new', $R['Id']);
		$this->assertArrayHasKey('new', $D['USER_GROUP']['D']);
		$this->assertSame([], $this->read());
	}

	public function testDuplicateAndInvalidIdsDoNotOverwriteAndKeepDraft(): void {
		$data = ['USER_GROUP' => ['D' => ['existing' => ['Name' => 'Original']]]];
		$this->db->set_object($data);
		foreach (['existing' => 'duplicate', 'bad[id]' => 'invalid'] as $id => $expected) {
			[$D, $R] = $this->rejected($id);
			$this->assertSame($expected, $R['GroupIdError']);
			$this->assertSame('Draft', $D['USER_GROUP']['D']['new']['Name']);
			$this->assertSame(1, $D['USER_GROUP']['D']['new']['PAGE']['D']['admin__']['Active']);
			$this->assertContains('admin__', $R['GroupRights']);
		}
		$this->assertSame('Original', $this->read()['existing']['Name']);
	}

	public function testEditingKeepsOtherRightsAndShowsUnavailableOnes(): void {
		$data = ['USER_GROUP' => ['D' => ['staff' => ['Name' => 'Old', 'PAGE' => ['D' => ['removed__page' => ['Active' => 1]]]]]]];
		$this->db->set_object($data);
		$this->save('', 'staff');
		$group = $this->read()['staff'];
		$this->assertSame('Saved', $group['Name']);
		$this->assertSame('1', $group['PAGE']['D']['removed__page']['Active']);
		$this->assertSame('1', $group['PAGE']['D']['admin__']['Active']);
		$C = $this->C;
		$D = [];
		$R = ['Id' => 'staff'];
		$F = [];
		$_SERVER['REQUEST_METHOD'] = 'GET';
		include __DIR__ . '/../system/admin__user_group.edit.php';
		$this->assertContains('removed__page', $R['GroupRights']);
		$this->assertContains('admin__user_group.list', $R['GroupRights']);
		$this->assertContains('get_file', $R['GroupRights']);
		$this->assertContains('error.403', $R['GroupRights']);
	}

	public function testDeleteOccursOnPostOnlyAlongsideOtherChanges(): void {
		$data = ['USER_GROUP' => ['D' => ['a' => ['Active' => 1], 'b' => ['Active' => 1]]]];
		$this->db->set_object($data);
		$C = $this->C;
		$method = $_SERVER['REQUEST_METHOD'] ?? null;
		foreach (['GET', 'POST'] as $request) {
			$D = ['USER_GROUP' => ['D' => ['a' => ['Active' => 0]]]];
			$R = ['ACTION' => 'save', 'DeleteGroup' => ['b']];
			$F = [];
			$_SERVER['REQUEST_METHOD'] = $request;
			include __DIR__ . '/../system/admin__user_group.list.php';
			if ($request === 'GET') $this->assertArrayHasKey('b', $this->read());
		}
		if ($method === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $method;
		$this->assertArrayNotHasKey('b', $this->read());
		$this->assertSame('0', $this->read()['a']['Active']);
	}
}
