/* Derived from Runalyze Feature (c) 2014 Hannes Christiansen. */
import { installTooltips } from './tooltips.mjs';

export function createFeatureWidgets({ $, browser }) {
    function initTooltips() {
        installTooltips(browser.document).reset();
    }

    function updateCheckboxTargets(checkbox) {
        $(checkbox.dataset.runalyzeVisibilityTarget).toggle(checkbox.checked);
    }

    function initDeclarativeControls() {
        $('input[type=checkbox][data-runalyze-visibility-target]')
            .off('change.runalyzeFeature').on('change.runalyzeFeature', function () {
                updateCheckboxTargets(this);
            }).each(function () {
                updateCheckboxTargets(this);
            });
    }

    return { initTooltips, initDeclarativeControls };
}
