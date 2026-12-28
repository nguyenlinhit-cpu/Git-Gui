'use strict';

function parseGitHubCommitPatch(patch) {
    const hunks=[];const lines=[];let oldLine=null;let newLine=null;
    for(const raw of patch.split('\n')) {
        const header=raw.match(/^@@ -(\d+)(?:,\d+)? \+(\d+)(?:,\d+)? @@/);
        if(header){oldLine=Number(header[1]);newLine=Number(header[2]);hunks.push({oldStart:oldLine,newStart:newLine});continue;}
        if(oldLine===null)continue;
        if(raw[0]==='-')lines.push({raw,text:raw.slice(1),side:'old',number:oldLine++});
        else if(raw[0]==='+')lines.push({raw,text:raw.slice(1),side:'new',number:newLine++});
        else if(raw[0]===' '){lines.push({raw,text:raw.slice(1),side:'new',number:newLine++});oldLine++;}
    }
    return {hunks,lines};
}

function commitFileHeader(record,summary) {
    const file=record.file;
    const counts=summary.querySelector('.muted');
    if(counts){const added=document.createElement('span');added.className='gh-commit-additions';added.textContent='+'+file.additions;const removed=document.createElement('span');removed.className='gh-commit-deletions';removed.textContent='−'+file.deletions;counts.replaceChildren(added,' ',removed);}
    const actions=document.createElement('span');actions.className='gh-commit-file-actions';
    for(const [label,text,handler] of [['Chép đường dẫn tệp','⧉',()=>copyGitHubHistoryText(file.path,$('gh-history-detail-copy-status'),$('gh-history-detail-error'))],['Đổi giữa diff hai cột và unified','‹›',()=>{
        record.unified=!record.unified;renderGitHubCommitFile(record);const detail=ghHistoryContext?.detail;if(detail?.matches[detail.matchIndex]?.record===record)showGitHubCommitSearchMatch();
    }],['Xem tệp tại commit này','▧',()=>browseGitHubCommitFiles(file.path)]]) {
        const button=document.createElement('button');button.type='button';button.className='gh-history-icon-button';button.title=label;button.setAttribute('aria-label',label);button.textContent=text;
        if(text==='‹›'){button.disabled=file.patch===null;button.setAttribute('aria-pressed',String(!record.unified));}
        if(text==='▧'&&file.status==='removed'&&!ghHistoryContext?.detail?.parents?.length){button.disabled=true;button.title='Không có parent để đọc tệp đã xóa.';}
        button.addEventListener('click',event=>{event.preventDefault();event.stopPropagation();return handler();});actions.appendChild(button);
    }
    summary.appendChild(actions);
}

function renderGitHubCommitFile(record) {
    const file=record.file;const patch=file.patch||'';
    if(!record.parsed)record.parsed=parseGitHubCommitPatch(patch);
    const wasOpen=record.panel?.open!==false;
    let panel;
    if(record.unified&&file.patch!==null) {
        panel=document.createElement('details');panel.className='diff-file';
        const summary=document.createElement('summary');const name=document.createElement('strong');name.textContent=file.path;const counts=document.createElement('span');counts.className='muted';summary.append(name,counts);panel.appendChild(summary);
        const code=document.createElement('pre');code.className='gh-commit-unified';
        for(const line of record.parsed.lines){const span=document.createElement('span');span.className='gh-commit-unified-line '+(line.raw[0]==='+'?'added':line.raw[0]==='-'?'removed':'');span.dataset.side=line.side;span.dataset.line=String(line.number);span.textContent=line.raw;code.appendChild(span);}
        panel.appendChild(code);
    } else panel=renderFileDiff({...file,hunks:record.parsed.hunks},file.patch===null?'GitHub không cung cấp patch cho tệp nhị phân/tệp lớn này.':patch,null);
    panel.open=wasOpen;record.panel=panel;record.rendered=true;
    commitFileHeader(record,panel.querySelector('summary'));record.container.replaceChildren(panel);updateGitHubCommitSummary();
}

function appendGitHubCommitFile(detail,file) {
    if(detail.fileMap.has(file.path))return;
    const container=document.createElement('div');container.className='gh-commit-file-container';container.dataset.path=file.path;
    const record={file,container,panel:null,rendered:false,unified:false};detail.fileMap.set(file.path,record);$('gh-history-detail-files').appendChild(container);
    const large=file.patch!==null&&(file.patch.length>60000||(file.patch.match(/\n/g)||[]).length>400);
    if(file.patch!==null&&(large||detail.fileMap.size>20)) {
        const panel=document.createElement('details');panel.className='diff-file';panel.open=true;
        const summary=document.createElement('summary');const name=document.createElement('strong');name.textContent=file.path;const counts=document.createElement('span');counts.className='muted';summary.append(name,counts);commitFileHeader(record,summary);
        const button=document.createElement('button');button.type='button';button.className='btn gh-commit-load-diff';button.textContent='Load diff';button.addEventListener('click',()=>renderGitHubCommitFile(record));panel.append(summary,button);container.appendChild(panel);record.panel=panel;
    } else renderGitHubCommitFile(record);
}

function visibleGitHubCommitFiles() {
    const detail=ghHistoryContext?.detail;if(!detail)return [];
    const query=branchSearchText($('gh-history-detail-filter').value.trim());const state=$('gh-history-detail-file-state').value;
    return [...detail.fileMap.values()].filter(record=>(!state||record.file.status===state)&&(!query||branchSearchText(record.file.path+' '+(record.file.oldPath||'')).includes(query)));
}

function renderGitHubCommitTree() {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    const files=visibleGitHubCommitFiles();const tree=buildFileTree(files.map(record=>record.file.path));const query=$('gh-history-detail-filter').value.trim();const changedQuery=detail.treeQuery!==query;detail.treeQuery=query;
    function render(node,depth) {
        const list=document.createElement('ul');
        for(const file of [...node.files].sort((a,b)=>a.name.localeCompare(b.name,'vi'))) {
            const record=detail.fileMap.get(file.path);
            const {li,btn}=createTreeItem(8+depth*14,fileIconCode(file.path),file.name,{selected:detail.selectedPath===file.path,badge:{added:['+','gh-commit-additions'],removed:['−','gh-commit-deletions'],renamed:['R','muted'],modified:['M','muted']}[record.file.status]});
            btn.title=file.path+' · '+record.file.status;btn.setAttribute('aria-current',String(detail.selectedPath===file.path));btn.dataset.path=file.path;btn.addEventListener('click',()=>focusGitHubCommitFile(record));list.appendChild(li);
        }
        for(const [name,child] of [...node.dirs.entries()].sort((a,b)=>a[0].localeCompare(b[0],'vi'))) {
            if(!detail.knownDirs.has(child.path)||(query&&changedQuery)){detail.knownDirs.add(child.path);detail.expandedDirs.add(child.path);}
            const open=detail.expandedDirs.has(child.path);
            const {li,btn}=createTreeItem(8+depth*14,open?'default_folder_opened.svg':'default_folder.svg',name,{arrow:open?'▾':'▸'});
            btn.setAttribute('aria-expanded',String(open));btn.addEventListener('click',()=>{if(detail.expandedDirs.has(child.path))detail.expandedDirs.delete(child.path);else detail.expandedDirs.add(child.path);renderGitHubCommitTree();});list.appendChild(li);
            if(open)li.appendChild(render(child,depth+1));
        }
        return list;
    }
    const contents=render(tree,0);$('gh-history-detail-tree').replaceChildren(...contents.children);$('gh-history-detail-tree-empty').hidden=Boolean(files.length);
}

function focusGitHubCommitFile(record,scroll=true) {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    if(!record.rendered)renderGitHubCommitFile(record);
    const parts=record.file.path.split('/');for(let index=1;index<parts.length;index++)detail.expandedDirs.add(parts.slice(0,index).join('/'));
    detail.selectedPath=record.file.path;record.panel.open=true;renderGitHubCommitTree();
    if(scroll){record.panel.querySelector('summary').focus({preventScroll:true});record.container.scrollIntoView({block:'start'});}
}

function applyGitHubCommitFileFilters() {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    const visible=new Set(visibleGitHubCommitFiles().map(record=>record.file.path));
    for(const record of detail.fileMap.values())record.container.hidden=!visible.has(record.file.path);
    renderGitHubCommitTree();
    const filtered=$('gh-history-detail-filter').value.trim()||$('gh-history-detail-file-state').value;
    $('gh-history-detail-filter-status').textContent=filtered?visible.size+' / '+detail.fileMap.size+' loaded files match.':'';
    if($('gh-history-detail-search').value.trim())searchGitHubCommitCode();
}

function clearGitHubCommitSearch() {
    const detail=ghHistoryContext?.detail;
    if(detail){detail.matches=[];detail.matchIndex=-1;}
    for(const code of $('gh-history-detail-files').querySelectorAll('.gh-commit-code-match'))code.classList.remove('gh-commit-code-match');
    $('gh-history-detail-search-status').textContent='';$('gh-history-detail-search-prev').disabled=true;$('gh-history-detail-search-next').disabled=true;
}

function searchGitHubCommitCode() {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    clearGitHubCommitSearch();let query=$('gh-history-detail-search').value;if(!query)return;
    const matchCase=$('gh-history-detail-match-case').checked;if(!matchCase)query=query.toLocaleLowerCase();
    for(const record of visibleGitHubCommitFiles()) {
        if(record.file.patch===null)continue;
        if(!record.parsed)record.parsed=parseGitHubCommitPatch(record.file.patch);
        for(const line of record.parsed.lines)if((matchCase?line.text:line.text.toLocaleLowerCase()).includes(query))detail.matches.push({record,line});
    }
    const found=detail.matches.length;$('gh-history-detail-search-prev').disabled=!found;$('gh-history-detail-search-next').disabled=!found;
    if(!found){$('gh-history-detail-search-status').textContent='No matches in loaded patches.';return;}
    detail.matchIndex=0;showGitHubCommitSearchMatch();
}

function showGitHubCommitSearchMatch() {
    const detail=ghHistoryContext?.detail;const match=detail?.matches[detail.matchIndex];if(!match)return;
    for(const code of $('gh-history-detail-files').querySelectorAll('.gh-commit-code-match'))code.classList.remove('gh-commit-code-match');
    focusGitHubCommitFile(match.record,false);
    const selector='[data-side="'+match.line.side+'"][data-line="'+match.line.number+'"]';
    const target=match.record.panel.querySelector(selector);
    const code=match.record.unified?target:target?.nextElementSibling;
    if(code){code.classList.add('gh-commit-code-match');code.scrollIntoView({block:'center'});}else match.record.container.scrollIntoView({block:'start'});
    $('gh-history-detail-search-status').textContent=(detail.matchIndex+1)+' / '+detail.matches.length+' matching lines in loaded patches.';
}

$('gh-history-detail-filter').addEventListener('input',applyGitHubCommitFileFilters);
$('gh-history-detail-file-state').addEventListener('change',applyGitHubCommitFileFilters);
$('gh-history-detail-toggle-tree').addEventListener('click',()=>{
    const hidden=!$('gh-history-detail-sidebar').hidden;$('gh-history-detail-sidebar').hidden=hidden;$('gh-history-detail-toggle-tree').setAttribute('aria-expanded',String(!hidden));
    $('gh-history-detail-layout').classList[hidden?'add':'remove']('gh-commit-tree-hidden');
});
$('gh-history-detail-search-form').addEventListener('submit',event=>{event.preventDefault();searchGitHubCommitCode();});
$('gh-history-detail-search').addEventListener('input',()=>{clearGitHubCommitSearch();if($('gh-history-detail-search').value)$('gh-history-detail-search-status').textContent='Press Enter to search loaded patches.';});
for(const [id,direction] of [['gh-history-detail-search-prev',-1],['gh-history-detail-search-next',1]])$(id).addEventListener('click',()=>{
    const detail=ghHistoryContext?.detail;if(!detail?.matches.length)return;detail.matchIndex=(detail.matchIndex+direction+detail.matches.length)%detail.matches.length;showGitHubCommitSearchMatch();
});
$('gh-history-detail-match-case').addEventListener('change',searchGitHubCommitCode);
$('gh-history-detail-wrap').addEventListener('change',()=>{$('gh-history-detail-files').classList[$('gh-history-detail-wrap').checked?'remove':'add']('gh-commit-nowrap');});
