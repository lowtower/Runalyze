(function($, Runalyze){
    const loadTokens = new WeakMap();

    $.fn.extend({
        invalidateLoadDiv: function() {
            return this.each(function() {
                loadTokens.delete(this);
            });
        },

        loadDiv: function(url, data, settings) {
            if (url == "#") {
                return this;
            }

            const e = this;
            const token = {};
            e.each(function() {
                loadTokens.set(this, token);
            });

            const guarded = settings && settings.latestOnly && data == null && e.length === 1;
            const isCurrent = () => loadTokens.get(e[0]) === token;
            const complete = function(response, status, xhr) {
                if (status == "error") {
                    e.html('<p class="error">There was an error: '+ xhr.status +' '+ xhr.statusText +'</p>');
                }

                if (e.attr('id') == "ajax") {
                    Runalyze.reinit();
                    if (guarded && !isCurrent()) {
                        return;
                    }
                    Runalyze.Overlay.addCloseButton();
                    e.removeClass(Runalyze.Options.loadingClass());
                } else {
                    Runalyze.reinit();
                    if (guarded && !isCurrent()) {
                        return;
                    }
                    e.hide().removeClass(Runalyze.Options.loadingClass()).fadeIn();
                }

                if (settings && settings.success) {
                    settings.success();
                }
            };

            e.addClass(Runalyze.Options.loadingClass());

            if (guarded) {
                $.ajax({url: url, type: 'GET', dataType: 'html'}).done(function(response, status, xhr) {
                    if (!isCurrent()) {
                        return;
                    }

                    e.html(response);
                    if (isCurrent()) {
                        complete(response, status, xhr);
                    }
                }).fail(function(xhr) {
                    if (isCurrent()) {
                        complete('', 'error', xhr);
                    }
                });

                return e;
            }

            return e.load(url, data, complete);
        }
    });
})(jQuery, Runalyze);
