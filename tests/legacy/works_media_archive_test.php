<?php
$failures = $checks = 0;
function assert_same($name, $expected, $actual) {
    global $failures, $checks;
    ++$checks;
    if ($expected !== $actual) {
        ++$failures;
        echo "not ok - $name: ", var_export($actual, true), "\n";
    } else {
        echo "ok - $name\n";
    }
}

require_once __DIR__ . '/../../src/helpers/works_media_archive.inc.php';

assert_same('compo without slash', 'Compo', works_media_archive_competition_segment('Compo'));
assert_same('slash in compo segment', 'ZX-ABC', works_media_archive_competition_segment('ZX/ABC'));
assert_same('slash in work directory name', 'Compo/De^mo by A^B', works_media_archive_work_directory('Compo', 'De/mo', 'A/B'));
assert_same('slash in compo directory', 'ZX-ABC/Demo by A', works_media_archive_work_directory('ZX/ABC', 'Demo', 'A'));
assert_same('first video entry', '!beam/Compo/Demo by A.mp4', works_media_archive_video_entry('Compo', 'Demo', 'A', 0));
assert_same('second video entry', '!beam/Compo/Demo by A (2).mp4', works_media_archive_video_entry('Compo', 'Demo', 'A', 1));
assert_same('third video entry', '!beam/Compo/Demo by A (3).mp4', works_media_archive_video_entry('Compo', 'Demo', 'A', 2));
assert_same('video entry with slash in compo and name', '!beam/ZX-ABC/De^mo by A^B (2).mp4', works_media_archive_video_entry('ZX/ABC', 'De/mo', 'A/B', 1));
assert_same('negative index treated as first', '!beam/Compo/Demo by A.mp4', works_media_archive_video_entry('Compo', 'Demo', 'A', -1));

echo "1..$checks\n";
exit($failures ? 1 : 0);
