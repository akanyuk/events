<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/stream_admin_access.inc.php';

/**
 * Unit tests for the stream admin-access request helper.
 */
class StreamAdminAccessTest extends TestCase
{
    private const BODY = '{"action":"access","alias":"dh2027winter","uid":42,"ts":1760000000}';
    private const SECRET = 'test-secret';

    public function testCanonicalAndSignature(): void
    {
        $this->assertSame("stream-admin-access\n" . self::BODY, stream_admin_access_canonical(self::BODY));
        $this->assertSame(
            'd23070bec4ae712065709c842c9aa917b708aae3e57ab5e411d67838b28495d7',
            stream_admin_access_sign(self::BODY, self::SECRET)
        );
    }

    public function testVerify(): void
    {
        $signature = stream_admin_access_sign(self::BODY, self::SECRET);

        $this->assertTrue(stream_admin_access_verify(self::BODY, $signature, self::SECRET, 1760000000), 'verify ok');
        $this->assertTrue(
            stream_admin_access_verify(self::BODY, $signature, self::SECRET, 1760000300),
            'verify ttl boundary inclusive'
        );
        $this->assertFalse(
            stream_admin_access_verify(self::BODY, $signature, self::SECRET, 1760000301),
            'verify expired'
        );
        $this->assertFalse(
            stream_admin_access_verify(self::BODY, stream_admin_access_sign(self::BODY, 'other'), self::SECRET, 1760000000),
            'verify wrong secret'
        );
        $this->assertFalse(
            stream_admin_access_verify(self::BODY, '', self::SECRET, 1760000000),
            'verify empty signature'
        );
        $this->assertFalse(
            stream_admin_access_verify(self::BODY, strtoupper($signature), self::SECRET, 1760000000),
            'verify uppercase signature'
        );
        $this->assertFalse(
            stream_admin_access_verify(
                'not-json',
                stream_admin_access_sign('not-json', self::SECRET),
                self::SECRET,
                1760000000
            ),
            'verify malformed body'
        );
        $this->assertFalse(
            stream_admin_access_verify(
                '{"action":"access"}',
                stream_admin_access_sign('{"action":"access"}', self::SECRET),
                self::SECRET,
                1760000000
            ),
            'verify missing ts'
        );
    }

    /** @dataProvider accessCases */
    public function testAccessDecision(array $permissions, array $managerIds, int $uid, bool $expected): void
    {
        $this->assertSame($expected, stream_admin_access_allows($permissions, $managerIds, $uid));
    }

    public function accessCases(): array
    {
        return [
            'allows a listed manager' => [[], [5, 7], 7, true],
            'allows the global events/manage permission' => [
                [['module' => 'events', 'action' => 'manage']], [], 9, true,
            ],
            'denies a user who is not a manager' => [
                [['module' => 'works', 'action' => 'manage']], [5], 9, false,
            ],
            'does not confuse an event id with a manager id' => [[], [2, 10, 42, 99], 73, false],
            'denies an unknown permission row' => [
                [['module' => 'events', 'action' => 'admin']], [], 9, false,
            ],
            'denies an empty uid' => [[], [0], 0, false],
        ];
    }
}
