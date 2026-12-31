'use strict';

function issueLabelPill(label) {
    const pill = document.createElement('span');
    pill.className = 'gh-label-pill';
    pill.textContent = label.name;
    const color = /^[a-f0-9]{6}$/i.test(label.color || '') ? label.color : '6e7681';
    const rgb = [0, 2, 4].map(index => parseInt(color.slice(index, index + 2), 16) / 255).map(value => value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4);
    pill.style.backgroundColor = '#' + color;
    pill.style.color = rgb[0] * .2126 + rgb[1] * .7152 + rgb[2] * .0722 > .179 ? '#000' : '#fff';
    return pill;
}

function issueMarkdownDocument(html) {
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    parsed.querySelectorAll('script,iframe,object,embed,form,base,meta,link').forEach(node => node.remove());
    for (const node of parsed.querySelectorAll('*')) for (const attribute of [...node.attributes]) {
        if (/^on/i.test(attribute.name) || attribute.name === 'srcdoc') node.removeAttribute(attribute.name);
    }
    for (const anchor of parsed.querySelectorAll('a')) {
        try {
            const url = new URL(anchor.getAttribute('href') || '', 'https://github.com/');
            if (!['https:', 'http:', 'mailto:'].includes(url.protocol)) anchor.removeAttribute('href');
            else anchor.href = url.href;
        } catch { anchor.removeAttribute('href'); }
        anchor.target = '_blank';
        anchor.rel = 'noopener noreferrer';
    }
    const light = document.documentElement.dataset.theme === 'light';
    return '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src https://github.com https://*.githubusercontent.com data:; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'"><style>'
        + 'body{font:14px/1.6 system-ui;margin:16px;overflow-wrap:anywhere;color:' + (light ? '#1f2328' : '#e6edf3') + ';background:' + (light ? '#fff' : '#0d1117') + '}a{color:#58a6ff}pre,code{font-family:monospace;background:' + (light ? '#f0f2f4' : '#161b22') + ';border-radius:5px}pre{padding:12px;overflow:auto}blockquote{border-left:3px solid #6e7681;margin-left:0;padding-left:12px;color:#8b949e}img{max-width:100%}table{border-collapse:collapse}td,th{border:1px solid #6e7681;padding:6px 12px}hr{border:0;border-top:1px solid #6e7681}</style>' + parsed.body.innerHTML;
}

async function loadIssueMarkdown(context, text, frame, status) {
    const token = String(++context.markdownSeq);
    frame.dataset.request = token;
    frame.srcdoc = '';
    frame.referrerPolicy = 'no-referrer';
    status.hidden = false;
    status.textContent = 'Đang tải Preview…';
    try {
        const {html} = await api('/api/github/issues/preview', {owner: context.owner, repo: context.repo, text});
        if (context !== ghIssueContext || frame.dataset.request !== token) return;
        frame.srcdoc = issueMarkdownDocument(html);
        status.textContent = '';
        status.hidden = true;
    } catch (error) {
        if (context === ghIssueContext && frame.dataset.request === token) status.textContent = error.message;
    }
}

function formatIssueText(input,format) {
    if(input.disabled)return;
    const start=input.selectionStart;const end=input.selectionEnd;const selected=input.value.slice(start,end)||'text';
    const pairs={bold:['**','**'],italic:['_','_'],code:['`','`'],link:['[','](https://)']};
    const prefix={heading:'### ',quote:'> ',list:'- ',task:'- [ ] '};
    const replacement=pairs[format]?pairs[format][0]+selected+pairs[format][1]:selected.split('\n').map(line=>(prefix[format]||'')+line).join('\n');
    input.setRangeText(replacement,start,end,'select');input.focus();input.dispatchEvent(new Event('input',{bubbles:true}));
}
