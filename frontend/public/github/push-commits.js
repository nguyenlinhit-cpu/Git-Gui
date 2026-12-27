'use strict';

let ghPushSeq = 0;
let ghPushStatusSeq = 0;
let ghPushSnapshot = null;
let ghPushBusy = false;

function resetGitHubPush() {
    ghPushSeq++;
    ghPushStatusSeq++;
    ghPushSnapshot = null;
    $('github-push-btn').disabled = true;
    $('gh-push-send').disabled = true;
}

async function refreshGitHubPushStatus() {
    const seq = ++ghPushStatusSeq;
    const button = $('github-push-btn');
    button.disabled = true;
    if (!repoCwd || !ghActiveRepo || !ghAuthenticated) {
        button.title = 'Mở repo trên máy và đăng nhập GitHub trước khi push.';
        return;
    }
    const cwd = repoCwd;
    const active = ghActiveRepo;
    try {
        const { preview } = await api('/api/github/push-status?' + new URLSearchParams({cwd, owner: active.owner, repo: active.repo}));
        if (seq !== ghPushStatusSeq || cwd !== repoCwd || active !== ghActiveRepo) return;
        button.disabled = !preview.canPush || ghPushBusy;
        button.title = preview.diverged ? 'Nhánh đích có commit mới; hãy đồng bộ lịch sử.'
            : preview.canPush ? `${preview.commits.length} commit chưa push (theo dữ liệu remote trên máy).` : 'Không có commit mới để push.';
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
        $('gh-push-summary').textContent = `${active.owner}/${active.repo}: ${preview.source} → ${preview.branch} · ${preview.commits.length} commit`;
        $('gh-push-messages').value = preview.commits.find(commit => commit.hash === preview.head)?.message || '';
        $('gh-push-files').textContent = preview.files.join('\n');
        $('gh-push-files-summary').textContent = `${preview.files.length} tệp trong các commit sẽ gửi`;
        $('gh-push-send').disabled = !preview.canPush;
        if (preview.diverged) showMsg($('gh-push-error'), 'Nhánh đích có commit mới. Hãy đồng bộ lịch sử ở repo trên máy trước khi push.', true);
        else if (!preview.canPush) $('gh-push-summary').textContent += ' · Không có commit mới để push.';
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
    if (!repoCwd || !ghActiveRepo || ghPushBusy) return;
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
    // Read the local source branch first so the default matches the commits created in Changes.
    const active = ghActiveRepo;
    const cwd = repoCwd;
    const seq = ++ghPushSeq;
    $('gh-push-send').disabled = true;
    api('/api/github/push-status?' + new URLSearchParams({cwd, owner: active.owner, repo: active.repo})).then(({preview}) => {
        if (seq !== ghPushSeq || cwd !== repoCwd || active !== ghActiveRepo) return;
        if (![...branches.options].some(option => option.value === preview.source)) {
            branches.appendChild(new Option(preview.source, preview.source));
        }
        branches.value = preview.source;
        branches.disabled = false;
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
        || ghActiveRepo.owner !== ghPushSnapshot.owner || ghActiveRepo.repo !== ghPushSnapshot.repo
        || $('gh-push-branch').value.trim() !== ghPushSnapshot.branch) return;
    const snapshot = ghPushSnapshot;
    const seq = ++ghPushSeq;
    ghPushBusy = true;
    $('gh-push-send').disabled = true;
    $('gh-push-preview').disabled = true;
    $('gh-push-branch').disabled = true;
    $('gh-push-messages').disabled = true;
    $('gh-push-send').textContent = 'Đang push…';
    hideMsg($('gh-push-error'));
    try {
        const {push} = await api('/api/github/push', {cwd: snapshot.cwd, owner: snapshot.owner, repo: snapshot.repo,
            branch: snapshot.branch, head: snapshot.head, target: snapshot.target, message: $('gh-push-messages').value});
        setStatus('ok', `Đã push lên ${snapshot.owner}/${snapshot.repo}, nhánh ${push.branch}.`);
        if (seq === ghPushSeq) {
            showMsg($('gh-push-result'), 'Push thành công.' + (push.warning ? ' ' + push.warning : ''));
            $('gh-push-summary').textContent = 'Các commit đã được gửi lên GitHub.';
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
        $('gh-push-messages').disabled = false;
        refreshGitHubPushStatus();
    }
});
window.addEventListener('focus', refreshGitHubPushStatus);
