import TomSelect from 'tom-select/base';
import removeButton from 'tom-select/dist/esm/plugins/remove_button/plugin.js';

TomSelect.define('remove_button', removeButton);

const instances = new Set();

/**
 * Has to be called after the options of a select element or their selection were changed by a script.
 */
export function refreshMultiSelect(select) {
    if (!select?.tomselect) {
        return;
    }

    // Tom Select only adds missing options, it does not update their state.
    select.tomselect.clearOptions(() => false);
    select.tomselect.sync();
}

export function initializeMultiSelects(document, text) {
    for (const instance of instances) {
        if (!instance.input.isConnected) {
            instance.destroy();
            instances.delete(instance);
        }
    }

    for (const select of document.querySelectorAll('select[data-runalyze-multi-select]')) {
        if (select.tomselect) {
            continue;
        }

        const canCreate = select.dataset.runalyzeMultiSelect === 'create';
        instances.add(new TomSelect(select, {
            create: canCreate,
            maxOptions: null,
            placeholder: select.dataset.placeholder || text('selectOptions'),
            hidePlaceholder: true,
            plugins: { remove_button: { title: text('remove') } },
            render: {
                option_create: ({ input }, escape) => `<div class="create" role="option">${escape(text('addTag'))}: <strong>${escape(input)}</strong></div>`,
                no_results: canCreate ? null : ({ input }, escape) => `<div class="no-results">${escape(text('noResults'))}: <strong>${escape(input)}</strong></div>`
            }
        }));
        // The label now belongs to the new field, the select only keeps the values.
        select.ariaHidden = 'true';
    }
}
