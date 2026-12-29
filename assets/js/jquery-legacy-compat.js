/* Temporary jQuery 4 compatibility for the Tablesorter plugin.
 * Remove when it is retired or upgraded. New application code should use native JavaScript equivalents.
 */
(function ($) {
    'use strict';

    if (typeof $.trim !== 'function') {
        $.trim = function (value) {
            return value == null ? '' : String(value).trim();
        };
    }

    if (typeof $.isArray !== 'function') {
        $.isArray = Array.isArray;
    }

    if (typeof $.isFunction !== 'function') {
        $.isFunction = function (value) {
            return typeof value === 'function';
        };
    }
})(window.jQuery);
