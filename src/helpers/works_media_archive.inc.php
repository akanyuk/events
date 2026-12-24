<?php
/**
 * Pure helpers for entry names in the admin work archive download.
 */

function works_media_archive_competition_segment($title) {
    return str_replace('/', '-', (string) $title);
}

function works_media_archive_name_segment($value) {
    return str_replace('/', '^', (string) $value);
}

function works_media_archive_work_directory($competitionTitle, $title, $author) {
    return works_media_archive_competition_segment($competitionTitle)
        . '/' . works_media_archive_name_segment($title . ' by ' . $author);
}

function works_media_archive_video_entry($competitionTitle, $title, $author, $index, $extension = 'mp4') {
    $extension = $extension === 'webm' ? 'webm' : 'mp4';
    $index = max(0, (int) $index);
    $suffix = $index > 0 ? ' (' . ($index + 1) . ')' : '';
    return '!beam/' . works_media_archive_competition_segment($competitionTitle)
        . '/' . works_media_archive_name_segment($title . ' by ' . $author . $suffix) . '.' . $extension;
}
