/**
 * Làm gì: Hiển thị bài giới thiệu và giấy phép của kho GitHub, chỉ tải nội dung khi cần xem.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Repository/RepositoryController.php: nhận yêu cầu xem kho GitHub và đọc một tệp trong kho đó.
 */
'use strict';



// Ngữ cảnh tài liệu của repository hiện tại ({ seq, owner, repo, branch, licensePath, loaded, loading }).
let ghDocumentContext = null;

/**
 * Làm gì: Hiển thị các tài liệu giới thiệu đi kèm kho GitHub.
 * Cách làm:
 * 1. Dựng các mục chọn từ tài liệu đã đọc.
 * 2. Chọn tài liệu phù hợp hoặc hiện lời nhắc khi không có tài liệu.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function renderGitHubDocuments(data) {
    if (!$('gh-doc-readme-tab') || !$('gh-doc-license-tab')) {
        ghDocumentContext = null;
        $('gh-detail-readme-card').hidden = Boolean(data.path) || !data.readme?.content;
        $('gh-detail-readme-body').textContent = data.readme?.content || '';
        const title = $('gh-detail-readme-title');
        if (title) title.textContent = data.readme?.name || 'README.md';
        return;
    }
    // Nhận diện các tên tệp giấy phép phổ biến (LICENSE, LICENSE.md, COPYING, UNLICENSE...) không phân biệt hoa thường.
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

/**
 * Làm gì: Chuyển sang tài liệu giới thiệu người dùng vừa chọn.
 * Cách làm:
 * 1. Cập nhật mục được chọn và lấy nội dung tài liệu.
 * 2. Hiển thị nội dung với cách trình bày phù hợp và cập nhật các mục điều hướng.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Repository/RepositoryController.php: nhận yêu cầu xem kho GitHub và đọc một tệp trong kho đó.
 */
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
        // Chống race condition nếu người dùng đã chuyển repo trong khi đang tải tệp giấy phép.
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

/**
 * Chức năng: Gắn sự kiện click chuột và phím điều hướng bàn phím (ArrowLeft, ArrowRight, Home, End) cho hai tab README và Giấy phép.
 * Đầu vào / Đầu ra: Gắn listener trên `#gh-doc-readme-tab` và `#gh-doc-license-tab`; gọi `selectGitHubDocument()` khi chuyển tab.
 * Gọi đến đâu: Gọi `selectGitHubDocument()`.
 * Cách hoạt động:
 *   - Bước 1: Duyệt qua hai tên tab `'readme'` và `'license'`.
 *   - Bước 2: Gắn sự kiện `click` để mở đúng tab vừa bấm.
 *   - Bước 3: Gắn sự kiện `keydown`: nếu nhấn phím mũi tên/Home/End thì xác định tab đích, nếu tab đó không bị vô hiệu hóa thì chuyển focus và mở tab đó.
 */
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
