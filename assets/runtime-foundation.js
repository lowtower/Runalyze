// Parallel qualification entry. Production still uses the classic bundle and app.js.
// Keep the global dependency available before evaluating the existing ordered adapters.
import './runtime/jquery.js';
import './js/jquery-legacy-compat.js';
import './legacy/runalyze-core.js';
import './legacy/load-div.js';
import './legacy/common.js';
import './legacy/formatter.js';
import './legacy/options.js';
import './legacy/config.js';
