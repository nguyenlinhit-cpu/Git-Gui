/**
 * Làm gì: Hiển thị lịch sử GitHub theo trang, nhánh, người tạo và khoảng thời gian được chọn.
 * Dùng đến:
 * - frontend/public/github/branches/branch-picker.js: cho phép tìm và chọn nhánh GitHub bằng chuột hoặc bàn phím.
 * - frontend/public/github/history/commit-checks.js: đọc và hiển thị kết quả kiểm tra tự động của các bản lưu GitHub.
 * - frontend/public/github/history/commit-detail.js: mở chi tiết một bản lưu GitHub cùng thông tin người tạo và các tệp thay đổi.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/History/HistoryController.php: nhận yêu cầu xem lịch sử, chi tiết bản lưu và kết quả kiểm tra trên GitHub.
 */
'use strict';



// Ngữ cảnh toàn cục của màn hình lịch sử commit (lưu thông tin repo, bộ lọc, các nhóm ngày, cache commit/checks, và detail đang mở).
let ghHistoryContext=null;

/**
 * Làm gì: Đóng lịch sử GitHub và dọn trạng thái của kho trước.
 * Cách làm:
 * 1. Ngừng theo dõi các hàng lịch sử.
 * 2. Xóa ngữ cảnh, nội dung chi tiết và các bảng phụ đang mở.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
 * Làm gì: Kiểm tra xem một phiên tải lịch sử (context, seq) có còn là phiên đang hiển thị hiện tại hay không (chống ghi đè dữ liệu cũ).
 */
function isGitHubHistoryCurrent(context,seq) {
    return context===ghHistoryContext&&context.seq===seq&&!$('gh-history-page').hidden&&!$('gh-repo-detail').hidden;
}

/**
 * Làm gì: Đổi mốc thời gian ISO sang chuỗi thời gian tương đối thân thiện (ví dụ "2 hours ago", "yesterday", "3 days ago").
 * Cách làm:
 * 1. Chuyển value sang mili-giây; nếu không hợp lệ thì trả ''.
 * 2. Tính hiệu số giây so với hiện tại, chọn đơn vị lớn nhất phù hợp (ngày / giờ / phút / giây) và định dạng bằng Intl.RelativeTimeFormat.
 */
function historyRelativeTime(value) {
    const milliseconds=new Date(value).getTime();
    if(Number.isNaN(milliseconds))return '';
    const seconds=(milliseconds-Date.now())/1000;
    const [unit,size]=Math.abs(seconds)>=86400?['day',86400]:Math.abs(seconds)>=3600?['hour',3600]:Math.abs(seconds)>=60?['minute',60]:['second',1];
    return new Intl.RelativeTimeFormat('en',{numeric:'auto'}).format(Math.round(seconds/size),unit);
}

/**
 * Làm gì: Tạo ảnh hoặc chữ đại diện cho người xuất hiện trong lịch sử.
 * Cách làm:
 * 1. Dùng ảnh khi có địa chỉ phù hợp.
 * 2. Nếu không có, dựng chữ thay thế từ tên người đó.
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
 * Làm gì: Sao chép thông tin lịch sử vào bộ nhớ dán của máy.
 * Cách làm:
 * 1. Thử cách sao chép được trình duyệt hỗ trợ.
 * 2. Báo kết quả cho người dùng hoặc dùng cách dự phòng khi cần.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
 * Làm gì: Chèn một bản lưu vào đúng nhóm ngày tương ứng trong danh sách lịch sử, kèm tiêu đề mở chi tiết, phần mở rộng nội dung bản lưu nhiều dòng, tác giả, thời gian, nút CI checks, nhãn Verified và các nút hành động Mã nhận diện bản lưu.
 * Cách làm:
 * 1. Bỏ qua nếu commit.sha đã tồn tại (chống trùng giữa các trang phân trang).
 * 2. Tạo khóa ngày YYYY-M-D; nếu chưa có nhóm <section> cho ngày đó thì tạo mới và gắn vào #gh-history-list.
 * 3. Dựng dòng bản lưu gồm dòng đầu tiên làm nút mở chi tiết, thẻ <details> rút gọn … nếu bản lưu có mô tả nhiều dòng, dòng meta (ảnh đại diện, tác giả, thời gian, nút checks) và cụm nút bên phải (Verified, Mã nhận diện bản lưu 7 ký tự, nút sao chép Mã nhận diện bản lưu, nút xem thay đổi).
 * 4. Đăng ký nút checks với để tự tải khi cuộn tới.
 * Dùng đến:
 * - frontend/public/github/history/commit-checks.js: đọc và hiển thị kết quả kiểm tra tự động của các bản lưu GitHub.
 * - frontend/public/github/history/commit-detail.js: mở chi tiết một bản lưu GitHub cùng thông tin người tạo và các tệp thay đổi.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
 * Làm gì: Tải trang bản lưu kế tiếp từ GitHub theo bộ lọc hiện tại (nhánh, đường dẫn thư mục, tác giả, khoảng ngày) và nối thêm vào danh sách.
 * Cách làm:
 * 1. Bỏ qua nếu không có ngữ cảnh hoặc đang bận; ghi nhớ seq = context.seq và bật trạng thái "Đang tải lịch sử…".
 * 2. Gọi /api/github/commits với trang context.page + 1 cùng toàn bộ thông tin đưa vào lọc.
 * 3. Kiểm tra phiên vẫn hợp lệ, đưa từng bản lưu vào giao diện qua, tăng page và bật/tắt nút "Tải thêm".
 * 4. Nếu lỗi thì hiện thông báo lỗi kèm nút "Thử lại"; khối finally mở khóa lại cờ busy.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/History/HistoryController.php: nhận yêu cầu xem lịch sử, chi tiết bản lưu và kết quả kiểm tra trên GitHub.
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
 * Làm gì: Xóa danh sách bản lưu hiện tại, ngắt hàng đợi checks cũ và bắt đầu tải lại lịch sử từ trang 1 theo nhánh/tác giả/thời gian mới chọn.
 * Cách làm:
 * 1. Ngắt observer, tăng context.seq (hủy toàn bộ yêu cầu đang bay), đặt lại page = 0, cập nhật ref/branch/author từ DOM và dọn các Map/hàng đợi.
 * 2. Xóa trắng danh sách #gh-history-list rồi.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function restartGitHubHistory() {
    const context=ghHistoryContext;if(!context)return;
    context.observer?.disconnect();context.seq++;context.page=0;context.ref=$('gh-history-branch').value;context.branch=context.ref;context.author=$('gh-history-author').value;
    context.groups=new Map();context.commits=new Map();context.busy=false;context.checksQueue=[];context.checksActive=0;context.checksButtons=new Map();
    $('gh-history-list').replaceChildren();$('gh-history-more').hidden=true;$('gh-history-copy-status').textContent='';
    return loadGitHubHistory();
}

/**
 * Làm gì: Tải đầy đủ danh sách nhánh và tác giả đóng góp của kho để điền vào hai hộp lọc ở thanh công cụ lịch sử bản lưu.
 * Cách làm:
 * 1. Bỏ qua nếu chưa có ngữ cảnh hoặc đang tải tùy chọn.
 * 2. Gọi /api/github/history-options, giữ nguyên giá trị nhánh/tác giả người dùng đang chọn và bổ sung danh sách không trùng lặp bằng Set.
 * 3. Hiển thị cảnh báo + nút thử lại nếu GitHub trả dữ liệu thiếu một phần, đồng bộ lại hộp chọn nhánh tùy chỉnh.
 * Dùng đến:
 * - frontend/public/github/branches/branch-picker.js: cho phép tìm và chọn nhánh GitHub bằng chuột hoặc bàn phím.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/History/HistoryController.php: nhận yêu cầu xem lịch sử, chi tiết bản lưu và kết quả kiểm tra trên GitHub.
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
