#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
CTRL="$ROOT/src/controlers/sso.php"
TPL="$ROOT/src/templates/sso_page.tpl"

grep -qF "lang['Authorization']" "$CTRL" || { echo 'not ok - controller title is not language-aware'; exit 1; }
grep -qF "lang['Authorization']" "$TPL" || { echo 'not ok - heading is not language-aware'; exit 1; }
grep -qF 'users/restore_password' "$TPL" || { echo 'not ok - restore password link missing'; exit 1; }
grep -qF "\$langUsers['Restore password']" "$TPL" || { echo 'not ok - restore password label missing'; exit 1; }
grep -qF 'users/register' "$TPL" || { echo 'not ok - registration link missing'; exit 1; }
grep -qF "\$langUsers['Registration']" "$TPL" || { echo 'not ok - registration label missing'; exit 1; }
grep -qF 'sso?action=sceneid' "$TPL" || { echo 'not ok - SceneID link lost return_to handoff'; exit 1; }
grep -qF 'main/SceneID_Icon_200x32.png' "$TPL" || { echo 'not ok - SceneID image missing'; exit 1; }
grep -qF 'id="sso-sceneid"' "$TPL" || { echo 'not ok - SceneID anchor id missing'; exit 1; }
if grep -qF 'Log in to join the stream chat' "$TPL"; then
    echo 'not ok - old heading still present'
    exit 1
fi
if grep -qF 'Log in to chat' "$CTRL"; then
    echo 'not ok - old page title still present'
    exit 1
fi

php -l "$CTRL" >/dev/null
php -l "$TPL" >/dev/null
echo 'ok - sso page markup present'
