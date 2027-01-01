/* Derived from Runalyze Feature (c) 2014 Hannes Christiansen. */
import { refreshMultiSelect } from './multi-select-refresh.mjs';

const initializedDocuments = new WeakSet();
const typeSelector = 'select[data-runalyze-type-target]';
const visibilitySelector = 'input[type=checkbox][data-runalyze-visibility-target]';

function toggleImportSelection(target) {
    if (target.closest('input, label, button, a, select, textarea')) {
        return;
    }

    const cell = target.closest('td');
    const row = cell?.parentElement;
    if (!row?.matches('tbody > tr') || !cell.closest('table')?.matches('[data-runalyze-multi-import]')) {
        return;
    }

    row.querySelector('input[type="checkbox"]:not(:disabled)')?.click();
}

function selectSearchPage(button) {
    const page = Number(button.dataset.runalyzeSearchPage);
    const form = button.closest('#ajax')?.querySelector('form#search.ajax');
    const inputs = form?.querySelectorAll('input[name="page"]');
    if (!Number.isSafeInteger(page) || page < 1 || inputs?.length !== 1) {
        return;
    }

    inputs[0].value = page;
    form.requestSubmit();
}

function moveRow(button) {
    const direction = button.dataset.runalyzeRowMove;
    if (!['up', 'down'].includes(direction)) {
        return;
    }

    const row = button.closest('tr, li');
    const neighbor = direction === 'up' ? row?.previousElementSibling : row?.nextElementSibling;
    const position = row?.querySelector('[data-runalyze-row-position]');
    const neighborPosition = neighbor?.querySelector('[data-runalyze-row-position]');
    if (!position || !neighborPosition) {
        return;
    }

    [position.value, neighborPosition.value] = [neighborPosition.value, position.value];
    // Move the neighbor rather than the focused row.
    if (direction === 'up') {
        row.after(neighbor);
    } else {
        row.before(neighbor);
    }
}

function selectAllOrNone(button) {
    const { runalyzeSelectAll, runalyzeSelectNone } = button.dataset;
    const select = button.ownerDocument.getElementById(runalyzeSelectAll ?? runalyzeSelectNone);
    if (!select?.matches('select[multiple]:not(:disabled)')) {
        return;
    }

    for (const option of select.options) {
        option.selected = runalyzeSelectAll !== undefined && !option.matches(':disabled');
    }
    refreshMultiSelect(select);
    select.dispatchEvent(new Event('change', { bubbles: true }));
}

function updateRange(select) {
    const range = select.value.split('/');
    if (range.length !== 2) {
        return;
    }

    for (const [selector, value] of [[select.dataset.runalyzeRangeFrom, range[0]], [select.dataset.runalyzeRangeTo, range[1]]]) {
        for (const input of select.ownerDocument.querySelectorAll(selector)) {
            input.value = value;
        }
    }
}

function updateActivityTypes(sportSelect) {
    const selectedSports = new Set([...sportSelect.selectedOptions].map(option => option.dataset.id));
    const types = sportSelect.ownerDocument.querySelector(sportSelect.dataset.runalyzeTypeTarget);
    if (!types) {
        return;
    }

    for (const option of types.options) {
        option.disabled = !selectedSports.has(option.dataset.sportid);
        if (option.disabled) {
            option.selected = false;
        }
    }
    refreshMultiSelect(types);
}

function updateVisibility(checkbox) {
    for (const target of checkbox.ownerDocument.querySelectorAll(checkbox.dataset.runalyzeVisibilityTarget)) {
        target.hidden = !checkbox.checked;
    }
}

function registerControls(document) {
    if (initializedDocuments.has(document)) {
        return;
    }
    initializedDocuments.add(document);

    document.addEventListener('click', event => {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const move = target.closest('[data-runalyze-row-move]');
        const allOrNone = target.closest('[data-runalyze-select-all], [data-runalyze-select-none]');
        const page = target.closest('#ajax #searchResult [data-runalyze-search-page]');
        if (move) {
            event.preventDefault();
            moveRow(move);
        } else if (allOrNone) {
            selectAllOrNone(allOrNone);
        } else if (page) {
            selectSearchPage(page);
        } else {
            toggleImportSelection(target);
        }
    });

    document.addEventListener('change', event => {
        const target = event.target;
        if (target.matches?.('select[data-runalyze-range-from][data-runalyze-range-to]')) {
            updateRange(target);
        }
        if (target.matches?.(typeSelector)) {
            updateActivityTypes(target);
        }
        if (target.matches?.(visibilitySelector)) {
            updateVisibility(target);
        }
    });
}

export function initializeFeatureFormControls(document) {
    registerControls(document);
    for (const select of document.querySelectorAll(typeSelector)) {
        updateActivityTypes(select);
    }
    for (const checkbox of document.querySelectorAll(visibilitySelector)) {
        updateVisibility(checkbox);
    }
}
