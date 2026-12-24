<?php
require_once __DIR__ . '/zip_security.inc.php';
require_once __DIR__ . '/release_inputs.inc.php';
require_once __DIR__ . '/release_zip.inc.php';
require_once __DIR__ . '/release_seven.inc.php';

/** A decoding failure is recoverable. Unsafe entries and storage errors are not. */
if (!class_exists('ReleaseFallback')) {
    class ReleaseFallback extends RuntimeException {}
}

/** Case-insensitive file and directory reservations, including implicit parent directories. */
class ReleaseNames {
    private array $files = [];
    private array $directories = [];

    private function conflicts(string $name): bool {
        $key = mb_strtolower($name, 'UTF-8');
        if (isset($this->directories[$key])) return true;
        while (true) {
            if (isset($this->files[$key])) return true;
            $slash = strrpos($key, '/');
            if ($slash === false) return false;
            $key = substr($key, 0, $slash);
        }
    }

    private function reserve(string $name): void {
        $key = mb_strtolower($name, 'UTF-8');
        $this->files[$key] = true;
        while (($slash = strrpos($key, '/')) !== false) {
            $key = substr($key, 0, $slash);
            $this->directories[$key] = true;
        }
    }

    public function single(string $name): string {
        $candidate = $name;
        for ($i = 2; $this->conflicts($candidate); $i++) {
            $candidate = $i . '_' . $name;
        }
        $this->reserve($candidate);
        return $candidate;
    }

    public function archive(array $entries, string $stem): string {
        $local = new self();
        $collision = false;
        foreach ($entries as [$name]) {
            if ($local->conflicts($name)) {
                throw new ReleaseFallback('Conflicting paths within the archive.');
            }
            $local->reserve($name);
            $collision = $collision || $this->conflicts($name);
        }
        $prefix = '';
        if ($collision) {
            $stem = trim($stem, '. ') ?: 'archive';
            $folder = $stem;
            for ($i = 2; $this->conflicts($folder); $i++) {
                $folder = $stem . '_' . $i;
            }
            $prefix = $folder . '/';
        }
        foreach ($entries as [$name]) $this->reserve($prefix . $name);
        return $prefix;
    }
}

function release_pack(ZipArchive $zip, array $files, string $binary, string $dir): array {
    $names = new ReleaseNames();
    $warnings = [];
    foreach (release_groups($files) as $group) {
        $entries = [];
        $prefix = '';
        if ($group['format'] !== '') {
            try {
                $entries = release_extract($group, $binary, $dir);
                if (!$entries) throw new ReleaseFallback('Archive contains no files.');
                $prefix = $names->archive($entries, $group['stem']);
            } catch (ReleaseFallback $error) {
                $entries = [];
                $warnings[] = implode(', ', array_column($group['parts'], 'basename')) . ' — ' .
                    $error->getMessage() . ' Archive contents could not be verified. Included as-is.';
            }
        }
        if (!$entries) {
            // Moving one volume independently would make the original set unreadable.
            $parts = $group['parts'];
            $partNames = array_map('mb_strtolower', array_column($parts, 'basename'));
            $keepTogether = count($parts) > 1 && count(array_unique($partNames)) === count($parts);
            foreach ($parts as $file) {
                $name = $keepTogether ? $file['basename'] : $names->single($file['basename']);
                $entries[] = [$name, $file['fullpath']];
            }
            if ($keepTogether) $prefix = $names->archive($entries, $group['stem']);
        }
        foreach ($entries as [$name, $path]) {
            if (!@$zip->addFile($path, $prefix . $name)) {
                throw new RuntimeException('Unable to add a file to the release archive.');
            }
        }
    }
    return $warnings;
}

/** An empty $previous means create only. Run the optional guard under the publication lock. */
function release_build(array $files, string $target, string $previous, string $comment, callable $saveName,
                       ?string $binary = null, ?callable $beforePublish = null): array {
    if (!$beforePublish && $previous !== $target && file_exists($target)) {
        throw new RuntimeException('File "' . basename($target) . '" already exists.');
    }
    $dir = sys_get_temp_dir() . '/release_' . bin2hex(random_bytes(12));
    if (!@mkdir($dir, 0700)) throw new RuntimeException('Unable to create release workspace.');
    $tmp = dirname($target) . '/.release_' . bin2hex(random_bytes(12));
    try {
        $zip = new ZipArchive();
        if (@$zip->open($tmp, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Unable to create release archive.');
        }
        try {
            $warnings = release_pack($zip, $files, $binary ?? '/usr/local/bin/7zz', $dir);
            if (!$zip->setArchiveComment($comment)) throw new RuntimeException('Unable to set archive comment.');
        } catch (Throwable $e) {
            $zip->unchangeAll();
            @$zip->close();
            throw $e;
        }
        if (!@$zip->close() || !is_file($tmp) || !@chmod($tmp, 0644)) {
            throw new RuntimeException('Unable to write release archive.');
        }
        // Serialize only the final name check and publication, not archive generation.
        $lock = @fopen(dirname($target), 'r');
        if (!$lock || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Unable to publish release archive.');
        }
        if ($beforePublish) $beforePublish();
        if ($previous === $target) {
            if (!$saveName()) throw new RuntimeException('Unable to confirm current release.');
            if (!@rename($tmp, $target)) throw new RuntimeException('Unable to replace release archive.');
        } else {
            // link() publishes without overwriting a different work's existing archive.
            if (!@link($tmp, $target)) throw new RuntimeException('Unable to publish release archive.');
            try {
                if (!$saveName()) throw new RuntimeException('Unable to update release file.');
            } catch (Throwable $e) {
                @unlink($target);
                throw $e;
            }
            if ($previous !== '' && is_file($previous) && !@unlink($previous)) {
                $warnings[] = 'Unable to remove the previous archive.';
            }
        }
        return $warnings;
    } finally {
        if (isset($lock) && is_resource($lock)) fclose($lock);
        if (is_file($tmp)) @unlink($tmp);
        foreach (new FilesystemIterator($dir) as $file) @unlink($file->getPathname());
        @rmdir($dir);
    }
}
