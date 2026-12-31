import { uploadFiles } from './upload.mjs';

const initialized = Symbol.for('runalyze.activityUpload');

export function initializeActivityUploads({ $, browser }) {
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

        const isCurrent = () => root.isConnected && (target ? root.closest('#ajax') === target : root.closest('#main[data-runalyze-dashboard-url]') === nativePage);
        const appendError = message => {
            if (isCurrent()) {
                $('<p>').addClass('error appended-by-uploader').text(message).appendTo(root);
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
            $(root).addClass('loading');
            const results = await uploadFiles(files, {
                endpoint: uploadEndpoint,
                csrfToken,
                allowedFileTypes: input.dataset.extensions.split(','),
                onRejected: (name, reason) => appendError(name + ': ' + reason),
            });
            $(root).removeClass('loading');

            results.filter(result => !result.success).forEach(result => {
                appendError(result.name + ': ' + result.error);
                appendError(uploadError);
            });
            if (!isCurrent() || results.length === 0 || !results.every(result => result.success)) {
                input.disabled = false;
                return;
            }

            $(root).find('.appended-by-uploader').remove();
            const parameter = results.length === 1 ? 'file' : 'files';
            const names = results.map(result => result.name.replace(/;/g, '_-_')).join(';');
            const url = importUrl + '?' + parameter + '=' + encodeURIComponent(names);
            if (target) {
                $(target).loadDiv(url, null, {latestOnly: true});
            } else {
                browser.location.assign(url);
            }
        });
    });
}
