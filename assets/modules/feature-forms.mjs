/* Derived from Runalyze Feature (c) 2014 Hannes Christiansen. */
import { pageOptions } from './options.mjs';
import { initializeSportIconPickers } from './sport-icon-picker.mjs';

let initializeMultiSelects;
let loadingSelects;

export function createFeatureForms({ runalyze, browser, fragmentLoader }) {

    function initFormularElements() {
        if (initializeMultiSelects) {
            initializeMultiSelects(browser.document, pageOptions.text);
        } else if (!loadingSelects && browser.document.querySelector('select[data-runalyze-multi-select]')) {
            loadingSelects = import('./multi-select.mjs').then(module => {
                initializeMultiSelects = module.initializeMultiSelects;
                initializeMultiSelects(browser.document, pageOptions.text);
            }).catch(error => browser.console.error(error));
        }

        initializeSportIconPickers(browser.document);
        for (const label of browser.document.querySelectorAll('form label')) {
            if (label.offsetWidth < label.scrollWidth) {
                label.setAttribute('data-runalyze-tooltip', '');
                label.title = label.textContent.trim();
            }
        }
    }

    const document = browser.document;
    let initialized = false;

    function handleSearchAction(event) {
        const element = event.target.closest('#searchResult .submenu [data-action]');
        const form = document.getElementById('search');
        if (!element || !form || event.defaultPrevented) {
            return;
        }

        event.preventDefault();
        const { activityid: id, action } = element.dataset;
        const refresh = () => {
            if (form.isConnected) {
                form.requestSubmit();
            }
        };

        if (action === 'delete') {
            runalyze.Training.deleteActivity(id, element.dataset.confirm, {
                success: refresh
            });
        } else if (action === 'privacy') {
            runalyze.Training.changePrivacyOfActivity(id, { success: refresh });
        }
    }

    function formValues(form) {
        const data = [];
        for (const [name, value] of new FormData(form)) {
            // File uploads have their own transport. Retain the fragment form's
            // existing URL-encoded string fields and CRLF line endings.
            if (typeof value === 'string') {
                data.push({ name, value: value.replace(/\r?\n/g, '\r\n') });
            }
        }
        return data;
    }

    function handleSubmit(event) {
        const form = event.target;
        if (event.defaultPrevented || !form.matches('form')) {
            return;
        }

        const container = form.closest('#multi-editor-form');
        if (!container || !form.matches('#activity[data-activity-form]')) {
            if (form.hasAttribute('data-confirm') && !browser.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
            return;
        }

        event.preventDefault();
        if (form.dataset.confirm && !browser.confirm(form.dataset.confirm)) {
            return;
        }

        const data = formValues(form);
        data.push({ name: 'submit', value: 'submit' });
        void fragmentLoader.load([container], form.getAttribute('action'), data);
    }

    function initFormularSubmit() {
        if (!initialized) {
            document.addEventListener('click', handleSearchAction);
            document.addEventListener('submit', handleSubmit);
            initialized = true;
        }
    }

    return { initFormularElements, initFormularSubmit };
}
