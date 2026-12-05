import { createFeatureNavigation } from './feature-navigation.mjs';
import { createFeatureForms } from './feature-forms.mjs';
import { createFeatureWidgets } from './feature-widgets.mjs';

export function createFeature(dependencies) {
    const navigation = createFeatureNavigation(dependencies);
    const forms = createFeatureForms(dependencies);
    const widgets = createFeatureWidgets(dependencies);

    return {
        init() {
            navigation.initAjaxLinks();
            widgets.initTooltips();
            navigation.initToggle();
            navigation.initToolbars();
            navigation.initChangeDiv();
            navigation.initCalendarLink();
            forms.initFormularElements();
            forms.initFormularSubmit();
            widgets.initRelativeTimes();
            widgets.initDeclarativeControls();
        },

        initToggle: navigation.initToggle,
        radialProgress: widgets.radialProgress
    };
}
