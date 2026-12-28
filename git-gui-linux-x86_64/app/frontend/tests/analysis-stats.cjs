'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('frontend/public/analysis/main.js', 'utf8');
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
console.log('PASS: Codebase Analysis fills missing graph stats before rendering');
