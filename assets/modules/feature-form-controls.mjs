import { refreshMultiSelect } from './multi-select.mjs';

const initializedImportTables = new WeakSet();

function initializeMultiImportTables($) {
    $('table[data-runalyze-multi-import]').each(function () {
        const table = $(this);
        if (!initializedImportTables.has(this)) {
            initializedImportTables.add(this);
            table.children('tbody').children('tr:not(.possible-duplicate)')
                .find('input[type="checkbox"]:not(:disabled)').prop('checked', true);
        }

        table.off('click.runalyzeMultiImport', 'td').on('click.runalyzeMultiImport', 'td', function (event) {
            if ($(event.target).closest('input, label, button, a, select, textarea').length) {
                return;
            }

            const row = $(this).parent('tr');
            if (row.closest('table')[0] !== table[0] || !row.parent().is('tbody')) {
                return;
            }

            const checkbox = row.find('input[type="checkbox"]:not(:disabled)').first();
            checkbox.prop('checked', !checkbox.prop('checked'));
        });
    });
}

function initializeLapsForms($) {
    $('form[data-runalyze-laps-form]').each(function () {
        const form = $(this);
        const updateButtonVisibility = () => {
            const hasValues = form.find('input:text').filter(function () {
                return this.value !== '';
            }).length > 0;
            form.find('input[name="submit-calculated-laps"]').toggleClass('hide', !hasValues);
            form.find('input[name="submit-manual-laps"]').toggleClass('hide', hasValues);
        };

        form.off('change.runalyzeLaps', 'input[type="text"]')
            .on('change.runalyzeLaps', 'input[type="text"]', updateButtonVisibility);
        updateButtonVisibility();
    });
}

function initializePrognosisForms($) {
    $('form[data-runalyze-prognosis-form]').each(function () {
        const form = $(this);
        const modelSelector = 'select[name="model"]';
        const updateModelVisibility = () => {
            const model = form.find(modelSelector).val();
            form.find('.hide-on-model-change').each(function () {
                $(this).toggle(typeof model === 'string' && model !== '' && !/\s/.test(model) && this.classList.contains('only-' + model));
            });
        };

        form.off('change.runalyzePrognosis', modelSelector)
            .on('change.runalyzePrognosis', modelSelector, updateModelVisibility);
        updateModelVisibility();
    });
}

function initializeDatabaseCleanupForms($) {
    $('form[data-runalyze-database-cleanup]').each(function () {
        const form = $(this);
        const modeSelector = 'input[type="radio"][name="database_cleanup[mode]"]';
        const updateControls = () => {
            const mode = form.find(modeSelector + ':checked').val();
            form.find('.radio-content[data-radio]').each(function () {
                const active = this.dataset.radio === mode;
                $(this).toggleClass('transparent-70', !active)
                    .find('input[type="checkbox"]').prop('disabled', !active);
            });

            const hasSelection = form.find('.radio-content[data-radio] input[type="checkbox"]:enabled:checked').length > 0;
            form.find('input[type="submit"]').prop('disabled', !hasSelection)
                .toggleClass('transparent-70', !hasSelection);
        };

        form.off('change.runalyzeDatabaseCleanup')
            .on('change.runalyzeDatabaseCleanup', modeSelector + ', .radio-content[data-radio] input[type="checkbox"]', updateControls);
        updateControls();
    });
}

function initializeSearchPagination($) {
    $('#ajax #searchResult [data-runalyze-search-page]').off('click.runalyzeSearch')
        .on('click.runalyzeSearch', function () {
            const page = Number(this.dataset.runalyzeSearchPage);
            const form = $(this).closest('#ajax').find('form#search');
            const input = form.find('input[name="page"]');
            if (!Number.isSafeInteger(page) || page < 1 || input.length !== 1) {
                return;
            }

            input.val(page);
            form.trigger('submit');
        });
}

export function initializeFeatureFormControls($) {
    initializeMultiImportTables($);
    initializeSearchPagination($);
    initializeLapsForms($);
    initializePrognosisForms($);
    initializeDatabaseCleanupForms($);

    $('[data-runalyze-row-move]').off('click.runalyzeFeature').on('click.runalyzeFeature', function (event) {
        event.preventDefault();
        const row = $(this).closest('tr, li');
        const direction = this.dataset.runalyzeRowMove;
        const neighbor = direction === 'up' ? row.prev() : row.next();
        const position = row.find('[data-runalyze-row-position]');
        const neighborPosition = neighbor.find('[data-runalyze-row-position]');
        if (!position.length || !neighborPosition.length || !['up', 'down'].includes(direction)) {
            return;
        }

        const currentValue = position.val();
        position.val(neighborPosition.val());
        neighborPosition.val(currentValue);
        // The button keeps the focus, because the neighbor moves in the document instead of its own row.
        if (direction === 'up') {
            row.after(neighbor);
        } else {
            row.before(neighbor);
        }
    });

    $('select[data-runalyze-range-from][data-runalyze-range-to]')
        .off('change.runalyzeFeature').on('change.runalyzeFeature', function () {
            const range = (this.value || '').split('-');
            if (range.length !== 2) {
                return;
            }
            $(this.dataset.runalyzeRangeFrom).val(range[0]);
            $(this.dataset.runalyzeRangeTo).val(range[1]);
        });

    function updateActivityTypes(sportSelect) {
        const selectedSports = new Set($(sportSelect).find('option:selected').map(function () {
            return this.dataset.id;
        }).get());
        const types = $(sportSelect.dataset.runalyzeTypeTarget);
        types.find('option').each(function () {
            this.disabled = !selectedSports.has(this.dataset.sportid);
            if (this.disabled) {
                this.selected = false;
            }
        });
        refreshMultiSelect(types[0]);
    }

    $('select[data-runalyze-type-target]').off('change.runalyzeFeature')
        .on('change.runalyzeFeature', function () {
            updateActivityTypes(this);
        }).each(function () {
            updateActivityTypes(this);
        });
}
