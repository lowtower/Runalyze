import { createFeatureNavigation } from './feature-navigation.mjs';
import { createFeatureForms } from './feature-forms.mjs';
import { installTooltips } from './tooltips.mjs';
import { initializeFeatureFormControls } from './feature-form-controls.mjs';
import { initializeActivityUploads } from './activity-upload.mjs';
import { initializeBackupUploads } from './backup-upload.mjs';

export function createFeature(dependencies) {
    const navigation = createFeatureNavigation(dependencies);
    const forms = createFeatureForms(dependencies);

    return {
        init() {
            navigation.init();
            installTooltips(dependencies.browser.document).reset();
            forms.initFormularElements();
            initializeFeatureFormControls(dependencies.browser.document);
            initializeActivityUploads(dependencies);
            initializeBackupUploads(dependencies);
            forms.initFormularSubmit();
        }
    };
}
