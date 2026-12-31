'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('frontend/public/code-analysis/workspace/main.js', 'utf8');
const start = source.indexOf('function ensureGraphStats(');
const end = source.indexOf('function renderLangChips(', start);
const context = vm.createContext({});
vm.runInContext(source.slice(start, end) + '\nthis.ensureGraphStats = ensureGraphStats;', context);
const graph = {
    nodes: [{kind: 'folder'}, {kind: 'file', lang: 'php'}, {kind: 'file', lang: 'js'}, {kind: 'api', lang: 'api'}, {kind: 'db', lang: 'db'}],
    folders: [{}, {}, {}],
    edges: [{kind: 'dependency'}, {kind: 'hierarchy'}, {kind: 'dependency'}],
};
context.ensureGraphStats(graph);
assert.equal(graph.stats.totalFiles, 2);
assert.equal(graph.stats.totalFolders, 2);
assert.equal(graph.stats.totalDependencies, 2);
assert.equal(graph.stats.langCounts.php, 1);
assert.equal(graph.stats.langCounts.api, 1);
assert.equal(graph.stats.langCounts.db, 1);
const partial = {nodes: graph.nodes, folders: graph.folders, edges: graph.edges, stats: {totalFiles: 7, langCounts: {php: 9}}};
context.ensureGraphStats(partial);
assert.equal(partial.stats.totalFiles, 7, 'existing backend stats are preserved');
assert.equal(partial.stats.totalFolders, 2, 'missing summary stats are filled');
assert.equal(partial.stats.langCounts.php, 9, 'existing language counts are preserved');
assert.equal(partial.stats.langCounts.js, 1, 'missing language counts are filled');
console.log('PASS: Codebase Analysis fills missing graph stats before rendering');
