'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (history/commit-detail.js)
 * ============================================================================
 * - Điều khiển trang "Chi tiết một Commit" trên GitHub: hiển thị thông tin tác
 *   giả, thời gian, chữ ký Verified, thông điệp commit đầy đủ, nhánh, các commit
 *   cha (parents — bấm vào để nhảy tới commit cha), thống kê số dòng thêm/xóa
 *   cùng thanh biểu đồ tỷ lệ 8 ô, phân trang danh sách tệp thay đổi và nút
 *   "Browse files" để xem toàn bộ mã nguồn đúng tại thời điểm commit đó.
 * - Hình dung đơn giản: Khi bạn bấm vào một dòng commit trong danh sách lịch sử,
 *   file này mở ra trang xem cận cảnh commit đó (giống trang `/commit/<sha>`
 *   trên GitHub) và phối hợp với `commit-files.js` để hiển thị cây tệp + diff.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `history/read-history.js` (`openGitHubHistoryCommit(sha)`) và
 *   `history/commit-files.js` (`updateGitHubCommitSummary()`, `browseGitHubCommitFiles()`).
 * - Gọi hàm từ các file lịch sử khác: `historyAvatar()`, `historyRelativeTime()`,
 *   `copyGitHubHistoryText()` (từ `read-history.js`); `observeGitHubHistoryChecks()`,
 *   `openGitHubHistoryChecks()` (từ `commit-checks.js`); `appendGitHubCommitFile()`,
 *   `applyGitHubCommitFileFilters()` (từ `commit-files.js`).
 * - Gọi hàm từ `manage-github.js`: `openGitHubRepo()`, `openGitHubFile()`.
 * - Gọi API backend `GET /api/github/commit?owner=...&repo=...&sha=...&page=...`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `openGitHubHistoryCommit(sha)` dọn trắng khung chi tiết, tạo đối tượng
 *    `context.detail`, ẩn danh sách commit và hiện `#gh-history-detail-pane`.
 * 2. `loadGitHubHistoryCommit()` tải từng trang tệp thay đổi của commit (GitHub
 *    phân trang nếu commit sửa rất nhiều tệp), vẽ thông tin tổng quan qua
 *    `renderGitHubCommitMetadata()` và nạp từng tệp sang `commit-files.js`.
 * 3. `browseGitHubCommitFiles()` cho phép mở cả thư mục hoặc 1 tệp cụ thể tại
 *    đúng commit này (nếu tệp đã bị xóa trong commit, tự lùi sang commit cha).
 * ============================================================================
 */

/**
 * Chức năng: Hiển thị phần đầu thông tin tổng quan của commit (tiêu đề SHA rút gọn, tác giả, thời gian tương đối, huy hiệu Verified, nhánh, nội dung commit đầy đủ và nút nhảy tới các commit cha).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `context` (`ghHistoryContext`), `detail` (`context.detail`), `data` (phản hồi từ `/api/github/commit`).
 *   - Đầu ra: Lưu `commit`, `parents`, `stats` vào `detail` và điền thông tin vào các phần tử tiêu đề chi tiết commit.
 * Gọi đến đâu: Gọi `historyAvatar()`, `historyRelativeTime()`, `openGitHubHistoryCommit()` (khi bấm vào SHA cha) và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Lưu metadata vào `detail`, hiển thị tiêu đề `Commit <7 ký tự SHA>`, ảnh đại diện, tên tác giả và thời gian.
 *   - Bước 2: Ẩn/hiện huy hiệu Verified, hiển thị tên nhánh và toàn văn thông điệp commit.
 *   - Bước 3: Nếu có danh sách `parents`, tạo nút bấm cho từng commit cha để người dùng xem ngược lịch sử; cuối cùng bật nút "Browse files".
 */
function renderGitHubCommitMetadata(context,detail,data) {
    const commit=data.commit;detail.commit=commit;detail.parents=data.parents;detail.stats=data.stats;
    $('gh-history-detail-title').replaceChildren('Commit ');
    const sha=document.createElement('code');sha.textContent=commit.sha.slice(0,7);$('gh-history-detail-title').appendChild(sha);
    $('gh-history-detail-avatar').replaceChildren(historyAvatar(commit));
    $('gh-history-detail-meta').textContent=(commit.login||commit.author||'Unknown author')+' committed '+historyRelativeTime(commit.date);
    $('gh-history-detail-verified').hidden=!commit.verified;
    $('gh-history-detail-branch').textContent=context.branch;$('gh-history-detail-branch').title='Lịch sử từ nhánh '+context.branch;
    $('gh-history-detail-message').textContent=commit.message;$('gh-history-detail-sha').textContent=commit.sha.slice(0,7);
    $('gh-history-detail-parents').replaceChildren();
    const parents=data.parents;
    if(Array.isArray(parents)) {
        $('gh-history-detail-parents').append(parents.length+' '+(parents.length===1?'parent':'parents')+' ');
        for(const parent of parents) {
            const button=document.createElement('button');button.type='button';button.className='gh-history-parent';button.textContent=parent.slice(0,7);button.title='Xem parent '+parent;
            button.addEventListener('click',()=>openGitHubHistoryCommit(parent));$('gh-history-detail-parents').appendChild(button);
        }
    } else $('gh-history-detail-parents').textContent='Parent information unavailable';
    $('gh-history-detail-browse').disabled=false;
}

/**
 * Chức năng: Cập nhật thanh thống kê commit (số tệp đã thay đổi, tổng số dòng thêm `+` / xóa `−`, biểu đồ tỷ lệ 8 ô xanh-đỏ và biểu ngữ nhắc khi có diff lớn bị thu gọn hoặc chưa tải hết trang).
 * Đầu vào / Đầu ra: Không nhận tham số; đọc `ghHistoryContext.detail` và cập nhật `#gh-history-detail-count`, `#gh-history-detail-stats`, `#gh-history-detail-meter`, `#gh-history-detail-notice`.
 * Gọi đến đâu: Thao tác DOM qua `$()` và `document.createElement()`.
 * Cách hoạt động:
 *   - Bước 1: Đếm số tệp đã tải trong `detail.fileMap`; tính tổng dòng thêm/xóa từ `detail.stats` (hoặc cộng dồn từng tệp đã tải nếu thiếu).
 *   - Bước 2: Vẽ thanh tỷ lệ gồm 8 ô vuông nhỏ chia theo tỷ lệ dòng thêm (xanh) / dòng xóa (đỏ).
 *   - Bước 3: Nếu còn trang tệp chưa tải hoặc có tệp diff lớn đang thu gọn / không có patch, hiển thị khung lưu ý (trừ khi người dùng đã bấm đóng nó).
 */
function updateGitHubCommitSummary() {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    const files=[...detail.fileMap.values()];
    $('gh-history-detail-count').textContent=detail.page===0?'Loading files…':files.length+(detail.hasNext?'+ files loaded':' files changed');
    const stats=detail.stats||{additions:files.reduce((sum,record)=>sum+record.file.additions,0),deletions:files.reduce((sum,record)=>sum+record.file.deletions,0)};
    const additions=document.createElement('span');additions.className='gh-commit-additions';additions.textContent='+'+stats.additions.toLocaleString('en-US');
    const deletions=document.createElement('span');deletions.className='gh-commit-deletions';deletions.textContent='−'+stats.deletions.toLocaleString('en-US');
    $('gh-history-detail-stats').replaceChildren(additions,' ',deletions);$('gh-history-detail-stats').title=detail.stats?'Thống kê toàn commit':'Thống kê tệp đã tải';
    $('gh-history-detail-meter').replaceChildren();
    // Vẽ thanh tỷ lệ gồm 8 ô vuông đại diện phần trăm dòng thêm (xanh) so với dòng xóa (đỏ).
    if(stats.additions+stats.deletions)for(let index=0;index<8;index++){const block=document.createElement('span');block.className=index<Math.round(8*stats.additions/(stats.additions+stats.deletions))?'added':'removed';$('gh-history-detail-meter').appendChild(block);}
    const hidden=detail.hasNext||files.some(record=>!record.rendered||record.file.patch===null);
    $('gh-history-detail-notice').hidden=detail.noticeDismissed||!hidden;
    $('gh-history-detail-notice-text').textContent='Large diffs are collapsed until opened. Search covers loaded patches only; files without a GitHub patch cannot be searched.'+(detail.hasNext?' Use Load more files for the rest of this commit.':'');
}

/**
 * Chức năng: Tải trang tiếp theo các tệp thay đổi của commit hiện tại từ `/api/github/commit`, vẽ metadata, chèn từng tệp vào danh sách diff và áp dụng bộ lọc.
 * Đầu vào / Đầu ra: Không nhận tham số; trả về Promise hoàn tất sau khi cập nhật `detail.fileMap`, `detail.page`, `detail.hasNext` và các chỉ báo trạng thái.
 * Gọi đến đâu: Gọi API `GET /api/github/commit` qua `api()`, gọi `renderGitHubCommitMetadata()`, `appendGitHubCommitFile()`, `applyGitHubCommitFileFilters()`, `updateGitHubCommitSummary()`, `hideMsg()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu không có `detail` hoặc đang tải (`detail.busy`); lưu `seq = context.detailSeq` để chống ghi đè khi người dùng chuyển commit khác.
 *   - Bước 2: Gọi `/api/github/commit` cho trang `detail.page + 1`.
 *   - Bước 3: Kiểm tra kết quả còn khớp phiên `seq` và trang chi tiết vẫn đang mở; vẽ metadata, thêm từng tệp qua `appendGitHubCommitFile()`, tăng số trang, lọc lại tệp và cập nhật thống kê.
 *   - Bước 4: Ẩn/hiện nút "Load more files" theo `data.hasNext` và ghi chú nếu chạm giới hạn 3.000 tệp của GitHub; nếu lỗi thì hiện thông báo lỗi kèm nút thử lại.
 */
async function loadGitHubHistoryCommit() {
    const context=ghHistoryContext;const detail=context?.detail;if(!detail||detail.busy)return;
    const seq=context.detailSeq;detail.busy=true;
    $('gh-history-detail-status').textContent='Đang tải commit…';$('gh-history-detail-more').disabled=true;$('gh-history-detail-retry').hidden=true;hideMsg($('gh-history-detail-error'));
    try {
        const data=await api('/api/github/commit?'+new URLSearchParams({owner:context.owner,repo:context.repo,sha:detail.sha,page:String(detail.page+1)}));
        if(context!==ghHistoryContext||context.detailSeq!==seq||context.detail!==detail||$('gh-history-detail-pane').hidden)return;
        renderGitHubCommitMetadata(context,detail,data);
        for(const file of data.files)appendGitHubCommitFile(detail,file);
        detail.page++;detail.hasNext=data.hasNext;
        applyGitHubCommitFileFilters();updateGitHubCommitSummary();
        $('gh-history-detail-more').hidden=!data.hasNext;
        $('gh-history-detail-status').textContent=data.limited?'GitHub giới hạn tối đa 3.000 tệp trong một commit.':detail.fileMap.size+' tệp đã tải.';
    } catch(error) {
        if(context===ghHistoryContext&&context.detailSeq===seq){$('gh-history-detail-status').textContent='';showMsg($('gh-history-detail-error'),error.message,true);$('gh-history-detail-retry').hidden=false;}
    } finally {detail.busy=false;if(context===ghHistoryContext&&context.detailSeq===seq)$('gh-history-detail-more').disabled=false;}
}

/**
 * Chức năng: Chuyển từ danh sách lịch sử commit sang màn hình chi tiết của commit `sha`, đặt lại toàn bộ bộ lọc/tìm kiếm/cây tệp và bắt đầu tải dữ liệu commit.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `sha` (mã băm đầy đủ của commit cần xem).
 *   - Đầu ra: Trả về Promise từ `loadGitHubHistoryCommit()`.
 * Gọi đến đâu: Gọi `observeGitHubHistoryChecks()` (từ `commit-checks.js`) và `loadGitHubHistoryCommit()`.
 * Cách hoạt động:
 *   - Bước 1: Tăng `context.detailSeq` để hủy yêu cầu của commit trước, khởi tạo đối tượng `context.detail` mới.
 *   - Bước 2: Ẩn danh sách commit (`#gh-history-list-pane`), hiện trang chi tiết (`#gh-history-detail-pane`), xóa sạch nội dung cũ, đặt lại bộ lọc, ô tìm kiếm, chế độ ngắt dòng và hiện lại cây tệp.
 *   - Bước 3: Gắn theo dõi trạng thái CI checks cho nút `#gh-history-detail-checks`, chuyển focus vào tiêu đề rồi gọi `loadGitHubHistoryCommit()`.
 */
function openGitHubHistoryCommit(sha) {
    const context=ghHistoryContext;if(!context)return;
    context.detailSeq++;context.detail={sha,page:0,busy:false,hasNext:false,fileMap:new Map(),expandedDirs:new Set(),knownDirs:new Set(),matches:[],matchIndex:-1,noticeDismissed:false};
    $('gh-history-page').classList.add('gh-commit-active');$('gh-history-page').setAttribute('aria-labelledby','gh-history-detail-title');
    $('gh-history-list-pane').hidden=true;$('gh-history-detail-pane').hidden=false;$('gh-history-detail-files').replaceChildren();$('gh-history-detail-tree').replaceChildren();
    $('gh-history-detail-title').textContent='Commit '+sha.slice(0,7);$('gh-history-detail-meta').textContent='';$('gh-history-detail-avatar').replaceChildren();$('gh-history-detail-verified').hidden=true;
    for(const id of ['gh-history-detail-message','gh-history-detail-sha','gh-history-detail-branch','gh-history-detail-copy-status','gh-history-detail-search-status','gh-history-detail-filter-status'])$(id).textContent='';
    $('gh-history-detail-parents').replaceChildren();$('gh-history-detail-stats').replaceChildren();$('gh-history-detail-meter').replaceChildren();
    $('gh-history-detail-count').textContent='Loading files…';$('gh-history-detail-browse').disabled=true;$('gh-history-detail-notice').hidden=true;$('gh-history-detail-more').hidden=true;
    for(const id of ['gh-history-detail-filter','gh-history-detail-file-state','gh-history-detail-search'])$(id).value='';
    $('gh-history-detail-match-case').checked=false;$('gh-history-detail-wrap').checked=true;$('gh-history-detail-files').classList.remove('gh-commit-nowrap');
    $('gh-history-detail-sidebar').hidden=false;$('gh-history-detail-layout').classList.remove('gh-commit-tree-hidden');$('gh-history-detail-toggle-tree').setAttribute('aria-expanded','true');
    $('gh-history-detail-search-prev').disabled=true;$('gh-history-detail-search-next').disabled=true;
    $('gh-history-detail-checks').className='gh-history-checks';$('gh-history-detail-checks').textContent='⋯';observeGitHubHistoryChecks(context,sha,$('gh-history-detail-checks'));
    $('gh-history-detail-title').focus();return loadGitHubHistoryCommit();
}

/**
 * Chức năng: Mở trình duyệt mã nguồn của repository tại đúng thời điểm của commit đang xem (mở gốc repo hoặc nhảy thẳng tới 1 tệp cụ thể).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `path` (đường dẫn tệp tùy chọn; nếu `null` thì mở thư mục gốc của commit).
 *   - Đầu ra: Promise hoàn tất sau khi mở cây thư mục qua `openGitHubRepo()` và (nếu có `path`) mở nội dung tệp qua `openGitHubFile()`.
 * Gọi đến đâu: Gọi `openGitHubRepo()` và `openGitHubFile()` (từ `manage-github.js`).
 * Cách hoạt động:
 *   - Bước 1: Xác định `ref` cần mở: nếu tệp bị xóa trong commit (`status === 'removed'`), lấy SHA của commit cha đầu tiên (`detail.parents?.[0]`) để đọc phiên bản trước khi xóa; ngược lại lấy `detail.sha`.
 *   - Bước 2: Tính thư mục cha `directory` của `path` rồi gọi `openGitHubRepo(owner, repo, ref, directory)` và ghi nhớ phiên `ghDetailSeq`.
 *   - Bước 3: Sau khi mở xong thư mục, nếu có `path` và người dùng chưa chuyển nơi khác thì mở thẳng tệp bằng `openGitHubFile()`.
 */
async function browseGitHubCommitFiles(path=null) {
    const context=ghHistoryContext;const detail=context?.detail;if(!detail?.commit)return;
    const record=path?detail.fileMap.get(path):null;
    // Với tệp đã bị xóa ở commit hiện tại, phải mở ở commit cha mới đọc được nội dung trước khi xóa.
    const ref=record?.file.status==='removed'?detail.parents?.[0]:detail.sha;
    if(!ref)return;
    const directory=path?.includes('/')?path.slice(0,path.lastIndexOf('/')):'';
    const loading=openGitHubRepo(context.owner,context.repo,ref,directory);const seq=ghDetailSeq;await loading;
    if(path&&seq===ghDetailSeq&&ghActiveRepo?.owner===context.owner&&ghActiveRepo.repo===context.repo&&ghActiveRepo.branch===ref)return openGitHubFile(context.owner,context.repo,ref,path);
}

// Nút "Quay lại danh sách commit": hủy phiên chi tiết hiện tại và hiện lại danh sách lịch sử commit.
$('gh-history-detail-back').addEventListener('click',()=>{
    if(!ghHistoryContext)return;
    ghHistoryContext.detailSeq++;ghHistoryContext.detail=null;$('gh-history-page').classList.remove('gh-commit-active');$('gh-history-page').setAttribute('aria-labelledby','gh-history-title');
    $('gh-history-detail-pane').hidden=true;$('gh-history-list-pane').hidden=false;$('gh-history-title').focus();
});
// Nút "Tải thêm tệp" và nút "Thử lại" đều gọi lại `loadGitHubHistoryCommit()`.
$('gh-history-detail-more').addEventListener('click',loadGitHubHistoryCommit);
$('gh-history-detail-retry').addEventListener('click',loadGitHubHistoryCommit);
// Nút "Browse files": mở toàn bộ cây mã nguồn của repository tại commit hiện tại.
$('gh-history-detail-browse').addEventListener('click',()=>browseGitHubCommitFiles());
// Nút sao chép SHA đầy đủ của commit.
$('gh-history-detail-copy').addEventListener('click',()=>{if(ghHistoryContext?.detail)return copyGitHubHistoryText(ghHistoryContext.detail.sha,$('gh-history-detail-copy-status'),$('gh-history-detail-error'));});
// Nút xem danh sách chi tiết CI checks của commit.
$('gh-history-detail-checks').addEventListener('click',()=>{if(ghHistoryContext?.detail)return openGitHubHistoryChecks(ghHistoryContext.detail.sha);});
// Nút đóng biểu ngữ nhắc diff lớn bị thu gọn (ghi nhớ không hiện lại trong cùng commit).
$('gh-history-detail-notice-close').addEventListener('click',()=>{if(ghHistoryContext?.detail)ghHistoryContext.detail.noticeDismissed=true;$('gh-history-detail-notice').hidden=true;});
