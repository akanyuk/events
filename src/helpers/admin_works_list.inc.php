<?php
require_once __DIR__ . '/admin_work_video.inc.php';
require_once __DIR__ . '/works_display.inc.php';

function admin_work_review(array $work, int $now): array {
    $type = $work['works_type'];
    $media = [];
    if (!empty($work['audio_files'])) $media[] = 'audio';
    if (!empty($work['image_files'])) $media[] = 'image';
    if (!empty($work['video_count'])) $media[] = 'video';
    if (admin_work_has_youtube($work['links'])) $media[] = 'youtube';
    $hasLink = false;
    foreach ($work['links'] as $link) {
        $url = trim($link['url']);
        if ($url === '') continue;
        $hasLink = true;
        if (preg_match('~^(?:https?:)?//(?:www\.)?rutube\.ru/(?:video/(?:private/)?|play/embed/|shorts/)[a-z0-9_-]+/?(?:[?#].*)?$~iD', $url)) {
            $media[] = 'rutube';
            break;
        }
    }
    $missing = [];
    if (in_array($type, ['picture', 'demo'], true) && empty($work['screenshot'])) $missing[] = 'screenshot';
    if ($type === 'music' && !in_array('audio', $media)) $missing[] = 'audio';
    if ($type === 'picture' && !in_array('image', $media)) $missing[] = 'image';
    if ($type === 'demo' && !array_intersect(['video', 'youtube', 'rutube'], $media)) $missing[] = 'video';
    if ($type === 'other' && !$media) {
        $window = works_public_window((int)$work['voting_from'], (int)$work['voting_to'], $now);
        $files = $window['release_status']['available'] ? 'release_files' : 'voting_files';
        if ($hasLink) $media[] = 'link';
        if (trim((string)($work['external_html'] ?? '')) !== '') $media[] = 'html';
        if (!empty($work['release_link']) || !empty($work[$files])) $media[] = 'file';
        if (!$media) $missing[] = 'content';
    }
    $eligible = $work['status_info']['release'];
    return [
        'media' => $media, 'missing' => $missing,
        'problem' => in_array((int)$work['status'], [0, 3, 5], true) || ($eligible && $missing),
        'no_release' => $eligible && empty($work['release_link']),
    ];
}

function admin_work_order_valid(array $submitted, array $expectedIds): bool {
    if (!$submitted || count($submitted) !== count($expectedIds)) return false;
    foreach ($submitted as $id) {
        if ((!is_string($id) && !is_int($id)) || !preg_match('/^[1-9][0-9]*$/D', (string)$id)) return false;
    }
    sort($submitted, SORT_STRING);
    sort($expectedIds, SORT_STRING);
    return array_map('strval', $submitted) === array_map('strval', $expectedIds);
}
