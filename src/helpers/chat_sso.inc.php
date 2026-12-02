<?php
/**
 * Helpers for the SSO handoff from events to the stream chat.
 *
 * Tokens are compact JWT-like values: base64url(header) . '.' .
 * base64url(claims) . '.' . base64url(HMAC-SHA256 signature).
 * They are signed and verified with a shared secret and are never
 * accepted without a numeric `exp` in the future.
 */

/**
 * Encodes $data as base64url (base64 without padding, URL-safe alphabet).
 */
function chat_sso_base64url(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * Signs $claims into a compact token with $secret.
 */
function chat_sso_sign(array $claims, string $secret): string {
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    $header = chat_sso_base64url(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], $flags));
    $payload = chat_sso_base64url(json_encode($claims, $flags));
    $signature = chat_sso_base64url(hash_hmac('sha256', "$header.$payload", $secret, true));
    return "$header.$payload.$signature";
}

/**
 * Returns the claims of a valid token, or null when it is malformed,
 * signed with another secret, or expired at $now (`exp <= $now`).
 */
function chat_sso_verify(string $token, string $secret, int $now): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }
    [$header, $payload, $signature] = $parts;

    $expected = chat_sso_base64url(hash_hmac('sha256', "$header.$payload", $secret, true));
    if (!hash_equals($expected, $signature)) {
        return null;
    }

    $json = base64_decode(strtr($payload, '-_', '+/') . str_repeat('=', (4 - strlen($payload) % 4) % 4), true);
    if ($json === false) {
        return null;
    }
    $claims = json_decode($json, true);
    if (!is_array($claims) || !isset($claims['exp']) || !is_numeric($claims['exp']) || (int) $claims['exp'] <= $now) {
        return null;
    }
    return $claims;
}

/**
 * Whether $origin is one of $allowedOrigins (exact match, trailing slashes ignored).
 */
function chat_sso_origin_allowed(string $origin, array $allowedOrigins): bool {
    $origin = rtrim($origin, '/');
    foreach ($allowedOrigins as $allowed) {
        if ($origin === rtrim((string) $allowed, '/')) {
            return true;
        }
    }
    return false;
}

/**
 * Whether $user may join the chat: not a guest, not blocked, not a group
 * account and not from the unverified group.
 */
function chat_sso_user_allowed(array $user, int $unverifiedGroupId): bool {
    if (!empty($user['is_guest']) || !empty($user['is_blocked']) || !empty($user['is_group'])) {
        return false;
    }
    return (int) ($user['group_id'] ?? 0) !== $unverifiedGroupId;
}

/**
 * Normalizes a return URL to `origin/` when its origin is allowed,
 * falling back to the first allowed origin.
 */
function chat_sso_return_url(string $candidate, array $allowedOrigins): string {
    $fallback = isset($allowedOrigins[0]) ? rtrim((string) $allowedOrigins[0], '/') . '/' : '';

    $parts = parse_url($candidate);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return $fallback;
    }

    $origin = $parts['scheme'] . '://' . $parts['host'];
    if (isset($parts['port'])) {
        $origin .= ':' . $parts['port'];
    }

    return chat_sso_origin_allowed($origin, $allowedOrigins)
        ? rtrim($origin, '/') . '/'
        : $fallback;
}
