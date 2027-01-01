'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const inspectorCss = fs.readFileSync('frontend/public/code-analysis/inspector/inspector.css', 'utf8');
const analysisHtml = fs.readFileSync('frontend/public/code-analysis/index.html', 'utf8');
assert.match(analysisHtml, /maximum-scale=1\.0, user-scalable=no/, 'pinch gestures must not zoom the WebView page');
assert.match(fs.readFileSync('frontend/public/code-analysis/graph/constellation_graph.js', 'utf8'), /window\.addEventListener\('gesturechange'/, 'WebKit touchpad pinch is intercepted outside the canvas too');
assert.match(inspectorCss, /\.inspector\s*\{[^}]*position:\s*fixed/s);
assert.match(inspectorCss, /\.inspector\.is-file\s*\{\s*width:\s*500px;\s*max-width:\s*calc\(100vw - 28px\);\s*\}/);

const source = fs.readFileSync('frontend/public/code-analysis/graph/constellation_graph.js', 'utf8')
    .replace(/^import .*;\n/gm, '').replace('export class ConstellationGraph', 'class ConstellationGraph')
    + '\nthis.Graph = ConstellationGraph;';
const context = vm.createContext({window: {devicePixelRatio: 1, innerWidth: 1200, innerHeight: 800}, requestAnimationFrame() {}});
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
graph.camera = {x: 0, y: 0, zoom: 1};
graph.targetCamera = {x: 8};
graph._zoomAt(100, 50, 2);
assert.deepEqual(JSON.parse(JSON.stringify(graph.camera)), {x: -100, y: -50, zoom: 2});
assert.equal(graph.targetCamera, null, 'manual zoom stops an in-progress fit animation');
graph._zoomAt(100, 50, 100);
assert.equal(graph.camera.zoom, 3.5, 'manual zoom remains within the supported maximum');
console.log('PASS: fit-to-view scales large graphs and canvas resolution tracks WebView scale');
