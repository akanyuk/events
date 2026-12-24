<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/api_cors.inc.php';

/**
 * Tests for the 53c CORS helpers.
 */
class ApiCorsTest extends TestCase
{
    private const ALLOWED = ['https://53c.retroscene.org'];

    /** @dataProvider endpoints */
    public function testOnlySixtyThreeEndpointsAreCorsEndpoints(string $path, bool $expected): void
    {
        $this->assertSame($expected, api_cors_endpoint($path));
    }

    public function endpoints(): array
    {
        return [
            'get53c' => ['/api/competitions/get53c', true],
            'upload53c' => ['/api/competitions/upload53c', true],
            'other competition paths' => ['/api/competitions/list', false],
            'other API paths' => ['/api/events/upcoming-current', false],
            'main page' => ['/', false],
        ];
    }

    /** @dataProvider origins */
    public function testOriginMatchingIsExact(string $origin, array $allowed, bool $expected): void
    {
        $this->assertSame($expected, api_cors_origin_allowed($origin, $allowed));
    }

    public function origins(): array
    {
        return [
            'exact origin' => ['https://53c.retroscene.org', self::ALLOWED, true],
            'trailing slash in request' => ['https://53c.retroscene.org/', self::ALLOWED, true],
            'trailing slash in config' => ['https://53c.retroscene.org', ['https://53c.retroscene.org/'], true],
            'foreign origin' => ['https://evil.example', self::ALLOWED, false],
            'plain http' => ['http://53c.retroscene.org', self::ALLOWED, false],
            'lookalike origin' => ['https://53c.retroscene.org.evil.example', self::ALLOWED, false],
            'empty origin' => ['', self::ALLOWED, false],
            'non-string entries' => ['https://53c.retroscene.org', [null, 42], false],
        ];
    }

    public function testAllowedOriginGetsExpectedHeaders(): void
    {
        $headers = api_cors_headers('https://53c.retroscene.org', self::ALLOWED);

        $this->assertSame('https://53c.retroscene.org', $headers['Access-Control-Allow-Origin'] ?? null);
        $this->assertSame('true', $headers['Access-Control-Allow-Credentials'] ?? null);
        $this->assertFalse(in_array('*', $headers, true), 'Wildcard must never be sent');
        $this->assertStringContainsString('POST', $headers['Access-Control-Allow-Methods'] ?? '');
        $this->assertStringContainsString('Content-Type', $headers['Access-Control-Allow-Headers'] ?? '');
        $this->assertSame('Origin', $headers['Vary'] ?? null);
    }

    /** @dataProvider rejectedOrigins */
    public function testRejectedOriginGetsNoCorsHeaders(string $origin): void
    {
        $this->assertSame([], api_cors_headers($origin, self::ALLOWED));
    }

    public function rejectedOrigins(): array
    {
        return [
            'foreign origin' => ['https://evil.example'],
            'missing origin' => [''],
        ];
    }

    public function testMatchedOriginFromListIsEchoed(): void
    {
        $headers = api_cors_headers(
            'https://staging.retroscene.org',
            ['https://53c.retroscene.org', 'https://staging.retroscene.org']
        );

        $this->assertSame('https://staging.retroscene.org', $headers['Access-Control-Allow-Origin'] ?? null);
    }
}
