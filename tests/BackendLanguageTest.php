<?php
namespace fremeo\core\tests;

use fremeo\core\BackendLanguage;
use fremeo\core\Container;
use fremeo\core\Setting;
use phploader\CData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class BackendLanguageTest extends TestCase {
	public function testUserPreferenceBrowserNegotiationAndDisabledLanguage(): void {
		$dir = sys_get_temp_dir() . '/fremeo_backend_language_' . bin2hex(random_bytes(6));
		$fs = new Filesystem();
		$fs->mkdir($dir);
		$C = new Container();
		$db = new CData(['DB' => ['FILENAME' => $dir . '/data.db', 'FILENAME_C' => $dir . '/cache.db']]);
		$db->registerPattern(require __DIR__ . '/../system/default/default.global.pattern.php');
		$db->registerPattern(require __DIR__ . '/../system/default/default.pattern.php');
		$C->set('CData', $db, 'fremeo/core');
		$D = ['MODULE' => ['D' => ['fremeo/core' => ['INFO' => ['ModulDir' => dirname(__DIR__)]]]]];
		$C->set('Setting', new Setting($C, $D));
		$language = new BackendLanguage($C);
		try {
			$this->assertSame(['DE', 'EN'], $language->getEnabled());
			$this->assertSame('DE', $language->resolve(null, 'fr-FR, de-CH;q=0.8, en;q=0.5'));
			$this->assertSame('EN', $language->resolve(null, 'de;q=0, en;q=0.5'));
			$this->assertSame('EN', $language->resolve(null, 'fr-FR'));
			$this->assertSame('EN', $language->resolve(null));
			$data['USER']['D']['a'] = ['Active' => 1, 'LanguageId' => 'DE'];
			$db->set_object($data);
			$this->assertSame('DE', $language->resolve('a', 'en'));
			$C['Setting']->set('fremeo/core', 'backend_languages', 'EN|FR');
			$this->assertSame('EN', $language->resolve('a', 'fr'));
			$this->assertSame('FR', $language->resolve(null, 'fr-CA, en;q=0.5'));
			$data['USER']['D']['a']['LanguageId'] = '';
			$db->set_object($data);
			$this->assertSame('FR', $language->resolve('a', 'fr-CA'));
		} finally {
			unset($language, $db, $C);
			gc_collect_cycles();
			$fs->remove($dir);
		}
	}

	public function testSettingsRequireEnglishWithoutChangingOtherValues(): void {
		$dir = sys_get_temp_dir() . '/fremeo_backend_settings_' . bin2hex(random_bytes(6));
		$fs = new Filesystem();
		$fs->mkdir($dir);
		$C = new Container();
		$db = new CData(['DB' => ['FILENAME' => $dir . '/data.db', 'FILENAME_C' => $dir . '/cache.db']]);
		$db->registerPattern(require __DIR__ . '/../system/default/default.global.pattern.php');
		$C->set('CData', $db, 'fremeo/core');
		$C->set('LanguageCatalog', new \fremeo\core\LanguageCatalog());
		$C->set('Template', new class {
			public function getThemeOptions(string $module): array { return []; }
			public function getThemeSelection(string $module): array { return ['Key' => 'basic']; }
		});
		$D = ['MODULE' => ['D' => ['fremeo/core' => [
			'Active' => 1,
			'INFO' => ['Type' => 'core', 'ModulDir' => dirname(__DIR__)],
			'SETTING' => ['D' => ['backend_languages' => ['Value' => 'DE']]],
		]]]];
		$C->set('Setting', new Setting($C, $D));
		$method = $_SERVER['REQUEST_METHOD'] ?? null;
		$_SERVER['REQUEST_METHOD'] = 'POST';
		try {
			$R = ['ACTION' => 'save', 'BackendLanguage' => 'EN'];
			$F = [];
			include __DIR__ . '/../system/admin__setting.list.php';
			$this->assertNotEmpty($R['SettingError']);
			$this->assertSame(
				$C['LanguageCatalog']->getOptions('EN'),
				$R['SETTING_VIEW']['global']['Children']['language']['Items'][0]['Meta']['Options']
			);
			$this->assertSame('DE|EN', $C['Setting']->get('fremeo/core', 'backend_languages'));
			$D['MODULE']['D']['fremeo/core']['SETTING']['D']['backend_languages']['Value'] = 'EN|FR';
			$R = ['ACTION' => 'save'];
			include __DIR__ . '/../system/admin__setting.list.php';
			$this->assertSame([], $R['SettingError']);
			$this->assertSame('EN|FR', $C['Setting']->get('fremeo/core', 'backend_languages'));
			$this->assertSame('DE|EN', $C['Setting']->get('fremeo/core', 'enable_languages'));
		} finally {
			if ($method === null) unset($_SERVER['REQUEST_METHOD']);
			else $_SERVER['REQUEST_METHOD'] = $method;
			unset($walk, $item, $view, $aSetting, $aConf, $D, $db, $C);
			gc_collect_cycles();
			$fs->remove($dir);
		}
	}
}
