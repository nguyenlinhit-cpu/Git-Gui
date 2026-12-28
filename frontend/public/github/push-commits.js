'use strict';

let ghPushSeq = 0;
let ghPushStatusSeq = 0;
let ghPushSnapshot = null;
let ghPushBusy = false;
let ghPushFileScope = 'all';

function selectedGitHubPushFiles() {
    if (!ghPushSnapshot) return [];
    if (ghPushFileScope === 'all') return ghPushSnapshot.files;
    if (ghPushFileScope === 'single') return ghPushSnapshot.files.filter(path => path === $('gh-push-single').value);
    return [...$('gh-push-tree').querySelectorAll('input[data-path]:checked')].map(input => input.dataset.path);
}

function updateGitHubPushSelection() {
    const files = selectedGitHubPushFiles();
    $('gh-push-single-wrap').hidden = ghPushFileScope !== 'single';
    $('gh-push-tree').hidden = ghPushFileScope !== 'multiple';
    $('gh-push-selection-count').textContent = `Đã chọn ${files.length} / ${ghPushSnapshot?.files.length || 0} tệp`;
    const conflict = files.some(path => ghPushSnapshot?.conflicts?.includes(path));
    $('gh-push-send').disabled = ghPushBusy || !ghPushSnapshot?.canPush || !files.length || conflict;
    if (conflict) $('gh-push-selection-count').textContent += ' · Có tệp đã thay đổi trên remote; hãy đồng bộ hoặc bỏ chọn tệp đó.';
}

$('gh-push-file-modes').querySelectorAll('[data-push-file-scope]').forEach(button => {
    button.addEventListener('click', () => {
        if (ghPushBusy) return;
        ghPushFileScope = button.dataset.pushFileScope;
        $('gh-push-file-modes').querySelectorAll('[data-push-file-scope]').forEach(item => {
            item.classList.toggle('active', item === button);
            item.setAttribute('aria-pressed', String(item === button));
        });
        updateGitHubPushSelection();
    });
});
$('gh-push-single').addEventListener('change', updateGitHubPushSelection);
$('gh-push-tree').addEventListener('change', updateGitHubPushSelection);

function resetGitHubPush() {
    ghPushSeq++;
    ghPushStatusSeq++;
    ghPushSnapshot = null;
    $('github-push-btn').disabled = true;
    $('gh-push-send').disabled = true;
    updateGitHubPushSelection();
}

async function refreshGitHubPushStatus() {
    const seq = ++ghPushStatusSeq;
    const button = $('github-push-btn');
    button.disabled = true;
    if (!repoCwd || !ghActiveRepo || ghActiveRepo.canPush !== true || !ghAuthenticated) {
        button.title = 'Mở repo trên máy và đăng nhập GitHub trước khi push.';
        return;
    }
    const cwd = repoCwd;
    const active = ghActiveRepo;
    try {
        const { preview } = await api('/api/github/push-status?' + new URLSearchParams({cwd, owner: active.owner, repo: active.repo, branch: active.branch || ''}));
        if (seq !== ghPushStatusSeq || cwd !== repoCwd || active !== ghActiveRepo) return;
        button.disabled = ghPushBusy;
        button.title = preview.diverged ? 'Nhánh đích có commit mới; hãy đồng bộ lịch sử.'
            : preview.canPush ? `${preview.files.length} tệp chưa gửi (theo dữ liệu remote trên máy).` : 'Nhánh này đã đồng bộ. Mở Push để chọn nhánh khác.';
    } catch (error) {
        if (seq === ghPushStatusSeq) button.title = error.message;
    }
}

async function loadGitHubPushPreview() {
    if (ghPushBusy || !repoCwd || !ghActiveRepo) return;
    const seq = ++ghPushSeq;
    const cwd = repoCwd;
    const active = ghActiveRepo;
    ghPushSnapshot = null;
    $('gh-push-send').disabled = true;
    $('gh-push-preview').disabled = true;
    $('gh-push-summary').textContent = 'Đang kiểm tra nhánh đích…';
    $('gh-push-tree').replaceChildren();
    $('gh-push-single').replaceChildren();
    updateGitHubPushSelection();
    $('gh-push-messages').value = '';
    $('gh-push-files').textContent = '';
    hideMsg($('gh-push-error'));
    hideMsg($('gh-push-result'));
    try {
        const { preview } = await api('/api/github/push-preview', {
            cwd, owner: active.owner, repo: active.repo, branch: $('gh-push-branch').value.trim(),
        });
        if (seq !== ghPushSeq || cwd !== repoCwd || active !== ghActiveRepo) return;
        ghPushSnapshot = {cwd, owner: active.owner, repo: active.repo, ...preview};
        $('gh-push-summary').textContent = `${active.owner}/${active.repo} · Nhánh đích: ${preview.branch} · ${preview.files.length} tệp có thể chọn`;
        $('gh-push-messages').value = preview.latestMessage ?? preview.commits.find(commit => commit.hash === preview.head)?.message ?? '';
        $('gh-push-files').textContent = preview.files.join('\n');
        $('gh-push-files-summary').textContent = `${preview.files.length} tệp thay đổi đã commit trên máy`;
        $('gh-push-single').replaceChildren(...preview.files.map(path => new Option(path, path)));
        $('gh-push-tree').replaceChildren(renderRestoreTree(buildFileTree(preview.files)));
        updateGitHubPushSelection();
        if (preview.diverged) showMsg($('gh-push-error'), 'Nhánh đích có commit mới. Hãy đồng bộ lịch sử ở repo trên máy trước khi push.', true);
        else if (!preview.canPush) $('gh-push-summary').textContent += ' · Không có tệp mới để gửi.';
    } catch (error) {
        if (seq === ghPushSeq) {
            $('gh-push-summary').textContent = 'Chưa tải được bản xem trước.';
            showMsg($('gh-push-error'), error.message, true);
        }
    } finally {
        if (seq === ghPushSeq) $('gh-push-preview').disabled = false;
    }
}

$('github-push-btn').addEventListener('click', () => {
    if (!repoCwd || !ghActiveRepo || ghActiveRepo.canPush !== true || ghPushBusy) return;
    if (typeof resetGitHubCollaborators === 'function') resetGitHubCollaborators();
    if (typeof resetGitHubHistory === 'function') resetGitHubHistory();
    if (typeof resetGitHubIssues === 'function') resetGitHubIssues();
    if (typeof resetGitHubBranches === 'function') resetGitHubBranches();
    $('gh-repo-detail').hidden = true;
    $('gh-push-panel').hidden = false;
    hideMsg($('gh-push-error'));
    hideMsg($('gh-push-result'));
    $('gh-push-summary').textContent = 'Đang đọc nhánh trên máy…';
    $('gh-push-messages').value = '';
    $('gh-push-files').textContent = '';
    const branches = $('gh-push-branch');
    branches.replaceChildren();
    branches.disabled = true;
    for (const option of $('gh-detail-branch').options) branches.appendChild(new Option(option.textContent, option.value));
    syncGitHubBranchPickers();
    // Default to the branch being viewed; the source branch is only a fallback.
    const active = ghActiveRepo;
    const cwd = repoCwd;
    const seq = ++ghPushSeq;
    $('gh-push-send').disabled = true;
    api('/api/github/push-status?' + new URLSearchParams({cwd, owner: active.owner, repo: active.repo, branch: active.branch || ''})).then(({preview}) => {
        if (seq !== ghPushSeq || cwd !== repoCwd || active !== ghActiveRepo) return;
        const defaultBranch = active.branch || preview.source;
        if (![...branches.options].some(option => option.value === defaultBranch)) {
            branches.appendChild(new Option(defaultBranch, defaultBranch));
        }
        branches.value = defaultBranch;
        branches.disabled = false;
        syncGitHubBranchPickers();
        loadGitHubPushPreview();
    }).catch(error => {
        if (seq === ghPushSeq) showMsg($('gh-push-error'), error.message, true);
    });
});

$('gh-push-back').addEventListener('click', () => {
    resetGitHubPush();
    $('gh-push-panel').hidden = true;
    $('gh-repo-detail').hidden = false;
    refreshGitHubPushStatus();
});
$('gh-push-preview').addEventListener('click', loadGitHubPushPreview);
$('gh-push-branch').addEventListener('change', loadGitHubPushPreview);
$('gh-push-form').addEventListener('submit', async event => {
    event.preventDefault();
    if (ghPushBusy || !ghPushSnapshot?.canPush || repoCwd !== ghPushSnapshot.cwd || !ghActiveRepo
        || ghActiveRepo.canPush !== true || !ghAuthenticated
        || ghActiveRepo.owner !== ghPushSnapshot.owner || ghActiveRepo.repo !== ghPushSnapshot.repo
        || $('gh-push-branch').value.trim() !== ghPushSnapshot.branch) return;
    const snapshot = ghPushSnapshot;
    const files = selectedGitHubPushFiles();
    if (!files.length || files.some(path => snapshot.conflicts?.includes(path))) return;
    const seq = ++ghPushSeq;
    ghPushBusy = true;
    $('gh-push-send').disabled = true;
    $('gh-push-preview').disabled = true;
    $('gh-push-branch').disabled = true;
    syncGitHubBranchPickers();
    $('gh-push-messages').disabled = true;
    $('gh-push-files-controls').disabled = true;
    $('gh-push-send').textContent = 'Đang push…';
    hideMsg($('gh-push-error'));
    try {
        const {push} = await api('/api/github/push', {cwd: snapshot.cwd, owner: snapshot.owner, repo: snapshot.repo,
            branch: snapshot.branch, head: snapshot.head, target: snapshot.target, message: $('gh-push-messages').value, files});
        setStatus('ok', `Đã push lên ${snapshot.owner}/${snapshot.repo}, nhánh ${push.branch}.`);
        if (seq === ghPushSeq) {
            showMsg($('gh-push-result'), 'Push thành công.' + (push.warning ? ' ' + push.warning : ''));
            $('gh-push-summary').textContent = `Đã gửi ${files.length} tệp được chọn. Commit trên máy được giữ nguyên.`;
            ghPushSnapshot = null;
        }
    } catch (error) {
        if (seq === ghPushSeq) {
            ghPushSnapshot = null;
            showMsg($('gh-push-error'), error.message + ' Hãy tải lại bản xem trước trước khi thử lại.', true);
        }
    } finally {
        ghPushBusy = false;
        $('gh-push-send').textContent = 'Push';
        $('gh-push-preview').disabled = false;
        $('gh-push-branch').disabled = false;
        syncGitHubBranchPickers();
        $('gh-push-messages').disabled = false;
        $('gh-push-files-controls').disabled = false;
        refreshGitHubPushStatus();
    }
});
window.addEventListener('focus', refreshGitHubPushStatus);
