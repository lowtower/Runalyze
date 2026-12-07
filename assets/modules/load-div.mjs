export function renderLoadError($, target, xhr) {
    target.html($('<p>').addClass('error').text('There was an error: ' + xhr.status + ' ' + xhr.statusText));
}

export function installLoadDiv({ $, runalyze }) {
    const loadTokens = new WeakMap();

    $.fn.extend({
        invalidateLoadDiv: function () {
            return this.each(function () {
                loadTokens.delete(this);
            });
        },

        loadDiv: function (url, data, settings) {
            if (url == '#') {
                return this;
            }

            const target = this;
            const token = {};
            target.each(function () {
                loadTokens.set(this, token);
            });

            const guarded = settings && settings.latestOnly && data == null && target.length === 1;
            const isCurrent = () => loadTokens.get(target[0]) === token;
            const complete = function (response, status, xhr) {
                if (status === 'error') {
                    renderLoadError($, target, xhr);
                }

                runalyze.reinit();
                if (guarded && !isCurrent()) {
                    return;
                }

                if (target.attr('id') === 'ajax') {
                    runalyze.Overlay.addCloseButton();
                    target.removeClass(runalyze.Options.loadingClass());
                } else {
                    target.hide().removeClass(runalyze.Options.loadingClass()).fadeIn();
                }

                // Preserve the legacy completion callback, including on HTTP errors.
                if (settings && settings.success) {
                    settings.success();
                }
            };

            target.addClass(runalyze.Options.loadingClass());

            if (guarded) {
                const separator = url.indexOf(' ');
                const selector = separator < 0 ? '' : url.slice(separator).trim();
                const requestUrl = separator < 0 ? url : url.slice(0, separator);

                $.ajax({url: requestUrl, type: 'GET', dataType: 'html'}).done(function (response, status, xhr) {
                    if (!isCurrent()) {
                        return;
                    }

                    // Match jQuery.load: selecting a fragment excludes scripts,
                    // while a complete response retains the existing script behavior.
                    const content = selector
                        ? $('<div>').append($.parseHTML(response)).find(selector)
                        : response;
                    target.html(content);
                    if (isCurrent()) {
                        complete(response, status, xhr);
                    }
                }).fail(function (xhr) {
                    if (isCurrent()) {
                        complete('', 'error', xhr);
                    }
                });

                return target;
            }

            // Retain jQuery's POST/object and GET/string serialization, fragment
            // selection and per-element completion semantics for legacy callers.
            return target.load(url, data, complete);
        }
    });
}
