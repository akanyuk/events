#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TPL="$ROOT/src/templates/vote/admin/results.tpl"
MOD="$ROOT/src/modules/vote.php"

grep -q 'unfinishedCompetitions' "$MOD" || { echo 'not ok - unfinished competitions not loaded in module'; exit 1; }
grep -q "voting_to >= ' . intval(NFWX::i()->actual_date)" "$MOD" || { echo 'not ok - voting deadline condition missing'; exit 1; }
grep -q 'unfinishedCompetitions' "$TPL" || { echo 'not ok - unfinished competitions not used in template'; exit 1; }
grep -q 'alert-warning' "$TPL" || { echo 'not ok - warning alert missing'; exit 1; }
grep -q 'Voting is not finished' "$TPL" || { echo 'not ok - warning text missing'; exit 1; }
grep -q "date('d.m.Y H:i', \$competition\['voting_to'\])" "$TPL" || { echo 'not ok - voting deadline not rendered'; exit 1; }
grep -q 'btn btn-success' "$TPL" || { echo 'not ok - Save results button is not success'; exit 1; }
if grep -q 'btn btn-warning' "$TPL"; then
    echo 'not ok - Save results button must not be warning'
    exit 1
fi
grep -q 'Voting is not finished for' "$TPL" || { echo 'not ok - save confirm warning missing'; exit 1; }

php -l "$TPL" >/dev/null
php -l "$MOD" >/dev/null
echo 'ok - vote results vote-in-progress warning present'
