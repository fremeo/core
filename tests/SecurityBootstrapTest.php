<?php
namespace fremeo\core\tests;

use fremeo\core\Security;
use phploader\CData;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class SecurityBootstrapTest extends TestCase {
	private function boot(?string $value, bool $expected): void {
		$tmp = sys_get_temp_dir() . '/fremeo_security_boot_' . bin2hex(random_bytes(6)) . '/';
		mkdir($tmp);
		define('PROJECT_ROOT', $tmp);
		$_SERVER['SCRIPT_NAME'] = '/index.php';
		$_REQUEST = [];
		$_SESSION = [];
		try {
			$db = new CData(['DB' => ['FILENAME' => $tmp . 'data/fremeo~core/data.db', 'FILENAME_C' => $tmp . 'data_c/fremeo~core/data.db']]);
			$db->registerPattern(require __DIR__ . '/../system/default/default.global.pattern.php');
			if ($value !== null) {
				$data = ['SETTING' => ['D' => ['security_enable_hash_input_names' => ['Value' => $value]]]];
				$db->set_object($data);
			}
			unset($db);
			$security = new Security();
			$name = $security->registerSecurityD('D[SEARCH]');
			$hash = substr($name, 3, -1);
			$_REQUEST = $expected ? ['SD' => [$hash => 'Suchtext']] : ['D' => ['SEARCH' => 'Suchtext']];
			$_REQUEST['R']['ACTION'] = 'login';
			chdir(dirname(__DIR__, 5));
			require __DIR__ . '/../init.php';
			$this->assertSame($expected, $C['Security']->SecurityActive);
			$this->assertSame('Suchtext', $D['SEARCH']);
			$this->assertSame('login', $R['ACTION']);
			$this->assertArrayNotHasKey('ACTION', $D);
			foreach (['D[SEARCH]', 'D[MODULE][D][fremeo/core][SETTING][D][theme][Value]'] as $path) {
				$name = $C['Security']->registerSecurityD($path);
				if ($expected) $this->assertMatchesRegularExpression('/^SD\[[0-9]+\]$/', $name);
				else $this->assertSame($path, $name);
			}
		} finally {
			unset($D, $C, $security, $db);
			gc_collect_cycles();
			(new Filesystem())->remove($tmp);
		}
	}

	public function testDefaultEnablesHashingBeforeModuleScan(): void {
		$this->boot(null, true);
	}

	public function testExplicitEnabledSettingHashesNames(): void {
		$this->boot('1', true);
	}

	public function testExplicitDisabledSettingKeepsPatternNames(): void {
		$this->boot('0', false);
	}
}
