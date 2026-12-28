'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('frontend/public/analysis/constellation_graph.js', 'utf8')
    .replace(/^import .*;\n/gm, '').replace('export class ConstellationGraph', 'class ConstellationGraph')
    + '\nthis.Graph = ConstellationGraph;';
const context = vm.createContext({window: {devicePixelRatio: 1, innerWidth: 1200, innerHeight: 800}});
vm.runInContext(source, context);
const graph = Object.create(context.Graph.prototype);
Object.assign(graph, {width: 1200, height: 800, selectedNode: null});
graph._animateCameraToBounds(-3000, -2000, 3000, 2000, false);
assert.ok(graph.camera.zoom < 0.18, 'fit-to-view must shrink large graphs below the old zoom floor');
assert.ok((6000 * graph.camera.zoom) <= graph.width - 300, 'large graph fits the available width');
assert.ok((4000 * graph.camera.zoom) <= graph.height - 180, 'large graph fits the available height');
Object.assign(graph, {canvas: {clientWidth: 900, clientHeight: 600}, minimap: {clientWidth: 180, clientHeight: 124}});
context.window.devicePixelRatio = 2;
graph.resize();
assert.equal(graph.dpr, 2, 'canvas backing resolution tracks WebView scale changes');
assert.equal(graph.canvas.width, 1800);
context.window.devicePixelRatio = 1;
graph.resize();
assert.equal(graph.dpr, 2, 'WebView canvas keeps a two-times backing resolution for crisp zoom');
console.log('PASS: fit-to-view scales large graphs and canvas resolution tracks WebView scale');
