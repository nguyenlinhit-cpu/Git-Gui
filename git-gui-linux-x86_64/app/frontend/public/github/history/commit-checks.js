/**
 * Làm gì: Đọc và hiển thị kết quả kiểm tra tự động của các bản lưu GitHub.
 * Dùng đến:
 * - frontend/public/github/history/read-history.js: hiển thị lịch sử GitHub theo trang, nhánh, người tạo và khoảng thời gian được chọn.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/History/HistoryController.php: nhận yêu cầu xem lịch sử, chi tiết bản lưu và kết quả kiểm tra trên GitHub.
 */
'use strict';



/**
 * Làm gì: Cập nhật ký hiệu trạng thái (✓/×/●/?/○), tỉ lệ đạt (passed / total), màu sắc và tooltip cho một nút hiển thị checks của bản lưu.
 * Cách làm:
 * 1. Ánh xạ trạng thái state sang biểu tượng tương ứng và gắn lớp CSS theo trạng thái để tô màu.
 * 2. Hiển thị số check đạt trên tổng số (kèm dấu ? nếu có cảnh báo) và gán tooltip mô tả chi tiết.
 */
function renderGitHubHistoryChecksButton(button,data) {
    const symbols={success:'✓',failure:'×',pending:'●',unknown:'?',none:'○'};
    button.className='gh-history-checks '+data.state;
    button.textContent=symbols[data.state]+' '+data.passed+' / '+data.total+(data.warnings.length?' ?':'');
    button.title=data.warnings.length?data.warnings.join('\n'):data.total?'Xem '+data.total+' kiểm tra':'Không có checks cho commit này';
}

/**
 * Làm gì: Chờ các bản lưu xuất hiện gần vùng nhìn mới tải kết quả kiểm tra.
 * Cách làm:
 * 1. Dừng bộ theo dõi cũ và chuẩn bị theo dõi các hàng lịch sử.
 * 2. Khi hàng sắp hiện, đưa bản lưu đó vào hàng chờ tải kiểm tra.
 * Dùng đến:
 * - frontend/public/github/history/read-history.js: hiển thị lịch sử GitHub theo trang, nhánh, người tạo và khoảng thời gian được chọn.
 */
function observeGitHubHistoryChecks(context,sha,button) {
    const previous=button.dataset.checksSha;
    if(previous&&previous!==sha)context.checksButtons.get(previous)?.delete(button);
    if(!context.checksButtons.has(sha))context.checksButtons.set(sha,new Set());
    context.checksButtons.get(sha).add(button);button.dataset.checksSha=sha;
    const cached=context.checks.get(sha);
    if(cached){renderGitHubHistoryChecksButton(button,cached);return;}
    const seq=context.seq;
    /**
     * Làm gì: Đưa bản lưu cần đọc kết quả kiểm tra vào hàng chờ.
     */
    const enqueue=()=>{if(!isGitHubHistoryCurrent(context,seq))return;context.checksQueue.push({sha,seq});drainGitHubHistoryChecks(context);};
    if(typeof IntersectionObserver==='undefined'){enqueue();return;}
    // Chỉ tạo 1 IntersectionObserver dùng chung cho toàn phiên lịch sử để tiết kiệm tài nguyên.
    if(!context.observer)context.observer=new IntersectionObserver(entries=>{
        for(const entry of entries)if(entry.isIntersecting){context.observer.unobserve(entry.target);entry.target.enqueueChecks();}
    });
    button.enqueueChecks=enqueue;context.observer.observe(button);
}

/**
 * Làm gì: Tải kết quả kiểm tra của một bản lưu trên GitHub.
 * Cách làm:
 * 1. Gửi yêu cầu cho kho và mã bản lưu đang xét.
 * 2. Lưu kết quả và cập nhật hàng tương ứng nếu màn hình vẫn còn phù hợp.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/History/HistoryController.php: nhận yêu cầu xem lịch sử, chi tiết bản lưu và kết quả kiểm tra trên GitHub.
 */
function fetchGitHubHistoryChecks(context,sha) {
    if(context.checksPending.has(sha))return context.checksPending.get(sha);
    const request=api('/api/github/commit-checks?'+new URLSearchParams({owner:context.owner,repo:context.repo,sha}))
        .catch(error=>({items:[],state:'unknown',passed:0,total:0,warnings:[error.message]}))
        .finally(()=>context.checksPending.delete(sha));
    context.checksPending.set(sha,request);return request;
}

/**
 * Làm gì: Chạy các yêu cầu kiểm tra đang chờ với số lượng đồng thời có giới hạn.
 * Cách làm:
 * 1. Lấy mục chưa tải từ hàng chờ khi còn chỗ xử lý.
 * 2. Tải kiểm tra và tiếp tục hàng chờ sau khi từng yêu cầu kết thúc.
 * Dùng đến:
 * - frontend/public/github/history/read-history.js: hiển thị lịch sử GitHub theo trang, nhánh, người tạo và khoảng thời gian được chọn.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function drainGitHubHistoryChecks(context) {
    while(context===ghHistoryContext&&!$('gh-history-page').hidden&&!$('gh-repo-detail').hidden&&context.checksActive<3&&context.checksQueue.length) {
        const {sha,seq}=context.checksQueue.shift();
        if(seq!==context.seq)continue;
        context.checksActive++;
        fetchGitHubHistoryChecks(context,sha).then(data=>{
            if(!isGitHubHistoryCurrent(context,seq))return;
            context.checks.set(sha,data);
            for(const target of context.checksButtons.get(sha)||[])renderGitHubHistoryChecksButton(target,data);
            if(context.checksSha===sha&&$('gh-history-checks-dialog').open)renderGitHubHistoryChecksDialog(data);
        }).finally(()=>{if(context.seq===seq){context.checksActive--;drainGitHubHistoryChecks(context);}});
    }
}

/**
 * Làm gì: Vẽ danh sách chi tiết từng bài kiểm tra CI và thông báo cảnh báo (nếu có) bên trong hộp thoại Checks.
 * Cách làm:
 * 1. Hiển thị cảnh báo (hoặc câu "Không có checks cho bản lưu này." nếu total === 0).
 * 2. Xóa danh sách cũ và thêm từng dòng <li> gồm biểu tượng trạng thái, tên bài kiểm tra và trạng thái chữ.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function renderGitHubHistoryChecksDialog(data) {
    $('gh-history-checks-warning').textContent=data.warnings.join('\n')||(!data.total?'Không có checks cho commit này.':'');
    $('gh-history-checks-list').replaceChildren();
    for(const check of data.items){const item=document.createElement('li');item.textContent=({success:'✓',failure:'×',pending:'●'}[check.state]||'?')+' '+check.name+' · '+check.state;$('gh-history-checks-list').appendChild(item);}
}

/**
 * Làm gì: Mở bảng kết quả kiểm tra của bản lưu đã chọn.
 * Cách làm:
 * 1. Ghi nhận bản lưu và vị trí nút mở bảng.
 * 2. Hiện kết quả đã có hoặc trạng thái chờ, rồi tải dữ liệu nếu cần.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
async function openGitHubHistoryChecks(sha,refresh=false) {
    const context=ghHistoryContext;if(!context)return;
    context.checksSha=sha;$('gh-history-checks-title').textContent='Checks · '+sha.slice(0,7);
    $('gh-history-checks-list').replaceChildren();$('gh-history-checks-warning').textContent='Đang tải checks…';
    if(!$('gh-history-checks-dialog').open)$('gh-history-checks-dialog').showModal();
    let data=context.checks.get(sha);
    if(!data||refresh)data=await fetchGitHubHistoryChecks(context,sha);
    if(context!==ghHistoryContext||context.checksSha!==sha||!$('gh-history-checks-dialog').open)return;
    context.checks.set(sha,data);
    for(const button of context.checksButtons.get(sha)||[])renderGitHubHistoryChecksButton(button,data);
    renderGitHubHistoryChecksDialog(data);
}
// Nút đóng hộp thoại Checks.
$('gh-history-checks-close').addEventListener('click',()=>{$('gh-history-checks-dialog').close();});
// Nút "Thử lại / Làm mới" trong hộp thoại Checks: gọi tải lại trạng thái mới nhất từ GitHub.
$('gh-history-checks-retry').addEventListener('click',()=>{if(ghHistoryContext?.checksSha)return openGitHubHistoryChecks(ghHistoryContext.checksSha,true);});
