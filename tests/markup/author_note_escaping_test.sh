#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
DISPLAY="$ROOT/src/functions/display_work_media.php"
CABINET="$ROOT/src/templates/works/cabinet/add.tpl"
RU="$ROOT/src/lang/Russian/main.php"
EN="$ROOT/src/lang/English/main.php"

grep -Fq "nl2br(htmlspecialchars(\$work['author_note']))" "$DISPLAY" || {
    echo 'not ok - author note is not escaped in display_work_media.php'
    exit 1
}
grep -Fq 'works author note html hint' "$CABINET" || {
    echo 'not ok - cabinet form has no HTML hint'
    exit 1
}
grep -Fq "works author note html hint' => 'HTML-теги не поддерживаются'" "$RU" || {
    echo 'not ok - Russian hint is missing'
    exit 1
}
grep -Fq "works author note html hint' => 'HTML tags are not supported'" "$EN" || {
    echo 'not ok - English hint is missing'
    exit 1
}

php -l "$DISPLAY" >/dev/null
php -l "$CABINET" >/dev/null
php -l "$RU" >/dev/null
php -l "$EN" >/dev/null
echo 'ok - author note is escaped and the HTML hint is present'
