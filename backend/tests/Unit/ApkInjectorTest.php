<?php

namespace Tests\Unit;

use App\Services\ApkInjector;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ApkInjectorTest extends TestCase
{
    /** A minimal signed-looking APK: local file data, an APK Signing Block with one foreign pair, a central directory and the end record. */
    public static function fakeApk(): string
    {
        $local = "PK\x03\x04".str_repeat('LOCALFILEDATA', 40);
        $foreignPair = pack('P', 4 + 10).pack('V', 0x7109871A).'0123456789';
        $size = strlen($foreignPair) + 24;
        $block = pack('P', $size).$foreignPair.pack('P', $size).'APK Sig Block 42';
        $centralDirectory = 'CENTRALDIRECTORYBYTES';
        $cdOffset = strlen($local) + strlen($block);
        $eocd = "PK\x05\x06".pack('vvvvVVv', 0, 0, 1, 1, strlen($centralDirectory), $cdOffset, 0);

        return $local.$block.$centralDirectory.$eocd;
    }

    public function test_it_writes_and_reads_back_the_settings(): void
    {
        $apk = self::fakeApk();
        $this->assertNull(ApkInjector::extract($apk));

        $injected = ApkInjector::inject($apk, ['api' => 'https://example.com/api/v1', 'abi' => 'arm64']);

        $this->assertSame('https://example.com/api/v1', ApkInjector::extract($injected)['api']);
        $this->assertGreaterThan(strlen($apk), strlen($injected));
    }

    public function test_it_keeps_everything_else_intact(): void
    {
        $apk = self::fakeApk();
        $injected = ApkInjector::inject($apk, ['api' => 'http://192.168.1.10:8000/api/v1']);

        // entries before the signing block and the central directory are byte-for-byte the same
        $this->assertStringStartsWith("PK\x03\x04".str_repeat('LOCALFILEDATA', 40), $injected);
        $this->assertStringContainsString('CENTRALDIRECTORYBYTES', $injected);
        // the other signer's pair survives
        $this->assertStringContainsString('0123456789', $injected);

        // the end record points at the central directory again
        $eocd = strlen($injected) - 22;
        $cdOffset = unpack('V', substr($injected, $eocd + 16, 4))[1];
        $this->assertSame('CENTRALDIRECTORYBYTES', substr($injected, $cdOffset, 21));
        $this->assertSame('APK Sig Block 42', substr($injected, $cdOffset - 16, 16));
    }

    public function test_injecting_twice_replaces_instead_of_stacking(): void
    {
        $once = ApkInjector::inject(self::fakeApk(), ['api' => 'https://one.test/api/v1']);
        $twice = ApkInjector::inject($once, ['api' => 'https://two.test/api/v1']);

        $this->assertSame('https://two.test/api/v1', ApkInjector::extract($twice)['api']);
        $this->assertSame(1, substr_count($twice, 'two.test'));
        $this->assertSame(0, substr_count($twice, 'one.test'));
    }

    public function test_an_unsigned_apk_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $local = 'data';
        $eocd = "PK\x05\x06".pack('vvvvVVv', 0, 0, 0, 0, 0, strlen($local), 0);
        ApkInjector::inject($local.$eocd, ['api' => 'x']);
    }
}
