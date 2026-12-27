export function createSport({ $, document }) {
    const initialized = new WeakSet();

    function initialize(root) {
        if (initialized.has(root)) {
            return;
        }

        const form = $(root);
        form.find('.zonebounds').each(function () {
            const zonebounds = $(this);
            const prototype = zonebounds.find('.bound-prototype');
            const bounds = zonebounds.find('.bounds');

            if (!prototype.length || !bounds.length) {
                return;
            }

            const template = $('<li>').append(prototype.contents().clone());
            const templateInputs = template.find('input').toArray();
            prototype.remove();

            const reindex = () => {
                bounds.children('li').each(function (index) {
                    $(this).find('input').each(function (position) {
                        const id = templateInputs[position].id.replace(/__name__/g, index);

                        $(this)
                            .attr('id', id)
                            .attr('name', templateInputs[position].name.replace(/__name__/g, index))
                            .siblings('label').attr('for', id);
                    });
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
        });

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
