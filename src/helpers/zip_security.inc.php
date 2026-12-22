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

/**
 * Streams a single entry of an uploaded zip archive to a temporary file.
 *
 * The entry is read in chunks, so memory use does not depend on the entry
 * size. Returns the number of bytes written, or false on read/write failure
 * (including a truncated entry that yielded fewer bytes than declared).
 *
 * @param resource $zipArchive handle from zip_open()
 * @param resource $zipEntry handle from zip_read()
 * @param string $tmpPath destination file path
 * @param int $declaredSize uncompressed size declared in the entry header
 * @param callable|null $onChunk optional callback receiving cumulative bytes; false aborts
 * @param int $chunkSize bytes per read
 * @return int|false
 */
function zip_stream_entry_to_file($zipArchive, $zipEntry, $tmpPath, $declaredSize, $onChunk = null, $chunkSize = 65536) {
    $out = @fopen($tmpPath, 'wb');
    if ($out === false) {
        return false;
    }

    $declaredSize = max(0, intval($declaredSize));
    $chunkSize = max(1, intval($chunkSize));
    $written = 0;
    $failed = false;

    while (true) {
        $chunk = @zip_entry_read($zipEntry, $chunkSize);
        if ($chunk === false) {
            $failed = true;
            break;
        }
        if ($chunk === '') {
            break;
        }

        $chunkLength = strlen($chunk);
        if (@fwrite($out, $chunk) !== $chunkLength) {
            $failed = true;
            break;
        }

        $written += $chunkLength;
        if ($onChunk !== null && call_user_func($onChunk, $written) === false) {
            $failed = true;
            break;
        }
    }

    if (!@fclose($out)) {
        $failed = true;
    }

    if ($failed || $written < $declaredSize) {
        return false;
    }

    return $written;
}
