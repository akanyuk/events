<?php
/**
 * Unit tests for the SSO chat helper.
 *
 * Run: php tests/chat_sso_test.php
 */

require_once dirname(dirname(__DIR__)) . '/src/helpers/chat_sso.inc.php';

$failures = 0;
$assertions = 0;

function assert_same(string $name, $expected, $actual): void {
    global $failures, $assertions;
    $assertions++;
    if ($expected === $actual) {
        echo "ok - $name\n";
    } else {
        $failures++;
        echo "not ok - $name\n";
        echo "    expected: " . var_export($expected, true) . "\n";
        echo "    actual:   " . var_export($actual, true) . "\n";
    }
}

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

// Cross-repo fixture: stream tests/chat_token_test.php verifies this exact
// string. Keep both copies identical; it pins the header, the JSON flags, the
// base64url alphabet and the claim encoding shared by both repositories.
const FIXTURE_SECRET = 'chat-fixture-secret-0123456789ab';
const FIXTURE_TOKEN = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJodHRwczovL2V2ZW50cy5yZXRyb3NjZW5lLm9yZyIsImF1ZCI6InN0cmVhbSIsInN1YiI6NDIsInJlYWxuYW1lIjoiVGVzdCBVc2VyIiwiaWF0IjoxMDAwLCJleHAiOjQxMDI0NDQ4MDAsImp0aSI6ImZpeHR1cmUifQ._z3BY9V3XqfWJcfXc3LNtraFqth0XTX5aEzuNLmkwms';
$fixtureClaims = [
    'iss' => 'https://events.retroscene.org',
    'aud' => 'stream',
    'sub' => 42,
    'realname' => 'Test User',
    'iat' => 1000,
    'exp' => 4102444800,
    'jti' => 'fixture',
];
assert_same('fixture token matches the shared algorithm', FIXTURE_TOKEN, chat_sso_sign($fixtureClaims, FIXTURE_SECRET));
assert_same('fixture token verifies to the fixture claims', $fixtureClaims, chat_sso_verify(FIXTURE_TOKEN, FIXTURE_SECRET, 1000));

$token = chat_sso_sign($claims, $secret);
assert_same('verify returns claims', $claims, chat_sso_verify($token, $secret, 1001));
assert_same('verify rejects expired token', null, chat_sso_verify($token, $secret, 1300));
assert_same('verify rejects wrong secret', null, chat_sso_verify($token, 'x' . $secret, 1001));
[$h, $p, $s] = explode('.', $token);
assert_same('verify rejects tampered payload', null, chat_sso_verify($h . '.' . chat_sso_base64url('{"sub":43}') . '.' . $s, $secret, 1001));
assert_same('verify rejects two-part token', null, chat_sso_verify($h . '.' . $p, $secret, 1001));

assert_same('allowed origin matches', true, chat_sso_origin_allowed('https://stream.retroscene.org', ['https://stream.retroscene.org']));
assert_same('allowed origin ignores trailing slash', true, chat_sso_origin_allowed('https://stream.retroscene.org/', ['https://stream.retroscene.org']));
assert_same('foreign origin rejected', false, chat_sso_origin_allowed('https://evil.example', ['https://stream.retroscene.org']));
assert_same('prefix origin rejected', false, chat_sso_origin_allowed('https://stream.retroscene.org.evil.example', ['https://stream.retroscene.org']));

$ok = ['is_guest' => 0, 'is_blocked' => 0, 'is_group' => 0, 'group_id' => 3];
assert_same('regular user allowed', true, chat_sso_user_allowed($ok, 4));
assert_same('guest rejected', false, chat_sso_user_allowed(['is_guest' => 1] + $ok, 4));
assert_same('blocked rejected', false, chat_sso_user_allowed(['is_blocked' => 1] + $ok, 4));
assert_same('group account rejected', false, chat_sso_user_allowed(['is_group' => 1] + $ok, 4));
assert_same('unverified group rejected', false, chat_sso_user_allowed(['group_id' => 4] + $ok, 4));

$origins = ['https://stream.retroscene.org'];
assert_same('return url accepts allowed origin', 'https://stream.retroscene.org/', chat_sso_return_url('https://stream.retroscene.org/', $origins));
assert_same('return url keeps port from allowlist', 'http://localhost:8080/', chat_sso_return_url('http://localhost:8080/', ['http://localhost:8080']));
assert_same('return url rejects foreign host', 'https://stream.retroscene.org/', chat_sso_return_url('https://evil.example/phish', $origins));
assert_same('return url rejects userinfo trick', 'https://stream.retroscene.org/', chat_sso_return_url('https://stream.retroscene.org@evil.example/', $origins));
assert_same('return url rejects garbage', 'https://stream.retroscene.org/', chat_sso_return_url('not a url', $origins));
assert_same('return url rejects missing value', 'https://stream.retroscene.org/', chat_sso_return_url('', $origins));

echo "\n$assertions assertions, $failures failures\n";
exit($failures ? 1 : 0);
