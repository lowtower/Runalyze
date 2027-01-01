/* Derived from Runalyze Feature (c) 2014 Hannes Christiansen. */
import { initializeSportIconPickers } from './sport-icon-picker.mjs';

let initializeMultiSelects;
let loadingSelects;

export function createFeatureForms({ $, runalyze, browser, fragmentLoader }) {

    function initFormularElements() {
        if (initializeMultiSelects) {
            initializeMultiSelects(browser.document, runalyze.Options.text);
        } else if (!loadingSelects && browser.document.querySelector('select[data-runalyze-multi-select]')) {
            loadingSelects = import('./multi-select.mjs').then(module => {
                initializeMultiSelects = module.initializeMultiSelects;
                initializeMultiSelects(browser.document, runalyze.Options.text);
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
                success() {
                    if (form.classList.contains('ajax')) {
                        element.closest('[data-activity-result]')?.remove();
                    } else {
                        refresh();
                    }
                }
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

        if (!form.classList.contains('ajax')) {
            if (form.hasAttribute('data-confirm') && !browser.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
            return;
        }

        // Fragment forms are confined to the legacy overlay or the native multi-editor.
        const container = form.parentElement?.closest('#ajax, #multi-editor-form');
        if (!container) {
            return;
        }

        event.preventDefault();
        if (form.querySelector(':scope > button[type="submit"].debug, :scope > button:not([type]).debug, :scope > input[type="submit"].debug')) {
            browser.alert(new URLSearchParams(formValues(form).map(({ name, value }) => [name, value])).toString());
            return;
        }

        if (form.dataset.confirm && !browser.confirm(form.dataset.confirm)) {
            return;
        }

        const data = formValues(form);
        const formID = form.getAttribute('id');
        const noreload = form.classList.contains('no-automatic-reload');
        const url = form.getAttribute('action');
        data.push({ name: 'submit', value: 'submit' });

        if (formID === 'search' && !form.querySelector('input[name="send-to-multi-editor"]:checked')) {
            const result = document.getElementById('searchResult');
            if (result) {
                void fragmentLoader.load([result], url + '?pager=true', data);
            }
            return;
        }

        void fragmentLoader.load([document.getElementById('pluginTool') || container], url, data, {
            success() {
                $('#submit-info').fadeIn().delay(4000).fadeOut();

                if (formID !== 'search' && formID !== 'tcxUpload' && !noreload) {
                    runalyze.reloadContent();
                }
            }
        });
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
