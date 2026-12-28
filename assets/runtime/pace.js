import Pace from 'pace-js';

Pace.start({ ajax: { ignoreURLs: ['_internal/notifications', '_wdt/'] }, document: true });
window.Pace = Pace;
