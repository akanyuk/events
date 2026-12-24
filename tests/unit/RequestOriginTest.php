<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/request_origin.inc.php';

/**
 * Unit tests for safe origin resolution when site_url is not configured.
 */
class RequestOriginTest extends TestCase
{
    /** @dataProvider configuredCases */
    public function testConfiguredSiteUrlIsUsedAsIs($configured, string $httpHost): void
    {
        $this->assertSame('https://events.retroscene.org', request_origin($configured, 'http', $httpHost, ''));
    }

    public function configuredCases(): array
    {
        return [
            'configured site url ignores foreign host' => ['https://events.retroscene.org', 'evil.example'],
            'configured site url trims slash' => ['https://events.retroscene.org/', 'evil.example'],
            'configured site url trims whitespace' => [' https://events.retroscene.org ', ''],
            'configured site url wins over main domain' => ['https://events.retroscene.org', 'localhost'],
        ];
    }

    /** @dataProvider requestCases */
    public function testOriginFromRequest(
        $configured,
        string $scheme,
        $httpHost,
        $mainDomain,
        string $expected
    ): void {
        $this->assertSame($expected, request_origin($configured, $scheme, $httpHost, $mainDomain));
    }

    public function requestCases(): array
    {
        return [
            'localhost' => ['', 'http', 'localhost', 'events.local', 'http://localhost'],
            'localhost keeps port' => ['', 'http', 'localhost:8080', 'events.local', 'http://localhost:8080'],
            'https scheme' => ['', 'https', 'localhost', 'events.local', 'https://localhost'],
            'loopback ipv4' => ['', 'http', '127.0.0.1', 'events.local', 'http://127.0.0.1'],
            'loopback ipv4 with port' => ['', 'http', '127.0.0.1:8080', 'events.local', 'http://127.0.0.1:8080'],
            'loopback ipv6' => ['', 'http', '[::1]', 'events.local', 'http://[::1]'],
            'loopback ipv6 with port' => ['', 'http', '[::1]:8080', 'events.local', 'http://[::1]:8080'],
            'host is lowercased' => ['', 'http', 'LocalHost:8080', 'events.local', 'http://localhost:8080'],
            'main domain' => ['', 'http', 'events.local', 'events.local', 'http://events.local'],
            'main domain with port' => ['', 'http', 'events.local:8080', 'events.local:8080', 'http://events.local:8080'],
            'subdomain' => ['', 'http', 'a.events.local', 'events.local', 'http://a.events.local'],
            'multi-level subdomain' => ['', 'http', 'a.b.events.local', 'events.local', 'http://a.b.events.local'],
            'main domain is case-insensitive' => ['', 'http', 'EVENTS.LOCAL', 'events.local', 'http://events.local'],
            'foreign host falls back to main domain' => ['', 'http', 'evil.example', 'events.local', 'http://events.local'],
            'foreign host fallback keeps scheme' => ['', 'https', 'evil.example', 'events.local', 'https://events.local'],
            'lookalike host falls back to main domain' => ['', 'http', 'myevents.local', 'events.local', 'http://events.local'],
            'foreign host without main domain uses localhost' => ['', 'http', 'evil.example', '', 'http://localhost'],
            'empty host falls back to main domain' => ['', 'http', '', 'events.local', 'http://events.local'],
            'missing host falls back to main domain' => ['', 'http', null, 'events.local', 'http://events.local'],
            'garbage host falls back to main domain' => ['', 'http', 'evil.example/path', 'events.local', 'http://events.local'],
            'invalid port falls back to main domain' => ['', 'http', 'localhost:99999', 'events.local', 'http://events.local'],
            'underscore host falls back to main domain' => ['', 'http', 'evil_host.example', 'events.local', 'http://events.local'],
            'empty host and main domain uses localhost' => ['', 'http', '', '', 'http://localhost'],
            'unknown scheme is http' => ['', 'ftp', 'localhost', '', 'http://localhost'],
        ];
    }
}
