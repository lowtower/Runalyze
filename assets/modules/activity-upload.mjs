const initialized = Symbol.for('runalyze.activityUpload');

export function initializeActivityUploads({ runalyze, browser }) {
    browser.document.querySelectorAll('[data-runalyze-activity-upload]').forEach(root => {
        if (root[initialized]) {
            return;
        }

        const input = root.querySelector('input[type="file"]');
        const target = root.closest('#ajax');
        const nativePage = root.closest('#main[data-runalyze-dashboard-url]');
        const { uploadEndpoint, importUrl, csrfToken, uploadError } = root.dataset;
        if (!input || (!target && !nativePage) || !uploadEndpoint || !importUrl) {
            return;
        }

        const isCurrent = () => target ? runalyze.Overlay.isCurrentContent(root) : root.isConnected && root.closest('#main[data-runalyze-dashboard-url]') === nativePage;
        const appendError = message => {
            if (isCurrent()) {
                const paragraph = browser.document.createElement('p');
                paragraph.className = 'error appended-by-uploader';
                paragraph.setAttribute('role', 'alert');
                paragraph.textContent = message;
                root.append(paragraph);
            }
        };

        root[initialized] = true;
        input.addEventListener('change', async () => {
            const files = [...input.files];
            input.value = '';
            if (files.length === 0 || !isCurrent()) {
                return;
            }

            input.disabled = true;
            root.classList.add('loading');
            let results;
            try {
                const { uploadFiles } = await import('./upload.mjs');
                if (!isCurrent()) {
                    return;
                }
                results = await uploadFiles(files, {
                    endpoint: uploadEndpoint,
                    csrfToken,
                    allowedFileTypes: input.dataset.extensions.split(','),
                    onRejected: (name, reason) => appendError(name + ': ' + reason),
                });
            } catch (error) {
                appendError(uploadError);
                input.disabled = false;
                return;
            } finally {
                root.classList.remove('loading');
            }

            results.filter(result => !result.success).forEach(result => {
                appendError(result.name + ': ' + result.error);
                appendError(uploadError);
            });
            if (!isCurrent() || results.length === 0 || !results.every(result => result.success)) {
                input.disabled = false;
                return;
            }

            root.querySelectorAll('.appended-by-uploader').forEach(error => error.remove());
            const parameter = results.length === 1 ? 'file' : 'files';
            const names = results.map(result => result.name.replace(/;/g, '_-_')).join(';');
            const url = importUrl + '?' + parameter + '=' + encodeURIComponent(names);
            browser.location.assign(url);
        });
    });
}
