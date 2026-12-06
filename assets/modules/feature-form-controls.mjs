export function initializeFeatureFormControls($) {
    $('[data-runalyze-row-move]').off('click.runalyzeFeature').on('click.runalyzeFeature', function (event) {
        event.preventDefault();
        const row = $(this).closest('tr');
        const direction = this.dataset.runalyzeRowMove;
        const neighbor = direction === 'up' ? row.prev('tr') : row.next('tr');
        const position = row.find('[data-runalyze-row-position]');
        const neighborPosition = neighbor.find('[data-runalyze-row-position]');
        if (!position.length || !neighborPosition.length || !['up', 'down'].includes(direction)) {
            return;
        }

        const currentValue = position.val();
        position.val(neighborPosition.val());
        neighborPosition.val(currentValue);
        row.add(neighbor).toggleClass('swapped');
        if (direction === 'up') {
            neighbor.before(row);
        } else {
            neighbor.after(row);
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
        types.trigger('chosen:updated');
    }

    $('select[data-runalyze-type-target]').off('change.runalyzeFeature')
        .on('change.runalyzeFeature', function () {
            updateActivityTypes(this);
        }).each(function () {
            updateActivityTypes(this);
        });
}
