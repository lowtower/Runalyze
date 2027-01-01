export function setFieldsetExpanded(fieldset, expanded) {
    fieldset.classList.toggle('collapsed', !expanded);
    fieldset.querySelector(':scope > legend > button[aria-expanded]')?.setAttribute('aria-expanded', String(expanded));
}

export function registerFieldsetControls(root, savePreference) {
    root.addEventListener('click', event => {
        const legend = event.target instanceof Element
            ? event.target.closest('fieldset > legend[data-runalyze-fieldset-toggle]')
            : null;
        const fieldset = legend?.parentElement;
        if (!fieldset?.matches('fieldset')) {
            return;
        }

        event.preventDefault();
        if (legend.hasAttribute('data-runalyze-fieldset-exclusive')) {
            for (const sibling of fieldset.parentElement.children) {
                if (sibling !== fieldset && sibling.matches('fieldset')) {
                    setFieldsetExpanded(sibling, false);
                }
            }
            setFieldsetExpanded(fieldset, true);
        } else {
            setFieldsetExpanded(fieldset, fieldset.classList.contains('collapsed'));
        }

        const key = legend.dataset.runalyzeFieldsetToggle;
        if (key) {
            savePreference(key, !fieldset.classList.contains('collapsed'));
        }
    });
}
