/*
 * Lib for general stuff in Runalyze
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
import { createHookRegistry } from './hook-registry.mjs';
import { createReloadOrchestrator } from './reload-orchestrator.mjs';
import { executeResponseCommands } from './response-commands.mjs';

export function createRunalyze({ $, browser }) {
    const self = {};

    let $body;

    const initHooks = createHookRegistry();
    const loadHooks = createHookRegistry();

    let isReady = false;

    function initObjects() {
        $body = $("body");
    }

    function runInitHooks() {
        initHooks.run();
    }

    function runLoadHooks() {
        browser.document.dispatchEvent(new browser.Event('runalyze:before-load-hooks'));
        loadHooks.run();
        executeResponseCommands({ runalyze: self, document: browser.document });
    }

    self.addInitHook = function (key, hook) {
        initHooks.add(key, hook);
    };

    self.addLoadHook = function (key, hook) {
        loadHooks.add(key, hook);
    };

    self.init = function () {
        initObjects();

        runInitHooks();
        runLoadHooks();

        isReady = true;
    };

    self.reinit = function () {
        runLoadHooks();
    };

    self.body = function () {
        return $body;
    };

    self.isReady = function () {
        return isReady;
    };

    self.hasContainer = function () {
        return ($("#container, #data-browser, #statistics-inner").length > 0);
    };

    self.toggleFieldset = function (b, c, d, e) {
        b.blur();
        const $c = $("#" + c);

        if (d === true) {
            $c.siblings().addClass("collapsed");
            $c.removeClass("collapsed");
        } else {
            $c.toggleClass("collapsed");
        }

        if (e.length > 0) {
            self.Config.setActivityFormLegend(e, !$c.hasClass("collapsed"));
        }

        return false;
    };

    self.goToNextMultiEditor = function () {
        const $current = $("#ajax-navigation tr.highlight");

        if ($current.next().length) {
            $current.next().click();
        } else {
            const $next = $current.siblings(':not(.edited):first');

            if ($next.length) {
                $next.click();
            } else {
                $current.click();
            }
        }
    };

    Object.assign(self, createReloadOrchestrator({ $, runalyze: self, browser }));

    self.try = function (callback, nodeOrCallback, msg) {
        try {
            callback();
        } catch (e) {
            if (typeof nodeOrCallback == "function") {
                nodeOrCallback();
            } else if (nodeOrCallback) {
                nodeOrCallback.html('<p class="text"><em>' + (msg || 'There was a problem.') + '</em></p>');
            }

            (browser.console.error || browser.console.log).call(browser.console, e.stack || e);
        }
    };

    return self;
}
