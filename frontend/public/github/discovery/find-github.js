'use strict';

let ghSearchTimer = null;
let ghSearchSeq = 0;
let ghSearchOptions = [];
let ghSearchSelected = -1;
const ghSearchCache = new Map();

function closeGitHubSuggestions() {
    clearTimeout(ghSearchTimer);
    ghSearchSeq++;
    ghSearchOptions = [];
    ghSearchSelected = -1;
    $('gh-discovery-popup').hidden = true;
    $('gh-repos-filter').setAttribute('aria-expanded', 'false');
    $('gh-repos-filter').removeAttribute('aria-activedescendant');
}

function syncGitHubDiscovery() {
    $('gh-repos-filter').disabled = !ghAuthenticated;
    $('gh-discovery-submit').disabled = !ghAuthenticated;
}

function resetGitHubDiscovery() {
    closeGitHubSuggestions();
    ghSearchCache.clear();
    ghReposSeq++;
    ghProfile = null;
    $('gh-profile').hidden = true;
    $('gh-profile').replaceChildren();
    $('gh-profile-back').hidden = true;
    $('gh-profile-more').hidden = true;
    $('gh-repos-title').textContent = 'Repository GitHub của bạn';
    $('gh-repos-filter').value = '';
    syncGitHubDiscovery();
}

function renderGitHubProfile(user) {
    const box = $('gh-profile');
    box.replaceChildren();
    const avatar = document.createElement('img');
    avatar.className = 'gh-profile-avatar';
    avatar.alt = '';
    if (/^https:\/\//i.test(user.avatarUrl)) {
        avatar.src = user.avatarUrl;
        avatar.addEventListener('error', () => { avatar.hidden = true; }, { once: true });
        box.appendChild(avatar);
    }
    const info = document.createElement('div');
    const name = document.createElement('h2');
    name.textContent = user.name || user.login;
    const login = document.createElement('div');
    login.className = 'muted';
    login.textContent = '@' + user.login + (user.type === 'Organization' ? ' · Tổ chức' : '');
    info.append(name, login);
    if (user.bio) { const bio = document.createElement('p'); bio.textContent = user.bio; info.appendChild(bio); }
    const meta = document.createElement('p');
    meta.className = 'muted';
    meta.textContent = [user.company, user.location, user.email, `${user.publicRepos} repo công khai`, `${user.followers} người theo dõi`].filter(Boolean).join(' · ');
    info.appendChild(meta);
    box.appendChild(info);
    box.hidden = false;
}

async function loadGitHubProfile(login, append = false) {
    if (!ghAuthenticated || (append && (!ghProfile || ghProfile.busy || !ghProfile.nextPage))) return;
    closeGitHubSuggestions();
    if (!append) {
        showGitHubReposList();
        ghProfile = { login, nextPage: null, busy: false };
        ghRepos = [];
        ghReposLoaded = false;
        $('gh-profile').hidden = true;
        $('gh-repos-filter').value = '';
        $('gh-repos-visibility').value = 'all';
        $('gh-repos-title').textContent = 'Repository của @' + login;
        $('gh-profile-back').hidden = false;
        renderGitHubRepos();
    }
    const profile = ghProfile;
    const page = append ? profile.nextPage : 1;
    const seq = ++ghReposSeq;
    profile.busy = true;
    hideMsg($('gh-repos-error'));
    $('gh-repos-refresh').disabled = true;
    $('gh-profile-more').disabled = true;
    if (!append) {
        $('gh-repos-empty').hidden = true;
        $('gh-profile-more').hidden = true;
        $('gh-repos-summary').textContent = 'Đang tải tài khoản và repository…';
    }
    try {
        const data = await api('/api/github/profile?' + new URLSearchParams({ login, page }));
        if (seq !== ghReposSeq || profile !== ghProfile || !ghAuthenticated) return;
        profile.login = data.user.login;
        profile.nextPage = data.nextPage;
        const repos = append ? [...ghRepos, ...data.repos] : data.repos;
        ghRepos = [...new Map(repos.map(repo => [repo.fullName.toLowerCase(), repo])).values()];
        renderGitHubProfile(data.user);
        renderGitHubRepos();
        $('gh-repos-title').textContent = 'Repository của @' + data.user.login;
        $('gh-profile-more').hidden = !profile.nextPage;
    } catch (error) {
        if (seq !== ghReposSeq || profile !== ghProfile) return;
        showMsg($('gh-repos-error'), error.message, true);
        if (!append) $('gh-repos-summary').textContent = 'Không tải được tài khoản. Bấm Tải lại để thử lại.';
    } finally {
        profile.busy = false;
        if (seq === ghReposSeq && profile === ghProfile) {
            $('gh-repos-refresh').disabled = !ghAuthenticated;
            $('gh-profile-more').disabled = false;
        }
    }
}

function openGitHubSuggestion(option) {
    closeGitHubSuggestions();
    $('gh-repos-filter').value = '';
    renderGitHubRepos();
    if (option.kind === 'user') return loadGitHubProfile(option.login);
    const [owner, repo] = option.fullName.split('/');
    return openGitHubRepo(owner, repo, option.defaultBranch || null, '');
}

function highlightGitHubSuggestion(index) {
    ghSearchSelected = index;
    const options = $('gh-discovery-options').children;
    for (let i = 0; i < options.length; i++) options[i].setAttribute('aria-selected', String(i === index));
    if (index >= 0) {
        $('gh-repos-filter').setAttribute('aria-activedescendant', options[index].id);
        options[index].scrollIntoView({ block: 'nearest' });
    } else $('gh-repos-filter').removeAttribute('aria-activedescendant');
}

async function searchGitHub(submit = false) {
    clearTimeout(ghSearchTimer);
    const query = $('gh-repos-filter').value.trim();
    if (!ghAuthenticated || !query || (!submit && query.length < 2)) { closeGitHubSuggestions(); return; }
    const seq = ++ghSearchSeq;
    ghSearchOptions = [];
    ghSearchSelected = -1;
    $('gh-discovery-options').replaceChildren();
    $('gh-discovery-status').textContent = 'Đang tìm trên GitHub…';
    $('gh-discovery-popup').hidden = false;
    $('gh-repos-filter').setAttribute('aria-expanded', 'true');
    $('gh-repos-filter').removeAttribute('aria-activedescendant');
    try {
        let data = ghSearchCache.get(query);
        if (!data) {
            data = await api('/api/github/discover?' + new URLSearchParams({ q: query }));
            if (seq !== ghSearchSeq || !ghAuthenticated) return;
            if (ghSearchCache.size >= 10) ghSearchCache.delete(ghSearchCache.keys().next().value);
            ghSearchCache.set(query, data);
        }
        if (seq !== ghSearchSeq || query !== $('gh-repos-filter').value.trim() || !ghAuthenticated) return;
        const users = data.users.map(user => ({ ...user, kind: 'user' }));
        const repos = data.repos.map(repo => ({ ...repo, kind: 'repo' }));
        const exactUsers = users.filter(user => user.login.toLowerCase() === query.toLowerCase());
        ghSearchOptions = [...exactUsers, ...repos, ...users.filter(user => !exactUsers.includes(user))];
        if (submit && ghSearchOptions.length) {
            if (data.target) return openGitHubSuggestion(ghSearchOptions[0]);
            const exactRepos = repos.filter(repo => repo.name.toLowerCase() === query.toLowerCase());
            if (exactUsers.length && !exactRepos.length) return openGitHubSuggestion(exactUsers[0]);
            if (!exactUsers.length && exactRepos.length === 1) return openGitHubSuggestion(exactRepos[0]);
            if (ghSearchOptions.length === 1) return openGitHubSuggestion(ghSearchOptions[0]);
        }
        $('gh-discovery-status').textContent = ghSearchOptions.length
            ? (data.incomplete ? 'Kết quả chưa đầy đủ. Chọn gợi ý hoặc nhập owner/repo.' : 'Chọn repository hoặc tài khoản để mở')
            : 'Không tìm thấy. Thử username hoặc owner/repo chính xác.';
        ghSearchOptions.forEach((option, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.id = 'gh-discovery-option-' + index;
            button.className = 'gh-discovery-option';
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', 'false');
            button.tabIndex = -1;
            const kind = document.createElement('span');
            kind.className = 'gh-repo-badge';
            kind.textContent = option.kind === 'repo' ? 'Repo' : (option.type === 'Organization' ? 'Tổ chức' : 'Tài khoản');
            const text = document.createElement('span');
            text.textContent = option.kind === 'repo' ? option.fullName : '@' + option.login;
            button.append(kind, text);
            if (option.kind === 'repo' && option.description) {
                const description = document.createElement('small');
                description.textContent = option.description;
                button.appendChild(description);
            }
            button.addEventListener('click', () => openGitHubSuggestion(option));
            $('gh-discovery-options').appendChild(button);
        });
    } catch (error) {
        if (seq !== ghSearchSeq) return;
        $('gh-discovery-status').textContent = error.message;
    }
}

$('gh-repos-filter').addEventListener('input', () => {
    closeGitHubSuggestions();
    renderGitHubRepos();
    ghSearchTimer = setTimeout(() => searchGitHub(), 600);
});
$('gh-repos-filter').addEventListener('keydown', event => {
    if (event.key === 'Escape') { closeGitHubSuggestions(); return; }
    if (event.key === 'Tab') { closeGitHubSuggestions(); return; }
    if (event.key === 'Enter' && ghSearchSelected >= 0 && ghSearchOptions[ghSearchSelected]) {
        event.preventDefault();
        openGitHubSuggestion(ghSearchOptions[ghSearchSelected]);
    } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && ghSearchOptions.length) {
        event.preventDefault();
        const direction = event.key === 'ArrowDown' ? 1 : -1;
        highlightGitHubSuggestion((ghSearchSelected + direction + ghSearchOptions.length) % ghSearchOptions.length);
    }
});
$('gh-discovery-form').addEventListener('submit', event => { event.preventDefault(); searchGitHub(true); });
document.addEventListener('click', event => { if (!$('gh-discovery-form').contains(event.target)) closeGitHubSuggestions(); });
$('gh-profile-more').addEventListener('click', () => { if (ghProfile) loadGitHubProfile(ghProfile.login, true); });
$('gh-profile-back').addEventListener('click', () => {
    resetGitHubDiscovery();
    ghRepos = [];
    ghReposLoaded = false;
    showGitHubReposList();
    loadGitHubRepos(true);
});
syncGitHubDiscovery();
