<?php
/**
 * Helpers for the results.txt file name saved from the event admin page.
 *
 * The name is used as a path component under `public_html/files/<event alias>/`,
 * so it must never contain a directory separator or a `..` sequence.
 */

/**
 * Returns a safe results file name or null when the value is not acceptable.
 *
 * @param mixed $input raw value from the request
 * @return string|null
 */
function event_results_filename($input): ?string {
    if (!is_string($input)) {
        return null;
    }

    $name = trim($input);
    if ($name === '' || strlen($name) > 64) {
        return null;
    }

    if (strpos($name, '..') !== false) {
        return null;
    }

    if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/', $name) !== 1) {
        return null;
    }

    return $name;
}
