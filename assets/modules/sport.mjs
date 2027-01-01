const initialized = new WeakSet();

function initializeZones(zonebounds) {
    const prototype = zonebounds.querySelector('template.bound-prototype');
    const bounds = zonebounds.querySelector('.bounds');
    if (!prototype || !bounds) {
        return;
    }

    const templateInputs = [...prototype.content.querySelectorAll('input')];

    const reindex = () => {
        for (const [index, row] of [...bounds.children].entries()) {
            for (const [position, input] of [...row.querySelectorAll('input')].entries()) {
                const template = templateInputs[position];
                const previousId = input.id;
                input.id = template.id.replaceAll('__name__', index);
                input.name = template.name.replaceAll('__name__', index);
                for (const label of row.querySelectorAll('label')) {
                    if (label.htmlFor === previousId) {
                        label.htmlFor = input.id;
                    }
                }
            }
        }
    };

    zonebounds.addEventListener('click', event => {
        const button = event.target instanceof Element
            ? event.target.closest('.zonebound-add, .zonebound-copy, .zonebound-remove')
            : null;
        if (!button || button.closest('.zonebounds') !== zonebounds) {
            return;
        }

        if (button.classList.contains('zonebound-add')) {
            const row = zonebounds.ownerDocument.createElement('li');
            row.append(prototype.content.cloneNode(true));
            bounds.append(row);
        } else {
            const row = button.closest('li');
            if (row?.parentElement !== bounds) {
                return;
            }

            if (button.classList.contains('zonebound-copy')) {
                row.after(row.cloneNode(true));
            } else {
                row.remove();
            }
        }

        reindex();
    });

    reindex();
}

function initialize(form) {
    if (initialized.has(form)) {
        return;
    }
    initialized.add(form);

    for (const zonebounds of form.querySelectorAll('.zonebounds')) {
        initializeZones(zonebounds);
    }

    const distances = form.querySelector('#sport_distances');
    const speed = form.querySelector('#sport_speed');
    if (distances && speed) {
        const updateSpeedVisibility = () => {
            speed.parentElement.hidden = !distances.checked;
        };
        distances.addEventListener('change', updateSpeedVisibility);
        updateSpeedVisibility();
    }
}

export function initializeSportForms(root = document) {
    if (root.matches?.('#SportForm')) {
        initialize(root);
    }

    for (const form of root.querySelectorAll('#SportForm')) {
        initialize(form);
    }
}
