const initialized = new WeakMap();
const selector = 'select[data-runalyze-sport-icon]';
const iconClass = /^icons8-[A-Za-z0-9-]+$/;

function iconLabel(option) {
    return option.label.replace(/^icons8-/, '').replace(/-/g, ' ');
}

function createIcon(document, value) {
    const icon = document.createElement('i');
    icon.setAttribute('aria-hidden', 'true');
    if (iconClass.test(value)) {
        icon.className = value;
    }
    return icon;
}

function initialize(select) {
    if (select.multiple || select.disabled || !select.labels?.length) {
        return;
    }

    const options = Array.from(select.options);
    if (!options.length || options.some(option => !iconClass.test(option.value))) {
        return;
    }

    const existing = initialized.get(select);
    if (existing) {
        existing();
        return;
    }

    // Both classic and module entry points may load this initializer.
    if (select.nextElementSibling?.matches('details[data-runalyze-sport-icon-picker]')) {
        return;
    }

    const document = select.ownerDocument;
    const details = document.createElement('details');
    details.className = 'w-full';
    details.setAttribute('data-runalyze-sport-icon-picker', '');

    const summary = document.createElement('summary');
    const preview = createIcon(document, select.value);
    const description = document.createElement('span');
    summary.className = 'd-select d-select-sm flex w-full cursor-pointer items-center gap-2 border-outline text-[0.8125rem] pointer-coarse:min-h-11 pointer-coarse:text-base';
    summary.append(preview, description);

    const choices = document.createElement('div');
    choices.className = 'grid grid-cols-[repeat(auto-fill,minmax(2.75rem,1fr))] gap-1 pt-1';
    details.append(summary, choices);

    const buttons = options.map(option => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'd-btn d-btn-ghost d-btn-sm h-11 text-xl aria-pressed:bg-primary aria-pressed:text-primary-content';
        button.title = iconLabel(option);
        button.setAttribute('aria-label', iconLabel(option));
        button.append(createIcon(document, option.value));
        button.addEventListener('click', () => {
            if (select.matches(':disabled') || option.matches(':disabled')) {
                return;
            }

            if (select.value !== option.value) {
                select.value = option.value;
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }

            details.open = false;
            summary.focus();
        });
        choices.append(button);
        return [option, button];
    });

    const synchronize = () => {
        const selected = select.selectedOptions[0];
        const label = Array.from(select.labels, element => element.textContent.trim()).join(' ');
        preview.className = selected && iconClass.test(selected.value) ? selected.value : '';
        description.textContent = selected ? iconLabel(selected) : '';
        summary.setAttribute('aria-label', label + (selected ? ': ' + iconLabel(selected) : ''));
        for (const [option, button] of buttons) {
            button.disabled = select.matches(':disabled') || option.matches(':disabled');
            button.setAttribute('aria-pressed', String(option.selected));
        }
    };

    details.addEventListener('keydown', event => {
        if (event.key === 'Escape' && details.open) {
            event.preventDefault();
            details.open = false;
            summary.focus();
        }
    });
    details.addEventListener('toggle', synchronize);
    select.addEventListener('change', synchronize);
    select.after(details);
    select.hidden = true;
    initialized.set(select, synchronize);
    synchronize();
}

export function initializeSportIconPickers(document) {
    document.querySelectorAll(selector).forEach(initialize);
}
