/*
 * Lib for configurations in Runalyze
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
Runalyze.Config = (function($, Parent){
    const self = {};

    function update(preference, data) {
        if (Parent.Options.isSharedView()) {
            return;
        }

        const url = document.querySelector('meta[name="runalyze-' + preference + '-url"]')?.content;
        const token = document.querySelector('meta[name="runalyze-' + preference + '-token"]')?.content;
        if (!url || !token) {
            return;
        }

        $.ajax({
            url: url,
            type: 'POST',
            data: { ...data, _token: token }
        });
    }

    self.setLeafletLayer = function(layer) {
        update('map-layer', { value: layer });
    };

    self.setActivityFormLegend = function(name, flag) {
        update('field-visibility', { key: name, value: String(flag) });
    };

    return self;
})(jQuery, Runalyze);
