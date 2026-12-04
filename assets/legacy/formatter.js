import { createFormatter } from '../modules/formatter.mjs';

window.Runalyze.Formatter = createFormatter({
    common: window.Runalyze.Common,
    getMoment: () => window.moment
});
