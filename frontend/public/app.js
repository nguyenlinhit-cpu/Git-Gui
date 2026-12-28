'use strict';

const $ = (id) => document.getElementById(id);

let repoCwd = null;
let stagedCount = 0;
let identityReady = false;
let changesScope = 'all';
let dirtyMap = new Map();
let historyCommits = [];
let logLoaded = 0;
let logLoadedOnce = false;
let explorerFiles = [];
let explorerLoadedOnce = false;
const expandedDirs = new Set();
let selectedFile = null;
let activeCommit = null;
let pendingRestore = null;
let lastStatusDetail = '';

let repoSeq = 0;
let statusSeq = 0;
let logSeq = 0;
let diffSeq = 0;
let codeSeq = 0;
let explorerSeq = 0;

async function api(url, body) {
    const options = body === undefined ? {} : {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
    };
    const res = await fetch(url, options);
    let data;
    try {
        data = await res.json();
    } catch {
        throw new Error(`Phản hồi không hợp lệ từ server (HTTP ${res.status}).`);
    }
    if (!data.ok) {
        const detail = data.stderr ? `${data.error}\n${data.stderr.trim()}` : (data.error || `HTTP ${res.status}`);
        throw new Error(detail);
    }
    return data;
}

function setStatus(kind, message, detail = '') {
    const dot = $('status-dot');
    dot.className = 'status-dot' + (kind === 'ok' ? '' : ' ' + kind);
    const text = String(message || '');
    $('status-text').textContent = text.split('\n')[0];
    lastStatusDetail = detail || (text.includes('\n') ? text : '');
    $('status-detail-btn').hidden = !lastStatusDetail;
}

function showMsg(el, text, isError = false) {
    el.textContent = text;
    if (isError) el.style.color = '#fca5a5';
    else el.style.color = '';
    el.hidden = false;
}
function hideMsg(el) { el.hidden = true; el.textContent = ''; }
function bindBackdropClose(dialog) {
    dialog.addEventListener("click", (event) => { if (event.target === dialog) dialog.close(); });
}

const themeBtn = $('toggle-theme');
function syncThemeButton() {
    const isLight = document.documentElement.getAttribute('data-theme') === 'light';
    themeBtn.textContent = isLight ? '🌙 Dark' : '☀️ Light';
}
themeBtn.addEventListener('click', () => {
    const isLight = document.documentElement.getAttribute('data-theme') === 'light';
    if (isLight) {
        document.documentElement.removeAttribute('data-theme');
        try { localStorage.setItem('git-gui-theme', 'dark'); } catch {}
    } else {
        document.documentElement.setAttribute('data-theme', 'light');
        try { localStorage.setItem('git-gui-theme', 'light'); } catch {}
    }
    syncThemeButton();
});
syncThemeButton();

const sideTabBtns = document.querySelectorAll('[data-side-tab]');
const mainTabBtns = document.querySelectorAll('[data-main-tab]');
const sidebarEl = document.querySelector('.sidebar');
const mainTabsBar = document.querySelector('.main-tabs');
let lastMainTab = 'code';
let analysisFrameLoaded = false;
let analysisFrameReady = false;
let lastAnalysisDir = null;

function syncAnalysisState() {
    const emptyEl = $('analysis-empty');
    const frame = $('analysis-frame');
    if (repoCwd === null) {
        if (emptyEl) emptyEl.hidden = false;
        if (frame) frame.hidden = true;
    }
}

function openAnalysisView(forceScan = false) {
    const emptyEl = $('analysis-empty');
    const frame = $('analysis-frame');
    if (repoCwd === null) {
        syncAnalysisState();
        return;
    }
    if (emptyEl) emptyEl.hidden = true;
    if (!frame) return;
    frame.hidden = false;
    if (!analysisFrameLoaded) {
        analysisFrameLoaded = true;
        lastAnalysisDir = repoCwd;
        frame.addEventListener('load', () => {
            analysisFrameReady = true;
            if (repoCwd !== null && lastAnalysisDir !== repoCwd) openAnalysisView(true);
        }, { once: true });
        frame.src = `analysis/index.html?dir=${encodeURIComponent(repoCwd)}`;
        return;
    }
    if (forceScan || lastAnalysisDir !== repoCwd) {
        lastAnalysisDir = repoCwd;
        if (!analysisFrameReady) {
            frame.src = `analysis/index.html?dir=${encodeURIComponent(repoCwd)}`;
            return;
        }
        frame.contentWindow?.postMessage({ type: 'analysis:scan', dir: repoCwd }, window.location.origin);
    }
    if (analysisFrameReady) frame.contentWindow?.postMessage({ type: 'analysis:activate' }, window.location.origin);
}

window.addEventListener('keydown', (event) => {
    if (!document.querySelector('[data-side-tab="analysis"].active') || (!event.ctrlKey && !event.metaKey)) return;
    const key = event.key.toLowerCase();
    const frame = $('analysis-frame');
    if (key === '0' || event.code === 'Numpad0') {
        event.preventDefault();
        frame.contentWindow?.postMessage({ type: 'analysis:zoom', fit: true }, window.location.origin);
    } else if (key === '+' || key === '=' || event.code === 'NumpadAdd') {
        event.preventDefault();
        frame.contentWindow?.postMessage({ type: 'analysis:zoom', factor: 1.2 }, window.location.origin);
    } else if (key === '-' || key === '_' || event.code === 'NumpadSubtract') {
        event.preventDefault();
        frame.contentWindow?.postMessage({ type: 'analysis:zoom', factor: 1 / 1.2 }, window.location.origin);
    }
}, { capture: true });
window.addEventListener('wheel', (event) => {
    if (!document.querySelector('[data-side-tab="analysis"].active') || (!event.ctrlKey && !event.metaKey)) return;
    event.preventDefault();
    const frame = $('analysis-frame');
    const rect = frame.getBoundingClientRect();
    frame.contentWindow?.postMessage({
        type: 'analysis:zoom-at',
        x: event.clientX - rect.left,
        y: event.clientY - rect.top,
        factor: Math.exp(-event.deltaY * 0.0014),
    }, window.location.origin);
}, { capture: true, passive: false });

function switchSideTab(name) {
    if (lastMainTab === 'diff') {
        clearDiffView();
        lastMainTab = 'code';
    }
    sideTabBtns.forEach((btn) => btn.classList.toggle('active', btn.dataset.sideTab === name));
    const isAnalysis = name === 'analysis';
    const isGitHub = name === 'github';
    if (sidebarEl) sidebarEl.classList.toggle('is-hidden', isAnalysis);
    $('side-explorer').classList.toggle('is-hidden', name !== 'explorer');
    $('side-changes').classList.toggle('is-hidden', name !== 'changes');
    $('side-history').classList.toggle('is-hidden', name !== 'history');
    $('side-github').classList.toggle('is-hidden', !isGitHub);

    if (mainTabsBar) mainTabsBar.classList.toggle('is-hidden', isAnalysis || isGitHub);
    $('view-analysis').classList.toggle('is-hidden', !isAnalysis);
    $('view-github').classList.toggle('is-hidden', !isGitHub);
    if (isAnalysis || isGitHub) {
        $('view-code').classList.add('is-hidden');
        $('view-diff').classList.add('is-hidden');
        $('view-restore').classList.add('is-hidden');
        if (isAnalysis) {
            openAnalysisView(false);
        } else if (typeof loadGitHubStatus === 'function') {
            loadGitHubStatus(true).catch((e) => showMsg($('github-error'), e.message, true));
        }
        return;
    }

    switchMainTab(lastMainTab);
    if (repoCwd === null) return;
    if (name === 'changes') loadCommitState().catch((e) => showMsg($('commit-result'), e.message, true));
    if (name === 'history' && !logLoadedOnce) loadLog(true).catch((e) => showMsg($('log-error'), e.message, true));
    if (name === 'explorer' && !explorerLoadedOnce) loadExplorerList().catch((e) => showMsg($('explorer-error'), e.message, true));
}

function switchMainTab(name) {
    if (lastMainTab === 'diff' && name !== 'diff') clearDiffView();
    lastMainTab = name;
    if (sidebarEl) sidebarEl.classList.remove('is-hidden');
    if (mainTabsBar) mainTabsBar.classList.remove('is-hidden');
    $('view-analysis').classList.add('is-hidden');
    $('view-github').classList.add('is-hidden');
    mainTabBtns.forEach((btn) => btn.classList.toggle('active', btn.dataset.mainTab === name));
    $('view-code').classList.toggle('is-hidden', name !== 'code');
    $('view-diff').classList.toggle('is-hidden', name !== 'diff');
    $('view-restore').classList.toggle('is-hidden', name !== 'restore');
    if (name === 'restore' && repoCwd !== null && !logLoadedOnce) {
        loadLog(true).catch((e) => showMsg($('log-error'), e.message, true));
    }
}

$('analysis-choose-repo').addEventListener('click', () => $('browse-open')?.click());

sideTabBtns.forEach((btn) => btn.addEventListener('click', () => switchSideTab(btn.dataset.sideTab)));
mainTabBtns.forEach((btn) => btn.addEventListener('click', () => {
    if (btn.dataset.mainTab === 'diff') openDiff('commits');
    else switchMainTab(btn.dataset.mainTab);
}));

['repo-modal', 'browser', 'restore-dialog', 'status-detail-dialog'].forEach((id) => bindBackdropClose($(id)));
$('open-meta').addEventListener('click', () => $('repo-modal').showModal());
$('repo-modal-close').addEventListener('click', () => $('repo-modal').close());
$('status-detail-btn').addEventListener('click', () => {
    $('status-detail-text').textContent = lastStatusDetail;
    $('status-detail-dialog').showModal();
});
$('status-detail-close').addEventListener('click', () => $('status-detail-dialog').close());

document.addEventListener('DOMContentLoaded', () => {
    const notRepoCard = $('not-repo-card');
    const workspace = $('workspace');
    if (notRepoCard && workspace && workspace.contains(notRepoCard)) { workspace.after(notRepoCard); }
    syncDiffInputs();
    loadCheck().catch((e) => {
        setStatus('error', e.message);
        if ($('check-error')) showMsg($('check-error'), e.message, true);
    });
    loadIdentity().catch((e) => showMsg($("identity-error"), e.message, true));
    if (typeof loadGitHubStatus === 'function') {
        loadGitHubStatus().catch(() => {});
    }
});
