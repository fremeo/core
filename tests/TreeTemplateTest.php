<?php
namespace fremeo\core\tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class TreeTemplateTest extends TestCase {
	private string $tmp;

	protected function setUp(): void {
		$this->tmp = sys_get_temp_dir() . '/fremeo_tree_' . bin2hex(random_bytes(6));
		mkdir($this->tmp);
	}

	protected function tearDown(): void {
		(new Filesystem())->remove($this->tmp);
	}

	public function testInputLoadsTreeAndMenuInTheBodyEndBlock(): void {
		$smarty = new \Smarty();
		$smarty->setCompileDir($this->tmp);
		$smarty->addTemplateDir(__DIR__ . '/../system/template');
		$smarty->registerPlugin(\Smarty::PLUGIN_COMPILER, 'i18n', static fn () => '');
		file_put_contents($this->tmp . '/root.tpl', '<body>{block name="body"}Content{/block}{block name="body_end"}{/block}</body>');
		$html = $smarty->fetch('extends:' . $this->tmp . '/root.tpl|' . __DIR__ . '/../system/template/include/input.tpl');
		$this->assertStringContainsString('window.FremeoTree', $html);
		$this->assertStringContainsString('window.FremeoContextMenu', $html);
		$this->assertLessThan(strpos($html, '</body>'), strpos($html, 'window.FremeoTree'));
	}

	public function testContextMenuCanBeIncludedWithoutTree(): void {
		$smarty = new \Smarty();
		$smarty->setCompileDir($this->tmp);
		$smarty->addTemplateDir(__DIR__ . '/../system/template');
		$smarty->registerPlugin(\Smarty::PLUGIN_COMPILER, 'i18n', static fn () => '');
		$html = $smarty->fetch('include/contextmenu.tpl');
		$this->assertStringContainsString('window.FremeoContextMenu', $html);
		$this->assertStringNotContainsString('window.FremeoTree', $html);
	}

	public function testSmartyFunctionsAreAvailableThroughInputInheritance(): void {
		$smarty = new \Smarty();
		$smarty->setCompileDir($this->tmp);
		$smarty->addTemplateDir(__DIR__ . '/../system/template');
		$smarty->registerPlugin(\Smarty::PLUGIN_COMPILER, 'i18n', static fn () => '');
		file_put_contents($this->tmp . '/root.tpl', '<body>{block name="body"}{/block}{block name="body_end"}{/block}</body>');
		file_put_contents($this->tmp . '/page.tpl', <<<'TPL'
{block name="body"}
{tree p=['id' => 'first', 'nodes' => $nodes, 'options' => ['selected' => 'main']]}
{tree p=['id' => 'second', 'nodes' => []]}
<div id="target"></div>
{menu p=['id' => 'actions', 'type' => 'contextmenu', 'items' => $items, 'target' => 'target', 'label' => 'Aktionen']}
{/block}
TPL);
		$smarty->assign('nodes', [['id' => 'main', 'parentId' => null, 'label' => '</script><img src=x>']]);
		$smarty->assign('items', [['id' => 'edit', 'label' => 'Bearbeiten & mehr']]);
		$html = $smarty->fetch('extends:' . $this->tmp . '/root.tpl|' . $this->tmp . '/page.tpl|' . __DIR__ . '/../system/template/include/input.tpl');
		$this->assertStringContainsString('id="first" data-fremeo-tree=', $html);
		$this->assertStringContainsString('id="second" data-fremeo-tree=', $html);
		$this->assertStringContainsString('id="actions" aria-haspopup="menu" aria-label="Aktionen" data-fremeo-menu=', $html);
		$this->assertStringContainsString('Bearbeiten \\u0026 mehr', $html);
		$this->assertStringNotContainsString('</script><img src=x>', $html);
		preg_match('/id="first" data-fremeo-tree="([^"]*)"/', $html, $match);
		$treeConfig = json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5), true, 512, JSON_THROW_ON_ERROR);
		$this->assertSame('</script><img src=x>', $treeConfig['nodes'][0]['label']);
		$this->assertSame('main', $treeConfig['options']['selected']);
		$this->assertStringContainsString('window.FremeoTree', $html);
		$this->assertStringContainsString('window.FremeoContextMenu', $html);
		$this->assertSame(1, substr_count($html, 'window.FremeoTree = {'));
		$this->assertSame(1, substr_count($html, 'window.FremeoContextMenu = {'));

		$second = new \Smarty();
		$second->setCompileDir($this->tmp);
		$second->addTemplateDir(__DIR__ . '/../system/template');
		$second->registerPlugin(\Smarty::PLUGIN_COMPILER, 'i18n', static fn () => '');
		$second->assign('nodes', [['id' => 'other', 'parentId' => null, 'label' => 'Second']]);
		$second->assign('items', [['id' => 'other', 'label' => 'Second action']]);
		$html = $second->fetch('extends:' . $this->tmp . '/root.tpl|' . $this->tmp . '/page.tpl|' . __DIR__ . '/../system/template/include/input.tpl');
		$this->assertStringContainsString('Second action', $html);
		$this->assertStringContainsString('id="first" data-fremeo-tree=', $html);
	}
}
