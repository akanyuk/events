<?php
/**
 * Extract skipped tests and their reasons from a PHPUnit TeamCity log.
 *
 * Usage: php tests/support/teamcity_skips.php <log-file>
 * Output: one line per skipped test, "<Class>::<name>\t<reason>".
 */

function teamcity_unescape(string $value): string
{
    return (string) preg_replace_callback('/\|(.)/', function (array $match) {
        $map = [
            'n' => "\n",
            'r' => "\r",
            "'" => "'",
            '[' => '[',
            ']' => ']',
            '|' => '|',
        ];
        return $map[$match[1]] ?? $match[0];
    }, $value);
}

$path = $argv[1] ?? '';
$lines = is_file($path) ? file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
$locations = [];
foreach ($lines as $line) {
    if (!preg_match('/##teamcity\[(testStarted|testIgnored)\b(.*)\]\s*$/', $line, $match)) {
        continue;
    }
    preg_match_all("/(\w+)='((?:[^'|]|\|.)*)'/", $match[2], $pairs, PREG_SET_ORDER);
    $attributes = [];
    foreach ($pairs as $pair) {
        $attributes[$pair[1]] = teamcity_unescape($pair[2]);
    }
    if ($match[1] === 'testStarted') {
        if (!empty($attributes['name']) && !empty($attributes['locationHint'])) {
            $locations[$attributes['name']] = $attributes['locationHint'];
        }
        continue;
    }

    $name = trim($attributes['name'] ?? '');
    $reason = trim((string) preg_replace('/\s+/u', ' ', $attributes['message'] ?? ''));
    if ($reason === '') {
        $reason = '(no reason)';
    }

    $label = $name;
    $hint = $attributes['locationHint'] ?? ($locations[$name] ?? '');
    $parts = explode('::', $hint);
    if (count($parts) >= 3) {
        $class = ltrim($parts[1], '\\');
        $method = $name !== '' ? $name : $parts[2];
        if ($class !== '') {
            $label = $class . '::' . $method;
        }
    }
    if ($label === '') {
        $label = 'unit';
    }
    echo $label, "\t", $reason, "\n";
}
