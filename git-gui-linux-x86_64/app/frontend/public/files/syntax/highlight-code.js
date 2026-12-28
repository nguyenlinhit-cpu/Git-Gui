'use strict';

const SYNTAX_LANGUAGES = {
    js: 'javascript', jsx: 'javascript', ts: 'typescript', tsx: 'typescript',
    php: 'php', py: 'python', rs: 'rust', go: 'go', java: 'java',
    c: 'cpp', h: 'cpp', cpp: 'cpp', hpp: 'cpp', cs: 'csharp',
    html: 'xml', htm: 'xml', xml: 'xml', svg: 'xml',
    css: 'css', json: 'json', md: 'markdown', sh: 'bash',
    bash: 'bash', rb: 'ruby', swift: 'swift', kt: 'kotlin',
};

function highlightCodeLines(source, path) {
    const language = SYNTAX_LANGUAGES[path.split('.').pop().toLowerCase()];
    const highlighted = language
        ? hljs.highlight(source, { language, ignoreIllegals: true }).value
        : source.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    // Highlight.js spans can cross line boundaries; reopen them in each table cell.
    let openSpans = [];
    return highlighted.split('\n').map((line) => {
        const prefix = openSpans.join('');
        for (const tag of line.match(/<\/?span\b[^>]*>/g) ?? []) {
            if (tag.startsWith('</')) openSpans.pop();
            else openSpans.push(tag);
        }
        return prefix + line + '</span>'.repeat(openSpans.length);
    });
}

function highlightDiffCells(table, path) {
    for (const side of [2, 4]) {
        const cells = Array.from(table.querySelectorAll('tbody tr td:nth-child(' + side + ')'));
        const lines = highlightCodeLines(cells.map((cell) => cell.textContent).join('\n'), path);
        cells.forEach((cell, index) => { cell.innerHTML = lines[index]; });
    }
}
