export function setFieldsetExpanded(fieldset, expanded) {
    fieldset.classList.toggle('collapsed', !expanded);
    fieldset.querySelector(':scope > legend > button[aria-expanded]')?.setAttribute('aria-expanded', String(expanded));
}

export function initializeFieldsetControls({ $, runalyze, browser }) {
    const selector = 'fieldset > legend[data-runalyze-fieldset-toggle]';
    $(browser.document).off('click.runalyzeFieldset', selector).on('click.runalyzeFieldset', selector, function (event) {
        const fieldset = this.parentElement;
        if (!fieldset?.matches('fieldset')) {
            return;
        }

        event.preventDefault();
        if (this.hasAttribute('data-runalyze-fieldset-exclusive')) {
            for (const sibling of fieldset.parentElement.children) {
                if (sibling !== fieldset && sibling.matches('fieldset')) {
                    setFieldsetExpanded(sibling, false);
                }
            }
            setFieldsetExpanded(fieldset, true);
        } else {
            setFieldsetExpanded(fieldset, fieldset.classList.contains('collapsed'));
        }

        const key = this.dataset.runalyzeFieldsetToggle;
        if (key) {
            runalyze.Config.setActivityFormLegend(key, !fieldset.classList.contains('collapsed'));
        }
    });
}
