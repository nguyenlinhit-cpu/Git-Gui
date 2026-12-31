'use strict';

let ghPushSeq = 0;
let ghPushCwd = null;
let ghPushSnapshot = null;
let ghPushBusy = false;
let ghPushFileScope = 'all';
let ghPushTreeReady = false;

function selectedGitHubPushFiles() {
    if (!ghPushSnapshot) return [];
    if (ghPushFileScope === 'all') return ghPushSnapshot.files;
    if (ghPushFileScope === 'single') return ghPushSnapshot.files.filter(path => path === $('gh-push-single').value);
    return [...$('gh-push-tree').querySelectorAll('input[data-path]:checked')].map(input => input.dataset.path);
}

function updateGitHubPushSelection() {
    if (ghPushSnapshot && ghPushFileScope === 'multiple' && !ghPushTreeReady) {
        $('gh-push-tree').replaceChildren(renderRestoreTree(buildFileTree(ghPushSnapshot.files)));
        ghPushTreeReady = true;
    }
    if (ghPushSnapshot && ghPushFileScope === 'single' && !$('gh-push-single').options.length) {
        $('gh-push-single').replaceChildren(...ghPushSnapshot.files.map(path => new Option(path, path)));
    }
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
$('gh-push-files-controls').addEventListener('change', updateGitHubPushSelection);

function clearGitHubPushChoices() {
    ghPushTreeReady = false;
    const retired = [];
    for (const id of ['gh-push-tree', 'gh-push-single']) {
        const output = $(id);
        output.replaceWith(output.cloneNode(false));
        for (const node of output.querySelectorAll('*')) retired.push(node);
    }
    // Detach first so WebKit can show the repository before disposing thousands of controls.
    const clearBatch = () => {
        for (let count = 0; count < 100 && retired.length; count++) retired.pop().remove();
        if (retired.length) setTimeout(clearBatch, 0);
    };
    if (retired.length) setTimeout(clearBatch, 0);
}

function resetGitHubPush() {
    ghPushSeq++;
    ghPushCwd = null;
    ghPushSnapshot = null;
    clearGitHubPushChoices();
    $('github-push-btn').disabled = true;
    $('gh-push-send').disabled = true;
    updateGitHubPushSelection();
}

function refreshGitHubPushStatus() {
    const button = $('github-push-btn');
    button.disabled = ghPushBusy || !ghAuthenticated || ghActiveRepo?.canPush !== true;
    button.title = button.disabled ? 'Đăng nhập tài khoản có quyền ghi repository để push.' : 'Chọn thư mục nguồn và nhánh đích để push; có thể chọn nhánh khác.';
}

async function loadGitHubPushPreview() {
    if (ghPushBusy || !ghActiveRepo) return;
    if (!ghPushCwd) {
        $('gh-push-summary').textContent = 'Chọn thư mục Git nguồn để tải các tệp đã commit.';
        return;
    }
    const seq = ++ghPushSeq;
    const cwd = ghPushCwd;
    const active = ghActiveRepo;
    ghPushSnapshot = null;
    $('gh-push-send').disabled = true;
    $('gh-push-preview').disabled = true;
    $('gh-push-summary').textContent = 'Đang kiểm tra nhánh đích…';
    clearGitHubPushChoices();
    updateGitHubPushSelection();
    $('gh-push-messages').value = '';
    $('gh-push-files').textContent = '';
    hideMsg($('gh-push-error'));
    hideMsg($('gh-push-result'));
    try {
        const { preview } = await api('/api/github/push-preview', {
            cwd, owner: active.owner, repo: active.repo, branch: $('gh-push-branch').value.trim(),
        });
        if (seq !== ghPushSeq || cwd !== ghPushCwd || active !== ghActiveRepo) return;
        ghPushSnapshot = {cwd, owner: active.owner, repo: active.repo, ...preview};
        $('gh-push-summary').textContent = `${active.owner}/${active.repo} · Nhánh đích: ${preview.branch} · ${preview.files.length} tệp có thể chọn`;
        $('gh-push-messages').value = preview.latestMessage ?? preview.commits.find(commit => commit.hash === preview.head)?.message ?? '';
        $('gh-push-files').textContent = preview.files.join('\n');
        $('gh-push-files-summary').textContent = `${preview.files.length} tệp thay đổi đã commit trên máy`;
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
    if (!ghAuthenticated || !ghActiveRepo || ghActiveRepo.canPush !== true || ghPushBusy) return;
    resetGitHubPush();
    ghPushCwd = repoCwd;
    $('gh-push-source').value = ghPushCwd || '';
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
    const defaultBranch = ghActiveRepo.branch || 'main';
    if (![...branches.options].some(option => option.value === defaultBranch)) {
        branches.appendChild(new Option(defaultBranch, defaultBranch));
    }
    branches.value = defaultBranch;
    branches.disabled = false;
    $('gh-push-preview').disabled = false;
    refreshGitHubPushStatus();
    syncGitHubBranchPickers();
    loadGitHubPushPreview();
});

$('gh-push-choose-source').addEventListener('click', async () => {
    if (ghPushBusy) return;
    const active = ghActiveRepo;
    const seq = ghPushSeq;
    try {
        const path = await pickDirectoryPath(ghPushCwd || '');
        if (!path || active !== ghActiveRepo || seq !== ghPushSeq) return;
        ghPushCwd = path;
        $('gh-push-source').value = path;
        await loadGitHubPushPreview();
    } catch (error) {
        if (active === ghActiveRepo && seq === ghPushSeq) showMsg($('gh-push-error'), error.message, true);
    }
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
    if (ghPushBusy || !ghPushSnapshot?.canPush || ghPushCwd !== ghPushSnapshot.cwd || !ghActiveRepo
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
    $('gh-push-choose-source').disabled = true;
    $('gh-push-branch').disabled = true;
    syncGitHubBranchPickers();
    $('gh-push-messages').disabled = true;
    $('gh-push-files-controls').disabled = true;
    $('gh-push-send').textContent = 'Đang push…';
    hideMsg($('gh-push-error'));
    const started = Date.now();
    const showProgress = () => {
        if (seq !== ghPushSeq) return;
        const seconds = Math.floor((Date.now() - started) / 1000);
        showMsg($('gh-push-result'), `Đang xử lý và gửi ${files.length} tệp lên ${snapshot.owner}/${snapshot.repo} · ${seconds} giây. Tệp lớn hoặc mạng chậm có thể mất vài phút.`);
    };
    showProgress();
    setStatus('busy', `Đang push ${files.length} tệp lên ${snapshot.owner}/${snapshot.repo}…`);
    const progressTimer = setInterval(showProgress, 1000);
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
            hideMsg($('gh-push-result'));
            showMsg($('gh-push-error'), error.message + ' Hãy tải lại bản xem trước trước khi thử lại.', true);
            setStatus('error', error.message);
        }
    } finally {
        clearInterval(progressTimer);
        ghPushBusy = false;
        $('gh-push-send').textContent = 'Push';
        $('gh-push-preview').disabled = false;
        $('gh-push-choose-source').disabled = false;
        $('gh-push-branch').disabled = false;
        syncGitHubBranchPickers();
        $('gh-push-messages').disabled = false;
        $('gh-push-files-controls').disabled = false;
        refreshGitHubPushStatus();
    }
});
window.addEventListener('focus', refreshGitHubPushStatus);
