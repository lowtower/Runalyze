import { formatTooltipContent } from './tooltip-content.mjs';

const selector = '[data-runalyze-tooltip]';
const controllers = new WeakMap();
const tooltipId = 'runalyze-tooltip';
const tokens = value => value?.split(/\s+/).filter(Boolean) ?? [];
const clamp = (value, min, max) => Math.max(min, Math.min(value, max));

function createTooltips(document) {
    const window = document.defaultView;
    const findTrigger = target => target?.closest?.(selector);
    let active;
    let tip;
    let title;
    let dismissedByEscape = false;

    const observer = new window.MutationObserver(() => {
        if (active && !active.isConnected) {
            hide();
        }
    });

    function hide() {
        if (!active) {
            return;
        }

        observer.disconnect();
        const descriptions = tokens(active.getAttribute('aria-describedby')).filter(id => id !== tooltipId);
        if (descriptions.length) {
            active.setAttribute('aria-describedby', descriptions.join(' '));
        } else {
            active.removeAttribute('aria-describedby');
        }
        if (!active.hasAttribute('title')) {
            active.setAttribute('title', title);
        }

        tip.remove();
        active = tip = title = undefined;
    }

    // The tooltip is outside scrolling cells. CSS-only tooltips would be clipped by their containers.
    function position() {
        if (!active) {
            return;
        }

        const anchor = active.getBoundingClientRect();
        const { clientWidth: width, clientHeight: height } = document.documentElement;
        const inset = 4;
        if (!active.isConnected || anchor.bottom < 0 || anchor.top > height || anchor.right < 0 || anchor.left > width) {
            hide();
            return;
        }

        tip.style.left = tip.style.top = '0px';
        const box = tip.getBoundingClientRect();
        const centerX = anchor.left + (anchor.width - box.width) / 2;
        const centerY = anchor.top + (anchor.height - box.height) / 2;
        let x = centerX;
        let y = anchor.top - box.height;

        if (active.classList.contains('atLeft') && anchor.left >= box.width + inset) {
            x = anchor.left - box.width;
            y = centerY;
        } else if (active.classList.contains('atRight') && width - anchor.right >= box.width + inset) {
            x = anchor.right;
            y = centerY;
        } else if (y < inset && height - anchor.bottom > anchor.top) {
            y = anchor.bottom;
        }

        tip.style.left = (clamp(x, inset, width - box.width - inset) - box.left) + 'px';
        tip.style.top = (clamp(y, inset, height - box.height - inset) - box.top) + 'px';
    }

    function show(trigger) {
        if (active === trigger) {
            return;
        }

        hide();
        const content = trigger?.getAttribute('title');
        if (!content?.trim()) {
            return;
        }

        active = trigger;
        title = content;
        tip = document.createElement('div');
        tip.id = tooltipId;
        tip.setAttribute('role', 'tooltip');
        tip.className = 'runalyze-tooltip';
        tip.innerHTML = formatTooltipContent(content);
        if (!trigger.hasAttribute('aria-label') && !trigger.hasAttribute('aria-labelledby')
            && !trigger.textContent.trim() && trigger.matches('a, button')) {
            trigger.setAttribute('aria-label', tip.textContent);
        }
        trigger.removeAttribute('title');
        trigger.setAttribute('aria-describedby', [...tokens(trigger.getAttribute('aria-describedby')), tooltipId].join(' '));

        (trigger.closest('dialog[open]') ?? document.body).append(tip);
        position();
        if (active) {
            observer.observe(document.body, { childList: true, subtree: true });
            if (document.fonts.status === 'loading') {
                document.fonts.ready.then(position);
            }
        }
    }

    const contains = target => active?.contains(target) || tip?.contains(target);
    document.addEventListener('mouseover', event => {
        const trigger = findTrigger(event.target);
        if (trigger) {
            show(trigger);
        }
    });
    document.addEventListener('mouseout', event => {
        if (contains(event.target) && !contains(event.relatedTarget) && !active.contains(document.activeElement)) {
            hide();
        }
    });
    document.addEventListener('focusin', event => show(findTrigger(event.target)));
    document.addEventListener('focusout', event => {
        if (contains(event.target) && !contains(event.relatedTarget)) {
            hide();
        }
    });
    // On touchscreens a tap on non-interactive content may not produce a click.
    document.addEventListener('pointerdown', event => {
        if (!contains(event.target)) {
            hide();
        }
    }, true);
    document.addEventListener('click', event => {
        const trigger = findTrigger(event.target);
        if (trigger) {
            show(trigger);
        } else if (!contains(event.target)) {
            hide();
        }
    }, true);

    window.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !event.repeat) {
            dismissedByEscape = !!active;
            hide();
            if (dismissedByEscape) {
                event.preventDefault();
                event.stopPropagation();
            }
        }
    }, true);
    window.addEventListener('keyup', event => {
        if (event.key === 'Escape' && dismissedByEscape) {
            dismissedByEscape = false;
            event.stopPropagation();
        }
    }, true);

    window.addEventListener('resize', position);
    document.addEventListener('scroll', event => {
        if (!tip?.contains(event.target)) {
            position();
        }
    }, true);

    return { reset: hide };
}

export function installTooltips(document) {
    if (!controllers.has(document)) {
        controllers.set(document, createTooltips(document));
    }

    return controllers.get(document);
}
