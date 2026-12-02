<?php

require __DIR__ . '/../../vendor/autoload.php';

use fremeo\core\Container;
use fremeo\core\File;
use fremeo\core\Security;
use phploader\CData;
use Symfony\Component\Filesystem\Filesystem;

$request = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);
chdir($request['directory']);
$C = new Container();
$C->set('Filesystem', new Filesystem());
$db = new CData(['DB' => ['FILENAME' => $request['directory'] . '/queue.db', 'FILENAME_C' => $request['directory'] . '/queue_c.db']]);
$db->registerPattern(['FILE' => [
	'Name' => ['Type' => 'text'], 'Size' => ['Type' => 'number'], 'Extension' => ['Type' => 'text'], 'Active' => ['Type' => 'checkbox'],
]]);
$C->set('CData', $db, 'fremeo/a');
$C->set('File', new class($C, 'fremeo/a') extends File {
	protected function isUpload(string $tmp): bool {
		return is_file($tmp);
	}
}, 'fremeo/a');
$security = new Security();
$C->set('Security', $security);
$hash = $security->getSecurityD('file');
$security->registerSecurityD('file');
$_SESSION['FileListUploadToken'] = 'test-upload-token';
$_SERVER['REQUEST_METHOD'] = $request['method'] ?? 'POST';
$R = [
	'ACTION' => $request['action'] ?? 'upload',
	'activeModuleId' => $request['module'] ?? 'fremeo/a',
	'UploadQueue' => '1',
	'UploadToken' => $request['token'] ?? 'test-upload-token',
	'UploadOnly' => !empty($request['only']) ? '1' : '0',
];
$D = ['MODULE' => ['D' => ['fremeo/a' => ['Type' => 'module']]]];
$_FILES = [];
if (isset($request['files'])) {
	if (!empty($request['secure'])) {
		foreach ($request['files'] as $key => $value) $_FILES['SD'][$key][$hash] = $value;
	} else {
		$_FILES['file'] = $request['files'];
	}
}
register_shutdown_function(static function (): void {
	echo "\n" . json_encode(['status' => http_response_code() ?: 200], JSON_THROW_ON_ERROR);
});
include __DIR__ . '/../../system/admin__file.list.php';
