// Parallel qualification entry. Production still uses the classic bundle and app.js.
// Keep the global dependency available before evaluating the existing ordered adapters.
import './runtime/jquery.js';
import './js/jquery-legacy-compat.js';
import 'tablesorter/dist/js/jquery.tablesorter.js';
import 'tablesorter/dist/js/extras/jquery.tablesorter.pager.min.js';
import '../lib/bootstrap-tooltip.js';
import '../lib/fineuploader-3.5.0.min.js';
import '../lib/jquery.datepicker.js';
import '../lib/jquery.chosen.min.js';
import './legacy/runalyze-core.js';
import './legacy/load-div.js';
import './legacy/common.js';
import './legacy/formatter.js';
import './legacy/tablesorter.js';
import './legacy/options.js';
import './legacy/config.js';
import './legacy/sport.js';
import './runtime/time.js';
import './runtime/vendor-utilities.js';
import './runtime/leaflet.js';
import '../lib/leaflet/runalyze.leaflet.layers.js';
import '../lib/leaflet/runalyze.leaflet.routes.js';
import { registerSettingsUiLifecycle } from './modules/settings-ui-lifecycle.mjs';

registerSettingsUiLifecycle();
