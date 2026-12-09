<?php
/**
 * Helpers for safely repacking uploaded zip archives into release archives.
 *
 * Pure functions, covered by tests/security_medium_test.php.
 */

/**
 * Returns a normalized archive entry name that cannot escape the extraction
 * directory, or null when the name is unsafe.
 *
 * @param mixed $name
 * @return string|null
 */
function zip_safe_entry_name($name) {
    if (!is_string($name)) {
        return null;
    }

    $name = str_replace('\\', '/', $name);
    if ($name === '' || strpos($name, "\0") !== false || strlen($name) > 255) {
        return null;
    }

    if ($name[0] === '/' || preg_match('/\A[A-Za-z]:/', $name) === 1) {
        return null;
    }

    $segments = array();
    foreach (explode('/', $name) as $segment) {
        if ($segment === '' || $segment === '.') {
            continue;
        }
        if ($segment === '..') {
            return null;
        }
        $segments[] = $segment;
    }

    if (empty($segments)) {
        return null;
    }

    return implode('/', $segments);
}

/**
 * Whether an archive exceeds the release repacking limits.
 *
 * @param int $entries number of entries read so far
 * @param int $totalBytes declared uncompressed size so far
 * @return bool
 */
function zip_archive_exceeds_limits($entries, $totalBytes) {
    $maxEntries = 2000;
    $maxTotalBytes = 256 * 1024 * 1024;

    return intval($entries) > $maxEntries || intval($totalBytes) > $maxTotalBytes;
}
