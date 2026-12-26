function initWorkPreview() {
    const modal = document.getElementById('works-preview-dialog');
    if (!modal) return null;

    const iframe = modal.querySelector('iframe.preview');
    const state = modal.querySelector('.wa-preview-state');
    const message = modal.querySelector('.wa-preview-message');
    const retry = modal.querySelector('.wa-preview-retry');
    if (!iframe || !state || !message || !retry) return null;

    let seq = 0;
    let controller = null;
    let lastRequest = null;

    function showModal() {
        if (window.jQuery && $.fn.modal) {
            $(modal).modal('show');
            return;
        }
        modal.style.display = 'block';
        modal.classList.add('in');
        modal.setAttribute('aria-hidden', 'false');
    }

    function closeModal() {
        if (window.jQuery && $.fn.modal) {
            $(modal).modal('hide');
            return;
        }
        modal.style.display = 'none';
        modal.classList.remove('in');
        modal.setAttribute('aria-hidden', 'true');
        reset();
    }

    function reset() {
        seq++;
        if (controller) {
            controller.abort();
            controller = null;
        }
        iframe.hidden = true;
        iframe.removeAttribute('srcdoc');
        retry.hidden = true;
    }

    function setState(text, showRetry) {
        state.hidden = false;
        message.textContent = text;
        retry.hidden = !showRetry;
        iframe.hidden = true;
        iframe.removeAttribute('srcdoc');
    }

    function errorMessageFrom(data) {
        if (typeof data === 'string') return data.trim();
        if (!data || typeof data !== 'object') return '';
        if (data.errors && typeof data.errors.general === 'string') return data.errors.general.trim();
        if (typeof data.error === 'string') return data.error.trim();
        if (typeof data.message === 'string') return data.message.trim();
        return '';
    }

    function load(request) {
        const requestSeq = ++seq;
        if (controller) controller.abort();
        controller = typeof AbortController === 'function' ? new AbortController() : null;
        setState('Loading preview…', false);
        showModal();
        if (window.getComputedStyle && getComputedStyle(modal).display !== 'none') {
            modal.focus();
        }

        let body = request.body;
        if (typeof body === 'string') {
            body = new URLSearchParams(body);
        } else if (!body) {
            body = new URLSearchParams();
        }
        const options = {
            method: 'POST',
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            body: body
        };
        if (controller) options.signal = controller.signal;

        fetch(request.url, options)
            .then(response => {
                if (!response.ok) {
                    return response.json().catch(() => null).then(data => {
                        const text = errorMessageFrom(data);
                        const error = new Error(text || 'Could not load preview');
                        if (text) error.userMessage = text;
                        throw error;
                    });
                }
                return response.json();
            })
            .then(data => {
                if (requestSeq !== seq) return;
                controller = null;
                const content = data && typeof data.content === 'string' ? data.content : '';
                if (content === '') {
                    setState('Could not load preview', true);
                    return;
                }
                iframe.srcdoc = content;
                iframe.hidden = false;
                state.hidden = true;
                retry.hidden = true;
            })
            .catch(error => {
                if (requestSeq !== seq || (error && error.name === 'AbortError')) return;
                controller = null;
                setState(error && error.userMessage ? error.userMessage : 'Could not load preview', true);
            });
    }

    retry.addEventListener('click', () => {
        if (lastRequest) load(lastRequest);
    });

    if (window.jQuery && $.fn.modal) {
        $(modal).on('hide.bs.modal', reset);
        $(modal).on('hidden.bs.modal', reset);
        $(modal).modal({show: false});
    } else {
        modal.querySelectorAll('.close, [data-dismiss="modal"]').forEach(button => {
            button.addEventListener('click', event => {
                event.preventDefault();
                closeModal();
            });
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && modal.style.display === 'block') closeModal();
        });
        modal.addEventListener('click', event => {
            if (event.target === modal) closeModal();
        });
    }

    return {
        open: function (url, body) {
            if (!url) return;
            lastRequest = {url: url, body: body};
            load(lastRequest);
        },
        close: closeModal
    };
}
