'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

let physicsCalls = 0;
let scheduledFrames = 0;
let hullCalls = 0;
const frames = [];
const source = fs.readFileSync('frontend/public/code-analysis/graph/constellation_graph.js', 'utf8')
    .replace(/^import .*;\n/gm, '').replace('export class ConstellationGraph', 'class ConstellationGraph')
    + '\nthis.Graph = ConstellationGraph;';
const context = vm.createContext({
    window: {devicePixelRatio: 1, innerWidth: 1200, innerHeight: 800, addEventListener() {}},
    initializeHierarchicalLayout(graph) {
        graph.nodes.forEach((node, index) => { node.x = index; node.y = index; node.vx = 0; node.vy = 0; });
        return new Map();
    },
    computeNestedHulls: () => { hullCalls++; return new Map(); },
    stepClusterPhysics() { physicsCalls++; },
    renderConstellationCanvas() {},
    renderMinimap() {},
    requestAnimationFrame(callback) { scheduledFrames++; frames.push(callback); },
});
vm.runInContext(source, context);

function buildGraph(count) {
    const nodes = Array.from({length: count}, (_, index) => ({id: `file:${index}`, kind: 'file', lang: 'other', name: `${index}`, path: `${index}`}));
    const root = {id: '__root__', name: 'root', depth: 0, parentId: null, childFolderIds: [], directFileIds: nodes.map(node => node.id)};
    const nodeMap = new Map([[root.id, {...root, kind: 'folder', x: 0, y: 0}], ...nodes.map(node => [node.id, node])]);
    return {rootFolderId: root.id, folders: [root], nodes: [...nodeMap.values()], edges: [], folderMap: new Map([[root.id, root]]), nodeMap};
}

function renderer() {
    const instance = Object.create(context.Graph.prototype);
    Object.assign(instance, {
        canvas: {clientWidth: 1200, clientHeight: 800, width: 0, height: 0},
        minimap: {clientWidth: 180, clientHeight: 124, width: 0, height: 0},
        ctx: {}, mctx: {}, callbacks: {}, options: {enabledLangs: new Set(['other']), searchQuery: '', showRootHull: true},
    });
    return instance;
}

const small = renderer();
small.setGraph(buildGraph(10));
assert.equal(physicsCalls, 140, 'small graphs retain force relaxation');
physicsCalls = 0;
const large = renderer();
large.setGraph(buildGraph(501));
assert.equal(physicsCalls, 0, 'large graphs skip quadratic force relaxation');
assert.equal(large.alpha, 0, 'large graphs do not schedule repeated force-relaxation frames');
Object.assign(large, {width: 1200, height: 800});
large.selectNodeById('file:0');
assert.equal(large.targetCamera, null, 'large graphs focus immediately without a long redraw animation');
Object.assign(small, {width: 1200, height: 800});
small.selectNodeById('file:0');
assert.ok(small.targetCamera, 'small graphs retain animated focus');

const root = {id: 'dir:', kind: 'folder', depth: 0, parentId: null, childFolderIds: ['dir:src'], directFileIds: []};
const src = {id: 'dir:src', kind: 'folder', depth: 1, parentId: 'dir:', childFolderIds: [], directFileIds: ['file:src/a.js']};
const file = {id: 'file:src/a.js', kind: 'file', folderId: 'dir:src', lang: 'other', name: 'a.js', path: 'src/a.js'};
const nestedGraph = {rootFolderId: root.id, folders: [root, src], nodes: [root, src, file], edges: [], folderMap: new Map([[root.id, root], [src.id, src]]), nodeMap: new Map([[root.id, root], [src.id, src], [file.id, file]])};
const collapsible = renderer();
Object.assign(collapsible, {graph: nestedGraph, options: {enabledLangs: new Set(['other']), searchQuery: '', collapsedFolders: new Set()}});
collapsible.setFolderCollapsed('dir:src', true);
assert.equal(src._hidden, false, 'collapsed folder remains visible');
assert.equal(file._hidden, true, 'files inside a collapsed folder are hidden');
collapsible.setFolderCollapsed('dir:src', false);
assert.equal(file._hidden, false, 'expanding the folder shows its files again');
const beforeIdleLoop = scheduledFrames;
Object.assign(large, {graph: null, dirty: false, framePending: false, targetCamera: null, alpha: 0});
large._loop();
assert.equal(scheduledFrames, beforeIdleLoop, 'idle graph does not keep scheduling full-canvas redraws');
const interactive = renderer();
interactive.setGraph(buildGraph(854));
hullCalls = 0;
interactive.setOptions({searchQuery: 'file'});
interactive.setOptions({showDeps: false});
assert.equal(hullCalls, 0, 'search and display toggles reuse unchanged folder geometry');
interactive.toggleLanguage('other');
assert.equal(hullCalls, 1, 'visibility changes still rebuild folder geometry');
interactive.toggleLanguage('other');
const events = new Map();
Object.assign(interactive.canvas, {
    style: {}, getBoundingClientRect: () => ({left: 0, top: 0}),
    addEventListener(name, handler) { events.set(name, handler); },
});
interactive.minimap.addEventListener = () => {};
Object.assign(interactive, {
    width: 1200, height: 800, dpr: 2, camera: {x: 0, y: 0, zoom: 1}, targetCamera: null,
    draggingNode: interactive.graph.nodes[1], downPos: {x: 0, y: 0}, dragStart: {x: 0, y: 0},
    pointerMoved: false, framePending: false, alpha: 0,
});
interactive._bindEvents();
hullCalls = 0;
for (let i = 10; i < 110; i++) events.get('pointermove')({clientX: i, clientY: i});
assert.equal(hullCalls, 0, 'pointer events do not synchronously rebuild hulls');
interactive._loop();
assert.equal(hullCalls, 1, 'a burst of drag events rebuilds hulls once per frame');
interactive.draggingNode = null;
let hitTests = 0;
interactive._hitTest = () => { hitTests++; return null; };
interactive._hitTestFolderHull = () => null;
for (let i = 0; i < 100; i++) events.get('pointermove')({clientX: i, clientY: i});
assert.equal(hitTests, 0, 'hover hit testing waits for the next frame');
interactive._loop();
assert.equal(hitTests, 1, 'a burst of hover events performs one hit test');
frames.length = 0;
interactive.framePending = false;
let capturedPointer = null;
const selections = [];
const selected = interactive.graph.nodes[1];
Object.assign(interactive.canvas, {
    setPointerCapture(id) { capturedPointer = id; },
    hasPointerCapture(id) { return capturedPointer === id; },
    releasePointerCapture(id) {
        capturedPointer = null;
        events.get('lostpointercapture')({pointerId: id});
    },
});
interactive.callbacks.onSelect = (node, opts) => {
    assert.equal(capturedPointer, null, 'Inspector opens after pointer capture is released');
    assert.equal(interactive.draggingNode, null);
    assert.equal(interactive.isPanning, false);
    selections.push({node, opts});
};
interactive._hitTest = () => selected;
const pointer = {button: 0, pointerId: 7, clientX: 100, clientY: 100};
const flushFrame = () => frames.splice(0).forEach(callback => callback());
events.get('pointerdown')(pointer);
assert.equal(capturedPointer, 7);
events.get('pointerup')(pointer);
assert.equal(capturedPointer, null, 'pointerup explicitly releases the canvas before opening Inspector');
assert.equal(selections.length, 0, 'selection does not synchronously rebuild Inspector inside pointerup');
flushFrame();
assert.equal(selections.length, 1);
assert.equal(selections[0].node, selected);
events.get('pointerdown')(pointer);
events.get('pointerup')(pointer);
flushFrame();
assert.equal(selections.at(-1).node, null, 'clicking a selected node closes Inspector');
events.get('pointerdown')(pointer);
events.get('pointercancel')(pointer);
flushFrame();
assert.equal(capturedPointer, null);
assert.equal(selections.length, 2, 'cancelled input does not open Inspector');
const latest = interactive.graph.nodes[2];
interactive.selectNodeById(selected.id);
interactive.selectNodeById(latest.id, {focusLine: 19});
assert.equal(selections.length, 2);
flushFrame();
assert.equal(selections.length, 3, 'rapid selections only render the latest Inspector');
assert.equal(selections.at(-1).node, latest);
assert.equal(selections.at(-1).opts.focusLine, 19);
interactive.selectNodeById(selected.id);
interactive.setGraph(buildGraph(854));
flushFrame();
assert.equal(selections.length, 3, 'a replaced graph discards pending Inspector rendering');
console.log('PASS: large graphs skip blocking physics, collapse descendants, and stop idle redraws');
