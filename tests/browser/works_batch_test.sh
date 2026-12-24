#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
if ! command -v chromium >/dev/null; then echo 'skip - Chromium not installed'; exit 77; fi
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
{
cat <<'HTML'
<meta charset="utf-8">
<div id="event-works">
    <button class="wa-batch"><span class="wa-batch-count">5</span></button>
    <div class="wa-report" hidden></div>
    <div class="wa-group"></div><div class="wa-group" hidden></div>
</div>
<script>
HTML
cat src/resources/works-admin/releases.js
cat <<'HTML'
const root = document.querySelector('#event-works');
const batch = root.querySelector('.wa-batch'), report = root.querySelector('.wa-report');
const groups = root.querySelectorAll('.wa-group');
function row(id, missing = 1, files = 1, group = groups[0]) {
    const el = document.createElement('div');
    el.className = 'wa-row';
    Object.assign(el.dataset, {id, missing, files, eligible:missing, issue:1, emptyOther:1});
    el.innerHTML = `<span class="wa-name">Work ${id}</span><span class="wa-gap"></span>` +
        (files ? '<a href="#" class="wa-release" aria-label="Create"><span>Create</span></a>' : '<span class="wa-release"></span>');
    group.append(el);
    return el;
}
const first = row(1), other = row(2);
other.dataset.emptyOther = '0';
row(3, 1, 0);
row(4);
row(5);
row(6).hidden = true;
row(7, 1, 1, groups[1]);
const single = row(8, 0).querySelector('a');
const requests = [];
let unblock, refreshed;
const waitFirst = new Promise(resolve => unblock = resolve);
window.fetch = async (url, opts) => {
    requests.push(`${opts.method} ${url} ${opts.body}`);
    switch (url) {
        case '/release/1':
            await waitFirst;
            return Response.json({result:'success', url:'https%3A%2F%2Fexample.org%2Fa.zip', warnings:['<b>warning</b>']});
        case '/release/2': return Response.json({result:'skipped', reason:'exists', url:'%2Fb.zip'});
        case '/release/4': return Response.json({errors:{general:'<b>disk full</b>'}}, {status:400});
        case '/release/5': throw new Error('offline');
        case '/release/8': return Response.json({result:'success', url:'%2Fc.zip'});
    }
};
function check(ok, message) { if (!ok) throw new Error(message); }
async function test() {
    const confirms = [];
    let confirmResult = false;
    window.confirm = message => { confirms.push(message); return confirmResult; };
    initWorksReleases(root, {releaseUrl:'/release/'}, () => refreshed());
    root.classList.add('wa-sorting');
    batch.click(); single.click();
    check(!requests.length && report.hidden && confirms.length === 0, 'started while sorting');
    root.classList.remove('wa-sorting');
    batch.click();
    check(!requests.length && report.hidden && confirms.length === 1 &&
        confirms[0] === 'Create releases for 4 works?', 'bulk release confirmation');
    confirmResult = true;
    const done = new Promise(resolve => refreshed = resolve);
    batch.querySelector('span').click();
    single.click();
    batch.click();
    check(root.classList.contains('wa-busy') && requests.length === 1 && confirms.length === 2, 'overlapping requests');
    check(!report.hidden && report.textContent.includes('Creating archive 1/5'), 'missing progress');
    unblock();
    await done;
    check(!root.classList.contains('wa-busy') && !batch.disabled, 'still busy');
    check(requests.join(',') === [1,2,4,5].map(id => `POST /release/${id} missing_only=1`).join(','), requests.join(','));
    const download = first.querySelector('a');
    check(download.href === 'https://example.org/a.zip' && download.title === 'Download' &&
        download.getAttribute('aria-label') === 'Download' && download.querySelector('span').textContent === 'Download', 'download label');
    check(first.dataset.missing === '0' && first.dataset.issue === '0' && !first.querySelector('.wa-gap'), 'gap not cleared');
    check(other.querySelector('a').getAttribute('href') === '/b.zip' && other.dataset.missing === '0' &&
        other.dataset.issue === '1' && other.querySelector('.wa-gap'), 'existing release or unrelated gap');
    for (const text of ['Created: 1','Skipped: 2','Failed: 2','Work 1','Work 2','Work 3','Work 4','Work 5',
        '<b>warning</b>','No files','<b>disk full</b>','Archive status unknown. Refresh to check.']) check(report.textContent.includes(text), text);
    check(!report.querySelector('b'), 'unsafe report HTML');
    confirmResult = false;
    const confirmed = confirms.length;
    const next = new Promise(resolve => refreshed = resolve);
    single.querySelector('span').click();
    await next;
    check(requests.length === 5 && requests[4] === 'POST /release/8 missing_only=single' &&
        single.getAttribute('href') === '/c.zip' && confirms.length === confirmed, 'individual archive without confirmation');
    document.body.dataset.result = 'passed';
}
test().catch(error => document.body.dataset.result = error.message);
</script>
HTML
} > "$tmp/page.html"
chromium --headless --disable-gpu --user-data-dir="$tmp/profile" --virtual-time-budget=3000 --dump-dom "file://$tmp/page.html" > "$tmp/result"
grep -q '<body data-result="passed"' "$tmp/result" || { grep '<body' "$tmp/result"; exit 1; }
echo 'ok - works release queue in Chromium'
