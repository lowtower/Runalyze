/*
 * Lib for general stuff in Runalyze
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
import { registerDashboardLifecycle } from './dashboard-lifecycle.mjs';
import { createHookRegistry } from './hook-registry.mjs';
import { createReloadOrchestrator } from './reload-orchestrator.mjs';
import { executeResponseCommands } from './response-commands.mjs';
import { createFragmentLoader } from './fragment-loader.mjs';

export function createRunalyze({ $, browser }) {
    const self = {};
    const fragmentLoader = createFragmentLoader({ browser, runalyze: self, reveal: target => $(target).hide().fadeIn() });

    const initHooks = createHookRegistry();
    const loadHooks = createHookRegistry();

    let isReady = false;

    function runInitHooks() {
        initHooks.run();
    }

    function runLoadHooks() {
        browser.document.dispatchEvent(new browser.Event('runalyze:before-load-hooks'));
        loadHooks.run();
        executeResponseCommands({ runalyze: self, dashboard, document: browser.document, fragmentLoader });
    }

    self.addInitHook = function (key, hook) {
        initHooks.add(key, hook);
    };

    self.addLoadHook = function (key, hook) {
        loadHooks.add(key, hook);
    };

    self.init = function () {
        runInitHooks();
        runLoadHooks();

        isReady = true;
    };

    self.reinit = function () {
        runLoadHooks();
    };

    self.isReady = function () {
        return isReady;
    };

    const dashboard = registerDashboardLifecycle({ browser, runalyze: self, fragmentLoader });
    Object.assign(self, createReloadOrchestrator({ $, runalyze: self, browser, dashboard }));

    return { runalyze: self, fragmentLoader, training: dashboard.training };
}
