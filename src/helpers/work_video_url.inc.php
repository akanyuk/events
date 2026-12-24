<?php
/** URL validation, filename and IP policy for server-side video import. */

function work_video_in_cidr(string $packed, string $cidr, int $bits): bool {
    $network = @inet_pton($cidr);
    if ($network === false || strlen($network) !== strlen($packed)) return false;
    $bytes = intdiv($bits, 8);
    $remainder = $bits % 8;
    if ($bytes && substr($packed, 0, $bytes) !== substr($network, 0, $bytes)) return false;
    if ($remainder) {
        $mask = (0xff << (8 - $remainder)) & 0xff;
        if ((ord($packed[$bytes]) & $mask) !== (ord($network[$bytes]) & $mask)) return false;
    }
    return true;
}

function work_video_ip_allowed(string $ip): bool {
    $ip = trim($ip, '[]');
    if (!filter_var($ip, FILTER_VALIDATE_IP)) return false;
    // Localhost, private and special-purpose ranges are intentionally allowed.
    // Re-resolve and validate every redirect before connecting.
    return inet_pton($ip) !== false;
}

function work_video_url_parse(string $url): array {
    if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
        throw new RuntimeException('url');
    }
    try {
        $parts = parse_url($url);
    } catch (Throwable $error) {
        throw new RuntimeException('url');
    }
    if (!$parts || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        throw new RuntimeException('url');
    }
    $scheme = strtolower($parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) throw new RuntimeException('url');
    $host = strtolower(trim($parts['host'], '[]'));
    if ($host === '') throw new RuntimeException('url');
    if (filter_var($host, FILTER_VALIDATE_IP) === false
        && !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*\\.?$/iD', $host)) {
        throw new RuntimeException('url');
    }
    $defaultPort = $scheme === 'https' ? 443 : 80;
    $port = $parts['port'] ?? $defaultPort;
    if ((int)$port !== $defaultPort) throw new RuntimeException('url');
    $hostPart = strpos($host, ':') !== false ? '[' . $host . ']' : $host;
    $path = $parts['path'] ?? '/';
    if ($path === '' || $path[0] !== '/') $path = '/' . $path;
    $clean = $scheme . '://' . $hostPart . $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    return ['scheme' => $scheme, 'host' => $host, 'port' => $defaultPort, 'url' => $clean];
}

function work_video_url_resolve(string $host, int $port): array {
    $ips = [];
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips[] = $host;
    } else {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        foreach ($records ?: [] as $record) {
            if (!empty($record['ip'])) $ips[] = $record['ip'];
            if (!empty($record['ipv6'])) $ips[] = $record['ipv6'];
        }
        if (!$ips) {
            $ips = @gethostbynamel($host) ?: [];
        }
    }
    if (!$ips) throw new RuntimeException('download');
    foreach ($ips as $ip) {
        if (!work_video_ip_allowed($ip)) throw new RuntimeException('url_blocked');
    }
    return array_values(array_unique($ips));
}

function work_video_url_filename(string $url): string {
    $parts = @parse_url($url);
    $path = is_array($parts) && isset($parts['path']) ? $parts['path'] : '';
    $segments = explode('/', $path);
    $name = rawurldecode((string)end($segments));
    $name = preg_replace('/[\x00-\x1f\x7f\/\\\\\x{10000}-\x{10ffff}]/u', '', $name);
    if (!is_string($name)) $name = '';
    $name = trim($name);
    if ($name === '' || $name === '.' || $name === '..') $name = 'video.mp4';
    return mb_strlen($name) > 255 ? mb_substr($name, 0, 255) : $name;
}

function work_video_url_join(string $base, string $location): string {
    $location = trim($location);
    if ($location === '' || preg_match('/^[\x00-\x20\x7f]/', $location)) return '';
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $location)) return $location;
    $parts = @parse_url($base);
    if (!$parts || !isset($parts['scheme'], $parts['host'])) return '';
    $authority = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    if ($location[0] === '#') return $base;
    if ($location[0] === '?') return $authority . (($parts['path'] ?? '/') ?: '/') . $location;
    if (substr($location, 0, 2) === '//') return $parts['scheme'] . ':' . $location;
    if ($location[0] === '/') return $authority . $location;
    $path = $parts['path'] ?? '/';
    $slash = strrpos($path, '/');
    $dir = $slash === false ? '/' : substr($path, 0, $slash + 1);
    return $authority . $dir . $location;
}

function work_video_download_url(string $url, string $dest, int $maxBytes, ?callable $resolver = null): int {
    if ($maxBytes <= 0) throw new RuntimeException('limit');
    if (!is_callable('curl_init')) throw new RuntimeException('download');
    $file = @fopen($dest, 'w+b');
    if (!$file) throw new RuntimeException('storage');
    $ok = false;
    try {
        $deadline = microtime(true) + 240;
        $current = $url;
        $redirects = 0;
        while (true) {
            $parts = work_video_url_parse($current);
            $ips = $resolver ? $resolver($parts['host'], $parts['port']) : work_video_url_resolve($parts['host'], $parts['port']);
            if (!$ips || !is_array($ips)) throw new RuntimeException('download');
            $remaining = (int)ceil($deadline - microtime(true));
            if ($remaining <= 0) throw new RuntimeException('download');

            ftruncate($file, 0);
            rewind($file);
            $written = 0;
            $tooLarge = false;
            $writeFailed = false;
            $status = 0;
            $location = '';
            $length = null;

            $ch = curl_init($parts['url']);
            if (!$ch) throw new RuntimeException('storage');
            $options = [
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_HEADER => false,
                CURLOPT_PROXY => '',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => min(10, $remaining),
                CURLOPT_TIMEOUT => $remaining,
                CURLOPT_NOSIGNAL => true,
                CURLOPT_USERAGENT => 'events.retroscope.org video importer',
                CURLOPT_HTTPHEADER => ['Accept: video/webm,video/mp4,video/*;q=0.9,*/*;q=0.1'],
                CURLOPT_WRITEFUNCTION => function ($ch, $data) use ($file, $maxBytes, &$written, &$tooLarge, &$writeFailed) {
                    $length = strlen($data);
                    if ($written + $length > $maxBytes) {
                        $tooLarge = true;
                        return 0;
                    }
                    $bytes = fwrite($file, $data);
                    if ($bytes === false || $bytes !== $length) {
                        $writeFailed = true;
                        return 0;
                    }
                    $written += $length;
                    return $length;
                },
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use ($maxBytes, &$status, &$location, &$length, &$tooLarge) {
                    if (preg_match('~^HTTP/\\S+\\s+(\\d{3})~', $line, $match)) {
                        $status = (int)$match[1];
                        $location = '';
                        $length = null;
                        return strlen($line);
                    }
                    if (stripos($line, 'Location:') === 0) {
                        $location = trim(substr($line, 9));
                    } elseif (stripos($line, 'Content-Length:') === 0) {
                        $value = trim(substr($line, 15));
                        if (ctype_digit($value)) $length = (int)$value;
                        if ($status >= 200 && $status < 300 && $length !== null && $length > $maxBytes) {
                            $tooLarge = true;
                            return 0;
                        }
                    }
                    return strlen($line);
                },
            ];
            if (!filter_var($parts['host'], FILTER_VALIDATE_IP)) {
                $ip = $ips[0];
                $address = strpos($ip, ':') !== false ? '[' . $ip . ']' : $ip;
                $options[CURLOPT_RESOLVE] = [$parts['host'] . ':' . $parts['port'] . ':' . $address];
            }
            curl_setopt_array($ch, $options);
            curl_exec($ch);
            $errno = curl_errno($ch);
            curl_close($ch);

            if ($tooLarge) throw new RuntimeException('limit');
            if ($writeFailed) throw new RuntimeException('storage');
            if ($errno) throw new RuntimeException('download');
            if ($status >= 300 && $status < 400 && $location !== '') {
                if (++$redirects > 5) throw new RuntimeException('download');
                $current = work_video_url_join($parts['url'], $location);
                if ($current === '') throw new RuntimeException('download');
                continue;
            }
            if ($status < 200 || $status >= 300 || $written <= 0) throw new RuntimeException('download');
            fflush($file);
            $ok = true;
            return $written;
        }
    } finally {
        if (is_resource($file)) fclose($file);
        if (!$ok) @unlink($dest);
    }
}
