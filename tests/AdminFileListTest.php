<?php
namespace fremeo\core\tests;

use fremeo\core\File;
use fremeo\core\Container;
use fremeo\core\Security;
use PHPUnit\Framework\TestCase;
use phploader\CData;
use Symfony\Component\Filesystem\Filesystem;

/** Integrationstest: admin__file.list.php lädt nur über File->add() hoch und zeigt keine Bibliotheken. */
class AdminFileListTest extends TestCase {

	private string $tmp;
	private string $oldCwd;
	private Container $C;

	protected function setUp(): void {
		$this->tmp = sys_get_temp_dir() . '/fremeo_filelist_' . uniqid();
		mkdir($this->tmp);
		$this->oldCwd = getcwd();
		chdir($this->tmp); // File arbeitet mit relativen Pfaden (data/...)

		$db = new CData(['DB' => ['FILENAME' => "{$this->tmp}/a.db", 'FILENAME_C' => "{$this->tmp}/a_c.db"]]);
		$db->registerPattern(['FILE' => [
			'Name' => ['Type' => 'text'], 'Size' => ['Type' => 'number'], 'Extension' => ['Type' => 'text'], 'Active' => ['Type' => 'checkbox'],
		]]);

		$this->C = new Container();
		$this->C->set('Filesystem', new Filesystem());
		$this->C->set('CData', $db, 'fremeo/a');
		// File mit Upload-Freigabe für normale Dateien (is_uploaded_file ist in Tests immer false)
		$file = new class($this->C, 'fremeo/a') extends File {
			protected function isUpload(string $tmp): bool {
				return is_file($tmp);
			}
		};
		$this->C->set('File', $file, 'fremeo/a');
	}

	protected function tearDown(): void {
		unset($this->C);
		gc_collect_cycles();
		chdir($this->oldCwd);
		(new Filesystem())->remove($this->tmp);
	}

	private function upload(array $names): array {
		$up = ['name' => [], 'tmp_name' => []];
		foreach ($names as $i => $name) {
			$tmp = "{$this->tmp}/up{$i}";
			file_put_contents($tmp, "inhalt-{$i}-{$name}");
			$up['name'][] = $name;
			$up['tmp_name'][] = $tmp;
		}
		return $up;
	}

	/** Führt die Seite aus und gibt $D zurück ($D['R'] verweist wie im Core auf $R). */
	private function page(string $action, ?string $moduleId, array $files = [], array $delete = []): array {
		$C = &$this->C;
		$D = ['ACTION' => $action, 'MODULE' => ['D' => [
			'fremeo/a'          => ['Type' => 'module'],
			'phploader/cdata'   => ['Type' => 'library'],
			'fremeo/ohne'       => ['Type' => 'module'],
		]]];
		$R = ['activeModuleId' => $moduleId, 'delete' => $delete];
		$D['R'] = &$R;
		$_FILES = $files ? ['file' => $files] : [];
		(function () use (&$C, &$D, &$R) {
			include __DIR__ . '/../system/admin__file.list.php';
		})();
		return $D;
	}

	private function storedFiles(): array {
		$dir = "{$this->tmp}/data/fremeo~a/file";
		return is_dir($dir) ? array_map('basename', glob("$dir/*")) : [];
	}

	private function queueRequest(array $request): array {
		$request['directory'] = $this->tmp;
		$command = [PHP_BINARY, '-d', 'display_errors=0', __DIR__ . '/fixtures/AdminFileListQueue.php', json_encode($request, JSON_THROW_ON_ERROR)];
		$process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		$this->assertIsResource($process);
		fclose($pipes[0]);
		$output = stream_get_contents($pipes[1]);
		$error = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$this->assertSame(0, proc_close($process), $error);
		$parts = explode("\n", trim($output));
		$this->assertCount(2, $parts, $output);
		return [json_decode($parts[0], true, 512, JSON_THROW_ON_ERROR), json_decode($parts[1], true, 512, JSON_THROW_ON_ERROR)['status']];
	}

	public function testQueueUploadsMoreThanTwentyFilesIndividuallyWithSecureNames(): void {
		[$reply, $status] = $this->queueRequest([]);
		$this->assertSame(200, $status);
		$this->assertSame(['saved' => true, 'received' => 0], $reply);
		$uploads = $this->upload(array_map(static fn($i) => "image{$i}.jpg", range(1, 25)));
		foreach ($uploads['name'] as $i => $name) {
			[$reply, $status] = $this->queueRequest(['only' => true, 'secure' => true, 'files' => [
				'name' => [$name], 'tmp_name' => [$uploads['tmp_name'][$i]],
			]]);
			$this->assertSame(200, $status);
			$this->assertSame(['saved' => true, 'received' => 1], $reply);
		}
		$this->assertCount(25, $this->storedFiles());
	}

	public function testQueueRejectsInvalidRequestsWithoutSavingFiles(): void {
		$files = $this->upload(['invalid.txt', 'other.jpg']);
		foreach ([
			[['token' => 'wrong'], 403],
			[['method' => 'GET'], 403],
			[['module' => '../invalid'], 400],
			[['action' => 'save'], 400],
			[['only' => true], 400],
			[['only' => true, 'files' => $files], 400],
			[['only' => true, 'files' => ['name' => [$files['name'][0]], 'tmp_name' => [$files['tmp_name'][0]]]], 400],
		] as [$request, $expected]) {
			[$reply, $status] = $this->queueRequest($request);
			$this->assertSame($expected, $status);
			$this->assertArrayHasKey('error', $reply);
		}
		$this->assertSame([], $this->storedFiles());
	}

	public function testUploadStoresFileThroughFileService(): void {
		$D = $this->page('upload', 'fremeo/a', $this->upload(['bild.jpg']));

		$this->assertCount(1, $this->storedFiles());
		$entries = $D['MODULE']['D']['fremeo/a']['FILE']['D'];
		$this->assertCount(1, $entries);
		$this->assertSame('jpg', array_values($entries)[0]['Extension']);
	}

	public function testMultipleUploadRequestsStoreMoreThanTwentyImages(): void {
		$uploads = $this->upload(array_map(static fn($i) => "image{$i}.jpg", range(1, 25)));
		foreach ($uploads['name'] as $i => $name) {
			$this->page('upload', 'fremeo/a', [
				'name' => [$name],
				'tmp_name' => [$uploads['tmp_name'][$i]],
			]);
		}
		$this->assertCount(25, $this->storedFiles());
	}

	public function testUploadAcceptsRegisteredSecurityName(): void {
		$security = new Security();
		$this->C->set('Security', $security);
		$name = $security->getSecurityD('file');
		$security->registerSecurityD('file');
		$upload = $this->upload(['secure.png']);
		$_FILES = ['SD' => ['name' => [$name => $upload['name']], 'tmp_name' => [$name => $upload['tmp_name']]]];
		$C = $this->C;
		$D = ['MODULE' => ['D' => ['fremeo/a' => ['Type' => 'module']]]];
		$R = ['ACTION' => 'upload', 'activeModuleId' => 'fremeo/a'];
		include __DIR__ . '/../system/admin__file.list.php';
		$this->assertCount(1, $this->storedFiles());
	}

	public function testExecutableAndTrickyExtensionsAreRejected(): void {
		$this->page('upload', 'fremeo/a', $this->upload(['shell.php', 'shell.PHTML', 'x.php::$DATA', 'noext', 'ok.txt', 'ok.jpg']));

		$this->assertCount(1, $this->storedFiles());
		$this->assertStringEndsWith('.jpg', $this->storedFiles()[0]);
	}

	public function testModuleIdCannotBeUsedAsPath(): void {
		$this->page('upload', '..', $this->upload(['x.jpg']));
		$this->page('upload', '../x', $this->upload(['y.jpg']));
		$this->page('upload', 'fremeo/ohne', $this->upload(['z.jpg']));

		$this->assertDirectoryDoesNotExist("{$this->tmp}/file");
		$this->assertDirectoryDoesNotExist("{$this->tmp}/data/x");
		$this->assertSame([], $this->storedFiles());
	}

	public function testLibrariesAndModulesWithoutFileServiceAreNotListed(): void {
		$D = $this->page('', null);

		$this->assertSame(['fremeo/a'], $D['R']['FileModules']);
		$this->assertArrayNotHasKey('FILES_ADMIN', $D); // $D bleibt die Datenbankstruktur
	}

	public function testMarkedFilesAreDeletedOnSaveWithEntryAndFile(): void {
		$D = $this->page('upload', 'fremeo/a', $this->upload(['a.jpg', 'b.png']));
		$ids = array_keys($D['MODULE']['D']['fremeo/a']['FILE']['D']);
		$this->assertCount(2, $ids);

		$D = $this->page('save', 'fremeo/a', [], ['fremeo/a' => [$ids[0]]]);

		$this->assertCount(1, $this->storedFiles());
		$this->assertSame([$ids[1]], array_keys($D['MODULE']['D']['fremeo/a']['FILE']['D']));
	}

	public function testNothingIsDeletedWithoutSave(): void {
		$D = $this->page('upload', 'fremeo/a', $this->upload(['a.jpg']));
		$id = array_key_first($D['MODULE']['D']['fremeo/a']['FILE']['D']);

		$this->page('', 'fremeo/a', [], ['fremeo/a' => [$id]]);

		$this->assertCount(1, $this->storedFiles());
	}

	public function testInvalidDeleteIdsAndUnknownModulesAreIgnored(): void {
		$this->page('upload', 'fremeo/a', $this->upload(['a.jpg']));

		$this->page('save', 'fremeo/a', [], ['fremeo/a' => ['../x', "1' OR '1'='1", ['array']], 'fremeo/unbekannt' => ['x'], '..' => ['x']]);

		$this->assertCount(1, $this->storedFiles());
	}
}
