'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

function render(title) {
    function element(name) {
        return {
            nodeName: name.toUpperCase(),
            children: [],
            appendChild(child) { this.children.push(child); }
        };
    }
    const document = {
        createElement: element,
        createTextNode: text => ({ text })
    };
    const jQuery = { fn: {} };
    vm.runInNewContext(
        fs.readFileSync(path.join(__dirname, '../../lib/bootstrap-tooltip.js'), 'utf8'),
        { window: { jQuery }, document }
    );
    const inner = element('div');
    const tip = {
        find: () => ({ empty: () => [inner] }),
        removeClass() {}
    };
    jQuery.fn.tooltip.Constructor.prototype.setContent.call({
        tip: () => tip,
        getTitle: () => title
    });
    return JSON.parse(JSON.stringify(inner.children));
}

test('renders line breaks and nested emphasis', () => {
    assert.deepEqual(render('First<br />Second <em><strong>third</strong></em>'), [
        { text: 'First' },
        { nodeName: 'BR', children: [] },
        { text: 'Second ' },
        { nodeName: 'EM', children: [{ nodeName: 'STRONG', children: [{ text: 'third' }] }] }
    ]);
});

test('renders unknown tags and attributes as literal text', () => {
    const input = '<img src=x onerror=alert(1)><em onclick=alert(1)>text</em>';
    assert.deepEqual(render(input), [
        { text: '<img src=x onerror=alert(1)><em onclick=alert(1)>text' },
        { text: '</em>' }
    ]);
});

test('does not interpret encoded markup or plain comparison text', () => {
    const input = '&lt;img src=x&gt; 2 < 3';
    assert.deepEqual(render(input), [{ text: input }]);
});

test('renders unsupported scripts and SVG as literal text', () => {
    const input = '<script>alert(1)</script><svg onload=alert(1)></svg>';
    assert.deepEqual(render(input), [{ text: input }]);
});
