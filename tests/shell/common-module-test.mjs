import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';
import * as common from '../../assets/modules/common.mjs';

const root = new URL('../../', import.meta.url);

function read(path) {
    return readFileSync(new URL(path, root), 'utf8');
}

function legacyCommonAndFormatter() {
    const source = JSON.parse(read('public/assets/js/scripts.min.js.map')).sourcesContent[0];
    const start = '// ---- module:assets/legacy/common.js ----\n';
    const end = '// ---- lib/runalyze.lib.formatter.js ----\n';
    assert.ok(source.includes(start) && source.includes(end));
    const adapter = source.split(start)[1].split(end)[0];
    const context = vm.createContext({Runalyze: {}, jQuery: {}});
    context.window = context;
    vm.runInContext(adapter, context);
    vm.runInContext(read('lib/runalyze.lib.formatter.js'), context);
    return context.Runalyze;
}

function checkCommon(api) {
    assert.equal(api.parseDate('2025-02-13').getFullYear(), 2025);
    assert.equal(api.parseDate('13.02.2025', 'dd.mm.yyyy').getMonth(), 1);
    assert.equal(api.parseDate('02/13/2025', 'mm/dd/yyyy').getDate(), 13);
    const before = Date.now();
    const fallback = api.parseDate('invalid').getTime();
    assert.ok(fallback >= before && fallback <= Date.now());
    assert.equal(api.stringToSeconds('42'), 42);
    assert.equal(api.stringToSeconds('12:34'), 754);
    assert.equal(api.stringToSeconds('1:02:03'), 3723);
    assert.equal(api.stringToSeconds('2d 01:02:03'), 176523);
    assert.ok(Math.abs(api.stringToSeconds('12,34') - 12.0034) < 1e-10);
    assert.equal(api.secondsToString(300, true), '5:00');
    assert.equal(api.secondsToString(600, true), '10:00');
    assert.equal(api.secondsToString(3600, true), '1:00:00');
    assert.equal(api.secondsToString(3661.4, false), '01:01:01');
    assert.equal(api.secondsToString(86400, false), '00:00:00');
}

test('standalone module preserves existing date and duration behavior in Europe/Berlin', () => {
    assert.equal(process.env.TZ, 'Europe/Berlin');
    checkCommon(common);
});

test('compiled legacy adapter preserves synchronous Common and Formatter access', () => {
    const legacy = legacyCommonAndFormatter();
    assert.deepEqual(Object.keys(legacy.Common), ['parseDate', 'stringToSeconds', 'secondsToString']);
    checkCommon(legacy.Common);
    assert.equal(legacy.Formatter.formatPace(300, 0, true), '5:00min/km');
    assert.equal(legacy.Formatter.formatPace(300, 6, true), '12.0km/h');
    legacy.Common.secondsToString = () => 'custom';
    assert.equal(legacy.Formatter.formatPace(300, 0, false), 'custom');
});
