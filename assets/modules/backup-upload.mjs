import { uploadFiles } from './upload.mjs';

const initialized = Symbol.for('runalyze.backupUpload');

export function initializeBackupUploads({ $, runalyze, browser }) {
    browser.document.querySelectorAll('[data-runalyze-backup-upload]').forEach(root => {
        if (root[initialized]) {
            return;
        }

        const input = root.querySelector('input[type="file"]');
        const target = root.closest('#ajax');
        const { uploadEndpoint, importUrl, csrfToken } = root.dataset;
        if (!input || !target || !uploadEndpoint || !importUrl) {
            return;
        }

        const isCurrent = () => runalyze.Overlay.isCurrentContent(root);
        const clearErrors = () => $(root).find('.appended-by-uploader').remove();
        const appendError = (name, reason) => {
            $('<p>').addClass('error appended-by-uploader')
                .text(name + ': ' + (reason || 'An unknown error occurred.'))
                .appendTo(root);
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
            $(root).addClass('loading');
            const [result] = await uploadFiles(files, {
                endpoint: uploadEndpoint,
                csrfToken,
                allowedFileTypes: input.dataset.extensions.split(','),
                onRejected: appendError,
            });
            $(root).removeClass('loading');

            if (result?.success && isCurrent()) {
                $(target).loadDiv(importUrl, null, {latestOnly: true});
                return;
            }

            input.disabled = false;
            if (result && isCurrent()) {
                appendError(result.name, result.error);
            }
        });
    });
}
