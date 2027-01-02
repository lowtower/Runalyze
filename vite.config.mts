import { readFileSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import { brotliCompressSync, constants, gzipSync } from 'node:zlib';
import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import Symfony from '@symfony/reprise/vite';

// Count every statically imported chunk once per entry, including shared code.
const initialJavaScriptBudgets = {
    widget: { bytes: 4800, gzip: 2400 },
    registration: { bytes: 1200, gzip: 600 },
    'runtime-full': { bytes: 55000, gzip: 18500 },
};

// Additional bytes on first use, after the page entry and its static imports.
const lazyJavaScriptBudgets = {
    'activity-form': { bytes: 14500, gzip: 5900 },
    'climb-score-view': { bytes: 74000, gzip: 25000 },
    maps: { bytes: 165000, gzip: 49000 },
    'multi-select': { bytes: 44500, gzip: 15700 },
    'race-performance-chart-view': { bytes: 75000, gzip: 25000 },
    renderer: { bytes: 665000, gzip: 222000 },
    trend: { bytes: 62000, gzip: 15500 },
    upload: { bytes: 52000, gzip: 17500 },
};

export default defineConfig({
    input: {
        registration: './assets/registration.js',
        widget: './assets/widget.js',
        'runtime-full': './assets/runtime-full.js',
        ui: './assets/styles/app.css',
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
        // Keep CSS image resources as files, including small SVG icons.
        assetsInlineLimit: filePath => [
            resolve('public'),
            resolve('node_modules/leaflet/dist/images'),
            resolve('assets/icons/material-symbols-rounded'),
            resolve('node_modules/@fortawesome/fontawesome-free/svgs/solid'),
        ].some(directory => resolve(filePath).startsWith(directory + sep)) ? false : undefined,
        license: { fileName: 'third-party-licenses.json' },
        rolldownOptions: {
            preserveEntrySignatures: 'allow-extension',
            output: {
                postBanner: '/* Third-party licenses: ./third-party-licenses.json; additional notices: ./third-party-notices.json */',
            },
        },
    },
    plugins: [
        tailwindcss(),
        {
            name: 'runalyze:javascript-sizes',
            writeBundle(_options, bundle) {
                const names = (files: string[]) => files.map(file => bundle[file]?.name ?? file).join(', ');
                const sizes = [];
                const measurements = new Map<string, { bytes: number; gzip: number }>();
                for (const chunk of Object.values(bundle)) {
                    if (chunk.type !== 'chunk') {
                        continue;
                    }
                    if (chunk.isDynamicEntry && !Object.hasOwn(lazyJavaScriptBudgets, chunk.name)) {
                        this.error('Missing JavaScript budget for dynamic entry: ' + chunk.name);
                    }
                    const bytes = Buffer.from(chunk.code);
                    const size = {
                        chunk: chunk.name,
                        entry: chunk.isEntry,
                        bytes: bytes.length,
                        gzip: gzipSync(bytes, { level: 6 }).length,
                        brotli: brotliCompressSync(bytes, {
                            params: { [constants.BROTLI_PARAM_QUALITY]: 5 },
                        }).length,
                        imports: names(chunk.imports),
                        dynamic: names(chunk.dynamicImports),
                    };
                    measurements.set(chunk.fileName, size);
                    sizes.push(size);
                }
                console.log('JavaScript sizes in bytes (gzip 6, Brotli 5)');
                console.table(sizes);

                const totals = [];
                const checkBudget = (
                    name: string,
                    budget: { bytes: number; gzip: number },
                    page?: { name: string; files: Set<string> }
                ) => {
                    const entry = Object.values(bundle).find(chunk =>
                        chunk.type === 'chunk' && chunk.name === name && (page ? chunk.isDynamicEntry : chunk.isEntry)
                    );
                    if (!entry) {
                        this.error('Missing ' + (page ? 'dynamic' : 'initial') + ' JavaScript entry: ' + name);
                    }
                    if (page?.files.has(entry.fileName)) {
                        this.error(`${name} must load on demand in ${page.name}`);
                    }
                    const files = new Set([entry.fileName]);
                    let bytes = 0;
                    let gzip = 0;
                    for (const file of files) {
                        if (page?.files.has(file)) continue;

                        const chunk = bundle[file];
                        const size = measurements.get(file);
                        if (!size || chunk?.type !== 'chunk') {
                            this.error('Cannot measure JavaScript: ' + file);
                        }
                        bytes += size.bytes;
                        gzip += size.gzip;
                        for (const dependency of chunk.imports) {
                            files.add(dependency);
                        }
                    }
                    const scenario = page ? page.name + ' + ' + name : name;
                    totals.push({ scenario, bytes, limit: budget.bytes, gzip, gzipLimit: budget.gzip });
                    if (bytes > budget.bytes || gzip > budget.gzip) {
                        this.error(`JavaScript budget exceeded for ${scenario}: `
                            + `${bytes}/${budget.bytes} bytes, ${gzip}/${budget.gzip} gzip bytes`);
                    }
                    return { name, files };
                };

                const initial = Object.fromEntries(Object.entries(initialJavaScriptBudgets).map(
                    ([name, budget]) => [name, checkBudget(name, budget)]
                ));
                for (const [name, budget] of Object.entries(lazyJavaScriptBudgets)) {
                    checkBudget(name, budget, initial['runtime-full']);
                }
                checkBudget('maps', lazyJavaScriptBudgets.maps, initial.widget);
                console.log('Initial or additional JavaScript bytes per feature');
                console.table(totals);
            },
        },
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
                    // Only their styles and fonts are in the build.
                    ['tailwindcss', 'LICENSE'],
                    ['daisyui', 'LICENSE'],
                    ['@fontsource-variable/archivo', 'LICENSE'],
                    ['@fortawesome/fontawesome-free', 'LICENSE.txt'],
                    ['@orchidjs/sifter', 'README.md'],
                    // These Uppy dependencies state their license in the readme only.
                    ['mime-match', 'README.md'],
                    ['wildcard', 'README.md'],
                ];
                const notices = files.map(([name, path, source]) => {
                    const root = 'node_modules/' + name + '/';
                    const { version, license: identifier } = JSON.parse(readFileSync(root + 'package.json', 'utf8'));
                    // The npm package omits the license file from the tagged Font Awesome release.
                    const licenseSource = name === '@fortawesome/fontawesome-free'
                        ? 'assets/licenses/fontawesome-free-' + version + '.txt'
                        : source ?? root + path;
                    const text = readFileSync(licenseSource, 'utf8');
                    if (!text.trim()) {
                        throw new Error('Empty dependency notice: ' + root + path);
                    }

                    return { name, version, identifier, path, text };
                });
                const materialRoot = 'assets/icons/material-symbols-rounded/';
                const { name, version, identifier, source } = JSON.parse(readFileSync(materialRoot + 'source.json', 'utf8'));
                const text = readFileSync(materialRoot + 'LICENSE', 'utf8');
                if (!text.trim()) {
                    throw new Error('Empty Material Symbols license');
                }
                this.emitFile({
                    type: 'asset',
                    fileName: 'third-party-notices.json',
                    source: JSON.stringify([...notices, { name, version, identifier, path: 'LICENSE', text, source }], null, 2) + '\n',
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
            // Defaults match config/packages/reprise.php: assets are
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
