async function testVideoEditor() {
    function check(condition, message) {
        if (!condition) throw new Error(message);
    }
    const find = selector => document.querySelector(selector);
    async function until(condition, message) {
        for (let i = 0; i < 500 && !condition(); i++) await new Promise(resolve => setTimeout(resolve, 20));
        check(condition(), message);
    }
    const unlocked = () => !find('#video-list').disabled;
    const requests = [];
    let activityLoads = 0;
    window.loadActivity = () => { activityLoads++; };
    const initial = [{id: 5, filename: '5.mp4', title: 'old', filesize: 265289728},
        {id: 6, filename: '6.mp4', title: '', filesize: 1048576}];
    const added = {id: 7, filename: 'clip.mp4', title: 'clip', filesize: 1048581};
    const linkAdded = {id: 8, filename: 'from-url.mp4', title: '', filesize: 1024};
    const token = 'ab1234';
    let offline = true;
    let finishCalls = 0;
    let cancelTest = false;
    let holdStart = false;
    let linkPending = false;
    let pendingStart;
    let pendingLink;
    window.fetch = async (url, options) => {
        const body = Object.fromEntries(options.body);
        requests.push({url, options, body});
        if (body.op === 'link') {
            if (linkPending) {
                return new Promise(resolve => {
                    pendingLink = () => resolve(Response.json({videos: [...initial, linkAdded]}));
                });
            }
            if (body.url.includes('bad')) {
                return Response.json({errors: {general: 'Unable to download the video from this link.'}}, {status: 400});
            }
            return Response.json({videos: [...initial, linkAdded]});
        }
        if (body.op === 'start' && holdStart) {
            return new Promise(resolve => { pendingStart = () => resolve(Response.json({token: 'def456'})); });
        }
        if (body.op === 'start' && body.filename === 'conflict.mp4' && !body.replace) {
            return Response.json({errors: {general: 'Replace unfinished upload?'}}, {status: 409});
        }
        if (body.op === 'start' && body.filename === 'reject.mp4') {
            return Response.json({errors: {general: 'bad filename'}}, {status: 400});
        }
        if (body.op === 'chunk' && cancelTest) {
            return new Promise((resolve, reject) => options.signal.addEventListener('abort', () => reject(new Error('abort'))));
        }
        if (body.op === 'chunk' && offline && body.offset !== '0') throw new TypeError('offline');
        if (body.op === 'finish' && ++finishCalls === 1) return Response.json({errors: {general: 'busy'}}, {status: 503});
        if (body.op === 'title' && body.title === 'bad') return Response.json({errors: {general: '<b>invalid</b>'}}, {status: 400});
        const replies = {
            start: {token}, chunk: {offset: Number(body.offset) + (body.chunk || {}).size},
            finish: {videos: [...initial, added]}, cancel: {ok: true},
            title: {videos: [{...initial[0], title: body.title}, initial[1], added]}, delete: {videos: initial}
        };
        return Response.json(replies[body.op]);
    };
    const file = find('#video-file');
    function select(name, bytes) {
        const data = new DataTransfer();
        data.items.add(new File([new Uint8Array(bytes)], name, {type: 'video/mp4'}));
        file.files = data.files;
        file.dispatchEvent(new Event('change', {bubbles: true}));
    }
    check(file && file.multiple && file.accept.includes('.mp4') && file.accept.includes('.webm'), 'multiple MP4/WebM picker');
    check(find('#video-list a').getAttribute('href') === '/work_video?id=5' && find('#video-list a').target === '_blank', 'ID-only link in a new tab');
    check(!find('img') && find('#video-list input').value === 'A "<title>"', 'escaped video metadata');
    check(!find('#video-title') && find('#video-list input').maxLength === 100, 'caption only after upload');
    check(find('#video-url') && find('#video-url-upload').textContent === 'Upload by URL', 'URL upload controls');
    check(find('#video-space').textContent.includes('2 '), '2 MiB remaining');
    file.dispatchEvent(new Event('change', {bubbles: true}));
    check(!requests.length && !find('#video-status').textContent, 'empty selection does nothing');
    for (const [name, bytes] of [['bad.mov', 10], ['empty.mp4', 0], ['big.mp4', 2097153]]) {
        select(name, bytes);
        check(!requests.length && !file.files.length && find('#video-status').textContent, 'reject and clear ' + name);
    }
    select('clip.mp4', 1048581);
    check(requests.length === 1 && requests[0].body.op === 'start', 'selection starts the upload immediately');
    file.dispatchEvent(new Event('change', {bubbles: true}));
    check(!find('#video-resume').getClientRects().length, 'resume must be hidden while sending');
    await until(() => !!find('#video-resume').getClientRects().length, 'resume after retry limit');
    const sent = op => requests.filter(r => r.body.op === op).map(r => r.body);
    const starts = sent('start');
    check(starts.length === 1 && starts[0].filename === 'clip.mp4' && starts[0].filesize === '1048581' && !('title' in starts[0]), 'one upload session without pre-upload caption');
    const chunks = sent('chunk');
    check(chunks.length > 2 && chunks[0].offset === '0' && chunks[0].chunk.size === 1048576, 'first chunk and automatic retries');
    check(chunks.slice(1).every(c => c.offset === '1048576' && c.chunk.size === 5 && c.chunk instanceof File && c.token === token), 'replay the exact unacknowledged tail');
    check(find('#video-progress').value > 0 && find('#video-resume').getClientRects().length, 'progress and manual resume after retries');
    check(activityLoads === 0, 'unfinished upload does not refresh Activity');
    offline = false;
    find('#video-resume').click();
    await until(unlocked, 'finish upload');
    check(activityLoads === 1, 'successful finish refreshes Activity once despite retries');
    check(sent('start').length === 1 && sent('chunk').length === chunks.length + 1 && sent('finish').length === 2 && sent('finish').every(r => r.token === token), 'resume and idempotent finalization');
    check(find('#video-list a[href="/work_video?id=7"]') && file.matches(':disabled'), 'three-video limit');
    const title = find('#video-list input');
    title.value = 'bad';
    find('[data-op="title"]').click();
    await until(unlocked, 'bad caption');
    check(find('#video-status').textContent.includes('<b>invalid</b>') && !find('#video-status b') && title.value === 'bad', 'server error is text, input preserved');
    title.value = 'new';
    find('[data-op="title"]').click();
    await until(unlocked, 'good caption');
    check(sent('title').length === 2 && sent('title')[1].id === '5' && sent('title')[1].title === 'new', 'save caption by ID');
    window.confirm = () => false;
    find('[data-op="delete"]').click();
    check(!sent('delete').length, 'reject deletion');
    check(activityLoads === 1, 'caption changes and cancelled deletion do not refresh Activity');
    window.confirm = () => true;
    find('#video-list [data-id="7"] [data-op="delete"]').click();
    await until(unlocked, 'delete a video');
    check(activityLoads === 2, 'successful deletion refreshes Activity once');
    check(sent('delete')[0].id === '7' && !file.matches(':disabled'), 'deletion frees a slot');
    cancelTest = true;
    select('clip.mp4', 2097152);
    await until(() => requests.at(-1).body.op === 'chunk', 'new upload started');
    find('#video-cancel').click();
    await until(unlocked, 'cancel completes');
    check(sent('cancel').length === 1 && sent('cancel')[0].token === token && requests.at(-1).body.op === 'cancel' && !file.matches(':disabled'), 'cancel at exact quota, no stale retry');
    select('reject.mp4', 42);
    await until(unlocked, 'rejected upload');
    check(sent('start').length === 3 && !file.files.length && find('#video-status').textContent === 'bad filename',
        'clear the selected file and show the server error');
    holdStart = true;
    select('pending.mp4', 42);
    await until(() => !!pendingStart, 'start request is pending');
    find('#video-cancel').click();
    holdStart = false;
    pendingStart();
    await until(() => sent('cancel').length === 2, 'cancel while start request is pending');
    check(sent('cancel')[1].token === 'def456' && !sent('chunk').some(c => c.token === 'def456'), 'release the delayed token without sending a chunk');

    const conflicts = () => sent('start').filter(body => body.filename === 'conflict.mp4');
    window.confirm = () => false;
    select('conflict.mp4', 42);
    await until(unlocked, 'decline replacement');
    check(conflicts().length === 1 && !conflicts()[0].replace && !file.files.length, 'declining clears the picker without replacing');
    window.confirm = () => true;
    select('conflict.mp4', 42);
    await until(() => requests.at(-1).body.op === 'chunk', 'reselect same file and confirm replacement');
    check(conflicts().length === 3 && !conflicts()[1].replace && conflicts()[2].replace === '1', 'replace only after confirmation');
    find('#video-cancel').click();
    await until(unlocked, 'cancel replacement');

    const url = find('#video-url');
    const urlUpload = find('#video-url-upload');
    url.value = 'http://127.0.0.1/bad.mp4';
    urlUpload.click();
    await until(unlocked, 'url error');
    check(find('#video-status').textContent.includes('Unable to download the video from this link.') && !find('#video-status b'), 'URL error is text');
    check(url.value === 'http://127.0.0.1/bad.mp4' && !file.matches(':disabled'), 'URL preserved after error');
    linkPending = true;
    url.value = 'https://example.com/from-url.mp4';
    urlUpload.click();
    await until(() => requests.at(-1).body.op === 'link' && requests.at(-1).body.url === 'https://example.com/from-url.mp4', 'URL request started');
    check(find('#video-new').disabled && find('#video-list').disabled, 'both upload methods locked during URL import');
    check(!find('#video-resume').getClientRects().length && !find('#video-cancel').getClientRects().length, 'no resume/cancel for URL import');
    check(!find('#video-progress').hasAttribute('value'), 'URL progress is indeterminate');
    check(find('#video-status').textContent.includes('Downloading video'), 'downloading status');
    check(activityLoads === 2, 'cancellation, errors and pending URL do not refresh Activity');
    linkPending = false;
    pendingLink();
    await until(unlocked, 'url success');
    check(activityLoads === 3, 'successful URL import refreshes Activity');
    check(find('#video-list a[href="/work_video?id=8"]'), 'URL video added to the list');
    check(url.value === '' && find('#video-status').textContent === 'Video uploaded.', 'URL cleared after success');
    initial.length = 1;
    find('[data-op="delete"]').click();
    await until(unlocked, 'two slots');
    const oversized = new DataTransfer();
    for (const name of ['a.mp4', 'b.mp4']) oversized.items.add(new File([new Uint8Array(2 * 1048576)], name));
    const prior = requests.length;
    file.files = oversized.files;
    file.dispatchEvent(new Event('change'));
    check(prior === requests.length && !file.files.length, 'combined size exceeds remaining 3 MiB');
    initial.length = 0;
    find('[data-op="delete"]').click();
    await until(unlocked, 'empty list');
    const zone = find('#video-drop');
    function batch(names, picker = false) {
        const data = new DataTransfer();
        names.forEach(name => data.items.add(new File(['x'], name)));
        if (picker) {
            file.files = data.files;
            file.dispatchEvent(new Event('change'));
        } else {
            check(!zone.dispatchEvent(new DragEvent('drop', {dataTransfer: data, cancelable: true})), 'prevent navigation');
        }
    }
    const before = requests.length;
    batch(['a.mp4', 'bad.avi']);
    check(find('#video-status').textContent.includes('bad.avi'), 'invalid name');
    batch(Array(4).fill('a.mp4'));
    check(requests.length === before, 'atomic validation');
    batch(['a.mp4', 'skip.mp4', 'last.MP4']);
    await until(() => requests.at(-1).body.op === 'chunk', 'active first');
    batch(['blocked.mp4']);
    check(urlUpload.matches(':disabled'), 'URL locked');
    find('#video-queue .waiting button').click();
    cancelTest = false;
    find('#video-cancel').click();
    await until(unlocked, 'advance after cancel');
    check(requests.slice(before).map(r => r.body.op).join() === 'start,chunk,cancel,start,chunk,finish' && sent('start').at(-1).filename === 'last.MP4', 'sequential cancellation');
    batch(['reject.mp4', 'ok.mp4'], true);
    await until(unlocked, 'advance on error');
    const results = find('#video-queue').textContent;
    check(results.includes('bad filename') && results.includes('Uploaded') && sent('start').at(-1).filename === 'ok.mp4', 'per-file results');
    offline = true;
    const paused = new DataTransfer();
    paused.items.add(new File([new Uint8Array(1048577)], 'paused.mp4'));
    paused.items.add(new File(['x'], 'next.mp4'));
    file.files = paused.files;
    file.dispatchEvent(new Event('change'));
    await until(() => find('#video-resume').getClientRects().length, 'pause queue');
    check(sent('start').at(-1).filename === 'paused.mp4', 'no next start during pause');
    offline = false;
    find('#video-resume').click();
    await until(unlocked, 'resume queue');
    check(sent('start').at(-1).filename === 'next.mp4', 'advance after resume');
    check(requests.every(r => r.url === '/admin/works?action=video&record_id=42' && r.options.method === 'POST' && r.options.body instanceof FormData && new Headers(r.options.headers).get('X-Requested-With') === 'XMLHttpRequest'), 'XHR contract');
    check(find('#work').value === 'draft', 'work form intact');
}

testVideoEditor().then(() => document.body.textContent = 'PASS', e => document.body.textContent = e.message);
