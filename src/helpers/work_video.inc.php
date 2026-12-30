<?php
require_once __DIR__ . '/works_display.inc.php';
require_once __DIR__ . '/work_video_url.inc.php';

function work_video_relative_path(string $key, int $createdAt, string $extension): string {
    if (!in_array($extension, ['mp4', 'webm'], true)) $extension = 'mp4';
    return date('Y', $createdAt) . '/' . $key . '.' . $extension;
}

function work_video_fits(array $sizes, int $bytes): bool {
    return $bytes > 0 && count($sizes) < 3 && array_sum($sizes) + $bytes <= 256 * 1024 * 1024;
}

/** EBML DocType from the first bytes of a Matroska/WebM file; ffprobe does not expose it. */
function work_video_ebml_doctype(string $header): string {
    if (strncmp($header, "\x1A\x45\xDF\xA3", 4) !== 0) return '';
    $pos = strpos($header, "\x42\x82");
    if ($pos === false) return '';
    $pos += 2;
    if (!isset($header[$pos])) return '';
    $first = ord($header[$pos]);
    $width = 1;
    $mask = 0x80;
    while ($width <= 8 && !($first & $mask)) {
        $mask >>= 1;
        $width++;
    }
    if ($width > 8) return '';
    $length = $first & (0xFF >> $width);
    for ($i = 1; $i < $width; $i++) {
        if (!isset($header[$pos + $i])) return '';
        $length = ($length << 8) | ord($header[$pos + $i]);
    }
    if ($length <= 0 || $length > 32) return '';
    $value = substr($header, $pos + $width, $length);
    return strtolower(rtrim($value, "\x00"));
}

/** Returns the stored extension (mp4 or webm), or an empty string for unsupported input. */
function work_video_extension(array $probe, string $docType = ''): string {
    // FFmpeg uses the same demuxer for MOV, MP4, 3GP and several other formats.
    // Matroska and WebM also share a demuxer, so the EBML DocType is checked separately.
    $format = $probe['format'] ?? [];
    $names = explode(',', $format['format_name'] ?? '');
    $mp4 = in_array('mp4', $names, true)
        && preg_match('/^(isom|iso[2-9]|mp4[12]|avc1|M4V |MSNV|dash|f4v )$/iD', $format['tags']['major_brand'] ?? '');
    $webm = in_array('webm', $names, true) && $docType === 'webm';
    if (!$mp4 && !$webm) return '';
    $videoCodecs = $mp4 ? ['h264'] : ['vp8', 'vp9', 'av1'];
    $audioCodecs = $mp4 ? ['aac'] : ['opus', 'vorbis'];
    $video = false;
    foreach ($probe['streams'] ?? [] as $stream) {
        $codec = $stream['codec_name'] ?? '';
        $type = $stream['codec_type'] ?? '';
        if ($type === 'video' && empty($stream['disposition']['attached_pic'])) {
            if (!in_array($codec, $videoCodecs, true)) return '';
            $video = true;
        } elseif ($type === 'audio' && !in_array($codec, $audioCodecs, true)) {
            return '';
        }
    }
    if (!$video) return '';
    return $mp4 ? 'mp4' : 'webm';
}

function work_video_format(array $probe, string $docType = ''): bool {
    return work_video_extension($probe, $docType) !== '';
}

/** Only a complete probe result can justify rejecting an upload as unsupported. */
function work_video_probe(string $path, int $workID, int $filesize): string {
    $start = hrtime(true);
    $status = null;
    $container = null;
    $codecs = [];
    $reason = 'exec_unavailable';
    try {
        if (!is_callable('exec')) throw new RuntimeException('probe');
        $reason = 'read_error';
        $header = @file_get_contents($path, false, null, 0, 256);
        if (!is_string($header) || $header === '') throw new RuntimeException('probe');
        $docType = work_video_ebml_doctype($header);
        $demuxer = $docType !== '' ? '-f matroska' : '-f mov -enable_drefs 0';
        $cmd = 'timeout -k 2 15 ffprobe -v error -protocol_whitelist file ' . $demuxer . ' '
            . '-show_entries format=format_name:format_tags=major_brand:stream=codec_type,codec_name:stream_disposition=attached_pic '
            . '-of json ' . escapeshellarg($path) . ' 2>/dev/null';
        $reason = 'process_error';
        exec($cmd, $output, $status);
        if ($status === 124) $reason = 'timeout';
        if ($status !== 0) throw new RuntimeException('probe');

        $reason = 'invalid_output';
        $probe = json_decode(implode("\n", $output), true);
        $name = $probe['format']['format_name'] ?? null;
        $brand = $probe['format']['tags']['major_brand'] ?? '';
        $streams = $probe['streams'] ?? null;
        if (!is_string($name) || !preg_match('/^[a-z0-9_,]{1,80}$/D', $name)
            || !is_string($brand) || !is_array($streams) || array_values($streams) !== $streams) {
            throw new RuntimeException('probe');
        }
        $container = $name;
        foreach ($streams as $stream) {
            $type = $stream['codec_type'] ?? null;
            if (!is_string($type) || $type === '') throw new RuntimeException('probe');
            if ($type !== 'video' && $type !== 'audio') continue;
            $cover = $stream['disposition']['attached_pic'] ?? 0;
            if (!in_array($cover, [0, 1], true)) throw new RuntimeException('probe');
            if ($type === 'video' && $cover) continue;
            $codec = $stream['codec_name'] ?? null;
            if (!is_string($codec) || !preg_match('/^[a-z0-9_]{1,40}$/D', $codec)) {
                throw new RuntimeException('probe');
            }
            $codecs[$codec] = $codec;
        }
        $extension = work_video_extension($probe, $docType);
        $reason = $extension === '' ? 'unsupported_format' : 'ok';
        if ($extension === '') throw new RuntimeException('format');
        return $extension;
    } finally {
        // Never log the input path, raw metadata or stderr: they can contain upload tokens.
        error_log('work_video_probe ' . json_encode([
            'work_id' => $workID, 'bytes' => $filesize,
            'duration_ms' => (int)((hrtime(true) - $start) / 1000000),
            'exit' => $status, 'reason' => $reason, 'container' => $container,
            'codecs' => array_values($codecs),
        ]));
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
        if (!preg_match('/^[^\x00-\x1f\x{10000}-\x{10ffff}\/\\\\]+\.(mp4|webm)$/iuD', $filename) || mb_strlen($filename) > 255) {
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
