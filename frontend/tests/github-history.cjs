'use strict';
const assert=require('node:assert/strict');const fs=require('node:fs');const vm=require('node:vm');
class Element {
    constructor(){this.children=[];this.hidden=false;this.disabled=false;this.open=false;this.textContent='';}
    addEventListener(event,fn){if(event==='close')this.onclose=fn;else this[event]=fn;}
    append(...items){this.children.push(...items);}
    appendChild(item){this.append(item);}
    replaceChildren(...items){this.children=items;}
    showModal(){this.open=true;}
    close(){this.open=false;this.onclose?.();}
}
const elements=new Map();const $=id=>{if(!elements.has(id))elements.set(id,new Element());return elements.get(id);};
let requests=[];let fail=false;let pending;
const commit={sha:'a'.repeat(40),message:'<script>literal</script>\n\nBody',author:'Author',date:'2026-12-28T01:00:00Z'};
const context=vm.createContext({$,URLSearchParams,document:{createElement:()=>new Element()},ghActiveRepo:{owner:'owner',repo:'repo',branch:'UX/UI-trí',path:'thư mục'},
    hideMsg(el){el.hidden=true;},showMsg(el,text){el.hidden=false;el.textContent=text;},
    async api(url){requests.push(url);if(pending)return new Promise(resolve=>{pending.resolve=resolve;});if(fail)throw Error('History refused');return {items:[commit],ref:commit.sha,hasNext:new URL('http://localhost'+url).searchParams.get('page')==='1'};}
});
vm.runInContext(fs.readFileSync('frontend/public/github/history/read-history.js','utf8'),context);
(async()=>{
    await $('gh-commit-history').click();assert.equal($('gh-history-dialog').open,true);assert.equal($('gh-history-list').children.length,1);
    const query=new URL('http://localhost'+requests[0]).searchParams;assert.equal(query.get('ref'),'UX/UI-trí');assert.equal(query.get('path'),'thư mục');
    assert.equal($('gh-history-list').children[0].children[0].children[0].textContent,'<script>literal</script>');
    fail=true;await $('gh-history-more').click();assert.match($('gh-history-error').textContent,/History refused/);assert.equal($('gh-history-list').children.length,1);assert.equal($('gh-history-retry').hidden,false);
    fail=false;await $('gh-history-retry').click();assert.equal($('gh-history-list').children.length,2);assert.equal(new URL('http://localhost'+requests.at(-1)).searchParams.get('ref'),commit.sha);assert.equal($('gh-history-more').hidden,true);
    $('gh-history-close').click();assert.equal($('gh-history-dialog').open,false);
    pending={};const loading=$('gh-commit-history').click();const count=requests.length;$('gh-history-more').click();assert.equal(requests.length,count);
    $('gh-history-close').click();pending.resolve({items:[commit],ref:commit.sha,hasNext:false});await loading;assert.equal($('gh-history-list').children.length,0);
    pending=null;context.ghActiveRepo={owner:'other',repo:'new',branch:'main',path:''};await $('gh-commit-history').click();assert.match($('gh-history-context').textContent,/other\/new/);assert.equal(new URL('http://localhost'+requests.at(-1)).searchParams.get('page'),'1');
    console.log('PASS: GitHub History branch/path, literal message, pagination snapshot, retry without duplicate rows, concurrent load and stale close');
})().catch(error=>{console.error(error);process.exitCode=1;});
