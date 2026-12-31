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
