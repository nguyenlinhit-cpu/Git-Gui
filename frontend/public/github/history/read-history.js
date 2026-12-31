'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (history/read-history.js)
 * ============================================================================
 * - Điều khiển trang "Lịch sử Commit" (Commit History) của một repository
 *   GitHub: nhóm các commit theo từng ngày trên trục thời gian, lọc theo nhánh,
 *   lọc theo tác giả, lọc theo khoảng thời gian (presets hoặc tự chọn từ ngày
 *   đến ngày), phân trang tải thêm commit, sao chép mã SHA và mở chi tiết từng
 *   commit hoặc kiểm tra CI checks.
 * - Hình dung đơn giản: Giống trang `/commits/<branch>` trên GitHub — hiển thị
 *   nhật ký thay đổi của dự án theo từng ngày, kèm công cụ lọc nhanh và bộ hàm
 *   tiện ích dùng chung (thời gian tương đối, ảnh đại diện, sao chép clipboard)
 *   cho cả hai file con `commit-detail.js` và `commit-checks.js`.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi hàm `resetGitHubHistory()` từ `manage-github.js`,
 *   `manage-branches.js`, `push-commits.js`, `collaborators/manage-collaborators.js`,
 *   `forks/create-fork.js`, `issues/issue-view.js`.
 * - Cung cấp biến toàn cục `ghHistoryContext` và các hàm tiện ích
 *   `isGitHubHistoryCurrent()`, `historyRelativeTime()`, `historyAvatar()`,
 *   `copyGitHubHistoryText()` cho `commit-detail.js`, `commit-files.js`,
 *   `commit-checks.js`.
 * - Gọi `openGitHubHistoryCommit()` (từ `commit-detail.js`),
 *   `observeGitHubHistoryChecks()` & `openGitHubHistoryChecks()` (từ `commit-checks.js`),
 *   `syncGitHubBranchPickers()` (từ `branch-picker.js`).
 * - Gọi API backend:
 *   + `GET /api/github/commits?...` để tải từng trang lịch sử commit.
 *   + `GET /api/github/history-options?...` để tải đầy đủ danh sách nhánh và tác giả lọc.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Bấm nút "Lịch sử commit" (`#gh-commit-history`) trên thanh commit mới nhất
 *    của repo -> mở `#gh-history-page` che lên `#gh-repo-detail`.
 * 2. Chạy song song: `loadGitHubHistoryOptions()` nạp danh sách nhánh/tác giả
 *    và `restartGitHubHistory()` -> `loadGitHubHistory()` tải trang commit đầu tiên.
 * 3. Mỗi commit được `appendGitHubHistoryCommit()` xếp vào đúng nhóm ngày, gắn
 *    nút mở chi tiết, nút sao chép SHA và đăng ký tải lười CI checks.
 * ============================================================================
 */

// Ngữ cảnh toàn cục của màn hình lịch sử commit (lưu thông tin repo, bộ lọc, các nhóm ngày, cache commit/checks, và detail đang mở).
let ghHistoryContext=null;

/**
 * Chức năng: Đóng màn hình lịch sử commit, ngắt `IntersectionObserver` đang theo dõi checks, đóng modal checks và xóa `ghHistoryContext`.
 * Đầu vào / Đầu ra: Không nhận tham số; ẩn `#gh-history-page`, bỏ lớp `.gh-history-active` khỏi `#gh-repo-detail`.
 * Gọi đến đâu: Gọi `observer.disconnect()` và thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Ngắt `IntersectionObserver` (nếu có) để tránh rò rỉ bộ nhớ, rồi đặt `ghHistoryContext = null`.
 *   - Bước 2: Ẩn trang lịch sử, gỡ các lớp CSS trạng thái và đóng hộp thoại checks nếu đang mở.
 */
function resetGitHubHistory() {
    ghHistoryContext?.observer?.disconnect();
    ghHistoryContext=null;
    $('gh-history-page').hidden=true;
    $('gh-history-page').classList.remove('gh-commit-active');$('gh-history-page').setAttribute('aria-labelledby','gh-history-title');
    $('gh-repo-detail').classList.remove('gh-history-active');
    if($('gh-history-checks-dialog').open)$('gh-history-checks-dialog').close();
}

/**
 * Chức năng: Kiểm tra xem một phiên tải lịch sử (`context`, `seq`) có còn là phiên đang hiển thị hiện tại hay không (chống ghi đè dữ liệu cũ).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `context`, `seq` (số thứ tự yêu cầu lúc bắt đầu gọi API).
 *   - Đầu ra: `true` nếu phiên vẫn hợp lệ và trang lịch sử đang hiển thị; ngược lại `false`.
 * Gọi đến đâu: Kiểm tra `ghHistoryContext` và thuộc tính `hidden` của `#gh-history-page`, `#gh-repo-detail`.
 * Cách hoạt động:
 *   - Bước 1: So khớp tham chiếu `context`, số `seq` và đảm bảo trang lịch sử cùng chi tiết repo đều chưa bị ẩn.
 */
function isGitHubHistoryCurrent(context,seq) {
    return context===ghHistoryContext&&context.seq===seq&&!$('gh-history-page').hidden&&!$('gh-repo-detail').hidden;
}

/**
 * Chức năng: Đổi mốc thời gian ISO sang chuỗi thời gian tương đối thân thiện (ví dụ `"2 hours ago"`, `"yesterday"`, `"3 days ago"`).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `value` (chuỗi ngày giờ commit).
 *   - Đầu ra: Chuỗi mô tả tương đối theo chuẩn `Intl.RelativeTimeFormat`, hoặc chuỗi rỗng nếu ngày không hợp lệ.
 * Gọi đến đâu: Dùng `Intl.RelativeTimeFormat` chuẩn của trình duyệt.
 * Cách hoạt động:
 *   - Bước 1: Chuyển `value` sang mili-giây; nếu không hợp lệ thì trả `''`.
 *   - Bước 2: Tính hiệu số giây so với hiện tại, chọn đơn vị lớn nhất phù hợp (ngày / giờ / phút / giây) và định dạng bằng `Intl.RelativeTimeFormat`.
 */
function historyRelativeTime(value) {
    const milliseconds=new Date(value).getTime();
    if(Number.isNaN(milliseconds))return '';
    const seconds=(milliseconds-Date.now())/1000;
    const [unit,size]=Math.abs(seconds)>=86400?['day',86400]:Math.abs(seconds)>=3600?['hour',3600]:Math.abs(seconds)>=60?['minute',60]:['second',1];
    return new Intl.RelativeTimeFormat('en',{numeric:'auto'}).format(Math.round(seconds/size),unit);
}

/**
 * Chức năng: Tạo biểu tượng ảnh đại diện nhỏ hình tròn cho tác giả commit (có chữ cái đầu làm nền dự phòng nếu ảnh lỗi hoặc không thuộc tên miền GitHub).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `commit` (đối tượng commit có `login`, `author`, `avatarUrl`).
 *   - Đầu ra: Phần tử `<span>` chứa chữ cái viết tắt và thẻ `<img>` (nếu URL an toàn).
 * Gọi đến đâu: Thao tác DOM qua `document.createElement()`.
 * Cách hoạt động:
 *   - Bước 1: Tạo `<span>` với chữ cái đầu viết hoa của `login`/`author`.
 *   - Bước 2: Nếu `avatarUrl` thuộc `avatars.githubusercontent.com` hoặc `github.com`, chèn thẻ `<img>` tải lười và tự gỡ nếu tải thất bại.
 */
function historyAvatar(commit) {
    const avatar=document.createElement('span');avatar.className='gh-history-avatar';avatar.textContent=(commit.login||commit.author||'?').slice(0,1).toUpperCase();
    if(/^https:\/\/(?:avatars\.githubusercontent\.com|github\.com)\//i.test(commit.avatarUrl||'')) {
        const image=document.createElement('img');image.src=commit.avatarUrl;image.alt='';image.referrerPolicy='no-referrer';image.loading='lazy';
        image.addEventListener('error',()=>{image.remove();});avatar.appendChild(image);
    }
    return avatar;
}

/**
 * Chức năng: Sao chép một chuỗi văn bản (mã SHA hoặc đường dẫn tệp) vào clipboard, có cơ chế dự phòng bằng `<textarea>` ẩn khi trình duyệt không hỗ trợ Clipboard API.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `text` (chuỗi cần chép), `status` (phần tử hiển thị kết quả "Copied …"), `errorOutput` (phần tử hiện thông báo lỗi nếu thất bại).
 *   - Đầu ra: Promise hoàn tất sau khi ghi clipboard và thông báo kết quả/lỗi.
 * Gọi đến đâu: Dùng `navigator.clipboard.writeText()` hoặc dự phòng `document.execCommand('copy')`, gọi `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu có `navigator.clipboard.writeText`, gọi trực tiếp.
 *   - Bước 2: Nếu không, tạo `<textarea>` vô hình, chọn toàn bộ nội dung, chạy `execCommand('copy')` rồi xóa ngay trong `finally`.
 *   - Bước 3: Cập nhật chữ `"Copied ..."` vào `status`, hoặc hiện lỗi vào `errorOutput` nếu trình duyệt chặn quyền sao chép.
 */
async function copyGitHubHistoryText(text,status=$('gh-history-copy-status'),errorOutput=$('gh-history-error')) {
    try {
        if(navigator.clipboard?.writeText)await navigator.clipboard.writeText(text);
        else {
            // Cơ chế dự phòng cho WebView/môi trường không mở Clipboard API hiện đại.
            const input=document.createElement('textarea');input.value=text;input.readOnly=true;input.style.position='fixed';input.style.opacity='0';document.body.appendChild(input);input.select();
            try {if(!document.execCommand('copy'))throw Error('Trình duyệt không cho phép sao chép.');}finally {input.remove();}
        }
        status.textContent='Copied '+text;
    } catch(error) {showMsg(errorOutput,'Không chép được: '+error.message,true);}
}

/**
 * Chức năng: Chèn một commit vào đúng nhóm ngày tương ứng trong danh sách lịch sử, kèm tiêu đề mở chi tiết, phần mở rộng nội dung commit nhiều dòng, tác giả, thời gian, nút CI checks, nhãn Verified và các nút hành động SHA.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `context` (`ghHistoryContext`), `commit` (thông tin 1 commit từ `/api/github/commits`).
 *   - Đầu ra: Thêm commit vào `context.commits` và chèn phần tử `<li>` vào nhóm ngày tương ứng trong `#gh-history-list`.
 * Gọi đến đâu: Gọi `openGitHubHistoryCommit()`, `historyRelativeTime()`, `historyAvatar()`, `openGitHubHistoryChecks()`, `copyGitHubHistoryText()`, `observeGitHubHistoryChecks()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu `commit.sha` đã tồn tại (chống trùng giữa các trang phân trang).
 *   - Bước 2: Tạo khóa ngày `YYYY-M-D`; nếu chưa có nhóm `<section>` cho ngày đó thì tạo mới và gắn vào `#gh-history-list`.
 *   - Bước 3: Dựng dòng commit gồm dòng đầu tiên làm nút mở chi tiết, thẻ `<details>` rút gọn `…` nếu commit có mô tả nhiều dòng, dòng meta (ảnh đại diện, tác giả, thời gian, nút checks) và cụm nút bên phải (Verified, SHA 7 ký tự, nút sao chép SHA, nút xem thay đổi).
 *   - Bước 4: Đăng ký nút checks với `observeGitHubHistoryChecks()` để tự tải khi cuộn tới.
 */
function appendGitHubHistoryCommit(context,commit) {
    if(context.commits.has(commit.sha))return;
    context.commits.set(commit.sha,commit);
    const date=new Date(commit.date);
    const valid=!Number.isNaN(date.getTime());
    const key=valid?[date.getFullYear(),date.getMonth()+1,date.getDate()].join('-'):'unknown';
    let list=context.groups.get(key);
    if(!list) {
        const group=document.createElement('section');group.className='gh-history-day';
        const heading=document.createElement('h3');heading.textContent=valid?'Commits on '+date.toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'}):'Commits with unknown date';
        list=document.createElement('ul');list.className='gh-history-day-list';group.append(heading,list);context.groups.set(key,list);$('gh-history-list').appendChild(group);
    }
    const row=document.createElement('li');row.className='gh-history-row';
    const content=document.createElement('div');content.className='gh-history-row-content';
    const subject=document.createElement('div');subject.className='gh-history-subject';
    const title=document.createElement('button');title.type='button';title.className='gh-history-title-button';title.textContent=commit.message.split('\n')[0];title.addEventListener('click',()=>openGitHubHistoryCommit(commit.sha));subject.appendChild(title);
    content.appendChild(subject);
    // Nếu thông điệp commit có thêm dòng mô tả phía dưới, tạo nút "…" để bấm mở rộng đọc đủ.
    if(commit.message.includes('\n')&&commit.message.slice(commit.message.indexOf('\n')).trim()) {
        const message=document.createElement('details');message.className='gh-history-message';const summary=document.createElement('summary');summary.textContent='…';summary.setAttribute('aria-label','Xem nội dung commit đầy đủ');const body=document.createElement('pre');body.textContent=commit.message;message.append(summary,body);subject.appendChild(message);
    }
    const meta=document.createElement('div');meta.className='gh-history-row-meta';
    const time=document.createElement('time');time.textContent=historyRelativeTime(commit.date);if(valid){time.dateTime=date.toISOString();time.title=date.toLocaleString('vi-VN');}
    meta.append(historyAvatar(commit),(commit.login||commit.author||'Unknown author')+' '+(commit.committer&&commit.committer!==commit.author?'authored':'committed')+' ',time);
    const checks=document.createElement('button');checks.type='button';checks.className='gh-history-checks';checks.textContent='⋯';checks.title='Đang tải trạng thái kiểm tra';checks.setAttribute('aria-label','Xem checks cho '+commit.sha.slice(0,7));checks.addEventListener('click',()=>openGitHubHistoryChecks(commit.sha));meta.append(' · ',checks);content.appendChild(meta);
    const actions=document.createElement('div');actions.className='gh-history-row-actions';
    if(commit.verified) {const verified=document.createElement('span');verified.className='gh-history-verified';verified.textContent='Verified';verified.title=commit.verificationReason||'GitHub verified signature';actions.appendChild(verified);}
    for(const [label,display,handler] of [['Xem commit '+commit.sha,commit.sha.slice(0,7),()=>openGitHubHistoryCommit(commit.sha)],['Chép SHA đầy đủ','⧉',()=>copyGitHubHistoryText(commit.sha)],['Xem thay đổi commit','‹›',()=>openGitHubHistoryCommit(commit.sha)]]) {
        const button=document.createElement('button');button.type='button';button.className='gh-history-icon-button'+(display===commit.sha.slice(0,7)?' gh-history-sha':'');button.textContent=display;button.title=label;button.setAttribute('aria-label',label);button.addEventListener('click',handler);actions.appendChild(button);
    }
    row.append(content,actions);list.appendChild(row);
    observeGitHubHistoryChecks(context,commit.sha,checks);
}

/**
 * Chức năng: Tải trang commit kế tiếp từ GitHub theo bộ lọc hiện tại (nhánh, đường dẫn thư mục, tác giả, khoảng ngày) và nối thêm vào danh sách.
 * Đầu vào / Đầu ra: Không nhận tham số; trả về Promise hoàn tất sau khi cập nhật `context.page`, nút "Tải thêm" và dòng trạng thái.
 * Gọi đến đâu: Gọi API `GET /api/github/commits` qua `api()`, gọi `isGitHubHistoryCurrent()`, `appendGitHubHistoryCommit()`, `hideMsg()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu không có ngữ cảnh hoặc đang bận; ghi nhớ `seq = context.seq` và bật trạng thái "Đang tải lịch sử…".
 *   - Bước 2: Gọi `/api/github/commits` với trang `context.page + 1` cùng toàn bộ tham số lọc.
 *   - Bước 3: Kiểm tra phiên vẫn hợp lệ, đưa từng commit vào giao diện qua `appendGitHubHistoryCommit()`, tăng `page` và bật/tắt nút "Tải thêm".
 *   - Bước 4: Nếu lỗi thì hiện thông báo lỗi kèm nút "Thử lại"; khối `finally` mở khóa lại cờ `busy`.
 */
async function loadGitHubHistory() {
    const context=ghHistoryContext;
    if(!context||context.busy)return;
    const seq=context.seq;
    context.busy=true;$('gh-history-status').textContent='Đang tải lịch sử…';$('gh-history-more').disabled=true;$('gh-history-retry').hidden=true;hideMsg($('gh-history-error'));
    try {
        const data=await api('/api/github/commits?'+new URLSearchParams({owner:context.owner,repo:context.repo,ref:context.ref,path:context.path,page:String(context.page+1),author:context.author,since:context.since,until:context.until}));
        if(!isGitHubHistoryCurrent(context,seq))return;
        for(const commit of data.items)appendGitHubHistoryCommit(context,commit);
        context.page++;context.ref=data.ref;
        $('gh-history-more').hidden=!data.hasNext;
        $('gh-history-status').textContent=context.commits.size?'':'Không có commit phù hợp với bộ lọc.';
    } catch(error) {
        if(isGitHubHistoryCurrent(context,seq)) {$('gh-history-status').textContent='';showMsg($('gh-history-error'),error.message,true);$('gh-history-retry').hidden=false;}
    } finally {if(context.seq===seq){context.busy=false;if(context===ghHistoryContext)$('gh-history-more').disabled=false;}}
}

/**
 * Chức năng: Xóa danh sách commit hiện tại, ngắt hàng đợi checks cũ và bắt đầu tải lại lịch sử từ trang 1 theo nhánh/tác giả/thời gian mới chọn.
 * Đầu vào / Đầu ra: Không nhận tham số; trả về Promise từ `loadGitHubHistory()`.
 * Gọi đến đâu: Gọi `loadGitHubHistory()`.
 * Cách hoạt động:
 *   - Bước 1: Ngắt `observer`, tăng `context.seq` (hủy toàn bộ request đang bay), đặt lại `page = 0`, cập nhật `ref`/`branch`/`author` từ DOM và dọn các Map/hàng đợi.
 *   - Bước 2: Xóa trắng danh sách `#gh-history-list` rồi gọi `loadGitHubHistory()`.
 */
function restartGitHubHistory() {
    const context=ghHistoryContext;if(!context)return;
    context.observer?.disconnect();context.seq++;context.page=0;context.ref=$('gh-history-branch').value;context.branch=context.ref;context.author=$('gh-history-author').value;
    context.groups=new Map();context.commits=new Map();context.busy=false;context.checksQueue=[];context.checksActive=0;context.checksButtons=new Map();
    $('gh-history-list').replaceChildren();$('gh-history-more').hidden=true;$('gh-history-copy-status').textContent='';
    return loadGitHubHistory();
}

/**
 * Chức năng: Tải đầy đủ danh sách nhánh và tác giả đóng góp của repository để điền vào hai hộp lọc ở thanh công cụ lịch sử commit.
 * Đầu vào / Đầu ra: Không nhận tham số; trả về Promise hoàn tất sau khi cập nhật `#gh-history-branch`, `#gh-history-author` và đồng bộ bộ chọn nhánh.
 * Gọi đến đâu: Gọi API `GET /api/github/history-options` qua `api()`, gọi `syncGitHubBranchPickers()` (từ `branch-picker.js`).
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu chưa có ngữ cảnh hoặc đang tải tùy chọn.
 *   - Bước 2: Gọi `/api/github/history-options`, giữ nguyên giá trị nhánh/tác giả người dùng đang chọn và bổ sung danh sách không trùng lặp bằng `Set`.
 *   - Bước 3: Hiển thị cảnh báo + nút thử lại nếu GitHub trả dữ liệu thiếu một phần, đồng bộ lại hộp chọn nhánh tùy chỉnh.
 */
async function loadGitHubHistoryOptions() {
    const context=ghHistoryContext;if(!context||context.optionsBusy)return;
    context.optionsBusy=true;$('gh-history-options-retry').disabled=true;
    try {
        const data=await api('/api/github/history-options?'+new URLSearchParams({owner:context.owner,repo:context.repo}));
        if(context!==ghHistoryContext)return;
        const branch=$('gh-history-branch').value;const author=$('gh-history-author').value;
        $('gh-history-branch').replaceChildren(...[...new Set([branch,...data.branches])].map(name=>new Option(name,name)));$('gh-history-branch').value=branch;
        $('gh-history-author').replaceChildren(new Option('All users',''),...[...new Set([...data.authors,...(author?[author]:[])])].map(name=>new Option(name,name)));$('gh-history-author').value=author;
        $('gh-history-options-warning').textContent=data.warnings.join('\n');$('gh-history-options-retry').hidden=!data.warnings.length;syncGitHubBranchPickers();
    } catch(error) {
        if(context===ghHistoryContext){$('gh-history-options-warning').textContent=error.message;$('gh-history-options-retry').hidden=false;}
    } finally {context.optionsBusy=false;if(context===ghHistoryContext)$('gh-history-options-retry').disabled=false;}
}

/**
 * Chức năng: Mở màn hình lịch sử commit cho repository (và đúng nhánh / thư mục con đang xem) khi người dùng bấm nút "Lịch sử commit".
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#gh-commit-history`; khởi tạo `ghHistoryContext`, nạp tùy chọn lọc và tải trang lịch sử đầu tiên.
 * Gọi đến đâu: Gọi `resetGitHubHistory()`, `syncGitHubBranchPickers()`, `loadGitHubHistoryOptions()`, `restartGitHubHistory()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu chưa mở repository nào (`!ghActiveRepo`).
 *   - Bước 2: Reset lịch sử cũ, khởi tạo `ghHistoryContext` theo nhánh và đường dẫn hiện tại (`ghActiveRepo.path`).
 *   - Bước 3: Điền sẵn danh sách nhánh từ `#gh-detail-branch`, đặt lại bộ lọc tác giả/thời gian, hiện `#gh-history-page` và chạy song song `loadGitHubHistoryOptions()` + `restartGitHubHistory()`.
 */
$('gh-commit-history').addEventListener('click',()=>{
    if(!ghActiveRepo)return;
    resetGitHubHistory();
    ghHistoryContext={owner:ghActiveRepo.owner,repo:ghActiveRepo.repo,ref:ghActiveRepo.branch,branch:ghActiveRepo.branch,path:ghActiveRepo.path||'',page:0,seq:0,busy:false,author:'',since:'',until:'',groups:new Map(),commits:new Map(),checks:new Map(),checksPending:new Map(),checksButtons:new Map(),checksQueue:[],checksActive:0,detailSeq:0};
    $('gh-history-branch').replaceChildren(...[...new Set([ghActiveRepo.branch,...[...$('gh-detail-branch').options].map(option=>option.value)])].map(name=>new Option(name,name)));$('gh-history-branch').value=ghActiveRepo.branch;
    $('gh-history-author').replaceChildren(new Option('All users',''));$('gh-history-time').value='';$('gh-history-dates').hidden=true;
    $('gh-history-context').textContent=ghActiveRepo.path?'Path: '+ghActiveRepo.path:'';
    $('gh-history-options-warning').textContent='';$('gh-history-options-retry').hidden=true;
    $('gh-history-page').hidden=false;$('gh-repo-detail').classList.add('gh-history-active');$('gh-history-list-pane').hidden=false;$('gh-history-detail-pane').hidden=true;
    $('gh-history-title').focus();syncGitHubBranchPickers();
    loadGitHubHistoryOptions();return restartGitHubHistory();
});
// Nút "Tải thêm" và "Thử lại": tải tiếp trang commit kế tiếp.
$('gh-history-more').addEventListener('click',loadGitHubHistory);
$('gh-history-retry').addEventListener('click',loadGitHubHistory);
// Nút "Đóng": thoát màn hình lịch sử và trả focus về nút mở lịch sử.
$('gh-history-close').addEventListener('click',()=>{resetGitHubHistory();$('gh-commit-history').focus();});
// Đổi nhánh hoặc đổi tác giả: tải lại danh sách lịch sử từ trang 1.
$('gh-history-branch').addEventListener('change',restartGitHubHistory);
$('gh-history-author').addEventListener('change',restartGitHubHistory);
// Nút thử lại khi danh sách nhánh/tác giả lọc bị tải lỗi.
$('gh-history-options-retry').addEventListener('click',loadGitHubHistoryOptions);

/**
 * Chức năng: Xử lý thay đổi bộ lọc thời gian (tất cả / 7 ngày / 30 ngày / tùy chọn khoảng ngày `custom`).
 * Đầu vào / Đầu ra: Lắng nghe `change` trên `#gh-history-time`; cập nhật `context.since`, `context.until` và tải lại lịch sử (hoặc hiện form chọn ngày).
 * Gọi đến đâu: Gọi `restartGitHubHistory()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu chọn `'custom'`, hiện form chọn ngày và đặt focus vào ô ngày bắt đầu rồi dừng chờ người dùng gửi.
 *   - Bước 2: Nếu chọn số ngày có sẵn, trừ số ngày đó khỏi thời điểm hiện tại để tạo chuỗi ISO UTC cho `context.since` và tải lại lịch sử.
 */
$('gh-history-time').addEventListener('change',()=>{
    const context=ghHistoryContext;if(!context)return;
    const value=$('gh-history-time').value;$('gh-history-dates').hidden=value!=='custom';
    if(value==='custom'){$('gh-history-since').focus();return;}
    context.since=value?new Date(Date.now()-Number(value)*86400000).toISOString().slice(0,19)+'Z':'';context.until='';return restartGitHubHistory();
});

/**
 * Chức năng: Áp dụng khoảng ngày tùy chọn (từ đầu ngày `since` 00:00:00 đến cuối ngày `until` 23:59:59) để lọc danh sách commit.
 * Đầu vào / Đầu ra: Lắng nghe `submit` trên `#gh-history-dates`; kiểm tra hợp lệ và gọi `restartGitHubHistory()`.
 * Gọi đến đâu: Gọi `showMsg()` và `restartGitHubHistory()`.
 * Cách hoạt động:
 *   - Bước 1: Chặn submit mặc định, ghép giờ `00:00:00` và `23:59:59` cho hai ngày người dùng chọn.
 *   - Bước 2: Nếu ngày không hợp lệ hoặc ngày bắt đầu lớn hơn ngày kết thúc thì báo lỗi; ngược lại quy đổi sang ISO UTC và tải lại lịch sử.
 */
$('gh-history-dates').addEventListener('submit',event=>{
    event.preventDefault();const context=ghHistoryContext;if(!context)return;
    const since=new Date($('gh-history-since').value+'T00:00:00');const until=new Date($('gh-history-until').value+'T23:59:59');
    if(Number.isNaN(since.getTime())||Number.isNaN(until.getTime())||since>until){showMsg($('gh-history-error'),'Chọn ngày bắt đầu/kết thúc hợp lệ.',true);return;}
    context.since=since.toISOString().slice(0,19)+'Z';context.until=until.toISOString().slice(0,19)+'Z';return restartGitHubHistory();
});
