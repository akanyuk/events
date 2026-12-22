<?php
function admin_work_has_youtube(array $links): bool {
    foreach ($links as $link) {
        $url = parse_url(trim($link['url']));
        if (isset($url['scheme']) && !in_array(strtolower($url['scheme']), ['http', 'https'], true)) continue;

        $host = strtolower($url['host'] ?? '');
        $path = $url['path'] ?? '';
        // YouTube's playlist endpoint also matches the 11-character video ID pattern.
        if (rtrim($path, '/') === '/embed/videoseries') continue;
        if ($host === 'youtu.be') {
            if (preg_match('~^/[\w-]{11}/?$~D', $path)) return true;
        } elseif (in_array($host, ['youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            if (preg_match('~^/embed/[\w-]{11}/?$~D', $path)) return true;
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com'], true)) {
            if (preg_match('~^/(?:shorts|live|embed|v)/[\w-]{11}/?$~D', $path)) return true;
            if ($path === '/watch' && preg_match('~(?:^|&)v=[\w-]{11}(?:&|$)~D', $url['query'] ?? '')) return true;
        }
    }
    return false;
}
