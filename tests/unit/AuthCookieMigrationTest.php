<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/auth_cookie_migration.inc.php';

/**
 * Unit tests for the legacy auth cookie migration helpers.
 */
class AuthCookieMigrationTest extends TestCase
{
    /** @dataProvider valuesCases */
    public function testCookieValues(string $header, array $expected): void
    {
        $this->assertSame($expected, auth_cookie_values($header, 'e1703'));
    }

    public function valuesCases(): array
    {
        return [
            'empty header values' => ['', []],
            'single value list' => ['e1703=USER', ['USER']],
            'duplicate values list' => ['e1703=LEGACY; e1703=HOSTONLY', ['LEGACY', 'HOSTONLY']],
            'suffix name ignored' => ['e1703_lang=English; e1703=USER', ['USER']],
            'prefix name ignored' => ['xe1703=USER', []],
            'longer name ignored' => ['e17030=USER', []],
        ];
    }

    /** @dataProvider effectiveCases */
    public function testEffectiveCookieValue(string $header, ?string $expected): void
    {
        $this->assertSame($expected, auth_cookie_effective_value($header, 'e1703'));
    }

    public function effectiveCases(): array
    {
        $duplicate = 'e1703=LEGACY; e1703=HOSTONLY';
        return [
            'empty header effective' => ['', null],
            'single value effective' => ['e1703=USER', 'USER'],
            'duplicate effective is last' => [$duplicate, 'HOSTONLY'],
            'three duplicates effective is last' => ['e1703=A; e1703=B; e1703=C', 'C'],
            'compact header effective' => ['e1703=LEGACY;e1703=HOSTONLY', 'HOSTONLY'],
            'encoded plus decoded' => ['e1703=a%2Bb', 'a+b'],
            'literal plus kept' => ['e1703=a+b', 'a+b'],
            'base64 value decoded' => ['e1703=dXNlcjI%3D%7Chash%2B%2F%3D', 'dXNlcjI=|hash+/='],
            'empty value duplicate effective' => ['e1703=; e1703=HOSTONLY', 'HOSTONLY'],
            'surrounding cookies' => [
                'e1703_lang=English; e1703=LEGACY; theme=dark; e1703=HOSTONLY; votekey-73=abc', 'HOSTONLY',
            ],
        ];
    }

    /** @dataProvider pendingCases */
    public function testMigrationPending(string $header, bool $expected): void
    {
        $this->assertSame($expected, auth_cookie_migration_pending($header, 'e1703'));
    }

    public function pendingCases(): array
    {
        return [
            'empty header not pending' => ['', false],
            'single value not pending' => ['e1703=USER', false],
            'duplicate pending' => ['e1703=LEGACY; e1703=HOSTONLY', true],
            'empty value duplicate pending' => ['e1703=; e1703=HOSTONLY', true],
        ];
    }
}
