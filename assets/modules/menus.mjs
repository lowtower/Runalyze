const selector = 'details[data-runalyze-menu]';
const openMenus = () => document.querySelectorAll(selector + '[open]');
const summary = menu => menu.querySelector(':scope > summary');
const content = menu => menu.querySelector(':scope > [data-runalyze-menu-content]');

function close(menu, restoreFocus = false) {
    menu.open = false;

    if (restoreFocus) {
        summary(menu).focus({ preventScroll: true });
    }
}

// Fixed positioning keeps the opened menu outside scrolling table cells.
// Without the enhancement the details element and its links still work.
function position(menu) {
    const trigger = summary(menu);
    const list = content(menu);
    const anchor = trigger.getBoundingClientRect();
    const { clientWidth: width, clientHeight: height } = document.documentElement;
    const inset = 8;

    if (anchor.bottom < 0 || anchor.top > height || anchor.right < 0 || anchor.left > width) {
        close(menu);
        return;
    }

    list.dataset.positioned = '';
    list.style.maxHeight = '';
    list.style.top = '0px';
    list.style.left = '0px';

    const box = list.getBoundingClientRect();
    const above = Math.max(0, anchor.top - inset);
    const below = Math.max(0, height - anchor.bottom - inset);
    const opensAbove = box.height > below && above > below;
    list.style.maxHeight = (opensAbove ? above : below) + 'px';

    const left = Math.max(inset, Math.min(anchor.right - box.width, width - box.width - inset));
    const top = opensAbove ? anchor.top - list.getBoundingClientRect().height : anchor.bottom;
    list.style.left = (left - box.left) + 'px';
    list.style.top = (top - box.top) + 'px';
}

document.addEventListener('toggle', event => {
    const menu = event.target;
    if (!menu.matches?.(selector)) {
        return;
    }

    if (menu.open) {
        for (const other of openMenus()) {
            if (other !== menu) {
                close(other);
            }
        }
        position(menu);
    } else {
        const list = content(menu);
        delete list.dataset.positioned;
        list.style.removeProperty('max-height');
        list.style.removeProperty('top');
        list.style.removeProperty('left');
    }
}, true);

document.addEventListener('click', event => {
    const target = event.target;
    for (const menu of openMenus()) {
        if (!menu.contains(target)) {
            close(menu);
        } else if (target.closest('a[href], button')?.closest('[data-runalyze-menu-content]') === content(menu)) {
            close(menu, true);
        }
    }
}, true);

document.addEventListener('focusin', event => {
    for (const menu of openMenus()) {
        if (!menu.contains(event.target)) {
            close(menu);
        }
    }
});

// Keep the previous arrow-key navigation in addition to the native Tab sequence.
document.addEventListener('keydown', event => {
    if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
        return;
    }

    const menu = event.target.closest?.(selector);
    if (!menu) {
        return;
    }

    const trigger = summary(menu);
    const list = content(menu);
    const target = event.target;
    if (target !== trigger && !target.matches('a[href], button')) {
        return;
    }

    if (!menu.open) {
        menu.open = true;
        position(menu);
    }

    const items = [...list.querySelectorAll('a[href], button:not(:disabled)')]
        .filter(item => item.getClientRects().length > 0 && !item.closest('[hidden]'));
    if (items.length === 0) {
        return;
    }

    const index = items.indexOf(target);
    const down = event.key === 'ArrowDown';
    const next = index === -1
        ? (down ? 0 : items.length - 1)
        : Math.max(0, Math.min(items.length - 1, index + (down ? 1 : -1)));

    event.preventDefault();
    items[next].focus();
});

let escaped = false;
window.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !event.repeat) {
        escaped = false;
        for (const menu of openMenus()) {
            close(menu, menu.contains(document.activeElement));
            escaped = true;
        }

        if (escaped) {
            event.preventDefault();
            event.stopPropagation();
        }
    }
}, true);

window.addEventListener('keyup', event => {
    if (event.key === 'Escape' && escaped) {
        escaped = false;
        event.stopPropagation();
    }
}, true);

window.addEventListener('resize', () => openMenus().forEach(position));
document.addEventListener('scroll', event => {
    for (const menu of openMenus()) {
        if (!content(menu).contains(event.target)) {
            position(menu);
        }
    }
}, true);
