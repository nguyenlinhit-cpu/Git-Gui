'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
class Element {
    constructor(tag) { this.tag=tag; this.children=[]; this.dataset={}; this.handlers={}; this.checked=false; }
    append(...items) { for (const item of items) { this.children.push(item); if (item instanceof Element) item.parent=this; } }
    appendChild(item) { this.append(item); }
    addEventListener(name, handler) { (this.handlers[name]??=[]).push(handler); }
    querySelectorAll(selector) {
        return this.children.flatMap(item => item instanceof Element ? [
            ...(item.tag==='input' && (selector==='input' || (item.dataset.path!==undefined && item.checked)) ? [item]:[]),
            ...item.querySelectorAll(selector),
        ]:[]);
    }
    change(value) {
        this.checked=value;
        const event={target:this};
        for (let node=this;node;node=node.parent) for (const handler of node.handlers.change??[]) handler(event);
    }
}
const context = vm.createContext({ document:{createElement:tag=>new Element(tag)} });
const browse=fs.readFileSync('frontend/public/git/files/browse-files.js','utf8');
vm.runInContext(browse.slice(browse.indexOf('function buildFileTree('),browse.indexOf('function hasDirtyInNode(')),context);
const restore=fs.readFileSync('frontend/public/git/files/restore-files.js','utf8');
vm.runInContext(restore.slice(restore.indexOf('function appendRestoreChoice('),restore.indexOf('async function syncRestoreScope(')),context);
const tree=vm.runInContext("renderRestoreTree(buildFileTree(['src/a.txt','src/nested/b.txt','src/nested/c.txt','other.txt']))",context);
const inputs=tree.querySelectorAll('input');
const root=inputs[0];
const nested=inputs[1];
const file=path=>inputs.find(input=>input.dataset.path===path);
root.change(true);
assert.equal(nested.checked,true);
assert.equal(file('src/a.txt').checked,true);
assert.equal(file('src/nested/b.txt').checked,true);
assert.equal(file('src/nested/c.txt').checked,true);
assert.equal(file('other.txt').checked,false);
file('src/nested/b.txt').change(false);
assert.equal(root.checked,false);
assert.equal(nested.checked,false);
assert.equal(file('src/nested/c.txt').checked,true);
assert.equal(file('src/a.txt').checked,true);
nested.change(true);
assert.equal(file('src/nested/b.txt').checked,true);
nested.change(false);
assert.equal(file('src/nested/b.txt').checked,false);
assert.equal(file('src/nested/c.txt').checked,false);
assert.equal(file('src/a.txt').checked,true);
root.change(false);
assert.equal(tree.querySelectorAll('input[data-path]:checked').length,0);
file('other.txt').change(true);
assert.deepEqual(tree.querySelectorAll('input[data-path]:checked').map(input=>input.dataset.path),['other.txt']);
console.log('PASS: nested folders select all descendants, individual files can be unchecked, siblings stay selected');
