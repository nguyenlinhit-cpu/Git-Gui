/**
 * Làm gì: Mở chi tiết một bản lưu GitHub cùng thông tin người tạo và các tệp thay đổi.
 * Dùng đến:
 * - frontend/public/github/history/commit-checks.js: đọc và hiển thị kết quả kiểm tra tự động của các bản lưu GitHub.
 * - frontend/public/github/history/commit-files.js: hiển thị cây tệp, nội dung thay đổi và kết quả tìm chữ trong một bản lưu GitHub.
 * - frontend/public/github/history/read-history.js: hiển thị lịch sử GitHub theo trang, nhánh, người tạo và khoảng thời gian được chọn.
 * - frontend/public/github/repository/open-repository.js: đọc và hiển thị kho GitHub cùng thư mục, nhánh và quyền thao tác đang có.
 * - frontend/public/github/repository/read-file.js: đọc và hiển thị nội dung một tệp ở đúng nhánh hoặc bản lưu GitHub được chọn.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/History/HistoryController.php: nhận yêu cầu xem lịch sử, chi tiết bản lưu và kết quả kiểm tra trên GitHub.
 */
'use strict';



/**
 * Làm gì: Hiển thị phần đầu thông tin tổng quan của bản lưu (tiêu đề Mã nhận diện bản lưu rút gọn, tác giả, thời gian tương đối, huy hiệu Verified, nhánh, nội dung bản lưu đầy đủ và nút nhảy tới các bản lưu cha).
 * Cách làm:
 * 1. Lưu thông tin đi kèm vào detail, hiển thị tiêu đề Bản lưu <7 ký tự Mã nhận diện bản lưu>, ảnh đại diện, tên tác giả và thời gian.
 * 2. Ẩn/hiện huy hiệu Verified, hiển thị tên nhánh và toàn văn thông điệp bản lưu.
 * 3. Nếu có danh sách parents, tạo nút bấm cho từng bản lưu cha để người dùng xem ngược lịch sử; cuối cùng bật nút "Browse danh sách tệp".
 * Dùng đến:
 * - frontend/public/github/history/read-history.js: hiển thị lịch sử GitHub theo trang, nhánh, người tạo và khoảng thời gian được chọn.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
 * Làm gì: Cập nhật phần tóm tắt các tệp trong bản lưu.
 * Cách làm:
 * 1. Đếm tệp cùng các dòng thêm, xóa từ dữ liệu hiện tại.
 * 2. Hiện số liệu và thông tin về dữ liệu chưa được tải hết nếu có.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
 * Làm gì: Tải chi tiết và các tệp thay đổi của một bản lưu GitHub.
 * Cách làm:
 * 1. Gửi yêu cầu với mã bản lưu và đợt tệp cần đọc.
 * 2. Bỏ phản hồi cũ rồi bổ sung thông tin, các tệp và trạng thái tải thêm.
 * Dùng đến:
 * - frontend/public/github/history/commit-files.js: hiển thị cây tệp, nội dung thay đổi và kết quả tìm chữ trong một bản lưu GitHub.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/History/HistoryController.php: nhận yêu cầu xem lịch sử, chi tiết bản lưu và kết quả kiểm tra trên GitHub.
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
 * Làm gì: Mở màn hình chi tiết cho bản lưu GitHub được chọn.
 * Cách làm:
 * 1. Dọn chi tiết cũ, ghi nhận mã bản lưu và hiện trạng thái tải.
 * 2. Chuyển màn hình rồi tải đợt chi tiết đầu tiên.
 * Dùng đến:
 * - frontend/public/github/history/commit-checks.js: đọc và hiển thị kết quả kiểm tra tự động của các bản lưu GitHub.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
 * Làm gì: Mở trình duyệt mã nguồn của kho tại đúng thời điểm của bản lưu đang xem (mở gốc kho hoặc nhảy thẳng tới 1 tệp cụ thể).
 * Cách làm:
 * 1. Xác định nhánh hoặc bản lưu cần mở: nếu tệp bị xóa trong bản lưu (status === 'removed'), lấy Mã nhận diện bản lưu của bản lưu cha đầu tiên (detail.parents?.[0]) để đọc phiên bản trước khi xóa; ngược lại lấy detail.sha.
 * 2. Tính thư mục cha directory của đường dẫn rồi gọi và ghi nhớ phiên thông tin cần.
 * 3. Sau khi mở xong thư mục, nếu có đường dẫn và người dùng chưa chuyển nơi khác thì mở thẳng tệp.
 * Dùng đến:
 * - frontend/public/github/repository/open-repository.js: đọc và hiển thị kho GitHub cùng thư mục, nhánh và quyền thao tác đang có.
 * - frontend/public/github/repository/read-file.js: đọc và hiển thị nội dung một tệp ở đúng nhánh hoặc bản lưu GitHub được chọn.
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
