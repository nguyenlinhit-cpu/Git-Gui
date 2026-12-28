'use strict';

let ghBranchContext = null;
let ghBranchRequest = 0;
let ghBranchBusy = false;
let ghBranchPending = null;

function resetGitHubBranches() {
    ghBranchRequest++;
    ghBranchContext = null;
    ghBranchPending = null;
    $('gh-branches-panel').hidden = true;
    if ($('gh-branch-dialog').open) $('gh-branch-dialog').close();
}

function syncGitHubBranchControls() {
    const context = ghBranchContext;
    const writable = Boolean(context?.canWrite && context.branches.length);
    $('github-branch-btn').disabled = ghBranchBusy || !ghActiveRepo;
    $('gh-branches-refresh').disabled = ghBranchBusy;
    $('gh-branch-show-create').disabled = ghBranchBusy || !writable;
    $('gh-branch-show-merge').disabled = ghBranchBusy || !writable;
    $('gh-branch-create-submit').disabled = ghBranchBusy || !writable;
    for (const id of ['gh-branch-create-source', 'gh-branch-merge-source', 'gh-branch-merge-target']) $(id).disabled = ghBranchBusy || !writable;
    $('gh-branch-new-name').disabled = ghBranchBusy;
    $('gh-branch-dialog-confirm').disabled = ghBranchBusy;
    $('gh-branch-dialog-cancel').disabled = ghBranchBusy;
    $('gh-branch-rename-name').disabled = ghBranchBusy;
    syncGitHubBranchPickers();
    updateGitHubMergeDirection();
}

function updateGitHubMergeDirection() {
    const source = $('gh-branch-merge-source').value;
    const target = $('gh-branch-merge-target').value;
    $('gh-branch-merge-direction').textContent = source && target ? `Gộp ${source} → ${target}` : 'Chọn nhánh nguồn và nhánh đích.';
    $('gh-branch-merge-submit').disabled = ghBranchBusy || !ghBranchContext?.canWrite || !source || !target || source === target;
}

function renderGitHubBranchList() {
    const context = ghBranchContext;
    if (!context) return;
    const list = $('gh-branches-list');
    list.replaceChildren();
    if (!context.loaded) return;
    const query = branchSearchText($('gh-branches-filter').value.trim());
    const filtered = context.branches.filter(branch => branchSearchText(branch.name).includes(query));
    $('gh-branches-summary').textContent = `${filtered.length} / ${context.branches.length} nhánh`;
    for (const branch of filtered) {
        const row = document.createElement('li');
        row.className = 'gh-branch-row';
        const name = document.createElement('strong');
        name.className = 'gh-branch-name';
        name.textContent = branch.name;
        row.appendChild(name);
        for (const label of [branch.name === context.defaultBranch ? 'Mặc định' : '', branch.protected ? 'Được bảo vệ' : '']) {
            if (!label) continue;
            const badge = document.createElement('span');
            badge.className = 'gh-branch-badge';
            badge.textContent = label;
            row.appendChild(badge);
        }
        const actions = document.createElement('div');
        actions.className = 'gh-branch-row-actions';
        for (const [action, text] of [['rename', 'Đổi tên'], ['delete', 'Xóa'], ['default', 'Đặt làm mặc định']]) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = action === 'delete' ? 'btn btn-danger' : 'btn';
            button.textContent = text;
            button.setAttribute('aria-label', `${text} nhánh ${branch.name}`);
            const restricted = action === 'delete' ? branch.protected || branch.name === context.defaultBranch
                : action === 'default' ? !context.canAdmin || branch.name === context.defaultBranch
                : (branch.protected || branch.name === context.defaultBranch) && !context.canAdmin;
            button.disabled = ghBranchBusy || !context.canWrite || restricted;
            if (restricted) button.title = action === 'delete' ? 'Không xóa nhánh mặc định hoặc nhánh được bảo vệ.'
                : action === 'default' ? branch.name === context.defaultBranch ? 'Nhánh này đang là mặc định.' : 'Cần quyền quản trị để đổi nhánh mặc định.'
                : 'Cần quyền quản trị để đổi tên nhánh này.';
            button.addEventListener('click', () => confirmGitHubBranchAction(action, {name: branch.name}));
            actions.appendChild(button);
        }
        row.appendChild(actions);
        list.appendChild(row);
    }
    if (!filtered.length) {
        const empty = document.createElement('li');
        empty.className = 'gh-branch-row muted';
        empty.textContent = context.branches.length ? 'Không tìm thấy nhánh phù hợp.' : 'Repo chưa có nhánh. Hãy tạo commit đầu tiên trước.';
        list.appendChild(empty);
    }
}

async function loadGitHubBranches() {
    const context = ghBranchContext;
    if (!context || ghBranchBusy) return;
    const seq = ++ghBranchRequest;
    context.canWrite = false;
    syncGitHubBranchControls();
    renderGitHubBranchList();
    $('gh-branches-summary').textContent = 'Đang tải nhánh từ GitHub…';
    hideMsg($('gh-branches-error'));
    try {
        const data = await api('/api/github/branches?' + new URLSearchParams({owner: context.owner, repo: context.repo}));
        if (context !== ghBranchContext || seq !== ghBranchRequest) return;
        const firstLoad = !context.loaded;
        Object.assign(context, data, {loaded: true});
        const names = data.branches.map(branch => branch.name);
        if (!names.includes(context.branch)) context.branch = names.includes(data.defaultBranch) ? data.defaultBranch : names[0] || '';
        if (ghActiveRepo?.owner === context.owner && ghActiveRepo?.repo === context.repo) ghActiveRepo.branch = context.branch;
        for (const id of ['gh-detail-branch', 'gh-push-branch', 'gh-branch-create-source', 'gh-branch-merge-source', 'gh-branch-merge-target']) {
            const select = $(id);
            const previous = firstLoad ? '' : select.value;
            select.replaceChildren(...names.map(name => new Option(name, name)));
            select.value = names.includes(previous) ? previous : context.branch;
        }
        $('gh-detail-branch').value = context.branch;
        $('gh-detail-branches-count').textContent = `${names.length} Branches`;
        if ($('gh-branch-merge-source').value === $('gh-branch-merge-target').value && names.length > 1) {
            $('gh-branch-merge-source').value = names.find(name => name !== $('gh-branch-merge-target').value);
        }
        renderGitHubBranchList();
        if (!data.canWrite) showMsg($('gh-branches-error'), 'Bạn chỉ có quyền xem nhánh hoặc repository đang được lưu trữ.', true);
    } catch (error) {
        if (context !== ghBranchContext || seq !== ghBranchRequest) return;
        context.loaded = false;
        context.branches = [];
        $('gh-branches-list').replaceChildren();
        $('gh-branches-summary').textContent = 'Không tải được danh sách nhánh.';
        showMsg($('gh-branches-error'), error.message, true);
    } finally {
        if (context === ghBranchContext && seq === ghBranchRequest) syncGitHubBranchControls();
    }
}

function confirmGitHubBranchAction(action, payload) {
    const context = ghBranchContext;
    if (!context?.canWrite || ghBranchBusy) return;
    ghBranchPending = {context, action, payload};
    const titles = {rename: 'Đổi tên nhánh', delete: 'Xóa nhánh', merge: 'Gộp nhánh', default: 'Đặt làm mặc định'};
    $('gh-branch-dialog-title').textContent = titles[action];
    $('gh-branch-dialog-message').textContent = action === 'merge'
        ? `${context.owner}/${context.repo}\nGộp thay đổi từ “${payload.source}” vào “${payload.target}”?`
        : action === 'default' ? `${context.owner}/${context.repo}\nĐặt “${payload.name}” làm nhánh mặc định thay cho “${context.defaultBranch}”?`
        : `${context.owner}/${context.repo}\n${titles[action]} “${payload.name}” trên GitHub?`;
    $('gh-branch-rename-wrap').hidden = action !== 'rename';
    $('gh-branch-rename-name').required = action === 'rename';
    $('gh-branch-rename-name').value = payload.name || '';
    $('gh-branch-dialog-confirm').textContent = action === 'delete' ? 'Xóa nhánh' : 'Xác nhận';
    $('gh-branch-dialog-confirm').className = action === 'delete' ? 'btn btn-danger' : 'btn btn-primary';
    hideMsg($('gh-branch-dialog-error'));
    $('gh-branch-dialog').showModal();
    if (action === 'rename') $('gh-branch-rename-name').focus();
}

async function mutateGitHubBranch(action, payload, context, dialog = false) {
    if (ghBranchBusy || context !== ghBranchContext || !context.canWrite) return;
    ghBranchBusy = true;
    syncGitHubBranchControls();
    renderGitHubBranchList();
    hideMsg($('gh-branches-error'));
    hideMsg($('gh-branches-result'));
    hideMsg($('gh-branch-dialog-error'));
    try {
        const {branch} = await api('/api/github/branches/' + action, {owner: context.owner, repo: context.repo, ...payload});
        if (context !== ghBranchContext) return;
        if (action === 'rename' && context.branch === branch.oldName) context.branch = branch.name;
        if (action === 'delete' && context.branch === branch.name) context.branch = branch.defaultBranch;
        const message = action === 'create' ? `Đã tạo nhánh ${branch.name}.`
            : action === 'rename' ? `Đã đổi tên ${branch.oldName} → ${branch.name}.`
            : action === 'delete' ? `Đã xóa nhánh ${branch.name}.`
            : action === 'default' ? `Nhánh mặc định: ${branch.name}.`
            : branch.merged ? `Đã gộp ${branch.source} → ${branch.target}.` : `${branch.target} đã có toàn bộ thay đổi của ${branch.source}.`;
        showMsg($('gh-branches-result'), message);
        setStatus('ok', message);
        if (dialog) {
            $('gh-branch-dialog').close();
            ghBranchPending = null;
        }
        if (action === 'create') $('gh-branch-new-name').value = '';
        ghBranchBusy = false;
        await loadGitHubBranches();
    } catch (error) {
        if (context === ghBranchContext) showMsg($(dialog ? 'gh-branch-dialog-error' : 'gh-branches-error'), error.message, true);
    } finally {
        ghBranchBusy = false;
        if (ghBranchContext) {
            syncGitHubBranchControls();
            renderGitHubBranchList();
        } else $('github-branch-btn').disabled = !ghActiveRepo;
    }
}

$('github-branch-btn').addEventListener('click', () => {
    if (!ghAuthenticated || !ghActiveRepo || ghActiveRepo.isOwner === false || ghBranchBusy) return;
    if (typeof resetGitHubCollaborators === 'function') resetGitHubCollaborators();
    if (typeof resetGitHubHistory === 'function') resetGitHubHistory();
    if (typeof resetGitHubIssues === 'function') resetGitHubIssues();
    resetGitHubBranches();
    if (typeof resetGitHubPush === 'function') resetGitHubPush();
    $('gh-push-panel').hidden = true;
    $('gh-repo-detail').hidden = true;
    $('gh-create-panel').hidden = true;
    $('gh-branches-panel').hidden = false;
    ghBranchContext = {owner: ghActiveRepo.owner, repo: ghActiveRepo.repo, branch: ghActiveRepo.branch, branches: [], canWrite: false};
    $('gh-branches-repo').textContent = `${ghActiveRepo.owner}/${ghActiveRepo.repo}`;
    $('gh-branches-filter').value = '';
    hideMsg($('gh-branches-result'));
    $('gh-branch-create-form').hidden = true;
    $('gh-branch-merge-form').hidden = true;
    $('gh-branch-show-create').setAttribute('aria-expanded', 'false');
    $('gh-branch-show-merge').setAttribute('aria-expanded', 'false');
    loadGitHubBranches();
});
$('gh-branches-back').addEventListener('click', () => {
    if (ghBranchContext) openGitHubRepo(ghBranchContext.owner, ghBranchContext.repo, ghBranchContext.branch || null);
});
$('gh-branches-refresh').addEventListener('click', loadGitHubBranches);
$('gh-branches-filter').addEventListener('input', renderGitHubBranchList);
for (const action of ['create', 'merge']) {
    $('gh-branch-show-' + action).addEventListener('click', () => {
        for (const name of ['create', 'merge']) {
            const form = $('gh-branch-' + name + '-form');
            form.hidden = name === action ? !form.hidden : true;
            $('gh-branch-show-' + name).setAttribute('aria-expanded', String(!form.hidden));
        }
        if (action === 'create' && !$('gh-branch-create-form').hidden) $('gh-branch-new-name').focus();
    });
}
for (const id of ['gh-branch-merge-source', 'gh-branch-merge-target']) $(id).addEventListener('change', updateGitHubMergeDirection);
$('gh-branch-create-form').addEventListener('submit', event => {
    event.preventDefault();
    if (ghBranchContext) mutateGitHubBranch('create', {name: $('gh-branch-new-name').value.trim(), source: $('gh-branch-create-source').value}, ghBranchContext);
});
$('gh-branch-merge-form').addEventListener('submit', event => {
    event.preventDefault();
    const source = $('gh-branch-merge-source').value;
    const target = $('gh-branch-merge-target').value;
    if (!source || !target || source === target) return;
    confirmGitHubBranchAction('merge', {source, target});
});
$('gh-branch-confirm-form').addEventListener('submit', event => {
    event.preventDefault();
    if (!ghBranchPending || ghBranchBusy) return;
    const {context, action, payload} = ghBranchPending;
    const values = action === 'rename' ? {...payload, newName: $('gh-branch-rename-name').value.trim()} : payload;
    mutateGitHubBranch(action, values, context, true);
});
$('gh-branch-dialog-cancel').addEventListener('click', () => {
    if (!ghBranchBusy) { ghBranchPending = null; $('gh-branch-dialog').close(); }
});
$('gh-branch-dialog').addEventListener('cancel', event => {
    if (ghBranchBusy) event.preventDefault(); else ghBranchPending = null;
});
