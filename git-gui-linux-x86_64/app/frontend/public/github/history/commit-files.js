/**
 * Làm gì: Hiển thị cây tệp, nội dung thay đổi và kết quả tìm chữ trong một bản lưu GitHub.
 * Dùng đến:
 * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * - frontend/public/git/history/render-diff.js: dựng bảng nội dung trước và sau khi thay đổi mà không tạo quá nhiều dòng cùng lúc.
 * - frontend/public/github/branches/branch-picker.js: cho phép tìm và chọn nhánh GitHub bằng chuột hoặc bàn phím.
 * - frontend/public/github/history/commit-detail.js: mở chi tiết một bản lưu GitHub cùng thông tin người tạo và các tệp thay đổi.
 * - frontend/public/github/history/read-history.js: hiển thị lịch sử GitHub theo trang, nhánh, người tạo và khoảng thời gian được chọn.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
'use strict';



/**
 * Làm gì: Tách phần thay đổi của GitHub thành các dòng trước và sau.
 * Cách làm:
 * 1. Đọc từng đoạn thay đổi để xác định số dòng bắt đầu.
 * 2. Phân loại dòng thêm, xóa, giữ nguyên và cập nhật số dòng cho mỗi bên.
 */
function parseGitHubCommitPatch(patch) {
    const hunks=[];const lines=[];let oldLine=null;let newLine=null;
    for(const raw of patch.split('\n')) {
        // Khớp tiêu đề hunk chuẩn unified diff để biết số dòng bắt đầu ở phiên bản cũ và mới.
        const header=raw.match(/^@@ -(\d+)(?:,\d+)? \+(\d+)(?:,\d+)? @@/);
        if(header){oldLine=Number(header[1]);newLine=Number(header[2]);hunks.push({oldStart:oldLine,newStart:newLine});continue;}
        if(oldLine===null)continue;
        if(raw[0]==='-')lines.push({raw,text:raw.slice(1),side:'old',number:oldLine++});
        else if(raw[0]==='+')lines.push({raw,text:raw.slice(1),side:'new',number:newLine++});
        else if(raw[0]===' '){lines.push({raw,text:raw.slice(1),side:'new',number:newLine++});oldLine++;}
    }
    return {hunks,lines};
}

/**
 * Làm gì: Dựng hàng tiêu đề cho một tệp trong bản lưu.
 * Cách làm:
 * 1. Tạo tên tệp, trạng thái và số dòng thêm, xóa.
 * 2. Gắn các nút thao tác phù hợp với tệp đó.
 * Dùng đến:
 * - frontend/public/github/history/commit-detail.js: mở chi tiết một bản lưu GitHub cùng thông tin người tạo và các tệp thay đổi.
 * - frontend/public/github/history/read-history.js: hiển thị lịch sử GitHub theo trang, nhánh, người tạo và khoảng thời gian được chọn.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function commitFileHeader(record,summary) {
    const file=record.file;
    const counts=summary.querySelector('.muted');
    if(counts){const added=document.createElement('span');added.className='gh-commit-additions';added.textContent='+'+file.additions;const removed=document.createElement('span');removed.className='gh-commit-deletions';removed.textContent='−'+file.deletions;counts.replaceChildren(added,' ',removed);}
    const actions=document.createElement('span');actions.className='gh-commit-file-actions';
    for(const [label,text,handler] of [['Chép đường dẫn tệp','⧉',()=>copyGitHubHistoryText(file.path,$('gh-history-detail-copy-status'),$('gh-history-detail-error'))],['Đổi giữa diff hai cột và unified','‹›',()=>{
        record.unified=!record.unified;renderGitHubCommitFile(record);const detail=ghHistoryContext?.detail;if(detail?.matches[detail.matchIndex]?.record===record)showGitHubCommitSearchMatch();
    }],['Xem tệp tại commit này','▧',()=>browseGitHubCommitFiles(file.path)]]) {
        const button=document.createElement('button');button.type='button';button.className='gh-history-icon-button';button.title=label;button.setAttribute('aria-label',label);button.textContent=text;
        if(text==='‹›'){button.disabled=file.patch===null;button.setAttribute('aria-pressed',String(!record.unified));}
        if(text==='▧'&&file.status==='removed'&&!ghHistoryContext?.detail?.parents?.length){button.disabled=true;button.title='Không có parent để đọc tệp đã xóa.';}
        button.addEventListener('click',event=>{event.preventDefault();event.stopPropagation();return handler();});actions.appendChild(button);
    }
    summary.appendChild(actions);
}

/**
 * Làm gì: Hiển thị nội dung thay đổi của một tệp trên GitHub.
 * Cách làm:
 * 1. Chuẩn bị vùng xem và đọc các dòng thay đổi.
 * 2. Dựng cách xem phù hợp, hoặc thông báo khi không có phần thay đổi dạng văn bản.
 * Dùng đến:
 * - frontend/public/git/history/render-diff.js: dựng bảng nội dung trước và sau khi thay đổi mà không tạo quá nhiều dòng cùng lúc.
 * - frontend/public/github/history/commit-detail.js: mở chi tiết một bản lưu GitHub cùng thông tin người tạo và các tệp thay đổi.
 */
function renderGitHubCommitFile(record) {
    const file=record.file;const patch=file.patch||'';
    if(!record.parsed)record.parsed=parseGitHubCommitPatch(patch);
    const wasOpen=record.panel?.open!==false;
    let panel;
    if(record.unified&&file.patch!==null) {
        panel=document.createElement('details');panel.className='diff-file';
        const summary=document.createElement('summary');const name=document.createElement('strong');name.textContent=file.path;const counts=document.createElement('span');counts.className='muted';summary.append(name,counts);panel.appendChild(summary);
        const code=document.createElement('pre');code.className='gh-commit-unified';
        for(const line of record.parsed.lines){const span=document.createElement('span');span.className='gh-commit-unified-line '+(line.raw[0]==='+'?'added':line.raw[0]==='-'?'removed':'');span.dataset.side=line.side;span.dataset.line=String(line.number);span.textContent=line.raw;code.appendChild(span);}
        panel.appendChild(code);
    } else panel=renderFileDiff({...file,hunks:record.parsed.hunks},file.patch===null?'GitHub không cung cấp patch cho tệp nhị phân/tệp lớn này.':patch,null);
    panel.open=wasOpen;record.panel=panel;record.rendered=true;
    commitFileHeader(record,panel.querySelector('summary'));record.container.replaceChildren(panel);updateGitHubCommitSummary();
}

/**
 * Làm gì: Thêm một tệp của bản lưu vào màn hình chi tiết.
 * Cách làm:
 * 1. Tạo vùng chứa, tiêu đề và nội dung cho tệp.
 * 2. Lưu thông tin hàng vừa dựng để lọc, tìm kiếm và cuộn tới sau này.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function appendGitHubCommitFile(detail,file) {
    if(detail.fileMap.has(file.path))return;
    const container=document.createElement('div');container.className='gh-commit-file-container';container.dataset.path=file.path;
    const record={file,container,panel:null,rendered:false,unified:false};detail.fileMap.set(file.path,record);$('gh-history-detail-files').appendChild(container);
    // Ngưỡng trì hoãn vẽ: patch quá dài (>60KB hoặc >400 dòng) hoặc quá 20 tệp để tránh đơ trình duyệt.
    const large=file.patch!==null&&(file.patch.length>60000||(file.patch.match(/\n/g)||[]).length>400);
    if(file.patch!==null&&(large||detail.fileMap.size>20)) {
        const panel=document.createElement('details');panel.className='diff-file';panel.open=true;
        const summary=document.createElement('summary');const name=document.createElement('strong');name.textContent=file.path;const counts=document.createElement('span');counts.className='muted';summary.append(name,counts);commitFileHeader(record,summary);
        const button=document.createElement('button');button.type='button';button.className='btn gh-commit-load-diff';button.textContent='Load diff';button.addEventListener('click',()=>renderGitHubCommitFile(record));panel.append(summary,button);container.appendChild(panel);record.panel=panel;
    } else renderGitHubCommitFile(record);
}

/**
 * Làm gì: Lấy các tệp của bản lưu đang được phép hiện theo bộ lọc.
 * Cách làm:
 * 1. Đọc lựa chọn lọc tệp hiện tại.
 * 2. Chọn các mục phù hợp trong danh sách đã tải.
 * Dùng đến:
 * - frontend/public/github/branches/branch-picker.js: cho phép tìm và chọn nhánh GitHub bằng chuột hoặc bàn phím.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function visibleGitHubCommitFiles() {
    const detail=ghHistoryContext?.detail;if(!detail)return [];
    const query=branchSearchText($('gh-history-detail-filter').value.trim());const state=$('gh-history-detail-file-state').value;
    return [...detail.fileMap.values()].filter(record=>(!state||record.file.status===state)&&(!query||branchSearchText(record.file.path+' '+(record.file.oldPath||'')).includes(query)));
}

/**
 * Làm gì: Vẽ cây thư mục tệp thay đổi ở thanh bên trái (#gh-history-detail-tree), hỗ trợ đóng/mở từng thư mục, biểu tượng tệp, huy hiệu trạng thái (+/−/R/M) và tự động bung thư mục khi gõ lọc.
 * Cách làm:
 * 1. Lấy danh sách tệp đang hiển thị và dựng cấu trúc cây phân cấp.
 * 2. Dùng hàm đi tiếp lần lượt vào các phần con nội bộ để sắp xếp tệp và thư mục theo bảng chữ cái tiếng Việt, gắn huy hiệu trạng thái cho tệp và nút đóng/mở cho thư mục.
 * 3. Tự mở các thư mục mới phát hiện hoặc khi từ khóa lọc vừa thay đổi để người dùng nhìn thấy ngay kết quả khớp.
 * Dùng đến:
 * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function renderGitHubCommitTree() {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    const files=visibleGitHubCommitFiles();const tree=buildFileTree(files.map(record=>record.file.path));const query=$('gh-history-detail-filter').value.trim();const changedQuery=detail.treeQuery!==query;detail.treeQuery=query;
    /**
     * Làm gì: Dựng một nhánh của cây tệp thay đổi trong bản lưu GitHub.
     * Cách làm:
     * 1. Xếp các thư mục và tệp trong phần đang xét.
     * 2. Gắn từng dòng vào cây và nối thao tác chọn để mở phần so sánh đúng tệp.
     * Dùng đến:
     * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
     */
    function render(node,depth) {
        const list=document.createElement('ul');
        for(const file of [...node.files].sort((a,b)=>a.name.localeCompare(b.name,'vi'))) {
            const record=detail.fileMap.get(file.path);
            const {li,btn}=createTreeItem(8+depth*14,fileIconCode(file.path),file.name,{selected:detail.selectedPath===file.path,badge:{added:['+','gh-commit-additions'],removed:['−','gh-commit-deletions'],renamed:['R','muted'],modified:['M','muted']}[record.file.status]});
            btn.title=file.path+' · '+record.file.status;btn.setAttribute('aria-current',String(detail.selectedPath===file.path));btn.dataset.path=file.path;btn.addEventListener('click',()=>focusGitHubCommitFile(record));list.appendChild(li);
        }
        for(const [name,child] of [...node.dirs.entries()].sort((a,b)=>a[0].localeCompare(b[0],'vi'))) {
            if(!detail.knownDirs.has(child.path)||(query&&changedQuery)){detail.knownDirs.add(child.path);detail.expandedDirs.add(child.path);}
            const open=detail.expandedDirs.has(child.path);
            const {li,btn}=createTreeItem(8+depth*14,open?'default_folder_opened.svg':'default_folder.svg',name,{arrow:open?'▾':'▸'});
            btn.setAttribute('aria-expanded',String(open));btn.addEventListener('click',()=>{if(detail.expandedDirs.has(child.path))detail.expandedDirs.delete(child.path);else detail.expandedDirs.add(child.path);renderGitHubCommitTree();});list.appendChild(li);
            if(open)li.appendChild(render(child,depth+1));
        }
        return list;
    }
    const contents=render(tree,0);$('gh-history-detail-tree').replaceChildren(...contents.children);$('gh-history-detail-tree-empty').hidden=Boolean(files.length);
}

/**
 * Làm gì: Đưa một tệp của bản lưu vào vị trí đang xem.
 * Cách làm:
 * 1. Mở phần nội dung tệp nếu đang thu gọn.
 * 2. Cập nhật lựa chọn rồi cuộn đến vùng chứa tệp.
 */
function focusGitHubCommitFile(record,scroll=true) {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    if(!record.rendered)renderGitHubCommitFile(record);
    const parts=record.file.path.split('/');for(let index=1;index<parts.length;index++)detail.expandedDirs.add(parts.slice(0,index).join('/'));
    detail.selectedPath=record.file.path;record.panel.open=true;renderGitHubCommitTree();
    if(scroll){record.panel.querySelector('summary').focus({preventScroll:true});record.container.scrollIntoView({block:'start'});}
}

/**
 * Làm gì: Áp dụng bộ lọc tệp hiện tại: ẩn/hiện từng khung diff bên phải, vẽ lại cây tệp bên trái, cập nhật dòng thống kê số tệp khớp và chạy lại tìm kiếm mã nguồn (nếu đang có từ khóa tìm code).
 * Cách làm:
 * 1. Tạo tập Set các đường dẫn tệp thỏa mãn bộ lọc và bật/tắt container.hidden tương ứng.
 * 2. Vẽ lại cây thư mục, hiện số tệp khớp bộ lọc và chạy lại tìm code nếu ô tìm code không rỗng.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function applyGitHubCommitFileFilters() {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    const visible=new Set(visibleGitHubCommitFiles().map(record=>record.file.path));
    for(const record of detail.fileMap.values())record.container.hidden=!visible.has(record.file.path);
    renderGitHubCommitTree();
    const filtered=$('gh-history-detail-filter').value.trim()||$('gh-history-detail-file-state').value;
    $('gh-history-detail-filter-status').textContent=filtered?visible.size+' / '+detail.fileMap.size+' loaded files match.':'';
    if($('gh-history-detail-search').value.trim())searchGitHubCommitCode();
}

/**
 * Làm gì: Xóa kết quả tìm kiếm trong các tệp của bản lưu.
 * Cách làm:
 * 1. Bỏ các dòng đang được đánh dấu.
 * 2. Đặt lại danh sách kết quả, vị trí hiện tại và thông báo tìm kiếm.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function clearGitHubCommitSearch() {
    const detail=ghHistoryContext?.detail;
    if(detail){detail.matches=[];detail.matchIndex=-1;}
    for(const code of $('gh-history-detail-files').querySelectorAll('.gh-commit-code-match'))code.classList.remove('gh-commit-code-match');
    $('gh-history-detail-search-status').textContent='';$('gh-history-detail-search-prev').disabled=true;$('gh-history-detail-search-next').disabled=true;
}

/**
 * Làm gì: Tìm nội dung trong những dòng thay đổi đã tải.
 * Cách làm:
 * 1. Đọc từ cần tìm và duyệt các tệp phù hợp bộ lọc.
 * 2. Gom các dòng khớp rồi chuyển đến kết quả đầu tiên nếu có.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function searchGitHubCommitCode() {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    clearGitHubCommitSearch();let query=$('gh-history-detail-search').value;if(!query)return;
    const matchCase=$('gh-history-detail-match-case').checked;if(!matchCase)query=query.toLocaleLowerCase();
    for(const record of visibleGitHubCommitFiles()) {
        if(record.file.patch===null)continue;
        if(!record.parsed)record.parsed=parseGitHubCommitPatch(record.file.patch);
        for(const line of record.parsed.lines)if((matchCase?line.text:line.text.toLocaleLowerCase()).includes(query))detail.matches.push({record,line});
    }
    const found=detail.matches.length;$('gh-history-detail-search-prev').disabled=!found;$('gh-history-detail-search-next').disabled=!found;
    if(!found){$('gh-history-detail-search-status').textContent='No matches in loaded patches.';return;}
    detail.matchIndex=0;showGitHubCommitSearchMatch();
}

/**
 * Làm gì: Đánh dấu và cuộn tới một dòng khớp tìm kiếm.
 * Cách làm:
 * 1. Lấy kết quả hiện tại và mở tệp chứa dòng đó.
 * 2. Tìm ô nội dung tương ứng, làm nổi bật và cập nhật số thứ tự kết quả.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function showGitHubCommitSearchMatch() {
    const detail=ghHistoryContext?.detail;const match=detail?.matches[detail.matchIndex];if(!match)return;
    for(const code of $('gh-history-detail-files').querySelectorAll('.gh-commit-code-match'))code.classList.remove('gh-commit-code-match');
    focusGitHubCommitFile(match.record,false);
    const selector='[data-side="'+match.line.side+'"][data-line="'+match.line.number+'"]';
    const target=match.record.panel.querySelector(selector);
    // Ở chế độ diff 2 cột, `target` là ô số dòng nên nội dung mã nằm ở ô kế bên (`nextElementSibling`).
    const code=match.record.unified?target:target?.nextElementSibling;
    if(code){code.classList.add('gh-commit-code-match');code.scrollIntoView({block:'center'});}else match.record.container.scrollIntoView({block:'start'});
    $('gh-history-detail-search-status').textContent=(detail.matchIndex+1)+' / '+detail.matches.length+' matching lines in loaded patches.';
}

// Lọc tệp ngay khi gõ đường dẫn hoặc đổi trạng thái (Added/Modified/Removed/Renamed).
$('gh-history-detail-filter').addEventListener('input',applyGitHubCommitFileFilters);
$('gh-history-detail-file-state').addEventListener('change',applyGitHubCommitFileFilters);
// Nút ẩn/hiện thanh cây tệp bên trái để nhường toàn bộ chiều ngang cho vùng xem diff.
$('gh-history-detail-toggle-tree').addEventListener('click',()=>{
    const hidden=!$('gh-history-detail-sidebar').hidden;$('gh-history-detail-sidebar').hidden=hidden;$('gh-history-detail-toggle-tree').setAttribute('aria-expanded',String(!hidden));
    $('gh-history-detail-layout').classList[hidden?'add':'remove']('gh-commit-tree-hidden');
});
// Gửi form tìm code (nhấn Enter): chạy tìm kiếm trên các patch đã tải.
$('gh-history-detail-search-form').addEventListener('submit',event=>{event.preventDefault();searchGitHubCommitCode();});
// Khi đang gõ lại từ khóa mới: xóa kết quả cũ và nhắc nhấn Enter để bắt đầu tìm (tránh tìm liên tục gây chậm với commit lớn).
$('gh-history-detail-search').addEventListener('input',()=>{clearGitHubCommitSearch();if($('gh-history-detail-search').value)$('gh-history-detail-search-status').textContent='Press Enter to search loaded patches.';});
// Hai nút Trước (-1) / Sau (+1): di chuyển vòng tròn qua các dòng mã nguồn khớp tìm kiếm.
for(const [id,direction] of [['gh-history-detail-search-prev',-1],['gh-history-detail-search-next',1]])$(id).addEventListener('click',()=>{
    const detail=ghHistoryContext?.detail;if(!detail?.matches.length)return;detail.matchIndex=(detail.matchIndex+direction+detail.matches.length)%detail.matches.length;showGitHubCommitSearchMatch();
});
// Tích/bỏ tích "Match case": chạy lại tìm kiếm ngay với tùy chọn mới.
$('gh-history-detail-match-case').addEventListener('change',searchGitHubCommitCode);
// Tích/bỏ tích "Wrap lines": bật hoặc tắt xuống dòng tự động trong vùng mã diff.
$('gh-history-detail-wrap').addEventListener('change',()=>{$('gh-history-detail-files').classList[$('gh-history-detail-wrap').checked?'remove':'add']('gh-commit-nowrap');});
