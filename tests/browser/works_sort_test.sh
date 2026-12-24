#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
if ! command -v chromium >/dev/null; then echo 'skip - Chromium not installed'; exit 77; fi
profile=$(mktemp -d)
trap 'rm -rf "$profile"' EXIT
{
cat <<HTML
<!doctype html><meta charset="utf-8">
<script src="file://$PWD/vendor/akanyuk/nfw/resources/jquery/jquery-1.12.4.js"></script>
<script src="file://$PWD/vendor/akanyuk/nfw/resources/jquery.ui.interactions/jquery-ui.min.js"></script>
<script src="file://$PWD/src/resources/works-admin/sort.js"></script>
<link rel="stylesheet" href="file://$PWD/src/resources/works-admin/sort.css">
HTML
cat <<'HTML'
<div id="event-works">
  <div class="wa-toolbar"></div>
  <section class="wa-group" data-id="7">
    <div class="wa-compo"><h2>Music</h2><button class="wa-sort">Sort</button></div>
    <div class="wa-row" data-id="11" data-voting="1"><span class="wa-num">1</span></div>
    <div class="wa-row" data-id="12" data-voting="0"><span class="wa-num">–</span></div>
    <div class="wa-row" data-id="13" data-voting="1" hidden><span class="wa-num">2</span></div>
  </section>
  <section class="wa-group" data-id="8"><div class="wa-row" data-id="14" data-voting="1"></div></section>
</div>
<script>
window.onerror = (message, source, line, column) => { document.body.dataset.error = message + ' @ ' + line + ':' + column; };
const root = document.querySelector('#event-works'), group = root.querySelector('.wa-group');
const ids = selector => $(group).children(selector).map(function () { return this.dataset.id; }).get().join(',');
function check(ok, message) { if (!ok) throw Error(message); }
let request, refreshed = false;
const pending = $.Deferred();
$.ajax = options => { request = options; return pending; };
initWorksSort(root, {sortUrl:'/order', lang:{up:'Up', down:'Down', saveOrder:'Save', cancel:'Cancel', failed:'Failed'}}, () => {
    refreshed = true;
    group.querySelector('[data-id="13"]').hidden = true;
});
group.querySelector('.wa-sort').click();
check(ids('.wa-row:visible') === '11,13', 'include hidden voter, exclude non-voter');
check(root.querySelector('.wa-toolbar').inert && root.querySelector('[data-id="8"]').inert, 'lock other actions');
group.querySelector('[aria-label="Down"]').click();
check(ids('.wa-row:visible') === '13,11', 'move across non-voter');
group.querySelector('.wa-save-order').click();
check(request.url === '/order' && request.type === 'POST', 'endpoint');
const fields = new URLSearchParams($.param(request.data));
check(fields.get('competition_id') === '7' && fields.getAll('work[]').join(',') === '13,11', 'full voting order');
pending.reject({responseJSON:{errors:{general:'Order changed'}}});
check(group.innerText.includes('Order changed'), 'server error');
group.querySelector('.wa-cancel-order').click();
check(refreshed && ids('.wa-row') === '11,12,13' && ids('.wa-row:visible') === '11,12', 'restore order and filter: ' + refreshed + ' ' + ids('.wa-row') + ' / ' + ids('.wa-row:visible'));
document.body.dataset.result = 'passed';
</script>
HTML
} > "$profile/test.html"
chromium --headless --disable-gpu --user-data-dir="$profile" --dump-dom "file://$profile/test.html" > "$profile/result"
grep -q '<body data-result="passed"' "$profile/result" || { echo "sort test failed: $(tr '\n' ' ' < "$profile/result" | grep -o 'data-error="[^"]*"' || true)"; exit 1; }
echo 'ok - sort all voting works despite filter'
