'use strict';

const LOG_PAGE = 20;

function syncRestoreCommitSelect() {
    const sel = $('restore-commit-select');
    sel.replaceChildren(new Option('— Chọn commit đã tải —', ''));
    for (const c of historyCommits) sel.appendChild(new Option(`${c.shortHash} — ${c.subject}`, c.hash));
}

async function loadLog(reset) {
    if (!repoCwd) return;
    const seq = ++logSeq;
    hideMsg($('log-error'));
    if (reset) {
        logLoaded = 0;
        historyCommits = [];
        $('log-list').replaceChildren();
    }
    const { commits } = await api(`/api/log?cwd=${encodeURIComponent(repoCwd)}&limit=${LOG_PAGE}&skip=${logLoaded}`);
    if (seq !== logSeq) return;
    logLoadedOnce = true;

    for (const c of commits) {
        historyCommits.push(c);
        const li = document.createElement('li');
        const card = document.createElement('button');
        card.type = 'button';
        card.className = 'log-card' + (activeCommit?.hash === c.hash ? ' active' : '');
        card.title = c.body ? `${c.hash}\n${c.body}` : c.hash;

        const top = document.createElement('div');
        top.className = 'log-card-top';
        const hashChip = document.createElement('span');
        hashChip.className = 'hash-chip';
        hashChip.textContent = c.shortHash;
        const subject = document.createElement('strong');
        subject.className = 'log-subject';
        subject.textContent = c.subject;
        top.append(hashChip, subject);

        const meta = document.createElement('div');
        meta.className = 'log-meta muted';
        const dateStr = c.date ? new Date(c.date).toLocaleString('vi-VN') : '';
        meta.textContent = [c.author, dateStr].filter(Boolean).join(' · ');

        card.append(top, meta);
        card.addEventListener('click', () => showCommitDiff(c));
        li.appendChild(card);
        $('log-list').appendChild(li);
    }

    logLoaded += commits.length;
    $('log-empty').hidden = logLoaded !== 0;
    $('log-more').hidden = commits.length < LOG_PAGE;
    syncRestoreCommitSelect();
    syncDiffCommitOptions();
}

$('history-refresh').addEventListener('click', () => loadLog(true).catch((e) => showMsg($('log-error'), e.message, true)));
$('log-more').addEventListener('click', async () => {
    $('log-more').disabled = true;
    await loadLog(false).catch((e) => showMsg($('log-error'), e.message, true));
    $('log-more').disabled = false;
});
