<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/chat_sso.inc.php';

/**
 * Unit tests for the SSO chat helper.
 */
class ChatSsoTest extends TestCase
{
    // Cross-repo fixture: stream tests/chat_token_test.php verifies this exact
    // string. Keep both copies identical; it pins the header, the JSON flags, the
    // base64url alphabet and the claim encoding shared by both repositories.
    private const FIXTURE_SECRET = 'chat-fixture-secret-0123456789ab';
    private const FIXTURE_TOKEN = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJodHRwczovL2V2ZW50cy5yZXRyb3NjZW5lLm9yZyIsImF1ZCI6InN0cmVhbSIsInN1YiI6NDIsInJlYWxuYW1lIjoiVGVzdCBVc2VyIiwiaWF0IjoxMDAwLCJleHAiOjQxMDI0NDQ4MDAsImp0aSI6ImZpeHR1cmUifQ._z3BY9V3XqfWJcfXc3LNtraFqth0XTX5aEzuNLmkwms';

    public function testFixtureTokenMatchesSharedAlgorithm(): void
    {
        $claims = [
            'iss' => 'https://events.retroscene.org',
            'aud' => 'stream',
            'sub' => 42,
            'realname' => 'Test User',
            'iat' => 1000,
            'exp' => 4102444800,
            'jti' => 'fixture',
        ];
        $this->assertSame(self::FIXTURE_TOKEN, chat_sso_sign($claims, self::FIXTURE_SECRET));
        $this->assertSame($claims, chat_sso_verify(self::FIXTURE_TOKEN, self::FIXTURE_SECRET, 1000));
    }

    public function testSignAndVerify(): void
    {
        $secret = '0123456789abcdef0123456789abcdef';
        $claims = [
            'iss' => 'https://events.retroscene.org',
            'aud' => 'stream',
            'sub' => 42,
            'realname' => 'Test User',
            'iat' => 1000,
            'exp' => 1300,
            'jti' => 'abc',
        ];
        $token = chat_sso_sign($claims, $secret);
        [$h, $p, $s] = explode('.', $token);

        $this->assertSame($claims, chat_sso_verify($token, $secret, 1001), 'verify returns claims');
        $this->assertNull(chat_sso_verify($token, $secret, 1300), 'verify rejects expired token');
        $this->assertNull(chat_sso_verify($token, 'x' . $secret, 1001), 'verify rejects wrong secret');
        $this->assertNull(
            chat_sso_verify($h . '.' . chat_sso_base64url('{"sub":43}') . '.' . $s, $secret, 1001),
            'verify rejects tampered payload'
        );
        $this->assertNull(chat_sso_verify($h . '.' . $p, $secret, 1001), 'verify rejects two-part token');
    }

    /** @dataProvider originCases */
    public function testOriginAllowed(string $origin, array $allowed, bool $expected): void
    {
        $this->assertSame($expected, chat_sso_origin_allowed($origin, $allowed));
    }

    public function originCases(): array
    {
        $allowed = ['https://stream.retroscene.org'];
        return [
            'allowed origin matches' => ['https://stream.retroscene.org', $allowed, true],
            'allowed origin ignores trailing slash' => ['https://stream.retroscene.org/', $allowed, true],
            'foreign origin rejected' => ['https://evil.example', $allowed, false],
            'prefix origin rejected' => ['https://stream.retroscene.org.evil.example', $allowed, false],
        ];
    }

    /** @dataProvider userCases */
    public function testUserAllowed(array $user, int $unverifiedGroupId, bool $expected): void
    {
        $this->assertSame($expected, chat_sso_user_allowed($user, $unverifiedGroupId));
    }

    public function userCases(): array
    {
        $ok = ['is_guest' => 0, 'is_blocked' => 0, 'is_group' => 0, 'group_id' => 3];
        return [
            'regular user allowed' => [$ok, 4, true],
            'guest rejected' => [['is_guest' => 1] + $ok, 4, false],
            'blocked rejected' => [['is_blocked' => 1] + $ok, 4, false],
            'group account rejected' => [['is_group' => 1] + $ok, 4, false],
            'unverified group rejected' => [['group_id' => 4] + $ok, 4, false],
        ];
    }

    /** @dataProvider returnUrlCases */
    public function testReturnUrl(string $value, array $origins, string $expected): void
    {
        $this->assertSame($expected, chat_sso_return_url($value, $origins));
    }

    public function returnUrlCases(): array
    {
        $origins = ['https://stream.retroscene.org'];
        return [
            'return url accepts allowed origin' => ['https://stream.retroscene.org/', $origins, 'https://stream.retroscene.org/'],
            'return url keeps port from allowlist' => ['http://localhost:8080/', ['http://localhost:8080'], 'http://localhost:8080/'],
            'return url rejects foreign host' => ['https://evil.example/phish', $origins, 'https://stream.retroscene.org/'],
            'return url rejects userinfo trick' => ['https://stream.retroscene.org@evil.example/', $origins, 'https://stream.retroscene.org/'],
            'return url rejects garbage' => ['not a url', $origins, 'https://stream.retroscene.org/'],
            'return url rejects missing value' => ['', $origins, 'https://stream.retroscene.org/'],
        ];
    }
}
