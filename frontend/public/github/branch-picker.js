'use strict';

const ghBranchPickers = [];

function branchSearchText(text) {
    return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[đĐ]/g, 'd').toLowerCase();
}

function createGitHubBranchPicker(select) {
    const picker = document.createElement('details');
    picker.className = 'gh-branch-picker';
    picker.id = select.id + '-picker';
    const summary = document.createElement('summary');
    summary.setAttribute('aria-label', select.getAttribute('aria-label') || 'Chọn nhánh');
    const popup = document.createElement('div');
    popup.className = 'gh-branch-popup';
    const heading = document.createElement('strong');
    heading.textContent = 'Chọn nhánh';
    const search = document.createElement('input');
    search.type = 'search';
    search.placeholder = 'Tìm nhánh…';
    search.setAttribute('aria-label', 'Tìm nhánh');
    search.autocomplete = 'off';
    const list = document.createElement('div');
    list.className = 'gh-branch-options';
    popup.append(heading, search, list);
    picker.append(summary, popup);
    select.insertAdjacentElement('afterend', picker);
    select.hidden = true;

    function render() {
        list.replaceChildren();
        const query = branchSearchText(search.value.trim());
        for (const option of select.options) {
            if (!branchSearchText(option.textContent).includes(query)) continue;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'gh-branch-option';
            button.textContent = (option.value === select.value ? '✓ ' : '') + option.textContent;
            button.setAttribute('aria-pressed', String(option.value === select.value));
            button.disabled = select.disabled || option.disabled;
            button.addEventListener('click', () => {
                if (select.disabled || option.disabled) return;
                select.value = option.value;
                picker.open = false;
                sync();
                summary.focus();
                select.dispatchEvent(new Event('change', {bubbles: true}));
            });
            list.appendChild(button);
        }
        if (!list.children.length) {
            const empty = document.createElement('p');
            empty.className = 'muted';
            empty.textContent = 'Không tìm thấy nhánh phù hợp.';
            list.appendChild(empty);
        }
    }
    function sync() {
        summary.textContent = (select.selectedOptions[0]?.textContent || 'Chọn nhánh') + ' ▾';
        summary.setAttribute('aria-disabled', String(select.disabled));
        picker.inert = select.disabled;
        if (select.disabled) picker.open = false;
        render();
    }
    summary.addEventListener('click', event => {
        if (select.disabled) event.preventDefault();
    });
    picker.addEventListener('toggle', () => {
        if (!picker.open) return;
        for (const other of ghBranchPickers) if (other.picker !== picker) other.picker.open = false;
        search.value = '';
        render();
        search.focus();
    });
    search.addEventListener('input', render);
    search.addEventListener('keydown', event => {
        const first = list.querySelector('button:not(:disabled)');
        if (event.key === 'Enter' || event.key === 'ArrowDown') {
            event.preventDefault();
            if (event.key === 'Enter') first?.click(); else first?.focus();
        }
    });
    picker.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            picker.open = false;
            summary.focus();
        }
    });
    select.addEventListener('change', sync);
    sync();
    return {picker, sync};
}

function syncGitHubBranchPickers() {
    for (const item of ghBranchPickers) item.sync();
}

for (const id of ['gh-detail-branch', 'gh-history-branch', 'gh-push-branch', 'gh-branch-create-source', 'gh-branch-merge-source', 'gh-branch-merge-target']) {
    ghBranchPickers.push(createGitHubBranchPicker($(id)));
}

document.addEventListener('click', event => {
    for (const item of ghBranchPickers) if (!item.picker.contains(event.target)) item.picker.open = false;
});
