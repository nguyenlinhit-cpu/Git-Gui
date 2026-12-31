'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
let rowCount = 0;
class Element {
    constructor(tag) { this.tagName = tag; this.children = []; this.dataset = {}; this.listeners = {}; this.style = {}; this.classList = {add() {}}; }
    append(...nodes) { this.children.push(...nodes); }
    appendChild(node) { this.append(node); return node; }
    replaceChildren(...nodes) { this.children = nodes; }
    addEventListener(type, fn) { this.listeners[type] = fn; }
    click() { this.listeners.click?.(); }
    insertRow() { rowCount++; const row = new Element('tr'); this.append(row); return row; }
    insertCell() { const cell = new Element('td'); this.append(cell); return cell; }
    createTHead() { const head = new Element('thead'); this.append(head); return head; }
    createTBody() { const body = new Element('tbody'); this.append(body); return body; }
    querySelectorAll() { return []; }
}
const elements = new Map(['diff-output', 'diff-summary'].map(id => [id, new Element('div')]));
const highlighted = [];
const context = vm.createContext({document: {createElement: tag => new Element(tag)}, $: id => elements.get(id),
    clearDiffView() { elements.get('diff-output').replaceChildren(); },
    openCodeView() {}, highlightDiffCells(table, path) { highlighted.push(path); }});
vm.runInContext(fs.readFileSync('frontend/public/git/history/render-diff.js', 'utf8'), context);
const file = {path: 'long.md', newPath: 'long.md', additions: 1000, deletions: 0, hunks: [{oldStart: 0, newStart: 1}]};
const patch = '@@ -0,0 +1,1000 @@\n' + Array.from({length: 1000}, (_, i) => '+line ' + (i + 1)).join('\n') + '\n\\ No newline at end of file\n';
context.diff = {files: Array.from({length: 93}, (_, i) => ({...file, path: i + '.md', newPath: i + '.md'})),
    raw: Array.from({length: 93}, () => 'diff --git a/long.md b/long.md\n' + patch).join('')};
vm.runInContext('renderDiff(diff)', context);
assert.equal(rowCount, 0, '93 large files must initially render headers only');
const panels = elements.get('diff-output').children;
assert.equal(panels.length, 93);
assert.equal(panels[0].open, false);
assert.match(elements.get('diff-summary').textContent, /93 tệp.*93000/);
const panel = panels[0]; panel.open = true; panel.listeners.toggle();
const descend = node => [node, ...node.children.flatMap(descend)];
const table = descend(panel).find(node => node.tagName === 'table');
const body = table.children.find(node => node.tagName === 'tbody');
assert.equal(body.children.length, 200, 'one open may create at most 200 diff rows');
assert.equal(highlighted.length, 0, 'large text must not be highlighted synchronously');
const more = descend(panel).find(node => node.tagName === 'button' && /Xem tiếp/.test(node.textContent));
assert.ok(more, 'remaining lines must stay accessible');
let clicks = 0;
while (!more.hidden && clicks++ < 10) more.click();
assert.equal(body.children.length, 1002, 'all lines, hunk and newline note remain available');
assert.equal(body.children[1].children[2].dataset.line, '1');
assert.equal(body.children[1000].children[3].textContent, 'line 1000');
assert.match(body.children[1001].children[0].textContent, /No newline/);
const rendered = rowCount; panel.listeners.toggle();
assert.equal(rowCount, rendered, 'reopening a file must reuse its rendered rows');
context.small = {files: Array.from({length: 93}, (_, i) => ({...file, path: i + '.js', additions: 20})),
    raw: Array.from({length: 93}, () => 'diff --git a/a.js b/a.js\n@@ -0,0 +1,20 @@\n' + '+x\n'.repeat(20)).join('')};
vm.runInContext('renderDiff(small)', context);
assert.ok(rowCount - rendered <= 450, 'initial expanded files share a bounded rendering budget');
assert.equal(elements.get('diff-output').children.at(-1).open, false);
const syntax = vm.createContext({hljs: {highlight() { throw new Error('expensive highlighter called'); }}});
vm.runInContext(fs.readFileSync('frontend/public/shared/syntax/highlight-code.js', 'utf8'), syntax);
syntax.source = '<script>&'.repeat(10000);
const escaped = vm.runInContext("highlightCodeLines(source, 'long.md')", syntax);
assert.equal(escaped.join('\n'), syntax.source.replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;'));
syntax.source = 'a'.repeat(3000);
assert.equal(vm.runInContext("highlightCodeLines(source, 'minified.js')[0]", syntax), syntax.source);
syntax.hljs.highlight = () => ({value: '<span class="hljs-comment">one\ntwo</span>'});
assert.deepEqual(Array.from(vm.runInContext("highlightCodeLines('one\\ntwo', 'small.js')", syntax)),
    ['<span class="hljs-comment">one</span>', '<span class="hljs-comment">two</span>']);
console.log('PASS: large local diffs are deferred and paged without losing lines; highlighting is bounded');
