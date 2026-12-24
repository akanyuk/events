<?php
/** @var object $Module */
$videoLang = [
    'heading' => 'Videos',
    'hint' => 'Upload starts automatically when you select a file. Select or drop MP4 or WebM files (MP4: H.264 with AAC audio; WebM: VP8/VP9/AV1 with Opus or Vorbis audio; audio may be omitted) or import from a direct URL. Up to 3 videos, 256 MiB in total.',
    'free' => 'Space left:',
    'mib' => 'MiB',
    'bytes' => 'bytes',
    'file' => 'Video file',
    'url' => 'Video URL',
    'caption' => 'Caption (optional, up to 100 characters)',
    'open' => 'Open',
    'save' => 'Save caption',
    'delete' => 'Delete',
    'confirm' => 'Delete this video permanently?',
    'upload' => 'Upload video',
    'url_upload' => 'Upload by URL',
    'cancel' => 'Cancel',
    'resume' => 'Resume',
    'invalid' => 'Invalid or empty MP4/WebM files:',
    'limit' => 'Not enough space or no video slots left. Delete a video to free up space.',
    'retry' => 'Connection interrupted. Retrying…',
    'paused' => 'Upload paused. You can resume in this tab.',
    'finishing' => 'Checking the video…',
    'downloading' => 'Downloading video…',
    'error' => 'The request failed. Please try again.',
    'uploaded' => 'Video uploaded.',
    'saved' => 'Caption saved.',
    'deleted' => 'Video deleted.',
    'cancelled' => 'Upload cancelled.',
];
$videos = [];
foreach (works_video::forWork((int)$Module->record['id']) as $video) {
    $videos[] = array_intersect_key($video, array_flip(['id', 'filename', 'title', 'filesize']));
}
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
?>
<fieldset id="work-videos" class="form-group">
    <legend><?php echo htmlspecialchars($videoLang['heading']); ?></legend>
    <p class="help-block"><?php echo htmlspecialchars($videoLang['hint']); ?></p>
    <p id="video-space"></p>
    <fieldset id="video-list"></fieldset>
    <template id="video-row">
        <div class="well well-sm">
            <p style="overflow-wrap: anywhere;">
                <a target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($videoLang['open']); ?></a>
                <span></span>
            </p>
            <div class="form-group">
                <input type="text" class="form-control" maxlength="100"
                       aria-label="<?php echo htmlspecialchars($videoLang['caption']); ?>"
                       placeholder="<?php echo htmlspecialchars($videoLang['caption']); ?>">
            </div>
            <button type="button" class="btn btn-default btn-sm" data-op="title"><?php echo htmlspecialchars($videoLang['save']); ?></button>
            <button type="button" class="btn btn-danger btn-sm" data-op="delete"><?php echo htmlspecialchars($videoLang['delete']); ?></button>
        </div>
    </template>
    <fieldset id="video-new" class="form-group">
        <div class="form-group">
            <style>
                #video-drop { width:100%; padding:16px; border:2px dashed #aaa; white-space:normal; }
                #video-drop.dragging { border-color:#337ab7; background:#e9f5ff; }
                #video-queue > div { margin-bottom:10px; overflow-wrap:anywhere; }
            </style>
            <button type="button" class="btn btn-default" id="video-drop">
                <i class="fas fa-upload" aria-hidden="true"></i><br>
                Drop MP4 or WebM files here or click to select
            </button>
            <input id="video-file" type="file" accept=".mp4,.webm,video/mp4,video/webm" multiple hidden style="display:none">
        </div>
        <div class="form-group" style="margin-top: 15px;">
            <label for="video-url"><?php echo htmlspecialchars($videoLang['url']); ?></label>
            <input id="video-url" class="form-control" type="url" placeholder="https://…" autocomplete="off">
        </div>
        <button id="video-url-upload" type="button" class="btn btn-primary"><?php echo htmlspecialchars($videoLang['url_upload']); ?></button>
    </fieldset>
    <div id="video-queue" aria-live="polite"></div>
    <div id="video-transfer" hidden>
        <progress id="video-progress" style="width: 100%;" aria-label="<?php echo htmlspecialchars($videoLang['upload']); ?>"></progress>
        <span id="video-percent"></span>
        <button id="video-resume" type="button" class="btn btn-primary btn-sm" style="display: none;"><?php echo htmlspecialchars($videoLang['resume']); ?></button>
        <button id="video-cancel" type="button" class="btn btn-default btn-sm"><?php echo htmlspecialchars($videoLang['cancel']); ?></button>
    </div>
    <p id="video-status" role="status" aria-live="polite"></p>
</fieldset>
<script>
(() => {
    const lang = <?php echo json_encode($videoLang, $jsonFlags); ?>;
    const endpoint = '/admin/works?action=video&record_id=<?php echo (int)$Module->record['id']; ?>';
    const MiB = 1024 * 1024;
    const list = document.getElementById('video-list');
    const picker = document.getElementById('video-file');
    const urlInput = document.getElementById('video-url');
    const urlUpload = document.getElementById('video-url-upload');
    const controls = document.getElementById('video-new');
    const transfer = document.getElementById('video-transfer');
    const progress = document.getElementById('video-progress');
    const cancel = document.getElementById('video-cancel');
    const resume = document.getElementById('video-resume');
    const status = document.getElementById('video-status');
    const zone = document.getElementById('video-drop');
    const queue = document.getElementById('video-queue');
    const waiting = [];
    let free, slots, full, upload;

    function message(text, error = false) {
        status.className = error ? 'text-danger' : 'text-muted';
        status.textContent = text;
    }

    function size(bytes) {
        if (bytes > 0 && bytes < MiB / 100) return bytes + ' ' + lang.bytes;
        return Math.floor(bytes * 100 / MiB) / 100 + ' ' + lang.mib;
    }

    function lock(busy) {
        list.disabled = busy;
        controls.disabled = busy || full;
    }

    function render(videos, savedId) {
        if (!Array.isArray(videos)) throw new Error(lang.error);
        free = Math.max(0, 256 * MiB - videos.reduce((sum, video) => sum + Number(video.filesize), 0));
        slots = 3 - videos.length;
        full = slots <= 0 || free === 0;
        document.getElementById('video-space').textContent = videos.length + ' / 3 · ' + lang.free + ' ' + size(free) + (full ? ' — ' + lang.limit : '');
        const rows = document.createDocumentFragment();
        for (const video of videos) {
            const id = Number(video.id);
            const row = list.querySelector('[data-id="' + id + '"]') || document.getElementById('video-row').content.firstElementChild.cloneNode(true);
            row.dataset.id = id;
            row.querySelector('a').href = '/work_video?id=' + id;
            row.querySelector('span').textContent = video.filename + ' (' + size(Number(video.filesize)) + ')';
            const input = row.querySelector('input');
            // Preserve a draft caption on a different row when updating the list.
            if (id === savedId || input.value === input.defaultValue) input.value = video.title || '';
            input.defaultValue = video.title || '';
            rows.appendChild(row);
        }
        list.replaceChildren(rows);
    }

    async function post(op, fields, session, timeoutMs = 90000) {
        const body = new FormData();
        body.append('op', op);
        for (const [key, value] of Object.entries(fields)) body.append(key, value);
        const controller = new AbortController();
        if (session) session.controller = controller;
        const timeout = setTimeout(() => controller.abort(), timeoutMs);
        let response, data;
        try {
            response = await fetch(endpoint, {
                method: 'POST', body, signal: controller.signal,
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            });
            data = await response.json();
        } catch (e) {
            data = null;
        } finally {
            clearTimeout(timeout);
        }
        if (!response || !response.ok || !data) {
            const error = new Error(data && data.errors && data.errors.general || lang.error);
            error.retry = !response || response.ok || response.status >= 500 || [408, 429].includes(response.status);
            error.replace = op === 'start' && response && response.status === 409;
            throw error;
        }
        return data;
    }

    list.addEventListener('click', async event => {
        const op = event.target.dataset.op;
        if (!op || list.disabled) return;
        const row = event.target.closest('[data-id]');
        const fields = {id: row.dataset.id};
        if (op === 'title') fields.title = row.querySelector('input').value;
        if (op === 'delete' && !confirm(lang.confirm)) return;
        lock(true);
        message('');
        try {
            const data = await post(op, fields);
            render(data.videos, Number(fields.id));
            message(op === 'title' ? lang.saved : lang.deleted);
            if (op === 'delete') loadActivity();
        } catch (error) {
            message(error.message, true);
        } finally {
            lock(false);
        }
    });

    function complete(text, error = false) {
        upload.result.textContent = text;
        upload.result.className = error ? 'text-danger' : 'text-muted';
        queue.after(transfer);
        reset();
        if (waiting.length) next();
        else message(text, error);
    }

    function reset() {
        upload = null;
        transfer.hidden = true;
        progress.removeAttribute('value');
        document.getElementById('video-percent').textContent = '';
        resume.style.display = 'none';
        cancel.style.display = '';
        cancel.disabled = resume.disabled = false;
        picker.value = '';
        lock(false);
    }

    function showUploaded(videos) {
        render(videos);
        message(lang.uploaded);
        loadActivity();
    }

    function showProgress(session) {
        progress.max = session.file.size;
        progress.value = session.offset;
        document.getElementById('video-percent').textContent = Math.floor(session.offset * 100 / session.file.size) + '%';
    }

    async function run(session) {
        resume.style.display = 'none';
        let retries = 0;
        while (session === upload && !session.stopping) {
            const {file, token, offset} = session;
            const finishing = offset === file.size;
            cancel.disabled = finishing;
            message(finishing ? lang.finishing : '');
            try {
                if (!token) {
                    const fields = {filename: file.name, filesize: file.size};
                    if (session.replace) fields.replace = 1;
                    const data = await post('start', fields, session);
                    if (!/^[a-f0-9]+$/i.test(data.token || '')) throw new Error(lang.error);
                    // A cancelled start still needs its token to release the server session.
                    if (session.cancelled) {
                        await post('cancel', {token: data.token});
                        complete(lang.cancelled);
                        return;
                    }
                    session.token = data.token;
                } else if (!finishing) {
                    const end = Math.min(file.size, offset + MiB);
                    const data = await post('chunk', {token, offset, chunk: file.slice(offset, end)}, session);
                    if (session !== upload || session.stopping) return;
                    if (Number(data.offset) !== end) throw new Error(lang.error);
                    session.offset = end;
                    showProgress(session);
                } else {
                    const data = await post('finish', {token}, session);
                    showUploaded(data.videos);
                    complete('Uploaded');
                    return;
                }
                retries = 0;
            } catch (error) {
                if (session.cancelled) return complete(error.message, true);
                if (session !== upload || session.stopping) return;
                cancel.disabled = false;
                if (error.replace) {
                    if (confirm(error.message)) {
                        session.replace = true;
                        continue;
                    }
                    complete(lang.cancelled);
                    return;
                }
                // Only chunk and finish are idempotent. Keep the last confirmed offset.
                if (error.retry && token && retries < 3) {
                    message(lang.retry);
                    await new Promise(resolve => setTimeout(resolve, 1000 * 2 ** retries++));
                    continue;
                }
                if (error.retry) {
                    resume.style.display = '';
                    message(error.message + ' ' + lang.paused, true);
                } else {
                    complete(error.message, true);
                }
                return;
            }
        }
    }

    function next() {
        lock(true);
        message('');
        upload = waiting.shift();
        upload.row.className = '';
        upload.result.textContent = '';
        upload.row.appendChild(transfer);
        transfer.hidden = false;
        showProgress(upload);
        run(upload);
    }

    function enqueue(files) {
        if (!files.length || list.disabled) return;
        picker.value = '';
        const invalid = files.filter(file => !file.size || !/\.(mp4|webm)$/i.test(file.name));
        if (invalid.length) return message(lang.invalid + ' ' + invalid.map(file => file.name).join(', '), true);
        if (files.length > slots || files.reduce((total, file) => total + file.size, 0) > free) {
            return message(lang.limit, true);
        }
        queue.replaceChildren();
        for (const file of files) {
            const row = document.createElement('div');
            row.className = 'waiting';
            const result = document.createElement('span');
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-default btn-sm';
            remove.textContent = lang.cancel;
            const item = {file, row, result, offset: 0};
            remove.onclick = () => {
                const index = waiting.indexOf(item);
                if (index < 0) return;
                waiting.splice(index, 1);
                row.className = '';
                result.textContent = lang.cancelled;
            };
            result.append('Waiting ', remove);
            row.append(file.name + ' — ', result);
            queue.appendChild(row);
            waiting.push(item);
        }
        next();
    }

    picker.addEventListener('change', () => enqueue(Array.from(picker.files)));
    zone.onclick = () => picker.click();
    zone.ondragover = event => {
        event.preventDefault();
        event.dataTransfer.dropEffect = controls.disabled ? 'none' : 'copy';
        zone.classList.toggle('dragging', !controls.disabled);
    };
    zone.ondragleave = () => zone.classList.remove('dragging');
    zone.ondrop = event => {
        event.preventDefault();
        zone.classList.remove('dragging');
        if (!controls.disabled) enqueue(Array.from(event.dataTransfer.files));
    };
    urlUpload.addEventListener('click', async () => {
        if (list.disabled) return;
        if (full) return message(lang.limit, true);
        lock(true);
        transfer.hidden = false;
        progress.removeAttribute('value');
        document.getElementById('video-percent').textContent = '';
        resume.style.display = 'none';
        cancel.style.display = 'none';
        message(lang.downloading);
        try {
            const data = await post('link', {url: urlInput.value}, null, 280000);
            showUploaded(data.videos);
            urlInput.value = '';
            reset();
        } catch (error) {
            reset();
            message(error.message, true);
        }
    });
    resume.addEventListener('click', () => run(upload));
    cancel.addEventListener('click', async () => {
        const session = upload;
        cancel.disabled = resume.disabled = true;
        if (!session.token && resume.style.display === 'none') {
            // Wait for start to release its reservation before advancing.
            session.cancelled = true;
            return;
        }
        if (!session.token) return complete(lang.cancelled);
        session.stopping = true;
        session.controller.abort();
        try {
            const data = await post('cancel', {token: session.token});
            if (data.published) showUploaded(data.videos);
            complete(data.published ? 'Uploaded' : lang.cancelled);
        } catch (error) {
            complete(error.message, true);
        }
    });

    render(<?php echo json_encode($videos, $jsonFlags); ?>);
    lock(false);
})();
</script>
