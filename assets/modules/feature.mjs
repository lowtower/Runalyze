import { createFeatureNavigation } from './feature-navigation.mjs';
import { createFeatureForms } from './feature-forms.mjs';
import { createFeatureWidgets } from './feature-widgets.mjs';
import { initializeFeatureFormControls } from './feature-form-controls.mjs';
import { initializeActivityUploads } from './activity-upload.mjs';
import { initializeBackupUploads } from './backup-upload.mjs';
import { initializeFieldsetControls } from './fieldset-controls.mjs';

export function createFeature(dependencies) {
    const navigation = createFeatureNavigation(dependencies);
    const forms = createFeatureForms(dependencies);
    const widgets = createFeatureWidgets(dependencies);

    return {
        init() {
            navigation.initAjaxLinks();
            navigation.initPostButtons();
            widgets.initTooltips();
            navigation.initToggle();
            navigation.initToolbars();
            navigation.initChangeDiv();
            navigation.initCalendarLink();
            forms.initFormularElements();
            initializeFeatureFormControls(dependencies.$);
            initializeFieldsetControls(dependencies);
            initializeActivityUploads(dependencies);
            initializeBackupUploads(dependencies);
            forms.initFormularSubmit();
            widgets.initRelativeTimes();
            widgets.initDeclarativeControls();
        },

        initToggle: navigation.initToggle,
        radialProgress: widgets.radialProgress
    };
}
