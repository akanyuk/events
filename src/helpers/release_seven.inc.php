<?php

/** Read only stdout. Reap the child even when the caller rejects a chunk. */
function release_seven_stdout(array $command, float $deadline): Generator {
    $process = @proc_open($command, [
        0 => ['file', '/dev/null', 'r'],
        1 => ['pipe', 'w'],
        2 => ['file', '/dev/null', 'w'],
    ], $pipes);
    if (!$process) {
        throw new ReleaseFallback('Cannot start 7-Zip.');
    }

    $stdout = $pipes[1];
    try {
        stream_set_blocking($stdout, false);
        while (microtime(true) < $deadline) {
            if (feof($stdout)) {
                // PHP 7.4 consumes the exit code on the first successful wait.
                $status = proc_get_status($process);
                if (!$status['running']) {
                    if ($status['exitcode'] !== 0) {
                        throw new ReleaseFallback('Cannot read archive.');
                    }
                    return;
                }
                usleep(1000);
                continue;
            }
            $read = [$stdout];
            $write = $except = null;
            if (@stream_select($read, $write, $except, 0, 100000) === false) {
                throw new ReleaseFallback('Cannot read 7-Zip output.');
            }
            if ($read) {
                $chunk = fread($stdout, 65536);
                if ($chunk === false) {
                    throw new ReleaseFallback('Cannot read 7-Zip output.');
                }
                if ($chunk !== '') {
                    yield $chunk;
                }
            }
        }
        throw new ReleaseFallback('Archive extraction timed out.');
    } finally {
        if (!isset($status) || $status['running']) {
            proc_terminate($process, 9);
        }
        fclose($stdout);
        proc_close($process);
    }
}

function release_seven_entries(string $binary, string $first, string $dir, int $volumes = 0): array {
    if (!is_executable($binary) || !function_exists('proc_open')) {
        throw new ReleaseFallback('7-Zip is unavailable.');
    }
    $deadline = microtime(true) + 30;
    $options = ['-mmt1', '-smemx256m', '-sccUTF-8', '-bd'];
    // Do not let auto-detection open unrelated formats or return raw split data.
    if (preg_match('/\.7z\.0{2,}1$/i', $first)) {
        $options[] = '-t7z.split';
    } elseif (preg_match('/\.rar$/i', $first)) {
        $signature = @file_get_contents($first, false, null, 0, 8);
        if ($signature === false) {
            throw new RuntimeException('Cannot read staged archive.');
        }
        $options[] = $signature === "Rar!\x1a\x07\x01\x00" ? '-trar5' : '-trar';
    } else {
        $options[] = '-t7z';
    }
    $options[] = '--';
    $options[] = $first;
    $listing = '';
    foreach (release_seven_stdout(array_merge([$binary, 'l', '-slt'], $options), $deadline) as $chunk) {
        $listing .= $chunk;
        if (strlen($listing) > 4 * 1024 * 1024) {
            throw new ReleaseFallback('Archive listing is too large.');
        }
    }

    $sections = explode("\n----------\n", $listing, 2);
    if (count($sections) !== 2) {
        throw new ReleaseFallback('Invalid archive listing.');
    }
    // A standalone RAR can open successfully even if a selected .r00 was ignored.
    if ($volumes > 1 && (!preg_match('/^Volumes = (\d+)$/m', $sections[0], $match) || (int)$match[1] !== $volumes)) {
        throw new ReleaseFallback('Not all selected archive volumes could be read.');
    }
    $listing = $sections[1];
    $files = [];
    $count = $total = 0;
    $fallback = null;
    foreach (explode("\n\n", rtrim($listing, "\n")) as $record) {
        $fields = [];
        foreach (explode("\n", $record) as $line) {
            $pair = explode(' = ', $line, 2);
            if (count($pair) !== 2 || isset($fields[$pair[0]])) {
                throw new ReleaseFallback('Invalid archive listing.');
            }
            $fields[$pair[0]] = $pair[1];
        }
        $name = zip_safe_entry_name($fields['Path'] ?? null);
        $attributes = $fields['Attributes'] ?? '';
        if ($name === null || preg_match('/(?:^|\s)[lbcps][rwxStTs-]{9}/', $attributes)
            || ($fields['Symbolic Link'] ?? '') !== '' || ($fields['Hard Link'] ?? '') !== ''
            || strpos($fields['Characteristics'] ?? '', 'Link:') !== false) {
            throw new RuntimeException('Unsafe archive entry.');
        }
        if (($fields['Encrypted'] ?? '-') === '+') {
            $fallback = 'Archive requires a password.';
        }
        if (!preg_match('/^\d+$/D', $fields['Size'] ?? '')) {
            throw new ReleaseFallback('Unknown archive entry size.');
        }
        $size = (int)$fields['Size'];
        ++$count;
        if (zip_archive_exceeds_limits($count, 0)) throw new ReleaseFallback('Archive exceeds extraction limits.');
        if (zip_archive_exceeds_limits($count, $size) || zip_archive_exceeds_limits($count, $total + $size)) {
            $fallback = 'Archive exceeds extraction limits.';
            continue;
        }
        $total += $size;
        if (($fields['Folder'] ?? '-') !== '+' && !preg_match('/^D|(?:^|\s)d[rwxStTs-]{9}/', $attributes)) {
            $files[] = [$name, $size];
        }
    }
    if ($fallback !== null) throw new ReleaseFallback($fallback);
    if (!$files) {
        throw new ReleaseFallback('Archive contains no files.');
    }

    // -so concatenates files in archive order. Split that stream once, even for solid archives.
    $stream = release_seven_stdout(array_merge([$binary, 'x', '-so'], $options), $deadline);
    $entries = [];
    $actual = 0;
    $chunk = '';
    foreach ($files as [$name, $remaining]) {
        $path = $dir . '/seven-' . bin2hex(random_bytes(12));
        $out = @fopen($path, 'xb');
        if (!$out) {
            throw new RuntimeException('Cannot create temporary archive file.');
        }
        try {
            while ($remaining > 0) {
                if ($chunk === '') {
                    $chunk = $stream->current();
                    if ($chunk === null) {
                        throw new ReleaseFallback('Truncated archive data.');
                    }
                    $actual += strlen($chunk);
                    if (zip_archive_exceeds_limits($count, $actual) || $actual > $total) {
                        throw new ReleaseFallback('Archive exceeds extraction limits.');
                    }
                    $stream->next();
                }
                $length = min(strlen($chunk), $remaining);
                if (@fwrite($out, $chunk, $length) !== $length) {
                    throw new RuntimeException('Cannot write temporary archive file.');
                }
                $remaining -= $length;
                $chunk = substr($chunk, $length);
            }
        } finally {
            if (!@fclose($out)) {
                throw new RuntimeException('Cannot close temporary archive file.');
            }
        }
        $entries[] = [$name, $path];
    }
    if ($chunk !== '' || $stream->valid()) {
        throw new ReleaseFallback('Unexpected archive data.');
    }
    return $entries;
}
