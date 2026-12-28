'use strict';

let ghCreateOptionsLoaded = false;
let ghCreateOptionsLoading = false;
let ghCreateSubmitting = false;

async function loadGitHubCreateOptions() {
    if (ghCreateOptionsLoaded || ghCreateOptionsLoading) return;
    ghCreateOptionsLoading = true;
    $('gh-create-options-status').textContent = 'Đang tải mẫu .gitignore và license…';
    $('gh-create-options-retry').hidden = true;
    $('gh-create-gitignore').disabled = true;
    $('gh-create-license').disabled = true;
    try {
        const data = await api('/api/github/repo-options');
        for (const name of data.gitignores) {
            $('gh-create-gitignore').add(new Option(name, name));
        }
        for (const license of data.licenses) {
            $('gh-create-license').add(new Option(license.name, license.key));
        }
        ghCreateOptionsLoaded = true;
        $('gh-create-options-status').textContent = '';
    } catch (error) {
        $('gh-create-options-status').textContent = 'Không tải được mẫu: ' + error.message + ' Bạn vẫn có thể tạo repo không có mẫu.';
        $('gh-create-options-retry').hidden = false;
    } finally {
        ghCreateOptionsLoading = false;
        $('gh-create-gitignore').disabled = !ghCreateOptionsLoaded;
        $('gh-create-license').disabled = !ghCreateOptionsLoaded;
    }
}

$('github-create-repo').addEventListener('click', () => {
    if (!ghAuthenticated) return;
    showGitHubReposList();
    $('gh-repos-panel').hidden = true;
    $('gh-create-panel').hidden = false;
    $('gh-create-owner').textContent = $('github-login').textContent.replace(/^@/, '');
    const avatar = $('gh-create-avatar');
    avatar.hidden = $('github-avatar').hidden;
    if (!avatar.hidden) avatar.src = $('github-avatar').src;
    $('gh-create-name').focus();
    loadGitHubCreateOptions();
});

$('gh-create-back').addEventListener('click', showGitHubReposList);
$('gh-create-options-retry').addEventListener('click', loadGitHubCreateOptions);
$('gh-create-description').addEventListener('input', () => {
    $('gh-create-description-count').textContent = `${Array.from($('gh-create-description').value).length} / 350 characters`;
});

$('gh-create-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    if (ghCreateSubmitting || !ghAuthenticated) return;
    ghCreateSubmitting = true;
    const button = $('gh-create-submit');
    button.disabled = true;
    button.textContent = 'Đang tạo repository…';
    hideMsg($('gh-create-error'));
    try {
        const { repository } = await api('/api/github/create', {
            name: $('gh-create-name').value.trim(),
            description: $('gh-create-description').value,
            private: $('gh-create-visibility').value === 'private',
            readme: $('gh-create-readme').checked,
            gitignore: $('gh-create-gitignore').value,
            license: $('gh-create-license').value,
            hash: $('gh-create-hash').value,
        });
        ghReposLoaded = false;
        $('gh-create-form').reset();
        $('gh-create-description-count').textContent = '0 / 350 characters';
        if (!ghAuthenticated) return;
        setStatus('ok', `Đã tạo repository ${repository.owner}/${repository.name}.`);
        await loadGitHubRepos(true);
        await openGitHubRepo(repository.owner, repository.name);
    } catch (error) {
        showMsg($('gh-create-error'), error.message, true);
    } finally {
        ghCreateSubmitting = false;
        button.disabled = false;
        button.textContent = 'Create repository';
    }
});
