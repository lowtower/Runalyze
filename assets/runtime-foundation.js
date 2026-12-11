// Isolated qualification entry: only the shared vendor/core runtime and settings lifecycle.
import './runtime-base.js';
import './runtime-maps-and-vendors.js';
import { registerSettingsUiLifecycle } from './modules/settings-ui-lifecycle.mjs';

registerSettingsUiLifecycle();
