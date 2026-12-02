<?php
namespace fremeo\core\tests;

use PHPUnit\Framework\TestCase;

class FrontendAccountTest extends TestCase {
	public function testAccountRequiresLoginWithoutChangingShopAccount(): void {
		$file = var_export(__DIR__ . '/../system/frontend__account.php', true);
		foreach ([
			['$_SESSION = [];', ''],
			['$_SESSION = ["UserId" => "user", "AccountId" => "shop"];', 'shop'],
		] as [$session, $expected]) {
			$code = $session . ' include ' . $file . '; echo $_SESSION["AccountId"] ?? "unexpected";';
			$process = proc_open([PHP_BINARY, '-r', $code], [
				1 => ['pipe', 'w'],
				2 => ['pipe', 'w'],
			], $pipes);
			$this->assertIsResource($process);
			$output = stream_get_contents($pipes[1]);
			$error = stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);
			$this->assertSame(0, proc_close($process), $error);
			$this->assertSame($expected, $output);
		}
	}
}
