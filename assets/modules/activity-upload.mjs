const initialized = Symbol.for('runalyze.activityUpload');

const allowedExtensions = ['csv', 'fit', 'fitlog', 'gpx', 'hrm', 'kml', 'kmz', 'logbook', 'logbook3', 'pwx', 'slf', 'sml', 'tcx', 'trk', 'ttbin', 'xml', 'zip'];

export function initializeActivityUploads({ $, browser }) {
    browser.document.querySelectorAll('[data-runalyze-activity-upload]').forEach(root => {
        if (root[initialized]) {
            return;
        }

        const button = root.querySelector('#file-upload');
        const target = root.closest('#ajax');
        const { uploadEndpoint, importUrl, csrfToken, uploadError } = root.dataset;
        if (!button || !target || !uploadEndpoint || !importUrl) {
            return;
        }

        const qq = browser.qq;
        const unsupported = root.querySelector('[data-upload-unsupported]');
        if (unsupported) {
            unsupported.hidden = Boolean(qq?.supportedFeatures?.ajaxUploading);
        }
        if (typeof qq?.FineUploaderBasic !== 'function') {
            return;
        }

        const files = new Map();
        let navigating = false;
        const isCurrent = () => root.isConnected && root.closest('#ajax') === target;
        const appendError = message => {
            if (isCurrent()) {
                $('<p>').addClass('error appended-by-uploader').text(message).appendTo(root);
            }
        };

        function settle(id, success) {
            const file = files.get(id);
            if (!file || file.complete) {
                return;
            }

            file.complete = true;
            file.success = success;
            if ([...files.values()].some(entry => !entry.complete)) {
                return;
            }

            const batch = [...files.values()];
            files.clear();
            $(root).removeClass('loading');
            if (!isCurrent() || !batch.every(entry => entry.success)) {
                return;
            }

            $(root).find('.appended-by-uploader').remove();
            const parameter = batch.length === 1 ? 'file' : 'files';
            const names = batch.map(entry => entry.name).join(';');
            navigating = true;
            $(target).loadDiv(importUrl + '?' + parameter + '=' + encodeURIComponent(names), null, {latestOnly: true});
        }

        root[initialized] = new qq.FineUploaderBasic({
            button,
            request: { endpoint: uploadEndpoint, params: { _token: csrfToken } },
            validation: { allowedExtensions },
            callbacks: {
                onError(id, name, reason) {
                    appendError(name ? name + ': ' + reason : reason);
                },
                onSubmit(id, name) {
                    if (!isCurrent() || navigating) {
                        return false;
                    }

                    files.set(id, {name: name.replace(/;/g, '_-_'), complete: false, success: false});
                    $(root).addClass('loading');
                },
                onComplete(id, name, response) {
                    if (!files.has(id) || files.get(id).complete) {
                        return;
                    }

                    if (!response?.success) {
                        appendError(uploadError);
                    }
                    settle(id, Boolean(response?.success));
                },
                onCancel(id) {
                    settle(id, false);
                }
            }
        });
    });
}
