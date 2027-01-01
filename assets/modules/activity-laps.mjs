export function initializeActivityLaps({ fieldset, baseId, distanceToKilometers, timeToSeconds, onSum, signal }) {
    const list = fieldset?.querySelector('.splits');
    const template = fieldset?.querySelector('template.split-prototype');

    if (!list || !template) {
        return;
    }

    const rows = () => [...list.querySelectorAll(':scope > li')];
    const fields = {
        distance: '.split-distance input',
        duration: '.split-duration input',
        intensity: '.split-intensity select'
    };

    function reIndex() {
        rows().forEach((row, index) => {
            for (const [field, selector] of Object.entries(fields)) {
                const control = row.querySelector(selector);
                const oldId = control.id;
                const id = baseId + '_splits_' + index + '_' + field;
                for (const label of row.querySelectorAll('label')) {
                    if (label.htmlFor === oldId) {
                        label.htmlFor = id;
                    }
                }
                control.id = id;
                control.name = baseId + '[splits][' + index + '][' + field + ']';
            }
        });
    }

    function add() {
        const row = template.content.firstElementChild.cloneNode(true);
        row.querySelector(fields.distance).value = '1.00';
        row.querySelector(fields.duration).value = '6:00';
        row.querySelector(fields.intensity).value = '';
        list.append(row);
        reIndex();
    }

    function copy(row) {
        const clone = row.cloneNode(true);
        for (const selector of Object.values(fields)) {
            clone.querySelector(selector).value = row.querySelector(selector).value;
        }
        row.after(clone);
        reIndex();
    }

    function setIntensity(valueAt) {
        rows().forEach((row, index) => {
            row.querySelector(fields.intensity).value = valueAt(index);
        });
    }

    fieldset.addEventListener('click', event => {
        if (event.defaultPrevented) {
            return;
        }

        const button = event.target.closest('button');
        if (!button || button.disabled) {
            return;
        }

        const row = button.closest('li');
        if (button.matches('.split-copy, .split-remove') && row?.parentElement === list) {
            if (button.matches('.split-copy')) {
                copy(row);
            } else {
                row.remove();
                reIndex();
            }
        } else if (button.matches('.add-split')) {
            add();
        } else if (button.matches('.round-splits')) {
            for (const row of rows()) {
                const distance = row.querySelector(fields.distance);
                distance.value = (Math.round(10 * distance.value) / 10).toFixed(2);
            }
        } else if (button.matches('.sum-splits')) {
            let distance = 0;
            let duration = 0;
            for (const row of rows()) {
                distance += distanceToKilometers(row.querySelector(fields.distance).value);
                duration += timeToSeconds(row.querySelector(fields.duration).value);
            }
            onSum(distance, duration);
        } else if (button.matches('.active-splits')) {
            setIntensity(() => '');
        } else if (button.matches('.rest-splits')) {
            setIntensity(() => 'R');
        } else if (button.matches('.alternate-splits-active')) {
            setIntensity(index => index % 2 === 0 ? '' : 'R');
        } else if (button.matches('.alternate-splits-rest')) {
            setIntensity(index => index % 2 === 0 ? 'R' : '');
        }
    }, { signal });
}
