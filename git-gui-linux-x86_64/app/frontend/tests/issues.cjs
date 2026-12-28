'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
class Element {
    constructor(){this.children=[];this.value='';this.checked=false;this.hidden=false;this.disabled=false;this.attrs={};this.dataset={};this.style={};this.open=false;this.textContent='';this.className='';this.parentElement={hidden:false};}
    addEventListener(name,fn){this[name]=fn;}
    setAttribute(name,value){this.attrs[name]=value;}
    removeAttribute(name){delete this.attrs[name];}
    append(...items){this.children.push(...items);}
    appendChild(item){this.append(item);}
    replaceChildren(...items){this.children=items;if(items[0]?.value!==undefined)this.value=items[0].value;}
    querySelectorAll(){return [];}
    showModal(){this.open=true;}
    close(){this.open=false;}
    focus(){this.focused=true;}
}
const elements=new Map();const $=id=>{if(!elements.has(id))elements.set(id,new Element());return elements.get(id);};
let writes=[];let fail=false;let resolveList;let activityFail=false;let resolveActivity;let resolveComment;
let activities=[{event:'assigned',author:'viewer',assignee:'viewer',createdAt:'2026-12-28T01:00:00Z'},{event:'closed',author:'viewer',createdAt:'2026-12-28T02:00:00Z'},{event:'reopened',author:'viewer',createdAt:'2026-12-28T03:00:00Z'},{event:'commented',author:'other',body:'**Comment**',createdAt:'2026-12-28T04:00:00Z'}];
const options={labels:[{name:'bug',color:'d73a4a',description:'Bug',archived:false}],assignees:['viewer'],types:[{name:'Bug'}],statuses:['Draft','Backlog','Todo','In progress','In review'],statusesSupported:true,typesSupported:true,labelsReady:true,assigneesReady:true,canConfigure:true,canCreate:true,canManageLabels:true,viewer:'viewer',warnings:[]};
let labels=[...options.labels];
let issue={isOwner:false,authorIsOwner:false,canComment:true,createdAt:'2026-12-28T00:00:00Z',number:1,title:'Existing',body:'Original',state:'open',author:'viewer',comments:0,labels:[],assignees:[],type:null,canEdit:true,url:'https://github.com/owner/repo/issues/1'};
const context=vm.createContext({$,URLSearchParams,Event:function(){},document:{createElement:()=>new Element(),addEventListener(){}},
    Option:function(text,value){this.textContent=text;this.value=value;},
    ghAuthenticated:true,ghActiveRepo:{owner:'owner',repo:'repo',branch:'main'},
    branchSearchText:text=>text.toLowerCase(),issueLabelPill:label=>{const item=new Element();item.textContent=label.name;return item;},
    loadIssueMarkdown:async()=>{},resetGitHubBranches(){},resetGitHubPush(){},openGitHubRepo(){},setStatus(){},
    hideMsg(el){el.hidden=true;el.textContent='';},showMsg(el,text){el.hidden=false;el.textContent=text;},
    async api(url,body){
        if(url.startsWith('/api/github/issues/activity?')){if(resolveActivity)return new Promise(resolve=>{resolveActivity.resolve=resolve;});if(activityFail)throw Error('Timeline refused');return {items:activities,page:1,hasNext:false};}
        if(url.startsWith('/api/github/issues/options'))return options;
        if(url.startsWith('/api/github/issues?')){
            if(resolveList)return new Promise(resolve=>{resolveList.resolve=resolve;});
            return {items:[issue],counts:{open:1,closed:0},page:1,hasNext:false,canCreate:true};
        }
        if(url.startsWith('/api/github/issue?'))return {issue};
        if(url.startsWith('/api/github/labels?'))return {labels,canWrite:true};
        writes.push({url,body});if(fail)throw Error('Server refused');
        if(url==='/api/github/issues/create'){issue={...issue,...body,number:2,title:body.title,body:body.body,labels:body.labels.map(name=>options.labels.find(label=>label.name===name)),assignees:body.assignees};return {issue};}
        if(url==='/api/github/issues/comment'){if(resolveComment)return new Promise(resolve=>{resolveComment.resolve=resolve;});activities.push({event:'commented',author:'viewer',body:body.body,createdAt:'2026-12-28T05:00:00Z'});issue.comments++;return {comment:{id:9}};}
        if(url==='/api/github/issues/update'){issue={...issue,...body};if(body.status){issue.planningStatus=body.status;issue.state=['Done','Not planned','Duplicate'].includes(body.status)?'closed':'open';issue.stateReason=body.status==='Not planned'?'not_planned':body.status==='Duplicate'?'duplicate':issue.state==='closed'?'completed':'reopened';}else if(body.state){issue.planningStatus=null;issue.stateReason=body.state_reason||null;}return {issue};}
        if(url==='/api/github/labels/create'){const label={...body,archived:false};labels.push(label);options.labels=[...labels];return {label};}
        if(url==='/api/github/labels/update'){labels=labels.filter(label=>label.name!==body.original);labels.push({...body});options.labels=[...labels];return {label:body};}
        if(url==='/api/github/labels/delete'){labels=labels.filter(label=>label.name!==body.name);options.labels=[...labels];return {label:{name:body.name}};}
        throw Error('Unexpected request '+url);
    },
});
for(const file of ['issue-view','issue-detail','issue-editor'])vm.runInContext(fs.readFileSync('frontend/public/github/issues/'+file+'.js','utf8'),context);
vm.runInContext(fs.readFileSync('frontend/public/github/labels/manage-labels.js','utf8'),context);
const event={preventDefault(){}};const tick=()=>new Promise(setImmediate);const run=code=>vm.runInContext(code,context);
(async()=>{
    $('github-issue-btn').click();await tick();assert.equal($('gh-issues-panel').hidden,false);assert.equal($('gh-issue-list').children.length,1);
    $('gh-issue-new').click();assert.equal($('gh-issue-editor-pane').hidden,false);
    $('gh-issue-assignees-menu').open=true;$('gh-issue-assignees-menu').toggle();assert.equal($('gh-issue-assignee-search').focused,true);
    $('gh-issue-labels-menu').open=true;$('gh-issue-labels-menu').toggle();assert.equal($('gh-issue-assignees-menu').open,false);assert.equal($('gh-issue-label-search').focused,true);
    assert.equal($('gh-issue-status-trigger').attrs['aria-label'],'Status: Backlog');
    assert.equal($('gh-issue-status-choices').children.length,5);
    $('gh-issue-status-menu').open=true;$('gh-issue-status-menu').toggle();assert.equal($('gh-issue-labels-menu').open,false);
    $('gh-issue-status-choices').children[3].click();assert.equal($('gh-issue-status-trigger').attrs['aria-label'],'Status: In progress');assert.equal($('gh-issue-status-menu').open,false);
    options.statusesSupported=false;run('renderIssueEditorChoices()');assert.equal($('gh-issue-submit').disabled,true);assert.match($('gh-issue-status-help').textContent,/chưa hỗ trợ/);
    options.statusesSupported=true;run('renderIssueEditorChoices()');
    $('gh-issue-title-input').value='New issue';$('gh-issue-body-input').value='**Draft**';
    $('gh-issue-assign-self').click();assert.match($('gh-issue-assignee-selected').textContent,/viewer/);
    const choice=$('gh-issue-label-choices').children[0].children[0];choice.checked=true;choice.change();
    $('gh-issue-type-search').value='missing';$('gh-issue-type-search').input();assert.equal($('gh-issue-type-choices').children[0].textContent,'No results');
    $('gh-issue-type-search').value='bug';$('gh-issue-type-search').input();assert.equal($('gh-issue-type-choices').children.length,1);
    $('gh-issue-type-choices').children[0].click();assert.equal($('gh-issue-type-selected').textContent,'Bug');assert.equal($('gh-issue-type').value,'Bug');
    $('gh-issue-label-search').value='Bug';$('gh-issue-label-search').input();assert.equal($('gh-issue-label-choices').children.length,1);
    fail=true;$('gh-issue-editor-form').submit(event);await tick();assert.equal($('gh-issue-body-input').value,'**Draft**');assert.match($('gh-issues-error').textContent,/Server refused/);assert.equal($('gh-issue-submit').disabled,false);
    options.canConfigure=false;run('renderIssueEditorChoices()');assert.equal($('gh-issue-submit').disabled,true);
    options.canConfigure=true;run('renderIssueEditorChoices()');assert.equal($('gh-issue-submit').disabled,false);
    fail=false;const before=writes.length;$('gh-issue-editor-form').submit(event);$('gh-issue-editor-form').submit(event);await tick();assert.equal(writes.length,before+1);assert.equal($('gh-issue-detail-pane').hidden,false);
    assert.equal(writes.at(-1).body.status,'In progress');assert.equal(writes.at(-1).body.type,'Bug');assert.deepEqual(Array.from(writes.at(-1).body.labels),['bug']);assert.deepEqual(Array.from(writes.at(-1).body.assignees),['viewer']);
    await tick();assert.equal($('gh-issue-detail-sidebar').hidden,true);assert.match($('gh-issue-detail-columns').className,/without-sidebar/);
    assert.equal($('gh-issue-activity').children.length,4);assert.equal($('gh-issue-detail-participants').children.length,2);
    issue.isOwner=true;run('renderIssueDetail(ghIssueContext.issue)');await tick();assert.equal($('gh-issue-detail-sidebar').hidden,false);
    assert.equal($('gh-issue-detail-labels-edit').disabled,false);run('ghIssueContext.busy=true;syncIssueCommentControls()');assert.equal($('gh-issue-detail-labels-edit').disabled,true);run('ghIssueContext.busy=false;syncIssueCommentControls()');assert.equal($('gh-issue-detail-labels-edit').disabled,false);
    for(const [kind,menu,search] of [['assignees','assignees','assignee'],['labels','labels','label'],['type','types','type']]) {
        let stopped=false;$('gh-issue-detail-'+kind+'-edit').click({stopPropagation(){stopped=true;}});assert.equal(stopped,true);assert.equal($('gh-issue-'+menu+'-menu').open,true);assert.equal($('gh-issue-'+search+'-search').focused,true);$('gh-issue-cancel').click();
    }
    issue.canEdit=false;run('syncIssueCommentControls()');assert.equal($('gh-issue-detail-labels-edit').disabled,true);assert.match($('gh-issue-metadata-status').textContent,/GitHub chưa cho phép/);
    issue.canEdit=true;run('syncIssueCommentControls()');assert.equal($('gh-issue-metadata-status').textContent,'');assert.equal($('gh-issue-detail-labels-edit').disabled,false);
    issue.planningStatus='Backlog';run('renderIssueDetail(ghIssueContext.issue)');await tick();assert.equal($('gh-issue-close-menu').hidden,false);assert.equal($('gh-issue-close-open-choices').children[1].disabled,true);
    await $('gh-issue-close-open-choices').children[2].click();assert.equal(writes.at(-1).body.status,'Todo');assert.equal($('gh-issue-detail-state').textContent,'◉ Todo');
    const beforeReason=writes.length;$('gh-issue-close-closed-choices').children[1].click();assert.equal(writes.length,beforeReason);assert.equal($('gh-issue-state-toggle').textContent,'Close as not planned');
    await $('gh-issue-state-toggle').click();assert.equal(writes.at(-1).body.status,'Not planned');assert.equal($('gh-issue-detail-state').textContent,'✓ Not planned');
    $('gh-issue-close-closed-choices').children[2].click();assert.equal($('gh-issue-duplicate-wrap').hidden,false);$('gh-issue-duplicate-number').value='2';const beforeDuplicate=writes.length;$('gh-issue-duplicate-confirm').click();assert.equal(writes.length,beforeDuplicate);assert.equal($('gh-issue-duplicate-error').hidden,false);
    $('gh-issue-duplicate-number').value='1';await $('gh-issue-duplicate-confirm').click();assert.equal(writes.at(-1).body.status,'Duplicate');assert.equal(writes.at(-1).body.duplicateNumber,1);assert.equal($('gh-issue-detail-state').textContent,'✓ Duplicate');
    fail=true;await $('gh-issue-close-open-choices').children[0].click();assert.match($('gh-issues-error').textContent,/Server refused/);assert.equal($('gh-issue-detail-state').textContent,'✓ Duplicate');fail=false;
    await $('gh-issue-close-open-choices').children[2].click();issue.planningStatus=null;
    issue.isOwner=false;run('renderIssueDetail(ghIssueContext.issue)');await tick();assert.equal($('gh-issue-detail-sidebar').hidden,true);
    assert.equal($('gh-issue-close-menu').hidden,true);
    $('gh-issue-comment-input').value='  ';$('gh-issue-comment-input').input();assert.equal($('gh-issue-comment-submit').disabled,true);
    $('gh-issue-comment-input').value='**New comment**';$('gh-issue-comment-input').input();assert.equal($('gh-issue-comment-submit').disabled,false);
    $('gh-issue-comment-preview-tab').click();assert.equal($('gh-issue-comment-preview-panel').hidden,false);assert.equal($('gh-issue-comment-write-panel').hidden,true);
    $('gh-issue-comment-write-tab').click();assert.equal($('gh-issue-comment-write-panel').hidden,false);
    fail=true;await $('gh-issue-comment-form').submit(event);assert.equal($('gh-issue-comment-input').value,'**New comment**');assert.match($('gh-issue-comment-error').textContent,/Server refused/);
    fail=false;const commentsBefore=writes.length;const commenting=$('gh-issue-comment-form').submit(event);$('gh-issue-comment-form').submit(event);await commenting;
    assert.equal(writes.length,commentsBefore+1);assert.equal(writes.at(-1).body.number,2);assert.equal(writes.at(-1).body.body,'**New comment**');assert.equal($('gh-issue-comment-input').value,'');assert.equal($('gh-issue-activity').children.length,5);
    activityFail=true;await run('loadIssueActivity(true)');assert.match($('gh-issue-activity-status').textContent,/Timeline refused/);assert.equal($('gh-issue-activity-retry').hidden,false);
    activityFail=false;await $('gh-issue-activity-retry').click();assert.equal($('gh-issue-activity-retry').hidden,true);
    issue.canComment=false;run('syncIssueCommentControls()');assert.equal($('gh-issue-comment-input').disabled,true);const lockedBefore=writes.length;await $('gh-issue-comment-form').submit(event);assert.equal(writes.length,lockedBefore);issue.canComment=true;
    $('gh-issue-comment-input').value='Draft stays on state change';$('gh-issue-comment-input').input();
    await $('gh-issue-state-toggle').click();assert.equal($('gh-issue-detail-state').textContent,'✓ Closed');
    await $('gh-issue-state-toggle').click();assert.equal($('gh-issue-detail-state').textContent,'◉ Open');assert.equal($('gh-issue-comment-input').value,'Draft stays on state change');
    $('gh-issue-edit').click();assert.equal($('gh-issue-status-menu').hidden,true);$('gh-issue-body-input').value='Edited';$('gh-issue-editor-form').submit(event);await tick();assert.equal(issue.body,'Edited');
    $('gh-labels-nav').click();await tick();assert.equal($('gh-label-list-pane').hidden,false);
    $('gh-label-new').click();assert.equal($('gh-label-editor').open,true);$('gh-label-name').value='new-label';$('gh-label-color').value='aabbcc';
    $('gh-label-form').submit(event);await tick();assert.equal(labels.length,2);assert.equal($('gh-label-editor').open,false);
    run("saveGitHubLabel({...ghIssueContext.labels[1],archived:true},'new-label',false)");await tick();assert.equal(labels.find(label=>label.name==='new-label').archived,true);
    run("confirmDeleteLabel(ghIssueContext.labels.find(label=>label.name==='bug'))");const cancelCount=writes.length;$('gh-label-delete-cancel').click();assert.equal(writes.length,cancelCount);
    run("confirmDeleteLabel(ghIssueContext.labels.find(label=>label.name==='bug'))");await $('gh-label-delete-form').submit(event);assert.equal(labels.some(label=>label.name==='bug'),false);
    run('renderIssueDetail(ghIssueContext.issue)');await tick();
    resolveActivity={};const pendingActivity=run('loadIssueActivity(true)');run('showIssuePane("list")');resolveActivity.resolve({items:[{event:'closed',author:'stale'}],hasNext:false});await pendingActivity;assert.equal($('gh-issue-activity').children.length,0);resolveActivity=null;
    run('renderIssueDetail(ghIssueContext.issue)');await tick();$('gh-issue-comment-input').value='Pending comment';resolveComment={};const pendingComment=$('gh-issue-comment-form').submit(event);
    run('showIssuePane("list")');resolveComment.resolve({comment:{id:10}});await pendingComment;assert.equal($('gh-issue-detail-pane').hidden,true);resolveComment=null;
    resolveList={};const pending=run('loadIssueList()');run('resetGitHubIssues()');resolveList.resolve({items:[],counts:{},canCreate:true,hasNext:false});await pending;assert.equal($('gh-issues-panel').hidden,true);
    console.log('PASS: Issue navigation, draft retention, metadata, duplicate submit, edit, close/reopen, label create/archive/delete/cancel, owner-only sidebar, activity retry, comments, preview, permissions and stale responses');
})().catch(error=>{console.error(error);process.exitCode=1;});
