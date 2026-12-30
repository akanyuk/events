<?php
require_once SRC_ROOT . '/helpers/work_video.inc.php';

/** @desc Demonstration videos are separate from submitted files and release archives. */
class works_video {
    private const ROOT = VAR_ROOT . '/works_video';
    private const TEMP = self::ROOT . '/pending';
    private const LOCKS = self::ROOT . '/locks';
    private static array $videos = [];

    public static function installed(): bool {
        static $installed;
        return $installed ?? ($installed = NFW::i()->db->table_exists('works_video'));
    }

    private static function query(array $query) {
        $result = NFW::i()->db->query_build($query);
        if (!$result) throw new RuntimeException('storage');
        return $result;
    }

    public static function preload(array $ids): void {
        if (!$ids) return;
        $ids = array_map('intval', $ids);
        foreach ($ids as $id) self::$videos[$id] = [];
        if (!self::installed()) return;
        $result = self::query([
            'SELECT' => 'id, work_id, title, filename, filesize', 'FROM' => 'works_video',
            'WHERE' => 'work_id IN (' . implode(',', $ids) . ')', 'ORDER BY' => 'work_id, id',
        ]);
        while ($row = NFW::i()->db->fetch_assoc($result)) {
            self::$videos[$row['work_id']][] = $row;
        }
    }

    public static function forWork(int $workID): array {
        if (!isset(self::$videos[$workID])) self::preload([$workID]);
        return self::$videos[$workID];
    }

    /** Existing video files of a work for the admin archive download, ordered by id. */
    public static function archiveFiles(int $workID): array {
        if (!self::installed()) return [];
        $result = self::query([
            'SELECT' => 'id, storage_key, created_at, extension', 'FROM' => 'works_video',
            'WHERE' => 'work_id=' . $workID, 'ORDER BY' => 'id',
        ]);
        $files = [];
        while ($row = NFW::i()->db->fetch_assoc($result)) {
            if (!preg_match('/^[a-f0-9]{32}$/D', $row['storage_key'])) continue;
            $files[] = [
                'id' => (int)$row['id'],
                'extension' => $row['extension'] === 'webm' ? 'webm' : 'mp4',
                'path' => self::ROOT . '/' . work_video_relative_path($row['storage_key'], $row['created_at'], $row['extension']),
            ];
        }
        return $files;
    }

    private static function find(int $id): array {
        $result = self::query(['SELECT' => '*', 'FROM' => 'works_video', 'WHERE' => 'id=' . $id]);
        $video = NFW::i()->db->fetch_assoc($result);
        if (!$video || !preg_match('/^[a-f0-9]{32}$/D', $video['storage_key'])) {
            throw new RuntimeException('missing');
        }
        return $video;
    }

    /** Access is checked for each request, including seeks and bookmarked links. */
    public static function playbackPath(int $id): string {
        $app = NFW::i();
        $result = self::query([
            'SELECT' => 'v.storage_key, v.created_at, v.extension, w.posted_by, w.status, c.event_id, c.voting_from, c.voting_to, e.is_hidden',
            'FROM' => 'works_video AS v',
            'JOINS' => [
                ['INNER JOIN' => 'works AS w', 'ON' => 'w.id=v.work_id'],
                ['INNER JOIN' => 'competitions AS c', 'ON' => 'c.id=w.competition_id'],
                ['INNER JOIN' => 'events AS e', 'ON' => 'e.id=c.event_id'],
            ],
            'WHERE' => 'v.id=' . $id,
        ]);
        $row = $app->db->fetch_assoc($result);
        if (!$row || !preg_match('/^[a-f0-9]{32}$/D', $row['storage_key'])) return '';
        if (works_row_is_public($row, (new works())->attributes['status']['options'], $app->actual_date)) {
            return work_video_relative_path($row['storage_key'], $row['created_at'], $row['extension']);
        }
        if (!$app->user['is_guest'] && ($row['posted_by'] == $app->user['id']
            || $app->checkPermissions('monitoring', 'admin') || in_array($row['event_id'], events::getManaged()))) {
            return work_video_relative_path($row['storage_key'], $row['created_at'], $row['extension']);
        }
        return '';
    }

    private static function ensureDirs(): void {
        foreach ([self::ROOT, self::LOCKS, self::TEMP] as $dir) {
            if (!is_dir($dir) && !@mkdir($dir, 0755) && !is_dir($dir)) throw new RuntimeException('storage');
        }
    }

    // MyISAM cannot hold a transaction across quota checks, file moves and row changes.
    // All writers, including work deletion, take the same lock on the shared disk.
    private static function locked(int $workID, callable $operation) {
        self::ensureDirs();
        $lock = fopen(self::LOCKS . '/lock-' . ($workID % 256), 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('storage');
        try {
            unset(self::$videos[$workID]);
            return $operation();
        } finally {
            fclose($lock);
        }
    }

    public static function cleanup(): void {
        $cutoff = time() - WorkVideoUploads::TTL;
        $workIDs = [];
        foreach (glob(self::TEMP . '/*.{json,part}', GLOB_BRACE) as $path) {
            if (is_file($path) && filemtime($path) < $cutoff) $workIDs[(int)basename($path)] = true;
        }
        foreach ($workIDs as $id => $unused) {
            self::locked($id, function () use ($id) {
                (new WorkVideoUploads(self::TEMP, $id, 0))->cleanup();
            });
        }
    }

    private static function checkSize(int $workID, int $size): void {
        if (!work_video_fits(array_column(self::forWork($workID), 'filesize'), $size)) {
            throw new RuntimeException('limit');
        }
    }

    private static function remainingSpace(int $workID): int {
        $result = self::query([
            'SELECT' => 'COUNT(*) AS cnt, COALESCE(SUM(filesize),0) AS total',
            'FROM' => 'works_video', 'WHERE' => 'work_id=' . $workID,
        ]);
        $row = NFW::i()->db->fetch_assoc($result);
        if (!$row || (int)$row['cnt'] >= 3) return 0;
        return max(0, 256 * 1024 * 1024 - (int)$row['total']);
    }

    private static function assertManaged(int $workID): void {
        $result = self::query([
            'SELECT' => 'c.event_id', 'FROM' => 'works AS w',
            'JOINS' => [['INNER JOIN' => 'competitions AS c', 'ON' => 'c.id=w.competition_id']],
            'WHERE' => 'w.id=' . $workID,
        ]);
        $work = NFW::i()->db->fetch_assoc($result);
        if (!$work || !in_array($work['event_id'], events::getManaged())) throw new RuntimeException('forbidden');
    }

    private static function commit(int $workID, int $userID, string $token, string $sourcePath,
        string $filename, string $title, int $filesize): void {
        self::checkSize($workID, $filesize);
        $extension = work_video_probe($sourcePath, $workID, $filesize);
        $createdAt = time();
        $path = self::ROOT . '/' . work_video_relative_path($token, $createdAt, $extension);
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0755) && !is_dir($dir)) throw new RuntimeException('storage');
        if (!rename($sourcePath, $path)) throw new RuntimeException('storage');
        $db = NFW::i()->db;
        $name = $db->escape($filename);
        $title = $db->escape($title);
        try {
            self::query([
                'INSERT' => 'work_id, user_id, storage_key, filename, title, filesize, created_at, extension',
                'INTO' => 'works_video',
                'VALUES' => "$workID, $userID, '$token', '$name', '$title', $filesize, $createdAt, '$extension'",
            ]);
        } catch (Throwable $error) {
            rename($path, $sourcePath);
            throw $error;
        }
        unset(self::$videos[$workID]);
        works_activity::adminVideoAdded($workID, $filename);
    }

    private static function published(int $workID, int $userID, string $token): bool {
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) throw new RuntimeException('expired');
        $existing = self::query(['SELECT' => 'id', 'FROM' => 'works_video',
            'WHERE' => "storage_key='$token' AND work_id=$workID AND user_id=$userID"]);
        return (bool)NFW::i()->db->fetch_assoc($existing);
    }

    private static function publish(WorkVideoUploads $uploads, int $workID, int $userID, string $token): void {
        if (self::published($workID, $userID, $token)) return;
        $meta = $uploads->complete($token);
        try {
            self::commit($workID, $userID, $token, $meta['path'], $meta['filename'], $meta['title'], (int)$meta['filesize']);
        } catch (RuntimeException $error) {
            if (in_array($error->getMessage(), ['format', 'limit'], true)) $uploads->cancel($token);
            throw $error;
        }
        $uploads->cancel($token);
    }

    private static function importUrl(int $workID, array $request): array {
        self::assertManaged($workID);
        $url = $request['url'] ?? '';
        if (!is_string($url)) throw new RuntimeException('url');
        $url = trim($url);
        $parts = work_video_url_parse($url);
        $remaining = self::remainingSpace($workID);
        if ($remaining <= 0) throw new RuntimeException('limit');
        $filename = work_video_url_filename($url);
        $userID = (int)NFW::i()->user['id'];
        self::ensureDirs();
        $uploads = new WorkVideoUploads(self::TEMP, $workID, $userID);
        $token = bin2hex(random_bytes(16));
        $path = $uploads->path($token);
        try {
            $size = work_video_download_url($parts['url'], $path, $remaining);
            self::locked($workID, function () use ($workID, $userID, $token, $path, $filename, $size) {
                self::assertManaged($workID);
                self::commit($workID, $userID, $token, $path, $filename, '', $size);
            });
        } catch (RuntimeException $error) {
            if (is_file($path)) @unlink($path);
            throw $error;
        } catch (Throwable $error) {
            if (is_file($path)) @unlink($path);
            throw new RuntimeException('storage');
        }
        return ['videos' => self::forWork($workID)];
    }

    /** Called only by the work editor after the works/update permission check. */
    public static function edit(int $workID, array $request, array $files): array {
        if (($request['op'] ?? '') === 'link') return self::importUrl($workID, $request);
        return self::locked($workID, function () use ($workID, $request, $files) {
            $app = NFW::i();
            $db = $app->db;
            $userID = (int)$app->user['id'];
            // The work may have been deleted or transferred while waiting for the lock.
            self::assertManaged($workID);
            $uploads = new WorkVideoUploads(self::TEMP, $workID, $userID);
            $op = $request['op'] ?? '';
            $token = $request['token'] ?? '';
            if (!is_string($token) || !is_string($op)) throw new RuntimeException('request');
            $title = '';
            if ($op === 'title') {
                $rawTitle = $request['title'] ?? '';
                if (!is_string($rawTitle)) throw new RuntimeException('request');
                $title = trim($rawTitle);
                if (mb_strlen($title) > 100 || !preg_match('/^[^\x00-\x1f\x{10000}-\x{10ffff}]*$/uD', $title)) {
                    throw new RuntimeException('title');
                }
            }
            switch ($op) {
                case 'start':
                    $size = filter_var($request['filesize'] ?? null, FILTER_VALIDATE_INT);
                    self::checkSize($workID, (int)$size);
                    $filename = $request['filename'] ?? '';
                    if (!is_string($filename)) throw new RuntimeException('filename');
                    return ['token' => $uploads->start($filename, $size, '', ($request['replace'] ?? '') === '1')];
                case 'chunk':
                    $file = $files['chunk'] ?? [];
                    $offset = filter_var($request['offset'] ?? null, FILTER_VALIDATE_INT);
                    if ($offset === false || ($file['error'] ?? null) !== UPLOAD_ERR_OK
                        || $file['size'] > WorkVideoUploads::CHUNK_SIZE || !is_uploaded_file($file['tmp_name'])) {
                        throw new RuntimeException('chunk');
                    }
                    return ['offset' => $uploads->append($token, $offset, file_get_contents($file['tmp_name']))];
                case 'finish':
                    self::publish($uploads, $workID, $userID, $token);
                    break;
                case 'cancel':
                    // The client may have lost the response to a successful finish.
                    if (self::published($workID, $userID, $token)) {
                        return ['published' => true, 'videos' => self::forWork($workID)];
                    }
                    $uploads->cancel($token);
                    return ['ok' => true];
                case 'title':
                case 'delete':
                    $id = (int)filter_var($request['id'] ?? null, FILTER_VALIDATE_INT);
                    $video = self::find($id);
                    if ((int)$video['work_id'] !== $workID) throw new RuntimeException('missing');
                    if ($op === 'delete') {
                        self::erase($video);
                    } else {
                        self::query(['UPDATE' => 'works_video', 'SET' => "title='" . $db->escape($title) . "'", 'WHERE' => 'id=' . $id]);
                    }
                    break;
                default:
                    throw new RuntimeException('request');
            }
            return ['videos' => self::forWork($workID)];
        });
    }

    private static function erase(array $video, bool $recordActivity = true): void {
        $path = self::ROOT . '/' . work_video_relative_path($video['storage_key'], $video['created_at'], $video['extension'] ?? 'mp4');
        if (is_file($path) && !unlink($path)) throw new RuntimeException('storage');
        self::query(['DELETE' => 'works_video', 'WHERE' => 'id=' . (int)$video['id']]);
        unset(self::$videos[$video['work_id']]);
        if ($recordActivity) {
            works_activity::adminVideoDeleted((int)$video['work_id'], $video['filename']);
        }
        logs::write('Video ' . $video['id'] . ' (' . $video['filename'] . ') deleted from work ' . $video['work_id']);
    }

    public static function remove(int $id): void {
        $video = self::find($id);
        self::locked((int)$video['work_id'], function () use ($id) {
            self::erase(self::find($id));
        });
    }

    public static function deleteWithWork(int $workID, callable $deleteWork): bool {
        if (!self::installed()) return $deleteWork();
        return self::locked($workID, function () use ($workID, $deleteWork) {
            foreach (self::forWork($workID) as $video) self::erase(self::find($video['id']), false);
            foreach (glob(self::TEMP . '/' . $workID . '-*') as $file) {
                if (is_file($file) && !unlink($file)) throw new RuntimeException('storage');
            }
            return $deleteWork();
        });
    }
}
