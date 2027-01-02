/*
 * Lib for general stuff in Runalyze
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
import { registerDashboardLifecycle } from './dashboard-lifecycle.mjs';
import { registerApplicationLifecycle } from './application-lifecycle.mjs';
import { createReloadOrchestrator } from './reload-orchestrator.mjs';
import { executeResponseCommands } from './response-commands.mjs';
import { createFragmentLoader } from './fragment-loader.mjs';

export function createRunalyze({ browser }) {
    const { document } = browser;
    let ready = false;
    const runalyze = {
        init() {
            dashboard.dataBrowser.init(dashboard.training);
            runalyze.reinit();
            ready = true;
        },
        reinit() {
            lifecycle.refresh();
            // Commands can trigger another refresh and must see the updated controls.
            executeResponseCommands({ runalyze, dashboard, document, fragmentLoader });
        },
        isReady: () => ready,
        getMap: () => lifecycle.getMap()
    };

    const fragmentLoader = createFragmentLoader({ browser, runalyze });
    const dashboard = registerDashboardLifecycle({ browser, runalyze, fragmentLoader });
    Object.assign(runalyze, createReloadOrchestrator({ runalyze, browser, dashboard }));
    const lifecycle = registerApplicationLifecycle({ browser, fragmentLoader, dashboard });
    return runalyze;
}
