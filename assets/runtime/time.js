import moment from 'moment';
import 'moment-timezone';
import setupDurationFormat from 'moment-duration-format';
import 'timeago';

// The extensions are installed through the same resolved Moment/jQuery modules.
// Preserve the global API for the existing Formatter and chart consumers.
window.moment = moment;
window.momentDurationFormatSetup = setupDurationFormat;
