<?php
namespace fremeo\core\tests;

use fremeo\core\Container;
use fremeo\core\Template;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class TemplateTest extends TestCase {

	private string $tmp;
	private array $modules;
	private Template $template;
	private Container $C;
	private array $D;

	protected function setUp(): void {
		$this->tmp = str_replace('\\', '/', sys_get_temp_dir()) . '/fremeo_template_' . bin2hex(random_bytes(8));
		$this->modules = [];
		$this->C = new Container();
		$this->D = [];
		$this->template = new Template($this->C, $this->D);
		foreach (['core' => 'core', 'frontend' => 'template', 'extension' => 'template', 'page' => 'module', 'library' => 'library'] as $name => $type) {
			$dir = "{$this->tmp}/$name";
			mkdir("$dir/system/template", 0777, true);
			$this->modules["test/$name"] = ['Type' => $type, 'INFO' => ['Type' => $type, 'ModulDir' => $dir]];
		}

		foreach ([
			'core/index' => '<root>{block name="body"}root{/block}</root>',
			'core/index__index' => '{block name="body"}common{/block}',
			'core/index__admin' => '{block name="body"}admin:{block name="content"}empty{/block}{/block}',
			'frontend/index__frontend' => '{block name="body"}frontend:{block name="content"}empty{/block}{/block}',
			'page/frontend__article' => '{block name="content"}article{/block}',
			'page/admin__article' => '{block name="content"}admin-article{/block}',
		] as $entry => $tpl) {
			[$module, $name] = explode('/', $entry);
			$this->write($module, "$name.tpl", $tpl);
			$this->write($module, "$name.php", '<?php $R["Trace"][] = ' . var_export($entry, true) . ';');
		}
	}

	protected function tearDown(): void {
		(new Filesystem())->remove($this->tmp);
	}

	private function write(string $module, string $file, string $content): string {
		$folder = str_ends_with($file, '.tpl') ? 'system/template' : 'system';
		$path = "{$this->tmp}/$module/$folder/$file";
		file_put_contents($path, $content);
		return $path;
	}

	private function registerLanguage(\Smarty $smarty): void {
		require_once __DIR__ . '/../system/core/smarty_plugin/compiler.i18n.php';
		$groups = require __DIR__ . '/../system/template/language/de.php';
		$plugin = new \Smarty_I18n('de', static function ($key) use ($groups) {
			foreach ($groups as $texts) if (array_key_exists($key, $texts)) return $texts[$key];
			throw new \RuntimeException("Unbekannter Sprachschluessel: $key");
		});
		$smarty->registerPlugin(\Smarty::PLUGIN_COMPILER, 'i18n', [$plugin, 'compile']);
	}

	public function testAdminSidebarSupportsCompactIconsAndScrollableFlyouts(): void {
		$smarty = new \Smarty();
		$this->registerLanguage($smarty);
		$smarty->setCompileDir($this->tmp);
		$html = $smarty->fetch(__DIR__ . '/../system/template/index__admin.tpl');
		$this->assertStringContainsString('aria-controls="admin-sidebar"', $html);
		$this->assertStringContainsString('id="admin-sidebar"', $html);
		$this->assertStringContainsString('aria-label="Administration"', $html);
		$this->assertStringContainsString('id="toggleSidebar"', $html);
		$this->assertStringNotContainsString('toggleButton', $html);
		$this->assertSame(1, substr_count($html, 'href="?R[Page]=admin__setting.list&R[ModuleId]=fremeo/core#submenu5"'));
		$this->assertStringNotContainsString('> Menu</a>', $html);
		$css = file_get_contents(__DIR__ . '/../system/template/theme/basic/css/admin.css');
		$this->assertStringNotContainsString('.sidebar.collapsed', $css);
		$this->assertStringContainsString('overflow-y: auto;', $css);
		$this->assertStringContainsString('max-height: calc(100vh - 16px)', $css);
		$this->assertStringContainsString('.sidebar-flyout', $css);
		$js = file_get_contents(__DIR__ . '/../system/template/theme/basic/js/admin.js');
		$this->assertStringNotContainsString('removeAttribute', $js);
		$this->assertStringContainsString('heading.textContent = label', $js);
		$this->assertStringContainsString('link.title = menu ? "" : label', $js);
		$this->assertStringContainsString('menu.style.left = link.getBoundingClientRect().right', $js);
		$this->assertStringContainsString('setTimeout(closeFlyout, 200)', $js);
		$this->assertStringContainsString('sessionStorage.getItem("fremeo.admin.sidebar.compact")', $js);
		$this->assertStringContainsString('sessionStorage.setItem("fremeo.admin.sidebar.compact"', $js);
		$this->assertStringNotContainsString('id="workspace-action-bar"', $html);
		$this->assertStringNotContainsString('id="admin-action-bar"', $html);
	}

	public function testAdminNavigationUsesSelectedLanguage(): void {
		require_once __DIR__ . '/../system/core/smarty_plugin/compiler.i18n.php';
		$smarty = new \Smarty();
		$smarty->setCompileDir($this->tmp);
		foreach (['de' => ['Benutzer', 'Einstellungen', 'Navigation erweitern'], 'en' => ['Users', 'Settings', 'Expand navigation']] as $locale => $expected) {
			$groups = require __DIR__ . "/../system/template/language/$locale.php";
			$plugin = new \Smarty_I18n($locale, static function ($key) use ($groups) {
				foreach ($groups as $texts) if (array_key_exists($key, $texts)) return $texts[$key];
				throw new \RuntimeException("Unknown language key: $key");
			});
			$smarty->unregisterPlugin(\Smarty::PLUGIN_COMPILER, 'i18n');
			$smarty->registerPlugin(\Smarty::PLUGIN_COMPILER, 'i18n', [$plugin, 'compile']);
			$smarty->compile_id = $locale;
			$html = $smarty->fetch(__DIR__ . '/../system/template/index__admin.tpl');
			foreach ($expected as $text) $this->assertStringContainsString($text, $html);
			$this->assertStringContainsString('data-expand-label=', $html);
		}
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testCoreSettingsUseBackendLanguageWithoutChangingOtherModuleLabels(): void {
		if (!defined('SCRIPT_NAME')) define('SCRIPT_NAME', '/test/');
		require_once __DIR__ . '/../system/core/smarty_plugin/compiler.i18n.php';
		$security = new \fremeo\core\Security();
		$security->SecurityActive = false;
		$this->C->set('Security', $security);
		$smarty = new \Smarty();
		$smarty->setCompileDir($this->tmp);
		$smarty->addTemplateDir(__DIR__ . '/../system/template/');
		$smarty->error_reporting = E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED & ~E_USER_DEPRECATED;
		$items = [];
		foreach (['backend_languages', 'theme_minify_css', 'theme_css_basic'] as $key) {
			$items[] = ['Module' => 'fremeo/core', 'Key' => $key, 'Value' => '',
				'Meta' => ['Label' => 'Original', 'Description' => 'Original description', 'InputType' => 'text', 'Options' => []]];
		}
		$items[] = ['Module' => 'test/other', 'Key' => 'theme_minify_css', 'Value' => '',
			'Meta' => ['Label' => 'Other module label', 'Description' => 'Other module description', 'InputType' => 'text', 'Options' => []]];
		$smarty->assign('D', ['C' => $this->C, 'R' => [
			'SETTING_VIEW' => ['security' => ['Items' => $items]],
			'SettingError' => [['Code' => 'backend_languages'], ['Code' => 'theme', 'Module' => '<module>']],
		]]);
		$tpl = __DIR__ . '/../system/template/';
		foreach ([
			'de' => ['Backend-Sprachen', 'CSS minimieren', 'Eigenes CSS: basic', 'Sicherheit', 'Englisch muss'],
			'en' => ['Backend languages', 'Minify CSS', 'Custom CSS: basic', 'Security', 'English must'],
		] as $locale => $expected) {
			$groups = require __DIR__ . "/../system/template/language/$locale.php";
			$plugin = new \Smarty_I18n($locale, static function ($key) use ($groups) {
				foreach ($groups as $texts) if (array_key_exists($key, $texts)) return $texts[$key];
				throw new \RuntimeException("Unknown language key: $key");
			});
			$smarty->unregisterPlugin(\Smarty::PLUGIN_COMPILER, 'i18n');
			$smarty->registerPlugin(\Smarty::PLUGIN_COMPILER, 'i18n', [$plugin, 'compile']);
			$smarty->compile_id = $locale;
			$html = $smarty->fetch("extends:{$tpl}index__index.tpl|{$tpl}index__admin.tpl|{$tpl}admin__setting.list.tpl|{$tpl}include/input.tpl");
			foreach ($expected as $text) $this->assertStringContainsString($text, $html);
			$this->assertStringContainsString('Other module label', $html);
			$this->assertStringContainsString('Other module description', $html);
			$this->assertStringContainsString('&lt;module&gt;', $html);
			$this->assertStringNotContainsString('<module>', $html);
		}
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testSettingsFooterIsOutsideScrollableForm(): void {
		if (!defined('SCRIPT_NAME')) define('SCRIPT_NAME', '/test/');
		$security = new \fremeo\core\Security();
		$security->SecurityActive = false;
		$this->C->set('Security', $security);
		$smarty = new \Smarty();
		$this->registerLanguage($smarty);
		$smarty->setCompileDir($this->tmp);
		$smarty->error_reporting = E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED & ~E_USER_DEPRECATED;
		$smarty->addTemplateDir(__DIR__ . '/../system/template/');
		$smarty->assign('D', ['C' => $this->C, 'R' => ['SETTING_VIEW' => [
			'default' => ['Items' => [[
				'Module' => 'fremeo/core', 'Key' => 'test', 'Value' => 'Value',
				'Meta' => ['Label' => 'Test', 'Description' => '', 'InputType' => 'text', 'Options' => []],
			]]],
		]]]);
		$tpl = __DIR__ . '/../system/template/';
		$html = $smarty->fetch("extends:{$tpl}index__index.tpl|{$tpl}index__admin.tpl|{$tpl}admin__setting.list.tpl|{$tpl}include/input.tpl");
		$smarty->clearAllAssign();
		$this->assertStringContainsString('id="setting-list-form"', $html);
		$this->assertStringContainsString('form="setting-list-form"', $html);
		$this->assertStringContainsString('>Speichern</button>', $html);
		$this->assertStringContainsString('>Abbrechen</a>', $html);
		$this->assertStringContainsString('bg-body-tertiary border-top', $html);
		$this->assertLessThan(strpos($html, 'form="setting-list-form"'), strpos($html, '</form>'));
		$this->assertStringNotContainsString('id="admin-action-bar"', $html);
		$document = new \DOMDocument();
		$previous = libxml_use_internal_errors(true);
		try {
			$document->loadHTML($html);
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
		$xpath = new \DOMXPath($document);
		$this->assertSame(1, $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " content-wrapper ")]//*[@id="footer"]//*[@form="setting-list-form"]')->length);
	}

	public function testWorkspaceRendersFullPageAndFragmentWithoutAdminFrame(): void {
		if (!defined('SCRIPT_NAME')) define('SCRIPT_NAME', '/test/');
		$smarty = new \Smarty();
		$this->registerLanguage($smarty);
		$smarty->setCompileDir($this->tmp);
		$smarty->addTemplateDir(__DIR__ . '/../system/template/');
		$smarty->registerPlugin(\Smarty::PLUGIN_MODIFIER, 'strstr', 'strstr');
		$this->write('core', 'workspace__fixture.tpl', '{block name="workspace_navigation"}<a data-workspace-ajax href="?test">Test</a>{/block}{block name="inner_body"}<form id="save"></form>{/block}');
		$tpl = __DIR__ . '/../system/template/';
		$chain = "extends:{$tpl}index__index.tpl|{$tpl}index__workspace.tpl|{$this->tmp}/core/system/template/workspace__fixture.tpl|{$tpl}include/input.tpl";
		$smarty->assign('D', ['R' => ['WorkspaceFragment' => false]]);
		$html = $smarty->fetch($chain);
		$this->assertStringContainsString('<html', $html);
		$this->assertStringContainsString('data-workspace-ajax', $html);
		$this->assertStringContainsString('id="workspace-action-ok"', $html);
		$this->assertStringContainsString('id="save"', $html);
		$this->assertStringNotContainsString('id="admin-sidebar"', $html);
		$smarty->assign('D', ['R' => ['WorkspaceFragment' => true]]);
		$fragment = $smarty->fetch($chain);
		$this->assertStringContainsString('data-workspace-fragment', $fragment);
		$this->assertStringContainsString('id="save"', $fragment);
		$this->assertStringNotContainsString('<html', $fragment);
		$this->assertStringNotContainsString('workspace-action-bar', $fragment);
		$this->assertStringNotContainsString('data-workspace-ajax', $fragment);
	}

	public function testInactiveModulesAndTheirTemplateExtensionsAreExcluded(): void {
		$this->modules['test/page']['Active'] = 0;
		$this->assertSame([], $this->template->getExtends($this->modules, 'test/page', 'frontend__article')['tpl']);
		$this->modules['test/page']['Active'] = 1;
		$this->modules['test/frontend']['Active'] = 0;
		$chain = $this->template->getExtends($this->modules, 'test/page', 'frontend__article');
		$this->assertNotContains("{$this->tmp}/frontend/system/template/index__frontend.tpl", $chain['tpl']);
		$this->modules['test/frontend__child'] = ['Active' => 1, 'INFO' => ['Type' => 'template', 'ModulDir' => "{$this->tmp}/child"]];
		(new Filesystem())->dumpFile("{$this->tmp}/child/composer.json", json_encode([
			'extra' => ['module-parent' => 'test/frontend'], 'require' => ['test/frontend' => '*'],
		]));
		$this->assertArrayNotHasKey('test/frontend__child', $this->template->getThemeModules($this->modules));
		$this->modules['test/core']['Active'] = 0;
		$this->assertArrayHasKey('test/core', $this->template->getThemeModules($this->modules));
		$this->assertNotEmpty($this->template->getExtends($this->modules, 'test/core', 'admin__article')['tpl']);
	}
	public function testRootPageKeepsItsOwnOptionalPhp(): void {
		$tpl = "{$this->tmp}/core/system/template/index.tpl";
		$this->assertSame([
			'extends' => "extends:$tpl",
			'tpl' => [$tpl],
			'php' => ["{$this->tmp}/core/system/index.php"],
		], $this->template->getExtends($this->modules, 'test/core', 'index'));

		$tpl = $this->write('page', 'standalone.tpl', 'standalone');
		$this->assertSame([
			'extends' => "extends:$tpl",
			'tpl' => [$tpl],
			'php' => [],
		], $this->template->getExtends($this->modules, 'test/page', 'standalone'));
	}

	public function testFrontendChainDoesNotContainAdminOrUnrelatedTemplates(): void {
		$this->write('extension', 'index__account.tpl', 'unrelated');
		$this->write('library', 'index__frontend.tpl', 'library');
		$tpl = [
			"{$this->tmp}/core/system/template/index.tpl",
			"{$this->tmp}/core/system/template/index__index.tpl",
			"{$this->tmp}/frontend/system/template/index__frontend.tpl",
			"{$this->tmp}/page/system/template/frontend__article.tpl",
		];
		$this->assertSame([
			'extends' => 'extends:' . implode('|', $tpl),
			'tpl' => $tpl,
			'php' => [
				"{$this->tmp}/core/system/index.php",
				"{$this->tmp}/core/system/index__index.php",
				"{$this->tmp}/frontend/system/index__frontend.php",
				"{$this->tmp}/page/system/frontend__article.php",
			],
		], $this->template->getExtends($this->modules, 'test/page', 'frontend__article'));
	}

	public function testAdminChainStaysInCoreUntilTheContentPage(): void {
		$chain = $this->template->getExtends($this->modules, 'test/page', 'admin__article');
		$this->assertSame([
			"{$this->tmp}/core/system/template/index.tpl",
			"{$this->tmp}/core/system/template/index__index.tpl",
			"{$this->tmp}/core/system/template/index__admin.tpl",
			"{$this->tmp}/page/system/template/admin__article.tpl",
		], $chain['tpl']);
	}

	public function testTemplateExtensionsAndSubRootsKeepTheirPositions(): void {
		$extension = $this->write('extension', 'frontend__frontend.tpl', '{block name="content" append}extension{/block}');
		$this->write('extension', 'frontend__frontend.php', '<?php');
		$subRoot = $this->write('frontend', 'article__article.tpl', '{block name="content" append}subroot{/block}');
		$chain = $this->template->getExtends($this->modules, 'test/page', 'frontend__article');

		$this->assertSame([
			"{$this->tmp}/core/system/template/index.tpl",
			"{$this->tmp}/core/system/template/index__index.tpl",
			"{$this->tmp}/frontend/system/template/index__frontend.tpl",
			$extension,
			"{$this->tmp}/page/system/template/frontend__article.tpl",
			$subRoot,
		], $chain['tpl']);
		$this->assertSame(count($chain['tpl']), count(array_unique($chain['tpl'])));
		$this->assertContains("{$this->tmp}/extension/system/frontend__frontend.php", $chain['php']);
	}

	public function testPhpOnlyExtensionsRemainInThePhpChain(): void {
		$file = $this->write('extension', 'frontend__frontend.php', '<?php');
		$chain = $this->template->getExtends($this->modules, 'test/page', 'frontend__article');
		$this->assertSame([
			"{$this->tmp}/core/system/index.php",
			"{$this->tmp}/core/system/index__index.php",
			"{$this->tmp}/frontend/system/index__frontend.php",
			$file,
			"{$this->tmp}/page/system/frontend__article.php",
		], $chain['php']);
		$this->assertCount(4, $chain['tpl']);
	}

	public function testPhpOnlyLeafAndParentsKeepTheRootTemplateAndPhpOrder(): void {
		$root = "{$this->tmp}/core/system/template/index.tpl";
		unlink("{$this->tmp}/core/system/template/index__index.tpl");
		$service = $this->write('core', 'index__service.php', '<?php');
		$io = $this->write('core', 'service__io.php', '<?php');
		$upload = $this->write('page', 'io__upload.php', '<?php');
		$this->write('library', 'wrong__io.php', '<?php');
		$this->write('extension', 'inactive__io.php', '<?php');
		$this->modules['test/extension']['Active'] = 0;

		$php = [
			"{$this->tmp}/core/system/index.php",
			"{$this->tmp}/core/system/index__index.php",
			$service, $io, $upload,
		];
		$this->assertSame(['extends' => "extends:$root", 'tpl' => [$root], 'php' => $php],
			$this->template->getExtends($this->modules, 'test/page', 'io__upload'));

		unlink($root);
		$this->assertSame(['extends' => '', 'tpl' => [], 'php' => $php],
			$this->template->getExtends($this->modules, 'test/page', 'io__upload'));
	}

	public function testExistingTemplateParentTakesPrecedenceOverPhpOnlyParent(): void {
		$before = $this->template->getExtends($this->modules, 'test/page', 'frontend__article');
		$this->write('page', 'service__frontend.php', '<?php');
		$this->assertSame($before, $this->template->getExtends($this->modules, 'test/page', 'frontend__article'));
	}

	public function testStandalonePhpPageHasNoPhantomTemplate(): void {
		$page = $this->write('page', 'standalone.php', '<?php');
		$this->assertSame(['extends' => '', 'tpl' => [], 'php' => [$page]],
			$this->template->getExtends($this->modules, 'test/page', 'standalone'));
	}

	public function testStartExecutesPhpOnlyPageAfterTheCoreGuardWithoutRenderingSmarty(): void {
		$this->modules['fremeo/core'] = $this->modules['test/core'];
		unset($this->modules['test/core']);
		$this->write('page', 'io__upload.php', '<?php echo json_encode($R["Trace"]);');
		$this->write('page', 'service__io.php', '<?php $R["Trace"][] = "service/io";');
		$this->modules['fremeo/core']['INFO']['CacheDir'] = "{$this->tmp}/";
		$this->modules['test/page']['Active'] = 1;
		$R = ['Page' => 'io__upload', 'ModuleId' => 'test/page'];
		$D = ['MODULE' => ['D' => $this->modules], 'R' => &$R];
		$C = $this->C;
		$C->set('Smarty', new \Smarty());
		$C->set('Template', $this->template);
		$C->set('CData', new \stdClass(), 'test/page');
		ob_start();
		try {
			include __DIR__ . '/../start.php';
		} finally {
			$output = ob_get_clean();
		}
		$this->assertSame('["core\/index","service\/io"]', $output);
	}

	public static function frontendLanguageSettingCases(): array {
		return ['missing setting' => [false, 'EN'], 'declared setting' => [true, 'DE']];
	}

	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\DataProvider('frontendLanguageSettingCases')]
	public function testFrontendLanguageFallback(bool $hasSetting, string $expected): void {
		if (!defined('PROJECT_ROOT')) define('PROJECT_ROOT', $this->tmp . '/');
		if (!defined('SCRIPT_NAME')) define('SCRIPT_NAME', '/test/');
		$db = new \phploader\CData(['DB' => ['FILENAME' => $this->tmp . '/core.db', 'FILENAME_C' => $this->tmp . '/cache.db']]);
		$db->registerPattern(require __DIR__ . '/../system/default/default.global.pattern.php');
		$templateDb = new \phploader\CData(['DB' => ['FILENAME' => $this->tmp . '/template.db', 'FILENAME_C' => $this->tmp . '/template-cache.db']]);
		$templateDb->registerPattern(require __DIR__ . '/../system/default/default.global.pattern.php');
		$frontend = $this->write('frontend', 'index__frontend.php', '<?php $R["Frontend"]["language"] ??= "DE";');
		if ($hasSetting) {
			(new Filesystem())->dumpFile($this->tmp . '/frontend/system/default/default.config.php', '<?php return ["SETTING" => ["frontend_languages" => ["Value" => "EN"]]];');
		}
		$this->write('page', 'frontend__article.php', '<?php $R["LanguageDuringPage"] = $R["Frontend"]["language"];');
		$C = new Container();
		$C->set('Filesystem', new Filesystem());
		$C->set('CData', $db, 'fremeo/core');
		$C->set('CData', $templateDb, 'test/frontend');
		if ($hasSetting) {
			$C->set('FrontendLanguage', new class {
				public function resolve(array &$session, ?string $user, string $browser, ?string $choice): array {
					return ['language' => 'DE', 'languages' => ['DE', 'EN'], 'language_error' => false];
				}
			}, 'test/frontend');
		}
		$C->set('CData', $db, 'test/page');
		$C->set('Frontend', new class { public function get_navigation(&$data): void {} }, 'fremeo/frontend');
		$C->set('Template', new class($frontend, $this->tmp) {
			public function __construct(private string $frontend, private string $tmp) {}
			public function getExtends(...$args): array {
				return ['tpl' => ['template'], 'php' => [$this->frontend, $this->tmp . '/page/system/frontend__article.php'], 'extends' => 'template'];
			}
			public function resolveTheme(array $tpl): array { return ['Branch' => 'frontend', 'Template' => 'test/frontend']; }
			public function getModuleInheritance(): array { return []; }
			public function publishTheme(...$args): array { return []; }
		});
		$smarty = new class extends \Smarty {
			public function display($template = null, $cache_id = null, $compile_id = null, $parent = null) {
				$data = $this->getTemplateVars('D');
				echo json_encode(['language' => $data['R']['Frontend']['language'], 'during' => $data['R']['LanguageDuringPage'], 'compile' => $this->compile_id]);
			}
		};
		$C->set('Smarty', $smarty);
		$_SESSION = [];
		$R = ['Page' => 'frontend__article', 'ModuleId' => 'test/page'];
		$D = ['MODULE' => ['D' => [
			'fremeo/core' => ['Active' => 1, 'INFO' => ['Type' => 'core', 'CacheDir' => $this->tmp . '/']],
			'test/frontend' => ['Active' => 1, 'INFO' => ['Type' => 'template', 'ModulDir' => $this->tmp . '/frontend']],
			'test/page' => ['Active' => 1, 'INFO' => ['Type' => 'module']],
		]], 'R' => &$R];
		$C->set('Setting', new \fremeo\core\Setting($C, $D));
		$C->set('LanguageVariable', new \fremeo\core\LanguageVariable($C, $D));
		$F = [];
		ob_start();
		try {
			include __DIR__ . '/../start.php';
		} finally {
			$output = ob_get_clean();
		}
		$result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
		$this->assertSame($expected, $result['language']);
		$this->assertSame($expected, $result['during']);
		$this->assertStringStartsWith('language_' . ($hasSetting ? 'DE' : 'EN') . '_', $result['compile']);
		unset($my_security_policy, $C, $D, $R, $db, $templateDb, $smarty);
		gc_collect_cycles();
	}

	public function testRootSelectionStillAllowsATemplateProvidedRoot(): void {
		$root = $this->write('frontend', 'index.tpl', 'alternative root');
		$this->write('frontend', 'index.php', '<?php');
		$chain = $this->template->getExtends($this->modules, 'test/page', 'frontend__article');
		$this->assertSame($root, $chain['tpl'][0]);
		$this->assertSame("{$this->tmp}/frontend/system/index.php", $chain['php'][0]);
	}

	public function testUnknownModuleKeepsTheExistingEmptyResult(): void {
		$this->assertSame(['extends' => '', 'tpl' => [], 'php' => []],
			$this->template->getExtends($this->modules, 'test/missing', 'frontend__article'));
	}

	public function testContainerAndSmartyUseTheResolvedChains(): void {
		$C = new Container();
		$C->set('Template', fn () => new Template($C, $this->D));
		$C->set('Smarty', fn () => new \Smarty());
		$this->assertSame($C['Template'], $C['Template']);
		$C['Smarty']->setCompileDir("{$this->tmp}/compile");
		$C['Smarty']->error_reporting = E_ALL & ~E_DEPRECATED;
		$policy = new \Smarty_Security($C['Smarty']);
		$policy->secure_dir = [$this->tmp];
		$C['Smarty']->enableSecurity($policy);

		foreach (['frontend__article' => '<root>frontend:article</root>', 'admin__article' => '<root>admin:admin-article</root>'] as $page => $expected) {
			$chain = $C['Template']->getExtends($this->modules, 'test/page', $page);
			$R = [];
			foreach ($chain['php'] as $file) {
				include $file;
			}
			$this->assertSame(['core/index', 'core/index__index', $page === 'frontend__article' ? 'frontend/index__frontend' : 'core/index__admin', "page/$page"], $R['Trace']);
			$this->assertSame($expected, $C['Smarty']->fetch($chain['extends']));
		}
	}

	public function testRealCoreAndFrontendModulePathsResolveWithoutChangingTheirMetadata(): void {
		$this->C->set('Setting', new class {
			public function get(string $module, string $key): string { return 'basic'; }
		});
		$vendor = str_replace('\\', '/', dirname(__DIR__, 3));
		$modules = [];
		foreach (glob("$vendor/*/*", GLOB_ONLYDIR) as $dir) {
			$composer = "$dir/composer.json";
			if (!is_file($composer)) {
				continue;
			}
			$meta = json_decode(file_get_contents($composer), true, 512, JSON_THROW_ON_ERROR);
			$modules[$meta['name']] = ['INFO' => ['Type' => $meta['type'] ?? 'library', 'ModulDir' => $dir]];
		}
		$core = $modules['fremeo/core']['INFO']['ModulDir'];
		$frontend = $modules['fremeo/frontend']['INFO']['ModulDir'];
		$before = $modules;
		$admin = $this->template->getExtends($modules, 'fremeo/core', 'admin__setting.list');
		$public = $this->template->getExtends($modules, 'fremeo/frontend', 'index__frontend');

		$this->assertContains("$core/system/template/index__admin.tpl", $admin['tpl']);
		$this->assertNotContains("$frontend/system/template/index__frontend.tpl", $admin['tpl']);
		$this->assertContains("$frontend/system/template/index__frontend.tpl", $public['tpl']);
		$this->assertNotContains("$core/system/template/index__admin.tpl", $public['tpl']);
		$this->assertSame($before, $modules);
		foreach ([$admin, $public] as $chain) {
			$this->assertSame('extends:' . implode('|', $chain['tpl']), $chain['extends']);
			foreach (array_merge($chain['tpl'], $chain['php']) as $path) {
				$this->assertFileExists($path);
			}
		}
	}
}
