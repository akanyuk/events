<?php
/**
 * CORS helpers for the 53c browser clients of the public API.
 *
 * CORS is deliberately limited to the two 53c endpoints; the rest of the API
 * keeps its previous same-origin behaviour.
 */

/**
 * Whether $path is served to the 53c editor.
 */
function api_cors_endpoint(string $path): bool {
    return in_array($path, array(
        '/api/competitions/get53c',
        '/api/competitions/upload53c',
    ), true);
}

/**
 * Exact origin match. A trailing slash is ignored on both sides; the scheme
 * and host (including a non-default port) must match.
 */
function api_cors_origin_allowed(string $origin, array $allowedOrigins): bool {
    $origin = rtrim(trim($origin), '/');
    if ($origin === '') {
        return false;
    }

    foreach ($allowedOrigins as $allowed) {
        if (!is_string($allowed)) {
            continue;
        }
        if ($origin === rtrim(trim($allowed), '/')) {
            return true;
        }
    }

    return false;
}

/**
 * CORS headers for an allowed origin, an empty array otherwise.
 *
 * `Access-Control-Allow-Origin: *` is never returned: the 53c client sends
 * credentials (`withCredentials`), which requires an exact origin.
 *
 * @return array<string, string>
 */
function api_cors_headers(string $origin, array $allowedOrigins): array {
    if (!api_cors_origin_allowed($origin, $allowedOrigins)) {
        return array();
    }

    $origin = rtrim(trim($origin), '/');

    return array(
        'Access-Control-Allow-Origin' => $origin,
        'Access-Control-Allow-Credentials' => 'true',
        'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
        'Access-Control-Allow-Headers' => 'Content-Type',
        'Access-Control-Max-Age' => '600',
        'Vary' => 'Origin',
    );
}

/**
 * Sends CORS headers and answers preflight requests.
 *
 * @return bool true when an OPTIONS request was answered, false otherwise
 */
function api_cors_apply(string $origin, array $allowedOrigins, string $method): bool {
    foreach (api_cors_headers($origin, $allowedOrigins) as $name => $value) {
        // Vary may already contain Accept-Encoding; append instead of replacing.
        header($name . ': ' . $value, $name !== 'Vary');
    }

    if ($method === 'OPTIONS') {
        http_response_code(204);
        return true;
    }

    return false;
}
