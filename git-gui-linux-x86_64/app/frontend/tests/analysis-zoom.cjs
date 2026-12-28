'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('frontend/public/analysis/constellation_graph.js', 'utf8')
    .replace(/^import .*;\n/gm, '').replace('export class ConstellationGraph', 'class ConstellationGraph')
    + '\nthis.Graph = ConstellationGraph;';
const context = vm.createContext({});
vm.runInContext(source, context);
const graph = Object.create(context.Graph.prototype);
Object.assign(graph, {width: 1200, height: 800, selectedNode: null});
graph._animateCameraToBounds(-3000, -2000, 3000, 2000, false);
assert.ok(graph.camera.zoom < 0.18, 'fit-to-view must shrink large graphs below the old zoom floor');
assert.ok((6000 * graph.camera.zoom) <= graph.width - 300, 'large graph fits the available width');
assert.ok((4000 * graph.camera.zoom) <= graph.height - 180, 'large graph fits the available height');
console.log('PASS: fit-to-view scales large graphs below the previous minimum zoom');
