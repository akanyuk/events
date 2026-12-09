<?php
/**
 * Helpers for the migration from the legacy host-scoped auth cookie.
 *
 * Older NFW releases set the auth cookie with `domain = '.' . HTTP_HOST`.
 * After the switch to host-only cookies (`domain = ''`) the browser keeps
 * both values under the same name, and PHP exposes only the first one - the
 * stale legacy cookie. That makes logout and account switching look broken:
 * the guest cookie written by logout is ignored while the old user cookie
 * still exists.
 *
 * The Cookie header does not carry domains, only values ordered by creation
 * time (RFC 6265, section 5.4), so the newest - host-only - cookie is last.
 */

/**
 * All values of a cookie with the given name found in a raw Cookie header.
 *
 * @param string $raw_header Value of $_SERVER['HTTP_COOKIE']
 * @param string $name Cookie name
 * @return array Decoded values in header order
 */
function auth_cookie_values(string $raw_header, string $name): array {
    if ($raw_header === '' || $name === '') {
        return array();
    }

    // Do not match `<name>_suffix=` or `<prefix><name>=`.
    $pattern = '/(?:^|;\s*)' . preg_quote($name, '/') . '=([^;]*)/';
    if (!preg_match_all($pattern, $raw_header, $matches)) {
        return array();
    }

    $values = array();
    foreach ($matches[1] as $value) {
        // PHP decodes cookie values the same way: '%2B' becomes '+', while a
        // literal '+' is kept.
        $values[] = rawurldecode($value);
    }

    return $values;
}

/**
 * Value to use for the current request: the last one the browser sent, which
 * is the host-only cookie created after the legacy one.
 *
 * @return string|null Null when the header holds no such cookie
 */
function auth_cookie_effective_value(string $raw_header, string $name): ?string {
    $values = auth_cookie_values($raw_header, $name);

    return $values ? end($values) : null;
}

/**
 * True when the browser sent both the legacy host-scoped cookie and the
 * host-only one, i.e. the migration is still pending for this visitor.
 */
function auth_cookie_migration_pending(string $raw_header, string $name): bool {
    return count(auth_cookie_values($raw_header, $name)) > 1;
}
