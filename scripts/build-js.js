'use strict';

/*
 * Runalyze JS bundle build (phase 1 of the frontend build modernization).
 *
 * Replaces the old gulp concat+terser pipeline. The file order below mirrors
 * the former resources.json exactly. esbuild then minifies the concatenated
 * source in sloppy mode, so top-level `var` declarations and implicit
 * global assignments behave exactly as they did in the old bundle.
 *
 * The npm: prefix resolves a package from node_modules. Note: d3 packages
 * (v3+) map their entry point to ESM (.mjs, the "default" exports
 * condition). The legacy bundle must not contain any import/export
 * statements, so the UMD dist build is picked explicitly (it assigns to
 * window.d3, exactly like the former node_modules copy did).
 *
 * Since templates load this bundle with `defer`, it is wrapped in a
 * prelude and an epilogue for the inline-script shim (see
 * templates/_include/js_queue_shim.html.twig): the prelude removes the
 * shim's stub globals so that the sloppy-mode `var Runalyze` declaration
 * below sees the same undefined as before, the epilogue flushes the
 * inline calls that were recorded while the document was parsed.
 */

const fs = require('fs');
const path = require('path');
const esbuild = require('esbuild');

const OUT_FILE = path.resolve('public/assets/js/scripts.min.js');

const jsFiles = [
  'assets/js/polyfill.js',
  'npm:jquery',
  'lib/jquery.metadata.js',
  'public/vendor/tablesorter/js/jquery.tablesorter.js',
  'public/vendor/tablesorter/addons/pager/jquery.tablesorter.pager.js',
  'lib/bootstrap-tooltip.js',
  'lib/fineuploader-3.5.0.min.js',
  'lib/jquery.datepicker.js',
  'lib/jquery.chosen.min.js',
  'lib/runalyze.lib.js',
  'module:assets/legacy/common.js',
  'module:assets/legacy/formatter.js',
  'lib/runalyze.lib.plot.js',
  'lib/runalyze.lib.plot.options.js',
  'lib/runalyze.lib.plot.saver.js',
  'lib/runalyze.lib.plot.events.js',
  'module:assets/legacy/tablesorter.js',
  'module:assets/legacy/options.js',
  'module:assets/legacy/config.js',
  'lib/runalyze.lib.overlay.js',
  'module:assets/legacy/panels.js',
  'module:assets/legacy/databrowser.js',
  'module:assets/legacy/statistics.js',
  'module:assets/legacy/training.js',
  'module:assets/legacy/activity-form.js',
  'module:assets/legacy/feature.js',
  'module:assets/legacy/notifications.js',
  'module:assets/legacy/sport.js',
  'lib/flot-0.8.3/base64.js',
  'lib/flot-0.8.3/jquery.flot.min.js',
  'lib/flot-0.8.3/jquery.flot.resize.min.js',
  'lib/flot-0.8.3/jquery.flot.selection.js',
  'lib/flot-0.8.3/jquery.flot.crosshair.js',
  'lib/flot-0.8.3/jquery.flot.navigate.min.js',
  'lib/flot-0.8.3/jquery.flot.hiddengraphs.js',
  'lib/flot-0.8.3/jquery.flot.stack.js',
  'lib/flot-0.8.3/jquery.flot.textLegend.js',
  'lib/flot-0.8.3/jquery.flot.orderBars.js',
  'lib/flot-0.8.3/jquery.flot.canvas.js',
  'lib/flot-0.8.3/jquery.flot.time.min.js',
  'lib/flot-0.8.3/jquery.flot.curvedLines.js',
  'lib/runalyze.lib.plot.flot.js',
  'lib/geohash.js',
  'public/vendor/leaflet/dist/leaflet.js',
  'lib/leaflet/runalyze.leaflet.js',
  'lib/leaflet/runalyze.leaflet.layers.js',
  'lib/leaflet/runalyze.leaflet.routes.js',
  'public/vendor/d3/d3.js',
  'public/vendor/d3-tip/index.js',
  'npm:d3-scale-chromatic',
  'assets/js/d3js-runalyzeplot.js',
  'assets/js/d3js-boxplot.js',
  'assets/js/climb-score.js',
  'module:assets/js/views/climb-score-view.js',
  'module:assets/js/views/race-performance-chart-view.js',
  'npm:d3-svg-annotation',
  'public/vendor/fontIconPicker/jquery.fonticonpicker.js',
  'public/vendor/moment/moment.js',
  'public/vendor/moment-timezone/builds/moment-timezone-with-data-1970-2030.min.js',
  'public/vendor/moment-duration-format/lib/moment-duration-format.js',
  'public/vendor/ifvisible.js/src/ifvisible.js',
  'public/vendor/jquery-timeago/jquery.timeago.js',
  'public/vendor/regression-js/build/regression.min.js'
];

function packageRoot(pkg) {
  // Prefer the package.json subpath (fast, exact), but note that modern
  // packages with a restrictive "exports" map (e.g. d3-scale-chromatic v3)
  // block every subpath except the main entry, so this can throw
  // ERR_PACKAGE_PATH_NOT_EXPORTED.
  try {
    return path.dirname(require.resolve(pkg + '/package.json'));
  } catch (e) {
    // The main entry always resolves; from the resolved file, walk up
    // to the nearest directory containing a package.json.
    const entry = require.resolve(pkg);
    let dir = path.dirname(entry);
    while (!fs.existsSync(path.join(dir, 'package.json'))) {
      const parent = path.dirname(dir);
      if (parent === dir) {
        throw new Error('Could not locate package root of ' + pkg + ' (resolved entry: ' + entry + ')');
      }
      dir = parent;
    }
    return dir;
  }
}

function resolveFile(file) {
  if (file.startsWith('npm:')) {
    const pkg = file.slice(4);
    const root = packageRoot(pkg);
    if (pkg === 'd3-svg-annotation') {
      return path.join(root, 'd3-annotation.js');
    }
    // d3 packages (v3+) expose their entry point as ESM; the classic-script
    // bundle needs the UMD dist build instead (assigns to window.d3).
    // Use the full jQuery distribution, as in the original legacy bundle.
    const umd = path.join(root, 'dist', pkg + (pkg === 'jquery' ? '.js' : '.min.js'));
    if (!fs.existsSync(umd)) {
      throw new Error('UMD build not found for ' + pkg + ' (expected ' + umd + ')');
    }
    return umd;
  }
  return path.resolve(file);
}

try {
  const chunks = jsFiles.map((file) => {
    // Bundle explicit ES-module adapters in place, without changing classic-script order.
    if (file.startsWith('module:')) {
      const result = esbuild.buildSync({
        entryPoints: [path.resolve(file.slice('module:'.length))],
        bundle: true,
        format: 'iife',
        platform: 'browser',
        target: 'es2017',
        write: false
      });
      return '// ---- ' + file + ' ----\n' + result.outputFiles[0].text;
    }

    const resolved = resolveFile(file);
    if (!fs.existsSync(resolved)) {
      throw new Error('Missing file: ' + file + ' (resolved: ' + resolved + '). Did you forget "npm install" or "git add public/vendor"?');
    }
    return '// ---- ' + file + ' ----\n' + fs.readFileSync(resolved, 'utf8');
  });

  const SHIM_PRELUDE = "/* Reset the inline-script shim (templates/_include/js_queue_shim.html.twig):\n * the bundle defines its globals via top-level `var` in sloppy mode, so the\n * stubs have to go first - a `var` declaration must not see the shim as the\n * previous value of the global. jQuery overwrites its stubs itself below. */\ntry { delete window.Runalyze; } catch (e) { /* ignore */ }\ntry { delete window.RunalyzePlot; } catch (e) { /* ignore */ }";
const SHIM_EPILOGUE = "/* Replay all Runalyze/RunalyzePlot calls and jQuery ready callbacks that\n * inline scripts recorded before this (deferred) bundle was loaded. */\nif (typeof window.__runalyzeQueueFlush === 'function') {\n    window.__runalyzeQueueFlush();\n}";

const concatenated = SHIM_PRELUDE + '\n;\n' + chunks.join('\n;\n') + '\n;\n' + SHIM_EPILOGUE + '\n';

  const result = esbuild.transformSync(concatenated, {
    loader: 'js',
    minify: true,
    target: 'es2017',
    sourcemap: 'external',
    sourcefile: 'scripts.min.js'
  });

  fs.mkdirSync(path.dirname(OUT_FILE), { recursive: true });
  fs.writeFileSync(OUT_FILE, result.code + '\n//# sourceMappingURL=scripts.min.js.map\n');
  fs.writeFileSync(OUT_FILE + '.map', result.map);
  console.log('built ' + OUT_FILE + ' (' + jsFiles.length + ' files)');
} catch (e) {
  console.error(e && e.message ? e.message : e);
  process.exit(1);
}
