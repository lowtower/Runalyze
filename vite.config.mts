import { readFileSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import { defineConfig } from 'vite';
import Symfony from '@symfony/reprise/vite';

export default defineConfig({
    input: {
        app: './assets/app.js',
        'runtime-foundation': './assets/runtime-foundation.js',
        'runtime-full': './assets/runtime-full.js',
        installer: './assets/css/runalyze-installer.less',
        application: './lib/less/runalyze-style.less',
    },
    resolve: {
        // The retained UMD extensions require the same Moment instance as the application.
        // Resolve exact package names to the existing distributions until their separate upgrade.
        alias: [
            { find: /^moment$/, replacement: resolve('public/vendor/moment/moment.js') },
            { find: /^moment-timezone$/, replacement: resolve('public/vendor/moment-timezone/builds/moment-timezone-with-data-1970-2030.min.js') },
            { find: /^moment-duration-format$/, replacement: resolve('public/vendor/moment-duration-format/lib/moment-duration-format.js') },
            { find: /^timeago$/, replacement: resolve('public/vendor/jquery-timeago/jquery.timeago.js') },
            { find: /^runalyze-geohash$/, replacement: resolve('lib/geohash.js') },
            { find: /^ifvisible\.js$/, replacement: resolve('public/vendor/ifvisible.js/src/ifvisible.js') },
            { find: /^regression$/, replacement: resolve('public/vendor/regression-js/build/regression.min.js') },
        ],
    },
    optimizeDeps: {
        // These CommonJS/UMD distributions are outside node_modules and need dev pre-bundling.
        include: ['moment', 'moment-timezone', 'moment-duration-format', 'timeago', 'runalyze-geohash', 'ifvisible.js', 'regression'],
    },
    experimental: {
        // CSS, imported assets and dynamic-import preloads must resolve relative
        // to their host file, including when the application is mounted below the web root.
        renderBuiltUrl(_filename, { hostType, type }) {
            if (hostType === 'css' || (hostType === 'js' && type === 'asset')) {
                return { relative: true };
            }
        },
    },
    build: {
        // Keep public and Leaflet CSS image resources as files, including small assets.
        assetsInlineLimit: filePath => [resolve('public'), resolve('node_modules/leaflet/dist/images')]
            .some(directory => resolve(filePath).startsWith(directory + sep)) ? false : undefined,
        license: { fileName: 'third-party-licenses.json' },
        rolldownOptions: {
            output: {
                postBanner: '/* Third-party licenses: ./third-party-licenses.json; additional notices: ./third-party-notices.json */',
            },
        },
    },
    plugins: [
        {
            name: 'runalyze:dependency-notices',
            apply: 'build',
            generateBundle() {
                const files = [
                    ['echarts', 'NOTICE'],
                    ['echarts', 'licenses/LICENSE-d3'],
                    ['d3-time', 'LICENSE'],
                    ['d3-time-format', 'LICENSE'],
                    ['internmap', 'LICENSE'],
                    ['leaflet', 'LICENSE'],
                    // Tablesorter declares dual licensing but does not ship a standalone license file.
                    ['tablesorter', 'MIT', 'assets/licenses/tablesorter-MIT.txt'],
                ];
                const notices = files.map(([name, path, source]) => {
                    const root = 'node_modules/' + name + '/';
                    const { version } = JSON.parse(readFileSync(root + 'package.json', 'utf8'));
                    const text = readFileSync(source ?? root + path, 'utf8');
                    if (!text.trim()) {
                        throw new Error('Empty dependency notice: ' + root + path);
                    }

                    return { name, version, path, text };
                });
                const inventory = JSON.parse(readFileSync('docs/security/browser-library-inventory.json', 'utf8'));
                for (const [name, path] of [
                    ['moment', 'LICENSE'],
                    ['moment-timezone', 'LICENSE'],
                    ['moment-duration-format', 'LICENSE'],
                    ['timeago', 'LICENSE.txt'],
                    ['ifvisible.js', 'LICENSE.md'],
                    ['regression', 'LICENSE'],
                ]) {
                    const component = inventory.components.find(entry => entry.name === name);
                    if (!component?.version) {
                        throw new Error('Missing vendor version evidence: ' + name);
                    }
                    const text = readFileSync(component.path + '/' + path, 'utf8');
                    if (!text.trim()) {
                        throw new Error('Empty vendor notice: ' + component.path + '/' + path);
                    }
                    notices.push({ name, version: component.version, path, text });
                }
                this.emitFile({
                    type: 'asset',
                    fileName: 'third-party-notices.json',
                    source: JSON.stringify(notices, null, 2) + '\n',
                });
            },
        },
        {
            name: 'runalyze:leaflet-marker-assets',
            apply: 'build',
            generateBundle() {
                for (const name of ['marker-icon.png', 'marker-icon-2x.png', 'marker-shadow.png']) {
                    this.emitFile({
                        type: 'asset',
                        fileName: 'leaflet/images/' + name,
                        source: readFileSync('node_modules/leaflet/dist/images/' + name),
                    });
                }
            },
        },
        Symfony({
            // Defaults match config/packages/reprise.yaml: assets are
            // emitted to public/build, entrypoints.json and manifest.json
            // are written next to them.
            //
            // When the browser reaches the dev server (npm run dev) through
            // another address than the server itself - e.g. a Docker port
            // mapping - set the public origin here:
            // devServerOrigin: 'http://localhost:5173',
        }),
    ],
    server: {
        // Expose the dev server so it can be reached from outside the
        // container:
        // podman compose run --rm --service-ports frontend npm run dev
        host: true,
        port: 5173,
        strictPort: true,
    },
});
