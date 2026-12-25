import Tooltip from 'bootstrap/js/dist/tooltip.js';
import { formatTooltipContent } from './tooltip-content.mjs';

const controllers = new WeakMap();

function placement(tip, trigger) {
    if (trigger.classList.contains('atLeft')) {
        return 'left';
    }

    return trigger.classList.contains('atRight') ? 'right' : 'top';
}

function createTooltips(document) {
    const triggers = new Set();
    let dismissedByEscape = false;

    new Tooltip(document.body, {
        selector: '[rel~="tooltip"]',
        // Bootstrap moves the title to this attribute, so that browsers do not show it as well.
        title: trigger => formatTooltipContent(trigger.getAttribute('data-bs-original-title') ?? ''),
        html: true,
        // The list also applies to the tooltip template, which consists of div elements.
        allowList: { div: ['class', 'role'], em: [], strong: [], b: [], i: [], br: [] },
        animation: false,
        offset: [0, 2],
        placement
    });

    document.addEventListener('inserted.bs.tooltip', event => triggers.add(event.target));

    // Bootstrap keeps an instance for each trigger, also after AJAX replaced the trigger.
    function reset() {
        for (const trigger of triggers) {
            const tooltip = Tooltip.getInstance(trigger);
            tooltip?.hide();
            tooltip?.dispose();
        }
        triggers.clear();
    }

    // Bootstrap tooltips ignore Escape. The first Escape only hides the tooltip, the overlay closes on keyup.
    const window = document.defaultView;
    window.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !event.repeat) {
            dismissedByEscape = document.querySelector('body > .tooltip.show') !== null;
            triggers.forEach(trigger => Tooltip.getInstance(trigger)?.hide());
        }
    }, true);
    window.addEventListener('keyup', event => {
        if (event.key === 'Escape' && dismissedByEscape) {
            dismissedByEscape = false;
            event.stopPropagation();
        }
    }, true);

    return { reset };
}

export function installTooltips(document) {
    if (!controllers.has(document)) {
        controllers.set(document, createTooltips(document));
    }

    return controllers.get(document);
}
