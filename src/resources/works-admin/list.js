function initWorksList(root, config) {
    const lang = config.lang;
    const rows = () => Array.from(root.querySelectorAll('.wa-row'));
    const groupRows = group => Array.from(group.children).filter(el => el.classList.contains('wa-row'));
    const select = root.querySelector('#filter-compo');
    const batch = root.querySelector('.wa-batch');
    const empty = root.querySelector('.wa-empty');
    const dialog = document.getElementById('wa-note-dialog');
    const field = document.getElementById('wa-note-text');
    const clear = document.getElementById('wa-note-clear');
    const error = document.getElementById('wa-note-error');
    const filters = {
        all: () => true,
        approved: r => r.dataset.voting === '1' && r.dataset.eligible === '1',
        issues: r => r.dataset.issue === '1',
        marks: r => r.dataset.marked === '1',
        new: r => Number(r.dataset.unread) > 0,
        missing: r => r.dataset.missing === '1'
    };
    const saved = history.state && history.state.worksList;
    const state = {
        filter: saved && filters[saved.filter] ? saved.filter : 'all',
        comp: saved && select.querySelector('option[value="' + Number(saved.comp) + '"]') ? String(Number(saved.comp)) : select.value
    };
    function persist(saveScroll) {
        const data = {worksList: {filter: state.filter, comp: state.comp}};
        if (saveScroll) data.worksY = window.scrollY;
        history.replaceState(Object.assign({}, history.state, data), '');
    }
    function refresh() {
        const all = rows();
        const scoped = all.filter(r => state.comp === '0' || r.dataset.group === state.comp);
        select.value = state.comp;
        root.querySelectorAll('.wa-tab').forEach(tab => tab.setAttribute('aria-pressed', tab.dataset.filter === state.filter ? '1' : '0'));
        root.querySelectorAll('.wa-count').forEach(count => {
            const key = count.dataset.count;
            count.textContent = scoped.filter(filters[key]).length;
        });
        let total = 0;
        root.querySelectorAll('.wa-group').forEach(group => {
            const inGroup = groupRows(group);
            const visible = inGroup.filter(r => {
                r.hidden = !(filters[state.filter](r) && (state.comp === '0' || r.dataset.group === state.comp));
                return !r.hidden;
            });
            if (!root.classList.contains('wa-sorting')) {
                let position = 0;
                inGroup.forEach(r => {
                    const cell = r.querySelector('.wa-num');
                    if (cell) cell.textContent = r.dataset.voting === '1' ? ++position : '–';
                });
            }
            group.hidden = !visible.length;
            total += visible.length;
            const ratio = group.querySelector('.wa-ratio');
            const words = group.querySelector('.wa-ratio-word');
            if (ratio) ratio.firstChild.textContent = (state.filter === 'all' ? ratio.dataset.verified : visible.length) + '/' + ratio.dataset.total + ' ';
            if (words) words.textContent = state.filter === 'all' ? lang.verified : lang.shown;
        });
        const missing = scoped.filter(r => filters[state.filter](r) && r.dataset.missing === '1');
        const ready = missing.filter(r => r.dataset.files === '1').length;
        if (batch) {
            batch.querySelector('.wa-batch-count').textContent = ready;
            batch.disabled = root.dataset.releaseDisabled === '1' || !missing.length;
        }
        if (empty) empty.hidden = total > 0;
        const totalLabel = root.querySelector('.wa-total');
        if (totalLabel) totalLabel.textContent = total + ' / ' + (state.comp === '0' ? all.length : all.filter(r => r.dataset.group === state.comp).length);
    }
    root.addEventListener('click', event => {
        const tab = event.target.closest('.wa-tab, .wa-empty [data-filter]');
        if (tab) {
            state.filter = tab.dataset.filter;
            persist();
            refresh();
            return;
        }
        const link = event.target.closest('[data-card-link]');
        if (link) {
            persist(true);
            return;
        }
        const read = event.target.closest('.wa-read');
        if (read) {
            event.preventDefault();
            const row = read.closest('.wa-row');
            read.disabled = true;
            fetch(config.readUrl, {
                method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest'},
                body: new URLSearchParams({record_id: row.dataset.id})
            }).then(response => {
                if (!response.ok) throw Error(response.status);
                return response.json();
            }).then(data => {
                row.dataset.unread = '0';
                const group = row.querySelector('.wa-unread-group');
                if (group) group.remove();
                if (typeof UpdateHeaderUnread === 'function' && typeof data.unread === 'number') UpdateHeaderUnread(data.unread);
                refresh();
            }).catch(() => { read.disabled = false; });
            return;
        }
        const note = event.target.closest('.wa-note');
        if (note) {
            event.preventDefault();
            const row = note.closest('.wa-row');
            dialog.dataset.id = row.dataset.id;
            field.value = row.dataset.comment || '';
            error.hidden = true;
            clear.hidden = !field.value;
            dialog.hidden = false;
            field.focus();
        }
    });
    select.addEventListener('change', () => {
        state.comp = select.value;
        persist();
        refresh();
    });
    function closeDialog() {
        dialog.hidden = true;
        const trigger = root.querySelector('.wa-note[data-note="' + dialog.dataset.id + '"]');
        if (trigger) trigger.focus();
    }
    function saveNote(value, set) {
        const row = rows().find(r => r.dataset.id === dialog.dataset.id);
        if (!row) return;
        const buttons = dialog.querySelectorAll('button');
        buttons.forEach(button => button.disabled = true);
        error.hidden = true;
        fetch(config.noteUrl + row.dataset.id, {
            method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest'},
            body: new URLSearchParams({set: set ? '1' : '0', comment: value})
        }).then(response => {
            if (!response.ok) throw Error(response.status);
            return response.json();
        }).then(() => {
            row.dataset.comment = set ? value : '';
            row.dataset.marked = set && value ? '1' : '0';
            const button = row.querySelector('.wa-note');
            button.classList.toggle('wa-note-on', set && !!value);
            const label = set && value ? lang.editNote : lang.addNote;
            button.title = label;
            button.setAttribute('aria-label', label);
            closeDialog();
            refresh();
        }).catch(() => {
            error.textContent = lang.error;
            error.hidden = false;
        }).finally(() => buttons.forEach(button => button.disabled = false));
    }
    if (dialog) {
        document.getElementById('wa-note-save').addEventListener('click', () => saveNote(field.value.trim(), field.value.trim() !== ''));
        clear.addEventListener('click', () => saveNote('', false));
        document.getElementById('wa-note-cancel').addEventListener('click', closeDialog);
        dialog.addEventListener('click', event => { if (event.target === dialog) closeDialog(); });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !dialog.hidden) closeDialog();
        });
    }
    refresh();
    if (typeof initWorksReleases === 'function') {
        initWorksReleases(root, {
            lang: lang, releaseUrl: config.releaseUrl
        }, refresh);
    }
    if (typeof initWorksSort === 'function') {
        initWorksSort(root, {lang: lang, sortUrl: config.sortUrl}, refresh);
    }
    if (history.state && typeof history.state.worksY === 'number') {
        requestAnimationFrame(() => window.scrollTo(0, history.state.worksY));
    }
}
