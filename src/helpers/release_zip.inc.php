<?php

/** @return array[] Pairs of normalized entry names and caller-owned temporary paths. */
function release_zip_entries(string $path, string $dir): array {
    $dir = realpath($dir);
    if ($dir === false || !is_dir($dir) || !is_readable($path)) {
        throw new RuntimeException('Unable to access release files.');
    }

    $zip = new ZipArchive();
    // PHP 7.4 opens streams by name. CHECKCONS also rejects duplicate names.
    if (@$zip->open($path, ZipArchive::CHECKCONS) !== true) {
        throw new ReleaseFallback('Unable to open the ZIP archive.');
    }
    try {
        $count = $zip->numFiles;
        if (zip_archive_exceeds_limits($count, 0)) {
            throw new ReleaseFallback('The ZIP archive contains too many entries.');
        }
        $files = [];
        $declared = 0;
        $fallback = null;
        for ($i = 0; $i < $count; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false || !$zip->getExternalAttributesIndex($i, $system, $attributes)) {
                throw new ReleaseFallback('Unable to read ZIP entry metadata.');
            }
            $name = zip_safe_entry_name($stat['name']);
            if ($name === null) {
                throw new RuntimeException('The ZIP archive contains an unsafe path.');
            }
            $type = ($attributes >> 16) & 0170000;
            if ($type === 0120000) {
                throw new RuntimeException('The ZIP archive contains a symbolic link.');
            }
            $declared += $stat['size'];
            if ($stat['size'] < 0 || zip_archive_exceeds_limits($count, $declared)) {
                $fallback = 'The ZIP archive is too large to unpack.';
            }
            if (!empty($stat['encryption_method'])) {
                $fallback = 'The ZIP archive is password protected.';
            }
            if (in_array(substr($stat['name'], -1), ['/', '\\'], true) || $type === 0040000 || ($attributes & 0x10)) {
                continue;
            }
            if ($system === ZipArchive::OPSYS_UNIX && $type !== 0 && $type !== 0100000) {
                throw new RuntimeException('The ZIP archive contains a special file.');
            }
            $files[] = [$name, $stat];
        }
        // Inspect every available path before allowing an encrypted or oversized archive through.
        if ($fallback !== null) throw new ReleaseFallback($fallback);
        if (!$files) {
            throw new ReleaseFallback('The ZIP archive contains no files.');
        }

        $entries = [];
        $actual = 0;
        foreach ($files as [$name, $stat]) {
            $input = @$zip->getStream($stat['name']);
            if ($input === false) {
                throw new ReleaseFallback('Unable to decompress a ZIP entry.');
            }
            $tmp = $dir . '/zip_' . bin2hex(random_bytes(12));
            $output = @fopen($tmp, 'xb');
            if ($output === false) {
                fclose($input);
                throw new RuntimeException('Unable to create a temporary release file.');
            }
            try {
                $size = 0;
                $crc = hash_init('crc32b');
                while (!feof($input)) {
                    $chunk = @fread($input, 65536);
                    if ($chunk === false || ($chunk === '' && !feof($input))) {
                        throw new ReleaseFallback('Unable to read a ZIP entry.');
                    }
                    $length = strlen($chunk);
                    $actual += $length;
                    $size += $length;
                    if (zip_archive_exceeds_limits($count, $actual) || $size > $stat['size']) {
                        throw new ReleaseFallback('A ZIP entry exceeds its size limit.');
                    }
                    hash_update($crc, $chunk);
                    if (@fwrite($output, $chunk) !== $length) {
                        throw new RuntimeException('Unable to write a temporary release file.');
                    }
                }
                if ($size !== $stat['size'] || hash_final($crc) !== sprintf('%08x', $stat['crc'])) {
                    throw new ReleaseFallback('The ZIP archive contains a damaged file.');
                }
            } finally {
                fclose($input);
                if (!@fclose($output)) {
                    throw new RuntimeException('Unable to close a temporary release file.');
                }
            }
            $entries[] = [$name, $tmp];
        }
        return $entries;
    } finally {
        $zip->close();
    }
}
