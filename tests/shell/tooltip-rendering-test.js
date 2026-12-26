'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
async function format(title) {
    const { formatTooltipContent } = await import('../../assets/modules/tooltip-content.mjs');

    return formatTooltipContent(title);
}

test('keeps line breaks and nested emphasis', async () => {
    const input = 'First<br />Second<BR><em><strong>third</strong></em> <b>x</b> <i>y</i>';
    assert.equal(await format(input), input);
});

for (const [name, input, expected] of [
    ['attributes on emphasis', '<em onclick=alert(1)>text', '&lt;em onclick=alert(1)&gt;text'],
    ['images', '<img src=x onerror="alert(1)">', '&lt;img src=x onerror=&quot;alert(1)&quot;&gt;'],
    ['scripts', '<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;'],
    ['tags split by emphasis', '<<b>img src=x>', '&lt;<b>img src=x&gt;'],
    ['encoded markup', '&lt;img src=x&gt;', '&amp;lt;img src=x&amp;gt;'],
    ['comparisons', '2 < 3', '2 &lt; 3']
]) {
    test('escapes ' + name, async () => {
        assert.equal(await format(input), expected);
    });
}
