'use strict';

function renderGitHubLabels() {
    const context=ghIssueContext;if(!context)return;
    const archived=context.labelState==='archived';
    const query=branchSearchText($('gh-label-query').value.trim());
    const labels=context.labels.filter(label=>label.archived===archived&&branchSearchText(label.name+' '+label.description).includes(query));
    labels.sort((a,b)=>a.name.localeCompare(b.name,'vi',{sensitivity:'base'})*($('gh-label-sort').value==='reverse'?-1:1));
    $('gh-label-list').replaceChildren();
    $('gh-label-active-count').textContent=String(context.labels.filter(label=>!label.archived).length);
    $('gh-label-archived-count').textContent=String(context.labels.filter(label=>label.archived).length);
    $('gh-label-active-tab').setAttribute('aria-pressed',String(!archived));$('gh-label-archived-tab').setAttribute('aria-pressed',String(archived));
    $('gh-label-new').disabled=context.busy||!context.labelsWritable;
    for(const label of labels){
        const row=document.createElement('li');row.className='gh-label-row';
        const name=document.createElement('div');name.className='gh-label-name';name.appendChild(issueLabelPill(label));
        const description=document.createElement('span');description.className='muted gh-label-description';description.textContent=label.description;
        const menu=document.createElement('details');menu.className='gh-label-menu';
        const summary=document.createElement('summary');summary.textContent='⋯';summary.setAttribute('aria-label','Thao tác label '+label.name);
        const actions=document.createElement('div');actions.className='gh-label-menu-actions';
        for(const [action,title] of [['edit','Edit'],['archive',label.archived?'Unarchive':'Archive'],['delete','Delete']]){
            const button=document.createElement('button');button.type='button';button.className=action==='delete'?'btn btn-danger':'btn';button.textContent=title;button.disabled=context.busy||!context.labelsWritable;
            button.addEventListener('click',()=>{
                menu.open=false;
                if(action==='edit')openLabelEditor(label);
                else if(action==='archive')saveGitHubLabel({...label,archived:!label.archived},label.name,false);
                else confirmDeleteLabel(label);
            });actions.appendChild(button);
        }
        menu.append(summary,actions);row.append(name,description,menu);$('gh-label-list').appendChild(row);
    }
    $('gh-label-status').hidden=labels.length>0;
    $('gh-label-status').textContent=labels.length?'':'Không có label phù hợp.';
}

async function loadGitHubLabels() {
    const context=ghIssueContext;if(!context)return;
    const seq=++context.labelSeq;
    context.labelsWritable=false;$('gh-label-new').disabled=true;
    $('gh-label-list').replaceChildren();$('gh-label-status').hidden=false;$('gh-label-status').textContent='Đang tải Labels…';
    hideMsg($('gh-issues-error'));
    try{
        const data=await api('/api/github/labels?'+new URLSearchParams({owner:context.owner,repo:context.repo}));
        if(context!==ghIssueContext||seq!==context.labelSeq)return;
        context.labels=data.labels;context.labelsWritable=data.canWrite;renderGitHubLabels();
    }catch(error){if(context===ghIssueContext&&seq===context.labelSeq){$('gh-label-status').textContent='Không tải được Labels.';showMsg($('gh-issues-error'),error.message,true);}}
}

function previewGitHubLabel() {
    const color=$('gh-label-color').value.replace(/^#/,'');
    $('gh-label-preview').replaceChildren(issueLabelPill({name:$('gh-label-name').value||'Label preview',color}));
    if(/^[a-f0-9]{6}$/i.test(color))$('gh-label-color-picker').value='#'+color;
}
function openLabelEditor(label=null) {
    const context=ghIssueContext;if(!context?.labelsWritable||context.busy)return;
    context.labelEditing=label?{...label}:null;
    $('gh-label-save').disabled=false;$('gh-label-cancel').disabled=false;
    for(const id of ['gh-label-name','gh-label-description','gh-label-color','gh-label-color-picker','gh-label-archived'])$(id).disabled=false;
    $('gh-label-editor-title').textContent=label?'Edit label':'New label';
    $('gh-label-name').value=label?.name||'';$('gh-label-description').value=label?.description||'';$('gh-label-color').value=label?.color||'0969da';
    $('gh-label-archived').checked=Boolean(label?.archived);$('gh-label-archived').parentElement.hidden=!label;
    hideMsg($('gh-label-form-error'));previewGitHubLabel();$('gh-label-editor').showModal();$('gh-label-name').focus();
}

async function saveGitHubLabel(label, original=null, dialog=true) {
    const context=ghIssueContext;if(!context?.labelsWritable||context.busy)return;
    context.busy=true;$('gh-label-save').disabled=true;$('gh-label-cancel').disabled=true;
    for(const id of ['gh-label-name','gh-label-description','gh-label-color','gh-label-color-picker','gh-label-archived'])$(id).disabled=true;
    hideMsg($('gh-label-form-error'));hideMsg($('gh-issues-error'));renderGitHubLabels();
    try{
        await api('/api/github/labels/'+(original===null?'create':'update'),{owner:context.owner,repo:context.repo,...label,...(original===null?{}:{original})});
        if(context!==ghIssueContext)return;
        if(dialog)$('gh-label-editor').close();
        showMsg($('gh-issues-result'),'Đã lưu label '+label.name+'.');
        context.busy=false;await loadGitHubLabels();loadIssueOptions();
    }catch(error){if(context===ghIssueContext)showMsg($(dialog?'gh-label-form-error':'gh-issues-error'),error.message,true);}
    finally{context.busy=false;if(context===ghIssueContext){$('gh-label-save').disabled=false;$('gh-label-cancel').disabled=false;for(const id of ['gh-label-name','gh-label-description','gh-label-color','gh-label-color-picker','gh-label-archived'])$(id).disabled=false;if(context.labelsWritable)renderGitHubLabels();}}
}
function confirmDeleteLabel(label) {
    const context=ghIssueContext;if(!context?.labelsWritable||context.busy)return;
    context.labelDeleting={...label};
    $('gh-label-delete-confirm').disabled=false;$('gh-label-delete-cancel').disabled=false;
    $('gh-label-delete-message').textContent=`Xóa label “${label.name}” khỏi ${context.owner}/${context.repo}? Label cũng sẽ bị gỡ khỏi các issue và pull request đang sử dụng.`;
    hideMsg($('gh-label-delete-error'));$('gh-label-delete-dialog').showModal();
}
$('gh-label-new').addEventListener('click',()=>openLabelEditor());
$('gh-label-refresh').addEventListener('click',loadGitHubLabels);
$('gh-label-query').addEventListener('input',renderGitHubLabels);$('gh-label-sort').addEventListener('change',renderGitHubLabels);
for(const state of ['active','archived'])$('gh-label-'+state+'-tab').addEventListener('click',()=>{if(ghIssueContext){ghIssueContext.labelState=state;renderGitHubLabels();}});
for(const id of ['gh-label-name','gh-label-color'])$(id).addEventListener('input',previewGitHubLabel);
$('gh-label-color-picker').addEventListener('input',()=>{$('gh-label-color').value=$('gh-label-color-picker').value.slice(1);previewGitHubLabel();});
$('gh-label-form').addEventListener('submit',event=>{
    event.preventDefault();const context=ghIssueContext;if(!context)return;
    saveGitHubLabel({name:$('gh-label-name').value.trim(),description:$('gh-label-description').value,color:$('gh-label-color').value.replace(/^#/,''),archived:$('gh-label-archived').checked},context.labelEditing?.name??null);
});
$('gh-label-cancel').addEventListener('click',()=>{if(!ghIssueContext?.busy)$('gh-label-editor').close();});
$('gh-label-delete-cancel').addEventListener('click',()=>{if(!ghIssueContext?.busy)$('gh-label-delete-dialog').close();});
for(const id of ['gh-label-editor','gh-label-delete-dialog'])$(id).addEventListener('cancel',event=>{if(ghIssueContext?.busy)event.preventDefault();});
$('gh-label-delete-form').addEventListener('submit',async event=>{
    event.preventDefault();const context=ghIssueContext;const label=context?.labelDeleting;if(!context?.labelsWritable||!label||context.busy)return;
    context.busy=true;$('gh-label-delete-confirm').disabled=true;$('gh-label-delete-cancel').disabled=true;hideMsg($('gh-label-delete-error'));
    try{
        await api('/api/github/labels/delete',{owner:context.owner,repo:context.repo,name:label.name});
        if(context!==ghIssueContext)return;
        $('gh-label-delete-dialog').close();showMsg($('gh-issues-result'),'Đã xóa label '+label.name+'.');
        context.draft?.labels.delete(label.name);context.busy=false;await loadGitHubLabels();loadIssueOptions();
    }catch(error){if(context===ghIssueContext)showMsg($('gh-label-delete-error'),error.message,true);}
    finally{context.busy=false;if(context===ghIssueContext){$('gh-label-delete-confirm').disabled=false;$('gh-label-delete-cancel').disabled=false;}}
});
