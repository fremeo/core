<?php
namespace fremeo\core\tests;

use fremeo\core\Security;
use PHPUnit\Framework\TestCase;

class SecurityTest extends TestCase {
    public function testResolveSecureDataResolvesRegisteredDataPath(): void {
        $_SESSION = [];
        $security = new Security();
        $security->registerSecurityD('D[ALBUM][D][id-1][Title]');
        $hash = $security->getSecurityD('D[ALBUM][D][id-1][Title]');
        $resolved = $security->resolveSecureData([$hash => 'Hello']);
        $this->assertSame('Hello', $resolved['ALBUM']['D']['id-1']['Title']);
    }

    public function testRawRouteIsKeptSeparateFromSecureData(): void {
        $_SESSION = [];
        $security = new Security();
        $security->registerSecurityD('D[Title]');
        $hash = $security->getSecurityD('D[Title]');
        $rawR = [
            'Id' => 'album-99',
            'Page' => 'frontend__gallery',
            'ModuleId' => 'fremeo/gallery',
            'Passwort' => 'correct-password',
        ];
        $D = $security->resolveSecureData([$hash => 'title']);
        $R = $rawR;
        $D['R'] = &$R;
        $this->assertSame('correct-password', $D['R']['Passwort']);
        $this->assertSame('album-99', $D['R']['Id']);
        $this->assertSame('frontend__gallery', $D['R']['Page']);
        $this->assertSame('title', $D['Title']);
    }

    public function testUnregisteredSecureFieldsAreIgnored(): void {
        $_SESSION = [];
        $security = new Security();
        $this->assertSame([], $security->resolveSecureData(['unregistered' => 'aa']));
    }
}
