export function renderLoadError($, target, xhr, message) {
    target.html($('<p>').addClass('error').text(message + ': ' + xhr.status + ' ' + xhr.statusText));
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
            if (url == '#' || !this.length) {
                return this;
            }

            const target = this;
            const token = {};
            target.each(function () {
                loadTokens.set(this, token);
            });

            const guarded = settings && settings.latestOnly && data == null && target.length === 1;
            const isCurrent = () => loadTokens.get(target[0]) === token;
            const complete = function (status, xhr) {
                if (status === 'error') {
                    renderLoadError($, target, xhr, runalyze.Options.text('loadError'));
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

            const separator = url.indexOf(' ');
            const selector = separator < 0 ? '' : url.slice(separator).trim();
            const requestUrl = separator < 0 ? url : url.slice(0, separator);
            const type = data && typeof data === 'object' ? 'POST' : 'GET';

            // Preserve jQuery.load's completion per target element.
            const completeTargets = (status, xhr) => {
                if (guarded) {
                    if (isCurrent()) {
                        complete(status, xhr);
                    }
                } else {
                    target.each(() => complete(status, xhr));
                }
            };

            $.ajax({url: requestUrl, type, dataType: 'html', data}).done(function (response, status, xhr) {
                if (guarded && !isCurrent()) {
                    return;
                }

                // Both full responses and fragments use declarative initialization.
                const nodes = typeof response === 'string' ? $.parseHTML(response) : response;
                const content = selector ? $('<div>').append(nodes).find(selector) : nodes;
                target.html(content);
                completeTargets(status, xhr);
            }).fail(function (xhr, status) {
                completeTargets(guarded ? 'error' : status, xhr);
            });

            return target;
        }
    });
}
