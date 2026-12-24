<?php
/**
 * @desc Safe origin resolution for absolute links.
 *
 * When `site_url` is configured it is used as-is. Otherwise the request host is
 * accepted only from a small allowlist (loopback names, `main_domain` and its
 * subdomains); anything else falls back to `main_domain` or `localhost` so an
 * arbitrary Host header never leaks into generated links.
 */

/**
 * @param mixed $configuredSiteUrl
 * @param string $scheme
 * @param mixed $httpHost
 * @param mixed $mainDomain
 * @return string Origin without a trailing slash
 */
function request_origin($configuredSiteUrl, string $scheme, $httpHost, $mainDomain = ''): string
{
    if (is_string($configuredSiteUrl) && trim($configuredSiteUrl) !== '') {
        return rtrim(trim($configuredSiteUrl), '/');
    }

    $scheme = $scheme === 'https' ? 'https' : 'http';

    $main = request_origin_host($mainDomain);
    $mainHost = $main['host'];

    $requested = request_origin_host($httpHost);
    if ($requested['host'] !== '' && request_origin_host_allowed($requested['host'], $mainHost)) {
        return $scheme . '://' . $requested['name'];
    }

    if ($mainHost !== '') {
        return $scheme . '://' . $main['name'];
    }

    return $scheme . '://localhost';
}

/**
 * @param mixed $value Host, optionally with a valid port
 * @return array{host: string, name: string} Normalized hostname and host[:port]
 */
function request_origin_host($value): array
{
    $empty = array('host' => '', 'name' => '');
    if (!is_string($value)) {
        return $empty;
    }
    $value = strtolower(trim($value));
    if ($value === '') {
        return $empty;
    }

    $host = '';
    $port = '';
    if (preg_match('/\A\[([0-9a-f:]+)\](?::([0-9]{1,5}))?\z/', $value, $match)) {
        $host = $match[1];
        $port = $match[2] ?? '';
    } elseif (preg_match('/\A([a-z0-9](?:[a-z0-9.-]*[a-z0-9])?)(?::([0-9]{1,5}))?\z/', $value, $match)) {
        $host = $match[1];
        $port = $match[2] ?? '';
    } else {
        return $empty;
    }

    if (strpos($host, ':') !== false) {
        $name = '[' . $host . ']';
    } else {
        $name = $host;
    }
    if ($port !== '') {
        $portNumber = (int) $port;
        if ($portNumber < 1 || $portNumber > 65535) {
            return $empty;
        }
        $name .= ':' . $portNumber;
    }

    return array('host' => $host, 'name' => $name);
}

/**
 * @param string $host Normalized request hostname
 * @param string $mainHost Normalized main domain hostname (may be empty)
 */
function request_origin_host_allowed(string $host, string $mainHost): bool
{
    if (in_array($host, array('localhost', '127.0.0.1', '::1'), true)) {
        return true;
    }
    if ($mainHost === '') {
        return false;
    }
    return $host === $mainHost || substr($host, -strlen('.' . $mainHost)) === '.' . $mainHost;
}
