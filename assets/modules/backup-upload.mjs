const initialized = Symbol.for('runalyze.backupUpload');

export function initializeBackupUploads({ $, runalyze, browser }) {
    browser.document.querySelectorAll('[data-runalyze-backup-upload]').forEach(root => {
        if (root[initialized]) {
            return;
        }

        const input = root.querySelector('input[type="file"]');
        const target = root.closest('#ajax');
        const nativePage = root.closest('[data-runalyze-tool-page]');
        const { uploadEndpoint, importUrl, csrfToken, uploadError } = root.dataset;
        if (!input || (!target && !nativePage) || !uploadEndpoint || !importUrl) {
            return;
        }

        const isCurrent = () => target ? runalyze.Overlay.isCurrentContent(root) : root.isConnected && root.closest('[data-runalyze-tool-page]') === nativePage;
        const clearErrors = () => root.querySelectorAll('.appended-by-uploader').forEach(error => error.remove());
        const appendError = (name, reason) => {
            const paragraph = browser.document.createElement('p');
            paragraph.className = 'error appended-by-uploader';
            paragraph.setAttribute('role', 'alert');
            paragraph.textContent = name + ': ' + (reason || uploadError);
            root.append(paragraph);
        };

        root[initialized] = true;
        input.addEventListener('change', async () => {
            const files = [...input.files].slice(0, 1);
            input.value = '';
            if (files.length === 0 || !isCurrent()) {
                return;
            }

            clearErrors();
            input.disabled = true;
            root.classList.add('loading');
            let result;
            try {
                const { uploadFiles } = await import('./upload.mjs');
                if (!isCurrent()) {
                    return;
                }
                [result] = await uploadFiles(files, {
                    endpoint: uploadEndpoint,
                    csrfToken,
                    allowedFileTypes: input.dataset.extensions.split(','),
                    onRejected: appendError,
                });
            } catch (error) {
                if (isCurrent()) {
                    appendError(files[0].name, uploadError);
                }
                input.disabled = false;
                return;
            } finally {
                root.classList.remove('loading');
            }

            if (result?.success && isCurrent()) {
                if (target) {
                    $(target).loadDiv(importUrl, null, {latestOnly: true});
                } else {
                    browser.location.assign(importUrl);
                }
                return;
            }

            input.disabled = false;
            if (result && isCurrent()) {
                appendError(result.name, result.error);
            }
        });
    });
}
