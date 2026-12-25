/* Derived from Runalyze Feature (c) 2014 Hannes Christiansen. */
import { installTooltips } from './tooltips.mjs';

export function radialProgress(element, scoreInPercent, scoreAsValue) {
    element.find('.inset').text(scoreAsValue.toFixed(1));

    const transformStyles = ['-webkit-transform', '-ms-transform', 'transform'];
    const mask = element.find('.fill, .mask.full');
    const fix = element.find('.fill.fix');

    for (const style of transformStyles) {
        mask.css(style, 'rotate(' + (scoreInPercent * 180) + 'deg)');
        fix.css(style, 'rotate(' + (scoreInPercent * 360) + 'deg)');
    }
}

export function createFeatureWidgets({ $, browser }) {
    function initTooltips() {
        installTooltips(browser.document).reset();
    }

    function initRelativeTimes() {
        $('time.timeago').timeago();
    }

    function updateCheckboxTargets(checkbox) {
        const { runalyzeVisibilityTarget, runalyzeDisabledTarget } = checkbox.dataset;
        if (runalyzeVisibilityTarget) {
            $(runalyzeVisibilityTarget).toggle(checkbox.checked);
        }
        if (runalyzeDisabledTarget) {
            $(runalyzeDisabledTarget).toggleClass('disabled', !checkbox.checked);
        }
    }

    function initDeclarativeControls() {
        $('[data-runalyze-toggle-class][data-runalyze-toggle-target]')
            .off('click.runalyzeFeature').on('click.runalyzeFeature', function () {
                $(this.dataset.runalyzeToggleTarget).toggleClass(this.dataset.runalyzeToggleClass);
            });

        $('input[type=checkbox][data-runalyze-visibility-target], input[type=checkbox][data-runalyze-disabled-target]')
            .off('change.runalyzeFeature').on('change.runalyzeFeature', function () {
                updateCheckboxTargets(this);
            }).each(function () {
                updateCheckboxTargets(this);
            });
    }

    return { initTooltips, initRelativeTimes, radialProgress, initDeclarativeControls };
}
