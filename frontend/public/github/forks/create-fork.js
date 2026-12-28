'use strict';

let ghForkContext = null;

function syncGitHubRepoActions(repo) {
    const ready = Boolean(ghAuthenticated && repo);
    const owned = ready && repo.isOwner === true;
    const canPush = ready && repo.canPush === true;
    $('github-push-btn').hidden = !canPush;
    if (!canPush) $('github-push-btn').disabled = true;
    for (const id of ['github-branch-btn', 'github-manage-wrap']) $(id).hidden = !owned;
    $('github-branch-btn').disabled = !owned;
    $('github-manage-btn').disabled = !owned;
    $('github-issue-btn').disabled = !ready;
    $('github-fork-btn').hidden = !ready || owned;
    $('github-fork-btn').disabled = !ready || owned || repo.canFork === false;
    $('github-fork-btn').title = ready && repo.canFork === false ? 'Repository này không cho phép fork.' : 'Tạo fork của repository này';
    if (!owned) {
        if (typeof closeGitHubManageMenu === 'function') closeGitHubManageMenu();
    }
}

function resetGitHubFork() {
    if (ghForkContext) clearTimeout(ghForkContext.timer);
    ghForkContext = null;
    $('gh-fork-panel').hidden = true;
}

function syncForkControls(context) {
    if (context !== ghForkContext) return;
    $('gh-fork-fields').disabled = context.loading || context.busy || !context.options || Boolean(context.accepted);
    $('gh-fork-submit').disabled = context.loading || context.busy || !context.options || Boolean(context.accepted);
    $('gh-fork-submit').hidden = Boolean(context.accepted);
    $('gh-fork-submit').textContent = context.busy ? 'Đang gửi yêu cầu fork…' : 'Create fork';
    $('gh-fork-back').disabled = context.busy;
    $('gh-fork-options-retry').disabled = context.loading || context.busy;
    $('gh-fork-check').disabled = context.checking;
}

async function loadForkOptions(context) {
    if (context !== ghForkContext || context.loading || context.accepted) return;
    context.loading = true;
    hideMsg($('gh-fork-error'));
    $('gh-fork-loading').textContent = 'Đang tải thông tin fork…';
    $('gh-fork-options-retry').hidden = true;
    syncForkControls(context);
    try {
        const data = await api('/api/github/fork-options?' + new URLSearchParams({ owner: context.owner, repo: context.repo }));
        if (context !== ghForkContext) return;
        context.options = data;
        $('gh-fork-owner').replaceChildren(...data.owners.map(owner => new Option(owner.login + (owner.type === 'Organization' ? ' (Tổ chức)' : ''), owner.login)));
        $('gh-fork-name').value = data.source.name;
        $('gh-fork-description').value = data.source.description;
        $('gh-fork-default-label').textContent = 'Copy the ' + data.source.defaultBranch + ' branch only';
        $('gh-fork-visibility').textContent = data.source.private ? 'Fork giữ chế độ Private và tuân theo chính sách của repo nguồn.' : 'Fork của repository Public sẽ là Public.';
        if (data.warning) showMsg($('gh-fork-warning'), data.warning);
        $('gh-fork-loading').textContent = '';
        $('gh-fork-name').focus();
    } catch (error) {
        if (context !== ghForkContext) return;
        showMsg($('gh-fork-error'), error.message, true);
        $('gh-fork-loading').textContent = '';
        $('gh-fork-options-retry').hidden = false;
    } finally {
        context.loading = false;
        syncForkControls(context);
    }
}

async function checkGitHubFork(context) {
    if (context !== ghForkContext || !context.accepted || context.checking || !ghAuthenticated) return;
    clearTimeout(context.timer);
    context.checking = true;
    $('gh-fork-check').hidden = true;
    hideMsg($('gh-fork-error'));
    syncForkControls(context);
    const target = context.accepted.repository;
    try {
        const data = await api('/api/github/forks/status?' + new URLSearchParams({owner: context.owner, repo: context.repo, destination: target.owner, name: target.name, id: target.id}));
        if (context !== ghForkContext || !ghAuthenticated) return;
        if (data.ready) {
            context.ready = true;
            $('gh-fork-progress').textContent = 'Fork đã sẵn sàng: ' + target.owner + '/' + target.name;
            if (!context.accepted.warning) return openGitHubRepo(target.owner, target.name);
            $('gh-fork-open').hidden = false;
        } else if (++context.attempts < 20) {
            $('gh-fork-progress').textContent = 'GitHub đang chuẩn bị fork ' + target.owner + '/' + target.name + '…';
            context.timer = setTimeout(() => checkGitHubFork(context), 2000);
        } else {
            $('gh-fork-progress').textContent = 'GitHub đã nhận yêu cầu và vẫn đang chuẩn bị fork. Có thể kiểm tra lại sau; không cần tạo lại.';
            $('gh-fork-check').hidden = false;
        }
    } catch (error) {
        if (context !== ghForkContext) return;
        showMsg($('gh-fork-error'), 'Yêu cầu fork đã được nhận. Chưa kiểm tra được trạng thái: ' + error.message, true);
        $('gh-fork-check').hidden = false;
    } finally {
        context.checking = false;
        syncForkControls(context);
    }
}

$('github-fork-btn').addEventListener('click', () => {
    if (!ghAuthenticated || !ghActiveRepo || ghActiveRepo.isOwner === true || ghActiveRepo.canFork === false || ghForkContext) return;
    const active = ghActiveRepo;
    for (const reset of [typeof resetGitHubHistory === 'function' ? resetGitHubHistory : null, typeof resetGitHubIssues === 'function' ? resetGitHubIssues : null, typeof resetGitHubBranches === 'function' ? resetGitHubBranches : null, typeof resetGitHubPush === 'function' ? resetGitHubPush : null, typeof resetGitHubCollaborators === 'function' ? resetGitHubCollaborators : null]) if (reset) reset();
    for (const id of ['gh-repo-detail', 'gh-repos-panel', 'gh-create-panel', 'gh-push-panel']) $(id).hidden = true;
    if (typeof closeGitHubSuggestions === 'function') closeGitHubSuggestions();
    $('gh-fork-panel').hidden = false;
    $('gh-fork-source').textContent = 'Fork từ ' + active.owner + '/' + active.repo;
    $('gh-fork-default-only').checked = true;
    $('gh-fork-progress').textContent = '';
    $('gh-fork-check').hidden = true;
    $('gh-fork-open').hidden = true;
    hideMsg($('gh-fork-warning'));
    const context = { owner: active.owner, repo: active.repo, loading: false, busy: false, options: null, accepted: null, checking: false, attempts: 0, timer: null };
    ghForkContext = context;
    return loadForkOptions(context);
});
$('gh-fork-options-retry').addEventListener('click', () => { if (ghForkContext) return loadForkOptions(ghForkContext); });
$('gh-fork-back').addEventListener('click', () => {
    const context = ghForkContext;
    if (!context || context.busy) return;
    return openGitHubRepo(context.owner, context.repo);
});
$('gh-fork-form').addEventListener('submit', async event => {
    event.preventDefault();
    const context = ghForkContext;
    if (!context || context.loading || context.busy || context.accepted || !context.options || !ghAuthenticated) return;
    context.busy = true;
    hideMsg($('gh-fork-error'));
    syncForkControls(context);
    try {
        const data = await api('/api/github/forks/create', {owner: context.owner, repo: context.repo,
            destination: $('gh-fork-owner').value, name: $('gh-fork-name').value.trim(), description: $('gh-fork-description').value, defaultBranchOnly: $('gh-fork-default-only').checked});
        ghReposLoaded = false;
        if (context !== ghForkContext || !ghAuthenticated) return;
        context.accepted = data;
        $('gh-fork-progress').textContent = data.existing ? 'Đã có fork này. Đang kiểm tra để mở…' : 'GitHub đã nhận yêu cầu. Đang chuẩn bị fork…';
        if (data.warning) showMsg($('gh-fork-warning'), data.warning);
        syncForkControls(context);
        await checkGitHubFork(context);
    } catch (error) {
        if (context === ghForkContext) showMsg($('gh-fork-error'), error.message, true);
    } finally {
        context.busy = false;
        syncForkControls(context);
    }
});
$('gh-fork-check').addEventListener('click', () => {
    if (!ghForkContext) return;
    ghForkContext.attempts = 0;
    return checkGitHubFork(ghForkContext);
});
$('gh-fork-open').addEventListener('click', () => {
    if (!ghForkContext?.ready) return;
    const target = ghForkContext.accepted.repository;
    return openGitHubRepo(target.owner, target.name);
});
