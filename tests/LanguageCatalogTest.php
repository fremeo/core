<?php
namespace fremeo\core\tests;

use fremeo\core\Container;
use fremeo\core\LanguageCatalog;
use fremeo\core\Setting;
use phploader\CData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class LanguageCatalogTest extends TestCase {
	public function testCatalogIsIndependentOfTranslationsAndProvidesLocalizedOptions(): void {
		$catalog = new LanguageCatalog();
		$codes = ['DE', 'EN', 'FR', 'ES', 'IT', 'PT', 'NL', 'PL', 'CS', 'SV', 'DA', 'TR', 'RU', 'UK'];
		$this->assertSame($codes, $catalog->getCodes());
		$german = $catalog->getOptions('DE');
		$english = $catalog->getOptions('EN');
		$this->assertSame($codes, array_map(static fn ($option) => explode('|', $option, 2)[0], $german));
		$this->assertContains('DE|' . \Locale::getDisplayLanguage('de', 'de'), $german);
		$this->assertContains('FR|' . \Locale::getDisplayLanguage('fr', 'de') . ' (' . \Locale::getDisplayLanguage('fr', 'fr') . ')', $german);
		$this->assertContains('FR|' . \Locale::getDisplayLanguage('fr', 'en') . ' (' . \Locale::getDisplayLanguage('fr', 'fr') . ')', $english);
		$this->assertSame($german, $catalog->getOptions());
	}

	public function testExistingSettingUsesCatalogAndRetainsStoredSelection(): void {
		$dir = sys_get_temp_dir() . '/fremeo_language_catalog_' . bin2hex(random_bytes(8));
		$fs = new Filesystem();
		$fs->mkdir($dir);
		$C = new Container();
		$db = new CData(['DB' => ['FILENAME' => $dir . '/data.db', 'FILENAME_C' => $dir . '/cache.db']]);
		$db->registerPattern(require __DIR__ . '/../system/default/default.global.pattern.php');
		$C->set('CData', $db, 'fremeo/core');
		$C->set('LanguageCatalog', new LanguageCatalog());
		$D = ['MODULE' => ['D' => ['fremeo/core' => ['INFO' => ['ModulDir' => dirname(__DIR__)]]]]];
		$setting = new Setting($C, $D);

		try {
			$config = (static fn () => include __DIR__ . '/../system/default/default.config.php')();
			$this->assertSame($C['LanguageCatalog']->getOptions(), $config['SETTING']['enable_languages']['Options']($C));
			$this->assertSame('DE|EN', $setting->get('fremeo/core', 'enable_languages'));
			$this->assertTrue($setting->set('fremeo/core', 'enable_languages', 'DE|EN|FR'));
			$this->assertSame('DE|EN|FR', $setting->get('fremeo/core', 'enable_languages'));
		} finally {
			unset($setting, $db, $C);
			gc_collect_cycles();
			$fs->remove($dir);
		}
	}
}
