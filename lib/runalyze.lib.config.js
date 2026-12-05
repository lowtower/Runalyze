/*
 * Lib for configurations in Runalyze
 * 
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
Runalyze.Config = (function($, Parent){

	// Public

	var self = {};


	// Private


	// Private Methods

	function update(key, value) {
		if (!Parent.Options.isSharedView()) {
			$.ajax('call/ajax.change.Config.php?key='+key+'&value='+value);
		}
	}


	// Public Methods

	self.ignoreActivityID = function(id) {
		update('garmin-ignore', id);
	};

    self.setLeafletLayer = function(layer) {
        if (Parent.Options.isSharedView()) {
            return;
        }

        const url = document.querySelector('meta[name="runalyze-map-layer-url"]')?.content;
        const token = document.querySelector('meta[name="runalyze-map-layer-token"]')?.content;
        if (!url || !token) {
            return;
        }

        $.ajax({
            url: url,
            type: 'POST',
            data: { value: layer, _token: token }
        });
    };

	self.setActivityFormLegend = function(name, flag) {
		update('show-'+name, flag);
	};

	return self;
})(jQuery, Runalyze);
