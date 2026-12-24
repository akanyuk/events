function initWorksReleases(root, config, refresh) {
    const releaseUrl = config.releaseUrl;
    const labels = {
        download: 'Download', created: 'Created', skipped: 'Skipped', failed: 'Failed',
        progress: 'Creating archive', unknown: 'Archive status unknown. Refresh to check.', noFiles: 'No files'
    };
    const batch = root.querySelector('.wa-batch');
    const report = root.querySelector('.wa-report');

    function setDownload(row, encodedUrl) {
        const url = typeof encodedUrl === 'string' && decodeURIComponent(encodedUrl);
        if (!url || !/^(https?:\/\/|\/(?![\/\\]))/i.test(url)) return false;

        const link = row.querySelector('a.wa-release');
        link.href = url;
        link.title = labels.download;
        link.setAttribute('aria-label', labels.download);
        link.classList.add('wa-ready');
        const icon = document.createElement('i');
        icon.className = 'fas fa-download';
        icon.setAttribute('aria-hidden', 'true');
        const label = document.createElement('span');
        label.textContent = labels.download;
        link.replaceChildren(icon, label);
        row.dataset.missing = '0';
        if (row.dataset.emptyOther === '1') {
            row.querySelectorAll('.wa-gap').forEach(gap => gap.remove());
            row.dataset.issue = '0';
        }
        return true;
    }

    async function create(row, single) {
        if (row.dataset.files === '0') return ['skipped', labels.noFiles];
        const response = await fetch(releaseUrl + row.dataset.id, {
            method: 'POST',
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            body: new URLSearchParams({missing_only: single ? 'single' : '1'})
        });
        const data = await response.json();
        if (response.ok && data.result === 'skipped') {
            if (data.reason === 'exists' && setDownload(row, data.url)) return ['skipped'];
            if (data.reason === 'no_files') return ['skipped', labels.noFiles];
            if (data.reason === 'ineligible' || data.reason === 'disabled') return ['skipped'];
        }
        if (response.ok && data.result === 'success' && setDownload(row, data.url)) {
            return ['created', ...(Array.isArray(data.warnings) ? data.warnings : [])];
        }
        return ['failed', data.errors && data.errors.general || labels.unknown];
    }

    async function run(rows, single) {
        if (!rows.length || root.matches('.wa-busy, .wa-sorting')) return;
        root.classList.add('wa-busy');
        if (batch) batch.disabled = true;
        const summary = document.createElement('strong');
        const list = document.createElement('ul');
        report.replaceChildren(summary, list);
        report.hidden = false;
        const count = {created: 0, skipped: 0, failed: 0};
        try {
            for (const [index, row] of rows.entries()) {
                const name = row.querySelector('.wa-name').textContent.trim();
                summary.textContent = `${labels.progress} ${index + 1}/${rows.length}: ${name}`;
                const [status, ...details] = await create(row, single).catch(() => ['failed', labels.unknown]);
                count[status]++;
                const item = document.createElement('li');
                item.textContent = [`${labels[status]}: ${name}`, ...details].join(' — ');
                if (status === 'failed') item.className = 'text-danger';
                else if (details.length) item.className = 'text-warning';
                list.appendChild(item);
            }
            summary.textContent = Object.keys(count).map(key => `${labels[key]}: ${count[key]}`).join(' · ');
        } finally {
            root.classList.remove('wa-busy');
            if (batch) batch.disabled = false;
            refresh();
        }
    }

    root.addEventListener('click', event => {
        const link = event.target.closest('a.wa-release[href="#"]');
        if (link) {
            event.preventDefault();
            run([link.closest('.wa-row')], true);
        } else if (event.target.closest('.wa-batch')) {
            event.preventDefault();
            if (root.matches('.wa-busy, .wa-sorting')) return;
            const rows = Array.from(root.querySelectorAll('.wa-group:not([hidden]) > .wa-row[data-missing="1"]:not([hidden])'));
            const ready = rows.filter(row => row.dataset.files === '1').length;
            if (!rows.length || !ready) return;
            if (!window.confirm(`Create releases for ${ready} ${ready === 1 ? 'work' : 'works'}?`)) return;
            run(rows, false);
        }
    });
}
