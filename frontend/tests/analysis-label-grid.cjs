'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('frontend/public/analysis/render_canvas_service.js', 'utf8');
const start = source.indexOf('function createLabelGrid(');
const end = source.indexOf('function drawNestedHulls(', start);
const context = vm.createContext({});
vm.runInContext(source.slice(start, end) + '\nthis.createLabelGrid = createLabelGrid;', context);
const labels = context.createLabelGrid(64);
labels.add({x1: -70, y1: 0, x2: -55, y2: 15});
assert.equal(labels.overlaps({x1: -60, y1: 5, x2: -45, y2: 20}), true, 'overlap across negative grid cells is found');
assert.equal(labels.overlaps({x1: -40, y1: 5, x2: -25, y2: 20}), false, 'nearby non-overlapping labels stay visible');
for (let index = 0; index < 1000; index++) {
    const x = index * 200;
    labels.add({x1: x, y1: 100, x2: x + 80, y2: 120});
}
assert.equal(labels.overlaps({x1: 199850, y1: 105, x2: 199930, y2: 125}), true, 'large label sets retain collision checks');
console.log('PASS: label overlap checks use local grid cells for large graphs');
