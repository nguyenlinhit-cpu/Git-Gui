'use strict';

let ghDocumentContext = null;

function renderGitHubDocuments(data) {
    if (!$('gh-doc-readme-tab') || !$('gh-doc-license-tab')) {
        ghDocumentContext = null;
        $('gh-detail-readme-card').hidden = Boolean(data.path) || !data.readme?.content;
        $('gh-detail-readme-body').textContent = data.readme?.content || '';
        const title = $('gh-detail-readme-title');
        if (title) title.textContent = data.readme?.name || 'README.md';
        return;
    }
    const license = (data.entries || []).find(entry => entry.type === 'file'
        && /^(licen[cs]e|copying|unlicense)([._-].+)?$/i.test(entry.name));
    const hasReadme = Boolean(data.readme?.content);
    ghDocumentContext = { seq: ghDetailSeq, owner: data.repository.owner, repo: data.repository.name,
        branch: data.branch, licensePath: license?.path, loaded: false, loading: false };
    $('gh-detail-readme-card').hidden = Boolean(data.path) || (!hasReadme && !license);
    $('gh-doc-readme-tab').disabled = !hasReadme;
    $('gh-doc-license-tab').disabled = !license;
    $('gh-detail-readme-body').textContent = data.readme?.content || '';
    $('gh-detail-license-body').textContent = '';
    if (!$('gh-detail-readme-card').hidden) selectGitHubDocument(hasReadme ? 'readme' : 'license');
}

async function selectGitHubDocument(kind) {
    const context = ghDocumentContext;
    if (!context || context.seq !== ghDetailSeq) return;
    const readme = kind === 'readme';
    for (const name of ['readme', 'license']) {
        const selected = name === kind;
        const tab = $('gh-doc-' + name + '-tab');
        tab.setAttribute('aria-selected', String(selected));
        tab.tabIndex = selected ? 0 : -1;
        $('gh-detail-' + name + '-body').hidden = !selected;
    }
    if (readme || !context.licensePath || context.loaded || context.loading) return;
    context.loading = true;
    const body = $('gh-detail-license-body');
    body.textContent = 'Đang tải giấy phép…';
    try {
        const params = new URLSearchParams({owner: context.owner, repo: context.repo, ref: context.branch, path: context.licensePath});
        const {file} = await api('/api/github/file?' + params);
        if (context !== ghDocumentContext || context.seq !== ghDetailSeq) return;
        if (file.isBinary) throw new Error('Tệp giấy phép là tệp nhị phân, không thể hiển thị văn bản.');
        body.textContent = file.content || 'Tệp giấy phép trống.';
        context.loaded = true;
    } catch (error) {
        if (context === ghDocumentContext && context.seq === ghDetailSeq) {
            body.textContent = 'Không tải được giấy phép: ' + error.message + ' Bấm lại tab Giấy phép để thử lại.';
        }
    } finally {
        context.loading = false;
    }
}

for (const name of ['readme', 'license']) {
    const tab = $('gh-doc-' + name + '-tab');
    if (!tab) continue;
    tab.addEventListener('click', () => selectGitHubDocument(name));
    tab.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const next = event.key === 'Home' ? 'readme' : event.key === 'End' ? 'license' : name === 'readme' ? 'license' : 'readme';
        const target = $('gh-doc-' + next + '-tab');
        if (!target.disabled) {
            target.focus();
            selectGitHubDocument(next);
        }
    });
}
