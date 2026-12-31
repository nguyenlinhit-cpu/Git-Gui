'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const frames = [];
const timers = [];
const inspectorScroll = {scrollTop: 400};
const elements = [];
class Element {
    constructor() {
        this.children = [];
        this.isConnected = true;
        this.scrollTop = 0;
        this.clientHeight = 200;
        this.style = {setProperty() {}};
        const classes = new Set();
        this.classList = {
            add: name => classes.add(name), remove: name => classes.delete(name),
            contains: name => classes.has(name),
        };
        elements.push(this);
    }
    appendChild(child) { this.children.push(child); return child; }
    querySelector() { return null; }
    closest(selector) { assert.equal(selector, '.inspector-scroll'); return inspectorScroll; }
    getBoundingClientRect() { return {top: this.top || 0, height: this.height || 20}; }
    scrollIntoView() { assert.fail('line navigation must not scroll the iframe or document ancestors'); }
    get offsetWidth() { assert.fail('line highlight must not force a synchronous animation restart'); }
}
const context = vm.createContext({
    document: {createElement: () => new Element()},
    LANG_STYLE: {}, EDGE_TYPE_LABELS: {},
    requestAnimationFrame: callback => frames.push(callback),
    setTimeout: callback => timers.push(callback),
});
const source = fs.readFileSync('frontend/public/code-analysis/inspector/render_code_viewer_ui.js', 'utf8')
    .replace(/^import .*;\n/gm, '').replaceAll('export function ', 'function ');
vm.runInContext(source + '\nthis.renderCodeViewer = renderCodeViewer;', context);
function viewer(focusLine) {
    const view = context.renderCodeViewer({node: {id: 'file:a.js', path: 'a.js', content: 'one\ntwo\nthree'},
        graph: {nodeMap: new Map()}, outEdges: [], focusLine});
    const box = view.section.children[1];
    box.top = 120;
    box.scrollTop = 300;
    const row = box.children[1];
    row.top = 220;
    return {...view, box, row};
}
const view = viewer();
view.flashLine(2);
assert.equal(inspectorScroll.scrollTop, 0, 'source is revealed within the Inspector after clicking a footer line');
assert.equal(view.box.scrollTop, 310, 'target line is centered by scrolling only its code viewer');
assert.equal(frames.length, 1, 'highlight restart waits for a frame instead of forcing layout');
frames.shift()();
assert.equal(view.row.classList.contains('flash'), true);
timers.shift()();
assert.equal(view.row.classList.contains('flash'), false);
const scrollBefore = view.box.scrollTop;
view.flashLine(999);
assert.equal(view.box.scrollTop, scrollBefore, 'missing line leaves the viewer unchanged');
view.flashLine(2);
view.section.isConnected = false;
frames.shift()();
assert.equal(view.row.classList.contains('flash'), false, 'a replaced Inspector is not highlighted by an old callback');
const next = viewer(2);
next.section.isConnected = false;
frames.shift()();
assert.equal(next.box.scrollTop, 300, 'pending focus from a previously selected node does not scroll detached content');
console.log('PASS: Inspector line navigation scrolls locally and discards detached highlights');
