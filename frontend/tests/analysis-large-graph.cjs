'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

let physicsCalls = 0;
const source = fs.readFileSync('frontend/public/analysis/constellation_graph.js', 'utf8')
    .replace(/^import .*;\n/gm, '').replace('export class ConstellationGraph', 'class ConstellationGraph')
    + '\nthis.Graph = ConstellationGraph;';
const context = vm.createContext({
    window: {devicePixelRatio: 1, innerWidth: 1200, innerHeight: 800, addEventListener() {}},
    initializeHierarchicalLayout(graph) {
        graph.nodes.forEach((node, index) => { node.x = index; node.y = index; node.vx = 0; node.vy = 0; });
        return new Map();
    },
    computeNestedHulls: () => new Map(),
    stepClusterPhysics() { physicsCalls++; },
    renderConstellationCanvas() {},
    renderMinimap() {},
    requestAnimationFrame() {},
});
vm.runInContext(source, context);

function buildGraph(count) {
    const nodes = Array.from({length: count}, (_, index) => ({id: `file:${index}`, kind: 'file', lang: 'other', name: `${index}`, path: `${index}`}));
    const root = {id: '__root__', depth: 0, parentId: null, childFolderIds: [], directFileIds: nodes.map(node => node.id)};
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
console.log('PASS: large codebases render without quadratic physics blocking the WebView');
