'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (history/commit-checks.js)
 * ============================================================================
 * - Tải và hiển thị trạng thái các bài kiểm tra tự động CI/CD (GitHub Checks /
 *   Status Checks, ví dụ: build, test đạt ✓ / lỗi × / đang chạy ●) cho từng
 *   commit trong màn hình lịch sử commit và chi tiết commit, đồng thời mở hộp
 *   thoại xem danh sách chi tiết từng check khi người dùng bấm vào biểu tượng.
 * - Hình dung đơn giản: Để tránh gọi hàng chục API cùng lúc khi mở danh sách
 *   commit, file này chỉ bắt đầu tải trạng thái check khi dòng commit thực sự
 *   cuộn vào vùng nhìn thấy (`IntersectionObserver`), xếp hàng và chạy tối đa
 *   3 yêu cầu song song, kèm bộ nhớ đệm để không tải lại commit đã biết.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `history/read-history.js` và `history/commit-detail.js`:
 *   `observeGitHubHistoryChecks()` và `openGitHubHistoryChecks()`.
 * - Sử dụng biến toàn cục `ghHistoryContext` và hàm `isGitHubHistoryCurrent()`
 *   từ `history/read-history.js`.
 * - Gọi API backend `GET /api/github/commit-checks?owner=...&repo=...&sha=...`
 *   qua `api()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Mỗi nút checks của commit gọi `observeGitHubHistoryChecks()` để đăng ký
 *    theo dõi cuộn màn hình; nếu đã có trong cache `context.checks` thì vẽ ngay.
 * 2. Khi nút hiện ra trên màn hình, SHA được đẩy vào hàng đợi `checksQueue` và
 *    `drainGitHubHistoryChecks()` rút tối đa 3 yêu cầu chạy song song qua
 *    `fetchGitHubHistoryChecks()` (có gộp request trùng SHA qua `checksPending`).
 * 3. Bấm vào nút checks của commit nào -> `openGitHubHistoryChecks()` mở modal
 *    liệt kê chi tiết từng bài kiểm tra và cho phép bấm "Thử lại" để tải mới.
 * ============================================================================
 */

/**
 * Chức năng: Cập nhật ký hiệu trạng thái (✓/×/●/?/○), tỉ lệ đạt (`passed / total`), màu sắc và tooltip cho một nút hiển thị checks của commit.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `button` (nút HTML của commit), `data` (dữ liệu checks gồm `state`, `passed`, `total`, `warnings`).
 *   - Đầu ra: Cập nhật `className`, `textContent` và `title` trực tiếp trên `button`.
 * Gọi đến đâu: Chỉ thao tác DOM thuần.
 * Cách hoạt động:
 *   - Bước 1: Ánh xạ trạng thái `state` sang biểu tượng tương ứng và gắn lớp CSS theo trạng thái để tô màu.
 *   - Bước 2: Hiển thị số check đạt trên tổng số (kèm dấu `?` nếu có cảnh báo) và gán tooltip mô tả chi tiết.
 */
function renderGitHubHistoryChecksButton(button,data) {
    const symbols={success:'✓',failure:'×',pending:'●',unknown:'?',none:'○'};
    button.className='gh-history-checks '+data.state;
    button.textContent=symbols[data.state]+' '+data.passed+' / '+data.total+(data.warnings.length?' ?':'');
    button.title=data.warnings.length?data.warnings.join('\n'):data.total?'Xem '+data.total+' kiểm tra':'Không có checks cho commit này';
}

/**
 * Chức năng: Đăng ký một nút checks của commit `sha` để vẽ ngay từ cache hoặc tự động xếp hàng tải khi cuộn vào khung nhìn (lazy-load bằng IntersectionObserver).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `context` (`ghHistoryContext`), `sha` (mã commit), `button` (nút checks gắn trên dòng commit hoặc trang chi tiết).
 *   - Đầu ra: Cập nhật tập `context.checksButtons`, vẽ ngay nếu có cache hoặc theo dõi bằng `IntersectionObserver`.
 * Gọi đến đâu: Gọi `renderGitHubHistoryChecksButton()`, `isGitHubHistoryCurrent()`, `drainGitHubHistoryChecks()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu nút trước đó gắn với SHA khác (tái sử dụng nút trên trang chi tiết), gỡ nó khỏi tập nút cũ và đăng ký vào `context.checksButtons` của `sha` mới.
 *   - Bước 2: Nếu `context.checks` đã có dữ liệu cho `sha`, vẽ ngay và kết thúc.
 *   - Bước 3: Định nghĩa hàm `enqueue` đưa `{ sha, seq }` vào hàng đợi `checksQueue` và kích hoạt `drainGitHubHistoryChecks()`.
 *   - Bước 4: Nếu môi trường hỗ trợ `IntersectionObserver`, chỉ gọi `enqueue` khi nút xuất hiện trên màn hình rồi ngừng theo dõi nó; nếu không hỗ trợ thì tải ngay.
 */
function observeGitHubHistoryChecks(context,sha,button) {
    const previous=button.dataset.checksSha;
    if(previous&&previous!==sha)context.checksButtons.get(previous)?.delete(button);
    if(!context.checksButtons.has(sha))context.checksButtons.set(sha,new Set());
    context.checksButtons.get(sha).add(button);button.dataset.checksSha=sha;
    const cached=context.checks.get(sha);
    if(cached){renderGitHubHistoryChecksButton(button,cached);return;}
    const seq=context.seq;
    const enqueue=()=>{if(!isGitHubHistoryCurrent(context,seq))return;context.checksQueue.push({sha,seq});drainGitHubHistoryChecks(context);};
    if(typeof IntersectionObserver==='undefined'){enqueue();return;}
    // Chỉ tạo 1 IntersectionObserver dùng chung cho toàn phiên lịch sử để tiết kiệm tài nguyên.
    if(!context.observer)context.observer=new IntersectionObserver(entries=>{
        for(const entry of entries)if(entry.isIntersecting){context.observer.unobserve(entry.target);entry.target.enqueueChecks();}
    });
    button.enqueueChecks=enqueue;context.observer.observe(button);
}

/**
 * Chức năng: Gọi API lấy trạng thái CI checks cho một commit `sha`, đồng thời gộp các lời gọi trùng lặp đang bay (request deduplication).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `context` (`ghHistoryContext`), `sha` (mã commit cần kiểm tra).
 *   - Đầu ra: Trả về Promise chứa dữ liệu checks (nếu lỗi API sẽ tự chuyển về đối tượng an toàn với `state: 'unknown'` và mảng `warnings`).
 * Gọi đến đâu: Gọi API `GET /api/github/commit-checks` qua `api()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu đã có yêu cầu đang chạy cho đúng `sha` trong `context.checksPending`, trả về luôn Promise đó thay vì gọi thêm.
 *   - Bước 2: Gọi `/api/github/commit-checks`, bắt lỗi để luôn trả về cấu trúc đồng nhất và xóa khỏi `checksPending` khi xong.
 */
function fetchGitHubHistoryChecks(context,sha) {
    if(context.checksPending.has(sha))return context.checksPending.get(sha);
    const request=api('/api/github/commit-checks?'+new URLSearchParams({owner:context.owner,repo:context.repo,sha}))
        .catch(error=>({items:[],state:'unknown',passed:0,total:0,warnings:[error.message]}))
        .finally(()=>context.checksPending.delete(sha));
    context.checksPending.set(sha,request);return request;
}

/**
 * Chức năng: Bộ điều phối hàng đợi tải checks — giữ tối đa 3 yêu cầu tải song song để không làm quá tải API GitHub và cập nhật tất cả nút cùng modal khi có kết quả.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `context` (`ghHistoryContext`).
 *   - Đầu ra: Khởi chạy các yêu cầu tải checks trong hàng đợi cho đến khi đạt giới hạn 3 luồng đồng thời hoặc hết hàng đợi.
 * Gọi đến đâu: Gọi `fetchGitHubHistoryChecks()`, `isGitHubHistoryCurrent()`, `renderGitHubHistoryChecksButton()`, `renderGitHubHistoryChecksDialog()`.
 * Cách hoạt động:
 *   - Bước 1: Vòng lặp chạy chừng nào màn hình lịch sử vẫn đang mở, số yêu cầu đang chạy `< 3` và hàng đợi còn phần tử.
 *   - Bước 2: Lấy `{ sha, seq }` đầu hàng đợi; bỏ qua nếu `seq` đã cũ; tăng `checksActive` rồi gọi `fetchGitHubHistoryChecks()`.
 *   - Bước 3: Khi có dữ liệu và phiên vẫn hợp lệ, lưu cache, cập nhật tất cả các nút gắn với `sha` đó và cập nhật cả modal nếu người dùng đang mở đúng `sha`.
 *   - Bước 4: Trong `finally`, giảm `checksActive` và gọi đệ quy `drainGitHubHistoryChecks()` để kéo mục kế tiếp.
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
 * Chức năng: Vẽ danh sách chi tiết từng bài kiểm tra CI và thông báo cảnh báo (nếu có) bên trong hộp thoại Checks.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `data` (dữ liệu checks gồm `items`, `total`, `warnings`).
 *   - Đầu ra: Cập nhật `#gh-history-checks-warning` và dựng các mục `<li>` trong `#gh-history-checks-list`.
 * Gọi đến đâu: Thao tác DOM qua `$()` và `document.createElement()`.
 * Cách hoạt động:
 *   - Bước 1: Hiển thị cảnh báo (hoặc câu "Không có checks cho commit này." nếu `total === 0`).
 *   - Bước 2: Xóa danh sách cũ và thêm từng dòng `<li>` gồm biểu tượng trạng thái, tên bài kiểm tra và trạng thái chữ.
 */
function renderGitHubHistoryChecksDialog(data) {
    $('gh-history-checks-warning').textContent=data.warnings.join('\n')||(!data.total?'Không có checks cho commit này.':'');
    $('gh-history-checks-list').replaceChildren();
    for(const check of data.items){const item=document.createElement('li');item.textContent=({success:'✓',failure:'×',pending:'●'}[check.state]||'?')+' '+check.name+' · '+check.state;$('gh-history-checks-list').appendChild(item);}
}

/**
 * Chức năng: Mở hộp thoại modal hiển thị danh sách chi tiết các bài kiểm tra CI cho commit `sha` (dùng cache nếu có, hoặc ép tải lại khi `refresh = true`).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `sha` (mã commit cần xem), `refresh` (boolean, mặc định `false`; `true` để bỏ qua cache và tải mới).
 *   - Đầu ra: Promise hoàn tất sau khi mở modal `#gh-history-checks-dialog`, cập nhật cache, nút checks và nội dung modal.
 * Gọi đến đâu: Gọi `fetchGitHubHistoryChecks()`, `renderGitHubHistoryChecksButton()`, `renderGitHubHistoryChecksDialog()`.
 * Cách hoạt động:
 *   - Bước 1: Ghi nhớ `context.checksSha = sha`, đặt tiêu đề modal theo 7 ký tự đầu của SHA, hiện "Đang tải checks…" và mở modal.
 *   - Bước 2: Lấy từ cache nếu không yêu cầu làm mới; nếu chưa có hoặc `refresh = true` thì gọi `fetchGitHubHistoryChecks()`.
 *   - Bước 3: Kiểm tra modal vẫn đang mở cho đúng commit đó, lưu cache và cập nhật lại cả các nút trên trang lẫn danh sách trong modal.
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
