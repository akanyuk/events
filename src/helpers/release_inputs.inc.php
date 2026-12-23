<?php
/** Only selected attachments are considered. Storage paths often have no extension. */
function release_format(array $file): string {
    $header = @file_get_contents($file['fullpath'], false, null, 0, 8);
    if ($header === false) {
        throw new RuntimeException('Unable to read release file: ' . $file['basename']);
    }
    if (in_array(substr($header, 0, 4), ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"], true)) return 'zip';
    if (substr($header, 0, 6) === "7z\xbc\xaf\x27\x1c") return '7z';
    if (substr($header, 0, 6) === "Rar!\x1a\x07") return 'rar';

    $extension = strtolower(pathinfo($file['basename'], PATHINFO_EXTENSION));
    if (in_array($extension, ['rar', '7z', 'zip'], true)) return $extension;
    $types = [
        'application/zip' => 'zip', 'application/x-zip-compressed' => 'zip',
        'application/x-rar' => 'rar', 'application/x-rar-compressed' => 'rar',
        'application/vnd.rar' => 'rar', 'application/x-7z-compressed' => '7z',
    ];
    return $types[strtolower($file['mime_type'] ?? '')] ?? '';
}

/** Group modern/legacy RAR and split 7z by name, preserving the first occurrence's position. */
function release_groups(array $files): array {
    $groups = [];
    foreach ($files as $index => $file) {
        $name = $file['basename'];
        if (zip_safe_entry_name($name) !== $name || strpos($name, '/') !== false) {
            throw new RuntimeException('Unsafe release filename.');
        }
        if (empty($file['fullpath']) || !is_file($file['fullpath'])) {
            throw new RuntimeException('Missing release file: ' . $name);
        }
        $format = release_format($file);
        $key = 'single:' . $index;
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $suffix = '.' . $format;
        $number = 1;
        $lower = mb_strtolower($name, 'UTF-8');
        if (preg_match('/^(.+)\.7z\.(\d{3,})$/D', $lower, $m) && (!$format || $format === '7z' || (int)$m[2] > 1)) {
            $format = '7z';
            $key = 'split:' . $m[1];
            $number = (int)$m[2];
            $suffix = '.7z.' . $m[2];
            $stem = $m[1];
        } elseif ($format === 'rar' && preg_match('/^(.+)\.part(\d+)\.rar$/D', $lower, $m)) {
            $key = 'part:' . $m[1];
            $number = (int)$m[2];
            $suffix = '.part' . $m[2] . '.rar';
            $stem = $m[1];
        } elseif (preg_match('/^(.+)\.(rar|r\d\d)$/D', $lower, $m) && (!$format || $format === 'rar')) {
            $format = 'rar';
            $key = 'rar:' . $m[1];
            $number = $m[2] === 'rar' ? 1 : (int)substr($m[2], 1) + 2;
            $suffix = '.' . $m[2];
            $stem = $m[1];
        }
        if (!isset($groups[$key])) {
            $groups[$key] = ['format'=>$format, 'stem'=>$stem, 'parts'=>[]];
        }
        $file['suffix'] = $suffix;
        $file['number'] = $number;
        $groups[$key]['parts'][] = $file;
    }
    foreach ($groups as &$group) {
        usort($group['parts'], function ($a, $b) { return $a['number'] <=> $b['number']; });
    }
    return array_values($groups);
}

function release_extract(array $group, string $binary, string $dir): array {
    $parts = $group['parts'];
    if ($group['format'] === 'zip') {
        return release_zip_entries($parts[0]['fullpath'], $dir);
    }
    if (!is_executable($binary)) {
        throw new ReleaseFallback('7-Zip is not available on the server.');
    }
    // Never let the decoder discover neighbouring uploads. Give it only the selected
    // volumes under generated, predictable names in a private directory.
    $prefix = $dir . '/' . bin2hex(random_bytes(8));
    foreach ($parts as $i => $file) {
        if ($file['number'] !== $i + 1) {
            throw new ReleaseFallback('Missing or duplicate archive volumes.');
        }
        $staged = $prefix . $file['suffix'];
        if (!@link($file['fullpath'], $staged) && !@copy($file['fullpath'], $staged)) {
            throw new RuntimeException('Unable to prepare archive volumes.');
        }
    }
    return release_seven_entries($binary, $prefix . $parts[0]['suffix'], $dir, count($parts));
}
