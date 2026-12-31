'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const app = fs.readFileSync('frontend/public/app.js', 'utf8');
const start = app.indexOf('let analysisFrameLoaded = false;');
const end = app.indexOf('function switchSideTab(', start);
const ids = {'analysis-empty': {hidden: true}, 'analysis-frame': null};
const listeners = {};
const messages = [];
const frame = {
    hidden: true,
    addEventListener(type, callback) { listeners[type] = callback; },
    contentWindow: {postMessage(message) { messages.push(message); }},
};
ids['analysis-frame'] = frame;
const context = vm.createContext({
    repoCwd: '/repo/first',
    window: {location: {origin: 'http://127.0.0.1'}, addEventListener() {}},
    $: id => ids[id],
});
vm.runInContext(app.slice(start, end), context);
vm.runInContext('openAnalysisView()', context);
assert.match(frame.src, /dir=%2Frepo%2Ffirst/);
context.repoCwd = '/repo/second';
vm.runInContext('openAnalysisView(true)', context);
assert.match(frame.src, /dir=%2Frepo%2Fsecond/, 'a repo opened while the iframe loads replaces the stale URL');
listeners.load();
assert.equal(messages.length, 0, 'no stale scan message is needed after loading the latest repo directly');
context.repoCwd = '/repo/third';
vm.runInContext('openAnalysisView(true)', context);
assert.equal(messages[0].dir, '/repo/third', 'loaded iframe receives later repo changes');
assert.equal(messages[1].type, 'analysis:activate', 'returning to Analysis asks the hidden iframe to repaint');
console.log('PASS: Codebase Analysis opens the latest repo even when the iframe is still loading');
