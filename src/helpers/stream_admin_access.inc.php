<?php
/**
 * Helpers for the signed server-to-server operator-access check used by the
 * stream admin.
 *
 * Requests are plain JSON bodies signed with HMAC-SHA256 over a fixed
 * "stream-admin-access" prefix, the newline, and the exact raw body bytes.
 * The signature domain is separate from live voting so a voting signature can
 * never authorize an access check.
 */

/**
 * Returns the string that is signed for $body.
 */
function stream_admin_access_canonical(string $body): string {
    return "stream-admin-access\n" . $body;
}

/**
 * Returns the lowercase hex HMAC-SHA256 of $body with $secret.
 */
function stream_admin_access_sign(string $body, string $secret): string {
    return hash_hmac('sha256', stream_admin_access_canonical($body), $secret);
}

/**
 * Whether $signature is a valid lowercase signature of $body made with
 * $secret, carrying a decoded integer `ts` within $ttl seconds of $now.
 */
function stream_admin_access_verify(string $body, string $signature, string $secret, int $now, int $ttl = 300): bool {
    $payload = json_decode($body, true);
    if (!is_array($payload) || !isset($payload['ts']) || !is_int($payload['ts'])) {
        return false;
    }

    if ($signature === '' || $signature !== strtolower($signature)) {
        return false;
    }

    $expected = stream_admin_access_sign($body, $secret);
    if (!hash_equals($expected, $signature)) {
        return false;
    }

    return abs($now - $payload['ts']) <= $ttl;
}

/**
 * Whether $uid may manage the event.
 *
 * $managerUserIDs is events::getManagers($eventID) for that event, and
 * $permissions is the permission-row list returned by
 * permissions::getPermissions() for $uid's user record. The rule mirrors
 * NFW's `check_manage_event`: the user is listed as a manager of the event or
 * holds the global events/manage permission.
 */
function stream_admin_access_allows(array $permissions, array $managerUserIDs, int $uid): bool {
    if ($uid <= 0) {
        return false;
    }

    foreach ($managerUserIDs as $managerID) {
        if ((int) $managerID === $uid) {
            return true;
        }
    }

    foreach ($permissions as $permission) {
        if (!is_array($permission)) {
            continue;
        }
        if (($permission['module'] ?? '') === 'events' && ($permission['action'] ?? '') === 'manage') {
            return true;
        }
    }

    return false;
}
