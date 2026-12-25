const initialized = Symbol.for('runalyze.backupUpload');

export function initializeBackupUploads({ $, runalyze, browser }) {
    browser.document.querySelectorAll('[data-runalyze-backup-upload]').forEach(root => {
        if (root[initialized]) {
            return;
        }

        const button = root.querySelector('#file-upload');
        const target = root.closest('#ajax');
        const { uploadEndpoint, importUrl, csrfToken } = root.dataset;
        const qq = browser.qq;
        if (!button || !target || !uploadEndpoint || !importUrl || typeof qq?.FineUploaderBasic !== 'function') {
            return;
        }

        let activeId = null;
        let errorReason = '';
        let navigating = false;
        const isCurrent = () => runalyze.Overlay.isCurrentContent(root);
        const clearErrors = () => $(root).find('.appended-by-uploader').remove();
        const appendError = message => {
            $('<p>').addClass('error appended-by-uploader').text(message).appendTo(root);
        };

        root[initialized] = new qq.FineUploaderBasic({
            button,
            multiple: false,
            request: { endpoint: uploadEndpoint, params: { _token: csrfToken } },
            validation: { allowedExtensions: ['json.gz'] },
            callbacks: {
                onSubmit(id) {
                    if (!isCurrent() || navigating || activeId !== null) {
                        return false;
                    }

                    activeId = id;
                    errorReason = '';
                    clearErrors();
                    $(root).addClass('loading');
                },
                onError(id, name, reason) {
                    if (!isCurrent() || navigating) {
                        return;
                    }

                    if (activeId !== null && id === activeId) {
                        errorReason = reason;
                    } else if (id == null) {
                        clearErrors();
                        appendError(reason);
                    }
                },
                onComplete(id, name, response) {
                    if (activeId === null || id !== activeId) {
                        return;
                    }

                    activeId = null;
                    $(root).removeClass('loading');
                    if (!isCurrent() || navigating) {
                        return;
                    }

                    clearErrors();
                    if (response?.success === true) {
                        navigating = true;
                        $(target).loadDiv(importUrl, null, {latestOnly: true});
                    } else {
                        const reason = typeof response?.error === 'string' && response.error !== ''
                            ? response.error : errorReason || 'An unknown error occurred.';
                        appendError(name + ': ' + reason);
                    }
                },
                onCancel(id) {
                    if (activeId !== null && id === activeId) {
                        activeId = null;
                        $(root).removeClass('loading');
                    }
                }
            }
        });
    });
}
