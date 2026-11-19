<?php
namespace fremeo\core\tests;

use Composer\Semver\Comparator;
use Composer\Semver\Constraint\Constraint;
use Composer\Semver\VersionParser;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ComposerVersionTest extends TestCase {
	protected function setUp(): void {
		$phar = realpath(__DIR__ . '/../../../../../setup/composer.phar');
		if ($phar === false) {
			$this->markTestSkipped('setup/composer.phar nicht vorhanden');
		}
		require_once 'phar://' . $phar . '/vendor/autoload.php';
	}

	public function testPrereleaseTagsAreRecognizedAndOrdered(): void {
		$parser = new VersionParser();
		$this->assertSame('stable', $parser->parseStability('v0.0.12'));
		foreach (['v0.0.12b', 'v0.0.12beta', 'v0.0.12-beta1'] as $tag) {
			$this->assertSame('beta', $parser->parseStability($tag));
		}
		$this->assertSame('RC', $parser->parseStability('v0.0.12-RC1'));
		$this->assertTrue(Comparator::greaterThan($parser->normalize('v0.0.12-beta1'), $parser->normalize('v0.0.11')));
		$this->assertTrue(Comparator::greaterThan($parser->normalize('v0.0.12-RC1'), $parser->normalize('v0.0.12-beta1')));
		$this->assertTrue(Comparator::greaterThan($parser->normalize('v0.0.12'), $parser->normalize('v0.0.12-RC1')));
	}

	public function testComposerVersionBoundsAndStabilityAreSeparate(): void {
		$parser = new VersionParser();
		$beta = new Constraint('=', $parser->normalize('0.0.12-beta1'));
		$this->assertTrue($parser->parseConstraints('>=0.0.11')->matches($beta));
		$this->assertTrue($parser->parseConstraints('>=0.0.12')->matches($beta));
		$this->assertFalse($parser->parseConstraints('>=0.0.12-stable')->matches($beta));
		$this->assertFalse($parser->parseConstraints('<0.0.12')->matches($beta));
	}
}
