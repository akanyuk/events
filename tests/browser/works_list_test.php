<?php
// Exercise the real PHP partial and JS without reading or changing any festival data.
define('SRC_ROOT', dirname(__DIR__, 2) . '/src');
if (!trim((string)shell_exec('command -v chromium'))) {
    echo "skip - Chromium not installed\n";
    exit(77);
}
require_once SRC_ROOT . '/helpers/admin_works_list.inc.php';
class WorksListTestNFW { public $base_path = '/'; public $actual_date = 100; public static function i() { return new self(); } }
class_alias('WorksListTestNFW', 'NFW');
class_alias('WorksListTestNFW', 'NFWX');
$Module = new class { public function formatURL($action) { return '/admin/works?action=' . $action; } };
if (!is_file(SRC_ROOT . '/templates/works/admin/_list.tpl')) {
    echo "not ok - no interactive list of works\n";
    exit(1);
}
$canRelease = true;
$updateUrl = '/admin/works?action=update&record_id=';
$event = ['id' => 73, 'title' => 'Festival', 'is_release_disabled' => 0];
$records = [];
$_GET = [];
$groups = [];
foreach ([1 => 1, 2 => 3, 3 => 2, 4 => 1, 5 => 6, 6 => 1] as $id => $status) {
    $group = ($id === 4 || $id === 6) ? 12 : ($id === 5 ? 13 : 11);
    $isOther = $id === 6;
    $work = [
        'id' => $id, 'competition_id' => $group, 'competition_title' => 'Compo ' . $group,
        'title' => 'A <record> ' . str_repeat('long', 25), 'author' => 'B & C',
        'platform' => 'ZX Spectrum', 'format' => str_repeat('fmt', 30), 'works_type' => $isOther ? 'other' : 'music',
        'status' => $status, 'status_info' => ['release' => $status === 1, 'voting' => $status === 1,
            'desc' => $status === 1 ? 'Verified' : ($status === 6 ? 'Canceled' : 'Other'), 'css-class' => $status === 1 ? 'success' : 'warning'],
        'reception_from' => 0, 'reception_to' => 200, 'voting_from' => 300, 'voting_to' => 400,
        'links' => $isOther ? [['url' => 'https://example.org']] : [], 'audio_files' => $id === 1 ? [['id' => 7]] : [], 'screenshot' => false,
        'release_files' => [['id' => 7]], 'release_link' => $isOther ? ['url' => '/files/test.zip', 'filesize_str' => '1 MB'] : false, 'video_count' => 0,
        'unread' => $id === 2 ? 3 : 0, 'managers_notes_comment' => $id === 1 ? 'x"><script>bad()</script>' : '',
    ];
    $work['review'] = admin_work_review($work, 100);
    $groups[$group]['title'] = 'Compo ' . $group;
    $groups[$group]['records'][] = $work;
    $records[] = $work;
}
$vendor = dirname(SRC_ROOT) . '/vendor/akanyuk/nfw/resources';
$assets = SRC_ROOT . '/resources/works-admin';
$previewAssets = SRC_ROOT . '/resources/works-preview';
ob_start(); ?>
<!doctype html><meta charset="utf-8">
<link rel="stylesheet" href="file://<?= $vendor ?>/bootstrap/bootstrap.css">
<link rel="stylesheet" href="file://<?= $assets ?>/list.css">
<link rel="stylesheet" href="file://<?= $previewAssets ?>/preview.css">
<script src="file://<?= $vendor ?>/jquery/jquery-1.12.4.js"></script>
<script src="file://<?= $vendor ?>/bootstrap/bootstrap.js"></script>
<?php require SRC_ROOT . '/templates/works/admin/_list.tpl'; ?>
<?php foreach (glob($previewAssets . '/*.js') as $js): ?><script src="file://<?= $js ?>"></script><?php endforeach; ?>
<?php foreach (glob($assets . '/*.js') as $js): ?><script src="file://<?= $js ?>"></script><?php endforeach; ?>
<script>
const root = document.querySelector('#event-works');
const check = (v, msg) => {if (!v) throw Error(msg)};
const pick = key => root.querySelector('[data-filter="'+key+'"]').click();
const ids = () => [...root.querySelectorAll('.wa-row')].filter(e => !e.hidden && e.closest('.wa-group').hidden === false).map(e => e.dataset.id).join(',');
const until = async (test, message) => { const end = Date.now() + 2500; while (Date.now() < end) { if (test()) return; await new Promise(r => setTimeout(r, 20)); } check(false, message); };
let calls=[];
let previewAttempts = {};
let pendingPreview = null;
window.fetch = (url, opts) => {
    calls.push([url, opts]);
    if (String(url).startsWith('competition_preview?competition_id=')) {
        const id = decodeURIComponent(String(url).split('competition_id=')[1]);
        return Promise.resolve({ok: true, json: () => Promise.resolve({content: '<p>competition preview ' + id + '</p>'})});
    }
    if (String(url).startsWith('preview?id=')) {
        const id = decodeURIComponent(String(url).split('id=')[1]);
        previewAttempts[id] = (previewAttempts[id] || 0) + 1;
        if (id === '3' && previewAttempts[id] === 1) {
            return Promise.resolve({ok: false, status: 400, json: () => Promise.resolve({errors: {general: 'Access denied'}})});
        }
        if (id === '4' && previewAttempts[id] === 1) {
            return Promise.reject(new TypeError('network down'));
        }
        if (id === '2' && pendingPreview) {
            return new Promise((resolve, reject) => {
                pendingPreview.signal = opts.signal;
                pendingPreview.resolve = resolve;
                if (opts.signal) opts.signal.addEventListener('abort', () => { pendingPreview.aborted = true; });
            });
        }
        return Promise.resolve({ok: true, json: () => Promise.resolve({content: '<p>preview ' + id + '</p>'})});
    }
    return Promise.resolve({ok: true, json: () => Promise.resolve({unread: 0})});
};
window.UpdateHeaderUnread = function () {};
(async()=>{
    initWorksList(root, {noteUrl:'note?id=', readUrl:'read', previewUrl:'preview?id=', competitionPreviewUrl:'competition_preview?competition_id='});
    check(ids()==='1,2,3,4,6,5','initial list: '+ids());
    const bottom=root.querySelector('.wa-bottom');
    const batchButton=bottom && bottom.querySelector('.wa-batch');
    const report=bottom && bottom.querySelector('.wa-report');
    check(root.querySelector('.wa-content').nextElementSibling===bottom && batchButton && report, 'bottom actions after list');
    const batchLabel=batchButton && [...batchButton.querySelectorAll('span')].find(s=>s.textContent.trim()==='Create releases');
    check(batchLabel && getComputedStyle(batchLabel).display!=='none' && !batchButton.textContent.includes('Create ZIP'), 'single batch label');
    const insert=root.querySelector('#works-insert');
    const insertLabel=[...insert.querySelectorAll('span')].find(s=>s.textContent.trim()==='Insert work');
    check(insertLabel && getComputedStyle(insertLabel).display!=='none' && !insert.querySelector('.sr-only'), 'insert work label visible');
    check(!root.querySelector('.wa-total'), 'bottom total removed');
    const eventLink=root.querySelector('.wa-heading h1 small a');
    check(eventLink && eventLink.textContent==='Festival' && eventLink.getAttribute('href')==='/admin/events?action=update&record_id=73','event title is a link');
    check(!root.querySelector('record') && root.querySelector('.wa-name').textContent.includes('<record>'),'escaped title');
    const compoPreview = root.querySelector('.wa-group[data-id="11"] [data-competition-preview]');
    check(compoPreview && compoPreview.tagName === 'BUTTON' && compoPreview.getAttribute('data-competition-preview') === '11' &&
        compoPreview.querySelector('.fa-eye') && compoPreview.textContent.includes('Preview'), 'competition preview button');
    const compoPreview2 = root.querySelector('.wa-group[data-id="12"] [data-competition-preview]');
    const compoSort2 = root.querySelector('.wa-group[data-id="12"] .wa-sort');
    check(compoPreview2 && compoSort2 && compoPreview2.nextElementSibling === compoSort2, 'preview button before sort');
    check(getComputedStyle(compoPreview.querySelector('.wa-btn-label')).display === (innerWidth < 768 ? 'none' : 'inline'),
        'preview label visibility at viewport');
    check(!root.querySelector('.wa-group[data-id="13"] [data-competition-preview]'), 'preview button hidden without eligible works');
    const compoType = root.querySelector('.wa-compo h2 .wa-type');
    const transition = root.querySelector('.wa-compo .wa-transition');
    check(compoType && compoType.textContent === '· Music', 'work type in compo row');
    check(transition && transition.textContent === 'Reception ends in 1m' && transition.classList.contains('wa-transition-urgent'), 'nearest status change timer');
    check(!root.querySelector('.wa-ratio') && !root.querySelector('.wa-ratio-word'), 'verified/shown ratio removed');
    check(document.documentElement.scrollWidth <= innerWidth, 'horizontal overflow');
    pick('issues'); check(ids()==='2,4','moderation or missing content');
    pick('missing'); check(ids()==='1,4','one filter, only eligible works');
    const select=root.querySelector('#filter-compo');
    const clear=select.parentElement.querySelector('.wa-compo-clear');
    check(clear && clear.hidden && select.value==='0' && !select.classList.contains('wa-has-clear'), 'competition clear hidden for all competitions');
    check(clear.getAttribute('title')==='All competitions' && clear.getAttribute('aria-label')==='All competitions' &&
        clear.querySelector('.fas.fa-times'), 'competition clear semantics');
    check(getComputedStyle(select).appearance==='none', 'competition select arrow hidden');
    check(getComputedStyle(clear).borderRadius==='50%' && getComputedStyle(clear).width==='22px' &&
        getComputedStyle(clear).height==='22px', 'competition clear in a circle');
    select.value='11'; select.dispatchEvent(new Event('change'));
    check(ids()==='1','competition scope');
    check(!clear.hidden && select.classList.contains('wa-has-clear'), 'competition clear visible for selected competition');
    pick('marks'); check(ids()==='1','marked');
    check(root.querySelector('.wa-row[data-id="1"] .wa-status-cell .wa-note'), 'note shown in status column');
    check(!root.querySelector('.wa-row[data-id="2"] .wa-note'), 'no add note action');
    check(!document.querySelector('#wa-note-dialog, .wa-dialog, textarea'), 'no note editor or page block');
    const confirmations = [];
    window.confirm = message => { confirmations.push(message); return confirmations.length === 2; };
    window.alert = message => { throw Error('unexpected alert: ' + message); };
    root.querySelector('.wa-note').click();
    check(calls.length === 0 && ids() === '1' && confirmations.length === 1 &&
        confirmations[0].includes('Delete personal note?') &&
        confirmations[0].includes('x"><script>bad()<\/script>'), 'confirm required before deletion');
    check(!root.querySelector('.wa-note').disabled, 'cancel does not disable note');
    root.querySelector('.wa-note').click();
    await until(()=>ids()==='' && calls.length===1,'note removed from list after success: '+JSON.stringify({ids:ids(),calls:calls.length,marked:root.querySelector('.wa-row').dataset.marked}));
    check(calls[0][1].body.toString()==='set=0&comment=', 'delete request');
    check(!root.querySelector('.wa-row[data-id="1"] .wa-note'), 'note control removed after delete');
    pick('new'); check(ids()==='2','unread');
    check(root.querySelector('.wa-unread').getAttribute('href').endsWith('#activity'),'open history');
    root.querySelector('.wa-read').click();
    await until(()=>ids()==='' && calls.length===2,'mark read updates filter');
    pick('all'); check(ids()==='1,2,3','keep selected competition');
    pick('issues'); check(ids()==='2','issues inside selected competition');
    clear.click();
    check(select.value==='0' && clear.hidden && !select.classList.contains('wa-has-clear') && ids()==='2,4' &&
        root.querySelector('.wa-tab[data-filter="issues"]').getAttribute('aria-pressed')==='1', 'competition clear keeps active tab');
    pick('all'); check(ids()==='1,2,3,4,6,5','all competitions after clear');
    const previewModal = document.querySelector('#works-preview-dialog');
    const previewDialog = previewModal.querySelector('.modal-dialog');
    const previewIframe = previewModal.querySelector('iframe.preview');
    const previewState = previewModal.querySelector('.wa-preview-state');
    const previewMessage = previewState.querySelector('.wa-preview-message');
    const previewRetry = previewState.querySelector('.wa-preview-retry');
    const thumbs = root.querySelectorAll('.wa-thumb[data-preview]');
    check(thumbs.length === 6 && [...thumbs].every(t => t.tagName === 'BUTTON' &&
        t.querySelector('.wa-thumb-overlay') && t.getAttribute('aria-label').startsWith('Preview: ')), 'preview thumbnails');
    check(!previewModal.querySelector('.modal-header') && previewMessage && previewRetry && previewRetry.hidden, 'shared preview markup');
    let before = calls.length;
    root.querySelector('.wa-row[data-id="2"] .wa-thumb').click();
    check(calls.length === before + 1 && calls[before][0] === 'preview?id=2' &&
        calls[before][1].method === 'POST' && previewMessage.textContent === 'Loading preview…', 'preview request and loading');
    await until(()=>previewIframe.srcdoc === '<p>preview 2</p>' && !previewIframe.hidden && previewState.hidden &&
        getComputedStyle(previewState).display === 'none' && getComputedStyle(previewIframe).display !== 'none',
        'preview content shown: ' + JSON.stringify({srcdoc: previewIframe.srcdoc, hidden: previewIframe.hidden, state: previewMessage.textContent, stateHidden: previewState.hidden}));
    check(previewModal.getAttribute('aria-hidden') !== 'true', 'open preview is not hidden from assistive technology');
    await until(()=>previewModal.classList.contains('in') && getComputedStyle(previewModal).display !== 'none', 'preview modal shown');
    const isMobilePreview = innerWidth < 768;
    const previewBodyStyle = getComputedStyle(previewModal.querySelector('.modal-body'));
    const previewContentStyle = getComputedStyle(previewModal.querySelector('.modal-content'));
    const previewDialogStyle = getComputedStyle(previewDialog);
    const previewDialogRect = previewDialog.getBoundingClientRect();
    if (isMobilePreview) {
        const mobilePadding = 8;
        check(parseFloat(previewBodyStyle.paddingLeft) === mobilePadding && parseFloat(previewBodyStyle.paddingTop) === mobilePadding,
            'preview content has small padding on mobile: ' + previewBodyStyle.padding);
        check(parseFloat(previewDialogStyle.marginLeft) === 0 && parseFloat(previewDialogStyle.marginTop) === 0,
            'preview dialog has no margins on mobile: ' + previewDialogStyle.margin);
        check(Math.abs(previewDialogRect.width - innerWidth) < 1 && Math.abs(previewDialogRect.height - innerHeight) < 1,
            'preview window fills viewport on mobile: ' + JSON.stringify({width: previewDialogRect.width, height: previewDialogRect.height, innerWidth, innerHeight}));
        check(parseFloat(previewContentStyle.borderTopWidth) === 0 && previewContentStyle.boxShadow === 'none',
            'preview window has no border or shadow on mobile: ' + JSON.stringify({border: previewContentStyle.borderTopWidth, shadow: previewContentStyle.boxShadow}));
    } else {
        check(parseFloat(previewBodyStyle.paddingLeft) > 0, 'preview content keeps left padding');
    }
    const previewHeight = previewDialogRect.height;
    const previewWidth = previewDialogRect.width;
    check(previewHeight > innerHeight * 0.75 && previewHeight <= innerHeight && previewWidth <= 900, 'preview fixed viewport size: ' + JSON.stringify({previewHeight, previewWidth, innerHeight, innerWidth}));
    root.querySelector('.wa-row[data-id="1"] .wa-thumb').click();
    await until(()=>previewIframe.srcdoc === '<p>preview 1</p>' && !previewIframe.hidden && previewState.hidden, 'preview without media shows content');
    root.querySelector('.wa-row[data-id="3"] .wa-thumb').click();
    await until(()=>previewMessage.textContent === 'Access denied' && !previewState.hidden && previewIframe.hidden &&
        !previewRetry.hidden && getComputedStyle(previewState).display !== 'none' && getComputedStyle(previewIframe).display === 'none',
        'preview server error message');
    check(Math.abs(previewDialog.getBoundingClientRect().height - previewHeight) < 1, 'preview height stable on error');
    previewRetry.focus();
    previewRetry.click();
    await until(()=>previewIframe.srcdoc === '<p>preview 3</p>' && !previewIframe.hidden && previewState.hidden && previewRetry.hidden,
        'preview retry succeeds: ' + JSON.stringify({srcdoc: previewIframe.srcdoc, state: previewMessage.textContent, retryHidden: previewRetry.hidden}));
    check(document.activeElement === previewModal, 'preview focus returns to modal after retry');
    root.querySelector('.wa-row[data-id="4"] .wa-thumb').click();
    await until(()=>previewMessage.textContent === 'Could not load preview' && !previewState.hidden && !previewRetry.hidden,
        'preview network error message');
    previewRetry.click();
    await until(()=>previewIframe.srcdoc === '<p>preview 4</p>' && !previewIframe.hidden && previewState.hidden, 'preview network retry succeeds');
    pendingPreview = {};
    root.querySelector('.wa-row[data-id="2"] .wa-thumb').click();
    await until(()=>pendingPreview.signal, 'pending preview request');
    check(previewMessage.textContent === 'Loading preview…', 'reopen shows loading state');
    previewModal.querySelector('.close').click();
    await until(()=>previewIframe.hidden && !previewIframe.hasAttribute('srcdoc') && getComputedStyle(previewModal).display === 'none' && !document.querySelector('.modal-backdrop'), 'preview closed and cleaned');
    check(pendingPreview.signal.aborted === true, 'preview request aborted on close');
    pendingPreview.resolve({ok: true, json: () => Promise.resolve({content: '<p>late</p>'})});
    await new Promise(r => setTimeout(r, 50));
    check(previewIframe.hidden && !previewIframe.hasAttribute('srcdoc'), 'late preview response ignored');
    before = calls.length;
    compoPreview.click();
    check(calls.length === before + 1 && calls[before][0] === 'competition_preview?competition_id=11' &&
        calls[before][1].method === 'POST', 'competition preview request');
    await until(()=>previewIframe.srcdoc === '<p>competition preview 11</p>' && !previewIframe.hidden && previewState.hidden,
        'competition preview content shown: ' + JSON.stringify({srcdoc: previewIframe.srcdoc, hidden: previewIframe.hidden}));
    await until(()=>previewModal.classList.contains('in') && getComputedStyle(previewModal).display !== 'none', 'competition preview modal shown');
    const competitionPreviewRect = previewDialog.getBoundingClientRect();
    if (isMobilePreview) {
        check(Math.abs(competitionPreviewRect.width - innerWidth) < 1 && Math.abs(competitionPreviewRect.height - innerHeight) < 1,
            'competition preview fills viewport on mobile: ' + JSON.stringify({width: competitionPreviewRect.width, height: competitionPreviewRect.height, innerWidth, innerHeight}));
    } else {
        check(competitionPreviewRect.width <= 900, 'competition preview keeps desktop width');
    }
    document.body.dataset.result='passed';
})().catch(err=>document.body.dataset.result=err.message);
</script>
<?php
$page = tempnam(sys_get_temp_dir(), 'works-list-') . '.html';
file_put_contents($page, ob_get_clean());
$failed = false;
foreach ([390, 1365] as $width) {
    $dom = shell_exec('chromium --headless --disable-background-networking --disable-gpu --virtual-time-budget=3000 --window-size=' . $width . ',844 --dump-dom ' . escapeshellarg('file://' . $page));
    preg_match('/<body[^>]*data-result="([^"]*)"/', (string)$dom, $match);
    $ok = ($match[1] ?? '') === 'passed';
    echo ($ok ? 'ok' : 'not ok') . ' - works list ' . $width . ': ' . ($match[1] ?? 'script did not finish') . "\n";
    $failed = $failed || !$ok;
}
unlink($page);
unlink(substr($page, 0, -5));
exit($failed ? 1 : 0);
