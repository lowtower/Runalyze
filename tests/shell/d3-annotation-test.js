'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const test = require('node:test');

test('legacy D3 exposes the annotation API used by the race performance chart', () => {
    const context = vm.createContext({});
    vm.runInContext(fs.readFileSync('public/vendor/d3/d3.js', 'utf8'), context);
    vm.runInContext(fs.readFileSync(process.env.D3_ANNOTATION_PATH || 'assets/js/vendor/d3-annotation.js', 'utf8'), context);
    assert.equal(typeof context.d3.annotation, 'function');
    assert.equal(typeof context.d3.annotationXYThreshold, 'function');
    const annotations = [{ x: 10, y: 20, dx: 30, dy: 40, note: { label: 'Threshold' } }];
    const generator = context.d3.annotation().type(context.d3.annotationXYThreshold).annotations(annotations);
    assert.equal(typeof generator, 'function');
    assert.equal(generator.annotations()[0].note.label, 'Threshold');
});
