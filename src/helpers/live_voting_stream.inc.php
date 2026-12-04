<?php
/**
 * Helpers for the signed server-to-server API consumed by the stream
 * live voting frontend.
 *
 * Requests are plain JSON bodies signed with HMAC-SHA256 over a fixed
 * "stream-live-voting" prefix, the newline, and the exact raw body bytes.
 */

/**
 * Returns the string that is signed for $body.
 */
function live_voting_stream_canonical(string $body): string {
    return "stream-live-voting\n" . $body;
}

/**
 * Returns the lowercase hex HMAC-SHA256 of $body with $secret.
 */
function live_voting_stream_sign(string $body, string $secret): string {
    return hash_hmac('sha256', live_voting_stream_canonical($body), $secret);
}

/**
 * Whether $signature is a valid lowercase signature of $body made with
 * $secret, carrying a decoded integer `ts` within $ttl seconds of $now.
 */
function live_voting_stream_verify(string $body, string $signature, string $secret, int $now, int $ttl = 300): bool {
    $payload = json_decode($body, true);
    if (!is_array($payload) || !isset($payload['ts']) || !is_int($payload['ts'])) {
        return false;
    }

    if ($signature === '' || $signature !== strtolower($signature)) {
        return false;
    }

    $expected = live_voting_stream_sign($body, $secret);
    if (!hash_equals($expected, $signature)) {
        return false;
    }

    return abs($now - $payload['ts']) <= $ttl;
}

/**
 * Encodes $payload as a JSON request body, or null when it cannot be encoded.
 */
function live_voting_stream_body(array $payload): ?string {
    $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return $json === false ? null : $json;
}

/**
 * Returns the vote as an integer when it is a clear vote (0) or one of
 * $options; null for anything else.
 */
function live_voting_stream_vote_value($value, array $options): ?int {
    if (is_int($value)) {
        $vote = $value;
    } elseif (is_string($value) && preg_match('/\A(?:0|-?[1-9][0-9]*)\z/', $value) === 1) {
        $vote = (int) $value;
    } else {
        return null;
    }

    if ($vote === 0) {
        return 0;
    }

    $normalized = array_map('intval', $options);
    return in_array($vote, $normalized, true) ? $vote : null;
}

/**
 * Returns $value when it is a valid IP address, or an empty string.
 */
function live_voting_stream_client_ip($value): string {
    if (!is_string($value)) {
        return '';
    }
    $ip = filter_var($value, FILTER_VALIDATE_IP);
    return $ip === false ? '' : $ip;
}

/**
 * Returns $value without control characters, trimmed and limited to 512 bytes.
 */
function live_voting_stream_user_agent($value): string {
    $ua = is_scalar($value) ? (string) $value : '';
    $ua = preg_replace('/[\x00-\x1F\x7F]/', '', $ua);
    $ua = trim($ua);
    return substr($ua, 0, 512);
}
