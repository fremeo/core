<?php
namespace fremeo\core\tests;

use fremeo\core\Container;
use fremeo\core\LanguageVariable;
use fremeo\core\Security;
use fremeo\core\Template;
use phploader\CData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class InputPropertyTest extends TestCase {
	private string $tmp;
	private Container $C;

	protected function setUp(): void {
		$this->tmp = sys_get_temp_dir() . '/fremeo_input_property_' . bin2hex(random_bytes(6));
		mkdir($this->tmp);
		$this->C = new Container();
		$this->C->set('Filesystem', new Filesystem());
		$this->C->set('Security', new Security());
		$db = new CData(['DB' => ['FILENAME' => $this->tmp . '/data.db', 'FILENAME_C' => $this->tmp . '/cache.db']]);
		$db->registerPattern(require __DIR__ . '/../system/default/default.global.pattern.php');
		$this->C->set('CData', $db, 'fremeo/core');
	}

	protected function tearDown(): void {
		unset($this->C['fremeo/core']['CData']);
		unset($this->C);
		gc_collect_cycles();
		(new Filesystem())->remove($this->tmp);
	}

	private function render(array $parameters): string {
		$data = ['C' => $this->C, 'MODULE' => ['D' => ['fremeo/core' => ['Active' => 1, 'INFO' => [
			'Type' => 'core', 'ModulDir' => dirname(__DIR__), 'DataDir' => $this->tmp,
		]]]]];
		$this->C->set('Template', new Template($this->C, $data));
		$smarty = new \Smarty();
		$smarty->addTemplateDir(dirname(__DIR__) . '/system/template');
		$smarty->setCompileDir($this->tmp . '/compiled');
		$smarty->setCacheDir($this->tmp . '/html-cache');
		$smarty->registerPlugin(\Smarty::PLUGIN_MODIFIER, 'strstr', 'strstr');
		$smarty->error_reporting = E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED;
		$policy = new \Smarty_Security($smarty);
		$policy->php_functions = ['md5', 'json_decode', 'json_encode', 'isset', 'count', 'explode', 'strpos', 'trim', 'str_replace', 'in_array', 'date'];
		$policy->php_modifiers = ['strstr', 'in_array'];
		$policy->secure_dir = [$this->tmp, dirname(__DIR__) . '/system/template'];
		$smarty->enableSecurity($policy);
		$this->C->set('Smarty', $smarty);
		(new LanguageVariable($this->C, $data))->configure($smarty);
		$smarty->assign(['D' => $data, 'parameters' => $parameters]);
		file_put_contents($this->tmp . '/field.tpl', '{input p=$parameters}');
		return $smarty->fetch('extends:' . $this->tmp . '/field.tpl|' . dirname(__DIR__) . '/system/template/include/input.tpl');
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testNumberInputsRenderNumericBoundsIncludingZero(): void {
		$html = $this->render(['type' => 'number', 'name' => 'D[Quantity]', 'min' => 0, 'max' => 12, 'step' => 2, 'required' => 1]);
		$this->assertStringContainsString('min="0"', $html);
		$this->assertStringContainsString('max="12"', $html);
		$this->assertStringContainsString('step="2"', $html);
		$this->assertStringNotContainsString('pattern="12"', $html);
		$document = new \DOMDocument();
		@$document->loadHTML($html);
		$input = $document->getElementsByTagName('input')->item(0);
		$this->assertTrue($input->hasAttribute('required'));
		$this->assertSame('0', $input->getAttribute('min'));
		$this->assertSame('12', $input->getAttribute('max'));
		$always = $this->render(['type' => 'number', 'name' => 'R[Quantity]', 'value' => 1, 'always_submit' => 1, 'id' => 'quantity-one']);
		$this->assertStringNotContainsString('ischanged="0"', $always);
		$this->assertStringNotContainsString('onmouseout="input_onmouseout(this);', $always);
		$this->assertStringContainsString('id="quantity-one"', $always);
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testPasswordInputNeverRendersItsValue(): void {
		$path = 'D[PAYPAL_CONFIG][D][settings][ClientSecret]';
		foreach ([true, false] as $hashing) {
			$this->C['Security']->SecurityActive = $hashing;
			$html = $this->render([
				'type' => 'password',
				'name' => $path,
				'value' => 'secret-value-must-not-be-rendered',
			]);
			$document = new \DOMDocument();
			@$document->loadHTML($html);
			$input = $document->getElementsByTagName('input')->item(0);
			$this->assertSame('password', $input->getAttribute('type'));
			$this->assertFalse($input->hasAttribute('value'));
			$this->assertSame('new-password', $input->getAttribute('autocomplete'));
			$this->assertStringNotContainsString('secret-value-must-not-be-rendered', $html);
			$name = $this->C['Security']->registerSecurityD($path);
			$this->assertStringContainsString('name="' . $name . '"', $html);
		}
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testFileInputQueueIsOptionalAndPreservesRegisteredName(): void {
		foreach ([true, false] as $hashing) {
			$this->C['Security']->SecurityActive = $hashing;
			$name = $this->C['Security']->registerSecurityD('file');
			$normal = $this->render(['type' => 'fileinput', 'name' => 'file', 'multiple' => 1]);
			$this->assertStringContainsString('name="' . $name . '[]"', $normal);
			$this->assertStringNotContainsString('<div class="file-upload-queue"', $normal);

			$queued = $this->render(['type' => 'fileinput', 'name' => 'file', 'multiple' => 1,
				'queue' => 1, 'upload_token' => 'token', 'accept' => '.jpg,.png']);
			$this->assertStringContainsString('<div class="file-upload-queue" data-upload-queue="1" data-upload-token="token">', $queued);
			$this->assertStringContainsString('name="' . $name . '[]"', $queued);
			$this->assertStringContainsString('accept=".jpg,.png"', $queued);
			$this->assertStringContainsString('class="img-progressbar', $queued);
		}
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testNativeFileModeRegistersValueButKeepsUploadInFiles(): void {
		$path = 'D[ARTICLE][D][parent][ATTRIBUTE][D][docs][ITEM][D][0][PROPERTY][D][file][Value]';
		$html = $this->render(['type' => 'file', 'name' => $path, 'value' => 'old-id', 'upload' => 'ArticleFiles[field]']);
		$this->assertStringContainsString('data-file-value', $html);
		$this->assertStringContainsString('name="ArticleFiles[field][]" multiple', $html);
		$this->assertStringContainsString('name="' . $this->C['Security']->registerSecurityD($path) . '"', $html);
		$this->assertStringContainsString('value="old-id"', $html);
		$this->assertStringNotContainsString('.uploadFile(', $html);
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testEditorUsesRegisteredFieldAndEscapedHtmlInsideSandbox(): void {
		$path = 'D[ARTICLE][D][parent][ATTRIBUTE][D][description][ITEM][D][0][PROPERTY][D][html][Value]';
		$value = '<p title="quoted">Text</p></textarea><script>window.untrusted = true;</script>';
		$html = $this->render(['type' => 'wysiwyg', 'name' => $path, 'value' => htmlspecialchars($value, ENT_QUOTES)]);
		$this->assertStringContainsString('data-input-editor', $html);
		$this->assertStringContainsString('sandbox="allow-same-origin"', $html);
		$this->assertStringContainsString('wysiwyg-toolbar', $html);
		$this->assertStringContainsString('name="' . $this->C['Security']->registerSecurityD($path) . '"', $html);
		$this->assertStringNotContainsString('<script>window.untrusted', $html);
		$this->assertStringContainsString('window.input_initialize = function(root)', $html);
		$this->assertStringContainsString('HTML-Quelltext', $html);
		$this->assertStringContainsString('data-editor-source-toggle', $html);
		$this->assertStringContainsString("if (!button.hasAttribute('data-editor-source-toggle')) sync();", $html);
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testLegacyFileModeRemainsOptInCompatible(): void {
		$html = $this->render(['type' => 'file', 'name' => 'D[File]', 'value' => '']);
		$this->assertStringContainsString('.uploadFile(', $html);
		$this->assertStringNotContainsString('data-file-value', $html);
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testOriginalEditorUsesSandboxAndParentOwnedInputSynchronization(): void {
		$path = 'D[Description]';
		$value = '<p>Text</p><img src="invalid:" onerror="parent.untrusted = true">';
		$html = $this->render(['type' => 'wysiwyg', 'name' => $path, 'value' => htmlspecialchars($value, ENT_QUOTES)]);
		$this->assertStringContainsString('sandbox="allow-same-origin"', $html);
		$this->assertStringContainsString('wysiwyg-toolbar', $html);
		$this->assertStringContainsString('resizable wysiwyg-content', $html);
		$this->assertStringContainsString('body.innerHTML = source.value', $html);
		$this->assertStringNotContainsString('<iframe sandbox="allow-same-origin" style="min-height:100px;height:100%;display:;width:100%;overflow:auto;" width="100%" height="100%" scrolling="auto" id="' . $path . 'edit" class="form-control code ' . md5($path) . '_edit" onload=', $html);
		$this->assertStringContainsString("body.addEventListener('input'", $html);
		$this->assertStringContainsString("const body = frame.contentDocument.body;", $html);
		$this->assertStringContainsString("body.contentEditable = protectedCode ? 'false' : 'true';", $html);
		$this->assertStringContainsString('data-editor-code-protected', $html);
		$this->assertStringContainsString('input_onmouseout(source)', $html);
		$this->assertStringContainsString('id="' . $path . 'edit"', $html);
		$this->assertStringContainsString('name="' . $this->C['Security']->registerSecurityD($path) . '"', $html);
		$this->assertStringContainsString('textarea ischanged="0"', $html);
		$this->assertStringContainsString('oninput="document.getElementById(', $html);
		$this->assertStringContainsString("$(root).find('.resizable').resizable(", $html);
		$this->assertStringNotContainsString('document.write(', $html);
		$this->assertStringNotContainsString('allow-scripts', $html);
		$this->assertStringNotContainsString('<img src="invalid:"', $html);
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testOriginalEditorKeepsDistinctFieldsWithAndWithoutHashing(): void {
		foreach ([true, false] as $hashing) {
			$this->C['Security']->SecurityActive = $hashing;
			$names = [];
			foreach (['DE', 'EN'] as $language) {
				$path = "D[ARTICLE][D][parent][ATTRIBUTE][D][description][LANGUAGE][D][$language][Value]";
				$html = $this->render(['type' => 'wysiwyg', 'name' => $path, 'value' => $language]);
				$this->assertStringContainsString('id="' . $path . 'edit"', $html);
				$this->assertStringContainsString('id="' . $path . '"', $html);
				$name = $this->C['Security']->registerSecurityD($path);
				$this->assertStringContainsString('name="' . $name . '"', $html);
				$names[] = $name;
			}
			$this->assertCount(2, array_unique($names));
		}
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testNativeModeAlsoWorksWithoutHashedNames(): void {
		$this->C['Security']->SecurityActive = false;
		$path = 'D[ARTICLE][D][parent][ATTRIBUTE][D][docs][ITEM][D][0][PROPERTY][D][file][Value]';
		$html = $this->render(['type' => 'file', 'name' => $path, 'value' => '', 'upload' => 'ArticleFiles[field]']);
		$this->assertStringContainsString('name="' . $path . '"', $html);
		$this->assertStringContainsString('name="ArticleFiles[field][]" multiple', $html);
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testCheckboxHiddenValueStartsUnchanged(): void {
		$html = $this->render(['type' => 'checkbox', 'name' => 'D[Active]', 'value' => '0']);
		$this->assertStringContainsString('ischanged="0" type="hidden"', $html);
		$this->assertStringContainsString("this.checked === this.defaultChecked", $html);
	}

	#[\PHPUnit\Framework\Attributes\WithoutErrorHandler]
	public function testSearchAndSettingInputsRespectHashingSwitch(): void {
		foreach (['D[SEARCH]' => 'search', 'D[MODULE][D][fremeo/core][SETTING][D][theme][Value]' => 'select'] as $path => $type) {
			$this->C['Security']->SecurityActive = true;
			$html = $this->render(['type' => $type, 'name' => $path, 'value' => '', 'option' => ['basic']]);
			$name = $this->C['Security']->registerSecurityD($path);
			$this->assertMatchesRegularExpression('/^SD\[[0-9]+\]$/', $name);
			$this->assertStringContainsString('name="' . $name . '"', $html);
			$this->assertStringNotContainsString('name="' . $path . '"', $html);
			$this->C['Security']->SecurityActive = false;
			$html = $this->render(['type' => $type, 'name' => $path, 'value' => '', 'option' => ['basic']]);
			$this->assertStringContainsString('name="' . $path . '"', $html);
		}
	}
}
