function initWorksList(root, config) {
    const rows = () => Array.from(root.querySelectorAll('.wa-row'));
    const groupRows = group => Array.from(group.children).filter(el => el.classList.contains('wa-row'));
    const select = root.querySelector('#filter-compo');
    const clear = root.querySelector('.wa-compo-clear');
    const batch = root.querySelector('.wa-batch');
    const empty = root.querySelector('.wa-empty');
    const workPreview = typeof initWorkPreview === 'function' ? initWorkPreview() : null;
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
        const compActive = state.comp !== '0';
        select.value = state.comp;
        select.classList.toggle('wa-has-clear', compActive);
        if (clear) clear.hidden = !compActive;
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
        });
        const missing = scoped.filter(r => filters[state.filter](r) && r.dataset.missing === '1');
        const ready = missing.filter(r => r.dataset.files === '1').length;
        if (batch) {
            batch.querySelector('.wa-batch-count').textContent = ready;
            batch.disabled = root.dataset.releaseDisabled === '1' || !missing.length;
        }
        if (empty) empty.hidden = total > 0;
    }
    root.addEventListener('click', event => {
        const clearCompo = event.target.closest('.wa-compo-clear');
        if (clearCompo) {
            event.preventDefault();
            state.comp = '0';
            persist();
            refresh();
            select.focus();
            return;
        }
        const tab = event.target.closest('.wa-tab, .wa-empty [data-filter]');
        if (tab) {
            state.filter = tab.dataset.filter;
            persist();
            refresh();
            return;
        }
        const competitionPreview = event.target.closest('[data-competition-preview]');
        if (competitionPreview) {
            event.preventDefault();
            if (workPreview && config.competitionPreviewUrl) {
                workPreview.open(config.competitionPreviewUrl + encodeURIComponent(competitionPreview.dataset.competitionPreview), new URLSearchParams());
            }
            return;
        }
        const preview = event.target.closest('[data-preview]');
        if (preview) {
            event.preventDefault();
            if (workPreview && config.previewUrl) {
                workPreview.open(config.previewUrl + encodeURIComponent(preview.dataset.preview), new URLSearchParams());
            }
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
            const message = 'Delete personal note?\n\n' + (row.dataset.comment || '') + '\n\nThis action cannot be undone.';
            if (window.confirm(message)) deleteNote(row);
        }
    });
    select.addEventListener('change', () => {
        state.comp = select.value;
        persist();
        refresh();
    });

    function deleteNote(row) {
        const button = row.querySelector('.wa-note');
        if (button) button.disabled = true;
        fetch(config.noteUrl + row.dataset.id, {
            method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest'},
            body: new URLSearchParams({set: '0', comment: ''})
        }).then(response => {
            if (!response.ok) throw Error(response.status);
            return response.json();
        }).then(() => {
            row.dataset.comment = '';
            row.dataset.marked = '0';
            if (button) button.remove();
            refresh();
        }).catch(() => {
            if (button) button.disabled = false;
            window.alert('Could not delete personal note. Please try again.');
        });
    }
    refresh();
    if (typeof initWorksReleases === 'function') {
        initWorksReleases(root, {releaseUrl: config.releaseUrl}, refresh);
    }
    if (typeof initWorksSort === 'function') {
        initWorksSort(root, {sortUrl: config.sortUrl}, refresh);
    }
    if (history.state && typeof history.state.worksY === 'number') {
        requestAnimationFrame(() => window.scrollTo(0, history.state.worksY));
    }
}
