'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('frontend/public/code-analysis/graph/render_canvas_service.js', 'utf8');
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
const drawn = [];
let edgePaths = 0;
let strokes = 0;
let hullBuilds = 0;
const ctx = new Proxy({
    createRadialGradient: () => ({addColorStop() {}}),
    measureText: text => ({width: text.length * 7}),
    moveTo() { edgePaths++; },
    stroke() { strokes++; },
}, {get(target, key) { return key in target ? target[key] : () => {}; }});
const painting = vm.createContext({
    Path2D: class {
        constructor() { hullBuilds++; }
        moveTo() {} quadraticCurveTo() {} closePath() {}
    },
    LANG_STYLE: {other: {color: '#fff'}}, DIR_IN_COLOR: '#fff', DIR_OUT_COLOR: '#fff',
    drawFolderDiamond() {}, drawLeafNode(ctx, node) { drawn.push(node.id); },
});
vm.runInContext(source.replace(/^import .*;\n/gm, '').replace('export function renderConstellationCanvas', 'function renderConstellationCanvas')
    + '\nthis.paint = renderConstellationCanvas;', painting);
const node = (id, x, y) => ({id, name: id, x, y, kind: 'file', lang: 'other', inDegree: 0, outDegree: 0});
const nodes = [node('visible', 100, 100), node('left', -1000, 400), node('right', 2000, 400),
    ...Array.from({length: 1000}, (_, index) => node(`outside-${index}`, 10000 + index, 10000))];
const graph = {nodes, folders: [], nodeMap: new Map(nodes.map(node => [node.id, node])), edges: [
    {source: 'left', target: 'right', kind: 'hierarchy'},
    {source: 'left', target: 'right', kind: 'dependency'},
    {source: 'outside-0', target: 'outside-1', kind: 'hierarchy'},
    {source: 'outside-0', target: 'outside-1', kind: 'dependency'},
]};
const frame = {ctx, width: 1200, height: 800, dpr: 2, graph, hulls: new Map(), camera: {x: 0, y: 0, zoom: 1},
    options: {searchQuery: '', showStructure: true, showDeps: true}, hl: null};
painting.paint(frame);
assert.deepEqual(drawn, ['visible'], 'offscreen nodes do not allocate gradients or label measurements');
assert.equal(edgePaths, 2, 'crossing edges remain visible while wholly offscreen edges are skipped');
drawn.length = 0;
painting.paint({...frame, camera: {x: -10000, y: -10000, zoom: 1}});
assert.ok(drawn.includes('outside-0'), 'panning draws nodes that enter the viewport');
graph.edges = Array.from({length: 1000}, () => ({source: 'left', target: 'right', kind: 'hierarchy'}));
strokes = 0;
painting.paint(frame);
assert.equal(strokes, 1, 'identical structure styles use one stroke for a thousand edges');
graph.folders = [{id: 'folder', depth: 1, totalFiles: 0, color: {fill: '#123', stroke: '#456'}}];
const polygon = [{x: 0, y: 0}, {x: 100, y: 0}, {x: 50, y: 100}];
const hullFrame = {...frame, hulls: new Map([['folder', polygon]])};
painting.paint(hullFrame);
painting.paint(hullFrame);
assert.equal(hullBuilds, 1, 'unchanged hull geometry is reused across frames');
painting.paint({...hullFrame, hulls: new Map([['folder', polygon.map(point => ({...point, x: point.x + 1}))]])});
assert.equal(hullBuilds, 2, 'changed geometry builds a fresh path');
const focusedStrokes = [];
let blurredEdges = 0;
const focusContext = new Proxy({...ctx,
    stroke() { focusedStrokes.push({width: this.lineWidth, alpha: this.globalAlpha}); },
}, {
    get(target, key) { return key in target ? target[key] : () => {}; },
    set(target, key, value) {
        if (key === 'shadowBlur' && value > 0) blurredEdges++;
        target[key] = value;
        return true;
    },
});
const farNodes = [node('source', 10, 10), node('api', 100000, -100000)];
const focusedGraph = {nodes: farNodes, folders: [], nodeMap: new Map(farNodes.map(n => [n.id, n])),
    edges: [{source: 'source', target: 'api', kind: 'dependency'}]};
painting.paint({...frame, ctx: focusContext, graph: focusedGraph, camera: {x: 0, y: 0, zoom: 3.5},
    focusedEdge: {source: 'source', target: 'api'}, options: {...frame.options, showStructure: false}});
assert.equal(blurredEdges, 0, 'hovering a long edge does not allocate a blurred offscreen surface');
assert.ok(focusedStrokes.some(stroke => stroke.width === 2.8 / Math.sqrt(3.5) && stroke.alpha === 1),
    'focused edges remain thick and fully visible at high zoom');
console.log('PASS: label overlap checks use local grid cells for large graphs');
