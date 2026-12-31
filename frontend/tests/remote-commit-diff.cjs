'use strict';
const assert=require('node:assert/strict');const fs=require('node:fs');const vm=require('node:vm');
class Element {constructor(){this.children=[];this.textContent='';this.dataset={};}append(...items){this.children.push(...items);}appendChild(item){this.append(item);}addEventListener(name,fn){this[name]=fn;}}
const opened=[];const context=vm.createContext({document:{createElement:()=>new Element()},openCodeView:path=>opened.push(path)});
vm.runInContext(fs.readFileSync('frontend/public/git/history/render-diff.js','utf8'),context);
const scheduled=[];const diffOutput={children:[new Element()],hidden:false,get firstChild(){return this.children[0]&&{remove:()=>this.children.shift()};},cloneNode(){return {hidden:this.hidden,children:[]};},replaceWith(next){this.replacement=next;diffElements.set('diff-output',next);}};
const diffElements=new Map([['diff-output',diffOutput],['diff-summary',{textContent:'old'}],['diff-error',{hidden:false,textContent:'old'}]]);
context.diffSeq=7;context.$=id=>diffElements.get(id);context.hideMsg=el=>{el.hidden=true;el.textContent='';};context.setTimeout=fn=>scheduled.push(fn);
const compare=fs.readFileSync('frontend/public/git/history/compare-changes.js','utf8');
vm.runInContext(compare.slice(compare.indexOf('function clearDiffView()'),compare.indexOf('function syncDiffCommitOptions()')),context);
vm.runInContext('clearDiffView()',context);assert.equal(context.diffSeq,8);assert.equal(diffElements.get('diff-output'),diffOutput.replacement);assert.equal(diffOutput.children.length,1,'large diff is detached before background cleanup');scheduled.shift()();assert.equal(diffOutput.children.length,0);assert.equal(diffElements.get('diff-output').hidden,true);assert.equal(diffElements.get('diff-summary').textContent,'');assert.equal(diffElements.get('diff-error').hidden,true);
assert.match(fs.readFileSync('frontend/public/shared/navigation.js','utf8'),/if \(lastMainTab === 'diff' && name !== 'diff'\) clearDiffView\(\)/);
context.file={path:'image.png',oldPath:'image.png',newPath:'image.png',additions:0,deletions:0,hunks:[]};
const remote=vm.runInContext('renderFileDiff(file,"No patch",null)',context);assert.equal(remote.children.length,2);assert.equal(remote.children[1].textContent,'No patch');
const local=vm.runInContext('renderFileDiff(file,"No patch")',context);assert.equal(local.children[1].textContent,'Xem mã nguồn');local.children[1].click();assert.deepEqual(opened,['image.png']);
const body={rows:[],insertRow(){const row={cells:[],insertCell(){const cell=new Element();this.cells.push(cell);return cell;}};this.rows.push(row);return row;}};
context.body=body;vm.runInContext('appendDiffRow(body,{number:12,text:"before"},{number:13,text:"after"})',context);assert.equal(body.rows[0].cells[0].dataset.side,'old');assert.equal(body.rows[0].cells[2].dataset.line,'13');
console.log('PASS: remote commit diff never opens an unrelated local file; local diff source action still works');
