export function createSport({ $, document }) {
    const initialized = new WeakSet();

    function initialize(root) {
        if (initialized.has(root)) {
            return;
        }

        const form = $(root);
        const zonebounds = form.find('#hrZoneBounds');
        const prototype = zonebounds.find('.bound-prototype');
        const input = prototype.find('input');
        const templateId = input.attr('id');
        const templateName = input.attr('name');
        const bounds = zonebounds.find('.bounds');

        if (prototype.length && templateId && templateName && bounds.length) {
            const template = $('<li>').append(prototype.contents().clone());
            prototype.remove();

            const reindex = () => {
                bounds.children('li').each(function (index) {
                    $(this).find('.zonebound-bpm input')
                        .attr('id', templateId.replace(/__name__/g, index))
                        .attr('name', templateName.replace(/__name__/g, index));
                });
            };

            zonebounds.on('click.runalyzeSport', '.zonebound-add', () => {
                bounds.append(template.clone());
                reindex();
            }).on('click.runalyzeSport', '.zonebound-copy', function () {
                const row = $(this).closest('li');
                row.clone().insertAfter(row);
                reindex();
            }).on('click.runalyzeSport', '.zonebound-remove', function () {
                $(this).closest('li').remove();
                reindex();
            });

            reindex();
        }

        const distances = form.find('#sport_distances');
        const updateSpeedVisibility = () => {
            form.find('#sport_speed').parent().toggleClass('hide', !distances.is(':checked'));
        };
        if (distances.length) {
            distances.on('change.runalyzeSport', updateSpeedVisibility);
            updateSpeedVisibility();
        }

        initialized.add(root);
    }

    return {
        init(element = document) {
            const selection = $(element);
            selection.filter('#SportForm').add(selection.find('#SportForm')).each(function () {
                initialize(this);
            });
        }
    };
}
