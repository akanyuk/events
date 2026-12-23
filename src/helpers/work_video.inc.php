<?php
require_once __DIR__ . '/works_display.inc.php';
require_once __DIR__ . '/work_video_url.inc.php';

function work_video_relative_path(string $key, int $createdAt): string {
    return date('Y', $createdAt) . '/' . $key . '.mp4';
}

function work_video_fits(array $sizes, int $bytes): bool {
    return $bytes > 0 && count($sizes) < 3 && array_sum($sizes) + $bytes <= 256 * 1024 * 1024;
}

function work_video_format(array $probe): bool {
    // FFmpeg uses the same demuxer for MOV, MP4, 3GP and several other formats.
    $format = $probe['format'] ?? [];
    if (!in_array('mp4', explode(',', $format['format_name'] ?? ''), true)
        || !preg_match('/^(isom|iso[2-9]|mp4[12]|avc1|M4V |MSNV|dash|f4v )$/iD', $format['tags']['major_brand'] ?? '')) {
        return false;
    }
    $video = false;
    foreach ($probe['streams'] ?? [] as $stream) {
        $codec = $stream['codec_name'] ?? '';
        if ($stream['codec_type'] === 'video' && empty($stream['disposition']['attached_pic'])) {
            if ($codec !== 'h264') return false;
            $video = true;
        } elseif ($stream['codec_type'] === 'audio' && $codec !== 'aac') {
            return false;
        }
    }
    return $video;
}

function work_video_probe(string $path): void {
    if (!is_callable('exec')) throw new RuntimeException('probe');
    $cmd = 'timeout -k 2 15 ffprobe -v error -protocol_whitelist file -f mov -enable_drefs 0 '
        . '-show_entries format=format_name:format_tags=major_brand:stream=codec_type,codec_name:stream_disposition=attached_pic '
        . '-of json ' . escapeshellarg($path) . ' 2>/dev/null';
    exec($cmd, $output, $status);
    if (in_array($status, [125, 126, 127], true)) throw new RuntimeException('probe');
    if ($status !== 0 || !work_video_format(json_decode(implode("\n", $output), true) ?: [])) {
        throw new RuntimeException('format');
    }
}

/** Temporary data is private to one work, uploader and random upload token. */
class WorkVideoUploads {
    const CHUNK_SIZE = 1048576;
    const TTL = 86400;
    private string $workPrefix;
    private string $prefix;

    public function __construct(string $dir, int $workID, int $userID) {
        $this->workPrefix = $dir . '/' . $workID . '-';
        $this->prefix = $this->workPrefix . $userID . '-';
    }

    public function start(string $filename, int $filesize, string $title, bool $replace = false): string {
        if (!preg_match('/^[^\x00-\x1f\x{10000}-\x{10ffff}\/\\\\]+\.mp4$/iuD', $filename) || mb_strlen($filename) > 255) {
            throw new RuntimeException('filename');
        }
        if (!work_video_fits([], $filesize)) throw new RuntimeException('limit');
        // Bound staging space separately so abandoned transfers cannot fill the disk.
        $this->cleanup();
        $pending = $own = [];
        foreach (glob($this->workPrefix . '*.json') as $file) {
            $data = json_decode(file_get_contents($file), true);
            if (!isset($data['filesize'])) throw new RuntimeException('storage');
            $pending[$file] = $data['filesize'];
            if (strpos($file, $this->prefix) === 0) $own[$file] = $data['filesize'];
        }
        if (!work_video_fits($pending, $filesize)) {
            if (!work_video_fits(array_diff_key($pending, $own), $filesize)) throw new RuntimeException('busy');
            if (!$replace) throw new RuntimeException('replace');
            foreach ($own as $file => $size) $this->cancel(substr($file, strlen($this->prefix), 32));
        }
        $token = bin2hex(random_bytes(16));
        $meta = json_encode(compact('filename', 'filesize', 'title'));
        if (!$meta || file_put_contents($this->prefix . $token . '.json', $meta) !== strlen($meta)) {
            throw new RuntimeException('storage');
        }
        return $token;
    }

    public function path(string $token): string {
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) throw new RuntimeException('expired');
        return $this->prefix . $token . '.part';
    }

    private function metadata(string $token): array {
        $file = $this->prefix . $token . '.json';
        if (!preg_match('/^[a-f0-9]{32}$/D', $token) || !is_file($file) || filemtime($file) < time() - self::TTL) {
            throw new RuntimeException('expired');
        }
        $meta = json_decode(file_get_contents($file), true);
        if (!$meta) throw new RuntimeException('storage');
        $meta['path'] = $this->prefix . $token . '.part';
        return $meta;
    }

    // Called with the work lock held. An identical retry must not append bytes twice.
    public function append(string $token, int $offset, string $bytes): int {
        $meta = $this->metadata($token);
        $path = $meta['path'];
        $end = $offset + strlen($bytes);
        if ($offset < 0 || $offset % self::CHUNK_SIZE || $bytes === ''
            || strlen($bytes) !== min(self::CHUNK_SIZE, $meta['filesize'] - $offset)) {
            throw new RuntimeException('chunk');
        }
        clearstatcache(true, $path);
        $length = is_file($path) ? filesize($path) : 0;
        if ($length === $end && file_get_contents($path, false, null, $offset) === $bytes) return $end;
        if ($length !== $offset) throw new RuntimeException('chunk');
        if (file_put_contents($path, $bytes, FILE_APPEND) !== strlen($bytes)) {
            $this->cancel($token);
            throw new RuntimeException('storage');
        }
        touch($this->prefix . $token . '.json');
        return $end;
    }

    public function complete(string $token): array {
        $meta = $this->metadata($token);
        clearstatcache(true, $meta['path']);
        if (!is_file($meta['path']) || filesize($meta['path']) !== $meta['filesize']) {
            throw new RuntimeException('chunk');
        }
        return $meta;
    }

    public function cancel(string $token): void {
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) throw new RuntimeException('expired');
        foreach (['.part', '.json'] as $suffix) {
            $file = $this->prefix . $token . $suffix;
            if (is_file($file) && !unlink($file)) throw new RuntimeException('storage');
        }
    }

    public function cleanup(): void {
        $cutoff = time() - self::TTL;
        foreach (glob($this->workPrefix . '*.{json,part}', GLOB_BRACE) as $file) {
            clearstatcache(true, $file);
            if (is_file($file) && filemtime($file) < $cutoff && !unlink($file)) throw new RuntimeException('storage');
        }
    }
}
